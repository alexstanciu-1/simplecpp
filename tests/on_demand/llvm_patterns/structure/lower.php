<?php

declare(strict_types=1);
require $argv[1] . '/compiler/boot.php';
use scpp\compiler\{Incremental_Preparation, Llvm_Entry, Native_Target, Project_Compiler, prepared_entry};

$target = Native_Target::load($argv[2]);
$session = (new Project_Compiler())->frontend($argv[3]);
Incremental_Preparation::prepare($session, $target);
$entry = new prepared_entry($session->files()[$session->entry_key()], $target);
$hash = hash('sha256', Llvm_Entry::emit($entry));
memory_reset_peak_usage();
$base = memory_get_usage();
$times = [];
for ($i = 0; $i < (int)$argv[4]; ++$i) {
	$start = hrtime(true);
	$ir = Llvm_Entry::emit($entry);
	$times[] = (hrtime(true) - $start) / 1e6;
	if (hash('sha256', $ir) !== $hash) throw new RuntimeException('Unstable IR');
	unset($ir);
}
echo json_encode(['ms' => $times, 'hash' => $hash, 'rss_kib' => getrusage()['ru_maxrss'],
	'base' => $base, 'peak' => memory_get_peak_usage()], JSON_THROW_ON_ERROR);
