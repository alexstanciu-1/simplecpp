<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/lowering/scalars.php';
require_once __DIR__ . '/../05_backend/emit_cpp/unit.php';
require_once __DIR__ . '/../05_backend/emit_llvm/unit.php';

$sources = [];
foreach (['main.phs' => 'function leaf():int{return 2;} return provider(2);', 'lib.phs' => 'function provider(int $n):int{return $n+leaf();}'] as $name => $text) {
	$sources[$name] = new source_file($name, $text, flavor::php);
}
$prepared = (new Program_Frontend())->prepare_sources('main.phs', $sources, new entry_target(31));
$publication = new Lowering_Publication($prepared);
$provider = $publication->units['lib.phs']->symbols['func:provider'];
$caller = $publication->body('main.phs', 'func:main');
if (isset($provider->body) || $caller->signatures['provider'] !== $provider->contract) throw new \RuntimeException('Expected signature-only use');
$units = $publication->finish();
if ($provider->body->signatures['leaf'] !== $units['main.phs']->symbols['func:leaf']->contract) throw new \RuntimeException('Reverse import lost');
$prepared->files['lib.phs']->begin_preparation();
try {
	$publication->body('main.phs', 'func:main');
	throw new \RuntimeException('Stale generation accepted');
} catch (\LogicException) {
}
unset($publication, $prepared);
foreach ([new Scalar_Cpp(true), new Scalar_Llvm(true)] as $emitter) {
	$emitter->function($caller);
	$output = $emitter->finish();
	if (!str_contains($output, 'fn_provider')) throw new \RuntimeException('Missing imported call after detachment');
}

$sources['lib.phs'] = new source_file('lib.phs', 'function provider(int $n):int{return 7;}', flavor::php);
$next = new Lowering_Publication((new Program_Frontend())->prepare_sources('main.phs', $sources, new entry_target(31)));
$updated = $next->finish();
if ($updated['lib.phs']->symbols['func:provider']->contract === $provider->contract
	|| isset($updated['lib.phs']->symbols['func:provider']->body->signatures['leaf'])) throw new \RuntimeException('Stale dependency after edit');
unset($sources['lib.phs']);
try {
	(new Program_Frontend())->prepare_sources('main.phs', $sources, new entry_target(31));
	throw new \RuntimeException('Deleted provider resolved');
} catch (diagnostic) {
}

$sources = [];
foreach (['main.phs', 'provider.phs'] as $name) {
	$sources[$name] = new source_file($name, file_get_contents(__DIR__ . '/fixtures/lowered_ir/published_collection_returns/' . $name), flavor::php);
}
$prepared = (new Program_Frontend())->prepare_sources('main.phs', $sources, new entry_target(31));
$publication = new Lowering_Publication($prepared);
$provider = $publication->units['provider.phs'];
$caller = $publication->body('main.phs', 'func:main');
foreach (['select_words' => 'nullable_vector_string', 'select_names' => 'nullable_hash_int64_string', 'select_box' => null] as $name => $storage) {
	$symbol = $provider->symbols['func:' . $name];
	$contract = $symbol->contract;
	if (isset($symbol->body) || $caller->signatures[$name] !== $contract) {
		throw new \RuntimeException("Expected signature-only use of $name");
	}
	if ($storage === null ? !$contract->record_result
		: $contract->output !== $storage || $contract->native_result_storage === null || !$contract->indirect_result()) {
		throw new \RuntimeException("Missing published storage for $name");
	}
}
unset($publication, $prepared);
foreach ([new Scalar_Cpp(true), new Scalar_Llvm(true)] as $emitter) {
	$emitter->function($caller);
	$output = $emitter->finish();
	if (!str_contains($output, 'fn_select_words') || !str_contains($output, 'fn_select_names') || !str_contains($output, 'fn_select_box')) {
		throw new \RuntimeException('Missing imported collection result call after detachment');
	}
}

// Inspect native projections even when an installed SDK would substitute standard collections.
$source = 'function inspect(vector<bool> $bits, hash<uint8,int> $bytes):void {var_dump($bits);var_dump($bytes);}';
$files = ['main.phs' => new source_file('main.phs', $source, flavor::php)];
$prepared = (new Program_Frontend())->prepare_sources('main.phs', $files, new entry_target(31));
$unit = (new Lowering_Publication($prepared))->finish()['main.phs'];
$emitter = new Scalar_Llvm(true, independent: true);
$emitter->unit($unit);
$output = $emitter->finish();
if (!str_contains($output, '@scpp_hash_byte_iteration_next') || substr_count($output, '.raw = load i8, ptr') !== 2) {
	throw new \RuntimeException('Expected byte loads for native boolean and unsigned byte visits');
}

// A resident backend must recheck retained uses even without a source edit.
require_once __DIR__ . '/../05_backend/emit_cpp/program.php';
require_once __DIR__ . '/../05_backend/emit_llvm/program.php';
$prepare = static function (string $expression): prepared_program {
	$files = [];
	foreach (['main.phs'=>'echo narrow(2); return 0;', 'lib.phs'=>'function narrow(int $x):int{return ' . $expression . ';}'] as $path => $text) {
		$files[$path] = new source_file($path, $text, flavor::php);
	}
	return (new Program_Frontend())->prepare_sources('main.phs', $files, new entry_target(31));
};
foreach ([false, true] as $llvm) {
	$emit = static fn($program, $old = null, $changed = []) => $llvm
		? new llvm_program_output($program, $old, $changed, [])
		: Lowered_Cpp_Program::emit($program, $old, $changed);
	$uses = static fn($output, $path) => $llvm ? $output->sources[$path]->requirements : $output->requirements[$path];
	$program = $prepare('(int)(byte)$x');
	$old = $emit($program);
	$required = $uses($old, 'lib.phs');
	$provided = $required->all() + $uses($old, 'main.phs')->all();
	$edge = $llvm ? 'symbol:scpp_generic_integer_error' : 'header:scpp/conversions.hpp';
	if (!isset($provided['checked-byte'], $provided[$edge])) throw new \RuntimeException("Missing checked conversion or $edge");
	foreach (array_keys($provided) as $role) {
		$program->session->bind_value_abi($program->session->value_abi(), services: array_diff_key($provided, [$role=>true]));
		try {
			$emit($program, $old);
			throw new \LogicException("Accepted missing $role");
		} catch (\RuntimeException $error) {
			if (!str_contains($error->getMessage(), $role)) throw $error;
		}
	}
	$program->session->bind_value_abi($program->session->value_abi(), services: $provided);
	if ($uses($emit($program, $old), 'lib.phs') !== $required) throw new \RuntimeException('Expected retained service uses');
	$program = $prepare('$x & 1');
	$edited = $uses($emit($program, $old, ['lib.phs'=>true]), 'lib.phs')->all();
	if (isset($edited['checked-byte']) || isset($edited[$edge]) || $edited !== $uses($emit($program), 'lib.phs')->all()) {
		throw new \RuntimeException('Stale checked conversion after final use was removed');
	}
}

$source = 'function check(string $s):bool { return $s === "live" && "ab" < $s; } echo check("live");return 0;';
$prepared = (new Source_Frontend())->prepare(new source_file('literal.phs', $source, flavor::php), new entry_target(31));
$dump = (new Lowering_Publication($prepared))->finish()['']->symbols['func:check']->body->dump();
if (!str_contains($dump, 'compare.literal.equal p0, bytes.6c697665') || !str_contains($dump, 'compare.literal.ordered bytes.6162, p0')) {
	throw new \RuntimeException('Literal comparison lost mode or operand order');
}
