<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/selection.php';
require_once __DIR__ . '/discard_storage.php';

/**
 * Resolve structured statements into lexical regions and concrete CFG successors.
 * Stage 3: preserve lexical destinations and branch order for direct and projected values.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CONTROL)]
#[Responsibilities(Responsibility::CONTROL_FLOW)]
#[MigrationPending('M10')]
trait Lowered_Control
{
	use Lowered_Selection;
	use Lowered_Effects;

	private bool $has_flow = false;
	private int $next_block = 0;
	private int $depth = 0;
	/** @var array<int,string> Physical slots of immutable scalar bindings that may first be borrowed on one successor. */
	private array $unplaced = [];
	/** @var array<int,lowered_label> Prepared statement identity to exit destination. */
	private array $breaks = [];
	/** @var array<int,lowered_label> Prepared loop identity to advance destination. */
	private array $continues = [];

	/** Allocate stable storage before paths diverge. Every path sees the same initialized place. */
	private function begin_flow(): void
	{
		if ($this->has_flow) return;
		$this->has_flow = true;
		foreach ($this->unplaced as $id => $kind) {
			$value = $this->locals[$id];
			if ($value instanceof scalar_place) continue;
			$place = $this->function->place($kind);
			$this->function->store($place, $value);
			$this->locals[$id] = $place;
		}
		$this->unplaced = [];
	}

	private function label(string $role): lowered_label
	{
		return new lowered_label($role . $this->next_block++, $this->depth);
	}

	private function jump(lowered_label $target): void
	{
		$this->function->instructions[] = new lowered_jump($target);
	}

	/** Keep scalar temporaries through their final use; elide the region for a guard-free expression. */
	private function scalar_initializer(ast_local_declaration $binding): void
	{
		$guards = $this->next_guard;
		$expression = $this->capture_steps(fn() => $this->scoped(function () use ($binding, $guards) {
			$value = $this->value($binding->initializer);
			// A temporary defined inside a retained initializer region cannot name the local outside it.
			if (is_string($value) && ($this->next_guard !== $guards || $this->function->region->allocates_pack)) {
				$this->locals[spl_object_id($binding)] ??= $this->function->place(Lowered_Declarations::addressable_word($binding->type_def()) ?? 'i64');
			}
			$this->initialize($binding, $value);
		}));
		$owns = $guards !== $this->next_guard || $expression[0]->allocates_pack;
		$end = count($expression) - (int)!$owns;
		for ($i = (int)!$owns; $i < $end; ++$i) $this->function->instructions[] = $expression[$i];
	}

	/** @return lowered_label[] Right operand entry and the two left operand successors. */
	private function lazy_edges(binary_operator $operator, lowered_label $yes, lowered_label $no): array /** array{lowered_label,lowered_label,lowered_label} */
	{
		$rhs = $this->label('rhs');
		return $operator === binary_operator::logical_and ? [$rhs, $rhs, $no] : [$rhs, $yes, $rhs];
	}

	/** Returning from a nested region exits the function directly. */
	private function scoped(\Closure $body, ?scalar_place $published_record = null): void
	{
		$aliases = $this->aliases;
		$rows = $this->function->row_mark();
		$outer = $this->function->region;
		$region = $this->function->region = new lowered_region();
		$this->function->instructions[] = $region;
		$this->regions[] = $region;
		++$this->depth;
		$guards = $this->next_guard;
		$body();
		if (isset($this->function->return_kind)) {
			$this->route_return($this->function->return_kind, $this->function->return_value ?? 0);
			unset($this->function->return_kind, $this->function->return_value);
		}
		--$this->depth;
		array_pop($this->regions);
		$this->function->instructions[] = $published_record === null || $guards === $this->next_guard
			? lowered_scope::leave : new lowered_scope_publish_record($published_record);
		$this->function->end_rows($rows);
		$this->function->region = $outer;
		$this->aliases = $aliases;
	}

	/**
	 * Dispatch control statements independently of scalar storage and calls.
	 * Stage 3: select the same branch and loop edges for both representations.
	 */
	#[Migrated('M10')]
	#[Action('control_statement')]
	#[Consumes(Contract::SEMANTIC_CONTROL)]
	#[Produces(Contract::PHYSICAL_CONTROL)]
	private function control_statement(ast_statement $s): bool
	{
		if ($s instanceof ast_for_statement && $this->counted_loop($s)) return true;
		if ($s instanceof ast_if_statement && $this->structured_if($s)) return true;
		if ($s instanceof ast_continue_statement && isset($this->active_loops[spl_object_id($s->target)])) $this->structured_transfer($s);
		elseif ($s instanceof ast_loop_transfer) {
			$id = spl_object_id($s->target);
			if ($s instanceof ast_break_statement && isset($this->active_loops[$id])) {
				$this->breaks[$id] ??= new lowered_label('done' . $this->next_block++, $this->active_loops[$id]->update->depth);
			}
			$this->route_transfer($s instanceof ast_break_statement ? $this->breaks[$id] : $this->continues[$id]);
		} elseif ($s instanceof ast_branch_statement || $s instanceof ast_loop_statement || $s instanceof ast_block_statement) {
			$this->begin_flow();
			$this->scoped(function () use ($s) {
				if ($s instanceof ast_block_statement) $this->block_statements($s->body);
				elseif ($s instanceof ast_if_statement) $this->part('if_chain', fn() => $this->if_chain($s));
				elseif ($s instanceof ast_switch_statement) $this->part('switch', fn() => $this->switch_body($s));
				elseif ($s instanceof ast_loop_statement) $this->part(match (true) {
					$s instanceof ast_do_while_statement => 'do_while',
					$s instanceof ast_for_statement => 'for',
					$s instanceof ast_while_else_statement => 'while_else',
					default => 'while',
				}, fn() => $this->loop($s));
				else Scalar_Lowering::unsupported($s);
			});
		} elseif (self::numeric_field_mutation($s)) {
			$this->numeric_field_write($s);
		} elseif ($s::class === ast_update_statement::class) {
			$this->update_local($s);
		} else return false;
		return true;
	}

	/** Select the ordinary numeric field worker from the prepared destination and operation. */
	public static function numeric_field_mutation(ast_statement $site): bool
	{
		return ($site instanceof ast_property_update || ($site instanceof ast_property_compound && $site->calculates_value() && !$site->string_append))
			&& (($site->target instanceof ast_field_expression && $site->target->key_write_root === null && $site->target->write_selection !== null)
				|| ($site->target instanceof ast_name_expression && $site->target->declaration() instanceof ast_global_declaration));
	}

	/** Select the field once and keep its receiver alive until the final store. */
	private function numeric_field_write(ast_property_compound|ast_property_update $site): void
	{
		$this->scoped(function () use ($site) {
			$slot = $this->field_write_destination($site->target, $member);
			$this->apply_slot_mutation($site, $slot, $site->target->type_def(), member: $member);
		});
	}

	/** Apply one prepared operation. Only a postfix step delivers the pre-store snapshot. */
	private function apply_slot_mutation(ast_assignment_statement|ast_field_assignment|ast_update_statement $write,
		scalar_place $slot, type_definition $type, ?ast_local_binding $local = null, ?string $member = null): int|string
	{
		if ($local !== null) {
			$destination = $this->destination_provider($local);
			return $this->integer_mutation($write, $slot, $type, $destination ?? $this->iteration_destination($local), $destination !== null);
		}
		if ($this->integer_element($type)) return $this->integer_mutation($write, $slot, $type, null, false, $member);
		if ($write instanceof ast_update_statement) return $this->update_slot($write, $slot, $type);
		$field = $write instanceof ast_field_assignment;
		$operator = $field ? null : $write->operator;
		if ($operator === binary_operator::coalesce) {
			$this->write_absent_carrier($slot, fn() => $this->write_direct_carrier($slot, $write->value, $write->conversion()));
		} elseif ($operator !== null) {
			$this->scalar_compound($write, $slot, $type);
		} else {
			$conversion = $write->conversion();
			if (lowered_layout::carrier_layout_name($slot->type)) $this->commit_direct_carrier($slot, $write->value, $conversion);
			else $this->function->store($slot, $this->word_operand($type, $write->value, $conversion));
		}
		return $this->function->load($slot);
	}

	/** A discarded first write uses the statement path. A continuation must preserve the initial selection. */
	private function discard_mutation(ast_expression $expression): void
	{
		$write = $expression->mutation();
		if (($write instanceof ast_index_update && $write->coalescing_write !== null)
			|| (($write instanceof ast_assignment_statement || $write instanceof ast_update_statement) && $write->selected !== null)) {
			$type = $expression->type_def();
			if (Lowered_Declarations::handle($type) || Lowered_Declarations::owned_text_storage($type) !== null) {
				$this->mutation_snapshot($expression, null);
			} elseif (carrier_storage::of($type) === carrier_storage::nullable_text) $this->nullable_string_operand($expression);
			else $this->mutation_word($expression, consume: false);
		} else $this->statements([$write]);
	}

	/**
	 * Collect continuations outside-in. Only the original producer selects storage.
	 * @return array{ast_expression,ast_statement,list<ast_assignment_statement|ast_update_statement>}
	 */
	private function mutation_chain(ast_expression $expression): array
	{
		$steps = [];
		$write = $expression->mutation();
		while (($write instanceof ast_update_statement || $write instanceof ast_assignment_statement)
			&& $write->selected !== null && $write->selected instanceof prepared_mutation) {
			$steps[] = $write;
			$expression = $write->selected;
			$write = $expression->mutation();
		}
		return [$expression, $write, array_reverse($steps)];
	}

	/** Preserve a managed destination and run each enclosing test after its own committed step.
	 * @param list<ast_storage_write> $continuation */
	private function mutation_snapshot(ast_expression $expression, ?\Closure $commit, array $continuation /** list<ast_storage_write> */ = [],
		?lowered_label $reject = null, bool $truth = false, ?\Closure $outer = null): ?scalar_place
	{
		[$base, $write, $steps] = $this->mutation_chain($expression);
		$after = $this->mutation_tests($expression, count($steps), $reject, $truth, $outer);
		if ($continuation) $steps = [...$steps, ...$continuation];
		if (isset($write->branches)) return $this->selected_snapshot($write, $steps, $commit, $after);
		if ($write instanceof ast_index_compound && $write->operator === binary_operator::coalesce && $write->store_call) {
			return $this->conditional_provider_snapshot($write, $steps, $after);
		}
		if ($write instanceof ast_index_assignment && Resolved_Value::shared_payload($base->type_def()) !== null)
			return $this->indexed_owner_result($write, $base->target, $steps, $after);
		if (($write instanceof ast_index_assignment || $write instanceof ast_index_compound)
			&& Lowered_Declarations::owned_text_storage($base->type_def()) !== null) {
			return $this->indexed_text_result($write, $base->target, steps: $steps, after: $after);
		}
		return $this->commit_managed_steps($this->field_write_destination($base->target), $base->type_def(), [$write, ...$steps], $commit, $after);
	}

	/** Do not move a borrowed destination into a result slot when no consumer requests a snapshot.
	 * @param list<ast_storage_write> $writes */
	private function commit_managed_steps(scalar_place $slot, type_definition $type, array $writes /** list<ast_storage_write> */,
		?\Closure $commit, ?\Closure $after): ?scalar_place
	{
		foreach ($writes as $i => $step) {
			if ($commit !== null) $snapshot = $commit($slot, $step);
			elseif (!$this->discard_managed_step($slot, $step, $type)) Scalar_Lowering::unsupported($step);
			if ($after !== null) $after($i, $snapshot ?? $slot);
		}
		return $snapshot ?? null;
	}

	/** Each short selector tests its own result before the next write. The enclosing step count starts there. */
	private function mutation_tests(ast_expression $expression, int $tested /** uint32 */, ?lowered_label $reject, bool $truth, ?\Closure $outer): ?\Closure
	{
		if ($reject === null && $outer === null) return null;
		return function (int $i, int|string|scalar_place $value) use ($expression, $tested, $reject, $truth, $outer) {
			if ($i === $tested && $reject !== null) {
				if ($value instanceof scalar_place) $this->test_destination($expression, $value, $reject, $truth);
				else {
					$type = $expression->type_def();
					if ($type->scalar_kind() === value_kind::floating) $value = $this->native_truth($type,
						new lowered_runtime_argument('float64_bits', $value), cpp_adapter_mode::value);
					$this->branch_absent($value, $reject);
				}
			}
			if ($i > $tested && $outer !== null) $outer($i - $tested - 1, $value);
		};
	}

	/** A scalar result can leave the destination scope without extending its receiver lifetime.
	 * @param list<ast_storage_write> $continuation */
	private function mutation_word(ast_expression $expression, bool $consume = true,
		array $continuation /** list<ast_storage_write> */ = [], ?lowered_label $reject = null, ?\Closure $outer = null): int|string
	{
		[$base, $write, $steps] = $this->mutation_chain($expression);
		$after = $this->mutation_tests($expression, count($steps), $reject, true, $outer);
		$expression = $base;
		if ($continuation) $steps = [...$steps, ...$continuation];
		if (isset($write->branches)) return $this->selected_mutation($write, $steps, $consume, $after);
		if ($write instanceof ast_index_assignment || $write instanceof ast_index_update || $write instanceof ast_index_compound) {
			$target = $write instanceof ast_index_assignment ? $expression->target : $write->target;
			return $this->indexed_write_value($write, $steps, $consume, $target, $after);
		}
		if ($write::class === ast_update_statement::class && !$steps) return $this->update_local($write);
		$type = $expression->type_def();
		$apply = function (scalar_place $slot, ?string $member = null) use ($write, $steps, $type, $after) {
			$local = !isset($write->target) && $this->integer_element($type) ? $write->local_def() : null;
			$result = $this->apply_slot_mutation($write, $slot, $type, $local, $member);
			foreach ($steps as $index => $step) {
				if ($after !== null) $after($index, $result);
				$result = $this->apply_slot_mutation($step, $slot, $type, $local, $member);
			}
			return $result;
		};
		if ($write::class === ast_assignment_statement::class) return $apply($this->reference($expression->target));
		if ($write::class === ast_update_statement::class) {
			$slot = $this->aliases[$write->name] ?? $this->locals[spl_object_id($write->local_def())];
			if (!$slot instanceof scalar_place) {
				$slot = $this->locals[spl_object_id($write->local_def())] = $this->materialize_word($slot, $type);
			}
			return $apply($slot);
		}
		$result = $consume ? $this->function->place($this->carrier_name($type) ?? 'i64') : null;
		$this->scoped(function () use ($apply, $result, $write) {
			$slot = $this->field_write_destination($write->target, $member);
			$value = $apply($slot, $member);
			if ($result !== null) $this->function->store($result, $value);
		});
		return $result === null ? 0 : $this->function->load($result);
	}

	/** A later continuation needs the same live slot even for a previously unplaced local. */
	private function materialize_word(int|string $initial, type_definition $type): scalar_place
	{
		$slot = $this->function->place(Lowered_Declarations::addressable_word($type) ?? 'i64');
		$this->function->store($slot, $initial);
		return $slot;
	}

	/** A step preserves the storage width and snapshots the whole optional for postfix use. */
	private function update_slot(ast_update_statement $s, scalar_place $slot, type_definition $type): string
	{
		$carrier = $type instanceof carrier_type_definition;
		$old = $carrier ? $this->checked_payload($slot) : $this->function->load($slot);
		$previous = $s->postfix ? ($carrier ? $this->function->load($slot) : $old) : null;
		$new = $this->numeric_update($s, $old, $carrier ? $type->payload_type : $type);
		$this->function->store($carrier ? $this->function->field($slot, 'payload') : $slot, $new);
		return $previous ?? ($carrier ? $this->function->load($slot) : $new);
	}

	/** Publish the new local value once and select the snapshot required by prefix or postfix use. */
	private function update_local(ast_update_statement $s): int|string
	{
		$id = spl_object_id($s->local_def());
		$type = $s->local_def()->type_def();
		$place = $this->aliases[$s->name] ?? $this->locals[$id];
		if ($this->integer_element($type)) {
			return $this->apply_slot_mutation($s, $place, $type, $s->local_def());
		} else {
			// A temporary defined inside an operand scope cannot name a local after that scope ends.
			if (!$place instanceof scalar_place && $this->depth > 0) $place = $this->locals[$id] = $this->materialize_word($place, $type);
			if ($place instanceof scalar_place) return $this->update_slot($s, $place, $type);
			$result = $this->numeric_update($s, $place, $type);
			$this->locals[$id] = $result;
		}
		return $s->postfix ? $place : $result;
	}

	private function updated_word(update_operator $operator, int|string $old): string
	{
		return $this->function->define($operator === update_operator::increment ? scalar_opcode::add : scalar_opcode::subtract, [$old, 1]);
	}

	/** Only an unselected condition continues to the next arm. */
	private function if_chain(ast_if_statement $s): void
	{
		$end = $this->label('join');
		foreach ($s->arms as $arm) {
			$next = $this->label('else');
			if ($arm->condition !== null) {
				$yes = $this->label('then');
				$this->condition($arm->condition, $yes, $next);
				$this->function->instructions[] = $yes;
			}
			$this->scoped(fn() => $this->block_statements($arm->body));
			$this->jump($end);
			if ($arm->condition !== null) $this->function->instructions[] = $next;
		}
		$this->function->instructions[] = $end;
	}

	/** Continue reaches the for update or do-while test. Break skips exhaustion and updates. */
	private function loop(ast_loop_statement $s): void
	{
		$id = spl_object_id($s);
		$end = $this->breaks[$id] = $this->label('done');
		$test = $this->label('test');
		$body = $this->label('body');
		$next = $this->continues[$id] = $s instanceof ast_for_statement ? $this->label('update') : $test;
		$exhaust = $s instanceof ast_while_else_statement ? $this->label('exhaust') : $end;
		if ($s instanceof ast_for_statement) $this->part('init', fn() => $this->statements($s->initializers));
		if ($s instanceof ast_do_while_statement) $this->jump($body);
		$this->function->instructions[] = $test;
		$conditions = $s instanceof ast_for_statement ? $s->conditions : [$s->condition];
		if (!$conditions) $this->jump($body);
		else $this->part('test', fn() => $this->scoped(function () use ($conditions, $body, $exhaust) {
			$last = array_key_last($conditions);
			foreach ($conditions as $i => $condition) {
				if ($i === $last) $this->condition($condition, $body, $exhaust);
				else $this->discard_expression($condition);
			}
		}));
		$this->function->instructions[] = $body;
		$this->part('body', fn() => $this->scoped(fn() => $this->block_statements($s->body)));
		if ($s instanceof ast_for_statement) {
			$this->function->instructions[] = $next;
			$this->part('update', fn() => $this->scoped(fn() => $this->statements($s->updates)));
		}
		$this->jump($test);
		unset($this->breaks[$id], $this->continues[$id]);
		if ($s instanceof ast_while_else_statement) {
			$this->function->instructions[] = $exhaust;
			$this->scoped(fn() => $this->block_statements($s->otherwise));
		}
		$this->function->instructions[] = $end;
	}

	/** Dispatch once, then preserve lexical clause order for fallthrough. */
	private function switch_body(ast_switch_statement $s): void
	{
		$id = spl_object_id($s);
		$end = $this->breaks[$id] = $this->label('switch_end');
		$default = $end;
		$labels = [];
		foreach ($s->arms as $i => $arm) {
			$labels[$i] = $this->label('case');
			if ($arm->condition === null) $default = $labels[$i];
		}
		$this->scoped(function () use ($s, $labels, $default, $end) {
			$has_cases = count($s->arms) > ($default === $end ? 0 : 1);
			$subject = $this->selection_subject($s->subject, $has_cases ? $default : null);
			foreach ($s->arms as $i => $arm) {
				if ($arm->condition === null) continue;
				$next = $this->label('check');
				$this->selection_case($subject, $arm->condition, $labels[$i], $next);
				$this->function->instructions[] = $next;
			}
			$this->jump($default);
		});
		foreach ($s->arms as $i => $arm) {
			$this->function->instructions[] = $labels[$i];
			$this->scoped(fn() => $this->block_statements($arm->body));
		}
		unset($this->breaks[$id]);
		$this->function->instructions[] = $end;
	}

	/** Complete the selected operation, including access checks and temporary cleanup. */
	private function discard_expression(ast_expression $expression): void
	{
		if ($expression->is_effect_free_literal()) return;
		if ($expression->completion() === return_behavior::no_continuation) {
			$this->begin_flow();
			if ($expression instanceof ast_binary_expression && $expression->operator !== binary_operator::coalesce) {
				$this->discard_expression($expression->left);
				if ($expression->left->completion() !== return_behavior::no_continuation) $this->discard_expression($expression->right);
				return;
			}
		}
		if ($expression instanceof ast_call_expression) {
			$this->scoped_call_statement($expression);
			return;
		}
		$this->scoped(function () use ($expression) {
			if ($expression instanceof ast_throw_expression) $this->throw_selected_expression($expression);
			elseif ($expression instanceof prepared_mutation) $this->discard_mutation($expression);
			elseif ($expression instanceof ast_nullsafe_member && $expression->operand instanceof ast_call_expression) {
				$this->discard_nullsafe_call($expression);
			} elseif ($expression instanceof ast_await_expression) $this->call($this->awaited_operand($expression));
			elseif ($expression instanceof ast_ternary_expression && $expression->when_true === null) {
				$this->short_selection($this->truth_word($expression->condition), null, fn() => $this->discard_expression($expression->when_false));
			} elseif ($expression instanceof ast_selection_expression) {
				$this->write_conditional($expression, fn(ast_expression $arm) => $this->discard_expression($arm));
			} elseif ($expression instanceof ast_binary_expression && $expression->operator === binary_operator::coalesce) {
				$this->begin_flow();
				$this->coalescing_effects($expression);
			} elseif (!$this->discard_storage($expression)) {
				if ($expression->type_def()->scalar_kind() === value_kind::floating) $this->float_operand($expression);
				else $this->value($expression);
			}
		});
	}
}
