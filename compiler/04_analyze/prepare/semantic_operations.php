<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/conversions.php';
/**
 * Select payload operations after evaluation order, carrier projection and destination
 * selection are established. Return the compact facts stored on the existing expression.
 * Stage 3. Share promotion rules for concrete operands and promised binder operations.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::OPERATIONS, Responsibility::CONVERSIONS)]
#[MigrationPending('M03')]
final class Semantic_Operations
{
	use Preparation_Conversions;

	/** A mixed Integer relationship has one promised operand and one published word.
	 * Independent binders never unify merely because a caller substitutes the same type. */
	private static function integer_pair(type_definition $left, type_definition $right): ?bool
	{
		$first = $left instanceof generic_parameter_type;
		$binder = $first ? $left : $right;
		if (!$binder instanceof generic_parameter_type || !$binder->promises(Generic_Capabilities::INTEGER)
			|| !type_registry::is_integer_word($first ? $right : $left)) return null;
		return $first;
	}

	/**
	 * The calculation result can differ from both the execution domain and the final storage.
	 * Stage 3. Share promotion rules for concrete operands and promised binder operations.
	 */
	#[Migrated('M03')]
	#[Action('calculation')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_OPERATION)]
	public static function calculation(type_definition $left, binary_operator $operator, type_definition $right,
		flavor $flavor, bool $compound, ?type_definition &$execution, ?int &$lc, ?int &$rc, ?int &$back): ?type_definition
	{
		$execution = null;
		$lc = $rc = $back = value_conversion::identity;
		if (!$left->binary_syntax_allowed($operator, $flavor) || ($compound && !$left->supports_compound($operator))) return null;

		if ($left instanceof generic_parameter_type || $right instanceof generic_parameter_type) {
			if ($left === $right && !$left->promises(Generic_Capabilities::INTEGER)) {
				$execution = $left;
				return $left->binary_result($operator, $right);
			}
			$first = $left === $right ? true : self::integer_pair($left, $right);
			if ($first === null) return null;
			$execution = type_registry::integer_promotion($operator, $compound, $first, $right instanceof generic_parameter_type,
				$first ? $left : $right, $lc, $rc, $back);
			if (!$execution) return null;
		} else {
			$execution = type_registry::numeric_promotion($left, $right, $operator, $compound, $lc, $rc, $back);
		}
		if ($execution !== null) {
			return $execution->binary_result($operator, $execution)
				?? throw new \LogicException('Missing result for a generated numeric promotion');
		}
		$execution = $left;
		$result = $left->binary_result($operator, $right);
		return $compound && $result !== $left ? null : $result;
	}
}

/** The value relationship required by a bound exact comparison or hash key.
 * Width and descriptor naming belong to the physical consumer. */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::OPERATIONS, Responsibility::CAPABILITIES)]
#[MigrationPending('M03')]
enum exact_equality
{
	case text;
	case identity;
	case boolean;
	case floating;
	case optional;
	case integer;

	/** Null denotes a value without an applicable exact comparison contract. */
	public static function of(type_definition $type): ?self
	{
		if ($type->scalar_kind() === value_kind::string) return self::text;
		if (Resolved_Value::storage_mode($type) === value_storage_mode::shared) return self::identity;
		if ($type->scalar_kind() === value_kind::boolean) return self::boolean;
		if ($type->scalar_kind() === value_kind::floating) return self::floating;
		if (value_projection::resolve($type) === value_projection::nullable
			&& Physical_Storage::normalized_word_slot($type->operand_payload())) return self::optional;
		if ($type instanceof enum_type_definition || $type->integer_value_bits() !== null) return self::integer;
		return null;
	}
}
