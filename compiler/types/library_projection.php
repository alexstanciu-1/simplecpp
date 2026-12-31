<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Prepared link contract for a closed readonly projection returned by value. */
final class library_projection_export
{
	/** @param array<string,array> $records */
	public function __construct(public private(set) string $result, public private(set) array $records,
		public private(set) string $symbol)
	{
	}
}

/** Derive and verify the closed nominal shape of a detached readonly projection. */
final class Library_Projection
{
	public const string STORAGE = 'inline-readonly-projection-v1';
	public const string PRESENCE_STORAGE = 'inline-readonly-projection-v2';
	private const array SCALARS = ['int64'=>'int', 'bool_t'=>'bool', 'string'=>'string'];

	public static function is_storage(mixed $storage): bool
	{
		return $storage === self::STORAGE || $storage === self::PRESENCE_STORAGE;
	}

	/** Prepare the checked projection export from its settled record closure and collection pin. */
	public static function prepare(ast_function_declaration $fn, bool $runtime_2, ?string $collections): ?library_projection_export
	{
		$module = $fn->root()->type_availability->library;
		$result = $fn->return_type_def();
		$type = $result instanceof aggregate_result_type_definition && $result->family === 'result' ? $result->payload_type : null;
		if (!$type instanceof record_type_definition || !$type->declaration->exported) return null;
		$parameters = $fn->parameters;
		if (!$runtime_2 || $collections === null || $module === null || count($parameters) !== 1
			|| $parameters[0]->type_def() !== type_string::instance()
			|| $parameters[0]->mode !== passing_mode::readonly_reference) {
			throw new diagnostic($fn->source(), $fn->byte_start(), 'Readonly projection exports require a checked result and one readonly string input');
		}
		$records = $active = [];
		self::describe($type, $module, $collections, $records, $active);
		$name = 'result<' . $type->name . '>';
		return new library_projection_export($name, $records,
			self::symbol($module, $fn->name(), $name, $records[$type->name]['storage'], $records, $collections));
	}

	/** Rebuild the same row from settled consumer types, including the actual compact vector application. */
	public static function verify_declaration(ast_record_declaration $record): void
	{
		$row = $record->archive_projection_row;
		if ($row === null) return;
		$records = $active = [];
		self::describe($record->definition, $row['identity'][0], $row['collections'], $records, $active);
		if ($records[$record->name()] !== $row) throw self::invalid($record->name());
	}

	/**
	 * Collect each owned record once after validating its fields and referenced layouts.
	 * @param array[] $records Completed record rows keyed by nominal name.
	 * @param true[] $active Nominal names on the current description path.
	 */
	private static function describe(record_type_definition $type, string $module, string $collections,
		array &$records, array &$active): void
	{
		$record = $type->declaration;
		$name = $type->name;
		if (isset($records[$name])) return;
		$owner = $record->archive_projection_row['identity'][0] ?? $record->root()->type_availability->library;
		if (isset($active[$name]) || $owner !== $module || (!$record->exported && $record->archive_projection_row === null)
			|| $record->namespace !== null || !$record->is_data || $record->kind !== record_kind::structure
			|| $record->generic_origin !== null || $record->base_reference !== null || $record->interface_references
			|| $record->methods || $record->constants || $record->static_properties || $record->is_restricted_union) {
			throw self::invalid($name);
		}
		$active[$name] = true;
		$fields = [];
		$presence = !$record->fields;
		foreach ($record->fields as $field) {
			if (!$field->is_readonly || $field->is_private || $field->is_protected || $field->is_private_set
				|| $field->initializer !== null || $field->duplicate_element() !== null) throw self::invalid($name);
			$field_type = $field->storage_type();
			[$storage, $lifetime] = match ($field_type) {
				type_int64::instance() => ['int64', 'scalar'],
				type_bool::instance() => ['bool_t', 'scalar'],
				type_string::instance() => ['string', 'owned-text'],
				default => [null, null],
			};
			if ($field_type instanceof nullable_type_definition) {
				[$storage, $lifetime] = self::presence_field($record, $field, $field_type, $module, $collections, $records, $active);
				$presence = true;
			}
			if ($storage === null) {
				if (!$field_type instanceof record_type_definition) throw self::invalid($name);
				if ($field_type->application?->origin->standard_family === 'vector') {
					$element = $field_type->application->arguments[0];
					$width = null;
					if (Physical_Storage::owner_offsets($field_type, $width) !== ['items'=>0]
						|| $width !== sequence_header::compact->size()) throw self::invalid($name);
					if ($element === type_int64::instance()) {
						$element_type = 'int64';
						$geometry = Physical_Storage::describe($element, physical_position::dense_element)?->geometry
							?? throw self::invalid($name);
					} else {
						if (!$element instanceof record_type_definition) throw self::invalid($name);
						self::describe($element, $module, $collections, $records, $active);
						$element_type = ['record'=>$element->name];
						$row = $records[$element->name];
						$geometry = new physical_geometry($row['size'], $row['alignment']);
						if ($row['storage'] === self::PRESENCE_STORAGE) {
							if (!self::presence_vector_element($row, $records)) throw self::invalid($name);
							$presence = true;
						}
					}
					$storage = ['vector'=>$element_type, 'owner'=>'compact32', 'element_size'=>$geometry->size,
						'element_alignment'=>$geometry->alignment, 'element_stride'=>$geometry->stride];
					$lifetime = 'dense-vector';
				} else {
					self::describe($field_type, $module, $collections, $records, $active);
					$storage = ['record'=>$field_type->name];
					$presence = $presence || $records[$field_type->name]['storage'] === self::PRESENCE_STORAGE;
					$lifetime = 'inline-record';
				}
			}
			$fields[] = ['name'=>$field->short_name, 'type'=>$storage, 'offset'=>0, 'lifetime'=>$lifetime];
		}
		$geometry = Physical_Storage::projection_geometry($type) ?? throw self::invalid($name);
		foreach ($fields as &$field) $field['offset'] = $geometry['offsets'][$field['name']];
		unset($field, $active[$name]);
		$records[$name] = ['storage'=>$presence ? self::PRESENCE_STORAGE : self::STORAGE, 'identity'=>[$module, $name], 'collections'=>$collections,
			'size'=>$geometry['size'], 'alignment'=>$geometry['alignment'], 'fields'=>$fields];
	}

	/** Only an ordered Seen/Value cell may carry the qualified nullable payloads.
	 * @param array<string,array> $records
	 * @param array<string,bool> $active
	 * @return array{array,string}
	 */
	private static function presence_field(ast_record_declaration $record, ast_instance_field $field, nullable_type_definition $type,
		string $module, string $collections, array &$records, array &$active): array
	{
		if (array_keys($record->fields) !== ['Seen', 'Value'] || $field->short_name !== 'Value'
			|| $record->fields['Seen']->storage_type() !== type_bool::instance()) throw self::invalid($record->name());
		if ($type->resolved_payload() === type_int64::instance()) return [['nullable'=>'int64'], 'nullable-scalar'];
		if ($type === type_nullable_string::instance() && nullable_type_definition::reserved_layout('nullable_string') !== null) {
			return [['nullable'=>'string'], 'nullable-owned-text'];
		}
		if (!$type instanceof nullable_record_type_definition) throw self::invalid($record->name());
		$payload = $type->payload_type;
		self::describe($payload, $module, $collections, $records, $active);
		if (!self::guarded_payload($records[$payload->name], $records)) throw self::invalid($record->name());
		return [['nullable'=>['record'=>$payload->name]], 'nullable-inline-record'];
	}

	/** A compact vector can own closed presence rows with inline nullable integers and counted text.
	 * @param array $row Verified record with all children already described.
	 * @param array<string,array> $records
	 */
	private static function presence_vector_element(array $row, array $records): bool
	{
		if ($row['fields'] === []) return false;
		foreach ($row['fields'] as $field) {
			$qualified = match ($field['lifetime']) {
				'scalar', 'owned-text' => true,
				'nullable-scalar' => $field['type'] === ['nullable'=>'int64'],
				'inline-record' => self::presence_vector_element($records[$field['type']['record']], $records),
				default => false,
			};
			if (!$qualified) return false;
		}
		return true;
	}

	/** Guard completed inline scalar, counted text and child records as one optional payload.
	 * @param array $row Verified record with all children already described.
	 * @param array<string,array> $records
	 */
	private static function guarded_payload(array $row, array $records): bool
	{
		if ($row['fields'] === []) return true;
		if ($row['storage'] !== self::STORAGE) return false;
		foreach ($row['fields'] as $field) {
			if ($field['lifetime'] === 'inline-record') {
				if (!self::guarded_payload($records[$field['type']['record']], $records)) return false;
			} elseif (!in_array($field['lifetime'], ['scalar', 'owned-text'], true)) return false;
		}
		return true;
	}

	private static function invalid(string $name): \RuntimeException
	{
		return new \RuntimeException("Invalid Runtime 2 readonly projection: $name");
	}

	/** @param array[] $records Projection closure indexed by nominal name. */
	private static function symbol(string $module, string $export, string $result, string $storage, array $records, string $collections): string
	{
		ksort($records, \SORT_STRING);
		$contract = hash('sha256', json_encode([$storage, $module, $export, $result, $collections, $records], \JSON_THROW_ON_ERROR));
		return library_function::identity($module, $export) . '_projection_' . $contract;
	}

	/**
	 * Parse one declaration for each row in the verified generation. The prepared types rederive its physical facts.
	 * @param array[] $records Archived rows to validate and reconstruct.
	 * @return ast_file_node[] Source units indexed by nominal record name.
	 */
	public static function read(string $module, string $generation, array $records, mixed $collections): array
	{
		$headers = [];
		if ($records === []) return $headers;
		if (!is_string($collections) || !preg_match('/^[a-f0-9]{64}$/D', $collections)) throw self::invalid($module);
		foreach ($records as $name => $row) {
			Library_Record::identifier($name);
			if (array_keys($row) !== ['storage','identity','collections','size','alignment','fields']
				|| $row['identity'] !== [$module, $name] || $row['collections'] !== $collections
				|| !is_int($row['size']) || !is_int($row['alignment'])
				|| !is_array($row['fields']) || !array_is_list($row['fields'])
				|| ($row['fields'] === [] && ($row['storage'] !== self::PRESENCE_STORAGE || $row['size'] !== 1 || $row['alignment'] !== 1))) throw self::invalid($name);
			$fields = [];
			foreach ($row['fields'] as $field) {
				if (!is_array($field) || array_keys($field) !== ['name','type','offset','lifetime']
					|| !is_string($field['name']) || isset($fields[$field['name']])
					|| !is_int($field['offset']) || !is_string($field['lifetime'])) throw self::invalid($name);
				$type = self::field_source($name, $field['type'], $records, $row['storage'] === self::PRESENCE_STORAGE);
				$key = Library_Record::identifier($field['name']);
				$fields[$field['name']] = 'public readonly ' . $type . ' $' . $key . ';';
			}
			$path = 'interface_' . hash('sha256', "$module/$name/$generation") . '.phs';
			$source = new source_file($path, "data struct $name {" . implode('', $fields) . '}', flavor::php);
			$file = (new Source_Frontend())->collect($source);
			$file->declaration_nodes[0]->mark_archive_projection($row);
			$headers[$name] = $file;
		}
		return $headers;
	}

	/**
	 * Translate validated field metadata to source syntax for the consumer declaration.
	 * @param array[] $records Archive rows used to resolve nominal field references.
	 */
	private static function field_source(string $name, mixed $type, array $records, bool $presence): string
	{
		if (is_string($type) && isset(self::SCALARS[$type])) return self::SCALARS[$type];
		if (!is_array($type)) throw self::invalid($name);
		if ($presence && array_keys($type) === ['nullable']) {
			$payload = $type['nullable'];
			if ($payload === 'int64' || $payload === 'string') return '?' . self::SCALARS[$payload];
			if (is_array($payload) && array_keys($payload) === ['record'] && is_string($payload['record'])
				&& (($records[$payload['record']]['storage'] ?? null) === self::STORAGE
					|| ($records[$payload['record']]['fields'] ?? null) === [])) return '?' . Library_Record::identifier($payload['record']);
			throw self::invalid($name);
		}
		if (array_keys($type) === ['record'] && is_string($type['record']) && isset($records[$type['record']])) return Library_Record::identifier($type['record']);
		if (array_keys($type) !== ['vector','owner','element_size','element_alignment','element_stride']
			|| $type['owner'] !== 'compact32' || !is_int($type['element_size'])
			|| !is_int($type['element_alignment']) || !is_int($type['element_stride'])) throw self::invalid($name);
		$element = $type['vector'];
		if ($element === 'int64') return 'vector<int>';
		if (is_array($element) && array_keys($element) === ['record'] && is_string($element['record'])
			&& isset($records[$element['record']])) return 'vector<' . Library_Record::identifier($element['record']) . '>';
		throw self::invalid($name);
	}

	/**
	 * Bind the closed projection shape and collection generation to every actual projected export.
	 * @param mixed[] $functions Archive entries to check for projected callable descriptions, keyed by export name.
	 * @param array[] $records Archived projection rows indexed by nominal name.
	 * @return string[] Bound symbol names indexed by export name.
	 */
	public static function export_symbols(string $module, array $functions, array $records, mixed $collections): array
	{
		$symbols = $used = [];
		if ($records === []) return $symbols;
		foreach ($functions as $name => $row) {
			if (!is_string($name) || !is_array($row) || ($row['abi'] ?? null) !== Library_Inline_Record::ABI
				|| !is_string($row['result'] ?? null) || !preg_match('/^result<([A-Za-z_][A-Za-z_0-9]*)>$/D', $row['result'], $type)
				|| !isset($records[$type[1]])) continue;
			if (($row['parameters'] ?? null) !== [['name'=>$row['parameters'][0]['name'] ?? null, 'mode'=>'readonly_reference', 'type'=>'string']]) {
				throw self::invalid($name);
			}
			$closure = $active = [];
			self::reachable($type[1], $records, $closure, $active);
			$used += $closure;
			$symbols[$name] = self::symbol($module, $name, $row['result'], $closure[$type[1]]['storage'], $closure, $collections);
		}
		if (array_diff_key($records, $used)) throw self::invalid($module);
		return $symbols;
	}

	/**
	 * Collect the transitive record closure and reject cycles in the archive descriptions.
	 * @param array[] $records Available record rows keyed by nominal name.
	 * @param array[] $closure Validated reachable rows keyed by nominal name.
	 * @param true[] $active Nominal names on the current traversal path.
	 */
	private static function reachable(string $name, array $records, array &$closure, array &$active): void
	{
		if (isset($closure[$name])) return;
		if (isset($active[$name])) throw self::invalid($name);
		$active[$name] = true;
		foreach ($records[$name]['fields'] as $field) {
			$type = $field['type'];
			if (!is_array($type)) continue;
			$element = $type['vector'] ?? $type['nullable'] ?? $type;
			if (is_array($element)) self::reachable($element['record'], $records, $closure, $active);
		}
		unset($active[$name]);
		$closure[$name] = $records[$name];
	}

	/** Size of a regular archive member, excluding its fixed header and alignment byte. */
	private static function member_size(string $header): ?int
	{
		$bytes = trim(substr($header, 48, 10));
		return strlen($header) === 60 && substr($header, 58) === "`\n" && ctype_digit($bytes) ? (int)$bytes : null;
	}

	/** GNU ar stores big-endian offsets followed by the corresponding NUL-terminated symbols.
	 * @return array<string,int> A repeated symbol has no unambiguous offset.
	 */
	private static function gnu_index(string $index): array /** array<string,int> */
	{
		$count = unpack('N', $index)[1];
		if ($count > intdiv(strlen($index) - 4, 5)) throw self::invalid('archive index');
		$names = explode("\0", substr($index, 4 + $count * 4), $count + 1);
		if (count($names) !== $count + 1) throw self::invalid('archive index');
		array_pop($names);
		$offsets = [];
		foreach ($names as $i => $name) {
			$offsets[$name] = isset($offsets[$name]) ? 0 : unpack('N', $index, 4 + $i * 4)[1];
		}
		return $offsets;
	}

	/** The Darwin archive index and object members include their padded names in the payload. */
	private static function bsd_name(string $header, int $size /** uint64 */): int /** uint64 */
	{
		if (!preg_match('~^#1/([0-9]+)$~D', trim(substr($header, 0, 16)), $match)
			|| (int)$match[1] > $size) throw self::invalid('archive member name');
		return (int)$match[1];
	}

	/** Read a little-endian BSD ranlib table from the selected Mach-O archive.
	 * @return array<string,int>
	 */
	private static function bsd_index(string $header, string $index): array /** array<string,int> */
	{
		$start = self::bsd_name($header, strlen($index));
		if (!in_array(rtrim(substr($index, 0, $start), "\0"), ['__.SYMDEF', '__.SYMDEF SORTED'], true)
			|| $start + 8 > strlen($index)) throw self::invalid('archive index');
		$bytes = unpack('V', $index, $start)[1];
		$names = $start + 8 + $bytes;
		if ($bytes % 8 !== 0 || $names > strlen($index)) throw self::invalid('archive index');
		$length = unpack('V', $index, $names - 4)[1];
		if ($length > strlen($index) - $names) throw self::invalid('archive index');
		$table = substr($index, $names, $length);
		$offsets = [];
		for ($i = $start + 4; $i < $names - 4; $i += 8) {
			[$pos, $member] = array_values(unpack('V2', $index, $i));
			if ($pos >= $length || ($pos > 0 && $table[$pos - 1] !== "\0")
				|| ($end = strpos($table, "\0", $pos)) === false) throw self::invalid('archive index');
			$name = substr($table, $pos, $end - $pos);
			$offsets[$name] = isset($offsets[$name]) ? 0 : $member;
		}
		return $offsets;
	}

	/** Reject executable images and archive members for a different target. */
	private static function object(string $header, int $length /** uint64 */, string $format, int $machine /** uint32 */): bool
	{
		if (strlen($header) < 20) return false;
		return match ($format) {
			'coff' => unpack('v', $header)[1] === $machine && ($sections = unpack('v', $header, 2)[1]) > 0
				&& 20 + 40 * $sections <= $length && unpack('v', $header, 16)[1] === 0
				&& !(unpack('v', $header, 18)[1] & 0x2002),
			'elf' => str_starts_with($header, "\x7fELF\x02\x01") && $length >= 64
				&& unpack('v', $header, 16)[1] === 1 && unpack('v', $header, 18)[1] === $machine,
			'macho' => str_starts_with($header, "\xcf\xfa\xed\xfe") && $length >= 32
				&& unpack('V', $header, 4)[1] === $machine && unpack('V', $header, 12)[1] === 1,
			default => false,
		};
	}

	/** Verify the target archive index and each referenced relocatable object.
	 * @param string[] $symbols Required archive symbols indexed by export name.
	 */
	public static function verify_archive(string $path, array $symbols): void
	{
		if ($symbols === []) return;
		require_once __DIR__ . '/../metadata/sdk_target.php';
		$object = Sdk_Target::descriptor()['object'];
		$bsd = $object['format'] === 'macho';
		$stream = @fopen($path, 'rb');
		if ($stream === false) throw self::invalid('archive');
		try {
			$length = fstat($stream)['size'] ?? 0;
			$header = fread($stream, 68);
			$size = self::member_size(substr($header, 8));
			if (!str_starts_with($header, "!<arch>\n" . ($bsd ? '#1/' : '/ ')) || $size === null || $size < 4 || $size > $length - 68) {
				throw self::invalid('archive index');
			}
			$index = fread($stream, $size);
			if (strlen($index) !== $size) throw self::invalid('archive index');
			$offsets = $bsd ? self::bsd_index(substr($header, 8), $index) : self::gnu_index($index);
			foreach ($symbols as $name => $symbol) {
				$entry = ($bsd ? '_fn_' : 'fn_') . $symbol;
				$offset = $offsets[$entry] ?? 0;
				if (!$offset) throw self::invalid("$name archive binding");
				if ($offset < 68 + $size || $offset > $length - 80 || ($offset & 1) !== 0 || fseek($stream, $offset) !== 0) {
					throw self::invalid("$name archive member");
				}
				$record = fread($stream, 60);
				$member = self::member_size($record);
				if ($member === null || $member > $length - $offset - 60) throw self::invalid("$name archive member");
				$skip = $bsd ? self::bsd_name($record, $member) : 0;
				if ($member - $skip < 20 || ($skip && fseek($stream, $skip, SEEK_CUR) !== 0)
					|| !self::object(fread($stream, 20), $member - $skip, $object['format'], $object['machine'])) {
					throw self::invalid("$name archive member");
				}
			}
		} finally {
			fclose($stream);
		}
	}
}
