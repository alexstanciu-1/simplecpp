<?php

declare(strict_types=1);

require_once __DIR__ . '/../boot.php';
use scpp\compiler\{Cpp_Emitter, Cpp_Partitions, Program_Frontend, ast_foreach_statement, entry_target, flavor, source_file};

[$source, $body, $worker] = json_decode(stream_get_contents(STDIN), true, flags: JSON_THROW_ON_ERROR);
$program = (new Program_Frontend())->prepare_sources('main.phs', ['main.phs' => new source_file('main.phs', $source, flavor::php)], new entry_target(31));
// Joined jobs are admitted by fresh program preparation. Repeat valid, invalid and restored inputs.
$frontend = new Program_Frontend();
$compile = static function (Program_Frontend $compiler, string $text): array {
	$files = ['worker.phs' => new source_file('worker.phs', $text, flavor::php),
		'main.phs' => new source_file('main.phs', 'return 0;', flavor::php)];
	return scpp\compiler\Cpp_Program::emit($compiler->prepare_sources('main.phs', $files, new entry_target(31)))->files;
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
$emitter = new Cpp_Emitter();
$file = $program->files['main.phs'];
$plan = array_values($emitter->generator_plans($file))[0];
$bindings = [];
$iteration = new ReflectionMethod($emitter, 'generator_iteration_layout');
(new ReflectionMethod($emitter, 'visit_generator_bindings'))->invoke(null, $file->functions()[0]->body(),
	static function ($local) use ($iteration, $emitter, &$bindings): void {
		if ($local instanceof ast_foreach_statement) {
			$headers = $types = [];
			$layout = $iteration->invokeArgs($emitter, [$local, &$headers, &$types]);
			$prefix = 'struct iteration_' . $local->start . '_type { ';
			$bindings[] = ['iteration', $local->start, substr($layout, strlen($prefix), -3)];
		} else {
			$bindings[] = ['local', (string)$local->storage_id(), $local->type_def()->cpp_type()];
		}
	});
$emitter->partition_definitions = [$body];
$emitter->partition_keys = ['probe'];
$emitter->partition_names = ['marker'];
$unit = '';
$files = [];
$split = Cpp_Partitions::split('test', '', $unit, $emitter, [], $files);
$table = 'scpp_lines_' . Cpp_Emitter::qualified_path('test:marker');
echo json_encode([$bindings, $plan->text, $table, $unit, $files[$split->locations]], JSON_THROW_ON_ERROR);
