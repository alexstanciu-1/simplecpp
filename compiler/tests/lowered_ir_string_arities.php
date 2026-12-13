<?php

declare(strict_types=1);

use scpp\compiler\{Module_Loader, Program_Frontend, ast_call_expression, ast_node, entry_target, flavor};

require_once __DIR__ . '/../boot.php';

/**
 * Collect resolved calls from the fixture, following only syntax children owned by this node.
 * @param array<string,array> $calls
 */
function record_core_calls(ast_node $node, flavor $syntax, array &$calls): void
{
	if ($node instanceof ast_call_expression && ($binding = $node->runtime_binding()) !== null
		&& ($syntax === flavor::php ? $node->receiver === null : $node->receiver !== null)) {
		$calls[$syntax->name][$binding->name()][count($node->runtime_operands($binding))] = true;
		if ($syntax === flavor::php) {
			$calls['php_names'][$node->name] = true;
			if ($node->name === 'http_build_query') {
				$native = $binding->parameters[0]->cpp_type();
				$calls['query'][$native][count($node->arguments)] = true;
			}
		}
	}
	foreach (get_object_vars($node) as $field) {
		foreach (is_array($field) ? $field : [$field] as $child) {
			if ($child instanceof ast_node && $child->parent === $node) record_core_calls($child, $syntax, $calls);
		}
	}
}

$program = (new Program_Frontend())->prepare((new Module_Loader())->load($argv[1]), new entry_target(31));
$calls = [];
foreach ($program->files as $file) {
	$syntax = $file->source()->flavor;
	if ($file->main() !== null) record_core_calls($file->main()->body(), $syntax, $calls);
	$file->visit_implementations(static function ($fn) use ($syntax, &$calls): void {
		record_core_calls($fn->body(), $syntax, $calls);
	});
}
$publication = json_decode(file_get_contents(__DIR__ . '/../../runtime/generated/prepared.json'), true, flags: JSON_THROW_ON_ERROR);
foreach ($publication['string_functions'] as $name => $entry) {
	foreach (['php', 'cpp', 'js'] as $syntax) {
		if ($syntax === 'php' ? (isset($entry['adapters']) && !isset($entry['adapters']['php'])) : !isset($entry['members'][$syntax])) continue;
		$adapter = $entry['adapters'][$syntax] ?? [];
		$total = count($adapter['parameters'] ?? $entry['parameters']);
		$required = $adapter['required_parameters'] ?? $entry['required_parameters'] ?? $total;
		for ($n = $required; $n <= $total; ++$n) {
			if (!isset($calls[$syntax][$name][$n])) throw new RuntimeException("Missing prepared $syntax $name at arity $n");
		}
	}
}

foreach ($publication['cli_helpers'] as $entry) {
	foreach ($entry['keys'] as $key) {
		[, , $name] = explode(':', $key);
		if (!isset($calls['php_names'][$name])) throw new RuntimeException("Missing CLI binding $key");
	}
}
foreach ($publication['query_builder']['inputs'] as $type => $_) {
	for ($arity = 1; $arity <= 4; ++$arity) {
		if (!isset($calls['query']["scpp::$type"][$arity])) throw new RuntimeException("Missing $type query input at arity $arity");
	}
}

foreach ($publication['mixed_predicates'] as $name => $kind) {
	if (!isset($calls['php_names'][$name])) throw new RuntimeException("Missing boxed kind predicate $name");
}

foreach ($publication['text_builders'] as $type => $builder) {
	foreach (array_keys($builder['operations']) as $operation) {
		$name = $type . '_' . $operation;
		if (!isset($calls['php_names'][$name])) throw new RuntimeException("Missing text builder binding $name");
	}
}

foreach ($publication['collection_transforms'] as $name) {
	if (!isset($calls['php_names'][$name])) throw new RuntimeException("Missing collection helper $name");
}
