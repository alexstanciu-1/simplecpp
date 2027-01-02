<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../../04_analyze/prepare/selector.php';
require_once __DIR__ . '/../../04_analyze/prepare/reflection.php';

/**
 * Prepared selection detached from the frontend. A projection selects an address in its parent's concrete layout.
 * Stage 3: preserve structural field order across applied and concrete layouts.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::REPRESENTATIONS, Responsibility::DESCRIPTORS)]
#[MigrationPending('M15')]
final class lowered_selector_field
{
	public private(set) lowered_layout $parent;
	/**
	 * Ordered layout projections, including any embedded base subobjects.
	 * @var list<array{string,int}>
	 */
	public private(set) array $path;
	public private(set) string $name;
	public private(set) string $type;
	/** @var lowered_selector_field[] */
	public private(set) array $children;
	public private(set) string $symbol;
	public private(set) bool $optional;
	public private(set) bool $boolean;
	public private(set) bool $nullable_scalar;
	public private(set) string $model;
	public private(set) string $declared_type;
	public private(set) string $selected_type;
	public private(set) int $slot /** uint32 */;

	/**
	 * Freeze the native parameter spellings and result conversion for both emitters.
	 * @param list<array{string,int}> $path
	 * @param lowered_selector_field[] $children
	 */
	public function __construct(lowered_layout $parent, array $path, string $name, string $type, array $children, string $prefix, bool $optional, string $model, string $declared_type, string $selected_type, int $slot /** uint32 */, bool $boolean,
		public private(set) ?string $native_integer, public private(set) bool $unsigned_integer, public private(set) ?string $sequence_element)
	{
		$this->parent = $parent;
		$this->path = $path;
		$this->name = $name;
		$this->model = $model;
		$this->declared_type = $declared_type;
		$this->selected_type = $selected_type;
		$this->slot = $slot;
		$this->boolean = $boolean;
		$this->nullable_scalar = lowered_layout::nullable_word_name($type);
		$this->optional = $optional;
		$this->type = $type;
		$this->children = $children;
		$this->symbol = $prefix . '_' . bin2hex($parent->name . ':' . $name);
	}
}

/**
 * Snapshot a prepared selector while its source generation and lowered record contracts are available.
 * Stage 3: preserve structural field order across applied and concrete layouts.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::REPRESENTATIONS, Responsibility::DESCRIPTORS)]
#[MigrationPending('M15')]
final class Lowered_Selector
{
	/** PROPERTIES */
	public private(set) string $catalog;
	/** @var array<string,lowered_layout> */
	public private(set) array $layouts;
	/** @var lowered_selector_field[] */
	public private(set) array $fields;
	public private(set) string $model;
	/**
	 * Public field names and required-input flags for projected readers, keyed by source model.
	 * @var array<string,array<string,bool>>
	 */
	public private(set) array $input_fields;

	/** CONSTRUCTOR */
	/**
	 * Freeze the native parameter spellings and result conversion for both emitters.
	 * @param array<string,structured_unit> $units
	 */
	public function __construct(string $path, prepared_program $program, array $units)
	{
		$this->catalog = pathinfo($path, PATHINFO_FILENAME);
		if (!preg_match('/^[A-Za-z][A-Za-z0-9_]*$/D', $this->catalog)) throw new \RuntimeException('Expected an identifier for the selector filename');
		$file = (new Source_Frontend())->parse(File_Loader::load($path, flavor::php));
		$statements = $file->main()?->body()->statements ?? [];
		$expr = count($statements) === 1 && $statements[0] instanceof ast_return_statement ? $statements[0]->value : null;
		if (!$expr instanceof ast_field_selector) throw new \RuntimeException('Expected return Type::{fields};');
		$key = $expr->root()->type_key($expr->name);
		foreach ($program->files as $unit => $schema) {
			if (!isset($schema->declarations[$key])) continue;
			$nodes = selected_fields($schema, $expr);
			$root = $units[$unit]->symbols[$key] ?? null;
			if (!$root instanceof structured_record_symbol) throw new \RuntimeException('Expected a lowered record selector root');
			$layouts = $root->layouts;
			$inputs = [];
			foreach ($nodes as $node) {
				if (!$node->type instanceof record_type_definition) continue;
				$type = $node->type;
				if (isset($inputs[$type->name])) continue;
				$inputs[$type->name] = [];
				foreach (selector_fields_in_order($type) as $name => $field) {
					if (!$field->is_private && !$field->is_protected) $inputs[$type->name][$name] = $field->required_data_input();
				}
				$identity = $type->declaration->symbol_key();
				foreach ($units as $source) {
					$record = $source->symbols[$identity] ?? null;
					if ($record instanceof structured_record_symbol) $layouts += $record->layouts;
				}
			}
			$this->input_fields = $inputs;
			$this->layouts = $layouts;
			$this->model = $nodes[0]->type->name;
			$this->fields = $this->children($nodes, 0, $root->layout);
			return;
		}
		throw new diagnostic($expr->source(), $expr->byte_start(), 'Expected a record selector root');
	}

	/** METHODS */
	/**
	 * Build the direct child projections with their paths through embedded layouts.
	 * @param list<prepared_selector_node> $nodes
	 * @return lowered_selector_field[]
	 */
	private function children(array $nodes, int $at, lowered_layout $parent): array
	{
		$fields = [];
		$model = $nodes[$at]->type;
		$slots = array_flip(array_keys(selector_fields_in_order($model)));
		foreach ($nodes[$at]->children as $name => $id) {
			$layout = $parent;
			$path = [];
			while (!isset($layout->indices[$name]) && isset($layout->fields[lowered_layout::BASE])) {
				$path[] = [lowered_layout::BASE, $layout->indices[lowered_layout::BASE]];
				$layout = $this->layouts[$layout->fields[lowered_layout::BASE]];
			}
			if (!isset($layout->indices[$name])) throw new \RuntimeException("Missing lowered selector field $parent->name::$name");
			$path[] = [$name, $layout->indices[$name]];
			$type = $layout->fields[$name];
			$fact = $nodes[$id];
			$nested = match ($type) {
				'sequence', 'shared' => $this->layouts['r_' . Lowered_Declarations::symbol($fact->type->declaration->name())],
				default => lowered_layout::nullable_word_name($type) ? null : ($this->layouts[$type] ?? null),
			};
			$leaf = $fact->payload();
			$bits = $leaf->integer_value_bits();
			$unsigned = $bits !== null && !$leaf->integer_is_signed();
			$native_integer = null;
			if ($bits !== null && ($unsigned || $bits < 63)) {
				$width = $bits + (int)!$unsigned;
				$native_integer = $unsigned ? "std::uint{$width}_t" : "std::int{$width}_t";
			}
			if ($type === 'i64' && $bits === null && $leaf->scalar_kind() !== value_kind::boolean) throw new \RuntimeException("Unsupported selector scalar $name");
			if (!$nested && !in_array($type, ['i64', 'u64', 'f64', 'string', 'nullable_string', 'vector', 'vector_string'], true) && !lowered_layout::nullable_word_name($type)) throw new \RuntimeException("Unsupported lowered selector field $parent->name::$name");
			$fields[] = new lowered_selector_field($parent, $path, $name, $type,
				$nested ? $this->children($nodes, $id, $nested) : [], 'scpp_select_' . $this->catalog, $fact->nullable(),
				$model->name, $fact->storage_type->name, $fact->type->name, $slots[$name], $fact->type->scalar_kind() === value_kind::boolean,
				$native_integer, $unsigned, $layout->sequence_elements[$name] ?? null);
		}
		return $fields;
	}

	/**
	 * Distinct projections required by the target, independent of repeated occurrences in a catalog.
	 * @return array<string,lowered_selector_field>
	 */
	public function projections(): array
	{
		$result = [];
		$pending = $this->fields;
		while ($field = array_pop($pending)) {
			$result[$field->symbol] = $field;
			array_push($pending, ...$field->children);
		}
		return $result;
	}
}
