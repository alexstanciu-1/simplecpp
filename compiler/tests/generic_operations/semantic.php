<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once ($argv[1] ?? dirname(__DIR__, 2)) . '/boot.php';

/** Collect generic declarations, their requested concrete implementations and ordinary control functions together. */
function prepare_operations(string $source): prepared_entry
{
	$publication = new Symbol_Publication();
	$file = (new Source_Frontend())->collect(new source_file('operations.phs', $source . ' return 8;', flavor::php),
		$publication, new type_availability(['runtime-numeric'], true));
	$files = ['entry'=>$file];
	return Program_Preparation::prepare('entry', $files, new entry_target(31), $publication->publish($files))->entry;
}

/** A committed result supports another write but cannot escape as a borrowed slot. */
function check_write(ast_condition_assignment $expression, ast_parameter_declaration $target): ast_assignment_statement
{
	$write = $expression->mutation();
	if (!$write instanceof ast_assignment_statement || !$write->writes_to($target) || $write->value !== $expression->value
		|| $expression->type_def() !== $target->type_def() || $expression->conversion !== value_conversion::identity
		|| $expression->access !== expression_access::replaceable || $expression->access->can_borrow(true)
		|| $expression->preserves_inline_storage() || $expression->is_effect_free_literal()) {
		throw new \RuntimeException('Incorrect assignment result or destination for ' . $expression->source_text());
	}
	return $write;
}

/** Apply one expected operation table to symbolic, substituted and ordinary source bodies. */
function check_integer_body(ast_function_declaration $function, type_definition $type): void
{
	[$a, $b, $n] = $function->parameters;
	[$same, $left, $right, $equal, $different, $typed, $word_local, $narrow, $wide, $both, $reverse, $effect, $result] = $function->body()->statements;
	$word = type_registry::integer();
	$id = value_conversion::identity;
	// Binding T to the canonical word discharges both conversions and permits direct word arithmetic.
	$widen = $type === $word ? $id : value_conversion::integer_widen;
	$checked = $type === $word ? $id : value_conversion::integer_checked;
	$strategy = $type === $word ? numeric_execution::integer_word : numeric_execution::native_word;
	if ($a->type_def() !== $type || $b->type_def() !== $type || $n->type_def() !== $word
		|| $a->mode !== passing_mode::reference || $function->return_type_def() !== $type) {
		throw new \RuntimeException("Wrong substitution for $function->short_name");
	}
	foreach ([
		[$same, $type, $type, $id, $id, $strategy],
		[$left, $word, $word, $widen, $id, $strategy],
		[$right, $word, $word, $id, $widen, $strategy],
		[$equal, $type, type_registry::boolean(), $id, $id, numeric_execution::predicate],
		[$different, $type, type_registry::boolean(), $id, $id, numeric_execution::predicate],
		[$effect, $type, $type, $id, $id, $strategy],
	] as [$local, $execution, $out, $lc, $rc, $numeric]) {
		$value = $local->initializer;
		if ($value->execution_type() !== $execution || $value->type_def() !== $out || $local->type_def() !== $out
			|| $value->left_conversion !== $lc || $value->right_conversion !== $rc || $value->numeric_execution !== $numeric
			|| $value->access !== expression_access::detached || $value->preserves_inline_storage() !== ($local !== $effect)) {
			throw new \RuntimeException("Incorrect $type->name binary facts for " . $local->source_text());
		}
	}
	if ($typed->type_def() !== $type || $typed->initialization() !== $checked || $narrow->initializer->conversion() !== $checked
		|| $word_local->type_def() !== $word || $word_local->initialization() !== $widen
		|| $narrow->initializer->type_def() !== $type || $wide->initializer->conversion() !== $widen
		|| $wide->initializer->type_def() !== $word || $result->conversion() !== $id) {
		throw new \RuntimeException("Incorrect $type->name destination or cast conversion");
	}
	// The same proof consumes symbolic, substituted and ordinary operands. Failure stops this query only.
	$trial = new Storage_Stability(storage_interval::store, $word_local);
	if (!$trial->value($same->initializer) || !$trial->effect(storage_effect::write, $same)) {
		throw new \RuntimeException('Integer guarantee lost for ' . $function->short_name);
	}
	$proof = new Storage_Stability(storage_interval::store, $same);
	if (!$same->initializer->observe_storage($proof) || !$proof->conversion($checked)
		|| !$proof->effect(storage_effect::write, $word_local) || $proof->effect(storage_effect::write, $same)
		|| $proof->conflict !== storage_effect::write || $proof->effect(storage_effect::read)) {
		throw new \RuntimeException('Incorrect overlap proof for ' . $function->short_name);
	}
	foreach ([storage_effect::replace, storage_effect::structural_change, storage_effect::release, storage_effect::reenter,
		storage_effect::escape, storage_effect::suspend, storage_effect::unknown] as $hazard) {
		$guard = new Storage_Stability(storage_interval::reference, $a);
		if ($guard->effect($hazard, $b) || $guard->conflict !== $hazard || $guard->conversion($id)) {
			throw new \RuntimeException('Lost borrow conflict ' . $hazard->name);
		}
	}
	$copy = check_write($effect->initializer->right, $a);
	if ($copy->replacement !== replacement_mode::copy || !$copy->value->refers_to($b) || !$effect->initializer->left->refers_to($a)) {
		throw new \RuntimeException('Nested assignment lost its original reads');
	}
	foreach ([
		[$both, $a, $type, $id, $id, $id],
		[$reverse, $n, $word, $id, $widen, $id],
		[check_write($result->value, $a), $a, $word, $widen, $id, $checked],
	] as [$write, $target, $execution, $lc, $rc, $back]) {
		if (!$write->writes_to($target) || $write->execution_type() !== $execution || $write->left_conversion() !== $lc
			|| $write->conversion() !== $rc || $write->write_back() !== $back || $write->operator !== binary_operator::add) {
			throw new \RuntimeException("Incorrect $type->name compound facts for " . $write->source_text());
		}
	}
}

/** An Element replacement reads the borrowed source without transferring its lifetime. */
function check_replacement(ast_function_declaration $function): void
{
	[$target, $source] = $function->parameters;
	[$self, $result] = $function->body()->statements;
	$write = check_write($result->value, $target);
	if (!$self->writes_to($target) || $self->replacement !== replacement_mode::unchanged
		|| $write->replacement !== replacement_mode::copy || $write->value->reference_origin() !== $source
		|| $write->value->access !== expression_access::readonly_slot || value_delivery::of($write->value) !== value_delivery::copy
		|| $write->conversion() !== value_conversion::identity || $result->conversion() !== value_conversion::identity) {
		throw new \RuntimeException('Incorrect alias, borrow or copy delivery');
	}
}

$body = <<<'PHS'
{
    $same = $a + $b;
    $left = $a + $n;
    $right = $n + $b;
    $equal = $a === $b;
    $different = $a !== $b;
    $typed T = $n;
    $wordLocal int = $a;
    $narrow = (T)$n;
    $wide = (int)$a;
    $a += $b;
    $n += $b;
    $effect = $a + ($a = $b);
    return $a += $n;
}
PHS;
$signature = '(T &$a,T $b,int $n):T ';
$copy = '(T &$a,const T &$b):T { $a=$a; return $a=$b; }';
$source = "#[Specialize]\nfunction calc<T>" . $signature . 'where T:Integer ' . $body
	. "\n#[Specialize]\nfunction replaceValue<T>" . $copy
	. "\nfunction plainCopy" . str_replace('T', 'string', $copy)
	. ' $s string="a"; echo replaceValue<string>($s,$s);';
$integers = ['int', 'byte', 'int8', 'int16', 'uint16', 'int32', 'uint32'];
foreach ($integers as $i => $name) {
	$source .= "\nfunction plain$i" . str_replace('T', $name, $signature . $body)
		. "\n\$x$i $name=1; echo calc<$name>(\$x$i,\$x$i,1);";
}
$entry = prepare_operations($source);
$functions = [];
foreach ($entry->file->functions() as $function) $functions[$function->name()] = $function;
$family = $functions['calc'];
$binder = $family->parameters[0]->type_def();
if (!$binder instanceof generic_parameter_type) throw new \RuntimeException('Lost symbolic integer binder');
check_integer_body($family, $binder);
$instances = [];
foreach ($entry->file->generic_implementations($family) as $function) $instances[$function->parameters[0]->type_def()->name] = $function;
foreach ($integers as $i => $name) {
	$type = type_registry::resolve($name);
	check_integer_body($functions["plain$i"], $type);
	check_integer_body($instances[$type->name], $type);
}
$replace = $functions['replaceValue'];
check_replacement($replace);
check_replacement($functions['plainCopy']);
check_replacement(current($entry->file->generic_implementations($replace)));

foreach ([
	['function bad<A,B>(A $a,B $b):A where A:Integer,B:Integer {return $a+$b;}', 'Unsupported binary'],
	['function bad<A,B>(A $a,B $b):A where A:Integer,B:Integer {return $a+=$b;}', 'Unsupported compound'],
	['function bad<A,B>(A $a,B $b):A where A:Integer,B:Integer {return (A)$b;}', 'Unsupported explicit conversion'],
	['function bad<A,B>(A $a,B $b):bool where A:Equatable,B:Equatable {return $a===$b;}', 'Unsupported binary'],
	['function bad<T>(T $a,T $b):T {return $a+$b;}', 'Unsupported binary'],
	['function bad<T>(T $a,int $n):T where T:Integer {return $a=$n;}', 'Unsupported implicit conversion'],
	['function bad<T>(const T &$a,T $b):T where T:Integer {return $a+=$b;}', 'Cannot write through read-only reference'],
] as [$declaration, $reason]) {
	try {
		prepare_operations($declaration . (str_contains($declaration, '<A,B>') ? ' echo bad<int,int>(1,2);' : ''));
	} catch (diagnostic|diagnostic_group $error) {
		if (!str_contains($error->getMessage(), $reason)) throw $error;
		continue;
	}
	throw new \RuntimeException("Expected $reason for $declaration");
}

$unproven = prepare_operations('function opaque(int $i):int {switch ($i) {case 1: return 2;} return $i;}');
foreach ($unproven->file->functions() as $function) {
	$proof = new Storage_Stability(storage_interval::invocation);
	if ($proof->observe($function->optional_body()) || $proof->conflict !== storage_effect::unknown
		|| $proof->effect(storage_effect::suspend) || $proof->conflict !== storage_effect::unknown) {
		throw new \RuntimeException('Unclassified body must fail without losing the first conflict');
	}
}

$helpers = prepare_operations(<<<'PHS'
function two():int {return 2;}
function arithmetic(int $n):int {return $n+1;}
function logical(int $n):int {return ($n>1 && $n<3) ? 5 : 6;}
function nested():int {return two();}
function countdown(int $n):int {while ($n>1) {$n--;} return $n;}
class Owner {}
function retire(Owner $owner):int {return 2;}
PHS);
foreach ($helpers->file->functions() as $function) {
	$expected = in_array($function->name(), ['two', 'arithmetic', 'logical', 'countdown'], true);
	if ($function->optional_body()->preserves_projection !== $expected) {
		throw new \RuntimeException('Incorrect direct storage guarantee for ' . $function->name());
	}
}
