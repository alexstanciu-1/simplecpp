<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Prepared integer owners, observation and explicit transfers. */
final class Llvm_Handles
{
	/** Lock and observation consume a borrowed handle. Dispose temporary sources after selection. */
	public static function observe(Function_Plan $plan, Llvm_Expressions $expressions, ast_ownership_expression $site, Native_Layout|Owner_Layout|Plain_Layout|null $layout): Plan_Value
	{
		$depth = count($plan->life->live);
		$operand = $site->operand;
		$source = $expressions->layout($operand->type_def());
		if ($layout instanceof Interface_Layout || ($layout instanceof Native_Layout && $layout->prefix === 'weak_interface')) {
			if ($site->lock ? !($source instanceof Native_Layout && $source->prefix === 'weak_interface') : !$source instanceof Interface_Layout) Function_Plan::unsupported($site);
			$view = $expressions->operand($operand);
			$plan->life->own($view, $plan);
			$result = $layout->slot($plan);
			$plan->steps[] = new Plan_Native($site->lock ? 'weak_interface_lock' : 'weak_interface_from_view', [$result, $view]);
			$plan->life->close($plan, $depth);
			return $result;
		}
		if (!$source instanceof Owner_Layout || !$layout instanceof Owner_Layout) Function_Plan::unsupported($site);
		if ($operand instanceof ast_name_expression) $input = $plan->read($plan->address($operand->local_binding()));
		else {
			$input = $expressions->operand($operand);
			Llvm_Owners::stage($plan, $input);
		}
		$result = $plan->temporary(Plan_Kind::record, $layout);
		$plan->steps[] = new Plan_Native($site->lock ? 'lock' : 'weak', [$input], $result);
		$plan->life->close($plan, $depth);
		return $result;
	}

	/** An expired observer still carries its control pointer until it is cleared. */
	public static function empty_observer(Function_Plan $plan, Llvm_Expressions $expressions, ast_expression $source): Plan_Value
	{
		$depth = count($plan->life->live);
		$value = $expressions->operand($source);
		Llvm_Owners::stage($plan, $value);
		$empty = $plan->temporary(Plan_Kind::predicate);
		if ($value->layout instanceof Native_Layout && $value->layout->prefix === 'weak_interface') {
			$plan->steps[] = new Plan_Native('weak_interface_empty', [$value], $empty);
		} else $plan->steps[] = new Plan_Owner_Identity($empty, $value, new Plan_Value(Plan_Kind::record, 'null', $value->layout));
		$result = $plan->temporary(Plan_Kind::integer);
		$plan->steps[] = new Plan_Unary($result, 'zext', $empty);
		$plan->life->close($plan, $depth);
		return $result;
	}

	/** Admit the concrete published int64 operations only. */
	public static function integer(Function_Plan $plan, Llvm_Expressions $expressions, ast_call_expression $site, ?Owner_Layout $layout): Plan_Value
	{
		$binding = $site->runtime_binding();
		$name = $binding->name();
		$args = $site->runtime_operands();
		if ($layout && in_array($name, ['make_shared', 'make_unique'], true) && $site->type_def() instanceof integer_owner_type) {
			$number = $expressions->operand($args[0]);
			$result = $plan->temporary(Plan_Kind::record, $layout);
			$plan->life->invoke($plan, new Plan_Native('integer', [$number], $result));
			return $result;
		}
		if (!isset($args[0]) || !$args[0] instanceof ast_name_expression || !$args[0]->type_def() instanceof integer_owner_type) Function_Plan::unsupported($site);
		$slot = $plan->address($args[0]->local_binding());
		if ($name === 'move' && $layout === $slot->layout) {
			$result = $plan->read($slot);
			$plan->steps[] = new Plan_Store(new Plan_Value(Plan_Kind::record, 'null', $layout), $slot);
			return $result;
		}
		if (!in_array($name, ['get', 'set'], true)) Function_Plan::unsupported($site);
		$number = $name === 'set' ? $expressions->operand($args[1]) : null;
		$address = $plan->temporary(Plan_Kind::address);
		$plan->life->invoke($plan, new Plan_Native('require', [$plan->read($slot)], $address));
		if ($number === null) return $plan->read($address);
		$plan->steps[] = new Plan_Store($number, $address);
		return new Plan_Value(Plan_Kind::integer, '0');
	}
}
