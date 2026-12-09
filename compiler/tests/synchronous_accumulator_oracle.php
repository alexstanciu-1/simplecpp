<?php

declare(strict_types=1);

require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/emit_cpp/program.php';
use scpp\compiler\{Cpp_Identifier, Cpp_Partitions, Lowered_Cpp_Program, Program_Frontend, cpp_partition_source, entry_target, flavor, source_file};

[$body, $worker] = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
// Joined jobs are admitted by fresh program preparation. Repeat valid, invalid and restored inputs.
$frontend = new Program_Frontend();
$compile = static function (Program_Frontend $compiler, string $text): array {
	$files = ['worker.phs' => new source_file('worker.phs', $text, flavor::php),
		'main.phs' => new source_file('main.phs', 'return 0;', flavor::php)];
	return Lowered_Cpp_Program::emit($compiler->prepare_sources('main.phs', $files, new entry_target(31)))->files;
};
$before = $compile($frontend, $worker);
try {
	$compile($frontend, str_replace('value: $v = $part', 'value: $v = $cells', $worker));
	throw new LogicException('Invalid worker accepted');
} catch (scpp\compiler\diagnostic|scpp\compiler\diagnostic_group $error) {
	if (!str_contains($error->getMessage(), 'Inline job value binding requires')) throw $error;
}
if ($compile($frontend, $worker) !== $before || $compile(new Program_Frontend(), $worker) !== $before) {
	throw new LogicException('Recovered worker output differs from fresh');
}
// Force the partition threshold while preserving the exact marker bytes supplied to the splitter.
$source = new cpp_partition_source('', [$body], ['probe'], names: ['marker']);
$unit = str_repeat(' ', 2 * Cpp_Partitions::MINIMUM_BYTES);
$files = [];
$split = Cpp_Partitions::plan('test', '', $unit, $source, null, $files);
$table = 'scpp_lines_' . Cpp_Identifier::qualified_path('test:marker');
echo json_encode([$table, $unit, $files[$split->locations]], JSON_THROW_ON_ERROR);
