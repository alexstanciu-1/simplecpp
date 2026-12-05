<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Render a completed plan. No AST, ownership or transport decisions belong here. */
final class Llvm_Writer
{
	/** @var array<string,string> Native declarations used in this module. */
	public array $imports = [];

	/** Provider callback for complete destruction and partial member cleanup. */
	public function destroy(string $name, Plain_Layout $layout, ?Function_Abi $method): string
	{
		$text = "define void @$name(ptr %self, i64 %ready) {\n";
		if ($method) {
			$text .= "  %ok = icmp ne i64 %ready, 0\n  br i1 %ok, label %body, label %members\nbody:\n";
			$text .= "  call i64 @$method->name(ptr %self)\n  br label %members\nmembers:\n";
		}
		return $text . $this->drop_members($layout, '%self') . "  ret void\n}\n";
	}

	/** Destroy the embedded leaves of each record in reverse declaration order. */
	private function drop_members(Plain_Layout $layout, string $address): string
	{
		$text = '';
		foreach (array_reverse($layout->members, true) as $i => $member) {
			$field = $address . '_m' . $i;
			$text .= "  $field = getelementptr $layout->type, ptr $address, i32 0, i32 $i\n";
			$text .= $member instanceof Plain_Layout ? $this->drop_members($member, $field)
				: $this->native(new Plan_Native($member->drop, [new Plan_Value(Plan_Kind::address, $field)]), '');
		}
		return $text;
	}

	/** Render each named instruction with transport spelling from its signature. */
	public function render(Function_Plan $plan): string
	{
		$abi = $plan->abi;
		$params = $abi->bind($plan->inputs, '%out');
		$linkage = $abi->name === 'scalar_entry' ? 'internal ' : '';
		$personality = '';
		if ($plan->life->unwind) {
			$personality = ' personality ptr @__gxx_personality_v0';
			$this->imports['personality'] = "declare i32 @__gxx_personality_v0(...)\n";
		}
		foreach ($plan->tables as $name => $_) $this->imports[$name] = "@$name = external constant ptr\n";
		foreach ($plan->vectors as $id => $vector) {
			if (isset($this->imports[$id])) continue;
			if ($vector->keyed) {
				foreach (['copy' => 'ptr, ptr, ptr', 'relocate' => 'ptr, ptr, ptr, i64, ptr', 'drop' => 'ptr, ptr', 'construct' => 'ptr, ptr, ptr, ptr'] as $name => $args) {
					$this->imports['fresh_entry_' . $name] = "declare void @fresh_entry_$name($args)\n";
				}
				$this->imports['fresh_entry_hash'] = "declare i64 @fresh_entry_hash(ptr)\n";
			}
			foreach (['copy', 'move', 'drop', 'shift'] as $name) {
				$args = in_array($name, ['drop', 'shift'], true) ? 'ptr, i64, ptr' : 'ptr, ptr, i64, ptr';
				$this->imports['fresh_elements_' . $name] = "declare void @fresh_elements_$name($args)\n";
			}
			$this->imports[$id] = $vector->definition();
		}
		foreach ($plan->literals as $name => $bytes) {
			$escaped = $bytes === '' ? '' : '\\' . implode('\\', str_split(bin2hex($bytes), 2));
			$this->imports[$name] = "@$name = private constant [" . strlen($bytes) . " x i8] c\"$escaped\"\n";
		}
		$text = "define {$linkage}$abi->returns @$abi->name($params)$personality {\nentry:\n";
		foreach ($plan->slots as $slot) $text .= "  $slot->name = alloca " . ($slot->layout?->type ?? $slot->pointee->value) . ", align 8\n";
		$pads = [];
		foreach ($plan->steps as $i => $s) {
			if ($s instanceof Plan_Return) $abi->check_return($s->value);
			$edge = '';
			if (isset($plan->life->unwind[$i])) {
				$actions = $plan->life->unwind[$i];
				$key = implode('_', array_map('spl_object_id', $actions));
				$pads[$key] ??= [$i, $actions];
				$pad = $pads[$key][0];
				$edge = " to label %next$i unwind label %fail$pad\nnext$i:";
			}
			$text .= match ($s::class) {
				Plan_Switch::class => $this->dispatch($s),
				Plan_Label::class => "$s->name:\n",
				Plan_Jump::class => "  br label %$s->target\n",
				Plan_Branch::class => "  br i1 {$s->condition->name}, label %$s->yes, label %$s->no\n",
				Plan_Field::class => "  {$s->result->name} = getelementptr {$s->record->layout->type}, ptr {$s->record->name}, i32 0, i32 $s->index\n",
				Plan_Load::class => "  {$s->result->name} = load " . ($s->result->layout?->type ?? $s->result->kind->value) . ", ptr {$s->address->name}, align 8\n",
				Plan_Store::class => '  store ' . ($s->value->layout?->type ?? $s->value->kind->value) . " {$s->value->name}, ptr {$s->address->name}, align 8\n",
				Plan_Unary::class => "  {$s->result->name} = $s->opcode {$s->operand->kind->value} {$s->operand->name}"
					. ($s->opcode === 'sitofp' ? " to double\n" : "\n"),
				Plan_Binary::class => "  {$s->result->name} = " . ($s->result->kind === Plan_Kind::predicate ? ($s->left->kind === Plan_Kind::floating ? 'fcmp ' : 'icmp ') : '')
					. "$s->opcode {$s->left->kind->value} {$s->left->name}, {$s->right->name}\n",
				Plan_Call::class => $this->call($s, $edge),
				Plan_Unreachable::class => "  unreachable\n",
				Plan_Native::class => $this->native($s, $edge),
				Plan_Return::class => $s->value->layout instanceof Native_Layout
					? $this->native(new Plan_Native($s->value->layout->prefix . '_return', [new Plan_Value(Plan_Kind::address, '%out'), $s->value]), '') . "  ret void\n"
					: ($s->value->kind === Plan_Kind::address ? "  ret void\n" : ($abi->result->indirect
					? "  store {$abi->result->layout->type} {$s->value->name}, ptr %out, align 8\n  ret void\n"
					: "  ret $abi->returns {$s->value->name}\n")),
			};
		}
		foreach ($pads as [$id, $actions]) {
			$text .= "fail$id:\n  %error$id = landingpad { ptr, i32 } cleanup\n";
			foreach (array_reverse($actions) as $action) $text .= $this->native($action, '');
			$text .= "  resume { ptr, i32 } %error$id\n";
		}
		return $text . "}\n";
	}

	private function dispatch(Plan_Switch $switch): string
	{
		$cases = [];
		foreach ($switch->cases as $n => $label) $cases[] = "i64 $n, label %$label";
		return "  switch i64 {$switch->value->name}, label %$switch->default [ " . implode(' ', $cases) . " ]\n";
	}

	/** Render an explicitly planned private runtime call. */
	private function native(Plan_Native $step, string $edge): string
	{
		$name = $step->name === 'trivial_alloc' ? 'fresh_alloc' : 'fresh_' . $step->name;
		$types = $args = [];
		foreach ($step->arguments as $value) {
			$type = $value->kind === Plan_Kind::record ? $value->layout->type : $value->kind->value;
			$types[] = $type;
			$args[] = "$type $value->name";
			if (str_starts_with($value->name, '@destroy_')) $this->imports[substr($value->name, 1)] = "declare void $value->name(ptr, i64)\n";
		}
		$result = $step->result;
		$type = $result?->kind === Plan_Kind::record ? $result->layout->type : ($result?->kind->value ?? 'void');
		$definition = Inline_Owner::definition($step->name);
		if ($definition !== null) {
			$name = 'inline_' . $step->name;
			$this->imports[$name] ??= $definition . "\n";
		} else $this->imports[$name] = "declare $type @$name(" . implode(', ', $types) . ")\n";
		$prefix = $result ? "$result->name = " : '';
		$verb = $edge === '' ? 'call' : 'invoke';
		return "  {$prefix}$verb $type @$name(" . implode(', ', $args) . ")$edge\n";
	}

	/** Publish only signatures actually referenced by this module. */
	private function call(Plan_Call $call, string $edge): string
	{
		$abi = $call->abi;
		$abi->check_result($call->result);
		if ($call->target === null) $this->imports[$abi->name] = $abi->declaration;
		$target = $call->target?->name ?? '@' . $abi->name;
		$args = $abi->bind($call->arguments, $call->result->name);
		$prefix = $abi->result->indirect ? '' : $call->result->name . ' = ';
		$verb = $edge === '' ? 'call' : 'invoke';
		return "  {$prefix}$verb $abi->returns $target($args)$edge\n";
	}
}
