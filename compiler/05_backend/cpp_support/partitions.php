<?php

declare(strict_types=1);
namespace scpp\compiler;

/** A source-private preamble and whole definitions ready for native partitioning. */
final readonly class cpp_partition_source
{
	/**
	 * @param list<string> $definitions
	 * @param array<int,string> $keys Stable signature keys for independently assignable definitions.
	 * @param array<int,string> $scopes Definition namespaces relative to the application scope.
	 * @param array<int,string> $names Definition identities used for exception locations.
	 */
	public function __construct(public string $preamble, public array $definitions, public array $keys,
		public array $scopes = [], public array $names = [])
	{
	}
}

/** Split only at emitter-owned definition boundaries. All parts include one source-private preamble. */
final class Cpp_Partitions
{
	public const int MINIMUM_BYTES = 131072;
	private const int COLD_BYTES = 262144;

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

	/**
	 * Decode usable partition hints once at the manifest boundary.
	 *
	 * @return cpp_partition[]
	 */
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

	/** Promote eligible units at the existing cold-size or edited-size threshold.
	 * @param array<string,mixed> $previous
	 * @param array<string,string> $files
	 * @return array<string,mixed>|null
	 */
	public static function plan(string $path, string $root, string &$unit, ?cpp_partition_source $source,
		?cpp_partition $previous, array &$files): ?cpp_partition
	{
		if ($source === null || !$source->keys || strlen($unit) < self::MINIMUM_BYTES) return null;
		$digest = hash('sha256', $unit);
		if (strlen($unit) >= self::COLD_BYTES || $previous instanceof cpp_split_partition
			|| ($previous instanceof cpp_unsplit_partition && $previous->digest !== $digest)) {
			return self::split($path, $root, $unit, $source, $previous instanceof cpp_split_partition ? $previous->groups : [], $files);
		}
		return new cpp_unsplit_partition($digest);
	}

	/** Preserve existing groups and place new signatures in the lightest group.
	 * @param int[] $previous
	 * @param string[] $files
	 */
	private static function split(string $path, string $root, string &$unit, cpp_partition_source $source,
		array $previous /** array<string,int> */, array &$files /** array<string,string> */): cpp_split_partition
	{
		$definitions = $source->definitions;
		$keys = $source->keys;
		$header = 'units/' . hash('sha256', "preamble\0" . $path) . '.hpp';
		$files[$header] = "#pragma once\n" . $source->preamble;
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
		$bodies = [[], [], [], []];
		$locations = '';
		foreach ($definitions as $index => $definition) {
			$group = isset($keys[$index]) ? $groups[$keys[$index]] : 3;
			if (str_contains($definition, "\0L")) {
				$id = $source->names[$index] ?? "helper:$index";
				$table = 'scpp_lines_' . Cpp_Identifier::qualified_path($path . ':' . $id);
				$lines = [];
				$definition = preg_replace_callback(self::LINE, static function (array $match /** list<string> */) use (&$lines, $table): string {
					$slot = count($lines);
					$lines[] = $match[1];
					return $table . '[' . $slot . ']';
				}, $definition);
				$bodies[$group][] = new cpp_scoped_declaration('', 'extern const unsigned ' . $table . "[];\n");
				$locations .= 'extern const unsigned ' . $table . '[] = {' . implode(', ', $lines) . "};\n";
			}
			$bodies[$group][] = new cpp_scoped_declaration($source->scopes[$index] ?? '', $definition);
		}
		$names = [$header];
		foreach ($bodies as $group => $body) {
			$text = '#include "' . basename($header) . "\"\n" . Cpp_Namespace::body($root, Cpp_Namespace::join($body)->declaration);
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
			$files[$name] = Cpp_Namespace::body($root, $locations);
			$names[] = $name;
			$location_file = $name;
		}
		return new cpp_split_partition($header, $names, $groups, $location_file);
	}
}
