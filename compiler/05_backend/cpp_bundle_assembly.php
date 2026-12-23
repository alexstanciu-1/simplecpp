<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Shared C++ bundle assembly, native dependency collection and executable entry. */
abstract class Cpp_Bundle_Assembly
{
	/** Collect external sources and dependency archives in native link order.
	 * @return array{list<string>,list<string>}
	 */
	public static function native_inputs(prepared_program $program, bool $preserve_ordered_duplicates = false): array
	{
		$native = [];
		foreach ($program->session?->units() ?? [] as $unit) {
			if ($unit->module->type === 'c++') {
				$native[] = $unit->module->root . '/' . $unit->path;
			}
		}
		$links = $program->session?->native_abi?->libraries ?? [];
		$modules = array_reverse($program->session?->modules ?? [], true);
		// Static provider members can reference runtime symbols even when application code does not.
		if ($program->session?->library_providers && isset($modules['runtime'])) {
			$runtime = $modules['runtime'];
			unset($modules['runtime']);
			$modules['runtime'] = $runtime;
		}
		foreach ($modules as $module) {
			if ($module !== $program->session->entry) {
				$links = array_merge($links, $module->artifacts);
			}
		}
		sort($native, \SORT_STRING);
		return [$native, $preserve_ordered_duplicates ? $links : array_values(array_unique($links))];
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
			. ($root === '' ? "int scpp_entry_body();\n" : "namespace $root {\nint scpp_entry_body();\n}\n") . self::main_adapter($root);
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
