<?php

declare(strict_types=1);

use scpp\compiler\{diagnostic, diagnostic_group, entry_target, Incremental_Project};

require_once __DIR__ . '/../../../boot.php';

/** Compare published contents independently of their root paths. @return array<string,string> */
function operator_outputs(string $root): array
{
	$units = [];
	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $file) {
		if (in_array($file->getExtension(), ['ll', 'cpp', 'hpp'], true)) $units[substr($file->getPathname(), strlen($root))] = file_get_contents($file->getPathname());
	}
	ksort($units);
	return $units;
}

foreach (['cpp', 'llvm'] as $backend) {
	$root = $argv[1] . '/' . $backend . '-revisions';
	mkdir($root);
	file_put_contents("$root/module.json", '{"entry":"main.phs","sources":["main.phs","constraints.phs","payload.phs"]}');
	$create = fn(string $name) => new Incremental_Project($root, "$root/$name", new entry_target(31), llvm: $backend === 'llvm');
	$resident = $create('resident');
	$stamp = time();
	$last = [];
	$base = 'struct Payload {public int $x;}';
	$drop = 'struct Payload {public int $x;public function __destruct(){}}';
	$outer = 'function outer<U>(const U &$x):int where U: Integer {return probe<U>($x);}';
	$use = 'function read_it(Payload $p):int {return probe<Payload>($p);}';
	$edits = [
		['', $base, $use, null],
		['', $drop, $use, 'implicit Element'],
		['Copyable', $drop, $use, null],
		['Element', $drop, $use, 'must satisfy Element'],
		['Element', $base, $use, null],
		['Integer', $base, $use, 'must satisfy Integer'],
		['Integer', $base, $outer, null],
		['', $base, $outer, null],
		['', $base, str_replace('Integer', 'Copyable', $outer), 'implicit Element'],
		[null, $base, $outer, 'probe'],
		['Equatable', $base, $outer, null],
		['', $base, $use, null],
	];
	foreach ($edits as $i => [$type, $payload, $caller, $reason]) {
		$where = $type ? ' where T: ' . $type : '';
		$probe = $type === null ? '' : 'function probe<T>(const T &$x):int' . $where . ' {return 1;}';
		foreach (['main' => $caller . ' return 0;', 'constraints' => $probe, 'payload' => $payload] as $file => $text) {
			$path = "$root/$file.phs";
			if (is_file($path) && file_get_contents($path) === $text) continue;
			file_put_contents($path, $text);
			touch($path, ++$stamp);
		}
		foreach ([$resident, $create("fresh$i")] as $build) {
			try {
				$build->run();
				if ($reason !== null) throw new RuntimeException("Unexpected admission of $type");
			} catch (diagnostic|diagnostic_group $error) {
				if (!$reason || !str_contains($error->getMessage(), $reason)) throw $error;
			}
		}
		$current = operator_outputs("$root/resident");
		$expected = $reason === null ? operator_outputs("$root/fresh$i") : $last;
		if (!$current || $current !== $expected) throw new RuntimeException("Stale $backend operator output on edit $i");
		if ($reason === null && $resident->run()['preparation']['prepared']) throw new RuntimeException('Unexpected preparation on unchanged build');
		$last = $current;
	}
}
