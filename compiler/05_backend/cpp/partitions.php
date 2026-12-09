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

	/** Promote eligible units at the existing cold-size or edited-size threshold.
	 * @param array<string,mixed> $previous
	 * @param array<string,string> $files
	 * @return array<string,mixed>|null
	 */
	public static function plan(string $path, string $root, string &$unit, ?cpp_partition_source $source,
		array $previous, array &$files): ?array
	{
		if ($source === null || !$source->keys || strlen($unit) < self::MINIMUM_BYTES) return null;
		$digest = hash('sha256', $unit);
		if (strlen($unit) >= self::COLD_BYTES || isset($previous['groups'])
			|| (isset($previous['digest']) && $previous['digest'] !== $digest)) {
			return self::split($path, $root, $unit, $source, $previous['groups'] ?? [], $files);
		}
		return ['digest' => $digest];
	}

	/** Preserve existing groups and place new signatures in the lightest group.
	 * @param int[] $previous
	 * @param string[] $files
	 * @return mixed[]
	 */
	private static function split(string $path, string $root, string &$unit, cpp_partition_source $source,
		array $previous /** array<string,int> */, array &$files /** array<string,string> */): array /** array<string,mixed> */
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
		$bodies = $scopes = [[], [], [], []];
		$locations = '';
		foreach ($definitions as $index => $definition) {
			$group = isset($keys[$index]) ? $groups[$keys[$index]] : 3;
			if (str_contains($definition, "\0L")) {
				$id = $source->names[$index] ?? "helper:$index";
				$table = 'scpp_lines_' . Cpp_Emitter::qualified_path($path . ':' . $id);
				$lines = [];
				$definition = preg_replace_callback(self::LINE, static function (array $match) use (&$lines, $table): string {
					$slot = count($lines);
					$lines[] = $match[1];
					return $table . '[' . $slot . ']';
				}, $definition);
				$bodies[$group][] = 'extern const unsigned ' . $table . "[];\n";
				$locations .= 'extern const unsigned ' . $table . '[] = {' . implode(', ', $lines) . "};\n";
			}
			$scopes[$group][count($bodies[$group])] = $source->scopes[$index] ?? '';
			$bodies[$group][] = $definition;
		}
		$names = [$header];
		foreach ($bodies as $group => $body) {
			$text = '#include "' . basename($header) . "\"\n" . Cpp_Emitter::namespace_body($root, Cpp_Emitter::join_scoped($body, $scopes[$group]));
			if ($group === 0) {
				$unit = $text;
			} else {
				$name = 'units/' . hash('sha256', "partition\0" . $group . "\0" . $path) . '.cpp';
				$names[] = $name;
				$files[$name] = $text;
			}
		}
		$plan = ['header' => $header, 'files' => $names, 'groups' => $groups];
		if ($locations !== '') {
			$name = 'units/' . hash('sha256', "exception-lines\0" . $path) . '.cpp';
			$files[$name] = Cpp_Emitter::namespace_body($root, $locations);
			$plan['files'][] = $name;
			$plan['locations'] = $name;
		}
		return $plan;
	}
}
