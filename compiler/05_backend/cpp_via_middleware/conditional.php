<?php

declare(strict_types=1);
namespace scpp\compiler;

/** C++ control spelling and coroutine staging for streamed conditionals. */
trait Cpp_Conditional
{
	/** @param array<string,mixed> $globals @param array<string,mixed> $declarations @param array<string,bool> $headers */
	private function middleware_membership(ast_binary_expression $source, array &$globals, array &$declarations, array &$headers): string
	{
		$before = $this->suspensions;
		$right_start = 0;
		$needle = function(ast_expression $input) use (&$globals, &$declarations, &$headers, &$right_start): string {
			$key = $this->value($input, $globals, $declarations, $headers);
			$right_start = count($this->async_steps);
			return $key;
		};
		$sequence = function(ast_expression $input) use (&$globals, &$declarations, &$headers): string {
			return $this->value($input, $globals, $declarations, $headers);
		};
		return Membership_Walk::emit($source, $needle, $sequence, function(string $key, string $collection, bool $capture) use ($source, &$headers, $before, &$right_start): string {
			if ($before !== $this->suspensions) {
				$this->binary_operands($source, $key, $collection, $headers);
				$this->stage_binary_operands($source, $right_start, $key, $collection);
				$capture = false;
			}
			return $this->membership_test($source, $key, $collection, $headers, $capture);
		});
	}

	/** @param array<string,mixed> $globals @param array<string,mixed> $declarations @param array<string,bool> $headers */
	private function middleware_nullable_write(ast_assignment_statement $source, array &$globals, array &$declarations, array &$headers): string
	{
		$select = function(ast_node $target) use (&$globals, &$declarations, &$headers): string {
			if ($target instanceof ast_local_binding) return $this->name($target);
			$steps = [];
			$place = $this->retained_place($target, $globals, $declarations, $headers, $steps);
			array_push($this->async_steps, ...$steps);
			$this->async_steps[] = 'auto& coalesce_target = ' . $place . ';';
			return 'coalesce_target';
		};
		return Conditional_Write::emit($source, $select, function(string $place, ast_node $target, ast_expression $fallback, int $conversion) use (&$globals, &$declarations, &$headers): string {
			return $this->nullable_fallback($place, $target, $fallback, $conversion, $globals, $declarations, $headers);
		});
	}

	/** @param list<string> $lines @param array<string,mixed> $declarations @param array<string,mixed> $global_references @param array<string,bool> $required_headers */
	private function middleware_conditional(ast_if_statement $statement, array &$lines, array &$declarations, array &$global_references,
		array &$required_headers, ?statement_return_target $function, ?cpp_resume_context $resume): void
	{
		$nested_else_blocks = 0;
		$open = function(ast_if_arm $arm, int $index) use (&$lines, &$declarations, &$global_references, &$required_headers, &$nested_else_blocks): void {
			$head = $index === 0 ? 'if' : 'else';
			if ($arm->condition !== null) {
				$guard = $arm->condition instanceof ast_not_expression ? $arm->condition->operand : $arm->condition;
				if ($guard instanceof ast_object_access_expression && $guard->used_as_guard) {
					$view = Cpp_Ownership::access($guard, function(ast_expression $source) use (&$global_references, &$declarations, &$required_headers): string {
						return $this->value($source, $global_references, $declarations, $required_headers);
					}, $this->inline_adapters, guard: true);
					$slot = 'scpp_guard_' . $guard->start;
					$init = 'auto* ' . $slot . ' = ' . $view;
					$test = $slot . ($guard === $arm->condition ? ' != nullptr' : ' == nullptr');
					if ($index === 0) {
						$lines[] = "\t" . $init . ';';
						$head = 'if (' . $test . ')';
					} else $head = 'else if (' . $init . '; ' . $test . ')';
				} else {
					$test = $this->condition($arm->condition, $global_references, $declarations, $required_headers);
					if ($this->async_steps !== []) {
						if ($index !== 0) {
							$lines[] = "\telse {";
							++$nested_else_blocks;
						}
						$head = 'if';
						$guard_name = 'condition_' . $arm->start;
						$lines[] = "\tbool $guard_name;";
						$lines[] = $this->async_statement("$guard_name = $test;");
						$test = $guard_name;
					} elseif ($index !== 0) $head = 'else if';
					$head .= ' (' . $test . ')';
				}
			}
			$lines[] = "\t" . $head . ' {';
		};
		$body = function(ast_block $block) use (&$lines, &$declarations, &$global_references, &$required_headers, $function, $resume): bool {
			foreach ($this->statements($block, $declarations, $global_references, $required_headers, $function, $resume) as $line) $lines[] = "\t" . $line;
			return false;
		};
		Conditional_Walk::emit($statement, $open, $body, static function() use (&$lines): void {
			$lines[] = "\t}";
		});
		while ($nested_else_blocks-- > 0) $lines[] = "\t}";
	}

	/** @param list<string> $lines @param array<string,mixed> $globals @param array<string,mixed> $declarations @param array<string,bool> $headers */
	private function middleware_switch(ast_switch_statement $syntax, statement_return_target $function, array &$lines, bool $indexed,
		constant_dispatch $dispatch, array &$globals, array &$declarations, array &$headers): bool
	{
		return Switch_Walk::bodies($syntax, function(ast_switch_arm $arm, int $i, ?int $next) use ($function, &$lines, $indexed, $dispatch, &$globals, &$declarations, &$headers): void {
			if ($arm->condition === null) {
				$label = 'default';
			} else {
				$label = 'case ' . ($indexed ? $i
					: $this->native_case($arm->condition, $dispatch, $globals, $declarations, $headers));
			}
			if ($arm->body->statements === []) {
				$lines[] = "\t" . $label . ($next === null ? ':;' : ':');
				return;
			}
			$lines[] = "\t" . $label . ': {';
			foreach ($this->statements($arm->body, $declarations, $globals, $headers, $function) as $line) $lines[] = "\t" . $line;
			$lines[] = "\t}";
			if ($arm->falls_through && $next !== null) $lines[] = "\t[[fallthrough]];";
		});
	}
}
