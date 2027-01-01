<?php

declare(strict_types=1);

namespace scpp\compiler;

require_once $argv[1] . '/boot.php';
require_once $argv[1] . '/05_backend/emit_cpp/program.php';
require_once $argv[1] . '/host/compilation.php';
require_once $argv[1] . '/host/syntax.php';

/** Keep unrelated diagnostics visible even on an expected rejection. */
function check_grant(callable $prepare, ?string $expected = null): ?string
{
	try {
		$prepare();
	}
	catch (diagnostic|diagnostic_group $error) {
		if ($expected !== null && str_contains($error->getMessage(), $expected)) return $error->getMessage();
		throw $error;
	}
	if ($expected !== null) throw new \RuntimeException("Expected $expected");
	return null;
}

/** Retain the implementation while changing only the consumer's published operation or signature. */
function hybrid_grant(string $source, ?string $reserve, string $body, bool $owned = false): void
{
	$methods = ['capacity'=>['int']];
	if ($reserve !== null) $methods['reserve'] = ['void', $reserve];
	$types = new type_availability();
	$types->bind_source_collections(['bindings'=>['vector'=>'RuntimeVector'], 'requirements'=>['vector'=>[
		'operations'=>$methods, 'projection'=>['values'=>'items', 'observe'=>['capacity']],
		'element_access'=>true, 'writable_iteration'=>true, 'owned_callable_element'=>$owned,
	]]], false);
	$frontend = new Source_Frontend();
	$publication = new Symbol_Publication();
	$files = [
		'vector'=>$frontend->collect(new source_file('vector.phs', $source, flavor::php), $publication,
			$types->with_buffer_operations(true, 'vector')),
		'entry'=>$frontend->collect(new source_file('entry.phs', '$v vector<int> = []; ' . $body, flavor::php),
			$publication, $types),
	];
	Program_Preparation::prepare('entry', $files, new entry_target(31), $publication->publish($files));
}

$target = new entry_target(31);
$frontend = new Source_Frontend();
check_grant(fn() => $frontend->prepare(new source_file('read.py', "v: vector<int> = [7]\nreturn v[0]", flavor::python), $target),
	$argv[2] === 'removed' ? 'Provider does not support Python indexed reads' : null);
check_grant(fn() => $frontend->prepare(new source_file('read.phs', '$v vector<int> = [7]; return $v[0];', flavor::php), $target));
check_grant(fn() => $frontend->prepare(new source_file('default.phs', '$v = [7]; return 0;', flavor::php), $target),
	$argv[2] === 'removed' ? 'Collection requires an explicitly typed local initializer' : null);
check_grant(fn() => $frontend->prepare(new source_file('typed.phs', '$v mixed = [7]; return 0;', flavor::php), $target));
check_grant(fn() => $frontend->prepare(new source_file('keyed.phs', '$v = ["k" => 7]; return 0;', flavor::php), $target));
if ($argv[2] !== 'full') exit(0);

$provider = <<<'PHS'
data struct Items<T> implements List<T>, Appendable<T> {
	public T $item;
	public function size():int {return 1;}
	public function at(int $index):T {return $this->item;}
	public function append(T $value):void {$this->item=$value;}
}
PHS;
$app = dirname($argv[1]) . '/app';
mkdir($app);
file_put_contents("$app/module.json", '{"entry":"main.phs","sources":["main.phs","items.phs"]}');
file_put_contents("$app/main.phs", '$v Items<int>; $v[]=7; return $v[0];');
$project = new Incremental_Project($app, "$app/out", $target);
$stamp = time();
foreach ([$provider, str_replace(', Appendable<T>', '', $provider), str_replace('append(T', 'append(int', $provider), $provider] as $i => $text) {
	file_put_contents("$app/items.phs", $text);
	touch("$app/items.phs", ++$stamp);
	$fresh = new Incremental_Project($app, "$app/fresh-$i", $target);
	$error = match ($i) {
		1 => 'Append requires an appendable collection',
		2 => 'Invalid or missing Appendable method: append',
		default => null,
	};
	$observed = check_grant(fn() => $project->run(), $error);
	if ($observed !== check_grant(fn() => $fresh->run(), $error)) throw new \RuntimeException('Fresh diagnostic differs');
	if ($error !== null && $observed !== check_grant(fn() => $project->run(), $error)) {
		throw new \RuntimeException('A failed edit was acknowledged');
	}
	if ($i === 1) {
		$frontend->prepare(new source_file('read.phs', $text . ' $v Items<int>; return $v[0];', flavor::php), $target);
	}
	if ($error === null) {
		$caller ??= $project->session()->entry->entry->ast;
		if ($caller !== $project->session()->entry->entry->ast || $project->run()['preparation']['prepared'] !== 0) {
			throw new \RuntimeException('Expected unchanged caller syntax and a settled publication');
		}
	}
}

Generic_Policy::select_compact(true);
Generic_Policy::select_projected_locals(true);
$source = file_get_contents(__DIR__ . '/../../runtime_2/collections/vector.phs');
if ($source === false) throw new \RuntimeException('Missing runtime vector');
foreach (['int', null, 'string', 'int'] as $reserve) {
	$error = match ($reserve) {
		null => '::reserve',
		'string' => 'Invalid or missing vector method: reserve',
		default => null,
	};
	check_grant(fn() => hybrid_grant($source, $reserve, '$v->reserve(2); return $v->capacity();'), $error);
	if ($reserve === null) hybrid_grant($source, null, 'return $v->capacity();');
}

// A published read operation must preserve its receiver even when it forwards the mutation.
foreach (['$this->items->clear()', '$this->clear()'] as $mutation) {
	$changed = str_replace('return $this->items->capacity();', $mutation . '; return 0;', $source, $matches);
	if ($matches !== 1) throw new \RuntimeException('Expected one vector capacity observer');
	check_grant(fn() => hybrid_grant($changed, 'int', 'return $v->capacity();'), 'read-only collection operation');
}

// A private source publication masks the default metadata grant for the same spelling.
foreach ([true, false, true] as $owned) {
	check_grant(fn() => hybrid_grant($source, 'int', '$calls vector<function<int()>>; return 0;', $owned),
		$owned ? null : 'Type does not accept arguments: function');
}
