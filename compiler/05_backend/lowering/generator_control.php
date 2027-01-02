<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Resume-state destination with its lexical cleanup depth.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final class generator_target
{
	public int $state;

	public function __construct(public readonly int $live)
	{
	}
}

/**
 * The cleanup chain is already resolved at the source transfer.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final readonly class generator_jump
{
	/** @param list<lowered_destructor|generator_iteration_pin|generator_text_slot|generator_owner_slot|generator_finalizer|generator_record_guard> $drops */
	public function __construct(public generator_target $target, public array $drops)
	{
	}
}

/**
 * Select one of two resume destinations from a scalar comparison.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final readonly class generator_test
{
	public function __construct(public int|generator_word $left, public string $predicate,
		public int|generator_word $right, public generator_target $yes, public generator_target $no)
	{
	}
}

/**
 * A receiver-free lexical guard activates a distinct cleanup index at each declaration.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final class generator_guard_activation
{
	public function __construct(public private(set) lowered_destructor $drop, public private(set) int $live /** uint32 */)
	{
	}
}

/**
 * Activation of a source finally block, with the prepared parent link.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final class generator_finalizer
{
	public function __construct(public private(set) generator_operation $operation,
		public private(set) int $live /** uint32 */, public private(set) int $parent /** uint32 */)
	{
	}
}

/**
 * Terminate iteration on the current resume path.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
enum generator_exit {
	case complete;
}

/**
 * Build resumable branches and loops with resolved cleanup edges.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
trait Generator_Control
{
	/** @var array<int,array{generator_target,generator_target}> Resolved break and continue targets. */
	private array $loop_targets = [];

	/** @param array<int,object|int> $state */
	private function end_state(array &$state, object $transfer): void
	{
		$state[] = $transfer;
		$this->states[] = $state;
		$state = [];
	}

	/** @param array<int,object|int> $state */
	private function goto_state(array &$state, generator_target $target, int $live): void
	{
		$this->end_state($state, new generator_jump($target, $this->drops_to($target->live, $live)));
	}

	/**
	 * Collect live frame cleanups crossed by a generator transfer.
	 * @return list<lowered_destructor|generator_iteration_pin|generator_text_slot|generator_owner_slot|generator_finalizer|generator_record_guard>
	 */
	private function drops_to(int $parent, int $live): array
	{
		$drops = [];
		while ($live !== $parent) {
			if ($live === 0) throw new \LogicException('Generator jump enters an uninitialized scope');
			$drops[] = $this->locals[$live - 1];
			$live = $this->parents[$live - 1];
		}
		return $drops;
	}

	/** A condition using an owner follows ordinary prepared truth, identity and lazy rules. */
	private static function owner_condition(ast_expression $expression): bool
	{
		if ($expression instanceof ast_not_expression) return self::owner_condition($expression->operand);
		if ($expression instanceof ast_isset_expression) return Scalar_Function_Lowering::uses_owner_presence($expression->operand->type_def());
		if ($expression instanceof ast_object_access_expression && $expression->test) return true;
		if ($expression instanceof ast_call_expression && $expression->type_def()->scalar_kind() === value_kind::boolean)
			return self::call_uses_owner($expression);
		if ($expression instanceof ast_binary_expression) {
			if ($expression->owner_comparison !== null && value_projection::resolve($expression->execution_type()) !== value_projection::nullable) return true;
			if (in_array($expression->operator, [binary_operator::logical_and, binary_operator::logical_or], true))
				return self::owner_condition($expression->left) || self::owner_condition($expression->right);
		}
		return Scalar_Function_Lowering::uses_owner_presence($expression->type_def());
	}

	/** Lower the comparison selecting the next resume state. */
	private function test_state(ast_expression $e, ?ast_parameter_declaration $capture, generator_target $yes, generator_target $no): generator_test
	{
		if ($this->uses_frame_operation($e))
			return new generator_test($this->computed_operation($e, value_conversion::identity, $capture, condition: true), 'ne', 0, $yes, $no);
		if (self::owner_condition($e))
			return new generator_test($this->computed_operation($e, value_conversion::identity, $capture), 'ne', 0, $yes, $no);
		if ($e instanceof ast_not_expression) return $this->test_state($e->operand, $capture, $no, $yes);
		if ($e::class === ast_binary_expression::class && $e->left->type_def() === $e->right->type_def() && ($e->left_conversion | $e->right_conversion) === value_conversion::identity) {
			$predicate = Scalar_Function_Lowering::predicate($e->operator);
			if ($predicate !== null) return new generator_test($this->word_expression($e->left, $capture), $predicate, $this->word_expression($e->right, $capture), $yes, $no);
		}
		return new generator_test($this->word_expression($e, $capture), 'ne', 0, $yes, $no);
	}

	/**
	 * Build resume states for the conditional arms and their join.
	 * @param array<int,object|int> $state
	 */
	private function branch_states(ast_if_statement $s, ?ast_parameter_declaration $capture, ?ast_local_binding $element,
		Lowered_Declarations $declarations, array &$state, int $live): void
	{
		$end = new generator_target($live);
		foreach ($s->arms as $arm) {
			$next = new generator_target($live);
			if ($arm->condition !== null) {
				$body = new generator_target($live);
				$this->end_state($state, $this->test_state($arm->condition, $capture, $body, $next));
				$body->state = count($this->states);
			}
			$inner = $this->steps($arm->body->statements, $capture, $element, $declarations, $state, $live);
			$this->goto_state($state, $end, $inner);
			$next->state = count($this->states);
		}
		$end->state = count($this->states);
	}

	/**
	 * Resolve loop entry, back edges and exits in the suspended body.
	 * @param array<int,object|int> $state
	 */
	private function loop_states(ast_loop_statement $s, ?ast_parameter_declaration $capture, ?ast_local_binding $element,
		Lowered_Declarations $declarations, array &$state, int $live): void
	{
		$outer = $live;
		if ($s instanceof ast_for_statement) $live = $this->steps($s->initializers, $capture, $element, $declarations, $state, $live);
		$test = new generator_target($live);
		$body = new generator_target($live);
		$end = new generator_target($live);
		$update = $s instanceof ast_for_statement ? new generator_target($live) : $test;
		$this->loop_targets[spl_object_id($s)] = [$end, $update];
		$this->goto_state($state, $s instanceof ast_do_while_statement ? $body : $test, $live);
		$test->state = count($this->states);
		$conditions = $s instanceof ast_for_statement ? $s->conditions : [$s->condition];
		if (!$conditions) $this->goto_state($state, $body, $live);
		elseif (count($conditions) === 1) $this->end_state($state, $this->test_state($conditions[0], $capture, $body, $end));
		else Scalar_Lowering::unsupported($s);
		$body->state = count($this->states);
		$inner = $this->steps($s->body->statements, $capture, $element, $declarations, $state, $live);
		$this->goto_state($state, $update, $inner);
		if ($s instanceof ast_for_statement) {
			$update->state = count($this->states);
			foreach ($s->updates as $op) $state[] = $this->frame_statement($op, $capture) ?? Scalar_Lowering::unsupported($op);
			$this->goto_state($state, $test, $live);
		}
		$end->state = count($this->states);
		if ($outer !== $live) {
			$after = new generator_target($outer);
			$this->goto_state($state, $after, $live);
			$after->state = count($this->states);
		}
		unset($this->loop_targets[spl_object_id($s)]);
	}
}
