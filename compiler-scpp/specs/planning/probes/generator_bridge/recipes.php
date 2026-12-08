<?php
declare(strict_types=1);

use Scpp\Api\{ConcreteType, ConcreteHashKey};
use scpp\compiler\{application_hash_type, type_bool, type_string};

require_once __DIR__ . '/../../../../../compiler/boot.php';

/** Run identical generator operations with the native bridge or the PHP compiler's typed descriptors. */
function verify_recipes(ConcreteType $packet, ConcreteType $key, ConcreteHashKey $missing_hash, ConcreteHashKey $missing_equal): string
{
	if ($packet->headers() !== ['records/packet.hpp'] || $packet->identity() !== 'app:Packet'
		|| $key->supports('copy_constructible') !== true || $key->supports('nothrow_move_assignable') !== null
		|| $packet->supports('copy_constructible') !== false) {
		throw new LogicException('Lost a prepared type fact');
	}
	if ($missing_hash->hashExpression('key') !== null || $missing_hash->equalityExpression('left','right') !== ''
		|| $missing_equal->hashExpression('key') !== '' || $missing_equal->equalityExpression('left','right') !== null) {
		throw new LogicException('Missing and empty key expressions collapsed');
	}
	$args = ['n' => 'PacketIndex', 'inline' => 'inline '] + (new application_hash_type(type_bool::instance(), type_string::instance()))->recipe_arguments();
	$hash = static fn($k, $v) => Scpp\Api\concreteApplication('collections/hash', ['k' => $k, 'v' => $v], $args, 'App');
	foreach ([$missing_hash, $missing_equal] as $partial) {
		try {
			$hash($partial, $key);
			throw new LogicException('Partial key accepted');
		} catch (RuntimeException $error) {
			if ($error->getMessage() !== 'Concrete type is not hashable') throw $error;
		}
	}
	try {
		$hash($key, $packet);
		throw new LogicException('Negative capability accepted');
	} catch (RuntimeException $error) {
		if (!str_contains($error->getMessage(), 'does not support copy_constructible')) throw $error;
	}
	$body = $hash($key, $key);
	foreach (['key.hash()', 'left.same(right)', 'static_assert(__is_nothrow_assignable'] as $required) {
		if (!str_contains($body, $required)) throw new LogicException('Missing generated hash contract: ' . $required);
	}
	return json_encode([Scpp\Api\asyncTaskHeader($packet, 'PacketTask', true, 'App'), $body], JSON_THROW_ON_ERROR);
}
