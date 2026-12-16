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
$class = $box->type_def()->resolved_payload();
foreach ([
	[$record, $record, 'inline', false],
	[$record->shared, $record, 'shared', true],
	[$record->weak, $record, 'weak', true],
	[$record->unique(), $record, 'unique', true],
	[$box->type_def(), $class, 'shared', false],
	[$class->shared, $class, 'shared', true],
	[$class, $class, 'inline', false],
] as [$type, $payload, $storage, $absent]) {
	if ($type->resolved_payload() !== $payload || $type->storage_mode()->name !== $storage || $type->allows_absence() !== $absent
		|| $type->result_protocol() !== null || $type->operand_payload() !== $type
		|| $type->receiver_record() !== ($storage === 'weak' ? null : $payload)
		|| $type->record_owner() !== ($storage === 'inline' ? null : $type)) {
		throw new RuntimeException("Unexpected record view for $type->name");
	}
}
foreach ([$word, $text] as $local) {
	$type = $local->type_def();
	if (!$type->allows_absence() || $type->resolved_payload() !== $local->initializer->type_def()
		|| $type->implicit_nullable_payload() !== $type->resolved_payload() || $type->result_protocol() !== null) {
		throw new RuntimeException("Unexpected nullable view for $type->name");
	}
}
foreach ([$answer, $flag, $other] as $local) {
	$type = $local->type_def();
	if ($type->result_protocol() !== $type || $type->resolved_payload() !== null || $type->implicit_nullable_payload() !== null
		|| $type->operand_payload() !== $word->type_def()->resolved_payload() || $type->allows_absence()) {
		throw new RuntimeException("Unexpected result view for $type->name");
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
