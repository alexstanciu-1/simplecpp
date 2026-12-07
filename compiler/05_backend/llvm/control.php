<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/comparison.php';
require_once __DIR__ . '/boxed.php';

/** Own statement sequencing, loop destinations and short-circuit edges. */
final class Llvm_Control
{
	/** PROPERTIES */
	/** @var array<int,array{string,string,int}> Continue and break labels. */
	private array $loops = [];
	/** @var array<int,bool> Switches with emitted breaks. */
	private array $switch_breaks = [];
	/** @var array<int,Plan_Value> Original caught values, independent of mutable handler bindings. */
	private array $caught = [];

	/** @var list<array{ast_try_statement,int,?Root_Handler}> Lexical finalizers enclosing the current statement. */
	private array $finalizers = [];

	/** CONSTRUCTOR */
	public function __construct(private Function_Plan $plan, private Llvm_Expressions $expressions)
	{
	}

	/** METHODS */

	/** A lazy operand is planned on its own edge. */
	public function condition(ast_expression $expression, string $yes, string $no): void
	{
		if ($expression instanceof ast_binary_expression && $expression->operator->membership()) {
			Llvm_Comparison::membership($this->plan, $this->expressions, $expression, $yes, $no);
			return;
		}
		if ($expression instanceof ast_comparison_chain) {
			Llvm_Comparison::chain($this->plan, $this->expressions, $expression, $yes, $no);
			return;
		}
		if ($expression instanceof ast_not_expression) {
			$this->condition($expression->operand, $no, $yes);
			return;
		}
		if ($expression instanceof ast_key_comparison && $expression->tests_key()) {
			$present = Llvm_Boxed::present($this->plan, $this->expressions, $expression->left);
			$missing = $expression->operator === binary_operator::identical;
			$this->plan->steps[] = new Plan_Branch($present, $missing ? $no : $yes, $missing ? $yes : $no);
			return;
		}
		if ($expression instanceof ast_binary_expression && $expression->execution_type() === type_string::instance()
			&& in_array($expression->operator, [binary_operator::less, binary_operator::greater, binary_operator::less_equal, binary_operator::greater_equal], true)) {
			$order = $this->expressions->comparison($expression, 'string_order', Plan_Kind::integer);
			$test = $this->expressions->calculate($expression, $expression->operator, Plan_Kind::predicate, $order, new Plan_Value(Plan_Kind::integer, '0'));
			$this->plan->steps[] = new Plan_Branch($test, $yes, $no);
			return;
		}
		if ($expression instanceof ast_binary_expression && ($box = $expression->execution_type()) instanceof boxed_type_definition && $box->python_equality($expression)) {
			$test = $this->expressions->comparison($expression, $box->name . '_python_equal');
			$equal = $expression->operator === binary_operator::equal;
			$this->plan->steps[] = new Plan_Branch($test, $equal ? $yes : $no, $equal ? $no : $yes);
			return;
		}
		if ($expression instanceof ast_binary_expression && in_array($expression->operator, [binary_operator::identical, binary_operator::not_identical, binary_operator::equal, binary_operator::not_equal], true)) {
			[$a, $b] = [$expression->left, $expression->right];
			if (in_array($expression->operator, [binary_operator::identical, binary_operator::not_identical], true)
				&& ($test = Llvm_Comparison::identical($this->plan, $this->expressions, $expression)) !== null) {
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
		if (($owner->type_def() instanceof record_handle_definition || $owner->type_def() instanceof integer_owner_type)
			&& (($layout = $this->expressions->layout($owner->type_def())) instanceof Owner_Layout || $layout instanceof Native_Layout)) {
			$depth = count($this->plan->life->live);
			if ($owner instanceof ast_name_expression && $owner->local_binding() !== null) $slot = $this->plan->address($owner->local_binding());
			elseif ($owner instanceof ast_field_expression && !$owner->is_dynamic_key()) $slot = $this->expressions->projection($owner);
			else $slot = Llvm_Owners::stage($this->plan, $this->expressions->operand($owner));
			$value = $layout instanceof Native_Layout ? $slot : $this->plan->read($slot);
			$test = $this->plan->temporary(Plan_Kind::predicate);
			$this->plan->steps[] = new Plan_Native($layout instanceof Native_Layout ? $layout->prefix . '_present' : 'present', [$value], $test);
			$this->plan->life->close($this->plan, $depth);
			$this->plan->steps[] = new Plan_Branch($test, $yes, $no);
			return;
		}
		if ($owner->type_def() instanceof owned_callable_type) {
			$depth = count($this->plan->life->live);
			if ($owner instanceof ast_name_expression && $owner->local_binding() !== null) $slot = $this->plan->address($owner->local_binding());
			else {
				$slot = $this->expressions->operand($owner);
				$this->plan->life->own($slot, $this->plan);
			}
			$test = $this->plan->temporary(Plan_Kind::predicate);
			$this->plan->steps[] = new Plan_Native('callable_present', [$slot], $test);
			$this->plan->life->close($this->plan, $depth);
			$this->plan->steps[] = new Plan_Branch($test, $yes, $no);
			return;
		}
		if ($expression instanceof ast_isset_expression) {
			if (Native_Layout::carrier($owner->type_def()) === null) Function_Plan::unsupported($expression);
			$this->plan->steps[] = new Plan_Branch($this->expressions->inspect_carrier($owner, true), $yes, $no);
			return;
		}
		if (in_array($expression->type_def(), [type_float64::instance(), type_string::instance()], true)) {
			$depth = count($this->plan->life->live);
			$value = $this->expressions->operand($expression);
			$test = Llvm_Selection::truth($this->plan, $value);
			if ($value->layout instanceof String_Layout) {
				$this->plan->life->own($value, $this->plan);
				$this->plan->life->close($this->plan, $depth);
			}
			$this->plan->steps[] = new Plan_Branch($test, $yes, $no);
			return;
		}
		if (!$expression instanceof ast_binary_expression || $expression->operator === binary_operator::coalesce || $expression->type_def() === type_int64::instance()) {
			if ($expression->type_def() !== type_bool::instance() && $expression->type_def() !== type_int64::instance()) Function_Plan::unsupported($expression);
			$value = $this->expressions->operand($expression);
			$test = Llvm_Selection::truth($this->plan, $value);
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
			if ($s instanceof ast_rethrow_statement) {
				[$arm] = Rethrow_Source::locate($s);
				$error = $this->caught[spl_object_id($arm)];
				$this->plan->life->invoke($this->plan, new Plan_Native('exception_raise', [$error]));
				$this->plan->steps[] = new Plan_Unreachable();
				return true;
			}
			if ($s instanceof ast_throw_statement) {
				$source = $s->operation->operand;
				$error = $this->expressions->converted($source, $s->operation->conversion, $this->expressions->layout(type_registry::exception()));
				$this->plan->life->own($error, $this->plan);
				$this->plan->life->invoke($this->plan, new Plan_Native('exception_raise', [$error]));
				$this->plan->steps[] = new Plan_Unreachable();
				return true;
			}
			if ($s instanceof ast_return_statement) {
				$value = $this->return_value($s);
				$this->exit_scopes(null, $value);
				return true;
			}
			if ($s::class === ast_local_declaration::class && $s->type_def() instanceof lambda_type_definition && $s->initializer instanceof ast_lambda_expression) {
				$this->expressions->capture_lambda($s);
				continue;
			}
			if ($s instanceof ast_local_alias) {
				if ($s->initializer instanceof ast_call_expression) $this->expressions->reference($s->initializer);
				continue;
			}
			if ($s::class === ast_local_declaration::class && (Plan_Kind::scalar($s->type_def()) !== Plan_Kind::integer || Llvm_Contracts::word($s->type_def()) || Native_Layout::managed($s->type_def()) || Native_Layout::collection($s->type_def()) !== null || $s->type_def() instanceof record_handle_definition || $s->type_def() instanceof owned_callable_type || $s->type_def() instanceof integer_owner_type || $s->type_def() instanceof record_type_definition)) {
				// A fresh indirect result already has a unique destination. Bind it as the local.
				$input = $this->expressions->to_type($s->initializer, $s->initialization(), $s->type_def(), true);
				if ($input->kind === Plan_Kind::address) $this->plan->bind($s, $input);
				else $this->plan->initialize($s, $input);
			} elseif ($s instanceof ast_assignment_statement && $s->operator === binary_operator::coalesce
				&& ($s::class === ast_assignment_statement::class || ($s instanceof ast_property_compound && $s->target instanceof ast_field_expression
					&& !$s->target->is_dynamic_key() && $s->target->key_write_root === null))) {
				Llvm_Selection::assign_if_absent($this->plan, $this->expressions, $s);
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
				} else {
					$value = $s->operator === null ? $this->expressions->to_type($s->value, $s->conversion(), type_string::instance()) : $this->expressions->operand($s->value);
					Llvm_Strings::consume($this->plan, $value, $op, $slot);
				}
			} elseif ($s::class === ast_assignment_statement::class && $s->operator === null) {
				$value = $this->expressions->to_type($s->value, $s->conversion(), $s->local_def()->type_def());
				Llvm_Owners::replace($this->plan, $this->plan->address($s->local_def()), $value);
			} elseif (($s::class === ast_assignment_statement::class || ($s instanceof ast_property_compound
				&& ($s->target instanceof ast_name_expression || ($s->target instanceof ast_field_expression && !$s->target->is_dynamic_key() && $s->target->key_write_root === null))))
				&& $s->calculates_value() && in_array($s->execution_type(), [type_int64::instance(), type_float64::instance()], true)
				&& (($s->left_conversion() | $s->write_back()) === value_conversion::identity
					|| ($s->left_conversion() === value_conversion::integer_widen && in_array($s->write_back(), [value_conversion::integer_proven, value_conversion::integer_checked], true)))) {
				$depth = count($this->plan->life->live);
				$slot = $s instanceof ast_property_compound ? ($s->target instanceof ast_name_expression ? $this->expressions->global_place($s->target)
					: $this->expressions->projection($s->target, true)) : $this->plan->address($s->local_def());
				$old = $this->plan->read($slot);
				if ($s->left_conversion() === value_conversion::integer_widen) {
					if (!in_array($old->kind, [Plan_Kind::uint8, Plan_Kind::uint32], true)) Function_Plan::unsupported($s);
					$wide = $this->plan->temporary(Plan_Kind::integer);
					$this->plan->steps[] = new Plan_Unary($wide, 'zext', $old);
					$old = $wide;
				}
				$right = $this->expressions->converted($s->value, $s->conversion(), null, scalar: $old->kind);
				$value = $old->kind === Plan_Kind::floating
					? Llvm_Floating::calculate($this->plan, $s, $s->operator, $old->kind, $old, $right)
					: $this->expressions->calculate($s, $s->operator, $old->kind, $old, $right);
				if ($s->write_back() !== value_conversion::identity) $value = $this->expressions->narrow_integer($value, $slot->pointee, $s->write_back());
				$this->plan->steps[] = new Plan_Store($value, $slot);
				$this->plan->life->close($this->plan, $depth);
			} elseif ($s instanceof ast_field_assignment && $s->target instanceof ast_name_expression) {
				$slot = $this->expressions->global_place($s->target);
				$value = $this->expressions->to_type($s->value, $s->conversion, $s->target->type_def());
				Llvm_Owners::replace($this->plan, $slot, $value);
			} elseif ($s instanceof ast_field_assignment && $s->target instanceof ast_field_expression && $s->target->is_dynamic_key()) {
				Llvm_Boxed::store($this->plan, $this->expressions, $s);
			} elseif ($s instanceof ast_field_assignment && $s->target instanceof ast_field_expression) {
				$depth = count($this->plan->life->live);
				if ($s->retain_selected_owner) {
					Selected_Field_Write::emit($s, fn(ast_field_expression $field) => $this->expressions->projection($field, true),
						$this->expressions->to_type(...), fn(Plan_Value $slot, Plan_Value $value) => Llvm_Owners::replace($this->plan, $slot, $value));
				} else {
					$value = $this->expressions->to_type($s->value, $s->conversion, $s->target->type_def());
					$capture = count($this->plan->life->live);
					if ($value->layout instanceof Owner_Layout || $value->kind === Plan_Kind::address) Llvm_Owners::stage($this->plan, $value);
					$receiver = count($this->plan->life->live);
					$slot = $this->expressions->projection($s->target);
					Llvm_Owners::replace($this->plan, $slot, $value);
					$this->plan->life->close($this->plan, $receiver);
					$this->plan->life->close($this->plan, $capture, false);
				}
				$this->plan->life->close($this->plan, $depth);
			} elseif ($s instanceof ast_index_assignment && $s->receiver->type_def() === type_string::instance()) {
				Llvm_Strings::index($this->plan, $this->expressions, $s);
			} elseif (($s instanceof ast_append_statement || $s instanceof ast_index_assignment)
				&& $s->receiver->type_def() instanceof boxed_type_definition && $s->source()->flavor !== flavor::python) {
				Llvm_Boxed::store($this->plan, $this->expressions, $s);
			} elseif (($s instanceof ast_append_statement || $s instanceof ast_index_assignment) && ($s->receiver instanceof ast_name_expression || $s->receiver instanceof ast_field_expression)
				&& Native_Layout::collection($s->receiver->type_def()) !== null) {
				$depth = count($this->plan->life->live);
				$target = $s->receiver instanceof ast_field_expression ? $this->expressions->projection($s->receiver, true) : $this->plan->address($s->receiver->local_binding());
				Llvm_Vectors::write($this->plan, $this->expressions, $s->receiver->type_def(), $target,
					$s->value, $s->conversion(), $s instanceof ast_index_assignment ? $s->index : null);
				$this->plan->life->close($this->plan, $depth);
			} elseif ($s instanceof ast_call_statement || $s instanceof ast_discard_statement) {
				$this->expressions->discard($s->value);
			} elseif ($s instanceof ast_reset_statement) {
				Llvm_Owners::reset($this->plan, $s);
			} elseif ($s instanceof ast_index_compound && $s->operator === binary_operator::coalesce) {
				if ($s->target->receiver->type_def() instanceof boxed_type_definition) Llvm_Boxed::assign_if_absent($this->plan, $this->expressions, $s);
				else Llvm_Vectors::assign_if_absent($this->plan, $this->expressions, $s);
			} elseif (($s instanceof ast_index_compound || $s instanceof ast_index_update || (($s instanceof ast_property_compound || $s instanceof ast_property_update)
				&& $s->target instanceof ast_field_expression && $s->target->is_dynamic_key())) && $s->target->receiver->type_def() instanceof boxed_type_definition
				&& $s->operator !== binary_operator::coalesce) {
				Llvm_Boxed::mutate($this->plan, $this->expressions, $s);
			} elseif ($s instanceof ast_index_compound && $s->calculates_value()) {
				Llvm_Vectors::compound($this->plan, $this->expressions, $s);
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
			} elseif ($s instanceof ast_property_update && ($s->target instanceof ast_name_expression || ($s->target instanceof ast_field_expression && !$s->target->is_dynamic_key()))
				&& in_array($s->target->type_def(), [type_int64::instance(), type_float64::instance(), type_uint32::instance()], true)) {
				$depth = count($this->plan->life->live);
				$slot = $s->target instanceof ast_name_expression ? $this->expressions->global_place($s->target) : $this->expressions->projection($s->target);
				$this->increment($slot, $s->operator);
				$this->plan->life->close($this->plan, $depth);
			} elseif ($s::class === ast_update_statement::class) {
				$this->increment($this->plan->address($s->local_def()), $s->operator);
			} elseif ($s instanceof ast_switch_statement) {
				if ($this->dispatch($s)) return true;
			} elseif ($s instanceof ast_foreach_statement && Iteration_Walk::supports($s,
				in_array(Native_Layout::collection($s->source_value->type_def()), ['vector_record', 'vector_int64', 'vector_float64', 'vector_string', 'hash_int64_int64'], true)) && in_array(Native_Layout::collection($s->source_value->type_def()), ['vector_record', 'vector_int64', 'vector_string', 'vector_bool_t', 'vector_float64', 'hash_int64_int64', 'hash_record'], true)) {
				$this->iteration($s);
			} elseif ($s instanceof ast_loop_statement) {
				$this->loop($s);
			} elseif ($s instanceof ast_loop_transfer && isset($this->loops[spl_object_id($s->target)])) {
				if ($s->target instanceof ast_switch_statement) $this->switch_breaks[spl_object_id($s->target)] = true;
				$this->exit_scopes($s, null);
				return true;
			} elseif ($s instanceof ast_block_statement) {
				if ($this->block($s->body->statements)) return true;
			} elseif ($s instanceof ast_echo_statement) {
				foreach ($s->values as $v) {
					$base = count($this->plan->life->live);
					if ($v instanceof ast_string_expression) {
						$name = 'bytes_' . hash('sha256', $v->bytes());
						$this->plan->literals[$name] = $v->bytes();
						$this->plan->life->invoke($this->plan, new Plan_Native('bytes', [new Plan_Value(Plan_Kind::address, '@' . $name), new Plan_Value(Plan_Kind::integer, (string)strlen($v->bytes()))]));
					} elseif ($v->type_def() === type_string::instance()) {
						Llvm_Strings::consume($this->plan, $this->expressions->echo_operand($v), 'string_print');
					} elseif (in_array($v->type_def(), [type_uint8::instance(), type_uint32::instance()], true)) {
						$wide = $this->expressions->converted($v, value_conversion::integer_widen, null, scalar: Plan_Kind::integer);
						$this->plan->life->invoke($this->plan, new Plan_Native('print', [$wide]));
					} elseif (in_array($v->type_def(), [type_bool::instance(), type_float64::instance(), type_int64::instance()], true)) {
						$operation = match ($v->type_def()) {
							type_bool::instance() => 'print_bool', type_float64::instance() => 'print_float', default => 'print',
						};
						$this->plan->life->invoke($this->plan, new Plan_Native($operation, [$this->expressions->echo_operand($v)]));
					}
					else Function_Plan::unsupported($v);
					$this->plan->life->close($this->plan, $base);
				}
			} elseif ($s instanceof ast_try_statement) {
				if ($this->protected_block($s)) return true;
			} elseif ($s instanceof ast_if_statement) {
				if ($this->branch($s)) return true;
			} else Function_Plan::unsupported($s);
		}
		return false;
	}

	/** Run each exited finalizer with the return value protected and the original lexical handler restored. */
	private function exit_scopes(?ast_loop_transfer $transfer, ?Plan_Value $value): void
	{
		$life = $this->plan->life;
		$live = $life->live;
		$handler = $life->handler;
		$regions = $this->finalizers;
		$ended = false;
		while ($this->finalizers) {
			[$syntax, $base, $outer] = end($this->finalizers);
			if ($transfer !== null) {
				for ($p = $transfer->target; $p !== null; $p = $p->parent) {
					if ($p === $syntax) break 2;
				}
			}
			array_pop($this->finalizers);
			$life->close($this->plan, $base);
			$life->handler = $outer;
			if ($value?->layout !== null) Llvm_Owners::stage($this->plan, $value);
			$ended = $this->block($syntax->finalizer->statements);
			$life->close($this->plan, $base, false);
			if ($ended) break;
		}
		if (!$ended && $transfer !== null) {
			[$continue, $done, $depth] = $this->loops[spl_object_id($transfer->target)];
			$life->close($this->plan, $depth, true, false);
			$this->plan->steps[] = new Plan_Jump($transfer instanceof ast_continue_statement ? $continue : $done);
		} elseif (!$ended) {
			if (!$this->plan->abi->result->reference && $value->layout instanceof Plain_Layout && $value->layout->address_only) Record_Values::transfer($this->plan, new Plan_Value(Plan_Kind::address, '%out', $value->layout), $value, true);
			$life->close($this->plan, 0, true, false);
			$this->plan->steps[] = new Plan_Return($value);
		}
		$this->finalizers = $regions;
		$life->handler = $handler;
		$life->live = $live;
	}

	/** An expression lambda returns through the same cleanup edges as a statement body. */
	public function return_expression(ast_lambda_expression $lambda): void
	{
		$value = $lambda->returns_reference ? $this->expressions->reference($lambda->body)
			: $this->expressions->to_type($lambda->body, $lambda->conversion, $lambda->return_type_def());
		$this->exit_scopes(null, $value);
	}

	/** Returning an owned collection local transfers its buffer. A finalizer can still observe the original. */
	private function return_value(ast_return_statement $statement): Plan_Value
	{
		$source = $statement->value;
		if ($source === null) return new Plan_Value(Plan_Kind::integer, '0');
		$conversion = $this->plan->name === 'scalar_entry' ? value_conversion::identity : $statement->conversion();
		$result = $this->plan->abi->result;
		if ($result->reference) return $this->expressions->reference($source);
		if (!$this->finalizers && $conversion === value_conversion::identity && Native_Layout::collection($source->type_def()) !== null) {
			if ($source instanceof ast_match_expression) return Llvm_Selection::matched($this->plan, $this->expressions, $source, $result->layout, true);
			$value = Llvm_Vectors::take_local($this->plan, $source, $result->layout);
			if ($value !== null) return $value;
		}
		return $this->expressions->to_type($source, $conversion, $this->plan->return_type);
	}

	/** The catch binding owns a copy after the native catch has ended. */
	private function protected_block(ast_try_statement $statement): bool
	{
		if ($statement->finalizer !== null) return $this->finalized_block($statement);
		return $this->catch_block($statement);
	}

	/** Keep native and language failures alive while executing the lexical finalizer. */
	private function finalized_block(ast_try_statement $statement): bool
	{
		$life = $this->plan->life;
		$base = count($life->live);
		$pending = (new Native_Layout('pending', 8))->slot($this->plan);
		$this->plan->steps[] = new Plan_Native('pending_default', [$pending]);
		$life->own($pending, $this->plan);
		$outer = $life->handler;
		$label = 'finally' . $this->plan->label_id();
		$life->handler = new Root_Handler($label, count($life->live), $pending);
		$this->finalizers[] = [$statement, $base, $outer];
		$ended = $statement->handlers ? $this->catch_block($statement) : $this->block($statement->body->statements);
		array_pop($this->finalizers);
		$life->handler = $outer;
		if (!$ended) $this->plan->steps[] = new Plan_Jump($label);
		$this->plan->steps[] = new Plan_Label($label);
		$final = $this->block($statement->finalizer->statements);
		if (!$final) $life->invoke($this->plan, new Plan_Native('pending_replay', [$pending]));
		$life->close($this->plan, $base, !$final);
		if ($ended && !$final) $this->plan->steps[] = new Plan_Unreachable();
		return $final || $ended;
	}

	/** Dispatch a root language exception after unwinding locals from the protected body. */
	private function catch_block(ast_try_statement $statement): bool
	{
		if ($statement->suspending_handlers) Function_Plan::unsupported($statement);
		$life = $this->plan->life;
		$depth = count($life->live);
		$id = $this->plan->label_id();
		$slot = $this->expressions->layout(type_registry::exception())->slot($this->plan);
		$outer = $life->handler;
		$life->handler = new Root_Handler("caught$id", $depth, $slot, $outer?->binding->layout->prefix === 'pending' ? $outer : $outer?->native);
		$ended = $this->block($statement->body->statements);
		$life->handler = $outer;
		if (!$ended) $this->plan->steps[] = new Plan_Jump("after_try$id");
		$this->plan->steps[] = new Plan_Label("caught$id");
		$life->own($slot, $this->plan);
		$matched_root = Catch_Selection::walk($statement, function(ast_catch_clause $arm, int $index, type_definition $type, bool $is_root) use ($slot, $life, $depth, $id, &$ended): void {
			if ($is_root) {
				$this->plan->bind($arm->binding, Llvm_Owners::copy($this->plan, $slot));
			} elseif ($type instanceof shared_record_type_definition && $type->payload->exception_descendant()) {
				$value = $this->plan->temporary(Plan_Kind::record, $this->expressions->layout($type));
				$key = Llvm_Owners::type_key($this->plan, $type->payload, false);
				$this->plan->steps[] = new Plan_Native('exception_match', [$slot, $key], $value);
				$test = $this->plan->temporary(Plan_Kind::predicate);
				$this->plan->steps[] = new Plan_Native('present', [$value], $test);
				$this->plan->steps[] = new Plan_Branch($test, "arm{$id}_$index", "miss{$id}_$index");
				$this->plan->steps[] = new Plan_Label("arm{$id}_$index");
				$this->plan->initialize($arm->binding, $value);
			} else Function_Plan::unsupported($arm);
			$this->caught[spl_object_id($arm)] = $slot;
			$arm_ended = $this->block($arm->body->statements);
			unset($this->caught[spl_object_id($arm)]);
			$life->close($this->plan, $depth + 1, !$arm_ended);
			if (!$arm_ended) {
				$ended = false;
				$life->close($this->plan, $depth, true, false);
				$this->plan->steps[] = new Plan_Jump("after_try$id");
			}
			if (!$is_root) $this->plan->steps[] = new Plan_Label("miss{$id}_$index");
		});
		if (!$matched_root) {
			$life->invoke($this->plan, new Plan_Native('exception_raise', [$slot]));
			$this->plan->steps[] = new Plan_Unreachable();
		}
		$life->close($this->plan, $depth, false);
		if ($ended) return true;
		$this->plan->steps[] = new Plan_Label("after_try$id");
		return false;
	}

	/** Compile constant labels once, retaining source fallthrough and explicit break edges. */
	private function dispatch(ast_switch_statement $statement): bool
	{
		$id = $this->plan->label_id();
		$default = $end = "switch_end$id";
		foreach ($statement->arms as $index => $arm) {
			if ($arm->condition === null) $default = "case{$id}_$index";
		}
		$key = spl_object_id($statement);
		$this->loops[$key] = [$end, $end, count($this->plan->life->live)];
		$this->labels($statement, $id, $default);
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

	/** Dispatch a constant subject into the lexical arm labels shared by switch and match. */
	public function labels(ast_switch_statement|ast_match_expression $statement, int $id, string $default): void
	{
		$type = $statement->subject->type_def();
		$payload = $type->dispatch_label_type();
		$bytes = $payload === type_string::instance();
		if (!$bytes && $payload !== type_uint32::instance() && !Llvm_Contracts::word($payload)) Function_Plan::unsupported($statement);
		$value = $this->expressions->operand($statement->subject);
		if ($payload !== $type) {
			if (Native_Layout::carrier($type) === null) Function_Plan::unsupported($statement->subject);
			$value = $this->dispatch_payload($value, $payload, $id, $default);
		}
		$cases = [];
		foreach ($statement->arms as $index => $arm) {
			$label = "case{$id}_$index";
			$conditions = $arm instanceof ast_match_arm ? $arm->labels : ($arm->condition === null ? [] : [$arm->condition]);
			foreach ($conditions as $position => $condition) {
				if ($bytes) {
					$text = constant_dispatch::string_label_bytes($condition);
					$name = 'bytes_' . hash('sha256', $text);
					$this->plan->literals[$name] = $text;
					$test = $this->plan->temporary(Plan_Kind::predicate);
					$this->plan->steps[] = new Plan_Native('string_equal_bytes', [$value, new Plan_Value(Plan_Kind::address, '@' . $name),
						new Plan_Value(Plan_Kind::integer, (string)strlen($text))], $test);
					$this->plan->steps[] = new Plan_Branch($test, "hit{$id}_{$index}_$position", "test{$id}_{$index}_$position");
					$this->plan->steps[] = new Plan_Label("hit{$id}_{$index}_$position");
					$this->plan->steps[] = new Plan_Native('string_drop', [$value]);
					$this->plan->steps[] = new Plan_Jump($label);
					$this->plan->steps[] = new Plan_Label("test{$id}_{$index}_$position");
				} elseif ($payload->constant_dispatch() === constant_dispatch::integer_switch) {
					$constant = constant_dispatch::integer_label($condition);
					if ($constant === null) Function_Plan::unsupported($condition);
					$cases[$constant] = $label;
				} else {
					$constant = $this->expressions->operand($condition);
					if (!preg_match('/^-?[0-9]+$/D', $constant->name)) Function_Plan::unsupported($condition);
					$cases[$constant->name] = $label;
				}
			}
		}
		if ($bytes) {
			$this->plan->steps[] = new Plan_Native('string_drop', [$value]);
			$this->plan->steps[] = new Plan_Jump($default);
		} else $this->plan->steps[] = new Plan_Switch($value, $default, $cases);
	}

	/** An absent wrapper enters default directly. A successful extraction owns the dispatch value. */
	private function dispatch_payload(Plan_Value $carrier, type_definition $type, int $id, string $default): Plan_Value
	{
		$plan = $this->plan;
		$depth = count($plan->life->live);
		$plan->life->own($carrier, $plan);
		$present = $plan->temporary(Plan_Kind::predicate);
		$plan->steps[] = new Plan_Native($carrier->layout->prefix . '_present', [$carrier], $present);
		$plan->steps[] = new Plan_Branch($present, "payload$id", "absent$id");
		$plan->steps[] = new Plan_Label("absent$id");
		$plan->life->close($plan, $depth, true, false);
		$plan->steps[] = new Plan_Jump($default);
		$plan->steps[] = new Plan_Label("payload$id");
		$op = $carrier->layout->prefix . '_get';
		if ($type === type_string::instance()) {
			$value = $this->expressions->layout($type)->slot($plan);
			$plan->life->invoke($plan, new Plan_Native($op, [$value, $carrier]));
		} else {
			$value = $plan->temporary(Plan_Kind::integer);
			$plan->life->invoke($plan, new Plan_Native($op, [$carrier], $value));
		}
		$plan->life->close($plan, $depth);
		return $value;
	}

	/** Read, update and write through the one already-selected integer slot. */
	private function increment(Plan_Value $slot, update_operator $operator): void
	{
		if ($slot->pointee === Plan_Kind::uint32) {
			$value = $this->plan->read($slot);
			$next = $this->plan->temporary(Plan_Kind::uint32);
			$this->plan->steps[] = new Plan_Binary($next, $operator === update_operator::increment ? 'add' : 'sub', $value, new Plan_Value(Plan_Kind::uint32, '1'));
			$this->plan->steps[] = new Plan_Store($next, $slot);
			return;
		}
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
			if ($binding instanceof ast_writable_element) {
				$slot = $this->plan->temporary(Plan_Kind::address, $layout, Plan_Kind::scalar($binding->type_def()));
				$this->plan->bind($binding, $slot, borrow: true);
				return $slot;
			}
			if ($layout instanceof Native_Layout) {
				$slot = $layout->slot($this->plan);
				$layout->initialize($this->plan, $slot);
				$this->plan->bind($binding, $slot);
			} elseif ($layout instanceof Plain_Layout) {
				$slot = Record_Values::slot($this->plan, $layout);
				Record_Values::initialize($this->plan, $slot);
				$this->plan->bind($binding, $slot);
			} elseif ($layout instanceof Owner_Layout) $this->plan->initialize($binding, new Plan_Value(Plan_Kind::record, 'null', $layout));
			else $this->plan->initialize($binding, $binding->type_def() === type_float64::instance() ? Float_Constant::operand(0.0) : new Plan_Value(Plan_Kind::integer, '0'));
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
				$selected = $this->plan->temporary(Plan_Kind::address, $source->layout->element);
				$this->plan->slots[] = $selected;
				$args[] = $key ?? new Plan_Value(Plan_Kind::address, 'null');
				$args[] = $selected;
				$operation = $source->layout->keyed_operation('next');
			} elseif ($source->layout instanceof Record_Collection || $loop->value instanceof ast_writable_element) {
				if ($key === null) {
					$key = $this->plan->temporary(Plan_Kind::address);
					$this->plan->slots[] = $key;
				}
				$args[] = $key;
				$operation = $prefix . '_advance';
			} else {
				if ($key !== null) $args[] = $key;
				$args[] = $value;
				$operation = $prefix . ($key === null ? '_next' : '_key_next');
			}
			$this->plan->life->invoke($this->plan, new Plan_Native($operation, $args, $test));
			$this->plan->steps[] = new Plan_Branch($test, "body$id", "done$id");
			$this->plan->steps[] = new Plan_Label("body$id");
			if ($loop->value instanceof ast_writable_element) {
				$index = $this->plan->read($prefix === 'hash_int64_int64' ? $position : $key);
				$arguments = [$source, $index];
				$op = $prefix === 'hash_int64_int64' ? 'hash_int64_int64_iteration_slot' : $prefix . '_slot';
				if ($source->layout instanceof Record_Collection) {
					$op = 'vector_record_at';
					$arguments[] = new Plan_Value(Plan_Kind::integer, (string)$value->layout->bytes);
				}
				$this->plan->life->invoke($this->plan, new Plan_Native($op, $arguments, $value));
			} elseif (isset($selected)) {
				Llvm_Owners::replace($this->plan, $value, $selected->layout instanceof Plain_Layout && $selected->layout->address_only ? $selected : $this->plan->read($selected));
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
				else $this->expressions->discard($condition);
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
