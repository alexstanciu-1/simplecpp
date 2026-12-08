<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/partitions.php';

/** Renders source-owned units and assembles their deterministic paths plus the native entry adapter. */
final class Cpp_Program
{
	/**
	 * Reuse text outside the supplied changed-source set; null requests full emission.
	 * @param array<string,array<string,Destination_Plan>> $destination_plans
	 * @param array[] $prior_partitions
	 * @param bool[]|null $changed
	 */
	public static function emit(prepared_program $program, ?cpp_program_output $previous = null,
		?array $changed /** array<string,bool>|null */ = null, array $destination_plans /** array<string,array<string,Destination_Plan>> */ = [], array $prior_partitions /** array<string,array> */ = []): cpp_program_output
	{
		$program->require_prepared();
		$bodies = [];
		$root = $program->session?->cpp_namespace ?? 'App';
		$grouped = $program->session?->group_async_methods ?? false;
		$reflection = $program->session?->reflection ?? false;
		if ($previous === null || $previous->lowering !== cpp_bundle_lowering::current || $previous->reflection !== $reflection || $previous->cpp_namespace !== $root || $previous->group_async_methods !== $grouped) {
			$changed = null;
		}
		$layouts = [];
		foreach ($program->files as $file) {
			$layouts += (new Cpp_Emitter(null, $root))->generator_plans($file);
		}
		$headers = new Cpp_Headers($program, $layouts);
		$header_files = $headers->files();
		$namespaces = [];
		$emitted = [];
		$source_adapters = [];
		$partitions = [];
		$partition_files = [];
		$adapter_files = [];
		foreach ($program->files as $path => $file) {
			if ($file->scope->namespace !== null) $namespaces[$path] = $file->scope->namespace;
			$prior_path = $previous?->source_units[$path] ?? null;
			$header_path = 'units/' . hash('sha256', (string) $path) . '.hpp';
			$header_changed = ($header_files[$header_path] ?? null) !== ($previous?->files[$header_path] ?? null);
			if (!$header_changed && ($changed !== null) && !isset($changed[$path]) && ($prior_path !== null)
				&& !$headers->type_visibility_changed($file, $previous)
				&& (($path !== $program->entry_path) === ($path !== $previous->entry_path))) {
				$bodies[$path] = $previous->files[$prior_path];
				if (isset($previous->partitions[$path])) {
					$partitions[$path] = $previous->partitions[$path];
					foreach (($partitions[$path]['files'] ?? []) as $name) $partition_files[$name] = $previous->files[$name];
				}
				$source_adapters[$path] = $previous->source_adapters[$path] ?? [];
				foreach ($source_adapters[$path] as $adapter) {
					self::merge_adapter($adapter_files, $adapter, $previous->files[$adapter]);
				}
				continue;
			}
			$emitted[] = (string) $path;
			$emitter = new Cpp_Emitter($headers, $root, $layouts, $destination_plans[$path] ?? [], $reflection);
			$bodies[$path] = (string) $path === $program->entry_path
				? $emitter->entry_body($program->entry) : $emitter->source_definitions($file);
			$prior = $previous?->partitions[$path] ?? $prior_partitions[$path] ?? [];
			if ($emitter->partition_keys !== [] && strlen($bodies[$path]) >= 131072) {
				$digest = hash('sha256', $bodies[$path]);
				if (strlen($bodies[$path]) >= 262144 || isset($prior['groups'])
					|| (isset($prior['digest']) && $prior['digest'] !== $digest)) {
					$partitions[$path] = Cpp_Partitions::split((string) $path, $root, $bodies[$path], $emitter,
						$prior['groups'] ?? [], $partition_files);
				} else {
					$partitions[$path] = ['digest' => $digest];
				}
			}
			$requested = $emitter->adapter_files();
			$source_adapters[$path] = array_keys($requested);
			foreach ($requested as $adapter => $text) self::merge_adapter($adapter_files, $adapter, $text);
		}
		$output = self::assemble($program->entry_path, $bodies, $root);
		[$native, $links] = self::native_inputs($program);
		return new cpp_program_output($output->entry_path, $output->source_units, array_merge($output->files, $partition_files, $header_files, $adapter_files, $headers->grouped_methods_unit($adapter_files)), $native,
			$links, $emitted, $root, $source_adapters, $grouped,
			isset($adapter_files[Cpp_Emitter::source_path_header()]) ? $headers->source_root : null, $reflection, $partitions, $namespaces);
	}

	/** Collect external sources and dependency archives in native link order.
	 * @return array{list<string>,list<string>}
	 */
	public static function native_inputs(prepared_program $program): array
	{
		$native = [];
		foreach ($program->session?->units() ?? [] as $unit) {
			if ($unit->module->type === 'c++') {
				$native[] = $unit->module->root . '/' . $unit->path;
			}
		}
		$links = [];
		foreach (array_reverse($program->session?->modules ?? [], true) as $module) {
			if ($module !== $program->session->entry) {
				$links = array_merge($links, $module->artifacts);
			}
		}
		sort($native, \SORT_STRING);
		return [$native, array_values(array_unique($links))];
	}

	/** Merge source-private adapter text after lowering; differing expansions cannot silently share a symbol. @param string[] $files */
	private static function merge_adapter(array &$files /** array<string,string> */, string $path, string $text): void
	{
		if (isset($files[$path]) && $files[$path] !== $text) throw new \LogicException('Conflicting adapter definitions across source units');
		$files[$path] = $text;
	}

	public static function empty_unit(): string
	{
		return "// Generated empty secondary source unit; no executable statements.\n";
	}

	/**
	 * Assemble source-unit text into a deterministically ordered program bundle.
	 *
	 * @param string[] $bodies
	 */
	public static function assemble(string $entry_path, array $bodies /** array<string,string> */, string $root = 'App', ?string $entry_adapter = null): cpp_program_output
	{
		$units = [];
		$files = [];
		$paths = array_map('strval', array_keys($bodies));
		sort($paths, \SORT_STRING);
		foreach ($paths as $path) {
			$unit = 'units/' . hash('sha256', $path) . '.cpp';
			$units[$path] = $unit;
			$files[$unit] = $bodies[$path];
		}
		$files['entry.cpp'] = $entry_adapter ?? "// Generated adapter for the explicitly selected entry.\n"
			. Cpp_Emitter::namespace_body($root, "int scpp_entry_body();\n") . self::main_adapter($root);
		return new cpp_program_output($entry_path, $units, $files, cpp_namespace: $root);
	}

	/** Wrap the selected entry so native unwinding completes before reporting an uncaught failure. */
	public static function main_adapter(string $root, string $function = 'scpp_entry_body'): string
	{
		$entry = '::' . ($root === '' ? '' : $root . '::') . $function;
		if (!Cpp_Entry_Binding::ARGUMENTS) {
			return "\n#include <scpp/entry.hpp>\nint main() { return ::scpp::run_entry_with_exceptions($entry); }\n";
		}
		return "\n#include <scpp/entry.hpp>\n"
			. "int main(int argc, char** argv) { return ::scpp::run_entry_with_exceptions($entry, argc, argv); }\n";
	}
}
