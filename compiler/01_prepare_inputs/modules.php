<?php

declare(strict_types=1);
namespace scpp\compiler;

/** General change state shared by compiler models; native uint8 intent. */
enum change_status: int {
	case none = 0;
	case added = 1;
	case removed = 2;
	case changed = 3;
}

/** Owns the selected graph; entry references a module owned by modules. */
final class compilation_session
{
	/** CONSTANTS */
	public const string REFLECTION_DISABLED = 'Generated reflection is disabled';

	public const array RUNTIME_COLLECTIONS = ['vector'=>'RuntimeVector', 'hash'=>'RuntimeHash'];

	/** PROPERTIES */
	/** @var module[] Native owning index. */
	public private(set) array $modules /** array<string,module> */;
	/** Required handle to the selected member of the owning module inventory. */
	public private(set) module $entry;
	/** Native namespace root selected for this application. Empty selects global emission. */
	public private(set) string $cpp_namespace;
	public private(set) bool $group_async_methods;
	/** Native shared-owning immutable type export selection for this application. */
	public private(set) type_availability $type_availability;
	public private(set) ?native_abi_package $native_abi;
	/** @var array<string,array{source_unit,native_abi_package,string}> */
	public private(set) array $source_services = [];
	/** @var array[]|null Installed physical roles shared across units of the SDK generation. */
	public private(set) ?array $primitives = null;
	/** @var array<string,string>|null Qualified resources of the isolated SDK. */
	public private(set) ?array $services = null;
	/** @var array<string,list<string>|null> Requirements of imported implementations by module. */
	public private(set) array $library_services = [];
	/** @var source_unit[] Non-owning grants by entry source key. */
	private array $runtime_bytes /** array<string,source_unit> */ = [];
	public private(set) ?source_unit $runtime_worker_lifetime = null;
	/** @var array<string,source_unit> */
	private array $runtime_buffers = [];
	private ?source_unit $runtime_sparse_cursor = null;
	/** @var array<string,string> Source roles belong only to the corresponding trusted unit. */
	private array $source_collections = [];
	/** Optional ordinary algorithms need catalogued failures alone. */
	private ?source_unit $field_functions = null;
	private ?source_unit $field_value_error = null;
	private ?source_unit $system_error_source = null;
	private ?source_unit $originless_errors = null;
	/** @var array<string,string> Module generations needed at link time, including private dependencies. */
	public private(set) array $library_providers = [];
	/** @var array<string,library_package> Verified direct and default archive packages by name. */
	private array $library_packages = [];
	/** A verified installed companion can contribute archives only when nominal decoding is emitted. */
	public private(set) ?library_package $implicit_json_structural = null;
	/** @var array<string,array{body:string,declarations:array<string,string>,digest:string}> */
	public private(set) array $optimization = [];
	/** @var array<string,array> Private fixed operations of the selected SDK archive. */
	public private(set) array $fixed_operations = [];
	public private(set) bool $runtime_2 = false;
	/** The installation-selected scheduler is only a dependency when a lowered unit requests it. */
	public private(set) ?string $cooperative_archive_pin = null;
	/** Archive verification waits until a lowered unit requests worker dispatch. */
	public private(set) ?string $worker_archive_pin = null;
	public private(set) ?string $runtime_collections_generation = null;
	public private(set) ?source_unit $runtime_weak_identity = null;
	public private(set) bool $weak_identity_active = false;
	public private(set) ?string $sparse_cursor_generation = null;
	public private(set) ?string $sparse_cursor_archive = null;
	public private(set) bool $independent_llvm = false;

	public private(set) ?string $sdk_generation = null;
	/** Unconfigured sessions use the archive reader's default value contract. */
	private string $value_abi = library_package::DEFAULT_VALUE_ABI;
	/**
	 * Previous frontend generation owns replaced/removed roots; unchanged roots may be shared.
	 * Native shared-owning; retains prior syntax generations.
	 */
	public ?compilation_session $previous = null;
	/** @var array<string,ast_file_node> Compiler-owned virtual companion sources. */
	public array $companions /** array<string,ast_file_node> */ = [];
	/** @var array<string,ast_file_node> Provider headers have independent invalidation from expression companions. */
	public array $library_headers = [];
	/** Published generator directory and its target at discovery time. */
	public ?string $generated_directory = null;
	public ?string $generated_target = null;
	/**
	 * Null until the entire frontend generation has completed successfully.
	 * Native shared-owning; live across frontend generations.
	 */
	public ?scope $scope = null;
	/** Sequential lifecycle; successful replacement retires the prior session. */
	public bool $is_current = true;
	/** Native shared-owning; shared by current and retained sessions. */
	public Dependency_Watches $dependency_watches;
	/** Native shared-owning; one pending-body set follows the current session lineage. */
	public preparation_work $preparation_work;
	/** @var list<source_unit> Removed records reference old ASTs; native owning records with shared-owning retained ASTs. */
	public array $removed_sources /** list<source_unit> */ = [];

	/** CONSTRUCTOR */
	/** @param module[] $modules */
	public function __construct(array $modules /** array<string,module> */, module $entry, string $cpp_namespace = 'App', bool $group_async_methods = false, bool $general_api = false, public private(set) bool $reflection = false)
	{
		if ($reflection) throw new \RuntimeException(self::REFLECTION_DISABLED);
		$this->dependency_watches = new Dependency_Watches();
		$this->preparation_work = new preparation_work();
		$this->modules = $modules;
		$this->type_availability = new type_availability(array_values(array_map(static fn(module $module): string => $module->name, $modules)), $general_api);
		$this->native_abi = native_abi_package::load($entry);
		$this->entry = $entry;
		$this->cpp_namespace = $cpp_namespace;
		$this->group_async_methods = $group_async_methods;
	}

	/** METHODS */
	/** Configure the verified library closure for preparation.
	 * @param array<string,library_function|library_generic> $imports
	 * @param array<string,string> $providers
	 * @param array<string,array> $records
	 * @param array<string,list<string>|null> $services
	 * @param array<string,ast_file_node> $nominal_headers
	 * @param array<string,library_package> $packages
	 */
	public function configure_library(?string $owner, array $imports, array $providers = [], array $records = [], array $services = [], array $nominal_headers = [], array $packages = []): void
	{
		$this->library_providers = $providers;
		$this->library_packages = $packages;
		$this->library_services = $services;
		$this->type_availability = $this->type_availability->with_library($owner, $imports, $records, $nominal_headers);
	}

	/** Preserve every transitive pin still required by an included archive.
	 * @param array<string,true> $omitted
	 * @return array<string,string>
	 */
	public function library_providers_without(array $omitted): array
	{
		if (!$omitted) return $this->library_providers;
		$providers = [];
		foreach (array_diff_key($this->library_packages, $omitted) as $package) $providers += $package->providers;
		ksort($providers);
		return $providers;
	}

	/** Keep reused source trees and installed signatures on the same nominal declaration generation. */
	public function reuse_nominal_interfaces(self $previous): void
	{
		if ($this->type_availability->nominal_headers !== [] && $this->type_availability->same_as($previous->type_availability)) {
			$this->type_availability = $previous->type_availability;
		}
	}

	/** @param array<string,array> $fixed Qualified provider operations by link symbol.
	 * @param array<string,array> $optimization Selected optimizer-visible bodies.
	 * @param array[]|null $primitives Installed physical primitive inventory.
	 * @param string[]|null $services Bootstrap resource paths by service key.
	 */
	public function bind_value_abi(string $fingerprint, array $optimization = [], array $fixed = [], ?string $generation = null, ?array $primitives = null, ?array $services = null): void
	{
		$this->primitives = $primitives;
		$this->services = $services;
		$this->sdk_generation = $generation;
		$this->fixed_operations = $fixed;
		$this->optimization = $optimization;
		$this->value_abi = $fingerprint;
	}

	/** Add only installed sources. Keep host grants attached to the original source objects. */
	public function attach_collections(bool $fields = false, bool $explicit = true): void
	{
		$name = 'r2_collections';
		if (!$this->runtime_2 || isset($this->modules[$name])) throw new \RuntimeException('Invalid runtime source package');
		$module = new module($name, dirname(__DIR__, 2) . '/runtime_2/collections');
		[$generation, $profile, $digests] = self::runtime_collection_inputs($explicit);
		$this->runtime_collections_generation = $generation;
		$this->type_availability->bind_source_collections($profile, $explicit);
		foreach ($digests as $family => $digest) {
			$unit = new source_unit($module, "$family.phs", flavor::php, true, $digest);
			if (isset($this->units()[$unit->key])) throw new \RuntimeException('Conflicting runtime source key');
			$module->sources[$unit->path] = $unit;
			$this->runtime_buffers[$unit->key] = $unit;
			$this->source_collections[$unit->key] = $family;
		}
		if ($this->type_availability->library === null && is_file($identity = $module->root . '/weak_identity.phs')) {
			$digest = hash_file('sha256', $identity);
			if ($digest === false) throw new \RuntimeException('Unreadable Runtime 2 weak key provider');
			$unit = new source_unit($module, 'weak_identity.phs', flavor::php, true, $digest);
			if (isset($this->units()[$unit->key])) throw new \RuntimeException('Conflicting runtime source key');
			$module->sources[$unit->path] = $this->runtime_weak_identity = $unit;
			$this->runtime_buffers[$unit->key] = $unit;
			$this->source_collections[$unit->key] = 'weak_identity';
			$this->sdk_generation = hash('sha256', $this->sdk_generation . ':weak-identity:' . $digest);
			$this->services[Runtime_Requirements::WEAK_IDENTITY] = 'private-source';
		}
		if ($fields) {
			$unit = new source_unit($module, 'fields.phs', flavor::php, true);
			if (isset($this->units()[$unit->key])) throw new \RuntimeException('Conflicting runtime source key');
			$module->sources[$unit->path] = $this->field_functions = $unit;
		}
		$this->entry->dependencies[$name] = $module;
		$this->modules[$name] = $module;
	}

	public function bind_implicit_json_structural(library_package $package): void
	{
		$this->type_availability->bind_runtime_json_structural($package);
		$this->implicit_json_structural = $package;
	}

	public function select_scalar_target(): void
	{
		$this->runtime_2 = true;
		$this->independent_llvm = true;
		$this->bind_value_abi(Llvm2_Target::abi(), generation: Llvm2_Target::identity(), services: Llvm2_Target::services());
	}

	/** The trusted publisher or an installed catalog package selects the file-stream diagnostic extension. */
	public function bind_io_stream(bool $standard, bool $unix = false): void
	{
		if (!$this->runtime_2 || !$this->type_availability->allows('runtime-io')
			|| isset($this->services[Runtime_Requirements::IO_STREAM])) {
			throw new \LogicException('Expected an unbound Runtime 2 file stream provider');
		}
		Llvm2_Target::io_stream_diagnostics();
		$this->services[Runtime_Requirements::IO_STREAM] = 'llvm';
		if ($standard) {
			Llvm2_Target::io_standard_streams();
			$this->services[Runtime_Requirements::IO_STDIO] = 'llvm';
		}
		if ($unix) {
			Llvm2_Target::io_unix_diagnostics();
			$this->services[Runtime_Requirements::IO_UNIX] = 'llvm';
		}
	}

	/** Gate only installed applications and pin the selection before preparing declarations. */
	public function bind_installed_cooperative_words(string $pin): void
	{
		if (!$this->runtime_2 || !async_task_binding::cooperative_words() || $this->type_availability->library !== null
			|| isset($this->services[Runtime_Requirements::COOPERATIVE_WORDS])) {
			throw new \LogicException('Expected an unbound cooperative Runtime 2 application');
		}
		$this->services[Runtime_Requirements::COOPERATIVE_WORDS] = 'private-archive';
		$this->cooperative_archive_pin = $pin;
		$this->sdk_generation = hash('sha256', $this->sdk_generation . ':cooperative-archive:' . $pin);
	}

	/** Bind the installed worker capability before preparing worker declarations. */
	public function bind_installed_workers(string $pin): void
	{
		$this->type_availability->bind_runtime_worker_batch();
		$this->worker_archive_pin = $pin;
		$this->sdk_generation = hash('sha256', $this->sdk_generation . ':worker-archive:' . $pin);
	}

	/** Enable the separately linked word-frame runner without publishing an application service. */
	public function qualify_cooperative_words(): void
	{
		if (!$this->runtime_2 || !async_task_binding::cooperative_words() || $this->type_availability->library !== null) {
			throw new \RuntimeException('Expected an application and the cooperative-word-v1 catalog');
		}
		if (isset($this->services[Runtime_Requirements::COOPERATIVE_WORDS])) return;
		$this->services[Runtime_Requirements::COOPERATIVE_WORDS] = 'qualification';
		$this->sdk_generation = hash('sha256', $this->sdk_generation . ':cooperative-word-v1');
	}

	/** @param array<string,array> $operations Verified prebuilt support for IR consumers. */
	public function select_independent_llvm(array $operations): void
	{
		if (!$operations) throw new \RuntimeException('SDK lacks independent LLVM support');
		$this->fixed_operations += $operations;
		$this->independent_llvm = true;
	}

	public function value_abi(): string
	{
		return $this->value_abi;
	}

	/** Fingerprint the installed services and source-local grants for generation reuse. */
	public function binding_digest(): string
	{
		$api = $this->type_availability->interface_digest;
		return $this->value_abi . $this->sdk_generation . $api . $this->native_abi?->fingerprint
			. ($this->field_functions ? "\0runtime-fields:" . $this->field_functions->key : '')
			. ($this->originless_errors ? "\0originless-errors:" . $this->originless_errors->key : '')
			. ($this->field_value_error ? "\0runtime-field-value-error:" . $this->field_value_error->key : '')
			. ($this->runtime_worker_lifetime ? "\0runtime-worker-lifetime:" . $this->runtime_worker_lifetime->key : '')
			. ($this->runtime_sparse_cursor ? "\0runtime-sparse-cursor:" . $this->runtime_sparse_cursor->key : '')
			. implode('', array_map(static fn(source_unit $unit): string => "\0runtime-buffer:" . $unit->key, $this->runtime_buffers))
			. implode('', array_map(static fn(source_unit $unit): string => "\0runtime-bytes:" . $unit->key, $this->runtime_bytes));
	}

	/** Reserve the private nullable pool owner in the trusted worker archive. */
	public function authorize_worker_lifetime(source_unit $unit): void
	{
		if (!$this->runtime_2 || $this->entry->name !== 'runtime-worker-probe' || $this->runtime_worker_lifetime !== null
			|| ($this->entry->sources['pool_lifetime.phs'] ?? null) !== $unit) {
			throw new \LogicException('Expected an unbound worker lifetime source');
		}
		$this->runtime_worker_lifetime = $unit;
	}

	/** Trusted publishers grant field diagnostics to the algorithm unit. */
	public function authorize_field_failures(source_unit $unit): void
	{
		$allowed = match ($this->type_availability->library) {
			'runtime-fields' => in_array($unit->path, ['fields.phs', 'csv_format.phs'], true),
			'runtime-io' => $unit->path === 'csv_format.phs',
			default => false,
		};
		if (!$this->runtime_2 || $this->field_functions !== null || $unit->module !== $this->entry || !$allowed) {
			throw new \LogicException('Expected an unbound Runtime 2 fields algorithm unit');
		}
		$this->field_functions = $unit;
	}

	/** Preserve an existing host error boundary when its implementation moves to SDK source. */
	public function authorize_originless_errors(source_unit $unit): void
	{
		if (!$this->runtime_2 || !$this->type_availability->library || $this->originless_errors !== null
			|| ($this->entry->sources[$unit->path] ?? null) !== $unit) {
			throw new \LogicException('Expected an unbound SDK error provider unit');
		}
		$this->originless_errors = $unit;
	}

	/** Grant the native field value errors only to the installed fields role source. */
	public function authorize_field_value_error(source_unit $unit): void
	{
		if (!$this->runtime_2 || $this->type_availability->library !== 'runtime-fields' || $this->field_value_error !== null
			|| ($this->entry->sources['roles.phs'] ?? null) !== $unit) {
			throw new \LogicException('Expected an unbound Runtime 2 fields role unit');
		}
		$this->field_value_error = $unit;
	}

	/** Host-only authorization, with no source or module manifest switch. */
	public function authorize_byte_operations(source_unit $unit): void
	{
		if ($unit->module !== $this->entry) throw new \LogicException('Expected runtime entry unit');
		$this->runtime_bytes[$unit->key] = $unit;
		ksort($this->runtime_bytes);
	}

	/** Only the host can grant private suffix construction to a runtime unit. */
	public function authorize_buffer_operations(source_unit $unit): void
	{
		if ($unit->module !== $this->entry) throw new \LogicException('Expected runtime entry unit');
		$this->runtime_buffers[$unit->key] = $unit;
		ksort($this->runtime_buffers);
	}

	/** Qualification hosts grant this traversal protocol to one trusted provider unit. */
	public function authorize_sparse_cursor(source_unit $unit): void
	{
		if (!$this->runtime_2 || $this->runtime_sparse_cursor !== null
			|| ($this->runtime_buffers[$unit->key] ?? null) !== $unit) {
			throw new \LogicException('Expected an authorized sparse provider input');
		}
		$this->runtime_sparse_cursor = $unit;
	}

	/** One SDK declaration defines the shared error prefix for both producers and consumers. */
	public function attach_system_error(): void
	{
		$name = 'r2_system_error';
		$root = dirname(__DIR__, 2) . '/runtime_2/platform';
		$path = "$root/system_error.phs";
		$digest = Sdk_Target::descriptor()['system_error_source'] ?? null;
		if (!$this->runtime_2 || isset($this->modules[$name]) || !is_string($digest) || is_link($root)
			|| is_link($path) || !is_file($path) || hash_file('sha256', $path) !== $digest) {
			throw new \RuntimeException('Incompatible SDK system error declaration');
		}
		$module = new module($name, $root);
		$unit = new source_unit($module, 'system_error.phs', flavor::php, true, $digest);
		$module->sources[$unit->path] = $this->system_error_source = $unit;
		$this->entry->dependencies[$name] = $this->modules[$name] = $module;
		$this->sdk_generation = hash('sha256', $this->sdk_generation . ':system-error:' . $digest);
	}

	/** Grant only the exact, digest-checked SDK unit its private native declarations. */
	public function attach_source_services(): void
	{
		$root = dirname(__DIR__, 2) . '/runtime_2';
		foreach (Sdk_Target::descriptor()['source_services'] ?? [] as $name => $row) {
			$module = $this->modules[$name] ?? null;
			if (!$module || $module === $this->entry) continue;
			$directory = $row['directory'] ?? '';
			$stem = $row['stem'] ?? '';
			if (!$this->runtime_2 || $this->type_availability->library !== null || $module->sources || $module->dependencies || $module->artifacts
				|| !is_string($directory) || !preg_match('/^[a-z][a-z0-9_]*$/D', $directory)
				|| !is_string($stem) || !preg_match('/^[a-z][a-z0-9_]*$/D', $stem)
				|| $name !== "runtime-$directory" || $module->manifest !== realpath("$root/$directory.module.json")
				|| $module->root !== realpath($root) || is_link("$root/$directory")) {
				throw new \RuntimeException('Expected an installed SDK source module');
			}
			$base = "$root/$directory/$stem";
			foreach (['json', 'h', 'phs', 'a'] as $ext) {
				$file = "$base.$ext";
				if (!is_file($file) || is_link($file) || hash_file('sha256', $file) !== ($row['files']["$stem.$ext"] ?? null)) {
					throw new \RuntimeException("Incompatible SDK source service $name.$ext");
				}
			}
			$unit = new source_unit($module, "$directory/$stem.phs", flavor::php, true, $row['files']["$stem.phs"]);
			$package = native_abi_package::scalar_services("$base.json", "$base.h", "$directory/$stem.phs");
			$module->sources[$unit->path] = $unit;
			$this->source_services[$unit->key] = [$unit, $package, "$base.a"];
			$this->entry->dependencies[$name] = $module;
			$this->sdk_generation = hash('sha256', $this->sdk_generation . $package->fingerprint . $unit->content_digest);
		}
	}

	/** Attach only the selected source object and its verified physical service to an application. */
	public function attach_sparse_cursor(string $pin, string $digest): void
	{
		$name = Llvm2_Sparse_Provider::MODULE;
		$module = $this->modules[$name] ?? null;
		if (!$this->runtime_2 || $this->type_availability->library !== null || !$module || $module->sources
			|| $module->dependencies || $module->artifacts || $this->sparse_cursor_generation !== null
			|| isset($this->services[Llvm2_Sparse_Provider::SERVICE])) {
			throw new \RuntimeException('Expected an application and the installed Runtime 2 sparse cursor provider');
		}
		$unit = new source_unit($module, "$pin/table.phs", flavor::php, true, $digest);
		$module->sources[$unit->path] = $unit;
		$this->runtime_buffers[$unit->key] = $unit;
		$this->authorize_sparse_cursor($unit);
		$this->entry->dependencies[$name] = $module;
		$this->sparse_cursor_generation = $pin;
		$this->services[Llvm2_Sparse_Provider::SERVICE] = 'private-source';
		$this->sdk_generation = hash('sha256', $this->sdk_generation . ':sparse-cursor:' . $pin);
	}

	/** Install the verified archive's layout and storage authority before preparation. */
	public function attach_sparse_archive(library_package $package): void
	{
		$name = Llvm2_Sparse_Provider::MODULE;
		$module = $this->modules[$name] ?? null;
		$archive = $package->sparse_cursor;
		$pin = $package->providers[$name] ?? null;
		if (!$this->runtime_2 || $this->type_availability->library !== null || !$module || $module->sources
			|| $module->dependencies || $archive === null || $module->artifacts !== [$archive] || $pin === null
			|| $this->sparse_cursor_generation !== null || !isset($this->type_availability->records[Llvm2_Sparse_Provider::RECORD])) {
			throw new \RuntimeException('Expected an application and the installed Runtime 2 sparse cursor archive');
		}
		$this->entry->dependencies[$name] = $module;
		$this->sparse_cursor_generation = $pin;
		$this->sparse_cursor_archive = $archive;
		$this->services[Llvm2_Sparse_Provider::SERVICE] = $archive;
		$this->sdk_generation = hash('sha256', $this->sdk_generation . ':sparse-cursor-archive:' . $pin);
	}

	/** The hosted publisher alone can export the qualified sparse record. */
	public function publishes_sparse_cursor(string $record): bool
	{
		return $this->runtime_2 && $this->type_availability->library === Llvm2_Sparse_Provider::MODULE
			&& $this->runtime_sparse_cursor?->module === $this->entry && $record === Llvm2_Sparse_Provider::RECORD;
	}

	/** Only the publisher can bind an offline-qualified private provider to its own sources. */
	public function authorize_native_operations(native_abi_package $package): void
	{
		if ($this->native_abi || !$this->type_availability->library) throw new \LogicException('Expected a fresh library publisher');
		$this->native_abi = $package;
	}

	/** Limit private services to the installed source object authorized by this session. */
	public function availability_for(source_unit $unit): type_availability
	{
		$types = $this->type_availability;
		$service = $this->source_services[$unit->key] ?? null;
		if ($service && $service[0] === $unit && $service[1]->allows($unit)) return $types->with_buffer_operations(true)->with_native($service[1]);
		if ($unit === $this->system_error_source) return $types->with_error_message_parameter();
		if ($unit === $this->originless_errors) $types = $types->with_originless_errors();
		if ($unit === $this->field_functions) $types = $types->with_catalog_failures();
		if ($unit === $this->field_value_error) $types = $types->with_field_value_error();
		if (($this->runtime_buffers[$unit->key] ?? null) === $unit) $types = $types->with_buffer_operations($this->runtime_2, $this->source_collections[$unit->key] ?? null);
		if ($unit === $this->runtime_sparse_cursor) $types = $types->with_sparse_cursor();
		if (($this->runtime_bytes[$unit->key] ?? null) === $unit) $types = $types->with_byte_operations();
		if ($this->native_abi && $unit->module === $this->entry && $this->native_abi->allows($unit)) return $types->with_native($this->native_abi);
		return $types;
	}

	/** Source keys retain the existing single-module bundle spelling. */
	public function source_key(source_unit $source): string
	{
		return $source->key;
	}

	public function entry_key(): string
	{
		if ($this->type_availability->library !== null) return $this->entry->sources[array_key_first($this->entry->sources)]->key;
		return $this->source_key($this->entry->entry ?? throw new \LogicException('Session requires an entry source'));
	}

	/**
	 * References only: module membership remains the source-unit owner.
	 *
	 * @return array<string,source_unit>
	 */
	public function units(): array /** array<string,source_unit> */
	{
		$result = [];
		foreach ($this->modules as $module) {
			foreach ($module->sources as $source) {
				$result[$this->source_key($source)] = $source;
			}
		}
		return $result;
	}

	/** Source units handled by the Simple C++ frontend. @return array<string,source_unit> */
	public function frontend_units(): array /** array<string,source_unit> */
	{
		return array_filter($this->units(), static fn(source_unit $unit): bool => $unit->module->type === 'default');
	}

	/**
	 * A complete frontend inventory is required before global publication.
	 *
	 * Return: non-owning references.
	 *
	 * @return array<string,ast_file_node>
	 */
	public function files(): array /** array<string,ast_file_node> */
	{
		$result = [];
		foreach ($this->frontend_units() as $key => $source) {
			$result[$key] = $source->ast ?? throw new \LogicException('Incomplete source frontend: ' . $key);
		}
		return $result + $this->library_headers + $this->companions;
	}

	/** Publish the preparation state of the installed opaque provider, independently of its input identity. */
	public function select_weak_identity(bool $active): void
	{
		$this->weak_identity_active = $active;
	}

	/** @return array<string,ast_file_node> Source units in the current prepared closure. */
	public function prepared_files(): array
	{
		$files = $this->files();
		if ($this->runtime_weak_identity !== null && !$this->weak_identity_active) {
			unset($files[$this->runtime_weak_identity->key]);
		}
		return $files;
	}

	/** STATIC METHODS */
	/** @return array<string,mixed> Exact declaration and operation policy of this compiler installation. */
	private static function runtime_collection_profile(bool $explicit): array
	{
		return [
			'bindings'=>self::RUNTIME_COLLECTIONS,
			'caller_vector_segment'=>in_array('caller-vector-segment', Llvm2_Target::facts()['services'], true),
			'fill_factories'=>['vector_filled'=>'vector'],
			'requirements'=>['vector'=>[
				'element_access'=>true, 'writable_iteration'=>true, 'owned_callable_element'=>true,
				'projection'=>['values'=>'items', 'position'=>'index', 'fresh_append'=>true, 'presence'=>'has', 'observe'=>['has', 'capacity']],
				'operations'=>[
					'compact'=>['void', 'int'], 'capacity'=>['int'], 'has'=>['bool', 'int'],
					'reserve'=>['void', 'int'], 'clear'=>['void'], 'resize'=>['void', 'int', 0], 'remove'=>['bool', 'int'],
				],
			], 'hash'=>[
				'element_access'=>true, 'writable_iteration'=>true, 'owned_callable_element'=>true,
				'projection'=>[
					'values'=>'values', 'keys'=>'keys', 'direct_coalesce'=>true, 'copied_lookup_payloads'=>['string'],
					'ordinal'=>'runtime_hash_next_index', 'position'=>'position', 'observe'=>['position', 'live_has', 'live_count', 'cache_position', 'cache_limit', 'cache_ordinal', 'cache_next'],
				],
				'operations'=>[
					'reserve'=>['void', 'int'], 'remove'=>['bool', 1], 'clear'=>['void'],
				] + ($explicit ? ['position'=>['int', 1], 'insert_initial'=>['void', 1, 0]] : ['has'=>['bool', 1]]),
			]],
		];
	}

	/** Pin the selected sources and policy before loading consumer imports. */
	public static function runtime_collections_generation(bool $explicit): string
	{
		return self::runtime_collection_inputs($explicit)[0];
	}

	/** @return array{string,array<string,mixed>,array<string,string>} Generation, grants and source digests from one selection. */
	private static function runtime_collection_inputs(bool $explicit): array
	{
		$source = dirname(__DIR__, 2) . '/runtime_2/collections';
		$files = [];
		foreach (array_keys(self::RUNTIME_COLLECTIONS) as $family) {
			$file = "$source/$family.phs";
			$files[$family] = @hash_file('sha256', $file)
				?: throw new \RuntimeException("Missing Runtime 2 collections provider: $family");
		}
		$profile = self::runtime_collection_profile($explicit);
		$generation = hash('sha256', json_encode([Llvm2_Target::abi(), $explicit, $profile, $files], JSON_THROW_ON_ERROR));
		return [$generation, $profile, $files];
	}
}

/** Common source/runtime module owner; e.g. app depends on core through a non-owning link. */
final class module
{
	/** PROPERTIES */
	public ?Expression_Providers $expressions = null;
	public private(set) string $name;
	public private(set) string $root;
	/** @var string[] Manually built link inputs, unchecked. */
	public private(set) array $artifacts /** list<string> */;
	/** Canonical configuration input; null for explicit in-memory inventories. */
	public private(set) ?string $manifest;
	/** default: compiler source; c++: native translation units. */
	public private(set) string $type;
	/** @var module[] Native non-owning references. */
	public array $dependencies /** array<string,module> */ = [];
	/** @var array<string,source_unit> Native owning index. */
	public array $sources /** array<string,source_unit> */ = [];
	/** Select the current source at this relative path; absent for libraries. */
	public ?string $entry_path = null;

	public ?source_unit $entry {
		get => $this->entry_source();
	}

	/** CONSTRUCTOR */
	/** @param string[] $artifacts */
	public function __construct(string $name, string $root, string $type = 'default', ?string $manifest = null,
		array $artifacts /** list<string> */ = [])
	{
		$this->name = $name;
		$this->root = $root;
		$this->type = $type;
		$this->manifest = $manifest;
		$this->artifacts = $artifacts;
	}

	/** METHODS */
	public function entry_source(): ?source_unit
	{
		$path = $this->entry_path;
		return $path === null ? null : ($this->sources[$path] ?? null);
	}
}

/** Stable module-relative identity, e.g. app/main.cpp; the AST owns its tokens and source snapshot. */
final class source_unit
{
	/** Non-owning module backlink. @var \WeakReference<module> */
	private \WeakReference $owner;
	public ?module $module {
		get => $this->owner->get();
	}
	/** Published logical key and disk path remain valid after the module expires. */
	public private(set) string $key;
	public private(set) string $disk_path;
	public private(set) string $path;
	public private(set) flavor $flavor;
	public change_status $status = change_status::none;
	/** Filesystem timestamp in seconds. */
	public int $mtime /** int64 */ = 0;
	/** File size in bytes. */
	public int $size /** uint64 */ = 0;
	/**
	 * Retained frontend root; unchanged generations share this reference. Null before
	 * collection/native inputs.
	 * Native shared-owning; unchanged roots survive across generations.
	 */
	public ?ast_file_node $ast = null;

	/** @param ?string $content_digest The host's pin for an installed source. */
	public function __construct(module $module, string $path, flavor $flavor, bool $qualified = false,
		public private(set) ?string $content_digest = null, ?string $physical_path = null)
	{
		$this->owner = \WeakReference::create($module);
		$this->key = $qualified ? $module->name . '/' . $path : $path;
		$this->disk_path = $module->root . '/' . ($physical_path ?? $path);
		$this->path = $path;
		$this->flavor = $flavor;
	}
}
