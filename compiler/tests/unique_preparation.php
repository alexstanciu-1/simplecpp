<?php

declare(strict_types=1);
require_once __DIR__ . '/../boot.php';

use scpp\compiler\{diagnostic, diagnostic_group, entry_target, flavor, source_file, Source_Frontend};

$record = 'struct P { public int $n = 5; } ';
$local = '$p unique<P> = new P(); ';
$reject = [
	[$local . '$copy = $p;', 'Cannot copy'],
	[$local . '$q unique<P> = new P(); $q = $p;', 'requires move'],
	['function consume(unique<P> $q): void {} ' . $local . 'consume($p);', 'requires move'],
	['function relay(unique<P> $p): unique<P> { return $p; }', 'requires move'],
	['function relay(const unique<P> &$p): unique<P> { return move($p); }', 'read-only'],
	[$local . '$q = weak($p);', 'weak() requires shared'],
	['$p = new P(); $q = move($p);', 'move() requires a writable named unique owner'],
	['function borrow(unique<P> &$p): void {} ' . $local . 'borrow(move($p));', 'stable variable storage'],
	['struct Container { public unique<P> $p; }', 'move-only aggregate support'],
];
foreach ($reject as [$body, $reason]) {
	try {
		(new Source_Frontend())->prepare(new source_file('main', $record . $body . ' return 0;', flavor::php), new entry_target(31));
	} catch (diagnostic|diagnostic_group $error) {
		if (!str_contains($error->getMessage(), $reason)) throw $error;
		continue;
	}
	throw new RuntimeException('Unexpectedly accepted: ' . $body);
}

foreach ([
	[flavor::cpp, 'struct P {}; unique<P> relay(unique<P> p) { return move(p); } unique<P> p = new P(); unique<P> q = relay(move(p)); return 0;'],
	[flavor::js, 'struct P {} function relay(p: unique<P>): unique<P> { return move(p); } let p: unique<P> = new P(); let q: unique<P> = relay(move(p)); return 0;'],
] as [$flavor, $program]) {
	(new Source_Frontend())->prepare(new source_file('main', $program, $flavor), new entry_target(31));
}

$dir = sys_get_temp_dir() . '/scpp-unique-' . bin2hex(random_bytes(8));
mkdir($dir);
try {
	file_put_contents("$dir/module.json", '{}');
	file_put_contents("$dir/main.phs", '$p unique<P> = factory(); return $p->n;');
	$compiler = new \scpp\compiler\Project_Compiler();
	$session = null;
	$revision = time();
	foreach (['unique', 'shared', 'unique'] as $family) {
		file_put_contents("$dir/lib.phs", $record . "function factory(): $family<P> { return new P(); }");
		touch("$dir/lib.phs", ++$revision);
		$session = $compiler->frontend($dir, $session);
		try {
			\scpp\compiler\Incremental_Preparation::prepare($session, new entry_target(31));
		} catch (diagnostic|diagnostic_group $error) {
			if ($family !== 'shared' || !str_contains($error->getMessage(), 'unique<P>')) throw $error;
			continue;
		}
		if ($family === 'shared') throw new RuntimeException('Resident caller accepted a shared result as unique');
	}
} finally {
	foreach (glob("$dir/*") as $file) unlink($file);
	rmdir($dir);
}
