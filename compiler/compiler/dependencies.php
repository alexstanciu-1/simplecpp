<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Invalidation target for prepared bodies and inline struct layouts. */
interface dependency_watcher {
	/** Stable source identity for the lifetime of registered subscriptions; forget before changing ownership. */
	public function dependency_source_key(): string;

	/** Invalidate owned caches and enqueue work; do not prepare, throw or mutate subscriptions during dispatch. */
	public function invalidate_dependencies(): void;
}

/** Bodies and signature groups share graph identity. Only authored reference returns contribute diagnostics. */
interface reference_call_node
{
	public function cycle_return_target(): ?statement_return_target;
}

/** Resolve a closure call against the current generation when validating the graph. */
interface reference_call_target
{
	public function cycle_callee(): ?reference_call_node;
}

/** Deferred signature grouping covers callable producers and the invocations that use them. */
interface reference_call_site {
}

/** Preparation has already identified the actual callback and the lexical caller. */
final class reference_invocation implements reference_call_site
{
	public function __construct(public private(set) reference_call_node $caller, public private(set) callable_signature_source $source)
	{
	}
}

/** A prepared call borrows one target. Only direct calls have a declared function signature. */
interface prepared_call_target
{
	public function direct_signature(): ?callable_signature;
}

/** Late resolution follows the current declaration of a named callable after an edit. */
interface named_callable_target extends reference_call_target, prepared_call_target
{
	public function callable_implementation(): ?ast_function_declaration;
}

/** Concrete closure targets, weakly keyed on both backends. */
final class reference_call_targets
{
	/** @var \WeakMap<reference_call_target,bool> */
	public private(set) \WeakMap $targets /** weak_key_map<bool,reference_call_target> */;

	public function __construct()
	{
		$this->targets = new \WeakMap();
	}
}

/** Shared between the dependency coordinator and one synchronous cycle validation. */
final class reference_call_edges
{
	/** @var \WeakMap<reference_call_node,reference_call_targets> */
	public private(set) \WeakMap $callers /** weak_key_map<reference_call_targets,reference_call_node> */;

	public function __construct()
	{
		$this->callers = new \WeakMap();
	}
}

/** Optional emission requirements on an existing symbol/watch relation; native uint16 mask bits. */
enum dependency_use: int
{
	case enum_from_value = 1;
	case enum_name = 2;
	case enum_value = 4;
	case async_wait = 16;
	case async_task = 32;
	case record_decode = 256;
	case record_json_decode = 2048;
	case record_encode = 512;
	case record_json_encode = 1024;
	case record_result = 128;
	case object_default_factory = 8192;
	case reordered_base = 64;
	case enum_try_from_value = 8;

	public const array enum_helper_uses /** dependency_use[] */ = [self::enum_from_value, self::enum_name, self::enum_value, self::enum_try_from_value];
}

/**
 * Session-owned dependency relations and batched invalidation, independent of function contracts and AST traversal.
 * Example: watch($symbol, $body); changed($symbol); dispatch() invalidates that body once per batch.
 */
final class Dependency_Watches
{
	/** CONSTANTS */
	/** Subscription mask for source-name binding, separate from enum helper emission uses. */
	public const int PARAMETER_NAMES = 16;

	/** PROPERTIES */
	/** Completed bodies awaiting the generation join, including siblings of a failed source. @var array<int,ast_function_body> */
	private array $pending_demands = [];

	/**
	 * Native non-owning symbols/watchers, grouped by stable source key. Owning buckets never escape this coordinator.
	 * @var \SplObjectStorage<symbol_entry,\ArrayObject<string,\SplObjectStorage<dependency_watcher,int>>>
	 */
	private \SplObjectStorage $observers /** SplObjectStorage<symbol_entry,ArrayObject<string,SplObjectStorage<dependency_watcher,uint16>>> */;
	/**
	 * Native non-owning reverse index for watcher retirement and subscription replacement.
	 * @var \SplObjectStorage<dependency_watcher,\SplObjectStorage<symbol_entry,bool>>
	 */
	private \SplObjectStorage $targets /** SplObjectStorage<dependency_watcher,SplObjectStorage<symbol_entry,bool>> */;
	/**
	 * Native non-owning pending notifications; retired watchers must remain alive until dispatch completes.
	 * @var \SplObjectStorage<dependency_watcher,null>
	 */
	private \SplObjectStorage $pending /** SplObjectStorage<dependency_watcher,null> */;

	/** @var array<int,ast_function_body> Roots containing named or concrete closure reference returns. */
	private array $reference_callers /** array<int,ast_function_body> */ = [];
	/** @var array<int,list<reference_call_site>> Sites owned by each live prepared body. */
	private array $callable_sites /** array<int,list<reference_call_site>> */ = [];
	private bool $reference_cycles_checked = false;
	/**
	 * Identities of live bodies that directly publish an owning receiver.
	 *
	 * @var bool[]
	 */
	private array $owning_receivers /** array<int,bool> */ = [];
	/** Explicit uses checked after constructor bodies establish receiver requirements. @var array<int,array<int,array{record_type_definition,ast_type_reference}>> */
	private array $inline_classes /** array<int,array<int,array{record_type_definition,ast_type_reference}>> */ = [];
	/** Edges involving a concrete closure, keyed by the actual calling body. */
	private ?reference_call_edges $closure_edges = null;

	/** One check per source call even when several destination leaves depend on it. @var array<int,array<int,ast_call_expression>> */
	private array $projection_calls /** array<int,array<int,ast_call_expression>> */ = [];
	/** Launch expressions by declaring body. Resolve named workers through their live call symbols at validation. @var array<int,list<ast_call_expression>> */
	private array $worker_batches /** array<int,list<ast_call_expression>> */ = [];
	private bool $workers_checked = false;
	/** @var array<int,ast_function_declaration> Prepared users, including templates awaiting publication. */
	private array $weak_identity_users = [];

	/** Session-owned demand graph, allocated only by programs that call static methods. */
	private ?Called_Methods $called_method_cache = null;
	private ?Generic_Functions $generic_functions = null;
	private ?Generic_Record_Methods $generic_record_methods = null;

	/** CONSTRUCTOR */
	public function __construct()
	{
		$this->observers = new \SplObjectStorage();
		$this->targets = new \SplObjectStorage();
		$this->pending = new \SplObjectStorage();
	}

	/** METHODS */
	/** Queue only newly published symbolic bodies. Deletion and re-preparation detach the previous occurrence. */
	public function publish_demands(ast_function_body $body): void
	{
		$this->pending_demands[spl_object_id($body)] = $body;
	}

	/** @return array<int,ast_function_body> */
	public function pending_demands(): array
	{
		return $this->pending_demands;
	}

	/** Acknowledge one completed binding, leaving unprocessed siblings pending on failure. */
	public function settle_demands(ast_function_body $body): void
	{
		unset($this->pending_demands[spl_object_id($body)]);
	}

	public function inline_class(dependency_watcher $watcher, record_type_definition $type, ast_type_reference $site): void
	{
		$this->inline_classes[spl_object_id($watcher)][spl_object_id($type)] = [$type, $site];
	}

	/** Recheck retained consumers after changes to constructors or inherited layouts. */
	public function validate_inline_classes(): void
	{
		foreach ($this->inline_classes as $uses) {
			foreach ($uses as [$type, $site]) $type->require_inline_class($site);
		}
	}

	public function owning_receiver(ast_function_body $body): void
	{
		$this->owning_receivers[spl_object_id($body)] = true;
	}

	public function has_owning_receivers(): bool
	{
		return $this->owning_receivers !== [];
	}

	/** Register the caller's demand without inspecting or preparing foreign syntax. */
	public function static_call(dependency_watcher $caller, symbol_entry $method, symbol_entry $called): called_method_instance
	{
		$cache = $this->called_method_cache;
		if ($cache === null) {
			$cache = new Called_Methods();
			$this->called_method_cache = $cache;
		}
		return $cache->request($caller, $method, $called);
	}

	/** Own authored generic demands for this preparation lineage. */
	public function generic_functions(bool $create = false): ?Generic_Functions
	{
		if ($create) $this->generic_functions ??= new Generic_Functions();
		return $this->generic_functions;
	}

	/** Own receiver-bound generic method preparation for this lineage. */
	public function generic_record_methods(bool $create = false): ?Generic_Record_Methods
	{
		if ($create) $this->generic_record_methods ??= new Generic_Record_Methods();
		return $this->generic_record_methods;
	}

	/** Observe the existing demand graph without creating it. */
	public function called_methods(): ?Called_Methods
	{
		return $this->called_method_cache;
	}

	/** Register one identity pair; repeated reads of the same symbol do not allocate additional relations. */
	public function watch(symbol_entry $symbol, dependency_watcher $watcher, int $uses /** uint16 */ = 0): void
	{
		$source_key = $watcher->dependency_source_key();
		if ($source_key === '') {
			throw new \LogicException('A dependency watcher requires a source key');
		}
		if (!$this->observers->offsetExists($symbol)) {
			$this->observers[$symbol] = new \ArrayObject();
		}
		$groups = $this->observers[$symbol];
		if (!isset($groups[$source_key])) {
			$groups[$source_key] = new \SplObjectStorage();
		}
		if (!$this->targets->offsetExists($watcher)) {
			$this->targets[$watcher] = new \SplObjectStorage();
		}
		$group = $groups[$source_key];
		$group[$watcher] = ($group->offsetExists($watcher) ? $group[$watcher] : 0) | $uses;
		$targets = $this->targets[$watcher];
		if (!$targets->offsetExists($symbol)) $targets[$symbol] = false;
	}

	/** Register the ordinary symbol watch and distinguish an invocation from a name lookup. */
	public function watch_call(symbol_entry $symbol, ast_function_body $caller, int $uses /** uint16 */ = 0): void
	{
		$this->watch($symbol, $caller, $uses);
		$this->targets[$caller][$symbol] = true;
		$this->reference_cycles_checked = false;
		if ($caller->parent->returns_reference) $this->reference_callers[spl_object_id($caller)] = $caller;
	}

	/** Replace outgoing edges before re-preparing a retained closure. Its enclosing body owns the incremental root. */
	public function begin_lambda(ast_function_body $owner, ast_lambda_expression $lambda): void
	{
		$this->callable_site($owner, $lambda);
		if ($this->closure_edges !== null) unset($this->closure_edges->callers[$lambda]);
		if ($lambda->returns_reference) {
			$this->reference_callers[spl_object_id($owner)] = $owner;
			$this->reference_cycles_checked = false;
		}
	}

	/** Record the invocation using the binding selected for this operation, independent of argument order. */
	public function invocation(ast_function_body $owner, reference_call_node $caller, callable_signature_source $source): void
	{
		$this->callable_site($owner, new reference_invocation($caller, $source));
	}

	/** Defer exact-signature grouping until a reference-return root actually needs cycle validation. */
	public function callable_site(ast_function_body $owner, reference_call_site $site): void
	{
		$id = spl_object_id($owner);
		if (!isset($this->callable_sites[$id]) && !$this->targets->offsetExists($owner)) $this->targets[$owner] = new \SplObjectStorage();
		$this->callable_sites[$id][] = $site;
		if ($owner->parent->returns_reference) $this->reference_callers[$id] = $owner;
		$this->reference_cycles_checked = false;
	}

	/** Only an invocation connects the caller to a concrete closure or its body to a named callee. */
	public function closure_call(reference_call_node $caller, reference_call_target $target): void
	{
		$this->closure_edges ??= new reference_call_edges();
		$edges = $this->closure_edges->callers[$caller] ??= new reference_call_targets();
		$edges->targets[$target] = true;
		if ($caller instanceof ast_function_body && $caller->parent->returns_reference) $this->reference_callers[spl_object_id($caller)] = $caller;
		$this->reference_cycles_checked = false;
	}

	/** Check direct calls reachable from reference-returning functions. Removing edges cannot create a cycle. */
	public function validate_reference_calls(): void
	{
		if ($this->reference_cycles_checked || $this->reference_callers === []) return;
		$cycles = new Reference_Call_Cycles($this->targets, $this->closure_edges);
		$cycles->validate($this->reference_callers, $this->callable_sites);
		$this->reference_cycles_checked = true;
	}

	/** Track a storage guarantee until its caller is retired or rebound. */
	public function projection_call(ast_function_body $caller, ast_call_expression $call): void
	{
		if (!$this->targets->offsetExists($caller)) $this->targets[$caller] = new \SplObjectStorage();
		$this->projection_calls[spl_object_id($caller)][spl_object_id($call)] = $call;
	}

	/** Body-only edits can change the guarantee without invalidating the caller's signature watch. */
	public function validate_projection_calls(): void
	{
		$verified = [];
		foreach ($this->projection_calls as $sites) {
			foreach ($sites as $call) {
				if (!self::preserves_projection($call, $verified)) {
					throw new diagnostic($call->source(), $call->byte_start(),
						'Cannot prove the selected element survives the call to ' . $call->name . '()');
				}
			}
		}
	}

	/** The launch belongs to this prepared body until replacement or retirement. */
	public function worker_batch(ast_function_body $caller, ast_call_expression $batch): void
	{
		if (!$this->targets->offsetExists($caller)) $this->targets[$caller] = new \SplObjectStorage();
		$this->worker_batches[spl_object_id($caller)][] = $batch;
		$this->workers_checked = false;
	}

	/** Recheck from live launches after any body edit, even when its callable signature is stable. */
	public function validate_workers(): void
	{
		if ($this->worker_batches === [] || $this->workers_checked) return;
		Mt_Safety::check($this->worker_batches);
		$this->workers_checked = true;
	}

	/** Replace a signature in its existing source bucket before delivering this publication's changes. */
	public function replace_signature(ast_function_declaration $old, ast_function_declaration $new): void
	{
		if ($this->targets->offsetExists($old)) {
			$key = $old->dependency_source_key();
			$targets = $this->targets[$old];
			foreach ($targets as $symbol) {
				$group = $this->observers[$symbol][$key];
				$group[$new] = $group[$old];
				$group->offsetUnset($old);
			}
			$this->targets[$new] = $targets;
			$this->targets->offsetUnset($old);
		}
		if ($this->pending->offsetExists($old)) {
			$this->pending[$new] = null;
			$this->pending->offsetUnset($old);
		}
	}

	/** Query a requirement without exposing buckets or inspecting foreign executable ASTs. */
	public function has_use(symbol_entry $symbol, dependency_use $use): bool
	{
		if (!$this->observers->offsetExists($symbol)) return false;
		foreach ($this->observers[$symbol] as $group) {
			foreach ($group as $watcher) {
				if (($group[$watcher] & $use->value) !== 0) return true;
			}
		}
		return false;
	}

	public function use_weak_identity(ast_function_body $body): void
	{
		$this->weak_identity_users[spl_object_id($body)] = $body->parent;
	}

	public function needs_weak_identity(): bool
	{
		// Only demand the provider while the template has a published implementation.
		return array_any($this->weak_identity_users, static fn(ast_function_declaration $owner): bool =>
			!$owner->is_symbolic_generic() || $owner->shared_plan !== null);
	}

	/** Remove all subscriptions and any queued notification before rebuilding or abandoning a watcher. */
	public function forget(dependency_watcher $watcher): void
	{
		$id = spl_object_id($watcher);
		if ($this->closure_edges !== null) {
			if ($watcher instanceof reference_call_node) unset($this->closure_edges->callers[$watcher]);
			// A reader can keep retired syntax alive after its outgoing calls cease to be current.
			foreach ($this->callable_sites[$id] ?? [] as $site) {
				if ($site instanceof ast_lambda_expression) unset($this->closure_edges->callers[$site]);
			}
		}
		unset($this->pending_demands[$id]);
		unset($this->projection_calls[$id], $this->reference_callers[$id], $this->callable_sites[$id], $this->owning_receivers[$id], $this->inline_classes[$id],
			$this->weak_identity_users[$id]);
		if ($this->worker_batches !== []) {
			unset($this->worker_batches[$id]);
			$this->workers_checked = false;
		}
		$cache = $this->called_method_cache;
		$cache?->forget($watcher);
		$this->generic_functions?->forget($watcher);
		$this->generic_record_methods?->forget($watcher);
		$this->pending->offsetUnset($watcher);
		if (!$this->targets->offsetExists($watcher)) {
			return;
		}
		$source_key = $watcher->dependency_source_key();
		foreach ($this->targets[$watcher] as $symbol) {
			/** @var symbol_entry $symbol */
			$groups = $this->observers[$symbol];
			$groups[$source_key]->offsetUnset($watcher);
			if (count($groups[$source_key]) === 0) {
				unset($groups[$source_key]);
			}
			if (count($groups) === 0) {
				$this->observers->offsetUnset($symbol);
			}
		}
		$this->targets->offsetUnset($watcher);
	}

	/** Queue observers; publication decides which semantic changes matter and explicitly ends the batch. */
	public function changed(symbol_entry $symbol, int $only /** uint16 */ = 0): void
	{
		if (!$this->observers->offsetExists($symbol)) {
			return;
		}
		foreach ($this->observers[$symbol] as $watchers) {
			foreach ($watchers as $watcher) {
				/** @var dependency_watcher $watcher */
				if ($only !== 0 && ($watchers[$watcher] & $only) === 0) continue;
				$this->pending[$watcher] = null;
			}
		}
	}

	/** Deliver once per watcher, including notifications relayed by embedded layouts. */
	public function dispatch(): void
	{
		if (count($this->pending) === 0) return;
		$cache = $this->called_method_cache;
		if ($cache !== null) $cache->invalidate();
		$delivered = new \SplObjectStorage();
		while (count($this->pending) !== 0) {
			$pending = $this->pending;
			$this->pending = new \SplObjectStorage();
			foreach ($pending as $watcher) {
				/** @var dependency_watcher $watcher */
				if (!$delivered->offsetExists($watcher)) {
					$delivered[$watcher] = null;
					$watcher->invalidate_dependencies();
				}
			}
		}
	}

	/** Retire a known replaced/removed observer without scanning the live watcher inventory. */
	public function retire(dependency_watcher $watcher): void
	{
		$this->forget($watcher);
		if ($watcher instanceof record_type_definition) $watcher->detach_layout();
		if ($watcher instanceof ast_function_declaration) $watcher->watch_signature(null);
		$this->pending[$watcher] = null;
	}

	/**
	 * Retire absent observers, queuing one final invalidation before publication returns.
	 * @param dependency_watcher[] $watchers Complete live inventory supplied by the publication owner.
	 */
	public function retain(array $watchers /** list<dependency_watcher> */): void
	{
		$live = new \SplObjectStorage();
		foreach ($watchers as $watcher) {
			$live[$watcher] = null;
		}
		/** @var dependency_watcher[] $removed */
		$removed = [];
		foreach ($this->targets as $watcher) {
			/** @var dependency_watcher $watcher */
			if (!$live->offsetExists($watcher)) {
				$removed[] = $watcher;
			}
		}
		foreach ($removed as $watcher) {
			$this->retire($watcher);
		}
	}

	/** Query counts without exposing mutable buckets; null counts observers across all sources. */
	public function observer_count(symbol_entry $symbol, ?string $source_key = null): int /** uint32 */
	{
		if (!$this->observers->offsetExists($symbol)) {
			return 0;
		}
		$groups = $this->observers[$symbol];
		if ($source_key !== null) {
			return isset($groups[$source_key]) ? count($groups[$source_key]) : 0;
		}
		$count = 0;
		foreach ($groups as $watchers) {
			$count += count($watchers);
		}
		return $count;
	}

	/** Use after successful preparation; absent watches before preparation do not prove absence of external use. */
	public function has_external_observers(symbol_entry $symbol, string $declaring_source_key): bool
	{
		if (!$this->observers->offsetExists($symbol)) {
			return false;
		}
		foreach ($this->observers[$symbol] as $source_key => $_) {
			if ((string) $source_key !== $declaring_source_key) {
				return true;
			}
		}
		return false;
	}

	/** STATIC METHODS */
	/** Follow only published obligations reachable from a live selection. An active
	 * edge is a cycle without a settled guarantee. Rebuild the memo after every edit.
	 * @param array<int,bool> $verified */
	private static function preserves_projection(ast_call_expression $call, array &$verified /** array<int,bool> */): bool
	{
		$body = $call->projection_body();
		if (!$body) return false;
		if (!$body->projection_calls) return true;
		$stack = [$body];
		$next = [0];
		while ($stack) {
			$depth = count($stack) - 1;
			$current = $stack[$depth];
			$id = spl_object_id($current);
			if (!$next[$depth]) {
				if (isset($verified[$id])) {
					if (!$verified[$id]) return false;
					array_pop($stack);
					array_pop($next);
					continue;
				}
				$verified[$id] = false;
			}
			$edge = $current->projection_calls[$next[$depth]++] ?? null;
			if (!$edge) {
				$verified[$id] = true;
				array_pop($stack);
				array_pop($next);
				continue;
			}
			$callee = $edge->projection_body($current->parent);
			if (!$callee) return false;
			if ($callee->projection_calls) {
				$stack[] = $callee;
				$next[] = 0;
			}
		}
		return true;
	}
}

/** Check recursive components over current direct calls, concrete closures and exact indirect signatures. */
final class Reference_Call_Cycles
{
	/** PROPERTIES */
	/** @var array<int,int> Discovery order by graph node identity. */
	private array $order /** array<int,int> */ = [];
	/** @var array<int,bool> Nodes still on the component stack. */
	private array $active /** array<int,bool> */ = [];
	/** @var list<reference_call_node> Nodes awaiting component assignment. */
	private array $stack /** list<reference_call_node> */ = [];
	/** @var diagnostic[] Cycle members with reference results. */
	private array $errors /** list<diagnostic> */ = [];

	/** @var array<int,array<int,reference_call_node>> Caller-to-group and group-to-target adjacency for this validation. */
	private array $indirect /** array<int,array<int,reference_call_node>> */ = [];

	/** CONSTRUCTOR */
	public function __construct(private \SplObjectStorage $targets, private ?reference_call_edges $closure_edges)
	{
	}

	/** METHODS */
	private function edge(reference_call_node $from, reference_call_node $to): void
	{
		$this->indirect[spl_object_id($from)][spl_object_id($to)] = $to;
	}

	/**
	 * Build one graph node per exact signature and callable representation before checking recursive components.
	 * @param array<int,ast_function_body> $roots
	 * @param array<int,list<reference_call_site>> $sites
	 */
	public function validate(array $roots /** array<int,ast_function_body> */, array $sites /** array<int,list<reference_call_site>> */): void
	{
		// Keep both canonical identities live while edges are indexed, including pointer-only targets.
		$groups = [];
		foreach ($sites as $body_sites) {
			foreach ($body_sites as $site) {
				if ($site instanceof reference_invocation) {
					$group = callable_signature_index::element($site->source->invocation_signature());
					$this->edge($site->caller, $site->source instanceof stored_callable_source ? $group : $group->signature);
				} elseif ($site instanceof ast_callable_reference) {
					$target = $site->implementation()->body();
					$group = callable_signature_index::element($site->type_def());
					$this->edge($group, $target);
					$this->edge($group->signature, $target);
				} else {
					$type = $site->type_def();
					$group = callable_signature_index::element($type->signature);
					if (!$type->has_borrow && !$type->has_defaults) $this->edge($group, $site);
					if ($type->admits_pointer()) $this->edge($group->signature, $site);
					if ($site->returns_reference) $roots[spl_object_id($site)] = $site;
				}
				$groups[spl_object_id($group)] = $group;
			}
		}
		foreach ($roots as $body) {
			if (!isset($this->order[spl_object_id($body)])) $this->visit($body);
		}
		if ($this->errors !== []) throw new diagnostic_group(Declaration_Diagnostics::ordered($this->errors));
	}

	/** Follow one current-generation edge and update the component's low link. */
	private function visit_edge(reference_call_node $callee, int $id /** uint64 */, int &$low /** size_t */, bool &$self_call): void
	{
		$next = spl_object_id($callee);
		if ($next === $id) $self_call = true;
		if (!isset($this->order[$next])) $low = min($low, $this->visit($callee));
		elseif (isset($this->active[$next])) $low = min($low, $this->order[$next]);
	}

	/** Pop one complete component at its lowest discovery index and diagnose its reference-return members. */
	private function visit(reference_call_node $body): int
	{
		$id = spl_object_id($body);
		$low = $this->order[$id] = count($this->order);
		$this->stack[] = $body;
		$this->active[$id] = true;
		$self_call = false;
		foreach ($this->indirect[$id] ?? [] as $callee) $this->visit_edge($callee, $id, $low, $self_call);
		$targets = $this->targets[$body] ?? null;
		if ($targets !== null) foreach ($targets as $symbol) {
			if ($targets[$symbol] && ($callee = $symbol->declaration()?->optional_body()) !== null) {
				$this->visit_edge($callee, $id, $low, $self_call);
			}
		}
		foreach ($this->closure_edges->callers[$body]->targets ?? [] as $target => $_) {
			$callee = $target->cycle_callee();
			if ($callee !== null) $this->visit_edge($callee, $id, $low, $self_call);
		}
		if ($low === $this->order[$id]) {
			$cyclic = $self_call || end($this->stack) !== $body;
			do {
				$member = array_pop($this->stack);
				unset($this->active[spl_object_id($member)]);
				$function = $cyclic ? $member->cycle_return_target() : null;
				if ($function?->returns_reference) {
					$this->errors[] = new diagnostic($function->source(), $function->byte_start(),
						'Recursive reference return is unsupported: ' . ($function instanceof ast_lambda_expression ? 'closure' : $function->name()));
				}
			} while ($member !== $body);
		}
		return $low;
	}
}
