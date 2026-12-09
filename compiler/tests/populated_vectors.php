<?php

declare(strict_types=1);
require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/emit_cpp/program.php';

use scpp\compiler\{flavor, source_file, Source_Frontend, entry_target, Lowered_Cpp_Program};

foreach ([flavor::cpp, flavor::php, flavor::js] as $flavor) {
	$source = match ($flavor) {
		flavor::php => '$values vector<int> = [true, 9.75, 8]; echo $values[0], $values[1]; return 8;',
		flavor::cpp => 'vector<int> values = [true, 9.75, 8]; echo values[0], values[1]; return 8;',
		flavor::js => 'let values: vector<int> = [true, 9.75, 8]; echo values[0], values[1]; return 8;',
	};
	$entry = (new Source_Frontend())->prepare(new source_file('literal', $source, $flavor), new entry_target(31));
	if ($entry->file->declaration_nodes[0]->body()->expression_visits !== 11) {
		throw new RuntimeException('Initializer or element was visited more than once');
	}
	$before = serialize($entry);
	$cpp = Lowered_Cpp_Program::standalone($entry);
	if (serialize($entry) !== $before) throw new RuntimeException('Lowering modified prepared facts');
	if (!str_contains($cpp, 'scpp::vector_int64') || str_contains($cpp, 'std::vector<')) {
		throw new RuntimeException('Literal did not use the published native vector type');
	}
}
echo "Populated vector conversion and pure lowering checks passed\n";
