<?php

declare(strict_types=1);
namespace scpp\compiler;

// On-demand audit. Recover names from generated declarations, then ask the compiler
// about admission under the exact SDK pin. No expressions are compiled here.
require 'compiler/boot.php';
require_once 'compiler/host/sdk.php';
require_once 'compiler/04_analyze/prepare/collection_io.php';

[$script, $root, $pin] = $argv;
$dir = Installed_Sdk::resolve(['root' => $root, 'sha256' => $pin]);
$modules = json_decode(file_get_contents("$dir/interface.json"), true, flags: JSON_THROW_ON_ERROR)['modules'];
$active = array_map(static fn($alias) => "runtime-$alias", array_keys($modules));
$available = new type_availability($active, true);
$collections = Installed_Sdk::collections($dir);
if (isset($collections['fields'])) {
	$fields = Installed_Sdk::validate_fields("$dir/runtime-fields", $collections);
	$available = $available->with_library(null, $fields->exports);
}
$available->bind_standard_collections($collections, false);
foreach ($modules as $alias => $profile) $available->bind_partial_module("runtime-$alias", $profile);

$registry = file_get_contents('compiler/generated/types/registry.php');
$grants = $records = [];
preg_match_all("~'([^']+)' => '(runtime-[a-z_]+)',~", $registry, $types, PREG_SET_ORDER);
foreach ($types as [, $key, $module]) {
	if (!in_array($module, $active, true)) continue;
	$type = type_registry::resolve($key);
	if (!$type) continue;
	$grants[$module]['types'][$key] = $available->allows_type($module, $key);
	if (!$type instanceof runtime_field_type) continue;
	$method = new \ReflectionMethod($type, 'runtime_field');
	$lines = array_slice(file($method->getFileName()), $method->getStartLine() - 1, $method->getEndLine() - $method->getStartLine() + 1);
	preg_match_all("~'([^']+)'\\s*=>~", implode('', $lines), $fields);
	foreach ($fields[1] as $name) {
		$field = $type->runtime_field($name);
		if (!$field) continue;
		$projected = isset($available->collection_fields[$key][$name]);
		$grants[$module]['fields']["$key.$name"] = $projected || $available->supplies_storage($field);
		if ($field instanceof vector_type_definition || $field instanceof hash_type_definition) {
			$grants[$module]['projections']["$key.$name"] = $projected;
		}
		if ($type instanceof runtime_handle_type) continue;
		$records[$key]['module'] = substr($module, strlen('runtime-'));
		if ($field instanceof type_int64) $records[$key]['int'] ??= $name;
		if ($field instanceof type_bool) $records[$key]['bool'] ??= $name;
		if ($field instanceof type_string) $records[$key]['string'] ??= $name;
	}
}

preg_match_all("~'([^'\\s]+)'\\s*=>~", $registry, $keys);
foreach (array_unique($keys[1]) as $key) {
	$constant = runtime_constants::integer($key);
	if ($constant && in_array($constant->required_module, $active, true)) {
		$general = str_starts_with($key, 'general:');
		$resolved = $available->runtime_constant($general ? substr($key, 8) : $key, $general ? flavor::cpp : flavor::php);
		$grants[$constant->required_module]['constants'][$key] = $resolved === $constant;
	}
	$call = runtime_functions::resolve($key);
	$module = $call->required_module ?? null;
	if (!in_array($module, $active, true)) continue;
	$granted = $available->allows_call($call);
	$grants[$module]['names'][$key] = $granted;
	if ($call instanceof regex_callback_overloads) $grants[$module]['callback_groups'][$key] = $granted;
	if ($call instanceof runtime_overloads) {
		$variants = $call->by_arity;
		foreach ($call->fixed as $arity => $binding) $variants[$arity]['fixed'] = $binding;
		foreach ($variants as $arity => $entries) {
			foreach ($entries as $tag => $binding) {
				$grants[$module]['variants']["$key/$arity/$tag"] = $available->allows_overload($binding, $arity);
			}
		}
	} elseif ($call instanceof runtime_function) {
		$grants[$module]['direct_symbols'][$call->symbol] = $granted;
	}
}
echo json_encode(compact('grants', 'records'), JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR);
