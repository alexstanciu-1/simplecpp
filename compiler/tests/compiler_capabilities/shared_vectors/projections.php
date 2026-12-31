<?php

declare(strict_types=1);

// On demand. Emit a paired ordinary/generic fixture in a fresh temporary directory.
$root = $argv[1];
copy(__DIR__ . '/module.json', "$root/module.json");
require_once __DIR__ . '/../specialize.php';
$ops = <<<'PHS'
function put<T>(vector<T> &$a,int $i,T $v):void {$a[$i]=$v;}
function sib<T>(vector<T> &$a,int $i):void {$a[$i]=$a[0];}
function get<T>(const vector<T> &$a,int $i):T {return $a[$i];}
PHS;
$physical = specialize_fixture(str_replace(['put<T>', 'sib<T>', 'get<T>'], ['put_owner<T>', 'sib_owner<T>', 'get_owner<T>'], $ops));
file_put_contents("$root/ops.phs", $ops . "\n" . $physical);
$main = 'class C {public int $n;} struct M {public string $text;} struct H {public C $object;}';
foreach (['string', 'C', 'M', 'H', 'vector<int>', 'vector<C>', 'int'] as $i => $type) {
	$main .= strtr(<<<'PHS'
function directN(vector<X> &$a,int $i,X $v):void {$a[$i]=$v;}
function callerN(vector<X> &$a,int $i,X $v):void {putSUFFIX<X>($a,$i,$v);sibSUFFIX<X>($a,$i);}
function readN(const vector<X> &$a,int $i):X {return getSUFFIX<X>($a,$i);}
PHS, ['N' => (string)$i, 'X' => $type, 'SUFFIX' => $type === 'H' ? '_owner' : '']);
}
file_put_contents("$root/main.phs", $main . ' return 0;');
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
	preg_match_all('/^' . $prefix . 'fn_\w+_9_put_owner_\w+(\([^\n]*\{\n.*?)^\}/ms', $ops, $puts);
	if (count($direct[1]) !== 6 || count($puts[1]) !== 1 || !in_array($puts[1][0], $direct[1], true))
		throw new RuntimeException("Explicit managed implementation drift in $backend");
	foreach (['string','shared','i64','vector','sequence'] as $kind) {
		if (!str_contains($ordinary, "g_element_$kind")) throw new RuntimeException("Missing $kind assignment in $backend");
	}
	foreach (['put' => 1, 'sib' => 1, 'get' => 1] as $op => $expected) {
		$count = preg_match_all('/^[^\n]*generic_internal_9_' . $op . '_owner_[^\n]*\{$/m', $ops);
		if ($count !== $expected) throw new RuntimeException("$backend $op produced $count bodies");
	}
	echo "$backend paired projections passed\n";
}
