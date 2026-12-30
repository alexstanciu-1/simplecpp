<?php

declare(strict_types=1);
require_once __DIR__ . '/../boot.php';
use scpp\compiler\{Incremental_Project, entry_target, prepared_program, prepared_entry};

// Test-only line protocol keeps the real compiler objects resident while Python edits files and invokes Ninja.
$standard = ($argv[3] ?? '') === '--standard';
if ($standard) {
	require_once __DIR__ . '/../host/library.php';
	array_pop($argv);
}
if (isset($argv[3]) && $argv[3] !== '--ir-cpp') throw new InvalidArgumentException('Expected --ir-cpp before native model names');
$project = new Incremental_Project($argv[1], $argv[2], new entry_target(31), native_models: array_slice($argv, 4));
$handle = null;
while (($line = fgets(STDIN)) !== false) {
	try {
		$request = json_decode($line, true, flags: JSON_THROW_ON_ERROR);
		if ($request === 'check_stale') {
			try {
				$handle->require_prepared();
				throw new RuntimeException('Old emission handle accepted');
			}
			catch (LogicException) {
			}
			$response = ['stale_rejected' => true];
		}
		else {
			$start = hrtime(true);
			$options = $request['optimize_functions'] ?? [];
			$response = $standard ? scpp\compiler\Library_Build::with_project($argv[1], $argv[2], null, false,
				static fn($session) => $project->run($options, $session)) : $project->run($options);
			$response['php_ms'] = (hrtime(true) - $start) / 1e6;
			$session = $project->session();
			if ($handle === null) {
				$files = $session->files();
				$entry = $session->entry_key();
				$handle = new prepared_program($entry, $files, new prepared_entry($files[$entry], new entry_target(31)), $session);
			}
			$response['source_count'] = count($session->files());
		}
	}
	catch (Throwable $error) {
		$response = ['error' => $error->getMessage()];
	}
	echo json_encode($response, JSON_THROW_ON_ERROR) . "\n";
	flush();
}
