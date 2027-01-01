<?php

declare(strict_types=1);
namespace scpp\compiler;

if ($argc !== 3 && !($argc === 4 && in_array($argv[3], ['delivery', 'callable', 'carrier', 'owner', 'fields'], true)))
	throw new \InvalidArgumentException('Expected a work directory, a Runtime 2 SDK and optionally delivery, callable, carrier, owner or fields');
$check_delivery = ($argv[3] ?? null) === 'delivery';
$check_callable = ($argv[3] ?? null) === 'callable';
$check_carrier = ($argv[3] ?? null) === 'carrier';
$check_owner = ($argv[3] ?? null) === 'owner';
$check_fields = ($argv[3] ?? null) === 'fields';
putenv('SCPP_GENERIC_VISIBILITY=shared');

if ($check_fields) {
	// Change the owner ordinal without editing the caller or changing the field types.
	$main = <<<'PHS'
	function probe<T>(Unit<T> $a):int where T:Integer {return leaf<T>($a);}
	$v vector<int>=[2];$a Unit<int>={filename:"A",nodes:$v};echo probe<int>($a);return 8;
	PHS;
	$original = 'data struct Unit<X> {public string $filename;public vector<X> $nodes;} ';
	$reversed = 'data struct Unit<X> {public vector<X> $nodes;public string $filename;} ';
	$leaf = 'function leaf<U>(Unit<U> $a):int where U:Integer ';
	$size = '{return count($a->nodes);}';
	$grow = '{echo $a->filename;$a->nodes[]=(U)3;return count($a->nodes);}';
	$changes = [
		[$original . $leaf . $size, $main, null],
		[$original . $leaf . $grow, $main, null],
		[$reversed . $leaf . $grow, $main, null],
		[$reversed . $leaf . $size, $main, null],
		[$reversed . $leaf . '{return $bad;}', $main, 'bad'],
		[$reversed . $leaf . $grow, $main, null],
		[$original . $leaf . $grow, $main, null],
		[$original . $leaf . $size, $main, null],
	];
	$unchanged_through = array_key_last($changes);
} elseif ($check_owner) {
	// Keep the caller and its use after the call unchanged. Only the helper
	// decides whether to observe a borrowed address or a private value.
	$main = <<<'PHS'
	function probe<T>(T $z):int where T:Integer {
		$a vector<T>=[$z];$n=first<T>($a);return $n*10+(int)$a[0];
	}
	echo probe<int>(2);return 8;
	PHS;
	$owned = 'function first<U>(vector<U> $a):int where U:Integer ';
	$borrowed = str_replace('vector<U> $a', 'const vector<U> &$a', $owned);
	$writable = str_replace('vector<U> $a', 'vector<U> &$a', $owned);
	$size = '{return count($a);}';
	$read = '{return (int)$a[0];}';
	$update = '{$a[0]++;return (int)$a[0];}';
	$unused = '{return 2;}';
	$changes = [
		[$borrowed . $size, $main, null],
		[$borrowed . $read, $main, null],
		[$owned . $read, $main, null],
		[$owned . $update, $main, null],
		[$borrowed . $update, $main, 'Cannot write through read-only reference: a'],
		[$owned . $update, $main, null],
		[$writable . $update, $main, null],
		[$owned . $unused, $main, null],
		[$owned . $size, $main, null],
		[$owned . $read, $main, null],
		[$borrowed . $read, $main, null],
		[$borrowed . $size, $main, null],
	];
	$unchanged_through = array_key_last($changes);
} elseif ($check_carrier) {
	// Keep the caller fixed while changing which fields supply a local
	// collection payload. A same-arity swap must rebind the actual address.
	$main = '$r Pair<int>={left:2,right:7};echo probe<int>($r,3);return 8;';
	$header = 'data struct Pair<T> {public T $left; public T $right;} '
		. 'function probe<T>(const Pair<T> &$r,int $pad):int where T:Integer ';
	$none = $header . '{return $pad;}';
	$fixed = $header . '{$a result<vector<int>>=[$pad];$v vector<int>=$a;return $v[0];}';
	$left = $header . '{$a result<vector<T>>=[$r->left];$v vector<T>=$a;return (int)$v[0];}';
	$right = str_replace('->left', '->right', $left);
	$both = str_replace('[$r->right]', '[$r->left,$r->right]', $right);
	$nullable = str_replace('result<vector<T>>', '?vector<T>', $right);
	$invalid = str_replace('$v vector<T>', '$a=[$r->left];$v vector<T>', $right);
	$changes = [
		[$none, $main, null],
		[$fixed, $main, null],
		[$left, $main, null],
		[$right, $main, null],
		[$invalid, $main, 'A result local can only be initialized once'],
		[$right, $main, null],
		[$nullable, $main, null],
		[$both, $main, null],
		[$left, $main, null],
		[$fixed, $main, null],
		[$none, $main, null],
	];
	$unchanged_through = array_key_last($changes);
} elseif ($check_callable) {
	// Both calls stay in the unchanged entry file. The concrete result of pick
	// stays Row<int> while its declaration changes the destination convention.
	$main = <<<'PHS'
	function relay<T>(vector<Row<T>> &$rows):Row<T> where T:Integer {
		return pick<T,Row<T>>($rows[0],$rows[1]);
	}
	echo probe<int,int>(3,inc(...),4,4);
	$a Row<int>={value:2,tag:"managed sibling beyond inline capacity"};
	$b Row<int>={value:8,tag:"other"};$rows vector<Row<int>>=[$a,$b];
	$row=relay<int>($rows);echo $row->value,$row->tag;return 8;
	PHS;
	$header = 'function inc(int $n):int {return $n+1;} '
		. 'data struct Row<X> {public X $value;public string $tag;} '
		. 'function probe<A,C>(A $p,function<int(int)> $f,C $x,C $y):bool where C:Equatable ';
	$unused = $header . '{return $x===$y;} ';
	$used = $header . '{return $f(2)>0 && $x===$y;} ';
	$reordered = str_replace('probe<A,C>', 'probe<C,A>', $used);
	$pick = 'function pick<A,B>(Row<A> $x,B $y):';
	$whole = $pick . 'B where B:Element {return $y;}';
	$split = $pick . 'Row<A> where B:Element {return $x;}';
	$changes = [
		[$unused . $whole, $main, null],
		[$used . $whole, $main, null],
		[str_replace('$f(2)', '$f()', $used) . $whole, $main, 'Argument count mismatch for function: f'],
		[$used . $whole, $main, null],
		[$reordered . $whole, $main, null],
		[str_replace(' where C:Equatable', '', $reordered) . $whole, $main, 'Unsupported binary operands'],
		[$reordered . $whole, $main, null],
		[$reordered . $split, $main, null],
		[$reordered . $whole, $main, null],
		[$unused . $whole, $main, null],
	];
	$unchanged_through = array_key_last($changes);
} elseif (!$check_delivery) {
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
	if ($check_fields) {
		$ordinal = (int)str_starts_with($source, $original);
		$both = str_ends_with($source, $grow);
		if (preg_match_all('/^define i64 @fn_g\.leaf\(([^)]*)\)/m', $ir, $helpers) !== 1
			|| str_contains($ir, '_generic_internal_4_leaf_')
			|| !preg_match('/^define i64 @fn_g\.probe\([^)]*\) \{(.*?)^\}/ms', $caller, $body)
			|| preg_match_all('/call i64 @fn_g\.leaf\(([^)]*)\)/', $body[1], $sites) !== 1
			|| substr_count($helpers[1][0], 'ptr %p') !== ($both ? 2 : 1)
			|| substr_count($helpers[1][0], 'ptr ') !== substr_count($sites[1][0], 'ptr ')
			|| substr_count($definitions[1][0], 'ptr ') !== substr_count($calls[1][0], 'ptr '))
			throw new \RuntimeException("Wrong owner field publication at edit $edit");
		// Follow each private snapshot back to its input, then into the leaf.
		$places = [];
		foreach ([0, 1] as $i) {
			$provider = $i === $ordinal ? "dfield_0_$ordinal" : 'dtext';
			if (!preg_match("/call i1 %[-.\\w]+\\(ptr %$provider, ptr (%[-.\\w]+), ptr %p$i, i64 1\\)/", $body[1], $copy))
				throw new \RuntimeException("Wrong provider for field $i at edit $edit");
			$places[] = $copy[1];
		}
		$inputs = $both ? implode(', ptr ', $places) : $places[$ordinal];
		if ($places[0] === $places[1] || !preg_match('/(?:^|, )ptr ' . preg_quote($inputs, '/') . ', ptr %[-.\w]+$/', $sites[1][0]))
			throw new \RuntimeException("Wrong forwarded owner field at edit $edit");
	} elseif ($check_owner) {
		if (preg_match_all('/^define i64 @fn_g\.first\(([^)]*)\)/m', $ir, $helpers) !== 1
			|| str_contains($ir, '_generic_internal_5_first_')
			|| !preg_match('/^define i64 @fn_g\.probe\([^)]*\) \{(.*?)^\}/ms', $caller, $body)
			|| preg_match_all('/call i64 @fn_g\.first\(([^)]*)\)/', $body[1], $sites) !== 1)
			throw new \RuntimeException("Unexpected helper publication at edit $edit");
		preg_match_all('/ptr (%[-.\w]+)/', $helpers[1][0], $formal);
		preg_match_all('/ptr (%[-.\w]+)/', $sites[1][0], $actual);
		$expected = match (true) {
			str_ends_with($source, $unused) => ['%out'],
			str_ends_with($source, $size) => ['%p0', '%out'],
			str_ends_with($source, $read) => ['%d0', '%layout0', '%stride0', '%p0', '%out'],
			str_ends_with($source, $update) => ['%d0', '%layout0', '%stride0', '%transfer0', '%p0', '%out'],
		};
		if ($formal[1] !== $expected || count($expected) !== count($actual[1]))
			throw new \RuntimeException("Mismatched helper arguments at edit $edit");
		// A borrowed helper receives the original vector's buffer field. An
		// owning helper receives the matching field of a guarded snapshot.
		$copy = str_starts_with($source, $owned);
		if (!preg_match('/call void @llvm\.memset\.p0\.i64\(ptr (%\w+), i8 0,/', $body[1], $local))
			throw new \RuntimeException("Missing local owner at edit $edit");
		$origin = $local[1];
		$acquisitions = preg_match_all("/call i1 %[-.\\w]+\\(ptr %dtemp0, ptr (%\\w+), ptr $origin, i64 1\\)/", $body[1], $snapshots);
		if ($acquisitions !== (int)$copy) throw new \RuntimeException("Wrong owner copy count at edit $edit");
		if ($copy) {
			$origin = $snapshots[1][0];
			// A successful snapshot is retired on either outgoing call edge,
			// including when the helper needs no physical input.
			$after = strstr($body[1], $sites[0][0]);
			if ($origin === $local[1] || substr_count($after, "ptr %dtemp0, ptr $origin, i64 1)") !== 2)
				throw new \RuntimeException("Missing guarded owner snapshot at edit $edit");
		}
		foreach ($formal[1] as $i => $name) {
			$operand = $actual[1][$i];
			if ($name === '%out') continue;
			if ($name !== '%p0') {
				if ($name !== $operand) throw new \RuntimeException("Wrong helper provider $name at edit $edit");
			} elseif (!preg_match("/^  $operand = getelementptr i8, ptr $origin, i64 0$/m", $body[1]))
				throw new \RuntimeException("Wrong helper owner at edit $edit");
		}
	} elseif ($check_callable) {
		// The callable stays at input one. The split result uses relay's two
		// field addresses, leaving the trailing whole-result slot inactive.
		$ordinal = str_starts_with($source, $reordered) ? 0 : 1;
		$invoked = !str_starts_with($source, $unused);
		$one_slot = str_ends_with($source, $whole);
		if (!str_contains($definitions[1][0], "ptr %eq$ordinal,")
			|| substr_count($definitions[1][0], 'ptr %p') !== 4
			|| substr_count($calls[1][0], 'ptr ') !== substr_count($definitions[1][0], 'ptr ')
			|| !preg_match('/^define [^@\n]+@fn_g\.probe\([^)]*\) \{(.*?)^\}/ms', $ir, $body)
			|| str_contains($body[1], 'load ptr, ptr %p1') !== $invoked
			|| preg_match_all('/^define [^@\n]+@fn_g\.relay\(/m', $ir) !== 1
			|| preg_match_all('/^define [^@\n]+@fn_g\.pick\(([^)]*)\)/m', $ir, $picks) !== 1
			|| preg_match_all('/call i64 @fn_g\.pick\(([^)]*)\)/', $caller, $sites) !== 1
			|| substr_count($picks[1][0], 'ptr %p') !== ($one_slot ? 1 : 5)
			|| substr_count($sites[1][0], 'ptr ') !== substr_count($picks[1][0], 'ptr ')
			|| !preg_match($one_slot ? '/, ptr %[-.\w]+$/' : '/, ptr %p1, ptr %p2, ptr null$/', $sites[1][0]))
			throw new \RuntimeException("Unexpected callable input or row destination at edit $edit");
	} elseif ($check_delivery) {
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
	}
	if ($check_delivery || $check_callable || $check_carrier || $check_owner || $check_fields) {
		$hash = hash('sha256', $ir);
		$versions[$source] ??= $hash;
		if ($versions[$source] !== $hash) throw new \RuntimeException("Delivery changed after recovery at edit $edit");
		if (!$check_carrier) continue;
	}
	if (!$called) continue;
	$scalar = $defaults[$source] ?? 3;
	$shape = $check_carrier ? match ($source) {
		$fixed => $none,
		$nullable => $right,
		default => $source,
	} : (isset($defaults[$source]) ? $right : $source);
	$fields = match ($shape) {
		$none => [],
		$left => [0],
		$right => [1],
		$both => [0, 1],
	};
	$parameters = $definitions[1][0];
	if ($check_carrier) {
		// Closed locals need no projected providers. A symbolic vector also
		// needs its own owner descriptor independently of the scalar result.
		$expected = $fields ? ['d0', 'dtemp0', 'layout0', 'stride0', 'transfer0'] : [];
		preg_match_all('/ptr %(\w+)/', explode('ptr %p0', $parameters, 2)[0], $providers);
		if ($providers[1] !== $expected || substr_count($parameters, 'ptr ') !== substr_count($calls[1][0], 'ptr '))
			throw new \RuntimeException("Incorrect carrier providers at edit $edit: $parameters");
	}
	if (substr_count($parameters, 'ptr %p') !== count($fields) + 1
		|| (!$check_carrier && substr_count($parameters, 'ptr %d') !== (int)(bool)$fields))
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
$sequence = $argc === 4 ? 'input ' . $argv[3] : 'input';
echo count($changes), " shared $sequence edits matched fresh compilation, ", count($verified), " distinct LLVM units verified\n";
