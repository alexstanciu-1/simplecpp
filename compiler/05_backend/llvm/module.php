<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Fresh LLVM module assembler. Publication and native build are shared with llvm_try1. */
final class Llvm_Fresh_Module
{
	/** Plan and release one body at a time. @param list<ast_statement>|null $entry */
	public static function emit(ast_file_node $file, ?array $entry, Llvm_Module_Inputs $inputs): string
	{
		$module = new Llvm_Writer();
		$contracts = new Llvm_Contracts($inputs);
		$dump = getenv('SCPP_LLVM_DUMP_PLAN') === '1';
		$text = '';
		$defined = [];
		foreach ($file->declaration_nodes as $node) {
			if ($entry !== null && $node === $file->main()) continue;
			if ($node instanceof ast_constant_declaration || ($node instanceof ast_enum_declaration && Llvm_Contracts::word($node->definition))) continue;
			if ($node instanceof ast_record_declaration) {
				$layout = $contracts->layout($node->definition);
				foreach ($node->definition->interfaces() as $contract) {
					$view = new Interface_Layout($contract->declaration);
					$defined[$view->table($node)] = true;
					$text .= $view->publish($node, $contracts, $module);
				}
				$name = Llvm_Owners::callback($node, $layout);
				if ($name !== null) {
					$defined[$name] = true;
					$method = $node->methods['__destruct'] ?? null;
					$text .= $module->destroy($name, $layout, $method ? $contracts->signature($method) : null);
				}
				continue;
			}
			if ($node instanceof ast_function_declaration && $node->parent instanceof ast_record_declaration && $node->parent->kind === record_kind::interface_type && $node->is_abstract) continue;
			if (!$node instanceof ast_function_declaration || $node->body() === null) Function_Plan::unsupported($node);
			$abi = $contracts->signature($node);
			$defined[$abi->name] = true;
			$text .= self::render($module, new Function_Plan($abi, $node, $node->body()->statements, $contracts), $dump);
		}
		if ($entry !== null) {
			$text .= self::render($module, new Function_Plan($contracts->signature(null), null, $entry, $contracts), $dump);
			// Preserve the existing checked exit and exception boundary without a value frame.
			$cli = Cpp_Entry_Binding::ARGUMENTS;
			$text .= $cli ? "declare i32 @scpp_llvm_run_entry_args(ptr, i32, ptr)\n" : "declare i32 @scpp_llvm_run_entry(ptr)\n";
			$text .= <<<'IR'
declare i32 @scpp_llvm_exit_int(ptr)
define internal i32 @scalar_exit() {
  %value = call i64 @scalar_entry()
  %exit = trunc i64 %value to i32
  %wide = sext i32 %exit to i64
  %fits = icmp eq i64 %wide, %value
  br i1 %fits, label %ok, label %overflow
ok:
  ret i32 %exit
overflow:
  %address = alloca i64, align 8
  store i64 %value, ptr %address
  %checked = call i32 @scpp_llvm_exit_int(ptr %address)
  ret i32 %checked
}
IR;
			$boundary = $cli ? 'scpp_llvm_run_entry_args(ptr @scalar_exit, i32 %argc, ptr %argv)' : 'scpp_llvm_run_entry(ptr @scalar_exit)';
			$text .= "\ndefine i32 @main(i32 %argc, ptr %argv) {\n  %result = call i32 @$boundary\n  ret i32 %result\n}\n";
		}
		return "; scpp LLVM fresh\n" . implode('', array_diff_key($module->imports, $defined)) . $text;
	}

	private static function render(Llvm_Writer $writer, Function_Plan $plan, bool $dump): string
	{
		if (Llvm_Verify::enabled()) Llvm_Verify::check($plan);
		if ($dump) fwrite(STDERR, json_encode($plan, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
		return $writer->render($plan);
	}
}
