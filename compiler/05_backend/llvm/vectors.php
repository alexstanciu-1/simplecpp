<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Operate on published vector storage using its concrete element ABI. */
final class Llvm_Vectors
{
	/** @param list<Plan_Value> $arguments */
	private static function invoke(Function_Plan $plan, type_definition $type, string $method, array $arguments, ?Plan_Value $result = null): void
	{
		$plan->life->invoke($plan, new Plan_Native(Native_Layout::collection($type) . '_' . $method, $arguments, $result));
	}

	/** Initialize a local or embedded collection in its final slot. */
	public static function initialize(Function_Plan $plan, Plan_Value $target): void
	{
		$layout = $target->layout;
		if ($layout instanceof Record_Collection) {
			$plan->vectors[$layout->descriptor] = $layout;
			$plan->steps[] = new Plan_Native($layout->prefix . '_init', [$target, new Plan_Value(Plan_Kind::address, '@' . $layout->descriptor)]);
		} else $plan->steps[] = new Plan_Native($layout->prefix . '_default', [$target]);
	}

	/** Build elements from left to right with the partially initialized vector protected. */
	public static function literal(Function_Plan $plan, Llvm_Expressions $expr, ast_collection_expression|ast_struct_default $source, Native_Layout $layout): Plan_Value
	{
		$target = $layout->slot($plan);
		self::initialize($plan, $target);
		$depth = count($plan->life->live);
		$plan->life->own($target, $plan);
		foreach ($source instanceof ast_collection_expression ? $source->elements : [] as $i => $element) {
			if ($source->element_conversion($i) !== value_conversion::identity) Function_Plan::unsupported($element);
			self::write($plan, $expr, $source->type_def(), $target, $element);
		}
		$plan->life->close($plan, $depth, false);
		return $target;
	}

	/** Keep the receiver's selected storage for a write. Consume the element value after the operation. */
	public static function write(Function_Plan $plan, Llvm_Expressions $expr, type_definition $type, Plan_Value $target, ast_expression $input, ?ast_expression $index = null): void
	{
		$depth = count($plan->life->live);
		$args = [$target];
		if ($index !== null) {
			$args[] = $key = $expr->operand($index);
			if ($key->layout instanceof Native_Layout) $plan->life->own($key, $plan);
		}
		$args[] = $element = $expr->operand($input);
		if ($target->layout instanceof Record_Collection) {
			$owned = Llvm_Owners::stage($plan, $element);
			if ($target->layout->keyed && $index !== null) $plan->life->invoke($plan, new Plan_Native('hash_record_set', [$target, $key, $owned]));
			elseif ($index === null) self::invoke($plan, $type, 'append', [$target, $owned]);
			else {
				$slot = self::element($plan, $target, $args[1]);
				$copy = Llvm_Owners::copy($plan, $owned);
				Llvm_Owners::replace($plan, $slot, $copy);
			}
			$plan->life->close($plan, $depth);
			return;
		}
		if ($element->layout instanceof Native_Layout) $plan->life->own($element, $plan);
		self::invoke($plan, $type, $index === null ? 'append' : 'set', $args);
		$plan->life->close($plan, $depth);
	}

	/** Reading literals and formatting built-in integer locals cannot replace a selected collection. */
	private static function stable_key(?ast_expression $key): bool
	{
		if ($key instanceof ast_field_expression && $key->type_def() === type_int64::instance() && $key->shares_receiver_storage()
			&& $key->receiver instanceof ast_name_expression && $key->receiver->local_binding() !== null
			&& $key->receiver->type_def() instanceof record_type_definition) return true;
		if (!$key instanceof ast_interpolated_string) return $key === null || $key instanceof ast_integer_expression || $key instanceof ast_string_expression
			|| ($key instanceof ast_name_expression && $key->local_binding() !== null);
		foreach ($key->parts as $part) {
			if ($part instanceof ast_interpolation_text) continue;
			if (!$part instanceof ast_interpolation_name || $part->local_binding() === null || $part->type_def() !== type_int64::instance()) return false;
		}
		return true;
	}

	/** Borrow a local across a plain index; snapshot the collection before an effectful index. */
	public static function read(Function_Plan $plan, Llvm_Expressions $expr, ast_expression $receiver, ?ast_expression $index, ?collection_cardinality $cardinality = null): Plan_Value
	{
		$depth = count($plan->life->live);
		$plain_key = self::stable_key($index);
		if ($plain_key && $receiver instanceof ast_field_expression) $base = $expr->projection($receiver);
		elseif ($plain_key && $receiver instanceof ast_name_expression) {
			$base = $plan->address($receiver->local_binding());
		} else {
			$base = $expr->operand($receiver);
			$plan->life->own($base, $plan);
		}
		$type = $receiver->type_def();
		$args = [$base];
		if ($index !== null) {
			$args[] = $key = $expr->operand($index);
			if ($key->layout instanceof Native_Layout) $plan->life->own($key, $plan);
		}
		if ($index !== null && $base->layout instanceof Record_Collection) {
			$result = Llvm_Owners::copy($plan, self::element($plan, $base, $args[1]));
			$plan->life->close($plan, $depth);
			return $result;
		}
		$layout = $index !== null ? $expr->layout($type->write_type()) : null;
		$result = $layout instanceof Native_Layout ? $layout->slot($plan) : $plan->temporary(Plan_Kind::integer);
		if ($layout instanceof Native_Layout) array_unshift($args, $result);
		$method = $index !== null ? 'at' : ($cardinality === collection_cardinality::count ? 'size' : 'empty');
		self::invoke($plan, $type, $method, $args, $layout === null ? $result : null);
		$plan->life->close($plan, $depth);
		return $result;
	}

	/** Select the map before evaluating the key. Pin the enclosing owner across a field operation. */
	public static function probe(Function_Plan $plan, Llvm_Expressions $expr, ast_call_expression $call, string $method): Plan_Value
	{
		[$receiver, $key] = $call->runtime_operands();
		$depth = count($plan->life->live);
		if ($receiver instanceof ast_name_expression) $base = $plan->address($receiver->local_binding());
		elseif ($receiver instanceof ast_field_expression) $base = $expr->projection($receiver, true);
		else {
			$base = $expr->operand($receiver);
			$plan->life->own($base, $plan);
		}
		$value = $expr->converted($key, $call->conversion(1), $expr->layout($receiver->type_def()->key_type));
		if ($value->layout !== null) $plan->life->own($value, $plan);
		$result = $plan->temporary(Plan_Kind::integer);
		$plan->life->invoke($plan, new Plan_Native($base->layout->prefix . '_' . $method, [$base, $value], $result));
		$plan->life->close($plan, $depth);
		return $result;
	}

	/** Select a checked record slot; the receiver keeps its storage live through the following copy. */
	public static function element(Function_Plan $plan, Plan_Value $vector, Plan_Value $index): Plan_Value
	{
		$layout = $vector->layout->element;
		$slot = $plan->temporary(Plan_Kind::address, $layout);
		$op = $vector->layout->keyed ? new Plan_Native('hash_record_at', [$vector, $index], $slot)
			: new Plan_Native('vector_record_at', [$vector, $index, new Plan_Value(Plan_Kind::integer, (string)$layout->bytes)], $slot);
		$plan->life->invoke($plan, $op);
		return $slot;
	}
}
