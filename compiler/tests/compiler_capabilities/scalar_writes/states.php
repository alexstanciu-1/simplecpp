<?php
declare(strict_types=1);

namespace scpp\coverage;

// Runtime partitions supplement the success-path table. N means empty, R means RHS ran.
// S and F come from is_success on the actual alternative, independently of presence.
const ALTERNATIVES = [
	'result' => ['error' => 'new Exception("missing")'],
	'result_or_false' => ['false' => 'false_sentinel'],
	'result_or_bool' => ['true' => 'true_sentinel', 'false' => 'false_sentinel'],
];

/**
 * Observe the destination in a finally block so a failing operation also exposes its write order.
 * @return mixed[]
 */
function traced_write(string $place, string $type, string $initial, string $statement,
	string $helper, string $output, string $error, int $index, bool $nullable = true): array
{
	[$source, $slot] = render($nullable ? "?$type" : $type, $place, $initial, '=', 'MARK', $index);
	$read = carrier_slot($type, $nullable, $slot);
	$body = str_replace('SLOT', $slot, $statement);
	$source = str_replace("$slot = MARK;", "try { $body } finally { $read }", $source, $count);
	check($count === 1, 'Expected one trace site');
	return witness($source . ' ' . $helper, $output, $error, profile: TYPES[$type][4]);
}

/** Exercise absent payloads, result alternatives and conditional operand evaluation at runtime. */
function runtime_states(): \Generator
{
	$index = 2000000;
	foreach (PLACES as $place) {
		foreach (TYPES as $type => [, $initial, $value]) {
			if (formation($type, true, '') !== 'available') continue;
			$zero = $type === 'bool' ? 'false' : literal($type, '0');
			$printed = $type === 'bool' ? 'false' : '0';
			$helper = "function fallback(): ?$type { echo \"R\"; return null; }";
			yield "present.$place.$type" => traced_write($place, $type, $zero, 'SLOT ??= fallback();',
				$helper, $printed, '', $index++);
			yield "empty.$place.$type" => traced_write($place, $type, 'null', 'SLOT ??= fallback();',
				$helper, 'RN', '', $index++);
			yield "clear.$place.$type" => traced_write($place, $type, $initial, 'SLOT = null;', '', 'N', '', $index++);
			yield "lazy-null.$place.$type" => traced_write($place, $type, 'null', 'SLOT ??= null;', '', 'N', '', $index++);
		}
		foreach (ALTERNATIVES as $protocol => $failures) {
			foreach ([false, true] as $nested) {
				$name = shape('int', $nested, $protocol);
				$alternatives = ['zero' => '0'] + ($nested ? ['absent' => 'null'] : []) + $failures;
				foreach ($alternatives as $state => $expr) {
					$helper = "function produce(): $name { return $expr; } "
						. "function operand(): $name { echo \"R\"; \$r = produce(); if (is_success(\$r)) { echo \"S\"; } else { echo \"F\"; } return \$r; }";
					$expected = isset($failures[$state]) ? 'RF4' : 'RS4';
					yield "active.$place.$name.$state" => traced_write($place, 'int', '4', 'SLOT += operand();',
						$helper, $expected, $state === 'zero' ? '' : 'carrier_no_value', $index++);
				}
			}
		}
		$delta = 'function operand(): result<?int> { echo "R"; return 1; }';
		yield "extract-byte.$place" => traced_write($place, 'byte', '(byte)4', 'SLOT = missing();',
			'function missing(): ?byte { echo "R"; return null; }', 'R4', 'carrier_no_value', $index++, false);
		foreach (['int8' => [-128, 127], 'int16' => [-32768, 32767]] as $type => [$min, $max]) {
			yield "signed-min.$place.$type" => traced_write($place, $type, 'null', 'SLOT ??= minimum();',
				"function minimum(): ?$type { echo \"R\"; return ($type)($min); }", "R$min", '', $index++);
			yield "signed-overflow.$place.$type" => traced_write($place, $type, literal($type, (string)$max),
				'SLOT += operand();', $delta, "R$max", 'integer_cast_out_of_range', $index++);
		}
		$missing = 'function missing(): ?int { echo "R"; return null; }';
		yield "extract.$place" => traced_write($place, 'int', '4', 'SLOT = missing();',
			$missing, 'R4', 'carrier_no_value', $index++, false);
		yield "copy-empty.$place" => traced_write($place, 'int', '4', 'SLOT = missing();',
			$missing, 'RN', '', $index++);
		yield "step-wrap.$place" => traced_write($place, 'byte', '(byte)255', 'SLOT++;', '', '0', '', $index++);
		yield "same-width.$place" => traced_write($place, 'byte', '(byte)255', 'SLOT += one();',
			'function one(): result<?byte> { echo "R"; return (byte)1; }', 'R0', '', $index++);
		yield "before.$place" => traced_write($place, 'int', 'null', 'SLOT += operand();',
			$delta, 'N', 'carrier_no_value', $index++);
		yield "overflow.$place" => traced_write($place, 'byte', '(byte)255', 'SLOT += operand();',
			$delta, 'R255', 'integer_cast_out_of_range', $index++);
		yield "missing-rhs.$place" => traced_write($place, 'int', '4', 'SLOT += missing();',
			'function missing(): ?int { echo "R"; return null; }', 'R4', 'carrier_no_value', $index++);
		yield "divide.$place" => traced_write($place, 'int', '4', 'SLOT /= zero();',
			'function zero(): result<int> { echo "R"; return 0; }', 'R4', 'division_by_zero', $index++);
		foreach (['SLOT++;', 'SLOT--;', '++SLOT;', '--SLOT;'] as $i => $expr) {
			yield "absent-step.$place.$i" => traced_write($place, 'int', 'null', $expr, '', 'N', 'carrier_no_value', $index++);
		}
		if (in_array($place, ['ref', 'static', 'global'], true)) continue;
		if ($place !== 'local') {
			yield "compound-result.$place" => traced_write($place, 'byte', '(byte)4',
				'$seen ?byte = (SLOT += operand()); SLOT = (byte)9; echo (int)$seen;', $delta, 'R59', '', $index++);
		}
		foreach (['int', 'byte', 'float'] as $type) {
			foreach (['SLOT++' => '45', 'SLOT--' => '43', '++SLOT' => '55', '--SLOT' => '33'] as $expr => $expected) {
				$statement = "\$seen ?$type = $expr; " . carrier_slot($type, true, '$seen');
				yield "used.$place.$type.$expr" => traced_write($place, $type, TYPES[$type][1], $statement, '', $expected, '', $index++);
			}
		}
	}
	yield 'alias.old' => witness('function change(?int &$v): result<?int> { echo "R"; $v = 9; return 2; } $v ?int = 4; $v += change($v); echo $v ?? 99;', 'R6');
	yield 'alias.overflow' => witness('function change(?byte &$v): result<int> { echo "R"; $v = (byte)9; return 1; } $v ?byte = 255; try { $v += change($v); } finally { echo (int)($v ?? (byte)99); }', 'R9', 'integer_cast_out_of_range');
	yield 'alias.failed' => witness('function change(?int &$v): result<int> { echo "R"; $v = 9; return new Exception("bad"); } $v ?int = 4; try { $v += change($v); } finally { echo $v ?? 99; }', 'R9', 'carrier_no_value');
	yield 'alias.lazy' => witness('function change(?int &$v): int { echo "R"; $v = 9; return 2; } $v ?int = null; $v ??= change($v); echo $v ?? 99;', 'R2');
	yield 'alias.fallback-failed' => witness('function change(?int &$v): int { echo "R"; $v = 9; return 1 / 0; } $v ?int = null; try { $v ??= change($v); } finally { echo $v ?? 99; }', 'R9', 'division_by_zero');
	yield 'owner.eager' => witness('class A { public ?int $v; } function change(A &$a): result<int> { echo "R"; $a = new A(); return 2; } $a A = new A(); $a->v = 4; $old = $a; $a->v += change($a); echo $old->v ?? 99, $a->v ?? 99;', 'R699');
	yield 'owner.lazy' => witness('class A { public ?int $v; } function change(A &$a): int { echo "R"; $a = new A(); return 2; } $a A = new A(); $old = $a; $a->v ??= change($a); echo $old->v ?? 99, $a->v ?? 99;', 'R299');
}

/**
 * Index runtime state witnesses and check their inventory.
 * @return mixed[][]
 */
function state_table(): array
{
	$cases = [];
	foreach (runtime_states() as $id => $case) {
		check(!isset($cases[$id]), "Duplicate $id");
		$cases[$id] = $case;
	}
	check(count($cases) === 714 && count(array_filter($cases, fn(array $case): bool => $case['error'] !== '')) === 210,
		'Runtime state scope drift');
	return $cases;
}
