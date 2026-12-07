<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Address-based records construct and transfer each nontrivial member in place. */
final class Record_Values
{
	public static function field(Function_Plan $plan, Plan_Value $root, int $index): Plan_Value
	{
		$slot = $plan->temporary(Plan_Kind::address, $root->layout->members[$index] ?? null, $root->layout->scalars[$index] ?? Plan_Kind::integer);
		$plan->steps[] = new Plan_Field($slot, $root, $index);
		return $slot;
	}

	/** Evaluate arguments before starting member lifetimes. Only initialized members unwind if the body throws. */
	public static function construct(Function_Plan $plan, Llvm_Expressions $expr, Llvm_Contracts $contracts, ast_construction_expression|ast_call_expression $site,
		ast_function_declaration $ctor, Plain_Layout $layout, bool $initialize): Plan_Value
	{
		$base = count($plan->life->live);
		$abi = $contracts->signature($ctor);
		$args = Llvm_Calls::arguments($plan, $expr, $abi, $site, $ctor);
		$root = self::slot($plan, $layout);
		self::initialize($plan, $root);
		$members = count($plan->life->live);
		$plan->life->own($root, $plan);
		self::invoke_constructor($plan, $expr, $contracts, $root, $abi, $args);
		$plan->life->close($plan, $members, false);
		$plan->life->close($plan, $base);
		return $initialize || $layout->address_only ? $root : $plan->read($root);
	}

	/** An inherited constructor initializes its declaring base before fields of each derived subobject.
	 * @param list<Plan_Value> $arguments
	 */
	public static function invoke_constructor(Function_Plan $plan, Llvm_Expressions $expr, Llvm_Contracts $contracts, Plan_Value $root, Function_Abi $abi, array $arguments): void
	{
		if ($root->layout !== $abi->parameters[array_key_last($abi->parameters)]->layout) {
			if ($root->layout->base === null) throw new \LogicException('Constructor receiver has no declaring base');
			$base = self::field($plan, $root, 0);
			self::invoke_constructor($plan, $expr, $contracts, $base, $abi, $arguments);
			self::initialize_members($plan, $expr, $contracts, $root, base_initialized: true);
			return;
		}
		$arguments[] = $root;
		$plan->life->invoke($plan, new Plan_Call($plan->temporary(Plan_Kind::integer), $abi, $arguments));
	}

	/** Default construction of admitted fields cannot throw. */
	public static function initialize(Function_Plan $plan, Plan_Value $root): void
	{
		foreach (array_values($root->layout->fields) as $index => $initial) {
			$field = self::field($plan, $root, $index);
			if ($field->layout instanceof Plain_Layout) self::initialize($plan, $field);
			elseif ($field->layout instanceof Native_Layout) $field->layout->initialize($plan, $field);
			elseif ($field->layout instanceof Owner_Layout) $plan->steps[] = new Plan_Store(new Plan_Value(Plan_Kind::record, 'null', $field->layout), $field);
			else $plan->steps[] = new Plan_Store(is_float($initial) ? Float_Constant::operand($initial) : new Plan_Value($field->pointee, (string)$initial), $field);
		}
	}

	/** Initialize written literals and embedded records in declaration order after arming field cleanup.
	 * @param array<int,Plan_Value> $supplied Fields initialized from explicitly supplied operands.
	 */
	public static function initialize_members(Function_Plan $plan, Llvm_Expressions $expr, Llvm_Contracts $contracts, Plan_Value $root, array $supplied = [], bool $base_initialized = false): void
	{
		if ($root->layout->base !== null) {
			if (!$base_initialized && $root->layout->base->has_initializers) {
				self::initialize_members($plan, $expr, $contracts, self::field($plan, $root, 0));
			}
			if ($root->layout->base_destroy !== null) {
				$plan->steps[] = new Plan_Store(new Plan_Value(Plan_Kind::integer, '1'), self::field($plan, $root, Plain_Layout::BASE_READY));
			}
		}
		foreach ($root->layout->members as $i => $member) {
			if (($root->layout->base !== null && $i === 0) || isset($supplied[$i])) continue;
			if ($member instanceof Plain_Layout) {
				$ctor = $root->layout->constructors[$i] ?? null;
				if ($ctor === null && !$member->has_initializers) continue;
				$field = self::field($plan, $root, $i);
				$depth = count($plan->life->live);
				if ($ctor !== null) {
					$abi = $contracts->signature($ctor);
					$args = Llvm_Calls::arguments($plan, $expr, $abi, null, $ctor);
					self::invoke_constructor($plan, $expr, $contracts, $field, $abi, $args);
					$plan->life->close($plan, $depth);
				} else self::initialize_members($plan, $expr, $contracts, $field);
			} elseif (isset($root->layout->strings[$i])) {
				$bytes = $root->layout->strings[$i];
				$name = 'bytes_' . hash('sha256', $bytes);
				$plan->literals[$name] = $bytes;
				$plan->life->invoke($plan, new Plan_Native('string_assign_bytes', [self::field($plan, $root, $i),
					new Plan_Value(Plan_Kind::address, '@' . $name), new Plan_Value(Plan_Kind::integer, (string)strlen($bytes))]));
			}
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
