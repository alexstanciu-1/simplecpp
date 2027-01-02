<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Immutable application-wide selected module names; e.g. runtime-numeric enables its generated type exports. */
final class type_availability
{
	/** CONSTANTS */
	private const array REGEX_PREG_REPLACE_VARIANTS = [
		'string' => 'preg_replace_scalar',
		'vector<string>' => 'preg_replace_vector',
		'hash<string,int64>' => 'preg_replace_int_keys',
		'hash<string,string>' => 'preg_replace_string_keys',
	];
	private const array REGEX_PREG_FILTER_VARIANTS = [
		'string' => 'preg_filter_scalar',
		'mixed' => 'preg_filter_mixed',
		'vector<string>' => 'preg_filter_indexed',
		'hash<string,int64>' => 'preg_filter_int_keys',
		'hash<string,string>' => 'preg_filter_string_keys',
	];
	private const array REGEX_PHP_ALIASES = [
		'preg_quote' => 'regex_quote',
		'preg_jit_available' => 'regex_jit_available',
		'preg_split' => 'regex_split',
	];
	private const array REGEX_PREG_VARIANTS = [
		'hash<string,string>' => 'preg_match_named',
		'vector<nullable<string>>' => 'preg_match_nullable_numbered',
		'hash<nullable<string>,string>' => 'preg_match_nullable_named',
		Library_Regex_Offset::VECTOR => 'preg_match_offset_numbered',
		Library_Regex_Offset::HASH => 'preg_match_offset_named',
		Library_Regex_Offset::NULLABLE_VECTOR => 'preg_match_nullable_offset_numbered',
		Library_Regex_Offset::NULLABLE_HASH => 'preg_match_nullable_offset_named',
		Library_Regex_Offset::NUMBERED_MATRIX => 'preg_match_all_offset_numbered',
		Library_Regex_Offset::NAMED_ROWS => 'preg_match_all_offset_named_rows',
		Library_Regex_Offset::NAMED_COLUMNS => 'preg_match_all_offset_named_columns',
		library_collection::NULLABLE_NUMBERED_MATRIX => 'preg_match_all_nullable_numbered',
		library_collection::NULLABLE_NAMED_ROWS => 'preg_match_all_nullable_named_rows',
		library_collection::NULLABLE_NAMED_COLUMNS => 'preg_match_all_nullable_named_columns',
		Library_Regex_Offset::NULLABLE_NUMBERED_MATRIX => 'preg_match_all_nullable_offset_numbered',
		Library_Regex_Offset::NULLABLE_NAMED_ROWS => 'preg_match_all_nullable_offset_named_rows',
		Library_Regex_Offset::NULLABLE_NAMED_COLUMNS => 'preg_match_all_nullable_offset_named_columns',
		'vector<hash<string,string>>' => 'preg_match_all_named_rows',
		'hash<vector<string>,string>' => 'preg_match_all_named_columns',
	];

	private const array REGEX_CALLBACK_SUBJECTS = [
		'vector<string>' => 'vector',
		'hash<string,int64>' => 'int_keys',
		'hash<string,string>' => 'string_keys',
	];

	/** PROPERTIES */
	public private(set) bool $byte_operations = false;
	public private(set) bool $buffer_operations = false;
	/** Isolated host authorization for the verified checked sparse traversal provider. */
	public private(set) bool $sparse_cursor = false;
	/** Only the selected trusted source receives its family identity. */
	public private(set) ?string $source_collection = null;
	public private(set) bool $catalog_failures = false;
	/** @var array<string,true>|null Private product spellings, only in a reconstructed record header. */
	public private(set) ?array $layout_products = null;

	private ?native_abi_package $native = null;
	public private(set) ?string $library = null;
	/** @var array<string,library_function|library_generic> */
	private array $imports = [];
	private ?runtime_overloads $runtime_json = null;
	private ?json_decoder_contract $runtime_json_structural = null;
	private ?runtime_function $runtime_json_structural_error = null;
	/** @var array<string,runtime_function> Verified boxed source names for the opt-in v4 package. */
	private array $runtime_json_decoders = [];
	private ?runtime_function $runtime_json_float_format = null;
	private ?runtime_function $runtime_json_publication_float = null;
	/** @var array<string,runtime_function> Private operations for a trusted boxed JSON source unit. */
	private array $runtime_boxed_json_source = [];
	/** @var array<string,array{runtime_function,library_function}> Verified targets indexed by the installed source binding's symbol. */
	private array $runtime_json_exports = [];
	/** @var array<string,array{runtime_function,library_function}> Verified filesystem operations by their general spelling. */
	private array $runtime_filesystem = [];
	/** @var array<string,array{runtime_function,library_function}> Verified datetime functions by general spelling. */
	private array $runtime_datetime = [];
	/** @var array<string,runtime_function> Private checked clock endpoints and error constructor. */
	private array $runtime_datetime_clock = [];
	/** @var array<string,runtime_function> Private authored scheduler host boundary. */
	private array $runtime_cooperative_scheduler = [];
	/** @var array{runtime_function,array<int,library_function>}|null */
	private ?array $runtime_datetime_date = null;
	/** @var array{runtime_function,array<int,library_function>}|null */
	private ?array $runtime_datetime_strtotime = null;
	/** @var array{runtime_function,library_function}|null */
	private ?array $runtime_form = null;
	private ?runtime_function $runtime_form_warning = null;
	private ?runtime_function $runtime_datetime_utc_calendar = null;
	private ?runtime_function $runtime_datetime_local_calendar = null;
	private ?runtime_function $runtime_datetime_mktime = null;
	/** @var array<string,runtime_function> Private process observation bindings. */
	private array $runtime_process_engine = [];
	/** @var array<string,array{runtime_function,array<int,library_function>}> Staged PHP RSS aliases. */
	private array $runtime_process_usage = [];
	/** @var array<string,runtime_function> Private operations on the selected standard output stream. */
	private array $runtime_io_stdout = [];
	/** @var array<string,runtime_function> Private filesystem operations for the stream owner proof. */
	private array $runtime_io_stream_owner = [];
	/** @var array<string,array{runtime_function,library_function}> Verified public FastCGI roles. */
	private array $runtime_fcgi = [];
	/** @var array<string,runtime_function> */
	private array $runtime_fcgi_host = [];
	/** @var array<string,array{runtime_function,library_function}> Verified public UI roles. */
	private array $runtime_ui = [];
	/** @var array<string,array{runtime_function,array<int,library_function>}> */
	private array $runtime_json_document = [];
	/** @var array<string,array{runtime_function,library_function}> */
	private array $runtime_json_pull_reader = [];
	private ?library_function $runtime_json_cursor_decode = null;
	private ?library_function $runtime_json_cursor_tree = null;
	private ?json_decoder_contract $runtime_json_text_tree = null;
	private bool $runtime_json_tree_owners = false;
	/** @var array<string,library_function> */
	private array $runtime_json_record_steps = [];
	private bool $runtime_json_cursor_source = false;
	/** @var array<string,runtime_function> Private operations for authored GTK 3 state. */
	private array $runtime_ui_host = [];
	/** @var array<string,runtime_function> Private operations for authored Webview state. */
	private array $runtime_webview_host = [];
	/** @var array<string,array{runtime_function,array<int,library_function>}> Verified public file-stream roles. */
	private array $runtime_io = [];
	/** @var array<string,array{runtime_function,array<int,library_function>}> Verified regex roles by general spelling. */
	private array $runtime_regex = [];
	/** @var array{array, array}|array{} Verified ordered rule writers and collection readers. */
	private array $runtime_regex_rules = [];
	private ?runtime_archive_collection_overloads $runtime_preg_grep = null;
	private ?runtime_archive_collection_overloads $runtime_preg_filter = null;
	private ?runtime_archive_collection_overloads $runtime_preg_replace = null;

	/** @var array<string,runtime_function> Private PCRE2-8 bindings by source key. */
	private array $runtime_regex_engine = [];
	/** @var runtime_function[] Private curl engine bindings by source key. */
	private array $runtime_curl_engine = [];
	/** @var runtime_function[] Private mysqli engine bindings by source key. */
	private array $runtime_mysqli_engine = [];
	/** @var array[] Each public mysqli role pairs its function with verified exports by arity. */
	private array $runtime_mysqli = [];
	/** @var array[] Each curl role stores its binding, verified exports and PHP alias flag. */
	private array $runtime_curl = [];
	private ?runtime_function $runtime_filesystem_read = null;
	private ?runtime_function $runtime_filesystem_write = null;
	/** @var array<string,runtime_function> Private checked pathname operations. */
	private array $runtime_filesystem_operations = [];
	/** @var array<string,array<string,native_handle_operation>> One declared service site per private owner method. */
	public private(set) array $native_handle_methods = [];
	private ?runtime_function $runtime_datetime_utc_error = null;
	/** @var array<string,runtime_function|runtime_overloads> Installed fields roles by flavor-qualified spelling. */
	private array $runtime_fields = [];
	private ?runtime_function $runtime_field_value_error = null;
	public private(set) bool $error_message_parameter = false;
	public private(set) bool $originless_errors = false;
	/** @var array<string,array{runtime_function,array<int,library_function>}> Verified targets by source role symbol. */
	private array $runtime_field_exports = [];
	private ?runtime_archive_collection_overloads $runtime_query = null;
	/** @var array<string,runtime_function> */
	private array $runtime_query_source = [];
	/** @var array<string,array{runtime_function,array<int,library_function>}> */
	private array $runtime_query_exports = [];
	/** @var array<string,true> */
	private array $runtime_query_symbols = [];
	/** @var array<string,array<int,true>> Missing provider roles by supplied arity. -1 covers a complete binding. */
	private array $unavailable_roles = [];
	/** @var array<string,array> Direct dependencies' declaration-only record headers. */
	public private(set) array $records = [];
	/** @var array<string,ast_file_node> Exact declarations used by ordinary nominal return signatures. */
	public private(set) array $nominal_headers = [];
	/** @var array<string,string> Canonical family to installed declaration in this source closure. */
	public private(set) array $standard_collections = [];
	/** @var array<string,collection_fill_factory> */
	private array $fill_factories = [];
	/** @var array<string,bool> Available key representations under the active vector provider. */
	public private(set) array $position_index_keys = type_registry::POSITION_INDEX_KEYS;
	/** The provider supplies the job bridge and owns the joined list result. */
	public private(set) bool $segment_storage = false;
	/** The installed vector can grant a read segment for one caller-executed job. */
	public private(set) bool $caller_vector_segment = false;
	public private(set) bool $runtime_worker_batch = false;
	private ?runtime_function $runtime_balanced_range = null;
	/** @var array<string,array<int,string>> Qualified output-slot symbols by binding and arity. */
	public private(set) array $collection_io = [];
	/** @var array<string,array<int,string>> Ordinary export keys by generated binding and supplied arity. */
	public private(set) array $authored_aliases /** array<string,array<uint32,string>> */ = [];
	/** @var array<string,true> Optional provider headers absent from this verified SDK. */
	private array $missing_headers = [];
	/** @var array<string,array<string,string>> Copy-out symbols for native fields returning standard collections. */
	public private(set) array $collection_fields = [];
	/** @var array<string,array<string,list<string|int>>> Source-visible operations from the selected profile. */
	public private(set) array $collection_methods = [];
	/** @var array<string,array<string,string|bool|list<string>>> */
	public private(set) array $collection_projections = [];
	/** @var array<string,int> Internal grants validated by the active SDK. */
	public private(set) array $collection_access = [];
	public private(set) bool $explicit_collections = false;
	/** Host-attached definitions bind by canonical role outside the application class namespace. */
	private bool $private_collection_symbols = false;
	/** @var array<string,true> Host-attached families granted ordinary owned callable elements. */
	private array $source_owned_callable_elements = [];
	public private(set) ?string $interface_digest = null;

	/** @var bool[] Native owning membership index; no module or session references. */
	private array $modules /** array<string,bool> */;

	/** @var array<string,array<string,array>> Activated SDK subsets, indexed by native symbol. */
	private array $partial_modules = [];
	/** @var array<string,true> Synchronous renderer families with a verified row and subject profile. */
	public private(set) array $callback_groups = [];
	/** @var array<string,true> Ordered pattern inputs in addition to the selected subject grants. */
	public private(set) array $rewrite_rules = [];
	/** @var array<string,array<string,array<int,list<array>>>> Grants per family, supplied arity and physical signature. */
	private array $partial_overloads = [];
	/** @var array<string,array<string,true>> Verified structural providers by their visitor entry header. */
	private array $partial_structural = [];
	/** @var array<string,array<string,true>> Canonical names explicitly supplied by a partial module. */
	private array $partial_types = [];
	/** @var array<string,array<string,true>> Exact constant symbols, including their language surface. */
	private array $partial_constants = [];

	/** CONSTRUCTOR */
	/** @param string[] $modules */
	public function __construct(array $modules /** list<string> */ = [], public private(set) bool $general_api = false)
	{
		$selected = array_fill_keys($modules, true);
		ksort($selected);
		$this->modules = $selected;
	}

	/** METHODS */
	/** Retain the verified imports and projection declarations for the selected library.
	 * @param array<string,library_function|library_generic> $imports
	 * @param array<string,array> $records
	 * @param ast_file_node[] $nominal_headers Imported nominal declarations by record name.
	 */
	public function with_library(?string $library, array $imports, array $records = [], array $nominal_headers = []): self
	{
		$copy = clone $this;
		$copy->library = $library;
		$copy->imports = $imports;
		$copy->records = $records;
		$copy->nominal_headers = $nominal_headers;
		$copy->interface_digest = hash('sha256', json_encode([$library, $records, array_map(static fn($fn) => $fn instanceof library_generic
			? [$fn->semantic_digest, $fn->physical_digest] : [$fn->physical_signature(), $fn->parameter_names], $imports)], JSON_THROW_ON_ERROR));
		return $copy;
	}

	/** @param array<string,mixed> $profile */
	public function bind_standard_collections(array $profile, bool $explicit): void
	{
		collection_contract::validate($profile);
		$bindings = $profile['bindings'];
		if (!$bindings || $this->standard_collections) throw new \LogicException('Expected one standard collection provider');
		$this->segment_storage = $profile['segment_storage'] ?? false;
		$this->position_index_keys = $profile['position_index_keys'] ?? [];
		$this->collection_io = Collection_IO::profile($profile);
		$this->authored_aliases = Authored_Roles::bind($profile['aliases'] ?? [], $this->imports, $this->collection_io);
		if (isset($profile['fields']) || $this->library === 'runtime-fields' || isset($profile['bootstrap_roles'])) {
			foreach (array_diff_key(Authored_Roles::catalog($profile['role_profile'] ?? 'managed-v1'), $profile['aliases'] ?? []) as $key => $names) {
				[$source, $arity] = str_starts_with($key, 'overload:') ? runtime_overloads::published_variant($key) : [runtime_functions::resolve($key), -1];
				if ($source instanceof runtime_function) $this->unavailable_roles[$source->role_key()][$arity] = true;
			}
		}
		$this->missing_headers = $profile['missing_headers'] ?? [];
		$this->bind_collection_roles($profile, $explicit);
	}

	/** Bind the PHP overloads selected by the installed Runtime 2 catalog. */
	public function bind_runtime_json(library_package $package): void
	{
		if (!$this->allows('runtime-json') || $this->runtime_json !== null || isset($this->imports['func:json_encode'])) {
			throw new \RuntimeException('Conflicting Runtime 2 JSON provider');
		}
		$variants = $signatures = [];
		foreach (Authored_Roles::runtime_json($package) as [$source, $target]) {
			if ($source->name() === 'json_encode') $variants[$source->parameters[0]::class] = $source;
			else {
				$key = 'func:' . $source->name();
				if (isset($this->imports[$key])) throw new \RuntimeException('Conflicting Runtime 2 JSON provider');
				$this->runtime_json_decoders[$key] = $source;
			}
			$this->runtime_json_exports[$source->symbol] = [$source, $target];
			$signatures[] = [$source->physical_signature(), $target->physical_signature()];
		}
		$this->runtime_json = new json_encoder_overloads($variants, '');
		$this->interface_digest = hash('sha256', json_encode([$this->interface_digest, $package->providers, $signatures], JSON_THROW_ON_ERROR));
	}

	/** @return list<library_function> */
	public function json_record_encoders(): array
	{
		$targets = [];
		foreach ($this->runtime_json_exports as [$source, $target]) {
			if ($source->name() === 'json_encode') $targets[] = $target;
		}
		return $targets;
	}

	/** Bind verified pull-reader exports and their cursor services under the selected JSON provider. */
	public function bind_runtime_json_pull_reader(library_package $package): void
	{
		$module = 'runtime-json-reader';
		if ($this->runtime_json === null || !$this->allows($module) || $this->runtime_json_pull_reader) {
			throw new \RuntimeException('Conflicting Runtime 2 JSON pull reader provider');
		}
		[$bindings, $cursor, $tree, $text_tree, $owners, $steps] = Authored_Roles::runtime_json_pull_reader($package);
		$signatures = [];
		foreach ($bindings as $name => [$source, $target]) {
			if (isset($this->imports['func:' . $name])) throw new \RuntimeException("Conflicting Runtime 2 JSON pull reader export: $name");
			$signatures[] = [$source->physical_signature(), $target->physical_signature()];
		}
		if ($cursor !== null) $signatures[] = $cursor->physical_signature();
		$this->runtime_json_cursor_decode = $cursor;
		if ($tree !== null) $signatures[] = $tree->physical_signature();
		$this->runtime_json_cursor_tree = $tree;
		if ($owners !== null) $signatures[] = $owners->physical_signature();
		$this->runtime_json_tree_owners = $owners !== null;
		foreach ($steps as $step) $signatures[] = $step->physical_signature();
		$this->runtime_json_record_steps = $steps;
		if ($text_tree !== null) {
			$signatures[] = $text_tree->physical_signature();
			$this->runtime_json_text_tree = new json_decoder_contract('', nominal_text: $text_tree);
		}
		$this->bind_nominal_headers($module, $package);
		$this->runtime_json_pull_reader = $bindings;
		$this->interface_digest = hash('sha256', json_encode([$this->interface_digest, $package->providers, $signatures], JSON_THROW_ON_ERROR));
	}

	public function json_cursor_decode(bool $tree = false): ?library_function
	{
		return $tree ? $this->runtime_json_cursor_tree : $this->runtime_json_cursor_decode;
	}

	public function json_text_tree(): ?json_decoder_contract
	{
		return $this->runtime_json_text_tree;
	}

	public function json_tree_owners(): bool
	{
		return $this->runtime_json_tree_owners;
	}

	/** @return array<string,library_function> */
	public function json_record_steps(): array
	{
		if (!$this->runtime_json_record_steps) return [];
		$steps = $this->runtime_json_record_steps;
		foreach (['begin_array', 'next_element', 'read_string', 'read_integer', 'read_boolean', 'reject'] as $name) {
			$steps[$name] = $this->runtime_json_pull_reader['json_reader_' . $name][1];
		}
		return $steps;
	}

	public function json_owner_result(type_definition $payload): bool
	{
		return $this->json_tree_owners() && ($record = Resolved_Value::shared_payload($payload)) !== null
			&& !Resolved_Value::allows_absence($payload) && $record->declaration->kind === record_kind::class_type && $record->declaration->is_data
			&& defined(type_registry::class . '::AUTHORED_OWNER_RESULTS') && type_registry::AUTHORED_OWNER_RESULTS;
	}

	public function bind_runtime_json_cursor_source(): void
	{
		if ($this->library !== 'runtime-json-reader' || $this->runtime_json_cursor_source) {
			throw new \LogicException('Expected an unbound Runtime 2 JSON cursor publisher');
		}
		$this->runtime_json_cursor_source = true;
		$this->interface_digest = hash('sha256', $this->interface_digest . '|runtime-2-json-cursor-decode');
	}

	/** The installed reader's default constructs fresh state through the existing factory. */
	public function json_pull_reader_default(record_type_definition $type): ?library_function
	{
		$factory = $this->runtime_json_pull_reader['json_pull_reader_create'][1] ?? null;
		return $factory?->return_type_def() === $type ? $factory : null;
	}

	public function json_pull_reader_operation(type_definition $type, string $method): ?runtime_function
	{
		$binding = $this->runtime_json_pull_reader['json_reader_' . $method][0] ?? null;
		return ($binding->parameters[0] ?? null) === $type ? $binding : null;
	}

	/** Bind document operations to their verified exports and nominal record declarations. */
	public function bind_runtime_json_document(library_package $package): void
	{
		$module = 'runtime-json-document';
		if ($this->runtime_json === null || !$this->allows($module) || $this->runtime_json_document) {
			throw new \RuntimeException('Conflicting Runtime 2 JSON document provider');
		}
		$bindings = Authored_Roles::runtime_json_document($package);
		$signatures = [];
		foreach ($bindings as $name => [$source, $targets]) {
			if (isset($this->imports['func:' . $name])) throw new \RuntimeException("Conflicting Runtime 2 JSON document export: $name");
			$signatures[] = [$source->physical_signature(), array_map(static fn($target) => $target->physical_signature(), $targets)];
		}
		$this->bind_nominal_headers($module, $package);
		$this->runtime_json_document = $bindings;
		$this->interface_digest = hash('sha256', json_encode([$this->interface_digest, $package->providers, $signatures], JSON_THROW_ON_ERROR));
	}

	/** Bind the structural reader and its primitive and sequence operations to the active JSON provider. */
	public function bind_runtime_json_structural(library_package $package): void
	{
		if ($this->runtime_json === null || $this->runtime_json_structural !== null || isset($this->imports['func:json_decode_as'])) {
			throw new \RuntimeException('Conflicting Runtime 2 JSON structural reader');
		}
		[$reader, $primitives, $sequences] = Authored_Roles::runtime_json_structural($package);
		if ($sequences !== null) $this->bind_nominal_headers('runtime-json-structural', $package);
		$this->runtime_json_structural = new json_decoder_contract('', nominal_text: $reader,
			nominal_primitives: $primitives, nominal_sequences: $sequences);
		$this->interface_digest = hash('sha256', json_encode([$this->interface_digest, $package->providers,
			$reader->physical_signature(), $primitives?->physical_signature(), $sequences?->physical_signature()], JSON_THROW_ON_ERROR));
	}

	/** Only a prepared nominal use reports an unavailable optional companion. */
	public function bind_unavailable_runtime_json_structural(string $error): void
	{
		$this->runtime_json_structural = new json_decoder_contract('', nominal_text_error: $error);
		$this->interface_digest = hash('sha256', $this->interface_digest . '|json-structural-unavailable|' . $error);
	}

	/** Bind the admitted source roles selected by the installed Runtime 2 catalog. */
	public function bind_runtime_filesystem(library_package $package): void
	{
		if (!$this->allows('runtime-filesystem') || $this->runtime_filesystem) {
			throw new \RuntimeException('Conflicting Runtime 2 filesystem provider');
		}
		$bindings = $signatures = [];
		foreach (Authored_Roles::runtime_filesystem($package) as [$source, $target, $default]) {
			$name = $source->name();
			$php = match ($name) {
				'fs_exists' => 'file_exists',
				'fs_basename', 'fs_dirname', 'fs_is_file', 'fs_is_dir', 'fs_is_link', 'fs_rename', 'fs_mkdir', 'fs_rmdir', 'fs_touch', 'fs_copy' => substr($name, 3),
				default => null,
			};
			if (isset($this->imports['func:' . $name]) || ($php !== null && isset($this->imports['func:' . $php]))) {
				throw new \RuntimeException('Conflicting Runtime 2 filesystem provider');
			}
			$bindings[$name] = [$source, $target, $default];
			$signatures[] = [$source->physical_signature(), $target->physical_signature()];
			if ($default !== null) $signatures[] = $default->physical_signature();
		}
		$this->bind_nominal_headers('runtime-filesystem', $package);
		$this->runtime_filesystem = $bindings;
		$this->interface_digest = hash('sha256', json_encode([$this->interface_digest, $package->providers, $signatures], JSON_THROW_ON_ERROR));
	}

	/** Attach exactly the canonical declarations used by the package exports. */
	private function bind_nominal_headers(string $module, library_package $package): void
	{
		foreach ($package->nominal_headers as $name => $file) {
			if (isset($this->records[$name]) && ($this->nominal_headers[$name] ?? null) !== $file) {
				throw new \RuntimeException("Conflicting library record: $name");
			}
			$this->records[$name] = [$module, $package->records[$name]];
			$this->nominal_headers[$name] = $file;
		}
	}

	/** Bind the UTC roles and any installed clocks selected by the trusted Runtime 2 catalog. */
	public function bind_runtime_datetime(library_package $package, ?library_package $clock): void
	{
		$conflict = new \RuntimeException($clock === null ? 'Conflicting Runtime 2 UTC datetime provider'
			: 'Conflicting Runtime 2 datetime provider');
		if (!$this->allows('runtime-datetime-utc') || !$this->allows('runtime-numeric') || $this->runtime_datetime) {
			throw $conflict;
		}
		$roles = Authored_Roles::runtime_datetime($package);
		$providers = $package->providers;
		if ($clock !== null) {
			if (!$this->allows('runtime-datetime-clock') || isset($this->imports['func:time'])) throw $conflict;
			array_push($roles, ...Authored_Roles::runtime_datetime_clock($clock));
			$providers += $clock->providers;
		}
		$bindings = $signatures = [];
		foreach ($roles as [$source, $target]) {
			$name = $source->name();
			if (isset($this->imports['func:' . $name])) throw $conflict;
			$bindings[$name] = [$source, $target];
			$signatures[] = [$source->physical_signature(), $target->physical_signature()];
		}
		$this->runtime_datetime = $bindings;
		$this->interface_digest = hash('sha256', json_encode([$this->interface_digest, $providers, $signatures], JSON_THROW_ON_ERROR));
	}

	/** Bind the staged PHP date alias and its separately published arities. */
	public function bind_runtime_datetime_date(library_package $package): void
	{
		if (!$this->allows('runtime-datetime-date') || $this->runtime_datetime_date !== null || isset($this->imports['func:date'])) {
			throw new \RuntimeException('Conflicting Runtime 2 PHP date provider');
		}
		$this->runtime_datetime_date = Authored_Roles::runtime_datetime_date($package);
		$this->interface_digest = hash('sha256', json_encode([$this->interface_digest, $package->providers], JSON_THROW_ON_ERROR));
	}

	/** Grant RSS measurement and shell capture only to the trusted process publisher.
	 * @param array<string,array{string,array<string,array{unit:string,field:string,method:string}>}> $handles
	 */
	public function bind_runtime_process_engine(bool $usage_only = false, array $handles = []): void
	{
		if ($this->library !== 'runtime-process' || $this->runtime_process_engine) {
			throw new \LogicException('Expected an unbound private Runtime 2 process publisher');
		}
		$word = type_int64::instance();
		$text = type_string::instance();
		$truth = type_bool::instance();
		$shell = Runtime_Requirements::PROCESS_SHELL;
		$this->runtime_process_engine = [
			'func:process_peak_rss_kib' => new runtime_function('process_peak_rss_kib', [],
				$word, 'process.peak_rss_kib', '', service_name: 'process-peak-rss'),
			'func:process_current_rss_pages' => new runtime_function('process_current_rss_pages', [$word],
				$word, 'process.current_rss_pages', '', reference_mask: 1, service_name: 'process-current-rss'),
		];
		if ($usage_only) {
			if ($handles) throw new \LogicException('Unexpected pipe handles for RSS-only publication');
			$this->interface_digest = hash('sha256', $this->interface_digest . '|runtime-2-process-rss');
			return;
		}
		if (!$handles) throw new \LogicException('Expected private process pipe handle bindings');
		$this->runtime_process_engine += [
			'func:process_pipe_open' => new runtime_function('process_pipe_open', [$text],
				$word, 'process.pipe_open', '', const_reference_mask: 1, synchronous_reader: true, service_name: $shell),
			'func:process_pipe_read' => new runtime_function('process_pipe_read', [$word],
				$text, 'process.pipe_read', '', fresh_owner: true, service_name: $shell),
			'func:process_pipe_failed' => new runtime_function('process_pipe_failed', [$word],
				$truth, 'process.pipe_failed', '', service_name: $shell),
			'func:process_pipe_close' => new runtime_function('process_pipe_close', [$word],
				$truth, 'process.pipe_close', '', service_name: $shell),
			'func:process_pipe_failure' => new runtime_function('process_pipe_failure', [$text],
				type_registry::exception(), 'exception.originless', '', const_reference_mask: 1, synchronous_reader: true),
			'func:process_child_failure' => new runtime_function('process_child_failure', [$text],
				type_registry::exception(), 'exception.originless', '', const_reference_mask: 1, synchronous_reader: true),
		];
		$this->bind_handle_operations($this->runtime_process_engine, $handles, 0);
		$child = Runtime_Requirements::PROCESS_CHILD;
		$operations = [
			'sigchld'=>[[], $word, 0],
			'owned'=>[[$word], $truth, 0],
			'observe'=>[[$word, $word], $word, 0],
			'signal'=>[[$word], $word, 0],
			'reap'=>[[$word, $word, $word, $word], $word, 12],
			'elapsed'=>[[$word], $word, 0],
			'delay'=>[[], type_void::instance(), 0],
			'close_token'=>[[$word], $word, 0],
			'drop'=>[[$word], type_void::instance(), 0],
			'capture'=>[[$word, $word, $word], $text, 4],
			'error_text'=>[[$word], $text, 0],
		];
		foreach ($operations as $operation => [$inputs, $result, $references]) {
			$name = 'process_child_' . $operation;
			$host = $operation === 'close_token' ? 'close' : $operation;
			$this->runtime_process_engine['func:' . $name] = new runtime_function($name, $inputs, $result,
				'process.child_' . $host, '', reference_mask: $references, fresh_owner: $result === $text, service_name: $child);
		}
		$this->runtime_process_engine['func:process_child_launch'] = new runtime_function('process_child_launch',
			[$text, $text, $text, $word, $text, $word, $word], $word, 'process.child_launch', '',
			reference_mask: 96, const_reference_mask: 23, synchronous_reader: true, service_name: $child);
		$channel = Runtime_Requirements::PROCESS_CHANNEL;
		$this->runtime_process_engine += [
			'func:process_channel_launch' => new runtime_function('process_channel_launch',
				[$text, $text, $text, $word, $word, $word], $word, 'process.channel_launch', '',
				reference_mask: 48, const_reference_mask: 7, synchronous_reader: true, service_name: $channel),
			'func:process_channel_now' => new runtime_function('process_channel_now', [], $word, 'process.channel_now', '', service_name: $channel),
			'func:process_channel_ready' => new runtime_function('process_channel_ready', [$word, $word, $word], $word,
				'process.channel_ready', '', service_name: $channel),
			'func:process_channel_receive' => new runtime_function('process_channel_receive', [$word], $word,
				'process.channel_receive', '', service_name: $channel),
			'func:process_channel_take' => new runtime_function('process_channel_take', [$word, $word], $text,
				'process.channel_take', '', fresh_owner: true, service_name: $channel),
			'func:process_channel_send' => new runtime_function('process_channel_send', [$word, $text, $word], $word,
				'process.channel_send', '', const_reference_mask: 2, synchronous_reader: true, service_name: $channel),
		];
		$fragment = Runtime_Requirements::PROCESS_FRAGMENT;
		$this->runtime_process_engine += [
			'func:process_fragment_launch' => new runtime_function('process_fragment_launch',
				[$text, $text, $text, $word, $word, $word], $word, 'process.fragment_launch', '',
				reference_mask: 48, const_reference_mask: 7, synchronous_reader: true, service_name: $fragment),
			'func:process_fragment_ready' => new runtime_function('process_fragment_ready', [$word, $word, $word], $word,
				'process.fragment_ready', '', service_name: $fragment),
			'func:process_fragment_stderr' => new runtime_function('process_fragment_stderr', [$word], $word,
				'process.fragment_stderr', '', service_name: $fragment),
		];
		$this->interface_digest = hash('sha256', $this->interface_digest . '|runtime-2-process-fragment');
	}

	/** Constructors and members are available on the exact installed PHP channel type. */
	public function process_channel_operation(type_definition $type, string $operation, flavor $flavor): ?runtime_function
	{
		if ($flavor !== flavor::php) return null;
		$source = $this->runtime_process_usage['process_channel_' . $operation][0] ?? null;
		$owner = $operation === 'open' ? $source?->return_type_def() : ($source?->parameters[0] ?? null);
		return $owner === $type ? $source : null;
	}

	/** Bind the staged PHP process aliases from the verified archive. */
	public function bind_runtime_process_usage(library_package $package): void
	{
		$conflict = new \RuntimeException('Conflicting Runtime 2 process provider');
		if (!$this->allows('runtime-process') || $this->runtime_process_usage) throw $conflict;
		$bindings = Authored_Roles::runtime_process_usage($package);
		foreach ($bindings as $name => $_) {
			if (isset($this->imports['func:' . $name])) throw $conflict;
		}
		$this->bind_nominal_headers('runtime-process', $package);
		$this->runtime_process_usage = $bindings;
		$this->interface_digest = hash('sha256', json_encode([$this->interface_digest, $package->providers], JSON_THROW_ON_ERROR));
	}

	public function publishes_unix_endpoints(): bool
	{
		return isset($this->runtime_io_stream_owner['func:unix_host_listen']);
	}

	/** Admit raw Unix descriptors only to the library that owns the endpoint states. */
	public function bind_runtime_unix_endpoints(): void
	{
		if ($this->library !== 'runtime-io' || !$this->runtime_io_stream_owner || $this->publishes_unix_endpoints()) {
			throw new \LogicException('Expected an authorized Runtime 2 Unix endpoint publisher');
		}
		$text = type_string::instance();
		$word = type_int64::instance();
		$float = type_float64::instance();
		$bool = type_bool::instance();
		$unit = type_void::instance();
		$bindings = [
			'listen'=>[[$text, $word, $word], $word, 6, 1],
			'unlink'=>[[$text, $word, $word], $unit, 0, 1],
			'connect'=>[[$text], $word, 0, 1],
			'accept'=>[[$word, $float], $word, 0, 0],
			'valid_seconds'=>[[$float], $bool, 0, 0],
			'close'=>[[$word], $unit, 0, 0],
			'receive'=>[[$word, $word], $text, 2, 0],
			'send'=>[[$word, $text, $word], $word, 0, 2],
			'set_timeout'=>[[$word, $word], $bool, 0, 0],
			'require_timeout'=>[[$bool], $unit, 0, 0],
			'require_updated'=>[[$bool], $unit, 0, 0],
			'require_write'=>[[$bool], $unit, 0, 0],
		];
		foreach ($bindings as $role => [$parameters, $result, $write, $borrow]) {
			$name = 'unix_host_' . $role;
			$this->runtime_io_stream_owner["func:$name"] = new runtime_function($name, $parameters,
				$result, "io.unix_$role", '', reference_mask: $write, const_reference_mask: $borrow,
				synchronous_reader: true, fresh_owner: $role === 'receive', service_name: Runtime_Requirements::IO_UNIX);
		}
	}

	/** Keep GTK operations confined to the authored UI provider. */
	public function bind_runtime_ui_host(): void
	{
		if ($this->library !== 'runtime-ui' || $this->runtime_ui_host) {
			throw new \LogicException('Expected an authorized Runtime 2 GTK publisher');
		}
		$word = type_int64::instance();
		$text = type_string::instance();
		$unit = type_void::instance();
		$bool = type_bool::instance();
		foreach ([
			'initialize'=>[[], $bool], 'owner'=>[[], $bool], 'require_owner'=>[[], $unit], 'event_order'=>[[], $word],
			'title_valid'=>[[$text], $bool], 'window'=>[[$text, $word, $word], $word],
			'show'=>[[$word], $unit], 'close'=>[[$word], $unit], 'closed_at'=>[[$word], $word],
			'drop'=>[[$word], $unit], 'poll'=>[[], $unit],
		] as $role => [$inputs, $result]) {
			$name = "ui_host_$role";
			$this->runtime_ui_host["func:$name"] = new runtime_function($name, $inputs, $result, "ui.$role", '',
				const_reference_mask: ($inputs[0] ?? null) === $text ? 1 : 0, synchronous_reader: true,
				service_name: Runtime_Requirements::UI_GTK);
		}
		$this->interface_digest = hash('sha256', $this->interface_digest . '|' . Runtime_Requirements::UI_GTK);
	}

	/** Confine the WebKit transport to the GTK archive used by the private desktop proof. */
	public function bind_runtime_webview_host(): void
	{
		if ($this->library !== 'runtime-ui' || !$this->runtime_ui_host || $this->runtime_webview_host) {
			throw new \LogicException('Expected an authorized Runtime 2 Webview proof publisher');
		}
		$word = type_int64::instance();
		$text = type_string::instance();
		$unit = type_void::instance();
		$bool = type_bool::instance();
		foreach ([
			'stage_website'=>[[], $word, 0], 'stage_html'=>[[], $word, 0], 'stage_folder'=>[[$text], $word, 1],
			'attach'=>[[$word, $word], $bool, 0], 'drop'=>[[$word], $unit, 0],
			'load_uri'=>[[$word, $text], $unit, 2], 'load_html'=>[[$word, $text], $unit, 2], 'load_folder'=>[[$word], $unit, 0],
			'evaluate'=>[[$word, $text], $unit, 2], 'normalize_json'=>[[$text], $text, 1],
			'error_json'=>[[$text, $text], $text, 3], 'reply'=>[[$word, $word, $word, $text], $unit, 8],
			'event_take'=>[[$word], $word, 0], 'event_drop'=>[[$word], $unit, 0],
			'event_kind'=>[[$word], $word, 0], 'event_request'=>[[$word], $word, 0], 'event_order'=>[[$word], $word, 0],
			'event_uri'=>[[$word], $text, 0], 'event_message'=>[[$word], $text, 0],
			'event_command'=>[[$word], $text, 0], 'event_payload'=>[[$word], $text, 0],
		] as $role => [$inputs, $result, $borrows]) {
			$name = "webview_host_$role";
			$this->runtime_webview_host["func:$name"] = new runtime_function($name, $inputs, $result, "webview.$role", '',
				const_reference_mask: $borrows, synchronous_reader: true, fresh_owner: $result === $text,
				service_name: Runtime_Requirements::WEBVIEW_HOST);
		}
		$this->interface_digest = hash('sha256', $this->interface_digest . '|' . Runtime_Requirements::WEBVIEW_HOST);
	}

	/** Keep raw request pointers confined to the authored FastCGI provider. */
	public function bind_runtime_fcgi_host(): void
	{
		if ($this->library !== 'runtime-fcgi' || $this->runtime_fcgi_host) {
			throw new \LogicException('Expected an authorized Runtime 2 FastCGI publisher');
		}
		$word = type_int64::instance();
		$text = type_string::instance();
		$unit = type_void::instance();
		$roles = [
			'listen'=>[[$text, $word, $word, $word], $word, 14, 1],
			'close'=>[[$word, $text, $word, $word], $unit, 0, 2],
			'ready'=>[[$word, $word, $word], $word, 4, 0],
			'error_text'=>[[$word], $text, 0, 0],
			'accept'=>[[$word], $word, 0, 0],
			'parameter'=>[[$word, $text], $text, 0, 2],
			'environment'=>[[$word, $word], $text, 0, 0],
			'read'=>[[$word], $word, 0, 0],
			'body'=>[[$word, $word], $text, 0, 0],
			'write'=>[[$word, $text], type_bool::instance(), 0, 2],
			'flush'=>[[$word], $word, 0, 0],
			'finish'=>[[$word], $unit, 0, 0],
		];
		foreach ($roles as $role => [$parameters, $result, $write, $borrow]) {
			$name = "fcgi_host_$role";
			$this->runtime_fcgi_host["func:$name"] = new runtime_function($name, $parameters, $result, "fcgi.$role", '',
				reference_mask: $write, const_reference_mask: $borrow, synchronous_reader: true,
				fresh_owner: $result === $text, service_name: Runtime_Requirements::FCGI_HOST);
		}
		foreach (Runtime_Requirements::FCGI_FAILURES as $role => $_) {
			$name = "fcgi_fail_$role";
			$this->runtime_fcgi_host["func:$name"] = new runtime_function($name, [], type_never::instance(),
				"fcgi.fail_$role", '', service_name: Runtime_Requirements::FCGI_HOST);
		}
		$this->runtime_fcgi_host['func:fcgi_throw_system_error'] = new runtime_function('fcgi_throw_system_error',
			[type_registry::exception()], type_never::instance(), 'fcgi.throw_system_error', '', service_name: Runtime_Requirements::FCGI_HOST);
		$this->interface_digest = hash('sha256', $this->interface_digest . '|' . Runtime_Requirements::FCGI_HOST);
	}

	/** Only the isolated byte-sink publisher requests this private host operation. */
	public function bind_runtime_io_stdout(): void
	{
		if ($this->library !== 'runtime-io-sink-proof' || $this->runtime_io_stdout || !Llvm2_Target::buffered_stdout()) {
			throw new \LogicException('Expected an unbound Runtime 2 I/O byte-sink publisher');
		}
		$this->runtime_io_stdout = [
			'func:io_host_stdout_write' => new runtime_function('io_host_stdout_write', [type_string::instance()],
				type_int64::instance(), 'io.stdout_write', '', const_reference_mask: 1, synchronous_reader: true,
				service_name: 'io-stdout-byte-sink'),
			'func:io_host_stdout_flush' => new runtime_function('io_host_stdout_flush', [],
				type_bool::instance(), 'io.stdout_flush', '', service_name: 'io-stdout-byte-sink'),
			'func:io_host_stdout_error' => new runtime_function('io_host_stdout_error', [],
				type_bool::instance(), 'io.stdout_error', '', service_name: 'io-stdout-byte-sink'),
		];
	}

	/** Grant the private PCRE2-8 boundary to the qualified regex publisher. */
	public function bind_runtime_regex_engine(): void
	{
		if ($this->library !== 'runtime-regex' || $this->runtime_regex_engine) {
			throw new \LogicException('Expected an unbound private Runtime 2 regex publisher');
		}
		$text = type_string::instance();
		$word = type_int64::instance();
		$this->runtime_regex_engine = [
			'func:regex_require_plain_match_flags' => new runtime_function('regex_require_plain_match_flags', [type_bool::instance()],
				type_void::instance(), 'regex.require_plain_match_flags', '', service_name: Runtime_Requirements::REGEX_PREG_NUMBERED),
			'func:regex_require_capture_output_flags' => new runtime_function('regex_require_capture_output_flags', [type_bool::instance()],
				type_void::instance(), 'regex.require_capture_output_flags', '', service_name: Runtime_Requirements::REGEX_PREG_NUMBERED),
			'func:regex_require_capture_rows_order' => new runtime_function('regex_require_capture_rows_order', [type_bool::instance()],
				type_void::instance(), 'regex.require_capture_rows_order', '', service_name: Runtime_Requirements::REGEX_PREG_NUMBERED),
			'func:regex_require_capture_columns_order' => new runtime_function('regex_require_capture_columns_order', [type_bool::instance()],
				type_void::instance(), 'regex.require_capture_columns_order', '', service_name: Runtime_Requirements::REGEX_PREG_NUMBERED),
			'func:regex_require_named_rows_order' => new runtime_function('regex_require_named_rows_order', [type_bool::instance()],
				type_void::instance(), 'regex.require_named_rows_order', '', service_name: Runtime_Requirements::REGEX_PREG_NUMBERED),
			'func:regex_require_named_columns_order' => new runtime_function('regex_require_named_columns_order', [type_bool::instance()],
				type_void::instance(), 'regex.require_named_columns_order', '', service_name: Runtime_Requirements::REGEX_PREG_NUMBERED),
			'func:regex_require_limit' => new runtime_function('regex_require_limit', [type_bool::instance()],
				type_void::instance(), 'regex.require_limit', '', service_name: Runtime_Requirements::REGEX_PREG_NUMBERED),
			'func:regex_require_filter_pattern' => new runtime_function('regex_require_filter_pattern', [type_bool::instance()],
				type_void::instance(), 'regex.require_filter_pattern', '', service_name: Runtime_Requirements::REGEX_PREG_NUMBERED),
			'func:regex_require_filter_match' => new runtime_function('regex_require_filter_match', [type_bool::instance()],
				type_void::instance(), 'regex.require_filter_match', '', service_name: Runtime_Requirements::REGEX_PREG_NUMBERED),
			'func:regex_require_callback_flags' => new runtime_function('regex_require_callback_flags', [type_bool::instance()],
				type_void::instance(), 'regex.require_callback_flags', '', service_name: Runtime_Requirements::REGEX_PREG_NUMBERED),
			'func:regex_require_boxed_callback_flags' => new runtime_function('regex_require_boxed_callback_flags', [type_bool::instance()],
				type_void::instance(), 'regex.require_boxed_callback_flags', '', service_name: Runtime_Requirements::REGEX_PREG_NUMBERED),
			'func:regex_require_split_flags' => new runtime_function('regex_require_split_flags', [type_bool::instance()],
				type_void::instance(), 'regex.require_split_flags', '', service_name: Runtime_Requirements::REGEX_PREG_NUMBERED),
			'func:regex_pcre2_jit_available' => new runtime_function('regex_pcre2_jit_available', [],
				type_bool::instance(), 'regex.pcre2_jit_available', '', service_name: 'regex-pcre2'),
			'func:regex_pcre2_search' => new runtime_function('regex_pcre2_search', [$text, $text, $word, $word, $word, $word, $word],
				$word, 'regex.pcre2_search', '', reference_mask: 96, const_reference_mask: 3, service_name: 'regex-pcre2'),
			'func:regex_pcre2_numbered' => new runtime_function('regex_pcre2_numbered', [$text, $text, $word, $word, $word, $word],
				$text, 'regex.pcre2_numbered', '', reference_mask: 32, const_reference_mask: 3, fresh_owner: true, service_name: 'regex-pcre2'),
			'func:regex_pcre2_named' => new runtime_function('regex_pcre2_named', [$text, $text, $word, $word, $word, $word, $word, $word],
				$text, 'regex.pcre2_named', '', reference_mask: 224, const_reference_mask: 3, fresh_owner: true, service_name: 'regex-pcre2'),
			'func:regex_pcre2_repeat_open' => new runtime_function('regex_pcre2_repeat_open', [$text, $word, $word, $word, $word],
				$word, 'regex.pcre2_repeat_open', '', reference_mask: 24, const_reference_mask: 1, service_name: 'regex-pcre2'),
			'func:regex_pcre2_repeat_test' => new runtime_function('regex_pcre2_repeat_test', [$text, $word, $word],
				$word, 'regex.pcre2_repeat_test', '', const_reference_mask: 1, service_name: 'regex-pcre2'),
			'func:regex_pcre2_repeat_next' => new runtime_function('regex_pcre2_repeat_next', [$text, $word, $word, $word, $word, $word],
				$text, 'regex.pcre2_repeat_next', '', reference_mask: 32, const_reference_mask: 1, fresh_owner: true, service_name: 'regex-pcre2'),
			'func:regex_pcre2_repeat_grapheme_step' => new runtime_function('regex_pcre2_repeat_grapheme_step',
				[$text, $word, $word, $word, $word], $word, 'regex.pcre2_repeat_grapheme_step', '',
				reference_mask: 16, const_reference_mask: 1, service_name: 'regex-pcre2'),
			'func:regex_pcre2_repeat_names' => new runtime_function('regex_pcre2_repeat_names', [$word, $word, $word],
				$text, 'regex.pcre2_repeat_names', '', reference_mask: 6, fresh_owner: true, service_name: 'regex-pcre2'),
			'func:regex_pcre2_repeat_capture_count' => new runtime_function('regex_pcre2_repeat_capture_count', [$word],
				$word, 'regex.pcre2_repeat_capture_count', '', service_name: 'regex-pcre2'),
			'func:regex_pcre2_repeat_close' => new runtime_function('regex_pcre2_repeat_close', [$word, $word],
				type_void::instance(), 'regex.pcre2_repeat_close', '', service_name: 'regex-pcre2'),
		];
		$this->interface_digest = hash('sha256', $this->interface_digest . '|runtime-2-regex-pcre2');
	}

	/** Only the publisher's source units may declare the private writable regex slot. */
	public function publishes_preg_matches(): bool
	{
		return $this->library === 'runtime-regex' && $this->runtime_regex_engine !== [];
	}

	/** Grant only the authored lifecycle provider access to the libcurl process boundary. */
	public function bind_runtime_curl_engine(): void
	{
		if ($this->library !== 'runtime-curl' || $this->runtime_curl_engine) {
			throw new \LogicException('Expected an unbound Runtime 2 curl lifecycle publisher');
		}
		$text = type_string::instance();
		$word = type_int64::instance();
		$service = 'curl-lifecycle-companion';
		$this->runtime_curl_engine = [
			'func:curl_native_global_init' => new runtime_function('curl_native_global_init', [], $word, 'curl.global_init', '',
				service_name: $service),
			'func:curl_native_error' => new runtime_function('curl_native_error', [$word], $text, 'curl.error_text', '',
				fresh_owner: true, service_name: $service),
			'func:curl_native_code_limit' => new runtime_function('curl_native_code_limit', [], $word, 'curl.code_limit', '',
				service_name: $service),
			'func:curl_lifecycle_failure' => new runtime_function('curl_lifecycle_failure', [$text],
				type_registry::exception(), 'exception.originless', '', const_reference_mask: 1, synchronous_reader: true),
			'func:curl_capture_run' => new runtime_function('curl_capture_run',
				[$text, $text, $text, $text, $text, $word, $word, $word, $word, $word, $word], $word, 'curl.capture_run', '',
				const_reference_mask: 31, synchronous_reader: true, service_name: $service),
			'func:curl_capture_word' => new runtime_function('curl_capture_word', [$word, $word], $word, 'curl.capture_word', '',
				service_name: $service),
			'func:curl_capture_text' => new runtime_function('curl_capture_text', [$word, $word], $text, 'curl.capture_text', '',
				fresh_owner: true, service_name: $service),
			'func:curl_capture_drop' => new runtime_function('curl_capture_drop', [$word], type_void::instance(), 'curl.capture_drop', '',
				service_name: $service),
		];
		if (inline_box_type_definition::has_private_packed_history()) {
			$this->runtime_curl_engine['func:curl_option_is_packed'] = new runtime_function('curl_option_is_packed',
				[type_mixed::instance()], type_bool::instance(), 'boxed.is_packed', '', const_reference_mask: 1,
				borrowed_local: 0, service_name: library_value::BOXED_SERVICE);
		}
		$this->interface_digest = hash('sha256', $this->interface_digest . '|runtime-2-curl-lifecycle');
	}

	/** Select the desktop provider and retain the nominal handles its public roles require. */
	public function bind_runtime_ui(library_package $package, bool $webview = false): void
	{
		$conflict = new \RuntimeException('Conflicting Runtime 2 GTK UI provider');
		if (!$this->allows('runtime-ui') || $this->runtime_ui) throw $conflict;
		$bindings = Authored_Roles::runtime_ui($package, $webview);
		foreach ($bindings as $name => $_) {
			if (isset($this->imports['func:' . $name])) throw $conflict;
		}
		$this->bind_nominal_headers('runtime-ui', $package);
		$this->runtime_ui = $bindings;
		$this->interface_digest = hash('sha256', json_encode([$this->interface_digest, $package->providers], JSON_THROW_ON_ERROR));
	}

	/** Select one FastCGI provider and register its public roles with their nominal headers. */
	public function bind_runtime_fcgi(library_package $package): void
	{
		$conflict = new \RuntimeException('Conflicting Runtime 2 FastCGI provider');
		if (!$this->allows('runtime-fcgi') || $this->runtime_fcgi) throw $conflict;
		$bindings = Authored_Roles::runtime_fcgi($package);
		foreach ($bindings as $name => $_) {
			if (isset($this->imports['func:' . $name])) throw $conflict;
		}
		$this->bind_nominal_headers('runtime-fcgi', $package);
		$this->runtime_fcgi = $bindings;
		$this->interface_digest = hash('sha256', json_encode([$this->interface_digest, $package->providers], JSON_THROW_ON_ERROR));
	}

	/** Grant only the authored mysqli provider access to Connector/C. */
	public function bind_runtime_mysqli_engine(): void
	{
		if ($this->library !== 'runtime-mysqli' || $this->runtime_mysqli_engine) {
			throw new \LogicException('Expected an unbound Runtime 2 mysqli publisher');
		}
		$text = type_string::instance();
		$word = type_int64::instance();
		$operations = [
			'init'=>[[], $word, 0, 0],
			'connect'=>[[$word, $text, $text, $text, $text, $word, $text], $word, 94, 0],
			'close'=>[[$word], type_void::instance(), 0, 0],
			'errno'=>[[$word], $word, 0, 0],
			'error'=>[[$word], $text, 0, 0],
			'insert_id'=>[[$word], $word, 0, 0],
			'affected_rows'=>[[$word], $word, 0, 0],
			'charset'=>[[$word, $text], $word, 2, 0],
			'begin_transaction'=>[[$word], $word, 0, 0],
			'commit'=>[[$word], $word, 0, 0],
			'rollback'=>[[$word], $word, 0, 0],
			'transaction_status'=>[[$word], $word, 0, 0],
			'query'=>[[$word, $text, $word], $word, 2, 4],
			'num_rows'=>[[$word], $word, 0, 0],
			'boxed_result_mode'=>[[], type_bool::instance(), 0, 0],
			'boxed_real'=>[[$word], type_float64::instance(), 0, 0],
			'buffered_width'=>[[$word], $word, 0, 0],
			'buffered_type'=>[[$word, $word], $word, 0, 0],
			'buffered_name'=>[[$word, $word], $text, 0, 0],
			'buffered_next'=>[[$word], $word, 0, 0],
			'buffered_bytes'=>[[$word, $word, $word, $word], $text, 0, 8],
			'buffered_classify'=>[[$word, $text, $word], $word, 2, 4],
			'free_result'=>[[$word], type_void::instance(), 0, 0],
			'stmt_init'=>[[$word], $word, 0, 0],
			'stmt_prepare'=>[[$word, $text], $word, 2, 0],
			'stmt_close'=>[[$word], type_void::instance(), 0, 0],
			'stmt_free_result'=>[[$word], type_void::instance(), 0, 0],
			'stmt_param_count'=>[[$word], $word, 0, 0],
			'stmt_execute'=>[[$word], $word, 0, 0],
			'stmt_errno'=>[[$word], $word, 0, 0],
			'stmt_error'=>[[$word], $text, 0, 0],
			'stmt_insert_id'=>[[$word], $word, 0, 0],
			'stmt_affected_rows'=>[[$word], $word, 0, 0],
			'stmt_field_count'=>[[$word], $word, 0, 0],
			'stmt_reader'=>[[$word, $word], $word, 0, 2],
			'stmt_stream_reader'=>[[$word, $word], $word, 0, 2],
			'stmt_reader_close'=>[[$word], type_void::instance(), 0, 0],
			'stmt_reader_width'=>[[$word], $word, 0, 0],
			'stmt_reader_next'=>[[$word], $word, 0, 0],
			'stmt_reader_type'=>[[$word, $word], $word, 0, 0],
			'stmt_reader_null'=>[[$word, $word], $word, 0, 0],
			'stmt_reader_real_bits'=>[[$word, $word], $word, 0, 0],
			'stmt_reader_name'=>[[$word, $word], $text, 0, 0],
			'stmt_reader_bytes'=>[[$word, $word, $word], $text, 0, 4],
			'stmt_typed_reader'=>[[$word, $text, $word, $word], $word, 2, 8],
			'stmt_typed_next'=>[[$word], $word, 0, 0],
			'stmt_typed_int'=>[[$word, $word], $word, 0, 0],
			'stmt_typed_float'=>[[$word, $word], type_float64::instance(), 0, 0],
			'stmt_typed_string'=>[[$word, $word], $text, 0, 0],
			'stmt_free_checked'=>[[$word], $word, 0, 0],
			'stmt_more_results'=>[[$word], $word, 0, 0],
			'stmt_next_result'=>[[$word], $word, 0, 0],
			'direct_reader'=>[[$word], $word, 0, 0],
			'direct_dispose'=>[[$word], type_void::instance(), 0, 0],
			'direct_send'=>[[$word, $text], $word, 2, 0],
			'direct_fields'=>[[$word], $word, 0, 0],
			'direct_more'=>[[$word], $word, 0, 0],
			'direct_next_result'=>[[$word], $word, 0, 0],
			'direct_use'=>[[$word, $word], $word, 0, 0],
			'direct_clear'=>[[$word], $word, 0, 0],
			'direct_next'=>[[$word, $text, $word], $word, 2, 0],
			'direct_null'=>[[$word, $word], $word, 0, 0],
			'direct_int'=>[[$word, $word], $word, 0, 0],
			'direct_float'=>[[$word, $word], type_float64::instance(), 0, 0],
			'direct_string'=>[[$word, $word], $text, 0, 0],
			'retained_stage'=>[[$text, $word, $word, $word], $word, 1, 0],
			'bind_storage_drop'=>[[$word], type_void::instance(), 0, 0],
			'retained_capture'=>[[$word], $word, 0, 0],
			'bound_execute'=>[[$word, $word], $word, 0, 0],
			'id_slice_execute'=>[[$word, $word, $word, $word, $text, $word, $word], $word, 16, 0],
			'batch_column_new'=>[[$word, $word], $word, 0, 0],
			'batch_column_drop'=>[[$word], type_void::instance(), 0, 0],
			'batch_column_int'=>[[$word, $word, $word], type_void::instance(), 0, 0],
			'batch_column_real'=>[[$word, $word, type_float64::instance()], type_void::instance(), 0, 0],
			'batch_column_text'=>[[$word, $word, $text], type_void::instance(), 4, 0],
			'batch_column_null'=>[[$word, $word], type_void::instance(), 0, 0],
			'batch_row_new'=>[[$word], $word, 0, 0],
			'batch_stage'=>[[$word, $word, $word, $word], type_void::instance(), 0, 0],
			'batch_stage_bulk'=>[[$word, $word, $word], type_void::instance(), 0, 0],
			'batch_bulk_drop'=>[[$word, $word], type_void::instance(), 0, 0],
			'batch_array_size'=>[[$word, $word], $word, 0, 0],
		];
		foreach ($operations as $operation => [$parameters, $result, $reads, $writes]) {
			$name = 'db_native_' . $operation;
			$this->runtime_mysqli_engine['func:' . $name] = new runtime_function($name, $parameters, $result, 'mysqli.' . $operation, '',
				reference_mask: $writes, const_reference_mask: $reads, fresh_owner: $result === $text,
				synchronous_reader: true, service_name: 'mysqli-connector-companion');
		}
		foreach (Runtime_Requirements::MYSQLI_CURSOR_CHECKS as $role => $_) {
			$name = 'db_cursor_require_' . $role;
			$this->runtime_mysqli_engine['func:' . $name] = new runtime_function($name, [type_bool::instance()], type_void::instance(),
				'mysqli.cursor_require_' . $role, '', service_name: Runtime_Requirements::MYSQLI_CURSOR);
		}
		$this->runtime_mysqli_engine['func:db_failure'] = new runtime_function('db_failure', [$text], type_registry::exception(),
			'exception.originless', '', const_reference_mask: 1, synchronous_reader: true);
		if (inline_box_type_definition::has_private_materialized()) {
			$dynamic = library_value::dynamic_box->canonical(true);
			$this->runtime_mysqli_engine['func:db_boxed_store_column'] = new runtime_function('db_boxed_store_column',
				[$dynamic, $text, $dynamic], type_void::instance(), 'mysqli.boxed_store_column', '',
				reference_mask: 1, const_reference_mask: 6, borrowed_local: 1,
				synchronous_reader: true, service_name: 'mysqli-connector-companion');
		}
		if (inline_box_type_definition::has_private_packed_history()) {
			$dynamic = library_value::dynamic_box->canonical(true);
			$this->runtime_mysqli_engine['func:db_native_values_packed'] = new runtime_function('db_native_values_packed',
				[$dynamic], type_bool::instance(), 'boxed.is_packed', '', const_reference_mask: 1,
				borrowed_local: 0, service_name: library_value::BOXED_SERVICE);
			$this->runtime_mysqli_engine['func:db_native_values_capture'] = new runtime_function('db_native_values_capture',
				[$text, $dynamic, $word], $word, 'mysqli.values_capture', '', const_reference_mask: 3,
				borrowed_local: 1, service_name: 'mysqli-connector-companion');
		}
		$this->interface_digest = hash('sha256', $this->interface_digest . '|runtime-2-mysqli');
	}

	public function publishes_mysqli_cursor(): bool
	{
		return $this->library === 'runtime-mysqli' && $this->runtime_mysqli_engine;
	}

	/** Publish only verified mysqli roles. */
	public function bind_runtime_mysqli(library_package $package): void
	{
		$conflict = new \RuntimeException('Conflicting Runtime 2 mysqli provider');
		if (!$this->allows('runtime-mysqli') || $this->runtime_mysqli) throw $conflict;
		$bindings = Authored_Roles::runtime_mysqli($package);
		foreach ($bindings as $name => $_) {
			if ($name !== 'db_handle' && isset($this->imports['func:' . $name])) throw $conflict;
		}
		$this->bind_nominal_headers('runtime-mysqli', $package);
		$this->runtime_mysqli = $bindings;
		$this->interface_digest = hash('sha256', json_encode([$this->interface_digest, $package->providers], JSON_THROW_ON_ERROR));
	}

	/** Use the PHP spelling only on the exact selected nominal identity. */
	public function mysqli_member(type_definition $type, string $name, flavor $flavor, string $surface): ?runtime_function
	{
		if ($flavor !== flavor::php) return null;
		if ($surface === 'method' && in_array($name, ['bind_param', 'execute_id_slice'], true)) {
			$key = $name === 'bind_param' ? '@retained-probe' : '@id-slice';
			$binding = $this->runtime_mysqli[$key][0] ?? null;
			return ($binding?->parameters[0] ?? null) === $type ? $binding : null;
		}
		$operation = match ($type->name) {
			'mysqli_stmt' => match ($surface) {
				'method' => match ($name) {
					'execute', 'close', 'get_result', 'open_typed_cursor', 'open_cursor' => 'db_statement_' . $name,
					'execute_batch', 'execute_batch_row' => 'db_' . $name,
					default => null,
				},
				'field' => match ($name) {
					'errno', 'errno_code' => 'db_stmt_errno_code',
					'error', 'insert_id', 'affected_rows' => 'db_stmt_' . $name,
					default => null,
				},
				default => null,
			},
			'mysqli_cursor' => match ($surface) {
				'method' => match ($name) {
					'advance', 'next', 'is_null', 'get_int', 'get_float', 'get_string', 'close' => 'db_cursor_' . $name,
					default => null,
				},
				'field' => match ($name) {
					'errno', 'error' => 'db_cursor_' . $name,
					default => null,
				},
				default => null,
			},
			'mysqli_batch' => match ($surface) {
				'new' => $name === 'mysqli_batch' ? 'db_batch' : null,
				'method' => match ($name) {
					'add_ints', 'add_floats', 'add_strings', 'add_blobs', 'set_null', 'clear' => 'db_batch_' . $name,
					default => null,
				},
				default => null,
			},
			'mysqli_result' => match ($surface) {
				'method' => in_array($name, ['fetch_row', 'fetch_assoc'], true) ? 'db_' . $name : null,
				'field' => $name === 'num_rows' ? 'db_result_num_rows' : null,
				default => null,
			},
			default => match ($surface) {
				'new' => match ($name) {
					'mysqli' => 'db_handle',
					'mysqli_layout' => 'db_cursor_layout',
					default => null,
				},
				'method' => match ($name) {
					'query', 'prepare', 'open_typed_cursor', 'close', 'set_charset', 'begin_transaction', 'commit', 'rollback', 'transaction_status' => 'db_' . $name,
					default => null,
				},
				'field' => match ($name) {
					'errno' => 'db_errno_code',
					'connect_errno', 'connect_error', 'errno_code', 'error', 'insert_id', 'affected_rows' => 'db_' . $name,
					default => null,
				},
				default => null,
			},
		};
		$source = $operation === null ? null : ($this->runtime_mysqli[$operation][0] ?? null);
		$owner = $surface === 'new' ? $source?->return_type_def() : ($source?->parameters[0] ?? null);
		return $owner === $type ? $source : null;
	}

	/** Observe freshness only on the verified prepare alias of the private proof. */
	public function mysqli_retained_origin(ast_call_expression $call): bool
	{
		return isset($this->runtime_mysqli['@retained-probe']) && $call->library_alias
			&& ($this->runtime_mysqli['db_prepare'][1][2] ?? null) === $call->runtime_binding();
	}

	/** Installed readonly diagnostic reads and nonescaping statement methods are confined observations. */
	public function mysqli_retained_observation(ast_call_expression $call, string $name, string $surface): bool
	{
		if (!isset($this->runtime_mysqli['@retained-probe']) || !$call->library_alias || $call->receiver === null) return false;
		$type = $call->receiver->member_type();
		if ($type !== $this->runtime_mysqli['@retained-probe'][0]->parameters[0]) return false;
		$source = $this->mysqli_member($type, $name, $call->source()->flavor, $surface);
		return $source !== null && !$source->retains_receiver
			&& $this->authored_export($source, count($call->arguments) + 1) === $call->runtime_binding();
	}

	/** The verified installed immediate execute borrows its statement for this call. */
	public function mysqli_immediate_observation(ast_call_expression $call, ast_name_expression $statement): bool
	{
		if (!isset($this->runtime_mysqli['@retained-probe'], $this->runtime_mysqli['db_execute']) || !$call->library_alias
			|| $call->receiver !== null || $call instanceof ast_named_call || ($call->arguments[0] ?? null) !== $statement) return false;
		[$source, $exports] = $this->runtime_mysqli['db_execute'];
		$export = $exports[3];
		return $source->synchronous_reader && !$source->retains_receiver && $export->is_const_reference(0)
			&& $export === $call->runtime_binding() && $statement->member_type() === $source->parameters[0];
	}

	/** Publish verified curl lifecycle roles from the selected ordinary archive. */
	public function bind_runtime_curl(library_package $package): void
	{
		$conflict = new \RuntimeException('Conflicting Runtime 2 curl provider');
		if (!$this->allows('runtime-curl') || $this->runtime_curl) throw $conflict;
		$bindings = Authored_Roles::runtime_curl($package);
		foreach ($bindings as $name => $_) {
			if (isset($this->imports['func:' . $name])) throw $conflict;
		}
		$this->bind_nominal_headers('runtime-curl', $package);
		$this->runtime_curl = $bindings;
		$this->interface_digest = hash('sha256', json_encode([$this->interface_digest, $package->providers], JSON_THROW_ON_ERROR));
	}

	/** Publish verified regex names and arities from the selected ordinary archive. */
	public function bind_runtime_regex(library_package $package): void
	{
		$conflict = new \RuntimeException('Conflicting Runtime 2 regex provider');
		if (!$this->allows('runtime-regex') || $this->runtime_regex) throw $conflict;
		[$bindings, $rules] = Authored_Roles::runtime_regex($package);
		foreach ($bindings as [$source]) {
			if (isset($this->imports['func:' . $source->name()])) throw $conflict;
		}
		foreach (self::REGEX_PHP_ALIASES as $php => $general) {
			if (isset($bindings[$general], $this->imports['func:' . $php])) throw $conflict;
		}
		$this->bind_nominal_headers('runtime-regex', $package);
		$this->runtime_regex = $bindings;
		$this->runtime_regex_rules = $rules;
		$mixed = isset($bindings['preg_grep_mixed']) ? library_value::mixed_box->canonical(true) : null;
		$grep = $bindings['preg_grep'][0] ?? null;
		if ($grep !== null) {
			$variants = ['vector<string>'=>$grep];
			if ($mixed !== null) $variants['mixed'] = $bindings['preg_grep_mixed'][0];
			$this->runtime_preg_grep = new runtime_archive_collection_overloads([2=>$variants], 1, list_context: $mixed, named_binding: $grep);
		}
		$this->runtime_preg_filter = self::regex_subject_overloads($bindings, self::REGEX_PREG_FILTER_VARIANTS, $mixed);
		$replace_list = $this->runtime_regex_rules === [] ? null : library_collection::for_identity('vector<string>');
		$this->runtime_preg_replace = self::regex_subject_overloads($bindings, self::REGEX_PREG_REPLACE_VARIANTS, $replace_list);
		$this->interface_digest = hash('sha256', json_encode([$this->interface_digest, $package->providers], JSON_THROW_ON_ERROR));
	}

	/** @param array<string,runtime_function> $operations
	 * @param array<string,array{string,array<string,array{unit:string,field:string,method:string}>}> $handles
	 */
	private function bind_handle_operations(array &$operations, array $handles, int $empty): void
	{
		foreach ($handles as $name => [$effect, $owners]) {
			$key = 'func:' . $name;
			$binding = $operations[$key] ?? throw new \LogicException('Unknown native handle binding');
			$operation = new native_handle_operation($binding, $effect, $owners, $empty);
			foreach ($owners as $owner => $plan) {
				$method = $plan['method'];
				if (isset($this->native_handle_methods[$owner][$method])) throw new \LogicException('Duplicate SDK handle method');
				$this->native_handle_methods[$owner][$method] = $operation;
			}
			$operations[$key] = $operation;
		}
		$this->interface_digest = hash('sha256', $this->interface_digest . '|runtime-2-native-handles-v1|' . json_encode([$empty, $handles], JSON_THROW_ON_ERROR));
	}

	/** Only the trusted stream publisher admits tokens for its shared payload.
	 * @param array<string,array{string,array<string,array{unit:string,field:string,method:string}>}> $handles
	 */
	public function bind_runtime_io_stream_owner(array $handles = []): void
	{
		$service = match ($this->library) {
			'runtime-io' => Runtime_Requirements::IO_STREAM,
			'runtime-io-stream-owner-proof' => isset(Llvm2_Target::services()['io-stream-owner-proof']) ? 'io-stream-owner-proof' : null,
			default => null,
		};
		if ($service === null || $this->runtime_io_stream_owner) {
			throw new \LogicException('Expected an unbound Runtime 2 stream owner publisher');
		}
		$text = type_string::instance();
		$word = type_int64::instance();
		$truth = type_bool::instance();
		$this->runtime_io_stream_owner = [
			'func:io_host_stream_open' => new runtime_function('io_host_stream_open', [$text, $text],
				$word, 'io.stream_open', '', const_reference_mask: 3, synchronous_reader: true, service_name: $service),
			'func:io_host_stream_close' => new runtime_function('io_host_stream_close', [$word],
				$truth, 'io.stream_close', '', service_name: $service),
			'func:io_host_stream_require_mode' => new runtime_function('io_host_stream_require_mode', [$truth],
				type_void::instance(), 'io.stream_require_mode', '', service_name: $service),
			'func:io_host_stream_require_open' => new runtime_function('io_host_stream_require_open', [$word],
				type_void::instance(), 'io.stream_require_open', '', service_name: $service),
			'func:io_host_stream_require_writable' => new runtime_function('io_host_stream_require_writable', [$truth],
				type_void::instance(), 'io.stream_require_writable', '', service_name: $service),
			'func:io_host_stream_require_readable' => new runtime_function('io_host_stream_require_readable', [$truth],
				type_void::instance(), 'io.stream_require_readable', '', service_name: $service),
			'func:io_host_stream_require_count' => new runtime_function('io_host_stream_require_count', [$truth],
				type_void::instance(), 'io.stream_require_count', '', service_name: $service),
			'func:io_host_stream_require_width' => new runtime_function('io_host_stream_require_width', [$truth],
				type_void::instance(), 'io.stream_require_width', '', service_name: $service),
			'func:io_host_stream_read' => new runtime_function('io_host_stream_read', [$word, $word],
				$text, 'io.stream_read', '', fresh_owner: true, service_name: $service),
			'func:io_host_stream_getc' => new runtime_function('io_host_stream_getc', [$word],
				$word, 'io.stream_getc', '', service_name: $service),
			'func:io_host_stream_write' => new runtime_function('io_host_stream_write', [$word, $text],
				$word, 'io.stream_write', '', const_reference_mask: 2, synchronous_reader: true, service_name: $service),
			'func:io_host_stream_seek' => new runtime_function('io_host_stream_seek', [$word, $word, $word],
				$truth, 'io.stream_seek', '', service_name: $service),
			'func:io_host_stream_clear' => new runtime_function('io_host_stream_clear', [$word],
				type_void::instance(), 'io.stream_clear', '', service_name: $service),
			'func:io_host_stream_tell' => new runtime_function('io_host_stream_tell', [$word],
				$word, 'io.stream_tell', '', service_name: $service),
			'func:io_host_stream_flush' => new runtime_function('io_host_stream_flush', [$word],
				$truth, 'io.stream_flush', '', service_name: $service),
			'func:io_host_stream_eof' => new runtime_function('io_host_stream_eof', [$word],
				$truth, 'io.stream_eof', '', service_name: $service),
			'func:io_host_stream_error' => new runtime_function('io_host_stream_error', [$word],
				$truth, 'io.stream_error', '', service_name: $service),
		];
		if ($service === Runtime_Requirements::IO_STREAM) {
			if (!$handles) throw new \LogicException('Expected private stream handle bindings');
			foreach (['stdin', 'stdout', 'stderr'] as $name) {
				$role = 'io_host_' . $name;
				$this->runtime_io_stream_owner["func:$role"] = new runtime_function($role, [],
					$word, "io.stream_$name", '', service_name: Runtime_Requirements::IO_STDIO);
			}
			$this->bind_handle_operations($this->runtime_io_stream_owner, $handles, 0);
		}
	}

	/** Activate the ordinary installed aliases without exposing provider-only functions. */
	public function bind_runtime_io(library_package $package): void
	{
		if (!$this->allows('runtime-io') || $this->runtime_io) throw new \RuntimeException('Conflicting Runtime 2 I/O provider');
		$bindings = Authored_Roles::runtime_io($package);
		foreach (['io_open', 'io_close', 'io_write', 'io_tell', 'io_flush', 'io_eof', 'io_error', 'io_seek', 'io_rewind', 'io_read', 'io_read_line',
			'io_stdin', 'io_stdout', 'io_stderr', 'fopen', 'fclose', 'fwrite', 'fputs', 'ftell', 'fflush', 'feof', 'fseek', 'rewind', 'fread', 'fgets', 'fputcsv',
			'io_unix_listen', 'io_unix_listening', 'io_unix_accept', 'io_unix_connect', 'io_unix_connected',
			'io_unix_close_listener', 'io_unix_close_connection', 'io_unix_read_line', 'io_unix_set_timeout', 'io_unix_write_all'] as $name) {
			if (isset($this->imports['func:' . $name])) throw new \RuntimeException('Conflicting Runtime 2 I/O provider');
		}
		$this->bind_nominal_headers('runtime-io', $package);
		$this->runtime_io = $bindings;
		$this->interface_digest = hash('sha256', json_encode([$this->interface_digest, $package->providers], JSON_THROW_ON_ERROR));
	}

	/** Only the installation publisher supplies the private filesystem operations.
	 * @param array<string,array{string,array<string,array{unit:string,field:string,method:string}>}> $handles
	 */
	public function bind_runtime_filesystem_access(array $handles): void
	{
		$text = type_string::instance();
		if ($this->library !== 'runtime-filesystem' || $this->runtime_filesystem_read !== null) {
			throw new \LogicException('Expected an unbound Runtime 2 filesystem publisher');
		}
		$word = type_int64::instance();
		$this->runtime_filesystem_read = new runtime_function('filesystem_read_bytes', [$text, $word, $word, $word],
			$text, 'filesystem.read', '', reference_mask: 14, const_reference_mask: 1, service_name: 'filesystem-read');
		$this->runtime_filesystem_write = new runtime_function('filesystem_write_bytes', [$text, $text, $word, $word],
			$word, 'filesystem.write', '', reference_mask: 12, const_reference_mask: 3, service_name: 'filesystem-write');
		foreach (['exists', 'is_file', 'is_dir', 'is_link'] as $kind) {
			$name = 'filesystem_path_' . $kind;
			$this->runtime_filesystem_operations['func:' . $name] = new runtime_function($name, [$text], type_bool::instance(),
				'filesystem.' . $kind, '', const_reference_mask: 1, synchronous_reader: true, service_name: 'filesystem-status');
		}
		$this->runtime_filesystem_operations['func:filesystem_path_stat_words'] = new runtime_function('filesystem_path_stat_words',
			[$text, $word, $word, $word], $word, 'filesystem.stat_words', '', reference_mask: 14,
			const_reference_mask: 1, service_name: 'filesystem-measure');
		foreach (['rename' => [$text, $text], 'mkdir' => [$text], 'rmdir' => [$text],
			'remove' => [$text], 'unlink' => [$text], 'touch' => [$text], 'copy' => [$text, $text]] as $kind => $parameters) {
			$name = 'filesystem_path_' . $kind;
			$this->runtime_filesystem_operations['func:' . $name] = new runtime_function($name, $parameters, type_bool::instance(),
				'filesystem.' . $kind, '', const_reference_mask: (1 << count($parameters)) - 1,
				synchronous_reader: true, service_name: 'filesystem-mutation');
		}
		$this->runtime_filesystem_operations['func:filesystem_resolve_path'] = new runtime_function('filesystem_resolve_path', [$text, $word],
			$text, 'filesystem.realpath', '', reference_mask: 2, const_reference_mask: 1, service_name: 'filesystem-realpath');
		$names = library_collection::for_identity('vector<string>');
		$this->runtime_filesystem_operations['func:filesystem_scan_into'] = new runtime_function('filesystem_scan_into', [$names, $text],
			$word, 'filesystem.scan_into', '', reference_mask: 1, const_reference_mask: 2, service_name: 'filesystem-scan-bridge');
		$this->runtime_filesystem_operations['func:filesystem_scan_compare'] = new runtime_function('filesystem_scan_compare', [$names, $word, $word],
			$word, 'filesystem.scan_compare', '', const_reference_mask: 1, synchronous_reader: true, service_name: 'filesystem-scan-bridge');
		$this->runtime_filesystem_operations['func:filesystem_scan_swap'] = new runtime_function('filesystem_scan_swap', [$names, $word, $word],
			type_void::instance(), 'filesystem.scan_swap', '', reference_mask: 1, service_name: 'filesystem-scan-bridge');
		$this->runtime_filesystem_operations['func:filesystem_read_snapshot'] = new runtime_function('filesystem_read_snapshot',
			[$text, $word, $word, $word, $word, $word], $text, 'filesystem.snapshot', '', reference_mask: 56,
			const_reference_mask: 1, service_name: 'filesystem-snapshot');
		$this->runtime_filesystem_operations['func:filesystem_stage_path'] = new runtime_function('filesystem_stage_path',
			[$text, $word, $word, $word], $text, 'filesystem.stage', '', reference_mask: 14,
			const_reference_mask: 1, service_name: 'filesystem-stage');
		$pin = Runtime_Requirements::FILE_PIN;
		$unit = type_void::instance();
		$text_roles = [
			'open'=>[[$text], $word, 0, 1],
			'close'=>[[$word], $unit, 0, 0],
			'fstat'=>[[$word, $word, $word, $word], $word, 14, 0],
			'lstat'=>[[$text, $word, $word, $word], $word, 14, 1],
			'read'=>[[$word, $word, $word], $text, 4, 0],
			'message'=>[[$word], $text, 0, 0],
		];
		foreach ($text_roles as $operation => [$parameters, $result, $write_mask, $borrow_mask]) {
			$name = 'filesystem_pin_host_' . $operation;
			$this->runtime_filesystem_operations['func:' . $name] = new runtime_function($name,
				$parameters, $result, 'filesystem.pin_' . $operation, '', reference_mask: $write_mask,
				const_reference_mask: $borrow_mask, synchronous_reader: true, service_name: $pin);
		}
		$lock_roles = [
			'open_base'=>[[], $word, 0],
			'open_no_follow'=>[[], $word, 0],
			'open_readwrite'=>[[], $word, 0],
			'open_create'=>[[], $word, 0],
			'would_block'=>[[], $word, 0],
			'open'=>[[$text, $word], $word, 1],
			'apply'=>[[$word, $word], $word, 0],
			'close'=>[[$word], $word, 0],
			'process'=>[[], $word, 0],
			'errno'=>[[], $word, 0],
			'restore_errno'=>[[$word], $unit, 0],
		];
		foreach ($lock_roles as $operation => [$parameters, $result, $borrow_mask]) {
			$name = 'filesystem_lock_host_' . $operation;
			$this->runtime_filesystem_operations['func:' . $name] = new runtime_function($name,
				$parameters, $result, 'filesystem.lock_' . $operation, '', const_reference_mask: $borrow_mask,
				synchronous_reader: true, service_name: Runtime_Requirements::FILE_LOCK);
		}
		$this->bind_handle_operations($this->runtime_filesystem_operations, $handles, -1);
	}

	/** The trusted UTC publisher preserves the native diagnostic's unspecified origin. */
	public function bind_runtime_datetime_utc_error(): void
	{
		if ($this->library !== 'runtime-datetime-utc' || $this->runtime_datetime_utc_error !== null) {
			throw new \LogicException('Expected an unbound Runtime 2 datetime publisher');
		}
		$this->runtime_datetime_utc_error = new runtime_function('utc_failure', [type_string::instance()],
			type_registry::exception(), 'datetime.utc_error', '', const_reference_mask: 1, synchronous_reader: true);
		$this->interface_digest = hash('sha256', $this->interface_digest . '|runtime-2-datetime-utc-error');
	}

	/** Admit the Linux calendar boundary only during private Runtime 2 publication. */
	public function bind_runtime_datetime_utc_calendar(): void
	{
		if ($this->library !== 'runtime-datetime-utc' || $this->runtime_datetime_utc_calendar !== null) {
			throw new \LogicException('Expected an unbound Runtime 2 UTC datetime publisher');
		}
		$this->runtime_datetime_utc_calendar = new runtime_function('datetime_utc_calendar',
			array_fill(0, 7, type_int64::instance()), type_bool::instance(), 'datetime.utc_calendar', '',
			reference_mask: 0x7e, service_name: 'datetime-utc-calendar');
		$this->interface_digest = hash('sha256', $this->interface_digest . '|runtime-2-datetime-utc-calendar');
	}

	/** Admit local calendar projection only during private Runtime 2 publication. */
	public function bind_runtime_datetime_local_calendar(): void
	{
		if ($this->library !== 'runtime-datetime-utc' || $this->runtime_datetime_local_calendar !== null) {
			throw new \LogicException('Expected an unbound Runtime 2 local datetime publisher');
		}
		$this->runtime_datetime_local_calendar = new runtime_function('datetime_local_calendar',
			array_fill(0, 7, type_int64::instance()), type_bool::instance(), 'datetime.local_calendar', '',
			reference_mask: 0x7e, service_name: 'datetime-local-calendar');
		$this->interface_digest = hash('sha256', $this->interface_digest . '|runtime-2-datetime-local-calendar');
	}

	/** The local parser may convert validated components through the host timezone. */
	public function bind_runtime_datetime_mktime(): void
	{
		if ($this->library !== 'runtime-datetime-utc' || $this->runtime_datetime_mktime !== null) {
			throw new \LogicException('Expected an unbound Runtime 2 local datetime parser');
		}
		$word = type_int64::instance();
		$this->runtime_datetime_mktime = new runtime_function('datetime_mktime', array_fill(0, 6, $word),
			$word, 'datetime.mktime', '', reference_mask: 0x3f, service_name: 'datetime-local-calendar');
		$this->interface_digest = hash('sha256', $this->interface_digest . '|runtime-2-datetime-mktime');
	}

	/** Grant only the word qualification provider access to its primitive shims. */
	public function bind_runtime_cooperative_scheduler(): void
	{
		if ($this->library !== 'runtime-cooperative-scheduler-probe' || !async_task_binding::cooperative_words()
			|| $this->runtime_cooperative_scheduler) {
			throw new \LogicException('Expected an unbound cooperative scheduler source proof');
		}
		$word = type_int64::instance();
		$this->runtime_cooperative_scheduler = [
			'func:scheduler_wait_chunk' => new runtime_function('scheduler_wait_chunk', [$word], $word,
				'datetime.sleep_chunk', '', service_name: 'datetime-sleep'),
			'func:scheduler_resume_frame' => new runtime_function('scheduler_resume_frame', [$word], type_void::instance(),
				'cooperative.resume_frame', '', service_name: 'cooperative-frame-resume'),
		];
		$this->interface_digest = hash('sha256', $this->interface_digest . '|runtime-2-cooperative-scheduler-probe-v2');
	}

	/** Admit checked clock conversions only while publishing the private clock archive. */
	public function bind_runtime_datetime_clock(): void
	{
		if ($this->library !== 'runtime-datetime-clock' || !$this->allows('runtime-numeric') || $this->runtime_datetime_clock) {
			throw new \LogicException('Expected an unbound Runtime 2 datetime clock publisher');
		}
		$word = type_int64::instance();
		$bindings = ['func:datetime_clock_failure' => new runtime_function('datetime_clock_failure', [type_string::instance()],
			type_registry::exception(), 'datetime.utc_error', '', const_reference_mask: 1, synchronous_reader: true)];
		foreach (['signed'=>$word, 'unsigned'=>type_uint64::instance()] as $kind => $type) {
			$name = 'datetime_scale_' . $kind;
			$bindings['func:' . $name] = new runtime_function($name, [$word, $word, $word, $word], $type,
				'datetime.scale.' . $kind, '', reference_mask: 8, service_name: 'datetime-clock');
		}
		$bindings['func:datetime_sleep_chunk'] = new runtime_function('datetime_sleep_chunk', [$word], $word,
			'datetime.sleep_chunk', '', service_name: 'datetime-sleep');
		$this->runtime_datetime_clock = $bindings;
		$this->interface_digest = hash('sha256', $this->interface_digest . '|runtime-2-datetime-clock-v2');
	}

	/** Grant only the authored date publisher access to the private calendar and clock boundary. */
	public function bind_runtime_datetime_date_provider(): void
	{
		if ($this->library !== 'runtime-datetime-date' || $this->runtime_datetime_clock) {
			throw new \LogicException('Expected an unbound Runtime 2 PHP date publisher');
		}
		$word = type_int64::instance();
		$this->runtime_datetime_clock = [
			'func:datetime_date_failure' => new runtime_function('datetime_date_failure', [type_string::instance()],
				type_registry::exception(), 'datetime.utc_error', '', const_reference_mask: 1, synchronous_reader: true),
			'func:datetime_date_calendar' => new runtime_function('datetime_date_calendar', array_fill(0, 13, $word),
				type_void::instance(), 'datetime.date_calendar', '', reference_mask: 0x1ffe, service_name: 'datetime-date-companion'),
		];
		$this->interface_digest = hash('sha256', $this->interface_digest . '|runtime-2-datetime-date');
	}

	/** Grant only the authored strtotime publisher access to the borrowed parser endpoint. */
	public function bind_runtime_datetime_strtotime_provider(): void
	{
		if ($this->library !== 'runtime-datetime-strtotime' || $this->runtime_datetime_clock) {
			throw new \LogicException('Expected an unbound Runtime 2 PHP strtotime publisher');
		}
		$text = type_string::instance();
		$word = type_int64::instance();
		$this->runtime_datetime_clock = [
			'func:datetime_strtotime_failure' => new runtime_function('datetime_strtotime_failure', [$text],
				type_registry::exception(), 'datetime.utc_error', '', const_reference_mask: 1, synchronous_reader: true),
			'func:datetime_strtotime_native' => new runtime_function('datetime_strtotime_native', [$text, $word, $word],
				type_bool::instance(), 'datetime.strtotime', '', reference_mask: 4, const_reference_mask: 1,
				synchronous_reader: true, service_name: 'datetime-strtotime-companion'),
		];
		$this->interface_digest = hash('sha256', $this->interface_digest . '|runtime-2-datetime-strtotime');
	}

	/** Bind the verified PHP strtotime source alias to the exact selected archive. */
	public function bind_runtime_datetime_strtotime(library_package $package): void
	{
		if (!$this->allows('runtime-datetime-strtotime') || $this->runtime_datetime_strtotime !== null || isset($this->imports['func:strtotime'])) {
			throw new \RuntimeException('Conflicting Runtime 2 PHP strtotime provider');
		}
		$this->runtime_datetime_strtotime = Authored_Roles::runtime_datetime_strtotime($package);
		$this->interface_digest = hash('sha256', json_encode([$this->interface_digest, $package->providers], JSON_THROW_ON_ERROR));
	}

	/** Expose the private stderr endpoint only to the trusted form publisher. */
	public function bind_runtime_form_provider(): void
	{
		if ($this->library !== 'runtime-form' || $this->runtime_form_warning !== null
			|| !inline_box_type_definition::has_private_packed_history()) {
			throw new \LogicException('Expected an unbound Runtime 2 form publisher with packed mixed storage');
		}
		$this->runtime_form_warning = new runtime_function('form_write_warning', [type_string::instance()],
			type_void::instance(), 'form.stderr_warning', '', const_reference_mask: 1, synchronous_reader: true,
			service_name: Runtime_Requirements::FORM_WARNING);
		$this->interface_digest = hash('sha256', $this->interface_digest . '|runtime-2-form-stderr');
	}

	/** Bind the PHP parser from the checked installation role. */
	public function bind_runtime_form(library_package $package): void
	{
		if (!$this->allows('runtime-form') || $this->runtime_form !== null || isset($this->imports['func:parse_str'])) {
			throw new \RuntimeException('Conflicting Runtime 2 PHP form provider');
		}
		$this->runtime_form = Authored_Roles::runtime_form($package);
		$this->interface_digest = hash('sha256', json_encode([$this->interface_digest, $package->providers], JSON_THROW_ON_ERROR));
	}

	public function has_runtime_form(): bool
	{
		return $this->runtime_form !== null;
	}

	public function is_runtime_form_export(library_function $target): bool
	{
		return $target === ($this->runtime_form[1] ?? null);
	}

	/** Bind the installed fields archive only after selecting its pinned collection family. */
	public function bind_runtime_fields(library_package $package): void
	{
		if (!$this->allows('runtime-fields') || $this->runtime_fields || !isset($this->standard_collections['vector'])) {
			throw new \RuntimeException('Conflicting Runtime 2 fields provider');
		}
		$bindings = Authored_Roles::runtime_fields($package);
		$sources = $exports = $signatures = $joins = [];
		foreach ($bindings as $key => [$source, $targets]) {
			$join = str_ends_with($key, ':php:func:implode');
			if (($join || str_starts_with($key, 'php:func:')) && isset($this->imports['func:' . $source->name()])) {
				throw new \RuntimeException('Conflicting Runtime 2 fields provider');
			}
			if ($join) $joins[$source->parameters[1]->name] = $source;
			else $sources[$key] = $source;
			$exports[$source->symbol] = [$source, $targets];
			$signatures[$key] = [$source->physical_signature(), array_map(static fn($target) => $target->physical_signature(), $targets)];
		}
		$sources['php:func:implode'] = new runtime_archive_collection_overloads([2=>$joins], argument_index: 1,
			list_context: library_value::strings->canonical(runtime_2: true));
		$this->runtime_fields = $sources;
		$this->runtime_field_exports = $exports;
		$this->interface_digest = hash('sha256', json_encode([$this->interface_digest, $package->providers, $signatures], JSON_THROW_ON_ERROR));
	}

	/** Bind PHP query operations only through the installed canonical collection generation. */
	public function bind_runtime_query(library_package $package): void
	{
		if (!$this->allows(Library_Query::MODULE) || $this->runtime_query !== null
			|| !isset($this->standard_collections['vector']) || isset($this->imports['func:http_build_query'])) {
			throw new \RuntimeException('Conflicting Runtime 2 query provider');
		}
		[$this->runtime_query, $this->runtime_query_exports] = Library_Query::bind($package);
		foreach ($this->runtime_query_exports as [, $targets]) {
			foreach ($targets as $target) $this->runtime_query_symbols[$target->symbol] = true;
		}
		$this->interface_digest = hash('sha256', json_encode([$this->interface_digest, $package->providers], JSON_THROW_ON_ERROR));
	}

	public function has_runtime_query(): bool
	{
		return $this->runtime_query !== null;
	}

	public function is_runtime_query_export(library_function $target): bool
	{
		return isset($this->runtime_query_symbols[$target->symbol]);
	}

	/** Install the private query formatting operations only in the trusted publisher. */
	public function bind_runtime_query_source(): void
	{
		if ($this->library !== Library_Query::MODULE || $this->runtime_query_source) {
			throw new \LogicException('Expected an unbound Runtime 2 query publisher');
		}
		$this->runtime_query_source = [
			'func:runtime_query_finite_decimal' => new runtime_function('runtime_query_finite_decimal', [type_float64::instance()],
				type_string::instance(), Library_Query::FLOAT_FORMAT, '', php_exact_inputs: 1, fresh_owner: true,
				service_name: Library_Query::FLOAT_FORMAT),
			'func:runtime_query_nan_warning' => new runtime_function('runtime_query_nan_warning', [], type_void::instance(),
				'query.nan_warning', '', service_name: 'query.nan_warning'),
		];
		$this->interface_digest = hash('sha256', $this->interface_digest . '|runtime-2-query-format');
	}

	/** Bind typed boxed operations only for a trusted JSON publication. */
	public function bind_runtime_boxed_json_source(bool $qualification = false): void
	{
		$library = $qualification ? 'boxed-json-proof' : 'runtime-json';
		if ($this->library !== $library || $this->runtime_boxed_json_source
			|| !inline_box_type_definition::has_private_json_probe()) {
			throw new \LogicException('Expected a trusted boxed JSON publisher');
		}
		$word = type_int64::instance();
		$text = type_string::instance();
		$bool = type_bool::instance();
		$this->runtime_boxed_json_source = [
			'func:json_boxed_key' => new runtime_function('json_boxed_key', [$text], $word,
				'boxed.json.key', '', const_reference_mask: 1, service_name: 'boxed-json-proof'),
			'func:json_boxed_error' => new runtime_function('json_boxed_error', [$text], type_registry::exception(),
				'boxed.json.error', '', const_reference_mask: 1, fresh_owner: true, service_name: 'boxed-json-proof'),
		];
		foreach (['' => type_mixed::instance(), '_dynamic' => type_dynamic::instance()] as $suffix => $box) {
			$mark = 'json_boxed_mark' . $suffix;
			$inspect = 'json_boxed_inspect' . $suffix;
			$number = 'json_boxed_number' . $suffix;
			$this->runtime_boxed_json_source += [
				"func:$mark" => new runtime_function($mark, [$box, $bool], type_void::instance(),
					'boxed.json.mark', '', reference_mask: 1, service_name: 'boxed-json-proof'),
				"func:$number" => new runtime_function($number, [$text, $box], $bool,
					'boxed.json.number', '', reference_mask: 2, const_reference_mask: 1, service_name: 'boxed-json-proof'),
			];
			$this->runtime_boxed_json_source["func:$inspect"] = new runtime_function($inspect, [$box, $bool], $word,
				'boxed.json.inspect', '', const_reference_mask: 1, borrowed_local: 0, service_name: 'boxed-json-proof');
			if ($qualification && inline_box_type_definition::has_private_materialized()) {
				$remove = 'json_boxed_remove' . $suffix;
				$this->runtime_boxed_json_source["func:$remove"] = new runtime_function($remove, [$box, $word], $bool,
					'boxed.json.remove', '', reference_mask: 1, service_name: 'boxed-json-proof');
			}
			if ($qualification) continue;
			$identity = 'json_boxed_identity' . $suffix;
			$float = 'json_boxed_float' . $suffix;
			$this->runtime_boxed_json_source += [
				"func:$identity" => new runtime_function($identity, [$box], $word,
					'boxed.json.identity', '', const_reference_mask: 1, borrowed_local: 0, service_name: 'boxed-json-proof'),
				"func:$float" => new runtime_function($float, [$box], type_float64::instance(),
					'boxed.json.float', '', const_reference_mask: 1, borrowed_local: 0, service_name: 'boxed-json-proof'),
			];
		}
		$this->interface_digest = hash('sha256', $this->interface_digest . '|runtime-2-boxed-json-v4|' . $library);
	}

	/** Grant the structural JSON source publisher its private checked text diagnostic. */
	public function bind_runtime_json_structural_source(): void
	{
		if ($this->library !== 'runtime-json-structural' || $this->runtime_json_structural_error !== null
			|| !inline_box_type_definition::has_private_json_probe()) {
			throw new \LogicException('Expected an unbound Runtime 2 JSON structural reader publisher');
		}
		$this->runtime_json_structural_error = new runtime_function('json_structural_error', [type_string::instance()],
			type_registry::exception(), 'exception.originless', '', const_reference_mask: 1, synchronous_reader: true);
		$this->interface_digest = hash('sha256', $this->interface_digest . '|runtime-2-json-structural-text');
	}

	/** Only the structural companion publisher can export the qualified typed stage. */
	public function publishes_json_sequence_stage(): bool
	{
		return ($this->library === 'runtime-json-structural' && $this->runtime_json_structural_error !== null)
			|| ($this->library === 'runtime-json-reader' && $this->runtime_json_cursor_source);
	}

	/** The installation publisher supplies this internal formatter to the JSON archive sources. */
	public function bind_runtime_json_float_format(): void
	{
		if ($this->library !== 'runtime-json' || $this->runtime_json_float_format !== null) {
			throw new \LogicException('Expected an unbound Runtime 2 JSON publisher');
		}
		$this->runtime_json_float_format = new runtime_function('json_finite_decimal', [type_float64::instance()],
			type_string::instance(), 'r2.format_json_binary64', '', php_exact_inputs: 1, fresh_owner: true,
			service_name: 'r2.format_json_binary64');
		$this->runtime_json_publication_float = new runtime_function('json_publication_decimal', [type_float64::instance()],
			type_string::instance(), Runtime_Requirements::JSON_PUBLICATION_FLOAT, '', php_exact_inputs: 1, fresh_owner: true,
			service_name: Runtime_Requirements::JSON_PUBLICATION_FLOAT);
		$this->interface_digest = hash('sha256', $this->interface_digest . '|runtime-2-json-float-format');
	}

	/** An ordinary project dependency cannot enable compiler-private dispatch. */
	public function bind_runtime_worker_batch(): void
	{
		if ($this->runtime_worker_batch || !$this->caller_vector_segment || $this->library !== null) {
			throw new \LogicException('Expected an unbound Runtime 2 worker application');
		}
		$this->runtime_worker_batch = true;
		$word = type_int64::instance();
		$this->runtime_balanced_range = new runtime_function('balanced_range', [$word, $word, $word],
			type_segment_range::instance(), 'worker.balanced_range', '', parameter_names: ['length', 'parts', 'part'],
			service_name: Runtime_Requirements::WORKER_BATCH);
		$this->interface_digest = hash('sha256', $this->interface_digest . '|runtime-2-worker-batch');
	}

	/** Generated managed-field declarations resolve vector<string> through the verified consumer. */
	public function bind_archive_vector_field(type_availability $consumer): void
	{
		$binding = $consumer->standard_collections['vector'] ?? null;
		if ($binding === null || !$consumer->private_collection_symbols
			|| ($this->standard_collections && $this->standard_collections !== ['vector'=>$binding])) {
			throw new \RuntimeException('Expected an installed Runtime 2 vector provider for archive fields');
		}
		$this->standard_collections = ['vector'=>$binding];
		$this->private_collection_symbols = true;
		$this->explicit_collections = $consumer->explicit_collections;
	}

	/** Source providers share the collection contract without publishing native entry points. @param array<string,mixed> $profile */
	public function bind_source_collections(array $profile, bool $explicit): void
	{
		collection_contract::validate($profile);
		if ($this->standard_collections) throw new \LogicException('Expected one standard collection provider');
		$this->private_collection_symbols = true;
		foreach (array_keys($profile['bindings']) as $family) {
			if (($profile['requirements'][$family]['owned_callable_element'] ?? false) === true)
				$this->source_owned_callable_elements[$family] = true;
		}
		$this->caller_vector_segment = $profile['caller_vector_segment'] ?? false;
		$this->bind_collection_roles($profile, $explicit);
		$this->interface_digest = hash('sha256', json_encode([$this->interface_digest, 'private-collection-symbols',
			$this->source_owned_callable_elements, $this->caller_vector_segment], JSON_THROW_ON_ERROR));
	}

	/** Bind the selected families and fingerprint their shared access contracts. @param array<string,mixed> $profile */
	private function bind_collection_roles(array $profile, bool $explicit): void
	{
		$bindings = $profile['bindings'];
		foreach ($profile['requirements'] as $family => $contract) {
			$this->collection_methods[$family] = $contract['operations'];
			$this->collection_projections[$family] = $contract['projection'];
			$this->collection_access[$family] = ($contract['element_access'] ? Generic_Capabilities::ELEMENT_ACCESS : 0)
				| ($contract['writable_iteration'] ? Generic_Capabilities::WRITABLE_ITERATION : 0);
		}
		foreach ($profile['fill_factories'] ?? [] as $name => $family) {
			if (!isset($this->collection_methods[$family]['resize'])) throw new \LogicException('Expected resize for collection fill');
			$this->fill_factories['func:' . $name] = new collection_fill_factory($name, $family);
		}
		$this->standard_collections = $bindings;
		$this->explicit_collections = $explicit;
		$this->interface_digest = hash('sha256', json_encode([$this->interface_digest, $bindings, $profile['fill_factories'] ?? [], $explicit, $this->segment_storage, $this->position_index_keys, $this->collection_io, $this->authored_aliases, $this->unavailable_roles, $this->missing_headers, $this->collection_methods, $this->collection_projections, $this->collection_access], JSON_THROW_ON_ERROR));
	}

	/** Source families carry their own grants even if the native catalog also declares the same name. */
	public function uses_source_collection(string $family): bool
	{
		return $this->private_collection_symbols && isset($this->standard_collections[$family]);
	}

	/** Read the private source provider's owned_callable_element grant for one family. */
	public function allows_source_owned_callable_element(string $family): bool
	{
		return $this->uses_source_collection($family) && isset($this->source_owned_callable_elements[$family]);
	}

	/** Explicit imports and the canonical spelling reference a single stable entry. */
	public function collection_symbol(string $family): string
	{
		return $this->explicit_collections && !$this->private_collection_symbols
			? 'class:' . $this->standard_collections[$family] : 'sdk:' . $family;
	}

	/** Expose the legacy spelling only in a host-selected source collection profile. */
	public function source_collection_alias(string $name): ?string
	{
		if (!$this->private_collection_symbols || !$this->explicit_collections) return null;
		$family = array_search($name, $this->standard_collections, true);
		return $family === false ? null : $family;
	}

	/** @param array<string,true> $products Grant only private type spelling to the reconstructed declarations. */
	public function with_record_layout(array $products): self
	{
		$copy = clone $this;
		$copy->layout_products = $products;
		return $copy;
	}

	/** Allow catalogued failures without granting access to private storage operations. */
	public function with_catalog_failures(): self
	{
		$copy = clone $this;
		$copy->catalog_failures = true;
		return $copy;
	}

	/** Keep native errors without an authored location in this provider unit. */
	public function with_originless_errors(): self
	{
		$copy = clone $this;
		$copy->originless_errors = true;
		$copy->interface_digest = hash('sha256', $this->interface_digest . '|originless-errors');
		return $copy;
	}

	/** Only the installed error declaration initializes the root message from argument zero. */
	public function with_error_message_parameter(): self
	{
		$copy = clone $this;
		$copy->error_message_parameter = true;
		$copy->interface_digest = hash('sha256', $this->interface_digest . '|error-message-parameter');
		return $copy;
	}

	/** Supply the originless value error constructor to the authorized publisher unit. */
	public function with_field_value_error(): self
	{
		$copy = clone $this;
		$copy->runtime_field_value_error = new runtime_function('runtime_fields_value_error',
			[type_string::instance()], type_registry::exception(), 'exception.foreign', '',
			const_reference_mask: 1, synchronous_reader: true);
		$copy->interface_digest = hash('sha256', $this->interface_digest . '|runtime-field-value-error');
		return $copy;
	}

	/** Authorize checked suffix construction only in the selected runtime unit. */
	public function with_buffer_operations(bool $catalog_failures = false, ?string $family = null): self
	{
		$copy = clone $this;
		$copy->buffer_operations = true;
		$copy->catalog_failures = $catalog_failures;
		$copy->source_collection = $family;
		return $copy;
	}

	public function with_sparse_cursor(): self
	{
		if (!$this->buffer_operations) throw new \LogicException('Expected private buffer operations');
		$copy = clone $this;
		$copy->sparse_cursor = true;
		return $copy;
	}

	/** The host grants this only to a runtime compilation unit. */
	public function with_byte_operations(): self
	{
		$copy = clone $this;
		$copy->byte_operations = true;
		return $copy;
	}

	/** Only reviewed SDK units receive the package's private declarations. */
	public function with_native(native_abi_package $package): self
	{
		$copy = clone $this;
		$copy->native = $package;
		return $copy;
	}

	/** @param array<string,array> $profile Validated declarations, with no implicit type or constant grants. */
	public function bind_partial_module(string $name, array $profile): void
	{
		if (!$this->allows($name) || !$profile) throw new \LogicException('Expected an activated SDK module');
		$this->partial_modules[$name] = [];
		foreach ($profile as $signature) {
			if (isset($signature['type'])) $this->partial_types[$name][$signature['type']] = true;
			elseif (isset($signature['field'])) $this->collection_fields[$signature['owner']][$signature['field']] = $signature['symbol'];
			elseif (isset($signature['constant'])) $this->partial_constants[$name][$signature['constant']] = true;
			elseif (isset($signature['callback'])) $this->callback_groups[$signature['callback']] = true;
			elseif (isset($signature['rules'])) $this->rewrite_rules[$signature['rules']] = true;
			elseif (isset($signature['structural'])) $this->partial_structural[$name][$signature['structural']] = true;
			elseif (isset($signature['overload'])) {
				$family = $signature['overload'];
				$arity = $signature['arity'];
				unset($signature['overload'], $signature['arity']);
				$this->partial_overloads[$name][$family][$arity][] = $signature;
			}
			else $this->partial_modules[$name][$signature['symbol']] = $signature;
		}
		$this->interface_digest = hash('sha256', json_encode([$this->interface_digest, $name, $profile], JSON_THROW_ON_ERROR));
	}

	/** Only verified opaque record headers contribute additional value cast names. */
	public function installed_opaque_value(string $name): ?record_type_definition
	{
		$type = Library_Opaque_Record::installed_type($name, $this->nominal_headers);
		return $type !== null && ($this->records[$name][0] ?? null) === $type->declaration->archive_owner ? $type : null;
	}

	/** Only reviewed installed roles can admit checked casts to their own canonical inline result payloads. */
	public function installed_checked_inline_payload(string $name): ?record_type_definition
	{
		$selection = match ($name) {
			Library_Inline_Record::CURL_RESPONSE => ['runtime-curl', Library_Inline_Record::CURL_RESPONSE_HEADER,
				$this->runtime_curl['curl_request_exec'][0] ?? null],
			Library_Inline_Record::FILE_STAMP => ['runtime-filesystem', Library_Inline_Record::FILE_STAMP_HEADER,
				$this->runtime_filesystem['fs_file_stamp'][0] ?? null],
			Library_Inline_Record::PROCESS_OUTPUT => ['runtime-process', Library_Inline_Record::PROCESS_OUTPUT_HEADER,
				$this->runtime_process_usage['process_result'][0] ?? null],
			default => null,
		};
		if ($selection === null) return null;
		[$owner, $header, $operation] = $selection;
		if (($this->records[$name] ?? null) !== [$owner, $header]) return null;
		$record = $this->nominal_headers[$name]->declaration_nodes[0] ?? null;
		$result = $operation?->return_type_def();
		return $record instanceof ast_record_declaration && $result !== null && value_projection::resolve($result) === value_projection::checked
			&& $result->operand_payload() === $record->definition ? $record->definition : null;
	}

	public function allows_type(string $module, string $name): bool
	{
		return $this->allows($module) || isset($this->partial_types[$module][$name]);
	}

	public function supplies_storage(type_definition $type): bool
	{
		if (!$this->missing_headers) return true;
		foreach ($type->cpp_headers() as $header) {
			if (isset($this->missing_headers[$header])) return false;
		}
		return true;
	}

	/** A projected call uses its provider symbol instead of its original native header. */
	private function supplies_builtin(runtime_function $binding, ?int $arity = null): bool
	{
		if ($binding instanceof library_function) return $binding->supports_collections($this->standard_collections);
		$missing = $this->unavailable_roles[$binding->role_key()] ?? [];
		if (isset($missing[-1]) || ($arity !== null && isset($missing[$arity]))) return false;
		if (!$this->collection_io || Collection_IO::published($binding, $this, $arity)) return true;
		return !isset($this->missing_headers[$binding->header]) && !$binding->requires_collection_bridge();
	}

	/** Check the installed signature when a module supplies only part of its overload set. */
	public function allows_call(published_runtime_call|inferred_runtime_factory $call): bool
	{
		if ($call instanceof runtime_function && $call->required_module === null) return $this->supplies_builtin($call);
		if ($call instanceof inferred_runtime_factory || $this->allows($call->required_module)) return true;
		if ($call instanceof regex_callback_overloads) return isset($this->callback_groups[$call->name]);
		if ($call instanceof regex_callback_function) return isset($this->callback_groups[$call->name()]);
		if ($call instanceof json_decoder_contract || $call instanceof record_decode_function) return isset($this->partial_structural[$call->required_module][$call->header]);
		if ($call instanceof runtime_overloads) {
			$groups = $this->partial_overloads[$call->required_module] ?? [];
			if (!$groups) return false;
			foreach ($call->fixed as $binding) if (isset($groups[$binding->name()])) return true;
			foreach ($call->by_arity as $variants) {
				foreach ($variants as $binding) if (isset($groups[$binding->name()])) return true;
			}
			return false;
		}
		return $call instanceof runtime_function
			&& ($this->partial_modules[$call->required_module][$call->symbol] ?? null) === $call->physical_signature();
	}

	/** A scalar-only structural provider cannot treat opaque collection storage as a data schema. */
	public function allows_structural_input(string $module, type_definition $type): bool
	{
		if ($this->allows($module)) return true;
		return !$type instanceof native_sequence_reader_type
			&& !((Resolved_Value::record_layout($type) === $type) && $type->application?->origin->standard_family !== null);
	}

	/** Test the final binding after selector projection and any rewrite of input modes. */
	public function allows_overload(runtime_function $binding, int $arity): bool
	{
		if ($binding->required_module === null) return $this->supplies_builtin($binding, $arity);
		if ($this->allows($binding->required_module)) return true;
		if ($binding instanceof record_encode_function) return isset($this->partial_structural[$binding->required_module][$binding->header]);
		$grants = $this->partial_overloads[$binding->required_module][$binding->name()][$arity] ?? [];
		return in_array($binding->physical_signature(), $grants, true);
	}

	public function unavailable_type(string $name, string $module): string
	{
		return isset($this->modules[$module]) ? "Type $name is not published by installed module $module"
			: "Type $name requires module $module";
	}

	public function unavailable_call(string $name, published_runtime_call $call): string
	{
		$module = $call->required_module;
		if ($module === null) return "Function $name is not published by installed SDK";
		return isset($this->partial_modules[$module]) ? "Function $name is not published by installed module $module"
			: "Function $name requires module $module";
	}

	/** Null denotes an always-available export. */
	public function allows(?string $module): bool
	{
		return $module === null || (isset($this->modules[$module]) && !isset($this->partial_modules[$module]));
	}

	/** Resolve authored names before unqualified builtins. */
	public function imported(string $key): library_function|library_generic|null
	{
		$value = $this->imports[$key] ?? null;
		return $value instanceof library_function
			&& in_array($key, ['func:' . mysqli_retained_binding::BRIDGE, 'func:' . mysqli_retained_binding::MIXED_BRIDGE, 'func:' . mysqli_id_slice_binding::BRIDGE], true)
			&& $value->symbol === library_function::identity('runtime-mysqli', substr($key, 5)) ? null : $value;
	}

	/** Supply a prepared PHP variant only for its public source binding and exact output. */
	public function preg_output_variant(runtime_function $source, library_collection|inline_box_type_definition $output): ?runtime_function
	{
		$name = $source->name();
		if ($source !== ($this->runtime_regex[$name][0] ?? null)) return null;
		$key = $output instanceof inline_box_type_definition ? self::boxed_preg_output_role($name, $output)
			: (Library_Regex_Fixed_Order::role($name, $output->name) ?? self::REGEX_PREG_VARIANTS[$output->name] ?? null);
		$target = $key !== null ? ($this->runtime_regex[$key][0] ?? null) : null;
		return $target?->name() === $name ? $target : null;
	}

	/** @return array{array<string,library_function>,array<string,library_function>}|null */
	public function ordered_regex_rule_exports(runtime_function $source): ?array
	{
		if ($this->runtime_regex_rules === []) return null;
		[$operations, $readers] = $this->runtime_regex_rules;
		$subjects = $operations[$source->name()] ?? null;
		if ($subjects === null || $this->authored_export($source, 5) === null) return null;
		$variants = $subjects[$source->parameters[2]->name] ?? null;
		return $variants === null ? null : [$variants, $readers];
	}

	/** The ordered writer shares the public callback signature and selected hash readers.
	 * @return array{library_function,array<string,library_function>}|null
	 */
	public function ordered_regex_callback_export(runtime_function $source): ?array
	{
		if ($source->name() !== 'preg_replace_callback') return null;
		$writer = $this->runtime_regex_rules[2][$source->symbol] ?? null;
		return $writer === null ? null : [$writer, $this->runtime_regex_rules[1]];
	}

	/** Additional callable rows require the verified regex publisher or the matching installed role. */
	public function allows_scoped_regex_callback(?type_definition $row): bool
	{
		$identity = Library_Regex_Callback::row_identity($row);
		if ($identity === null || $identity === Library_Regex_Callback::NUMBERED) return false;
		return $this->publishes_preg_matches() || $this->has_php_regex_callback_row($identity);
	}

	public function has_php_regex_callback_row(string $identity): bool
	{
		$key = self::regex_callback_role(library_value::text->canonical(), $identity);
		return isset($this->runtime_regex[$key]);
	}

	public function publishes_regex_callback_table(?string $identity = null): bool
	{
		$role = $identity === null ? 'preg_replace_callback_array' : self::regex_callback_role(library_value::text->canonical(), $identity, true);
		return $this->publishes_preg_matches() || isset($this->runtime_regex[$role]);
	}

	public function is_php_regex_callback(runtime_function $source): bool
	{
		return $source === ($this->runtime_regex['preg_replace_callback'][0] ?? null);
	}

	public function php_regex_callback_subject(type_definition $subject, string $identity, bool $table = false): ?runtime_function
	{
		$payload = Resolved_Value::implicit_nullable_payload($subject) ?? $subject;
		$payload = library_collection::authored($payload) ?? $payload;
		$role = self::regex_callback_role($payload, $identity, $table);
		return $this->runtime_regex[$role][0] ?? null;
	}

	/** Return the selected authored target without exposing its private name through ordinary lookup. */
	public function authored_export(runtime_function $source, int $arity): ?library_function
	{
		$json = $this->runtime_json_exports[$source->symbol] ?? null;
		if ($json !== null && $arity === 1 && $source === $json[0]) return $json[1];
		$io = $this->runtime_io[$source->name()] ?? null;
		if ($io !== null && $source === $io[0]) return $io[1][$arity] ?? null;
		$filesystem = $this->runtime_filesystem[$source->name()] ?? null;
		if ($filesystem !== null && $source === $filesystem[0]) {
			return $arity === count($source->parameters) ? $filesystem[1] : ($arity === 2 ? $filesystem[2] : null);
		}
		if ($this->runtime_datetime_date !== null && $source === $this->runtime_datetime_date[0]) {
			return $this->runtime_datetime_date[1][$arity] ?? null;
		}
		if ($this->runtime_datetime_strtotime !== null && $source === $this->runtime_datetime_strtotime[0]) {
			return $this->runtime_datetime_strtotime[1][$arity] ?? null;
		}
		if ($this->runtime_form !== null && $arity === 2 && $source === $this->runtime_form[0]) {
			return $this->runtime_form[1];
		}
		$reader = $this->runtime_json_pull_reader[$source->name()] ?? null;
		if ($reader !== null && $source === $reader[0] && count($source->parameters) === $arity) return $reader[1];
		$document = $this->runtime_json_document[$source->name()] ?? null;
		if ($document !== null && $source === $document[0]) return $document[1][$arity] ?? null;
		$ui = $this->runtime_ui[$source->name()] ?? null;
		if ($ui !== null && $source === $ui[0] && count($source->parameters) === $arity) return $ui[1];
		$fcgi = $this->runtime_fcgi[$source->name()] ?? null;
		if ($fcgi !== null && $source === $fcgi[0] && count($source->parameters) === $arity) return $fcgi[1];
		$process = $this->runtime_process_usage[$source->name()] ?? null;
		if ($process !== null && $source === $process[0]) return $process[1][$arity] ?? null;
		$mysqli = $this->runtime_mysqli[$source->name()] ?? null;
		if ($mysqli !== null && $source === $mysqli[0]) return $mysqli[1][$arity] ?? null;
		$curl = $this->runtime_curl[$source->name()] ?? null;
		if ($curl !== null) {
			if ($source === $curl[0]) return $curl[1][$arity] ?? null;
			if ($curl[0] instanceof runtime_overloads && $arity === 3
				&& $source === $curl[0]->variant($source->parameters[2], $curl[0]->by_arity[$arity])) return $curl[1][$source->symbol];
		}
		$regex = $this->runtime_regex[$source->name()] ?? null;
		if ($regex !== null && $source === $regex[0]) return $regex[1][$arity] ?? null;
		$grep_mixed = $this->runtime_regex['preg_grep_mixed'] ?? null;
		if ($grep_mixed !== null && $source === $grep_mixed[0]) return $grep_mixed[1][$arity] ?? null;
		$subject = $source->parameters[2] ?? null;
		$variants = match ($source->name()) {
			'preg_filter' => self::REGEX_PREG_FILTER_VARIANTS,
			'preg_replace' => self::REGEX_PREG_REPLACE_VARIANTS,
			default => self::REGEX_PREG_VARIANTS,
		};
		$role = $source->name() === 'preg_replace_callback' && $subject !== null
			? self::regex_callback_role($subject, $source->parameters[1]->name)
			: (($subject instanceof inline_box_type_definition ? self::boxed_preg_output_role($source->name(), $subject) : null)
				?? Library_Regex_Fixed_Order::role($source->name(), $subject?->name ?? '')
				?? $variants[$subject?->name ?? ''] ?? null);
		if ($source->name() === 'preg_replace_callback_array'
			&& ($identity = Library_Regex_Callback::table_identity($source->parameters[0]->name)) !== null) {
			$role = self::regex_callback_role($source->parameters[1], $identity, true);
		}
		if ($role !== null) {
			$variant = $this->runtime_regex[$role] ?? null;
			if ($variant !== null && $source === $variant[0]) return $variant[1][$arity] ?? null;
		}
		$datetime = $this->runtime_datetime[$source->name()] ?? null;
		if ($datetime !== null && $arity === $source->required_parameters && $source === $datetime[0]) return $datetime[1];
		$fields = $this->runtime_field_exports[$source->symbol] ?? $this->runtime_query_exports[$source->symbol] ?? null;
		if ($fields !== null && $source === $fields[0]) return $fields[1][$arity] ?? null;
		$alias = $this->authored_aliases[$source->role_key()][$arity] ?? null;
		return $alias === null ? null : $this->imports[$alias];
	}

	/** Select a published free name under this project's source-surface policy. */
	public function runtime_function(string $key, flavor $flavor): published_runtime_call|inferred_runtime_factory|null
	{
		if ($key === 'func:balanced_range' && $this->runtime_balanced_range !== null) return $this->runtime_balanced_range;
		if ($this->byte_operations && $flavor === flavor::php && str_starts_with($key, 'func:__scpp_')) return runtime_byte_operation::resolve($key);
		if (str_starts_with($key, 'func:scpp\\native\\')) return $this->native?->resolve($key);
		if ($flavor === flavor::php && isset($this->modules['compiler-private-frontend']) && str_starts_with($key, 'func:host_')) {
			require_once __DIR__ . '/../examples/retained_frontend/socket/bindings.php';
			$binding = private_frontend_binding($key);
			if ($binding !== null) return $binding;
		}
		if ($flavor === flavor::php && isset($this->runtime_boxed_json_source[$key])) {
			return $this->runtime_boxed_json_source[$key];
		}

		if ($this->runtime_json !== null && $flavor === flavor::php && $key === 'func:json_encode') return $this->runtime_json;
		if ($key === 'func:json_decode_as') {
			if ($flavor === flavor::php && $this->runtime_json_structural !== null) return $this->runtime_json_structural;
			if ($this->runtime_json_text_tree !== null && ($this->general_api || $flavor === flavor::php || $flavor === flavor::cpp)) {
				return $this->runtime_json_text_tree;
			}
		}
		if ($flavor === flavor::php && $key === 'func:json_structural_error') return $this->runtime_json_structural_error;
		if (isset($this->runtime_json_decoders[$key]) && ($this->general_api || $flavor === flavor::cpp
			|| ($flavor === flavor::php && $key === 'func:json_decode'))) return $this->runtime_json_decoders[$key];
		if ($this->runtime_json_float_format !== null && $flavor === flavor::php && $key === 'func:json_finite_decimal') {
			return $this->runtime_json_float_format;
		}
		if ($flavor === flavor::php && $key === 'func:json_publication_decimal' && $this->runtime_json_publication_float !== null) {
			return $this->runtime_json_publication_float;
		}
		if ($flavor === flavor::php && isset($this->runtime_cooperative_scheduler[$key])) {
			return $this->runtime_cooperative_scheduler[$key];
		}
		if ($flavor === flavor::php && isset($this->runtime_datetime_clock[$key])) {
			return $this->runtime_datetime_clock[$key];
		}
		if ($flavor === flavor::php && isset($this->runtime_process_engine[$key])) return $this->runtime_process_engine[$key];
		if ($flavor === flavor::php && isset($this->runtime_curl_engine[$key])) return $this->runtime_curl_engine[$key];
		if ($flavor === flavor::php && isset($this->runtime_mysqli_engine[$key])) return $this->runtime_mysqli_engine[$key];
		if ($this->runtime_mysqli && str_starts_with($key, 'func:') && ($this->general_api || $flavor === flavor::cpp)) {
			$name = substr($key, 5);
			if ($name !== 'db_handle' && isset($this->runtime_mysqli[$name])) return $this->runtime_mysqli[$name][0];
		}
		if ($this->runtime_curl && str_starts_with($key, 'func:')) {
			$curl = $this->runtime_curl[substr($key, 5)] ?? null;
			if ($curl !== null && ($curl[2] ? $flavor === flavor::php : $this->general_api || $flavor === flavor::cpp)) return $curl[0];
		}
		if ($flavor === flavor::php && isset($this->runtime_regex_engine[$key])) return $this->runtime_regex_engine[$key];
		if ($flavor === flavor::php && $key === 'func:datetime_utc_calendar') return $this->runtime_datetime_utc_calendar;
		if ($flavor === flavor::php && $key === 'func:datetime_local_calendar') return $this->runtime_datetime_local_calendar;
		if ($flavor === flavor::php && $key === 'func:datetime_mktime') return $this->runtime_datetime_mktime;
		if ($flavor === flavor::php && isset($this->runtime_io_stdout[$key])) return $this->runtime_io_stdout[$key];
		if ($flavor === flavor::php && isset($this->runtime_io_stream_owner[$key])) return $this->runtime_io_stream_owner[$key];
		if ($key === 'func:json_pull_reader_create' && ($this->general_api || $flavor === flavor::cpp)) {
			$reader = $this->runtime_json_pull_reader['json_pull_reader_create'][0] ?? null;
			if ($reader !== null) return $reader;
		}
		if ($this->runtime_json_document && ($this->general_api || $flavor === flavor::cpp) && str_starts_with($key, 'func:')) {
			$document = $this->runtime_json_document[substr($key, 5)] ?? null;
			if ($document !== null) return $document[0];
		}
		if ($this->runtime_ui && ($this->general_api || $flavor === flavor::cpp) && str_starts_with($key, 'func:')) {
			$ui = $this->runtime_ui[substr($key, 5)] ?? null;
			if ($ui !== null) return $ui[0];
		}
		if ($this->runtime_fcgi && ($this->general_api || $flavor === flavor::cpp) && str_starts_with($key, 'func:')) {
			$fcgi = $this->runtime_fcgi[substr($key, 5)] ?? null;
			if ($fcgi !== null) return $fcgi[0];
		}
		if ($this->runtime_field_value_error !== null && $flavor === flavor::php && $key === 'func:runtime_fields_value_error') {
			return $this->runtime_field_value_error;
		}
		if ($flavor === flavor::php && isset($this->runtime_fcgi_host[$key])) return $this->runtime_fcgi_host[$key];
		if ($flavor === flavor::php && isset($this->runtime_ui_host[$key])) return $this->runtime_ui_host[$key];
		if ($flavor === flavor::php && isset($this->runtime_webview_host[$key])) return $this->runtime_webview_host[$key];
		if ($flavor === flavor::php) {
			$filesystem = match ($key) {
				'func:filesystem_read_bytes' => $this->runtime_filesystem_read,
				'func:filesystem_write_bytes' => $this->runtime_filesystem_write,
				default => $this->runtime_filesystem_operations[$key] ?? null,
			};
			if ($filesystem !== null) return $filesystem;
		}
		if ($this->runtime_datetime_utc_error !== null && $flavor === flavor::php && $key === 'func:utc_failure') {
			return $this->runtime_datetime_utc_error;
		}
		if ($this->runtime_io) {
			$name = match ($key) {
				'func:fopen' => $flavor === flavor::php ? 'io_open' : null,
				'func:fclose' => $flavor === flavor::php ? 'io_close' : null,
				'func:fwrite', 'func:fputs' => $flavor === flavor::php ? 'io_write' : null,
				'func:ftell' => $flavor === flavor::php ? 'io_tell' : null,
				'func:fflush' => $flavor === flavor::php ? 'io_flush' : null,
				'func:feof' => $flavor === flavor::php ? 'io_eof' : null,
				'func:fseek' => $flavor === flavor::php ? 'io_seek' : null,
				'func:rewind' => $flavor === flavor::php ? 'io_rewind' : null,
				'func:fread' => $flavor === flavor::php ? 'io_read' : null,
				'func:fgets' => $flavor === flavor::php ? 'io_read_line' : null,
				'func:fputcsv' => $flavor === flavor::php ? 'fputcsv' : null,
				'func:io_open', 'func:io_close', 'func:io_write', 'func:io_tell', 'func:io_flush', 'func:io_eof', 'func:io_error',
				'func:io_seek', 'func:io_rewind', 'func:io_read', 'func:io_read_line', 'func:io_stdin', 'func:io_stdout', 'func:io_stderr',
				'func:io_unix_listen', 'func:io_unix_listening', 'func:io_unix_accept', 'func:io_unix_connect', 'func:io_unix_connected',
				'func:io_unix_close_listener', 'func:io_unix_close_connection', 'func:io_unix_read_line',
				'func:io_unix_set_timeout', 'func:io_unix_write_all' => $this->general_api || $flavor === flavor::cpp ? substr($key, 5) : null,
				default => null,
			};
			if ($name !== null) return $this->runtime_io[$name][0] ?? null;
		}
		if ($this->runtime_filesystem) {
			$name = match ($key) {
				'func:file_exists' => $flavor === flavor::php ? 'fs_exists' : null,
				'func:basename', 'func:dirname', 'func:is_file', 'func:is_dir', 'func:is_link', 'func:rename', 'func:mkdir', 'func:rmdir', 'func:touch', 'func:copy'
					=> $flavor === flavor::php ? 'fs_' . substr($key, 5) : null,
				'func:file_get_contents', 'func:file_put_contents', 'func:filesize', 'func:filemtime', 'func:unlink', 'func:realpath', 'func:scandir'
					=> $flavor === flavor::php ? substr($key, 5) : null,
				'func:fs_basename', 'func:fs_dirname', 'func:fs_get', 'func:fs_put',
				'func:fs_exists', 'func:fs_is_file', 'func:fs_is_dir', 'func:fs_is_link', 'func:fs_size', 'func:fs_mtime',
				'func:fs_rename', 'func:fs_mkdir', 'func:fs_rmdir', 'func:fs_remove', 'func:fs_realpath', 'func:fs_is_windows', 'func:fs_scan', 'func:fs_read_snapshot', 'func:fs_stage', 'func:fs_touch', 'func:fs_copy', 'func:fs_pin_open', 'func:fs_pin_present', 'func:fs_pin_read', 'func:fs_pin_matches', 'func:fs_file_stamp', 'func:fs_lock_empty', 'func:fs_lock_try',
				'func:fs_lock_wait', 'func:fs_lock_release', 'func:fs_lock_transfer'
					=> $this->general_api || $flavor === flavor::cpp ? substr($key, 5) : null,
				default => null,
			};
			if ($name !== null && isset($this->runtime_filesystem[$name])) return $this->runtime_filesystem[$name][0];
		}
		if ($this->runtime_regex && str_starts_with($key, 'func:')) {
			$name = substr($key, 5);
			if ($flavor === flavor::php && isset(self::REGEX_PHP_ALIASES[$name])) {
				return $this->runtime_regex[self::REGEX_PHP_ALIASES[$name]][0] ?? null;
			}
			if ($name === 'preg_grep') return $flavor === flavor::php ? $this->runtime_preg_grep : null;
			if ($name === 'preg_filter') return $flavor === flavor::php ? $this->runtime_preg_filter : null;
			if ($name === 'preg_replace') return $flavor === flavor::php ? $this->runtime_preg_replace : null;
			$fixed = Library_Regex_Fixed_Order::routes()[$name] ?? null;
			$visible = !str_starts_with($name, 'preg_replace_callback_array_') && ($fixed === null || $fixed[0] === $name) && match ($name) {
				'preg_match', 'preg_match_all', 'preg_split_offsets', 'preg_replace_callback', 'preg_replace_callback_array',
				Library_Regex_Fixed_Order::SET, Library_Regex_Fixed_Order::PATTERN => $flavor === flavor::php,
				'preg_match_named', 'preg_match_all_named_rows', 'preg_match_all_named_columns',
				'preg_match_nullable_numbered', 'preg_match_nullable_named',
				'preg_match_offset_numbered', 'preg_match_offset_named',
				'preg_match_nullable_offset_numbered', 'preg_match_nullable_offset_named', 'preg_match_boxed',
				'preg_match_all_offset_numbered', 'preg_match_all_offset_named_rows', 'preg_match_all_offset_named_columns',
				'preg_match_all_nullable_numbered', 'preg_match_all_nullable_named_rows', 'preg_match_all_nullable_named_columns',
				'preg_match_all_nullable_offset_numbered', 'preg_match_all_nullable_offset_named_rows',
				'preg_match_all_nullable_offset_named_columns', 'preg_match_all_boxed',
				'preg_filter_indexed', 'preg_filter_int_keys', 'preg_filter_string_keys', 'preg_filter_scalar', 'preg_filter_mixed', 'preg_grep_mixed',
				'preg_replace_scalar', 'preg_replace_vector', 'preg_replace_int_keys', 'preg_replace_string_keys',
				'preg_replace_callback_vector', 'preg_replace_callback_int_keys', 'preg_replace_callback_string_keys',
				'preg_replace_callback_boxed_scalar', 'preg_replace_callback_boxed_vector',
				'preg_replace_callback_boxed_int_keys', 'preg_replace_callback_boxed_string_keys',
				'preg_replace_callback_named_scalar', 'preg_replace_callback_named_vector',
				'preg_replace_callback_named_int_keys', 'preg_replace_callback_named_string_keys',
				'preg_replace_callback_nullable_scalar', 'preg_replace_callback_nullable_vector',
				'preg_replace_callback_nullable_int_keys', 'preg_replace_callback_nullable_string_keys',
				'preg_replace_callback_nullable_named_scalar', 'preg_replace_callback_nullable_named_vector',
				'preg_replace_callback_nullable_named_int_keys', 'preg_replace_callback_nullable_named_string_keys',
				'preg_replace_callback_offset_scalar', 'preg_replace_callback_offset_vector',
				'preg_replace_callback_offset_int_keys', 'preg_replace_callback_offset_string_keys',
				'preg_replace_callback_offset_named_scalar', 'preg_replace_callback_offset_named_vector',
				'preg_replace_callback_offset_named_int_keys', 'preg_replace_callback_offset_named_string_keys',
				'preg_replace_callback_nullable_offset_scalar', 'preg_replace_callback_nullable_offset_vector',
				'preg_replace_callback_nullable_offset_int_keys', 'preg_replace_callback_nullable_offset_string_keys',
				'preg_replace_callback_nullable_offset_named_scalar', 'preg_replace_callback_nullable_offset_named_vector',
				'preg_replace_callback_nullable_offset_named_int_keys', 'preg_replace_callback_nullable_offset_named_string_keys' => false,
				default => $this->general_api || $flavor === flavor::cpp,
			};
			if ($visible && isset($this->runtime_regex[$name])) return $this->runtime_regex[$name][0];
		}
		if ($this->runtime_process_usage && str_starts_with($key, 'func:')) {
			$process = $this->runtime_process_usage[substr($key, 5)] ?? null;
			if ($process !== null && (($process[2] ?? true) ? $flavor === flavor::php : $this->general_api || $flavor === flavor::cpp)) {
				return $process[0];
			}
		}
		if ($flavor === flavor::php && $key === 'func:parse_str' && $this->runtime_form !== null) {
			return $this->runtime_form[0];
		}
		if ($flavor === flavor::php && $key === 'func:form_write_warning' && $this->runtime_form_warning !== null) {
			return $this->runtime_form_warning;
		}
		if ($flavor === flavor::php && $key === 'func:strtotime' && $this->runtime_datetime_strtotime !== null) {
			return $this->runtime_datetime_strtotime[0];
		}
		if ($flavor === flavor::php && $key === 'func:date' && $this->runtime_datetime_date !== null) {
			return $this->runtime_datetime_date[0];
		}
		if ($flavor === flavor::php && $key === 'func:time' && isset($this->runtime_datetime['dt_now'])) {
			return $this->runtime_datetime['dt_now'][0];
		}
		if ($this->runtime_datetime && str_starts_with($key, 'func:')) {
			$name = substr($key, 5);
			$visible = $name === 'microtime'
				? $flavor === flavor::php : ($this->general_api || $flavor === flavor::cpp);
			if ($visible && isset($this->runtime_datetime[$name])) return $this->runtime_datetime[$name][0];
		}
		if ($flavor === flavor::php && isset($this->runtime_query_source[$key])) return $this->runtime_query_source[$key];
		if ($flavor === flavor::php && $key === 'func:http_build_query' && $this->runtime_query !== null) return $this->runtime_query;
		$fields = $this->runtime_fields[$flavor->name . ':' . $key] ?? null;
		if ($fields !== null) return $fields;
		$call = runtime_functions::free($key, $flavor);
		if ($call !== null || !($this->general_api || $flavor === flavor::cpp)) return $call;
		return $this->runtime_fields['general:' . $key] ?? $this->fill_factories[$key] ?? runtime_functions::resolve('general:' . $key);
	}

	/** Resolve installed fields members only at a prepared member site. */
	public function runtime_field_member(string $key): ?runtime_function
	{
		$role = $this->runtime_fields[$key] ?? null;
		return $role instanceof runtime_function ? $role : null;
	}

	/** Resolve a module constant under the active provider and source flavor. */
	public function runtime_constant(string $key, flavor $flavor): ?runtime_integer_constant
	{
		if ($flavor === flavor::php && $this->runtime_query !== null) {
			$encoding = match ($key) {
				'const:PHP_QUERY_RFC1738' => 1,
				'const:PHP_QUERY_RFC3986' => 2,
				default => null,
			};
			if ($encoding !== null) return new runtime_integer_constant($key, $encoding, Library_Query::MODULE);
		}
		if ($flavor === flavor::php && $key === 'const:PREG_OFFSET_CAPTURE'
			&& isset($this->runtime_regex['preg_replace_callback_offset_scalar'])) {
			return new runtime_integer_constant($key, 256, 'runtime-regex');
		}
		if ($flavor === flavor::php && $key === 'const:PREG_UNMATCHED_AS_NULL'
			&& isset($this->runtime_regex['preg_replace_callback_nullable_scalar'])) {
			return new runtime_integer_constant($key, 512, 'runtime-regex');
		}
		if ($flavor === flavor::php && isset($this->runtime_regex['preg_match_all'])) {
			$order = match ($key) {
				'const:PREG_PATTERN_ORDER' => 1,
				'const:PREG_SET_ORDER' => 2,
				default => null,
			};
			if ($order !== null) return new runtime_integer_constant($key, $order, 'runtime-regex');
		}
		if (isset($this->runtime_io['io_seek']) && ($flavor === flavor::php || $flavor === flavor::cpp || $this->general_api)) {
			$origin = match ($key) {
				'const:SEEK_SET' => 0,
				'const:SEEK_CUR' => 1,
				'const:SEEK_END' => 2,
				default => null,
			};
			if ($origin !== null) return new runtime_integer_constant($key, $origin, 'runtime-io');
		}
		if (isset($this->runtime_curl['curl_setopt']) && ($flavor === flavor::php || $this->general_api || $flavor === flavor::cpp)) {
			$value = match ($key) {
				'const:CURLOPT_URL' => 1,
				'const:CURLOPT_RETURNTRANSFER' => 2,
				'const:CURLOPT_HTTPHEADER' => isset($this->runtime_curl['curl_setopt'][0]->list_context) ? 3 : null,
				'const:CURLOPT_POST' => 4,
				'const:CURLOPT_POSTFIELDS' => 5,
				'const:CURLOPT_CUSTOMREQUEST' => 6,
				'const:CURLOPT_TIMEOUT' => 7,
				'const:CURLOPT_CONNECTTIMEOUT' => 8,
				'const:CURLOPT_FOLLOWLOCATION' => 9,
				'const:CURLOPT_USERAGENT' => 10,
				'const:CURLOPT_SSL_VERIFYPEER' => 11,
				'const:CURLOPT_SSL_VERIFYHOST' => 12,
				default => null,
			};
			if ($value !== null) return new runtime_integer_constant($key, $value, 'runtime-curl');
		}
		if (isset($this->runtime_curl['curl_getinfo']) && ($flavor === flavor::php || $this->general_api || $flavor === flavor::cpp)) {
			$value = match ($key) {
				'const:CURLINFO_RESPONSE_CODE', 'const:CURLINFO_HTTP_CODE' => 101,
				'const:CURLINFO_EFFECTIVE_URL' => 102,
				'const:CURLINFO_CONTENT_TYPE' => 103,
				'const:CURLINFO_TOTAL_TIME_MS' => 104,
				'const:CURLINFO_HEADER_SIZE' => 105,
				'const:CURLINFO_REQUEST_SIZE' => 106,
				'const:CURLINFO_REDIRECT_COUNT' => 107,
				default => null,
			};
			if ($value !== null) return new runtime_integer_constant($key, $value, 'runtime-curl');
		}
		if ($flavor === flavor::php && isset($this->runtime_regex['regex_split'])) {
			$flag = match ($key) {
				'const:PREG_SPLIT_NO_EMPTY' => 1,
				'const:PREG_SPLIT_DELIM_CAPTURE' => 2,
				'const:PREG_SPLIT_OFFSET_CAPTURE' => 4,
				default => null,
			};
			if ($flag !== null) return new runtime_integer_constant($key, $flag, 'runtime-regex');
		}
		if ($flavor === flavor::php && isset($this->runtime_fields['php:func:htmlspecialchars'])) {
			$flag = match ($key) {
				'const:ENT_NOQUOTES', 'const:ENT_HTML401' => 0,
				'const:ENT_COMPAT' => 2,
				'const:ENT_QUOTES' => 3,
				'const:ENT_IGNORE' => 4,
				'const:ENT_SUBSTITUTE' => 8,
				'const:ENT_XML1' => 16,
				'const:ENT_XHTML' => 32,
				'const:ENT_HTML5' => 48,
				'const:ENT_DISALLOWED' => 128,
				default => null,
			};
			if ($flag !== null) return new runtime_integer_constant($key, $flag, 'runtime-fields');
		}
		$constant = $flavor === flavor::php ? runtime_constants::integer($key) : null;
		if ($constant === null && ($this->general_api || $flavor === flavor::cpp)) $constant = runtime_constants::integer('general:' . $key);
		if ($constant === null || $this->allows($constant->required_module)) return $constant;
		return isset($this->partial_constants[$constant->required_module][$constant->symbol_key()]) ? $constant : null;
	}

	/** Compare immutable selections before sharing a retained syntax generation. */
	public function same_as(self $other): bool
	{
		// Unit-local grants and reconstructed archive fields can differ under the same module selection.
		return $this->interface_digest === $other->interface_digest
			&& $this->catalog_failures === $other->catalog_failures
			&& $this->sparse_cursor === $other->sparse_cursor
			&& $this->source_collection === $other->source_collection
			&& $this->layout_products === $other->layout_products
			&& $this->buffer_operations === $other->buffer_operations
			&& $this->byte_operations === $other->byte_operations
			&& $this->standard_collections === $other->standard_collections
			&& $this->private_collection_symbols === $other->private_collection_symbols
			&& $this->source_owned_callable_elements === $other->source_owned_callable_elements
			&& $this->explicit_collections === $other->explicit_collections
			&& (bool)$this->runtime_io_stdout === (bool)$other->runtime_io_stdout
			&& (bool)$this->runtime_io_stream_owner === (bool)$other->runtime_io_stream_owner
			&& $this->publishes_unix_endpoints() === $other->publishes_unix_endpoints()
			&& $this->native?->fingerprint === $other->native?->fingerprint
			&& $this->general_api === $other->general_api && $this->modules === $other->modules;
	}

	/** STATIC METHODS */
	/** Bind the admitted exact subjects at each published arity.
	 * @param array[] $bindings Each regex role pairs its function with verified exports by arity.
	 * @param string[] $roles Role names keyed by exact subject identity.
	 */
	private static function regex_subject_overloads(array $bindings, array $roles, ?type_definition $list_context = null): ?runtime_archive_collection_overloads
	{
		$variants = [];
		foreach ($roles as $subject => $role) {
			if (isset($bindings[$role])) $variants[$subject] = $bindings[$role][0];
		}
		return $variants === [] ? null : new runtime_archive_collection_overloads(
			[3=>$variants, 4=>$variants, 5=>$variants], 2, list_context: $list_context, named_binding: reset($variants));
	}

	private static function boxed_preg_output_role(string $name, type_definition $output): ?string
	{
		return $output === type_registry::resolve('mixed') && ($name === 'preg_match' || $name === 'preg_match_all')
			? $name . '_boxed' : null;
	}

	/** Accept only the scalar archive identity or a validated collection placeholder. */
	private static function regex_callback_role(type_definition $subject, string $identity, bool $table = false): ?string
	{
		$family = $subject === library_value::text->canonical() ? 'scalar'
			: ($subject instanceof library_collection ? (self::REGEX_CALLBACK_SUBJECTS[$subject->name] ?? null) : null);
		if ($family === null) return null;
		$prefix = Library_Regex_Callback::prefix($identity);
		$base = $table ? 'preg_replace_callback_array' : 'preg_replace_callback';
		return $prefix === '' && $family === 'scalar' ? $base : $base . '_' . $prefix . $family;
	}
}
