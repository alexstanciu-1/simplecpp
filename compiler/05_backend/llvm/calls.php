<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Plan evaluation in source order and bind snapshots in formal order. */
final class Llvm_Calls
{
	/** Use the declared transport and select independent destinations before rendering. */
	public static function plan(Function_Plan $plan, Llvm_Expressions $expressions, Function_Abi $abi, ast_call_expression $expression, bool $initialize): Plan_Value
	{
		$layout = $abi->result->layout;
		$args = [];
		foreach ($expression->arguments as $i => $argument) {
			$slot = $expression->named->slots[$i] ?? $i;
			if ($expression->conversion($i) !== value_conversion::identity) Function_Plan::unsupported($argument);
			if ($abi->parameters[$slot]->kind === Plan_Kind::address && !$abi->parameters[$slot]->indirect) {
				if (!$argument instanceof ast_name_expression) Function_Plan::unsupported($argument);
				$args[$slot] = $plan->address($argument->local_binding());
			} elseif ($i === array_key_last($expression->arguments) && $argument instanceof ast_name_expression
				&& $abi->parameters[$slot]->indirect) {
				// No later operand can mutate this value. LLVM byval makes the independent copy at the call.
				$args[$slot] = $plan->address($argument->local_binding());
			} else {
				$input = $expressions->operand($argument);
				if ($abi->parameters[$slot]->indirect) {
					$address = $plan->temporary(Plan_Kind::address, $input->layout);
					$plan->slots[] = $address;
					$plan->steps[] = new Plan_Store($input, $address);
					$input = $address;
				}
				$args[$slot] = $input;
			}
		}
		ksort($args);
		$kind = $abi->result->kind;
		$value = $plan->temporary($kind, $layout);
		if ($kind === Plan_Kind::address) $plan->slots[] = $value;
		$plan->steps[] = new Plan_Call($value, $abi, array_values($args));
		return $kind === Plan_Kind::address && !$initialize ? $plan->read($value) : $value;
	}
}
