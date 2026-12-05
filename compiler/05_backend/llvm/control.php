<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Own statement sequencing, loop destinations and short-circuit edges. */
final class Llvm_Control
{
	/** PROPERTIES */
	/** @var array<int,array{string,string,int}> Continue and break labels. */
	private array $loops = [];

	/** CONSTRUCTOR */
	public function __construct(private Function_Plan $plan, private Llvm_Expressions $expressions)
	{
	}

	/** METHODS */

	/** A lazy operand is planned on its own edge. */
	private function condition(ast_expression $expression, string $yes, string $no): void
	{
		if ($expression instanceof ast_not_expression) {
			$this->condition($expression->operand, $no, $yes);
			return;
		}
		if ($expression instanceof ast_binary_expression && in_array($expression->operator, [binary_operator::identical, binary_operator::not_identical, binary_operator::equal, binary_operator::not_equal], true)) {
			[$a, $b] = [$expression->left, $expression->right];
			if ($a instanceof ast_keyword_expression) [$a, $b] = [$b, $a];
			if ($b instanceof ast_keyword_expression && $b->type_def() === type_null::instance() && $this->expressions->layout($a->type_def()) instanceof Owner_Layout) {
				$absent = in_array($expression->operator, [binary_operator::identical, binary_operator::equal], true);
				$this->condition($a, $absent ? $no : $yes, $absent ? $yes : $no);
				return;
			}
		}
		$owner = $expression instanceof ast_isset_expression ? $expression->operand : $expression;
		if ($owner instanceof ast_name_expression && $this->expressions->layout($owner->type_def()) instanceof Owner_Layout) {
			$value = $this->plan->read($this->plan->address($owner->local_binding()));
			$test = $this->plan->temporary(Plan_Kind::predicate);
			$this->plan->steps[] = new Plan_Native('present', [$value], $test);
			$this->plan->steps[] = new Plan_Branch($test, $yes, $no);
			return;
		}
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
		$depth = count($this->plan->life->live);
		$ended = $this->statements($statements);
		$this->plan->life->close($this->plan, $depth, !$ended);
		return $ended;
	}

	/** Plan exits with their exact lexical cleanup depth. @param list<ast_statement> $statements */
	private function statements(array $statements): bool
	{
		foreach ($statements as $s) {
			if ($s instanceof ast_return_statement) {
				$value = $s->value === null ? new Plan_Value(Plan_Kind::integer, '0') : $this->expressions->converted($s->value, $this->plan->name === "scalar_entry" ? value_conversion::identity : $s->conversion(), $this->plan->abi->result->layout);
				$this->plan->life->close($this->plan, 0, true, false);
				$this->plan->steps[] = new Plan_Return($value);
				return true;
			}
			if ($s::class === ast_local_declaration::class && ($s->type_def() === type_int64::instance() || $s->type_def() instanceof record_handle_definition || $s->type_def() instanceof integer_owner_type || $s->type_def() instanceof record_type_definition)) {
				// A fresh indirect result already has a unique destination. Bind it as the local.
				$input = $this->expressions->converted($s->initializer, $s->initialization(), $this->expressions->layout($s->type_def()), true);
				if ($input->kind === Plan_Kind::address) $this->plan->bind($s, $input);
				else $this->plan->initialize($s, $input);
			} elseif ($s::class === ast_assignment_statement::class && $s->operator === null) {
				$value = $this->expressions->converted($s->value, $s->conversion(), $this->plan->address($s->local_def())->layout);
				Llvm_Owners::replace($this->plan, $this->plan->address($s->local_def()), $value);
			} elseif ($s instanceof ast_field_assignment && $s->target instanceof ast_field_expression) {
				$depth = count($this->plan->life->live);
				$slot = $s->retain_selected_owner ? $this->expressions->projection($s->target, true) : null;
				$value = $this->expressions->converted($s->value, $s->conversion, $this->expressions->layout($s->target->type_def()));
				if ($value->layout instanceof Owner_Layout) Llvm_Owners::stage($this->plan, $value);
				$slot ??= $this->expressions->projection($s->target);
				if ($value->layout instanceof Owner_Layout) array_pop($this->plan->life->live);
				Llvm_Owners::replace($this->plan, $slot, $value);
				$this->plan->life->close($this->plan, $depth);
			} elseif ($s instanceof ast_call_statement) {
				$value = $this->expressions->operand($s->value);
				if ($value->layout instanceof Owner_Layout || $value->layout?->members) {
					$depth = count($this->plan->life->live);
					Llvm_Owners::stage($this->plan, $value);
					$this->plan->life->close($this->plan, $depth);
				}
			} elseif ($s::class === ast_update_statement::class) {
				$address = $this->plan->address($s->local_def());
				$prior = $this->plan->read($address);
				$value = $this->plan->temporary(Plan_Kind::integer);
				$op = $s->operator === update_operator::increment ? 'add' : 'sub';
				$this->plan->steps[] = new Plan_Binary($value, $op, $prior, new Plan_Value(Plan_Kind::integer, '1'));
				$this->plan->steps[] = new Plan_Store($value, $address);
			} elseif ($s instanceof ast_while_statement) {
				$id = $this->plan->label_id();
				$this->loops[spl_object_id($s)] = ["test$id", "done$id", count($this->plan->life->live)];
				$this->plan->steps[] = new Plan_Jump("test$id");
				$this->plan->steps[] = new Plan_Label("test$id");
				$this->condition($s->condition, "body$id", "done$id");
				$this->plan->steps[] = new Plan_Label("body$id");
				if (!$this->block($s->body->statements)) $this->plan->steps[] = new Plan_Jump("test$id");
				$this->plan->steps[] = new Plan_Label("done$id");
				unset($this->loops[spl_object_id($s)]);
			} elseif ($s instanceof ast_loop_transfer && isset($this->loops[spl_object_id($s->target)])) {
				$this->plan->life->close($this->plan, $this->loops[spl_object_id($s->target)][2], true, false);
				$this->plan->steps[] = new Plan_Jump($this->loops[spl_object_id($s->target)][$s instanceof ast_continue_statement ? 0 : 1]);
				return true;
			} elseif ($s instanceof ast_block_statement) {
				if ($this->block($s->body->statements)) return true;
			} elseif ($s instanceof ast_echo_statement) {
				foreach ($s->values as $v) {
					if ($v instanceof ast_string_expression) {
						$name = 'bytes_' . hash('sha256', $v->bytes());
						$this->plan->literals[$name] = $v->bytes();
						$this->plan->life->invoke($this->plan, new Plan_Native('bytes', [new Plan_Value(Plan_Kind::address, '@' . $name), new Plan_Value(Plan_Kind::integer, (string)strlen($v->bytes()))]));
					} elseif ($v->type_def() === type_int64::instance()) $this->plan->life->invoke($this->plan, new Plan_Native('print', [$this->expressions->operand($v)]));
					else Function_Plan::unsupported($v);
				}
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
