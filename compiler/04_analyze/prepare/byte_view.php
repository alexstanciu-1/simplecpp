<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * One top-level length acquisition for repeated checked reads of a private value-record field.
 * Stage 3. Share byte-view scope proofs across concrete and symbolic indexed reads.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::OWNERSHIP)]
#[Responsibilities(Responsibility::BORROWING, Responsibility::CAPABILITIES)]
#[MigrationPending('M08')]
final class Scoped_Byte_View
{
	/**
	 * Select a stable string field for scoped byte reads.
	 * Stage 3. Share byte-view scope proofs across concrete and symbolic indexed reads.
	 */
	#[Migrated('M08')]
	#[Action('byte_view')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_OWNERSHIP)]
	public static function prepare(ast_function_body $body): void
	{
		foreach ($body->locals as $local) {
			$call = $local->initializer;
			if (!($call instanceof ast_call_expression)) continue;
			$field = $call->arguments[0] ?? null;
			if (!($field instanceof ast_field_expression) || !self::length_read($field)
				|| !($field->receiver instanceof ast_name_expression)
				|| !($field->receiver->local_binding() instanceof ast_local_declaration)
				|| !($field->receiver->type_def() instanceof record_type_definition)
				|| ast_function_declaration::produces_iterator($body->parent)) continue;
			$loop_read = false;
			if (self::stable($body, $field, false, $loop_read) && $loop_read) $body->byte_view_length = $local;
			return;
		}
	}

	public static function length_read(ast_field_expression $field): bool
	{
		$call = $field->parent;
		$type = $field->type_def();
		return $type instanceof scoped_byte_read_type && $call instanceof ast_call_expression
			&& $call->cardinality === null && $call->receiver === null && count($call->arguments) === 1 && $call->arguments[0] === $field
			&& ($binding = $call->runtime_binding()) !== null && $type->is_byte_length($binding);
	}

	public static function indexed_read(ast_field_expression $field): bool
	{
		$index = $field->parent;
		return $index instanceof ast_index_expression && $index->receiver === $field
			&& !(($index->parent instanceof ast_index_compound || $index->parent instanceof ast_index_update)
				&& $index->parent->target === $index);
	}

	/** Check the loop body for writes that invalidate a borrowed byte view. */
	private static function stable(ast_statement_block $block, ast_field_expression $field, bool $loop, bool &$loop_read): bool
	{
		$owner = $field->receiver->local_binding();
		foreach ($block->references as $ref) {
			if (!$ref->refers_to($owner)) continue;
			$use = $ref->parent;
			if ($use instanceof ast_return_statement) continue;
			if (!($use instanceof ast_field_expression)) return false;
			$parent = $use->parent;
			if ($parent instanceof ast_field_assignment && $parent->target === $use
				&& ($use->field !== $field->field || $parent->end <= $field->start)) continue;
			if ($use === $field) continue;
			if ($use->field === $field->field && self::indexed_read($use)) {
				if ($loop && $use->start > $field->end) $loop_read = true;
				continue;
			}
			return false;
		}
		foreach ($block->statements as $statement) {
			if ($statement instanceof ast_for_statement || $statement instanceof ast_foreach_statement || $statement instanceof ast_try_statement) return false;
			if ($statement instanceof ast_storage_write && $statement->writes_to($owner)) return false;
			if ($statement instanceof ast_block_statement && !self::stable($statement->body, $field, $loop, $loop_read)) return false;
			if ($statement instanceof ast_loop_statement && !self::stable($statement->body, $field, true, $loop_read)) return false;
			if ($statement instanceof ast_while_else_statement && !self::stable($statement->otherwise, $field, $loop, $loop_read)) return false;
			if ($statement instanceof ast_branch_statement) {
				foreach ($statement->arms as $arm) {
					if (!self::stable($arm->body, $field, $loop, $loop_read)) return false;
				}
			}
		}
		return true;
	}
}

/**
 * Private capability. No registry entry, storage export or writable indexing.
 * Stage 3. Retain read-only indexing and prevent private byte views from escaping their scope.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::TYPES)]
#[Responsibilities(Responsibility::TYPES, Responsibility::CAPABILITIES)]
#[MigrationPending('M08')]
final class runtime_byte_view extends type_definition implements index_read_type
{
	public function __construct()
	{
		parent::__construct('runtime byte view');
	}

	public function cpp_type(): string
	{
		return 'scpp::detail::checked_byte_view';
	}

	public function supports_inferred_local(): bool
	{
		return true;
	}

	public function prepare_index(ast_index_expression $value): void
	{
		if ($value->index->type_def() !== type_int64::instance()) {
			throw new diagnostic($value->source(), $value->byte_start(), 'Byte view index requires int');
		}
		$value->settle_element(type_uint8::instance());
	}

	public function lower_cpp_index(ast_expression $key, string $receiver, string $index): string
	{
		return "($receiver).read($index)";
	}
}

/**
 * Granted by the runtime build host only. All arguments have exact types.
 * Stage 3. Check exact argument types and host authorization before granting scoped byte access.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::OPERATIONS, Responsibility::CAPABILITIES, Responsibility::BORROWING)]
#[MigrationPending('M08')]
final class runtime_byte_operation extends runtime_function
{
	/** A fused operation consumes its byte view immediately. */
	public function immediate(): bool
	{
		return $this->symbol === 'append_bytes' || $this->symbol === 'view_string';
	}

	/** Bind only stable owners. Range coordinates are ordinary evaluated integers. */
	public function bind_owner(int $slot, ast_expression $argument): self
	{
		$type = $argument->type_def();
		$local = $argument instanceof ast_name_expression ? $argument->local_binding() : null;
		$text = $type === type_string::instance() && !$this->is_reference($slot)
			&& $local instanceof ast_parameter_declaration && $local->mode === passing_mode::readonly_reference;
		$field = !$this->is_reference($slot) && $argument instanceof ast_field_expression
			&& $argument->field_access === record_access::inline && $argument->receiver instanceof ast_name_expression
			&& ($owner = $argument->receiver->local_binding()) instanceof ast_parameter_declaration
			&& $owner->mode === passing_mode::readonly_reference;
		if ((!$local && !$field) || (!$text && !($type instanceof buffer_type_definition && $type->byte_storage() && Generic_Policy::compact_buffers()))) {
			throw new diagnostic($argument->source(), $argument->byte_start(), 'Expected a named dense byte buffer or readonly string source');
		}
		$parameters = $this->parameters;
		$parameters[$slot] = $type;
		return $this->with_inputs($parameters, $this->header);
	}

	/** Resolve a trusted byte operation with its exact operand types and borrowing modes. */
	public static function resolve(string $key): ?self
	{
		static $view;
		$view ??= new runtime_byte_view();
		$text = type_string::instance();
		$int = type_int64::instance();
		$signature = match ($key) {
			'func:__scpp_append_bytes' => [[type_uint8::instance()->buffer_type(), $text, $int, $int], type_void::instance(), 'append_bytes'],
			'func:__scpp_string' => [[$text, $int, $int], $text, 'view_string'],
			'func:__scpp_bytes' => [[$text], $view, 'byte_view'],
			'func:__scpp_length' => [[$view], $int, 'view_size'],
			'func:__scpp_find_byte' => [[$view, type_uint8::instance(), $int], $int, 'view_find'],
			'func:__scpp_matches' => [[$view, $view, $int], type_bool::instance(), 'view_matches'],
			'func:__scpp_slice' => [[$view, $int, $int], $view, 'view_slice'],
			'func:__scpp_push' => [[$text, type_uint8::instance()], type_void::instance(), 'byte_push'],
			'func:__scpp_append' => [[$text, $text, $int, $int], type_void::instance(), 'byte_append'],
			default => null,
		};
		if (!$signature) return null;
		[$inputs, $result, $op] = $signature;
		$write = $result === type_void::instance();
		return new self(substr($key, 5), $inputs, $result, $op, 'scpp/str/checked_byte_view.hpp',
			reference_mask: $write ? 1 : 0, const_reference_mask: $write ? (in_array($op, ['byte_append', 'append_bytes'], true) ? 2 : 0) : ($op === 'view_matches' ? 3 : 1),
			php_exact_inputs: 15);
	}

	/** Check storage and operand restrictions at the byte operation's call site. */
	public static function check(ast_function_body $body, ast_call_expression $call): void
	{
		$op = $call->runtime_binding()->symbol;
		$input = $call->arguments[0];
		$slot = $input instanceof ast_name_expression ? $input->local_binding() : null;
		$write = $op === 'byte_push' || $op === 'byte_append';
		$local = $call->parent;
		if ($call->runtime_binding()->immediate()) {
			if ($call instanceof ast_named_call || $body->parent->is_async || ast_function_declaration::produces_iterator($body->parent)
				|| ($op === 'append_bytes' && !($local instanceof ast_call_statement))) {
				throw new diagnostic($call->source(), $call->byte_start(), 'Expected a synchronous immediate byte transfer');
			}
		} elseif ($body->parent->has_receiver() || $body->parent->is_async || ast_function_declaration::produces_iterator($body->parent)
			|| $call instanceof ast_named_call
			|| ($write && (!($slot instanceof ast_local_declaration) || $slot::class !== ast_local_declaration::class
				|| !($local instanceof ast_call_statement)))
			|| ($op === 'byte_view' && (!($slot instanceof ast_parameter_declaration) || $slot->mode !== passing_mode::readonly_reference))
			|| ($op === 'byte_append' && (!($call->arguments[1] instanceof ast_name_expression)
				|| !(($owner = $call->arguments[1]->local_binding()) instanceof ast_parameter_declaration)
				|| $owner->mode !== passing_mode::readonly_reference))
			|| ($op === 'view_matches' && (!($call->arguments[1] instanceof ast_name_expression)
				|| !($call->arguments[1]->local_binding() instanceof ast_local_declaration)))
			|| (!$write && $op !== 'byte_view' && !($slot instanceof ast_local_declaration))
			|| ($call->type_def() instanceof runtime_byte_view && ($local::class !== ast_local_declaration::class
				|| !($local->parent instanceof ast_statement_block) || $local->type_reference !== null))) {
			throw new diagnostic($call->source(), $call->byte_start(), 'Expected a confined runtime byte operation');
		}
		foreach ($call->arguments as $i => $argument) {
			if ($argument->type_def() !== $call->runtime_binding()->parameters[$i]) {
				throw new diagnostic($argument->source(), $argument->byte_start(), 'Expected exact byte operation argument');
			}
		}
	}

	/**
	 * Check every occurrence, including writes and captures absent from the read index.
	 *
	 * @param ast_call_expression[] $calls
	 */
	public static function verify(ast_function_body $body, array $calls): void
	{
		foreach ($calls as $factory) {
			if (!($factory->runtime_binding() instanceof self) || !($factory->type_def() instanceof runtime_byte_view)) continue;
			$view = $factory->parent;
			$block = $view->parent;
			foreach ($body->parent->parameters as $parameter) {
				if ($parameter->mode === passing_mode::reference || $parameter->type_def()->scalar_kind() === null) {
					throw new diagnostic($view->source(), $view->byte_start(), 'Byte view requires scalar inputs without writable parameter aliases');
				}
			}
			foreach ($calls as $call) {
				if ($call->start < $view->start || $call->start >= $block->end) continue;
				// Only installed append semantics with scalar elements exclude user callbacks.
				if ($call instanceof ast_collection_call && $call->parent instanceof ast_append_statement
					&& $call->receiver instanceof ast_name_expression && $call->receiver->local_binding() instanceof ast_local_declaration
					&& ($list = $call->receiver->type_def()) instanceof record_type_definition
					&& $list->standard_arguments()?->collection_element()->scalar_kind() !== null) continue;
				$binding = $call->runtime_binding();
				if (!($binding instanceof self) && !$binding?->synchronous_reader) {
					throw new diagnostic($call->source(), $call->byte_start(), 'Unproven call during byte view observation');
				}
			}
			$allowed = [];
			self::reads($block, $view, $allowed);
			$tokens = $body->lexical_root()->tokens;
			for ($i = $view->end; $i < $block->end; ++$i) {
				$token = $tokens->tokens[$i];
				if (in_array($token->kind, [token_kind::backslash, token_kind::scope, token_kind::member, token_kind::nullsafe_member], true)
					|| (in_array($token->kind, [token_kind::keyword, token_kind::identifier], true)
						&& in_array($tokens->text_at($i), ['global', 'fn', 'function', 'yield', 'await', 'parallel', 'new'], true))) {
					throw new diagnostic($body->source(), $token->offset, 'Byte observation requires independent local storage');
				}
				if ($token->kind === token_kind::variable && ltrim($tokens->text_at($i), '$') === $view->name() && !isset($allowed[$i])) {
					throw new diagnostic($body->source(), $token->offset, 'Byte view permits only scoped reads');
				}
			}
		}
	}

	/**
	 * Record the token positions of scoped reads that consume the view without letting it escape.
	 * @param bool[] $allowed
	 */
	private static function reads(ast_statement_block $block, ast_local_declaration $view, array &$allowed): void
	{
		foreach ($block->references as $read) {
			if (!$read->refers_to($view)) continue;
			$use = $read->parent;
			if (($use instanceof ast_index_expression && $use->receiver === $read)
				|| ($use instanceof ast_call_expression && $use->runtime_binding() instanceof self && ($use->arguments[0] === $read
					|| ($use->runtime_binding()->symbol === 'view_matches' && $use->arguments[1] === $read)))) {
				$allowed[$read->start] = true;
			}
		}
		foreach ($block->statements as $statement) {
			if ($statement instanceof ast_block_statement || $statement instanceof ast_repeating_statement)
				self::reads($statement->body, $view, $allowed);
			if ($statement instanceof ast_branch_statement) foreach ($statement->arms as $arm)
				self::reads($arm->body, $view, $allowed);
		}
	}
}
