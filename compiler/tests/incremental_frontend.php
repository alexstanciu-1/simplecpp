<?php

declare(strict_types=1);
namespace scpp\compiler {
	/** Count actual source reads independently of retained AST/token identity checks. */
	function file_get_contents(string $path): string|false
	{
		$GLOBALS['reads'][$path] = ($GLOBALS['reads'][$path] ?? 0) + 1;
		return \file_get_contents($path);
	}
}
namespace
{
	require_once __DIR__ . '/../boot.php';
	use scpp\compiler\{Project_Compiler, Program_Frontend, entry_target, change_status};

	function verify(bool $ok, string $message): void
	{
		if (!$ok) {
			throw new RuntimeException($message);
		}
	}

	$root = sys_get_temp_dir() . '/scpp-incremental-frontend-' . bin2hex(random_bytes(8));
	mkdir($root);
	try
	{
		mkdir($root . '/runtime');
		file_put_contents($root . '/runtime/module.json', '{"type":"c++"}');
		$compiler = new Project_Compiler($root . '/runtime');
		foreach (['cpp', 'php', 'js'] as $flavor)
		{
			$app = $root . '/' . $flavor;
			mkdir($app);
			file_put_contents($app . '/module.json', '{}');
			$main_path = $app . '/main.' . \scpp\compiler\flavor::from($flavor)->source_extension();
			$helper_path = $app . '/helper.' . \scpp\compiler\flavor::from($flavor)->source_extension();
			$main_name = basename($main_path);
			$helper_name = basename($helper_path);
			$declaration = $flavor === 'cpp' ? 'void helper() {}' : 'function helper(): void {}';
			file_put_contents($main_path, 'helper(); return 8;');
			file_put_contents($helper_path, $declaration);
			$first = $compiler->frontend($app);
			verify(($first->previous === null) && ($first->entry->sources[$main_name]->status === change_status::added),
				'Cold path');
			$main = $first->entry->sources[$main_name]->ast;
			/** @var \scpp\compiler\ast_call_statement $call */
			$call = $main->main()->body()->statements[0];
			$key = $call->symbol_key();
			verify($key === 'func:helper', 'Call handle is not canonical');
			/** @var \scpp\compiler\ast_function_declaration $initial_helper */
			$initial_helper = $first->scope->resolve($key);
			verify($initial_helper->symbol_key() === $key, 'Declaration handle mismatch');
			verify(($first->scope->resolve('helper') === null) && ($first->scope->resolve('func:main') === null),
				'Index leaked local/private keys');
			try {
				$initial_helper->return_type_def();
				throw new RuntimeException('Frontend performed preparation');
			}
			catch (LogicException $expected) {
			}
			$second = $compiler->frontend($app, $first);
			verify($second->previous === $first, 'Previous generation not retained');
			verify($second->entry->sources[$main_name] !== $first->entry->sources[$main_name],
				'Source records shared across generations');
			verify($second->entry->sources[$main_name]->ast === $main, 'Unchanged AST copied or reparsed');
			verify($second->entry->sources[$main_name]->ast->tokens === $main->tokens,
				'Unchanged tokens copied');
			verify(($GLOBALS['reads'][$main_path] === 1) && ($GLOBALS['reads'][$helper_path] === 1),
				'Unchanged source read again');
			verify($second->scope->resolve($key) === $initial_helper, 'Unchanged declaration copied');
			verify($first->entry->sources[$main_name]->status === change_status::added,
				'Previous status mutated');
			file_put_contents($helper_path, $declaration . ' // changed');
			$third = $compiler->frontend($app, $second);
			verify($third->entry->sources[$helper_name]->status === change_status::changed,
				'Changed status');
			verify($third->scope->resolve($key) !== $initial_helper,
				'Changed declaration retained old destination');
			verify(($third->entry->sources[$main_name]->ast === $main) && ($GLOBALS['reads'][$main_path] === 1),
				'Dependent caller reparsed');
			verify(($second->scope === $third->scope) && ($second->scope->resolve($key) === $third->scope->resolve($key)),
				'Stable index was replaced');
			verify($second->entry->sources[$helper_name]->ast->tokens->source->content === $declaration,
				'Previous content overwritten');
			$moved_path = $app . '/moved.' . \scpp\compiler\flavor::from($flavor)->source_extension();
			rename($helper_path, $moved_path);
			$moved = $compiler->frontend($app, $third);
			verify((count($moved->removed_sources) === 1) && ($moved->removed_sources[0]->status === change_status::removed),
				'Removal not retained');
			verify($moved->removed_sources[0]->ast === $third->entry->sources[$helper_name]->ast,
				'Removed AST copied/lost');
			verify($moved->scope->resolve($key)->root() === $moved->entry->sources[basename($moved_path)]->ast,
				'Move did not redirect key');
			/** @var \scpp\compiler\ast_function_declaration $moved_declaration */
			$moved_declaration = $moved->scope->resolve($key);
			$duplicate_path = $app . '/duplicate.' . \scpp\compiler\flavor::from($flavor)->source_extension();
			file_put_contents($duplicate_path, $declaration . ' ' . $declaration);
			$ambiguous = $compiler->frontend($app, $moved);
			verify($ambiguous->scope->declarations[$key]->duplicate_element()?->duplicate_element() === $moved_declaration,
				'Global duplicate chain lost');
			$head = $ambiguous->entry->sources[basename($duplicate_path)]->ast->declarations[$key];
			verify($head->duplicate_element() !== null, 'Declaring-scope duplicate chain lost');
			verify($moved_declaration->duplicate_element() === null,
				'Last declaration must terminate the published chain');
			try {
				$ambiguous->scope->resolve($key);
				throw new LogicException('Ambiguous key resolved');
			}
			catch (RuntimeException $expected) {
				verify(str_contains($expected->getMessage(), 'Ambiguous symbol'),
					'Unexpected ambiguity error');
			}
			$again = $compiler->frontend($app, $ambiguous);
			verify($again->entry->sources[basename($duplicate_path)]->ast === $head->root(),
				'Duplicate AST not reused');
			verify(count($head->root()->diagnostics) === 1, 'Duplicate diagnostic lost');
			unlink($duplicate_path);
			unlink($moved_path);
			$removed = $compiler->frontend($app, $again);
			verify(($removed->scope->resolve($key) === null) && (count($removed->removed_sources) === 2),
				'Removed symbol still resolves');
			verify($removed->entry->sources[$main_name]->ast === $main,
				'Unresolved call caused frontend mutation');
			$failure_path = $app . '/zbad.' . \scpp\compiler\flavor::from($flavor)->source_extension();
			file_put_contents($failure_path, 'this is invalid syntax');
			try {
				$compiler->frontend($app, $removed);
				throw new LogicException('Invalid candidate published');
			}
			catch (RuntimeException $expected) {
			}
			verify(($removed->scope->resolve($key) === null) && ($removed->entry->sources[$main_name]->ast === $main),
				'Failed candidate damaged prior publication');
			unlink($failure_path);
			file_put_contents($helper_path, $declaration);
			$retry = $compiler->frontend($app, $removed);
			verify(($retry->scope->resolve($key) !== null) && ($retry->entry->sources[$main_name]->ast === $main),
				'Retry/reappearance failed');
			try {
				(new Program_Frontend())->prepare($retry, new entry_target(31));
				throw new RuntimeException('Shared frontend generation entered preparation');
			}
			catch (LogicException $expected) {
				verify(str_contains($expected->getMessage(), 'cannot be prepared'),
					'Wrong phase-boundary rejection');
			}
			$cold = $compiler->frontend($app);
			verify(($cold->entry->sources[$main_name]->status === change_status::added) && ($cold->entry->sources[$main_name]->ast !== $main),
				'Full frontend path did not start fresh');
			verify(array_keys($cold->scope->declarations) === array_keys($retry->scope->declarations),
				'Incremental symbols differ from clean collection');
		}
		$app = $root . '/inventories';
		mkdir($app);
		file_put_contents($app . '/module.json', '{}');
		$sources = [
			'main.phs' => '$h = new Host(); echo $h->read(); return 8;',
			'origin.phs' => 'trait Origin { public function read():int { return 1; } }',
			'host.phs' => 'class Host { use Origin; }',
			'a.phs' => 'function a():void {}',
			'b.phs' => 'function b():void {}',
		];
		foreach ($sources as $path => $content) file_put_contents($app . '/' . $path, $content);
		$first = $compiler->frontend($app);
		$old = $first->files();
		$noop = $compiler->frontend($app, $first);
		verify($noop->files() === $old && $noop->removed_sources === [], 'No-op changed source keys, order or identity');
		$key = static fn(string $path): string => $first->source_key($first->entry->sources[$path]);
		file_put_contents($app . '/origin.phs', str_replace('return 1;', 'return 27;', $sources['origin.phs']));
		unlink($app . '/b.phs');
		unlink($app . '/a.phs');
		$edited = $compiler->frontend($app, $noop);
		$current = $edited->files();
		$expected_removed = array_intersect_key($old, array_flip([$key('a.phs'), $key('b.phs')]));
		verify(array_keys($current) === array_keys(array_diff_key($old, $expected_removed)), 'Edited source keys or order changed');
		verify(array_map(static fn($unit) => $unit->ast, $edited->removed_sources) === array_values($expected_removed),
			'Removed roots lost their original order or identity');
		verify($current[$key('main.phs')] === $old[$key('main.phs')] && $current[$key('origin.phs')] !== $old[$key('origin.phs')]
			&& $current[$key('host.phs')] !== $old[$key('host.phs')] && $GLOBALS['reads'][$app . '/host.phs'] === 1,
			'Trait edit must replace the consumer root without rereading the consumer');
		foreach (['origin.phs', 'a.phs', 'b.phs'] as $path) file_put_contents($app . '/' . $path, $sources[$path]);
		$recovered = $compiler->frontend($app, $edited);
		$fresh = $compiler->frontend($app);
		verify(array_keys($recovered->files()) === array_keys($fresh->files()) && $recovered->removed_sources === [],
			'Recovered source inventory differs from fresh collection');
		foreach ($fresh->files() as $path => $file) {
			verify(array_keys($recovered->files()[$path]->declarations) === array_keys($file->declarations),
				'Recovered declarations differ from fresh collection at ' . $path);
		}

	}
	finally
	{
		$iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
			RecursiveIteratorIterator::CHILD_FIRST);
		foreach ($iterator as $file)
		{
			if ($file->isDir()) {
				rmdir($file->getPathname());
			}
			else {
				unlink($file->getPathname());
			}
		}
		rmdir($root);
	}
	echo "Incremental frontend identity reuse, key resolution, moves, duplicates, removal and failure retry passed for all flavors\n";
}
