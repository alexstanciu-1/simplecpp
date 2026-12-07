<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/scalar_ir.php';
require_once __DIR__ . '/expressions.php';
require_once __DIR__ . '/declarations.php';
require_once __DIR__ . '/records.php';
require_once __DIR__ . '/carriers.php';
require_once __DIR__ . '/errors.php';
require_once __DIR__ . '/handlers.php';
require_once __DIR__ . '/boxed.php';
require_once __DIR__ . '/calls.php';
require_once __DIR__ . '/callables.php';
require_once __DIR__ . '/methods.php';
require_once __DIR__ . '/control.php';
require_once __DIR__ . '/collections.php';
require_once __DIR__ . '/hashes.php';
require_once __DIR__ . '/sequences.php';
require_once __DIR__ . '/fixed_arrays.php';
require_once __DIR__ . '/structured.php';
require_once __DIR__ . '/cleanup.php';
require_once __DIR__ . '/strings.php';
require_once __DIR__ . '/owners.php';
require_once __DIR__ . '/object_access.php';
require_once __DIR__ . '/generators.php';

/** Lower a prepared function with its lexical bindings and control destinations. */
final class Scalar_Function_Lowering
{
	use Scalar_Expressions, Lowered_String_Output, Lowered_Owners;
	use Scalar_Calls, Lowered_Methods, Lowered_Object_Views, Lowered_Closures;
	use Structured_Lowering;
	use Lowered_Control, Lowered_Cursors, Lowered_Collections, Lowered_Hashes, Lowered_Sequences, Lowered_Fixed_Arrays;
	use Lowered_Records, Lowered_Carriers, Lowered_Errors, Lowered_Handlers, Lowered_Boxes;

	/** PROPERTIES */
	private scalar_function $function;
	private ?scalar_place $receiver = null;
	private int $next_guard /** uint32 */ = 0;
	/** @var array<int,scalar_place|int|string> Prepared binding identity to storage or immutable operand. */
	private array $locals = [];
	/** @var array<string,scalar_place> Visible lexical aliases. */
	private array $aliases = [];

	/** @var array<int,scalar_signature> Prepared declaration identity to unit signature. */
	private readonly array $signatures;

	/** CONSTRUCTOR */
	/** @param array<int,scalar_signature> $signatures */
	public function __construct(array $signatures, private readonly Lowered_Declarations $declarations)
	{
		$this->signatures = $signatures;
	}

	/** METHODS */
	/** Lower statements in order with storage owned by this invocation. */
	public function body(ast_function_declaration $fn): scalar_function
	{
		$body = $fn->body();
		$body->require_prepared();
		$this->function = new scalar_function($this->signatures[spl_object_id($fn)]);
		$this->signature_layouts($fn);
		if ($fn->has_receiver()) {
			$layout = $this->declarations->layout($fn->parent->definition, $this->function, true);
			$this->receiver = new scalar_place('p' . count($fn->parameters), $layout->name);
		}
		foreach ($fn->parameters as $i => $p) {
			if (isset($this->function->signature->callbacks[$i])) {
				$this->locals[spl_object_id($p)] = new scalar_place("p$i", 'callback');
				continue;
			}
			if (self::error_type($p->type_def()) !== null || $p->type_def() === type_string::instance() || Lowered_Declarations::handle($p->type_def())) {
				$this->locals[spl_object_id($p)] = new scalar_place('p' . $i, $this->function->signature->parameter_types[$i]);
				continue;
			}
			if ($p->mode === passing_mode::value && isset($this->function->signature->parameter_types[$i])) {
				$this->locals[spl_object_id($p)] = $this->function->place($this->function->signature->parameter_types[$i]);
			}
			if ($p->mode !== passing_mode::value) $this->locals[spl_object_id($p)] = new scalar_place('p' . $i, $this->function->signature->parameter_types[$i] ?? 'i64');
		}
		// Reserve local storage for assignments; incoming references already designate their storage.
		foreach ($body->statements as $statement) {
			if ($statement::class !== ast_assignment_statement::class || self::error_type($statement->local_def()->type_def()) !== null || self::carrier_name($statement->local_def()->type_def()) !== null || self::box_kind($statement->local_def()->type_def()) !== null || $statement->local_def()->type_def() === type_string::instance() || Lowered_Declarations::handle($statement->local_def()->type_def()) || $statement->local_def()->type_def() instanceof fixed_array_type) continue;
			if ($statement->local_def()->type_def() === type_uint8::instance()) {
				$this->locals[spl_object_id($statement->local_def())] ??= $this->function->place();
				continue;
			}
			if ($statement->conversion() !== value_conversion::identity
				|| (!Lowered_Declarations::integer($statement->local_def()->type_def()) && $statement->local_def()->type_def() !== type_bool::instance() && !($statement->local_def()->type_def() instanceof record_type_definition))) Scalar_Lowering::unsupported($statement);
			if (!($statement->local_def()->type_def() instanceof record_type_definition)) $this->locals[spl_object_id($statement->local_def())] ??= $this->function->place();
		}
		foreach ($fn->parameters as $i => $p) {
			if (!isset($this->function->signature->callbacks[$i]) && $p->mode === passing_mode::value && self::error_type($p->type_def()) === null && $p->type_def() !== type_string::instance() && !Lowered_Declarations::handle($p->type_def())) $this->initialize($p, 'p' . $i);
		}
		$owned_root = $this->function->signature->indirect_result() || $this->function->signature->owner_result();
		foreach ($body->statements as $s) {
			if ($s instanceof ast_take_statement || $s instanceof ast_try_statement) { $owned_root = true; break; }
			if ($s::class !== ast_local_declaration::class) continue;
			$type = $s->type_def();
			if (self::error_type($type) !== null || self::box_kind($type) !== null || $type instanceof hash_type_definition || $type instanceof generator_type_definition || $type instanceof vector_type_definition || $type === type_string::instance() || Lowered_Declarations::handle($type)
				|| ($type instanceof record_type_definition && isset($this->declarations->destructors[$type->declaration->name()]))) {
				$owned_root = true;
				break;
			}
		}
		$statements = $body->statements;
		if ($fn->is_constructor()) {
			$base = ($statements[0] ?? null) instanceof ast_base_statement ? array_shift($statements)->value : null;
			$this->constructor_entry($fn->parent->definition, $base);
		}
		foreach ($body->scope->declarations as $binding) {
			if ($binding instanceof ast_produced_binding && $binding->parent instanceof ast_take_expression) { $owned_root = true; break; }
		}
		if ($owned_root) {
			$this->begin_flow();
			$this->scoped(fn() => $this->block_statements($body, $statements));
		} else $this->statements($statements);
		if ($this->next_guard > 0) $this->function->instructions = (new Cleanup_Planner())->body($this->function->instructions);
		if (!isset($this->function->return_kind) && $this->function->signature->void) $this->function->return_kind = scalar_return::absent;
		if (!isset($this->function->return_kind)) {
			if (!$fn->is_implicit_entry || !$body->implicit_zero_exit) {
				if (!$this->has_flow && !(($body->statements[array_key_last($body->statements)] ?? null) instanceof ast_throw_statement)) Scalar_Lowering::unsupported($fn);
				$this->function->return_kind = scalar_return::unreachable;
				return $this->function;
			}
			$this->function->return_kind = scalar_return::proven;
			$this->function->return_value = 0;
		}
		return $this->function;
	}

	/** A take output belongs to the prepared lexical block, even when produced in a loop condition. */
	private function block_statements(ast_statement_block $block, ?array $statements = null): void
	{
		foreach ($block->scope->declarations as $binding) {
			if (!$binding instanceof ast_produced_binding || !$binding->parent instanceof ast_take_expression) continue;
			if ($binding->type_def() === type_registry::exception()) $slot = $this->error_slot('exception');
			else {
				if (!in_array($binding->type_def(), [type_int64::instance(), type_bool::instance()], true)) Scalar_Lowering::unsupported($binding);
				$slot = $this->function->place();
				$this->function->store($slot, 0);
			}
			$this->locals[spl_object_id($binding)] = $slot;
		}
		$this->statements($statements ?? $block->statements);
	}

	/** Lower the sequence in the current lexical environment. @param ast_statement[] $statements */
	private function statements(array $statements): void
	{
		foreach ($statements as $statement) {
			if (isset($this->function->return_kind)) Scalar_Lowering::unsupported($statement);
			if ($statement instanceof ast_local_declaration && $statement->type_def() instanceof generator_type_definition) {
				$this->cursor_local($statement);
				continue;
			}
			if ($statement instanceof ast_foreach_statement && $statement->source_value->type_def() instanceof generator_type_definition) {
				$this->cursor_loop($statement);
				continue;
			}
			if ($statement instanceof ast_foreach_statement && $statement->source_value->type_def() instanceof fixed_array_type) {
				$this->fixed_loop($statement);
				continue;
			}
			if ($statement instanceof ast_foreach_statement && $statement->source_value->type_def() === type_vector_int64::instance()) {
				$this->scalar_vector_loop($statement);
				continue;
			}
			if ($statement instanceof ast_foreach_statement && $statement->source_value->type_def() instanceof vector_type_definition) {
				$this->record_vector_loop($statement);
				continue;
			}
			if ($statement instanceof ast_local_declaration && ($kind = self::box_kind($statement->type_def())) !== null) {
				$this->box_local($statement, $kind);
				continue;
			}
			if ($statement::class === ast_assignment_statement::class && ($carrier = self::carrier_name($statement->local_def()->type_def())) !== null) {
				if ($statement->operator !== null) Scalar_Lowering::unsupported($statement);
				$slot = $this->aliases[$statement->name] ?? $this->locals[spl_object_id($statement->local_def())];
				$this->function->store($slot, $this->carrier_value($carrier, $statement->value, $statement->conversion()));
				continue;
			}
			if ($statement::class === ast_assignment_statement::class && self::box_kind($statement->local_def()->type_def()) !== null && $statement->operator === null && $statement->value->type_def() === $statement->local_def()->type_def()) {
				$this->function->define(scalar_opcode::box_assign, [$this->locals[spl_object_id($statement->local_def())], $this->reference($statement->value)]);
				continue;
			}
			if ($statement instanceof ast_append_statement && self::box_kind($statement->receiver->type_def()) !== null) {
				if ($statement->value->type_def() !== type_int64::instance()) Scalar_Lowering::unsupported($statement);
				$this->function->define(scalar_opcode::box_append, [$this->reference($statement->receiver), $this->value($statement->value)]);
				continue;
			}
			if ($statement::class === ast_index_assignment::class && self::box_kind($statement->receiver->type_def()) !== null) {
				$this->box_set($statement);
				continue;
			}
			if ($statement::class === ast_local_declaration::class && $statement->type_def() instanceof hash_type_definition) {
				$this->hash_local($statement);
				continue;
			}
			if ($statement::class === ast_index_assignment::class && $statement->receiver->type_def() instanceof hash_type_definition) {
				$this->hash_store($statement);
				continue;
			}
			if ($statement instanceof ast_foreach_statement && $statement->source_value->type_def() instanceof hash_type_definition) {
				$this->hash_loop($statement);
				continue;
			}
			if ($this->control_statement($statement)) continue;
			if ($statement instanceof ast_delay_statement) {
				$this->function->define(scalar_opcode::timer, [$this->value($statement->value)]);
				continue;
			}
			if ($statement instanceof ast_echo_statement) {
				$this->output($statement);
				continue;
			}
			if ($statement instanceof ast_local_declaration && ($type = self::error_type($statement->type_def())) !== null) {
				$slot = $this->locals[spl_object_id($statement)] = $this->error_slot($type);
				$this->scoped(fn() => $this->function->define(scalar_opcode::error_assign, [$slot, $this->error_value($statement->initializer, $type)]));
				continue;
			}
			if ($statement instanceof ast_assignment_statement && ($type = self::error_type($statement->local_def()->type_def())) !== null && $statement->operator === null) {
				$slot = $this->locals[spl_object_id($statement->local_def())];
				$this->scoped(fn() => $this->function->define(scalar_opcode::error_assign, [$slot, $this->error_value($statement->value, $type)]));
				continue;
			}
			if ($statement instanceof ast_take_statement) {
				$this->take_scalar($statement->value);
				continue;
			}
			if ($statement instanceof ast_try_statement) {
				$this->try_statement($statement);
				continue;
			}
			if ($statement instanceof ast_rethrow_statement) {
				$this->function->define(scalar_opcode::pending_rethrow, [end($this->caught) ?: Scalar_Lowering::unsupported($statement)]);
				continue;
			}
			if ($statement instanceof ast_throw_statement) {
				$operand = $statement->operation->operand;
				if (!$operand instanceof ast_new_expression || $operand->type_def() !== type_registry::exception() || !($operand->arguments[0] ?? null) instanceof ast_string_expression) {
					$this->scoped(fn() => $this->function->define(scalar_opcode::error_throw, [$this->error_value($operand, 'exception')]));
					continue;
				}
				$this->function->instructions[] = new lowered_throw($statement);
				continue;
			}
			if ($statement instanceof ast_local_declaration) unset($this->aliases[$statement->declaration_key()]);
			if ($statement::class === ast_local_declaration::class && $statement->type_def() instanceof lambda_type_definition && $statement->initializer instanceof ast_lambda_expression) {
				$this->locals[spl_object_id($statement)] = $this->closure($statement->initializer);
				continue;
			}
			if ($statement instanceof ast_local_declaration && ($carrier = self::carrier_name($statement->type_def())) !== null) {
				$place = $this->function->place($carrier);
				$this->locals[spl_object_id($statement)] = $place;
				$this->function->store($place, $this->carrier_value($carrier, $statement->initializer, $statement->initialization()));
				continue;
			}
			if ($statement::class === ast_local_declaration::class && (Lowered_Declarations::integer($statement->type_def()) || $statement->type_def() === type_bool::instance())
				&& $statement->initialization() === value_conversion::identity) {
				$this->initialize($statement, $this->value($statement->initializer));
			} elseif ($statement::class === ast_local_declaration::class && $statement->type_def() === type_uint8::instance()) {
				$this->initialize($statement, $this->byte_operand($statement->initializer, $statement->initialization()));
			} elseif ($statement::class === ast_local_declaration::class && Lowered_Declarations::handle($statement->type_def())) {
				$this->owner_local($statement);
			} elseif ($statement::class === ast_assignment_statement::class && Lowered_Declarations::handle($statement->local_def()->type_def()) && $statement->operator === null) {
				$this->write_owner($this->aliases[$statement->name] ?? $this->locals[spl_object_id($statement->local_def())], $statement->value, false);
			} elseif ($statement::class === ast_local_declaration::class && $statement->type_def() === type_string::instance()) {
				$place = $this->function->place('string');
				$this->initialize_string($place, $statement->initializer);
				$this->locals[spl_object_id($statement)] = $place;
			} elseif ($statement::class === ast_local_declaration::class && $statement->type_def() instanceof record_type_definition) {
				$record = $statement->type_def()->declaration;
				if (isset($this->declarations->destructors[$record->name()])) {
					if ($this->function->region === null) Scalar_Lowering::unsupported($statement);
					if ($record->fields) {
						$layout = $this->declarations->layout($statement->type_def(), $this->function, true);
						if (in_array('shared', $layout->fields, true)) Scalar_Lowering::unsupported($statement);
						$place = $this->function->place($layout->name);
						$this->initialize_record($place, $statement->initializer);
						$this->locals[spl_object_id($statement)] = $place;
					} elseif (!$statement->initializer instanceof ast_struct_default) Scalar_Lowering::unsupported($statement);
					$drop = $this->declarations->destructors[$record->name()];
					$this->function->destructors[$drop->record] = $drop;
					$this->function->instructions[] = new lowered_cleanup_local($drop, $record->fields ? $place : new scalar_place('guard' . $this->next_guard, $drop->record));
					++$this->next_guard;
					continue;
				}
				$layout = $this->declarations->layout($statement->type_def(), $this->function);
				$place = $this->function->place($layout->name);
				$this->locals[spl_object_id($statement)] = $place;
				$this->initialize_record($place, $statement->initializer);
			} elseif ($statement::class === ast_local_declaration::class && $statement->type_def() instanceof fixed_array_type) {
				$this->fixed_local($statement);
			} elseif ($statement instanceof ast_assignment_statement && $statement->local_def()->type_def() instanceof fixed_array_type && $statement->operator === null) {
				$this->fixed_initialize($this->locals[spl_object_id($statement->local_def())], $statement->local_def()->type_def(), $statement->value);
			} elseif ($statement::class === ast_index_assignment::class && $statement->receiver->type_def() instanceof fixed_array_type) {
				$base = $this->fixed_source($statement->receiver);
				$type = $statement->receiver->type_def();
				$slot = $this->fixed_element($base, $type, $this->value($statement->index));
				if ($type->element instanceof fixed_array_type) $this->fixed_initialize($slot, $type->element, $statement->value);
				else $this->function->define(scalar_opcode::byte_store, [$slot, $this->byte_operand($statement->value, $statement->conversion())]);
			} elseif ($statement instanceof ast_field_assignment) {
				$this->assign_field($statement);
			} elseif ($statement::class === ast_local_declaration::class && $statement->type_def() === type_vector_int64::instance()) {
				$this->vector_local($statement);
			} elseif ($statement instanceof ast_append_statement && $statement->receiver->type_def() === type_vector_int64::instance()) {
				$slot = $this->pack($statement->receiver);
				if (!$slot instanceof scalar_place || $statement->conversion() !== value_conversion::identity) Scalar_Lowering::unsupported($statement);
				$this->function->define(scalar_opcode::vector_append, [$slot, $this->value($statement->value)]);
			} elseif ($statement::class === ast_local_declaration::class && $statement->type_def() instanceof vector_type_definition) {
				$this->sequence_local($statement);
			} elseif (($statement instanceof ast_append_statement || $statement::class === ast_index_assignment::class)
				&& ($type = $statement->receiver->type_def()) instanceof vector_type_definition && $type !== type_vector_int64::instance()) {
				if ($statement->conversion() !== value_conversion::identity) Scalar_Lowering::unsupported($statement);
				$base = $this->sequence_source($statement->receiver);
				$index = $statement instanceof ast_index_assignment ? $this->value($statement->index) : 0;
				$this->sequence_op($statement instanceof ast_index_assignment ? sequence_action::set : sequence_action::append,
					$type, $base, $this->sequence_source($statement->value), $index);
			} elseif ($statement instanceof ast_local_alias && (Lowered_Declarations::handle($statement->type_def()) || in_array($statement->type_def(), [type_int64::instance(), type_string::instance()], true))) {
				$this->aliases[$statement->declaration_key()] = $this->reference($statement->initializer);
			} elseif ($statement::class === ast_assignment_statement::class && $statement->local_def()->type_def() === type_string::instance()
				&& $statement->conversion() === value_conversion::identity) {
				$this->string_assignment($statement);
			} elseif ($statement::class === ast_assignment_statement::class) {
				$place = $this->aliases[$statement->name] ?? $this->locals[spl_object_id($statement->local_def())];
				if ($place instanceof scalar_place && in_array($place->type, ['vector', 'hash_int64'], true)
					&& $statement->operator === null && $statement->conversion() === value_conversion::identity) {
					$this->function->define(scalar_opcode::collection_assign, [$place, $this->reference($statement->value)]);
					continue;
				}
				if ($statement->local_def()->type_def() === type_uint8::instance() && $statement->operator === null) {
					$this->function->store($place, $this->byte_operand($statement->value, $statement->conversion()));
					continue;
				}
				if ($statement->conversion() !== value_conversion::identity) Scalar_Lowering::unsupported($statement);
				if ($statement->operator === null) $value = $this->value($statement->value);
				else {
					if ($statement->execution_type() !== type_int64::instance() || ($statement->left_conversion() | $statement->write_back()) !== value_conversion::identity) Scalar_Lowering::unsupported($statement);
					$op = match ($statement->operator) {
						binary_operator::add => scalar_opcode::add,
						binary_operator::subtract => scalar_opcode::subtract,
						binary_operator::multiply => scalar_opcode::multiply,
						default => Scalar_Lowering::unsupported($statement),
					};
					$previous = $this->function->load($place);
					$value = $this->function->define($op, [$previous, $this->value($statement->value)]);
				}
				$this->function->store($place, $value);
			} elseif ($statement::class === ast_index_assignment::class && $statement->receiver->type_def() === type_string::instance()) {
				$place = $this->reference($statement->receiver);
				$index = $this->value($statement->index);
				$value = $this->byte_operand($statement->value, $statement->conversion());
				$this->function->define(scalar_opcode::string_set, [$place, $index, $value]);
			} elseif ($statement::class === ast_index_assignment::class && $statement->conversion() === value_conversion::identity) {
				$slot = $this->pack($statement->receiver);
				$this->function->define($slot instanceof scalar_place ? scalar_opcode::vector_set : scalar_opcode::pack_set, [$slot, $this->value($statement->index), $this->value($statement->value)]);
			} elseif ($statement instanceof ast_return_statement && $statement->value === null && $this->function->signature->void) {
				$this->function->return_kind = scalar_return::absent;
			} elseif ($statement instanceof ast_call_statement) {
				$this->scoped_call_statement($statement->value);
			} elseif ($statement instanceof ast_return_statement && $statement->value !== null) {
				if ($this->function->signature->return_origin !== null) {
					$this->function->return_value = $this->reference($statement->value);
					$this->function->return_kind = scalar_return::reference;
					continue;
				}
				if (in_array($this->function->signature->output, ['result_int64', 'exception'], true)) {
					$this->function->return_value = $this->error_value($statement->value, $this->function->signature->output);
					$this->function->return_kind = scalar_return::result;
					continue;
				}
				if (self::carrier_layout_name($this->function->signature->output)) {
					$this->function->return_value = $this->carrier_value($this->function->signature->output, $statement->value, $statement->conversion());
					$this->function->return_kind = scalar_return::integer;
					continue;
				}
				if ($this->function->signature->owner_result()) {
					$this->function->return_value = $this->owner_snapshot(builtin_drop::from($this->function->signature->output), $statement->value);
					$this->function->return_kind = scalar_return::owner;
					continue;
				}
				if ($this->function->signature->string_result()) {
					$this->function->return_value = $this->string_operand($statement->value);
					$this->function->return_kind = scalar_return::string;
					continue;
				}
				$this->function->return_value = $this->value($statement->value);
				$this->function->return_kind = match ($statement->conversion()) {
					value_conversion::identity => scalar_return::integer,
					value_conversion::integer_checked => scalar_return::checked,
					value_conversion::integer_proven => scalar_return::proven,
					default => Scalar_Lowering::unsupported($statement),
				};
			} else Scalar_Lowering::unsupported($statement);
		}
	}

	/** Initialize a named binding at its declaration or parameter entry. */
	private function initialize(ast_local_binding $binding, int|string $value): void
	{
		$id = spl_object_id($binding);
		$target = $this->locals[$id] ?? null;
		if ($this->has_flow && $target === null) $target = $this->locals[$id] = $this->function->place();
		if ($target instanceof scalar_place) $this->function->store($target, $value);
		else {
			$this->locals[$id] = $value;
			if (Lowered_Declarations::integer($binding->type_def()) || in_array($binding->type_def(), [type_bool::instance(), type_uint8::instance()], true)) $this->unplaced[$id] = true;
		}
	}

}
