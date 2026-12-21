<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Storage capabilities for records whose fields can use native member-wise lifetime. */
final readonly class lowered_stored_value
{
	/** Lowered storage kind => [native spelling, reserved 64-bit words]. */
	public const array NATIVE_MEMBERS = [
		'string' => [lowered_slot_layout::TEXT_TYPE, lowered_slot_layout::TEXT_WORDS],
		'vector' => ['scpp::vector_int64', 4],
		'vector_string' => ['scpp::vector_string', 4],
		'vector_bool_t' => ['scpp::vector_bool_t', 3],
	];

	public function __construct(public string $source_name)
	{
	}

	/** This slice uses an authored drop around native member copy, move and destruction. */
	public static function from(record_type_definition $type): ?self
	{
		return $type->declaration->method('__destruct') !== null && Lowered_Declarations::managed_record($type) && self::native_members($type)
			? new self($type->declaration->name()) : null;
	}

	/** Check that every embedded member supports native copy, move and destruction. */
	private static function native_members(record_type_definition $type): bool
	{
		if ($type->declaration->kind !== record_kind::structure || $type->base() !== null || !$type->declaration->fields) return false;
		foreach ($type->declaration->fields as $field) {
			$member = $field->type_def();
			if ($member instanceof record_type_definition) {
				if ($member->declaration->method('__destruct') !== null || !self::native_members($member)) return false;
			} elseif (!Lowered_Declarations::integer($member) && !Scalar_Function_Lowering::word_scalar($member)
				&& !in_array(ltrim($member->cpp_type(), ':'), array_column(self::NATIVE_MEMBERS, 0), true)) return false;
		}
		return true;
	}
}
