<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Closed admission rules for isolated inline slots and operations reachable from a segment worker. */
final class Mt_Rules
{
	public static function scalar(type_definition $type): bool
	{
		return type_registry::is_numeric_scalar($type) || $type === type_bool::instance();
	}

	public static function isolated(type_definition $type): bool
	{
		if (self::scalar($type)) return true;
		if (!($type instanceof record_type_definition) || $type->declaration->kind !== record_kind::structure
			|| $type->base() !== null || $type->declaration->methods !== []) return false;
		foreach ($type->declaration->fields as $field) if (!self::isolated($field->type_def())) return false;
		return true;
	}

	/** Recognize local accesses and return the next direct callee for independent inspection. */
	public static function inspect(ast_node $node, bool $known): ?ast_function_declaration
	{
		if (!$known) throw self::reject($node, 'unsupported operation ' . $node::class);
		if ($node instanceof ast_name_expression && $node->local_binding() === null) {
			$binding = $node->declaration();
			if ($binding instanceof runtime_integer_constant) return null;
			if ($binding instanceof ast_constant_declaration) {
				$type = $binding->type_def();
				if (self::scalar($type)) return null;
				throw self::reject($node, 'worker requires a numeric or boolean constant');
			}
			throw self::reject($node, 'worker cannot access global or static storage');
		}
		if ($node instanceof ast_local_declaration && !self::scalar($node->type_def()))
			throw self::reject($node, 'worker locals must be scalar; a segment cannot escape');
		if ($node instanceof ast_call_expression) {
			if ($node instanceof ast_file_call && $node->once) throw self::reject($node, 'worker cannot access invocation-local require_once state');
			if ($node->cardinality !== null && $node->arguments[0]->type_def() instanceof segment_type) return null;
			if (!$node->has_direct_signature() || $node->receiver !== null || $node->member_separator !== null || $node->runtime_binding() !== null)
				throw self::reject($node, 'worker requires a direct checked helper');
			$function = $node->implementation();
			if (!($function instanceof ast_function_declaration) || $function->is_async || $function->returns_reference
				|| $function->parent instanceof ast_method_owner || count($function->parameters) !== count($node->arguments)
				|| !($function->return_type_def() === type_void::instance() || self::scalar($function->return_type_def())))
				throw self::reject($node, 'unsupported worker helper contract');
			foreach ($function->parameters as $parameter) {
				if ($parameter->mode !== passing_mode::value || !($parameter->type_def() instanceof segment_type || self::scalar($parameter->type_def())))
					throw self::reject($node, 'worker helper requires scalar or segment parameters');
			}
			return $function;
		}
		return null;
	}

	public static function reject(ast_node $site, string $message): diagnostic
	{
		return new diagnostic($site->source(), $site->byte_start(), 'MT safety: ' . $message);
	}
}

/** Check each reachable body once, including mutually recursive direct helpers. */
final class Mt_Safety
{
	/** Resolve the current worker bodies only after all signatures and bodies have settled. @param array<int,list<ast_call_expression>> $batches */
	public static function check(array $batches /** array<int,list<ast_call_expression>> */): void
	{
		$pending = [];
		foreach ($batches as $sites) {
			foreach ($sites as $batch) {
				foreach ($batch->arguments as $launch) {
					$pending[] = $launch instanceof ast_inline_job ? $launch->receiver->body : $launch->implementation()->body();
				}
			}
		}
		$seen = [];
		$errors = [];
		while ($pending !== []) {
			$body = array_pop($pending);
			$id = spl_object_id($body);
			if (isset($seen[$id])) continue;
			$seen[$id] = true;
			try {
				foreach (self::body($body) as $callee) $pending[] = $callee->body();
			} catch (diagnostic $error) {
				$errors[] = $error;
			}
		}
		// Registration order can change when one launch body is replaced.
		if ($errors !== []) throw Declaration_Diagnostics::ordered($errors)[0];
	}

	/** Independent body check. Reads settled AST facts and returns only direct callees. @return ast_function_declaration[] */
	private static function body(ast_statement_block $body): array /** list<ast_function_declaration> */
	{
		$callees = [];
		$nodes = [$body];
		while ($nodes !== []) {
			$node = array_pop($nodes);
			$children = Mt_Traversal::children($node);
			$callee = Mt_Rules::inspect($node, $children !== null);
			if ($callee !== null) $callees[] = $callee;
			array_push($nodes, ...array_reverse($children));
		}
		return $callees;
	}
}
