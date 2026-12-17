<?php
declare(strict_types=1);

namespace scpp\coverage;

// Independent PHS table. See compiler_scalars_v0_2.md, integer_power.md and expression_evaluation.md.
// Name => [family, initial, replacement, canonical identity, profile].
const TYPES = [
	'int' => ['integer', '4', '2', 'int64', 'base'],
	'byte' => ['narrow', '(byte)4', '(byte)2', 'uint8', 'base'],
	'int8' => ['narrow', '(int8)4', '(int8)2', 'int8', 'numeric'],
	'int16' => ['narrow', '(int16)4', '(int16)2', 'int16', 'numeric'],
	'int32' => ['narrow', '(int32)4', '(int32)2', 'int32', 'numeric'],
	'uint16' => ['narrow', '(uint16)4', '(uint16)2', 'uint16', 'numeric'],
	'uint32' => ['narrow', '(uint32)4', '(uint32)2', 'uint32', 'numeric'],
	'float' => ['floating', '4.0', '2.0', 'float64', 'base'],
	'bool' => ['boolean', 'false', 'true', 'bool_t', 'base'],
];
const PLACES = ['local', 'ref', 'inline', 'value', 'class', 'shared', 'unique', 'static', 'global'];
// Spelling => [group, parsed operation, final output for 4 and 2].
const OPS = [
	'=' => ['store', 'assign', '2'],
	'+=' => ['math', 'add', '6'], '-=' => ['math', 'subtract', '2'],
	'*=' => ['math', 'multiply', '8'], '/=' => ['math', 'divide', '2'],
	'%=' => ['math', 'remainder', '0'], '**=' => ['power', 'power', '16'],
	'&=' => ['bits', 'bit_and', '0'], '|=' => ['bits', 'bit_or', '6'], '^=' => ['bits', 'bit_xor', '6'],
	'<<=' => ['shift', 'shift_left', '16'], '>>=' => ['shift', 'shift_right', '1'],
	'++' => ['step', 'increment', '5'], '--' => ['step', 'decrement', '3'],
	'pre++' => ['step', 'increment', '5'], 'pre--' => ['step', 'decrement', '3'],
	'.=' => ['append', 'concatenate', 'xy'],
];
// Disjoint selectors for a same-type RHS. A missing decision is a catalog error.
const DECISIONS = [
	[['integer', 'narrow', 'boolean', 'floating'], ['store'], 'identity'],
	[['integer', 'narrow', 'floating'], ['step'], 'preserve'],
	[['integer', 'narrow'], ['math', 'bits', 'shift'], 'same'],
	[['integer', 'floating'], ['power'], 'same'],
	[['narrow'], ['power'], 'wide-power'],
	[['floating'], ['math'], 'same'],
	[['boolean'], ['step'], 'reject-step'],
	[['floating'], ['bits', 'shift'], 'reject-compound'],
	[['boolean'], ['math', 'bits', 'shift', 'power'], 'reject-compound'],
	[['integer', 'narrow', 'boolean', 'floating'], ['append'], 'reject-compound'],
];
const COMPOUND = 'Unsupported compound operands or write-back type';
const REASONS = ['reject-step' => 'Unsupported update type', 'reject-compound' => COMPOUND];
const BASELINE = [
	'int' => ['4', 14], '?int' => ['4', 14], '?byte' => ['(byte)4', 14],
	'float' => ['4.0', 7], '?float' => ['4.0', 7], 'string' => ['"x"', 0], '?string' => ['"x"', 0],
];
const BASELINE_DIGEST = '807efe6385de7e86cc2da9f3207e57753dc7128d0a47203673a5ea5f2c084a54';

// Directional RHS partitions. The write destination stays on the left.
// [execution, old conversion, RHS conversion, write-back] or rejection.
const MIXED = [
	'int.bool' => ['math power bits shift' => null], 'bool.int' => ['math power bits shift' => null],
	'float.bool' => ['math power bits shift' => null], 'bool.float' => ['math power bits shift' => null],
	'byte.bool' => ['math power bits shift' => null], 'bool.byte' => ['math power bits shift' => null],
	'byte.int' => [
		'math bits power' => ['int64', 'integer_widen', 'identity', 'integer_checked'],
		'shift' => ['uint8', 'identity', 'identity', 'identity'],
	],
	'int.byte' => [
		'math bits power' => ['int64', 'identity', 'integer_widen', 'identity'],
		'shift' => ['int64', 'identity', 'identity', 'identity'],
	],
	'float.int' => [
		'math' => ['float64', 'identity', 'numeric_floating', 'identity'],
		'power' => ['float64', 'identity', 'identity', 'identity'],
		'bits shift' => null,
	],
	'int.float' => ['math power bits shift' => null],
	'byte.float' => ['math power bits shift' => null],
	'float.byte' => [
		'math' => ['float64', 'identity', 'numeric_floating', 'identity'],
		'power' => ['float64', 'identity', 'identity', 'identity'],
		'bits shift' => null,
	],
];
