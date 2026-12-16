<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/selection.php';

/** Resolve structured statements into lexical regions and concrete CFG successors. */
trait Lowered_Control
{
	use Lowered_Selection;

	private bool $has_flow = false;
	private int $next_block = 0;
	private int $depth = 0;
	/** @var array<int,bool> Immutable scalar bindings that may first be borrowed on one successor. */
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
		foreach ($this->unplaced as $id => $_) {
			$value = $this->locals[$id];
			if ($value instanceof scalar_place) continue;
			$place = $this->function->place();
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
		$before = $this->function->instructions;
		$this->function->instructions = [];
		$guards = $this->next_guard;
		$this->scoped(function () use ($binding, $guards) {
			$value = $this->value($binding->initializer);
			// A temporary defined inside a retained initializer region cannot name the local outside it.
			if (is_string($value) && ($this->next_guard !== $guards || $this->function->region->allocates_pack)) {
				$this->locals[spl_object_id($binding)] ??= $this->function->place();
			}
			$this->initialize($binding, $value);
		});
		$expression = $this->function->instructions;
		$this->function->instructions = $before;
		unset($before);
		$owns = $guards !== $this->next_guard || $expression[0]->allocates_pack;
		$end = count($expression) - (int)!$owns;
		for ($i = (int)!$owns; $i < $end; ++$i) $this->function->instructions[] = $expression[$i];
	}

	/** Returning from a nested region exits the function directly. */
	private function scoped(\Closure $body, ?scalar_place $published_record = null): void
	{
		$aliases = $this->aliases;
		$outer = $this->function->region;
		$region = $this->function->region = new lowered_region();
		$this->function->instructions[] = $region;
		$this->regions[] = $region;
		++$this->depth;
		$body();
		if (isset($this->function->return_kind)) {
			$this->route_return($this->function->return_kind, $this->function->return_value ?? 0);
			unset($this->function->return_kind, $this->function->return_value);
		}
		--$this->depth;
		array_pop($this->regions);
		$this->function->instructions[] = $published_record === null ? lowered_scope::leave : new lowered_scope_publish_record($published_record);
		$this->function->region = $outer;
		$this->aliases = $aliases;
	}

	/** Dispatch control statements independently of scalar storage and calls. */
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
		} elseif ($s instanceof ast_property_compound && $s->target instanceof ast_name_expression
			&& $s->target->declaration() instanceof ast_global_declaration
			&& type_registry::is_numeric_scalar($type = $s->target->type_def())) {
			$this->scoped(fn() => $this->scalar_compound($s, $this->reference($s->target), $type));
		} elseif ($s instanceof ast_property_update && $s->target instanceof ast_name_expression
			&& $s->target->declaration() instanceof ast_global_declaration
			&& type_registry::is_numeric_scalar($type = $s->target->type_def())) {
			$place = $this->reference($s->target);
			$old = $this->function->load($place);
			$this->function->store($place, $this->numeric_update($s, $old, $type));
		} elseif (self::numeric_field_mutation($s)) {
			if ($s instanceof ast_property_compound) $this->numeric_field_compound($s);
			else $this->numeric_field_update($s);
		} elseif ($s::class === ast_update_statement::class) {
			$type = $s->local_def()->type_def();
			if ($type instanceof type_result_int64 || $type instanceof type_result_float64) {
				$this->update_numeric_result($s, $type);
			} else $this->update_local($s);
		} else return false;
		return true;
	}

	/** Select the ordinary numeric field worker from the prepared destination and operation. */
	public static function numeric_field_mutation(ast_statement $site): bool
	{
		return ($site instanceof ast_property_update || ($site instanceof ast_property_compound && $site->calculates_value()))
			&& $site->target instanceof ast_field_expression && $site->target->key_write_root === null
			&& type_registry::is_numeric_scalar($site->target->type_def());
	}

	/** Retain the selected field through RHS evaluation and optionally publish its updated value. */
	private function numeric_field_compound(ast_property_compound $site, ?scalar_place $result = null): void
	{
		$this->scoped(function () use ($site, $result) {
			$slot = $site->target->write_selection !== null ? $this->field_write_destination($site->target)
				: ($site->simple_compound_rhs() ? $this->reference($site->target) : $this->collection_place($site->target));
			$this->scalar_compound($site, $slot, $site->target->type_def());
			if ($result !== null) $this->function->store($result, $this->function->load($slot));
		});
	}

	/** Update the selected field and optionally carry the independent prefix or postfix snapshot. */
	private function numeric_field_update(ast_property_update $site, ?scalar_place $result = null): void
	{
		$place = $this->field_write_destination($site->target);
		$old = $this->function->load($place);
		$value = $this->numeric_update($site, $old, $site->target->type_def());
		$this->function->store($place, $value);
		if ($result !== null) $this->function->store($result, $site->postfix ? $old : $value);
	}

	/** Keep the value snapshot outside the receiver's temporary lifetime. */
	private function numeric_field_write_value(ast_property_write_expression $site): string
	{
		$result = $this->function->place();
		$write = $site->write;
		if ($write instanceof ast_property_compound) $this->numeric_field_compound($write, $result);
		else $this->scoped(fn() => $this->numeric_field_update($write, $result));
		return $this->function->load($result);
	}

	/** Store a packed update and optionally capture its independent prefix or postfix value. */
	private function update_numeric_result(ast_update_statement $site, carrier_type_definition $type, ?scalar_place $output = null): void
	{
		$slot = $this->aliases[$site->name] ?? $this->locals[spl_object_id($site->local_def())];
		$old = $this->result_numeric_payload($slot, $type);
		if ($output !== null && $site->postfix) $this->function->define(scalar_opcode::error_assign, [$output, $slot]);
		$updated = $this->numeric_update($site, $old, $type->payload_type);
		$this->write_result_numeric_payload($slot, $type, $updated);
		if ($output !== null && !$site->postfix) $this->function->define(scalar_opcode::error_assign, [$output, $slot]);
	}

	/** Publish the new local value once and select the snapshot required by prefix or postfix use. */
	private function update_local(ast_update_statement $s): int|string
	{
		$id = spl_object_id($s->local_def());
		$type = $s->local_def()->type_def();
		if (self::carrier_name($type) !== null && in_array($type->payload_type, [type_int64::instance(), type_float64::instance()], true)) {
			$slot = $this->aliases[$s->name] ?? $this->locals[$id];
			$old = $this->checked_payload($slot);
			$previous = $s->postfix ? $this->function->load($slot) : null;
			$new = $this->numeric_update($s, $old, $type->payload_type);
			$this->function->store($this->function->field($slot, 'payload'), $new);
			return $previous ?? $this->function->load($slot);
		}
		if (!type_registry::is_numeric_scalar($type)) Scalar_Lowering::unsupported($s);
		$place = $this->aliases[$s->name] ?? $this->locals[$id];
		$value = $place instanceof scalar_place ? $this->function->load($place) : $place;
		$result = $this->numeric_update($s, $value, $type);
		if ($place instanceof scalar_place) $this->function->store($place, $result);
		else $this->locals[$id] = $result;
		return $s->postfix ? $value : $result;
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
				elseif ($condition instanceof ast_call_expression && $condition->type_def() === type_void::instance()) $this->call($condition);
				else $this->value($condition);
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
}
