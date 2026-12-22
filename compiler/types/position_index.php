<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Dense published integer storage with a stable read address for a scoped index. */
interface position_index_source
{
	public function write_type(): type_definition;
}

/** A prepared position lookup can expose its unboxed slot to an immediate coalesce. */
final class position_lookup_function extends runtime_function
{
	public const string SLOT = 'find_position';
}

/** Fixed-batch ID lookup. Its only observable result is an independent position. */
final class position_index_type extends type_definition
{
	use stored_value_type;

	/** CONSTANTS */
	public const string HEADER = 'scpp/position_index.hpp';

	/** CONSTRUCTOR */
	public function __construct(public private(set) type_definition $key)
	{
		parent::__construct('position_index<' . $key->name . '>');
	}

	/** METHODS */
	public function cpp_type(): string
	{
		return 'scpp::position_index<' . $this->key->cpp_type() . '>';
	}

	/** @return string[] */
	public function cpp_headers(): array /** list<string> */
	{
		return [self::HEADER];
	}

	public function supports_inferred_local(): bool
	{
		return true;
	}

	public function runtime_method(string $name): ?runtime_function
	{
		if ($name !== 'find') return null;
		return new position_lookup_function('find', [$this, $this->key], type_nullable_int64::instance(), 'find', self::HEADER,
			const_reference_mask: 1, receiver_method: true, retains_receiver: false, php_exact_inputs: 2);
	}

	/** STATIC METHODS */
	/** Verify the borrowed buffer and its local observer using the block occurrence indexes.
	 * The token sweep also covers writes and explicit captures without a read occurrence.
	 */
	public static function verify_scope(ast_function_body $body, ast_call_expression $factory): void
	{
		$index = $factory->parent;
		$input = $factory->arguments[0];
		$ids = $factory->arguments[1]->constant() === 0 ? $input->local_binding() : null;
		$allowed = [];
		self::observations($body, $index, $ids, $factory, $allowed);
		$tokens = $body->lexical_root()->tokens;
		$from = $ids instanceof ast_parameter_declaration ? $body->start : ($ids?->end ?? $index->end);
		// An alias created later in an enclosing loop could survive to the next construction.
		$limit = $index->parent->end;
		if ($ids !== null) {
			for ($node = $index->parent; $node !== $body && $node !== $ids->parent; $node = $node->parent) {
				if ($node instanceof ast_repeating_statement) $limit = max($limit, $node->end);
			}
		}
		for ($i = $from; $i < $limit; ++$i) {
			$token = $tokens->tokens[$i];
			if ($token->kind !== token_kind::variable) {
				if ($token->kind !== token_kind::identifier || $body->source()->flavor === flavor::php) continue;
				if ($i > 0 && in_array($tokens->tokens[$i - 1]->kind, [token_kind::member, token_kind::dot, token_kind::scope], true)) continue;
			}
			$name = ltrim($tokens->text_at($i), '$');
			if (($name === $ids?->name() || ($name === $index->name() && $i >= $index->end && $i < $index->parent->end)) && !isset($allowed[$i])) {
				throw new diagnostic($body->source(), $token->offset, 'Position index requires confined lookup and stable ID storage');
			}
		}
	}

	/** Collect stable occurrences for the scope sweep. @param bool[] $allowed */
	private static function observations(ast_statement_block $block, ast_local_declaration $index, ?ast_local_binding $ids,
		ast_call_expression $factory, array &$allowed /** array<int,bool> */): void
	{
		foreach ($block->references as $read) {
			$use = $read->parent;
			if ($read->refers_to($index) && $use instanceof ast_call_expression && $use->receiver === $read && $use->name === 'find') {
				$allowed[$read->start] = true;
			}
			if ($ids === null || !$read->refers_to($ids)) continue;
			if (($use instanceof ast_call_expression && $use->runtime_binding()?->return_type_def() instanceof self
					&& $use->arguments[0] === $read)
				|| ($use instanceof ast_index_expression && $use->receiver === $read
					&& $use->parent::class === ast_local_declaration::class && $use->parent->initializer === $use)
				|| ($read->start < $factory->start && $use instanceof ast_append_statement && $use->receiver === $read)
				|| ($use instanceof ast_call_expression && $use->receiver === $read && $use->runtime_binding()?->retains_receiver === false
					&& (!$use->runtime_binding()->is_reference(0) || $read->start < $factory->start))) {
				$allowed[$read->start] = true;
			}
		}
		foreach ($block->statements as $statement) {
			if ($statement instanceof ast_block_statement || $statement instanceof ast_repeating_statement)
				self::observations($statement->body, $index, $ids, $factory, $allowed);
			if ($statement instanceof ast_branch_statement) foreach ($statement->arms as $arm)
				self::observations($arm->body, $index, $ids, $factory, $allowed);
			if ($statement instanceof ast_try_statement) {
				self::observations($statement->body, $index, $ids, $factory, $allowed);
				foreach ($statement->handlers as $handler) self::observations($handler->body, $index, $ids, $factory, $allowed);
				if ($statement->finalizer !== null) self::observations($statement->finalizer, $index, $ids, $factory, $allowed);
			}
		}
	}
}
