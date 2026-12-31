<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Emit operations over the runtime's concrete mixed and dynamic storage. */
trait Llvm_Boxes
{
	/**
	 * Emit the runtime operation for a boxed operand, retaining its concrete value kind.
	 * @param lowered_cleanup_local[] $actions
	 */
	private function box_instruction(scalar_instruction $step, Llvm_Control $flow, array $actions): string
	{
		$type = $step->arguments[0]->type;
		$name = 'scpp_' . $type . '_' . $step->op->name;
		$returns = $step->result !== '';
		$output = $returns ? 'i64' : 'void';
		$types = $args = [];
		foreach ($step->arguments as $v) {
			$types[] = $t = $v instanceof scalar_place ? 'ptr' : 'i64';
			$args[] = $t . ' ' . self::operand($v);
		}
		$this->scalar_helpers[$name] = "declare $output @$name(" . implode(', ', $types) . ")\n";
		$this->scalar_helpers[$type] = "declare void @scpp_{$type}_drop(ptr)\n";
		return $flow->call("$output @$name(" . implode(', ', $args) . ')', $returns ? $step->result : '', $actions);
	}

	/** Emit a synchronous SDK operation, preserving the caller's unwind actions.
	 * @param list<string> $args
	 * @param lowered_cleanup_local[] $actions
	 */
	private function box_call(string $name, array $args, Llvm_Control $flow, array $actions): string
	{
		$types = array_map(static fn(string $arg): string => explode(' ', $arg, 2)[0], $args);
		$this->scalar_helpers[$name] = "declare void @$name(" . implode(', ', $types) . ")\n";
		return $flow->call("void @$name(" . implode(', ', $args) . ')', '', $actions);
	}

	/** Keep constant rows in the unit. A computed key patches a private copy after evaluating every operand.
	 * @param lowered_cleanup_local[] $actions
	 */
	private function box_entries(lowered_runtime_call $step, Llvm_Control $flow, array $actions, string &$scratch): string
	{
		$id = $flow->name('entries');
		$row = '{ ptr, i64, i64, ptr, i64 }';
		$rows = $keys = [];
		foreach ($step->box_plan->entries as $i => $entry) {
			$key = is_string($entry->key) ? $this->literal($entry->key) : 'null';
			if ($entry->key instanceof lowered_runtime_argument) {
				$keys[$i] = $entry->key;
				$index = 0;
			} else $index = is_string($entry->key) ? strlen($entry->key) : $entry->key;
			$kind = $entry->kind?->value ?? 0;
			$text = is_string($entry->payload) ? $this->literal($entry->payload) : 'null';
			$payload = is_string($entry->payload) ? strlen($entry->payload) : $entry->payload;
			$rows[] = "$row { ptr $key, i64 $index, i64 $kind, ptr $text, i64 $payload }";
		}
		$n = count($rows);
		$table = '@box.entries.' . $this->next_literal++;
		$this->literal_definitions .= "$table = private unnamed_addr constant [$n x $row] [" . implode(', ', $rows) . "]\n";
		$body = '';
		if ($keys) {
			$scratch .= "  %$id.rows = alloca [$n x $row]\n";
			$body .= "  %$id.template = load [$n x $row], ptr $table\n  store [$n x $row] %$id.template, ptr %$id.rows\n";
			$table = "%$id.rows";
			foreach ($keys as $i => $key) {
				$name = "$id.key.$i";
				$index = self::operand($key->value);
				if ($key->kind === 'string') {
					[$bytes, $index] = $this->byte_span($key->value, $name, $body);
					$body .= "  %$name.text = getelementptr $row, ptr $table, i64 $i\n  store ptr $bytes, ptr %$name.text\n";
				}
				$body .= "  %$name.index = getelementptr $row, ptr $table, i64 $i, i32 1\n  store i64 $index, ptr %$name.index\n";
			}
		}
		$saved = 'null';
		if ($step->arguments) {
			$saved = "%$id";
			$scratch .= "  $saved = alloca ptr, i64 " . count($step->arguments) . "\n";
			foreach ($step->arguments as $i => $arg) {
				if ($arg->kind !== $step->result->type) continue;
				$slot = self::operand($arg->value);
				$body .= "  %$id.$i = getelementptr ptr, ptr $saved, i64 $i\n  store ptr $slot, ptr %$id.$i\n";
			}
		}
		return $body . $this->box_call("scpp_box_{$step->result->type}_initialize",
			['ptr ' . self::operand($step->result), "ptr $table", "i64 $n", "ptr $saved"], $flow, $actions);
	}

	/** Snapshot the already evaluated keys once. A null text address selects the integer key.
	 * @param lowered_cleanup_local[] $actions
	 */
	private function box_path(lowered_runtime_call $step, string $family, Llvm_Control $flow, array $actions, string &$scratch): string
	{
		$op = $step->operation;
		$keys = $step->arguments;
		$root = 'ptr ' . self::operand(array_shift($keys)->value);
		$store = $op === 'box_path_store' || str_starts_with($op, $family . '_set_');
		$value = $store ? 'ptr ' . self::operand(array_pop($keys)->value) : 'ptr null';
		$id = $flow->name('keys');
		$body = '';
		$n = count($keys);
		$base = $n ? "ptr %$id" : 'ptr null';
		if ($n) $scratch .= "  %$id = alloca { ptr, i64 }, i64 $n\n";
		foreach ($keys as $i => $arg) {
			$text = $arg->kind === 'string' ? self::operand($arg->value) : 'null';
			$number = $arg->kind === 'string' ? '0' : self::operand($arg->value);
			$body .= "  %$id.$i = getelementptr { ptr, i64 }, $base, i64 $i\n  store ptr $text, ptr %$id.$i\n"
				. "  %$id.$i.index = getelementptr { ptr, i64 }, $base, i64 $i, i32 1\n  store i64 $number, ptr %$id.$i.index\n";
		}
		$out = $step->result ? 'ptr ' . self::operand($step->result) : 'ptr null';
		$name = "scpp_box_{$family}_";
		if ($op === 'box_probe_read') return $body . $this->box_call($name . 'probe', [$out, $root, $base], $flow, $actions);
		if ($op === 'source_remove') return $body . $this->box_call($name . 'remove', [$out, $root, $base], $flow, $actions);
		if ($op === 'box_key_presence' || $op === 'source_has') {
			$negate = (int)$step->box_plan?->negate;
			return $body . $this->box_call($name . 'has', [$out, $root, $base, "i64 $negate"], $flow, $actions);
		}
		$depth = $step->box_plan?->append ? $n : $n - 1;
		$leaf = $depth === $n ? 'ptr null' : "ptr %$id.$depth";
		$present = $op === 'box_path_presence' ? $out : 'ptr null';
		$read = $op === 'box_path_presence' ? 'ptr null' : $out;
		$check = (int)$step->box_plan?->require_leaf;
		if ($op === 'box_path_increment' || $op === 'box_path_decrement') {
			return $body . $this->box_call($name . $op, [$root, $base, "i64 $depth", $leaf], $flow, $actions);
		}
		return $body . $this->box_call($name . 'path', [$root, $base, "i64 $depth", $leaf, $value, $present, $read, "i64 $check"], $flow, $actions);
	}

	/** The same fixed operation accepts every literal table and path depth in one family.
	 * @param lowered_cleanup_local[] $actions
	 */
	private function independent_box(lowered_runtime_call $step, Llvm_Control $flow, array $actions, string &$scratch): ?string
	{
		$op = $step->operation;
		if ($op === 'initialize_box') return $this->box_entries($step, $flow, $actions, $scratch);
		$input = $step->arguments[0]->value ?? null;
		$family = $input instanceof scalar_place ? $input->type : '';
		if (in_array($op, ['box_nullable_payload', 'box_nullable', 'box_nullable_text_field'], true)) $family = $step->result->type;
		if (!isset(type_registry::BOXED_STORAGE[$family])) return null;
		if (str_starts_with($op, 'box_path_') || str_starts_with($op, $family . '_set_')
			|| in_array($op, ['box_probe_read', 'box_key_presence', 'boxed_interpolation_entry', 'source_has', 'source_remove'], true)) {
			return $this->box_path($step, $family, $flow, $actions, $scratch);
		}
		$kind = $step->box_plan?->kind;
		if ($op === 'boxed_identical' && count($step->arguments) === 1) $kind = value_kind::null;
		$method = $kind ? 'kind' : match ($op) {
			'tagged_output' => 'output',
			'box_present' => 'present',
			'boxed_not_identical' => count($step->arguments) === 1 ? 'present' : null,
			'box_append_value' => 'append',
			'box_step_increment' => 'step_increment',
			'box_step_decrement' => 'step_decrement',
			'boxed_complement' => 'complement',
			'box_nullable_payload' => 'nullable_' . $step->arguments[0]->kind,
			'box_nullable', 'box_nullable_text_field' => $input->type === 'nullable_string' ? 'nullable_string' : null,
			'iteration_limit' => 'limit',
			'iteration_next' => 'next',
			'clear', 'clean', 'empty' => $op,
			default => null,
		};
		if ($method === null) return null;
		$args = $step->result ? ['ptr ' . self::operand($step->result)] : [];
		foreach ($step->arguments as $arg) {
			$args[] = ($arg->value instanceof scalar_place ? 'ptr ' : 'i64 ') . self::operand($arg->value);
		}
		if ($kind) $args[] = "i64 $kind->value";
		if ($method === 'next' && count($args) === 5) $args[] = 'ptr null';
		return $this->box_call("scpp_box_{$family}_$method", $args, $flow, $actions);
	}
}
