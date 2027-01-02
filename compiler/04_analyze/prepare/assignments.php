<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Checks writes against established destination storage.
 * Stage 3. Share replacement admission for ordinary and symbolic slots while retaining one target evaluation.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::ASSIGNMENTS)]
#[Responsibilities(Responsibility::EVALUATION, Responsibility::EFFECTS, Responsibility::CONVERSIONS)]
#[MigrationPending('M07')]
trait Preparation_Assignments
{
	/**
	 * Resolve established storage once; generated admission precedes publication and latest-value invalidation.
	 * Stage 3. Share replacement admission for ordinary and symbolic slots while retaining one target evaluation.
	 */
	#[Migrated('M07')]
	#[Action('replace')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_DESTINATION)]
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

	/**
	 * Bind one assignment through the ordinary statement preparation, without reparenting either source operand.
	 * Stage 3. Use the same write facts for discarded and consumed assignment results.
	 */
	#[Migrated('M07')]
	#[Action('assignment_value')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_VALUE)]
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
}
