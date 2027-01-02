<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../named_record_return.php';

require_once __DIR__ . '/scalar_ir.php';
require_once __DIR__ . '/exact_ownership.php';
require_once __DIR__ . '/expressions.php';
require_once __DIR__ . '/declarations.php';
require_once __DIR__ . '/records.php';
require_once __DIR__ . '/optional_records.php';
require_once __DIR__ . '/json_record_steps.php';
require_once __DIR__ . '/json_record_encode.php';
require_once __DIR__ . '/returns.php';
require_once __DIR__ . '/carriers.php';
require_once __DIR__ . '/errors.php';
require_once __DIR__ . '/handlers.php';
require_once __DIR__ . '/boxed.php';
require_once __DIR__ . '/task_frame.php';
require_once __DIR__ . '/calls.php';
require_once __DIR__ . '/callables.php';
require_once __DIR__ . '/methods.php';
require_once __DIR__ . '/control.php';
require_once __DIR__ . '/collections.php';
require_once __DIR__ . '/foreach.php';
require_once __DIR__ . '/parallel.php';
require_once __DIR__ . '/hashes.php';
require_once __DIR__ . '/weak_identity.php';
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
require_once __DIR__ . '/elements.php';
require_once __DIR__ . '/element_collections.php';
require_once __DIR__ . '/position_index.php';
require_once __DIR__ . '/dump.php';

/**
 * Lower a prepared function with its lexical bindings and control destinations.
 * Stage 3: keep a single body traversal for concrete and shared signatures.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::FUNCTIONS)]
#[Responsibilities(Responsibility::SIGNATURES, Responsibility::STORAGE, Responsibility::CONTROL_FLOW)]
#[MigrationPending('M05')]
final class Scalar_Function_Lowering
{
	use Scalar_Expressions, Lowered_String_Output, Lowered_Owners;
	use Lowered_Runtime_Calls, Scalar_Calls, Lowered_Methods, Lowered_Object_Views, Lowered_Closures;
	use Structured_Lowering, Lowered_Parallel, Lowered_Foreach;
	use Lowered_Control, Lowered_Cursors, Lowered_Collections, Lowered_Hashes, Lowered_Sequences, Lowered_Fixed_Arrays;
	use Lowered_Weak_Identity;
	use Lowered_Returns, Lowered_Records, Lowered_Carriers, Lowered_Errors, Lowered_Handlers, Lowered_Boxes;
	use Lowered_Optional_Records;
	use Lowered_Json_Record_Steps;
	use Lowered_Json_Record_Encode;
	use Element_Collections, Lowered_Elements, Lowered_Storage, Lowered_Dumps;

	/** PROPERTIES */
	private scalar_function $function;
	/** @var array<int,ast_statement|null> Borrowed statement at each async storage boundary during lowering only. */
	private array $task_origins = [];
	private ?ast_statement $task_statement = null;
	private ?Destination_Plan $destination = null;
	private ?type_definition $native_return_storage = null;
	private ?dense_storage_type $sequence_return_storage = null;
	private ?type_definition $word_result = null;
	/** Keep the declared payload for conversions into a normalized carrier slot. */
	private ?type_definition $integer_return_payload = null;
	private ?scalar_place $receiver = null;
	private ?scalar_place $receiver_control = null;
	private ?scalar_place $exception_receiver = null;
	private ?ast_local_declaration $byte_view_length = null;
	private ?string $byte_view = null;
	private ?ast_local_declaration $result_local = null;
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
	public function __construct(array $signatures, private readonly Lowered_Declarations $declarations, private readonly array $file_slots = [],
		private ?Runtime_Requirements $requirements = null)
	{
		$this->signatures = $signatures;
	}

	/** METHODS */
	/** Execute a generator computation with the normal expression and unwind rules.
	 * @param array<int,string> $bindings Frame binding identities in helper parameter order.
	 * @param array<int,type_definition> $snapshots Private snapshot slots used by this operation.
	 */
	public function cursor_operation(scalar_signature $signature, ast_expression|ast_statement $source, int $conversion /** uint16 */, array $bindings,
		?type_definition $destination, bool $condition, array $snapshots): scalar_function
	{
		$this->function = new scalar_function($signature);
		$text_result = $signature->void && ($source instanceof ast_expression || $source instanceof ast_foreach_statement);
		$position = (int)$text_result;
		foreach ($bindings as $id => $type) $this->locals[$id] = new scalar_place('p' . $position++, $type);
		$this->begin_flow();
		$this->scoped(function () use ($source, $signature, $conversion, $text_result, $destination, $condition, $snapshots) {
			foreach ($snapshots as $id => $type) {
				$this->locals[$id] = $this->cursor_snapshot_place($type, $this->locals[$id]);
			}
			if ($source instanceof ast_foreach_statement) {
				$slot = $this->reference($source->source_value);
				if ($destination === null) {
					$this->route_return(scalar_return::integer, $this->collection_count($source->source_value));
				} else {
					$index = $this->function->load($this->locals[spl_object_id($source->value)]);
					if ($text_result) {
						$copy = $this->function->place('string');
						$this->function->define(scalar_opcode::vector_read_string, [$slot, $index, $copy]);
						$this->guard_native_slot($copy);
						$this->store_string(new scalar_place('p0', 'string'), $copy, owned: true);
						$this->route_return(scalar_return::absent, 0);
					} else $this->route_return(scalar_return::integer, $this->function->define(scalar_opcode::vector_at, [$slot, $index]));
				}
			} elseif ($source instanceof ast_statement) {
				if ($source::class === ast_local_declaration::class) {
					$slot = $this->locals[spl_object_id($source)];
					$type = $source->type_def();
					if (Lowered_Declarations::word_value($type)) $this->function->store($slot, $this->word_operand($type, $source->initializer, $conversion));
					elseif ($type instanceof record_type_definition && $slot->type === 'r_' . Lowered_Declarations::symbol($type->name)) {
						$this->declarations->layout($type, $this->function, true);
						$this->initialize_record($slot, $source->initializer);
					} else $this->write_native_value($slot, $type, $source->initializer, $conversion);
				}
				elseif ($source instanceof ast_try_statement) $this->block_statements($source->finalizer);
				elseif ($source instanceof ast_throw_statement
					|| $source instanceof ast_index_compound || $source instanceof ast_index_update
					|| ($source::class === ast_assignment_statement::class && isset($snapshots[spl_object_id($source->local_def())])))
					$this->statements([$source]);
				elseif ($source instanceof ast_call_statement) $this->scoped_call_statement($source->value);
				elseif ($source instanceof ast_echo_statement) $this->output($source);
				elseif ($source::class === ast_assignment_statement::class)
					$this->write_scalar_local($source, $this->locals[spl_object_id($source->local_def())], $source->local_def()->type_def());
				elseif ($source instanceof ast_discard_statement) $this->discard_expression($source->value);
				elseif (self::string_field_mutation($source)) $this->append_string_field($source);
				elseif (!$this->control_statement($source)) Scalar_Lowering::unsupported($source);
				$this->route_return(scalar_return::absent, 0);
			} elseif ($text_result) {
				$value = $this->string_operand($source, $conversion);
				$this->store_string(new scalar_place('p0', 'string'), $value, owned: !$this->borrowed_string($source, $conversion));
				$this->route_return(scalar_return::absent, 0);
			} elseif ($signature->owner_result()) {
				$owner = $destination !== null ? $this->cursor_value_snapshot($destination, $source, $conversion)
					: $this->owner_snapshot(builtin_drop::from($signature->output), $source, $conversion,
						scope_source: self::ownership_temporary($source));
				$this->route_return(scalar_return::owner, $owner);
			} else {
				$value = $condition || self::uses_owner_presence($source->type_def()) ? $this->truth_word($source)
					: $this->word_operand($destination ?? $source->type_def(), $source, $conversion);
				$this->route_return(scalar_return::integer, $value);
			}
		});
		$this->function->instructions = (new Cleanup_Planner())->body($this->function->instructions);
		$this->function->return_kind = scalar_return::unreachable;
		return $this->function;
	}

	/** A staged input is already addressable and must not be initialized again as a scalar parameter. */
	private function incoming_place(int $index /** uint32 */, type_definition $type): bool
	{
		$signature = $this->function->signature;
		return $type instanceof callback_view_type || in_array($signature->inputs[$index], ['snapshot', 'view'], true)
			|| $type instanceof segment_type || self::error_type($type) !== null
			|| ($signature->parameter_types[$index] ?? null) === 'string' || Lowered_Declarations::handle($type);
	}

	/**
	 * Lower statements in order with storage owned by this invocation.
	 * @param list<lowered_global> $startup_globals
	 * Stage 3: finish shared and ordinary cleanup before publishing the frame.
	 */
	#[Migrated('M05')]
	#[Action('function_body')]
	#[Consumes(Contract::SEMANTIC_FACTS)]
	#[Produces(Contract::PHYSICAL_PLAN)]
	public function body(ast_function_declaration $fn, ?Destination_Plan $destination = null, ?scalar_signature $signature = null,
		array $startup_globals = []): scalar_function
	{
		$this->destination = $destination;
		$body = $fn->prepared_body();
		$this->function = new scalar_function($signature ?? $this->signatures[spl_object_id($fn)]);
		foreach ($startup_globals as $global) {
			$layout = $global->collection_layout();
			$this->requirements->global_storage($global->type, $global->owner_global_service, $layout !== null);
			$place = $this->function->globals[$global->name] = new scalar_place($global->name, $global->type, global: true,
				owner_global_service: $global->owner_global_service, collection_global: $layout !== null);
			if ($layout !== null) {
				$this->declarations->use_layout($layout->name, $this->function);
				$this->begin_record_members($place, $layout, initialize: false);
				if ($global->initializer !== null) $this->function->define(scalar_opcode::call, [], $global->initializer);
				continue;
			}
			if ($init = $global->text_startup) $this->function->define(scalar_opcode::call, [], $init);
			$drop = $global->owner_global_service !== null ? inline_member_reset::shared : builtin_drop::from($global->type);
			$this->function->instructions[] = new lowered_cleanup_local($drop, $place);
			++$this->next_guard;
		}
		$this->native_return_storage = $this->function->signature->native_result_storage;
		$result = $fn->return_type_def();
		if (operation_requirements::integer_carrier($result)) $this->integer_return_payload = $result->operand_payload();
		$this->sequence_return_storage = $result instanceof dense_storage_type ? $result : null;
		if ($signature?->shared && !$signature->shared->fixed_result && !$signature->shared->optional
			&& Physical_Storage::symbolic($result, $this->binders)?->element()
			&& !$this->integer_element($result) && $body instanceof ast_function_body) {
			$this->result_local = $body->returned_local(immediate: true);
		}
		if (!$fn->is_implicit_entry && !$fn->returns_reference && (Lowered_Declarations::integer_word_storage($result) !== null
			|| self::word_scalar($result) || Lowered_Declarations::integer($result) || $result->scalar_kind() === value_kind::null)) $this->word_result = $result;
		$projection = $this->function->signature->shared?->record;
		$this->signature_layouts($fn);
		if ($projection) $this->bind_places($fn, $projection);
		elseif ($fn->has_receiver() && $fn->parent instanceof ast_enum_declaration) $this->receiver = new scalar_place('p' . count($fn->parameters));
		elseif ($fn->has_receiver()) {
			$layout = $this->declarations->layout($fn->parent->definition, $this->function, true);
			$index = count($fn->parameters);
			if ($this->function->signature->receiver_control_input()) $this->receiver_control = new scalar_place('p' . $index++, 'shared');
			if ($fn->parent->definition->exception_descendant()) {
				$this->exception_receiver = new scalar_place('p' . $index, 'exception');
				$this->receiver = $this->function->require_owner($this->exception_receiver, $layout);
			} else $this->receiver = new scalar_place('p' . $index, $layout->name);
		}
		if (!$projection) foreach ($fn->parameters as $i => $p) {
			if (isset($this->function->signature->buffers[$i]) && !$this->function->signature->shared) {
				$place = new scalar_place("p$i", 'sequence');
				$place->bind_buffer($this->function->signature->buffers[$i]);
				$this->locals[spl_object_id($p)] = $place;
				continue;
			}
			if (($this->function->signature->shared->inputs[$i] ?? -1) >= 0 || $p->type_def() instanceof generic_parameter_type) {
				$this->locals[spl_object_id($p)] = new scalar_place("p$i", 'element');
				continue;
			}
			if ($p->type_def() instanceof generator_type_definition) {
				$place = $this->locals[spl_object_id($p)] = new scalar_place("p$i", 'cursor_frame');
				$place->bind_cursor($this->function->signature->cursor_inputs[$i]);
				continue;
			}
			if (self::record_carrier($p->type_def())) {
				$this->bind_optional_record_parameter($p, $i);
				continue;
			}
			if (isset($this->function->signature->callbacks[$i])) {
				if ($this->function->signature->callbacks[$i]->synchronous_named_callback) $this->register_callback_layouts($p->type_def());
				$this->locals[spl_object_id($p)] = new scalar_place("p$i", 'callback');
				continue;
			}
			if ($this->incoming_place($i, $p->type_def())) {
				$this->locals[spl_object_id($p)] = new scalar_place('p' . $i, $this->function->signature->parameter_types[$i] ?? 'i64');
				continue;
			}
			if ($p->mode === passing_mode::value && $p->type_def()->scalar_kind() === value_kind::floating) {
				$this->locals[spl_object_id($p)] = $this->function->place('f64');
			} elseif ($p->mode === passing_mode::value && isset($this->function->signature->parameter_types[$i])) {
				$this->locals[spl_object_id($p)] = $this->function->place($this->function->signature->parameter_types[$i]);
			}
			if ($p->mode !== passing_mode::value) $this->locals[spl_object_id($p)] = new scalar_place('p' . $i, $this->function->signature->parameter_types[$i] ?? 'i64');
		}
		// Reserve local storage for assignments; incoming references already designate their storage.
		foreach ($body->statements as $statement) {
			if ($statement instanceof ast_reset_statement) {
				$binding = $statement->local_def();
				if (($storage = Lowered_Declarations::addressable_word($binding->type_def()) ?? Lowered_Declarations::scalar_storage($binding->type_def())) !== null) {
					$this->locals[spl_object_id($binding)] ??= $this->function->place($storage);
				}
				continue;
			}
			if ($statement::class !== ast_assignment_statement::class) continue;
			$type = $statement->local_def()->type_def();
			if ($type instanceof generic_parameter_type) continue;
			if (carrier_storage::of($type) !== null || self::native_value($type) || $type instanceof dense_storage_type
				|| $type instanceof hash_type_definition
				|| self::box_kind($type) !== null || Lowered_Declarations::owned_text_storage($type) !== null
				|| Lowered_Declarations::handle($type) || $type instanceof fixed_array_type || $type instanceof type_segment_range
				|| self::owner_optional($type) !== null) continue;
			if ($type instanceof record_type_definition
				&& self::record_carrier($statement->value->type_def())
				&& $statement->conversion() === (value_conversion::EXTRACT | value_conversion::identity)) continue;
			if (($storage = Lowered_Declarations::addressable_word($type) ?? Lowered_Declarations::scalar_storage($type)) !== null) {
				$this->locals[spl_object_id($statement->local_def())] ??= $this->function->place($storage);
				continue;
			}
			if ($statement->conversion() !== value_conversion::identity
				|| (!Lowered_Declarations::integer($type) && !$type instanceof record_type_definition)) Scalar_Lowering::unsupported($statement);
			if (!$type instanceof record_type_definition) $this->locals[spl_object_id($statement->local_def())] ??= $this->function->place();
		}
		// Projected inputs already designate the caller's places. Source ordinals can differ
		// from physical ordinals when a parameter contributes zero or several fields.
		if (!$projection) foreach ($fn->parameters as $i => $p) {
			if ($p->type_def() instanceof generator_type_definition) continue;
			if ($p->mode === passing_mode::value && !isset($this->function->signature->callbacks[$i])
				&& !$this->incoming_place($i, $p->type_def())) $this->initialize($p, 'p' . $i);
		}
		$parameter_drops = [];
		foreach ($fn->parameters as $i => $p) {
			if ($projection && !$projection->ordinary_input($i)) continue;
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
		$owned_root = $this->function->signature->output === 'element' || $mutable_pack || in_array('snapshot', $this->function->signature->inputs, true) || $parameter_drops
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
			$storage = carrier_storage::of($type);
			if (($storage !== null && $storage !== carrier_storage::split) || self::owner_optional($type) !== null
				|| Lowered_Declarations::managed_record($type) || self::native_value($type)
				|| self::box_kind($type) !== null || $type instanceof hash_type_definition || $type instanceof generator_type_definition
				|| $type instanceof dense_storage_type || Lowered_Declarations::owned_text_storage($type) !== null || Lowered_Declarations::handle($type)
				|| ($type instanceof record_type_definition && isset($this->declarations->destructors[$type->declaration->name()]))) {
				$owned_root = true;
				break;
			}
		}
		$statements = $body->statements;
		if ($body instanceof ast_function_body && !$fn->is_async) $this->byte_view_length = $body->byte_view_length;
		if ($body instanceof ast_function_body && named_record_return($body, (bool)($this->function->layouts[$this->function->signature->output]->subobject_drops ?? [])) !== null) $this->transfer_return = $statements[array_key_last($statements)];
		$base = null;
		$rollback = false;
		if ($fn->is_constructor()) {
			$base = ($statements[0] ?? null) instanceof ast_base_statement ? array_shift($statements)->value : null;
			$layout = $this->function->layouts[$this->receiver->type];
			$rollback = $layout->owned_subobjects && ($layout->managed_value || $fn->parent->definition->has_deferred_fields());
			if ($rollback) $owned_root = true;
			else $this->constructor_entry($fn->parent->definition, $base);
		}
		foreach ($body->scope->declarations as $binding) {
			if ($binding instanceof ast_produced_binding && $binding->parent instanceof ast_take_expression) {
				$owned_root = true;
				break;
			}
		}
		if ($owned_root || ($fn->is_implicit_entry && $this->file_slots)) {
			$this->begin_flow();
			$this->scoped(function () use ($body, $statements, $parameter_drops, $mutable_pack, $pack_index, $fn, $rollback, $base) {
				if ($fn->is_implicit_entry && $this->file_slots) {
					$count = count($this->file_slots);
					$states = $this->function->place('bytes_' . $count);
					$prior = $this->function->place('file_link');
					$this->function->define(scalar_opcode::bytes_zero, [$states, $count]);
					$this->function->define(scalar_opcode::file_enter, [$prior, $states]);
					$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::file_invocation, $prior);
					++$this->next_guard;
				}
				if ($this->function->signature->shared?->writes) $this->private_inputs($fn, $this->function->signature->shared);
				if ($mutable_pack) $this->copy_mutable_pack($fn->parameters[$pack_index], $pack_index);
				foreach ($parameter_drops as $guard) {
					$this->function->instructions[] = $guard;
					++$this->next_guard;
				}
				if ($rollback) {
					$this->construct_members($fn->parent->definition, $base, fn() => $this->block_statements($body, $statements));
				} else $this->block_statements($body, $statements);
			});
		} else $this->statements($statements);
		if (!isset($this->function->return_kind) && $this->function->signature->void) {
			$this->function->return_kind = $this->function->signature->noreturn ? scalar_return::unreachable : scalar_return::absent;
		}
		if (!isset($this->function->return_kind)) {
			if (!$fn->is_implicit_entry || !$body->implicit_zero_exit) {
				$last = $body->statements[array_key_last($body->statements)] ?? null;
				$tail = $last instanceof ast_return_statement || $last instanceof ast_call_statement || $last instanceof ast_discard_statement
					? $last->value : null;
				if (!$this->has_flow && !$last instanceof ast_throw_statement
					&& $tail?->completion() !== return_behavior::no_continuation) Scalar_Lowering::unsupported($fn);
				$this->function->return_kind = scalar_return::unreachable;
			} else {
				$this->function->return_kind = scalar_return::proven;
				$this->function->return_value = 0;
			}
		}
		if ($record = $this->function->signature->shared?->record) {
			foreach ($this->function->forwarded_storage as $name => $descriptor) {
				if ($record->staged_snapshot($descriptor) && !isset($this->function->staged_storage[$name]))
					throw new diagnostic($fn->source(), $fn->byte_start(), 'Unavailable staged scratch acquisition for ' . $fn->name());
			}
		}
		if ($this->next_guard > 0) {
			Exact_Ownership::settle($this->function, $this->requirements?->provides('private-exact-unique') ?? false);
			(new Cleanup_Planner())->finish($this->function);
		}
		if ($this->function->signature->async && async_task_binding::cooperative_words()) {
			try {
				$this->function->publish_task_frame();
			} catch (missing_task_slot $failure) {
				throw $this->task_slot_error($fn, $failure);
			} finally {
				$this->task_origins = [];
			}
		}
		return $this->function;
	}

	/** Keep the physical type in the chained failure and show the source operation to the caller. */
	private function task_slot_error(ast_function_declaration $fn, missing_task_slot $failure): \RuntimeException
	{
		$site = $fn;
		foreach ($this->task_origins as $first => $statement) {
			if ($first > $failure->index) break;
			$site = $statement ?? $fn;
		}
		$operation = 'planning async storage for ' . $fn->name() . '()';
		if ($site instanceof ast_local_declaration) {
			$operation = 'initializing async local ' . $site->name();
			$site = $site->initializer;
			if ($site instanceof ast_call_expression) $operation .= ' from ' . $site->name . '()';
			elseif ($site instanceof ast_field_expression) $operation .= ' from field ' . $site->diagnostic_field();
		} elseif ($site instanceof ast_field_assignment && $site->target instanceof ast_field_expression) {
			$value = $site->value instanceof ast_collection_expression && !$site->value->elements ? '[] to ' : '';
			$operation = 'assigning ' . $value . 'field ' . $site->target->diagnostic_field() . ' in an async function';
		}
		$source = $site->source();
		$location = $source->location($site->byte_start());
		return new \RuntimeException($source->path . ':' . $location->line . ':' . $location->column
			. ': Internal compiler error while ' . $operation . ': missing async frame slot', previous: $failure);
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
			elseif ($this->integer_element($binding->type_def())) $slot = $this->function->place('element');
			elseif ($binding->type_def() === operation_requirements::projected_payload($binding->parent->input->type_def())) {
				$slot = $this->fresh_owner($binding->type_def(), null);
				$this->field_places[spl_object_id($binding)] = $this->owner_fields($binding->type_def(), $slot);
			}
			elseif (self::native_handle($binding->type_def())) $slot = $this->opaque_slot($binding->type_def());
			elseif (($split = $this->carrier_name($binding->type_def())) !== null) {
				$this->carrier_layout($split);
				$slot = $this->function->place($split);
			} elseif ($binding->type_def() instanceof record_type_definition
				&& $binding->parent->input->type_def() instanceof aggregate_result_type_definition) {
				$slot = $this->take_record_output($binding);
			} elseif (($owner = Lowered_Declarations::owner_kind($binding->type_def())) !== null
				&& $binding->parent->input->type_def() instanceof aggregate_result_type_definition) {
				$slot = $this->function->place($owner->value);
				$this->function->instructions[] = lowered_owner_write::publish($slot, true);
				$this->function->instructions[] = new lowered_cleanup_local($owner, $slot);
				++$this->next_guard;
			} elseif ($binding->type_def() instanceof nullable_record_type_definition) {
				$optional = $this->optional_record_storage($binding->type_def(), $binding);
				$this->optional_records[spl_object_id($binding)] = $optional;
				$slot = $optional->storage;
			} elseif (carrier_storage::of($binding->type_def()) === carrier_storage::nullable_text) {
				$slot = $this->native_value_slot('nullable_string');
			} elseif (($box = self::box_kind($binding->type_def())) !== null) {
				$slot = $this->empty_box($box);
			} elseif (vector_storage_kind::of($binding->type_def()) === vector_storage_kind::strings) $slot = $this->string_vector_slot();
			elseif ($binding->type_def()->scalar_kind() === value_kind::string) $slot = $this->string_literal_slot('');
			elseif ($binding->type_def()->scalar_kind() === value_kind::floating) $slot = $this->function->place('f64');
			else {
				if (!$binding->type_def()->integer_fits_int64() && !$binding->type_def() instanceof enum_type_definition && $binding->type_def()->scalar_kind() !== value_kind::boolean) Scalar_Lowering::unsupported($binding);
				$slot = $this->function->place(Lowered_Declarations::addressable_word($binding->type_def()) ?? 'i64');
				$this->function->store($slot, 0);
			}
			$this->locals[spl_object_id($binding)] = $slot;
		}
		$this->statements($statements ?? $block->statements);
	}

	/**
	 * Lower the sequence in the current lexical environment.
	 * @param ast_statement[] $statements
	 * Stage 3: consume ordinary and projected statements in one lexical traversal.
	 */
	#[Migrated('M10')]
	#[Action('statements')]
	#[Consumes(Contract::SEMANTIC_CONTROL)]
	#[Produces(Contract::PHYSICAL_CONTROL)]
	private function statements(array $statements): void
	{
		$outer = $this->task_statement;
		foreach ($statements as $statement) {
			if ($this->function->signature->async) {
				$this->task_statement = $statement;
				$this->task_origins[count($this->function->places)] = $statement;
			}
			if (isset($this->function->return_kind)) Scalar_Lowering::unsupported($statement);
			if ($statement::class === ast_local_declaration::class && $statement->initializer->completion() === return_behavior::no_continuation) {
				$this->discard_expression($statement->initializer);
				continue;
			}
			if ($statement::class === ast_assignment_statement::class && $statement->operator === null
				&& $statement->value->completion() === return_behavior::no_continuation) {
				$this->discard_expression($statement->value);
				continue;
			}
			$projected_local = ($this->function->signature->shared || $this->function->lexical_projections)
				&& $statement::class === ast_local_declaration::class && !$statement->ordinary_storage;
			if ($projected_local && $this->function->signature->shared?->vector_output
				&& $statement->type_def() instanceof vector_type_definition) {
				$slot = $this->locals[spl_object_id($statement)] = $this->function->place('element');
				$this->function->instructions[] = new lowered_owner_construct($slot);
				$this->function->instructions[] = new lowered_cleanup_local(new lowered_descriptor_drop('dv'), $slot);
				++$this->next_guard;
				continue;
			}
			if ($projected_local && ($this->function->signature->shared?->record || $this->lexical_storage)
				&& $statement->type_def() instanceof record_type_definition) {
				$id = spl_object_id($statement);
				if ($statement->initializer->projection === projected_delivery::whole_row) {
					$this->locals[$id] = $this->element_acquire($statement->initializer);
					continue;
				}
				if (Collection_Roles::mask($statement->type_def())) {
					$slot = $this->locals[$id] = $this->fresh_owner($statement->type_def(), $statement->initializer);
					$this->field_places[$id] = $this->owner_fields($statement->type_def(), $slot);
				} else $this->field_places[$id] = $this->acquire_fields($statement->initializer);
				continue;
			}
			if ($projected_local && ($statement->type_def() instanceof generic_parameter_type
				|| ($this->function->signature->shared?->record && record_projection::fixed_snapshot_local($statement))
				|| ($this->function->signature->shared?->whole && generic_call_binding::collection($statement->type_def())))) {
				if (($statement->initializer instanceof ast_probe_word) && $statement->initializer->borrowed) {
					$this->locals[spl_object_id($statement)] = $this->sparse_slot($statement->initializer);
					continue;
				}
				if ($statement === $this->result_local) {
					$this->element_construct(new scalar_place('out', 'element'), $statement->initializer, $statement->type_def());
				} else $this->locals[spl_object_id($statement)] = $this->element_acquire($statement->initializer, target: $statement->type_def());
				continue;
			}
			if (($statement instanceof ast_index_compound || $statement instanceof ast_index_update)
				&& $this->integer_element($statement->target->type_def())) {
				$this->indexed_write_value($statement, [], false, $statement->target);
				continue;
			}
			if ($statement::class === ast_assignment_statement::class && $statement->operator && $this->integer_element($statement->local_def()->type_def())) {
				$this->element_compound($statement);
				continue;
			}
			if ($statement::class === ast_assignment_statement::class && $this->function->signature->shared?->record
				&& $statement->local_def()->type_def() instanceof record_type_definition) {
				// Projected fields, copied rows and ordinary inline records can coexist in one body.
				$id = spl_object_id($statement->local_def());
				if (isset($this->field_places[$id]) && ($this->locals[$id]->type ?? null) === 'element') {
					// The field addresses refer into this owner and stay stable through the commit.
					$this->replace_element($statement);
					continue;
				}
				if (isset($this->field_places[$id])) {
					$this->replace_fields($this->field_places[$id], $statement->value);
					continue;
				}
				if (($this->locals[$id]->type ?? null) === 'element') {
					if ($statement->value->projection === projected_delivery::whole_row) $this->replace_element($statement);
					else {
						// Keep the old row live through all fallible field acquisitions.
						$type = $statement->local_def()->type_def();
						$descriptor = $this->descriptor_for($type);
						$fresh = $this->function->place('element');
						$this->function->forwarded_storage[$fresh->name] = $descriptor;
						$mark = $this->function->row_mark();
						$this->function->begin_row($fresh, $descriptor);
						$this->scoped(fn() => $this->deliver_fields($statement->value, $this->row_fields($fresh, $type)));
						$this->function->instructions[] = lowered_element::transfer($this->function, physical_operation::commit, $this->locals[$id], $fresh, $descriptor);
						$this->function->end_rows($mark);
					}
					continue;
				}
			}
			if ($statement::class === ast_assignment_statement::class && $statement->local_def()->type_def() instanceof generic_parameter_type) {
				$this->replace_element($statement);
				continue;
			}
			$plain_local = $statement::class === ast_local_declaration::class || $statement instanceof ast_assignment_snapshot;
			if ($plain_local && $statement->type_def() instanceof runtime_byte_view) {
				$this->locals[spl_object_id($statement)] = $this->call($statement->initializer);
				continue;
			}
			if ($statement === $this->byte_view_length) {
				$field = $statement->initializer->arguments[0];
				$this->byte_view = $this->function->define(scalar_opcode::byte_view, [$this->reference($field)]);
			}
			if ($statement instanceof ast_destructure_source) {
				$this->locals[spl_object_id($statement)] = $this->destructure_source($statement);
				continue;
			}
			if ($statement::class === ast_local_declaration::class && $statement->type_def() instanceof weak_identity_provider) {
				if (!$statement->initializer instanceof ast_struct_default && !$statement->initializer instanceof ast_collection_expression) Scalar_Lowering::unsupported($statement);
				$storage = $this->declarations->application_hash_storage($statement->type_def()) ?? Scalar_Lowering::unsupported($statement);
				$drop = builtin_drop::from($storage);
				if ($drop === builtin_drop::shared) $slot = $this->empty_shared_slot();
				else {
					$slot = $this->function->place($drop->value);
					$this->function->define(scalar_opcode::hash_init, [$slot]);
					$this->function->instructions[] = new lowered_cleanup_local($drop, $slot);
					++$this->next_guard;
				}
				$this->locals[spl_object_id($statement)] = $slot;
				continue;
			}
			if ($statement::class === ast_local_declaration::class && $statement->type_def() instanceof position_index_type) {
				$call = $statement->initializer;
				$ids = $call->arguments[0];
				$key = $statement->type_def()->key;
				$index = $this->function->temporary_place('position_index');
				$type = $ids->type_def();
				$storage = $type instanceof record_type_definition ? $this->collection_prefix($this->record_source($ids), $type)
					: ($key->signed_word_scalar() ? $this->scalar_collection_operand($ids) : $this->sequence_source($ids));
				$strategy = $this->value($call->arguments[1]);
				$budget = isset($call->arguments[2]) ? $this->value($call->arguments[2]) : null;
				$this->function->instructions[] = new lowered_position_index($index, $storage, $key->name, $strategy, $budget);
				$this->function->instructions[] = new lowered_cleanup_local(new native_destructor("scpp_position_{$key->name}_drop"), $index);
				++$this->next_guard;
				$this->locals[spl_object_id($statement)] = $index;
				continue;
			}
			if (($writes = $this->destination?->writes($statement)) !== null) {
				if ($writes) $this->destination_append($statement, $writes);
				continue;
			}
			// Bind before any owning declaration path can construct or register cleanup.
			if ($statement instanceof ast_local_alias) {
				$this->aliases[$statement->declaration_key()] = $this->reference($statement->initializer);
				continue;
			}
			if ($statement instanceof ast_local_declaration) unset($this->aliases[$statement->declaration_key()]);
			if ($statement instanceof ast_local_declaration && $statement->type_def() instanceof generator_type_definition) {
				$this->locals[spl_object_id($statement)] = $this->open_cursor($statement->initializer);
				continue;
			}
			if ($statement instanceof ast_foreach_statement) {
				if ($statement->item_call) $this->collection_loop($statement);
				else $this->foreach_statement($statement);
				continue;
			}
			if ($statement instanceof ast_assignment_statement && $statement->replacement === replacement_mode::unchanged) continue;
			if ($statement instanceof ast_local_declaration && self::record_carrier($statement->type_def())) {
				$this->optional_record_local($statement);
				continue;
			}
			if ($statement::class === ast_assignment_statement::class && self::record_carrier($statement->local_def()->type_def())) {
				$slot = $this->optional_record_binding($statement->local_def());
				$write = fn() => $this->write_optional_record($slot, $statement->value, $statement->conversion());
				if ($statement->operator === binary_operator::coalesce) {
					$this->begin_flow();
					$this->short_selection($this->optional_record_presence($slot), null, $write);
				} elseif ($statement->operator === null) $write();
				else Scalar_Lowering::unsupported($statement);
				continue;
			}
			if ($statement instanceof ast_local_declaration && ($boxed = self::boxed_result_slot($statement->type_def())) !== null) {
				$slot = $this->locals[spl_object_id($statement)] = $this->native_value_slot($boxed);
				$this->scoped(function () use ($statement, $slot) {
					$value = $this->error_value($statement->initializer, $slot->type, $statement->initialization(), snapshot: true);
					$this->function->define(scalar_opcode::collection_move_replace, [$slot, $value]);
				});
				continue;
			}
			if ($this->authored_text_result() && $statement instanceof ast_local_declaration && self::string_result_carrier($statement->type_def())) {
				$slot = $this->locals[spl_object_id($statement)] = $this->native_value_slot('result_string');
				$this->scoped(function () use ($statement, $slot) {
					$value = $this->error_value($statement->initializer, 'result_string', $statement->initialization());
					$this->function->define(scalar_opcode::collection_move_replace, [$slot, $value]);
				});
				continue;
			}
			if ($statement instanceof ast_local_declaration && self::native_value($type = $statement->type_def())) {
				if (($direct = $this->direct_native_input($type, $statement->initializer, $statement->initialization())) !== null) {
					$this->locals[spl_object_id($statement)] = $direct;
					continue;
				}
				$slot = $this->locals[spl_object_id($statement)] = $this->opaque_slot($type);
				if ($statement->initializer instanceof ast_struct_default) continue;
				if ($statement->initialization() === value_conversion::empty_carrier && $statement->initializer->type_def()->scalar_kind() === value_kind::null) {
					$this->value($statement->initializer);
					continue;
				}
				if (self::native_collection($type) && $statement->initializer instanceof ast_collection_expression && !$statement->initializer->elements) continue;
				$this->scoped(fn() => $this->write_native_value($slot, $type, $statement->initializer, $statement->initialization()));
				continue;
			}
			if ($statement::class === ast_assignment_statement::class && $statement->string_append
				&& $statement->local_def()->type_def() instanceof carrier_type_definition) {
				$slot = $this->aliases[$statement->name] ?? $this->locals[spl_object_id($statement->local_def())];
				$this->scoped(fn() => $this->append_carried_string($statement, $slot));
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
			if ($statement instanceof ast_local_declaration && ($layout = $this->declarations->carrier($statement->type_def())?->direct) !== null) {
				$this->direct_carrier_local($statement, $layout);
				continue;
			}
			if ($statement::class === ast_assignment_statement::class && $this->declarations->carrier($statement->local_def()->type_def())?->direct !== null) {
				$this->assign_direct_carrier($statement);
				continue;
			}
			if ($statement instanceof ast_local_declaration && ($kind = self::box_kind($statement->type_def())) !== null) {
				$this->box_local($statement, $kind);
				continue;
			}
			if ($statement instanceof ast_property_compound && $statement->operator === binary_operator::coalesce
				&& ($statement->target instanceof ast_name_expression || $statement->target->key_write_root === null)
				&& $this->declarations->carrier($statement->target->type_def())?->direct !== null) {
				$this->scoped(function () use ($statement) {
					$slot = $this->field_write_destination($statement->target);
					$this->write_absent_carrier($slot, fn() => $this->write_direct_carrier($slot, $statement->value, $statement->conversion()));
				});
				continue;
			}
			if ($statement::class === ast_assignment_statement::class && self::box_kind($statement->local_def()->type_def()) !== null && $statement->operator === null && $statement->value->type_def() === $statement->local_def()->type_def()) {
				$this->scoped(fn() => $this->function->define(scalar_opcode::box_assign, [$this->locals[spl_object_id($statement->local_def())], $this->box_operand($statement->value)]));
				continue;
			}
			if ($statement::class === ast_assignment_statement::class && $statement->local_def()->type_def() instanceof boxed_type_definition && $statement->operator === null) {
				$this->scoped(function () use ($statement) {
					$temp = $this->boxed_input($statement->local_def()->type_def(), $statement->value, $statement->conversion());
					$this->function->define(scalar_opcode::box_assign, [$this->locals[spl_object_id($statement->local_def())], $temp]);
				});
				continue;
			}
			if ($statement instanceof ast_reset_statement) {
				$this->reset_local($statement);
				continue;
			}
			if (($statement instanceof ast_index_assignment || $statement instanceof ast_append_statement) && $statement->collection_call) {
				$call = $statement->collection_call;
				if ($statement instanceof ast_append_statement && ($field = $this->append_field($statement)) !== null
					&& ($reader = $this->runtime_binding($statement->value, $statement->value->type_def()))) {
					$this->fresh_append($statement, $reader, $field);
				} elseif (operation_requirements::projected_payload($call->receiver->type_def())) {
					// The guarded payload has descriptor-backed fields instead of a concrete receiver layout.
					$this->scoped_call_statement($call);
				} elseif (($call->receiver instanceof ast_index_expression || $call->receiver->member_borrow !== null)
					&& (Collection_Roles::mask($call->receiver->member_type()) & Generic_Capabilities::ELEMENT_ACCESS)) {
					$present = $statement instanceof ast_append_statement && $statement->receiver_present;
					$this->scoped(function () use ($call, $present) {
						$select = $this->collection_destination($call->receiver, $present);
						$signature = $this->published_direct_signature($call);
						$args = $this->arguments($call, $signature, true);
						$this->emit_bound_call($call, $signature, null, $select(), null, null, $args);
					});
				} else $this->scoped_call_statement($call);
				continue;
			}
			if (($statement instanceof ast_index_compound || $statement instanceof ast_index_update) && $statement->store_call) {
				if ($statement->operator === binary_operator::coalesce) $this->begin_flow();
				$this->scoped(fn() => $this->provider_update($statement));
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
					|| self::owner_hash_kind($root->element_type) === builtin_drop::hash_callable))
					|| self::nested_hash_mutation($root))) {
				$row = $statement instanceof ast_index_update || $statement instanceof ast_index_compound ? $statement->target->receiver : $statement->receiver;
				$leaf = $row->type_def();
				if (($statement instanceof ast_index_compound && $statement->string_append
						&& (vector_storage_kind::of($leaf) === vector_storage_kind::strings || self::string_hash($leaf)))
					|| ($statement instanceof ast_index_compound && $statement->operator === binary_operator::coalesce
						&& $leaf instanceof vector_type_definition && $leaf->element_type instanceof shared_record_type_definition)
					|| (($statement instanceof ast_index_assignment || $statement instanceof ast_append_statement) && self::nested_sequence($leaf))
					|| ($statement instanceof ast_index_assignment && (self::integer_vector_hash($row->type_def())
					|| self::owner_hash_kind($row->type_def()) === builtin_drop::hash_callable)) || vector_storage_kind::of($row->type_def()) === vector_storage_kind::integers || (self::native_integer_hash($row->type_def()) === builtin_drop::hash_string && !$statement instanceof ast_append_statement) || self::native_integer_hash($row->type_def()) === builtin_drop::hash_int64) {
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
				if (!$receiver->type_def() instanceof inline_box_type_definition && $receiver instanceof ast_name_expression
					&& $statement->value->type_def()->signed_word_scalar()) {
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
			if (($statement::class === ast_assignment_statement::class || $statement instanceof ast_property_compound)
				&& $statement->calculates_value() && $statement->execution_type() instanceof boxed_type_definition) {
				$this->scoped(fn() => $this->box_direct_update($statement, $statement->execution_type()));
				continue;
			}
			if ($statement::class === ast_update_statement::class || $statement instanceof ast_property_update) {
				$type = $statement instanceof ast_property_update ? $statement->target->type_def() : $statement->local_def()->type_def();
				if ($type instanceof boxed_type_definition) {
					$this->scoped(fn() => $this->box_direct_update($statement, $type));
					continue;
				}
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
				$this->scoped(fn() => $this->function->define(scalar_opcode::error_assign, [$slot, $this->error_value($statement->initializer, $type, $statement->initialization(), payload_type: $statement->type_def()->operand_payload())]));
				continue;
			}
			if ($statement::class === ast_assignment_statement::class && ($type = self::error_type($statement->local_def()->type_def())) !== null && $statement->operator === null) {
				$slot = $this->locals[spl_object_id($statement->local_def())];
				$this->scoped(fn() => $this->function->define(scalar_opcode::error_assign, [$slot, $this->error_value($statement->value, $type, $statement->conversion(), payload_type: $statement->local_def()->type_def()->operand_payload())]));
				continue;
			}
			if ($statement instanceof ast_take_statement) {
				$this->take_value($statement->value);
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
				if ($this->write_authored_root_throw($operand)) continue;
				$requirements = $this->requirements;
				if (!lowered_throw::literal_root($operand)) {
					$requirements?->require_at('exceptions', $statement);
					$this->scoped(fn() => $this->function->define(scalar_opcode::error_throw, [$this->error_value($operand, 'exception')]));
					continue;
				}
				$throw = new lowered_throw($statement);
				if (!$throw->catalog_failure) $requirements?->require_at('exceptions', $statement);
				$this->function->instructions[] = $throw;
				continue;
			}
			if ($statement::class === ast_local_declaration::class && $statement->type_def() instanceof lambda_type_definition && $statement->initializer instanceof ast_lambda_expression) {
				$this->locals[spl_object_id($statement)] = $this->closure($statement->initializer);
				continue;
			}
			if ($statement::class === ast_local_declaration::class && Lowered_Declarations::integer_word_storage($statement->type_def()) === 'u64' && $statement->initialization() === value_conversion::identity) {
				$slot = $this->locals[spl_object_id($statement)] ??= $this->function->place('u64');
				$this->function->store($slot, $this->value($statement->initializer));
			} elseif ($plain_local && (Lowered_Declarations::integer($statement->type_def()) || in_array($statement->type_def()->scalar_kind(), [value_kind::boolean, value_kind::null], true))
				&& $statement->initialization() === value_conversion::identity) {
				$this->scalar_initializer($statement);
			} elseif ($statement::class === ast_local_declaration::class
				&& in_array($statement->initialization() & value_conversion::OPERATION_MASK, [value_conversion::decimal_text, value_conversion::decimal_literal], true)) {
				$this->initialize($statement, $this->from_string($statement->type_def(), $statement->initializer, $statement->initialization()));
			} elseif ($statement::class === ast_local_declaration::class && $statement->type_def()->signed_word_scalar()
				&& (self::word_scalar($statement->initializer->type_def()) || $this->integer_element($statement->initializer->type_def()))
				&& in_array($statement->initialization(), [value_conversion::boolean_integer, value_conversion::integer_widen, value_conversion::integer_proven,
					value_conversion::floating_integer_proven, value_conversion::floating_integer_checked], true)) {
				$this->initialize($statement, $this->word_operand($statement->type_def(), $statement->initializer, $statement->initialization()));
			} elseif ($statement instanceof ast_local_declaration && $statement->type_def()->scalar_kind() === value_kind::boolean
				&& $statement->initialization() === (value_conversion::EXTRACT | value_conversion::identity) && $this->carrier_name($statement->initializer->type_def()) !== null) {
				$this->initialize($statement, $this->word_operand($statement->type_def(), $statement->initializer, $statement->initialization()));
			} elseif ($statement instanceof ast_local_declaration && $statement->type_def()->scalar_kind() === value_kind::boolean
				&& in_array($statement->initialization(), [value_conversion::integer_boolean, value_conversion::floating_boolean], true)) {
				$this->initialize($statement, $this->word_operand($statement->type_def(), $statement->initializer, $statement->initialization()));
			} elseif ($statement instanceof ast_local_declaration && $statement->type_def()->scalar_kind() === value_kind::null && $statement->initialization() === value_conversion::unbox_typed) {
				$this->scoped(function () use ($statement) {
					$source = $statement->initializer;
					$type = $source->type_def();
					$read = $statement->type_def()->lower_cpp_conversion($statement->initialization(), 'input', source_type: $type);
					$recipe = new cpp_inline_adapter('check_boxed_null', [new cpp_adapter_parameter($type, 'input', cpp_adapter_mode::const_reference)],
						type_void::instance(), '(void)' . $read . ';', false, headers: $type->cpp_headers());
					$this->function->instructions[] = new lowered_runtime_call($recipe->pattern, $recipe->headers[0],
						[new lowered_runtime_argument($type->name, $this->box_operand($source))], null, adapter: new lowered_native_adapter($recipe));
				});
				$this->initialize($statement, 0);
			} elseif ($statement instanceof ast_local_declaration && $statement->initialization() === value_conversion::unbox_typed
				&& Lowered_Declarations::scalar_storage($statement->type_def()) === 'i64') {
				$this->initialize($statement, $this->word_operand($statement->type_def(), $statement->initializer, $statement->initialization()));
			} elseif ($statement::class === ast_local_declaration::class && $statement->type_def()->scalar_kind() === value_kind::floating
				&& (in_array($statement->initialization(), [value_conversion::identity, value_conversion::numeric_floating, value_conversion::unbox_typed], true)
					|| ($statement->initialization() & value_conversion::EXTRACT))) {
				$slot = $this->locals[spl_object_id($statement)] ??= $this->function->place('f64');
				$this->function->store($slot, $this->word_operand($statement->type_def(), $statement->initializer, $statement->initialization()));
			} elseif ($plain_local && ($statement->initialization() & value_conversion::EXTRACT)
				&& (Lowered_Declarations::scalar_storage($statement->type_def()) !== null || $statement->type_def() instanceof enum_type_definition)) {
				$output = $this->function->place();
				$this->scoped(fn() => $this->function->store($output, $this->word_operand($statement->type_def(), $statement->initializer, $statement->initialization())));
				$this->initialize($statement, $this->function->load($output));
			} elseif ($statement::class === ast_local_declaration::class && Lowered_Declarations::subword_integer($statement->type_def())) {
				$this->initialize($statement, $this->word_operand($statement->type_def(), $statement->initializer, $statement->initialization()));
			} elseif ($plain_local && Lowered_Declarations::handle($statement->type_def())) {
				$this->owner_local($statement);
			} elseif ($statement::class === ast_assignment_statement::class && Lowered_Declarations::handle($statement->local_def()->type_def()) && $statement->operator === null) {
				$slot = $this->aliases[$statement->name] ?? $this->locals[spl_object_id($statement->local_def())];
				$this->assign_owner($slot, $statement->value, $statement->conversion());
			} elseif ($plain_local && ($storage = Lowered_Declarations::owned_text_storage($statement->type_def())) !== null) {
				$place = $this->function->place($storage);
				$this->initialize_string($place, $statement->initializer, $statement->initialization());
				$this->locals[spl_object_id($statement)] = $place;
			} elseif ($statement::class === ast_local_declaration::class && $statement->type_def() instanceof type_segment_range) {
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
					else $this->function->define(scalar_opcode::byte_store, [$slot, $this->word_operand($type->element, $statement->value, $statement->conversion())]);
				});
			} elseif (self::string_field_mutation($statement)) {
				$this->scoped(fn() => $this->append_string_field($statement));
			} elseif ($statement instanceof ast_field_unset) {
				$this->scoped(function () use ($statement) {
					$slot = $this->reference($statement->target);
					$this->function->instructions[] = lowered_owner_write::publish($slot, false);
				});
			} elseif ($statement instanceof ast_field_assignment) {
				if ($this->function->signature->shared?->record && $statement->target->type_def() instanceof generic_parameter_type)
					$this->projected_member_store($statement);
				else $this->assign_field($statement);
			} elseif ($statement::class === ast_local_declaration::class && vector_storage_kind::of($statement->type_def()) === vector_storage_kind::strings
				&& (self::checked_text_vector($statement->initializer->type_def())
				|| ($statement->initializer instanceof ast_index_expression && (self::native_collection($statement->initializer->receiver->type_def())
				|| self::nested_sequence($statement->initializer->receiver->type_def()) || self::application_hash_field($statement->initializer->receiver->type_def()) === 'hash_string_vector_string')) || $statement->initializer instanceof ast_collection_expression || self::falseable_string_vector($statement->initializer->type_def()) || self::optional_text_vector($statement->initializer->type_def()))) {
				$slot = $this->locals[spl_object_id($statement)] = $this->string_vector_slot();
				$this->scoped(fn() => $this->write_string_vector($slot, $statement->initializer, $statement->initialization()));
			} elseif ($statement::class === ast_assignment_statement::class && vector_storage_kind::of($statement->local_def()->type_def()) === vector_storage_kind::strings && $statement->operator === null) {
				$slot = $this->locals[spl_object_id($statement->local_def())];
				$this->scoped(fn() => $this->write_string_vector($slot, $statement->value, $statement->conversion()));
			} elseif ($statement::class === ast_local_declaration::class && vector_storage_kind::of($statement->type_def()) === vector_storage_kind::strings
				&& $statement->initializer instanceof ast_field_expression && self::published_field($statement->initializer)) {
				$slot = $this->locals[spl_object_id($statement)] = $this->string_vector_slot();
				$this->function->instructions[] = $this->native_field($statement->initializer, $slot);
			} elseif ($statement::class === ast_local_declaration::class && vector_storage_kind::of($statement->type_def()) === vector_storage_kind::strings
				&& $statement->initializer instanceof ast_call_expression && ($fn = $this->runtime_binding($statement->initializer, $statement->type_def())) !== null) {
				$slot = $this->locals[spl_object_id($statement)] = $this->string_vector_slot();
				$this->scoped(function () use ($fn, $statement, $slot) {
					$this->function->instructions[] = $this->runtime_call($fn, $statement->initializer, $slot);
				});
			} elseif ($plain_local && vector_storage_kind::of($statement->type_def()) === vector_storage_kind::integers) {
				$this->vector_local($statement);
			} elseif ($statement::class === ast_local_declaration::class && vector_storage_kind::of($statement->type_def()) === vector_storage_kind::strings) {
				$this->locals[spl_object_id($statement)] = $this->string_vector_operand($statement->initializer, true);
			} elseif ($statement::class === ast_local_declaration::class && $statement->type_def() instanceof dense_storage_type) {
				$this->sequence_local($statement);
			} elseif (($statement instanceof ast_append_statement || $statement::class === ast_index_assignment::class)
				&& ($type = $statement->receiver->type_def()) instanceof vector_type_definition) {
				$this->scoped(fn() => $this->vector_write($statement, $type));
			} elseif ($statement::class === ast_assignment_statement::class && $statement->local_def()->type_def()->scalar_kind() === value_kind::string
				&& $statement->operator === null && $statement->conversion() === (value_conversion::EXTRACT | value_conversion::identity)
				&& $statement->value->type_def() instanceof carrier_type_definition && $statement->value->type_def()->payload_type->scalar_kind() === value_kind::string) {
				$place = $this->aliases[$statement->name] ?? $this->locals[spl_object_id($statement->local_def())];
				$this->scoped(fn() => $this->extract_string($place, $statement->value));
			} elseif ($statement::class === ast_assignment_statement::class) {
				$place = $this->aliases[$statement->name] ?? $this->locals[spl_object_id($statement->local_def())];
				if ($place instanceof scalar_place && $place->type === 'string'
					&& ($statement->string_append || ($statement->operator === null
						&& in_array($statement->conversion(), [value_conversion::identity, value_conversion::unbox_assignment], true)))) {
					$this->string_assignment($place, $statement);
					continue;
				}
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
						$temp = $this->empty_sequence_slot($type);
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
						$value = $this->owned_sequence_value($type, $statement->value, immediate: true);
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
				if (Lowered_Declarations::scalar_storage($type = $statement->local_def()->type_def()) !== null) {
					$this->write_scalar_local($statement, $place, $type);
					continue;
				}
				if ($statement->local_def()->type_def() instanceof enum_type_definition
					&& ($statement->conversion() & value_conversion::EXTRACT)) {
					$this->function->store($place, $this->word_operand($statement->local_def()->type_def(), $statement->value, $statement->conversion()));
					continue;
				}
				// Source replacement preserves copy or consume intent. Only this invocation knows
				// whether the selected local has pending completion guards.
				if ($statement->operator === null && $place instanceof scalar_place && isset($this->pending_records[$place->name])
					&& self::deferred_local($statement->local_def())) {
					$this->establish_record($place, $statement->value, $statement->conversion());
					continue;
				}
				if ($place instanceof scalar_place && $statement->operator === null
					&& $statement->local_def()->type_def() instanceof record_type_definition
					&& self::record_carrier($statement->value->type_def())
					&& $statement->conversion() === (value_conversion::EXTRACT | value_conversion::identity)) {
					$this->scoped(fn() => $this->replace_record($place, $this->checked_record_payload($statement->value)));
					continue;
				}
				if ($statement->operator !== null || $statement->conversion() !== value_conversion::identity) Scalar_Lowering::unsupported($statement);
				if (Lowered_Declarations::managed_record($statement->local_def()->type_def())) {
					$this->scoped(fn() => $this->assign_record($statement, $place));
					continue;
				}
				$this->function->store($place, $this->value($statement->value));
			} elseif ($statement instanceof ast_index_assignment && $statement->receiver->type_def() instanceof segment_type) {
				$segment = $statement->receiver->type_def();
				$element = $segment->element;
				if ($this->function->signature->caller_vector_segment && thread_access::transferable($element)) {
					$receiver = $this->reference($statement->receiver);
					$index = $this->value($statement->index);
					$value = $this->word_operand($element, $statement->value, $statement->conversion());
					$slot = $this->function->temporary_place(compact_buffer::slot($element));
					$this->function->instructions[] = new lowered_segment_slot($receiver, $index, false, $slot);
					$this->function->store($slot, $value);
					continue;
				}
				if ($statement->conversion() !== value_conversion::identity) Scalar_Lowering::unsupported($statement);
				if ($element instanceof record_type_definition) {
					$layout = $this->declarations->layout($element, $this->function);
					if ($this->function->signature->caller_vector_segment
						&& $element->declaration instanceof ast_payload_enum_declaration
						&& (!$layout->inert_words() || !$layout->composed_range || ($layout->fields['case_tag'] ?? null) !== 'i64'))
						Scalar_Lowering::unsupported($statement);
					if (!$layout->scalar_fields_only($this->function->layouts, $this->function->signature->caller_vector_segment))
						Scalar_Lowering::unsupported($statement);
					$receiver = $this->reference($statement->receiver);
					$index = $this->value($statement->index);
					$slot = $this->function->temporary_place($layout->name);
					// Check the selected writable record before evaluating the replacement.
					$this->function->instructions[] = new lowered_segment_slot($receiver, $index, false, $slot);
					$this->function->store($slot, $this->value($statement->value));
					continue;
				}
				if ($element->scalar_kind() === value_kind::floating || $element->scalar_kind() === value_kind::boolean) {
					$receiver = $this->reference($statement->receiver);
					$index = $this->value($statement->index);
					$floating = $element->scalar_kind() === value_kind::floating;
					$value = $floating ? $this->float_operand($statement->value) : $this->value($statement->value);
					$slot = $this->function->temporary_place($floating ? 'f64' : 'bool');
					$this->function->instructions[] = new lowered_segment_slot($receiver, $index, false, $slot);
					$this->function->store($slot, $value);
					continue;
				}
				if (!$statement->receiver->type_def()->element->signed_word_scalar()) Scalar_Lowering::unsupported($statement);
				$this->function->define(scalar_opcode::segment_write, [$this->reference($statement->receiver), $this->value($statement->index), $this->value($statement->value)]);
			} elseif ($statement::class === ast_index_assignment::class && $statement->byte_access !== null) {
				$this->write_string_byte($statement);
			} elseif ($statement instanceof ast_return_statement && $statement->value === null && $this->function->signature->void) {
				$this->function->return_kind = scalar_return::absent;
			} elseif ($statement instanceof ast_discard_statement) {
				$this->discard_expression($statement->value);
			} elseif ($statement instanceof ast_call_statement) {
				$this->scoped_call_statement($statement->value);
			} elseif ($statement instanceof ast_return_statement && $statement->value !== null) {
				$this->return_value($statement);
			} else Scalar_Lowering::unsupported($statement);
		}
		if ($this->function->signature->async) {
			$this->task_statement = $outer;
			$this->task_origins[count($this->function->places)] = $outer;
		}
	}

	/** Initialize a named binding at its declaration or parameter entry. */
	private function initialize(ast_local_binding $binding, int|string $value): void
	{
		$id = spl_object_id($binding);
		$target = $this->locals[$id] ?? null;
		if (($this->has_flow || ($this->function->signature->async && async_task_binding::cooperative_words())) && $target === null) $target = $this->locals[$id] = $this->function->place(Lowered_Declarations::addressable_word($binding->type_def()) ?? 'i64');
		if ($target instanceof scalar_place) $this->function->store($target, $value);
		else {
			$this->locals[$id] = $value;
			$type = $binding->type_def();
			if ($type->integer_fits_int64() || Lowered_Declarations::integer($type) || $type->scalar_kind() === value_kind::boolean) $this->unplaced[$id] = Lowered_Declarations::addressable_word($type) ?? 'i64';
		}
	}

}
