<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Derive the ordered private signature from the current graph without caching a partial child. */
final class Generic_Requirements
{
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
