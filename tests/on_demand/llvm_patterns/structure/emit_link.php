<?php

declare(strict_types=1);
require 'compiler/boot.php';
use scpp\compiler\{Cpp_Emitter, Incremental_Preparation, Llvm_Entry, Native_Target, Project_Compiler, prepared_entry};

$target = Native_Target::load('build/clang/native-layout/facts.json');
$session = (new Project_Compiler())->frontend($argv[1]);
Incremental_Preparation::prepare($session, $target);
$entry = new prepared_entry($session->files()[$session->entry_key()], $target);
while (($line = fgets(STDIN)) !== false) {
	$kind = trim($line);
	memory_reset_peak_usage();
	$start = hrtime(true);
	$source = $kind === 'cpp' ? (new Cpp_Emitter())->emit($entry) : Llvm_Entry::emit($entry);
	$rendered = hrtime(true);
	if (file_put_contents($argv[2] . '/unit.' . $kind, $source) !== strlen($source)) throw new RuntimeException('Write failed');
	echo json_encode([$start, $rendered, hrtime(true), memory_get_peak_usage()]), "\n";
	unset($source);
}
