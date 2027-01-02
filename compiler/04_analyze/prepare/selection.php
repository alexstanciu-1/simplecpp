<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Prepares conditional arms against a common result type.
 * Stage 3. Join ordinary and symbolic arm facts without evaluating an unselected operand.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::EXPRESSIONS)]
#[Responsibilities(Responsibility::EVALUATION, Responsibility::CONVERSIONS)]
#[MigrationPending('M06')]
trait Preparation_Selection
{
	/**
	 * Prepare each lazy arm with the initialization facts available on its own path.
	 * Stage 3. Join ordinary and symbolic arm facts without evaluating an unselected operand.
	 */
	#[Migrated('M06')]
	#[Action('conditional_value')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_VALUE)]
	private function ternary(ast_ternary_expression $value, ?string $initializing, ?type_definition $return_type = null,
		expression_use $use = expression_use::value, ?type_definition $destination = null): void
	{
		// Elvis reuses the truthy operand. A nested selection must keep its value or selected slot.
		$operand_use = $value->when_true === null && !$use->allows_void() ? $use : expression_use::condition;
		$this->value($value->condition, $initializing, use: $operand_use);
		$this->publish_input($value->condition);
		$condition_type = $value->condition->project_result_payload();
		if ($value->when_true === null && $value->condition->checked_result?->consumes_payload()) {
			throw new diagnostic($value->source(), $value->byte_start(), 'Use take before selecting a move-only result payload');
		}
		$condition_continues = $value->condition->completion() !== return_behavior::no_continuation;
		if ($condition_continues && ($value->when_true !== null || Resolved_Value::owner_mode($condition_type) !== value_storage_mode::unique)) {
			$condition_type->prepare_condition($value->condition);
		}
		$otherwise = $this->take_ready;
		$status = $this->take_status;
		$storage_entry = $this->unavailable;
		$this->condition_paths($value->condition, $otherwise, $storage_entry);
		$yes = $value->when_true ?? $value->condition;
		$no = $value->when_false;
		if ($value->when_true !== null) $this->prepare_ternary_arm($yes, $initializing, $return_type, $use, $destination);
		if ($value->when_true !== null) $this->publish_input($yes, delivery: true);
		$yes_storage = $this->unavailable;
		$yes_ready = $this->take_ready;
		$yes_status = $this->take_status;
		$this->take_ready = $otherwise;
		$this->take_status = $status;
		$this->unavailable = $storage_entry;
		$this->prepare_ternary_arm($no, $initializing, $return_type, $use, $destination);
		$this->publish_input($no, delivery: true);
		$yes_continues = $yes->completion() !== return_behavior::no_continuation;
		$no_continues = $no->completion() !== return_behavior::no_continuation;
		if ($yes_continues) {
			$this->unavailable = $no_continues ? self::join_storage($yes_storage, $this->unavailable) : $yes_storage;
			$this->take_ready = $no_continues ? array_intersect_key($yes_ready, $this->take_ready) : $yes_ready;
			$this->take_status = $no_continues ? self::common_status($yes_status, $this->take_status) : $yes_status;
		}
		if ($use === expression_use::void_return) {
			foreach ([$yes, $no] as $arm) {
				if ($arm->completion() === return_behavior::value) throw new diagnostic($arm->source(), $arm->byte_start(), 'Void function cannot return a value');
			}
		}
		if ($use->allows_void() || !$condition_continues || (!$yes_continues && !$no_continues)) {
			$value->settle_result(return_behavior::discarded($condition_continues && ($yes_continues || $no_continues)));
			return;
		}
		if ($use === expression_use::condition) {
			if ($yes_continues && $value->when_true !== null) $yes->project_result_payload()->prepare_condition($yes);
			if ($no_continues) $no->project_result_payload()->prepare_condition($no);
			$value->settle_result(return_behavior::condition_type(), condition_only: true);
			return;
		}
		if ($use->selects_slot()) {
			$value->settle_result(($yes_continues ? $yes : $no)->type_def());
			return;
		}
		$left = $yes_continues ? $yes->type_def() : null;
		$right = $no_continues ? $no->type_def() : null;
		$type = $this->owner_selection($left, $right, $no, false, $return_type);
		if ($type === null) {
			$type = $return_type;
			$value->true_conversion = $this->ternary_arm_conversion($yes, $return_type, $type);
			$value->false_conversion = $this->ternary_arm_conversion($no, $return_type, $type);
			$value->settle_result($type);
			return;
		}
		$value->true_conversion = $left === null ? value_conversion::identity : $type->prepare_conversion($yes, conversion_context::typed_destination);
		$value->false_conversion = $right === null ? value_conversion::identity : $type->prepare_conversion($no, conversion_context::typed_destination);
		$value->settle_result($type);
	}

	/** Preserve the PHP return context for nested alternatives while preparing each operand once. */
	private function prepare_ternary_arm(ast_expression $arm, ?string $initializing, ?type_definition $return_type,
		expression_use $use, ?type_definition $destination): void
	{
		if ($return_type !== null && $arm instanceof ast_ternary_expression) {
			++$this->expression_visits;
			$this->ternary($arm, $initializing, $return_type, $use);
		} else $this->value($arm, $initializing, destination: $return_type ?? self::arm_context($arm, $destination), use: $use);
	}

	/** Apply the existing scalar and contextual return rules after preparing the alternative. */
	private function ternary_arm_conversion(ast_expression $arm, ?type_definition $return_type, ?type_definition &$type): int /** uint16 */
	{
		if ($arm->completion() === return_behavior::no_continuation) return value_conversion::identity;
		if ($return_type !== null) return $this->prepared_return_conversion($arm, $return_type);
		$this->prepared_selection_result($arm, $type, 'Ternary');
		return value_conversion::identity;
	}
}
