<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/representations.php';

require_once __DIR__ . '/providers.php';

require_once __DIR__ . '/physical_binding.php';

/**
 * Select a recipe from settled storage. The caller sequences evaluation, publication and unwind.
 * Stage 3: bind the same approved operation for direct and descriptor operands.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::PHYSICAL_RESOLUTION, Responsibility::PROVIDERS)]
#[MigrationPending('M03')]
final class Physical_Resolver
{
	use Lowering_Representations;

	use Lowering_Providers;

	/** The caller forwards a typed entry until a concrete substitution supplies its definition. */
	public static function call_entry(typed_adapter_requirement $requirement, string|int $target): physical_call_binding
	{
		return is_int($target) ? new physical_call_binding($requirement, "adapter$target", $target)
			: new physical_call_binding($requirement, $target, null);
	}

	/**
	 * Select a word primitive only for an admitted arithmetic domain. Floating and transport recipes stay native.
	 * Stage 3: preserve width restoration for both applied and concrete integers.
	 */
	#[Migrated('M03')]
	#[Action('integer_operation')]
	#[Consumes(Contract::SEMANTIC_OPERATION)]
	#[Produces(Contract::PHYSICAL_OPERATION)]
	public static function integer(binary_operator|unary_operator|update_operator $op, type_definition $execution,
		?lowered_descriptor $descriptor = null): ?physical_integer_binding
	{
		// A step can use a binary primitive without requiring that binary operation on the source type.
		$primitive_op = match ($op) {
			unary_operator::positive => null,
			unary_operator::negative, update_operator::decrement => binary_operator::subtract,
			unary_operator::bit_not => binary_operator::bit_xor,
			update_operator::increment => binary_operator::add,
			default => $op,
		};
		if (!$primitive_op || !($strategy = type_registry::integer_operation($primitive_op))) return null;
		if ($execution instanceof generic_parameter_type) {
			$available = match (true) {
				$op instanceof unary_operator => $execution->unary_result($op) === $execution,
				$op instanceof update_operator => $execution->supports_update($op),
				default => $execution->integer_operation($op),
			};
			if (!$available) return null;
			if ($descriptor?->role !== descriptor_role::parameter) throw new \LogicException('Missing Integer execution projection');
		} elseif ($descriptor || !$execution->integer_fits_int64() || !type_registry::is_numeric_scalar($execution)) return null;
		$restore = self::restores_width($execution, $descriptor);
		// A signed word keeps native overflow semantics in every body. A projected domain can require wrapping.
		$wrap = $descriptor !== null;
		$primitive = match ($strategy) {
			integer_strategy::arithmetic => match ($primitive_op) {
				binary_operator::add => $wrap ? scalar_opcode::wrapping_add : scalar_opcode::add,
				binary_operator::subtract => $wrap ? scalar_opcode::wrapping_subtract : scalar_opcode::subtract,
				// A uint32 product can exceed signed i64 before width restoration.
				binary_operator::multiply => $wrap || $restore ? scalar_opcode::wrapping_multiply : scalar_opcode::multiply,
			},
			integer_strategy::bitwise => match ($primitive_op) {
				binary_operator::bit_and => scalar_opcode::bit_and,
				binary_operator::bit_or => scalar_opcode::bit_or,
				binary_operator::bit_xor => scalar_opcode::bit_xor,
			},
			integer_strategy::quotient => $primitive_op,
			integer_strategy::shift => $primitive_op === binary_operator::shift_left ? scalar_opcode::shift_left : scalar_opcode::shift_right,
		};
		// Native shifts restore their own width. A projected left shift can discard high bits.
		if ($strategy === integer_strategy::shift) $restore = $descriptor !== null && $primitive_op === binary_operator::shift_left;
		return new physical_integer_binding($primitive, $execution, $descriptor,
			$restore ? self::cast_primitive(scalar_opcode::truncate_integer, $descriptor) : null);
	}

	/** Arithmetic, unary operations and updates restore the same declared width. */
	public static function restores_width(type_definition $type, ?lowered_descriptor $descriptor): bool
	{
		return $descriptor !== null || Lowered_Declarations::subword_integer($type);
	}

	/** Resolve a prepared conversion of a captured word. Null leaves conversion to the native adapter. */
	public static function integer_conversion(int $conversion /** uint16 */, type_definition $input, type_definition $target,
		?lowered_descriptor $descriptor = null): ?physical_integer_binding
	{
		if ($conversion === value_conversion::integer_checked
			&& ($descriptor || (Lowered_Declarations::subword_integer($target) && $input->integer_fits_int64()))) {
			return self::integer_cast(scalar_opcode::checked_integer, $target, $descriptor);
		}
		if (in_array($conversion, [value_conversion::floating_integer_checked, value_conversion::floating_integer_proven], true)
			&& $target->integer_fits_int64()) {
			return self::integer_cast(scalar_opcode::float_to_integer, $target, $descriptor);
		}
		return null;
	}

	/** Restoration discards high bits. A checked conversion must instead fail before any destination write. */
	public static function integer_cast(scalar_opcode $op, type_definition $target, ?lowered_descriptor $descriptor = null,
		bool $carrier_word = false): physical_integer_binding
	{
		if ($target instanceof generic_parameter_type) {
			if ((!$target->promises(Generic_Capabilities::INTEGER) && !($carrier_word && $op === scalar_opcode::checked_integer))
				|| $descriptor?->role !== descriptor_role::parameter) {
				throw new \LogicException('Missing Integer conversion projection');
			}
		} elseif ($descriptor || !$target->integer_fits_int64() || !type_registry::is_numeric_scalar($target)) {
			throw new \LogicException('Invalid integer conversion');
		}
		return new physical_integer_binding(self::cast_primitive($op, $descriptor), $target, $descriptor);
	}

	/** The same truncation restores a calculated result and implements a standalone width-preserving update. */
	private static function cast_primitive(scalar_opcode $op, ?lowered_descriptor $descriptor): scalar_opcode|element_action
	{
		return match ($op) {
			scalar_opcode::checked_integer => $descriptor ? element_action::checked : $op,
			scalar_opcode::truncate_integer => $descriptor ? element_action::truncate : $op,
			scalar_opcode::float_to_integer => $descriptor ? throw new \LogicException('Unsupported projected conversion') : $op,
			default => throw new \LogicException('Invalid integer conversion'),
		};
	}

	/** Bind one dense element against this function's available layouts and drop entries.
	 * @param array<string,lowered_layout> $records
	 * @param array<string,lowered_destructor> $destructors
	 */
	public static function element(string $slot, array $records, array $destructors, bool $authored_forward = false): physical_element_binding
	{
		$record = $records[$slot] ?? null;
		$owner = compact_buffer::nested_owner($slot);
		$kind = match (true) {
			compact_buffer::trivial($slot), $record?->scalar_union_slot !== null => physical_element_kind::trivial,
			inline_box_type_definition::has_private_materialized() && isset(type_registry::BOXED_STORAGE[$slot]) => physical_element_kind::boxed,
			$record?->tagged_text_empty_case !== null => physical_element_kind::tagged_text,
			$record?->tagged_range() => physical_element_kind::tagged,
			$slot === 'nullable_string', $record?->nullable_element() => physical_element_kind::nullable,
			$record !== null => physical_element_kind::compound,
			$slot === 'shared' => physical_element_kind::strong,
			$slot === 'weak' => physical_element_kind::weak,
			$slot === 'string' => physical_element_kind::text,
			$slot === 'text_builder' => physical_element_kind::builder,
			$owner !== null => physical_element_kind::dense_owner,
			default => physical_element_kind::unavailable,
		};
		$discard = false;
		if ($record?->nullable_inline_element) {
			$payload = $record->fields['payload'];
			$discard = isset($destructors[$payload]) || ($records[$payload]->subobject_drops ?? []) !== [];
		} elseif ($kind === physical_element_kind::dense_owner && !compact_buffer::erased_owner($owner)) {
			// Wide and inline owners are descriptor leaves. Their private copies can still own authored rows.
			$leaf = compact_buffer::child($owner);
			while (($child = compact_buffer::dense_child($leaf)) !== null) $leaf = $child;
			$discard = isset($records[$leaf]);
		}
		return new physical_element_binding($slot, $record, $kind, $owner, $discard, $authored_forward);
	}

	/**
	 * An ABI operand can describe a member, a native slot or an ordered descriptor parameter.
	 * Stage 3: bind storage and failure behavior before either path emits instructions.
	 */
	#[Migrated('M03')]
	#[Action('resolve_operation')]
	#[Consumes(Contract::SEMANTIC_OPERATION)]
	#[Produces(Contract::PHYSICAL_OPERATION)]
	public static function resolve(physical_operation $operation, physical_target $target, string $kind,
		?lowered_layout $child = null, bool $table = false, bool $move_strings = false, bool $word = false,
		?string $private_range = null, ?string $source_kind = null, bool $replace_guard = false): physical_binding
	{
		if ($target === physical_target::descriptor) return self::descriptor($operation, $kind, $word, $private_range);
		if ($target === physical_target::owner) {
			return new physical_binding($operation, physical_route::intrinsic, $kind, match ($operation) {
				physical_operation::initialize => physical_primitive::empty_owner,
				physical_operation::relocate => physical_primitive::transfer_owner,
				default => throw new \LogicException('Expected fresh owner storage'),
			});
		}
		if ($target === physical_target::record) {
			if (!$child || !$child->managed_value || !in_array($operation, [physical_operation::acquire, physical_operation::retire], true)) {
				throw new \LogicException('Unqualified record provider');
			}
			return new physical_binding($operation, physical_route::composed, $kind,
				$child->optional_payload !== null ? physical_primitive::optional_record : physical_primitive::product,
				$operation === physical_operation::acquire);
		}
		if ($target === physical_target::owned) {
			if ($operation !== physical_operation::retire) throw new \LogicException('Expected an initialized owned slot');
			// All tagged word payloads share the same error-owner retirement operation.
			$drop = lowered_word_result::tryFrom($kind) ? builtin_drop::word_result : type_registry::native_destructor($kind);
			return new physical_binding($operation, $drop ? physical_route::provider : physical_route::intrinsic,
				$kind, $drop ?? builtin_drop::from($kind));
		}
		if ($target === physical_target::handle) return self::handle($operation, $kind);
		if ($target === physical_target::native) return self::native($operation, $kind, $replace_guard);
		if ($target === physical_target::snapshot) {
			if (!$operation->consumes()) throw new \LogicException('Snapshot transfer requires an independent source');
			if (field_lifetime::guarded($kind)) return self::native($operation, $kind, $replace_guard);
			$source = $source_kind ?? $kind;
			return self::provider($operation, $kind, self::move_provider($source)
				? scalar_opcode::collection_move_replace : scalar_opcode::collection_assign);
		}
		if ($operation === physical_operation::discard || $operation === physical_operation::retire) {
			$private = $operation === physical_operation::discard && $private_range !== null
				&& (lowered_descriptor::forward_slot($private_range) !== null || ($child?->composed_range && $child->range_source !== null));
			return self::release($operation, physical_route::intrinsic, $kind, $private ? $private_range : null);
		}
		return self::member($operation, $kind, $child, $table, $move_strings);
	}

	/** The ABI permits private rollback only through a separately qualified companion. */
	private static function release(physical_operation $operation, physical_route $route, string $kind, ?string $range): physical_binding
	{
		return new physical_binding($operation, $route, $kind,
			$range === null ? physical_primitive::release : physical_primitive::release_private, private_range: $range);
	}

	/** A narrow stage normalizes into a word field. Other commits exchange storage and retire the displaced value. */
	public static function commit_word(scalar_place $target, lowered_descriptor $provider): ?lowered_integer_width
	{
		if (($provider->role !== descriptor_role::element) || ($target->type !== 'i64')) {
			return null;
		}
		$bits = lowered_slot_layout::narrow_bits($provider->slot);
		return $bits === null ? null : new lowered_integer_width($bits, $provider->slot[0] === 'i');
	}

	/** A symbolic copy can fail even when some callers bind trivial providers. */
	private static function descriptor(physical_operation $operation, string $kind, bool $word, ?string $range): physical_binding
	{
		if ($operation === physical_operation::retire || $operation === physical_operation::discard) {
			return self::release($operation, physical_route::descriptor, $kind, $operation === physical_operation::discard ? $range : null);
		}
		$action = match ($operation) {
			physical_operation::acquire => $word ? element_action::bytes : element_action::copy,
			physical_operation::replace => element_action::replace,
			physical_operation::commit => element_action::commit,
			default => throw new \LogicException('Missing descriptor operation'),
		};
		return new physical_binding($operation, physical_route::descriptor, $kind, $action,
			$action === element_action::copy || $action === element_action::replace);
	}

	/** Keep native effects identical for standalone values and guarded fields. */
	public static function field_may_throw(string $kind, field_lifetime $entry): bool
	{
		$profile = type_registry::NATIVE_STORAGE[$kind];
		return match ($entry) {
			field_lifetime::start => $profile['fallible_default'],
			field_lifetime::copy, field_lifetime::copy_new => $profile['fallible_copy'],
			default => false,
		};
	}

	private static function move_provider(string $kind): bool
	{
		return isset(type_registry::NATIVE_STORAGE[$kind]) || in_array($kind, lowered_layout::VECTOR_MEMBERS, true);
	}

	private static function provider(physical_operation $operation, string $kind, scalar_opcode $opcode): physical_binding
	{
		return new physical_binding($operation, physical_route::provider, $kind, $opcode, $opcode->may_throw());
	}

	/** An initialized record shell may already own empty members. String consumption is independent of header transfer. */
	private static function member(physical_operation $operation, string $kind, ?lowered_layout $child, bool $table,
		bool $move_strings): physical_binding
	{
		if ($operation === physical_operation::initialize) throw new \LogicException('Member copy requires a source');
		$transfer = $operation->consumes();
		if (field_lifetime::guarded($kind)) return self::native($operation, $kind, false);
		if ($kind === 'shared' || $kind === 'weak') return self::handle($operation, $kind);
		if (isset(type_registry::BOXED_STORAGE[$kind])) return self::provider($operation, $kind, scalar_opcode::box_assign);
		if ($kind === 'exception') return self::provider($operation, $kind, scalar_opcode::error_assign);
		if ($kind === 'sequence') return new physical_binding($operation, physical_route::intrinsic, $kind,
			$transfer ? sequence_assignment::move : sequence_assignment::copy, !$transfer);
		if ($kind === 'string') return new physical_binding($operation, physical_route::provider, $kind,
			$move_strings ? string_transfer::move : string_transfer::replace, !$move_strings);
		if ($transfer && ($kind === 'nullable_string' || self::move_provider($kind))) {
			return self::provider($operation, $kind, scalar_opcode::collection_move_replace);
		}
		if ($kind === 'nullable_string') return new physical_binding($operation, physical_route::intrinsic, $kind, physical_primitive::nullable_text, true);
		if (isset(lowered_layout::OPTIONAL_COLLECTION_WORDS[$kind])) return self::provider($operation, $kind, scalar_opcode::error_assign);
		if ($table || isset(lowered_layout::NATIVE_FIELDS[$kind]) || in_array($kind, [...lowered_layout::VECTOR_MEMBERS,
			...lowered_layout::APPLICATION_HASH_MEMBERS, ...lowered_layout::HASH_MEMBERS], true)) {
			return self::provider($operation, $kind, scalar_opcode::collection_assign);
		}
		if ($child?->optional_payload !== null || $child?->managed_value) {
			return new physical_binding($operation, physical_route::composed, $kind,
				$child->optional_payload !== null ? physical_primitive::optional_record : physical_primitive::product, true);
		}
		return new physical_binding($operation, physical_route::direct, $kind, physical_primitive::direct);
	}
}
