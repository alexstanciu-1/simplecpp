<?php

declare(strict_types=1);

require_once __DIR__ . '/../../boot.php';

use scpp\compiler\{diagnostic, diagnostic_group, entry_target, flavor, source_file, Source_Frontend};

/** Exercise source rejection independently of layout or emitter support, in one PHP process. */
function reject_carrier_use(string $source, string $expected): void
{
	try {
		(new Source_Frontend())->prepare(new source_file('carrier-admission', $source . ' return 0;', flavor::php), new entry_target(31));
	} catch (diagnostic|diagnostic_group $failure) {
		if (!str_contains($failure->getMessage(), $expected)) throw $failure;
		return;
	}
	throw new RuntimeException("Unexpected admission of $source");
}

foreach (['result', 'result_or_false', 'result_or_bool'] as $family) {
	$type = $family . '<int>';
	foreach (['class', 'struct'] as $kind) {
		foreach (['', 'static '] as $storage) {
			reject_carrier_use("$kind Holder { public $storage$type \$invalid = 1; }", 'Result protocols cannot be stored');
		}
	}
	foreach (['', '&', 'const '] as $mode) {
		$input = $mode === 'const ' ? "const $type &" : "$type $mode";
		reject_carrier_use("function sink($input\$v):void {}", 'Result parameters are unavailable');
	}
	reject_carrier_use("global \$v $type = 1;", 'Unsupported namespace-global storage');
	foreach (["vector<$type>", "hash<$type,int>", "?$type", "result<$type>"] as $outer) {
		reject_carrier_use("\$v $outer = null;", 'Unavailable runtime specialization');
	}
}
$record = 'struct R { public int $n; } ';
foreach (['shared', 'weak', 'unique'] as $owner) {
	foreach (['shared', 'weak', 'unique', 'nullable'] as $inner) {
		reject_carrier_use($record . "\$v $owner<$inner<R>>;", 'requires one struct payload');
	}
	reject_carrier_use($record . "\$v ?$owner<R>;", 'An explicit record handle cannot be nullable');
}
reject_carrier_use('$v nullable<nullable<int>> = null;', 'Unavailable runtime specialization');
reject_carrier_use('data struct Holder<T> where T: Copyable { public T $value; } $v Holder<result<int>>;',
	'Generic record argument must satisfy Copyable');
reject_carrier_use('class Holder { public function sink(result<int> $x):void {} }', 'Result parameters are unavailable');
reject_carrier_use('$f = fn(result<int> $x):int => $x + 1;', 'Result parameters are unavailable');
reject_carrier_use('function f(callback<int,result<int>> $cb):void {}', 'Result parameters are unavailable');
reject_carrier_use('function f():int { $v result<int> = 1; return $v; }', 'Extract the result payload');
reject_carrier_use('function sink(?int $input):void {} $r result<int> = 1; sink($r);', 'Extract the result payload');
foreach ([
	'$r = 1;' => 'A result local can only be initialized once',
	'$r++;' => 'A result local can only be initialized once',
	'$r ??= 1;' => 'A result local can only be initialized once',
	'$alias =& $r;' => 'A local result cannot be aliased',
	'$closure = fn():int => $r + 1;' => 'before closure capture',
	'$n float = $r;' => 'Extract the result payload',
	'$n = 0; $n = $r;' => 'Extract the result payload',
	'$n = 0; $n += $r;' => 'Compound assignment requires an extracted result payload',
	'echo "$r";' => 'Interpolation requires',
	'echo $r xor false;' => 'Logical xor requires',
	'echo $r->to_string();' => 'before member access',
	'$v vector<int> = [$r];' => 'Extract the result payload',
	'$v vector<int> = [0]; echo $v[$r];' => 'Vector index requires int64',
] as $use => $diagnostic) {
	reject_carrier_use('$r result<int> = 1; ' . $use, $diagnostic);
}
foreach ([
	'echo count($r);' => 'count requires',
	'echo $r[0];' => 'Indexed read requires',
	'foreach ($r as $element) {}' => 'Foreach requires',
	'$r->clear();' => 'before member access',
] as $use => $diagnostic) {
	reject_carrier_use('$items vector<string> = []; $r result<vector<string>> = $items; ' . $use, $diagnostic);
}
