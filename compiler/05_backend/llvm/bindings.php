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
		foreach (array_slice($binding->parameters, 0, $arity) as $i => $type) {
			if ($type === type_bool::instance() && !$binding->is_reference($i)) continue;
			if ($type !== $int && $type !== type_float64::instance() && $type !== type_uint32::instance() && !Native_Layout::managed($type)) return false;
		}
		$result = $binding->return_type_def();
		return $result === $int || $result === type_float64::instance() || $result === type_uint32::instance() || $result === type_bool::instance() || Native_Layout::managed($result) || $result instanceof type_void;
	}

	/** Encode the native transport so the plan verifier can check the operands. */
	public static function name(runtime_function $binding, int $arity): string
	{
		$types = Native_Layout::managed($binding->return_type_def()) ? 'a' : '';
		foreach (array_slice($binding->parameters, 0, $arity) as $i => $type) $types .= Native_Layout::managed($type) || $binding->is_reference($i) ? 'a' : match ($type) {
			type_float64::instance() => 'f', type_uint32::instance() => 'u', default => 'i',
		};
		$result = in_array($binding->return_type_def(), [type_int64::instance(), type_bool::instance()], true) ? 'i' : match ($binding->return_type_def()) {
			type_float64::instance() => 'f', type_uint32::instance() => 'u', default => 'v',
		};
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
			$conversion = $site->conversion($i);
			if ($slot === 0 && $binding->receiver_method && $type instanceof type_exception
				&& $input->type_def() instanceof shared_record_type_definition && $input->type_def()->payload->exception_descendant()) {
				$args[$slot] = $expressions->converted($input, value_conversion::require_owner_view, $expressions->layout($type));
				$plan->life->own($args[$slot], $plan);
				continue;
			}
			if ($conversion === value_conversion::identity && $input->type_def() !== $type) Function_Plan::unsupported($input);
			$place = $input instanceof ast_name_expression && ($input->local_binding() !== null || $input->declaration() instanceof ast_global_declaration);
			if ($binding->is_reference($slot) || ($slot === 0 && $binding->receiver_method && $place)
				|| ($place && $conversion === value_conversion::identity && Native_Layout::managed($type) && $i === $arity - 1)) {
				if (!$place || $conversion !== value_conversion::identity) Function_Plan::unsupported($input);
				$args[$slot] = $input->local_binding() !== null ? $plan->address($input->local_binding()) : $expressions->global_place($input);
			} else {
				$args[$slot] = $expressions->to_type($input, $conversion, $type);
				if (Native_Layout::managed($type)) $plan->life->own($args[$slot], $plan);
			}
		}
		ksort($args);
		$result = null;
		$type = $binding->return_type_def();
		if (Native_Layout::managed($type)) {
			$value = $expressions->layout($type)->slot($plan);
			array_unshift($args, $value);
		} elseif (Plan_Kind::scalar($type) !== Plan_Kind::integer) $value = $result = $plan->temporary(Plan_Kind::scalar($type));
		elseif (Llvm_Contracts::word($type)) $value = $result = $plan->temporary(Plan_Kind::integer);
		else $value = new Plan_Value(Plan_Kind::integer, '0');
		$plan->life->invoke($plan, new Plan_Native(self::name($binding, $arity), $args, $result));
		$plan->life->close($plan, $depth);
		return $value;
	}
}
