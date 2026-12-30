<?php

declare(strict_types=1);

use scpp\compiler\{Incremental_Project, Native_Build, Native_Target};

require $argv[1] . '/compiler/boot.php';
require_once $argv[1] . '/compiler/host/native_build.php';

$target = Native_Target::load($argv[1] . '/build/clang/native-layout/facts.json');
$project = new Incremental_Project($argv[2], $argv[3], $target);
while (fgets(STDIN) !== false) {
	try {
		$result = $project->run();
		$result['native'] = Native_Build::run($argv[3], $argv[4], Native_Build::configuration($argv[5], llvm: false));
	} catch (Throwable $error) {
		$result = ['error' => $error->getMessage()];
	}
	echo json_encode($result, JSON_THROW_ON_ERROR), "\n";
	flush();
}
