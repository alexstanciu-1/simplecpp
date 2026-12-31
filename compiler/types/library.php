<?php
declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/library_inline_record.php';
require_once __DIR__ . '/library_projection.php';
require_once __DIR__ . '/library_opaque_record.php';
require_once __DIR__ . '/library_regex_offset.php';
require_once __DIR__ . '/library_regex_fixed_order.php';
require_once __DIR__ . '/library_query.php';

/** Injective symbol encoding shared by interface validation and emission. */
final class Link_Identity
{
	/** Distinguish qualified names, separators and user names beginning with Q_. */
	public static function symbol(string $name): string
	{
		if (!str_contains($name, '\\') && !str_contains($name, ':') && !str_starts_with($name, 'Q_')) return $name;
		$parts = preg_split('/(\\\\|::|:)/', $name, flags: PREG_SPLIT_DELIM_CAPTURE);
		return 'Q_' . implode('_', array_map(static fn($part) => match ($part) {
			'\\' => 'ns',
			'::' => 'member',
			':' => 'internal',
			default => strlen($part) . '_' . $part,
		}, $parts));
	}
}

/** Archive declaration placeholder resolved against the consuming collection generation. */
final class library_collection extends type_definition implements standard_collection_arguments
{
	/** CONSTANTS */
	public const string NULLABLE_NUMBERED_MATRIX = 'vector<vector<nullable<string>>>';
	public const string NULLABLE_NAMED_ROWS = 'vector<hash<nullable<string>,string>>';
	public const string NULLABLE_NAMED_COLUMNS = 'hash<vector<nullable<string>>,string>';

	/** @var array<string,array{string,class-string<type_definition>|'vector<string>'|'hash<string,string>',?class-string<type_definition>}> */
	private const array SHAPES = [
		'vector<string>' => ['vector', type_string::class, null],
		'vector<vector<string>>' => ['vector', 'vector<string>', null],
		'vector<hash<string,string>>' => ['vector', 'hash<string,string>', null],
		'vector<int64>' => ['vector', type_int64::class, null],
		'vector<bool_t>' => ['vector', type_bool::class, null],
		'vector<float64>' => ['vector', type_float64::class, null],
		'hash<string,int64>' => ['hash', type_string::class, type_int64::class],
		'hash<string,string>' => ['hash', type_string::class, type_string::class],
		'hash<int64,int64>' => ['hash', type_int64::class, type_int64::class],
		'hash<int64,string>' => ['hash', type_int64::class, type_string::class],
		'hash<uint8,int64>' => ['hash', type_uint8::class, type_int64::class],
		'hash<vector<string>,string>' => ['hash', 'vector<string>', type_string::class],
	];

	/** CONSTRUCTOR */
	private function __construct(string $identity, public private(set) string $family,
		public private(set) type_definition $element, public private(set) ?type_definition $key)
	{
		parent::__construct($identity);
	}

	/** METHODS */
	public function collection_family(): string
	{
		return $this->family;
	}

	public function collection_element(): type_definition
	{
		return $this->element;
	}

	public function collection_key(): ?type_definition
	{
		return $this->key;
	}

	public function cpp_type(): string
	{
		throw new \LogicException('Unresolved standard collection archive slot');
	}

	/** STATIC METHODS */
	/** Intern a published collection identity and resolve its nested slot types recursively. */
	public static function for_identity(string $identity): ?self
	{
		static $instances = [];
		$shape = self::SHAPES[$identity] ?? null;
		if ($shape === null) return null;
		[$family, $element, $key] = $shape;
		$value = isset(self::SHAPES[$element]) ? self::for_identity($element) : $element::instance();
		return $instances[$identity] ??= new self($identity, $family, $value, $key === null ? null : $key::instance());
	}

	/** Exact nullable text collections for qualified regex capture slots. */
	public static function nullable_regex_row(string $kind): ?self
	{
		static $rows = [];
		if (nullable_type_definition::reserved_layout('nullable_string') === null) return null;
		$text = type_nullable_string::instance();
		return match ($kind) {
			'vector<nullable<string>>' => $rows[$kind] ??= new self($kind, 'vector', $text, null),
			'hash<nullable<string>,string>' => $rows[$kind] ??= new self($kind, 'hash', $text, type_string::instance()),
			self::NULLABLE_NUMBERED_MATRIX => $rows[$kind] ??= new self($kind, 'vector', self::nullable_regex_row('vector<nullable<string>>'), null),
			self::NULLABLE_NAMED_ROWS => $rows[$kind] ??= new self($kind, 'vector', self::nullable_regex_row('hash<nullable<string>,string>'), null),
			self::NULLABLE_NAMED_COLUMNS => $rows[$kind] ??= new self($kind, 'hash',
				self::nullable_regex_row('vector<nullable<string>>'), type_string::instance()),
			default => null,
		};
	}

	/** Resolve a nullable capture row only through the selected canonical collection origin. */
	public static function authored_nullable_regex_row(type_definition $type): ?self
	{
		$application = $type instanceof record_type_definition ? $type->application : null;
		$origin = $application?->origin;
		$family = $origin?->standard_family;
		if ($family === null || $origin->root()->type_availability->source_collection !== $family) return null;
		$arguments = $application->arguments;
		$vector = $family === 'vector' && count($arguments) === 1;
		$hash = $family === 'hash' && count($arguments) === 2 && $arguments[1] === type_string::instance();
		if (!$vector && !$hash) return null;
		$text = type_nullable_string::instance();
		$element = $arguments[0] === $text ? $text : self::authored_nullable_regex_row($arguments[0]);
		if ($element === null) return null;
		return self::nullable_regex_row($vector ? 'vector<' . $element->name . '>' : 'hash<' . $element->name . ',string>');
	}

	/** Keep the selected nominal capture or its supported nested row in the placeholder. */
	public static function regex_offset_collection(type_definition $element, string $family): ?self
	{
		if ($element instanceof self) {
			$numbered = in_array($element->name, [Library_Regex_Offset::VECTOR, Library_Regex_Offset::NULLABLE_VECTOR], true);
			$named = in_array($element->name, [Library_Regex_Offset::HASH, Library_Regex_Offset::NULLABLE_HASH], true);
			if (!$numbered && !($named && $family === 'vector')) return null;
		} elseif (!Library_Regex_Offset::admits($element)) return null;
		$identity = match ($family) {
			'vector' => 'vector<' . $element->name . '>',
			'hash' => 'hash<' . $element->name . ',string>',
			default => null,
		};
		if ($identity === null) return null;
		static $instances;
		$instances ??= new \WeakMap();
		$rows = $instances[$element] ?? [];
		$row = ($rows[$family] ?? null)?->get();
		if ($row !== null) return $row;
		$row = new self($identity, $family, $element, $family === 'hash' ? type_string::instance() : null);
		$rows[$family] = \WeakReference::create($row);
		$instances[$element] = $rows;
		return $row;
	}

	/** The canonical callback Element and its selected row dependencies travel together. */
	public static function regex_callback_table(owned_callable_type $callback): self
	{
		static $tables;
		$tables ??= new \WeakMap();
		$table = ($tables[$callback] ?? null)?->get();
		if ($table !== null) return $table;
		$table = new self('hash<' . $callback->name . ',string>', 'hash', $callback, type_string::instance());
		$tables[$callback] = \WeakReference::create($table);
		return $table;
	}

	/** Require a published positional collection and an exact element identity for this operation. */
	public static function authored_vector(?type_definition $type, type_definition ...$elements): bool
	{
		$collection = $type === null ? null : self::authored($type);
		return $collection !== null && $collection->key === null && in_array($collection->element, $elements, true);
	}

	/** Match the compiler-selected source origin and exact canonical arguments. */
	public static function authored(type_definition $type): ?self
	{
		if (!$type instanceof record_type_definition || ($application = $type->application) === null) return null;
		$origin = $application->origin;
		$family = $origin->standard_family;
		if ($family === null || $origin->root()->type_availability->source_collection !== $family) return null;
		$arguments = $application->arguments;
		if ($family === 'hash' && count($arguments) === 2 && $arguments[1] === type_string::instance()
			&& $arguments[0] instanceof owned_callable_type) {
			return Library_Regex_Callback::authored_table($arguments[0]);
		}
		$resolved = array_map(static fn(type_definition $argument) => self::authored($argument) ?? $argument, $arguments);
		if (($family === 'vector' && count($resolved) === 1
			|| $family === 'hash' && count($resolved) === 2 && $resolved[1] === type_string::instance())
			&& ($offset = self::regex_offset_collection($resolved[0], $family)) !== null) return $offset;
		$identity = $family . '<' . implode(',', array_map(static fn(type_definition $argument) => $argument->name, $resolved)) . '>';
		$collection = self::for_identity($identity);
		if ($collection === null) return null;
		$arguments = $collection->key === null ? [$collection->element] : [$collection->element, $collection->key];
		return $resolved === $arguments ? $collection : null;
	}
}

/** Only the installed typed regex capture entry points borrow an owned callable. */
final class Library_Regex_Callback
{
	public const string BOXED = 'function<string(mixed)>';
	public const string NUMBERED = 'function<string(vector<string>)>';
	public const string NAMED = 'function<string(hash<string,string>)>';
	public const string NULLABLE_NUMBERED = 'function<string(vector<nullable<string>>)>';
	public const string NULLABLE_NAMED = 'function<string(hash<nullable<string>,string>)>';
	public const string OFFSET_NUMBERED = 'function<string(vector<regex_offset_capture>)>';
	public const string OFFSET_NAMED = 'function<string(hash<regex_offset_capture,string>)>';
	public const string NULLABLE_OFFSET_NUMBERED = 'function<string(vector<regex_nullable_offset_capture>)>';
	public const string NULLABLE_OFFSET_NAMED = 'function<string(hash<regex_nullable_offset_capture,string>)>';
	private const array ROWS = [
		self::NULLABLE_OFFSET_NUMBERED=>Library_Regex_Offset::NULLABLE_VECTOR, self::NULLABLE_OFFSET_NAMED=>Library_Regex_Offset::NULLABLE_HASH,
		self::OFFSET_NUMBERED=>Library_Regex_Offset::VECTOR, self::OFFSET_NAMED=>Library_Regex_Offset::HASH,
		self::NUMBERED=>'vector<string>', self::NAMED=>'hash<string,string>',
		self::NULLABLE_NUMBERED=>'vector<nullable<string>>', self::NULLABLE_NAMED=>'hash<nullable<string>,string>',
	];
	private const array PREFIXES = [
		self::NUMBERED=>'', self::NAMED=>'named_', self::NULLABLE_NUMBERED=>'nullable_', self::NULLABLE_NAMED=>'nullable_named_',
		self::OFFSET_NUMBERED=>'offset_', self::OFFSET_NAMED=>'offset_named_',
		self::NULLABLE_OFFSET_NUMBERED=>'nullable_offset_', self::NULLABLE_OFFSET_NAMED=>'nullable_offset_named_',
	];
	private const array SUBJECTS = ['scalar', 'vector', 'int_keys', 'string_keys'];

	public static function slot(?string $module, string $key, int $index, bool $runtime_2): ?string
	{
		if (!$runtime_2 || $module !== 'runtime-regex' || $index !== 1 || !str_starts_with($key, 'regex\\callback_')) return null;
		$operation = substr($key, strlen('regex\\callback_'));
		if (str_starts_with($operation, 'rules_')) $operation = substr($operation, strlen('rules_'));
		return self::operation_identity($operation);
	}

	public static function table_slot(?string $module, string $key, int $index, bool $runtime_2): ?string
	{
		if (!$runtime_2 || $module !== 'runtime-regex' || $index !== 0 || !str_starts_with($key, 'regex\\callback_table_')) return null;
		return self::operation_identity(substr($key, strlen('regex\\callback_table_')));
	}

	/** Resolve a callback-table operation to its row identity under the selected boxed profile. */
	private static function operation_identity(string $operation): ?string
	{
		if (str_starts_with($operation, 'boxed_') && in_array(substr($operation, 6), self::SUBJECTS, true)) {
			return inline_box_type_definition::has_private_packed_history() ? self::BOXED : null;
		}
		foreach (self::PREFIXES as $identity => $prefix) {
			if (str_starts_with($operation, $prefix) && in_array(substr($operation, strlen($prefix)), self::SUBJECTS, true)) return $identity;
		}
		return null;
	}

	public static function prefix(string $identity): string
	{
		return $identity === self::BOXED ? 'boxed_' : self::PREFIXES[$identity];
	}

	public static function recognizes(string $identity): bool
	{
		return isset(self::ROWS[$identity]);
	}

	public static function type(type_definition $row): owned_callable_type
	{
		return callable_signature_index::element(new callback_type_definition(type_string::instance(), [$row]));
	}

	/** Recover the canonical row callable for a published callback identity. */
	public static function placeholder(string $identity, ?type_definition $offset = null): ?owned_callable_type
	{
		if ($identity === self::BOXED) {
			$row = inline_box_type_definition::has_private_packed_history() ? type_registry::resolve('mixed') : null;
			return $row instanceof inline_box_type_definition ? self::type($row) : null;
		}
		$kind = self::ROWS[$identity] ?? null;
		if ($kind === null) return null;
		$row = match ($identity) {
			self::OFFSET_NUMBERED, self::NULLABLE_OFFSET_NUMBERED => $offset === null ? null : library_collection::regex_offset_collection($offset, 'vector'),
			self::OFFSET_NAMED, self::NULLABLE_OFFSET_NAMED => $offset === null ? null : library_collection::regex_offset_collection($offset, 'hash'),
			default => library_collection::for_identity($kind) ?? library_collection::nullable_regex_row($kind),
		};
		if ($row?->name !== $kind) return null;
		return $row === null ? null : self::type($row);
	}

	/** @param array<string,ast_file_node> $nominal */
	public static function installed(string $identity, array $nominal): ?owned_callable_type
	{
		$name = in_array($identity, [self::NULLABLE_OFFSET_NUMBERED, self::NULLABLE_OFFSET_NAMED], true)
			? Library_Regex_Offset::NULLABLE_NAME : Library_Regex_Offset::NAME;
		return self::placeholder($identity, Library_Regex_Offset::installed_element($nominal, $name));
	}

	public static function table_name(string $identity): string
	{
		return 'hash<' . $identity . ',string>';
	}

	public static function table_identity(string $name): ?string
	{
		if (!str_starts_with($name, 'hash<') || !str_ends_with($name, ',string>')) return null;
		$identity = substr($name, 5, -strlen(',string>'));
		return self::recognizes($identity) || ($identity === self::BOXED && inline_box_type_definition::has_private_packed_history())
			? $identity : null;
	}

	public static function authored_table(owned_callable_type $callback): ?library_collection
	{
		$identity = self::signature_identity($callback->signature);
		if ($identity === null) return null;
		$row = library_collection::authored($callback->signature->inputs[0]);
		$normalized = self::placeholder($identity, $row?->element);
		return $normalized === null ? null : library_collection::regex_callback_table($normalized);
	}

	public static function archive_row(type_definition $type): ?library_collection
	{
		if (!$type instanceof owned_callable_type) return null;
		$row = $type->signature->inputs[0] ?? null;
		if (!$row instanceof library_collection || $type !== self::placeholder($type->name, $row->element)) return null;
		return $row;
	}

	/** Derive a callback row identity only for the published canonical element shapes. */
	public static function row_identity(?type_definition $type): ?string
	{
		if ($type === null) return null;
		if ($type instanceof inline_box_type_definition && $type === type_registry::resolve('mixed')
			&& inline_box_type_definition::has_private_packed_history()) return self::BOXED;
		$plain = library_collection::authored($type)?->name;
		if ($plain === self::ROWS[self::NUMBERED]) return self::NUMBERED;
		if ($plain === self::ROWS[self::NAMED]) return self::NAMED;
		if ($plain === self::ROWS[self::OFFSET_NUMBERED]) return self::OFFSET_NUMBERED;
		if ($plain === self::ROWS[self::OFFSET_NAMED]) return self::OFFSET_NAMED;
		if ($plain === self::ROWS[self::NULLABLE_OFFSET_NUMBERED]) return self::NULLABLE_OFFSET_NUMBERED;
		if ($plain === self::ROWS[self::NULLABLE_OFFSET_NAMED]) return self::NULLABLE_OFFSET_NAMED;
		return match (library_collection::authored_nullable_regex_row($type)?->name) {
			self::ROWS[self::NULLABLE_NUMBERED] => self::NULLABLE_NUMBERED,
			self::ROWS[self::NULLABLE_NAMED] => self::NULLABLE_NAMED,
			default => null,
		};
	}

	public static function signature_identity(callback_type_definition $signature): ?string
	{
		if ($signature->result !== type_string::instance() || count($signature->inputs) !== 1
			|| $signature->input_mode(0) !== passing_mode::value || $signature->reference_origin !== null
			|| $signature->variadic_slot !== null) return null;
		return self::row_identity($signature->inputs[0]);
	}

	public static function prepared(type_definition $type, string $identity): bool
	{
		return $type instanceof owned_callable_type && self::signature_identity($type->signature) === $identity;
	}
}

/** Ordinary interface identities. Collection applications belong to the consuming generation. */
enum library_value: string
{
	public const string BOXED_SERVICE = 'boxed-table-archive-v1';
	public const string MIXED_RESULT_SERVICE = 'authored-result-mixed';
	public const string MIXED_SENTINEL_SERVICE = 'authored-sentinel-mixed';
	public const string DYNAMIC_RESULT_SERVICE = 'authored-result-dynamic';

	case unit = 'void';
	case bytes_builder = 'text_builder';
	case parts_builder = 'string_parts_builder';
	case word = 'int64';
	case unsigned_word = 'uint64';
	case floating = 'float64';
	case boolean = 'bool';
	case mixed_box = 'mixed';
	case mixed_result = 'result<mixed>';
	case sentinel_mixed = 'result_or_false<mixed>';
	case dynamic_result = 'result<dynamic>';
	case dynamic_box = 'dynamic';
	case optional_word = 'nullable<int64>';
	case optional_bool = 'nullable<bool_t>';
	case optional_float = 'nullable<float64>';
	case optional_text = 'nullable<string>';
	case word_result = 'result<int64>';
	case boolean_result = 'result<bool_t>';
	case sentinel_word = 'result_or_false<int64>';
	case sentinel_text = 'result_or_false<string>';
	case text_result = 'result<string>';
	case text = 'string';
	case strings = 'vector<string>';
	case checked_strings = 'result<vector<string>>';
	case false_strings = 'result_or_false<vector<string>>';
	case false_indexed_strings = 'result_or_false<hash<string,int64>>';
	case false_string_hash = 'result_or_false<hash<string,string>>';
	case false_string_rows = 'result_or_false<vector<vector<string>>>';
	case false_named_rows = 'result_or_false<vector<hash<string,string>>>';

	/** Input and output admission are independent properties of an ordinary signature. */
	public function admits(passing_mode $mode): bool
	{
		return match ($this) {
			self::unit, self::unsigned_word => false,
			self::bytes_builder, self::parts_builder => $mode === passing_mode::reference || $mode === passing_mode::readonly_reference,
			self::word => $mode === passing_mode::value || $mode === passing_mode::reference,
			self::boolean, self::floating, self::dynamic_box => $mode === passing_mode::value,
			self::mixed_box => $mode === passing_mode::value || $mode === passing_mode::reference,
			self::mixed_result, self::sentinel_mixed, self::dynamic_result, self::word_result, self::boolean_result, self::sentinel_word, self::sentinel_text, self::text_result, self::checked_strings, self::false_strings, self::false_indexed_strings, self::false_string_hash, self::false_string_rows, self::false_named_rows => false,
			self::optional_word, self::optional_bool, self::optional_float, self::optional_text, self::text, self::strings => $mode === passing_mode::readonly_reference,
		};
	}

	public function boxed(): bool
	{
		return $this === self::mixed_box || $this === self::dynamic_box;
	}

	public static function boxed_result_archive(bool $runtime_2): bool
	{
		return $runtime_2 && inline_box_type_definition::has_private_json_probe();
	}

	public static function boxed_archive(bool $runtime_2): bool
	{
		return $runtime_2 && inline_box_type_definition::has_private_tables();
	}

	/** Select the archive service for a published boxed result transport. */
	public function boxed_result_service(): ?string
	{
		return match ($this) {
			self::mixed_result => self::MIXED_RESULT_SERVICE,
			self::sentinel_mixed => self::MIXED_SENTINEL_SERVICE,
			self::dynamic_result => self::DYNAMIC_RESULT_SERVICE,
			default => null,
		};
	}

	/** @param array<string,mixed> $row An ordinary published or received signature. */
	public static function uses_boxed_values(array $row): bool
	{
		$types = [$row['result'] ?? null, ...array_column(is_array($row['parameters'] ?? null) ? $row['parameters'] : [], 'type')];
		return array_any($types, static fn($type): bool => is_string($type) && (self::tryFrom($type)?->boxed() === true || self::tryFrom($type)?->boxed_result_service() !== null));
	}

	public function output(bool $runtime_2 = false): bool
	{
		if ($runtime_2 && $this === self::optional_word) return true;
		return !in_array($this, [self::floating, self::optional_word, self::optional_bool, self::optional_float, self::optional_text], true);
	}

	public function extended(): bool
	{
		return $this !== self::word && $this !== self::text && $this !== self::strings;
	}

	public function fresh(): bool
	{
		return $this === self::bytes_builder || $this === self::parts_builder || $this === self::text || $this === self::strings || $this === self::sentinel_text;
	}

	/** Physical fields in declaration order. The SDK and both emitters use one checked shape.
	 * @return array<string,string>
	 */
	public function fields(): array
	{
		return match ($this) {
			self::bytes_builder => ['bytes'=>'wide_u8'],
			self::parts_builder => ['parts'=>'wide_string', 'length'=>'i64'],
			default => throw new \LogicException('Expected an authored physical record'),
		};
	}

	/** Only the authorized fields unit can supply the private records behind the public identities. */
	public static function provider(type_definition $type): ?self
	{
		if (!$type instanceof record_type_definition || $type->application !== null) return null;
		$source = $type->declaration->root()->type_availability;
		if (!$source->byte_operations || $source->library !== 'runtime-fields') return null;
		return match ($type->name) {
			'fields\\TextBuilder' => self::bytes_builder,
			'fields\\StringPartsBuilder' => self::parts_builder,
			default => null,
		};
	}

	/** Qualified ordinary carrier identities for canonical collections. */
	public function collection_result_family(): ?string
	{
		return match ($this) {
			self::checked_strings => 'result',
			self::false_strings, self::false_indexed_strings, self::false_string_hash, self::false_string_rows, self::false_named_rows => 'result_or_false',
			default => null,
		};
	}

	/** Determine the collection dependency from the installed signature identity. */
	public static function requires_collections(string $identity): bool
	{
		return library_collection::for_identity($identity) !== null || ($identity === Library_Regex_Offset::RESULT || Library_Regex_Callback::recognizes($identity))
			|| Library_Regex_Callback::table_identity($identity) !== null
			|| self::tryFrom($identity)?->collection_result_family() !== null;
	}

	/** An ordinary result retains its closed set of qualified delivery conventions. */
	public static function prepared(type_definition $type, bool $runtime_2 = false): ?self
	{
		if ($type instanceof record_type_definition) {
			if ($runtime_2) return library_collection::authored($type)?->name === self::strings->value ? self::strings : self::provider($type);
			return Type_Resolution::published_collection($type) === self::strings->canonical() ? self::strings : self::provider($type);
		}
		if ($runtime_2 && $type instanceof aggregate_result_type_definition
			&& ($collection = library_collection::authored($type->payload_type)) !== null
			&& aggregate_result_type_definition::authored_collection_service($type->family, $type->payload_type) !== null) {
			return self::tryFrom($type->family . '<' . $collection->name . '>');
		}
		if ($type instanceof library_collection) return $runtime_2 ? self::tryFrom($type->name) : null;
		$value = $type === type_bool::instance() ? self::boolean : self::tryFrom($type->name);
		if ($value?->boxed() && (!self::boxed_archive($runtime_2) || !$type instanceof inline_box_type_definition)) return null;
		if ($value?->boxed_result_service() !== null && !self::boxed_result_archive($runtime_2)) return null;
		if ($value === self::sentinel_mixed && !inline_box_type_definition::has_private_packed_history()) return null;
		if (!$runtime_2 && in_array($value, [self::unsigned_word, self::text_result, self::word_result, self::boolean_result, self::optional_bool, self::optional_float], true)) return null;
		return $value !== self::strings && $value?->canonical() === $type ? $value : null;
	}

	/** Encode a qualified application by its published identity. Never export a native container. */
	public static function input(type_definition $type, passing_mode $mode, bool $runtime_2 = false, ?string $writable_collection = null,
		bool $batch_float = false): ?string
	{
		if ($type instanceof record_type_definition) {
			if ($provider = self::provider($type)) return $provider->admits($mode) ? $provider->value : null;
			if ($runtime_2) {
				$collection = library_collection::authored($type);
				if ($collection !== null && ($collection->element instanceof owned_callable_type || Library_Regex_Offset::admits($collection->element)
					|| ($collection->name === 'vector<float64>' && !$batch_float))) return null;
				if ($writable_collection !== null && $mode === passing_mode::reference) {
					$output = $collection ?? library_collection::authored_nullable_regex_row($type);
					return $output?->name === $writable_collection ? $writable_collection : null;
				}
				return $mode === passing_mode::readonly_reference && !($collection?->element instanceof library_collection) ? $collection?->name : null;
			}
			$published = Type_Resolution::published_collection($type);
			return $published && self::parameter($published->name, $mode) === $published ? $published->name : null;
		}
		$value = self::prepared($type, $runtime_2);
		return $value?->admits($mode) ? $value->value : null;
	}

	/** Accept only canonical applications in the active metadata, with arguments in declaration order. */
	public static function parameter(string $identity, passing_mode $mode, bool $runtime_2 = false, ?string $writable_collection = null,
		bool $batch_float = false): ?type_definition
	{
		if ($runtime_2 && $identity === $writable_collection && $mode === passing_mode::reference) {
			return library_collection::for_identity($identity) ?? library_collection::nullable_regex_row($identity);
		}
		$value = self::tryFrom($identity);
		if ($value) {
			if ($value->boxed() && !self::boxed_archive($runtime_2)) return null;
			if (!$runtime_2 && ($value === self::optional_bool || $value === self::optional_float)) return null;
			return $value->admits($mode) ? $value->canonical($runtime_2) : null;
		}
		if ($mode !== passing_mode::readonly_reference) return null;
		if ($runtime_2) {
			if ($identity === 'vector<float64>' && !$batch_float) return null;
			$collection = library_collection::for_identity($identity);
			return $collection?->element instanceof library_collection ? null : $collection;
		}
		if (!preg_match('/^([a-z_]+)<([a-z0-9_]+)(?:,([a-z0-9_]+))?>$/D', $identity, $parts)) return null;
		$element = type_registry::resolve(type_registry::scalar_source_spelling($parts[2]));
		$key = isset($parts[3]) ? type_registry::resolve(type_registry::scalar_source_spelling($parts[3])) : null;
		if (!$element || (isset($parts[3]) && !$key)) return null;
		$type = type_registry::specialize($parts[1], $element, $key);
		return ($type instanceof vector_type_definition || $type instanceof hash_type_definition) && $type->name === $identity ? $type : null;
	}

	/** Recover the canonical source identity for an installed slot. */
	public function canonical(bool $runtime_2 = false): type_definition
	{
		return match ($this) {
			self::unit => type_void::instance(),
			self::mixed_box, self::dynamic_box => type_registry::resolve($this->value)
				?? throw new \LogicException('Unpublished boxed archive type'),
			self::bytes_builder => type_text_builder::instance(),
			self::parts_builder => type_string_parts_builder::instance(),
			self::word => type_registry::integer(),
			self::unsigned_word => type_uint64::instance(),
			self::floating => type_float64::instance(),
			self::optional_word => type_nullable_int64::instance(),
			self::optional_bool => type_nullable_bool_t::instance(),
			self::optional_float => type_nullable_float64::instance(),
			self::optional_text => type_nullable_string::instance(),
			self::word_result => type_registry::specialize('result', type_registry::integer())
				?? throw new \LogicException('Missing canonical integer result'),
			self::boolean_result => type_registry::specialize('result', type_bool::instance())
				?? throw new \LogicException('Missing canonical boolean result'),
			self::sentinel_word => type_result_or_false_int64::instance(),
			self::sentinel_text => type_result_or_false_string::instance(),
			self::sentinel_mixed => aggregate_result_type_definition::of('result_or_false', type_registry::resolve('mixed')),
			self::mixed_result => type_registry::specialize('result', type_registry::resolve('mixed'))
				?? throw new \LogicException('Missing canonical mixed result'),
			self::dynamic_result => type_registry::specialize('result', type_dynamic::instance())
				?? throw new \LogicException('Missing canonical dynamic result'),
			self::text_result => type_registry::specialize('result', type_string::instance())
				?? throw new \LogicException('Missing canonical string result'),
			self::boolean => type_bool::instance(),
			self::text => type_string::instance(),
			self::checked_strings, self::false_strings => aggregate_result_type_definition::of($this->collection_result_family(),
				library_collection::for_identity(self::strings->value)),
			self::false_indexed_strings => aggregate_result_type_definition::of($this->collection_result_family(),
				library_collection::for_identity('hash<string,int64>')),
			self::false_string_hash => aggregate_result_type_definition::of($this->collection_result_family(),
				library_collection::for_identity('hash<string,string>')),
			self::false_string_rows => aggregate_result_type_definition::of($this->collection_result_family(),
				library_collection::for_identity('vector<vector<string>>')),
			self::false_named_rows => aggregate_result_type_definition::of($this->collection_result_family(),
				library_collection::for_identity('vector<hash<string,string>>')),
			self::strings => $runtime_2 ? library_collection::for_identity($this->value) : type_vector_string::instance(),
		};
	}
}

/** Imported declarations use ordinary published parameter binding and direct call delivery. */
final class library_function extends runtime_function
{
	/** CONSTANTS */
	private const string MANAGED_ABI = 'managed-v1';

	/** CONSTRUCTOR */
	/** @param type_definition[] $parameters
	 * @param string[] $labels
	 * @param passing_mode[] $modes
	 */
	private function __construct(string $name, string $symbol, array $parameters /** list<type_definition> */,
		type_definition $result, array $labels /** list<string> */, private array $modes /** list<passing_mode> */)
	{
		$collection = $result instanceof library_collection ? $result : library_collection::authored($result);
		$nominal = $result instanceof record_type_definition && $result->declaration->archive_construction_forbidden();
		parent::__construct($name, $parameters, $result, $symbol, '', parameter_names: $labels,
			fresh_owner: $collection?->name === library_value::strings->value || (!$nominal && library_value::prepared($result)?->fresh()),
			synchronous_reader: !in_array(passing_mode::reference, $modes, true));
	}

	/** METHODS */
	/** Use ordered modes even for slots beyond the native builtin bit masks. */
	public function is_const_reference(int $index /** uint32 */): bool
	{
		return ($this->modes[$index] ?? null) === passing_mode::readonly_reference;
	}

	public function is_reference(int $index /** uint32 */): bool
	{
		return ($this->modes[$index] ?? null) === passing_mode::reference;
	}

	public function needs_collections(): bool
	{
		return !$this->supports_collections([]);
	}

	/** @param array<string,string> $bindings */
	public function supports_collections(array $bindings /** array<string,string> */): bool
	{
		foreach ([...$this->parameters, $this->return_type_def()] as $type) {
			if ($type instanceof aggregate_result_type_definition) $type = $type->payload_type;
			while (($type = Library_Regex_Callback::archive_row($type) ?? $type) instanceof library_collection) {
				if (!isset($bindings[$type->family])) return false;
				$type = $type->element;
			}
			$family = match (true) {
				$type instanceof vector_type_definition => 'vector',
				$type instanceof hash_type_definition => 'hash',
				default => null,
			};
			if ($family !== null && !isset($bindings[$family])) return false;
		}
		return true;
	}

	/** Rebind only at a consuming site so its generation owns the records and dependency watches. */
	public function with_collections(callable $resolve): self
	{
		$apply = static function(type_definition $type) use ($resolve): type_definition {
			if (($row = Library_Regex_Callback::archive_row($type)) !== null) {
				return Library_Regex_Callback::type($resolve($row));
			}
			if (!$type instanceof vector_type_definition && !$type instanceof hash_type_definition && !$type instanceof library_collection) return $type;
			$record = $resolve($type);
			$matches = $type instanceof library_collection
				? (library_collection::authored($record) ?? library_collection::authored_nullable_regex_row($record)) === $type
				: Type_Resolution::published_collection($record) === $type;
			if (!$matches) throw new \LogicException('Mismatched standard collection application');
			return $record;
		};
		$result = $this->return_type_def();
		$result = $result instanceof aggregate_result_type_definition
			? aggregate_result_type_definition::of($result->family, $apply($result->payload_type))
			: $apply($result);
		return new self($this->name(), $this->symbol, array_map($apply, $this->parameters), $result, $this->parameter_names, $this->modes);
	}

	/** STATIC METHODS */
	/** Preserve the old word and managed signatures exactly. @param list<array<string,string>> $parameters */
	private static function abi(library_value $result, array $parameters /** list<array<string,string>> */): ?string
	{
		$managed = $result->fresh();
		if ($result->extended()) return 'ordinary-v2';
		foreach ($parameters as $parameter) {
			$type = library_value::tryFrom($parameter['type']);
			if (!$type || $type->extended() || $parameter['mode'] === passing_mode::reference->name) return 'ordinary-v2';
			$managed = $managed || $type->fresh();
		}
		return $managed ? self::MANAGED_ABI : null;
	}

	/** Match a prepared parameter to the archive transport allowed by its owner and argument mode. */
	public static function prepared_input(ast_parameter_declaration $parameter, ?string $owner, bool $runtime_2, ?string $writable_collection = null,
		bool $lock_output = false, ?string $regex_callback = null, ?string $regex_table = null, bool $batch_float = false): ?string
	{
		$fn = $parameter->parent;
		if ($fn instanceof ast_function_declaration && ($fn->parameters[1] ?? null) === $parameter
			&& self::fields_byte_predicate_slot($owner, $fn->name(), 1, $runtime_2)
			&& $parameter->mode === passing_mode::value && callback_type_definition::byte_predicate()->matches($parameter->type_def())) {
			return callback_type_definition::byte_predicate()->name;
		}
		if ($parameter->mode === passing_mode::reference && $fn instanceof ast_function_declaration
			&& self::mysqli_cursor_row_slot($owner, $fn->name(), 1, $runtime_2)
			&& ($fn->parameters[1] ?? null) === $parameter && $parameter->type_def() === type_dynamic::instance()) return 'dynamic';
		if ($parameter->mode === passing_mode::reference && $fn instanceof ast_function_declaration
			&& Library_Inline_Record::json_parse_output($owner, $fn->name(), 1, $runtime_2)
			&& ($fn->parameters[1] ?? null) === $parameter
			&& Library_Inline_Record::json_parse_diagnostic($parameter->type_def()) !== null) return 'nullable<json_parse_error>';
		if ($regex_callback !== null && $parameter->mode === passing_mode::readonly_reference
			&& Library_Regex_Callback::prepared($parameter->type_def(), $regex_callback)) return $regex_callback;
		if ($regex_table !== null && $parameter->mode === passing_mode::readonly_reference
			&& library_collection::authored($parameter->type_def())?->name === Library_Regex_Callback::table_name($regex_table)) {
			return Library_Regex_Callback::table_name($regex_table);
		}
		if ($runtime_2 && $writable_collection !== null && $parameter->mode === passing_mode::reference
			&& Library_Regex_Offset::prepared_match_output($parameter->type_def(), $writable_collection)) return $writable_collection;
		$input = library_value::input($parameter->type_def(), $parameter->mode, $runtime_2, $writable_collection, $batch_float);
		if ($input !== null) return $input;
		$writable = $lock_output && $parameter->mode === passing_mode::reference && $parameter->type_def()->name === 'file_lock_handle';
		if ($parameter->mode !== passing_mode::readonly_reference && !$writable) return null;
		$record = Library_Opaque_Record::record($parameter->type_def(), $owner, $runtime_2);
		return $record === null ? null : 'opaque<' . $record->name() . '>';
	}

	/** Only the two verified byte search entry points receive an ordinary scalar callback slot. */
	private static function fields_byte_predicate_slot(?string $module, string $key, int $slot, bool $runtime_2): bool
	{
		return $runtime_2 && $module === 'runtime-fields' && $slot === 1
			&& in_array($key, ['fields\\byte_predicate_first', 'fields\\byte_predicate_from'], true);
	}

	/** Admit special scalar outputs only on their qualified module surfaces. */
	public static function admits_result(?library_value $result, ?string $module, string $key, bool $runtime_2): bool
	{
		if ($result?->output($runtime_2)) return true;
		if ($runtime_2 && $module === 'runtime-mysqli' && $key === 'db_cursor_get_float'
			&& $result === library_value::floating) return true;
		if (!$runtime_2 || $result !== library_value::optional_text
			|| nullable_type_definition::reserved_layout('nullable_string') === null) return false;
		return match ($module) {
			'runtime-io' => $key === 'endpoint_read_line',
			'runtime-regex' => in_array($key,
				['regex\\filter_scalar', 'regex\\filter_scalar_limit', 'regex\\filter_scalar_count',
					'regex\\filter_scalar_rule_literal', 'regex\\filter_scalar_rule_list'], true),
			default => false,
		};
	}

	/** @param list<type_definition> $parameters @param list<passing_mode> $modes */
	public static function unix_void_endpoint(string $key, array $parameters, array $modes): bool
	{
		$connection = $parameters[0] ?? null;
		if (!$connection instanceof record_type_definition || ($modes[0] ?? null) !== passing_mode::readonly_reference) return false;
		$tail = array_slice($parameters, 1);
		return match ($key) {
			'endpoint_close_listener' => $connection->name === 'unix_listener' && !$tail,
			'endpoint_close_connection' => $connection->name === 'unix_connection' && !$tail,
			'endpoint_set_timeout' => $connection->name === 'unix_connection' && $tail === [type_int64::instance()]
				&& ($modes[1] ?? null) === passing_mode::value,
			'endpoint_write_all' => $connection->name === 'unix_connection' && $tail === [type_string::instance()]
				&& ($modes[1] ?? null) === passing_mode::readonly_reference,
			default => false,
		};
	}

	/** @return array<string,mixed> */
	public static function header(string $module, ast_function_declaration $fn, bool $runtime_2 = false): array
	{
		$parameters = [];
		$result = library_value::prepared($fn->return_type_def(), $runtime_2);
		$nominal = Library_Inline_Record::result($fn->return_type_def(), $module, $runtime_2);
		$direct = Library_Inline_Record::direct_result($fn, $module, $runtime_2);
		$offset_element = Library_Regex_Offset::result($fn, $runtime_2);
		$opaque = Library_Opaque_Record::result($fn->return_type_def(), $module, $runtime_2);
		$has_opaque = $opaque !== null;
		foreach ($fn->parameters as $index => $p) {
			$writable = $fn->root()->type_availability->publishes_preg_matches()
				? self::regex_preg_matches_slot($module, $fn->name(), $index, $runtime_2) : null;
			$callback = $fn->root()->type_availability->publishes_preg_matches()
				? Library_Regex_Callback::slot($module, $fn->name(), $index, $runtime_2) : null;
			$lock = self::filesystem_lock_output_slot($module, $fn->name(), $index, $runtime_2);
			$table = $fn->root()->type_availability->publishes_preg_matches()
				? Library_Regex_Callback::table_slot($module, $fn->name(), $index, $runtime_2) : null;
			$type = self::prepared_input($p, $module, $runtime_2, $writable, lock_output: $lock, regex_callback: $callback, regex_table: $table,
				batch_float: self::readonly_float_vector_slot($module, $fn->name(), $index, $runtime_2));
			$has_opaque = $has_opaque || str_starts_with($type, 'opaque<');
			$parameters[] = ['name'=>$p->name(), 'mode'=>$p->mode->name, 'type'=>$type];
		}
		$result_type = match (true) {
			$fn->projection_export !== null => $fn->projection_export->result,
			$nominal !== null => 'result<' . $nominal->name() . '>',
			$direct !== null => 'inline<' . $direct->name() . '>',
			$offset_element !== null => Library_Regex_Offset::RESULT,
			$opaque !== null => ($fn->return_type_def() instanceof aggregate_result_type_definition
				? $fn->return_type_def()->family : ($fn->return_type_def() instanceof nullable_record_type_definition ? 'nullable' : 'opaque')) . '<' . $opaque->name() . '>',
			default => $result->value,
		};
		$row = ['parameters'=>$parameters, 'result'=>$result_type,
			'symbol'=>'fn_' . ($fn->projection_export?->symbol ?? self::identity($module, $fn->name()))];
		$abi = match (true) {
			$has_opaque => Library_Opaque_Record::ABI,
			$nominal !== null || $fn->projection_export !== null => Library_Inline_Record::ABI,
			$offset_element !== null => 'ordinary-v2',
			default => self::abi($result, $parameters),
		};
		if ($abi !== null) $row['abi'] = $abi;
		return $row;
	}

	/** @param array<string,mixed> $row @param array<string,ast_file_node> $nominal */
	public static function installed(string $module, string $key, array $row, bool $runtime_2 = false, array $nominal = [], ?string $projection_symbol = null): self
	{
		$invalid = new \RuntimeException("Invalid exported signature in $module for $key");
		$result = is_string($row['result'] ?? null) ? library_value::tryFrom($row['result']) : null;
		$nominal_result = null;
		$offset_result = null;
		if ($runtime_2 && ($row['result'] ?? null) === Library_Regex_Offset::RESULT
			&& isset(type_registry::AUTHORED_AGGREGATE_RESULTS[Library_Regex_Offset::RESULT])) {
			$offset_result = Library_Regex_Offset::installed_result($module, $key, $nominal);
		}
		$opaque_abi = $runtime_2 && ($row['abi'] ?? null) === Library_Opaque_Record::ABI;
		if ($runtime_2 && (($row['abi'] ?? null) === Library_Inline_Record::ABI || $opaque_abi) && is_string($row['result'] ?? null)
			&& preg_match('/^result<([a-zA-Z_][a-zA-Z_0-9]*)>$/D', $row['result'], $payload)) {
			if (isset($nominal[$payload[1]]) && Library_Opaque_Record::installed_type($payload[1], $nominal) === null) $nominal_result = $nominal[$payload[1]]->declaration_nodes[0]->definition->record_result();
		}
		$direct = $opaque_abi ? match ([$module, $key, $row['result'] ?? null]) {
			['runtime-process', 'fragment_parse', 'inline<function_fragment>'] => Library_Inline_Record::PROCESS_FRAGMENT,
			['runtime-mysqli', 'db_transaction_status', 'inline<mysqli_transaction_state>'] => Library_Inline_Record::MYSQLI_STATUS,
			['runtime-fcgi', 'fcgi_request_read', 'inline<fcgi_request>'] => Library_Inline_Record::FCGI_REQUEST,
			default => null,
		} : null;
		if ($direct !== null) {
			$nominal_result = ($nominal[$direct] ?? null)?->declaration_nodes[0]->definition;
			if ($nominal_result === null) throw $invalid;
		}
		$nullable = $opaque_abi ? match ([$module, $key, $row['result'] ?? null]) {
			['runtime-fcgi', 'fcgi_accept', 'nullable<fcgi_exchange>'] => 'fcgi_exchange',
			['runtime-ui', 'ui_app_next_event', 'nullable<ui_event>'] => 'ui_event',
			['runtime-ui', 'ui_event_window', 'nullable<ui_window>'] => 'ui_window',
			['runtime-ui', 'ui_event_webview', 'nullable<webview>'] => 'webview',
			default => null,
		} : null;
		$has_opaque = $nullable !== null;
		if ($nullable !== null) {
			$opaque = Library_Opaque_Record::installed_type($nullable, $nominal);
			if ($opaque === null) throw $invalid;
			$nominal_result = $opaque->nullable_type();
		}
		if ($opaque_abi && is_string($row['result'] ?? null) && preg_match('/^(opaque|result|result_or_false|result_or_bool)<([a-zA-Z_][a-zA-Z_0-9]*)>$/D', $row['result'], $payload)) {
			$opaque = Library_Opaque_Record::installed_type($payload[2], $nominal);
			if ($opaque !== null) {
				if ($payload[1] === 'result_or_bool' && ($module !== 'runtime-mysqli' || $key !== 'db_query'
					|| !Library_Opaque_Record::mysqli_query_payload($opaque))) throw $invalid;
				if ($payload[1] === 'result' && (!defined(type_registry::class . '::AUTHORED_RECORD_RESULTS')
					|| !type_registry::AUTHORED_RECORD_RESULTS)) throw $invalid;
				$nominal_result = $payload[1] === 'opaque' ? $opaque : aggregate_result_type_definition::of($payload[1], $opaque);
				$has_opaque = true;
			}
		}
		if (($nominal_result === null && $offset_result === null && !self::admits_result($result, $module, $key, $runtime_2)) || ($result?->boxed() && !library_value::boxed_archive($runtime_2))
			|| ($result?->boxed_result_service() !== null && !library_value::boxed_result_archive($runtime_2))
			|| ($result === library_value::sentinel_mixed && !inline_box_type_definition::has_private_packed_history())
			|| (!$runtime_2 && in_array($result, [library_value::unsigned_word, library_value::text_result,
			library_value::word_result, library_value::boolean_result], true))
			|| !is_array($row['parameters'] ?? null) || !array_is_list($row['parameters'])) throw $invalid;
		if ($result?->collection_result_family() !== null && (!$runtime_2
			|| !isset(type_registry::AUTHORED_AGGREGATE_RESULTS[$result->value]))) throw $invalid;
		$labels = $parameters = $modes = [];
		foreach ($row['parameters'] as $index => $slot) {
			$label = $slot['name'] ?? null;
			$mode = match ($slot['mode'] ?? null) {
				'value' => passing_mode::value,
				'reference' => passing_mode::reference,
				'readonly_reference' => passing_mode::readonly_reference,
				default => null,
			};
			$writable = self::regex_preg_matches_slot($module, $key, $index, $runtime_2);
			$type = $mode && is_string($slot['type'] ?? null)
				? library_value::parameter($slot['type'], $mode, $runtime_2, $writable,
					self::readonly_float_vector_slot($module, $key, $index, $runtime_2)) : null;
			if ($type === null && $mode === passing_mode::value && self::fields_byte_predicate_slot($module, $key, $index, $runtime_2)
				&& ($slot['type'] ?? null) === callback_type_definition::byte_predicate()->name) $type = callback_type_definition::byte_predicate();
			if ($type === null && $writable !== null && $mode === passing_mode::reference && ($slot['type'] ?? null) === $writable) {
				$type = Library_Regex_Offset::installed_match_output($writable, $nominal);
			}
			$callback = Library_Regex_Callback::slot($module, $key, $index, $runtime_2);
			if ($type === null && $callback !== null && $mode === passing_mode::readonly_reference && ($slot['type'] ?? null) === $callback) {
				$type = Library_Regex_Callback::installed($callback, $nominal);
			}
			if ($type === null && $opaque_abi && $mode === passing_mode::reference && ($slot['type'] ?? null) === 'dynamic'
				&& self::mysqli_cursor_row_slot($module, $key, $index, $runtime_2)) $type = type_dynamic::instance();
			if ($type === null && $opaque_abi && $mode === passing_mode::reference && ($slot['type'] ?? null) === 'nullable<json_parse_error>'
				&& Library_Inline_Record::json_parse_output($module, $key, $index, $runtime_2)) {
				$diagnostic = $nominal[Library_Inline_Record::JSON_PARSE_ERROR] ?? null;
				if ($diagnostic !== null) $type = $diagnostic->declaration_nodes[0]->definition->nullable_type();
			}
			$table = Library_Regex_Callback::table_slot($module, $key, $index, $runtime_2);
			if ($type === null && $table !== null && $mode === passing_mode::readonly_reference
				&& ($slot['type'] ?? null) === Library_Regex_Callback::table_name($table)) {
				$element = Library_Regex_Callback::installed($table, $nominal);
				if ($element !== null) $type = library_collection::regex_callback_table($element);
			}
			$lock_output = self::filesystem_lock_output_slot($module, $key, $index, $runtime_2)
				&& $mode === passing_mode::reference && ($slot['type'] ?? null) === 'opaque<file_lock_handle>';
			if ($type === null && $opaque_abi && ($mode === passing_mode::readonly_reference || $lock_output)
				&& is_string($slot['type'] ?? null)
				&& preg_match('/^opaque<([a-zA-Z_][a-zA-Z_0-9]*)>$/D', $slot['type'], $payload)) {
				$type = Library_Opaque_Record::installed_type($payload[1], $nominal);
				$has_opaque = $has_opaque || $type !== null;
			}
			if (!$type || count($slot) !== 3
				|| !is_string($label) || !preg_match('/^[a-zA-Z_$][a-zA-Z_$0-9]*$/D', $label) || isset($labels[$label])) {
				throw new \RuntimeException("Invalid parameter in $key");
			}
			$labels[$label] = true;
			$parameters[] = $type;
			$modes[] = $mode;
		}
		if ($result === library_value::floating && (!$has_opaque || array_keys($labels) !== ['cursor', 'index']
			|| $modes !== [passing_mode::readonly_reference, passing_mode::value]
			|| $parameters !== [Library_Opaque_Record::installed_type('mysqli_cursor', $nominal), type_int64::instance()])) throw $invalid;
		if (self::mysqli_cursor_row_slot($module, $key, 1, $runtime_2) && (!$has_opaque || $result !== library_value::word
			|| array_keys($labels) !== ['cursor', 'row'] || $modes !== [passing_mode::readonly_reference, passing_mode::reference]
			|| $parameters !== [Library_Opaque_Record::installed_type('mysqli_cursor', $nominal), type_dynamic::instance()])) throw $invalid;
		if (self::mysqli_batch_float_slot($module, $key, 1, $runtime_2) && (!$has_opaque || $result !== library_value::boolean
			|| array_keys($labels) !== ['batch', 'values'] || $modes !== [passing_mode::readonly_reference, passing_mode::readonly_reference]
			|| $parameters !== [Library_Opaque_Record::installed_type('mysqli_batch', $nominal),
				library_collection::for_identity('vector<float64>')])) throw $invalid;
		if ($direct === Library_Inline_Record::PROCESS_FRAGMENT && (!$has_opaque || array_keys($labels) !== ['session', 'source', 'offset']
			|| $modes !== [passing_mode::readonly_reference, passing_mode::value, passing_mode::value]
			|| $parameters !== [Library_Opaque_Record::installed_type('fragment_session', $nominal),
				type_int64::instance(), type_int64::instance()])) throw $invalid;
		if ($direct === Library_Inline_Record::FCGI_REQUEST && (!$has_opaque || array_keys($labels) !== ['exchange']
			|| $modes !== [passing_mode::readonly_reference]
			|| $parameters !== [Library_Opaque_Record::installed_type('fcgi_exchange', $nominal)])) throw $invalid;
		if ($nullable === 'fcgi_exchange' && (array_keys($labels) !== ['listener', 'idle_ms']
			|| $modes !== [passing_mode::readonly_reference, passing_mode::value]
			|| $parameters !== [Library_Opaque_Record::installed_type('fcgi_listener', $nominal), type_int64::instance()])) throw $invalid;
		if ($direct === Library_Inline_Record::MYSQLI_STATUS && (!$has_opaque || array_keys($labels) !== ['db']
			|| $modes !== [passing_mode::readonly_reference] || $parameters !== [Library_Opaque_Record::installed_type('mysqli', $nominal)])) throw $invalid;
		if ($nullable === 'ui_event' && (array_keys($labels) !== ['app'] || $modes !== [passing_mode::readonly_reference]
			|| $parameters !== [Library_Opaque_Record::installed_type('ui_app', $nominal)])) throw $invalid;
		if (in_array($nullable, ['ui_window', 'webview'], true) && (array_keys($labels) !== ['event'] || $modes !== [passing_mode::readonly_reference]
			|| $parameters !== [Library_Opaque_Record::installed_type('ui_event', $nominal)])) throw $invalid;
		if ($nominal_result instanceof aggregate_result_type_definition && $nominal_result->family === 'result_or_bool'
			&& ($parameters !== [Library_Opaque_Record::installed_type('mysqli', $nominal), type_string::instance()]
				|| array_keys($labels) !== ['db', 'sql'] || $modes !== [passing_mode::readonly_reference, passing_mode::readonly_reference])) throw $invalid;
		// The SDK owns the managed record ABI. A public library cannot opt into
		// the private delivery convention by editing its interface.
		$has_builder = array_any($parameters, static fn($type) => $type instanceof text_builder_type);
		if ($result === library_value::unit && !$has_builder
			&& !($opaque_abi && self::desktop_void_endpoint($module, $key, $runtime_2, $parameters, array_keys($labels), $modes))
			&& !($opaque_abi && self::fcgi_void_endpoint($module, $key, $runtime_2, $parameters, array_keys($labels), $modes))
			&& !self::form_void_endpoint($module, $key, $runtime_2, $parameters, array_keys($labels), $modes)
			&& !self::process_void_endpoint($module, $key, $runtime_2, $parameters, array_keys($labels), $modes)
			&& !self::mysqli_close_endpoint($module, $key, $runtime_2, $parameters, array_keys($labels), $modes)
			&& !(self::datetime_sleep_endpoint($module, $key, $runtime_2) && $parameters === [type_int64::instance()]
				&& $modes === [passing_mode::value] && array_keys($labels) === ['millis'])
			&& !($opaque_abi && $module === 'runtime-io' && self::unix_void_endpoint($key, $parameters, $modes))) throw $invalid;
		if ($module !== 'runtime-fields' && ($has_builder || $result?->canonical($runtime_2) instanceof text_builder_type)) throw $invalid;
		$abi = match (true) {
			$has_opaque => Library_Opaque_Record::ABI,
			$nominal_result !== null => Library_Inline_Record::ABI,
			$offset_result !== null => 'ordinary-v2',
			default => self::abi($result, $row['parameters']),
		};
		if (($row['abi'] ?? null) !== $abi || count($row) !== ($abi === null ? 3 : 4)) throw $invalid;
		$symbol = $projection_symbol ?? self::identity($module, $key);
		if (($row['symbol'] ?? null) !== 'fn_' . $symbol) throw new \RuntimeException("Invalid link symbol for $key");
		return new self($key, $symbol, $parameters, $nominal_result ?? $offset_result ?? $result->canonical($runtime_2), array_keys($labels), $modes);
	}

	/** Only the installed filesystem lock endpoints publish a writable opaque record. */
	public static function filesystem_lock_output_slot(?string $module, string $key, int $slot, bool $runtime_2): bool
	{
		return $runtime_2 && $module === 'runtime-filesystem' && $slot === 0
			&& in_array($key, ['filesystem_lock_try', 'filesystem_lock_try_default', 'filesystem_lock_wait'], true);
	}

	/** Return the canonical writable slot identity only for qualified PHP capture endpoints. */
	public static function regex_preg_matches_slot(?string $module, string $key, int $index, bool $runtime_2): ?string
	{
		if (!$runtime_2 || $module !== 'runtime-regex' || $index !== 2) return null;
		return match ($key) {
			'regex\\preg_numbered', 'regex\\preg_numbered_flags', 'regex\\preg_numbered_from' => 'vector<string>',
			'regex\\preg_all_numbered', 'regex\\preg_all_numbered_flags', 'regex\\preg_all_numbered_from' => 'vector<vector<string>>',
			'regex\\preg_named', 'regex\\preg_named_flags', 'regex\\preg_named_from' => 'hash<string,string>',
			'regex\\preg_all_named_rows', 'regex\\preg_all_named_rows_flags', 'regex\\preg_all_named_rows_from' => 'vector<hash<string,string>>',
			'regex\\preg_all_named_columns', 'regex\\preg_all_named_columns_flags', 'regex\\preg_all_named_columns_from' => 'hash<vector<string>,string>',
			'regex\\preg_nullable_numbered', 'regex\\preg_nullable_numbered_flags', 'regex\\preg_nullable_numbered_from' => 'vector<nullable<string>>',
			'regex\\preg_nullable_named', 'regex\\preg_nullable_named_flags', 'regex\\preg_nullable_named_from' => 'hash<nullable<string>,string>',
			'regex\\preg_offset_numbered', 'regex\\preg_offset_numbered_flags', 'regex\\preg_offset_numbered_from' => Library_Regex_Offset::VECTOR,
			'regex\\preg_offset_named', 'regex\\preg_offset_named_flags', 'regex\\preg_offset_named_from' => Library_Regex_Offset::HASH,
			'regex\\preg_nullable_offset_numbered', 'regex\\preg_nullable_offset_numbered_flags', 'regex\\preg_nullable_offset_numbered_from' => Library_Regex_Offset::NULLABLE_VECTOR,
			'regex\\preg_nullable_offset_named', 'regex\\preg_nullable_offset_named_flags', 'regex\\preg_nullable_offset_named_from' => Library_Regex_Offset::NULLABLE_HASH,
			'regex\\preg_all_offset_numbered', 'regex\\preg_all_offset_numbered_flags', 'regex\\preg_all_offset_numbered_from' => Library_Regex_Offset::NUMBERED_MATRIX,
			'regex\\preg_all_offset_named_rows', 'regex\\preg_all_offset_named_rows_flags', 'regex\\preg_all_offset_named_rows_from' => Library_Regex_Offset::NAMED_ROWS,
			'regex\\preg_all_offset_named_columns', 'regex\\preg_all_offset_named_columns_flags', 'regex\\preg_all_offset_named_columns_from' => Library_Regex_Offset::NAMED_COLUMNS,
			'regex\\preg_all_nullable_numbered', 'regex\\preg_all_nullable_numbered_flags', 'regex\\preg_all_nullable_numbered_from' => library_collection::NULLABLE_NUMBERED_MATRIX,
			'regex\\preg_all_nullable_named_rows', 'regex\\preg_all_nullable_named_rows_flags', 'regex\\preg_all_nullable_named_rows_from' => library_collection::NULLABLE_NAMED_ROWS,
			'regex\\preg_all_nullable_named_columns', 'regex\\preg_all_nullable_named_columns_flags', 'regex\\preg_all_nullable_named_columns_from' => library_collection::NULLABLE_NAMED_COLUMNS,
			'regex\\preg_all_nullable_offset_numbered', 'regex\\preg_all_nullable_offset_numbered_flags', 'regex\\preg_all_nullable_offset_numbered_from' => Library_Regex_Offset::NULLABLE_NUMBERED_MATRIX,
			'regex\\preg_all_nullable_offset_named_rows', 'regex\\preg_all_nullable_offset_named_rows_flags', 'regex\\preg_all_nullable_offset_named_rows_from' => Library_Regex_Offset::NULLABLE_NAMED_ROWS,
			'regex\\preg_all_nullable_offset_named_columns', 'regex\\preg_all_nullable_offset_named_columns_flags', 'regex\\preg_all_nullable_offset_named_columns_from' => Library_Regex_Offset::NULLABLE_NAMED_COLUMNS,
			default => Library_Regex_Fixed_Order::writable_slot($key),
		};
	}

	/** Admit the installed form parser's fixed void signature.
	 * @param list<type_definition> $parameters
	 * @param list<string> $labels
	 * @param list<passing_mode> $modes
	 */
	public static function form_void_endpoint(?string $module, string $key, bool $runtime_2,
		array $parameters, array $labels, array $modes): bool
	{
		return $runtime_2 && $module === 'runtime-form' && $key === 'parse_form'
			&& inline_box_type_definition::has_private_packed_history()
			&& $parameters === [type_string::instance(), type_registry::resolve('mixed')]
			&& $labels === ['input', 'output']
			&& $modes === [passing_mode::readonly_reference, passing_mode::reference];
	}

	/** The clock archive has one fixed ordinary void endpoint. */
	public static function datetime_sleep_endpoint(?string $module, string $name, bool $runtime_2): bool
	{
		return $runtime_2 && $module === 'runtime-datetime-clock' && $name === 'datetime\\sleep_millis';
	}

	/** The application event queue can be exited through the exact opaque UI handle.
	 * @param type_definition[] $parameters
	 * @param string[] $labels
	 * @param passing_mode[] $modes
	 */
	public static function desktop_void_endpoint(?string $module, string $key, bool $runtime_2,
		array $parameters, array $labels, array $modes): bool
	{
		$app = $parameters[0] ?? null;
		return $runtime_2 && $module === 'runtime-ui' && in_array($key, ['ui_app_exit', 'webview_close'], true)
			&& $app instanceof record_type_definition && $app->name === ($key === 'ui_app_exit' ? 'ui_app' : 'webview')
			&& ($app->declaration->archive_opaque || Library_Opaque_Record::record($app, $module, true) !== null)
			&& $labels === [$key === 'ui_app_exit' ? 'app' : 'view'] && $modes === [passing_mode::readonly_reference];
	}

	/**
	 * FastCGI close and response roles use a checked ordinary return without a value slot.
	 * @param type_definition[] $parameters
	 * @param string[] $labels
	 * @param passing_mode[] $modes
	 */
	public static function fcgi_void_endpoint(?string $module, string $key, bool $runtime_2,
		array $parameters, array $labels, array $modes): bool
	{
		$handle = $parameters[0] ?? null;
		if (!$runtime_2 || $module !== 'runtime-fcgi' || !$handle instanceof record_type_definition
			|| (!$handle->declaration->archive_opaque && Library_Opaque_Record::record($handle, $module, true) === null)) return false;
		$owner = $handle->name;
		$borrow = passing_mode::readonly_reference;
		$text = type_string::instance();
		return match ($key) {
			'fcgi_close' => $owner === 'fcgi_listener' && $labels === ['listener'] && $modes === [$borrow],
			'fcgi_abandon' => $owner === 'fcgi_exchange' && $labels === ['exchange'] && $modes === [$borrow],
			'fcgi_response_header' => $owner === 'fcgi_exchange' && $labels === ['exchange', 'name', 'value']
				&& $modes === [$borrow, $borrow, $borrow] && array_slice($parameters, 1) === [$text, $text],
			'fcgi_reply' => $owner === 'fcgi_exchange' && $labels === ['exchange', 'status', 'body']
				&& $modes === [$borrow, passing_mode::value, $borrow] && array_slice($parameters, 1) === [type_int64::instance(), $text],
			default => false,
		};
	}

	/**
	 * The process stream void calls use a checked ordinary return without a value slot.
	 * @param type_definition[] $parameters
	 * @param string[] $labels
	 * @param passing_mode[] $modes
	 */
	public static function process_void_endpoint(?string $module, string $key, bool $runtime_2,
		array $parameters, array $labels, array $modes): bool
	{
		$channel = $parameters[0] ?? null;
		$record = $key === 'fragment_close' ? 'fragment_session' : 'process_channel';
		if (!$runtime_2 || $module !== 'runtime-process' || !$channel instanceof record_type_definition
			|| $channel->name !== $record || (!$channel->declaration->archive_opaque
				&& Library_Opaque_Record::record($channel, $module, true) === null)) return false;
		return match ($key) {
			'channel_close' => $parameters === [$channel] && $labels === ['channel']
				&& $modes === [passing_mode::readonly_reference],
			'fragment_close' => $parameters === [$channel] && $labels === ['session']
				&& $modes === [passing_mode::readonly_reference],
			'channel_renew' => $parameters === [$channel, type_int64::instance()] && $labels === ['channel', 'timeout_ms']
				&& $modes === [passing_mode::readonly_reference, passing_mode::value],
			default => false,
		};
	}

	/** Only the installed streaming cursor publishes a writable dynamic output. */
	private static function mysqli_cursor_row_slot(?string $module, string $key, int $slot, bool $runtime_2): bool
	{
		return $runtime_2 && $module === 'runtime-mysqli' && $key === 'db_cursor_next' && $slot === 1
			&& inline_box_type_definition::has_private_packed_history();
	}

	/** Only selected provider roles borrow the qualified readonly float vector. */
	public static function readonly_float_vector_slot(?string $module, string $key, int $slot, bool $runtime_2): bool
	{
		return self::mysqli_batch_float_slot($module, $key, $slot, $runtime_2)
			|| Library_Query::float_slot($module, $key, $slot, $runtime_2);
	}

	/** The batch float column is the qualified readonly float-vector archive input. */
	public static function mysqli_batch_float_slot(?string $module, string $key, int $slot, bool $runtime_2): bool
	{
		return $runtime_2 && $module === 'runtime-mysqli' && $key === 'db_batch_add_floats' && $slot === 1;
	}


	/** Closing mysqli aliases and clearing a batch use the checked void ABI.
	 * @param type_definition[] $parameters
	 * @param string[] $labels
	 * @param passing_mode[] $modes
	 */
	public static function mysqli_close_endpoint(?string $module, string $key, bool $runtime_2,
		array $parameters, array $labels, array $modes): bool
	{
		$contract = match ($key) {
			'db_close' => ['mysqli', 'db'],
			'db_statement_close' => ['mysqli_stmt', 'stmt'],
			'db_batch_clear' => ['mysqli_batch', 'batch'],
			default => null,
		};
		$owner = $parameters[0] ?? null;
		return $runtime_2 && $module === 'runtime-mysqli' && $contract !== null && $owner instanceof record_type_definition
			&& $owner->name === $contract[0] && ($owner->declaration->archive_owner === $module || Library_Opaque_Record::record($owner, $module, true) !== null)
			&& $parameters === [$owner] && $labels === [$contract[1]] && $modes === [passing_mode::readonly_reference];
	}

	/** Injective and independent of installation directory or backend. */
	public static function identity(string $module, string $name, bool $public = true): string
	{
		return ($public ? 'Q_export_' : 'Q_local_') . bin2hex($module) . '_' . bin2hex($name);
	}
}

/** A checked immutable generation. Only the direct owner contributes source names. */
final class library_package
{
	/** CONSTANTS */
	/** R2/R3 archives predate explicit value ABI requirements. Their physical contract is frozen. */
	private const string LEGACY_STRING_ABI = '740a7bef808d194be55a7abb29dc40243d0e2b87e120a24bfc574fe0d378ef27';

	public const array VALUE_ABIS = ['string' => type_registry::STRING_PROVIDER['fingerprint']];
	public const string NO_STRING = 'no-string-provider';

	/** CONSTRUCTOR */
	/**
	 * @param array<string,library_function|library_generic> $exports
	 * @param list<string> $artifacts
	 * @param array<string,string> $providers
	 * @param array<string,array> $records
	 * @param string[]|null $services Qualified archive service names in publication order.
	 * @param array<string,ast_file_node> $nominal_headers
	 */
	private function __construct(public private(set) array $exports, public private(set) array $artifacts,
		public private(set) array $providers, public private(set) array $records, public private(set) ?array $services,
		public private(set) array $nominal_headers, public private(set) ?string $sparse_cursor = null)
	{
	}

	/** STATIC METHODS */
	/** @return array<string,string> */
	public static function value_contract(string $abi): array
	{
		if (str_starts_with($abi, 'runtime_2-')) return ['scalar'=>$abi];
		return $abi === self::NO_STRING ? [] : ['string'=>$abi];
	}

	public static function target(?string $abi = null): string
	{
		if ($abi !== null && str_starts_with($abi, 'runtime_2-')) return Sdk_Target::descriptor()['library_target'];
		// The SDK, its optimization index and every linked archive must agree on owner access and final release.
		return PHP_OS_FAMILY . '-' . php_uname('m') . '-lp64-c-i64-v1-owner2';
	}

	/** Match Runtime 2 against its selected target. Preview retains its native LP64 contract. */
	public static function check_target(string $path, bool $runtime_2 = false): void
	{
		if ($runtime_2) {
			Llvm2_Target::facts($path);
			return;
		}
		$facts = json_decode(file_get_contents($path), true);
		if (($facts['char_bits'] ?? null) !== 8 || ($facts['pointer_bytes'] ?? null) !== 8
			|| ($facts['native_integers']['long']['size'] ?? null) !== 8 || ($facts['native_integers']['int']['size'] ?? null) !== 4) {
			throw new \RuntimeException("Incompatible library target facts in $path. Regenerate layout facts for " . self::target() . '.');
		}
	}

	/** Load without consulting the provider checkout or its private bindings. */
	public static function load(string $root, string $name, string $digest, ?string $string_abi = null, bool $installed_sparse = false): self
	{
		if (!preg_match('/^[a-f0-9]{64}$/D', $digest)) {
			throw new \RuntimeException("Invalid library generation: $name. Restore $root/module.json from the published package.");
		}
		try {
			return self::verify($root, $name, $digest, $string_abi, $installed_sparse);
		}
		catch (\RuntimeException $error) {
			throw new \RuntimeException($error->getMessage() . " (library $name at $root/$digest). "
				. "Reinstall $name or rebuild it with the selected SDK and target.", previous: $error);
		}
	}

	/** Validate the interface, archive identities and transitive closure together. */
	private static function verify(string $root, string $name, string $digest, ?string $string_abi, bool $installed_sparse): self
	{
		$bytes = @file_get_contents("$root/$digest/interface.json");
		if ($bytes === false || hash('sha256', $bytes) !== $digest) {
			$reason = $bytes === false ? 'missing or unreadable' : 'SHA-256 mismatch';
			throw new \RuntimeException("Stale library interface: $name (interface.json $reason)");
		}
		$meta = json_decode($bytes, true);
		if (($meta['target'] ?? null) !== self::target($string_abi)) {
			throw new \RuntimeException("Incompatible library: $name. Expected target " . self::target($string_abi));
		}
		if (($meta['schema'] ?? null) !== 1 || ($meta['module'] ?? null) !== $name
			|| empty($meta['archives']) || !is_array($meta['archives']) || !array_is_list($meta['archives'])
			|| (empty($meta['functions']) && empty($meta['records'])) || !is_array($meta['functions'] ?? null)) throw new \RuntimeException("Incompatible library: $name");
		$required = array_key_exists('value_abis', $meta) ? $meta['value_abis'] : ['string' => self::LEGACY_STRING_ABI];
		if ($required !== self::value_contract($string_abi ?? self::VALUE_ABIS['string'])) throw new \RuntimeException("Incompatible canonical value ABI: $name");
		$runtime_2 = str_starts_with($string_abi ?? '', 'runtime_2-');
		$sparse = null;
		if (array_key_exists('sparse_cursor', $meta)) {
			if (!$runtime_2 || !$installed_sparse || $name !== Llvm2_Sparse_Provider::MODULE)
				throw new \RuntimeException('Expected an installed Runtime 2 sparse cursor provider');
			$sparse = Llvm2_Sparse_Provider::archive_input($digest, $root);
		}
		$records = $meta['records'] ?? [];
		if (!is_array($records)) throw new \RuntimeException("Invalid record inventory in $name");
		$nominal = [];
		if ($records) require_once __DIR__ . '/library_record.php';
		$projections = [];
		foreach ($records as $key => $record) {
			if (!is_string($key) || !is_array($record)) throw new \RuntimeException("Invalid record interface in $name");
			if (!$runtime_2) continue;
			if ($name === 'runtime-process' && $key === Library_Inline_Record::PROCESS_FRAGMENT
				&& $record !== Library_Inline_Record::PROCESS_FRAGMENT_HEADER) {
				throw new \RuntimeException('Incompatible Runtime 2 function fragment fields');
			}
			if ($name === 'runtime-fcgi' && $key === Library_Inline_Record::FCGI_REQUEST
				&& $record !== Library_Inline_Record::FCGI_REQUEST_HEADER) throw new \RuntimeException('Incompatible Runtime 2 FastCGI request fields');
			if ($name === 'runtime-mysqli' && $key === Library_Inline_Record::MYSQLI_STATUS
				&& $record !== Library_Inline_Record::MYSQLI_STATUS_HEADER) {
				throw new \RuntimeException('Incompatible Runtime 2 mysqli transaction fields');
			}
			if ($name === Library_Regex_Offset::OWNER && in_array($key, [Library_Regex_Offset::NAME, Library_Regex_Offset::NULLABLE_NAME], true)) {
				$nominal[$key] = Library_Regex_Offset::read($key, $record);
			} elseif (in_array($record['storage'] ?? null, [Library_Inline_Record::STORAGE, Library_Inline_Record::MANAGED_STORAGE], true)) {
				$nominal[$key] = Library_Inline_Record::read($name, $key, $record);
				if (Library_Inline_Record::requires_collections($record) && !isset($meta['requires']['collections'])) {
					throw new \RuntimeException("Missing Runtime 2 collection generation for $key");
				}
			} elseif (Library_Projection::is_storage($record['storage'] ?? null)) {
				$projections[$key] = $record;
			} elseif (($record['storage'] ?? null) === Library_Opaque_Record::STORAGE
				|| ($name === 'runtime-json-document' && $key === 'json_node' && $record === Library_Opaque_Record::JSON_NODE_HEADER)) {
				$nominal[$key] = Library_Opaque_Record::read($name, $key, $record);
			} elseif ($sparse === null) Library_Record::validate_tagged_record($name, $key, $record);
		}
		$collections = $meta['requires']['collections'] ?? null;
		$nominal += Library_Projection::read($name, $digest, $projections, $collections);
		$projection_symbols = Library_Projection::export_symbols($name, $meta['functions'], $projections, $collections);
		$exports = $artifacts = [];
		foreach ($meta['functions'] as $key => $row) {
			if (!is_string($key) || !preg_match('/^[a-zA-Z_$][a-zA-Z_$0-9]*(?:\\\\[a-zA-Z_$][a-zA-Z_$0-9]*)*$/D', $key)
				|| str_starts_with($key, 'scpp\\native\\') || !is_array($row)) throw new \RuntimeException("Invalid exported signature in $name");
			if (library_value::uses_boxed_values($row)) {
				if (!library_value::boxed_archive($runtime_2)) {
					throw new \RuntimeException("Unavailable Runtime 2 boxed archive values: $name");
				}
				if (!is_array($meta['services'] ?? null) || !in_array(library_value::BOXED_SERVICE, $meta['services'], true)) {
					throw new \RuntimeException("Missing boxed archive requirement: $name");
				}
				$service = library_value::tryFrom(is_string($row['result'] ?? null) ? $row['result'] : '')?->boxed_result_service();
				if ($service !== null && !in_array($service, $meta['services'], true)) {
					throw new \RuntimeException("Missing boxed Result archive requirement: $name");
				}
			}
			if (isset($row['generic'])) {
				require_once __DIR__ . '/library_generic.php';
				$exports["func:$key"] = new library_generic($name, $key, $row, $runtime_2);
				continue;
			}
			$fn = library_function::installed($name, $key, $row, $runtime_2, $nominal, $projection_symbols[$key] ?? null);
			if ($fn->needs_collections() && !isset($meta['requires']['collections'])) {
				throw new \RuntimeException("Missing standard collections provider for $key");
			}
			$exports["func:$key"] = $fn;
		}
		foreach ($meta['archives'] as $hash) {
			if (!is_string($hash) || !preg_match('/^[a-f0-9]{64}$/D', $hash)) throw new \RuntimeException('Invalid archive identity');
			$path = "$root/$digest/$hash.a";
			if (!is_file($path) || @hash_file('sha256', $path) !== $hash) {
				throw new \RuntimeException("Missing or stale archive for $name ($hash.a)");
			}
			$artifacts[] = $path;
		}
		Library_Projection::verify_archive($artifacts[0], $projection_symbols);
		$providers = [$name => $digest];
		if (!is_array($meta['requires'] ?? null)) throw new \RuntimeException("Incomplete link closure: $name");
		foreach ($meta['requires'] as $owner => $generation) {
			if (!is_string($owner) || isset($providers[$owner]) || !is_string($generation) || !preg_match('/^[a-f0-9]{64}$/D', $generation)) {
				throw new \RuntimeException("Invalid dependency identity in $name");
			}
			$providers[$owner] = $generation;
		}
		$services = $meta['services'] ?? null;
		if (array_key_exists('services', $meta)) {
			if (!is_array($services) || !array_is_list($services)) throw new \RuntimeException("Invalid service dependencies for $name");
			$last = '';
			foreach ($services as $service) {
				if (!is_string($service) || strcmp($service, $last) <= 0) throw new \RuntimeException("Invalid service dependency for $name");
				$last = $service;
			}
		}
		return new self($exports, $artifacts, $providers, $records, $services, $nominal, $sparse);
	}
}

/** Prepared entry for the confined PHP mysqli retained-slot binding. */
final class mysqli_retained_binding extends runtime_function
{
	public const string SERVICE = 'mysqli-retained-slot-proof-v1';
	public const string BRIDGE = 'db_retained_slot_bridge';
	public const string MIXED_BRIDGE = 'db_retained_mixed_slot_bridge';

	/** Bind the retained statement slots to the bridge and its admitted scalar or boxed inputs. */
	public function __construct(type_definition $stmt, library_function $bridge, bool $mixed = false)
	{
		$types = [type_int64::class=>true, type_float64::class=>true, type_string::class=>true];
		if ($mixed) {
			$box = library_value::mixed_box->canonical(runtime_2: true);
			$types[$box::class] = true;
		}
		parent::__construct('bind_param', [$stmt, type_string::instance()], type_bool::instance(), $bridge->symbol, '',
			const_reference_mask: 3, receiver_method: true, retains_receiver: false, required_module: 'runtime-mysqli',
			retained_slot_types: $types, service_name: self::SERVICE);
	}
}

/** One synchronous ID slice with the preview's exact scalar-tail domain. */
final class mysqli_id_slice_binding extends runtime_function
{
	public const string SERVICE = 'mysqli-id-slice-v1';
	public const string BRIDGE = 'db_id_slice_bridge';

	/** Bind the statement bridge with a borrowed integer slice and an admitted scalar tail. */
	public function __construct(type_definition $stmt, library_function $bridge)
	{
		$ids = library_collection::for_identity('vector<int64>') ?? throw new \LogicException('Missing canonical integer vector');
		$word = type_int64::instance();
		parent::__construct('execute_id_slice', [$stmt, $ids, $word, $word, type_string::instance()],
			type_bool::instance(), $bridge->symbol, '', const_reference_mask: 19, receiver_method: true, retains_receiver: false,
			required_module: 'runtime-mysqli', value_tail_types: [type_int64::class=>true, type_float64::class=>true,
				type_string::class=>true, type_null::class=>true], borrowed_local: 1, synchronous_reader: true, service_name: self::SERVICE);
	}
}
