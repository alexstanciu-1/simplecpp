<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Physical demands on a shared receiver. The values preserve published call fingerprints. */
enum generic_collection_projection: string
{
	case header = 'header';
	case dense = 'vector';
	case rows = 'rows';
	case table = 'hash';
	case sparse = 'sparse';
}

/** Preserve the original conversion site without keeping its syntax tree alive in callers. */
final class integer_range_requirement
{
	private source_file $source;
	private int $offset /** uint32 */;
	private int $value /** int64 */;

	public function __construct(ast_expression $expression, private string $binder)
	{
		$this->source = $expression->source();
		$this->offset = $expression->byte_start();
		$this->value = $expression->constant();
	}

	public function check(type_definition $type): void
	{
		if ($this->value < $type::MINIMUM || $this->value > $type::MAXIMUM) {
			throw new diagnostic($this->source, $this->offset,
				"Conversion is outside $type->name range (constant $this->value for $this->binder)");
		}
	}
}

/** Binders precede composed positions in first-use order. */
final class shared_generic_plan
{
	/** CONSTANTS */
	/** One fixed slot covers the current normalized word, string and qualified collection transports. */
	public const int SLOT_BYTES = Generic_Capabilities::SLOT_BYTES;
	public const int FRAME_BYTES = Generic_Capabilities::FRAME_BYTES;
	/** A dynamically aligned slot may start up to seven bytes after the preceding value. */
	public const int ALIGNMENT_PADDING /** uint8 */ = 7;

	/** PROPERTIES */
	public private(set) string $link_name;
	/** Smallest per-copy byte budget among fixed frames in this call chain, before padding. */
	public private(set) ?int $scratch_limit = null;
	/** Peak live snapshots in a chain forwarding one whole Element to a replacement. */
	public private(set) ?int $replacement_snapshots = null;
	/** Independent named copies can spill without constraining the caller's Element representation. */
	public private(set) bool $staged_scratch = false;
	/** A child requires projected inputs even though this relay has no applied storage of its own. */
	public private(set) bool $projected_relay = false;

	/** @var list<int> Required descriptor positions, sorted in declaration order. */
	public private(set) array $needs = [];
	/** @var array<string,true> Physical obligations for concrete qualification. */
	public private(set) array $uses = [];
	/** @var array<string,array> Immediate callee conventions invalidate same-arity member edits. */
	public private(set) array $callees = [];

	/** CONSTRUCTOR */
	/** @param list<int> $relay_slots @param list<int> $inputs @param list<int> $required @param array<int,string> $shapes @param list<generic_call_edge> $edges @param array<int,bool> $callbacks @param array<int,true> $writes @param array<int,int> $destinations
	 * @param array<int,array<int,integer_range_requirement>> $ranges Checked constants indexed by binder position and value. */
	public function __construct(public private(set) string $name, public private(set) array $inputs,
		public private(set) ?int $result, public private(set) bool $worker_values,
		public private(set) array $shapes, array $required = [], public private(set) int $snapshots = 0,
		public private(set) array $edges = [], public private(set) int $cost = 0, public private(set) bool $storage_only = false,
		public private(set) ?generic_collection_projection $collection = null,
		public private(set) bool $fixed_result = false, bool $removal = false, bool $replacement = false, public private(set) bool $key_snapshot = false,
		public private(set) bool $table_only = false, public private(set) bool $whole = false,
		public private(set) bool $equality = false, public private(set) bool $optional = false,
		public private(set) ?record_projection $record = null,
		public private(set) array $callbacks = [], public private(set) bool $vector_output = false, bool $insert = false,
		public private(set) array $writes = [], bool $stride = false, public private(set) array $destinations = [], bool $entry = false, bool $buffer = false, private array $relay_slots = [], bool $inline_buffer = false,
		public private(set) array $ranges = [])
	{
		$this->link_name = $name;
		if ($snapshots) $this->scratch_limit = intdiv(self::FRAME_BYTES, $snapshots);
		if ($buffer) $this->uses[$inline_buffer ? 'inline-buffer' : 'buffer'] = true;
		if ($stride) $this->uses['stride'] = true;
		if ($entry) $this->uses['entry'] = true;
		if ($insert) $this->uses['insert'] = true;
		if ($replacement) $this->uses['replace'] = true;
		if ($replacement && !$collection && !$record && !$shapes) $this->replacement_snapshots = $snapshots;
		if ($removal) $this->uses['remove'] = true;
		$needs = !$vector_output && !$callbacks && !$whole && $collection !== generic_collection_projection::header ? [$result] : $required;
		$this->needs = array_values(array_unique($needs));
		sort($this->needs);
	}

	/** METHODS */
	public function qualify(string $module, bool $public): void
	{
		$this->link_name = library_function::identity($module, $this->name, $public);
	}


	/** Tagged shared entries keep the same module-qualified identity in the archive and its interface. */
	public function tagged_link_name(): string
	{
		return 'g.' . Link_Identity::symbol($this->link_name);
	}

	public function allow_staged_scratch(): void
	{
		$this->staged_scratch = true;
		// Only the local allocation can spill. Graph closure still adds every callee limit.
		$this->scratch_limit = null;
	}

	/** A callee constrains the argument, never the number of bytes reserved in this frame. */
	public function local_scratch_limit(): ?int
	{
		if (!$this->snapshots || $this->record) return null;
		return intdiv(self::FRAME_BYTES, $this->snapshots) & ~self::ALIGNMENT_PADDING;
	}

	public function descriptor_limit(): ?int
	{
		return $this->scratch_limit === null ? null : $this->scratch_limit & ~self::ALIGNMENT_PADDING;
	}

	/** Charge each simultaneous inline owner in this frame. Independent staged copies can spill. */
	public function fits_inline_argument(type_definition $type): bool
	{
		if ($this->scratch_limit === null || !$type instanceof buffer_type_definition || !$type->inline) {
			return true;
		}
		return $type->storage_bound() + self::ALIGNMENT_PADDING <= $this->scratch_limit;
	}

	public function observe_call(self $child): void
	{
		$this->callees[$child->name] = $child->convention();
	}

	/** One cost model for exposing a body and duplicating its operations at a selected call. */
	public function visibility_cost(bool $projected): int
	{
		$places = $projected && $this->record ? $this->record->scratch_places : $this->snapshots;
		return max(1, $this->cost) + count($this->inputs) + 2 * $places;
	}

	/** Compact construction or observation can expose a constant physical descriptor. */
	public function owner_chain(): bool
	{
		return $this->record?->initializes_owner() || (bool)$this->record?->temporaries;
	}

	/** Transitive providers belong to this publication, never the reusable prepared summary. */
	public function __clone()
	{
		if ($this->record) $this->record = clone $this->record;
		foreach ($this->edges as $i => $edge) if ($edge->binding) $this->edges[$i] = clone $edge;
	}

	/** Promote an ordinary address relay only when its callee needs private applied storage.
	 * @param array<int|string,type_definition> $binders */
	private function project_relay(ast_function_declaration $fn, array $binders): bool
	{
		if ($this->collection || $this->shapes || $this->callbacks || $this->vector_output || $this->writes
			|| $this->destinations || $this->optional || $this->equality || $this->fixed_result) return false;
		$projection = new record_projection();
		if (!$projection->finish($fn, $binders, [])) return false;
		$count = count($this->relay_slots);
		foreach ($this->relay_slots as $slot) $projection->snapshot($slot);
		if (!self::fits($count)) return false;
		$projection->reserve_snapshots($count);
		$this->record = $projection;
		$this->projected_relay = true;
		$this->whole = false;
		$this->scratch_limit = null;
		$this->storage_only = false;
		$this->inputs = array_fill(0, count($projection->places), 0);
		return true;
	}

	/** Resolve local call substitutions in source order after descendant summaries are known.
	 * @param array<string,shared_generic_plan> $plans */
	public function settle_owners(ast_function_declaration $fn, array $plans, scope $symbols, ?Dependency_Watches $dependencies): bool
	{
		if (!$this->edges) return true;
		$locals = Generic_Policy::projected_locals();
		$binders = record_projection::body_binders($fn) + ($this->record?->temporaries ?? []);
		foreach ($this->edges as $edge) {
			$record = $plans[$edge->target]->record;
			if (($record?->fixed_references || $plans[$edge->target]->projected_relay) && !$this->record && !$this->project_relay($fn, $binders)) return false;
			if (!$locals) continue;
			if (!$record?->temporaries) {
				$edge->binding?->clear_temporaries();
				continue;
			}
			if (!$dependencies || !$edge->binding?->bind_temporaries($record, $symbols, $dependencies)) return false;
			if (!$this->record && !$this->project_relay($fn, $binders)) return false;
			foreach ($edge->binding->temporary_types as $type) {
				$this->record->temporary($type, $binders);
				if (!$this->record->owner($type, $binders)) return false;
			}
		}
		if ($locals) foreach ($this->edges as $edge) if ($edge->binding && !$edge->settle($binders)) return false;
		return true;
	}

	/** @return array<string,physical_projection> Stable descriptor names in binder order. */
	public function projections(): array
	{
		$providers = $this->value_projections();
		foreach ($this->destinations as $index => $slot) $providers["slot$index"] = new physical_projection($slot, generic_projection::element, $index);
		return $providers;
	}

	/** @return array<string,physical_projection> */
	public function value_projections(): array
	{
		// Projected calls already rebound every child layout through its own call edge.
		// A transitive use says nothing about the caller's result binder.
		if ($this->record) return $this->record->providers;
		$layouts = [];
		if (isset($this->uses['buffer'])) $layouts['layout' . $this->result] = new physical_projection($this->result, generic_projection::buffer);
		if (isset($this->uses['inline-buffer'])) {
			$layouts['inline_layout' . $this->result] = new physical_projection($this->result, generic_projection::inline_buffer);
			$layouts['inline_codec' . $this->result] = new physical_projection($this->result, generic_projection::inline_codec);
		}
		return $layouts + $this->value_arguments();
	}

	/** @return array<string,physical_projection> */
	private function value_arguments(): array
	{
		if ($this->callbacks || $this->vector_output) {
			$providers = [];
			foreach ($this->needs as $i) $providers["d$i"] = new physical_projection($i, generic_projection::element);
			if ($this->vector_output) {
				$providers['dv'] = new physical_projection($this->result, generic_projection::storage);
				$providers['init'] = new physical_projection($this->result, generic_projection::initialize);
			}
			return $providers;
		}
		if ($this->collection === generic_collection_projection::header) return [];
		if ($this->collection === generic_collection_projection::table) {
			$projections = $this->table_only ? [] : ['d0' => new physical_projection(0, generic_projection::element)];
			if ($this->key_snapshot) $projections['d1'] = new physical_projection(1, generic_projection::storage);
			$projections['table'] = new physical_projection(1, generic_projection::table);
			if (isset($this->uses['entry'])) $projections['entry_table'] = new physical_projection(1, generic_projection::entry);
			return $projections;
		}
		if (!$this->whole) {
			$ordered = ['d0' => new physical_projection($this->result, generic_projection::element)];
			if ($this->collection === generic_collection_projection::dense && isset($this->uses['stride'])) $ordered['stride0'] = new physical_projection($this->result, generic_projection::stride);
			if ($this->equality) $ordered['eq'] = new physical_projection($this->result, generic_projection::equality);
			return $ordered;
		}
		$ordered = [];
		foreach ($this->needs as $i) $ordered["d$i"] = new physical_projection($i, $this->shapes ? generic_projection::storage : generic_projection::element);
		return $ordered;
	}

	/** Invalidate caller delivery even when an edited composition preserves arity. @return array */
	public function convention(): array
	{
		// Compare the ordered obligations by value across independent preparations.
		$projections = array_map(static fn(physical_projection $projection): array => $projection->tuple(), $this->projections());
		return [$this->scratch_limit, $this->staged_scratch, $this->inputs, $this->result, $this->shapes, $this->needs, $projections, $this->collection?->value, $this->fixed_result, $this->record?->places, $this->callbacks,
			$this->record?->limits, $this->record?->staged_iteration, array_map(static fn($type) => $type->name, $this->record?->temporaries ?? []),
			$this->replacement_snapshots, $this->record?->fixed_references];
	}

	/** A composed descriptor comes from the actual argument at the corresponding input. */
	public function forwarded_slot(generic_call_edge $edge, int $slot): ?int
	{
		if (isset($edge->arguments[$slot])) return is_int($edge->arguments[$slot]) ? $edge->arguments[$slot] : null;
		$input = array_search($slot, $this->inputs, true);
		return $input === false ? null : ($edge->inputs[$input] ?? null);
	}

	/** Rebind each distinct constant once, including across cycles and repeated or permuted type arguments. */
	public function forward_ranges(self $callee, generic_call_edge $edge): bool
	{
		$changed = false;
		foreach ($callee->ranges as $slot => $requirements) {
			if (isset($edge->integers[$slot])) {
				foreach ($requirements as $requirement) $requirement->check($edge->integers[$slot]);
				continue;
			}
			$position = $edge->arguments[$slot];
			if (!is_int($position)) throw new \LogicException('Unresolved integer argument in shared call');
			foreach ($requirements as $value => $requirement) {
				if (isset($this->ranges[$position][$value])) continue;
				$this->ranges[$position][$value] = $requirement;
				$changed = true;
			}
		}
		return $changed;
	}

	/** Recheck every use, even when the algorithm was selected by a previous valid substitution. */
	public function check_ranges(ast_function_declaration $origin, generic_call_binding|ast_function_declaration|null $binding): void
	{
		if (!$this->ranges) return;
		if (!$binding) throw new diagnostic($origin->source(), $origin->byte_start(),
			'Unsupported generic export: ' . $origin->name() . ' requires integer range evidence absent from the installed interface');
		$arguments = record_projection::binders($binding);
		foreach ($this->ranges as $slot => $requirements) {
			$type = $arguments[$slot];
			if ($type instanceof generic_parameter_type) continue;
			foreach ($requirements as $requirement) $requirement->check($type);
		}
	}

	/** Inherit confinement through calls until the graph stabilizes. */
	public function inherit_contract(self $callee): bool
	{
		$before = [$this->worker_values, $this->storage_only, $this->key_snapshot, $this->uses, $this->collection, $this->scratch_limit, $this->replacement_snapshots];
		if ($callee->scratch_limit !== null) {
			$this->scratch_limit = min($this->scratch_limit ?? self::FRAME_BYTES, $callee->scratch_limit);
		}
		if ($callee->replacement_snapshots !== null && !$this->collection && !$this->record && !$this->shapes
			&& !$this->whole && !$callee->whole && !$this->callbacks) {
			$this->replacement_snapshots = max($this->replacement_snapshots ?? $this->snapshots, $callee->replacement_snapshots);
		}
		if ($callee->collection || $callee->record) {
			if ($this->collection === generic_collection_projection::header && $callee->collection === generic_collection_projection::dense) $this->collection = generic_collection_projection::dense;
			$this->key_snapshot = $this->key_snapshot || $callee->key_snapshot;
			$this->uses += $callee->uses;
		}
		$this->worker_values = $this->worker_values && $callee->worker_values;
		$this->storage_only = $this->storage_only && $callee->storage_only;
		return $before !== [$this->worker_values, $this->storage_only, $this->key_snapshot, $this->uses, $this->collection, $this->scratch_limit, $this->replacement_snapshots];
	}

	/** Propagate only physical demands through already admitted calls. */
	public function propagate(self $callee, generic_call_edge $edge): bool
	{
		$before = $this->needs;
		foreach ($callee->needs as $slot) $this->needs[] = $callee->forwarded_slot($edge, $slot);
		$this->needs = array_values(array_unique($this->needs));
		sort($this->needs);
		return $before !== $this->needs;
	}

	/** STATIC METHODS */
	/** Reserve whole scratch slots for a local owner before its element is bound. */
	public static function buffer_slots(buffer_type_definition $type): int /** uint32 */
	{
		$header = $type->wide ? sequence_header::wide : sequence_header::compact;
		return intdiv($header->shared_bound($type->inline) + self::SLOT_BYTES - 1, self::SLOT_BYTES);
	}

	/** Bound fixed slots and the padding required for each dynamically aligned forward. */
	public static function fits(int $count /** uint64 */, int $padding /** uint8 */ = 0): bool
	{
		$stride = (self::SLOT_BYTES + $padding + self::ALIGNMENT_PADDING) & ~self::ALIGNMENT_PADDING;
		return $count <= intdiv(self::FRAME_BYTES, $stride);
	}
}

/** Immutable after selection. No declaration or body references cross generation boundaries. */
final class generic_visibility
{
	/** CONSTANTS */
	public const int UNIT_COST = 64;
	public const int FIELD_COST = 32;

	/** PROPERTIES */
	/** @var array<string,array<string,true>> Selected caller to callee edges. Empty caller denotes a concrete site. */
	private array $calls = [];

	/** CONSTRUCTOR */
	/** @param array<string,shared_generic_plan> $plans @param array<string,string> $sources
	 * @param array<string,int> $roots Number of concrete requests in this unit. */
	public function __construct(public private(set) array $plans, public private(set) array $sources, public private(set) bool $force, array $roots = [])
	{
		// Visibility charges a definition once. Expansion pays for every occurrence along a path.
		$remaining = self::UNIT_COST + self::FIELD_COST;
		foreach ($roots as $root => $sites) {
			$todo = [['', $root]];
			$cost = 0;
			$calls = [];
			while ($todo) {
				[$caller, $name] = array_pop($todo);
				$plan = $plans[$name] ?? null;
				if (!$plan || !$this->inline($plan) || !$plan->owner_chain()) continue;
				$cost += $plan->visibility_cost(true);
				if ($cost > intdiv($remaining, $sites)) continue 2;
				$calls[$caller][$name] = true;
				foreach ($plan->edges as $edge) $todo[] = [$name, $edge->target];
			}
			$remaining -= $cost * $sites;
			foreach ($calls as $caller => $targets) $this->calls[$caller] = $targets + ($this->calls[$caller] ?? []);
		}
	}

	/** METHODS */
	public function inline_call(?shared_generic_plan $caller, shared_generic_plan $target): bool
	{
		return isset($this->calls[$caller?->name ?? ''][$target->name]);
	}

	/** Small forwarding bodies pay for inner calls before seeing a constant descriptor.
	 * Apply only to the acyclic, budgeted set selected in the consumer unit. */
	public function inline(shared_generic_plan $plan): bool
	{
		return isset($this->plans[$plan->name]) && ($this->force || ($plan->record && $plan->cost <= 12)
			|| ($plan->whole && !$plan->shapes && $plan->cost <= 8) || ($plan->edges && $plan->cost <= 8));
	}
}

require_once __DIR__ . '/element_contract.php';

/** Build the closed graph of shared algorithms for one preparation generation. */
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
		$this->policy = str_replace('unified-', '', Generic_Policy::current());
	}

	/** METHODS */
	/** Keep the specialized reference for declarations outside the measured address convention. */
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
				if (!$child) return Generic_Routes::unavailable($fn, 'plan.child_summary', __METHOD__, __LINE__);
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
						$before = $plan->record->demand_count();
						if (!$plan->record->forwards($child, $edge)) return Generic_Routes::unavailable($origin, 'plan.record_forwarding', __METHOD__, __LINE__);
						if ($plan->record->demand_count() !== $before) $changed = true;
					}
					if ($plan->whole || $plan->callbacks) {
						// Only composed shapes forward storage alone. Ordinary binders supply full Element descriptors.
						if (($plan->shapes && !$child->storage_only && !$child->destinations) || $child->collection || $child->record) return Generic_Routes::unavailable($origin, 'plan.whole_call', __METHOD__, __LINE__);
						foreach ($child->needs as $slot) if ($child->forwarded_slot($edge, $slot) === null) return Generic_Routes::unavailable($origin, 'plan.whole_slot', __METHOD__, __LINE__);
						if ($plan->propagate($child, $edge)) $changed = true;
					}
					if ($child->whole && !$plan->whole && !$plan->callbacks && !$plan->record) {
						foreach ($child->needs as $slot) if ($child->forwarded_slot($edge, $slot) !== $plan->result) return Generic_Routes::unavailable($origin, 'plan.result_slot', __METHOD__, __LINE__);
					}
					if ($plan->record || $plan->whole || $plan->callbacks || $child->whole || $child->destinations) $plan->observe_call($child);
					if ($edge->collection && !$plan->record && $child->collection !== generic_collection_projection::header) {
						if ($child->collection === generic_collection_projection::dense && $edge->arguments !== [$plan->result]) return Generic_Routes::unavailable($origin, 'plan.dense_arguments', __METHOD__, __LINE__);
						if ($plan->collection !== $child->collection && !($plan->collection === generic_collection_projection::header && $child->collection === generic_collection_projection::dense)) return Generic_Routes::unavailable($origin, 'plan.collection_projection', __METHOD__, __LINE__);
					}
					if ($plan->forward_ranges($child, $edge)) $changed = true;
					if ($plan->inherit_contract($child)) $changed = true;
				}
			}
		} while ($changed);
		// Forwarding a mutating operation must not weaken a source provider's observation promise.
		foreach ($owners as $name => $owner) {
			$family = $owner->generic_method_origin ? $owner->parent->generic_origin : null;
			if ($family && $pending[$name]->record?->mutates_receiver
				&& (Collection_Roles::source_observation($family, $owner->short_name)
					|| Collection_Roles::sparse_traversal_observation($family, $owner->short_name))) {
				throw new diagnostic($owner->source(), $owner->byte_start(), 'Expected a read-only collection operation');
			}
		}
		$root = $pending[$root_name] ?? $this->plans[$root_name];
		$root->check_ranges($origin, $binding);
		if (!$root->record?->temporaries && $binding instanceof generic_call_binding) $binding->clear_temporaries();
		if ($root->record?->temporaries && (!$binding instanceof generic_call_binding || !$dependencies
			|| !$binding->bind_temporaries($root->record, $symbols, $dependencies))) return Generic_Routes::unavailable($origin, 'plan.temporary_binding', __METHOD__, __LINE__);
		if ($binding instanceof ast_function_declaration || $binding?->receiver || ($binding && $root->record
			&& ($root->projected_relay || $root->record->fixed_references || $root->record->temporaries || $root->record->has_members() || Collection_Roles::mask($origin->return_type_def())))) {
			if (!$root->record?->supplies($binding, $root->uses)) return Generic_Routes::unavailable($origin, 'plan.record_provider', __METHOD__, __LINE__);
		} elseif (($root->record && !$origin->generic_method_origin) || ($binding && !$binding->supplies($root))) return Generic_Routes::unavailable($origin, 'plan.provider', __METHOD__, __LINE__);
		$this->plans += $pending;
		$this->owners += $owners;
		if ($this->policy !== 'shared' && $binding instanceof generic_call_binding) $this->roots[$source][$root_name] = ($this->roots[$source][$root_name] ?? 0) + 1;
		Generic_Routes::record($origin, 'shared', $binding === null ? 'plan.export' : 'plan.bound', __METHOD__, __LINE__);
		return $root;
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
}
