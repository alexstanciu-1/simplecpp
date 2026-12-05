<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Prepared integer owners, observation and explicit transfers. */
final class Llvm_Handles
{
	/** Lock and observation consume a borrowed handle. Dispose temporary sources after selection. */
	public static function observe(Function_Plan $plan, Llvm_Expressions $expressions, ast_ownership_expression $site, Owner_Layout $layout): Plan_Value
	{
		$depth = count($plan->life->live);
		$operand = $site->operand;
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
