<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Physical slot dimensions are independent of normalized call words and live assignment. */
class lowered_slot_layout
{
	/** CONSTANTS */
	public const int TEXT_STRIDE = 24;
	public const int TEXT_ALIGNMENT = 8;

	/** CONSTRUCTOR */
	public function __construct(public private(set) int $stride, public private(set) int $alignment,
		public private(set) bool $copy_bytes = false)
	{
	}

	/** STATIC METHODS */
	protected static function width(string $word): int
	{
		return intdiv((int)substr($word, 1), 8);
	}

	protected static function physical_copy(int $bytes): string
	{
		return $bytes === 8 ? 'word' : "copy_$bytes";
	}

	/** Project the closed storage of the slot, independently of the calculation word. */
	public static function key(type_definition $type, generic_projection $use): ?string
	{
		if (vector_storage_kind::word_slot($type)) {
			$word = Scalar_Function_Lowering::vector_word($type) ?? Lowered_Declarations::integer_layout_kind($type);
			if ($word === null) throw new \LogicException('Unqualified physical vector word');
			$bytes = self::width($word);
			if ($use === generic_projection::layout) return "layout_{$bytes}_$bytes";
			return $use === generic_projection::read && $bytes < 8 ? "read_$word" : self::physical_copy($bytes);
		}
		if ($use === generic_projection::layout) {
			if ($type === type_string::instance()) return 'layout_' . self::TEXT_STRIDE . '_' . self::TEXT_ALIGNMENT;
			$layout = generic_collection_layout::of($type);
			return $layout ? 'layout_' . $layout->stride() . '_8' : null;
		}
		return generic_call_binding::storage_provider($type);
	}
}

/** A physical read widens one narrow slot into an independent result word. */
final class lowered_word_read extends lowered_slot_layout
{
	public function __construct(public private(set) int $bits /** uint8 */, public private(set) bool $signed)
	{
		$bytes = intdiv($bits, 8);
		parent::__construct($bytes, $bytes);
	}
}

/** Demand-only live-slot projection. Null selects an overlap-safe byte store. */
final class lowered_replacement
{
	public function __construct(public private(set) string $storage)
	{
	}

	public static function key(type_definition $type): ?string
	{
		if (vector_storage_kind::plain_slot($type)) return null;
		$kind = generic_call_binding::storage_provider($type) ?? Scalar_Function_Lowering::sequence_slot_kind($type);
		if ($kind === null) throw new \LogicException('Unqualified replacement slot');
		if (lowered_layout::carrier_layout_name($kind)) return null;
		return 'replace_' . $kind;
	}
}

/** One ordered operation on a borrowed vector. Address operands name private parameters. */
final class lowered_vector_operation
{
	public function __construct(public private(set) generic_vector_op $op, public private(set) ?string $index,
		public private(set) ?int $literal, public private(set) ?string $fill, public private(set) ?string $descriptor,
		public private(set) bool $empty_append, public private(set) ?int $word_index, public private(set) ?int $word_fill)
	{
	}

	/** The prepared stream already records evaluation order. Only adjacent clear proves an empty append.
	 * @return list<generic_place_use|lowered_vector_operation|array{string,int,int,?int}>
	 */
	public static function lower(shared_generic_plan $plan): array
	{
		if (!$plan->vector) return $plan->operations;
		$operations = [];
		$cleared = false;
		foreach ($plan->operations as $use) {
			$operations[] = $use instanceof generic_vector_use ? new self($use->op,
				$use->index === null ? null : "p$use->index", $use->literal, $use->address,
				$use->op->projection()?->parameter(0), $use->op === generic_vector_op::append && $cleared,
				$use->word_index, $use->word_fill) : $use;
			$cleared = $use instanceof generic_vector_use && $use->op === generic_vector_op::clear;
		}
		return $operations;
	}
}

/** Unit-owned contracts are indexed by identity before any function body is lowered. */
final class structured_unit
{
	/** PROPERTIES */
	/** @var array<string,structured_function_symbol|structured_record_symbol|lowered_global> */
	public array $symbols = [];
	/** @var array<string,shared_generic_plan> Source-owned generic algorithms. */
	public array $algorithms = [];
	/** @var array<string,list<generic_place_use|lowered_vector_operation|array{string,int,int,?int}>> Owned or optimizer-visible statement streams. */
	public array $operations = [];
	/** @var array<string,generic_collection_layout|lowered_slot_layout|lowered_replacement|true> Interned physical projections used by this source. */
	public array $descriptors = [];
	/** @var array<string,array{array,int}> Ordered projections and input arity of direct calls. */
	public private(set) array $shared_imports = [];

	/** CONSTRUCTOR */
	public function __construct(public private(set) ?generic_visibility $visibility = null)
	{
	}

	/** METHODS */
	/** Intern physical arguments before their parents in every consuming unit. */
	private function descriptor(string $kind): void
	{
		if (isset($this->descriptors[$kind])) return;
		if (str_starts_with($kind, 'policy_')) {
			$this->descriptors[$kind] = new table_provider(substr($kind, 7));
			return;
		}
		if (str_starts_with($kind, 'element_')) {
			$layout = new lowered_element_layout(substr($kind, 8));
			if (!$layout->aggregate && !$layout->owner && !isset(type_registry::NATIVE_STORAGE[$layout->copy])) $this->descriptor($layout->copy);
			$this->descriptors[$kind] = $layout;
			return;
		}
		if (str_starts_with($kind, 'layout_') || str_starts_with($kind, 'copy_')) {
			$parts = explode('_', $kind);
			$this->descriptors[$kind] = new lowered_slot_layout((int)$parts[1], (int)($parts[2] ?? $parts[1]), $parts[0] === 'copy');
			return;
		}
		if (str_starts_with($kind, 'replace_')) {
			$this->descriptors[$kind] = new lowered_replacement(substr($kind, 8));
			return;
		}
		$layout = generic_collection_layout::tryFrom($kind);
		if (!$layout && $kind !== 'string' && $kind !== 'word') $this->descriptor('word');
		foreach ($layout?->children() ?? [] as $child) $this->descriptor($child);
		$this->descriptors[$kind] = $layout ?? (str_starts_with($kind, 'read_')
			? new lowered_word_read((int)substr($kind, 6), $kind[5] === 'i') : true);
	}

	/** Include nested worker and closure calls in the consuming source. */
	public function collect_shared(scalar_function $body): void
	{
		foreach ($body->shared_calls as $call) {
			foreach ($call->descriptors as $kind) if ($kind !== null) $this->descriptor($kind);
			$this->shared_imports[$call->shared->name] = [$call->shared->projections(), count($call->inputs)];
		}
		foreach ($body->closures as $closure) $this->collect_shared($closure);
	}
}

/** Layouts required to publish this concrete record, nested definitions first. */
final readonly class structured_record_symbol
{
	/** @param array<string,lowered_layout> $layouts */
	public function __construct(public lowered_layout $layout, public array $layouts)
	{
	}

	public function dump(): string
	{
		return "record {$this->layout->name} { " . implode(', ', array_keys($this->layout->fields)) . " }\n";
	}
}

/** The symbol's immutable contract is also the contract referenced by direct calls. */
final class structured_function_symbol
{
	public scalar_function $body;

	public function __construct(public readonly scalar_signature $contract, public readonly bool $abstract = false)
	{
	}
}

/** Count up by one while the current index is less than the current bound, all in signed i64. */
final class structured_for
{
	/** @var list<object> */
	public array $body = [];
	public bool $needs_update_label = false;

	public function __construct(public readonly lowered_label $update, public readonly scalar_place $index,
		public readonly int|scalar_place $initial, public readonly int|scalar_place $limit)
	{
	}
}

/** Evaluate the right region only on the edge selected by the left predicate. */
final readonly class structured_logical
{
	/** @param object[] $left @param object[] $right */
	public function __construct(public bool $and, public array $left, public array $right,
		public lowered_label $rhs, public lowered_label $yes, public lowered_label $no)
	{
	}
}

/** Conditional execution of an owned body after the two operands have been evaluated. */
final readonly class structured_if
{
	/** @param object[] $body */
	public function __construct(public lowered_branch|structured_logical $test, public array $body)
	{
	}
}

/** Continue the selected loop and leave lexical regions in innermost-first order. */
final readonly class structured_continue
{
	/** @param lowered_region[] $leaves */
	public function __construct(public lowered_label $update, public bool $nearest, public array $leaves)
	{
	}
}

/** Ordered parts of a control construct whose effects require explicit branches. */
final readonly class structured_region
{
	/** @param object[] $steps */
	public function __construct(public string $role, public array $steps)
	{
	}
}

/** Build typed loop nodes directly from settled clauses and the prepared transfer target. */
trait Structured_Lowering
{
	/** @var array<int,structured_for> */
	private array $active_loops = [];
	/** @var list<lowered_region> */
	private array $regions = [];

	private function header_value(ast_expression $e): int|scalar_place
	{
		if ($e->type_def() !== type_int64::instance()) Scalar_Lowering::unsupported($e);
		if ($e instanceof ast_integer_expression) return $e->integer();
		if ($e::class === ast_name_expression::class) return $this->reference($e);
		Scalar_Lowering::unsupported($e);
	}

	/** The bounded prototype admits a declared induction slot, strict upper bound and unit increment. */
	private function counted_loop(ast_for_statement $s): bool
	{
		if (count($s->initializers) !== 1 || count($s->conditions) !== 1 || count($s->updates) !== 1) return false;
		[$init] = $s->initializers;
		[$test] = $s->conditions;
		[$advance] = $s->updates;
		if ($init::class !== ast_local_declaration::class || $init->type_def() !== type_int64::instance()
			|| $init->initialization() !== value_conversion::identity || !$test instanceof ast_binary_expression
			|| $test->operator !== binary_operator::less || !$test->left instanceof ast_name_expression || $test->left->local_binding() !== $init
			|| $advance::class !== ast_update_statement::class || $advance->operator !== update_operator::increment
			|| $advance->local_def() !== $init || !$this->simple_header($init->initializer) || !$this->simple_header($test->right)) return false;
		$this->begin_flow();
		$this->function->structured_control = true;
		$initial = $this->header_value($init->initializer);
		$aliases = $this->aliases;
		unset($this->aliases[$init->declaration_key()]);
		$index = $this->locals[spl_object_id($init)] = $this->function->place();
		$loop = new structured_for($this->label('advance'), $index, $initial, $this->header_value($test->right));
		$id = spl_object_id($s);
		$this->active_loops[$id] = $loop;
		$this->continues[$id] = $loop->update;
		$loop->body = $this->structured_body($s->body);
		$this->function->instructions[] = $loop;
		if (isset($this->breaks[$id])) $this->function->instructions[] = $this->breaks[$id];
		unset($this->breaks[$id], $this->active_loops[$id], $this->continues[$id]);
		$this->aliases = $aliases;
		return true;
	}

	private function simple_header(ast_expression $e): bool
	{
		return $e->type_def() === type_int64::instance() && ($e instanceof ast_integer_expression || ($e::class === ast_name_expression::class && ($e->local_binding() !== null || $e->declaration() instanceof ast_global_declaration)));
	}

	/** Preserve an ordered control region through emission, including tests with effects. */
	private function part(string $role, \Closure $lower): void
	{
		$this->function->structured_control = true;
		$parent = $this->function->instructions;
		$this->function->instructions = [];
		$lower();
		$part = new structured_region($role, $this->function->instructions);
		$this->function->instructions = $parent;
		$this->function->instructions[] = $part;
	}

	/** Capture a lexical body independently of its parent's instruction buffer. @return object[] */
	private function structured_body(ast_block $block): array
	{
		$parent = $this->function->instructions;
		$this->function->instructions = [];
		$this->scoped(fn() => $this->block_statements($block));
		$body = $this->function->instructions;
		$this->function->instructions = $parent;
		return $body;
	}

	/** Build the existing checked control edges within each operand, retaining lazy grouping for emission. @return object[] */
	private function predicate_steps(ast_expression $e, lowered_label $yes, lowered_label $no): array
	{
		if ($e instanceof ast_binary_expression && in_array($e->operator, [binary_operator::logical_and, binary_operator::logical_or], true)) {
			$and = $e->operator === binary_operator::logical_and;
			$rhs = $this->label('rhs');
			return [new structured_logical($and, $this->predicate_steps($e->left, $and ? $rhs : $yes, $and ? $no : $rhs),
				$this->predicate_steps($e->right, $yes, $no), $rhs, $yes, $no)];
		}
		$parent = $this->function->instructions;
		$this->function->instructions = [];
		$this->condition($e, $yes, $no);
		$steps = $this->function->instructions;
		$this->function->instructions = $parent;
		return $steps;
	}

	/** Preserve a one-arm conditional when the comparison or lazy predicate has an explicit spelling. */
	private function structured_if(ast_if_statement $s): bool
	{
		$arm = $s->arms[0];
		$e = $arm->condition;
		if (count($s->arms) !== 1 || !$e instanceof ast_binary_expression) return false;
		if (in_array($e->operator, [binary_operator::logical_and, binary_operator::logical_or], true)) {
			$this->begin_flow();
			$this->function->structured_control = true;
			[$test] = $this->predicate_steps($e, $this->label('then'), $this->label('join'));
			$body = $this->structured_body($arm->body);
			$this->function->instructions[] = new structured_if($test, $body);
			return true;
		}
		if (($op = self::predicate($e->operator)) === null
			|| $e->left->type_def() !== type_int64::instance() || $e->right->type_def() !== type_int64::instance()) return false;
		$this->begin_flow();
		$this->function->structured_control = true;
		$branch = new lowered_branch($op, $this->value($e->left), $this->value($e->right), $this->label('then'), $this->label('join'));
		$body = $this->structured_body($arm->body);
		$this->function->instructions[] = new structured_if($branch, $body);
		return true;
	}

	/** Resolve the target and publish exactly which lexical regions the transfer leaves. */
	private function structured_transfer(ast_continue_statement $s): void
	{
		$id = spl_object_id($s->target);
		$loop = $this->active_loops[$id] ?? Scalar_Lowering::unsupported($s);
		if ($this->finalizers && $loop->update->depth < end($this->finalizers)->entry->depth) {
			$loop->needs_update_label = true;
			$this->route_transfer($loop->update);
			return;
		}
		$nearest = $id === array_key_last($this->continues);
		if (!$nearest) $loop->needs_update_label = true;
		$leaves = array_reverse(array_slice($this->regions, $loop->update->depth));
		$this->function->instructions[] = new structured_continue($loop->update, $nearest, $leaves);
	}
}
