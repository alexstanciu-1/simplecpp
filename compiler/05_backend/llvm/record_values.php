<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Address-based records construct and transfer each nontrivial member in place. */
final class Record_Values
{
	public static function field(Function_Plan $plan, Plan_Value $root, int $index): Plan_Value
	{
		$slot = $plan->temporary(Plan_Kind::address, $root->layout->members[$index] ?? null, isset($root->layout->floating[$index]) ? Plan_Kind::floating : Plan_Kind::integer);
		$plan->steps[] = new Plan_Field($slot, $root, $index);
		return $slot;
	}

	/** Default construction of admitted fields cannot throw. */
	public static function initialize(Function_Plan $plan, Plan_Value $root): void
	{
		foreach (array_values($root->layout->fields) as $index => $initial) {
			$field = self::field($plan, $root, $index);
			if ($field->layout instanceof Plain_Layout) self::initialize($plan, $field);
			elseif ($field->layout instanceof Record_Collection) Llvm_Vectors::initialize($plan, $field);
			elseif ($field->layout instanceof Native_Layout) $plan->steps[] = new Plan_Native($field->layout->prefix . '_default', [$field]);
			elseif ($field->layout instanceof Owner_Layout) $plan->steps[] = new Plan_Store(new Plan_Value(Plan_Kind::record, 'null', $field->layout), $field);
			else $plan->steps[] = new Plan_Store(is_float($initial) ? Float_Constant::operand($initial) : new Plan_Value(Plan_Kind::integer, (string)$initial), $field);
		}
	}

	/** Install literal values after all fields have valid empty states and the caller has armed cleanup. */
	public static function literals(Function_Plan $plan, Plan_Value $root): void
	{
		foreach ($root->layout->members as $i => $member) {
			if ($member instanceof Plain_Layout && $member->has_initializers) self::literals($plan, self::field($plan, $root, $i));
			if (!isset($root->layout->strings[$i])) continue;
			$bytes = $root->layout->strings[$i];
			$name = 'bytes_' . hash('sha256', $bytes);
			$plan->literals[$name] = $bytes;
			$plan->life->invoke($plan, new Plan_Native('string_assign_bytes', [self::field($plan, $root, $i),
				new Plan_Value(Plan_Kind::address, '@' . $name), new Plan_Value(Plan_Kind::integer, (string)strlen($bytes))]));
		}
	}

	/** The destination is uninitialized. Successful copy construction of each field extends unwind cleanup. */
	public static function transfer(Function_Plan $plan, Plan_Value $dest, Plan_Value $source, bool $move): void
	{
		$depth = count($plan->life->live);
		for ($i = 0, $count = count($source->layout->fields); $i < $count; ++$i) {
			$from = self::field($plan, $source, $i);
			$to = self::field($plan, $dest, $i);
			if ($from->layout instanceof Plain_Layout) self::transfer($plan, $to, $from, $move);
			elseif ($from->layout instanceof Native_Layout) {
				$call = new Plan_Native($from->layout->prefix . ($move ? '_return' : '_copy'), [$to, $from]);
				if ($move) $plan->steps[] = $call;
				else $plan->life->invoke($plan, $call);
			} else {
				$value = $move ? $plan->read($from) : Llvm_Owners::copy($plan, $from);
				$plan->steps[] = new Plan_Store($value, $to);
			}
			if (!$move && $from->layout !== null) $plan->life->own($to, $plan);
		}
		$plan->life->close($plan, $depth, false);
	}

	public static function slot(Function_Plan $plan, Plain_Layout $layout): Plan_Value
	{
		$slot = $plan->temporary(Plan_Kind::address, $layout);
		$plan->slots[] = $slot;
		return $slot;
	}
}
