<?php

declare(strict_types=1);
namespace scpp\compiler;

if ($argc !== 3) throw new \InvalidArgumentException('Expected a work directory and a Runtime 2 SDK');
putenv('SCPP_GENERIC_VISIBILITY=shared');

// The caller consumes both outcomes and discards another result. Keep its
// syntax unchanged through edits to return order, element type and layout.
$main = '$a=probe<int>(2); $b=probe<byte>(0); echo count($a),"|",count($b); probe<int>(0); return 8;';
$header = 'function probe<T>(T $z):vector<int> where T:Integer ';
$literal = $header . '{$a vector<int>=[7]; if ($z<1) return [9]; return $a;}';
$local = $header . '{$a vector<int>=[7]; if ($z>=1) return $a; return [9];}';
$branch = $header . '{$a vector<int>=[7]; $b vector<int>=[9]; return $z>=1 ? $a : $b;}';
$pending = $header . '{$a vector<int>=[7]; try {return $a;} finally {$a[0]=9;}}';
$cancel = str_replace('$a[0]=9;', 'throw new Exception("cancel");', $pending);
$slot = 'struct Slot {public int $id=7;} ' . str_replace('vector<int>', 'vector<Slot>', $header)
	. '{$x Slot; $x->id=(int)$z; $items vector<Slot>=[$x]; return $items;}';
$managed = str_replace('public int $id=7;', 'public string $name="a managed name beyond inline storage"; public int $id=7;', $slot);
$changes = [
	[$literal, $main, null],
	[$local, $main, null],
	[$branch, $main, null],
	[$pending, $main, null],
	[$cancel, $main, null],
	[str_replace('$a[0]=9;', 'return $a;', $pending), $main, 'Return cannot leave a finally block'],
	[$pending, $main, null],
	[$slot, $main, null],
	[$managed, $main, null],
	[str_replace('return $items;', 'return $missing;', $managed), $main, 'Unknown or not-yet-initialized local/global: missing'],
	[$managed, $main, null],
	[$slot, $main, null],
	[$local, $main, null],
	[$local, 'return 8;', null],
	[$literal, $main, null],
];
$unchanged_through = 12;
require __DIR__ . '/../collection_edit_check.php';

// A matching pair of builds can still publish a projected result or omit
// the changed element layout from the unchanged caller.
$layouts = $verified = [];
foreach ($changes as $edit => [$source, $entry, $error]) {
	if ($error) continue;
	$directory = "$work/fresh-$edit";
	$manifest = json_decode(file_get_contents("$directory/llvm-manifest.json"), true, flags: JSON_THROW_ON_ERROR);
	// The entry and its sibling share a module prefix, even when dependencies use the same filenames.
	$caller_unit = $manifest['entry'] ?? null;
	if (!is_string($caller_unit) || basename($caller_unit) !== 'main.phs')
		throw new \RuntimeException("Missing main.phs entry identity at edit $edit");
	$module = dirname($caller_unit);
	$producer_unit = $module === '.' ? 'types.phs' : "$module/types.phs";
	$units = [$caller_unit, $producer_unit];
	foreach ($units as $unit) {
		if (!isset($manifest['sources'][$unit])) throw new \RuntimeException("Missing source identity $unit at edit $edit");
	}
	$ir = '';
	foreach ($manifest['sources'] as $path) {
		$text = file_get_contents("$directory/$path");
		$ir .= $text;
		// In particular, a discarded result must have a defined output address.
		$key = hash('sha256', $text);
		if (isset($verified[$key])) continue;
		$verify = proc_open(['opt-18', '-passes=verify', '-disable-output', "$directory/$path"], [], $pipes);
		if (!is_resource($verify) || proc_close($verify) !== 0)
			throw new \RuntimeException("Invalid LLVM IR at edit $edit in $path");
		$verified[$key] = true;
	}
	$count = preg_match_all('/^define [^@\n]+@fn_g\.probe\(([^)]*)\)/m', $ir, $matches);
	if ($count !== (int)($entry === $main) || str_contains($ir, '_generic_internal_5_probe_internal_')
		|| ($count && !str_starts_with($matches[1][0], 'ptr %result,'))
		|| (!$count && str_contains($ir, '@fn_g.probe('))) {
		throw new \RuntimeException("Unexpected delivery publication at edit $edit");
	}
	if ($source !== $slot && $source !== $managed) continue;
	$kind = $source === $slot ? 'plain' : 'managed';
	foreach ($units as $unit) {
		$text = file_get_contents("$directory/" . $manifest['sources'][$unit]);
		if (!preg_match('/^%r_Slot = type (.+)$/m', $text, $match))
			throw new \RuntimeException("Missing Slot layout in $unit at edit $edit");
		$layouts[$kind] ??= $match[1];
		if ($layouts[$kind] !== $match[1]) throw new \RuntimeException("Stale Slot layout in $unit at edit $edit");
	}
}
if ($layouts['plain'] === $layouts['managed']) throw new \RuntimeException('Element layout edit had no effect');
echo count($changes), " shared delivery edits matched fresh compilation, ", count($verified), " distinct LLVM units verified\n";
