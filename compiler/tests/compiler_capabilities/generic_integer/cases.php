<?php

declare(strict_types=1);

// Generate one split module in scratch storage. Check expected values independently of compiler metadata.
$root = $argv[1];
file_put_contents("$root/module.json", '{"entry":"main.phs","sources":["main.phs","leaf.phs","forward.phs"],"general_api":true,"dependencies":{"runtime":{"modules":["numeric"]}}}');
$leaf = <<<'PHS'
function promoted<T>(const T &$x):int where T: Integer { return $x + 10; }
function checked<T>(T $x):T where T: Integer { return $x + 10; }
function typed<T>(T $x):T where T: Integer { return $x + (T)10; }
function widen<T>(T $x):int where T: Integer { return (int)$x; }
function nested<T>(T $x):int where T: Integer { return ($x + (T)10) + 1; }
function converted<T>(T $x):T where T: Integer { return (T)($x + 10); }
function fallback<T>(T $x):T where T: Integer { $n T = 10; return $x + $n; }
function divide_by<T>(T $x):int where T: Integer { return 100 / $x; }
function remainder_by<T>(T $x):int where T: Integer { return 100 % $x; }
PHS;
file_put_contents("$root/forward.phs", 'function forward<Q>(Q $v):Q where Q: Integer {return checked<Q>($v);}');
$ops = ['plus' => ['+',22,22], 'minus' => ['-',2,-2], 'times' => ['*',120,120],
	'quotient' => ['/',1,0], 'rest' => ['%',2,10]];
foreach ($ops as $name => [$op]) {
	$leaf .= "\nfunction a_$name<T>(T \$x):int where T: Integer {return \$x $op 10;}"
		. "\nfunction b_$name<T>(T \$x):int where T: Integer {return 10 $op \$x;}"
		. "\nfunction c_$name<T>(T \$x):T where T: Integer {\$x {$op}= 10; return \$x;}"
		. "\nfunction d_$name<T>(T \$x,T \$y):T where T: Integer {return \$x $op \$y;}"
		. "\nfunction e_$name<T>(T \$x):T where T: Integer {\$x {$op}= (T)10; return \$x;}";
}
file_put_contents("$root/leaf.phs", $leaf);
$main = "function check_all():int {\n";
foreach (['int8','int16','int32','int','byte','uint16','uint32'] as $i => $type) {
	$main .= "\$x$i $type = 12; \$y$i $type = 10;\n";
	foreach ($ops as $name => [$op, $normal, $reverse]) {
		foreach (['a','b','c','d','e'] as $prefix) {
			$args = $prefix === 'd' ? "\$x$i,\$y$i" : "\$x$i";
			$expected = $prefix === 'b' ? $reverse : $normal;
			$main .= "if ((int){$prefix}_$name<$type>($args) !== $expected) {return " . (10 + $i) . ";}\n";
		}
	}
	foreach (['promoted','checked','typed','converted','fallback','forward','nested','widen'] as $name) {
		$expected = match ($name) {
			'widen' => 12, 'nested' => 23, default => 22,
		};
		$main .= "if ((int)$name<$type>(\$x$i) !== $expected) {return " . (20 + $i) . ";}\n";
	}
}
$main .= <<<'PHS'
    $a int8 = 117;
    $b byte = 250;
    $u uint32 = 4294967295;
    $negative int16 = -17;
    if (widen($negative) !== -17 || promoted<int16>($negative) !== -7) {return 30;}
    if ((int)checked($a) !== 127 || promoted<byte>($b) !== 260 || nested($b) !== 5) {return 31;}
    if ((int)typed($u) !== 9 || (int)e_plus($b) !== 4 || (int)d_times($u,$u) !== 1) {return 32;}
    $a = (int8)118;
    $zero int8 = 0;
    if (cli_argc() === 2) { try { forward($a); } finally { echo (int)$a; } }
    if (cli_argc() === 3) { try { c_plus($b); } finally { echo (int)$b; } }
    if (cli_argc() === 4) { try { converted($u); } finally { echo (int)$u; } }
    if (cli_argc() === 5) { try { divide_by($zero); } finally { echo (int)$zero; } }
    if (cli_argc() === 6) { try { remainder_by($zero); } finally { echo (int)$zero; } }
    if ((int)$a !== 118 || (int)$b !== 250) {return 41;}
    $n vector<int> = [3];
    $jobs vector<int> = parallel {
        job (read: $seg = segment($n,0,1)) { return forward<int>($seg[0]); }
    };
    if ($jobs[0] !== 13) {return 42;}
    return 0;
}
return check_all();
PHS;
file_put_contents("$root/main.phs", $main);
