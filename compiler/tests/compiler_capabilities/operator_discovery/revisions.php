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
	file_put_contents("$root/module.json", '{"entry":"main.phs","sources":["main.phs","same.phs"]}');
	$generic = file_get_contents(__DIR__ . '/same.phs');
	file_put_contents("$root/same.phs", $generic);
	$create = fn(string $name) => new Incremental_Project($root, "$root/$name", new entry_target(31), llvm: $backend === 'llvm');
	$resident = $create('resident');
	$stamp = time();
	$last = [];
	foreach (['?int', '?bool', '?S', '?string', '', '?int', 'weak<S>', '?Exception', '?float'] as $i => $type) {
		$source = 'struct S { public int $n; } function test(TYPE $a, TYPE $b):bool { return same<TYPE>($a, $b); } return 0;';
		file_put_contents("$root/main.phs", str_replace('TYPE', $type ?: '?string', $source));
		file_put_contents("$root/same.phs", $type === '' ? '' : $generic);
		touch("$root/main.phs", ++$stamp);
		touch("$root/same.phs", $stamp);
		$reason = match ($type) {
			'' => 'same',
			'?S', 'weak<S>', '?Exception' => 'must satisfy Equatable',
			default => null,
		};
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
