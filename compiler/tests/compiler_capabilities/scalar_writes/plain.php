<?php
declare(strict_types=1);

namespace scpp\coverage;

// Ordered domain from compiler_scalars_v0_2.md (optional integer activation,
// numeric power and remainder), integer_power.md and numeric_module.md.
// Distinct unsigned widths have no common domain. Power and counts are independent.
const INTEGER_DOMAINS = [
	'int' => 'signed', 'int8' => 'signed', 'int16' => 'signed', 'int32' => 'signed',
	'byte' => 'unsigned', 'uint16' => 'unsigned', 'uint32' => 'unsigned',
];
// Rows describe relationships, columns describe independent operation families.
const EAGER_GROUPS = ['math', 'power', 'bits', 'shift', 'append'];
const EAGER_RULES = [
	'equal-integer' => ['same', 'wide', 'same', 'same', 'deny'],
	'promoted-integer' => ['wide', 'wide', 'wide', 'same', 'deny'],
	'different-unsigned' => ['deny', 'wide', 'deny', 'same', 'deny'],
	'float-integer' => ['floating', 'same', 'deny', 'deny', 'deny'],
	'integer-float' => ['deny', 'deny', 'deny', 'deny', 'deny'],
	'float-float' => ['same', 'same', 'deny', 'deny', 'deny'],
	'boolean-operand' => ['deny', 'deny', 'deny', 'deny', 'deny'],
];

// Each column is a source value or canonical printed result. No host arithmetic oracle.
// Integer division truncates. The two bit patterns overlap and each has a unique bit.
const INTEGER_EXAMPLES = [
	'+=' => ['11', '3', '14'], '-=' => ['11', '3', '8'], '*=' => ['11', '3', '33'],
	'/=' => ['11', '3', '3'], '%=' => ['11', '3', '2'], '**=' => ['3', '3', '27'],
	'&=' => ['10', '3', '2'], '|=' => ['10', '3', '11'], '^=' => ['10', '3', '9'],
	'<<=' => ['10', '3', '80'], '>>=' => ['10', '3', '1'],
];
const FLOAT_EXAMPLES = [
	'+=' => ['10.5', '2', '12.5'], '-=' => ['10.5', '2', '8.5'], '*=' => ['10.5', '2', '21'],
	'/=' => ['10.5', '2', '5.25'], '%=' => ['10.5', '2', '0.5'], '**=' => ['2.5', '2', '6.25'],
];

/** Classify operand relationships for the eager conversion rules. */
function relationship(string $left, string $right): string
{
	if ($left === 'bool' || $right === 'bool') return 'boolean-operand';
	if ($left === 'float') return $right === 'float' ? 'float-float' : 'float-integer';
	if ($right === 'float') return 'integer-float';
	if ($left === $right) return 'equal-integer';
	if (INTEGER_DOMAINS[$left] === 'unsigned' && INTEGER_DOMAINS[$right] === 'unsigned') return 'different-unsigned';
	return 'promoted-integer';
}

/**
 * Return execution, old-value conversion, RHS conversion and write-back.
 *
 * @return string[]|null
 */
function eager_answer(string $left, string $right, string $group): ?array
{
	$row = EAGER_RULES[relationship($left, $right)];
	$rule = array_combine(EAGER_GROUPS, $row)[$group];
	return match ($rule) {
		'deny' => null,
		'same' => [TYPES[$left][3], 'identity', 'identity', 'identity'],
		'floating' => ['float64', 'identity', 'numeric_floating', 'identity'],
		'wide' => ['int64', $left === 'int' ? 'identity' : 'integer_widen',
			$right === 'int' ? 'identity' : 'integer_widen', $left === 'int' ? 'identity' : 'integer_checked'],
	};
}

/** Render a literal that exercises the requested scalar representation. */
function literal(string $type, string $number): string
{
	return match (TYPES[$type][0]) {
		'narrow' => "($type)$number",
		'integer' => $number,
		'floating' => str_contains($number, '.') ? $number : "$number.0",
		'boolean' => throw new \LogicException('Boolean arithmetic example'),
	};
}

/**
 * Build one write with the admission, conversion and runtime outcomes predicted by the table.
 * @return mixed[]
 */
function plain_case(string $left, ?string $right, string $op, string $place, int $index): array
{
	[$group, $operator, $output] = OPS[$op];
	$facts = ['op' => $operator];
	$reject = '';
	$initial = TYPES[$left][1];
	$rhs = '';
	$helper = '';
	if ($right === null) {
		check($group === 'step', 'Missing RHS');
		$facts['postfix'] = !str_starts_with($op, 'pre');
		if ($left === 'bool') $reject = REASONS['reject-step'];
	} else {
		$value = TYPES[$right][2];
		if ($group === 'store') {
			if ($left === $right) {
				$facts['right'] = 'identity';
				if ($left === 'bool') $output = 'true';
			} else {
				$reject = 'Unsupported implicit conversion from ' . TYPES[$right][3] . ' to ' . TYPES[$left][3];
			}
		} else {
			$answer = eager_answer($left, $right, $group);
			if ($answer === null) $reject = COMPOUND;
			else {
				$facts['compound'] = $answer;
				[$a, $b, $output] = ($left === 'float' ? FLOAT_EXAMPLES : INTEGER_EXAMPLES)[$op];
				$initial = literal($left, $a);
				$value = literal($right, $b);
			}
		}
		$rhs = 'operand()';
		$helper = " function operand(): $right { echo \"R\"; return $value; }";
		$output = 'R' . $output;
	}
	$profile = TYPES[$left][4] === 'numeric' || ($right !== null && TYPES[$right][4] === 'numeric') ? 'numeric' : 'base';
	[$source, $slot] = render($left, $place, $initial, $op, $rhs, $index);
	return witness($source . $helper, $reject === '' ? $output : '', reject: $reject,
		profile: $profile, facts: $facts, suffix: observe_slot($left, $slot));
}

/**
 * Enumerate from the input axes before applying admission. No operator can disappear on rejection.
 *
 * @return mixed[][]
 */
function plain_inventory(): array
{
	$cases = [];
	foreach (PLACES as $place) {
		$counts = ['store' => 0, 'compound' => 0, 'step' => 0];
		foreach (TYPES as $left => $_) {
			foreach (OPS as $op => [$group]) {
				$kind = match ($group) {
					'store', 'step' => $group,
					default => 'compound'
				};
				foreach ($kind === 'step' ? [null] : array_keys(TYPES) as $right) {
					$id = "$place.$left." . ($right ?? 'unary') . ".$op";
					check(!isset($cases[$id]), "Duplicate $id");
					$cases[$id] = plain_case($left, $right, $op, $place, count($cases));
					++$counts[$kind];
				}
			}
		}
		check($counts === ['store' => 81, 'compound' => 972, 'step' => 36], "Incomplete $place domain");
	}
	check(count($cases) === 9801, 'Plain write inventory drift');
	validate_plain($cases);
	return $cases;
}

/**
 * Independently count the allowed shapes at each place, including the denied complements.
 *
 * @param mixed[][] $cases
 */
function validate_plain(array $cases): void
{
	$counts = [];
	foreach ($cases as $id => $case) {
		[$place, $left, $right, $op] = explode('.', $id, 4);
		check(isset(TYPES[$left], OPS[$op]), "Unknown axis in $id");
		$group = OPS[$op][0];
		check($group === 'step' ? $right === 'unary' : isset(TYPES[$right]), "Invalid arity $id");
		$counts[$place][$group] ??= [0, 0];
		++$counts[$place][$group][(int)($case['reject'] !== '')];
	}
	// [admitted, rejected] per destination. Power does not require an unsigned common type.
	$partition = [
		'store' => [9, 72], 'math' => [255, 150], 'power' => [57, 24],
		'bits' => [129, 114], 'shift' => [98, 64], 'step' => [32, 4], 'append' => [0, 81],
	];
	ksort($partition);
	check(count($counts) === 9, 'Expected nine destinations');
	foreach (PLACES as $place) {
		$actual = $counts[$place] ?? [];
		ksort($actual);
		check($actual === $partition, "Plain scope drift $place");
	}
}

/**
 * Compare shared semantic obligations without imposing pilot inputs on new witnesses.
 *
 * @param mixed[][] $cases
 * @param mixed[][] $pilot
 */
function reconcile_plain(array $cases, array $pilot): void
{
	$matches = [];
	$names = array_flip(array_column(TYPES, 3));
	$spellings = array_keys(TYPES);
	foreach ($pilot as $id => $case) {
		$parts = explode('.', $id, 4);
		switch ($parts[0]) {
			case 'scalar':
				[, $left, $place, $op] = $parts;
				$right = OPS[$op][0] === 'step' ? 'unary' : $left;
				break;
			case 'mixed':
				[, $left, $right, $op] = $parts;
				$place = 'local';
				break;
			case 'deny':
				[, $from, $to, $place] = $parts;
				$left = $spellings[$names[$to]];
				$right = $spellings[$names[$from]];
				$op = '=';
				break;
			default:
				continue 2;
		}
		$key = "$place.$left.$right.$op";
		check(isset($cases[$key]) && !isset($matches[$key]), "Pilot mapping error $id");
		$matches[$key] = true;
		foreach (['facts', 'profile', 'reject'] as $field) {
			check($cases[$key][$field] === $case[$field], "Pilot $field disagreement $id");
		}
	}
	check(count($matches) === 1665, 'Incomplete pilot intersection');
	echo "1,665 plain write decisions agree with the pilot\n";
}

/**
 * Exercise the plain write oracle with deliberate changes to expected decisions.
 * @param mixed[][] $cases
 */
function test_plain(array $cases): void
{
	must_fail(fn() => validate_plain(array_slice($cases, 1, null, true)), 'scope drift');
	foreach (PLACES as $place) {
		$stem = "$place.uint16.byte.";
		check($cases[$stem . '+=']['reject'] === COMPOUND, 'Unsigned common domain');
		check($cases[$stem . '**=']['facts']['compound'] === ['int64', 'integer_widen', 'integer_widen', 'integer_checked'], 'Power widening');
		check($cases[$stem . '<<=']['facts']['compound'] === ['uint16', 'identity', 'identity', 'identity'], 'Independent shift count');
		check(verdict($cases[$stem . '<<='], [0, 'RR80', ''], 'cpp') === 'runtime', 'Repeated RHS');
		check(verdict($cases["$place.byte.int.|="], expected($cases["$place.byte.int.^="]), 'llvm') === 'runtime', 'Bitwise substitution');
	}
	echo "Plain scope and fault controls passed\n";
}
