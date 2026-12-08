<?php
declare(strict_types=1);

require __DIR__ . '/recipes.php';

use scpp\compiler\{cpp_concrete_type,type_definition};

/** Independent input to the PHP compiler's ordinary recipe adapter. */
final class probe_type extends type_definition
{
	public function __construct(string $name, private ?string $hash, private ?string $equal)
	{
		parent::__construct($name);
	}
	public function concrete_identity(): string {return 'app:' . $this->name;}
	public function cpp_type(): string {return $this->name;}
	public function cpp_headers(): array {return $this->name === 'Packet' ? ['records/packet.hpp'] : [];}
	public function concrete_storage_support(string $requirement): ?bool
	{
		return $requirement === 'copy_constructible' ? $this->name !== 'Packet' : null;
	}
	public function lower_cpp_hash_key(string $key): ?string {return $this->hash === 'member' ? "$key.hash()" : $this->hash;}
	public function lower_cpp_key_equal(string $left, string $right): ?string
	{
		return $this->equal === 'member' ? "$left.same($right)" : $this->equal;
	}
}
$adapter = static fn($name, $hash, $equal) => new cpp_concrete_type(new probe_type($name, $hash, $equal), 'App');
echo verify_recipes($adapter('Packet', null, null), $adapter('Key', 'member', 'member'),
	$adapter('Key', null, ''), $adapter('Key', '', null));
