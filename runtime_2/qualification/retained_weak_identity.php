<?php

declare(strict_types=1);
namespace scpp\compiler;

// php8.5 retained_weak_identity.php <installed-runtime-2-sdk> <new-work-directory> <debug|release>
if (count($argv) !== 4 || !in_array($argv[3], ['debug', 'release'], true)) {
	throw new \InvalidArgumentException('Expected an installed Runtime 2 SDK, a new work directory, and debug or release');
}
[, $sdk, $work, $variant] = $argv;
require "$sdk/compiler/boot.php";
require "$sdk/compiler/host/llvm_build.php";
require "$sdk/compiler/host/library.php";

function check_weak_identity(bool $ok, string $phase): void
{
	if (!$ok) throw new \RuntimeException("Retained weak-key qualification failed: $phase");
}

check_weak_identity(mkdir($work), 'new work directory');
check_weak_identity(!is_dir("$sdk/compiler/05_backend/emit_cpp"), 'installed LLVM-only compiler');
$app = "$work/app";
mkdir($app);
file_put_contents("$app/module.json", '{"name":"demand","entry":"main.phs","general_api":true,"sources":["types.phs","main.phs"]}');
file_put_contents("$app/types.phs", <<<'PHS'
class ProbeKey { public int $id; public function __construct(set:$id) {} }
class Registry { public weak_key_map<bool,ProbeKey> $flags; }
PHS);
$inactive = <<<'PHS'
$registry = new Registry();
$v vector<int> = [101];
echo $v[0], "|";
PHS;
$active = $inactive . <<<'PHS'

$key = new ProbeKey(71);
$registry->flags->put($key, false);
foreach ($registry->flags as $seen => $flag) {
    echo $seen->id, ":", $flag, "|";
}
PHS;
$source = "$app/main.phs";
$stamp = time() + 30;
$write = static function (string $contents) use ($source, $stamp): void {
	file_put_contents($source, $contents . "\n");
	check_weak_identity(touch($source, $stamp), 'source stamp');
	clearstatcache(true, $source);
};

$facts = "$sdk/compiler/metadata/linux-x86_64.json";
$config = native_toolchain_configuration::scalar_target(
	['cxx'=>'clang', 'flags'=>$variant === 'debug' ? ['-O0','-g'] : ['-O2']], default_collections: true);
$config->bind_sdk($facts, "$work/native");
$target = Native_Target::load($facts);
$generated = "$work/generated";
$project = new Incremental_Project($app, $generated, $target);
$compile = static function (Incremental_Project $project, string $output) use ($config, $facts, $app): array {
	$loader = new Library_Build($config, $facts, "$output/dependencies", true, true);
	return $config->with_storage(static fn() => $project->run(candidate: $loader->session($app, $output)));
};
/** Report the canonical hash unit separately from the weak provider and the full LLVM inventory. */
$inspect = static function (string $path): array {
	$manifest = json_decode(file_get_contents("$path/llvm-manifest.json"), true, flags: \JSON_THROW_ON_ERROR);
	check_weak_identity($manifest['format'] === 'scpp-llvm-text-v1' && !$manifest['native_sources'] && !$manifest['bindings'], 'LLVM-only output');
	$hash = $manifest['sources']['r2_collections/hash.phs'];
	$definitions = preg_match_all('/^define .*@fn_g\.[^\n]*RuntimeHash[^\n]*$/m', file_get_contents("$path/$hash"));
	return ['artifacts'=>$manifest['artifacts'], 'hash_definitions'=>$definitions, 'hash_sha256'=>$manifest['artifacts'][$hash],
		'weak_unit'=>isset($manifest['sources']['r2_collections/weak_identity.phs'])];
};

$receipt = [];
$prior = null;
foreach (['initial'=>false, 'activate'=>true, 'retire'=>false, 'reactivate'=>true] as $phase => $enabled) {
	$write($enabled ? $active : $inactive);
	$report = $compile($project, $generated);
	$native = Llvm_Build::run($generated, "$work/native", $config, $facts, $project->llvm_identity);
	$output = [];
	exec(escapeshellarg($native['executable']), $output, $status);
	check_weak_identity($status === 0 && $output === [$enabled ? '101|71:false|' : '101|'], "$phase execution");
	$state = $inspect($generated);
	check_weak_identity($state['weak_unit'] === $enabled && (($state['hash_definitions'] > 0) === $enabled), "$phase exact provider demand");
	$unchanged = array_diff_key($project->session()->files(), ['demand/main.phs'=>true]);
	check_weak_identity($prior === null || $prior === $unchanged, "$phase unrelated AST identity");
	$prior = $unchanged;

	$fresh = "$work/fresh-$phase";
	$compile(new Incremental_Project($app, $fresh, $target), $fresh);
	check_weak_identity($state === $inspect($fresh), "$phase fresh LLVM inventory");
	$noop = $compile($project, $generated);
	check_weak_identity(!$noop['preparation']['prepared'] && !$noop['emitted_sources'] && $state === $inspect($generated), "$phase no-op reuse");
	$receipt[$phase] = $state + ['prepared'=>$report['preparation'], 'emitted'=>$report['emitted_sources'], 'stdout'=>$output[0]];

	if ($phase === 'activate') {
		$seal = hash_file('sha256', "$generated/llvm-manifest.json");
		$executable = hash_file('sha256', "$work/native/program");
		$write($active . "\nmissing_weak_case();");
		try {
			$compile($project, $generated);
			throw new \LogicException('Expected the edited weak-key caller to fail preparation');
		} catch (diagnostic|diagnostic_group $error) {
			check_weak_identity(str_contains($error->getMessage(), 'Unknown function: missing_weak_case'), 'rejected edit diagnostic');
			$receipt['rejected'] = $error->getMessage();
		}
		check_weak_identity(hash_file('sha256', "$generated/llvm-manifest.json") === $seal
			&& hash_file('sha256', "$work/native/program") === $executable, 'rejected edit preserves publication');
	}
}

check_weak_identity($receipt['retire']['hash_sha256'] === $receipt['initial']['hash_sha256'], 'last pure weak demand retired');
check_weak_identity($receipt['reactivate']['artifacts'] === $receipt['activate']['artifacts'], 'same weak plan reacquired');
echo json_encode(['variant'=>$variant, 'provider'=>hash_file('sha256', "$sdk/runtime_2/collections/weak_identity.phs"), 'phases'=>$receipt],
	\JSON_PRETTY_PRINT|\JSON_THROW_ON_ERROR) . "\n";
