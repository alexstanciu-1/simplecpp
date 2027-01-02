<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/descriptor.php';

/**
 * One concrete projection and the result transport it selects for the enclosing call.
 * Stage 3: resolve applied obligations using the concrete operation provider.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::GENERICS)]
#[Responsibilities(Responsibility::DESCRIPTORS, Responsibility::PROVIDERS)]
#[MigrationPending('M04')]
final class projection_binding
{
	/** PROPERTIES */
	/** Owns the concrete operand when the corresponding ABI projection is present. */
	public private(set) ?lowered_descriptor $descriptor;
	public private(set) bool $managed_output;
	public private(set) ?string $output;
	public private(set) ?string $element_member;
	public private(set) ?string $result_slot;

	/** CONSTRUCTOR */
	private function __construct(?lowered_descriptor $descriptor, bool $managed_output = false, ?string $output = null,
		?string $element_member = null, ?string $result_slot = null)
	{
		$this->descriptor = $descriptor;
		$this->managed_output = $managed_output;
		$this->output = $output;
		$this->element_member = $element_member;
		$this->result_slot = $result_slot;
	}

	/** STATIC METHODS */
	/**
	 * Resolve a prepared obligation without modifying the signature or the declaration.
	 * Stage 3: bind the prepared demand without revisiting generic or concrete syntax.
	 */
	#[Migrated('M04')]
	#[Action('projection_binding')]
	#[Consumes(Contract::SEMANTIC_OPERATION)]
	#[Produces(Contract::PHYSICAL_OPERATION)]
	public static function resolve(projection_requirement $demand, bool $forward_buffer = false): self
	{
		$reference = $demand->reference;
		$type = $demand->type;
		$projection = $reference->kind;
		if (in_array($projection, [generic_projection::storage, generic_projection::element, generic_projection::delivery, generic_projection::stride], true)
			&& generic_collection_layout::of($type) === generic_collection_layout::compact) {
			$role = $projection === generic_projection::storage ? descriptor_role::storage : descriptor_role::element;
			return self::provider($role, 'compact_' . compact_buffer::owner($type));
		}
		// The exact Runtime 2 error slot owns the same strong control pointer as a shared slot.
		if (Generic_Policy::projected_locals() && in_array($projection, [generic_projection::storage, generic_projection::element, generic_projection::delivery], true)
			&& carrier_storage::of($type) === carrier_storage::exception && Resolved_Value::record_owner($type) === null) {
			return self::provider(descriptor_role::element, 'shared');
		}
		return match ($projection) {
			generic_projection::member => self::member($type, $reference->member),
			generic_projection::hashing => self::provider(descriptor_role::key_hash, self::equality_provider($demand)),
			generic_projection::equality => self::equality($demand, $type),
			generic_projection::presence => self::provider(descriptor_role::presence, Generic_Requirements::presence($type)),
			generic_projection::initialize => $type instanceof record_type_definition
				? self::element($demand, $type, false, descriptor_role::initialize)
				: self::provider(descriptor_role::initialize, generic_collection_layout::of($type)->value),
			generic_projection::table => self::table($type),
			generic_projection::entry => $type->normalized_word_table() ? self::provider(descriptor_role::element, 'i64')
				: self::element($demand, $type->collection_element(), false),
			generic_projection::transfer => ($type instanceof private_value_transfer_type && Lowered_Declarations::owned_text_storage($type))
				|| Element_Provider::composed_record($type)
				? self::provider(descriptor_role::buffer, compact_buffer::slot($type)) : new self(null),
			generic_projection::buffer => self::provider($forward_buffer ? descriptor_role::forward_buffer : descriptor_role::buffer,
				compact_buffer::slot($type)),
			generic_projection::inline_buffer => self::provider(descriptor_role::buffer,
				Physical_Storage::compact_text_cell($type, true) ? 'shared' : compact_buffer::slot($type)),
			generic_projection::inline_codec => Physical_Storage::compact_text_cell($type, true)
				? self::provider(descriptor_role::inline_codec, 'text') : new self(null),
			generic_projection::stride => self::element($demand, $type, false),
			generic_projection::delivery, generic_projection::element => $projection === generic_projection::delivery
				&& Resolved_Value::shared_payload($type)?->required === $type ? self::provider(descriptor_role::required, 'shared')
				: self::element($demand, self::element_storage($type), $demand->result),
			// Exact closed words already have a complete LLVM lifetime provider.
			generic_projection::storage => Physical_Storage::direct_field_word($type)
				? self::element($demand, $type, false) : self::storage($type),
		};
	}

	/** Substitute the field ordinal against the same physical layout admitted by preparation. */
	private static function member(record_type_definition $row, int $ordinal /** uint32 */): self
	{
		$layout = record_projection::member_layout($row, $ordinal) ?? throw new \LogicException('Unqualified row member');
		$slot = $layout->offset . '_' . (int)$layout->normalized;
		return new self(new lowered_descriptor(descriptor_role::member, $slot, member: $layout));
	}

	/** Bind the native table wrapper independently of the row lifetime descriptor. */
	private static function table(type_definition $type): self
	{
		$kind = Generic_Requirements::table_policy($type);
		if ($kind !== 'hash_record' && $kind !== 'hash_record_string') return self::provider(descriptor_role::policy, $kind);
		$element = $type->collection_element();
		$row = 'r_' . Lowered_Declarations::symbol($element->name);
		$table = new table_provider($kind, $row, !Lowered_Declarations::managed_record($element));
		return new self(new lowered_descriptor(descriptor_role::policy, $table->name(), $table));
	}

	private static function provider(descriptor_role $role, string $slot): self
	{
		return new self(new lowered_descriptor($role, $slot));
	}

	private static function element_storage(type_definition $type): type_definition
	{
		return $type instanceof enum_type_definition ? $type->storage() : $type;
	}

	/** Hashing and comparison use the same provider width for each bound domain. */
	private static function equality_provider(projection_requirement $demand): string
	{
		$domain = $demand->comparison ?? throw new \LogicException('Unqualified comparison');
		if ($domain === exact_equality::integer) {
			$type = $demand->type;
			$storage = self::element_storage($type);
			$bits = 8 * Physical_Storage::integer_stride($storage);
			return $bits === 64 ? 'word' : (string)$bits;
		}
		return match ($domain) {
			exact_equality::text => 'text',
			exact_equality::identity => 'word',
			exact_equality::boolean => '8',
			exact_equality::floating => 'f64',
			exact_equality::optional => 'optional',
		};
	}

	private static function equality(projection_requirement $demand, type_definition $type): self
	{
		$kind = self::equality_provider($demand);
		if ($demand->sparse_equality && $kind === 'word') return self::provider(descriptor_role::key_equal, 'word');
		return self::provider(descriptor_role::equality, $kind === 'optional' ? carrier_storage::direct_name($type) : $kind);
	}

	/** Managed slots use element providers even when only storage was requested. */
	private static function storage(type_definition $type): self
	{
		if (Lowered_Declarations::shared_slot($type)) return self::provider(descriptor_role::element, 'shared');
		return match (generic_copy::of($type)) {
			generic_copy::scalar => self::provider(descriptor_role::storage, 'word'),
			generic_copy::managed => self::provider(descriptor_role::element, Element_Provider::managed_slot($type)),
			generic_copy::text => self::provider(descriptor_role::storage, 'string'),
			generic_copy::collection => self::provider(descriptor_role::storage, generic_collection_layout::of($type)->value),
			null => throw new \LogicException('Unqualified shared storage'),
		};
	}

	/** Aggregate slots retain their physical type through the result reload. */
	private static function element(projection_requirement $demand, type_definition $type, bool $result,
		descriptor_role $role = descriptor_role::element): self
	{
		if ($slot = Element_Provider::managed_slot($type)) return self::provider($role, $slot);
		if ($type instanceof native_field_value) return self::provider($role, Scalar_Function_Lowering::native_value_name($type));
		if ($type instanceof nullable_record_type_definition) {
			return new self(new lowered_descriptor($role, Lowered_Declarations::optional_record_name($type)), managed_output: $result);
		}
		if ($type->integer_value_bits() === 64) return self::provider($role, 'i64');
		if ($type->scalar_kind() === value_kind::string) return self::provider($role, 'string');
		if ($layout = generic_collection_layout::of($type)) return self::provider($role, $layout->value);
		if ($kind = Scalar_Function_Lowering::collection_slot($type)) return self::provider($role, $kind);
		if ($owner = Lowered_Declarations::sequence_handle($type)) return self::provider($role, $owner->value);
		if ($type instanceof record_type_definition && Lowered_Declarations::managed_record($type)) {
			if ($demand->whole_storage || Element_Provider::record_transfer($type)
				|| ($demand->members && vector_storage_kind::plain_slot($type, true))) {
				$kind = 'r_' . Lowered_Declarations::symbol($type->declaration->name());
				return new self(new lowered_descriptor($role, $kind), managed_output: $result, output: $result ? $kind : null);
			}
			return new self(new lowered_descriptor($role, 'string'), output: $result ? 'string' : null,
				element_member: $result ? current($type->declaration->fields)->short_name : null);
		}
		$kind = match (true) {
			$type instanceof record_type_definition => 'r_' . Lowered_Declarations::symbol($type->name),
			value_projection::resolve($type) === value_projection::nullable => carrier_storage::direct_name($type),
			default => Scalar_Function_Lowering::vector_word($type) ?? Lowered_Declarations::integer_layout_kind($type),
		};
		return new self(new lowered_descriptor($role, $kind), result_slot: $result ? $kind : null);
	}
}
