<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Output one prepared byte string with its explicit length. */
final readonly class lowered_output implements lowered_operation
{
	public function __construct(public string $bytes)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/** Repeat a byte literal and output its owned temporary within this full expression. */
final readonly class lowered_repeat_output implements lowered_operation
{
	public string $bytes;
	public int|string $count;

	public function __construct(string $bytes, int|string $count)
	{
		$this->bytes = $bytes;
		$this->count = $count;
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/** Lower output operands in written order. A repeated literal owns its result through the echo call. */
trait Lowered_String_Output
{
	/** Accept a literal or a positional repeat with an already resolved scalar count. */
	private function output(ast_echo_statement $statement): void
	{
		foreach ($statement->values as $v) {
			if ($v instanceof ast_string_expression) $this->function->instructions[] = new lowered_output($v->bytes());
			elseif ($v::class === ast_call_expression::class && $v->implementation() instanceof runtime_function
				&& $v->implementation()->name() === 'str_repeat' && $v->receiver === null
				&& count($v->arguments) === 2 && $v->arguments[0] instanceof ast_string_expression
				&& $v->conversion(0) === value_conversion::identity && $v->conversion(1) === value_conversion::identity
				&& ($v->arguments[1] instanceof ast_integer_expression || $v->arguments[1] instanceof ast_name_expression)) {
				$this->function->instructions[] = new lowered_repeat_output($v->arguments[0]->bytes(), $this->value($v->arguments[1]));
			} else Scalar_Lowering::unsupported($v);
		}
	}
}
