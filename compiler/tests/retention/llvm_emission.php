<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../../boot.php';

/** Keep one application alive across edits from the test driver. Return only counts and diagnostics. */
$project = new Incremental_Project($argv[1], $argv[2], new entry_target(31), llvm: true);
while (($line = fgets(STDIN)) !== false) {
	$start = hrtime(true);
	try {
		$result = $project->run();
	} catch (\Throwable $error) {
		$result = ['error' => $error->getMessage()];
	}
	$result['ns'] = hrtime(true) - $start;
	$result['memory'] = memory_get_usage();
	echo json_encode($result, \JSON_THROW_ON_ERROR) . "\n";
}
