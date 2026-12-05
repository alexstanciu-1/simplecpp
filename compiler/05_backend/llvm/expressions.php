<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Evaluate operands and field projections into one function plan. */
final class Llvm_Expressions
{
	public function __construct(private Function_Plan $plan, private Llvm_Contracts $contracts)
	{
	}

	/** Capture operands at their evaluation points before planning any later effects. */
	public function operand(ast_expression $expression, bool $initialize = false): Plan_Value
	{
		$type = $expression->type_def();
		$layout = $type instanceof record_type_definition ? $this->contracts->layout($type) : null;
		if ($layout === null && $type !== type_int64::instance()) Function_Plan::unsupported($expression);
		if ($expression instanceof ast_struct_default && $layout !== null) {
			$defaults = '{ i64 ' . implode(', i64 ', $layout->fields) . ' }';
			return new Plan_Value(Plan_Kind::record, $defaults, $layout);
		}
		if ($expression instanceof ast_field_expression) return $this->plan->read($this->projection($expression));
		if ($expression instanceof ast_integer_expression) return new Plan_Value(Plan_Kind::integer, (string)$expression->integer());
		if ($expression instanceof ast_name_expression) return $this->plan->read($this->plan->address($expression->local_binding()));
		if ($expression instanceof ast_binary_expression) return $this->binary($expression, Plan_Kind::integer);
		if (!$expression instanceof ast_call_expression || !$expression->has_direct_signature()
			|| $expression->runtime_binding() !== null || $expression->expression_qualified()
			|| !($function = $expression->implementation()) instanceof ast_function_declaration
			|| count($expression->arguments) !== count($function->parameters) || $expression->unpacked) Function_Plan::unsupported($expression);
		return Llvm_Calls::plan($this->plan, $this, $this->contracts->signature($function), $expression, $initialize);
	}

	/** Project only a named plain record. Its fields are independent, naturally aligned integers. */
	public function projection(ast_field_expression $field): Plan_Value
	{
		if (!$field->receiver instanceof ast_name_expression) Function_Plan::unsupported($field);
		$root = $this->plan->address($field->receiver->local_binding());
		$index = array_search($field->field, array_keys($root->layout?->fields ?? []), true);
		if ($index === false) Function_Plan::unsupported($field);
		$address = $this->plan->temporary(Plan_Kind::address);
		$this->plan->steps[] = new Plan_Field($address, $root, $index);
		return $address;
	}

	/** Only direct identity-converted integer operations are admitted by this pattern. */
	public function binary(ast_binary_expression $expression, Plan_Kind $kind): Plan_Value
	{
		if ($expression->execution_type() !== type_int64::instance() || $expression->left_conversion !== value_conversion::identity
			|| $expression->right_conversion !== value_conversion::identity
			|| ($expression instanceof ast_key_comparison && $expression->tests_key())) Function_Plan::unsupported($expression);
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
