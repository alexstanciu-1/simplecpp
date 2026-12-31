<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../../host/path.php';
require_once __DIR__ . '/../emit_llvm_2/text_archive.php';
require_once __DIR__ . '/../emit_llvm_2/sparse_provider.php';
require_once __DIR__ . '/../emit_llvm_2/target.php';

/** An exclusive LLVM publication reservation. Readers share the existing project bundle lock. */
final class Llvm_Bundle
{
	/** CONSTANTS */
	private const FORMAT = 'scpp-llvm-text-v1';


	/** PROPERTIES */
	private cpp_bundle_reservation $reservation;
	private string $directory;
	private bool $independent;
	public private(set) string $manifest;
	public private(set) string $identity;
	/** @var array<string,mixed> */
	private array $old = [];

	/** CONSTRUCTOR */
	/** Pin the output inventory and validate ownership before replacing any artifact. */
	public function __construct(string $directory, bool $writing = true, bool $independent = false)
	{
		$this->independent = $independent;
		if ($writing && !is_dir($directory) && !@mkdir($directory, 0777, true) && !is_dir($directory)) {
			throw new \RuntimeException('Cannot create LLVM bundle directory');
		}
		$this->reservation = cpp_bundle_reservation::acquire($directory, $writing);
		$this->directory = $directory;
		$this->manifest = $directory . '/llvm-manifest.json';
		if (is_link($this->manifest) || (file_exists($this->manifest) && !is_file($this->manifest))) throw new \RuntimeException('Invalid LLVM manifest path');
		if (!file_exists($this->manifest)) {
			if (!$writing) throw new \RuntimeException('Missing LLVM manifest');
			return;
		}
		$old = json_decode(file_get_contents($this->manifest), true, 512, \JSON_THROW_ON_ERROR);
		if (($old['format'] ?? null) !== self::FORMAT || !is_array($old['sources'] ?? null) || !is_array($old['artifacts'] ?? null)) {
			throw new \RuntimeException('Invalid LLVM manifest');
		}
		if (isset($old['source_root']) && (!is_string($old['source_root']) || !str_starts_with($old['source_root'], '/')
			|| str_contains($old['source_root'], "\0"))) throw new \RuntimeException('Invalid LLVM source root');
		$seal = $old['inventory_digest'] ?? null;
		unset($old['inventory_digest']);
		if ($seal !== self::digest($old)) throw new \RuntimeException('Damaged LLVM manifest');
		$expected = [];
		foreach ($old['sources'] as $source => $name) {
			if ($name !== self::unit($source)) throw new \RuntimeException('Invalid LLVM source mapping');
			$expected[] = $name;
		}
		if (isset($old['bindings'])) $expected[] = 'runtime_bindings.cpp';
		if (array_keys($old['artifacts']) !== $expected) throw new \RuntimeException('Invalid LLVM artifact inventory');
		$this->old = $old;
		$this->identity = $seal;
	}

	/** METHODS */
	/** A native build holds this reader until the last object and link inputs have been consumed.
	 * @return array<string,mixed>
	 */
	public function inputs(): array
	{
		if (($this->old['entry_digits'] ?? null) !== 31 || !$this->valid_artifacts()) throw new \RuntimeException('LLVM artifacts changed, republish the project');
		return $this->old;
	}

	/** Only a validated prior publication can supply expression-provider cache records. */
	public function restore_sites(compilation_session $session): void
	{
		$session->entry->expressions?->restore_published_sites($this->old['provider_sites'] ?? []);
	}

	/** Revalidate the actual files as well as the project snapshot before skipping preparation. */
	public function reuse(string $key): ?project_build_report
	{
		if (($this->old['inputs'] ?? null) !== $key || !$this->valid_artifacts()) return null;
		return new project_build_report($this->manifest, count($this->old['sources']), count($this->old['artifacts']), false, llvm_identity: $this->identity);
	}

	/** Validate active text and the SDK inventory under either reservation. */
	private function valid_artifacts(): bool
	{
		if (!is_array($this->old['helper_calls'] ?? null)) return false;
		if ($this->independent) {
			self::require_ir($this->old);
			if (array_key_exists('runtime_text_archive', $this->old)) Llvm2_Text_Archive::path($this->old['runtime_text_archive']);
		}
		elseif (($this->old['support_sources'] ?? []) !== self::support()) {
			return false;
		}
		foreach ($this->old['artifacts'] as $name => $digest) {
			$file = $this->directory . '/' . $name;
			if (is_link($file) || !is_file($file) || hash_file('sha256', $file) !== $digest) return false;
		}
		return true;
	}

	/** Publish one complete generation. The support list is an archive inventory, separate from application inputs. */
	public function publish(prepared_program $program, llvm_program_output $output, ?string $key = null, ?string $text_archive = null): void
	{
		[$native, $links] = Cpp_Bundle_Assembly::native_inputs($program, preserve_ordered_duplicates: true);
		foreach ($program->session?->source_services ?? [] as [, , $object]) $links[] = $object;
		$library_services = $program->session?->library_services ?? [];
		if ($program->session?->type_availability->has_runtime_form() && !array_any($output->sources,
			static fn(llvm_source_output $unit): bool => $unit->requirements->uses_runtime_form)) {
			$links = array_values(array_diff($links, $program->session->modules['runtime-form']->artifacts));
			unset($library_services['runtime-form']);
		}
		if ($program->session?->type_availability->has_runtime_query() && !array_any($output->sources,
			static fn(llvm_source_output $unit): bool => $unit->requirements->uses_runtime_query)) {
			$links = array_values(array_diff($links, $program->session->modules[Library_Query::MODULE]->artifacts));
			unset($library_services[Library_Query::MODULE]);
		}
		$weak_identity = $program->session?->runtime_weak_identity?->key;
		$used_weak_identity = $weak_identity !== null && array_any($output->sources, static fn(llvm_source_output $unit): bool =>
			isset($unit->requirements->all()[Runtime_Requirements::WEAK_IDENTITY]));
		$files = $sources = $adapters = $calls = [];
		foreach ($output->sources as $path => $unit) {
			if ($path === $weak_identity && !$used_weak_identity) continue;
			$name = self::unit($path);
			$sources[$path] = $name;
			$files[$name] = $unit->text;
			if ($unit->helper_calls) $calls[$name] = $unit->helper_calls;
			$adapters[$path] = array_keys($unit->parts);
		}
		$text_pin = null;
		if ($program->session?->runtime_2 && (array_any($output->sources,
			static fn(llvm_source_output $unit): bool => isset($unit->requirements->all()['canonical-string']))
			|| array_any($library_services, static fn(?array $roles): bool => in_array('canonical-string', $roles ?? [], true)))) {
			if ($text_archive !== null) {
				$text_pin = Llvm2_Text_Archive::pin($text_archive);
			}
			if ($text_pin === null || Llvm2_Text_Archive::retains_ir($text_pin)) {
				$path = '@runtime_2/text';
				$name = self::unit($path);
				$sources[$path] = $name;
				$files[$name] = Llvm2_Target::text()['ir'];
				$adapters[$path] = [];
			}
		}
		$cooperative_pin = $program->session?->cooperative_archive_pin;
		if ($cooperative_pin !== null && array_any($output->sources, static fn(llvm_source_output $unit): bool =>
			isset($unit->requirements->all()[Runtime_Requirements::COOPERATIVE_WORDS]))) {
			[$cooperative_archive] = Llvm2_Cooperative_Archive::archive($cooperative_pin);
			$links[] = $cooperative_archive;
		} else $cooperative_pin = null;
		$worker_pin = $program->session?->worker_archive_pin;
		if ($worker_pin !== null && array_any($output->sources, static fn(llvm_source_output $unit): bool =>
			isset($unit->requirements->all()[Runtime_Requirements::WORKER_BATCH]))) {
			[$worker_archive] = Llvm2_Worker_Archive::archive($worker_pin);
			$explicit = $program->session->library_providers[Llvm2_Worker_Archive::MODULE] ?? $worker_pin;
			if ($explicit !== $worker_pin) throw new \RuntimeException('Conflicting Runtime 2 worker generation');
			if (!in_array($worker_archive, $links, true)) array_unshift($links, $worker_archive);
		} else $worker_pin = null;
		$structural = $program->session?->implicit_json_structural;
		if ($structural !== null && array_any($output->sources, static fn(llvm_source_output $unit): bool =>
			$unit->requirements->uses_json_structural)) {
			foreach ($structural->artifacts as $archive) {
				if (!in_array($archive, $links, true)) $links[] = $archive;
			}
		}
		$bindings = null;
		if ($output->bindings !== null) {
			$bindings = 'runtime_bindings.cpp';
			$files[$bindings] = $output->bindings;
		}
		$support = $this->independent ? [] : self::support();
		$owned = $this->old['artifacts'] ?? [];
		$staged = $artifacts = $withdrawn = [];
		try {
			foreach ($files + $owned as $name => $_) {
				$path = $this->directory . '/' . $name;
				if (is_link($path) || (file_exists($path) && (!is_file($path) || !isset($owned[$name])))) {
					throw new \RuntimeException('LLVM output collision: ' . $path);
				}
				if (!isset($files[$name])) {
					$withdrawn[] = $path;
					continue;
				}
				$artifacts[$name] = hash('sha256', $files[$name]);
				$temp = Cpp_Publication::stage($path, $files[$name]);
				if ($temp !== null) $staged[$path] = $temp;
			}
			$data = ['format' => self::FORMAT, 'entry' => $output->entry_path, 'entry_digits' => 31, 'inputs' => $key,
				'sources' => $sources, 'artifacts' => $artifacts, 'bindings' => $bindings, 'adapters' => $adapters, 'helper_calls' => $calls,
				'support_sources' => $support, 'native_sources' => $native, 'link_inputs' => $links];
			if ($text_pin !== null) $data['runtime_text_archive'] = $text_pin;
			if ($cooperative_pin !== null) $data['private_cooperative_pin'] = $cooperative_pin;
			if ($worker_pin !== null) $data['private_worker_pin'] = $worker_pin;
			if ($program->session?->runtime_2) {
				foreach (Sdk_Target::descriptor()['import_libraries'] ?? [] as $service => $_) {
					if (array_any($library_services, static fn(?array $roles): bool => in_array($service, $roles ?? [], true))) {
						$data['runtime_import_services'][] = $service;
					}
				}
				foreach (Llvm2_Target::SYSTEM_COMPANIONS as $marker => [$service, $package]) {
					$from_library = array_any($library_services,
						static fn(?array $roles): bool => in_array($service, $roles ?? [], true));
					$from_source = $package === null && array_any($output->sources,
						static fn(llvm_source_output $unit): bool => isset($unit->requirements->all()[$service]));
					if (!$from_library && !$from_source) continue;
					if ($package !== null && !isset($program->session->library_providers[$package])) {
						throw new \RuntimeException("Expected a pinned Runtime 2 provider for $service");
					}
					$static = Sdk_Target::descriptor()['static_companions'][$service] ?? null;
					if ($static !== null) {
						$archives = $program->session->modules[$static]->artifacts ?? [];
						$dlls = isset(Sdk_Target::descriptor()['runtime_dlls'][$service]);
						if ($package !== $static || count($archives) < 2 || array_diff($archives, $links)
							|| (!$dlls && !in_array($service, $data['runtime_import_services'] ?? [], true))) {
							throw new \RuntimeException("Missing pinned static companion for $service");
						}
						if ($dlls && !in_array($service, $data['runtime_dll_services'] ?? [], true)) {
							$data['runtime_dll_services'][] = $service;
						}
						continue;
					}
					// One selected import plan replaces every system library marker for this service.
					if (in_array($service, $data['runtime_import_services'] ?? [], true)) continue;
					$data[$marker] = true;
				}
			}
			if (($pin = $program->session?->sparse_cursor_generation) !== null) $data['private_sparse_cursor_pin'] = $pin;
			if ($this->independent) {
				self::require_ir($data);
			}
			$relocate = $output->source_path || array_any($adapters,
				static fn(array $symbols): bool => in_array('scpp_source_path', $symbols, true));
			if ($program->session && $relocate) {
				$data['source_root'] = $program->session->entry->root;
			}
			if ($key !== null && ($sites = $program->session?->entry->expressions?->published_sites())) {
				$data['provider_sites'] = provider_field_writer::sources($sites);
			}
			if (!$staged && $data === $this->old) return;
			$data['inventory_digest'] = $this->identity = self::digest($data);
			$text = json_encode($data, \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT) . "\n";
			Cpp_Publication::commit($this->manifest, $text, $staged, $withdrawn);
		}
		finally {
			foreach ($staged as $temporary) if (is_file($temporary)) @unlink($temporary);
		}
	}

	/** STATIC METHODS */
	/**
	 * Check the active inventory on both publication and reuse, before planning any native command.
	 * @param array<string,mixed> $data
	 */
	private static function require_ir(array $data /** array<string,mixed> */): void
	{
		if (!array_key_exists('bindings', $data) || ($data['bindings'] !== null)
			|| (($data['support_sources'] ?? null) !== []) || (($data['native_sources'] ?? null) !== [])
			|| !is_array($data['adapters'] ?? null) || !is_array($data['link_inputs'] ?? null)
			|| (array_key_exists('runtime_text_archive', $data)
				&& (isset($data['sources']['@runtime_2/text']) !== Llvm2_Text_Archive::retains_ir($data['runtime_text_archive'])))
			|| !array_is_list($data['link_inputs']) || (array_keys($data['adapters']) !== array_keys($data['sources']))
			|| array_any($data['adapters'], static fn(mixed $parts): bool => $parts !== [])) {
			throw new \RuntimeException('Independent LLVM cannot use native sources or C++ adapters');
		}
		if (array_key_exists('private_cooperative_pin', $data)) {
			$pin = $data['private_cooperative_pin'];
			if (!is_string($pin)) throw new \RuntimeException('Invalid private Runtime 2 cooperative link pin');
			[$archive] = Llvm2_Cooperative_Archive::archive($pin);
			if (!in_array($archive, $data['link_inputs'], true)) {
				throw new \RuntimeException('Missing private Runtime 2 cooperative link input');
			}
		}
		if (array_key_exists('private_worker_pin', $data)) {
			$pin = $data['private_worker_pin'];
			if (!is_string($pin)) throw new \RuntimeException('Invalid private Runtime 2 worker link pin');
			[$archive] = Llvm2_Worker_Archive::archive($pin);
			if (!in_array($archive, $data['link_inputs'], true)) {
				throw new \RuntimeException('Missing private Runtime 2 worker link input');
			}
		}
		foreach (Llvm2_Target::SYSTEM_COMPANIONS as $marker => $_) {
			if (array_key_exists($marker, $data) && $data[$marker] !== true) {
				throw new \RuntimeException("Invalid Runtime 2 system companion link selection: $marker");
			}
		}
		if (array_key_exists('private_sparse_cursor_pin', $data)) {
			$pin = $data['private_sparse_cursor_pin'];
			if (!is_string($pin) || !preg_match('/\A[a-f0-9]{64}\z/', $pin)) {
				throw new \RuntimeException('Missing or invalid Runtime 2 sparse cursor source pin');
			}
			if (!isset($data['sources'][Llvm2_Sparse_Provider::MODULE . "/$pin/table.phs"])) {
				$root = dirname(__DIR__, 3) . '/runtime_2/' . Llvm2_Sparse_Provider::ALIAS;
				if (!in_array(Llvm2_Sparse_Provider::archive_input($pin, $root), $data['link_inputs'], true))
					throw new \RuntimeException('Missing Runtime 2 sparse archive link input');
			}
		}
		foreach ($data['link_inputs'] as $path) {
			if (!Host_Path::is_absolute($path) || !preg_match('/\.(a|so)$/D', $path)) {
				throw new \RuntimeException('Expected prebuilt LLVM link input');
			}
		}
	}

	/** Read the SDK target's source list. @return string[] */
	private static function support(): array /** list<string> */
	{
		$support = [];
		foreach (file(__DIR__ . '/native/sources.txt', \FILE_IGNORE_NEW_LINES | \FILE_SKIP_EMPTY_LINES) as $name) {
			$path = __DIR__ . '/native/' . $name;
			if (!is_file($path)) throw new \RuntimeException('Missing LLVM support source: ' . $path);
			$support[] = $path;
		}
		return $support;
	}

	/** @param array<string,mixed> $data */
	private static function digest(array $data): string
	{
		return hash('sha256', json_encode($data, \JSON_THROW_ON_ERROR));
	}

	private static function unit(string $source): string
	{
		return 'llvm-' . hash('sha256', $source) . '.ll';
	}
}
