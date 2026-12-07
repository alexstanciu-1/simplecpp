<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Each operation produces one owned strong or weak reference, including an empty result. */
enum owner_opcode: string
{
	case empty = 'empty';
	case allocate = 'allocate';
	case retain = 'retain';
	case take = 'take';
	case observe = 'observe';
	case lock = 'lock';
}

/** Construct an ownership slot. Assignment publishes the new control before releasing the old one. */
final readonly class lowered_owner_write implements lowered_operation
{
	public function __construct(public scalar_place $slot, public owner_opcode $op, public ?scalar_place $source,
		public ?lowered_destructor $drop, public bool $initialize, public ?scalar_place $initial_value = null, public ?string $allocated_type = null)
	{
	}

	public function may_throw(): bool
	{
		return $this->op === owner_opcode::allocate;
	}
}

/** Select the payload place, raising the standard empty-owner error on an empty handle. */
final readonly class lowered_owner_require implements lowered_operation
{
	public function __construct(public scalar_place $owner, public ?scalar_place $result = null, public bool $callable = false)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/** Resolve handle acquisition from prepared operand types and activate cleanup after success. */
trait Lowered_Owners
{
	/** Computed shared receivers hold their selected payload across RHS evaluation.
	 * Ordinary assignment resolves its destination after evaluating the RHS.
	 */
	private function assign_field(ast_field_assignment $statement): void
	{
		$target = $statement->target;
		if ($statement->conversion !== value_conversion::identity && !($statement->conversion === value_conversion::owner_view
			&& $target->type_def() instanceof shared_record_type_definition && $statement->value->type_def() instanceof shared_record_type_definition
			&& in_array($target->type_def()->payload->declaration->kind, [record_kind::class_type, record_kind::interface_type], true))) Scalar_Lowering::unsupported($statement);
		if ($target->type_def() instanceof shared_record_type_definition && $target instanceof ast_field_expression) {
			$this->scoped(function () use ($statement, $target) {
				$acquired = $this->owner_snapshot(builtin_drop::shared, $statement->value);
				$this->function->instructions[] = new lowered_owner_write($this->reference($target), owner_opcode::take, $acquired, null, false);
			});
			return;
		}
		if (!$statement->retain_selected_owner) {
			$base = $target;
			while ($base instanceof ast_field_expression && $base->receiver->type_def() instanceof record_type_definition) $base = $base->receiver;
			if ($base instanceof ast_field_expression && $base->receiver->type_def() instanceof record_handle_definition) {
				$value = $this->value($statement->value);
				$this->function->store($this->reference($target), $value);
			} else $this->function->store($this->reference($target), $this->value($statement->value));
			return;
		}
		if (!$target instanceof ast_field_expression || !$target->receiver->type_def() instanceof shared_record_type_definition) Scalar_Lowering::unsupported($target);
		$this->scoped(function () use ($statement, $target) {
			$slot = $this->owner_snapshot(builtin_drop::shared, $target->receiver);
			$base = $this->function->require_owner($slot, $this->declarations->layout($target->receiver->type_def()->payload, $this->function, true));
			$field = $this->function->field($base, $target->field);
			$this->function->store($field, $this->value($statement->value));
		});
	}

	/** Give the local one cleanup action after acquiring its initial reference. */
	private function owner_local(ast_local_declaration $s): void
	{
		$kind = match (true) {
			$s->type_def() instanceof unique_record_type_definition => builtin_drop::unique,
			$s->type_def() instanceof weak_record_type_definition => builtin_drop::weak,
			default => builtin_drop::shared,
		};
		$this->locals[spl_object_id($s)] = $this->owner_snapshot($kind, $s->initializer);
	}

	/** Give a local or caller-owned argument slot its own strong or weak lifetime. */
	private function owner_snapshot(builtin_drop $kind, ast_expression $value): scalar_place
	{
		$slot = $this->function->place($kind->value);
		$this->write_owner($slot, $value, true);
		$this->function->instructions[] = new lowered_cleanup_local($kind, $slot->name);
		++$this->next_guard;
		return $slot;
	}

	/** Determine the source, retain policy and the concrete payload's destructor. */
	private function write_owner(scalar_place $slot, ast_expression $e, bool $initialize): void
	{
		$source = $drop = $initial = $allocated = null;
		if ($e instanceof ast_lambda_expression) {
			$this->owned_closure($slot, $e, $initialize);
			return;
		}
		if ($e instanceof ast_object_access_expression && !$e->test) {
			if ($initialize) $this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::empty, null, null, true);
			$this->scoped(function () use ($e, $slot) {
				$selected = $this->owner_snapshot(builtin_drop::shared, $e->operand);
				$this->object_access($e, $selected, null);
				$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::take, $selected, null, false);
			});
			return;
		}
		if ($e instanceof ast_call_expression && $e->implementation() instanceof ast_function_declaration && $e->reference_origin() === null) {
			if ($initialize) {
				$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::empty, null, null, true);
				$this->scoped(fn() => $this->call($e, $slot));
			} else $this->scoped(function () use ($e, $slot) {
				$source = $this->owner_snapshot(builtin_drop::from($slot->type), $e);
				$this->function->instructions[] = new lowered_owner_write($slot, $slot->type === 'unique' ? owner_opcode::take : owner_opcode::retain, $source, null, false);
			});
			return;
		}
		if ($e instanceof ast_new_expression && ($e->type_def() instanceof shared_record_type_definition || $e->type_def() instanceof unique_record_type_definition)) {
			$record = $e->type_def()->payload->declaration;
			if (($constructor = $record->definition->constructor()) !== null) {
				$this->construct_owner($slot, $e, $constructor, $initialize);
				return;
			}
			$drop = $this->declarations->destructors[$record->name()] ?? null;
			if ($drop !== null) $this->function->destructors[$drop->record] = $drop;
			if ($drop === null || $drop->has_fields) {
				$type = $e->type_def()->payload;
				$initial = $this->function->place($this->declarations->layout($type, $this->function, true)->name);
				$layout = $this->function->layouts[$initial->type];
				if ($drop !== null || in_array('shared', $layout->fields, true)) $this->function->owned_layouts[$layout->name] = $layout;
				$this->initialize_fields($initial, $type, []);
			}
			$allocated = $this->allocated_type($record->definition);
			$op = owner_opcode::allocate;
		} elseif ($e instanceof ast_ownership_expression) {
			$op = match ($e->operation) {
				'lock' => owner_opcode::lock,
				'weak' => owner_opcode::observe,
				'move' => owner_opcode::take,
			};
			$source = $this->reference($e->operand);
		} elseif (($e instanceof ast_name_expression || $e instanceof ast_field_expression || ($e instanceof ast_call_expression && $e->reference_origin() !== null)) && Lowered_Declarations::handle($e->type_def())) {
			$op = owner_opcode::retain;
			$source = $this->reference($e);
		} elseif ($e instanceof ast_struct_default || $e->type_def() === type_null::instance()) $op = owner_opcode::empty;
		else Scalar_Lowering::unsupported($e);
		$this->function->instructions[] = new lowered_owner_write($slot, $op, $source, $drop, $initialize, $initial, $allocated);
	}
}
