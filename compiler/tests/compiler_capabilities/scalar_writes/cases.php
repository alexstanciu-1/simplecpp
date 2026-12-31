<?php
declare(strict_types=1);

namespace scpp\coverage;

require_once __DIR__ . '/rules.php';

function check(bool $ok, string $message): void
{
	if (!$ok) throw new \RuntimeException($message);
}

/**
 * Require exactly one decision for each family and operation group.
 * @param array{string[],string[],string}[] $rules
 */
function decision(string $family, string $group, array $rules = DECISIONS): string
{
	$matches = [];
	foreach ($rules as [$families, $groups, $answer]) {
		if (in_array($family, $families, true) && in_array($group, $groups, true)) $matches[] = $answer;
	}
	check(count($matches) === 1, "$family/$group has " . count($matches) . ' decisions');
	return $matches[0];
}

/**
 * Return source and readable destination. Keep the legacy formatting byte-exact.
 *
 * @return string[] Source and destination expression.
 */
function render(string $type, string $place, string $initial, string $op, string $rhs, int $index): array
{
	$namespace = "GlobalWrite$index";
	$slot = match ($place) {
		'local', 'ref' => '$v', 'static' => 'A::$v', 'global' => "\\$namespace\\\$v", default => '$a->v',
	};
	$write = match ($op) {
		'++', '--' => "$slot$op;", 'pre++', 'pre--' => substr($op, 3) . "$slot;",
		default => "$slot $op $rhs;",
	};
	$init = "\$v $type = $initial;";
	$literal = preg_replace('/^\\(\\w+\\)/', '', $initial);
	$kind = in_array($place, ['class', 'value'], true) ? 'class' : 'struct';
	$owner = in_array($place, ['inline', 'class'], true) ? 'A' : "$place<A>";
	$source = match ($place) {
		'local' => $init . $write,
		'ref' => "function change($type &\$v):void { $write } " . $init . ' change($v);',
		'global' => "namespace $namespace; global \$v $type = $literal; " . $write,
		'static' => "class A { public static $type \$v = $literal; } " . $write,
		default => "$kind A { public $type \$v; } \$a $owner = new A(); $slot = $initial; " . $write,
	};
	return [$source, $slot];
}

function observe_slot(string $type, string $slot): string
{
	$fallback = ['?byte' => '(byte)99', '?string' => '"missing"', '?float' => '99.0', '?int' => '99'];
	if (isset($fallback[$type])) $slot = "($slot ?? $fallback[$type])";
	if ($type === '?byte' || (TYPES[$type][0] ?? '') === 'narrow') $slot = '(int)' . $slot;
	return " echo $slot;";
}

/**
 * Source used for stage inspection can differ from the native observation suffix.
 *
 * @param mixed[] $facts
 * @return mixed[]
 */
function witness(string $source, string $output, string $error = '', string $reject = '',
	string $profile = 'base', array $facts = [], string $suffix = ''): array
{
	return compact('source', 'output', 'error', 'reject', 'profile', 'facts', 'suffix');
}

/** Generate the original scalar write witnesses for comparison with the expanded matrix. */
function baseline(): \Generator
{
	$index = 0;
	$steps = ['++', '--', 'pre++', 'pre--'];
	$operators = ['=', '+=', '-=', '*=', '/=', '%=', '**=', '&=', '|=', '^=', '<<=', '>>='];
	foreach (BASELINE as $type => [$initial, $count]) {
		$ops = match ($count) {
			14 => array_merge($operators, $steps), 7 => array_merge(array_slice($operators, 0, 7), $steps),
			0 => ['=', '.='],
		};
		if ($type[0] === '?') $ops[] = '??=';
		foreach ($ops as $op) {
			$plain = $op === '=' || $op === '??=';
			$text = str_ends_with($type, 'string');
			$rhs = $plain ? $initial : ($text ? '"y"' : '2');
			$output = $plain ? ($text ? 'x' : '4') : OPS[$op][2];
			foreach (PLACES as $place) {
				[$source, $slot] = render($type, $place, $initial, $op, $rhs, $index++);
				yield "$type.$place.$op" => witness($source, $output, suffix: observe_slot($type, $slot));
			}
		}
	}
}

/** Exercise same-type operations across the selected scalar destinations. */
function scalar_cases(): \Generator
{
	$index = 1000;
	foreach (TYPES as $type => [$family, $initial, $rhs, $identity, $profile]) {
		if ($profile === 'numeric') {
			yield "disabled.$type" => witness("\$v $type = 4; \$v++;", '', reject: "Type $type requires module runtime-numeric");
		}
		foreach (OPS as $op => [$group, $operator, $value]) {
			$rule = decision($family, $group);
			$facts = ['op' => $operator];
			if ($group === 'step') $facts['postfix'] = !str_starts_with($op, 'pre');
			if ($rule === 'identity') $facts['right'] = 'identity';
			if ($rule === 'same') $facts['compound'] = [$identity, 'identity', 'identity', 'identity'];
			if ($rule === 'wide-power') $facts['compound'] = ['int64', 'integer_widen', 'integer_widen', 'integer_checked'];
			foreach (PLACES as $place) {
				[$source, $slot] = render($type, $place, $initial, $op, $rhs, $index++);
				yield "scalar.$type.$place.$op" => witness($source, $family === 'boolean' ? 'true' : $value,
					reject: REASONS[$rule] ?? '', profile: $profile, facts: $facts,
					suffix: observe_slot($type, $slot));
			}
		}
	}
}

/** Exercise operations whose operands come from different scalar types. */
function mixed_cases(): \Generator
{
	foreach (MIXED as $pair => $rules) {
		$rules['append'] = null;
		[$left, $right] = explode('.', $pair);
		foreach (OPS as $op => [$group, $operator, $value]) {
			if (!in_array($group, ['math', 'power', 'bits', 'shift', 'append'], true)) continue;
			$matches = [];
			foreach ($rules as $groups => $answer) {
				if (in_array($group, explode(' ', $groups), true)) $matches[] = $answer;
			}
			check(count($matches) === 1, "Missing or overlapping rule $pair $op");
			$compound = $matches[0];
			$facts = ['op' => $operator];
			if ($compound !== null) $facts['compound'] = $compound;
			[$source, $slot] = render($left, 'local', TYPES[$left][1], $op, TYPES[$right][2], 0);
			yield "mixed.$pair.$op" => witness($source, $value, reject: $compound === null ? COMPOUND : '',
				facts: $facts, suffix: observe_slot($left, $slot));
		}
	}
}

/** Exercise actual replacement, both fallback paths and an observable call count. */
function adjacent_cases(): \Generator
{
	$index = 3000;
	foreach (['?byte' => '(byte)2', '?int' => '2', '?float' => '2.0', 'string' => '"y"', '?string' => '"y"'] as $type => $rhs) {
		$initial = BASELINE[$type][0];
		$output = str_ends_with($type, 'string') ? 'y' : '2';
		foreach (PLACES as $place) {
			[$source, $slot] = render($type, $place, $initial, '=', $rhs, $index++);
			yield "replace.$type.$place" => witness($source, $output, suffix: observe_slot($type, $slot));
			if ($type === 'string') continue;
			foreach (['present' => $initial, 'absent' => 'null'] as $state => $start) {
				[$source, $slot] = render($type, $place, $start, '??=', 'fallback()', $index++);
				$payload = substr($type, 1);
				$source .= " function fallback(): $payload { echo \"R\"; return $rhs; }";
				$expected = $state === 'absent' ? 'R' . $output : ($type === '?string' ? 'x' : '4');
				yield "lazy.$type.$place.$state" => witness($source, $expected, suffix: observe_slot($type, $slot));
			}
		}
	}
	foreach (['int', 'byte', 'float'] as $type) {
		foreach (['++' => ['4', '5'], '--' => ['4', '3'], 'pre++' => ['5', '5'], 'pre--' => ['3', '3']] as $op => [$result, $final]) {
			$expr = str_starts_with($op, 'pre') ? substr($op, 3) . '$v' : '$v' . $op;
			$source = "\$v ?$type = " . TYPES[$type][1] . "; \$old ?$type = $expr;";
			yield "consumed.$type.$op" => witness($source, $result . $final,
				suffix: observe_slot("?$type", '$old') . observe_slot("?$type", '$v'));
		}
	}
}

/** Failure markers distinguish omitted, reordered and repeated effects from a correct store. */
function boundary_cases(): \Generator
{
	$delta = 'function delta(): int { echo "R"; return 1; } ';
	$zero = 'function zero(): int { echo "Z"; return 0; } ';
	foreach (['byte' => 255, 'int8' => 127, 'int16' => 32767, 'int32' => 2147483647,
		'uint16' => 65535, 'uint32' => 4294967295] as $type => $max) {
		foreach (['fit' => $max - 1, 'overflow' => $max] as $state => $initial) {
			$source = $delta . "\$v $type = $initial; try { \$v += delta(); } finally { echo (int)\$v; }";
			yield "checked.$type.$state" => witness($source, "R$max",
				$state === 'fit' ? '' : 'integer_cast_out_of_range', profile: TYPES[$type][4]);
		}
	}
	yield 'wrap.step' => witness('$v byte = 255; ++$v; echo (int)$v; --$v; echo (int)$v;', '0255');
	yield 'wrap.same' => witness('$v byte = 255; $v += (byte)1; echo (int)$v;', '0');
	yield 'missing.before-rhs' => witness($delta . '$v ?int = null; $v += delta();', '', 'carrier_no_value');
	yield 'checked.divide' => witness($zero . '$v int = 4; try { $v /= zero(); } finally { echo $v; }', 'Z4', 'division_by_zero');
	yield 'checked.shift' => witness('$v int = 4; $n int = 64; try { $v <<= $n; } finally { echo $v; }', '4', 'shift_count_out_of_range');
	yield 'checked.power' => witness('$v int = 4; $n int = -1; try { $v **= $n; } finally { echo $v; }', '4', 'power_negative_exponent');
	yield 'alias.snapshot' => witness('function change(int &$v): int { echo "R"; $v = 9; return 2; } $v int = 4; $v += change($v); echo $v;', 'R6');
	yield 'alias.failed' => witness('function change(byte &$v): int { echo "R"; $v = (byte)9; return 1; } $v byte = 255; try { $v += change($v); } finally { echo (int)$v; }', 'R9', 'integer_cast_out_of_range');
	foreach (['result', 'result_or_bool', 'result_or_false'] as $protocol) {
		yield "rhs.$protocol" => witness("\$v ?int = 4; \$r $protocol<int> = 2; \$v += \$r; echo \$v ?? 99;", '6');
	}
	yield 'rhs.failed' => witness('$v int = 4; $r result_or_false<int> = false_sentinel; try { $v += $r; } finally { echo $v; }', '4', 'carrier_no_value');
}

/** Typed initialization authorizes conversion. An ordinary replacement does not. */
function denied_stores(): \Generator
{
	$index = 4000;
	foreach (TYPES as $type => [, $initial, $rhs, $identity, $profile]) {
		if ($type === 'int') continue;
		foreach (PLACES as $place) {
			foreach ([[$type, $initial, '2', 'int64', $identity], ['int', '4', $rhs, $identity, 'int64']] as [$left, $start, $right, $from, $to]) {
				[$source] = render($left, $place, $start, '=', $right, $index++);
				yield "deny.$from.$to.$place" => witness($source, '', reject: "Unsupported implicit conversion from $from to $to",
					profile: $profile, facts: ['op' => 'assign']);
			}
		}
	}
}

/** Captured updates use the same operation as discarded updates and expose the old or committed value. */
function captured_cases(): \Generator
{
	foreach (TYPES as $type => [$family, $initial, , , $profile]) {
		$rule = decision($family, 'step');
		foreach (['++' => '45', '--' => '43', 'pre++' => '55', 'pre--' => '33'] as $op => $output) {
			$expr = str_starts_with($op, 'pre') ? substr($op, 3) . '$v' : '$v' . $op;
			yield "capture.$type.$op" => witness("\$v $type = $initial; \$old = $expr;", $output,
				reject: REASONS[$rule] ?? '',
				profile: $profile, suffix: observe_slot($type, '$old') . observe_slot($type, '$v'));
		}
	}
}
