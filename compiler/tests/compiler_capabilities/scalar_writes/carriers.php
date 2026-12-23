<?php
declare(strict_types=1);

namespace scpp\coverage;

// Reviewed PHS publication snapshot. Keep availability independent of admission.
// See carrier_slice.md, error_values_and_take.md and compiler_scalars_v0_2.md.
const PROTOCOLS = ['result', 'result_or_false', 'result_or_bool'];
const UNPUBLISHED_NULLABLE = [];
const NO_RESULT_WRITE = 'A result local can only be initialized once';
const NO_IMPLICIT_RESULT = 'Extract the result payload with take or an explicit cast';
const NOT_NULLABLE = 'Coalescing assignment requires a published nullable carrier';
const SENTINEL_OVERLAP = 'Boolean payload overlaps the result sentinel';
const CARRIER_OPS = OPS + ['??=' => ['lazy', 'coalesce', '']];

function shape(string $type, bool $nullable, string $protocol): string
{
	$payload = ($nullable ? '?' : '') . $type;
	return $protocol === '' ? $payload : "$protocol<$payload>";
}

/** Classify the written shape before looking at any operation or destination. */
function formation(string $type, bool $nullable, string $protocol): string
{
	if ($nullable && in_array($type, UNPUBLISHED_NULLABLE, true)) return 'unpublished';
	if ($type === 'bool' && in_array($protocol, ['result_or_false', 'result_or_bool'], true)) return 'restricted';
	return 'available';
}

/** Enumerate the payload, presence and result protocol axes independently of destination storage. */
function shapes(): \Generator
{
	foreach (TYPES as $type => $_) {
		foreach ([false, true] as $nullable) {
			foreach (['', ...PROTOCOLS] as $protocol) {
				yield shape($type, $nullable, $protocol) => [$type, $nullable, $protocol];
			}
		}
	}
}

/**
 * Build formation probes independently of the operations that consume each carrier.
 * @return mixed[][]
 */
function formation_cases(): array
{
	$cases = [];
	foreach (shapes() as $name => [$type, $nullable, $protocol]) {
		$status = formation($type, $nullable, $protocol);
		$reason = match ($status) {
			'available' => '',
			'unpublished' => "Unavailable runtime specialization: nullable<$type>",
			'restricted' => SENTINEL_OVERLAP,
		};
		$value = TYPES[$type][2];
		$source = "function produce(): $name { return $value; } \$r = produce();";
		$cases["$status.$name"] = witness($source, '', reject: $reason, profile: TYPES[$type][4]);
	}
	check(count($cases) === 72, 'Incomplete formation table');
	return $cases;
}

/**
 * Whole-value conversion permissions are independent of eager operator projection.
 *
 * @return array{string,?string}
 */
function store_answer(string $left, bool $optional, string $right, bool $wrapped, string $protocol, bool $lazy): array
{
	if ($lazy && !$optional) return [NOT_NULLABLE, null];
	if ($protocol !== '') return [NO_IMPLICIT_RESULT, null];
	if ($left !== $right) {
		return ['Unsupported implicit conversion from ' . TYPES[$right][3] . ' to ' . TYPES[$left][3], null];
	}
	if ($optional === $wrapped) return ['', 'identity'];
	return ['', $optional ? 'identity|wrap' : 'extract|identity'];
}

/**
 * Derive admission and prepared conversions from the carrier rules for a single write.
 * @return array{string,mixed[]}
 */
function carrier_facts(string $left, bool $optional, string $right, bool $wrapped, string $protocol, string $op): array
{
	[$group, $operator] = CARRIER_OPS[$op];
	$facts = ['op' => $operator];
	if ($group === 'step') {
		$facts['postfix'] = !str_starts_with($op, 'pre');
		return [$left === 'bool' ? REASONS['reject-step'] : '', $facts];
	}
	if ($group === 'store' || $group === 'lazy') {
		[$reject, $conversion] = store_answer($left, $optional, $right, $wrapped, $protocol, $group === 'lazy');
		if ($conversion !== null) $facts['right'] = $conversion;
		return [$reject, $facts];
	}
	$answer = eager_answer($left, $right, $group);
	if ($answer === null) return [COMPOUND, $facts];
	if ($optional) {
		$answer[1] = 'extract|' . $answer[1];
		$answer[3] .= '|wrap';
	}
	// A protocol check precedes the payload's independent presence check.
	if ($wrapped) $answer[2] = 'extract|' . $answer[2];
	if ($protocol !== '') $answer[2] = 'result|' . $answer[2];
	$facts['compound'] = $answer;
	return ['', $facts];
}

function carrier_slot(string $type, bool $optional, string $slot): string
{
	if (!$optional) return observe_slot($type, $slot);
	return ' if (isset(' . $slot . ')) {' . observe_slot($type, '(' . $slot . ' ?? ' . TYPES[$type][2] . ')')
		. ' } else { echo "N"; }';
}

/**
 * Render a carrier write and its expected observations in the chosen destination.
 * @return mixed[]
 */
function carrier_write(string $place, string $left, bool $optional, string $right,
	bool $wrapped, string $protocol, string $op, int $index): array
{
	[$reject, $facts] = carrier_facts($left, $optional, $right, $wrapped, $protocol, $op);
	if ($reject === NOT_NULLABLE && $place === 'ref') {
		$reject = 'Coalescing assignment requires a plain local or writable scalar parameter statement';
	}
	$target = shape($left, $optional, '');
	$initial = TYPES[$left][1];
	$output = CARRIER_OPS[$op][2];
	$helper = '';
	if (CARRIER_OPS[$op][0] !== 'step') {
		$name = shape($right, $wrapped, $protocol);
		$value = TYPES[$right][2];
		if (isset($facts['compound'])) {
			[$a, $b, $output] = ($left === 'float' ? FLOAT_EXAMPLES : INTEGER_EXAMPLES)[$op];
			$initial = literal($left, $a);
			$value = literal($right, $b);
		} elseif ($op === '=' || $op === '??=') {
			if ($op === '??=' && $optional) $initial = 'null';
			$output = $left === 'bool' ? 'true' : '2';
		}
		$helper = " function operand(): $name { echo \"R\"; return $value; }";
		$output = 'R' . $output;
	}
	[$source, $slot] = render($target, $place, $initial, $op, 'operand()', $index);
	$profile = TYPES[$left][4] === 'numeric' || TYPES[$right][4] === 'numeric' ? 'numeric' : 'base';
	return witness($source . $helper, $reject === '' ? $output : '', reject: $reject, profile: $profile,
		facts: $facts, suffix: carrier_slot($left, $optional, $slot));
}

/**
 * Enumerate one place per process. Track the full excluded product without rendering ill-formed operations.
 *
 * @return mixed[][]
 */
function carrier_table(string $place): array
{
	check(in_array($place, PLACES, true), "Unknown destination $place");
	$rows = [];
	$counts = ['available' => 0, 'unpublished' => 0, 'restricted' => 0];
	$index = (array_search($place, PLACES, true) + 1) * 100000;
	foreach (shapes() as $target => [$left, $optional, $owner]) {
		if ($owner !== '') continue;
		$lhs = formation($left, $optional, '');
		foreach (CARRIER_OPS as $op => [$group]) {
			$operands = $group === 'step' ? ['unary' => [$left, false, '']] : shapes();
			foreach ($operands as $name => [$right, $wrapped, $protocol]) {
				$rhs = formation($right, $wrapped, $protocol);
				$status = $rhs === 'restricted' ? $rhs : ($lhs !== 'available' ? $lhs : $rhs);
				++$counts[$status];
				if ($status !== 'available') continue;
				$id = "$place.$target.$name.$op";
				check(!isset($rows[$id]), "Duplicate $id");
				$rows[$id] = carrier_write($place, $left, $optional, $right, $wrapped, $protocol, $op, $index++);
			}
		}
	}
	check($counts === ['available' => 17208, 'unpublished' => 0, 'restricted' => 1008], json_encode($counts));
	check(count(array_filter($rows, fn(array $row): bool => $row['reject'] === '')) === 8742, 'Native denominator drift');
	return $rows;
}

/**
 * Ineligible destinations are checked at their owning declaration or first invalid write.
 *
 * @return mixed[][]
 */
function restricted_cases(): array
{
	$cases = [];
	foreach (shapes() as $name => [$type, $nullable, $protocol]) {
		if ($protocol === '' || formation($type, $nullable, $protocol) !== 'available') continue;
		$profile = TYPES[$type][4];
		$value = TYPES[$type][2];
		$init = "\$v $name = $value; ";
		foreach (CARRIER_OPS as $op => [$group]) {
			$write = match ($op) {
				'++', '--' => "\$v$op;", 'pre++', 'pre--' => substr($op, 3) . '$v;',
				default => "\$v $op $value;",
			};
			$cases["result.$name.$op"] = witness($init . $write, '', reject: NO_RESULT_WRITE, profile: $profile);
		}
		$scalar = $type === 'bool' ? 'false' : '1';
		foreach (['struct' => "struct A { public $name \$v; }", 'class' => "class A { public $name \$v; }",
			'static' => "class A { public static $name \$v = $scalar; }"] as $kind => $source) {
			$cases["$kind.$name"] = witness($source, '', reject: 'Result protocols cannot be stored', profile: $profile);
		}
		$cases["ref.$name"] = witness("function f($name &\$v): void {}", '', reject: 'Result parameters are unavailable', profile: $profile);
		$cases["global.$name"] = witness("global \$v $name = $scalar;", '', reject: 'Unsupported namespace-global storage type', profile: $profile);
	}
	check(count($cases) === 50 * 23, 'Incomplete result destination coverage');
	return $cases;
}

/**
 * Relate the plain subset by semantic ID, independently of generated namespace spelling.
 *
 * @param mixed[][] $cases
 */
function reconcile_carriers(string $partition, array $cases): void
{
	if ($partition === 'formation') {
		$groups = ['unpublished' => 0];
		foreach (array_keys($cases) as $key) {
			$kind = explode('.', $key)[0];
			$groups[$kind] = ($groups[$kind] ?? 0) + 1;
		}
		ksort($groups);
		check($groups === ['available' => 68, 'restricted' => 4, 'unpublished' => 0], 'Formation scope drift');
	} elseif ($partition === 'restricted') {
		check(count(array_filter($cases, fn(array $case): bool => $case['reject'] !== '')) === 1150,
			'Result write or storage restriction lost');
	} elseif ($partition === 'states') {
		$pilot = inventory();
		foreach (['int', 'byte', 'float'] as $type) {
			foreach (['++' => 'SLOT++', '--' => 'SLOT--', 'pre++' => '++SLOT', 'pre--' => '--SLOT'] as $step => $expression) {
				check(expected($cases["used.local.$type.$expression"]) === expected($pilot["consumed.$type.$step"]),
					"Changed consumed step outcome $type $step");
			}
		}
	} else {
		$count = 0;
		foreach (plain_inventory() as $id => $plain) {
			if (!str_starts_with($id, "$partition.")) continue;
			foreach (['profile', 'reject', 'facts', 'output', 'error'] as $key) {
				check($cases[$id][$key] === $plain[$key], "Changed plain obligation $id $key");
			}
			++$count;
		}
		check($count === 1089, 'Incomplete plain overlap');
	}
	echo "Reconciled $partition\n";
}

/** Check the carrier inventory against its expected partitions and fault controls. */
function test_carriers(): void
{
	foreach (['int8', 'int16'] as $type) {
		foreach (['', ...PROTOCOLS] as $protocol) {
			check(formation($type, true, $protocol) === 'available', 'Missing ' . shape($type, true, $protocol));
		}
	}
	check(formation('bool', true, 'result_or_bool') === 'restricted', 'Sentinel overlap');
	check(formation('int8', false, 'result') === 'available', 'Authored result eligibility');
	check(store_answer('int', true, 'int', true, 'result', true)[0] === NO_IMPLICIT_RESULT, 'Lazy result extraction');
	[$reject, $facts] = carrier_facts('byte', true, 'int', true, 'result', '+=');
	check($reject === '' && $facts['compound'] === ['int64', 'extract|integer_widen', 'result|extract|identity',
		'integer_checked|wrap'], 'Nested projection lost a layer');
	$states = state_table();
	$absent = $states['active.local.result<?int>.absent'];
	$failed = $states['active.local.result<?int>.error'];
	check(verdict($absent, expected($failed), 'cpp') === 'runtime', 'Failure and successful absence collapsed');
	check(verdict($states['before.ref'], [1, 'RN', "carrier_no_value\n"], 'llvm') === 'runtime', 'Eager RHS');
	check(verdict($states['alias.overflow'], [1, 'R255', "integer_cast_out_of_range\n"], 'cpp') === 'runtime', 'Lost mutation');
	echo "Carrier fault controls passed\n";
}
