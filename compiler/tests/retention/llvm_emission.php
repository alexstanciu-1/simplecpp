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
		if (isset($argv[3])) {
			require_once __DIR__ . '/../../host/llvm_build.php';
			$result['native'] = Llvm_Build::run($argv[2], $argv[3], Native_Build::configuration($argv[4]),
				$argv[5], $project->llvm_identity, $argv[6] ?? null);
		}
	} catch (\Throwable $error) {
		$result = ['error' => $error->getMessage()];
	}
	$result['ns'] = hrtime(true) - $start;
	$result['memory'] = memory_get_usage();
	echo json_encode($result, \JSON_THROW_ON_ERROR) . "\n";
}
