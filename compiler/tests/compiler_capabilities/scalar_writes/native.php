<?php
declare(strict_types=1);

namespace scpp\coverage;

/** Keep compiler output and generated sources in the private run directory. */
function command(array $args, string $work, int $seconds = 120): array
{
	$process = proc_open(['timeout', (string)$seconds, ...$args], [
		['file', '/dev/null', 'r'], ['file', "$work/stdout", 'w'], ['file', "$work/stderr", 'w'],
	], $pipes);
	check(is_resource($process), 'Cannot launch ' . $args[0]);
	return [proc_close($process), file_get_contents("$work/stdout"), file_get_contents("$work/stderr")];
}

function build(array $args, string $work): void
{
	[$status, $out, $err] = command($args, $work);
	check($status === 0, $args[0] . " failed ($status) " . substr($err . $out, 0, 1200));
}

function module(array $cases, string $work, string $profile): void
{
	$sources = ['main.phs'];
	$entry = '';
	foreach ($cases as $case) {
		$n = count($sources);
		$name = "case_$n.phs";
		$sources[] = $name;
		$source = $case['source'] . $case['suffix'];
		if (!str_starts_with($source, 'namespace ')) $source = "namespace Witness$n;\n" . $source;
		file_put_contents("$work/$name", $source . "\n");
		$entry .= "if (cli_argc() === $n) { require \"$name\"; return 0; }\n";
	}
	file_put_contents("$work/main.phs", $entry . 'return 127;');
	$manifest = ['entry' => 'main.phs', 'sources' => $sources];
	if ($profile === 'numeric') $manifest['dependencies'] = ['runtime' => ['modules' => ['numeric']]];
	file_put_contents("$work/module.json", json_encode($manifest, JSON_THROW_ON_ERROR));
}

function compile_native(string $work, string $backend): void
{
	$root = dirname(__DIR__, 4);
	$output = "$work/$backend";
	build([PHP_BINARY, "$root/compiler/tools/lowered_ir.php", $backend, "$work/module.json", $output], $work);
	$units = [];
	$llvm = 0;
	foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($output)) as $file) {
		if ($file->getExtension() === 'cpp') $units[] = $file->getPathname();
		if ($backend === 'llvm' && $file->getExtension() === 'll') {
			build(['opt-18', '-passes=verify', '-disable-output', $file->getPathname()], $work);
			$units[] = $file->getPathname();
			++$llvm;
		}
	}
	check($backend === 'llvm' ? $llvm > 0 : count($units) > 0, 'No emitted units');
	if ($backend === 'llvm') {
		foreach (['entry', 'cleanup', 'boxed', 'errors', 'owners', 'hashes'] as $name) {
			$units[] = "$root/compiler/05_backend/emit_llvm/native/$name.cpp";
		}
	}
	build(['clang++', '-O0', '-std=c++23', '-stdlib=libc++', '-Wno-override-module',
		'-I', "$root/runtime/generated/public", ...$units, "$root/build/clang/libscpp_runtime.a",
		'-o', "$work/app"], $work);
}

function native_outcomes(array $cases, string $directory, string $backend): array
{
	$outcomes = [];
	$groups = [];
	foreach ($cases as $id => $case) {
		if ($case['reject'] === '') $groups[$case['profile']][$id] = $case;
	}
	foreach ($groups as $profile => $group) {
		$work = "$directory/$backend-$profile";
		check(mkdir($work, 0700), 'Cannot create native directory');
		module($group, $work, $profile);
		try {
			compile_native($work, $backend);
		} catch (\RuntimeException $error) {
			fwrite(STDERR, "$work " . $error->getMessage() . "\n");
			foreach ($group as $id => $_) $outcomes[$id] = ['blocked'];
			continue;
		}
		$args = ["$work/app"];
		foreach ($group as $id => $case) {
			$outcomes[$id] = command($args, $work, 5);
			$args[] = 'arg';
		}
	}
	return $outcomes;
}
