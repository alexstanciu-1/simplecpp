<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Maps private emitter keys to portable bundle paths at publication, when all live artifacts are known. */
final class Cpp_Artifact_Names
{
	/** @param string[] $previous @return string[] */
	public static function paths(cpp_program_output $output, array $previous /** array<string,string> */): array /** array<string,string> */
	{
		$wanted = [];
		$support = [];
		foreach ($output->source_units as $source => $unit) {
			if ($unit === 'entry.cpp') continue;
			$parts = explode('/', (string)$source);
			$file = array_pop($parts);
			$scope = $output->source_namespaces[$source] ?? null;
			if ($scope !== null) {
				$module = $parts === [] ? '' : array_shift($parts);
				$components = explode('\\', $scope);
				$folders = array_map(self::component(...), $components);
				$directory = 'units/' . ($module === '' ? '' : self::component($module) . '/') . implode('/', $folders);
				$parts = array_merge($module === '' ? [] : [$module], $components, $parts);
				// A namespace extended across modules shares one support directory.
				$native_scope = str_replace('::', '\\', Cpp_Identifier::application_namespace($scope));
				foreach (array_unique([$scope, $native_scope]) as $identity) {
					$key = Cpp_Identifier::qualified_path($identity);
					if (isset($support[$key]) && $support[$key] !== $directory) $support[$key] = 'units/' . implode('/', $folders);
					else $support[$key] = $directory;
				}
			}
			$parts[] = pathinfo($file, \PATHINFO_FILENAME);
			$stem = 'units/' . implode('/', array_map(self::component(...), $parts));
			$wanted[$unit] = $stem . '.cpp';
			$wanted[substr($unit, 0, -4) . '.hpp'] = $stem . '.hpp';
			$part = $output->partitions[$source] ?? null;
			if (!$part instanceof cpp_split_partition) continue;
			$wanted[$part->header] = $stem . '.preamble.hpp';
			foreach ($part->files as $index => $key) {
				if ($key === $part->header) continue;
				$wanted[$key] = $key === ($part->locations ?? null) ? $stem . '.lines.cpp' : $stem . '.part_' . $index . '.cpp';
			}
		}
		uksort($support, static fn(string $a, string $b): int => strlen($b) <=> strlen($a));
		$names = [];
		foreach ($output->files as $key => $_) {
			if ($key === 'entry.cpp') $names[$key] = $key;
			elseif (isset($wanted[$key])) $names[$key] = $wanted[$key];
			else {
				$stem = pathinfo($key, \PATHINFO_FILENAME);
				$folder = 'units/support';
				foreach ($support as $prefix => $dir) {
					if (preg_match('/^((?:(?:field|handle|layout|record|complete|destination|isset|enum)_)?' . preg_quote($prefix, '/') . '_ns_)(.+)$/D', $stem, $match)) {
						$stem = substr($match[1], 0, -strlen($prefix) - 4) . $match[2];
						$folder = $dir . '/_support';
						break;
					}
				}
				$names[$key] = $folder . '/' . self::component($stem) . '.' . pathinfo($key, \PATHINFO_EXTENSION);
			}
		}
		ksort($names, \SORT_STRING);
		$used = [];
		foreach ($names as $path) {
			for ($dir = dirname($path); $dir !== '.'; $dir = dirname($dir)) $used[strtolower($dir)] = true;
		}
		// Reserve surviving assignments first, including across compiler restarts.
		$result = [];
		foreach ($names as $key => $path) {
			$old = $previous[$key] ?? null;
			if (!is_string($old) || isset($used[strtolower($old)])) continue;
			if ($old !== $path && !preg_match('~^' . preg_quote(substr($path, 0, -4), '~') . '_[1-9][0-9]*' . preg_quote(substr($path, -4), '~') . '$~D', $old)) continue;
			$result[$key] = $old;
			$used[strtolower($old)] = true;
		}
		foreach ($names as $key => $path) {
			if (isset($result[$key])) continue;
			$candidate = $path;
			for ($i = 1; isset($used[strtolower($candidate)]); ++$i) $candidate = substr($path, 0, -4) . '_' . $i . substr($path, -4);
			$result[$key] = $candidate;
			$used[strtolower($candidate)] = true;
		}
		return $result;
	}

	private static function component(string $value): string
	{
		$name = trim(substr(preg_replace('/[^A-Za-z0-9_.-]+/', '_', $value), 0, 160), '.');
		if ($name === '' || preg_match('/^(?:con|prn|aux|nul|com[1-9]|lpt[1-9])(?:\.|$)/i', $name)) return '_' . $name;
		return $name;
	}

	/** Generated quoted includes initially identify sibling artifacts in the emitter's private namespace.
	 * @param string[] $paths
	 */
	public static function includes(string $text, string $unit, array $paths /** array<string,string> */): string
	{
		return preg_replace_callback('/^#include "([A-Za-z0-9_.-]+\.hpp)"$/m', static function (array $match /** list<string> */) use ($unit, $paths): string {
			$target = $paths['units/' . $match[1]] ?? null;
			if ($target === null) return $match[0];
			$directory = dirname($unit);
			$include = $directory === '.' ? $target : Program_Loader::displacement($directory, $target);
			return '#include "' . $include . '"';
		}, $text);
	}
}
