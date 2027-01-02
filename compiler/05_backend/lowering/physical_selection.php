<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Lower lazy destinations in the region that owns the selected receiver and its projections.
 * Stage 3: preserve the same presence and truth edges for ordinary and projected storage.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::DESTINATIONS)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::STORAGE)]
#[MigrationPending('M07')]
trait Lowered_Physical_Selection
{
	/**
	 * Visit one destination at runtime. In (a ?? b) ?: c, an absent a selects b, while a present false a selects c.
	 * @param \Closure(ast_expression,?lowered_label,?lowered_label):void $visit
	 */
	private function visit_destination(ast_expression $source, \Closure $visit,
		?lowered_label $missing = null, ?lowered_label $false = null): void
	{
		if ($source->completion() === return_behavior::no_continuation) {
			$this->discard_expression($source);
		}
		elseif (self::explicit_selection($source)) {
			$this->write_conditional($source,
				fn(ast_expression $arm) => $this->visit_destination($arm, $visit, $missing, $false));
		}
		elseif (Semantic_Destination::selection($source))
		{
			$this->begin_flow();
			$short = $source instanceof ast_ternary_expression;
			$left = $short ? $source->condition : $source->left;
			$right = $short ? $source->when_false : $source->right;
			$fallback = $this->label('fallback');
			$done = $this->label('selected');
			$this->scoped(fn() => $this->visit_destination($left, $visit,
				$short ? null : $fallback, $short ? $fallback : $false));
			$this->jump($done);
			$this->function->instructions[] = $fallback;
			$this->scoped(fn() => $this->visit_destination($right, $visit, $missing, $false));
			$this->function->instructions[] = $done;
		}
		else {
			$visit($source, $missing, $false);
		}
	}

	/** Join stable caller-owned references using the same pointer representation as reference returns. */
	private function selected_reference(ast_expression $source): scalar_place
	{
		$address = null;
		$prefix = $source->access === expression_access::readonly_slot ? 'ref_const_' : 'ref_';
		$held = Semantic_Destination::retains_receiver($source) ? $this->empty_shared_slot() : null;
		$this->visit_destination($source, function (ast_expression $leaf, ?lowered_label $missing, ?lowered_label $false)
			use (&$address, $prefix, $held)
		{
			// A rejected arm releases its own snapshot. Only the winning owner lives through the call.
			$owner = ($held !== null) && Semantic_Destination::retains_receiver($leaf)
				? $this->owner_snapshot(builtin_drop::shared, $leaf->receiver) : null;
			$slot = $owner === null ? $this->assignable_place($leaf) : $this->owner_field_place($leaf, $owner);
			$this->test_selection($leaf, $slot, $missing, $false);
			if ($owner !== null) {
				$this->function->instructions[] = lowered_owner_write::publish($held, false, $owner, consume: true);
			}
			$address ??= $this->function->place($prefix . $slot->type);
			$this->function->store($address, $slot->name);
		});
		return new scalar_place($this->function->load($address), substr($address->type, strlen($prefix)));
	}

	/** Check presence before truth on the same selected place. A missing payload must never be read. */
	private function test_selection(ast_expression $leaf, scalar_place $slot,
		?lowered_label $missing, ?lowered_label $false): void
	{
		if ($missing !== null) {
			$this->test_destination($leaf, $slot, $missing, false);
		}
		if ($false !== null) {
			$this->test_destination($leaf, $slot, $false, true);
		}
	}

	/** Coalescing checks presence. Elvis checks the original value without re-evaluating the receiver. */
	private function test_destination(ast_expression $leaf, scalar_place $slot, lowered_label $missing, bool $truth): void
	{
		$type = $leaf->type_def();
		if (lowered_layout::carrier_layout_name($slot->type)) {
			$word = $truth ? $this->split_truth($slot, $type->operand_payload()) : $this->carrier_presence($slot, false);
		}
		elseif (Lowered_Declarations::handle($type)) {
			$word = $this->function->define(scalar_opcode::owner_present, [$slot]);
		}
		elseif (!$truth) {
			// A nonnullable fallback inside an outer coalescing selection is already present, even when false.
			if (carrier_storage::of($type) === null) return;
			$word = $this->function->define(scalar_opcode::result_present, [$slot]);
		}
		elseif ($leaf->byte_truth) {
			$word = $this->byte_truth($leaf, $slot);
		}
		else {
			$word = $this->function->load($slot);
			if ($type->scalar_kind() === value_kind::floating) {
				$word = $this->native_truth($type,
					new lowered_runtime_argument('float64_bits', $word), cpp_adapter_mode::value);
			}
		}
		$this->branch_absent($word, $missing);
	}
}
