<?php

declare(strict_types=1);
namespace scpp\compiler;

// Run with a fresh workspace and optionally the installed Runtime 2 SDK.
$work = $argv[1];
$sdk = $argv[2] ?? null;
require ($sdk ?? dirname(__DIR__, 2)) . '/compiler/boot.php';
$config = $facts = null;
$target = new entry_target(31);
if ($sdk) {
	require "$sdk/compiler/host/llvm_build.php";
	require "$sdk/compiler/host/library.php";
	$facts = "$sdk/compiler/metadata/linux-x86_64.json";
	$config = native_toolchain_configuration::scalar_target(['cxx'=>'clang', 'flags'=>['-O0']], default_collections: true);
	$config->bind_sdk($facts, "$work/native");
	$target = Native_Target::load($facts);
}
$app = "$work/app";
mkdir($app);
file_put_contents("$app/module.json", '{"name":"app","entry":"main.phs","general_api":true,"sources":["types.phs","main.phs"]}');
$compile = static function (Incremental_Project $project, string $out) use ($app, $sdk, $config, $facts): array {
	if (!$sdk) return $project->run();
	$loader = new Library_Build($config, $facts, "$out/dependencies", true, true);
	return $config->with_storage(static fn() => $project->run(candidate: $loader->session($app, $out)));
};
$products = static function (string $out) use ($sdk): array {
	$manifest = $sdk ? 'llvm-manifest.json' : 'manifest.json';
	$data = json_decode(file_get_contents("$out/$manifest"), true, flags: JSON_THROW_ON_ERROR);
	return array_map(static fn(string $file): string => hash_file('sha256', "$out/$file"), $data['sources']);
};
$plain = 'struct Slot {public int $n;} class Tree {public vector<Slot> $nodes; public function __construct() {$r Slot; $this->nodes=[$r];}}';
$managed = str_replace('int $n;', 'string $name; public int $n;', $plain);
$main = '$t=new Tree(); $t->nodes[0]->n++; echo $t->nodes[0]->n; return 8;';
$unstable = 'Cannot prove the selected inline vector element survives the right-hand side';
$changes = [
	[$plain, $main, null],
	[$managed, $main, null],
	[str_replace('public vector', 'public readonly vector', $managed), $main, 'Cannot modify readonly property nodes'],
	[str_replace('public int', 'public private(set) int', $managed), $main, 'Cannot modify private(set) property n'],
	[$managed, $main, null],
	[$plain, $main, null],
	[$managed, 'function replace(Tree $t):int {$r Slot; $t->nodes[0]=$r; return 2;}' . str_replace('n++;', 'n+=replace($t);', $main), $unstable],
	[$managed, 'function remove(Tree $t):string {$t->nodes=[];return "x";}' . str_replace('n++;', 'name=remove($t);', $main), $unstable],
	[$managed, '$r Slot; $v vector<Slot>=[$r]; foreach ($v as &$n) {$v[0]->n++;}', 'during writable foreach'],
	[$managed, 'function key():int {return 0;} $r Slot; $v vector<Slot>=[$r]; $rows vector<vector<Slot>>=[$v]; $rows[0][key()]->n++;',
		'Cannot prove the selected inline vector element survives the next index'],
	[str_replace('public vector', 'public private(set) vector', $managed), $main, 'Cannot modify private(set) property nodes'],
	[$managed, 'function deny(const vector<Slot> &$v):void {$v[0]->n++;}', 'Cannot write through read-only reference'],
	[$managed, $main, null],
];
$out = "$work/resident";
$resident = new Incremental_Project($app, $out, $target);
$last = $caller = null;
$stamp = time();
foreach ($changes as $i => [$model, $body, $expected]) {
	foreach (['types'=>$model, 'main'=>$body] as $name => $text) {
		$file = "$app/$name.phs";
		if (is_file($file) && file_get_contents($file) === $text) continue;
		file_put_contents($file, $text);
		touch($file, ++$stamp);
		clearstatcache(true, $file);
	}
	$fresh = "$work/fresh-$i";
	$errors = [];
	foreach ([[$resident, $out], [new Incremental_Project($app, $fresh, $target), $fresh]] as [$project, $directory]) {
		try {
			$compile($project, $directory);
		} catch (diagnostic|diagnostic_group $error) {
			if (!$expected || !str_contains($error->getMessage(), $expected)) throw $error;
			$errors[] = $error->getMessage();
		}
	}
	if ($expected) {
		if (count($errors) !== 2 || $errors[0] !== $errors[1] || $last !== $products($out)) {
			throw new \RuntimeException("Different errors or failed publication at edit $i");
		}
		continue;
	}
	$last = $products($out);
	if ($last !== $products($fresh)) throw new \RuntimeException("Stale output at edit $i");
	$ast = $resident->session()->entry->entry->ast;
	$caller ??= $ast;
	if ($i <= 5 && $caller !== $ast) throw new \RuntimeException('Unchanged caller reparsed');
	$noop = $compile($resident, $out);
	if ($noop['preparation']['prepared'] || $noop['emitted_sources']) throw new \RuntimeException("Repeated work at edit $i");
}
echo "Writable inline edits passed\n";
