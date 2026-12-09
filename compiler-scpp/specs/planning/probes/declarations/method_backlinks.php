<?php
declare(strict_types=1);

use scpp\compiler\{Incremental_Project, entry_target};

require __DIR__ . '/../../../../../compiler/boot.php';

function check(bool $ok, string $reason): void
{
	if (!$ok) throw new LogicException($reason);
}

$root = sys_get_temp_dir() . '/scpp-method-backlinks-' . bin2hex(random_bytes(8));
mkdir($root);
try {
	$base = 'class Product {} class Special extends Product {} class Factory {'
		. 'public virtual function make():Product {return new Product();}'
		. 'public static function id():int {return 1;}}';
	$child = 'class Derived extends Factory {public override function make():Special {return new Special();}}';
	$iterator = 'struct Items implements Iterator<int> {public function next(int &$out):bool {$out=1;return false;}}';
	file_put_contents($root . '/module.json', '{}');
	file_put_contents($root . '/main.phs', 'echo Derived::id();return 8;');
	file_put_contents($root . '/base.phs', $base);
	file_put_contents($root . '/child.phs', $child);
	file_put_contents($root . '/items.phs', $iterator);
	$project = new Incremental_Project($root, $root . '/out', new entry_target(31));
	$project->run();
	$scope = $project->session()->scope;
	$old_base = $scope->resolve('method:Factory::make');
	$derived = $scope->resolve('method:Derived::make');
	$origin = $scope->resolve('method:Factory::id');
	$old_impl = array_values($origin->root()->static_implementations($origin))[0];
	$pair = $old_impl->instance;
	$old_next = $scope->resolve('class:Items')->definition->iteration_method();
	check($derived->adapted_base === $old_base && $old_next !== null && $pair->implementation === $old_impl, 'Initial selections');

	file_put_contents($root . '/base.phs', str_replace('return 1;', 'return 22;', $base));
	file_put_contents($root . '/items.phs', str_replace('$out=1;', '$out=22;', $iterator));
	$project->run();
	$scope = $project->session()->scope;
	$new_base = $scope->resolve('method:Factory::make');
	$current = $pair->implementation;
	$new_next = $scope->resolve('class:Items')->definition->iteration_method();
	check($current !== null && $old_impl !== $current && $old_impl->instance === null && $current->instance === $pair, 'Private implementation replacement');
	check($scope->resolve('method:Derived::make') === $derived && $new_base !== $old_base && $derived->adapted_base === $new_base, 'Base bridge replacement');
	check($new_next !== $old_next && $new_next === $scope->resolve('method:Items::next'), 'Iterator replacement');

	file_put_contents($root . '/main.phs', 'return 8;');
	file_put_contents($root . '/base.phs', str_replace(['make():Product', 'new Product()'], ['make():Special', 'new Special()'], $base));
	file_put_contents($root . '/items.phs', 'struct Items {}');
	$project->run();
	check($pair->implementation === null && $current->instance === null && $old_impl->instance === null, 'Private implementation removal');
	check($derived->adapted_base === null, 'Exact override retained the bridge');
	check($project->session()->scope->resolve('class:Items')->definition->iteration_method() === null, 'Removed iterator still visible');
} finally {
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
	foreach ($files as $file) $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
	rmdir($root);
}
