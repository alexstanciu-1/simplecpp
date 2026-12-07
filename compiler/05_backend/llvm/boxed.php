<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Boxed collection operations keep the published runtime responsible for value and key semantics. */
final class Llvm_Boxed
{
	/** Initialize a fresh runtime box and keep a source string alive through construction. */
	public static function scalar(Function_Plan $plan, Llvm_Expressions $expressions, ast_expression $source, Native_Layout $layout): Plan_Value
	{
		$kind = $source->type_def()->scalar_kind() ?? Function_Plan::unsupported($source);
		$depth = count($plan->life->live);
		$value = null;
		if ($kind !== value_kind::null) {
			$value = $expressions->operand($source);
			$plan->life->own($value, $plan);
		} elseif (!$source instanceof ast_keyword_expression) Function_Plan::unsupported($source);
		$slot = self::pack($plan, $layout, $kind, $value);
		$plan->life->close($plan, $depth);
		return $slot;
	}

	/** Construct a box from an already evaluated scalar. The caller retains its source lifetime. */
	public static function pack(Function_Plan $plan, Native_Layout $layout, value_kind $kind, ?Plan_Value $value): Plan_Value
	{
		$slot = $layout->slot($plan);
		$plan->life->invoke($plan, new Plan_Native($layout->prefix . '_from_' . $kind->name, $value === null ? [$slot] : [$slot, $value]));
		return $slot;
	}

	/** Register the unfinished list for cleanup before evaluating its first element. */
	public static function literal(Function_Plan $plan, Llvm_Expressions $expressions, ast_collection_expression $expression, Native_Layout $layout): Plan_Value
	{
		$tuple = $expression instanceof ast_tuple_expression;
		$target = $layout->slot($plan);
		$count = new Plan_Value(Plan_Kind::integer, (string)count($expression->elements));
		$storage = $tuple ? (new Native_Layout($layout->prefix . '_tuple_slots', 8))->slot($plan) : $target;
		$method = $expression->source()->flavor === flavor::python ? 'python_list' : 'container';
		$plan->life->invoke($plan, $tuple ? new Plan_Native($layout->prefix . '_tuple_slots_init', [$storage, $count])
			: new Plan_Native($layout->prefix . '_' . $method, [$target]));
		$depth = count($plan->life->live);
		$plan->life->own($storage, $plan);
		$index = 0;
		foreach (Sequence_Input::elements($expression) as $conversion => $element) {
			$value = $expressions->converted($element, $conversion, $layout);
			$plan->life->own($value, $plan);
			$plan->life->invoke($plan, $tuple ? new Plan_Native($layout->prefix . '_tuple_slots_put', [$storage, new Plan_Value(Plan_Kind::integer, (string)$index++), $value])
				: new Plan_Native($layout->prefix . '_append', [$target, $value]));
			$plan->life->close($plan, $depth + 1);
		}
		if ($tuple) $plan->life->invoke($plan, new Plan_Native($layout->prefix . '_tuple_finish', [$target, $storage, $count]));
		$plan->life->close($plan, $depth, $tuple);
		return $target;
	}

	/** Preserve key conversion before its value and finish native entry arrays after the last input. */
	public static function keyed(Function_Plan $plan, Llvm_Expressions $expr, ast_keyed_collection_expression $source, Native_Layout $layout): Plan_Value
	{
		$base = count($plan->life->live);
		$count = new Plan_Value(Plan_Kind::integer, (string)count($source->entries));
		$result = $layout->slot($plan);
		$python = $source->source()->flavor === flavor::python;
		$entries = $python ? $result : (new Native_Layout($layout->prefix . '_entries', 8))->slot($plan);
		$plan->life->invoke($plan, $python ? new Plan_Native($layout->prefix . '_container', [$result])
			: new Plan_Native($layout->prefix . '_entries_init', [$entries, $count]));
		$plan->life->own($entries, $plan);
		$depth = count($plan->life->live);
		Keyed_Input::emit($source, static function(ast_expression $key) use ($plan, $expr, $python): Plan_Value {
			if (!$python) return self::key($plan, $expr, $key);
			$value = $expr->operand($key);
			$plan->life->own($value, $plan);
			return $value;
		}, static function(int $i, Plan_Value $key, ast_expression $input, int $conversion) use ($plan, $expr, $layout, $entries, $depth, $python): void {
			$value = $expr->converted($input, $conversion, $layout);
			$plan->life->own($value, $plan);
			$operation = $python ? '_python_set_' . ($key->layout instanceof String_Layout ? 'string' : 'int64') : '_entries_put';
			$args = $python ? [$entries, $key, $value] : [$entries, new Plan_Value(Plan_Kind::integer, (string)$i), $key, $value];
			$plan->life->invoke($plan, new Plan_Native($layout->prefix . $operation, $args));
			$plan->life->close($plan, $depth);
		});
		if (!$python) $plan->life->invoke($plan, new Plan_Native($layout->prefix . '_entries_finish', [$result, $entries, $count]));
		$plan->life->close($plan, $base, !$python);
		return $result;
	}

	/** Normalize the source key once, before evaluating the corresponding value. */
	private static function key(Function_Plan $plan, Llvm_Expressions $expr, ast_expression|string $source): Plan_Value
	{
		$type = is_string($source) ? type_string::instance() : $source->type_def();
		$input = is_string($source) ? Llvm_Strings::bytes($plan, $expr->layout($type), $source) : $expr->operand($source);
		$plan->life->own($input, $plan);
		$key = (new Native_Layout('boxed_key', 32))->slot($plan);
		$plan->life->invoke($plan, new Plan_Native('boxed_key_' . $type->name, [$key, $input]));
		$plan->life->own($key, $plan);
		return $key;
	}

	/** Extract through the same published conversion that semantic preparation selected for C++. */
	public static function extract(Function_Plan $plan, Llvm_Expressions $expr, ast_expression $source, int $conversion, type_definition $type): Plan_Value
	{
		if (!in_array($type, [type_int64::instance(), type_bool::instance(), type_float64::instance(), type_string::instance(), type_uint32::instance()], true)) Function_Plan::unsupported($source);
		$depth = count($plan->life->live);
		$value = $expr->operand($source);
		$plan->life->own($value, $plan);
		$layout = $expr->layout($type);
		$output = $layout instanceof String_Layout ? $layout->slot($plan) : $plan->temporary(Plan_Kind::scalar($type));
		$indirect = $output->kind === Plan_Kind::address;
		$plan->life->invoke($plan, new Plan_Native($value->layout->prefix . '_extract_' . $conversion . '_' . $type->name,
			$indirect ? [$output, $value] : [$value], $indirect ? null : $output));
		$plan->life->close($plan, $depth);
		return $output;
	}

	/** Python snapshots the receiver before the key. An ordinary local read observes its current binding. */
	public static function read(Function_Plan $plan, Llvm_Expressions $expr, ast_index_expression|ast_field_expression $index): Plan_Value
	{
		$depth = count($plan->life->live);
		$source = $index->receiver;
		$field = $index instanceof ast_field_expression;
		$python = !$field && $index->source()->flavor === flavor::python;
		if (!$python && $source instanceof ast_name_expression && $source->local_binding() !== null) $receiver = $plan->address($source->local_binding());
		elseif (!$python && $source instanceof ast_name_expression && $source->declaration() instanceof ast_global_declaration) $receiver = $expr->global_place($source);
		elseif (!$python && $source instanceof ast_field_expression && !$source->is_dynamic_key()) $receiver = $expr->projection($source, true);
		else {
			$receiver = $expr->operand($source);
			$plan->life->own($receiver, $plan);
		}
		$key_type = $field ? type_string::instance() : $index->index->type_def();
		$key = $field ? Llvm_Strings::bytes($plan, $expr->layout($key_type), $index->field) : $expr->operand($index->index);
		$plan->life->own($key, $plan);
		$result = $receiver->layout->slot($plan);
		$name = $receiver->layout->prefix . ($python ? '_python_read_' : '_read_') . $key_type->name;
		$plan->life->invoke($plan, new Plan_Native($name, [$result, $receiver, $key]));
		$plan->life->close($plan, $depth);
		return $result;
	}

	/** Pin the selected root, then capture each normalized key in written order.
	 * @return array{Plan_Value,list<Plan_Value>,?Plan_Value}
	 */
	private static function path(Function_Plan $plan, Llvm_Expressions $expr, ast_expression $row, ast_expression|string|null $leaf): array
	{
		[$root, $parents] = Boxed_Path::split($row);
		if ($root instanceof ast_name_expression && $root->local_binding() !== null) $place = $plan->address($root->local_binding());
		elseif ($root instanceof ast_name_expression && $root->declaration() instanceof ast_global_declaration) $place = $expr->global_place($root);
		elseif ($root instanceof ast_field_expression) $place = $expr->projection($root, true);
		else Function_Plan::unsupported($root);
		$keys = [];
		foreach ($parents as $input) $keys[] = self::key($plan, $expr, $input);
		return [$place, $keys, $leaf === null ? null : self::key($plan, $expr, $leaf)];
	}

	/** Re-read intermediate containers after operand effects, keeping each child until publication.
	 * @param list<Plan_Value> $keys
	 * @return list<Plan_Value>
	 */
	private static function containers(Function_Plan $plan, Plan_Value $root, array $keys): array
	{
		$places = [$root];
		$parent = $root;
		foreach ($keys as $key) {
			$child = $root->layout->slot($plan);
			$plan->life->invoke($plan, new Plan_Native($root->layout->prefix . '_child', [$child, $parent, $key]));
			$plan->life->own($child, $plan);
			$places[] = $child;
			$parent = $child;
		}
		return $places;
	}

	/** Commit mixed children from leaf to root. Dynamic children already share their container. @param list<Plan_Value> $keys */
	private static function publish(Function_Plan $plan, Plan_Value $root, array $keys, ?Plan_Value $leaf, Plan_Value $value, bool $require = false): void
	{
		$places = self::containers($plan, $root, $keys);
		$parent = end($places);
		$prefix = $root->layout->prefix;
		if ($require) $plan->life->invoke($plan, new Plan_Native($prefix . '_require_key', [$parent, $leaf]));
		$plan->life->invoke($plan, new Plan_Native($prefix . ($leaf === null ? '_append' : '_set'), $leaf === null ? [$parent, $value] : [$parent, $leaf, $value]));
		if ($prefix === 'mixed') {
			for ($i = count($keys) - 1; $i >= 0; --$i) $plan->life->invoke($plan, new Plan_Native($prefix . '_set', [$places[$i], $keys[$i], $places[$i + 1]]));
		}
	}

	/** Read the old entry before the RHS, then require the leaf again before writing the calculated value. */
	public static function mutate(Function_Plan $plan, Llvm_Expressions $expr, ast_index_compound|ast_property_compound|ast_index_update|ast_property_update $site): void
	{
		$depth = count($plan->life->live);
		$target = $site->target;
		$type = $target->receiver->type_def();
		[$root, $parents, $key] = self::path($plan, $expr, $target->receiver, $target instanceof ast_index_expression ? $target->index : $target->field);
		$before = count($plan->life->live);
		$places = self::containers($plan, $root, $parents);
		$value = $root->layout->slot($plan);
		$prefix = $root->layout->prefix;
		$plan->life->invoke($plan, new Plan_Native($prefix . '_entry_read', [$value, end($places), $key]));
		$plan->life->close($plan, $before);
		$plan->life->own($value, $plan);
		if ($site instanceof ast_update_statement) {
			$plan->life->invoke($plan, new Plan_Native($prefix . '_update_' . $site->operator->name, [$value]));
		} else {
			$right = $expr->to_type($site->value, $site->conversion(), $type);
			$plan->life->own($right, $plan);
			$mask = new Plan_Value(Plan_Kind::integer, (string)$type->operator_mask($site));
			$plan->life->invoke($plan, new Plan_Native($prefix . '_compound_' . $site->operator->name, [$value, $right, $mask]));
		}
		self::publish($plan, $root, $parents, $key, $value, true);
		$plan->life->close($plan, $depth);
	}

	/** A present non-null entry skips the RHS. Resolve saved parents again after the fallback. */
	public static function assign_if_absent(Function_Plan $plan, Llvm_Expressions $expr, ast_index_compound $site): void
	{
		$base = count($plan->life->live);
		[$root, $parents, $key] = self::path($plan, $expr, $site->target->receiver, $site->target->index);
		$depth = count($plan->life->live);
		$places = self::containers($plan, $root, $parents);
		$test = $plan->temporary(Plan_Kind::predicate);
		$plan->life->invoke($plan, new Plan_Native($root->layout->prefix . '_entry_present', [end($places), $key], $test));
		$plan->life->close($plan, $depth);
		$id = $plan->label_id();
		$plan->steps[] = new Plan_Branch($test, "joined$id", "fallback$id");
		$plan->steps[] = new Plan_Label("fallback$id");
		$value = $expr->converted($site->value, $site->conversion(), $root->layout);
		$plan->life->own($value, $plan);
		self::publish($plan, $root, $parents, $key, $value);
		$plan->life->close($plan, $depth);
		$plan->steps[] = new Plan_Jump("joined$id");
		$plan->steps[] = new Plan_Label("joined$id");
		$plan->life->close($plan, $base);
	}

	/** Save the path before the RHS, then write through the current contents of the selected root. */
	public static function store(Function_Plan $plan, Llvm_Expressions $expr, ast_index_assignment|ast_append_statement|ast_field_assignment $site): void
	{
		$depth = count($plan->life->live);
		$field = $site instanceof ast_field_assignment;
		$row = $field ? $site->target->receiver : $site->receiver;
		$leaf = $field ? $site->target->field : ($site instanceof ast_index_assignment ? $site->index : null);
		[$root, $parents, $key] = self::path($plan, $expr, $row, $leaf);
		$value = $expr->converted($site->value, $field ? $site->conversion : $site->conversion(), $root->layout);
		$plan->life->own($value, $plan);
		self::publish($plan, $root, $parents, $key, $value);
		$plan->life->close($plan, $depth);
	}

	/** The receiver snapshot must survive a key expression that rebinds the source local. */
	public static function present(Function_Plan $plan, Llvm_Expressions $expressions, ast_index_expression $index): Plan_Value
	{
		$depth = count($plan->life->live);
		$receiver = $expressions->operand($index->receiver);
		$plan->life->own($receiver, $plan);
		$key = $expressions->operand($index->index);
		$plan->life->own($key, $plan);
		$test = $plan->temporary(Plan_Kind::predicate);
		$plan->life->invoke($plan, new Plan_Native($receiver->layout->prefix . '_has_' . $index->index->type_def()->name, [$receiver, $key], $test));
		$plan->life->close($plan, $depth);
		return $test;
	}
}
