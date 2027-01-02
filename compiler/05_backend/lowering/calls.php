<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/arguments.php';

require_once __DIR__ . '/../argument_evaluation.php';

/**
 * Evaluate written operands before binding their results to positional ABI slots.
 * Stage 3: retain each receiver and argument until direct or projected delivery completes.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CALLS)]
#[Responsibilities(Responsibility::ARGUMENTS, Responsibility::SIGNATURES, Responsibility::LIFETIME)]
#[MigrationPending('M09')]
trait Scalar_Calls
{
	use Lowering_Arguments;

	/** A mutable variadic binding owns its vector for the current invocation. */
	private function copy_mutable_pack(ast_parameter_declaration $parameter, int $index): void
	{
		$place = $this->locals[spl_object_id($parameter)] = $this->function->place('vector');
		$this->open_vector_slot($place, "p$index");
	}

	/** Select pack storage or materialize the vector used as the call argument. */
	private function pack(ast_expression $source): string|scalar_place
	{
		if ($source instanceof prepared_mutation) {
			return $this->collection_mutation_result($source, function (scalar_place $target, $write) {
				$value = $this->function->place($target->type);
				$this->initialize_vector($value, $write->value);
				return $value;
			});
		}
		if (($source instanceof ast_field_expression || ($source instanceof ast_name_expression && $source->declaration() instanceof ast_global_declaration)
			|| ($source instanceof ast_call_expression && $source->reference_origin() !== null))
			&& vector_storage_kind::of($source->type_def()) === vector_storage_kind::integers) {
			return $this->collection_place($source);
		}
		if (!$source instanceof ast_name_expression || vector_storage_kind::of($source->type_def()) !== vector_storage_kind::integers) Scalar_Lowering::unsupported($source);
		$slot = $this->aliases[$source->name] ?? $this->locals[spl_object_id($source->local_def())] ?? null;
		if (!is_string($slot) && !($slot instanceof scalar_place && $slot->type === 'vector')) Scalar_Lowering::unsupported($source);
		return $slot;
	}

	/** Follow the prepared producer before selecting storage for a returned value. */
	private function awaited_operand(ast_expression $expression): ast_expression
	{
		if ($expression instanceof ast_index_expression && $expression->collection_call) $expression = $expression->collection_call;
		if ($expression instanceof ast_call_expression) return $expression->blocking_producer() ?? $expression;
		if (!$expression instanceof ast_await_expression) return $expression;
		if ($expression->suspends !== $this->function->signature->async) Scalar_Lowering::unsupported($expression);
		return $expression->operand;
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
		if ($site->projection === projected_delivery::whole_row || $site->projection === projected_delivery::split_row) {
			$this->scoped(fn() => $site->projection === projected_delivery::whole_row
				? $this->element_acquire($site) : $this->acquire_fields($site));
			return;
		}
		if ($site->terminal_argument !== null) {
			$this->scoped(fn() => $this->arguments($site, $this->published_direct_signature($site), false));
			return;
		}
		if ($site->runtime_binding() instanceof result_error_function
			&& (($this->authored_text_result() && self::string_result_carrier($site->receiver->type_def()))
				|| self::boxed_result_slot($site->receiver->type_def()) !== null
				|| $this->authored_word_result(self::error_type($site->receiver->type_def())))) {
			$this->scoped(fn() => $this->error_value($site, 'exception'));
			return;
		}
		if ($site->runtime_binding() instanceof runtime_byte_operation || self::formatter_call($site)) {
			$this->scoped(fn() => $site->type_def()->scalar_kind() === value_kind::string ? $this->string_operand($site) : $this->call($site));
			return;
		}
		if ($site->runtime_binding()?->symbol === 'entry.arguments') {
			$this->scoped(fn() => $this->record_source($site));
			return;
		}
		if ($site->collection_call) {
			$this->scoped(fn() => $this->call($site->collection_call));
			return;
		}
		if ($this->function->signature->shared?->collection) {
			$this->scoped(fn() => $this->call($site));
			return;
		}
		if ($site->type_def() instanceof generator_type_definition) {
			$this->scoped(fn() => $this->open_cursor($site));
			return;
		}
		if (self::record_carrier($site->type_def())) {
			$this->scoped(fn() => $this->optional_record_operand($site));
			return;
		}
		if ($site->runtime_binding() instanceof Collection_IO) {
			$this->scoped(fn() => match (true) {
				$site->type_def() instanceof record_type_definition => $this->record_source($site),
				$site->type_def() instanceof runtime_handle_type => $this->native_snapshot($site->type_def(), $site, value_conversion::identity),
				carrier_storage::of($site->type_def()) === carrier_storage::split => $this->carrier_operand($site),
				$site->type_def() instanceof carrier_type_definition => $this->runtime_carrier_operand($site),
				$site->type_def()->scalar_kind() === value_kind::string => $this->string_operand($site),
				default => $this->call($site),
			});
			return;
		}
		if (($dump = $site->runtime_binding()) instanceof dump_function) {
			$this->dump_operand($site->arguments[0], $dump);
			return;
		}
		if (($site->mt_operation === 'mt_join' || $site->runtime_binding()?->name() === 'vector_filled')
			&& ($type = $site->type_def()) instanceof vector_type_definition) {
			$this->scoped(fn() => match (vector_storage_kind::of($type)) {
				vector_storage_kind::integers => $this->scalar_collection_operand($site),
				vector_storage_kind::strings => $this->string_vector_operand($site, false),
				default => $this->sequence_source($site),
			});
			return;
		}
		if ($site->runtime_binding() instanceof prepared_map_lookup && $site->type_def() instanceof shared_record_type_definition) {
			$this->scoped(fn() => $this->owner_snapshot(builtin_drop::shared, $site));
			return;
		}
		if ($site->runtime_binding() instanceof prepared_map_lookup || $this->copied_hash_binding($site) !== null) {
			$this->scoped(fn() => carrier_storage::of($site->type_def()) === carrier_storage::nullable_text ? $this->nullable_string_operand($site) : $this->carrier_operand($site));
			return;
		}
		if (($binding = $this->runtime_binding($site, $site->type_def())) !== null) {
			$this->scoped(function () use ($binding, $site) {
				// A discarded call still uses the published result slot and scoped cleanup.
				$type = $site->type_def();
				if ($type->scalar_kind() === value_kind::string) {
					$this->string_operand($site);
					return;
				}
				if ($type instanceof carrier_type_definition && $type->payload_type->scalar_kind() === value_kind::string) {
					$this->native_payload_operand($site);
					return;
				}
				if (carrier_storage::of($type) === carrier_storage::split) {
					$this->carrier_operand($site);
					return;
				}
				$this->function->instructions[] = $this->runtime_call($binding, $site, null);
			});
			return;
		}
		$signature = $this->published_direct_signature($site);
		$local = $site->callable_binding();
		$closure = $local === null ? null : ($this->locals[spl_object_id($local)] ?? null);
		if (($closure instanceof lowered_closure && $closure->contract->owner_payloads)
			|| ($signature !== null && ($signature->shared || $signature->owner_payloads || $signature->indirect_result() || $signature->output === 'string' || in_array('snapshot', $signature->inputs, true) || in_array('string', $signature->parameter_types, true)))
			|| self::box_kind($site->type_def()) !== null || Lowered_Declarations::managed_record($site->type_def()) || in_array(vector_storage_kind::of($site->type_def()), [vector_storage_kind::strings, vector_storage_kind::integers], true) || self::error_type($site->type_def()) !== null || ($signature === null && $site->type_def()->scalar_kind() === value_kind::string) || $site->type_def() instanceof record_handle_definition) {
			$this->scoped(fn() => $this->call($site));
			return;
		}
		foreach ($site->runtime_binding() !== null ? $site->runtime_operands() : $site->arguments as $arg) {
			if ($arg instanceof ast_field_expression || Lowered_Declarations::managed_record($arg->type_def()) || in_array(vector_storage_kind::of($arg->type_def()), [vector_storage_kind::strings, vector_storage_kind::integers], true) || self::native_handle($arg->type_def()) || self::error_type($arg->type_def()) !== null || $arg->type_def()->scalar_kind() === value_kind::string || Lowered_Declarations::handle($arg->type_def())) {
				$this->scoped(fn() => $this->call($site));
				return;
			}
		}
		$this->call($site);
	}

	/** A closed free call has its own argument and result storage even inside a projected caller. */
	private function forwards_call(ast_call_expression $site): bool
	{
		if ($site->ordinary_dispatch() || $site->ordinary_receiver()) return false;
		$target = $site->implementation();
		if (!$target instanceof generic_call_binding || !$target->closed()) return true;
		$plan = $target->shared_plan ?? $target->generic_family->declaration()->shared_plan;
		return $plan?->record !== null;
	}

	/** Read the published private signature for a resolved direct source call. */
	private function published_direct_signature(ast_call_expression $site): ?scalar_signature
	{
		$target = $site->has_direct_signature() ? $site->implementation() : null;
		if ($target instanceof library_function) {
			if ($site->lexical_root()->type_availability->is_runtime_form_export($target)) {
				$this->requirements?->use_runtime_form();
			}
			if ($site->lexical_root()->type_availability->is_runtime_query_export($target)) {
				$this->requirements?->use_runtime_query();
			}
			foreach ([...$target->parameters, $target->return_type_def()] as $type) {
				if ($type instanceof record_type_definition) $this->declarations->layout($type, $this->function, true);
				if (carrier_storage::of($type) === carrier_storage::split) $this->carrier_layout(carrier_storage::direct_name($type));
			}
			return Scalar_Lowering::library_signature($target);
		}
		if ($target instanceof generic_call_binding) {
			$owner = $target->generic_family->declaration();
			foreach ($target->temporary_types as $temporary) $this->declarations->layout($temporary, $this->function);
			if ($target->receiver || $target->shared_plan?->record) {
				// A closed collection may be initialized before its receiver has a named place.
				if (($this->function->signature->shared || $this->function->lexical_projections) && !$site->ordinary_receiver()
					&& !($target->closed() && $target->shared_plan?->ordinary_result !== null)) return null;
				$signature = $this->declarations->bound_method($target);
				if ($target->shared_plan?->ordinary_result !== null) $this->result_layouts($signature, $target->return_type_def());
				return $signature;
			}
			$plan = $target->shared_plan ?? $owner->shared_plan ?? $owner->generic_summary;
			$inputs = $types = [];
			foreach ($target->generic_family->declaration()->parameters as $i => $p) {
				$type = $target->parameter_type($i);
				$inputs[] = $p->mode === passing_mode::value ? 'value' : 'view';
				if ($text = Lowered_Declarations::owned_text_storage($type)) $types[$i] = $text;
				elseif ($type->scalar_kind() === value_kind::floating && $p->mode !== passing_mode::value) $types[$i] = 'f64';
			}
			$result = $target->return_type_def();
			// A closed call owns its argument snapshots and result, including managed text.
			if ($this->function->signature->shared && !$target->closed()) {
				$signature = new scalar_signature($plan->name, $inputs, null, $result->return_behavior() === return_behavior::no_value, output: $plan->fixed_result ? 'i64' : 'element');
				// Free table slots follow their physical roles. Match each
				// child operation to the actual type published by the enclosing body.
				$caller = $this->function->signature->shared;
				$header = $this->shared_owners[$caller->name];
				$providers = [];
				foreach ($plan->value_projections() as $reference) {
					$actual = Generic_Requirements::source($plan, $target, $reference);
					$kind = $reference->kind;
					foreach ($this->body_projections as $name => $candidate) {
						if ($candidate->destination !== null || $candidate->kind !== $kind) continue;
						if (Generic_Requirements::source($caller, $header, $candidate) !== $actual) continue;
						$providers[] = $name;
						continue 2;
					}
					$slot = Physical_Storage::binding_position($actual, $this->binders);
					if ($fixed = record_projection::closed_provider($reference, $slot, $actual))
						$providers[] = projection_binding::resolve(Generic_Requirements::bind($plan, $reference, $fixed))->descriptor;
					else $providers[] = match ($kind) {
						generic_projection::element, generic_projection::storage => $this->descriptor_for($actual),
						generic_projection::buffer, generic_projection::inline_buffer => $this->buffer_layout($actual, $kind === generic_projection::inline_buffer),
						default => throw new \LogicException("Unbound $kind->name for $actual->name"),
					};
				}
				if ($plan->destinations) $providers = $this->forward_destinations($site, $plan, $providers);
				$signature->forward_providers($plan, $providers);
				return $signature;
			}
			$output = Lowered_Declarations::owned_text_storage($result) ?? generic_collection_layout::of($result)?->value ?? self::collection_slot($result) ?? Element_Provider::managed_slot($result) ?? 'i64';
			if ($result instanceof native_field_value) $output = self::native_value_name($result);
			if ($result instanceof nullable_record_type_definition) $output = $this->optional_record_layout($result, $site)->name;
			if (carrier_storage::of($result) === carrier_storage::nullable_text) $output = 'nullable_string';
			$buffers = [];
			if ($output === generic_collection_layout::compact->value) {
				$output = 'sequence';
				$buffers['result'] = compact_buffer::owner($result);
			}
			$signature = new scalar_signature($plan->name, $inputs, null, $result->return_behavior() === return_behavior::no_value, $types, $output, buffers: $buffers);
			$signature->bind_shared($plan, $target);
			return $signature;
		}
		return $target instanceof ast_function_declaration ? ($this->signatures[spl_object_id($target)] ?? null) : null;
	}

	/** Direct aggregate results need their ordinary layout in every calling unit. */
	private function result_layouts(scalar_signature $signature, type_definition $result): void
	{
		if (($record = Resolved_Value::record_layout($result)) === $result) $this->declarations->layout($record, $this->function, true);
		if (lowered_layout::carrier_layout_name($signature->output)) $this->carrier_layout($signature->output);
	}

	/**
	 * Consume prepared labels and defaults. Unpacking takes a private snapshot at its written position.
	 * Stage 3: evaluate written operands once before applying concrete or projected ordering.
	 */
	#[Action('call')]
	#[Consumes(Contract::SEMANTIC_CALL)]
	#[Produces(Contract::PHYSICAL_CALL)]
	private function call(ast_call_expression $site, ?scalar_place $destination = null): int|string|scalar_place
	{
		if ($site->mt_operation === 'mt_join' && ($result = $site->type_def()) instanceof record_type_definition) {
			$slot = $destination ?? $this->empty_collection_record($result);
			$this->parallel_join($this->collection_prefix($slot, $result), $site);
			return $slot;
		}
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
		if (($binding = $site->runtime_binding()) instanceof record_decode_function && $binding->cursor) {
			// A cursor throws on failure. Transfer the completed value out of the same guarded stage as text decoding.
			$stage = $this->optional_record_storage($binding->target->record_result(), $site);
			$this->decode_json_record($site, $binding, $stage->storage);
			if ($binding->nominal_text !== null) {
				$this->requirements?->need('authored-root-throw');
				$this->requirements?->need('canonical-string');
				$this->begin_flow();
				$this->short_selection($this->optional_record_presence($stage), null,
					function () use ($stage) {
						$this->function->instructions[] = new lowered_root_throw($stage->error, catchable: false);
					});
			}
			if ($destination === null) return $this->function->load($stage->payload);
			$this->transfer_success($destination, $stage, true, fresh: true);
			return $destination;
		}
		if ($binding instanceof runtime_function && $binding->symbol === 'fcgi.throw_system_error') {
			$this->requirements?->require_at(Runtime_Requirements::FCGI_HOST, $site);
			if (!$this->write_authored_root_throw($site->arguments[0], catchable: false)) Scalar_Lowering::unsupported($site);
			return 0;
		}
		if ($binding instanceof runtime_byte_operation && $binding->immediate()) {
			$append = $binding->symbol === 'append_bytes';
			$offset = (int)$append;
			if ($append) $destination = $this->byte_owner($site->arguments[0]);
			$source = $this->byte_owner($site->arguments[$offset]);
			$start = $this->value($site->arguments[$offset + 1]);
			$count = $this->value($site->arguments[$offset + 2]);
			// Project only after coordinate effects. The view is consumed before any further source operation.
			$op = $source->buffer === null ? scalar_opcode::byte_view : scalar_opcode::buffer_view;
			$view = $this->function->define($op, [$source]);
			$slice = $this->function->define(scalar_opcode::view_slice, [$view, $start, $count]);
			return $append ? $this->function->define(scalar_opcode::append_bytes, [$destination, $slice])
				: $this->function->define(scalar_opcode::view_string, [$slice, $destination]);
		}
		if ($binding instanceof runtime_byte_operation) {
			$this->requirements?->need('byte-views');
			$args = [];
			foreach ($site->arguments as $argument) {
				$type = $argument->type_def();
				$args[] = $type instanceof runtime_byte_view ? $this->locals[spl_object_id($argument->local_binding())]
					: ($type->scalar_kind() === value_kind::string ? $this->reference($argument) : $this->value($argument));
			}
			return $this->function->define(match ($binding->symbol) {
				'byte_view' => scalar_opcode::byte_view,
				'view_size' => scalar_opcode::view_size,
				'view_find' => scalar_opcode::view_find,
				'view_matches' => scalar_opcode::view_matches,
				'view_slice' => scalar_opcode::view_slice,
				'byte_push' => scalar_opcode::byte_push,
				'byte_append' => scalar_opcode::byte_append,
			}, $args);
		}
		if (($scan = $site->runtime_binding()) instanceof prepared_collection_scan) {
			return $this->standard_scan($site, $scan, $destination);
		}
		if (($transform = $site->runtime_binding()) instanceof prepared_boxed_collection_transform) {
			$result = $this->boxed_transform($transform, $site);
			if ($destination === null) return $result;
			$this->function->define(scalar_opcode::box_assign, [$destination, $result]);
			return $destination;
		}
		if (($factory = $site->runtime_binding()) instanceof prepared_collection_factory) {
			if (!$destination) return $this->record_source($factory->construction);
			$this->initialize_record($destination, $factory->construction);
			return $destination;
		}
		if ($site->runtime_binding()?->symbol === 'entry.arguments') {
			if ($destination === null) return $this->record_source($site);
			$this->snapshot_entry_arguments($site, $destination);
			return $destination;
		}
		if (($entry = $site->runtime_binding()) instanceof prepared_mixed_arguments) return $this->mixed_entry_arguments($site, $entry);
		if ($destination !== null && ($binding = $site->runtime_binding()) instanceof Collection_IO) {
			$this->function->instructions[] = $this->runtime_call($binding, $site, $destination);
			return 0;
		}
		if ($site->runtime_binding()?->receiver_method && $site->receiver?->type_def() instanceof buffer_type_definition) return $this->buffer_operation($site, $destination);
		if ($this->function->signature->shared?->collection && $site->receiver && $site->runtime_binding()) return $this->collection_operation($site);
		if (($this->function->signature->shared?->record || $this->function->lexical_projections || $this->lexical_storage)
			&& $site->has_direct_signature() && $this->forwards_call($site)) {
			if ($site->type_def()->return_behavior() === return_behavior::no_value || Physical_Storage::direct_field_word($site->type_def())) {
				$out = $site->type_def()->return_behavior() === return_behavior::no_value ? null : $this->function->place();
				$this->scoped(fn() => $this->forward_places($site, [], $out));
				return $out ? $this->function->load($out) : '';
			}
			$owner = $this->forwarded_owner($site);
			if ($owner?->shared_plan?->ordinary_result !== null) {
				$signature = Scalar_Lowering::signature($owner, $this->declarations, projected_inputs: $owner->shared_plan);
				$this->result_layouts($signature, $site->type_def());
				if ($destination === null && $signature->record_result) return $this->record_source($site);
				if ($destination === null && $signature->string_result()) return $this->string_operand($site);
				$out = $destination ?? $this->function->place($signature->output);
				$this->scoped(fn() => $this->forward_places($site, [], $out, ordinary: $signature));
				return $destination === null ? $this->function->load($out) : $out->name;
			}
		}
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
		if ($method?->receiver_method && ($map = $site->receiver?->type_def()) instanceof weak_identity_provider
			&& $method === $map->runtime_method($site->name)) {
			return $this->weak_identity_call($site, $map, $destination);
		}
		if ($method?->receiver_method && ($cache = $site->receiver?->type_def()) instanceof weak_hash_type
			&& $method === $cache->runtime_method('prune_expired')) return $this->function->define(scalar_opcode::hash_prune, [$this->collection_place($site->receiver)]);
		if ($method?->receiver_method && $site->name === 'has' && ($table_type = $site->receiver?->type_def()) instanceof hash_type_definition
			&& (self::integer_vector_hash($table_type) || self::word_hash_storage($table_type) === builtin_drop::hash_owner
				|| self::optional_word_hash($table_type) !== null || $table_type instanceof weak_hash_type)) {
			$out = $this->function->place();
			$this->scoped(function () use ($site, $out) {
				$table = $this->collection_place($site->receiver);
				$this->function->store($out, $this->function->define(scalar_opcode::hash_has, [$table, $this->hash_key($site->arguments[0])]));
			});
			return $this->function->load($out);
		}
		if ($method?->receiver_method && $site->name === 'clear' && ($type = $site->receiver?->type_def()) instanceof hash_type_definition
			&& ($kind = self::record_hash($type) ?? self::application_hash_result($type)) !== null) {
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
		if ($method?->receiver_method && ($vector = $site->receiver?->member_type()) instanceof vector_type_definition
			&& (!$site->receiver->member_borrow || (self::nullable_native_vector($site->receiver->type_def())
				&& array_all($site->arguments, static fn(ast_expression $arg): bool => $arg->is_effect_free_literal() || $arg instanceof ast_string_expression)))
			&& (in_array($site->name, ['resize', 'compact', 'capacity'], true)
				|| (in_array($site->name, ['has', 'reserve', 'clear'], true) && vector_storage_kind::of($vector) !== null))) return $this->vector_member_call($site, $vector);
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
		if (($producer = $site->blocking_producer()) !== null) return $this->call($producer, $destination);
		if (($binding = $site->callable_binding()) !== null) {
			if ($this->function->signature->shared && !$site->ordinary_dispatch()
				&& $binding instanceof ast_parameter_declaration && $site->type_def()->signed_word_scalar()) {
				$slot = $destination ?? $this->function->place();
				$this->element_construct($slot, $site);
				return $destination === null ? $this->function->load($slot) : $slot->name;
			}
			if ($binding->type_def() instanceof callback_view_type) {
				$this->function->instructions[] = new lowered_view_invoke($this->locals[spl_object_id($binding)]);
				return '';
			}
			if ($binding->type_def() instanceof owned_callable_type) return $this->invoke_owned($site, $binding, $destination);
			if (($closure = $this->locals[spl_object_id($binding)] ?? null) instanceof lowered_closure) {
				if ($destination === null && $closure->entry->output === 'element') return $this->element_acquire($site);
				if ($destination === null && $closure->entry->record_result) return $this->record_source($site);
				if ($destination === null && $closure->entry->string_result()) return $this->string_operand($site);
				if ($destination === null && $closure->entry->owner_result()) return $this->owner_snapshot(builtin_drop::from($closure->entry->output), $site);
				$args = [...$this->arguments($site, $closure->contract, false), ...$closure->captures];
				foreach ($closure->reference_slots as $index) $args[] = new scalar_place($this->argument_destination($site, $index));
				$result = $this->function->define(scalar_opcode::call, $args, $closure->entry, $destination);
				return $closure->contract->return_origin !== null ? new scalar_place($result, $closure->entry->output) : $result;
			}
			if (!$binding->type_def() instanceof callback_type_definition) Scalar_Lowering::unsupported($site);
			$target = $this->locals[spl_object_id($binding)] ?? Scalar_Lowering::unsupported($site);
			return $this->bound_call($site, Lowered_Callables::signature($binding->type_def(), $site), $destination, null, $target);
		}
		if ($site->receiver !== null && !$site->runtime_binding()?->type_qualified && $site->member_separator !== token_kind::scope
			&& in_array($site->name, ['has', 'remove', 'clear'], true) && count($site->arguments) === ($site->name === 'clear' ? 0 : 1)) {
			$type = $site->receiver->type_def();
			if ($site->name === 'remove' && vector_storage_kind::of($type) === vector_storage_kind::sequence
				&& self::sequence_slot_kind($type->element_type) !== null
				&& vector_storage_kind::removable($type->element_type)) {
				$out = $this->function->place();
				$this->scoped(function () use ($site, $out) {
					$slot = $this->sequence_source($site->receiver);
					$index = $this->value($site->arguments[0]);
					$this->function->store($out, $this->function->define(scalar_opcode::sequence_remove, [$slot, $index]));
				});
				return $this->function->load($out);
			}
			if (self::native_collection($type) || self::native_integer_hash($type) !== null
				|| (($kind = vector_storage_kind::of($type)) !== null && $kind !== vector_storage_kind::sequence)) {
				$out = $site->name === 'clear' ? null : $this->function->place();
				// Prepared runtime operands include the receiver at index zero.
				$conversion = $site->arguments && $site->runtime_binding() !== null ? $site->conversion(1) : value_conversion::identity;
				$this->scoped(fn() => $this->function->instructions[] = $this->native_collection_call($site->receiver, $site->name, $site->arguments[0] ?? null, $out, $conversion));
				return $out === null ? 0 : $this->function->load($out);
			}
		}
		if ($site->name === 'reserve' && $site->receiver?->type_def() instanceof hash_type_definition
			&& $site->member_separator !== token_kind::scope && count($site->arguments) === 1
			&& $site->arguments[0]->type_def()->signed_word_scalar()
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
		if ($site->name === 'has' && $site->runtime_binding()?->symbol !== 'boxed.has' && $site->receiver !== null && self::box_kind($site->receiver->type_def()) !== null && count($site->arguments) === 1 && $site->arguments[0]->type_def()->signed_word_scalar()) {
			return $this->function->define(scalar_opcode::box_has_index, [$this->reference($site->receiver), $this->value($site->arguments[0])]);
		}
		if ($site->cardinality !== null) {
			$source = $site->arguments[0];
			$type = $source->type_def();
			if ($source->member_borrow !== null) return $this->nullable_cardinality($site, $source);
			if ($type instanceof inline_box_type_definition && inline_box_type_definition::has_private_materialized()) {
				$out = $this->function->place();
				$this->scoped(function () use ($site, $source, $out) {
					$place = $this->box_operand($source);
					if ($site->cardinality === collection_cardinality::count) {
						$this->function->store($out, $this->function->define(scalar_opcode::box_size, [$place]));
					} else {
						$this->function->instructions[] = new lowered_runtime_call('boxed.empty', '', [
							new lowered_runtime_argument($place->type, $place),
						], $out);
					}
				});
				return $this->function->load($out);
			}
			if ($site->cardinality === collection_cardinality::empty && $type->scalar_kind() === value_kind::string
				&& $this->requirements?->provides('canonical-string')) {
				$size = $this->function->place();
				$this->scoped(fn() => $this->function->store($size, $this->function->define(scalar_opcode::string_size, [$this->string_operand($source)])));
				return $this->function->define(scalar_opcode::is_zero, [$this->function->load($size)]);
			}
			if ($site->cardinality === collection_cardinality::empty && ($type->scalar_kind() === value_kind::string || self::box_kind($type) !== null)) {
				$out = $this->function->place();
				$this->scoped(function () use ($out, $type, $source, $site) {
					$place = $type->scalar_kind() === value_kind::string ? $this->string_operand($source) : $this->box_operand($source);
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
		if ($callee instanceof library_function) {
			$signature = $this->published_direct_signature($site);
			if ($destination === null && $signature->native_result_storage) return $this->native_snapshot($site->type_def(), $site, value_conversion::identity);
			if ($destination === null && $signature->record_result) return $this->record_source($site);
			return $this->direct_delivery($site, $signature, $destination, null);
		}
		if ($callee instanceof generic_call_binding) {
			if (!$destination && ($owner = Lowered_Declarations::sequence_handle($site->type_def()))) return $this->owner_snapshot($owner, $site);
			if ($callee->receiver) {
				$this->declarations->require_generic_layout($callee->receiver);
			}
			return $this->direct_delivery($site, $this->published_direct_signature($site), $destination, $callee->generic_family->declaration(), $callee);
		}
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
		if ($callee instanceof runtime_function && count($site->arguments) === 1 && !$site->receiver
			&& ($text = $this->byte_length_input($site)) !== null && $text->is_byte_length($callee)) {
			$input = $site->arguments[0];
			if ($input instanceof ast_string_expression && ($bytes = $input->static_bytes($site->conversion(0))) !== null) {
				return strlen($bytes);
			}
			if ($this->byte_view !== null && $site === $this->byte_view_length->initializer) {
				return $this->function->define(scalar_opcode::view_size, [$this->byte_view]);
			}
			$result = $this->function->place();
			$this->scoped(function () use ($result, $site) {
				$input = $site->arguments[0];
				$owner = $this->segment_text_operand($input) ?? $this->string_operand($input, $site->conversion(0));
				$size = $this->function->define(scalar_opcode::string_size, [$owner]);
				$this->function->store($result, $size);
			});
			return $this->function->load($result);
		}
		if ($callee instanceof runtime_function && ($callee->symbol === 'entry.argument_count' || $callee->name() === 'cli_argc') && !$site->arguments) {
			return $this->function->define(scalar_opcode::argument_count, []);
		}
		if ((Lowered_Declarations::integer_word_storage($site->type_def()) === 'u64' || Physical_Storage::direct_field_word($site->type_def()))
			&& ($binding = $this->runtime_binding($site, $site->type_def())) !== null) {
			$result = $this->function->place(Lowered_Declarations::integer_word_storage($site->type_def()) === 'u64' ? 'u64' : 'i64');
			$this->scoped(function () use ($result, $site, $binding) {
				$this->function->instructions[] = $this->runtime_call($binding, $site, $result);
			});
			return $this->function->load($result);
		}
		if ($callee instanceof runtime_function && in_array($callee->name(), ['hash_contains', 'has'], true) && isset($site->arguments[0])
			&& (self::word_hash_storage($site->arguments[0]->type_def()) !== null || self::application_hash_result($site->arguments[0]->type_def()) !== null
				|| lowered_weak_hash::from_type($site->arguments[0]->type_def()) !== null
				|| self::string_hash($site->arguments[0]->type_def()) || self::record_hash($site->arguments[0]->type_def()) !== null)) {
			$result = $this->function->place();
			$this->scoped(function () use ($result, $site) {
				$table = $this->hash_lookup_receiver($site->arguments[0]);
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
		foreach ($signature->parameter_types as $i => $type) {
			if ($i === $interface_receiver || $signature->inputs[$i] === 'snapshot' || isset($signature->owner_payloads[$i])
				|| isset($this->function->layouts[$type]) || isset($this->function->record_tables[$type])) continue;
			if (vector_storage_kind::tryFrom($type) !== null || isset(lowered_layout::OPTIONAL_COLLECTION_WORDS[$type])
				|| in_array($type, lowered_layout::APPLICATION_HASH_MEMBERS, true) || str_starts_with($type, 'bytes_')
				|| in_array($type, [...lowered_layout::NARROW_WORDS, 'f64', 'u64', 'segment', 'callback_view', 'cursor_frame',
					'string', 'nullable_string', 'text_builder', 'string_parts_builder', 'hash_int64', 'hash_string', 'hash_byte',
					'hash_string_string', 'hash_string_int64', 'mixed', 'dynamic', 'exception', 'result_int64'], true)) continue;
			$input = ($callee->parameters[$i] ?? null)?->type_def();
			// A plain record table uses its builtin hash storage even through a reference.
			if ($input !== null && self::record_hash($input)?->value === $type) continue;
			if ($type === builtin_drop::shared->value && $input !== null
				&& $this->declarations->application_hash_storage($input, $callee->parameters[$i]->mode) === $type) continue;
			if ($input !== null && ((!$callee->has_receiver() && (self::text_result($input) || self::boxed_carrier($input)))
				|| self::published_text_collection($input) || self::native_nullable_handle_signature($input)
				|| self::nullable_native_vector($input) || self::nullable_hash($input)
				|| $input instanceof native_module_value || self::native_scalar_result($input))) continue;
			$this->function->layouts += $this->declarations->required_layouts[$type] ?? Scalar_Lowering::unsupported($site);
		}
		// The argument already supplies the result storage. Never allocate a value destination.
		if ($signature->return_origin !== null) {
			return $callee->has_receiver() ? $this->method_call($site, $signature, null) : $this->bound_call($site, $signature, null);
		}
		if (!isset($this->function->layouts[$signature->output]) && $signature->owner_result_payload === null
			&& !in_array($signature->output, ['i64', 'u64', 'string', 'vector', 'vector_string'], true)
			&& !$signature->indirect_result()) $this->function->layouts += $this->declarations->required_layouts[$signature->output] ?? Scalar_Lowering::unsupported($site);
		if ($destination === null && ($signature->native_result_storage !== null || self::string_hash($site->type_def())) && $signature->indirect_result()) {
			if ($signature->constructs_native_result()) {
				$slot = $this->guarded_native_slot($signature->output);
				$this->call($site, $slot);
				return $slot;
			}
			$slot = $this->opaque_slot($signature->native_result_storage ?? $site->type_def());
			$this->call($site, $slot);
			return $slot;
		}
		if ($destination === null && ($hash = self::word_hash_storage($site->type_def()) ?? self::application_hash_result($site->type_def()) ?? lowered_weak_hash::from_type($site->type_def())?->drop() ?? self::record_hash($site->type_def())) !== null && $signature->indirect_result()) {
			return $this->hash_snapshot($site->type_def(), $hash, $site);
		}
		if ($destination === null && $signature->output === 'nullable_string') return $this->nullable_string_operand($site);
		if ($destination === null && $signature->boxed_result()) return $this->box_operand($site);
		if ($destination === null && $signature->record_result) {
			if (self::record_carrier($site->type_def())) return $this->optional_record_operand($site, true)->storage;
			return $this->record_source($site);
		}
		if ($destination === null && $signature->sequence_element !== null) return $this->sequence_source($site);
		if ($destination === null && $signature->output === 'vector_string') return $this->string_vector_operand($site, false);
		if ($destination === null && $signature->output === 'vector') {
			$slot = $this->function->place('vector');
			$this->initialize_vector($slot, $site);
			return $slot;
		}
		if ($signature->indirect_result() && $signature->output !== 'string' && $destination === null) return $this->error_value($site, $signature->output);
		if ($signature->owner_result() && $destination === null) return $this->owner_snapshot(builtin_drop::from($signature->output), $site);
		return $this->direct_delivery($site, $signature, $destination, $callee);
	}

	/** Keep temporary arguments live until the result has been delivered. */
	private function direct_delivery(ast_call_expression $site, scalar_signature $signature, ?scalar_place $destination,
		?ast_function_declaration $callee, ?generic_call_binding $binding = null): string|scalar_place
	{
		if ($this->authored_inline_result($signature->output)
			|| $this->authored_word_result($signature->output)
			|| ($signature->c_linkage && $signature->output === 'nullable_string')) {
			if ($destination === null) return $this->error_value($site, $signature->output);
			$fresh = $this->native_value_slot($signature->output);
			if ($callee?->has_receiver()) $this->method_call($site, $signature, $fresh);
			else $this->bound_call($site, $signature, $fresh);
			$this->function->define(scalar_opcode::collection_move_replace, [$destination, $fresh]);
			return $destination;
		}
		// Even discarded results own storage. A projection carries its physical delivery on the selected body.
		$physical = $signature->projected ?? $signature;
		// Split commits exchange each member with an initialized destination, even for discard.
		if ($destination === null && $physical->void && !$signature->void && Lowered_Declarations::managed_record($site->type_def()))
			return $this->record_source($site);
		if ($destination === null && ($physical->record_result || (($physical->managed_output || $physical->element_member !== null)
			&& !$physical->shared->fixed_result))) return $this->record_source($site);
		if ($destination === null && $signature->boxed_result()) return $this->box_operand($site);
		if ($signature->string_result() && $destination === null) return $this->string_operand($site);
		if ($destination === null && $signature->shared
			&& (isset(type_registry::NATIVE_STORAGE[$signature->output]) || self::native_collection($site->type_def())))
			return $this->native_snapshot($site->type_def(), $site, value_conversion::identity);
		// A discarded collection still needs a live destination and cleanup on the success edge.
		if ($destination === null && $signature->shared !== null && $signature->output !== 'i64') {
			return match ($signature->output) {
				'sequence' => $this->sequence_source($site),
				'vector_string' => $this->string_vector_operand($site, false),
				default => $this->scalar_collection_operand($site),
			};
		}
		if ($callee?->has_receiver()) return $this->method_call($site, $signature, $destination);
		if ($destination === null && !$signature->void && $signature->output === 'i64' && (
			($signature->c_linkage && $signature->parameter_types) || $this->staged_record_boundary($site, $signature, $callee, $binding) !== null
			|| $signature->native_headers || $signature->owner_payloads || array_intersect(['string', 'result_int64', 'exception'], $signature->parameter_types))) {
			$result = $this->function->place($signature->result_slot);
			$this->scoped(function () use ($result, $site, $signature) {
				$this->function->store($result, $this->bound_call($site, $signature, null));
			});
			return $this->function->load($result);
		}
		return $this->bound_call($site, $signature, $destination);
	}

	/** Detach the count before releasing a computed collection or its retained field owner. */
	private function selected_collection_count(ast_expression $source, ?vector_storage_kind $kind): string
	{
		$out = $this->function->place();
		$this->scoped(function () use ($source, $kind, $out) {
			$slot = $kind === null ? $this->collection_place($source) : $this->vector_address($source, $kind);
			$operation = $kind === null ? scalar_opcode::hash_size : scalar_opcode::sequence_size;
			$this->function->store($out, $this->function->define($operation, [$slot]));
		});
		return $this->function->load($out);
	}

	/** Consume the prepared collection operand for count and empty. */
	private function collection_count(ast_expression $source): int|string
	{
		if ($this->function->signature->shared?->collection) {
			$output = $this->function->place();
			$this->function->instructions[] = new collection_leaf('count', $this->reference($source), output: $output, policy: $this->table_policy($source));
			return $this->function->load($output);
		}
		$kind = vector_storage_kind::of($source->type_def());
		if ($kind !== null) {
			if ($kind === vector_storage_kind::integers && $source instanceof ast_name_expression) {
				$slot = $this->pack($source);
				if (is_string($slot)) return $this->function->define(scalar_opcode::pack_size, [$slot]);
			} elseif ($source instanceof ast_name_expression) $slot = $this->reference($source);
			else return $this->selected_collection_count($source, $kind);
			return $this->function->define(scalar_opcode::sequence_size, [$slot]);
		}
		if ($source instanceof ast_call_expression && $source->runtime_binding() instanceof collection_transform_function) {
			$result = $this->function->place();
			$this->scoped(function () use ($source, $result) {
				$type = $source->type_def();
				if (($kind = self::native_integer_hash($type)) !== null) {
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
		if ($source->type_def() instanceof segment_type) return $this->function->define(scalar_opcode::segment_size, [$this->reference($source)]);
		if (self::box_kind($source->type_def()) !== null) return $this->function->define(scalar_opcode::box_size, [$this->box_operand($source)]);
		if (self::native_collection($source->type_def())) {
			$out = $this->function->place();
			$this->scoped(fn() => $this->function->instructions[] = $this->native_collection_call($source, 'size', null, $out));
			return $this->function->load($out);
		}
		if ($source->type_def() instanceof hash_type_definition) {
			if (!$source instanceof ast_name_expression) return $this->selected_collection_count($source, null);
			return $this->function->define(scalar_opcode::hash_size, [$this->collection_place($source)]);
		}
		if ($source->type_def() instanceof constant_table_type) {
			$this->constant_table_source($source);
			return $source->type_def()->extent;
		}
		if (($type = $source->type_def()) instanceof fixed_array_type) {
			$this->scoped(fn() => $this->fixed_source($source));
			return $type->extent;
		}
		Scalar_Lowering::unsupported($source);
	}

	/** End a borrowed field's receiver lifetime before the enclosing expression continues. */
	private function bound_call(ast_call_expression $site, scalar_signature $signature, ?scalar_place $destination, ?scalar_place $receiver = null, ?scalar_place $indirect = null, ?scalar_place $control = null): string|scalar_place
	{
		foreach ($site->arguments as $operand) {
			if (!$operand instanceof ast_field_expression || !$operand->call_borrow
				|| $operand->field_access !== record_access::checked_shared) continue;
			$result = $destination === null && !$signature->void ? $this->function->place($signature->output) : null;
			$this->scoped(function () use ($site, $signature, $destination, $receiver, $indirect, $control, $result) {
				$value = $this->emit_bound_call($site, $signature, $destination, $receiver, $indirect, $control);
				if ($result !== null) $this->function->store($result, $value);
			});
			return $result === null ? ($destination?->name ?? '') : $this->function->load($result);
		}
		return $this->emit_bound_call($site, $signature, $destination, $receiver, $indirect, $control);
	}

	/** Only newly allocated, disjoint slots enter here. Keep argument cleanup inside the acquisition scope. */
	private function construct_shared_result(ast_expression $source, scalar_place $slot, builtin_drop|native_destructor $drop): bool
	{
		if (!$source instanceof ast_call_expression || !$source->has_direct_signature()
			|| !$source->implementation() instanceof generic_call_binding || $source->implementation()->receiver) return false;
		$signature = $this->published_direct_signature($source);
		if (!$signature?->shared || $signature->output !== $slot->type) return false;
		$signature->construct_into($slot);
		$this->scoped(fn() => $this->bound_call($source, $signature, $slot));
		$this->function->instructions[] = new lowered_cleanup_local($drop, $slot, activate_result: true);
		++$this->next_guard;
		return true;
	}

	/** Publish one whole value from either a projected method or a free function. @param list<scalar_place> $ordered */
	private function deliver_element(scalar_signature $signature, array $ordered, ?scalar_place $destination): string
	{
		if ($signature->managed_output && $signature->fresh_result === $destination && $destination !== null) {
			$this->function->define(scalar_opcode::call, $ordered, $signature, $destination);
			return $destination->name;
		}
		if ($signature->managed_output) {
			// A shared declaration can deliver into a different fresh slot at every call.
			$signature = clone $signature;
			$fresh = $this->function->place($signature->output);
			$signature->construct_into($fresh);
			$this->function->define(scalar_opcode::call, $ordered, $signature, $fresh);
			$range = $this->function->layouts[$fresh->type]->composed_range ? $fresh->type : null;
			foreach ($signature->bindings as $binding) {
				if ($binding?->role === descriptor_role::forward_buffer && $binding->slot === $fresh->type) {
					$range = $binding->range_provider();
					break;
				}
			}
			$drop = new lowered_descriptor_drop(new lowered_descriptor(descriptor_role::element, $fresh->type), $range);
			$this->function->instructions[] = new lowered_cleanup_local($drop, $fresh, activate_result: true);
			++$this->next_guard;
			if ($this->function->layouts[$fresh->type]->optional_payload !== null) {
				$this->copy_optional_record($this->optional_record_parts($destination), $this->optional_record_parts($fresh), consume: true, fresh: true);
			} else $this->copy_record($destination, $fresh, physical_operation::relocate, move_strings: true);
			return $destination->name;
		}
		if ($signature->element_member !== null && !$signature->shared->fixed_result && $destination !== null) {
			$member = $this->function->field($destination, $signature->element_member);
			$fresh = $this->function->place('string');
			$this->function->instructions[] = new lowered_string_result($fresh);
			$this->function->define(scalar_opcode::call, $ordered, $signature, $fresh);
			$this->guard_native_slot($fresh);
			$this->function->instructions[] = new lowered_string_transfer(string_transfer::move, $member, $fresh);
			return $destination->name;
		}
		if (Generic_Policy::projected_locals() && in_array($signature->output, ['text_builder', 'string_parts_builder'], true)
			&& $destination !== null && $signature->fresh_result === null) {
			$signature = clone $signature;
			$fresh = $this->function->place($signature->output);
			$signature->construct_into($fresh);
			$this->function->define(scalar_opcode::call, $ordered, $signature, $fresh);
			$this->guard_native_slot($fresh);
			$this->function->define(scalar_opcode::collection_move_replace, [$destination, $fresh]);
			return $destination->name;
		}
		$out = $destination ?? $this->function->place($signature->result_slot);
		$this->function->define(scalar_opcode::call, $ordered, $signature, $out);
		return $destination === null ? $this->function->load($out) : $out->name;
	}

	/** Evaluate the qualifier and supplied arguments before invoking the selected signature.
	 * @param list<scalar_place|string|int>|null $ordered */
	private function emit_bound_call(ast_call_expression $site, scalar_signature $signature, ?scalar_place $destination,
		?scalar_place $receiver, ?scalar_place $indirect, ?scalar_place $control, ?array $ordered = null): string|scalar_place
	{
		if ($site->interface_dispatch && $site->implementation()->is_static) {
			$this->requirements?->require_at('object-identity', $site);
			// Select the original owner before any argument can replace the qualifier.
			$selected = $this->owner_snapshot(builtin_drop::shared, $site->receiver);
			$indirect = $this->function->interface_target($selected, $signature);
		} elseif ($site->expression_qualified() && $site->implementation() instanceof ast_function_declaration && $site->implementation()->is_static) {
			$this->discard_static_qualifier($site->receiver);
		}
		$ordered ??= $this->arguments($site, $signature, $receiver !== null);
		$first = $site->arguments[0] ?? null;
		if ($first instanceof ast_collection_position && $first->append) {
			// A value expression may mutate the map. Observe the live keys only afterwards.
			$keys = $this->function->field($receiver, $first->append['keys']);
			if ($scan = $first->ordinal) {
				$ordered[0] = $this->emit_bound_call($scan, $this->published_direct_signature($scan), null, null, null, null, [$keys]);
			} else {
				$key = $this->function->place();
				$this->function->instructions[] = new lowered_runtime_call($first->append['next_index'], '',
					[new lowered_runtime_argument('sequence', $keys)], $key, native_access::output_slot);
				$ordered[0] = $this->function->load($key);
			}
		}
		if ($physical = $signature->projected) {
			if ($physical->shared->destinations) $physical = $physical->for_destinations($ordered);
			$out = $physical->void && !$signature->void ? ($destination ?? $this->function->place($signature->output)) : null;
			$inputs = $commits = [];
			foreach ($physical->shared->record->places as [$source, $field]) {
				if ($source === 'out') {
					$target = $site->implementation();
					$template = $target instanceof generic_call_binding ? $target->generic_family->declaration() : $target->shared_body;
					$type = $template->return_type_def()->declaration->fields[$field]->type_def();
					$index = Physical_Storage::binding_position($type, record_projection::body_binders($template, $physical->shared->record));
					$slot = $this->function->field($out, $field);
					$commit = $this->function->projected_output($slot, $physical->projected_binding($index));
					$inputs[] = $commit->source;
					$commits[] = $commit;
					continue;
				}
				$value = match ($source) {
					'this' => $receiver,
					default => $ordered[$source],
				};
				if (!$value instanceof scalar_place) {
					$address = $this->function->place();
					$this->function->store($address, $value);
					$value = $address;
				}
				$member = $field ?? $physical->input_members[$source] ?? null;
				if ($member !== null) foreach (explode('/', $member) as $part) $value = $this->function->field($value, $part);
				$inputs[] = $value;
			}
			if ($physical->void) {
				$this->function->define(scalar_opcode::call, $inputs, $physical);
				if ($signature->void) return '';
				array_push($this->function->instructions, ...$commits);
				return $destination === null ? $this->function->load($out) : $out->name;
			}
			if ($physical->shared->ordinary_result !== null) {
				return $this->function->define(scalar_opcode::call, $inputs, $physical, $destination);
			}
			return $this->deliver_element($physical, $inputs, $destination);
		}
		if ($signature->shared !== null) {
			if ($signature->shared->destinations && !$signature->forwarded) $signature = $signature->for_destinations($ordered);
			foreach ($ordered as $i => $value) {
				if ($value instanceof scalar_place) {
					if (isset($signature->input_members[$i])) {
						$ordered[$i] = $this->function->field($value, $signature->input_members[$i]);
					}
					// A live writable alias must remain observable through every borrow of the same slot.
					if ($signature->shared->destinations) continue;
					// Only adapt a normalized narrow borrow after all written arguments have run.
					if ($signature->inputs[$i] === 'view'
						&& $signature->shared->inputs[$i] === $signature->shared->result && $value->type === 'i64'
						&& in_array($signature->result_slot, lowered_layout::NARROW_WORDS, true)) {
						$ordered[$i] = $this->function->place($signature->result_slot);
						$this->function->store($ordered[$i], $this->function->load($value));
					}
					continue;
				}
				$ordered[$i] = $this->function->place();
				$this->function->store($ordered[$i], $value);
			}
			if ($signature->void) {
				$this->function->define(scalar_opcode::call, $ordered, $signature);
				return '';
			}
			return $this->deliver_element($signature, $ordered, $destination);
		}
		if ($receiver !== null) {
			if ($site->implementation()->needs_receiver_control) $ordered[] = $control ?? $this->receiver_control ?? Scalar_Lowering::unsupported($site);
			$ordered[] = $receiver;
		}
		$op = $signature->async ? ($site->parent instanceof ast_await_expression && $site->parent->suspends ? scalar_opcode::await_child : scalar_opcode::wait_child) : scalar_opcode::call;
		// Direct aggregate values have no existing destination. Reload only on the success edge.
		if ($signature->task_slot && $destination === null && !$signature->indirect_result() && !$signature->owner_result()) {
			$slot = $this->function->place($signature->output);
			$this->function->define($op, $ordered, $signature, $slot, $indirect);
			return $this->function->load($slot);
		}
		if ($signature->return_origin === null && carrier_storage::reserved_layout($signature->output) !== null) {
			$fresh = $this->native_value_slot($signature->output);
			$this->function->define($op, $ordered, $signature, $fresh, $indirect);
			if ($destination === null) return $fresh;
			$this->function->define(scalar_opcode::collection_move_replace, [$destination, $fresh]);
			return $destination->name;
		}
		if ($signature->constructs_native_result()) {
			$fresh = $this->function->place($signature->output);
			$this->function->define($op, $ordered, $signature, $fresh, $indirect);
			$this->guard_native_slot($fresh);
			if ($destination === null) return $fresh;
			if ($destination->aggregate !== null) $this->commit_field($destination, $fresh);
			else $this->function->define(scalar_opcode::collection_move_replace, [$destination, $fresh]);
			return $destination->name;
		}
		$result = $this->function->define($op, $ordered, $signature, $destination, $indirect);
		if ($signature->noreturn) $this->function->instructions[] = new lowered_exit(scalar_return::unreachable, 0);
		return $signature->return_origin !== null ? new scalar_place($result, $signature->output) : $result;
	}

	/** A nullable argument uses the ordinary checked conversion selected for this byte read. */
	private function byte_length_input(ast_call_expression $site): ?scoped_byte_read_type
	{
		$type = $site->arguments[0]->type_def();
		if ($type instanceof scoped_byte_read_type) return $type;
		$kind = carrier_storage::direct_name($type);
		if ($kind !== null && carrier_storage::reserved_layout($kind) !== null
			&& $site->conversion(0) === (value_conversion::EXTRACT | value_conversion::identity)) return $type->operand_payload();
		return null;
	}

	/** Finish the qualifier's full expression before the first argument. */
	private function discard_static_qualifier(ast_expression $qualifier): void
	{
		if (($qualifier instanceof ast_name_expression && !$qualifier instanceof ast_qualified_data) || $qualifier instanceof ast_this_expression) return;
		$this->scoped(function () use ($qualifier) {
			$owner = Resolved_Value::record_owner($qualifier->type_def());
			if ($owner === null) $this->record_source($qualifier);
			elseif ($qualifier instanceof ast_field_expression || ($qualifier instanceof ast_call_expression && $qualifier->reference_origin() !== null)) $this->reference($qualifier);
			else $this->owner_snapshot(Lowered_Declarations::owner_kind($owner), $qualifier);
		});
	}

	/** A staging copy is observable when this managed value or a subobject has an authored destructor. */
	private function observable_staging_copy(type_definition $type): bool
	{
		return $type instanceof record_type_definition && Lowered_Declarations::managed_record($type)
			&& (isset($this->declarations->destructors[$type->declaration->name()]) || Lowered_Declarations::nested_drop_value($type));
	}

	/** Find the final ordered operand when a staged record must move into its parameter. */
	private function staged_record_boundary(ast_call_expression|ast_construction_expression $site, ?scalar_signature $signature, ?ast_function_declaration $target, ?generic_call_binding $binding = null): ?int
	{
		if ($target === null || ($signature && !$signature->projected && !in_array('snapshot', $signature->inputs, true))) return null;
		$has_record = false;
		$count = 0;
		$last = null;
		foreach ($site->arguments as $i => $operand) {
			$slot = $site->named->slots[$i] ?? $i;
			$parameter = $target->parameters[$slot] ?? null;
			if ($parameter === null || $parameter->mode !== passing_mode::value) continue;
			$type = $binding?->parameter_type($slot) ?? $parameter->type_def();
			if ($this->observable_staging_copy($type)) $has_record = true;
			if (inert_literal_argument($operand, $type, $site->conversion($i))) continue;
			++$count;
			$last = $i;
		}
		return $has_record && $count > 1 ? $last : null;
	}

	/**
	 * Evaluate written operands before ordering them for a call or constructor.
	 * @param array<int,scalar_place|string|int> $saved
	 * @return list<scalar_place|string|int>
	 * Stage 3: order concrete and projected inputs only after evaluation.
	 */
	#[Action('call_arguments')]
	#[Consumes(Contract::SEMANTIC_CALL)]
	#[Produces(Contract::PHYSICAL_CALL)]
	private function arguments(ast_call_expression|ast_construction_expression $site, scalar_signature $signature, bool $has_receiver, ?ast_function_declaration $constructor = null, array $saved = []): array
	{
		$tail = $signature->variadic;
		$operands = $site->arguments;
		$pack_slot = null;
		// A vector snapshot uses the same slot and call contract as an explicit by-value list.
		if ($tail !== null && $signature->inputs[$tail] === 'snapshot') {
			if ($site->argument_pack !== null) {
				$pack_slot = $tail;
				$operands = array_slice($operands, 0, $tail) + [$tail => $site->argument_pack];
			}
			$tail = null;
		}
		$target = $site instanceof ast_call_expression && $site->has_direct_signature() ? $site->implementation() : $constructor;
		$rule_readers = $site instanceof ast_call_expression ? $site->regex_rule_readers : null;
		$alias = $target instanceof library_function && $site->library_alias;
		if ($alias) $operands = $site->runtime_operands($target);
		$callable = $site instanceof ast_call_expression
			? ($site->callable_binding()?->type_def() ?? ($site->qualifier === call_qualifier::stored_value ? $site->receiver?->type_def() : null))
			: null;
		$callback = $callable instanceof callable_signature_source ? $callable->invocation_signature() : null;
		$args = [];
		$elements = [];
		$staged_records = [];
		$binding = $target instanceof generic_call_binding && ($target->receiver || $signature->projected) ? $target : null;
		if ($binding) $target = $binding->generic_family->declaration();
		$last_effect = $this->staged_record_boundary($site, $signature, $target instanceof ast_function_declaration ? $target : null, $binding);

		foreach ($operands as $i => $operand) {
			if ($site instanceof ast_call_expression && $site->terminal_argument === $i) {
				$this->discard_expression($operand);
				return [];
			}
			if (isset($saved[$i])) {
				$args[$i] = $saved[$i];
				continue;
			}
			if ($operand instanceof ast_collection_position && $operand->append) {
				$args[$i] = 0; // Deferred until the explicit value has been evaluated.
				continue;
			}
			if ($staged_records && $i === $last_effect && $operand->type_def()->cpp_trivial_value()) $this->move_staged_arguments($staged_records, $args);
			$slot = $site->named->slots[$i] ?? $i;
			$conversion = $i === $pack_slot ? value_conversion::identity : $site->conversion($i);
			$type = $signature->parameter_types[$slot] ?? '';
			if ($callback && $type === 'element' && $signature->inputs[$slot] === 'view') {
				$args[$slot] = $callback->input_mode($slot) === passing_mode::value
					? $this->element_acquire($operand, target: $callback->inputs[$slot]) : $this->reference($operand);
				continue;
			}
			$parameter = $target instanceof ast_function_declaration ? ($target->parameters[$slot] ?? null) : null;
			$parameter_type = $rule_readers[$slot]->parameters[0] ?? ($target instanceof library_function
				? $target->parameters[$slot] : ($binding?->parameter_type($slot) ?? $parameter?->type_def()));
			if ($target instanceof library_function && $parameter_type instanceof inline_box_type_definition) {
				$args[$slot] = $signature->inputs[$slot] === 'snapshot'
					? $this->boxed_input($parameter_type, $operand, $conversion) : $this->reference($operand);
				continue;
			}
			// Scoped references select their original slot before any later argument can rebind its owner.
			if ($target instanceof library_function && $parameter_type instanceof native_snapshot_value && in_array($signature->inputs[$slot] ?? null, ['view', 'place'], true)) {
				$args[$slot] = $this->collection_place($operand);
				continue;
			}
			if ($target instanceof library_function && $parameter_type instanceof owned_callable_type) {
				// The importer only admits the regex callable type for its verified archive slot.
				if ($operand instanceof ast_name_expression && ($lexical_type = $operand->type_def()) instanceof lexical_callable_source) {
					$regex = $alias ? Library_Regex_Callback::slot('runtime-regex', $target->name(), $slot, true) : null;
					$lexical_binding = $operand->local_binding();
					if ($regex === null || Library_Regex_Callback::signature_identity($lexical_type->invocation_signature()) !== $regex
						|| !$lexical_binding instanceof ast_local_declaration || !($initializer = $lexical_type->saved_initializer($lexical_binding))
						|| ($initializer->type_def()->has_capture && !$initializer->regex_capture_snapshot)) Scalar_Lowering::unsupported($operand);
				}
				$args[$slot] = $this->owner_snapshot(builtin_drop::shared, $operand, $conversion);
				continue;
			}
			if ($target instanceof library_function && isset($signature->callbacks[$slot])) {
				$args[$slot] = $this->callback_operand($operand, $signature->callbacks[$slot]);
				continue;
			}
			// Flavor aliases pass values to a synchronous reader. Preserve each value before later effects.
			if ($alias && $signature->inputs[$slot] !== 'place' && !$parameter_type instanceof carrier_type_definition) {
				$input = $parameter_type;
				$stable = $i === array_key_last($operands) || ($site->stable_reads & (1 << $i));
				if ($input instanceof record_type_definition) {
					if ($conversion & value_conversion::EXTRACT) {
						$owner = $this->checked_record_payload($operand);
						$args[$slot] = $stable ? $owner : $this->stage_record($owner);
					} else $args[$slot] = $stable ? $this->record_source($operand) : $this->snapshot_record($input, $operand);
				} elseif ($type === 'string') {
					$args[$slot] = $this->reader_string($operand, $conversion, $stable);
				} else $args[$slot] = $this->word_operand($input, $operand, $conversion);
				continue;
			}
			// A later argument may rebind the owner. Select and retain before choosing the call convention.
			if ($operand->access === expression_access::scoped_element) {
				$args[$slot] = $this->assignable_place($operand, retain_shared: true);
				continue;
			}
			if ($operand instanceof ast_field_expression && $operand->call_borrow) {
				$args[$slot] = $this->collection_place($operand);
				continue;
			}
			if ($signature->projected?->shared->record?->ordinary_input($slot)) {
				$args[$slot] = $this->ordinary_input_place($parameter_type, $parameter->mode, $operand, $conversion);
				if ($parameter->mode === passing_mode::value && $last_effect !== null && $this->observable_staging_copy($parameter_type))
					$staged_records[$slot] = [$parameter_type, $args[$slot]];
				continue;
			}
			if ($target instanceof generic_call_binding) {
				$input = $target->parameter_type($slot);
				if ($this->requirements?->provides('composed-elements') && $signature->shared !== null
					&& !$target->receiver && !$signature->forwarded && $signature->inputs[$slot] === 'value'
					&& !isset($signature->shared->writes[$slot]) && $conversion === value_conversion::identity
					&& $input instanceof record_type_definition && Lowered_Declarations::nested_drop_value($input)) {
					// Acquire the parameter through the same range callback that retires a completed prefix.
					$from = $this->record_source($operand);
					$copy = $this->function->place($from->type);
					$descriptor = new lowered_descriptor(descriptor_role::element, $copy->type);
					$this->function->instructions[] = lowered_element::transfer(physical_operation::acquire, $copy, $from, $descriptor);
					$this->function->instructions[] = new lowered_cleanup_local(new lowered_descriptor_drop($descriptor), $copy);
					++$this->next_guard;
					$args[$slot] = $copy;
					continue;
				}
				if ($input instanceof callback_type_definition) {
					$args[$slot] = $this->callback_operand($operand, bound_shared: isset($signature->adapters[$slot]));
					continue;
				}
				if ($signature->forwarded && $this->function->signature->shared->whole && $signature->shared->inputs[$slot] !== -1) {
					$args[$slot] = $signature->inputs[$slot] === 'view' ? $this->reference($operand) : $this->element_acquire($operand);
					continue;
				}
				if ($signature->forwarded && generic_call_binding::collection($input)) {
					$args[$slot] = $this->reference($operand);
					continue;
				}
				if ($signature->forwarded && $signature->shared->collection === generic_collection_projection::table
					&& $input === $target->parameter_type(0)->key_type && $signature->inputs[$slot] === 'value') {
					$args[$slot] = $this->element_acquire($operand, 'd1');
					continue;
				}
				if ($input instanceof generic_parameter_type) {
					// A callee that writes an Integer parameter takes its own private copy.
					if ($this->integer_element($input)
						&& !$this->function->signature->shared->record && !$this->function->signature->shared->whole
						&& count($operands) === 1 && !$signature->shared->destinations) {
						$operand = self::moved_source($operand) ?? $operand;
					}
					$args[$slot] = $operand instanceof ast_name_expression && ($signature->inputs[$slot] === 'view' || ($this->integer_element($input) && !$signature->shared->destinations))
						? $this->reference($operand) : $this->element_acquire($operand);
					continue;
				}
				// This is the committed generic argument after callback and open-binder delivery.
				// Only a directly bound slot can require its own address or by-value snapshot.
				$plan = $target->shared_plan;
				$collection = generic_call_binding::collection($input);
				$bound_input = !$target->receiver && $plan && !$plan->record && (!$plan->whole || !$plan->shapes)
					&& ($plan->inputs[$slot] ?? -1) >= 0 && !$collection && $input->scalar_kind() !== value_kind::string;
				if ($bound_input && $signature->inputs[$slot] === 'view') {
					$optional = Element_Provider::nullable_reserved_element($input) || Element_Provider::nullable_inline_element($input);
					$args[$slot] = $optional ? $this->optional_record_operand($operand)->storage : $this->reference($operand);
					continue;
				}
				if ($signature->inputs[$slot] === 'value' && $input instanceof hash_type_definition && ($table = self::table_drop($input))) {
					$args[$slot] = $this->hash_snapshot($input, $table, $operand);
					continue;
				}
				if (($bound_input && $input instanceof native_snapshot_value) || ($signature->inputs[$slot] === 'value' && self::collection_slot($input) !== null)) {
					$args[$slot] = $this->native_snapshot($input, $operand, $conversion);
					continue;
				}
				if ($bound_input || $collection) {
					$args[$slot] = $signature->inputs[$slot] === 'value'
						? $this->physical_input($input, $operand, $conversion) : $this->collection_place($operand);
					continue;
				}
			}
			if ($signature->projected && ($binding ? $target : $target->shared_body)->parameters[$slot]->type_def() instanceof generic_parameter_type
				&& $parameter->mode === passing_mode::value && !$parameter_type instanceof native_module_value && $parameter_type?->scalar_kind() !== value_kind::string) {
				$owner = $binding?->receiver;
				if (Lowered_Declarations::collection_record($owner) && $parameter_type instanceof nullable_record_type_definition) {
					$layout = $this->optional_record_layout($parameter_type, $operand);
					if ($layout->reserved_owner !== null) {
						// The backing encodes absence. Arm cleanup before acquiring the argument.
						$optional = $this->new_optional_record($layout);
						$this->initialize_optional_record($optional, $operand, $conversion);
						$args[$slot] = $optional->storage;
					} else {
						// Private split transport owns member resources without arming payload retirement.
						$storage = $this->record_layout_slot($layout);
						$this->function->store($this->function->field($storage, 'present'), 0);
						$this->initialize_optional_record($storage, $operand, $conversion);
						$args[$slot] = $storage;
					}
				} elseif ($parameter_type instanceof record_type_definition && $owner && isset(Collection_Roles::of($owner)['List'])
					&& ($parameter_type->storage_facts() & Value_Storage::AUTHORED_DROP_MASK)) {
					$args[$slot] = $this->snapshot_record($parameter_type, $operand);
				} else $args[$slot] = $this->physical_input($parameter_type, $operand, $conversion);
				continue;
			}
			if ($parameter_type instanceof generator_type_definition) {
				$args[$slot] = $this->cursor_argument($parameter, $operand);
				continue;
			}
			if ($parameter_type instanceof nullable_record_type_definition) {
				$args[$slot] = $signature->inputs[$slot] === 'snapshot'
					? $this->optional_record_argument($parameter_type, $operand, $conversion)
					: $this->optional_record_operand($operand)->storage;
				continue;
			}
			if ($type === 'string' && ($tail === null || $slot < $tail)) {
				$args[$slot] = $this->string_argument($operand, $signature->inputs[$slot], $conversion);
				continue;
			}
			if ($target instanceof library_function && $target->parameters[$slot] instanceof record_type_definition) {
				$args[$slot] = $this->record_source($operand);
				continue;
			}
			if ($type === 'callback_view') {
				if (!$operand instanceof ast_name_expression || ($local = $operand->local_binding()) === null) Scalar_Lowering::unsupported($operand);
				$view = $this->locals[spl_object_id($local)] ?? Scalar_Lowering::unsupported($operand);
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
			if ($parameter !== null && (vector_storage_kind::tryFrom($type)?->native_slot()
				|| self::published_text_collection($parameter_type) || $parameter_type instanceof native_snapshot_value
				|| self::native_scalar_result($parameter_type))) {
				if ($parameter->mode === passing_mode::value) {
					$args[$slot] = $this->native_snapshot($parameter_type, $operand, $conversion);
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
				$args[$slot] = $parameter->mode === passing_mode::value ? $this->owned_sequence_value($parameter_type, $operand) : $this->reference($operand);
				continue;
			}
			if ($parameter !== null && ($kind = self::record_hash($parameter_type)) !== null) {
				if ($parameter->mode !== passing_mode::value) {
					$args[$slot] = $this->reference($operand);
					continue;
				}
				$args[$slot] = $this->hash_snapshot($parameter_type, $kind, $operand);
				continue;
			}
			if ($parameter !== null && ($hash = self::word_hash_storage($parameter_type)) !== null) {
				if ($parameter->mode === passing_mode::value) {
					$args[$slot] = $this->hash_snapshot($parameter_type, $hash, $operand);
				} else $args[$slot] = $this->collection_place($operand);
				continue;
			}
			if ($parameter !== null && $parameter_type instanceof boxed_type_definition) {
				$args[$slot] = $parameter->mode === passing_mode::value ? $this->boxed_input($parameter_type, $operand, $conversion) : $this->reference($operand);
				continue;
			}
			if ($signature->projected && str_starts_with($type, 'r_') && $signature->inputs[$slot] === 'value') {
				$args[$slot] = $this->function->place($type);
				$this->initialize_record_value($args[$slot], $operand, fresh: true);
				continue;
			}
			if (str_starts_with($type, 'r_') && ($signature->inputs[$slot] ?? null) === 'snapshot') {
				$record = $parameter_type ?? $operand->type_def();
				if ($last_effect !== null && $this->observable_staging_copy($record)) {
					$staged_records[$slot] = [$record, $this->snapshot_record($record, $operand)];
					continue;
				}
				$args[$slot] = $this->snapshot_record($record, $operand);
				continue;
			}
			if (($conversion & value_conversion::EXTRACT) && ($record = $parameter_type) instanceof record_type_definition
				&& ($signature->inputs[$slot] ?? null) === 'value') {
				$place = $this->record_slot($record);
				$this->initialize_record_value($place, $operand, fresh: true);
				$args[$slot] = $this->function->load($place);
				continue;
			}
			if ($parameter === null && ($signature->inputs[$slot] ?? null) === 'snapshot'
				&& ($table = self::native_integer_hash($operand->type_def())) !== null && $type === $table->value) {
				$args[$slot] = $this->hash_snapshot($operand->type_def(), $table, $operand);
				continue;
			}
			if ($type === 'vector' && ($signature->inputs[$slot] ?? null) === 'snapshot') {
				$args[$slot] = $this->function->place('vector');
				$this->initialize_vector($args[$slot], $operand);
				continue;
			}
			if ($type === 'vector_string' && ($conversion === value_conversion::identity
				|| ($signature->inputs[$slot] === 'snapshot' && self::native_extract($operand->value_type(), $operand, $conversion) && vector_storage_kind::of($operand->value_type()) === vector_storage_kind::strings))) {
				$args[$slot] = $signature->inputs[$slot] === 'snapshot' || $signature->inputs[$slot] === 'value'
					? $this->string_vector_operand($operand, true) : $this->reference($operand);
				continue;
			}
			if ($conversion === value_conversion::boxed_nullable_argument && lowered_carrier_descriptor::boxed_argument($type)
				&& $parameter_type instanceof carrier_type_definition
				&& ($boxed = $operand->type_def()) instanceof inline_box_type_definition) {
				if ($type === 'nullable_string') $args[$slot] = $this->boxed_nullable_text_argument($operand, $boxed);
				else {
					$out = $this->boxed_nullable_word_argument($operand, $boxed, $parameter_type->payload_type, $type);
					$args[$slot] = $signature->inputs[$slot] === 'view' ? $out : $this->function->load($out);
				}
				continue;
			}
			if ($conversion === value_conversion::boxed_nullable_argument && lowered_carrier_descriptor::boxed_argument($type)) {
				$recipe = $parameter_type->cpp_conversion_adapter($conversion, $operand->type_def()) ?? Scalar_Lowering::unsupported($operand);
				$box = $this->box_operand($operand);
				if ($type === 'nullable_string') $out = $this->native_value_slot($type);
				else {
					$this->carrier_layout($type);
					$out = $this->function->place($type);
				}
				$this->numeric_recipe($recipe, [new lowered_runtime_argument($box->type, $box)], $out);
				$args[$slot] = $type === 'nullable_string' || $signature->inputs[$slot] === 'view' ? $out : $this->function->load($out);
				continue;
			}
			if ($alias && $parameter_type instanceof carrier_type_definition) {
				// A single exact readonly operand has no later argument effects. Borrow its existing carrier or the one expression temporary.
				$storage = carrier_storage::of($parameter_type);
				if (count($operands) === 1 && $target->is_const_reference($slot) && $conversion === value_conversion::identity
					&& $operand->type_def() === $parameter_type && ($storage === carrier_storage::nullable_text || $storage === carrier_storage::split)) {
					$args[$slot] = $this->evaluate_carrier($operand, $storage)->place();
					continue;
				}
				// Builtin inputs are values. Materialize the converted value before later argument effects.
				$out = $type === 'nullable_string' ? $this->native_value_slot($type) : $this->function->place($type);
				$this->write_direct_carrier($out, $operand, $conversion);
				$args[$slot] = $out;
				continue;
			}
			if ($type === 'nullable_string' || (($signature->inputs[$slot] ?? null) === 'value' && lowered_layout::carrier_layout_name($type))) {
				$args[$slot] = in_array($signature->inputs[$slot], ['snapshot', 'value'], true)
					? $this->carrier_snapshot($type, $operand, $conversion) : $this->reference($operand);
				continue;
			}
			if (($callback?->inputs[$slot] ?? null) instanceof inline_box_type_definition && $conversion === value_conversion::identity
				&& $signature->inputs[$slot] === 'snapshot') {
				$args[$slot] = $this->boxed_input($callback->inputs[$slot], $operand);
				continue;
			}
			if (($signature->inputs[$slot] ?? null) === 'snapshot') {
				$native = $parameter_type;
				if ($native === null) {
					$native = $operand->type_def();
					if (!($native instanceof native_snapshot_value) || self::native_value_name($native) !== $type) Scalar_Lowering::unsupported($operand);
				}
				if ($operand instanceof ast_name_expression && $conversion === value_conversion::identity) {
					$args[$slot] = $this->opaque_slot($native, $this->reference($operand));
				} else {
					$args[$slot] = $this->native_snapshot($native, $operand, $conversion);
				}
				continue;
			}
			$required = $target instanceof generic_call_binding ? $target->parameter_type($slot) : ($parameter_type ?? ($callback->inputs[$slot] ?? null));
			$mode = $target instanceof generic_call_binding ? $target->generic_family->declaration()->parameters[$slot]->mode : ($parameter?->mode ?? $callback?->input_mode($slot));
			$integer_input = $required === null ? null : Lowered_Declarations::integer_word_storage($required);
			if ($required !== null && $slot !== $tail && $mode === passing_mode::value && (self::word_scalar($required)
				|| ($integer_input === 'u64' && $conversion === value_conversion::identity)
				|| ($required instanceof enum_type_definition && Lowered_Declarations::integer($required))
				|| ($integer_input === 'i64' && (self::word_scalar($operand->type_def())
					|| (($conversion & value_conversion::EXTRACT) && $operand->type_def() instanceof carrier_type_definition))))) {
				$args[$slot] = $this->word_operand($required, $operand, $conversion);
				continue;
			}
			if (isset(type_registry::BOXED_STORAGE[$type]) && $conversion === value_conversion::identity) {
				$args[$slot] = $this->boxed_input($operand->type_def(), $operand);
				continue;
			}
			if ($parameter !== null && self::string_hash($parameter_type) && in_array($signature->inputs[$slot], ['place', 'view'], true)) {
				$args[$slot] = $this->collection_place($operand);
				continue;
			}
			if (Lowered_Callables::capture_row($type) && $conversion === value_conversion::identity) {
				$args[$slot] = $copy = $this->opaque_slot($operand->type_def());
				$this->write_native_value($copy, $operand->type_def(), $operand, $conversion);
				continue;
			}
			if ($type === 'exception') {
				$src = $this->error_value($operand, $type, $conversion);
				if ($signature->inputs[$slot] === 'value') {
					$args[$slot] = $this->native_value_slot($type);
					$this->function->define(scalar_opcode::error_assign, [$args[$slot], $src]);
				} else $args[$slot] = $src;
				continue;
			}
			if (isset($signature->owner_payloads[$slot]) && $signature->inputs[$slot] === 'value'
				&& ($tail === null || $slot < $tail)) {
				$kind = builtin_drop::from($type);
				if (!$this->owner_argument_conversion($kind, $signature->owner_payloads[$slot], $conversion)) Scalar_Lowering::unsupported($operand);
				$args[$slot] = $this->owner_snapshot($kind, $operand, $conversion);
				continue;
			}
			if ($conversion !== value_conversion::identity) Scalar_Lowering::unsupported($operand);
			if (($site->unpacked ?? false) && $i === count($site->arguments) - 1) {
				$args[$tail] = $this->pack_snapshot($operand);
			} elseif ($tail !== null && $slot >= $tail) {
				$elements[] = $this->value($operand);
			} elseif (isset($signature->callbacks[$slot])) {
				$args[$slot] = $this->callback_operand($operand, $signature->callbacks[$slot]);
			} elseif (isset($signature->owner_payloads[$slot]) || $type === 'segment') {
				$args[$slot] = $this->reference($operand);
			} else {
				$args[$slot] = $signature->inputs[$slot] === 'value' ? $this->value($operand) : $this->reference($operand);
			}
		}
		if ($staged_records) $this->move_staged_arguments($staged_records, $args);
		if ($rule_readers !== null) $this->ordered_rule_arguments($args, $rule_readers, $target);
		if ($target instanceof library_function && ($target->parameters[1] ?? null) instanceof owned_callable_type) {
			$args[3] ??= -1;
			$args[4] ??= $this->unused_integer_output();
			$args[5] ??= 0;
		} elseif ($target instanceof library_function && Library_Regex_Callback::table_slot('runtime-regex', $target->name(), 0, true) !== null
			&& ($input = $target->parameters[0] ?? null) instanceof record_type_definition
			&& ($table = library_collection::authored($input)) !== null
			&& Library_Regex_Callback::table_identity($table->name) !== null) {
			$args[2] ??= -1;
			$args[3] ??= $this->unused_integer_output();
			$args[4] ??= 0;
		}
		if ($tail !== null && !isset($args[$tail])) $args[$tail] = $this->function->define(scalar_opcode::pack, $elements);
		$default_source = $callable instanceof lambda_type_definition ? $site->callable_binding()->initializer : $target;
		$ordered = [];
		$count = count($signature->inputs) - (int)$has_receiver - (int)($has_receiver && $target instanceof ast_function_declaration && $target->takes_receiver_control());
		for ($i = 0; $i < $count; ++$i) {
			if (isset($args[$i])) {
				$actual = $args[$i];
				// Concrete reference parameters access the original address. A wider load or store
				// would reach adjacent storage. Shared bodies already select their own descriptor.
				if ($actual instanceof scalar_place && !$signature->shared && !$signature->projected
					&& in_array($signature->inputs[$i], ['place', 'view'], true)
					&& in_array($actual->type, ['bool', ...lowered_layout::NARROW_WORDS], true)
					&& ($signature->parameter_types[$i] ?? 'i64') === 'i64') {
					throw new diagnostic($site->source(), $site->byte_start(), "Unavailable reference storage conversion from $actual->type to i64");
				}
				$ordered[] = $actual;
			} elseif ($default_source instanceof ast_lambda_expression && isset($default_source->entry_providers[$i])) {
				$parameter = $default_source->parameters[$i];
				$ordered[] = $this->element_acquire($parameter->effective_default(), target: $parameter->type_def());
			} elseif ($signature->projected?->shared->record && $target instanceof ast_function_declaration) {
				$ordered[] = $this->projected_default($target->parameters[$i], $signature->projected->shared->record, $i);
			} elseif (($default_source instanceof ast_function_declaration || $default_source instanceof ast_lambda_expression)
				&& ($default = ($parameter = $default_source->parameters[$i])->effective_default()) instanceof ast_new_expression) {
				$ordered[] = $this->shared_argument($default, $parameter->default_conversion());
			} elseif (($signature->parameter_types[$i] ?? null) === 'nullable_string' && carrier_storage::reserved_layout('nullable_string') !== null
				&& array_key_exists($i, $signature->defaults) && $signature->defaults[$i] === null) {
				$ordered[] = $this->native_value_slot('nullable_string');
			} elseif (isset(lowered_layout::OPTIONAL_COLLECTION_WORDS[$kind = $signature->parameter_types[$i] ?? '']) && array_key_exists($i, $signature->defaults) && $signature->defaults[$i] === null) {
				$ordered[] = $this->native_value_slot($kind);
			} elseif ($target instanceof ast_function_declaration && (self::native_nullable_handle_signature($target->parameters[$i]->type_def()) || self::nullable_native_vector($target->parameters[$i]->type_def()) || self::nullable_hash($target->parameters[$i]->type_def()) || $target->parameters[$i]->type_def() instanceof type_nullable_string) && array_key_exists($i, $signature->defaults) && $signature->defaults[$i] === null) {
				$ordered[] = $this->opaque_slot($target->parameters[$i]->type_def());
			} elseif (array_key_exists($i, $signature->defaults)) $ordered[] = $this->default_operand($signature, $i, $target instanceof ast_function_declaration ? $target->parameters[$i] : null);
			else Scalar_Lowering::unsupported($site);
		}
		return $ordered;
	}

	/** Supply private storage for a source call that omits its count. */
	private function unused_integer_output(): scalar_place
	{
		$slot = $this->function->place();
		$this->function->store($slot, 0);
		return $slot;
	}

	/**
	 * Normalize owned rule operands after source evaluation, using the verified archive readers.
	 * @param (scalar_place|int|string)[] $args Lowered arguments indexed by formal slot.
	 * @param library_function[] $readers Installed readers for operands that need normalization.
	 */
	private function ordered_rule_arguments(array &$args, array $readers, library_function $writer): void
	{
		$args[3] ??= -1;
		$args[4] ??= $this->unused_integer_output();
		foreach ([0, 1] as $slot) {
			$reader = $readers[$slot] ?? null;
			if ($reader === null) continue;
			$stop = -1;
			if ($slot === 1) {
				$patterns = $this->collection_prefix($args[0], $writer->parameters[0]);
				$count = $this->function->place();
				$this->function->instructions[] = new collection_leaf('count', $patterns, output: $count, buffer: $patterns->buffer);
				$stop = $this->function->load($count);
			}
			$this->declarations->layout($reader->parameters[0], $this->function, true);
			$result = $this->empty_collection_record($reader->return_type_def());
			// The callback writer validates capture flags before its own limit.
			$limit = ($writer->parameters[1] ?? null) instanceof owned_callable_type ? -1 : $args[3];
			$this->function->define(scalar_opcode::call, [$args[$slot], $limit, $stop], Scalar_Lowering::library_signature($reader), $result);
			$args[$slot] = $result;
		}
	}

	/** Check that the native handle representation can implement the prepared argument conversion. */
	private function owner_argument_conversion(builtin_drop $kind, string $payload, int $conversion /** uint16 */): bool
	{
		$ordinary = self::owner_slot_conversion($kind, $conversion);
		if ($kind !== builtin_drop::shared) return $ordinary;
		if ($ordinary && !in_array($conversion, [value_conversion::owner_view, value_conversion::require_owner_view], true)) return true;
		// Native base and interface projections require a published layout at the call boundary.
		return ($ordinary || in_array($conversion, [value_conversion::intersection_base, value_conversion::intersection_capability,
			value_conversion::guarded_intersection], true))
			&& ($payload === Stringable_Contract::NAME
				|| isset($this->declarations->required_layouts['r_' . Lowered_Declarations::symbol($payload)]));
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
		if ($parameter !== null && $parameter->type_def() instanceof boxed_type_definition
			&& $parameter->default_conversion() === value_conversion::box_scalar
			&& ($default = $parameter->effective_default()) !== null) {
			return $this->boxed_input($parameter->type_def(), $default, value_conversion::box_scalar);
		}
		$default = $parameter?->effective_default();
		if ($default instanceof ast_collection_literal && $default->record_call !== null) {
			return $this->snapshot_record($parameter->type_def(), $default);
		}
		if ($default instanceof ast_collection_expression && (!$default->elements || vector_storage_kind::of($parameter->type_def()) === vector_storage_kind::integers)) {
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
		if ($value === null && $signature->inputs[$slot] === 'value' && isset($signature->owner_payloads[$slot])) {
			$kind = builtin_drop::from($signature->parameter_types[$slot]);
			$place = $this->function->place($kind->value);
			$this->function->instructions[] = new lowered_owner_write($place, owner_opcode::empty, null, null, true);
			$this->function->instructions[] = new lowered_cleanup_local($kind, $place);
			++$this->next_guard;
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
	private function callback_operand(ast_expression $operand, ?scalar_signature $contract = null, bool $bound_shared = false): scalar_place
	{
		if ($contract?->synchronous_named_callback && $operand->type_def() instanceof callback_type_definition) {
			$this->register_callback_layouts($operand->type_def());
		}
		if ($operand instanceof ast_callable_reference) {
			$target = $this->signatures[spl_object_id($operand->implementation())] ?? Scalar_Lowering::unsupported($operand);
			$this->function->signatures[$target->name] = $target;
			return new scalar_place($target->name, 'function');
		} elseif ($operand instanceof ast_lambda_expression || $operand->type_def() instanceof lambda_type_definition && $operand instanceof ast_name_expression) {
			$type = $operand->type_def();
			$signature = $type->signature;
			$typed_target = $contract?->synchronous_named_callback && $this->requirements?->provides(Lowered_Callables::SYNCHRONOUS_CALLBACK);
			$word_target = $typed_target && !$type->has_capture
				&& !$type->has_defaults && !$type->borrows_receiver && $signature->result->signed_word_scalar()
				&& count($signature->inputs) === 1 && $signature->inputs[0]->signed_word_scalar() && $signature->input_mode(0) === passing_mode::value
				&& $signature->reference_origin === null && $signature->variadic_slot === null;
			if ($typed_target && !$word_target && !$signature->matches(callback_type_definition::byte_predicate())) {
				throw new diagnostic($operand->source(), $operand->byte_start(), 'Runtime 2 typed callbacks require a named synchronous target');
			}
			$closure = $operand instanceof ast_lambda_expression ? $this->closure($operand,
				bound_pointer_callback: $bound_shared || $word_target)
				: $this->locals[spl_object_id($operand->local_binding())];
			if (!$closure instanceof lowered_closure || $closure->captures) Scalar_Lowering::unsupported($operand);
			return new scalar_place($closure->entry->name, 'function');
		} elseif ($operand instanceof ast_name_expression && $operand->type_def() instanceof callback_type_definition) {
			return $this->reference($operand);
		} else Scalar_Lowering::unsupported($operand);
	}
}
