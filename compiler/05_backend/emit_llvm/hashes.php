<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Emit operations over the two native integer-value hash specializations. */
trait Llvm_Hashes
{
	private function hash_instruction(scalar_instruction $step, Llvm_Control $flow, array $actions): string
	{
		$table = $step->arguments[0]->type;
		$name = 'scpp_' . $table . '_' . explode('.', $step->op->value)[0];
		$return = $step->result === '' ? 'void' : 'i64';
		$types = $args = [];
		foreach ($step->arguments as $v) {
			$type = $v instanceof scalar_place ? 'ptr' : 'i64';
			$types[] = $type;
			$args[] = $type . ' ' . self::operand($v);
		}
		if ($step->op === scalar_opcode::hash_select && count($args) === 3) {
			$types[] = 'ptr';
			$args[] = 'ptr null';
		}
		if ($table === 'hash_record' && in_array($step->op, [scalar_opcode::hash_insert_record, scalar_opcode::hash_set], true)) {
			$types[] = 'i64';
			$record = $step->arguments[2]->type;
			$args[] = "i64 ptrtoint (ptr getelementptr (%$record, ptr null, i32 1) to i64)";
			$types[] = 'ptr';
			$args[] = $step->record_drop === null ? 'ptr null' : 'ptr @drop_' . $step->record_drop->record;
		}
		$this->scalar_helpers[$name] = "declare $return @$name(" . implode(', ', $types) . ")\n";
		$this->scalar_helpers[$table] = "declare void @scpp_{$table}_drop(ptr) nounwind\n";
		return $flow->call("$return @$name(" . implode(', ', $args) . ')', $step->result, $actions);
	}
}
