<?php

declare(strict_types=1);

use scpp\compiler\{entry_target, Incremental_Project};

require_once __DIR__ . '/../../compiler/boot.php';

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

[, $root, $backend, $mode, $units, $tuples] = $argv;
putenv('SCPP_SHARED_GENERICS=1');
putenv("SCPP_GENERIC_VISIBILITY=$mode");
$llvm = $backend === 'llvm';
$app = "$root/app";
mkdir($app, 0777, true);
file_put_contents("$app/other.phs", 'function independent():int {return 8;}');
file_put_contents("$app/mid.phs", 'function middle<T>(T $x):int {return leaf<T>($x);}');
$files = ['main.phs','leaf.phs','mid.phs','other.phs'];
$calls = [];
for ($i = 0; $i < $units; ++$i) {
	$files[] = "use$i.phs";
	$calls[] = "use$i(1)";
	$extra = $tuples == 3 ? ' + middle<float>(2.0) + middle<byte>($b)' : ' + middle<int>(2) + middle<int>(3)';
	file_put_contents("$app/use$i.phs", "function use$i(int \$x):int {\$b byte = 3; return middle<int>(\$x)$extra;}");
}
file_put_contents("$app/main.phs", 'return ' . implode(' + ', $calls) . ';');
file_put_contents("$app/module.json", json_encode(['entry'=>'main.phs', 'sources'=>$files, 'general_api'=>true, 'dependencies'=>['runtime'=>['modules'=>['numeric']]]]));
$create = fn(string $name) => new Incremental_Project($app, "$root/$name", new entry_target(31), llvm: $llvm);
$resident = $create('resident');
foreach ([1, 2] as $value) {
	file_put_contents("$app/leaf.phs", "function leaf<T>(T \$x):int {return $value;}");
	touch("$app/leaf.phs", time() + $value);
	$t = hrtime(true);
	$report = $resident->run();
	$ms = (hrtime(true)-$t)/1e6;
	$create("fresh$value")->run();
	$files = contents("$root/resident", $llvm);
	if (!$files || $files !== contents("$root/fresh$value", $llvm) || $resident->run()['emitted_sources']) throw new RuntimeException('Resident mismatch');
	if ($value === 2 && count($report['emitted_sources']) !== 1 + ($mode === 'inline' ? (int)$units : 0)) throw new RuntimeException(json_encode($report));
	mkdir("$root/$value");
	foreach ($files as $name => $text) file_put_contents("$root/$value/$name", $text);
	$count = substr_count(implode('', $files), $llvm ? 'available_externally void @scpp_g_' : 'gnu_inline');
	if ($count !== ($mode === 'inline' ? 2 * $units : 0)) throw new RuntimeException("Unexpected body count $count");
	echo json_encode([$ms, $count, count($report['emitted_sources']), $report['preparation']['prepared']]), "\n";
}
