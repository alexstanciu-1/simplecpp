<?php

declare(strict_types=1);
namespace scpp\compiler;

// Load real compiler entry points first. No production code should depend on metadata discovery.
$root = $argv[1];
require_once "$root/boot.php";
require_once "$root/04_analyze/prepare/shared_generics.php";
require_once "$root/05_backend/lowering/scalars.php";
require_once "$root/05_backend/emit_llvm_2/renderer.php";
if (class_exists(Stage::class, false)) throw new \RuntimeException('Stage metadata loaded during compiler startup');

require_once __DIR__ . '/../tools/stage_attributes.php';
$rows = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$attributes = 0;
$traits = [];
foreach ($rows as $row) {
	$file = explode(':', $row['location'])[0];
	require_once "$root/$file";
	$name = __NAMESPACE__ . '\\' . ($row['owner'] ?? $row['method']);
	$symbol = match (true) {
		$row['owner'] === null => new \ReflectionFunction($name),
		$row['method'] === null => new \ReflectionClass($name),
		default => new \ReflectionMethod($name, $row['method']),
	};
	if ($symbol->getFileName() !== realpath("$root/$file")) throw new \RuntimeException("Wrong staged owner for $name");
	if ($symbol instanceof \ReflectionClass && $symbol->isTrait()) $traits[$name] = true;
	foreach ($symbol->getAttributes() as $attribute) {
		$attribute->newInstance();
		++$attributes;
	}
}

// A trait referenced only by another unwired trait must also fail.
$queue = get_declared_classes();
while ($queue) {
	foreach (class_uses(array_pop($queue), false) as $trait) {
		if (!isset($traits[$trait])) continue;
		unset($traits[$trait]);
		$queue[] = $trait;
	}
}
if ($traits) throw new \RuntimeException('Unwired stage traits ' . implode(', ', array_keys($traits)));
echo count($rows), " declarations, $attributes attributes, all stage traits composed\n";
