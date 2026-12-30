<?php
declare(strict_types=1);

use scpp\compiler\{Program_Frontend, Program_Loader, entry_target, flavor, library_function, type_availability, type_registry, type_string};

require dirname(__DIR__, 3) . '/boot.php';
$dir = sys_get_temp_dir() . '/exports-' . bin2hex(random_bytes(6));
mkdir($dir);
try {
	$cases = [
		['export function answer(int $x): int { return $x; }', null],
		['export function answer(int &$x): int { return $x; }', null],
		['export function answer(bool &$x): bool { return $x; }', 'Unsupported export parameter'],
		['export function answer(int $x = 0): int { return $x; }', 'Unsupported export parameter'],
		['export function answer(): string { return "x"; }', null],
		['export function answer(const string &$s, int $i): string { return $s; }', null],
		['export function answer(const string &$s): int { return 1; }', null],
		['export function answer(string $s): string { return $s; }', 'Unsupported export parameter'],
		['export function answer(string &$s): string { return $s; }', 'Unsupported export parameter'],
		['export function answer(const int &$i): int { return $i; }', 'Unsupported export parameter'],
		['export function answer(): bool { return true; }', null],
		['export function answer(bool $flag): bool { return !$flag; }', null],
		['export function answer(const ?int &$n): int { return $n ?? 1; }', null],
		['export function answer(const ?bool &$b): bool { return $b ?? false; }', 'Unsupported export parameter'],
		['export function answer(const ?float &$f): int { return (int)($f ?? 0.0); }', 'Unsupported export parameter'],
		['export function answer(const ?string &$s): string { return $s ?? ""; }', null],
		['export function answer(): result_or_false<int> { return 0; }', null],
		['export function answer(): result<int> { return 0; }', 'Unsupported export'],
		['export function answer(): result_or_false<string> { return false_sentinel; }', null],
		['export function answer(): ?int { return null; }', 'Unsupported export'],
		['export function answer(?int $n): int { return $n ?? 0; }', 'Unsupported export parameter'],
		['export function answer(float $x): int { return (int)$x; }', null],
		['export function answer(float &$x): int { return 1; }', 'Unsupported export parameter'],
		['export function answer(const float &$x): int { return 1; }', 'Unsupported export parameter'],
		['export function answer(): float { return 1.0; }', 'Unsupported export'],
		['export function answer(): vector<string> { return []; }', 'Unsupported export'],
		['export function answer(const vector<string> &$xs): int { return 0; }', 'Unsupported export parameter'],
		['export function answer<T>(T $x): T { return $x; }', null],
		['export function answer<T>(T &$x): T { return $x; }', 'Unsupported export parameter'],
		['export function answer<T>(T $x): int { return 1; }', 'Unsupported generic export'],
		['export struct X {}', 'Expected individual function export'],
		['export { }', 'Expected individual function export'],
		['export namespace X {}', 'Expected individual function export'],
		['global $x int = 1;', 'Unsupported library initialization'],
		['return 1;', 'Top-level executable statements'],
	];
	$cases[] = ['export int answer(int x) { return x; }', null, flavor::cpp];
	$cases[] = ['export function answer(x: int): int { return x; }', null, flavor::js];
	$cases[] = ['export function answer($x$1: int): int { return $x$1; }', null, flavor::js];
	$cases[] = ["export def answer(x: int) -> int:\n    return x\n", null, flavor::python];
	foreach ($cases as $case) {
		[$body, $error] = $case;
		$syntax = $case[2] ?? flavor::php;
		$path = 'ops.' . $syntax->source_extension();
		file_put_contents("$dir/$path", $body);
		$s = Program_Loader::modules(['lib'=>['root'=>$dir, 'sources'=>[$path=>$syntax], 'dependencies'=>[]]], 'lib', library:true);
		$s->configure_library('lib', []);
		try {
			$p = (new Program_Frontend())->prepare($s, new entry_target(31));
			$fn = $p->entry->file->declarations['func:answer'];
			if ($error !== null || !$fn->exported || $s->entry->entry !== null) {
				throw new LogicException("Unexpected admission: $body");
			}
			if (!$fn->generic_parameters) {
				$header = library_function::header('lib', $fn);
				$import = library_function::installed('lib', 'answer', $header);
				if ($import->return_type_def() !== $fn->return_type_def()) throw new LogicException('Lost result identity');
				foreach ($fn->parameters as $slot => $parameter) {
					if ($import->is_reference($slot) !== ($parameter->mode === scpp\compiler\passing_mode::reference)
						|| $import->is_const_reference($slot) !== ($parameter->mode === scpp\compiler\passing_mode::readonly_reference)
						|| $import->parameters[$slot] !== $parameter->type_def() || $import->parameter_names[$slot] !== $parameter->name()) {
						throw new LogicException('Lost parameter identity');
					}
				}
			}
		} catch (RuntimeException $e) {
			if ($error === null || !str_contains($e->getMessage(), $error)) throw $e;
		}
	}
	try {
		library_function::installed('lib', 'answer', [
			'parameters'=>[], 'result'=>'result<int64>', 'symbol'=>'fn_Q_export_6c6962_616e73776572', 'abi'=>'ordinary-v2',
		]);
		throw new LogicException('Admitted a Runtime 2 checked result in the legacy package profile');
	} catch (RuntimeException $error) {
		if (!str_contains($error->getMessage(), 'Invalid exported signature')) throw $error;
	}

	$signature = ['parameters'=>[
		['name'=>'s', 'mode'=>'readonly_reference', 'type'=>'string'],
		['name'=>'i', 'mode'=>'value', 'type'=>'int64'],
	], 'result'=>'string', 'symbol'=>'fn_' . library_function::identity('lib', 'answer'), 'abi'=>'managed-v1'];
	$binding = library_function::installed('lib', 'answer', $signature);
	if ($binding->parameters !== [type_string::instance(), type_registry::integer()] || !$binding->is_const_reference(0)
		|| $binding->is_const_reference(1) || !$binding->fresh_owner || $binding->parameter_names !== ['s', 'i']) {
		throw new LogicException('Lost ordinary parameter or ownership facts');
	}
	$available = new type_availability();
	$original = $available->with_library(null, ['func:answer'=>$binding]);
	foreach ([['result'=>'int64'], ['parameters'=>[['type'=>'vector<string>']]]] as $edit) {
		$other = library_function::installed('lib', 'answer', array_replace_recursive($signature, $edit));
		if ($other->needs_collections() && $available->allows_call($other)) throw new LogicException('Missing vector provider accepted');
		if ($original->same_as($available->with_library(null, ['func:answer'=>$other]))) throw new LogicException('Stale library signature');
	}
	// The importer validates the complete application even before an SDK binds its record identity.
	$borrow = array_replace_recursive($signature, ['abi'=>'ordinary-v2', 'parameters'=>[
		['type'=>'hash<string,int64>'], ['type'=>'vector<bool_t>', 'mode'=>'readonly_reference'],
	]]);
	$pair = library_function::installed('lib', 'answer', $borrow);
	if (!$pair->needs_collections() || $available->allows_call($pair) || $pair->supports_collections(['hash'=>'Dict'])
		|| $pair->supports_collections(['vector'=>'List']) || !$pair->supports_collections(['hash'=>'Dict','vector'=>'List'])) {
		throw new LogicException('Incomplete provider checks');
	}
	foreach ([['result'=>'hash<string,int64>'], ['abi'=>'managed-v1'], ['parameters'=>[['mode'=>'reference']]],
		['parameters'=>[['mode'=>'value']]], ['parameters'=>[['type'=>'hash<string>']]],
		['parameters'=>[['type'=>'hash<string,int>']]], ['parameters'=>[['type'=>'hash<string,Unknown>']]],
		['parameters'=>[1=>['type'=>'vector<int64,int64>']]]] as $mutation) {
		try {
			library_function::installed('lib', 'answer', array_replace_recursive($borrow, $mutation));
			throw new LogicException('Invalid collection signature admitted');
		} catch (RuntimeException $error) {
			if (!str_contains($error->getMessage(), 'Invalid')) throw $error;
		}
	}
	foreach ([['result'=>'bool'], ['result'=>'result<string>', 'abi'=>'ordinary-v2'],
		['abi'=>'ordinary-v2', 'parameters'=>[['type'=>'nullable<bool_t>']]],
		['abi'=>'ordinary-v2', 'parameters'=>[['type'=>'nullable<float64>']]],
		['abi'=>'unknown'], ['symbol'=>'fn_other'], ['parameters'=>null],
		['parameters'=>[['mode'=>'value']]], ['parameters'=>[['name'=>'i']]], ['parameters'=>[['type'=>'vector<int>']]],
		['parameters'=>[1=>['mode'=>'readonly_reference']]], ['parameters'=>[['default'=>1]]]] as $mutation) {
		try {
			library_function::installed('lib', 'answer', array_replace_recursive($signature, $mutation));
			throw new LogicException('Invalid signature admitted');
		} catch (RuntimeException $error) {
			if (!str_contains($error->getMessage(), 'Invalid')) throw $error;
		}
	}
	foreach ([
		['$x="a"; $y=answer(i: 1, s: $x); return 0;', null],
		['$x=1; $y=answer($x, 1); return 0;', 'exact storage type'],
		['$y=answer("a", 1); return 0;', 'stable variable storage'],
	] as [$body, $error]) {
		file_put_contents("$dir/ops.phs", $body);
		$s = Program_Loader::modules(['app'=>['root'=>$dir, 'sources'=>['ops.phs'=>flavor::php], 'entry'=>'ops.phs', 'dependencies'=>[]]], 'app');
		$s->configure_library(null, ['func:answer'=>$binding]);
		try {
			(new Program_Frontend())->prepare($s, new entry_target(31));
			if ($error !== null) throw new LogicException("Unexpected call admission: $body");
		} catch (RuntimeException $e) {
			if ($error === null || !str_contains($e->getMessage(), $error)) throw $e;
		}
	}
	echo count($cases) . " library declaration cases passed\n";
} finally {
	foreach (glob("$dir/ops.*") as $file) unlink($file);
	rmdir($dir);
}
