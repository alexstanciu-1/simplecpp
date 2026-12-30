<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../../boot.php';
require_once __DIR__ . '/../../05_backend/lowering/scalars.php';
require_once __DIR__ . '/../../05_backend/emit_llvm/unit.php';

// Compare the same set of references in different orders before optimizing the probe.
$unit = new Scalar_Llvm();
$unit->owner('replace_shared', false);
$text = $unit->finish();
if (!str_contains($text, 'declare void @scpp_owner_replace_shared(')
	|| str_contains($text, 'available_externally') || str_contains($text, 'application_control')) {
	throw new \RuntimeException('Address-only ownership reference requested a body');
}
$calls = ['lock', 'retain_weak', 'take', 'drop_weak', 'replace_weak', 'replace_shared'];
$reverse = new Scalar_Llvm();
$abi = new Scalar_Llvm();
foreach ($calls as $name) {
	$unit->owner($name);
	$abi->owner($name, false);
}
foreach (array_reverse($calls) as $name) $reverse->owner($name);
$reverse->owner('replace_shared', false);
$text = $unit->finish();
if ($text !== $reverse->finish() || substr_count($text, 'define available_externally') !== count($calls)
	|| substr_count($text, 'declare void @llvm.trap()') !== 1 || str_contains($text, 'scpp_owner_method')) {
	throw new \RuntimeException('Incorrect ownership visibility closure');
}
echo json_encode([$text, $abi->finish()], \JSON_THROW_ON_ERROR);
