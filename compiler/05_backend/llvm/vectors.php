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

	/** A directly returned collection local or value parameter owns its buffer. References and fields borrow. */
	public static function take_local(Function_Plan $plan, ast_expression $source, Native_Layout $layout): ?Plan_Value
	{
		$local = $source instanceof ast_name_expression ? $source->local_binding() : null;
		if ($local === null || ($local::class !== ast_local_declaration::class && !($local instanceof ast_parameter_declaration && $local->mode === passing_mode::value))) return null;
		$value = $layout->slot($plan);
		$slot = $plan->address($local);
		$plan->steps[] = new Plan_Native($layout->prefix . '_return', [$value, $slot]);
		$slot->layout->initialize($plan, $slot);
		return $value;
	}

	/** Use the published scalar hash factory after all converted entry values are materialized. */
	public static function keyed_literal(Function_Plan $plan, Llvm_Expressions $expr, ast_keyed_collection_expression $source, Native_Layout $layout): Plan_Value
	{
		$type = $source->type_def();
		if ($layout instanceof Record_Collection) return $layout->from_entries($plan, $expr, $source);
		$element = $type->write_type();
		if (!in_array($element, [type_int64::instance(), type_string::instance()], true)
			|| !in_array($type->key_type, [type_int64::instance(), type_string::instance()], true)) Function_Plan::unsupported($source);
		$input = (new Native_Layout($layout->prefix . '_input', 8))->slot($plan);
		$count = new Plan_Value(Plan_Kind::integer, (string)count($source->entries));
		$base = count($plan->life->live);
		self::invoke($plan, $type, 'input_init', [$input, $count]);
		$plan->life->own($input, $plan);
		$depth = count($plan->life->live);
		Keyed_Input::emit($source, static function(ast_expression $key) use ($plan, $expr): Plan_Value {
			$saved = $expr->operand($key);
			$plan->life->own($saved, $plan);
			return $saved;
		}, static function(int $i, Plan_Value $key, ast_expression $value, int $conversion) use ($plan, $expr, $element, $type, $input, $depth): void {
			$saved = $expr->to_type($value, $conversion, $element);
			$plan->life->own($saved, $plan);
			self::invoke($plan, $type, 'input_entry', [$input, new Plan_Value(Plan_Kind::integer, (string)$i), $key, $saved]);
			$plan->life->close($plan, $depth);
		});
		$result = $layout->slot($plan);
		self::invoke($plan, $type, 'input_finish', [$result, $input, $count]);
		$plan->life->close($plan, $base);
		return $result;
	}

	/** Build elements from left to right with the partially initialized vector protected. */
	public static function literal(Function_Plan $plan, Llvm_Expressions $expr, ast_collection_expression|ast_struct_default $source, Native_Layout $layout): Plan_Value
	{
		$target = $layout->slot($plan);
		$layout->initialize($plan, $target);
		$depth = count($plan->life->live);
		$plan->life->own($target, $plan);
		if ($source instanceof ast_collection_expression) {
			$type = $source->type_def();
			foreach (Sequence_Input::elements($source) as $conversion => $element) {
				self::write($plan, $expr, $type, $target, $element, $conversion);
			}
		}
		$plan->life->close($plan, $depth, false);
		return $target;
	}

	/** Keep the receiver's selected storage for a write. Consume the element value after the operation. */
	public static function write(Function_Plan $plan, Llvm_Expressions $expr, type_definition $type, Plan_Value $target, ast_expression $input, int $conversion, ast_expression|Plan_Value|null $index = null): void
	{
		$depth = count($plan->life->live);
		$args = [$target];
		if ($index !== null) {
			$args[] = $key = $index instanceof Plan_Value ? $index : $expr->operand($index);
			if (!$index instanceof Plan_Value && $key->layout instanceof Native_Layout) $plan->life->own($key, $plan);
		}
		$element_type = $type->write_type();
		$args[] = $element = $expr->to_type($input, $conversion, $element_type);
		if ($target->layout instanceof Record_Collection) {
			$owned = Llvm_Owners::stage($plan, $element);
			if ($target->layout->keyed && $index !== null) $plan->life->invoke($plan, new Plan_Native($target->layout->keyed_operation('set'), [$target, $key, $owned]));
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

	/** Probe a single selected key. The write resolves that key again after fallback effects. */
	public static function assign_if_absent(Function_Plan $plan, Llvm_Expressions $expr, ast_index_compound $site): void
	{
		$target = $site->target;
		$receiver = $target->receiver;
		$type = $receiver->type_def();
		if ($site->prepared_root !== null || Native_Layout::collection($type) === null) Function_Plan::unsupported($site);
		$depth = count($plan->life->live);
		[$base, $key] = Conditional_Entry::select($target, static function(ast_expression $root) use ($plan, $expr): Plan_Value {
			if ($root instanceof ast_name_expression) return $plan->address($root->local_binding());
			if ($root instanceof ast_field_expression && !$root->is_dynamic_key()) return $expr->projection($root, true);
			Function_Plan::unsupported($root);
		}, static function(ast_expression $index) use ($plan, $expr): Plan_Value {
			$key = $expr->operand($index);
			if ($key->layout !== null) $plan->life->own($key, $plan);
			return $key;
		});

		$id = $plan->label_id();
		$layout = $base->layout;
		$owner = $type->write_type() instanceof shared_record_type_definition && !$type->write_type()->required;
		if ($type instanceof hash_type_definition) {
			$has = $plan->temporary(Plan_Kind::integer);
			$op = $layout instanceof Record_Collection ? $layout->keyed_operation('has') : $layout->prefix . '_has';
			$plan->life->invoke($plan, new Plan_Native($op, [$base, $key], $has));
			$plan->steps[] = new Plan_Branch(Llvm_Selection::truth($plan, $has), $owner ? "inspect$id" : "joined$id", "fallback$id");
			if ($owner) $plan->steps[] = new Plan_Label("inspect$id");
		}
		if ($owner) {
			$slot = self::element($plan, $base, $key);
			$present = $plan->temporary(Plan_Kind::predicate);
			$plan->steps[] = new Plan_Native('present', [$plan->read($slot)], $present);
			$plan->steps[] = new Plan_Branch($present, "joined$id", "fallback$id");
		} elseif ($type instanceof vector_type_definition) {
			// A nonnullable element is present if the initial checked access succeeds.
			if ($layout instanceof Record_Collection) self::element($plan, $base, $key);
			else self::invoke($plan, $type, 'check_index', [$base, $key]);
			$plan->life->close($plan, $depth);
			return;
		}
		$plan->steps[] = new Plan_Label("fallback$id");
		self::write($plan, $expr, $type, $base, $site->value, $site->conversion(), $key);
		$plan->steps[] = new Plan_Jump("joined$id");
		$plan->steps[] = new Plan_Label("joined$id");
		$plan->life->close($plan, $depth);
	}

	/** Snapshot the old element, then recheck its key after the RHS may have replaced storage. */
	public static function compound(Function_Plan $plan, Llvm_Expressions $expr, ast_index_compound $site): void
	{
		$target = $site->target;
		$receiver = $target->receiver;
		$type = $receiver->type_def();
		if ($site->prepared_root !== null || $target->type_def() !== type_int64::instance()
			|| ($site->left_conversion() | $site->write_back()) !== value_conversion::identity
			|| !in_array(Native_Layout::collection($type), ['vector_int64', 'hash_int64_string', 'hash_int64_int64'], true)) Function_Plan::unsupported($site);
		$depth = count($plan->life->live);
		if ($receiver instanceof ast_name_expression) $base = $plan->address($receiver->local_binding());
		elseif ($receiver instanceof ast_field_expression) $base = $expr->projection($receiver, true);
		else Function_Plan::unsupported($receiver);
		$key = $expr->operand($target->index);
		if ($key->layout !== null) $plan->life->own($key, $plan);
		$args = [$base, $key];
		$old = $plan->temporary(Plan_Kind::integer);
		self::invoke($plan, $type, 'at', $args, $old);
		$right = $expr->converted($site->value, $site->conversion(), null);
		$result = $expr->calculate($site, $site->operator, Plan_Kind::integer, $old, $right);
		self::invoke($plan, $type, 'at', $args, $plan->temporary(Plan_Kind::integer));
		self::invoke($plan, $type, 'set', [...$args, $result]);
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
	public static function read(Function_Plan $plan, Llvm_Expressions $expr, ast_expression $receiver, ?ast_expression $index, ?collection_cardinality $cardinality = null, ?ast_field_expression $guarded_field = null): Plan_Value
	{
		$depth = count($plan->life->live);
		$plain_key = self::stable_key($index);
		if ($guarded_field !== null) $base = $expr->projection($guarded_field, !$plain_key);
		elseif ($plain_key && $receiver instanceof ast_field_expression) $base = $expr->projection($receiver);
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
		$result = $layout instanceof Native_Layout ? $layout->slot($plan) : $plan->temporary($index === null ? Plan_Kind::integer : Plan_Kind::scalar($type->write_type()));
		if ($layout instanceof Native_Layout) array_unshift($args, $result);
		$method = $index !== null ? 'at' : ($cardinality === collection_cardinality::count ? 'size' : 'empty');
		self::invoke($plan, $type, $method, $args, $layout === null ? $result : null);
		$plan->life->close($plan, $depth);
		return $result;
	}

	/** Select the current collection before a capacity operand can replace its enclosing owner. */
	public static function storage_method(Function_Plan $plan, Llvm_Expressions $expr, ast_call_expression $site, string $method): Plan_Value
	{
		$inputs = $site->runtime_operands();
		$receiver = $inputs[0];
		$depth = count($plan->life->live);
		if ($receiver instanceof ast_name_expression && $receiver->local_binding() !== null) $base = $plan->address($receiver->local_binding());
		elseif ($receiver instanceof ast_field_expression && !$receiver->is_dynamic_key()) $base = $expr->projection($receiver, true);
		else $base = Llvm_Owners::stage($plan, $expr->operand($receiver));
		$args = [$base];
		if (isset($inputs[1])) $args[] = $expr->converted($inputs[1], $site->conversion(1), null);
		if ($method === 'compact' && count($args) === 1) $method = 'compact_size';
		if (!$base->layout->keyed && in_array($method, ['reserve', 'compact'], true)) $args[] = new Plan_Value(Plan_Kind::integer, (string)$base->layout->element->bytes);
		$result = $method === 'capacity' ? $plan->temporary(Plan_Kind::integer) : null;
		self::invoke($plan, $receiver->type_def(), $method, $args, $result);
		$plan->life->close($plan, $depth);
		return $result ?? new Plan_Value(Plan_Kind::integer, '0');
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
		$result = $method === 'get_or_null' ? $plan->temporary(Plan_Kind::record, $expr->layout($call->type_def())) : $plan->temporary(Plan_Kind::integer);
		$plan->life->invoke($plan, new Plan_Native($base->layout instanceof Record_Collection ? $base->layout->keyed_operation($method) : $base->layout->prefix . '_' . $method, [$base, $value], $result));
		$plan->life->close($plan, $depth);
		return $result;
	}

	/** Select a checked record slot; the receiver keeps its storage live through the following copy. */
	public static function element(Function_Plan $plan, Plan_Value $vector, Plan_Value $index): Plan_Value
	{
		$layout = $vector->layout->element;
		$slot = $plan->temporary(Plan_Kind::address, $layout);
		$op = $vector->layout->keyed ? new Plan_Native($vector->layout->keyed_operation('at'), [$vector, $index], $slot)
			: new Plan_Native('vector_record_at', [$vector, $index, new Plan_Value(Plan_Kind::integer, (string)$layout->bytes)], $slot);
		$plan->life->invoke($plan, $op);
		return $slot;
	}
}
