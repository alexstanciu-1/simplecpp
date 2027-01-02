<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * An authored attribute awaiting the module registration pass.
 * Stage 3. Resolve attribute registrations against published types before checking uses.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::TYPES)]
#[Responsibilities(Responsibility::DECLARATIONS, Responsibility::DIAGNOSTICS)]
#[MigrationPending('M02')]
final class pending_attribute_use
{
	public private(set) ast_file_node $file;
	public private(set) declaration_attribute_entry $entry;
	public private(set) string $name;
	public private(set) reflection_attribute_use $attribute_use;

	public function __construct(ast_file_node $file, declaration_attribute_entry $entry, string $name, reflection_attribute_use $use)
	{
		$this->file = $file;
		$this->entry = $entry;
		$this->name = $name;
		$this->attribute_use = $use;
	}
}

/**
 * Validated attribute target and named field types from the registering record.
 * Stage 3. Resolve attribute registrations against published types before checking uses.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::TYPES)]
#[Responsibilities(Responsibility::DECLARATIONS, Responsibility::DIAGNOSTICS)]
#[MigrationPending('M02')]
final class reflection_attribute_registration
{
	public private(set) string $target;
	public private(set) ast_record_declaration $declaration;
	/** @var array<string,type_definition> */
	public private(set) array $fields /** array<string,type_definition> */;

	/** @param array<string,type_definition> $fields */
	public function __construct(string $target, ast_record_declaration $declaration, array $fields /** array<string,type_definition> */)
	{
		$this->target = $target;
		$this->declaration = $declaration;
		$this->fields = $fields;
	}
}

/**
 * A model selected by an attribute and the byte offset for ambiguity diagnostics.
 * Stage 3. Resolve attribute registrations against published types before checking uses.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::TYPES)]
#[Responsibilities(Responsibility::DECLARATIONS, Responsibility::DIAGNOSTICS)]
#[MigrationPending('M02')]
final class reflection_model_match
{
	public private(set) record_type_definition $model;
	public private(set) int $offset /** uint32 */;

	public function __construct(record_type_definition $model, int $offset /** uint32 */)
	{
		$this->model = $model;
		$this->offset = $offset;
	}
}

/**
 * Validate registrations and bind literal applications across the prepared module.
 * Stage 3. Resolve attribute registrations against published types before checking uses.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::TYPES)]
#[Responsibilities(Responsibility::DECLARATIONS, Responsibility::DIAGNOSTICS)]
#[MigrationPending('M02')]
final class Reflection_Preparation
{
	/**
	 * Resolve registrations before binding attribute uses in any file.
	 * Stage 3. Resolve attribute registrations against published types before checking uses.
	 * @param array<string,ast_file_node> $files
	 */
	#[Action('reflection_bind')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_FACTS)]
	public static function bind(array $files /** array<string,ast_file_node> */): void
	{
		$registry = [];
		$work = [];
		foreach ($files as $file) foreach ($file->reflection_attributes as $entry) {
			$node = $entry->node;
			$entry->bindings = [];
			if ($node instanceof ast_instance_field && !($node->parent instanceof ast_record_declaration && $node->parent->is_data)) {
				throw new diagnostic($file->source(), $node->byte_start(), 'Reflection attributes require a data model');
			}
			foreach ($entry->uses as $name => $use) {
				if ($name !== 'reflection.attribute') {
					$work[] = new pending_attribute_use($file, $entry, $name, $use);
					continue;
				}
				$offset = $use->offset;
				$args = $use->arguments;
				if (!$node instanceof ast_record_declaration || count($args) !== 2
					|| !($args['name'] ?? null) instanceof ast_string_expression || !($args['target'] ?? null) instanceof ast_string_expression) {
					throw new diagnostic($file->source(), $offset, 'Expected attribute registration with name and target');
				}
				$key = String_Literals::decode($args['name']);
				$target = String_Literals::decode($args['target']);
				if (!preg_match('/^[a-zA-Z_]\w*(?:\.[a-zA-Z_]\w*)+$/D', $key) || $key === 'reflection.attribute'
					|| isset($registry[$key]) || !in_array($target, ['model','property'], true)) {
					throw new diagnostic($file->source(), $offset, "Invalid or duplicate attribute registration $key");
				}
				$fields = [];
				foreach (selector_fields_in_order($node->definition) as $field) {
					if ($field->is_private || $field->is_protected) continue;
					$type = $field->type_def();
					if (!$type->signed_word_scalar() && !in_array($type->scalar_kind(), [value_kind::string, value_kind::boolean], true)) {
						throw new diagnostic($file->source(), $offset, 'Attribute fields require string, int or bool');
					}
					$fields[$field->short_name] = $field->type_def();
				}
				$registry[$key] = new reflection_attribute_registration($target, $node, $fields);
			}
		}
		foreach ($work as $pending) {
			$file = $pending->file;
			$entry = $pending->entry;
			$name = $pending->name;
			$offset = $pending->attribute_use->offset;
			$args = $pending->attribute_use->arguments;
			$target = $entry->node instanceof ast_record_declaration ? 'model' : 'property';
			if (!isset($registry[$name])) throw new diagnostic($file->source(), $offset, "Unknown reflection attribute $name");
			$registration = $registry[$name];
			$fields = $registration->fields;
			if ($registration->target !== $target) throw new diagnostic($file->source(), $offset, "Wrong attribute target for $name");
			if (array_diff_key($args,$fields) || array_diff_key($fields,$args)) throw new diagnostic($file->source(), $offset, "Wrong attribute arguments for $name");
			$values = [];
			foreach ($fields as $key => $type) {
				$expr = $args[$key];
				if (type_registry::literal_type($expr) !== $type) throw new diagnostic($file->source(), $offset, "Wrong attribute argument type for $name.$key");
				$values[$key] = match ($type->scalar_kind()) {
					value_kind::string => reflection_argument_value::text(String_Literals::decode($expr)),
					value_kind::boolean => reflection_argument_value::boolean($expr->word === 'true'),
					value_kind::integer => reflection_argument_value::integer(self::integer($expr)),
				};
			}
			$entry->bindings[] = new resolved_attribute_binding($registration->declaration, $values, explode('.', $name, 2)[0]);
		}
	}

	/** Resolve one directly annotated model across the prepared module, anchoring every conflicting use.
	 * @param array<string,record_type_definition> $models
	 */
	public static function require_one(array $models /** array<string,record_type_definition> */, string $module, string $attribute): record_type_definition
	{
		if ($attribute === 'reflection.attribute' || !preg_match('/^[a-zA-Z_]\w*(?:\.[a-zA-Z_]\w*)+$/D', $attribute)) {
			throw new \RuntimeException('Expected an exact registered attribute name for --require-one');
		}
		$matches = [];
		foreach ($models as $model) {
			$decl = $model->declaration;
			$use = $decl->root()->reflection_attributes[spl_object_id($decl)]->uses[$attribute] ?? null;
			if ($use !== null) $matches[] = new reflection_model_match($model, $use->offset);
		}
		if ($matches === []) throw new \RuntimeException("Module $module requires exactly one model marked $attribute; found none");
		if (count($matches) === 1) return $matches[0]->model;
		$errors = [];
		foreach ($matches as $match) {
			$model = $match->model;
			$errors[] = new diagnostic($model->declaration->source(), $match->offset,
				"Module $module requires exactly one model marked $attribute; conflicting model {$model->name}");
		}
		throw new diagnostic_group($errors);
	}

	private static function integer(ast_integer_expression $expr): int
	{
		return type_registry::integer()->literal_value($expr->lexical_root()->tokens, $expr->start, $expr->end - 1);
	}
}

/**
 * Base fields precede derived fields; the nearest declaration owns a hidden name.
 * Stage 3. Apply one hiding rule to inherited fields on concrete and substituted records.
 * @return array<string,ast_instance_field>
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::DECLARATIONS, Responsibility::TYPES)]
#[MigrationPending('M15')]
#[Action('selector_fields_in_order')]
#[Consumes(Contract::SOURCE)]
#[Produces(Contract::SEMANTIC_FACTS)]
function selector_fields_in_order(record_type_definition $record): array /** array<string,ast_instance_field> */
{
	$local = $record->declaration->fields;
	$base = $record->base();
	return $base === null ? $local : array_diff_key(selector_fields_in_order($base), $local) + $local;
}
