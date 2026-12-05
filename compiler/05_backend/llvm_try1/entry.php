<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Emits a prepared single-unit LLVM entry, with direct scalar returns and runtime-backed string operations. */
final class Llvm_Entry
{
	/** Choose the direct literal and immutable scalar cases before general entry lowering. */
	public static function emit(prepared_entry $entry, Llvm_Module_Inputs $inputs = new Llvm_Module_Inputs()): string
	{
		$statements = $entry->body()?->statements ?? [];
		if ($entry->target->digits !== 31) {
			throw new \RuntimeException('LLVM entry requires a target with 32-bit signed native int');
		}
		if (Llvm_Backend::selected()) return Scalar_Module::emit($entry->file, $statements);
		$return = $statements[array_key_last($statements)] ?? null;
		if ($entry->file->declaration_nodes !== [$entry->file->main()]) return Llvm_Unit::definitions($entry->file, $statements, $inputs);
		$first = $statements[0] ?? null;
		if (count($statements) === 1 && $return instanceof ast_return_statement && $return->value instanceof ast_integer_expression && $return->conversion() === exit_conversion::proven->value) {
			$instructions = '  ret i32 ' . $return->value->integer();
		}
		elseif (count($statements) === 2 && $first instanceof ast_local_declaration
			&& $first->type_def() === type_int64::instance()
			&& ($first->initializer?->is_effect_free_literal()
				|| ($first->initializer instanceof ast_string_expression && $first->initialization() === value_conversion::decimal_literal))
			&& $return instanceof ast_return_statement && $return->value instanceof ast_name_expression
			&& $return->value->local_binding() === $first && $return->conversion() === exit_conversion::proven->value
			&& is_int($exit = $return->value->constant())) {
			// Preparation has applied the typed initializer conversion and proven the target range.
			$instructions = "  ret i32 $exit";
		}
		else {
			return (new Llvm_String_Body($inputs))->emit($statements, implicit_zero: $entry->body()?->implicit_zero_exit ?? true);
		}
		return "define i32 @main() {\nentry:\n$instructions\n}\n";
	}
}
