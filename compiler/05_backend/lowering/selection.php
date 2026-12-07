<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Select successors directly in condition context and materialize values only at joins. */
trait Lowered_Selection
{
	/** Resolve same-type integer comparisons to signed branch predicates. */
	private static function predicate(binary_operator $op): ?string
	{
		return match ($op) {
			binary_operator::identical, binary_operator::equal => 'eq',
			binary_operator::not_identical, binary_operator::not_equal => 'ne',
			binary_operator::less => 'slt',
			binary_operator::less_equal => 'sle',
			binary_operator::greater => 'sgt',
			binary_operator::greater_equal => 'sge',
			default => null,
		};
	}

	/** Emit the RHS only along the successor that demands it. */
	private function condition(ast_expression $e, lowered_label $yes, lowered_label $no): void
	{
		if (self::error_type($e->type_def()) !== null) {
			$this->scoped(function () use ($e, $yes, $no) {
				$type = self::error_type($e->type_def());
				$slot = $this->error_value($e, $type);
				if ($type === 'result_int64') {
					$present = $this->function->define(scalar_opcode::result_present, [$slot]);
					$has = $this->label('has_value');
					$this->function->instructions[] = new lowered_branch('ne', $present, 0, $has, $no);
					$this->function->instructions[] = $has;
					$value = $this->function->define(scalar_opcode::result_payload, [$slot]);
				} else $value = $this->function->define(scalar_opcode::error_present, [$slot]);
				$this->function->instructions[] = new lowered_branch('ne', $value, 0, $yes, $no);
			});
			return;
		}
		if (self::carrier_name($e->type_def()) !== null) {
			// Both supported layouts initialize the payload to zero on the absent path.
			$value = $this->carrier_operand($e);
			$this->function->instructions[] = new lowered_branch('ne', $this->function->load($this->function->field($value, 'payload')), 0, $yes, $no);
			return;
		}
		if ($e instanceof ast_not_expression) {
			$this->condition($e->operand, $no, $yes);
			return;
		}
		if ($e instanceof ast_binary_expression && $e->operator->lazy()) {
			$rhs = $this->label('rhs');
			$and = $e->operator === binary_operator::logical_and;
			$this->condition($e->left, $and ? $rhs : $yes, $and ? $no : $rhs);
			$this->function->instructions[] = $rhs;
			$this->condition($e->right, $yes, $no);
			return;
		}
		$this->scoped(function () use ($e, $yes, $no) {
			if ($e instanceof ast_binary_expression && ($predicate = self::predicate($e->operator)) !== null) {
				if ((($e->left->type_def() instanceof shared_record_type_definition || $e->left->type_def() instanceof unique_record_type_definition) && $e->right->type_def() === type_null::instance())
					|| (($e->right->type_def() instanceof shared_record_type_definition || $e->right->type_def() instanceof unique_record_type_definition) && $e->left->type_def() === type_null::instance())) {
					$owner = $e->left->type_def() === type_null::instance() ? $e->right : $e->left;
					$present = $this->function->define(scalar_opcode::owner_present, [$this->reference($owner)]);
					$this->function->instructions[] = new lowered_branch($predicate, $present, 0, $yes, $no);
					return;
				}
				if (self::error_type($e->left->type_def()) === 'exception' && self::error_type($e->right->type_def()) === 'exception' && in_array($predicate, ['eq', 'ne'], true)) {
					$left = $this->error_slot('exception');
					$this->function->define(scalar_opcode::error_assign, [$left, $this->error_value($e->left, 'exception')]);
					$same = $this->function->define(scalar_opcode::error_same, [$left, $this->error_value($e->right, 'exception')]);
					$this->function->instructions[] = new lowered_branch($predicate, $same, 1, $yes, $no);
					return;
				}
				if ($e->left->type_def() === type_string::instance() && $e->right->type_def() === type_string::instance()) {
					$left = $this->function->place('string');
					$this->initialize_string($left, $e->left);
					$cmp = $this->function->define(scalar_opcode::string_compare, [$left, $this->string_operand($e->right)]);
					$this->function->instructions[] = new lowered_branch($predicate, $cmp, 0, $yes, $no);
					return;
				}
				if (!Lowered_Declarations::integer($e->left->type_def()) || $e->left->type_def() !== $e->right->type_def()) Scalar_Lowering::unsupported($e);
				$branch = new lowered_branch($predicate, $this->value($e->left), $this->value($e->right), $yes, $no);
			} else $branch = new lowered_branch('ne', $this->value($e), 0, $yes, $no);
			$this->function->instructions[] = $branch;
		});
	}

	/** Commit only the selected value to shared result storage. */
	private function selection(ast_expression $e): string
	{
		$this->begin_flow();
		$type = $e->type_def();
		$place = $this->function->place($type instanceof record_type_definition ? $this->declarations->layout($type, $this->function)->name : 'i64');
		$end = $this->label('selected');
		if ($e instanceof ast_match_expression) {
			$conditional = ast_match_expression::is_condition_subject($e->subject);
			$subject = $conditional ? 1 : $this->value($e->subject);
			foreach ($e->arms as $arm) {
				if (!$arm->labels) {
					$default = $arm;
					continue;
				}
				$yes = $this->label('match');
				foreach ($arm->labels as $label) {
					$no = $this->label('check');
					if ($conditional) $this->condition($label, $yes, $no);
					else $this->function->instructions[] = new lowered_branch('eq', $subject, $this->value($label), $yes, $no);
					$this->function->instructions[] = $no;
				}
				$next = $this->label('next');
				$this->jump($next);
				$this->function->instructions[] = $yes;
				$this->scoped(fn() => $this->function->store($place, $this->value($arm->result)));
				$this->jump($end);
				$this->function->instructions[] = $next;
			}
			$this->scoped(fn() => $this->function->store($place, $this->value($default->result)));
		} else {
			$yes = $this->label('yes');
			$no = $this->label('no');
			if ($e instanceof ast_ternary_expression && ($e->true_conversion | $e->false_conversion) !== value_conversion::identity) Scalar_Lowering::unsupported($e);
			if ($e instanceof ast_ternary_expression && $e->when_true === null) {
				$saved = $this->value($e->condition);
				$this->function->instructions[] = new lowered_branch('ne', $saved, 0, $yes, $no);
			} else $this->condition($e instanceof ast_ternary_expression ? $e->condition : $e, $yes, $no);
			$this->function->instructions[] = $yes;
			$this->scoped(fn() => $this->function->store($place, $e instanceof ast_ternary_expression ? ($saved ?? $this->value($e->when_true)) : 1));
			$this->jump($end);
			$this->function->instructions[] = $no;
			$this->scoped(fn() => $this->function->store($place, $e instanceof ast_ternary_expression ? $this->value($e->when_false) : 0));
		}
		$this->function->instructions[] = $end;
		return $this->function->load($place);
	}
}
