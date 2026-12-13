<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../named_record_return.php';

require_once __DIR__ . '/scalar_ir.php';
require_once __DIR__ . '/expressions.php';
require_once __DIR__ . '/declarations.php';
require_once __DIR__ . '/records.php';
require_once __DIR__ . '/optional_records.php';
require_once __DIR__ . '/returns.php';
require_once __DIR__ . '/carriers.php';
require_once __DIR__ . '/errors.php';
require_once __DIR__ . '/handlers.php';
require_once __DIR__ . '/boxed.php';
require_once __DIR__ . '/calls.php';
require_once __DIR__ . '/callables.php';
require_once __DIR__ . '/methods.php';
require_once __DIR__ . '/control.php';
require_once __DIR__ . '/collections.php';
require_once __DIR__ . '/foreach.php';
require_once __DIR__ . '/parallel.php';
require_once __DIR__ . '/hashes.php';
require_once __DIR__ . '/sequences.php';
require_once __DIR__ . '/fixed_arrays.php';
require_once __DIR__ . '/structured.php';
require_once __DIR__ . '/cleanup.php';
require_once __DIR__ . '/strings.php';
require_once __DIR__ . '/runtime_calls.php';
require_once __DIR__ . '/owners.php';
require_once __DIR__ . '/object_access.php';
require_once __DIR__ . '/generators.php';
require_once __DIR__ . '/storage.php';
require_once __DIR__ . '/position_index.php';
require_once __DIR__ . '/dump.php';

/** Lower a prepared function with its lexical bindings and control destinations. */
final class Scalar_Function_Lowering
{
	use Scalar_Expressions, Lowered_String_Output, Lowered_Owners;
	use Lowered_Runtime_Calls, Scalar_Calls, Lowered_Methods, Lowered_Object_Views, Lowered_Closures;
	use Structured_Lowering, Lowered_Parallel, Lowered_Foreach;
	use Lowered_Control, Lowered_Cursors, Lowered_Collections, Lowered_Hashes, Lowered_Sequences, Lowered_Fixed_Arrays;
	use Lowered_Returns, Lowered_Records, Lowered_Carriers, Lowered_Errors, Lowered_Handlers, Lowered_Boxes;
	use Lowered_Optional_Records;
	use Lowered_Storage, Lowered_Dumps;

	/** PROPERTIES */
	private scalar_function $function;
	private ?Destination_Plan $destination = null;
	private ?type_definition $native_return_storage = null;
	private ?type_definition $word_result = null;
	private ?scalar_place $receiver = null;
	private ?scalar_place $receiver_control = null;
	private ?scalar_place $exception_receiver = null;
	private ?ast_local_declaration $byte_view_length = null;
	private ?string $byte_view = null;
	private ?ast_return_statement $transfer_return = null;
	private int $next_guard /** uint32 */ = 0;
	/** @var array<int,scalar_place|int|string> Prepared binding identity to storage or immutable operand. */
	private array $locals = [];
	/** @var array<string,scalar_place> Visible lexical aliases. */
	private array $aliases = [];

	/** @var array<int,scalar_signature> Prepared declaration identity to unit signature. */
	private readonly array $signatures;

	/** CONSTRUCTOR */
	/** @param array<int,scalar_signature> $signatures @param array<int,int> $file_slots */
	public function __construct(array $signatures, private readonly Lowered_Declarations $declarations, private readonly array $file_slots = [])
	{
		$this->signatures = $signatures;
	}

	/** METHODS */
	/** Materialize a no-argument owner constructor with the ordinary allocation and unwind rules. */
	public function owner_factory(scalar_signature $signature, ast_new_expression $init): scalar_function
	{
		$this->function = new scalar_function($signature);
		$this->begin_flow();
		$this->scoped(function () use ($init) {
			$this->route_return(scalar_return::owner, $this->owner_snapshot(builtin_drop::shared, $init));
		});
		$this->function->instructions = (new Cleanup_Planner())->body($this->function->instructions);
		$this->function->return_kind = scalar_return::unreachable;
		return $this->function;
	}

	/** Lower statements in order with storage owned by this invocation. */
	public function body(ast_function_declaration $fn, ?Destination_Plan $destination = null, ?scalar_signature $signature = null): scalar_function
	{
		$this->destination = $destination;
		$body = $fn->body();
		$body->require_prepared();
		$this->function = new scalar_function($signature ?? $this->signatures[spl_object_id($fn)]);
		$this->native_return_storage = $this->function->signature->native_result_storage;
		if (!$fn->is_implicit_entry && !$fn->returns_reference && (self::word_scalar($fn->return_type_def()) || Lowered_Declarations::integer($fn->return_type_def()) || $fn->return_type_def() === type_null::instance())) $this->word_result = $fn->return_type_def();
		$this->signature_layouts($fn);
		if ($fn->has_receiver() && $fn->parent instanceof ast_enum_declaration) $this->receiver = new scalar_place('p' . count($fn->parameters));
		elseif ($fn->has_receiver()) {
			$layout = $this->declarations->layout($fn->parent->definition, $this->function, true);
			$index = count($fn->parameters);
			if ($fn->takes_receiver_control()) $this->receiver_control = new scalar_place('p' . $index++, 'shared');
			if ($fn->parent->definition->exception_descendant()) {
				$this->exception_receiver = new scalar_place('p' . $index, 'exception');
				$this->receiver = $this->function->require_owner($this->exception_receiver, $layout);
			} else $this->receiver = new scalar_place('p' . $index, $layout->name);
		}
		foreach ($fn->parameters as $i => $p) {
			if ($p->type_def() instanceof generator_type_definition) {
				$this->locals[spl_object_id($p)] = new scalar_place("p$i", 'cursor_frame');
				continue;
			}
			if ($p->type_def() instanceof nullable_record_type_definition) {
				$this->bind_optional_record_parameter($p, $i);
				continue;
			}
			if (isset($this->function->signature->callbacks[$i])) {
				$this->locals[spl_object_id($p)] = new scalar_place("p$i", 'callback');
				continue;
			}
			if ($p->type_def() instanceof callback_view_type || in_array($this->function->signature->inputs[$i], ['snapshot', 'view'], true) || $p->type_def() instanceof segment_type || self::error_type($p->type_def()) !== null || $p->type_def() === type_string::instance() || Lowered_Declarations::handle($p->type_def())) {
				$this->locals[spl_object_id($p)] = new scalar_place('p' . $i, $this->function->signature->parameter_types[$i] ?? 'i64');
				continue;
			}
			if ($p->mode === passing_mode::value && $p->type_def() === type_float64::instance()) {
				$this->locals[spl_object_id($p)] = $this->function->place('f64');
			} elseif ($p->mode === passing_mode::value && isset($this->function->signature->parameter_types[$i])) {
				$this->locals[spl_object_id($p)] = $this->function->place($this->function->signature->parameter_types[$i]);
			}
			if ($p->mode !== passing_mode::value) $this->locals[spl_object_id($p)] = new scalar_place('p' . $i, $this->function->signature->parameter_types[$i] ?? 'i64');
		}
		// Reserve local storage for assignments; incoming references already designate their storage.
		foreach ($body->statements as $statement) {
			if ($statement::class !== ast_assignment_statement::class || self::error_type($statement->local_def()->type_def()) !== null || self::native_value($statement->local_def()->type_def()) || $statement->local_def()->type_def() === type_vector_string::instance() || $statement->local_def()->type_def() instanceof type_nullable_string || self::carrier_name($statement->local_def()->type_def()) !== null || self::box_kind($statement->local_def()->type_def()) !== null || $statement->local_def()->type_def() === type_string::instance() || Lowered_Declarations::handle($statement->local_def()->type_def()) || $statement->local_def()->type_def() instanceof fixed_array_type) continue;
			if ($statement->local_def()->type_def() instanceof vector_type_definition || $statement->local_def()->type_def() instanceof hash_type_definition) continue;
			if (self::record_carrier($statement->local_def()->type_def()) || self::owner_optional($statement->local_def()->type_def()) !== null) continue;
			if ($statement->local_def()->type_def() instanceof record_type_definition
				&& $statement->value->type_def() instanceof record_result_type_definition
				&& $statement->conversion() === (value_conversion::EXTRACT | value_conversion::identity)) continue;
			if ($statement->local_def()->type_def() instanceof type_uint64) {
				$this->locals[spl_object_id($statement->local_def())] ??= $this->function->place('u64');
				continue;
			}
			if (self::narrow_integer($statement->local_def()->type_def()) || in_array($statement->local_def()->type_def(), [type_uint8::instance(), type_float64::instance()], true)) {
				$this->locals[spl_object_id($statement->local_def())] ??= $this->function->place($statement->local_def()->type_def() === type_float64::instance() ? 'f64' : 'i64');
				continue;
			}
			if ($statement->local_def()->type_def() === type_int64::instance()) {
				$this->locals[spl_object_id($statement->local_def())] ??= $this->function->place();
				continue;
			}
			if ($statement->conversion() !== value_conversion::identity
				|| (!Lowered_Declarations::integer($statement->local_def()->type_def()) && !in_array($statement->local_def()->type_def(), [type_bool::instance(), type_null::instance()], true) && !($statement->local_def()->type_def() instanceof record_type_definition))) Scalar_Lowering::unsupported($statement);
			if (!($statement->local_def()->type_def() instanceof record_type_definition)) $this->locals[spl_object_id($statement->local_def())] ??= $this->function->place();
		}
		foreach ($fn->parameters as $i => $p) {
			if ($p->type_def() instanceof generator_type_definition) continue;
			if (!$p->type_def() instanceof callback_view_type && !in_array($this->function->signature->inputs[$i], ['snapshot', 'view'], true) && !isset($this->function->signature->callbacks[$i]) && $p->mode === passing_mode::value && !$p->type_def() instanceof segment_type && self::error_type($p->type_def()) === null && $p->type_def() !== type_string::instance() && !Lowered_Declarations::handle($p->type_def())) $this->initialize($p, 'p' . $i);
		}
		$parameter_drops = [];
		foreach ($fn->parameters as $p) {
			$type = $p->type_def();
			if ($p->mode === passing_mode::value && $type instanceof generator_type_definition) {
				$parameter_drops[] = new lowered_cleanup_local($this->cursor_contract($type), $this->locals[spl_object_id($p)]);
				continue;
			}
			if ($p->mode !== passing_mode::value || !$type instanceof record_type_definition) continue;
			$drop = $this->declarations->destructors[$type->declaration->name()] ?? null;
			if ($drop !== null && !Lowered_Declarations::managed_record($type)) {
				$this->function->destructors[$drop->record] = $drop;
				$parameter_drops[] = new lowered_cleanup_local($drop, $this->locals[spl_object_id($p)]);
			}
		}
		$pack_index = $fn->variadic_slot();
		$mutable_pack = $pack_index !== null && $this->function->signature->inputs[$pack_index] === 'pack' && !$fn->parameters[$pack_index]->is_readonly_pack();
		// Invoking a callback with value storage can create guards even in a scalar-only body.
		$owned_root = $mutable_pack || in_array('snapshot', $this->function->signature->inputs, true) || $parameter_drops
			|| $this->function->signature->indirect_result() || $this->function->signature->owner_result();
		if (!$owned_root) {
			foreach ($this->function->signature->callbacks as $contract) {
				if (!in_array('snapshot', $contract->inputs, true)) continue;
				$owned_root = true;
				break;
			}
		}
		foreach ($body->statements as $s) {
			// A forwarded reference survives the call. Its argument temporaries belong to this function.
			if (($fn->returns_reference || $fn->is_async) && $s instanceof ast_return_statement && $s->value instanceof ast_call_expression) {
				$owned_root = true;
				break;
			}
			if ($s instanceof ast_take_statement || $s instanceof ast_try_statement) {
				$owned_root = true;
				break;
			}
			if ($s::class !== ast_local_declaration::class) continue;
			$type = $s->type_def();
			if (self::record_carrier($type) || self::owner_optional($type) !== null || Lowered_Declarations::managed_record($type) || self::native_value($type) || $type instanceof type_nullable_json_parse_error || $type instanceof type_json_pull_reader || $type instanceof type_nullable_string || self::error_type($type) !== null || self::box_kind($type) !== null || $type instanceof hash_type_definition || $type instanceof generator_type_definition || $type instanceof vector_type_definition || $type === type_string::instance() || Lowered_Declarations::handle($type)
				|| ($type instanceof record_type_definition && isset($this->declarations->destructors[$type->declaration->name()]))) {
				$owned_root = true;
				break;
			}
		}
		$statements = $body->statements;
		if ($body instanceof ast_function_body && !$fn->is_async) $this->byte_view_length = $body->byte_view_length;
		if ($body instanceof ast_function_body && named_record_return($body, (bool)($this->function->layouts[$this->function->signature->output]->subobject_drops ?? [])) !== null) $this->transfer_return = $statements[array_key_last($statements)];
		if ($fn->is_constructor()) {
			$base = ($statements[0] ?? null) instanceof ast_base_statement ? array_shift($statements)->value : null;
			$this->constructor_entry($fn->parent->definition, $base);
		}
		foreach ($body->scope->declarations as $binding) {
			if ($binding instanceof ast_produced_binding && $binding->parent instanceof ast_take_expression) {
				$owned_root = true;
				break;
			}
		}
		if ($owned_root || ($fn->is_implicit_entry && $this->file_slots)) {
			$this->begin_flow();
			$this->scoped(function () use ($body, $statements, $parameter_drops, $mutable_pack, $pack_index, $fn) {
				if ($fn->is_implicit_entry && $this->file_slots) {
					$count = count($this->file_slots);
					$states = $this->function->place('bytes_' . $count);
					$prior = $this->function->place('file_link');
					$this->function->define(scalar_opcode::bytes_zero, [$states, $count]);
					$this->function->define(scalar_opcode::file_enter, [$prior, $states]);
					$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::file_invocation, $prior);
					++$this->next_guard;
				}
				if ($mutable_pack) $this->copy_mutable_pack($fn->parameters[$pack_index], $pack_index);
				foreach ($parameter_drops as $guard) {
					$this->function->instructions[] = $guard;
					++$this->next_guard;
				}
				$this->block_statements($body, $statements);
			});
		} else $this->statements($statements);
		if ($this->next_guard > 0) $this->function->instructions = (new Cleanup_Planner())->body($this->function->instructions);
		if (!isset($this->function->return_kind) && $this->function->signature->void) {
			$this->function->return_kind = $this->function->signature->noreturn ? scalar_return::unreachable : scalar_return::absent;
		}
		if (!isset($this->function->return_kind)) {
			if (!$fn->is_implicit_entry || !$body->implicit_zero_exit) {
				$last = $body->statements[array_key_last($body->statements)] ?? null;
				if (!$this->has_flow && !$last instanceof ast_throw_statement && !($last instanceof ast_call_statement && $last->value->type_def() instanceof type_never)) Scalar_Lowering::unsupported($fn);
				$this->function->return_kind = scalar_return::unreachable;
				return $this->function;
			}
			$this->function->return_kind = scalar_return::proven;
			$this->function->return_value = 0;
		}
		return $this->function;
	}

	/**
	 * A take output belongs to the prepared lexical block, even when produced in a loop condition.
	 * @param ast_statement[]|null $statements
	 */
	private function block_statements(ast_statement_block $block, ?array $statements = null): void
	{
		foreach ($block->scope->declarations as $binding) {
			if (!$binding instanceof ast_produced_binding || !$binding->parent instanceof ast_take_expression) continue;
			if ($binding->type_def() === type_registry::exception()) $slot = $this->native_value_slot('exception');
			elseif (self::native_handle($binding->type_def())) $slot = $this->opaque_slot($binding->type_def());
			elseif ($binding->type_def() instanceof record_type_definition
				&& $binding->parent->input->type_def() instanceof record_result_type_definition) {
				$slot = $this->take_record_output($binding);
			} elseif ($binding->type_def() instanceof shared_record_type_definition
				&& $binding->parent->input->type_def() instanceof record_result_type_definition) {
				$slot = $this->function->place('shared');
				$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::empty, null, null, true);
				$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::shared, $slot);
				++$this->next_guard;
			} elseif (($box = self::box_kind($binding->type_def())) !== null) {
				$slot = $this->function->place($box->value);
				$this->function->define(scalar_opcode::box_null, [$slot]);
				$this->function->instructions[] = new lowered_cleanup_local($box, $slot);
				++$this->next_guard;
			} elseif ($binding->type_def() === type_vector_string::instance()) $slot = $this->string_vector_slot();
			elseif ($binding->type_def() === type_string::instance()) $slot = $this->string_literal_slot('');
			elseif ($binding->type_def() === type_float64::instance()) $slot = $this->function->place('f64');
			else {
				if (!in_array($binding->type_def(), [type_int64::instance(), type_bool::instance()], true)) Scalar_Lowering::unsupported($binding);
				$slot = $this->function->place();
				$this->function->store($slot, 0);
			}
			$this->locals[spl_object_id($binding)] = $slot;
		}
		$this->statements($statements ?? $block->statements);
	}

	/** Lower the sequence in the current lexical environment. @param ast_statement[]|null $statements */
	private function statements(array $statements): void
	{
		foreach ($statements as $statement) {
			if (isset($this->function->return_kind)) Scalar_Lowering::unsupported($statement);
			$plain_local = $statement::class === ast_local_declaration::class || $statement instanceof ast_assignment_snapshot;
			if ($statement === $this->byte_view_length) {
				$field = $statement->initializer->arguments[0];
				$this->byte_view = $this->function->define(scalar_opcode::byte_view, [$this->reference($field)]);
			}
			if ($statement instanceof ast_destructure_source) {
				$this->locals[spl_object_id($statement)] = $this->destructure_source($statement);
				continue;
			}
			if ($statement::class === ast_local_declaration::class && $statement->type_def() instanceof position_index_type) {
				$call = $statement->initializer;
				$ids = $call->arguments[0];
				$key = $ids->type_def()->write_type();
				$index = $this->function->temporary_place('position_index');
				$storage = $key === type_int64::instance() ? $this->scalar_collection_operand($ids) : $this->sequence_source($ids);
				$strategy = $this->value($call->arguments[1]);
				$budget = isset($call->arguments[2]) ? $this->value($call->arguments[2]) : null;
				$this->function->instructions[] = new lowered_position_index($index, $storage, $key->name, $strategy, $budget);
				$this->locals[spl_object_id($statement)] = $index;
				continue;
			}
			if (($writes = $this->destination?->writes($statement)) !== null) {
				if ($writes) $this->destination_append($statement, $writes);
				continue;
			}
			if ($statement instanceof ast_local_declaration && $statement->type_def() instanceof generator_type_definition) {
				$this->locals[spl_object_id($statement)] = $this->open_cursor($statement->initializer);
				continue;
			}
			if ($statement instanceof ast_foreach_statement) {
				$this->foreach_statement($statement);
				continue;
			}
			if ($statement instanceof ast_local_declaration && self::record_carrier($statement->type_def())) {
				$this->optional_record_local($statement);
				continue;
			}
			if ($statement::class === ast_assignment_statement::class && self::record_carrier($statement->local_def()->type_def())) {
				if ($statement->operator !== null) Scalar_Lowering::unsupported($statement);
				$this->write_optional_record($this->optional_record_binding($statement->local_def()),
					$statement->value, $statement->conversion());
				continue;
			}
			if ($statement instanceof ast_local_declaration && self::native_value($type = $statement->type_def())) {
				$slot = $this->locals[spl_object_id($statement)] = $this->opaque_slot($type);
				if (self::native_collection($type) && $statement->initializer instanceof ast_collection_expression && !$statement->initializer->elements) continue;
				$this->scoped(fn() => $this->write_native_value($slot, $type, $statement->initializer, $statement->initialization()));
				continue;
			}
			if ($statement::class === ast_assignment_statement::class && $statement->operator === binary_operator::concatenate
				&& ($carrier_type = $statement->local_def()->type_def()) instanceof carrier_type_definition && $carrier_type->payload_type === type_string::instance()) {
				$this->scoped(fn() => $this->append_carried_string($statement, $carrier_type));
				continue;
			}
			if ($statement::class === ast_assignment_statement::class && $statement->operator !== null
				&& ($type = $statement->local_def()->type_def()) instanceof carrier_type_definition
				&& ($type instanceof type_result_int64 || $type instanceof type_result_float64)) {
				$slot = $this->aliases[$statement->name] ?? $this->locals[spl_object_id($statement->local_def())];
				$this->scoped(fn() => $this->scalar_compound($statement, $slot, $type->payload_type, native_result: $type));
				continue;
			}
			if ($statement::class === ast_assignment_statement::class && self::native_value($type = $statement->local_def()->type_def())) {
				$slot = $this->aliases[$statement->name] ?? $this->locals[spl_object_id($statement->local_def())];
				$write = fn() => $this->write_native_value($slot, $type, $statement->value, $statement->conversion());
				if ($statement->operator === binary_operator::coalesce && self::nullable_native_vector($type)) $this->write_absent_carrier($slot, $write);
				elseif ($statement->operator === null) $this->scoped($write);
				else Scalar_Lowering::unsupported($statement);
				continue;
			}
			if ($statement instanceof ast_local_declaration && $statement->type_def() instanceof type_nullable_json_parse_error) {
				if ($statement->initialization() !== value_conversion::empty_carrier || $statement->initializer->type_def() !== type_null::instance()) Scalar_Lowering::unsupported($statement);
				$this->value($statement->initializer);
				$this->locals[spl_object_id($statement)] = $this->opaque_slot($statement->type_def());
				continue;
			}
			if ($statement instanceof ast_local_declaration && ($type = $statement->type_def()) instanceof type_json_pull_reader) {
				$source = $statement->initializer;
				if ($source instanceof ast_call_expression && ($fn = $this->runtime_binding($source, $type)) !== null) {
					$place = $this->function->place('json_pull_reader');
					$this->function->instructions[] = $this->runtime_call($fn, $source, $place);
					$this->reader_live($place);
				} else $place = $this->reader_copy($type, $this->reference($source));
				$this->locals[spl_object_id($statement)] = $place;
				continue;
			}
			if ($statement instanceof ast_local_declaration && $statement->type_def() instanceof type_nullable_string) {
				$slot = $this->locals[spl_object_id($statement)] = $this->native_value_slot('nullable_string');
				$this->scoped(fn() => $this->write_nullable_string($slot, $statement->initializer, $statement->initialization()));
				continue;
			}
			if ($statement::class === ast_assignment_statement::class && $statement->local_def()->type_def() instanceof type_nullable_string) {
				$slot = $this->aliases[$statement->name] ?? $this->locals[spl_object_id($statement->local_def())];
				if ($statement->operator === binary_operator::coalesce) {
					$this->write_absent_carrier($slot, fn() => $this->write_nullable_string($slot, $statement->value, $statement->conversion()));
				} elseif ($statement->operator === null) {
					$this->scoped(fn() => $this->write_nullable_string($slot, $statement->value, $statement->conversion()));
				} else Scalar_Lowering::unsupported($statement);
				continue;
			}
			if ($statement instanceof ast_local_declaration && ($kind = self::box_kind($statement->type_def())) !== null) {
				$this->box_local($statement, $kind);
				continue;
			}
			if ($statement::class === ast_assignment_statement::class && ($carrier = self::carrier_name($statement->local_def()->type_def())) !== null) {
				$slot = $this->aliases[$statement->name] ?? $this->locals[spl_object_id($statement->local_def())];
				if ($statement->operator === binary_operator::coalesce) {
					$this->write_absent_carrier($slot, fn() => $this->function->store($slot, $this->carrier_value($carrier, $statement->value, $statement->conversion())));
					continue;
				}
				if ($statement->operator !== null) {
					if ($statement->left_conversion() !== (value_conversion::EXTRACT | value_conversion::identity)
						|| $statement->write_back() !== (value_conversion::WRAP | value_conversion::identity)) Scalar_Lowering::unsupported($statement);
					$this->scalar_compound($statement, $this->function->field($slot, 'payload'), $statement->local_def()->type_def()->payload_type, $slot);
					$this->function->store($this->function->field($slot, 'present'), 1);
					continue;
				}
				$this->function->store($slot, $this->carrier_value($carrier, $statement->value, $statement->conversion()));
				continue;
			}
			if ($statement instanceof ast_property_compound && $statement->operator === binary_operator::coalesce
				&& $statement->target instanceof ast_field_expression && $statement->target->key_write_root === null
				&& (($carrier = self::carrier_name($statement->target->type_def())) !== null || $statement->target->type_def() instanceof type_nullable_string)) {
				$this->scoped(function () use ($statement, $carrier) {
					$slot = $this->collection_place($statement->target);
					$this->write_absent_carrier($slot, function () use ($statement, $slot, $carrier) {
						if ($carrier === null) $this->write_nullable_string($slot, $statement->value, $statement->conversion());
						else $this->function->store($slot, $this->carrier_value($carrier, $statement->value, $statement->conversion()));
					});
				});
				continue;
			}
			if ($statement::class === ast_assignment_statement::class && self::box_kind($statement->local_def()->type_def()) !== null && $statement->operator === null && $statement->value->type_def() === $statement->local_def()->type_def()) {
				$this->scoped(fn() => $this->function->define(scalar_opcode::box_assign, [$this->locals[spl_object_id($statement->local_def())], $this->box_operand($statement->value)]));
				continue;
			}
			if ($statement::class === ast_assignment_statement::class && ($kind = self::box_kind($statement->local_def()->type_def())) !== null && $statement->operator === null) {
				$this->scoped(function () use ($statement, $kind) {
					$temp = $this->boxed_input($kind, $statement->value, $statement->conversion());
					$this->function->define(scalar_opcode::box_assign, [$this->locals[spl_object_id($statement->local_def())], $temp]);
				});
				continue;
			}
			if ($statement instanceof ast_reset_statement) {
				$this->reset_local($statement);
				continue;
			}
			if (($statement::class === ast_index_assignment::class || $statement instanceof ast_append_statement)
				&& $statement->receiver->member_borrow !== null) {
				$this->scoped(fn() => $this->nullable_collection_write($statement));
				continue;
			}
			if (($statement instanceof ast_index_assignment || $statement instanceof ast_append_statement || $statement instanceof ast_index_update || $statement instanceof ast_index_compound)
				&& $statement->prepared_root !== null && (self::published_text_collection($root = $statement->prepared_root->type_def()) || self::nested_sequence($root) || ($root instanceof vector_type_definition && (self::integer_vector_hash($root->element_type)
					|| self::native_integer_hash($root->element_type) === builtin_drop::hash_string
					|| self::owner_hash_kind($root->element_type) === builtin_drop::hash_callable)) || in_array(self::application_hash_field($statement->prepared_root->type_def()), ['hash_vector', 'hash_nested_string', 'hash_nested_integer', 'hash_string_vector', 'hash_string_vector_string', 'hash_string_integer_table_map', 'hash_string_text_table', 'hash_optional_text', 'hash_optional_text_table', 'hash_string_observer_table', 'hash_string_integer_owner_table', 'hash_integer_observer_table', 'hash_integer_grouped_owner_table', 'hash_integer_name_owner_table', 'hash_integer_flag_table', 'weak_identity_flags', 'weak_identity_owners', 'hash_string_owner_table', 'hash_string_vector_table', 'hash_integer_sequence', 'hash_string_sequence'], true))) {
				$row = $statement instanceof ast_index_update || $statement instanceof ast_index_compound ? $statement->target->receiver : $statement->receiver;
				$leaf = $row->type_def();
				if (($statement instanceof ast_index_compound && in_array($statement->operator, [binary_operator::add, binary_operator::concatenate], true)
						&& ($leaf === type_vector_string::instance() || self::string_hash($leaf)))
					|| ($statement instanceof ast_index_compound && $statement->operator === binary_operator::coalesce
						&& $leaf instanceof vector_type_definition && $leaf->element_type instanceof shared_record_type_definition)
					|| (($statement instanceof ast_index_assignment || $statement instanceof ast_append_statement) && self::nested_sequence($leaf))
					|| ($statement instanceof ast_index_assignment && (self::integer_vector_hash($row->type_def())
					|| self::owner_hash_kind($row->type_def()) === builtin_drop::hash_callable)) || $row->type_def() === type_vector_int64::instance() || (self::native_integer_hash($row->type_def()) === builtin_drop::hash_string && !$statement instanceof ast_append_statement) || self::native_integer_hash($row->type_def()) === builtin_drop::hash_int64) {
					$this->scoped(fn() => $this->nested_collection_mutation($statement, $row));
					continue;
				}
			}
			if ($statement instanceof ast_append_statement && $statement->prepared_root?->type_def() instanceof boxed_type_definition) {
				$this->scoped(fn() => $this->box_path_write($statement, $statement->prepared_root, $statement->receiver, null));
				continue;
			}
			if ($statement instanceof ast_append_statement && self::box_kind($statement->receiver->type_def()) !== null) {
				$receiver = $statement->receiver;
				if ($receiver instanceof ast_name_expression && $statement->value->type_def() === type_int64::instance()) {
					$this->function->define(scalar_opcode::box_append, [$this->reference($receiver), $this->value($statement->value)]);
				} else $this->scoped(fn() => $this->box_path_write($statement, $receiver, $receiver, null));
				continue;
			}
			if (($statement instanceof ast_property_update || ($statement instanceof ast_property_compound && !$statement->operator->lazy()))
				&& $statement->target instanceof ast_field_expression && $statement->target->key_write_root !== null) {
				$target = $statement->target;
				$this->scoped(fn() => $this->box_path_write($statement, $target->key_write_root, $target->receiver, $target->field));
				continue;
			}
			if ($statement instanceof ast_index_compound || $statement instanceof ast_index_update) {
				$this->scoped(fn() => $this->indexed_mutation($statement));
				continue;
			}
			if ($statement instanceof ast_index_assignment && self::box_kind($statement->receiver->type_def()) !== null) {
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
			if ($statement instanceof ast_append_statement && $statement->receiver->type_def() instanceof hash_type_definition) {
				$this->scoped(fn() => $this->hash_append($statement));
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
			if ($statement instanceof ast_local_declaration && ($type = self::owner_optional($statement->type_def())) !== null) {
				$slot = $this->locals[spl_object_id($statement)] = $this->native_value_slot($type);
				$this->scoped(fn() => $this->function->define(scalar_opcode::error_assign, [$slot, $this->optional_operand($statement->initializer, $type, $statement->initialization())]));
				continue;
			}
			if ($statement::class === ast_assignment_statement::class && ($type = self::owner_optional($statement->local_def()->type_def())) !== null && $statement->operator === null) {
				$slot = $this->locals[spl_object_id($statement->local_def())];
				$this->scoped(fn() => $this->function->define(scalar_opcode::error_assign, [$slot, $this->optional_operand($statement->value, $type, $statement->conversion())]));
				continue;
			}
			if ($statement instanceof ast_local_declaration && ($type = self::error_type($statement->type_def())) !== null) {
				$slot = $this->locals[spl_object_id($statement)] = $this->native_value_slot($type);
				if ($type === 'exception' && $statement->initializer instanceof ast_struct_default) continue;
				$this->scoped(fn() => $this->function->define(scalar_opcode::error_assign, [$slot, $this->error_value($statement->initializer, $type, $statement->initialization())]));
				continue;
			}
			if ($statement::class === ast_assignment_statement::class && ($type = self::error_type($statement->local_def()->type_def())) !== null && $statement->operator === null) {
				$slot = $this->locals[spl_object_id($statement->local_def())];
				$this->scoped(fn() => $this->function->define(scalar_opcode::error_assign, [$slot, $this->error_value($statement->value, $type, $statement->conversion())]));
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
			if ($statement::class === ast_local_declaration::class && $statement->type_def() instanceof type_uint64 && $statement->initialization() === value_conversion::identity) {
				$slot = $this->locals[spl_object_id($statement)] ??= $this->function->place('u64');
				$this->function->store($slot, $this->value($statement->initializer));
			} elseif ($plain_local && (Lowered_Declarations::integer($statement->type_def()) || in_array($statement->type_def(), [type_bool::instance(), type_null::instance()], true))
				&& $statement->initialization() === value_conversion::identity) {
				$this->scalar_initializer($statement);
			} elseif ($statement::class === ast_local_declaration::class && $statement->type_def() === type_int64::instance()
				&& in_array($statement->initialization() & value_conversion::OPERATION_MASK, [value_conversion::decimal_text, value_conversion::decimal_literal], true)) {
				$this->initialize($statement, $this->decimal_integer($statement->initializer, $statement->initialization()));
			} elseif ($statement::class === ast_local_declaration::class && $statement->type_def() === type_int64::instance()
				&& self::word_scalar($statement->initializer->type_def())
				&& in_array($statement->initialization(), [value_conversion::boolean_integer, value_conversion::integer_widen, value_conversion::integer_proven,
					value_conversion::floating_integer_proven, value_conversion::floating_integer_checked], true)) {
				$this->initialize($statement, $this->word_operand($statement->type_def(), $statement->initializer, $statement->initialization()));
			} elseif ($statement instanceof ast_local_declaration && $statement->type_def() === type_bool::instance()
				&& $statement->initialization() === (value_conversion::EXTRACT | value_conversion::identity) && self::carrier_name($statement->initializer->type_def()) !== null) {
				$this->initialize($statement, $this->word_operand($statement->type_def(), $statement->initializer, $statement->initialization()));
			} elseif ($statement instanceof ast_local_declaration && $statement->type_def() === type_bool::instance()
				&& in_array($statement->initialization(), [value_conversion::integer_boolean, value_conversion::floating_boolean], true)) {
				$this->initialize($statement, $this->word_operand($statement->type_def(), $statement->initializer, $statement->initialization()));
			} elseif ($statement instanceof ast_local_declaration && $statement->type_def() === type_null::instance() && $statement->initialization() === value_conversion::unbox_typed) {
				$this->scoped(function () use ($statement) {
					$source = $statement->initializer;
					$type = $source->type_def();
					$read = type_null::instance()->lower_cpp_conversion($statement->initialization(), 'input', source_type: $type);
					$recipe = new cpp_inline_adapter('check_boxed_null', [new cpp_adapter_parameter($type, 'input', cpp_adapter_mode::const_reference)],
						type_void::instance(), '(void)' . $read . ';', false, headers: $type->cpp_headers());
					$this->function->instructions[] = new lowered_runtime_call($recipe->pattern, $recipe->headers[0],
						[new lowered_runtime_argument($type->name, $this->box_operand($source))], null, adapter: new lowered_native_adapter($recipe));
				});
				$this->initialize($statement, 0);
			} elseif ($statement instanceof ast_local_declaration && $statement->type_def() === type_int64::instance() && $statement->initialization() === value_conversion::unbox_typed) {
				$output = $this->function->place();
				$this->scoped(fn() => $this->write_boxed_integer($output, $statement->initializer, $statement->initialization()));
				$this->initialize($statement, $this->function->load($output));
			} elseif ($statement::class === ast_local_declaration::class && $statement->type_def() === type_float64::instance()
				&& (in_array($statement->initialization(), [value_conversion::identity, value_conversion::numeric_floating, value_conversion::unbox_typed], true)
					|| (($statement->initialization() & value_conversion::EXTRACT)
						&& (self::carrier_name($statement->initializer->type_def()) !== null || self::native_scalar_result($statement->initializer->type_def())
							|| $statement->initializer->type_def() instanceof type_result_int64)))) {
				$slot = $this->locals[spl_object_id($statement)] ??= $this->function->place('f64');
				$this->function->store($slot, $this->word_operand(type_float64::instance(), $statement->initializer, $statement->initialization()));
			} elseif ($statement::class === ast_local_declaration::class && $statement->type_def() === type_int64::instance()
				&& ($statement->initialization() & value_conversion::EXTRACT)
				&& (self::native_structured_scalar_result($statement->initializer->type_def()) || $statement->initializer->type_def() instanceof type_result_int64
					|| in_array(self::carrier_name($statement->initializer->type_def()), ['ir_false_int64', 'ir_nullable_int64'], true))) {
				$output = $this->function->place();
				$this->scoped(fn() => $this->function->store($output, $this->word_operand($statement->type_def(), $statement->initializer, $statement->initialization())));
				$this->initialize($statement, $this->function->load($output));
			} elseif ($statement instanceof ast_local_declaration && $statement->type_def() === type_bool::instance()
				&& $statement->initialization() === (value_conversion::EXTRACT | value_conversion::identity) && $statement->initializer->type_def() instanceof type_result_bool_t) {
				$this->initialize($statement, $this->word_operand($statement->type_def(), $statement->initializer, $statement->initialization()));
			} elseif ($plain_local && $statement->type_def() instanceof enum_type_definition
				&& ($statement->initialization() & value_conversion::EXTRACT)) {
				$this->initialize($statement, $this->word_operand($statement->type_def(), $statement->initializer, $statement->initialization()));
			} elseif ($statement::class === ast_local_declaration::class && self::narrow_integer($statement->type_def())) {
				$this->initialize($statement, $this->word_operand($statement->type_def(), $statement->initializer, $statement->initialization()));
			} elseif ($statement::class === ast_local_declaration::class && $statement->type_def() === type_uint8::instance()) {
				$this->initialize($statement, $this->word_operand(type_uint8::instance(), $statement->initializer, $statement->initialization()));
			} elseif ($plain_local && Lowered_Declarations::handle($statement->type_def())) {
				$this->owner_local($statement);
			} elseif ($statement::class === ast_assignment_statement::class && Lowered_Declarations::handle($statement->local_def()->type_def()) && $statement->operator === null) {
				$slot = $this->aliases[$statement->name] ?? $this->locals[spl_object_id($statement->local_def())];
				if (in_array($statement->conversion(), [value_conversion::require_owner, value_conversion::require_owner_view], true)) {
					$this->scoped(function () use ($slot, $statement) {
						$acquired = $this->shared_argument($statement->value, $statement->conversion());
						$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::take, $acquired, null, false);
					});
				} elseif (self::ownership_temporary($statement->value)) $this->scoped(fn() => $this->write_owner($slot, $statement->value, false));
				else $this->write_owner($slot, $statement->value, false);
			} elseif ($plain_local && $statement->type_def() === type_string::instance()) {
				if ($statement->initializer->type_def() instanceof carrier_type_definition && $statement->initializer->type_def()->payload_type === type_string::instance() && $statement->initialization() === (value_conversion::EXTRACT | value_conversion::identity)) {
					$place = $this->string_literal_slot('');
					$this->scoped(fn() => $this->extract_string($place, $statement->initializer));
				} else {
					$place = $this->function->place('string');
					$this->initialize_string($place, $statement->initializer, $statement->initialization());
				}
				$this->locals[spl_object_id($statement)] = $place;
			} elseif ($statement::class === ast_local_declaration::class && $statement->type_def() === type_segment_range::instance()) {
				$slot = $this->locals[spl_object_id($statement)] = $this->function->place($this->range_layout());
				$this->function->store($slot, $this->value($statement->initializer));
			} elseif ($statement::class === ast_local_declaration::class && $statement->type_def() instanceof record_type_definition) {
				$this->record_local($statement);
			} elseif ($statement::class === ast_local_declaration::class && $statement->type_def() instanceof fixed_array_type) {
				$this->fixed_local($statement);
			} elseif ($statement::class === ast_assignment_statement::class && $statement->local_def()->type_def() instanceof fixed_array_type && $statement->operator === null) {
				$this->fixed_initialize($this->locals[spl_object_id($statement->local_def())], $statement->local_def()->type_def(), $statement->value);
			} elseif ($statement::class === ast_index_assignment::class && $statement->receiver->type_def() instanceof fixed_array_type) {
				$this->scoped(function () use ($statement) {
					$base = $this->fixed_source($statement->receiver);
					$type = $statement->receiver->type_def();
					$slot = $this->fixed_element($base, $type, $this->value($statement->index));
					if ($type->element instanceof fixed_array_type) $this->fixed_initialize($slot, $type->element, $statement->value);
					else $this->function->define(scalar_opcode::byte_store, [$slot, $this->byte_operand($statement->value, $statement->conversion())]);
				});
			} elseif ($statement instanceof ast_property_compound && $statement->target instanceof ast_field_expression && $statement->target->key_write_root === null
				&& $statement->target->type_def() === type_string::instance()) {
				$this->scoped(fn() => $this->append_string_field($statement));
			} elseif ($statement instanceof ast_property_compound && $statement->target instanceof ast_field_expression && $statement->target->key_write_root === null
				&& in_array($statement->target->type_def(), [type_int64::instance(), type_float64::instance()], true)) {
				$this->scoped(function () use ($statement) {
					$target = $statement->target;
					$slot = $statement->simple_compound_rhs() ? $this->reference($target) : $this->collection_place($target);
					$this->scalar_compound($statement, $slot, $target->type_def());
				});
			} elseif ($statement instanceof ast_field_unset) {
				$this->scoped(function () use ($statement) {
					$slot = $this->reference($statement->target);
					$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::empty, null, null, false);
				});
			} elseif ($statement instanceof ast_field_assignment) {
				$this->assign_field($statement);
			} elseif ($statement::class === ast_local_declaration::class && $statement->type_def() === type_vector_string::instance()
				&& ($statement->initializer->type_def() instanceof type_result_vector_string
				|| ($statement->initializer instanceof ast_index_expression && (self::native_collection($statement->initializer->receiver->type_def())
				|| self::nested_sequence($statement->initializer->receiver->type_def()) || self::application_hash_field($statement->initializer->receiver->type_def()) === 'hash_string_vector_string')) || $statement->initializer instanceof ast_collection_expression || self::falseable_string_vector($statement->initializer->type_def()) || $statement->initializer->type_def() instanceof type_nullable_vector_string)) {
				$slot = $this->locals[spl_object_id($statement)] = $this->string_vector_slot();
				$this->scoped(fn() => $this->write_string_vector($slot, $statement->initializer, $statement->initialization()));
			} elseif ($statement::class === ast_assignment_statement::class && $statement->local_def()->type_def() === type_vector_string::instance() && $statement->operator === null) {
				$slot = $this->locals[spl_object_id($statement->local_def())];
				$this->scoped(fn() => $this->write_string_vector($slot, $statement->value, $statement->conversion()));
			} elseif ($statement::class === ast_local_declaration::class && $statement->type_def() === type_vector_string::instance()
				&& $statement->initializer instanceof ast_field_expression && self::published_field($statement->initializer)) {
				$slot = $this->locals[spl_object_id($statement)] = $this->string_vector_slot();
				$this->function->instructions[] = $this->native_field($statement->initializer, $slot);
			} elseif ($statement::class === ast_local_declaration::class && $statement->type_def() === type_vector_string::instance()
				&& $statement->initializer instanceof ast_call_expression && ($fn = $this->runtime_binding($statement->initializer, $statement->type_def())) !== null) {
				$slot = $this->locals[spl_object_id($statement)] = $this->string_vector_slot();
				$this->scoped(function () use ($fn, $statement, $slot) {
					$this->function->instructions[] = $this->runtime_call($fn, $statement->initializer, $slot);
				});
			} elseif ($statement::class === ast_local_declaration::class && $statement->type_def() === type_vector_string::instance()
				&& ($statement->initializer instanceof ast_name_expression || ($statement->initializer instanceof ast_call_expression && $statement->initializer->implementation() instanceof ast_function_declaration))) {
				$this->locals[spl_object_id($statement)] = $this->string_vector_operand($statement->initializer, true);
			} elseif ($plain_local && $statement->type_def() === type_vector_int64::instance()) {
				$this->vector_local($statement);
			} elseif (($statement instanceof ast_append_statement || $statement::class === ast_index_assignment::class)
				&& ($statement->receiver->type_def() instanceof type_vector_float64 || $statement->receiver->type_def() instanceof type_vector_bool_t)) {
				$this->scoped(function () use ($statement) {
					$slot = $this->collection_place($statement->receiver);
					$index = $statement instanceof ast_index_assignment ? $this->value($statement->index) : null;
					$this->write_native_scalar_vector($slot, $statement->value, $statement->conversion(), $index);
				});
			} elseif ($statement instanceof ast_append_statement && $statement->receiver->type_def() === type_vector_int64::instance()) {
				$this->scoped(function () use ($statement) {
					$slot = $this->pack($statement->receiver);
					if (!$slot instanceof scalar_place) Scalar_Lowering::unsupported($statement);
					$this->function->define(scalar_opcode::vector_append, [$slot, $this->word_operand(type_int64::instance(), $statement->value, $statement->conversion())]);
				});
			} elseif ($statement::class === ast_local_declaration::class && $statement->type_def() === type_vector_string::instance()) {
				$this->locals[spl_object_id($statement)] = $this->string_vector_operand($statement->initializer, true);
			} elseif ($statement::class === ast_local_declaration::class && $statement->type_def() instanceof vector_type_definition) {
				$this->sequence_local($statement);
			} elseif (($statement instanceof ast_append_statement || $statement::class === ast_index_assignment::class)
				&& $statement->receiver->type_def() === type_vector_string::instance()) {
				if (!in_array($statement->conversion(), [value_conversion::identity, value_conversion::EXTRACT | value_conversion::identity], true)) Scalar_Lowering::unsupported($statement);
				$this->scoped(function () use ($statement) {
					$args = [$this->collection_place($statement->receiver)];
					if ($statement instanceof ast_index_assignment) $args[] = $this->value($statement->index);
					$args[] = $this->string_operand($statement->value, $statement->conversion());
					$this->function->define($statement instanceof ast_index_assignment ? scalar_opcode::vector_set : scalar_opcode::vector_append, $args);
				});
			} elseif (($statement instanceof ast_append_statement || $statement::class === ast_index_assignment::class)
				&& ($type = $statement->receiver->type_def()) instanceof vector_type_definition && $type !== type_vector_int64::instance()) {
				$this->scoped(function () use ($statement, $type) {
					$base = $this->sequence_source($statement->receiver);
					$index = $statement instanceof ast_index_assignment ? $this->value($statement->index) : 0;
					$this->write_sequence_item($statement instanceof ast_index_assignment ? sequence_action::set : sequence_action::append,
						$type, $base, $statement->value, $index, $statement->conversion());
				});
			} elseif ($statement instanceof ast_local_alias) {
				$this->aliases[$statement->declaration_key()] = $this->reference($statement->initializer);
			} elseif ($statement::class === ast_assignment_statement::class && $statement->local_def()->type_def() === type_string::instance()
				&& $statement->operator === null && $statement->conversion() === (value_conversion::EXTRACT | value_conversion::identity)
				&& $statement->value->type_def() instanceof carrier_type_definition && $statement->value->type_def()->payload_type === type_string::instance()) {
				$place = $this->aliases[$statement->name] ?? $this->locals[spl_object_id($statement->local_def())];
				$this->scoped(fn() => $this->extract_string($place, $statement->value));
			} elseif ($statement::class === ast_assignment_statement::class && $statement->local_def()->type_def() === type_string::instance()
				&& $statement->conversion() === value_conversion::identity) {
				$this->string_assignment($statement);
			} elseif ($statement::class === ast_assignment_statement::class) {
				$place = $this->aliases[$statement->name] ?? $this->locals[spl_object_id($statement->local_def())];
				if ($place instanceof scalar_place && in_array($place->type, ['vector', 'vector_string'], true) && $statement->operator === null
					&& self::nullable_native_vector($statement->value->type_def())
					&& self::native_extract($statement->local_def()->type_def(), $statement->value, $statement->conversion())) {
					$this->copy_nullable_vector_payload($place, $statement->value);
					continue;
				}
				if ($place instanceof scalar_place && $place->type === 'sequence' && $statement->operator === null
					&& $statement->conversion() === value_conversion::identity && $statement->value instanceof ast_call_expression
					&& ($transform = $statement->value->runtime_binding()) instanceof collection_transform_function) {
					$this->scoped(function () use ($place, $transform, $statement) {
						$type = $statement->local_def()->type_def();
						$temp = $this->function->place('sequence');
						$this->sequence_op(sequence_action::initialize, $type, $temp);
						$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::sequence, $temp);
						++$this->next_guard;
						$this->record_transform($statement->value, $transform, $type, $temp);
						$this->function->instructions[] = new lowered_sequence_assignment(sequence_assignment::move, $this->sequence_type($type), $place, $temp);
					});
					continue;
				}
				if ($statement->operator === null && $statement->conversion() === value_conversion::identity
					&& $statement->value instanceof ast_call_expression && $statement->value->runtime_binding() instanceof collection_transform_function
					&& ($binding = $this->runtime_binding($statement->value, $statement->local_def()->type_def())) !== null) {
					$this->scoped(function () use ($binding, $statement, $place) {
						$this->function->instructions[] = $this->runtime_call($binding, $statement->value, $place);
					});
					continue;
				}
				if ($place instanceof scalar_place && $place->type === 'sequence' && $statement->operator === null && $statement->conversion() === value_conversion::identity) {
					$this->scoped(function () use ($statement, $place) {
						$type = $statement->local_def()->type_def();
						$value = $this->sequence_snapshot($type, $statement->value);
						$this->function->instructions[] = new lowered_sequence_assignment(sequence_assignment::move, $this->sequence_type($type), $place, $value);
					});
					continue;
				}
				if ($place instanceof scalar_place && in_array($place->type, ['vector', 'hash_int64', 'hash_string', 'hash_byte'], true)
					&& $statement->operator === null && $statement->conversion() === value_conversion::identity) {
					$this->scoped(fn() => $this->function->define(scalar_opcode::collection_assign, [$place, $this->scalar_collection_operand($statement->value)]));
					continue;
				}
				if ($place instanceof scalar_place && $statement->operator === null && $statement->conversion() === value_conversion::identity
					&& ($hash = self::record_hash($type = $statement->local_def()->type_def()) ?? self::application_hash_result($type)) !== null) {
					$this->scoped(function () use ($place, $statement, $type, $hash) {
						$value = $this->hash_snapshot($type, $hash, $statement->value);
						$this->function->define(scalar_opcode::collection_move_replace, [$place, $value]);
					});
					continue;
				}
				if ($statement->operator !== null && $statement->local_def()->type_def() === type_int64::instance()
					&& (!in_array($statement->operator, [binary_operator::add, binary_operator::subtract, binary_operator::multiply], true)
						|| ($statement->conversion() | $statement->left_conversion() | $statement->write_back()) !== value_conversion::identity)) {
					$this->scalar_compound($statement, $place, type_int64::instance());
					continue;
				}
				if ($statement->local_def()->type_def() === type_int64::instance() && $statement->operator === null
					&& $statement->conversion() !== value_conversion::identity) {
					$this->scoped(function () use ($place, $statement) {
						if (self::box_kind($statement->value->type_def()) !== null) {
							$this->write_boxed_integer($place, $statement->value, $statement->conversion());
						} else $this->function->store($place, $this->word_operand(type_int64::instance(), $statement->value, $statement->conversion()));
					});
					continue;
				}
				if ($statement->local_def()->type_def() === type_float64::instance()) {
					if ($statement->operator !== null) $this->scalar_compound($statement, $place, type_float64::instance());
					else $this->function->store($place, $this->word_operand(type_float64::instance(), $statement->value, $statement->conversion()));
					continue;
				}
				if ($statement->local_def()->type_def() === type_bool::instance() && $statement->operator === null
					&& $statement->conversion() !== value_conversion::identity) {
					$this->scoped(fn() => $this->function->store($place, $this->word_operand(type_bool::instance(), $statement->value, $statement->conversion())));
					continue;
				}
				if ($statement->local_def()->type_def() instanceof enum_type_definition
					&& ($statement->conversion() & value_conversion::EXTRACT)) {
					$this->function->store($place, $this->word_operand($statement->local_def()->type_def(), $statement->value, $statement->conversion()));
					continue;
				}
				if (self::narrow_integer($statement->local_def()->type_def())) {
					if ($statement->operator !== null) $this->narrow_compound($statement, $place);
					else $this->function->store($place, $this->word_operand($statement->local_def()->type_def(), $statement->value, $statement->conversion()));
					continue;
				}
				if ($statement->local_def()->type_def() === type_uint8::instance()) {
					if ($statement->operator !== null) $this->narrow_compound($statement, $place);
					else $this->function->store($place, $this->byte_operand($statement->value, $statement->conversion()));
					continue;
				}
				if ($place instanceof scalar_place && $statement->operator === null
					&& $statement->local_def()->type_def() instanceof record_type_definition
					&& $statement->value->type_def() instanceof record_result_type_definition
					&& $statement->conversion() === (value_conversion::EXTRACT | value_conversion::identity)) {
					$this->scoped(fn() => $this->assign_checked_record($place, $statement->value));
					continue;
				}
				if ($statement->conversion() !== value_conversion::identity) Scalar_Lowering::unsupported($statement);
				if (Lowered_Declarations::managed_record($statement->local_def()->type_def())) {
					if ($statement->operator !== null) Scalar_Lowering::unsupported($statement);
					$this->scoped(fn() => $this->copy_record($place, $this->record_source($statement->value)));
					continue;
				}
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
			} elseif ($statement instanceof ast_index_assignment && $statement->receiver->type_def() instanceof segment_type && $statement->conversion() === value_conversion::identity) {
				$element = $statement->receiver->type_def()->element;
				if ($element === type_float64::instance() || $element === type_bool::instance()) {
					$receiver = $this->reference($statement->receiver);
					$index = $this->value($statement->index);
					$floating = $element === type_float64::instance();
					$value = $floating ? $this->float_operand($statement->value) : $this->value($statement->value);
					$slot = $this->function->temporary_place($floating ? 'f64' : 'bool');
					$this->function->instructions[] = new lowered_segment_slot($receiver, $index, false, $slot);
					$this->function->store($slot, $value);
					continue;
				}
				if ($statement->receiver->type_def()->element !== type_int64::instance()) Scalar_Lowering::unsupported($statement);
				$this->function->define(scalar_opcode::segment_write, [$this->reference($statement->receiver), $this->value($statement->index), $this->value($statement->value)]);
			} elseif ($statement::class === ast_index_assignment::class && $statement->receiver->type_def() === type_string::instance()) {
				$place = $this->reference($statement->receiver);
				$index = $this->value($statement->index);
				$value = $this->byte_operand($statement->value, $statement->conversion());
				$this->function->define(scalar_opcode::string_set, [$place, $index, $value]);
			} elseif ($statement::class === ast_index_assignment::class && $statement->receiver->type_def() === type_vector_int64::instance()) {
				$this->scoped(function () use ($statement) {
					$slot = $this->pack($statement->receiver);
					$this->function->define($slot instanceof scalar_place ? scalar_opcode::vector_set : scalar_opcode::pack_set, [$slot, $this->value($statement->index), $this->word_operand(type_int64::instance(), $statement->value, $statement->conversion())]);
				});
			} elseif ($statement instanceof ast_return_statement && $statement->value === null && $this->function->signature->void) {
				$this->function->return_kind = scalar_return::absent;
			} elseif ($statement instanceof ast_discard_statement && $statement->value instanceof ast_nullsafe_member
				&& $statement->value->operand instanceof ast_call_expression) {
				$this->with_present_receiver($statement->value, fn() => $this->scoped_call_statement($statement->value->operand));
			} elseif ($statement instanceof ast_discard_statement && $statement->value instanceof ast_await_expression) {
				$operand = $this->awaited_operand($statement->value);
				$this->scoped(fn() => $this->call($operand));
			} elseif ($statement instanceof ast_call_statement) {
				$this->scoped_call_statement($statement->value);
				if ($statement->value->type_def() instanceof type_never) $this->function->instructions[] = new lowered_exit(scalar_return::unreachable, 0);
			} elseif ($statement instanceof ast_return_statement && $statement->value !== null) {
				$this->return_value($statement);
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
			if (self::narrow_integer($binding->type_def()) || Lowered_Declarations::integer($binding->type_def()) || in_array($binding->type_def(), [type_bool::instance(), type_uint8::instance()], true)) $this->unplaced[$id] = true;
		}
	}

}
