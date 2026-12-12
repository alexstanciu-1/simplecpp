<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Storage for a local optional value. The payload is live only while present is set. */
final class lowered_optional_record
{
	public private(set) scalar_place $payload;
	public private(set) scalar_place $present;
	public private(set) ?lowered_cleanup_local $cleanup;

	public function __construct(scalar_place $payload, scalar_place $present, ?lowered_cleanup_local $cleanup)
	{
		$this->payload = $payload;
		$this->present = $present;
		$this->cleanup = $cleanup;
	}
}

/** Lower local optional records using the existing record copy and cleanup operations. */
trait Lowered_Optional_Records
{
	/** @var array<int,lowered_optional_record> Local optional storage by prepared declaration identity. */
	private array $optional_records = [];

	/** Publish empty backing storage and register cleanup before evaluating the first value. */
	private function optional_record_local(ast_local_declaration $local): void
	{
		$type = $local->type_def()->payload_type;
		$layout = $this->declarations->layout($type, $this->function, true);
		if ($layout->owned_subobjects || $layout->union_words || $this->function->signature->async
			|| (!$layout->scalar_fields_only($this->function->layouts)
				&& ($type->base() !== null || !Lowered_Declarations::word_and_string_fields($type)))) {
			Scalar_Lowering::unsupported($local);
		}
		$payload = $this->record_layout_slot($layout);
		$present = $this->function->place();
		$this->function->store($present, 0);
		$drop = $this->declarations->destructors[$type->name] ?? null;
		$cleanup = null;
		if ($drop !== null) {
			$this->function->destructors[$drop->record] = $drop;
			$cleanup = new lowered_cleanup_local($drop, $payload, present: $present);
			$this->function->instructions[] = $cleanup;
			++$this->next_guard;
		}
		$slot = $this->optional_records[spl_object_id($local)] = new lowered_optional_record($payload, $present, $cleanup);
		if ($local->initialization() !== value_conversion::empty_carrier || !$local->initializer instanceof ast_keyword_expression) {
			$this->write_optional_record($slot, $local->initializer, $local->initialization());
		}
	}

	private function optional_record_binding(ast_local_declaration $local): lowered_optional_record
	{
		return $this->optional_records[spl_object_id($local)] ?? Scalar_Lowering::unsupported($local);
	}

	private function optional_record_operand(ast_expression $source): lowered_optional_record
	{
		if (!$source instanceof ast_name_expression || !$source->local_binding() instanceof ast_local_declaration) {
			Scalar_Lowering::unsupported($source);
		}
		return $this->optional_record_binding($source->local_binding());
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
			if ($from === $slot) return;
			$this->begin_flow();
			$copy = $this->label('optional_present');
			$reset = $this->label('optional_absent');
			$done = $this->label('optional_copied');
			$this->function->instructions[] = new lowered_branch('ne', $this->function->load($from->present), 0, $copy, $reset);
			$this->function->instructions[] = $copy;
			$this->scoped(function () use ($slot, $from) {
				$stage = $this->record_layout_slot($this->function->layouts[$slot->payload->type]);
				$this->copy_record($stage, $from->payload);
				$this->publish_optional_record($slot, $stage);
			});
			$this->jump($done);
			$this->function->instructions[] = $reset;
			$this->scoped(fn() => $this->reset_optional_record($slot));
			$this->function->instructions[] = $done;
		});
	}

	/** Commit using nonthrowing scalar copies and string moves. Staging owns no authored cleanup. */
	private function publish_optional_record(lowered_optional_record $slot, scalar_place $stage): void
	{
		$this->retire_optional_record($slot);
		$this->copy_record($slot->payload, $stage, move_strings: true);
		$this->function->store($slot->present, 1);
	}

	/** Extract a copy, or construct only the selected fallback for a local coalescing expression. */
	private function initialize_from_optional_record(scalar_place $target, ast_expression $source): bool
	{
		if ($source->type_def() instanceof nullable_record_type_definition) {
			$slot = $this->optional_record_operand($source);
			$this->function->define(scalar_opcode::carrier_checked, [$this->function->load($slot->present), 0]);
			$this->copy_record($target, $slot->payload);
			return true;
		}
		if (!$source instanceof ast_binary_expression || $source->operator !== binary_operator::coalesce
			|| !$source->left->type_def() instanceof nullable_record_type_definition) return false;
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
		return true;
	}
}
