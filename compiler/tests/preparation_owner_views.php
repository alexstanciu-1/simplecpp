<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../host/compilation.php';

/** Compare preparation decisions and exact diagnostics across edits to the watched declarations. */
$dir = sys_get_temp_dir() . '/scpp-owner-views-' . bin2hex(random_bytes(6));
mkdir($dir);
try {
	file_put_contents("$dir/module.json", '{}');
	file_put_contents("$dir/main.phs", 'return 0;');
	file_put_contents("$dir/api.phs", <<<'PHS'
		enum State { case Ready = 1; }
		function state(?State $option = State::Ready):?State { return $option; }
		function contains(?Node $item = null):bool { return $item instanceof Leaf; }
		function create(Node $item = new Leaf()):Node { return $item; }
		class Factory { public virtual function make(?Leaf $item):?Node { return $item; } }
		PHS);
	$node = 'class Node { public virtual function id():int { return 1; } }';
	$leaf = 'class Leaf extends Node {}';
	$factory = 'class Concrete extends Factory { public override function make(?Node $item):Leaf { return new Leaf(); } }';
	$compiler = new Project_Compiler();
	$session = null;
	$target = new entry_target(31);
	foreach ([
		[$node, $leaf, $factory, null],
		['class Node {}', $leaf, $factory, 'Checked object access requires a polymorphic source'],
		[$node, $leaf, $factory, null],
		[$node, $leaf, str_replace('?Node', 'Node', $factory), 'Override signature must match exactly'],
		[$node, $leaf, $factory, null],
		[$node, $leaf, str_replace('?Node', 'weak<Node>', $factory), 'Override signature must match exactly'],
		[$node, $leaf, $factory, null],
		[$node, $leaf, $factory . ' function probe(weak<Node> $item):bool { return $item instanceof Leaf; }', 'Object access operand must be a shared'],
		[$node, $leaf, $factory, null],
		[$node, 'class Leaf extends Node { public function __construct(int $id) {} }', $factory, 'Object parameter default requires a constructor callable without arguments'],
		[$node, $leaf, $factory, null],
	] as [$parent, $child, $override, $expected]) {
		foreach (['node'=>$parent, 'leaf'=>$child, 'override'=>$override] as $path => $text) {
			if (@file_get_contents("$dir/$path.phs") !== $text) file_put_contents("$dir/$path.phs", $text);
		}
		$session = $compiler->frontend($dir, $session);
		$fresh = (new Project_Compiler())->frontend($dir);
		$results = [];
		foreach ([$session, $fresh] as $current) {
			try {
				if ($current === $session) Incremental_Preparation::prepare($session, $target);
				else Program_Preparation::prepare($fresh->entry_key(), $fresh->files(), $target, $fresh->scope);
				$contains = $current->scope->resolve('func:contains');
				$access = $contains->body()->statements[0]->value;
				$create = $current->scope->resolve('func:create');
				$results[] = [$access->dynamic_check(), $access->target_type()->payload->name, $access->type_def() === type_registry::boolean(),
					$contains->parameters[0]->default_conversion(), $create->parameters[0]->default_conversion()];
			} catch (diagnostic|diagnostic_group $failure) {
				$errors = $failure instanceof diagnostic_group ? $failure->diagnostics : [$failure];
				$results[] = array_map(static fn(diagnostic $error) => $error->structured(), $errors);
			}
		}
		if ($results[0] !== $results[1] || ($expected === null
			? $results[0] !== [true, 'Leaf', true, value_conversion::empty_owner, value_conversion::owner_view]
			: !str_starts_with($results[0][0]['message'] ?? '', $expected))) {
			throw new \LogicException('Owner preparation mismatch ' . json_encode($results));
		}
	}
} finally {
	foreach (glob("$dir/*") as $path) unlink($path);
	rmdir($dir);
}
