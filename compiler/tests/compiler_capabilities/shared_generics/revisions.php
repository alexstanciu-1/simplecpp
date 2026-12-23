<?php

declare(strict_types=1);

use scpp\compiler\{diagnostic, diagnostic_group, entry_target, Incremental_Project};

require_once __DIR__ . '/../../../boot.php';

/** Compare published contents independently of their root paths. @return array<string,string> */
function generic_outputs(string $root): array
{
	$units = [];
	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $file) {
		if (in_array($file->getExtension(), ['ll', 'cpp', 'hpp'], true)) $units[substr($file->getPathname(), strlen($root))] = file_get_contents($file->getPathname());
	}
	ksort($units);
	return $units;
}

foreach (['cpp', 'llvm'] as $backend) {
	$root = $argv[1] . '/' . $backend . '-revisions';
	mkdir($root);
	file_put_contents("$root/module.json", '{"entry":"main.phs","sources":["main.phs","constraints.phs","payload.phs"]}');
	$create = fn(string $name) => new Incremental_Project($root, "$root/$name", new entry_target(31), llvm: $backend === 'llvm');
	$resident = $create('resident');
	$stamp = time();
	$last = [];
	$probe = 'function probe<T>(const T &$x):int {return 1;}';
	$forward = 'function forward<T>(const T &$x):int {return probe<T>($x);}';
	$use = 'function check(int $x):int {return forward<int>($x);}';
	$more = $use . 'function again(string $x):int {return forward<string>($x);}';
	$copy = str_replace('const T &$x', 'T $x', $probe);
	$leaf = 'function leaf<T>(T $x):int {return 1;}';
	$ask = str_replace('return 1;', 'return leaf<T>($x);', $probe);
	$edits = [
		[$probe . $leaf, $forward, $use, null],
		[$ask . $leaf, $forward, $use, null],
		[$probe . $leaf, $forward, $use, null],
		[str_replace('return 1;', '$i = 1; return $i;', $probe), $forward, $use, null],
		[$probe, $forward, $use, null],
		[$probe, $forward, '', null],
		[$probe, $forward, $use, null],
		[$probe, $forward, $more, null],
		[$copy, $forward, $more, null],
		[str_replace('return 1;', 'return 2;', $copy), $forward, $more, null],
		[$copy, $forward, $use, null],
		['', $forward, $use, 'probe'],
		[$probe, $forward, $use, null],
		[$probe, str_replace('return probe<T>($x);', 'return 3;', $forward), $use, null],
		[$probe, $forward, '', null],
		[$probe, $forward, $more, null],
	];
	$integer = 'function probe<N>(N $x):int where N: Integer { return %s; }';
	$chain = 'function forward<U>(U $x):int where U: Integer {return probe<U>($x);}';
	$caller = 'function check(byte $x):int {return forward<byte>($x);}';
	foreach (['$x + 10', '$x + 11', '$x - 11', '$x + (N)11', '$x + (N)12', '(N)($x + 10)', '$x + 10'] as $expression) {
		$edits[] = [sprintf($integer, $expression), $chain, $caller, null];
	}
	$edits[] = ['', $chain, $caller, 'probe'];
	$edits[] = [sprintf($integer, '$x + 10'), $chain, $caller, null];
	$edits[] = [sprintf($integer, '$x + 1.5'), $chain, $caller, 'Unsupported binary'];
	$edits[] = [sprintf($integer, '$x + (N)10'), $chain, $caller, null];
	$lookup = 'function probe<V,K>(const hash<V,K> &$a,K $k):V where K: HashKey {return $a[$k];}';
	$forward = 'function forward<T,Q>(const hash<T,Q> &$a,Q $k):T where Q: HashKey {return probe<T,Q>($a,$k);}';
	$caller = 'function check(const hash<int,string> &$a):int {return forward<int,string>($a,"a");}';
	$edits[] = [$lookup, $forward, $caller, null];
	$edits[] = [str_replace('HashKey', 'Element', $lookup), $forward, $caller, 'HashKey'];
	$edits[] = [$lookup, $forward, $caller, null];
	$edits[] = [$lookup, str_replace('HashKey', 'Integer', $forward), $caller, 'Integer'];
	$edits[] = [$lookup, $forward, str_replace(['string', '"a"'], ['int', '2'], $caller), null];
	$edits[] = [$lookup, $forward, '', null];
	$edits[] = [$lookup, $forward, $caller, null];
	$leaf = 'function probe<T>(const T &$a):T {return $a;}';
	$middle = 'function forward<T>(const vector<T> &$a):vector<T> {return probe<vector<T>>($a);}';
	$caller = 'function check(const vector<int> &$a):vector<int> {return forward<int>($a);}';
	// Adding independent locals and repeated edges must preserve the composed convention.
	$via = str_replace('return probe<vector<T>>($a);', '$x = probe<vector<T>>($a); $y = $x; return probe<vector<T>>($y);', $middle);
	$edits[] = [$leaf, $middle, $caller, null];
	$edits[] = [$leaf, $via, $caller, null];
	$edits[] = [str_replace('return $a;', '$v = $a; return $v;', $leaf), $via, $caller, null];
	$edits[] = [$leaf, $via, $caller, null];
	$edits[] = [$leaf, $middle, $caller, null];
	$edits[] = [$leaf, $middle, str_replace('<int>', '<string>', $caller), null];
	$edits[] = [$leaf, $middle, str_replace('<int>', '<vector<int>>', $caller), null];
	$edits[] = [$leaf, $middle, str_replace('<int>', '<byte>', $caller), 'Unavailable runtime specialization'];
	$edits[] = [$leaf, $middle, $caller, null];
	$edits[] = ['', $middle, $caller, 'probe'];
	$edits[] = [$leaf, $middle, $caller, null];
	$edits[] = [$leaf, $middle, '', null];
	$edits[] = [$leaf, $middle, $caller, null];
	$middle = 'function forward<V,K>(const hash<V,K> &$a):hash<V,K> where K:HashKey {return probe<hash<V,K>>($a);}';
	$caller = 'function check(const hash<int,int> &$a):hash<int,int> {return forward<int,int>($a);}';
	$edits[] = [$leaf, $middle, $caller, null];
	$edits[] = [$leaf, $middle, str_replace('int,int', 'int,string', $caller), null];
	$edits[] = [$leaf, $middle, str_replace('int,int', 'string,int', $caller), null];
	$edits[] = [$leaf, $middle, $caller, null];
	$caller = 'function check(const vector<int> &$a):int {return probe<int>($a);}';
	foreach (['count($a)', '$a->capacity()', '$a[0]', '$a[1]', 'count($a)'] as $expr) {
		$result = str_starts_with($expr, '$a[') ? 'T' : 'int';
		$leaf = 'function probe<T>(const vector<T> &$a):' . $result . ' {return ' . $expr . ';}';
		$edits[] = [$leaf, '', $caller, null];
	}
	$leaf = 'function probe<T>(vector<T> &$a,T $v):void {$a[]=$v;}';
	$caller = 'function check(vector<int> &$a,int $v):void {probe<int>($a,$v);}';
	$edits[] = [$leaf, '', $caller, null];
	$edits[] = [$leaf, '', str_replace('int', 'string', $caller), null];
	$edits[] = [$leaf, '', $caller, null];
	$leaf = 'function probe<T>(const vector<T> &$a):int {return count($a);}';
	foreach (['int', 'bool', 'float', '?int', 'vector<int>', 'vector<bool>', 'vector<?int>', 'vector<vector<int>>', 'int'] as $element) {
		$caller = 'function check(const vector<X> &$a):int {return probe<X>($a);}';
		$edits[] = [$leaf, '', str_replace('X', $element, $caller), null];
	}
	foreach (['reserve($n)', 'clear()', 'resize($n,$v)', 'resize(7,$v)', 'resize($n,$v)', 'clear()', 'reserve($n)'] as $op) {
		$count = str_contains($op, '$n');
		$fill = str_contains($op, '$v');
		$params = 'vector<T> &$a' . ($count ? ',int $n' : '') . ($fill ? ',T $v' : '');
		$args = '$a' . ($count ? ',$n' : '') . ($fill ? ',$v' : '');
		$leaf = 'function probe<T>(' . $params . '):void {$a->' . $op . ';}';
		$caller = 'function check(' . str_replace('T', 'int', $params) . '):void {probe<int>(' . $args . ');}';
		$edits[] = [$leaf, '', $caller, null];
	}
	foreach (['$a[]=$v', '$a[0]=$v', '$a[]=$v'] as $op) {
		$leaf = 'function probe<T>(vector<T> &$a,T $v):void {' . $op . ';}';
		$caller = 'function check(vector<X> &$a,X $v):void {probe<X>($a,$v);}';
		foreach (['int', 'vector<int>', '?int', 'string', 'vector<string>', 'vector<bool>', 'bool'] as $element)
			$edits[] = [$leaf, '', str_replace('X', $element, $caller), null];
	}
	foreach (['0', '1', '0'] as $index) {
		$leaf = 'function probe<T>(vector<T> &$a):bool {return $a->remove(' . $index . ');}';
		$edits[] = [$leaf, '', 'function check(vector<int> &$a):bool {return probe<int>($a);}', null];
	}
	$caller = 'function check(vector<string> &$a,string $v):void {probe<string>($a,$v);}';
	$leaf = 'function probe<T>(vector<T> &$a,T $v):void {%s}';
	foreach (['$a[]=$v;', '$a[0]=$v;', '$a[0]=$v;$a[1]=$v;', '$a[]=$v;$a[0]=$v;', '$a[0]=$v;$a[]=$v;',
		'$a[1]=$v;$a[]=$v;', 'if (true) {$a[0]=$v;}', '$a[]=$v;$a[0]=$v;'] as $body) {
		$edits[] = [sprintf($leaf, $body), '', $caller, null];
	}
	$edits[] = ['', '', $caller, 'probe'];
	$edits[] = [sprintf($leaf, '$a[]=$v;$a[0]=$v;'), '', $caller, null];
	// Same argument count across layout-only and copying descriptors, including retained fallback.
	foreach (['int', 'float', 'vector<int>', 'bool', '?int', 'string', 'int'] as $element) {
		$use = str_replace('string', $element, $caller);
		foreach (['$a[0]=$v;', '$a[]=$v;$a[0]=$v;'] as $body)
			$edits[] = [sprintf($leaf, $body), '', $use, null];
	}
	$leaf = 'function probe<T>(vector<T> &$a,T $v):void where T: Integer {%s}';
	foreach (['$a[0]=$v;', '$a[0]=$v+10;', '$a[0]+=$v;', '$a[0]-=$v;', '$a[]=$v+10;', '$a[0]=$a[0]+$v;',
		'if (true) {$a[0]=$v;}', '$a[0]=$v+10;', '$a[0]=$v;'] as $body) {
		$edits[] = [sprintf($leaf, $body), '', $use, null];
	}
	$caller = 'function check(vector<string> &$a):void {probe<string>($a);}';
	foreach (['$a[0]=$a[1];', '$x T=$a[0];$a[1]=$x;', '$x T=$a[1];$a[0]=$x;', '$x T=$a[1];$x=$a[0];$a[0]=$x;',
		'$x T=$a[1];if(count($a)>2){return;}$a[0]=$x;', 'if(true){$a[1]=$a[0];}', '$a[0]=$a[1];'] as $body)
		$edits[] = ['function probe<T>(vector<T> &$a):void {' . $body . '}', '', $caller, null];
	// Same source signature, changing independent storage, live replacement and the fresh delivery fold.
	foreach (['vector<int>', 'vector<vector<int>>', 'hash<int,int>', 'vector<string>'] as $type) {
		$use = "function check($type \$a):$type {return probe<$type>(\$a);}";
		foreach (['$x T=$a;return $x;', '$x T=$a;$x=$a;return $x;', '$x T=$a;return $x;'] as $body)
			$edits[] = ['function probe<T>(T $a):T {' . $body . '}', '', $use, null];
	}
	// A body edit within Element preserves its contract. A changed promise, a lost
	// call and restoration must update both visible copies and opaque imports.
	$use = 'function check(int $x):int {return chain<int>($x);}';
	$chain = 'function chain<T>(T $x):T {return probe<T>(probe<T>($x));}';
	$pick = 'function probe<T>(T $x):T {return $x;}';
	$edits[] = [$pick, $chain, $use, null];
	$edits[] = [str_replace('return $x;', '$y T=$x; return $y;', $pick), $chain, $use, null];
	$edits[] = ['', $chain, $use, 'probe'];
	$edits[] = [$pick, $chain, $use, null];
	$edits[] = [str_replace(':T {', ':T where T: Copyable {', $pick), $chain, $use, null];
	$edits[] = [$pick, $chain, '', null];
	$edits[] = [$pick, $chain, $use, null];
	$scalar = 'function scalar(int $x):int {return probe<int>($x);}';
	$vector = 'function rows(vector<int> $x):vector<int> {return probe<vector<int>>($x);}';
	foreach ([$scalar, $scalar . $vector, $vector . $scalar, $scalar] as $entry) $edits[] = [$pick, '', $entry, null];
	// Exercise a directly visible table body, removal, invalidation and recovery.
	$use = 'function check(const hash<int,string> &$a):int {return probe<int,string>($a,"a");}';
	$edits[] = [$lookup, '', $use, null];
	$edits[] = [str_replace('return $a[$k];', '$v V=$a[$k];return $v;', $lookup), '', $use, null];
	$edits[] = ['', '', $use, 'probe'];
	$edits[] = [$lookup, '', $use, null];
	foreach ($edits as $i => [$probe, $payload, $caller, $reason]) {
		foreach (['main' => $caller . ' return 0;', 'constraints' => $probe, 'payload' => $payload] as $file => $text) {
			$path = "$root/$file.phs";
			if (is_file($path) && file_get_contents($path) === $text) continue;
			file_put_contents($path, $text);
			touch($path, ++$stamp);
		}
		foreach ([$resident, $create("fresh$i")] as $build) {
			try {
				$build->run();
				if ($reason !== null) throw new RuntimeException("Unexpected admission on edit $i");
			} catch (diagnostic|diagnostic_group $error) {
				if (!$reason || !str_contains($error->getMessage(), $reason)) throw $error;
			}
		}
		$current = generic_outputs("$root/resident");
		$expected = $reason === null ? generic_outputs("$root/fresh$i") : $last;
		if (!$current || $current !== $expected) throw new RuntimeException("Stale $backend generic output on edit $i");
		if ($reason === null && $resident->run()['preparation']['prepared']) throw new RuntimeException('Unexpected preparation on unchanged build');
		$last = $current;
	}
}
