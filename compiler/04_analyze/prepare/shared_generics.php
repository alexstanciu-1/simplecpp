<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../../05_backend/lowering/generic_requirements.php';
require_once __DIR__ . '/../../05_backend/lowering/scratch_requirements.php';

/**
 * Physical demands on a shared receiver. The values preserve published call fingerprints.
 * Stage 3. Preserve published receiver fingerprints while lowering selects a collection representation.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::OPERATIONS, Responsibility::CAPABILITIES)]
#[MigrationPending('M04')]
enum generic_collection_projection: string
{
	case header = 'header';
	case dense = 'vector';
	case rows = 'rows';
	case table = 'hash';
	case sparse = 'sparse';
}

/**
 * Preserve the original conversion site without keeping its syntax tree alive in callers.
 * Stage 3. Check each substituted integer range at the original conversion site.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::CONVERSIONS)]
#[Responsibilities(Responsibility::CONVERSIONS, Responsibility::DIAGNOSTICS)]
#[MigrationPending('M04')]
final class integer_range_requirement
{
	private ?source_file $source;
	private int $offset /** uint32 */;

	public function __construct(private int $value /** int64 */, private string $binder, ?ast_node $site = null)
	{
		$this->source = $site?->source();
		$this->offset = $site?->byte_start() ?? 0;
	}

	/** Installed signatures carry values alone. The importing source owns the diagnostic. */
	public function at(ast_node $site): self
	{
		return new self($this->value, $this->binder, $site);
	}

	public function check(type_definition $type): void
	{
		if ($this->value < $type::MINIMUM || $this->value > $type::MAXIMUM) {
			throw new diagnostic($this->source ?? throw new \LogicException('Unlocated integer range requirement'), $this->offset,
				"Conversion is outside $type->name range (constant $this->value for $this->binder)");
		}
	}
}

/**
 * Store ordered substitutions independently of the declarations owned by this generation.
 * Stage 3. Forward substitutions in call order without retaining declarations from an older generation.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::CALLS)]
#[Responsibilities(Responsibility::TYPES, Responsibility::OPERATIONS)]
#[MigrationPending('M04')]
final class generic_call_edge
{
	/** PROPERTIES */
	/** @var array<int|string,true> Closed types without a physical position in the caller. */
	public private(set) array $unbound = [];
	/** @var array<int,int> Borrowed compact arguments map to caller parameters, independently of type identity. */
	public private(set) array $owner_inputs = [];
	/** A fully bound free call obtains its own providers, independent of the enclosing binders. */
	public private(set) bool $closed;
	/** @var array<int,type_definition> Concrete integer arguments discharge the callee's range checks locally. */
	public private(set) array $integers = [];
	/** @var ?array<int,array<int,integer_range_requirement>> Archive requirements located at this call. */
	public private(set) ?array $imported_ranges = null;
	/** @var array<int|string,int|string> Binder positions or canonical closed and composed arguments. */
	public private(set) array $arguments;
	public private(set) string $target;
	/** Borrowed only while resolving the local summary. Published edges retain positions alone. */
	public private(set) ?generic_call_binding $binding;

	/** CONSTRUCTOR */
	/** @param list<type_definition> $binders @param list<int|string|null> $inputs
	 * @param array<int,int|string> $tables Callee argument positions mapped to caller parameters or receiver fields. */
	public function __construct(ast_call_expression $site, generic_call_binding|ast_function_declaration $call, array $binders, public private(set) bool $collection, public private(set) array $inputs = [], public private(set) bool $same_receiver = false,
		public private(set) array $tables = [])
	{
		$this->closed = $call instanceof generic_call_binding && $call->closed();
		$this->binding = Generic_Policy::projected_locals() && $call instanceof generic_call_binding ? $call : null;
		$this->target = $call instanceof generic_call_binding ? $call->name()
			: ($call->generic_method_origin ?? $call->generic_origin)->name();
		$header = $call instanceof generic_call_binding ? $call->generic_family->declaration() : $call;
		foreach ($site->arguments as $i => $argument) {
			if (!$argument instanceof ast_name_expression || !Collection_Roles::mask($argument->type_def())) continue;
			$source = $argument->local_binding();
			$slot = $site->named->slots[$i] ?? $i;
			if ($source instanceof ast_parameter_declaration && $header->parameters[$slot]->mode !== passing_mode::value)
				$this->owner_inputs[$slot] = $source->id;
		}
		$arguments = [];
		foreach (record_projection::body_binders($call) as $key => $type) {
			$slot = Physical_Storage::binding_position($type, $binders);
			if ($slot === null) $this->unbound[$key] = true;
			if (is_int($key) && !is_int($slot) && type_registry::is_integer_provider($type)) $this->integers[$key] = $type;
			$arguments[$key] = $slot ?? $type->name;
		}
		$this->arguments = $arguments;
		if ($call instanceof generic_call_binding && $call->generic_family->declaration() instanceof library_generic) {
			foreach ($call->shared_plan->ranges as $slot => $requirements) {
				foreach ($requirements as $value => $requirement)
					$this->imported_ranges[$slot][$value] = $requirement->at($site);
			}
		}
	}

	/** METHODS */
	/** Freeze the ordered mapping on the generation's copy of this edge.
	 * @param array<int|string,type_definition> $binders */
	public function settle(array $binders, ?record_projection $child, ast_function_declaration $caller): bool
	{
		$types = record_projection::owner_bindings($this->binding?->temporary_types ?? []);
		foreach ($this->owner_inputs as $slot => $input) {
			if ($child?->owner_descriptor($slot)) $types["arg$slot"] = $caller->parameters[$input]->type_def();
		}
		foreach ($types as $key => $type) {
			$position = Physical_Storage::binding_position($type, $binders);
			if ($position === null) return false;
			$this->arguments[$key] = $position;
		}
		$this->binding = null;
		return true;
	}
}

/**
 * Binders precede composed positions in first-use order.
 * Stage 3. Preserve binder order and transitive demands when moving physical convention selection to lowering.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::GENERICS)]
#[Responsibilities(Responsibility::OPERATIONS, Responsibility::CAPABILITIES)]
#[MigrationPending('M04')]
final class shared_generic_plan
{
	/** CONSTANTS */
	public const int SLOT_BYTES = shared_scratch::SLOT_BYTES;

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
		public private(set) array $ranges = [], bool $presence = false,
		public private(set) ?string $ordinary_result = null)
	{
		$this->link_name = $name;
		if ($snapshots) $this->scratch_limit = intdiv(shared_scratch::FRAME_BYTES, $snapshots);
		if ($buffer) $this->uses[$inline_buffer ? 'inline-buffer' : 'buffer'] = true;
		if ($stride) $this->uses['stride'] = true;
		if ($entry) $this->uses['entry'] = true;
		if ($presence) $this->uses['presence'] = true;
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
		return intdiv(shared_scratch::FRAME_BYTES, $this->snapshots) & ~shared_scratch::ALIGNMENT_PADDING;
	}

	public function descriptor_limit(): ?int
	{
		return $this->scratch_limit === null ? null : $this->scratch_limit & ~shared_scratch::ALIGNMENT_PADDING;
	}

	/** Charge each simultaneous inline owner in this frame. Independent staged copies can spill. */
	public function fits_inline_argument(type_definition $type): bool
	{
		if ($this->scratch_limit === null || !$type instanceof buffer_type_definition || !$type->inline) {
			return true;
		}
		return $type->storage_bound() + shared_scratch::ALIGNMENT_PADDING <= $this->scratch_limit;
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
		foreach ($this->edges as $i => $edge) if ($edge->binding || $edge->owner_inputs) $this->edges[$i] = clone $edge;
	}

	/** Promote an ordinary address relay only when its callee needs private applied storage.
	 * @param array<int|string,type_definition> $binders */
	private function project_relay(ast_function_declaration $fn, array $binders): bool
	{
		if ($this->collection || $this->shapes || $this->callbacks || $this->vector_output || $this->writes
			|| $this->destinations || $this->optional || $this->equality || $this->fixed_result) return false;
		$projection = new record_projection();
		if (!$projection->finish($fn, $binders, [], $this->ordinary_result !== null)) return false;
		$count = count($this->relay_slots);
		foreach ($this->relay_slots as $slot) $projection->snapshot($slot);
		if (!shared_scratch::fits($count)) return false;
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
		$binders = record_projection::body_binders($fn, $this->record) + ($this->record?->temporaries ?? []);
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
				if (Collection_Roles::mask($type) && !$this->record->owner($type, $binders)) return false;
			}
		}
		if ($locals) foreach ($this->edges as $edge) if (($edge->binding || $edge->owner_inputs) && !$edge->settle($binders, $plans[$edge->target]->record, $fn)) return false;
		return true;
	}

	/** @return array<string,physical_projection> */
	public function projections(): array
	{
		return Generic_Requirements::ordered($this);
	}

	/** @return array<string,physical_projection> */
	public function value_projections(): array
	{
		return Generic_Requirements::values($this);
	}

	/** Invalidate caller delivery even when an edited composition preserves arity. @return array */
	public function convention(): array
	{
		// A destination or member can change while its binder and operation stay the same.
		$projections = array_map(static fn(physical_projection $p): array => [$p->slot, $p->kind, $p->destination, $p->member],
			$this->projections());
		return [$this->scratch_limit, $this->staged_scratch, $this->inputs, $this->result, $this->shapes, $this->needs, $projections, $this->collection?->value, $this->fixed_result, $this->record?->places, $this->callbacks,
			$this->record?->limits, $this->record?->staged_iteration, array_map(static fn($type) => $type->name, $this->record?->temporaries ?? []),
			$this->replacement_snapshots, $this->record?->fixed_references,
			...($this->record?->frames ? ['frames'=>$this->record->frames] : []),
			...($this->ordinary_result === null ? [] : ['ordinary_result'=>$this->ordinary_result]),
			...($this->storage_only ? ['storage_only'=>true] : []),
			...($this->record?->has_members() ? ['members'=>true] : []),
			...($this->record?->has_sparse() ? ['sparse_equality'=>true] : [])];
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
		foreach ($edge->imported_ranges ?? $callee->ranges as $slot => $requirements) {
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
		if (!$this->ranges || (!$binding && !$origin->generic_method_origin)) return;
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
			$this->scratch_limit = min($this->scratch_limit ?? shared_scratch::FRAME_BYTES, $callee->scratch_limit);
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
	/** An owner address can be demanded across a back edge. Visit only incoming
	 * compact borrows and enqueue their callers when a place or provider is added.
	 * @param array<string,self> $plans @param array<string,ast_function_declaration> $owners */
	public static function settle_inputs(array $plans, array $owners): bool
	{
		$incoming = $pending = $binders = [];
		foreach ($owners as $name => $fn) {
			foreach ($plans[$name]->edges as $edge) {
				if (!$edge->owner_inputs) continue;
				$child = $plans[$edge->target]->record;
				if (!$child) continue;
				$incoming[$edge->target][] = [$name, $edge];
				foreach ($edge->owner_inputs as $slot => $_) {
					if ($child->borrows_owner($slot)) $pending[$edge->target] = true;
				}
			}
		}
		while ($pending) {
			$target = array_key_first($pending);
			unset($pending[$target]);
			$child = $plans[$target]->record;
			foreach ($incoming[$target] as [$name, $edge]) {
				$caller = $plans[$name];
				$record = $caller->record;
				foreach ($edge->owner_inputs as $slot => $input) {
					if (!$child->borrows_owner($slot)) continue;
					if (!$record) return false;
					$before = count($record->places) + count($record->providers);
					$fn = $owners[$name];
					$binders[$name] ??= record_projection::body_binders($fn, $record) + $record->temporaries;
					if (!$record->forward_owner($fn->parameters[$input], $binders[$name], $child->owner_descriptor($slot))) return false;
					if (count($record->places) + count($record->providers) === $before) continue;
					$caller->inputs = array_fill(0, count($record->places), 0);
					if (isset($incoming[$name])) $pending[$name] = true;
				}
			}
		}
		return true;
	}

	/** Validate the snapshot count from an installed generic contract. */
	public static function fits(int $count /** uint64 */, int $padding /** uint8 */ = 0): bool
	{
		return shared_scratch::fits($count, $padding);
	}
}

/**
 * Immutable after selection. No declaration or body references cross generation boundaries.
 * Stage 3. Keep per-unit expansion costs separate from semantic admission of shared calls.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::GENERICS)]
#[Responsibilities(Responsibility::OPERATIONS)]
#[MigrationPending('M04')]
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

require_once __DIR__ . '/../../05_backend/lowering/record_projection.php';
require_once __DIR__ . '/../../05_backend/lowering/operation_requirements.php';

require_once __DIR__ . '/../../05_backend/lowering/generic_planning.php';
