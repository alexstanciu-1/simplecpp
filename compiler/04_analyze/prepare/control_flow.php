<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Joins branches and validates transfers to lexical targets.
 * Stage 3. Join availability and initialization on the same reachable edges for all body kinds.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::CONTROL)]
#[Responsibilities(Responsibility::EVALUATION, Responsibility::EFFECTS)]
#[MigrationPending('M10')]
trait Preparation_Control_Flow
{
	/**
	 * Prepare all alternatives once, with lexical frames and conservative value barriers at alternatives and join.
	 * Stage 3. Join availability and initialization on the same reachable edges for all body kinds.
	 */
	#[Action('branch')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_CONTROL)]
	private function conditional(ast_if_statement $statement, source_file $source, ?entry_target $target,
		statement_return_target $function, ?ast_parameter_declaration $view): int /** uint8 */
	{
		$completion = 0;
		$has_else = false;
		$before = $this->constructor_initialization?->states;
		$joined = null;
		$remaining = $this->guards;
		$surviving = $remaining;
		$remaining_ready = $this->take_ready;
		$remaining_status = $this->take_status;
		$ready_join = $status_join = null;
		$remaining_storage = $this->unavailable;
		$storage_join = [];
		$tests_continue = true;
		$paired = count($statement->arms) === 2 && $statement->arms[1]->condition === null;
		foreach ($statement->arms as $arm) {
			if ($before !== null) $this->constructor_initialization->states = $before;
			$this->forget_values();
			$this->guards = $remaining;
			$this->take_ready = $remaining_ready;
			$this->take_status = $remaining_status;
			$this->unavailable = $remaining_storage;
			$guard = $presence = null;
			if ($arm->condition !== null) {
				$this->guard_reads = [];
				$this->condition($arm->condition);
				$this->publish_input($arm->condition);
				if ($statement->parent === $this->owner) {
					$this->demands?->record(demand_kind::branch_test, $arm->condition);
					$this->requirements?->scratch->receiver_test($arm->condition);
				}
				if ($arm->condition->completion() === return_behavior::no_continuation) {
					$tests_continue = false;
					$has_else = true;
					$completion |= statement_completion::throws;
				}
				$remaining_storage = $this->unavailable;
				if ($view !== null && ($arm->condition::class !== ast_name_expression::class
					|| $view === $function->parameters[0] || !$arm->condition->refers_to($function->parameters[0]))) {
					throw new diagnostic($source, $arm->condition->byte_start(), 'A callback view condition requires its by-value bool parameter');
				}
				$remaining = $this->guards;
				$remaining_status = $this->take_status;
				$remaining_ready = $this->take_ready;
				$this->condition_paths($arm->condition, $remaining_ready, $remaining_storage);
				if ($surviving !== []) $surviving = array_intersect_key($surviving, $remaining);
				$guard = $this->branch_guard($arm->condition, $function, $paired);
				if ($guard !== null && $paired && ($union = $guard->operand->type_def()) instanceof class_union_type_definition) {
					$id = $guard->operand->local_def()->storage_id();
					$other = $union->remaining_arm($guard->target_type()->payload);
					$this->guards[$id] = $guard === $arm->condition ? $guard : $other;
					$remaining[$id] = $guard === $arm->condition ? $other : $guard;
				} elseif ($guard !== null && $guard === $arm->condition) {
					$this->guards[$guard->operand->local_def()->storage_id()] = $guard;
				}
				$positive_presence = true;
				$presence = $this->nullable_presence_guard($arm->condition, $positive_presence);
				if ($presence !== null) {
					$id = $presence->storage_id();
					if ($positive_presence) $this->guards[$id] = $arm->condition;
					else $remaining[$id] = $arm->condition;
				}
			}
			else {
				$has_else = true;
			}
			$this->local_frames[] = [];
			$arm_completion = $this->sequence($arm->body->statements, $source, $target, $function, $view);
			array_pop($this->local_frames);
			if (!$tests_continue) continue;
			$completion |= $arm_completion;
			if (($arm_completion & statement_completion::fallthrough) !== 0) {
				$storage_join = self::join_storage($storage_join, $this->unavailable);
				$ready_join = $ready_join === null ? $this->take_ready : array_intersect_key($ready_join, $this->take_ready);
				$status_join = $status_join === null ? $this->take_status : self::common_status($status_join, $this->take_status);
				foreach ($surviving as $id => $previous) {
					if (($this->guards[$id] ?? null) !== $previous) unset($surviving[$id]);
				}
			} elseif ($guard !== null && count($statement->arms) === 1
				&& ($arm_completion & ~(statement_completion::returns | statement_completion::throws)) === 0) {
				$id = $guard->operand->local_def()->storage_id();
				if ($arm->condition instanceof ast_not_expression) $surviving[$id] = $guard;
				elseif (($union = $guard->operand->type_def()) instanceof class_union_type_definition) {
					$surviving[$id] = $union->remaining_arm($guard->target_type()->payload);
				}
			}
			if ($presence !== null && !$positive_presence && count($statement->arms) === 1
				&& ($arm_completion & ~(statement_completion::returns | statement_completion::throws)) === 0) {
				$surviving[$presence->storage_id()] = $arm->condition;
			}
			if ($before !== null && ($arm_completion & statement_completion::fallthrough) !== 0) {
				$states = $this->constructor_initialization->states;
				$joined = self::join_initialization($joined, $states);
			}
		}
		if ($before !== null) {
			if (!$has_else) {
				$joined = self::join_initialization($joined, $before);
			}
			$this->constructor_initialization->states = $joined ?? $before;
		}
		$this->forget_values();
		$this->guards = $surviving;
		$this->unavailable = $has_else ? $storage_join : self::join_storage($storage_join, $remaining_storage);
		$this->take_ready = $has_else ? ($ready_join ?? []) : ($ready_join === null ? $remaining_ready : array_intersect_key($ready_join, $remaining_ready));
		$this->take_status = $has_else ? ($status_join ?? []) : ($status_join === null ? $remaining_status : self::common_status($status_join, $remaining_status));
		return $completion | ($has_else ? 0 : statement_completion::fallthrough);
	}

	/**
	 * Resolve one destination. Nonlocal completion becomes visible when its target is reached.
	 * Stage 3. Preserve destination-specific exits when merging ordinary and symbolic loop checks.
	 */
	#[Migrated('M10')]
	#[Action('loop_transfer')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_CONTROL)]
	private function transfer(ast_loop_transfer $statement, source_file $source, bool $generator): int
	{
		$destination = $statement instanceof ast_break_statement ? $this->break_target() : $this->loop;
		$nonlocal = false;
		if ($statement->numbered()) {
			if ($generator) throw new diagnostic($source, $statement->byte_start(), 'Numbered exits in yield producers are deferred');
			$depth = $statement->depth();
			$nonlocal = $depth > 1;
			for ($node = $statement->parent; !($node instanceof ast_function_body); $node = $node->parent) {
				if ($node instanceof ast_repeating_statement || ($statement instanceof ast_break_statement && $node instanceof ast_switch_statement)) {
					if (--$depth === 0) {
						$destination = $node;
						break;
					}
				}
			}
			if ($depth !== 0) throw new diagnostic($source, $statement->byte_start(), 'Exit depth exceeds enclosing eligible targets');
		}
		if ($destination === null) {
			throw new diagnostic($statement->source(), $statement->byte_start(), 'Break/continue requires an enclosing loop or, for break, a switch');
		}
		if ($this->finalizer_block !== null && $destination->start < $this->finalizer_block->start) {
			throw new diagnostic($source, $statement->byte_start(), 'Break/continue cannot leave a finally block');
		}
		if ($destination instanceof ast_switch_statement && $this->constructor_initialization !== null) {
			$key = $destination->start;
			$this->switch_break_states[$key] = self::join_initialization($this->switch_break_states[$key] ?? null, $this->constructor_initialization->states);
		}
		$statement->target = $destination;
		$edge = 2 * $destination->start + (int)($statement instanceof ast_continue_statement);
		$this->storage_transfers[$edge] = self::join_storage($this->storage_transfers[$edge] ?? [], $this->unavailable);
		$next = $statement instanceof ast_break_statement ? statement_completion::breaks : statement_completion::continues;
		if ($nonlocal || ($statement instanceof ast_break_statement && $destination instanceof ast_while_else_statement)) {
			$this->outward[$edge] = true;
			return 0;
		}
		return $next;
	}
}
