<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/globals.php';
require_once __DIR__ . '/virtual.php';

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
		$startup = '';
		foreach (self::definitions($file) as $node) {
			if ($entry !== null && $node === $file->main()) continue;
			if ($node instanceof ast_constant_declaration || ($node instanceof ast_enum_declaration && Llvm_Contracts::word($node->definition))) continue;
			if ($node instanceof ast_global_declaration) {
				if (!$node->parent instanceof ast_record_declaration) $text .= Llvm_Globals::define($node, $contracts, $module, $defined, $startup);
				continue;
			}
			if ($node instanceof ast_record_declaration) {
				foreach ($node->static_properties as $property) $text .= Llvm_Globals::define($property, $contracts, $module, $defined, $startup);
				$layout = $contracts->layout($node->definition);
				$directory = null;
				if ($node->kind === record_kind::interface_type) {
					$tag = (new Interface_Layout($node))->tag();
					$defined[$tag] = true;
					$text .= "@$tag = constant i8 0\n";
				} elseif ($views = Interface_Layout::implemented($node->definition)) {
					$directory = 'views_' . bin2hex($node->symbol_key());
					$entries = [];
					foreach ($views as $view) {
						$tag = $view->tag();
						$table = $view->table($node);
						$module->imports[$tag] = "@$tag = external constant i8\n";
						$defined[$table] = true;
						$text .= $view->publish($node, $contracts, $module, $directory);
						$entries[] = "{ ptr, ptr } { ptr @$tag, ptr @$table }";
					}
					$entries[] = '{ ptr, ptr } zeroinitializer';
					$text .= "@$directory = private constant [" . count($entries) . ' x { ptr, ptr }] [' . implode(', ', $entries) . "]\n";
				}
				if ($node->kind !== record_kind::interface_type && $node->definition->polymorphic() && !$node->definition->exception_descendant()) {
					$defined[Llvm_Virtual::table($node->definition)] = true;
					$text .= Llvm_Virtual::publish($node->definition, $contracts, $module, $directory);
				}
				$name = Llvm_Owners::callback($node, $layout);
				if ($name !== null) {
					$defined[$name] = true;
					$method = $node->methods['__destruct'] ?? null;
					$text .= $module->destroy($name, $layout, $method ? $contracts->signature($method) : null);
				}
				continue;
			}
			if ($node instanceof ast_function_declaration && $node->parent instanceof ast_record_declaration && $node->is_abstract) continue;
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
		if ($startup !== '') {
			$text .= "@__dso_handle = external hidden global i8\ndeclare i32 @__cxa_atexit(ptr, ptr, ptr)\n";
			$text .= "@llvm.global_ctors = appending global [1 x { i32, ptr, ptr }] [{ i32, ptr, ptr } { i32 65535, ptr @unit_init, ptr null }]\n";
			$text .= "define internal void @unit_init() {\n" . $startup . "  ret void\n}\n";
		}
		while ($contracts->closures) {
			[$lambda, $abi] = array_pop($contracts->closures);
			if (isset($defined[$abi->name])) continue;
			$defined[$abi->name] = true;
			$body = $lambda->body instanceof ast_block ? $lambda->body->statements : [];
			$text .= self::render($module, new Function_Plan($abi, $lambda, $body, $contracts), $dump);
		}
		return "; scpp LLVM fresh\n" . implode('', array_diff_key($module->imports, $defined)) . $text;
	}

	/** Static method bodies are prepared for each called type in their declaring unit. */
	private static function definitions(ast_file_node $file): \Generator
	{
		foreach ($file->declaration_nodes as $node) {
			if ($node instanceof ast_function_declaration && $node->is_static) yield from $file->static_implementations($node);
			else yield $node;
		}
	}

	private static function render(Llvm_Writer $writer, Function_Plan $plan, bool $dump): string
	{
		if (Llvm_Verify::enabled()) Llvm_Verify::check($plan);
		if ($dump) fwrite(STDERR, json_encode($plan, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE) . "\n");
		return $writer->render($plan);
	}
}
