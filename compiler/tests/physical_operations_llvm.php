<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Save both streams independently so a compiler failure includes the build diagnostics.
 * @param list<string> $command
 */
function operations_command(string $out, array $command /** list<string> */, int $status /** int32 */): string
{
	$process = proc_open(['timeout', '120', ...$command], [
		['file', '/dev/null', 'r'], ['file', "$out/stdout", 'w'], ['file', "$out/stderr", 'w'],
	], $pipes, $out);
	if (!is_resource($process)) throw new \RuntimeException("Could not run $command[0]");
	$exit = proc_close($process);
	$stdout = file_get_contents("$out/stdout");
	$stderr = file_get_contents("$out/stderr");
	if ($exit !== $status || $stderr !== '') {
		throw new \RuntimeException("$out expected status $status, received $exit\n$stdout\n$stderr");
	}
	return $stdout;
}

/** Check both assignment paths and the staged result independently of the requested generic policy. */
function verify_operations_route(string $out, bool $runtime_2, bool $shared): void
{
	$ir = '';
	foreach (glob("$out/gen/*.ll") as $path) $ir .= file_get_contents($path);
	foreach (['publish'=>2, 'stage'=>2, 'snapshot'=>1] as $name => $calls) {
		$symbol = $shared ? ($runtime_2 ? 'fn_g\\.' : 'scpp_g_') . $name : "fn_\\w+_{$name}_internal_\\w+";
		if (preg_match_all("/^define (?:internal )?\\w+ @$symbol\\(/m", $ir) !== 1
			|| preg_match_all("/\\b(?:call|invoke) \\w+ @$symbol\\(/", $ir) !== $calls) {
			throw new \RuntimeException("Expected one $name implementation with $calls calls in $out");
		}
	}
	if ($runtime_2 && $shared && !preg_match('/^define i64 @fn_g\\.stage\\([^}]*call void @element\\.exchange\\(/m', $ir)) {
		throw new \RuntimeException("Expected the staged assignment to exchange ownership in $out");
	}
}

/** Compare the staged Runtime 2 compiler and the ordinary LLVM consumer of a pinned SDK. */
function verify_llvm_operations(string $work, string $stage, string $sdk, string $source, string $expected): void
{
	$stage = realpath($stage);
	$sdk = realpath($sdk);
	if (!$stage || !$sdk || !mkdir("$work/app", recursive: true)) throw new \RuntimeException('Expected staged compiler, LLVM SDK and fresh work directory');
	$work = realpath($work);
	$pin = is_file("$sdk/selection.json")
		? json_decode(file_get_contents("$sdk/selection.json"), true, flags: JSON_THROW_ON_ERROR)['sha256']
		: trim(file_get_contents("$sdk/current"));
	$app = "$work/app";
	file_put_contents("$app/module.json", json_encode(['name'=>'app', 'general_api'=>true, 'sources'=>['main.phs']], JSON_THROW_ON_ERROR));
	file_put_contents("$app/main.phs", $source);
	putenv('SCPP_GENERIC_VISIBILITY=shared');
	foreach (['llvm2'=>true, 'llvm'=>false] as $backend => $runtime_2) {
		$root = $runtime_2 ? $stage : dirname(__DIR__, 2);
		$facts = $runtime_2 ? "$root/compiler/metadata/linux-x86_64.json" : "$sdk/$pin/native-layout/facts.json";
		$config = $runtime_2 ? ['runtime_provider'=>'runtime_2', 'cxx'=>'clang', 'flags'=>['-O1']]
			: ['sdk'=>['root'=>$sdk, 'sha256'=>$pin], 'llvm_independent'=>false, 'cxx'=>'clang++', 'flags'=>['-std=c++23', '-stdlib=libc++', '-O1']];
		$config['cache'] = "$work/$backend-cache";
		foreach (['concrete'=>0, 'shared'=>1] as $route => $shared) {
			putenv("SCPP_SHARED_GENERICS=$shared");
			$out = "$work/$backend-$route";
			mkdir($out);
			file_put_contents("$out/config.json", json_encode($config, JSON_THROW_ON_ERROR));
			$json = operations_command($out, [PHP_BINARY, "$root/compiler/main.php", 'build', $app, $facts,
				"$out/gen", "$out/bin", "$out/config.json", '--ir-llvm'], 0);
			$native = json_decode($json, true, flags: JSON_THROW_ON_ERROR)['native'];
			if ($runtime_2 && ($native['cpp_objects'] !== 0 || glob("$out/gen/*.cpp"))) {
				throw new \RuntimeException("Unexpected C++ companion in $out");
			}
			verify_operations_route($out, $runtime_2, (bool)$shared);
			$actual = operations_command($out, [$native['executable']], 8);
			if ($actual !== $expected) throw new \RuntimeException("$out expected $expected, received $actual");
			echo "$backend $route $actual\n";
		}
	}
}
