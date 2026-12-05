<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Native bridges for the prepared scalar and binary string runtime publication. */
final class Fresh_Binding
{
	/** Both the runtime generator and module writer use the same signature filter. */
	public static function accepts(runtime_function $binding, int $arity): bool
	{
		if ($arity < $binding->required_parameters || $arity > count($binding->parameters)) return false;
		$int = type_int64::instance();
		$text = type_string::instance();
		foreach (array_slice($binding->parameters, 0, $arity) as $i => $type) {
			if ($type === type_bool::instance() && !$binding->is_reference($i)) continue;
			if ($type !== $int && $type !== $text) return false;
		}
		$result = $binding->return_type_def();
		return $result === $int || $result === type_bool::instance() || $result === $text || $result instanceof type_void;
	}

	/** Encode the native transport so the plan verifier can check the operands. */
	public static function name(runtime_function $binding, int $arity): string
	{
		$types = $binding->return_type_def() === type_string::instance() ? 'a' : '';
		foreach (array_slice($binding->parameters, 0, $arity) as $i => $type) $types .= $type === type_string::instance() || $binding->is_reference($i) ? 'a' : 'i';
		$result = in_array($binding->return_type_def(), [type_int64::instance(), type_bool::instance()], true) ? 'i' : 'v';
		return 'binding_' . $types . '_' . $result . '_' . Llvm_String_Abi::symbol($binding, $arity);
	}

	/** Preserve written order and release owned snapshots after the call or unwind. */
	public static function invoke(Function_Plan $plan, Llvm_Expressions $expressions, ast_call_expression $site): Plan_Value
	{
		$binding = $site->runtime_binding();
		$inputs = $site->runtime_operands();
		$arity = count($inputs);
		$depth = count($plan->life->live);
		$args = [];
		foreach ($inputs as $i => $input) {
			$slot = $site->named->slots[$i] ?? $i;
			$type = $binding->parameters[$slot];
			if ($input->type_def() !== $type) Function_Plan::unsupported($input);
			if ($binding->is_reference($slot)) {
				if (!$input instanceof ast_name_expression) Function_Plan::unsupported($input);
				$args[$slot] = $plan->address($input->local_binding());
			} elseif ($type === type_string::instance() && $input instanceof ast_name_expression && $i === $arity - 1) {
				$args[$slot] = $plan->address($input->local_binding());
			} else {
				$args[$slot] = $expressions->operand($input);
				if ($type === type_string::instance()) $plan->life->own($args[$slot], $plan);
			}
		}
		ksort($args);
		$result = null;
		$type = $binding->return_type_def();
		if ($type === type_string::instance()) {
			$value = Llvm_Strings::slot($plan, $expressions->layout($type));
			array_unshift($args, $value);
		} elseif (Llvm_Contracts::word($type)) $value = $result = $plan->temporary(Plan_Kind::integer);
		else $value = new Plan_Value(Plan_Kind::integer, '0');
		$plan->life->invoke($plan, new Plan_Native(self::name($binding, $arity), $args, $result));
		$plan->life->close($plan, $depth);
		return $value;
	}
}
