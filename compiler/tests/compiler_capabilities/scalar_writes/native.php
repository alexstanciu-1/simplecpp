<?php
declare(strict_types=1);

namespace scpp\coverage;

/**
 * Keep compiler output and generated sources in the private run directory.
 *
 * @param string[] $args
 * @return array{int,string|false,string|false}
 */
function command(array $args, string $work, int $seconds = 120): array
{
	$process = proc_open(['timeout', (string)$seconds, ...$args], [
		['file', '/dev/null', 'r'], ['file', "$work/stdout", 'w'], ['file', "$work/stderr", 'w'],
	], $pipes);
	check(is_resource($process), 'Cannot launch ' . $args[0]);
	return [proc_close($process), file_get_contents("$work/stdout"), file_get_contents("$work/stderr")];
}

/** @param string[] $args */
function build(array $args, string $work): void
{
	[$status, $out, $err] = command($args, $work);
	check($status === 0, $args[0] . " failed ($status) " . substr($err . $out, 0, 1200));
}

/**
 * Build a module whose entry selects a single witness by argument count.
 * @param mixed[][] $cases
 */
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

/** Compile and link the selected backend's output for one witness batch. */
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

/**
 * Compile once and collect a separate process outcome for each selected witness.
 * @param mixed[][] $group
 * @return mixed[][]
 */
function run_batch(array $group, string $work, string $profile, string $backend): array
{
	check(mkdir($work, 0700), 'Cannot create native directory');
	module($group, $work, $profile);
	try {
		compile_native($work, $backend);
	} catch (\RuntimeException $error) {
		fwrite(STDERR, "$work " . $error->getMessage() . "\n");
		return array_fill_keys(array_keys($group), ['blocked']);
	}
	$args = ["$work/app"];
	$outcomes = [];
	foreach ($group as $id => $case) {
		$outcomes[$id] = command($args, $work, 5);
		$args[] = 'arg';
	}
	return $outcomes;
}

/**
 * Bound module size and argv length independently of the size of the catalog.
 *
 * @param mixed[][] $cases
 * @return mixed[][]
 */
function native_outcomes(array $cases, string $directory, string $backend): array
{
	$groups = [];
	$isolate = getenv('SCPP_WRITE_ISOLATE');
	if ($isolate !== false) check(isset($cases[$isolate]) && $cases[$isolate]['reject'] === '', 'Invalid isolation ID');
	foreach ($cases as $id => $case) {
		if ($case['reject'] !== '') continue;
		if ($id !== $isolate) $groups[$case['profile']][$id] = $case;
	}
	$batches = [];
	$size = (int)(getenv('SCPP_WRITE_BATCH_SIZE') ?: 900);
	check($size >= 1 && $size <= 900, 'Expected batch size between 1 and 900');
	foreach ($groups as $profile => $group) {
		foreach (array_chunk($group, $size, true) as $index => $batch) {
			$work = "$directory/$backend-$profile" . ($index === 0 ? '' : "-$index");
			$batches[$work] = [$batch, $profile];
		}
	}
	// Keep the isolated case in the denominator even if it blocks its own build.
	if ($isolate !== false) {
		$case = $cases[$isolate];
		$batches["$directory/$backend-isolated"] = [[$isolate => $case], $case['profile']];
	}
	$jobs = (int)(getenv('SCPP_WRITE_JOBS') ?: 1);
	check($jobs >= 1 && $jobs <= 8, 'Expected 1 to 8 native jobs');
	$outcomes = [];
	foreach (array_chunk($batches, $jobs, true) as $wave) {
		$workers = [];
		foreach ($wave as $work => [$batch, $profile]) {
			if ($jobs === 1) {
				$outcomes += run_batch($batch, $work, $profile, $backend);
				continue;
			}
			$pid = pcntl_fork();
			check($pid >= 0, 'Cannot fork native worker');
			if ($pid === 0) {
				$result = run_batch($batch, $work, $profile, $backend);
				check(file_put_contents("$work/outcomes.json", json_encode($result, JSON_THROW_ON_ERROR)) !== false, 'Cannot save batch');
				exit(0);
			}
			$workers[$pid] = $work;
		}
		foreach ($workers as $pid => $work) {
			check(pcntl_waitpid($pid, $status) === $pid && pcntl_wifexited($status) && pcntl_wexitstatus($status) === 0,
				"Native worker failed in $work");
			$outcomes += json_decode(file_get_contents("$work/outcomes.json"), true, flags: JSON_THROW_ON_ERROR);
		}
	}
	return $outcomes;
}
