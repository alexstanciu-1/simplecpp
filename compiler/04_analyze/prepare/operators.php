<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Checks binary operands and selects the calculation domain.
 * Stage 3. Share promotion decisions for concrete and promised operands after lazy evaluation checks.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::EXPRESSIONS)]
#[Responsibilities(Responsibility::OPERATIONS, Responsibility::EVALUATION)]
#[MigrationPending('M06')]
trait Preparation_Operators
{
	/**
	 * Settle both operands and the selected execution before publishing requirements.
	 * Stage 3. Share promotion decisions for concrete and promised operands after lazy evaluation checks.
	 */
	#[Migrated('M06')]
	#[Action('binary_operator')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_OPERATION)]
	private function binary(ast_binary_expression $syntax, ?string $initializing, expression_use $use): void
	{
		if ($syntax->operator === binary_operator::coalesce && $use->selects_slot()) {
			$this->value($syntax->left, $initializing, use: $use);
			$this->prepare_lazy_operand($syntax, $initializing, $use);
			$entry = $syntax->left;
			$left = $entry->type_def();
			$payload = Resolved_Value::implicit_nullable_payload($left);
			if ($entry instanceof ast_index_expression && $entry->receiver->member_type() instanceof coalescing_index_read_type) {
				$entry->coalescing_lookup = $entry->receiver->member_type();
			} elseif ($entry instanceof ast_index_expression && (Collection_Roles::mask($entry->receiver->member_type()) & Generic_Capabilities::MAP)) {
				$this->prepare_projection($entry);
			} elseif ($payload === null && Resolved_Value::shared_payload($left) === null) {
				throw new diagnostic($entry->source(), $entry->byte_start(), 'Coalescing destination requires a nullable slot or a map entry');
			}
			$syntax->settle_binary($use->selects_destination() ? ($payload ?? $left) : $left);
			return;
		}
		$operand_use = $syntax->operator->logical() ? expression_use::condition : expression_use::value;
		if (!($syntax instanceof ast_continued_comparison)) $this->value($syntax->left, $initializing, use: $operand_use);
		if ($syntax instanceof ast_key_equivalence) {
			$this->value($syntax->right, $initializing);
			$key = $syntax->left->type_def();
			if (!$key instanceof generic_parameter_type || !$key->has_hash_policy() || $key !== $syntax->right->type_def()) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Key equivalence requires the same HashKey binder');
			}
			Iteration_Observation::observe_key($syntax->left, $syntax->right);
			Iteration_Observation::observe_key($syntax->right, $syntax->left);
			$syntax->settle_binary(type_registry::boolean(), $key);
			return;
		}
		// A lazy RHS is still checked; any reference-call invalidation conservatively survives the join.
		if ($syntax instanceof ast_key_comparison) {
			$this->expression_visits++;
			if (!$this->resolve_value_name($syntax->right, $initializing, false)) {
				if (!($syntax->left->receiver->type_def() instanceof boxed_type_definition)) {
					throw new diagnostic($syntax->right->source(), $syntax->right->byte_start(), 'Missing-key test requires mixed or dynamic');
				}
				$syntax->settle_key_test();
				return;
			}
		} elseif ($syntax->operator->lazy() || $syntax->operator === binary_operator::coalesce) {
			$this->prepare_lazy_operand($syntax, $initializing, $syntax->operator === binary_operator::coalesce ? $use : expression_use::condition);
		} else {
			$this->value($syntax->right, $initializing, use: $operand_use);
		}
		if (!$syntax->operator->lazy() && $syntax->operator !== binary_operator::coalesce
			&& ($syntax->left->completion() === return_behavior::no_continuation || $syntax->right->completion() === return_behavior::no_continuation)) {
			if ($syntax->left->completion() === return_behavior::no_value || $syntax->right->completion() === return_behavior::no_value) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'An eager binary operand cannot be void');
			}
			$syntax->settle_binary(return_behavior::discarded(false));
			return;
		}
		if ($syntax->operator->membership()) {
			$target = $syntax->right->type_def();
			$receiver = Type_Resolution::published_collection($target) ?? $target;
			if (!$receiver instanceof membership_type) throw new diagnostic($syntax->source(), $syntax->right->byte_start(), 'Receiver does not support Python membership');
			$error = $receiver->membership_error($syntax->left->type_def());
			if ($error !== null) throw new diagnostic($syntax->source(), $syntax->left->byte_start(), $error);
			$probe = null;
			if ($target !== $receiver && $receiver instanceof key_presence_type) {
				$probe = new ast_collection_call($syntax->start, $syntax->end, 'has', token_kind::member, [$syntax->left], $syntax->right);
				$probe->attach($syntax);
				$this->call($probe, $initializing);
			}
			$syntax->settle_membership($receiver, $probe);
			return;
		}
		if ($syntax->operator->logical()) {
			if ($syntax->operator === binary_operator::logical_xor
				&& ($syntax->left->type_def()->result_protocol() !== null || $syntax->right->type_def()->result_protocol() !== null)) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Logical xor requires an extracted result payload');
			}
			$this->logical_operand($syntax->left);
			$this->logical_operand($syntax->right);
			$syntax->settle_binary(type_registry::boolean());
			return;
		}
		// Logical operands already project their result in logical_operand. Membership uses the original slots.
		$left = $syntax->left->project_result_payload();
		$coalesce_use = $syntax->operator === binary_operator::coalesce && ($use === expression_use::discard || $use === expression_use::condition);
		$right = $coalesce_use || ($syntax->operator === binary_operator::coalesce && $syntax->right->completion() === return_behavior::no_continuation)
			? null : $syntax->right->project_result_payload();
		if ($syntax->operator === binary_operator::coalesce) {
			$entry = $syntax->left;
			$provider = $entry instanceof ast_index_expression && $syntax->source()->flavor === flavor::php
				? $entry->receiver->type_def() : null;
			$boxed = $provider instanceof boxed_type_definition;
			$lookup = $provider instanceof coalescing_index_read_type;
			if ($coalesce_use) {
				if ($lookup) $entry->coalescing_lookup = $provider;
				elseif (!$boxed && !prepared_map_lookup::immediate_for($syntax)
					&& !in_array(Resolved_Value::owner_mode($left), [value_storage_mode::shared, value_storage_mode::unique], true)
					&& Resolved_Value::implicit_nullable_payload($left) === null) {
					throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Coalescing requires a published nullable carrier or a shared class handle');
				}
				if ($use === expression_use::condition) {
					$left->prepare_condition($entry);
					if ($syntax->right->completion() === return_behavior::value) $syntax->right->project_result_payload()->prepare_condition($syntax->right);
				}
				$this->retain_member_place($entry);
				$syntax->settle_coalescing_use($use === expression_use::condition);
				return;
			}
			if ($boxed) {
				$fallback = $right === null ? value_conversion::identity
					: Semantic_Operations::conversion($provider, $syntax->right, conversion_context::typed_destination);
				$syntax->settle_binary($provider, right: $fallback);
				return;
			}
			if (Resolved_Value::owner_mode($left) === value_storage_mode::unique) {
				$result = $this->owner_selection($left, $right, $syntax->right, true);
				$syntax->settle_binary($result, left: $result->prepare_conversion($entry, conversion_context::typed_destination),
					right: $right === null ? value_conversion::identity : $result->prepare_conversion($syntax->right, conversion_context::typed_destination));
				return;
			}
			if ($syntax->source()->flavor === flavor::php && ($left->result_protocol() !== null || $right?->result_protocol() !== null)) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Coalescing requires a nullable payload. Use take for result recovery');
			}
			if ($left instanceof carrier_type_definition && ($result = $left->coalescing_result($right, $syntax->right)) !== null) {
				$this->retain_member_place($entry);
			} elseif (($lookup || ($entry instanceof ast_index_expression
				&& $entry->collection_call?->runtime_binding() instanceof prepared_map_lookup)) && Resolved_Value::shared_payload($left) !== null
				&& $right?->scalar_kind() === value_kind::null) {
				$result = $left->payload->shared;
			} elseif ($lookup || prepared_map_lookup::immediate_for($syntax)) {
				if ($right !== null && $right !== $left && !(Resolved_Value::shared_payload($left) !== null
					&& Resolved_Value::shared_payload($right) !== null && $right->payload === $left->payload && Resolved_Value::allows_absence($left))) {
					throw new diagnostic($syntax->right->source(), $syntax->right->byte_start(), 'Indexed coalescing fallback requires the entry value type');
				}
				$result = $left;
			} elseif (Resolved_Value::shared_payload($left) !== null && ($right === null || Resolved_Value::shared_payload($right) !== null)) {
				$result = $this->owner_selection($left, $right, $syntax->right, true);
			} else {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Coalescing requires a published nullable carrier or a shared class handle');
			}
			if ($lookup) $entry->coalescing_lookup = $provider;
			$syntax->settle_binary($result);
			return;
		}
		if (in_array($syntax->operator, [binary_operator::bit_and, binary_operator::bit_xor, binary_operator::bit_or], true)
			&& $syntax->source()->flavor === flavor::python
			&& !(type_registry::is_numeric_scalar($left) && type_registry::is_numeric_scalar($right))) {
			throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Unsupported binary operands: Python bitwise operators require integer scalars');
		}
		// A projected sentinel shorthand requires a payload domain disjoint from booleans.
		if (($syntax->operator === binary_operator::identical || $syntax->operator === binary_operator::not_identical)
			&& (($syntax->left->has_projected_sentinel() && $right->scalar_kind() === value_kind::boolean)
				|| ($syntax->right->has_projected_sentinel() && $left->scalar_kind() === value_kind::boolean))) {
			$carrier = $syntax->left->checked_result ?? $syntax->right->checked_result;
			if ($carrier->payload_type instanceof inline_box_type_definition) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Unsupported boxed binary operands or operator');
			}
			$syntax->settle_binary(type_registry::boolean(), $carrier);
			return;
		}
		// A Python owner identity test accepts any two shared views of an allocation.
		if (($syntax->operator === binary_operator::identical || $syntax->operator === binary_operator::not_identical)
			&& $syntax->source()->flavor === flavor::python && !($syntax instanceof ast_key_comparison)
			&& !($syntax->right instanceof ast_keyword_expression && $syntax->right->word === 'null')) {
			if (!($left instanceof shared_record_type_definition && $right instanceof shared_record_type_definition)) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Python identity requires two shared handles or a literal None on the right');
			}
			$syntax->settle_binary(type_registry::boolean(), $left, owner_comparison: owner_comparison::identity);
			return;
		}
		// A unique operand owns the diagnostic even when paired with a shared handle.
		if ($left instanceof strong_record_type_definition || $right instanceof strong_record_type_definition) {
			$owner = $left instanceof strong_record_type_definition && !$right instanceof unique_record_type_definition ? $left : $right;
			$owner->prepare_binary($syntax);
			return;
		}
		if ($syntax->operator === binary_operator::identical || $syntax->operator === binary_operator::not_identical) {
			$carrier = $left instanceof carrier_type_definition ? $left : $right;
			$literal = $carrier === $left ? $syntax->right : $syntax->left;
			if ($carrier instanceof carrier_type_definition
				&& $literal instanceof ast_keyword_expression && in_array($literal->word, ['true','false'], true)
				&& $carrier->sentinel_factory($literal->word) !== null
				&& $carrier->payload_type instanceof runtime_handle_type && $syntax->source()->flavor !== flavor::php) {
				$syntax->settle_binary(type_registry::boolean(), $carrier);
				return;
			}
			$carrier = $left->scalar_kind() === value_kind::null ? $right : ($right->scalar_kind() === value_kind::null ? $left : null);
			if (($carrier instanceof carrier_type_definition && $carrier->accepts_empty())
				|| ($carrier instanceof type_exception && $carrier->nullable)) {
				$comparison = Resolved_Value::ordinary_presence($carrier)
					? ($carrier === $left ? owner_comparison::left_presence : owner_comparison::right_presence)
					: null;
				$syntax->settle_binary(type_registry::boolean(), $carrier, owner_comparison: $comparison);
				return;
			}
			if ($syntax->source()->flavor === flavor::python && $syntax->right instanceof ast_keyword_expression && $left->scalar_kind() !== value_kind::null) {
				throw new diagnostic($syntax->source(), $syntax->left->byte_start(), 'Python None test requires a nullable value, shared handle or None');
			}
		}
		$carrier = $left instanceof carrier_type_definition ? $left : $right;
		if ($carrier instanceof carrier_type_definition) {
			$peer = $carrier === $left ? $right : $left;
			if ($syntax->source()->flavor === flavor::php && $peer->scalar_kind() === value_kind::null
				&& $carrier->has_error_alternative() && $carrier->payload_type instanceof boxed_type_definition
				&& in_array($syntax->operator, [binary_operator::identical, binary_operator::not_identical], true)) {
				$comparison = new prepared_peer_equality(binary_operator::identical, type_registry::boolean(),
					observation: result_observation::null_payload);
			} else $comparison = peer_equality_binding($left, $right, $syntax->source()->flavor, $syntax->operator);
			if ($comparison !== null) {
				if ($comparison->observation === result_observation::null_payload) {
					if ($comparison->operator !== binary_operator::identical) throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Use strict comparison to test for a null result payload');
				}
				if (!$comparison->admitted($syntax->source()->flavor)) {
					throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Unsupported binary operands or operator');
				}
				$syntax->settle_binary(type_registry::boolean(), $carrier, peer_equality: $comparison);
				return;
			}
		}
		$box = $left instanceof boxed_type_definition ? $left : $right;
		if ($box instanceof boxed_type_definition) {
			$box->prepare_binary($syntax);
			return;
		}
		$operand = $left->operator_operand($syntax->left);
		$right->operator_operand($syntax->right);
		$operand->prepare_binary($syntax);
		return;
	}
}
