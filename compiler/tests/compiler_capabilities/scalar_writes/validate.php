<?php
declare(strict_types=1);

namespace scpp\coverage;

/**
 * Pin the independent pilot scope so a dropped renderer cannot shrink its denominator.
 *
 * @param mixed[][] $cases
 */
function validate_inventory(array $cases): void
{
	$counts = [];
	foreach ($cases as $id => $case) {
		$prefix = explode('.', $id, 2)[0];
		$group = isset(BASELINE[$prefix]) ? 'baseline' : $prefix;
		$counts[$group] ??= [0, 0, 0];
		++$counts[$group][0];
		if ($case['reject'] !== '') ++$counts[$group][1];
		if ($case['error'] !== '') ++$counts[$group][2];
		check($case['source'] !== '' && !($case['reject'] !== '' && $case['error'] !== ''), "Invalid $id");
	}
	// Total, preparation diagnostics, checked runtime failures.
	$scope = [
		'baseline' => [702, 0, 0], 'scalar' => [1377, 261, 0], 'disabled' => [5, 5, 0],
		'mixed' => [144, 110, 0], 'capture' => [36, 4, 0], 'deny' => [144, 144, 0], 'replace' => [45, 0, 0],
		'lazy' => [72, 0, 0], 'consumed' => [12, 0, 0], 'checked' => [15, 0, 9],
		'missing' => [1, 0, 1], 'wrap' => [2, 0, 0], 'alias' => [2, 0, 1], 'rhs' => [4, 0, 1],
	];
	ksort($scope);
	ksort($counts);
	check($counts === $scope, 'Pilot scope drift ' . json_encode($counts));
}

/** Require an injected fault to trigger the expected validation error. */
function must_fail(\Closure $test, string $reason): void
{
	try {
		$test();
	} catch (\RuntimeException $error) {
		if (str_contains($error->getMessage(), $reason)) return;
		throw $error;
	}
	throw new \RuntimeException("Undetected fault $reason");
}

/**
 * Verify that the oracle catches deliberately corrupted write facts and outcomes.
 * @param mixed[][] $cases
 */
function self_test(array $cases): void
{
	must_fail(fn() => decision('integer', 'math', []), '0 decisions');
	must_fail(fn() => decision('integer', 'math', [...DECISIONS, ...DECISIONS]), '2 decisions');
	must_fail(fn() => validate_inventory(array_slice($cases, 1, null, true)), 'scope drift');
	$write = $cases['mixed.byte.int.+='];
	$other = $cases['mixed.int.byte.+='];
	$actual = ['stage' => 'lowered', 'parsed' => ['op' => 'add'], 'prepared' => $other['facts']];
	check(mismatch($write, $actual) === 'facts', 'Operand reversal');
	$reject = $cases['scalar.bool.local.++'];
	$diagnostic = ['stage' => 'prepare', 'parsed' => ['op' => 'increment', 'postfix' => true],
		'span' => [16, 21], 'diagnostic' => 'entry.phs:1:17: Unknown name'];
	check(mismatch($reject, $diagnostic) === 'diagnostic', 'Wrong rejection reason');
	$diagnostic['diagnostic'] = 'entry.phs:1:3: Unsupported update type';
	check(mismatch($reject, $diagnostic) === 'location', 'Wrong rejection location');
	check(verdict($write, null, 'llvm') === 'missing', 'Missing backend');
	check(verdict($cases['alias.failed'], [1, '9', "integer_cast_out_of_range\n"], 'cpp') === 'runtime', 'Missing RHS effect');
	check(verdict($cases['lazy.?int.local.present'], [0, 'R4', ''], 'cpp') === 'runtime', 'Eager fallback');
	check(verdict($write, ['blocked'], 'llvm') === 'blocked', 'Failed prerequisite');
	must_fail(fn() => verify_inputs($cases, [], 'stage'), 'Stale');
	echo "Pilot inventory and fault controls passed\n";
}

/**
 * Native runs only depend on admitted sources, profiles and process contracts.
 *
 * @param mixed[][] $cases
 * @return mixed[][]
 */
function inputs(array $cases, string $mode): array
{
	if ($mode === 'stage') return $cases;
	$inputs = [];
	foreach ($cases as $id => $case) {
		if ($case['reject'] === '') $inputs[$id] = [$case['source'] . $case['suffix'], $case['profile'], expected($case)];
	}
	return $inputs;
}

/**
 * @param mixed[][] $cases
 * @param mixed[][] $saved
 */
function verify_inputs(array $cases, array $saved, string $mode): void
{
	check(inputs($cases, $mode) === inputs($saved, $mode), "Stale $mode inputs");
}

/**
 * Content fingerprints for replay across worktrees and configured runtime publications.
 *
 * @return string[]
 */
function fingerprints(string $mode): array
{
	$root = dirname(__DIR__, 4);
	$paths = ['runtime/metadata/runtime.json', 'specs/compiler_scalars_v0_2.md', 'specs/integer_power.md',
		'specs/expression_evaluation.md', 'specs/namespaces_v0_2.md', 'specs/carrier_slice.md'];
	if ($mode !== 'stage') $paths[] = 'build/clang/libscpp_runtime.a';
	$hashes = [];
	foreach ($paths as $path) $hashes[$path] = hash_file('sha256', "$root/$path");
	$files = [];
	foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$root/compiler")) as $file) {
		$name = substr($file->getPathname(), strlen($root) + 1);
		if ($file->getExtension() !== 'php' || str_starts_with($name, 'compiler/tests/')) continue;
		$files[$name] = hash_file('sha256', $file->getPathname());
	}
	ksort($files);
	$hashes['compiler'] = hash('sha256', json_encode($files, JSON_THROW_ON_ERROR));
	$hashes['php'] = PHP_VERSION;
	return $hashes;
}

/**
 * Compare independently expanded rules with the earlier matrix, never seed from it.
 *
 * @param mixed[][] $cases
 */
function reconcile(array $cases): void
{
	$root = dirname(__DIR__, 4);
	$input = fopen("$root/specs/planning/compiler_capabilities/phs-conformance-matrix/cases-expected.tsv", 'r');
	$fields = fgetcsv($input, separator: "\t", escape: '');
	$names = ['int64' => 'int', 'uint8' => 'byte', 'float64' => 'float', 'bool' => 'bool'];
	$operators = array_flip(array_column(OPS, 1));
	$spellings = array_keys(OPS);
	$seen = [];
	$newly_admitted = 0;
	while (($values = fgetcsv($input, separator: "\t", escape: '')) !== false) {
		$row = array_combine($fields, $values);
		$left = $names[$row['left']] ?? null;
		if ($left === null) continue;
		if ($row['kind'] === 'compound') {
			$right = $names[$row['right']] ?? null;
			if ($right === null) continue;
			$op = $spellings[$operators[$row['operation']]];
			$id = $left === $right ? "scalar.$left.local.$op" : "mixed.$left.$right.$op";
		} elseif ($row['kind'] === 'update') {
			[$fixity, $context] = explode('/', $row['context']);
			$op = ($fixity === 'prefix' ? 'pre' : '') . $row['operation'];
			$id = $context === 'discarded' ? "scalar.$left.local.$op" : "capture.$left.$op";
		} else continue;
		check(isset($cases[$id]) && !isset($seen[$id]), "Unmapped or duplicate matrix key $id");
		$seen[$id] = true;
		$case = $cases[$id];
		// The earlier PHS matrix restricted captured updates to int64. E06 also admits byte and float.
		if ($row['kind'] === 'update' && $context === 'whole-RHS' && in_array($left, ['byte', 'float'], true)) {
			check($row['expected_stage'] === 'reject-prepare' && $case['reject'] === '', "Capture contract drift $id");
			++$newly_admitted;
		} else check($row['expected_stage'] === ($case['reject'] === '' ? 'admit' : 'reject-prepare'), "Admission drift $id");
		if ($row['kind'] === 'compound' && $case['reject'] === '') {
			$facts = [$row['expected_execution'], $row['expected_left_conversion'], $row['expected_right_conversion'], $row['expected_write_back']];
			check($facts === $case['facts']['compound'], "Conversion drift $id");
		}
	}
	fclose($input);
	check(count($seen) === 224, 'Incomplete core matrix intersection');
	check($newly_admitted === 8, 'Incomplete captured numeric updates');
	echo "216 unchanged decisions and 8 newly admitted captures against the earlier PHS matrix\n";
}

/** Check scalar identities and module requirements against the compiler's published registry. */
function check_publication(): void
{
	require_once __DIR__ . '/../../../boot.php';
	foreach (TYPES as $name => [, , , $identity, $profile]) {
		$module = $profile === 'numeric' ? 'runtime-numeric' : null;
		check(\scpp\compiler\type_registry::resolve($name)?->name === $identity, "Identity drift $name");
		check(\scpp\compiler\type_registry::required_module($name) === $module, "Profile drift $name");
	}
	echo "Nine scalar identities and module gates matched\n";
}
