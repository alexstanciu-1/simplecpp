<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Scalar operand that can be read when a generator resumes.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
interface generator_word {
}

/**
 * Read the selected vector at resume time. A missing index requests its current size.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final readonly class generator_vector_read implements generator_word
{
	public function __construct(public int|generator_word|null $index = null, public ?generator_vector_field $field = null)
	{
	}
}

/**
 * Extract the integer payload of a suspended boxed value.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final readonly class generator_box_integer implements generator_word
{
	public function __construct(public string $kind, public bool $assignment, public bool $temporary)
	{
	}
}

/**
 * Get the initial traversal bound from the captured boxed table.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final class generator_boxed_limit implements generator_word
{
	public private(set) string $kind;

	public function __construct(string $kind)
	{
		$this->kind = $kind;
	}
}

/**
 * Retain the reached boxed row or branch to the traversal's end.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final class generator_boxed_advance
{
	public private(set) string $kind;
	public private(set) generator_word_slot $position;
	public private(set) generator_word_slot $limit;
	public private(set) generator_target $body;
	public private(set) generator_target $end;
	public private(set) bool $keyed;

	/** Bind cursor position and limit slots to the body and exhaustion continuations. */
	public function __construct(string $kind, generator_word_slot $position, generator_word_slot $limit, generator_target $body,
		generator_target $end, bool $keyed)
	{
		$this->kind = $kind;
		$this->position = $position;
		$this->limit = $limit;
		$this->body = $body;
		$this->end = $end;
		$this->keyed = $keyed;
	}
}

/**
 * Addresses in the suspended producer. The scalar capture is part of the fixed frame.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final class generator_word_slot implements generator_word
{
	public private(set) ?int $index /** uint32 */;
	public private(set) bool $parameter;
	public private(set) string $storage;

	public function __construct(?int $index /** uint32 */, bool $parameter = false, string $storage = 'i64')
	{
		$this->index = $index;
		$this->parameter = $parameter;
		$this->storage = $storage;
	}

	public function name(): string
	{
		return $this->index === null ? 'capture.i64' : ($this->parameter ? 'parameter.' : 'local.') . $this->index;
	}
}

/**
 * Signed division uses the checked integer runtime on resume.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final class generator_integer_division implements generator_word
{
	public function __construct(public private(set) int|generator_word $left, public private(set) int|generator_word $right,
		public private(set) bool $remainder)
	{
	}
}

/**
 * Apply a resolved scalar operation to suspended operands.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final readonly class generator_word_binary implements generator_word
{
	public function __construct(public scalar_opcode $op, public int|generator_word $left, public int|generator_word $right)
	{
	}
}

/**
 * Arguments retain evaluation order. Their keys identify the destination parameters.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final class generator_word_call implements generator_word
{
	/** @param array<int,int|generator_word> $arguments */
	public function __construct(public private(set) scalar_signature $signature, public private(set) array $arguments)
	{
	}

	/** A direct resume call takes only ordinary word arguments using qualified frame storage. */
	public function fits_scalar_resume(bool $integer_capture, int $local_words): bool
	{
		$fn = $this->signature;
		if ($fn->return_origin !== null || $fn->indirect_result() || $fn->shared || $fn->async || $fn->noreturn
			|| ($fn->output !== 'i64' && !$fn->void) || $fn->owner_payloads || $fn->callbacks
			|| count($this->arguments) !== count($fn->inputs)) return false;
		foreach ($fn->inputs as $position => $mode) {
			if ($mode !== 'value' || ($fn->parameter_types[$position] ?? 'i64') !== 'i64') return false;
		}
		foreach ($this->arguments as $argument) {
			if (!self::fits_scalar_argument($argument, $integer_capture, $local_words)) return false;
		}
		return true;
	}

	/** Verify the storage behind each expression before rendering the call in written order. */
	private static function fits_scalar_argument(int|generator_word $argument, bool $integer_capture, int $local_words): bool
	{
		if (is_int($argument)) return true;
		if ($argument instanceof generator_word_slot) {
			return !$argument->parameter && $argument->storage === 'i64'
				&& ($argument->index === null ? $integer_capture : $argument->index >= 0 && $argument->index < $local_words);
		}
		if ($argument instanceof generator_word_binary) {
			return in_array($argument->op, [scalar_opcode::add, scalar_opcode::subtract, scalar_opcode::multiply], true)
				&& self::fits_scalar_argument($argument->left, $integer_capture, $local_words)
				&& self::fits_scalar_argument($argument->right, $integer_capture, $local_words);
		}
		if ($argument instanceof self) return !$argument->signature->void && $argument->fits_scalar_resume($integer_capture, $local_words);
		if (!$argument instanceof generator_operation) return false;
		$helper = $argument->signature;
		$parameters = array_fill(0, count($argument->arguments), 'i64');
		if ($helper->void || $helper->output !== 'i64' || $helper->return_origin !== null || $helper->indirect_result()
			|| $helper->shared || $helper->async || $helper->noreturn || $helper->owner_payloads || $helper->callbacks
			|| $helper->parameter_types !== $parameters || $helper->inputs !== array_fill(0, count($parameters), 'place')) return false;
		foreach ($argument->arguments as $slot) {
			if ($slot === null ? !$integer_capture : (!$slot instanceof generator_word_slot
				|| $slot->index === null || !self::fits_scalar_argument($slot, $integer_capture, $local_words))) return false;
		}
		return true;
	}
}

/**
 * Invoke a direct call in the current resume state and discard its result.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final readonly class generator_call_statement
{
	public function __construct(public generator_word_call $call)
	{
	}
}

/**
 * Assign a scalar result to its frame slot.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final readonly class generator_word_write
{
	public function __construct(public generator_word_slot $slot, public int|generator_word $value)
	{
	}
}

/**
 * Resolve local identities while lowering. Emitters only see slot numbers and typed operations.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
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

	/** Return the non-word objects that need a typed lifetime at frame allocation. @return \Generator<int,string> */
	public function typed_slots(): \Generator
	{
		foreach ($this->word_slots as $slot) if ($slot->storage !== 'i64') yield $slot->index => $slot->storage;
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

	/** Follow inline field paths to the checked owner that gives them storage. */
	private static function owner_field(ast_field_expression $field): bool
	{
		while ($field->field_access === record_access::inline && $field->receiver instanceof ast_field_expression)
			$field = $field->receiver;
		return $field->field_access !== null && $field->field_access !== record_access::inline;
	}

	/** Select nullsafe member evaluation over an ordinary shared receiver. */
	private static function owner_nullsafe(ast_expression $expression): bool
	{
		return $expression instanceof ast_nullsafe_member
			&& Resolved_Value::storage_mode($expression->guarded_member->receiver->type_def()) === value_storage_mode::shared;
	}

	/** A small cursor operation can evaluate word arithmetic directly. All other operations
	 * on addressable words use ordinary lowering with its conversions and checked failures. */
	private function scalar_operation(ast_expression|ast_statement $source): bool
	{
		$expr = $source instanceof ast_call_statement ? $source->value : $source;
		if ($expr instanceof ast_call_expression) {
			if (!$expr->has_direct_signature()) return false;
			$fn = $expr->implementation();
			return $fn instanceof generic_call_binding || ($fn instanceof ast_function_declaration
				&& ($fn->returns_reference || array_any($fn->parameters, static fn($p) => $p->mode !== passing_mode::value)));
		}
		if ($expr instanceof ast_cast_expression && $expr->operand->type_def()->scalar_kind() === value_kind::string) return true;
		if ($expr::class !== ast_binary_expression::class && $expr::class !== ast_assignment_statement::class) return false;
		if ($expr->operator === null || type_registry::integer_operation($expr->operator) === integer_strategy::arithmetic) return false;
		if ($expr instanceof ast_assignment_statement && !Lowered_Declarations::word_value($expr->local_def()->type_def())) return false;
		foreach ($this->frame_bindings($expr) as $binding) {
			$type = $binding->type_def();
			if (!Lowered_Declarations::word_value($type) && $type->scalar_kind() !== value_kind::string
				&& !Resolved_Value::is_strong_owner($type)) return false;
		}
		return true;
	}

	/** Recognize a full word expression that finishes a unique temporary before publication. */
	private function temporary_word_projection(ast_expression $expression, ?ast_parameter_declaration $capture): bool
	{
		if ($this->contract->capture_types !== ['i64'] || $this->contract->key_type !== null
			|| $this->contract->value_type !== 'i64' || $capture === null) return false;
		$field = $expression;
		$sum = false;
		if ($expression::class === ast_binary_expression::class && $expression->operator === binary_operator::add
			&& ($expression->left_conversion | $expression->right_conversion) === value_conversion::identity
			&& $expression->left instanceof ast_name_expression && $expression->left->local_binding() === $capture) {
			$field = $expression->right;
			$sum = true;
		}
		return $field instanceof ast_field_expression && ($sum ? $field->type_def()->signed_word_scalar() : $field->type_def()->scalar_kind() === value_kind::boolean)
			&& $field->field_access === record_access::temporary_unique
			&& ($call = $field->receiver) instanceof ast_call_expression && $call->has_direct_signature()
			&& ($callee = $call->implementation()) instanceof ast_function_declaration && !$callee->is_async
			&& !$callee->has_receiver() && !$callee->returns_reference && $callee->variadic_slot() === null
			&& count($callee->parameters) === 1 && count($call->arguments) === 1
			&& $callee->parameters[0]->mode === passing_mode::reference && $callee->parameters[0]->type_def()->signed_word_scalar()
			&& $call->arguments[0] instanceof ast_name_expression && $call->arguments[0]->local_binding() === $capture;
	}

	/** Resolve a suspended expression against its parameters and frame locals. */
	private function word_expression(ast_expression $e, ?ast_parameter_declaration $capture): int|generator_word
	{
		if ($this->temporary_word_projection($e, $capture))
			return $this->computed_operation($e, value_conversion::identity, $capture, temporary_word_projection: true);
		if (Lowered_Declarations::word_value($e->type_def()) && ($this->uses_frame_operation($e) || $this->scalar_operation($e)))
			return $this->computed_operation($e, value_conversion::identity, $capture);
		if ($e->type_def()->scalar_kind() === value_kind::boolean && self::owner_condition($e))
			return $this->computed_operation($e, value_conversion::identity, $capture);
		if ((Physical_Storage::direct_field_word($e->type_def()) || Physical_Storage::byte_member($e->type_def()))
			&& (($e instanceof ast_field_expression && self::owner_field($e))
				|| ($e instanceof ast_binary_expression && $e->operator === binary_operator::coalesce && self::owner_nullsafe($e->left))
				|| ($e instanceof ast_call_expression && self::call_uses_owner($e))
				|| ($e instanceof ast_property_write_expression && Scalar_Function_Lowering::numeric_field_mutation($e->write)
					&& self::owner_field($e->write->target)))) {
			return $this->computed_operation($e, value_conversion::identity, $capture);
		}
		if (!Physical_Storage::direct_field_word($e->type_def())) Scalar_Lowering::unsupported($e);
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
			&& ($binding = $e->receiver->local_binding()) !== null
			&& (($binding === $capture && $this->contract->capture_type === 'vector') || isset($this->destructure_vectors[spl_object_id($binding)]))) {
			return new generator_vector_read($this->word_expression($e->index, $capture));
		}
		if ($this->boxed_element !== null && $e instanceof ast_cast_expression && $e->conversion() === value_conversion::unbox_explicit
			&& $e->type_def()->signed_word_scalar() && $e->operand instanceof ast_name_expression
			&& $e->operand->local_binding() === $this->boxed_element) return new generator_box_integer($e->operand->type_def()->name, false, $this->temporary_box);
		if ($e instanceof ast_keyword_expression && $e->type_def()->scalar_kind() === value_kind::boolean) return (int)($e->word === 'true');
		if ($e instanceof ast_call_expression) return $this->word_call($e, $capture);
		if ($e instanceof ast_integer_expression) return $e->integer();
		if ($e instanceof ast_name_expression && ($binding = $e->local_binding()) !== null) return $this->word_binding($binding, $capture, $e);
		if ($e instanceof ast_unary_expression && $e->operator === unary_operator::negative) {
			return new generator_word_binary(scalar_opcode::subtract, 0, $this->word_expression($e->operand, $capture));
		}
		if ($e::class === ast_binary_expression::class && ($e->left_conversion | $e->right_conversion) === value_conversion::identity) {
			if (type_registry::integer_operation($e->operator) === integer_strategy::quotient && $e->execution_type()->signed_word_scalar())
				return new generator_integer_division($this->word_expression($e->left, $capture), $this->word_expression($e->right, $capture),
					$e->operator === binary_operator::remainder);
			return new generator_word_binary(self::word_operator($e), $this->word_expression($e->left, $capture), $this->word_expression($e->right, $capture));
		}
		Scalar_Lowering::unsupported($e);
	}

	/** Use ordinary call lowering for an owner receiver or parameter. */
	private static function call_uses_owner(ast_call_expression $call): bool
	{
		$target = $call->has_direct_signature() ? $call->implementation() : null;
		$callee = $target instanceof ast_function_declaration && !$target->is_async ? $target : null;
		if ($call->receiver !== null && ($callee?->has_receiver() || $call->runtime_binding()?->receiver_method)) {
			$receiver = $call->receiver->type_def();
			if (Resolved_Value::record_owner($receiver) !== null && Scalar_Function_Lowering::error_type($receiver) === null) return true;
		}
		foreach ($callee?->parameters ?? [] as $parameter) {
			if (Resolved_Value::record_owner($parameter->type_def()) !== null) return true;
		}
		return false;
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
				|| !Physical_Storage::direct_field_word($parameter->type_def())) Scalar_Lowering::unsupported($e);
			$args[$slot] = $default;
		}
		return new generator_word_call($signature, $args);
	}

	/** Select the integer opcode for a prepared generator expression. */
	private static function word_operator(ast_binary_expression|ast_assignment_statement $site): scalar_opcode
	{
		if (type_registry::integer_operation($site->operator) !== integer_strategy::arithmetic
			|| !$site->execution_type()->signed_word_scalar()) Scalar_Lowering::unsupported($site);
		return Physical_Resolver::integer($site->operator, $site->execution_type())->primitive;
	}

	/** Lower a scalar assignment or prepared field write at the current resume state. */
	private function frame_statement(ast_statement $s, ?ast_parameter_declaration $capture): generator_word_write|generator_operation|null
	{
		if (($s instanceof ast_index_compound || $s instanceof ast_index_update)
			&& ($receiver = $s->target->receiver) instanceof ast_name_expression && ($binding = $receiver->local_binding()) !== null
			&& isset($this->snapshots[spl_object_id($binding)]))
			return $this->computed_operation($s, value_conversion::identity, $capture);
		if ($s::class === ast_update_statement::class && isset($this->typed_words[spl_object_id($s->local_def())]))
			return $this->computed_operation($s, value_conversion::identity, $capture);
		if ($s::class === ast_assignment_statement::class && ($this->uses_frame_operation($s) || $this->scalar_operation($s))) {
			$binding = $s->local_def();
			$id = spl_object_id($binding);
			if (isset($this->snapshots[$id]) || isset($this->word_slots[$id]) || isset($this->parameter_words[$id])
				|| ($binding === $capture && Lowered_Declarations::scalar_storage($binding->type_def()) !== null))
				return $this->computed_operation($s, value_conversion::identity, $capture);
		}
		if ((Scalar_Function_Lowering::numeric_field_mutation($s) || Scalar_Function_Lowering::string_field_mutation($s))
			&& $s->target instanceof ast_field_expression && self::owner_field($s->target)) return $this->computed_operation($s, value_conversion::identity, $capture);
		if ($s::class === ast_local_declaration::class && $s->initializer && Lowered_Declarations::word_value($s->type_def())) {
			$id = spl_object_id($s);
			$kind = Lowered_Declarations::reference_word($s->type_def()) ?? 'i64';
			$slot = $this->word_slots[$id] = new generator_word_slot($this->word_count(), storage: $kind);
			if ($s->initialization() !== value_conversion::identity || !Physical_Storage::direct_field_word($s->type_def())) {
				$this->typed_words[$id] = true;
				return $this->computed_operation($s, $s->initialization(), $capture);
			}
			return new generator_word_write($slot, $this->word_expression($s->initializer, $capture));
		}
		if ($s::class === ast_assignment_statement::class && Physical_Storage::direct_field_word($s->local_def()->type_def()) && $s->conversion() === value_conversion::identity) {
			$slot = $this->word_binding($s->local_def(), $capture, $s);
			$rhs = $this->word_expression($s->value, $capture);
			if ($s->operator !== null) $rhs = new generator_word_binary(self::word_operator($s), $slot, $rhs);
			return new generator_word_write($slot, $rhs);
		}
		if ($s::class === ast_update_statement::class && $s->local_def()->type_def()->signed_word_scalar()) {
			$slot = $this->word_binding($s->local_def(), $capture, $s);
			return new generator_word_write($slot, new generator_word_binary($s->operator === update_operator::increment ? scalar_opcode::add : scalar_opcode::subtract, $slot, 1));
		}
		return null;
	}

	/** Render a frame operand for the generator IR dump. */
	private static function dump_word(int|generator_word $v): string
	{
		if ($v instanceof generator_operation) return 'evaluate ' . $v->signature->name;
		if ($v instanceof generator_integer_division) return ($v->remainder ? 'checked.remainder(' : 'checked.divide(') . self::dump_word($v->left) . ', ' . self::dump_word($v->right) . ')';
		if ($v instanceof generator_record_word) return ($v->slot === null ? 'iteration.record.' : "record.$v->slot.") . $v->field;
		if ($v instanceof generator_vector_read) {
			$vector = $v->field === null ? 'capture.vector' : "owner.{$v->field->owner->index}.{$v->field->field}";
			return $v->index === null ? "$vector.size" : "$vector.at(" . self::dump_word($v->index) . ')';
		}
		if ($v instanceof generator_word_slot) return $v->name();
		if (is_int($v)) return (string)$v;
		if ($v instanceof generator_boxed_limit) return 'capture.' . $v->kind . '.limit';
		if ($v instanceof generator_box_integer) return $v->kind . ($v->assignment ? '.assign.i64' : '.cast.i64');
		if ($v instanceof generator_word_call) return 'call ' . $v->signature->name . '(' . implode(', ', array_map(self::dump_word(...), $v->arguments)) . ')';
		return $v->op->value . '(' . self::dump_word($v->left) . ', ' . self::dump_word($v->right) . ')';
	}
}
