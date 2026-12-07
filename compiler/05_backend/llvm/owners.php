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
		$slot = $plan->temporary(Plan_Kind::address, $value->layout, $value->layout === null ? $value->kind : Plan_Kind::integer);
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

	/** Reset the canonical slot in place. Existing aliases still denote that slot. */
	public static function reset(Function_Plan $plan, ast_reset_statement $source): void
	{
		$slot = $plan->address($source->local_def());
		if ($slot->layout instanceof Native_Layout) {
			$empty = $slot->layout->slot($plan);
			$slot->layout->initialize($plan, $empty);
		} elseif ($slot->layout instanceof Owner_Layout) $empty = new Plan_Value(Plan_Kind::record, 'null', $slot->layout);
		elseif ($slot->layout !== null) Function_Plan::unsupported($source);
		elseif ($slot->pointee === Plan_Kind::floating) $empty = Float_Constant::operand(0.0);
		else $empty = new Plan_Value($slot->pointee, '0');
		self::replace($plan, $slot, $empty);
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

	/** Type names compare across independently compiled units. Delimit each complete key. */
	public static function type_key(Function_Plan $plan, record_type_definition $type, bool $ancestors): Plan_Value
	{
		$keys = '|';
		do {
			$keys .= bin2hex($type->declaration->symbol_key()) . '|';
		} while ($ancestors && ($type = $type->base()) !== null);
		$name = 'owner_key_' . hash('sha256', $keys);
		$plan->literals[$name] = $keys . "\0";
		return new Plan_Value(Plan_Kind::address, '@' . $name);
	}

	/** Select the target representation once. Interface targets use their tag; class targets use the ancestry key. */
	public static function access(Function_Plan $plan, Llvm_Expressions $expr, ast_object_access_expression $site, Plan_Value $value, View_Result $ownership): Plan_Value
	{
		$source_is_interface = $value->layout instanceof Interface_Layout;
		if (!$source_is_interface && !$value->layout instanceof Owner_Layout) Function_Plan::unsupported($site);
		$target = $site->target_type();
		$layout = $expr->layout($target);
		if ($layout instanceof Interface_Layout) {
			if (!$source_is_interface && $site->operand->type_def()->payload->exception_descendant()) Function_Plan::unsupported($site);
			return $layout->select($plan, $value, $ownership, required: true);
		}
		if (!$layout instanceof Owner_Layout) Function_Plan::unsupported($site);
		$key = $source_is_interface || $site->dynamic_check() ? self::type_key($plan, $target->payload, false) : new Plan_Value(Plan_Kind::address, 'null');
		$prefix = $source_is_interface ? 'interface_' : 'record_';
		if ($ownership === View_Result::observe) {
			$result = $plan->temporary(Plan_Kind::integer);
			$plan->life->invoke($plan, new Plan_Native($prefix . 'test', [$value, $key], $result));
		} else {
			$result = $plan->temporary(Plan_Kind::record, $layout);
			$acquire = new Plan_Value(Plan_Kind::integer, $ownership === View_Result::acquire ? '1' : '0');
			$plan->life->invoke($plan, new Plan_Native($prefix . 'cast', [$value, $key, $acquire], $result));
		}
		return $result;
	}

	/** Allocate a source owner, preserving the creation site for native Exception views. */
	public static function allocate(Function_Plan $plan, ast_expression $site, Plain_Layout $layout, ?string $callback, bool $ready, bool $trivial, Plan_Value $value): void
	{
		$args = [new Plan_Value(Plan_Kind::integer, (string)$layout->bytes),
			new Plan_Value(Plan_Kind::address, $callback ? '@' . $callback : 'null'),
			new Plan_Value(Plan_Kind::integer, $ready ? '1' : '0')];
		$op = $trivial ? 'trivial_alloc' : 'alloc';
		if ($site->type_def()->payload->exception_descendant()) {
			$op = 'exception_alloc';
			$args[] = self::type_key($plan, $site->type_def()->payload, true);
			$source = $site->source();
			$file = $source->logical_path ?? $source->path;
			$name = 'bytes_' . hash('sha256', $file);
			$plan->literals[$name] = $file;
			$args[] = new Plan_Value(Plan_Kind::integer, (string)$source->location($site->byte_start())['line']);
			$args[] = new Plan_Value(Plan_Kind::address, '@' . $name);
			$args[] = new Plan_Value(Plan_Kind::integer, (string)strlen($file));
		} elseif ($site->type_def()->payload->polymorphic()) {
			$op = 'typed_alloc';
			$table = Llvm_Virtual::table($site->type_def()->payload);
			$plan->tables[$table] = true;
			$args[] = new Plan_Value(Plan_Kind::address, '@' . $table);
			$args[] = self::type_key($plan, $site->type_def()->payload, true);
		}
		$plan->life->invoke($plan, new Plan_Native($op, $args, $value));
	}

	/** Install all empty slots before any throwing constructor operation. */
	public static function construct(Function_Plan $plan, Llvm_Expressions $expressions, Llvm_Contracts $contracts, ast_new_expression|ast_data_construction|ast_call_expression $site): Plan_Value
	{
		$type = $site->type_def();
		$payload = $type->payload;
		$layout = $contracts->layout($payload);
		$ctor = $payload->constructor();
		if ($ctor === null && $site->arguments) Function_Plan::unsupported($site);
		$depth = count($plan->life->live);
		$abi = $ctor ? $contracts->signature($ctor) : null;
		$arguments = $abi ? Llvm_Calls::arguments($plan, $expressions, $abi, $site, $ctor) : [];
		$callback = self::callback($payload->declaration, $layout);
		$value = $plan->temporary(Plan_Kind::record, $contracts->layout($type));
		self::allocate($plan, $site, $layout, $callback, !$ctor && !$layout->has_initializers, !$callback && !$ctor, $value);
		$root = $plan->temporary(Plan_Kind::address, $layout);
		$plan->steps[] = new Plan_Native('payload', [$value], $root);
		if ($layout->address_only) Record_Values::initialize($plan, $root);
		else $plan->steps[] = new Plan_Store(new Plan_Value(Plan_Kind::record, $layout->defaults(), $layout), $root);
		if ($ctor !== null || $layout->has_initializers) {
			self::stage($plan, $value);
			if ($ctor !== null) Record_Values::invoke_constructor($plan, $expressions, $contracts, $root, $abi, $arguments);
			else Record_Values::initialize_members($plan, $expressions, $contracts, $root);
			$plan->steps[] = new Plan_Native('complete', [$value]);
			array_pop($plan->life->live);
			$plan->life->close($plan, $depth);
		}
		return $value;
	}
}
