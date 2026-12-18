<?php

declare(strict_types=1);

// On demand. Generate one independent module per shape so a failure cannot hide a sibling.
$input = $argv[1] . '/matrix';
mkdir($input);
copy(__DIR__ . '/module.json', "$input/module.json");
$cases = [];
foreach (['inline' => '$x Root;', 'shared' => '$x shared<Root> = new Root();',
	'unique' => '$x unique<Root> = new Root();', 'class' => '$x = new Root();',
	'value' => '$x value<Root> = new Root();'] as $mode => $init) {
	$kind = in_array($mode, ['class', 'value'], true) ? 'class' : 'struct';
	foreach ([1, 2] as $depth) {
		foreach ([0, 1] as $leaf) {
			$body = $leaf ? 'public function __destruct() { echo "L"; }' : '';
			$middle = $depth === 2 ? 'struct Middle { public Leaf $leaf; public function __destruct() { echo "M"; } }' : '';
			$child = $depth === 2 ? 'Middle' : 'Leaf';
			$cases["$mode-$depth-$leaf"] = 'struct Leaf { public int $n; ' . $body . ' } ' . $middle
				. " $kind Root { public $child \$mid; public function __destruct() { echo \"R\"; } } $init";
		}
	}
}
foreach (['string', 'shared<Item>', 'weak<Item>', 'json_pull_reader'] as $type) {
	foreach ([0, 1] as $leaf) {
		foreach ([0, 1] as $pair) {
			$child = $leaf ? 'public function __destruct() { echo "L"; }' : '';
			$parent = $pair ? 'public function __destruct() { echo "P"; }' : '';
			$cases["$type-$leaf-$pair"] = 'struct Item {public int $i;} '
				. "struct Leaf { public $type \$field; $child } struct Pair { public Leaf \$left; public Leaf \$right; $parent } \$x Pair;";
		}
	}
}
$cases['constructor'] = 'struct Leaf { public json_pull_reader $field; public function __construct() {}
	public function __destruct() { echo "L"; } }
	struct Pair { public Leaf $left; public Leaf $right;
	public function __construct() { $this->left = new Leaf(); $this->right = new Leaf(); }
	public function __destruct() { echo "P"; } } $x Pair = new Pair();';
$errors = 0;
foreach ($cases as $name => $source) {
	file_put_contents("$input/main.phs", $source);
	foreach (['cpp', 'llvm'] as $target) {
		$process = proc_open([PHP_BINARY, 'compiler/tools/lowered_ir.php', $target, "$input/module.json", "$argv[1]/output-$target"],
			[1 => ['file', '/dev/null', 'w']], $pipes);
		if (proc_close($process) !== 0) {
			echo "Failed $name $target\n";
			++$errors;
		}
	}
}
echo count($cases), " cases on both targets, $errors failed emissions\n";
exit((int)($errors !== 0));
