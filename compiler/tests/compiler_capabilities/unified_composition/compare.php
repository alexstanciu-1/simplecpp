<?php

declare(strict_types=1);

// Compare completed runs by case identity. Matching totals can conceal two opposite regressions.
if ($argc !== 6) throw new InvalidArgumentException('Expected previous, forced, visible, shared and inline run directories');
[, $previous, $forced, $visible, $shared, $inline] = $argv;

/** @return list<string> Completed suite names in stable order. */
function reports(string $root): array
{
	$paths = glob("$root/*/results.csv") ?: throw new RuntimeException("No results in $root");
	return array_map(static fn(string $path) => basename(dirname($path)), $paths);
}

/**
 * Index by application identity and ignore only the varying directory of a source diagnostic.
 * @return array<string,list<string>>
 */
function entries(string $path, bool $diagnostics = true): array
{
	$stream = fopen($path,'r');
	$rows = [];
	while (($row = fgetcsv($stream, escape:'')) !== false) {
		$id = array_shift($row);
		if (!$id || isset($rows[$id])) throw new RuntimeException("Invalid or duplicate case $path $id");
		if ($diagnostics) {
			if (count($row) !== 2) throw new RuntimeException("Invalid status $path $id");
			// A descriptor failure cites both the demand and its declaration in the same source file.
			if (preg_match('~^.*?/main\.phs:~',$row[1],$match)) $row[1] = str_replace($match[0],'main.phs:',$row[1]);
		}
		$rows[$id] = $row;
	}
	fclose($stream);
	ksort($rows);
	return $rows;
}

$suites = reports($visible);
foreach ([$previous,$forced,$shared,$inline] as $dir) {
	if (reports($dir) !== $suites) throw new RuntimeException("Suite mismatch in $dir");
}
echo "suite,cases,before_shared,before_specialized,before_lowering_gap,shared,specialized,lowering_gap,rejected,unpublished,arity,forced_specialized,forced_lowering_gap\n";
foreach ($suites as $suite) {
	$current = entries("$visible/$suite/results.csv");
	$providers = entries("$visible/$suite/providers.csv",false);
	$before = entries("$previous/$suite/results.csv");
	$control = entries("$forced/$suite/results.csv");
	foreach ([$shared,$inline] as $dir) {
		if ($current !== entries("$dir/$suite/results.csv") || $providers !== entries("$dir/$suite/providers.csv",false))
			throw new RuntimeException("Different outcomes or physical projections in $dir/$suite");
	}
	if (!$current || array_keys($current) !== array_keys($before) || array_keys($current) !== array_keys($control))
		throw new RuntimeException("Different case identities in $suite");
	foreach ($current as $id => [$status]) {
		$prior = $before[$id][0];
		$forced_status = $control[$id][0];
		$valid = match ($status) {
			'shared' => (in_array($prior,['shared','specialized','lower'],true) || ($suite === 'basic' && $prior === 'arity'))
				&& in_array($forced_status,['specialized','lower'],true)
				&& (int)($providers[$id][0] ?? 0) > 0 && ($providers[$id][1] ?? null) === '0',
			'rejected','arity','unpublished' => $prior === $status && $forced_status === $status,
			default => false,
		};
		if (!$valid) throw new RuntimeException("Unexpected $suite/$id previous=$prior current=$status forced=$forced_status");
	}
	$b = array_count_values(array_column($before,0));
	$c = array_count_values(array_column($current,0));
	$f = array_count_values(array_column($control,0));
	fputcsv(STDOUT,[$suite,count($current),$b['shared']??0,$b['specialized']??0,$b['lower']??0,$c['shared']??0,
		$c['specialized']??0,$c['lower']??0,$c['rejected']??0,$c['unpublished']??0,$c['arity']??0,
		$f['specialized']??0,$f['lower']??0],escape:'');
}
