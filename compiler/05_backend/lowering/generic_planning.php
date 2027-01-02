<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Build the closed graph of shared algorithms for one preparation generation.
 * Stage 3. Settle reachable call edges before publishing shared plans and invalidating changed callers.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::GENERICS)]
#[Responsibilities(Responsibility::PHYSICAL_RESOLUTION, Responsibility::PROVIDERS)]
#[MigrationPending('M04')]
final class Shared_Generics
{
	/** PROPERTIES */
	/** @var array<string,shared_generic_plan> */
	private array $plans = [];
	/** @var array<string,ast_function_declaration> */
	private array $owners = [];
	/** @var array<string,array<string,int>> Ordinary call roots. Opaque forwarding edges alone never force inlining. */
	private array $roots = [];
	private string $policy;

	/** CONSTRUCTOR */
	/** @param array<string,ast_function_declaration> $methods */
	public function __construct(private array $methods = [])
	{
		$this->policy = Generic_Policy::visibility();
	}

	/** METHODS */
	/**
	 * Resolve the reachable shared graph before publishing a binding.
	 * Stage 3. Preserve transitive call obligations while moving physical convention selection into lowering.
	 */
	#[Migrated('M04')]
	#[Action('generic_demand')]
	#[Consumes(Contract::SEMANTIC_OPERATION)]
	#[Produces(Contract::PHYSICAL_SIGNATURE)]
	public function demand(ast_function_declaration $origin, scope $symbols, string $source, generic_call_binding|ast_function_declaration|null $binding,
		?Dependency_Watches $dependencies = null): ?shared_generic_plan
	{
		$pending = $owners = $active = $postorder = [];
		$root_name = $origin->generic_summary?->name ?? $origin->name();
		$queue = [[$origin, array_keys(record_projection::binders($origin))]];
		while ($queue) {
			[$fn, $mapping] = array_pop($queue);
			if (!$fn instanceof ast_function_declaration || !($summary = $fn->generic_summary)) return Generic_Routes::unavailable($origin, 'plan.missing_summary', __METHOD__, __LINE__);
			$name = $summary->name;
			// A second independent use may substitute different arguments. Only a back edge must close.
			if ($mapping === null) {
				unset($active[$name]);
				$postorder[] = $name;
				continue;
			}
			if (isset($active[$name])) {
				// Compose only the cycle. An outer caller may have supplied the same actual
				// for two independent binders, concealing a changed recursive argument.
				$identity = array_keys(record_projection::binders($fn));
				$mapping = array_slice($mapping, 0, count($identity));
				foreach (array_reverse($active, true) as $ancestor => $arguments) {
					if ($ancestor === $name) break;
					foreach ($mapping as $i => $slot) {
						if (is_int($slot)) $mapping[$i] = $arguments[$slot] ?? null;
					}
				}
				if ($mapping !== $identity) {
					Generic_Routes::decline($fn, 'plan.recursive_mapping', __METHOD__, __LINE__);
					throw new diagnostic($fn->source(), $fn->byte_start(), $fn->generic_method_origin
						? 'Recursive generic method calls cannot change the specialization: ' . $name
						: 'Recursive generic calls cannot change the type argument: func:' . $name);
				}
				continue;
			}
			if (isset($pending[$name]) || isset($this->plans[$name])) continue;
			if ($fn instanceof library_generic || ($fn->generic_method_origin && $fn->parent->generic_origin->installed)) {
				$this->plans[$name] = $summary;
				continue;
			}
			$active[$name] = $mapping;
			$queue[] = [$fn, null];
			$pending[$name] = clone $summary;
			$module = $fn->root()->type_availability->library;
			if ($module !== null) $pending[$name]->qualify($module, $fn->exported);
			$owners[$name] = $fn;
			foreach ($summary->edges as $edge) {
				$target = $this->methods[$edge->target] ?? $fn->root()->type_availability->imported('func:' . $edge->target) ?? $symbols->resolve('func:' . $edge->target);
				$child = $target?->generic_summary;
				if (!$child) {
					$chain = [];
					foreach ($active as $ancestor => $_) {
						$caller = $owners[$ancestor];
						$chain[] = ($caller->generic_method_origin ?? $caller)->short_name;
					}
					$chain[] = ($target?->generic_method_origin ?? $target)?->short_name ?? $edge->target;
					$context = implode(' -> ', $chain) . ($target?->generic_failure ? " ($target->generic_failure)" : '');
					return Generic_Routes::unavailable($fn, 'plan.child_summary', __METHOD__, __LINE__, $context);
				}
				if ($child->destinations && $summary->shapes) return Generic_Routes::unavailable($fn, 'plan.child_destination', __METHOD__, __LINE__);
				if ($child->callbacks && !$summary->callbacks) return Generic_Routes::unavailable($fn, 'plan.child_callback', __METHOD__, __LINE__);
				if ($child->vector_output) return Generic_Routes::unavailable($fn, 'plan.child_output', __METHOD__, __LINE__);
				if ($child->equality && !$summary->record) return Generic_Routes::unavailable($fn, 'plan.child_equality', __METHOD__, __LINE__);
				if ($child->optional) return Generic_Routes::unavailable($fn, 'plan.child_optional', __METHOD__, __LINE__);
				// Projected calls bind their own places. A method can use a buffer internally
				// even when the caller passes only an ordinary record receiver.
				if (!$child->record && !$edge->same_receiver && $edge->collection !== ($child->collection !== null)) return Generic_Routes::unavailable($fn, 'plan.collection_edge', __METHOD__, __LINE__);
				$queue[] = [$target, $edge->arguments];
			}
		}
		$plans = $pending + $this->plans;
		if (Generic_Policy::projected_locals() && !shared_generic_plan::settle_inputs($plans, $owners))
			return Generic_Routes::unavailable($origin, 'plan.owner_binding', __METHOD__, __LINE__);
		foreach ($postorder as $name) {
			if (!$pending[$name]->settle_owners($owners[$name], $plans, $symbols, $dependencies)) return Generic_Routes::unavailable($owners[$name], 'plan.owner_binding', __METHOD__, __LINE__);
		}
		do {
			$changed = false;
			foreach (array_reverse($pending) as $plan) {
				foreach ($plan->edges as $edge) {
					$child = $pending[$edge->target] ?? $this->plans[$edge->target];
					if ($child->record?->temporaries && (!$plan->record
						|| array_diff_key($child->record->temporaries, $edge->arguments))) return Generic_Routes::unavailable($origin, 'plan.temporary_forwarding', __METHOD__, __LINE__);
					if ($plan->record) {
						$before = [$plan->record->demand_count(), count($plan->record->frames)];
						if (!$plan->record->forwards($child, $edge)) return Generic_Routes::unavailable($origin, 'plan.record_forwarding', __METHOD__, __LINE__);
						if ([$plan->record->demand_count(), count($plan->record->frames)] !== $before) $changed = true;
					}
					if ($plan->whole || $plan->callbacks) {
						// Only composed shapes forward storage alone. Ordinary binders supply full Element descriptors.
						if (($plan->shapes && !$child->storage_only && !$child->destinations) || $child->collection || $child->record) return Generic_Routes::unavailable($origin, 'plan.whole_call', __METHOD__, __LINE__);
						if (!$edge->closed) {
							foreach ($child->needs as $slot) if ($child->forwarded_slot($edge, $slot) === null) return Generic_Routes::unavailable($origin, 'plan.whole_slot', __METHOD__, __LINE__);
							if ($plan->propagate($child, $edge)) $changed = true;
						}
					}
					if ($child->whole && !$plan->whole && !$plan->callbacks && !$plan->record) {
						foreach ($child->needs as $slot) if ($child->forwarded_slot($edge, $slot) !== $plan->result) return Generic_Routes::unavailable($origin, 'plan.result_slot', __METHOD__, __LINE__);
					}
					if ($plan->record || $plan->whole || $plan->callbacks || $child->whole || $child->destinations) $plan->observe_call($child);
					if ($edge->collection && !$plan->record && $child->collection !== generic_collection_projection::header) {
						if ($child->collection === generic_collection_projection::dense && $edge->arguments !== [$plan->result]) return Generic_Routes::unavailable($origin, 'plan.dense_arguments', __METHOD__, __LINE__);
						if ($plan->collection !== $child->collection && !($plan->collection === generic_collection_projection::header && $child->collection === generic_collection_projection::dense)) return Generic_Routes::unavailable($origin, 'plan.collection_projection', __METHOD__, __LINE__);
					}
					if ($child->specializations && !$plan->forward_specializations($child, $edge, $changed))
						return Generic_Routes::unavailable($origin, 'plan.adapter_mapping', __METHOD__, __LINE__);
					if ($plan->forward_ranges($child, $edge)) $changed = true;
					if ($plan->inherit_contract($child)) $changed = true;
				}
			}
		} while ($changed);
		// Forwarding a mutating operation must not weaken a source provider's observation promise.
		foreach ($owners as $name => $owner) {
			Collection_Roles::verify_observation($owner, $pending[$name]->record?->mutates_receiver ?? false);
		}
		$root = $pending[$root_name] ?? $this->plans[$root_name];
		if ($root->specializations && (!$binding instanceof generic_call_binding || $binding->receiver))
			throw new diagnostic($origin->source(), $origin->byte_start(), 'Unavailable specialized adapter for ' . $origin->name());
		$root->check_ranges($origin, $binding);
		if (!$root->record?->temporaries && $binding instanceof generic_call_binding) $binding->clear_temporaries();
		if ($root->record?->temporaries && (!$binding instanceof generic_call_binding || !$dependencies
			|| !$binding->bind_temporaries($root->record, $symbols, $dependencies))) return Generic_Routes::unavailable($origin, 'plan.temporary_binding', __METHOD__, __LINE__);
		if ($binding instanceof ast_function_declaration || $binding?->receiver || ($binding && $root->record
			&& ($root->specializations || $root->record->frames || $root->projected_relay || $root->record->fixed_references || $root->record->temporaries || $root->record->has_members() || Collection_Roles::mask($origin->return_type_def())))) {
			$context = null;
			if (!$root->record?->supplies($binding, $root->uses, $context))
				return Generic_Routes::unavailable($origin, 'plan.record_provider', __METHOD__, __LINE__, $context);
		} elseif (($root->record && !$origin->generic_method_origin) || ($binding && !Generic_Requirements::supplies($root, $binding))) return Generic_Routes::unavailable($origin, 'plan.provider', __METHOD__, __LINE__);
		$this->plans += $pending;
		$this->owners += $owners;
		if ($this->policy !== 'shared' && $binding instanceof generic_call_binding) $this->roots[$source][$root_name] = ($this->roots[$source][$root_name] ?? 0) + 1;
		Generic_Routes::record($origin, 'shared', $binding === null ? 'plan.export' : 'plan.bound', __METHOD__, __LINE__);
		return $root;
	}

	public function reached(ast_function_declaration $owner): bool
	{
		$name = $owner->generic_summary?->name;
		return $name !== null && ($this->owners[$name] ?? null) === $owner;
	}

	/** Record call sites use the same per-consumer visibility budget as direct binder calls. */
	public function expose(string $source, shared_generic_plan $plan): void
	{
		if ($this->policy !== 'shared' && isset($this->plans[$plan->name])) $this->roots[$source][$plan->name] ??= 1;
	}

	/** Select connected acyclic bodies in stable order. Charge each definition once per caller unit.
	 * @return array<string,generic_visibility>
	 */
	public function visibility(): array
	{
		$result = [];
		foreach ($this->roots as $source => $roots) {
			// Keep visibility deterministic across discovery and edit order.
			ksort($roots);
			$selected = $sources = $admitted = [];
			$budget = generic_visibility::UNIT_COST;
			// A projected record may supply several addresses for one source parameter.
			$field_budget = generic_visibility::FIELD_COST;
			foreach ($roots as $root => $sites) {
				$owners = Generic_Policy::projected_locals() && $this->plans[$root]->owner_chain();
				$chain = [];
				$cost = 0;
				$active = [];
				$todo = [[$root, false]];
				while ($todo) {
					[$name, $leaving] = array_pop($todo);
					if ($leaving) {
						unset($active[$name]);
						continue;
					}
					if (isset($active[$name])) continue 2;
					if (isset($chain[$name])) continue;
					$plan = $this->plans[$name];
					$charge = isset($selected[$name]) ? 0 : $plan->visibility_cost($owners);
					if (!isset($this->owners[$name]) || $plan->snapshots > 2 || $cost + $charge > $budget + $field_budget) {
						// A visible owner can still call a linked operation at the budget boundary.
						if ($owners && $name !== $root) continue;
						continue 2;
					}
					if (!$owners && count($chain) >= 4) continue 2;
					$active[$name] = true;
					$todo[] = [$name, true];
					$cost += $charge;
					$chain[$name] = $plan;
					foreach ($plan->edges as $edge) $todo[] = [$edge->target, false];
				}
				if ($this->plans[$root]->record) {
					if ($cost > $budget + $field_budget) continue;
					$extra = min($field_budget, $cost);
					$field_budget -= $extra;
					$cost -= $extra;
				} elseif ($cost > $budget) continue;
				$budget -= $cost;
				$selected += $chain;
				if ($owners) $admitted[$root] = $sites;
			}
			if (!$selected) continue;
			ksort($selected, SORT_STRING);
			// Visible callers depend on the owner even when the signature is unchanged.
			foreach ($selected as $name => $plan) $sources[$name] = $this->owners[$name]->dependency_source_key();
			$result[$source] = new generic_visibility($selected, $sources, $this->policy === 'inline', $admitted);
		}
		return $result;
	}

	/** @param array<string,ast_function_declaration> $previous
	 * @return array<string,ast_function_declaration>
	 */
	public function publish(array $previous, ?preparation_work $work): array
	{
		foreach ($previous as $name => $owner) {
			if (($this->owners[$name] ?? null) !== $owner) {
				$owner->publish_shared_plan(null);
				$work?->change_source($owner->dependency_source_key());
			}
		}
		foreach ($this->owners as $name => $owner) {
			if ($owner->shared_plan != $this->plans[$name]) $work?->change_source($owner->dependency_source_key());
			$owner->publish_shared_plan($this->plans[$name]);
		}
		return $this->owners;
	}

	/** STATIC METHODS */
	/** Bind new publications once, even when no root requests their implementation. */
	public static function settle(Dependency_Watches $dependencies): void
	{
		if (!$dependencies->pending_demands()) return;
		require_once __DIR__ . '/demand_replay.php';
		foreach ($dependencies->pending_demands() as $body) {
			try {
				if ($body->is_prepared()) Demand_Replay::bind($body->parent, $body->demands());
			} catch (\Throwable $failure) {
				$body->invalidate_dependencies();
				throw $failure;
			}
			$dependencies->settle_demands($body);
		}
	}
}
