<?php
declare(strict_types=1);

namespace scpp\coverage;

require_once __DIR__ . '/cases.php';
require_once __DIR__ . '/native.php';
require_once __DIR__ . '/validate.php';
require_once __DIR__ . '/plain.php';
require_once __DIR__ . '/carriers.php';
require_once __DIR__ . '/states.php';

/**
 * Assemble the selected witness partitions and reject duplicate identifiers.
 * @return mixed[][]
 */
function inventory(): array
{
	$cases = [];
	$input = '';
	foreach (baseline() as $id => $case) {
		check(!isset($cases[$id]), "Duplicate $id");
		$cases[$id] = $case;
		$input .= "$id\t" . $case['source'] . "\n";
	}
	check(count($cases) === 702 && hash('sha256', $input) === BASELINE_DIGEST, 'Baseline drift');
	foreach ([scalar_cases(), mixed_cases(), adjacent_cases(), boundary_cases(), denied_stores(), captured_cases()] as $partition) {
		foreach ($partition as $id => $case) {
			check(!isset($cases[$id]), "Duplicate $id");
			$cases[$id] = $case;
		}
	}
	validate_inventory($cases);
	return $cases;
}

/**
 * Identify the first disagreement in parsing, admission, diagnostics or prepared facts.
 * @param mixed[] $case
 * @param mixed[] $actual
 */
function mismatch(array $case, array $actual): string
{
	if (isset($actual['internal'])) return 'internal';
	if ($case['facts']) {
		$parse = array_intersect_key($case['facts'], ['op' => true, 'postfix' => true]);
		if (($actual['parsed'] ?? null) !== $parse) return 'parse';
	}
	if ($case['reject'] !== '') {
		if ($actual['stage'] !== 'prepare') return 'rejection-stage';
		if (isset($actual['span'])) {
			[$start, $end] = $actual['span'];
			if (!preg_match('/^entry\.phs:1:([0-9]+):/', $actual['diagnostic'] ?? '', $match)
				|| (int)$match[1] <= $start || (int)$match[1] > $end) return 'location';
		}
		return str_contains($actual['diagnostic'] ?? '', $case['reject']) ? '' : 'diagnostic';
	}
	if ($actual['stage'] !== 'lowered') return $actual['stage'];
	if ($case['facts'] && $actual['prepared'] !== $case['facts']) return 'facts';
	return '';
}

/**
 * @param mixed[] $case
 * @return array{int,string,string}
 */
function expected(array $case): array
{
	return $case['error'] === '' ? [0, $case['output'], ''] : [1, $case['output'], $case['error'] . "\n"];
}

/**
 * @param mixed[] $case
 * @param mixed[]|null $actual
 */
function verdict(array $case, ?array $actual, string $mode): string
{
	if ($actual === null) return 'missing';
	if ($mode === 'stage') return mismatch($case, $actual);
	if ($actual === ['blocked']) return 'blocked';
	return $actual === expected($case) ? '' : 'runtime';
}

/**
 * Summarize the observed outcomes and retain individual mismatches for replay.
 * @param mixed[][] $cases
 * @param mixed[][] $results
 */
function report(array $cases, array $results, string $mode, string $directory): int
{
	$failed = 0;
	$total = 0;
	$counts = [];
	check(!array_diff_key($results, $cases), 'Unknown observation');
	foreach ($cases as $id => $case) {
		if ($mode !== 'stage' && $case['reject'] !== '') {
			check(!isset($results[$id]), "Unexpected native result $id");
			continue;
		}
		$actual = $results[$id] ?? null;
		$reason = verdict($case, $actual, $mode);
		++$total;
		if ($reason !== '') {
			if (++$failed <= 8) echo "$id $reason ", json_encode($actual), "\n";
			$counts[$reason] = ($counts[$reason] ?? 0) + 1;
		}
	}
	echo "$directory $mode ", $total - $failed, "/$total ", json_encode($counts), "\n";
	return (int)($failed > 0);
}

$carrier = str_starts_with($argv[1] ?? '', '--carrier=') ? substr($argv[1], strlen('--carrier=')) : null;
$plain = ($argv[1] ?? null) === '--plain';
if ($plain || $carrier !== null) {
	array_splice($argv, 1, 1);
	--$argc;
}
$cases = match ($carrier) {
	null => $plain ? plain_inventory() : inventory(),
	'formation' => formation_cases(),
	'restricted' => restricted_cases(),
	'states' => state_table(),
	default => carrier_table($carrier),
};
$mode = $argv[1] ?? 'list';
if ($mode === 'list') {
	foreach ($cases as $id => $case) echo $id, "\t", $case['reject'] ?: 'admit', "\n";
	exit;
}
if ($mode === 'reconcile') {
	if ($carrier !== null) reconcile_carriers($carrier, $cases);
	elseif ($plain) reconcile_plain($cases, inventory());
	else reconcile($cases);
	check_publication();
	exit;
}
if ($mode === 'self-test') {
	if ($carrier !== null) test_carriers();
	elseif ($plain) test_plain($cases);
	else self_test($cases);
	exit;
}
if ($mode === 'review') {
	$targets = [2 => 'stage', 3 => 'cpp', 4 => 'llvm'];
	if ($carrier === 'restricted') $targets = [2 => 'stage'];
	check($argc === count($targets) + 2, 'review STAGE_DIR [CPP_DIR LLVM_DIR]');
	$status = 0;
	foreach ($targets as $index => $backend) {
		$dir = $argv[$index];
		check(is_dir("$dir/$backend-base") || $backend === 'stage', "Wrong backend $dir");
		$stamp = json_decode(file_get_contents("$dir/stamp.json"), true, flags: JSON_THROW_ON_ERROR);
		check($stamp === fingerprints($backend), "Changed compiler or contracts for $backend");
		$saved = json_decode(file_get_contents("$dir/expected.json"), true, flags: JSON_THROW_ON_ERROR);
		verify_inputs($cases, $saved, $backend);
		$results = json_decode(file_get_contents("$dir/results.json"), true, flags: JSON_THROW_ON_ERROR);
		$status |= report($cases, $results, $backend, $dir);
	}
	exit($status);
}
if (isset($argv[2])) {
	$id = $argv[2];
	check(isset($cases[$id]), "Unknown ID $id");
	if ($mode === 'cpp' || $mode === 'llvm') check($cases[$id]['reject'] === '', 'Expected rejection. Use stage');
	$cases = [$id => $cases[$id]];
}
if ($mode === 'emit' && count($cases) === 1) {
	echo $cases[$id]['source'] . $cases[$id]['suffix'] . "\n";
	exit;
}
check(in_array($mode, ['stage', 'cpp', 'llvm'], true), 'Expected list, emit ID, stage, cpp or llvm');
if ($carrier === 'restricted') check($mode === 'stage', 'All restricted destinations reject before lowering. Use stage');
$directory = '/tmp/scpp-writes-' . bin2hex(random_bytes(8));
check(mkdir($directory, 0700), 'Cannot create scratch directory');
file_put_contents("$directory/stamp.json", json_encode(fingerprints($mode), JSON_THROW_ON_ERROR));
file_put_contents("$directory/expected.json", json_encode($cases, JSON_THROW_ON_ERROR));
if ($mode === 'stage') {
	require_once __DIR__ . '/observe.php';
	$results = array_map(__NAMESPACE__ . '\\observe', $cases);
} else {
	$results = native_outcomes($cases, $directory, $mode);
}
file_put_contents("$directory/results.json", json_encode($results, JSON_THROW_ON_ERROR));
exit(report($cases, $results, $mode, $directory));
