<?php

declare(strict_types=1);
namespace scpp\compiler;

/** C++ uses a lexical scope to release the saved owner on both exits. */
final class Cpp_Ownership implements Ownership_Backend
{
	/** PROPERTIES */
	public string $body = '';

	/** CONSTRUCTOR */
	public function __construct(private \Closure $operand, private string $name = '')
	{
	}

	/** METHODS */
	public function read_operand(ast_expression $source): string
	{
		return ($this->operand)($source);
	}

	public function capture_owner(ast_name_expression $source): string
	{
		$this->body = 'auto selected_owner = ' . $this->read_operand($source) . '; auto& selected_payload = *selected_owner.operator->(); ';
		return 'selected_payload';
	}

	public function capture_argument(ast_expression $argument, int $slot, bool $reference): string
	{
		$name = 'selected_argument_' . $slot;
		$this->body .= ($reference ? 'auto& ' : 'const auto ') . $name . ' = ' . $this->read_operand($argument) . '; ';
		return $name;
	}

	/** @param list<mixed> $arguments */
	public function invoke_selected(ast_function_declaration $method, mixed $receiver, array $arguments): string
	{
		$args = implode(', ', [$receiver, ...$arguments]);
		return "([&]() { {$this->body}return {$this->name}($args); }())";
	}

	public function store_and_return(ast_field_expression $target, mixed $value): void
	{
		$this->body = "\tconst auto stored_value = $value;\n\t" . $this->read_operand($target) . " = stored_value;\n\treturn stored_value;";
	}

	/** STATIC METHODS */
	/** Keep selection fixed for the resident process. */
	public static function enabled(): bool
	{
		static $selected = null;
		return $selected ??= match (getenv('SCPP_CPP_BACKEND')) {
			false, '', 'cpp' => false, 'cpp_via_middleware' => true,
			default => throw new \RuntimeException('Unknown SCPP_CPP_BACKEND'),
		};
	}
}
