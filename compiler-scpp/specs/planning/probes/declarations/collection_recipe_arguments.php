<?php
declare(strict_types=1);

namespace scpp\compiler;

require 'compiler/boot.php';

function check(bool $ok, string $reason): void
{
	if (!$ok) throw new \LogicException($reason);
}

/** Keep the actual descriptors requested from this publication, in recipe order. */
function collections(record_type_definition $record): array
{
	$owner = $record->required;
	$vector = $owner->collection_type('vector', null);
	$hash = $owner->keyed_collection_type('hash', $vector);
	check($vector === $owner->collection_type('vector', null) && $hash === $owner->keyed_collection_type('hash', $vector), 'Canonical cache miss');
	return [$vector, $hash, new weak_hash_type($record, type_string::instance()), new weak_key_map_type($owner, $vector)];
}

function headers(array $types, record_type_definition $record): array
{
	[$vector, $hash, $weak, $map] = $types;
	$owner = $record->required;
	$expected = [['e' => $owner], ['k' => $owner, 'v' => $vector], ['k' => type_string::instance(), 'v' => $record->weak],
		['key' => $owner, 'observer' => $record->weak, 'value' => $vector]];
	$publisher = new Cpp_Concrete_Collections('App', true);
	foreach ($types as $i => $type) {
		check($type->concrete_types() === $expected[$i], 'Recipe argument order or identity for ' . $type->name);
		$publisher->request($type);
	}
	$files = $publisher->files();
	foreach ($types as $type) check(isset($files['units/' . Cpp_Identifier::artifact_key($type->cpp_type()) . '.hpp']), 'Missing collection header');
	return $files;
}

$dir = sys_get_temp_dir() . '/scpp-collection-recipes-' . bin2hex(random_bytes(6));
mkdir($dir);
try {
	file_put_contents("$dir/module.json", '{}');
	file_put_contents("$dir/main.phs", 'return 8;');
	$file = "$dir/item.phs";
	file_put_contents($file, 'class Item {public int $old=0;}');
	$compiler = new Project_Compiler();
	$session = $compiler->frontend($dir);
	Incremental_Preparation::prepare($session, new entry_target(31));
	$old = $session->scope->resolve('class:Item')->definition;
	$previous = collections($old);
	$before = headers($previous, $old);
	file_put_contents($file, 'class Item {public int $replacement=0;}');
	clearstatcache(true, $file);
	$session = $compiler->frontend($dir, $session);
	Incremental_Preparation::prepare($session, new entry_target(31));
	$current = $session->scope->resolve('class:Item')->definition;
	check($old !== $current && $old->name === $current->name, 'Missing same-name replacement');
	$next = collections($current);
	foreach ($next as $i => $type) check($type !== $previous[$i], 'Reused a retired collection');
	check(headers($previous, $old) === $before && headers($next, $current) === $before, 'Unstable generated headers');

} finally {
	$entries = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
	foreach ($entries as $entry) $entry->isDir() ? rmdir($entry->getPathname()) : unlink($entry->getPathname());
	rmdir($dir);
}
