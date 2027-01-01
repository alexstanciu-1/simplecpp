<?php

declare(strict_types=1);
namespace scpp\compiler;

if ($argc !== 3 && !($argc === 4 && in_array($argv[3], ['scale', 'width'], true)))
	throw new \InvalidArgumentException('Expected a work directory, a Runtime 2 SDK and optionally scale or width');
$sequence = $argv[3] ?? 'delivery';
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
if ($sequence === 'width') {
	// Keep the call unchanged, including across swaps of equal-arity descriptor slots.
	$main = '$a=make();echo probe<int>($a),"|",$a->x->initialized_count(),$a->y->initialized_count();return 8;';
	$changes = $widths = [];
	foreach ([[127, 127], [128, 2], [2, 128], [128, 126], [128, 127], [128, 126], [127, 127]] as [$x, $y]) {
		$source = 'data struct Box<X> {public buffer<X,' . $x . '> $x;public buffer<X,' . $y . '> $y;} '
			. 'function make():Box<int> {$v buffer<int,' . $x . '>;$w buffer<int,' . $y . '>;'
			. '$v->construct_next(2);$w->construct_next(3);$w->construct_next(4);return {x:$v,y:$w};}'
			. 'function leaf<U>(Box<U> $a):int where U:Integer {return 10*$a->x->initialized_count()+$a->y->initialized_count();}'
			. 'function probe<T>(Box<T> $a):int where T:Integer {return leaf<T>($a);}';
		// Each buffer needs its int64 elements and an aligned trailing tag.
		$widths[$source] = [8 * ($x + 1), 8 * ($y + 1)];
		$changes[] = [$source, $main, array_sum($widths[$source]) > 2048 ? 'plan.record_provider' : null];
	}
} elseif ($sequence === 'scale') {
	$short = $model . '$n=0;' . str_repeat('$n+=(int)$a->nodes[0];', 2) . 'return $n;}';
	$long = $model . '$n=0;' . str_repeat('$n+=(int)$a->nodes[0];', 90) . 'return $n;}';
	$nested = $model . str_repeat('change<T>(id<Unit<T>>($a));', 48) . 'return (int)$a->nodes[0];}';
	$scoped = $model . str_repeat('{$b=id<Unit<T>>($a);change<T>($b);}', 48) . 'return (int)$a->nodes[0];}';
	$changes = [
		[$short, $main, null],
		[$long, $main, null],
		[$nested, $main, null],
		[str_replace('return (int)$a->nodes[0];', 'return $missing;', $nested), $main, 'Unknown or not-yet-initialized local/global: missing'],
		[$nested, $main, null],
		[$scoped, $main, null],
		[$short, $main, null],
	];
} else {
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
}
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
	if (!preg_match('/^define i64 @fn_g\.probe\(([^)]*)\) \{(.*?)^\}/ms', $ir, $probe))
		throw new \RuntimeException("Missing shared probe at edit $edit");
	$names = $sequence === 'width' ? ['probe', 'leaf'] : ['probe', 'id', 'change'];
	foreach ($names as $name) {
		$expected = $name === 'probe' ? 1 : substr_count($source, "$name<") - 1;
		if (preg_match_all("/^define i64 @fn_g\\.$name\\(([^)]*)\\)/m", $ir, $definitions) !== (int)($expected > 0)
			|| preg_match_all("/call i64 @fn_g\\.$name\\(([^)]*)\\)/", $ir, $calls) !== $expected
			|| str_contains($ir, '_generic_internal_' . strlen($name) . "_{$name}_"))
			throw new \RuntimeException("Unexpected shared $name publication at edit $edit");
		foreach ($calls[1] as $args) {
			if (substr_count($definitions[1][0], 'ptr ') !== substr_count($args, 'ptr '))
				throw new \RuntimeException("Wrong shared $name call arity at edit $edit");
		}
	}
	$body = $probe[2];
	if ($sequence === 'width') {
		// Follow each concrete descriptor from the entry call to its declared field.
		preg_match('/call i64 @fn_g\.probe\(([^)]*)\)/', $ir, $call);
		$actual = array_combine(explode(', ', $probe[1]), explode(', ', $call[1]));
		$expected = $widths[$source];
		foreach (array_unique($expected) as $ordinal => $bytes) {
			$descriptor = $actual["ptr %dfield_0_$ordinal"] ?? '';
			if (!str_starts_with($descriptor, 'ptr @')
				|| !preg_match('/^' . preg_quote(substr($descriptor, 4), '/') . " = .*constant %physical \\{i64 $bytes,/m", $ir))
				throw new \RuntimeException("Wrong field $ordinal width at edit $edit");
		}
	} elseif ($sequence === 'delivery') {
		if (!preg_match('/call i64 @fn_g\.id\(ptr %drow_0, ptr (%[-.\w]+), ptr (%[-.\w]+)\).*call i64 @fn_g\.change\(/s', $body, $row)
			|| $row[1] === $row[2])
			throw new \RuntimeException("Expected independent input and result rows before change at edit $edit");
	} elseif (substr_count($body, '_member_2_at(') !== substr_count($source, '(int)$a->nodes[0]') - 1) {
		throw new \RuntimeException("Wrong number of row reads at edit $edit");
	}
	$hash = hash('sha256', $ir);
	$versions[$source] ??= $hash;
	if ($versions[$source] !== $hash) throw new \RuntimeException("Frame changed after recovery at edit $edit");
}
if ($sequence === 'delivery' && count(array_unique([$versions[$named], $versions[$silent], $versions[$filename]])) !== 3)
	throw new \RuntimeException('Changing the inner observations had no effect on the generated probe');
echo count($changes), " shared frame $sequence edits matched fresh compilation, ", count($verified), " distinct LLVM units verified\n";
