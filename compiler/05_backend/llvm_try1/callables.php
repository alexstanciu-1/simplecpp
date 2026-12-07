<?php

declare(strict_types=1);
namespace scpp\compiler;

/** The private callable ABI passes stable argument slots and a separate caller result frame. */
trait Llvm_Callables
{
	private bool $lambda_body = false;

	/** A by-value parameter in a one-input callable lives in the invocation's independent argument slot. */
	private static function single_callable_input(callback_type_definition $signature): bool
	{
		if (count($signature->inputs) !== 1 || $signature->variadic_slot !== null
			|| $signature->input_mode(0) !== passing_mode::value) return false;
		$input = $signature->inputs[0];
		return $input instanceof vector_type_definition || $input instanceof hash_type_definition || self::shared_value($input);
	}

	/** Materialize a named target or closure and emit its private invocation entry. */
	private function callable_value(ast_callable_reference|ast_lambda_expression $value, bool $erase = false): string
	{
		$id = $this->next++;
		$name = "callable.$id";
		$target = $this->call('scpp_llvm_callable_new', 'ptr', ['ptr %frame', "ptr @$name"]);
		if ($value instanceof ast_callable_reference) {
			$function = $value->implementation();
			$saved = $this->body;
			$this->body = '';
			$args = [];
			foreach ($function->parameters as $i => $parameter) {
				$slot = $this->callable_argument_slot($i);
				$args[] = Llvm_Unit::register_int($parameter) ? 'i64 ' . $this->scalar_load('i64', $slot) : "ptr $slot";
			}
			$result = $function->return_type_def();
			$ir = $function->returns_reference ? 'ptr' : ($result instanceof type_void ? 'void' : ($result === type_int64::instance() ? 'i64' : 'ptr'));
			if ($ir === 'ptr' && !$function->returns_reference) array_unshift($args, 'ptr %caller');
			$symbol = Llvm_Unit::symbol($function);
			if (self::expression_input($function) !== null) $symbol .= '_expression';
			$address = $this->call($symbol, $ir, $args);
			if ($ir === 'void') $address = 'null';
			if ($ir === 'i64') $address = $this->call('scpp_llvm_literal_int', 'ptr', ['ptr %caller', "i64 $address"]);
			$this->body .= "  ret ptr $address\n";
			$this->globals .= "define internal ptr @$name(ptr %frame, ptr %caller, ptr %env, ptr %args) {\n$this->body}\n";
			$this->body = $saved;
			return $target;
		}

		$type = $value->type_def();
		$move_captures = false;
		foreach ($value->captures as $capture) {
			$input = $this->converted($capture->initializer, $capture->type_def(), $capture->initialization());
			$copier = 'null';
			if (!$capture->by_reference) {
				$copy = 'scpp_llvm_copy_' . Llvm_Records::storage($capture->type_def());
				$this->declarations[$copy] = "declare ptr @$copy(ptr, ptr)\n";
				$copier = "@$copy";
				$captured = $capture->type_def();
				if ($captured instanceof record_type_definition || $captured instanceof lambda_type_definition) {
					$move_captures = true;
					$move = $captured instanceof lambda_type_definition ? 'scpp_llvm_move_captured_lambda' : 'scpp_llvm_move_captured_record';
					$this->declarations[$move] = "declare void @$move(ptr, ptr)\n";
					$this->call('scpp_llvm_callable_capture_movable', 'void', ["ptr $target", "ptr $input", "ptr $copier", "ptr @$move"]);
					continue;
				}
			}
			$this->call('scpp_llvm_callable_capture', 'void', ["ptr $target", "ptr $input", "ptr $copier"]);
		}
		if ($type->borrows_receiver) $this->call('scpp_llvm_callable_capture', 'void', ["ptr $target", 'ptr %self', 'ptr null']);
		$outer = [$this->body, $this->locals, $this->loops, $this->region, $this->caught, $this->external_transfers,
			$this->returning_void, $this->returning_reference, $this->returning_owner, $this->returning_string, $this->returning_integer,
			$this->lambda_body, $this->has_receiver];
		$this->body = '';
		$this->locals = $this->loops = $this->external_transfers = [];
		$this->region = false;
		$this->caught = null;
		$this->lambda_body = true;
		$this->has_receiver = $type->borrows_receiver;
		$result = $type->signature->result;
		$this->returning_void = $result instanceof type_void;
		$this->returning_reference = $value->returns_reference;
		$this->returning_integer = !$value->returns_reference && $result === type_int64::instance();
		$this->returning_string = false;
		$this->returning_owner = !$value->returns_reference && Llvm_Unit::frame_result($result) ? $result : null;
		$expression_input = self::single_callable_input($type->signature) ? 0 : self::expression_input($type->signature);
		foreach ($value->parameters as $i => $parameter) {
			$slot = $this->callable_argument_slot($i);
			if ($i !== $expression_input && $parameter->mode === passing_mode::value && !$parameter->type_def() instanceof segment_type) {
				$slot = $this->call('scpp_llvm_take_' . Llvm_Records::storage($parameter->type_def()), 'ptr', ['ptr %frame', "ptr $slot"]);
			}
			$this->locals[spl_object_id($parameter)] = $slot;
		}
		foreach ($value->captures as $i => $capture) {
			$this->locals[spl_object_id($capture)] = $this->call('scpp_llvm_callable_slot', 'ptr', ['ptr %env', "i32 $i"]);
		}
		if ($type->borrows_receiver) {
			$index = count($value->captures);
			$this->declarations['scpp_llvm_callable_slot'] = "declare ptr @scpp_llvm_callable_slot(ptr, i32)\n";
			$this->body .= "  %self = call ptr @scpp_llvm_callable_slot(ptr %env, i32 $index)\n";
		}
		if ($value->body instanceof ast_block) {
			if (!$this->block($value->body->statements)) $this->body .= $this->returning_void ? "  ret ptr null\n" : "  unreachable\n";
		} else {
			$operand = $this->converted($value->body, $result, $value->conversion);
			$operand = $this->collection_result($value->body, $operand);
			if ($this->returning_integer) $operand = $this->scalar_load('i64', $operand);
			$this->emit_return($this->returning_void ? 'void' : ($this->returning_integer ? 'i64' : 'ptr'), $operand);
		}
		$this->globals .= "define internal ptr @$name(ptr %frame, ptr %caller, ptr %env, ptr %args) {\n$this->body}\n";
		[$this->body, $this->locals, $this->loops, $this->region, $this->caught, $this->external_transfers,
			$this->returning_void, $this->returning_reference, $this->returning_owner, $this->returning_string, $this->returning_integer,
			$this->lambda_body, $this->has_receiver] = $outer;
		return $erase && $move_captures ? $this->call('scpp_llvm_erase_callable', 'ptr', ['ptr %frame', "ptr $target"]) : $target;
	}

	private function callable_argument_slot(int $i): string
	{
		$this->body .= "  %input$i = getelementptr ptr, ptr %args, i64 $i\n  %slot$i = load ptr, ptr %input$i\n";
		return "%slot$i";
	}

	/** Probe each index before evaluating the next one. Intermediate checked reads are value copies. */
	private function callable_presence(ast_index_expression $leaf): string
	{
		$base = $leaf;
		$path = [];
		while ($base instanceof ast_index_expression) {
			$path[] = $base;
			$base = $base->receiver;
		}
		$receiver = $this->value($base);
		$id = $this->next++;
		foreach (array_reverse($path) as $index => $access) {
			$key = $this->value($access->index);
			$storage = Llvm_Records::storage($access->receiver->type_def());
			$args = ['ptr %frame', "ptr $receiver", "ptr $key"];
			if ($access === $leaf) {
				$present = $this->call("scpp_llvm_isset_$storage", 'ptr', $args);
				break;
			}
			$receiver = $this->call("scpp_llvm_lookup_$storage", 'ptr', $args);
			$this->body .= "  %found.$id.$index = icmp ne ptr $receiver, null\n  br i1 %found.$id.$index, label %probe.$id.$index, label %absent.$id\nprobe.$id.$index:\n";
		}
		if (count($path) === 1) return $present;
		$this->body .= "  br label %present.$id\npresent.$id:\n  br label %probed.$id\nabsent.$id:\n";
		$absent = $this->call('scpp_llvm_literal_bool', 'ptr', ['ptr %frame', 'i32 0']);
		$this->body .= "  br label %probed.$id\nprobed.$id:\n  %presence.$id = phi ptr [$present, %present.$id], [$absent, %absent.$id]\n";
		return "%presence.$id";
	}

	/** Select the target before staging supplied inputs and omitted defaults. */
	private function invoke_callable(ast_call_expression $call): string
	{
		$binding = $call->callable_binding();
		$type = $binding?->type_def() ?? $call->receiver->type_def();
		$signature = $type instanceof callback_type_definition ? $type : $type->signature;
		$snapshot = $type instanceof owned_callable_type && Call_Arguments::snapshot_callable($call, $signature);
		$selection = $snapshot ? $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']) : null;
		$target = $binding === null ? $this->value($call->receiver) : $this->local_address($binding);
		if ($selection !== null) {
			if ($binding !== null || !self::fresh_callable($call->receiver)) $target = $this->copy($type, $target);
			else $target = $this->call('scpp_llvm_take_callable', 'ptr', ['ptr %frame', "ptr $target"]);
			$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $selection", 'i32 1']);
		}
		$lambda = $type instanceof lambda_type_definition ? $binding?->initializer : null;
		$owns_input = $type instanceof owned_callable_type && self::single_callable_input($signature);
		$expression_input = self::expression_input($signature);
		// A borrowed callback needs no target copy, but its operands still have
		// separate full expressions when more than one can observe effects.
		$sensitive = 0;
		foreach ($call->arguments as $position => $argument) {
			$slot = $call instanceof ast_named_call ? $call->named->slots[$position] : $position;
			if ($signature->variadic_slot !== null && $slot >= $signature->variadic_slot) break;
			if (!Call_Arguments::inert_literal_argument($argument, $signature->inputs[$slot], $call->conversion($position))) ++$sensitive;
		}
		$ordered = $snapshot || $sensitive > 1 || $signature->variadic_slot !== null;
		$staged = $expression_input !== null && $ordered;
		$tail = ($call->unpacked ?? false) ? null : $signature->variadic_slot;
		$mark = $staged || $tail !== null ? $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']) : null;
		$inputs = [];
		foreach ($call->arguments as $position => $argument) {
			if ($tail !== null && $position >= $tail) break;
			$slot = $call instanceof ast_named_call ? $call->named->slots[$position] : $position;
			$input = $signature->inputs[$slot];
			$projected = $ordered && $signature->input_mode($slot) === passing_mode::value && self::temporary_projection($argument);
			$input_mark = ($staged && $slot === $expression_input) || $projected
				? $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']) : null;
			$address = $this->converted($argument, $input, $call->conversion($position));
			$inputs[$slot] = $signature->input_mode($slot) === passing_mode::value
				? $this->value_argument($input, $argument, $address, self::shared_value($input)) : $address;
			if ($input_mark !== null) $this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $input_mark", 'i32 1']);
		}
		foreach ($lambda?->parameters ?? [] as $slot => $parameter) {
			if ($slot !== $tail && !isset($inputs[$slot])) {
				$address = $this->converted($parameter->default_value, $parameter->type_def(), $parameter->default_conversion());
				$inputs[$slot] = $this->value_argument($parameter->type_def(), $parameter->default_value, $address);
			}
		}
		if ($tail !== null) $inputs[$tail] = $this->variadic_pack($signature->inputs[$tail], $call, $tail);
		if ($owns_input) {
			$take = 'scpp_llvm_take_' . Llvm_Records::native_storage(Llvm_Records::storage($signature->inputs[0]));
			$this->declarations[$take] = "declare ptr @$take(ptr, ptr)\n";
			$result = $this->call('scpp_llvm_invoke_owned_input', 'ptr', ['ptr %frame', "ptr $target", "ptr $inputs[0]", "ptr @$take"]);
		} else {
			if ($expression_input !== null && $type instanceof owned_callable_type && !$staged) {
				// Only the erased parameter ends at invocation; its receiver and source temporaries may outlive it.
				$mark = $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']);
				$storage = Llvm_Records::storage($signature->inputs[$expression_input]);
				$inputs[$expression_input] = $this->call("scpp_llvm_take_$storage", 'ptr', ['ptr %frame', 'ptr ' . $inputs[$expression_input]]);
			}
			$address = $this->argument_array($inputs);
			$result = $this->call('scpp_llvm_invoke', 'ptr', ['ptr %frame', "ptr $target", "ptr $address"]);
		}
		if ($mark !== null) {
			$keep = $signature->reference_origin === null && !$signature->result instanceof type_void;
			$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", $keep ? 'i32 1' : 'i32 0']);
		}
		if ($snapshot) $this->call('scpp_llvm_reset_callable', 'void', ["ptr $target"]);
		return $result;
	}

	/** @param string[] $inputs Evaluated operand slots in ABI order. Each invocation site reuses its stack array. */
	private function argument_array(array $inputs /** list<string> */): string
	{
		$id = $this->next++;
		$layout = '[' . count($inputs) . ' x ptr]';
		$address = 'null';
		if ($inputs !== []) {
			$address = "%arguments$id";
			$this->body = "  $address = alloca $layout\n" . $this->body;
			foreach ($inputs as $i => $input) {
				$this->body .= "  %input.$id.$i = getelementptr $layout, ptr $address, i32 0, i32 $i\n  store ptr $input, ptr %input.$id.$i\n";
			}
		}
		return $address;
	}
}
