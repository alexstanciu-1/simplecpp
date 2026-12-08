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
		public ?lowered_destructor $drop, public bool $initialize, public ?scalar_place $initial_value = null, public ?string $allocated_type = null, public ?lowered_layout $default_layout = null)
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
	/** Replace an already constructed native field. */
	private function register_owned_layout(lowered_layout $layout): void
	{
		if (isset($this->function->owned_layouts[$layout->name])) return;
		foreach ($layout->fields as $type) {
			if (($nested = $this->function->layouts[$type] ?? null)?->managed_value) $this->register_owned_layout($nested);
		}
		$this->function->owned_layouts[$layout->name] = $layout;
	}

	private function assign_native_field(scalar_place $place, ast_expression $source): void
	{
		if ($place->type === 'string') $this->function->instructions[] = new lowered_string_transfer(string_transfer::replace, $place, $this->string_operand($source));
		else $this->function->define(scalar_opcode::collection_assign, [$place, $this->string_vector_operand($source, false)]);
	}

	/** Computed shared receivers hold their selected payload across RHS evaluation.
	 * Ordinary assignment resolves its destination after evaluating the RHS.
	 */
	private function assign_field(ast_field_assignment $statement): void
	{
		$target = $statement->target;
		$carrier = self::carrier_name($target->type_def());
		if ($carrier === null && !$target->type_def() instanceof type_nullable_string && !self::narrow_integer($target->type_def()) && $target->type_def() !== type_uint8::instance() && $statement->conversion !== value_conversion::identity && !($statement->conversion === value_conversion::owner_view
			&& $target->type_def() instanceof shared_record_type_definition && $statement->value->type_def() instanceof shared_record_type_definition
			&& in_array($target->type_def()->payload->declaration->kind, [record_kind::class_type, record_kind::interface_type], true))) Scalar_Lowering::unsupported($statement);
		if (self::string_hash($target->type_def())) {
			$this->scoped(function () use ($statement, $target) {
				$selected = $statement->retain_selected_owner ? $this->collection_place($target) : null;
				$type = $target->type_def();
				$value = $this->opaque_slot($type);
				$this->write_native_value($value, $type, $statement->value, $statement->conversion);
				$this->function->define(scalar_opcode::collection_assign, [$selected ?? $this->reference($target), $value]);
			});
			return;
		}
		if (($hash = self::native_integer_hash($target->type_def())) !== null) {
			$this->scoped(function () use ($statement, $target, $hash) {
				$selected = $statement->retain_selected_owner ? $this->collection_place($target) : null;
				$value = $this->function->place($hash->value);
				$this->initialize_hash($value, $hash, $statement->value);
				$this->function->define(scalar_opcode::collection_assign, [$selected ?? $this->reference($target), $value]);
			});
			return;
		}
		if ($target->type_def() === type_vector_int64::instance() || Lowered_Declarations::managed_record($target->type_def())) {
			$this->scoped(function () use ($statement, $target) {
				$selected = $statement->retain_selected_owner ? $this->collection_place($target) : null;
				if ($target->type_def() === type_vector_int64::instance()) {
					$value = $this->function->place('vector');
					$this->initialize_vector($value, $statement->value);
					$this->function->define(scalar_opcode::collection_assign, [$selected ?? $this->reference($target), $value]);
				} else {
					$value = $this->record_source($statement->value);
					$this->copy_record($selected ?? $this->reference($target), $value);
				}
			});
			return;
		}
		if ($target->type_def() instanceof type_nullable_string || in_array($target->type_def(), [type_string::instance(), type_vector_string::instance()], true)) {
			$this->scoped(function () use ($statement, $target) {
				$base = null;
				if ($statement->retain_selected_owner) {
					$owner = $this->owner_snapshot(builtin_drop::shared, $target->receiver);
					$base = $this->function->require_owner($owner, $this->declarations->layout($target->receiver->type_def()->payload, $this->function, true));
				}
				if ($target->type_def() instanceof type_nullable_string) {
					$value = $this->native_value_slot('nullable_string');
					$this->write_nullable_string($value, $statement->value, $statement->conversion);
					$place = $base === null ? $this->reference($target) : $this->function->field($base, $target->field);
					$this->function->instructions[] = new lowered_nullable_string_write($place, $value);
					return;
				}
				$string = $target->type_def() === type_string::instance();
				$value = $string ? $this->string_operand($statement->value) : $this->string_vector_operand($statement->value, false);
				$place = $base === null ? $this->reference($target) : $this->function->field($base, $target->field);
				if ($string) $this->function->instructions[] = new lowered_string_transfer(string_transfer::replace, $place, $value);
				else $this->function->define(scalar_opcode::collection_assign, [$place, $value]);
			});
			return;
		}
		if ($target->type_def() instanceof shared_record_type_definition && $target instanceof ast_field_expression) {
			$this->scoped(function () use ($statement, $target) {
				$acquired = $this->owner_snapshot(builtin_drop::shared, $statement->value);
				$this->function->instructions[] = new lowered_owner_write($this->reference($target), owner_opcode::take, $acquired, null, false);
			});
			return;
		}
		$rhs = fn() => match (true) {
			$carrier !== null => $this->carrier_value($carrier, $statement->value, $statement->conversion),
			self::narrow_integer($target->type_def()) => $this->narrow_operand($target->type_def(), $statement->value, $statement->conversion),
			$target->type_def() === type_uint8::instance() => $this->byte_operand($statement->value, $statement->conversion),
			$target->type_def() === type_float64::instance() => $this->float_operand($statement->value),
			default => $this->value($statement->value),
		};
		if (!$statement->retain_selected_owner) {
			$base = $target;
			while ($base instanceof ast_field_expression && $base->receiver->type_def() instanceof record_type_definition) $base = $base->receiver;
			if ($base instanceof ast_field_expression && $base->receiver->type_def() instanceof record_handle_definition) {
				$value = $rhs();
				$this->function->store($this->reference($target), $value);
			} else $this->function->store($this->reference($target), $rhs());
			return;
		}
		if (!$target instanceof ast_field_expression || !$target->receiver->type_def() instanceof shared_record_type_definition) Scalar_Lowering::unsupported($target);
		$this->scoped(function () use ($rhs, $target) {
			$slot = $this->owner_snapshot(builtin_drop::shared, $target->receiver);
			$base = $this->function->require_owner($slot, $this->declarations->layout($target->receiver->type_def()->payload, $this->function, true));
			$field = $this->function->field($base, $target->field);
			$this->function->store($field, $rhs());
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
		$this->function->instructions[] = new lowered_cleanup_local($kind, $slot);
		++$this->next_guard;
		return $slot;
	}

	/** Determine the source, retain policy and the concrete payload's destructor. */
	private function write_owner(scalar_place $slot, ast_expression $e, bool $initialize): void
	{
		$source = $drop = $initial = $allocated = null;
		if ($e instanceof ast_index_expression && $e->receiver->type_def() instanceof vector_type_definition && $e->type_def() instanceof shared_record_type_definition) {
			$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::retain, $this->sequence_source($e), null, $initialize);
			return;
		}
		if ($e instanceof ast_index_expression && $e->receiver->type_def() instanceof hash_type_definition && $e->type_def() instanceof owned_callable_type) {
			if ($initialize) $this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::empty, null, null, true);
			$this->hash_read_into($e, $slot);
			return;
		}
		if ($e instanceof ast_callable_reference) {
			$this->owned_function_reference($slot, $e, $initialize);
			return;
		}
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
		if ($e instanceof ast_call_expression && $e->implementation() instanceof ast_function_declaration && Lowered_Declarations::handle($e->type_def()) && $e->reference_origin() === null) {
			if ($initialize) {
				$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::empty, null, null, true);
				$this->scoped(fn() => $this->call($e, $slot));
			} else $this->scoped(function () use ($e, $slot) {
				$source = $this->owner_snapshot(builtin_drop::from($slot->type), $e);
				$this->function->instructions[] = new lowered_owner_write($slot, $slot->type === 'unique' ? owner_opcode::take : owner_opcode::retain, $source, null, false);
			});
			return;
		}
		if (($e instanceof ast_keyed_collection_expression || $e instanceof ast_collection_expression) && $e->record_call !== null
			&& ($owner = $e->type_def()) instanceof shared_record_type_definition && $owner->payload->constructor() === null) {
			$record = $owner->payload;
			$layout = $this->declarations->layout($record, $this->function, true);
			if (!$layout->scalar_fields_only($this->function->layouts) || $record->declaration->method('__destruct') !== null) Scalar_Lowering::unsupported($e);
			$initial = $this->function->place($layout->name);
			$this->initialize_record($initial, $e);
			$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::allocate, null, null, $initialize, $initial, $this->allocated_type($record));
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
				$layout = $this->declarations->layout($type, $this->function, true);
				if ($layout->has_native_fields()) {
					$this->register_owned_layout($layout);
					if ($initialize) $this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::empty, null, null, true);
					$this->scoped(function () use ($slot, $layout, $type) {
						$tmp = $this->function->place($slot->type);
						$this->function->instructions[] = new lowered_owner_write($tmp, owner_opcode::allocate, null, null, true, allocated_type: $this->allocated_type($type), default_layout: $layout);
						$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::from($tmp->type), $tmp);
						++$this->next_guard;
						$this->initialize_fields($this->function->require_owner($tmp, $layout), $type, []);
						$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::take, $tmp, null, false);
					});
					return;
				}
				$initial = $this->function->place($layout->name);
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
		} elseif ($e->type_def() === type_null::instance()) {
			$this->value($e);
			$op = owner_opcode::empty;
		} elseif ($e instanceof ast_struct_default) $op = owner_opcode::empty;
		else Scalar_Lowering::unsupported($e);
		$this->function->instructions[] = new lowered_owner_write($slot, $op, $source, $drop, $initialize, $initial, $allocated);
	}
}
