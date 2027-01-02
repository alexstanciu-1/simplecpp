<?php

declare(strict_types=1);
namespace scpp\compiler;

if ($argc !== 3) throw new \InvalidArgumentException('Expected a work directory and a Runtime 2 SDK');
putenv('SCPP_GENERIC_VISIBILITY=shared');
$main = 'echo add_mixed<int,byte>(2,3),add_mixed<byte,int>((byte)4,5); return 8;';
$header = 'function add_mixed<T,U>(T $x,int $y):T where T:Integer,U:Integer {return ';
$add = $header . '$x+$y;}';
$sub = $header . '$x-$y;}';
$cast = $header . '$x+(int)(U)$y;}';
// Only the cast needs U. Changing the operator alone leaves the caller's descriptors intact.
$changes = [
	[$add, $main, null],
	[$sub, $main, null],
	[$cast, $main, null],
	[$header . '$x+$missing;}', $main, 'Unknown or not-yet-initialized local/global: missing'],
	[$add, $main, null],
];
$caller_unit = null;
/** @param string[] $emitted */
$inspect_edit = static function (Incremental_Project $project, int $edit /** uint32 */, int $prepared /** uint32 */,
	array $emitted /** list<string> */) use (&$caller_unit, $argv): void
{
	$manifest = json_decode(file_get_contents("$argv[1]/fresh-$edit/llvm-manifest.json"), true, flags: JSON_THROW_ON_ERROR);
	$caller_unit ??= $manifest['entry'];
	$module = dirname($caller_unit);
	$producer = $module === '.' ? 'types.phs' : "$module/types.phs";
	if ($caller_unit !== $manifest['entry'] || basename($caller_unit) !== 'main.phs'
		|| !isset($manifest['sources'][$caller_unit], $manifest['sources'][$producer])) {
		throw new \RuntimeException("Missing or changed module identity at edit $edit");
	}
	$function = $project->session()->entry->sources['types.phs']->ast->functions()[0];
	$body = $function->prepared_body();
	$visits = [$body->statement_visits, $body->expression_visits, $body->name_lookups];
	if ($visits !== [1, $edit === 2 ? 5 : 3, 2]) {
		throw new \RuntimeException("Unexpected mixed body visits at edit $edit " . json_encode($visits));
	}
	if ($edit === 0) return;
	sort($emitted);
	$expected = $edit === 1 ? [$producer] : [$caller_unit, $producer];
	if ($prepared !== 1 || $emitted !== $expected) {
		throw new \RuntimeException("Prepared $prepared bodies and emitted " . json_encode($emitted) . " at edit $edit");
	}
};
$unchanged_through = array_key_last($changes);
require __DIR__ . '/../collection_edit_check.php';
$original = $products("$work/fresh-0")[$caller_unit];
if ($original !== $products("$work/fresh-1")[$caller_unit] || $original === $products("$work/fresh-2")[$caller_unit]
	|| $original !== $last[$caller_unit]) {
	throw new \RuntimeException('Caller IR must change only while the extra descriptor is needed');
}
echo count($changes), " mixed Integer edits matched fresh compilation\n";
