<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Bind a selector to a prepared record schema. Occurrences sharing a prefix point to one output node.
 * @return array<int,array<string,mixed>>
 */
function selected_fields(ast_file_node $schema, ast_field_selector $selector): array
{
	$record = $schema->declarations[$selector->root()->type_key($selector->name)] ?? null;
	if (!($record instanceof ast_record_declaration)) {
		throw new diagnostic($selector->source(), $selector->byte_start(), 'Expected a record selector root');
	}
	$nodes = [['type' => $record->definition, 'children' => [], 'explicit' => false]];
	$owners = [-1 => 0];
	foreach ($selector->fields as $i => [$token, $parent, $explicit]) {
		$parent = $owners[$parent];
		$name = $selector->root()->tokens->text_at($token);
		$offset = $selector->root()->byte_at($token);
		if ($name === '*' || $name === '**') {
			selector_expand($nodes, $parent, $selector, $offset, $name === '**', []);
			continue;
		}
		$id = $owners[$i] = selector_child($nodes, $parent, $name, $selector, $offset);
		if ($explicit) $nodes[$id]['explicit'] = true;
	}
	foreach (array_slice($nodes, 1) as $node) {
		$type = $node['type'];
		if ($type instanceof record_type_definition && !$node['explicit']) continue;
		$leaf = $type instanceof carrier_type_definition && $type->family === 'nullable' ? $type->payload_type : $type;
		if ($node['children'] === [] && ($leaf->scalar_kind() !== null || in_array($leaf->structural_encoding(),
			[encoding_shape::signed_integer, encoding_shape::unsigned_integer], true))) continue;
		throw new diagnostic($selector->source(), $node['offset'], 'Select explicit fields of a record or a supported scalar leaf');
	}
	$ordered = [];
	canonical_subtree($nodes, 0, '', $ordered);
	return $ordered;
}

/** Resolve an occurrence once, whether it came from a wildcard or a named path.
 * @param array<int,array<string,mixed>> $nodes
 */
function selector_child(array &$nodes, int $parent, string $name, ast_field_selector $selector, int $offset): int
{
	if (isset($nodes[$parent]['children'][$name])) return $nodes[$parent]['children'][$name];
	$owner = $nodes[$parent]['type'];
	$field = $owner instanceof record_type_definition ? $owner->field($name) : null;
	if (!$field || $field->is_private || $field->is_protected) {
		throw new diagnostic($selector->source(), $offset, "No selectable public field $name on {$owner->name}");
	}
	$storage = $field->type_def();
	$type = $storage instanceof native_sequence_type ? $storage->write_type() : $storage;
	$handle = $type instanceof shared_record_type_definition ? $type : null;
	$id = count($nodes);
	$nodes[$parent]['children'][$name] = $id;
	$nodes[] = ['type' => $handle?->payload ?? $type, 'storage' => $storage, 'field' => $field,
		'handle' => $handle, 'offset' => $offset, 'children' => [], 'explicit' => false];
	return $id;
}

/** Expand during preparation; an empty record subtree represents its object boundary.
 * @param array<int,array<string,mixed>> $nodes
 * @param array<string,bool> $active
 */
function selector_expand(array &$nodes, int $parent, ast_field_selector $selector, int $offset, bool $recursive, array $active): void
{
	$model = $nodes[$parent]['type'];
	if (!$model instanceof record_type_definition || !$model->declaration->is_data) {
		throw new diagnostic($selector->source(), $offset, 'Selector wildcard requires a data record');
	}
	if (isset($active[$model->name])) throw new diagnostic($selector->source(), $offset, 'Recursive selector requires a finite strong relationship path');
	$active[$model->name] = true;
	foreach (selector_fields_in_order($model) as $name => $field) {
		if ($field->is_private || $field->is_protected) continue;
		$type = $field->type_def();
		if ($type instanceof native_sequence_type) {
			if (!$recursive) continue;
			$type = $type->write_type();
		}
		if ($type instanceof weak_record_type_definition) continue;
		$id = selector_child($nodes, $parent, $name, $selector, $offset);
		if ($recursive && $nodes[$id]['type'] instanceof record_type_definition) {
			selector_expand($nodes, $id, $selector, $offset, true, $active);
		}
	}
}

/** Number unique paths in declaration order, independent of selector spelling.
 * @param array<int,array<string,mixed>> $nodes
 * @param array<int,array<string,mixed>> $ordered
 */
function canonical_subtree(array &$nodes, int $id, string $path, array &$ordered): int
{
	$index = count($ordered);
	$node = $nodes[$id];
	$ordered[] = ['path' => $path, 'children' => []] + $node;
	if ($node['children']) {
		foreach (selector_fields_in_order($node['type']) as $name => $field) {
			if (!isset($node['children'][$name])) continue;
			$ordered[$index]['children'][$name] = canonical_subtree($nodes, $node['children'][$name], ltrim("$path.$name", '.'), $ordered);
		}
	}
	return $index;
}
