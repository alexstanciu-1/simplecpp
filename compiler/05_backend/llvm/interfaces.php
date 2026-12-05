<?php

declare(strict_types=1);
namespace scpp\compiler;

/** An interface view owns one concrete allocation and borrows its immutable method table. */
final class Interface_Layout extends Native_Layout
{
	/** PROPERTIES */
	/** @var array<string,ast_function_declaration> Stable slot order. */
	public readonly array $methods;

	/** CONSTRUCTOR */
	public function __construct(public readonly ast_record_declaration $contract)
	{
		parent::__construct('interface', 16);
		$methods = $contract->methods;
		ksort($methods, SORT_STRING);
		$this->methods = $methods;
	}

	/** METHODS */
	public function table(ast_record_declaration $concrete): string
	{
		return 'interface_' . bin2hex($concrete->symbol_key()) . '_' . bin2hex($this->contract->symbol_key());
	}

	/** Transfer the concrete strong reference into a new interface view. */
	public function convert(Function_Plan $plan, Llvm_Expressions $expressions, ast_expression $source, int $conversion): Plan_Value
	{
		if ($conversion === value_conversion::empty_owner && $source instanceof ast_keyword_expression) {
			$slot = $this->slot($plan);
			$plan->steps[] = new Plan_Native('interface_default', [$slot]);
			return $slot;
		}
		if ($conversion === value_conversion::require_owner && $expressions->layout($source->type_def()) === $this) {
			$slot = $expressions->operand($source);
			$depth = count($plan->life->live);
			$plan->life->own($slot, $plan);
			$plan->life->invoke($plan, new Plan_Native('interface_require', [$slot], $plan->temporary(Plan_Kind::address)));
			$plan->life->close($plan, $depth, false);
			return $slot;
		}
		if (in_array($conversion, [value_conversion::owner_view, value_conversion::require_owner_view], true)
			&& ($type = $source->type_def()) instanceof shared_record_type_definition && $type->payload->declaration->kind === record_kind::class_type) {
			$value = $expressions->operand($source);
			if ($conversion === value_conversion::require_owner_view) $plan->life->invoke($plan, new Plan_Native('require', [$value], $plan->temporary(Plan_Kind::address)));
			$slot = $this->slot($plan);
			$name = $this->table($type->payload->declaration);
			$plan->tables[$name] = true;
			$plan->steps[] = new Plan_Native('interface_init', [$slot, $value, new Plan_Value(Plan_Kind::address, '@' . $name)]);
			return $slot;
		}
		Function_Plan::unsupported($source);
	}

	/** Publish one table per direct implementation; every entry uses the interface's native call transport. */
	public function publish(ast_record_declaration $record, Llvm_Contracts $contracts, Llvm_Writer $writer): string
	{
		$entries = [];
		foreach ($this->methods as $name => $formal) {
			$method = $record->methods[$name] ?? null;
			if ($method === null || $method->is_static) Function_Plan::unsupported($record);
			$target = $contracts->signature($method);
			$expected = $contracts->signature($formal);
			if ($target->returns !== $expected->returns || $target->destination !== $expected->destination
				|| array_column($target->parameters, 'type') !== array_column($expected->parameters, 'type')) Function_Plan::unsupported($method);
			$writer->imports[$target->name] = $target->declaration;
			$entries[] = 'ptr @' . $target->name;
		}
		return '@' . $this->table($record) . ' = constant [' . count($entries) . ' x ptr] [' . implode(', ', $entries) . "]\n";
	}

	/** STATIC METHODS */
	/** Capture the receiver and its dispatch slot before evaluating written arguments. */
	public static function invoke(Function_Plan $plan, Llvm_Expressions $expressions, Llvm_Contracts $contracts, ast_call_expression $expression,
		ast_function_declaration $function, bool $initialize): Plan_Value
	{
		$view = $expressions->operand($expression->receiver);
		if (!$view->layout instanceof Interface_Layout) Function_Plan::unsupported($expression);
		$plan->life->own($view, $plan);
		$abi = $contracts->signature($function);
		$self = $plan->temporary(Plan_Kind::address, $contracts->layout($function->parent->definition));
		$plan->life->invoke($plan, new Plan_Native('interface_require', [$view], $self));
		$index = array_search($function, array_values($view->layout->methods), true);
		if ($index === false) Function_Plan::unsupported($expression);
		$target = $plan->temporary(Plan_Kind::address);
		$plan->steps[] = new Plan_Native('interface_method', [$view, new Plan_Value(Plan_Kind::integer, (string)$index)], $target);
		return Llvm_Calls::plan($plan, $expressions, $abi, $expression, $initialize, $self, $target);
	}
}
