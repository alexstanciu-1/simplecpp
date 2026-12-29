<?php

declare(strict_types=1);
namespace scpp\compiler;

// php8.5 retained.php <installed-sdk> <new-work-directory> <debug|release>
[, $sdk, $work, $profile] = $argv;
require "$sdk/compiler/boot.php";
require "$sdk/compiler/host/llvm_build.php";
require "$sdk/compiler/host/library.php";

function verify_startup(bool $condition, string $phase): void
{
	if (!$condition) throw new \RuntimeException("Owned text startup qualification failed: $phase");
}

verify_startup(in_array($profile, ['debug', 'release'], true) && mkdir($work), 'isolated work directory');
$app = "$work/app";
mkdir($app);
$module = '{"name":"text_retained","general_api":true,"entry":"main.phs",'
	. '"sources":["main.phs","provider.phs","reader.phs","peer.phs"]}';
file_put_contents("$app/module.json", $module);
file_put_contents("$app/main.phs", 'echo read_banner(), "|";');
file_put_contents("$app/reader.phs", 'function read_banner(): string { return Startup\$banner; }');
$peer = 'namespace Peer; global $silent string = "another unit owns this long string";';
file_put_contents("$app/peer.phs", $peer);
$source = "$app/provider.phs";
$short = '123456789012345678901';
$long = $short . '2';
$literal = static fn(string $digits): string => 'namespace Startup; global $banner string = "' . $digits . '\0";' . "\n";
$probe = 'global $added string = "an unused long startup allocation";' . "\n";
$stamp = time() + 30;
$write = static function (string $contents) use ($source, $stamp): void {
	file_put_contents($source, $contents);
	verify_startup(touch($source, $stamp), 'source stamp');
	clearstatcache(true, $source);
};
$write($literal($short));
$facts = "$sdk/compiler/metadata/linux-x86_64.json";
$config = native_toolchain_configuration::scalar_target(['cxx'=>'clang',
	'flags'=>$profile === 'debug' ? ['-O0', '-g'] : ['-O2']], default_collections: true);
$config->bind_sdk($facts, "$work/native");
$target = Native_Target::load($facts);
$generated = "$work/generated";
$project = new Incremental_Project($app, $generated, $target);
$compile = static function (Incremental_Project $project, string $generated) use ($config, $facts, $app): array {
	$loader = new Library_Build($config, $facts, "$generated/dependencies", true, true);
	return $config->with_storage(static fn() => $project->run(candidate: $loader->session($app, $generated)));
};
$build = static function (Incremental_Project $project, string $generated, string $native, string $digits, bool $extra = false)
	use ($compile, $config, $facts): array {
	$report = $compile($project, $generated);
	$native_report = Llvm_Build::run($generated, $native, $config, $facts, $project->llvm_identity);
	ob_start();
	passthru(escapeshellarg($native_report['executable']), $status);
	$output = ob_get_clean();
	verify_startup($status === 0 && $output === $digits . "\0|", 'exact counted bytes');
	$receipt = json_decode(file_get_contents("$generated/llvm-manifest.json"), true, flags: \JSON_THROW_ON_ERROR);
	verify_startup(!$receipt['native_sources'] && !$receipt['support_sources'] && !$receipt['helper_calls']
		&& !$receipt['bindings'] && !array_filter($receipt['adapters']), 'independent LLVM inventory');
	$entry = file_get_contents("$generated/" . $receipt['sources'][$receipt['entry']]);
	$provider = file_get_contents("$generated/" . $receipt['sources']['text_retained/provider.phs']);
	verify_startup(str_contains($entry, 'call i64 @fn_Q_startup_g_Q_7_Startup_ns_5_added()') === $extra,
		'entry calls the current added declaration');
	verify_startup(str_contains($provider, 'c"' . implode('', array_map(static fn(string $byte) => sprintf('\\%02X', ord($byte)), str_split($digits . "\0")))
		. '\00"') === (strlen($digits) === 22), 'only the 23-byte value needs a counted runtime literal');
	return [$report, $receipt['artifacts'], hash_file('sha256', $native_report['executable'])];
};

$native = "$work/native";
$provider = 'text_retained/provider.phs';
$entry = 'text_retained/main.phs';
[$cold, $initial] = $build($project, $generated, $native, $short);
[$warm, $same] = $build($project, $generated, $native, $short);
verify_startup($warm['emitted_sources'] === [] && $same === $initial, 'warm no-op');
$write($literal($long));
[$edit, $edited] = $build($project, $generated, $native, $long);
verify_startup($edit['emitted_sources'] === [$provider] && $edited !== $initial, 'payload crossing inline boundary only emits provider');

$write($literal($long) . $probe);
[$addition, $added] = $build($project, $generated, $native, $long, extra: true);
verify_startup(count($addition['emitted_sources']) === 2 && !array_diff($addition['emitted_sources'], [$entry, $provider]),
	'new startup declaration emits entry and provider');
[$fresh_added, $fresh_artifacts] = $build(new Incremental_Project($app, "$work/fresh-added", $target),
	"$work/fresh-added", "$work/fresh-added-native", $long, extra: true);
verify_startup($added === $fresh_artifacts, 'fresh and retained startup shape');

$manifest = "$generated/llvm-manifest.json";
$warm_receipt = file_get_contents($manifest);
$warm_binary = hash_file('sha256', "$native/program");
$write($literal($long) . 'global $added string = unknown_startup();');
try {
	$compile($project, $generated);
	throw new \LogicException('Retained frontend accepted a nonliteral startup');
} catch (diagnostic|diagnostic_group $error) {
	verify_startup(str_contains($error->getMessage(), 'Expected scalar literal for global initializer'), 'invalid initializer diagnostic');
}
verify_startup(file_get_contents($manifest) === $warm_receipt && hash_file('sha256', "$native/program") === $warm_binary,
	'failed edit leaves retained publication usable');

$write($literal($short));
[$remove, $restored, $native_hash] = $build($project, $generated, $native, $short);
verify_startup(count($remove['emitted_sources']) === 2 && !array_diff($remove['emitted_sources'], [$entry, $provider]),
	'removing the startup declaration emits entry and provider');
[$fresh, $independent, $fresh_hash] = $build(new Incremental_Project($app, "$work/fresh", $target),
	"$work/fresh", "$work/fresh-native", $short);
verify_startup($restored === $initial && $independent === $initial && $native_hash === $fresh_hash,
	'fresh and retained restored publication');
unlink("$app/peer.phs");
file_put_contents("$app/module.json", str_replace(',"peer.phs"', '', $module));
[$removed_unit, $only_live] = $build($project, $generated, $native, $short);
verify_startup(in_array($entry, $removed_unit['emitted_sources'], true), 'removed unit invalidates entry');
[$fresh_units, $same_units] = $build(new Incremental_Project($app, "$work/fresh-units", $target),
	"$work/fresh-units", "$work/fresh-units-native", $short);
verify_startup($only_live === $same_units && $only_live !== $initial, 'removed provider matches fresh');
echo json_encode(['profile'=>$profile, 'payload'=>$edit['emitted_sources'], 'addition'=>$addition['emitted_sources'],
	'removal'=>$remove['emitted_sources'], 'removed_unit'=>$removed_unit['emitted_sources'],
	'no_op'=>$warm['emitted_sources']], \JSON_THROW_ON_ERROR) . "\n";
