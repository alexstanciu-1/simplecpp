<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../boot.php';

/** Check physical geometry and the exact boundary for materializing a value. */
function check_leaf(type_definition $type, physical_position $position, physical_representation $representation,
	int $size /** uint32 */, int $alignment /** uint32 */): physical_type_description
{
	$description = Physical_Storage::describe($type, $position);
	$label = "$type->name $position->name";
	if ($description?->representation !== $representation) throw new \RuntimeException("$label representation");
	$geometry = $description->geometry;
	if ($geometry->size !== $size || $geometry->alignment !== $alignment || $geometry->stride !== $size) {
		throw new \RuntimeException("$label geometry");
	}
	if ($position === physical_position::value && (!Physical_Storage::fits_snapshot($type, $size)
		|| Physical_Storage::fits_snapshot($type, $size - 1))) {
		throw new \RuntimeException("$label snapshot boundary");
	}
	return $description;
}

/** Widening a field slot preserves the logical integer encoding. */
function check_integer(type_definition $type, int $bits /** uint8 */, bool $signed, int $field_bytes /** uint8 */): void
{
	$bytes = intdiv($bits, 8);
	foreach ([physical_position::value, physical_position::dense_element, physical_position::field] as $position) {
		$width = $position === physical_position::field ? $field_bytes : $bytes;
		$encoding = check_leaf($type, $position, physical_representation::scalar, $width, $width)->encoding;
		if ($encoding?->bits !== $bits || $encoding->signed !== $signed) {
			throw new \RuntimeException("$type->name $position->name integer encoding");
		}
	}
	if (Physical_Storage::integer_stride($type) !== $bytes || Physical_Storage::exact_member($type) !== ($bytes === $field_bytes)) {
		throw new \RuntimeException("$type->name storage queries");
	}
}

$padded = new physical_geometry(9, 8);
if ($padded->size !== 9 || $padded->stride !== 16) throw new \RuntimeException('Padded array stride');
check_integer(type_int8::instance(), 8, true, 8);
check_integer(type_int16::instance(), 16, true, 8);
check_integer(type_uint32::instance(), 32, false, 8);
check_integer(type_uint8::instance(), 8, false, 1);
check_integer(type_int64::instance(), 64, true, 8);
check_integer(type_uint64::instance(), 64, false, 8);
check_leaf(type_bool::instance(), physical_position::dense_element, physical_representation::scalar, 1, 1);
check_leaf(type_bool::instance(), physical_position::field, physical_representation::scalar, 8, 8);
check_leaf(type_float64::instance(), physical_position::value, physical_representation::scalar, 8, 8);
check_leaf(type_nullable_int16::instance(), physical_position::value, physical_representation::tagged, 4, 2);

$provider = type_registry::STRING_PROVIDER;
check_leaf(type_string::instance(), physical_position::value, physical_representation::opaque, $provider['size'], $provider['alignment']);
foreach ([type_dynamic::instance(), type_mixed::instance()] as $type) {
	$profile = type_registry::BOXED_STORAGE[$type->name];
	check_leaf($type, physical_position::value, physical_representation::opaque, $profile['size'], $profile['alignment']);
}

$nullable = type_nullable_string::instance();
$previous = Generic_Policy::select_projected_locals(false);
try {
	$exception = type_registry::NATIVE_STORAGE['exception'];
	check_leaf(type_registry::exception(), physical_position::value, physical_representation::opaque,
		$exception['size'], $exception['alignment']);
	check_leaf($nullable, physical_position::value, physical_representation::handle, 8, 8);
	Generic_Policy::select_projected_locals(true);
	$native = [type_text_builder::instance(), type_string_parts_builder::instance()];
	if (isset(type_registry::NATIVE_STORAGE['json_pull_reader'])) $native[] = type_json_pull_reader::instance();
	foreach ($native as $type) {
		$profile = type_registry::NATIVE_STORAGE[$type->name];
		$size = $profile['size'];
		$alignment = $profile['alignment'];
		$guard = $profile['inert_default'] ? 0 : $size;
		$value = check_leaf($type, physical_position::value, physical_representation::opaque, $size, $alignment);
		$field = check_leaf($type, physical_position::field, physical_representation::opaque, $size + ($guard ? $alignment : 0), $alignment);
		if ($value->guard_offset !== 0 || $field->guard_offset !== $guard || Physical_Storage::guard_offset($type->name) !== $guard) {
			throw new \RuntimeException("$type->name field guard");
		}
	}
	$reserved = nullable_type_definition::reserved_layout('nullable_string');
	if ($reserved !== null) {
		check_leaf($nullable, physical_position::value, physical_representation::tagged, $reserved['size'], $reserved['alignment']);
	}
	elseif (Physical_Storage::describe($nullable, physical_position::value) !== null || Physical_Storage::fits_snapshot($nullable)) {
		throw new \RuntimeException('Projected nullable text requires a reservation');
	}
	check_leaf(type_registry::exception(), physical_position::value, physical_representation::handle, 8, 8);
	Generic_Policy::select_projected_locals(false);
	check_leaf($nullable, physical_position::value, physical_representation::handle, 8, 8);
}
finally {
	Generic_Policy::select_projected_locals($previous);
}

foreach ([new generic_parameter_type('T', 0), type_void::instance()] as $type) {
	if (Physical_Storage::describe($type, physical_position::value) !== null) {
		throw new \RuntimeException("Unexpected concrete layout for $type->name");
	}
}
echo "Physical leaf descriptions passed\n";
