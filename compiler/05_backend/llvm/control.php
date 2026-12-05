<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Own statement sequencing, loop destinations and short-circuit edges. */
final class Llvm_Control
{
	/** @var array<int,array{string,string}> Continue and break labels. */
	private array $loops = [];

	public function __construct(private Function_Plan $plan, private Llvm_Expressions $expressions)
	{
	}

	/** A lazy operand is planned on its own edge. */
	private function condition(ast_expression $expression, string $yes, string $no): void
	{
		if (!$expression instanceof ast_binary_expression) Function_Plan::unsupported($expression);
		if (in_array($expression->operator, [binary_operator::logical_and, binary_operator::logical_or], true)) {
			$next = 'rhs' . $this->plan->label_id();
			$and = $expression->operator === binary_operator::logical_and;
			$this->condition($expression->left, $and ? $next : $yes, $and ? $no : $next);
			$this->plan->steps[] = new Plan_Label($next);
			$this->condition($expression->right, $yes, $no);
		} else {
			$test = $this->expressions->binary($expression, Plan_Kind::predicate);
			$this->plan->steps[] = new Plan_Branch($test, $yes, $no);
		}
	}

	/** Return whether all paths terminated. @param list<ast_statement> $statements */
	public function block(array $statements): bool
	{
		foreach ($statements as $s) {
			if ($s instanceof ast_return_statement && $s->value !== null) {
				$value = $this->expressions->operand($s->value);
				$this->plan->steps[] = new Plan_Return($value);
				return true;
			}
			if ($s::class === ast_local_declaration::class && ($s->type_def() === type_int64::instance() || $s->type_def() instanceof record_type_definition)
				&& $s->initialization() === value_conversion::identity) {
				// A fresh indirect result already has a unique destination. Bind it as the local.
				$input = $this->expressions->operand($s->initializer, true);
				if ($input->kind === Plan_Kind::address) $this->plan->bind($s, $input);
				else $this->plan->initialize($s, $input);
			} elseif ($s::class === ast_assignment_statement::class && $s->operator === null && $s->conversion() === value_conversion::identity) {
				$value = $this->expressions->operand($s->value);
				$this->plan->steps[] = new Plan_Store($value, $this->plan->address($s->local_def()));
			} elseif ($s instanceof ast_field_assignment && $s->target instanceof ast_field_expression
				&& $s->conversion === value_conversion::identity) {
				$value = $this->expressions->operand($s->value);
				$slot = $this->expressions->projection($s->target);
				$this->plan->steps[] = new Plan_Store($value, $slot);
			} elseif ($s instanceof ast_call_statement) {
				$this->expressions->operand($s->value);
			} elseif ($s::class === ast_update_statement::class) {
				$address = $this->plan->address($s->local_def());
				$prior = $this->plan->read($address);
				$value = $this->plan->temporary(Plan_Kind::integer);
				$op = $s->operator === update_operator::increment ? 'add' : 'sub';
				$this->plan->steps[] = new Plan_Binary($value, $op, $prior, new Plan_Value(Plan_Kind::integer, '1'));
				$this->plan->steps[] = new Plan_Store($value, $address);
			} elseif ($s instanceof ast_while_statement) {
				$id = $this->plan->label_id();
				$this->loops[spl_object_id($s)] = ["test$id", "done$id"];
				$this->plan->steps[] = new Plan_Jump("test$id");
				$this->plan->steps[] = new Plan_Label("test$id");
				$this->condition($s->condition, "body$id", "done$id");
				$this->plan->steps[] = new Plan_Label("body$id");
				if (!$this->block($s->body->statements)) $this->plan->steps[] = new Plan_Jump("test$id");
				$this->plan->steps[] = new Plan_Label("done$id");
				unset($this->loops[spl_object_id($s)]);
			} elseif ($s instanceof ast_loop_transfer && isset($this->loops[spl_object_id($s->target)])) {
				$this->plan->steps[] = new Plan_Jump($this->loops[spl_object_id($s->target)][$s instanceof ast_continue_statement ? 0 : 1]);
				return true;
			} elseif ($s instanceof ast_if_statement) {
				if ($this->branch($s)) return true;
			} else Function_Plan::unsupported($s);
		}
		return false;
	}

	/** Emit a join only when an arm falls through or the final condition can miss. */
	private function branch(ast_if_statement $statement): bool
	{
		$end = 'join' . $this->plan->label_id();
		$join = false;
		foreach ($statement->arms as $arm) {
			$id = $this->plan->label_id();
			if ($arm->condition !== null) {
				$this->condition($arm->condition, "yes$id", "no$id");
				$this->plan->steps[] = new Plan_Label("yes$id");
			}
			if (!$this->block($arm->body->statements)) {
				$join = true;
				$this->plan->steps[] = new Plan_Jump($end);
			}
			if ($arm->condition !== null) $this->plan->steps[] = new Plan_Label("no$id");
		}
		if ($arm->condition !== null) {
			$join = true;
			$this->plan->steps[] = new Plan_Jump($end);
		}
		if ($join) $this->plan->steps[] = new Plan_Label($end);
		return !$join;
	}
}
