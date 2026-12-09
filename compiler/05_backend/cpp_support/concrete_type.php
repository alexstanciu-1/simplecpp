<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../../../tools/api_generator/php/input.php';
require_once __DIR__ . '/../../../tools/api_generator/php/render.php';

/** Transient adapter over a settled type; the recipe sees no AST or symbol table. */
final readonly class cpp_concrete_type implements \Scpp\Api\ConcreteType, \Scpp\Api\ConcreteHashKey
{
	/** PROPERTIES */
	/** Native non-owning prepared type; lifetime is bounded by private lowering. */
	private type_definition $type;
	private string $root;

	/** CONSTRUCTOR */
	public function __construct(type_definition $type, string $root)
	{
		$this->type = $type;
		$this->root = $root;
	}

	/** METHODS */
	public function identity(): string
	{
		return $this->type->concrete_identity();
	}

	/** Application declarations are emitted inside the same root namespace as the concrete recipe. */
	public function cppType(string $namespace): string
	{
		if (str_starts_with($this->type->cpp_type(), 'scpp::')) return '::' . $this->type->cpp_type();
		$name = $this->type->cpp_type();
		if ($namespace === $this->root) return $name;
		$parts = Cpp_Identifier::split($name);
		$scope = $parts->scope;
		$local = $parts->local_name;
		$prefix = $this->root === '' ? '' : $this->root . '::';
		if ($scope !== '' && $namespace === $prefix . $scope) return $local;
		return '::' . $prefix . $name;
	}

	/** @return string[] Runtime declaration dependencies; application dependencies use the existing declaration planner. */
	public function headers(): array
	{
		return $this->type->cpp_headers();
	}

	public function hashExpression(string $key): ?string
	{
		return $this->type->lower_cpp_hash_key($key);
	}

	public function equalityExpression(string $left, string $right): ?string
	{
		return $this->type->lower_cpp_key_equal($left, $right);
	}

	public function supports(string $requirement): ?bool
	{
		return $this->type->concrete_storage_support($requirement);
	}
}
