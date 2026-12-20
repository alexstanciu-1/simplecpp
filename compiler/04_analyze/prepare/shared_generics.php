<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Distinct projections of the same binder may coexist in one private signature. */
enum generic_projection
{
	case element;
	case equality;
	case table;
	case storage;

}

/** Binders precede composed positions in first-use order. */
final class shared_generic_plan
{
	/** CONSTANTS */
	/** One fixed slot covers the current normalized word, string and qualified collection transports. */
	public const int SLOT_BYTES = 24;
	public const int FRAME_BYTES = 2048;

	/** PROPERTIES */
	/** @var list<int> Required descriptor positions, sorted in declaration order. */
	public private(set) array $needs = [];
	/** @var list<int> Callee descriptor positions expressed in this declaration's binders. */
	public private(set) array $forward = [];
	/** @var array<string,true> Physical obligations for concrete qualification. */
	public private(set) array $uses = [];
	/** @var array<string,array> Immediate callee conventions invalidate same-arity member edits. */
	public private(set) array $callees = [];

	public function observe_call(self $child): void
	{
		$this->callees[$child->name] = $child->convention();
	}

	/** CONSTRUCTOR */
	/** @param list<int> $inputs @param list<int> $arguments @param list<int> $bindings @param array<int,int> $copies @param array<int,string> $shapes @param list<generic_call_edge> $edges */
	public function __construct(public private(set) string $name, public private(set) array $inputs,
		public private(set) ?int $result, public private(set) ?int $source, public private(set) ?int $literal,
		public private(set) ?string $callee, public private(set) array $arguments, public private(set) array $bindings,
		public private(set) array $copies, public private(set) bool $worker_values,
		public private(set) array $shapes,
		public private(set) array $edges = [], public private(set) int $cost = 0, public private(set) bool $storage_only = false,
		public private(set) ?string $collection = null,
		public private(set) bool $fixed_result = false, bool $removal = false, bool $replacement = false, public private(set) bool $key_snapshot = false,
		public private(set) bool $table_only = false, public private(set) bool $whole = false,
		public private(set) bool $equality = false, public private(set) bool $optional = false,
		public private(set) ?record_projection $record = null)
	{
		if ($replacement) $this->uses['replace'] = true;
		if ($removal) $this->uses['remove'] = true;
		$needs = !$whole && $collection !== 'header' ? [$result] : $copies;
		if ($source !== null) $needs[] = $result;
		$this->needs = array_values(array_unique($needs));
		sort($this->needs);
	}

	/** METHODS */
	/** @return array<string,array{int,generic_projection}> Stable descriptor names in binder order. */
	public function projections(): array
	{
		if ($this->record) return $this->record->providers;
		if ($this->collection === 'header') return [];
		if ($this->collection === 'hash') {
			$projections = $this->table_only ? [] : ['d0' => [0, generic_projection::element]];
			if ($this->key_snapshot) $projections['d1'] = [1, generic_projection::storage];
			return $projections + ['table' => [1, generic_projection::table]];
		}
		if (!$this->whole) return ['d0' => [$this->result, generic_projection::element]]
			+ ($this->equality ? ['eq' => [$this->result, generic_projection::equality]] : []);
		$ordered = [];
		foreach ($this->needs as $i) $ordered["d$i"] = [$i, generic_projection::storage];
		return $ordered;
	}

	/** Invalidate caller delivery even when an edited composition preserves arity. @return array */
	public function convention(): array
	{
		return [$this->inputs, $this->result, $this->shapes, $this->needs, $this->projections(), $this->literal, $this->collection, $this->fixed_result, $this->record?->places];
	}

	/** A demanded composed input is supplied by the corresponding actual argument. */
	private function forwarded_slot(self $callee, int $slot): int
	{
		if (isset($this->bindings[$slot])) return $this->bindings[$slot];
		$input = array_search($slot, $callee->inputs, true);
		if ($input === false) throw new \LogicException('Unbound composed descriptor');
		return $this->inputs[$this->arguments[$input]];
	}

	/** Inherit confinement through calls until the graph stabilizes. */
	public function inherit_contract(self $callee): bool
	{
		$before = [$this->worker_values, $this->storage_only, $this->key_snapshot, $this->uses, $this->collection];
		if ($callee->collection) {
			if ($this->collection === 'header' && $callee->collection === 'vector') $this->collection = 'vector';
			$this->key_snapshot = $this->key_snapshot || $callee->key_snapshot;
			$this->uses += $callee->uses;
		}
		$this->worker_values = $this->worker_values && $callee->worker_values;
		$this->storage_only = $this->storage_only && $callee->storage_only;
		return $before !== [$this->worker_values, $this->storage_only, $this->key_snapshot, $this->uses, $this->collection];
	}

	/** Propagate only physical demands through already admitted calls. */
	public function propagate(self $callee): bool
	{
		$this->forward = array_map(fn(int $i): int => $this->forwarded_slot($callee, $i), $callee->needs);
		$lost_worker = $this->inherit_contract($callee);
		$count = count($this->needs);
		$this->needs = array_values(array_unique([...$this->needs, ...$this->forward]));
		sort($this->needs);
		return $lost_worker || count($this->needs) !== $count;
	}

	/** STATIC METHODS */
	/** Bound fixed slots and the padding required for each dynamically aligned forward. */
	public static function fits(int $count, int $padding = 0): bool
	{
		return $count <= intdiv(self::FRAME_BYTES, (self::SLOT_BYTES + $padding + 7) & ~7);
	}
}

/** Immutable after selection. No declaration or body references cross generation boundaries. */
final class generic_visibility
{
	/** @param array<string,shared_generic_plan> $plans @param array<string,string> $sources */
	public function __construct(public private(set) array $plans, public private(set) array $sources, public private(set) bool $force)
	{
	}

	/** Small forwarding bodies pay for inner calls before seeing a constant descriptor.
	 * Apply only to the acyclic, budgeted set selected in the consumer unit. */
	public function inline(shared_generic_plan $plan): bool
	{
		return isset($this->plans[$plan->name]) && ($this->force || ($plan->record && $plan->cost <= 12) || ($plan->edges && $plan->cost <= 8));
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
	/** @var array<string,array<string,bool>> Ordinary call roots. Opaque forwarding edges alone never force inlining. */
	private array $roots = [];
	private string $policy;

	/** CONSTRUCTOR */
	public function __construct(private array $methods = [])
	{
		$this->policy = str_replace('unified-', '', Generic_Policy::current());
	}

	/** METHODS */
	/** Keep the specialized reference for declarations outside the measured address convention. */
	public function demand(ast_function_declaration $origin, scope $symbols, string $source, generic_call_binding|ast_function_declaration $binding): ?shared_generic_plan
	{
		$pending = $owners = $active = [];
		$root_name = $origin->generic_summary?->name ?? $origin->name();
		$queue = [[$origin, array_keys(record_projection::binders($origin)), null]];
		while ($queue) {
			[$fn, $mapping, $parent] = array_pop($queue);
			if (!$fn instanceof ast_function_declaration || !($summary = $fn->generic_summary)) return null;
			$name = $summary->name;
			// A second independent use may substitute different arguments. Only a back edge must close.
			if ($mapping === null) {
				unset($active[$name]);
				continue;
			}
			if (isset($active[$name]) && $mapping !== $active[$name]) return null;
			if (isset($pending[$name]) || isset($this->plans[$name])) continue;
			$active[$name] = $mapping;
			$queue[] = [$fn, null, null];
			$pending[$name] = clone $summary;
			$owners[$name] = $fn;
			if ($summary->callee !== null) {
				$next = array_map(static fn(int $i): int|string => $mapping[$i] ?? $name . '#' . $i, $summary->bindings);
				$queue[] = [$symbols->resolve('func:' . $summary->callee), $next, $summary];
			}
			foreach ($summary->edges as $edge) {
				$target = $this->methods[$edge->target] ?? $symbols->resolve('func:' . $edge->target);
				$child = $target?->generic_summary;
				if (!$child || $child->equality || $child->optional || $edge->collection !== ($child->collection !== null)) return null;
				if ($summary->record && !$summary->record->forwards($child, $edge)) return null;
				$next = [];
				foreach ($edge->arguments as $argument) $next[] = is_int($argument) ? $mapping[$argument] : $argument;
				$queue[] = [$target, $next, $summary];
			}
		}
		do {
			$changed = false;
			foreach (array_reverse($pending) as $plan) {
				foreach ($plan->edges as $edge) {
					$child = $pending[$edge->target] ?? $this->plans[$edge->target];
					if ($plan->record) $plan->observe_call($child);
					if ($edge->collection && $child->collection !== 'header') {
						if ($child->collection === 'vector' && $edge->arguments !== [$plan->result]) return null;
						if ($plan->collection !== $child->collection && !($plan->collection === 'header' && $child->collection === 'vector')) return null;
					}
					if ($plan->inherit_contract($child)) $changed = true;
				}
				if ($plan->callee === null) continue;
				$target = $pending[$plan->callee] ?? $this->plans[$plan->callee];
				// Whole-value forwards supply only the common copy/drop prefix.
				if ($target->equality || $target->optional || !$target->storage_only || $target->collection) return null;
				if ($plan->propagate($target)) $changed = true;
			}
		} while ($changed);
		$root = $pending[$root_name] ?? $this->plans[$root_name];
		if ($binding instanceof ast_function_declaration) {
			if (!$root->record?->supplies($binding)) return null;
		} elseif ($root->record || !$binding->supplies($root)) return null;
		$this->plans += $pending;
		$this->owners += $owners;
		if ($this->policy !== 'shared' && $binding instanceof generic_call_binding) $this->roots[$source][$root_name] = true;
		return $root;
	}

	/** Record call sites use the same per-consumer visibility budget as direct binder calls. */
	public function expose(string $source, shared_generic_plan $plan): void
	{
		if ($this->policy !== 'shared' && isset($this->plans[$plan->name])) $this->roots[$source][$plan->name] = true;
	}

	/** Select entire small acyclic chains in stable order. Charge each definition once per caller unit.
	 * @return array<string,generic_visibility>
	 */
	public function visibility(): array
	{
		$result = [];
		foreach ($this->roots as $source => $roots) {
			// Keep visibility deterministic across discovery and edit order.
			ksort($roots);
			$selected = $sources = [];
			$budget = 64;
			// A projected record may supply several addresses for one source parameter.
			$field_budget = 32;
			foreach ($roots as $root => $_) {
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
					$active[$name] = true;
					$todo[] = [$name, true];

					$plan = $this->plans[$name];
					if (count($chain) >= 4 || count($plan->copies) > 2) continue 2;
					$chain[$name] = $plan;
					if ($plan->callee !== null) $todo[] = [$plan->callee, false];
					foreach ($plan->edges as $edge) $todo[] = [$edge->target, false];
					if (!isset($selected[$name])) $cost += max(1, $plan->cost) + count($plan->inputs) + 2 * count($plan->copies);
				}
				if ($this->plans[$root]->record) {
					if ($cost > $budget + $field_budget) continue;
					$extra = min($field_budget, $cost);
					$field_budget -= $extra;
					$cost -= $extra;
				} elseif ($cost > $budget) continue;
				$budget -= $cost;
				$selected += $chain;
			}
			if (!$selected) continue;
			ksort($selected, SORT_STRING);
			// Visible callers depend on the owner even when the signature is unchanged.
			foreach ($selected as $name => $plan) $sources[$name] = $this->owners[$name]->dependency_source_key();
			$result[$source] = new generic_visibility($selected, $sources, $this->policy === 'inline');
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
	/** Number each canonical open application once. Retain only its structural spelling in published plans.
	 * @param list<type_definition> $types @param array<int,string> $shapes */
	private static function position(type_definition $type, array &$types, array &$shapes): ?int
	{
		$slot = array_search($type, $types, true);
		if ($slot !== false) return $slot;
		if (!generic_call_binding::collection($type)) return null;
		$slot = count($types);
		$types[] = $type;
		$shapes[$slot] = $type->name;
		return $slot;
	}

	/** Recognize prepared identity copies, unused borrows and exact positional tail calls. */
	public static function select(ast_function_declaration $fn): ?shared_generic_plan
	{
		if (record_projection::applies($fn)) return null;
		$next = null;
		$body = $fn->optional_body();
		if (!$body?->is_prepared()) return null;
		if (!in_array(count($body->statements), [1, 2], true)) return null;
		$return = $body->statements[array_key_last($body->statements)];
		if (!$return instanceof ast_return_statement) return null;
		$value = $return->value;
		$write = count($body->statements) === 2 ? $body->statements[0] : null;
		$types = array_values($fn->generic_arguments);
		$inputs = $shapes = [];
		foreach ($fn->parameters as $parameter) {
			$i = self::position($parameter->type_def(), $types, $shapes);
			if ($i === null || $parameter->mode === passing_mode::reference) return null;
			$inputs[] = $i;
		}
		$result = self::position($fn->return_type_def(), $types, $shapes);
		if ($result === null) {
			if ($fn->return_type_def() !== type_registry::integer()) return null;
			$result = null;
		}
		$source = $literal = null;
		$args = $bindings = $copies = [];
		if ($write !== null || $value instanceof ast_binary_expression || $value instanceof ast_cast_expression
			|| ($value instanceof ast_name_expression && $value->type_def() !== $fn->return_type_def())) {
			return null;
		} elseif ($value instanceof ast_name_expression) {
			$source = array_search($value->local_binding(), $fn->parameters, true);
			if ($source === false || $inputs[$source] !== $result) return null;
		} elseif ($value instanceof ast_integer_expression && $result === null) {
			$literal = $value->integer();
		} elseif ($value instanceof ast_call_expression && $value->runtime_binding() === null && !$value->receiver && $value->has_direct_signature()) {
			$target = $value->function_def();
			if (!$target instanceof generic_call_binding || $target->return_type_def() !== $fn->return_type_def()) return null;
			$next = $target->generic_family->declaration();
			if (!$next instanceof ast_function_declaration) return null;
			foreach ($target->generic_arguments as $type) {
				$i = self::position($type, $types, $shapes);
				if ($i === null) return null;
				$bindings[] = $i;
			}
			foreach ($value->arguments as $j => $arg) {
				if (!$arg instanceof ast_name_expression || ($value->named->slots[$j] ?? $j) !== $j) return null;
				$i = array_search($arg->local_binding(), $fn->parameters, true);
				if ($i === false || $target->parameter_type($j) !== $types[$inputs[$i]]) return null;
				$args[] = $i;
				if ($next->parameters[$j]->mode === passing_mode::value) $copies[$j] = $inputs[$i];
			}
		} else return null;
		// Qualified argument slots currently require at most 24 bytes plus 7 alignment bytes.
		// Bound simultaneous scratch per forwarding frame to 2 KiB.
		if (!shared_generic_plan::fits(count($copies), 7)) return null;
		return new shared_generic_plan($fn->name(), $inputs, $result, $source, $literal, $next?->name(), $args, $bindings, $copies,
			array_all($fn->parameters, static fn($p): bool => $p->mode === passing_mode::value), $shapes,
			storage_only: true, fixed_result: $result === null, whole: true);
	}
}
