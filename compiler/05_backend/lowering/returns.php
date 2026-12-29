<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Select the result storage and transfer for a prepared return value. */
trait Lowered_Returns
{
	/** A private local published immediately before this final return cannot be observed again. */
	private function returned_sequence_field(ast_return_statement $statement): ?string
	{
		$body = $statement->parent;
		if (!$body instanceof ast_function_body || ($body->statements[array_key_last($body->statements)] ?? null) !== $statement) return null;
		$write = $body->statements[count($body->statements) - 2] ?? null;
		if (!$write instanceof ast_field_assignment || !$write->transfer
			|| !$write->value->local_binding() instanceof ast_local_declaration
			|| !$statement->value instanceof ast_name_expression
			|| !$write->target->receiver->refers_to($statement->value->local_binding())) return null;
		$layout = $this->function->layouts[$this->function->signature->output];
		$field = $write->target->field;
		if ($layout->subobject_drops || $statement->value->type_def()->declaration->method('__destruct') !== null) return null;
		return isset($layout->sequence_elements[$field]) ? $field : null;
	}

	/** Arrow expressions and explicit returns use the same prepared value transfer. */
	private function return_direct_carrier(string $layout, ast_expression $source, int $conversion /** uint16 */): void
	{
		$value = $this->carrier_snapshot($layout, $source, $conversion);
		$this->function->return_value = $value;
		$this->function->return_kind = $value instanceof scalar_place ? scalar_return::result : scalar_return::integer;
	}

	/** Select the return slot and transfer the result through active cleanup scopes. */
	private function return_value(ast_return_statement $statement): void
	{
		if ($this->function->signature->output === 'element') {
			if (isset($this->function->signature->shared?->record->providers['init'])) {
				$out = new scalar_place('out', 'element');
				$value = $statement->value;
				if ($frame = end($this->finalizers)) {
					// The finalizer can still observe the original local or cancel this return.
					$source = $value instanceof ast_collection_expression
						? $this->fresh_owner($value->type_def(), $value) : $this->element_acquire($value);
					$this->function->instructions[] = new lowered_owner_construct($frame->saved, $source, $value->type_def());
				} elseif ($value instanceof ast_call_expression || ($value instanceof ast_name_expression && $value->local_binding() instanceof ast_parameter_declaration)) {
					$this->construct_leaf($out, $value);
				} else {
					$source = $value instanceof ast_collection_expression
						? $this->fresh_owner($value->type_def(), $value) : $this->locals[spl_object_id($value->local_binding())];
					$move = new lowered_owner_construct($out, $source, $value->type_def(), terminal: true);
					$this->function->instructions[] = $move;
					if ($move->width !== null) {
						// The output now owns the headers. Earlier failure edges still own the local.
						$this->function->return_kind = scalar_return::record_transfer_out;
						$this->function->return_value = $source;
						return;
					}
				}
			} elseif ($this->function->signature->shared?->record && $statement->value?->type_def() instanceof record_type_definition) {
				$this->deliver_fields($statement->value, $this->field_places['out']);
			} elseif ($statement->value && $this->function->signature->shared?->optional) {
				$present = !$statement->value->type_def() instanceof type_null;
				$this->function->instructions[] = new collection_word_result($present ? $this->value($statement->value) : 0, $present);
			} elseif ($statement->value && $this->function->signature->shared?->fixed_result) {
				$this->function->instructions[] = new collection_word_result($this->value($statement->value));
			} elseif ($statement->value && (!$this->result_local || !$statement->value instanceof ast_name_expression
				|| !$statement->value->refers_to($this->result_local))) {
				$target = $this->binders[$this->function->signature->shared->result] ?? null;
				$source = $statement->value;
				if ($this->integer_element && $source->type_def() instanceof generic_parameter_type
					&& $source->type_def()->promises(Generic_Capabilities::INTEGER)) {
					// Preparation consumed the binding. The Integer descriptor supplies the trivial byte transfer.
					$source = self::moved_source($source) ?? $source;
				}
				$this->element_construct(new scalar_place('out', 'element'), $source, $target);
			}
			$this->function->return_kind = scalar_return::absent;
			return;
		}
		if ($this->function->signature->output === 'cursor_frame') {
			$move = $statement->value;
			if (!$move instanceof ast_ownership_expression || $move->operation !== 'move') Scalar_Lowering::unsupported($statement);
			$result = new scalar_place('result', 'cursor_frame');
			$result->bind_cursor($this->function->signature->cursor_output);
			$this->function->instructions[] = new lowered_cursor_move($result, $this->reference($move->operand));
			$this->function->return_kind = scalar_return::absent;
			return;
		}
		if ($this->optional_record_result !== null) {
			$this->return_optional_record($statement);
			$this->function->return_kind = scalar_return::absent;
			return;
		}
		if ($this->function->signature->void && $statement->value instanceof ast_call_expression) {
			$this->scoped_call_statement($statement->value);
			$this->function->return_kind = scalar_return::absent;
			return;
		}
		if ($this->function->signature->record_result) {
			$frame = $this->function->signature->async ? end($this->finalizers) : false;
			$result = $frame ? $frame->saved : new scalar_place('result', $this->function->signature->output);
			$field = $this->returned_sequence_field($statement);
			// A final return of a local collection transfers its headers to the caller.
			$body = $statement->parent;
			if (Lowered_Declarations::collection_record($statement->value->type_def()) && $body instanceof ast_function_body
				&& !$frame && named_record_return($body, true) !== null && $body->statements[array_key_last($body->statements)] === $statement) {
				$this->copy_record($result, $this->reference($statement->value), transfer_members: true, fresh: true);
			} elseif ($field === null) $this->initialize_record_value($result, $statement->value);
			else $this->copy_record($result, $this->reference($statement->value), move_sequence: $field);
			if ($statement === $this->transfer_return) {
				$this->function->return_kind = scalar_return::record_transfer_out;
				$this->function->return_value = $this->reference($statement->value);
			} else $this->function->return_kind = scalar_return::absent;
			return;
		}
		if ($statement === $this->transfer_return) {
			$this->function->return_kind = scalar_return::record_transfer;
			$this->function->return_value = $this->reference($statement->value);
			return;
		}
		if ($statement->value->type_def() instanceof aggregate_result_type_definition && !$this->function->signature->boxed_result()
			&& $statement->conversion() === (value_conversion::EXTRACT | value_conversion::identity)) {
			$this->function->return_value = $this->function->load($this->checked_record_payload($statement->value));
			$this->function->return_kind = scalar_return::integer;
			return;
		}
		if ($this->word_result !== null && (!Lowered_Declarations::signed_word_integer($this->word_result)
			|| Lowered_Declarations::subword_integer($this->word_result) || self::word_scalar($statement->value->type_def())
			|| ($statement->conversion() & value_conversion::EXTRACT) || $statement->conversion() === value_conversion::unbox_typed)) {
			$this->function->return_value = $this->word_operand($this->word_result, $statement->value, $statement->conversion());
			$this->function->return_kind = scalar_return::integer;
			return;
		}
		if ($this->function->signature->return_origin !== null) {
			$this->function->return_value = $this->reference($statement->value);
			$this->function->return_kind = scalar_return::reference;
			return;
		}
		if (in_array($this->function->signature->output, ['optional_sequence', 'optional_owner_hash'], true)) {
			$this->function->return_value = $this->optional_operand($statement->value, $this->function->signature->output, $statement->conversion());
			$this->function->return_kind = scalar_return::result;
			return;
		}
		if ($this->native_return_storage !== null) {
			$this->function->return_value = $this->native_snapshot($this->native_return_storage, $statement->value, $statement->conversion());
			$this->function->return_kind = scalar_return::result;
			return;
		}
		if (lowered_layout::direct_carrier($layout = $this->function->signature->output)) {
			$this->return_direct_carrier($layout, $statement->value, $statement->conversion());
			return;
		}
		if (lowered_word_result::tryFrom($this->function->signature->output) !== null
			|| in_array($this->function->signature->output, ['result_string', 'result_mixed', 'result_dynamic', 'exception'], true)) {
			$value = $this->error_value($statement->value, $this->function->signature->output, $statement->conversion(),
				snapshot: $this->function->signature->root_exception_result || in_array($this->function->signature->output, ['result_mixed', 'result_dynamic'], true));
			if ($this->finalizers && $statement->value instanceof ast_name_expression
				&& (($value->type === 'result_string' && $this->authored_text_result())
					|| $this->authored_word_result($value->type))) {
				$snapshot = $this->native_value_slot($value->type);
				$this->function->define(scalar_opcode::error_assign, [$snapshot, $value]);
				$value = $snapshot;
			}
			$this->function->return_value = $value;
			$this->function->return_kind = scalar_return::result;
			return;
		}
		if ($this->function->signature->owner_result()) {
			$this->function->return_value = $this->owner_snapshot(builtin_drop::from($this->function->signature->output),
				$statement->value, $statement->conversion());
			$this->function->return_kind = scalar_return::owner;
			return;
		}
		if ($this->function->signature->output === builtin_drop::hash_callable->value
			&& ($statement->conversion() & value_conversion::EXTRACT) && self::owner_optional($statement->value->type_def()) === 'optional_owner_hash') {
			$slot = $this->function->place(builtin_drop::hash_callable->value);
			$this->initialize_hash($slot, builtin_drop::hash_callable, $statement->value);
			$this->function->return_value = $slot;
			$this->function->return_kind = scalar_return::result;
			return;
		}

		if ($this->function->signature->output === 'hash_string'
			&& ($statement->conversion() & value_conversion::EXTRACT) && self::nullable_hash($statement->value->type_def())) {
			$slot = $this->function->place('hash_string');
			$this->initialize_hash($slot, builtin_drop::hash_string, $statement->value);
			$this->function->return_value = $slot;
			$this->function->return_kind = scalar_return::result;
			return;
		}

		if (self::string_hash($statement->value->type_def()) && in_array($this->function->signature->output, ['hash_string_int64', 'hash_string_string'], true)) {
			$type = $statement->value->type_def();
			$value = $this->opaque_slot($type);
			$this->write_native_value($value, $type, $statement->value, $statement->conversion());
			$this->function->return_value = $value;
			$this->function->return_kind = scalar_return::result;
			return;
		}
		if ($this->function->signature->record_table !== null && !$this->function->signature->async
			&& !$this->finalizers && $statement->value instanceof ast_name_expression
			&& $statement->value->local_binding() !== null) {
			$this->function->return_value = $this->reference($statement->value);
			$this->function->return_kind = scalar_return::result;
			return;
		}
		if (($hash = self::word_hash_storage($statement->value->type_def()) ?? self::application_hash_result($statement->value->type_def()) ?? lowered_weak_hash::from_type($statement->value->type_def())?->drop() ?? self::record_hash($statement->value->type_def())) !== null && ($hash->value === $this->function->signature->output || $this->function->signature->record_table !== null)) {
			$value = $this->hash_slot($statement->value->type_def(), $hash);
			$this->initialize_hash($value, $hash, $statement->value);
			$this->function->return_value = $value;
			$this->function->return_kind = scalar_return::result;
			return;
		}
		if (($element = $this->function->signature->sequence_element) !== null) {
			$source = $statement->value;
			$type = $source->type_def();
			if ($type instanceof buffer_type_definition && (self::moved_source($source) || self::fresh_sequence($type, $source))) {
				// Value parameters are represented by references in C++. Give them a real local
				// before returning so both backends transfer the acquired owner.
				$moved = self::moved_source($source);
				$local = $moved instanceof ast_name_expression && $moved->local_binding() instanceof ast_local_declaration;
				$this->function->return_value = $this->owned_sequence_value($type, $source, immediate: $local);
				$this->function->return_kind = scalar_return::sequence_transfer;
				return;
			}
			if (($statement->conversion() & value_conversion::EXTRACT) && self::owner_optional($type) === 'optional_sequence') {
				$slot = $this->sequence_snapshot($type->payload_type, $source);
			} else $slot = $source instanceof ast_collection_expression
				? $this->sequence_snapshot($type, $source) : $this->sequence_source($source);
			$this->function->return_value = $slot;
			// A top-level return of owned storage can transfer it before the local cleanup runs.
			$local = $source instanceof ast_name_expression ? $source->local_binding() : null;
			$owned = $local instanceof ast_local_declaration && ($this->locals[spl_object_id($local)] ?? null) === $slot
				&& in_array($slot, $this->function->places, true);
			$this->function->return_kind = $statement->parent instanceof ast_function_body && $owned
				&& ($slot->buffer !== null || ($this->function->layouts[$element] ?? null)?->stored_value !== null)
				? scalar_return::sequence_transfer : scalar_return::result;
			return;
		}
		if (in_array($this->function->signature->output, ['vector', 'vector_string'], true)) {
			if ($this->function->signature->output === 'vector_string' && $statement->value->type_def() instanceof type_result_vector_string) {
				$source = $this->string_vector_slot();
				$this->write_string_vector($source, $statement->value, $statement->conversion());
			} elseif ($this->function->signature->output === 'vector_string') $source = $this->string_vector_operand($statement->value, false);
			elseif ($statement->value instanceof ast_name_expression && $statement->value->type_def() === type_vector_int64::instance()
				&& ($slot = $this->pack($statement->value)) instanceof scalar_place) $source = $slot;
			else {
				$source = $this->function->place('vector');
				$this->initialize_vector($source, $statement->value);
			}
			$this->function->return_value = $source;
			$this->function->return_kind = scalar_return::result;
			return;
		}
		if ($this->function->signature->boxed_result()) {
			$type = type_registry::resolve($this->function->signature->output);
			$this->function->return_value = $statement->value->type_def() === $type
				? $this->box_operand($statement->value) : $this->boxed_input($type, $statement->value, $statement->conversion());
			$this->function->return_kind = scalar_return::result;
			return;
		}
		if ($this->function->signature->string_result()) {
			$source = $statement->value;
			$conversion = $statement->conversion();
			$direct = !$this->finalizers && !$this->function->signature->async;
			if ($direct && $conversion === value_conversion::identity && ($moved = self::moved_source($source)) !== null) {
				$this->function->return_value = $this->reference($moved);
				$this->function->return_kind = scalar_return::string_transfer;
				return;
			}
			$borrowed = $this->borrowed_string($source, $conversion);
			$this->function->return_value = $borrowed ? $this->reference($source) : $this->materialize_string($source, $conversion);
			// A materialized expression has private storage. A saved or suspended return uses its existing protocol.
			$this->function->return_kind = $direct && (!$borrowed || Last_Use_Transfer::private_return($statement))
				? scalar_return::string_transfer : scalar_return::string;
			return;
		}
		if (($statement->conversion() & value_conversion::EXTRACT) && $statement->value->type_def() instanceof nullable_record_type_definition) {
			$slot = $this->record_slot($statement->value->type_def()->payload_type);
			$this->initialize_record_value($slot, $statement->value);
			$this->function->return_value = $this->function->load($slot);
			$this->function->return_kind = scalar_return::integer;
			return;
		}
		$this->function->return_value = $this->value($statement->value);
		$this->function->return_kind = match ($statement->conversion()) {
			value_conversion::identity => scalar_return::integer,
			value_conversion::integer_checked => scalar_return::checked,
			value_conversion::integer_proven => scalar_return::proven,
			default => Scalar_Lowering::unsupported($statement),
		};
	}
}
