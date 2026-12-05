<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Evaluate operands and field projections into one function plan. */
final class Llvm_Expressions implements Ownership_Backend
{
	public function __construct(private Function_Plan $plan, private Llvm_Contracts $contracts)
	{
	}

	public function read_operand(ast_expression $source): Plan_Value
	{
		return $this->operand($source);
	}

	public function capture_owner(ast_name_expression $source): Plan_Value
	{
		return $this->receiver($source, true);
	}

	public function invoke_selected(ast_function_declaration $method, mixed $receiver, mixed $argument): Plan_Value
	{
		$value = $this->plan->temporary(Plan_Kind::integer);
		$this->plan->life->invoke($this->plan, new Plan_Call($value, $this->contracts->signature($method), [$argument, $receiver]));
		return $value;
	}

	public function store_and_return(ast_field_expression $target, mixed $value): void
	{
		$slot = $this->projection($target);
		$this->plan->steps[] = new Plan_Store($value, $slot);
		$this->plan->life->close($this->plan, 0);
		$this->plan->steps[] = new Plan_Return($value);
	}

	/** Honor prepared empty and required-owner conversions at every transport boundary. */
	public function converted(ast_expression $source, int $conversion, Plain_Layout|Owner_Layout|null $layout, bool $initialize = false): Plan_Value
	{
		if ($conversion === value_conversion::identity) return $this->operand($source, $initialize);
		if (!$layout instanceof Owner_Layout) Function_Plan::unsupported($source);
		if ($conversion === value_conversion::empty_owner && $source instanceof ast_keyword_expression) return new Plan_Value(Plan_Kind::record, 'null', $layout);
		if ($conversion !== value_conversion::require_owner) Function_Plan::unsupported($source);
		$value = $this->operand($source);
		$this->plan->life->invoke($this->plan, new Plan_Native('require', [$value], $this->plan->temporary(Plan_Kind::address)));
		return $value;
	}

	public function layout(type_definition $type): Plain_Layout|Owner_Layout|null
	{
		return $this->contracts->layout($type);
	}

	/** Capture operands at their evaluation points before planning any later effects. */
	public function operand(ast_expression $expression, bool $initialize = false): Plan_Value
	{
		$type = $expression->type_def();
		$layout = $type === type_int64::instance() ? null : $this->contracts->layout($type);
		if (!$type instanceof type_void && $layout === null && $type !== type_int64::instance()) Function_Plan::unsupported($expression);
		if ($expression instanceof ast_ownership_expression && $layout instanceof Owner_Layout) return Llvm_Handles::observe($this->plan, $this, $expression, $layout);
		if ($expression instanceof ast_call_expression && $expression->runtime_binding() !== null && !$layout instanceof Plain_Layout) {
			return Llvm_Handles::integer($this->plan, $this, $expression, $layout);
		}
		if ($layout instanceof Owner_Layout && $expression instanceof ast_struct_default) return new Plan_Value(Plan_Kind::record, 'null', $layout);
		if ($type instanceof shared_record_type_definition && ($expression instanceof ast_new_expression || ($expression instanceof ast_call_expression && $expression->constructed_record() !== null))) {
			return Llvm_Owners::construct($this->plan, $this, $this->contracts, $expression);
		}
		if ($expression instanceof ast_struct_default && $layout !== null) {
			$defaults = $layout->defaults();
			return new Plan_Value(Plan_Kind::record, $defaults, $layout);
		}
		if ($expression instanceof ast_field_expression && $expression->is_dynamic_key()) Function_Plan::unsupported($expression);
		if ($expression instanceof ast_field_expression) return Llvm_Owners::copy($this->plan, $this->projection($expression));
		if ($expression instanceof ast_integer_expression) return new Plan_Value(Plan_Kind::integer, (string)$expression->integer());
		if ($expression instanceof ast_name_expression) return Llvm_Owners::copy($this->plan, $this->plan->address($expression->local_binding()));
		if ($expression instanceof ast_binary_expression) return $this->binary($expression, Plan_Kind::integer);
		if (!$expression instanceof ast_call_expression || !$expression->has_direct_signature()
			|| $expression->runtime_binding() !== null
			|| !($function = $expression->implementation()) instanceof ast_function_declaration
			|| count($expression->arguments) !== count($function->parameters) || $expression->unpacked) Function_Plan::unsupported($expression);
		$depth = count($this->plan->life->live);
		if (!$function->has_receiver() && $expression->expression_qualified()) Function_Plan::unsupported($expression);
		if ($function->has_receiver() && Ownership_Walk::supports_receiver($expression, $function)) {
			$value = Ownership_Walk::selected($expression, $function, $this);
			$this->plan->life->close($this->plan, $depth);
			return $value;
		}
		$receiver = $function->has_receiver() ? $this->receiver($expression->receiver, true) : null;
		$value = Llvm_Calls::plan($this->plan, $this, $this->contracts->signature($function), $expression, $initialize, $receiver);
		$this->plan->life->close($this->plan, $depth);
		return $value;
	}

	/** Pin an effectful receiver before evaluating arguments or the assignment RHS. */
	private function receiver(ast_expression $expression, bool $pin): Plan_Value
	{
		if ($expression instanceof ast_this_expression) return $this->plan->receiver;
		if (!$expression instanceof ast_name_expression) Function_Plan::unsupported($expression);
		$slot = $this->plan->address($expression->local_binding());
		if (!$slot->layout instanceof Owner_Layout) return $slot;
		if (!$expression->type_def() instanceof shared_record_type_definition) Function_Plan::unsupported($expression);
		$value = $pin ? Llvm_Owners::copy($this->plan, $slot) : $this->plan->read($slot);
		if ($pin) Llvm_Owners::stage($this->plan, $value);
		$root = $this->plan->temporary(Plan_Kind::address, $this->contracts->layout($expression->type_def()->payload));
		$this->plan->life->invoke($this->plan, new Plan_Native('require', [$value], $root));
		return $root;
	}

	/** Project a field through a checked receiver. */
	public function projection(ast_field_expression $field, bool $pin = false): Plan_Value
	{
		$root = $this->receiver($field->receiver, $pin);
		$index = array_search($field->field, array_keys($root->layout?->fields ?? []), true);
		if ($index === false) Function_Plan::unsupported($field);
		$address = $this->plan->temporary(Plan_Kind::address, $root->layout->members[$index] ?? null);
		$this->plan->steps[] = new Plan_Field($address, $root, $index);
		return $address;
	}

	/** Only direct identity-converted integer operations are admitted by this pattern. */
	public function binary(ast_binary_expression $expression, Plan_Kind $kind): Plan_Value
	{
		if ($expression->execution_type() !== type_int64::instance() || $expression->left_conversion !== value_conversion::identity
			|| $expression->right_conversion !== value_conversion::identity
			|| ($expression instanceof ast_key_comparison && $expression->tests_key())) Function_Plan::unsupported($expression);
		if ($expression->operator === binary_operator::divide && $kind === Plan_Kind::integer) {
			$args = [$this->operand($expression->left), $this->operand($expression->right)];
			$result = $this->plan->temporary($kind);
			$this->plan->life->invoke($this->plan, new Plan_Native('divide', $args, $result));
			return $result;
		}
		$op = match ($expression->operator) {
			binary_operator::add => 'add', binary_operator::subtract => 'sub', binary_operator::multiply => 'mul',
			binary_operator::less => 'slt', binary_operator::less_equal => 'sle',
			binary_operator::greater => 'sgt', binary_operator::greater_equal => 'sge',
			binary_operator::identical, binary_operator::equal => 'eq',
			binary_operator::not_identical, binary_operator::not_equal => 'ne',
			default => Function_Plan::unsupported($expression),
		};
		if (in_array($op, ['add', 'sub', 'mul'], true) !== ($kind === Plan_Kind::integer)) Function_Plan::unsupported($expression);
		$left = $this->operand($expression->left);
		$right = $this->operand($expression->right);
		$result = $this->plan->temporary($kind);
		$this->plan->steps[] = new Plan_Binary($result, $op, $left, $right);
		return $result;
	}
}
