<?php

declare(strict_types=1);
namespace scpp\compiler;

/** PHP split and callback offsets use one exact nominal Element in standard collections. */
final class Library_Regex_Offset
{
	public const string NAME = 'regex_offset_capture';
	public const string HASH = 'hash<regex_offset_capture,string>';
	public const string VECTOR = 'vector<regex_offset_capture>';
	public const string RESULT = 'result_or_false<vector<regex_offset_capture>>';
	public const string SERVICE = 'authored-sentinel-vector-regex-offset';
	public const string OWNER = 'runtime-regex';
	public const array HEADER = [
		'storage'=>Library_Inline_Record::MANAGED_STORAGE,
		'fields'=>[['text', 'string'], ['byte_offset', 'int64']],
	];

	/** @var \WeakMap<ast_record_declaration,true>|null */
	private static ?\WeakMap $installed = null;

	/** The producer and the selected archive projection are the only sources of this identity. */
	public static function admits(type_definition $type): bool
	{
		if (!$type instanceof record_type_definition || $type->name !== self::NAME) return false;
		$record = $type->declaration;
		return isset(self::$installed[$record]) || $record->root()->type_availability->publishes_preg_matches();
	}

	private static function endpoint(?string $module, string $key): bool
	{
		return $module === self::OWNER && in_array($key,
			['regex\\split_offsets', 'regex\\split_offsets_limit', 'regex\\split_offsets_flags'], true);
	}

	public static function result(ast_function_declaration $fn, bool $runtime_2): ?ast_record_declaration
	{
		if (!$runtime_2 || !self::endpoint($fn->root()->type_availability->library, $fn->name())) return null;
		$type = $fn->return_type_def();
		if (!$type instanceof aggregate_result_type_definition || $type->family !== 'result_or_false') return null;
		$collection = library_collection::authored($type->payload_type);
		if ($collection?->name !== self::VECTOR) return null;
		$record = Library_Inline_Record::producer_record($collection->element, self::OWNER);
		if ($record === null || Library_Inline_Record::header($record) !== self::HEADER) {
			throw new \RuntimeException('Incompatible Runtime 2 regex offset record');
		}
		return $record;
	}

	public static function read(array $header): ast_file_node
	{
		if ($header !== self::HEADER) throw new \RuntimeException('Incompatible Runtime 2 regex offset record');
		$file = Library_Inline_Record::read(self::OWNER, self::NAME, $header);
		self::$installed ??= new \WeakMap();
		self::$installed[$file->declaration_nodes[0]] = true;
		return $file;
	}

	/** @param array<string,ast_file_node> $nominal */
	public static function installed_element(array $nominal): ?type_definition
	{
		return ($nominal[self::NAME] ?? null)?->declaration_nodes[0]->type_definition();
	}

	/** @param array<string,ast_file_node> $nominal */
	public static function installed_result(string $module, string $key, array $nominal): ?aggregate_result_type_definition
	{
		if (!self::endpoint($module, $key) || ($element = self::installed_element($nominal)) === null) return null;
		$vector = library_collection::regex_offset_row($element, 'vector');
		return $vector === null ? null : aggregate_result_type_definition::of('result_or_false', $vector);
	}
}
