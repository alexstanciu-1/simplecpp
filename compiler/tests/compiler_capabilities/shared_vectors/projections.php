<?php

declare(strict_types=1);

// On demand. Emit a paired ordinary/generic fixture in a fresh temporary directory.
$root = $argv[1];
copy(__DIR__ . '/module.json', "$root/module.json");
file_put_contents("$root/ops.phs", <<<'PHS'
function put<T>(vector<T> &$a,int $i,T $v):void {$a[$i]=$v;}
function sib<T>(vector<T> &$a,int $i):void {$a[$i]=$a[0];}
function get<T>(const vector<T> &$a,int $i):T {return $a[$i];}
PHS);
$main = 'class C {public int $n;} struct M {public string $text;} struct H {public C $object;}';
foreach (['string', 'C', 'M', 'H', 'vector<int>', 'vector<C>', 'int'] as $i => $type) {
	$main .= strtr(<<<'PHS'
function directN(vector<X> &$a,int $i,X $v):void {$a[$i]=$v;}
function callerN(vector<X> &$a,int $i,X $v):void {put<X>($a,$i,$v);sib<X>($a,$i);}
function readN(const vector<X> &$a,int $i):X {return get<X>($a,$i);}
PHS, ['N' => (string)$i, 'X' => $type]);
}
file_put_contents("$root/main.phs", $main . ' return 0;');
putenv('SCPP_SHARED_GENERICS=1');
putenv('SCPP_GENERIC_VISIBILITY=shared');
foreach (['cpp' => 'cpp', 'llvm' => 'll'] as $backend => $ext) {
	$tool = __DIR__ . '/../../../tools/lowered_ir.php';
	$args = [PHP_BINARY, $tool, $backend, "$root/module.json", "$root/$backend"];
	passthru(implode(' ', array_map('escapeshellarg', $args)), $status);
	if ($status) throw new RuntimeException("Emission failed for $backend");
	$prefix = $backend === 'cpp' ? 'void ' : 'define void @';
	$units = "$root/$backend/" . basename($root);
	$ops = file_get_contents("$units/ops.$ext");
	$ordinary = file_get_contents("$units/main.$ext");
	preg_match_all('/^' . $prefix . 'fn_direct[0-5](\([^\n]*\{\n.*?)^\}/ms', $ordinary, $direct);
	preg_match_all('/^' . $prefix . 'fn_\w+_3_put_\w+(\([^\n]*\{\n.*?)^\}/ms', $ops, $puts);
	sort($direct[1]);
	sort($puts[1]);
	if (count($direct[1]) !== 6 || $direct[1] !== $puts[1]) throw new RuntimeException("Managed set drift in $backend");
	foreach (['put' => 6, 'sib' => 7, 'get' => 4] as $op => $expected) {
		$count = preg_match_all('/^[^\n]*generic_internal_3_' . $op . '_[^\n]*\{$/m', $ops);
		if ($count !== $expected) throw new RuntimeException("$backend $op produced $count bodies");
	}
	echo "$backend paired projections passed\n";
}
