<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../argument_evaluation.php';

/** Evaluate written operands before binding their results to positional ABI slots. */
trait Scalar_Calls
{
	/** A mutable variadic binding owns its vector for the current invocation. */
	private function copy_mutable_pack(ast_parameter_declaration $parameter, int $index): void
	{
		$place = $this->locals[spl_object_id($parameter)] = $this->function->place('vector');
		$this->function->define(scalar_opcode::vector_copy, [$place, "p$index"]);
		$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::vector, $place);
		++$this->next_guard;
	}

	/** Select pack storage or materialize the vector used as the call argument. */
	private function pack(ast_expression $source): string|scalar_place
	{
		if (($source instanceof ast_field_expression || ($source instanceof ast_name_expression && $source->declaration() instanceof ast_global_declaration)
			|| ($source instanceof ast_call_expression && $source->reference_origin() !== null))
			&& $source->type_def() === type_vector_int64::instance()) {
			return $this->collection_place($source);
		}
		if (!$source instanceof ast_name_expression || $source->type_def() !== type_vector_int64::instance()) Scalar_Lowering::unsupported($source);
		$slot = $this->aliases[$source->name] ?? $this->locals[spl_object_id($source->local_def())] ?? null;
		if (!is_string($slot) && !($slot instanceof scalar_place && $slot->type === 'vector')) Scalar_Lowering::unsupported($source);
		return $slot;
	}

	/** An await resumes in its current coroutine or drives the scheduler from a synchronous caller. */
	private function awaited_operand(ast_expression $expression): ast_expression
	{
		if (!$expression instanceof ast_await_expression) return $expression;
		if ($expression->suspends !== $this->function->signature->async) Scalar_Lowering::unsupported($expression);
		return $expression->operand;
	}

	/** A suspending right operand requires its write destination to survive until resumption. */
	private function suspending_operand(ast_expression $e): bool
	{
		if ($e instanceof ast_construction_expression) {
			foreach ($e->arguments as $argument) {
				if ($this->suspending_operand($argument)) return true;
			}
			return false;
		}
		return match (true) {
			$e instanceof ast_await_expression, $e instanceof ast_comparison_chain, $e instanceof ast_match_expression,
				$e instanceof ast_collection_expression, $e instanceof ast_keyed_collection_expression => $e->suspends,
			$e instanceof ast_call_expression => $e->suspending_operands,
			$e instanceof ast_binary_expression => $this->suspending_operand($e->left) || $this->suspending_operand($e->right),
			$e instanceof ast_ternary_expression => $this->suspending_operand($e->condition)
				|| ($e->when_true !== null && $this->suspending_operand($e->when_true)) || $this->suspending_operand($e->when_false),
			$e instanceof ast_index_expression => $this->suspending_operand($e->receiver) || $this->suspending_operand($e->index),
			$e instanceof ast_field_expression, $e instanceof ast_qualified_data => $this->suspending_operand($e->receiver),
			$e instanceof ast_unary_expression, $e instanceof ast_not_expression, $e instanceof ast_cast_expression,
				$e instanceof ast_isset_expression, $e instanceof ast_nullsafe_member, $e instanceof ast_object_access_expression,
				$e instanceof ast_throw_expression, $e instanceof ast_ownership_expression => $this->suspending_operand($e->operand),
			$e instanceof ast_take_expression => $this->suspending_operand($e->input),
			$e instanceof ast_condition_assignment => $this->suspending_operand($e->value),
			default => false,
		};
	}

	/** Construct a pack from a typed literal or snapshot existing vector storage. */
	private function pack_snapshot(ast_expression $source): string
	{
		if ($source::class !== ast_collection_expression::class) {
			$slot = $source instanceof ast_name_expression ? $this->pack($source) : $this->scalar_collection_operand($source);
			return $this->function->define($slot instanceof scalar_place ? scalar_opcode::vector_pack : scalar_opcode::pack_copy, [$slot]);
		}
		$elements = [];
		foreach ($source->elements as $i => $element) {
			if ($source->element_conversion($i) !== value_conversion::identity) Scalar_Lowering::unsupported($element);
			$elements[] = $this->value($element);
		}
		return $this->function->define(scalar_opcode::pack, $elements);
	}

	/** Release caller-owned argument snapshots as soon as the discarded call completes. */
	private function scoped_call_statement(ast_call_expression $site): void
	{
		if ($site->type_def() instanceof generator_type_definition) {
			$this->scoped(fn() => $this->open_cursor($site));
			return;
		}
		if (self::record_carrier($site->type_def())) {
			$this->scoped(fn() => $this->optional_record_operand($site));
			return;
		}
		if ($site->runtime_binding() instanceof dump_function) {
			$this->dump_operand($site->arguments[0]);
			return;
		}
		if ($site->runtime_binding()?->name() === 'vector_filled' && ($type = $site->type_def()) instanceof vector_type_definition) {
			$this->scoped(fn() => match ($type) {
				type_vector_int64::instance() => $this->scalar_collection_operand($site),
				type_vector_string::instance() => $this->string_vector_operand($site, false),
				default => $this->sequence_source($site),
			});
			return;
		}
		if ($this->copied_hash_binding($site) !== null) {
			$this->scoped(fn() => $site->type_def() instanceof type_nullable_string ? $this->nullable_string_operand($site) : $this->carrier_operand($site));
			return;
		}
		if (($binding = $this->runtime_binding($site, $site->type_def())) !== null) {
			$this->scoped(function () use ($binding, $site) {
				$this->function->instructions[] = $this->runtime_call($binding, $site, null);
			});
			return;
		}
		$signature = $this->published_direct_signature($site);
		if (($signature !== null && ($signature->indirect_result() || $signature->output === 'string' || in_array('snapshot', $signature->inputs, true) || in_array('string', $signature->parameter_types, true)))
			|| self::box_kind($site->type_def()) !== null || Lowered_Declarations::managed_record($site->type_def()) || in_array($site->type_def(), [type_vector_string::instance(), type_vector_int64::instance()], true) || self::error_type($site->type_def()) !== null || ($signature === null && $site->type_def()->scalar_kind() === value_kind::string) || $site->type_def() instanceof record_handle_definition) {
			$this->scoped(fn() => $this->call($site));
			return;
		}
		foreach ($site->runtime_binding() !== null ? $site->runtime_operands() : $site->arguments as $arg) {
			if ($arg instanceof ast_field_expression || Lowered_Declarations::managed_record($arg->type_def()) || in_array($arg->type_def(), [type_vector_string::instance(), type_vector_int64::instance()], true) || self::native_handle($arg->type_def()) || self::error_type($arg->type_def()) !== null || $arg->type_def()->scalar_kind() === value_kind::string || Lowered_Declarations::handle($arg->type_def())) {
				$this->scoped(fn() => $this->call($site));
				return;
			}
		}
		$this->call($site);
	}

	/** Read the published private signature for a resolved direct source call. */
	private function published_direct_signature(ast_call_expression $site): ?scalar_signature
	{
		$target = $site->has_direct_signature() ? $site->implementation() : null;
		return $target instanceof ast_function_declaration ? ($this->signatures[spl_object_id($target)] ?? null) : null;
	}

	/** Consume prepared labels and defaults. Unpacking takes a private snapshot at its written position. */
	private function call(ast_call_expression $site, ?scalar_place $destination = null): int|string|scalar_place
	{
		if ($site instanceof ast_file_call && $site->once) return $this->file_once($site);
		return $this->call_value($site, $destination);
	}

	/** Select the file before evaluating arguments. Unwinding restores an unfinished attempt. */
	private function file_once(ast_file_call $site): int
	{
		$this->begin_flow();
		$attempt = $this->function->place('file_link');
		$ready = $this->function->define(scalar_opcode::file_try, [$attempt, $this->file_slots[spl_object_id($site->function_def())]]);
		$run = $this->label('file_run');
		$done = $this->label('file_done');
		$this->function->instructions[] = new lowered_branch('ne', $ready, 0, $run, $done);
		$this->function->instructions[] = $run;
		$this->scoped(function () use ($attempt, $site) {
			$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::file_attempt, $attempt);
			++$this->next_guard;
			$this->call_value($site, null);
			$this->function->define(scalar_opcode::file_finish, [$attempt]);
		});
		$this->jump($done);
		$this->function->instructions[] = $done;
		return 0;
	}

	/** Lower a call whose operands are now eligible for evaluation. */
	private function call_value(ast_call_expression $site, ?scalar_place $destination): int|string|scalar_place
	{
		if ($site->payload_case !== null) {
			$slot = $this->payload_enum_value($site->payload_case, $site, $destination);
			return $destination === null && !Lowered_Declarations::managed_record($site->type_def()) ? $this->function->load($slot) : $slot;
		}
		if (($query = $site->runtime_binding()) instanceof layout_query_function) {
			$layout = $this->declarations->layout($query->record, $this->function, payload: true);
			$result = $this->function->place();
			$this->function->instructions[] = new lowered_layout_query($query->query, $layout, $query->field?->short_name, $result);
			return $this->function->load($result);
		}
		$built = $site->type_def();
		if ($site->qualifier === call_qualifier::stored_value && $site->receiver->type_def() instanceof owned_callable_type) {
			return $this->invoke_owned($site, $site->receiver, $destination);
		}
		$method = $site->runtime_binding();
		if ($method?->receiver_method && ($map = $site->receiver?->type_def()) instanceof weak_key_map_type
			&& $method === $map->runtime_method($site->name)) {
			$out = $this->function->place();
			$this->scoped(function () use ($site, $map, $out) {
				$table = $this->collection_place($site->receiver);
				$args = [$table];
				if ($site->arguments) $args[] = $this->owner_snapshot(builtin_drop::shared, $site->arguments[0]);
				if ($site->name === 'put') {
					$args[] = $map->iteration_value_type() instanceof shared_record_type_definition
						? $this->owner_snapshot(builtin_drop::shared, $site->arguments[1]) : $this->value($site->arguments[1]);
					$this->function->define(scalar_opcode::hash_set, $args);
					return;
				}
				$op = match ($site->name) {
					'get' => scalar_opcode::hash_at, 'has' => scalar_opcode::hash_has, 'remove' => scalar_opcode::hash_remove,
					'prune_expired' => scalar_opcode::hash_prune,
				};
				if ($op === scalar_opcode::hash_at && $map->iteration_value_type() instanceof shared_record_type_definition) Scalar_Lowering::unsupported($site);
				$this->function->store($out, $this->function->define($op, $args));
			});
			return $site->name === 'put' ? 0 : $this->function->load($out);
		}
		if ($method?->receiver_method && ($cache = $site->receiver?->type_def()) instanceof weak_hash_type) {
			if ($method === $cache->runtime_method('prune_expired')) return $this->function->define(scalar_opcode::hash_prune, [$this->collection_place($site->receiver)]);
			if ($method === $cache->runtime_method('has')) {
				$out = $this->function->place();
				$this->scoped(function () use ($site, $out) {
					$table = $this->collection_place($site->receiver);
					$this->function->store($out, $this->function->define(scalar_opcode::hash_has, [$table, $this->hash_key($site->arguments[0])]));
				});
				return $this->function->load($out);
			}
		}
		if ($method?->receiver_method && $site->name === 'clear' && ($type = $site->receiver?->type_def()) instanceof hash_type_definition
			&& ($kind = self::owner_hash_kind($type) ?? self::record_hash($type)) !== null) {
			$this->scoped(function () use ($site, $kind) {
				$table = $this->collection_place($site->receiver);
				$empty = $this->function->place($table->type);
				$this->function->define(scalar_opcode::hash_init, [$empty]);
				$this->function->instructions[] = new lowered_cleanup_local($kind, $empty);
				++$this->next_guard;
				$this->function->define(scalar_opcode::hash_take, [$table, $empty]);
			});
			return 0;
		}
		if ($method?->receiver_method && $site->receiver?->member_borrow instanceof type_result_vector_string) {
			return $this->vector_member_call($site, type_vector_string::instance());
		}
		if ($method?->receiver_method && ($vector = $site->receiver?->type_def()) instanceof vector_type_definition
			&& in_array($site->name, ['resize', 'compact', 'capacity'], true)) return $this->vector_member_call($site, $vector);
		if ($method?->receiver_method && ($method->parameters[0] ?? null) instanceof weak_record_type_definition
			&& $method === $method->parameters[0]->runtime_method('is_empty')) {
			$receiver = $site->receiver;
			$out = $this->function->place();
			$this->scoped(function () use ($receiver, $out) {
				$weak = $receiver instanceof ast_name_expression ? $this->reference($receiver) : $this->owner_snapshot(builtin_drop::weak, $receiver);
				$present = $this->function->define(scalar_opcode::owner_present, [$weak]);
				$this->function->store($out, $this->function->define(scalar_opcode::is_zero, [$present]));
			});
			return $this->function->load($out);
		}
		if ($built instanceof enum_type_definition && $site->runtime_binding() === $built->helper_function(dependency_use::enum_from_value)) {
			return $this->checked_enum_value($built, $site);
		}
		if (($producer = $site->blocking_producer()) !== null) {
			$callable = $producer->implementation();
			$signature = $this->signatures[spl_object_id($callable)] ?? Scalar_Lowering::unsupported($site);
			if ($signature->string_result() && $destination === null) return $this->string_operand($site);
			return $this->bound_call($producer, $signature, $destination, blocking: true);
		}
		if (($binding = $site->callable_binding()) !== null) {
			if ($binding->type_def() instanceof callback_view_type) {
				$this->function->instructions[] = new lowered_view_invoke($this->locals[spl_object_id($binding)]);
				return '';
			}
			if ($binding->type_def() instanceof owned_callable_type) return $this->invoke_owned($site, $binding, $destination);
			if (($closure = $this->locals[spl_object_id($binding)] ?? null) instanceof lowered_closure) {
				if ($destination === null && $closure->entry->string_result()) return $this->string_operand($site);
				$args = [...$this->arguments($site, $closure->contract, false), ...$closure->captures];
				$result = $this->function->define(scalar_opcode::call, $args, $closure->entry, $destination);
				return $closure->contract->return_origin !== null ? new scalar_place($result) : $result;
			}
			if (!$binding->type_def() instanceof callback_type_definition) Scalar_Lowering::unsupported($site);
			$target = $this->locals[spl_object_id($binding)] ?? Scalar_Lowering::unsupported($site);
			return $this->bound_call($site, Lowered_Callables::signature($binding->type_def(), $site), $destination, null, $target);
		}
		if ($site->receiver !== null && !$site->runtime_binding()?->type_qualified && $site->member_separator !== token_kind::scope
			&& in_array($site->name, ['has', 'remove', 'clear'], true) && count($site->arguments) === ($site->name === 'clear' ? 0 : 1)) {
			$type = $site->receiver->type_def();
			if ($site->name === 'remove' && (self::nested_sequence($type)
				|| ($type instanceof vector_type_definition && Lowered_Declarations::sequence_handle($type->element_type) !== null))) {
				$out = $this->function->place();
				$this->scoped(function () use ($site, $out) {
					$slot = $this->sequence_source($site->receiver);
					$index = $this->value($site->arguments[0]);
					$this->function->store($out, $this->function->define(scalar_opcode::sequence_remove, [$slot, $index]));
				});
				return $this->function->load($out);
			}
			if ($site->name === 'clear' && $type instanceof vector_type_definition && ($type->element_type instanceof record_type_definition || Lowered_Declarations::sequence_handle($type->element_type) !== null)) {
				$this->sequence_op(sequence_action::clear, $type, $this->sequence_source($site->receiver));
				return 0;
			}
			if (self::native_collection($type) || self::native_integer_hash($type) !== null || in_array($type, [type_vector_int64::instance(), type_vector_string::instance()], true)) {
				$out = $site->name === 'clear' ? null : $this->function->place();
				// Prepared runtime operands include the receiver at index zero.
				$conversion = $site->arguments && $site->runtime_binding() !== null ? $site->conversion(1) : value_conversion::identity;
				$this->scoped(fn() => $this->function->instructions[] = $this->native_collection_call($site->receiver, $site->name, $site->arguments[0] ?? null, $out, $conversion));
				return $out === null ? 0 : $this->function->load($out);
			}
		}
		if ($site->name === 'reserve' && ($type = $site->receiver?->type_def()) instanceof vector_type_definition
			&& ($type->element_type instanceof record_type_definition || self::optional_collection_element($type->element_type) !== null)
			&& $site->member_separator !== token_kind::scope
			&& count($site->arguments) === 1 && $site->arguments[0]->type_def() === type_int64::instance()) {
			$this->scoped(function () use ($site, $type) {
				$slot = $this->sequence_source($site->receiver);
				$this->sequence_op(sequence_action::reserve, $type, $slot, index: $this->value($site->arguments[0]));
			});
			return 0;
		}
		if ($site->name === 'reserve' && in_array($site->receiver?->type_def(), [type_vector_int64::instance(), type_vector_string::instance()], true)
			&& $site->member_separator !== token_kind::scope && count($site->arguments) === 1) {
			$this->scoped(fn() => $this->function->instructions[] = $this->native_collection_call($site->receiver, 'reserve', $site->arguments[0], null));
			return 0;
		}
		if ($site->name === 'reserve' && $site->receiver?->type_def() instanceof hash_type_definition
			&& $site->member_separator !== token_kind::scope && count($site->arguments) === 1
			&& $site->arguments[0]->type_def() === type_int64::instance()
			&& (self::record_hash($site->receiver->type_def()) ?? self::native_integer_hash($site->receiver->type_def())
				?? self::owner_hash_kind($site->receiver->type_def())) !== null) {
			$this->scoped(function () use ($site) {
				$table = $this->collection_place($site->receiver);
				$count = $this->value($site->arguments[0]);
				$this->function->define(scalar_opcode::hash_reserve, [$table, $count]);
			});
			return 0;
		}
		if ($site->name === 'remove' && $site->receiver?->type_def() instanceof hash_type_definition && count($site->arguments) === 1) {
			$out = $this->function->place();
			$this->scoped(function () use ($site, $out) {
				$table = $this->reference($site->receiver);
				$key = $this->hash_key($site->arguments[0]);
				$this->function->store($out, $this->function->define(scalar_opcode::hash_remove, [$table, $key]));
			});
			return $this->function->load($out);
		}
		if ($site->name === 'has' && $site->receiver !== null && self::box_kind($site->receiver->type_def()) !== null && count($site->arguments) === 1 && $site->arguments[0]->type_def() === type_int64::instance()) {
			return $this->function->define(scalar_opcode::box_has_index, [$this->reference($site->receiver), $this->value($site->arguments[0])]);
		}
		if ($site->cardinality !== null) {
			$source = $site->arguments[0];
			$type = $source->type_def();
			if ($source->member_borrow !== null) return $this->nullable_cardinality($site, $source);
			if ($site->conversion(0) & value_conversion::EXTRACT) {
				$out = $this->function->place();
				$this->scoped(function () use ($source, $out) {
					if (($kind = self::box_kind($source->type_def()->payload_type)) !== null) {
						$box = $this->converted_carrier_box($kind, $source, value_conversion::EXTRACT | value_conversion::identity);
						$this->function->store($out, $this->function->define(scalar_opcode::box_size, [$box]));
						return;
					}
					$carrier = $this->runtime_carrier_operand($source);
					$type = $source->type_def();
					$payload = $type->lower_cpp_borrow('input');
					$recipe = new cpp_inline_adapter('count_result', [new cpp_adapter_parameter($type, 'input', cpp_adapter_mode::const_reference)],
						type_int64::instance(), 'return ' . $type->payload_type->lower_cpp_cardinality(collection_cardinality::count, $payload) . ';',
						false, headers: $type->cpp_headers());
					$this->numeric_recipe($recipe, [new lowered_runtime_argument($carrier->type, $carrier)], $out);
				});
				return $this->function->load($out);
			}
			if ($site->cardinality === collection_cardinality::empty && ($type === type_string::instance() || self::box_kind($type) !== null)) {
				$out = $this->function->place();
				$this->scoped(function () use ($out, $type, $source, $site) {
					$place = $type === type_string::instance() ? $this->string_operand($source) : $this->box_operand($source);
					$recipe = new cpp_inline_adapter('empty', [new cpp_adapter_parameter($type, 'input', cpp_adapter_mode::const_reference)],
						type_bool::instance(), 'return ' . $type->lower_cpp_cardinality($site->cardinality, 'input') . ';', false, headers: $type->cpp_headers());
					$this->numeric_recipe($recipe, [new lowered_runtime_argument($place->type, $place)], $out);
				});
				return $this->function->load($out);
			}
			$count = $this->collection_count($source);
			return $site->cardinality === collection_cardinality::count ? $count : $this->function->define(scalar_opcode::is_zero, [$count]);
		}
		$callee = $site->implementation();
		if ($callee instanceof collection_membership_function && $callee->parameters[1] instanceof fixed_array_type) {
			$result = $this->function->place();
			$this->scoped(function () use ($result, $callee, $site) {
				$needle = $this->value($site->arguments[0]);
				$source = $this->fixed_source($site->arguments[1]);
				if (isset($site->arguments[2])) $this->value($site->arguments[2]);
				$this->function->store($result, $this->function->define(scalar_opcode::bytes_contains, [$source, $needle, $callee->parameters[1]->extent]));
			});
			return $this->function->load($result);
		}
		if ($callee instanceof prepared_kind_predicate) return $this->kind_test($callee, $site->arguments[0]);
		if ($callee instanceof runtime_function && $callee->name() === 'get_line' && $site->receiver && $this->exception_operand($site->receiver)) {
			$out = $this->function->place();
			$this->scoped(fn() => $this->function->store($out, $this->function->define(scalar_opcode::error_line, [$this->error_value($site->receiver, 'exception')])));
			return $this->function->load($out);
		}
		if ($callee instanceof runtime_function && $callee->name() === 'strlen' && count($site->arguments) === 1
			&& $site->arguments[0]->type_def() === type_string::instance()) {
			if ($this->byte_view !== null && $site === $this->byte_view_length->initializer) {
				return $this->function->define(scalar_opcode::view_size, [$this->byte_view]);
			}
			$result = $this->function->place();
			$this->scoped(function () use ($result, $site) {
				$size = $this->function->define(scalar_opcode::string_size, [$this->string_operand($site->arguments[0])]);
				$this->function->store($result, $size);
			});
			return $this->function->load($result);
		}
		if ($callee instanceof runtime_function && $callee->name() === 'cli_argc' && !$site->arguments) {
			return $this->function->define(scalar_opcode::argument_count, []);
		}
		if (($site->type_def() instanceof type_uint64 || in_array($site->type_def(), [type_bool::instance(), type_int64::instance()], true))
			&& ($binding = $this->runtime_binding($site, $site->type_def())) !== null) {
			$result = $this->function->place($site->type_def() instanceof type_uint64 ? 'u64' : 'i64');
			$this->scoped(function () use ($result, $site, $binding) {
				$this->function->instructions[] = $this->runtime_call($binding, $site, $result);
			});
			return $this->function->load($result);
		}
		if ($callee instanceof runtime_function && in_array($callee->name(), ['hash_contains', 'has'], true) && isset($site->arguments[0])
			&& (self::word_hash_storage($site->arguments[0]->type_def()) !== null || self::application_hash_result($site->arguments[0]->type_def()) !== null
				|| self::optional_word_hash($site->arguments[0]->type_def()) !== null || lowered_weak_hash::from_type($site->arguments[0]->type_def()) !== null
				|| self::string_hash($site->arguments[0]->type_def()) || self::record_hash($site->arguments[0]->type_def()) !== null)) {
			$result = $this->function->place();
			$this->scoped(function () use ($result, $site) {
				$source = $site->arguments[0];
				$table = $source instanceof ast_call_expression && $source->reference_origin() === null ? $this->call($source) : $this->collection_place($source);
				if (!$table instanceof scalar_place) Scalar_Lowering::unsupported($source);
				$this->function->store($result, $this->function->define(scalar_opcode::hash_has, [$table, $this->hash_key($site->arguments[1])]));
			});
			return $this->function->load($result);
		}
		if (!$callee instanceof ast_function_declaration || ($site->receiver !== null && !$callee->is_static && !$callee->has_receiver() && $site->member_separator !== token_kind::dot)) Scalar_Lowering::unsupported($site);
		$signature = $this->signatures[spl_object_id($callee)] ?? (($callee->has_receiver() || $site->interface_dispatch)
			&& $callee->parent instanceof ast_record_declaration && $callee->parent->kind === record_kind::interface_type
			? $this->interface_contract($callee) : Scalar_Lowering::unsupported($site));
		if (($reader = $this->declarations->private_readers[spl_object_id($callee)] ?? null) !== null
			&& ($operands = Lowered_Private_Readers::operands($site, $callee)) !== null) {
			[$collection, $key] = $operands;
			$args = [$this->reference($site->arguments[$collection])];
			if (count($reader->inputs) === 2) {
				$args[] = $key === null ? $this->default_operand($reader, 1) : $this->value($site->arguments[$key]);
			}
			return $this->function->define(scalar_opcode::call, $args, $reader, $destination);
		}
		foreach ($callee->parameters as $parameter) {
			$input = $parameter->type_def();
			if ($input instanceof record_type_definition && $input->declaration->generic_origin !== null) {
				$this->declarations->require_generic_layout($input);
			}
			if (($table = lowered_record_table::from($parameter->type_def())) !== null) {
				$this->register_record_table($table, $parameter->type_def());
			}
		}
		foreach ([...$signature->parameter_types, $signature->output] as $type) {
			if ($type === 'ir_segment_range') $this->range_layout();
			if (lowered_layout::carrier_layout_name($type)) $this->carrier_layout($type);
		}
		$interface_receiver = $callee->has_receiver() && $callee->parent instanceof ast_record_declaration
			&& $callee->parent->kind === record_kind::interface_type ? count($signature->inputs) - 1 : null;
		foreach ($signature->parameter_types as $i => $type) if ($i !== $interface_receiver && $signature->inputs[$i] !== 'snapshot' && $type !== 'sequence' && !isset(lowered_layout::OPTIONAL_COLLECTION_WORDS[$type]) && !in_array($type, lowered_layout::APPLICATION_HASH_MEMBERS, true) && !isset($this->function->record_tables[$type]) && !(isset($callee->parameters[$i]) && (self::text_result($callee->parameters[$i]->type_def()) || self::boxed_carrier($callee->parameters[$i]->type_def())) && !$callee->has_receiver()) && !in_array($type, ['callback_view', 'cursor_frame'], true) && !str_starts_with($type, 'bytes_') && !isset($this->function->layouts[$type]) && !in_array($type, ['f64', 'u64', 'segment', 'string', 'nullable_string', 'text_builder', 'string_parts_builder', 'hash_int64', 'hash_string', 'hash_byte', 'hash_string_string', 'hash_string_int64', 'mixed', 'dynamic', 'vector', 'vector_string', 'exception', 'result_int64'], true) && !isset($signature->owner_payloads[$i]) && !(isset($callee->parameters[$i]) && (self::published_text_collection($callee->parameters[$i]->type_def()) || self::native_nullable_handle_signature($callee->parameters[$i]->type_def()) || self::nullable_native_vector($callee->parameters[$i]->type_def()) || self::nullable_hash($callee->parameters[$i]->type_def()) || self::stored_native_handle($callee->parameters[$i]->type_def()) || self::native_scalar_result($callee->parameters[$i]->type_def())))) $this->function->layouts += $this->declarations->required_layouts[$type] ?? Scalar_Lowering::unsupported($site);
		if (!isset($this->function->layouts[$signature->output]) && $signature->owner_result_payload === null
			&& !in_array($signature->output, ['i64', 'u64', 'string', 'vector', 'vector_string'], true)
			&& !$signature->indirect_result()) $this->function->layouts += $this->declarations->required_layouts[$signature->output] ?? Scalar_Lowering::unsupported($site);
		if ($destination === null && ($signature->native_result_storage !== null || self::string_hash($site->type_def())) && $signature->indirect_result()) {
			$slot = $this->opaque_slot($signature->native_result_storage ?? $site->type_def());
			$this->call($site, $slot);
			return $slot;
		}
		if ($destination === null && ($hash = self::word_hash_storage($site->type_def()) ?? self::application_hash_result($site->type_def()) ?? lowered_weak_hash::from_type($site->type_def())?->drop() ?? self::record_hash($site->type_def())) !== null && $signature->indirect_result()) {
			$slot = $this->hash_slot($site->type_def(), $hash);
			$this->initialize_hash($slot, $hash, $site);
			return $slot;
		}
		if ($destination === null && $signature->output === 'nullable_string') return $this->nullable_string_operand($site);
		if ($destination === null && $signature->boxed_result()) return $this->box_operand($site);
		if ($destination === null && $signature->record_result) {
			if (self::record_carrier($site->type_def())) Scalar_Lowering::unsupported($site);
			return $this->record_source($site);
		}
		if ($destination === null && $signature->sequence_element !== null) return $this->sequence_source($site);
		if ($destination === null && $signature->output === 'vector_string' && $signature->return_origin === null) return $this->string_vector_operand($site, false);
		if ($destination === null && $signature->output === 'vector' && $signature->return_origin === null) {
			$slot = $this->function->place('vector');
			$this->initialize_vector($slot, $site);
			return $slot;
		}
		if ($signature->indirect_result() && $signature->output !== 'string' && $destination === null) return $this->error_value($site, $signature->output);
		if ($signature->owner_result() && $destination === null) return $this->owner_snapshot(builtin_drop::from($signature->output), $site);
		if ($signature->string_result() && $destination === null) return $this->string_operand($site);
		if ($callee->has_receiver()) return $this->method_call($site, $signature, $destination);
		if (!$signature->void && $signature->output === 'i64' && $signature->return_origin === null && ($this->staged_record_boundary($site, $signature, $callee) !== null || $signature->native_headers || $signature->owner_payloads || array_intersect(['string', 'result_int64', 'exception'], $signature->parameter_types))) {
			$result = $this->function->place();
			$this->scoped(function () use ($result, $site, $signature) {
				$this->function->store($result, $this->bound_call($site, $signature, null));
			});
			return $this->function->load($result);
		}
		return $this->bound_call($site, $signature, $destination);
	}

	/** Consume the prepared collection operand for count and empty. */
	private function collection_count(ast_expression $source): int|string
	{
		if ($source instanceof ast_call_expression && ($source->runtime_binding() instanceof collection_transform_function
			|| ($source->type_def() === type_vector_string::instance() && $source->reference_origin() === null))) {
			$result = $this->function->place();
			$this->scoped(function () use ($source, $result) {
				$type = $source->type_def();
				if ($type === type_vector_int64::instance()) {
					$slot = $this->function->place('vector');
					$this->initialize_vector($slot, $source);
					$count = $this->function->define(scalar_opcode::vector_size, [$slot]);
				} elseif ($type === type_vector_string::instance()) {
					$count = $this->function->define(scalar_opcode::vector_size, [$this->string_vector_operand($source, false)]);
				} elseif (($kind = self::native_integer_hash($type)) !== null) {
					$slot = $this->function->place($kind->value);
					$this->initialize_hash($slot, $kind, $source);
					$count = $this->function->define(scalar_opcode::hash_size, [$slot]);
				} elseif (self::box_kind($type) !== null) {
					$count = $this->function->define(scalar_opcode::box_size, [$this->box_operand($source)]);
				} elseif (self::native_collection($type)) {
					$slot = $this->opaque_slot($type);
					$this->write_native_value($slot, $type, $source, value_conversion::identity);
					$this->function->instructions[] = new lowered_runtime_call('size', $type->cpp_headers()[0],
						[new lowered_runtime_argument($slot->type, $slot)], $result, native_access::method);
					return;
				} else Scalar_Lowering::unsupported($source);
				$this->function->store($result, $count);
			});
			return $this->function->load($result);
		}
		if ($source instanceof ast_index_expression && $source->type_def() === type_vector_int64::instance()) {
			$receiver = $source->receiver->type_def();
			if ($receiver instanceof hash_type_definition) return $this->function->define(scalar_opcode::vector_size, [$this->scalar_collection_operand($source)]);
			if ($receiver instanceof vector_type_definition) return $this->function->define(scalar_opcode::vector_size, [$this->sequence_source($source)]);
		}
		if ($source->type_def() === type_vector_string::instance()) return $this->function->define(scalar_opcode::vector_size, [$this->reference($source)]);
		if ($source->type_def() instanceof segment_type) return $this->function->define(scalar_opcode::segment_size, [$this->reference($source)]);
		if (self::box_kind($source->type_def()) !== null) return $this->function->define(scalar_opcode::box_size, [$this->reference($source)]);
		if (self::native_collection($source->type_def())) {
			$out = $this->function->place();
			$this->scoped(fn() => $this->function->instructions[] = $this->native_collection_call($source, 'size', null, $out));
			return $this->function->load($out);
		}
		if ($source->type_def() instanceof hash_type_definition)
			return $this->function->define(scalar_opcode::hash_size, [$this->collection_place($source)]);
		if ($source->type_def() instanceof constant_table_type) {
			$this->constant_table_source($source);
			return $source->type_def()->extent;
		}
		if (($type = $source->type_def()) instanceof fixed_array_type) {
			$this->scoped(fn() => $this->fixed_source($source));
			return $type->extent;
		}
		if ($type instanceof vector_type_definition && (self::nested_sequence($type) || self::sequence_word_kind($type->element_type) !== null
			|| $type->element_type instanceof record_type_definition || Lowered_Declarations::sequence_handle($type->element_type) !== null
			|| self::optional_collection_element($type->element_type) !== null)) {
			return $this->function->define(scalar_opcode::sequence_size, [$this->sequence_source($source)]);
		}
		$slot = $this->pack($source);
		return $this->function->define($slot instanceof scalar_place ? scalar_opcode::vector_size : scalar_opcode::pack_size, [$slot]);
	}

	/** Evaluate arguments inside the lifetime region selected by the enclosing expression. */
	private function bound_call(ast_call_expression $site, scalar_signature $signature, ?scalar_place $destination, ?scalar_place $receiver = null, ?scalar_place $indirect = null, bool $blocking = false, ?scalar_place $control = null): string|scalar_place
	{
		if ($site->interface_dispatch && $site->implementation()->is_static) {
			// Select the original owner before any argument can replace the qualifier.
			$selected = $this->owner_snapshot(builtin_drop::shared, $site->receiver);
			$indirect = $this->function->interface_target($selected, $signature);
		} elseif ($site->expression_qualified() && $site->implementation() instanceof ast_function_declaration && $site->implementation()->is_static) {
			$this->discard_static_qualifier($site->receiver);
		}
		$ordered = $this->arguments($site, $signature, $receiver !== null);
		if ($receiver !== null) {
			if ($site->implementation()->needs_receiver_control) $ordered[] = $control ?? $this->receiver_control ?? Scalar_Lowering::unsupported($site);
			$ordered[] = $receiver;
		}
		$op = $signature->async ? (!$blocking && $this->function->signature->async ? scalar_opcode::await_child : scalar_opcode::wait_child) : scalar_opcode::call;
		$result = $this->function->define($op, $ordered, $signature, $destination, $indirect);
		if ($signature->noreturn) $this->function->instructions[] = new lowered_exit(scalar_return::unreachable, 0);
		return $signature->return_origin !== null ? new scalar_place($result, $signature->output) : $result;
	}

	/** Finish the qualifier's full expression before the first argument. */
	private function discard_static_qualifier(ast_expression $qualifier): void
	{
		if (($qualifier instanceof ast_name_expression && !$qualifier instanceof ast_qualified_data) || $qualifier instanceof ast_this_expression) return;
		$this->scoped(function () use ($qualifier) {
			$owner = Lowered_Declarations::owner($qualifier->type_def());
			if ($owner === null) $this->record_source($qualifier);
			elseif ($qualifier instanceof ast_field_expression || ($qualifier instanceof ast_call_expression && $qualifier->reference_origin() !== null)) $this->reference($qualifier);
			else $this->owner_snapshot(match (true) {
				$owner instanceof weak_record_type_definition => builtin_drop::weak,
				$owner instanceof unique_record_type_definition => builtin_drop::unique,
				default => builtin_drop::shared,
			}, $qualifier);
		});
	}

	/** A staging copy is observable when this managed value or a subobject has an authored destructor. */
	private function observable_staging_copy(type_definition $type): bool
	{
		return $type instanceof record_type_definition && Lowered_Declarations::managed_record($type)
			&& (isset($this->declarations->destructors[$type->declaration->name()]) || Lowered_Declarations::nested_drop_value($type));
	}

	/** Find the final ordered operand when a staged record must move into its parameter. */
	private function staged_record_boundary(ast_call_expression|ast_construction_expression $site, scalar_signature $signature, ?ast_function_declaration $target): ?int
	{
		if ($target === null || !in_array('snapshot', $signature->inputs, true)) return null;
		$has_record = false;
		$count = 0;
		$last = null;
		foreach ($site->arguments as $i => $operand) {
			$slot = $site->named->slots[$i] ?? $i;
			$parameter = $target->parameters[$slot] ?? null;
			if ($parameter === null || $parameter->mode !== passing_mode::value) continue;
			$type = $parameter->type_def();
			if ($this->observable_staging_copy($type)) $has_record = true;
			if (inert_literal_argument($operand, $type, $site->conversion($i))) continue;
			++$count;
			$last = $i;
		}
		return $has_record && $count > 1 ? $last : null;
	}

	/** Move staged values into independent parameter slots, preserving each moved-from object's lifetime.
	 * @param array<int,array{record_type_definition,scalar_place}> $staged_records @param array<int,scalar_place|string|int> $args */
	private function move_staged_arguments(array &$staged_records, array &$args): void
	{
		foreach ($staged_records as $slot => [$type, $staged]) {
			$args[$slot] = $this->record_slot($type);
			$this->copy_record($args[$slot], $staged, true);
			$this->complete_record($type, $args[$slot]);
		}
		$staged_records = [];
	}

	/** Evaluate written operands before ordering them for a call or constructor. @return list<scalar_place|string|int> */
	private function arguments(ast_call_expression|ast_construction_expression $site, scalar_signature $signature, bool $has_receiver, ?ast_function_declaration $constructor = null): array
	{
		$tail = $signature->variadic;
		$target = $site instanceof ast_call_expression && $site->has_direct_signature() ? $site->implementation() : $constructor;
		$callable = $site instanceof ast_call_expression
			? ($site->callable_binding()?->type_def() ?? ($site->qualifier === call_qualifier::stored_value ? $site->receiver?->type_def() : null))
			: null;
		$callback = $callable instanceof owned_callable_type ? $callable->signature : ($callable instanceof callback_type_definition ? $callable : null);
		$args = [];
		$elements = [];
		$staged_records = [];
		$last_effect = $this->staged_record_boundary($site, $signature, $target instanceof ast_function_declaration ? $target : null);

		foreach ($site->arguments as $i => $operand) {
			if ($staged_records && $i === $last_effect && $operand->type_def()->cpp_trivial_value()) $this->move_staged_arguments($staged_records, $args);
			$slot = $site->named->slots[$i] ?? $i;
			$conversion = $site->conversion($i);
			$type = $signature->parameter_types[$slot] ?? '';
			$parameter = $target instanceof ast_function_declaration ? ($target->parameters[$slot] ?? null) : null;
			if ($parameter?->type_def() instanceof generator_type_definition) {
				$args[$slot] = $this->cursor_argument($parameter, $operand);
				continue;
			}
			if (($parameter_type = $parameter?->type_def()) !== null && self::record_carrier($parameter_type)) {
				$args[$slot] = $this->optional_record_argument($parameter_type, $operand, $conversion);
				continue;
			}
			if ($operand instanceof ast_field_expression && $parameter !== null && $parameter->mode !== passing_mode::value
				&& $conversion === value_conversion::identity && in_array($signature->inputs[$slot] ?? null, ['place', 'view'], true)) {
				$args[$slot] = $this->collection_place($operand);
				continue;
			}
			if ($type === 'string' && ($tail === null || $slot < $tail)) {
				$args[$slot] = $this->string_argument($operand, $signature->inputs[$slot], $conversion);
				continue;
			}
			if ($type === 'callback_view') {
				if (!$operand instanceof ast_name_expression || ($binding = $operand->local_binding()) === null) Scalar_Lowering::unsupported($operand);
				$view = $this->locals[spl_object_id($binding)] ?? Scalar_Lowering::unsupported($operand);
				if ($view instanceof lowered_closure) {
					$frame = $this->function->place('callback_frame_' . count($view->captures));
					$this->function->instructions[] = new lowered_callback_view($frame, $view);
					$args[$slot] = $frame;
				} elseif ($view instanceof scalar_place && $view->type === 'callback_view') $args[$slot] = $view;
				else Scalar_Lowering::unsupported($operand);
				continue;
			}
			if ($parameter !== null && isset(lowered_layout::OPTIONAL_COLLECTION_WORDS[$type])) {
				if ($parameter->mode === passing_mode::value) {
					$args[$slot] = $this->native_value_slot($type);
					$this->function->define(scalar_opcode::error_assign, [$args[$slot], $this->optional_operand($operand, $type, $conversion)]);
				} else $args[$slot] = $this->collection_place($operand);
				continue;
			}
			if ($type === 'vector_string' && $conversion === (value_conversion::EXTRACT | value_conversion::identity)
				&& $operand->type_def() instanceof type_result_vector_string) {
				$args[$slot] = $this->checked_string_vector($operand);
				continue;
			}
			if ($parameter !== null && (self::published_text_collection($parameter->type_def()) || self::stored_native_handle($parameter->type_def())
				|| self::native_scalar_result($parameter->type_def()))) {
				if ($parameter->mode === passing_mode::value) {
					$args[$slot] = $this->opaque_slot($parameter->type_def());
					$this->write_native_value($args[$slot], $parameter->type_def(), $operand, $conversion);
				} else $args[$slot] = $this->collection_place($operand);
				continue;
			}
			if ($parameter !== null && in_array($type, lowered_layout::APPLICATION_HASH_MEMBERS, true)) {
				if ($parameter->mode === passing_mode::value) {
					$args[$slot] = $this->function->place($type);
					$this->initialize_hash($args[$slot], builtin_drop::from($type), $operand);
				} else $args[$slot] = $this->collection_place($operand);
				continue;
			}
			if ($parameter !== null && $type === 'sequence') {
				$args[$slot] = $parameter->mode === passing_mode::value ? $this->sequence_snapshot($parameter->type_def(), $operand) : $this->reference($operand);
				continue;
			}
			if ($parameter !== null && ($kind = self::record_hash($parameter->type_def())) !== null) {
				if ($parameter->mode !== passing_mode::value) {
					$args[$slot] = $this->reference($operand);
					continue;
				}
				$args[$slot] = $this->hash_slot($parameter->type_def(), $kind);
				$this->initialize_hash($args[$slot], $kind, $operand);
				continue;
			}
			if ($parameter !== null && ($hash = self::word_hash_storage($parameter->type_def())) !== null) {
				if ($parameter->mode === passing_mode::value) {
					$args[$slot] = $this->function->place($hash->value);
					$this->initialize_hash($args[$slot], $hash, $operand);
				} else $args[$slot] = $this->collection_place($operand);
				continue;
			}
			if ($parameter !== null && ($kind = self::box_kind($parameter->type_def())) !== null) {
				$args[$slot] = $parameter->mode === passing_mode::value ? $this->boxed_input($kind, $operand, $conversion) : $this->reference($operand);
				continue;
			}
			if (str_starts_with($type, 'r_') && ($signature->inputs[$slot] ?? null) === 'snapshot') {
				$record = $parameter?->type_def() ?? $operand->type_def();
				if ($last_effect !== null && $this->observable_staging_copy($record)) {
					$staged = $this->record_slot($record);
					if ($operand instanceof ast_struct_default) $this->initialize_record($staged, $operand);
					else $this->scoped(fn() => $this->initialize_record_value($staged, $operand));
					$this->complete_record($record, $staged, $operand instanceof ast_struct_default);
					$staged_records[$slot] = [$record, $staged];
					continue;
				}
				$args[$slot] = $this->record_slot($record);
				if ($operand instanceof ast_struct_default) $this->initialize_record($args[$slot], $operand);
				else $this->scoped(fn() => $this->initialize_record_value($args[$slot], $operand));
				$this->complete_record($record, $args[$slot], $operand instanceof ast_struct_default);
				continue;
			}
			if ($parameter?->type_def() instanceof record_type_definition && $operand->type_def() instanceof record_result_type_definition
				&& $conversion === (value_conversion::EXTRACT | value_conversion::identity)) {
				$args[$slot] = $this->function->load($this->checked_record_payload($operand));
				continue;
			}
			if ($parameter?->type_def() instanceof shared_record_type_definition && $operand->type_def() instanceof record_result_type_definition
				&& ($conversion & value_conversion::EXTRACT)) {
				$args[$slot] = $this->shared_argument($operand, $conversion);
				continue;
			}
			if (($conversion & value_conversion::EXTRACT) && ($record = $parameter?->type_def()) instanceof record_type_definition
				&& ($signature->inputs[$slot] ?? null) === 'value') {
				$place = $this->record_slot($record);
				$this->initialize_record_value($place, $operand);
				$args[$slot] = $this->function->load($place);
				continue;
			}
			if ($type === 'vector' && ($signature->inputs[$slot] ?? null) === 'snapshot') {
				$args[$slot] = $this->function->place('vector');
				$this->initialize_vector($args[$slot], $operand);
				continue;
			}
			if ($type === 'vector_string' && ($conversion === value_conversion::identity
				|| ($signature->inputs[$slot] === 'snapshot' && self::native_extract(type_vector_string::instance(), $operand, $conversion)))) {
				$args[$slot] = $signature->inputs[$slot] === 'snapshot' || $signature->inputs[$slot] === 'value'
					? $this->string_vector_operand($operand, true) : $this->reference($operand);
				continue;
			}
			if ($conversion === value_conversion::boxed_nullable_argument && in_array($type, ['nullable_string', 'ir_nullable_int64', 'ir_nullable_bool_t'], true)) {
				$recipe = $parameter?->type_def()->cpp_conversion_adapter($conversion, $operand->type_def()) ?? Scalar_Lowering::unsupported($operand);
				$box = $this->box_operand($operand);
				if ($type === 'nullable_string') $out = $this->native_value_slot($type);
				else {
					$this->carrier_layout($type);
					$out = $this->function->place($type);
				}
				$this->numeric_recipe($recipe, [new lowered_runtime_argument($box->type, $box)], $out);
				$args[$slot] = $type === 'nullable_string' ? $out : $this->function->load($out);
				continue;
			}
			if ($type === 'nullable_string') {
				if ($signature->inputs[$slot] === 'snapshot') {
					$args[$slot] = $this->native_value_slot('nullable_string');
					$this->write_nullable_string($args[$slot], $operand, $conversion);
				} else $args[$slot] = $this->reference($operand);
				continue;
			}
			if (($signature->inputs[$slot] ?? null) === 'snapshot') {
				$native = $parameter?->type_def();
				if ($native === null) {
					$native = $operand->type_def();
					if (!self::stored_native_handle($native) || self::native_value_name($native) !== $type) Scalar_Lowering::unsupported($operand);
				}
				if ($operand instanceof ast_name_expression && $conversion === value_conversion::identity) {
					$args[$slot] = $this->opaque_slot($native, $this->reference($operand));
				} else {
					$args[$slot] = $this->opaque_slot($native);
					$this->write_native_value($args[$slot], $native, $operand, $conversion);
				}
				continue;
			}
			$required = $parameter?->type_def() ?? ($callback->inputs[$slot] ?? null);
			$mode = $parameter?->mode ?? $callback?->input_mode($slot);
			$integer_input = $required === null ? null : Lowered_Declarations::integer_word_storage($required);
			if ($required !== null && $slot !== $tail && $mode === passing_mode::value && (self::word_scalar($required)
				|| ($integer_input === 'u64' && $conversion === value_conversion::identity)
				|| ($required instanceof enum_type_definition && Lowered_Declarations::integer($required))
				|| ($integer_input === 'i64' && (self::word_scalar($operand->type_def())
					|| (($conversion & value_conversion::EXTRACT) && $operand->type_def() instanceof carrier_type_definition))))) {
				$args[$slot] = $this->word_operand($required, $operand, $conversion);
				continue;
			}
			if ($type === 'mixed' && $conversion === value_conversion::identity) {
				$copy = $this->function->place('mixed');
				$this->function->define(scalar_opcode::box_copy, [$copy, $this->box_operand($operand)]);
				$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::mixed, $copy);
				++$this->next_guard;
				$args[$slot] = $copy;
				continue;
			}
			if ($parameter !== null && self::string_hash($parameter->type_def()) && in_array($signature->inputs[$slot], ['place', 'view'], true)) {
				$args[$slot] = $this->collection_place($operand);
				continue;
			}
			if (Lowered_Callables::capture_row($type) && $conversion === value_conversion::identity) {
				$args[$slot] = $copy = $this->opaque_slot($operand->type_def());
				$this->write_native_value($copy, $operand->type_def(), $operand, $conversion);
				continue;
			}
			if (in_array($type, ['result_int64', 'exception'], true)) {
				$src = $this->error_value($operand, $type, $conversion);
				if ($signature->inputs[$slot] === 'value') {
					$args[$slot] = $this->native_value_slot($type);
					$this->function->define(scalar_opcode::error_assign, [$args[$slot], $src]);
				} else $args[$slot] = $src;
				continue;
			}
			if (lowered_layout::carrier_layout_name($signature->parameter_types[$slot] ?? '') && $signature->inputs[$slot] === 'value') {
				$args[$slot] = $this->carrier_value($signature->parameter_types[$slot], $operand, $conversion);
				continue;
			}
			if ($conversion === value_conversion::empty_owner && $type === 'shared' && $signature->inputs[$slot] === 'value') {
				$args[$slot] = $this->owner_snapshot(builtin_drop::shared, $operand);
				continue;
			}
			$owner_view = $conversion === value_conversion::owner_view && $signature->inputs[$slot] === 'value'
				&& match ($type) {
					'weak' => $operand->type_def() instanceof weak_record_type_definition,
					'unique' => $operand->type_def() instanceof unique_record_type_definition,
					default => false,
				};
			if ($conversion !== value_conversion::identity && !$owner_view) {
				// Concrete base subobjects start at offset zero. The snapshot keeps the original allocation alive.
				$source = Lowered_Declarations::owner($operand->type_def());
				if (!in_array($conversion, [value_conversion::owner_view, value_conversion::require_owner_view, value_conversion::require_owner, value_conversion::intersection_base, value_conversion::intersection_capability, value_conversion::guarded_intersection], true) || !$source instanceof shared_record_type_definition
					|| ($signature->parameter_types[$slot] ?? null) !== 'shared' || $signature->inputs[$slot] !== 'value'
					|| ($conversion !== value_conversion::require_owner && !isset($this->declarations->required_layouts['r_' . Lowered_Declarations::symbol($signature->owner_payloads[$slot])])
						&& $signature->owner_payloads[$slot] !== Stringable_Contract::NAME)) Scalar_Lowering::unsupported($operand);
			}
			if (($site->unpacked ?? false) && $i === count($site->arguments) - 1) {
				$args[$tail] = $this->pack_snapshot($operand);
			} elseif ($tail !== null && $slot >= $tail) {
				$elements[] = $this->value($operand);
			} elseif (isset($signature->callbacks[$slot])) {
				$args[$slot] = $this->callback_operand($operand);
			} elseif (isset($signature->owner_payloads[$slot])) {
				$args[$slot] = $signature->inputs[$slot] === 'value'
					? $this->owner_snapshot(builtin_drop::from($signature->parameter_types[$slot]), $operand)
					: $this->reference($operand);
				if ($conversion === value_conversion::require_owner_view || $conversion === value_conversion::require_owner) {
					$this->function->instructions[] = new lowered_owner_require($args[$slot]);
				}
			} elseif (($signature->parameter_types[$slot] ?? null) === 'segment') {
				$args[$slot] = $this->reference($operand);
			} else {
				$args[$slot] = $signature->inputs[$slot] === 'value' ? $this->value($operand) : $this->reference($operand);
			}
		}
		if ($staged_records) $this->move_staged_arguments($staged_records, $args);
		if ($tail !== null && !isset($args[$tail])) $args[$tail] = $this->function->define(scalar_opcode::pack, $elements);
		$ordered = [];
		$count = count($signature->inputs) - (int)$has_receiver - (int)($has_receiver && $target instanceof ast_function_declaration && $target->takes_receiver_control());
		for ($i = 0; $i < $count; ++$i) {
			if (isset($args[$i])) $ordered[] = $args[$i];
			elseif ($target instanceof ast_function_declaration && ($default = $target->parameters[$i]->effective_default()) instanceof ast_new_expression) {
				$ordered[] = $this->owner_snapshot(builtin_drop::shared, $default);
			} elseif (isset(lowered_layout::OPTIONAL_COLLECTION_WORDS[$kind = $signature->parameter_types[$i] ?? '']) && array_key_exists($i, $signature->defaults) && $signature->defaults[$i] === null) {
				$ordered[] = $this->native_value_slot($kind);
			} elseif ($target instanceof ast_function_declaration && (self::native_nullable_handle_signature($target->parameters[$i]->type_def()) || self::nullable_native_vector($target->parameters[$i]->type_def()) || self::nullable_hash($target->parameters[$i]->type_def()) || $target->parameters[$i]->type_def() instanceof type_nullable_string) && array_key_exists($i, $signature->defaults) && $signature->defaults[$i] === null) {
				$ordered[] = $this->opaque_slot($target->parameters[$i]->type_def());
			} elseif (array_key_exists($i, $signature->defaults)) $ordered[] = $this->default_operand($signature, $i, $target instanceof ast_function_declaration ? $target->parameters[$i] : null);
			else Scalar_Lowering::unsupported($site);
		}
		return $ordered;
	}

	/** Capture a string input at its written position using the settled signature mode. */
	private function string_argument(ast_expression $operand, string $input, int $conversion /** uint16 */): scalar_place
	{
		if ($input === 'value' && in_array($conversion,
			[value_conversion::identity, value_conversion::unbox_typed, value_conversion::EXTRACT | value_conversion::identity], true)) {
			return $this->materialize_string($operand, $conversion);
		}
		if ($conversion !== value_conversion::identity) Scalar_Lowering::unsupported($operand);
		return match ($input) {
			'view' => $this->string_operand($operand),
			'place' => $this->reference($operand),
			default => Scalar_Lowering::unsupported($operand),
		};
	}

	/** Materialize an omitted argument and record any embedded case dependency in its caller. */
	private function default_operand(scalar_signature $signature, int $slot, ?ast_parameter_declaration $parameter = null): int|string|scalar_place
	{
		$value = $signature->defaults[$slot];
		if ($parameter?->type_def() instanceof nullable_record_type_definition) {
			return $this->optional_record_storage($parameter->type_def(), $parameter)->storage;
		}
		if ($parameter !== null && ($kind = self::box_kind($parameter->type_def())) !== null
			&& $parameter->default_conversion() === value_conversion::box_scalar
			&& ($default = $parameter->effective_default()) !== null) {
			return $this->boxed_input($kind, $default, value_conversion::box_scalar);
		}
		if ($parameter !== null && ($default = $parameter->effective_default()) instanceof ast_collection_expression && (!$default->elements || $parameter->type_def() === type_vector_int64::instance())) {
			$type = $parameter->type_def();
			$kind = $signature->parameter_types[$slot];
			if ($kind === 'sequence') return $this->sequence_snapshot($type, $default);
			if ($kind === 'vector_string') return $this->string_vector_operand($default, true);
			if ($kind === 'vector') {
				$place = $this->function->place('vector');
				$this->initialize_vector($place, $default);
				return $place;
			}
			if ($type instanceof hash_type_definition && !self::string_hash($type)) {
				$drop = self::word_hash_storage($type) ?? self::application_hash_result($type) ?? self::record_hash($type) ?? lowered_weak_hash::from_type($type)?->drop();
				if ($drop !== null) return $this->hash_snapshot($type, $drop, $default);
			}
			return $this->opaque_slot($type);
		}
		if ($value === null && $signature->inputs[$slot] === 'value' && ($signature->parameter_types[$slot] ?? null) === 'shared') {
			$place = $this->function->place('shared');
			$this->function->instructions[] = new lowered_owner_write($place, owner_opcode::empty, null, null, true);
			return $place;
		}
		if (isset($signature->default_symbols[$slot])) $this->function->constants[$signature->default_symbols[$slot]] = $value;
		if (lowered_layout::carrier_layout_name($type = $signature->parameter_types[$slot] ?? '')) {
			$this->carrier_layout($type);
			$place = $this->function->place($type);
			$this->function->store($this->function->field($place, 'present'), (int)($value !== null));
			$this->function->store($this->function->field($place, 'payload'), $value ?? 0);
			return $this->function->load($place);
		}
		if (is_string($value)) return $this->string_literal_slot($value);
		return $value;
	}

	/** Resolve a callable argument to the entry or slot used for invocation. */
	private function callback_operand(ast_expression $operand): scalar_place
	{
		if ($operand instanceof ast_callable_reference) {
			$target = $this->signatures[spl_object_id($operand->implementation())] ?? Scalar_Lowering::unsupported($operand);
			$this->function->signatures[$target->name] = $target;
			return new scalar_place($target->name, 'function');
		} elseif ($operand instanceof ast_lambda_expression || $operand->type_def() instanceof lambda_type_definition && $operand instanceof ast_name_expression) {
			$closure = $operand instanceof ast_lambda_expression ? $this->closure($operand) : $this->locals[spl_object_id($operand->local_binding())];
			if (!$closure instanceof lowered_closure || $closure->captures) Scalar_Lowering::unsupported($operand);
			return new scalar_place($closure->entry->name, 'function');
		} elseif ($operand instanceof ast_name_expression && $operand->type_def() instanceof callback_type_definition) {
			return $this->reference($operand);
		} else Scalar_Lowering::unsupported($operand);
	}
}
