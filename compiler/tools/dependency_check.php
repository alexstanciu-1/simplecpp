<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Scan actual generator inputs and the selected publication, including newly created units. */
function dependency_sources(string $root, string $generated): \Generator
{
	foreach (['compiler', 'tools/api_generator', 'compiler/generated'] as $prefix) {
		$base = $prefix === 'compiler/generated' ? $generated : "$root/$prefix";
		$iterator = new \RecursiveDirectoryIterator($base, \FilesystemIterator::SKIP_DOTS);
		foreach (new \RecursiveIteratorIterator($iterator) as $entry) {
			$relative = str_replace('\\', '/', substr($entry->getPathname(), strlen($base) + 1));
			if ($prefix !== 'compiler/generated' && preg_match('~^(tests|examples|generated)/~', $relative)) continue;
			if (!preg_match('~\.php(?:\.tpl)?$~', $relative)) continue;
			$source = file_get_contents($entry->getPathname());
			if ($source === false) throw new \RuntimeException("Cannot inspect $prefix/$relative");
			yield "$prefix/$relative" => $source;
		}
	}
}

/** Expand a shared rationale without losing the exact declaration, rule or count. @param list<array<string,mixed>> $rows */
function dependency_reviews(array $rows /** list<array<string,mixed>> */): \Generator
{
	foreach ($rows as $row) {
		if (!array_key_exists('sites', $row)) {
			yield $row;
			continue;
		}
		$sites = $row['sites'];
		unset($row['sites']);
		if (array_intersect_key($row, array_flip(['scope', 'rule', 'reference', 'references', 'count']))
			|| !is_array($sites) || !$sites || !array_is_list($sites)) throw new \RuntimeException('Invalid dependency group');
		foreach ($sites as $site) {
			if (!is_array($site) || !array_is_list($site) || count($site) !== 3 || !is_array($site[2])) {
				throw new \RuntimeException('Expected declaration, rule and reference counts');
			}
			yield $row + ['scope'=>$site[0], 'rule'=>$site[1], 'references'=>$site[2]];
		}
	}
}

/** @return array<string,int> Reviewed occurrence limits by dependency. */
function dependency_exceptions(string $path, bool $strict = false): array /** array<string,int> */
{
	$policy = json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
	$allowed = [];
	foreach (dependency_reviews($policy['exceptions']) as $row) {
		if ($strict && ($row['category'] ?? null) === 'transition') continue;
		foreach (['file', 'scope', 'rule', 'reason', 'contract', 'fixture'] as $field) {
			if (!is_string($row[$field] ?? null) || trim($row[$field]) === '') throw new \RuntimeException("Missing $field");
		}
		if (isset($row['references']) && (isset($row['reference']) || isset($row['count']))) {
			throw new \RuntimeException('Ambiguous dependency exception');
		}
		$references = $row['references'] ?? [($row['reference'] ?? '') => $row['count'] ?? null];
		if (!is_array($references) || !$references) throw new \RuntimeException('Missing references');
		foreach ($references as $reference => $count) {
			if (!is_string($reference) || trim($reference) === '') throw new \RuntimeException('Missing reference');
			$key = implode("\t", [$row['file'], $row['scope'], $row['rule'], $reference]);
			if (isset($allowed[$key]) || !in_array($row['category'], $policy['categories'], true)
				|| !is_int($count) || $count < 1) throw new \RuntimeException("Invalid dependency exception $key");
			$allowed[$key] = $count;
		}
	}
	return $allowed;
}

/** Compare one dependency family across compiler inputs and the selected generated catalog.
 * @param string[] $arguments
 */
function check_dependencies(string $family, \Closure $sites, array $arguments /** list<string> */): int /** int32 */
{
	$root = dirname(__DIR__, 2);
	$generated = "$root/compiler/generated";
	$mode = 'check';
	foreach ($arguments as $argument) {
		if (str_starts_with($argument, '--generated=')) $generated = rtrim(substr($argument, 12), '/\\');
		elseif (in_array($argument, ['--inventory', '--remaining', '--strict'], true)) $mode = $argument;
		else throw new \InvalidArgumentException("Unknown option $argument");
	}
	if (!is_file("$generated/types/registry.php")) throw new \RuntimeException("Publish the compiler catalog first in $generated");
	$allowed = dependency_exceptions(__DIR__ . '/' . $family . '_dependency_policy.json', $mode === '--strict');
	$remaining = [];
	$files = 0;
	foreach (dependency_sources($root, $generated) as $file => $source) {
		++$files;
		foreach ($sites($source) as [$line, $scope, $rule, $reference]) {
			$key = implode("\t", [$file, $scope, $rule, $reference]);
			if ($mode === '--inventory') echo "$line\t$key\n";
			if (($allowed[$key] ?? 0) > 0) {
				--$allowed[$key];
				continue;
			}
			$remaining[$key][] = $line;
		}
	}
	if ($mode === '--inventory') return 0;
	ksort($remaining);
	if ($mode === '--remaining') {
		foreach ($remaining as $key => $lines) echo count($lines), "\t$key\n";
		return 0;
	}
	$limits = [];
	if ($mode !== '--strict') {
		foreach (file(__DIR__ . '/' . $family . '_dependency_debt.tsv', FILE_IGNORE_NEW_LINES) as $row) {
			[$count, $key] = explode("\t", $row, 2);
			if (isset($limits[$key]) || !ctype_digit($count) || (int)$count < 1) throw new \RuntimeException("Invalid debt $row");
			$limits[$key] = (int)$count;
		}
	}
	$errors = 0;
	foreach ($remaining as $key => $lines) {
		foreach (array_slice($lines, $limits[$key] ?? 0) as $line) {
			++$errors;
			fwrite(STDERR, "Unreviewed $family dependency at line $line\t$key\n");
		}
	}
	foreach ([$limits, $allowed] as $i => $entries) {
		foreach ($entries as $key => $count) {
			if (str_starts_with($key, 'compiler/generated/')) continue;
			if ($count > ($i ? 0 : count($remaining[$key] ?? []))) {
				++$errors;
				fwrite(STDERR, "Retire unused dependency allowance\t$key\n");
			}
		}
	}
	echo "Inspected $files PHP units and templates, ", array_sum(array_map('count', $remaining)), " migration sites, $errors errors\n";
	return (int)($errors !== 0);
}
