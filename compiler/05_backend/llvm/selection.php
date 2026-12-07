<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../middleware/conditional.php';

/** Construct the result of a lazy expression only on the selected edge. */
final class Llvm_Selection
{
	/** Select one value arm; an exception leaves the result slot uninitialized. */
	public static function matched(Function_Plan $plan, Llvm_Expressions $expr, ast_match_expression $source, Native_Layout|Owner_Layout|Plain_Layout|null $layout, bool $return_collection = false): Plan_Value
	{
		$id = $plan->label_id();
		$control = new Llvm_Control($plan, $expr);
		$default = "default$id";
		if (ast_match_expression::is_condition_subject($source->subject)) {
			foreach (Match_Walk::tested($source) as $index => $arm) {
				$control->condition($arm->labels[0], "case{$id}_$index", "next{$id}_$index");
				$plan->steps[] = new Plan_Label("next{$id}_$index");
			}
			$plan->steps[] = new Plan_Jump($default);
		} else $control->labels($source, $id, $default);
		$result = $plan->temporary(Plan_Kind::address, $layout, Plan_Kind::scalar($source->type_def()));
		$plan->slots[] = $result;
		foreach ($source->arms as $index => $arm) {
			$plan->steps[] = new Plan_Label($arm->labels ? "case{$id}_$index" : $default);
			$input = $arm->result;
			if ($input instanceof ast_throw_expression) {
				$value = $expr->converted($input->operand, $input->conversion, $expr->layout(type_registry::exception()));
				$depth = count($plan->life->live);
				$plan->life->own($value, $plan);
				$plan->life->invoke($plan, new Plan_Native('exception_raise', [$value]));
				$plan->steps[] = new Plan_Unreachable();
				$plan->life->close($plan, $depth, false);
				continue;
			}
			$value = ($return_collection ? Llvm_Vectors::take_local($plan, $input, $layout) : null) ?? $expr->operand($input);
			if ($layout instanceof Native_Layout) $plan->steps[] = new Plan_Native($layout->prefix . '_return', [$result, $value]);
			elseif ($layout instanceof Plain_Layout && $value->kind === Plan_Kind::address) Record_Values::transfer($plan, $result, $value, true);
			else $plan->steps[] = new Plan_Store($value, $result);
			$plan->steps[] = new Plan_Jump("joined$id");
		}
		$plan->steps[] = new Plan_Label("joined$id");
		return $layout instanceof Native_Layout || ($layout instanceof Plain_Layout && $layout->address_only) ? $result : $plan->read($result);
	}

	/** Test an already evaluated scalar or string, also retaining its value for the short ternary. */
	public static function truth(Function_Plan $plan, Plan_Value $value): Plan_Value
	{
		if ($value->layout instanceof String_Layout) {
			$test = $plan->temporary(Plan_Kind::predicate);
			$plan->steps[] = new Plan_Native('string_truth', [$value], $test);
			return $test;
		}
		$floating = $value->kind === Plan_Kind::floating;
		$zero = $floating ? Float_Constant::operand(0.0) : new Plan_Value($value->kind, '0');
		$test = $plan->temporary(Plan_Kind::predicate);
		$plan->steps[] = new Plan_Binary($test, $floating ? 'une' : 'ne', $value, $zero);
		return $test;
	}

	/** Capture the short-form test once and initialize the result on its selected edge. */
	public static function ternary(Function_Plan $plan, Llvm_Expressions $expr, ast_ternary_expression $source, Native_Layout|Owner_Layout|Plain_Layout|null $layout, ?Plan_Value $condition = null): Plan_Value
	{
		$id = $plan->label_id();
		$kind = Plan_Kind::scalar($source->type_def());
		if ($source->when_true === null && $layout instanceof Owner_Layout) {
			return self::owner_fallback($plan, $expr, $source->condition, $source->when_false, $source->false_conversion, $layout);
		}
		if ($layout instanceof Native_Layout) $result = $layout->slot($plan);
		else {
			$result = $plan->temporary(Plan_Kind::address, $layout, $kind);
			$plan->slots[] = $result;
		}
		$saved = null;
		$base = count($plan->life->live);
		if ($source->when_true === null) {
			if (!in_array($source->condition->type_def(), [type_int64::instance(), type_float64::instance(), type_bool::instance(), type_string::instance()], true)
				|| $source->true_conversion !== value_conversion::identity) Function_Plan::unsupported($source);
			$saved = $expr->operand($source->condition);
			if ($saved->layout instanceof String_Layout) $plan->life->own($saved, $plan);
			$plan->steps[] = new Plan_Branch(self::truth($plan, $saved), "then$id", "else$id");
		} elseif ($condition !== null) $plan->steps[] = new Plan_Branch(self::truth($plan, $condition), "then$id", "else$id");
		elseif ($source->condition instanceof ast_binary_expression && $source->condition->operator->membership()) {
			Llvm_Comparison::membership($plan, $expr, $source->condition, "then$id", "else$id", true);
		} else (new Llvm_Control($plan, $expr))->condition($source->condition, "then$id", "else$id");
		Ternary_Walk::arms($source, static function(bool $yes, ?ast_expression $arm, int $conversion) use ($plan, $expr, $id, $result, $source, $layout, $saved): void {
			$plan->steps[] = new Plan_Label($yes ? "then$id" : "else$id");
			$depth = count($plan->life->live);
			$value = $arm === null ? $saved : $expr->to_type($arm, $conversion, $source->type_def());
			if ($arm === null && $layout instanceof String_Layout) {
				$plan->life->invoke($plan, new Plan_Native($layout->prefix . '_copy', [$result, $value]));
			} elseif ($layout instanceof Native_Layout) {
				$plan->steps[] = new Plan_Native($layout->prefix . '_return', [$result, $value]);
			} elseif ($layout instanceof Plain_Layout && $value->kind === Plan_Kind::address) {
				Record_Values::transfer($plan, $result, $value, true);
			} else $plan->steps[] = new Plan_Store($value, $result);
			$plan->life->close($plan, $depth);
			$plan->steps[] = new Plan_Jump("joined$id");
		});
		$plan->steps[] = new Plan_Label("joined$id");
		$plan->life->close($plan, $base);
		return $layout instanceof Native_Layout || ($layout instanceof Plain_Layout && $layout->address_only) ? $result : $plan->read($result);
	}

	/** Keep the selected destination live across fallback effects, including receiver replacement. */
	public static function assign_if_absent(Function_Plan $plan, Llvm_Expressions $expr, ast_assignment_statement $source): void
	{
		$base = count($plan->life->live);
		$select = static fn(ast_node $target): Plan_Value => $target instanceof ast_field_expression
			? $expr->projection($target, true) : $plan->address($target);
		Conditional_Write::emit($source, $select, static function(Plan_Value $slot, ast_node $target, ast_expression $fallback, int $conversion) use ($plan, $expr, $source): void {
			if (!$slot->layout instanceof Native_Layout || !str_starts_with($slot->layout->prefix, 'nullable_')) Function_Plan::unsupported($source);
			$id = $plan->label_id();
			$present = $plan->temporary(Plan_Kind::predicate);
			$plan->steps[] = new Plan_Native($slot->layout->prefix . '_present', [$slot], $present);
			$plan->steps[] = new Plan_Branch($present, "joined$id", "fallback$id");
			$plan->steps[] = new Plan_Label("fallback$id");
			$depth = count($plan->life->live);
			$value = $expr->converted($fallback, $conversion, $slot->layout);
			Llvm_Owners::replace($plan, $slot, $value);
			$plan->life->close($plan, $depth);
			$plan->steps[] = new Plan_Jump("joined$id");
			$plan->steps[] = new Plan_Label("joined$id");
		});
		$plan->life->close($plan, $base);
	}

	/** Transfer the evaluated strong handle on a hit. Only an empty handle enters the fallback. */
	private static function owner_fallback(Function_Plan $plan, Llvm_Expressions $expr, ast_expression $left, ast_expression $right, int $conversion, Owner_Layout $layout): Plan_Value
	{
		if ($layout->family === 'weak' || $expr->layout($left->type_def()) !== $layout
			|| ($left instanceof ast_index_expression && $left->coalescing_lookup !== null)) Function_Plan::unsupported($left);
		$id = $plan->label_id();
		$result = $plan->temporary(Plan_Kind::address, $layout);
		$plan->slots[] = $result;
		$value = $expr->operand($left);
		$plan->steps[] = new Plan_Store($value, $result);
		$test = $plan->temporary(Plan_Kind::predicate);
		$plan->steps[] = new Plan_Native('present', [$value], $test);
		$plan->steps[] = new Plan_Branch($test, "selected$id", "fallback$id");
		$plan->steps[] = new Plan_Label("fallback$id");
		$plan->steps[] = new Plan_Store($expr->converted($right, $conversion, $layout), $result);
		$plan->steps[] = new Plan_Jump("selected$id");
		$plan->steps[] = new Plan_Label("selected$id");
		return $plan->read($result);
	}

	/** Keep the left carrier alive until its payload or the fallback initializes the result. */
	public static function coalesce(Function_Plan $plan, Llvm_Expressions $expr, ast_binary_expression $source): Plan_Value
	{
		$type = $source->left->type_def();
		$result_layout = $expr->layout($source->type_def());
		if ($result_layout instanceof Owner_Layout) {
			return self::owner_fallback($plan, $expr, $source->left, $source->right, $source->right_conversion, $result_layout);
		}
		$prefix = Native_Layout::carrier($type);
		if (!$type instanceof carrier_type_definition || $type->family !== 'nullable' || $prefix === null
			|| $type->payload_type !== $source->type_def() || !in_array($source->right->type_def(), [$type, $type->payload_type], true)
			|| ($source->left instanceof ast_index_expression && $source->left->coalescing_lookup !== null)) Function_Plan::unsupported($source);

		$depth = count($plan->life->live);
		$carrier = $expr->operand($source->left);
		$plan->life->own($carrier, $plan);
		$layout = $expr->layout($type->payload_type);
		$kind = Plan_Kind::scalar($type->payload_type);
		if ($layout instanceof String_Layout) $result = $layout->slot($plan);
		else {
			$result = $plan->temporary(Plan_Kind::address, pointee: $kind);
			$plan->slots[] = $result;
		}
		$id = $plan->label_id();
		$present = $plan->temporary(Plan_Kind::predicate);
		$plan->steps[] = new Plan_Native($prefix . '_present', [$carrier], $present);
		$plan->steps[] = new Plan_Branch($present, "present$id", "fallback$id");
		$plan->steps[] = new Plan_Label("present$id");
		self::extract($plan, $carrier, $result);
		$plan->steps[] = new Plan_Jump("joined$id");
		$plan->steps[] = new Plan_Label("fallback$id");
		$fallback = $expr->operand($source->right);
		if ($source->right->type_def() === $type) {
			$base = count($plan->life->live);
			$plan->life->own($fallback, $plan);
			$usable = $plan->temporary(Plan_Kind::predicate);
			$plan->steps[] = new Plan_Native($prefix . '_present', [$fallback], $usable);
			$plan->steps[] = new Plan_Branch($usable, "usable$id", "empty$id");
			$plan->steps[] = new Plan_Label("empty$id");
			$plan->life->invoke($plan, new Plan_Native('coalesce_empty', []));
			$plan->steps[] = new Plan_Unreachable();
			$plan->steps[] = new Plan_Label("usable$id");
			self::extract($plan, $fallback, $result);
			$plan->life->close($plan, $base);
		} elseif ($layout instanceof String_Layout) Llvm_Strings::consume($plan, $fallback, 'string_copy', $result);
		else $plan->steps[] = new Plan_Store($fallback, $result);
		$plan->steps[] = new Plan_Jump("joined$id");
		$plan->steps[] = new Plan_Label("joined$id");
		$plan->life->close($plan, $depth);
		return $layout instanceof String_Layout ? $result : $plan->read($result);
	}

	/** Initialize the result from a carrier whose presence test succeeded on this edge. */
	private static function extract(Function_Plan $plan, Plan_Value $carrier, Plan_Value $result): void
	{
		$op = $carrier->layout->prefix . '_get';
		if ($result->layout instanceof String_Layout) $plan->life->invoke($plan, new Plan_Native($op, [$result, $carrier]));
		else {
			$value = $plan->temporary($result->pointee);
			$plan->life->invoke($plan, new Plan_Native($op, [$carrier], $value));
			$plan->steps[] = new Plan_Store($value, $result);
		}
	}
}
