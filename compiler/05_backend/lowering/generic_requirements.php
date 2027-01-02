<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * One substituted demand. A writable argument never selects the result representation.
 * Stage 3. Keep the substituted type and its writable input requirements independent of result delivery.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::GENERICS)]
#[Responsibilities(Responsibility::DESCRIPTORS, Responsibility::REPRESENTATIONS)]
#[MigrationPending('M04')]
final class projection_requirement
{
	public function __construct(public private(set) physical_projection $reference,
		public private(set) type_definition $type, public private(set) bool $result,
		public private(set) bool $whole_storage, public private(set) bool $members,
		public private(set) bool $sparse_equality, public private(set) ?exact_equality $comparison)
	{
	}
}

/**
 * Derive the ordered private signature from the current graph without caching a partial child.
 * Stage 3. Resolve substituted requirements in declaration order before lowering assigns private signature slots.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::GENERICS)]
#[Responsibilities(Responsibility::PROVIDERS, Responsibility::SIGNATURES)]
#[MigrationPending('M04')]
final class Generic_Requirements
{
	/** An absent slot must be inert before the fallback constructs a new value in place. */
	public static function presence(type_definition $type): ?string
	{
		if (!Resolved_Value::allows_absence($type)) return 'always';
		if (Generic_Policy::projected_locals() && Physical_Storage::published_optional_text($type)
			&& Physical_Storage::describe($type, physical_position::value)?->representation === physical_representation::tagged
			&& Element_Provider::range($type)) return 'text';
		$payload = Resolved_Value::implicit_nullable_payload($type);
		return $payload && Physical_Storage::direct_field_word($payload) ? 'word' : null;
	}

	/** Use the native key policy only for layouts with published entry and traversal operations. */
	public static function table_policy(type_definition $type): ?string
	{
		if (!$type instanceof native_table_storage_type) return null;
		$element = $type->collection_element();
		$key = $type->collection_key();
		if ($element->signed_word_scalar() && Resolved_Value::storage_mode($key) === value_storage_mode::shared) return 'hash_owner';
		if ($key->signed_word_scalar() || $key->scalar_kind() === value_kind::string) {
			if (self::presence($element) === 'word')
				return $key->signed_word_scalar() ? 'hash_optional_word' : 'hash_string_optional_word';
			if (Resolved_Value::shared_payload($element) !== null)
				return $key->signed_word_scalar() ? 'hash_integer_owner' : 'hash_callable';
			if (Element_Provider::writable_product($element) && $element->declaration->is_data
				&& vector_storage_kind::plain_slot($element, true))
				return $key->signed_word_scalar() ? 'hash_record' : 'hash_record_string';
		}
		return (generic_collection_layout::of($type) ?? $type->normalized_word_table())?->table_policy();
	}

	/** A fixed copy needs no record staging. Replacement reserves both incoming and displaced records.
	 * @param array<int,type_definition> $actuals */
	public static function copies(array $actuals, ?int $snapshots /** uint32 */): bool
	{
		foreach ($actuals as $type) {
			if (Element_Provider::fixed_slot($type)) continue;
			if ($snapshots === null || !Element_Provider::record_transfer($type)
				|| !Physical_Storage::fits_record($type, $snapshots + 2)) return false;
		}
		return true;
	}

	/** One synchronous input, with an addressable borrow or a private value snapshot. */
	public static function callback_provider(callback_type_definition $type): bool
	{
		if (!$type->unary_value_result()
			|| (!Physical_Storage::direct_field_word($type->result) && !Physical_Storage::byte_member($type->result)
				&& !$type->result instanceof generic_parameter_type)) return false;
		$input = $type->inputs[0];
		if ($input instanceof generic_parameter_type) return true;
		return match ($type->input_mode(0)) {
			passing_mode::reference => Physical_Storage::normalized_word_slot($input),
			passing_mode::readonly_reference => Physical_Storage::normalized_word_slot($input)
				|| (native_index_layout::of($input) === native_index_layout::dense && vector_storage_kind::of($input) !== null),
			passing_mode::value => Physical_Storage::direct_field_word($input) || Physical_Storage::byte_member($input)
				|| Resolved_Value::storage_mode($input) === value_storage_mode::shared,
			default => false,
		};
	}

	/** Resolve a declaration path or a free collection role against this application. */
	public static function source(shared_generic_plan $plan, ast_function_declaration|generic_call_binding $header,
		physical_projection $reference): type_definition
	{
		$slot = $reference->slot;
		if ($plan->record) return record_projection::provider_type($header, $slot, $reference->kind);
		if ($plan->collection === generic_collection_projection::table) {
			$table = $header instanceof generic_call_binding ? $header->parameter_type(0) : $header->parameters[0]->type_def();
			if ($reference->table_input()) return $table;
			return $slot === 0 ? $table->collection_element() : $table->collection_key();
		}
		$binders = record_projection::binders($header);
		if ($plan->vector_output && $slot === count($binders)) return $header->return_type_def();
		if (isset($binders[$slot])) return $binders[$slot];
		$input = array_search($slot, $plan->inputs, true);
		if ($input === false) throw new \LogicException('Unbound physical parameter');
		return $header instanceof generic_call_binding ? $header->parameter_type($input) : $header->parameters[$input]->type_def();
	}

	/**
	 * A free table binds its physical value at position zero, independently of declaration order.
	 * Stage 3. Derive projected binder demands from the same resolved operations as concrete uses.
	 */
	#[Migrated('M04')]
	#[Action('bind_requirements')]
	#[Consumes(Contract::PHYSICAL_PLAN)]
	#[Produces(Contract::PHYSICAL_OPERATION)]
	public static function bind(shared_generic_plan $plan, physical_projection $reference, type_definition $type): projection_requirement
	{
		$result = !$plan->record && $plan->collection === generic_collection_projection::table ? 0 : $plan->result;
		$delivery = !$plan->fixed_result && $reference->destination === null
			&& ($reference->slot === $result || $reference->slot === 'result');
		return new projection_requirement($reference, $type, $delivery, $plan->storage_only,
			$plan->record?->has_members($reference->slot) ?? false, $plan->record?->has_sparse() ?? false,
			match ($reference->kind) {
				generic_projection::hashing, generic_projection::equality => exact_equality::of($type),
				default => null,
			});
	}

	/** @return array<string,physical_projection> Stable descriptor names in binder order. */
	public static function ordered(shared_generic_plan $plan): array
	{
		$providers = self::values($plan);
		foreach ($plan->destinations as $index => $slot) $providers["slot$index"] = new physical_projection($slot, generic_projection::element, $index);
		return $providers;
	}

	/** @return array<string,physical_projection> */
	public static function values(shared_generic_plan $plan): array
	{
		// Projected calls already rebound every child layout through its own call edge.
		// A transitive use says nothing about the caller's result binder.
		if ($plan->record) return $plan->record->providers;
		$layouts = [];
		if (isset($plan->uses['buffer'])) $layouts['layout' . $plan->result] = new physical_projection($plan->result, generic_projection::buffer);
		if (isset($plan->uses['inline-buffer'])) {
			$layouts['inline_layout' . $plan->result] = new physical_projection($plan->result, generic_projection::inline_buffer);
			$layouts['inline_codec' . $plan->result] = new physical_projection($plan->result, generic_projection::inline_codec);
		}
		return $layouts + self::arguments($plan);
	}

	/** @return array<string,physical_projection> */
	private static function arguments(shared_generic_plan $plan): array
	{
		if ($plan->callbacks || $plan->vector_output) {
			$providers = [];
			foreach ($plan->needs as $i) $providers["d$i"] = new physical_projection($i, generic_projection::element);
			if ($plan->vector_output) {
				$providers['dv'] = new physical_projection($plan->result, generic_projection::storage);
				$providers['init'] = new physical_projection($plan->result, generic_projection::initialize);
			}
			return $providers;
		}
		if ($plan->collection === generic_collection_projection::header) return [];
		if ($plan->collection === generic_collection_projection::table) {
			$projections = $plan->table_only ? [] : ['d0' => new physical_projection(0, generic_projection::element)];
			if (isset($plan->uses['presence'])) $projections['present0'] = new physical_projection(0, generic_projection::presence);
			if ($plan->key_snapshot) $projections['d1'] = new physical_projection(1, generic_projection::storage);
			$projections['table'] = new physical_projection(1, generic_projection::table);
			if (isset($plan->uses['entry'])) $projections['entry_table'] = new physical_projection(1, generic_projection::entry);
			return $projections;
		}
		if (!$plan->whole) {
			$ordered = ['d0' => new physical_projection($plan->result, generic_projection::element)];
			if ($plan->collection === generic_collection_projection::dense && isset($plan->uses['stride'])) $ordered['stride0'] = new physical_projection($plan->result, generic_projection::stride);
			if ($plan->equality) $ordered['eq'] = new physical_projection($plan->result, generic_projection::equality);
			return $ordered;
		}
		$ordered = [];
		foreach ($plan->needs as $i) $ordered["d$i"] = new physical_projection($i, $plan->shapes ? generic_projection::storage : generic_projection::element);
		return $ordered;
	}

	/** Only positions used by the physical signature can require a provider.
	 * Collection inputs and composed positions have their own projection recipes.
	 * @return array<int,type_definition> */
	public static function actuals(shared_generic_plan $plan, generic_call_binding $binding): array
	{
		$arguments = $binding->generic_arguments;
		if ($plan->collection || $plan->record || $plan->shapes) return $arguments;
		$slots = [];
		foreach ($plan->inputs as $slot) if (isset($arguments[$slot])) $slots[$slot] = true;
		foreach (self::ordered($plan) as $reference) $slots[$reference->slot] = true;
		if (!$plan->fixed_result && $plan->result !== null) $slots[$plan->result] = true;
		return array_intersect_key($arguments, $slots);
	}
}
