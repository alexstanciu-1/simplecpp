<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Construct a prepared data literal after evaluating its named inputs in source order. */
final class Llvm_Data
{
	/** Staged values retain their cleanup even while the destination is partially initialized. */
	public static function make(Function_Plan $plan, Llvm_Expressions $expr, Llvm_Contracts $contracts, ast_data_construction $site, type_definition $type, bool $initialize): Plan_Value
	{
		$shared = $type instanceof shared_record_type_definition;
		$record = $shared ? $type->payload : $type;
		$signature = Call_Arguments::data_signature($record);
		if ($signature instanceof ast_function_declaration) {
			return $shared ? Llvm_Owners::construct($plan, $expr, $contracts, $site)
				: Record_Values::construct($plan, $expr, $contracts, $site, $signature, $expr->layout($record), $initialize);
		}
		$layout = $expr->layout($record);
		$depth = count($plan->life->live);
		$inputs = [];
		$indices = array_flip(array_keys($layout->fields));
		foreach (Call_Arguments::evaluation($site, $signature->parameters) as $i => $field) {
			$arg = Call_Arguments::operand($site, $i, $field, $conversion);
			if ($arg === null) continue;
			if (!isset($indices[$field->short_name])) Function_Plan::unsupported($field);
			$value = $expr->to_type($arg, $conversion, $field->type_def());
			$inputs[$indices[$field->short_name]] = $value->layout === null ? $value : Llvm_Owners::stage($plan, $value);
		}
		if ($shared) {
			$value = $plan->temporary(Plan_Kind::record, $expr->layout($type));
			$callback = Llvm_Owners::callback($record->declaration, $layout);
			Llvm_Owners::allocate($plan, $site, $layout, $callback, false, false, $value);
			$root = $plan->temporary(Plan_Kind::address, $layout);
			$plan->steps[] = new Plan_Native('payload', [$value], $root);
		} else $root = Record_Values::slot($plan, $layout);
		Record_Values::initialize($plan, $root);
		$guard = count($plan->life->live);
		if ($shared) Llvm_Owners::stage($plan, $value);
		else $plan->life->own($root, $plan);
		if ($layout->has_initializers) Record_Values::initialize_members($plan, $expr, $contracts, $root, $inputs);
		ksort($inputs);
		foreach ($inputs as $index => $input) self::install($plan, Record_Values::field($plan, $root, $index), $input);
		if ($shared) $plan->steps[] = new Plan_Native('complete', [$value]);
		$plan->life->close($plan, $guard, false);
		$plan->life->close($plan, $depth);
		return $shared ? $value : ($initialize || $layout->address_only ? $root : $plan->read($root));
	}

	/** Move into already initialized fields. Every captured slot remains safe to destroy. */
	private static function install(Function_Plan $plan, Plan_Value $field, Plan_Value $input): void
	{
		if ($field->layout instanceof Native_Layout) $plan->steps[] = new Plan_Native($field->layout->prefix . '_replace', [$field, $input]);
		elseif ($field->layout instanceof Plain_Layout) {
			for ($i = 0, $count = count($field->layout->fields); $i < $count; ++$i) self::install($plan, Record_Values::field($plan, $field, $i), Record_Values::field($plan, $input, $i));
		} elseif ($field->layout instanceof Owner_Layout) {
			$old = $plan->read($field);
			$plan->steps[] = new Plan_Store($plan->read($input), $field);
			$plan->steps[] = new Plan_Store($old, $input);
		} else $plan->steps[] = new Plan_Store($input->kind === Plan_Kind::address ? $plan->read($input) : $input, $field);
	}
}
