<?php

declare(strict_types=1);

use scpp\compiler\{entry_target, Incremental_Project};

require_once $argv[4] . '/compiler/boot.php';

/** Collect physical contents by stable source name. @return array<string,string> */
function contents(string $dir, bool $llvm): array
{
	$files = [];
	if ($llvm) {
		$manifest = json_decode(file_get_contents("$dir/llvm-manifest.json"), true, flags: JSON_THROW_ON_ERROR);
		foreach ($manifest['sources'] as $name => $path) $files[basename($name) . '.ll'] = file_get_contents("$dir/$path");
	} else {
		foreach (glob("$dir/units/app/*.cpp") as $path) $files[basename($path)] = file_get_contents($path);
		$files['entry.cpp'] = file_get_contents("$dir/entry.cpp");
	}
	ksort($files);
	return $files;
}

[, $root, $backend, $policy] = $argv;
putenv('SCPP_SHARED_GENERICS=unified');
putenv("SCPP_GENERIC_VISIBILITY=$policy");
$llvm = $backend === 'llvm';
$app = "$root/app";
mkdir($app, 0777, true);
copy(__DIR__ . '/module.json', "$app/module.json");
copy(__DIR__ . '/workload.inc', "$app/main.phs");
$body = file_get_contents(__DIR__ . '/ops.phs');
$make = fn(string $name) => new Incremental_Project($app, "$root/$name", new entry_target(31), llvm: $llvm);
$resident = $make('resident');
$edits = $unchanged = [];
for ($i = 0; $i <= 11; ++$i) {
	$text = $i % 2 ? str_replace('$b[]=$a[0]', '$b[]=$a[1]', $body) : $body;
	file_put_contents("$app/ops.phs", $text);
	touch("$app/ops.phs", time() + $i);
	$start = hrtime(true);
	$report = $resident->run();
	if ($i) $edits[] = (hrtime(true)-$start)/1e6;
	$start = hrtime(true);
	$noop = $resident->run();
	if ($i) $unchanged[] = (hrtime(true)-$start)/1e6;
	$make("fresh$i")->run();
	$files = contents("$root/resident", $llvm);
	if (!$files || $files !== contents("$root/fresh$i", $llvm) || $noop['emitted_sources']) throw new RuntimeException('Resident mismatch');
}
sort($edits);
sort($unchanged);
echo json_encode([$backend, $policy, $edits[5], $unchanged[5], $report['emitted_sources']]), "\n";
