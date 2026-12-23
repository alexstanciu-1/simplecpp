<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../../boot.php';
require_once __DIR__ . '/../../05_backend/emit_llvm/program.php';
require_once __DIR__ . '/../../../runtime_next/string/independent.php';

// Changing the provider implementation must not change the consumer contract.
function service_call(string $source, string $symbol, string $header, string $kind, bool $ref = false): lowered_runtime_call
{
	$word = type_registry::integer();
	$binding = new runtime_function($source, [$word], $word, $symbol, $header, reference_mask: (int)$ref);
	return new lowered_runtime_call($symbol, $header, [new lowered_runtime_argument($kind, 1)],
		new scalar_place('result'), binding: $binding);
}

$base = Fixed_Operations::runtime_symbol(service_call('checked', 'v1', 'a.hpp', 'int'));
if (Fixed_Operations::runtime_symbol(service_call('checked', 'v2', 'b.hpp', 'int')) !== $base) {
	throw new \RuntimeException('Implementation change invalidated a stable service');
}
// Implementations may change between SDKs, but a single publication must be unambiguous.
$duplicate = \Closure::bind(static function (string $key, lowered_runtime_call $first, lowered_runtime_call $next): void {
	Independent_Operations::check_duplicate($key, $first, $next);
}, null, Independent_Operations::class);
$first = service_call('checked', 'v1', 'a.hpp', 'int');
$duplicate($base, $first, service_call('checked', 'v1', 'a.hpp', 'int'));
try {
	$duplicate($base, $first, service_call('checked', 'v2', 'b.hpp', 'int'));
	throw new \RuntimeException('Conflicting implementations were accepted');
} catch (\LogicException $error) {
	if ($error->getMessage() !== "Ambiguous SDK service $base") throw $error;
}
foreach ([service_call('other', 'v1', 'a.hpp', 'int'), service_call('checked', 'v1', 'a.hpp', 'exact_int'),
	service_call('checked', 'v1', 'a.hpp', 'int', true)] as $call) {
	if ($base === Fixed_Operations::runtime_symbol($call)) throw new \RuntimeException('Lost declaration or ABI distinction');
}

/** Model the same intrinsic with independently supplied provider implementations. */
function arithmetic_service(string $variant, string $body): string
{
	$word = type_registry::integer();
	$adapter = new cpp_inline_adapter('numeric_arithmetic', [
		new cpp_adapter_parameter($word, 'x', cpp_adapter_mode::value),
		new cpp_adapter_parameter($word, 'y', cpp_adapter_mode::value),
	], $word, $body, false, variant: $variant);
	$input = new lowered_runtime_argument('int', 5);
	return Fixed_Operations::runtime_symbol(new lowered_runtime_call($adapter->pattern, 'a.hpp',
		[$input, $input], new scalar_place('result'), adapter: new lowered_native_adapter($adapter)));
}

if (arithmetic_service('plus', 'return x+y;') !== arithmetic_service('plus', 'return (x + y);')
	|| arithmetic_service('plus', 'return x+y;') === arithmetic_service('minus', 'return x-y;')) {
	throw new \RuntimeException('Service must depend on the operator independently of recipe spelling');
}

// Both flavors share the two-argument operation. Only an explicit offset selects a policy.
foreach ([2, 3] as $arity) {
	$symbols = [];
	foreach (['cpp:string:find', 'js:string:indexOf'] as $name) {
		$fn = runtime_functions::resolve($name);
		$args = array_fill(0, 2, new lowered_runtime_argument('string', new scalar_place('s', 'string')));
		if ($arity === 3) $args[] = new lowered_runtime_argument('int', 1);
		$call = new lowered_runtime_call($fn->symbol, $fn->header, $args, new scalar_place('result'),
			policy_argument: $arity === 3 ? $fn->full_arity_argument : null, binding: $fn);
		$symbols[] = Fixed_Operations::runtime_symbol($call);
	}
	if (count(array_unique($symbols)) !== $arity - 1) throw new \RuntimeException('Incorrect offset policy identity');
}
