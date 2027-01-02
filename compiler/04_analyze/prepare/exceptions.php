<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Checks protected regions, handler ordering and throw operands.
 * Stage 3. Share handler reachability and finalizer joins across ordinary and symbolic bodies.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::EXCEPTIONS)]
#[Responsibilities(Responsibility::EVALUATION, Responsibility::EFFECTS, Responsibility::DIAGNOSTICS)]
#[MigrationPending('M11')]
trait Preparation_Exceptions
{
	/**
	 * Compose protected exits with the independent finalizer, whose abrupt exits replace pending exits.
	 * Stage 3. Share handler reachability and finalizer joins across ordinary and symbolic bodies.
	 */
	#[Migrated('M11')]
	#[Action('try_statement')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_CONTROL)]
	private function try_statement(ast_try_statement $syntax, source_file $source, ?entry_target $target,
		statement_return_target $function): int /** uint8 */
	{
		if (array_filter($this->constructor_initialization?->states ?? [], static fn(int $state): bool => $state !== 1) !== []) {
			throw new diagnostic($source, $syntax->byte_start(), 'Try during field initialization is deferred');
		}
		$this->guards = array_filter($this->guards, static fn($guard): bool => $guard instanceof narrowed_record_view);
		$outer_finalizer = $this->finalizer_block;
		$in_finalizer = $this->in_finalizer;
		$outer_catch = $this->in_catch;
		$prior = $this->outward;
		$storage_entry = $this->unavailable;
		$outer_storage_transfers = $this->storage_transfers;
		$outer_results = $this->consumed_on_exit;
		$this->consumed_on_exit = [];
		if ($syntax->finalizer !== null) {
			$this->outward = [];
			$this->storage_transfers = [];
		}
		try {
			$completion = $this->lexical_block($syntax->body, $target, $function);
			$storage_join = $completion & statement_completion::fallthrough ? $this->unavailable : [];
			$seen = [];
			$before_handlers = $this->suspension_count;
			$handler_entry = $this->consumed_on_exit + $storage_entry;
			foreach ($syntax->handlers as $handler) {
				$caught = Type_Resolution::local($handler->type, $this->symbols, $this->owner, $this->dependencies);
				$this->require_exception($caught, $handler->type, true);
				if (count($syntax->handlers) > 1) {
					$this->check_catch_order($handler, $caught, $seen);
					$seen[spl_object_id($caught)] = true;
				}
				$handler->binding->settle_type($caught);
				$this->in_catch = true;
				$this->unavailable = $handler_entry;
				$caught_completion = $this->lexical_block($handler->body, $target, $function, $handler->binding);
				if ($caught_completion & statement_completion::fallthrough) {
					$storage_join = flow_join::join_storage($storage_join, $this->unavailable);
				}
				$completion |= $caught_completion;
			}
			$this->in_catch = $outer_catch;
			$syntax->suspending_handlers = $before_handlers !== $this->suspension_count;
			$syntax->protected_completion = $completion;
			if ($syntax->finalizer !== null) {
				if (($completion & statement_completion::returns) && $function->return_type_def() instanceof generator_type_definition
					&& !ast_function_declaration::produces_iterator($function)) {
					throw new diagnostic($source, $syntax->byte_start(), 'Cursor returns across finally are deferred');
				}
				if ($function->returns_reference && ($completion & statement_completion::returns)) {
					throw new diagnostic($source, $syntax->byte_start(), 'Reference returns across finally are deferred');
				}
				if ($this->outward !== []) $syntax->protected_completion |= statement_completion::numbered;
				if ($completion & statement_completion::breaks) $syntax->break_target = $this->break_target();
				if ($completion & statement_completion::continues) $syntax->continue_target = $this->loop;
				$this->finalizer_block = $syntax->finalizer;
				$this->in_finalizer = true;
				$protected_storage_transfers = $this->storage_transfers;
				$this->storage_transfers = $outer_storage_transfers;
				// The finalizer also runs for terminal paths. Only its own changes reach normal successors.
				$this->unavailable = $final_entry = $this->consumed_on_exit + $storage_entry;
				$final = $this->lexical_block($syntax->finalizer, $target, $function);
				$added = array_diff_key($this->unavailable, $final_entry);
				$cleared = array_diff_key($final_entry, $this->unavailable);
				$storage_join = $added + array_diff_key($storage_join, $cleared);
				if ($final & statement_completion::fallthrough) {
					foreach ($protected_storage_transfers as $edge => $pending) {
						$this->storage_transfers[$edge] = ($this->storage_transfers[$edge] ?? [])
							+ $added + array_diff_key($pending, $cleared);
					}
					if ($this->outward !== []) $completion |= statement_completion::numbered;
					$this->outward += $prior;
				} else $this->outward = $prior;
				$completion = ($final & ~statement_completion::fallthrough)
					| (($final & statement_completion::fallthrough) !== 0 ? $completion : 0);
			}
			$this->unavailable = $storage_join;
			$syntax->completion = $completion;
			return $completion & ~statement_completion::numbered;
		} finally {
			$this->consumed_on_exit += $outer_results;
			$this->finalizer_block = $outer_finalizer;
			$this->in_finalizer = $in_finalizer;
			$this->in_catch = $outer_catch;
		}
	}

	/** A previous catch of this type, an ancestor or the runtime root covers the entire arm. @param bool[] $seen */
	private function check_catch_order(ast_catch_clause $handler, type_definition $caught, array $seen /** array<int,bool> */): void
	{
		if ($seen === []) return;
		$shadowed = isset($seen[spl_object_id(type_registry::exception())]);
		for ($record = Resolved_Value::shared_payload($caught);
			!$shadowed && $record !== null; $record = $record->base()) {
			$shadowed = isset($seen[spl_object_id($record->required)]);
		}
		if ($shadowed) throw new diagnostic($handler->source(), $handler->byte_start(), 'Catch is shadowed by an earlier handler: ' . $caught->name);
	}

	/** Observe ancestry through the selected payload's stable symbol and layout invalidation. */
	private function require_exception(?type_definition $type, ast_node $site, bool $catch = false): void
	{
		if ($type instanceof type_exception) {
			if ($catch && $type->nullable) {
				throw new diagnostic($site->source(), $site->byte_start(), 'Catch requires a non-nullable exception type');
			}
			return;
		}
		if (($record = Resolved_Value::shared_payload($type)) !== null) {
			$this->dependencies?->watch($this->symbols->entry($record->declaration->symbol_key()), $this->owner);
			if ((!$catch || !Resolved_Value::allows_absence($type)) && $record->exception_descendant()) return;
		}
		throw new diagnostic($site->source(), $site->byte_start(), 'Throw and catch require core Exception or a shared descendant');
	}

	/**
	 * Statement and fallback throws use the same admission and settled root conversion.
	 * Stage 3. Check the exception operand once before marking either body path unreachable.
	 */
	#[Migrated('M11')]
	#[Action('throw_value')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_CONTROL)]
	private function prepare_throw(ast_throw_expression $throw, ?string $initializing = null): void
	{
		$operand = $throw->operand;
		$this->value($operand, $initializing);
		$this->require_exception($operand->type_def(), $operand);
		$type = $operand->type_def();
		$throw->settle_throw($type instanceof type_exception ? value_conversion::identity
			: type_registry::exception()->prepare_conversion($operand, conversion_context::typed_destination));
		$this->publish_input($operand, output: true);
	}
}
