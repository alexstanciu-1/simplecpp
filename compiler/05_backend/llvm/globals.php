<?php

declare(strict_types=1);
namespace scpp\compiler;

/** One linker-visible slot per prepared namespace variable or static property. */
final class Llvm_Globals
{
	/** Give every reference the declaring symbol and its prepared storage layout. */
	public static function slot(ast_global_declaration $global, Llvm_Contracts $contracts): Plan_Value
	{
		$type = $global->type_def();
		$name = '@global_' . bin2hex($global->symbol_key());
		if ($type === type_string::instance() || $type instanceof boxed_type_definition) {
			return new Plan_Value(Plan_Kind::address, $name, $contracts->layout($type));
		}
		$kind = Plan_Kind::scalar($type);
		if (!in_array($type, [type_int64::instance(), type_bool::instance(), type_uint8::instance(), type_uint32::instance(), type_float64::instance()], true)) Function_Plan::unsupported($global);
		return new Plan_Value(Plan_Kind::address, $name, pointee: $kind);
	}

	/** The declaring unit embeds the initializer. All consumers import only the slot type. @param array<string,bool> $defined */
	public static function define(ast_global_declaration $global, Llvm_Contracts $contracts, Llvm_Writer $module, array &$defined, string &$startup): string
	{
		$slot = self::slot($global, $contracts);
		$defined[substr($slot->name, 1)] = true;
		if ($slot->layout instanceof Native_Layout) {
			$prefix = 'fresh_' . $slot->layout->prefix;
			if ($global->initializer === null) {
				$module->imports[$prefix . '_default'] = "declare void @{$prefix}_default(ptr)\n";
				$startup .= "  call void @{$prefix}_default(ptr $slot->name)\n";
			} elseif ($slot->layout instanceof String_Layout && $global->initializer instanceof ast_string_expression) {
				$bytes = $global->initializer->bytes();
				$literal = 'bytes_' . hash('sha256', $bytes);
				$module->literal($literal, $bytes);
				$module->imports['fresh_string_init'] = "declare void @fresh_string_init(ptr, ptr, i64)\n";
				$startup .= "  call void @fresh_string_init(ptr $slot->name, ptr @$literal, i64 " . strlen($bytes) . ")\n";
			} else Function_Plan::unsupported($global);
			$module->imports[$prefix . '_drop'] = "declare void @{$prefix}_drop(ptr)\n";
			$startup .= "  call i32 @__cxa_atexit(ptr @{$prefix}_drop, ptr $slot->name, ptr @__dso_handle)\n";
			return "$slot->name = global " . $slot->layout->type . " zeroinitializer, align 8\n";
		}
		$init = $global->initializer;
		$value = $init === null ? 0 : $global->type_def()->evaluate_constant($global->initialization(), $init);
		if (!is_int($value) && !is_bool($value) && !is_float($value)) Function_Plan::unsupported($global);
		$initial = $slot->pointee === Plan_Kind::floating ? Float_Constant::operand((float)$value)->name : (string)(int)$value;
		return "$slot->name = global " . $slot->pointee->ir() . " $initial, align " . $slot->pointee->alignment() . "\n";
	}
}
