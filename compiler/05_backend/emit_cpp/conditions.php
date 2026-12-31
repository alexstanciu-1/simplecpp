<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Render sequenced boolean regions using C++ short-circuit evaluation. */
trait Cpp_Conditions
{
	private function logical(structured_logical $test): string
	{
		$left = $this->condition_operand($test->left, $test->and ? $test->rhs : $test->yes, $test->and ? $test->no : $test->rhs);
		$right = $this->condition_operand($test->right, $test->yes, $test->no);
		return $left . ($test->and ? ' && ' : ' || ') . $right;
	}

	/** @param object[] $steps Keep multi-effect leaves sequenced in their own lexical scope. */
	private function condition_operand(array $steps, lowered_label $yes, lowered_label $no): string
	{
		if (count($steps) === 1 && $steps[0] instanceof structured_logical) return '(' . $this->logical($steps[0]) . ')';
		$branch = $steps[count($steps) - 2] ?? null;
		if ($steps[0] instanceof lowered_region && end($steps) === lowered_scope::leave
			&& $branch instanceof lowered_branch && $branch->yes === $yes && $branch->no === $no) {
			$prefix = array_slice($steps, 1, -2);
			$inline = [];
			foreach ($prefix as $v) {
				if ($v instanceof lowered_cleanup_edge) $v = $v->step;
				if ($v instanceof scalar_load && $v->place->type === 'i64') $inline[$v->result] = $v->place->name;
				elseif (count($prefix) === 1 && $v instanceof scalar_instruction && $v->op === scalar_opcode::call
					&& $v->indirect === null && $v->callee->return_origin === null && $v->callee->output === 'i64'
					&& (($branch->left === $v->result && is_int($branch->right)) || ($branch->right === $v->result && is_int($branch->left)))) {
					$inline[$v->result] = 'fn_' . $v->callee->name . '(' . implode(', ', array_map($this->value(...), $v->arguments)) . ')';
				} else break;
			}
			if (count($inline) === count($prefix)) return $this->comparison($branch, $inline);
		}
		return "([&]() -> bool {\n" . $this->steps($steps) . "$yes->name: return true;\n$no->name: return false;\n}())";
	}
}
