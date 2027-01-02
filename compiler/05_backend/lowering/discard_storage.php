<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Evaluate managed operands in the caller's full-expression cleanup region.
 * Stage 3: retire abandoned concrete and projected stages on the same edges.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OWNERSHIP)]
#[Responsibilities(Responsibility::LIFETIME, Responsibility::CLEANUP)]
#[MigrationPending('M08')]
trait Lowered_Effects
{
	/** A live place only needs its access checks. A producer must complete and register its own cleanup. */
	private function discard_storage(ast_expression $expression): bool
	{
		$type = $expression->type_def();
		if ($expression->checked_result === null && $expression->access->can_borrow(true)) {
			if ($expression instanceof ast_name_expression) {
				if ($expression instanceof ast_qualified_data) $this->discard_static_qualifier($expression->receiver);
				return true;
			}
			if ($expression instanceof ast_field_expression && $expression->field_access !== null) {
				$this->record_field_place($expression);
				return true;
			}
		}
		if ($expression instanceof ast_this_expression) return true;
		// Native record tables expose a checked slot. Authored at() calls still produce their own value.
		if ($expression instanceof ast_index_expression && $expression->collection_call === null
			&& $expression->checked_result === null && self::record_hash($expression->receiver->type_def()) !== null
			&& Resolved_Value::record_layout($type) === $type) {
			$table = $this->hash_lookup_receiver($expression->receiver);
			$key = $this->hash_key($expression->index);
			$slot = $this->function->temporary_place($this->declarations->layout($type, $this->function, true)->name);
			$this->function->instructions[] = new lowered_hash_slot($table, $key, $slot);
			return true;
		}
		if (Lowered_Declarations::owned_text_storage($type) !== null) $this->string_operand($expression);
		elseif (self::box_kind($type) !== null) $this->box_operand($expression);
		elseif (($storage = carrier_storage::of($type)) !== null) $this->evaluate_carrier($expression, $storage);
		elseif (($owner = Lowered_Declarations::owner_kind($type)) !== null) $this->owner_read_place($expression, $owner);
		elseif (Resolved_Value::record_layout($type) === $type) $this->record_source($expression);
		elseif (($kind = vector_storage_kind::of($type)) !== null) {
			if ($kind === vector_storage_kind::sequence && ($expression instanceof ast_collection_expression
				|| $expression instanceof ast_keyed_collection_expression)) $this->sequence_snapshot($type, $expression);
			elseif ($kind === vector_storage_kind::flags || $kind === vector_storage_kind::floating || $kind === vector_storage_kind::text_rows)
				$this->native_snapshot($type, $expression, value_conversion::identity);
			else $this->vector_address($expression, $kind);
		} elseif (native_index_layout::of($type) === native_index_layout::table) {
			if (self::string_hash($type) || self::published_text_collection($type)) $this->native_snapshot($type, $expression, value_conversion::identity);
			elseif (($kind = self::table_drop($type)) !== null) $this->hash_snapshot($type, $kind, $expression);
			else $this->scalar_collection_operand($expression);
		} elseif (self::native_handle($type) || self::nullable_native_vector($type) || self::nullable_hash($type)
			|| self::native_module_carrier($type)) $this->native_snapshot($type, $expression, value_conversion::identity);
		else return false;
		return true;
	}

	/** Test presence before payload truth. Only absence can reach the right operand. */
	private function coalescing_effects(ast_binary_expression $site, ?lowered_label $yes = null, ?lowered_label $no = null): void
	{
		$fallback = $this->label('fallback');
		$done = $yes ?? $this->label('selected');
		$this->scoped(function () use ($site, $fallback, $done, $no) {
			$left = $site->left;
			$type = $left->type_def();
			if ($lookup = prepared_map_lookup::immediate_for($site)) {
				$owner = $lookup->probe->receiver_access === record_access::checked_inline
					? $this->checked_record_payload($lookup->probe->receiver) : $this->inline_receiver($lookup->probe->receiver);
				$position = $this->bound_call($lookup->probe, $this->published_direct_signature($lookup->probe), null, $owner);
				$this->branch_absent($position, $fallback);
				$storage = carrier_storage::of($type);
				if ($no === null && $storage === null) {
					$this->jump($done);
					return;
				}
				$buffer = $lookup->values->type_def();
				$slot = $this->function->temporary_place($this->sequence_type($buffer));
				$values = $this->function->field($owner, $lookup->values->short_name);
				$this->sequence_op(sequence_action::select, $buffer, $values, $slot, $this->function->define(scalar_opcode::add, [$position, -1]));
				if ($storage === carrier_storage::aggregate) $slot = $this->optional_record_parts($slot);
			} elseif ($left instanceof ast_index_expression && $left->coalescing_lookup !== null) {
				$table = $left->receiver->type_def();
				if (self::owner_hash_kind($table) !== null || self::record_hash($table) !== null) {
					$present = self::owner_hash_kind($table) !== null || carrier_storage::of($type) !== null
						? $this->hash_entry_presence($left) : $this->function->define(scalar_opcode::hash_has,
							[$this->hash_lookup_receiver($left->receiver), $this->hash_key($left->index)]);
					$this->function->instructions[] = new lowered_branch('ne', $present, 0, $done, $fallback);
					return;
				}
				if (carrier_storage::of($type) === carrier_storage::nullable_text) {
					$slot = $this->nullable_string_operand($left);
					$storage = carrier_storage::nullable_text;
				} else {
					$slot = $this->coalescing_hash_lookup($left);
					$storage = self::string_hash($table) ? carrier_storage::nullable_text : carrier_storage::split;
				}
			} elseif (self::box_kind($type) !== null) {
				$slot = $this->box_operand($left);
				$this->branch_absent($this->boxed_present($type, $slot), $fallback);
				$storage = null;
			} else {
				$operand = $this->evaluate_carrier($left);
				$slot = $operand->slot;
				$storage = $operand->storage;
			}
			if ($storage !== null) $this->branch_absent($this->slot_presence($slot, $storage), $fallback);
			if ($no === null || in_array($storage, [carrier_storage::owner, carrier_storage::exception, carrier_storage::aggregate], true)
				|| Resolved_Value::record_layout($type) === $type) {
				$this->jump($done);
				return;
			}
			$payload = Resolved_Value::implicit_nullable_payload($type) ?? $type;
			if ($storage === carrier_storage::split) $truth = $this->split_truth($slot, $payload);
			elseif ($storage === carrier_storage::nullable_text) {
				$text = $this->string_literal_slot('');
				$this->function->define(scalar_opcode::result_copy_payload, [$text, $slot]);
				if ($this->requirements?->provides('text-truth')) {
					$this->requirements->need('text-truth');
					$truth = $this->function->define(scalar_opcode::string_truth, [$text]);
				} else $truth = $this->native_truth($payload, new lowered_runtime_argument('string', $text), cpp_adapter_mode::const_reference);
			} elseif ($type->scalar_kind() === value_kind::string) $truth = $this->byte_truth($left, $slot);
			elseif ($type->integer_fits_int64() || $type->scalar_kind() === value_kind::boolean) $truth = $this->function->load($slot);
			else $truth = $this->native_truth($type, new lowered_runtime_argument($slot->type, $slot), cpp_adapter_mode::const_reference);
			$this->function->instructions[] = new lowered_branch('ne', $truth, 0, $done, $no);
		});
		$this->function->instructions[] = $fallback;
		if ($yes === null) {
			$this->discard_expression($site->right);
			$this->function->instructions[] = $done;
		} else $this->condition($site->right, $yes, $no);
	}
}
