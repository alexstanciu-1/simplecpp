<?php

declare(strict_types=1);
require_once __DIR__ . '/../boot.php';
use scpp\compiler\{Cpp_Emitter, Cpp_Publication, Generation_Cleanup, Incremental_Preparation, Llvm_Entry,
	Native_Target, Project_Compiler, prepared_entry};

// Single-source test driver. Each input line requests another build in this process.
$compiler = new Project_Compiler();
$target = Native_Target::load($argv[2]);
$session = null;
while (fgets(STDIN) !== false) {
	$session = $compiler->frontend($argv[1], $session);
	try {
		$report = Incremental_Preparation::prepare($session, $target);
		$key = $session->entry_key();
		$emitted = 0;
		if (isset($session->preparation_work->emission_sources()[$key])) {
			$entry = new prepared_entry($session->files()[$key], $target);
			Cpp_Publication::write($argv[3], Llvm_Entry::emit($entry));
			if (isset($argv[4])) Cpp_Publication::write($argv[4], (new Cpp_Emitter())->emit($entry));
			++$emitted;
		}
		$session->preparation_work->complete_emission();
		Generation_Cleanup::close($session);
		echo json_encode($report + ['emitted' => $emitted], JSON_THROW_ON_ERROR), "\n";
	}
	catch (RuntimeException $error) {
		Generation_Cleanup::failed($session);
		echo json_encode(['error' => $error->getMessage()], JSON_THROW_ON_ERROR), "\n";
	}
}
