<?php

declare(strict_types=1);
namespace scpp\compiler;

// php8.5 retained_wide.php <installed-wide-sdk> <new-work-directory> <debug|release>
[, $sdk, $work, $profile] = $argv;
require "$sdk/compiler/boot.php";
require "$sdk/compiler/host/llvm_build.php";
require "$sdk/compiler/host/library.php";

function check_retained(bool $ok, string $phase): void
{
	if (!$ok) throw new \RuntimeException("Retained Wide qualification failed: $phase");
}

check_retained(in_array($profile, ['debug','release'], true) && mkdir($work), 'isolated work directory');
check_retained(!is_dir("$sdk/compiler/05_backend/emit_cpp"), 'SDK excludes the application C++ emitter');
$app = "$work/app";
mkdir($app);
file_put_contents("$app/module.json", '{"name":"retained_wide","general_api":true,"entry":"main.phs",'
	. '"sources":["main.phs","label.js"],"dependencies":{"runtime":{"modules":["json"]}}}');
file_put_contents("$app/main.phs", '$label string = retained_label(); $out string = json_encode($label); echo $out;');
$source = "$app/label.js";
$original = 'function retained_label(): string { return "initial heap-backed label\0with its tail"; }' . "\n";
$edited = str_replace('initial', 'updated', $original);
$rejected = 'function retained_label(): string { return missing_label(); }' . "\n";
// Keep a stamp inside the retained frontend's ambiguous window throughout this run.
$stamp = time() + 30;
$write = static function (string $contents) use ($source, $stamp): void {
	file_put_contents($source, $contents);
	check_retained(touch($source, $stamp), 'source stamp');
	clearstatcache(true, $source);
};
$write($original);

$facts = "$sdk/compiler/metadata/linux-x86_64.json";
$config = native_toolchain_configuration::scalar_target(
	['cxx'=>'clang', 'flags'=>$profile === 'debug' ? ['-O0','-g'] : ['-O2']], default_collections: true);
$config->bind_sdk($facts, "$work/native");
$target = Native_Target::load($facts);
$generated = "$work/generated";
$project = new Incremental_Project($app, $generated, $target);
$compile = static function (Incremental_Project $project, string $generated) use ($config, $facts, $app): array {
	$loader = new Library_Build($config, $facts, "$generated/dependencies", true, true);
	return $config->with_storage(static fn() => $project->run(candidate: $loader->session($app, $generated)));
};
$build = static function (Incremental_Project $project, string $generated, string $native, string $label)
	use ($compile, $config, $facts, $sdk): array {
	$report = $compile($project, $generated);
	$native_report = Llvm_Build::run($generated, $native, $config, $facts, $project->llvm_identity);
	exec(escapeshellarg($native_report['executable']), $output, $status);
	check_retained($status === 0 && $output === ['"' . $label . ' heap-backed label\u0000with its tail"'], "execution for $label");
	$manifest = json_decode(file_get_contents("$generated/llvm-manifest.json"), true, flags: \JSON_THROW_ON_ERROR);
	check_retained($manifest['format'] === 'scpp-llvm-text-v1' && !$manifest['native_sources'] && !$manifest['support_sources']
		&& !$manifest['helper_calls'] && !$manifest['bindings'] && !array_filter($manifest['adapters']), 'independent LLVM inventory');
	check_retained(array_any($manifest['link_inputs'], static fn(string $link): bool =>
		str_starts_with($link, "$sdk/runtime_2/json/") && str_ends_with($link, '.a')), 'installed JSON archive');
	return [$report, $manifest['artifacts']];
};

[$cold, $initial] = $build($project, $generated, "$work/native", 'initial');
$roots = $project->session()->files();
check_retained(isset($roots['r2_collections/vector.phs'], $roots['r2_collections/hash.phs']), 'trusted provider source units');
[$warm, $same] = $build($project, $generated, "$work/native", 'initial');
// Dependencies can reuse preparation even on the first application build.
$cold_count = $cold['preparation']['prepared'] + $cold['preparation']['reused'];
check_retained($warm['preparation']['reused'] === $cold_count && !$warm['preparation']['prepared']
	&& !$warm['emitted_sources'] && $same === $initial && $project->session()->files() === $roots, 'no-op AST and body reuse');

$write($edited);
[$edit, $changed] = $build($project, $generated, "$work/native", 'updated');
$label_key = 'retained_wide/label.js';
check_retained($edit['emitted_sources'] === [$label_key] && $edit['preparation']['prepared'] === 1 && $initial !== $changed, 'JS edit');
$reused = $project->session()->files();
check_retained($reused[$label_key] !== $roots[$label_key]
	&& array_diff_key($reused, [$label_key=>true]) === array_diff_key($roots, [$label_key=>true]), 'unrelated AST reuse');
$manifest = "$generated/llvm-manifest.json";
$prior_bundle = file_get_contents($manifest);
$prior_native = hash_file('sha256', "$work/native/program");
$write($rejected);
try {
	$compile($project, $generated);
	throw new \LogicException('Retained frontend accepted an unknown JS callee');
} catch (diagnostic_group $error) {
	check_retained(str_contains($error->getMessage(), 'Unknown function: missing_label'), 'original JS diagnostic');
}
check_retained(file_get_contents($manifest) === $prior_bundle
	&& hash_file('sha256', "$work/native/program") === $prior_native, 'rejected edit keeps prior publication');

$write($original);
[$rewind, $restored] = $build($project, $generated, "$work/native", 'initial');
[$fresh, $independent] = $build(new Incremental_Project($app, "$work/fresh", $target), "$work/fresh", "$work/fresh-native", 'initial');
check_retained($rewind['emitted_sources'] === [$label_key] && $restored === $initial && $independent === $initial,
	'rewind and fresh LLVM artifacts');
check_retained(hash_file('sha256', "$work/native/program") === hash_file('sha256', "$work/fresh-native/program"), 'rewind and fresh native product');
$loaded = get_included_files();
check_retained(array_any($loaded, static fn(string $file): bool => str_contains($file, '/emit_llvm_2/')), 'LLVM 2 emitter loaded');
check_retained(!array_any($loaded, static fn(string $file): bool => str_contains($file, '/emit_cpp/')), 'loaded compiler files');
echo json_encode(['profile'=>$profile, 'cold'=>$cold['preparation'], 'no_op'=>$warm['preparation'],
	'edit'=>$edit['preparation'], 'rewind'=>$rewind['preparation'], 'fresh'=>$fresh['preparation'],
	'artifacts'=>$restored], \JSON_THROW_ON_ERROR) . "\n";
