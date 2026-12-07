<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Render a completed plan. No AST, ownership or transport decisions belong here. */
final class Llvm_Writer
{
	/** @var array<string,string> Native declarations used in this module. */
	public array $imports = [];

	public function literal(string $name, string $bytes): void
	{
		$escaped = $bytes === '' ? '' : '\\' . implode('\\', str_split(bin2hex($bytes), 2));
		$this->imports[$name] = "@$name = private constant [" . strlen($bytes) . " x i8] c\"$escaped\"\n";
	}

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
			$index = $layout->indices[$i] ?? $i;
			$text .= "  $field = getelementptr $layout->type, ptr $address, i32 0, i32 $index\n";
			if ($i === 0 && $layout->base_destroy !== null) {
				$callback = $layout->base_destroy;
				$this->imports[$callback] = "declare void @$callback(ptr, i64)\n";
				$ready = $address . '_base_ready';
				$flag = Plain_Layout::BASE_READY;
				$text .= "  {$ready}_ptr = getelementptr $layout->type, ptr $address, i32 0, i32 $flag\n";
				$text .= "  $ready = load i64, ptr {$ready}_ptr, align 8\n  call void @$callback(ptr $field, i64 $ready)\n";
				continue;
			}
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
		$linkage = ($abi->name === 'scalar_entry' || str_starts_with($abi->name, 'closure_')) ? 'internal ' : '';
		$personality = '';
		if ($plan->life->unwind) {
			$personality = ' personality ptr @__gxx_personality_v0';
			$this->imports['personality'] = "declare i32 @__gxx_personality_v0(...)\n";
		}
		$this->imports += $plan->function_addresses + $plan->globals;
		foreach ($plan->tables as $name => $_) $this->imports[$name] = "@$name = external constant ptr\n";
		foreach ($plan->vectors as $id => $vector) {
			if (isset($this->imports[$id])) continue;
			if ($vector->keyed) {
				$entry = $vector->entry_prefix();
				foreach (['copy' => 'ptr, ptr, ptr', 'relocate' => 'ptr, ptr, ptr, i64, ptr', 'drop' => 'ptr, ptr', 'construct' => 'ptr, ptr, ptr, ptr'] as $name => $args) {
					$this->imports[$entry . '_' . $name] = "declare void @{$entry}_$name($args)\n";
				}
				$this->imports[$entry . '_hash'] = "declare i64 @{$entry}_hash(ptr)\n";
			}
			foreach (['copy', 'move', 'drop', 'shift'] as $name) {
				$args = in_array($name, ['drop', 'shift'], true) ? 'ptr, i64, ptr' : 'ptr, ptr, i64, ptr';
				$this->imports['fresh_elements_' . $name] = "declare void @fresh_elements_$name($args)\n";
			}
			$this->imports[$id] = $vector->definition();
		}
		foreach ($plan->literals as $name => $bytes) $this->literal($name, $bytes);
		$text = "define {$linkage}$abi->returns @$abi->name($params)$personality {\nentry:\n";
		foreach ($plan->slots as $slot) $text .= "  $slot->name = alloca " . ($slot->layout?->type ?? $slot->pointee->ir()) . ", align 8\n";
		$pads = [];
		foreach ($plan->steps as $i => $s) {
			if ($s instanceof Plan_Return) $abi->check_return($s->value);
			$edge = '';
			if (isset($plan->life->unwind[$i])) {
				$actions = $plan->life->unwind[$i];
				$key = implode('_', array_map('spl_object_id', $actions));
				$handler = $plan->life->handlers[$i] ?? null;
				if ($handler !== null) $key .= ':' . $handler->label;
				$pads[$key] ??= [$i, $actions, $handler];
				$pad = $pads[$key][0];
				$edge = " to label %next$i unwind label %fail$pad\nnext$i:";
			}
			$text .= match ($s::class) {
				Plan_Switch::class => $this->dispatch($s),
				Plan_Label::class => "$s->name:\n",
				Plan_Jump::class => "  br label %$s->target\n",
				Plan_Branch::class => "  br i1 {$s->condition->name}, label %$s->yes, label %$s->no\n",
				Plan_Field::class => "  {$s->result->name} = getelementptr {$s->record->layout->type}, ptr {$s->record->name}, i32 0, i32 " . ($s->record->layout->indices[$s->index] ?? $s->index) . "\n",
				Plan_Load::class => "  {$s->result->name} = load " . ($s->result->layout?->type ?? $s->result->kind->ir()) . ", ptr {$s->address->name}, align " . $s->result->kind->alignment() . "\n",
				Plan_Store::class => '  store ' . ($s->value->layout?->type ?? $s->value->kind->ir()) . " {$s->value->name}, ptr {$s->address->name}, align " . $s->value->kind->alignment() . "\n",
				Plan_Unary::class => "  {$s->result->name} = $s->opcode {$s->operand->kind->ir()} {$s->operand->name}"
					. ($s->opcode !== 'fneg' ? " to {$s->result->kind->ir()}\n" : "\n"),
				Plan_Binary::class => "  {$s->result->name} = " . ($s->result->kind === Plan_Kind::predicate ? ($s->left->kind === Plan_Kind::floating ? 'fcmp ' : 'icmp ') : '')
					. "$s->opcode {$s->left->kind->ir()} {$s->left->name}, {$s->right->name}\n",
				Plan_Call::class => $this->call($s, $edge),
				Plan_Owner_Identity::class => "  {$s->result->name} = icmp eq ptr {$s->left->name}, {$s->right->name}\n",
				Plan_Unreachable::class => "  unreachable\n",
				Plan_Native::class => $this->native($s, $edge),
				Plan_Return::class => $abi->result->reference ? "  ret ptr {$s->value->name}\n" : ($s->value->layout instanceof Native_Layout
					? $this->native(new Plan_Native($s->value->layout->prefix . '_return', [new Plan_Value(Plan_Kind::address, '%out'), $s->value]), '') . "  ret void\n"
					: ($s->value->kind === Plan_Kind::address ? "  ret void\n" : ($abi->result->indirect
					? "  store {$abi->result->layout->type} {$s->value->name}, ptr %out, align 8\n  ret void\n"
					: "  ret $abi->returns {$s->value->name}\n"))),
			};
		}
		foreach ($pads as [$id, $actions, $handler]) {
			$typed = $handler?->binding->layout->prefix === 'exception';
			$native = $typed ? $handler->native : $handler;
			$clause = ($typed ? ' catch ptr @_ZTIN4scpp9exceptionE' : '') . ($native === null ? '' : ' catch ptr null');
			$text .= "fail$id:\n  %error$id = landingpad { ptr, i32 } cleanup$clause\n";
			if ($typed) {
				$this->imports['exception_rtti'] = "@_ZTIN4scpp9exceptionE = external constant ptr\n";
				$this->imports['typeid'] = "declare i32 @llvm.eh.typeid.for(ptr)\n";
				$this->imports['begin_catch'] = "declare ptr @__cxa_begin_catch(ptr)\n";
				$this->imports['end_catch'] = "declare void @__cxa_end_catch()\n";
				foreach (array_reverse(array_slice($actions, $handler->depth)) as $action) $text .= $this->native($action, '');
				$text .= "  %selector$id = extractvalue { ptr, i32 } %error$id, 1\n  %type$id = call i32 @llvm.eh.typeid.for(ptr @_ZTIN4scpp9exceptionE)\n";
				$text .= "  %matches$id = icmp eq i32 %selector$id, %type$id\n  br i1 %matches$id, label %handle$id, label %escape$id\nhandle$id:\n";
				$text .= "  %unwind$id = extractvalue { ptr, i32 } %error$id, 0\n  %caught_object$id = call ptr @__cxa_begin_catch(ptr %unwind$id)\n";
				$text .= $this->native(new Plan_Native('exception_copy', [$handler->binding, new Plan_Value(Plan_Kind::address, "%caught_object$id")]), '');
				$text .= "  call void @__cxa_end_catch()\n  br label %{$handler->label}\nescape$id:\n";
				$actions = array_slice($actions, 0, $handler->depth);
			}
			if ($native !== null) {
				$this->imports['begin_catch'] = "declare ptr @__cxa_begin_catch(ptr)\n";
				$this->imports['end_catch'] = "declare void @__cxa_end_catch()\n";
				foreach (array_reverse(array_slice($actions, $native->depth)) as $action) $text .= $this->native($action, '');
				$text .= "  %pending_error$id = extractvalue { ptr, i32 } %error$id, 0\n  call ptr @__cxa_begin_catch(ptr %pending_error$id)\n";
				$text .= $this->native(new Plan_Native('pending_capture', [$native->binding]), '');
				$text .= "  call void @__cxa_end_catch()\n  br label %{$native->label}\n";
				continue;
			}
			foreach (array_reverse($actions) as $action) $text .= $this->native($action, '');
			$text .= "  resume { ptr, i32 } %error$id\n";
		}
		return $text . "}\n";
	}

	private function dispatch(Plan_Switch $switch): string
	{
		$cases = [];
		$type = $switch->value->kind->ir();
		foreach ($switch->cases as $n => $label) $cases[] = "$type $n, label %$label";
		return "  switch $type {$switch->value->name}, label %$switch->default [ " . implode(' ', $cases) . " ]\n";
	}

	/** Render an explicitly planned private runtime call. */
	private function native(Plan_Native $step, string $edge): string
	{
		$name = $step->name === 'trivial_alloc' ? 'fresh_alloc' : 'fresh_' . $step->name;
		$types = $args = [];
		foreach ($step->arguments as $value) {
			$type = $value->kind === Plan_Kind::record ? $value->layout->type : $value->kind->ir();
			$types[] = $type;
			$args[] = "$type $value->name";
			if (str_starts_with($value->name, '@destroy_')) $this->imports[substr($value->name, 1)] = "declare void $value->name(ptr, i64)\n";
		}
		$result = $step->result;
		$type = $result?->kind === Plan_Kind::record ? $result->layout->type : ($result?->kind->ir() ?? 'void');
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
