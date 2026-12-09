<?php
declare(strict_types=1);

use scpp\compiler\{Lowered_Cpp_Program, entry_target, flavor, Program_Frontend, source_file};

require dirname(__DIR__) . '/boot.php';
require dirname(__DIR__) . '/05_backend/emit_cpp/program.php';

/**
 * Emit the documented source with the active backend and verify each unit is published.
 * @param array<int,list<string>> $columns
 */
function check_row(array $columns): void
{
	[$source] = $columns;
	$lib = '';
	if ($source[0] === 'lib') {
		$main = array_search('main', $source, true);
		if ($main === false) throw new RuntimeException('Missing main source label');
		$lib = implode("\n", array_slice($source, 1, $main - 1));
		$source = array_slice($source, $main + 1);
	}
	$setup = [];
	if ($source[0] === 'Given') {
		array_shift($source);
		while ($source && str_starts_with($source[0], '    ')) $setup[] = array_shift($source);
		if (!$setup || !$source) throw new RuntimeException('Expected indented setup followed by an example');
	}
	$has_return = str_starts_with($source[0], 'return ');
	$main = implode("\n", [...$setup, ...$source, $has_return ? '' : 'return 8;']);
	$sources = ['main' => new source_file('main', $main, flavor::php)];
	if ($lib !== '') $sources['lib'] = new source_file('lib', $lib, flavor::php);

	$prepared = (new Program_Frontend())->prepare_sources('main', $sources, new entry_target(31));
	$bundle = Lowered_Cpp_Program::emit($prepared);
	foreach ($sources as $path => $_) {
		$unit = $bundle->source_units[$path] ?? null;
		if ($unit === null || !isset($bundle->files[$unit]) || trim($bundle->files[$unit]) === '') {
			throw new RuntimeException("Catalog example did not publish $path");
		}
	}
	$files = implode("\n", $bundle->files);
	if (substr_count($files, '::scpp::run_entry_with_exceptions(') !== 1) {
		throw new RuntimeException('Expected one process entry adapter');
	}
}

$path = $argv[1] ?? dirname(__DIR__) . '/docs/php_lowering_catalog.md';
$lines = file($path, FILE_IGNORE_NEW_LINES);
$section = '';
$count = 0;
foreach ($lines as $i => $line) {
	if (str_starts_with($line, '## ')) $section = substr($line, 3);
	if ($line !== '```text') continue;
	$border = $lines[$i + 1];
	$widths = explode('+', trim($border, '+'));
	if (count($widths) !== 4) throw new RuntimeException("Malformed grid at line " . ($i + 2));
	$columns = [[], [], []];
	for ($j = $i + 4; isset($lines[$j]) && $lines[$j] !== '```'; ++$j) {
		$line = $lines[$j];
		if ($line === $border) {
			try {
				check_row($columns);
			} catch (Throwable $error) {
				throw new RuntimeException("$path:" . ($j + 1) . " ($section): " . $error->getMessage(), 0, $error);
			}
			++$count;
			$columns = [[], [], []];
			continue;
		}
		$offset = 0;
		foreach ($columns as $index => $_) {
			$width = strlen($widths[$index]);
			if ($line[$offset] !== '|' || $line[$offset + $width + 1] !== '|') throw new RuntimeException('Malformed cell at line ' . ($j + 1));
			$cell = rtrim(substr($line, $offset + 2, $width - 2));
			if ($cell !== '') $columns[$index][] = $cell;
			$offset += $width + 1;
		}
	}
	if (!isset($lines[$j])) throw new RuntimeException('Unclosed catalog table');
	if ($columns !== [[], [], []]) throw new RuntimeException('Missing final row border');
}
if (!in_array(true, array_map(static fn(string $line): bool => str_starts_with($line, "All $count examples "), $lines), true) || !$count) {
	throw new RuntimeException("Catalog example count disagrees with $count parsed rows");
}
echo "Verified active IR → C++ emission for all $count catalog examples.\n";
