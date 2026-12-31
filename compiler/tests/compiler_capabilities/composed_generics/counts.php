<?php

declare(strict_types=1);

use scpp\compiler\{entry_target, Lowering_Publication, Module_Loader, Program_Frontend, Scalar_Cpp, Scalar_Llvm};

require_once __DIR__ . '/../specialize.php';
require_once __DIR__ . '/../../../boot.php';
require_once __DIR__ . '/../../../05_backend/lowering/scalars.php';
require_once __DIR__ . '/../../../05_backend/emit_cpp/unit.php';
require_once __DIR__ . '/../../../05_backend/emit_llvm/unit.php';

$root = $argv[1] . '/counts';
mkdir($root);
file_put_contents("$root/module.json", '{"entry":"main.phs","general_api":true,"dependencies":{"runtime":{"modules":["numeric"]}}}');
// Concrete reference bodies, residual specializations, shared algorithms and physical constants per unit.
$cases = [
	'control' => [2, 0, 1, 4, 'function f<T>(const T &$x):T {return $x;}'],
	'ignore' => [2, 0, 1, 0, 'function f<T>(const T &$x):int {return 1;}'],
	'vector-borrow' => [2, 0, 1, 0, 'function f<T>(const vector<T> &$x):int {return 1;}'],
	'vector-count' => [2, 0, 1, 0, 'function f<T>(const vector<T> &$x):int {return count($x);}'],
	'vector-copy' => [2, 0, 1, 4, 'function f<T>(const vector<T> &$x):vector<T> {return $x;}'],
	'vector-first' => [2, 0, 1, 4, 'function f<T>(const vector<T> &$x):T {return $x[0];}'],
	'nested-forward' => [4, 0, 2, 0, 'function n<V>(const vector<V> &$a):int {return count($a);} function f<T>(const vector<vector<T>> &$x):int {return n<vector<T>>($x);}'],
	'nested-borrow' => [4, 0, 2, 0, 'function n<V>(const vector<V> &$a):int {return 1;} function f<T>(const vector<vector<T>> &$x):int {return n<vector<T>>($x);}'],
	'hash-swapped' => [4, 0, 1, 4, 'function f<K,V>(const hash<V,K> &$x):int where K:HashKey {return 1;}'],
	'repeated' => [2, 0, 1, 2, 'function f<K>(const hash<K,K> &$x):int where K:HashKey {return 1;}'],
	'hash-borrow' => [4, 0, 1, 4, 'function f<V,K>(const hash<V,K> &$x):int where K:HashKey {return 1;}'],
	'hash-get' => [4, 0, 1, 8, 'function f<V,K>(const hash<V,K> &$x,K $k):V where K:HashKey {return $x[$k];}'],
	'hash-copy' => [4, 0, 1, 6, 'function f<V,K>(const hash<V,K> &$x):hash<V,K> where K:HashKey {return $x;}'],
];
foreach ($cases as $name => [$reference, $fallback, $shared, $constants, $src]) {
	$shapes = str_starts_with($name, 'hash') ? ['int,int', 'string,int', 'int,string', 'string,string'] : ['int', 'string'];
	foreach ($shapes as $i => $arg) {
		[$v, $k] = array_pad(explode(',', $arg), 2, null);
		$type = match ($name) {
			'control' => $v,
			'repeated' => "hash<$v,$v>",
			'nested-forward', 'nested-borrow', 'ignore' => "vector<vector<$v>>",
			default => $k ? "hash<$arg>" : "vector<$v>",
		};
		$ret = match ($name) {
			'control', 'vector-first', 'hash-get' => $v,
			'vector-copy', 'hash-copy' => $type,
			default => 'int',
		};
		$par = $name === 'hash-get' ? ",$k \$k" : '';
		$key = $par ? ', $k' : '';
		$actual = match ($name) {
			'ignore' => $type,
			'hash-swapped' => "$k,$v",
			default => $arg,
		};
		$src .= " function call$i(const $type &\$x$par):$ret {return f<$actual>(\$x$key);}";
	}
	foreach ([0, 1] as $mode) {
		file_put_contents("$root/main.phs", ($mode ? $src : specialize_fixture($src)) . 'return 0;');
		$program = (new Program_Frontend())->prepare((new Module_Loader())->load("$root/module.json"), new entry_target(31));
		$units = (new Lowering_Publication($program))->finish();
		$bindings = $prepared = 0;
		$canonical = [];
		foreach ($program->files as $file) foreach ($file->functions() as $fn) {
			if (str_starts_with($fn->name(), 'call')) $canonical[spl_object_id($fn->parameters[0]->type_def())] = true;
			foreach ($file->generic_implementations($fn) as $binding) {
				++$bindings;
				if ($binding->optional_body() !== null) ++$prepared;
			}
		}
		$calls = $algorithms = $descriptors = 0;
		foreach ($units as $unit) {
			$algorithms += count($unit->algorithms);
			$descriptors += count($unit->descriptors);
			foreach ($unit->symbols as $symbol) $calls += count($symbol->body->shared_calls ?? []);
		}
		if (count($canonical) !== count($shapes)) throw new RuntimeException("Lost a canonical input in $name");
		$expected = $mode ? [$fallback, $fallback, $shared, $constants] : [$reference, $reference, 0, 0];
		$seen = [$bindings, $prepared, $algorithms, $descriptors];
		if ($seen !== $expected) throw new RuntimeException("$name mode $mode observed " . json_encode($seen));
		foreach ([Scalar_Cpp::class, Scalar_Llvm::class] as $backend) {
			foreach ($units as $u) {
				$emitter = new $backend(true);
				$emitter->unit($u);
				$emitter->finish();
			}
		}
		echo "$name mode $mode signatures $bindings bodies $prepared algorithms $algorithms descriptors $descriptors calls $calls\n";
	}
}

foreach ([
	'Recursive generic calls cannot change the type argument' =>
		'function grow<T>(const vector<T> &$x):int { $y vector<vector<T>> = [$x];return grow<vector<T>>($y);} $a vector<int> = [3];return grow<int>($a);',
	'MT safety: worker locals must be scalar' =>
		'function probe<T>(const vector<T> &$a):int {return 1;} $n vector<int> = [3]; $jobs vector<int> = parallel {job (read: $seg=segment($n,0,1)) { $items vector<int> = [1]; return probe<int>($items); }};return 0;',
] as $reason => $source) {
	foreach ([0, 1] as $mode) {
		file_put_contents("$root/main.phs", ($mode ? $source : specialize_fixture($source)));
		try {
			(new Program_Frontend())->prepare((new Module_Loader())->load("$root/module.json"), new entry_target(31));
			throw new RuntimeException("Expected $reason");
		} catch (scpp\compiler\diagnostic|scpp\compiler\diagnostic_group $error) {
			if (!str_contains($error->getMessage(), $reason)) throw $error;
		}
	}
}
