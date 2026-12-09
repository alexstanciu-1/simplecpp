<?php
declare(strict_types=1);

namespace scpp\compiler;

require 'compiler/boot.php';

function check(bool $ok, string $reason): void
{
	if (!$ok) throw new \LogicException($reason);
}

$dir = sys_get_temp_dir() . '/cursor-generation-' . bin2hex(random_bytes(6));
mkdir($dir);
try {
	file_put_contents("$dir/module.json", '{}');
	file_put_contents("$dir/main.phs", 'return 8;');
	$source = 'namespace Feed { function rows():Iterator<int,string> { $a = 1; yield "a" => $a; } }';
	file_put_contents("$dir/feed.phs", $source);
	$compiler = new Incremental_Project($dir, "$dir/out", new entry_target(31));
	$compiler->run();
	$oldFunction = $compiler->session()->scope->resolve('func:Feed\\rows');
	$oldFile = $oldFunction->root();
	$old = $oldFunction->return_type_def();
	$name = $old->cpp_type();
	check($name === Cpp_Emitter::function_name($oldFunction) . 'cursor' && $name === 'Feed_ns_rows_cursor', 'Wrong qualified spelling');
	$value = $old->iteration_value_type();
	$key = $old->iteration_key_type();
	check($value === type_int64::instance() && $key === type_string::instance(), 'Wrong yield types');

	$oldLayouts = (new Cpp_Emitter())->generator_plans($oldFile);
	$oldEmitter = new Cpp_Emitter(generator_layouts: $oldLayouts);
	$plan = new \ReflectionMethod($oldEmitter, 'generator_plan');
	$oldPlan = $plan->invoke($oldEmitter, $old);

	file_put_contents("$dir/feed.phs", str_replace('$a = 1;', '$extra = "changed"; $a = 2;', $source));
	clearstatcache(true, "$dir/feed.phs");
	$compiler->run();
	$current = $compiler->session()->scope->resolve('func:Feed\\rows')->return_type_def();
	check($current !== $old && $old->producer() === $oldFunction && $current->producer() !== $oldFunction, 'Wrong producer generation');
	// Seed a standalone emitter with the first publication to exercise a same-key cache miss.
	$emitter = new Cpp_Emitter(generator_layouts: $oldLayouts);
	$newPlan = $plan->invoke($emitter, $current);
	check($oldPlan->text !== $newPlan->text && !str_contains($oldPlan->text, 'local_1_type') &&
		str_contains($newPlan->text, 'local_1_type'), 'Same-name cursor reused the wrong suspension layout');
	check($plan->invoke($oldEmitter, $old)->text === $oldPlan->text, 'Old layout changed when revisited');

	$fileRef = \WeakReference::create($oldFile);
	$producerRef = \WeakReference::create($oldFunction);
	unset($oldFunction, $oldFile);
	gc_collect_cycles();
	check($fileRef->get() === null && $producerRef->get() === null, 'Cursor kept retired syntax alive');
	try {
		$old->producer();
		throw new \LogicException('Retired producer is still accessible');
	} catch (\LogicException $e) { check($e->getMessage() === 'Generator producer has expired', 'Wrong expiry diagnostic'); }
	check($old->cpp_type() === $name && $old->iteration_value_type() === $value && $old->iteration_key_type() === $key,
		'Retirement changed cursor identity or spelling');
	check($plan->invoke($emitter, $current)->text === $newPlan->text, 'Current layout changed after retirement');
} finally {
	$paths = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
	foreach ($paths as $path) $path->isDir() ? rmdir($path->getPathname()) : unlink($path->getPathname());
	rmdir($dir);
}
