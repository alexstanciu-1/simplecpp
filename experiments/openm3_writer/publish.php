<?php
// Retain the pinned production C++ publisher while the physical object layout is varied.
require $argv[1] . '/compiler/boot.php';
use scpp\compiler\{Incremental_Project, Native_Target};
$project = new Incremental_Project($argv[2], $argv[3], Native_Target::load($argv[1] . '/build/clang/native-layout/facts.json'));
while (fgets(STDIN) !== false) {
	try {
		$project->run();
		echo "ok\n";
	} catch (Throwable $e) {
		fwrite(STDERR, $e->getMessage() . "\n");
		exit(1);
	}
	fflush(STDOUT);
}
