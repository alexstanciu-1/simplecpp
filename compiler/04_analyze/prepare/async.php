<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Checks suspension contexts and joined worker calls.
 * Stage 3. Apply one suspension policy to ordinary and substituted producers.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::EVALUATION, Responsibility::EFFECTS)]
#[MigrationPending('M14')]
trait Preparation_Async
{
	/**
	 * Only a suspension examines its parent path. Eligibility uses the facts from the ordinary binder.
	 * Stage 3. Apply one suspension policy to ordinary and substituted producers.
	 */
	#[Migrated('M14')]
	#[Action('await_context')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_CONTROL)]
	private function prepare_await_context(ast_await_expression $syntax, bool $cooperative_argument, expression_use $use): ?type_definition
	{
		if ($this->enclosing_lambda !== null) throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Await requires a function body outside a lambda');
		if (!$this->owner->parent->is_async) return null;
		$parent = $syntax->parent;
		$expected = null;
		// An awaited result owns its value. Slot requests receive the ordinary storage diagnostic.
		if (async_task_binding::cooperative_words() && !$use->selects_slot() && !($parent instanceof ast_local_declaration
			|| $parent instanceof ast_return_statement || $parent instanceof ast_discard_statement
			|| $parent instanceof ast_assignment_statement && $parent::class === ast_assignment_statement::class)) {
			$expected = $cooperative_argument || self::await_word_predicate($syntax) || self::await_word_consumer($syntax)
				? type_registry::integer() : self::prepare_await_field_store($syntax);
			if ($expected === null && !self::await_receiver($syntax)) throw self::unsupported_await($syntax);
		}
		for ($context = $syntax->parent; $context instanceof ast_expression || $context instanceof ast_match_arm
			|| $context instanceof ast_keyed_entry; $context = $context->parent) {
			if ($context instanceof ast_comparison_chain || $context instanceof ast_match_expression || $context instanceof ast_collection_expression || $context instanceof ast_keyed_collection_expression) {
				$context->suspends = true;
			} elseif ($context instanceof ast_call_expression) {
				$context->suspending_operands = true;
			}
		}
		return $expected;
	}

	/** Bind a consumed producer and request the native entry selected by its consumer. */
	private function async_producer(ast_call_expression $producer, ?string $initializing, dependency_use $use,
		ast_await_expression|ast_call_expression $site): ast_function_declaration
	{
		$this->call($producer, $initializing, $use);
		$target = $producer->has_direct_signature() ? $producer->function_def() : null;
		if ($target instanceof ast_function_declaration && $target->is_async) return $target;
		throw new diagnostic($site->source(), $site->byte_start(),
			($site instanceof ast_await_expression ? 'Await' : 'async_wait') . ' requires an async function');
	}

	/**
	 * Provision a whole batch, exposing the iteration index only while preparing repeated bindings.
	 * Stage 3. Validate worker arguments before publishing joined effects.
	 */
	#[Migrated('M14')]
	#[Action('joined_batch')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_CALL)]
	private function joined_batch(ast_call_expression $call, ?string $initializing): void
	{
		if ($this->dependencies === null) throw new diagnostic($call->source(), $call->byte_start(), 'Joined segments require program preparation');
		Mt_Provisioning::batch($call, $this->symbols, $this->dependencies, $this->owner, function (ast_expression $arg, ?callback_type_definition $signature = null, bool $writable_segment = false) use ($initializing): void {
			$this->value($arg, $initializing, allow_callback: $signature !== null, destination: $signature);
			if ($writable_segment) $this->require_index_write_available($arg);
		}, function (ast_produced_binding $index, \Closure $bind): void {
			$this->local_frames[] = [$index->declaration_key() => $index];
			$this->forget_values();
			try {
				$bind();
			} finally {
				array_pop($this->local_frames);
				$this->forget_values();
			}
		});
	}
}
