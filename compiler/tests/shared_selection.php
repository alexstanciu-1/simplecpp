<?php

declare(strict_types=1);
require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../host/syntax.php';
require_once __DIR__ . '/../05_backend/emit_cpp/program.php';

use scpp\compiler\{entry_target, flavor, Lowered_Cpp_Program, source_file, Source_Frontend};

$source = <<<'PHS'
class Base { public int $value = 7; }
class Child extends Base {}
class Sibling extends Base {}

function child(?Child $item): ?Child { echo "L"; return $item; }
function base(Base $item): Base { echo "R"; return $item; }
function pick(bool $yes): bool { echo "C"; return $yes; }

function guard_base(?Child $item, Base $fallback): Base {
    $saved = child($item);
    if ($saved !== null) { return $saved; }
    return base($fallback);
}

function nullable_base(?Base &$value): void {}

$left = new Child();
$right = new Base();
$by_guard = guard_base($left, $right);
$missing_guard = guard_base(null, $right);
$by_coalesce = child($left) ?? base($right);
$missing_coalesce = child(null) ?? base($right);
$by_elvis = child($left) ?: base($right);
$missing_elvis = child(null) ?: base($right);
$by_ternary = pick(true) ? child($left) : base($right);
$reverse_ternary = pick(true) ? base($right) : child($left);
nullable_base($by_ternary);
nullable_base($reverse_ternary);
if ($by_guard !== $left || $missing_guard !== $right ||
    $by_coalesce !== $by_guard || $missing_coalesce !== $missing_guard ||
    $by_elvis !== $by_guard || $missing_elvis !== $missing_guard ||
    $by_ternary !== $by_guard || $reverse_ternary !== $right) { return 1; }
$by_ternary->value = 21;
echo (false ? $right : $left)->value;

interface Reader { public function get(): int; }
class Item implements Reader { public override function get(): int { return 42; } }
class DefaultReader implements Reader { public override function get(): int { return 7; } }

function default_reader(Reader $fallback): Reader { echo "F"; return $fallback; }
function default_item(Item $fallback): Item { echo "F"; return $fallback; }
function guard_reader(?Reader $item, Reader $fallback): Reader {
    if ($item !== null) { return $item; }
    return default_reader($fallback);
}
function ternary_reader(?Reader $item, Reader $fallback): Reader {
    return $item !== null ? $item : default_reader($fallback);
}
function coalesce_reader(?Reader $item, Item $fallback): Reader {
    return $item ?? default_item($fallback);
}
function elvis_reader(?Reader $item, Item $fallback): Reader {
    return $item ?: default_item($fallback);
}
function missing_reader(): Exception { echo "T"; return new Exception("missing"); }
function require_reader(?Reader $item): Reader { return $item ?? throw missing_reader(); }

$reader = new Item();
$default Reader = new DefaultReader();
$absent ?Reader = null;
$present_guard = guard_reader($default, $reader);
$absent_guard = guard_reader(null, $reader);
if (guard_reader($reader, $default) !== ternary_reader($reader, $default) ||
    guard_reader(null, $default) !== ternary_reader(null, $default) ||
    coalesce_reader($default, $reader) !== $present_guard ||
    coalesce_reader(null, $reader) !== $absent_guard ||
    elvis_reader($default, $reader) !== $present_guard ||
    elvis_reader(null, $reader) !== $absent_guard ||
    ($reader ?? default_reader($default)) !== $reader ||
    ($reader ?: default_reader($default)) !== $reader ||
    ($absent ?? $reader) !== $reader ||
    ($absent ?: $reader) !== $reader ||
    require_reader($reader) !== $reader) { return 2; }
echo ($absent ?? $reader)->get();
try {
    require_reader(null);
    return 3;
} catch (Exception $error) {
    echo $error->get_message();
}

struct Point { public int $value = 3; }
function point(string $label, shared<Point> $value): shared<Point> { echo $label; return $value; }
function point_guard(shared<Point> $left, shared<Point> $right): shared<Point> {
    $saved = point("P", $left);
    if ($saved !== null) { return $saved; }
    return point("Q", $right);
}
$a shared<Point> = new Point();
$b shared<Point> = new Point();
$empty shared<Point> = null;
$a_guard = point_guard($a, $b);
$b_guard = point_guard($empty, $b);
if ((point("P", $a) ?: point("Q", $b)) !== $a_guard ||
    (point("P", $empty) ?: point("Q", $b)) !== $b_guard ||
    (point("P", $a) ?? point("Q", $b)) !== $a_guard ||
    (point("P", $empty) ?? point("Q", $b)) !== $b_guard ||
    ($empty ?? $empty) !== null || ($empty ?: $empty) !== null) { return 4; }
$selected = false ? point("P", $a) : point("Q", $b);
$selected->value = 9;
if ($a_guard->value !== 3 || $b_guard->value !== 9) { return 5; }
return 8;
PHS;

$frontend = new Source_Frontend();
$target = new entry_target(31);
$prepared = $frontend->prepare(new source_file('main', $source, flavor::php), $target);
$fixtures = [
	'php' => ['cpp' => Lowered_Cpp_Program::standalone($prepared),
		'stdout_hex' => bin2hex('LLRLLRLLRCLCR21FFFFF42TmissingPPQPPQPPQQ')],
];

$siblings = $source . <<<'PHS'

function invalid(bool $pick, Child $left, Sibling $right): Base {
    return $pick ? $left : $right;
}
PHS;
try {
	$frontend->prepare(new source_file('siblings', $siblings, flavor::php), $target);
	throw new RuntimeException('An unsupplied common base was inferred');
} catch (scpp\compiler\diagnostic $error) {
	if (!str_contains($error->getMessage(), 'Shared selection requires matching handles')) throw $error;
}

file_put_contents($argv[1], json_encode($fixtures, JSON_THROW_ON_ERROR));
