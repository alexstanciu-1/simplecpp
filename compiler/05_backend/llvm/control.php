<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Own statement sequencing, loop destinations and short-circuit edges. */
final class Llvm_Control
{
	/** PROPERTIES */
	/** @var array<int,array{string,string,int}> Continue and break labels. */
	private array $loops = [];
	/** @var array<int,bool> Switches with emitted breaks. */
	private array $switch_breaks = [];

	/** CONSTRUCTOR */
	public function __construct(private Function_Plan $plan, private Llvm_Expressions $expressions)
	{
	}

	/** METHODS */

	/** A lazy operand is planned on its own edge. */
	public function condition(ast_expression $expression, string $yes, string $no): void
	{
		if ($expression instanceof ast_not_expression) {
			$this->condition($expression->operand, $no, $yes);
			return;
		}
		if ($expression instanceof ast_binary_expression && in_array($expression->operator, [binary_operator::identical, binary_operator::not_identical, binary_operator::equal, binary_operator::not_equal], true)) {
			[$a, $b] = [$expression->left, $expression->right];
			if ($a->type_def() === type_string::instance() && $b->type_def() === type_string::instance()
				&& $expression->execution_type() === type_string::instance() && $expression->left_conversion === value_conversion::identity
				&& $expression->right_conversion === value_conversion::identity && in_array($expression->operator, [binary_operator::identical, binary_operator::not_identical], true)) {
				$test = $this->expressions->equal($expression, 'string_equal');
				$same = $expression->operator === binary_operator::identical;
				$this->plan->steps[] = new Plan_Branch($test, $same ? $yes : $no, $same ? $no : $yes);
				return;
			}
			if ($a->type_def() === $b->type_def() && $a->type_def() instanceof carrier_type_definition && $a->type_def()->family === 'nullable'
				&& ($prefix = Native_Layout::carrier($a->type_def())) !== null && $expression->peer_equality !== null
				&& in_array($expression->operator, [binary_operator::identical, binary_operator::not_identical], true)) {
				$test = $this->expressions->equal($expression, $prefix . '_equal');
				$same = $expression->operator === binary_operator::identical;
				$this->plan->steps[] = new Plan_Branch($test, $same ? $yes : $no, $same ? $no : $yes);
				return;
			}
			if ($a instanceof ast_keyword_expression) [$a, $b] = [$b, $a];
			if ($b instanceof ast_keyword_expression && $b->type_def() === type_bool::instance() && Native_Layout::carrier($a->type_def()) === 'nullable_bool'
				&& in_array($expression->operator, [binary_operator::identical, binary_operator::not_identical], true)) {
				$equal = $expression->operator === binary_operator::identical;
				$test = $this->expressions->inspect_carrier($a, true, $b->word === 'true');
				$this->plan->steps[] = new Plan_Branch($test, $equal ? $yes : $no, $equal ? $no : $yes);
				return;
			}
			if ($b instanceof ast_keyword_expression && $b->type_def() === type_null::instance() && $a->type_def() instanceof carrier_type_definition
				&& $a->type_def()->family === 'nullable' && Native_Layout::carrier($a->type_def()) !== null) {
				$absent = in_array($expression->operator, [binary_operator::identical, binary_operator::equal], true);
				$this->plan->steps[] = new Plan_Branch($this->expressions->inspect_carrier($a, true), $absent ? $no : $yes, $absent ? $yes : $no);
				return;
			}
			if ($b instanceof ast_keyword_expression && $b->type_def() === type_null::instance() && ($a->type_def() instanceof record_handle_definition || $a->type_def() instanceof integer_owner_type)) {
				$absent = in_array($expression->operator, [binary_operator::identical, binary_operator::equal], true);
				$this->condition($a, $absent ? $no : $yes, $absent ? $yes : $no);
				return;
			}
		}
		$owner = $expression instanceof ast_isset_expression ? $expression->operand : $expression;
		if ($owner instanceof ast_name_expression && (($layout = $this->expressions->layout($owner->type_def())) instanceof Owner_Layout || $layout instanceof Interface_Layout)) {
			$slot = $this->plan->address($owner->local_binding());
			$value = $layout instanceof Interface_Layout ? $slot : $this->plan->read($slot);
			$test = $this->plan->temporary(Plan_Kind::predicate);
			$this->plan->steps[] = new Plan_Native($layout instanceof Interface_Layout ? 'interface_present' : 'present', [$value], $test);
			$this->plan->steps[] = new Plan_Branch($test, $yes, $no);
			return;
		}
		if ($expression instanceof ast_isset_expression) {
			if (Native_Layout::carrier($owner->type_def()) === null) Function_Plan::unsupported($expression);
			$this->plan->steps[] = new Plan_Branch($this->expressions->inspect_carrier($owner, true), $yes, $no);
			return;
		}
		if ($expression->type_def() === type_float64::instance()) {
			$value = $this->expressions->operand($expression);
			$test = $this->plan->temporary(Plan_Kind::predicate);
			$this->plan->steps[] = new Plan_Binary($test, 'une', $value, Float_Constant::operand(0.0));
			$this->plan->steps[] = new Plan_Branch($test, $yes, $no);
			return;
		}
		if (!$expression instanceof ast_binary_expression || $expression->type_def() === type_int64::instance()) {
			if ($expression->type_def() !== type_bool::instance() && $expression->type_def() !== type_int64::instance()) Function_Plan::unsupported($expression);
			$value = $this->expressions->operand($expression);
			$test = $this->plan->temporary(Plan_Kind::predicate);
			$this->plan->steps[] = new Plan_Binary($test, 'ne', $value, new Plan_Value(Plan_Kind::integer, '0'));
			$this->plan->steps[] = new Plan_Branch($test, $yes, $no);
			return;
		}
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
			if ($s instanceof ast_throw_statement) {
				$source = $s->operation->operand;
				if (!$source->type_def() instanceof type_exception || $s->operation->conversion !== value_conversion::identity) Function_Plan::unsupported($source);
				$error = $this->expressions->operand($source);
				$this->plan->life->own($error, $this->plan);
				$this->plan->life->invoke($this->plan, new Plan_Native('exception_raise', [$error]));
				$this->plan->steps[] = new Plan_Unreachable();
				return true;
			}
			if ($s instanceof ast_return_statement) {
				$value = $s->value === null ? new Plan_Value(Plan_Kind::integer, '0') : $this->expressions->converted($s->value, $this->plan->name === "scalar_entry" ? value_conversion::identity : $s->conversion(), $this->plan->abi->result->layout);
				if ($value->layout instanceof Plain_Layout && $value->layout->address_only) Record_Values::transfer($this->plan, new Plan_Value(Plan_Kind::address, '%out', $value->layout), $value, true);
				$this->plan->life->close($this->plan, 0, true, false);
				$this->plan->steps[] = new Plan_Return($value);
				return true;
			}
			if ($s::class === ast_local_declaration::class && ($s->type_def() === type_float64::instance() || Llvm_Contracts::word($s->type_def()) || Native_Layout::managed($s->type_def()) || Native_Layout::collection($s->type_def()) !== null || $s->type_def() instanceof record_handle_definition || $s->type_def() instanceof integer_owner_type || $s->type_def() instanceof record_type_definition)) {
				// A fresh indirect result already has a unique destination. Bind it as the local.
				$input = $this->expressions->converted($s->initializer, $s->initialization(), $this->expressions->layout($s->type_def()), true);
				if ($input->kind === Plan_Kind::address) $this->plan->bind($s, $input);
				else $this->plan->initialize($s, $input);
			} elseif ($s::class === ast_assignment_statement::class && $s->local_def()->type_def() === type_string::instance()) {
				$op = match ($s->operator) {
					null => 'string_replace', binary_operator::add, binary_operator::concatenate => 'string_append',
					default => Function_Plan::unsupported($s),
				};
				$slot = $this->plan->address($s->local_def());
				if ($op === 'string_append' && !$s->simple_compound_rhs() && !$s->value instanceof ast_string_expression) {
					$copy = $slot->layout->slot($this->plan);
					$this->plan->life->invoke($this->plan, new Plan_Native('string_copy', [$copy, $slot]));
					$depth = count($this->plan->life->live);
					$this->plan->life->own($copy, $this->plan);
					Llvm_Strings::consume($this->plan, $this->expressions->operand($s->value), $op, $copy);
					$this->plan->steps[] = new Plan_Native('string_replace', [$slot, $copy]);
					$this->plan->life->close($this->plan, $depth);
				} else Llvm_Strings::consume($this->plan, $this->expressions->operand($s->value), $op, $slot);
			} elseif ($s::class === ast_assignment_statement::class && $s->operator === null) {
				$value = $this->expressions->converted($s->value, $s->conversion(), $this->plan->address($s->local_def())->layout);
				Llvm_Owners::replace($this->plan, $this->plan->address($s->local_def()), $value);
			} elseif ($s::class === ast_assignment_statement::class && $s->calculates_value() && $s->execution_type() === type_int64::instance()
				&& ($s->left_conversion() | $s->write_back() | $s->conversion()) === value_conversion::identity) {
				$slot = $this->plan->address($s->local_def());
				$old = $this->plan->read($slot);
				$right = $this->expressions->operand($s->value);
				$value = $this->expressions->calculate($s, $s->operator, Plan_Kind::integer, $old, $right);
				$this->plan->steps[] = new Plan_Store($value, $slot);
			} elseif ($s instanceof ast_field_assignment && $s->target instanceof ast_field_expression) {
				$depth = count($this->plan->life->live);
				$slot = $s->retain_selected_owner ? $this->expressions->projection($s->target, true) : null;
				$value = $this->expressions->converted($s->value, $s->conversion, $this->expressions->layout($s->target->type_def()));
				$capture = count($this->plan->life->live);
				if ($value->layout instanceof Owner_Layout || $value->kind === Plan_Kind::address) Llvm_Owners::stage($this->plan, $value);
				$slot ??= $this->expressions->projection($s->target);
				$this->plan->life->close($this->plan, $capture, false);
				Llvm_Owners::replace($this->plan, $slot, $value);
				$this->plan->life->close($this->plan, $depth);
			} elseif (($s instanceof ast_append_statement || $s instanceof ast_index_assignment) && ($s->receiver instanceof ast_name_expression || $s->receiver instanceof ast_field_expression)
				&& (Native_Layout::collection($s->receiver->type_def()) !== null) && $s->conversion() === value_conversion::identity) {
				$depth = count($this->plan->life->live);
				$target = $s->receiver instanceof ast_field_expression ? $this->expressions->projection($s->receiver, true) : $this->plan->address($s->receiver->local_binding());
				Llvm_Vectors::write($this->plan, $this->expressions, $s->receiver->type_def(), $target,
					$s->value, $s instanceof ast_index_assignment ? $s->index : null);
				$this->plan->life->close($this->plan, $depth);
			} elseif ($s instanceof ast_call_statement) {
				$this->discard($s->value);
			} elseif ($s instanceof ast_index_update && Native_Layout::collection($s->target->receiver->type_def()) === 'hash_int64_int64') {
				$depth = count($this->plan->life->live);
				$receiver = $s->target->receiver;
				if ($receiver instanceof ast_name_expression) $base = $this->plan->address($receiver->local_binding());
				elseif ($receiver instanceof ast_field_expression) $base = $this->expressions->projection($receiver, true);
				else Function_Plan::unsupported($receiver);
				$key = $this->expressions->operand($s->target->index);
				$slot = $this->plan->temporary(Plan_Kind::address);
				$this->plan->life->invoke($this->plan, new Plan_Native('hash_int64_int64_slot', [$base, $key], $slot));
				$this->increment($slot, $s->operator);
				$this->plan->life->close($this->plan, $depth);
			} elseif ($s instanceof ast_property_update && $s->target instanceof ast_field_expression && !$s->target->is_dynamic_key()
				&& in_array($s->target->type_def(), [type_int64::instance(), type_float64::instance()], true)) {
				$depth = count($this->plan->life->live);
				$this->increment($this->expressions->projection($s->target), $s->operator);
				$this->plan->life->close($this->plan, $depth);
			} elseif ($s::class === ast_update_statement::class) {
				$this->increment($this->plan->address($s->local_def()), $s->operator);
			} elseif ($s instanceof ast_switch_statement) {
				if ($this->dispatch($s)) return true;
			} elseif ($s instanceof ast_foreach_statement && Iteration_Walk::supports($s) && in_array(Native_Layout::collection($s->source_value->type_def()), ['vector_record', 'vector_int64', 'vector_string', 'hash_int64_int64', 'hash_record'], true)) {
				$this->iteration($s);
			} elseif ($s instanceof ast_loop_statement) {
				$this->loop($s);
			} elseif ($s instanceof ast_loop_transfer && isset($this->loops[spl_object_id($s->target)])) {
				if ($s->target instanceof ast_switch_statement) $this->switch_breaks[spl_object_id($s->target)] = true;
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
					} elseif ($v->type_def() === type_string::instance()) {
						Llvm_Strings::consume($this->plan, $this->expressions->operand($v), 'string_print');
					} elseif ($v->type_def() === type_int64::instance()) $this->plan->life->invoke($this->plan, new Plan_Native('print', [$this->expressions->operand($v)]));
					else Function_Plan::unsupported($v);
				}
			} elseif ($s instanceof ast_if_statement) {
				if ($this->branch($s)) return true;
			} else Function_Plan::unsupported($s);
		}
		return false;
	}

	/** Compile constant labels once, retaining source fallthrough and explicit break edges. */
	private function dispatch(ast_switch_statement $statement): bool
	{
		if (!Llvm_Contracts::word($statement->subject->type_def())) Function_Plan::unsupported($statement);
		$value = $this->expressions->operand($statement->subject);
		$id = $this->plan->label_id();
		$default = $end = "switch_end$id";
		$key = spl_object_id($statement);
		$this->loops[$key] = [$end, $end, count($this->plan->life->live)];
		$cases = [];
		foreach ($statement->arms as $index => $arm) {
			$label = "case{$id}_$index";
			if ($arm->condition === null) $default = $label;
			else {
				$constant = $this->expressions->operand($arm->condition);
				if (!preg_match('/^-?[0-9]+$/D', $constant->name)) Function_Plan::unsupported($arm->condition);
				$cases[$constant->name] = $label;
			}
		}
		$this->plan->steps[] = new Plan_Switch($value, $default, $cases);
		$ended = false;
		Switch_Walk::bodies($statement, function(ast_switch_arm $arm, int $index, ?int $next) use ($id, $end, &$ended): void {
			$this->plan->steps[] = new Plan_Label("case{$id}_$index");
			$ended = $this->block($arm->body->statements);
			if (!$ended) $this->plan->steps[] = new Plan_Jump($next === null ? $end : "case{$id}_$next");
		});
		$terminated = $ended && $default !== $end && !isset($this->switch_breaks[$key]);
		unset($this->loops[$key], $this->switch_breaks[$key]);
		if (!$terminated) $this->plan->steps[] = new Plan_Label($end);
		return $terminated;
	}

	/** Read, update and write through the one already-selected integer slot. */
	private function increment(Plan_Value $slot, update_operator $operator): void
	{
		if ($slot->pointee === Plan_Kind::floating) {
			$value = $this->plan->read($slot);
			$next = $this->plan->temporary(Plan_Kind::floating);
			$this->plan->steps[] = new Plan_Binary($next, $operator === update_operator::increment ? 'fadd' : 'fsub', $value, Float_Constant::operand(1.0));
			$this->plan->steps[] = new Plan_Store($next, $slot);
			return;
		}
		$next = $this->plan->temporary(Plan_Kind::integer);
		$op = $operator === update_operator::increment ? 'add' : 'sub';
		$this->plan->steps[] = new Plan_Binary($next, $op, $this->plan->read($slot), new Plan_Value(Plan_Kind::integer, '1'));
		$this->plan->steps[] = new Plan_Store($next, $slot);
	}

	/** Keep the initial limit stable while a borrowed source may shrink or grow in the loop. */
	private function iteration(ast_foreach_statement $loop): void
	{
		$id = $this->plan->label_id();
		$base = count($this->plan->life->live);
		$prefix = Native_Layout::collection($loop->source_value->type_def());
		$select = function(ast_expression $source): Plan_Value {
			if ($source instanceof ast_name_expression && $source->local_binding() !== null) return $this->plan->address($source->local_binding());
			if ($source instanceof ast_field_expression && !$source->is_dynamic_key()) return $this->expressions->projection($source, true);
			$value = $this->expressions->operand($source);
			$this->plan->life->own($value, $this->plan);
			return $value;
		};
		$bind = function(ast_local_binding $binding, bool $declare): Plan_Value {
			if (!$declare) return $this->plan->address($binding);
			$layout = $this->expressions->layout($binding->type_def());
			if ($layout instanceof Native_Layout) {
				$slot = $layout->slot($this->plan);
				$this->plan->steps[] = new Plan_Native($layout->prefix . '_default', [$slot]);
				$this->plan->bind($binding, $slot);
			} elseif ($layout instanceof Plain_Layout) {
				$slot = Record_Values::slot($this->plan, $layout);
				Record_Values::initialize($this->plan, $slot);
				$this->plan->bind($binding, $slot);
				Record_Values::literals($this->plan, $slot);
			} elseif ($layout instanceof Owner_Layout) $this->plan->initialize($binding, new Plan_Value(Plan_Kind::record, 'null', $layout));
			else $this->plan->initialize($binding, new Plan_Value(Plan_Kind::integer, '0'));
			return $this->plan->address($binding);
		};
		$advance = function(Plan_Value $source, ?Plan_Value $key, Plan_Value $value) use ($id, $loop, $prefix): void {
			$position = $this->plan->temporary(Plan_Kind::address);
			$this->plan->slots[] = $position;
			$this->plan->steps[] = new Plan_Store(new Plan_Value(Plan_Kind::integer, '0'), $position);
			$limit = $this->plan->temporary(Plan_Kind::integer);
			$this->plan->life->invoke($this->plan, new Plan_Native($prefix . ($loop->source_value->type_def() instanceof hash_type_definition ? '_limit' : '_size'), [$source], $limit));
			$this->loops[spl_object_id($loop)] = ["advance$id", "done$id", count($this->plan->life->live)];
			$this->plan->steps[] = new Plan_Jump("advance$id");
			$this->plan->steps[] = new Plan_Label("advance$id");
			$test = $this->plan->temporary(Plan_Kind::predicate);
			$args = [$source, $position, $limit];
			if ($source->layout instanceof Record_Collection && $source->layout->keyed) {
				$selected = Record_Values::slot($this->plan, $source->layout->element);
				$args[] = $key ?? new Plan_Value(Plan_Kind::address, 'null');
				$args[] = $selected;
				$operation = 'hash_record_next';
			} elseif ($source->layout instanceof Record_Collection) {
				if ($key === null) {
					$key = $this->plan->temporary(Plan_Kind::address);
					$this->plan->slots[] = $key;
				}
				$args[] = $key;
				$operation = 'vector_record_advance';
			} else {
				if ($key !== null) $args[] = $key;
				$args[] = $value;
				$operation = $prefix . ($key === null ? '_next' : '_key_next');
			}
			$this->plan->life->invoke($this->plan, new Plan_Native($operation, $args, $test));
			$this->plan->steps[] = new Plan_Branch($test, "body$id", "done$id");
			$this->plan->steps[] = new Plan_Label("body$id");
			if (isset($selected)) {
				Llvm_Owners::replace($this->plan, $value, $selected->layout->address_only ? $selected : $this->plan->read($selected));
			} elseif ($source->layout instanceof Record_Collection) {
				$item = Llvm_Vectors::element($this->plan, $source, $this->plan->read($key));
				Llvm_Owners::replace($this->plan, $value, Llvm_Owners::copy($this->plan, $item));
			}
		};
		Iteration_Walk::emit($loop, $select, $bind, $advance, fn(ast_block $body): bool => $this->block($body->statements),
			function(bool $ended) use ($id, $loop, $base): void {
				if (!$ended) $this->plan->steps[] = new Plan_Jump("advance$id");
				unset($this->loops[spl_object_id($loop)]);
				$this->plan->steps[] = new Plan_Label("done$id");
				$this->plan->life->close($this->plan, $base);
			});
	}

	/** Scope header declarations across iterations and bypass the else suite on break. */
	private function loop(ast_loop_statement $loop): void
	{
		$id = $this->plan->label_id();
		$base = count($this->plan->life->live);
		$for = $loop instanceof ast_for_statement;
		if ($for) $this->statements($loop->initializers);
		$continue = $for ? "update$id" : "test$id";
		$exhausted = $loop instanceof ast_while_else_statement ? "else$id" : "done$id";
		$this->loops[spl_object_id($loop)] = [$continue, "done$id", count($this->plan->life->live)];
		$this->plan->steps[] = new Plan_Jump($loop instanceof ast_do_while_statement ? "body$id" : "test$id");
		$this->plan->steps[] = new Plan_Label("test$id");
		if ($for) {
			foreach ($loop->conditions as $i => $condition) {
				if ($i === array_key_last($loop->conditions)) $this->condition($condition, "body$id", $exhausted);
				else $this->discard($condition);
			}
			if (!$loop->conditions) $this->plan->steps[] = new Plan_Jump("body$id");
		} else $this->condition($loop->condition, "body$id", $exhausted);
		$this->plan->steps[] = new Plan_Label("body$id");
		if (!$this->block($loop->body->statements)) $this->plan->steps[] = new Plan_Jump($continue);
		if ($for) {
			$this->plan->steps[] = new Plan_Label($continue);
			$this->block($loop->updates);
			$this->plan->steps[] = new Plan_Jump("test$id");
		}
		unset($this->loops[spl_object_id($loop)]);
		if ($loop instanceof ast_while_else_statement) {
			$this->plan->steps[] = new Plan_Label($exhausted);
			if (!$this->block($loop->otherwise->statements)) $this->plan->steps[] = new Plan_Jump("done$id");
		}
		$this->plan->steps[] = new Plan_Label("done$id");
		$this->plan->life->close($this->plan, $base);
	}

	/** Release a discarded expression at the end of its evaluation. */
	private function discard(ast_expression $expression): void
	{
		$value = $this->expressions->operand($expression);
		if ($value->layout instanceof Native_Layout) $this->plan->steps[] = new Plan_Native($value->layout->drop, [$value]);
		elseif ($value->layout instanceof Owner_Layout || $value->layout?->members) {
			$depth = count($this->plan->life->live);
			Llvm_Owners::stage($this->plan, $value);
			$this->plan->life->close($this->plan, $depth);
		}
	}

	/** Emit a join only when an arm falls through or the final condition can miss. */
	private function branch(ast_if_statement $statement): bool
	{
		$end = 'join' . $this->plan->label_id();
		$open = function(ast_if_arm $arm): int {
			$id = $this->plan->label_id();
			if ($arm->condition !== null) {
				$this->condition($arm->condition, "yes$id", "no$id");
				$this->plan->steps[] = new Plan_Label("yes$id");
			}
			return $id;
		};
		$ended = Conditional_Walk::emit($statement, $open, fn(ast_block $arm): bool => $this->block($arm->statements),
			function(ast_if_arm $arm, int $id, bool $ended) use ($end): void {
				if (!$ended) $this->plan->steps[] = new Plan_Jump($end);
				if ($arm->condition !== null) $this->plan->steps[] = new Plan_Label("no$id");
			});
		if ($statement->arms[array_key_last($statement->arms)]->condition !== null) $this->plan->steps[] = new Plan_Jump($end);
		if (!$ended) $this->plan->steps[] = new Plan_Label($end);
		return $ended;
	}
}
