<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Storage capabilities for records whose fields can use native member-wise lifetime.
 * Stage 3: use validated storage providers for concrete and projected members.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::TYPES)]
#[Responsibilities(Responsibility::REPRESENTATIONS, Responsibility::PROVIDERS)]
#[MigrationPending('M02')]
final class lowered_stored_value
{
	/** Lowered storage kind => [native spelling, reserved 64-bit words]. */
	public const array NATIVE_MEMBERS = [
		'string' => [lowered_slot_layout::TEXT_TYPE, lowered_slot_layout::TEXT_WORDS],
		'vector' => ['scpp::vector_int64', 4],
		'vector_string' => ['scpp::vector_string', 4],
		'vector_bool_t' => ['scpp::vector_bool_t', 3],
	];

	public function __construct(public private(set) string $source_name)
	{
	}

	/** This slice uses an authored drop around native member copy, move and destruction. */
	public static function from(record_type_definition $type): ?self
	{
		return $type->declaration->method('__destruct') !== null && Lowered_Declarations::managed_record($type) && self::native_members($type)
			? new self($type->declaration->name()) : null;
	}

	/** Select a directly embeddable member by its storage contract. Native spelling is output only. */
	public static function direct_member(type_definition $member, bool $allow_wrappers): bool
	{
		if (Lowered_Declarations::integer($member) || Scalar_Function_Lowering::word_scalar($member)) return true;
		$kind = $member->scalar_kind() === value_kind::string ? 'string' : ($allow_wrappers ? vector_storage_kind::of($member)?->value : null);
		return $kind !== null && isset(self::NATIVE_MEMBERS[$kind]);
	}

	/** Check that every embedded member supports native copy, move and destruction. */
	public static function native_members(record_type_definition $type, bool $sequences = false): bool
	{
		if ($type->declaration->kind !== record_kind::structure || $type->base() !== null || !$type->declaration->fields) return false;
		foreach ($type->declaration->fields as $field) {
			$member = $field->type_def();
			// An owning sequence carries its own element operations. Do not recurse into its elements.
			if ($sequences && native_index_layout::of($member) === native_index_layout::dense
				&& vector_storage_kind::of($member) === vector_storage_kind::sequence) continue;
			if ($member instanceof record_type_definition) {
				if ($member->declaration->method('__destruct') !== null || ($sequences && $member->declaration->is_restricted_union)
					|| !self::native_members($member, $sequences)) return false;
			} elseif (!self::direct_member($member, true)) return false;
		}
		return true;
	}
}
