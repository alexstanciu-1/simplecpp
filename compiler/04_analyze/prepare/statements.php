<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Visits each reachable statement and tracks completion.
 * Stage 3. Use one source-order traversal for ordinary and symbolic bodies and preserve abrupt exits.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::CONTROL)]
#[Responsibilities(Responsibility::EVALUATION, Responsibility::EFFECTS)]
#[MigrationPending('M10')]
trait Preparation_Statements
{
	/**
	 * One traversal per block; completion is transient and never a copied prepared statement tree.
	 * Stage 3. Use one source-order traversal for ordinary and symbolic bodies and preserve abrupt exits.
	 * @param ast_statement[] $syntax
	 */
	#[Action('statement_sequence')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_CONTROL)]
	private function sequence(array $syntax /** list<ast_statement> */, source_file $source,
		?entry_target $target, statement_return_target $function, ?ast_parameter_declaration $view = null): int /** uint8 */
	{
		$generator = ast_function_declaration::produces_iterator($function) ? $function->return_type_def() : null;
		$completion = statement_completion::fallthrough;
		$this->demands?->record(demand_kind::block_begin, $this->owner);
		$scratch = $this->requirements?->scratch;
		$block = $scratch?->block_mark();
		$has_projection = false;
		$previous = null;
		foreach ($syntax as $statement)
		{
			$this->statement_visits++;
			$this->demands?->record(demand_kind::statement_begin, $statement);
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
				$this->demands?->record(demand_kind::yield_value, $statement);
				if ($this->requirements) $this->require_operation($statement, 'generator frame', null);
			}
			elseif ($statement instanceof ast_base_statement) {
				$this->base_initialization($statement->value);
				$this->demands?->record(demand_kind::base_call, $statement);
				if ($this->requirements) $this->require_operation($statement, 'base initialization', null);
			}
			elseif ($statement instanceof ast_loop_transfer) {
				$next = $this->transfer($statement, $source, $generator instanceof generator_type_definition);
			}
			elseif ($statement instanceof ast_foreach_statement) {
				$next = $this->foreach_loop($statement, $source, $target, $function);
				$this->demands?->record(demand_kind::iteration, $statement);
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
				$this->demands?->record(demand_kind::handler, $statement);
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
				$this->demands?->record(demand_kind::alias, $statement);
				if ($this->requirements) $this->require_operation($statement, 'local alias lifetime', null);
			}
			elseif ($statement instanceof ast_local_declaration) {
				$this->declaration($statement);
				if ($statement->initializer->completion() === return_behavior::no_continuation) $next = statement_completion::throws;
				$this->require_inline_box_body($statement->type_def(), $statement);
				if ($generator instanceof generator_type_definition && $statement->type_def() instanceof generator_type_definition) {
					throw new diagnostic($source, $statement->byte_start(), 'Nested cursor locals are deferred');
				}
				$this->demands?->record(demand_kind::local, $statement);
				if ($this->requirements)
					$this->require_operation($statement, 'local initialization', fn() => $this->requirements->local_operation($statement, $this->enclosing_lambda));
			}
			elseif ($statement instanceof ast_field_unset) {
				$this->bind_property_write($statement->target);
				if (Resolved_Value::storage_mode($statement->target->type_def()) !== value_storage_mode::weak) {
					throw new diagnostic($source, $statement->target->byte_start(), 'Field unset requires a weak instance field');
				}
				$this->demands?->record(demand_kind::weak_release, $statement);
				if ($this->requirements) $this->require_operation($statement, 'weak field release', null);
			}
			elseif ($statement instanceof ast_property_compound) {
				$this->prepare_property_compound($statement);
				$this->demands?->record(demand_kind::field_replace, $statement);
				if ($this->requirements)
					$this->require_operation($statement, 'field replacement', fn() => $this->requirements->field_write($statement));
			}
			elseif ($statement instanceof ast_field_assignment) {
				$this->prepare_field_assignment($statement);
				$this->demands?->record(demand_kind::field_assign, $statement);
				if ($this->requirements)
					$this->require_operation($statement, 'field assignment', fn() => $this->requirements->field_write($statement));
			}
			elseif ($statement instanceof ast_index_compound) {
				$this->prepare_index_compound($statement);
				$this->demands?->record(demand_kind::index_replace, $statement);
				if ($this->requirements)
					$this->require_operation($statement, 'indexed replacement', fn() => $this->requirements->indexed_update($statement));
			}
			elseif ($statement instanceof ast_index_assignment) {
				$this->prepare_index_assignment($statement);
				$this->demands?->record(demand_kind::index_assign, $statement);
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
					self::prepare_append_producer($statement, $type);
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
				$this->demands?->record(demand_kind::append, $statement);
				if ($this->requirements)
					$this->require_operation($statement, 'append storage', fn() => $this->requirements->index_write($statement));
			}
			elseif ($statement instanceof ast_storage_write) {
				$this->write($statement);
				if ($statement::class === ast_assignment_statement::class && $statement->operator === null
					&& $statement->value->completion() === return_behavior::no_continuation) $next = statement_completion::throws;
				$this->demands?->record(demand_kind::write, $statement);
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
				$this->demands?->record(demand_kind::suspend, $statement);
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
				$this->demands?->record(demand_kind::discard_call, $statement);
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
						$this->demands?->record(demand_kind::return_conversion, $statement);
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
				if (!$this->enclosing_lambda) $this->demands?->record(demand_kind::return_value, $statement);
				if ($this->requirements && !$this->enclosing_lambda)
					$this->require_operation($statement, 'return delivery', fn() => $this->requirements->return_operation($statement, $function->return_type_def()));
				elseif ($this->enclosing_lambda && $statement->value) $this->publish_input($statement->value);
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
			$this->demands?->record(demand_kind::statement_end, $statement);
			$scratch?->end_temporaries($interval);
			$previous = $statement;
		}
		$this->demands?->record(demand_kind::block_end, $this->owner);
		$scratch?->end_block($block);
		if ($has_projection) Iteration_Observation::projections($syntax);
		return $completion;
	}
}
