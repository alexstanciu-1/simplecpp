<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Plan evaluation in source order and bind snapshots in formal order. */
final class Llvm_Calls
{
	/** Use the declared transport and select independent destinations before rendering. */
	public static function plan(Function_Plan $plan, Llvm_Expressions $expressions, Function_Abi $abi, ast_call_expression|ast_construction_expression $expression, bool $initialize, ?Plan_Value $receiver = null, ?Plan_Value $target = null): Plan_Value
	{
		$layout = $abi->result->layout;
		$depth = count($plan->life->live);
		$args = self::arguments($plan, $expressions, $abi, $expression);
		if ($receiver !== null) $args[] = $receiver;
		$kind = $abi->result->kind;
		$value = $plan->temporary($kind, $layout);
		if ($kind === Plan_Kind::address) $plan->slots[] = $value;
		$plan->life->invoke($plan, new Plan_Call($value, $abi, array_values($args), $target));
		$plan->life->close($plan, $depth);
		return $kind === Plan_Kind::address && !$initialize && !$layout instanceof Native_Layout && !($layout instanceof Plain_Layout && $layout->address_only) ? $plan->read($value) : $value;
	}

	/** Stage written operands before entering a function or allocating its receiver. @return list<Plan_Value> */
	public static function arguments(Function_Plan $plan, Llvm_Expressions $expressions, Function_Abi $abi, ast_call_expression|ast_construction_expression $expression, ?ast_function_declaration $function = null): array
	{
		$args = [];
		$function ??= $expression->implementation();
		$parameters = $function->parameters;
		foreach (Call_Arguments::evaluation($expression, $parameters) as $i => $parameter) {
			$argument = $expression->arguments[$i] ?? $parameter->default_value;
			$conversion = isset($expression->arguments[$i]) ? $expression->conversion($i) : $parameter->default_conversion();
			$slot = $expression->named->slots[$i] ?? $i;
			if ($abi->parameters[$slot]->kind === Plan_Kind::address && !$abi->parameters[$slot]->snapshot && $conversion !== value_conversion::identity) Function_Plan::unsupported($argument);
			if ($abi->parameters[$slot]->snapshot && $abi->parameters[$slot]->layout instanceof Native_Layout) {
				$args[$slot] = $expressions->converted($argument, $conversion, $abi->parameters[$slot]->layout);
				$plan->life->own($args[$slot], $plan);
			} elseif ($abi->parameters[$slot]->snapshot) {
				$args[$slot] = Llvm_Owners::stage($plan, $expressions->converted($argument, $conversion, $abi->parameters[$slot]->layout));
			} elseif ($abi->parameters[$slot]->kind === Plan_Kind::address && !$abi->parameters[$slot]->indirect) {
				if ($argument instanceof ast_name_expression && $argument->local_binding() !== null) $args[$slot] = $plan->address($argument->local_binding());
				elseif ($argument instanceof ast_field_expression && !$argument->is_dynamic_key()) $args[$slot] = $expressions->projection($argument, true);
				elseif (!isset($expression->arguments[$i])) $args[$slot] = Llvm_Owners::stage($plan, $expressions->operand($argument));
				else Function_Plan::unsupported($argument);
			} elseif ($i === count($parameters) - 1 && $argument instanceof ast_name_expression
				&& $abi->parameters[$slot]->indirect) {
				// No later operand can mutate this value. LLVM byval makes the independent copy at the call.
				$args[$slot] = $plan->address($argument->local_binding());
			} else {
				$input = $expressions->converted($argument, $conversion, $abi->parameters[$slot]->layout);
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
		return array_values($args);
	}
}
