<?php

declare(strict_types=1);

namespace scpp\compiler
{
	/**
	 * Count directory reads at the PHP filesystem boundary, without production instrumentation.
	 *
	 * @return string[]|false
	 */
	function scandir(string $directory): array|false /** list<string> */
	{
		$GLOBALS['directory_reads'][$directory] = ($GLOBALS['directory_reads'][$directory] ?? 0) + 1;
		return \scandir($directory);
	}

	/** Exercise an unresolved directory path independently of the test runner's filesystem permissions. */
	function realpath(string $path): string|false
	{
		return $path === ($GLOBALS['unresolved_path'] ?? null) ? false : \realpath($path);
	}

	/** Count reads of the bundle manifest across baseline, reuse and publication. @param resource $handle */
	function stream_get_contents($handle): string|false
	{
		$path = stream_get_meta_data($handle)['uri'];
		$GLOBALS['file_reads'][$path] = ($GLOBALS['file_reads'][$path] ?? 0) + 1;
		return \stream_get_contents($handle);
	}
}

namespace
{
	require_once __DIR__ . '/../boot.php';
	use scpp\compiler\{Program_Loader, Project_Changes, Cpp_Bundle, cpp_program_output, flavor};

	function verify(bool $ok, string $message): void
	{
		if (!$ok) {
			throw new RuntimeException($message);
		}
	}

	$root = sys_get_temp_dir() . '/scpp-plumbing-' . bin2hex(random_bytes(8));
	mkdir($root);
	try
	{
		file_put_contents($root . '/main.cpp', 'return 8;');
		file_put_contents($root . '/helper.cpp', '// helper');
		file_put_contents($root . '/shared.hpp', '// header');
		file_put_contents($root . '/facts.json', '{}');
		$session = Program_Loader::modules([
				'app' => ['root' => $root, 'entry' => 'main.cpp', 'sources' => ['main.cpp' => flavor::cpp,
						'helper.cpp' => flavor::cpp], 'dependencies' => ['lib']],
				'lib' => ['root' => $root, 'sources' => [], 'dependencies' => []],
			], 'app');
		mkdir($root . '/nested');
		file_put_contents($root . '/nested/input.hpp', '// tracked input');
		$GLOBALS['unresolved_path'] = $root . '/nested';
		verify(realpath($root . '/out') === false, 'Expected absent output on first capture');
		$state = Project_Changes::capture($session, $root . '/facts.json', $root . '/out');
		verify(isset($state->other_inputs[$root . '/nested/input.hpp']), 'Unresolved input mistaken for absent output');
		unset($GLOBALS['unresolved_path']);
		verify($GLOBALS['directory_reads'][$root] === 1, 'Shared root scanned more than once');
		verify((!isset($state->other_inputs[$root . '/main.cpp']))
			&& (!isset($state->other_inputs[$root . '/helper.cpp'])),
			'Source metadata duplicated in other inputs');
		verify(isset($state->other_inputs[$root . '/shared.hpp']), 'Shared header tracking lost');
		verify($state->modules['app']->sources['main.cpp']->stat->size === 9, 'Source record incomplete');
		verify(Project_Changes::valid(json_decode(json_encode(\scpp\compiler\bundle_field_writer::record($state)), true)),
			'Saved state does not round trip');
		verify(!Project_Changes::valid(['version' => 2]), 'Old schema accepted');
		$output = new cpp_program_output('app/main.cpp', ['app/main.cpp' => 'entry.cpp'], ['entry.cpp' => '// generated']);
		$missing = Cpp_Bundle::snapshot($root . '/out');
		verify($missing->manifest->format === null && $missing->manifest->translation_units === []
			&& Cpp_Bundle::baseline($missing->manifest) === null && !is_dir($root . '/out'), 'Missing manifest acquired an inventory');
		Cpp_Bundle::write($root . '/out', $output, [], $state, $missing);
		$manifest = $root . '/out/manifest.json';
		$previous = Cpp_Bundle::with_reader($root . '/out',
			static fn(bool $present) => Cpp_Bundle::snapshot($root . '/out'));
		verify(\scpp\compiler\bundle_field_writer::record(Cpp_Bundle::baseline($previous->manifest)) === \scpp\compiler\bundle_field_writer::record($state), 'Baseline changed');
		verify(Cpp_Bundle::reuse($root . '/out', $state, $previous->manifest) !== null, 'Unchanged bundle not reusable');
		$valid_before_replacement = file_get_contents($manifest);
		Cpp_Bundle::write($root . '/out', $output, [], $state, $previous);
		verify($GLOBALS['file_reads'][$manifest] === 1, 'Manifest reread during reuse or publication');
		verify(file_get_contents($manifest) === $valid_before_replacement, 'Pinned replacement fixture changed contents');
		try {
			Cpp_Bundle::write($root . '/out', $output, [], $state, $previous);
			throw new \LogicException('Stale snapshot accepted after manifest replacement');
		}
		catch (\RuntimeException $error) {
			verify(str_contains($error->getMessage(), 'Program bundle changed'), $error->getMessage());
		}
		verify($GLOBALS['file_reads'][$manifest] === 1, 'Stale snapshot check reread the manifest');
		verify(\scpp\compiler\bundle_field_writer::record(Project_Changes::capture($session, $root . '/facts.json', $root . '/out')) === \scpp\compiler\bundle_field_writer::record($state),
			'Output affected inputs');
		verify($GLOBALS['directory_reads'][$root] === 2, 'Final capture reused stale scan state');
		file_put_contents($root . '/shared.hpp', '// changed header');
		verify(\scpp\compiler\bundle_field_writer::record(Project_Changes::capture($session, $root . '/facts.json', $root . '/out')) !== \scpp\compiler\bundle_field_writer::record($state),
			'Shared header change missed');
		// Content expectations accept the same decoded values after replacement. Exercise the legacy array entry point too.
		Cpp_Bundle::write($root . '/out', $output, [], $state, $previous->manifest);
		Cpp_Bundle::write($root . '/out', $output, [], $state, $previous->manifest->document);
		try {
			Cpp_Bundle::write($root . '/out', $output, [], $state, []);
			throw new \LogicException('An explicitly empty prior manifest was treated as absent');
		} catch (\RuntimeException $error) {
			verify(str_contains($error->getMessage(), 'Program bundle changed'), $error->getMessage());
		}

		$valid = file_get_contents($manifest);
		$wire = json_decode($valid, true, flags: JSON_THROW_ON_ERROR);
		foreach (['lowering', 'metadata', 'artifacts'] as $field) {
			$stale = $wire;
			$stale['build'][$field] = 'obsolete';
			file_put_contents($manifest, json_encode($stale, JSON_THROW_ON_ERROR));
			$contents = Cpp_Bundle::read($root . '/out');
			verify($contents->translation_units === ['entry.cpp'] && Cpp_Bundle::reuse($root . '/out', $state, $contents) === null,
				"Stale $field must preserve the retirement inventory and prevent reuse");
		}
		Cpp_Bundle::write($root . '/out', $output, [], $state, $contents);
		verify(Cpp_Bundle::reuse($root . '/out', $state, Cpp_Bundle::read($root . '/out')) !== null, 'Stale metadata prevented recovery');

		$pinned = Cpp_Bundle::snapshot($root . '/out');
		rename($manifest, $manifest . '.saved');
		symlink($manifest . '.saved', $manifest);
		try {
			Cpp_Bundle::confirm_inputs($root . '/out', $pinned, $state);
			throw new LogicException('Symlink to pinned inode accepted');
		} catch (RuntimeException $error) {
			verify(is_link($manifest) && str_contains($error->getMessage(), 'changed during confirmation'), $error->getMessage());
		} finally {
			unlink($manifest);
			rename($manifest . '.saved', $manifest);
		}

		foreach (['scpp-cpp-program-v1', 'scpp-cpp-program-v2'] as $legacy) {
			file_put_contents($manifest, json_encode(['format' => $legacy, 'translation_units' => ['entry.cpp']]));
			$contents = Cpp_Bundle::read($root . '/out');
			verify($contents->translation_units === ['entry.cpp'] && $contents->headers === [] &&
				Cpp_Bundle::reuse($root . '/out', $state, $contents) === null, 'Legacy inventory lost');
		}
		foreach (['{}', '{"format":"scpp-cpp-program-v3","translation_units":["../outside.cpp"]}',
			'{"format":"scpp-cpp-program-v1","translation_units":["units/human.cpp"]}',
			'{"format":"scpp-cpp-program-v3","translation_units":[],"headers":["entry.cpp"]}'] as $unsafe) {
			file_put_contents($manifest, $unsafe);
			try {
				Cpp_Bundle::write($root . '/out', $output, [], $state);
				throw new LogicException('Invalid manifest authorized publication');
			} catch (RuntimeException $error) {
				verify(file_get_contents($manifest) === $unsafe && file_get_contents($root . '/out/entry.cpp') === '// generated',
					'Rejected inventory modified the bundle');
			}
		}
		file_put_contents($manifest, $valid);

		file_put_contents($root . '/module.json', '{"name":"app"}');
		file_put_contents($root . '/nested/item.cpp', '// discovered source');
		$GLOBALS['unresolved_path'] = $root . '/nested';
		$loader = new \scpp\compiler\Module_Loader();
		$missing = $loader->load($root, $root . '/no-output-yet');
		verify(!isset($missing->entry->sources['nested/item.cpp']), 'Two unresolved directory paths must still compare equal');
		$known = $loader->load($root, $root . '/out');
		verify(isset($known->entry->sources['nested/item.cpp']), 'An unresolved input is distinct from a resolved output');
		unset($GLOBALS['unresolved_path']);
	}
	finally
	{
		if (is_dir($root . '/out')) {
			foreach (new \FilesystemIterator($root . '/out', \FilesystemIterator::SKIP_DOTS) as $path) {
				unlink($path->getPathname());
			}
			rmdir($root . '/out');
		}
		if (is_file($root . '/nested/item.cpp')) unlink($root . '/nested/item.cpp');
		unlink($root . '/nested/input.hpp');
		rmdir($root . '/nested');
		foreach (glob($root . '/*') as $path) {
			unlink($path);
		}
		rmdir($root);
	}
	echo "Single manifest read, normalized source state and per-check root scans passed\n";
}
