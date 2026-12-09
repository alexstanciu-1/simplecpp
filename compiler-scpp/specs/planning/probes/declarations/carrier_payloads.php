<?php
declare(strict_types=1);

namespace scpp\compiler;

require 'compiler/boot.php';

function check(bool $ok, string $reason): void
{
	if (!$ok) throw new \LogicException($reason);
}

/** Return each original carrier beside a non-owning identity check for its payload. */
function carriers(compilation_session $session): array
{
	$class = $session->scope->resolve('class:Item')->definition;
	$struct = $session->scope->resolve('class:Point')->definition;
	$enum = $session->scope->resolve('class:Color')->definition;
	$vector = $class->required->collection_type('vector', null);
	$hash = type_string::instance()->keyed_collection_type('hash', $class->required);
	$items = [];
	foreach ([$enum, $vector, $hash, $struct, $class] as $i => $payload) {
		$carrier = $i < 3 ? Type_Resolution::nullable_value($payload) : $payload->record_result();
		$expected = $i < 3 ? $payload : $payload->default_type();
		check($carrier->payload_type === $expected, 'Wrong payload');
		check($carrier === ($i < 3 ? Type_Resolution::nullable_value($payload) : $payload->record_result()), 'Lost canonical identity');
		$items[] = [$carrier, \WeakReference::create($expected)];
	}
	return $items;
}

/** Metadata-published specializations share their process-owned payload across edits. */
function runtime_carriers(): array
{
	$types = [];
	$payload = type_string::instance();
	foreach (['nullable', 'result', 'result_or_false', 'result_or_bool'] as $family) {
		$carrier = type_registry::specialize($family, $payload);
		check($carrier instanceof carrier_type_definition && $carrier->payload_type === $payload, "Wrong payload for $family");
		$types[] = $carrier;
	}
	return $types;
}

$dir = sys_get_temp_dir() . '/carrier-payloads-' . bin2hex(random_bytes(6));
mkdir($dir);
try {
	file_put_contents("$dir/module.json", '{}');
	file_put_contents("$dir/main.phs", 'return 8;');
	$source = 'data class Item { public int $id; } data struct Point {public int $x;} enum Color:int {case Red=1;}';
	$compiler = new Incremental_Project($dir, "$dir/out", new entry_target(31));
	file_put_contents("$dir/models.phs", $source);
	$compiler->run();
	$session = $compiler->session();
	$initial = carriers($session);
	$observers = array_map(static fn(array $pair): \WeakReference => \WeakReference::create($pair[0]), $initial);
	unset($initial);
	foreach ($observers as $observer) check($observer->get() === null, 'Live payload retained an unused carrier');
	$old = carriers($session);
	$builtins = runtime_carriers();
	file_put_contents("$dir/models.phs", str_replace('Red=1', 'Green=2', $source));
	clearstatcache(true, "$dir/models.phs");
	$compiler->run();
	$session = $compiler->session();
	$current = carriers($session);
	$watch = [];
	foreach ($old as $i => [$carrier, $payload]) {
		check($carrier !== $current[$i][0] && $carrier->name === $current[$i][0]->name, 'Missing same-name replacement');
		check($carrier->payload_type === $payload->get() && $payload->get() !== $current[$i][1]->get(), 'Retargeted payload');
		$watch[] = [\WeakReference::create($carrier), $payload];
	}
	unset($old, $carrier);
	gc_collect_cycles();
	foreach ($watch as $i => [$carrier, $payload]) {
		check($carrier->get() === null, "Old carrier $i survived release");
		check($payload->get() === null, "Old payload $i survived release");
	}
	check(runtime_carriers() === $builtins, 'A runtime singleton changed across an application edit');
} finally {
	$paths = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
	foreach ($paths as $path) $path->isDir() ? rmdir($path->getPathname()) : unlink($path->getPathname());
	rmdir($dir);
}
