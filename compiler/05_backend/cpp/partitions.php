<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Split only at emitter-owned definition boundaries. All parts include one source-private preamble. */
final class Cpp_Partitions
{
	/** Generated C++ literals escape NUL. Raw NUL delimits an internal line operand. */
	private const LINE = '/\x00L([0-9]+)\x00/';

	public static function literal_lines(string $definition): string
	{
		return str_contains($definition, "\0L") ? preg_replace(self::LINE, '$1', $definition) : $definition;
	}

	/** Reconstruct partition hints from the published manifest. */
	public static function restore(mixed $row): ?cpp_partition
	{
		if (!is_array($row)) return null;
		if (is_string($row['digest'] ?? null)) return new cpp_unsplit_partition($row['digest']);
		if (!is_string($row['header'] ?? null) || !is_array($row['files'] ?? null)
			|| !is_array($row['groups'] ?? []) || (isset($row['locations']) && !is_string($row['locations']))) return null;
		return new cpp_split_partition($row['header'], $row['files'], $row['groups'] ?? [], $row['locations'] ?? null);
	}

	/** Decode usable partition hints once at the manifest boundary. */
	public static function restore_plans(mixed $rows): array /** array<string,cpp_partition> */
	{
		$plans = [];
		if (is_array($rows)) {
			foreach ($rows as $source => $row) {
				$plan = self::restore($row);
				if ($plan !== null) $plans[$source] = $plan;
			}
		}
		return $plans;
	}

	/** Preserve existing groups and place new signatures in the lightest group.
	 * @param int[] $previous
	 * @param string[] $files
	 */
	public static function split(string $path, string $root, string &$unit, Cpp_Emitter $emitter,
		array $previous /** array<string,int> */, array &$files /** array<string,string> */): cpp_split_partition
	{
		$definitions = $emitter->partition_definitions;
		$keys = $emitter->partition_keys;
		$header = 'units/' . hash('sha256', "preamble\0" . $path) . '.hpp';
		$files[$header] = "#pragma once\n" . $emitter->partition_preamble;
		$weights = [0, 0, 0, 0];
		$groups = [];
		$sizes = [];
		foreach ($keys as $index => $key) {
			$key = hash('sha256', $key);
			$keys[$index] = $key;
			$size = strlen($definitions[$index]);
			$old = $previous[$key] ?? null;
			if (is_int($old) && $old >= 0 && $old < 4) {
				$groups[$key] = $old;
				$weights[$old] += $size;
			} else {
				$sizes[$key] = $size;
			}
		}
		arsort($sizes, \SORT_NUMERIC);
		foreach ($sizes as $key => $size) {
			$group = array_search(min($weights), $weights, true);
			$groups[$key] = $group;
			$weights[$group] += $size;
		}
		$bodies = $scopes = [[], [], [], []];
		$locations = '';
		foreach ($definitions as $index => $definition) {
			$group = isset($keys[$index]) ? $groups[$keys[$index]] : 3;
			if (str_contains($definition, "\0L")) {
				$id = $emitter->partition_names[$index] ?? "helper:$index";
				$table = 'scpp_lines_' . Cpp_Emitter::qualified_path($path . ':' . $id);
				$lines = [];
				$definition = preg_replace_callback(self::LINE, static function (array $match /** list<string> */) use (&$lines, $table): string {
					$slot = count($lines);
					$lines[] = $match[1];
					return $table . '[' . $slot . ']';
				}, $definition);
				$bodies[$group][] = 'extern const unsigned ' . $table . "[];\n";
				$locations .= 'extern const unsigned ' . $table . '[] = {' . implode(', ', $lines) . "};\n";
			}
			$scopes[$group][count($bodies[$group])] = $emitter->partition_scopes[$index] ?? '';
			$bodies[$group][] = $definition;
		}
		$names = [$header];
		foreach ($bodies as $group => $body) {
			$text = '#include "' . basename($header) . "\"\n" . Cpp_Emitter::namespace_body($root, Cpp_Emitter::join_scoped($body, $scopes[$group])->declaration);
			if ($group === 0) {
				$unit = $text;
			} else {
				$name = 'units/' . hash('sha256', "partition\0" . $group . "\0" . $path) . '.cpp';
				$names[] = $name;
				$files[$name] = $text;
			}
		}
		$location_file = null;
		if ($locations !== '') {
			$name = 'units/' . hash('sha256', "exception-lines\0" . $path) . '.cpp';
			$files[$name] = Cpp_Emitter::namespace_body($root, $locations);
			$names[] = $name;
			$location_file = $name;
		}
		return new cpp_split_partition($header, $names, $groups, $location_file);
	}
}
