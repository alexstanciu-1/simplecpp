<?php

declare(strict_types=1);

use scpp\compiler\{entry_target, Incremental_Project};

require_once __DIR__ . '/../../../boot.php';

[, $root, $backend, $policy] = $argv;
putenv("SCPP_GENERIC_VISIBILITY=$policy");
$llvm = $backend === 'llvm';
$app = "$root/app";
mkdir($app, 0777, true);
copy(__DIR__ . '/module.json', "$app/module.json");
$record = <<<'PHS'
data struct Choice<T> {
    public T $left;
    public T $right;
    public function read(): T { return $this->left; }
}
PHS;
$body = 'function relay<T>(Choice<T> $c):T { return $c->read(); }';
$main = '$x Choice<int> = {left: 7, right: 12}; echo relay<int>($x);';
$make = fn(string $name) => new Incremental_Project($app, "$root/$name", new entry_target(31), llvm: $llvm);
$contents = static function (string $dir) use ($llvm): array {
	$files = [];
	if ($llvm) {
		$manifest = json_decode(file_get_contents("$dir/llvm-manifest.json"), true, flags: JSON_THROW_ON_ERROR);
		foreach ($manifest['sources'] as $name => $path) $files[basename($name)] = file_get_contents("$dir/$path");
	} else {
		foreach (glob("$dir/units/app/*.cpp") as $path) $files[basename($path)] = file_get_contents($path);
		$files['entry.cpp'] = file_get_contents("$dir/entry.cpp");
	}
	ksort($files);
	return $files;
};
foreach (['records' => $record, 'ops' => $body, 'main' => $main] as $path => $text) file_put_contents("$app/$path.phs", $text);
$resident = $make('resident');
foreach ([
	['records', $record],
	['records', str_replace('->left', '->right', $record)],
	['records', str_replace('->left', '->missing', $record)],
	['records', $record],
	['ops', str_replace('return $c', '$local = $c; return $local', $body)],
	['main', 'return 0;'],
	['main', $main],
] as $i => [$path, $text]) {
	file_put_contents("$app/$path.phs", $text);
	touch("$app/$path.phs", time() + $i + 1);
	$before = $i ? $contents("$root/resident") : [];
	try {
		$resident->run();
	} catch (scpp\compiler\diagnostic|scpp\compiler\diagnostic_group $error) {
		if ($i !== 2 || !str_contains($error->getMessage(), 'missing') || $before !== $contents("$root/resident")) throw $error;
		continue;
	}
	if ($i === 2) throw new RuntimeException('Invalid member accepted');
	$make("ref$i")->run();
	$files = $contents("$root/resident");
	if (!$files || $files !== $contents("$root/ref$i") || $resident->run()['emitted_sources']
		|| str_contains(implode('', $files), 'scpp_g_relay') !== ($i !== 5)) throw new RuntimeException("Mismatch $backend $policy $i");
}
echo "$backend $policy record edits passed\n";
