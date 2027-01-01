<?php

declare(strict_types=1);
namespace scpp\compiler;

if ($argc !== 3 && !($argc === 4 && $argv[3] === 'delivery'))
	throw new \InvalidArgumentException('Expected a work directory, a Runtime 2 SDK and optionally delivery');
$check_delivery = $argc === 4;
putenv('SCPP_GENERIC_VISIBILITY=shared');

if (!$check_delivery) {
	// The caller always supplies the same record and trailing input. Only the body
	// determines which of the two identically typed field addresses are needed.
	$pair = 'data struct Pair<T> {public T $left; public T $right;} ';
	$main = '$r Pair<int>={left:2,right:7};echo probe<int>($r,3);return 8;';
	$header = $pair . 'function probe<T>(const Pair<T> &$r,int $pad):int where T:Integer ';
	$none = $header . '{return $pad;}';
	$left = $header . '{return (int)$r->left+$pad;}';
	$right = str_replace('->left', '->right', $left);
	$both = $header . '{return (int)$r->left+(int)$r->right+$pad;}';
	$changes = [
		[$none, $main, null],
		[$left, $main, null],
		[$right, $main, null],
		[$both, $main, null],
		[str_replace('->right', '->missing', $both), $main, 'Unknown field '],
		[$both, $main, null],
		[$right, $main, null],
		[$pair, $main, 'Type arguments require an authored generic function: probe'],
		[$right, $main, null],
		[$left, $main, null],
		[$none, $main, null],
	];
	$unchanged_through = array_key_last($changes);
	$changes[] = [$both, 'return 8;', null];
	$changes[] = [$both, $main, null];
	// Only the provider changes. The omitted scalar must be rebound in the unchanged caller.
	$omitted = str_replace('($r,3)', '($r)', $main);
	$defaults = [];
	foreach ([6, 9, 6] as $number) {
		$source = str_replace('int $pad', 'int $pad=' . $number, $right);
		$changes[] = [$source, $omitted, null];
		$defaults[$source] = $number;
	}
} else {
	// Keep the caller fixed while changing which binder supplies identity,
	// whether a whole-row destination is needed and which owner can be selected.
	$delivery = <<<'PHS'
	$n=3;$m=4;echo probe<int,int>($n,$n,$m);
	$a Row<int>={value:2,tag:"managed sibling beyond inline capacity"};
	$b Row<int>={value:8,tag:"other"};$rows vector<Row<int>>=[$a,$b];
	$row=pick<int>($rows);$items vector<int>=selected<int>($row->value);echo $row->tag,$items[0];return 8;
	PHS;
	$equal = 'function probe<A,C>(A $p,C $x,C $y):bool where C:Equatable {return $x===$y;} ';
	$reverse = 'function probe<C,A>(C $x,C $y,A $p):bool where C:Equatable {return $x===$y;} ';
	$row = 'data struct Row<X> {public X $value;public string $tag;} '
		. 'function id<X>(X $x):X where X:Element {return $x;} '
		. 'function pick<T>(vector<Row<T>> &$rows):Row<T> where T:Integer ';
	$identity = $row . '{return id<Row<T>>($rows[0]);} ';
	$conditional = $row . '{return count($rows)>1?$rows[0]:$rows[1];} ';
	$owners = 'function selected<T>(T $z):?vector<T> where T:Integer {$a vector<T>=[$z];$b vector<T>=[(T)8];';
	$plain = $owners . 'return $a;}';
	$selected = $owners . 'return $z>1?$a:$b;}';
	$initial = $equal . $identity . $plain;
	$missing = str_replace(' where C:Equatable', '', $reverse);
	$changes = [
		[$initial, $delivery, null],
		[$reverse . $identity . $plain, $delivery, null],
		[$missing . $identity . $plain, $delivery, 'Unsupported binary operands'],
		[$reverse . $identity . $plain, $delivery, null],
		[$reverse . $conditional . $plain, $delivery, null],
		[$reverse . $conditional . $selected, $delivery, null],
		[$initial, $delivery, null],
	];
	$unchanged_through = array_key_last($changes);
}
require __DIR__ . '/../collection_edit_check.php';

// Fresh and retained builds could agree on the wrong address. Follow the
// caller's actual operands back to the field ordinals and trailing scalar.
$verified = $versions = [];
foreach ($changes as $edit => [$source, $entry, $error]) {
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
	$caller = file_get_contents("$directory/" . $manifest['sources'][$manifest['entry']]);
	$called = (int)($check_delivery || $entry === $main || $entry === $omitted);
	if (preg_match_all('/^define [^@\n]+@fn_g\.probe\(([^)]*)\)/m', $ir, $definitions) !== $called
		|| preg_match_all('/call i64 @fn_g\.probe\(([^)]*)\)/', $caller, $calls) !== $called
		|| str_contains($ir, '_generic_internal_5_probe_')) {
		throw new \RuntimeException("Unexpected shared input publication at edit $edit");
	}
	if ($check_delivery) {
		$equality = str_starts_with($source, $equal) ? ['1'] : ['0'];
		preg_match_all('/ptr %eq(\d+)/', $definitions[1][0], $providers);
		if ($providers[1] !== $equality) throw new \RuntimeException("Wrong equality provider at edit $edit");
		$has_id = str_contains($source, $identity);
		if (preg_match_all('/^define [^@\n]+@fn_g\.id\(/m', $ir) !== (int)$has_id
			|| preg_match_all('/call i64 @fn_g\.id\([^)]*, ptr %[-.\w]+\)/', $ir) !== (int)$has_id
			|| preg_match_all('/^define [^@\n]+@fn_g\.pick\(/m', $ir) !== 1
			|| preg_match_all('/^define [^@\n]+@fn_g\.selected\(ptr %result,/m', $ir) !== 1
			|| preg_match_all('/call i64 @fn_g\.selected\(ptr %[-.\w]+,/', $caller) !== 1)
			throw new \RuntimeException("Unexpected delivery definitions or destination at edit $edit");
		$hash = hash('sha256', $ir);
		$versions[$source] ??= $hash;
		if ($versions[$source] !== $hash) throw new \RuntimeException("Delivery changed after recovery at edit $edit");
		continue;
	}
	if (!$called) continue;
	$scalar = $defaults[$source] ?? 3;
	$fields = match (isset($defaults[$source]) ? $right : $source) {
		$none => [],
		$left => [0],
		$right => [1],
		$both => [0, 1],
	};
	$parameters = $definitions[1][0];
	if (substr_count($parameters, 'ptr %p') !== count($fields) + 1
		|| substr_count($parameters, 'ptr %d') !== (int)(bool)$fields)
		throw new \RuntimeException("Incorrect input demand at edit $edit: $parameters");

	// The descriptor, when present, is a global. All data operands and the result are local addresses.
	preg_match_all('/ptr (%\w+)/', $calls[1][0], $inputs);
	$places = $inputs[1];
	if (count($places) !== count($fields) + 2 || !preg_match("/store i64 $scalar, ptr (%\w+)/", $caller, $pad)
		|| $places[count($fields)] !== $pad[1]) throw new \RuntimeException("Misplaced scalar at edit $edit");
	foreach ($fields as $i => $field) {
		$address = preg_quote($places[$i], '/');
		if (!preg_match("/^  $address = getelementptr [^,\n]+, ptr %\\w+, i32 0, i32 $field$/m", $caller))
			throw new \RuntimeException("Wrong field for physical input $i at edit $edit");
	}
}
if (count(array_unique($versions)) !== count($versions)) throw new \RuntimeException('A delivery edit had no effect');
$sequence = $check_delivery ? 'input delivery' : 'input';
echo count($changes), " shared $sequence edits matched fresh compilation, ", count($verified), " distinct LLVM units verified\n";
