<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../host/path.php';

/** Manifest and submodule aliases queued during graph activation. */
final class module_activation_request
{
	public private(set) string $manifest_path;
	/** @var string[] */
	public private(set) array $requested_modules /** list<string> */;

	/** @param string[] $requested_modules */
	public function __construct(string $manifest_path, array $requested_modules /** list<string> */)
	{
		$this->manifest_path = $manifest_path;
		$this->requested_modules = $requested_modules;
	}
}

/** Validated graph fields shared by repeated activations of the same manifest. */
final class module_manifest
{
	public private(set) string $name;
	/** @var string[] */
	public private(set) array $defaults /** list<string> */;
	/** @var string[] */
	public private(set) array $modules /** array<string,string> */;

	/** Decoded dependency options are consumed once, in graph order, to preserve diagnostic precedence. */
	public mixed $pending_dependencies;

	/**
	 * @param string[] $defaults
	 * @param string[] $modules
	 */
	public function __construct(string $name,
		array $defaults /** list<string> */,
		array $modules /** array<string,string> */, mixed $pending_dependencies)
	{
		$this->name = $name;
		$this->defaults = $defaults;
		$this->modules = $modules;
		$this->pending_dependencies = $pending_dependencies;
	}
}

/** Loads module.json graphs, e.g. dependencies.runtime.modules=["json"], before any source frontend runs. */
final class Module_Loader
{
	/** PROPERTIES */
	/** @var module_manifest[] Canonical manifest path -> validated activation data. */
	private array $documents /** array<string,module_manifest> */ = [];
	/** @var string[] Unique module name -> canonical manifest. */
	private array $paths /** array<string,string> */ = [];
	/** @var module_definition[] */
	private array $definitions /** array<string,module_definition> */ = [];
	private ?string $runtime;
	private string $entry_manifest;
	/** @var array<string,library_package> */
	private array $packages = [];
	/** @var bool[] */
	private array $dependency_roots /** array<string,bool> */ = [];
	private ?string $output_directory = null;
	/** Aliases the entry directly requested from the trusted Runtime 2 catalog. @var list<string> */
	private array $runtime_requested = [];
	private bool $runtime_fields_selected = false;
	private bool $runtime_form_selected = false;
	private bool $runtime_query_selected = false;
	private bool $runtime_workers_selected = false;

	/** CONSTRUCTOR */
	/** @param array<string,mixed> $standard_collections */
	public function __construct(?string $runtime = null, private ?\Closure $source_library = null, private ?string $value_abi = null,
		private array $standard_collections = [], private bool $implicit_runtime = true, private ?string $runtime_collections_generation = null,
		private bool $installed_runtime_defaults = false, private bool $installed_library_fields = false, private ?string $generator_facts = null)
	{
		// An explicit module request may use the target's catalog even without automatic activation.
		$this->runtime = $runtime ?? ($implicit_runtime ? dirname(__DIR__, 2) . '/runtime' : null);
	}

	/** METHODS */
	/** Each invocation reloads configuration and discovery; generated inventories are never input caches. */
	public function load(string $path, ?string $output_directory = null): compilation_session
	{
		$resolved = $output_directory === null ? false : realpath($output_directory);
		$this->output_directory = $resolved === false ? null : $resolved;
		$this->packages = [];
		$this->documents = [];
		$this->paths = [];
		$this->definitions = [];
		$manifest = $this->manifest_path($path);
		$this->entry_manifest = $manifest;
		$this->dependency_roots = [];
		$this->runtime_requested = [];
		$this->runtime_fields_selected = $this->runtime_form_selected = false;
		$this->runtime_workers_selected = $this->runtime_query_selected = false;
		$app = $this->document($manifest);
		$entry = $this->register($manifest, $app);
		$library = ($app['kind'] ?? '') === 'library';
		if ($library && isset($app['entry'])) throw new \RuntimeException('A library has no executable entry');
		$runtime = $library || !$this->implicit_runtime ? null : $this->manifest_path($this->runtime);
		if ($this->installed_runtime_defaults && (!$library || $this->installed_library_fields)
			&& $this->runtime !== null && is_file($this->runtime . '/module.json')) {
			$catalog = $this->manifest_path($this->runtime);
			$document = $this->document($catalog);
			$defaults = $this->strings($document['defaults'] ?? [], 'defaults');
			$this->runtime_fields_selected = (!$library || $entry !== 'runtime-fields') && in_array('fields', $defaults, true);
			$this->runtime_workers_selected = !$library && in_array('worker-probe', $defaults, true);
			$this->runtime_form_selected = $entry !== 'runtime-form' && in_array('form', $defaults, true);
			$this->runtime_query_selected = $entry !== Library_Query::MODULE && in_array('query', $defaults, true);
			if ($this->runtime_fields_selected || $this->runtime_form_selected
				|| $this->runtime_query_selected || $this->runtime_workers_selected) {
				if ($this->register($catalog, $document) !== 'runtime') {
					throw new \RuntimeException('Built-in runtime manifest must be named runtime');
				}
				if (!$library) {
					$runtime = $catalog;
				} else {
					// Source libraries inherit Core text collection operations from the selected SDK.
					foreach (['fields'=>$this->runtime_fields_selected, 'form'=>$this->runtime_form_selected,
						'query'=>$this->runtime_query_selected] as $alias => $selected) {
						if (!$selected) continue;
						if (($this->documents[$catalog]->modules[$alias] ?? null) !== $alias) {
							throw new \RuntimeException("Expected an installed Runtime 2 $alias archive");
						}
						$this->read($this->manifest_path(dirname($catalog) . '/' . $alias));
					}
				}
			}
		}
		if ($runtime !== null && $this->read($runtime) !== 'runtime') {
			throw new \RuntimeException('Built-in runtime manifest must be named runtime');
		}
		$this->activate($manifest, $runtime);
		$explicit = in_array('collections', $this->definitions[$entry]->dependencies, true);
		if ($this->standard_collections) {
			if (!isset($this->definitions['collections'])) {
				$this->read($this->manifest_path($this->runtime . '/collections'));
			}
			$pin = $this->standard_collections['publication'];
			if (($this->packages['collections']->providers['collections'] ?? null) !== $pin) {
				throw new \RuntimeException('Conflicting standard collections provider');
			}
			if (!$explicit) $this->definitions[$entry]->dependencies[] = 'collections';
			if (isset($this->standard_collections['fields'])) {
				if (!isset($this->definitions['runtime-fields'])) $this->read($this->manifest_path($this->runtime . '/runtime-fields'));
				if (($this->packages['runtime-fields']->providers['runtime-fields'] ?? null) !== $this->standard_collections['fields']) {
					throw new \RuntimeException('Conflicting SDK fields provider');
				}
				if (!in_array('runtime-fields', $this->definitions[$entry]->dependencies, true)) $this->definitions[$entry]->dependencies[] = 'runtime-fields';
			}
		}
		if ($runtime !== null) $this->definitions[$entry]->dependencies[] = 'runtime';
		foreach ($this->definitions as $name => $input) {
			if ($name !== $entry) {
				$this->dependency_roots[$input->root] = true;
			}
		}
		$definition = $this->definitions[$entry];
		$generated = [];
		$published_target = null;
		if (array_key_exists('generator', $app)) {
			require_once __DIR__ . '/source_generator.php';
			$config = $app['generator'];
			$installed_selector = $library && str_starts_with($this->value_abi ?? '', 'runtime_2-');
			if ($installed_selector && $config instanceof \stdClass && ($config->executable ?? null) === 'scpp.selector') {
				$this->verify_selector_generator($app, $config);
			}
			$generated = Source_Generator::run($definition->root, $config, $published_target,
				$library ? fn(): string => $this->generator_sdk($entry) : null, $installed_selector);
		}
		$definition->sources = array_key_exists('sources', $app)
			? $this->configured_sources($app['sources'], $definition->type)
			: $this->sources($this->discover($definition->root, $definition->type), $definition->type);
		foreach ($generated as $file => $digest) {
			$flavor = $this->source_flavor($file, $definition->type);
			if ($flavor === null) continue;
			$definition->sources[$file] ??= $flavor;
			$definition->generated_paths[$file] = Generator_Publication::source($file, $published_target);
			if ($library) $definition->source_digests[$file] = $digest;
		}
		ksort($definition->sources, \SORT_STRING);
		if ($library) {
			if (!$definition->sources) throw new \RuntimeException('Empty library source inventory');
		}
		elseif (!isset($definition->entry))
		{
			$matches = array_filter(array_keys($definition->sources),
				static fn(string $source): bool => (dirname($source) === '.') &&
				(pathinfo($source, \PATHINFO_FILENAME) === 'main'));
			if (count($matches) !== 1) {
				throw new \RuntimeException('Entry requires exactly one root-level main source: ' . $entry);
			}
			$definition->entry = array_values($matches)[0];
		}
		$root = array_key_exists('cpp_namespace', $app) ? $app['cpp_namespace'] : 'App';
		$mode = array_key_exists('async_task_methods', $app) ? $app['async_task_methods'] : 'inline';
		if (!in_array($mode, ['inline', 'grouped'], true)) throw new \RuntimeException('async_task_methods must be inline or grouped');
		$general_api = array_key_exists('general_api', $app) ? $app['general_api'] : false;
		if (!is_bool($general_api)) throw new \RuntimeException('general_api must be a boolean');
		$reflection = array_key_exists('reflection', $app) ? $app['reflection'] : false;
		if (!is_bool($reflection)) throw new \RuntimeException('reflection must be a boolean');
		$session = Program_Loader::modules($this->definitions, $entry, true, array_keys($this->definitions),
			$this->cpp_namespace($root), $mode === 'grouped', $general_api, $reflection, $library);
		if (str_starts_with($this->value_abi ?? '', 'runtime_2-') && in_array(Llvm2_Sparse_Provider::ALIAS, $this->runtime_requested, true)
			&& ($this->packages[Llvm2_Sparse_Provider::MODULE]->sparse_cursor ?? null) !== null) {
			$name = Llvm2_Sparse_Provider::MODULE;
			$session->entry->dependencies[$name] = $session->modules[$name];
		}
		if ($library || $this->packages) {
			$imports = $records = $nominal_headers = [];
			$collection_bindings = $this->runtime_collections_generation !== null ? compilation_session::RUNTIME_COLLECTIONS : ($this->standard_collections['bindings'] ?? []);
			foreach ($session->entry->dependencies as $name => $dependency) {
				// The trusted structural selector consumes the staging exports directly.
				if ($name === 'runtime-json-structural' && isset($this->packages[$name]->records[Library_Inline_Record::JSON_STAGE])) continue;
				foreach ($this->packages[$name]->records ?? [] as $key => $row) {
					if (isset($records[$key])) throw new \RuntimeException("Conflicting library record: $key");
					$records[$key] = [$name, $row];
					if (isset($this->packages[$name]->nominal_headers[$key])) $nominal_headers[$key] = $this->packages[$name]->nominal_headers[$key];
				}
				if (in_array($name, ['runtime-json-document', 'runtime-json-reader'], true)) continue;
				foreach ($this->packages[$name]->exports ?? [] as $key => $function) {
					if (isset($imports[$key]) || $session->type_availability->runtime_function($key, flavor::php)) throw new \RuntimeException("Conflicting library export: $key");
					if ($function instanceof library_function && !$function->supports_collections($collection_bindings)) {
						throw new \RuntimeException("Unavailable standard collections provider for $key");
					}
					$imports[$key] = $function;
				}
			}
			// Flattening archives must never let link order select between incompatible providers.
			$providers = [];
			foreach ($this->packages as $package) foreach ($package->providers as $owner => $generation) {
				if ($owner === $entry || (isset($providers[$owner]) && $providers[$owner] !== $generation)) {
					throw new \RuntimeException("Conflicting library generation: $owner");
				}
				$providers[$owner] = $generation;
			}
			ksort($providers);
			$session->configure_library($library ? $entry : null, $imports, $providers, $records,
				array_map(static fn(library_package $package) => $package->services, $this->packages), $nominal_headers, $this->packages);
			if ($this->standard_collections) $session->type_availability->bind_standard_collections($this->standard_collections, $explicit);
		}
		if (isset($app['generator'])) {
			$session->generated_directory = $definition->root . '/' . $app['generator']->output_dir;
			$session->generated_target = $published_target;
		}
		if (array_key_exists('expression_providers', $app)) {
			$session->entry->expressions = new Expression_Providers($app['expression_providers'], $session->entry);
		}
		if (!$library) $this->write_inventory($session);
		return $session;
	}

	/** Pin the selected dependency metadata alongside the installed compiler's files. */
	private function generator_sdk(string $entry): string
	{
		$selected = [];
		foreach ($this->paths as $name => $manifest) {
			if ($name === $entry) continue;
			$selected[$name] = [Project_Changes::digest($manifest)];
			if (($pin = $this->packages[$name]->providers[$name] ?? null) !== null) {
				$selected[$name][] = $pin;
				// Source dependencies have already built and verified their package separately.
				if ($this->packages[$name]->artifacts) {
					$receipt = dirname($this->packages[$name]->artifacts[0]) . '/interface.json';
					if (Project_Changes::digest($receipt) !== $pin) throw new \RuntimeException("Generator library dependency changed: $name");
				}
			}
		}
		ksort($selected, \SORT_STRING);
		return Source_Generator::sdk_identity($selected, $this->generator_facts, $this->value_abi, $this->runtime_collections_generation);
	}

	/** An explicit JSON null selects global emission. Reserve C++ keywords, implementation and runtime names. */
	private function cpp_namespace(mixed $value): string
	{
		if ($value === null) {
			return '';
		}
		if (!is_string($value)) {
			throw new \RuntimeException('cpp_namespace must be a C++ namespace path or null');
		}
		foreach (explode('::', $value) as $part) {
			if (!Cpp_Identifier::portable($part) || in_array($part, ['std', 'scpp', 'main'], true)) {
				throw new \RuntimeException('Invalid cpp_namespace component: ' . $part);
			}
		}
		return $value;
	}

	/** Resolve a folder or explicit JSON manifest; canonical paths deduplicate repeated activation. */
	private function manifest_path(string $path): string
	{
		if (is_dir($path)) {
			$path = rtrim($path, '/') . '/module.json';
		}
		$resolved = realpath($path);
		if (($resolved === false) || (!is_file($resolved))) {
			throw new \RuntimeException('Missing module manifest: ' . $path);
		}
		return $resolved;
	}

	/**
	 * Validate object boundaries strictly so misspelled configuration never silently changes discovery.
	 *
	 * @param string[] $allowed
	 * @return mixed[]
	 */
	private function fields(mixed $value, array $allowed /** list<string> */, string $where): array /** array<string,mixed> */
	{
		if (!$value instanceof \stdClass) {
			throw new \RuntimeException('Expected an object: ' . $where);
		}
		$fields = get_object_vars($value);
		foreach ($fields as $key => $_) {
			if (!in_array($key, $allowed, true)) {
				throw new \RuntimeException('Unsupported field ' . $key . ' in ' . $where);
			}
		}
		return $fields;
	}

	/**
	 * Lists contain only nonempty names or paths; options/config are deliberately unsupported.
	 *
	 * @return string[]
	 */
	private function strings(mixed $value, string $where): array /** list<string> */
	{
		if ((!is_array($value)) || (!array_is_list($value))) {
			throw new \RuntimeException('Expected a string list: ' . $where);
		}
		foreach ($value as $item) {
			if ((!is_string($item)) || ($item === '')) {
				throw new \RuntimeException('Expected nonempty string: ' . $where);
			}
		}
		return $value;
	}

	/** Read a manifest once and register its name before descending into dependencies. */
	private function read(string $path): string
	{
		return $this->documents[$path]->name ?? $this->register($path, $this->document($path));
	}

	/**
	 * Decode one manifest and reject malformed fields before registration.
	 * @return mixed[]
	 */
	private function document(string $path): array /** array<string,mixed> */
	{
		$text = file_get_contents($path);
		if ($text === false) {
			throw new \RuntimeException('Cannot read manifest: ' . $path);
		}
		try {
			$document = json_decode($text, false, 512, \JSON_THROW_ON_ERROR);
		}
		catch (\JsonException $error) {
			throw new \RuntimeException('Invalid module JSON: ' . $path . ': ' . $error->getMessage());
		}
		return $this->fields($document,
			['name', 'kind', 'publication', 'type', 'entry', 'sources', 'dependencies', 'modules', 'defaults', 'artifacts', 'cpp_namespace', 'async_task_methods', 'general_api', 'reflection', 'expression_providers', 'generator'], $path);
	}

	/**
	 * Register a module manifest and retain its dependencies for ordered activation.
	 * @param mixed[] $document
	 */
	private function register(string $path, array $document /** array<string,mixed> */): string
	{
		if (array_key_exists('reflection', $document)) {
			if (!is_bool($document['reflection'])) throw new \RuntimeException('reflection must be a boolean');
			if ($document['reflection']) throw new \RuntimeException(compilation_session::REFLECTION_DISABLED . ': ' . $path);
		}
		$root = dirname($path);
		$name = array_key_exists('name', $document) ? $document['name'] : basename($root);
		$type = array_key_exists('type', $document) ? $document['type'] : 'default';
		if ((!is_string($name)) || (preg_match('/^[A-Za-z_][A-Za-z0-9_.-]*$/D', $name) !== 1)) {
			throw new \RuntimeException('Invalid module name: ' . $path);
		}
		if (isset($this->paths[$name]) && ($this->paths[$name] !== $path)) {
			throw new \RuntimeException('Conflicting module name: ' . $name);
		}
		if (!in_array($type, ['default', 'c++'], true)) {
			throw new \RuntimeException('Invalid module type: ' . $path);
		}
		foreach (['dependencies', 'modules', 'defaults'] as $field) {
			if (!array_key_exists($field, $document)) {
				$document[$field] = $field === 'defaults' ? [] : new \stdClass();
			}
		}
		if ((!$document['dependencies'] instanceof \stdClass) || (!$document['modules'] instanceof \stdClass)) {
			throw new \RuntimeException('dependencies and modules must be objects: ' . $path);
		}
		$this->strings($document['defaults'], 'defaults');
		foreach ($document['modules'] as $alias => $location) {
			if ((!is_string($location)) || ($location === '')) {
				throw new \RuntimeException('Invalid submodule path: ' . $alias);
			}
		}
		$artifacts = array_map(fn(string $artifact): string => $this->relative($root, $artifact),
			$this->strings($document['artifacts'] ?? [], 'artifacts'));
		$kind = $document['kind'] ?? null;
		if ($kind !== null && !in_array($kind, ['library','archive'], true)) throw new \RuntimeException('Unknown module product');
		if ($kind === 'archive' && $path === $this->entry_manifest) throw new \RuntimeException('An installed archive is a dependency only');
		if ($kind && $path !== $this->entry_manifest) {
			if ($artifacts || $document['defaults'] || get_object_vars($document['modules'])) throw new \RuntimeException('Authored dependencies require a single published interface');
			$sparse = str_starts_with($this->value_abi ?? '', 'runtime_2-') && $this->runtime !== null && $name === Llvm2_Sparse_Provider::MODULE
				&& in_array(Llvm2_Sparse_Provider::ALIAS, $this->runtime_requested, true)
				&& $path === realpath($this->runtime) . DIRECTORY_SEPARATOR . Llvm2_Sparse_Provider::ALIAS . DIRECTORY_SEPARATOR . 'module.json';
			$package = $kind === 'archive' ? library_package::load($root, $name, $document['publication'] ?? '', $this->value_abi, $sparse)
				: ($this->source_library ?? throw new \RuntimeException('Use build for source library dependencies'))($path, $name);
			$this->verify_runtime_collections($name, $package);
			if (in_array($name, ['runtime-json-document', 'runtime-json-reader'], true)
				&& ($this->runtime === null || $path !== realpath($this->runtime . '/' . substr($name, 8) . '/module.json'))) {
				throw new \RuntimeException('Expected an installed Runtime 2 JSON archive: ' . $name);
			}
			if ($name === 'runtime-json-structural' && isset($package->records[Library_Inline_Record::JSON_STAGE])
				&& ($this->runtime === null || $path !== realpath($this->runtime . '/json-structural/module.json'))) {
				throw new \RuntimeException('Expected an installed Runtime 2 JSON structural reader');
			}
			$this->packages[$name] = $package;
			$artifacts = $package->artifacts;
			// The package carries its complete link closure. Imports stay private to its provider.
			$document['dependencies'] = new \stdClass();
			$document['defaults'] = [];
			$document['modules'] = new \stdClass();
		}
		$definition = new module_definition($root, [], type: $type, manifest: $path, artifacts: $artifacts);
		if (($path === $this->entry_manifest) && array_key_exists('entry', $document)) {
			if (!is_string($document['entry'])) {
				throw new \RuntimeException('entry must be a relative source path');
			}
			flavor::require_source_path($document['entry']);
			$definition->entry = $document['entry'];
		}
		$this->documents[$path] = new module_manifest($name, $document['defaults'], get_object_vars($document['modules']), $document['dependencies']);
		$this->paths[$name] = $path;
		$this->definitions[$name] = $definition;
		return $name;
	}

	/** Require an imported Runtime 2 collections package to match the selected generation. */
	private function verify_runtime_collections(string $name, library_package $package): void
	{
		if (!str_starts_with($this->value_abi ?? '', 'runtime_2-') || !isset($package->providers['collections'])) return;
		if ($this->runtime_collections_generation === null) {
			throw new \RuntimeException("Unavailable Runtime 2 collections provider for $name");
		}
		if ($package->providers['collections'] !== $this->runtime_collections_generation) {
			throw new \RuntimeException("Incompatible Runtime 2 collections generation for $name");
		}
	}

	/** Verify the installed selector's source inventory and JSON role selection before generation.
	 * @param array<string,mixed> $app
	 */
	private function verify_selector_generator(array $app, \stdClass $config): void
	{
		$outputs = $config->outputs ?? null;
		if (($app['sources'] ?? null) !== [] || ($app['general_api'] ?? null) !== true || !is_array($outputs) || count($outputs) !== 2
			|| !in_array('projection.phs', $outputs, true) || !in_array('plan.json', $outputs, true)) {
			throw new \RuntimeException('scpp.selector requires general_api: true, sources: [] and outputs: [projection.phs, plan.json]');
		}
		if (!in_array('json', $this->runtime_requested, true) || $this->runtime_json_package() === null
			|| $this->runtime_json_document_package() === null || $this->runtime_json_pull_reader_package() === null) {
			throw new \RuntimeException('scpp.selector requires the installed json module with JSON document and pull-reader packages');
		}
	}

	/** Expand activation independently of dependency edges; the common graph loader checks actual cycles. */
	private function activate(string $entry, ?string $runtime): void
	{
		$worker_catalog = str_starts_with($this->value_abi ?? '', 'runtime_2-') && $this->runtime !== null
			? realpath($this->runtime . '/module.json') : false;
		$queue = [new module_activation_request($entry, [])];
		if ($runtime !== null) $queue[] = new module_activation_request($runtime, []);
		$activated = [];
		for ($index = 0; $index < count($queue); ++$index)
		{
			$path = $queue[$index]->manifest_path;
			$requested = $queue[$index]->requested_modules;
			$name = $this->read($path);
			$document = $this->documents[$path];
			if ($document->pending_dependencies !== null)
			{
				$defaults = $document->defaults;
				if ($path === $worker_catalog) {
					// The installed compiler binds this default as a service rather than an application dependency.
					$defaults = array_diff($defaults, [Llvm2_Worker_Archive::ALIAS]);
				}
				$requested = array_merge($requested, $defaults);
				$dependencies = $document->pending_dependencies;
				$document->pending_dependencies = null;
				foreach ($dependencies as $dependency => $options)
				{
					$options = $this->fields($options, ['path', 'modules'], 'dependency ' . $dependency);
					if (array_key_exists('path', $options)) {
						if ((!is_string($options['path'])) || ($options['path'] === '')) {
							throw new \RuntimeException('Invalid dependency path: ' . $dependency);
						}
						$location = $this->relative(dirname($path), $options['path']);
					}
					else {
						$location = $dependency === 'runtime' && $this->runtime !== null ? $this->runtime
							: throw new \RuntimeException('Dependency requires path: ' . $dependency);
					}
					$target = $this->manifest_path($location);
					if ($this->read($target) !== $dependency) {
						throw new \RuntimeException('Dependency name does not match manifest: '
							. $dependency);
					}
					$this->definitions[$name]->dependencies[] = $dependency;
					$modules = $this->strings(array_key_exists('modules', $options) ? $options['modules'] : [], 'modules');
					if ($dependency === 'runtime' && $path === $this->entry_manifest && $this->runtime !== null
						&& str_starts_with($this->value_abi ?? '', 'runtime_2-') && $target === realpath($this->runtime . '/module.json')) {
						$this->runtime_requested = $modules;
						$installed = $this->documents[$target]->modules;
						// The Webview generation already contains the UI owner and event queue.
						if (in_array('webview', $modules, true) && isset($installed['webview'])) {
							$modules = array_values(array_diff($modules, ['ui']));
						}
						if (in_array('json', $modules, true)) {
							foreach (['json-document', 'json-reader'] as $companion) {
								if (isset($installed[$companion])) $modules[] = $companion;
							}
						}
						if (in_array('datetime', $modules, true) && isset($installed['datetime'])) {
							$modules[] = 'numeric';
							if (isset($installed['datetime-date'])) $modules[] = 'datetime-date';
							if (isset($installed['datetime-strtotime'])) $modules[] = 'datetime-strtotime';
							if (isset($installed['datetime-clock'])) $modules[] = 'datetime-clock';
						}
					}
					$queue[] = new module_activation_request($target, $modules);
				}
			}
			foreach (array_unique($requested) as $alias)
			{
				if (!isset($document->modules[$alias])) {
					$hint = $name === 'runtime' && $this->standard_collections
						? ' Select an SDK with this module or rebuild scpp_standard_sdk with -DSCPP_ENABLE_' . strtoupper($alias) . '=ON.' : '';
					throw new \RuntimeException('Unknown submodule: ' . $name . '::' . $alias . $hint);
				}
				$key = $path . '::' . $alias;
				if (!isset($activated[$key])) {
					$activated[$key] = true;
					$queue[] = new module_activation_request($this->manifest_path($this->relative(dirname($path), $document->modules[$alias])), []);
				}
			}
		}
	}

	public function runtime_json_package(): ?library_package
	{
		return in_array('json', $this->runtime_requested, true) ? $this->installed_runtime_package('json', 'JSON') : null;
	}

	public function runtime_json_document_package(): ?library_package
	{
		return $this->runtime_json_companion('json-document', 'JSON document');
	}

	public function runtime_json_pull_reader_package(): ?library_package
	{
		return $this->runtime_json_companion('json-reader', 'JSON pull reader');
	}

	private function runtime_json_companion(string $alias, string $label): ?library_package
	{
		if (!isset($this->packages['runtime-' . $alias])) return null;
		if (!in_array('json', $this->runtime_requested, true)) throw new \RuntimeException("Runtime 2 $label requires runtime::json");
		return $this->installed_runtime_package($alias, $label);
	}

	public function runtime_json_structural_package(): ?library_package
	{
		if (!in_array('json-structural', $this->runtime_requested, true)) return null;
		if (!in_array('json', $this->runtime_requested, true)) {
			throw new \RuntimeException('Runtime 2 JSON structural reading requires runtime::json');
		}
		return $this->installed_runtime_package('json-structural', 'JSON structural reader');
	}

	/** Verify the optional installed companion without adding names or changing the module graph. */
	public function verify_implicit_runtime_json_structural(): library_package
	{
		$catalog = $this->manifest_path($this->runtime);
		$name = 'runtime-json-structural';
		$root = dirname($catalog) . DIRECTORY_SEPARATOR . 'json-structural';
		if (!in_array('json', $this->runtime_requested, true)
			|| ($this->documents[$catalog]->modules['json-structural'] ?? null) !== 'json-structural') {
			throw new \RuntimeException('Missing installed Runtime 2 JSON structural reader');
		}
		$path = $this->manifest_path("$root/module.json");
		if ($path !== $root . DIRECTORY_SEPARATOR . 'module.json') throw new \RuntimeException('Expected an installed Runtime 2 JSON structural reader');
		$manifest = $this->document($path);
		if (($manifest['name'] ?? null) !== $name || ($manifest['kind'] ?? null) !== 'archive'
			|| !is_string($manifest['publication'] ?? null) || count($manifest) !== 3) {
			throw new \RuntimeException('Invalid installed Runtime 2 JSON structural reader manifest');
		}
		$package = library_package::load($root, $name, $manifest['publication'], $this->value_abi);
		$this->verify_runtime_collections($name, $package);
		return $package;
	}

	public function runtime_filesystem_package(): ?library_package
	{
		return in_array('filesystem', $this->runtime_requested, true) ? $this->installed_runtime_package('filesystem', 'filesystem') : null;
	}

	public function runtime_io_package(): ?library_package
	{
		return in_array('io', $this->runtime_requested, true) ? $this->installed_runtime_package('io', 'I/O') : null;
	}

	public function runtime_regex_package(): ?library_package
	{
		return in_array('regex', $this->runtime_requested, true) ? $this->installed_runtime_package('regex', 'regex') : null;
	}

	public function runtime_ui_package(): ?library_package
	{
		if ($this->runtime_webview_selected()) return $this->installed_runtime_package('webview', 'Webview', 'runtime-ui');
		return in_array('ui', $this->runtime_requested, true) ? $this->installed_runtime_package('ui', 'GTK UI') : null;
	}

	public function runtime_webview_selected(): bool
	{
		return in_array('webview', $this->runtime_requested, true);
	}

	public function runtime_fcgi_package(): ?library_package
	{
		return in_array('fcgi', $this->runtime_requested, true) ? $this->installed_runtime_package('fcgi', 'FastCGI') : null;
	}

	public function runtime_curl_package(): ?library_package
	{
		return in_array('curl', $this->runtime_requested, true) ? $this->installed_runtime_package('curl', 'curl lifecycle') : null;
	}

	public function runtime_mysqli_package(): ?library_package
	{
		return in_array('mysqli', $this->runtime_requested, true) ? $this->installed_runtime_package('mysqli', 'mysqli') : null;
	}

	public function runtime_process_package(): ?library_package
	{
		return in_array('process', $this->runtime_requested, true) ? $this->installed_runtime_package('process', 'process') : null;
	}

	public function runtime_datetime_package(): ?library_package
	{
		return in_array('datetime', $this->runtime_requested, true)
			? $this->installed_runtime_package('datetime', 'UTC datetime', 'runtime-datetime-utc') : null;
	}

	/** The clock archive extends an explicitly selected trusted datetime installation. */
	public function runtime_datetime_clock_package(): ?library_package
	{
		if (!in_array('datetime', $this->runtime_requested, true)) return null;
		$catalog = $this->manifest_path($this->runtime);
		return isset($this->documents[$catalog]->modules['datetime-clock'])
			? $this->installed_runtime_package('datetime-clock', 'datetime clock') : null;
	}

	/** PHP date extends an explicitly selected trusted datetime installation. */
	public function runtime_datetime_date_package(): ?library_package
	{
		if (!in_array('datetime', $this->runtime_requested, true)) return null;
		$catalog = $this->manifest_path($this->runtime);
		return isset($this->documents[$catalog]->modules['datetime-date'])
			? $this->installed_runtime_package('datetime-date', 'PHP date') : null;
	}

	/** PHP strtotime extends an explicitly selected trusted datetime installation. */
	public function runtime_datetime_strtotime_package(): ?library_package
	{
		if (!in_array('datetime', $this->runtime_requested, true)) return null;
		$catalog = $this->manifest_path($this->runtime);
		return isset($this->documents[$catalog]->modules['datetime-strtotime'])
			? $this->installed_runtime_package('datetime-strtotime', 'PHP strtotime') : null;
	}

	/** Only the installed catalog may select the PHP form parser role. */
	public function runtime_form_package(): ?library_package
	{
		return $this->runtime_form_selected ? $this->installed_runtime_package('form', 'PHP form parser') : null;
	}

	public function runtime_fields_package(): ?library_package
	{
		return $this->runtime_fields_selected ? $this->installed_runtime_package('fields', 'fields') : null;
	}

	public function runtime_query_package(): ?library_package
	{
		return $this->runtime_query_selected ? $this->installed_runtime_package('query', 'query') : null;
	}

	public function runtime_worker_selection(): ?string
	{
		return $this->runtime_workers_selected ? Llvm2_Worker_Archive::selection() ?? '' : null;
	}

	/** Resolve a direct provider request against the installation's catalog and generation.
	 * @return library_package|array{string,string}|null */
	public function runtime_sparse_cursor(): library_package|array|null
	{
		$alias = Llvm2_Sparse_Provider::ALIAS;
		if (!in_array($alias, $this->runtime_requested, true)) return null;
		$catalog = $this->manifest_path($this->runtime);
		$root = dirname($catalog) . DIRECTORY_SEPARATOR . $alias;
		$package = $this->packages[Llvm2_Sparse_Provider::MODULE] ?? null;
		if (($this->documents[$catalog]->modules[$alias] ?? null) !== $alias
			|| ($this->paths[Llvm2_Sparse_Provider::MODULE] ?? null) !== $root . DIRECTORY_SEPARATOR . 'module.json'
			|| ($package !== null && $package->sparse_cursor === null)) {
			throw new \RuntimeException('Expected an installed Runtime 2 sparse cursor provider');
		}
		return $package ?? Llvm2_Sparse_Provider::verify($root);
	}

	/** A project path or an ordinary dependency cannot select an installation role. */
	private function installed_runtime_package(string $alias, string $label, ?string $name = null): library_package
	{
		$catalog = $this->manifest_path($this->runtime);
		$name ??= 'runtime-' . $alias;
		$path = dirname($catalog) . DIRECTORY_SEPARATOR . $alias . DIRECTORY_SEPARATOR . 'module.json';
		if (($this->documents[$catalog]->modules[$alias] ?? null) !== $alias
			|| ($this->paths[$name] ?? null) !== $path || !isset($this->packages[$name])) {
			throw new \RuntimeException("Expected an installed Runtime 2 $label archive");
		}
		return $this->packages[$name];
	}

	private function relative(string $root, string $path): string
	{
		return Host_Path::is_absolute($path) ? $path : $root . '/' . $path;
	}

	/**
	 * Explicit lists replace discovery; explicit flavor maps remain available for nonstandard extensions.
	 *
	 * @return flavor[]
	 */
	private function configured_sources(mixed $selection, string $type): array /** array<string,flavor> */
	{
		if (!$selection instanceof \stdClass) return $this->sources($this->strings($selection, 'sources'), $type);
		$result = [];
		foreach ($selection as $path => $label) {
			flavor::require_source_path((string) $path);
			if (!is_string($label) || ($flavor = flavor::tryFrom($label)) === null
				|| ($type === 'c++' && $flavor !== flavor::cpp)) {
				throw new \RuntimeException('Invalid source flavor: ' . $path);
			}
			$result[$path] = $flavor;
		}
		return $result;
	}

	/** @param string[] $paths @return flavor[] */
	private function sources(array $paths /** list<string> */, string $type): array /** array<string,flavor> */
	{
		$result = [];
		foreach ($paths as $path) {
			flavor::require_source_path($path);
			if (isset($result[$path])) throw new \RuntimeException('Duplicate source: ' . $path);
			$result[$path] = $this->source_flavor($path, $type)
				?? throw new \RuntimeException('Unsupported source extension: ' . $path);
		}
		return $result;
	}

	private function source_flavor(string $path, string $type): ?flavor
	{
		$extension = pathinfo($path, \PATHINFO_EXTENSION);
		return $type === 'c++' ? (in_array($extension, ['cpp', 'cc', 'cxx'], true) ? flavor::cpp : null)
			: match ($extension) {
			'cpp' => flavor::cpp, flavor::php->source_extension() => flavor::php, 'js' => flavor::js, 'py' => flavor::python, default => null
		};
	}

	/**
	 * Stable recursive discovery skips nested modules, symlinks, hidden directories and generated/build trees.
	 *
	 * @return string[]
	 */
	private function discover(string $root, string $type, string $relative = ''): array /** list<string> */
	{
		$entries = scandir($root . '/' . $relative);
		if ($entries === false) {
			throw new \RuntimeException('Cannot discover sources: ' . $root . '/' . $relative);
		}
		$result = [];
		foreach ($entries as $entry)
		{
			if (str_starts_with($entry, '.')) {
				continue;
			}
			$path = $relative === '' ? $entry : $relative . '/' . $entry;
			$absolute = $root . '/' . $path;
			if (is_link($absolute)) {
				continue;
			}
			if (is_dir($absolute))
			{
				$resolved = realpath($absolute);
				if (($resolved === false ? null : $resolved) === $this->output_directory || isset($this->dependency_roots[$resolved])) {
					continue;
				}
				if ((!in_array(strtolower($entry), ['build', 'generated', 'vendor', 'node_modules'],
							true))
					&& (!is_file($absolute . '/module.json'))) {
					$result = array_merge($result, $this->discover($root, $type, $path));
				}
			}
			elseif (is_file($absolute) && ($this->source_flavor($path, $type) !== null)) {
				$result[] = $path;
			}
		}
		return $result;
	}

	/** Publish only the application inventory after graph loading; leave identical output untouched. */
	private function write_inventory(compilation_session $session): void
	{
		$module = $session->entry;
		$root = $module->root;
		$protected = array_fill_keys(array_keys($this->documents), true);
		$sources = [];
		foreach ($module->sources as $unit) {
			$protected[realpath($unit->disk_path)] = true;
			$sources[$unit->path] = $unit->flavor->value;
		}
		$modules = [$module->name => (object) $sources];
		$path = $root . '/module.sources.json';
		if ((!is_link($path)) && isset($protected[realpath($path)])) {
			throw new \RuntimeException('Inventory collides with an input: ' . $path);
		}
		if (is_link($path)) {
			throw new \RuntimeException('Inventory must not be a symlink: ' . $path);
		}
		ksort($modules, \SORT_STRING);
		$text = json_encode(['generated' => true, 'modules' => $modules], \JSON_PRETTY_PRINT | \JSON_THROW_ON_ERROR)
			. "\n";
		if (is_file($path) && (file_get_contents($path) === $text)) {
			return;
		}
		$temp = tempnam($root, '.module-sources-');
		if ($temp === false) {
			throw new \RuntimeException('Cannot create inventory: ' . $path);
		}
		try {
			if ((file_put_contents($temp, $text) !== strlen($text)) || (!rename($temp, $path))) {
				throw new \RuntimeException('Cannot publish inventory: ' . $path);
			}
		}
		finally {
			if (is_file($temp)) {
				unlink($temp);
			}
		}
	}
}
