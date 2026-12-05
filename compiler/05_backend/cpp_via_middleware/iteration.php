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
		$select = function(ast_expression $expression) use (&$lines, &$declarations, &$globals, &$headers, $type): string {
			foreach ($type->cpp_headers() as $header) $headers[$header] = true;
			$lines[] = "\t{";
			$steps = [];
			$receiver = $this->retained_place($expression, $globals, $declarations, $headers, $steps);
			foreach ($steps as $step) $lines[] = "\t" . $step;
			$lines[] = "\tauto&& iteration_source = " . $receiver . ';';
			return 'iteration_source';
		};
		$bind = function(ast_local_binding $binding, bool $declare) use (&$lines, &$headers): string {
			$name = $this->name($binding);
			$type = $binding->type_def();
			foreach ($type->cpp_headers() as $header) $headers[$header] = true;
			if ($declare) $lines[] = "\t" . $type->cpp_type() . ' ' . $name . '{};';
			return $name;
		};
		$advance = function(string $source, ?string $key, string $value) use ($type, &$lines): void {
			$lines[] = $type->lower_cpp_iteration_storage($key !== null) . $type->lower_cpp_iteration_initialize($source);
			$lines[] = "\twhile (" . $type->lower_cpp_iteration_next($source, $value, $key) . ') {';
		};
		$body = function() use ($loop, &$lines, &$declarations, &$globals, &$headers, $function): void {
			foreach ($this->loop_body_lines($loop, $declarations, $globals, $headers, $function, null) as $line) $lines[] = "\t" . $line;
		};
		Iteration_Walk::emit($loop, $select, $bind, $advance, $body, static function() use (&$lines): void {
			$lines[] = "\t}";
			$lines[] = "\t}";
		});
	}
}
