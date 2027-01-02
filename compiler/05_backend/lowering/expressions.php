<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/numeric.php';
require_once __DIR__ . '/sparse.php';

/**
 * Scalar operands and direct calls evaluated in the current function.
 * Stage 3: evaluate each concrete or projected operand once at its prepared position.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXPRESSIONS)]
#[Responsibilities(Responsibility::PHYSICAL_RESOLUTION, Responsibility::CONTROL_FLOW)]
#[MigrationPending('M06')]
trait Scalar_Expressions
{
	use Lowered_Numeric, Lowered_Sparse;
	/** Carry the exact binary64 immediate in the IR's integer operand. */
	public static function float_bits(float $value): int
	{
		return unpack('q', pack('d', $value))[1];
	}

	private static function moved_source(ast_expression $expression): ?ast_expression
	{
		return $expression instanceof ast_ownership_expression && $expression->transfer === move_postcondition::unavailable
			? $expression->operand : null;
	}

	/** A named scalar first borrowed here acquires one stable slot for all later uses. */
	private function reference(ast_expression $argument): scalar_place
	{
		if ($argument->access->can_borrow(true) && ($argument instanceof ast_selection_expression
			|| ($argument instanceof ast_binary_expression && $argument->operator === binary_operator::coalesce))) {
			return $this->selected_reference($argument);
		}
		if ($argument instanceof ast_field_expression && ($this->function->signature->shared?->record ?? $this->lexical_storage) && !$argument->ordinary_storage()) {
			return $this->projected_member_place($argument, $argument->write_selection !== null);
		}
		if (($moved = self::moved_source($argument)) !== null)
			return $this->reference($moved);
		if ($this->guarded_receivers && ($selected = $this->guarded_receivers[spl_object_id($argument)] ?? null) !== null) return $selected;
		if ($argument instanceof ast_index_expression && ($segment = $argument->receiver->type_def()) instanceof segment_type
			&& $segment->key === null && ($this->function->signature->caller_vector_segment
				|| $segment->element instanceof record_type_definition || in_array($segment->element->scalar_kind(), [value_kind::floating, value_kind::boolean], true))) {
			$element = $segment->element;
			$kind = match (true) {
				$element instanceof record_type_definition => $this->declarations->layout($element, $this->function)->name,
				$this->function->signature->caller_vector_segment => compact_buffer::slot($element),
				$element->scalar_kind() === value_kind::boolean => 'bool',
				default => 'f64',
			};
			$slot = $this->function->temporary_place($kind);
			$this->function->instructions[] = new lowered_segment_slot($this->reference($argument->receiver), $this->value($argument->index), $segment->read_only, $slot);
			return $slot;
		}
		if ($argument instanceof ast_index_expression && $argument->receiver->type_def() instanceof vector_type_definition
			&& $argument->receiver->type_def() !== type_vector_int64::instance()) return $this->sequence_source($argument);
		if ($argument instanceof ast_index_expression && $argument->collection_call && $argument->type_def() instanceof record_type_definition) {
			return $this->record_source($argument);
		}
		if ($argument instanceof ast_index_expression && self::record_hash($argument->receiver->type_def()) !== null) return $this->record_source($argument);
		if ($argument instanceof ast_field_expression && $argument->receiver->type_def() === type_segment_range::instance()) {
			return $this->function->field($this->range_place($argument->receiver), $argument->field);
		}
		if ($argument instanceof ast_this_expression) return $this->receiver ?? Scalar_Lowering::unsupported($argument);
		if ($argument instanceof ast_field_expression && ($argument->field_access !== null || $argument->collection_output !== null)) return $this->record_field_place($argument);
		if ($argument instanceof ast_name_expression && ($global = $argument->declaration()) instanceof ast_global_declaration) {
			if ($argument instanceof ast_qualified_data) $this->discard_static_qualifier($argument->receiver);
			$name = 'g_' . Lowered_Declarations::symbol($global->name());
			if ($global->type_def() instanceof record_type_definition) $this->declarations->layout($global->type_def(), $this->function);
			$place = $this->function->globals[$name] ?? null;
			if ($place === null) {
				$storage = Lowered_Declarations::storage($global, $this->declarations);
				$place = $this->function->globals[$name] = new scalar_place($name, $storage->type, global: true,
					owner_global_service: $storage->owner_global_service, collection_global: $storage->collection_layout() !== null);
			}
			if (lowered_layout::carrier_layout_name($place->type)) $this->carrier_layout($place->type);
			return $place;
		}
		if ($argument instanceof ast_call_expression && $argument->reference_origin() !== null) {
			$result = $this->call($argument);
			if ($result instanceof scalar_place) return $result;
			Scalar_Lowering::unsupported($argument);
		}
		if (!$argument instanceof ast_name_expression || ($binding = $argument->local_binding()) === null) Scalar_Lowering::unsupported($argument);
		$id = spl_object_id($binding);
		$current = $this->aliases[$argument->name] ?? $this->locals[$id] ?? Scalar_Lowering::unsupported($argument);
		if ($current instanceof scalar_place) return $current;
		$place = $this->function->place(Lowered_Declarations::addressable_word($binding->type_def()) ?? 'i64');
		$this->function->store($place, $current);
		return $this->locals[$id] = $place;
	}

	/** A temporary owner lives through the complete field operation or method call. */
	private function record_owner(record_access $access, ast_expression $receiver): scalar_place
	{
		return match ($access) {
			record_access::scoped_shared, record_access::temporary_shared => $this->owner_snapshot(builtin_drop::shared, $receiver),
			record_access::temporary_unique => $this->owner_snapshot(builtin_drop::unique, $receiver),
			record_access::checked_shared, record_access::checked_unique => $this->reference($receiver),
		};
	}

	/** Project the same declared slot from inline storage or a checked owner. */
	private function record_field_place(ast_field_expression $field, bool $retain_shared = false): scalar_place
	{
		if ($field->collection_output !== null) {
			$slot = $this->record_slot($field->type_def());
			$this->function->instructions[] = $this->native_field($field, $slot);
			$this->complete_record($field->type_def(), $slot);
			return $slot;
		}
		$receiver = $field->receiver;
		$access = $field->field_access;
		if ($access === record_access::checked_inline) {
			$base = $this->checked_record_payload($receiver);
		} elseif ($access === record_access::inline) {
			$base = match (true) {
				self::selects_record_value($receiver),
				$receiver instanceof ast_cast_expression && $receiver->checked_inline_result,
				$receiver instanceof ast_call_expression && $receiver->reference_origin() === null => $this->record_source($receiver),
				default => $this->assignable_place($receiver, $retain_shared),
			};
		} else {
			if ($retain_shared && $access === record_access::checked_shared) $access = record_access::temporary_shared;
			$owner = $this->record_owner($access, $receiver);
			$base = $this->function->require_owner($owner, $this->declarations->layout($field->field_record, $this->function, true));
		}
		return $this->function->field($base, $field->field);
	}

	/** Select only a prepared live element. Keep its shared root through index evaluation and the store. */
	private function assignable_place(ast_expression $expression, bool $retain_shared = false): scalar_place
	{
		if ($expression instanceof ast_condition_assignment && $expression->access === expression_access::scoped_element) {
			return $this->conditional_entry_selector($expression->write)();
		}
		if (!$expression instanceof ast_index_expression || $expression->access !== expression_access::scoped_element) {
			return $retain_shared ? $this->collection_place($expression) : $this->reference($expression);
		}
		$source = $expression->receiver;
		$container = $this->assignable_place($source, retain_shared: true);
		$type = $source->type_def();
		$layout = native_index_layout::of($type);
		$key = $expression->position_probe || $layout === native_index_layout::table
			? $this->hash_key($expression->index) : $this->value($expression->index);
		if ($layout === null) return $this->provider_slot($container, $expression, $key);
		if ($layout === native_index_layout::table && self::record_hash($type)) {
			return $this->hash_record_slot($container, $key, $expression->type_def());
		}
		return $this->nested_slot($type, $container, $key);
	}

	/** Native record entries own bytes. Bind their checked payload for the duration of this projection. */
	private function hash_record_slot(scalar_place $table, int|string|scalar_place $key, type_definition $element): scalar_place
	{
		$slot = $this->function->temporary_place($this->declarations->layout($element, $this->function)->name);
		$this->function->instructions[] = new lowered_hash_slot($table, $key, $slot, record_payload: true);
		return $slot;
	}

	/**
	 * Use the prepared lifetime policy when a write selects its field.
	 * Stage 3: retain selected owners across the right operand on both storage paths.
	 */
	#[Migrated('M07')]
	#[Action('field_destination')]
	#[Consumes(Contract::SEMANTIC_DESTINATION)]
	#[Produces(Contract::PHYSICAL_DESTINATION)]
	private function field_write_destination(ast_field_expression|ast_name_expression|ast_call_expression $field, ?string &$member = null): scalar_place
	{
		if ($field instanceof ast_field_expression) {
			if (($this->function->signature->shared?->record ?? $this->lexical_storage) && !$field->ordinary_storage())
				return $this->projected_member_place($field, true, $member);
			if ($field->write_selection === field_write_selection::retain_before_rhs)
				return $this->record_field_place($field, retain_shared: true);
		}
		return $this->assignable_place($field);
	}

	/** A detached scalar can finish the receiver's temporary lifetime at the read. */
	private function read_record_field(ast_field_expression $field): string
	{
		$access = $field->field_access;
		if (($access !== record_access::temporary_unique && $access !== record_access::scoped_shared)
			|| Lowered_Declarations::scalar_storage($field->type_def()) === null) return $this->function->load($this->reference($field));
		$result = $this->function->place();
		$this->scoped(fn() => $this->function->store($result, $this->function->load($this->reference($field))));
		return $this->function->load($result);
	}

	/**
	 * Read the result as an i64, snapshotting borrowed storage at the read site.
	 * Stage 3: consume the same prepared value once for concrete and projected uses.
	 */
	#[Action('expression_value')]
	#[Consumes(Contract::SEMANTIC_VALUE)]
	#[Produces(Contract::PHYSICAL_VALUE)]
	private function value(ast_expression $value): int|string
	{
		if ($value instanceof ast_field_expression) $value = $value->archive_read ?? $value;
		if ($lookup = prepared_map_lookup::immediate_for($value)) return $this->map_word($value, $lookup);
		if (($value instanceof ast_probe_word) && in_array($value->op, ['__runtime_group_masks', '__runtime_sparse_masks'], true)) {
			[$base, $offset, $tag] = $value->args;
			$owner = $this->reference($base);
			$index = $this->value($offset);
			$byte = $this->function->place();
			$this->function->store($byte, $this->value($tag));
			$out = $this->function->place();
			$stride = $value->op === '__runtime_group_masks' ? Physical_Storage::integer_stride($base->type_def()->element_type) : 0;
			$this->function->instructions[] = new collection_leaf(substr($value->op, strlen('__runtime_')), $owner, $index,
				input: $byte, output: $out, stride: (string)$stride);
			return $this->function->load($out);
		}
		if ($value instanceof ast_probe_word && $value->op === '__runtime_weak_identity') {
			$out = $this->function->place();
			$this->function->instructions[] = new lowered_weak_control_word($this->reference($value->args[0]), $out);
			return $this->function->load($out);
		}
		if ($value instanceof ast_probe_word && $value->op === '__runtime_weak_alive') {
			[$base, $position] = $value->args;
			$owner = $this->reference($base);
			return $this->weak_buffer_alive($owner, $this->value($position), $base->type_def()->element_type);
		}
		if (($value instanceof ast_probe_word) && isset(ast_probe_word::SPARSE[$value->op])) {
			return $this->sparse_operation($value);
		}
		if ($value instanceof ast_probe_word) {
			$out = $this->function->place();
			$args = [];
			foreach ($value->args as $arg) $args[] = $this->value($arg);
			$this->function->instructions[] = new runtime_word_operation($value->op, $args, $out);
			return $this->function->load($out);
		}
		if ($value instanceof ast_key_hash) {
			$out = $this->function->place();
			$this->scoped(function () use ($value, $out) {
				$hash = $this->projection_name($value->operand->type_def(), generic_projection::hashing)
					?? throw new \LogicException('Unbound key hash');
				$this->function->instructions[] = new element_observation($this->comparison_input($value->operand), $out, $hash);
			});
			return $this->function->load($out);
		}
		if ($value instanceof ast_collection_position) {
			$index = $this->locals[spl_object_id($value)];
			return $index instanceof scalar_place ? $this->function->load($index) : $index;
		}
		if ($value instanceof ast_call_expression && $value->project_cardinality) {
			return $this->projected_entry_observation($value->arguments[0], $value);
		}
		if (($value instanceof ast_index_expression || $value instanceof ast_call_expression) && $value->collection_call) {
			$size = $this->value($value->collection_call);
			return $value instanceof ast_call_expression && $value->cardinality === collection_cardinality::empty
				? $this->function->define(scalar_opcode::is_zero, [$size]) : $size;
		}
		if ($this->function->signature->shared?->record && (($value instanceof ast_field_expression && !$value->ordinary_storage())
			|| ($value instanceof ast_name_expression && $value->local_binding() instanceof ast_parameter_declaration))
			&& Physical_Storage::direct_field_word($value->type_def())) {
			$source = $this->reference($value);
			if ($source->type === 'i64') return $this->function->load($source);
			$word = $this->function->place();
			$this->function->instructions[] = new lowered_element($value->type_def()->scalar_kind() === value_kind::boolean ? element_action::flag : element_action::word, $word, $source);
			return $this->function->load($word);
		}
		if ($this->compares_elements($value)) return $this->truth_word($value);
		if ($value instanceof ast_cast_expression && ($this->integer_element($value->type_def())
			|| $this->integer_element($value->operand->type_def()))) {
			return $this->word_operand($value->type_def(), $value->operand, $value->conversion());
		}
		if ($value instanceof ast_unary_expression) {
			$operand = $value->operand->type_def();
			if ($operand instanceof boxed_type_definition && $value->operator === unary_operator::bit_not) return $this->boxed_complement($value->operand);
			if ($this->integer_element($value->type_def()) || type_registry::is_numeric_scalar($value->type_def())) return $this->numeric_unary($value);
		}
		if (($moved = self::moved_source($value)) !== null)
			return $this->value($moved);
		if ($this->integer_element($value->type_def())) {
			if ($value instanceof prepared_mutation) return $this->mutation_word($value);
			return $value instanceof ast_binary_expression ? $this->numeric_binary($value) : $this->element_word($value);
		}
		if (!$value->type_def() instanceof carrier_type_definition && ($slot = $this->selected_operand($value)) !== null) {
			return $this->function->load($slot);
		}
		if ($value->operand_conversion() & value_conversion::EXTRACT) {
			return $this->word_operand($value->operand_type(), $value, $value->operand_conversion());
		}
		if ($value instanceof ast_binary_expression && $value->numeric_execution !== null) {
			return $value->numeric_execution === numeric_execution::predicate ? $this->truth_word($value) : $this->numeric_binary($value);
		}
		if ($value instanceof ast_isset_expression && $value->operand instanceof ast_index_expression
			&& !$value->operand->position_probe && ($lookup = $value->operand->collection_call?->runtime_binding()) instanceof prepared_map_lookup) {
			$present = $this->function->place();
			$this->map_read($lookup, $present, true);
			return $this->function->load($present);
		}
		if ($value instanceof ast_isset_expression && ($probe = $value->indexed_entry?->collection_call)) {
			if ($value->indexed_entry->position_probe || $probe->name === 'at'
				|| $value->indexed_entry->type_def() instanceof owned_callable_type) {
				return $this->projected_entry_observation($value->indexed_entry);
			}
			if ($probe->receiver_access !== record_access::checked_inline) return $this->value($probe);
			$out = $this->function->place();
			$this->scoped(fn() => $this->function->store($out, $this->optional_provider_probe($probe, $this->optional_collection_receiver($probe->receiver))));
			return $this->function->load($out);
		}
		if ($value instanceof ast_isset_expression && $value->success_query) return $this->observe_success($value->operand);
		if ($value instanceof ast_name_expression && $value->payload_case !== null) {
			return $this->function->load($this->payload_enum_value($value->payload_case, null));
		}
		if ($value instanceof ast_key_comparison && $value->tests_key()) return $this->boxed_key_comparison($value);
		if ($value instanceof ast_binary_expression && $value->operator === binary_operator::coalesce
			&& $value->left instanceof ast_index_expression && $value->left->coalescing_lookup !== null
			&& ($value->type_def()->signed_word_scalar() || $value->type_def()->scalar_kind() === value_kind::boolean || Physical_Storage::byte_member($value->type_def()))) return $this->coalesce_hash_word($value);
		if ($value instanceof ast_this_expression && $value->type_def() instanceof enum_type_definition) return $this->function->load($this->reference($value));
		if ($value instanceof prepared_mutation) return $this->mutation_word($value);
		if ($value instanceof ast_binary_expression && $value->operator === binary_operator::coalesce
			&& ($this->carrier_name($value->left->type_def()) !== null || self::error_type($value->left->type_def()) === 'result_int64'
				|| ($value->type_def()->scalar_kind() === value_kind::boolean && self::native_scalar_result($value->left->type_def())))) return $this->coalesce_scalar($value);
		if ($value instanceof ast_binary_expression && $value->operator === binary_operator::logical_xor) {
			$left = $this->truth_word($value->left);
			$right = $this->truth_word($value->right);
			return $this->function->define(scalar_opcode::bit_xor, [$left, $right]);
		}
		if ($value instanceof ast_binary_expression && $value->operator === binary_operator::compare
			&& $value->byte_comparison) {
			$out = $this->function->place();
			$this->scoped(function () use ($out, $value): void {
				$comparison = $this->compare_strings($value);
				$this->function->store($out, $this->function->define(scalar_opcode::sign, [$comparison, 0]));
			});
			return $this->function->load($out);
		}
		if ($value instanceof ast_binary_expression && $value->type_def()->signed_word_scalar()
			&& $value->execution_type() instanceof boxed_type_definition) {
			$out = $this->function->place();
			$this->boxed_operation($value, $out);
			return $this->function->load($out);
		}
		if ($value instanceof ast_take_expression) return $this->take_value($value);
		if ($value instanceof ast_isset_expression && ($entry = $value->indexed_entry) !== null
			&& ($receiver = $entry->receiver->type_def()) instanceof boxed_type_definition) {
			return $this->boxed_entry_isset($entry, $receiver);
		}
		if ($value instanceof ast_isset_expression && ($entry = $value->indexed_entry) !== null && $entry->receiver->member_borrow !== null) {
			return $this->nullable_collection_entry_presence($entry);
		}
		if ($value instanceof ast_isset_expression && ($entry = $value->indexed_entry) !== null) {
			if ($entry->receiver->type_def() instanceof hash_type_definition) return $this->hash_entry_presence($entry);
			if ($entry->receiver->type_def() instanceof vector_type_definition) return $this->projected_entry_observation($entry);
		}
		if ($value instanceof ast_isset_expression && $value->ordinary_presence) {
			$out = $this->function->place();
			$this->scoped(fn() => $this->function->store($out, $this->observe_presence($value->operand)));
			return $this->function->load($out);
		}
		if ($value instanceof ast_isset_expression && $value->operand->type_def() instanceof enum_type_definition) {
			$this->scoped(fn() => $this->value($value->operand));
			return 1;
		}
		if ($value instanceof ast_isset_expression && ($kind = self::owner_optional($value->operand->type_def())) !== null) {
			return $this->function->define(scalar_opcode::result_present, [$this->optional_operand($value->operand, $kind, value_conversion::identity)]);
		}
		if ($value instanceof ast_isset_expression && $value->operand->type_def() instanceof owned_callable_type) {
			$out = $this->function->place();
			$this->scoped(function () use ($value, $out) {
				$slot = $value->operand instanceof ast_name_expression || $value->operand instanceof ast_field_expression
					? $this->reference($value->operand) : $this->owner_snapshot(builtin_drop::shared, $value->operand);
				$this->function->store($out, $this->function->define(scalar_opcode::owner_present, [$slot]));
			});
			return $this->function->load($out);
		}
		if ($value instanceof ast_isset_expression) return $this->observe_isset($value->operand);
		if (self::extracted_cast($value) && (self::word_scalar($value->type_def()) || $value->type_def()->signed_word_scalar())) return $this->converted_carrier_word($value);
		if ($this->carrier_name($value->type_def()) !== null) return $this->function->load($this->carrier_operand($value));
		if ($value instanceof ast_object_access_expression && $value->test) {
			$result = $this->function->place();
			$this->scoped(fn() => $this->object_access($value, $this->owner_read_place($value->operand, builtin_drop::shared), $result));
			return $this->function->load($result);
		}
		if ($value instanceof ast_index_expression && $value->receiver->member_borrow !== null) {
			$out = $this->function->place();
			$this->scoped(fn() => $this->nullable_collection_read($value, $out));
			return $this->function->load($out);
		}
		if ($value instanceof ast_index_expression && $value->receiver->type_def() instanceof constant_table_type) {
			$out = $this->function->place();
			$this->function->instructions[] = $this->constant_table_read($this->constant_table_source($value->receiver), $this->value($value->index), $out);
			return $this->function->load($out);
		}
		if ($value instanceof ast_index_expression && $value->receiver->type_def() instanceof vector_type_definition
			&& self::sequence_word_kind($value->type_def()) !== null) return $this->function->load($this->sequence_source($value));
		if ($value instanceof ast_index_expression && $value->receiver->type_def() instanceof type_vector_bool_t) return $this->native_scalar_vector_read($value);
		if ($value instanceof ast_index_expression && $value->receiver->type_def() instanceof hash_type_definition) return $this->hash_read($value);
		if ($value instanceof ast_await_expression) {
			if ($value->suspends !== $this->function->signature->async) Scalar_Lowering::unsupported($value);
			return $this->call($value->operand);
		}
		if ($value instanceof ast_index_expression && $value->receiver->type_def() instanceof fixed_array_type && Physical_Storage::byte_member($value->type_def())) {
			$result = $this->function->place();
			$this->scoped(fn() => $this->function->store($result, $this->function->define(scalar_opcode::byte_load, [$this->fixed_source($value)])));
			return $this->function->load($result);
		}
		if ($value instanceof ast_index_expression && $value->receiver->type_def() instanceof runtime_byte_view) {
			return $this->function->define(scalar_opcode::view_at, [$this->locals[spl_object_id($value->receiver->local_binding())], $this->value($value->index)]);
		}
		if ($value instanceof ast_index_expression && $value->byte_access !== null) return $this->string_byte($value);
		if ($value instanceof ast_call_expression) {
			$enum = $value->arguments[0] ?? null;
			if ($value->runtime_binding()?->name() === 'enum_value' && $enum !== null && $enum->type_def() instanceof enum_type_definition
				&& $value->function_def() === $enum->type_def()->helper_function(dependency_use::enum_value)) return $this->value($enum);
		}
		if ($value instanceof ast_cast_expression) {
			if ($value->checked_inline_result) return $this->function->load($this->record_source($value));
			if (Lowered_Declarations::scalar_storage($value->type_def()) !== null
				&& Lowered_Declarations::scalar_storage($value->operand->type_def()) !== null) {
				return $this->word_operand($value->type_def(), $value->operand, $value->conversion());
			}
			if ($value->type_def()->scalar_kind() === value_kind::boolean && $value->conversion() === value_conversion::unbox_explicit) {
				return $this->word_operand($value->type_def(), $value->operand, $value->conversion());
			}
			if (in_array($value->conversion() & value_conversion::OPERATION_MASK, [value_conversion::decimal_text, value_conversion::decimal_literal], true))
				return $this->from_string($value->type_def(), $value->operand, $value->conversion());
			if (Lowered_Declarations::subword_integer($value->type_def())) return $this->word_operand($value->type_def(), $value->operand, $value->conversion());
			if ($value->type_def()->signed_word_scalar() && self::box_kind($value->operand->type_def()) !== null) return $this->box_to_integer($value->operand);
		}
		if ($value instanceof ast_keyword_expression && $value->word === 'null') return 0;
		if ($value instanceof ast_keyword_expression && in_array($value->word, ['true', 'false'], true)) return (int)($value->word === 'true');
		if ($value->type_def() === type_segment_range::instance()) return $this->function->load($this->range_place($value));
		if ($value instanceof ast_comparison_chain || $value instanceof ast_binary_expression && $value->operator->membership()) return $this->truth_word($value);
		if ($value instanceof ast_selection_expression || $value instanceof ast_not_expression
			|| ($value instanceof ast_binary_expression && ($value->operator->lazy() || self::predicate($value->operator) !== null))) {
			$type = $value->type_def();
			if (!Lowered_Declarations::word_value($type) && !$type instanceof record_type_definition) Scalar_Lowering::unsupported($value);
			return $this->selection($value);
		}
		if (Lowered_Declarations::managed_record($value->type_def())) Scalar_Lowering::unsupported($value);
		if (($value instanceof ast_keyed_collection_expression || $value instanceof ast_collection_expression || $value->constructs_inline_record())
			&& $value->type_def() instanceof record_type_definition) {
			$place = $this->function->place($this->declarations->layout($value->type_def(), $this->function)->name);
			$this->initialize_record($place, $value);
			return $this->function->load($place);
		}
		if ($value instanceof ast_call_expression && $value->type_def() instanceof record_type_definition) return $this->read_call($value);
		if ($value instanceof ast_field_expression && self::published_field($value) && Physical_Storage::direct_field_word($value->type_def())) {
			$place = $this->function->place();
			$this->function->instructions[] = $this->native_field($value, $place);
			return $this->function->load($place);
		}
		if ($value instanceof ast_field_expression && $value->field_access !== null) return $this->read_record_field($value);
		if ($value->type_def() instanceof record_type_definition || $value instanceof ast_field_expression) {
			return $this->function->load($this->reference($value));
		}
		if (!Lowered_Declarations::word_value($value->type_def()) && !$value->type_def() instanceof type_uint64
			&& $value->type_def()->scalar_kind() !== value_kind::null) Scalar_Lowering::unsupported($value);
		if ($value instanceof ast_index_expression && $value->receiver->type_def() instanceof segment_type) {
			if ($this->function->signature->caller_vector_segment || $value->type_def()->scalar_kind() === value_kind::boolean) {
				return $this->function->load($this->reference($value));
			}
			return $this->function->define(scalar_opcode::segment_read, [$this->reference($value->receiver), $this->value($value->index)]);
		}
		if ($value::class === ast_index_expression::class || $value instanceof ast_destructure_read) {
			if ($value->receiver->type_def() === type_vector_int64::instance() && !$value->receiver instanceof ast_name_expression) {
				$out = $this->function->place();
				$this->scoped(function () use ($value, $out) {
					$slot = $this->scalar_collection_operand($value->receiver);
					$this->function->store($out, $this->function->define(scalar_opcode::vector_at, [$slot, $this->value($value->index)]));
				});
				return $this->function->load($out);
			}
			$slot = $this->pack($value->receiver);
			return $this->function->define($slot instanceof scalar_place ? scalar_opcode::vector_at : scalar_opcode::pack_at, [$slot, $this->value($value->index)]);
		}
		if ($value instanceof ast_integer_expression) return $value->integer();
		if ($value instanceof ast_name_expression && ($binding = $value->local_binding()) !== null) {
			$local = $this->aliases[$value->name] ?? $this->locals[spl_object_id($binding)] ?? Scalar_Lowering::unsupported($value);
			return $local instanceof scalar_place ? $this->function->load($local) : $local;
		}

		if ($value instanceof ast_name_expression) {
			$decl = $value->declaration();
			if ($decl instanceof ast_global_declaration) return $this->function->load($this->reference($value));
			if ($decl instanceof ast_enum_case || $decl instanceof ast_constant_declaration) {
				$key = $this->constant_key($value, $decl);
				return $this->function->constants[$key] = $this->declarations->constants[$key]->value;
			}
			if ($decl instanceof runtime_integer_constant) return $this->function->constants[$decl->symbol_key()] = $decl->value;
		}
		if ($value instanceof ast_call_expression) return $this->read_call($value);
		Scalar_Lowering::unsupported($value);
	}

	/** Reading a constant still evaluates its written qualifier, even when the stored value is folded. */
	private function constant_key(ast_name_expression $read, ast_enum_case|ast_constant_declaration $decl): string
	{
		if ($read instanceof ast_qualified_data) $this->discard_static_qualifier($read->receiver);
		return $decl instanceof ast_enum_case ? 'case:' . $decl->parent->name() . '::' . $decl->short_name : $decl->symbol_key();
	}

	/** Value context observes the selected reference once, immediately after the call. */
	private function read_call(ast_call_expression $value): int|string
	{
		$result = $this->call($value);
		return $result instanceof scalar_place ? $this->function->load($result) : $result;
	}

}
