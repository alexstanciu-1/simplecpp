<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Complete lowered record supplied to the runtime coroutine recipe after layout emission. */
final readonly class cpp_task_record implements \Scpp\Api\ConcreteType
{
	/** PROPERTIES */
	private string $name;
	private string $qualified;

	/** CONSTRUCTOR */
	public function __construct(string $name, string $scope)
	{
		$this->name = $name;
		$this->qualified = ($scope === '' ? '::' : '::' . $scope . '::') . $name;
	}

	/** METHODS */
	public function identity(): string
	{
		return $this->name;
	}
	public function cppType(string $namespace): string
	{
		return $this->qualified;
	}
	/** @return list<string> */
	public function headers(): array
	{
		return [];
	}
	public function supports(string $requirement): ?bool
	{
		return null;
	}
}
