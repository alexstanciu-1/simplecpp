<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Region callbacks have their own runtime frame and borrow enclosing stable storage slots. */
trait Llvm_Exception_Regions
{
	/** Publish the selected result before destroying the lexical frame that holds it. */
	private function emit_return(string $ir, string $value, ?ast_expression $expression = null, bool $replay = false): void
	{
		if (!$this->region && $this->lambda_body) {
			if ($ir === 'void') $value = 'null';
			elseif ($ir === 'i64') $value = $this->call('scpp_llvm_literal_int', 'ptr', ['ptr %caller', "i64 $value"]);
			elseif (!$this->returning_reference) {
				$type = $this->returning_owner ?? type_string::instance();
				$op = $type instanceof vector_type_definition || $type instanceof hash_type_definition || $type instanceof owned_callable_type || ($type instanceof integer_owner_type && $type->family === 'unique') ? 'take' : 'copy';
				$value = $this->call("scpp_llvm_{$op}_" . Llvm_Records::storage($type), 'ptr', ['ptr %caller', "ptr $value"]);
			}
			$this->body .= "  ret ptr $value\n";
			return;
		}
		if (!$this->region && $this->async_result !== null) {
			if ($ir === 'i64') $value = $this->call('scpp_llvm_literal_int', 'ptr', ['ptr %output', "i64 $value"]);
			elseif ($ir === 'ptr') {
				$type = $this->async_result;
				if ($type instanceof record_type_definition) {
					// The promise accepts a value parameter, then moves its members into result storage.
					if ($expression !== null && !self::fresh_record($expression)) {
						$value = $this->record_return_operand($expression, $value);
					}
					$value = $this->call('scpp_llvm_stage_inline_record', 'ptr', ['ptr %frame', "ptr $value"]);
				}
				$op = $type instanceof record_type_definition || $type instanceof vector_type_definition || $type instanceof hash_type_definition || ($type instanceof integer_owner_type && $type->family === 'unique') ? 'take' : 'copy';
				$value = $this->call("scpp_llvm_{$op}_" . Llvm_Records::storage($type), 'ptr', ['ptr %output', "ptr $value"]);
			}
			if ($ir !== 'void') $this->call('scpp_llvm_task_complete', 'void', ['ptr %state', "ptr $value"]);
			$this->body .= "  br label %complete\n";
			return;
		}
		$fresh_record = $this->returning_owner instanceof record_type_definition && ($replay || ($expression !== null
			&& $expression->type_def() === $this->returning_owner && self::fresh_record($expression)));
		if (!$this->region) {
			if ($this->returning_owner instanceof record_type_definition && !$this->elide_record_local && !$fresh_record) {
				$value = $this->record_return_operand($expression, $value);
			}
			$this->body .= '  ret ' . $ir . ($ir === 'void' ? '' : ' ' . $value) . "\n";
			return;
		}
		if ($ir === 'ptr' && !$this->returning_reference) {
			$type = $this->returning_owner ?? type_string::instance();
			$fresh_collection = ($type instanceof vector_type_definition || $type instanceof hash_type_definition)
				&& ($replay || ($expression !== null && self::fresh_collection($expression)));
			$fresh_callable = $type instanceof owned_callable_type && ($replay || ($expression !== null && self::fresh_callable($expression)));
			$op = $fresh_record || $fresh_collection || $fresh_callable || ($type instanceof integer_owner_type && $type->family === 'unique') ? 'take' : 'copy';
			$value = $this->call("scpp_llvm_{$op}_" . Llvm_Records::storage($type), 'ptr', ['ptr %saved', "ptr $value"]);
		}
		if ($ir !== 'void') $this->body .= "  store $ir $value, ptr %result\n";
		$this->region_exit(1);
	}

	/** Named value locals and parameters can move on return. A field or alias still belongs to its source. */
	private function record_return_operand(ast_expression $expression, string $address): string
	{
		$local = $expression instanceof ast_name_expression ? $expression->local_binding() : null;
		if (($local instanceof ast_local_declaration && $local::class === ast_local_declaration::class)
			|| ($local instanceof ast_parameter_declaration && $local->mode === passing_mode::value)) {
			return $this->call('scpp_llvm_stage_inline_record', 'ptr', ['ptr %frame', "ptr $address"]);
		}
		return $this->copy($this->returning_owner, $address);
	}

	/** Resolve a local branch or return a stable transfer code to the enclosing region. */
	private function transfer(int $owner, bool $continuing): void
	{
		if (isset($this->loops[$owner])) {
			[$mark, $next, $end] = $this->loops[$owner];
			$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", 'i32 0']);
			$this->body .= '  br label %' . ($continuing ? $next : $end) . "\n";
			return;
		}
		if (!$this->region) throw new \LogicException('Unbound LLVM loop transfer');
		$key = $owner . '/' . (int)$continuing;
		if (!isset($this->external_transfers[$key])) {
			$this->external_transfers[$key] = [count($this->external_transfers) + 2, $owner, $continuing];
		}
		$this->region_exit($this->external_transfers[$key][0]);
	}

	private function region_exit(int $code): void
	{
		if ($this->async_result !== null && !$this->lambda_body) {
			$this->call('scpp_llvm_task_exit', 'void', ['ptr %state', "i32 $code"]);
			$this->body .= "  br label %complete\n";
		} else $this->body .= "  ret i32 $code\n";
	}

	/** @param string[] $args Frame, environment, result and lexical callbacks. The selected failure survives finally. */
	private function async_region_status(int $id, array $args): string
	{
		[$frame, $env, $result, $body, $handler, $finalizer] = $args;
		$start = function(string $fn, string $exception) use ($frame, $env, $result): string {
			$task = $this->call('scpp_llvm_task_region', 'ptr', ['ptr %state', $frame, $env, $result, $fn, "ptr $exception"]);
			$this->suspend_coroutine(false);
			return $task;
		};
		$pending = $start($body, 'null');
		if ($handler !== 'ptr null') {
			$caught = $this->call('scpp_llvm_task_exception', 'ptr', ["ptr $pending"]);
			$this->body .= "  %has.error$id = icmp ne ptr $caught, null\n  br i1 %has.error$id, label %handle.$id, label %skip.$id\nhandle.$id:\n";
			$handled = $start($handler, $caught);
			$this->call('scpp_llvm_task_forget_exception', 'void', ["ptr $pending"]);
			$this->body .= "  br label %handled.$id\nhandled.$id:\n  br label %unwind.$id\nskip.$id:\n  br label %unwind.$id\nunwind.$id:\n"
				. "  %pending$id = phi ptr [$handled, %handled.$id], [$pending, %skip.$id]\n";
			$pending = "%pending$id";
		}
		if ($finalizer !== 'ptr null') {
			$final = $start($finalizer, 'null');
			$this->call('scpp_llvm_task_status', 'i32', ["ptr $final"]);
		}
		return $this->call('scpp_llvm_task_status', 'i32', ["ptr $pending"]);
	}

	/** Outline sibling blocks with lexical captures and replay their prepared exits. */
	private function exception_region(ast_try_statement $statement): bool
	{
		$id = $this->next++;
		$locals = $this->locals;
		$outer = $this->region;
		$loops = $this->loops;
		$caught = $this->caught;
		$transfers = $this->external_transfers;
		$captures = $locals;
		if ($this->has_receiver) $captures['self'] = '%self';
		if ($caught !== null) $captures['caught'] = $caught;
		$layout = '[' . count($captures) . ' x ptr]';
		$ir = match (true) {
			$this->returning_void => 'void',
			$this->returning_string, $this->returning_owner !== null, $this->returning_reference => 'ptr',
			$this->returning_integer => 'i64',
			default => 'i32',
		};
		// Allocas belong to the function entry even when this try occurs inside a loop.
		$result = $ir === 'void' ? 'null' : "%result$id";
		$allocate = $ir === 'void' ? '' : "  $result = alloca $ir\n";
		$parent = $allocate . "  %env$id = alloca $layout\n" . $this->body;
		$loads = '';
		$mapped = [];
		$i = 0;
		foreach ($captures as $key => $address) {
			$slot = "%env.slot.$id.$i";
			$parent .= "  $slot = getelementptr $layout, ptr %env$id, i32 0, i32 $i\n  store ptr $address, ptr $slot\n";
			$name = $key === 'self' ? '%self' : "%capture$i";
			$loads .= "  $slot = getelementptr $layout, ptr %env, i32 0, i32 $i\n  $name = load ptr, ptr $slot\n";
			$mapped[$key] = $name;
			++$i;
		}
		$this->region = true;
		$this->loops = $this->external_transfers = [];
		$args = ['ptr %frame', "ptr %env$id", "ptr $result"];
		foreach (['try' => $statement->body, 'catch' => $statement->handlers, 'finally' => $statement->finalizer] as $kind => $block) {
			if ($block === null || $block === []) {
				$args[] = 'ptr null';
				continue;
			}
			$async = $this->async_result !== null && !$this->lambda_body;
			$this->body = '';
			if ($async) [$identity, $handle] = $this->coroutine_start();
			$this->body .= $loads;
			$this->locals = array_intersect_key($mapped, $locals);
			$this->caught = $mapped['caught'] ?? null;
			if ($kind === 'catch') {
				$this->caught = '%exception';
				$outer_locals = $this->locals;
				$root = false;
				foreach ($block as $i => $handler) {
					$this->locals = $outer_locals;
					$type = $handler->binding->type_def();
					$root = $type instanceof type_exception;
					if ($root) {
						$bound = $this->copy($type, '%exception');
					} else {
						$tag = Llvm_Records::symbol(Llvm_Records::payload($type)) . '_type';
						$this->declarations[$tag] = "@$tag = external constant i8\n";
						$bound = $this->call('scpp_llvm_exception_match', 'ptr', ['ptr %frame', 'ptr %exception', "ptr @$tag"]);
						$this->body .= "  %match$i = icmp ne ptr $bound, null\n  br i1 %match$i, label %catch.$i, label %miss.$i\ncatch.$i:\n";
					}
					$this->locals[spl_object_id($handler->binding)] = $bound;
					if (!$this->block($handler->body->statements)) $this->region_exit(0);
					if ($root) break;
					$this->body .= "miss.$i:\n";
				}
				if (!$root) {
					$this->call('scpp_llvm_throw', 'void', ['ptr %exception']);
					$this->body .= "  unreachable\n";
				}
			} elseif (!$this->block($block->statements)) $this->region_exit(0);
			$name = "region.$kind.$id";
			if ($async) {
				$this->body .= "complete:\n";
				$this->coroutine_end($identity, $handle);
				$this->globals .= "define internal ptr @$name(ptr %state, ptr %frame, ptr %env, ptr %saved, ptr %result, ptr %exception) presplitcoroutine {\n$this->body  ret ptr $handle\n}\n";
			} else $this->globals .= "define internal i32 @$name(ptr %frame, ptr %env, ptr %saved, ptr %result, ptr %exception) {\n$this->body}\n";
			$args[] = "ptr @$name";
		}
		$exits = $this->external_transfers;
		$this->external_transfers = $transfers;
		$this->region = $outer;
		$this->locals = $locals;
		$this->loops = $loops;
		$this->caught = $caught;
		$this->body = $parent;
		$status = $this->async_result !== null && !$this->lambda_body ? $this->async_region_status($id, $args) : $this->call('scpp_llvm_try', 'i32', $args);
		$returns = ($statement->completion & statement_completion::returns) !== 0;
		$targets = $returns ? ["i32 1, label %region.return.$id"] : [];
		foreach ($exits as [$code]) $targets[] = "i32 $code, label %region.exit.$id.$code";
		$this->body .= "  switch i32 $status, label %region.end.$id [ " . implode(' ', $targets) . " ]\n";
		if ($returns) {
			$this->body .= "region.return.$id:\n";
			if ($ir !== 'void') $this->body .= "  %selected$id = load $ir, ptr $result\n";
			$value = "%selected$id";
			if ($this->returning_owner instanceof record_type_definition) {
				$value = $this->call('scpp_llvm_stage_inline_record', 'ptr', ['ptr %frame', "ptr $value"]);
			}
			$this->emit_return($ir, $value, replay: true);
		}
		foreach ($exits as [$code, $owner, $continuing]) {
			$this->body .= "region.exit.$id.$code:\n";
			$this->transfer($owner, $continuing);
		}
		$this->body .= "region.end.$id:\n";
		if (($statement->completion & statement_completion::fallthrough) !== 0) return false;
		$this->body .= "  unreachable\n";
		return true;
	}
}
