<?php

declare(strict_types=1);

use scpp\compiler\{diagnostic, entry_target, flavor, Incremental_Project, Module_Loader, Native_Build,
	native_build_report, native_process_result, project_build_report, Project_Compiler, source_file};

[$script, $compiler, $app, $out, $facts] = $argv;
require "$compiler/boot.php";
require "$compiler/host/native_build.php";

$project = new Project_Compiler();
$session = (new Module_Loader())->load($app, $out);
$views = [];
$views[] = $project->run_loaded($session, $facts, $out, false, []);
$views[] = $project->run($app, $facts, $out);
$views[] = $project->compile($session, $facts, $out);
$views[] = Native_Build::run($out, "$out-native", ['cxx' => 'clang++', 'flags' => ['-std=c++23']], true);
foreach ([0, 7] as $code) {
	$native = native_build_report::completed(new native_process_result($code, "out\n", "err\n"), 'fixture-key', 1.25, 2.5, '/program');
	$views[] = $native->fields();
	$views[] = (new project_build_report('manifest', 2, 3, true, []))->with_native($native)->fields();
}
$source = new source_file('fixture', 'return 1;', flavor::php);
foreach ([[null, null], [2, 6]] as [$start, $end]) {
	$views[] = (new diagnostic($source, 4, 'test', $start, $end))->structured();
}

$resident = new Incremental_Project($app, "$out-resident", new entry_target(31));
$run = static function () use ($resident, &$views): array {
	$result = $resident->run();
	$views[] = $result;
	return $result;
};
$run();
if ($run()['preparation']['prepared'] !== 0) throw new LogicException('No-op prepared a body');
$helper = "$app/helper.phs";
$stamp = filemtime($helper);
$edit = static function (string $body) use ($helper, &$stamp): void {
	file_put_contents($helper, 'function helper():int { return '.$body.'; }');
	touch($helper, ++$stamp);
	clearstatcache();
};
$edit('9');
if ($run()['preparation']['prepared'] !== 1) throw new LogicException('Expected one edited body');
$edit('unknown()');
try {
	$run();
	throw new LogicException('Expected preparation to fail');
}
catch (RuntimeException $error) {
	$views[] = $error->getMessage();
}
$edit('7');
$run();
$fresh = new Incremental_Project($app, "$out-fresh", new entry_target(31));
$fresh->run();

/**
 * Index all recovered sources and headers by relative path for comparison with a fresh build.
 * @return string[]
 */
function units(string $directory): array
{
	$units = [];
	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory)) as $file) {
		if (in_array($file->getExtension(), ['cpp', 'hpp'], true)) {
			$units[substr($file->getPathname(), strlen($directory))] = file_get_contents($file->getPathname());
		}
	}
	ksort($units);
	return $units;
}

$units = units("$out-resident");
if (!$units || $units !== units("$out-fresh")) throw new LogicException('Recovered output differs from fresh');
echo serialize($views);
