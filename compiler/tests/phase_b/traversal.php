<?php

declare(strict_types=1);
namespace scpp\compiler;

if ($argc !== 3) throw new \InvalidArgumentException('Expected an empty work directory and a Runtime 2 SDK');
putenv('SCPP_GENERIC_VISIBILITY=shared');
$runtime_modules = ['numeric'];
$model = <<<'PHS'
function twice<T>(T $x):T where T:Integer {return $x+$x;}
function relay<T>(T $x):T where T:Integer {return twice<T>($x);}
function declined<T>(T $x):int where T:Element { $read function<T(int)> = fn(int $i):T => $x;return 0;}
PHS;
$pair = 'echo (int)relay<uint8>((uint8)130),"|",(int)relay<uint16>((uint16)130);';
$many = str_repeat($pair, 50);
$changes = [
	[$model, $pair, null],
	[$model, $many, null],
	[str_replace('$x+$x', '$x+$missing', $model), $many, 'Unknown or not-yet-initialized local/global: missing'],
	[$model, $many, null],
];
$unchanged_through = 0;
$previous = [];
/** @param string[] $emitted */
$inspect_edit = static function (Incremental_Project $project, int $edit /** uint32 */, int $prepared /** uint32 */,
	array $emitted /** list<string> */) use (&$previous): void
{
	static $grown_caller = null;
	$entry = $project->session()->entry;
	if ($edit === 1) $grown_caller = $entry->entry->ast;
	if ($edit === 3 && $grown_caller !== $entry->entry->ast) {
		throw new \RuntimeException('Unchanged caller reparsed after failed helper edit');
	}
	$functions = $entry->sources['types.phs']->ast->functions();
	if ($edit === 1 && ($prepared !== 1 || $emitted !== ['app/main.phs'])) {
		throw new \RuntimeException("Caller growth prepared $prepared bodies and emitted " . json_encode($emitted));
	}
	foreach (['twice', 'relay'] as $index => $name) {
		$fn = $functions[$index];
		$body = $fn->prepared_body();
		$counts = [$body->statement_visits, $body->expression_visits, $body->name_lookups];
		$publication = [$body, $body->demands(), $fn->generic_summary];
		$expected = $name === 'twice' ? [1, 3, 2] : [1, 2, 2];
		if ($counts !== $expected || !$fn->generic_summary || ($edit === 1 && $publication !== $previous[$name])
			|| ($edit === 3 && $publication[1] === $previous[$name][1])) {
			throw new \RuntimeException("Unexpected $name publication at edit $edit, visits " . json_encode($counts));
		}
		$previous[$name] = $publication;
	}
};
require __DIR__ . '/../collection_edit_check.php';
