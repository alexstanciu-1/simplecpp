<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Select the equality operation and preserve the two operand lifetimes through evaluation. */
final class Llvm_Comparison
{
	/** Borrow a collection through the scan. A projected field pins its receiver across that scan. */
	private static function collection(Function_Plan $plan, Llvm_Expressions $expr, ast_expression $input): Plan_Value
	{
		if ($input instanceof ast_field_expression && !$input->is_dynamic_key()) return $expr->projection($input, true);
		if ($input instanceof ast_name_expression && $input->local_binding() !== null) return $plan->address($input->local_binding());
		$value = $expr->operand($input);
		$plan->life->own($value, $plan);
		return $value;
	}

	/** Scan using the prepared collection kind and an already captured needle. */
	private static function contains(Function_Plan $plan, ast_binary_expression $link, Plan_Value $collection, ?Plan_Value $key): Plan_Value
	{
		$type = $link->right->type_def();
		$needle = $link->left->type_def();
		$layout = $collection->layout;
		if ($type instanceof vector_type_definition && !$type->membership_can_match($needle)) return new Plan_Value(Plan_Kind::predicate, 'false');
		if ($type instanceof boxed_type_definition) {
			if ($needle !== $type) {
				$key = Llvm_Boxed::pack($plan, $layout, $needle->scalar_kind(), $key);
				$plan->life->own($key, $plan);
			}
			$op = $layout->prefix . '_python_contains';
		} elseif ($type instanceof hash_type_definition && $layout instanceof Native_Layout) {
			$op = $layout instanceof Record_Collection ? $layout->keyed_operation('has') : $layout->prefix . '_has';
			$result = $plan->temporary(Plan_Kind::integer);
			$plan->life->invoke($plan, new Plan_Native($op, [$collection, $key], $result));
			return Llvm_Selection::truth($plan, $result);
		} elseif ($layout instanceof Record_Collection && !$layout->keyed && $layout->element instanceof Owner_Layout
			&& $type->element_type instanceof shared_record_type_definition) {
			$key ??= new Plan_Value(Plan_Kind::record, 'null', $layout->element);
			$op = 'vector_record_contains_owner';
		} elseif ((in_array($layout->prefix, ['vector_int64', 'vector_float64', 'vector_bool_t'], true) && in_array($needle, [type_int64::instance(), type_float64::instance(), type_bool::instance()], true))
			|| ($layout->prefix === 'vector_string' && $needle === type_string::instance())) {
			$op = $layout->prefix . '_contains_' . $needle->name;
		} else Function_Plan::unsupported($link);
		$result = $plan->temporary(Plan_Kind::predicate);
		$plan->life->invoke($plan, new Plan_Native($op, [$collection, $key], $result));
		return $result;
	}

	/** Close captured-key temporaries before the selected arm; direct operands can span the whole ternary. */
	public static function membership(Function_Plan $plan, Llvm_Expressions $expr, ast_binary_expression $link, string $yes, string $no, bool $through_arm = false): void
	{
		$depth = count($plan->life->live);
		Membership_Walk::emit($link, static function(ast_expression $input) use ($plan, $expr): ?Plan_Value {
			if ($input instanceof ast_keyword_expression && $input->type_def() === type_null::instance()) return null;
			$key = $expr->operand($input);
			if ($key->layout instanceof Owner_Layout) Llvm_Owners::stage($plan, $key);
			else $plan->life->own($key, $plan);
			return $key;
		}, static fn(ast_expression $input): Plan_Value => self::collection($plan, $expr, $input),
			static function(?Plan_Value $key, Plan_Value $collection, bool $capture) use ($plan, $link, $through_arm, $depth, $yes, $no): void {
				$test = self::contains($plan, $link, $collection, $key);
				if (!$through_arm || $capture) $plan->life->close($plan, $depth);
				$positive = $link->operator === binary_operator::key_in;
				$plan->steps[] = new Plan_Branch($test, $positive ? $yes : $no, $positive ? $no : $yes);
			});
	}

	/** Each scalar snapshot survives replacement of its source. Receiver temporaries end at capture. */
	public static function chain(Function_Plan $plan, Llvm_Expressions $expr, ast_comparison_chain $chain, string $yes, string $no): void
	{
		$depth = count($plan->life->live);
		Comparison_Chain::emit($chain, static function(ast_expression $input, int $i, bool $direct) use ($plan, $expr): Plan_Value {
			if ($direct) return self::collection($plan, $expr, $input);
			if (!$input->type_def() instanceof boxed_type_definition && !in_array($input->type_def(), [type_int64::instance(), type_bool::instance(), type_float64::instance(), type_string::instance()], true)) Function_Plan::unsupported($input);
			$before = count($plan->life->live);
			$value = $expr->operand($input);
			$plan->life->close($plan, $before);
			$plan->life->own($value, $plan);
			return $value;
		}, static function(ast_binary_expression $link, Plan_Value $left, Plan_Value $right, bool $final) use ($plan, $expr, $depth, $yes, $no): void {
			$type = $link->execution_type();
			if ($link->peer_equality !== null) Function_Plan::unsupported($link);
			$layout = $type instanceof boxed_type_definition ? $expr->layout($type) : null;
			$left = self::chain_conversion($plan, $link->left, $left, $link->left_conversion, $layout);
			$right = self::chain_conversion($plan, $link->right, $right, $link->right_conversion, $layout);
			$invert = false;
			if ($link->operator->membership()) {
				$test = self::contains($plan, $link, $right, $left);
				$invert = $link->operator === binary_operator::key_not_in;
			} elseif ($type instanceof boxed_type_definition && $type->python_equality($link)) {
				$test = $plan->temporary(Plan_Kind::predicate);
				$plan->life->invoke($plan, new Plan_Native($type->name . '_python_equal', [$left, $right], $test));
				$invert = $link->operator === binary_operator::not_equal;
			} elseif ($type === type_string::instance()) {
				$order = $plan->temporary(Plan_Kind::integer);
				$plan->steps[] = new Plan_Native('string_order', [$left, $right], $order);
				$test = $expr->calculate($link, $link->operator, Plan_Kind::predicate, $order, new Plan_Value(Plan_Kind::integer, '0'));
			} elseif ($type === type_float64::instance()) {
				$test = Llvm_Floating::calculate($plan, $link, $link->operator, Plan_Kind::predicate, $left, $right);
			} elseif ($type === type_int64::instance() || $type === type_bool::instance()) {
				$test = $expr->calculate($link, $link->operator, Plan_Kind::predicate, $left, $right);
			} else Function_Plan::unsupported($link);
			if ($final) {
				$plan->life->close($plan, $depth);
				$plan->steps[] = new Plan_Branch($test, $invert ? $no : $yes, $invert ? $yes : $no);
				return;
			}
			$id = $plan->label_id();
			$plan->steps[] = new Plan_Branch($test, $invert ? "chain_stop$id" : "chain_next$id", $invert ? "chain_next$id" : "chain_stop$id");
			$plan->steps[] = new Plan_Label("chain_stop$id");
			$plan->life->close($plan, $depth, true, false);
			$plan->steps[] = new Plan_Jump($no);
			$plan->steps[] = new Plan_Label("chain_next$id");
		});
	}

	/** Convert the captured value for this link alone. Its neighbour may compare using another type. */
	private static function chain_conversion(Function_Plan $plan, ast_expression $input, Plan_Value $value, int $conversion, ?Native_Layout $layout): Plan_Value
	{
		if ($conversion === value_conversion::identity || $conversion === value_conversion::boolean_integer) return $value;
		if ($conversion === value_conversion::box_scalar && $layout !== null) {
			$box = Llvm_Boxed::pack($plan, $layout, $input->type_def()->scalar_kind(), $value);
			$plan->life->own($box, $plan);
			return $box;
		}
		if ($conversion !== value_conversion::numeric_floating || $value->kind !== Plan_Kind::integer) Function_Plan::unsupported($input);
		$result = $plan->temporary(Plan_Kind::floating);
		$plan->steps[] = new Plan_Unary($result, 'sitofp', $value);
		return $result;
	}

	/** Return the positive predicate; the control-flow emitter can invert its destinations. */
	public static function identical(Function_Plan $plan, Llvm_Expressions $expressions, ast_binary_expression $expression): ?Plan_Value
	{
		[$a, $b] = [$expression->left, $expression->right];
		if ($a->type_def() instanceof shared_record_type_definition && $b->type_def() instanceof shared_record_type_definition
			&& $expressions->layout($a->type_def()) instanceof Interface_Layout && $expressions->layout($b->type_def()) instanceof Interface_Layout) {
			return $expressions->comparison($expression, 'interface_equal');
		}
		if ($a->type_def() instanceof shared_record_type_definition && $b->type_def() instanceof shared_record_type_definition
			&& $expressions->layout($a->type_def()) instanceof Owner_Layout && $expressions->layout($b->type_def()) instanceof Owner_Layout) {
			$depth = count($plan->life->live);
			$left = $expressions->operand($a);
			Llvm_Owners::stage($plan, $left);
			$right = $expressions->operand($b);
			Llvm_Owners::stage($plan, $right);
			$test = $plan->temporary(Plan_Kind::predicate);
			$plan->steps[] = new Plan_Owner_Identity($test, $left, $right);
			$plan->life->close($plan, $depth);
			return $test;
		}
		if ($a->type_def() === type_string::instance() && $b->type_def() === type_string::instance()
			&& $expression->execution_type() === type_string::instance() && $expression->left_conversion === value_conversion::identity
			&& $expression->right_conversion === value_conversion::identity) {
			$test = $expressions->comparison($expression, 'string_equal');
			return $test;
		}
		if ($a->type_def() === $b->type_def() && $a->type_def() instanceof carrier_type_definition && $a->type_def()->family === 'nullable'
			&& ($prefix = Native_Layout::carrier($a->type_def())) !== null && $expression->peer_equality !== null) {
			$test = $expressions->comparison($expression, $prefix . '_equal');
			return $test;
		}
		$reverse = !$a->type_def() instanceof carrier_type_definition;
		$carrier = ($reverse ? $b : $a)->type_def();
		if ($expression->peer_equality !== null && $carrier instanceof carrier_type_definition && $carrier->family === 'nullable'
			&& ($prefix = Native_Layout::carrier($carrier)) !== null && ($reverse ? $a : $b)->type_def() === $carrier->payload_type
			&& !($carrier->payload_type === type_bool::instance() && ($reverse ? $a : $b) instanceof ast_keyword_expression)) {
			$test = $expressions->comparison($expression, $prefix . '_payload_equal', reverse: $reverse);
			return $test;
		}
		return null;
	}
}
