<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Scalar values and integer addresses are distinct even when they occupy the same machine word. */
enum Scalar_Kind: string
{
	case integer = 'i64';
	case predicate = 'i1';
	case address = 'ptr';
}

/** Typed operand in one function's plan. */
final readonly class Scalar_Value
{
	public function __construct(public Scalar_Kind $kind, public string $name)
	{
	}
}

/** Plans one prepared scalar body. No foreign bodies or compiler facts are retained. */
final class Scalar_Plan
{
	/** PROPERTIES */
	/** @var list<array> Ordered operations with explicit control-flow edges. */
	public array $steps = [];
	/** @var list<Scalar_Value> Function-lifetime slots, initialized at the source declaration. */
	public array $slots = [];
	/** @var list<Scalar_Value> Inputs in formal order. */
	public array $inputs = [];
	/** @var array<int,Scalar_Value> Binding identity to storage. */
	private array $locals = [];
	/** @var array<int,array{string,string}> Continue and break labels. */
	private array $loops = [];
	private int $next = 0;

	/** CONSTRUCTOR */
	/** Build a complete plan before emitting anything. @param list<ast_statement> $statements */
	public function __construct(public readonly string $name, ?ast_function_declaration $function, array $statements)
	{
		foreach ($function?->parameters ?? [] as $parameter) {
			$ref = $parameter->mode === passing_mode::reference;
			$input = $this->temporary($ref ? Scalar_Kind::address : Scalar_Kind::integer);
			$this->inputs[] = $input;
			if ($ref) $this->locals[spl_object_id($parameter)] = $input;
			else $this->initialize($parameter, $input);
		}
		if (!$this->block($statements)) {
			if ($function !== null) throw new \RuntimeException('Fresh LLVM requires an explicit scalar return');
			$this->steps[] = ['return', new Scalar_Value(Scalar_Kind::integer, '0')];
		}
	}

	/** METHODS */
	private function temporary(Scalar_Kind $kind): Scalar_Value
	{
		return new Scalar_Value($kind, '%v' . $this->next++);
	}

	private function initialize(ast_local_binding $binding, Scalar_Value $input): void
	{
		$address = $this->temporary(Scalar_Kind::address);
		$this->slots[] = $address;
		$this->locals[spl_object_id($binding)] = $address;
		$this->steps[] = ['store', $input, $address];
	}

	private function address(?ast_local_binding $binding): Scalar_Value
	{
		return ($binding === null ? null : ($this->locals[spl_object_id($binding)] ?? null))
			?? throw new \RuntimeException('Fresh LLVM requires a scalar local or parameter');
	}

	private function read(Scalar_Value $address): Scalar_Value
	{
		$value = $this->temporary(Scalar_Kind::integer);
		$this->steps[] = ['load', $value, $address];
		return $value;
	}

	/** Capture operands at their evaluation points before planning any later effects. */
	private function integer(ast_expression $expression): Scalar_Value
	{
		if ($expression->type_def() !== type_int64::instance()) self::unsupported($expression);
		if ($expression instanceof ast_integer_expression) return new Scalar_Value(Scalar_Kind::integer, (string)$expression->integer());
		if ($expression instanceof ast_name_expression) return $this->read($this->address($expression->local_binding()));
		if ($expression instanceof ast_binary_expression) return $this->binary($expression, Scalar_Kind::integer);
		if (!$expression instanceof ast_call_expression || !$expression->has_direct_signature()
			|| $expression->runtime_binding() !== null || $expression->expression_qualified()
			|| !($function = $expression->implementation()) instanceof ast_function_declaration
			|| count($expression->arguments) !== count($function->parameters) || $expression->unpacked) self::unsupported($expression);
		$symbol = self::symbol($function);
		$args = [];
		foreach ($expression->arguments as $i => $argument) {
			$slot = $expression->named->slots[$i] ?? $i;
			if ($expression->conversion($i) !== value_conversion::identity) self::unsupported($argument);
			if ($function->parameters[$slot]->mode === passing_mode::reference) {
				if (!$argument instanceof ast_name_expression) self::unsupported($argument);
				$args[$slot] = $this->address($argument->local_binding());
			} else $args[$slot] = $this->integer($argument);
		}
		ksort($args);
		$value = $this->temporary(Scalar_Kind::integer);
		$this->steps[] = ['call', $value, $symbol, array_values($args)];
		return $value;
	}

	/** Only direct identity-converted integer operations are admitted by this pattern. */
	private function binary(ast_binary_expression $expression, Scalar_Kind $kind): Scalar_Value
	{
		if ($expression->execution_type() !== type_int64::instance() || $expression->left_conversion !== value_conversion::identity
			|| $expression->right_conversion !== value_conversion::identity
			|| ($expression instanceof ast_key_comparison && $expression->tests_key())) self::unsupported($expression);
		$op = match ($expression->operator) {
			binary_operator::add => 'add', binary_operator::subtract => 'sub', binary_operator::multiply => 'mul',
			binary_operator::less => 'slt', binary_operator::less_equal => 'sle',
			binary_operator::greater => 'sgt', binary_operator::greater_equal => 'sge',
			binary_operator::identical, binary_operator::equal => 'eq',
			binary_operator::not_identical, binary_operator::not_equal => 'ne',
			default => self::unsupported($expression),
		};
		if (in_array($op, ['add', 'sub', 'mul'], true) !== ($kind === Scalar_Kind::integer)) self::unsupported($expression);
		$left = $this->integer($expression->left);
		$right = $this->integer($expression->right);
		$result = $this->temporary($kind);
		$this->steps[] = ['binary', $result, $op, $left, $right];
		return $result;
	}

	/** A lazy operand is planned on its own edge. */
	private function condition(ast_expression $expression, string $yes, string $no): void
	{
		if (!$expression instanceof ast_binary_expression) self::unsupported($expression);
		if (in_array($expression->operator, [binary_operator::logical_and, binary_operator::logical_or], true)) {
			$next = 'rhs' . $this->next++;
			$and = $expression->operator === binary_operator::logical_and;
			$this->condition($expression->left, $and ? $next : $yes, $and ? $no : $next);
			$this->steps[] = ['label', $next];
			$this->condition($expression->right, $yes, $no);
		} else {
			$test = $this->binary($expression, Scalar_Kind::predicate);
			$this->steps[] = ['branch', $test, $yes, $no];
		}
	}

	/** Return whether all paths terminated. @param list<ast_statement> $statements */
	private function block(array $statements): bool
	{
		foreach ($statements as $s) {
			if ($s instanceof ast_return_statement && $s->value !== null) {
				$value = $this->integer($s->value);
				$this->steps[] = ['return', $value];
				return true;
			}
			if ($s::class === ast_local_declaration::class && $s->type_def() === type_int64::instance()
				&& $s->initialization() === value_conversion::identity) {
				$this->initialize($s, $this->integer($s->initializer));
			} elseif ($s::class === ast_assignment_statement::class && $s->operator === null && $s->conversion() === value_conversion::identity) {
				$value = $this->integer($s->value);
				$this->steps[] = ['store', $value, $this->address($s->local_def())];
			} elseif ($s instanceof ast_call_statement) {
				$this->integer($s->value);
			} elseif ($s::class === ast_update_statement::class) {
				$address = $this->address($s->local_def());
				$prior = $this->read($address);
				$value = $this->temporary(Scalar_Kind::integer);
				$op = $s->operator === update_operator::increment ? 'add' : 'sub';
				$this->steps[] = ['binary', $value, $op, $prior, new Scalar_Value(Scalar_Kind::integer, '1')];
				$this->steps[] = ['store', $value, $address];
			} elseif ($s instanceof ast_while_statement) {
				$id = $this->next++;
				$this->loops[spl_object_id($s)] = ["test$id", "done$id"];
				$this->steps[] = ['jump', "test$id"];
				$this->steps[] = ['label', "test$id"];
				$this->condition($s->condition, "body$id", "done$id");
				$this->steps[] = ['label', "body$id"];
				if (!$this->block($s->body->statements)) $this->steps[] = ['jump', "test$id"];
				$this->steps[] = ['label', "done$id"];
				unset($this->loops[spl_object_id($s)]);
			} elseif ($s instanceof ast_loop_transfer && isset($this->loops[spl_object_id($s->target)])) {
				$this->steps[] = ['jump', $this->loops[spl_object_id($s->target)][$s instanceof ast_continue_statement ? 0 : 1]];
				return true;
			} elseif ($s instanceof ast_if_statement) {
				if ($this->branch($s)) return true;
			} else self::unsupported($s);
		}
		return false;
	}

	/** Emit a join only when an arm falls through or the final condition can miss. */
	private function branch(ast_if_statement $statement): bool
	{
		$end = 'join' . $this->next++;
		$join = false;
		foreach ($statement->arms as $arm) {
			$id = $this->next++;
			if ($arm->condition !== null) {
				$this->condition($arm->condition, "yes$id", "no$id");
				$this->steps[] = ['label', "yes$id"];
			}
			if (!$this->block($arm->body->statements)) {
				$join = true;
				$this->steps[] = ['jump', $end];
			}
			if ($arm->condition !== null) $this->steps[] = ['label', "no$id"];
		}
		if ($arm->condition !== null) {
			$join = true;
			$this->steps[] = ['jump', $end];
		}
		if ($join) $this->steps[] = ['label', $end];
		return !$join;
	}

	/** STATIC METHODS */
	/** Only the selected declaration contract participates in a foreign call. */
	public static function symbol(ast_function_declaration $function): string
	{
		if ($function->has_receiver() || $function->is_async || $function->returns_reference || $function->instance !== null
			|| $function->return_type_def() !== type_int64::instance() || $function->variadic_slot() !== null) self::unsupported($function);
		$modes = '';
		foreach ($function->parameters as $parameter) {
			if ($parameter->type_def() !== type_int64::instance() || $parameter->mode === passing_mode::readonly_reference
				|| $parameter->default_value !== null) self::unsupported($parameter);
			$modes .= $parameter->mode === passing_mode::value ? 'v' : 'r';
		}
		return 'scalar_' . bin2hex($function->symbol_key()) . '_' . $modes;
	}

	public static function unsupported(ast_node $node): never
	{
		throw new \RuntimeException('Fresh LLVM scalar pattern does not support ' . $node::class . ' at offset ' . $node->start);
	}
}
