<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Canonical private field declarations. Each product owns its ordered, named child expressions. */
final class Record_Storage
{
	/** @return array<string,array{owner:string,element:array}> */
	public static function fields(ast_generic_record_declaration $family): array
	{
		$abstract = $family->abstract_arguments();
		foreach ($family->specialized_layouts() as $layout) {
			if ($layout->application->arguments !== $abstract || !$layout->layout_ready()) continue;
			$record = $layout->declaration;
			$fields = [];
			foreach ($record->fields as $name => $field) {
				$type = $field->type_def();
				if (!$field->is_private || $field->initializer || $field->is_readonly || $field->is_private_set)
					throw new \RuntimeException("Expected private storage field: $name");
				$owner = match (true) {
					$type instanceof sparse_buffer_type_definition => 'sparse',
					$type instanceof buffer_type_definition && !$type->wide && !$type->inline => 'dense',
					default => throw new \RuntimeException("Invalid storage policy: $name"),
				};
				$fields[$name] = ['owner'=>$owner, 'element'=>self::expression($type->element_type, $record->generic_arguments)];
			}
			return $fields;
		}
		throw new \LogicException('Unprepared exported storage');
	}

	/** @param array<string,type_definition> $binders @return array<string,mixed> */
	private static function expression(type_definition $type, array $binders): array
	{
		$binder = array_search($type, $binders, true);
		if ($binder !== false) return ['binder'=>$binder];
		if ($type === type_registry::integer()) return ['fixed'=>'int'];
		if ($type === type_string::instance()) return ['fixed'=>'string'];
		if ($type instanceof record_type_definition) {
			$record = $type->declaration;
			if (!$record->is_data || $record->base_reference || $record->is_restricted_union || $record->method('__destruct') || !$record->fields)
				throw new \RuntimeException('Expected transparent storage product');
			$fields = [];
			foreach ($record->fields as $name => $field) {
				if ($field->initializer || $field->is_private || $field->is_protected || $field->is_private_set || $field->is_readonly)
					throw new \RuntimeException("Invalid product member: $name");
				$fields[$name] = self::expression($field->type_def(), $binders);
			}
			return ['fields'=>$fields];
		}
		throw new \RuntimeException('Unsupported physical storage element');
	}

	/** Reconstruct checked declarations in dependency order, outside the application namespace.
	 * @param array<string,mixed> $row @param array<string,true> $private @return array<string,string> */
	public static function declarations(string $name, array $row, string $where, string &$text, array &$private): array
	{
		$types = [];
		$sparse = false;
		foreach ($row['fields'] as $field => $storage) {
			if (!is_array($storage) || count($storage) !== 2 || !is_array($storage['element'] ?? null)
				|| !in_array($storage['owner'] ?? null, ['dense', 'sparse'], true)) throw new \RuntimeException('Invalid storage descriptor');
			$owner = $storage['owner'] === 'sparse' ? 'sparse_buffer' : 'buffer';
			if ($owner === 'sparse_buffer') $sparse = true;
			$element = self::element($storage['element'], "$name/$field", $row['binders'], $where, $text, $private);
			$types[$field] = "$owner<$element>";
		}
		if (!$sparse) throw new \RuntimeException('Expected sparse storage');
		return $types;
	}

	/** @param array<string,mixed> $expr @param array<string,string> $binders @param array<string,true> $private */
	private static function element(array $expr, string $path, array $binders, string $where, string &$text, array &$private): string
	{
		$invalid = new \RuntimeException('Invalid physical element descriptor');
		if (count($expr) !== 1) throw $invalid;
		if (is_string($expr['binder'] ?? null) && isset($binders[$expr['binder']])) return $expr['binder'];
		if (in_array($expr['fixed'] ?? null, ['int', 'string'], true)) return $expr['fixed'];
		if (!is_array($expr['fields'] ?? null) || !$expr['fields']) throw $invalid;
		$members = '';
		foreach ($expr['fields'] as $field => $child) {
			if (!is_string($field) || !is_array($child)) throw $invalid;
			$type = self::element($child, "$path/$field", $binders, $where, $text, $private);
			$members .= "public $type $" . Library_Record::identifier($field) . ";\n";
		}
		$product = 'Product_' . hash('sha256', $path);
		$private[$product] = true;
		$application = $product . '<' . implode(',', array_keys($binders)) . '>';
		$text .= "data struct $application where $where {\n$members}\n";
		return $application;
	}
}
