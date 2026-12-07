<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Select IEEE binary64 operations and the language's checked division helper. */
final class Llvm_Floating
{
	/** Evaluate both converted operands once before performing the selected operation. */
	public static function binary(Function_Plan $plan, Llvm_Expressions $expressions, ast_binary_expression $expression, Plan_Kind $kind): Plan_Value
	{
		$left = $expressions->converted($expression->left, $expression->left_conversion, null);
		$right = $expressions->converted($expression->right, $expression->right_conversion, null);
		return self::calculate($plan, $expression, $expression->operator, $kind, $left, $right);
	}

	/** Apply the prepared binary operation to two captured binary64 values. */
	public static function calculate(Function_Plan $plan, ast_node $site, binary_operator $operator, Plan_Kind $kind, Plan_Value $left, Plan_Value $right): Plan_Value
	{
		if ($left->kind !== Plan_Kind::floating || $right->kind !== Plan_Kind::floating) Function_Plan::unsupported($site);
		$op = match ($operator) {
			binary_operator::add => 'fadd', binary_operator::subtract => 'fsub', binary_operator::multiply => 'fmul',
			binary_operator::divide => 'float_divide',
			binary_operator::equal, binary_operator::identical => 'oeq', binary_operator::not_equal, binary_operator::not_identical => 'une',
			binary_operator::less => 'olt', binary_operator::less_equal => 'ole', binary_operator::greater => 'ogt', binary_operator::greater_equal => 'oge',
			default => Function_Plan::unsupported($site),
		};
		$result = $plan->temporary($kind === Plan_Kind::predicate ? $kind : Plan_Kind::floating);
		if ($op === 'float_divide') $plan->life->invoke($plan, new Plan_Native($op, [$left, $right], $result));
		else $plan->steps[] = new Plan_Binary($result, $op, $left, $right);
		return $result;
	}
}
