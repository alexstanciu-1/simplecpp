<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Only a transferred scalar may become a worker value. An isolated aggregate needs a joined borrow.
 * Stage 3. Classify substituted payloads recursively before permitting scalar transfer or a joined borrow.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::TYPES, Responsibility::OWNERSHIP, Responsibility::BORROWING)]
#[MigrationPending('M14')]
enum thread_access
{
	case scalar;
	case isolated;
	case confined;
	case ui;

	public static function transferable(type_definition $type): bool
	{
		return type_registry::is_numeric_scalar($type) || $type->scalar_kind() === value_kind::boolean;
	}

	public static function segment_element(type_definition $type): bool
	{
		return in_array(self::of($type), [self::scalar, self::isolated], true);
	}

	/** Inspect settled declarations only. A recursive owner edge never establishes isolation. */
	public static function of(type_definition $type): self
	{
		$seen = [];
		return self::resolve($type, $seen);
	}

	/** A captured environment remains confined even when every capture is a scalar. */
	public static function environment(ast_lambda_expression $lambda): self
	{
		foreach ($lambda->captures as $capture) if (self::of($capture->type_def()) === self::ui) return self::ui;
		return self::confined;
	}

	/** @param array<int,self> $seen */
	private static function resolve(type_definition $type, array &$seen): self
	{
		if (self::transferable($type)) return self::scalar;
		if ($type instanceof ui_thread_handle) return self::ui;
		$id = spl_object_id($type);
		if (isset($seen[$id])) return $seen[$id];
		$seen[$id] = self::confined;
		$isolated = false;
		$parts = [];
		if ($type instanceof record_type_definition) {
			$record = $type->declaration;
			$isolated = $record->kind === record_kind::structure && $type->base() === null && $record->methods === [];
			if ($type->base() !== null) $parts[] = $type->base();
			foreach ($record->fields as $field) $parts[] = $field->type_def();
			if ($record instanceof ast_payload_enum_declaration) {
				foreach ($record->variants as $variant) foreach ($variant->payloads as $payload) $parts[] = $payload->type;
			}
		} elseif (($result = $type->result_protocol()) !== null) $parts[] = $result->payload_type;
		elseif ($type instanceof modified_value) $parts[] = $type->resolved_payload();
		elseif ($type instanceof class_union_type_definition) $parts = $type->arms();
		elseif ($type instanceof intersection_type_definition) $parts[] = $type->base;
		elseif ($type instanceof dense_storage_type) $parts[] = $type->element_type;
		elseif (native_index_layout::of($type) === native_index_layout::table) $parts = [$type->collection_key(), $type->collection_element()];
		foreach ($parts as $part) {
			$access = self::resolve($part, $seen);
			if ($access === self::ui) return $seen[$id] = self::ui;
			if ($access === self::confined) $isolated = false;
		}
		return $seen[$id] = $isolated ? self::isolated : self::confined;
	}
}

/**
 * Closed admission rules for operations reachable from a segment worker.
 * Stage 3. Apply worker restrictions to local accesses and expose direct callees for inspection.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CAPABILITIES, Responsibility::EFFECTS, Responsibility::DIAGNOSTICS)]
#[MigrationPending('M14')]
final class Mt_Rules
{
	/**
	 * Recognize local accesses and return the next direct callee for independent inspection.
	 * Stage 3. Apply one transfer and isolation policy to ordinary and generic worker captures.
	 */
	#[Migrated('M14')]
	#[Action('worker_safety')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_OWNERSHIP)]
	public static function inspect(ast_node $node, bool $known): ?ast_function_declaration
	{
		if (!$known) self::reject($node, 'unsupported operation ' . $node::class);
		if ($node instanceof ast_name_expression && $node->local_binding() === null) {
			$binding = $node->declaration();
			if ($binding instanceof runtime_integer_constant) return null;
			if ($binding instanceof ast_constant_declaration) {
				$type = $binding->type_def();
				if (thread_access::transferable($type)) return null;
				self::reject($node, 'worker requires a numeric or boolean constant');
			}
			self::reject($node, 'worker cannot access global or static storage');
		}
		if ($node instanceof ast_local_declaration && !self::worker_local($node)) {
			self::reject($node, 'worker locals must be scalar; a segment cannot escape');
		}
		if ($node instanceof ast_call_expression) {
			if ($node instanceof ast_file_call && $node->once) self::reject($node, 'worker cannot access invocation-local require_once state');
			if ($node->cardinality !== null && $node->arguments[0]->type_def() instanceof segment_type) return null;
			$binding = $node->runtime_binding();
			if ($node->root()->type_availability->runtime_worker_batch && $binding instanceof runtime_function
				&& !$node->receiver && count($node->arguments) === 1 && $node->conversion(0) === value_conversion::identity
				&& ($text = $node->arguments[0]->type_def()) instanceof scoped_byte_read_type
				&& $text->is_byte_length($binding) && self::worker_text_read($node->arguments[0])) return null;
			if (!$node->has_direct_signature() || $node->receiver !== null || $node->member_separator !== null || $node->runtime_binding() !== null)
				self::reject($node, 'worker requires a direct checked helper');
			$function = $node->implementation();
			$shared = $function instanceof generic_call_binding;
			$declaration = $shared ? $function->generic_family->declaration() : $function;
			if (!($declaration instanceof ast_function_declaration) || $declaration->is_async
				|| $declaration->returns_reference || ($declaration->parent instanceof ast_method_owner)
				|| (!$shared && count($declaration->parameters) !== count($node->arguments))) {
				self::reject($node, 'unsupported worker helper contract');
			}

			// A shared call transports only scalar values. Ordinary helpers may also borrow segments and return void.
			$result = $function->return_type_def();
			if (!thread_access::transferable($result) && ($shared || ($result->return_behavior() !== return_behavior::no_value))) {
				self::reject($node, 'unsupported worker helper contract');
			}
			if ($shared && !$function->shared_plan?->worker_values) {
				self::reject($node, 'worker helper requires scalar or segment parameters');
			}
			foreach ($declaration->parameters as $slot => $parameter)
			{
				$input = $function->parameter_type($slot);
				if (($parameter->mode !== passing_mode::value)
					|| (!thread_access::transferable($input) && ($shared || !($input instanceof segment_type)))) {
					self::reject($node, 'worker helper requires scalar or segment parameters');
				}
			}
			// The shared summary includes transitive calls. Queue only direct bodies that still need inspection.
			return $shared ? null : $declaration;
		}
		return null;
	}

	/** The length observation accepts a grant slot or the independent local created from one. */
	private static function worker_text_read(ast_expression $expression): bool
	{
		if (self::borrowed_vector_text($expression)) return true;
		if (!$expression instanceof ast_name_expression) return false;
		$local = $expression->local_binding();
		return $local !== null && $local::class === ast_local_declaration::class && $local->type_def()->scalar_kind() === value_kind::string
			&& self::borrowed_vector_text($local->initializer);
	}

	/** Symbolic value copies follow the caller's substituted scalar contract. */
	public static function shared_local(ast_local_declaration $local): bool
	{
		return $local->type_def() instanceof generic_parameter_type || self::worker_local($local);
	}

	/** Ordinary calls lack a transitive shared guarantee. Projected records and vector builders
	 * also require services beyond value transfer. Check actual types at the worker call. */
	public static function shared_values(ast_function_declaration $function, bool $ordinary_calls, bool $projected, bool $vector_output): bool
	{
		if ($ordinary_calls || $projected || $vector_output || $function->body()->demands()->excludes_worker) return false;
		foreach ($function->parameters as $parameter) {
			if ($parameter->mode !== passing_mode::value || $parameter->type_def() instanceof callable_signature_source) return false;
		}
		return true;
	}

	public static function worker_local(ast_local_declaration $local): bool
	{
		return thread_access::transferable($local->type_def())
			|| ($local::class === ast_local_declaration::class && $local->type_def()->scalar_kind() === value_kind::string
				&& self::borrowed_vector_text($local->initializer));
	}

	private static function borrowed_vector_text(ast_expression $expression): bool
	{
		return $expression->root()->type_availability->runtime_worker_batch && $expression instanceof ast_index_expression
			&& ($segment = $expression->receiver->type_def()) instanceof segment_type && $segment->reads_vector_text();
	}

	public static function reject(ast_node $site, string $message): never
	{
		throw new diagnostic($site->source(), $site->byte_start(), 'MT safety: ' . $message);
	}
}

/**
 * Check each reachable body once, including mutually recursive direct helpers.
 * Stage 3. Inspect each reachable worker body once after ordinary and generic callees settle.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::EFFECTS, Responsibility::DIAGNOSTICS)]
#[MigrationPending('M14')]
final class Mt_Safety
{
	/** Resolve the current worker bodies only after all signatures and bodies have settled. @param array<int,list<ast_call_expression>> $batches */
	public static function check(array $batches /** array<int,list<ast_call_expression>> */): void
	{
		$pending = [];
		foreach ($batches as $sites) {
			foreach ($sites as $batch) {
				foreach ($batch->arguments as $launch) {
					if ($launch instanceof ast_inline_job) $pending[] = $launch->receiver->body;
					elseif ($launch->implementation() instanceof generic_call_binding) Mt_Rules::inspect($launch, true);
					else $pending[] = $launch->implementation()->body();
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
