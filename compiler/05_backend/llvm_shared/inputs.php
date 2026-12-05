<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Per-module inputs embedded in IR or required when linking that module. */
final class Llvm_Module_Inputs
{
	/** PROPERTIES */
	public readonly ?string $source_root;

	public bool $uses_source_path = false;
	/** @var array<string,bool> Record contracts embedded by fresh lowering. */
	public array $layouts = [];

	/** @var array<string,int|string> Embedded integer values or hex-encoded string bytes by nominal case. */
	public array $cases = [];

	/** CONSTRUCTOR */
	public function __construct(?string $source_root = null)
	{
		$this->source_root = $source_root;
	}

	/** METHODS */
	/** Record the exact string case dependency and return its literal bytes. */
	public function bytes(ast_expression $expression): string
	{
		$case = $expression instanceof ast_name_expression ? $expression->declaration() : null;
		if (!$case instanceof ast_enum_case || !$case->initializer instanceof ast_string_expression) {
			throw new \RuntimeException('Expected an LLVM string-backed enum case');
		}
		$value = $case->initializer->bytes();
		$this->cases[$case->parent->symbol_key() . '::' . $case->short_name] = bin2hex($value);
		return $value;
	}

	/** Record the integer case dependency consumed by this module. */
	public function value(ast_expression $expression): int
	{
		$case = $expression instanceof ast_name_expression ? $expression->declaration() : null;
		if (!$case instanceof ast_enum_case || !$case->initializer instanceof ast_integer_expression) {
			throw new \RuntimeException('Expected an LLVM integer-backed enum case');
		}
		$value = $case->initializer->integer();
		$this->cases[$case->parent->symbol_key() . '::' . $case->short_name] = $value;
		return $value;
	}
}
