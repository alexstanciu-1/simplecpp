<?php

declare(strict_types=1);
namespace scpp\compiler;

/** PHP split, matches and callback offsets use one exact nominal Element in standard collections. */
final class Library_Regex_Offset
{
	/** CONSTANTS */
	public const string NAME = 'regex_offset_capture';
	public const string HASH = 'hash<regex_offset_capture,string>';
	public const string VECTOR = 'vector<regex_offset_capture>';
	public const string NUMBERED_MATRIX = 'vector<vector<regex_offset_capture>>';
	public const string NAMED_ROWS = 'vector<hash<regex_offset_capture,string>>';
	public const string NAMED_COLUMNS = 'hash<vector<regex_offset_capture>,string>';
	public const string NULLABLE_NAME = 'regex_nullable_offset_capture';
	public const string NULLABLE_HASH = 'hash<regex_nullable_offset_capture,string>';
	public const string NULLABLE_VECTOR = 'vector<regex_nullable_offset_capture>';
	public const string NULLABLE_NUMBERED_MATRIX = 'vector<vector<regex_nullable_offset_capture>>';
	public const string NULLABLE_NAMED_ROWS = 'vector<hash<regex_nullable_offset_capture,string>>';
	public const string NULLABLE_NAMED_COLUMNS = 'hash<vector<regex_nullable_offset_capture>,string>';
	public const string RESULT = 'result_or_false<vector<regex_offset_capture>>';
	public const string SERVICE = 'authored-sentinel-vector-regex-offset';
	public const string OWNER = 'runtime-regex';
	public const array HEADER = [
		'storage'=>Library_Inline_Record::MANAGED_STORAGE,
		'fields'=>[['text', 'string'], ['byte_offset', 'int64']],
	];

	public const array NULLABLE_HEADER = [
		'storage'=>Library_Inline_Record::MANAGED_STORAGE,
		'fields'=>[['text', 'nullable<string>'], ['byte_offset', 'int64']],
	];

	/** STATIC PROPERTIES */
	/** @var \WeakMap<ast_record_declaration,true>|null */
	private static ?\WeakMap $installed = null;

	/** STATIC METHODS */
	public static function nullable_producer(ast_record_declaration $record): bool
	{
		return $record->name() === self::NULLABLE_NAME && $record->root()->type_availability->publishes_preg_matches()
			&& nullable_type_definition::reserved_layout('nullable_string') !== null;
	}

	/** The producer and the selected archive projection are the only sources of this identity. */
	public static function admits(type_definition $type): bool
	{
		if (!$type instanceof record_type_definition) return false;
		$record = $type->declaration;
		return isset(self::$installed[$record]) || ($type->name === self::NAME && $record->root()->type_availability->publishes_preg_matches())
			|| self::nullable_producer($record);
	}

	private static function endpoint(?string $module, string $key): bool
	{
		return $module === self::OWNER && in_array($key,
			['regex\\split_offsets', 'regex\\split_offsets_limit', 'regex\\split_offsets_flags'], true);
	}

	/** Verify the authored offset result and the exact record layout it publishes. */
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

	/** Verify the exact writable capture shape against the trusted producer declaration. */
	public static function prepared_match_output(type_definition $type, string $identity): bool
	{
		$header = match ($identity) {
			self::VECTOR, self::HASH, self::NUMBERED_MATRIX, self::NAMED_ROWS, self::NAMED_COLUMNS => self::HEADER,
			self::NULLABLE_VECTOR, self::NULLABLE_HASH, self::NULLABLE_NUMBERED_MATRIX,
			self::NULLABLE_NAMED_ROWS, self::NULLABLE_NAMED_COLUMNS => self::NULLABLE_HEADER,
			default => null,
		};
		if ($header === null) return false;
		$row = library_collection::authored($type);
		if ($row?->name !== $identity) return false;
		$element = $row->element;
		if ($element instanceof library_collection) $element = $element->element;
		$record = Library_Inline_Record::producer_record($element, self::OWNER);
		return $record !== null && Library_Inline_Record::header($record) === $header;
	}

	/** @param array<string,ast_file_node> $nominal */
	public static function installed_match_output(string $identity, array $nominal): ?library_collection
	{
		$shape = match ($identity) {
			self::VECTOR => ['vector', self::NAME, null],
			self::HASH => ['hash', self::NAME, null],
			self::NULLABLE_VECTOR => ['vector', self::NULLABLE_NAME, null],
			self::NULLABLE_HASH => ['hash', self::NULLABLE_NAME, null],
			self::NUMBERED_MATRIX => ['vector', self::NAME, 'vector'],
			self::NAMED_ROWS => ['vector', self::NAME, 'hash'],
			self::NAMED_COLUMNS => ['hash', self::NAME, 'vector'],
			self::NULLABLE_NUMBERED_MATRIX => ['vector', self::NULLABLE_NAME, 'vector'],
			self::NULLABLE_NAMED_ROWS => ['vector', self::NULLABLE_NAME, 'hash'],
			self::NULLABLE_NAMED_COLUMNS => ['hash', self::NULLABLE_NAME, 'vector'],
			default => null,
		};
		if ($shape === null) return null;
		[$family, $record, $inner] = $shape;
		$element = self::installed_element($nominal, $record);
		if ($inner !== null && $element !== null) $element = library_collection::regex_offset_collection($element, $inner);
		return $element === null ? null : library_collection::regex_offset_collection($element, $family);
	}

	/** Collect the nullable offset header from the exact authored callback parameter. */
	public static function callback_record(ast_function_declaration $fn, ast_parameter_declaration $parameter, int $index): ?ast_record_declaration
	{
		$availability = $fn->root()->type_availability;
		if (!$availability->publishes_preg_matches()) return null;
		$identity = Library_Regex_Callback::slot($availability->library, $fn->name(), $index, true);
		if ($identity !== Library_Regex_Callback::NULLABLE_OFFSET_NUMBERED && $identity !== Library_Regex_Callback::NULLABLE_OFFSET_NAMED) return null;
		$type = $parameter->type_def();
		$row = $type instanceof owned_callable_type ? library_collection::authored($type->signature->inputs[0]) : null;
		$record = $row === null ? null : Library_Inline_Record::producer_record($row->element, self::OWNER);
		if ($record === null || Library_Inline_Record::header($record) !== self::NULLABLE_HEADER) {
			throw new \RuntimeException('Incompatible Runtime 2 nullable regex offset record');
		}
		return $record;
	}

	/** Materialize an offset record and admit that exact declaration for installed consumers.
	 * @param array{storage:string,fields:list<array{string,string}>} $header
	 */
	public static function read(string $name, array $header): ast_file_node
	{
		$expected = match ($name) {
			self::NAME => self::HEADER,
			self::NULLABLE_NAME => self::NULLABLE_HEADER,
			default => null,
		};
		if ($header !== $expected) throw new \RuntimeException('Incompatible Runtime 2 regex offset record');
		$file = Library_Inline_Record::read(self::OWNER, $name, $header);
		self::$installed ??= new \WeakMap();
		self::$installed[$file->declaration_nodes[0]] = true;
		return $file;
	}

	/** Only the verified imported capture cells may initialize implicitly inside an enclosing record. */
	public static function has_inline_default(record_type_definition $type): bool
	{
		return isset(self::$installed[$type->declaration]);
	}

	/** @param array<string,ast_file_node> $nominal */
	public static function installed_element(array $nominal, string $name = self::NAME): ?type_definition
	{
		return ($nominal[$name] ?? null)?->declaration_nodes[0]->type_definition();
	}

	/** @param array<string,ast_file_node> $nominal */
	public static function installed_result(string $module, string $key, array $nominal): ?aggregate_result_type_definition
	{
		if (!self::endpoint($module, $key) || ($element = self::installed_element($nominal)) === null) return null;
		$vector = library_collection::regex_offset_collection($element, 'vector');
		return $vector === null ? null : aggregate_result_type_definition::of('result_or_false', $vector);
	}
}
