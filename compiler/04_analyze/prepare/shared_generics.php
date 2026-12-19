<?php

declare(strict_types=1);
namespace scpp\compiler;

/** A borrowed slot survives only through its consuming instruction. Owned places have lexical lifetime. */
enum generic_place_op
{
	case acquire;
	case replace;
	case deliver;
	case leave;
}

/** Symbolic addresses refer to parameters or to earlier results. No AST bindings escape the builder. */
final class generic_place_use
{
	public function __construct(public private(set) generic_place_op $op, public private(set) string $source,
		public private(set) string $target, public private(set) ?int $literal = null,
		public private(set) ?binary_operator $condition = null)
	{
	}
}

/** Build an ordered word and slot stream. A word operand names an earlier instruction. */
final class generic_operation_builder
{
	/** PROPERTIES */
	/** @var list<generic_place_use|generic_vector_use|array{string,int,int,?int}> Each operand names an earlier step, a parameter index or an immediate. */
	public private(set) array $steps = [];
	/** @var list<int> */
	public private(set) array $ranges = [];

	/** @var array<int,true> Parameter positions used by the stream. */
	public private(set) array $used = [];
	/** @var array<int,string> Binding identity to owned address in this body. */
	private array $places = [];
	/** @var array<int,int> Normalized calculation words require no address or drop. */
	private array $words = [];

	/** CONSTRUCTOR */
	public function __construct(private bool $vector = false)
	{
	}

	/** METHODS */
	/** Track each physical input and preserve its position in the ordered stream. */
	public function slot(generic_vector_use $step): int
	{
		if ($step->index !== null) $this->used[$step->index] = true;
		$this->steps[] = $step;
		return count($this->steps) - 1;
	}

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
			$id = spl_object_id($value->local_binding() ?? $value);
			if (isset($this->words[$id])) return $this->words[$id];
			$i = array_search($value->local_binding(), $fn->parameters, true);
			if ($i === false) return null;
			$this->used[$i] = true;
			$physical = $type instanceof generic_parameter_type && $this->vector;
			return $this->append($physical ? 'unpack' : 'input', $i);
		}
		if ($value instanceof ast_index_expression && $this->vector) {
			$slot = $this->access($value, $fn, $types);
			return $slot ? $this->slot($slot) : null;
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

	/** Stabilize a vector index once, including for the final store of a compound.
	 * @param list<type_definition> $types
	 */
	private function access(ast_index_expression|ast_index_assignment $site, ast_function_declaration $fn, array $types): ?generic_vector_use
	{
		if (!$site->receiver instanceof ast_name_expression || $site->receiver->local_binding() !== $fn->parameters[0]) return null;
		$index = $this->operand($site->index, $fn, $types);
		return $index === null ? null : new generic_vector_use(generic_vector_op::read, null, null, $index);
	}

	/** Consume prepared conversions only. Non-universal constants still require concrete diagnostics.
	 * @param list<type_definition> $types
	 */
	public function statement(ast_statement $site, ast_function_declaration $fn, array $types): bool
	{
		$return = $site instanceof ast_return_statement;
		$compound = $site instanceof ast_index_compound;
		$append = $site instanceof ast_append_statement;
		$target = null;
		if ($return) {
			if (!$site->value || !in_array($fn->return_type_def(), [$types[0], type_registry::integer()], true)) return false;
		} else {
			if ($fn->parameters[0]->mode !== passing_mode::reference) return false;
			if ($append) {
				if (!$site->receiver instanceof ast_name_expression || $site->receiver->local_binding() !== $fn->parameters[0]) return false;
			} else {
				if (!$compound && $site::class !== ast_index_assignment::class) return false;
				$target = $this->access($compound ? $site->target : $site, $fn, $types);
				if (!$target) return false;
			}
		}
		if ($compound) {
			if (!in_array($site->operator, type_registry::INTEGER_ARITHMETIC, true)) return false;
			$old = $this->slot($target);
		}
		$value = $this->operand($site->value, $fn, $types);
		if ($value === null) return false;
		if ($compound) $value = $this->calculate($site->operator, $site->execution_type(), $old, $value, $types);
		$conversion = $compound ? $site->write_back() : $site->conversion();
		if ($conversion === value_conversion::integer_checked) {
			if (!$compound && $site->value->constant_known()) {
				$constant = $site->value->constant();
				if ($constant < 0 || $constant > type_registry::INTEGER_COMMON_MAX) return false;
			}
			$value = $this->append('check', $value, range: 0);
		} elseif (!in_array($conversion, [value_conversion::identity, value_conversion::integer_widen], true)) return false;
		if ($return) $this->append('result', $value);
		else $this->slot(new generic_vector_use($append ? generic_vector_op::append : generic_vector_op::replace,
			null, null, $target?->word_index, $value));
		return true;
	}

	/** Resolve a stable address, or check a slot immediately before its sole consumer. */
	public function source(ast_expression $value, ast_function_declaration $fn): ?string
	{
		if ($value instanceof ast_name_expression && ($local = $value->local_binding())) {
			if (isset($this->places[spl_object_id($local)])) return $this->places[spl_object_id($local)];
			$i = array_search($local, $fn->parameters, true);
			if ($i === false) return null;
			$this->used[$i] = true;
			return "p$i";
		}
		if (!$this->vector || !$value instanceof ast_index_expression || !$value->receiver instanceof ast_name_expression
			|| !$value->receiver->refers_to($fn->parameters[0])) return null;
		$index = $value->index;
		$literal = $index instanceof ast_integer_expression ? $index->integer() : null;
		$input = null;
		if ($literal === null && (!$index instanceof ast_name_expression || $index->type_def() !== type_registry::integer()
			|| !($input = array_search($index->local_binding(), $fn->parameters, true)))) return null;
		$name = 'slot' . count($this->steps);
		$this->slot(new generic_vector_use(generic_vector_op::slot, $input, $literal, address: $name));
		return $name;
	}

	/** Local construction, assignment and delivery use the prepared binding, never its spelling.
	 * @param list<generic_parameter_type> $types
	 */
	public function local(ast_statement $site, ast_function_declaration $fn, array $types): bool
	{
		$declare = $site::class === ast_local_declaration::class;
		$return = $site instanceof ast_return_statement;
		if ($declare) {
			if ($site->type_def() !== $types[0]) return false;
			$value = $site->initializer;
			$conversion = $site->initialization();
		} elseif ($return && $site->value && $fn->return_type_def() === $types[0]) {
			$value = $site->value;
			$conversion = $site->conversion();
		} elseif ($site::class === ast_assignment_statement::class && !$site->operator
			&& isset($this->places[spl_object_id($site->local_def())])) {
			$value = $site->value;
			$conversion = $site->conversion();
		} else return false;
		if ($types[0]->promises(Generic_Capabilities::INTEGER)) {
			if (!$declare || ($word = $this->operand($value, $fn, $types)) === null) return false;
			if ($conversion === value_conversion::integer_checked) {
				if ($value->constant_known() && ($value->constant() < 0 || $value->constant() > type_registry::INTEGER_COMMON_MAX)) return false;
				$word = $this->append('check', $word, range: 0);
			} elseif ($conversion !== value_conversion::identity) return false;
			$this->words[spl_object_id($site)] = $word;
			return true;
		}
		if ($conversion !== value_conversion::identity || $value->type_def() !== $types[0]) return false;
		$source = $this->source($value, $fn);
		if ($source === null) return false;
		if ($declare) {
			$name = $this->places[spl_object_id($site)] = 'local' . count($this->steps);
			$this->steps[] = new generic_place_use(generic_place_op::acquire, $source, $name);
		} elseif ($return) {
			// Only the immediately preceding acquisition can use fresh output. Finalize demands after this fold.
			$last = end($this->steps);
			if ($last instanceof generic_place_use && $last->op === generic_place_op::acquire && $last->target === $source)
				$this->steps[array_key_last($this->steps)] = new generic_place_use(generic_place_op::deliver, $last->source, 'out');
			else $this->steps[] = new generic_place_use(generic_place_op::deliver, $source, 'out');
		} else $this->steps[] = new generic_place_use(generic_place_op::replace, $source, $this->places[spl_object_id($site->local_def())]);
		return true;
	}

	/** Admit a single guarded void exit. General branching remains in ordinary specialized lowering. */
	public function leave(ast_if_statement $site, ast_function_declaration $fn): bool
	{
		$arm = $site->arms[0];
		$test = $arm->condition;
		$body = $arm->body->statements;
		if (!$this->places || count($site->arms) !== 1 || count($body) !== 1 || !$body[0] instanceof ast_return_statement
			|| $body[0]->value !== null || !$test instanceof ast_binary_expression || !$test->right instanceof ast_integer_expression
			|| !$test->operator->ordering() || $test->operator === binary_operator::compare) return false;
		$count = $test->left;
		if (!$count instanceof ast_call_expression || $count->cardinality !== collection_cardinality::count
			|| !$count->arguments[0] instanceof ast_name_expression || !$count->arguments[0]->refers_to($fn->parameters[0])) return false;
		$this->steps[] = new generic_place_use(generic_place_op::leave, 'p0', '', $test->right->integer(), $test->operator);
		return true;
	}

	/** STATIC METHODS */
	/** Share one-binder value locals without changing the existing forwarding convention. */
	public static function locals(ast_function_declaration $fn): ?shared_generic_plan
	{
		$types = array_values($fn->generic_arguments);
		if (count($types) !== 1 || $fn->return_type_def() !== $types[0]) return null;
		foreach ($fn->parameters as $p) if ($p->type_def() !== $types[0] || $p->mode === passing_mode::reference) return null;
		$stream = new self();
		$body = $fn->body()->statements;
		foreach ($body as $i => $site) {
			if ($site instanceof ast_return_statement && $i !== array_key_last($body)) return null;
			if (!$stream->local($site, $fn, $types)
				&& !($site instanceof ast_return_statement && $types[0]->promises(Generic_Capabilities::INTEGER)
					&& $stream->statement($site, $fn, $types))) return null;
		}
		if (!$body || !end($body) instanceof ast_return_statement) return null;
		return new shared_generic_plan($fn->name(), array_fill(0, count($fn->parameters), 0), 0, null, null, null, [], [], [],
			array_all($fn->parameters, static fn($p): bool => $p->mode === passing_mode::value), $stream, [], linear: true);
	}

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
			$word = $body->append('check', $word, range: array_search($fn->return_type_def(), $types, true));
		}
		$body->append('result', $word);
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
	case slot;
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
		$stream = new generic_operation_builder(true);
		$types = array_values($fn->generic_arguments);
		$statements = $fn->body()->statements;
		foreach ($statements as $i => $statement) {
			if ($statement instanceof ast_return_statement && $i !== array_key_last($statements)) return null;
			if ($statement instanceof ast_if_statement) {
				if (!$stream->leave($statement, $fn)) return null;
				continue;
			}
			$step = self::select($fn, $statement, $stream);
			if ($step) $stream->slot($step);
			elseif (!$stream->local($statement, $fn, $types)
				&& (!$types[0]->promises(Generic_Capabilities::INTEGER) || !$stream->statement($statement, $fn, $types))) return null;
		}
		if (!$statements || count($stream->used) + 1 !== count($inputs)) return null;
		$result = $fn->return_type_def() === $vector->element_type ? 0 : null;
		return new shared_generic_plan($fn->name(), $inputs, $result, null, null, null, [], [], [], false,
			$stream, [1 => $vector->name], linear: true);
	}

	/** Resolve one prepared leaf to address operands without retaining any syntax. */
	private static function select(ast_function_declaration $fn, ast_statement $statement, generic_operation_builder $stream): ?generic_vector_use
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
		$address = null;
		if ($fill !== null) {
			if ($fill->type_def() !== $vector->element_type) return null;
			$address = $stream->source($fill, $fn);
			if ($address === null) return null;
		}
		return new generic_vector_use($op, $position, $literal, address: $address);
	}
}

/** Prepared statement operands refer to declaration positions, never concrete specializations. */
final class generic_vector_use
{
	public function __construct(public private(set) generic_vector_op $op, public private(set) ?int $index,
		public private(set) ?int $literal,
		public private(set) ?int $word_index = null, public private(set) ?int $word_fill = null, public private(set) ?string $address = null)
	{
	}
}

/** Distinct projections of the same binder may coexist in one private signature. */
enum generic_projection
{
	case element;
	case table;
	case storage;
	case layout;
	case range;
	case read;
	case append;
	case replace;

	/** Keep range, widening and assignment independent even for the same binder. */
	public function parameter(int $slot): string
	{
		return match ($this) {
			self::replace => "r$slot",
			self::read => "q$slot",
			self::layout, self::append => "a$slot",
			default => "d$slot",
		};
	}
}

/** Binders precede composed positions in first-use order. */
final class shared_generic_plan
{
	/** CONSTANTS */
	/** One fixed slot covers the current normalized word, string and qualified collection transports. */
	public const int SLOT_BYTES = 24;
	public const int FRAME_BYTES = 2048;

	/** PROPERTIES */
	public private(set) int $locals = 0;
	public private(set) bool $vector = false;
	/** @var list<int> Required descriptor positions, sorted in declaration order. */
	public private(set) array $needs = [];
	/** @var list<int> Callee descriptor positions expressed in this declaration's binders. */
	public private(set) array $forward = [];
	/** @var list<int> Descriptor positions needing integer bounds as well as storage. */
	public private(set) array $ranges = [];
	/** @var array<string,generic_vector_op> Unique obligations for concrete qualification. */
	public private(set) array $uses = [];

	/** @var list<generic_place_use|generic_vector_use|array{string,int,int,?int}> */
	public private(set) array $operations;

	/** CONSTRUCTOR */
	/** @param list<int> $inputs @param list<int> $arguments @param list<int> $bindings @param array<int,int> $copies @param array<int,string> $shapes @param list<generic_call_edge> $edges */
	public function __construct(public private(set) string $name, public private(set) array $inputs,
		public private(set) ?int $result, public private(set) ?int $source, public private(set) ?int $literal,
		public private(set) ?string $callee, public private(set) array $arguments, public private(set) array $bindings,
		public private(set) array $copies, public private(set) bool $worker_values,
		?generic_operation_builder $stream, public private(set) array $shapes,
		public private(set) bool $linear = false, public private(set) bool $ordinary = false,
		public private(set) array $edges = [], public private(set) int $cost = 0, public private(set) bool $storage_only = false,
		public private(set) ?string $collection = null,
		public private(set) bool $fixed_result = false, bool $removal = false, bool $replacement = false, public private(set) bool $key_snapshot = false,
		public private(set) bool $table_only = false)
	{
		$this->vector = $linear && $shapes !== [];
		$this->ranges = $stream?->ranges ?? [];
		$this->operations = $stream?->steps ?? [];
		if ($replacement) $this->uses['replace'] = generic_vector_op::replace;
		if ($removal) $this->uses['remove'] = generic_vector_op::remove;
		$needs = $ordinary && $collection !== 'header' ? [$result] : [...$copies, ...$this->ranges];
		if ($linear) {
			foreach ($this->operations as $step) {
				if ($step instanceof generic_vector_use) $this->uses[$step->op->name] = $step->op;
				elseif ($step instanceof generic_place_use) {
					if ($step->op === generic_place_op::acquire) ++$this->locals;
					if ($step->op === generic_place_op::replace) $this->uses['replace'] = generic_vector_op::replace;
					if ($step->op === generic_place_op::deliver) {
						if ($this->vector) $this->uses['read'] = generic_vector_op::read;
						else $needs[] = 0;
					}
				} elseif ($step[0] === 'unpack') $this->uses['read'] = generic_vector_op::read;
			}
			if ($this->vector && ($this->slot_layout() || isset($this->uses['read']) || isset($this->uses['append']) || $this->locals))
				$needs[] = 0;
		}
		if ($source !== null) $needs[] = $result;
		$this->needs = array_values(array_unique($needs));
		sort($this->needs);
	}

	/** METHODS */
	/** @return array<string,array{int,generic_projection}> Stable descriptor names in binder order. */
	public function projections(): array
	{
		if ($this->collection === 'header') return [];
		if ($this->collection === 'hash') {
			$projections = $this->table_only ? [] : ['d0' => [0, generic_projection::element]];
			if ($this->key_snapshot) $projections['d1'] = [1, generic_projection::storage];
			return $projections + ['table' => [1, generic_projection::table]];
		}
		if ($this->ordinary) return ['d0' => [$this->result, generic_projection::element]];
		$ordered = [];
		foreach ($this->vector ? $this->ranges : $this->needs as $i) {
			$kind = in_array($i, $this->ranges, true) ? generic_projection::range : generic_projection::storage;
			$ordered[$kind->parameter($i)] = [$i, $kind];
		}
		if ($this->vector && $this->locals) $ordered['a0'] = [0, generic_projection::append];
		elseif ($this->vector && $this->slot_layout() === 'a0' && !isset($this->uses['append']))
			$ordered['a0'] = [0, generic_projection::layout];
		foreach (generic_vector_op::cases() as $op) {
			if (isset($this->uses[$op->name]) && ($kind = $op->projection())) $ordered[$kind->parameter(0)] = [0, $kind];
		}
		return $ordered;
	}

	/** Select an existing physical prefix when its lifetime operation differs. */
	public function slot_layout(): ?string
	{
		if (!isset($this->uses['slot']) && !isset($this->uses['replace'])) return null;
		if (!$this->vector) return 'd0';
		return $this->locals || isset($this->uses['append']) || !isset($this->uses['read']) ? 'a0' : 'q0';
	}

	/** Invalidate caller delivery even when an edited composition preserves arity. @return array */
	public function convention(): array
	{
		return [$this->inputs, $this->result, $this->shapes, $this->needs, $this->ranges, $this->projections(), $this->literal, $this->collection, $this->fixed_result];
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
		if ($this->ordinary && $callee->collection) {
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
		$count = count($this->needs) + count($this->ranges);
		foreach ($callee->ranges as $i) {
			if (!in_array($this->bindings[$i], $this->ranges, true)) $this->ranges[] = $this->bindings[$i];
		}
		$this->needs = array_values(array_unique([...$this->needs, ...$this->forward]));
		sort($this->needs);
		return $lost_worker || count($this->needs) + count($this->ranges) !== $count;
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
		return isset($this->plans[$plan->name]) && ($this->force || ($plan->ordinary && $plan->edges && $plan->cost <= 8));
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
	public function __construct()
	{
		$this->policy = str_replace('unified-', '', Generic_Policy::current());
	}

	/** METHODS */
	/** Keep the specialized reference for declarations outside the measured address convention. */
	public function demand(ast_function_declaration $origin, scope $symbols, string $source, generic_call_binding $binding): ?shared_generic_plan
	{
		$pending = $owners = $active = [];
		$queue = [[$origin, array_keys(array_values($origin->generic_arguments)), null]];
		while ($queue) {
			[$fn, $mapping, $parent] = array_pop($queue);
			if (!$fn instanceof ast_function_declaration || !($summary = $fn->generic_summary)) return null;
			$name = $fn->name();
			if ($parent?->ordinary && !$summary->ordinary) return null;
			if ($parent && $summary->linear && ($summary->vector ? $summary->projections() : $summary->uses)) return null;
			// A second independent use may substitute different arguments. Only a back edge must close.
			if ($mapping === null) {
				unset($active[$name]);
				continue;
			}
			if (isset($active[$name]) && $mapping !== $active[$name]) return null;
			if (isset($pending[$name]) || isset($this->plans[$name])) continue;
			if (!shared_generic_plan::fits($summary->locals)) return null;
			$active[$name] = $mapping;
			$queue[] = [$fn, null, null];
			$pending[$name] = clone $summary;
			$owners[$name] = $fn;
			if ($summary->callee !== null) {
				$next = array_map(static fn(int $i): int|string => $mapping[$i] ?? $name . '#' . $i, $summary->bindings);
				$queue[] = [$symbols->resolve('func:' . $summary->callee), $next, $summary];
			}
			foreach ($summary->edges as $edge) {
				$target = $symbols->resolve('func:' . $edge->target);
				$child = $target?->generic_summary;
				if (!$child?->ordinary || $edge->collection !== ($child->collection !== null)) return null;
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
					if ($edge->collection && $child->collection !== 'header') {
						if ($child->collection === 'vector' && $edge->arguments !== [$plan->result]) return null;
						if ($plan->collection !== $child->collection && !($plan->collection === 'header' && $child->collection === 'vector')) return null;
					}
					if ($plan->inherit_contract($child)) $changed = true;
				}
				if ($plan->callee === null) continue;
				$target = $pending[$plan->callee] ?? $this->plans[$plan->callee];
				// Old composed forwards supply only the common copy/drop prefix.
				if ($target->ordinary && (!$target->storage_only || $target->collection)) return null;
				if ($plan->propagate($target)) $changed = true;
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
			// A large alphabetically early stream should not displace many small direct callers.
			uksort($roots, fn(string $a, string $b): int => (count($this->plans[$a]->operations)
				<=> count($this->plans[$b]->operations)) ?: strcmp($a, $b));
			$selected = $sources = [];
			$budget = 64;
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
					if (!isset($selected[$name])) $cost += max(1, $plan->cost, count($plan->operations)) + count($plan->inputs) + 2 * count($plan->copies);
				}
				if ($cost > $budget) continue;
				$budget -= $cost;
				$selected += $chain;
			}
			if (!$selected) continue;
			ksort($selected, SORT_STRING);
			// Streams are fully described by the compared plan. Only lexical bodies read their owner again.
			foreach ($selected as $name => $plan) if ($plan->ordinary) $sources[$name] = $this->owners[$name]->dependency_source_key();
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
		if (($body->statements[0] ?? null) instanceof ast_local_declaration) return generic_operation_builder::locals($fn);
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
		$source = $literal = $stream = null;
		$args = $bindings = $copies = [];
		if ($write !== null || $value instanceof ast_binary_expression || $value instanceof ast_cast_expression
			|| ($value instanceof ast_name_expression && $value->type_def() !== $fn->return_type_def())) {
			$stream = generic_operation_builder::select($fn, $types, $return, $write);
			if ($stream === null) return null;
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
			array_all($fn->parameters, static fn($p): bool => $p->mode === passing_mode::value), $stream, $shapes);
	}
}
