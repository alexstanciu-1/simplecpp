<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Apply prepared writes to a selected slot or a captured word.
 * Stage 3: keep the original place or provider through conversion, publication and result delivery.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::DESTINATIONS)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::PHYSICAL_RESOLUTION)]
#[MigrationPending('M07')]
trait Lowered_Physical_Destination
{
	/**
	 * Each continuation observes the same selected storage after its predecessor commits.
	 * @param ast_statement[] $writes Prepared operations in execution order.
	 * @param null|\Closure(int,int|string|scalar_place):?type_definition $after Test the committed value and select its live payload if proven present.
	 */
	private function commit_slot_steps(scalar_place $slot, type_definition $type, array $writes /** list<ast_statement> */,
		?\Closure $after, bool $discard = false, ?ast_local_binding $local = null,
		?string $member = null, ?type_definition $payload = null): int|string /** int64|string */
	{
		$result = 0;
		$carrier = null;
		foreach ($writes as $index => $write)
		{
			if (($after !== null) && ($index > 0)) {
				// A split carrier must be tested in place before a coalescing continuation can use its payload.
				$payload = $after($index - 1, lowered_layout::carrier_layout_name($slot->type) ? $slot : $result);
			}
			if ($payload !== null) {
				$carrier = $slot;
				$slot = $this->function->field($carrier, 'payload');
				$type = $payload;
				$payload = null;
			}
			if ($discard && $this->discard_managed_step($slot, $write, $type)) {
				continue;
			}
			$result = $this->apply_slot_mutation($write, $slot, $type, $local, $member);
			// A later operand can clear this same carrier. Restore presence only after the new payload commits.
			if ($carrier !== null) {
				$this->function->store($this->function->field($carrier, 'present'), 1);
			}
		}
		return $result;
	}

	/** Preserve descriptor binding for projected integers and the complete carrier for ordinary updates. */
	private function apply_slot_mutation(ast_assignment_statement|ast_field_assignment|ast_update_statement $write,
		scalar_place $slot, type_definition $type, ?ast_local_binding $local = null,
		?string $member = null): int|string /** int64|string */
	{
		if ($local !== null) {
			$destination = $this->destination_provider($local);
			return $this->integer_mutation($write, $slot, $type,
				$destination ?? $this->iteration_destination($local), $destination !== null);
		}
		if ($this->integer_element($type)) {
			return $this->integer_mutation($write, $slot, $type, null, false, $member);
		}
		$operation = Semantic_Destination::operation($write);
		if ($operation === destination_operation::update) {
			return $this->update_slot($write, $slot, $type);
		}
		if ($operation === destination_operation::coalesce) {
			$this->write_absent_carrier($slot, fn() => $this->write_direct_carrier($slot, $write->value, $write->conversion(), $type));
		}
		elseif ($operation === destination_operation::compound) {
			$this->scalar_compound($write, $slot, $type);
		}
		elseif (lowered_layout::carrier_layout_name($slot->type)) {
			$this->commit_direct_carrier($slot, $write->value, $write->conversion(), $type);
		}
		else {
			$this->function->store($slot, $this->word_operand($type, $write->value, $write->conversion()));
		}
		return $this->function->load($slot);
	}

	/** Snapshot the whole optional for postfix use. A failed payload check leaves the destination untouched. */
	private function update_slot(ast_update_statement $write, scalar_place $slot, type_definition $type): string
	{
		$carrier = $type instanceof carrier_type_definition;
		$old = $carrier ? $this->checked_payload($slot) : $this->function->load($slot);
		$previous = $write->postfix ? ($carrier ? $this->function->load($slot) : $old) : null;
		$new = $this->numeric_update($write, $old, $carrier ? $type->payload_type : $type);
		$this->function->store($carrier ? $this->function->field($slot, 'payload') : $slot, $new);
		return $previous ?? ($carrier ? $this->function->load($slot) : $new);
	}

	/** Capture the original payload before the RHS. Publish presence only after the converted result is stored. */
	private function scalar_compound(ast_assignment_statement $site, scalar_place $slot, type_definition $target): void
	{
		$carrier = null;
		if ($site->left_conversion() & value_conversion::EXTRACT)
		{
			if (!lowered_layout::carrier_layout_name($slot->type) || !($site->write_back() & value_conversion::WRAP)) {
				Scalar_Lowering::unsupported($site);
			}
			$carrier = $slot;
			$slot = $this->function->field($carrier, 'payload');
			$target = $target->payload_type;
		}
		$old = $carrier === null ? $this->function->load($slot) : $this->checked_payload($carrier);
		$this->function->store($slot, $this->changed_word($site, $old, $target));
		if ($carrier !== null) {
			$this->function->store($this->function->field($carrier, 'present'), 1);
		}
	}

	/** Compute from an already observed word. Only the storage owner can publish this result or wrap its payload. */
	private function changed_word(ast_assignment_statement|ast_update_statement $write, int|string $old /** int64|string */,
		type_definition $type): int|string /** int64|string */
	{
		if ($write instanceof ast_update_statement) {
			return $this->numeric_update($write, $old, $type);
		}
		$conversion = $write->write_back();
		if ($write->left_conversion() & value_conversion::EXTRACT) {
			$conversion &= ~value_conversion::WRAP;
		}
		$value = $this->compound_word($write, $type, $old);
		return $this->convert_word($type, $write->execution_type(), $conversion, $value);
	}
}
