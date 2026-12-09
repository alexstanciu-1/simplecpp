<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/reservation.php';
require_once __DIR__ . '/artifact_names.php';
require_once __DIR__ . '/partitions.php';

/** An expectation checked under the exclusive publication lock. */
interface cpp_bundle_prior
{
	public function contents(): cpp_manifest_contents;
	public function checked_manifest(string $directory): cpp_manifest_contents;
}

/** Preserve the decoded wire values for strict comparison and optional cache restoration.
 * The reader validates the artifact inventory before handing it to publication. */
final class cpp_manifest_contents implements cpp_bundle_prior
{
	public private(set) array $document /** array<string,mixed> */;
	public private(set) ?string $format;
	public private(set) ?string $source_root;
	public private(set) array $translation_units /** list<string> */;
	public private(set) array $headers /** list<string> */;

	public function __construct(array $document /** array<string,mixed> */)
	{
		$this->document = $document;
		$this->format = is_string($document['format'] ?? null) ? $document['format'] : null;
		$this->source_root = is_string($document['source_root'] ?? null) ? $document['source_root'] : null;
		$this->translation_units = is_array($document['translation_units'] ?? null) ? $document['translation_units'] : [];
		$this->headers = is_array($document['headers'] ?? null) ? $document['headers'] : [];
	}

	public function contents(): cpp_manifest_contents
	{
		return $this;
	}

	public function checked_manifest(string $directory): cpp_manifest_contents
	{
		$current = Cpp_Bundle::read($directory);
		if ($current->document !== $this->document) throw new \RuntimeException('Program bundle changed during compilation: retry the build');
		return $current;
	}
}

/** Keeps the validated manifest and pins its inode until a candidate writer checks it. */
final class cpp_bundle_snapshot implements cpp_bundle_prior
{
	/** PROPERTIES */
	public private(set) cpp_manifest_contents $manifest;
	/** @var resource|null Owns an open handle to the manifest that provided the inventory. */
	private mixed $handle;

	/** CONSTRUCTOR */
	/** @param resource|null $handle */
	public function __construct(cpp_manifest_contents $manifest, mixed $handle)
	{
		$this->manifest = $manifest;
		$this->handle = $handle;
	}

	/** DESTRUCTOR */
	public function __destruct()
	{
		if ($this->handle !== null) fclose($this->handle);
	}

	/** METHODS */
	public function contents(): cpp_manifest_contents
	{
		return $this->manifest;
	}

	/** Called under the exclusive bundle lock. The pinned inode cannot be reused while this handle is open. */
	public function matches(string $path): bool
	{
		if (is_link($path)) return false;
		if ($this->handle === null) return !file_exists($path);
		$saved = fstat($this->handle);
		$current = @stat($path);
		return $saved !== false && $current !== false
			&& $saved['dev'] === $current['dev'] && $saved['ino'] === $current['ino'];
	}

	public function checked_manifest(string $directory): cpp_manifest_contents
	{
		if (!$this->matches($directory . '/manifest.json')) throw new \RuntimeException('Program bundle changed during compilation: retry the build');
		return $this->manifest;
	}

	/** The manifest stream has one owner. */
	private function __clone()
	{
	}
}

/** Publishes a generated program and its manifest, retiring only obsolete artifacts owned by the previous manifest. */
final class Cpp_Bundle
{
	/** Compatibility identity for previously published IR C++ output. */
	private const LOWERING = 'lowered-ir-cpp-v27';

	private const FORMAT = 'scpp-cpp-program-v3';

	/**
	 * Hold one read reservation until all uses of the manifest's artifacts finish.
	 * The callback receives false for an output root that has never been created.
	 */
	public static function with_reader(string $directory, \Closure $read): mixed
	{
		$reservation = cpp_bundle_reservation::acquire($directory, false);
		return $read($reservation->present);
	}

	/** Serialize access on a persistent lock inode in the bundle, separate from the Ninja directory. */
	private static function with_lock(string $directory, bool $writing, \Closure $operation): mixed
	{
		$reservation = cpp_bundle_reservation::acquire($directory, $writing);
		return $operation();
	}

	/** Accept only the artifact paths owned by this bounded publication layout. */
	private static function require_path(string $path): void
	{
		if (preg_match('~\A(?:entry\.cpp|units/(?:[A-Za-z0-9_-][A-Za-z0-9_.-]*/)*[A-Za-z0-9_-][A-Za-z0-9_.-]*\.(?:cpp|hpp))\z~', $path) !== 1) {
			throw new \RuntimeException('Invalid program artifact path: ' . $path);
		}
	}

	/** Nested unit directories must stay inside the reserved output tree. */
	private static function check_parents(string $directory, string $path): void
	{
		for ($part = dirname($path); $part !== '.'; $part = dirname($part)) {
			if (is_link($directory . '/' . $part)) throw new \RuntimeException('Symlink in program output path: ' . $path);
		}
	}

	/** Read and pin the same validated manifest while the caller holds its reservation. */
	public static function snapshot(string $directory): cpp_bundle_snapshot
	{
		$manifest = $directory . '/manifest.json';
		if (is_link($directory) || is_link($manifest) || is_link($directory . '/units')) {
			throw new \RuntimeException('Expected a dedicated nonsymlink program output directory');
		}
		if (!file_exists($manifest)) return new cpp_bundle_snapshot(new cpp_manifest_contents([]), null);
		$handle = is_file($manifest) ? @fopen($manifest, 'rb') : false;
		if ($handle === false) throw new \RuntimeException('Cannot open program bundle manifest');
		try {
			$text = stream_get_contents($handle);
			if ($text === false) throw new \RuntimeException('Cannot read program bundle manifest');
			$data = self::decode_manifest($text);
			foreach (array_merge($data->translation_units, $data->headers) as $path) self::check_parents($directory, $path);
			return new cpp_bundle_snapshot($data, $handle);
		}
		catch (\Throwable $error) {
			fclose($handle);
			throw $error;
		}
	}

	/** Return the validated inventory without retaining a pin. */
	public static function read(string $directory): cpp_manifest_contents
	{
		return self::snapshot($directory)->manifest;
	}

	/** A corrupt inventory cannot authorize deletion. */
	private static function decode_manifest(string $text): cpp_manifest_contents
	{
		try {
			$data = json_decode($text, true, 512, \JSON_THROW_ON_ERROR);
		}
		catch (\JsonException $error) {
			throw new \RuntimeException('Invalid program manifest: ' . $error->getMessage());
		}
		if ((!is_array($data)) || !in_array($data['format'] ?? null, [self::FORMAT, 'scpp-cpp-program-v2', 'scpp-cpp-program-v1'], true)
			|| (!is_array($data['translation_units'] ?? null)) || (!array_is_list($data['translation_units']))) {
			throw new \RuntimeException('Unsupported program manifest');
		}
		if (isset($data['source_root']) && (!is_string($data['source_root']) || !str_starts_with($data['source_root'], '/')
			|| str_contains($data['source_root'], "\0"))) {
			throw new \RuntimeException('Invalid program source root');
		}
		if (!is_array($data['headers'] ?? []) || !array_is_list($data['headers'] ?? [])) {
			throw new \RuntimeException('Invalid header inventory');
		}
		foreach (['cpp' => $data['translation_units'], 'hpp' => $data['headers'] ?? []] as $extension => $paths) {
			foreach ($paths as $path) {
				if (!is_string($path) || !str_ends_with($path, '.' . $extension)) {
					throw new \RuntimeException('Invalid program manifest path');
				}
				self::require_path($path);
				if ($data['format'] !== self::FORMAT && !preg_match('~\A(?:entry\.cpp|units/[a-f0-9]{64}\.(?:cpp|hpp))\z~', $path)) {
					throw new \RuntimeException('Invalid legacy program artifact path: ' . $path);
				}
			}
		}
		return new cpp_manifest_contents($data);
	}

	/** An export request selects identities; order and repetition do not affect its ABI.
	 * @param list<string> $names @return list<string>
	 */
	private static function export_set(array $names): array
	{
		$names = array_unique($names, \SORT_STRING);
		sort($names, \SORT_STRING);
		return $names;
	}

	/**
	 * Extract a validated baseline from the already loaded manifest.
	 *
	 * $previous: validated manifest.
	 * Return: captured state.
	 */
	public static function baseline(cpp_manifest_contents $previous): ?project_input_snapshot
	{
		$state = $previous->document['build']['inputs'] ?? null;
		return project_input_snapshot::restore($state);
	}

	/**
	 * Reuse only a successful matching build whose complete generated artifacts are still intact.
	 *
	 * $state: Project_Changes captured state.
	 * $previous: validated manifest.
	 * @param list<string> $native_models
	 * Return: manifest object shape.
	 */
	public static function reuse(string $directory, project_input_snapshot $state,
		cpp_manifest_contents $previous, array $native_models = []): ?cpp_published_inventory
	{
		$path = $directory . '/manifest.json';
		if (is_link($directory) || is_link($path) || is_link($directory . '/units') || (!is_file($path))) {
			return null;
		}
		$data = $previous->document;
		if (($previous->format !== self::FORMAT) || (($data['build']['lowering'] ?? null) !== self::LOWERING)
			|| (($data['native_models'] ?? []) !== self::export_set($native_models))
			|| (($data['build']['inputs'] ?? null) !== bundle_field_writer::record($state))
			|| (!is_array($data['build']['artifacts'] ?? null))
			|| (!is_array($data['sources'] ?? null))) {
			return null;
		}
		$expected_metadata = $data['build']['metadata'] ?? null;
		$metadata = $data;
		unset($metadata['build']);
		if ($metadata !== $expected_metadata) {
			return null;
		}
		$units = array_merge($previous->translation_units, $previous->headers);
		if (($units === []) || (array_keys($data['build']['artifacts']) !== $units)) {
			return null;
		}
		foreach ($data['build']['artifacts'] as $unit => $expected)
		{
			clearstatcache(true, $directory . '/' . $unit);
			$stat = @stat($directory . '/' . $unit);
			if (is_link($directory . '/' . $unit) || (!is_file($directory . '/' . $unit))
				|| ($stat === false) || (['mtime' => $stat['mtime'], 'size' => $stat['size']] !== $expected)) {
				return null;
			}
		}
		if (!is_string($data['entry'] ?? null)) return null;
		foreach (['artifact_names', 'shared_preambles', 'partitions', 'link_inputs', 'native_sources'] as $field) {
			if (!is_array($data[$field] ?? [])) return null;
		}
		$rows = $data['partitions'] ?? [];
		$partitions = Cpp_Partitions::restore_plans($rows);
		if (count($partitions) !== count($rows)) return null;
		return new cpp_published_inventory($previous->format, $data['entry'], $data['sources'], $previous->translation_units,
			$previous->headers, $data['artifact_names'] ?? [], $data['shared_preambles'] ?? [], $partitions,
			$previous->source_root, $data['link_inputs'] ?? [], $data['native_sources'] ?? [], $data['native_models'] ?? [], $data['partition_lowering'] ?? null);
	}

	/** Reuse group assignments only for the emitter that published them.
	 * @return array<string,cpp_partition>
	 */
	public static function partition_history(?cpp_manifest_contents $snapshot): array
	{
		$manifest = $snapshot?->document ?? [];
		$owner = $manifest['partition_lowering'] ?? $manifest['build']['lowering'] ?? null;
		return $owner === self::LOWERING ? Cpp_Partitions::restore_plans($manifest['partitions'] ?? []) : [];
	}

	/** Retire confirmed source digests without touching generated C++ or acknowledging another writer's build. */
	public static function confirm_inputs(string $directory, cpp_bundle_snapshot $previous, project_input_snapshot $state): void
	{
		self::with_lock($directory, true, static function () use ($directory, $previous, $state): void {
			$path = $directory . '/manifest.json';
			if (!$previous->matches($path)) throw new \RuntimeException('Program bundle changed during confirmation: retry the build');
			$data = $previous->manifest->document;
			$data['build']['inputs'] = bundle_field_writer::record($state);
			Cpp_Publication::write($path, json_encode($data, \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT) . "\n", false);
		});
	}

	/**
	 * Publish a complete candidate and retire only previously inventoried units; manifest is written
	 * last.
	 *
	 * $inputs: protected source and target-facts paths.
	 * $state: Project_Changes captured state.
	 * $previous: pinned snapshot or validated inventory; null loads it for standalone publication.
	 *
	 * @param array<string,array<string,provider_source_cache>> $provider_sites
	 * @param string[] $inputs
	 * @param mixed[]|cpp_bundle_prior|null $previous
	 */
	public static function write(string $directory, cpp_program_output $output,
		array $inputs /** list<string> */, ?project_input_snapshot $state = null,
		array|cpp_bundle_prior|null $previous /** array<string,mixed> */ = null, array $provider_sites /** array<string,array<string,provider_source_cache>> */ = []): void
	{
		self::write_expected($directory, $output, $inputs, $state, is_array($previous) ? new cpp_manifest_contents($previous) : $previous, $provider_sites);
	}

	/** @param string[] $inputs @param array<string,array<string,provider_source_cache>> $provider_sites */
	public static function write_expected(string $directory, cpp_program_output $output, array $inputs /** list<string> */,
		?project_input_snapshot $state, ?cpp_bundle_prior $previous, array $provider_sites /** array<string,array<string,provider_source_cache>> */): void
	{
		$directory = rtrim($directory, '/');
		if (($directory === '') || is_link($directory) || is_link($directory . '/units')
			|| is_link($directory . '/manifest.json')) {
			throw new \RuntimeException('Expected a dedicated nonsymlink program output directory');
		}
		if (!is_dir($directory) && !@mkdir($directory, 0777, true) && !is_dir($directory)) {
			throw new \RuntimeException('Cannot create output directory: ' . $directory);
		}
		self::with_lock($directory, true, static function () use ($directory, $output, $inputs, $state, $previous, $provider_sites): void {
			$manifest = $directory . '/manifest.json';
			if (is_link($manifest) || is_link($directory . '/units')) {
				throw new \RuntimeException('Expected a dedicated nonsymlink program output directory');
			}
			$current = $previous?->checked_manifest($directory) ?? self::read($directory);
			self::write_locked($directory, $output, $inputs, $state, $current, $provider_sites);
		});
	}

	/**
	 * The exclusive reservation spans staging, manifest commit, and cleanup of the previous files.
	 * @param array<string,array<string,provider_source_cache>> $provider_sites
	 * @param list<string> $inputs
	 */
	private static function write_locked(string $directory, cpp_program_output $output,
		array $inputs /** list<string> */, ?project_input_snapshot $state,
		cpp_manifest_contents $previous, array $provider_sites /** array<string,array<string,provider_source_cache>> */): void
	{
		$manifest = $directory . '/manifest.json';
		$old = array_merge($previous->translation_units, $previous->headers);
		$owned = array_fill_keys($old, true);
		$protected = array_fill_keys(array_filter(array_map('realpath', array_merge($inputs, $output->native_sources))),
			true);
		foreach ($output->files as $path => $_) self::require_path($path);
		$names = Cpp_Artifact_Names::paths($output, $previous->document['artifact_names'] ?? []);
		$published = static fn(string $path): string => $names[$path];
		$paths = array_unique(array_merge($old, array_values($names)));
		foreach (array_merge(['manifest.json'], $paths) as $path)
		{
			if ($path !== 'manifest.json') {
				self::require_path($path);
				self::check_parents($directory, $path);
			}
			$target = $directory . '/' . $path;
			if (is_link($target) || isset($protected[realpath($target)])) {
				throw new \RuntimeException('Output collides with an input or symlink: ' . $target);
			}
			if (file_exists($target) && !is_file($target)) {
				throw new \RuntimeException('Cannot publish C++ output: ' . $target);
			}
			if (($path !== 'manifest.json') && file_exists($target) && (!isset($owned[$path]))) {
				throw new \RuntimeException('Unowned program output collision: ' . $target);
			}
		}
		// The collection support PCH contains shared storage only. Select units already requesting it.
		$vector_support = 'units/support_vector.hpp';
		$consumers = [];
		foreach ($output->source_adapters as $source => $adapters) {
			if (!(($output->partitions[$source] ?? null) instanceof cpp_split_partition) && in_array($vector_support, $adapters, true)) {
				$consumers[] = $published($output->source_units[$source]);
			}
		}
		$partitions = [];
		foreach ($output->partitions as $source => $part) {
			$partitions[$source] = $part instanceof cpp_split_partition ? $part->published($names) : $part;
		}
		$inventory = new cpp_published_inventory(self::FORMAT, $output->entry_path, array_map($published, $output->source_units),
			array_map($published, $output->translation_units()), array_map($published, $output->headers()), $names,
			count($consumers) >= 32 ? [$published($vector_support) => $consumers] : [], $partitions,
			$output->source_root ?: null, $output->link_inputs, $output->native_sources, self::export_set($output->native_models), $partitions ? self::LOWERING : null);
		$data = bundle_field_writer::record($inventory);
		$staged = [];
		$backups = [];
		$undo = [];
		try {
			foreach ($output->files as $key => $contents) {
				$path = $published($key);
				$contents = Cpp_Artifact_Names::includes($contents, $path, $names);
				$target = $directory . '/' . $path;
				$temporary = Cpp_Publication::stage($target, $contents);
				if ($temporary !== null) $staged[$target] = $temporary;
			}
			if ($state !== null) {
				$artifacts = [];
				foreach (array_merge($inventory->translation_units, $inventory->headers) as $path) {
					$target = $directory . '/' . $path;
					clearstatcache(true, $target);
					$stat = @stat($staged[$target] ?? $target);
					if ($stat === false) {
						throw new \RuntimeException('Cannot stat staged artifact: ' . $path);
					}
					$artifacts[$path] = new file_stat($stat['mtime'], $stat['size']);
				}
				$build = new cpp_build_reuse_metadata(self::LOWERING, $state, $inventory, $artifacts, $provider_sites);
				$data['build'] = bundle_field_writer::record($build);
			}
			$text = json_encode($data, \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT) . "\n";
			$manifest_stage = Cpp_Publication::stage($manifest, $text, false);
			// Reserve old files for rollback, including files withdrawn from the new inventory.
			$withdrawn = array_diff($old, array_values($names));
			$targets = array_merge(array_keys($staged),
				array_map(static fn(string $path): string => $directory . '/' . $path, $withdrawn));
			$staged[$manifest] = $manifest_stage;
			foreach ($targets as $target) {
				if (is_file($target)) {
					$backup = Cpp_Publication::reserve($target);
					$backups[$target] = $backup;
					Cpp_Publication::replace($target, $backup);
					$undo[$target] = $backup;
				}
				if (isset($staged[$target])) {
					Cpp_Publication::replace($staged[$target], $target);
					$undo[$target] ??= null;
					unset($staged[$target]);
				}
			}
			Cpp_Publication::replace($manifest_stage, $manifest);
			unset($staged[$manifest]);
		}
		catch (\Throwable $error) {
			$failed = [];
			foreach (array_reverse($undo, true) as $target => $backup) {
				$restored = $backup === null ? @unlink($target) : @rename($backup, $target);
				if (!$restored) {
					$failed[] = $backup ?? $target;
					unset($backups[$target]); // Preserve a backup when rollback could not restore it.
				}
			}
			if ($failed !== []) {
				throw new \RuntimeException('Cannot roll back program bundle: ' . implode(', ', $failed), previous: $error);
			}
			throw $error;
		}
		finally {
			foreach (array_merge(array_values($staged), array_values($backups)) as $temporary) {
				if (is_file($temporary)) @unlink($temporary);
			}
		}
	}
}
