<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Fresh LLVM module assembler. Publication and native build are shared with llvm_try1. */
final class Scalar_Module
{
	/** @var array<string,string> Exact declarations needed by this module. */
	private array $imports = [];

	/** Render a plan without revisiting syntax or consulting foreign definitions. */
	private function render(Scalar_Plan $plan): string
	{
		if (getenv('SCPP_LLVM_DUMP_PLAN') === '1') fwrite(STDERR, json_encode($plan, JSON_THROW_ON_ERROR) . "\n");
		$params = implode(', ', array_map(self::typed(...), $plan->inputs));
		$linkage = $plan->name === 'scalar_entry' ? 'internal ' : '';
		$text = "define {$linkage}i64 @$plan->name($params) {\nentry:\n";
		foreach ($plan->slots as $slot) $text .= "  $slot->name = alloca i64, align 8\n";
		foreach ($plan->steps as $step) {
			[$op, $a] = $step;
			$b = $step[2] ?? null;
			if ($op === 'call') {
				$types = implode(', ', array_map(static fn(Scalar_Value $v): string => $v->kind->value, $step[3]));
				$this->imports[$b] = "declare i64 @$b($types)\n";
				$args = implode(', ', array_map(self::typed(...), $step[3]));
				$text .= "  $a->name = call i64 @$b($args)\n";
				continue;
			}
			$text .= match ($op) {
				'label' => "$a:\n",
				'jump' => "  br label %$a\n",
				'branch' => "  br i1 $a->name, label %$b, label %$step[3]\n",
				'load' => "  $a->name = load i64, ptr $b->name, align 8\n",
				'store' => "  store i64 $a->name, ptr $b->name, align 8\n",
				'binary' => "  $a->name = " . ($a->kind === Scalar_Kind::predicate ? 'icmp ' : '')
					. "$b i64 {$step[3]->name}, {$step[4]->name}\n",
				'return' => "  ret i64 $a->name\n",
			};
		}
		return $text . "}\n";
	}

	private static function typed(Scalar_Value $value): string
	{
		return $value->kind->value . ' ' . $value->name;
	}

	/** Plan and release one body at a time. @param list<ast_statement>|null $entry */
	public static function emit(ast_file_node $file, ?array $entry): string
	{
		$module = new self();
		$text = '';
		$defined = [];
		foreach ($file->declaration_nodes as $node) {
			if ($entry !== null && $node === $file->main()) continue;
			if (!$node instanceof ast_function_declaration || $node->body() === null) Scalar_Plan::unsupported($node);
			$name = Scalar_Plan::symbol($node);
			$defined[$name] = true;
			$text .= $module->render(new Scalar_Plan($name, $node, $node->body()->statements));
		}
		if ($entry !== null) {
			$text .= $module->render(new Scalar_Plan('scalar_entry', null, $entry));
			// Preserve the existing checked exit and exception boundary without a value frame.
			$text .= <<<'IR'
declare i32 @scpp_llvm_run_entry(ptr)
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
define i32 @main() {
  %result = call i32 @scpp_llvm_run_entry(ptr @scalar_exit)
  ret i32 %result
}

IR;
		}
		return "; scpp LLVM fresh\n" . implode('', array_diff_key($module->imports, $defined)) . $text;
	}
}
