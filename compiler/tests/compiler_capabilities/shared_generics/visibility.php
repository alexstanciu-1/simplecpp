<?php

declare(strict_types=1);

use scpp\compiler\{entry_target, Incremental_Project, Project_Compiler};

require_once __DIR__ . '/../specialize.php';
require_once __DIR__ . '/../../../boot.php';

/** Compare emitted sources independently of their bundle roots. @return array<string,string> */
function outputs(string $dir): array
{
	$result = [];
	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($dir)) as $file) {
		if (in_array($file->getExtension(), ['ll', 'cpp', 'hpp'], true)) $result[substr($file->getPathname(), strlen($dir))] = file_get_contents($file->getPathname());
	}
	ksort($result);
	return $result;
}

$base = $argv[1];
$facts = "$base/facts.json";
file_put_contents($facts, '{"schema":1,"native_integers":{"int":{"signed":true,"digits":31}}}');
foreach (['cpp', 'llvm'] as $backend) {
	$dir = "$base/$backend-app";
	mkdir($dir);
	$manifest = "$dir/module.json";
	file_put_contents($manifest, '{"entry":"main.phs","sources":["main.phs","mid.phs","leaf.phs","other.phs"]}');
	file_put_contents("$dir/other.phs", 'function independent():int {return 1;}');
	file_put_contents("$dir/main.phs", 'function read_value(int $x):int {return middle<int>($x);} return read_value(42);');
	$middle = 'function middle<T>(T $x):int {return leaf<T>($x);}';
	$create = fn(string $name) => new Incremental_Project($dir, "$base/$backend-$name", new entry_target(31), llvm: $backend === 'llvm');
	$resident = $create('resident');
	$stamp = time();
	$disk = "$base/$backend-disk";
	$cached = fn() => $backend === 'llvm' ? Project_Compiler::llvm_report($manifest, $facts, $disk, false, [])
		: (new Project_Compiler())->run_report($manifest, $facts, $disk, false, []);
	$previous = '';
	foreach (['shared', 'visible', 'inline', 'inline', 'inline', 'inline', 'inline', 'shared', 'spec', 'inline'] as $step => $mode) {
		$mid = $mode === 'spec' ? specialize_fixture($middle) : $middle;
		if (!$step || $mid !== file_get_contents("$dir/mid.phs")) {
			file_put_contents("$dir/mid.phs", $mid);
			touch("$dir/mid.phs", ++$stamp);
		}
		putenv("SCPP_GENERIC_VISIBILITY=$mode");
		$value = $step >= 3 ? 2 : 1;
		$source = 'function leaf<T>(T $x):int {return ' . $value . ';}';
		if ($step === 4) $source = 'function leaf<T>(T $x):int {return hop<T>($x);} function hop<T>(T $x):int {return hop2<T>($x);} '
			. 'function hop2<T>(T $x):int {return hop3<T>($x);} function hop3<T>(T $x):int {return 2;}';
		if ($step === 5) $source = 'function leaf<T>(T $x):int {return middle<T>($x);}';
		if ($mode === 'spec') $source = specialize_fixture($source);
		if ($source !== $previous) {
			file_put_contents("$dir/leaf.phs", $source);
			touch("$dir/leaf.phs", ++$stamp);
			$previous = $source;
		}
		$report = $resident->run();
		$create("fresh$step")->run();
		$text = outputs("$base/$backend-resident");
		if (!$text || $text !== outputs("$base/$backend-fresh$step")) throw new RuntimeException("Stale $backend $step");
		$combined = implode('', $text);
		$count = substr_count($combined, $backend === 'cpp' ? 'gnu_inline' : 'available_externally void @scpp_g_');
		$expected = in_array($mode, ['visible','inline'], true) && !in_array($step, [4,5], true) ? 2 : 0;
		if ($count !== $expected) throw new RuntimeException("Unexpected imports $backend $step $count");
		if ($step === 3 && (count($report['emitted_sources']) !== 2 || !str_contains(implode('', $report['emitted_sources']), 'main.phs'))) {
			throw new RuntimeException(json_encode($report));
		}
		if ($resident->run()['emitted_sources']) throw new RuntimeException("Unexpected no-op emission $backend $step");
		if (!$cached()->rebuilt || $cached()->rebuilt) throw new RuntimeException("Cache mismatch $backend $step");
	}
	echo "$backend visibility revisions passed\n";
}

// Each two-input leaf costs four units. One over the budget must still have a callable owner.
$dir = "$base/budget";
mkdir($dir);
file_put_contents("$dir/module.json", '{"entry":"main.phs","sources":["main.phs","leaf.phs"]}');
$declarations = $calls = [];
for ($i = 0; $i < 17; ++$i) {
	$name = sprintf('pick%02d', $i);
	$declarations[] = "function $name<T>(T \$a,T \$b):T {return \$a;}";
	$calls[] = "$name<int>(2,3)";
}
file_put_contents("$dir/main.phs", 'return ' . implode(' + ', array_reverse($calls)) . ';');
file_put_contents("$dir/leaf.phs", implode(' ', $declarations));
foreach (['cpp', 'llvm'] as $backend) {
	$create = fn(string $name) => new Incremental_Project($dir, "$base/$backend-$name", new entry_target(31), llvm: $backend === 'llvm');
	$resident = $create('bounded');
	foreach ([0, 16, 0] as $i => $slot) {
		$declarations[$slot] = str_replace($i === 2 ? 'return $b' : 'return $a', $i === 2 ? 'return $a' : 'return $b', $declarations[$slot]);
		file_put_contents("$dir/leaf.phs", implode(' ', $declarations));
		touch("$dir/leaf.phs", ++$stamp);
		$report = $resident->run();
		$create("bound$i")->run();
		$text = outputs("$base/$backend-bounded");
		if ($text !== outputs("$base/$backend-bound$i")) throw new RuntimeException("Stale permutation $backend");
		$count = substr_count(implode('', $text), $backend === 'cpp' ? 'gnu_inline' : 'available_externally void @scpp_g_');
		// The selected bodies all depend on the same edited source file.
		if ($count !== 16 || count($report['emitted_sources']) !== 2) throw new RuntimeException("Budget mismatch $backend $i");
	}
	$declarations = array_map(static fn(string $s): string => str_replace('return $b', 'return $a', $s), $declarations);
}
