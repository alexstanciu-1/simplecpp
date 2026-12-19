<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Ordered integer operations on normalized words. Binder positions select optional range projections. */
final class generic_integer_body
{
	/** PROPERTIES */
	/** @var list<array{string,int,int,?int}> Each operand names an earlier step, a parameter index or an immediate. */
	public private(set) array $steps = [];
	/** @var list<int> */
	public private(set) array $ranges = [];

	/** METHODS */
	private function append(string $op, int $a, int $b = 0, ?int $range = null): int
	{
		if ($range !== null && !in_array($range, $this->ranges, true)) $this->ranges[] = $range;
		$this->steps[] = [$op, $a, $b, $range];
		return count($this->steps) - 1;
	}

	/** @param list<type_definition> $types */
	private function calculate(binary_operator $op, type_definition $execution, int $a, int $b, array $types): int
	{
		$range = $execution === type_registry::integer() ? null : array_search($execution, $types, true);
		return $this->append($op->name, $a, $b, $range);
	}

	/** @param list<type_definition> $types */
	private function operand(ast_expression $value, ast_function_declaration $fn, array $types): ?int
	{
		$type = $value->type_def();
		if ($type !== type_registry::integer() && !($type instanceof generic_parameter_type && $type->promises(Generic_Capabilities::INTEGER))) return null;
		if ($value instanceof ast_integer_expression) return $this->append('literal', $value->integer());
		if ($value instanceof ast_name_expression) {
			$i = array_search($value->local_binding(), $fn->parameters, true);
			return $i === false ? null : $this->append('input', $i);
		}
		if ($value instanceof ast_cast_expression) {
			$a = $this->operand($value->operand, $fn, $types);
			if ($a === null) return null;
			if ($value->conversion() !== value_conversion::integer_checked) return $a;
			// A non-universal constant still needs the substitution's compile-time range diagnostic.
			if ($value->operand->constant_known()) {
				$constant = $value->operand->constant();
				return $constant >= 0 && $constant <= type_registry::INTEGER_COMMON_MAX ? $a : null;
			}
			return $this->append('check', $a, range: array_search($type, $types, true));
		}
		if (!$value instanceof ast_binary_expression || !in_array($value->operator, type_registry::INTEGER_ARITHMETIC, true)) return null;
		$a = $this->operand($value->left, $fn, $types);
		$b = $this->operand($value->right, $fn, $types);
		if ($a === null || $b === null) return null;
		return $this->calculate($value->operator, $value->execution_type(), $a, $b, $types);
	}

	/** STATIC METHODS */
	/** Select a pure expression or a local parameter update immediately returned by value.
	 * @param list<type_definition> $types
	 */
	public static function select(ast_function_declaration $fn, array $types, ast_return_statement $return, ?ast_statement $write): ?self
	{
		$body = new self();
		$value = $return->value;
		if ($write === null) {
			if (!$value instanceof ast_binary_expression && !$value instanceof ast_cast_expression && !$value instanceof ast_name_expression) return null;
			$word = $body->operand($value, $fn, $types);
			if ($word === null) return null;
			$conversion = $return->conversion();
		} else {
			if (get_class($write) !== ast_assignment_statement::class || !$write->calculates_value()
				|| !in_array($write->operator, type_registry::INTEGER_ARITHMETIC, true)
				|| !$value instanceof ast_name_expression || !$value->local_binding() || !$write->writes_to($value->local_binding())
				|| $value->type_def() !== $fn->return_type_def() || $value->local_binding()->mode !== passing_mode::value) return null;
			$a = $body->operand($value, $fn, $types);
			$b = $body->operand($write->value, $fn, $types);
			if ($a === null || $b === null) return null;
			$word = $body->calculate($write->operator, $write->execution_type(), $a, $b, $types);
			$conversion = $write->write_back();
		}
		if ($conversion === value_conversion::integer_checked) {
			$body->append('check', $word, range: array_search($fn->return_type_def(), $types, true));
		}
		return $body;
	}
}

/** A prepared dense vector operation. Only element acquisition needs physical slot operations. */
enum generic_vector_op
{
	case count;
	case empty;
	case capacity;
	case has;
	case read;
	case append;
	case reserve;
	case clear;
	case resize;
	case remove;
	case replace;

	/** Identify the physical argument required by this operation. */
	public function projection(): ?generic_projection
	{
		return match ($this) {
			self::append => generic_projection::append,
			self::read => generic_projection::read,
			self::replace => generic_projection::replace,
			default => null,
		};
	}

	/** Qualify each use independently. Keep execution order separate from the private convention. */
	public static function prepare(ast_function_declaration $fn): ?shared_generic_plan
	{
		$parameters = $fn->parameters;
		$vector = ($parameters[0] ?? null)?->type_def();
		if (!$vector instanceof vector_type_definition || count($fn->generic_arguments) !== 1
			|| $vector->element_type !== array_values($fn->generic_arguments)[0]) return null;
		$inputs = [1];
		foreach ($parameters as $i => $parameter) {
			if (!$i) continue;
			if ($parameter->mode !== passing_mode::value) return null;
			$type = $parameter->type_def();
			if ($type !== $vector->element_type && $type !== type_registry::integer()) return null;
			$inputs[] = $type === $vector->element_type ? 0 : -1;
		}
		$steps = $used = [];
		$statements = $fn->body()->statements;
		foreach ($statements as $i => $statement) {
			if ($statement instanceof ast_return_statement && $i !== array_key_last($statements)) return null;
			$step = self::select($fn, $statement);
			if (!$step) return null;
			$steps[] = $step;
			if ($step->index !== null) $used[$step->index] = true;
			if ($step->fill !== null) $used[$step->fill] = true;
		}
		if (!$steps || count($used) + 1 !== count($inputs)) return null;
		$result = $fn->return_type_def() === $vector->element_type ? 0 : null;
		return new shared_generic_plan($fn->name(), $inputs, $result, null, null, null, [], [], [], false,
			null, [1 => $vector->name], $steps);
	}

	/** Resolve one prepared leaf to address operands without retaining any syntax. */
	private static function select(ast_function_declaration $fn, ast_statement $statement): ?generic_vector_use
	{
		$parameters = $fn->parameters;
		$vector = $parameters[0]->type_def();
		$index = $literal = $fill = $position = $input = null;
		if ($statement instanceof ast_call_statement) {
			$call = $statement->value;
			$receiver = $call->receiver;
			if ($parameters[0]->mode !== passing_mode::reference || $fn->return_type_def() !== type_void::instance()
				|| !$call->runtime_binding()?->is_reference(0) || isset($call->named)) return null;
			$op = match ($call->name) {
				'reserve' => self::reserve, 'clear' => self::clear, 'resize' => self::resize,
				default => null,
			};
			if ($op === null) return null;
			$arity = match ($op) {
				self::clear => 0, self::reserve => 1, self::resize => 2,
			};
			if (count($call->arguments) !== $arity) return null;
			if ($op !== self::clear) {
				if ($call->conversion(1) !== value_conversion::identity) return null;
				$index = $call->arguments[0];
			}
			if ($op === self::resize) {
				if ($call->conversion(2) !== value_conversion::identity) return null;
				$fill = $call->arguments[1];
			}
		} elseif ($statement instanceof ast_append_statement || get_class($statement) === ast_index_assignment::class) {
			if ($parameters[0]->mode !== passing_mode::reference || $statement->conversion() !== value_conversion::identity
				|| $fn->return_type_def() !== type_void::instance()) return null;
			$receiver = $statement->receiver;
			$fill = $statement->value;
			$op = $statement instanceof ast_append_statement ? self::append : self::replace;
			if ($op === self::replace) $index = $statement->index;
		} elseif ($statement instanceof ast_return_statement && $statement->value !== null
			&& $statement->conversion() === value_conversion::identity) {
			$value = $statement->value;
			if ($value instanceof ast_index_expression && $value->type_def() === $vector->element_type) {
				$receiver = $value->receiver;
				$index = $value->index;
				$op = self::read;
			} elseif ($value instanceof ast_call_expression && $value->cardinality !== null) {
				$receiver = $value->arguments[0];
				$op = $value->cardinality === collection_cardinality::count ? self::count : self::empty;
			} elseif ($value instanceof ast_call_expression && $value->receiver && $value->runtime_binding() !== null) {
				$receiver = $value->receiver;
				if ($value->name === 'capacity' && !$value->arguments) $op = self::capacity;
				elseif (in_array($value->name, ['has', 'remove'], true) && count($value->arguments) === 1) {
					$op = $value->name === 'has' ? self::has : self::remove;
					$index = $value->arguments[0];
				} else return null;
			} else return null;
			if ($parameters[0]->mode !== ($op === self::remove ? passing_mode::reference : passing_mode::readonly_reference)) return null;
		} else return null;
		if (!$receiver instanceof ast_name_expression || $receiver->local_binding() !== $parameters[0]) return null;
		if ($index !== null) {
			if ($index instanceof ast_integer_expression) $literal = $index->integer();
			elseif (!$index instanceof ast_name_expression || $index->type_def() !== type_registry::integer()
				|| !($position = array_search($index->local_binding(), $parameters, true))) return null;
		}
		if ($fill !== null && (!$fill instanceof ast_name_expression || $fill->type_def() !== $vector->element_type
			|| !($input = array_search($fill->local_binding(), $parameters, true)))) return null;
		return new generic_vector_use($op, $position, $literal, $input);
	}
}

/** Prepared statement operands refer to declaration positions, never concrete specializations. */
final class generic_vector_use
{
	public function __construct(public private(set) generic_vector_op $op, public private(set) ?int $index,
		public private(set) ?int $literal, public private(set) ?int $fill)
	{
	}
}

/** Distinct projections of the same binder may coexist in one private signature. */
enum generic_projection
{
	case storage;
	case layout;
	case range;
	case read;
	case append;
	case replace;

	public function parameter(int $slot): string
	{
		return match ($this) {
			self::replace => "r$slot",
			self::layout, self::append => "a$slot",
			default => "d$slot",
		};
	}
}

/** Binders precede composed positions in first-use order. */
final class shared_generic_plan
{
	/** PROPERTIES */
	/** @var list<int> Required descriptor positions, sorted in declaration order. */
	public private(set) array $needs = [];
	/** @var list<int> Callee descriptor positions expressed in this declaration's binders. */
	public private(set) array $forward = [];
	/** @var list<int> Descriptor positions needing integer bounds as well as storage. */
	public private(set) array $ranges = [];
	/** @var list<int> Physical element bindings, including forwarded requests. */
	public private(set) array $elements = [];
	/** @var array<string,generic_vector_op> Unique obligations for concrete qualification. */
	public private(set) array $uses = [];
	/** @var array<string,array{int,generic_projection}> Physical operations in stable declaration order. */
	private array $vector_projections = [];

	/** CONSTRUCTOR */
	/** @param list<int> $inputs @param list<int> $arguments @param list<int> $bindings @param array<int,int> $copies @param array<int,string> $shapes @param list<generic_vector_use> $operations */
	public function __construct(public private(set) string $name, public private(set) array $inputs,
		public private(set) ?int $result, public private(set) ?int $source, public private(set) ?int $literal,
		public private(set) ?string $callee, public private(set) array $arguments, public private(set) array $bindings,
		public private(set) array $copies, public private(set) bool $worker_values,
		public private(set) ?generic_integer_body $integer, public private(set) array $shapes,
		public private(set) array $operations = [])
	{
		$this->ranges = $integer?->ranges ?? [];
		foreach ($operations as $step) {
			$this->uses[$step->op->name] = $step->op;
		}
		if ($operations) {
			// Append already carries the physical layout. Request just its prefix for standalone stores.
			if (isset($this->uses['replace']) && !isset($this->uses['append'])) {
				$layout = generic_projection::layout;
				$this->vector_projections[$layout->parameter(0)] = [0, $layout];
			}
			foreach (generic_vector_op::cases() as $op) {
				if (isset($this->uses[$op->name]) && ($projection = $op->projection())) {
					$this->vector_projections[$projection->parameter(0)] = [0, $projection];
				}
			}
			if ($this->vector_projections) $this->elements = [0];
		}
		$needs = [...$copies, ...$this->ranges, ...$this->elements];
		if ($source !== null) $needs[] = $result;
		$this->needs = array_values(array_unique($needs));
		sort($this->needs);
	}

	/** METHODS */
	/** @return array<string,array{int,generic_projection}> Stable descriptor names in binder order. */
	public function projections(): array
	{
		if ($this->operations) return $this->vector_projections;
		$ordered = [];
		foreach ($this->needs as $i) {
			$kind = in_array($i, $this->ranges, true) ? generic_projection::range : generic_projection::storage;
			$ordered[$kind->parameter($i)] = [$i, $kind];
		}
		return $ordered;
	}

	/** Invalidate caller delivery even when an edited composition preserves arity. @return array */
	public function convention(): array
	{
		return [$this->inputs, $this->result, $this->shapes, $this->needs, $this->ranges, $this->elements, $this->projections(), $this->literal];
	}

	/** A demanded composed input is supplied by the corresponding actual argument. */
	private function forwarded_slot(self $callee, int $slot): int
	{
		if (isset($this->bindings[$slot])) return $this->bindings[$slot];
		$input = array_search($slot, $callee->inputs, true);
		if ($input === false) throw new \LogicException('Unbound composed descriptor');
		return $this->inputs[$this->arguments[$input]];
	}

	/** Propagate only physical demands through already admitted calls. */
	public function propagate(self $callee): bool
	{
		$this->forward = array_map(fn(int $i): int => $this->forwarded_slot($callee, $i), $callee->needs);
		$lost_worker = $this->worker_values && !$callee->worker_values;
		if ($lost_worker) $this->worker_values = false;
		$count = count($this->needs) + count($this->ranges) + count($this->elements);
		foreach ($callee->elements as $i) {
			$slot = $this->forwarded_slot($callee, $i);
			if (!in_array($slot, $this->elements, true)) $this->elements[] = $slot;
		}
		foreach ($callee->ranges as $i) {
			if (!in_array($this->bindings[$i], $this->ranges, true)) $this->ranges[] = $this->bindings[$i];
		}
		$this->needs = array_values(array_unique([...$this->needs, ...$this->forward]));
		sort($this->needs);
		return $lost_worker || count($this->needs) + count($this->ranges) + count($this->elements) !== $count;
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
	public function __construct()
	{
		$this->policy = Generic_Policy::current();
	}

	/** METHODS */
	/** Keep the specialized reference for declarations outside the measured address convention. */
	public function demand(ast_function_declaration $origin, scope $symbols, string $source, generic_call_binding $binding): ?shared_generic_plan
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
			$positions = array_map(static fn(int $i): int|string => $positions[$i] ?? $name . '#' . $i, $plan->bindings);
			$fn = $next;
		}
		do {
			$changed = false;
			foreach (array_reverse($pending) as $plan) {
				if ($plan->callee !== null && $plan->propagate($pending[$plan->callee] ?? $this->plans[$plan->callee])) $changed = true;
			}
		} while ($changed);
		$root = $pending[$origin->name()] ?? $this->plans[$origin->name()];
		if (!$binding->supplies($root)) return null;
		$this->plans += $pending;
		$this->owners += $owners;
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
					if (!isset($selected[$name])) $cost += max(1, count($plan->operations)) + count($plan->inputs) + 2 * count($plan->copies) + count($plan->integer?->steps ?? []);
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
		$next = null;
		$body = $fn->optional_body();
		if (!$body?->is_prepared()) return null;
		if ($vector = generic_vector_op::prepare($fn)) return $vector;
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
		$source = $literal = $integer = null;
		$args = $bindings = $copies = [];
		if ($write !== null || $value instanceof ast_binary_expression || $value instanceof ast_cast_expression
			|| ($value instanceof ast_name_expression && $value->type_def() !== $fn->return_type_def())) {
			$integer = generic_integer_body::select($fn, $types, $return, $write);
			if ($integer === null) return null;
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
		if (count($copies) > 64) return null;
		return new shared_generic_plan($fn->name(), $inputs, $result, $source, $literal, $next?->name(), $args, $bindings, $copies,
			array_all($fn->parameters, static fn($p): bool => $p->mode === passing_mode::value), $integer, $shapes);
	}
}
