<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Storage for an optional value. The payload is live only while present is set. */
final class lowered_optional_record
{
	public private(set) scalar_place $storage;
	public private(set) scalar_place $payload;
	public private(set) scalar_place $present;
	public private(set) ?lowered_cleanup_local $cleanup;
	public private(set) ?scalar_place $error;

	public function __construct(scalar_place $storage, scalar_place $payload, scalar_place $present,
		?lowered_cleanup_local $cleanup, ?scalar_place $error = null)
	{
		$this->storage = $storage;
		$this->payload = $payload;
		$this->present = $present;
		$this->cleanup = $cleanup;
		$this->error = $error;
	}
}

/** Lower optional values using the existing record copy and cleanup operations. */
trait Lowered_Optional_Records
{
	private ?lowered_layout $optional_record_result = null;
	/** @var array<int,lowered_optional_record> Local optional storage by prepared declaration identity. */
	private array $optional_records = [];

	private static function inline_record_carrier(type_definition $type): bool
	{
		return $type instanceof nullable_record_type_definition
			|| ($type instanceof record_result_type_definition && $type->payload_type instanceof record_type_definition);
	}

	/** A local and a caller-owned result use exactly the same representation. */
	private function optional_record_local(ast_local_declaration $local): void
	{
		$slot = $this->optional_records[spl_object_id($local)] = $this->optional_record_storage($local->type_def(), $local);
		$this->initialize_optional_record($slot, $local->initializer, $local->initialization());
	}

	/** Give a direct call the fresh slot, or initialize it with the prepared conversion. */
	private function initialize_optional_record(lowered_optional_record $slot, ast_expression $source, int $conversion /** uint16 */): void
	{
		if ($source instanceof ast_call_expression && self::inline_record_carrier($source->type_def())
			&& $conversion === value_conversion::identity) {
			$this->scoped(fn() => $this->call_optional_record($source, $slot->storage));
		} elseif ($conversion !== value_conversion::empty_carrier || !$source instanceof ast_keyword_expression) {
			$this->write_optional_record($slot, $source, $conversion);
		}
	}

	/** Resolve the concrete payload in both defining and calling units. */
	private function optional_record_layout(nullable_record_type_definition|record_result_type_definition $optional, ast_node $site): lowered_layout
	{
		if ($this->function->signature->async) Scalar_Lowering::unsupported($site);
		$this->declarations->layout($optional->payload_type, $this->function, true);
		$layout = $this->declarations->collect_optional_record_layout($optional, $this->function->layouts, $site);
		if (($drop = $this->declarations->destructors[$optional->payload_type->name] ?? null) !== null) {
			$this->function->destructors[$drop->record] = $drop;
		}
		return $layout;
	}

	/** Initialize storage and arm cleanup before a callee can publish a result. */
	private function optional_record_storage(nullable_record_type_definition|record_result_type_definition $type, ast_node $site): lowered_optional_record
	{
		return $this->new_optional_record($this->optional_record_layout($type, $site));
	}

	private function new_optional_record(lowered_layout $layout): lowered_optional_record
	{
		$slot = $this->optional_record_parts($this->record_layout_slot($layout));
		$this->arm_optional_record($slot);
		return $slot;
	}

	/** Activate the presence guard after initializing the backing members. */
	private function arm_optional_record(lowered_optional_record $slot): void
	{
		$this->function->store($slot->present, 0);
		if ($slot->cleanup !== null) {
			$this->function->instructions[] = $slot->cleanup;
			++$this->next_guard;
		}
	}

	/** Resolve the presence flag and authored reset operation for any initialized storage. */
	private function optional_record_parts(scalar_place $storage): lowered_optional_record
	{
		$present = $this->function->field($storage, 'present');
		$payload = $this->function->field($storage, 'payload');
		$source = $this->function->layouts[$storage->type]->optional_payload;
		$drop = $this->declarations->destructors[$source] ?? null;
		$cleanup = null;
		if ($drop !== null) {
			$this->function->destructors[$drop->record] = $drop;
			$cleanup = new lowered_cleanup_local($drop, $payload, present: $present);
		}
		$error = isset($this->function->layouts[$storage->type]->fields['error']) ? $this->function->field($storage, 'error') : null;
		return new lowered_optional_record($storage, $payload, $present, $cleanup, $error);
	}

	/** Bind the private caller snapshot. Explicit writes can reset it, but scope exit belongs to the caller. */
	private function bind_optional_record_parameter(ast_parameter_declaration $parameter, int $index /** uint32 */): void
	{
		$type = $parameter->type_def();
		$layout = $this->optional_record_layout($type, $parameter);
		$storage = new scalar_place("p$index", $layout->name);
		$this->optional_records[spl_object_id($parameter)] = $this->optional_record_parts($storage);
	}

	/** Finish the snapshot at the written argument position, before the next operand can change its source. */
	private function optional_record_argument(nullable_record_type_definition $type, ast_expression $source, int $conversion /** uint16 */): scalar_place
	{
		$slot = $this->optional_record_storage($type, $source);
		$this->initialize_optional_record($slot, $source, $conversion);
		return $slot->storage;
	}

	private function optional_record_binding(ast_local_binding $local): lowered_optional_record
	{
		return $this->optional_records[spl_object_id($local)] ?? Scalar_Lowering::unsupported($local);
	}

	/** Reuse an existing destination, or own one output for this traversal. */
	private function optional_iteration_slot(ast_foreach_statement $s, nullable_record_type_definition $type): lowered_optional_record
	{
		$slot = $s->destination === $s->value
			? $this->optional_record_storage($type, $s)
			: $this->optional_record_binding($s->destination);
		$this->optional_records[spl_object_id($s->value)] = $slot;
		return $slot;
	}

	/** Borrow a local or give a direct call an initialized result slot in the current scope. */
	private function optional_record_operand(ast_expression $source): lowered_optional_record
	{
		if ($source instanceof ast_index_expression && $source->type_def() instanceof nullable_record_type_definition) {
			$type = $source->receiver->type_def();
			if ($type instanceof vector_type_definition) return $this->optional_record_parts($this->sequence_source($source));
			if ($type instanceof hash_type_definition) {
				$result = $this->optional_record_storage($source->type_def(), $source);
				$this->hash_read_into($source, $result->storage);
				return $result;
			}
		}
		if ($source instanceof ast_call_expression && self::inline_record_carrier($source->type_def())) {
			$result = $this->optional_record_storage($source->type_def(), $source);
			$this->call_optional_record($source, $result->storage);
			return $result;
		}
		if (($source instanceof ast_ternary_expression || $source instanceof ast_match_expression)
			&& $source->type_def() instanceof record_result_type_definition) {
			$result = $this->optional_record_storage($source->type_def(), $source);
			$this->write_optional_record($result, $source, value_conversion::identity);
			return $result;
		}
		if ($source instanceof ast_field_expression) return $this->optional_record_parts($this->reference($source));
		if (!$source instanceof ast_name_expression || $source->local_binding() === null) {
			Scalar_Lowering::unsupported($source);
		}
		return $this->optional_record_binding($source->local_binding());
	}

	/** Use the direct function contract for a caller-owned optional result. */
	private function call_optional_record(ast_call_expression $source, scalar_place $result): void
	{
		if (!$source->has_direct_signature() || !$source->implementation() instanceof ast_function_declaration) {
			Scalar_Lowering::unsupported($source);
		}
		$this->call($source, $result);
	}

	/** Save the return value before leaving its lexical scope. */
	private function return_optional_record(ast_return_statement $statement): void
	{
		if (($frame = end($this->finalizers)) !== false) {
			$this->initialize_optional_record($this->optional_record_parts($frame->saved), $statement->value, $statement->conversion());
			return;
		}
		if ($statement->conversion() === value_conversion::empty_carrier && $statement->value instanceof ast_keyword_expression) return;
		$result = new scalar_place('result', $this->optional_record_result->name);
		if ($statement->value instanceof ast_call_expression && $statement->conversion() === value_conversion::identity) {
			$this->call_optional_record($statement->value, $result);
			return;
		}
		$payload = $this->function->field($result, 'payload');
		$present = $this->function->field($result, 'present');
		$error = isset($this->optional_record_result->fields['error']) ? $this->function->field($result, 'error') : null;
		$this->write_optional_record(new lowered_optional_record($result, $payload, $present, null, $error),
			$statement->value, $statement->conversion());
	}

	/** Transfer the saved value into an empty slot after successful finalization. */
	private function resume_optional_record(scalar_place $saved): void
	{
		$outer = end($this->finalizers);
		$result = $outer ? $outer->saved : new scalar_place('result', $this->optional_record_result->name);
		$from = $this->optional_record_parts($saved);
		$target = $this->optional_record_parts($result);
		if ($target->error !== null) $this->function->define(scalar_opcode::error_assign, [$target->error, $from->error]);
		$transfer = $this->label('optional_return_present');
		$done = $this->label('optional_return_ready');
		$this->function->instructions[] = new lowered_branch('ne', $this->function->load($from->present), 0, $transfer, $done);
		$this->function->instructions[] = $transfer;
		$this->scoped(function () use ($from, $target) {
			$this->copy_record($target->payload, $from->payload, move_strings: true);
			$this->function->store($target->present, 1);
			$this->function->store($from->present, 0);
		});
		$this->function->instructions[] = $done;
	}

	/** Clear an old value after evaluating its replacement, or handle assignment of null. */
	private function retire_optional_record(lowered_optional_record $slot): void
	{
		if ($slot->cleanup === null) $this->function->store($slot->present, 0);
		else $this->function->instructions[] = new lowered_optional_record_reset($slot->cleanup);
	}

	/** Reset releases owned string buffers without allocating a new payload. */
	private function reset_optional_record(lowered_optional_record $slot): void
	{
		$this->retire_optional_record($slot);
		foreach ($this->function->layouts[$slot->payload->type]->fields as $field => $kind) {
			if ($kind !== 'string') continue;
			$empty = $this->string_literal_slot('');
			$member = $this->function->field($slot->payload, $field);
			$this->function->instructions[] = new lowered_string_transfer(string_transfer::move, $member, $empty);
		}
	}

	/** Stage all potentially throwing work before retiring the destination. */
	private function write_optional_record(lowered_optional_record $slot, ast_expression $source, int $conversion /** uint16 */): void
	{
		$this->scoped(function () use ($slot, $source, $conversion) {
			if ($source instanceof ast_throw_expression) {
				$this->write_selected_value($slot->storage, $source);
				return;
			}
			if ($slot->error !== null && $conversion === value_conversion::identity
				&& ($source instanceof ast_ternary_expression || $source instanceof ast_match_expression)) {
				if ($source instanceof ast_ternary_expression && $source->when_true === null) {
					$this->write_inline_record_elvis($slot, $source);
				} else {
					$this->write_conditional($source, fn(ast_expression $arm, int $convert) => $this->write_optional_record($slot, $arm, $convert));
				}
				return;
			}
			if ($slot->error !== null && self::error_type($source->type_def()) === 'exception') {
				$error = $this->error_value($source, 'exception');
				$this->require_record_result_error($error);
				$this->reset_optional_record($slot);
				$this->function->define(scalar_opcode::error_assign, [$slot->error, $error]);
				return;
			}
			if ($conversion === value_conversion::empty_carrier) {
				$this->value($source);
				$this->reset_optional_record($slot);
				return;
			}
			if ($conversion === (value_conversion::WRAP | value_conversion::identity)) {
				$stage = $this->record_layout_slot($this->function->layouts[$slot->payload->type]);
				$this->initialize_record_value($stage, $source);
				$this->publish_optional_record($slot, $stage);
				return;
			}
			if ($conversion !== value_conversion::identity) Scalar_Lowering::unsupported($source);
			$from = $this->optional_record_operand($source);
			$this->copy_optional_record($slot, $from, $source instanceof ast_call_expression);
		});
	}

	/** Successful inline records are truthy, so a present left arm already selects its payload. */
	private function write_inline_record_elvis(lowered_optional_record $target, ast_ternary_expression $site): void
	{
		$source = $this->optional_record_operand($site->condition);
		$this->begin_flow();
		$keep = $this->label('present');
		$fallback = $this->label('absent');
		$done = $this->label('selected');
		$this->function->instructions[] = new lowered_branch('ne', $this->function->load($source->present), 0, $keep, $fallback);
		$this->function->instructions[] = $keep;
		if ($source !== $target) {
			$this->scoped(function () use ($target, $source) {
				$stage = $this->record_layout_slot($this->function->layouts[$source->payload->type]);
				$this->copy_record($stage, $source->payload);
				$this->publish_optional_record($target, $stage);
			});
		}
		$this->jump($done);
		$this->function->instructions[] = $fallback;
		$this->write_optional_record($target, $site->when_false, $site->false_conversion);
		$this->function->instructions[] = $done;
	}

	/** Validate the failure before replacing the destination's selected state. */
	private function require_record_result_error(scalar_place $error): void
	{
		$type = type_registry::exception();
		$recipe = new cpp_inline_adapter('require_record_result_error',
			[new cpp_adapter_parameter($type, 'error', cpp_adapter_mode::const_reference)], type_void::instance(),
			'if (!error.has_error()) throw std::invalid_argument("result_requires_real_error");', false,
			headers: ['stdexcept', ...$type->cpp_headers()]);
		$this->function->instructions[] = new lowered_runtime_call($recipe->pattern, $recipe->headers[0],
			[new lowered_runtime_argument('exception', $error)], null, adapter: new lowered_native_adapter($recipe));
	}

	/** Copy the live payload before retiring the target, or consume an already staged value. */
	private function copy_optional_record(lowered_optional_record $slot, lowered_optional_record $from, bool $consume = false, bool $assign_payload = false): void
	{
		if ($from === $slot) return;
		$this->begin_flow();
		$copy = $this->label('optional_present');
		$reset = $this->label('optional_absent');
		$done = $this->label('optional_copied');
		$this->function->instructions[] = new lowered_branch('ne', $this->function->load($from->present), 0, $copy, $reset);
		$this->function->instructions[] = $copy;
		$this->scoped(function () use ($slot, $from, $consume, $assign_payload) {
			if ($consume) {
				$this->publish_optional_record($slot, $from->payload);
				$this->function->store($from->present, 0);
				return;
			}
			$stage = $this->record_layout_slot($this->function->layouts[$slot->payload->type]);
			$this->copy_record($stage, $from->payload);
			$this->publish_optional_record($slot, $stage, $assign_payload);
		});
		$this->jump($done);
		$this->function->instructions[] = $reset;
		$this->scoped(function () use ($slot, $from) {
			$this->reset_optional_record($slot);
			if ($slot->error !== null) $this->function->define(scalar_opcode::error_assign, [$slot->error, $from->error]);
		});
		$this->function->instructions[] = $done;
	}

	/** Commit using nonthrowing scalar copies and string moves. Staging owns no authored cleanup. */
	private function publish_optional_record(lowered_optional_record $slot, scalar_place $stage, bool $assign_payload = false): void
	{
		if (!$assign_payload) $this->retire_optional_record($slot);
		$this->copy_record($slot->payload, $stage, move_strings: true);
		if ($slot->error !== null) $this->function->define(scalar_opcode::error_assign, [$slot->error, $this->native_value_slot('exception')]);
		$this->function->store($slot->present, 1);
	}

	/** Extract a copy, or construct only the selected fallback for a local coalescing expression. */
	private function initialize_from_optional_record(scalar_place $target, ast_expression $source): bool
	{
		if (self::inline_record_carrier($source->type_def())) {
			$this->scoped(function () use ($target, $source) {
				$this->copy_record($target, $this->checked_record_payload($source));
			});
			return true;
		}
		if (!$source instanceof ast_binary_expression || $source->operator !== binary_operator::coalesce
			|| !$source->left->type_def() instanceof nullable_record_type_definition) return false;
		$this->scoped(fn() => $this->coalesce_optional_record($target, $source));
		return true;
	}

	/** Check presence while keeping the selected payload alive for the current use. */
	private function checked_record_payload(ast_expression $source): scalar_place
	{
		$slot = $this->optional_record_operand($source);
		$this->function->define(scalar_opcode::carrier_checked, [$this->function->load($slot->present), 0]);
		return $slot->payload;
	}

	/** Complete the checked copy before replacing any field of an existing destination. */
	private function assign_checked_record(scalar_place $target, ast_expression $source): void
	{
		$selected = $this->checked_record_payload($source);
		$stage = $this->record_layout_slot($this->function->layouts[$selected->type]);
		$this->copy_record($stage, $selected);
		$this->copy_record($target, $stage, move_strings: true);
	}

	/** Publish a copied record only on success and preserve the stored Exception handle. */
	private function take_record_result(ast_take_expression $take): string
	{
		$type = $take->input->type_def();
		$slots = [];
		foreach ($take->slots as $binding) {
			$slot = $this->aliases[$binding->declaration_key()] ?? $this->locals[spl_object_id($binding)] ?? null;
			if (!$slot instanceof scalar_place) Scalar_Lowering::unsupported($take);
			$slots[] = $slot;
		}
		$this->begin_flow();
		$status = $this->function->place();
		$this->scoped(function () use ($take, $type, $slots, $status) {
			$source = $this->optional_record_operand($take->input);
			$present = $this->function->load($source->present);
			$this->function->store($status, $present);
			$copy = $this->label('take_record');
			$done = $this->label('take_status');
			$this->function->instructions[] = new lowered_branch('ne', $present, 0, $copy, $done);
			$this->function->instructions[] = $copy;
			$this->scoped(function () use ($type, $slots, $source) {
				$stage = $this->record_slot($type->payload_type);
				$this->copy_record($stage, $source->payload);
				$this->copy_record($slots[0], $stage, move_strings: true);
			});
			$this->jump($done);
			$this->function->instructions[] = $done;
			if (isset($slots[1]) && $slots[1]->type === 'exception') {
				$this->function->define(scalar_opcode::error_assign, [$slots[1], $source->error]);
			}
			$last = end($slots);
			if (count($slots) > 1 && $last->type === 'i64') $this->function->store($last, $present);
		});
		return $this->function->load($status);
	}

	/** Keep a returned temporary alive through extraction, then release it at the expression boundary. */
	private function coalesce_optional_record(scalar_place $target, ast_binary_expression $source): void
	{
		$slot = $this->optional_record_operand($source->left);
		$this->begin_flow();
		$present = $this->label('optional_extract');
		$absent = $this->label('optional_fallback');
		$done = $this->label('optional_selected');
		$this->function->instructions[] = new lowered_branch('ne', $this->function->load($slot->present), 0, $present, $absent);
		$this->function->instructions[] = $present;
		$this->scoped(fn() => $this->copy_record($target, $slot->payload));
		$this->jump($done);
		$this->function->instructions[] = $absent;
		$this->scoped(fn() => $this->initialize_record_value($target, $source->right));
		$this->function->instructions[] = $done;
	}
}
