<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Binds published runtime calls to prepared operands.
 * Stage 3. Use shared argument admission for ordinary and generic runtime targets.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::OPERATIONS, Responsibility::CONVERSIONS)]
#[MigrationPending('M15')]
trait Preparation_Runtime_Calls
{
	/**
	 * Validate supplied runtime arguments against their generated signature.
	 * Stage 3. Use shared argument admission for ordinary and generic runtime targets.
	 */
	#[Action('runtime_call')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_CALL)]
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
}
