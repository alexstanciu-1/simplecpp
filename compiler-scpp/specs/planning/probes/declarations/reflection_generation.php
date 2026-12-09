<?php
declare(strict_types=1);

use scpp\compiler\{Incremental_Project, entry_target, Reflection_Preparation, diagnostic};

require __DIR__ . '/../../../../../compiler/boot.php';

function check(bool $ok, string $reason): void
{
	if (!$ok) throw new LogicException($reason);
}

$root = sys_get_temp_dir() . '/scpp-reflection-generation-' . bin2hex(random_bytes(6));
mkdir($root);
try {
	file_put_contents("$root/module.json", '{"entry":"main.phs","reflection":true}');
	file_put_contents("$root/main.phs", 'return 8;');
	$reg = '#[reflection.attribute(name:"orm.tag",target:"model")] data struct Tag {public string $label;}';
	file_put_contents("$root/registration.phs", $reg);
	$model = '#[orm.tag(label:"first")] data struct Model {}';
	file_put_contents("$root/model.phs", $model);
	$project = new Incremental_Project($root, "$root/out", new entry_target(31));
	$project->run();
	$old = $project->session();
	$old_model = $old->scope->resolve('class:Model');
	$old_tag = $old->scope->resolve('class:Tag');
	$old_files = [$old_model->root(), $old_tag->root()];
	$old_binding = $old_files[0]->reflection_attributes[spl_object_id($old_model)]->bindings[0];
	check($old_binding->declaration === $old_tag, 'Initial binding');

	file_put_contents("$root/registration.phs", $reg . ' // new declaration');
	file_put_contents("$root/model.phs", str_replace('first', 'second', $model));
	$project->run();
	$current = $project->session();
	$current_tag = $current->scope->resolve('class:Tag');
	$current_model = $current->scope->resolve('class:Model');
	$entry = $current_model->root()->reflection_attributes[spl_object_id($current_model)];
	check($old_model !== $current_model && $old_tag !== $current_tag, 'Distinct declarations required');
	$files = ['use/model.phs' => $current_model->root(), 'schema/registration.phs' => $current_tag->root()];
	Reflection_Preparation::bind($files);
	check(count($entry->bindings) === 1 && $entry->bindings[0]->declaration === $current_tag &&
		$entry->bindings[0]->values['label']->text === 'second', 'Stale current binding');
	check($old_files[0]->reflection_attributes[spl_object_id($old_model)]->bindings[0] === $old_binding &&
		$old_binding->values['label']->text === 'first', 'Retired file was mutated');
	try {
		Reflection_Preparation::bind(['use/model.phs' => $current_model->root()]);
		throw new LogicException('Borrowed an omitted registration');
	} catch (diagnostic $e) { check(str_contains($e->getMessage(), 'Unknown reflection attribute orm.tag'), 'Wrong missing-registration error'); }
	check($entry->bindings === [], 'Missing registration left an old binding');
	Reflection_Preparation::bind($files);
	check(count($entry->bindings) === 1 && $entry->bindings[0]->declaration === $current_tag, 'Recovery');
} finally {
	$files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
	foreach ($files as $item) $item->isDir() ? rmdir($item->getPathname()) : unlink($item->getPathname());
	rmdir($root);
}
