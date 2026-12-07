<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/control_ir.php';

/** Scalar instructions produce i64 values. Direct calls can also borrow i64 places. */
enum scalar_opcode: string
{
	case pack = 'pack.i64';
	case pack_copy = 'copy.pack.i64';
	case pack_size = 'count.pack.i64';
	case pack_at = 'at.pack.i64';
	case pack_set = 'set.pack.i64';
	case add = 'add.i64';
	case subtract = 'sub.i64';
	case multiply = 'mul.i64';
	case call = 'call.i64';
	case argument_count = 'argument_count.i64';

	public function may_throw(): bool
	{
		return match ($this) {
			self::call, self::argument_count, self::pack, self::pack_copy, self::pack_at, self::pack_set => true,
			self::pack_size, self::add, self::subtract, self::multiply => false,
		};
	}
}

/** Register names denote earlier i64 definitions. PHP integers denote immediate i64 values. */
final readonly class scalar_instruction implements lowered_operation
{
	/** PROPERTIES */
	public scalar_opcode $op;
	public string $result;
	/** @var list<int|string|scalar_place> */
	public array $arguments;
	public ?scalar_signature $callee;

	/** CONSTRUCTOR */
	/** @param list<int|string|scalar_place> $arguments */
	public function __construct(scalar_opcode $op, string $result, array $arguments, ?scalar_signature $callee)
	{
		$this->op = $op;
		$this->result = $result;
		$this->arguments = $arguments;
		$this->callee = $callee;
	}

	/** METHODS */
	public function may_throw(): bool
	{
		return $this->op->may_throw();
	}
}

/** Local or borrowed i64 storage. Only loads produce values that can be used as arithmetic operands. */
final readonly class scalar_place
{
	public string $name;

	public function __construct(string $name, public string $type = 'i64', public bool $global = false)
	{
		$this->name = $name;
	}
}

/** Snapshot a place at this point in the instruction stream. */
final readonly class scalar_load implements lowered_operation
{
	public string $result;
	public scalar_place $place;

	public function __construct(string $result, scalar_place $place)
	{
		$this->result = $result;
		$this->place = $place;
	}

	public function may_throw(): bool
	{
		return false;
	}
}

/** Publish a previously evaluated value to the selected place. */
final readonly class scalar_store implements lowered_operation
{
	public scalar_place $place;
	public int|string $value;

	public function __construct(scalar_place $place, int|string $value)
	{
		$this->place = $place;
		$this->value = $value;
	}

	public function may_throw(): bool
	{
		return false;
	}
}

/** The entry boundary returns a native int. Ordinary scalar functions return i64. */
enum scalar_return: string
{
	case unreachable = 'unreachable';
	case absent = 'return.void';
	case integer = 'return.i64';
	case reference = 'return.ref.i64';
	case checked = 'return.checked_exit';
	case proven = 'return.proven_exit';
}

/** The callee and its users share the same lowered positional signature. */
final readonly class scalar_signature
{
	/** PROPERTIES */
	public string $name;
	/** @var list<string> Value, writable place, readonly place, or caller-owned pack snapshot. */
	public array $inputs;
	public ?int $return_origin;
	public bool $void;
	/** @var array<int,string> Concrete record parameters indexed by position. */
	public array $records;
	public string $output;
	/** @var array<int,int> Settled scalar defaults keyed by parameter index. */
	public array $defaults;
	public ?int $variadic;

	/** CONSTRUCTOR */
	/** @param list<string> $inputs @param array<int,string> $records @param array<int,int> $defaults */
	public function __construct(string $name, array $inputs, ?int $return_origin, bool $void, array $records = [], string $output = 'i64', array $defaults = [], ?int $variadic = null)
	{
		$this->name = $name;
		$this->inputs = $inputs;
		$this->return_origin = $return_origin;
		$this->void = $void;
		$this->records = $records;
		$this->output = $output;
		$this->defaults = $defaults;
		$this->variadic = $variadic;
	}

	/** METHODS */
	/** @return list<string> */
	public function parameters(string $value, string $place, string $view, string $pack, ?\Closure $record = null): array
	{
		$parameters = [];
		foreach ($this->inputs as $i => $kind) {
			$prefix = match ($kind) {
				'value' => $value,
				'place' => $place,
				'view' => $view,
				'pack' => $pack,
			};
			if (isset($this->records[$i])) $prefix = $record === null ? $kind . '.' . $this->records[$i] . ' ' : $record($kind, $this->records[$i]);
			$parameters[] = $prefix . 'p' . $i;
		}
		return $parameters;
	}

}

/** One function with lexical regions, explicit control edges and direct dependencies. */
final class scalar_function
{
	/** PROPERTIES */
	public readonly scalar_signature $signature;
	private int $next_value = 0;
	/** @var list<scalar_place> */
	public array $places = [];
	/** @var list<scalar_instruction|scalar_load|scalar_store|lowered_projection|lowered_region|lowered_scope|lowered_label|lowered_jump|lowered_branch|lowered_exit> */
	public array $instructions = [];
	/** @var array<string,scalar_signature> Direct call dependencies. */
	public array $signatures = [];
	/** @var array<string,lowered_layout> Embedded layouts in dependency order. */
	public array $layouts = [];
	/** @var array<string,scalar_place> Names of referenced static storage. */
	public array $globals = [];
	/** @var array<string,int> Constants embedded by this body. */
	public array $constants = [];

	/** @var array<string,lowered_destructor> Directly used default-constructed nontrivial records. */
	public array $destructors = [];
	public bool $structured_control = false;
	public ?lowered_region $region = null;
	public scalar_return $return_kind;
	public int|string|scalar_place $return_value;

	/** CONSTRUCTOR */
	public function __construct(scalar_signature $signature)
	{
		$this->signature = $signature;
	}

	/** METHODS */
	/** @param list<int|string|scalar_place> $arguments */
	public function define(scalar_opcode $op, array $arguments, ?scalar_signature $callee = null): string
	{
		$result = $callee?->void || $op === scalar_opcode::pack_set ? '' : 'v' . $this->next_value++;
		if ($this->region !== null && ($op === scalar_opcode::pack || $op === scalar_opcode::pack_copy)) $this->region->allocates_pack = true;
		$this->instructions[] = new scalar_instruction($op, $result, $arguments, $callee);
		if ($callee !== null) $this->signatures[$callee->name] = $callee;
		return $result;
	}

	/** Project a named field using its settled layout index. */
	public function field(scalar_place $base, string $field): scalar_place
	{
		$layout = $this->layouts[$base->type];
		$index = $layout->indices[$field] ?? null;
		if ($index === null) throw new \LogicException("Unknown lowered field $field");
		$result = new scalar_place('v' . $this->next_value++, $layout->fields[$field]);
		$this->instructions[] = new lowered_projection($base, $layout, $index, $field, $result);
		return $result;
	}

	public function place(string $type = 'i64'): scalar_place
	{
		return $this->places[] = new scalar_place('s' . count($this->places), $type);
	}

	public function load(scalar_place $place): string
	{
		$result = 'v' . $this->next_value++;
		$this->instructions[] = new scalar_load($result, $place);
		return $result;
	}

	public function store(scalar_place $place, int|string $value): void
	{
		$this->instructions[] = new scalar_store($place, $value);
	}

	/** Render places, instructions and the terminator in evaluation order. */
	public function dump(): string
	{
		$text = $this->signature->name . '(' . implode(', ', $this->signature->parameters('i64 ', 'ref.i64 ', 'view.i64 ', 'pack.i64 ')) . ")\n";
		foreach ($this->layouts as $layout) $text .= '  layout ' . $layout->name . ' { ' . implode(', ', array_map(
			static fn($field, $type) => "$field:$type", array_keys($layout->fields), $layout->fields)) . " }\n";
		foreach ($this->constants as $name => $value) $text .= "  embeds $name = $value\n";
		foreach ($this->globals as $place) $text .= "  uses storage $place->name\n";
		foreach ($this->places as $place) $text .= "  $place->name = slot.$place->type\n";
		return $text . $this->dump_steps($this->instructions) . $this->dump_exit($this->return_kind, $this->return_value ?? 0);
	}

	/** @param object[] $steps Render the body tree without looking up source names. */
	private function dump_steps(array $steps): string
	{
		$text = '';
		foreach ($steps as $step) {
			if ($step instanceof lowered_cleanup_edge) {
				$op = $step->step;
				$kind = $op instanceof lowered_operation && $op->may_throw() ? ($op instanceof lowered_exit ? 'drop or unwind to caller' : 'unwind to caller') : 'drop';
				$text .= rtrim($this->dump_steps([$op])) . " ; $kind " . lowered_cleanup_edge::names($step->actions)
					. ($op instanceof lowered_branch ? ' else ' . lowered_cleanup_edge::names($step->otherwise) : '') . "\n";
				continue;
			}
			if ($step instanceof lowered_cleanup_local) {
				$text .= "  live $step->name drop {$step->destructor->record} at scope exit\n";
				continue;
			}
			if ($step instanceof lowered_repeat_output) {
				$text .= '  echo.repeat.bytes ' . bin2hex($step->bytes) . ", $step->count\n";
				continue;
			}
			if ($step instanceof lowered_output) {
				$text .= '  echo.bytes ' . bin2hex($step->bytes) . "\n";
				continue;
			}
			if ($step instanceof lowered_throw) {
				$text .= '  throw Exception ' . json_encode($step->message) . "\n";
				continue;
			}
			if ($step instanceof structured_region) {
				$text .= "  $step->role {\n" . preg_replace('/^(.+)/m', '  $1', $this->dump_steps($step->steps)) . "  }\n";
				continue;
			}
			if ($step instanceof structured_for) {
				$initial = $step->initial instanceof scalar_place ? $step->initial->name : $step->initial;
				$limit = $step->limit instanceof scalar_place ? $step->limit->name : $step->limit;
				$text .= "  for.i64 {$step->update->name} ({$step->index->name} = $initial; < $limit; +1) {\n";
				$text .= preg_replace('/^(.+)/m', '  $1', $this->dump_steps($step->body)) . "  }\n";
				continue;
			}
			if ($step instanceof structured_logical) {
				$text .= '  ' . ($step->and ? 'and_then' : 'or_else') . " {\n" . $this->dump_steps($step->left)
					. "  } rhs {\n" . $this->dump_steps($step->right) . "  }\n";
				continue;
			}
			if ($step instanceof structured_if) {
				$b = $step->test;
				$text .= $b instanceof structured_logical ? $this->dump_steps([$b]) . "  if.true {\n" : "  if.$b->predicate $b->left, $b->right {\n";
				$text .= preg_replace('/^(.+)/m', '  $1', $this->dump_steps($step->body)) . "  }\n";
				continue;
			}
			if ($step instanceof structured_continue) {
				$packs = count(array_filter($step->leaves, static fn($region) => $region->allocates_pack));
				$text .= "  continue {$step->update->name} leave " . count($step->leaves) . " regions ($packs pack regions)\n";
				continue;
			}
			if ($step instanceof lowered_label) {
				$text .= "$step->name:\n";
				continue;
			}
			if ($step instanceof lowered_jump) {
				$text .= "  jump {$step->target->name}\n";
				continue;
			}
			if ($step instanceof lowered_branch) {
				$text .= "  branch.$step->predicate $step->left, $step->right -> {$step->yes->name}, {$step->no->name}\n";
				continue;
			}
			if ($step instanceof lowered_scope || $step instanceof lowered_region) {
				$text .= $step instanceof lowered_region ? "  scope.enter\n" : "  scope.leave\n";
				continue;
			}
			if ($step instanceof lowered_exit) {
				$text .= $this->dump_exit($step->kind, $step->value);
				continue;
			}
			if ($step instanceof lowered_projection) {
				$text .= "  {$step->result->name} = field {$step->base->name}.{$step->field}\n";
				continue;
			}
			if ($step instanceof scalar_store) {
				$text .= "  store.{$step->place->type} {$step->place->name}, $step->value\n";
				continue;
			}
			if ($step instanceof scalar_load) {
				$text .= "  $step->result = load.{$step->place->type} {$step->place->name}\n";
				continue;
			}
			$op = $step->op->value;
			if ($step->callee !== null) {
				$op = $step->callee->void ? 'call.void' : 'call.' . ($step->callee->return_origin !== null ? 'ref.' : '') . $step->callee->output;
				$op .= ' ' . $step->callee->name;
			}
			$text .= '  ' . ($step->result === '' ? '' : $step->result . ' = ') . $op;
			$text .= '(' . implode(', ', array_map(static fn($v) => $v instanceof scalar_place ? '&' . $v->name : $v, $step->arguments)) . ")\n";
		}
		return $text;
	}

	private function dump_exit(scalar_return $kind, int|string|scalar_place $value): string
	{
		if ($kind === scalar_return::unreachable || $kind === scalar_return::absent) return '  ' . $kind->value . "\n";
		$op = $this->signature->output === 'i64' ? $kind->value : 'return.' . ($kind === scalar_return::reference ? 'ref.' : '') . $this->signature->output;
		return '  ' . $op . ' ' . ($value instanceof scalar_place ? $value->name : $value) . "\n";
	}
}
