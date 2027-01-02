<?php

declare(strict_types=1);
namespace scpp\compiler;

$runtime_sources = [];
$installed_dependencies = [
	'base'=>['path'=>'../installed'],
	'runtime-numeric'=>['path'=>$argv[2] . '/runtime_2/numeric.module.json'],
];
$constants = [7, 200, 7, 7];
$body = stream_get_contents(STDIN);
$changes = [];
foreach ($constants as $index => $constant) {
	$reason = $constant === 200 ? 'Conversion is outside int8 range (constant 200 for T)' : null;
	$changes[] = ['', $index === 3 ? 'return 0;' : $body, $reason];
}
$before_edit = static function (int $index) use ($argv, $constants): void {
	$work = $argv[1];
	$constant = $constants[$index];
	if (!copy("$work/$constant.json", "$work/installed/module.json")) throw new \RuntimeException('Publication update failed');
	clearstatcache();
};
// Installed signatures belong to each publication. The caller text stays untouched across replacement and repair.
$unchanged_through = 0;
require __DIR__ . '/../collection_edit_check.php';
