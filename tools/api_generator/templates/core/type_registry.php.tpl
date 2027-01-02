<?php

declare(strict_types=1);
namespace scpp\compiler;
@value_type_requires@require_once __DIR__ . '/vectors.php';
require_once __DIR__ . '/interfaces.php';
require_once __DIR__ . '/carriers.php';
require_once __DIR__ . '/hashes.php';
@optional_requires@
// Generated from runtime compiler module metadata. Do not edit.
/** Value kinds shared by static providers and runtime tag observations. */
enum value_kind: int
{
	public const int ALL = @all_kinds@;
	@value_kinds@
}

/** Physical behavior of an admitted normalized integer operation. */
enum integer_strategy
{
	case arithmetic;
	case bitwise;
	case quotient;
	case shift;
}

/** Direct source-name registration; no runtime metadata parsing, descriptor lookup or per-use allocation. */
final class type_registry
{
	public const int INTEGER_COMMON_MAX = @integer_common_max@;
	public const array INTEGER_UNARY = [@integer_unary@];
	public const array INTEGER_UPDATES = [@integer_updates@];
	public const bool INTEGER_CONDITION = @integer_condition@;
	public const bool INTEGER_PHP_OUTPUT = @integer_php_output@;
	public const array COLLECTION_TRANSPORT = @collection_transport@;
	public const array COLLECTION_ROLES = @collection_roles@;
	public const array STANDARD_COLLECTIONS = @standard_collections@;
	public const array GENERIC_FLAGS = @generic_flags@;
	public const array CAPABILITY_FLAGS = @capability_flags@;
	public const int CONSTRAINT_MASK = @constraint_mask@;
	public const array GENERIC_IMPLICATIONS = @generic_implications@;
	@record_result_header@public const array POSITION_INDEX_KEYS = @position_keys@;
	public const array STRING_PROVIDER = @string_provider@;
	public const array COLLECTION_LITERAL_DEFAULTS = @collection_literal_defaults@;
	public const array BOXED_STORAGE = @boxed_storage@;
	public const ?array INLINE_BOXED_SCALARS = @inline_boxed_scalars@;
	public const array PRECOMPILED_OPTIONALS = @precompiled_optionals@;
	public const ?string OPTIONAL_TABLE_VALUE = @optional_table_value@;
	public const array OPTIONAL_COLLECTION_HEADERS = @collection_headers@;
	public const array NATIVE_STORAGE = @native_storage@;
	public const array BUILDER_OPERATIONS = @builder_operations@;
	public const array BUILDER_HEADERS = @builder_headers@;
	public const array MODULE_VALUE_HEADERS = @module_value_headers@;
	public const array MODULE_CARRIER_HEADERS = @module_carrier_headers@;
	public const array RESOURCE_HANDLE_HEADERS = @resource_handle_headers@;
	/** @var array<string,array{payload:string,kind:string,size:int,alignment:int,offset:int,null:int}> */
	public const array NULLABLE_STORAGE = @nullable_storage@;

	public const bool HAS_AGGREGATE_RESULTS = @aggregate_results@;
	/** @var array<string,string> Service by authored result identity. Empty for the built-in scalar protocol. */
	public const array AUTHORED_AGGREGATE_RESULTS = @authored_aggregate_results@;
	public const array WORD_RESULTS = @word_results@;
	public const bool AUTHORED_ENUM_RESULTS = @authored_enum_results@;
	public const bool AUTHORED_RECORD_RESULTS = @authored_record_results@;
	public const bool AUTHORED_COMPACT_RECORD_SENTINELS = @authored_compact_record_sentinels@;
	public const bool AUTHORED_NULLABLE_RECORD_SENTINELS = @authored_nullable_record_sentinels@;
	public const bool AUTHORED_FALSE_INLINE_RECORDS = @authored_false_inline_records@;
	public const bool AUTHORED_SCALAR_VECTOR_RESET = @authored_scalar_vector_reset@;
	public const bool AUTHORED_SCALAR_HASH_RESET = @authored_scalar_hash_reset@;
	public const bool AUTHORED_TEXT_RECORD_RESET = @authored_text_record_reset@;
	public const bool AUTHORED_SHARED_COLLECTION_RESET = @authored_shared_collection_reset@;
	public const bool AUTHORED_COMPOSED_COLLECTION_RESET = @authored_composed_collection_reset@;
	public const bool AUTHORED_OWNER_RESULTS = @authored_owner_results@;
	public const bool AUTHORED_UNIQUE_RESULTS = @authored_unique_results@;
	public const bool HAS_MT_SEGMENTS = @mt_available@;
	public const bool HAS_ASYNC_FRAMES = @async_available@;
	public const bool COOPERATIVE_WORD_FRAMES = @cooperative_word_frames@;
	public const array COOPERATIVE_DELIVERY = [@cooperative_delivery@];

	/** Destruction of a fully constructed native storage slot. */
	public static function native_destructor(string $storage): ?native_destructor
	{
		static $destructors = [
@native_destructors@
		];
		if (isset(self::NATIVE_STORAGE[$storage]) || isset(self::OPTIONAL_COLLECTION_HEADERS[$storage])) return $destructors[$storage] ??= new native_destructor("scpp_{$storage}_drop");
		return $destructors[$storage] ?? null;
	}

@mt_result_binding@
	/** Runtime concrete values eligible for task storage when requested by an application. */
	public static function async_value(type_definition $type): bool
	{
		return match ($type::class) {
			@async_value_types@ => true,
			default => false,
		};
	}

	/** Source declaration spelling for a scalar identity used in generated companion signatures. */
	public static function scalar_source_spelling(string $identity): string
	{
		return match ($identity) {
@scalar_source_spellings@
			default => $identity,
		};
	}

	/** Type names introduced by the active providers into scpp::types. */
	public static function has_cpp_type_alias(string $name): bool
	{
		return match ($name) {
@cpp_type_aliases@
			default => false,
		};
	}

	/** Source module ownership also identifies omitted exports for diagnostics. Only resolve() grants a definition. */
	public static function required_module(string $name): ?string
	{
		return match ($name) {
@module_cases@
			default => null,
		};
	}

	/** Canonical core class binding, resolved independently of scalar names. */
	public static function exception(): ?type_exception
	{
		return @exception@;
	}

	public static function resolve(string $name): ?type_definition
	{
		return match ($name) {
@cases@
			default => null,
		};
	}

	/** Canonical numeric scalar identities supplied by the active metadata providers. */
	public static function is_numeric_scalar(type_definition $type): bool
	{
		return match ($type) {
@numeric_scalar_cases@
			default => false,
		};
	}

	/** Canonical promotion peer published by the current numeric module. */
	public static function is_integer_word(type_definition $type): bool
	{
		return $type === self::integer();
	}

	/** Only active arithmetic providers qualify, independently of storage width. */
	public static function is_integer_provider(type_definition $type): bool
	{
		$family = self::numeric_promotion_family($type);
		return $family === 1 || $family === 2;
	}

	/** Choose private enum storage from the generated widths, including module-gated source types. */
	public static function compact_enum_storage(int $minimum /** int64 */, int $maximum /** int64 */): type_definition
	{
		$candidates = $minimum < 0 ? [@signed_enum_storage@] : [@unsigned_enum_storage@];
		foreach ($candidates as $type) {
			if ($minimum >= $type::MINIMUM && $maximum <= $type::MAXIMUM) return $type::instance();
		}
		return self::integer();
	}

	/** Classify a prepared operation independently of the destination width. */
	public static function integer_operation(binary_operator $operator): ?integer_strategy
	{
		return match ($operator) {
@integer_strategies@			default => null,
		};
	}

	/** Universal calculation result before write-back. Both binder positions denote the same parameter. */
	public static function integer_guarantee(binary_operator $operator, bool $left_binder, bool $right_binder, bool $compound = false): ?string
	{
		return match (true) {
@integer_guarantees@			default => null,
		};
	}

	/** A result role describes the calculation before any narrowing store. Shifts
	 * preserve the left domain and use the right operand as an independent count. */
	public static function integer_promotion(binary_operator $operator, bool $compound, bool $left_binder,
		bool $right_binder, type_definition $binder, ?int &$left_conversion, ?int &$right_conversion, ?int &$write_back): ?type_definition
	{
		$role = self::integer_guarantee($operator, $left_binder, $right_binder, $compound);
		if (!$role) return null;
		if ($role === 'binder') return $binder;
		if (self::integer_operation($operator) === integer_strategy::shift) return self::integer();
		// Strict identity across different domains also needs the actual identity at binding.
		if ($left_binder !== $right_binder && in_array($operator, [@integer_identity_peers@], true)) return null;
		if ($role === 'boolean' && $left_binder && $right_binder) return $binder;
		$left_conversion = $left_binder ? value_conversion::integer_widen : value_conversion::identity;
		$right_conversion = $right_binder ? value_conversion::integer_widen : value_conversion::identity;
		$write_back = $compound && $left_binder ? value_conversion::integer_checked : value_conversion::identity;
		return self::integer();
	}

	/** Only authorize conversions available to every Integer substitution. */
	public static function integer_conversion(conversion_context $context, bool $to_binder): ?int /** ?uint16 */
	{
		return match ($context) {
@integer_conversions@			default => null,
		};
	}

@numeric_promotion@
	/** Admitted scalar identities for strict equality independently of numeric promotion. */
	public static function strict_scalar_identity_peer(type_definition $type): bool
	{
		return match ($type) {
@identity_peers@			default => false,
		};
	}

	/** Syntactic argument contract, available before names and storage providers resolve. */
	public const array EXTENT_FAMILIES = [@extent_families@];

	/** Source helper names mapped to the receiver capability required for lookup. */
	public const array COLLECTION_LOOKUPS = @lookup_roles@;
	/** Alternate source families use the same canonical specialization as their storage provider. */
	public const array STORAGE_FAMILIES = [@storage_families@];
	/** Only the first (element or mapped value) argument can receive this grant. */
	public const array OWNED_CALLABLE_ELEMENTS = [@owned_callable_elements@];

	/** Generic family registration is independent of whether a specialization was published. */
	public static function generic_arity(string $name): ?int /** uint8|null */
	{
		return match (self::STORAGE_FAMILIES[$name] ?? $name) {
			'buffer' => 1,
			'weak_hash', 'weak_key_map' => 2,
@generic_arity@
			default => null,
		};
	}

	/** Create an approved concrete collection; canonical element/key owners cache the result. */
	public static function application_collection(string $family, type_definition $element, ?type_definition $second): ?type_definition
	{
		if ($family === 'weak_key_map') return weak_key_map_type::specialize($element, $second);
		if ($family === 'weak_hash') return weak_hash_type::specialize($element, $second);
@application_specializations@		return null;
	}

	public static function mapped_sequence(type_definition $element): ?type_definition
	{
		return @mapped_sequence@;
	}

	public static function positional_subset(type_definition $element): ?type_definition
	{
		return @positional_subset@;
	}

	public static function specialize(string $family, type_definition $element, ?type_definition $second = null): ?type_definition
	{
@specializations@		return null;
	}

	/** Literal spelling lookup is generated; parser retains syntax and does not settle facts. */
	public static function literal(string $word): ?type_definition
	{
		return match ($word) {
@literal_cases@
			default => null,
		};
	}

	/** Dispatch the bounded literal family; traversal and declaration resolution remain outside definitions. */
	public static function prepare_literal(ast_expression $value): void
	{
		$type = self::literal_type($value);
		if ($type === null) {
			throw new diagnostic($value->source(), $value->byte_start(), 'Unsupported scalar literal');
		}
		$type->prepare_literal($value);
	}

	/** Identify literal families without preparing values; publication uses this for inferred global contracts. */
	public static function literal_type(ast_expression $value): ?type_definition
	{
		return match (true) {
@family_cases@
			default => null,
		};
	}

@family_accessors@
}

/** Published fixed-arity runtime call signatures, shared across source units. */
final class runtime_functions
{
	public static function free(string $key, flavor $flavor): runtime_function|runtime_overloads|inferred_runtime_factory|null
	{
		return self::resolve($key) ?? self::resolve($flavor->name . ':' . $key);
	}

	public static function resolve(string $key): runtime_function|runtime_overloads|inferred_runtime_factory|null
	{
		static $bindings = [];
		return match ($key) {
@runtime_cases@
			default => null,
		};
	}
}

/** Integer constants published by the PHP runtime provider. */
final class runtime_constants
{
	public static function integer(string $key): ?runtime_integer_constant
	{
		static $constants = [];
		return match ($key) {
@integer_constants@
			default => null,
		};
	}
}
