<?php

declare(strict_types=1);
namespace scpp\compiler;

if ($argc !== 3) throw new \InvalidArgumentException('Expected a work directory and a Runtime 2 SDK');
putenv('SCPP_GENERIC_VISIBILITY=shared');

// Only the probe changes. Its result and the caller's original row remain independently observable.
$main = <<<'PHS'
$v vector<int>=[2];
$a Unit<int>={filename:"A",nodes:$v};
echo probe<int>($a),"|",$a->filename,$a->nodes[0],count($a->nodes);
return 8;
PHS;
$model = <<<'PHS'
data struct Unit<X> {public string $filename;public vector<X> $nodes;}
function id<U>(U $a):U where U:Element {return $a;}
function change<U>(Unit<U> $a):int where U:Integer {
    $a->nodes[0]++;
    $a->nodes[]=(U)8;
    return 10*(int)$a->nodes[0]+count($a->nodes);
}
function probe<T>(Unit<T> $a):int where T:Integer {
PHS;
$echo = 'echo $a->filename,(int)$a->nodes[0],count($a->nodes),"|";';
$inline = $model . '$n=change<T>(id<Unit<T>>($a));' . $echo . 'return $n;}';
$local = $model . '$b=id<Unit<T>>($a);$n=change<T>($b);';
$named = $local . $echo . 'return $n;}';
$typed = str_replace('$b=id', '$b Unit<T>=id', $named);
$silent = $local . 'return $n;}';
$filename = $local . 'echo $a->filename,"|";return $n;}';
$changes = [
	[$inline, $main, null],
	[$named, $main, null],
	[$typed, $main, null],
	[str_replace('return $n;', 'return $missing;', $typed), $main, 'Unknown or not-yet-initialized local/global: missing'],
	[$typed, $main, null],
	[$silent, $main, null],
	[$filename, $main, null],
	[$named, $main, null],
	[$inline, $main, null],
];
$unchanged_through = array_key_last($changes);
require __DIR__ . '/../collection_edit_check.php';

// A shared failure in both compilers could hide a missing helper or a stale input mapping.
$verified = $versions = [];
foreach ($changes as $edit => [$source, , $error]) {
	if ($error) continue;
	$directory = "$work/fresh-$edit";
	$manifest = json_decode(file_get_contents("$directory/llvm-manifest.json"), true, flags: JSON_THROW_ON_ERROR);
	$ir = '';
	foreach ($manifest['sources'] as $path) {
		$text = file_get_contents("$directory/$path");
		$ir .= $text;
		$key = hash('sha256', $text);
		if (isset($verified[$key])) continue;
		$verify = proc_open(['opt-18', '-passes=verify', '-disable-output', "$directory/$path"], [], $pipes);
		if (!is_resource($verify) || proc_close($verify) !== 0)
			throw new \RuntimeException("Invalid LLVM IR at edit $edit in $path");
		$verified[$key] = true;
	}
	foreach (['probe', 'id', 'change'] as $name) {
		if (preg_match_all("/^define i64 @fn_g\\.$name\\(([^)]*)\\)/m", $ir, $definitions) !== 1
			|| preg_match_all("/call i64 @fn_g\\.$name\\(([^)]*)\\)/", $ir, $calls) !== 1
			|| str_contains($ir, '_generic_internal_' . strlen($name) . "_{$name}_")
			|| substr_count($definitions[1][0], 'ptr ') !== substr_count($calls[1][0], 'ptr '))
			throw new \RuntimeException("Unexpected shared $name publication at edit $edit");
	}
	if (!preg_match('/^define i64 @fn_g\.probe\([^)]*\) \{(.*?)^\}/ms', $ir, $body)
		|| !preg_match('/call i64 @fn_g\.id\(ptr %drow_0, ptr (%[-.\w]+), ptr (%[-.\w]+)\).*call i64 @fn_g\.change\(/s', $body[1], $row)
		|| $row[1] === $row[2])
		throw new \RuntimeException("Expected independent input and result rows before change at edit $edit");
	$hash = hash('sha256', $body[1]);
	$versions[$source] ??= $hash;
	if ($versions[$source] !== $hash) throw new \RuntimeException("Frame changed after recovery at edit $edit");
}
if (count(array_unique([$versions[$named], $versions[$silent], $versions[$filename]])) !== 3)
	throw new \RuntimeException('Changing the inner observations had no effect on the generated probe');
echo count($changes), " shared frame edits matched fresh compilation, ", count($verified), " distinct LLVM units verified\n";
