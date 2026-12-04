<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Emits a prepared single-unit LLVM entry, with direct scalar returns and runtime-backed string operations. */
final class Llvm_Entry
{
	/** Choose the direct literal and immutable scalar cases before general entry lowering. */
	public static function emit(prepared_entry $entry, Llvm_Embedded_Enums $enums = new Llvm_Embedded_Enums()): string
	{
		$statements = $entry->body()?->statements ?? [];
		if ($entry->target->digits !== 31) {
			throw new \RuntimeException('LLVM entry requires a target with 32-bit signed native int');
		}
		$return = $statements[array_key_last($statements)] ?? null;
		if (!$return instanceof ast_return_statement) {
			throw new \RuntimeException('LLVM entry requires a proven integer return');
		}
		if ($entry->file->declaration_nodes !== [$entry->file->main()]) return Llvm_Unit::definitions($entry->file, $statements, $enums);
		$first = $statements[0];
		if (count($statements) === 1 && $return->value instanceof ast_integer_expression && $return->conversion() === exit_conversion::proven->value) {
			$instructions = '  ret i32 ' . $return->value->integer();
		}
		elseif (count($statements) === 2 && $first instanceof ast_local_declaration
			&& $first->type_def() === type_int64::instance() && $first->initialization() === value_conversion::identity
			&& $first->initializer instanceof ast_integer_expression && $return->value instanceof ast_name_expression
			&& $return->value->local_binding() === $first && $return->conversion() === exit_conversion::proven->value) {
			// This local has one immutable SSA operand, the prepared initializer itself.
			$instructions = '  %exit = trunc i64 ' . $first->initializer->integer() . " to i32\n  ret i32 %exit";
		}
		else {
			return (new Llvm_String_Body($enums))->emit($statements);
		}
		return "define i32 @main() {\nentry:\n$instructions\n}\n";
	}
}
