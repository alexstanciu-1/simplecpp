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
		foreach ($contract->definition->interface_requirements() as $method) $methods[$method->short_name] ??= $method;
		ksort($methods, SORT_STRING);
		$this->methods = $methods;
	}

	/** METHODS */
	public function table(ast_record_declaration $concrete): string
	{
		return 'interface_' . bin2hex($concrete->symbol_key()) . '_' . bin2hex($this->contract->symbol_key());
	}

	public function tag(): string
	{
		return 'interface_tag_' . bin2hex($this->contract->symbol_key());
	}

	private function tag_operand(Function_Plan $plan): Plan_Value
	{
		$name = $this->tag();
		$plan->globals[$name] = "@$name = external constant i8\n";
		return new Plan_Value(Plan_Kind::address, '@' . $name);
	}

	/** Select the destination method table from the same concrete object. */
	public function select(Function_Plan $plan, Plan_Value $source, View_Result $ownership, bool $required): Plan_Value
	{
		$key = $this->tag_operand($plan);
		$from_owner = $source->layout instanceof Owner_Layout;
		if ($ownership === View_Result::observe) {
			$result = $plan->temporary(Plan_Kind::integer);
			$plan->steps[] = new Plan_Native($from_owner ? 'record_supports_interface' : 'interface_supports', [$source, $key], $result);
		} else {
			$result = $this->slot($plan);
			$plan->life->invoke($plan, new Plan_Native($from_owner ? 'record_select_interface' : 'interface_select', [$result, $source, $key, new Plan_Value(Plan_Kind::integer, $required ? '1' : '0'), new Plan_Value(Plan_Kind::integer, $ownership === View_Result::acquire ? '1' : '0')]));
		}
		return $result;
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
		$type = $source->type_def();
		if ($type instanceof intersection_type_definition) $type = $type->base;
		if (in_array($conversion, [value_conversion::owner_view, value_conversion::require_owner_view, value_conversion::intersection_base, value_conversion::intersection_capability], true)
			&& $type instanceof shared_record_type_definition) {
			return Owning_View::implicit($source, $conversion, function(View_Input $input, View_Result $result, bool $required) use ($plan, $expressions, $source, $type): Plan_Value {
				$value = $expressions->view_operand($source, $input);
				$depth = count($plan->life->live);
				if ($input === View_Input::owned_value) Llvm_Owners::stage($plan, $value);
				if ($required) $plan->life->invoke($plan, new Plan_Native($value->layout instanceof self ? 'interface_require' : 'require', [$value], $plan->temporary(Plan_Kind::address)));
				if ($type->payload->exception_descendant()) {
					$name = $this->table($type->payload->declaration);
					$plan->tables[$name] = true;
					if ($result === View_Result::acquire) $plan->steps[] = new Plan_Native('retain', [$value]);
					$slot = $this->slot($plan);
					$plan->steps[] = new Plan_Native('interface_init', [$slot, $value, new Plan_Value(Plan_Kind::address, '@' . $name)]);
				} else $slot = $this->select($plan, $value, $result, required: false);
				$plan->life->close($plan, $depth, false);
				return $slot;
			});
		}
		Function_Plan::unsupported($source);
	}

	/** Publish one table per direct implementation; every entry uses the interface's native call transport. */
	public function publish(ast_record_declaration $record, Llvm_Contracts $contracts, Llvm_Writer $writer, string $directory): string
	{
		$entries = [];
		foreach ($this->methods as $name => $formal) {
			$owner = $record->definition;
			do {
				$method = $owner->declaration->methods[$name] ?? null;
			} while ($method === null && ($owner = $owner->base()) !== null);
			if ($record->is_abstract && ($method === null || $method->is_abstract)) {
				$entries[] = 'ptr null';
				continue;
			}
			if ($method === null || $method->is_static) Function_Plan::unsupported($record);
			$target = $contracts->signature($method);
			$expected = $contracts->signature($formal);
			if ($target->returns !== $expected->returns || $target->destination !== $expected->destination
				|| array_column($target->parameters, 'type') !== array_column($expected->parameters, 'type')) Function_Plan::unsupported($method);
			$writer->imports[$target->name] = $target->declaration;
			$entries[] = 'ptr @' . $target->name;
		}
		$name = $this->table($record);
		$methods = "@{$name}_methods = private constant [" . count($entries) . ' x ptr] [' . implode(', ', $entries) . "]\n";
		return $methods . "@$name = constant { ptr, ptr } { ptr @$directory, ptr @{$name}_methods }\n";
	}

	/** STATIC METHODS */
	/** Visit each reachable interface once, including a common ancestor of multiple direct interfaces. @return array<string,self> */
	public static function implemented(record_type_definition $record): array
	{
		$views = [];
		$pending = [];
		do {
			array_push($pending, ...$record->interfaces());
		} while (($record = $record->base()) !== null);
		while ($pending) {
			$type = array_pop($pending);
			if (isset($views[$type->name])) continue;
			$views[$type->name] = new self($type->declaration);
			array_push($pending, ...$type->interfaces());
		}
		return $views;
	}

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
		$index = array_search($function->short_name, array_keys($view->layout->methods), true);
		if ($index === false) Function_Plan::unsupported($expression);
		$target = $plan->temporary(Plan_Kind::address);
		$plan->steps[] = new Plan_Native('interface_method', [$view, new Plan_Value(Plan_Kind::integer, (string)$index)], $target);
		return Llvm_Calls::plan($plan, $expressions, $abi, $expression, $initialize, $self, $target);
	}
}
