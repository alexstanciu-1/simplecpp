<?php

declare(strict_types=1);

use scpp\compiler\{entry_target, Incremental_Project};

require_once $argv[4] . '/compiler/boot.php';
require_once __DIR__ . '/../specialize.php';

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

// Change the transitive physical convention with no source signature change.
if (($argv[5] ?? '') !== '--transitive') exit;
file_put_contents("$app/module.json", '{"entry":"main.phs","sources":["main.phs","ops.phs","leaf.phs"],"general_api":true,"dependencies":{"runtime":{"modules":["numeric"]}}}');
file_put_contents("$app/main.phs", 'function use_it(const vector<string> &$a):int {return relay<string>($a);} return 0;');
file_put_contents("$app/ops.phs", 'function relay<T>(const vector<T> &$a):int {return leaf<T>($a);}');
$resident = $make('transitive');
foreach (['return count($a);', '$n=0;foreach($a as $v) {$n+=1;} return $n;', 'return count($a);'] as $i => $operation) {
	file_put_contents("$app/leaf.phs", 'function leaf<T>(const vector<T> &$a):int {' . $operation . '}');
	touch("$app/leaf.phs", time() + 30 + $i);
	$resident->run();
	$make("ref$i")->run();
	$files = contents("$root/transitive", $llvm);
	if (!$files || $files !== contents("$root/ref$i", $llvm) || $resident->run()['emitted_sources']
		|| !str_contains(implode('', $files), 'scpp_g_relay')) throw new RuntimeException("Transitive descriptor mismatch $backend $policy $i");
}

// Visibility changes leave sources untouched. Switching the physical route edits both declarations.
$shared = [];
foreach (['ops.phs', 'leaf.phs'] as $name) $shared[$name] = file_get_contents("$app/$name");
$previous = false;
foreach ([[false, 'shared'], [false, 'visible'], [false, 'inline'], [false, 'shared'],
	[true, 'shared'], [false, null], [false, 'visible']] as $i => [$specialize, $visibility]) {
	if ($previous !== $specialize) {
		foreach ($shared as $name => $source) {
			file_put_contents("$app/$name", $specialize ? specialize_fixture($source) : $source);
			touch("$app/$name", time() + 40 + $i);
		}
		$previous = $specialize;
	}
	putenv($visibility === null ? "SCPP_GENERIC_VISIBILITY" : "SCPP_GENERIC_VISIBILITY=$visibility");
	$resident->run();
	$make("switch$i")->run();
	$files = contents("$root/transitive", $llvm);
	if (!$files || $files !== contents("$root/switch$i", $llvm) || $resident->run()['emitted_sources']
		|| str_contains(implode('', $files), 'scpp_g_relay') === $specialize)
		throw new RuntimeException("Policy mismatch $backend $i $visibility");
}
