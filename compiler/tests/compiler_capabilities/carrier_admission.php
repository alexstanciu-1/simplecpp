<?php

declare(strict_types=1);

require_once __DIR__ . '/../../boot.php';

use scpp\compiler\{Resolved_Value, diagnostic, diagnostic_group, entry_target, flavor, source_file, Source_Frontend, value_conversion};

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

foreach (['result_or_false', 'result_or_bool'] as $protocol) {
	foreach (['bool', '?bool', 'nullable<bool>'] as $payload) {
		reject_carrier_use("function invalid(): $protocol<$payload> { return false_sentinel; }", 'Boolean payload overlaps');
	}
}
reject_carrier_use('$r result<?int> = null; $x int = 1; take($x) = $r;', 'take output requires exact');
reject_carrier_use('$r result<?int> = null; $x ?int = 1; $x = $r;', 'Extract the result payload');
reject_carrier_use('function pass(?int $x): void {} $r result<?int> = null; pass($r);', 'Extract the result payload');
reject_carrier_use('function escape(): ?int { $r result<?int> = 1; return $r; }', 'Extract the result payload');
reject_carrier_use('function nested(): result<result<?int>> { return null; }', 'Unavailable runtime specialization');
reject_carrier_use('class Nested { public result<?int> $age; }', 'Result protocols cannot be stored');
reject_carrier_use('$x = is_success(1);', 'is_success requires a result');
reject_carrier_use('$r result<int> = 0; $x = isset($r);', 'Use is_success');
reject_carrier_use('$r result<int> = 0; $x = $r ?? 1;', 'Use take');
reject_carrier_use('$r result_or_false<int> = 0; $x = $r == false;', 'Unsupported');
foreach (['result', 'result_or_false', 'result_or_bool'] as $family) {
	$type = $family . '<int>';
	reject_carrier_use("\$a $type = 0; \$b $type = 1; \$x = \$a ?? \$b;", 'Use take');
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
	'$r += 1;' => 'A result local can only be initialized once',
	'$r++;' => 'A result local can only be initialized once',
	'$r ??= 1;' => 'A result local can only be initialized once',
	'$alias =& $r;' => 'A local result cannot be aliased',
	'$closure = fn():int => $r + 1;' => 'before closure capture',
	'$n float = $r;' => 'Extract the result payload',
	'$n = 0; $n = $r;' => 'Extract the result payload',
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

$updates = <<<'PHS'
$v ?byte = (byte)4;
$r result<int> = 2;
$v += $r;
$plain int = 4;
$plain += $v;
$old = $v++;
return 0;
PHS;
$prepared = (new Source_Frontend())->prepare(new source_file('checked-updates', $updates, flavor::php), new entry_target(31));
[$v, , $write, $plain, $read, $old] = $prepared->body()->statements;
if ($write->execution_type() !== $plain->type_def()
	|| $write->left_conversion() !== (value_conversion::EXTRACT | value_conversion::integer_widen)
	|| $write->conversion() !== (value_conversion::EXTRACT | value_conversion::identity)
	|| $write->write_back() !== (value_conversion::WRAP | value_conversion::integer_checked)
	|| $read->conversion() !== (value_conversion::EXTRACT | value_conversion::integer_widen)
	|| $old->type_def() !== $v->type_def()) {
	throw new RuntimeException('Unexpected checked compound conversion or consumed update type');
}

// Inspect canonical identities and occurrence proofs through the ordinary frontend.
$source = <<<'PHS'
struct Item { public int $n; }
class Box { public int $n = 0; }
$item Item;
$box Box = new Box();
$word ?int = 1;
$text ?string = "a";
$answer result<int> = 2;
$flag result_or_bool<int> = 3;
$other result_or_false<int> = 4;
if (isset($word)) {
    echo $word + $answer;
    $word = null;
    echo $word + $answer;
}
if (isset($text)) { echo $text . "b"; }
return 0;
PHS;
$body = (new Source_Frontend())->prepare(new source_file('resolved-values', $source, flavor::php), new entry_target(31))->body();
[$item, $box, $word, $text, $answer, $flag, $other, $numbers, $strings] = $body->statements;
$record = $item->type_def();
$class = Resolved_Value::payload($box->type_def());
foreach ([
	[$record, $record, 'inline', false],
	[$record->shared, $record, 'shared', true],
	[$record->weak, $record, 'weak', true],
	[$record->unique(), $record, 'unique', true],
	[$box->type_def(), $class, 'shared', false],
	[$class->shared, $class, 'shared', true],
	[$class, $class, 'inline', false],
] as [$type, $payload, $storage, $absent]) {
	if (Resolved_Value::payload($type) !== $payload || Resolved_Value::storage_mode($type)->name !== $storage || Resolved_Value::allows_absence($type) !== $absent
		|| $type->result_protocol() !== null || $type->operand_payload() !== $type
		|| Resolved_Value::record_layout($type) !== $payload || Resolved_Value::ordinary_presence($type) !== in_array($storage, ['shared', 'unique'], true)
		|| $type->receiver_record() !== ($storage === 'weak' ? null : $payload)
		|| Resolved_Value::record_owner($type) !== ($storage === 'inline' ? null : $type)) {
		throw new RuntimeException("Unexpected record view for $type->name");
	}
}
foreach ([$word, $text] as $local) {
	$type = $local->type_def();
	if (!Resolved_Value::ordinary_presence($type) || $type->update_operand(flavor::php) !== $local->initializer->type_def()
		|| $type->update_operand(flavor::cpp) !== null || !Resolved_Value::allows_absence($type) || Resolved_Value::payload($type) !== $local->initializer->type_def()
		|| Resolved_Value::implicit_nullable_payload($type) !== Resolved_Value::payload($type) || $type->result_protocol() !== null) {
		throw new RuntimeException("Unexpected nullable view for $type->name");
	}
}
foreach ([$answer, $flag, $other] as $local) {
	$type = $local->type_def();
	if ($type->update_operand(flavor::php) !== null || $type->has_error_alternative() !== ($local === $answer) || $type->consumes_payload()
		|| $type->result_protocol() !== $type || Resolved_Value::payload($type) !== null || Resolved_Value::implicit_nullable_payload($type) !== null
		|| $type->operand_payload() !== Resolved_Value::payload($word->type_def()) || Resolved_Value::allows_absence($type)) {
		throw new RuntimeException("Unexpected result view for $type->name");
	}
}
// Check conversions in both directions independently of which side supplies the carrier.
$float = scpp\compiler\type_float64::instance();
foreach ([$answer, $flag, $other, $word] as $local) {
	foreach ([false, true] as $reverse) {
		[$left, $right] = $reverse ? [$float, $local->type_def()] : [$local->type_def(), $float];
		foreach ([scpp\compiler\binary_operator::equal, scpp\compiler\binary_operator::not_equal] as $operator) {
			$binding = scpp\compiler\peer_equality_binding($left, $right, flavor::php, $operator);
			if ($binding?->execution !== $float || $binding->operator !== scpp\compiler\binary_operator::equal
				|| ($reverse ? $binding->right_conversion : $binding->left_conversion) !== scpp\compiler\value_conversion::numeric_floating
				|| ($reverse ? $binding->left_conversion : $binding->right_conversion) !== scpp\compiler\value_conversion::identity) {
				throw new RuntimeException('Incorrect mixed peer execution or operand order');
			}
		}
	}
}
$reads = $numbers->arms[0]->body->statements;
$sum = $reads[0]->values[0];
$concat = $strings->arms[0]->body->statements[0]->values[0];
if (!$sum->left->nullable_present || !$concat->left->nullable_present || $sum->right->nullable_present
	|| $reads[2]->values[0]->left->nullable_present) {
	throw new RuntimeException('Presence proof crossed a write or a protocol boundary');
}
$sum->left->reset_preparation();
if ($sum->left->nullable_present) throw new RuntimeException('Presence proof survived preparation reset');

// Test proof lifetime independently of the native string ABI, which always checks reads.
$guard_source = <<<'PHS'
function wipe(?string &$slot): void { $slot = null; }
function suspended(?string $slot): Iterator<int> {
    if (!isset($slot)) { return; }
    echo $slot . "a";
    yield 1;
    echo $slot . "b";
}
$x ?string = "x";
if (!isset($x)) { return 1; }
echo $x . "a";
if (cli_argc() === 1) { $x = null; }
echo $x . "b";
$y ?string = "y";
if (isset($y)) {
    wipe($y);
    echo $y . "c";
}
$z ?string = "z";
if (isset($z)) {
    while (cli_argc() > 2) {
        echo $z . "d";
        $z = null;
    }
}
$alias_target ?string = "a";
$alias =& $alias_target;
if (isset($alias_target)) {
    $alias = null;
    echo $alias_target . "e";
}
foreach (suspended("s") as $v) { echo $v; }
return 0;
PHS;
$guard_program = (new Source_Frontend())->prepare(new source_file('guards', $guard_source, flavor::php), new entry_target(31));
$steps = $guard_program->body()->statements;
$generator = $guard_program->file->declarations['func:suspended']->body()->statements;
foreach ([
	'early return' => [$steps[2], true],
	'branch join' => [$steps[4], false],
	'reference call' => [$steps[6]->arms[0]->body->statements[1], false],
	'loop backedge' => [$steps[8]->arms[0]->body->statements[0]->body->statements[0], false],
	'alias write' => [$steps[11]->arms[0]->body->statements[1], false],
	'guarded parameter' => [$generator[1], true],
	'after yield' => [$generator[3], false],
] as $case => [$echo, $expected]) {
	if ($echo->values[0]->left->nullable_present !== $expected) throw new RuntimeException("Unexpected proof for $case");
}
reject_carrier_use('function scale():result<?float> { return 1.25; } $v float = scale();', 'Extract the result payload');
reject_carrier_use('function age():result_or_false<?int> { return 12; } $v int = age();', 'Extract the result payload');
foreach (['result', 'result_or_false', 'result_or_bool'] as $protocol) {
	$prefix = 'struct P { public int $n; } function acquire(): ' . $protocol . '<unique<P>> { return new P(); } ';
	foreach ([
		'$r = acquire(); take($a) = $r; take($b) = $r;' => 'may already be consumed',
		'$r = acquire(); switch (cli_argc()) { case 1: if (take($x) = $r) { break; } break; default: break; } echo is_success($r);' => 'may already be consumed',
		'$r = acquire(); switch (cli_argc()) { default: try { take($x) = $r; break; } finally { echo "F"; } } echo is_success($r);' => 'may already be consumed',
		'$r = acquire(); $ok = take($x) = $r; if ($ok && is_success($r)) { return 1; }' => 'may already be consumed',
		'$r = acquire(); $ok = take($x) = $r; if (!$ok) { take($y) = $r; } if (!$ok) { echo is_success($r); }' => 'may already be consumed',
		'$r = acquire(); $copy = $r;' => 'Use take',
		'$r = acquire(); $copy = $r ?: new P();' => 'Use take',
		'$r = acquire(); $copy = true ? $r : $r;' => 'Use take',
		'$r = acquire(); $x unique<P> = $r;' => 'Use take',
		'$r = acquire(); if (take($x) = $r) { echo is_success($r); }' => 'may already be consumed',
		'$r = acquire(); if (cli_argc() === 1) { take($a) = $r; } echo is_success($r);' => 'may already be consumed',
		'$r = acquire(); while (take($a) = $r) { echo $a->n; }' => 'Cannot repeatedly consume',
		'$r = acquire(); $f = move($r);' => 'only when forwarding',
		'function bad(): ' . $protocol . '<unique<P>> { $r = acquire(); return $r; }' => 'return move',
		'function bad(): ' . $protocol . '<unique<P>> { $p unique<P> = new P(); return $p; }' => 'Move a named owner',
		'function bad(): ' . $protocol . '<unique<P>> { $r = acquire(); try { return move($r); } finally { echo is_success($r); } }' => 'may already be consumed',
	] as $body => $expected) {
		reject_carrier_use($prefix . $body, $expected);
	}
}
