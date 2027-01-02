<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * A selected schema field or root, with child indices in its own node list.
 * Stage 3. Keep schema selections independent of the physical writer chosen for each field.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::TYPES, Responsibility::OPERATIONS)]
#[MigrationPending('M15')]
final class prepared_selector_node
{
	/** PROPERTIES */
	public private(set) type_definition $type;
	public private(set) ?type_definition $storage_type;
	public private(set) ?ast_instance_field $field;
	public private(set) ?shared_record_type_definition $shared_handle;
	public private(set) ?int $offset /** uint32 */;
	public private(set) string $path;
	/** @var array<string,int> */
	public array $children /** array<string,uint32> */ = [];
	public bool $explicit = false;

	/** CONSTRUCTOR */
	/** Retain the schema and source anchor; each node starts with an empty child index. */
	public function __construct(type_definition $type, ?type_definition $storage_type = null,
		?ast_instance_field $field = null, ?shared_record_type_definition $shared_handle = null, ?int $offset /** uint32 */ = null,
		string $path = '')
	{
		$this->type = $type;
		$this->storage_type = $storage_type;
		$this->field = $field;
		$this->shared_handle = $shared_handle;
		$this->offset = $offset;
		$this->path = $path;
	}

	/** METHODS */
	/** A selected record may be absent through its relationship, a scalar through its inline wrapper. */
	public function nullable(): bool
	{
		return $this->shared_handle !== null ? Resolved_Value::allows_absence($this->shared_handle)
			: value_projection::resolve($this->type) === value_projection::nullable;
	}

	/** Selection has already projected a shared relationship to its record declaration. */
	public function payload(): type_definition
	{
		return value_projection::resolve($this->type) === value_projection::nullable ? $this->type->operand_payload() : $this->type;
	}
}

/**
 * Bind a selector to a prepared record schema. Occurrences sharing a prefix point to one output node.
 * Projected vectors are opt-in for internal preparation. The native catalog still requires native sequence storage.
 * Stage 3. Share prefix resolution across ordinary and substituted record schemas.
 * @return list<prepared_selector_node>
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::TYPES, Responsibility::OPERATIONS)]
#[MigrationPending('M15')]
#[Action('selected_fields')]
#[Consumes(Contract::SOURCE)]
#[Produces(Contract::SEMANTIC_FACTS)]
function selected_fields(ast_file_node $schema, ast_field_selector $selector, bool $projected_vectors = false): array /** list<prepared_selector_node> */
{
	$record = $schema->declarations[$selector->root()->type_key($selector->name)] ?? null;
	if (!($record instanceof ast_record_declaration)) {
		throw new diagnostic($selector->source(), $selector->byte_start(), 'Expected a record selector root');
	}
	$nodes = [new prepared_selector_node($record->definition)];
	$owners = [-1 => 0];
	foreach ($selector->fields as $i => $occurrence) {
		$parent = $owners[$occurrence->parent];
		$name = $selector->root()->tokens->text_at($occurrence->token);
		$offset = $selector->root()->byte_at($occurrence->token);
		if ($name === '*' || $name === '**') {
			selector_expand($nodes, $parent, $selector, $offset, $name === '**', [], $projected_vectors);
			continue;
		}
		$id = $owners[$i] = selector_child($nodes, $parent, $name, $selector, $offset, $projected_vectors);
		if ($occurrence->explicit) $nodes[$id]->explicit = true;
	}
	foreach (array_slice($nodes, 1) as $node) {
		$type = $node->type;
		if ($type instanceof record_type_definition && !$node->explicit) continue;
		$leaf = $node->payload();
		if ($node->children === [] && ($leaf->scalar_kind() !== null || in_array($leaf->structural_encoding(),
			[encoding_shape::signed_integer, encoding_shape::unsigned_integer], true))) continue;
		throw new diagnostic($selector->source(), $node->offset, 'Select explicit fields of a record or a supported scalar leaf');
	}
	$ordered = [];
	canonical_subtree($nodes, 0, '', $ordered);
	return $ordered;
}

/**
 * Resolve an element through either the native sequence or the field's verified vector provider.
 * Stage 3. Resolve the element type once before lowering selects a sequence provider.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::TYPES, Responsibility::CAPABILITIES)]
#[MigrationPending('M15')]
#[Action('selector_sequence_element')]
#[Consumes(Contract::SOURCE)]
#[Produces(Contract::SEMANTIC_TYPE)]
function selector_sequence_element(ast_instance_field $field, bool $projected_vectors): ?type_definition
{
	$storage = $field->type_def();
	if ($storage instanceof native_sequence_reader_type) return $storage->collection_element();
	if (!$projected_vectors || !Collection_Roles::standard($storage, Generic_Capabilities::POSITIONAL)) return null;
	return Preparation::structural_collection($storage, $field)?->element;
}

/**
 * Resolve an occurrence once, whether it came from a wildcard or a named path.
 * Stage 3. Keep the same field identity and source offset for explicit and wildcard selections.
 * @param list<prepared_selector_node> $nodes
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::DECLARATIONS, Responsibility::DIAGNOSTICS)]
#[MigrationPending('M15')]
#[Action('selector_child')]
#[Consumes(Contract::SOURCE)]
#[Produces(Contract::SEMANTIC_FACTS)]
function selector_child(array &$nodes /** list<prepared_selector_node> */, int $parent, string $name, ast_field_selector $selector, int $offset, bool $projected_vectors): int
{
	if (isset($nodes[$parent]->children[$name])) return $nodes[$parent]->children[$name];
	$owner = $nodes[$parent]->type;
	$field = $owner instanceof record_type_definition ? $owner->field($name) : null;
	if (!$field || $field->is_private || $field->is_protected) {
		throw new diagnostic($selector->source(), $offset, "No selectable public field $name on {$owner->name}");
	}
	$storage = $field->type_def();
	$type = selector_sequence_element($field, $projected_vectors) ?? $storage;
	$handle = $type instanceof shared_record_type_definition ? $type : null;
	$id = count($nodes);
	$nodes[$parent]->children[$name] = $id;
	$nodes[] = new prepared_selector_node($handle?->payload ?? $type, $storage, $field, $handle, $offset);
	return $id;
}

/**
 * Expand during preparation; an empty record subtree represents its object boundary.
 * Stage 3. Reuse recursion guards for concrete and substituted record expansion.
 * @param list<prepared_selector_node> $nodes
 * @param array<string,bool> $active
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::OPERATIONS, Responsibility::DIAGNOSTICS)]
#[MigrationPending('M15')]
#[Action('selector_expand')]
#[Consumes(Contract::SOURCE)]
#[Produces(Contract::SEMANTIC_FACTS)]
function selector_expand(array &$nodes /** list<prepared_selector_node> */, int $parent, ast_field_selector $selector, int $offset, bool $recursive, array $active /** array<string,bool> */, bool $projected_vectors): void
{
	$model = $nodes[$parent]->type;
	if (!$model instanceof record_type_definition || !$model->declaration->is_data) {
		throw new diagnostic($selector->source(), $offset, 'Selector wildcard requires a data record');
	}
	if (isset($active[$model->name])) throw new diagnostic($selector->source(), $offset, 'Recursive selector requires a finite strong relationship path');
	$active[$model->name] = true;
	foreach (selector_fields_in_order($model) as $name => $field) {
		if ($field->is_private || $field->is_protected) continue;
		$type = $field->type_def();
		if (($element = selector_sequence_element($field, $projected_vectors)) !== null) {
			if (!$recursive) continue;
			$type = $element;
		}
		if (Resolved_Value::storage_mode($type) === value_storage_mode::weak) continue;
		$id = selector_child($nodes, $parent, $name, $selector, $offset, $projected_vectors);
		if ($recursive && $nodes[$id]->type instanceof record_type_definition) {
			selector_expand($nodes, $id, $selector, $offset, true, $active, $projected_vectors);
		}
	}
}

/**
 * Number unique paths in declaration order, independent of selector spelling.
 * Stage 3. Preserve declaration order when ordinary and generic selectors share a schema.
 * @param list<prepared_selector_node> $nodes
 * @param list<prepared_selector_node> $ordered
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::OPERATIONS)]
#[MigrationPending('M15')]
#[Action('canonical_subtree')]
#[Consumes(Contract::SOURCE)]
#[Produces(Contract::SEMANTIC_FACTS)]
function canonical_subtree(array $nodes /** list<prepared_selector_node> */, int $id, string $path, array &$ordered /** list<prepared_selector_node> */): int
{
	$index = count($ordered);
	$node = $nodes[$id];
	$canonical = new prepared_selector_node($node->type, $node->storage_type, $node->field, $node->shared_handle, $node->offset, $path);
	$canonical->explicit = $node->explicit;
	$ordered[] = $canonical;
	if ($node->children) {
		foreach (selector_fields_in_order($node->type) as $name => $field) {
			if (!isset($node->children[$name])) continue;
			$canonical->children[$name] = canonical_subtree($nodes, $node->children[$name], ltrim("$path.$name", '.'), $ordered);
		}
	}
	return $index;
}
