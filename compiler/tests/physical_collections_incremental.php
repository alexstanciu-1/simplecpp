<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/emit_cpp/program.php';
require_once __DIR__ . '/../host/compilation.php';

/** Read the published caller, including after a rejected edit. */
function collection_entry(string $directory, bool $llvm): string
{
	$path = $directory . ($llvm ? '/llvm-manifest.json' : '/manifest.json');
	$bundle = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
	return file_get_contents($directory . '/' . $bundle['sources'][$bundle['entry']]);
}

/** A nested update must keep one prepared path shared by the hit and insertion branches. */
function check_collection_edits(string $root, bool $llvm): void
{
	if (!is_dir($root)) mkdir($root, 0777, true);
	$manifest = ['entry'=>'main.phs', 'sources'=>['main.phs', 'keys.phs'], 'general_api'=>true];
	file_put_contents("$root/module.json", json_encode($manifest, JSON_THROW_ON_ERROR));
	$main = <<<'PHS'
$rows hash<hash<int,string>,string> = ["row"=>[]];
$old = ($rows[outer_key()][leaf_key()] ??= 7)--;
return $old;
PHS;
	$keys = 'function fallback():int {return 1;} function outer_key():string {return "row";} function leaf_key():string {return "x";}';
	$wrong_key = str_replace('leaf_key():string {return "x";', 'leaf_key():int {return 1;', $keys);
	$readonly = 'function deny(const hash<int,string> &$row):void { ($row[leaf_key()] ??= 7)++; }';
	$edits = [
		[$main, $keys, null],
		[$main, $wrong_key, 'Hash key requires string'],
		[$main, $keys, null],
		[$readonly . $main, $keys, 'Cannot write through read-only reference: row'],
		[str_replace('??= 7', '??= fallback()', $main), $keys, null],
		[str_replace(')--', ')++', $main), $keys, null],
		[$main, $keys, null],
	];
	$project = new Incremental_Project($root, "$root/resident", new entry_target(31), llvm: $llvm);
	$stamp = time();
	$original = $last = $caller = null;
	foreach ($edits as $index => [$source, $helpers, $expected]) {
		foreach (['main'=>$source, 'keys'=>$helpers] as $name => $text) {
			$path = "$root/$name.phs";
			if (is_file($path) && file_get_contents($path) === $text) continue;
			file_put_contents($path, $text);
			touch($path, ++$stamp);
		}
		$fresh = "$root/fresh-$index";
		$errors = [];
		foreach ([$project, new Incremental_Project($root, $fresh, new entry_target(31), llvm: $llvm)] as $build) {
			try {
				$build->run();
			}
			catch (diagnostic|diagnostic_group $error) {
				if ($expected === null || !str_contains($error->getMessage(), $expected)) throw $error;
				$errors[] = $error->getMessage();
				continue;
			}
			if ($expected !== null) throw new \RuntimeException("Accepted invalid edit at $root revision $index");
			$file = $build->session()->entry->sources['main.phs']->ast;
			$update = $file->main()->body()->statements[1]->initializer->update;
			$write = $update->coalescing_write;
			if ($write === null || $write->target !== $update->target || $write->prepared_root !== $update->target->receiver->receiver) {
				throw new \RuntimeException("Lost checked destination at $root revision $index");
			}
			if ($build === $project && $index <= 2) {
				$caller ??= $file;
				if ($caller !== $file) throw new \RuntimeException('Key edit reparsed the unchanged caller');
			}
		}
		$entry = collection_entry("$root/resident", $llvm);
		if ($errors) {
			if ($errors[0] !== $errors[1] || $last !== $entry) throw new \RuntimeException('Failure changed output or diagnostics');
			continue;
		}
		if ($entry !== collection_entry($fresh, $llvm)) throw new \RuntimeException("Stale caller at $root revision $index");
		$prefix = $llvm ? 'invoke void @fn_' : '= fn_';
		$outer = $prefix . 'outer_key(';
		$leaf = $prefix . 'leaf_key(';
		if (substr_count($entry, $outer) !== 1 || substr_count($entry, $leaf) !== 1 || strpos($entry, $outer) > strpos($entry, $leaf)) {
			throw new \RuntimeException('Expected exactly one outer key followed by one leaf key');
		}
		$fallbacks = substr_count($entry, ($llvm ? 'invoke i64 @fn_' : $prefix) . 'fallback(');
		if ($fallbacks !== (int)str_contains($source, '??= fallback()')) throw new \RuntimeException('Incorrect fallback call count');
		$original ??= $entry;
		if (($source === $main) !== ($entry === $original)) throw new \RuntimeException('Incorrect postfix update after edit');
		$last = $entry;
		$noop = $project->run();
		if ($noop['preparation']['prepared'] || $noop['emitted_sources']) throw new \RuntimeException('No-op repeated collection preparation');
	}
}

check_collection_edits("$argv[1]/cpp", false);
check_collection_edits("$argv[1]/llvm", true);
echo "Incremental indexed updates passed\n";
