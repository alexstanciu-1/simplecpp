<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Scalar operand that can be read when a generator resumes. */
interface generator_word {
}

/** Read the selected vector at resume time. A missing index requests its current size. */
final readonly class generator_vector_read implements generator_word
{
	public function __construct(public int|generator_word|null $index = null, public ?generator_vector_field $field = null)
	{
	}
}

/** Extract the integer payload of a suspended boxed value. */
final readonly class generator_box_integer implements generator_word
{
	public function __construct(public string $kind, public bool $assignment, public bool $temporary)
	{
	}
}

/** Addresses in the suspended producer. The scalar capture is part of the fixed frame. */
final readonly class generator_word_slot implements generator_word
{
	public bool $separate_parameters;

	public function __construct(public ?int $index, public bool $parameter = false, bool $separate_parameters = false)
	{
		$this->separate_parameters = $separate_parameters;
	}

	public function name(): string
	{
		return $this->index === null ? 'capture.i64' : ($this->parameter ? 'parameter.' : 'local.') . $this->index;
	}
}

/** Signed division uses the checked integer runtime on resume. */
final readonly class generator_integer_division implements generator_word
{
	public int|generator_word $left;
	public int|generator_word $right;

	public function __construct(int|generator_word $left, int|generator_word $right)
	{
		$this->left = $left;
		$this->right = $right;
	}
}

/** Apply the checked byte conversion when this suspended operand is evaluated. */
final readonly class generator_checked_byte implements generator_word
{
	public function __construct(public int|generator_word $operand)
	{
	}
}

/** Apply a resolved scalar operation to suspended operands. */
final readonly class generator_word_binary implements generator_word
{
	public function __construct(public scalar_opcode $op, public int|generator_word $left, public int|generator_word $right)
	{
	}
}

/** Arguments retain evaluation order. Their keys identify the destination parameters. */
final readonly class generator_word_call implements generator_word
{
	/** @param array<int,int|generator_word> $arguments */
	public function __construct(public scalar_signature $signature, public array $arguments)
	{
	}
}

/** Invoke a direct call in the current resume state and discard its result. */
final readonly class generator_call_statement
{
	public function __construct(public generator_word_call $call)
	{
	}
}

/** Assign a scalar result to its frame slot. */
final readonly class generator_word_write
{
	public function __construct(public generator_word_slot $slot, public int|generator_word $value)
	{
	}
}

/** Resolve local identities while lowering. Emitters only see slot numbers and typed operations. */
trait Generator_Words
{
	/** @var array<int,bool> Borrowed destructuring sources that use the captured vector. */
	private array $destructure_vectors = [];

	/** @var array<int,generator_word_slot> */
	private array $word_slots = [];

	/** @var array<int,generator_word_slot> Word parameters held separately from resume locals. */
	private array $parameter_words = [];

	private int $temporary_words = 0;
	public function word_count(): int
	{
		return count($this->word_slots) + $this->temporary_words;
	}

	private function temporary_word(): generator_word_slot
	{
		$slot = new generator_word_slot($this->word_count());
		++$this->temporary_words;
		return $slot;
	}

	private function word_binding(ast_local_binding $binding, ?ast_parameter_declaration $capture, ast_node $site): generator_word_slot
	{
		if (count($this->contract->capture_types) === 1 && $binding === $capture && $this->contract->capture_type === 'i64') return new generator_word_slot(null);
		return $this->parameter_words[spl_object_id($binding)] ?? $this->word_slots[spl_object_id($binding)] ?? Scalar_Lowering::unsupported($site);
	}

	/** Resolve a suspended expression against its parameters and frame locals. */
	private function word_expression(ast_expression $e, ?ast_parameter_declaration $capture): int|generator_word
	{
		if (!in_array($e->type_def(), [type_int64::instance(), type_bool::instance()], true)) Scalar_Lowering::unsupported($e);
		if ($this->record_element !== null && $e instanceof ast_field_expression && $e->receiver instanceof ast_name_expression
			&& $e->receiver->local_binding() === $this->record_element && ($this->record_element_layout->fields[$e->field] ?? null) === 'i64') {
			return new generator_record_word($this->record_element_layout->name, $e->field);
		}
		if ($e instanceof ast_field_expression && $e->receiver instanceof ast_name_expression
			&& ($binding = $e->receiver->local_binding()) !== null && ($slot = $this->record_slots[spl_object_id($binding)] ?? null) !== null
			&& ($slot->layout->fields[$e->field] ?? null) === 'i64') {
			return new generator_record_word($slot->layout->name, $e->field, $slot->slot);
		}
		if ($e instanceof ast_index_expression && $e->receiver instanceof ast_name_expression
			&& ($binding = $e->receiver->local_binding()) !== null && isset($this->destructure_vectors[spl_object_id($binding)])) {
			return new generator_vector_read($this->word_expression($e->index, $capture));
		}
		if ($this->boxed_element !== null && $e instanceof ast_cast_expression && $e->conversion() === value_conversion::unbox_explicit
			&& $e->type_def() === type_int64::instance() && $e->operand instanceof ast_name_expression
			&& $e->operand->local_binding() === $this->boxed_element) return new generator_box_integer($e->operand->type_def()->name, false, $this->temporary_box);
		if ($e instanceof ast_keyword_expression && $e->type_def() === type_bool::instance()) return (int)($e->word === 'true');
		if ($e instanceof ast_call_expression) return $this->word_call($e, $capture);
		if ($e instanceof ast_integer_expression) return $e->integer();
		if ($e instanceof ast_name_expression && ($binding = $e->local_binding()) !== null) return $this->word_binding($binding, $capture, $e);
		if ($e instanceof ast_unary_expression && $e->operator === unary_operator::negative) {
			return new generator_word_binary(scalar_opcode::subtract, 0, $this->word_expression($e->operand, $capture));
		}
		if ($e::class === ast_binary_expression::class && ($e->left_conversion | $e->right_conversion) === value_conversion::identity) {
			if ($e->operator === binary_operator::divide && $e->execution_type() === type_int64::instance())
				return new generator_integer_division($this->word_expression($e->left, $capture), $this->word_expression($e->right, $capture));
			return new generator_word_binary(self::word_operator($e->operator, $e), $this->word_expression($e->left, $capture), $this->word_expression($e->right, $capture));
		}
		Scalar_Lowering::unsupported($e);
	}

	/** Resolve a direct call with scalar arguments that the suspended frame can supply. */
	private function word_call(ast_call_expression $e, ?ast_parameter_declaration $capture): generator_word_call
	{
		if (!$e->has_direct_signature() || !($target = $e->implementation()) instanceof ast_function_declaration
			|| $target->has_receiver() || $target->returns_reference || $target->is_async || $target->variadic_slot() !== null) Scalar_Lowering::unsupported($e);
		$signature = Scalar_Lowering::signature($target);
		$args = [];
		foreach ($e->arguments as $i => $arg) {
			$slot = $e->named->slots[$i] ?? $i;
			if ($target->parameters[$slot]->mode !== passing_mode::value || $e->conversion($i) !== value_conversion::identity) Scalar_Lowering::unsupported($e);
			$args[$slot] = $this->word_expression($arg, $capture);
		}
		foreach ($target->parameters as $slot => $parameter) {
			if (isset($args[$slot])) continue;
			$default = $signature->defaults[$slot] ?? null;
			if ($parameter->mode !== passing_mode::value || !is_int($default)
				|| !in_array($parameter->type_def(), [type_int64::instance(), type_bool::instance()], true)) Scalar_Lowering::unsupported($e);
			$args[$slot] = $default;
		}
		return new generator_word_call($signature, $args);
	}

	/** Select the integer opcode for a prepared generator expression. */
	private static function word_operator(binary_operator $op, ast_node $site): scalar_opcode
	{
		return match ($op) {
			binary_operator::add => scalar_opcode::add,
			binary_operator::subtract => scalar_opcode::subtract,
			binary_operator::multiply => scalar_opcode::multiply,
			default => Scalar_Lowering::unsupported($site),
		};
	}

	/** Lower a scalar assignment that must survive suspension. */
	private function word_statement(ast_statement $s, ?ast_parameter_declaration $capture): ?generator_word_write
	{
		if ($s::class === ast_local_declaration::class && ((in_array($s->type_def(), [type_int64::instance(), type_bool::instance()], true) && $s->initialization() === value_conversion::identity)
			|| ($s->type_def() === type_uint8::instance() && $s->initialization() === value_conversion::integer_checked))) {
			$rhs = $this->word_expression($s->initializer, $capture);
			if ($s->initialization() === value_conversion::integer_checked) $rhs = new generator_checked_byte($rhs);
			$slot = $this->word_slots[spl_object_id($s)] = new generator_word_slot($this->word_count());
			return new generator_word_write($slot, $rhs);
		}
		if ($s::class === ast_assignment_statement::class && in_array($s->local_def()->type_def(), [type_int64::instance(), type_bool::instance()], true) && $s->conversion() === value_conversion::identity) {
			$slot = $this->word_binding($s->local_def(), $capture, $s);
			$rhs = $this->word_expression($s->value, $capture);
			if ($s->operator !== null) $rhs = new generator_word_binary(self::word_operator($s->operator, $s), $slot, $rhs);
			return new generator_word_write($slot, $rhs);
		}
		if ($s::class === ast_update_statement::class && $s->local_def()->type_def() === type_int64::instance()) {
			$slot = $this->word_binding($s->local_def(), $capture, $s);
			return new generator_word_write($slot, new generator_word_binary($s->operator === update_operator::increment ? scalar_opcode::add : scalar_opcode::subtract, $slot, 1));
		}
		return null;
	}

	/** Render a frame operand for the generator IR dump. */
	private static function dump_word(int|generator_word $v): string
	{
		if ($v instanceof generator_checked_byte) return 'checked.u8(' . self::dump_word($v->operand) . ')';
		if ($v instanceof generator_integer_division) return 'checked.divide(' . self::dump_word($v->left) . ', ' . self::dump_word($v->right) . ')';
		if ($v instanceof generator_record_word) return ($v->slot === null ? 'iteration.record.' : "record.$v->slot.") . $v->field;
		if ($v instanceof generator_vector_read) {
			$vector = $v->field === null ? 'capture.vector' : "owner.{$v->field->owner->index}.{$v->field->field}";
			return $v->index === null ? "$vector.size" : "$vector.at(" . self::dump_word($v->index) . ')';
		}
		if ($v instanceof generator_word_slot) return $v->name();
		if (is_int($v)) return (string)$v;
		if ($v instanceof generator_box_integer) return $v->kind . ($v->assignment ? '.assign.i64' : '.cast.i64');
		if ($v instanceof generator_word_call) return 'call ' . $v->signature->name . '(' . implode(', ', array_map(self::dump_word(...), $v->arguments)) . ')';
		return $v->op->value . '(' . self::dump_word($v->left) . ', ' . self::dump_word($v->right) . ')';
	}
}
