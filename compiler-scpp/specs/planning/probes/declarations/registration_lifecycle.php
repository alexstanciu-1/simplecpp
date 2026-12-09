<?php
declare(strict_types=1);

use scpp\compiler\{Incremental_Project, dependency_watcher, entry_target};

require __DIR__ . '/../../../../../compiler/boot.php';

final class registration_counter implements dependency_watcher
{
	public int $calls = 0;
	public function dependency_source_key(): string { return 'probe'; }
	public function invalidate_dependencies(): void { ++$this->calls; }
}

function check(bool $ok, string $reason): void
{
	if (!$ok) throw new LogicException($reason);
}

$root = sys_get_temp_dir() . '/scpp-registrations-' . bin2hex(random_bytes(6));
mkdir($root);
try {
	file_put_contents("$root/module.json", '{}');
	file_put_contents("$root/main.phs", 'return 8;');
	file_put_contents("$root/input.phs", 'struct Input {public int $x;}');
	$declarations = 'struct Box {public Input $value;} function identity(Input $v):Input {return $v;}';
	$file = "$root/watchers.phs";
	file_put_contents($file, $declarations);
	$project = new Incremental_Project($root, "$root/out", new entry_target(31));
	$project->run();
	$held_session = $project->session();
	$watches = $held_session->dependency_watches;
	$scope = $held_session->scope;
	$layout = $scope->entry('class:Box');
	$signature = $scope->entry('func:identity');
	$input = $scope->entry('class:Input');
	$l = new registration_counter();
	$f = new registration_counter();
	$watches->watch($layout, $l);
	$watches->watch($signature, $f);
	$retired = [];
	foreach ([$declarations . ' // edit', null, $declarations] as $revision) {
		$before = $scope->resolve('func:identity');
		if ($before !== null) $retired[] = [$before, $scope->resolve('class:Box')->definition];
		if ($revision === null) unlink($file);
		else file_put_contents($file, $revision);
		$project->run();
		check($watches === $project->session()->dependency_watches, 'Coordinator replaced');
		$scope = $project->session()->scope;
		$counts = [$f->calls, $l->calls];
		foreach ($retired as [$old_function, $old_layout]) {
			$old_function->invalidate_dependencies();
			$old_layout->invalidate_dependencies();
		}
		$watches->dispatch();
		check([$f->calls, $l->calls] === $counts, 'Retired declaration relayed a notification');
		$watches->changed($input);
		$watches->dispatch();
		$expected = (int)($revision !== null);
		check([$f->calls - $counts[0], $l->calls - $counts[1]] === [$expected, $expected], 'Current declaration notification counts');
	}
} finally {
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
	foreach ($files as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
	rmdir($root);
}
