<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Start a lexical record object before constructing its owned members. */
final readonly class lowered_record_begin implements lowered_operation
{
	public function __construct(public scalar_place $slot) {}
	public function may_throw(): bool { return false; }
}

/** Default construct one owning member in storage already supplied by its record. */
final readonly class lowered_member_init implements lowered_operation
{
	public function __construct(public scalar_place $slot) {}
	public function may_throw(): bool { return false; }
}

/** Member-wise lifetime and copy operations for inline records with collection storage. */
trait Lowered_Record_Values
{
	private function record_slot(record_type_definition $type): scalar_place
	{
		$layout = $this->declarations->layout($type, $this->function, true);
		$slot = $this->function->place($layout->name);
		$this->function->instructions[] = new lowered_record_begin($slot);
		$this->begin_record_members($slot, $layout);
		return $slot;
	}

	private function begin_record_members(scalar_place $slot, lowered_layout $layout): void
	{
		foreach ($layout->fields as $field => $kind) {
			if (($nested = $this->function->layouts[$kind] ?? null)?->managed_value) {
				$this->begin_record_members($this->function->field($slot, $field), $nested);
				continue;
			}
			if (!in_array($kind, ['shared', 'string', 'vector', 'vector_string', ...lowered_layout::HASH_MEMBERS], true)) continue;
			$member = $this->function->field($slot, $field);
			$this->function->instructions[] = $kind === 'shared' ? new lowered_empty_field($member) : new lowered_member_init($member);
			$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::from($kind), $member);
			++$this->next_guard;
		}
	}

	private function copy_record(scalar_place $target, scalar_place $source): void
	{
		foreach ($this->function->layouts[$target->type]->fields as $field => $kind) {
			$to = $this->function->field($target, $field);
			$from = $this->function->field($source, $field);
			if ($kind === 'shared') $this->function->instructions[] = new lowered_owner_write($to, owner_opcode::retain, $from, null, false);
			elseif ($kind === 'string') $this->function->instructions[] = new lowered_string_transfer(string_transfer::replace, $to, $from);
			elseif (in_array($kind, ['vector', 'vector_string', ...lowered_layout::HASH_MEMBERS], true)) $this->function->define(scalar_opcode::collection_assign, [$to, $from]);
			elseif (($this->function->layouts[$kind] ?? null)?->managed_value) $this->copy_record($to, $from);
			else $this->function->store($to, $this->function->load($from));
		}
	}

	/** The caller owns a direct call's result storage even if argument evaluation unwinds. */
	private function record_source(ast_expression $source): scalar_place
	{
		if ($source instanceof ast_name_expression || $source instanceof ast_field_expression || $source instanceof ast_this_expression) return $this->reference($source);
		$slot = $this->record_slot($source->type_def());
		if ($source instanceof ast_call_expression) $this->call($source, $slot);
		elseif ($source instanceof ast_struct_default) $this->initialize_record($slot, $source);
		else Scalar_Lowering::unsupported($source);
		return $slot;
	}
}
