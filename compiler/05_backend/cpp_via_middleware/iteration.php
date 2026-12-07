<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Emit the native collection cursor and the lifetime of its selected source. */
trait Cpp_Iteration
{
	/** @param list<string> $lines @param array<string,mixed> $declarations @param array<string,mixed> $globals @param array<string,bool> $headers */
	private function middleware_iteration(ast_foreach_statement $loop, array &$lines, array &$declarations, array &$globals,
		array &$headers, statement_return_target $function): void
	{
		$type = $loop->source_value->type_def();
		$writable = $loop->value instanceof ast_writable_element;
		$select = function(ast_expression $expression) use (&$lines, &$declarations, &$globals, &$headers, $type, $writable): string {
			if ($writable) return $this->name($expression->local_def());
			foreach ($type->cpp_headers() as $header) $headers[$header] = true;
			$lines[] = "\t{";
			$steps = [];
			$receiver = $this->retained_place($expression, $globals, $declarations, $headers, $steps);
			foreach ($steps as $step) $lines[] = "\t" . $step;
			$lines[] = "\tauto&& iteration_source = " . $receiver . ';';
			return 'iteration_source';
		};
		$bind = function(ast_local_binding $binding, bool $declare) use (&$lines, &$headers, $writable): string {
			if ($writable) return $binding instanceof ast_writable_element ? '' : $this->name($binding);
			$name = $this->name($binding);
			$type = $binding->type_def();
			foreach ($type->cpp_headers() as $header) $headers[$header] = true;
			if ($declare) $lines[] = "\t" . $type->cpp_type() . ' ' . $name . '{};';
			return $name;
		};
		$advance = function(string $source, ?string $key, string $value) use ($type, &$lines, $loop, $writable): void {
			if ($writable) {
				$type->lower_cpp_writable_iteration_open($lines, $source, $loop->start);
				if ($key !== null) $lines[] = '[[maybe_unused]] auto ' . $key . ' = iteration_index_' . $loop->start . ';';
				return;
			}
			$lines[] = $type->lower_cpp_iteration_storage($key !== null) . $type->lower_cpp_iteration_initialize($source);
			$lines[] = "\twhile (" . $type->lower_cpp_iteration_next($source, $value, $key) . ') {';
		};
		$body = function() use ($loop, &$lines, &$declarations, &$globals, &$headers, $function): void {
			foreach ($this->loop_body_lines($loop, $declarations, $globals, $headers, $function, null) as $line) $lines[] = "\t" . $line;
		};
		Iteration_Walk::emit($loop, $select, $bind, $advance, $body, static function() use (&$lines, $type, $writable): void {
			if ($writable) {
				$lines[] = $type->lower_cpp_writable_iteration_close();
				return;
			}
			$lines[] = "\t}";
			$lines[] = "\t}";
		});
	}
}
