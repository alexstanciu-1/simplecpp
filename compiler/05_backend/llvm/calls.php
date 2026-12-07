<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Plan evaluation in source order and bind snapshots in formal order. */
final class Llvm_Calls
{
	/** Use the declared transport and select independent destinations before rendering. @param list<Plan_Value> $captures */
	public static function plan(Function_Plan $plan, Llvm_Expressions $expressions, Function_Abi $abi, ast_call_expression|ast_construction_expression $expression, bool $initialize, ?Plan_Value $receiver = null, ?Plan_Value $target = null, bool $keep_arguments = false, bool $borrow = false, array $captures = [], ast_lambda_expression|callback_type_definition|null $callable = null, ?Plan_Value $owned_target = null): Plan_Value
	{
		$layout = $abi->result->layout;
		$depth = count($plan->life->live);
		$args = self::arguments($plan, $expressions, $abi, $expression, $callable);
		if ($owned_target !== null) {
			$target = $plan->temporary(Plan_Kind::function_pointer);
			$plan->life->invoke($plan, new Plan_Native('callable_require', [$owned_target], $target));
		}
		array_push($args, ...$captures);
		if ($receiver !== null) $args[] = $receiver;
		$kind = $abi->result->kind;
		$value = $plan->temporary($kind, $layout, $abi->result->reference ? $abi->result->scalar : Plan_Kind::integer);
		if ($abi->result->indirect) $plan->slots[] = $value;
		$plan->life->invoke($plan, new Plan_Call($value, $abi, array_values($args), $target));
		if ($abi->result->reference) {
			if (!$borrow) $value = Llvm_Owners::copy($plan, $value);
			if (!$keep_arguments) $plan->life->close($plan, $depth);
			return $value;
		}
		if (!$keep_arguments) $plan->life->close($plan, $depth);
		return $kind === Plan_Kind::address && !$initialize && !$layout instanceof Native_Layout && !($layout instanceof Plain_Layout && $layout->address_only) ? $plan->read($value) : $value;
	}

	/** Stage written operands before entering a function or allocating its receiver. @return list<Plan_Value> */
	public static function arguments(Function_Plan $plan, Llvm_Expressions $expressions, Function_Abi $abi, ast_call_expression|ast_construction_expression|null $expression, ast_function_declaration|ast_lambda_expression|callback_type_definition|null $function = null): array
	{
		$args = [];
		$function ??= $expression->implementation();
		$parameters = $function instanceof callback_type_definition ? $function->inputs : $function->parameters;
		$tail = ($expression->unpacked ?? false) ? null : ($function instanceof callback_type_definition ? $function->variadic_slot : $function->variadic_slot());
		if ($tail !== null) $pack = array_pop($parameters);
		foreach (Call_Arguments::evaluation($expression, $parameters) as $i => $parameter) {
			$type = $parameter instanceof type_definition ? $parameter : $parameter->type_def();
			$argument = Call_Arguments::operand($expression, $i, $parameter, $conversion);
			$slot = $expression->named->slots[$i] ?? $i;
			if ($abi->parameters[$slot]->kind === Plan_Kind::address && !$abi->parameters[$slot]->snapshot && $conversion !== value_conversion::identity) Function_Plan::unsupported($argument);
			if ($abi->parameters[$slot]->snapshot && $abi->parameters[$slot]->layout instanceof Native_Layout) {
				// A temporary supplying the sole directly projected argument spans the call.
				$direct_field = $expression instanceof ast_call_expression && $function instanceof ast_function_declaration && !$function->has_receiver() && count($parameters) === 1
					&& $argument instanceof ast_nullsafe_member && !$argument->has_suffix() && $argument->operand instanceof ast_field_expression
					&& $argument->guarded_member->receiver instanceof ast_call_expression && $conversion === value_conversion::identity;
				$args[$slot] = $direct_field ? $expressions->nullsafe($argument, $abi->parameters[$slot]->layout, true)
					: $expressions->to_type($argument, $conversion, $type);
				$plan->life->own($args[$slot], $plan);
			} elseif ($abi->parameters[$slot]->snapshot) {
				$args[$slot] = Llvm_Owners::stage($plan, $expressions->to_type($argument, $conversion, $type));
			} elseif ($abi->parameters[$slot]->kind === Plan_Kind::address && !$abi->parameters[$slot]->indirect) {
				if ($argument instanceof ast_name_expression && $argument->local_binding() !== null) $args[$slot] = $plan->address($argument->local_binding());
				elseif ($argument instanceof ast_field_expression && !$argument->is_dynamic_key()) $args[$slot] = $expressions->projection($argument, true);
				elseif (!isset($expression->arguments[$i])) $args[$slot] = Llvm_Owners::stage($plan, $expressions->operand($argument));
				else Function_Plan::unsupported($argument);
			} elseif ($tail === null && $i === count($parameters) - 1 && $argument instanceof ast_name_expression
				&& $abi->parameters[$slot]->indirect) {
				// No later operand can mutate this value. LLVM byval makes the independent copy at the call.
				$args[$slot] = $plan->address($argument->local_binding());
			} else {
				$input = $expressions->to_type($argument, $conversion, $type);
				if ($abi->parameters[$slot]->indirect) {
					$address = $plan->temporary(Plan_Kind::address, $input->layout);
					$plan->slots[] = $address;
					$plan->steps[] = new Plan_Store($input, $address);
					$input = $address;
				}
				$args[$slot] = $input;
			}
		}
		if ($tail !== null) {
			$type = $pack instanceof type_definition ? $pack : $pack->type_def();
			$layout = $abi->parameters[$tail]->layout;
			if (!$layout instanceof Native_Layout) Function_Plan::unsupported($expression ?? $function);
			$target = $layout->slot($plan);
			$layout->initialize($plan, $target);
			$plan->life->own($target, $plan);
			foreach (Call_Arguments::pack_elements($expression, $tail) as $conversion => $element) Llvm_Vectors::write($plan, $expressions, $type, $target, $element, $conversion);
			$args[$tail] = $target;
		}
		ksort($args);
		return array_values($args);
	}
}
