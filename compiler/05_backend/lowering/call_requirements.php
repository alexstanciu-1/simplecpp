<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * The selected receiver, argument conversions and return protocol determine each call edge.
 * Stage 3. Derive generic call edges from the same receiver and argument facts as ordinary calls.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CALLS)]
#[Responsibilities(Responsibility::ARGUMENTS, Responsibility::SIGNATURES)]
#[MigrationPending('M09')]
trait Call_Requirements
{
	/** Track storage obligations on canonical binders and composed parameter types. */
	private function storage_input(ast_expression $value): bool
	{
		$type = $value->type_def();
		if ($type->signed_word_scalar() && !$value instanceof ast_call_expression) return $this->input($value);
		if ($value instanceof ast_name_expression) {
			$slot = array_search($type, $this->binders, true);
			if ($slot === false || !$value->local_binding() instanceof ast_local_binding)
				return Generic_Routes::decline($value, 'element.storage_binding', __METHOD__, __LINE__);
			$this->storage($slot);
			return true;
		}
		if (!$value instanceof ast_call_expression) return Generic_Routes::decline($value, 'element.storage_value', __METHOD__, __LINE__);
		if ($value->ordinary_dispatch() || $value->ordinary_receiver()) return $this->input($value);
		if (!$value->has_direct_signature()
			|| !($call = $value->function_def()) instanceof generic_call_binding) return Generic_Routes::decline($value, 'element.storage_value', __METHOD__, __LINE__);
		$parameters = $call->generic_family->declaration()->parameters;
		if (count($value->arguments) !== count($parameters)) return Generic_Routes::decline($value, 'element.storage_arity', __METHOD__, __LINE__);
		// An open owner needs a complete acquisition even when the result is a fixed word.
		foreach ($value->arguments as $i => $argument) {
			$j = $value->named->slots[$i] ?? $i;
			if ($parameters[$j]->mode !== passing_mode::value || !Physical_Storage::owner_offsets($argument->type_def())) continue;
			if (!$this->collection && !$this->vector_output && !self::local_storage($argument->type_def()))
				$this->require_projection();
			$this->owner_use($argument->type_def());
			if ($this->record) return $this->projected_call($value);
		}
		$inputs = [];
		foreach ($value->arguments as $i => $argument) {
			$j = $value->named->slots[$i] ?? $i;
			if ($call->closed() || ($parameters[$j]->mode === passing_mode::value && Physical_Storage::direct_field_word($parameters[$j]->type_def())
				&& $argument->type_def() === $parameters[$j]->type_def() && $value->conversion($i) === value_conversion::identity)) {
				if (!$this->input($argument)) return false;
				$inputs[$j] = -1;
				continue;
			}
			$slot = array_search($argument->type_def(), $this->binders, true);
			if ($slot === false || $argument->type_def() !== $call->parameter_type($j)
				|| $value->conversion($i) !== value_conversion::identity || !$argument instanceof ast_name_expression
				|| !$argument->local_binding() instanceof ast_local_binding) return Generic_Routes::decline($argument, 'element.storage_argument', __METHOD__, __LINE__);
			if ($parameters[$j]->mode === passing_mode::reference) {
				if (!$argument->type_def() instanceof generic_parameter_type) return Generic_Routes::decline($argument, 'element.storage_reference', __METHOD__, __LINE__);
				if ($argument->local_binding() instanceof ast_parameter_declaration) $this->write_parameter($argument->local_binding());
			}
			$inputs[$j] = $slot;
			if ($parameters[$j]->mode === passing_mode::value) {
				$this->relay($slot);
				$this->storage($slot);
				$this->scratch->reserve();
			}
		}
		ksort($inputs);
		$this->call(new generic_call_edge($value, $call, $this->binders, false, $inputs));
		return true;
	}

	/** A private owner supplies both the complete address and any demanded header fields. */
	private function owner_argument(ast_expression $arg, record_type_definition $type): bool
	{
		if (!$type->supports_value_copy()) return false;
		if (self::local_storage($type)) {
			$arg->publish_projection(projected_delivery::fixed_argument);
			return $this->delivery($arg);
		}
		$this->owner_use($type);
		return $this->acquire_owner($arg, $type, argument: true);
	}

	/** Restrict physical operations to prepared collection members and exact value transfers. */
	private function operation(ast_call_expression $call): bool
	{
		if (!$this->collection || isset($call->named)) return false;
		if (!$call->runtime_binding() && !$call->cardinality) return false;
		if (!$call->receiver) {
			if (!$call->cardinality || count($call->arguments) !== 1) return false;
			return $this->receiver_name($call->arguments[0]);
		}
		if (!$this->receiver_name($call->receiver)) return false;
		$receiver = $call->receiver->type_def();
		$args = $call->arguments;
		if ($call->name === 'remove') $this->removal = true;
		if (in_array($call->name, ['has', 'remove'], true)) return count($args) === 1 && $this->index($args[0], $receiver);
		if ($receiver instanceof buffer_type_definition) {
			if ($this->record && $call->runtime_binding()?->is_reference(0)) $this->record->write_receiver();
			if (in_array($call->name, ['capacity', 'initialized_count'], true)) {
				if (!$receiver->inline) return !$args;
				if ($this->record) return !$args && $this->record->require_buffer($receiver->element_type, $this->binders, Generic_Policy::projected_locals());
				$this->buffer_layout = true;
				return !$args;
			}
			if ($call->name === 'compare_range') {
				return $this->index($args[0], $receiver) && $this->receiver_name($args[1])
					&& $this->index($args[2], $receiver) && $this->index($args[3], $receiver);
			}
			if (Generic_Policy::compact_buffers()) {
				if ($this->record) {
					if (!$this->record->require_buffer($receiver->element_type, $this->binders,
						Generic_Policy::projected_locals() && $receiver->inline > 0)) return false;
				} else $this->buffer_layout = true;
			}
			if ($call->name === 'clear' || $call->name === 'reset') return !$args;
			if ($call->name === 'copy_from' || $call->name === 'grow_and_copy_from') {
				$i = $call->name === 'copy_from' ? 0 : 1;
				return (!$i || $this->index($args[0], $receiver)) && $this->index($args[$i], $receiver)
					&& $this->receiver_name($args[$i + 1]) && $this->index($args[$i + 2], $receiver)
					&& $this->index($args[$i + 3], $receiver);
			}
			$append = $call->name === 'construct_next';
			if (!$append && !$this->index($args[0], $receiver)) return false;
			if (in_array($call->name, ['grow_to', 'compact', 'truncate', 'erase'], true)) return true;
			$this->slot_access = true;
			if ($this->record && !$this->record->require_slot($receiver->element_type, $this->binders)) return false;
			if ($call->name === 'read_initialized') return true;
			if ($append || $call->name === 'construct_repeated') $this->insertion = true;
			else $this->replacement = true;
			$input = $args[$append ? 0 : 1];
			return $input->type_def() === $receiver->element_type && $this->delivery($input);
		}
		if (native_index_layout::of($receiver) !== native_index_layout::dense) return false;
		if ($call->name === 'resize') {
			$this->insertion = true;
			if ($this->record && !$this->record->require_slot($receiver->collection_element(), $this->binders)) return false;
			$this->slot_access = true;
		}
		return match ($call->name) {
			'capacity', 'clear', 'compact' => !$args,
			'reserve' => count($args) === 1 && $this->index($args[0], $receiver),
			'resize' => count($args) === 2 && $this->index($args[0], $receiver) && $args[1]->type_def() === $receiver->collection_element() && $this->delivery($args[1]),
			default => false,
		};
	}

	/**
	 * Use the settled callable signature and argument modes to bind the call site.
	 * Stage 3. Derive generic call edges from the same receiver and argument facts as ordinary calls.
	 */
	#[Action('call_requirements')]
	#[Consumes(Contract::SEMANTIC_CALL)]
	#[Produces(Contract::PHYSICAL_CALL)]
	public function invocation(ast_call_expression|ast_construction_expression|ast_collection_literal $value): bool
	{
		if ($value->ordinary_storage()) return true;
		if (($value instanceof ast_call_expression && $value->ordinary_dispatch())
			|| ($value instanceof ast_construction_expression && !Generic_Capabilities::symbolic($value->type_def()))) {
			$this->worker_values = false;
			$arguments = $value instanceof ast_call_expression && $value->runtime_binding() ? $value->runtime_operands() : $value->arguments;
			foreach ($arguments as $argument) if (!$this->delivery($argument)) return false;
			return true;
		}
		// Closed runtime observers may read a temporary. The receiver still publishes its own dependencies.
		if ($value instanceof ast_call_expression && $value->receiver && ($value->ordinary_receiver()
			|| $value->runtime_binding() instanceof result_error_function
			|| ($value->runtime_binding() && !$value->runtime_binding()->is_reference(0)
				&& $value->receiver->type_def() instanceof native_field_value
				&& !Generic_Capabilities::symbolic($value->receiver->type_def()) && self::local_storage($value->type_def())))) {
			$this->worker_values = false;
			if (!$this->input($value->receiver)) return false;
			foreach ($value->arguments as $argument) if (!$this->delivery($argument)) return false;
			return true;
		}
		if (($value instanceof ast_index_expression || $value instanceof ast_call_expression) && $value->collection_call) {
			return $this->input($value->collection_call);
		}
		if ($value instanceof ast_call_expression && ($binding = $value->callable_binding()) instanceof ast_local_declaration
			&& ($type = $binding->type_def()) instanceof lexical_callable_source && ($entry = $type->saved_initializer($binding))?->entry_providers) {
			$signature = $type->invocation_signature();
			foreach ($value->arguments as $i => $argument) {
				$slot = $value->named->slots[$i] ?? $i;
				if ($provider = $entry->entry_providers[$slot] ?? null) {
					$mode = $signature->input_mode($slot);
					if ($mode === passing_mode::value && $provider->integer() && $value->conversion($i) === value_conversion::integer_checked) {
						$this->conversion($argument, $value->conversion($i), $signature->inputs[$slot]);
					} elseif ($value->conversion($i) !== value_conversion::identity || $argument->type_def() !== $signature->inputs[$slot]) {
						return Generic_Routes::decline($argument, 'element.callback_argument', __METHOD__, __LINE__);
					}
					if ($mode === passing_mode::reference) {
						if (!$argument instanceof ast_name_expression)
							return Generic_Routes::decline($argument, 'element.callback_reference', __METHOD__, __LINE__);
						if (($local = $argument->local_binding()) instanceof ast_parameter_declaration) $this->write_parameter($local);
					}
				}
				if (!$this->delivery($argument)) return false;
			}
			// Each symbolic value slot owns a snapshot, including omitted arguments.
			foreach ($entry->entry_providers as $slot => $provider) {
				if ($slot !== 'result' && $signature->input_mode($slot) !== passing_mode::value) continue;
				$this->scratch->reserve();
				$this->record->snapshot($provider->slot);
			}
			return true;
		}
		if ($value instanceof ast_call_expression && ($callback = $value->callable_binding()) instanceof ast_parameter_declaration) {
			$type = $callback->type_def();
			if (!$type instanceof callback_type_definition || count($value->arguments) !== 1)
				return Generic_Routes::decline($value, 'element.callback_shape', __METHOD__, __LINE__);
			$arg = $value->arguments[0];
			if ($arg->type_def() !== $type->inputs[0] || $value->conversion(0) !== value_conversion::identity)
				return Generic_Routes::decline($arg, 'element.callback_argument', __METHOD__, __LINE__);
			if ($type->input_mode(0) === passing_mode::value) {
				$slot = array_search($arg->type_def(), $this->binders, true);
				if ($slot === false) return Generic_Routes::decline($arg, 'element.callback_binding', __METHOD__, __LINE__);
				if ($this->record) {
					if (!$this->record->snapshot_value($arg->type_def(), $this->binders)) return false;
				} else $this->storage($slot);
				$this->scratch->reserve();
				if (!$arg instanceof ast_name_expression) return $this->delivery($arg);
			}
			if (!$arg instanceof ast_name_expression || !($source = $arg->local_binding()) instanceof ast_local_binding)
				return Generic_Routes::decline($arg, 'element.callback_argument', __METHOD__, __LINE__);
			return $type->input_mode(0) !== passing_mode::reference
				|| ($source instanceof ast_parameter_declaration && $source->mode === passing_mode::reference)
				|| Generic_Routes::decline($arg, 'element.callback_reference', __METHOD__, __LINE__);
		}
		if ($value instanceof ast_call_expression) {
			if ($this->whole && $value->has_direct_signature() && $value->function_def() instanceof generic_call_binding)
				return $this->storage_input($value);
			$base = $value->receiver ?? $value->arguments[0] ?? null;
			if ($base && !$this->collection && $this->record) $this->projected_collection($base);
			if ($this->collection && $this->operation($value)) return true;
		}
		if ($this->record) return $this->projected_call($value);
		if (!$value instanceof ast_call_expression || !$value->has_direct_signature())
			return $this->missing_input($value);
		$target = $value->function_def();
		if (!$target instanceof generic_call_binding) return Generic_Routes::decline($value, 'element.call_target', __METHOD__, __LINE__);
		$fn = $target->generic_family->declaration();
		$forward = $this->collection && $value->arguments && $target->parameter_type(0) === $this->collection;
		// An untouched container can also be forwarded as a single value.
		if ($forward && $fn->parameters[0]->type_def() instanceof generic_parameter_type) {
			if ($this->scratch->slots || $this->edges || $this->slot_access || $this->removal || $this->replacement || $this->equality)
				return Generic_Routes::decline($value, 'element.collection_relay', __METHOD__, __LINE__);
			$this->whole = true;
			$this->binders[] = $this->collection;
			return $this->storage_input($value);
		}
		if (!$forward && $target->return_type_def() !== $this->element && !Physical_Storage::direct_field_word($target->return_type_def())
			&& $target->return_type_def()->return_behavior() !== return_behavior::no_value)
			return Generic_Routes::decline($value, 'element.call_result', __METHOD__, __LINE__);
		if ($forward && $target->return_type_def() !== $this->element && !$target->return_type_def()->signed_word_scalar()
			&& $target->return_type_def()->return_behavior() !== return_behavior::no_value)
			return Generic_Routes::decline($value, 'element.forward_result', __METHOD__, __LINE__);
		if (!$fn->accepts_argument_count(count($value->arguments))) return Generic_Routes::decline($value, 'element.call_arity', __METHOD__, __LINE__);
		$forwarded_key = $forward && $this->collection instanceof native_index_storage_type ? $this->collection->collection_key() : null;
		$direct_integer = !$this->collection && !$this->whole
			&& count($value->arguments) === 1 && $this->element instanceof generic_parameter_type
			&& $this->element->promises(Generic_Capabilities::INTEGER);
		foreach ($value->arguments as $i => $argument) {
			$slot = $value->named->slots[$i] ?? $i;
			$type = $target->parameter_type($slot);
			$local = $argument instanceof ast_name_expression ? $argument->local_binding() : null;
			$parameter = $local instanceof ast_parameter_declaration;
			if ($parameter && $type instanceof pointer_callable_source && $type->matches($argument->type_def())
				&& $value->conversion($i) === value_conversion::identity) continue;
			if ($type !== $argument->type_def() || $value->conversion($i) !== value_conversion::identity)
				return Generic_Routes::decline($argument, 'element.argument_conversion', __METHOD__, __LINE__);
			if ($direct_integer && $type === $this->element && $fn->parameters[$slot]->mode === passing_mode::value) {
				$source = $argument instanceof ast_ownership_expression && $argument->transfer === move_postcondition::unavailable
					? $argument->operand : $argument;
				// With one argument there is no later call-site effect to snapshot around.
				if ($source instanceof ast_name_expression && $this->input($source)) continue;
			}
			if ($forward && $type === $this->collection) {
				$mode = $fn->parameters[$slot]->mode;
				if (!$this->receiver_name($argument) || ($mode !== passing_mode::readonly_reference
					&& $mode !== passing_mode::reference))
					return Generic_Routes::decline($argument, 'element.forward_receiver', __METHOD__, __LINE__);
				continue;
			}
			if ($fn->parameters[$slot]->mode === passing_mode::reference) {
				$private = $local instanceof ast_local_declaration;
				if (!$this->collection && Physical_Storage::direct_field_word($type) && record_projection::fixed_reference($fn->parameters[$slot]) !== null
					&& ($private || ($parameter && $local->mode === passing_mode::value))) continue;
				if (!$local || $type !== $this->element)
					return Generic_Routes::decline($argument, 'element.reference_argument', __METHOD__, __LINE__);
				if ($parameter) $this->write_parameter($local);
				elseif (!$private && !$local instanceof ast_writable_element)
					return Generic_Routes::decline($argument, 'element.reference_binding', __METHOD__, __LINE__);
			}
			if (!$forward && $type !== $this->element && $type instanceof generic_parameter_type
				&& $parameter
				&& $fn->parameters[$slot]->mode === passing_mode::readonly_reference) continue;
			if ($forward && ($this->collection instanceof buffer_type_definition || native_index_layout::of($this->collection) === native_index_layout::dense)
				&& $fn->parameters[$slot]->type_def() === $type && $type->signed_word_scalar()
				&& $fn->parameters[$slot]->mode === passing_mode::value && $this->index($argument)) continue;
			// A fixed control argument has no element descriptor, including on recursive edges.
			if (!$this->collection && Physical_Storage::direct_field_word($type) && $fn->parameters[$slot]->type_def() === $type
				&& $fn->parameters[$slot]->mode === passing_mode::value) {
				if (!$this->input($argument)) return false;
				continue;
			}
			if ($type === $forwarded_key) {
				if (!$this->index($argument)) return Generic_Routes::decline($argument, 'element.forward_key', __METHOD__, __LINE__);
				if ($fn->parameters[$slot]->mode === passing_mode::value) $this->key_snapshot = true;
			} else {
				if ($type !== $this->element && self::has_callback($fn) && $type instanceof generic_parameter_type
					&& $parameter
					&& ($input = array_search($type, $this->binders, true)) !== false) {
					$this->storage($input);
				} else {
					if ($type !== $this->element) return Generic_Routes::decline($argument, 'element.argument_type', __METHOD__, __LINE__);
					if (!$this->input($argument)) return false;
				}
			}
			if ($fn->parameters[$slot]->mode === passing_mode::value && $type instanceof generic_parameter_type) {
				$position = Physical_Storage::binding_position($type, $this->binders);
				if (is_int($position)) $this->relay($position);
			}
			$this->scratch->reserve();
		}
		$this->call(new generic_call_edge($value, $target, $this->binders, $forward));
		return true;
	}

	/** Bind a projected receiver, then stage arguments in written order before any omitted defaults. */
	private function projected_call(ast_call_expression|ast_construction_expression|ast_collection_literal $value): bool
	{
		$constructor = $call = $value->record_call ?? null;
		if ($call) {
			if (count($call->named->slots) !== count($value->type_def()->declaration->fields))
				return Generic_Routes::decline($value, 'element.constructor_arity', __METHOD__, __LINE__);
		} elseif ($value instanceof ast_call_expression && $value->has_direct_signature()) {
			$call = $value;
			$target = $call->function_def();
			if (!$target instanceof generic_call_binding && !($target instanceof ast_function_declaration && ($target->generic_method_origin || $target->generic_origin)))
				return Generic_Routes::decline($value, 'element.record_call_target', __METHOD__, __LINE__);
			if ($call->receiver && !$this->input($call->receiver)) return false;
			if (($call->receiver instanceof ast_index_expression && $call->receiver->collection_call)
				|| ($call->receiver instanceof ast_call_expression && Collection_Roles::mask($call->receiver->type_def()))) {
				$type = $call->receiver->type_def();
				if (!$this->record->owner($type, $this->binders)) return Generic_Routes::decline($value, 'element.receiver_owner', __METHOD__, __LINE__);
				$this->scratch->reserve(count($type->declaration->fields));
			}
			$forward = false;
			$container = null;
			$tables = [];
			if ($this->collection) {
				foreach ($call->arguments as $i => $argument) {
					$slot = $call->named->slots[$i] ?? $i;
					$param = $target instanceof generic_call_binding ? $target->parameter_type($slot) : $target->parameters[$slot]->type_def();
					if ($param !== $argument->type_def() || !$this->receiver_name($argument)) continue;
					$forward = true;
					$container = native_index_layout::of($param) === native_index_layout::table ? $param : null;
					if ($container)
						$tables[$slot] = $argument instanceof ast_field_expression ? $argument->field : $argument->local_binding()->id;
				}
			}
			$roles = [];
			if ($container) {
				// Table providers use physical value/key order independently of declaration order.
				$roles = [Physical_Storage::binding_position($container->collection_element(), $this->binders),
					Physical_Storage::binding_position($container->collection_key(), $this->binders)];
			}
			// Bind applications before the edge freezes its source-to-provider map.
			if ($target instanceof generic_call_binding) {
				foreach ($target->generic_arguments as $actual) $this->record->bind_product($actual, $this->binders);
			}
			$this->call(new generic_call_edge($call, $target, $this->binders, $forward, $roles, $call->receiver instanceof ast_this_expression, $tables));
		} else return $this->missing_input($value);
		// Lowering retires private arguments before exposing a word or completing a void call.
		$mark = $this->scratch->temporary_mark();
		foreach ($call->arguments as $i => $arg) {
			$split = $row = false;
			if ($value instanceof ast_call_expression) {
				$this->record->field_use($arg, $this->binders);
				$fn = $target instanceof generic_call_binding ? $target->generic_family->declaration() : $target;
				$slot = $call->named->slots[$i] ?? $i;
				if (record_projection::fixed_reference($fn->parameters[$slot]) === 'ordinary') {
					if (!$this->delivery($arg)) return false;
					continue;
				}
				// An open adapter is already bound by the caller. Only forward an exact input frame.
				if ($fn->parameters[$slot]->type_def() instanceof callback_type_definition) {
					if (!$arg instanceof ast_name_expression || !$arg->local_binding() instanceof ast_parameter_declaration
						|| !Generic_Capabilities::symbolic($arg->type_def()) || $call->conversion($i) !== value_conversion::identity)
						return Generic_Routes::decline($arg, 'element.callback_argument', __METHOD__, __LINE__);
					continue;
				}
				if ($fn->parameters[$slot]->mode === passing_mode::value && $arg->type_def() instanceof generic_parameter_type) {
					$position = Physical_Storage::binding_position($arg->type_def(), $this->binders);
					if ($position === null) return Generic_Routes::decline($arg, 'element.argument_binding', __METHOD__, __LINE__);
					$this->record->snapshot($position);
				}
				if (Collection_Roles::mask($arg->type_def()) && Collection_Roles::mask($call->type_def())
					&& $fn->parameters[$slot]->mode !== passing_mode::value) {
					if (!$arg instanceof ast_name_expression) return Generic_Routes::decline($arg, 'element.borrowed_owner', __METHOD__, __LINE__);
					if (($input = $arg->local_binding()) instanceof ast_parameter_declaration) $this->record->read_owner($input);
				}
				// A whole local owner and an acquired row have contiguous storage. Independent field places do not.
				$whole = false;
				if ($arg->type_def() instanceof record_type_definition && $fn->parameters[$slot]->type_def() instanceof generic_parameter_type) {
					$local = $arg instanceof ast_name_expression ? $arg->local_binding() : null;
					$copy = $fn->parameters[$slot]->mode === passing_mode::value;
					$whole = ($local instanceof ast_local_declaration && !$local->ordinary_storage
						&& (isset($this->row_snapshots[$local->storage_id()]) || Physical_Storage::owner_offsets($arg->type_def())))
						|| ($copy && record_projection::whole_row($arg))
						|| ($copy && ($local || $arg instanceof ast_selection_expression || $arg->projection === projected_delivery::split_row)
							&& $this->record->materialize_row($arg->type_def(), $this->binders));
					if ($whole && !$local && $arg->projection !== projected_delivery::whole_row)
						$arg->publish_projection(projected_delivery::split_row);
					if ($whole && $local instanceof ast_parameter_declaration) $this->record->read($arg);
					$row = $copy;
					if (!$whole || !($copy ? $this->reserve_row($arg->type_def())
						: $this->record->require_type($arg->type_def(), $this->binders)))
						return Generic_Routes::decline($arg, 'element.contiguous_argument', __METHOD__, __LINE__);
				}
				if (!$whole && !$this->row_delivery($arg)) return false;
				// An owning call needs a whole snapshot. Independent addresses alone cannot supply it.
				if (!$whole && $fn->parameters[$slot]->mode === passing_mode::value && $arg->type_def() instanceof record_type_definition) {
					if (Physical_Storage::owner_offsets($arg->type_def())) {
						if ($call->conversion($i) !== value_conversion::identity || !$this->owner_argument($arg, $arg->type_def()))
							return Generic_Routes::decline($arg, 'element.owning_argument', __METHOD__, __LINE__);
						continue;
					}
					$split = !record_projection::whole_row($arg);
				}
				if ($fn->parameters[$slot]->mode === passing_mode::reference && $arg instanceof ast_field_expression
					&& $arg->receiver instanceof ast_this_expression) $this->record->write_receiver();
				if ($fn->parameters[$slot]->mode === passing_mode::reference && $arg->type_def() instanceof generic_parameter_type
					&& $arg instanceof ast_name_expression && $arg->local_binding() instanceof ast_parameter_declaration)
					$this->write_parameter($arg->local_binding());
				if ($fn->parameters[$slot]->mode === passing_mode::value && $arg instanceof ast_ownership_expression
					&& $arg->transfer === move_postcondition::unavailable && $arg->type_def() instanceof generic_parameter_type
					&& $arg->type_def()->promises(Generic_Capabilities::INTEGER)) $arg = $arg->operand;
			}
			if ($call->conversion($i) !== value_conversion::identity) return Generic_Routes::decline($arg, 'element.argument_conversion', __METHOD__, __LINE__);
			if (!$this->input($arg)) return false;
			// A whole producer delivered as fields already owns its result place.
			if ($row || $arg->projection === projected_delivery::whole_row) continue;
			if ($split) {
				if (!$this->reserve_fields($arg->type_def(), $arg))
					return Generic_Routes::decline($arg, 'element.owning_argument', __METHOD__, __LINE__);
			} else $this->scratch->reserve();
		}
		if (!$constructor && ($value->type_def()->return_behavior() === return_behavior::no_value
			|| Physical_Storage::direct_field_word($value->type_def()))) $this->scratch->end_temporaries($mark);
		// Named construction places defaults after all written operands.
		if ($constructor && count($call->arguments) < count($call->named->slots)) {
			$fields = array_values($value->type_def()->declaration->fields);
			foreach (array_slice($call->named->slots, count($call->arguments)) as $slot) {
				$field = $fields[$slot];
				if (!$field->initializer) return Generic_Routes::decline($value, 'element.constructor_arity', __METHOD__, __LINE__);
				if ($field->conversion !== value_conversion::identity)
					return Generic_Routes::decline($field->initializer, 'element.argument_conversion', __METHOD__, __LINE__);
				if (!$this->input($field->initializer)) return false;
				$this->scratch->reserve();
			}
		}
		return true;
	}
}
