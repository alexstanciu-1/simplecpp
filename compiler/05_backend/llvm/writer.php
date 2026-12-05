<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Render a completed plan. No AST, ownership or transport decisions belong here. */
final class Llvm_Writer
{
	/** @var array<string,string> Native declarations used in this module. */
	public array $imports = [];

	/** Render each named instruction with transport spelling from its signature. */
	public function render(Function_Plan $plan): string
	{
		$abi = $plan->abi;
		$params = $abi->bind($plan->inputs, '%out');
		$linkage = $abi->name === 'scalar_entry' ? 'internal ' : '';
		$text = "define {$linkage}$abi->returns @$abi->name($params) {\nentry:\n";
		foreach ($plan->slots as $slot) $text .= "  $slot->name = alloca " . ($slot->layout?->type ?? 'i64') . ", align 8\n";
		foreach ($plan->steps as $s) {
			if ($s instanceof Plan_Return) $abi->check_return($s->value);
			$text .= match ($s::class) {
				Plan_Label::class => "$s->name:\n",
				Plan_Jump::class => "  br label %$s->target\n",
				Plan_Branch::class => "  br i1 {$s->condition->name}, label %$s->yes, label %$s->no\n",
				Plan_Field::class => "  {$s->result->name} = getelementptr {$s->record->layout->type}, ptr {$s->record->name}, i32 0, i32 $s->index\n",
				Plan_Load::class => "  {$s->result->name} = load " . ($s->result->layout?->type ?? 'i64') . ", ptr {$s->address->name}, align 8\n",
				Plan_Store::class => '  store ' . ($s->value->layout?->type ?? 'i64') . " {$s->value->name}, ptr {$s->address->name}, align 8\n",
				Plan_Binary::class => "  {$s->result->name} = " . ($s->result->kind === Plan_Kind::predicate ? 'icmp ' : '')
					. "$s->opcode i64 {$s->left->name}, {$s->right->name}\n",
				Plan_Call::class => $this->call($s),
				Plan_Return::class => $abi->result->indirect
					? "  store {$abi->result->layout->type} {$s->value->name}, ptr %out, align 8\n  ret void\n"
					: "  ret $abi->returns {$s->value->name}\n",
			};
		}
		return $text . "}\n";
	}

	/** Publish only signatures actually referenced by this module. */
	private function call(Plan_Call $call): string
	{
		$abi = $call->abi;
		$abi->check_result($call->result);
		$this->imports[$abi->name] = $abi->declaration;
		$args = $abi->bind($call->arguments, $call->result->name);
		$prefix = $abi->result->indirect ? '' : $call->result->name . ' = ';
		return "  {$prefix}call $abi->returns @$abi->name($args)\n";
	}
}
