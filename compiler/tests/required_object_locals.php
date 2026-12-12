<?php

declare(strict_types=1);
require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../host/syntax.php';
require_once __DIR__ . '/../05_backend/emit_cpp/program.php';

use scpp\compiler\{entry_target, flavor, Lowered_Cpp_Program, source_file, Source_Frontend};

$types = <<<'PHS'
class Item { public int $value = 7; }
class Child extends Item {}

function optional(?Item $input): ?Item { return $input; }
function missing(): ?Item { echo "R"; return optional(null); }
function optional_child(?Child $input): ?Child { return $input; }
PHS;

$present = <<<'PHS'
$original = new Item();
$target Item = optional($original);
$target->value = 9;
echo (int)($target === $original), $original->value;
$child = new Child();
$target = optional_child($child);
echo (int)($target === $child), $target->value;
return 8;
PHS;

$initialize = <<<'PHS'
$target Item = missing();
echo "initialized";
return 8;
PHS;

$replace = <<<'PHS'
$original = new Item();
$target Item = $original;
try {
    $target = optional_child(null);
    echo "replaced";
} finally {
    echo (int)($target === $original), $target->value;
}
return 8;
PHS;

$cases = [
	'present' => [$present, '1917', null],
	'initialize' => [$initialize, 'R', 'ownership_empty_access'],
	'replace' => [$replace, '17', 'ownership_empty_access'],
];
$frontend = new Source_Frontend();
$target = new entry_target(31);
$fixtures = [];
foreach ($cases as $name => [$source, $output, $error]) {
	$prepared = $frontend->prepare(new source_file('main', $types . "\n" . $source, flavor::php), $target);
	$fixtures[$name] = ['cpp' => Lowered_Cpp_Program::standalone($prepared), 'stdout_hex' => bin2hex($output)];
	if ($error !== null) $fixtures[$name]['catch_runtime_error'] = $error;
}
file_put_contents($argv[1], json_encode($fixtures, JSON_THROW_ON_ERROR));
