<?php

declare(strict_types=1);

require_once __DIR__ . '/../../../boot.php';

use scpp\compiler\{diagnostic, diagnostic_group, entry_target, Incremental_Project};

/** Compare adapter publication as well as the dependent source units.
 * @return array<string,string>
 */
function field_outputs(string $directory): array
{
	$files = [];
	foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS)) as $file) {
		if (!in_array($file->getExtension(), ['ll', 'cpp', 'hpp'], true)) continue;
		$files[substr($file->getPathname(), strlen($directory))] = file_get_contents($file->getPathname());
	}
	ksort($files);
	return $files;
}

foreach (['cpp', 'llvm'] as $backend) {
	$root = $argv[1] . '/' . $backend . '-edits';
	mkdir($root);
	file_put_contents($root . '/module.json', '{"entry":"main.phs","sources":["main.phs","type.phs"],"dependencies":{"runtime":{"modules":["json"]}}}');
	file_put_contents($root . '/main.phs', 'struct Pair { public Holder $left; public Holder $right; } function check():int { $x Holder; $y = $x; $z Pair; return 1; } return check();');
	$create = fn(string $name) => new Incremental_Project($root, "$root/$name", new entry_target(31), llvm: $backend === 'llvm');
	$project = $create('resident');
	$stamp = time();
	$previous = [];
	foreach (['json_pull_reader', 'json_document', '', 'json_pull_reader', 'json_pull_reader', 'json_pull_reader',
		'text_builder', 'string_parts_builder', 'Exception', '?Exception', '', 'text_builder'] as $i => $type) {
		$drop = $i === 4 ? 'public function __destruct() { echo "D"; }' : '';
		file_put_contents($root . '/type.phs', $type === '' ? '' : 'struct Holder { public ' . $type . ' $item; ' . $drop . ' }');
		touch($root . '/type.phs', ++$stamp);
		foreach ([$project, $create("fresh$i")] as $build) {
			try {
				$build->run();
				if ($type === '') throw new RuntimeException('Removed holder accepted');
			} catch (diagnostic|diagnostic_group $error) {
				if ($type !== '' || !str_contains($error->getMessage(), 'Holder')) throw $error;
			}
		}
		$current = field_outputs("$root/resident");
		$expected = $type === '' ? $previous : field_outputs("$root/fresh$i");
		if (!$current || $current !== $expected) throw new RuntimeException("Stale $backend field output on edit $i");
		if ($type !== '' && $project->run()['preparation']['prepared']) throw new RuntimeException('Reprepared unchanged fields');
		$previous = $current;
	}
}
