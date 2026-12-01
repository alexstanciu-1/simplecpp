<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Validate registrations and bind literal applications across the prepared module. */
final class Reflection_Preparation
{
	/** Resolve registrations before binding attribute uses in any file.
	 * @param ast_file_node[] $files
	 */
	public static function bind(array $files): void
	{
		$registry = [];
		$work = [];
		foreach ($files as $file) foreach ($file->reflection_attributes as $id => $entry) {
			$node = $entry['node'];
			$file->reflection_attributes[$id]['bindings'] = [];
			if ($node instanceof ast_instance_field && !($node->parent instanceof ast_record_declaration && $node->parent->is_data)) {
				throw new diagnostic($file->source(), $node->byte_start(), 'Reflection attributes require a data model');
			}
			foreach ($entry['uses'] as $name => [$offset, $args]) {
				if ($name !== 'reflection.attribute') {
					$work[] = [$file, $id, $name, $offset, $args];
					continue;
				}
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
					if (!in_array($field->type_def()->name, ['string','int64','bool_t'], true)) {
						throw new diagnostic($file->source(), $offset, 'Attribute fields require string, int or bool');
					}
					$fields[$field->short_name] = $field->type_def();
				}
				$registry[$key] = [$target,$node,$fields];
			}
		}
		foreach ($work as [$file, $id, $name, $offset, $args]) {
			$target = $file->reflection_attributes[$id]['node'] instanceof ast_record_declaration ? 'model' : 'property';
			if (!isset($registry[$name])) throw new diagnostic($file->source(), $offset, "Unknown reflection attribute $name");
			[$expected,$declaration,$fields] = $registry[$name];
			if ($expected !== $target) throw new diagnostic($file->source(), $offset, "Wrong attribute target for $name");
			if (array_diff_key($args,$fields) || array_diff_key($fields,$args)) throw new diagnostic($file->source(), $offset, "Wrong attribute arguments for $name");
			$values = [];
			foreach ($fields as $key => $type) {
				$expr = $args[$key];
				if (type_registry::literal_type($expr) !== $type) throw new diagnostic($file->source(), $offset, "Wrong attribute argument type for $name.$key");
				$values[$key] = match ($type->name) {
					'string' => String_Literals::decode($expr),
					'bool_t' => $expr->word === 'true',
					'int64' => self::integer($expr),
				};
			}
			$file->reflection_attributes[$id]['bindings'][] = [$declaration,$values,explode('.', $name, 2)[0]];
		}
	}

	/** Resolve one directly annotated model across the prepared module, anchoring every conflicting use.
	 * @param array<string,record_type_definition> $models
	 */
	public static function require_one(array $models, string $module, string $attribute): record_type_definition
	{
		if ($attribute === 'reflection.attribute' || !preg_match('/^[a-zA-Z_]\w*(?:\.[a-zA-Z_]\w*)+$/D', $attribute)) {
			throw new \RuntimeException('Expected an exact registered attribute name for --require-one');
		}
		$matches = [];
		foreach ($models as $model) {
			$decl = $model->declaration;
			$use = $decl->root()->reflection_attributes[spl_object_id($decl)]['uses'][$attribute] ?? null;
			if ($use !== null) $matches[] = [$model,$use[0]];
		}
		if ($matches === []) throw new \RuntimeException("Module $module requires exactly one model marked $attribute; found none");
		if (count($matches) === 1) return $matches[0][0];
		$errors = [];
		foreach ($matches as [$model,$offset]) {
			$errors[] = new diagnostic($model->declaration->source(), $offset,
				"Module $module requires exactly one model marked $attribute; conflicting model {$model->name}");
		}
		throw new diagnostic_group($errors);
	}

	private static function integer(ast_integer_expression $expr): int
	{
		type_registry::integer()->prepare_literal($expr);
		return $expr->integer();
	}
}

/** Base fields precede derived fields; the nearest declaration owns a hidden name.
 * @return array<string,ast_instance_field>
 */
function selector_fields_in_order(record_type_definition $record): array
{
	$local = $record->declaration->fields;
	$base = $record->base();
	return $base === null ? $local : array_diff_key(selector_fields_in_order($base), $local) + $local;
}
