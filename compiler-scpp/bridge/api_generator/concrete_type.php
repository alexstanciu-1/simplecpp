<?php
declare(strict_types=1);

namespace scpp\bridge\api_generator;

use Scpp\Api\{ConcreteType, ConcreteHashKey};

/** Settled facts for one recipe invocation. The native caller owns the compiler type. */
final readonly class ConcreteTypeArgument implements ConcreteType, ConcreteHashKey
{
	/**
	 * @param list<string> $includes
	 * @param array<string,bool> $capabilities Only established answers are present.
	 */
	public function __construct(
		private string $id,
		private string $scope,
		private string $spelling,
		private array $includes,
		private array $capabilities,
		private ?string $hash,
		private ?string $equal,
	) {}

	public function identity(): string { return $this->id; }

	public function cppType(string $namespace): string
	{
		if ($namespace !== $this->scope) throw new \LogicException('Concrete type spelling requested outside its prepared namespace');
		return $this->spelling;
	}

	public function headers(): array { return $this->includes; }

	public function supports(string $requirement): ?bool { return $this->capabilities[$requirement] ?? null; }

	public function hashExpression(string $key): ?string
	{
		return $this->hash === null ? null : strtr($this->hash, ['@key@' => $key]);
	}

	public function equalityExpression(string $left, string $right): ?string
	{
		return $this->equal === null ? null : strtr($this->equal, ['@left@' => $left, '@right@' => $right]);
	}
}
