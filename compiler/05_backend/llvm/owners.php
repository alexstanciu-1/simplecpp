<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Handles transport one pointer independently of their payload layout. */
final readonly class Owner_Layout
{
	public string $type;
	public int $bytes;
	public string $drop;

	public function __construct(public string $family)
	{
		$this->type = 'ptr';
		$this->bytes = 8;
		$this->drop = $family === 'weak' ? 'weak_drop' : 'drop';
	}
}

/** Each owner operand transfers one responsibility to its consumer. */
final class Llvm_Owners
{
	/** Give the cleanup scope ownership of a captured value. */
	public static function stage(Function_Plan $plan, Plan_Value $value): Plan_Value
	{
		if ($value->kind === Plan_Kind::address) {
			$plan->life->own($value, $plan);
			return $value;
		}
		$slot = $plan->temporary(Plan_Kind::address, $value->layout, $value->kind === Plan_Kind::floating ? $value->kind : Plan_Kind::integer);
		$plan->slots[] = $slot;
		$plan->steps[] = new Plan_Store($value, $slot);
		$plan->life->own($slot, $plan);
		return $slot;
	}

	/** Snapshot before any later operand can replace the original slot. */
	public static function copy(Function_Plan $plan, Plan_Value $slot): Plan_Value
	{
		if ($slot->layout instanceof Native_Layout) {
			$dest = $slot->layout->slot($plan);
			$plan->life->invoke($plan, new Plan_Native($slot->layout->prefix . '_copy', [$dest, $slot]));
			return $dest;
		}
		if ($slot->layout instanceof Plain_Layout && $slot->layout->address_only) {
			$dest = Record_Values::slot($plan, $slot->layout);
			Record_Values::transfer($plan, $dest, $slot, false);
			return $dest;
		}
		$value = $plan->read($slot);
		if ($slot->layout instanceof Owner_Layout) {
			if ($slot->layout->family === 'unique') throw new \RuntimeException('Fresh LLVM requires a unique move');
			$plan->steps[] = new Plan_Native($slot->layout->family === 'weak' ? 'weak_retain' : 'retain', [$value]);
		} elseif ($slot->layout?->members) {
			foreach ($slot->layout->members as $i => $member) {
				$field = $plan->temporary(Plan_Kind::address, $member);
				$plan->steps[] = new Plan_Field($field, $slot, $i);
				self::copy($plan, $field);
			}
		}
		return $value;
	}

	/** Publish the replacement before releasing the displaced owner. */
	public static function replace(Function_Plan $plan, Plan_Value $slot, Plan_Value $value): void
	{
		$depth = count($plan->life->live);
		if ($slot->layout instanceof Native_Layout) {
			$plan->steps[] = new Plan_Native($slot->layout->prefix . '_replace', [$slot, $value]);
			$plan->steps[] = new Plan_Native($slot->layout->drop, [$value]);
			return;
		}
		if ($slot->layout instanceof Plain_Layout && $slot->layout->address_only) {
			$old = Record_Values::slot($plan, $slot->layout);
			Record_Values::transfer($plan, $old, $slot, true);
			Record_Values::transfer($plan, $slot, $value, true);
			$plan->life->own($old, $plan);
			$plan->life->close($plan, $depth);
			return;
		}
		if ($slot->layout instanceof Owner_Layout || $slot->layout?->members) self::stage($plan, $plan->read($slot));
		$plan->steps[] = new Plan_Store($value, $slot);
		$plan->life->close($plan, $depth);
	}

	public static function callback(ast_record_declaration $record, Plain_Layout $layout): ?string
	{
		return $layout->members || isset($record->methods['__destruct']) ? 'destroy_' . bin2hex($record->symbol_key()) : null;
	}

	/** Install all empty slots before any throwing constructor operation. */
	public static function construct(Function_Plan $plan, Llvm_Expressions $expressions, Llvm_Contracts $contracts, ast_new_expression|ast_call_expression $site): Plan_Value
	{
		$type = $site->type_def();
		$payload = $type->payload;
		$layout = $contracts->layout($payload);
		$ctor = $payload->constructor();
		if (($payload->declaration->data_constructor !== null && $ctor === null) || ($site->unpacked ?? false) || ($ctor === null && $site->arguments)) Function_Plan::unsupported($site);
		$depth = count($plan->life->live);
		$abi = $ctor ? $contracts->signature($ctor) : null;
		$arguments = $abi ? Llvm_Calls::arguments($plan, $expressions, $abi, $site, $ctor) : [];
		$callback = self::callback($payload->declaration, $layout);
		$value = $plan->temporary(Plan_Kind::record, $contracts->layout($type));
		$args = [new Plan_Value(Plan_Kind::integer, (string)$layout->bytes),
			new Plan_Value(Plan_Kind::address, $callback ? '@' . $callback : 'null'),
			new Plan_Value(Plan_Kind::integer, $ctor || $layout->has_initializers ? '0' : '1')];
		$plan->life->invoke($plan, new Plan_Native(!$callback && !$ctor ? 'trivial_alloc' : 'alloc', $args, $value));
		$root = $plan->temporary(Plan_Kind::address, $layout);
		$plan->steps[] = new Plan_Native('payload', [$value], $root);
		if ($layout->address_only) Record_Values::initialize($plan, $root);
		else $plan->steps[] = new Plan_Store(new Plan_Value(Plan_Kind::record, $layout->defaults(), $layout), $root);
		if ($ctor !== null || $layout->has_initializers) {
			self::stage($plan, $value);
			Record_Values::literals($plan, $root);
			if ($ctor !== null) {
				$arguments[] = $root;
				$plan->life->invoke($plan, new Plan_Call($plan->temporary(Plan_Kind::integer), $abi, $arguments));
			}
			$plan->steps[] = new Plan_Native('complete', [$value]);
			array_pop($plan->life->live);
			$plan->life->close($plan, $depth);
		}
		return $value;
	}
}
