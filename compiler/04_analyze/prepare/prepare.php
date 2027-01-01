<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/collection_roles.php';

/** Chooses the entry return conversion from known value facts and the native target range. */
final class Exit_Preparation
{
	/** Decide the native exit boundary once; unknown values retain a required runtime check. */
	public static function decide(?int $constant /** int64 */, entry_target $target, ast_node $span): exit_conversion
	{
		if ($constant === null) {
			return exit_conversion::checked;
		}
		if (!$target->contains($constant)) {
			throw new diagnostic($span->source(), $span->byte_start(),
				'Entry return is outside native int range');
		}
		return exit_conversion::proven;
	}
}

/** A conditional take retains its expression instead, so only its own failure can restore a result. */
enum unavailable_storage
{
	case uninitialized;
	case consumed;
	case moved;
}

/**
 * Prepares a body in source order, resolving locals and calls and retaining only the additional facts lowering needs.
 */
final class Preparation
{
	/** PROPERTIES */
	/**
	 * Source-order visibility index, not a declaration collector; native non-owning declaration references.
	 *
	 * @var array<string,ast_local_binding>[]
	 */
	private array $local_frames /** list<array<string,ast_local_binding>> */ = [];
	/** Definitely initialized fresh payloads by binding identity. @var bool[] */
	private array $take_ready /** array<int,bool> */ = [];
	/** A private status proves the outcome of one exact take. @var ast_take_expression[] */
	private array $take_status /** array<int,ast_take_expression> */ = [];
	/** Transfers visible to handlers and finalizers of the current protected region. @var unavailable_storage[] */
	private array $consumed_on_exit /** array<int,unavailable_storage> */ = [];
	/** Slots exposed by local aliases or reference captures; shared by take and object guards. @var bool[] */
	private array $take_borrowed /** array<int,bool> */ = [];
	/** Storage unavailable on at least one reachable path. @var array<int,unavailable_storage|ast_take_expression> */
	private array $unavailable = [];
	/** Unavailable storage on break and continue edges by destination and direction. @var array<int,array<int,unavailable_storage|ast_take_expression>> */
	private array $storage_transfers = [];
	/** @var ast_node[] Active unique borrows across field updates and method arguments. */
	private array $selected_unique_slots /** array<uint32,ast_node> */ = [];
	/** Allocated only for a body that contains a native retaining call. */
	private ?Bound_Slots $bound_slots = null;
	/** @var list<ast_call_expression>|null Allocated only for a host-authorized runtime unit. */
	private ?array $observation_calls = null;
	private ?native_handle_operation $handle_operation = null;
	/** @var ast_call_expression[] Scoped indexes to verify once the body is settled. */
	private array $position_indexes /** list<ast_call_expression> */ = [];
	private bool $unknown_initializers = false;
	private ?ast_lambda_expression $enclosing_lambda = null;
	/** A verified packed regex lambda can own ordinary local mixed slots. */
	private bool $regex_box_locals = false;
	private ?inline_box_type_definition $boxed_transform_locals = null;
	private bool $borrows_receiver = false;
	/** Conservative sum across lexical scopes; reset at every body preparation. */
	private int $array_bytes /** uint32 */ = 0;
	private bool $has_lambda_local = false;
	/**
	 * Latest completed writes; null means unknown after a mutable borrow or update, absent means original initializer.
	 * Transient non-owning body-local index; no alias graph or callee effects are retained.
	 * @var (local_scalar_fact|null)[]
	 */
	private array $latest_writes /** array<uint32,local_scalar_fact|null> */ = [];
	/** Dominating test or remaining union arm by local storage ID. @var (narrowed_record_view|ast_expression)[] */
	private array $guards /** array<uint32,narrowed_record_view|ast_expression> */ = [];
	/** Guarded argument reads in the current expression, indexed by slot with the first read position. @var int[] */
	private array $guard_reads /** array<uint32,uint32> */ = [];
	private ?operation_requirements $requirements = null;
	private ?string $generic_failure = null;
	private int $statement_visits /** uint32 */ = 0;
	private int $expression_visits /** uint32 */ = 0;
	private int $name_lookups /** uint32 */ = 0;
	/** Retain the innermost active loop during preparation of this callable. */
	private ?ast_repeating_statement $loop = null;
	/** Active writable collection loops, keyed by canonical local storage ID in this callable. @var array<int,true> */
	private array $iterated_collections /** array<uint32,bool> */ = [];
	/** Reachable nonlocal exits, keyed by destination token and direction. @var bool[] */
	private array $outward /** array<int,bool> */ = [];
	/** Current finalizer boundary for lexical transfer checks. */
	private ?ast_block $finalizer_block = null;
	/** Nearest active switch; the later opening token selects the innermost break target. */
	private ?ast_switch_statement $switch = null;
	/** Readonly constructor states joined at each destination switch. @var array<int,array<string,int>> */
	private array $switch_break_states /** array<int,array<string,int>> */ = [];
	/** Inherited by nested statements inside a finalizer. */
	private bool $in_finalizer = false;
	/** Permission is lexical and restored before each sibling finally region. */
	private bool $in_catch = false;
	private int $suspension_count = 0;
	/** Traversal state: current-instance access is unavailable while preparing base arguments. */
	private bool $initializing_base = false;
	/** Transient initialization proof, owned only while preparing a constructor. */
	private ?Constructor_Initialization $constructor_initialization = null;
	/** Native non-owning context for this body's variable lookup and dependency registration. */
	private scope $symbols;
	/** Native non-owning owner of the facts being prepared. */
	private ast_function_body $owner;
	/** Retain the coordinator while recording dependencies for this preparation. */
	private ?Dependency_Watches $dependencies = null;

	/** METHODS */
	/** Standalone clients use the same declaration-before-body orchestration as multifile programs. */
	public function prepare(ast_file_node $file, entry_target $target): prepared_entry
	{
		return Program_Preparation::prepare('entry', ['entry' => $file], $target)->entry;
	}

	/** Prepare only the selected executable body, consuming already settled callable contracts. */
	public function entry(ast_file_node $file, entry_target $target, scope $symbols, ?Dependency_Watches $dependencies = null): void
	{
		$main = $file->main();
		if ($main === null) {
			return;
		}
		$this->function_body($main->body(), $symbols, $target, $dependencies);
	}

	/** Reset one body, reject duplicate locals, and settle its facts and traversal statistics. */
	public function function_body(ast_function_body $syntax, scope $symbols, ?entry_target $target = null, ?Dependency_Watches $dependencies = null): void
	{
		$this->symbols = $symbols;
		$this->owner = $syntax;
		$this->take_ready = $this->take_status = $this->take_borrowed = [];
		$this->consumed_on_exit = [];
		$this->unavailable = $this->storage_transfers = [];
		$this->dependencies = $dependencies;
		$dependencies?->forget($syntax);
		Function_Preparation::reset_body($syntax);
		// Declaration collection owns duplicate chains on the authored body, including shared parameters.
		$authored = $syntax->parent->instance?->method->declaration();
		$errors = Declaration_Diagnostics::locals($authored?->body() ?? $syntax);
		if ($errors !== []) {
			throw new diagnostic_group($errors);
		}
		$generic = $syntax->parent->is_symbolic_generic();
		if ($generic) {
			require_once __DIR__ . '/shared_generics.php';
			$this->requirements = Generic_Routes::attempt(static fn() => operation_requirements::begin($syntax->parent), $this->generic_failure);
		}
		try {
			if ($syntax->lexical_root()->type_availability->byte_operations) $this->observation_calls = [];
			$this->body($syntax->statements, $syntax->source(),
				($target === null ? $syntax->byte_end() : strlen($syntax->source()->content)), $target,
				$syntax);
			$methods = $syntax->lexical_root()->type_availability->native_handle_methods;
			if ($methods && $syntax->parent->parent instanceof ast_record_declaration) {
				$expected = $methods[$syntax->parent->parent->name()][$syntax->parent->short_name] ?? null;
				if ($expected !== $this->handle_operation) {
					throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Missing native SDK handle operation in owner method');
				}
			}
			if ($this->bound_slots !== null) $this->bound_slots->verify($syntax);
			if ($this->observation_calls) runtime_byte_operation::verify($syntax, $this->observation_calls);
			foreach ($this->position_indexes as $index) position_index_type::verify_scope($syntax, $index);
		} finally {
			$contract = $this->requirements;
			$this->requirements = null;
			$this->bound_slots = null;
			$this->position_indexes = [];
			$this->observation_calls = null;
			$this->handle_operation = null;
			$this->guards = [];
			$this->guard_reads = [];
			$this->constructor_initialization = null;
		}
		Scoped_Byte_View::prepare($syntax);
		Last_Use_Transfer::prepare($syntax);
		$syntax->settle_preparation($this->statement_visits, $this->expression_visits, $this->name_lookups,
			$target);
		if ($generic) {
			$summary = $contract ? Generic_Routes::attempt(static fn() => $contract->summary($syntax->parent), $this->generic_failure) : null;
			$syntax->parent->summarize_generic($summary, $this->generic_failure);
		}
	}

	/**
	 * Initialize one function traversal; a null exit target denotes an ordinary function with an explicit return type.
	 *
	 * @param ast_statement[] $syntax
	 */
	private function body(array $syntax /** list<ast_statement> */,
		source_file $source, int $end /** uint32 */, ?entry_target $target, ast_function_body $owner): void
	{
		$this->local_frames = [[]];
		$this->array_bytes = 0;
		$this->has_lambda_local = false;
		$this->enclosing_lambda = null;
		$this->borrows_receiver = false;
		$this->guards = [];
		$this->unknown_initializers = false;
		$this->latest_writes = [];
		/** @var ast_function_declaration $function */
		$function = $owner->parent;
		$this->constructor_initialization = $function->is_constructor() && $function->parent instanceof ast_record_declaration
			? new Constructor_Initialization($function->parent) : null;
		$view = null;
		foreach ($function->parameters as $parameter) {
			if ($parameter instanceof ast_field_parameter && isset($this->constructor_initialization->states[$parameter->short_name])) {
				$this->constructor_initialization->states[$parameter->short_name] = 1;
			}
			if ($parameter->type_def() instanceof record_type_definition && $parameter->mode === passing_mode::value) {
				$this->dependencies?->watch($this->symbols->entry($parameter->type_def()->declaration->symbol_key()), $owner);
				$this->reserve_array_bytes($parameter->type_def()->array_bytes(), $parameter);
			}
			if ($parameter->type_def() instanceof callback_view_type) $view = $parameter;
			$this->local_frames[0][$parameter->declaration_key()] = $parameter;
		}
		$this->statement_visits = 0;
		$this->expression_visits = 0;
		$this->name_lookups = 0;
		$this->loop = null;
		$this->switch_break_states = [];
		$this->outward = [];
		$completion = $this->sequence($syntax, $source, $target, $function, $view);
		if (($completion & statement_completion::fallthrough) !== 0) $this->constructor_initialization?->complete($owner);
		if (($target === null) && ($completion & statement_completion::fallthrough) !== 0 && ($function->return_type_def()->return_behavior() !== return_behavior::no_value)
			&& !ast_function_declaration::produces_iterator($function)) {
			throw new diagnostic($source, $end, $function->return_type_def()->return_behavior() === return_behavior::no_continuation ? 'A never function cannot fall through' : 'Non-void function requires a value return');
		}
		$owner->implicit_zero_exit = $target !== null && ($completion & statement_completion::fallthrough) !== 0;
		if ($owner->implicit_zero_exit && $source->flavor !== flavor::php) {
			throw new diagnostic($source, $end, 'Entry slice requires an explicit value return');
		}
	}

	/** Publish a settled input once. A missing provider retires only the shared
	 * candidate. Source checking and the independent lifetime proofs continue. */
	private function publish_input(ast_expression $value, bool $output = false, bool $delivery = false): void
	{
		if (!$this->requirements) return;
		if ($output) $this->requirements->exclude_worker();
		if (!Generic_Routes::attempt(fn() => $delivery ? $this->requirements->delivery($value)
			: $this->requirements->input($value), $this->generic_failure))
			$this->requirements = null;
	}

	/** A missing storage convention retires the shared candidate without interrupting source checks.
	 * Pass null where the operation has no shared representation. */
	private function require_operation(ast_statement $statement, string $context, ?\Closure $publish): void
	{
		if ($publish && Generic_Routes::attempt($publish, $this->generic_failure)) return;
		if (!$publish || $this->generic_failure === null)
			Generic_Routes::attempt(fn() => Generic_Routes::unavailable($statement, 'element.unbound_operation',
				__METHOD__, __LINE__, $context), $this->generic_failure);
		$this->requirements = null;
	}

	/** One traversal per block; completion is transient and never a copied prepared statement tree.
	 * @param ast_statement[] $syntax
	 */
	private function sequence(array $syntax /** list<ast_statement> */, source_file $source,
		?entry_target $target, statement_return_target $function, ?ast_parameter_declaration $view = null): int /** uint8 */
	{
		$generator = ast_function_declaration::produces_iterator($function) ? $function->return_type_def() : null;
		$completion = statement_completion::fallthrough;
		$scratch = $this->requirements?->scratch;
		$block = $scratch?->block_mark();
		$has_projection = false;
		$previous = null;
		foreach ($syntax as $statement)
		{
			$this->statement_visits++;
			$interval = $scratch?->temporary_mark();
			$this->requirements?->count_statement();
			$this->guard_reads = [];
			if (($completion & statement_completion::fallthrough) === 0) {
				throw new diagnostic($statement->source(), $statement->byte_start(),
					$completion === statement_completion::returns ? 'Statements after return are outside the entry slice'
					: 'Statements after unconditional control transfer are not supported');
			}
			if ($view !== null && !($statement instanceof ast_call_statement || $statement instanceof ast_if_statement)) {
				throw new diagnostic($source, $statement->byte_start(), 'A callback view consumer permits only direct invocation or forwarding, optionally guarded by its bool parameter');
			}
			if ($generator instanceof generator_type_definition && $statement instanceof ast_try_statement && $statement->handlers) {
				throw new diagnostic($source, $statement->byte_start(), 'Catch arms in yield producers are deferred');
			}
			if ($generator instanceof generator_type_definition
				&& !($statement instanceof ast_try_statement || $statement instanceof ast_throw_statement
					|| $statement instanceof ast_yield_statement || $statement instanceof ast_echo_statement
					|| $statement instanceof ast_call_statement || $statement instanceof ast_discard_statement || $statement instanceof ast_return_statement
					|| $statement instanceof ast_local_declaration || $statement instanceof ast_storage_write
					|| $statement instanceof ast_block_statement || $statement instanceof ast_foreach_statement || $statement instanceof ast_if_statement || $statement instanceof ast_loop_statement
					|| $statement instanceof ast_break_statement || $statement instanceof ast_continue_statement)) {
				throw new diagnostic($source, $statement->byte_start(), 'Yield slice supports locals, writes, conditionals, loops, yields, echo, calls, try/finally, throw and bare return only');
			}
			$next = statement_completion::fallthrough;
			$barrier = $statement instanceof ast_repeating_statement || $statement instanceof ast_try_statement || $statement instanceof ast_switch_statement;
			if ($barrier) {
				$outer_ready = $this->take_ready;
				$this->take_status = [];
			}
			if ($statement instanceof ast_yield_statement) {
				if ($this->in_finalizer) throw new diagnostic($source, $statement->byte_start(), 'Cannot yield inside finally');
				if (!($generator instanceof generator_type_definition)) {
					throw new diagnostic($source, $statement->byte_start(), 'Yield requires an Iterator return contract');
				}
				if (($statement->key === null) !== ($generator->iteration_key_type() === null)) {
					throw new diagnostic($source, $statement->byte_start(), 'Yield key must match the Iterator contract');
				}
				if ($statement->key !== null) {
					$this->value($statement->key);
					$statement->key_conversion = $generator->iteration_key_type()->prepare_conversion($statement->key, conversion_context::typed_destination);
				}
				$this->value($statement->value, destination: $generator->iteration_value_type());
				$statement->conversion = $generator->iteration_value_type()->prepare_conversion($statement->value, conversion_context::typed_destination);
				$this->forget_values();
				if ($this->requirements) $this->require_operation($statement, 'generator frame', null);
			}
			elseif ($statement instanceof ast_base_statement) {
				$this->base_initialization($statement->value);
				if ($this->requirements) $this->require_operation($statement, 'base initialization', null);
			}
			elseif ($statement instanceof ast_loop_transfer) {
				$next = $this->transfer($statement, $source, $generator instanceof generator_type_definition);
			}
			elseif ($statement instanceof ast_foreach_statement) {
				$next = $this->foreach_loop($statement, $source, $target, $function);
				if ($this->requirements)
					$this->require_operation($statement, 'iteration source and item lifetime', fn() => $this->requirements->iteration_operation($statement));
			}
			elseif ($statement instanceof ast_for_statement) {
				$next = $this->for_loop($statement, $source, $target, $function, $previous);
			}
			elseif ($statement instanceof ast_loop_statement) {
				$next = $this->loop($statement, $source, $target, $function);
			}
			elseif ($statement instanceof ast_rethrow_statement) {
				if (!$this->in_catch) throw new diagnostic($source, $statement->byte_start(), 'Bare throw requires an enclosing catch body');
				$next = statement_completion::throws;
			}
			elseif ($statement instanceof ast_throw_statement) {
				$this->prepare_throw($statement->operation);
				$this->publish_input($statement->operation);
				$next = statement_completion::throws;
			}
			elseif ($statement instanceof ast_try_statement) {
				$next = $this->try_statement($statement, $source, $target, $function);
				if ($this->requirements)
					$this->require_operation($statement, 'exception cleanup', fn() => $this->requirements->handler_operation($statement));
			}
			elseif ($statement instanceof ast_switch_statement) {
				$next = $this->switch_statement($statement, $source, $target, $function);
			}
			elseif ($statement instanceof ast_block_statement) {
				$outer_guards = $this->guards;
				$this->local_frames[] = [];
				try {
					$next = $this->sequence($statement->body->statements, $source, $target, $function);
				} finally {
					array_pop($this->local_frames);
				}
				// A guard's native pointer is scoped to its declaration. Keep only surviving outer proofs.
				foreach ($this->guards as $id => $guard) {
					if (($outer_guards[$id] ?? null) !== $guard) unset($this->guards[$id]);
				}
			}
			elseif ($statement instanceof ast_if_statement) {
				$next = $this->conditional($statement, $source, $target, $function, $view);
			}
			elseif ($statement instanceof ast_local_alias) {
				$this->local_alias($statement);
				if ($this->requirements) $this->require_operation($statement, 'local alias lifetime', null);
			}
			elseif ($statement instanceof ast_local_declaration) {
				$this->declaration($statement);
				if ($statement->initializer->completion() === return_behavior::no_continuation) $next = statement_completion::throws;
				$this->require_inline_box_body($statement->type_def(), $statement);
				if ($generator instanceof generator_type_definition && $statement->type_def() instanceof generator_type_definition) {
					throw new diagnostic($source, $statement->byte_start(), 'Nested cursor locals are deferred');
				}
				if ($this->requirements)
					$this->require_operation($statement, 'local initialization', fn() => $this->requirements->local_operation($statement, $this->enclosing_lambda));
			}
			elseif ($statement instanceof ast_field_unset) {
				$this->bind_property_write($statement->target);
				if (Resolved_Value::storage_mode($statement->target->type_def()) !== value_storage_mode::weak) {
					throw new diagnostic($source, $statement->target->byte_start(), 'Field unset requires a weak instance field');
				}
				if ($this->requirements) $this->require_operation($statement, 'weak field release', null);
			}
			elseif ($statement instanceof ast_property_compound) {
				$this->prepare_property_compound($statement);
				if ($this->requirements)
					$this->require_operation($statement, 'field replacement', fn() => $this->requirements->field_write($statement));
			}
			elseif ($statement instanceof ast_field_assignment) {
				$this->prepare_field_assignment($statement);
				if ($this->requirements)
					$this->require_operation($statement, 'field assignment', fn() => $this->requirements->field_write($statement));
			}
			elseif ($statement instanceof ast_index_compound) {
				$this->prepare_index_compound($statement);
				if ($this->requirements)
					$this->require_operation($statement, 'indexed replacement', fn() => $this->requirements->indexed_update($statement));
			}
			elseif ($statement instanceof ast_index_assignment) {
				$this->prepare_index_assignment($statement);
				if ($this->requirements)
					$this->require_operation($statement, 'indexed assignment', fn() => $this->requirements->index_write($statement));
			}
			elseif ($statement instanceof ast_append_statement) {
				$prepared_root = null;
				if ($statement->receiver instanceof ast_field_expression) {
					$this->bind_property_write($statement->receiver, payload: true);
					$prepared_root = $statement->receiver->key_write_root;
				} else {
					$this->value($statement->receiver);
					$root = $statement->receiver;
					if ($root instanceof ast_index_expression) {
						$root->prepare_collection_borrow();
						$prepared_root = ast_index_expression::boxed_path_root($root) ?? ast_index_expression::nested_collection_root($root);
						$root = $prepared_root;
					}
					$binding = $root instanceof ast_name_expression ? $root->local_binding() : null;
					if ($binding === null && $prepared_root === null && !($root instanceof ast_field_expression)) {
						throw new diagnostic($statement->source(), $statement->byte_start(), 'Append requires writable local storage');
					}
					$this->require_collection_available($statement, $binding);
					Readonly_Access::write($root, true);
				}
				$type = $statement->receiver->prepare_collection_borrow();
				$inline_box_append = $type instanceof inline_box_type_definition && inline_box_type_definition::has_private_materialized()
					&& $this->inline_box_write_place($statement->receiver, $prepared_root);
				if ($type instanceof inline_box_type_definition && inline_box_type_definition::has_private_tables() && !$inline_box_append) {
					throw new diagnostic($source, $statement->byte_start(), 'Private boxed table append requires a qualified local or instance-field path');
				}
				if ($prepared_root && (Collection_Roles::mask($type) & Generic_Capabilities::ELEMENT_ACCESS)) $this->prepare_projection($statement->receiver);
				if (Collection_Roles::mask($type) & Generic_Capabilities::APPEND) {
					$this->collection_call($statement, $statement->receiver, 'append', [$statement->value]);
					self::prepare_fresh_append($statement, $type);
				} elseif (Collection_Roles::standard($type, Generic_Capabilities::MAP | Generic_Capabilities::INSERT)
					&& $type->application->arguments[1] === type_registry::integer()) {
					$projection = $type->collection_projection($statement->root()->type_availability);
					$ordinal = isset($projection['ordinal']) ? $this->append_ordinal($statement, $type, $projection) : null;
					$key = new ast_collection_position($statement->start, $statement->end, $projection, ordinal: $ordinal);
					$key->attach($statement);
					$this->collection_call($statement, $statement->receiver, 'put', [$key, $statement->value]);
				} else {
					if (!($type instanceof appendable_collection_type) && !$inline_box_append) {
						throw new diagnostic($statement->source(), $statement->byte_start(), 'Append requires an appendable collection');
					}
					$this->collection_element($statement->value, $type->write_type(), null);
					$this->retain_member_place($statement->receiver);
					$statement->settle_append($type->write_type()->prepare_conversion($statement->value, conversion_context::typed_destination), $prepared_root);
				}
				if ($this->requirements)
					$this->require_operation($statement, 'append storage', fn() => $this->requirements->index_write($statement));
			}
			elseif ($statement instanceof ast_storage_write) {
				$this->write($statement);
				if ($statement::class === ast_assignment_statement::class && $statement->operator === null
					&& $statement->value->completion() === return_behavior::no_continuation) $next = statement_completion::throws;
				if ($this->requirements)
					$this->require_operation($statement, 'writable destination', fn() => $this->requirements->write_operation($statement));
			}
			elseif ($statement instanceof ast_echo_statement)
			{
				foreach ($statement->values as $value) {
					$this->guard_reads = [];
					$this->value($value);
					if ($value->completion() === return_behavior::no_continuation) {
						$statement->add_text_format(new prepared_text_format(output: text_output_transport::discard));
						$next = statement_completion::throws;
					} else $statement->add_text_format($this->prepare_text_format($value, text_use::echo_statement));
					$this->publish_input($value, output: true);
				}
			}
			elseif ($statement instanceof ast_discard_statement) {
				$this->value($statement->value, use: expression_use::discard);
				$this->publish_input($statement->value);
				if ($statement->value->completion() === return_behavior::no_continuation) $next = statement_completion::throws;
			}
			elseif ($statement instanceof ast_delay_statement) {
				if (!$function->is_async) throw new diagnostic($source, $statement->byte_start(), 'Async timer requires an async function');
				++$this->suspension_count;
				$this->value($statement->value);
				if ($statement->value->type_def() !== type_registry::integer()) throw new diagnostic($source, $statement->byte_start(), 'Async timer requires int64 milliseconds');
				if ($this->requirements) $this->require_operation($statement, 'suspension frame', null);
			}
			elseif ($statement instanceof ast_take_statement) {
				$this->value($statement->value);
				$this->publish_input($statement->value);
			}
			elseif ($statement instanceof ast_call_statement) {
				$statement->prepare_delivery(null);
				$this->value($statement->value, use: expression_use::discard);
				if ($statement->value->completion() === return_behavior::no_continuation) $next = statement_completion::throws;
				if ($view !== null && !$this->view_call($statement->value, $view, $function->parameters[0])) {
					throw new diagnostic($source, $statement->byte_start(), 'A callback view consumer permits only direct invocation or forwarding of its parameters');
				}
				if ($this->requirements)
					$this->require_operation($statement, 'discarded call result', fn() => $this->requirements->call_operation($statement));
			}
			elseif ($statement instanceof ast_return_statement)
			{
				if ($function->return_type_def()->return_behavior() === return_behavior::no_continuation) throw new diagnostic($source, $statement->byte_start(), 'A never function cannot return');
				if ($this->in_finalizer) {
					throw new diagnostic($source, $statement->byte_start(), 'Return cannot leave a finally block');
				}
				$this->constructor_initialization?->complete($statement);
				if ($function->reference_return_origin !== null) {
					$origin = $function->parameters[$function->reference_return_origin];
					$this->reference_return($statement->value, $origin, $statement);
					$statement->settle_conversion(value_conversion::identity, returns_slot: true);
				}
				elseif ($target === null) {
					$return_type = $function->return_type_def();
					if ($statement->value === null) {
						if ($return_type->return_behavior() !== return_behavior::no_value && $generator === null) {
							throw new diagnostic($source, $statement->byte_start(), 'Non-void function requires a value return');
						}
					} elseif ($generator !== null) {
						throw new diagnostic($source, $statement->byte_start(), 'Void function cannot return a value');
					} else {
						$statement->settle_conversion($this->return_conversion($statement->value, $return_type));
						$this->requirements?->conversion($statement->value, $statement->conversion(), null);
					}
				}
				else
				{
					if ($statement->value === null) {
						throw new diagnostic($source, $statement->byte_start(),
							'Entry requires a value return');
					}
					$this->value($statement->value);
					if ($statement->value->completion() === return_behavior::no_continuation) {
						$statement->settle_conversion(value_conversion::identity);
					} else {
						$this->require_integer($statement->value, 'Entry return requires int64');
						$statement->settle_conversion(Exit_Preparation::decide($statement->value->constant(),
							$target, $statement->value)->value);
					}
				}
				$next = $statement->value?->completion() === return_behavior::no_continuation
					? statement_completion::throws : statement_completion::returns;
				if ($this->requirements && !$this->enclosing_lambda)
					$this->require_operation($statement, 'return delivery', fn() => $this->requirements->return_operation($statement, $function->return_type_def()));
				elseif ($statement->value) $this->publish_input($statement->value);
			}
			else {
				throw new \LogicException('Unhandled statement preparation');
			}
			if ($barrier) {
				$this->take_ready = $outer_ready;
				$this->take_status = [];
			}
			if ($statement::class === ast_local_declaration::class && $statement->initializer instanceof ast_probe_word
				&& $statement->initializer->op === '__runtime_sparse_read') $has_projection = true;
			$completion = ($completion & ~statement_completion::fallthrough) | $next;
			if ($this->requirements && $statement->parent === $this->owner) $this->requirements->scratch_statement($statement);
			$scratch?->end_temporaries($interval);
			$previous = $statement;
		}
		$scratch?->end_block($block);
		if ($has_projection) Iteration_Observation::projections($syntax);
		return $completion;
	}

	/** Compose protected exits with the independent finalizer, whose abrupt exits replace pending exits. */
	private function try_statement(ast_try_statement $syntax, source_file $source, ?entry_target $target,
		statement_return_target $function): int /** uint8 */
	{
		if (array_filter($this->constructor_initialization?->states ?? [], static fn(int $state): bool => $state !== 1) !== []) {
			throw new diagnostic($source, $syntax->byte_start(), 'Try during field initialization is deferred');
		}
		$this->guards = array_filter($this->guards, static fn($guard): bool => $guard instanceof narrowed_record_view);
		$outer_finalizer = $this->finalizer_block;
		$in_finalizer = $this->in_finalizer;
		$outer_catch = $this->in_catch;
		$prior = $this->outward;
		$storage_entry = $this->unavailable;
		$outer_storage_transfers = $this->storage_transfers;
		$outer_results = $this->consumed_on_exit;
		$this->consumed_on_exit = [];
		if ($syntax->finalizer !== null) {
			$this->outward = [];
			$this->storage_transfers = [];
		}
		try {
			$completion = $this->lexical_block($syntax->body, $target, $function);
			$storage_join = $completion & statement_completion::fallthrough ? $this->unavailable : [];
			$seen = [];
			$before_handlers = $this->suspension_count;
			$handler_entry = $this->consumed_on_exit + $storage_entry;
			foreach ($syntax->handlers as $handler) {
				$caught = Type_Resolution::local($handler->type, $this->symbols, $this->owner, $this->dependencies);
				$this->require_exception($caught, $handler->type, true);
				if (count($syntax->handlers) > 1) {
					$this->check_catch_order($handler, $caught, $seen);
					$seen[spl_object_id($caught)] = true;
				}
				$handler->binding->settle_type($caught);
				$this->in_catch = true;
				$this->unavailable = $handler_entry;
				$caught_completion = $this->lexical_block($handler->body, $target, $function, $handler->binding);
				if ($caught_completion & statement_completion::fallthrough) $storage_join += $this->unavailable;
				$completion |= $caught_completion;
			}
			$this->in_catch = $outer_catch;
			$syntax->suspending_handlers = $before_handlers !== $this->suspension_count;
			$syntax->protected_completion = $completion;
			if ($syntax->finalizer !== null) {
				if (($completion & statement_completion::returns) && $function->return_type_def() instanceof generator_type_definition
					&& !ast_function_declaration::produces_iterator($function)) {
					throw new diagnostic($source, $syntax->byte_start(), 'Cursor returns across finally are deferred');
				}
				if ($function->returns_reference && ($completion & statement_completion::returns)) {
					throw new diagnostic($source, $syntax->byte_start(), 'Reference returns across finally are deferred');
				}
				if ($this->outward !== []) $syntax->protected_completion |= statement_completion::numbered;
				if ($completion & statement_completion::breaks) $syntax->break_target = $this->break_target();
				if ($completion & statement_completion::continues) $syntax->continue_target = $this->loop;
				$this->finalizer_block = $syntax->finalizer;
				$this->in_finalizer = true;
				$protected_storage_transfers = $this->storage_transfers;
				$this->storage_transfers = $outer_storage_transfers;
				// The finalizer also runs for terminal paths. Only its own changes reach normal successors.
				$this->unavailable = $final_entry = $this->consumed_on_exit + $storage_entry;
				$final = $this->lexical_block($syntax->finalizer, $target, $function);
				$added = array_diff_key($this->unavailable, $final_entry);
				$cleared = array_diff_key($final_entry, $this->unavailable);
				$storage_join = $added + array_diff_key($storage_join, $cleared);
				if ($final & statement_completion::fallthrough) {
					foreach ($protected_storage_transfers as $edge => $pending) {
						$this->storage_transfers[$edge] = ($this->storage_transfers[$edge] ?? [])
							+ $added + array_diff_key($pending, $cleared);
					}
					if ($this->outward !== []) $completion |= statement_completion::numbered;
					$this->outward += $prior;
				} else $this->outward = $prior;
				$completion = ($final & ~statement_completion::fallthrough)
					| (($final & statement_completion::fallthrough) !== 0 ? $completion : 0);
			}
			$this->unavailable = $storage_join;
			$syntax->completion = $completion;
			return $completion & ~statement_completion::numbered;
		} finally {
			$this->consumed_on_exit += $outer_results;
			$this->finalizer_block = $outer_finalizer;
			$this->in_finalizer = $in_finalizer;
			$this->in_catch = $outer_catch;
		}
	}

	/** A previous catch of this type, an ancestor or the runtime root covers the entire arm. @param bool[] $seen */
	private function check_catch_order(ast_catch_clause $handler, type_definition $caught, array $seen /** array<int,bool> */): void
	{
		if ($seen === []) return;
		$shadowed = isset($seen[spl_object_id(type_registry::exception())]);
		for ($record = Resolved_Value::shared_payload($caught);
			!$shadowed && $record !== null; $record = $record->base()) {
			$shadowed = isset($seen[spl_object_id($record->required)]);
		}
		if ($shadowed) throw new diagnostic($handler->source(), $handler->byte_start(), 'Catch is shadowed by an earlier handler: ' . $caught->name);
	}

	/** Resolve one destination. Nonlocal completion becomes visible when its target is reached. */
	private function transfer(ast_loop_transfer $statement, source_file $source, bool $generator): int
	{
		$destination = $statement instanceof ast_break_statement ? $this->break_target() : $this->loop;
		$nonlocal = false;
		if ($statement->numbered()) {
			if ($generator) throw new diagnostic($source, $statement->byte_start(), 'Numbered exits in yield producers are deferred');
			$depth = $statement->depth();
			$nonlocal = $depth > 1;
			for ($node = $statement->parent; !($node instanceof ast_function_body); $node = $node->parent) {
				if ($node instanceof ast_repeating_statement || ($statement instanceof ast_break_statement && $node instanceof ast_switch_statement)) {
					if (--$depth === 0) {
						$destination = $node;
						break;
					}
				}
			}
			if ($depth !== 0) throw new diagnostic($source, $statement->byte_start(), 'Exit depth exceeds enclosing eligible targets');
		}
		if ($destination === null) {
			throw new diagnostic($statement->source(), $statement->byte_start(), 'Break/continue requires an enclosing loop or, for break, a switch');
		}
		if ($this->finalizer_block !== null && $destination->start < $this->finalizer_block->start) {
			throw new diagnostic($source, $statement->byte_start(), 'Break/continue cannot leave a finally block');
		}
		if ($destination instanceof ast_switch_statement && $this->constructor_initialization !== null) {
			$key = $destination->start;
			$this->switch_break_states[$key] = self::join_initialization($this->switch_break_states[$key] ?? null, $this->constructor_initialization->states);
		}
		$statement->target = $destination;
		$edge = 2 * $destination->start + (int)($statement instanceof ast_continue_statement);
		$this->storage_transfers[$edge] = self::join_storage($this->storage_transfers[$edge] ?? [], $this->unavailable);
		$next = $statement instanceof ast_break_statement ? statement_completion::breaks : statement_completion::continues;
		if ($nonlocal || ($statement instanceof ast_break_statement && $destination instanceof ast_while_else_statement)) {
			$this->outward[$edge] = true;
			return 0;
		}
		return $next;
	}

	/** Consume only the nonlocal transfers arriving at this lexical destination. */
	private function arriving(ast_statement $target): int
	{
		$key = 2 * $target->start;
		$flags = (isset($this->outward[$key]) ? statement_completion::breaks : 0)
			| (isset($this->outward[$key + 1]) ? statement_completion::continues : 0);
		unset($this->outward[$key], $this->outward[$key + 1]);
		return $flags;
	}

	/** @return ?array<int,unavailable_storage|ast_take_expression> Pending storage state at a reachable transfer, including an empty state. */
	private function storage_transfer_state(ast_statement $target, bool $continuing = false): ?array
	{
		$key = 2 * $target->start + (int)$continuing;
		$state = $this->storage_transfers[$key] ?? null;
		unset($this->storage_transfers[$key]);
		return $state;
	}

	private function break_target(): ?ast_transfer_destination
	{
		if ($this->switch !== null && ($this->loop === null || $this->switch->start > $this->loop->start)) return $this->switch;
		return $this->loop;
	}

	/** Prepare the switch labels and join initialization facts from reachable exits. */
	private function switch_statement(ast_switch_statement $syntax, source_file $source, ?entry_target $target,
		statement_return_target $function): int
	{
		$this->value($syntax->subject);
		$this->publish_input($syntax->subject);
		$type = $syntax->subject->type_def()->dispatch_label_type();
		$dispatch = $type->constant_dispatch();
		if ($dispatch === null) throw new diagnostic($source, $syntax->byte_start(), 'Switch subject requires constant-label dispatch');
		$outer = $this->switch;
		$this->switch = $syntax;
		$entry = $this->constructor_initialization?->states;
		$storage_entry = $this->unavailable;
		$seen = new seen_case_labels();
		$default = false;
		$exits = 0;
		$last = statement_completion::fallthrough;
		try {
			foreach ($syntax->arms as $arm) {
				$this->forget_values();
				if ($arm->condition !== null) {
					$this->value($arm->condition);
					$this->case_label($arm->condition, $type, $dispatch, $seen, 'Switch');
				} else {
					if ($default) throw new diagnostic($source, $arm->byte_start(), 'Duplicate switch default');
					$default = true;
				}
				if ($entry !== null) {
					$this->constructor_initialization->states = $last & statement_completion::fallthrough
						? self::join_initialization($entry, $this->constructor_initialization->states) : $entry;
				}
				$this->unavailable = $storage_entry
					+ ($last & statement_completion::fallthrough ? $this->unavailable : []);
				$last = $this->lexical_block($arm->body, $target, $function);
				$arm->falls_through = (bool)($last & statement_completion::fallthrough);
				$exits |= $last & ~statement_completion::fallthrough;
			}
			if ($entry !== null) {
				$after = $this->switch_break_states[$syntax->start] ?? null;
				if (!$default) $after = self::join_initialization($after, $entry);
				if ($last & statement_completion::fallthrough) $after = self::join_initialization($after, $this->constructor_initialization->states);
				$this->constructor_initialization->states = $after ?? $entry;
			}
		} finally {
			if ($entry !== null) unset($this->switch_break_states[$syntax->start]);
			$this->switch = $outer;
		}
		$this->forget_values();
		$this->unavailable = ($this->storage_transfer_state($syntax) ?? [])
			+ ($default ? [] : $storage_entry)
			+ ($last & statement_completion::fallthrough ? $this->unavailable : []);
		if ($this->outward !== []) $exits |= $this->arriving($syntax);
		$after = !$default || ($last & statement_completion::fallthrough) || ($exits & statement_completion::breaks);
		return ($exits & ~statement_completion::breaks) | ($after ? statement_completion::fallthrough : 0);
	}

	/** Check label type and uniqueness against the prepared selection subject. */
	private function case_label(ast_expression $label, type_definition $type, constant_dispatch $dispatch, seen_case_labels $seen, string $construct): void
	{
		if ($label->type_def() !== $type) throw new diagnostic($label->source(), $label->byte_start(), $construct . ' label type must equal subject type');
		if ($dispatch === constant_dispatch::integer_switch) {
			$integer = constant_dispatch::integer_label($label) ?? throw $this->invalid_case_label($label, $construct);
			$added = $seen->add_integer($integer);
		} else {
			$key = match ($dispatch) {
				constant_dispatch::enum_switch => constant_dispatch::enum_case_name($label),
				constant_dispatch::byte_equality => constant_dispatch::string_label_bytes($label),
			} ?? throw $this->invalid_case_label($label, $construct);
			$added = $seen->add_string($key);
		}
		if (!$added) throw new diagnostic($label->source(), $label->byte_start(), 'Duplicate ' . strtolower($construct) . ' label');
	}

	/** Validate closed cases and introduce each payload binding only while preparing its result. */
	private function prepare_payload_match(ast_match_expression $match, ast_payload_enum_declaration $enum, ?string $initializing, ?type_definition $destination, expression_use $use): void
	{
		$this->dependencies?->watch($this->symbols->entry($enum->symbol_key()), $this->owner);
		$remaining = $enum->variants;
		$default = null;
		$result = null;
		foreach ($match->arms as $arm) {
			if (!$arm->labels) {
				if ($default !== null) throw new diagnostic($arm->source(), $arm->byte_start(), 'Duplicate match default');
				$default = $arm;
				continue;
			}
			$bindings = [];
			foreach ($arm->labels as $label) {
				$pattern = $label instanceof ast_payload_pattern;
				if (!$pattern && !$label instanceof ast_name_expression) {
					throw new diagnostic($label->source(), $label->byte_start(), 'Expected an enum case pattern');
				}
				$case = Enum_Preparation::payload_case($label, $label->name, $this->symbols, $this->owner, $this->dependencies);
				if ($case === null || $case->parent !== $enum) {
					throw new diagnostic($label->source(), $label->byte_start(), 'Match case must belong to ' . $enum->name());
				}
				if (!isset($remaining[$case->name])) throw new diagnostic($label->source(), $label->byte_start(), 'Duplicate match label');
				unset($remaining[$case->name]);
				if ($pattern) {
					if (!$case->payloads || count($arm->labels) !== 1) {
						throw new diagnostic($label->source(), $label->byte_start(), 'A payload binding requires one payload case in its arm');
					}
					if (count($label->bindings) !== count($case->payloads)) {
						throw new diagnostic($label->source(), $label->byte_start(), 'Incorrect number of payload bindings for ' . $label->name);
					}
					$label->settle_variant($case, $enum->definition);
					foreach ($label->bindings as $position => $binding) {
						$key = $binding->declaration_key();
						if (isset($bindings[$key])) {
							throw new diagnostic($binding->source(), $binding->byte_start(), 'Duplicate payload binding: $' . $key);
						}
						$binding->settle_type($case->payloads[$position]->type);
						$bindings[$key] = $binding;
					}
				} else $label->settle_payload_case($case, $enum->definition);
			}
			$this->local_frames[] = $bindings;
			try {
				$this->payload_match_result($arm->result, $result, $initializing, $destination, $use);
				$this->publish_input($arm->result, delivery: true);
			} finally {
				array_pop($this->local_frames);
			}
		}
		if ($default !== null) {
			$this->payload_match_result($default->result, $result, $initializing, $destination, $use);
			$this->publish_input($default->result, delivery: true);
		} elseif ($remaining) {
			$missing = array_map(fn(ast_payload_enum_case $case): string => $enum->name() . '::' . $case->name, $remaining);
			throw new diagnostic($match->source(), $match->byte_start(), 'Non-exhaustive match, missing enum cases: ' . implode(', ', $missing));
		}
		$match->settle_result($result ?? return_behavior::discarded(false), $use === expression_use::condition && $result !== null);
	}

	/** Join a present object with an optional view or null in a payload match. */
	private function payload_match_result(ast_expression $branch, ?type_definition &$result, ?string $initializing, ?type_definition $destination, expression_use $use): void
	{
		if ($use->allows_void() || $use === expression_use::condition || $use->selects_slot()) {
			$this->selection_result($branch, $result, $initializing, $use, $destination);
			return;
		}
		$this->value($branch, $initializing, destination: self::arm_context($branch, $destination), use: $use);
		if ($branch->completion() === return_behavior::no_continuation) return;
		$type = $branch->type_def();
		$selected = Resolved_Value::shared_payload($result);
		$incoming = Resolved_Value::shared_payload($type);
		if ($result === null && $type->scalar_kind() === value_kind::null && Resolved_Value::shared_payload($destination) !== null
			&& Resolved_Value::allows_absence($destination)) {
			$result = $destination;
		} elseif ($selected !== null && $type->scalar_kind() === value_kind::null) {
			$result = $selected->shared;
		} elseif ($result?->scalar_kind() === value_kind::null && $incoming !== null) {
			$result = $incoming->shared;
		} elseif ($selected !== null && $selected === $incoming
			&& (Resolved_Value::allows_absence($result) || Resolved_Value::allows_absence($type))) {
			$result = $selected->shared;
		} else $this->prepared_selection_result($branch, $result, 'Match');
	}

	/** Watch the complete enum declaration, since a new case has no label dependency yet. */
	private function require_exhaustive_enum_match(ast_match_expression $match, ?seen_case_labels $seen): void
	{
		$type = $match->subject->type_def();
		if (!$type instanceof enum_type_definition || $seen === null) {
			throw new diagnostic($match->source(), $match->byte_start(), 'Match requires a default arm');
		}
		$enum = $type->declaration;
		$this->dependencies?->watch($this->symbols->entry($enum->symbol_key()), $this->owner);
		$missing = [];
		foreach ($enum->cases as $case) {
			if (!$seen->has_string($case->short_name)) $missing[] = $type->name . '::' . $case->short_name;
		}
		if ($missing) {
			throw new diagnostic($match->source(), $match->byte_start(), 'Non-exhaustive match, missing enum cases: ' . implode(', ', $missing));
		}
	}

	private function invalid_case_label(ast_expression $label, string $construct): diagnostic
	{
		return new diagnostic($label->source(), $label->byte_start(), $construct . ' label requires a literal, named constant or enum case');
	}

	/** Prepare a separate lexical frame; facts from its writes are forgotten on exit. */
	private function lexical_block(ast_block $body, ?entry_target $target, statement_return_target $function,
		?ast_produced_binding $binding = null): int /** uint8 */
	{
		$ready = $this->take_ready;
		$this->local_frames[] = $binding === null ? [] : [$binding->declaration_key() => $binding];
		try {
			return $this->sequence($body->statements, $body->source(), $target, $function);
		} finally {
			array_pop($this->local_frames);
			$this->take_ready = $ready;
			$this->take_status = [];
			$this->forget_values();
		}
	}

	/** Observe ancestry through the selected payload's stable symbol and layout invalidation. */
	private function require_exception(?type_definition $type, ast_node $site, bool $catch = false): void
	{
		if ($type instanceof type_exception) {
			if ($catch && $type->nullable) {
				throw new diagnostic($site->source(), $site->byte_start(), 'Catch requires a non-nullable exception type');
			}
			return;
		}
		if (($record = Resolved_Value::shared_payload($type)) !== null) {
			$this->dependencies?->watch($this->symbols->entry($record->declaration->symbol_key()), $this->owner);
			if ((!$catch || !Resolved_Value::allows_absence($type)) && $record->exception_descendant()) return;
		}
		throw new diagnostic($site->source(), $site->byte_start(), 'Throw and catch require core Exception or a shared descendant');
	}

	/** Resolve visible locals without copying outer indexes into child blocks. */
	private function find_local(string $name): ?ast_local_binding
	{
		for ($index = count($this->local_frames) - 1; $index >= 0; --$index) {
			if (isset($this->local_frames[$index][$name])) {
				return $this->local_frames[$index][$name];
			}
		}
		return null;
	}

	/** Discard only value knowledge; types, bindings and previous occurrence snapshots remain intact. */
	private function forget_values(): void
	{
		$this->latest_writes = [];
		$this->unknown_initializers = true;
		$this->guards = [];
	}

	/** A forwarding consumer passes only its own prepared bindings, in the callee's parameter slots. */
	private function view_call(ast_call_expression $call, ast_parameter_declaration $view, ast_parameter_declaration $first): bool
	{
		if ($call->callable_binding() === $view && $call->arguments === []) return true;
		if ($call->qualifier !== call_qualifier::ordinary || $call->receiver !== null || $call->member_separator !== null
			|| !$call->has_direct_signature() || !(($callee = $call->function_def()) instanceof ast_function_declaration)) return false;
		$view_slot = count($callee->parameters) - 1;
		if (!(($callee->parameters[$view_slot] ?? null)?->type_def() instanceof callback_view_type)) return false;
		foreach ($call->arguments as $index => $argument) {
			$slot = $call->named->slots[$index] ?? $index;
			if ($argument::class !== ast_name_expression::class || !$argument->refers_to($slot === $view_slot ? $view : $first)) return false;
		}
		return true;
	}

	/** Prepare all alternatives once, with lexical frames and conservative value barriers at alternatives and join. */
	private function conditional(ast_if_statement $statement, source_file $source, ?entry_target $target,
		statement_return_target $function, ?ast_parameter_declaration $view): int /** uint8 */
	{
		$completion = 0;
		$has_else = false;
		$before = $this->constructor_initialization?->states;
		$joined = null;
		$remaining = $this->guards;
		$surviving = $remaining;
		$remaining_ready = $this->take_ready;
		$remaining_status = $this->take_status;
		$ready_join = $status_join = null;
		$remaining_storage = $this->unavailable;
		$storage_join = [];
		$tests_continue = true;
		$paired = count($statement->arms) === 2 && $statement->arms[1]->condition === null;
		foreach ($statement->arms as $arm) {
			if ($before !== null) $this->constructor_initialization->states = $before;
			$this->forget_values();
			$this->guards = $remaining;
			$this->take_ready = $remaining_ready;
			$this->take_status = $remaining_status;
			$this->unavailable = $remaining_storage;
			$guard = $presence = null;
			if ($arm->condition !== null) {
				$this->guard_reads = [];
				$this->condition($arm->condition);
				$this->publish_input($arm->condition);
				if ($this->requirements && $statement->parent === $this->owner) $this->requirements->scratch->receiver_test($arm->condition);
				if ($arm->condition->completion() === return_behavior::no_continuation) {
					$tests_continue = false;
					$has_else = true;
					$completion |= statement_completion::throws;
				}
				$remaining_storage = $this->unavailable;
				if ($view !== null && ($arm->condition::class !== ast_name_expression::class
					|| $view === $function->parameters[0] || !$arm->condition->refers_to($function->parameters[0]))) {
					throw new diagnostic($source, $arm->condition->byte_start(), 'A callback view condition requires its by-value bool parameter');
				}
				$remaining = $this->guards;
				$remaining_status = $this->take_status;
				$remaining_ready = $this->take_ready;
				$this->condition_paths($arm->condition, $remaining_ready, $remaining_storage);
				if ($surviving !== []) $surviving = array_intersect_key($surviving, $remaining);
				$guard = $this->branch_guard($arm->condition, $function, $paired);
				if ($guard !== null && $paired && ($union = $guard->operand->type_def()) instanceof class_union_type_definition) {
					$id = $guard->operand->local_def()->storage_id();
					$other = $union->remaining_arm($guard->target_type()->payload);
					$this->guards[$id] = $guard === $arm->condition ? $guard : $other;
					$remaining[$id] = $guard === $arm->condition ? $other : $guard;
				} elseif ($guard !== null && $guard === $arm->condition) {
					$this->guards[$guard->operand->local_def()->storage_id()] = $guard;
				}
				$positive_presence = true;
				$presence = $this->nullable_presence_guard($arm->condition, $positive_presence);
				if ($presence !== null) {
					$id = $presence->storage_id();
					if ($positive_presence) $this->guards[$id] = $arm->condition;
					else $remaining[$id] = $arm->condition;
				}
			}
			else {
				$has_else = true;
			}
			$this->local_frames[] = [];
			$arm_completion = $this->sequence($arm->body->statements, $source, $target, $function, $view);
			array_pop($this->local_frames);
			if (!$tests_continue) continue;
			$completion |= $arm_completion;
			if (($arm_completion & statement_completion::fallthrough) !== 0) {
				$storage_join = self::join_storage($storage_join, $this->unavailable);
				$ready_join = $ready_join === null ? $this->take_ready : array_intersect_key($ready_join, $this->take_ready);
				$status_join = $status_join === null ? $this->take_status : self::common_status($status_join, $this->take_status);
				foreach ($surviving as $id => $previous) {
					if (($this->guards[$id] ?? null) !== $previous) unset($surviving[$id]);
				}
			} elseif ($guard !== null && count($statement->arms) === 1
				&& ($arm_completion & ~(statement_completion::returns | statement_completion::throws)) === 0) {
				$id = $guard->operand->local_def()->storage_id();
				if ($arm->condition instanceof ast_not_expression) $surviving[$id] = $guard;
				elseif (($union = $guard->operand->type_def()) instanceof class_union_type_definition) {
					$surviving[$id] = $union->remaining_arm($guard->target_type()->payload);
				}
			}
			if ($presence !== null && !$positive_presence && count($statement->arms) === 1
				&& ($arm_completion & ~(statement_completion::returns | statement_completion::throws)) === 0) {
				$surviving[$presence->storage_id()] = $arm->condition;
			}
			if ($before !== null && ($arm_completion & statement_completion::fallthrough) !== 0) {
				$states = $this->constructor_initialization->states;
				$joined = self::join_initialization($joined, $states);
			}
		}
		if ($before !== null) {
			if (!$has_else) {
				$joined = self::join_initialization($joined, $before);
			}
			$this->constructor_initialization->states = $joined ?? $before;
		}
		$this->forget_values();
		$this->guards = $surviving;
		$this->unavailable = $has_else ? $storage_join : self::join_storage($storage_join, $remaining_storage);
		$this->take_ready = $has_else ? ($ready_join ?? []) : ($ready_join === null ? $remaining_ready : array_intersect_key($ready_join, $remaining_ready));
		$this->take_status = $has_else ? ($status_join ?? []) : ($status_join === null ? $remaining_status : self::common_status($status_join, $remaining_status));
		return $completion | ($has_else ? 0 : statement_completion::fallthrough);
	}

	/** Apply guaranteed writes and one take witness to both successors, entering the requested edge.
	 * @param bool[] $otherwise @param array<int,unavailable_storage|ast_take_expression> $other_storage */
	private function condition_paths(ast_expression $condition, array &$otherwise, array &$other_storage, bool $truth = true): void
	{
		if ($other_storage) {
			$writes = self::condition_owner_writes($condition);
			$this->unavailable = array_diff_key($other_storage, $writes[(int)$truth]);
			$other_storage = array_diff_key($other_storage, $writes[(int)!$truth]);
		}
		$positive = $truth;
		$take = $this->take_guard($condition, $positive);
		if ($take === null) return;
		$output = spl_object_id($take->slots[0]);
		if ($positive) $this->take_ready[$output] = true;
		else $otherwise[$output] = true;
		if ($take->input instanceof ast_name_expression && ($binding = $take->input->local_binding()) !== null) {
			$id = $binding->storage_id();
			if ($positive && ($other_storage[$id] ?? null) === $take) unset($other_storage[$id]);
			if (!$positive && ($this->unavailable[$id] ?? null) === $take) unset($this->unavailable[$id]);
		}
	}

	/** The RHS can borrow an initialized take output on its reachable edge only. */
	private function prepare_lazy_operand(ast_binary_expression $condition, ?string $initializing, expression_use $use = expression_use::condition): void
	{
		$skipped_ready = $this->take_ready;
		$skipped_status = $this->take_status;
		$skipped_storage = $this->unavailable;
		$this->condition_paths($condition->left, $skipped_ready, $skipped_storage, $condition->operator === binary_operator::logical_and);
		$this->value($condition->right, $initializing, use: $use);
		$this->unavailable = self::join_storage($this->unavailable, $skipped_storage);
		$this->take_ready = array_intersect_key($skipped_ready, $this->take_ready);
		$this->take_status = self::common_status($skipped_status, $this->take_status);
	}

	/** Follow a status test to the payload initialized on its success edge. */
	private function take_guard(ast_expression $condition, bool &$positive): ?ast_take_expression
	{
		if ($condition instanceof ast_not_expression) {
			$positive = !$positive;
			return $this->take_guard($condition->operand, $positive);
		}
		if ($condition instanceof ast_binary_expression && in_array($condition->operator, [binary_operator::identical, binary_operator::not_identical], true)) {
			$literal = $condition->right instanceof ast_keyword_expression ? $condition->right : $condition->left;
			if (!$literal instanceof ast_keyword_expression || !in_array($literal->word, ['false', 'true'], true)) return null;
			if (($literal->word === 'false') !== ($condition->operator === binary_operator::not_identical)) $positive = !$positive;
			$operand = $condition->left === $literal ? $condition->right : $condition->left;
			return $operand->type_def()->scalar_kind() === value_kind::boolean ? $this->take_guard($operand, $positive) : null;
		}
		if ($condition instanceof ast_take_expression) return $condition;
		if (!$condition instanceof ast_name_expression || ($local = $condition->local_binding()) === null) return null;
		$id = $local->storage_id();
		if (!isset($this->take_status[$id]) || isset($this->take_borrowed[$id])) return null;
		if ($local->type_def() instanceof type_exception) $positive = !$positive;
		return $this->take_status[$id];
	}

	/** Recognize an interface or union-arm test on stable storage. */
	private function branch_guard(ast_expression $condition, statement_return_target $function, bool $paired): ?ast_object_access_expression
	{
		$test = $condition instanceof ast_not_expression ? $condition->operand : $condition;
		if (!($test instanceof ast_object_access_expression) || !$test->test || !($test->operand instanceof ast_name_expression)
			|| ast_function_declaration::produces_iterator($function)) return null;
		$local = $test->operand->local_binding();
		if ($local instanceof ast_parameter_declaration && $local->type_def() instanceof class_union_type_definition) {
			return ($paired || $condition === $test) && $test->operand->type_def() === $local->type_def() ? $test : null;
		}
		return $this->stable_guard_slot($local) ? $test : null;
	}

	/** Recognize a presence test on a slot that cannot change through an alias. */
	private function nullable_presence_guard(ast_expression $condition, bool &$positive): ?ast_local_binding
	{
		$test = $condition instanceof ast_not_expression ? $condition->operand : $condition;
		$positive = $test === $condition;
		if ($test instanceof ast_isset_expression) $operand = $test->operand;
		elseif ($test instanceof ast_binary_expression && in_array($test->operator, [binary_operator::identical, binary_operator::not_identical], true)) {
			$left_null = $test->left instanceof ast_keyword_expression && $test->left->word === 'null';
			$right_null = $test->right instanceof ast_keyword_expression && $test->right->word === 'null';
			if (!$left_null && !$right_null) return null;
			$operand = $left_null ? $test->right : $test->left;
			$positive = $positive === ($test->operator === binary_operator::not_identical);
		} else return null;
		if (!$operand instanceof ast_name_expression) return null;
		$type = $operand->type_def();
		if (Resolved_Value::implicit_nullable_payload($type) === null) return null;
		$local = $operand->local_binding();
		return $this->stable_guard_slot($local) ? $local : null;
	}

	/** A second parameter can alias a borrowed input, even when its own slot ID differs. */
	private function stable_guard_slot(?ast_local_binding $local): bool
	{
		if ($local === null || isset($this->take_borrowed[$local->storage_id()])) return false;
		if ($local instanceof ast_parameter_declaration) return $local->mode === passing_mode::value;
		return $local instanceof ast_local_declaration || ($local instanceof ast_produced_binding
			&& !$local instanceof ast_writable_element && $local->parent instanceof ast_foreach_statement
			&& $local->parent->value === $local);
	}

	/** Shared generated condition admission; preparation evaluates no runtime condition. */
	private function condition(ast_expression $condition, ?string $initializing = null): void
	{
		$this->value($condition, $initializing, use: expression_use::condition);
		if ($condition->completion() !== return_behavior::no_continuation) $condition->project_result_payload()->prepare_condition($condition);
	}

	/** Check an already prepared logical operand against its source flavor's admission rule. */
	private function logical_operand(ast_expression $operand): void
	{
		if ($operand->completion() === return_behavior::no_continuation) return;
		$type = $operand->project_result_payload();
		if ($type->scalar_kind() !== value_kind::boolean && ($source = $operand->source())->flavor === flavor::python) {
			throw new diagnostic($source, $operand->byte_start(), 'Python logical operand requires bool');
		}
		$type->prepare_condition($operand);
	}

	/** A generator pin needs both a traversal role and the corresponding published field transport. */
	private function pinnable_collection(record_type_definition $type, int $roles /** uint32 */): bool
	{
		$shape = $type->standard_arguments();
		if (!$shape) return false;
		$key = $shape->collection_key();
		return $key === null
			? ($roles & Generic_Capabilities::POSITIONAL) && Collection_Transport::matches('generator', 'pinned_positions', $shape->collection_element())
			: ($roles & Generic_Capabilities::MAP) && Collection_Transport::matches('generator', 'pinned_entries', $shape->collection_element(), $key);
	}

	/** Resolve produced types and ordinary assignments once; no iteration-dependent analysis or snapshots. */
	private function foreach_loop(ast_foreach_statement $statement, source_file $source, ?entry_target $target,
		statement_return_target $function): int /** uint8 */
	{
		$this->value($statement->source_value);
		$this->retain_member_place($statement->source_value);
		$source_type = $statement->source_value->type_def();
		if ($source->flavor === flavor::php && !$statement->value instanceof ast_writable_element
			&& (($payload = Resolved_Value::implicit_nullable_payload($source_type)) instanceof native_sequence_type
				|| ($payload && (Collection_Roles::mask($payload) & Generic_Capabilities::COLLECTION))
				|| ($source_type instanceof nullable_owner_collection_type && $payload?->iteration() !== null)
				|| ($payload instanceof native_index_storage_type && $payload->collection_key() !== null && !$payload instanceof application_collection_type && $payload instanceof iterable_type))) {
			$statement->source_value->prepare_member_borrow();
			$source_type = $statement->source_value->member_type();
		}
		if ($source_type instanceof weak_identity_provider && $this->dependencies !== null) {
			$this->dependencies->use_weak_identity($this->owner);
		}
		$roles = Collection_Roles::mask($source_type);
		$projected = (bool) ($roles & Generic_Capabilities::ELEMENT_ACCESS);
		$suspended = $function->is_async || ast_function_declaration::produces_iterator($function);
		$collection = null;
		$field_loop = false;
		if ($statement->value instanceof ast_writable_element) {
			$input = $statement->source_value;
			$field_loop = ($input instanceof ast_field_expression) && ($input->field_access === record_access::checked_shared)
				&& ($input->receiver instanceof ast_name_expression) && ($input->collection_output === null)
				&& self::checked_collection($source_type, $projected);
			$root = $field_loop ? $input->receiver : $input;
			$collection = $root instanceof ast_name_expression ? $root->local_binding() : null;
			if (!($collection instanceof ast_local_declaration || $collection instanceof ast_parameter_declaration)
				|| ast_writable_element::origin($collection) !== null || (!($source_type instanceof writable_iteration_type)
					&& !($roles & Generic_Capabilities::WRITABLE_ITERATION)) || $suspended) {
				throw new diagnostic($source, $statement->byte_start(), 'Writable foreach requires a named local or parameter of vector or hash type in a synchronous body');
			}
			if ($field_loop) Readonly_Access::write($input);
			else Readonly_Access::require_writable($input, $collection);
			$this->require_collection_available($statement, $collection);
		}
		$segment = $source_type instanceof segment_type && $source_type->key !== null;
		$type = $source_type->iteration();
		if ($source_type instanceof inline_box_type_definition && inline_box_type_definition::has_private_tables()) {
			$capture = $suspended && $statement->source_value instanceof ast_name_expression
				? $statement->source_value->local_binding() : null;
			$producer = $capture instanceof ast_parameter_declaration && $function instanceof ast_function_declaration
				&& ast_function_declaration::produces_iterator($function) && ($iterator = $function->return_type_def()) instanceof generator_type_definition
				&& $iterator->admits_boxed_capture($function, $capture, $source_type)
				&& $statement->value::class === ast_produced_binding::class && !$statement->keys_only
				&& ($statement->key === null || $iterator->iteration_key_type()?->scalar_kind() === value_kind::string);
			if ($source->flavor !== flavor::php || ($suspended && !$producer) || !$statement->source_value instanceof ast_name_expression) {
				throw new diagnostic($source, $statement->byte_start(), 'Private boxed table traversal requires a named synchronous PHP-flavor collection');
			}
			if (inline_box_type_definition::has_private_string_keys() && !inline_box_type_definition::has_private_owned_text()
				&& $statement->key !== null) {
				throw new diagnostic($source, $statement->byte_start(), 'Boxed string-key profile currently supports value-only traversal');
			}
		}
		$statement->traversal(null, null, null);
		$weak_cache = $source_type instanceof record_type_definition && $source_type->application?->weak_cache;
		if ($weak_cache && ($suspended || $statement->value instanceof ast_writable_element)) {
			throw new diagnostic($source, $statement->byte_start(), 'Live weak-hash traversal requires synchronous by-value delivery');
		}
		if ($source_type instanceof record_type_definition && Collection_Roles::sparse_cursor($source_type)) {
			$input = $statement->source_value;
			if ($suspended) {
				$capture = $function->parameters[0] ?? null;
				$named = $input instanceof ast_name_expression && $input->local_binding() === $capture;
				$pinned = $input instanceof ast_field_expression && $input->receiver instanceof ast_name_expression
					&& $input->receiver->local_binding() === $capture && $capture?->type_def() instanceof shared_record_type_definition;
				if ($source->flavor !== flavor::php || !ast_function_declaration::produces_iterator($function) || $capture === null
					|| $capture->mode !== passing_mode::value || count($function->parameters) !== 1 || (!$named && !$pinned)) {
					throw new diagnostic($source, $input->byte_start(), 'Sparse cursor traversal requires a by-value input or its pinned shared field');
				}
			} elseif ($source->flavor !== flavor::php) {
				throw new diagnostic($source, $input->byte_start(), 'Sparse traversal requires the verified PHS provider');
			}

			$position = static function () use ($statement, $input): ast_collection_position {
				$position = new ast_collection_position($input->start, $input->end);
				$position->attach($statement);
				return $position;
			};
			$statement->traversal($this->collection_call($statement, $input, 'iteration_capacity', []),
				$this->collection_call($statement, $input, 'value_at', [$position()]),
				$statement->key === null ? null : $this->collection_call($statement, $input, 'key_at', [$position()]),
				$this->collection_call($statement, $input, 'next_live', [$position()]));
			$projected = true;
		} elseif ($roles & Generic_Capabilities::COLLECTION) {
			$input = $statement->source_value;
			$standard = $projected && $source_type instanceof record_type_definition && $source_type->application?->origin->standard_family !== null;
			$pinned = $standard && ast_function_declaration::produces_iterator($function)
				&& $this->pinnable_collection($source_type, $roles) && $input instanceof ast_field_expression
				&& $input->receiver instanceof ast_name_expression && $input->receiver->type_def() instanceof shared_record_type_definition
				&& isset($function->parameters[0]) && $input->receiver->local_binding() === $function->parameters[0];
			$named = $input instanceof ast_name_expression && $input->local_binding();
			if ((!$projected && (!$named || $source->flavor !== flavor::php))
				|| ($suspended && (!$standard || (!$pinned && !$named) || $input->type_def() !== $source_type))) {
				if ($function->is_async && $input instanceof ast_field_expression) {
					throw new diagnostic($source, $input->byte_start(),
						'This compiler version does not support foreach directly over collection field ' . $input->diagnostic_field() . ' in an async function');
				}
				throw new diagnostic($source, $input->byte_start(), 'Static traversal requires a synchronous named PHS collection');
			}
			$position = new ast_collection_position($input->start, $input->end);
			$position->attach($statement);
			$second = new ast_collection_position($input->start, $input->end);
			$second->attach($statement);
			$limit = $this->collection_call($statement, $input, $weak_cache ? 'cache_limit' : 'size', []);
			$item = $this->collection_call($statement, $input, ($roles & Generic_Capabilities::POSITIONAL) ? 'at' : 'value_at', [$position]);
			$key = ($statement->key || $statement->requires_key || $source->flavor === flavor::python) && ($roles & Generic_Capabilities::MAP) ? $this->collection_call($statement, $input, 'key_at', [$second]) : null;
			if (ast_function_declaration::produces_iterator($function)) {
				foreach ([$item, $key] as $read) {
					if ($read && !Collection_Transport::matches('generator', 'reads', $read->type_def())) {
						throw new diagnostic($source, $input->byte_start(), 'Suspended collection traversal requires supported frame values');
					}
				}
			}
			$cursor = null;
			if ($weak_cache) {
				$after = new ast_collection_position($input->start, $input->end);
				$after->attach($statement);
				$selected = new ast_collection_position($input->start, $input->end);
				$selected->attach($statement);
				$cursor = new weak_cache_cursor_plan(
					$this->collection_call($statement, $input, 'cache_next', [$after]),
					$this->collection_call($statement, $input, 'cache_ordinal', [$selected]));
			}
			$statement->traversal($limit, $item, $key, cache_cursor: $cursor);
		}
		$python = $source->flavor === flavor::python;
		$paired = $python && $statement->key !== null;
		$hash = ($python || $statement->requires_key) && ($type instanceof key_iterable_type || $segment || ($roles & Generic_Capabilities::MAP));
		$statement->keys_only = $hash && !$paired;
		if (!$hash && ($paired || $statement->requires_key)) {
			throw new diagnostic($source, $statement->source_value->byte_start(),
				$paired ? 'Python items traversal requires a typed hash' : 'JS for-in requires a typed hash');
		}
		if ($python && !$hash && !($roles & Generic_Capabilities::POSITIONAL) && !($source_type instanceof native_sequence_type || $source_type instanceof fixed_array_type || $source_type instanceof boxed_type_definition)) {
			throw new diagnostic($source, $statement->source_value->byte_start(), 'Python for requires a typed vector or hash, or a boxed collection');
		}
		if ($type === null && !$segment && !$statement->item_call) throw new diagnostic($source, $statement->source_value->byte_start(), 'Foreach requires an iterable collection');
		if ($suspended) {
			$receiver = $statement->source_value;
			if ($source_type instanceof generator_type_definition) {
				throw new diagnostic($source, $receiver->byte_start(), 'Nested cursor traversal is deferred');
			}
			while ($receiver instanceof ast_field_expression) $receiver = $receiver->receiver;
			if (!(($receiver instanceof ast_name_expression && $receiver->local_binding() !== null)
				|| $receiver instanceof ast_call_expression || $receiver instanceof ast_construction_expression
				|| ($function->is_async && $receiver instanceof ast_await_expression))) {
				throw new diagnostic($source, $receiver->byte_start(), 'Suspended foreach requires local storage, a temporary or a retained shared field');
			}
		}
		if (($method = $type?->iteration_method()) !== null) {
			Readonly_Access::write($statement->source_value, true);
			$this->dependencies?->watch($this->symbols->entry($method->symbol_key()), $this->owner);
		}
		$destination = $this->find_local($statement->value->short_name);
		if ($destination !== null) {
			$this->require_take_ready($statement, $destination);
			$this->require_collection_available($statement, $destination);
			if ($collection !== null || ast_writable_element::origin($destination) !== null) {
				throw new diagnostic($source, $statement->value->byte_start(), 'Writable foreach requires a fresh element binding');
			}
		}
		if ($segment && $destination !== null) throw new diagnostic($source, $statement->value->byte_start(), 'Hash segment traversal requires a fresh loop binding');
		Readonly_Access::require_writable($statement->value, $destination);
		if ($statement->item_call && !$projected && $destination) throw new diagnostic($source, $statement->value->byte_start(), 'Static traversal requires a fresh value binding');
		$output = ($statement->keys_only ? $statement->key_call : $statement->item_call)?->type_def() ?? ($segment ? ($statement->keys_only ? $source_type->key : $source_type->element)
			: ($statement->keys_only ? $type->iteration_key_type() : $type->iteration_value_type()));
		if ($weak_cache && !$statement->keys_only) $output = $output->payload->required;
		if ($output instanceof record_type_definition) {
			$this->dependencies?->watch($this->symbols->entry($output->declaration->symbol_key()), $this->owner);
			$this->reserve_array_bytes($output->array_bytes(), $statement->value);
		}
		if ($output instanceof fixed_array_type && $destination === null) $this->reserve_array_bytes($output->bytes, $statement->value);
		if ($collection === null && !$source_type instanceof generator_type_definition) $output->require_value_copy($statement->value);
		$statement->value->settle_type($output);
		$statement->destination = $destination ?? $statement->value;
		$statement->conversion = $statement->destination->type_def()->prepare_conversion($statement->value,
			$destination === null ? conversion_context::inference : conversion_context::assignment);
		if ($statement->item_call && $destination) $statement->prepare_delivery($destination);
		$storage_entry = $this->unavailable;
		if ($destination !== null) unset($this->unavailable[$destination->storage_id()]);
		$this->forget_values();
		$this->local_frames[] = [];
		try {
			if ($destination === null) $this->local_frames[count($this->local_frames) - 1][$statement->value->short_name] = $statement->value;
			if ($statement->key !== null) {
				$key_type = $statement->item_call ? ($statement->key_call?->type_def() ?? (($roles & Generic_Capabilities::POSITIONAL) ? type_registry::integer() : null))
					: ($segment ? $source_type->key : $type->iteration_key_type());
				if ($key_type === null) throw new diagnostic($source, $statement->key->byte_start(), 'Foreach key binding is unavailable for this traversal');
				$key_type->require_value_copy($statement->key);
				$statement->key->settle_type($key_type);
				$this->local_frames[count($this->local_frames) - 1][$statement->key->short_name] = $statement->key;
			}
			$this->local_frames[] = [];
			$outer_loop = $this->loop;
			$this->loop = $statement;
			if ($collection !== null) {
				$outer_collections = $this->iterated_collections;
				$this->guard_iteration_source($collection, $function);
			}
			try {
				$completion = $this->sequence($statement->body->statements, $source, $target, $function);
				if ($field_loop) Iteration_Observation::protect_field($statement, $this->owner, $this->dependencies);
				if ($projected && !$weak_cache && !$suspended
					&& Iteration_Observation::eligible($statement)) $statement->borrow_read();
			}
			finally {
				if ($collection !== null) $this->iterated_collections = $outer_collections;
				$this->loop = $outer_loop;
				array_pop($this->local_frames);
			}
		}
		finally {
			array_pop($this->local_frames);
		}
		$this->forget_values();
		if ($this->outward !== []) $this->arriving($statement);
		$this->unavailable = $storage_entry;
		$this->storage_transfer_state($statement);
		$this->storage_transfer_state($statement, true);
		return ($completion & (statement_completion::returns | statement_completion::throws)) | statement_completion::fallthrough;
	}

	/** Prepare initialization once in its own lexical frame, then reuse the repeating-region worker. */
	private function for_loop(ast_for_statement $statement, source_file $source, ?entry_target $target,
		statement_return_target $function, ?ast_statement $previous): int /** uint8 */
	{
		$this->local_frames[] = [];
		try {
			$initial = $this->sequence($statement->initializers, $source, $target, $function);
			$loop = $this->loop($statement, $source, $target, $function, $previous);
			return ($initial & statement_completion::fallthrough) ? $loop : $initial;
		}
		finally {
			array_pop($this->local_frames);
		}
	}

	/** Prepare each repeating region once with unknown incoming values; no iteration or fixed-point analysis. */
	private function loop(ast_loop_statement $statement, source_file $source, ?entry_target $target,
		statement_return_target $function, ?ast_statement $previous = null): int /** uint8 */
	{
		$post_test = $statement instanceof ast_do_while_statement;
		$entry_guards = $statement instanceof ast_for_statement ? $this->guards : [];
		$storage_exit = [];
		$test = null;
		$test_continues = true;
		$this->forget_values();
		if (!$post_test) {
			if ($statement instanceof ast_for_statement) {
				$last = array_key_last($statement->conditions);
				foreach ($statement->conditions as $i => $test) {
					$this->guard_reads = [];
					if ($i === $last) $this->condition($test);
					else $this->value($test, use: expression_use::discard);
					$this->publish_input($test);
					if ($test->completion() === return_behavior::no_continuation) $test_continues = false;
				}
			} else {
				$test = $statement->condition;
				$this->condition($test);
				$this->publish_input($test);
				$test_continues = $test->completion() !== return_behavior::no_continuation;
			}
			if ($test !== null) {
				$storage_exit = $this->unavailable;
				$exit_ready = $this->take_ready;
				$this->condition_paths($test, $exit_ready, $storage_exit);
			}
			$this->forget_values();
		}
		$this->local_frames[] = [];
		$outer_loop = $this->loop;
		$this->loop = $statement;
		try {
			$completion = $this->sequence($statement->body->statements, $source, $target, $function);
		}
		finally {
			$this->loop = $outer_loop;
			array_pop($this->local_frames);
		}
		$this->forget_values();
		if ($statement instanceof ast_while_statement) {
			$statement->append_cursor = self::borrowed_append_loop($statement, $function);
		}
		$storage_continues = $this->storage_transfer_state($statement, true);
		$storage_breaks = $this->storage_transfer_state($statement);
		$body_falls = (bool)($completion & statement_completion::fallthrough);
		$this->unavailable = ($body_falls ? $this->unavailable : []) + ($storage_continues ?? []);
		if ($post_test) {
			$this->condition($statement->condition);
			$this->publish_input($statement->condition);
			$test_continues = $statement->condition->completion() !== return_behavior::no_continuation;
			if (($body_falls || $storage_continues !== null) && $this->unavailable !== []) {
				[$false_writes] = self::condition_owner_writes($statement->condition);
				$storage_exit = array_diff_key($this->unavailable, $false_writes);
			}
			$this->forget_values();
		}
		if ($statement instanceof ast_for_statement) {
			$this->sequence($statement->updates, $source, $target, $function);
			$this->prove_loop_append_presence($statement, $entry_guards, $previous);
			$this->forget_values();
		}
		if ($this->outward !== []) $completion |= $this->arriving($statement);
		// A post-test loop enters its body once; return and throw are terminal exits.
		$terminal = statement_completion::returns | statement_completion::throws;
		if ($statement instanceof ast_while_else_statement) {
			$before = $this->constructor_initialization?->states;
			$this->unavailable = $storage_exit;
			$otherwise = $this->lexical_block($statement->otherwise, $target, $function);
			$this->unavailable = ($otherwise & statement_completion::fallthrough ? $this->unavailable : []) + ($storage_breaks ?? []);
			if ($completion & statement_completion::breaks) {
				if ($before !== null) {
					$this->constructor_initialization->states = ($otherwise & statement_completion::fallthrough)
						? self::join_initialization($before, $this->constructor_initialization->states) : $before;
				}
				$otherwise |= statement_completion::fallthrough;
			}
			return ($completion & $terminal) | $otherwise;
		}
		$this->unavailable = $storage_exit + ($storage_breaks ?? []);
		if (!$test_continues) {
			if (!$post_test) return statement_completion::throws;
			return ($completion & $terminal) | statement_completion::throws
				| (($completion & statement_completion::breaks) ? statement_completion::fallthrough : 0);
		}
		if ($statement instanceof ast_for_statement && !$statement->conditions && !($completion & statement_completion::breaks)) {
			return $completion & $terminal;
		}
		return $post_test && ($completion & ~$terminal) === 0 ? $completion
			: (($completion & $terminal) | statement_completion::fallthrough);
	}

	/** The sole write to the carrier's payload is a standard vector append. Scalar tests, updates and the
	 * captured append input cannot replace the carrier. The body has no exceptional edge back to the test.
	 * @param array<int,ast_expression|narrowed_record_view> $entry_guards */
	private function prove_loop_append_presence(ast_for_statement $loop, array $entry_guards, ?ast_statement $previous): void
	{
		$body = $loop->body->statements;
		if (count($body) !== 1 || !($append = $body[0]) instanceof ast_append_statement
			|| $append->receiver::class !== ast_name_expression::class || $append->receiver->member_borrow === null
			|| !($local = $append->receiver->local_binding()) instanceof ast_local_declaration
			|| !$this->stable_guard_slot($local)) return;
		$type = $local->type_def();
		$payload = $type instanceof nullable_record_type_definition ? $type->payload_type : null;
		$call = $append->collection_call;
		if (!$payload || !Collection_Roles::standard($payload, Generic_Capabilities::POSITIONAL | Generic_Capabilities::APPEND)
			|| Generic_Functions::vector_element($payload) !== type_registry::integer()
			|| nullable_record_type_definition::reserved_owner($payload) === null
			|| $call === null || $call->receiver !== $append->receiver || $call->name !== 'append' || $call->interface_dispatch
			|| !self::bound_vector_method($call, $payload)
			|| !self::append_loop_integer_input($append->value) || $call->conversion(0) !== value_conversion::identity) return;
		// The guard table records a present successor even if the source test was negated.
		$guard = $entry_guards[$local->storage_id()] ?? null;
		$positive = true;
		$guarded = $guard instanceof ast_expression
			&& $this->nullable_presence_guard($guard, $positive)?->storage_id() === $local->storage_id();
		if (!$guarded && !self::reserve_before_append_loop($previous, $loop, $local, $payload)) return;
		foreach ($loop->conditions as $test) {
			if ($test::class !== ast_binary_expression::class || $test->type_def()->scalar_kind() !== value_kind::boolean
				|| !($test->operator->ordering() || in_array($test->operator, [binary_operator::equal, binary_operator::not_equal,
					binary_operator::identical, binary_operator::not_identical], true))
				|| !self::append_loop_integer_input($test->left) || !self::append_loop_integer_input($test->right)
				|| $test->execution_type() !== type_registry::integer()
				|| $test->left_conversion !== value_conversion::identity || $test->right_conversion !== value_conversion::identity) return;
		}
		foreach ($loop->updates as $update) {
			if ($update::class !== ast_update_statement::class) return;
			$counter = $update->local_def();
			if (!$counter instanceof ast_local_declaration || $counter->type_def() !== type_registry::integer()
				|| !$this->stable_guard_slot($counter)) return;
		}
		$append->prove_receiver_presence();
	}

	/** Establish a binding only after its initializer succeeds; collection grants no forward visibility. */
	private function reserve_array_bytes(int $bytes /** uint32 */, ast_node $site): void
	{
		if ($bytes > fixed_array_type::FRAME_LIMIT - $this->array_bytes) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Function fixed-array storage exceeds 64 KiB');
		}
		$this->array_bytes += $bytes;
	}

	/** A caller can supply the same slot through multiple reference parameters or lexical captures. */
	private function guard_iteration_source(ast_local_binding $source, statement_return_target $function): void
	{
		$this->iterated_collections[$source->storage_id()] = true;
		if (!self::borrows_mutably($source)) return;
		$inputs = $function instanceof ast_lambda_expression ? [...$function->parameters, ...$function->captures] : $function->parameters;
		foreach ($inputs as $peer) {
			if (self::borrows_mutably($peer) && $peer->type_def() === $source->type_def()) {
				$this->iterated_collections[$peer->storage_id()] = true;
			}
		}
	}

	/** Resolve the authored key scan in the provider's scope. Its operand is the selected key buffer.
	 * @param array<string,mixed> $projection */
	private function append_ordinal(ast_append_statement $site, record_type_definition $type, array $projection): ast_collection_call
	{
		$source = $type->application->origin->root();
		$name = $projection['ordinal'];
		$symbol = $this->symbols->entry($source->function_key($name));
		$this->dependencies?->watch_call($symbol, $this->owner);
		$fn = $symbol->declaration();
		$keys = $type->declaration->fields[$projection['keys']]->type_def();
		if (!$fn instanceof ast_function_declaration || $fn->root() !== $source || $fn->is_async || $fn->returns_reference
			|| $fn->is_generic_template() || count($fn->parameters) !== 1 || $fn->parameters[0]->mode !== passing_mode::readonly_reference
			|| $fn->parameters[0]->type_def() !== $keys || $fn->return_type_def() !== type_registry::integer()) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Invalid source map append provider');
		}
		$operand = new ast_collection_position($site->start, $site->end, saved_type: $keys);
		$call = new ast_collection_call($site->start, $site->end, $name, null, [$operand]);
		$call->attach($site);
		$operand->attach($call);
		$operand->prepare_position();
		$call->settle_function($symbol, [value_conversion::identity]);
		return $call;
	}

	/** A previously converted input to an internal call, with no second visit to its source. */
	private function saved_operand(ast_index_expression $site, type_definition $type): ast_collection_position
	{
		$operand = new ast_collection_position($site->start, $site->end, saved_type: $type);
		$operand->attach($site);
		return $operand;
	}

	/** Bind the key-to-ordinal operation only for projections onto real storage. */
	private function prepare_projection(ast_expression $entry): void
	{
		while ($entry instanceof ast_index_expression) {
			$owner = $entry->receiver;
			$roles = Collection_Roles::mask($owner->member_type());
			if (!($roles & Generic_Capabilities::ELEMENT_ACCESS)) {
				throw new diagnostic($entry->source(), $entry->byte_start(), 'Nested write requires scoped element access');
			}
			if ($entry->position_probe !== null) {
				$entry = $owner;
				continue;
			}
			if (($lookup = $entry->collection_call?->runtime_binding()) instanceof prepared_map_lookup) {
				$entry->select_probe($lookup->probe);
			} elseif ($roles & Generic_Capabilities::MAP) {
				$key = $this->saved_operand($entry, $entry->index->operand_type());
				$probe = new ast_collection_call($entry->start, $entry->end, 'position', token_kind::member, [$key], $owner);
				$probe->attach($entry);
				$this->call($probe);
				$entry->select_probe($probe);
			}
			$entry = $owner;
		}
	}

	/** Prepare one field store for either a statement or an expression, including its ordinary conversion and lifetime checks. */
	private function prepare_field_assignment(ast_field_assignment $statement, ?string $initializing = null): void
	{
		$initializing_field = $this->bind_property_write($statement->target, $statement, initializing: $initializing);
		$type = $statement->target->type_def();
		$before = $this->suspension_count;
		if ($statement->target instanceof ast_field_expression && $statement->target->key_write_root !== null) {
			$this->collection_element($statement->value, $type, $initializing);
			$statement->conversion = $type->prepare_conversion($statement->value, conversion_context::typed_destination);
		} else {
			$root = $statement->target instanceof ast_field_expression ? $statement->target->record_field_root() : null;
			if ($root?->field_access === record_access::checked_unique
				&& !$this->stable_operand($statement->value)) {
				$this->with_unique_borrow($root->receiver, $statement,
					fn() => $this->value($statement->value, $initializing, destination: $type));
			} else $this->value($statement->value, $initializing, destination: $type);
			if ($before !== $this->suspension_count && $statement->target instanceof ast_field_expression) $this->retain_member_place($statement->target->receiver);
			if ($type instanceof class_union_type_definition) $this->watch_union_source($statement->value);
			$statement->conversion = $type->prepare_conversion($statement->value, conversion_context::assignment);
		}
		if ($statement->target instanceof ast_field_expression) $this->require_inline_rhs($statement->target, $statement->value, $statement->conversion());
		$statement->select_replacement($initializing_field?->deferred ? replacement_mode::initialize
			: replacement_mode::prepare($type, $statement->value, $statement->conversion));
		if ($statement->target instanceof ast_qualified_data) {
			$statement->select_write_destination(field_write_selection::before_rhs);
		} elseif ($statement->target instanceof ast_field_expression && $statement->target->field_access !== null) {
			$receiver = $statement->target->record_field_root()->field_access;
			$proof = new Storage_Stability(storage_interval::store, $statement->target);
			$retain = $receiver === record_access::checked_shared
				&& ($before !== $this->suspension_count || !$proof->observe($statement->value)
					|| !$proof->conversion($statement->conversion()));
			if ($type->scalar_kind() !== null) {
				$statement->target->select_write_destination($retain || $statement->write_selection === field_write_selection::retain_before_rhs
					? field_write_selection::retain_before_rhs : field_write_selection::before_rhs);
			} elseif ($statement->write_selection === field_write_selection::after_rhs) {
				if ($retain) $statement->select_write_destination(field_write_selection::retain_before_rhs);
				elseif ($receiver === record_access::inline || $receiver === record_access::checked_inline) {
					$statement->select_write_destination(field_write_selection::before_rhs);
				}
			}
		}
		if ($initializing_field !== null) $this->constructor_initialization->states[$initializing_field->short_name] = 1;
	}

	/** Before binding, only literals and direct lexical reads are known to leave the owner alone. */
	private function stable_operand(ast_expression $value): bool
	{
		return $value->preserves_inline_storage() || $this->lexical_reference_slot($value) !== null;
	}

	/** Prepare the key after its receiver has been selected and any required borrow has begun. */
	private function prepare_index_read(ast_index_expression $syntax, ?string $initializing, expression_use $use): void
	{
		$type = $syntax->receiver instanceof ast_nullsafe_member ? $syntax->receiver->type_def()
			: $syntax->receiver->prepare_collection_borrow();
		if ($syntax instanceof ast_computed_member_read) {
			if (!($type instanceof named_key_access_type)) throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Computed member read requires a dynamic receiver');
		}
		if ($type instanceof record_type_definition && $type->application?->weak_cache) {
			throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Use lock(key) to read a weak_hash');
		}
		$roles = Collection_Roles::mask($type);
		if (($syntax::class === ast_index_expression::class || $syntax instanceof ast_destructure_read)
			&& ($roles & (Generic_Capabilities::POSITIONAL | Generic_Capabilities::MAP))) {
			$probe = $syntax->parent;
			$isset = $probe instanceof ast_isset_expression && !$probe->success_query;
			$coalesce = !$use->selects_slot() && $probe instanceof ast_binary_expression && $probe->operator === binary_operator::coalesce && $probe->left === $syntax;
			$projection = $type->collection_projection($syntax->root()->type_availability);
			$element = $type->standard_arguments()?->collection_element();
			if (Collection_Roles::standard($type, Generic_Capabilities::MAP) && $syntax->source()->flavor === flavor::php
				&& ($coalesce || ($isset && Resolved_Value::allows_absence($element)))) {
				$direct = $coalesce && (($projection['direct_coalesce'] ?? false) || $element instanceof stored_callable_source)
					&& !Resolved_Value::allows_absence($element);
				$lookup = $this->map_lookup($syntax, $syntax->receiver, $syntax->index, $initializing, $direct);
				$view = new ast_collection_call($syntax->start, $syntax->end, 'map_lookup', null, [$syntax->receiver, $syntax->index]);
				$view->attach($syntax);
				$view->settle_runtime($lookup);
				$syntax->select_collection_call($view);
				$syntax->settle_element($lookup->return_type_def());
			} elseif ($isset && ($presence = $projection['presence'] ?? null)
				&& !Resolved_Value::allows_absence($element)) {
				$this->collection_call($syntax, $syntax->receiver, $presence, [$syntax->index], $initializing);
				$syntax->settle_element($element);
			} elseif (($roles & Generic_Capabilities::MAP) && $isset) {
				$this->collection_call($syntax, $syntax->receiver, 'has', [$syntax->index], $initializing);
				$syntax->settle_element($type->declaration->generic_arguments[Collection_Roles::of($type)['Map'][0]]);
			} else $syntax->settle_element($this->collection_call($syntax, $syntax->receiver, 'at', [$syntax->index], $initializing)->type_def());
			if ($syntax instanceof ast_destructure_read) $this->destructure_read($syntax, $type);
			return;
		}
		if (!($type instanceof index_read_type)) {
			throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Indexed read requires a vector, hash, boxed container or readable string');
		}
		if ($syntax->source()->flavor === flavor::python && !($type instanceof python_index_read_type)) {
			throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Provider does not support Python indexed reads');
		}
		$this->value($syntax->index, $initializing);
		if ($syntax instanceof ast_computed_member_read && $syntax->index->type_def()->scalar_kind() !== value_kind::string) {
			throw new diagnostic($syntax->source(), $syntax->index->byte_start(), 'Computed member name requires a string');
		}
		$type->prepare_index($syntax);
		if ($syntax instanceof ast_destructure_read) $this->destructure_read($syntax, $type);
		if (!$syntax->index->is_effect_free_literal()) $this->retain_member_place($syntax->receiver);
	}

	/** Prepare one index store for either a statement or an expression, including its ordinary conversion and lifetime checks. */
	private function prepare_index_assignment(ast_index_assignment $statement, ?string $initializing = null): void
	{
		$source = $statement->source();
		$binding = null;
		$prepared_root = null;
		$receiver = $statement->receiver;
		if ($receiver instanceof ast_index_expression) {
			$this->value($receiver, $initializing);
			$receiver->prepare_collection_borrow();
			$prepared_root = $source->flavor === flavor::python ? null : ast_index_expression::nested_collection_root($receiver);
			$prepared_root ??= ast_index_expression::boxed_path_root($receiver, $statement instanceof ast_computed_member_assignment);
			$binding = $prepared_root instanceof ast_name_expression ? $prepared_root->local_binding() : null;
			if ($prepared_root !== null) $this->require_index_write_available($prepared_root);
			$root = $prepared_root ?? $receiver;
			while ($root instanceof ast_index_expression) {
				$owner = $root->receiver->type_def();
				if (!($owner instanceof fixed_array_type) && !($source->flavor === flavor::python
					&& $owner instanceof boxed_type_definition && $owner->mutates_referenced_value())) {
					$places = $source->flavor === flavor::python ? 'inline fixed-array storage or a shared Python container'
						: 'inline fixed-array storage or a typed vector/hash path on local or instance-field storage';
					throw new diagnostic($root->source(), $root->byte_start(), 'Nested indexed write requires ' . $places);
				}
				$root = $root->receiver;
			}
			if ($prepared_root === null && !($root instanceof ast_name_expression && $root->local_binding() !== null) && !($root instanceof ast_field_expression)) {
				throw new diagnostic($root->source(), $root->byte_start(), 'Nested indexed write requires local or field storage');
			}
			Readonly_Access::write($root, true);
		}
		elseif ($receiver instanceof ast_field_expression) {
			$this->bind_property_write($receiver, payload: true, initializing: $initializing);
			$prepared_root = $receiver->key_write_root;
		} else {
			$this->value($receiver, $initializing);
			$binding = $receiver->declaration();
			if ($statement instanceof ast_computed_member_assignment && $binding instanceof ast_global_declaration) {
				$prepared_root = ast_index_expression::boxed_path_root($receiver, true);
			}
			Readonly_Access::write($receiver, true);
			if (!($binding instanceof ast_local_binding)
				&& !($binding instanceof ast_global_declaration && $binding->parent instanceof ast_record_declaration)) {
				throw new diagnostic($statement->source(), $statement->byte_start(), 'Keyed write requires writable local storage');
			}
		}
		$type = $receiver->prepare_collection_borrow();
		if ($type instanceof inline_box_type_definition && inline_box_type_definition::has_private_tables()
			&& (!$receiver instanceof ast_name_expression || $receiver->local_binding() === null || $prepared_root !== null)) {
			if (!inline_box_type_definition::has_private_materialized() || !$this->inline_box_write_place($receiver, $prepared_root)) {
				throw new diagnostic($source, $statement->byte_start(), 'Private boxed table writes require a named local, parameter or qualified instance field');
			}
		}
		$this->require_index_write_available($receiver);
		if ($statement instanceof ast_computed_member_assignment && (!($type instanceof named_key_access_type)
			|| ($receiver instanceof ast_index_expression && !($prepared_root?->type_def() instanceof boxed_type_definition))
			|| ($receiver instanceof ast_name_expression && $prepared_root === null && !($binding instanceof ast_local_binding)))) {
			throw new diagnostic($receiver->source(), $receiver->byte_start(), 'Computed member assignment requires a dynamic local, writable instance field or named static property');
		}
		$owner = self::indexed_field($receiver)?->record_field_root();
		if ($owner?->field_access === record_access::checked_unique
			&& (!$this->stable_operand($statement->index) || !$this->stable_operand($statement->value))) {
			$this->with_unique_borrow($owner->receiver, $statement,
				fn() => $this->prepare_index_store($statement, $prepared_root, $initializing));
		} else $this->prepare_index_store($statement, $prepared_root, $initializing);
		if ($binding instanceof ast_local_binding) $this->latest_writes[$binding->storage_id()] = null;
	}

	/** Bind the key and replacement value once while the selected receiver remains available. */
	private function prepare_index_store(ast_index_assignment $statement, ?ast_storage_root $prepared_root, ?string $initializing): void
	{
		$receiver = $statement->receiver;
		$type = $receiver->member_type();
		$source = $statement->source();
		$roles = Collection_Roles::mask($type);
		if ($statement::class === ast_index_assignment::class && ($roles & (Generic_Capabilities::INSERT | Generic_Capabilities::REPLACE))) {
			if ($prepared_root !== null) $this->prepare_projection($receiver);
			$method = $type instanceof record_type_definition && $type->application?->weak_cache
				? 'cache_put' : (($roles & Generic_Capabilities::INSERT) ? 'put' : 'replace');
			$this->collection_call($statement, $receiver, $method, [$statement->index, $statement->value]);
		} else {
			if (!($type instanceof index_write_type) || ($receiver->member_borrow !== null && !$type instanceof index_replace_type)) {
				throw new diagnostic($statement->source(), $statement->byte_start(), 'Keyed write requires a string, vector, hash or boxed container');
			}
			if (!($type instanceof native_index_storage_type || $type instanceof segment_type || $type instanceof boxed_type_definition) && $source->flavor === flavor::python) {
				throw new diagnostic($source, $statement->byte_start(), 'Python indexed write requires a typed vector or hash, or a boxed collection');
			}
			$this->value($statement->index, $initializing);
			if ($statement instanceof ast_computed_member_assignment && $statement->index->type_def()->scalar_kind() !== value_kind::string) {
				throw new diagnostic($statement->source(), $statement->index->byte_start(), 'Computed member name requires a string');
			}
			$type->prepare_key($statement->index);
			$this->collection_element($statement->value, $type->write_type(), $initializing);
			$this->retain_member_place($receiver);
			$statement->settle_write($type->write_type()->prepare_conversion($statement->value, conversion_context::typed_destination),
				$prepared_root, $type->byte_replace_access());
		}
	}

	/** Prepare a conditional or eager indexed write through its existing collection route. */
	private function prepare_index_compound(ast_index_compound $statement, ?string $initializing = null): void
	{
		$receiver = $statement->target->receiver;
		$prepared_root = $this->prepare_index_mutation($statement, $initializing);
		$owner = self::indexed_field($receiver)?->record_field_root();
		if ($owner?->field_access === record_access::checked_unique && !$this->stable_operand($statement->value)) {
			$this->with_unique_borrow($owner->receiver, $statement,
				fn() => $this->prepare_index_calculation($statement, $prepared_root, $initializing));
		} else $this->prepare_index_calculation($statement, $prepared_root, $initializing);
	}

	/** Prepare the calculation under the same owner protection as a plain store. */
	private function prepare_index_calculation(ast_index_compound $statement, ?ast_storage_root $prepared_root, ?string $initializing): void
	{
		$source = $statement->source();
		$receiver = $statement->target->receiver;
		$collection = $receiver->member_type();
		if ($collection instanceof inline_box_type_definition && inline_box_type_definition::has_private_tables()
			&& (!inline_box_type_definition::has_private_materialized()
				|| ($statement->operator === binary_operator::coalesce && $source->flavor !== flavor::php)
				|| !$this->inline_box_write_place($receiver, $prepared_root))) {
			throw new diagnostic($source, $statement->byte_start(), 'Private boxed table compounds require qualified local or instance-field storage');
		}
		if ($statement->operator === binary_operator::coalesce && $source->flavor === flavor::php
			&& ($collection instanceof conditional_index_store_type || $statement->store_call)) {
			$root = $prepared_root ?? $receiver;
			if ($receiver instanceof ast_condition_assignment && $receiver->access === expression_access::scoped_element) {
				$root = $receiver->write->prepared_root ?? $receiver->target->receiver;
			}
			if (ast_index_expression::collection_storage_root($root) === null) {
				throw new diagnostic($source, $root->byte_start(), 'Indexed coalescing assignment requires a writable binding or instance field');
			}
			if ($root instanceof ast_field_expression) {
				if ($root !== $receiver) $this->check_indexed_field_owner($root);
				$this->retain_member_place($root);
			}
			$element = $statement->target->type_def();
			if (!$statement->store_call) $this->collection_element($statement->value, $element, $initializing);
			$statement->prepare_conditional_store($element);
			if ($root instanceof ast_name_expression) $this->latest_writes[$root->local_binding()->storage_id()] = null;
		} else {
			if (!$statement->store_call && !($receiver->member_type() instanceof indexed_mutation_type)) {
				throw new diagnostic($receiver->source(), $receiver->byte_start(), 'Indexed compounds require a mutable collection');
			}
			if ($statement->operator === binary_operator::coalesce && $source->flavor === flavor::php) {
				throw new diagnostic($source, $receiver->byte_start(), 'Indexed coalescing assignment requires a conditional store');
			}
			$this->value($statement->value, $initializing);
			$this->retain_member_place($receiver);
			$statement->prepare_storage_compound($statement->target->type_def());
		}
		$statement->prepared_root = $prepared_root;
		$statement->target->select_access(expression_access::replaceable);
	}

	/** A mutation through a value-copy row requires a path back to writable storage. */
	private function prepare_index_mutation(ast_index_compound|ast_index_update|ast_index_assignment $statement,
		?string $initializing = null, ?ast_index_expression $prepared = null): ?ast_storage_root
	{
		$target = $prepared ?? $statement->target;
		$receiver = $target->receiver;
		if ($prepared === null) $this->value($target, $initializing, use: expression_use::update);
		$conditional = $statement instanceof ast_index_compound && $statement->operator === binary_operator::coalesce
			&& $statement->source()->flavor === flavor::php;
		$roles = Collection_Roles::mask($receiver->member_type());
		// A direct list update reads a copy through at() and writes it back through replace().
		$direct = !$conditional && ($roles & Generic_Capabilities::POSITIONAL)
			&& $receiver instanceof ast_name_expression && $receiver->local_binding() !== null;
		if (($roles & Generic_Capabilities::REPLACE) && ($direct || ($roles & Generic_Capabilities::ELEMENT_ACCESS))) {
			$method = $conditional && ($roles & Generic_Capabilities::INSERT) ? 'put' : 'replace';
			$key = $this->saved_operand($target, $target->index->operand_type());
			$value = $conditional && $prepared === null ? $statement->value : $this->saved_operand($target, $target->type_def());
			$store = new ast_collection_call($target->start, $target->end, $method, token_kind::member, [$key, $value], $receiver);
			$store->attach($statement);
			$owner = self::indexed_field($receiver)?->record_field_root();
			if ($owner?->field_access === record_access::checked_unique && $conditional && $prepared === null && !$this->stable_operand($value)) {
				$this->with_unique_borrow($owner->receiver, $statement, fn() => $this->call($store));
			} else $this->call($store);
			if ($statement instanceof ast_index_assignment) $statement->select_collection_call($store);
			else $statement->select_store($store);
			$this->prepare_projection($conditional ? $target : $receiver);
		}
		if ($receiver instanceof ast_field_expression) $this->check_indexed_field_owner($receiver);
		$boxed_root = ast_index_expression::boxed_path_root($receiver, $target instanceof ast_computed_member_read);
		if ($receiver instanceof ast_index_expression && $receiver->type_def() instanceof boxed_type_definition
			&& $boxed_root === null && $statement->source()->flavor !== flavor::python) {
			throw new diagnostic($receiver->source(), $receiver->byte_start(), 'Nested boxed update requires a local or instance-field boxed root');
		}
		$root = $boxed_root ?? ast_index_expression::nested_collection_root($receiver);
		if ($root !== null) {
			$this->require_index_write_available($root);
			Readonly_Access::write($root, true);
			if ($root instanceof ast_name_expression && $root->local_binding() !== null) $this->latest_writes[$root->local_binding()->storage_id()] = null;
			return $root;
		}
		if ($receiver instanceof ast_index_expression && !$receiver->type_def()->mutates_referenced_value()
			&& $receiver->receiver->type_def() instanceof indexed_mutation_type) {
			throw new diagnostic($receiver->source(), $receiver->byte_start(), 'Nested indexed update requires a writable local or instance-field vector/hash path');
		}
		if ($receiver->member_borrow !== null && !($receiver instanceof ast_name_expression && $receiver->local_binding() !== null)
			&& !$receiver instanceof ast_field_expression) {
			throw new diagnostic($receiver->source(), $receiver->byte_start(), 'Nullable indexed mutation requires writable local or instance-field storage');
		}
		$this->require_index_write_available($receiver);
		Readonly_Access::write($receiver, true);
		return null;
	}

	/** Boxed writes hold the original binding. For a named static, path preparation requires a computed key. */
	private function inline_box_write_place(ast_expression $receiver, ?ast_storage_root $path): bool
	{
		$place = $path ?? $receiver;
		if ($place instanceof ast_name_expression) {
			if ($place->local_binding() instanceof ast_local_binding) return true;
			$global = $place->declaration();
			return $path !== null && $place::class === ast_name_expression::class
				&& $global instanceof ast_global_declaration && $global->parent instanceof ast_record_declaration
				&& $place->source()->flavor === flavor::php && $place->type_def() instanceof named_key_access_type
				&& $place->type_def()->supports_default_static_property() && inline_box_type_definition::has_private_packed_history();
		}
		return $place instanceof ast_field_expression && !$place->is_dynamic_key()
			&& ast_index_expression::collection_storage_root($place) === $place
			&& in_array($place->field_access, [record_access::inline, record_access::checked_inline,
				record_access::checked_shared, record_access::scoped_shared, record_access::temporary_shared], true);
	}

	/** A separate indexed store could insert a key while the loop holds a selection. */
	private function require_index_write_available(ast_expression $receiver): void
	{
		if ($receiver instanceof ast_name_expression && ($receiver->member_type() instanceof inserting_index_store_type
			|| (Collection_Roles::mask($receiver->member_type()) & Generic_Capabilities::INSERT))) {
			$this->require_collection_available($receiver, $receiver->local_binding());
		}
	}

	/** Aliases resolve to the same storage as the original collection. */
	private function require_collection_available(ast_node $site, ?ast_local_binding $binding): void
	{
		if ($binding !== null && isset($this->iterated_collections[$binding->storage_id()])) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Cannot structurally mutate or borrow the collection during writable foreach');
		}
	}

	/** Only a bare variable can name lexical storage. Qualified data can share its final spelling. */
	private function lexical_reference_slot(?ast_expression $value): ?ast_local_binding
	{
		return $value !== null && $value::class === ast_name_expression::class && !$value->constant_only
			? $this->find_local($value->name) : null;
	}

	/** Publish a second lexical name for already-live storage without reading or copying it. */
	private function local_alias(ast_local_alias $declaration): void
	{
		$name = $declaration->declaration_key();
		$source = $declaration->source();
		if (($this->enclosing_lambda !== null && !$this->enclosing_lambda->returns_reference) || ast_function_declaration::produces_iterator($this->owner->parent)) {
			throw new diagnostic($source, $declaration->byte_start(), 'Local aliases are deferred in lambdas and generators');
		}
		if ($this->find_local($name) !== null) {
			throw new diagnostic($source, $declaration->byte_start(), 'Local alias must introduce a new name: ' . $name);
		}
		$target = $declaration->initializer;
		if ($target instanceof ast_call_expression) {
			$this->value($target, $name);
			$origin = $target->reference_origin();
			if ($origin === null) {
				throw new diagnostic($source, $target->byte_start(), 'Local alias call requires a reference return');
			}
		} else {
			$origin = $this->lexical_reference_slot($target);
		}
		$this->require_collection_available($target, $origin);
		if ($origin instanceof ast_local_declaration && $origin->initializer instanceof ast_lambda_expression && $origin->initializer->borrows_selected_element()) {
			throw new diagnostic($source, $target->byte_start(), 'A closure borrowing a foreach element requires direct local invocation');
		}
		if (ast_writable_element::origin($origin) !== null) throw new diagnostic($source, $target->byte_start(), 'Cannot alias a writable foreach element');
		$reference_parameter = $origin instanceof ast_parameter_declaration && $origin->mode !== passing_mode::value
			&& ($origin->mode === passing_mode::readonly_reference || $this->enclosing_lambda !== null
				|| !($this->owner->parent->parent instanceof ast_method_owner) || $this->owner->parent->is_direct_final_method());
		$take_slot = $origin instanceof ast_produced_binding && $origin->parent instanceof ast_take_expression;
		if ($take_slot) $this->require_take_ready($target, $origin);
		if (!($origin instanceof ast_local_declaration) && !$take_slot && !$reference_parameter && !($origin instanceof ast_parameter_declaration && $origin->is_readonly_pack())) {
			throw new diagnostic($source, $target->byte_start(), 'Local alias requires a previously initialized named local or a writable parameter of a free function or final instance method');
		}
		if ($origin->type_def()->result_protocol() !== null) {
			throw new diagnostic($source, $target->byte_start(), 'A local result cannot be aliased');
		}
		$this->require_storage_available($target, $origin);
		$this->take_borrowed[$origin->storage_id()] = true;
		unset($this->guards[$origin->storage_id()], $this->take_status[$origin->storage_id()]);
		$type = $origin->type_def();
		if ($declaration->type_reference !== null) {
			$written = Type_Resolution::local($declaration->type_reference, $this->symbols, $this->owner, $this->dependencies);
			if ($written === null || !$type->matches($written)) {
				throw new diagnostic($source, $declaration->type_reference->byte_start(), 'Local alias requires the exact storage type: ' . $type->name);
			}
		}
		if ($target instanceof ast_name_expression) {
			++$this->expression_visits;
			$target->settle_local($origin, unknown: true);
		}
		$declaration->settle_type($type, constant_evaluation::unavailable);
		$this->local_frames[count($this->local_frames) - 1][$name] = $origin;
	}

	/** Materialize ordinary expressions so conversions, lifetime and emission use the explicit initializer paths. */
	private function default_local(ast_local_declaration $local, type_definition $type, string $name): bool
	{
		$site = $local->initializer;
		$at = $site->start;
		$this->expression_visits++;
		$operation = default_construction::of($type);
		$integer_default = $operation === default_construction::promised && $type->promises(Generic_Capabilities::INTEGER);
		if ($site->arguments !== [] || $operation === default_construction::record) {
			if (Resolved_Value::shared_payload($type) !== null && !Resolved_Value::allows_absence($type)) {
				throw new diagnostic($site->source(), $site->byte_start(), 'Use an explicit constructor expression for required class locals');
			}
			if ($operation === default_construction::elements) throw new diagnostic($site->source(), $site->byte_start(), 'Fixed arrays take no constructor arguments');
			$this->construction($site, $type, $name);
		} elseif ($operation === default_construction::collection) {
			$local->supply_default($value = new ast_collection_expression($at, $at));
			$this->literal($value, $type, $name);
		} elseif ($operation === default_construction::scalar || $operation === default_construction::absent || $integer_default) {
			match ($integer_default ? value_kind::integer : $type->scalar_kind()) {
				value_kind::integer => ($value = new ast_integer_expression($at, $at))->settle_integer(0),
				value_kind::floating => ($value = new ast_float_expression($at, $at))->settle_floating(0.0),
				value_kind::boolean => ($value = new ast_keyword_expression('false', $at, $at))->settle_boolean(type_registry::boolean(), false),
				value_kind::string => ($value = new ast_string_expression($at, $at))->settle_bytes(''),
				default => ($value = new ast_keyword_expression('null', $at, $at))->settle_keyword(type_registry::literal('null')),
			};
			$local->supply_default($value);
		} elseif ($operation === default_construction::unavailable) {
			if ($type instanceof record_type_definition && !$type->declaration->archive_construction_forbidden()) $this->construction($site, $type, $name);
			throw new diagnostic($site->source(), $site->byte_start(), 'Local type requires an initializer or DefaultConstructible: ' . $type->name);
		} else {
			$site->settle_storage($type, $operation === default_construction::deferred);
			return $site->deferred;
		}
		return false;
	}

	/** Prepare one local, account for inline storage and publish it after its initializer succeeds. */
	private function declaration(ast_local_declaration $declaration): void
	{
		$name = $declaration->declaration_key();
		$source = $declaration->source();
		$root = $declaration->lexical_root();
		if (isset($this->local_frames[count($this->local_frames) - 1][$name])) {
			throw new diagnostic($source, $root->byte_at($declaration->name_position()),
				'Duplicate local: ' . $name);
		}
		$type = null;
		$deferred = false;
		if ($declaration->type_reference !== null) {
			$type = Type_Resolution::local($declaration->type_reference, $this->symbols, $this->owner, $this->dependencies);
			if ($type instanceof record_type_definition) $type->require_complete_value($declaration->type_reference);
			if ($type === null) {
				throw new diagnostic($source, $root->byte_at($declaration->type_position()),
					'Unknown or unsupported type: ' . $declaration->type_reference?->spelling());
			}
		}
		if ($declaration->initializer instanceof ast_struct_default) {
			$deferred = $this->default_local($declaration, $type, $name);
		}
		else {
			$this->value($declaration->initializer, $name,
				allow_callback: $type === null && $declaration->initializer instanceof ast_lambda_expression,
				destination: $declaration instanceof ast_assignment_snapshot ? $this->find_local($declaration->context_target)?->type_def() : $type);
		}
		if ($type === null) {
			$type = $declaration->initializer->type_def();
			if (!$type->supports_inferred_local()
				&& !($declaration instanceof ast_assignment_snapshot && $type->scalar_kind() === value_kind::null)) {
				$display = $type->scalar_kind() === null ? $type->diagnostic_name() : type_registry::scalar_source_spelling($type->name);
				throw new diagnostic($source, $declaration->initializer->byte_start(),
					'Cannot infer a local type from ' . $display . '; write an explicit type');
			}
		}
		if ($declaration instanceof ast_destructure_source) {
			if (!($type instanceof indexed_collection_type) && !(Collection_Roles::mask($type) & Generic_Capabilities::ELEMENT_ACCESS)) {
				throw new diagnostic($source, $declaration->initializer->byte_start(), 'Destructuring requires an indexed collection');
			}
			$place = $declaration->initializer;
			if ($place instanceof ast_field_expression && $place->shares_receiver_storage()
				&& Resolved_Value::declared_record($place->receiver->type_def()) !== null) {
				$place = $place->receiver;
			}
			$slot = $place instanceof ast_name_expression ? $place->local_binding() : null;
			$declaration->borrow = $slot !== null && ast_writable_element::origin($slot) === null;
		}
		$conversion = $this->prepare_local_initialization($declaration, $type);
		if ($declaration->type_reference !== null) self::prepare_owned_regex_captures($declaration->initializer, $type);
		$declaration->settle_type($type, $type->evaluate_constant($conversion, $declaration->initializer), true, $conversion);
		$this->requirements?->conversion($declaration->initializer, $conversion, $type);
		if ($this->requirements && operation_requirements::local_storage($type)) {
			$declaration->use_ordinary_storage();
			if ($declaration->ordinary_storage) $this->publish_input($declaration->initializer, delivery: true);
		}
		$this->local_frames[count($this->local_frames) - 1][$name] = $declaration;
		if ($deferred) $this->unavailable[$declaration->storage_id()] = unavailable_storage::uninitialized;
		if ($declaration->initializer instanceof ast_take_expression) $this->track_take_status($declaration, $declaration->initializer);
		if ($type instanceof lambda_type_definition) $this->has_lambda_local = true;
		if ($this->unknown_initializers) {
			$this->latest_writes[$declaration->storage_id()] = $declaration;
		}
	}

	/** Retain a receiver across potentially aliasing writes. Charge inline storage only for an actual snapshot. */
	private function destructure_read(ast_destructure_read $read, type_definition $type): void
	{
		$source = $read->receiver->local_def();
		if ($read->last) {
			if (!$source->borrow && $type instanceof fixed_array_type) $this->reserve_array_bytes($type->bytes, $source);
			return;
		}
		$write = $read->parent;
		if ($write instanceof ast_assignment_statement) {
			$target = $this->find_local($write->name);
			$target_type = $target?->type_def();
			$scalar_write = $target_type?->scalar_kind() !== null
				&& ($read->type_def()->scalar_kind() !== null || $read->type_def() instanceof boxed_type_definition);
			if ($target_type === null || ast_writable_element::origin($target) !== null || $target_type === $type
				|| (!$scalar_write && !$target_type->copy_has_no_observable_effects())) $source->borrow = false;
		}
		// Copying an inline record can run user cleanup between reads.
		if ($read->type_def() instanceof record_type_definition) $source->borrow = false;
	}

	/** Owned locals and capture fields initialize through the same source conversion and layout rules. */
	private function prepare_local_initialization(ast_local_declaration $declaration, type_definition $type): int /** uint16 */
	{
		if ($type instanceof fixed_array_type) {
			if ($declaration instanceof ast_closure_capture || $declaration->parent instanceof ast_for_statement || $this->enclosing_lambda !== null || ast_function_declaration::produces_iterator($this->owner->parent)) {
				throw new diagnostic($declaration->source(), $declaration->byte_start(), 'Declare fixed-array locals in an ordinary statement block');
			}
			if (!($declaration instanceof ast_destructure_source)) $this->reserve_array_bytes($type->bytes, $declaration);
		}
		elseif ($type instanceof record_type_definition) {
			if ($declaration->type_reference === null) $this->require_inline_cleanup($type, $declaration);
			$this->reserve_array_bytes($type->array_bytes(), $declaration);
		}
		if ($declaration->initializer->completion() === return_behavior::no_continuation) return value_conversion::identity;
		return $type->prepare_local_initializer($declaration->initializer, $declaration->type_reference !== null ? conversion_context::typed_destination : conversion_context::inference);
	}

	/** Resolve static properties and explicitly qualified globals through the watched read lookup. */
	private function static_destination(ast_name_expression $target): void
	{
		$this->value($target);
		$property = $target->declaration();
		if (!$property instanceof ast_global_declaration
			|| (!$property->parent instanceof ast_record_declaration && !str_contains($target->name, '\\'))) {
			throw new diagnostic($target->source(), $target->byte_start(), 'Assignment requires a writable static property or qualified global');
		}
	}

	/** Resolve a qualified data name once; PHP spells properties separately from constants. */
	private function bind_static_data(ast_name_expression $syntax, string $qualifier, string $name): bool
	{
		$type = $this->symbols->entry($syntax->lexical_root()->type_key($qualifier));
		$this->dependencies?->watch($type, $this->owner);
		$record = $type->declaration();
		if ($record instanceof ast_enum_declaration && $syntax->constant_only) return $this->bind_literal($syntax, $this->symbols->entry('const:' . $record->name() . '::' . $name));
		if (!($record instanceof ast_record_declaration)) return false;
		return $this->bind_record_data($syntax, $record->definition, $name, $qualifier);
	}

	/** Bind the selected declaration from the lookup starting type, observing each visited record. */
	private function bind_record_data(ast_name_expression $syntax, record_type_definition $lookup, string $name, string $qualifier): bool
	{
		$properties = !$syntax->constant_only;
		$constants = !$properties || $syntax->source()->flavor !== flavor::php;
		$member = $lookup->static_data_member($name, $properties, $constants, $this->symbols,
			$this->owner, $this->dependencies);
		if ($member === null) {
			$message = $constants ? 'Unknown constant: ' : 'Unknown static property: ';
			throw new diagnostic($syntax->source(), $syntax->byte_start(), $message . $qualifier . '::' . $name);
		}
		$bound = $this->bind_literal($syntax, $this->symbols->entry($member->symbol_key()));
		if ($bound && ($syntax instanceof ast_qualified_data || $syntax instanceof ast_called_type_name)
			&& $member instanceof ast_global_declaration && $syntax->type_def() instanceof inline_box_type_definition) {
			throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Private boxed static properties require a named qualifier');
		}
		return $bound;
	}

	/** Watch missing and inaccessible members so visibility edits also recover an unchanged caller. */
	private function bind_literal(ast_name_expression $syntax, symbol_entry $symbol): bool
	{
		$this->dependencies?->watch($symbol, $this->owner);
		$member = $symbol->declaration();
		if ($member === null) return false;
		if ($member->visibility !== member_visibility::public) {
			$context = $this->owner->parent->parent;
			if ($member->visibility === member_visibility::protected) {
				$allowed = $member->parent->definition->permits_protected_access($context, watcher: $this->access_watcher());
			}
			else {
				$allowed = $context === $member->parent;
			}
			if (!$allowed) {
				$kind = $member instanceof ast_constant_declaration ? 'constant' : 'static property';
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Cannot access ' . $member->visibility->name . ' ' . $kind . ' ' . $member->name());
			}
		}
		if ($member instanceof ast_constant_declaration) $syntax->settle_constant($symbol);
		else $syntax->settle_global($symbol);
		return true;
	}

	/** A retained field or indexed place borrows through inline fields up to its nearest owner. */
	private function retain_member_place(ast_expression $place): void
	{
		while ($place instanceof ast_index_expression) $place = $place->receiver;
		while ($place instanceof ast_field_expression && $place->shares_receiver_storage()) {
			$place = $place->receiver;
		}
		$borrow = $place->member_borrow;
		if ($borrow === null || $borrow instanceof nullable_enum_type_definition || $borrow->payload_type instanceof shared_record_type_definition) return;
		$place->retain_member_borrow = true;
	}

	/** A checked lookup yields an independent handle that field lowering retains through the write. */
	private function check_indexed_field_owner(ast_field_expression $field): bool
	{
		$owner = $field->receiver;
		if (!$owner instanceof ast_index_expression) return false;
		if (!self::checked_indexed_read($owner)) return false;
		if (!$owner->type_def()->mutates_referenced_value()) {
			throw new diagnostic($field->source(), $field->byte_start(), 'Field assignment requires writable local storage');
		}
		return true;
	}

	/** Check writable instance paths and qualified static members for all property writes. */
	private function bind_property_write(ast_storage_root $root, ?ast_field_assignment $assignment = null, bool $payload = false,
		bool $conditional_field = false, ?string $initializing = null, ast_property_compound|ast_property_update|null $mutation = null,
		bool $prepared = false): ?ast_instance_field
	{
		$field = $this->writable_property($root, $assignment, $payload, $conditional_field, $initializing, $mutation, $prepared);
		if ($root->access === expression_access::detached) $root->select_access(expression_access::replaceable);
		return $field;
	}

	/** Prove write permission and receiver lifetime before publishing destination access. */
	private function writable_property(ast_storage_root $root, ?ast_field_assignment $assignment, bool $payload,
		bool $conditional_field, ?string $initializing, ast_property_compound|ast_property_update|null $mutation, bool $prepared): ?ast_instance_field
	{
		if ($root instanceof ast_name_expression) {
			if ($root instanceof ast_called_type_name && $payload) throw new diagnostic($root->source(), $root->byte_start(), 'Indexed late-static property writes are deferred');
			if ($root instanceof ast_qualified_data && $payload) throw new diagnostic($root->source(), $root->byte_start(), 'Indexed expression-qualified static property writes are deferred');
			$this->static_destination($root);
			return null;
		}
		$before = $this->suspension_count;
		if (!$prepared) $this->value($root, $initializing, use: $mutation !== null ? expression_use::update : expression_use::replacement);
		if ($root->is_dynamic_key()) {
			$place = ast_index_expression::boxed_path_root($root);
			if ($place === null) throw new diagnostic($root->source(), $root->byte_start(), 'Dynamic key write requires local or instance-field storage');
			Readonly_Access::write($place, true);
			$this->retain_member_place($place);
			$root->key_write_root = $place;
			return null;
		}
		$field = $assignment !== null ? $this->constructor_initialization?->assignment($root, $this->loop !== null) : null;
		Readonly_Access::write($root, $payload, $field, field_write: $assignment !== null || $mutation !== null);
		if ($payload && $this->check_indexed_field_owner($root)) return $field;
		if (!$payload && !$conditional_field && ($assignment !== null || $mutation !== null)
			&& $this->prepare_assignable_expression($root, $before !== $this->suspension_count)) {
			return $field;
		}
		$owner = $root->receiver;
		if ($owner->type_def() instanceof shared_record_type_definition) {
			$type = $root->type_def();
			$scalar_write = ($assignment !== null || $mutation !== null) && $type->scalar_kind() !== null;
			$shared_assignment = $assignment !== null && Resolved_Value::shared_payload($type) !== null;
			$factory_owner = ($conditional_field || $scalar_write)
				&& in_array($root->field_access, [record_access::temporary_shared, record_access::scoped_shared], true);
			$numeric_update = $mutation !== null && type_registry::is_numeric_scalar($type->update_operand($root->source()->flavor) ?? $type);
			if ($factory_owner || (($conditional_field || $scalar_write || $shared_assignment || $numeric_update)
				&& $this->check_indexed_field_owner($root))) {
				$assignment?->select_write_destination(field_write_selection::retain_before_rhs);
				return $field;
			}
		}
		$root = $root->receiver;
		while ($root instanceof ast_field_expression) $root = $root->receiver;
		if ($root instanceof ast_index_expression && $root->receiver->type_def() instanceof segment_type) return $field;
		if (!($root instanceof ast_this_expression)
			&& (!($root instanceof ast_name_expression) || $root->local_binding() === null)) {
			if ($assignment?->target instanceof ast_field_expression && $owner instanceof ast_index_expression
				&& $owner->type_def() instanceof shared_record_type_definition
				&& Resolved_Value::implicit_nullable_payload($assignment->target->type_def())?->scalar_kind() === value_kind::string && $this->owner->parent->is_async) {
				throw new diagnostic($assignment->target->source(), $assignment->target->byte_start(),
					'This compiler version does not support writing nullable string field ' . $assignment->target->field . ' directly on an indexed object in this async function');
			}
			throw new diagnostic($root->source(), $root->byte_start(), 'Field assignment requires writable local storage');
		}
		return $field;
	}

	/** Resolve a writable projection on the original expression, keeping reads on their value path. */
	private function prepare_assignable_expression(ast_field_expression $target, bool $suspends): bool
	{
		$root = $target->record_field_root();
		$expression = $root->receiver;
		if ($expression instanceof ast_condition_assignment && $expression->access === expression_access::scoped_element) {
			$expression = $expression->target;
		}
		if ($root->field_access !== record_access::inline || !$expression instanceof ast_index_expression
			|| !$this->prepare_inline_slot($expression)) return false;
		$type = $target->type_def();
		// An open leaf promises replacement. Recheck the concrete storage on substitution.
		$replaceable = $type instanceof generic_parameter_type ? $type->promises(Generic_Capabilities::ELEMENT)
			: Element_Provider::writable_leaf($type);
		if (!$replaceable) {
			throw new diagnostic($target->source(), $target->byte_start(), 'Unsupported destination for an inline element field write');
		}
		if ($suspends) {
			throw new diagnostic($expression->source(), $expression->byte_start(), 'A scoped element selector cannot suspend');
		}
		return true;
	}

	/** Each checked index must expose live storage. An indexed read or a replacement alone is insufficient. */
	private function prepare_inline_slot(ast_index_expression $entry): bool
	{
		$element = $entry->type_def();
		$source = $entry->receiver;
		$type = $source->type_def();
		if (native_index_layout::of($type) !== null) {
			if (!$type instanceof nested_index_storage_type || $type->write_type() !== $element) return false;
		} else {
			$projection = self::structural_collection($type, $entry);
			if (!$projection || $projection->element !== $element) return false;
			$required = Generic_Capabilities::ELEMENT_ACCESS | Generic_Capabilities::REPLACE;
			if ((Collection_Roles::mask($type) & $required) !== $required) {
				throw new diagnostic($entry->source(), $entry->byte_start(), 'Indexed field write requires scoped element access and replacement');
			}
			if ($projection->keys !== null) $this->prepare_projection($entry);
		}
		if (native_index_layout::of($element) !== native_index_layout::dense && !Element_Provider::writable_product($element)) {
			throw new diagnostic($entry->source(), $entry->byte_start(), 'Indexed field write requires an addressable inline struct with stable lifetime');
		}
		Readonly_Access::write($source, true);
		$base = $source;
		while ($base instanceof ast_field_expression && $base->field_access === record_access::inline) $base = $base->receiver;
		if ($base instanceof ast_index_expression) {
			if (!$this->prepare_inline_slot($base)) return false;
			$proof = new Storage_Stability(storage_interval::selection, $base, $this->dependencies !== null);
			if (!$entry->observe_selector($proof)) {
				throw new diagnostic($entry->source(), $entry->index->byte_start(), 'Cannot prove the selected collection element survives the next index');
			}
			$proof->publish($this->owner, $this->dependencies);
		} elseif ($base instanceof ast_field_expression && in_array($base->field_access,
			[record_access::checked_shared, record_access::temporary_shared, record_access::scoped_shared], true)) {
			$this->retain_member_place($source);
		} elseif (!$base instanceof ast_this_expression) {
			$binding = $base instanceof ast_name_expression ? $base->local_binding() : null;
			if (!$binding instanceof ast_local_declaration && !$binding instanceof ast_parameter_declaration) {
				throw new diagnostic($source->source(), $source->byte_start(), 'Element projection requires writable collection storage');
			}
			$this->require_collection_available($base, $binding);
		}
		if ($entry->access === expression_access::detached) $entry->select_access(expression_access::scoped_element);
		return true;
	}

	/** Prepare the receiver and compound calculation for both value and statement uses. */
	private function prepare_property_compound(ast_property_compound $site, ?string $initializing = null, bool $consumes_result = false): void
	{
		$conditional = $site->operator === binary_operator::coalesce && $site->source()->flavor === flavor::php;
		$this->bind_property_write($site->target, conditional_field: $conditional, initializing: $initializing, mutation: $site);
		$type = $site->target->type_def();
		if ($consumes_result) $this->require_numeric_field_result($site);
		$target = $site->target;
		$operand = $type->update_operand($site->source()->flavor) ?? $type;
		$string_append = $operand->uses_string_append($site->operator);
		$direct_field = $target instanceof ast_field_expression && $target->field_access !== null
			&& $target->key_write_root === null;
		$prepared_field = $direct_field && ($conditional || type_registry::is_numeric_scalar($operand) || Generic_Capabilities::supports_integer($operand) || $operand instanceof boxed_type_definition || $string_append);
		$root = $prepared_field ? $target->record_field_root() : null;
		$simple = $site->value instanceof ast_integer_expression || $site->value instanceof ast_float_expression
			|| ($string_append && $site->value instanceof ast_string_expression)
			|| $this->lexical_reference_slot($site->value) !== null;
		$destination = $conditional ? $type : null;
		if ($root?->field_access === record_access::checked_unique && !$simple) {
			$this->with_unique_borrow($root->receiver, $site, fn() => $this->value($site->value, $initializing, destination: $destination));
		} else $this->value($site->value, $initializing, destination: $destination);
		if ($conditional) $site->prepare_coalescing_assignment($type);
		else $site->prepare_storage_compound($type, $direct_field || $target instanceof ast_name_expression);
		if ($direct_field) $this->require_inline_rhs($target, $site->value, $site->conversion(), storage_interval::read_modify_write);
		if ($prepared_field) {
			$retain = $root->field_access === record_access::checked_shared
				&& ($root->receiver instanceof ast_index_expression || !$site->simple_compound_rhs());
			$target->select_write_destination($retain ? field_write_selection::retain_before_rhs : field_write_selection::before_rhs);
		}
		if (!$site->simple_compound_rhs() || $type instanceof carrier_type_definition) $this->retain_member_place($site->target);
	}

	/** Exclude transfers, aliases and suspension while evaluating a borrowed receiver's arguments or RHS. */
	private function with_unique_borrow(ast_expression $receiver, ast_assignment_statement|ast_field_assignment|ast_call_expression|ast_index_expression|ast_index_assignment $site, \Closure $prepare): mixed
	{
		$binding = $receiver instanceof ast_name_expression ? $receiver->local_binding() : null;
		$owned = $binding instanceof ast_local_declaration && !$binding instanceof ast_local_alias
			|| ($binding instanceof ast_parameter_declaration && $binding->mode === passing_mode::value);
		$id = $binding?->storage_id();
		if (!$owned || isset($this->take_borrowed[$id])) {
			throw new diagnostic($site->source(), $site->byte_start(), $site instanceof ast_call_expression
				? 'Unique method receiver requires an unaliased owner' : 'Cannot prove unique field owner stays live across the compound RHS');
		}
		$previous = $this->selected_unique_slots[$id] ?? null;
		$this->selected_unique_slots[$id] = $site;
		$before = $this->suspension_count;
		try {
			$result = $prepare();
			if (isset($this->take_borrowed[$id]) || $before !== $this->suspension_count) $this->require_unselected_unique_slot($id);
			return $result;
		} finally {
			if ($previous === null) unset($this->selected_unique_slots[$id]);
			else $this->selected_unique_slots[$id] = $previous;
		}
	}

	/** An active field borrow excludes writes, transfers, or new aliases of its owner slot. */
	private function require_unselected_unique_slot(int $id /** uint32 */): void
	{
		$site = $this->selected_unique_slots[$id] ?? null;
		if ($site instanceof ast_call_expression) throw new diagnostic($site->source(), $site->byte_start(), 'Argument may invalidate the unique method receiver');
		if ($site instanceof ast_index_expression || $site instanceof ast_index_assignment) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Indexed access may invalidate the selected unique field owner');
		}
		if ($site !== null) throw new diagnostic($site->value->source(), $site->value->byte_start(),
			$site instanceof ast_field_assignment ? 'Assignment RHS may invalidate the selected unique field owner'
				: 'Compound RHS may invalidate the selected unique field owner');
	}

	/** Prepare one property increment or decrement against its selected field. */
	private function prepare_property_update(ast_property_update $site, ?string $initializing = null, bool $consumes_result = false): void
	{
		$this->bind_property_write($site->target, initializing: $initializing, mutation: $site);
		if ($consumes_result) $this->require_numeric_field_result($site);
		$target = $site->target;
		$direct = $target instanceof ast_field_expression && $target->field_access !== null && $target->key_write_root === null;
		$site->require_update_type($target->type_def(), direct: $direct || $target instanceof ast_name_expression);
		if ($direct) $target->select_write_destination(field_write_selection::before_rhs);
	}

	/** The value-producing form publishes the snapshot of an ordinary numeric instance field. */
	private function require_numeric_field_result(ast_property_update|ast_property_compound $site): void
	{
		if (!$site->target instanceof ast_field_expression || $site->target->key_write_root !== null
			|| ($site instanceof ast_property_compound && !$site->calculates_value())
			|| ($operand = $site->target->type_def()->update_operand($site->source()->flavor)) === null
			|| (!type_registry::is_numeric_scalar($operand) && !Generic_Capabilities::supports_integer($operand))) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Value-producing property updates require a numeric instance field');
		}
	}

	/** Resolve a local write without introducing a binding or applying a read-time narrowed type. */
	private function assignment_local(ast_node $site, string $name): ast_local_binding
	{
		$this->name_lookups++;
		$local = $this->find_local($name);
		if ($local === null) {
			if (($site->source()->flavor !== flavor::php)
				&& ($this->symbols->resolve($site->lexical_root()->constant_key($name)) instanceof ast_constant_declaration)) {
				throw new diagnostic($site->source(), $site->byte_start(), 'Cannot assign to a constant');
			}
			throw new diagnostic($site->source(), $site->byte_start(),
				'Assignment requires an existing local; global writes require qualification: ' . $name);
		}
		if (!$site->parent instanceof ast_take_expression && !($site instanceof ast_assignment_statement && !$site->calculates_value())) {
			$this->require_take_ready($site, $local);
		}
		if (!($site instanceof ast_assignment_statement && $site->operator === null)) {
			$this->require_storage_available($site, $local);
		}
		$this->require_collection_available($site, $local);
		Readonly_Access::require_writable($site, $local);
		return $local;
	}

	/** Both branches must provide the same scoped hash counter destination to the update. */
	private function prepare_coalescing_index_update(ast_index_update $update, ast_index_compound $write): void
	{
		$before = $this->suspension_count;
		$this->prepare_index_compound($write);
		$receiver = $write->target->receiver;
		$type = $receiver->member_type();
		$projection = self::structural_collection($type, $receiver);
		$native = $type instanceof native_index_storage_type && $type instanceof inserting_index_store_type
			&& $type instanceof conditional_index_store_type && $type instanceof nested_index_storage_type
			&& $type->collection_key() !== null && Collection_Transport::matches('counter', 'keys', $type->collection_key());
		$provider = $write->store_call !== null && $write->target->position_probe !== null && $projection?->keys !== null;
		$root = $write->prepared_root ?? ast_index_expression::collection_storage_root($receiver);
		$element = $write->target->type_def();
		$counter = $element->signed_word_scalar() || ($provider && $element->supports_update($update->operator)
			&& (Generic_Capabilities::symbolic($element) || Physical_Storage::narrow_integer_input($element)));
		if (!$counter || (!$native && !$provider)
			|| ($native && $receiver instanceof ast_index_expression && $write->prepared_root === null)
			|| $root?->member_borrow !== null || $receiver->member_borrow !== null) {
			throw new diagnostic($update->source(), $update->byte_start(), 'Writable indexed ??= requires a mutable hash of integer counters');
		}
		if ($before !== $this->suspension_count) {
			throw new diagnostic($write->source(), $write->byte_start(), 'Cannot prove the hash destination survives the ??= fallback');
		}
		$update->require_update_type($write->target->type_def());
	}

	/** A conditional write may be skipped, so it cannot publish a latest-value proof. */
	private function record_assignment(ast_local_binding $local, ?ast_assignment_statement $write): void
	{
		$this->require_unselected_unique_slot($local->storage_id());
		unset($this->guards[$local->storage_id()], $this->take_status[$local->storage_id()]);
		if ($write?->value instanceof ast_take_expression && !$write->calculates_value()) $this->track_take_status($local, $write->value);
		// A separately indexed write can change the slot before the next binding read.
		$this->latest_writes[$local->storage_id()] = ast_writable_element::origin($local) !== null ? null : $write;
	}

	/** Resolve established storage once; generated admission precedes publication and latest-value invalidation. */
	private function write(ast_storage_write $statement, ?string $initializing = null, bool $expression = false,
		expression_use $use = expression_use::discard): void
	{
		if ($statement instanceof ast_index_update) {
			if ($statement->coalescing_write !== null) {
				$this->prepare_coalescing_index_update($statement, $statement->coalescing_write);
				return;
			}
			$root = $this->prepare_index_mutation($statement, $initializing);
			$receiver = $statement->target->receiver;
			if ($receiver->member_type() instanceof inline_box_type_definition && inline_box_type_definition::has_private_packed_history()
				&& !$this->inline_box_write_place($receiver, $root)) {
				throw new diagnostic($statement->source(), $statement->byte_start(), 'Private boxed table updates require qualified local or instance-field storage');
			}
			$this->retain_member_place($receiver);
			if (!$statement->store_call && !($statement->target->receiver->member_type() instanceof indexed_mutation_type)) {
				throw new diagnostic($statement->source(), $statement->byte_start(), 'Indexed updates require a mutable collection');
			}
			$statement->require_update_type($statement->target->type_def());
			$statement->target->select_access(expression_access::replaceable);
			$statement->prepared_root = $root;
			return;
		}
		if ($statement instanceof ast_property_update) {
			$this->prepare_property_update($statement);
			return;
		}
		if ($statement instanceof ast_update_statement && $statement->selected !== null) {
			$selected = $statement->selected;
			$this->value($selected, $initializing, use: expression_use::update);
			if (self::branched_destination($selected)) {
				$this->prepare_branches($statement, $initializing, $use);
				return;
			}
			if (!$selected instanceof prepared_mutation || !$selected->access->can_replace()) {
				throw new diagnostic($selected->source(), $selected->byte_start(), 'Update requires a writable destination');
			}
			$statement->require_update_type($selected->type_def());
			return;
		}
		$local = $this->assignment_local($statement, $statement->name);
		if ($statement instanceof ast_reset_statement) {
			$statement->prepare_reset($local);
			$this->record_assignment($local, null);
			return;
		}
		if ($local->type_def()->result_protocol() !== null) {
			throw new diagnostic($statement->source(), $statement->byte_start(), 'A result local can only be initialized once');
		}
		$type = $local->type_def();
		if ($statement instanceof ast_update_statement) {
			$statement->require_update_type($type);
			$statement->settle_update($local);
			$this->record_assignment($local, null);
			return;
		}
		$this->value($statement->value, $initializing, destination: $statement->calculates_value() ? null : $type);
		if ($statement->operator === binary_operator::coalesce) {
			$parameter = $local instanceof ast_parameter_declaration && $type instanceof ordinary_presence_type;
			if (!$parameter && !$local instanceof ast_local_declaration) {
				throw new diagnostic($statement->source(), $statement->byte_start(), 'Coalescing assignment requires a plain local or writable scalar parameter statement');
			}
			$statement->prepare_coalescing_assignment($type, $local);
		}
		elseif (!$statement->calculates_value()) {
			$conversion = $statement->value->completion() === return_behavior::no_continuation
				? value_conversion::identity : $type->prepare_conversion($statement->value, conversion_context::assignment);
			if ($local instanceof ast_local_declaration && !$local instanceof ast_local_alias && $local->type_reference !== null) {
				self::prepare_owned_regex_captures($statement->value, $type);
			}
			$statement->settle_assignment($local, $conversion);
			unset($this->unavailable[$local->storage_id()]);
			if ($local instanceof ast_produced_binding && $local->is_take_payload()) $this->take_ready[spl_object_id($local)] = true;
		}
		else {
			$source = $statement->source();
			if ($source->flavor === flavor::python) {
				if (!type_registry::is_numeric_scalar($type)) {
					throw new diagnostic($source, $statement->byte_start(), 'Python compound destination requires a numeric scalar');
				}
				if (!type_registry::is_numeric_scalar($statement->value->type_def())) {
					throw new diagnostic($source, $statement->value->byte_start(), 'Python compound operand requires a numeric scalar');
				}
			}
			$statement->prepare_local_compound($local);
		}
		$this->record_assignment($local, $expression ? null : $statement);
	}

	/** A nested keyed literal with a family-specific spelling keeps that family. */
	private function collection_element(ast_expression $element, type_definition $destination, ?string $initializing): void
	{
		if ($destination instanceof boxed_type_definition && $element instanceof ast_keyed_collection_expression
			&& in_array($element->source()->flavor, [flavor::php, flavor::js], true)) {
			$this->value($element, $initializing);
		} else $this->value($element, $initializing, destination: $destination);
	}

	/** A fixed owner uses ordinary construction even if its keys or values need descriptors. */
	private function literal(ast_collection_literal $syntax, ?type_definition $type, ?string $initializing, ?ast_expression $prepared_key = null): void
	{
		$this->prepare_literal($syntax, $type, $initializing, $prepared_key);
		if (!$this->requirements || !operation_requirements::local_storage($syntax->type_def())) return;
		if ($syntax instanceof ast_keyed_collection_expression) {
			foreach ($syntax->entries as $entry) {
				$this->publish_input($entry->key, delivery: true);
				$this->publish_input($entry->value, delivery: true);
			}
		} else {
			foreach ($syntax->elements as $element) $this->publish_input($element, delivery: true);
		}
		if ($this->requirements) $syntax->publish_inputs();
	}

	/** Resolve a contextual construction target before applying PHP/JS defaults. */
	private function prepare_literal(ast_collection_literal $syntax, ?type_definition $type, ?string $initializing, ?ast_expression $prepared_key = null): void
	{
		$syntax->suspends = false;
		$syntax->record_call = null;
		$type = self::literal_context($type) ?? $type;
		$record = Resolved_Value::declared_record($type);
		if ($record?->application?->origin->standard_family !== null) {
			$element = $record->application->arguments[0];
			if ($syntax instanceof ast_keyed_collection_expression && $syntax->source()->flavor === flavor::php
				&& (Collection_Roles::mask($record) & Generic_Capabilities::MAP) && $element instanceof stored_callable_source
				&& ($identity = Library_Regex_Callback::signature_identity($element->signature)) !== null
				&& $syntax->root()->type_availability->publishes_regex_callback_table($identity)) {
				$this->prepare_regex_table_literal($syntax, $record, $prepared_key, initializing: $initializing);
				return;
			}
			self::standard_literal($syntax, $record, fn($item, $target) => $item === $prepared_key ? null : $this->collection_element($item, $target, $initializing),
				$this->symbols, $this->owner, $this->dependencies);
			return;
		}
		if ($record !== null && $record->declaration->is_data) {
			$this->record_literal($syntax, $record, $type, $initializing);
			return;
		}
		$flavor = $syntax->source()->flavor;
		if ($type === null) {
			$form = $syntax instanceof ast_keyed_collection_expression
				? ($syntax->lexical_root()->tokens->tokens[$syntax->start]->kind === token_kind::lbrace ? 'object' : 'entries')
				: 'list';
			$provider = type_registry::COLLECTION_LITERAL_DEFAULTS[$flavor->name][$form] ?? null;
			if ($provider !== null) $type = type_registry::resolve($provider);
		}
		$inline_keyed = false;
		if ($type instanceof inline_box_type_definition && inline_box_type_definition::has_private_tables()) {
			$positional = $syntax::class === ast_collection_expression::class;
			$list_allowed = inline_box_type_definition::supports_positional_table($flavor);
			$inline_keyed = inline_box_type_definition::supports_keyed_table($flavor)
				&& $syntax instanceof ast_keyed_collection_expression && $syntax->entries !== [];
			if ($flavor === flavor::php && $type->supports_empty_object_literal()
				&& $syntax instanceof ast_keyed_collection_expression && !$syntax->entries) {
				$syntax->settle_collection($type);
				return;
			}
			// Keyed literals use the same prepared key contract as bracket access.
			if (!$inline_keyed && (!$positional || (!$list_allowed && ($flavor !== flavor::php || $syntax->elements)))) {
				$message = $list_allowed ? 'Private boxed table literals require a positional collection'
					: 'Private boxed table literals require an empty PHP-flavor collection';
				throw new diagnostic($syntax->source(), $syntax->byte_start(), $message);
			}
		}
		if ($type instanceof boxed_type_definition && !$type->supports_box_literals()) {
			throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Boxed literal requires a container provider');
		}
		if ($syntax instanceof ast_collection_expression) {
			if ($syntax instanceof ast_tuple_expression && !($type instanceof boxed_type_definition)) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Tuple requires a mixed or dynamic destination');
			}
			if (!$syntax->elements && ($type instanceof buffer_type_definition
				|| ($type instanceof empty_local_collection && $syntax->parent instanceof ast_local_declaration))) {
				$syntax->settle_collection($type);
				return;
			}
			if (!($type instanceof indexed_collection_type)) {
				if ($type instanceof callback_type_definition && $flavor === flavor::php) throw new diagnostic($syntax->source(), $syntax->byte_start(), 'A collection literal cannot supply a typed callback');
				$message = $type === null ? 'Collection requires an explicitly typed local initializer' : 'Destination has no published collection initialization capability';
				throw new diagnostic($syntax->source(), $syntax->byte_start(), $message);
			}
			if ($type instanceof fixed_array_type && !($syntax->parent instanceof ast_local_declaration || $syntax->parent instanceof ast_collection_expression)) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Fixed-array literal requires a local initializer');
			}
			self::collection($syntax, $type, fn(ast_expression $element, type_definition $destination) => $this->collection_element($element, $destination, $initializing));
			return;
		}
		if (!($type instanceof keyed_initializer_type) && !$inline_keyed) {
			throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Keyed initializer requires an explicitly typed published keyed destination');
		}
		self::keyed_collection($syntax, $type, function (ast_expression $element, ?type_definition $destination) use ($initializing, $prepared_key) {
			if ($destination !== null) $this->collection_element($element, $destination, $initializing);
			elseif ($element !== $prepared_key) $this->value($element, $initializing);
		});
	}

	/** Bind a keyed literal against the same typed inputs used by constructor invocation. */
	private function record_literal(ast_collection_literal $literal, record_type_definition $record, type_definition $type, ?string $initializing): void
	{
		if ($literal instanceof ast_collection_expression && $literal->elements !== []) {
			throw new diagnostic($literal->source(), $literal->byte_start(), 'Data construction requires named inputs');
		}
		$labels = [];
		$values = [];
		foreach ($literal->entries ?? [] as $entry) {
			if (!($entry->key instanceof ast_string_expression)) throw new diagnostic($entry->source(), $entry->byte_start(), 'Data construction requires literal string keys');
			$this->value($entry->key);
			$labels[] = $entry->key->bytes();
			$values[] = $entry->value;
		}
		$call = new ast_data_construction($literal->start, $literal->end, $values, new Named_Arguments($labels));
		$call->attach($literal);
		$this->dependencies?->watch($this->symbols->entry($record->declaration->symbol_key()), $this->owner);
		$this->construction($call, $type, $initializing);
		$literal->settle_record($call);
	}

	/** Statement and fallback throws use the same admission and settled root conversion. */
	private function prepare_throw(ast_throw_expression $throw, ?string $initializing = null): void
	{
		$operand = $throw->operand;
		$this->value($operand, $initializing);
		$this->require_exception($operand->type_def(), $operand);
		$type = $operand->type_def();
		$throw->settle_throw($type instanceof type_exception ? value_conversion::identity
			: type_registry::exception()->prepare_conversion($operand, conversion_context::typed_destination));
		$this->publish_input($operand, output: true);
	}

	/** Prepare each lazy arm with the initialization facts available on its own path. */
	private function ternary(ast_ternary_expression $value, ?string $initializing, ?type_definition $return_type = null,
		expression_use $use = expression_use::value, ?type_definition $destination = null): void
	{
		// Elvis reuses the truthy operand. A nested selection must keep its value or selected slot.
		$operand_use = $value->when_true === null && !$use->allows_void() ? $use : expression_use::condition;
		$this->value($value->condition, $initializing, use: $operand_use);
		$this->publish_input($value->condition);
		$condition_type = $value->condition->project_result_payload();
		if ($value->when_true === null && $value->condition->checked_result?->consumes_payload()) {
			throw new diagnostic($value->source(), $value->byte_start(), 'Use take before selecting a move-only result payload');
		}
		$condition_continues = $value->condition->completion() !== return_behavior::no_continuation;
		if ($condition_continues && ($value->when_true !== null || Resolved_Value::owner_mode($condition_type) !== value_storage_mode::unique)) {
			$condition_type->prepare_condition($value->condition);
		}
		$otherwise = $this->take_ready;
		$status = $this->take_status;
		$storage_entry = $this->unavailable;
		$this->condition_paths($value->condition, $otherwise, $storage_entry);
		$yes = $value->when_true ?? $value->condition;
		$no = $value->when_false;
		if ($value->when_true !== null) $this->prepare_ternary_arm($yes, $initializing, $return_type, $use, $destination);
		if ($value->when_true !== null) $this->publish_input($yes, delivery: true);
		$yes_storage = $this->unavailable;
		$yes_ready = $this->take_ready;
		$yes_status = $this->take_status;
		$this->take_ready = $otherwise;
		$this->take_status = $status;
		$this->unavailable = $storage_entry;
		$this->prepare_ternary_arm($no, $initializing, $return_type, $use, $destination);
		$this->publish_input($no, delivery: true);
		$yes_continues = $yes->completion() !== return_behavior::no_continuation;
		$no_continues = $no->completion() !== return_behavior::no_continuation;
		if ($yes_continues) {
			$this->unavailable = $no_continues ? self::join_storage($yes_storage, $this->unavailable) : $yes_storage;
			$this->take_ready = $no_continues ? array_intersect_key($yes_ready, $this->take_ready) : $yes_ready;
			$this->take_status = $no_continues ? self::common_status($yes_status, $this->take_status) : $yes_status;
		}
		if ($use === expression_use::void_return) {
			foreach ([$yes, $no] as $arm) {
				if ($arm->completion() === return_behavior::value) throw new diagnostic($arm->source(), $arm->byte_start(), 'Void function cannot return a value');
			}
		}
		if ($use->allows_void() || !$condition_continues || (!$yes_continues && !$no_continues)) {
			$value->settle_result(return_behavior::discarded($condition_continues && ($yes_continues || $no_continues)));
			return;
		}
		if ($use === expression_use::condition) {
			if ($yes_continues && $value->when_true !== null) $yes->project_result_payload()->prepare_condition($yes);
			if ($no_continues) $no->project_result_payload()->prepare_condition($no);
			$value->settle_result(return_behavior::condition_type(), condition_only: true);
			return;
		}
		if ($use->selects_slot()) {
			$value->settle_result(($yes_continues ? $yes : $no)->type_def());
			return;
		}
		$left = $yes_continues ? $yes->type_def() : null;
		$right = $no_continues ? $no->type_def() : null;
		$type = $this->owner_selection($left, $right, $no, false, $return_type);
		if ($type === null) {
			$type = $return_type;
			$value->true_conversion = $this->ternary_arm_conversion($yes, $return_type, $type);
			$value->false_conversion = $this->ternary_arm_conversion($no, $return_type, $type);
			$value->settle_result($type);
			return;
		}
		$value->true_conversion = $left === null ? value_conversion::identity : $type->prepare_conversion($yes, conversion_context::typed_destination);
		$value->false_conversion = $right === null ? value_conversion::identity : $type->prepare_conversion($no, conversion_context::typed_destination);
		$value->settle_result($type);
	}

	/** Preserve the PHP return context for nested alternatives while preparing each operand once. */
	private function prepare_ternary_arm(ast_expression $arm, ?string $initializing, ?type_definition $return_type,
		expression_use $use, ?type_definition $destination): void
	{
		if ($return_type !== null && $arm instanceof ast_ternary_expression) {
			++$this->expression_visits;
			$this->ternary($arm, $initializing, $return_type);
		} else $this->value($arm, $initializing, destination: $return_type ?? self::arm_context($arm, $destination), use: $use);
	}

	/** Apply the existing scalar and contextual return rules after preparing the alternative. */
	private function ternary_arm_conversion(ast_expression $arm, ?type_definition $return_type, ?type_definition &$type): int /** uint16 */
	{
		if ($arm->completion() === return_behavior::no_continuation) return value_conversion::identity;
		if ($return_type !== null) return $this->prepared_return_conversion($arm, $return_type);
		$this->prepared_selection_result($arm, $type, 'Ternary');
		return value_conversion::identity;
	}

	/** Join to a supplied nominal payload and observe both operands for ancestry changes. */
	private function supplied_selection_payload(record_handle_definition $left, record_handle_definition $right,
		ast_expression $site): record_type_definition
	{
		if ($left->payload === $right->payload) return $left->payload;
		$this->dependencies?->watch($this->symbols->entry($left->payload->declaration->symbol_key()), $this->owner);
		$this->dependencies?->watch($this->symbols->entry($right->payload->declaration->symbol_key()), $this->owner);
		if ($left->payload->derives_from($right->payload)) return $right->payload;
		if ($right->payload->derives_from($left->payload)) return $left->payload;
		throw new diagnostic($site->source(), $site->byte_start(), match (Resolved_Value::storage_mode($left)) {
			value_storage_mode::unique => 'Unique selection requires matching handles or a supplied base type',
			value_storage_mode::weak => 'Weak selection requires matching handles or a supplied base or interface type',
			default => 'Shared selection requires matching handles or a supplied base or interface type',
		});
	}

	/** Join only compatible handles. A coalescing left arm contributes a proven-present owner. */
	private function owner_selection(?type_definition $left, ?type_definition $right, ast_expression $site,
		bool $coalesce, ?type_definition $destination = null): ?record_handle_definition
	{
		$first = Resolved_Value::owner_mode($left);
		$second = Resolved_Value::owner_mode($right);
		if ($first === value_storage_mode::unique || $second === value_storage_mode::unique) {
			if ($left === null || $right === null) return $left ?? $right;
			if ($first !== value_storage_mode::unique || $second !== value_storage_mode::unique) {
				$construct = $coalesce ? 'Coalescing' : 'Ternary';
				throw new diagnostic($site->source(), $site->byte_start(), $construct . ' requires unique owner alternatives');
			}
			return $this->supplied_selection_payload($left, $right, $site)->unique();
		}
		if ($first === value_storage_mode::shared && ($second === value_storage_mode::shared || ($coalesce && $right === null))) {
			$payload = $right === null ? $left->payload : $this->supplied_selection_payload($left, $right, $site);
			return ($coalesce || !Resolved_Value::allows_absence($left)) && ($right === null || !Resolved_Value::allows_absence($right)) ? $payload->required : $payload->shared;
		}
		if ($destination === null && $first === value_storage_mode::weak && $second === value_storage_mode::weak) {
			return $this->supplied_selection_payload($left, $right, $site)->weak;
		}
		return null;
	}

	/** Check one lazy arm without retaining a second result-type or branch-fact structure. */
	private function selection_result(ast_expression $branch, ?type_definition &$result, ?string $initializing,
		expression_use $use, ?type_definition $destination): void
	{
		$this->value($branch, $initializing, destination: self::arm_context($branch, $destination), use: $use);
		if ($branch->completion() === return_behavior::no_continuation) return;
		if ($use === expression_use::void_return && $branch->completion() === return_behavior::value) {
			throw new diagnostic($branch->source(), $branch->byte_start(), 'Void function cannot return a value');
		}
		if ($use->allows_void()) $result ??= return_behavior::discarded(true);
		elseif ($use === expression_use::condition) {
			$branch->project_result_payload()->prepare_condition($branch);
			$result ??= return_behavior::condition_type();
		} elseif ($use->selects_slot()) $result ??= $branch->type_def();
		else $this->prepared_selection_result($branch, $result, 'Match');
	}

	/** Join an already prepared arm, including the saved operand of a PHP short ternary. */
	private function prepared_selection_result(ast_expression $branch, ?type_definition &$result, string $construct): void
	{
		if ($branch->completion() === return_behavior::no_continuation) return;
		$type = $branch->type_def();
		if ($branch instanceof ast_name_expression && $type->result_protocol()?->consumes_payload()) {
			throw new diagnostic($branch->source(), $branch->byte_start(), 'Use take before selecting a named move-only result');
		}
		if (!$type->supports_selection_result()) throw new diagnostic($branch->source(), $branch->byte_start(), $construct . ' arm requires a supported value result');
		if ($result !== null && !$result->matches($type)) throw new diagnostic($branch->source(), $branch->byte_start(), $construct . ' result types must be identical');
		$type->prepare_identity($branch);
		$result ??= $type;
	}

	/** Reject uses of conditional storage on a path where it may still be empty. */
	private function require_take_ready(ast_node $site, ast_local_binding $binding): void
	{
		if ($binding instanceof ast_produced_binding && $binding->is_take_payload() && !isset($this->take_ready[spl_object_id($binding)])) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Check take success before using fresh output: ' . $binding->declaration_key());
		}
	}

	/** Consume owned storage only after checking the source and its live borrows. */
	private function move_value(ast_ownership_expression $move, ast_local_binding $source): void
	{
		$id = $source->storage_id();
		if (($source::class !== ast_local_declaration::class && !($source instanceof ast_parameter_declaration && $source->mode === passing_mode::value))
			|| isset($this->take_borrowed[$id]) || $move->operand->type_def() !== $source->type_def()) {
			throw new diagnostic($move->source(), $move->byte_start(), 'Move requires an unborrowed owned local or value parameter');
		}
		if (!$source->type_def()->supports_value_move())
			throw new diagnostic($move->source(), $move->byte_start(), 'Move requires Movable: ' . $source->type_def()->diagnostic_name());
		$this->require_collection_available($move, $source);
		$this->check_repeated_consumption($move, $source, 'value');
		$move->prepare(move_postcondition::unavailable);
		$this->unavailable[$id] = $this->consumed_on_exit[$id] = unavailable_storage::moved;
	}

	private function check_repeated_consumption(ast_expression $use, ast_local_binding $source, string $kind): void
	{
		for ($node = $use->parent; $node !== null && !$node instanceof ast_function_body; $node = $node->parent) {
			if ($node instanceof ast_repeating_statement && $source->start < $node->start)
				throw new diagnostic($use->source(), $use->byte_start(), "Cannot repeatedly consume a $kind from outside the loop");
		}
	}

	private function require_storage_available(ast_node $site, ast_local_binding $binding): void
	{
		$cause = $this->unavailable[$binding->storage_id()] ?? null;
		if ($cause === null) return;
		$message = $cause === unavailable_storage::moved ? 'Value may already be moved: ' : ($cause === unavailable_storage::uninitialized ? ($binding->type_def() instanceof record_type_definition ? 'Record local may be uninitialized: ' : 'Required owner local may be uninitialized: ') : 'Move-only result may already be consumed: ');
		throw new diagnostic($site->source(), $site->byte_start(), $message . $binding->declaration_key());
	}

	/** Resolve exact output slots after evaluating the input and establish the status relation. */
	private function prepare_take(ast_take_expression $take, ?string $initializing): void
	{
		$test = $take;
		while ($test->parent instanceof ast_not_expression) $test = $test->parent;
		$site = $test->parent;
		$ternary_test = $site instanceof ast_ternary_expression && $site->condition === $test;
		$while_test = $site instanceof ast_while_statement && $site->condition === $take;
		if (!($site instanceof ast_take_statement || $site instanceof ast_local_declaration || $site instanceof ast_assignment_statement
			|| $site instanceof ast_if_arm || $site instanceof ast_return_statement || $ternary_test || $while_test)) {
			throw new diagnostic($take->source(), $take->byte_start(), 'Use take as a statement, assignment, return or direct if/ternary condition or positive while condition');
		}
		for ($ancestor = $while_test ? $site->parent : $site; $ancestor !== null && !$ancestor instanceof ast_statement_block; $ancestor = $ancestor->parent) {
			if ($ancestor instanceof ast_for_statement || $ancestor instanceof ast_tested_loop) {
				throw new diagnostic($take->source(), $take->byte_start(), 'Use take in the loop body');
			}
		}
		if (ast_function_declaration::produces_iterator($this->owner->parent)) throw new diagnostic($take->source(), $take->byte_start(), 'take outputs across generator suspension are unsupported');
		$this->value($take->input, $initializing);
		$type = $take->input->type_def()->result_protocol();
		$count = count($take->outputs);
		if ($type === null || $count > ($type->has_error_alternative() ? 3 : 2)) {
			throw new diagnostic($take->source(), $take->byte_start(), 'take requires a result and the output count for its family');
		}
		foreach ($take->outputs as $index => $output) {
			$expected = $index === 0 ? $type->payload_type : ($type->has_error_alternative() && $index === 1 ? type_registry::exception() : type_registry::boolean());
			if ($output instanceof ast_produced_binding) {
				if ($while_test && $expected instanceof carrier_type_definition) $expected->require_write($output, false);
				$output->settle_type($expected);
				$this->local_frames[array_key_last($this->local_frames)][$output->declaration_key()] = $output;
				$slot = $output;
			} else {
				$slot = $this->assignment_local($output, $output->name);
				if (ast_writable_element::origin($slot) !== null) throw new diagnostic($output->source(), $output->byte_start(), 'take requires whole-variable output storage');
				if ($index !== 0) $this->require_take_ready($output, $slot);
				if ($slot->type_def() !== $expected) throw new diagnostic($output->source(), $output->byte_start(), 'take output requires exact ' . $expected->name);
				if ($expected instanceof carrier_type_definition) $expected->require_write($output, false);
				$output->settle_local($slot, unknown: true);
				$this->record_assignment($slot, null);
			}
			if (in_array($slot, $take->slots, true)) throw new diagnostic($output->source(), $output->byte_start(), 'take requires distinct output slots');
			$take->slots[] = $slot;
		}
		// A nested lazy operand can be skipped while a pre-existing status is still true.
		if ($count > 1 && (!$ternary_test || $site->parent instanceof ast_statement)) {
			for ($index = 1; $index < $count; ++$index) $this->track_take_status($take->slots[$index], $take);
		}
		$take->settle_take();
		if ($type->consumes_payload() && $take->input instanceof ast_name_expression) {
			$binding = $take->input->local_binding();
			$this->check_repeated_consumption($take, $binding, 'move-only result');
			$id = $binding->storage_id();
			$this->unavailable[$id] = $take;
			$this->consumed_on_exit[$id] = unavailable_storage::consumed;
		}
	}

	/** Only private status storage can witness initialization across subsequent statements. */
	private function track_take_status(ast_local_binding $slot, ast_take_expression $take): void
	{
		if (isset($this->take_borrowed[$slot->storage_id()])) return;
		if ($slot->type_def()->scalar_kind() !== value_kind::boolean && !$slot->type_def() instanceof type_exception) return;
		if ($slot instanceof ast_parameter_declaration && $slot->mode !== passing_mode::value) return;
		if ($slot instanceof ast_closure_capture || ast_writable_element::origin($slot) !== null) return;
		$this->take_status[$slot->storage_id()] = $take;
	}

	/** Bind the selected owner, optional field ordinal and exact input types in evaluation order. */
	private function sparse_operation(ast_probe_word $syntax, ?string $initializing): void
	{
		$method = $this->owner->parent;
		if (!$method->generic_method_origin || !$method->is_symbolic_generic())
			throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Sparse operation requires a shared record projection');
		$owner = $syntax->args[0];
		$this->value($owner, $initializing);
		$storage = $owner->type_def();
		if (!$storage instanceof sparse_buffer_type_definition || !$owner instanceof ast_field_expression
			|| !$owner->receiver instanceof ast_this_expression)
			throw new diagnostic($owner->source(), $owner->byte_start(), 'Expected a private sparse owner');
		$count = count($syntax->args);
		$members = $storage->components();
		if (($syntax->op === '__runtime_sparse_read' && $count === 2)
			|| ($syntax->op === '__runtime_sparse_replace' && $count === 3)
			|| ($syntax->op === '__runtime_sparse_insert' && !$members && $count === 4)) $syntax->select_whole();
		if ($syntax->op === '__runtime_sparse_insert' && !$syntax->whole && count($members) !== $count - 3)
			throw new diagnostic($owner->source(), $owner->byte_start(), 'Sparse product arity mismatch');
		$selected = $storage->element_type;
		for ($i = 1; $i < $count; ++$i) {
			$x = $syntax->args[$i];
			$this->value($x, $initializing);
			$type = $x->type_def();
			$role = $syntax->role($i);
			if ($role === 'p') {
				if (!$x instanceof ast_field_expression || !$x->receiver instanceof ast_this_expression || !Physical_Storage::compact_header($type, type_registry::integer()))
					throw new diagnostic($x->source(), $x->byte_start(), 'Expected compact relocation plan');
			} elseif ($role === 'i') {
				if (!$type->integer_fits_int64()) throw new diagnostic($x->source(), $x->byte_start(), 'Expected integer operand');
			} elseif ($role === 'f') {
				$member = $members && $x instanceof ast_string_expression
					? array_search($x->bytes(), array_keys($storage->element_type->declaration->fields), true) : false;
				if ($member === false) throw new diagnostic($x->source(), $x->byte_start(), 'Expected a declared sparse member');
				$syntax->select_member($member);
				$selected = $members[$member];
			} elseif (!$x instanceof ast_name_expression || !$x->local_binding() instanceof ast_parameter_declaration
				|| ($role === 'v' || $syntax->whole ? $selected : $members[$i - 3]) !== $type)
				throw new diagnostic($x->source(), $x->byte_start(), 'Sparse entry field mismatch');
		}
		if ($syntax->op === '__runtime_sparse_read') $syntax->settle_member($selected);
		else $syntax->settle_word(0);
	}

	/** Prepare the shared RHS once. Conversions, calculations and write-back belong to each alternative. */
	private function prepare_branches(ast_update_statement|ast_assignment_statement $outer, ?string $initializing,
		expression_use $use, ?ast_condition_assignment $syntax = null): void
	{
		$selection = $outer->selected;
		$continued = $selection instanceof prepared_mutation;
		while ($selection instanceof prepared_mutation) $selection = $selection->mutation()->selected;
		$leaves = $types = $operations = $conversions = $payloads = [];
		$result = null;
		$consumed = !$use->selects_destination() && $use !== expression_use::discard;
		$common = true;
		$lexical = !$continued;
		foreach (self::destination_leaves($selection) as $present => $leaf) {
			$id = spl_object_id($leaf);
			$leaves[$id] = $leaf;
			$type = $leaf->type_def();
			if ($present && ($payload = Resolved_Value::implicit_nullable_payload($type)) !== null) {
				$type = $payloads[$id] = $payload;
			}
			$types[$id] = $type;
			$lexical = $lexical && $leaf instanceof ast_name_expression && $leaf->access === expression_access::mutable_slot
				&& $leaf->local_binding() !== null && $type === $leaf->type_def() && ($result === null || $result === $type);
			$result ??= $type;
			if (!$result->matches($type)) {
				$common = false;
				if ($consumed && Resolved_Value::owner_mode($type) === value_storage_mode::shared
					&& Resolved_Value::owner_mode($result) === value_storage_mode::shared) {
					$result = $this->owner_selection($result, $type, $leaf, false);
				} elseif ($consumed) {
					// Prefer a supplied integer domain that covers every value, including the sign.
					if (!$type->integer_fits_int64() || !$result->integer_fits_int64()) {
						throw new diagnostic($leaf->source(), $leaf->byte_start(), 'Selected write results require a common value type');
					}
					if ($type->integer_value_bits() > $result->integer_value_bits()
						|| ($type->integer_value_bits() === $result->integer_value_bits() && $type->integer_is_signed())) $result = $type;
				}
			}
			if ($consumed && !$type->supports_value_copy()) {
				throw new diagnostic($leaf->source(), $leaf->byte_start(), 'Assignment result requires copyable storage');
			}
		}
		if ($syntax !== null) {
			$destination = $common && !$outer->calculates_value() ? $result : null;
			$prepare = fn() => $this->value($syntax->value, $initializing, destination: $destination);
			foreach (self::selected_fields($selection) as $field) {
				$root = $field->record_field_root();
				if ($root->field_access === record_access::checked_unique && !$this->stable_operand($syntax->value)) {
					$prepare = fn() => $this->with_unique_borrow($root->receiver, $outer, $prepare);
				}
			}
			$prepare();
			foreach (self::selected_fields($selection) as $field) {
				if ($field->record_field_root()->field_access === record_access::checked_shared) {
					$field->select_write_destination(field_write_selection::retain_before_rhs);
				}
			}
		}
		foreach ($leaves as $id => $leaf) {
			$type = $types[$id];
			$operations[$id] = $this->branch_write($outer, $syntax, $leaf, $type, $continued);
			if ($syntax !== null) {
				foreach (self::selected_fields($leaf) as $field) {
					$this->require_inline_rhs($field, $syntax->value, $operations[$id]->conversion(),
						$syntax->operator === null ? storage_interval::store : storage_interval::read_modify_write);
				}
			}
			if ($consumed && $result !== $type) {
				if ($type->integer_is_signed() && !$result->integer_is_signed()) {
					throw new diagnostic($leaf->source(), $leaf->byte_start(), 'Selected write results require a common value type');
				}
				$snapshot = new ast_collection_position($leaf->start, $leaf->end, saved_type: $type);
				$snapshot->attach($leaf);
				$snapshot->prepare_position();
				$conversions[$id] = $result->prepare_conversion($snapshot, conversion_context::typed_destination);
			}
		}
		if ($use === expression_use::discard || $result === null) $result = return_behavior::discarded($result !== null);
		$slot = $lexical && $leaves !== [] ? reset($leaves) : null;
		$outer->select_branches(new mutation_branches($result, $slot, $operations, $conversions, $payloads));
	}

	/** Settle a non-owning operation against already prepared operands. */
	private function branch_write(ast_update_statement|ast_assignment_statement $outer, ?ast_condition_assignment $syntax,
		ast_expression $leaf, type_definition $type, bool $continued): ast_statement
	{
		$local = $leaf instanceof ast_call_expression ? $leaf->reference_origin()
			: ($leaf instanceof ast_name_expression ? $leaf->local_binding() : null);
		$operator = $outer->operator;
		if ($local !== null) {
			Readonly_Access::require_writable($leaf, $local);
			$this->require_collection_available($leaf, $local);
			if ($local->type_def()->result_protocol() !== null) {
				throw new diagnostic($leaf->source(), $leaf->byte_start(), 'A result local can only be initialized once');
			}
			$this->record_assignment($local, null);
		}
		if (!$continued && $leaf instanceof ast_index_expression) {
			return $this->branch_index_write($outer, $syntax, $leaf);
		}
		if (!$continued && $leaf instanceof ast_field_expression) {
			if ($syntax === null) {
				$write = new ast_property_update($outer->start, $outer->end, $leaf, $operator, $outer->postfix, $outer);
			} elseif ($operator === null) {
				$write = new ast_field_assignment($leaf, $syntax->value, $outer->end, $syntax);
			} else $write = new ast_property_compound($leaf, $syntax->value, $operator, $outer->end, $syntax);
			$assignment = $write instanceof ast_field_assignment;
			$this->bind_property_write($leaf, $assignment ? $write : null, conditional_field: $operator === binary_operator::coalesce,
				mutation: $assignment ? null : $write, prepared: true);
			$leaf->select_write_destination($leaf->record_field_root()->field_access === record_access::checked_shared
				? field_write_selection::retain_before_rhs : field_write_selection::before_rhs);
		} else {
			if (!$leaf->access->can_replace() || (!$continued && $local === null && !$leaf instanceof prepared_mutation)) {
				throw new diagnostic($leaf->source(), $leaf->byte_start(), 'Selection requires a writable destination');
			}
			if ($continued || $type !== $leaf->type_def()) $local = null;
			$name = $local?->declaration_key() ?? '';
			if ($syntax === null) {
				$write = new ast_update_statement($outer->start, $outer->end, $name, $operator, $outer->postfix);
				$write->attach($outer, observe: true);
			} else $write = new ast_assignment_statement($outer->start, $outer->end, $name, $syntax->value,
				assignment_intent::existing_binding, $operator, $syntax, $local === null ? $leaf : null);
		}
		if ($write instanceof ast_update_statement) {
			$write->require_update_type($type);
			if ($local !== null) $write->settle_update($local);
		} elseif ($operator === null) {
			$conversion = $type->prepare_conversion($syntax->value, conversion_context::assignment);
			if ($write instanceof ast_field_assignment) {
				$write->conversion = $conversion;
				$write->select_replacement(replacement_mode::prepare($type, $syntax->value, $conversion));
			} else $write->settle_selected($type, $conversion);
		} elseif ($operator === binary_operator::coalesce) $write->prepare_coalescing_assignment($type, $local);
		elseif ($local !== null) $write->prepare_local_compound($local);
		else $write->prepare_storage_compound($type, direct: true);
		return $write;
	}

	/** A selected element uses the existing checked path and replacement call, including any map presence probe. */
	private function branch_index_write(ast_update_statement|ast_assignment_statement $outer, ?ast_condition_assignment $syntax,
		ast_index_expression $leaf): ast_statement
	{
		$operator = $outer->operator;
		if ($syntax === null) {
			$write = new ast_index_update($outer->start, $outer->end, $leaf, $operator, $outer->postfix, $outer);
		} elseif ($operator === null) {
			if (!$leaf->receiver instanceof ast_index_path) throw new diagnostic($leaf->source(), $leaf->byte_start(), 'Indexed assignment requires named or field storage');
			$write = new ast_index_assignment($leaf->receiver, $leaf->index, $syntax->value, $outer->end, $syntax);
		} else $write = new ast_index_compound($leaf, $syntax->value, $operator, $outer->end, $syntax);
		$root = $this->prepare_index_mutation($write, prepared: $leaf);
		$type = $leaf->type_def();
		$collection = $leaf->receiver->member_type();
		$this->require_index_result($leaf, $syntax?->operator);
		if ($write instanceof ast_index_assignment) {
			if ($write->collection_call === null && !$collection instanceof index_write_type) {
				throw new diagnostic($leaf->source(), $leaf->byte_start(), 'Indexed assignment requires writable storage');
			}
			$write->settle_write($type->prepare_conversion($syntax->value, conversion_context::typed_destination), $root, $leaf->byte_access);
		} else {
			$write->prepared_root = $root;
			if (!$write->store_call && !$collection instanceof indexed_mutation_type) {
				throw new diagnostic($leaf->source(), $leaf->byte_start(), 'Indexed updates require a mutable collection');
			}
			if ($write instanceof ast_index_update) $write->require_update_type($type);
			elseif ($operator === binary_operator::coalesce) $write->prepare_conditional_store($type);
			else $write->prepare_storage_compound($type);
		}
		$leaf->select_access(expression_access::replaceable);
		$this->retain_member_place($leaf->receiver);
		return $write;
	}

	/** Bind one assignment through the ordinary statement preparation, without reparenting either source operand. */
	private function assignment_expression(ast_condition_assignment $syntax, ?string $initializing, expression_use $use): void
	{
		$target = $syntax->target;
		$value = $syntax->value;
		$operator = $syntax->operator;
		if ($target instanceof ast_index_expression) {
			if ($operator !== null) {
				$write = new ast_index_compound($target, $value, $operator, $syntax->end, $syntax);
				$this->prepare_index_compound($write, $initializing);
				$conversion = $write->conversion();
			} else {
				$receiver = $target->receiver;
				if (!$receiver instanceof ast_index_path || $target instanceof ast_computed_member_read) {
					throw new diagnostic($target->source(), $target->byte_start(), 'Indexed assignment requires named or field storage');
				}
				$write = new ast_index_assignment($receiver, $target->index, $value, $syntax->end, $syntax);
				$this->prepare_index_assignment($write, $initializing);
				$collection = $receiver->member_type();
				$element = $write->collection_call === null ? $collection->write_type()
					: ($collection instanceof published_collection_application ? $collection->standard_arguments()?->collection_element() : null);
				if ($element === null) throw new diagnostic($target->source(), $target->byte_start(), 'Indexed assignment requires a published element type');
				$target->settle_element($element, $write->byte_access);
				$target->select_access(expression_access::replaceable);
				if ($write->collection_call !== null && $use->selects_destination()) {
					$key = $this->saved_operand($target, $target->index->operand_type());
					$this->collection_call($target, $target->receiver, 'at', [$key]);
					if (Collection_Roles::mask($collection) & Generic_Capabilities::MAP) $this->prepare_projection($target);
				}
				$conversion = $write->collection_call?->conversion(1) ?? $write->conversion();
			}
			if ($use->selects_destination() && $operator === binary_operator::coalesce && $target->receiver->member_borrow === null
				&& (native_index_layout::of($target->receiver->type_def()) === native_index_layout::table || $target->position_probe !== null)
				&& (($syntax->parent instanceof ast_field_expression && Element_Provider::writable_product($target->type_def()))
					|| ($syntax->parent instanceof ast_index_expression && self::conditional_map_row($target)))) {
				$syntax->settle_assignment($write, $conversion, expression_access::scoped_element);
				return;
			}
			if ($use !== expression_use::discard) $this->require_index_result($target, $operator);
		} elseif ($target::class === ast_name_expression::class && !$target->constant_only
			&& !str_contains($target->name, '\\') && !str_contains($target->name, '::')) {
			$write = new ast_assignment_statement($syntax->start, $syntax->end, $target->name, $value,
				assignment_intent::existing_binding, $operator, $syntax);
			$this->write($write, $initializing, expression: true);
			$target->settle_local($write->local_def(), unknown: true);
			$conversion = $write->conversion();
		} elseif ($target instanceof ast_storage_root) {
			if ($operator === null) {
				$write = new ast_field_assignment($target, $value, $syntax->end, $syntax);
				$this->prepare_field_assignment($write, $initializing);
				$conversion = $write->conversion();
			} else {
				$write = new ast_property_compound($target, $value, $operator, $syntax->end, $syntax);
				$this->prepare_property_compound($write, $initializing);
				$conversion = $write->conversion();
			}
		} elseif ($target instanceof prepared_mutation || $target instanceof ast_call_expression || self::destination_selection($target)) {
			$this->value($target, $initializing, use: $operator === null ? expression_use::replacement : expression_use::update);
			$write = new ast_assignment_statement($syntax->start, $syntax->end, '', $value,
				assignment_intent::existing_binding, $operator, $syntax, $target);
			if (self::branched_destination($target)) {
				$this->prepare_branches($write, $initializing, $use, $syntax);
				$syntax->settle_assignment($write, value_conversion::identity);
				return;
			}
			if (!$target->access->can_replace()) throw new diagnostic($target->source(), $target->byte_start(), 'Assignment requires a writable destination');
			$type = $target->type_def();
			// Branched operations returned above. This continuation has one original destination.
			$field = self::selected_fields($target)->current();
			$root = $field?->record_field_root();
			$destination = $write->calculates_value() ? null : $type;
			if ($root?->field_access === record_access::checked_unique && !$this->stable_operand($value)) {
				$this->with_unique_borrow($root->receiver, $write, fn() => $this->value($value, $initializing, destination: $destination));
			} else $this->value($value, $initializing, destination: $destination);
			if ($root !== null) {
				if ($root->field_access === record_access::checked_shared) $field->select_write_destination(field_write_selection::retain_before_rhs);
			}
			if ($operator === null) $write->settle_selected($type, $type->prepare_conversion($value, conversion_context::assignment));
			elseif ($operator === binary_operator::coalesce) $write->prepare_coalescing_assignment($type);
			else $write->prepare_storage_compound($type, direct: true);
			$conversion = $write->conversion();
			if ($field !== null) $this->require_inline_rhs($field, $value, $conversion,
				$operator === null ? storage_interval::store : storage_interval::read_modify_write);
		} else throw new diagnostic($target->source(), $target->byte_start(), 'Assignment requires a writable destination');
		if ($use !== expression_use::discard && $use !== expression_use::replacement && $use !== expression_use::update
			&& !$target->type_def()->supports_value_copy()) {
			throw new diagnostic($target->source(), $target->byte_start(), 'Assignment result requires copyable storage');
		}
		if ($target instanceof ast_field_expression && $target->record_field_root()->field_access === record_access::checked_shared) {
			$target->select_write_destination(field_write_selection::retain_before_rhs);
		}
		$syntax->settle_assignment($write, $conversion);
	}

	/** Result delivery requires a checked read and replacement when continuing through the saved key. */
	private function require_index_result(ast_index_expression $target, ?binary_operator $operator = null): void
	{
		$receiver = $target->receiver;
		$type = $receiver->member_type();
		$element = $target->type_def();
		$roles = Collection_Roles::mask($type);
		$native = native_index_layout::of($type);
		// Symbolic collection elements carry a copy and replacement contract.
		// The operation itself was checked on the writable index before result delivery.
		$borrowed = $receiver->member_borrow !== null;
		$symbolic = $element instanceof generic_parameter_type && $element->promises(Generic_Capabilities::ELEMENT)
			&& $element->supports_value_copy() && !$borrowed;
		if ($symbolic && $native !== null && $type->write_type() === $element) return;
		// A projected map can deliver a retained handle or an independent text or inline snapshot on either edge.
		if ($operator === binary_operator::coalesce && !$borrowed && $target->position_probe !== null
			&& ($roles & Generic_Capabilities::REPLACE) && $element->supports_value_copy()
			&& (Resolved_Value::shared_payload($element) !== null || $element instanceof stored_callable_source
				|| $element->scalar_kind() === value_kind::string || $element->receiver_record() === $element)) return;
		$integer = $element->scalar_kind() === value_kind::integer && $element->integer_fits_int64();
		$text = $element->scalar_kind() === value_kind::string && $operator !== binary_operator::coalesce;
		$owner = $operator === null && !$borrowed && Resolved_Value::shared_payload($element) !== null
			&& $element->supports_value_copy() && ($native === null || $type->collection_element() === $element);
		$provider = ($integer || $text || $symbolic || $owner) && ($roles & (Generic_Capabilities::POSITIONAL | Generic_Capabilities::MAP))
			&& ($roles & Generic_Capabilities::REPLACE);
		$fixed = $type instanceof fixed_index_storage_type && Physical_Storage::byte_member($element);
		$native_result = $native !== null && ($integer || $text || $owner)
			&& ($native !== native_index_layout::dense || !Physical_Storage::byte_member($element));
		if ($borrowed) {
			$key = $native === null ? null : $type->collection_key();
			$native_result = $native_result && ($element->signed_word_scalar() || $text)
				&& ($key === null || $key->signed_word_scalar() || $key->scalar_kind() === value_kind::string);
			$provider = $provider && ($roles & Generic_Capabilities::ELEMENT_ACCESS);
			$fixed = false;
			if (ast_index_expression::collection_storage_root($receiver) === null) {
				throw new diagnostic($receiver->source(), $receiver->byte_start(), 'Nullable indexed mutation requires writable local or instance-field storage');
			}
		}
		if (!$provider && !$fixed && !$native_result) {
			throw new diagnostic($target->source(), $target->byte_start(), 'Indexed result requires a supported readable and replaceable element');
		}
	}

	/** Resolve each expression once; a reference retains its exact declaration binding. */
	private function value(ast_expression $syntax, ?string $initializing = null, bool $allow_callback = false, ?type_definition $destination = null,
		bool $cooperative_argument = false, expression_use $use = expression_use::value): void
	{
		if ($syntax instanceof ast_take_expression) {
			$this->prepare_take($syntax, $initializing);
			return;
		}
		if ($syntax instanceof ast_collection_position) {
			$syntax->prepare_position();
			return;
		}
		if ($syntax instanceof ast_field_selector) throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Selector requires a projection consumer');
		if ($syntax instanceof ast_type_marker) throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Type marker is only valid as an enum lookup or object_cast target');
		$this->expression_visits++;
		if ($syntax instanceof ast_throw_expression) {
			$this->prepare_throw($syntax, $initializing);
			return;
		}
		if ($syntax instanceof ast_keyed_collection_expression || $syntax instanceof ast_collection_expression) {
			$this->literal($syntax, $destination, $initializing);
			return;
		}
		if ($syntax instanceof ast_update_expression) {
			$this->write($syntax->update, $initializing, use: $use);
			if ($use !== expression_use::discard && $syntax->update instanceof ast_index_update && $syntax->update->coalescing_write === null) {
				$this->require_index_result($syntax->update->target);
			}
			$syntax->settle_update();
			if ($this->requirements && !Generic_Routes::attempt(fn() => $this->requirements->mutation_input($syntax), $this->generic_failure))
				$this->requirements = null;
			return;
		}
		if ($syntax instanceof ast_property_write_expression) {
			$write = $syntax->write;
			if ($write instanceof ast_property_compound) $this->prepare_property_compound($write, $initializing, consumes_result: true);
			else $this->prepare_property_update($write, $initializing, consumes_result: true);
			$syntax->settle_write();
			if ($this->requirements && !Generic_Routes::attempt(fn() => $this->requirements->mutation_input($syntax), $this->generic_failure))
				$this->requirements = null;
			return;
		}
		if ($syntax instanceof ast_condition_assignment) {
			$this->assignment_expression($syntax, $initializing, $use);
			if ($this->requirements && !Generic_Routes::attempt(fn() => $this->requirements->mutation_input($syntax), $this->generic_failure))
				$this->requirements = null;
			return;
		}
		if ($syntax instanceof ast_ternary_expression) {
			$collection_context = $destination instanceof nullable_type_definition && $syntax->when_true !== null
				&& ($destination->payload_type instanceof native_sequence_type
					|| ($destination instanceof nullable_record_type_definition
						&& nullable_record_type_definition::reserved_owner($destination->payload_type) !== null)
					|| Type_Resolution::published_collection($destination->payload_type) instanceof native_sequence_type);
			$this->ternary($syntax, $initializing, $collection_context ? $destination : null, $use, $destination);
			return;
		}
		if ($syntax instanceof ast_match_expression) {
			$syntax->suspends = false;
			$this->value($syntax->subject, $initializing);
			$this->publish_input($syntax->subject);
			$subject = $syntax->subject->type_def();
			if ($subject instanceof record_type_definition && $subject->declaration instanceof ast_payload_enum_declaration) {
				$this->prepare_payload_match($syntax, $subject->declaration, $initializing, $destination, $use);
				return;
			}
			$type = $subject->dispatch_label_type();
			$conditional = ast_match_expression::is_condition_subject($syntax->subject);
			$dispatch = $type->constant_dispatch();
			if (!$conditional && $dispatch === null) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Match subject requires constant-label dispatch or literal true');
			}
			$seen = $conditional ? null : new seen_case_labels();
			$default = null;
			$result = null;
			$storage_join = [];
			foreach ($syntax->arms as $arm) {
				if ($arm->labels === []) {
					if ($default !== null) throw new diagnostic($arm->source(), $arm->byte_start(), 'Duplicate match default');
					$default = $arm;
					continue;
				}
				foreach ($arm->labels as $label) {
					if ($label instanceof ast_payload_pattern) {
						throw new diagnostic($label->source(), $label->byte_start(), 'Payload case patterns require a payload enum subject');
					}
					$this->value($label, $initializing);
					$this->publish_input($label);
					if ($seen !== null) $this->case_label($label, $type, $dispatch, $seen, 'Match');
					elseif ($label->type_def() !== $type) throw new diagnostic($label->source(), $label->byte_start(), 'Match label type must equal subject type');
				}
				// Carry condition effects to the next arm and join selected results separately.
				$remaining_storage = $this->unavailable;
				$this->selection_result($arm->result, $result, $initializing, $use, $destination);
				$this->publish_input($arm->result, delivery: true);
				if ($arm->result->completion() !== return_behavior::no_continuation) $storage_join = self::join_storage($storage_join, $this->unavailable);
				$this->unavailable = $remaining_storage;
			}
			if ($default === null) {
				$this->require_exhaustive_enum_match($syntax, $seen);
			} else {
				// Fallback runs after conditions, even when written first. Preserve reference-call invalidation.
				$this->selection_result($default->result, $result, $initializing, $use, $destination);
				$this->publish_input($default->result, delivery: true);
				if ($default->result->completion() !== return_behavior::no_continuation) $storage_join = self::join_storage($storage_join, $this->unavailable);
			}
			$this->unavailable = $storage_join;
			$syntax->settle_result($result ?? return_behavior::discarded(false), $use === expression_use::condition && $result !== null);
			return;
		}
		if ($syntax instanceof ast_object_access_expression) {
			$this->value($syntax->operand, $initializing);
			Object_Access_Preparation::prepare($syntax, $this->symbols, $this->owner, $this->dependencies);
			return;
		}
		if ($syntax instanceof ast_ownership_expression) {
			if ($syntax->operation === 'weak' && $syntax->operand instanceof ast_this_expression && $this->enclosing_lambda === null
				&& $this->owner->parent->is_constructor()) {
				$record = $this->receiver_owner($syntax);
				if ($record instanceof ast_record_declaration && $record->kind === record_kind::class_type) {
					$this->dependencies?->watch($this->symbols->entry($record->symbol_key()), $this->owner);
					$syntax->prepare_constructor_observer($record->definition);
					return;
				}
			}
			$this->value($syntax->operand, $initializing);
			if ($syntax->operation === 'move' && $syntax->operand instanceof ast_name_expression
				&& ($source = $syntax->operand->local_binding()) !== null) {
				$this->require_unselected_unique_slot($source->storage_id());
				$type = $source->type_def();
				if ($type instanceof unique_record_type_definition) {
					$syntax->prepare(move_postcondition::empty_owner);
					return;
				}
				$protocol = $type->result_protocol();
				if ($protocol === null && !$type instanceof generator_type_definition) {
					$this->move_value($syntax, $source);
					return;
				}
				if ($protocol?->consumes_payload()) {
					if (!$syntax->parent instanceof ast_return_statement || $destination !== $protocol) {
						throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Move a result only when forwarding the exact return protocol');
					}
					$syntax->prepare(move_postcondition::consumed_result);
					$this->unavailable[$source->storage_id()] = $this->consumed_on_exit[$source->storage_id()] = unavailable_storage::consumed;
					return;
				}
			}
			if ($syntax->operation === 'move' && ($cursor = $syntax->operand->type_def()) instanceof generator_type_definition) {
				$source = $syntax->operand instanceof ast_name_expression ? $syntax->operand->local_binding() : null;
				if (!$destination instanceof generator_type_definition || !$cursor->matches($destination)
					|| !(($source !== null && $source::class === ast_local_declaration::class)
						|| ($source instanceof ast_parameter_declaration && $source->mode === passing_mode::value))) {
					throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Cursor move requires an owned named cursor and a matching cursor destination');
				}
				$syntax->prepare(move_postcondition::closed_cursor);
				return;
			}
			$syntax->prepare();
			return;
		}
		if ($syntax instanceof ast_this_expression) {
			if ($this->enclosing_lambda !== null) $this->borrow_receiver($syntax);
			$record = $this->receiver_owner($syntax);
			$parent = $syntax->parent;
			$is_receiver = ($parent instanceof ast_field_expression || $parent instanceof ast_call_expression
				|| $parent instanceof ast_qualified_data) && $parent->receiver === $syntax;
			if (!$is_receiver && $this->enclosing_lambda !== null) throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Borrowed this can only be used as a receiver');
			if (!$is_receiver && $this->owner->parent->is_destructor()) throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Copying this during destruction is forbidden');
			if (!$is_receiver && $this->owner->parent->is_constructor() && !($parent instanceof ast_return_statement)) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Copying this during construction is deferred');
			}
			if (!$is_receiver && $record instanceof ast_record_declaration) {
				if ($record->kind === record_kind::class_type && $syntax->source()->flavor === flavor::php && !$this->owner->parent->is_constructor()) {
					$this->dependencies?->watch($this->symbols->entry($record->symbol_key()), $this->owner);
					$this->owner->owns_receiver = true;
					$this->dependencies?->owning_receiver($this->owner);
					$syntax->settle_owner($record->definition);
					return;
				}
				if ($record->kind !== record_kind::structure) throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Owning this values for classes are deferred');
				$record->definition->require_complete_value($syntax);
			}
			// Receiver facts depend on the current layout, including inherited types and access.
			$this->dependencies?->watch($this->symbols->entry($record->symbol_key()), $this->owner);
			$syntax->settle_receiver($record->definition);
			return;
		}
		if ($syntax instanceof ast_new_expression) {
			if ($syntax->target instanceof ast_called_type_reference) {
				$record = $this->called_record($syntax, 'Late-static construction');
				if ($record->kind !== record_kind::class_type) throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Late-static construction requires a class');
				$payload = $record->definition;
			} else {
				$payload = Type_Resolution::local($syntax->target, $this->symbols, $this->owner, $this->dependencies);
			}
			$availability = $syntax->root()->type_availability;
			$flavor = $syntax->source()->flavor;
			$source = $payload === null ? null : ($availability->process_channel_operation($payload, 'open', $flavor)
				?? $availability->mysqli_member($payload, $payload->name, $flavor, 'new'));
			if ($source !== null) {
				if ($syntax->named !== null || $syntax->unpacked) {
					throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Invalid runtime constructor arguments');
				}
				$call = new ast_archive_call($syntax->start, $syntax->end, $source->name(), null, $syntax->arguments);
				$call->attach($syntax);
				$this->runtime_call($call, $source);
				$syntax->settle_construction($payload, array_fill(0, count($syntax->arguments), value_conversion::identity));
				$syntax->settle_archive_factory($call);
				return;
			}
			$factory = $payload instanceof runtime_handle_type ? runtime_functions::resolve($syntax->source()->flavor->name . ':new:' . $payload->name) : null;
			if ($factory instanceof runtime_function) {
				$factory = $this->project_runtime_call($syntax, $factory);
				$syntax->settle_runtime_factory($factory);
				if ($syntax->named !== null || count($syntax->arguments) < $factory->required_parameters || count($syntax->arguments) > count($factory->parameters)) {
					throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Invalid runtime constructor arguments');
				}
				foreach ($syntax->arguments as $index => $argument) {
					$type = $factory->parameters[$index];
					$this->value($argument, destination: $type);
					if ($argument->type_def() !== $type) throw new diagnostic($argument->source(), $argument->byte_start(), 'Constructor requires ' . $type->name);
				}
				$syntax->settle_construction($payload, array_fill(0, count($syntax->arguments), value_conversion::identity));
				return;
			}
			if ($payload instanceof type_exception && !$payload->nullable) {
				if ($syntax->unpacked) throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Unpacking requires a variadic constructor');
				if ($syntax->named !== null) throw new diagnostic($syntax->source(), $syntax->byte_start(), ast_named_call::UNSUPPORTED_TARGET);
				$factory = $payload->factory;
				if (count($syntax->arguments) !== count($factory->parameters)) {
					throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Argument count mismatch for Exception constructor');
				}
				$message = $syntax->arguments[0];
				$this->value($message, $initializing);
				if ($message->type_def() !== $factory->parameters[0]) {
					throw new diagnostic($message->source(), $message->byte_start(), 'Exception constructor requires ' . $factory->parameters[0]->name);
				}
				$syntax->settle_construction($factory->return_type_def(), [value_conversion::identity]);
				return;
			}
			$record = Resolved_Value::declared_record($payload);
			if ($record === null || Resolved_Value::allows_absence($payload)) {
				throw new diagnostic($syntax->source(), $syntax->target->byte_start(), 'Shared construction requires a record: ' . $syntax->target->name);
			}
			$this->construction($syntax, $record->construction_type($destination?->result_protocol()?->payload_type ?? $destination), $initializing);
			return;
		}
		if ($syntax instanceof ast_nullsafe_member) {
			$member = $syntax->operand;
			$this->value($member, $initializing, use: $use->allows_void() ? $use : expression_use::value);
			$guarded = $syntax->guarded_member;
			$kind = $guarded instanceof ast_call_expression ? 'method call' : 'field read';
			$owner = $guarded->receiver->type_def();
			if (!($owner instanceof nullable_enum_type_definition) && !($owner instanceof shared_record_type_definition && !$owner->required)) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Nullsafe ' . $kind . ' requires an optional shared owner or nullable enum');
			}
			$payload = $member->type_def();
			for ($hop = $member; $hop !== $guarded->receiver; $hop = $hop->receiver) {
				if ($hop instanceof ast_index_expression && !self::checked_indexed_read($hop)) {
					throw new diagnostic($hop->source(), $hop->byte_start(), 'Nullsafe indexed read requires a typed vector or hash');
				}
				if ($hop instanceof ast_call_expression) $this->check_nullsafe_call($hop);
			}
			$result = $payload->return_behavior() === return_behavior::no_value || ($payload instanceof nullable_type_definition)
				|| ($member instanceof ast_field_expression && $payload instanceof stored_callable_source)
				? $payload : Type_Resolution::nullable_value($payload);
			if ($result === null) {
				$kind = $member instanceof ast_index_expression ? 'indexed element' : ($member instanceof ast_call_expression ? 'method result' : 'field type');
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'No optional representation for ' . $kind . ' ' . $payload->name);
			}
			$syntax->settle_result($result);
			$this->publish_input($member);
			return;
		}
		if ($syntax instanceof ast_field_expression) {
			$continue = $use->selects_destination() && ($syntax->receiver instanceof ast_field_expression
				|| ($syntax->receiver instanceof ast_condition_assignment && $syntax->receiver->operator === binary_operator::coalesce));
			$this->value($syntax->receiver, $initializing, use: $continue ? $use : expression_use::value);
			if ($syntax->is_dynamic_key() && $syntax->source()->flavor !== flavor::python) {
				$syntax->settle_field($syntax->receiver->type_def());
				return;
			}
			if (in_array($syntax->source()->flavor, [flavor::php, flavor::cpp], true)) $syntax->receiver->prepare_member_borrow();
			$type = $syntax->receiver->member_type();
			$guard = $syntax->parent;
			if ($type instanceof enum_type_definition && $syntax->receiver->member_borrow instanceof nullable_enum_type_definition
				&& $guard instanceof ast_nullsafe_member && $guard->guarded_member === $syntax) {
				$guard->enum_property = match ($syntax->field) {
					'name' => dependency_use::enum_name,
					'value' => dependency_use::enum_value,
					default => throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Unknown enum property ' . $type->name . '.' . $syntax->field),
				};
				$syntax->settle_field($this->enum_projection($type, $guard->enum_property)->return_type_def());
				return;
			}
			if (($source = $syntax->root()->type_availability->mysqli_member($type, $syntax->field, $syntax->source()->flavor, 'field')) !== null) {
				$call = new ast_archive_call($syntax->start, $syntax->end, $source->name(), token_kind::member, [], $syntax->receiver);
				$call->attach($syntax);
				$this->runtime_call($call, $source, $syntax->receiver);
				$syntax->settle_archive_read($call);
				return;
			}
			if ($type instanceof runtime_field_type) {
				$field = $type->runtime_field($syntax->field);
				if ($field === null || ($type instanceof runtime_handle_type && $syntax->source()->flavor !== flavor::php)) throw $syntax->unknown_field($type);
				$availability = $syntax->root()->type_availability;
				if ($field instanceof native_sequence_type && $availability->standard_collections) {
					$output = $availability->collection_fields[$type->name][$syntax->field] ?? throw $syntax->unknown_field($type);
					$syntax->settle_field($this->runtime_collection($field, $syntax), $output);
				} else $syntax->settle_field($field);
				return;
			}
			if ($type instanceof type_segment_range) {
				if ($syntax->field !== 'offset' && $syntax->field !== 'length') throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Unknown segment_range field: ' . $syntax->field);
				$syntax->settle_field(type_registry::integer());
				return;
			}
			$record = $type->receiver_record();
			if ($record === null) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Member reads are not supported in this slice for type ' . $type->name);
			}
			$type = $record;
			$field = $type->field($syntax->field);
			if ($field === null) {
				throw $syntax->unknown_field($type);
			}
			if ($field->is_private && $this->owner->parent->parent !== $field->parent) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Cannot access private field ' . $type->name . '::' . $syntax->field);
			}
			$context = $this->owner->parent->parent;
			if ($field->is_protected && !$field->parent->definition->permits_protected_access($context, $type, $this->access_watcher())) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Cannot access protected field ' . $syntax->field);
			}
			$field_type = $field->type_def();
			if ($field_type instanceof fixed_array_type) {
				$base = $syntax->receiver;
				while ($base instanceof ast_field_expression && $base->type_def() instanceof record_type_definition) $base = $base->receiver;
				if (!($base instanceof ast_name_expression && $base->local_binding() !== null
				&& Resolved_Value::declared_record($base->type_def()) !== null)) {
					throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Fixed-array field access requires a named record or shared owner');
				}
			}
			$syntax->settle_field($field_type instanceof class_union_type_definition ? ($field_type->receiver_view($syntax) ?? $field_type) : $field_type);
			$syntax->prepare_record_field($record);
			if (!(($syntax->parent instanceof ast_field_assignment) && $syntax->parent->target === $syntax)) {
				$this->constructor_initialization?->read($syntax, $field);
			}
			return;
		}
		if ($syntax instanceof ast_index_expression) {
			$continue = $use === expression_use::update && $syntax->receiver instanceof ast_condition_assignment
				&& $syntax->receiver->operator === binary_operator::coalesce
				&& ($syntax->parent instanceof ast_index_compound || $syntax->parent instanceof ast_condition_assignment)
				&& $syntax->parent->operator === binary_operator::coalesce;
			$this->value($syntax->receiver, $initializing, use: $continue ? $use : expression_use::value);
			$owner = self::indexed_field($syntax->receiver)?->record_field_root();
			if ($owner?->field_access === record_access::checked_unique && !$this->stable_operand($syntax->index)) {
				$this->with_unique_borrow($owner->receiver, $syntax, fn() => $this->prepare_index_read($syntax, $initializing, $use));
			} else $this->prepare_index_read($syntax, $initializing, $use);
			if (self::checked_indexed_read($syntax) && ($syntax->type_def()->has_scalar_storage_effects()
				|| Element_Provider::writable_product($syntax->type_def()))) $syntax->settle_stable_read();
			return;
		}
		if ($syntax instanceof ast_interpolated_string) {
			$string = type_registry::string();
			foreach ($syntax->parts as $part) {
				$value = $part instanceof ast_interpolation_expression ? $part->operand : $part;
				$this->value($value, $initializing);
				if ($part instanceof ast_interpolation_expression) {
					if ($value instanceof ast_index_expression && $value->index instanceof ast_string_expression) {
						$receiver = $value->receiver->type_def();
						$roles = Collection_Roles::mask($receiver);
						if (!$receiver instanceof literal_key_interpolation_type
							&& !(($roles & Generic_Capabilities::ELEMENT_ACCESS) && ($roles & Generic_Capabilities::MAP))) {
							throw new diagnostic($value->source(), $value->receiver->byte_start(), 'Keyed interpolation requires a hash or mixed row');
						}
					}
					if ($value instanceof ast_field_expression && $value->is_dynamic_key()) {
						throw new diagnostic($value->source(), $value->byte_start(), 'Field interpolation requires a declared record field');
					}
					$part->settle_operand();
				}
				if (!($part instanceof ast_interpolation_text)) {
					$part->settle_text($this->prepare_text_format($part, text_use::interpolation));
					$this->publish_input($value);
				}
			}
			$syntax->settle_string($string);
			return;
		}
		if ($syntax instanceof ast_cast_expression) {
			$written = $syntax->type_reference;
			$availability = $syntax->lexical_root()->type_availability;
			$opaque = $availability->installed_opaque_value($written->name);
			$inline_payload = $availability->installed_checked_inline_payload($written->name);
			$type = $opaque === null && $inline_payload === null ? Type_Resolution::resolve($written, watcher: $this->owner)
				: Type_Resolution::named($written, $this->symbols, $this->owner->scope->namespace, $this->owner, $this->dependencies);
			$this->value($syntax->operand, $initializing, destination: $type instanceof boxed_type_definition ? $type : null);
			if ($type === null) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Unsupported cast target: ' . $syntax->type_reference->spelling());
			}
			$this->require_inline_box_body($type, $syntax);
			$source = $syntax->operand->project_result_payload();
			if ($opaque !== null && ($type !== $opaque || $syntax->operand->checked_result?->payload_type !== $opaque
				|| !$opaque->supports_carrier_storage() || !$opaque->supports_value_copy())) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), "Cast to $opaque->name requires a checked result with the same opaque value");
			}
			if ($inline_payload !== null && ($type !== $inline_payload || $syntax->operand->checked_result?->projection !== value_projection::checked
				|| $syntax->operand->checked_result->payload_type !== $inline_payload)) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), "Cast to $inline_payload->name requires result<$inline_payload->name>");
			}
			$schema = $source instanceof native_sequence_reader_type ? $source->collection_element() : $source;
			if ($type->scalar_kind() === value_kind::string) {
				$syntax->settle_text_cast($type, $this->prepare_text_format($syntax->operand, text_use::explicit_cast));
			} elseif ($type instanceof inline_box_type_definition && inline_box_type_definition::has_private_packed_history()
				&& Collection_Roles::standard($source, Generic_Capabilities::POSITIONAL)
				&& ($list = self::structural_collection($source, $syntax)) !== null && $list->keys === null
				&& $type->exports_scalar($list->element)) {
				$this->watch_encode_schema($source);
				$syntax->settle_cast($type, value_conversion::export_list, [$source->name => $list]);
			} elseif ($type instanceof boxed_type_definition && $schema instanceof record_type_definition) {
				$seen = $path = $lists = [];
				$this->check_boxed_schema($schema, $type, $syntax, $seen, $path, $lists);
				$syntax->settle_cast($type, value_conversion::export_record, $lists);
			} else $syntax->settle_cast($type, $type->prepare_conversion($syntax->operand, conversion_context::explicit_cast),
				checked_inline_result: $inline_payload !== null);
			$this->requirements?->cast($syntax);
			$this->publish_input($syntax->operand, delivery: $type instanceof generic_parameter_type);
			return;
		}
		if ($syntax instanceof ast_unary_expression) {
			$this->value($syntax->operand, $initializing);
			$syntax->operand->project_result_payload();
			if ($syntax->operator === unary_operator::bit_not && $syntax->source()->flavor === flavor::python
				&& !type_registry::is_numeric_scalar($syntax->operand->type_def())) {
				throw new diagnostic($syntax->source(), $syntax->operand->byte_start(), 'Unsupported unary operand: Python bitwise operators require integer scalars');
			}
			$syntax->operand->type_def()->operator_operand($syntax->operand)->prepare_unary($syntax);
			$this->publish_input($syntax->operand);
			return;
		}
		if ($syntax instanceof ast_isset_expression) {
			$this->value($syntax->operand, $initializing);
			$type = $syntax->operand->type_def();
			$entry = $syntax->operand;
			if ($syntax->success_query) {
				if ($type->result_protocol() === null) throw new diagnostic($syntax->source(), $syntax->byte_start(), 'is_success requires a result');
				$syntax->settle_presence();
				$this->publish_input($syntax->operand);
				return;
			}
			if ($entry instanceof ast_index_expression && self::projected_probe_path($entry)) {
				$this->prepare_projection($entry);
				$syntax->settle_presence($entry);
				$this->publish_input($syntax->operand);
				return;
			}
			if ($entry instanceof ast_index_expression && $entry->collection_call?->name === 'has') {
				$syntax->settle_presence($entry);
				$this->publish_input($syntax->operand);
				return;
			}
			$type = $entry->project_result_payload();
			if ($entry instanceof ast_index_expression && $type instanceof stored_callable_source) $this->retain_member_place($entry);
			if ($syntax->source()->flavor === flavor::php && $entry instanceof ast_index_expression
				&& $entry->receiver->type_def() instanceof boxed_type_definition) {
				$syntax->settle_presence($entry);
				$this->publish_input($syntax->operand);
				return;
			}
			if ($syntax->source()->flavor === flavor::php && $entry instanceof ast_index_expression
				&& ($entry->receiver instanceof ast_field_expression
					|| ($entry->receiver instanceof ast_name_expression && $entry->receiver->local_binding() !== null))
				&& ($provider = $entry->receiver->type_def()) instanceof indexed_presence_type
				&& $provider->supports_indexed_presence()) {
				$syntax->settle_presence($entry);
				$this->publish_input($syntax->operand);
				return;
			}
			if ($syntax->source()->flavor === flavor::php && $entry instanceof ast_index_expression
				&& $entry->receiver->member_borrow !== null
				&& ($provider = $entry->receiver->member_type()) instanceof indexed_presence_type
				&& $provider instanceof conditional_index_store_type && $provider->supports_indexed_presence()) {
				$syntax->settle_presence($entry);
				$this->publish_input($syntax->operand);
				return;
			}
			if ($syntax->source()->flavor === flavor::php && $type->result_protocol() !== null) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Result payload does not support isset. Use is_success to test success');
			}
			if (!($type instanceof presence_test_type) && !($type instanceof enum_type_definition && !$entry instanceof ast_index_expression)) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'This isset slice requires a carrier or owned callable');
			}
			// A missing entry cannot be read as a value before checking the payload's presence.
			$probe = $entry instanceof ast_index_expression && $entry->receiver->member_borrow === null
				&& $entry->receiver->type_def() instanceof nested_index_storage_type
				&& ($type instanceof nullable_type_definition || $type instanceof stored_callable_source || Resolved_Value::is_strong_owner($type));
			$syntax->settle_presence($probe ? $entry : null);
			$this->publish_input($syntax->operand);
			return;
		}
		if ($syntax instanceof ast_probe_word) {
			if (!$syntax->lexical_root()->type_availability->buffer_operations)
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Runtime primitive requires trusted buffer access');
			if (isset(ast_probe_word::SPARSE[$syntax->op])) {
				$this->sparse_operation($syntax, $initializing);
				if ($this->requirements && !Generic_Routes::attempt(fn() => $this->requirements->probe_input($syntax), $this->generic_failure))
					$this->requirements = null;
				return;
			}
			$stride = 0;
			foreach ($syntax->args as $i => $x) {
				$this->value($x, $initializing);
				$type = $x->type_def();
				if ($syntax->op === '__runtime_weak_identity') {
					if ($syntax->lexical_root()->type_availability->source_collection !== 'weak_identity'
						|| !$type instanceof weak_record_type_definition || !$x instanceof ast_name_expression) {
						throw new diagnostic($x->source(), $x->byte_start(), 'Weak identity requires a private weak-key slot');
					}
				} elseif ($syntax->op === '__runtime_weak_alive' && $i === 0) {
					$root = $syntax->lexical_root();
					if ($root->type_availability->source_collection !== 'hash' || !Physical_Storage::compact_header($type)
						|| !$x instanceof ast_field_expression || $x->field !== 'values'
						|| !$x->receiver instanceof ast_this_expression) {
						throw new diagnostic($x->source(), $x->byte_start(), 'Weak liveness requires the compact hash value field');
					}
				} elseif ($syntax->op === '__runtime_group_masks' && $i === 0) {
					if (!Physical_Storage::compact_header($type)
						|| !($x instanceof ast_name_expression || ($x instanceof ast_field_expression && $x->receiver instanceof ast_this_expression))) {
						throw new diagnostic($x->source(), $x->byte_start(), 'Expected a stable compact runtime buffer');
					}
					$element = $type->element_type;
					if (!$element->integer_fits_int64()) {
						throw new diagnostic($x->source(), $x->byte_start(), 'Expected fixed-width integer storage');
					}
					$stride = Physical_Storage::integer_stride($element);
					if ($stride < 1 || 32 % $stride !== 0) {
						throw new diagnostic($x->source(), $x->byte_start(), 'Control group must contain complete slots');
					}
				} elseif (!$type->integer_fits_int64()) {
					throw new diagnostic($x->source(), $x->byte_start(), 'Expected an integer representable in a word');
				}
			}
			$syntax->settle_word($stride);
			if ($this->requirements && !Generic_Routes::attempt(fn() => $this->requirements->probe_input($syntax), $this->generic_failure))
				$this->requirements = null;
			return;
		}
		if ($syntax instanceof ast_key_hash) {
			$this->value($syntax->operand, $initializing);
			$key = $syntax->operand->type_def();
			if (!$key instanceof generic_parameter_type || !$key->has_hash_policy()) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Key hashing requires a HashKey binder');
			}
			Iteration_Observation::observe_key($syntax->operand);
			$syntax->settle_hash();
			if ($this->requirements && !Generic_Routes::attempt(fn() => $this->requirements->key_input($syntax), $this->generic_failure))
				$this->requirements = null;
			return;
		}
		if ($syntax instanceof ast_not_expression) {
			$this->value($syntax->operand, $initializing, use: expression_use::condition);
			$this->logical_operand($syntax->operand);
			$syntax->settle_not();
			$this->publish_input($syntax->operand);
			return;
		}
		if ($syntax instanceof ast_comparison_chain) {
			$syntax->suspends = false;
			foreach ($syntax->links as $link) {
				$this->value($link, $initializing);
				$this->publish_input($link);
				if ($link->type_def()->scalar_kind() !== value_kind::boolean) {
					throw new diagnostic($link->source(), $link->byte_start(), 'Comparison chain requires a boolean comparison');
				}
			}
			$syntax->settle_chain();
			return;
		}
		if ($syntax instanceof ast_binary_expression) {
			$this->binary($syntax, $initializing, $use);
			if ($this->requirements && !Generic_Routes::attempt(fn() => $this->requirements->binary($syntax), $this->generic_failure))
				$this->requirements = null;
			return;
		}
		if ($syntax instanceof ast_lambda_expression) {
			if ((!$allow_callback && !($destination instanceof stored_callable_source)) || ast_function_declaration::produces_iterator($this->owner->parent)) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Lambda requires an inferred local initializer or typed callback argument, or an owned callable destination');
			}
			$signature = $destination instanceof stored_callable_source ? $destination->invocation_signature() : $destination;
			$this->lambda($syntax, $signature instanceof callback_type_definition ? $signature : null);
			return;
		}
		if ($syntax instanceof ast_callable_reference) {
			if ($destination instanceof stored_callable_source || ($allow_callback && $destination instanceof callback_type_definition)) {
				$this->callback_reference($syntax, $destination instanceof stored_callable_source ? $destination->invocation_signature() : $destination);
				return;
			}
			throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Callable reference requires a typed callback argument');
		}
		if ($syntax instanceof ast_await_expression) {
			$expected = $this->prepare_await_context($syntax, $cooperative_argument, $use);
			$suspends = $this->owner->parent->is_async;
			if ($suspends) ++$this->suspension_count;
			$target = $this->async_producer($syntax->operand, $initializing,
				$suspends ? dependency_use::async_task : dependency_use::async_wait, $syntax);
			if ($expected !== null && $target->return_type_def() !== $expected) {
				throw self::unsupported_await($syntax);
			}
			if ($target->return_type_def()->return_behavior() === return_behavior::no_value && $destination?->return_behavior() !== return_behavior::no_value && !$use->allows_void()) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Void call cannot be used as a value');
			}
			$syntax->settle($suspends);
			return;
		}
		if ($syntax instanceof ast_call_expression) {
			$this->call($syntax, $initializing);
			if ($use->selects_destination() && $syntax->completion() === return_behavior::value && $syntax->reference_origin() !== null) {
				$syntax->select_access(expression_access::mutable_slot);
			}
			if (!$use->allows_void() && $syntax->completion() === return_behavior::no_value && $destination?->return_behavior() !== return_behavior::no_value) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Void call cannot be used as a value');
			}
			return;
		}
		if ($syntax instanceof ast_destructure_position) {
			$syntax->settle_integer($syntax->position);
			return;
		}
		if (($syntax instanceof ast_integer_expression) || ($syntax instanceof ast_float_expression)
			|| ($syntax instanceof ast_keyword_expression) || ($syntax instanceof ast_string_expression)) {
			type_registry::prepare_literal($syntax);
			return;
		}
		if ($syntax instanceof ast_name_expression) {
			if ($this->resolve_value_name($syntax, $initializing, $allow_callback || $destination instanceof stored_callable_source, $destination)) return;
			$name = $syntax->name;
			throw new diagnostic($syntax->source(), $syntax->byte_start(),
				$syntax->constant_only ? 'Unknown constant: ' . $name : 'Unknown or not-yet-initialized local/global: ' . $name,
				$syntax->byte_start(), $syntax->byte_end());
		}
		throw new \LogicException('Unhandled expression preparation');
	}

	/** Settle both operands and the selected execution before publishing requirements. */
	private function binary(ast_binary_expression $syntax, ?string $initializing, expression_use $use): void
	{
		if ($syntax->operator === binary_operator::coalesce && $use->selects_slot()) {
			$this->value($syntax->left, $initializing, use: $use);
			$this->prepare_lazy_operand($syntax, $initializing, $use);
			$entry = $syntax->left;
			$left = $entry->type_def();
			$payload = Resolved_Value::implicit_nullable_payload($left);
			if ($entry instanceof ast_index_expression && $entry->receiver->member_type() instanceof coalescing_index_read_type) {
				$entry->coalescing_lookup = $entry->receiver->member_type();
			} elseif ($entry instanceof ast_index_expression && (Collection_Roles::mask($entry->receiver->member_type()) & Generic_Capabilities::MAP)) {
				$this->prepare_projection($entry);
			} elseif ($payload === null && Resolved_Value::shared_payload($left) === null) {
				throw new diagnostic($entry->source(), $entry->byte_start(), 'Coalescing destination requires a nullable slot or a map entry');
			}
			$syntax->settle_binary($use->selects_destination() ? ($payload ?? $left) : $left);
			return;
		}
		$operand_use = $syntax->operator->logical() ? expression_use::condition : expression_use::value;
		if (!($syntax instanceof ast_continued_comparison)) $this->value($syntax->left, $initializing, use: $operand_use);
		if ($syntax instanceof ast_key_equivalence) {
			$this->value($syntax->right, $initializing);
			$key = $syntax->left->type_def();
			if (!$key instanceof generic_parameter_type || !$key->has_hash_policy() || $key !== $syntax->right->type_def()) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Key equivalence requires the same HashKey binder');
			}
			Iteration_Observation::observe_key($syntax->left, $syntax->right);
			Iteration_Observation::observe_key($syntax->right, $syntax->left);
			$syntax->settle_binary(type_registry::boolean(), $key);
			return;
		}
		// A lazy RHS is still checked; any reference-call invalidation conservatively survives the join.
		if ($syntax instanceof ast_key_comparison) {
			$this->expression_visits++;
			if (!$this->resolve_value_name($syntax->right, $initializing, false)) {
				if (!($syntax->left->receiver->type_def() instanceof boxed_type_definition)) {
					throw new diagnostic($syntax->right->source(), $syntax->right->byte_start(), 'Missing-key test requires mixed or dynamic');
				}
				$syntax->settle_key_test();
				return;
			}
		} elseif ($syntax->operator->lazy() || $syntax->operator === binary_operator::coalesce) {
			$this->prepare_lazy_operand($syntax, $initializing, $syntax->operator === binary_operator::coalesce ? $use : expression_use::condition);
		} else {
			$this->value($syntax->right, $initializing, use: $operand_use);
		}
		if (!$syntax->operator->lazy() && $syntax->operator !== binary_operator::coalesce
			&& ($syntax->left->completion() === return_behavior::no_continuation || $syntax->right->completion() === return_behavior::no_continuation)) {
			if ($syntax->left->completion() === return_behavior::no_value || $syntax->right->completion() === return_behavior::no_value) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'An eager binary operand cannot be void');
			}
			$syntax->settle_binary(return_behavior::discarded(false));
			return;
		}
		if ($syntax->operator->membership()) {
			$target = $syntax->right->type_def();
			$receiver = Type_Resolution::published_collection($target) ?? $target;
			if (!$receiver instanceof membership_type) throw new diagnostic($syntax->source(), $syntax->right->byte_start(), 'Receiver does not support Python membership');
			$error = $receiver->membership_error($syntax->left->type_def());
			if ($error !== null) throw new diagnostic($syntax->source(), $syntax->left->byte_start(), $error);
			$probe = null;
			if ($target !== $receiver && $receiver instanceof key_presence_type) {
				$probe = new ast_collection_call($syntax->start, $syntax->end, 'has', token_kind::member, [$syntax->left], $syntax->right);
				$probe->attach($syntax);
				$this->call($probe, $initializing);
			}
			$syntax->settle_membership($receiver, $probe);
			return;
		}
		if ($syntax->operator->logical()) {
			if ($syntax->operator === binary_operator::logical_xor
				&& ($syntax->left->type_def()->result_protocol() !== null || $syntax->right->type_def()->result_protocol() !== null)) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Logical xor requires an extracted result payload');
			}
			$this->logical_operand($syntax->left);
			$this->logical_operand($syntax->right);
			$syntax->settle_binary(type_registry::boolean());
			return;
		}
		// Logical operands already project their result in logical_operand. Membership uses the original slots.
		$left = $syntax->left->project_result_payload();
		$coalesce_use = $syntax->operator === binary_operator::coalesce && ($use === expression_use::discard || $use === expression_use::condition);
		$right = $coalesce_use || ($syntax->operator === binary_operator::coalesce && $syntax->right->completion() === return_behavior::no_continuation)
			? null : $syntax->right->project_result_payload();
		if ($syntax->operator === binary_operator::coalesce) {
			$entry = $syntax->left;
			$provider = $entry instanceof ast_index_expression && $syntax->source()->flavor === flavor::php
				? $entry->receiver->type_def() : null;
			$boxed = $provider instanceof boxed_type_definition;
			$lookup = $provider instanceof coalescing_index_read_type;
			if ($coalesce_use) {
				if ($lookup) $entry->coalescing_lookup = $provider;
				elseif (!$boxed && !prepared_map_lookup::immediate_for($syntax)
					&& !in_array(Resolved_Value::owner_mode($left), [value_storage_mode::shared, value_storage_mode::unique], true)
					&& Resolved_Value::implicit_nullable_payload($left) === null) {
					throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Coalescing requires a published nullable carrier or a shared class handle');
				}
				if ($use === expression_use::condition) {
					$left->prepare_condition($entry);
					if ($syntax->right->completion() === return_behavior::value) $syntax->right->project_result_payload()->prepare_condition($syntax->right);
				}
				$this->retain_member_place($entry);
				$syntax->settle_coalescing_use($use === expression_use::condition);
				return;
			}
			if ($boxed) {
				$fallback = $right === null ? value_conversion::identity
					: Semantic_Operations::conversion($provider, $syntax->right, conversion_context::typed_destination);
				$syntax->settle_binary($provider, right: $fallback);
				return;
			}
			if (Resolved_Value::owner_mode($left) === value_storage_mode::unique) {
				$result = $this->owner_selection($left, $right, $syntax->right, true);
				$syntax->settle_binary($result, left: $result->prepare_conversion($entry, conversion_context::typed_destination),
					right: $right === null ? value_conversion::identity : $result->prepare_conversion($syntax->right, conversion_context::typed_destination));
				return;
			}
			if ($syntax->source()->flavor === flavor::php && ($left->result_protocol() !== null || $right?->result_protocol() !== null)) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Coalescing requires a nullable payload. Use take for result recovery');
			}
			if ($left instanceof carrier_type_definition && ($result = $left->coalescing_result($right, $syntax->right)) !== null) {
				$this->retain_member_place($entry);
			} elseif (($lookup || ($entry instanceof ast_index_expression
				&& $entry->collection_call?->runtime_binding() instanceof prepared_map_lookup)) && Resolved_Value::shared_payload($left) !== null
				&& $right?->scalar_kind() === value_kind::null) {
				$result = $left->payload->shared;
			} elseif ($lookup || prepared_map_lookup::immediate_for($syntax)) {
				if ($right !== null && $right !== $left && !(Resolved_Value::shared_payload($left) !== null
					&& Resolved_Value::shared_payload($right) !== null && $right->payload === $left->payload && Resolved_Value::allows_absence($left))) {
					throw new diagnostic($syntax->right->source(), $syntax->right->byte_start(), 'Indexed coalescing fallback requires the entry value type');
				}
				$result = $left;
			} elseif (Resolved_Value::shared_payload($left) !== null && ($right === null || Resolved_Value::shared_payload($right) !== null)) {
				$result = $this->owner_selection($left, $right, $syntax->right, true);
			} else {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Coalescing requires a published nullable carrier or a shared class handle');
			}
			if ($lookup) $entry->coalescing_lookup = $provider;
			$syntax->settle_binary($result);
			return;
		}
		if (in_array($syntax->operator, [binary_operator::bit_and, binary_operator::bit_xor, binary_operator::bit_or], true)
			&& $syntax->source()->flavor === flavor::python
			&& !(type_registry::is_numeric_scalar($left) && type_registry::is_numeric_scalar($right))) {
			throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Unsupported binary operands: Python bitwise operators require integer scalars');
		}
		// A projected sentinel shorthand requires a payload domain disjoint from booleans.
		if (($syntax->operator === binary_operator::identical || $syntax->operator === binary_operator::not_identical)
			&& (($syntax->left->has_projected_sentinel() && $right->scalar_kind() === value_kind::boolean)
				|| ($syntax->right->has_projected_sentinel() && $left->scalar_kind() === value_kind::boolean))) {
			$carrier = $syntax->left->checked_result ?? $syntax->right->checked_result;
			if ($carrier->payload_type instanceof inline_box_type_definition) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Unsupported boxed binary operands or operator');
			}
			$syntax->settle_binary(type_registry::boolean(), $carrier);
			return;
		}
		// A Python owner identity test accepts any two shared views of an allocation.
		if (($syntax->operator === binary_operator::identical || $syntax->operator === binary_operator::not_identical)
			&& $syntax->source()->flavor === flavor::python && !($syntax instanceof ast_key_comparison)
			&& !($syntax->right instanceof ast_keyword_expression && $syntax->right->word === 'null')) {
			if (!($left instanceof shared_record_type_definition && $right instanceof shared_record_type_definition)) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Python identity requires two shared handles or a literal None on the right');
			}
			$syntax->settle_binary(type_registry::boolean(), $left, owner_comparison: owner_comparison::identity);
			return;
		}
		// A unique operand owns the diagnostic even when paired with a shared handle.
		if ($left instanceof strong_record_type_definition || $right instanceof strong_record_type_definition) {
			$owner = $left instanceof strong_record_type_definition && !$right instanceof unique_record_type_definition ? $left : $right;
			$owner->prepare_binary($syntax);
			return;
		}
		if ($syntax->operator === binary_operator::identical || $syntax->operator === binary_operator::not_identical) {
			$carrier = $left instanceof carrier_type_definition ? $left : $right;
			$literal = $carrier === $left ? $syntax->right : $syntax->left;
			if ($carrier instanceof carrier_type_definition
				&& $literal instanceof ast_keyword_expression && in_array($literal->word, ['true','false'], true)
				&& $carrier->sentinel_factory($literal->word) !== null
				&& $carrier->payload_type instanceof runtime_handle_type && $syntax->source()->flavor !== flavor::php) {
				$syntax->settle_binary(type_registry::boolean(), $carrier);
				return;
			}
			$carrier = $left->scalar_kind() === value_kind::null ? $right : ($right->scalar_kind() === value_kind::null ? $left : null);
			if (($carrier instanceof carrier_type_definition && $carrier->accepts_empty())
				|| ($carrier instanceof type_exception && $carrier->nullable)) {
				$comparison = Resolved_Value::ordinary_presence($carrier)
					? ($carrier === $left ? owner_comparison::left_presence : owner_comparison::right_presence)
					: null;
				$syntax->settle_binary(type_registry::boolean(), $carrier, owner_comparison: $comparison);
				return;
			}
			if ($syntax->source()->flavor === flavor::python && $syntax->right instanceof ast_keyword_expression && $left->scalar_kind() !== value_kind::null) {
				throw new diagnostic($syntax->source(), $syntax->left->byte_start(), 'Python None test requires a nullable value, shared handle or None');
			}
		}
		$carrier = $left instanceof carrier_type_definition ? $left : $right;
		if ($carrier instanceof carrier_type_definition) {
			$peer = $carrier === $left ? $right : $left;
			if ($syntax->source()->flavor === flavor::php && $peer->scalar_kind() === value_kind::null
				&& $carrier->has_error_alternative() && $carrier->payload_type instanceof boxed_type_definition
				&& in_array($syntax->operator, [binary_operator::identical, binary_operator::not_identical], true)) {
				$comparison = new prepared_peer_equality(binary_operator::identical, type_registry::boolean(),
					observation: result_observation::null_payload);
			} else $comparison = peer_equality_binding($left, $right, $syntax->source()->flavor, $syntax->operator);
			if ($comparison !== null) {
				if ($comparison->observation === result_observation::null_payload) {
					if ($comparison->operator !== binary_operator::identical) throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Use strict comparison to test for a null result payload');
				}
				if (!$comparison->admitted($syntax->source()->flavor)) {
					throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Unsupported binary operands or operator');
				}
				$syntax->settle_binary(type_registry::boolean(), $carrier, peer_equality: $comparison);
				return;
			}
		}
		$box = $left instanceof boxed_type_definition ? $left : $right;
		if ($box instanceof boxed_type_definition) {
			$box->prepare_binary($syntax);
			return;
		}
		$operand = $left->operator_operand($syntax->left);
		$right->operator_operand($syntax->right);
		$operand->prepare_binary($syntax);
		return;
	}

	/** Bind a case name or backing value and watch its declaring enum for edits. */
	private function enum_projection(enum_type_definition $type, dependency_use $operation): runtime_function
	{
		$this->dependencies?->watch($this->symbols->entry($type->declaration->symbol_key()), $this->owner, $type->helper_usage($operation));
		return $type->helper_function($operation);
	}

	/** Guarded calls use synchronous methods or a terminal indexed callable returning a value. */
	private function check_nullsafe_call(ast_call_expression $call): void
	{
		if ($call->qualifier === call_qualifier::stored_value) {
			$signature = $call->receiver->type_def()->signature;
			if ($signature->reference_origin !== null || $signature->result->return_behavior() === return_behavior::no_value) {
				throw new diagnostic($call->source(), $call->byte_start(), 'Nullsafe indexed invocation requires a callable returning by value');
			}
			return;
		}
		$method = $call->function_def();
		if (!($method instanceof ast_function_declaration) || !$method->has_receiver() || $method->returns_reference || $method->is_async) {
			throw new diagnostic($call->source(), $call->byte_start(), 'Nullsafe call requires a synchronous instance method without a reference return');
		}
	}

	/** Use a tested handle for a typed destination or a member missing from the declared view. */
	private function needs_guarded_view(ast_name_expression $read, shared_record_type_definition $declared,
		shared_record_type_definition $tested, ?type_definition $destination): bool
	{
		if ($destination instanceof shared_record_type_definition) {
			return $declared !== $destination && $tested->payload->derives_from($destination->payload)
				&& (!$declared->payload->derives_from($destination->payload) || ($destination->required && !$declared->required));
		}
		$use = $read->parent;
		if ($use instanceof ast_field_expression && $use->receiver === $read) {
			return $declared->payload->field($use->field) === null && $tested->payload->field($use->field) !== null;
		}
		if ($use instanceof ast_call_expression && $use->receiver === $read && !$use->expression_qualified()) {
			$separator = strrpos($use->name, '\\');
			$name = $separator === false ? $use->name : substr($use->name, $separator + 1);
			return $declared->payload->method_symbol($name, $this->symbols, $this->owner, $this->dependencies, $use) === null
				&& $tested->payload->method_symbol($name, $this->symbols, $this->owner, $this->dependencies, $use) !== null;
		}
		return false;
	}

	/** Watch each candidate symbol, including misses. Invalid bindings retain their own diagnostic. */
	private function resolve_value_name(ast_name_expression $syntax, ?string $initializing, bool $allow_callback, ?type_definition $destination = null): bool
	{
		$this->name_lookups++;
		$name = $syntax->name;
		if ($syntax->constant_only && str_starts_with($name, '__') && $syntax::class === ast_name_expression::class
			&& $syntax->source()->flavor === flavor::php && ($path = php_source_path::tryFrom(strtoupper($name))) !== null) {
			$syntax->settle_source_path($path);
			return true;
		}
		if ($syntax instanceof ast_ancestor_name || $syntax instanceof ast_called_type_name || $syntax instanceof ast_qualified_data) {
			$lookup = match (true) {
				$syntax instanceof ast_called_type_name => $this->called_record($syntax, 'Late-static access')->definition,
				$syntax instanceof ast_ancestor_name => $this->lexical_base($syntax, 'Ancestor access'),
				default => $this->static_qualifier($syntax->receiver, $initializing),
			};
			$this->bind_record_data($syntax, $lookup, $name, $lookup->name);
			return true;
		}
		if (!$syntax->constant_only && ($name === $initializing)) {
			throw new diagnostic($syntax->source(), $syntax->byte_start(),
				'Cannot read local during its initialization: ' . $name);
		}
		$binding = $syntax->constant_only ? null : $this->find_local($name);
		if ($binding !== null) {
			$this->require_take_ready($syntax, $binding);
			$this->require_storage_available($syntax, $binding);
			if ($syntax->parent instanceof ast_closure_capture && $syntax->parent->by_reference) {
				$this->take_borrowed[$binding->storage_id()] = true;
				unset($this->guards[$binding->storage_id()], $this->take_status[$binding->storage_id()]);
			}
			$type = $binding->type_def();
			if ($type instanceof lambda_type_definition && $type->has_borrow && $binding->initializer->borrows_selected_element()) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'A closure borrowing a foreach element requires direct local invocation');
			}
			if (!$allow_callback && ($type instanceof callback_type_definition || $type instanceof lambda_type_definition)) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Callable value can only be invoked or forwarded');
			}
			if ($syntax->parent instanceof ast_closure_capture) {
				$syntax->settle_local($binding, unknown: true);
				return true;
			}
			$id = $binding->storage_id();
			// A borrowed slot may observe writes through another name.
			$unknown = ($binding instanceof ast_closure_capture && $binding->by_reference)
				|| (($binding instanceof ast_parameter_declaration) && ($binding->mode !== passing_mode::value))
				|| (array_key_exists($id, $this->latest_writes) ? ($this->latest_writes[$id] === null) : $this->unknown_initializers);
			$write = $this->latest_writes[$id] ?? null;
			if ($type instanceof shared_record_type_definition && ($guard = $this->guards[$id] ?? null) instanceof ast_object_access_expression
				&& !isset($this->take_borrowed[$id]) && $this->needs_guarded_view($syntax, $type, $guard->target_type(), $destination)) {
				$syntax->settle_guard($guard, narrow: true);
				$this->guard_reads[$id] ??= $syntax->start;
				return true;
			}
			$view = $type instanceof intersection_type_definition
				? $type->receiver_view($syntax, $this->symbols, $this->owner, $this->dependencies) : null;
			if ($type instanceof class_union_type_definition) {
				$guard = $this->guards[$id] ?? null;
				if ($guard instanceof ast_object_access_expression) {
					$syntax->settle_guard($guard, narrow: true);
					return true;
				}
				$view = $guard?->target_type() ?? $type->receiver_view($syntax);
			}
			$syntax->settle_local($binding, $write, $unknown, $view);
			$proof = $this->guards[$id] ?? null;
			if ($proof !== null && !$proof instanceof narrowed_record_view && !isset($this->take_borrowed[$id])) {
				$syntax->prove_presence();
			}
			return true;
		}
		if ($syntax->parent instanceof ast_closure_capture) throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Capture requires an initialized local: ' . $name);
		if ($syntax instanceof ast_interpolation_name) {
			throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Unknown interpolation local or parameter: ' . $name);
		}
		$separator = strpos($name, '\\');
		if ($syntax->member_syntax && ($separator !== false)
			&& ($this->find_local(substr($name, 0, $separator)) !== null)) {
			throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Member reads are not supported in this slice');
		}
		if ($syntax->constant_only && ($case = Enum_Preparation::payload_case($syntax, $name, $this->symbols, $this->owner, $this->dependencies)) !== null) {
			if ($case->payloads) throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Enum case requires a payload: ' . $name);
			$syntax->settle_payload_case($case, $case->parent->definition);
			return true;
		}
		if (Enum_Preparation::reference($syntax, $this->symbols, $this->owner, $this->dependencies)) return true;
		$scope_separator = strrpos($name, '::');
		if ($scope_separator !== false && $this->bind_static_data($syntax, substr($name, 0, $scope_separator),
			substr($name, $scope_separator + 2))) return true;
		if (!$syntax->constant_only) {
			$key = 'var:' . Source_Names::resolve($name, $this->owner->scope->namespace);
			$symbol = $this->symbols->entry($key);
			if ($this->bind_literal($syntax, $symbol)) return true;
			if ($syntax->source()->flavor === flavor::php && str_contains($name, '::')) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Unknown static property: ' . $name);
			}
		}
		if ($syntax->constant_only || ($syntax->source()->flavor !== flavor::php)) {
			$symbol = $this->symbols->entry($syntax->lexical_root()->constant_key($name));
			if ($this->bind_literal($syntax, $symbol)) return true;
			// C++ and JS share the namespace separator with type-qualified members.
			if ($separator !== false && $syntax->source()->flavor !== flavor::php && ($last = strrpos($name, '\\')) > 0) {
				if ($this->bind_static_data($syntax, substr($name, 0, $last), substr($name, $last + 1))) return true;
			}
			$constant = $syntax->lexical_root()->type_availability->runtime_constant($syntax->lexical_root()->runtime_constant_key($name), $syntax->source()->flavor);
			if ($constant !== null) {
				$syntax->settle_runtime_constant($constant);
				return true;
			}
		}
		return false;
	}

	/**
	 * Bind exact stable storage. Report an interior borrow that needs protection through the call.
	 * @param int[] $writes Local storage IDs invalidated by the call.
	 */
	private function bind_reference(ast_expression $argument, type_definition $type, array &$writes /** list<uint32> */, bool $readonly = false,
		?ast_function_declaration $target = null, string $label = '', bool $scoped = false): bool
	{
		if (self::destination_selection($argument)) {
			if ($argument->completion() !== return_behavior::value) {
				throw new diagnostic($argument->source(), $argument->byte_start(), 'Reference selection requires a normally completing storage alternative');
			}
			$projected = false;
			foreach (self::destination_leaves($argument) as $leaf) {
				$projected = $this->bind_reference($leaf, $type, $writes, $readonly, $target, $label, $scoped) || $projected;
			}
			$argument->select_access($readonly ? expression_access::readonly_slot : expression_access::mutable_slot);
			return $projected;
		}
		if ($target && !$target->has_receiver() && $target->supports_scoped_borrow() && $target->variadic_slot() === null
			&& $this->bind_projection($argument, $type, $readonly)) return true;
		$storage = $argument instanceof ast_name_expression ? $argument->declaration() : $argument->reference_origin();
		if (!$readonly && ($storage instanceof ast_constant_declaration || $storage instanceof runtime_integer_constant)) {
			throw new diagnostic($argument->source(), $argument->byte_start(), $label . 'Constant cannot bind a mutable reference');
		}
		if (!($storage instanceof ast_local_binding)) {
			// A declared whole field has stable storage while its selected receiver lives.
			if ($argument instanceof ast_field_expression && ($scoped || $target?->supports_scoped_borrow())) {
				$receiver = $argument->receiver;
				if (($receiver instanceof ast_this_expression && $receiver->type_def() instanceof record_type_definition)
					|| ($receiver instanceof ast_name_expression && $receiver->local_binding() !== null
						&& ($receiver->type_def() instanceof shared_record_type_definition
							|| ($readonly && $scoped && $type instanceof buffer_type_definition && $receiver->type_def() instanceof record_type_definition)))) {
					$field = Readonly_Access::field($argument);
					if ($field->type_def() !== $type || $field->storage_type() !== $type) {
						throw new diagnostic($argument->source(), $argument->byte_start(), 'Reference argument requires exact storage type ' . $type->diagnostic_name());
					}
					if (!$readonly) Readonly_Access::write($argument);
					$argument->select_access($readonly ? expression_access::readonly_slot : expression_access::mutable_slot);
					$argument->prepare_call_borrow();
					return false;
				}
			}
			throw new diagnostic($argument->source(), $argument->byte_start(),
				($label === '' ? 'Reference argument requires stable variable storage: a named local or parameter'
				: $label . 'requires a writable ' . $type->name . ' variable (named local or parameter), received ' . $argument->type_def()->name));
		}
		if (ast_writable_element::origin($storage) !== null && ($target === null
			|| $target->parent instanceof ast_method_owner || $target->is_async || $target->returns_reference)) {
			throw new diagnostic($argument->source(), $argument->byte_start(), $label . 'Writable foreach element cannot bind a reference parameter');
		}
		if (!$storage->type_def()->matches($type)) {
			throw new diagnostic($argument->source(), $argument->byte_start(), ($label === '' ? 'Reference argument requires exact storage type ' . $type->diagnostic_name() : $label . 'requires writable ' . $type->diagnostic_name() . ' storage')
				. ', received ' . $storage->type_def()->diagnostic_name());
		}
		if (!$readonly) {
			Readonly_Access::require_writable($argument, $storage);
			$writes[] = $storage->storage_id();
		}
		if ($argument->access === expression_access::detached && $argument->reference_origin() === $storage) {
			$argument->select_access($readonly ? expression_access::readonly_slot : expression_access::mutable_slot);
		}
		return false;
	}

	/** Match canonical publications first, then project the chosen contract to the installed owners. */
	private function callback_binding(regex_callback_overloads $group, ast_expression $site, ?type_definition $row,
		?type_definition $subject = null, ?type_definition $pattern = null): regex_callback_function|Collection_IO
	{
		$compact = isset($site->root()->type_availability->callback_groups[$group->name]);
		if ($compact) {
			if ($row) $row = Type_Resolution::published_collection($row) ?? $row;
			if ($subject) $subject = Type_Resolution::published_collection($subject) ?? $subject;
			if ($pattern) $pattern = Type_Resolution::published_collection($pattern) ?? $pattern;
		}
		$binding = $group->binding($row, $site, $subject, $pattern);
		return $compact ? $this->installed_renderer($binding, $site) : $binding;
	}

	private function installed_renderer(regex_callback_function $binding, ast_node $site): Collection_IO
	{
		return Collection_IO::renderer($binding, fn($type, $element = null) => $this->runtime_collection($type, $site, $element));
	}

	/** Supply mixed context to an unannotated lambda and resolve a declared capture row once. */
	private function regex_callable(regex_callback_overloads $group, ast_expression $value): regex_callback_function|Collection_IO
	{
		if ($value instanceof ast_lambda_expression) {
			$annotation = $value->parameters[0]->type_reference ?? null;
			$row = $annotation === null ? type_mixed::instance()
				: Type_Resolution::signature($annotation, $this->symbols, $this->owner->parent, $this->dependencies, watcher: $this->owner);
			$binding = $this->callback_binding($group, $value, $row);
			$this->value($value, destination: $binding->callback);
			return $binding;
		}
		if ($value instanceof ast_callable_reference) $this->callback_reference($value, null);
		else $this->value($value);
		$type = $value->type_def();
		$signature = $type instanceof callable_signature_source ? $type->invocation_signature() : null;
		return $this->callback_binding($group, $value, $signature instanceof callback_type_definition ? ($signature->inputs[0] ?? null) : null);
	}

	/** Select the table from its declared type or the first literal entry, preserving entry preparation order. */
	private function regex_callback_binding(regex_callback_overloads $group, ast_expression $value): regex_callback_function|Collection_IO
	{
		if (!$group->table) return $this->regex_callable($group, $value);
		if ($value instanceof ast_keyed_collection_expression) {
			$binding = null;
			foreach ($value->entries as $entry) {
				$this->value($entry->key);
				if ($binding === null) $binding = $this->regex_callable($group, $entry->value);
				else $this->value($entry->value, destination: $binding->callback);
				$table = $binding->parameters[0];
				if ($table instanceof record_type_definition) {
					self::standard_literal($value, $table, function ($operand, $type) use ($entry) {
						if ($operand !== $entry->key && $operand !== $entry->value) $this->value($operand, destination: $type);
					}, $this->symbols, $this->owner, $this->dependencies);
					return $binding;
				}
				$table->prepare_key($entry->key);
				$entry->conversion = $binding->callback->prepare_conversion($entry->value, conversion_context::typed_destination);
			}
			$value->settle_collection($binding->parameters[0]);
			return $binding;
		}
		$context = $value instanceof ast_collection_expression ? $this->callback_binding($group, $value, type_mixed::instance())->parameters[0] : null;
		$this->value($value, destination: $context);
		$table = $value->type_def();
		$arguments = $table instanceof record_type_definition ? $table->standard_arguments() : $table;
		$callback = $arguments instanceof standard_collection_arguments && $arguments->collection_key() !== null
			? $arguments->collection_element() : null;
		return $this->callback_binding($group, $value, $callback instanceof stored_callable_source ? ($callback->invocation_signature()->inputs[0] ?? null) : null);
	}

	/** Resolve a typed literal from its first entry and prepare every entry once. */
	private function installed_regex_callback_table(ast_expression $argument): ?library_collection
	{
		$availability = $argument->root()->type_availability;
		$boxed = $availability->publishes_regex_callback_table(Library_Regex_Callback::BOXED)
			? Library_Regex_Callback::placeholder(Library_Regex_Callback::BOXED) : null;
		if (!$argument instanceof ast_keyed_collection_expression) {
			$context = $boxed !== null && $argument instanceof ast_collection_expression && !$argument->elements
				? $this->runtime_collection(library_collection::regex_callback_table($boxed), $argument) : null;
			$this->value($argument, destination: $context);
			return library_collection::authored($argument->type_def());
		}
		$first = $argument->entries[0];
		$this->value($first->key, destination: type_registry::string());
		$value = $first->value;
		$prepared = !$value instanceof ast_lambda_expression;
		if ($prepared) {
			if ($value instanceof ast_callable_reference) $this->callback_reference($value, null);
			else $this->value($value);
			$type = $value->type_def();
			$signature = $type instanceof callable_signature_source ? $type->invocation_signature() : null;
			$callback = $signature instanceof callback_type_definition ? callable_signature_index::element($signature) : null;
		} else {
			$annotation = $value->parameters[0]->type_reference ?? null;
			$row = $annotation === null ? null : Type_Resolution::signature($annotation, $this->symbols, $this->owner->parent,
				$this->dependencies, watcher: $this->owner);
			$callback = $row === null ? ($annotation === null ? $boxed : null) : Library_Regex_Callback::type($row);
		}
		$table = $callback === null ? null : Library_Regex_Callback::authored_table($callback);
		$identity = $table === null ? null : Library_Regex_Callback::table_identity($table->name);
		if ($table === null || ($identity === Library_Regex_Callback::BOXED && $boxed === null)) return null;
		$record = $this->runtime_collection($table, $argument);
		$this->prepare_regex_table_literal($argument, $record, $first->key, $prepared ? $first->value : null);
		return $table;
	}

	/** Keep the same owned capture preparation for contextual and declared regex tables. */
	private function prepare_regex_table_literal(ast_keyed_collection_expression $argument, record_type_definition $record,
		?ast_expression $key = null, ?ast_expression $value = null, ?string $initializing = null): void
	{
		self::standard_literal($argument, $record, function ($operand, $type) use ($key, $value, $initializing) {
			if ($operand !== $key && $operand !== $value) {
				$this->collection_element($operand, $type, $initializing);
				self::prepare_owned_regex_captures($operand, $type);
			}
		}, $this->symbols, $this->owner, $this->dependencies);
	}

	/** A callee can replace the slot only after its arguments are evaluated. @param int[] $writes */
	private function invalidate_references(ast_expression $call, array $writes /** list<uint32> */): void
	{
		foreach ($writes as $id) {
			$this->require_unselected_unique_slot($id);
			if (isset($this->iterated_collections[$id])) throw new diagnostic($call->source(), $call->byte_start(), 'Call may mutate the collection during writable foreach');
			$read = $this->guard_reads[$id] ?? null;
			if ($read !== null && ($read < $call->start || $read >= $call->end)) {
				throw new diagnostic($call->source(), $call->byte_start(), 'Separate guarded argument use and mutable reference access into different expressions');
			}
			unset($this->guards[$id], $this->take_status[$id]);
			$this->latest_writes[$id] = null;
		}
	}

	/** Resolve a literal from its key or list shape before choosing an ordered rewrite overload. @param array<class-string,type_definition> $rule_types */
	private function rewrite_input(array $rule_types /** array<class-string,type_definition> */, ast_expression $argument, bool $typed, bool $compact = false): type_definition
	{
		if ($argument instanceof ast_keyed_collection_expression) {
			$key = $argument->entries[0]->key;
			$this->value($key);
			$hash = Type_Resolution::collection('hash', type_registry::string(), $key->type_def());
			if ($hash === null || !isset($rule_types[$hash::class])) {
				throw new diagnostic($key->source(), $key->byte_start(), 'Rewrite rule keys must be int or string');
			}
			$this->literal($argument, $compact ? $this->runtime_collection($hash, $argument) : $hash, null, $key);
		} else {
			$context = $argument instanceof ast_collection_expression ? array_find($rule_types, static fn(type_definition $candidate) => $candidate instanceof native_sequence_type)
				: ($typed ? type_registry::string() : null);
			if ($compact && $context instanceof native_sequence_type) $context = $this->runtime_collection($context, $argument);
			$this->value($argument, destination: $context);
		}
		$type = $typed ? $argument->value_type() : $argument->type_def();
		if ($compact && ($published = Type_Resolution::published_collection($type)) !== null && isset($rule_types[$published::class])) return $type;
		return $rule_types[$type::class] ?? type_registry::string();
	}

	/** Resolve a rule literal to the same canonical storage as a declared collection.
	 * @param array<string,library_function> $readers Verified exports keyed by collection identity. */
	private function ordered_regex_rule_operand(ast_expression $operand, standard_collection_arguments $list,
		array $readers /** array<string,library_function> */): type_definition
	{
		$text = $list->collection_element();
		if ($operand instanceof ast_keyed_collection_expression) {
			$first = $operand->entries[0]->key;
			$this->value($first);
			$key = $first->type_def();
			$reader = array_find($readers, static function (library_function $candidate) use ($key): bool {
				$required = $candidate->parameters[0]->collection_key();
				return $key === $required || ($key->signed_word_scalar() && $required->signed_word_scalar());
			});
			if (!$reader) throw new diagnostic($first->source(), $first->byte_start(), 'Rewrite rule keys must be int or string');
			$this->literal($operand, $this->runtime_collection($reader->parameters[0], $operand), null, $first);
		} else {
			$context = $operand instanceof ast_collection_expression ? $this->runtime_collection($list, $operand) : $text;
			$this->value($operand, destination: $context);
		}
		$type = $operand->value_type();
		$collection = library_collection::authored($type);
		return $collection !== null && ($collection === $list || isset($readers[$collection->name])) ? $type : $text;
	}

	/**
	 * Prepare typed rule operands and select the installed writer for their normalized shape.
	 * @param ast_expression[] $operands Operands in written order.
	 * @param int[]|null $slots Formal argument slots for named operands.
	 * @param array{array<string,library_function>,array<string,library_function>} $exports Writers by replacement form and readers by collection type.
	 * @return array{?library_function,?array<int,runtime_function>,array<int,type_definition>,array<int,true>} Selected writer, projected readers, prepared operand types and visited operand positions.
	 */
	private function ordered_regex_rule_call(ast_call_expression $call, array $operands, ?array $slots, array $exports): array
	{
		[$writers, $readers] = $exports;
		$text = type_registry::string();
		$types = $prepared = $projections = [];
		foreach ($operands as $index => $operand) {
			$slot = $slots[$index] ?? $index;
			if ($slot >= 2) continue;
			$type = $this->ordered_regex_rule_operand($operand, $writers['list']->parameters[0], $readers);
			$types[$slot] = $type;
			$prepared[$index] = true;
			$collection = library_collection::authored($type);
			if ($collection !== null && isset($readers[$collection->name])) {
				$projections[$slot] = $this->project_runtime_call($call, $readers[$collection->name]);
			}
		}
		if ($types[0] === $text) {
			if ($types[1] !== $text) {
				throw new diagnostic($call->source(), $call->byte_start(), 'A replacement collection requires a pattern collection');
			}
			return [null, null, [], $prepared];
		}
		return [$writers[$types[1] === $text ? 'literal' : 'list'], $projections, $types, $prepared];
	}

	/** Resolve only the selected declaration in this source generation. */
	private function runtime_collection(standard_collection_arguments $type, ast_node $site, ?type_definition $element = null): record_type_definition
	{
		$family = $type->collection_family();
		$key = $type->collection_key();
		$element ??= $type->collection_element();
		if ($element instanceof standard_collection_arguments) {
			$element = $this->runtime_collection($element, $site);
		} elseif (($row = Library_Regex_Callback::archive_row($element)) !== null) {
			$element = Library_Regex_Callback::type($this->runtime_collection($row, $site));
		}
		return Type_Resolution::standard_collection($family, $element, $key, $site, $this->symbols, $this->owner, $this->dependencies);
	}

	/** Resolve a published runtime signature against the active SDK before binding its storage. */
	private function project_runtime_call(ast_call_expression|ast_new_expression $site, runtime_function $runtime): runtime_function
	{
		$availability = $site->root()->type_availability;
		if (!$availability->allows_call($runtime)) {
			$name = $site instanceof ast_call_expression ? $site->name : $runtime->name();
			throw new diagnostic($site->source(), $site->byte_start(), $availability->unavailable_call($name, $runtime));
		}
		if ($runtime instanceof library_function) {
			return $runtime->needs_collections() ? $runtime->with_collections(fn($type) => $this->runtime_collection($type, $site)) : $runtime;
		}
		if ($runtime instanceof regex_callback_function && isset($availability->callback_groups[$runtime->name()])) {
			return $this->installed_renderer($runtime, $site);
		}
		if ($runtime->service_name === 'filesystem-scan-bridge' && ($runtime->parameters[0] ?? null) instanceof library_collection) {
			$inputs = $runtime->parameters;
			$inputs[0] = $this->runtime_collection($inputs[0], $site);
			return $runtime->with_inputs($inputs, '');
		}
		if (!$availability->collection_io) return $runtime;
		$arity = $site instanceof ast_call_expression ? count($site->runtime_operands($runtime)) : count($site->arguments);
		$symbol = $availability->collection_io[$runtime->role_key()][$arity] ?? null;
		if ($symbol === null) return $runtime;
		return $this->bind_collection_io($site, $runtime, $symbol);
	}

	/** Project each parameter and payload independently. A list input may produce a keyed map. */
	private function bind_collection_io(ast_node $site, runtime_function $runtime, string $symbol): Collection_IO
	{
		return new Collection_IO($runtime, fn($type) => $this->runtime_collection($type, $site), $symbol);
	}

	/** Validate supplied runtime arguments against their generated signature. */
	private function runtime_call(ast_call_expression $call, published_runtime_call $runtime, ?ast_expression $prepared = null): void
	{
		if ($call->unpacked ?? false) throw new diagnostic($call->source(), $call->byte_start(), 'Unpacking requires a variadic target');
		$availability = $call->root()->type_availability;
		if ($runtime instanceof runtime_function) $runtime = $this->project_runtime_call($call, $runtime);
		if ($runtime instanceof mysqli_id_slice_binding) {
			$parameters = $runtime->parameters;
			$parameters[1] = $this->runtime_collection($parameters[1], $call);
			$runtime = $runtime->with_inputs($parameters, $runtime->header);
		}
		if ($runtime instanceof json_decoder_contract) $runtime = $this->record_decoder($call, $runtime);
		if ($runtime instanceof runtime_function && $runtime->retained_slot_types !== []) {
			if ($this->enclosing_lambda !== null || $this->owner->parent->is_async || ast_function_declaration::produces_iterator($this->owner->parent)) {
				throw new diagnostic($call->source(), $call->byte_start(), 'Bound parameter frame lifetime is unproven');
			}
			$tail = array_slice($call->arguments, count($runtime->parameters) - 1);
			if ($tail === []) throw new diagnostic($call->source(), $call->byte_start(), $runtime->name() . ' requires at least one retained slot');
			$params = $runtime->parameters;
			foreach ($tail as $slot) {
				$this->value($slot);
				if (!isset($runtime->retained_slot_types[$slot->type_def()::class])) throw new diagnostic($slot->source(), $slot->byte_start(), 'Unsupported retained slot type');
				$params[] = $slot->type_def();
			}
			($this->bound_slots ??= new Bound_Slots())->bind($call, $tail);
			$runtime = new borrowed_slot_function($runtime, $params);
		}
		$slots = null;
		if ($call instanceof ast_named_call) {
			$named_binding = $runtime instanceof runtime_archive_collection_overloads ? $runtime->named_binding : $runtime;
			if (!($named_binding instanceof runtime_function) || $named_binding->parameter_names === null || $call->receiver !== null) {
				throw new diagnostic($call->source(), $call->byte_start(), ast_named_call::UNSUPPORTED_TARGET);
			}
			$call->named->bind_slots($call, $named_binding);
			$slots = $call->named->slots;
		}
		$operands = $call->runtime_operands($runtime instanceof runtime_function ? $runtime : null);
		if ($runtime instanceof runtime_function && in_array($runtime->name(),
			['preg_match', 'preg_match_all', Library_Regex_Fixed_Order::SET, Library_Regex_Fixed_Order::PATTERN], true)) {
			$index = $slots === null ? 2 : array_search(2, $slots, true);
			$output = $index === false ? null : ($operands[$index] ?? null);
			// Select from the declared storage. Prepare the operand later in written order.
			$local = $output instanceof ast_name_expression && !$output->constant_only ? $this->find_local($output->name) : null;
			if ($local !== null) {
				$type = $local->type_def();
				$storage = library_collection::authored($type) ?? library_collection::authored_nullable_regex_row($type)
					?? ($type instanceof inline_box_type_definition ? $type : null);
				if ($storage !== null) $runtime = $availability->preg_output_variant($runtime, $storage) ?? $runtime;
			}
		}
		$prepared_php_callback = null;
		if ($runtime instanceof runtime_function && $availability->is_php_regex_callback($runtime)
			&& count($operands) >= 3 && count($operands) <= 6) {
			$subject = $operands[$slots === null ? 2 : array_search(2, $slots, true)];
			$callback = $operands[$slots === null ? 1 : array_search(1, $slots, true)];
			$callback_identity = null;
			if ($callback instanceof ast_lambda_expression) {
				$annotation = $callback->parameters[0]->type_reference ?? null;
				if ($annotation === null) {
					if (!$availability->has_php_regex_callback_row(Library_Regex_Callback::BOXED)) {
						throw new diagnostic($callback->source(), $callback->byte_start(), 'Mixed regex callback rows are unavailable');
					}
					$callback_identity = Library_Regex_Callback::BOXED;
				} else {
					$row = Type_Resolution::signature($annotation, $this->symbols, $this->owner->parent, $this->dependencies, watcher: $this->owner);
					$callback_identity = Library_Regex_Callback::row_identity($row);
				}
			} else {
				if ($callback instanceof ast_callable_reference) $this->callback_reference($callback, null);
				else $this->value($callback);
				$prepared_php_callback = $callback;
				$type = $callback->type_def();
				$signature = $type instanceof callable_signature_source ? $type->invocation_signature() : null;
				if ($signature instanceof callback_type_definition) $callback_identity = Library_Regex_Callback::signature_identity($signature);
			}
			$callback_identity ??= Library_Regex_Callback::NUMBERED;
			if (!$availability->has_php_regex_callback_row($callback_identity)) {
				throw new diagnostic($callback->source(), $callback->byte_start(), 'Unsupported capture row for preg_replace_callback');
			}
			$context = $subject instanceof ast_collection_expression && !$subject instanceof ast_keyed_collection_expression
				? $this->runtime_collection(library_collection::for_identity('vector<string>'), $subject) : null;
			$this->value($subject, destination: $context);
			$prepared = $subject;
			$runtime = $availability->php_regex_callback_subject($subject->type_def(), $callback_identity)
				?? throw new diagnostic($subject->source(), $subject->byte_start(), 'Unsupported subject type for preg_replace_callback');
		}
		if ($runtime instanceof runtime_function && $runtime->name() === 'preg_replace_callback_array'
			&& count($operands) >= 2 && count($operands) <= 5) {
			$table = $operands[$slots === null ? 0 : array_search(0, $slots, true)];
			$subject = $operands[$slots === null ? 1 : array_search(1, $slots, true)];
			$collection = $this->installed_regex_callback_table($table);
			$identity = $collection === null ? null : Library_Regex_Callback::table_identity($collection->name);
			if ($identity === null) throw new diagnostic($table->source(), $table->byte_start(), 'Unsupported typed regex callback table');
			$prepared_php_callback = $table;
			$context = $subject instanceof ast_collection_expression && !$subject instanceof ast_keyed_collection_expression
				? $this->runtime_collection(library_collection::for_identity('vector<string>'), $subject) : null;
			$this->value($subject, destination: $context);
			$prepared = $subject;
			$runtime = $availability->php_regex_callback_subject($subject->type_def(), $identity, true)
				?? throw new diagnostic($subject->source(), $subject->byte_start(), 'Unsupported subject type for preg_replace_callback_array');
		}
		$prepared ??= $call->receiver;
		$php = $call->source()->flavor === flavor::php;
		$rule_group = $runtime instanceof rewrite_rule_overloads ? $runtime : null;
		$callback_group = $runtime instanceof regex_callback_overloads ? $runtime : null;
		if ($callback_group !== null) {
			$prepared = $operands[$runtime->argument_index] ?? throw new diagnostic($call->source(), $call->byte_start(), 'Argument count mismatch for function: ' . $call->name);
			$runtime = $this->regex_callback_binding($runtime, $prepared);
		}
		if ($runtime instanceof dump_contract) {
			if (count($operands) !== 1) throw new diagnostic($call->source(), $call->byte_start(), 'var_dump requires one value');
			$arg = $operands[0];
			$this->value($arg, destination: $arg instanceof ast_collection_expression ? $runtime->list_context : null);
			$type = $arg->type_def();
			$checked = $type->result_protocol()?->has_error_alternative();
			$direct = $runtime->portable && !$checked;
			$payload = $checked ? $type->payload_type : $type;
			$seen = $collections = [];
			$recursive = false;
			$this->require_encoding($payload, $arg, $seen, $collections, active: $direct ? [] : null, recursive: $recursive);
			$call->settle_runtime(new dump_function($type, $collections, $recursive));
			return;
		}
		if ($runtime instanceof php_kind_predicate) {
			if (count($operands) !== 1) throw new diagnostic($call->source(), $call->byte_start(), 'Argument count mismatch for function: ' . $call->name);
			$arg = $operands[0];
			$this->value($arg, destination: $arg instanceof ast_collection_expression ? type_mixed::instance() : null);
			$type = $arg->type_def();
			$possible = kind_support::expression($arg);
			if (!$possible) {
				throw new diagnostic($arg->source(), $arg->byte_start(), $call->name . ' requires a type with a PHP kind; received ' . $type->diagnostic_name());
			}
			$answer = match (kind_support::query($possible, $runtime->kind->value)) {
				kind_support::guaranteed => true,
				kind_support::unsupported => false,
				kind_support::runtime_checked => null,
			};
			$call->settle_runtime(new prepared_kind_predicate($call->name, $type, $runtime->kind, $answer));
			return;
		}
		$overloaded = $runtime instanceof runtime_overloads;
		if ($overloaded) {
			$arity = count($operands);
			$variants = $runtime->by_arity[$arity] ?? null;
			if ($variants === null) {
				$runtime = $runtime->fixed[$arity] ?? throw new diagnostic($call->source(), $call->byte_start(), 'Argument count mismatch for function: ' . $call->name);
			} else {
				$selection_index = $runtime->argument_index;
				$selector_operand = $slots === null ? $selection_index : array_search($selection_index, $slots, true);
				if ($selector_operand === false) {
					throw new diagnostic($call->source(), $call->byte_start(), 'Missing required argument for function: ' . $call->name);
				}
				$selected = $operands[$selector_operand];
				$unsupported = ($selection_index === 0 ? 'Unsupported first argument type for ' : 'Unsupported argument type for ') . $call->name;
				if ($runtime instanceof runtime_archive_collection_overloads
					&& (($selected instanceof ast_keyed_collection_expression && !$runtime->list_context instanceof inline_box_type_definition)
						|| ($runtime->list_context === null && $selected instanceof ast_collection_expression))) {
					throw new diagnostic($selected->source(), $selected->byte_start(), $unsupported);
				}
				if ($selected !== $prepared) {
					$context = $selected instanceof ast_collection_literal ? $runtime->list_context : null;
					if ($context instanceof library_collection) {
						$context = $this->runtime_collection($context, $call);
					} elseif ($availability->collection_io && $context instanceof native_index_storage_type
						&& isset($variants[$context::class]) && Collection_IO::published($variants[$context::class], $availability, $arity)) {
						$context = $this->runtime_collection($context, $call);
					}
					$this->value($selected, destination: $context);
					$prepared = $selected;
				}
				$selector = $runtime->selector_type($selected->type_def(), $variants, $call->source()->flavor);
				$binding = $availability->collection_io && $selector instanceof record_type_definition
					? Collection_IO::select($selector, $runtime, $arity, $availability) : null;
				$runtime = $binding ? (isset($availability->authored_aliases[$binding->role_key()][$arity]) ? $binding
					: $this->bind_collection_io($call, $binding, $availability->collection_io[$binding->role_key()][$arity]))
					: $runtime->variant($selector, $variants) ?? ($runtime instanceof json_encoder_overloads
					? $this->record_encoder($runtime, $selector, $selected) : null);
				if ($runtime === null) {
					throw new diagnostic($selected->source(), $selected->byte_start(), $unsupported);
				}
			}
		}
		elseif (count($operands) < $runtime->required_parameters || ($runtime->value_tail_types === [] && count($operands) > count($runtime->parameters))) {
			throw new diagnostic($call->source(), $call->byte_start(), 'Argument count mismatch for function: ' . $call->name);
		}
		// Check the generated value-call contract before settling the selected ordinary implementation.
		$source_binding = $runtime instanceof Collection_IO ? $runtime->binding : $runtime;
		$rule_alias = $rule_readers = null;
		$rule_inputs = $prepared_rule_operands = [];
		if (($callback_export = $availability->ordered_regex_callback_export($runtime)) !== null) {
			[$writer, $readers] = $callback_export;
			$index = $slots === null ? 0 : array_search(0, $slots, true);
			$pattern = $this->ordered_regex_rule_operand($operands[$index], $writer->parameters[0], $readers);
			$prepared_rule_operands[$index] = true;
			if ($pattern->scalar_kind() !== value_kind::string) {
				$rule_alias = $writer;
				$rule_inputs[0] = $pattern;
				$collection = library_collection::authored($pattern);
				if (isset($readers[$collection->name])) $rule_readers = [0 => $this->project_runtime_call($call, $readers[$collection->name])];
			}
		} elseif (($rule_exports = $availability->ordered_regex_rule_exports($runtime)) !== null) {
			[$rule_alias, $rule_readers, $rule_inputs, $prepared_rule_operands] =
				$this->ordered_regex_rule_call($call, $operands, $slots, $rule_exports);
		}
		$alias = $rule_alias ?? $availability->authored_export($runtime, count($operands));
		if ($alias !== null) {
			$target = $this->project_runtime_call($call, $alias);
			$sink = Authored_Roles::sink($runtime);
			$inputs = $sink ? [$runtime->parameters[0], ...$target->parameters] : $target->parameters;
			foreach ($rule_inputs as $slot => $type) $inputs[$slot] = $type;
			$runtime = $runtime->with_inputs($inputs, $runtime->header);
		}
		$writes = [];
		$tail_types = [];
		$conversions = [];
		$pattern_type = null;
		$labels = $runtime->php_argument_labels !== [] && $call->source()->flavor === flavor::php ? $runtime->php_argument_labels : [];
		foreach ($operands as $index => $argument) {
			$slot = $slots[$index] ?? $index;
			if ($callback_group !== null && $index === $callback_group->argument_index + 1) {
				$context = $argument instanceof ast_collection_expression ? $callback_group->list_context : null;
				if ($context && $runtime instanceof Collection_IO) $context = $this->runtime_collection($context, $argument);
				$this->value($argument, destination: $context);
				$subject = $argument->type_def();
				if ($php) $subject = carrier_operand_payload($subject) ?? $subject;
				$runtime = $this->callback_binding($callback_group, $argument, $runtime->callback->signature->inputs[0], $subject, $pattern_type);
				$prepared = $argument;
			}
			$tail_input = $slot >= count($runtime->parameters);
			if ($tail_input) {
				$this->value($argument);
				$type = $argument->type_def();
				if (!isset($runtime->value_tail_types[$type::class])
					|| ($runtime instanceof mysqli_id_slice_binding && $type->scalar_kind() === value_kind::null
						&& !$argument instanceof ast_keyword_expression)) {
					throw new diagnostic($argument->source(), $argument->byte_start(), 'Unsupported scalar argument for ' . $call->name);
				}
				$tail_types[] = $type;
			} else {
				$type = $runtime->parameters[$slot];
			}
			$typed = $php && $runtime->php_value_input($slot);
			$label = $labels === [] ? '' : $call->name . ' argument ' . ($slot + 1) . ' (' . $labels[$slot] . ') ';
			if ($slot === 0 && $callback_group !== null && $callback_group->pattern_inputs !== []) {
				$type = $pattern_type = $this->rewrite_input($callback_group->pattern_inputs, $argument, $typed, $runtime instanceof Collection_IO);
			}
			elseif ($rule_group !== null && $slot < 2) {
				$compact = isset($availability->rewrite_rules[$rule_group->rule_header]);
				$type = $this->rewrite_input($rule_group->rule_types, $argument, $typed, $compact);
				if ($type !== $runtime->parameters[$slot]) {
					if ($slot === 1 && $runtime->parameters[0]->scalar_kind() === value_kind::string) {
						throw new diagnostic($argument->source(), $argument->byte_start(), 'A replacement collection requires a pattern collection');
					}
					$parameters = $runtime->parameters;
					$parameters[$slot] = $type;
					if ($compact) {
						$binding = $runtime instanceof Collection_IO ? $runtime->binding : $runtime;
						$runtime = new Collection_IO($binding, fn($type) => $this->runtime_collection($type, $call),
							collection_abi::rule_writer($binding), $parameters);
					} else $runtime = $runtime->with_inputs($parameters, $rule_group->rule_header);
				}
			}
			elseif ($runtime instanceof runtime_byte_operation && $runtime->immediate() && $slot < count($operands) - 2) {
				$this->value($argument);
				$runtime = $runtime->bind_owner($slot, $argument);
				$type = $runtime->parameters[$slot];
				$borrows[] = $argument instanceof ast_field_expression ? $argument->receiver : $argument;
			}
			elseif ($runtime instanceof native_abi_function && $runtime->is_reference($slot)) {
				$this->value($argument);
				$runtime = $runtime->bind_output($argument);
				$type = $runtime->parameters[$slot];
				if ($argument instanceof ast_name_expression) $borrows[] = $argument;
			}
			elseif (!$tail_input && !isset($prepared_rule_operands[$index]) && $argument !== $prepared && $argument !== $prepared_php_callback && $argument !== $call->receiver && !($runtime instanceof borrowed_slot_function && $runtime->is_reference($index))) {
				$this->value($argument, allow_callback: $type instanceof callback_type_definition, destination: $labels === [] || $typed ? $type : null);
			}
			if ($runtime instanceof mysqli_id_slice_binding && $slot === $runtime->borrowed_local) {
				if (!$argument instanceof ast_name_expression || $argument->local_binding() === null) {
					throw new diagnostic($argument->source(), $argument->byte_start(), 'execute_id_slice requires a named vector<int> local or parameter');
				}
				$borrows[] = $argument;
			}
			if ($alias !== null && $runtime->required_module === 'runtime-regex' && $slot === 1
				&& in_array($runtime->name(), ['preg_replace_callback', 'regex_replace_callback'], true)
				&& $type instanceof stored_callable_source) {
				$lambda = $argument instanceof ast_lambda_expression ? $argument : self::lexical_regex_renderer($argument);
				if ($lambda !== null) self::prepare_regex_captures($lambda);
			}
			if ($argument === $call->receiver && $argument->member_borrow !== null && $type === $argument->member_type()) {
				if ($runtime->is_reference($slot)) Readonly_Access::write($argument, true);
				if (($alias !== null && in_array($runtime->required_module, ['runtime-process', 'runtime-mysqli'], true) && $runtime->receiver_method)
					|| $runtime instanceof mysqli_id_slice_binding
					|| ($runtime instanceof borrowed_slot_function && $runtime->binding instanceof mysqli_retained_binding)) {
					if ($conversions === []) $conversions = array_fill(0, count($operands), value_conversion::identity);
					$conversions[$index] = value_conversion::EXTRACT | value_conversion::identity;
				}
			}
			elseif ($index === 0 && $runtime->receiver_method && $call->receiver !== null) {
				// Receiver preparation already checked field visibility; expression temporaries own their lifetime.
				if ($runtime->is_reference(0)) Readonly_Access::write($argument, true);
				if ($runtime->is_reference(0) && $argument instanceof ast_name_expression) {
					$this->bind_reference($argument, $type, $writes);
				}
			}
			elseif ($runtime->is_reference($slot)) {
				$this->bind_reference($argument, $type, $writes, label: $label,
					scoped: $slot === 0 && $runtime->receiver_method && !$runtime->retains_receiver && $type instanceof text_builder_type);
			}
			elseif ($runtime instanceof library_function && $runtime->is_const_reference($slot)) {
				$this->bind_reference($argument, $type, $writes, readonly: true, scoped: true);
				if ($argument instanceof ast_name_expression) $borrows[] = $argument;
			}
			elseif ($runtime->is_const_reference($slot) && $type instanceof buffer_type_definition) {
				// A range borrows the owner, never an address into its possibly changing allocation.
				$this->bind_reference($argument, $type, $writes, readonly: true, scoped: true);
			}
			elseif ($runtime->is_const_reference($slot) && $type instanceof runtime_handle_type && $argument->type_def() === $type) {
				// An exact provider borrow does not create an independent handle.
				continue;
			}
			elseif ($typed) {
				$conversion = $this->value_argument($argument, $type, $label === '' ? $call->name . ' ' : $label);
				if ($conversion !== value_conversion::identity) {
					if ($conversions === []) $conversions = array_fill(0, count($operands), value_conversion::identity);
					$conversions[$index] = $conversion;
				}
			}
			elseif ($type instanceof stored_callable_source || $type instanceof callback_type_definition) {
				Semantic_Operations::conversion($type, $argument, conversion_context::typed_destination);
			}
			elseif ($argument->type_def() !== $type) {
				throw new diagnostic($argument->source(), $argument->byte_start(), ($label === '' ? $call->name . ' requires ' . $type->diagnostic_name()
					: $label . 'requires exact ' . $type->diagnostic_name() . ', received ' . $argument->type_def()->diagnostic_name()));
			}
		}
		if ($writes !== []) $this->invalidate_references($call, $writes);
		foreach ($borrows ?? [] as $borrow) $this->require_storage_available($borrow, $borrow->local_binding());
		if ($tail_types !== []) $runtime = $runtime->with_inputs([...$runtime->parameters, ...$tail_types], $runtime->header);
		if ($overloaded && !$availability->allows_overload($source_binding, count($operands))) {
			throw new diagnostic($call->source(), $call->byte_start(), $availability->unavailable_call($call->name, $runtime));
		}
		if (isset($sink)) {
			// Project only after the source declaration has checked every written argument.
			$this->project_runtime_call($call, $sink);
			$tail = array_slice($operands, 1);
			$format = new ast_collection_call($call->start, $call->end, $target->name(), null, $tail);
			$format->attach($call);
			$format->suspending_operands = $call->suspending_operands;
			$inputs = array_slice($conversions, 1);
			$format->settle_runtime($target, $inputs, self::stable_reads($format, $target, $tail, $inputs), true);
			$call->settle_runtime($sink, array_slice($conversions, 0, 1), formatted_input: $format);
			return;
		}
		if ($alias !== null) $runtime = $target;
		$call->settle_runtime($runtime, $conversions, self::stable_reads($call, $runtime, $operands, $conversions), $alias !== null,
			regex_rule_readers: $rule_readers);
		if ($runtime instanceof native_handle_operation) {
			$runtime->check($call, $this->owner->parent, $this->enclosing_lambda !== null);
			if ($this->handle_operation !== null) {
				throw new diagnostic($call->source(), $call->byte_start(), 'Duplicate native SDK handle operation in owner method');
			}
			$this->handle_operation = $runtime;
		}
		if ($runtime instanceof runtime_byte_operation) {
			if ($this->enclosing_lambda !== null) throw new diagnostic($call->source(), $call->byte_start(), 'Byte observation cannot escape through a closure');
			runtime_byte_operation::check($this->owner, $call);
		}
		if ($call->receiver !== null && ($runtime->receiver_method || $runtime->free_receiver)
			&& ($call->suspending_operands || $call->has_runtime_conversions() || $call->has_nonliteral_arguments())) {
			$this->retain_member_place($call->receiver);
		}
	}

	/** Resolve an explicit type and watch the schema used by the native reader. */
	private function record_decoder(ast_call_expression $call, json_decoder_contract $contract): runtime_function
	{
		if ($call->source()->flavor !== flavor::php) {
			$marker = $call->arguments[1] ?? null;
			$python_name = $call->source()->flavor === flavor::python && $marker instanceof ast_name_expression
				&& !$this->resolve_value_name($marker, null, false);
			if (count($call->arguments) !== 2 || !($marker instanceof ast_type_marker || $python_name)) {
				throw new diagnostic($call->source(), $call->byte_start(), 'json_decode_as requires text and a data record type marker');
			}
			$entry = $this->symbols->entry($marker->lexical_root()->type_key($marker->name));
			$this->dependencies?->watch($entry, $this->owner);
			$node = $entry->declaration();
			if (!$node instanceof ast_record_declaration) {
				throw new diagnostic($marker->source(), $marker->byte_start(), 'json_decode_as requires a concrete data record type');
			}
			return $this->decode_text_binding($call, $node, $contract, $marker);
		}
		if (count($call->generic_arguments) !== 1 || count($call->arguments) !== 1) {
			throw new diagnostic($call->source(), $call->byte_start(), 'Use json_decode_as<Record>(text) with one type argument and one text argument');
		}
		$type_site = $call->generic_arguments[0];
		$type = Type_Resolution::named($type_site, $this->symbols, $this->owner->scope->namespace, $this->owner, $this->dependencies);
		$record = Resolved_Value::declared_record($type);
		if ($record === null || $record->default_type() !== $type
			|| (($contract->nominal_text !== null || $contract->nominal_text_error !== null)
				&& $record->application?->origin->standard_family !== null)) {
			throw new diagnostic($type_site->source(), $type_site->byte_start(), 'json_decode_as requires a concrete data record type');
		}
		return $this->decode_text_binding($call, $record->declaration, $contract, $type_site);
	}

	/** Select the installed JSON text reader that can construct the prepared schema. */
	private function decode_text_binding(ast_call_expression $call, ast_record_declaration $record,
		json_decoder_contract $contract, ast_node $type_site): runtime_function
	{
		$tree = $call->lexical_root()->type_availability->json_text_tree();
		if ($tree !== null && ($contract === $tree || self::needs_json_tree($record))) {
			$reader = $this->project_runtime_call($call, $tree->nominal_text);
			return $this->decode_binding($record, $tree, $type_site, false, $reader, true, true);
		}
		if ($contract->nominal_text_error !== null) {
			throw new diagnostic($call->source(), $call->byte_start(), $contract->nominal_text_error);
		}
		$reader = null;
		$sequences = false;
		if ($contract->nominal_text !== null && $record->data_constructor !== null) {
			$fields = $record->data_constructor->parameters;
			$sequences = array_any($fields, static fn($field): bool => self::nominal_json_vector($field->storage_type()));
			$primitive = array_any($fields, static fn($field): bool => $field->storage_type()->signed_word_scalar()
				|| $field->storage_type()->scalar_kind() === value_kind::boolean);
			$target = match (true) {
				$sequences => $contract->nominal_sequences,
				$primitive => $contract->nominal_primitives,
				default => $contract->nominal_text,
			};
			if ($target === null) {
				$kind = $sequences ? 'sequence' : 'primitive';
				throw new diagnostic($type_site->source(), $type_site->byte_start(), "Installed Runtime 2 JSON structural reader has no $kind schema export");
			}
			$reader = $this->project_runtime_call($call, $target);
		}
		return $this->decode_binding($record, $contract, $type_site, false, $reader, $sequences);
	}

	/** Validate and bind a JSON schema to the selected cursor, text or tree reader. */
	private function decode_binding(ast_record_declaration $node, json_decoder_contract $contract, ast_node $site, bool $cursor,
		?library_function $nominal_text = null, bool $sequences = false, bool $tree = false): runtime_function
	{
		$records = $lists = [];
		$recursive = $immediate = false;
		$steps = $site->root()->type_availability->json_record_steps();
		self::check_decode_schema($node->definition, $site, $this->symbols, $this->dependencies, $this->owner, $records,
			json: true, lists: $lists, nominal_text: $nominal_text !== null);
		if ($tree) {
			$active = $validated = [];
			self::check_nominal_json_tree($node->definition, $site, $lists, $active, $validated,
				$site->root()->type_availability->json_tree_owners(), $recursive, $immediate, (bool)$steps, root: true);
		} elseif ($nominal_text !== null) {
			if ($node->kind !== record_kind::structure || $node->definition->base() !== null || $node->method('__destruct') !== null
				|| array_any($node->data_constructor->parameters, static fn($field): bool => !self::nominal_json_leaf($field->storage_type())
					&& !($sequences && self::nominal_json_vector($field->storage_type()) && $field->initializer === null))) {
				$kinds = $sequences ? 'scalar or vector' : 'scalar';
				throw new diagnostic($site->source(), $site->byte_start(), "Installed Runtime 2 JSON structural reading requires supported $kinds data struct inputs");
			}
		}
		if ($immediate) {
			foreach ($steps as $name => $step) {
				if ($step->needs_collections()) $steps[$name] = $step->with_collections(fn($type) => $this->runtime_collection($type, $site));
			}
		}
		return new record_decode_function($node->definition, $contract, $cursor, $records, $lists, $nominal_text, $sequences, $tree, $recursive, $immediate ? $steps : []);
	}

	/** Request the shared field walk and recheck casts/calls when a contributing layout changes. */
	private function watch_encode_schema(record_type_definition $record): void
	{
		$this->dependencies?->watch($this->symbols->entry($record->declaration->symbol_key()), $this->owner, dependency_use::record_encode->value);
		for ($base = $record->base(); $base !== null; $base = $base->base()) {
			$this->dependencies?->watch($this->symbols->entry($base->declaration->symbol_key()), $this->owner);
		}
	}

	/** Resolve the Stringable capability for this operand and text destination. */
	private function prepare_text_format(ast_expression $site, text_use $use): prepared_text_format
	{
		$value = $site instanceof ast_interpolation_expression ? $site->operand : $site;
		$type = $value->type_def();
		$flavor = $site->source()->flavor;
		if ($use === text_use::echo_statement && ($output = $type->text_output($flavor)) !== null) {
			return new prepared_text_format(output: $output);
		}
		$formatter = $this->resolve_stringable($value, $use);
		if ($formatter !== null) return new prepared_text_format(formatter: $formatter);
		if ($use === text_use::echo_statement) {
			throw new diagnostic($site->source(), $site->byte_start(), $flavor === flavor::php
				? 'Echo requires a printable scalar or Stringable value; received ' . $type->name
				: 'Echo currently supports only int64 and string values');
		}
		$string = type_registry::string();
		if ($use === text_use::explicit_cast) {
			return new prepared_text_format(conversion: $string->prepare_conversion($value, conversion_context::explicit_cast));
		}
		if ($type instanceof carrier_type_definition) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Interpolation requires a scalar local or parameter');
		}
		$conversion = $type instanceof boxed_type_definition && $type->supports_box_interpolation($flavor)
			? $string->prepare_conversion($site, conversion_context::explicit_cast)
			: Semantic_Operations::conversion($string, $site, conversion_context::explicit_cast);
		return new prepared_text_format(conversion: $conversion);
	}

	/** Resolve the PHP Stringable method or native formatter with its dependency and access checks. */
	private function resolve_stringable(ast_expression $value, text_use $use): ?callable_signature
	{
		if ($value->source()->flavor !== flavor::php) return null;
		$type = $value->type_def();
		if ($use === text_use::explicit_cast && $type instanceof carrier_type_definition) {
			$type->require_extraction($value, conversion_context::explicit_cast);
			$type = carrier_operand_payload($type);
			if ($type === null) return null;
		}
		$this->watch_shared_record($type);
		$target = Stringable_Contract::target($type, $this->symbols, fallback: true);
		if ($target instanceof runtime_function) {
			$availability = $value->root()->type_availability;
			if (!$availability->allows_overload($target, 1)) {
				throw new diagnostic($value->source(), $value->byte_start(), $availability->unavailable_call($target->name(), $target));
			}
			$alias = $availability->authored_aliases[$target->role_key()][1] ?? null;
			if ($alias !== null) $target = $availability->imported($alias);
		}
		if ($target !== null && $type !== $value->type_def()) $value->settle_formatter_payload($type);
		if ($target instanceof ast_function_declaration) Readonly_Access::write($value, true);
		return $target;
	}

	/** Validate and watch each embedded value schema once per cast. @param bool[] $seen @param string[] $path
	 * @param array<string,structural_collection> $lists */
	private function check_boxed_schema(record_type_definition $record, boxed_type_definition $box, ast_cast_expression $site, array &$seen /** array<string,bool> */, array &$path /** list<string> */,
		array &$lists /** array<string,structural_collection> */): void
	{
		if (isset($seen[$record->name])) return;
		$seen[$record->name] = true;
		$this->watch_encode_schema($record);
		if ($record->application?->origin->standard_family !== null) {
			$list = self::structural_collection($record, $site);
			if (!$box->supports_record_export() || $list === null || $list->keys !== null) {
				if ($path !== []) {
					throw new diagnostic($site->source(), $site->byte_start(), 'Cannot export ' . implode(' -> ', $path) . ' (' . $record->name . ') to ' . $box->name);
				}
				throw new diagnostic($site->source(), $site->byte_start(), 'Unsupported boxing into ' . $box->name);
			}
			$lists[$record->name] = $list;
			$element = $list->element;
			if ($element instanceof record_type_definition && $element->application?->origin->standard_family === null) {
				$this->check_boxed_schema($element, $box, $site, $seen, $path, $lists);
			} elseif (!$box->exports_scalar($element)) {
				throw new diagnostic($site->source(), $site->byte_start(), 'Cannot export element type ' . $element->diagnostic_name() . ' to ' . $box->name);
			}
			return;
		}
		$data = $record->declaration->data_constructor;
		if (!$box->supports_record_export() || $record->declaration->kind !== record_kind::structure || $data === null || $record->constructor() !== null) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Boxed record export requires a field-derived data struct and structural Encoder'
				. ($path === [] ? '' : ' at ' . implode(' -> ', $path)));
		}
		foreach ($data->parameters as $field) {
			$type = $field->type_def();
			$leaf = $type instanceof native_sequence_reader_type ? $type->collection_element() : $type;
			if ($leaf instanceof record_type_definition) {
				$path[] = $record->name . '::$' . $field->short_name;
				$this->check_boxed_schema($leaf, $box, $site, $seen, $path, $lists);
				array_pop($path);
			} elseif (!$box->exports_scalar($leaf)) {
				$path[] = $record->name . '::$' . $field->short_name;
				throw new diagnostic($site->source(), $site->byte_start(), 'Cannot export ' . implode(' -> ', $path) . ' (' . $type->name . ') to ' . $box->name);
			}
		}
	}

	/** Check the recursive capability once per type, including layout dependencies across record boundaries.
	 * @param bool[] $seen
	 * @param array<string,structural_collection> $collections
	 * @param array<int,true>|null $active Schema path for Runtime 2 direct diagnostics. */
	private function require_encoding(type_definition $type, ast_expression $site, array &$seen /** array<int,bool> */,
		array &$collections /** array<string,structural_collection> */, ?string $field = null, ?array $active = null, bool &$recursive = false): void
	{
		$id = spl_object_id($type);
		if (isset($active[$id])) {
			$recursive = true;
			return;
		}
		if (isset($seen[$id])) return;
		$seen[$id] = true;
		if ($active !== null) $active[$id] = true;
		$shape = $type->structural_encoding();
		$projection = self::structural_collection($type, $site);
		if ($projection !== null) {
			if ($active !== null) {
				$element = $projection->element;
				$encoding = $element->structural_encoding();
				$record = in_array($encoding, [encoding_shape::record, encoding_shape::owner], true);
				$key = $projection->key_type;
				$scalar = $element->scalar_kind() !== null
					&& in_array($encoding, [encoding_shape::leaf, encoding_shape::signed_integer, encoding_shape::unsigned_integer], true);
				if ((!$record && !$scalar)
					|| ($key !== null && !$key->signed_word_scalar() && $key->scalar_kind() !== value_kind::string)) {
					throw new diagnostic($site->source(), $site->byte_start(),
						'Runtime 2 var_dump requires scalar or data record collection values and integer or text keys');
				}
			}
			$collections[$type->name] = $projection;
			$this->require_encoding($projection->element, $site, $seen, $collections, $field, $active, $recursive);
			return;
		}
		if ($active !== null && ($shape === encoding_shape::sequence || $shape === encoding_shape::mapping)) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Runtime 2 var_dump requires a canonical typed collection projection');
		}
		switch ($shape) {
			case encoding_shape::record:
				$this->watch_encode_schema($type);
				foreach ($type->declaration->data_constructor->parameters as $parameter) {
					$this->require_encoding($parameter->type_def(), $site, $seen, $collections, $type->name . '::$' . $parameter->short_name, $active, $recursive);
				}
				return;
			case encoding_shape::owner:
				$this->require_encoding($type->payload, $site, $seen, $collections, $field, $active, $recursive);
				return;
			case encoding_shape::optional:
				$this->require_encoding($type->payload_type, $site, $seen, $collections, $field, $active, $recursive);
				return;
			case encoding_shape::sequence:
			case encoding_shape::mapping:
				$this->require_encoding($type->collection_element(), $site, $seen, $collections, $field);
				return;
			case null:
				throw new diagnostic($site->source(), $site->byte_start(), $field === null
					? 'Unsupported var_dump type: ' . $type->name : "No var_dump encoder for $field (" . $type->name . ')');
		}
	}

	/** Resolve field encoders using the active module's published overloads. */
	private function record_encoder(json_encoder_overloads $encoders, type_definition $input, ast_expression $site): ?runtime_function
	{
		$record = Resolved_Value::declared_record($input);
		if ($record === null) return null;
		if ($record->declaration->data_constructor === null || $record->constructor() !== null) return null;
		$seen = $lists = [];
		$this->check_encode_schema($record, $encoders->by_arity[1], $site, $seen, $lists);
		$this->dependencies?->watch($this->symbols->entry($record->declaration->symbol_key()), $this->owner, dependency_use::record_json_encode->value);
		$variants = $encoders->by_arity[1];
		$published = reset($variants);
		return new record_encode_function($record, $input, $published, $encoders, $lists,
			$site->root()->type_availability->json_record_encoders());
	}

	/** Check the declared fields of every reachable schema and subscribe the call to layout changes.
	 * @param array<class-string<type_definition>,runtime_function> $leaves
	 * @param bool[] $seen
	 * @param array<string,structural_collection> $lists */
	private function check_encode_schema(record_type_definition $record, array $leaves /** array<class-string<type_definition>,runtime_function> */, ast_expression $site, array &$seen /** array<string,bool> */, array &$lists): void
	{
		if (isset($seen[$record->name])) return;
		$seen[$record->name] = true;
		$this->watch_encode_schema($record);
		$availability = $site->root()->type_availability;
		if (!$availability->allows_structural_input('runtime-json', $record)) {
			throw new diagnostic($site->source(), $site->byte_start(), "No installed JSON encoder for " . $record->diagnostic_name());
		}
		foreach ($record->declaration->data_constructor->parameters as $field) {
			$type = $field->type_def();
			if ($availability->json_record_encoders() && Collection_Roles::standard($type, Generic_Capabilities::POSITIONAL)
				&& ($projection = self::structural_collection($type, $site))) {
				$lists[$type->name] = $projection;
				$leaf = $projection->element;
			} else $leaf = self::structural_leaf($type, $site, "encoder for $record->name::\$$field->short_name", $lists);
			if (isset($leaves[$leaf::class]) && $availability->allows_overload($leaves[$leaf::class], 1)) continue;
			$nested = Resolved_Value::declared_record($leaf);
			if ($nested !== null && $nested->declaration->data_constructor !== null && $nested->constructor() === null) {
				$this->check_encode_schema($nested, $leaves, $site, $seen, $lists);
				continue;
			}
			throw new diagnostic($site->source(), $site->byte_start(), 'No JSON encoder for ' . $record->name . '::$' . $field->short_name . ' (' . $type->name . ')');
		}
	}

	/** Check each JS namespace prefix until a visible value owns the rest of the dotted path. */
	private function has_receiver(ast_name_expression $receiver): bool
	{
		$file = $receiver->lexical_root();
		$prefix = '';
		foreach (explode('\\', $receiver->name) as $part) {
			$local = $prefix === '' && $this->find_local($part) !== null;
			$prefix = $prefix === '' ? $part : $prefix . '\\' . $part;
			if (!$local) {
				$found = false;
				foreach (['var:' . Source_Names::resolve($prefix, $this->owner->scope->namespace),
					$file->constant_key($prefix)] as $key) {
					$entry = $this->symbols->entry($key);
					$this->dependencies?->watch($entry, $this->owner);
					if ($entry->declaration() !== null) {
						$found = true;
						break;
					}
				}
				if (!$found) {
					continue;
				}
			}
			if ($prefix !== $receiver->name) {
				throw new diagnostic($receiver->source(), $receiver->byte_start(), 'Member reads are not supported in this slice');
			}
			return true;
		}
		return false;
	}

	/** Evaluate the qualifier in preparation order and select its declared record without a handle presence check. */
	private function static_qualifier(ast_expression $receiver, ?string $initializing, bool $interface_method = false): record_type_definition
	{
		$this->value($receiver, $initializing);
		$type = Resolved_Value::record_layout($receiver->type_def());
		if ($type === null || (!$interface_method && $type->declaration->kind === record_kind::interface_type)) {
			throw new diagnostic($receiver->source(), $receiver->byte_start(), 'Static qualifier requires a concrete record type');
		}
		return $type;
	}

	/** Check the return operand once against the callable's declared result. */
	private function return_conversion(ast_expression $value, type_definition $result): int /** uint16 */
	{
		if ($value instanceof ast_ternary_expression && $value->source()->flavor === flavor::php && $result->return_behavior() !== return_behavior::no_value) {
			++$this->expression_visits;
			$this->ternary($value, null, $result);
			return $this->prepared_return_conversion($value, $result);
		}
		$this->value($value, destination: $result, use: $result->return_behavior() === return_behavior::no_value
			? expression_use::void_return : expression_use::value);
		$conversion = $this->prepared_return_conversion($value, $result);
		if ($this->enclosing_lambda === null) {
			self::prepare_owned_regex_captures($value, $result,
				requires_shared_capture: !($this->owner->parent->parent instanceof ast_file_node));
		}
		return $conversion;
	}

	/** Apply the return contract to a settled value without evaluating its syntax again. */
	private function prepared_return_conversion(ast_expression $value, type_definition $result): int /** uint16 */
	{
		if ($value->completion() === return_behavior::no_continuation) return value_conversion::identity;
		if ($result->return_behavior() === return_behavior::no_value) {
			if ($value->type_def() !== $result) throw new diagnostic($value->source(), $value->byte_start(), 'Void function cannot return a value');
			return value_conversion::identity;
		}
		$protocol = $result->result_protocol();
		if ($protocol?->consumes_payload()
			&& $value instanceof ast_name_expression && $value->type_def() === $result) {
			throw new diagnostic($value->source(), $value->byte_start(), 'Forward a named move-only result with return move($r)');
		}
		if ($result instanceof class_union_type_definition) $this->watch_union_source($value);
		if ($protocol?->has_error_alternative()) {
			$source = $value->type_def();
			if ($source instanceof type_exception) return value_conversion::forwarded_error;
			if ($source !== $protocol->payload_type && $this->watch_shared_record($source)?->exception_descendant()) {
				return value_conversion::forwarded_error;
			}
		}
		return $result->prepare_conversion($value, conversion_context::typed_destination);
	}

	/** Demand the receiver in this lexical scope, including implicit ancestor dispatch in PHP arrows. */
	private function borrow_receiver(ast_node $site): void
	{
		if ($this->enclosing_lambda !== null) {
			if (!$this->enclosing_lambda->explicit_receiver
				&& ($this->enclosing_lambda->body instanceof ast_block || $site->source()->flavor !== flavor::php)) {
				throw new diagnostic($site->source(), $site->byte_start(), 'Closure must capture this receiver');
			}
			$this->borrows_receiver = true;
			return;
		}
		$this->receiver_owner($site);
		$this->constructor_initialization?->complete($site);
	}

	/** Resolve the current instance independently of the declaring class used for lexical access. */
	private function receiver_owner(ast_node $site): ast_method_owner
	{
		if ($this->initializing_base) throw new diagnostic($site->source(), $site->byte_start(), 'Current instance is unavailable during base initialization');
		if ($this->owner->parent->is_static) throw new diagnostic($site->source(), $site->byte_start(), 'Static method has no this receiver');
		$record = $this->owner->parent->parent;
		if (!($record instanceof ast_method_owner)) throw new diagnostic($site->source(), $site->byte_start(), 'this requires an instance method');
		return $record;
	}

	/** Bind a whole caller-owned result through the same origin check for named and anonymous returns. */
	private function reference_return(?ast_expression $value, ast_parameter_declaration $origin, ast_node $site): void
	{
		if ($value instanceof ast_call_expression) {
			$this->value($value);
			$selected = $value->reference_origin();
		} else {
			$selected = $this->lexical_reference_slot($value);
		}
		if ($selected !== $origin) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Reference return must originate in its writable parameter');
		}
		if ($value instanceof ast_name_expression) {
			++$this->expression_visits;
			$value->settle_local($origin, unknown: true);
		}
	}

	/** A lambda body uses the enclosing work owner, with a fresh lexical and value environment. */
	private function lambda(ast_lambda_expression $lambda, ?callback_type_definition $expected, ?type_definition $transform_element = null): void
	{
		$function = $this->owner->parent;
		$variadic = $lambda->variadic_slot();
		if ($expected !== null && (count($lambda->parameters) !== count($expected->inputs) || $variadic !== $expected->variadic_slot)) {
			throw new diagnostic($lambda->source(), $lambda->byte_start(), 'Expected exact callback signature ' . $expected->name);
		}
		$result = $lambda->result === null
			? ($expected?->result ?? throw new diagnostic($lambda->source(), $lambda->byte_start(), 'Lambda requires an explicit result type without a callback context'))
			: Type_Resolution::signature($lambda->result, $this->symbols, $function, $this->dependencies, true, $this->owner);
		$boxed_element = $transform_element ?? $expected?->inputs[0] ?? null;
		$boxed_transform = $boxed_element instanceof inline_box_type_definition && inline_box_type_definition::has_private_packed_history()
			&& count($lambda->parameters) === 1 && !$lambda->returns_reference && $variadic === null
			&& ($result === $boxed_element || $result->scalar_kind() === value_kind::boolean);
		$managed_callback = $expected !== null && $expected->result === $result
			&& !$lambda->returns_reference && Type_Resolution::managed_record_callback($expected);
		$infer_process_callback = $expected === null && Library_Inline_Record::is_process_output($result);
		if (!$boxed_transform && !$managed_callback && !$infer_process_callback && !Type_Resolution::callback_component($result)
			&& !($transform_element !== null && $result instanceof record_type_definition)) {
			throw new diagnostic($lambda->result->source(), $lambda->result->byte_start(), 'Lambda requires a supported result type');
		}
		$locals = [];
		$inputs = [];
		$modes = [];
		$optional = false;
		$writable_collection = null;
		foreach ($lambda->parameters as $index => $parameter) {
			$name = $parameter->declaration_key();
			if (isset($locals[$name])) {
				$reason = $lambda->parent instanceof ast_inline_job ? 'Duplicate inline job binding: ' : 'Duplicate lambda parameter: ';
				throw new diagnostic($parameter->source(), $parameter->byte_start(), $reason . $name);
			}
			$syntax = $parameter->type_reference;
			$type = ($syntax === null || ($index === $variadic && $syntax->first_child === null))
				? ($expected?->inputs[$index] ?? $transform_element ?? throw new diagnostic($parameter->source(), $parameter->byte_start(), 'Lambda requires an explicit parameter type without a callback context'))
				: Type_Resolution::signature($syntax, $this->symbols, $function, $this->dependencies, watcher: $this->owner);
			if ($type !== null) Type_Resolution::require_parameter($type, $parameter);
			if ($index === $variadic && !($expected === null && $lambda->source()->flavor === flavor::php
				&& $parameter->mode === passing_mode::value && Type_Resolution::authored_int_pack($type))) {
				Function_Preparation::require_pack_type($parameter, $type);
			}
			if ($parameter->mode === passing_mode::readonly_reference && $type->return_behavior() === return_behavior::no_value) {
				throw new diagnostic($parameter->source(), $parameter->byte_start(), 'Read-only callable references require a value input');
			}
			if ($index !== $variadic && !Type_Resolution::callback_component($type, $parameter->mode) && !($transform_element !== null && $type instanceof record_type_definition)) {
				$regex_row = $result->scalar_kind() === value_kind::string && count($lambda->parameters) === 1 && !$lambda->returns_reference
					&& $parameter->mode === passing_mode::value && $lambda->root()->type_availability->allows_scoped_regex_callback($type);
				$boxed_parameter = $boxed_transform && $type === $boxed_element && $parameter->mode === passing_mode::value;
				$managed_parameter = $managed_callback && $type === $expected->inputs[$index]
					&& $parameter->mode === $expected->input_mode($index);
				$writable_parameter = $parameter->mode === passing_mode::reference && Type_Resolution::writable_callback_collection($type);
				if ($writable_parameter) $writable_collection = $parameter;
				if (!$regex_row && !$boxed_parameter && !$managed_parameter && !$writable_parameter
					&& !($infer_process_callback && $type === $result && $parameter->mode === passing_mode::value)) {
					throw new diagnostic($parameter->source(), $parameter->byte_start(), 'Lambda requires supported value or mutable reference parameters');
				}
			}
			$parameter->settle_type($type);
			if ($index !== $variadic && ($optional || $parameter->default_value !== null)) {
				Function_Preparation::parameter_default($parameter, $this->symbols, $this->owner, $this->dependencies);
				$optional = true;
			}
			$locals[$name] = $parameter;
			$inputs[] = $type;
			if ($parameter->mode !== passing_mode::value) $modes[$index] = $parameter->mode;
		}
		$borrowed /** array<uint32,ast_closure_capture> */ = [];
		$writes /** list<uint32> */ = [];
		foreach ($lambda->captures as $capture) {
			$name = $capture->declaration_key();
			if (isset($locals[$name])) {
				$reason = $locals[$name] instanceof ast_closure_capture ? 'Duplicate closure capture: ' : 'Capture conflicts with closure parameter: ';
				throw new diagnostic($capture->source(), $capture->byte_start(), $reason . $name);
			}
			$this->value($capture->initializer);
			$origin = $capture->initializer->local_def();
			if (!$capture->by_reference && $origin instanceof ast_closure_capture && ast_writable_element::origin($origin) !== null) {
				throw new diagnostic($capture->source(), $capture->byte_start(), 'Nested by-value capture of a borrowed foreach element is deferred');
			}
			$capture_type = $capture->initializer->type_def();
			if ($capture_type->result_protocol() !== null) {
				throw new diagnostic($capture->source(), $capture->byte_start(), 'Extract the result payload before closure capture');
			}
			$conversion = $capture->by_reference ? value_conversion::identity : $this->prepare_local_initialization($capture, $capture_type);
			$capture->settle_type($capture_type, constant_evaluation::unavailable, true, $conversion);
			$capture->bind_provider($origin instanceof ast_closure_capture ? $origin->provider
				: $this->requirements?->capture_provider($capture_type));
			if ($capture->by_reference) {
				// Different capture names can borrow the same slot through local aliases.
				$this->require_collection_available($capture, $origin);
				if (ast_writable_element::origin($origin) !== null && (!($lambda->parent instanceof ast_local_declaration)
					|| $lambda->parent->type_reference !== null || $lambda->parent->initializer !== $lambda)) {
					throw new diagnostic($capture->source(), $capture->byte_start(), 'A borrowed foreach element requires an inferred local closure');
				}
				$id = $origin->storage_id();
				if (!isset($borrowed[$id])) {
					$borrowed[$id] = $capture;
					if (Readonly_Access::readonly_origin($origin) === null) $writes[] = $id;
				}
				$locals[$name] = $borrowed[$id];
			} else {
				$locals[$name] = $capture;
			}
		}
		$scope = new self();
		$scope->owner = $this->owner;
		$scope->symbols = $this->symbols;
		$scope->dependencies = $this->dependencies;
		$scope->local_frames = [$locals];
		$scope->enclosing_lambda = $lambda;
		// A lexical body contributes call edges to its enclosing shared definition.
		$entry = [];
		if ($this->requirements) {
			foreach ($inputs + ['result'=>$result] as $index => $type) {
				if ($provider = $this->requirements->capture_provider($type)) $entry[$index] = $provider;
			}
			$lambda->bind_entry($entry);
		}
		$projected = $this->requirements && ($entry || array_any($lambda->captures,
			static fn($capture) => Generic_Capabilities::symbolic($capture->type_def())));
		if ($projected) {
			$scope->requirements = $this->requirements;
		}
		$scope->regex_box_locals = $result->scalar_kind() === value_kind::string && count($inputs) === 1
			&& $modes === [] && !$lambda->returns_reference && $variadic === null
			&& Library_Regex_Callback::row_identity($inputs[0]) === Library_Regex_Callback::BOXED
			&& $lambda->root()->type_availability->allows_scoped_regex_callback($inputs[0]);
		if ($boxed_transform) $scope->boxed_transform_locals = $boxed_element;
		$scope->borrows_receiver = $lambda->explicit_receiver;
		$origin = $lambda->returns_reference ? Function_Preparation::reference_return_origin($lambda, $result) : null;
		$this->dependencies?->begin_lambda($this->owner, $lambda);
		$conversion = value_conversion::identity;
		if ($lambda->body instanceof ast_expression) {
			if ($origin === null) $conversion = $scope->return_conversion($lambda->body, $result);
			else $scope->reference_return($lambda->body, $lambda->parameters[$origin], $lambda->body);
			$scope->publish_input($lambda->body);
		}
		if ($scope->borrows_receiver) $this->borrow_receiver($lambda);
		$signature = new callback_type_definition($result, $inputs, $modes, $origin, $variadic);
		if ($infer_process_callback && !Type_Resolution::process_output_callback($signature)) {
			throw new diagnostic($lambda->source(), $lambda->byte_start(), 'Lambda requires a supported process output signature');
		}
		if ($writable_collection !== null && !Type_Resolution::borrowed_collection_callback($signature)) {
			throw new diagnostic($writable_collection->source(), $writable_collection->byte_start(), 'Lambda requires a supported writable collection signature');
		}
		$type = new lambda_type_definition($signature, $lambda->captures !== [],
			$scope->borrows_receiver, $scope->borrows_receiver || $borrowed !== [], $optional);
		$lambda->settle_lambda($type, $conversion, $writes);
		if ($lambda->body instanceof ast_block) {
			$errors = Declaration_Diagnostics::locals($lambda->body);
			if ($errors !== []) throw new diagnostic_group($errors);
			$completion = $scope->sequence($lambda->body->statements, $lambda->source(), null, $lambda);
			if ($result->return_behavior() !== return_behavior::no_value && ($completion & statement_completion::fallthrough) !== 0) {
				throw new diagnostic($lambda->source(), $lambda->lexical_root()->byte_at($lambda->body->end - 1),
					'Non-void closure requires a value return');
			}
		}
		if ($projected && !$scope->requirements) {
			$this->requirements = null;
			$this->generic_failure ??= $scope->generic_failure;
		}
		$this->statement_visits += $scope->statement_visits;
		$this->expression_visits += $scope->expression_visits;
		$this->name_lookups += $scope->name_lookups;
		if ($this->requirements && !Generic_Routes::attempt(fn() => $this->requirements->environment($lambda), $this->generic_failure))
			$this->requirements = null;
	}

	/** Only a suspension examines its parent path. Eligibility uses the facts from the ordinary binder. */
	private function prepare_await_context(ast_await_expression $syntax, bool $cooperative_argument, expression_use $use): ?type_definition
	{
		if ($this->enclosing_lambda !== null) throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Await requires a function body outside a lambda');
		if (!$this->owner->parent->is_async) return null;
		$parent = $syntax->parent;
		$expected = null;
		// An awaited result owns its value. Slot requests receive the ordinary storage diagnostic.
		if (async_task_binding::cooperative_words() && !$use->selects_slot() && !($parent instanceof ast_local_declaration
			|| $parent instanceof ast_return_statement || $parent instanceof ast_discard_statement
			|| $parent instanceof ast_assignment_statement && $parent::class === ast_assignment_statement::class)) {
			$expected = $cooperative_argument || self::await_word_predicate($syntax) || self::await_word_consumer($syntax)
				? type_registry::integer() : self::prepare_await_field_store($syntax);
			if ($expected === null && !self::await_receiver($syntax)) throw self::unsupported_await($syntax);
		}
		for ($context = $syntax->parent; $context instanceof ast_expression || $context instanceof ast_match_arm
			|| $context instanceof ast_keyed_entry; $context = $context->parent) {
			if ($context instanceof ast_comparison_chain || $context instanceof ast_match_expression || $context instanceof ast_collection_expression || $context instanceof ast_keyed_collection_expression) {
				$context->suspends = true;
			} elseif ($context instanceof ast_call_expression) {
				$context->suspending_operands = true;
			}
		}
		return $expected;
	}

	/** Bind a consumed producer and request the native entry selected by its consumer. */
	private function async_producer(ast_call_expression $producer, ?string $initializing, dependency_use $use,
		ast_await_expression|ast_call_expression $site): ast_function_declaration
	{
		$this->call($producer, $initializing, $use);
		$target = $producer->has_direct_signature() ? $producer->function_def() : null;
		if ($target instanceof ast_function_declaration && $target->is_async) return $target;
		throw new diagnostic($site->source(), $site->byte_start(),
			($site instanceof ast_await_expression ? 'Await' : 'async_wait') . ' requires an async function');
	}

	/** Provision a whole batch, exposing the iteration index only while preparing repeated bindings. */
	private function joined_batch(ast_call_expression $call, ?string $initializing): void
	{
		if ($this->dependencies === null) throw new diagnostic($call->source(), $call->byte_start(), 'Joined segments require program preparation');
		Mt_Provisioning::batch($call, $this->symbols, $this->dependencies, $this->owner, function (ast_expression $arg, ?callback_type_definition $signature = null, bool $writable_segment = false) use ($initializing): void {
			$this->value($arg, $initializing, allow_callback: $signature !== null, destination: $signature);
			if ($writable_segment) $this->require_index_write_available($arg);
		}, function (ast_produced_binding $index, \Closure $bind): void {
			$this->local_frames[] = [$index->declaration_key() => $index];
			$this->forget_values();
			try {
				$bind();
			} finally {
				array_pop($this->local_frames);
				$this->forget_values();
			}
		});
	}

	/** One search, followed by an owned read only on the hit edge. */
	private function map_lookup(ast_node $site, ast_expression $receiver, ast_expression $key, ?string $initializing, bool $immediate = false): prepared_map_lookup
	{
		$application = $receiver->member_type()->application;
		$value = $application->arguments[0];
		$result = match (true) {
			$application->weak_cache => $value->payload->shared,
			$immediate => $value,
			value_projection::resolve($value) === value_projection::nullable => $value,
			default => Type_Resolution::nullable_value($value),
		};
		if (!$result) throw new diagnostic($site->source(), $site->byte_start(), 'No optional lookup for ' . $value->diagnostic_name());
		$probe = new ast_collection_call($site->start, $site->end, $application->weak_cache ? 'cache_position' : 'position',
			token_kind::member, [$key], $receiver);
		$probe->attach($site);
		$this->call($probe, $initializing);
		$index = new ast_collection_position($site->start, $site->end);
		$index->attach($site);
		$read = new ast_collection_call($site->start, $site->end, 'value_at', token_kind::member, [$index], $receiver);
		$read->attach($site);
		$this->call($read, $initializing);
		$values = $receiver->member_type()->collection_projection($site->root()->type_availability)['values'];
		$erase = null;
		if ($application->weak_cache) {
			$erase_position = new ast_collection_position($site->start, $site->end);
			$erase_position->attach($site);
			$method = Resolved_Value::shared_payload($application->arguments[1]) !== null ? 'cache_remove_owned_key' : 'cache_remove';
			$erase = new ast_collection_call($site->start, $site->end, $method, token_kind::member, [$erase_position], $receiver);
			$erase->attach($site);
			$this->call($erase, $initializing);
		}
		return new prepared_map_lookup($result, $probe, $read, $receiver->member_type()->declaration->fields[$values], $immediate, $erase);
	}

	/** Reuse the prepared receiver and bind the original operands in written order.
	 * @param list<ast_expression> $arguments */
	private function collection_call(ast_node $site, ast_expression $receiver, string $method, array $arguments, ?string $initializing = null): ast_call_expression
	{
		$call = new ast_collection_call($site->start, $site->end, $method, token_kind::member, $arguments, $receiver);
		$call->attach($site);
		$this->call($call, $initializing);
		if (!$site instanceof ast_foreach_statement) $site->select_collection_call($call);
		return $call;
	}

	/** Lock and prune can remove an expired hit. */
	private function require_weak_cache_write(ast_call_expression $call, ast_expression $receiver): void
	{
		Readonly_Access::write($receiver, true);
		$this->retain_member_place($receiver);
		if ($receiver instanceof ast_name_expression) $this->require_collection_available($call, $receiver->local_binding());
	}

	/** Resolve only the published signature, then validate and convert arguments in source order. */
	private function call(ast_call_expression $call, ?string $initializing = null, ?dependency_use $async_use = null): void
	{
		if ($this->observation_calls !== null) $this->observation_calls[] = $call;
		if ($call instanceof ast_file_call) {
			$symbol = $this->symbols->entry('file:' . $call->path);
			$this->dependencies?->watch_call($symbol, $this->owner);
			$function = $symbol->declaration();
			if (!$function instanceof ast_file_body) throw new diagnostic($call->source(), $call->byte_start(), 'Missing selected file body: ' . $call->path);
			if ($call->once && $function->return_type_def()->return_behavior() !== return_behavior::no_value) {
				throw new diagnostic($call->source(), $call->byte_start(), 'require_once requires a void file body');
			}
			if ($this->enclosing_lambda !== null) $this->dependencies?->closure_call($this->enclosing_lambda, $symbol);
			$this->source_call($call, $symbol, $function, $initializing);
			return;
		}
		if ($call instanceof ast_provider_call) {
			$provider = $call->source()->expressions->providers[$call->name];
			if ($provider instanceof Pipe_Provider && $provider->collecting) {
				$types = [];
				foreach ($call->arguments as $capture) {
					$local = $this->find_local($capture->name) ?? throw new diagnostic($call->source(),$capture->byte_start(),'Expected local provider capture: ' . $capture->name);
					$types[] = $local->type_def()->name;
				}
				$provider->generate($call,$types,$this->symbols);
			}
			$factory = $provider->bind($call->syntax,$this->symbols,$call);
			$symbol = $this->symbols->entry('func:' . ltrim($factory,'\\'));
			$function = $symbol->declaration();
			if (!$function instanceof ast_function_declaration || $function->is_implicit_entry || $function->parent instanceof ast_method_owner) {
				throw new diagnostic($call->source(),$call->byte_start(),'Unknown provider factory: ' . $factory);
			}
			if ($function->returns_reference) throw new diagnostic($call->source(),$call->byte_start(),'Provider factory must return an owned value');
			foreach ($function->parameters as $parameter) {
				if ($parameter->mode !== passing_mode::value) throw new diagnostic($call->source(),$call->byte_start(),'Provider captures require value parameters');
			}
			foreach ($call->arguments as $capture) {
				if ($this->find_local($capture->name) === null) throw new diagnostic($call->source(),$capture->byte_start(),'Expected local provider capture: ' . $capture->name);
			}
			$this->dependencies?->watch_call($symbol,$this->owner);
			if ($this->enclosing_lambda !== null) $this->dependencies?->closure_call($this->enclosing_lambda,$symbol);
			$this->source_call($call,$symbol,$function,$initializing,async_use: $async_use);
			return;
		}
		if ($call instanceof ast_parallel_expression) {
			if (!type_registry::HAS_MT_SEGMENTS && !$call->root()->type_availability->caller_vector_segment) {
				throw new diagnostic($call->source(), $call->byte_start(), 'MT segments unavailable in this runtime');
			}
			$this->joined_batch($call, $initializing);
			return;
		}
		if ($call->qualifier === call_qualifier::stored_value) {
			$this->value($call->receiver, $initializing);
			$type = $call->receiver->type_def();
			if (!($type instanceof stored_callable_source)) throw new diagnostic($call->source(), $call->byte_start(), 'Invocation requires an owned callable: ' . $call->name);
			$this->dependencies?->invocation($this->owner, $this->enclosing_lambda ?? $this->owner, $type);
			$signature = $type->invocation_signature();
			$call->settle_callable_call(null, $signature, $this->bind_arguments($call, $signature, $initializing));
			return;
		}
		$type_symbol = null;
		$class = null;
		if ($call->source()->flavor === flavor::python && $call->receiver === null && $call->member_separator === null) {
			$type_symbol = $this->symbols->entry($call->lexical_root()->type_key($call->name));
			$this->dependencies?->watch($type_symbol, $this->owner);
			$candidate = $type_symbol->declaration();
			if ($candidate instanceof ast_record_declaration && $candidate->kind === record_kind::class_type) {
				$class = $candidate;
			}
		}
		$binding = null;
		if ($call->receiver === null && $call->member_separator === null
			&& ($call->qualifier === call_qualifier::local || ($call->qualifier === call_qualifier::ordinary && $call->source()->flavor !== flavor::php))) {
			$binding = ($this->has_lambda_local || $call->qualifier === call_qualifier::local)
				? $this->find_local($call->name) : ($this->local_frames[0][$call->name] ?? null);
		}
		$type = $binding?->type_def();
		$signature = $type instanceof callable_signature_source ? $type->invocation_signature()
			: ($type instanceof callback_view_type ? $type->signature : null);
		if ($signature instanceof callback_type_definition && $this->find_local($call->name) === $binding) {
			if ($class !== null) $this->ambiguous_construction($call);
			$this->name_lookups++;
			$target = $type instanceof lambda_type_definition ? $binding->initializer : $signature;
			$call->settle_callable_call($binding, $signature, $this->bind_arguments($call, $target, $initializing),
				ordinary: $this->requirements && $binding->ordinary_storage());
			if ($target instanceof ast_lambda_expression) {
				$this->dependencies?->closure_call($this->enclosing_lambda ?? $this->owner, $target);
				if (Generic_Policy::projected_locals() && $call->qualifier === call_qualifier::local
					&& $signature->variadic_slot === null && $signature->reference_origin === null
					&& Type_Resolution::lexical_value_transport($signature->result)
					&& array_all($signature->inputs, Type_Resolution::lexical_value_transport(...))
					&& Type_Resolution::lexical_capture_transport($target)) {
					$target->settle_lexical_capture_call();
				}
				if (Generic_Policy::projected_locals() && $call->source()->flavor === flavor::php
					&& $call->qualifier === call_qualifier::local && $binding instanceof ast_local_declaration
					&& $binding->type_reference === null && !$type->has_capture && !$type->has_defaults
					&& $signature->result->signed_word_scalar() && $signature->reference_origin === null
					&& $signature->variadic_slot === null && count($signature->inputs) === 1
					&& $signature->input_mode(0) === passing_mode::value
					&& ($input = library_collection::authored($signature->inputs[0])) !== null
					&& $input->collection_key() === null && $input->collection_element()->signed_word_scalar()) {
					$target->settle_direct_collection_call();
				}
			} elseif (!($type instanceof callback_view_type)) $this->dependencies?->invocation($this->owner, $this->enclosing_lambda ?? $this->owner, $type);
			if ($target instanceof ast_lambda_expression && $target->borrowed_writes !== []) {
				$this->invalidate_references($call, $target->borrowed_writes);
			}
			return;
		}
		if ($call->qualifier === call_qualifier::local) {
			throw new diagnostic($call->source(), $call->byte_start(), 'Invocation requires a typed callable local: ' . $call->name);
		}
		if ($call->qualifier === call_qualifier::lexical_parent) {
			$this->ancestor_call($call, $call->name, null, $initializing);
			return;
		}
		$receiver = $call->receiver;
		if ($receiver !== null) {
			$separator = strrpos($call->name, '\\');
			$member = $separator === false;
			if (!$member && $receiver instanceof ast_name_expression) {
				$member = $this->has_receiver($receiver);
			}
			if ($member) {
				$name = $separator === false ? $call->name : substr($call->name, $separator + 1);
				$static = $call->expression_qualified();
				if ($static) $record = $this->static_qualifier($receiver, $initializing, $call->source()->flavor === flavor::php);
				else {
					if (!$call instanceof ast_collection_call) $this->value($receiver, $initializing);
					$type = $receiver->type_def();
					if ($call->member_separator === token_kind::member
						&& !($name === 'error' && $type->result_protocol()?->has_error_alternative())) {
						$receiver->prepare_member_borrow();
					}
					$record = $receiver->member_type();
					$record = $record->receiver_record() ?? $record;
				}
				if ($call->generic_arguments !== [] && (!$record instanceof record_type_definition || $record->declaration->generic_origin === null)) {
					throw new diagnostic($call->source(), $call->byte_start(), 'Type arguments require an authored generic method: ' . $name);
				}
				if (!$static && ($reader = $call->root()->type_availability->json_pull_reader_operation($record, $name)) !== null) {
					$dot = in_array($call->source()->flavor, [flavor::js, flavor::python], true);
					if ($call->member_separator !== ($dot ? token_kind::dot : token_kind::member)) {
						throw new diagnostic($call->source(), $call->byte_start(), 'Native receiver methods use -> in PHP/C++ and . in JS/Python');
					}
					$this->runtime_call($call, $reader, $receiver);
					return;
				}
				if (!$static && $call->member_separator === token_kind::member) {
					$availability = $call->root()->type_availability;
					$flavor = $call->source()->flavor;
					$operation = in_array($name, ['renew', 'step', 'close'], true) ? $availability->process_channel_operation($record, $name, $flavor) : null;
					$operation ??= $availability->mysqli_member($record, $name, $flavor, 'method');
					if ($operation !== null) {
						$this->runtime_call($call, $operation, $receiver);
						return;
					}
				}
				if ($record instanceof record_type_definition || $record instanceof enum_type_definition) {
					if ($call->source()->flavor === flavor::cpp && $call->member_separator === token_kind::dot) {
						throw new diagnostic($call->source(), $call->byte_start(), 'Struct methods use -> in the C++ flavor');
					}
					$inferred = $family = null;
					if ($record instanceof record_type_definition) {
						$family = $record->declaration->generic_origin;
						if (Collection_Roles::standard($record, Generic_Capabilities::MAP) && !$call instanceof ast_collection_call) {
							if ($record->application?->weak_cache && !$static && !$call instanceof ast_named_call && $call->generic_arguments === []) {
								if ($name === 'lock' && count($call->arguments) === 1) {
									$this->require_weak_cache_write($call, $receiver);
									$call->settle_runtime($this->map_lookup($call, $receiver, $call->arguments[0], $initializing));
									return;
								}
								if ($name === 'has' && count($call->arguments) === 1) {
									$inner = $this->collection_call($call, $receiver, 'live_has', $call->arguments, $initializing);
									$call->settle_runtime(new runtime_function($name, [$inner->arguments[0]->type_def()], type_registry::boolean(), '', ''));
									return;
								}
								if ($name === 'prune_expired' && !$call->arguments) {
									$this->require_weak_cache_write($call, $receiver);
									$method = Resolved_Value::shared_payload($record->application->arguments[1]) !== null
										? 'live_prune_owned_keys' : 'live_prune';
									$this->collection_call($call, $receiver, $method, [], $initializing);
									$call->settle_runtime(new runtime_function($name, [], type_registry::integer(), '', ''));
									return;
								}
							}
							$provider = $receiver instanceof ast_this_expression && $call->lexical_root()->type_availability->source_collection === 'hash';
							if (!$provider && ($record->application?->weak_cache || str_starts_with($name, 'cache_')
								|| in_array($name, ['live_has', 'live_count', 'live_prune', 'live_prune_owned_keys', 'reserve_storage', 'put_storage', 'remove_position', 'prune_storage'], true))) {
								throw new diagnostic($call->source(), $call->byte_start(), 'Unknown method ' . $record->diagnostic_name() . '::' . $name);
							}
						}
						if ($family?->standard_family !== null && !$call instanceof ast_collection_call) {
							$profile = $call->root()->type_availability;
							if (!$profile->explicit_collections && $profile->source_collection === null && $family->method($name)
								&& !isset($profile->collection_methods[$family->standard_family][$name])) {
								throw new diagnostic($call->source(), $call->byte_start(), 'Unknown method ' . $record->diagnostic_name() . '::' . $name);
							}
							if (!$static && ($family->role_mask & Generic_Capabilities::POSITIONAL) && $name === 'compact'
								&& !$call->arguments && !$call->generic_arguments) {
								$zero = new ast_integer_expression($call->start, $call->end);
								$zero->attach($call);
								$zero->settle_integer(0);
								$inner = new ast_collection_call($call->start, $call->end, $name, token_kind::member, [$zero], $receiver);
								$inner->attach($call);
								$target = $record->method_symbol($name, $this->symbols, $this->owner, $this->dependencies, $inner);
								if ($target instanceof generic_call_binding) {
									Readonly_Access::write($receiver, true);
									$this->retain_member_place($receiver);
									$inner->settle_function($target, [value_conversion::identity]);
									$call->select_collection_call($inner);
									$call->settle_function($target, []);
									return;
								}
							}
						}
						if (!$static && $call->generic_arguments === [] && $family !== null
							&& ($template = $family->method($name)) !== null && $template->generic_parameters !== []) {
							$this->dependencies?->watch($this->symbols->entry($family->symbol_key()), $this->owner);
							if ($call instanceof ast_unpacked_call) {
								throw new diagnostic($call->source(), $call->byte_start(), 'Generic methods require fixed arguments: ' . $name);
							}
							$inferred = $this->infer_first_generic_argument($call, $template, $initializing);
						}
						$symbol = $record->method_symbol($name, $this->symbols, $this->owner, $this->dependencies, $call, $inferred);
					} else {
						$symbol = $this->symbols->entry('method:' . $record->name . '::' . $name);
					}
					$binding = $symbol instanceof generic_call_binding ? $symbol : null;
					if ($binding) $symbol = $binding->generic_family;
					if ($symbol !== null) $this->dependencies?->watch($symbol, $this->owner,
						$call instanceof ast_named_call ? Dependency_Watches::PARAMETER_NAMES : 0);
					$method = $symbol?->declaration();
					// Installed fields can publish members without a generated native collection type.
					if ($method === null && !$static && $record instanceof record_type_definition && $call->member_separator === token_kind::dot
						&& ($published = library_collection::authored($record) ?? Type_Resolution::published_collection($record)) !== null) {
						$availability = $call->root()->type_availability;
						$key = $call->source()->flavor->name . ':' . $published->name . ':' . $name;
						$installed = $record->source_arguments() ? $availability->runtime_field_member($key) : null;
						$binding = $installed ?? runtime_functions::resolve($key);
						if ($binding instanceof runtime_function && ($installed !== null || Collection_IO::published($binding, $availability))) {
							$this->runtime_call($call, $binding, $receiver);
							return;
						}
					}
					if ($method === null && !$static && $record instanceof record_type_definition && $record->exception_descendant()) {
						$binding = type_registry::exception()->runtime_method($name);
						if ($binding !== null) {
							if ($receiver instanceof ast_this_expression) $this->constructor_initialization?->complete($call);
							$this->runtime_call($call, $binding);
							return;
						}
					}
					if ($method === null || $method->is_constructor()) {
						$owner = $record instanceof record_type_definition && $record->application?->origin->standard_family !== null
							? $record->diagnostic_name() : $record->name;
						throw new diagnostic($call->source(), $call->byte_start(), 'Unknown method ' . $owner . '::' . $name);
					}
					$static_interface = $static && $record instanceof record_type_definition && $record->declaration->kind === record_kind::interface_type;
					if ($static_interface && Resolved_Value::storage_mode($receiver->type_def()) === value_storage_mode::weak) {
						throw new diagnostic($receiver->source(), $receiver->byte_start(), 'Lock the weak interface qualifier before calling a static contract');
					}
					$interface_dispatch = $static_interface || (!$static && $record instanceof record_type_definition && $record->interface_dispatch($name));
					if ($static !== $method->is_static) {
						$message = $static ? 'Expression-qualified call requires a static method: ' : 'Static method requires a type-qualified call: ';
						throw new diagnostic($call->source(), $call->byte_start(), $message . $method->name());
					}
					if (!$static) {
						$this->retain_member_place($receiver);
						$projection = $record instanceof record_type_definition ? ($record->declaration->generic_origin->installed[$name]->record ?? null) : null;
						if ($family && Collection_Roles::is_sparse_cursor_provider($family)) {
							$observes = $call instanceof ast_collection_call && $call->parent instanceof ast_foreach_statement
								&& Collection_Roles::sparse_traversal_observation($family, $name);
						} else $observes = $projection ? !$projection->mutates_receiver : ($family && Collection_Roles::source_observation($family, $name));
						if (!$observes) {
							$live = !$call instanceof ast_collection_call && $method->supports_scoped_borrow()
								&& $method->variadic_slot() === null ? ast_writable_element::projection($receiver) : null;
							Readonly_Access::write($receiver, true, borrow: $live);
							if (($projection || $family?->standard_family) && !$call instanceof ast_collection_call && $receiver instanceof ast_name_expression) {
								$this->require_collection_available($call, $receiver->local_binding());
							}
						}
						if ($receiver instanceof ast_this_expression) $this->constructor_initialization?->complete($call);
					}
					$this->source_call($call, $symbol, $method, $initializing,
						called: $static && !$static_interface ? $record->declaration : null, inferred: $inferred, binding: $binding);
					if (!$static && $observes && $call instanceof ast_collection_call && Collection_Roles::standard($record, 0)) {
						$call->settle_observation();
					}
					if (!$static && !$observes && ($live !== null || $call->receiver_access === record_access::inline) && !$call instanceof ast_collection_call) {
						$this->prepare_inline_method_receiver($call, $method, $receiver);
					}
					$call->interface_dispatch = $interface_dispatch;
					return;
				}
				$key = $call->source()->flavor->name . ':' . $receiver->member_type()->name . ':' . $name;
				if ($name === 'construct_repeated' && $receiver->member_type() instanceof buffer_type_definition
					&& !$call->lexical_root()->type_availability->buffer_operations) {
					throw new diagnostic($call->source(), $call->byte_start(), 'Unknown buffer method construct_repeated');
				}
				$runtime = $receiver->member_type()->runtime_method($name)
					?? $call->root()->type_availability->runtime_field_member($key) ?? runtime_functions::resolve($key);
				if ($runtime === null) {
					throw new diagnostic($call->source(), $call->byte_start(), 'Member calls: unknown method ' . $name . ' on ' . $receiver->type_def()->name);
				}
				if ($runtime->receiver_method || ($runtime instanceof runtime_function && $runtime->free_receiver)) {
					$expected = in_array($call->source()->flavor, [flavor::js, flavor::python], true) ? token_kind::dot : token_kind::member;
					if ($call->member_separator !== $expected) {
						throw new diagnostic($call->source(), $call->byte_start(), 'Native receiver methods use -> in PHP/C++ and . in JS/Python');
					}
				}
				elseif ($call->member_separator === token_kind::member) {
					throw new diagnostic($call->source(), $call->byte_start(), 'Arrow method call requires a struct or collection receiver');
				}
				$this->runtime_call($call, $runtime);
				if ($receiver->member_type() instanceof weak_identity_provider) $this->dependencies?->use_weak_identity($this->owner);
				return;
			}
		}
		$this->name_lookups++;
		$file = $call->lexical_root();
		if ($call->member_separator === token_kind::scope) {
			$this->qualified_call($call, $call->name, $initializing, true);
			return;
		}
		$key = $file->function_key($call->name);
		$symbol = $file->type_availability->imported($key)?->entry ?? $this->symbols->entry($key);
		$function = $symbol->declaration();
		$uses = $call instanceof ast_named_call ? Dependency_Watches::PARAMETER_NAMES : 0;
		if ($function instanceof ast_function_declaration && $function->is_generic_template()) {
			$this->dependencies?->watch($symbol, $this->owner, $uses);
			$this->generic_call($call, $symbol, $function, $initializing);
			return;
		}
		if ($call->generic_arguments !== [] && $function instanceof ast_function_declaration) {
			throw new diagnostic($call->source(), $call->byte_start(), 'Type arguments require an authored generic function: ' . $call->name);
		}
		if ($function instanceof ast_function_declaration && $this->enclosing_lambda === null) {
			$this->dependencies?->watch_call($symbol, $this->owner, $uses);
		} else {
			$this->dependencies?->watch($symbol, $this->owner, $uses);
			if ($function instanceof ast_function_declaration) $this->dependencies?->closure_call($this->enclosing_lambda, $symbol);
		}
		if ($class !== null && $function instanceof ast_function_declaration) $this->ambiguous_construction($call);
		if (!($function instanceof ast_function_declaration)) {
			// PHP has distinct type qualification. C++ and JS first try an existing namespace function.
			if ($call->source()->flavor !== flavor::php && ($last = strrpos($call->name, '\\')) > 0) {
				$qualified = substr($call->name, 0, $last) . '::' . substr($call->name, $last + 1);
				if ($this->qualified_call($call, $qualified, $initializing, false)) return;
			}
			if ($call->unpacked ?? false) throw new diagnostic($call->source(), $call->byte_start(), 'Unpacking requires a variadic target');
			$runtime = $file->type_availability->imported($key)
				?? $file->type_availability->runtime_function($file->runtime_function_key($call->name, $key), $file->source()->flavor);
			if ($runtime !== null && $class !== null && $file->type_availability->allows_call($runtime)) {
				$this->ambiguous_construction($call);
			}
			if ($runtime !== null && $class === null) {
				if ($call->generic_arguments !== [] && !$runtime instanceof json_decoder_contract) {
					throw new diagnostic($call->source(), $call->byte_start(), 'Type arguments require an authored generic function: ' . $call->name);
				}
				if (!($runtime instanceof inferred_runtime_factory) && !$file->type_availability->allows_call($runtime)) {
					throw new diagnostic($call->source(), $call->byte_start(),
						$file->type_availability->unavailable_call($call->name, $runtime));
				}
				if ($runtime instanceof collection_fill_factory) {
					if ($call instanceof ast_named_call) throw new diagnostic($call->source(), $call->byte_start(), ast_named_call::UNSUPPORTED_TARGET);
					if (count($call->arguments) !== 2) throw new diagnostic($call->source(), $call->byte_start(), $runtime->name . ' requires a count and fill value');
					$fill = $call->arguments[1];
					$this->value($fill, $initializing);
					if (($vector = Type_Resolution::standard_collection($runtime->family, $fill->type_def(), null,
						$call, $this->symbols, $this->owner, $this->dependencies))) {
						$this->value($call->arguments[0], $initializing);
						$literal = new ast_collection_expression($call->start, $call->end);
						$literal->attach($call);
						$this->literal($literal, $vector, $initializing);
						self::initializer_call($literal, 'resize', $call->arguments, $this->symbols, $this->owner, $this->dependencies);
						$call->settle_runtime(new prepared_collection_factory($runtime->name, $literal));
						return;
					}
					$binding = $runtime->bind($fill->type_def());
					if ($binding === null) throw new diagnostic($fill->source(), $fill->byte_start(), 'Unsupported ' . $runtime->name . ' element type');
					$this->runtime_call($call, $binding, $fill);
					return;
				}
				if ($runtime === runtime_factory::in_array) {
					$this->collection_membership($call);
					return;
				}
				if ($runtime === runtime_factory::entry_arguments || $runtime === runtime_factory::entry_mixed_arguments) {
					$vector = Type_Resolution::standard_collection('vector', type_registry::string(), null,
						$call, $this->symbols, $this->owner, $this->dependencies);
					if ($vector === null) throw new diagnostic($call->source(), $call->byte_start(), $call->name . ' requires the canonical vector provider');
					if ($runtime === runtime_factory::entry_arguments) {
						$this->runtime_call($call, new runtime_function('cli_arguments', [], $vector, 'entry.arguments', '',
							fresh_owner: true, service_name: 'entry-arguments'));
					} else {
						$list = self::structural_collection($vector, $call);
						if ($list === null || $list->keys !== null || $list->element->scalar_kind() !== value_kind::string) {
							throw new diagnostic($call->source(), $call->byte_start(), $call->name . ' requires a packed text vector provider');
						}
						$mixed = type_registry::resolve('mixed');
						$this->require_inline_box_body($mixed, $call);
						$this->watch_encode_schema($vector);
						$this->runtime_call($call, new prepared_mixed_arguments($call->name, $mixed, $vector,
							$vector->declaration->fields[$list->values]->type_def()));
					}
					return;
				}
				if ($runtime instanceof runtime_factory) {
					$this->collection_transform($call, $runtime, $initializing);
					return;
				}
				$this->runtime_call($call, $runtime);
				return;
			}
			if ($call->generic_arguments !== []) {
				throw new diagnostic($call->source(), $call->byte_start(), 'Type arguments require an authored generic function: ' . $call->name);
			}
			if ($call instanceof ast_named_call && $class === null) throw new diagnostic($call->source(), $call->byte_start(), ast_named_call::UNSUPPORTED_TARGET);
			$builtin = $file->imported_function_target($call->name) === null ? ltrim($call->name, '\\') : null;
			if ($builtin !== null && ($query = layout_query::tryFrom($builtin)) !== null) {
				if ($class !== null) $this->ambiguous_construction($call);
				$this->prepare_layout_query($call, $query);
				return;
			}
			if ($builtin === 'index_positions' && in_array($file->source()->flavor, [flavor::cpp, flavor::php], true)) {
				if ($class !== null) $this->ambiguous_construction($call);
				$ids = $call->arguments[0] ?? null;
				$strategy = $call->arguments[1] ?? null;
				$mode = $strategy instanceof ast_name_expression ? match (str_replace('\\', '::', $strategy->name)) {
					'index_strategy::hash' => 0, 'index_strategy::direct' => 1, default => null,
				} : null;
				if ($mode === null || count($call->arguments) > 2 + $mode || $call instanceof ast_named_call || ($call->unpacked ?? false)) {
					throw new diagnostic($call->source(), $call->byte_start(), 'index_positions requires IDs, index_strategy::hash or index_strategy::direct, and an optional direct byte budget');
				}
				$this->value($ids, $initializing);
				$type = $ids->type_def();
				$published = Type_Resolution::published_collection($type) ?? $type;
				$key = $published instanceof position_index_source ? $published->write_type() : null;
				if ($key === null || !isset(type_registry::POSITION_INDEX_KEYS[$key->name])) {
					throw new diagnostic($ids->source(), $ids->byte_start(), 'index_positions requires an int32, uint32 or int64 ID vector');
				}
				if (!isset($call->root()->type_availability->position_index_keys[$key->name])) {
					throw new diagnostic($ids->source(), $ids->byte_start(), 'Position indexes are unavailable in this collection provider');
				}
				$local = $call->parent;
				if ($local::class !== ast_local_declaration::class || $local->initializer !== $call
					|| !($local->parent instanceof ast_statement_block) || $this->enclosing_lambda !== null
					|| $this->owner->parent->is_async || ast_function_declaration::produces_iterator($this->owner->parent)) {
					throw new diagnostic($call->source(), $call->byte_start(), 'Position index requires a synchronous local initializer');
				}
				if ($mode === 0 && !($ids instanceof ast_name_expression && $ids->local_binding() !== null
					&& ($ids->local_binding()::class === ast_local_declaration::class
						|| ($ids->local_binding() instanceof ast_parameter_declaration && $ids->local_binding()->mode === passing_mode::value)))) {
					throw new diagnostic($ids->source(), $ids->byte_start(), 'Hash position index requires an owned ID vector local');
				}
				$integer = type_registry::integer();
				$strategy->settle_runtime_constant(new runtime_integer_constant($strategy->name, $mode));
				$params = [$type, $integer];
				if (isset($call->arguments[2])) {
					$budget = $call->arguments[2];
					$this->value($budget, $initializing);
					if (!$budget->type_def()->signed_word_scalar()) throw new diagnostic($budget->source(), $budget->byte_start(), 'Direct byte budget requires int64');
					$params[] = $integer;
				}
				$call->settle_runtime(new runtime_function($builtin, $params, new position_index_type($key), 'scpp::index_positions',
					position_index_type::HEADER, const_reference_mask: 1));
				$this->position_indexes[] = $call;
				return;
			}
			$lookup = type_registry::COLLECTION_LOOKUPS[$builtin ?? ''] ?? null;
			if ($lookup !== null) {
				if ($class !== null) $this->ambiguous_construction($call);
				if (count($call->arguments) !== 2) throw new diagnostic($call->source(), $call->byte_start(), $builtin . ' requires a collection and key');
				$receiver = $call->arguments[0];
				$this->value($receiver, $initializing);
				$type = $receiver->type_def();
				if (Collection_Roles::standard($type, Generic_Capabilities::MAP)) {
					$value = $type->application->arguments[0];
					if ($lookup === 'key_presence') {
						$method = $type->application?->weak_cache ? 'live_has' : 'has';
						$has = $this->collection_call($call, $receiver, $method, [$call->arguments[1]], $initializing);
						$call->settle_runtime(new runtime_function($builtin, [$type, $has->arguments[0]->type_def()], type_registry::boolean(), '', ''));
						return;
					}
					if (($lookup === 'shared_lookup' && Resolved_Value::shared_payload($value) !== null)
						|| ($lookup === 'copied_lookup' && self::copied_lookup_available($type, $call->root()->type_availability))) {
						$call->settle_runtime($this->map_lookup($call, $receiver, $call->arguments[1], $initializing));
						return;
					}
				}
				$binding = match ($lookup) {
					'key_presence' => $type instanceof key_presence_type ? $type->presence_function() : null,
					'shared_lookup' => $type instanceof shared_value_lookup_type ? $type->shared_lookup_function() : null,
					'copied_lookup' => $type instanceof key_lookup_type ? $type->lookup_function() : null,
				};
				if ($binding === null) throw new diagnostic($receiver->source(), $receiver->byte_start(), match ($lookup) {
					'key_presence' => $builtin . ' requires a key-presence collection',
					'copied_lookup' => $builtin . ' requires a collection with published optional lookup',
					'shared_lookup' => $builtin . ' requires a hash with shared class values',
				});
				$this->runtime_call($call, $binding, $receiver);
				return;
			}
			if ($builtin === 'mt_join' && (type_registry::HAS_MT_SEGMENTS || $call->root()->type_availability->caller_vector_segment)) {
				if ($class !== null) $this->ambiguous_construction($call);
				$this->joined_batch($call, $initializing);
				return;
			}
			if ($builtin === 'async_wait') {
				$producer = $call->arguments[0] ?? null;
				if (count($call->arguments) !== 1 || !($producer instanceof ast_call_expression)) {
					throw new diagnostic($call->source(), $call->byte_start(), 'async_wait requires one direct async call');
				}
				$this->async_producer($producer, $initializing, dependency_use::async_wait, $call);
				$call->settle_blocking_wait($producer);
				return;
			}
			if ($builtin === 'enum_from_value' || $builtin === 'enum_try_from_value') {
				if ($class !== null) $this->ambiguous_construction($call);
				$nullable = $builtin === 'enum_try_from_value';
				if (count($call->arguments) !== 2 || !($call->arguments[0] instanceof ast_type_marker)) {
					throw new diagnostic($call->source(), $call->byte_start(),
						$builtin . ' requires an enum type marker and one ' . ($nullable ? 'string' : 'integer'));
				}
				$marker = $call->arguments[0];
				$entry = $this->symbols->entry($file->type_key($marker->name));
				$use = $nullable ? dependency_use::enum_try_from_value : dependency_use::enum_from_value;
				$this->dependencies?->watch($entry, $this->owner, $use->value);
				$enum = $entry->declaration();
				if (!($enum instanceof ast_enum_declaration)) throw new diagnostic($marker->source(), $marker->byte_start(), $builtin . ' target must be an enum');
				$string_backing = $enum->definition->backing()->scalar_kind() === value_kind::string;
				if ($nullable && !$string_backing) throw new diagnostic($marker->source(), $marker->byte_start(), $builtin . ' requires a string-backed enum');
				$argument = $call->arguments[1];
				$this->value($argument, $initializing);
				$input = $argument->type_def();
				if ($string_backing) {
					if ($input->scalar_kind() !== value_kind::string) throw new diagnostic($argument->source(), $argument->byte_start(), $builtin . ' requires a string');
				} elseif (!$input->integer_fits_int64()) {
					throw new diagnostic($argument->source(), $argument->byte_start(), $builtin . ' requires an integer');
				}
				$binding = $enum->definition->helper_function($use);
				$conversion = $this->value_argument($argument, $binding->parameters[0]);
				$call->settle_runtime($binding, [$conversion]);
				return;
			}
			if ($builtin === 'enum_value' || $builtin === 'enum_name') {
				if ($class !== null) $this->ambiguous_construction($call);
				if (count($call->arguments) !== 1) throw new diagnostic($call->source(), $call->byte_start(), $builtin . ' requires one enum argument');
				$argument = $call->arguments[0];
				$this->value($argument, $initializing);
				$type = $argument->type_def();
				if (!($type instanceof enum_type_definition)) throw new diagnostic($argument->source(), $argument->byte_start(), $builtin . ' requires an enum');
				$call->settle_runtime($this->enum_projection($type, $builtin === 'enum_name' ? dependency_use::enum_name : dependency_use::enum_value));
				return;
			}
			$operation = match ($builtin) {
				'count' => collection_cardinality::count,
				'empty' => collection_cardinality::empty,
				default => null,
			};
			if ($operation === null) {
				if ($class !== null) {
					$this->construction($call, $class->definition->required, $initializing, $type_symbol);
					return;
				}
				throw new diagnostic($call->source(), $call->byte_start(), 'Unknown function: ' . $call->name);
			}
			if ($class !== null) $this->ambiguous_construction($call);
			if (count($call->arguments) !== 1) {
				throw new diagnostic($call->source(), $call->byte_start(), $operation->name . ' requires one argument');
			}
			$receiver = $call->arguments[0];
			$this->value($receiver, $initializing);
			$type = $receiver->type_def();
			$payload = Resolved_Value::implicit_nullable_payload($type);
			if ($payload instanceof counted_collection_type || ($payload && (Collection_Roles::mask($payload) & Generic_Capabilities::COLLECTION))) {
				$receiver->prepare_member_borrow();
				$type = $receiver->member_type();
			}
			if ($type instanceof record_type_definition && $type->application?->weak_cache) {
				$this->collection_call($call, $receiver, 'live_count', [], $initializing);
				$call->settle_cardinality($operation, $operation === collection_cardinality::empty ? type_registry::boolean() : type_registry::integer());
				return;
			}
			$roles = Collection_Roles::mask($type);
			if ($operation === collection_cardinality::empty && $type->scalar_kind() === value_kind::string
				&& $receiver instanceof ast_index_expression && $receiver->receiver instanceof ast_index_expression
				&& !$receiver->member_borrow && self::native_probe_path($receiver)) {
				$call->settle_cardinality($operation, type_registry::boolean(), project: true);
				return;
			}
			if ($operation === collection_cardinality::empty && $receiver instanceof ast_index_expression
				&& $receiver->receiver instanceof ast_index_expression && self::projectable_path($receiver)
				&& ($type->scalar_kind() === value_kind::string || ($roles & Generic_Capabilities::COLLECTION))) {
				$this->prepare_projection($receiver);
				if ($roles & Generic_Capabilities::COLLECTION) $this->collection_call($call, $receiver, 'size', [], $initializing);
				$call->settle_cardinality($operation, type_registry::boolean(), project: true);
				return;
			}
			if ($roles & Generic_Capabilities::COLLECTION) {
				$this->collection_call($call, $receiver, 'size', [], $initializing);
				$call->settle_cardinality($operation, $operation === collection_cardinality::empty ? type_registry::boolean() : type_registry::integer());
				return;
			}
			$result = $type instanceof counted_collection_type ? $type->cardinality_result($operation) : null;
			if ($result === null) {
				$message = $operation === collection_cardinality::empty
					? 'empty requires a string or collection' : 'count requires a type that supports counting';
				throw new diagnostic($receiver->source(), $receiver->byte_start(), $message);
			}
			$call->settle_cardinality($operation, $result);
			return;
		}
		$this->source_call($call, $symbol, $function, $initializing, async_use: $async_use);
	}

	/** Check the exact projected place for a synchronous call. A value copy cannot become a borrow. */
	private function bind_projection(ast_expression $argument, type_definition $type, bool $readonly): bool
	{
		$live = ast_writable_element::projection($argument);
		if ($live === null && self::projection_root($argument) === null) return false;
		$base = $argument;
		if ($argument instanceof ast_field_expression && $argument->field_access === record_access::inline) {
			$base = $argument->record_field_root()->receiver;
			$field = Readonly_Access::field($argument);
			if ($field->storage_type() !== $type || $field->type_def() !== $type || !Element_Provider::borrowable_leaf($type)) return false;
		} elseif (!$argument instanceof ast_index_expression || !Element_Provider::writable_product($type)) return false;
		if ($argument->type_def() !== $type) return false;
		if ($base instanceof ast_index_expression && !$this->prepare_inline_slot($base)) return false;
		if (!$readonly) Readonly_Access::write($argument, borrow: $live);
		if ($argument instanceof ast_field_expression) {
			$argument->prepare_call_borrow();
			$argument->select_access($readonly ? expression_access::readonly_slot : expression_access::mutable_slot);
		}
		return true;
	}

	/** Borrow a checked element only when the method cannot reach and relocate its enclosing collection. */
	private function prepare_inline_method_receiver(ast_call_expression $call, ast_function_declaration $method, ast_expression $receiver): void
	{
		while ($receiver instanceof ast_field_expression && $receiver->field_access === record_access::inline) $receiver = $receiver->receiver;
		$live = ast_writable_element::projection($receiver);
		if ($live === null && (!$receiver instanceof ast_index_expression || !self::checked_indexed_read($receiver))) return;
		$root = self::projection_root($receiver);
		if (!$method->supports_scoped_borrow() || ($live === null && ($root === null || !$this->prepare_inline_slot($receiver)))) {
			throw new diagnostic($receiver->source(), $receiver->byte_start(), 'Indexed method receiver requires stable collection storage');
		}
		$proof = new Storage_Stability(storage_interval::invocation, $receiver, $this->dependencies !== null);
		foreach ($call->arguments as $index => $argument) {
			$slot = $call->named->slots[$index] ?? $index;
			if (!$proof->value($argument) || !$proof->conversion($call->conversion($index))
				|| ($method->parameters[$slot]->mode ?? null) !== passing_mode::value) {
				throw new diagnostic($argument->source(), $argument->byte_start(), 'Cannot prove the indexed method receiver survives the call');
			}
		}
		$this->check_borrow_defaults($call, $method, $proof);
		if ($live !== null || $root === record_access::checked_shared) $this->require_projection_call($call);
		$proof->publish($this->owner, $this->dependencies);
		if ($live !== null) $call->borrow_iteration($live);
	}

	/** Select type arguments before binding values against the concrete callable. */
	private function generic_call(ast_call_expression $call, symbol_entry $family, ast_function_declaration $template, ?string $initializing): void
	{
		if ((!$call instanceof ast_named_call && !$template->accepts_argument_count(count($call->arguments))) || ($call->unpacked ?? false)) {
			throw new diagnostic($call->source(), $call->byte_start(), 'Incorrect positional arguments for generic function: ' . $call->name);
		}
		$written = $call->generic_arguments;
		$arity = count($template->generic_parameters);
		if ($written !== [] && count($written) !== $arity) {
			throw new diagnostic($call->source(), $call->byte_start(), 'Incorrect type argument count for generic function: ' . $call->name);
		}
		$prepared = null;
		$from_vector = $arity === 1 && Generic_Functions::infers_from_vector($template);
		if ($from_vector) {
			$prepared = self::first_generic_operand($call, $template) ?? throw new \LogicException('Missing required vector operand');
			$this->value($prepared, $initializing);
			$element = Generic_Functions::vector_element($prepared->type_def());
			if ($element === null) throw new diagnostic($prepared->source(), $prepared->byte_start(), 'Generic function requires a typed vector');
			if ($written !== [] && Type_Resolution::named($written[0], $this->symbols, $this->owner->scope->namespace, $this->owner, $this->dependencies, allow_owned_callable: true) !== $element) {
				throw new diagnostic($written[0]->source(), $written[0]->byte_start(), 'Explicit type argument must match vector element type ' . $element->name);
			}
			$arguments = [$element];
		} elseif ($written !== []) {
			$arguments = [];
			foreach ($written as $type) {
				$arguments[] = Type_Resolution::named($type, $this->symbols, $this->owner->scope->namespace, $this->owner, $this->dependencies, allow_owned_callable: true)
					?? throw new diagnostic($type->source(), $type->byte_start(), 'Unknown or unsupported type: ' . $type->spelling());
			}
		} else {
			if ($arity !== 1) {
				throw new diagnostic($call->source(), $call->byte_start(), 'Generic function requires explicit type arguments: ' . $call->name);
			}
			$prepared = $this->infer_first_generic_argument($call, $template, $initializing);
			$arguments = [$prepared->type_def()];
		}
		foreach (array_values($template->generic_parameters) as $position => $flags) {
			if (self::inline_mixed_move_binding($template, $arguments[$position], $flags)) continue;
			$site = $prepared ?? $written[$position];
			$this->require_generic_capabilities($arguments[$position], $site, $flags, $template instanceof library_generic ? $call->source()->flavor : $template->source()->flavor);
			if ($template instanceof library_generic && !$arguments[$position] instanceof generic_parameter_type) {
				foreach ($template->shared_plan->ranges[$position] ?? [] as $requirement)
					$requirement->at($site)->check($arguments[$position]);
			}
		}
		if ($this->owner->parent === $template && $arguments !== array_values($template->generic_arguments)) {
			throw new diagnostic($call->source(), $call->byte_start(), 'Recursive generic calls cannot change the type argument: func:' . $template->name());
		}
		$target = $this->dependencies->generic_functions(true)->request($this->owner, $family, $template, $arguments, $this->symbols, $this->dependencies, $call);
		$binding = $target instanceof generic_call_binding ? $target : null;
		if ($binding === null) $this->dependencies->watch($target, $this->owner);
		$conversions = $this->bind_arguments($call, $binding ? $template : $target->declaration(), $initializing, $prepared, $binding);
		if ($prepared !== null) $this->require_inferred_arguments($call, $template, $arguments[0], $from_vector);
		$call->settle_function($target, $conversions);
		$this->requirements?->owner_use($call->type_def());
	}

	/** Check the selected binding at its source occurrence and watch the nominal contract it relies on. */
	private function require_generic_capabilities(type_definition $element, ast_node $type_site, int $flags /** int64 */, flavor $flavor): void
	{
		$record = Resolved_Value::declared_record($element);
		if ($record !== null) {
			$this->dependencies?->watch($this->symbols->entry($record->declaration->symbol_key()), $this->owner);
		}
		Generic_Capabilities::require_argument($element, $type_site, $flags, 'Generic argument', $flavor);
	}

	/** Prepare the first argument independently so binding can reuse the same expression facts. */
	private function infer_first_generic_argument(ast_call_expression $call, ast_function_declaration $template,
		?string $initializing): ast_expression
	{
		$first = $template->parameters[0] ?? null;
		$argument = self::first_generic_operand($call, $template);
		if ($first?->mode !== passing_mode::value || $argument === null
			|| !Generic_Functions::bare_type($first->type_reference, array_key_first($template->generic_parameters))) {
			$kind = $call->receiver === null ? 'function' : 'method';
			throw new diagnostic($call->source(), $call->byte_start(), 'Generic ' . $kind . ' requires an explicit type argument: ' . $call->name);
		}
		if ($argument instanceof ast_collection_literal) {
			throw new diagnostic($argument->source(), $argument->byte_start(), 'A collection literal requires an explicit type argument: ' . $call->name);
		}
		$this->value($argument, $initializing);
		if ($argument->type_def()->scalar_kind() === value_kind::null) {
			throw new diagnostic($argument->source(), $argument->byte_start(), 'A null argument requires an explicit type argument: ' . $call->name);
		}
		return $argument;
	}

	/** Require bare binder inputs to have the inferred type even when a value conversion exists. */
	private function require_inferred_arguments(ast_call_expression $call, ast_function_declaration $signature,
		type_definition $element, bool $from_vector = false): void
	{
		foreach ($call->arguments as $index => $operand) {
			$parameter = $signature->parameters[$call->named->slots[$index] ?? $index] ?? null;
			if (!Generic_Functions::bare_type($parameter?->type_reference, array_key_first($signature->generic_parameters))) continue;
			if ($operand->type_def() !== $element) {
				$expected = $from_vector ? 'exact vector element type ' : 'type inferred from the first argument, ';
				throw new diagnostic($operand->source(), $operand->byte_start(), 'Generic argument must have the ' . $expected . $element->name);
			}
		}
	}

	/** Resolve declaration operands without preparing them as executable expressions. */
	private function prepare_layout_query(ast_call_expression $call, layout_query $query): void
	{
		$type_name = $call->arguments[0] ?? null;
		$php = $call->source()->flavor === flavor::php;
		if (count($call->arguments) !== ($query->takes_field() ? 2 : 1)
			|| !($type_name instanceof ast_type_marker || ($type_name instanceof ast_name_expression && (!$php || $type_name->constant_only)))) {
			throw new diagnostic($call->source(), $call->byte_start(), $query->value . ' requires a record type name'
				. ($query->takes_field() ? ' and a field name' : ''));
		}
		$entry = $this->symbols->entry($call->lexical_root()->type_key($type_name->name));
		$this->dependencies?->watch($entry, $this->owner);
		$record = $entry->declaration();
		if (!$record instanceof ast_record_declaration || $record instanceof ast_generic_record_declaration
			|| $record->kind === record_kind::interface_type) {
			throw new diagnostic($type_name->source(), $type_name->byte_start(), $query->value . ' requires a concrete record');
		}
		$field = null;
		if ($query->takes_field()) {
			$name = $call->arguments[1];
			if ($name instanceof ast_name_expression && (!$php || $name->constant_only)) $field = $record->fields[$name->name] ?? null;
			if ($field === null || $field->is_private || $field->is_protected) {
				throw new diagnostic($name->source(), $name->byte_start(), $query->value . ' requires a direct public instance field');
			}
		}
		if ($query === layout_query::offset) {
			$restricted = $record->base_reference !== null || $record->definition->polymorphic();
			if (!$restricted) {
				foreach ($record->fields as $member) {
					if (!$member->is_private && !$member->is_protected) continue;
					$restricted = true;
					break;
				}
			}
			if ($restricted) throw new diagnostic($type_name->source(), $type_name->byte_start(), 'layout_offsetof requires a public-field layout without inheritance or polymorphism');
		}
		$call->settle_runtime(new layout_query_function($query, $record->definition, $field));
	}

	private function ambiguous_construction(ast_call_expression $call): never
	{
		throw new diagnostic($call->source(), $call->byte_start(), 'Ambiguous Python call: both function and class named ' . $call->name);
	}

	/** Read the called type attached to this prepared static body. */
	private function called_record(ast_node $site, string $operation): ast_record_declaration
	{
		$record = $this->owner->parent->instance?->called->declaration();
		if ($record instanceof ast_record_declaration) return $record;
		throw new diagnostic($site->source(), $site->byte_start(), $operation . ' requires a called type in a static method');
	}

	/** Exact type-qualified calls require a method; ambiguous namespace paths may continue lookup. */
	private function qualified_call(ast_call_expression $call, string $qualified, ?string $initializing, bool $required): bool
	{
		$late = $call->qualifier === call_qualifier::called_type;
		if ($late) {
			$record = $this->called_record($call, 'Late-static call');
			$name = $call->name;
		} else {
			$separator = strrpos($qualified, '::');
			$written_type = substr($qualified, 0, $separator);
			$type_symbol = $this->symbols->entry($call->lexical_root()->type_key($written_type));
			$this->dependencies?->watch($type_symbol, $this->owner);
			$record = $type_symbol->declaration();
			$name = substr($qualified, $separator + 2);
			if ($record === null) {
				$core = Type_Resolution::core_class($call->lexical_root(), $written_type);
				if ($core !== null && $name === $core->factory->name()) {
					$this->runtime_call($call, $core->factory);
					return true;
				}
			}
		}
		if ($record instanceof ast_payload_enum_declaration) {
			$case = $record->variants[$name] ?? throw new diagnostic($call->source(), $call->byte_start(), 'Unknown enum case: ' . $qualified);
			if (!$case->payloads || $call instanceof ast_named_call || $call instanceof ast_unpacked_call || count($call->arguments) !== count($case->payloads)) {
				throw new diagnostic($call->source(), $call->byte_start(), 'Incorrect payload arguments for ' . $qualified);
			}
			$conversions = [];
			foreach ($case->payloads as $position => $payload) {
				$argument = $call->arguments[$position];
				$this->value($argument, $initializing, destination: $payload->type);
				$conversions[] = $payload->type->prepare_conversion($argument, conversion_context::value_argument);
			}
			$call->settle_payload_case($case, $record->definition, $conversions);
			return true;
		}
		if ($record instanceof ast_record_declaration) {
			$symbol = $record->definition->method_symbol($name, $this->symbols, $this->owner, $this->dependencies, $call);
		}
		else {
			$member = $record instanceof ast_enum_declaration ? $record->name() . '::' . $name
				: Source_Names::resolve($qualified, $this->owner->scope->namespace);
			$symbol = $this->symbols->entry('method:' . $member);
			$this->dependencies?->watch($symbol, $this->owner);
		}
		$method = $symbol?->declaration();
		if (!($method instanceof ast_function_declaration)) {
			if ($name === 'decode' && $record instanceof ast_record_declaration && $record->is_data
				&& ($cursor = $call->lexical_root()->type_availability->json_cursor_decode()) !== null) {
				$tree = $call->lexical_root()->type_availability->json_cursor_decode(tree: true);
				$nested = $tree !== null && self::needs_json_tree($record);
				$reader = $this->project_runtime_call($call, $nested ? $tree : $cursor);
				$contract = new json_decoder_contract('', nominal_text: $reader);
				$this->runtime_call($call, $this->decode_binding($record, $contract, $call, true, $reader, true, $nested));
				return true;
			}
			if ($name === 'decode' && $record instanceof ast_record_declaration && $record->is_data
				&& $call->lexical_root()->type_availability->allows_type('runtime-json', 'json_pull_reader')
				&& type_registry::resolve('json_pull_reader') !== null) {
				$contract = runtime_functions::resolve('php:func:json_decode_as');
				if ($contract instanceof json_decoder_contract) {
					$this->runtime_call($call, $this->decode_binding($record, $contract, $call, true));
					return true;
				}
			}
			if ($late) throw new diagnostic($call->source(), $call->byte_start(), 'Unknown static method: ' . $record->name() . '::' . $name);
			if ($record instanceof ast_record_declaration && $call->source()->flavor === flavor::cpp) {
				throw new diagnostic($call->source(), $call->byte_start(), 'Unknown type-qualified method: ' . $qualified);
			}
			if ($required) throw new diagnostic($call->source(), $call->byte_start(), 'Unknown static method: ' . $qualified);
			return false;
		}
		if ($method->is_static && $method->is_abstract) throw new diagnostic($call->source(), $call->byte_start(), 'Static interface call requires a concrete qualifier');
		if (!$method->is_static && !$late && $record instanceof ast_record_declaration && $call->source()->flavor === flavor::cpp) {
			$this->ancestor_call($call, $name, $record->definition, $initializing, $symbol);
			return true;
		}
		if (!$method->is_static) throw new diagnostic($call->source(), $call->byte_start(), 'Instance method requires a receiver: ' . $method->name());
		$this->source_call($call, $symbol, $method, $initializing, called: $record);
		return true;
	}

	/** Watch the lexical base selection even when the member lookup fails. */
	private function lexical_base(ast_expression $syntax, string $operation): record_type_definition
	{
		$context = $this->owner->parent->parent;
		if (!($context instanceof ast_record_declaration)) throw new diagnostic($syntax->source(), $syntax->byte_start(), $operation . ' requires a declaring record');
		$this->dependencies?->watch($this->symbols->entry($context->symbol_key()), $this->owner);
		return $context->definition->base() ?? throw new diagnostic($syntax->source(), $syntax->byte_start(), $operation . ' requires a base type');
	}

	/** Select the ancestor declaration before applying instance-specific receiver checks. */
	private function ancestor_call(ast_call_expression $call, string $name, ?record_type_definition $lookup, ?string $initializing, ?symbol_entry $selected = null): void
	{
		if ($lookup === null) {
			$lookup = $this->lexical_base($call, 'Ancestor call');
		}
		else {
			$context = $this->owner->parent->parent;
			if (!($context instanceof ast_record_declaration)) throw new diagnostic($call->source(), $call->byte_start(), 'Instance method requires a receiver: ancestor call has no current instance');
			for ($type = $context->definition; $type !== null; $type = $type->base()) {
				$this->dependencies?->watch($this->symbols->entry($type->declaration->symbol_key()), $this->owner);
			}
			if ($lookup === $context->definition || !$context->definition->derives_from($lookup)) {
				throw new diagnostic($call->source(), $call->byte_start(), 'Instance method requires a receiver: ancestor qualification must name a strict base type');
			}
		}
		$symbol = $selected ?? $lookup->method_symbol($name, $this->symbols, $this->owner, $this->dependencies, $call);
		$method = $symbol?->declaration();
		if (!($method instanceof ast_function_declaration) || $method->is_constructor()) {
			throw new diagnostic($call->source(), $call->byte_start(), 'Unknown ancestor method: ' . $name);
		}
		if ($method->is_static) {
			$this->source_call($call, $symbol, $method, $initializing, called: $lookup->declaration);
			return;
		}
		if ($this->enclosing_lambda !== null) $this->borrow_receiver($call);
		if ($this->owner->parent->is_static) throw new diagnostic($call->source(), $call->byte_start(), 'Instance method requires a receiver: ancestor call has no current instance');
		if ($this->initializing_base) throw new diagnostic($call->source(), $call->byte_start(), 'Current instance is unavailable during base initialization');
		if ($method->is_abstract) throw new diagnostic($call->source(), $call->byte_start(), 'Cannot call an abstract ancestor implementation');
		$this->constructor_initialization?->complete($call);
		$this->source_call($call, $symbol, $method, $initializing, true);
	}

	/** Standalone preparation has no subscription to retain. */
	private function access_watcher(): ?dependency_watcher
	{
		return $this->dependencies === null ? null : $this->owner;
	}

	/** An inline box needs a qualified lexical or cooperative frame lifetime. */
	private function require_inline_box_body(type_definition $type, ast_node $site): void
	{
		if (!$type instanceof inline_box_type_definition) return;
		$function = $this->owner->parent;
		$boxed_lambda = $type === $this->boxed_transform_locals
			|| ($this->regex_box_locals && $type === type_registry::resolve('mixed'));
		$cooperative_box = $function->is_async && async_task_binding::cooperative_words()
			&& inline_box_type_definition::has_private_packed_history();
		if (($function->is_async && !$cooperative_box) || ast_function_declaration::produces_iterator($function)
			|| ($this->enclosing_lambda !== null && !$boxed_lambda)) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Inline boxed scalar storage requires a synchronous body without yields or callbacks');
		}
	}

	/** Shared positional admission, conversions and reference invalidation for source calls. */
	private function source_call(ast_call_expression $call, symbol_entry $symbol, ast_function_declaration $function, ?string $initializing, bool $ancestor_dispatch = false, ?ast_method_owner $called = null, ?dependency_use $async_use = null, ?ast_expression $inferred = null, ?generic_call_binding $binding = null): void
	{
		if ($function->is_generic_template() && $function->generic_method_source() === null) {
			throw new diagnostic($call->source(), $call->byte_start(), 'Generic functions require direct calls');
		}
		if ($function->is_async && $async_use === null) throw new diagnostic($call->source(), $call->byte_start(), 'Async call requires await');
		if ($function->is_destructor()) throw new diagnostic($call->source(), $call->byte_start(), 'Explicit destructor invocation is forbidden');
		$context = $this->owner->parent->parent;
		$result = $binding?->return_type_def() ?? $function->return_type_def();
		$this->require_inline_box_body($result, $call);
		if ($result instanceof record_type_definition) $this->require_inline_cleanup($result, $call);
		$receiver = null;
		if ($function->is_protected && !$function->is_static) {
			$receiver = $ancestor_dispatch && $context instanceof ast_record_declaration ? $context->definition : $call->receiver?->member_type();
			$receiver = $receiver?->receiver_record();
		}
		$function->require_access($context, $call, $receiver, $this->access_watcher());
		if (($called !== null || $ancestor_dispatch) && $call instanceof ast_named_call) {
			$this->dependencies?->watch($symbol, $this->owner, Dependency_Watches::PARAMETER_NAMES);
		}
		$unique = $function->has_receiver() && $call->receiver !== null && Resolved_Value::storage_mode($call->receiver->type_def()) === value_storage_mode::unique;
		if ($unique && !($call->receiver instanceof ast_call_expression && $call->receiver->reference_origin() === null)) {
			$conversions = $this->with_unique_borrow($call->receiver, $call,
				fn() => $this->bind_arguments($call, $function, $initializing, $inferred, $binding));
		} else $conversions = $this->bind_arguments($call, $function, $initializing, $inferred, $binding);
		if ($inferred !== null) $this->require_inferred_arguments($call, $function, $inferred->type_def());
		if ($function->is_direct_final_method()) {
			if ($this->enclosing_lambda === null) $this->dependencies?->watch_call($symbol, $this->owner);
			else $this->dependencies?->closure_call($this->enclosing_lambda, $symbol);
		}
		$instance = null;
		if ($called !== null && $this->dependencies !== null) {
			$forwarded = $call->qualifier === call_qualifier::ordinary ? null : $this->owner->parent->instance?->called;
			$instance = $this->dependencies->static_call($this->owner, $symbol,
				$forwarded ?? $this->symbols->entry($called->symbol_key()));
			$this->dependencies->closure_call($this->enclosing_lambda ?? $this->owner, $instance);
		}
		if ($function->is_async) {
			$this->dependencies?->watch($symbol, $this->owner, $async_use->value);
		}
		$call->settle_function($binding ?? $symbol, $conversions, $ancestor_dispatch, $instance);
		if ($function->has_receiver() && ($ancestor_dispatch || $call->receiver instanceof ast_this_expression)) {
			if ($this->enclosing_lambda !== null || $this->owner->parent->is_constructor() || $this->owner->parent->is_destructor()) {
				$this->owner->unavailable_receiver_calls[] = $call;
			} else {
				$this->owner->receiver_calls[] = $call;
			}
		} elseif ($call->receiver_access === record_access::inline || $call->receiver_access === record_access::checked_inline) {
			$this->owner->unavailable_receiver_calls[] = $call;
		}
	}

	/** Inline and shared construction use the same published signature and argument checks. */
	private function construction(ast_invocation_expression $site, type_definition $type, ?string $initializing,
		?symbol_entry $target = null): void
	{
		$payload = Resolved_Value::record_layout($type);
		$allocated = $payload !== null && $payload !== $type;
		if ($allocated && $site instanceof ast_struct_default) $payload = null;
		if (!$site instanceof ast_base_initialization) $payload?->require_complete_value($site, $allocated);
		if ($payload?->declaration->archive_projection) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Archived field projection requires a provider value');
		}
		if ($payload?->declaration instanceof ast_payload_enum_declaration) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Construct a payload enum through a named case');
		}
		$constructor = $payload?->constructor();
		if ($constructor === null && $site instanceof ast_data_construction) {
			$site->settle_construction($type, $this->bind_arguments($site, $payload->declaration->data_constructor, $initializing));
			return;
		}
		if ($constructor === null && $payload?->requires_constructor_inputs()) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Record requires named data inputs: ' . $payload->name);
		}
		if ($constructor === null && $site->arguments !== []) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Only zero-argument initialization is available for ' . $type->name);
		}
		if ($constructor !== null) {
			$this->dependencies?->watch($this->symbols->entry($constructor->symbol_key()), $this->owner,
				isset($site->named) ? Dependency_Watches::PARAMETER_NAMES : 0);
			$constructor->require_access($this->owner->parent->parent, $site, watcher: $this->access_watcher());
		}
		$conversions = $constructor === null ? [] : $this->bind_arguments($site, $constructor, $initializing);
		if ($site instanceof ast_base_initialization && $site->named?->reordered()) {
			$this->dependencies?->watch($this->symbols->entry($constructor->symbol_key()), $this->owner, dependency_use::reordered_base->value);
		}
		if ($site instanceof ast_call_expression) {
			$site->settle_construction($target, $type, $conversions);
		}
		else $site->settle_construction($type, $conversions);
	}

	/** Base arguments use the ordinary call boundary, before the current instance becomes available. */
	private function base_initialization(ast_base_initialization $site): void
	{
		$record = $this->owner->parent->parent;
		$base = $record->definition->base();
		$this->dependencies?->watch($this->symbols->entry($record->symbol_key()), $this->owner);
		if ($base === null) {
			if ($site->explicit) throw new diagnostic($site->source(), $site->byte_start(), 'Base initialization requires a base');
			// A C++ colon edge can resolve to an interface: omitted base initialization then does no work.
			$site->settle_construction(type_void::instance(), []);
			return;
		}
		if ($site->target !== null) {
			$target = Type_Resolution::named($site->target, $this->symbols, $record->namespace, $this->owner, $this->dependencies);
			if (($payload = Resolved_Value::shared_payload($target)) !== null && !Resolved_Value::allows_absence($target)) $target = $payload;
			if ($target !== $base) throw new diagnostic($site->source(), $site->byte_start(), 'Initializer must select the immediate base');
		}
		if ($site->explicit && $base->constructor() === null) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Explicit parent call requires an authored base constructor');
		}
		$this->initializing_base = true;
		try {
			$this->construction($site, $base, null);
		} finally {
			$this->initializing_base = false;
		}
	}

	/** Value temporaries and inferred copies watch the payload even when its name is absent at the call site. */
	private function require_inline_cleanup(record_type_definition $type, ast_node $site): void
	{
		$this->dependencies?->watch($this->symbols->entry($type->declaration->symbol_key()), $this->owner);
		$type->require_destruction($site);
	}

	/** A concrete source can leave the destination union after an ancestry edit. */
	private function watch_union_source(ast_expression $value): void
	{
		$this->watch_shared_record($value->type_def());
	}

	/** An ancestry edit can change the conversion selected for a stored shared owner. */
	private function watch_shared_record(type_definition $source): ?record_type_definition
	{
		$record = Resolved_Value::shared_payload($source);
		if ($record !== null) {
			$this->dependencies?->watch($this->symbols->entry($record->declaration->symbol_key()), $this->owner);
		}
		return $record;
	}

	/** The typed PHP membership slice compares exact scalar elements with their published equality. */
	private function collection_membership(ast_call_expression $call): void
	{
		if ($call instanceof ast_named_call) throw new diagnostic($call->source(), $call->byte_start(), ast_named_call::UNSUPPORTED_TARGET);
		$count = count($call->arguments);
		if ($count !== 2 && $count !== 3) throw new diagnostic($call->source(), $call->byte_start(), 'in_array requires a needle, a collection and an optional strict flag');
		[$needle, $source] = $call->arguments;
		$this->value($needle);
		$type = $needle->type_def();
		$destination = $source instanceof ast_collection_expression ? Type_Resolution::standard_collection('vector', $type, null,
			$call, $this->symbols, $this->owner, $this->dependencies) ?? Type_Resolution::collection('vector', $type, null) : null;
		$this->value($source, destination: $destination);
		$input = $source->type_def();
		$origin = $input instanceof record_type_definition ? $input->application?->origin : null;
		$family = $origin?->standard_family;
		$standard = $family !== null;
		$fixed_bytes = Generic_Policy::projected_locals() && $input instanceof fixed_array_type
			&& self::byte_scalar($input->iteration_value_type());
		if (Generic_Policy::projected_locals() && !$fixed_bytes
			&& (!$standard || $origin->root()->type_availability->source_collection !== $family)) {
			throw new diagnostic($source->source(), $source->byte_start(), 'in_array requires a canonical vector, hash or fixed byte row in Runtime 2');
		}
		$element = $standard ? $input->application->arguments[0] : ($input instanceof collection_value_source ? $input->iteration_value_type() : null);
		if ($type !== $element || $type->scalar_kind() === null
			|| $type->calculation(binary_operator::equal, $type, $call->source()->flavor)?->scalar_kind() !== value_kind::boolean) {
			throw new diagnostic($call->source(), $call->byte_start(), 'in_array requires value traversal with a matching comparable scalar needle');
		}
		$parameters = [$type, $input];
		if ($count === 3) {
			$flag = $call->arguments[2];
			$this->value($flag);
			if ($flag->type_def()->scalar_kind() !== value_kind::boolean) throw new diagnostic($flag->source(), $flag->byte_start(), 'in_array strict flag requires bool');
			$parameters[] = type_registry::boolean();
		}
		$this->retain_member_place($source);
		if ($standard || $fixed_bytes) {
			$this->standard_scan($call, $source, null, null, false);
			return;
		}
		$call->settle_runtime(new collection_membership_function('in_array', $parameters, type_registry::boolean(), '::scpp::detail::any_value', 'scpp/collection_scan.hpp'));
	}

	/** Select a concrete traversal and result using the settled input and callback types. */
	private function collection_transform(ast_call_expression $call, runtime_factory $operation, ?string $initializing): void
	{
		if ($call instanceof ast_named_call) throw new diagnostic($call->source(), $call->byte_start(), ast_named_call::UNSUPPORTED_TARGET);
		$implicit_filter = $operation === runtime_factory::array_filter && count($call->arguments) === 1;
		if (!$implicit_filter && count($call->arguments) !== 2) throw new diagnostic($call->source(), $call->byte_start(), $operation->name . ' requires a collection and a callback');
		$source_index = $operation->collection_source_index();
		$callback_first = $source_index === 1;
		$source = $call->arguments[$source_index];
		$callback = $call->arguments[1 - $source_index] ?? null;
		$this->value($source, $initializing);
		$input = $source->type_def();
		$filter = in_array($operation, [runtime_factory::array_filter, runtime_factory::collection_filter, runtime_factory::sequence_filter, runtime_factory::keyed_filter], true);
		$boxed = $input instanceof inline_box_type_definition && inline_box_type_definition::has_private_packed_history()
			&& in_array($operation, [runtime_factory::array_filter, runtime_factory::collection_filter, runtime_factory::array_map, runtime_factory::collection_map], true);
		$output = $input;
		$roles = Collection_Roles::mask($input);
		$family = $roles & Generic_Capabilities::ELEMENT_ACCESS;
		$admitted = $family ? match ($operation) {
			runtime_factory::sequence_map, runtime_factory::sequence_filter => $roles & Generic_Capabilities::POSITIONAL,
			runtime_factory::keyed_map, runtime_factory::keyed_filter => $roles & Generic_Capabilities::MAP,
			default => true,
		} : match ($operation) {
			runtime_factory::array_map => $input instanceof map_source,
			runtime_factory::collection_map => $input instanceof collection_map_source,
			runtime_factory::sequence_map => $input instanceof sequence_map_source,
			runtime_factory::keyed_map => $input instanceof keyed_map_source,
			runtime_factory::array_filter => $input instanceof subset_source,
			runtime_factory::collection_filter => $input instanceof collection_filter_source,
			runtime_factory::sequence_filter => $input instanceof sequence_filter_source,
			runtime_factory::keyed_filter => $input instanceof keyed_filter_source,
		};
		if (!$admitted && !$boxed) throw new diagnostic($source->source(), $source->byte_start(), 'Unsupported collection for ' . $operation->name);
		$element = $family ? $input->application->arguments[0] : $input->iteration_value_type();
		// The PHP helpers on fixed bytes use the existing bounded scan and its installed result provider.
		$fixed = $input instanceof fixed_array_type
			&& isset($call->root()->type_availability->standard_collections[$filter ? 'hash' : 'vector']);
		$fixed_bytes = Generic_Policy::projected_locals() && $fixed && self::byte_scalar($element)
			&& ($operation === runtime_factory::array_filter || $callback_first);
		$named_dense = $named_keyed = $dense_record_map = $named_int_map_input = $inline_filter_input = $lexical_record_filter = false;
		if (Generic_Policy::projected_locals() && !$fixed_bytes && !$boxed) {
			$arguments = $input instanceof published_collection_application ? $input->source_arguments() : null;
			$key = $arguments?->collection_key();
			$dense = $arguments && $key === null && ($roles & Generic_Capabilities::POSITIONAL);
			$keyed = $key !== null && ($roles & Generic_Capabilities::MAP);
			$named = $callback instanceof ast_callable_reference;
			$named_dense = $named && $dense && in_array($operation, [runtime_factory::collection_filter,
				runtime_factory::sequence_filter, runtime_factory::collection_map, runtime_factory::sequence_map], true);
			$dense_record_map = $dense && in_array($operation, [runtime_factory::array_map,
				runtime_factory::sequence_map, runtime_factory::collection_map], true);
			$named_keyed = $named && $keyed && in_array($operation, [runtime_factory::collection_filter,
				runtime_factory::keyed_filter, runtime_factory::collection_map, runtime_factory::keyed_map], true);
			$lexical_filter = $filter && $callback instanceof ast_lambda_expression
				&& !$callback->explicit_receiver && !ast_function_declaration::produces_iterator($this->owner->parent);
			$inline_filter = $lexical_filter && $callback->captures === [];
			$inline_dense = $inline_filter && $dense
				&& in_array($operation, [runtime_factory::collection_filter, runtime_factory::sequence_filter], true);
			$lexical_record_filter = $lexical_filter && $dense
				&& in_array($operation, [runtime_factory::collection_filter, runtime_factory::sequence_filter], true)
				&& self::runtime_scalar_transform_record($element)
				&& !($element->storage_facts() & Value_Storage::AUTHORED_DROP_MASK);
			$inline_keyed = $inline_filter && $keyed
				&& in_array($operation, [runtime_factory::collection_filter, runtime_factory::keyed_filter], true);
			$identity_key = ($named_keyed || $inline_keyed) && $key !== null && self::runtime_required_class_transform_element($key)
				&& Collection_Transport::matches('transform', 'identity_values', $element);
			$inline_filter_input = ($inline_dense && self::runtime_dense_transform_element($element, inline_filter: true))
				|| ($inline_keyed && $identity_key);
			$scan_roles = Generic_Capabilities::ELEMENT_ACCESS | Generic_Capabilities::POSITIONAL | Generic_Capabilities::APPEND;
			$positional_filter = $filter && in_array($operation, [runtime_factory::collection_filter, runtime_factory::sequence_filter], true)
				&& ($roles & $scan_roles) === $scan_roles
				&& Element_Provider::range($element) && $element->supports_collection_copy()
				&& !Resolved_Value::allows_absence($element)
				&& Type_Resolution::callback_component($element)
				&& Type_Resolution::lexical_value_transport($element);
			$qualified_input = $positional_filter || ($named_dense && (self::runtime_dense_transform_element($element)
					|| ($filter && self::runtime_scalar_transform_record($element))))
				|| ($named_keyed && Collection_Transport::matches('transform', 'shared_value_keys', $key) && self::runtime_required_class_transform_element($element))
				|| $inline_filter_input || $lexical_record_filter;
			$named_int_map_input = !$filter && ($qualified_input || $identity_key);
			if ((!$dense && !$keyed)
				|| (!$identity_key && $key !== null && $key->scalar_kind() !== value_kind::string && !type_registry::is_numeric_scalar($key))
				|| (!$qualified_input && !self::runtime_scalar_transform_element($element))) {
				throw new diagnostic($source->source(), $source->byte_start(), $operation->name . ' requires a canonical scalar vector or hash in Runtime 2');
			}
		}
		if ($filter && !$family && !$fixed_bytes && !$boxed) {
			$preserve_keys = $operation === runtime_factory::array_filter || $input instanceof keyed_filter_source;
			if ($operation === runtime_factory::array_filter) $output = $input->subset_result_type();
			if ($preserve_keys && !$output instanceof keyed_result_builder) {
				throw new diagnostic($source->source(), $source->byte_start(), 'Unavailable keyed filter result');
			}
			if (!$output instanceof entry_result_builder) {
				throw new diagnostic($source->source(), $source->byte_start(), 'Unavailable filter result builder');
			}
		}
		if ($implicit_filter) {
			if ($boxed || !$element->supports_scalar_condition()) {
				throw new diagnostic($source->source(), $source->byte_start(), 'array_filter requires a callback for this element type');
			}
			$this->retain_member_place($source);
			if ($family || $fixed) {
				$this->standard_scan($call, $source, $operation, null, true);
				return;
			}
			$call->settle_runtime(new collection_transform_function($operation, $input, null, $output, true));
			return;
		}
		if ($callback instanceof ast_callable_reference) {
			$this->callback_reference($callback, null, $element);
		} elseif ($callback instanceof ast_lambda_expression && !ast_function_declaration::produces_iterator($this->owner->parent)) {
			$this->lambda($callback, $filter ? new callback_type_definition(type_registry::boolean(), [$element]) : null, $element);
		} else {
			$this->value($callback, $initializing, allow_callback: true);
		}
		$type = $callback->type_def();
		$signature = $type instanceof callable_signature_source ? $type->invocation_signature() : null;
		if (!($signature instanceof callback_type_definition) || $signature->inputs !== [$element]
			|| $signature->input_mode(0) !== passing_mode::value || $signature->reference_origin !== null
			|| ($type instanceof lambda_type_definition && $type->has_defaults)
			|| (!$callback_first && !$filter && $input instanceof same_family_map_source && $signature->result !== $input)
			|| ($boxed && !$filter && $signature->result !== $input)
			|| $signature->result->return_behavior() === return_behavior::no_value || ($filter && $signature->result->scalar_kind() !== value_kind::boolean)) {
			throw new diagnostic($callback->source(), $callback->byte_start(), 'Invalid callback signature for ' . $operation->name);
		}
		$result = $signature->result;
		if ($named_int_map_input && !$result->signed_word_scalar()) {
			$input_name = self::nullable_transform_word($element) ? 'a nullable int input' : 'this typed input';
			throw new diagnostic($callback->source(), $callback->byte_start(), $operation->name . " requires an int result for $input_name in Runtime 2");
		}
		if (!$filter && !$boxed && Generic_Policy::projected_locals() && !self::runtime_scalar_transform_element($result)) {
			// The existing append and keyed builders can own the ordinary return carriers admitted here.
			$named_map_result = $element->signed_word_scalar() && (($named_dense && self::nullable_transform_word($result))
				|| (($named_dense || ($named_keyed && $key?->scalar_kind() === value_kind::string)) && self::runtime_required_class_transform_element($result)));
			$inline_record_map = $callback instanceof ast_lambda_expression && $type instanceof lambda_type_definition
				&& !$type->has_capture && !($result->storage_facts() & Value_Storage::AUTHORED_DROP_MASK);
			$record_result = $dense_record_map && $element->signed_word_scalar()
				&& ($callback instanceof ast_callable_reference || $inline_record_map) && self::runtime_scalar_transform_record($result);
			if (!$named_map_result && !$record_result) {
				throw new diagnostic($callback->source(), $callback->byte_start(), $operation->name . ' requires a scalar collection result in Runtime 2');
			}
		}
		if ($type instanceof lambda_type_definition) {
			$lambda = $callback instanceof ast_name_expression ? $callback->local_binding()?->initializer : $callback;
			if ($lambda instanceof ast_lambda_expression) {
				if (Generic_Policy::projected_locals()) {
					$capture = Type_Resolution::lexical_capture_transport($lambda);
					if ($filter && !$capture) {
						throw new diagnostic($callback->source(), $callback->byte_start(), 'Unavailable lexical capture transport for ' . $operation->name . ' in Runtime 2');
					}
					if ($capture) $lambda->settle_lexical_capture_call();
				}
				$this->dependencies?->closure_call($this->enclosing_lambda ?? $this->owner, $lambda);
				if ($lambda->borrowed_writes !== []) $this->invalidate_references($call, $lambda->borrowed_writes);
			}
		} else {
			$this->dependencies?->invocation($this->owner, $this->enclosing_lambda ?? $this->owner, $type);
		}
		if (!$filter && !$family && !$fixed_bytes && !$boxed) {
			$output = $input->mapped_result_type($signature->result);
			if (!($output instanceof entry_result_builder)) {
				$message = $callback_first ? 'Unavailable mapped result builder for array_map' : 'Unavailable collection result for ' . $operation->name;
				throw new diagnostic($call->source(), $call->byte_start(), $message);
			}
		}
		$this->retain_member_place($source);
		if ($boxed) {
			$this->boxed_collection_transform($call, $source, $signature, $type, $filter);
			return;
		}
		if ($family || $fixed) {
			$this->standard_scan($call, $source, $operation, $signature, $filter);
			return;
		}
		$call->settle_runtime(new collection_transform_function($operation, $input, $type, $output, $filter));
	}

	/** The packed cursor supplies one owned item; invocation uses the normal callable contract. */
	private function boxed_collection_transform(ast_call_expression $site, ast_expression $source,
		callback_type_definition $signature, type_definition $operand, bool $filter): void
	{
		$item = new ast_produced_binding('@item', $site->start, 0);
		$item->attach($site);
		$item->settle_type($source->type_def());
		$ref = new ast_name_expression($item->short_name, $site->start, $site->end);
		$ref->settle_local($item);
		$invoke = new ast_call_expression($site->start, $site->end, '@transform', null, [$ref]);
		$invoke->attach($site);
		$callback = new ast_produced_binding('@callback', $site->start, 0);
		$callback->attach($site);
		$callback->settle_type($operand instanceof stored_callable_source ? $operand : $signature);
		$invoke->settle_callable_call($callback, $signature, [value_conversion::identity]);
		$site->settle_runtime(new prepared_boxed_collection_transform($site, $source, $item, $callback, $invoke, $filter));
	}

	/** Keep the source syntax owned by its call. Traversal and insertion use ordinary bound provider methods. */
	private function standard_scan(ast_call_expression $site, ast_expression $source, ?runtime_factory $operation,
		?callback_type_definition $signature, bool $filter): void
	{
		$input = $source->type_def();
		$fixed = $input instanceof fixed_array_type;
		[$element, $key_type] = $fixed ? [$input->element, null] : $input->application->arguments + [1=>null];
		$read = function (string $method) use ($site, $source): ast_collection_call {
			$args = [];
			if ($method !== 'size') {
				$index = new ast_collection_position($site->start, $site->end);
				$index->attach($site);
				$args[] = $index;
			}
			$call = new ast_collection_call($site->start, $site->end, $method, token_kind::member, $args, $source);
			$call->attach($site);
			$this->call($call);
			return $call;
		};
		$local = static function (string $name, type_definition $type) use ($site): ast_produced_binding {
			$binding = new ast_produced_binding('@' . $name, $site->start, 0);
			$binding->attach($site);
			$binding->settle_type($type);
			return $binding;
		};
		$ref = static function (ast_produced_binding $binding) use ($site): ast_name_expression {
			$expr = new ast_name_expression($binding->short_name, $site->start, $site->end);
			$expr->settle_local($binding);
			return $expr;
		};
		$limit = $fixed ? null : $read('size');
		$value = $fixed ? null : $read($key_type ? 'value_at' : 'at');
		$item = $local('item', $element);
		$read_key = $key = $callback = $predicate = $needle = $literal = null;
		if (!$operation) {
			$needle = $local('needle', $element);
			$predicate = new ast_binary_expression($ref($needle), binary_operator::equal, $ref($item));
			$predicate->attach($site);
			$predicate->settle_binary(type_registry::boolean());
		} else {
			$invoke = null;
			if ($signature) {
				$operand = $site->arguments[1 - $operation->collection_source_index()];
				$invoke = new ast_call_expression($site->start, $site->end, '@transform', null, [$ref($item)]);
				$invoke->attach($site);
				$callback = $local('callback', $operand->type_def() instanceof stored_callable_source ? $operand->type_def() : $signature);
				$invoke->settle_callable_call($callback, $signature, [value_conversion::identity]);
			}
			if ($filter) {
				$predicate = $invoke ?? $ref($item);
				if (!$invoke) $predicate->attach($site);
				$predicate->type_def()->prepare_condition($predicate);
			}
			$keyed = $key_type !== null || $operation === runtime_factory::array_filter;
			$arguments = [];
			if ($keyed) {
				if ($key_type) $read_key = $read('key_at');
				$key = $local('key', $key_type ?? type_registry::integer());
				$arguments[] = $ref($key);
				$arguments[0]->attach($site);
			}
			$entry = $filter ? $ref($item) : $invoke;
			if ($filter) $entry->attach($site);
			$arguments[] = $entry;
			$output = Type_Resolution::standard_collection($keyed ? 'hash' : 'vector', $entry->type_def(), $key?->type_def(),
				$site, $this->symbols, $this->owner, $this->dependencies);
			$literal = new ast_collection_expression($site->start, $site->end);
			$literal->attach($site);
			$this->literal($literal, $output, null);
			self::initializer_call($literal, $keyed ? 'put' : 'append', $arguments, $this->symbols, $this->owner, $this->dependencies);
		}
		$site->settle_runtime(new prepared_collection_scan($site, $source, $limit, $value, $item, $read_key, $key, $callback, $predicate, $needle, $literal));
	}

	/** Watch both missing and existing targets without inspecting their bodies. */
	private function callback_reference(ast_callable_reference $site, ?callback_type_definition $signature, ?type_definition $element = null): void
	{
		$this->name_lookups++;
		$file = $site->lexical_root();
		$first = strpos($site->name, '\\');
		if ($file->source()->flavor === flavor::js && $first !== false && $first > 0
			&& $this->find_local(substr($site->name, 0, $first)) !== null) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Instance method callback references are deferred');
		}
		$explicit = strrpos($site->name, '::');
		$symbol = $explicit === false ? $this->symbols->entry($file->function_key($site->name)) : null;
		if ($symbol !== null) $this->dependencies?->watch($symbol, $this->owner);
		$target = $symbol?->declaration();
		$record = null;
		if ($target === null) {
			$separator = $explicit !== false ? $explicit : strrpos($site->name, '\\');
			if ($separator !== false && $separator > 0 && ($explicit !== false || $file->source()->flavor !== flavor::php)) {
				$type = $this->symbols->entry($file->type_key(substr($site->name, 0, $separator)));
				$record = $type->declaration();
				if ($record instanceof ast_record_declaration) {
					$name = substr($site->name, $separator + ($explicit !== false ? 2 : 1));
					$symbol = $this->symbols->entry('method:' . $record->name() . '::' . $name);
					$this->dependencies?->watch($symbol, $this->owner);
					// Exact declarations have a stable method contract even when their record is reparsed.
					if ($symbol->declaration() === null) {
						$symbol = $record->definition->method_symbol($name, $this->symbols, $this->owner, $this->dependencies);
					}
					$target = $symbol?->declaration();
				} else {
					$this->dependencies?->watch($type, $this->owner);
				}
			}
		}
		if (!($target instanceof ast_function_declaration) || $target->has_receiver()
			|| $target->is_abstract || $target->is_async || $target->is_implicit_entry || $target->is_constructor() || $target->is_destructor()
			|| $target->is_generic_template()) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Callback requires a source free function or static method: ' . $site->name);
		}
		$target->require_access($this->owner->parent->parent, $site, null, $this->access_watcher());
		$signature ??= new callback_type_definition($target->return_type_def(), $element !== null ? [$element]
			: array_map(static fn(ast_parameter_declaration $parameter): type_definition => $parameter->type_def(), $target->parameters));
		$signature->require_target($site, $target);
		if ($record instanceof ast_record_declaration && $this->dependencies !== null) {
			$symbol = $this->dependencies->static_call($this->owner, $symbol, $type);
		}
		$site->settle_target($symbol, $signature);
		$this->dependencies?->callable_site($this->owner, $site);
	}

	/** Share arity, conversions and reference effects between functions and constructors. @return int[] */
	private function bind_arguments(ast_invocation_expression $call, ast_function_declaration|ast_lambda_expression|callback_type_definition|data_constructor_signature $function,
		?string $initializing, ?ast_expression $prepared = null, ?generic_call_binding $binding = null): array /** list<uint16> */
	{
		$supplied = count($call->arguments);
		if ($call instanceof ast_collection_call && $call->parent instanceof ast_binary_expression && $call->parent->operator->membership()) {
			$prepared = $call->parent->left;
		}
		$callback = $function instanceof callback_type_definition;
		$variadic = $callback ? $function->variadic_slot : ($function instanceof data_constructor_signature ? null : $function->variadic_slot());
		$unpacked = $call->unpacked ?? false;
		if ($unpacked && ($variadic === null || $supplied !== $variadic + 1)) {
			throw new diagnostic($call->source(), $call->byte_start(), 'Unpacking requires one vector after all fixed arguments of a variadic target');
		}
		$slots = null;
		if (isset($call->named)) {
			if ($callback) throw new diagnostic($call->source(), $call->byte_start(), 'Typed callback calls require positional arguments');
			// Inference has already bound the labels to locate its prepared operand.
			if ($prepared === null) $call->named->bind_slots($call, $function, $variadic);
			$slots = $call->named->slots;
		}
		$accepted = $callback
			? ($variadic === null ? $supplied === count($function->inputs) : $supplied >= $variadic)
			: ($function instanceof data_constructor_signature || $function->accepts_argument_count($supplied));
		if (!$accepted) {
			throw new diagnostic($call->source(), $call->byte_start(), 'Argument count mismatch for function: ' . ($function instanceof ast_function_declaration ? $function->name() : $call->name));
		}
		$conversions = [];
		$writes = [];
		foreach ($call->arguments as $index => $argument) {
			$slot = $slots[$index] ?? $index;
			if ($variadic !== null && $slot >= $variadic) $slot = $variadic;
			$parameter = $callback ? null : $function->parameters[$slot];
			$type = $binding?->parameter_type($slot) ?? ($parameter === null ? $function->inputs[$slot] : $parameter->type_def());
			if ($slot === $variadic && !$unpacked) $type = Type_Resolution::pack_element($type);
			if ($type instanceof callback_view_type) {
				// The first binding accounts for the closure’s writes. Forwarding carries that same view.
				$local = $argument::class === ast_name_expression::class && !$argument->constant_only && $argument->name !== $initializing
					? $this->find_local($argument->name) : null;
				if ($local instanceof ast_local_declaration && $local->type_reference === null && $local->type_def() instanceof lambda_type_definition
					&& $local->initializer instanceof ast_lambda_expression && $type->signature->matches($local->type_def()->signature)) {
					$this->dependencies?->closure_call($this->enclosing_lambda ?? $this->owner, $local->initializer);
					array_push($writes, ...$local->initializer->borrowed_writes);
				} elseif (!($local instanceof ast_parameter_declaration && $local->type_def() instanceof callback_view_type)) {
					throw new diagnostic($argument->source(), $argument->byte_start(), 'A callback view requires a named local closure with the exact void() signature or a callback view parameter');
				}
				$this->expression_visits++;
				$this->name_lookups++;
				$argument->settle_local($local, unknown: true);
				$conversions[] = value_conversion::identity;
				continue;
			}
			$mode = $parameter instanceof ast_instance_field ? passing_mode::value : ($parameter?->mode ?? $function->input_mode($slot));
			if ($argument !== $prepared) {
				$cooperative_argument = $argument instanceof ast_await_expression
					&& $type->signed_word_scalar() && $binding === null && $function instanceof ast_function_declaration
					&& $call instanceof ast_call_expression && $this->prepare_cooperative_argument($call, $function, $index);
				$this->value($argument, $initializing, allow_callback: $type instanceof callback_type_definition,
					destination: $type, cooperative_argument: $cooperative_argument, use: match ($mode) {
						passing_mode::value => expression_use::value,
						passing_mode::reference => expression_use::mutable_reference,
						passing_mode::readonly_reference => expression_use::readonly_reference,
					});
			}
			if ($argument->completion() === return_behavior::no_continuation && $call instanceof ast_call_expression
				&& $function instanceof ast_function_declaration && !$function->has_receiver() && $call->receiver === null
				&& $binding === null && $variadic === null) {
				$call->stop_at_argument($index);
				$conversions[] = value_conversion::identity;
				continue;
			}
			if ($slot === 0 && $call instanceof ast_collection_call) self::prepare_collection_key($call, $argument, $type);
			if ($unpacked && $slot === $variadic && $argument->type_def() !== $type) {
				throw new diagnostic($argument->source(), $argument->byte_start(), 'Unpacked argument requires ' . $type->diagnostic_name());
			}
			if (value_delivery::of($argument, $mode) === value_delivery::borrow) {
				foreach (self::destination_leaves($argument) as $leaf) {
					if ($leaf->reference_origin() !== null) $borrows[] = $leaf;
				}
				if ($this->bind_reference($argument, $type, $writes, $mode === passing_mode::readonly_reference,
					$function instanceof ast_function_declaration ? $function : null)) $projected[] = $index;
				$conversions[] = value_conversion::identity;
			}
			else {
				$conversions[] = $this->value_argument($argument, $type);
			}
		}
		if ($variadic !== null && !$unpacked) {
			$vector = $callback ? $function->inputs[$variadic] : $function->parameters[$variadic]->type_def();
			$pack = ast_collection_expression::argument_tail($call, $variadic);
			if ($vector instanceof record_type_definition) {
				self::standard_literal($pack, $vector, null, $this->symbols, $this->owner, $this->dependencies,
					array_slice($conversions, $variadic));
			} else {
				$pack->settle_collection($vector, array_slice($conversions, $variadic));
			}
			$call->settle_pack($pack);
		}
		foreach ($projected ?? [] as $selected) {
			$proof = new Storage_Stability(storage_interval::reference, $call->arguments[$selected], $this->dependencies !== null);
			$live = ast_writable_element::projection($call->arguments[$selected]);
			if ($live !== null && (!$call instanceof ast_call_expression || $call->receiver !== null
				|| $function->parent instanceof ast_method_owner || $call->terminal_argument !== null)) {
				throw new diagnostic($call->source(), $call->byte_start(), 'Iteration field borrowing requires a direct free function');
			}
			$shared = $live !== null;
			foreach (self::destination_leaves($call->arguments[$selected]) as $leaf) {
				if ($live === null && ast_writable_element::projection($leaf) !== null) {
					throw new diagnostic($leaf->source(), $leaf->byte_start(), 'Cannot prove a single writable iteration borrow');
				}
				if (self::projection_root($leaf) === record_access::checked_shared) $shared = true;
			}
			foreach ($call->arguments as $index => $argument) {
				if ($index === $selected) continue;
				$slot = $call->named->slots[$index] ?? $index;
				if (($function->parameters[$slot]->mode ?? null) !== passing_mode::value
					|| ($shared && !Storage_Stability::plain($argument->type_def()))
					|| (($live !== null || $index > $selected) && (!$proof->observe($argument) || !$proof->conversion($conversions[$index])))) {
					throw new diagnostic($argument->source(), $argument->byte_start(), 'Cannot prove the projected reference survives the call');
				}
			}
			$this->check_borrow_defaults($call, $function, $proof);
			if ($shared) $this->require_projection_call($call);
			$proof->publish($this->owner, $this->dependencies);
			if ($live !== null) $call->borrow_iteration($live);
		}
		// A reference selected earlier must still name a live value when invocation begins.
		foreach ($borrows ?? [] as $borrow) $this->require_storage_available($borrow, $borrow->reference_origin());
		// Invocation follows every argument evaluation. Preserve earlier snapshots, invalidate future reads.
		if ($writes !== []) $this->invalidate_references($call, $writes);
		// Check the edge after ordinary admission even when a prior operation prevented a shared summary.
		if ($function instanceof ast_function_declaration && ($caller = $this->owner->parent)->is_symbolic_generic()) {
			if ($binding?->receiver && $function->generic_method_origin && $caller->generic_method_origin === $function->generic_method_origin
				&& $binding->generic_arguments !== record_projection::binders($caller)) {
				throw new diagnostic($call->source(), $call->byte_start(),
					'Recursive generic method calls cannot change the specialization: ' . $function->generic_method_origin->name());
			}
			if ($function->physical_specialization && !$caller->physical_specialization && !$binding?->closed_specialization()) {
				throw new diagnostic($call->source(), $call->byte_start(), 'Shared generic call requires a physical adapter for specialized target: ' . $call->name);
			}
		}
		return $conversions;
	}

	/** Direct integer delivery can cross a suspended call with one retained receiver or a frame-local reference. */
	private function prepare_cooperative_argument(ast_call_expression $call, ast_function_declaration $target, int $index): bool
	{
		if (!$this->owner->parent->is_async || !async_task_binding::cooperative_words()
			|| !$target->supports_scoped_borrow()
			|| $target->variadic_slot() !== null || isset($call->named)
			|| count($call->arguments) !== count($target->parameters)
			|| $target->parameters[$index]->mode !== passing_mode::value) return false;
		$parent = $call->parent;
		if (!($parent instanceof ast_return_statement || $parent instanceof ast_call_statement || $parent instanceof ast_local_declaration
			|| $parent instanceof ast_assignment_statement && $parent::class === ast_assignment_statement::class)) return false;
		// No earlier operand or receiver has to survive a sole by-value argument.
		if (!$target->has_receiver() && $call->receiver === null && count($call->arguments) === 1
			&& ($parent instanceof ast_call_statement || $target->return_type_def()->signed_word_scalar())) return true;
		if (!$target->return_type_def()->signed_word_scalar()) return false;
		if ($target->has_receiver()) {
			$receiver = $call->receiver;
			if ($index !== 0 || count($call->arguments) !== 1 || !$receiver instanceof ast_field_expression
				|| $receiver->field_access !== record_access::checked_shared || Resolved_Value::shared_payload($receiver->type_def()) === null
				|| !$receiver->receiver instanceof ast_name_expression || $receiver->receiver->local_binding() === null) return false;
			$call->retain_suspended_receiver();
			return true;
		}
		if ($call->receiver !== null || $index !== 1 || count($call->arguments) !== 2
			|| !$target->parameters[0]->type_def()->signed_word_scalar()
			|| $target->parameters[0]->mode !== passing_mode::reference) return false;
		$first = $call->arguments[0];
		return $first instanceof ast_name_expression && ($local = $first->local_binding()) !== null && $local::class === ast_local_declaration::class;
	}

	/** Prepare one declared by-value argument for native and source calls, including guarded object conversions. */
	private function value_argument(ast_expression $argument, type_definition $type, string $label = ''): int /** uint16 */
	{
		$this->require_inline_box_body($type, $argument);
		if ($type instanceof record_type_definition) $this->require_inline_cleanup($type, $argument);
		if ($type instanceof class_union_type_definition) $this->watch_union_source($argument);
		if ($type instanceof intersection_type_definition && $argument instanceof ast_name_expression
			&& ($local = $argument->local_binding()) !== null
			&& isset($this->guards[$local->storage_id()])) {
			$id = $local->storage_id();
			$guard = $this->guards[$id];
			$from = $local->type_def();
			if ($guard instanceof narrowed_record_view && ($payload = Resolved_Value::shared_payload($from)) !== null
				&& $payload->derives_from($type->base->payload)
				&& $guard->target_type()->payload->derives_from($type->capability->payload)
				&& (Resolved_Value::allows_absence($from) || !$payload->derives_from($type->capability->payload))) {
				$argument->settle_guard($guard);
				$this->guard_reads[$id] ??= $argument->start;
				return value_conversion::guarded_intersection;
			}
		}
		try {
			return $type->prepare_conversion($argument, conversion_context::value_argument);
		} catch (diagnostic $error) {
			if ($label === '') throw $error;
			$message = $label . 'requires ' . $type->diagnostic_name() . ', received ' . $argument->type_def()->diagnostic_name();
			try {
				$type->prepare_conversion($argument, conversion_context::explicit_cast);
				$message .= '. Use an explicit (' . $type->diagnostic_name() . ') cast for this conversion';
			} catch (diagnostic) {
				// No explicit cast is available either.
			}
			throw new diagnostic($argument->source(), $argument->byte_start(), $message);
		}
	}

	/** Prevent C++ implicit scalar conversions from widening the supported echo/entry contracts. */
	private function require_integer(ast_expression $value, string $message): void
	{
		if (!$value->type_def()->signed_word_scalar()) {
			throw new diagnostic($value->source(), $value->byte_start(), $message);
		}
	}

	/** Omitted defaults execute after selection too, including holes left by named arguments. */
	private function check_borrow_defaults(ast_invocation_expression $call, ast_function_declaration $target, Storage_Stability $proof): void
	{
		if (!$proof->defaults($call, $target)) {
			throw new diagnostic($call->source(), $call->byte_start(),
				'Cannot prove the selected element survives the call while evaluating a default argument');
		}
	}

	/** A shared root also requires a proof from the current callee implementation. */
	private function require_projection_call(ast_invocation_expression $call): void
	{
		if (!$this->dependencies || !$call instanceof ast_call_expression) {
			throw new diagnostic($call->source(), $call->byte_start(), 'Cannot prove the selected element survives the call');
		}
		$this->dependencies->projection_call($this->owner, $call);
	}

	/** Text construction can fail without moving the collection. */
	private function require_inline_rhs(ast_field_expression $target, ast_expression $rhs, int $conversion /** uint16 */,
		storage_interval $interval = storage_interval::store): void
	{
		if (!$target->writes_inline_element()) return;
		$proof = new Storage_Stability($interval, $target, $this->dependencies !== null);
		if ($proof->observe($rhs) && $proof->conversion($conversion)) {
			$proof->publish($this->owner, $this->dependencies);
			return;
		}
		throw new diagnostic($rhs->source(), $rhs->byte_start(), 'Cannot prove the selected collection element survives the right-hand side');
	}

	/** STATIC METHODS */
	/** A carrier supplies its unique collection payload. The enclosing conversion owns presence or success. */
	private static function literal_context(?type_definition $destination): ?type_definition
	{
		$type = $destination?->result_protocol()?->payload_type
			?? ($destination instanceof nullable_type_definition ? $destination->payload_type : $destination);
		return $type instanceof indexed_collection_type || $type instanceof keyed_initializer_type
			|| ($type instanceof record_type_definition && $type->application?->origin->standard_family !== null) ? $type : null;
	}

	/** Contextualize only literal construction through nested selections. Other arms still join by identity. */
	private static function arm_context(ast_expression $arm, ?type_definition $destination): ?type_definition
	{
		if (!$destination || !($arm instanceof ast_collection_literal || $arm instanceof ast_selection_expression)) return null;
		return self::literal_context($destination);
	}

	/** Inference follows the first declared parameter, irrespective of written order. */
	private static function first_generic_operand(ast_call_expression $call, ast_function_declaration $template): ?ast_expression
	{
		if (!$call instanceof ast_named_call) return $call->arguments[0] ?? null;
		$call->named->bind_slots($call, $template);
		$index = array_search(0, $call->named->slots, true);
		return $index === false ? null : ($call->arguments[$index] ?? null);
	}

	/** Classify the enclosing storage without lending a detached value. */
	private static function projection_root(ast_expression $receiver): ?record_access
	{
		$base = $receiver;
		$indexed = false;
		while ($base instanceof ast_index_expression || ($base instanceof ast_field_expression && $base->field_access === record_access::inline)) {
			if ($base instanceof ast_index_expression) $indexed = true;
			$base = $base->receiver;
		}
		if ($indexed && $base instanceof ast_field_expression && $base->field_access === record_access::checked_shared
			&& $base->archive_read === null && $base->collection_output === null) return record_access::checked_shared;
		$binding = $base instanceof ast_name_expression ? $base->local_binding() : null;
		// A borrowed collection may have another owner. Its indexed slots need the same callee proof as a shared field.
		if ($indexed && $binding instanceof ast_parameter_declaration && $binding->mode === passing_mode::reference) {
			return record_access::checked_shared;
		}
		return (($binding !== null && $binding::class === ast_local_declaration::class)
			|| ($binding instanceof ast_parameter_declaration && $binding->mode === passing_mode::value)) ? record_access::inline : null;
	}

	/** A continued conditional insertion must be able to reselect the stored row after either fallback. */
	private static function conditional_map_row(ast_index_expression $target): bool
	{
		$row = $target->type_def();
		if ($target->position_probe !== null) {
			$required = Generic_Capabilities::MAP | Generic_Capabilities::ELEMENT_ACCESS | Generic_Capabilities::INSERT;
			return (Collection_Roles::mask($row) & $required) === $required;
		}
		return $target->receiver->type_def() instanceof nested_index_storage_type
			&& $row instanceof nested_index_storage_type && $row instanceof conditional_index_store_type
			&& $row instanceof inserting_index_store_type && native_index_layout::of($row) === native_index_layout::table;
	}

	/** Return the field whose receiver must stay live while a chain of keys is evaluated. */
	private static function indexed_field(ast_expression $receiver): ?ast_field_expression
	{
		while ($receiver instanceof ast_index_expression) $receiver = $receiver->receiver;
		return $receiver instanceof ast_field_expression ? $receiver : null;
	}

	/** Selection operators keep their lazy evaluation while the consumer supplies a destination operation. */
	private static function destination_selection(ast_expression $target): bool
	{
		return $target instanceof ast_selection_expression || ($target instanceof ast_binary_expression && $target->operator === binary_operator::coalesce);
	}

	/** @return \Generator<int,ast_expression> A nonzero key selects the proven-present side of coalescing. */
	public static function destination_leaves(ast_expression $target, bool $present = false): \Generator
	{
		if ($target->completion() === return_behavior::no_continuation) return;
		if ($target instanceof ast_ternary_expression) {
			yield from self::destination_leaves($target->when_true ?? $target->condition, $present);
			yield from self::destination_leaves($target->when_false, $present);
		} elseif ($target instanceof ast_match_expression) {
			foreach ($target->arms as $arm) yield from self::destination_leaves($arm->result, $present);
		} elseif ($target instanceof ast_binary_expression && $target->operator === binary_operator::coalesce) {
			yield from self::destination_leaves($target->left, true);
			yield from self::destination_leaves($target->right, $present);
		} else yield (int)$present => $target;
	}

	/** @return \Generator<int,ast_field_expression> Include fields selected before a continued write in an arm. */
	private static function selected_fields(ast_expression $target): \Generator
	{
		foreach (self::destination_leaves($target) as $leaf) {
			if ($leaf instanceof ast_field_expression) yield $leaf;
			elseif ($leaf instanceof ast_index_expression) {
				if (($field = self::indexed_field($leaf->receiver)) !== null) yield $field;
			} elseif ($leaf instanceof prepared_mutation) {
				$write = $leaf->mutation();
				if ($write instanceof ast_index_assignment || $write instanceof ast_index_update || $write instanceof ast_index_compound) {
					$receiver = $write instanceof ast_index_assignment ? $write->receiver : $write->target->receiver;
					if (($field = self::indexed_field($receiver)) !== null) yield $field;
					continue;
				}
				if ($write instanceof ast_field_assignment || $write instanceof ast_property_update || $write instanceof ast_property_compound) {
					if ($write->target instanceof ast_field_expression) yield $write->target;
				} elseif (($write instanceof ast_assignment_statement || $write instanceof ast_update_statement) && $write->selected !== null) {
					yield from self::selected_fields($write->selected);
				}
			}
		}
	}

	/** A subsequent write visits the same alternatives as its prefix or assignment producer. */
	private static function branched_destination(ast_expression $target): bool
	{
		return self::destination_selection($target) || ($target instanceof ast_call_expression && $target->access->can_replace())
			|| ($target instanceof prepared_mutation && $target->access->can_replace()
			&& ($prior = $target->mutation()) instanceof ast_storage_write && $prior->branches !== null);
	}

	/** Describe the rejected use without re-evaluating the operand or resolving an unfinished call. */
	private static function unsupported_await(ast_await_expression $await): diagnostic
	{
		$parent = $await->parent;
		$operation = match (true) {
			$parent instanceof ast_index_compound => 'an awaited value in an indexed compound assignment',
			$parent instanceof ast_field_assignment && $parent->target instanceof ast_field_expression =>
				'an awaited value assigned directly to ' . ($parent->target->receiver instanceof ast_index_expression ? 'indexed object ' : '')
				. 'field ' . $parent->target->diagnostic_field(),
			$parent instanceof ast_call_expression => 'await in this argument to ' . $parent->name . '()',
			default => 'await in this expression',
		};
		return new diagnostic($await->source(), $await->byte_start(), 'This compiler version does not support ' . $operation);
	}

	/** Direct projections start after delivery. No intermediate field or element address crosses suspension. */
	private static function await_receiver(ast_await_expression $await): bool
	{
		$projection = $await->parent;
		return ($projection instanceof ast_field_expression || $projection instanceof ast_index_expression)
			&& $projection->receiver === $await && ($projection->parent instanceof ast_return_statement
				|| $projection->parent instanceof ast_echo_statement || $projection->parent instanceof ast_local_declaration);
	}

	/** Consume a delivered word with no outstanding operand except a literal or a qualified frame slot. */
	private static function await_word_consumer(ast_await_expression $await): bool
	{
		$consumer = $await->parent;
		if ($consumer instanceof ast_if_arm && $consumer->condition === $await) return true;
		if (!$consumer->parent instanceof ast_echo_statement && !$consumer->parent instanceof ast_return_statement
			&& !$consumer->parent instanceof ast_local_declaration) return false;
		if ($consumer instanceof ast_cast_expression) return true;
		if ($consumer instanceof ast_binary_expression) {
			return ($consumer->left === $await ? $consumer->right : $consumer->left) instanceof ast_integer_expression
				&& in_array($consumer->operator, [binary_operator::add, binary_operator::subtract, binary_operator::multiply,
					binary_operator::divide, binary_operator::remainder], true);
		}
		if ($consumer instanceof ast_index_expression && $consumer->index === $await && $consumer->receiver instanceof ast_name_expression
			&& ($local = $consumer->receiver->local_binding()) !== null) {
			if (!async_task_binding::supports_cooperative_collection($local->type_def())) {
				throw new diagnostic($await->source(), $await->byte_start(), 'Cooperative await cannot retain indexed storage of type '
					. $local->type_def()->diagnostic_name());
			}
			return true;
		}
		return false;
	}

	/** A branch compares the delivered word and a literal before entering another lazy operand. */
	private static function await_word_predicate(ast_await_expression $await): bool
	{
		$comparison = $await->parent;
		if (!$comparison instanceof ast_binary_expression || $comparison->left !== $await
			|| !($comparison->right instanceof ast_integer_expression)
			|| !in_array($comparison->operator, [binary_operator::identical, binary_operator::not_identical], true)) return false;
		$test = $comparison;
		while ($test->parent instanceof ast_binary_expression && $test->parent->operator->lazy()) {
			$test = $test->parent;
		}
		return $test->parent instanceof ast_if_arm && $test->parent->condition === $test;
	}

	/** Qualify a simple shared receiver whose fixed field can be projected from the held owner. */
	private static function prepare_await_field_store(ast_await_expression $await): ?type_definition
	{
		$expression = $await->parent;
		$conditional = $expression instanceof ast_ternary_expression
			&& $expression->condition === $await && $expression->when_true !== null;
		$statement = $conditional ? $expression->parent : $expression;
		if (!$statement instanceof ast_field_assignment || $statement->value !== ($conditional ? $expression : $await)) return null;
		$field = $statement->target;
		if (!$field instanceof ast_field_expression || $field->field_access !== record_access::checked_shared
			|| $field->key_write_root !== null || Resolved_Value::shared_payload($field->receiver->type_def()) === null) return null;
		$receiver = $field->receiver;
		while ($receiver instanceof ast_field_expression && $receiver->field_access === record_access::checked_shared) {
			$receiver = $receiver->receiver;
		}
		if (!$receiver instanceof ast_name_expression || $receiver->local_binding() === null) return null;
		$type = $field->type_def();
		if ($conditional) {
			if (Resolved_Value::shared_payload($type) === null) return null;
			$expected = type_registry::boolean();
		} else {
			if (value_projection::resolve($type) !== value_projection::nullable || $type->operand_payload()->scalar_kind() !== value_kind::string) return null;
			$expected = type_registry::string();
		}
		$statement->select_write_destination(field_write_selection::reproject_after_suspend);
		return $expected;
	}

	/** Only normal completion of an adjacent checked reserve reaches the loop initialization. */
	private static function reserve_before_append_loop(?ast_statement $previous, ast_for_statement $loop,
		ast_local_declaration $local, record_type_definition $payload): bool
	{
		$call = $previous instanceof ast_call_statement ? $previous->value : null;
		if ($call === null || $call->name !== 'reserve' || $call->interface_dispatch
			|| $call->receiver_access !== record_access::checked_inline || !self::bound_vector_method($call, $payload)
			|| !$call->receiver instanceof ast_name_expression || !$call->receiver->refers_to($local)
			|| count($call->arguments) !== 1 || !self::append_loop_integer_input($call->arguments[0])
			|| $call->conversion(0) !== value_conversion::identity) return false;
		foreach ($loop->initializers as $initializer) {
			if ($initializer::class !== ast_local_declaration::class || !$initializer->type_def()->signed_word_scalar()
				|| !self::append_loop_integer_input($initializer->initializer)
				|| $initializer->initialization() !== value_conversion::identity) return false;
		}
		return true;
	}

	private static function bound_vector_method(ast_call_expression $call, record_type_definition $payload): bool
	{
		return $call->has_direct_signature() && ($method = $call->function_def()) instanceof generic_call_binding
			&& $method->receiver === $payload && $method->generic_family->declaration()->short_name === $call->name;
	}

	/** Reading a canonical integer literal or lexical slot has no effects on owner storage. */
	private static function append_loop_integer_input(?ast_expression $input): bool
	{
		if ($input === null) return false;
		if ($input::class === ast_integer_expression::class) return $input->type_def()->signed_word_scalar();
		return $input::class === ast_name_expression::class
			&& $input->local_binding()?->type_def()->signed_word_scalar();
	}

	/** A selected regex row can use a copyable environment in source locals and function results. */
	private static function prepare_owned_regex_captures(ast_expression $value, type_definition $destination,
		bool $requires_shared_capture = false): void
	{
		if (!$value instanceof ast_lambda_expression || !$destination instanceof stored_callable_source
			|| $value->source()->flavor !== flavor::php) return;
		$identity = Library_Regex_Callback::signature_identity($destination->invocation_signature());
		if ($identity !== null && $value->root()->type_availability->has_php_regex_callback_row($identity)) {
			self::prepare_regex_captures($value, $requires_shared_capture);
		}
	}

	/** A concrete local already owns the snapshots established by its initializer. */
	private static function lexical_regex_renderer(ast_expression $argument): ?ast_lambda_expression
	{
		$binding = $argument instanceof ast_name_expression ? $argument->local_binding() : null;
		return $binding instanceof ast_local_declaration && $binding->type_def() instanceof lexical_callable_source
			? $binding->type_def()->saved_initializer($binding) : null;
	}

	/** Mark the exact typed regex row with the qualified by-value capture fields. */
	private static function prepare_regex_captures(ast_lambda_expression $lambda, bool $requires_shared_capture = false): void
	{
		$type = $lambda->type_def();
		if ($type->has_borrow || Library_Regex_Callback::signature_identity($type->signature) === null) return;
		$has_shared_capture = false;
		foreach ($lambda->captures as $capture) {
			if ($capture->by_reference) return;
			$field = $capture->type_def();
			if ($field->signed_word_scalar() || in_array($field->scalar_kind(), [value_kind::boolean, value_kind::string], true)) continue;
			$mode = Resolved_Value::storage_mode($field);
			$shared = $mode === value_storage_mode::shared;
			$payload = Resolved_Value::record_owner($field)?->payload;
			if ((!$shared && $mode !== value_storage_mode::weak) || $payload === null || $payload->exception_descendant()) return;
			$kind = $payload->declaration->kind;
			if (!in_array($kind, [record_kind::class_type, record_kind::interface_type], true)
				&& !($shared && $kind === record_kind::structure)) return;
			$has_shared_capture = $has_shared_capture || $shared;
		}
		if ($requires_shared_capture && !$has_shared_capture) return;
		$lambda->settle_regex_capture_snapshot();
	}

	/** Scalar inputs supported by the installed nominal text, tree and step readers. */
	private static function nominal_json_leaf(type_definition $type): bool
	{
		return $type->signed_word_scalar() || in_array($type->scalar_kind(), [value_kind::boolean, value_kind::string], true);
	}

	/** Preserve the archive's origin proof. Streaming readers additionally bind Boolean element storage. */
	private static function nominal_json_vector(type_definition $type, bool $stream = false): bool
	{
		$source = library_collection::authored($type);
		if ($source === null || $source->collection_key() !== null) return false;
		$element = $source->collection_element();
		return self::nominal_json_leaf($element) && ($stream || $element->scalar_kind() !== value_kind::boolean);
	}

	/** Select the typed reader for an installed vector with a prepared construction default. */
	private static function nominal_json_vector_default(ast_instance_field $field): bool
	{
		$initializer = $field->initializer;
		$input = $field->storage_type();
		return $initializer instanceof ast_collection_expression && $initializer->record_call !== null
			&& self::nominal_json_vector($input, true);
	}

	/** Identify records whose ownership or nested fields require tree decoding. */
	private static function needs_json_tree(ast_record_declaration $record): bool
	{
		return $record->kind === record_kind::class_type || $record->method('__destruct') !== null || ($record->data_constructor !== null
			&& array_any($record->data_constructor->parameters, static function ($field): bool {
				$input = $field->storage_type();
				return self::nominal_json_vector_default($field) || Resolved_Value::shared_payload($input) !== null
					|| ($input instanceof record_type_definition && !self::nominal_json_vector($input));
			}));
	}

	/**
	 * Check recursive schema edges and select immediate construction for authored child lifetimes.
	 * @param structural_collection[] $lists Supported sequence projections by type.
	 * @param bool[] $active Schema names on the current recursion path.
	 * @param bool[] $validated Schema names already checked.
	 */
	private static function check_nominal_json_tree(record_type_definition $type, ast_node $site, array $lists,
		array &$active, array &$validated, bool $owners, bool &$recursive, bool &$immediate, bool $can_stream, bool $root = false): void
	{
		if (isset($validated[$type->name])) return;
		$node = $type->declaration;
		$class = $owners && $node->kind === record_kind::class_type;
		if (!$class && $node->kind !== record_kind::structure) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Installed Runtime 2 JSON tree decoding requires a data record schema supported by the selected reader');
		}
		$authored_root = false;
		for ($part = $type; $part !== null; $part = $part->base()) {
			if ((!$root || !$class) && $part->declaration->method('__destruct') !== null) {
				// The step reader transfers validated constructor inputs directly into the result.
				if (!$can_stream || ($root && !array_all($node->data_constructor->parameters,
					static fn($field): bool => self::nominal_json_leaf($field->storage_type())
						|| ($type->base() === null && self::streamable_json_root_vector($field, $lists))))) {
					throw new diagnostic($site->source(), $site->byte_start(), 'Installed Runtime 2 JSON tree decoding cannot defer authored child cleanup');
				}
				$authored_root = $root;
				$immediate = true;
			}
		}
		if (isset($active[$type->name])) {
			$recursive = true;
			return;
		}
		$active[$type->name] = true;
		$movable_root = $root && !$class && $type->supports_value_move() && Value_Storage::can_replace($type->storage_facts());
		foreach ($node->data_constructor->parameters as $field) {
			$input = $field->storage_type();
			$list = $lists[$input->name] ?? null;
			$leaf = $list?->element ?? $input;
			if ($can_stream && $list !== null && (self::nominal_json_vector_default($field)
				|| ($leaf->scalar_kind() === value_kind::boolean && $field->initializer === null
					&& self::nominal_json_vector($input, true)))) {
				// The typed reader checks each element and constructs explicit defaults for omitted fields.
				$immediate = true;
				continue;
			}
			if ($owners && ($payload = Resolved_Value::shared_payload($leaf)) !== null
				&& ($list === null || (!Resolved_Value::allows_absence($leaf) && Collection_Roles::standard($input, Generic_Capabilities::POSITIONAL)))
				&& ($field->initializer === null || ($list === null && Resolved_Value::allows_absence($leaf) && $field->initializer->type_def()->scalar_kind() === value_kind::null))) {
				self::check_nominal_json_tree($payload, $site, $lists, $active, $validated, $owners, $recursive, $immediate, $can_stream);
			} elseif ($leaf instanceof record_type_definition
				&& ($list === null || Collection_Roles::standard($input, Generic_Capabilities::POSITIONAL))
				&& $field->initializer === null) {
				if ($list !== null && ($leaf->storage_facts() & Value_Storage::AUTHORED_DROP_MASK)
					&& ((!$class && !$movable_root && !$authored_root) || !$can_stream
						|| !self::streamable_json_vector_record($leaf))) {
					throw new diagnostic($site->source(), $site->byte_start(), 'Installed Runtime 2 JSON decoding cannot stage inline authored cleanup in vector elements');
				}
				self::check_nominal_json_tree($leaf, $site, $lists, $active, $validated, $owners, $recursive, $immediate, $can_stream);
			} elseif (!self::nominal_json_leaf($leaf)
				|| ($list !== null && (!self::nominal_json_vector($input) || $field->initializer !== null))) {
				throw new diagnostic($site->source(), $site->byte_start(), 'Unsupported installed JSON tree field: ' . $type->name . '::$' . $field->short_name);
			}
		}
		unset($active[$type->name]);
		$validated[$type->name] = true;
	}

	/**
	 * Check that a staged vector of tracked rows can transfer directly to the root.
	 * @param structural_collection[] $lists Supported sequence projections by type.
	 */
	private static function streamable_json_root_vector(ast_instance_field $field, array $lists): bool
	{
		$input = $field->storage_type();
		$element = ($lists[$input->name] ?? null)?->element;
		return $field->initializer === null && Collection_Roles::standard($input, Generic_Capabilities::POSITIONAL)
			&& Value_Storage::can_replace($input->storage_facts()) && $element instanceof record_type_definition
			&& ($element->storage_facts() & Value_Storage::AUTHORED_DROP_MASK)
			&& self::streamable_json_vector_record($element);
	}

	/** Each inline member on the row must have typed JSON inputs and a composed range lifetime. */
	private static function streamable_json_vector_record(record_type_definition $type): bool
	{
		return Element_Provider::composed_record($type) && $type->declaration->data_constructor !== null
			&& array_all($type->declaration->data_constructor->parameters, static function ($field): bool {
				$input = $field->storage_type();
				return self::nominal_json_leaf($input) || self::nominal_json_vector($input)
					|| ($input instanceof record_type_definition && self::streamable_json_vector_record($input));
			});
	}

	/** Allow concrete source moves without supplying an erased descriptor or a generic record layout. */
	private static function inline_mixed_move_binding(ast_function_declaration $template, type_definition $type, int $flags /** int64 */): bool
	{
		if (!$type instanceof inline_box_type_definition || !$type->supports_value_move() || $flags !== Generic_Capabilities::MOVE
			|| $template instanceof library_generic || $template->parent instanceof ast_record_declaration || $template->exported
			|| $template->is_async || $template->returns_reference || $template->variadic_slot() !== null
			|| count($template->generic_arguments) !== 1) return false;
		$binder = array_values($template->generic_arguments)[0];
		$source = $template->parameters[0] ?? null;
		return $source?->type_def() === $binder && $template->return_type_def() === $binder
			&& array_all($template->parameters, static fn(ast_parameter_declaration $parameter) => $parameter->mode === passing_mode::value);
	}

	/** Dense inline predicates use retained class handles or the qualified managed text record copy. */
	private static function runtime_dense_transform_element(type_definition $type, bool $inline_filter = false): bool
	{
		if (self::runtime_required_class_transform_element($type)) return true;
		if (self::nullable_transform_word($type)) return !$inline_filter;
		if (!$type instanceof record_type_definition || $type->declaration->kind !== record_kind::structure
			|| ($type->storage_facts() & Value_Storage::AUTHORED_DROP_MASK)
			|| !Element_Provider::range($type)) return false;
		if (!($type->storage_facts() & Value_Storage::MANAGED)) return !$inline_filter && Element_Provider::fixed_slot($type);
		$fields = array_map(static fn(ast_instance_field $field): type_definition => $field->storage_type(), $type->declaration->fields);
		return count($fields) === 2 && Collection_Transport::matches('transform', 'record_fields', ...array_values($fields));
	}

	/** Use the existing record copy and cleanup plan for values with scalar fields. */
	private static function runtime_scalar_transform_record(type_definition $type): bool
	{
		return $type instanceof record_type_definition && $type->declaration->kind === record_kind::structure
			&& Element_Provider::composed_record($type) && Element_Provider::range($type)
			&& array_all($type->declaration->fields, static fn(ast_instance_field $field): bool =>
				type_registry::is_numeric_scalar($field->storage_type()) || $field->storage_type()->scalar_kind() === value_kind::boolean);
	}

	private static function byte_scalar(type_definition $type): bool
	{
		return $type->scalar_kind() === value_kind::integer && Physical_Storage::byte_member($type);
	}

	private static function nullable_transform_word(type_definition $type): bool
	{
		return value_projection::resolve($type) === value_projection::nullable && $type->operand_payload()->signed_word_scalar();
	}

	/** The named call and collection range share the required class handle lifetime. */
	private static function runtime_required_class_transform_element(type_definition $type): bool
	{
		return Resolved_Value::shared_payload($type)?->declaration->kind === record_kind::class_type
			&& !Resolved_Value::allows_absence($type) && Element_Provider::range($type);
	}

	/** The canonical Runtime 2 transform publishes normalized words or independently owned text. */
	private static function runtime_scalar_transform_element(type_definition $type): bool
	{
		return type_registry::is_numeric_scalar($type) || in_array($type->scalar_kind(), [value_kind::boolean, value_kind::string], true);
	}

	/** Prepare ordered elements once using the destination contract; nested literals inherit their element destination. */
	private static function collection(ast_collection_expression $syntax, type_definition&indexed_collection_type $type, callable $prepare): void
	{
		if ($type instanceof fixed_array_type && count($syntax->elements) !== $type->extent) {
			throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Fixed-array initializer must match extent ' . $type->extent);
		}
		if ($syntax->elements === []) {
			$syntax->settle_collection($type);
			return;
		}
		if (!($type instanceof sequence_initializer_type || $type instanceof fixed_array_type)
			&& !($type instanceof inline_box_type_definition && inline_box_type_definition::supports_positional_table($syntax->source()->flavor))) {
			throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Populated literal requires a sequence-initializable destination');
		}
		$destination = $type->write_type();
		$conversions = [];
		foreach ($syntax->elements as $element) {
			$prepare($element, $destination);
			$conversions[] = $destination->prepare_conversion($element, conversion_context::typed_destination);
		}
		$syntax->settle_collection($type, $conversions);
	}

	/** Only published typed lists and maps support collection literals in declaration defaults. */
	public static function collection_default_type(type_definition $type): bool
	{
		return ($type instanceof record_type_definition && $type->application?->origin->standard_family !== null)
			|| ($type instanceof indexed_collection_type && ($type instanceof sequence_initializer_type || $type instanceof keyed_initializer_type)
				&& !($type instanceof boxed_type_definition));
	}

	/** Field defaults have no local scope. Resolve scalar leaves and watch constants on the declaring layout. */
	public static function field_collection(ast_collection_expression|ast_keyed_collection_expression $syntax,
		type_definition $type, dependency_watcher $watcher, scope $symbols, ?Dependency_Watches $dependencies): void
	{
		if (!self::collection_default_type($type) || $syntax instanceof ast_tuple_expression) {
			throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Collection field default requires a typed vector or hash');
		}
		$prepare = static function (ast_expression $element) use ($watcher, $symbols, $dependencies): void {
			$element->reset_preparation();
			if ($element instanceof ast_unary_expression && $element->operator !== unary_operator::bit_not
				&& ($element->operand instanceof ast_integer_expression || $element->operand instanceof ast_float_expression)) {
				$element->operand->reset_preparation();
				type_registry::prepare_literal($element->operand);
				$element->operand->type_def()->prepare_unary($element);
				return;
			}
			if (($literal = type_registry::literal_type($element)) !== null) {
				$literal->prepare_literal($element);
				return;
			}
			if ($element::class === ast_name_expression::class && !str_contains($element->name, '::')
				&& ($element->constant_only || $element->source()->flavor !== flavor::php)) {
				$file = $element->lexical_root();
				$entry = $symbols->entry($file->constant_key($element->name));
				$dependencies?->watch($entry, $watcher);
				if ($entry->declaration() instanceof ast_constant_declaration) {
					$element->settle_constant($entry);
					return;
				}
				$builtin = $file->type_availability->runtime_constant($file->runtime_constant_key($element->name), $element->source()->flavor);
				if ($builtin !== null) {
					$element->settle_runtime_constant($builtin);
					return;
				}
				throw new diagnostic($element->source(), $element->byte_start(), 'Unknown field initializer constant: ' . $element->name);
			}
			throw new diagnostic($element->source(), $element->byte_start(), 'Collection field default requires scalar literals or constants');
		};
		if ($type instanceof record_type_definition) self::standard_literal($syntax, $type, $prepare, $symbols, $watcher, $dependencies);
		elseif ($syntax instanceof ast_collection_expression) self::collection($syntax, $type, $prepare);
		elseif ($type instanceof keyed_initializer_type) self::keyed_collection($syntax, $type, $prepare);
		else throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Keyed initializer requires an explicitly typed published keyed destination');
	}

	/** Prepare keys and values in source order before binding the keyed initializer. */
	private static function keyed_collection(ast_keyed_collection_expression $syntax,
		(type_definition&keyed_initializer_type)|inline_box_type_definition $type, callable $prepare): void
	{
		foreach ($syntax->entries as $entry) {
			$prepare($entry->key, null);
			$type->prepare_key($entry->key);
			$prepare($entry->value, $type->write_type());
			$entry->conversion = $type->write_type()->prepare_conversion($entry->value, conversion_context::typed_destination);
		}
		$syntax->settle_collection($type);
	}

	/** Index syntax retains its operand rules when bound to an ordinary provider method. */
	private static function prepare_collection_key(ast_collection_call $call, ast_expression $argument, type_definition $key): void
	{
		$site = $call->parent;
		if (($site instanceof ast_index_expression || $site instanceof ast_index_assignment) && $site->index === $argument) {
			$type = $call->receiver->member_type();
			if (Collection_Roles::standard($type, 0) && !$argument->prepare_exact_operand($key)) {
				$label = Collection_Roles::mask($type) & Generic_Capabilities::MAP ? 'Hash key' : 'Vector index';
				throw new diagnostic($argument->source(), $argument->byte_start(), $label . ' requires ' . $key->name);
			}
		} elseif ($site instanceof ast_call_expression && ($site->arguments[1] ?? null) === $argument
			&& $site->source()->flavor === flavor::php && $argument->type_def() !== $key) {
			throw new diagnostic($site->source(), $argument->byte_start(), $site->name . ' requires ' . $key->diagnostic_name());
		}
	}

	/** Read only the published lookup permission. Never use a legacy implementation or storage layout. */
	private static function copied_lookup_available(record_type_definition $map, type_availability $profile): bool
	{
		[$value, $key] = $map->application->arguments;
		if (in_array($value->name, $map->collection_projection($profile)['copied_lookup_payloads'] ?? [], true)
			&& type_registry::resolve($value->name) === $value) return Type_Resolution::nullable_value($value) !== null;
		if ($value instanceof record_type_definition && ($family = $value->application?->origin->standard_family)) {
			$value = type_registry::specialize($family, ...$value->application->arguments);
			if (!$value) return false;
		}
		return type_registry::specialize($map->application->origin->standard_family, $value, $key) instanceof key_lookup_type;
	}

	/** Start with the ordinary empty record. Each call consumes original syntax exactly once.
	 * @param list<int>|null $tail */
	private static function standard_literal(ast_collection_literal $literal, record_type_definition $type, ?callable $prepare,
		scope $symbols, dependency_watcher $watcher, ?Dependency_Watches $dependencies,
		?array $tail /** list<uint16>|null */ = null): void
	{
		$keyed = $literal instanceof ast_keyed_collection_expression;
		$required = $keyed ? Generic_Capabilities::MAP | Generic_Capabilities::INSERT
			: Generic_Capabilities::POSITIONAL | Generic_Capabilities::APPEND;
		if ($literal instanceof ast_tuple_expression || (($keyed || $literal->elements) && !Collection_Roles::standard($type, $required))) {
			throw new diagnostic($literal->source(), $literal->byte_start(), 'Invalid initializer for ' . $type->diagnostic_name());
		}
		$construction = new ast_data_construction($literal->start, $literal->end, [], new Named_Arguments([]));
		$construction->attach($literal);
		$type->require_complete_value($literal, false);
		$construction->settle_construction($type, []);
		$literal->settle_record($construction);
		[$element, $key] = $type->application->arguments + [1=>null];
		foreach ($keyed ? $literal->entries : $literal->elements as $position => $entry) {
			if ($keyed) {
				$prepare($entry->key, $key);
				if (!$entry->key->prepare_exact_operand($key)) throw new diagnostic($entry->source(), $entry->byte_start(), 'Expected hash key of type ' . $key->diagnostic_name());
			}
			$value = $keyed ? $entry->value : $entry;
			if ($prepare !== null) $prepare($value, $element);
			$method = $type->application->weak_cache ? 'cache_insert_initial' : ($keyed ? 'insert_initial' : 'append');
			self::initializer_call($literal, $method, $keyed ? [$entry->key, $value] : [$value],
				$symbols, $watcher, $dependencies, $tail === null ? null : [$tail[$position]]);
		}
	}

	/** Bind already prepared initializer operands to the installed method. @param list<ast_expression> $arguments
	 * @param list<int>|null $approved */
	private static function initializer_call(ast_collection_literal $literal, string $method, array $arguments,
		scope $symbols, dependency_watcher $watcher, ?Dependency_Watches $dependencies,
		?array $approved /** list<uint16>|null */ = null): void
	{
		$type = $literal->type_def();
		$call = new ast_collection_call($literal->start, $literal->end, $method, token_kind::member, $arguments);
		$call->attach($literal);
		$binding = $type->method_symbol($method, $symbols, $watcher, $dependencies, $call);
		if (!$binding instanceof generic_call_binding) throw new diagnostic($literal->source(), $literal->byte_start(), 'Unavailable collection initializer: ' . $method);
		$conversions = $approved ?? [];
		if ($approved === null) foreach ($arguments as $i => $argument) {
			$conversions[] = $binding->parameter_type($i)->prepare_conversion($argument, conversion_context::typed_destination);
		}
		$call->settle_function($binding, $conversions);
		$literal->record_call->initialize_with($call);
	}

	/** A trusted spare-slot append may receive an independent result from a synchronous reader. */
	private static function prepare_fresh_append(ast_append_statement $site, type_definition $type): void
	{
		$source = $site->receiver;
		$value = $site->value;
		if (!$type instanceof record_type_definition || !$source instanceof ast_name_expression || !($local = $source->local_binding())
			|| $local::class !== ast_local_declaration::class || $local->type_def() !== $type
			|| !$value instanceof ast_call_expression || $value->receiver || !$value->has_direct_signature()
			|| !($fn = $value->runtime_binding()) || !$fn->synchronous_reader || $value->suspending_operands
			|| !$value->type_def() instanceof private_value_transfer_type || $value->type_def()->scalar_kind() !== value_kind::string
			|| $site->collection_call->conversion(0) !== value_conversion::identity) return;
		$projection = $type->collection_projection($site->root()->type_availability);
		if (!($projection['fresh_append'] ?? false)) return;
		$field = $projection['values'];
		$buffer = $type->declaration->fields[$field]->type_def();
		if (!$buffer instanceof buffer_type_definition || $buffer->inline || $buffer->element_type !== $value->type_def()) return;
		foreach ($value->arguments as $i => $arg) {
			if ($value->conversion($i) !== value_conversion::identity || !self::inert_reader_operand($arg)
				|| $fn->is_reference($value->named->slots[$i] ?? $i)) return;
		}
		$site->allow_fresh_append($field);
	}

	/** An input may stay borrowed through a suffix of plain reads and prepared integer operations. */
	private static function inert_reader_operand(ast_expression $value): bool
	{
		if ($value instanceof ast_name_expression) {
			$binding = $value->local_binding();
			return ($binding instanceof ast_parameter_declaration && !$binding->type_reference instanceof ast_variadic_type_reference)
				|| ($binding !== null && $binding::class === ast_local_declaration::class);
		}
		if (!$value instanceof ast_binary_expression) return $value->is_effect_free_literal();
		return ($value->numeric_execution === numeric_execution::integer_word || $value->numeric_execution === numeric_execution::native_word)
			&& $value->left_conversion === value_conversion::identity && $value->right_conversion === value_conversion::identity
			&& self::inert_reader_operand($value->left) && self::inert_reader_operand($value->right);
	}

	/** Preserve written order even when names reorder the physical slots.
	 * @param list<ast_expression> $operands
	 * @param list<int> $conversions
	 */
	private static function stable_reads(ast_call_expression $call, runtime_function $fn, array $operands, array $conversions): int
	{
		if (!$fn->synchronous_reader || $call->suspending_operands) return 0;
		$stable = 0;
		for ($i = count($operands) - 1; $i >= 0; --$i) {
			$value = $operands[$i];
			if (($conversions[$i] ?? value_conversion::identity) !== value_conversion::identity || !self::inert_reader_operand($value)) break;
			$slot = $call->named->slots[$i] ?? $i;
			if ($i < 32 && $value instanceof ast_name_expression && $fn->is_const_reference($slot)) $stable |= 1 << $i;
		}
		return $stable;
	}

	/** Only the verified dense prefixes participate. Private lookup state is never a source field. */
	public static function structural_collection(type_definition $type, ast_node $site): ?structural_collection
	{
		if (!$type instanceof record_type_definition) return null;
		$projection = $type->collection_projection($site->root()->type_availability);
		if (!isset($projection['values'])) return null;
		$values = $type->declaration->fields[$projection['values']]->type_def();
		if (!Physical_Storage::compact_header($values)) return null;
		$keys = $projection['keys'] ?? null;
		if ($keys === null) return new structural_collection($values->element_type, $projection['values']);
		$index = $type->declaration->fields[$keys]->type_def();
		if (!Physical_Storage::compact_header($index)) return null;
		return new structural_collection($values->element_type, $projection['values'], $keys, $index->element_type);
	}

	/** Structural codecs visit a list's selected element, never its private record schema.
	 * @param array<string,structural_collection> $lists */
	private static function structural_leaf(type_definition $type, ast_node $site, string $context, array &$lists): type_definition
	{
		if ($site->root()->type_availability->allows_structural_input('runtime-json', $type)) {
			return $type instanceof native_sequence_type ? $type->write_type() : $type;
		}
		if (($projection = self::structural_collection($type, $site)) && $projection->keys === null) {
			$lists[$type->name] = $projection;
			return $projection->element;
		}
		throw new diagnostic($site->source(), $site->byte_start(), "No installed JSON sequence $context");
	}

	/** Both native and standard providers supply a checked, by-value indexed read. */
	private static function checked_indexed_read(ast_index_expression $read): bool
	{
		return self::checked_collection($read->receiver->type_def(), $read->collection_call instanceof ast_collection_call);
	}

	/** A projected operation must belong to the bound standard provider. */
	private static function checked_collection(type_definition $type, bool $projected): bool
	{
		return ($type instanceof readonly_index_lookup_type) || ($projected && Collection_Roles::standard($type, 0));
	}

	/** Only a continuous path of scoped storage providers can be reselected after a key effect. */
	private static function projected_probe_path(ast_index_expression $entry): bool
	{
		$probe = $entry->collection_call;
		if (!$probe) return false;
		$observe = $entry->type_def() instanceof stored_callable_source
			|| ($probe->name === 'at' && (value_projection::resolve($entry->type_def()) === value_projection::nullable
				|| Resolved_Value::is_strong_owner($entry->type_def())));
		if (!$observe && (!$entry->receiver instanceof ast_index_expression
			|| ($probe->name !== 'has' && !$probe->runtime_binding() instanceof prepared_map_lookup))) return false;
		return self::projectable_path($entry);
	}

	/** Native projection requires stored collections through the entire prefix. */
	private static function native_probe_path(ast_index_expression $entry): bool
	{
		do {
			$entry = $entry->receiver;
			if (!$entry->type_def() instanceof nested_index_storage_type) return false;
		} while ($entry instanceof ast_index_expression);
		return ast_index_expression::collection_storage_root($entry) !== null;
	}

	/** Every prefix must provide a scoped element slot for a live observation. */
	private static function projectable_path(ast_index_expression $entry): bool
	{
		do {
			$entry = $entry->receiver;
			if (!(Collection_Roles::mask($entry->member_type()) & Generic_Capabilities::ELEMENT_ACCESS)) return false;
		} while ($entry instanceof ast_index_expression);
		return true;
	}

	/** Keep only identical witnesses across reachable paths. @param ast_take_expression[] $a @param ast_take_expression[] $b @return ast_take_expression[] */
	private static function common_status(array $a, array $b): array
	{
		foreach ($a as $id => $take) if (($b[$id] ?? null) !== $take) unset($a[$id]);
		return $a;
	}

	/** Different takes may consume the same source. Neither status alone can then restore it.
	 * @param array<int,unavailable_storage|ast_take_expression> $a @param array<int,unavailable_storage|ast_take_expression> $b @return array<int,unavailable_storage|ast_take_expression> */
	private static function join_storage(array $a, array $b): array
	{
		foreach (array_intersect_key($a, $b) as $id => $cause) {
			if ($cause !== $b[$id]) $a[$id] = unavailable_storage::consumed;
		}
		return $a + $b;
	}

	/** During this loop only the cursor may observe or change the collection's size. */
	private static function borrowed_append_loop(ast_while_statement $loop, statement_return_target $function): ?ast_local_declaration
	{
		$body = $loop->body->statements;
		if (count($body) !== 2 || !($body[0] instanceof ast_append_statement)
			|| get_class($body[1]) !== ast_update_statement::class) return null;
		$append = $body[0];
		if (!($append->receiver instanceof ast_name_expression) || !($append->receiver->type_def() instanceof borrowed_append_cursor_type)
			|| $append->conversion() !== value_conversion::identity || $function->is_async
			|| ast_function_declaration::produces_iterator($function)) return null;
		$local = $append->receiver->local_binding();
		$read = $append->value;
		$condition = $loop->condition;
		$counter = $body[1]->local_def();
		if (!$local || get_class($local) !== ast_local_declaration::class
			|| get_class($counter) !== ast_local_declaration::class || !$counter->type_def()->signed_word_scalar()
			|| !($read instanceof ast_index_expression) || !($read->receiver instanceof ast_name_expression)
			|| !$read->receiver->refers_to($local) || !self::cursor_integer($read->index)
			|| !($condition instanceof ast_binary_expression) || !self::cursor_integer($condition->left)
			|| !self::cursor_integer($condition->right)) return null;
		$element = $read->type_def();
		if ($element->signed_word_scalar()) return $local;
		if (!($element instanceof record_type_definition)) return null;
		$record = $element->declaration;
		if (!$record->is_data || $record->kind !== record_kind::structure || $record->base_reference !== null
			|| $record->interface_references !== [] || $record->methods !== []) return null;
		foreach ($record->fields as $field) {
			if ($field->initializer !== null || !$field->type_def()->signed_word_scalar()) return null;
		}
		return $local;
	}

	private static function cursor_integer(ast_expression $expression): bool
	{
		if ($expression instanceof ast_integer_expression) return true;
		$local = $expression instanceof ast_name_expression ? $expression->local_binding() : null;
		return $local && get_class($local) === ast_local_declaration::class && $local->type_def()->signed_word_scalar();
	}

	/** Watch each reachable schema once, including recursive owner fields. @param record_type_definition[] $records
	 * @param array<string,structural_collection> $lists */
	public static function check_decode_schema(record_type_definition $record, ast_node $site, scope $symbols, ?Dependency_Watches $dependencies,
		dependency_watcher $owner, array &$records /** array<string,record_type_definition> */, bool $json = false,
		array &$lists /** array<string,structural_collection> */ = [], bool $nominal_text = false): void
	{
		if (isset($records[$record->name])) return;
		$records[$record->name] = $record;
		$node = $record->declaration;
		$uses = dependency_use::record_decode->value;
		if ($json) $uses |= dependency_use::record_json_decode->value | dependency_use::record_result->value;
		$dependencies?->watch($symbols->entry($node->symbol_key()), $owner, $uses);
		if ($node->is_abstract || $node->data_constructor === null || $record->constructor() !== null) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Decoding requires a concrete data record with a generated constructor');
		}
		if ($json && !$site->root()->type_availability->allows_structural_input('runtime-json', $record)) {
			throw new diagnostic($site->source(), $site->byte_start(), 'No installed JSON decoder for ' . $record->diagnostic_name());
		}
		$record->require_destruction($site, true);
		for ($base = $record->base(); $base !== null; $base = $base->base()) {
			$dependencies?->watch($symbols->entry($base->declaration->symbol_key()), $owner);
		}
		foreach ($node->data_constructor->parameters as $field) {
			$type = $field->storage_type();
			if ($nominal_text && Collection_Roles::standard($type, Generic_Capabilities::POSITIONAL)
				&& ($projection = self::structural_collection($type, $site))) {
				$lists[$type->name] = $projection;
				$leaf = $projection->element;
			} else {
				$leaf = $json ? self::structural_leaf($type, $site, "decoder for $record->name::\$$field->short_name", $lists)
					: ($type instanceof native_sequence_type ? $type->write_type() : $type);
			}
			$nested = !Resolved_Value::allows_absence($leaf) || ($json && $type === $leaf)
				? (Resolved_Value::shared_payload($leaf) ?? $leaf) : $leaf;
			if ($nested instanceof record_type_definition) {
				if ($type === $leaf && !$json) {
					if (type_registry::RECORD_RESULT_HEADER === null) {
						throw new diagnostic($site->source(), $site->byte_start(), 'Embedded record decoding requires carrier storage');
					}
					$dependencies?->watch($symbols->entry($nested->declaration->symbol_key()), $owner, dependency_use::record_result->value);
				}
				self::check_decode_schema($nested, $site, $symbols, $dependencies, $owner, $records, $json, $lists, $nominal_text);
			}
			elseif ($leaf->structural_reader() === null
				&& !($nominal_text && self::nominal_json_leaf($leaf))) {
				throw new diagnostic($site->source(), $site->byte_start(), ($json ? 'No JSON decoder for ' : 'No structural decoder for ') . $record->name . '::$' . $field->short_name . ' (' . $type->name . ')');
			}
		}
	}

	private static function borrows_mutably(ast_local_binding $binding): bool
	{
		return ($binding instanceof ast_parameter_declaration && $binding->mode === passing_mode::reference)
			|| ($binding instanceof ast_closure_capture && $binding->by_reference);
	}

	/** @return array{array<int,true>,array<int,true>} Guaranteed assignments on the false and true edges. */
	private static function condition_owner_writes(ast_expression $condition): array
	{
		if ($condition instanceof ast_not_expression) {
			[$no, $yes] = self::condition_owner_writes($condition->operand);
			return [$yes, $no];
		}
		if ($condition instanceof ast_condition_assignment && $condition->target instanceof ast_name_expression && $condition->target->local_binding() !== null) {
			$write = [$condition->target->local_def()->storage_id() => true];
			return [$write, $write];
		}
		if (!$condition instanceof ast_binary_expression) return [[], []];
		[$left_no, $left_yes] = self::condition_owner_writes($condition->left);
		[$right_no, $right_yes] = self::condition_owner_writes($condition->right);
		if ($condition->operator === binary_operator::logical_and) return [array_intersect_key($left_no, $left_yes + $right_no), $left_yes + $right_yes];
		if ($condition->operator === binary_operator::logical_or) return [$left_no + $right_no, array_intersect_key($left_yes, $left_no + $right_yes)];
		$always = array_intersect_key($left_no, $left_yes);
		if (!$condition->operator->lazy()) $always += array_intersect_key($right_no, $right_yes);
		return [$always, $always];
	}

	/**
	 * Keep definite constructor states only where all paths agree.
	 * @param array<string,int>|null $joined
	 * @param array<string,int> $incoming
	 * @return array<string,int>
	 */
	private static function join_initialization(?array $joined /** array<string,int> */, array $incoming /** array<string,int> */): array /** array<string,int> */
	{
		if ($joined === null) return $incoming;
		foreach ($incoming as $name => $state) if ($joined[$name] !== $state) $joined[$name] = 2;
		return $joined;
	}

}
