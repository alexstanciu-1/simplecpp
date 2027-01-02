<?php
declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../metadata/sdk_target.php';

require_once __DIR__ . '/../05_backend/lowering/requirements.php';

/** One build's dependency traversal. Each library has an isolated ordinary preparation session. */
final class Library_Build
{
	/** PROPERTIES */
	/** @var array<string,true> */
	private array $active = [];
	/** @var array<string,library_package> */
	private array $built = [];

	/** CONSTRUCTOR */
	public function __construct(private native_toolchain_configuration $config, private string $facts,
		private string $cache, private bool $llvm, private bool $installed_library_fields = false)
	{
		if ($config->llvm_independent && !$llvm) {
			throw new \RuntimeException('Independent LLVM requires --ir-llvm');
		}
	}

	/** METHODS */
	/** Select a single runtime closure before admitting application declarations. */
	public function session(string $path, string $output): compilation_session
	{
		$sdk = $this->config->sdk;
		$abi = $this->config->runtime_2 ? Llvm2_Target::abi() : ($sdk === null ? null : Installed_Sdk::value_abi($sdk));
		$standard = $this->config->collections;
		$catalog = $this->config->runtime_2 ? dirname(__DIR__, 2) . '/runtime_2' : $sdk;
		$explicit = !$this->config->runtime_2_default_collections;
		$collections = $this->config->runtime_2 && ($this->config->runtime_sources || !$explicit)
			? compilation_session::runtime_collections_generation($explicit) : null;
		$loader = new Module_Loader($catalog, $this->dependency(...), $abi, $standard, !$this->config->runtime_2, $collections,
			installed_runtime_defaults: $this->config->runtime_2 && !$explicit, installed_library_fields: $this->installed_library_fields,
			generator_facts: $this->facts);
		$session = $loader->load($path, $output);
		if ($this->config->runtime_2) {
			$sparse = $loader->runtime_sparse_cursor();
			$remaining = array_diff_key($session->modules, [$session->entry->name=>true] + $session->library_providers);
			if ($sparse !== null) unset($remaining[Llvm2_Sparse_Provider::MODULE]);
			foreach ($remaining as $name => $module) {
				if (!$module->sources && !$module->artifacts && $module->manifest && dirname($module->manifest) === realpath($catalog)) {
					unset($remaining[$name]);
				}
			}
			if ($session->native_abi || $session->entry->artifacts || $remaining) {
				throw new \RuntimeException('runtime_2 supports ordinary scalar libraries only');
			}
			$session->select_scalar_target();
			$session->attach_source_services();
			if ($sparse instanceof library_package) $session->attach_sparse_archive($sparse);
			elseif ($sparse !== null) $session->attach_sparse_cursor(...$sparse);
			if ($session->type_availability->library === null && async_task_binding::cooperative_words()
				&& ($pin = Llvm2_Cooperative_Archive::selection()) !== null) {
				$session->bind_installed_cooperative_words($pin);
			}
			if (($json = $loader->runtime_json_package()) !== null) {
				$session->type_availability->bind_runtime_json($json);
				// Include the verified role's archive when publishing a library that uses it.
				$session->entry->dependencies['runtime-json'] = $session->modules['runtime-json'];
			}
			if (($document = $loader->runtime_json_document_package()) !== null) {
				$session->type_availability->bind_runtime_json_document($document);
				$session->entry->dependencies['runtime-json-document'] = $session->modules['runtime-json-document'];
			}
			if (($reader = $loader->runtime_json_pull_reader_package()) !== null) {
				$session->type_availability->bind_runtime_json_pull_reader($reader);
				$session->entry->dependencies['runtime-json-reader'] = $session->modules['runtime-json-reader'];
			}
			if (($structural = $loader->runtime_json_structural_package()) !== null) {
				$session->type_availability->bind_runtime_json_structural($structural);
				$session->entry->dependencies['runtime-json-structural'] = $session->modules['runtime-json-structural'];
			} elseif ($json !== null && inline_box_type_definition::has_private_json_probe()) {
				$this->preflight_json_structural($loader, $session);
			}
			$filesystem = $loader->runtime_filesystem_package();
			$process = $loader->runtime_process_package();
			$clocks = ['runtime-datetime-utc', 'runtime-datetime-clock', 'runtime-datetime-date', 'runtime-datetime-strtotime'];
			if ($filesystem !== null || $process !== null || isset($session->modules['runtime-platform'])
				|| $session->cooperative_archive_pin !== null || array_intersect_key($session->modules, array_flip($clocks))
				|| in_array(Runtime_Requirements::PROCESS_CHILD, $session->library_services['runtime-process'] ?? [], true)
				|| in_array($session->type_availability->library, ['runtime-filesystem', 'runtime-process',
					'runtime-cooperative-scheduler-probe', ...$clocks], true)) {
				$session->attach_system_error();
			}
			if ($filesystem !== null) {
				$session->type_availability->bind_runtime_filesystem($filesystem);
				$session->entry->dependencies['runtime-filesystem'] = $session->modules['runtime-filesystem'];
			}
			if (($io = $loader->runtime_io_package()) !== null) {
				$session->bind_io_stream(in_array(Runtime_Requirements::IO_STDIO, $io->services ?? [], true),
					in_array(Runtime_Requirements::IO_UNIX, $io->services ?? [], true));
				$session->type_availability->bind_runtime_io($io);
				$session->entry->dependencies['runtime-io'] = $session->modules['runtime-io'];
			}
			if (($regex = $loader->runtime_regex_package()) !== null) {
				$session->type_availability->bind_runtime_regex($regex);
				$session->entry->dependencies['runtime-regex'] = $session->modules['runtime-regex'];
			}
			if (($ui = $loader->runtime_ui_package()) !== null) {
				$session->type_availability->bind_runtime_ui($ui, $loader->runtime_webview_selected());
				$session->entry->dependencies['runtime-ui'] = $session->modules['runtime-ui'];
			}
			if (($fcgi = $loader->runtime_fcgi_package()) !== null) {
				$session->type_availability->bind_runtime_fcgi($fcgi);
				$session->entry->dependencies['runtime-fcgi'] = $session->modules['runtime-fcgi'];
			}
			if (($curl = $loader->runtime_curl_package()) !== null) {
				$session->type_availability->bind_runtime_curl($curl);
				$session->entry->dependencies['runtime-curl'] = $session->modules['runtime-curl'];
			}
			if (($mysqli = $loader->runtime_mysqli_package()) !== null) {
				$session->type_availability->bind_runtime_mysqli($mysqli);
				$session->entry->dependencies['runtime-mysqli'] = $session->modules['runtime-mysqli'];
			}
			if ($process !== null) {
				$session->type_availability->bind_runtime_process_usage($process);
				$session->entry->dependencies['runtime-process'] = $session->modules['runtime-process'];
			}
			if (($datetime = $loader->runtime_datetime_package()) !== null) {
				$clock = $loader->runtime_datetime_clock_package();
				$session->type_availability->bind_runtime_datetime($datetime, $clock);
				$session->entry->dependencies['runtime-datetime-utc'] = $session->modules['runtime-datetime-utc'];
				if ($clock !== null) {
					$session->entry->dependencies['runtime-datetime-clock'] = $session->modules['runtime-datetime-clock'];
				}
			}
			if (($date = $loader->runtime_datetime_date_package()) !== null) {
				$session->type_availability->bind_runtime_datetime_date($date);
				$session->entry->dependencies['runtime-datetime-date'] = $session->modules['runtime-datetime-date'];
			}
			if (($form = $loader->runtime_form_package()) !== null) {
				$session->type_availability->bind_runtime_form($form);
				$session->entry->dependencies['runtime-form'] = $session->modules['runtime-form'];
			}
			if (($strtotime = $loader->runtime_datetime_strtotime_package()) !== null) {
				$session->type_availability->bind_runtime_datetime_strtotime($strtotime);
				$session->entry->dependencies['runtime-datetime-strtotime'] = $session->modules['runtime-datetime-strtotime'];
			}
			if ($collections !== null) {
				$fields = $session->type_availability->library === null && in_array('fields', $this->config->runtime_sources, true);
				$session->attach_collections($fields, $explicit);
				if ($session->runtime_collections_generation !== $collections) {
					throw new \RuntimeException('Runtime 2 collections provider changed during input selection');
				}
				if (($workers = $loader->runtime_worker_selection()) !== null) {
					$session->bind_installed_workers($workers);
				}
				if (($query = $loader->runtime_query_package()) !== null) {
					$session->type_availability->bind_runtime_query($query);
					$session->entry->dependencies[Library_Query::MODULE] = $session->modules[Library_Query::MODULE];
				}
				if (($installed_fields = $loader->runtime_fields_package()) !== null) {
					if ($fields) throw new \RuntimeException('Conflicting Runtime 2 fields providers');
					$session->type_availability->bind_runtime_fields($installed_fields);
					$session->entry->dependencies['runtime-fields'] = $session->modules['runtime-fields'];
				}
			}
		}
		if ($sdk !== null) {
			$application = $session->type_availability->library === null;
			$allowed = [$session->entry->name=>true] + $session->library_providers;
			if ($application) {
				$allowed['runtime'] = true;
				$allowed += Installed_Sdk::activate_modules($sdk, $session);
			}
			if ($session->native_abi || $session->entry->artifacts || array_diff_key($session->modules, $allowed)
				|| ($application && ($session->modules['runtime']->root ?? null) !== $sdk)) {
				throw new \RuntimeException('Incompatible SDK dependency closure');
			}
			$session->bind_value_abi($abi, $this->llvm ? $this->config->optimization : [], $standard['fixed'] ?? [], basename($sdk),
				$this->config->bootstrap ? Bootstrap_Sdk::primitives($sdk) : null, Installed_Sdk::services($sdk));
			if ($this->config->llvm_independent) {
				$session->select_independent_llvm($this->config->bootstrap ? Bootstrap_Sdk::SERVICES : ($standard['independent'] ?? []));
			}
		}
		if ($session->services !== null) {
			foreach ($session->library_services as $name => $uses) {
				$services = $session->services;
				if ($session->runtime_2 && ($session->sparse_cursor_archive === null || $name !== Llvm2_Sparse_Provider::MODULE)) {
					unset($services[Llvm2_Sparse_Provider::SERVICE]);
				}
				if ($uses === null) throw new \RuntimeException("Republish $name with physical service requirements");
				$required = new Runtime_Requirements();
				foreach ($uses as $role) {
					if ($session->runtime_2 && !isset($services[$role])
						&& in_array($role, [Library_Query::FLOAT_FORMAT, Runtime_Requirements::JSON_PUBLICATION_FLOAT], true)) {
						// Report a missing or damaged provider receipt before reporting an absent formatter.
						Llvm2_Target::text();
					}
					$required->need($role);
				}
				$required->validate($services, "library $name", $session->runtime_2 ? 'runtime_2' : 'the scalar bootstrap SDK');
			}
		}
		return $session;
	}

	/** Validate the implicit structural JSON package before binding it into the compilation session. */
	private function preflight_json_structural(Module_Loader $loader, compilation_session $session): void
	{
		try {
			$package = $loader->verify_implicit_runtime_json_structural();
			foreach ($package->providers as $name => $generation) {
				if ($name === $session->entry->name || (isset($session->library_providers[$name]) && $session->library_providers[$name] !== $generation)) {
					throw new \RuntimeException("Conflicting library generation: $name");
				}
			}
			if ($package->services === null) throw new \RuntimeException('Republish Runtime 2 JSON structural reader with physical service requirements');
			$requirements = new Runtime_Requirements();
			foreach ($package->services as $service) $requirements->need($service);
			$requirements->validate($session->services, 'library runtime-json-structural', 'runtime_2');
			$session->bind_implicit_json_structural($package);
		} catch (\RuntimeException $error) {
			$session->type_availability->bind_unavailable_runtime_json_structural($error->getMessage());
		}
	}

	/** Resolve each source package once and retain the same interface as an installed consumer. */
	private function dependency(string $path, string $name): library_package
	{
		if (isset($this->active[$path])) throw new \RuntimeException("Circular library dependency: $name");
		if (isset($this->built[$path])) return $this->built[$path];
		$this->active[$path] = true;
		$base = $this->cache . '/' . hash('sha256', $path);
		$session = $this->session($path, $base);
		unset($this->active[$path]);
		$this->publish($session, "$base/work", "$base/package");
		return $this->built[$path];
	}

	/**
	 * @param array<string,string> $date_ir Private C units compiled to LLVM by the date publisher.
	 * @param array<string,string> $strtotime_ir Private C units compiled to LLVM by the strtotime publisher.
	 * @param string[] $curl_ir Private LLVM text indexed by curl publisher unit name.
	 * @return array<string,mixed>
	 */
	public function publish(compilation_session $session, string $work, string $output, ?\Closure $provider = null, bool $runtime_guards = false,
		?source_unit $value_errors = null, array $date_ir = [], bool $worker_host = false, array $strtotime_ir = [], array $curl_ir = [], ?string $process_ir = null, ?string $unix_ir = null, ?string $fcgi_ir = null, ?string $mysqli_ir = null, ?string $ui_ir = null, ?string $webview_ir = null): array
	{
		$worker_source = $worker_loop = $worker_schedule = null;
		if ($worker_host) {
			$manifest = realpath(dirname(__DIR__, 2) . '/workers/pool.module.json');
			if (!$session->runtime_2 || !$manifest || $session->entry->manifest !== $manifest
				|| $session->entry->name !== 'runtime-worker-probe' || $provider !== null || $date_ir || $strtotime_ir || $curl_ir !== [] || $process_ir !== null || $unix_ir !== null || $fcgi_ir !== null || $mysqli_ir !== null || $ui_ir !== null || $webview_ir !== null
				|| array_keys($session->entry->sources) !== ['pool_export.phs', 'pool_host.phs', 'pool_lifetime.phs', 'pool_loop.phs', 'pool_slots.phs', 'schedule.phs']) {
				throw new \RuntimeException('Expected the trusted Runtime 2 worker publisher');
			}
			require_once __DIR__ . '/../05_backend/emit_llvm_2/worker_binding.php';
			$worker_source = $session->entry->sources['pool_host.phs']->key;
			$worker_loop = $session->entry->sources['pool_loop.phs']->key;
			$worker_schedule = $session->entry->sources['schedule.phs']->key;
			$session->authorize_worker_lifetime($session->entry->sources['pool_lifetime.phs']);
		}
		$date_provider = $session->runtime_2 && $session->entry->name === 'runtime-datetime-date'
			&& $session->type_availability->runtime_function('func:datetime_date_calendar', flavor::php) !== null;
		if (($date_ir !== []) !== $date_provider
			|| ($date_provider && ($provider !== null || array_keys($date_ir) !== ['utc', 'dow', 'projection']))) {
			throw new \RuntimeException('Expected private Runtime 2 date support');
		}
		$strtotime_provider = $session->runtime_2 && $session->entry->name === 'runtime-datetime-strtotime'
			&& $session->type_availability->runtime_function('func:datetime_strtotime_native', flavor::php) !== null;
		if (($strtotime_ir !== []) !== $strtotime_provider
			|| ($strtotime_provider && ($provider !== null || array_keys($strtotime_ir) !== [
				'utc', 'dow', 'parse_date', 'parse_posix', 'parse_tz', 'timelib', 'tm2unixtime', 'unixtime2tm', 'bridge',
			]))) {
			throw new \RuntimeException('Expected private Runtime 2 strtotime support');
		}
		$curl_provider = $session->runtime_2 && $session->entry->name === 'runtime-curl'
			&& $session->type_availability->runtime_function('func:curl_native_global_init', flavor::php) !== null;
		if (($curl_ir !== []) !== $curl_provider || ($curl_provider && ($provider !== null || array_keys($curl_ir) !== ['lifecycle', 'capture']))) {
			throw new \RuntimeException('Expected private Runtime 2 curl lifecycle support');
		}
		$mysqli_provider = $session->runtime_2 && $session->entry->name === 'runtime-mysqli'
			&& $session->type_availability->runtime_function('func:db_native_init', flavor::php) !== null;
		if (($mysqli_ir !== null) !== $mysqli_provider || ($mysqli_provider && ($provider !== null || $mysqli_ir === ''))) {
			throw new \RuntimeException('Expected private Runtime 2 mysqli Connector/C support');
		}
		$process_provider = $session->runtime_2 && $session->entry->name === 'runtime-process'
			&& $session->type_availability->runtime_function('func:process_child_launch', flavor::php) !== null;
		if (($process_ir !== null) !== $process_provider || ($process_provider && ($provider !== null || $process_ir === ''))) {
			throw new \RuntimeException('Expected private Runtime 2 process host support');
		}
		$unix_provider = $session->runtime_2 && $session->entry->name === 'runtime-io'
			&& isset($session->services[Runtime_Requirements::IO_UNIX]);
		if (($unix_ir !== null) !== $unix_provider || ($unix_provider && ($provider !== null || $unix_ir === ''))) {
			throw new \RuntimeException('Expected the trusted Runtime 2 Unix endpoint companion');
		}
		$fcgi_provider = $session->runtime_2 && $session->entry->name === 'runtime-fcgi'
			&& $session->type_availability->runtime_function('func:fcgi_host_listen', flavor::php) !== null;
		if (($fcgi_ir !== null) !== $fcgi_provider || ($fcgi_provider && ($provider !== null || $fcgi_ir === ''))) {
			throw new \RuntimeException('Expected private Runtime 2 FastCGI host support');
		}
		$ui_provider = $session->runtime_2 && $session->entry->name === 'runtime-ui'
			&& $session->type_availability->runtime_function('func:ui_host_initialize', flavor::php) !== null;
		if (($ui_ir !== null) !== $ui_provider || ($ui_provider && ($provider !== null || $ui_ir === ''))) {
			throw new \RuntimeException('Expected private Runtime 2 GTK host support');
		}
		$webview_provider = $ui_provider
			&& $session->type_availability->runtime_function('func:webview_host_stage_html', flavor::php) !== null;
		if (($webview_ir !== null) !== $webview_provider || ($webview_provider && $webview_ir === '')) {
			throw new \RuntimeException('Expected private Runtime 2 Webview host support');
		}
		if ($this->config->llvm_independent && (!$session->independent_llvm || ($provider !== null) || $runtime_guards)) {
			throw new \RuntimeException('Expected an independent LLVM library consumer');
		}
		require_once __DIR__ . '/../05_backend/lowering/scalars.php';
		if ($session->runtime_2) require_once __DIR__ . '/../05_backend/emit_llvm_2/renderer.php';
		elseif ($this->llvm) require_once __DIR__ . '/../05_backend/emit_llvm/unit.php';
		else require_once __DIR__ . '/../05_backend/emit_cpp/unit.php';
		library_package::check_target($this->facts, $session->runtime_2);
		$root = self::directory($output);
		$dir = self::directory($work . '/library-' . ($this->llvm ? 'llvm' : 'cpp'));
		if ($root === $session->entry->root || is_file("$root/module.json") &&
			(json_decode(file_get_contents("$root/module.json"), true)['kind'] ?? '') !== 'archive') {
			throw new \RuntimeException('Expected a dedicated library output directory');
		}
		$lock = fopen("$dir/build.lock", 'c');
		if (!$lock || !flock($lock, LOCK_EX)) throw new \RuntimeException('Cannot lock library build');
		try {
			$program = (new Program_Frontend())->prepare($session, Native_Target::load($this->facts));
			require_once __DIR__ . '/../types/library_record.php';
			$records = Library_Record::headers($program, $session->runtime_2);
			$exports = self::declarations($program, $provider !== null || $records !== [], $session->runtime_2);
			$units = (new Lowering_Publication($program))->finish();
			$sparse = null;
			if ($session->runtime_2 && $session->publishes_sparse_cursor(Llvm2_Sparse_Provider::RECORD)) {
				if (array_keys($records) !== [Llvm2_Sparse_Provider::RECORD] || $exports !== [] || count($units) !== 1
					|| $session->entry->dependencies || $session->native_abi !== null) {
					throw new \RuntimeException('Expected the trusted Runtime 2 sparse archive publisher');
				}
				$sparse = new llvm2_sparse_scope($units, archive: true);
			}
			// Only the SDK build tool supplies a binding. No manifest can request private publication.
			if ($provider !== null) {
				if ($exports || $records || count($units) !== 1 || $session->entry->dependencies || $session->native_abi !== null) {
					throw new \RuntimeException('Expected an independent private provider');
				}
				$unit = reset($units);
				$plan = $provider($program, $unit, $dir);
				$rebuilt = $this->archive($dir, $plan['objects'], $plan['support']);
				return ['rebuilt'=>$rebuilt, 'directory'=>$dir, 'interface'=>$plan['interface']];
			}
			$objects = [];
			$bytes_emitted = 0;
			$requirements = [];
			$library_services = $session->library_services;
			$dependencies = $session->entry->dependencies;
			$omitted = [];
			foreach (['runtime-form'=>'uses_runtime_form', Library_Query::MODULE=>'uses_runtime_query'] as $name => $use) {
				$selected = $name === 'runtime-form' ? $session->type_availability->has_runtime_form()
					: $session->type_availability->has_runtime_query();
				if ($selected && !array_any($units, static fn(structured_unit $unit): bool => $unit->requirements->$use)) {
					$omitted[$name] = true;
					unset($library_services[$name], $dependencies[$name]);
				}
			}
			foreach ($library_services as $uses) {
				foreach ($uses ?? [] as $role) $requirements[$role] = true;
			}
			$needs_support = $this->llvm && $records && !$session->runtime_2;
			$failure = null;
			if ($runtime_guards) {
				// Only the SDK publisher selects this binding for guard-only implementation units.
				if ($session->value_abi() !== Installed_Sdk::fingerprint()) throw new \RuntimeException('Expected SDK value ABI');
				$failure = 'scpp_boot::guard';
			} elseif (!$this->llvm && $session->value_abi() !== type_registry::STRING_PROVIDER['fingerprint']) {
				require_once __DIR__ . '/sdk.php';
				if ($session->value_abi() === Installed_Sdk::fingerprint()) $failure = 'scpp_boot::raise';
			}
			if ($value_errors !== null && ($value_errors->module !== $session->entry || $runtime_guards
				|| $session->value_abi() !== Installed_Sdk::fingerprint() || !isset($units[$value_errors->key]))) {
				throw new \RuntimeException('Expected an SDK source unit for value errors');
			}
			foreach ($units as $path => $unit) {
				// Only the trusted publisher can select a checked native failure for this unit.
				$throw = $path === $value_errors?->key ? 'scpp_sdk_value_error' : null;
				$exception = $throw === null ? null : 'scpp_sdk_exception_value_error';
				if ($session->runtime_2) {
					$renderer = new Llvm2_Renderer(trusted_sparse: $sparse, archive: true);
					$contents = $renderer->render($unit, $path);
					$manifest = $renderer->requirements;
				} else {
					$emitter = $this->llvm
						? new Scalar_Llvm(true, $throw ?? ($runtime_guards ? 'scpp_sdk_runtime_guard' : 'scpp_cleanup_throw'),
							$session->fixed_operations, $this->config->llvm_independent, $exception)
						: new Scalar_Cpp(true, literal_failure: $throw ?? $failure, exception_failure: $exception);
					$emitter->unit($unit);
					$contents = $this->llvm ? $emitter->finish($session->optimization) : $emitter->finish();
					if ($this->llvm && $emitter->runtime_calls) throw new \RuntimeException('Unsupported LLVM library adapter');
					$manifest = $unit->requirements;
				}
				$base = hash('sha256', $path);
				$source = $base . ($this->llvm ? '.ll' : '.cpp');
				$bytes_emitted += strlen($contents);
				self::write("$dir/$source", $contents);
				$objects["$base.o"] = $source;
				$manifest->validate($sparse === null ? $session->services : $session->services + [Llvm2_Sparse_Provider::SERVICE=>'private-archive'], $path);
				$requirements += $manifest->all();
			}
			if ($worker_host) {
				$host_path = "$dir/" . hash('sha256', $worker_source) . '.ll';
				$loop_path = "$dir/" . hash('sha256', $worker_loop) . '.ll';
				$schedule_path = "$dir/" . hash('sha256', $worker_schedule) . '.ll';
				Llvm2_Worker_Binding::check_schedule(file_get_contents($schedule_path));
				$stubs = file_get_contents($host_path);
				$source = Llvm2_Worker_Binding::ir(file_get_contents($loop_path), $stubs, module: $session->entry->name);
				self::write($host_path, $source);
				$requirements[Runtime_Requirements::WORKER_BATCH] = true;
				$bytes_emitted += strlen($source) - strlen($stubs);
			}
			if ($this->llvm && !$session->runtime_2) {
				foreach ($requirements as $role => $_) {
					if (($session->services[$role] ?? null) === 'independent.a' || $role === 'checked-word') {
						$needs_support = true;
						break;
					}
				}
			}
			foreach (['date'=>$date_ir, 'strtotime'=>$strtotime_ir, 'curl'=>$curl_ir, 'process'=>$process_ir === null ? [] : ['child'=>$process_ir],
				'unix'=>$unix_ir === null ? [] : ['endpoint'=>$unix_ir], 'fcgi'=>$fcgi_ir === null ? [] : ['host'=>$fcgi_ir],
				'mysqli'=>$mysqli_ir === null ? [] : ['lifecycle'=>$mysqli_ir], 'ui'=>$ui_ir === null ? [] : ['host'=>$ui_ir],
				'webview'=>$webview_ir === null ? [] : ['host'=>$webview_ir]]
				as $family => $companions) {
				foreach ($companions as $name => $contents) {
					$base = hash('sha256', "private-runtime-2-$family:$name");
					self::write("$dir/$base.ll", $contents);
					$objects["$base.o"] = "$base.ll";
					$bytes_emitted += strlen($contents);
				}
			}
			if (array_any($exports, library_value::uses_boxed_values(...))) $requirements[library_value::BOXED_SERVICE] = true;
			$requires = $session->library_providers_without($omitted);
			$structural = $session->implicit_json_structural;
			if ($structural !== null && array_any($units, static fn(structured_unit $unit): bool => $unit->requirements->uses_json_structural)) {
				$requires += $structural->providers;
				ksort($requires);
				foreach ($structural->services as $role) $requirements[$role] = true;
			} else $structural = null;
			$services = array_keys($requirements);
			sort($services, SORT_STRING);
			$rebuilt = $this->archive($dir, $objects);
			$files = ["$dir/provider.a", ...($session->native_abi?->libraries ?? [])];
			foreach ($dependencies as $dependency) array_push($files, ...$dependency->artifacts);
			if ($structural !== null) array_push($files, ...$structural->artifacts);
			// A C++ consumer also needs the native operations referenced by an LLVM provider.
			if ($needs_support && !$this->config->bootstrap) $files[] = ($this->config->sdk ?? dirname($this->facts, 2)) . '/libscpp_llvm_support.a';
			if (!$session->runtime_2 && $this->llvm && $session->independent_llvm && ($needs_support || $this->config->sdk === null)) {
				$files[] = ($this->config->sdk ?? dirname($this->facts, 2)) . '/independent.a';
			}
			$archives = [];
			foreach ($files as $file) {
				if (!is_file($file) || !str_ends_with($file, '.a')) throw new \RuntimeException('Only static library dependencies supported');
				$archives[hash_file('sha256', $file)] = $file;
			}
			$name = $session->entry->name;
			if ($session->runtime_2 && ($worker_host || array_any($records, Library_Inline_Record::requires_collections(...))
				|| array_any($exports, static fn(array $row) => library_value::requires_collections($row['result'] ?? '')
				|| array_any(array_column($row['parameters'] ?? [], 'type'), library_value::requires_collections(...))))) {
				$requires['collections'] = $session->runtime_collections_generation
					?? throw new \LogicException('Missing prepared Runtime 2 collections generation');
				ksort($requires);
			}
			if ($session->runtime_2 && isset($requires['collections'])
				&& $requires['collections'] !== compilation_session::runtime_collections_generation(!$this->config->runtime_2_default_collections)) {
				throw new \RuntimeException('Runtime 2 collections provider changed during library publication');
			}
			$timelib_notice = null;
			if ($session->runtime_2 && isset($requires['runtime-datetime-strtotime'])) {
				foreach ($archives as $file) {
					$notice_path = dirname($file) . '/LICENSE.timelib.rst';
					if (is_link($notice_path) || !is_file($notice_path)) continue;
					$contents = @file_get_contents($notice_path);
					if ($contents === false || $contents === '') continue;
					$timelib_notice = $contents;
					break;
				}
				if ($timelib_notice === null) throw new \RuntimeException('Missing bundled timelib notice in the strtotime dependency closure');
			}
			$metadata = ['schema'=>1, 'module'=>$name, 'target'=>library_package::target($session->value_abi()),
				'services'=>$services, 'value_abis'=>library_package::value_contract($session->value_abi()), 'functions'=>$exports, 'records'=>$records, 'requires'=>(object)$requires, 'archives'=>array_keys($archives)];
			if ($sparse !== null) $metadata['sparse_cursor'] = Llvm2_Sparse_Provider::archive_receipt($records[Llvm2_Sparse_Provider::RECORD], array_key_first($archives));
			$bytes = json_encode($metadata, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT);
			$digest = hash('sha256', $bytes);
			$generation = self::directory("$root/$digest");
			foreach ($archives as $hash => $file) self::write("$generation/$hash.a", file_get_contents($file));
			if ($timelib_notice !== null) self::write("$generation/LICENSE.timelib.rst", $timelib_notice);
			self::write("$generation/interface.json", $bytes);
			$package = library_package::load($root, $name, $digest, $session->value_abi(), $sparse !== null);
			self::write("$root/module.json", json_encode(['name'=>$name,'kind'=>'archive','publication'=>$digest], JSON_THROW_ON_ERROR));
			$this->built[$session->entry->manifest] = $package;
			return ['module'=>$name,'exports'=>count($exports) + count($records),'units'=>count($units),'emitted_bytes'=>$bytes_emitted,'rebuilt'=>$rebuilt,
				'interface'=>"$generation/interface.json",'archive'=>$package->artifacts[0]];
		} finally {
			fclose($lock);
		}
	}

	/** @param array<string,string> $objects @param string[] $support @param string[] $c_flags @param string[] $cxx_flags */
	public function archive(string $dir, array $objects, array $support /** list<string> */ = [], array $c_flags = [], array $cxx_flags = []): bool
	{
		$config = $this->config;
		if ($config->llvm_independent)
		{
			if ($support || $c_flags || $cxx_flags) {
				throw new \RuntimeException('Independent LLVM cannot compile native library support');
			}
			require_once __DIR__ . '/llvm_archive.php';
			return Llvm_Archive::build($dir, $objects, $config, $this->facts);
		}
		$cxx = Native_Build::executable($config->cxx);
		$compile = Native_Build::shell([$cxx, ...$config->flags, '-I', dirname(__DIR__) . '/05_backend/native']);
		$cpp = $cxx_flags ? $compile . ' ' . Native_Build::shell($cxx_flags) : $compile;
		$lines = ['rule compile', '  command = ' . $cpp . ' -MD -MF $out.d -c $in -o $out',
			'  depfile = $out.d', '  deps = gcc', 'rule ir', '  command = ' . $compile . ' -c $in -o $out'];
		if (array_any($objects, static fn(string $source): bool => str_ends_with($source, '.c'))) {
			$common = array_filter($config->flags, static fn(string $flag): bool =>
				!str_starts_with($flag, '-std=') && !str_starts_with($flag, '-stdlib='));
			$c = Native_Build::shell([$cxx, '-x', 'c', '-std=gnu17', ...$common, ...$c_flags]);
			array_push($lines, 'rule compile_c', '  command = ' . $c . ' -MD -MF $out.d -c $in -o $out',
				'  depfile = $out.d', '  deps = gcc');
		}
		foreach ($objects as $object => $source) {
			$rule = match (pathinfo($source, \PATHINFO_EXTENSION)) {
				'll' => 'ir',
				'c' => 'compile_c',
				default => 'compile',
			};
			$lines[] = "build $object: $rule " . Native_Build::ninja_path($source) . ' | ' . Native_Build::ninja_path($cxx);
		}
		$lines[] = 'rule archive';
		$lines[] = '  command = rm -f $out.tmp && ar rcs $out.tmp $in && mv $out.tmp $out';
		$targets = ['provider.a'];
		$lines[] = 'build provider.a: archive ' . implode(' ', array_diff(array_keys($objects), $support));
		if ($support) {
			$targets[] = 'libscpp_llvm_support.a';
			$lines[] = 'build libscpp_llvm_support.a: archive ' . implode(' ', $support);
		}
		self::write("$dir/build.ninja", implode("\n", $lines) . "\n");
		$result = Native_Build::execute([$config->ninja, '-j', (string)$config->jobs, ...$targets], $dir);
		if ($result->exit_code) throw new \RuntimeException($result->stdout . $result->stderr);
		return !str_contains($result->stdout, 'no work to do');
	}

	/** STATIC METHODS */
	/** Source-only commands use the same verified dependency walk as executable builds. */
	public static function with_project(string $path, string $output, ?string $facts, bool $llvm, \Closure $visit,
		bool $reference = false, bool $runtime_2 = false): mixed
	{
		require_once __DIR__ . '/native_build.php';
		if ($runtime_2) {
			$config = native_toolchain_configuration::scalar_target(['cxx'=>'clang', 'flags'=>['-O0','-g']], default_collections: true);
			$facts ??= Sdk_Target::path();
		} else {
			$fields = ['cxx'=>'clang++', 'flags'=>['-std=c++23', '-stdlib=libc++']];
			if ($reference) $fields['runtime_provider'] = 'native-reference';
			$config = Native_Build::consumer($fields, $llvm);
			$facts ??= $config->sdk . '/native-layout/facts.json';
		}
		$config->bind_sdk($facts, $output . '/dependencies');
		return $config->with_storage(static function () use ($config, $path, $output, $facts, $llvm, $visit, $runtime_2): mixed {
			$loader = new self($config, $facts, $output . '/dependencies', $llvm, installed_library_fields: $runtime_2);
			return $visit($loader->session($path, $output));
		});
	}

	private static function directory(string $path): string
	{
		if (!is_dir($path) && !mkdir($path, 0777, true) && !is_dir($path)) throw new \RuntimeException("Cannot create $path");
		return realpath($path);
	}

	public static function write(string $path, string $bytes): void
	{
		if (is_file($path) && file_get_contents($path) === $bytes) return;
		$tmp = $path . '.' . bin2hex(random_bytes(6));
		if (file_put_contents($tmp, $bytes) !== strlen($bytes) || !rename($tmp, $path)) throw new \RuntimeException("Cannot publish $path");
	}

	/** @return array<string,mixed> */
	private static function declarations(prepared_program $program, bool $private, bool $standalone): array
	{
		$exports = [];
		foreach ($program->files as $file) foreach ($file->declaration_nodes as $fn) {
			if (!$fn instanceof ast_function_declaration || !$fn->exported) continue;
			$name = $fn->name();
			if ($fn->generic_parameters) {
				require_once __DIR__ . '/../types/library_generic.php';
				$exports[$name] = library_generic::header($fn, $standalone);
				continue;
			}
			$exports[$name] = library_function::header($file->type_availability->library, $fn, $standalone);
		}
		if (!$private && !$exports) throw new \RuntimeException('Library requires at least one export');
		ksort($exports);
		return $exports;
	}
}
