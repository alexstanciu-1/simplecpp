<?php

declare(strict_types=1);
namespace scpp\compiler;

/** The producer owns captures and locals; each advance borrows the consumer's output frame. */
trait Llvm_Generators
{
	private ?generator_type_definition $generator = null;

	private ?type_definition $async_result = null;

	/** @param string[] $inputs */
	public function coroutine_function(ast_function_declaration $function, string $symbol, array $inputs): string
	{
		$this->locals = [];
		$this->body = '';
		$this->has_receiver = false;
		$async = $function->is_async;
		$kind = $async ? 'task' : 'generator';
		$cursor = $this->call("scpp_llvm_{$kind}_new", 'ptr', ['ptr %caller']);
		$state = $this->call("scpp_llvm_{$kind}_state", 'ptr', ["ptr $cursor"]);
		$frame = $this->call("scpp_llvm_{$kind}_frame", 'ptr', ["ptr $state"]);
		$args = ["ptr $state", "ptr $frame"];
		$slots = ['ptr %state', 'ptr %frame'];
		if ($async) {
			$args[] = 'ptr %caller';
			$slots[] = 'ptr %output';
		}
		foreach ($function->parameters as $i => $parameter) {
			$capture = Llvm_Unit::register_int($parameter) ? 'scpp_llvm_literal_int' : 'scpp_llvm_take_' . Llvm_Records::storage($parameter->type_def());
			$value = $this->call($capture, 'ptr', ["ptr $frame", $inputs[$i]]);
			$args[] = "ptr $value";
			$slots[] = "ptr %capture$i";
			$this->locals[spl_object_id($parameter)] = "%capture$i";
		}
		$this->body .= "  %handle = call ptr @{$symbol}_start(" . implode(', ', $args) . ")\n";
		$this->call("scpp_llvm_{$kind}_bind", 'void', ["ptr $state", 'ptr %handle']);
		array_unshift($inputs, 'ptr %caller');
		$wrapper = "define ptr @$symbol(" . implode(', ', $inputs) . ") {\n$this->body  ret ptr $cursor\n}\n";

		$this->body = '';
		[$id, $handle] = $this->coroutine_start();
		$type = $function->return_type_def();
		$this->generator = $async ? null : $type;
		$this->async_result = $async ? $type : null;
		$this->returning_owner = $async && Llvm_Unit::frame_result($type) ? $type : null;
		$this->returning_integer = $async && $type === type_int64::instance();
		$this->returning_void = $type instanceof type_void;
		$this->returning_string = $this->returning_reference = false;
		try {
			if (!$this->block($function->body()->statements)) $this->body .= "  br label %complete\n";
		} finally {
			$this->generator = $this->async_result = null;
		}
		$this->body .= "complete:\n";
		if ($async && $type instanceof type_void) $this->call('scpp_llvm_task_complete', 'void', ['ptr %state', 'ptr null']);
		$this->coroutine_end($id, $handle);
		return $wrapper . "define internal ptr @{$symbol}_start(" . implode(', ', $slots) . ") presplitcoroutine {\n$this->body  ret ptr $handle\n}\n";
	}

	/** @return string[] Coroutine identity and native frame handle. */
	private function coroutine_start(): array
	{
		$id = $this->call('llvm.coro.id', 'token', ['i32 0', 'ptr null', 'ptr null', 'ptr null']);
		$size = $this->call('llvm.coro.size.i64', 'i64', []);
		$memory = $this->call('scpp_llvm_generator_alloc', 'ptr', ["i64 $size"]);
		$handle = $this->call('llvm.coro.begin', 'ptr', ["token $id", "ptr $memory"]);
		$this->suspend_coroutine(false);
		return [$id, $handle];
	}

	/** Emit final suspension and free the coroutine allocation on the destroy path. */
	private function coroutine_end(string $id, string $handle): void
	{
		$this->suspend_coroutine(true);
		$this->body .= "  unreachable\ndestroy:\n";
		$free = $this->call('llvm.coro.free', 'ptr', ["token $id", "ptr $handle"]);
		$this->call('scpp_llvm_generator_free', 'void', ["ptr $free"]);
		$this->body .= "  br label %suspended\nsuspended:\n";
		$this->call('llvm.coro.end', 'i1', ['ptr null', 'i1 false', 'token none']);
	}

	/** Direct async calls capture arguments before suspension. Synchronous await starts a nested scheduler. */
	private function await_call(ast_call_expression $call, bool $suspends): string
	{
		$callee = $call->function_def();
		$args = $this->declared_arguments($callee, $call);
		$task = $this->call(Llvm_Unit::symbol($callee), 'ptr', ['ptr %frame', ...$args]);
		if ($suspends) {
			$this->call('scpp_llvm_task_await', 'void', ['ptr %state', "ptr $task"]);
			$this->suspend_coroutine(false);
		} else $this->call('scpp_llvm_task_wait', 'void', ["ptr $task"]);
		$result = $this->call('scpp_llvm_task_result', 'ptr', ["ptr $task"]);
		if ($callee->return_type_def() instanceof record_type_definition) {
			return $this->call('scpp_llvm_stage_inline_record', 'ptr', ['ptr %frame', "ptr $result"]);
		}
		return $result;
	}

	private function suspend_coroutine(bool $final): void
	{
		$resume = 'resume.' . $this->next++;
		$status = $this->call('llvm.coro.suspend', 'i8', ['token none', $final ? 'i1 true' : 'i1 false']);
		$this->body .= "  switch i8 $status, label %suspended [ i8 0, label %$resume i8 1, label %destroy ]\n$resume:\n";
	}

	/** A yielded lvalue is a snapshot. A fresh collection can transfer its buffer to the consumer frame. */
	private function yield_slot(type_definition $type, ast_expression $expression, int $conversion /** uint16 */, string $output): string
	{
		$value = $this->converted($expression, $type, $conversion);
		$take = ($type instanceof integer_owner_type && $type->family === 'unique')
			|| (($type instanceof vector_type_definition || $type instanceof hash_type_definition) && self::fresh_collection($expression));
		$operation = $take ? 'take' : 'copy';
		return $this->call("scpp_llvm_{$operation}_" . Llvm_Records::storage($type), 'ptr', ["ptr $output", "ptr $value"]);
	}

	/** Publish a frame-owned entry before suspending the producer. */
	private function generator_yield(ast_yield_statement $statement): void
	{
		$mark = $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']);
		$output = $this->call('scpp_llvm_generator_destination', 'ptr', ['ptr %state']);
		$key = 'null';
		$key_type = $this->generator->iteration_key_type();
		if ($statement->key !== null) {
			$key = $this->yield_slot($key_type, $statement->key, $statement->key_conversion, '%frame');
			$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", 'i32 1']);
		}
		$type = $this->generator->iteration_value_type();
		$item = $this->yield_slot($type, $statement->value, $statement->conversion, $output);
		if ($statement->key !== null) {
			$key = $this->call('scpp_llvm_take_' . Llvm_Records::storage($key_type), 'ptr', ["ptr $output", "ptr $key"]);
		}
		$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", 'i32 0']);
		$this->call('scpp_llvm_generator_publish', 'void', ['ptr %state', "ptr $item", "ptr $key"]);
		$this->suspend_coroutine(false);
	}

	/** @return string[] Reusable value and key slots, iteration mark and receiver. */
	private function iterator_advance(ast_function_declaration $method, string $receiver, int $id): array
	{
		$args = ['ptr %frame'];
		$outputs = [];
		foreach ($method->parameters as $parameter) {
			$type = $parameter->type_def();
			if ($type instanceof record_type_definition) $slot = $this->construct($type, null);
			else {
				$initial = $type instanceof record_handle_definition || $type instanceof integer_owner_type || $type instanceof owned_callable_type
					|| $type instanceof hash_type_definition || $type instanceof vector_type_definition ? 'empty' : 'default';
				$slot = $this->call("scpp_llvm_{$initial}_" . Llvm_Records::storage($type), 'ptr', ['ptr %frame']);
			}
			$args[] = "ptr $slot";
			$outputs[] = $slot;
		}
		$args[] = "ptr $receiver";
		$this->body .= "  br label %advance.$id\nadvance.$id:\n";
		$mark = $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']);
		$result = $this->call(Llvm_Unit::symbol($method), 'ptr', $args);
		$flag = $this->scalar_load('i8', $result);
		$this->body .= "  %live$id = icmp ne i8 $flag, 0\n  br i1 %live$id, label %item.$id, label %done.$id\nitem.$id:\n";
		return [$outputs[0], $outputs[1] ?? 'null', $mark, $receiver];
	}

	/** @return string[] Item, optional key, iteration mark and borrowed cursor. */
	private function generator_advance(generator_type_definition $type, string $source, int $id, ?string $existing): array
	{
		// Foreach owns its output slots across advances. A failed next leaves their last values intact.
		$outputs = [];
		foreach (['item' => $type->iteration_value_type(), 'key' => $type->iteration_key_type()] as $role => $output) {
			if ($output === null) continue;
			if (!$output instanceof integer_owner_type && !$output instanceof vector_type_definition && !$output instanceof hash_type_definition
				&& !Llvm_Records::representation($output) instanceof shared_record_type_definition) continue;
			$storage = Llvm_Records::storage($output);
			$slot = $role === 'item' ? $existing : null;
			$outputs[$role] = [$storage, $slot ?? $this->call("scpp_llvm_empty_$storage", 'ptr', ['ptr %frame'])];
		}
		$this->body .= "  br label %advance.$id\nadvance.$id:\n";
		$mark = $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']);
		$next = $this->call('scpp_llvm_generator_next', 'i32', ["ptr $source", 'ptr %frame']);
		$this->body .= "  %live$id = icmp ne i32 $next, 0\n  br i1 %live$id, label %item.$id, label %done.$id\nitem.$id:\n";
		$item = $this->call('scpp_llvm_generator_item', 'ptr', ["ptr $source"]);
		$key = $type->iteration_key_type() === null ? 'null' : $this->call('scpp_llvm_generator_key', 'ptr', ["ptr $source"]);
		foreach ($outputs as $role => [$storage, $slot]) {
			$input = $role === 'item' ? $item : $key;
			$this->call("scpp_llvm_assign_move_$storage", 'void', ["ptr $slot", "ptr $input"]);
			if ($role === 'item') $item = $slot;
			else $key = $slot;
		}
		return [$item, $key, $mark, $source];
	}
}
