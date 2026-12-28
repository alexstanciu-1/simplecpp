<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Declaration-only ABI profile for checked results of trivial readonly word records. */
final class Library_Inline_Record
{
	public const string ABI = 'ordinary-inline-record-v1';
	public const string STORAGE = 'inline-readonly-words-v1';

	/** Get the producer-owned record whose layout the ordinary result exposes. */
	public static function result(type_definition $result, ?string $owner, bool $runtime_2): ?ast_record_declaration
	{
		if (!$runtime_2 || $owner === null || !$result instanceof aggregate_result_type_definition
			|| $result->family !== 'result' || !$result->payload_type instanceof record_type_definition) return null;
		$record = $result->payload_type->declaration;
		if ($record->root()->type_availability->library !== $owner || $record->namespace !== null
			|| !$record->is_data || $record->kind !== record_kind::structure || $record->generic_origin !== null
			|| $record->base_reference !== null || $record->interface_references || $record->methods || $record->constants
			|| $record->static_properties || $record->is_restricted_union || !$record->fields) return null;
		foreach ($record->fields as $field) {
			if ($field->storage_type() !== type_int64::instance() || !$field->is_readonly || $field->is_private
				|| $field->is_protected || $field->is_private_set || $field->initializer !== null) return null;
		}
		return $record;
	}

	/** Use an ordered list because field order determines the lowered record layout. */
	public static function header(ast_record_declaration $record): array
	{
		return ['storage'=>self::STORAGE, 'fields'=>array_keys($record->fields)];
	}

	/** Materialize one type shared by the imported signature and consumer symbol publication. */
	public static function read(string $module, string $name, array $row): ast_file_node
	{
		$invalid = new \RuntimeException("Invalid Runtime 2 inline record interface: $name");
		if (count($row) !== 2 || ($row['storage'] ?? null) !== self::STORAGE
			|| !is_array($row['fields'] ?? null) || !array_is_list($row['fields']) || !$row['fields']) throw $invalid;
		Library_Record::identifier($name);
		$fields = [];
		foreach ($row['fields'] as $field) {
			if (!is_string($field) || isset($fields[$field])) throw $invalid;
			$fields[$field] = 'public readonly int $' . Library_Record::identifier($field) . ';';
		}
		$path = 'interface_' . hash('sha256', "$module/$name") . '.phs';
		$source = new source_file($path, "data struct $name {" . implode('', $fields) . '}', flavor::php);
		$file = (new Source_Frontend())->collect($source, null, new type_availability());
		if (count($file->declaration_nodes) !== 1 || !$file->declaration_nodes[0] instanceof ast_record_declaration) throw $invalid;
		return $file;
	}
}
