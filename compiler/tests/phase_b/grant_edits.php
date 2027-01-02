<?php

declare(strict_types=1);
namespace scpp\compiler;

$compiler = $argv[1] . '/compiler';
require_once $compiler . '/boot.php';
Generic_Policy::select_compact(true);
Generic_Policy::select_projected_locals(true);
$vector = file_get_contents($argv[1] . '/runtime_2/collections/vector.phs');
$target = new entry_target(31);
$profile = ['bindings'=>['vector'=>'RuntimeVector'], 'requirements'=>['vector'=>[
	'operations'=>[], 'projection'=>['values'=>'items'], 'element_access'=>true, 'writable_iteration'=>true,
]]];

/** Set up the provider and consumer in one session.
 * @param array<string,mixed> $profile */
function grant_session(array $profile): compilation_session
{
	$app = new module('app', __DIR__);
	$app->entry_path = 'main.phs';
	foreach (['main.phs', 'vector.phs'] as $name) $app->sources[$name] = new source_unit($app, $name, flavor::php);
	$session = new compilation_session(['app'=>$app], $app);
	$session->type_availability->bind_source_collections($profile, true);
	return $session;
}

/** Republish a changed grant with the same provider text and consumer profile.
 * @param array<string,mixed> $profile */
function publish_grant(compilation_session $session, array $profile, string $vector, string $main): void
{
	$frontend = new Source_Frontend();
	$types = new type_availability();
	$types->bind_source_collections($profile, true);
	$owner = $session->entry->sources['vector.phs'];
	$old = $owner->ast;
	$owner->ast = $frontend->collect(new source_file('vector.phs', $vector, flavor::php), null,
		$types->with_buffer_operations(true, 'vector'));
	$changed = ['vector.phs'=>$owner->ast];
	if (!$old) {
		$changed['main.phs'] = $session->entry->entry->ast = $frontend->collect(new source_file('main.phs', $main, flavor::php),
			null, $session->type_availability);
	}
	$session->scope = Symbol_Publication::changes($changed, $old ? [$old] : [], $session->scope ?? new scope(), $session->dependency_watches);
	foreach ($old?->declaration_nodes ?? [] as $node) {
		if ($node instanceof ast_function_declaration) $node->attach_preparation_work(null);
	}
	foreach ($changed as $key => $file) {
		foreach ($file->declaration_nodes as $node) {
			if ($node instanceof ast_function_declaration) $node->attach_preparation_work($session->preparation_work, $key);
		}
	}
}

foreach ([
	'element_access'=>['$v[0]->n=1;', 'Indexed field write requires scoped element access and replacement'],
	'writable_iteration'=>['foreach ($v as &$item) {$item->n=1;}', 'Writable foreach requires'],
] as $permission => [$write, $reason]) {
	$main = 'struct Slot {public int $n;} $v vector<Slot>; ' . $write . ' return 0;';
	$resident = grant_session($profile);
	$entry = null;
	foreach ([true, true, false, true] as $edit => $grant) {
		$selected = $profile;
		$selected['requirements']['vector'][$permission] = $grant;
		$errors = [];
		foreach ([$resident, grant_session($profile)] as $session) {
			publish_grant($session, $selected, $vector, $main);
			if ($session === $resident) {
				$entry ??= $session->entry->entry->ast;
				$pending = $session->preparation_work->pending();
				if ($entry !== $session->entry->entry->ast || isset($pending['main.phs']) !== ($edit !== 1))
					throw new \RuntimeException("Wrong retained caller work at $permission edit $edit");
			}
			try {
				Incremental_Preparation::prepare($session, $target);
			} catch (diagnostic|diagnostic_group $error) {
				if ($grant || !str_contains($error->getMessage(), $reason)) throw $error;
				$errors[] = $error->getMessage();
				continue;
			}
			if (!$grant || Incremental_Preparation::prepare($session, $target)->prepared || $session->preparation_work->pending_count())
				throw new \RuntimeException("Wrong admission or idle work at $permission edit $edit");
		}
		if (!$grant && (count($errors) !== 2 || $errors[0] !== $errors[1])) throw new \RuntimeException('Different grant diagnostics');
	}
	echo "$permission withdrawal and recovery matched fresh preparation\n";
}
