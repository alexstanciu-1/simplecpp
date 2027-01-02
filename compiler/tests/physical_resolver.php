<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../boot.php';
require_once __DIR__ . '/../05_backend/lowering/scalars.php';

/** Compare the selected recipe with the effect seen by cleanup planning.
 * @param array<string,mixed> $options */
function check_resolution(physical_operation $operation, physical_target $target, string $kind, physical_route $route,
	\UnitEnum $primitive, bool $fallible, array $options = [], ?string $range = null): void
{
	$binding = Physical_Resolver::resolve($operation, $target, $kind, ...$options);
	$label = "$target->name $kind $operation->name";
	if ($binding->operation !== $operation || $binding->route !== $route || $binding->kind !== $kind
		|| $binding->primitive !== $primitive || $binding->private_range !== $range || $binding->may_throw !== $fallible) {
		throw new \RuntimeException("$label expected $route->name $primitive->name, got {$binding->route->name} {$binding->primitive->name}");
	}
	$to = new scalar_place('dst', $kind);
	$from = new scalar_place('src', $kind);
	$step = match (true) {
		$primitive instanceof field_lifetime => new lowered_field_lifetime($to, $binding, $from),
		$primitive instanceof owner_opcode => new lowered_owner_write($to, $primitive, $from, null, false),
		$primitive instanceof sequence_assignment => new lowered_sequence_assignment($primitive, 'i64', $to, $from),
		$primitive instanceof string_transfer => new lowered_string_transfer($primitive, $to, $from),
		$primitive instanceof element_action => new lowered_element($binding, $to, $from, $kind),
		$primitive === physical_primitive::nullable_text => new lowered_nullable_string_write($to, $from),
		$primitive instanceof scalar_opcode => $primitive,
		default => null,
	};
	if ($step && $step->may_throw() !== $fallible) throw new \RuntimeException("$label effect mismatch");
}

$member = physical_target::member;
$provider = physical_route::provider;
$intrinsic = physical_route::intrinsic;
$acquire = physical_operation::acquire;
$commit = physical_operation::commit;
$retire = physical_operation::retire;
$discard = physical_operation::discard;

check_resolution($acquire, $member, 'i64', physical_route::direct, physical_primitive::direct, false);
check_resolution($acquire, $member, 'mixed', $provider, scalar_opcode::box_assign, false);
check_resolution($acquire, $member, 'nullable_string', $intrinsic, physical_primitive::nullable_text, true);
check_resolution($commit, $member, 'nullable_string', $provider, scalar_opcode::collection_move_replace, false);
check_resolution($acquire, $member, 'table', $provider, scalar_opcode::collection_assign, true, ['table'=>true]);
check_resolution(physical_operation::initialize, physical_target::owner, 'element', $intrinsic, physical_primitive::empty_owner, false);
check_resolution(physical_operation::relocate, physical_target::owner, 'element', $intrinsic, physical_primitive::transfer_owner, false);
check_resolution(physical_operation::initialize, physical_target::handle, 'shared', $intrinsic, owner_opcode::empty, false);
foreach (['shared', 'weak'] as $kind) {
	check_resolution($acquire, $member, $kind, $intrinsic, owner_opcode::retain, false);
	check_resolution($commit, $member, $kind, $intrinsic, owner_opcode::take, false);
}

// A return can transfer headers while preserving text. A staged argument can consume just its text.
foreach ([$acquire, $commit] as $operation) {
	foreach ([false, true] as $move) {
		check_resolution($operation, $member, 'string', $provider, $move ? string_transfer::move : string_transfer::replace,
			!$move, ['move_strings'=>$move]);
		check_resolution($operation, $member, 'sequence', $intrinsic, $operation === $commit ? sequence_assignment::move : sequence_assignment::copy,
			$operation === $acquire, ['move_strings'=>$move]);
	}
}

// A guarded field uses the same native operations as a standalone slot. Initialization is independent of copying.
foreach (type_registry::NATIVE_STORAGE as $kind => $profile) {
	$native = physical_target::native;
	check_resolution(physical_operation::initialize, $native, $kind, $provider, field_lifetime::start, $profile['fallible_default']);
	check_resolution($retire, $native, $kind, $provider, field_lifetime::finish, false);
	foreach ([
		[$acquire, field_lifetime::copy_new, $profile['fallible_copy']],
		[physical_operation::replace, field_lifetime::copy, $profile['fallible_copy']],
		[physical_operation::relocate, field_lifetime::move_new, false],
		[$commit, field_lifetime::move, false],
	] as [$operation, $entry, $fallible]) {
		check_resolution($operation, $native, $kind, $provider, $entry, $fallible);
		if (!$profile['inert_default']) check_resolution($operation, $member, $kind, $provider, $entry, $fallible);
	}
	check_resolution($commit, $native, $kind, $provider, field_lifetime::replace, false, ['replace_guard'=>true]);
	if (!$profile['inert_default']) {
		check_resolution($commit, physical_target::snapshot, $kind, $provider, field_lifetime::replace, false, ['replace_guard'=>true]);
		check_resolution(physical_operation::relocate, physical_target::snapshot, $kind, $provider, field_lifetime::move_new, false);
	}
}

// For unguarded storage the snapshot's source determines whether the commit can transfer.
check_resolution($commit, physical_target::snapshot, 'vector', $provider, scalar_opcode::collection_assign, true, ['source_kind'=>'hash_string']);
check_resolution($commit, physical_target::snapshot, 'vector', $provider, scalar_opcode::collection_move_replace, false, ['source_kind'=>'vector']);

foreach (['shared', 'string'] as $kind) {
	$owned = Physical_Resolver::resolve($retire, physical_target::owned, $kind);
	$cleanup = lowered_cleanup_local::owned_storage(new scalar_place('slot', $kind));
	$expected = $kind === 'shared' ? builtin_drop::shared : type_registry::native_destructor($kind);
	if ($owned->primitive !== $expected || $cleanup->destructor !== $expected) throw new \RuntimeException("Wrong cleanup for $kind");
}
foreach ([true, false] as $fresh) {
	foreach ([true, false] as $consume) {
		$write = physical_operation::write($fresh, $consume);
		$slot = new scalar_place('slot', 'shared');
		$input = new scalar_place('input', 'shared');
		$step = lowered_owner_write::publish($slot, $fresh, $input, $consume);
		if ($write->fresh() !== $fresh || $write->consumes() !== $consume || $step->initialize !== $fresh
			|| $step->source !== $input || $step->op !== ($consume ? owner_opcode::take : owner_opcode::retain)) {
			throw new \RuntimeException("Wrong handle transfer for $write->name");
		}
	}
}

$product = new lowered_layout('Row', ['s'=>'string'], managed_value: true, composed_range: true, range_source: 'Row');
$optional = new lowered_layout('Maybe', ['payload'=>'Row', 'present'=>'i64'], managed_value: true, optional_payload: 'Row');
foreach ([[$product, physical_primitive::product], [$optional, physical_primitive::optional_record]] as [$child, $entry]) {
	check_resolution($acquire, $member, $child->name, physical_route::composed, $entry, true, ['child'=>$child]);
	check_resolution($acquire, physical_target::record, $child->name, physical_route::composed, $entry, true, ['child'=>$child]);
	check_resolution($retire, physical_target::record, $child->name, physical_route::composed, $entry, false, ['child'=>$child]);
}

try {
	Physical_Resolver::resolve($acquire, physical_target::record, 'Row');
	throw new \RuntimeException('Acquired a record without a published layout');
} catch (\LogicException $error) {
	if ($error->getMessage() !== 'Unqualified record provider') throw $error;
}

$descriptor = physical_target::descriptor;
$route = physical_route::descriptor;
check_resolution($acquire, $descriptor, 'd1', $route, element_action::copy, true);
check_resolution($acquire, $descriptor, 'd1', $route, element_action::bytes, false, ['word'=>true]);
check_resolution(physical_operation::replace, $descriptor, 'd1', $route, element_action::replace, true);
check_resolution($commit, $descriptor, 'd1', $route, element_action::commit, false);

// Only a private stage with a qualified companion can suppress authored whole-value retirement.
foreach ([
	[$member, 'sequence', $intrinsic, 'forward_Row', null],
	[$member, 'sequence', $intrinsic, 'Row', $product],
	[$descriptor, 'd1', $route, 'layout1', null],
] as [$target, $kind, $route, $range, $child]) {
	$options = ['private_range'=>$range, 'child'=>$child];
	check_resolution($discard, $target, $kind, $route, physical_primitive::release_private, false, $options, $range);
	check_resolution($retire, $target, $kind, $route, physical_primitive::release, false, $options);
	check_resolution($discard, $target, $kind, $route, physical_primitive::release, false);
}
$unpublished = new lowered_layout('Unknown', ['s'=>'string'], managed_value: true, composed_range: true);
check_resolution($discard, $member, 'sequence', $intrinsic, physical_primitive::release, false,
	['private_range'=>'Unknown', 'child'=>$unpublished]);

// The execution domain determines width restoration. The destination independently selects checked conversion.
$word = type_registry::integer();
$byte = type_uint8::instance();
$short = type_int16::instance();
$parameter = new generic_parameter_type('T', Generic_Capabilities::INTEGER);
$second = new lowered_descriptor(descriptor_role::parameter, 'd1');
foreach ([
	[$word, binary_operator::add, scalar_opcode::add, 64, true, null],
	[$word, binary_operator::subtract, scalar_opcode::subtract, 64, true, null],
	[$word, binary_operator::multiply, scalar_opcode::multiply, 64, true, null],
	[$word, unary_operator::negative, scalar_opcode::subtract, 64, true, null],
	[$word, update_operator::increment, scalar_opcode::add, 64, true, null],
	[$byte, update_operator::decrement, scalar_opcode::subtract, 8, false, scalar_opcode::truncate_integer],
	[$byte, binary_operator::bit_xor, scalar_opcode::bit_xor, 8, false, scalar_opcode::truncate_integer],
	[$short, binary_operator::shift_right, scalar_opcode::shift_right, 16, true, null],
	[type_uint32::instance(), binary_operator::multiply, scalar_opcode::wrapping_multiply, 32, false, scalar_opcode::truncate_integer],
	[$short, binary_operator::divide, binary_operator::divide, 16, true, scalar_opcode::truncate_integer],
	[$parameter, binary_operator::shift_left, scalar_opcode::shift_left, null, null, element_action::truncate],
	[$parameter, binary_operator::shift_right, scalar_opcode::shift_right, null, null, null],
	[$parameter, binary_operator::add, scalar_opcode::wrapping_add, null, null, element_action::truncate],
	[$parameter, binary_operator::subtract, scalar_opcode::wrapping_subtract, null, null, element_action::truncate],
	[$parameter, binary_operator::multiply, scalar_opcode::wrapping_multiply, null, null, element_action::truncate],
	[$parameter, unary_operator::negative, scalar_opcode::wrapping_subtract, null, null, element_action::truncate],
	[$parameter, unary_operator::bit_not, scalar_opcode::bit_xor, null, null, element_action::truncate],
	[$parameter, update_operator::increment, scalar_opcode::wrapping_add, null, null, element_action::truncate],
	[$parameter, update_operator::decrement, scalar_opcode::wrapping_subtract, null, null, element_action::truncate],
	[$parameter, binary_operator::remainder, binary_operator::remainder, null, null, element_action::truncate],
] as [$type, $op, $primitive, $bits, $signed, $restore]) {
	$projection = $type === $parameter ? $second : null;
	$calculation = Physical_Resolver::integer($op, $type, $projection);
	if ($calculation?->primitive !== $primitive || $calculation->bits !== $bits || $calculation->signed !== $signed
		|| $calculation->restore !== $restore || $calculation->descriptor !== $projection) {
		throw new \RuntimeException("Wrong integer calculation for $type->name $op->name");
	}
}
$checked = Physical_Resolver::integer_cast(scalar_opcode::checked_integer, $parameter, $second);
if ($checked->primitive !== element_action::checked || $checked->descriptor !== $second
	|| Physical_Resolver::integer_cast(scalar_opcode::checked_integer, $short)->primitive !== scalar_opcode::checked_integer) {
	throw new \RuntimeException('Integer conversion must retain the target domain');
}
// A mixed sum executes at word width. Check only the delivered result against its own destination.
$fixed = Physical_Resolver::integer_conversion(value_conversion::integer_checked, $word, $short);
$projected = Physical_Resolver::integer_conversion(value_conversion::integer_checked, $word, $parameter, $second);
if ($fixed?->primitive !== scalar_opcode::checked_integer || $fixed->bits !== 16 || !$fixed->signed
	|| $projected?->primitive !== element_action::checked || $projected->descriptor !== $second
	|| Physical_Resolver::integer_conversion(value_conversion::integer_checked, type_uint64::instance(), $short)
	|| Physical_Resolver::integer_conversion(value_conversion::floating_integer_checked, type_float64::instance(), $short)?->primitive !== scalar_opcode::float_to_integer
	|| Physical_Resolver::restores_width($word, null) || !Physical_Resolver::restores_width($parameter, $second)) {
	throw new \RuntimeException('Integer delivery lost its declared domain or native fallback');
}
try {
	Physical_Resolver::integer_conversion(value_conversion::integer_checked, $word, $short, $second);
	throw new \RuntimeException('Concrete conversion accepted a foreign binder');
} catch (\LogicException $error) {
	if ($error->getMessage() !== 'Invalid integer conversion') throw $error;
}
$element = new generic_parameter_type('U', Generic_Capabilities::ELEMENT);
if (Physical_Resolver::integer(binary_operator::add, $element, $second)
	|| Physical_Resolver::integer(unary_operator::negative, $element, $second)
	|| Physical_Resolver::integer(update_operator::increment, $element, $second)
	|| Physical_Resolver::integer(binary_operator::shift_left, $element, $second)
	|| Physical_Resolver::integer(binary_operator::add, type_uint64::instance())
	|| Physical_Resolver::integer(binary_operator::add, type_float64::instance())) {
	throw new \RuntimeException('Invalid Integer provider');
}
try {
	Physical_Resolver::integer(binary_operator::add, $parameter);
	throw new \RuntimeException('Integer calculation acquired an implicit binder');
} catch (\LogicException $error) {
	if ($error->getMessage() !== 'Missing Integer execution projection') throw $error;
}

echo "Physical resolver passed\n";
