<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Declaration-only ABI profile for checked results of closed readonly word and managed records. */
final class Library_Inline_Record
{
	/** CONSTANTS */
	public const string ABI = 'ordinary-inline-record-v1';
	public const string STORAGE = 'inline-readonly-words-v1';
	public const string MANAGED_STORAGE = 'inline-readonly-managed-v1';
	public const string FILE_STAMP = 'file_stamp';
	public const array FILE_STAMP_HEADER = ['storage'=>self::STORAGE, 'fields'=>['mtime', 'size']];
	public const string CURL_RESPONSE = 'curl_response';
	public const array CURL_RESPONSE_HEADER = ['storage'=>self::MANAGED_STORAGE, 'fields'=>[
		['status_code', 'int64'], ['headers', 'vector<string>'], ['body', 'string'], ['effective_url', 'string'],
		['content_type', 'string'], ['total_time_ms', 'int64'], ['header_size', 'int64'],
		['request_size', 'int64'], ['redirect_count', 'int64'],
	]];
	public const string PROCESS_OUTPUT = 'process_output';
	public const array PROCESS_OUTPUT_HEADER = ['storage'=>self::MANAGED_STORAGE, 'fields'=>[
		['stdout_text', 'string'], ['stderr_text', 'string'], ['exit_code', 'int64'],
		['signal', 'int64'], ['timed_out', 'bool_t'], ['stopped', 'bool_t'],
	]];
	public const string PROCESS_FRAGMENT = 'function_fragment';
	public const array PROCESS_FRAGMENT_HEADER = ['storage'=>self::MANAGED_STORAGE, 'fields'=>[
		['ok', 'bool_t'], ['parameters', 'vector<string>'], ['body_start', 'int64'], ['body_end', 'int64'],
		['resume_offset', 'int64'], ['error_path', 'string'], ['error_offset', 'int64'], ['error_message', 'string'],
	]];
	public const string JSON_PARSE_ERROR = 'json_parse_error';
	public const array JSON_PARSE_ERROR_HEADER = ['storage'=>self::MANAGED_STORAGE,
		'fields'=>[['category','string'],['byte_offset','int64'],['message','string']]];
	public const string JSON_STAGE = 'scpp_json_nominal_sequence_stage';
	public const string JSON_CURSOR_STAGE = 'scpp_json_cursor_sequence_stage';
	public const array JSON_STAGE_HEADER = ['storage'=>self::MANAGED_STORAGE,
		'fields'=>[['text','vector<string>'],['words','vector<int64>'],['spans','vector<int64>']]];
	public const string FCGI_REQUEST = 'fcgi_request';
	public const array FCGI_REQUEST_HEADER = ['storage'=>self::MANAGED_STORAGE, 'fields'=>[
		['method', 'string'], ['path', 'string'], ['query_string', 'string'], ['body', 'string'],
		['header_names', 'vector<string>'], ['header_values', 'vector<string>'],
	]];
	public const string MYSQLI_STATUS = 'mysqli_transaction_state';
	public const array MYSQLI_STATUS_HEADER = ['storage'=>self::MANAGED_STORAGE, 'fields'=>[
		['autocommit', 'bool_t'], ['available', 'bool_t'], ['in_transaction', 'bool_t'],
	]];
	private const array FIELD_TYPES = ['int64'=>'int', 'bool_t'=>'bool', 'string'=>'string', 'vector<string>'=>'vector<string>'];

	/** STATIC PROPERTIES */
	/** @var \WeakMap<ast_record_declaration,true>|null */
	private static ?\WeakMap $process_outputs = null;

	/** STATIC METHODS */
	/** The callback carrier is the exact verified process output declaration. */
	public static function is_process_output(?type_definition $type): bool
	{
		return $type instanceof record_type_definition && isset(self::$process_outputs[$type->declaration]);
	}

	/** Get the producer-owned record whose layout the ordinary result exposes. */
	public static function result(type_definition $result, ?string $owner, bool $runtime_2): ?ast_record_declaration
	{
		if (!$runtime_2 || $owner === null || !$result instanceof aggregate_result_type_definition
			|| $result->family !== 'result' || !$result->payload_type instanceof record_type_definition) return null;
		return self::producer_record($result->payload_type, $owner);
	}

	/** Direct inline publication is scoped to reviewed provider endpoints. */
	public static function direct_result(ast_function_declaration $fn, ?string $owner, bool $runtime_2): ?ast_record_declaration
	{
		return match ($owner) {
			'runtime-process' => self::process_fragment_result($fn, $runtime_2),
			'runtime-mysqli' => self::mysqli_status_result($fn, $runtime_2),
			'runtime-fcgi' => self::fcgi_request_result($fn, $runtime_2),
			default => null,
		};
	}

	/** The mysqli status call returns three plain readonly Boolean fields. */
	private static function mysqli_status_result(ast_function_declaration $fn, bool $runtime_2): ?ast_record_declaration
	{
		$type = $fn->return_type_def();
		if (!$runtime_2 || $fn->name() !== 'db_transaction_status' || !$type instanceof record_type_definition
			|| $type->name !== self::MYSQLI_STATUS || count($fn->parameters) !== 1) return null;
		$db = $fn->parameters[0];
		if ($db->name() !== 'db' || $db->mode !== passing_mode::readonly_reference || $db->type_def()->name !== 'mysqli'
			|| Library_Opaque_Record::record($db->type_def(), 'runtime-mysqli', true) === null) return null;
		$record = self::producer_record($type, 'runtime-mysqli');
		return $record !== null && self::header($record) === self::MYSQLI_STATUS_HEADER ? $record : null;
	}

	/** The standalone fragment value uses the existing checked call delivery and record actions. */
	private static function process_fragment_result(ast_function_declaration $fn, bool $runtime_2): ?ast_record_declaration
	{
		$owner = 'runtime-process';
		$type = $fn->return_type_def();
		if (!$runtime_2 || $fn->name() !== 'fragment_parse' || !$type instanceof record_type_definition
			|| $type->name !== self::PROCESS_FRAGMENT || count($fn->parameters) !== 3) return null;
		[$session, $source, $offset] = $fn->parameters;
		if ($session->name() !== 'session' || $session->mode !== passing_mode::readonly_reference
			|| $session->type_def()->name !== 'fragment_session'
			|| Library_Opaque_Record::record($session->type_def(), $owner, true) === null
			|| $source->name() !== 'source' || $source->mode !== passing_mode::value || $source->type_def() !== type_int64::instance()
			|| $offset->name() !== 'offset' || $offset->mode !== passing_mode::value || $offset->type_def() !== type_int64::instance()) return null;
		$record = self::producer_record($type, $owner);
		return $record !== null && self::header($record) === self::PROCESS_FRAGMENT_HEADER ? $record : null;
	}

	/** Only the FastCGI request endpoint publishes this direct snapshot. */
	private static function fcgi_request_result(ast_function_declaration $fn, bool $runtime_2): ?ast_record_declaration
	{
		$type = $fn->return_type_def();
		$owner = 'runtime-fcgi';
		if (!$runtime_2 || $fn->name() !== 'fcgi_request_read'
			|| $type->name !== self::FCGI_REQUEST || count($fn->parameters) !== 1) return null;
		[$exchange] = $fn->parameters;
		if ($exchange->name() !== 'exchange' || $exchange->mode !== passing_mode::readonly_reference
			|| $exchange->type_def()->name !== 'fcgi_exchange'
			|| Library_Opaque_Record::record($exchange->type_def(), $owner, true) === null) return null;
		$record = self::producer_record($type, $owner);
		return $record !== null && self::header($record) === self::FCGI_REQUEST_HEADER ? $record : null;
	}

	/** Verify the fields and ownership behind an ordinary inline projection. */
	public static function producer_record(type_definition $payload, string $owner): ?ast_record_declaration
	{
		if (!$payload instanceof record_type_definition) return null;
		$record = $payload->declaration;
		if ($record->root()->type_availability->library !== $owner || $record->namespace !== null
			|| !$record->is_data || $record->kind !== record_kind::structure || $record->generic_origin !== null
			|| $record->base_reference !== null || $record->interface_references || $record->methods || $record->constants
			|| $record->static_properties || $record->is_restricted_union || !$record->fields) return null;
		$sequence = self::json_sequence_stage($owner, $record->name());
		if ($sequence && (!$record->root()->type_availability->publishes_json_sequence_stage()
			|| self::header($record) !== self::JSON_STAGE_HEADER)) return null;
		$nullable_offset = Library_Regex_Offset::nullable_producer($record);
		if ($nullable_offset && self::header($record) !== Library_Regex_Offset::NULLABLE_HEADER) return null;
		foreach ($record->fields as $field) {
			if (self::field_type($field->storage_type(), $sequence, $nullable_offset) === null || !$field->is_readonly || $field->is_private
				|| $field->is_protected || $field->is_private_set || $field->initializer !== null) return null;
		}
		return $record;
	}

	/** Admit only the canonical field ownership actions already supported by inline storage. */
	private static function field_type(type_definition $type, bool $sequence, bool $nullable_offset): ?string
	{
		if ($type === type_int64::instance()) return 'int64';
		if ($type === type_bool::instance()) return 'bool_t';
		if ($type === type_string::instance()) return 'string';
		if ($nullable_offset && $type === type_nullable_string::instance()) return 'nullable<string>';
		$identity = library_collection::authored($type)?->name;
		return $identity === 'vector<string>' || ($sequence && $identity === 'vector<int64>') ? $identity : null;
	}

	/** Use an ordered list because field order determines the lowered record layout.
	 * @return array{storage:string,fields:list<string>|list<array{string,string|null}>}
	 */
	public static function header(ast_record_declaration $record): array
	{
		$availability = $record->root()->type_availability;
		$sequence = self::json_sequence_stage($availability->library, $record->name())
			&& $availability->publishes_json_sequence_stage();
		$nullable_offset = Library_Regex_Offset::nullable_producer($record);
		$fields = [];
		foreach ($record->fields as $name => $field) $fields[] = [$name, self::field_type($field->storage_type(), $sequence, $nullable_offset)];
		if (array_all($fields, static fn(array $field): bool => $field[1] === 'int64')) {
			return ['storage'=>self::STORAGE, 'fields'=>array_column($fields, 0)];
		}
		return ['storage'=>self::MANAGED_STORAGE, 'fields'=>$fields];
	}

	/** @param array<string,mixed> $row Verified nominal record interface. */
	public static function requires_collections(array $row): bool
	{
		return Library_Projection::is_storage($row['storage'] ?? null)
			|| (($row['storage'] ?? null) === self::MANAGED_STORAGE
				&& array_any($row['fields'], static fn(array $field): bool => $field[1] === 'vector<string>'));
	}

	/** Verify the designated nullable output slot on both document parse exports. */
	public static function json_parse_output(?string $module, string $name, int $slot, bool $runtime_2): bool
	{
		return $runtime_2 && $module === 'runtime-json-document' && $slot === 1
			&& in_array($name, ['json_document_parse', 'json_document_parse_default'], true);
	}

	public static function json_parse_diagnostic(type_definition $type): ?ast_record_declaration
	{
		if (!$type instanceof nullable_record_type_definition || $type->resolved_payload()->name !== self::JSON_PARSE_ERROR) return null;
		$record = self::producer_record($type->resolved_payload(), 'runtime-json-document');
		return $record !== null && self::header($record) === self::JSON_PARSE_ERROR_HEADER ? $record : null;
	}

	/** Match the consumer's declaration to the exact installed diagnostic carrier. */
	public static function installed_json_parse_diagnostic(record_type_definition $type, type_availability $availability): bool
	{
		return $type->name === self::JSON_PARSE_ERROR
			&& self::matches_installed($type, $availability, 'runtime-json-document', self::JSON_PARSE_ERROR_HEADER);
	}

	/** The inert FastCGI snapshot has four empty texts and two empty header vectors. */
	public static function installed_fcgi_request_default(record_type_definition $type, type_availability $availability): bool
	{
		return $type->name === self::FCGI_REQUEST
			&& self::matches_installed($type, $availability, 'runtime-fcgi', self::FCGI_REQUEST_HEADER);
	}

	/** @param array<string,mixed> $header */
	private static function matches_installed(record_type_definition $type, type_availability $availability, string $owner, array $header): bool
	{
		return ($availability->records[$type->name] ?? null) === [$owner, $header]
			&& ($availability->nominal_headers[$type->name]->declaration_nodes[0] ?? null) === $type->declaration;
	}

	private static function json_sequence_stage(?string $module, string $name): bool
	{
		return ($module === 'runtime-json-structural' && $name === self::JSON_STAGE)
			|| ($module === 'runtime-json-reader' && $name === self::JSON_CURSOR_STAGE);
	}

	/** Materialize one type shared by the imported signature and consumer symbol publication.
	 * @param array<string,mixed> $row Published nominal record interface.
	 */
	public static function read(string $module, string $name, array $row): ast_file_node
	{
		$invalid = new \RuntimeException("Invalid Runtime 2 inline record interface: $name");
		$storage = $row['storage'] ?? null;
		if ($module === 'runtime-json-document' && $name === self::JSON_PARSE_ERROR && $row !== self::JSON_PARSE_ERROR_HEADER) throw $invalid;
		$process_output = $module === 'runtime-process' && $name === self::PROCESS_OUTPUT;
		if ($process_output && $row !== self::PROCESS_OUTPUT_HEADER) throw $invalid;
		$sequence = self::json_sequence_stage($module, $name);
		if ($sequence && $row !== self::JSON_STAGE_HEADER) throw $invalid;
		$regex_offset = $module === Library_Regex_Offset::OWNER && $name === Library_Regex_Offset::NAME;
		$nullable_offset = $module === Library_Regex_Offset::OWNER && $name === Library_Regex_Offset::NULLABLE_NAME;
		if ($regex_offset && $row !== Library_Regex_Offset::HEADER) throw $invalid;
		if ($nullable_offset && ($row !== Library_Regex_Offset::NULLABLE_HEADER
			|| nullable_type_definition::reserved_layout('nullable_string') === null)) throw $invalid;
		$types = match (true) {
			$sequence => self::FIELD_TYPES + ['vector<int64>'=>'vector<int>'],
			$nullable_offset => self::FIELD_TYPES + ['nullable<string>'=>'?string'],
			default => self::FIELD_TYPES,
		};
		if (count($row) !== 2 || !in_array($storage, [self::STORAGE, self::MANAGED_STORAGE], true)
			|| !is_array($row['fields'] ?? null) || !array_is_list($row['fields']) || !$row['fields']) throw $invalid;
		Library_Record::identifier($name);
		$fields = [];
		$managed = false;
		foreach ($row['fields'] as $field) {
			if ($storage === self::STORAGE) {
				[$key, $type] = [$field, 'int64'];
			} else {
				if (!is_array($field) || !array_is_list($field) || count($field) !== 2) throw $invalid;
				[$key, $type] = $field;
			}
			if (!is_string($key) || isset($fields[$key]) || !is_string($type) || !isset($types[$type])) throw $invalid;
			$managed = $managed || $type !== 'int64';
			$default = ($regex_offset || $nullable_offset) && $key === 'byte_offset' ? ' = -1' : '';
			$fields[$key] = 'public readonly ' . $types[$type] . ' $' . Library_Record::identifier($key) . $default . ';';
		}
		if (($storage === self::MANAGED_STORAGE) !== $managed) throw $invalid;
		$path = 'interface_' . hash('sha256', "$module/$name") . '.phs';
		$source = new source_file($path, "data struct $name {" . implode('', $fields) . '}', flavor::php);
		$availability = new type_availability();
		if ($sequence) $availability = $availability->with_record_layout([$name=>true]);
		$file = (new Source_Frontend())->collect($source, null, $availability);
		if (count($file->declaration_nodes) !== 1 || !$file->declaration_nodes[0] instanceof ast_record_declaration) throw $invalid;
		if ($managed) $file->declaration_nodes[0]->mark_archive_projection();
		if ($process_output) {
			self::$process_outputs ??= new \WeakMap();
			self::$process_outputs[$file->declaration_nodes[0]] = true;
		}
		return $file;
	}
}
