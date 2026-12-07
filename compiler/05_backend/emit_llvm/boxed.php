<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Emit operations over the runtime's concrete mixed and dynamic storage. */
trait Llvm_Boxes
{
	private function box_instruction(scalar_instruction $step, Llvm_Control $flow, array $actions): string
	{
		$type = $step->arguments[0]->type;
		$name = 'scpp_' . $type . '_' . $step->op->name;
		$returns = $step->result !== '';
		$output = $returns ? 'i64' : 'void';
		$types = $args = [];
		foreach ($step->arguments as $v) {
			$types[] = $t = $v instanceof scalar_place ? 'ptr' : 'i64';
			$args[] = $t . ' ' . self::operand($v);
		}
		$this->scalar_helpers[$name] = "declare $output @$name(" . implode(', ', $types) . ")\n";
		$this->scalar_helpers[$type] = "declare void @scpp_{$type}_drop(ptr)\n";
		return $flow->call("$output @$name(" . implode(', ', $args) . ')', $returns ? $step->result : '', $actions);
	}
}
