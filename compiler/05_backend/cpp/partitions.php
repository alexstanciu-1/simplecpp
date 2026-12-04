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

	/** Preserve existing groups and place new signatures in the lightest group.
	 * @param int[] $previous
	 * @param string[] $files
	 * @return mixed[]
	 */
	public static function split(string $path, string $root, string &$unit, Cpp_Emitter $emitter,
		array $previous /** array<string,int> */, array &$files /** array<string,string> */): array /** array<string,mixed> */
	{
		$definitions = $emitter->partition_definitions;
		$keys = $emitter->partition_keys;
		$end = $root === '' ? '' : "}\n";
		$offset = strlen($unit) - count($definitions) + 1 - strlen($end);
		foreach ($definitions as $definition) $offset -= strlen(self::literal_lines($definition));
		$prefix = substr($unit, 0, $offset);
		$header = 'units/' . hash('sha256', "preamble\0" . $path) . '.hpp';
		$files[$header] = "#pragma once\n" . $prefix . $end;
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
		$bodies = ['', '', '', ''];
		$locations = '';
		foreach ($definitions as $index => $definition) {
			$group = isset($keys[$index]) ? $groups[$keys[$index]] : 3;
			if (str_contains($definition, "\0L")) {
				$id = $keys[$index] ?? "helper:$index";
				$table = 'scpp_lines_' . hash('sha256', $path . "\0" . $id);
				$lines = [];
				$definition = preg_replace_callback(self::LINE, static function (array $match) use (&$lines, $table): string {
					$slot = count($lines);
					$lines[] = $match[1];
					return $table . '[' . $slot . ']';
				}, $definition);
				$bodies[$group] .= 'extern const unsigned ' . $table . "[];\n";
				$locations .= 'extern const unsigned ' . $table . '[] = {' . implode(', ', $lines) . "};\n";
			}
			$bodies[$group] .= $definition . "\n";
		}
		$names = [$header];
		foreach ($bodies as $group => $body) {
			$text = '#include "' . basename($header) . "\"\n" . Cpp_Emitter::namespace_body($root, $body);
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
