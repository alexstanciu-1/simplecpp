<?php

declare(strict_types=1);
namespace scpp\compiler;

/** One validated return or forwarding edge. Positions refer to symbolic binders, never concrete types. */
final class shared_generic_plan
{
	/** @var list<int> Required descriptor positions, sorted in declaration order. */
	public private(set) array $needs = [];
	/** @var list<int> Callee descriptor positions expressed in this declaration's binders. */
	public private(set) array $forward = [];

	/** @param list<int> $inputs @param list<int> $arguments @param list<int> $bindings @param array<int,int> $copies */
	public function __construct(public private(set) string $name, public private(set) array $inputs,
		public private(set) ?int $result, public private(set) ?int $source, public private(set) ?int $literal,
		public private(set) ?string $callee, public private(set) array $arguments, public private(set) array $bindings,
		public private(set) array $copies, public private(set) bool $worker_values)
	{
		$needs = $copies;
		if ($source !== null) $needs[] = $result;
		$this->needs = array_values(array_unique($needs));
		sort($this->needs);
	}

	/** Propagate only physical demands through already admitted calls. */
	public function propagate(self $callee): bool
	{
		$this->forward = array_map(fn(int $i): int => $this->bindings[$i], $callee->needs);
		$lost_worker = $this->worker_values && !$callee->worker_values;
		if ($lost_worker) $this->worker_values = false;
		$count = count($this->needs);
		$this->needs = array_values(array_unique([...$this->needs, ...$this->forward]));
		sort($this->needs);
		return $lost_worker || count($this->needs) !== $count;
	}
}

/** Immutable after selection. No declaration or body references cross generation boundaries. */
final class generic_visibility
{
	/** @param array<string,shared_generic_plan> $plans @param array<string,string> $sources */
	public function __construct(public private(set) array $plans, public private(set) array $sources, public private(set) bool $force)
	{
	}
}

/** Build the closed graph of single-return algorithms for one preparation generation. */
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
	public function __construct()
	{
		$this->policy = Generic_Policy::current();
	}

	/** METHODS */
	/** Keep the specialized reference for declarations outside the measured address convention. */
	public function demand(ast_function_declaration $origin, scope $symbols, string $source): ?shared_generic_plan
	{
		$pending = [];
		$owners = [];
		$positions = array_keys(array_values($origin->generic_arguments));
		$path = [];
		$fn = $origin;
		while (true) {
			$name = $fn->name();
			if (isset($path[$name])) {
				if ($positions !== $path[$name]) return null;
				break;
			}
			if (isset($this->plans[$name])) break;
			$path[$name] = $positions;
			if ($fn->generic_summary === null) return null;
			$plan = clone $fn->generic_summary;
			$pending[$name] = $plan;
			$owners[$name] = $fn;
			if ($plan->callee === null) break;
			$next = $symbols->resolve('func:' . $plan->callee);
			if (!$next instanceof ast_function_declaration) return null;
			$positions = array_map(static fn(int $i): int => $positions[$i], $plan->bindings);
			$fn = $next;
		}
		$this->plans += $pending;
		$this->owners += $owners;
		do {
			$changed = false;
			foreach (array_reverse($pending) as $plan) {
				if ($plan->callee !== null && $plan->propagate($this->plans[$plan->callee])) $changed = true;
			}
		} while ($changed);
		if ($this->policy !== 'shared') $this->roots[$source][$origin->name()] = true;
		return $this->plans[$origin->name()];
	}

	/** Select entire small acyclic chains in stable order. Charge each definition once per caller unit.
	 * @return array<string,generic_visibility>
	 */
	public function visibility(): array
	{
		$result = [];
		foreach ($this->roots as $source => $roots) {
			ksort($roots, SORT_STRING);
			$selected = $sources = [];
			$budget = 64;
			foreach ($roots as $root => $_) {
				$chain = [];
				$cost = 0;
				for ($name = $root; $name !== null; $name = $plan->callee) {
					$plan = $this->plans[$name];
					if (isset($chain[$name]) || count($chain) >= 4 || count($plan->copies) > 2) continue 2;
					$chain[$name] = $plan;
					if (!isset($selected[$name])) $cost += 1 + count($plan->inputs) + 2 * count($plan->copies);
				}
				if ($cost > $budget) continue;
				$budget -= $cost;
				$selected += $chain;
			}
			if (!$selected) continue;
			ksort($selected, SORT_STRING);
			foreach ($selected as $name => $_) $sources[$name] = $this->owners[$name]->dependency_source_key();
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
	/** Recognize prepared identity copies, unused borrows and exact positional tail calls. */
	public static function select(ast_function_declaration $fn): ?shared_generic_plan
	{
		$next = null;
		$body = $fn->optional_body();
		if (!$body?->is_prepared() || count($body->statements) !== 1 || !$body->statements[0] instanceof ast_return_statement) return null;
		$value = $body->statements[0]->value;
		$types = array_values($fn->generic_arguments);
		$inputs = [];
		foreach ($fn->parameters as $parameter) {
			$i = array_search($parameter->type_def(), $types, true);
			if ($i === false || $parameter->mode === passing_mode::reference) return null;
			$inputs[] = $i;
		}
		$result = array_search($fn->return_type_def(), $types, true);
		if ($result === false) {
			if ($fn->return_type_def() !== type_registry::integer()) return null;
			$result = null;
		}
		$source = $literal = null;
		$args = $bindings = $copies = [];
		if ($value instanceof ast_name_expression) {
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
				$i = array_search($type, $types, true);
				if ($i === false) return null;
				$bindings[] = $i;
			}
			foreach ($value->arguments as $j => $arg) {
				if (!$arg instanceof ast_name_expression) return null;
				$i = array_search($arg->local_binding(), $fn->parameters, true);
				if ($i === false || $target->parameter_type($j) !== $types[$inputs[$i]]) return null;
				$args[] = $i;
				if ($next->parameters[$j]->mode === passing_mode::value) $copies[$j] = $inputs[$i];
			}
		} else return null;
		return new shared_generic_plan($fn->name(), $inputs, $result, $source, $literal, $next?->name(), $args, $bindings, $copies,
			array_all($fn->parameters, static fn($p): bool => $p->mode === passing_mode::value));
	}
}
