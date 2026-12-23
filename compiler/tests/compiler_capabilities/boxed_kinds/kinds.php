<?php
declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../../../boot.php';

function check_kind(bool $condition): void
{
	if (!$condition) throw new \RuntimeException('Runtime kind query disagrees with the expected domain');
}

$all = 0;
foreach (value_kind::cases() as $tag) {
	check_kind($tag->value > 0 && !($tag->value & ($tag->value - 1)) && !($all & $tag->value));
	$all |= $tag->value;
}
check_kind($all === value_kind::ALL);
$i = value_kind::integer->value;
$f = value_kind::floating->value;
$s = value_kind::string->value;
check_kind(kind_support::possible(type_registry::integer()) === $i);
check_kind(kind_support::possible(type_mixed::instance()) === $all);
check_kind(kind_support::possible(type_dynamic::instance()) === $all);
check_kind(kind_support::query($all, $i) === kind_support::runtime_checked);
check_kind(kind_support::query($i, $i | $f) === kind_support::guaranteed);
check_kind(kind_support::query($s, $i | $f) === kind_support::unsupported);
$rows = [$i => $i | $f, $f => $i | $f, $s => $s];
check_kind(kind_support::pair($i | $f, $f, $rows) === kind_support::guaranteed);
check_kind(kind_support::pair($s | $f, $s | $f, $rows) === kind_support::runtime_checked);
check_kind(kind_support::pair($s, $i, $rows) === kind_support::unsupported);
check_kind(kind_support::pair($all, $s, $rows) === kind_support::runtime_checked);
echo "kind sets and compatibility passed\n";
