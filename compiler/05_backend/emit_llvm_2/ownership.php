<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Thread-confined strong references. A private header carries count, completion and final release. */
trait Llvm2_Ownership
{
	private scalar_function $function;
	private ?lowered_cleanup_edge $edge = null;

	/** The target currently qualifies word fields, strong slots and dense byte owners. */
	private function record_type(lowered_layout $layout): string
	{
		$name = "%$layout->name";
		if (!isset($this->globals[$name])) {
			$fields = [];
			foreach ($layout->fields as $field => $kind) {
				if ($layout->indices[$field] !== count($fields)) throw new \RuntimeException("runtime_2 unsupported field layout $name");
				$fields[] = $this->member_type($layout, $field);
			}
			$this->globals[$name] = "$name = type { " . implode(', ', $fields) . " }\n";
		}
		return $name;
	}

	/** Size queries and field access must agree on the exact in-memory width. */
	private function member_type(lowered_layout $layout, string $field): string
	{
		$kind = $layout->fields[$field];
		return self::narrow($kind) ?? match ($kind) {
			'i64', 'f64' => 'i64',
			'shared' => 'ptr',
			'sequence' => $this->buffer_type($layout->buffer_slot($field)),
			'string' => $this->buffer_type($this->text_key()),
			default => isset($this->records[$kind]) ? $this->record_type($this->records[$kind])
				: throw new \RuntimeException("runtime_2 missing field storage $layout->name.$field ($kind)"),
		};
	}

	/** LLVM computes padding and alignment from the same structural definition used for access. */
	private function layout_query(lowered_layout_query $step): string
	{
		$layout = $step->layout;
		$record = $this->record_type($layout);
		$offset = match ($step->query) {
			layout_query::size => "$record, ptr null, i32 1",
			layout_query::alignment => "{ i8, $record }, ptr null, i32 0, i32 1",
			layout_query::offset => "$record, ptr null, i32 0, i32 " . $layout->indices[$step->field],
			layout_query::field_size => $this->member_type($layout, $step->field) . ', ptr null, i32 1',
		};
		return "  store i64 ptrtoint (ptr getelementptr ($offset) to i64), ptr " . self::operand($step->result) . "\n";
	}

	private function ownership(): void
	{
		if (isset($this->globals['control'])) return;
		$release = $this->external('release');
		$exit = $this->external('terminate');
		$this->globals['control'] = <<<IR
%control = type { i32, i32, ptr }
define internal void @retain(ptr %owner) {
  %empty = icmp eq ptr %owner, null
  br i1 %empty, label %done, label %hold
hold:
  %count = load i32, ptr %owner
  %full = icmp eq i32 %count, -1
  %dead = icmp eq i32 %count, 0
  %invalid = or i1 %full, %dead
  br i1 %invalid, label %fatal, label %increment
increment:
  %next = add nuw i32 %count, 1
  store i32 %next, ptr %owner
  br label %done
fatal:
  call $exit(i32 1)
  unreachable
done:
  ret void
}
define internal void @release(ptr %owner) {
  %empty = icmp eq ptr %owner, null
  br i1 %empty, label %done, label %drop
drop:
  %count = load i32, ptr %owner
  %next = sub nuw i32 %count, 1
  store i32 %next, ptr %owner
  %last = icmp eq i32 %next, 0
  br i1 %last, label %destroy, label %done
destroy:
  %slot = getelementptr %control, ptr %owner, i32 0, i32 2
  %finish = load ptr, ptr %slot
  %flag = getelementptr %control, ptr %owner, i32 0, i32 1
  %armed = load i32, ptr %flag
  %complete = icmp ne i32 %armed, 0
  %payload = getelementptr %control, ptr %owner, i32 1
  call void %finish(ptr %payload, i1 %complete)
  call $release(ptr %owner)
  br label %done
done:
  ret void
}

IR;
	}

	/** Run the armed destructor before releasing member references in reverse order. */
	private function final_release(?lowered_layout $layout, ?lowered_destructor $drop): string
	{
		$name = '@finish.' . ($layout?->name ?? $drop?->record ?? 'empty');
		if (isset($this->globals[$name])) return $name;
		$type = $layout ? $this->record_type($layout) : '';
		$text = "define internal void $name(ptr %self, i1 %armed) {\n"
			. "  br i1 %armed, label %authored, label %fields\nauthored:\n";
		if ($drop?->callable) {
			$s = $drop->callable;
			$this->imports[$s->name] = $s;
			$exit = $this->external('terminate');
			$text .= '  %status = call ' . $this->signature($s, ['self']) . "\n"
				. Llvm2_Return::layout($s)->check('%status')
				. "  br i1 %status.failed, label %fatal, label %fields\nfatal:\n  call $exit(i32 1)\n  unreachable\n";
		} else {
			foreach ($drop?->outputs ?? [] as $i => $output) {
				if (!$output instanceof lowered_drop_field) throw new \RuntimeException('runtime_2 requires text output');
				$text .= "  %addr.$i = getelementptr $type, ptr %self, i32 0, i32 $output->index\n"
					. "  %word.$i = load i64, ptr %addr.$i\n" . $this->print_word("%word.$i");
			}
			$text .= "  br label %fields\n";
		}
		$text .= "fields:\n";
		foreach (array_reverse($layout?->fields ?? [], true) as $field => $kind) {
			if ($kind === 'sequence' || $kind === 'string') {
				$i = $layout->indices[$field];
				$ops = $this->buffer_ops($layout->buffer_slot($field) ?? $this->text_key());
				$text .= "  %slot.$i = getelementptr $type, ptr %self, i32 0, i32 $i\n  call void $ops.drop(ptr %slot.$i)\n";
				continue;
			}
			if (isset($this->records[$kind])) {
				$i = $layout->indices[$field];
				$child = $this->physical_descriptor("element_$kind");
				$text .= "  %slot.$i = getelementptr $type, ptr %self, i32 0, i32 $i\n"
					. "  call void @compound.retire(ptr $child, ptr %slot.$i, i64 1)\n";
				continue;
			}
			if ($kind !== 'shared') continue;
			$i = $layout->indices[$field];
			$text .= "  %slot.$i = getelementptr $type, ptr %self, i32 0, i32 $i\n"
				. "  %child.$i = load ptr, ptr %slot.$i\n  call void @release(ptr %child.$i)\n";
		}
		$this->globals[$name] = $text . "  ret void\n}\n";
		return $name;
	}

	/** Allocate inactive storage and publish only after allocation succeeds. */
	private function acquire(lowered_owner_write $step, string $id): string
	{
		$initial = $step->initial_value;
		$layout = $step->default_layout ?? ($initial ? $this->function->layouts[$initial->type] : null);
		$drop = $step->drop ?? ($layout ? ($this->function->destructors[$layout->name] ?? null) : null);
		$finish = $this->final_release($layout, $drop);
		$type = $layout ? $this->record_type($layout) : '{}';
		$allocate = $this->external('allocate');
		$armed = $drop && ($drop->after_constructor || $step->default_layout !== null) ? 0 : 1;
		$text = "  $id.end = getelementptr { %control, $type }, ptr null, i32 1\n"
			. "  $id.size = ptrtoint ptr $id.end to i64\n  $id = call $allocate(i64 $id.size)\n"
			. "  $id.ok = icmp ne ptr $id, null\n" . $this->guard("$id.ok", 'allocation_failed')
			. "  store %control { i32 1, i32 $armed, ptr $finish }, ptr $id\n";
		if ($layout) {
			$text .= "  $id.payload = getelementptr %control, ptr $id, i32 1\n";
			if ($initial) {
				if (array_intersect(['shared', 'sequence', 'string'], $layout->fields)) throw new \RuntimeException('runtime_2 requires memberwise transfer');
				$text .= "  $id.value = load $type, ptr %$initial->name\n  store $type $id.value, ptr $id.payload\n";
			} else {
				$text .= "  store $type zeroinitializer, ptr $id.payload\n";
				foreach ($layout->fields as $field => $kind) {
					if ($kind !== 'sequence' && $kind !== 'string') continue;
					$i = $layout->indices[$field];
					$ops = $this->buffer_ops($layout->buffer_slot($field) ?? $this->text_key());
					$text .= "  $id.slot.$i = getelementptr $type, ptr $id.payload, i32 0, i32 $i\n  call void $ops.init(ptr $id.slot.$i)\n";
				}
			}
		}
		return $text;
	}

	/** Acquire first so replacement can safely alias the old owner. */
	private function write_owner(lowered_owner_write $step, string $id): string
	{
		$this->ownership();
		$slot = '%' . $step->slot->name;
		$source = '%' . ($step->source?->name ?? '');
		$text = match ($step->op) {
			owner_opcode::empty => '',
			owner_opcode::allocate => $this->acquire($step, $id),
			owner_opcode::retain => "  $id = load ptr, ptr $source\n  call void @retain(ptr $id)\n",
			owner_opcode::take => "  $id = load ptr, ptr $source\n  store ptr null, ptr $source\n",
			default => throw new \RuntimeException('runtime_2 missing weak ownership'),
		};
		$value = $step->op === owner_opcode::empty ? 'null' : $id;
		if (!$step->initialize) $text .= "  $id.old = load ptr, ptr $slot\n";
		$text .= "  store ptr $value, ptr $slot\n";
		if (!$step->initialize) $text .= "  call void @release(ptr $id.old)\n";
		return $text;
	}

	/** Execute exactly the cleanup range selected for this edge. */
	private function drops(bool $otherwise = false): string
	{
		$text = '';
		foreach ($this->edge?->actions($otherwise) ?? [] as $action) {
			$id = '%drop.' . $this->next++;
			if ($action->present) throw new \RuntimeException('runtime_2 missing guarded cleanup');
			if ($action->destructor instanceof lowered_descriptor_drop) {
				$text .= $this->retire($action->destructor->descriptor, $action->name, $id);
			} elseif ($action->destructor === builtin_drop::text || $action->destructor === inline_member_reset::text) {
				$ops = $this->text_ops();
				$text .= "  call void $ops.drop(ptr %$action->name)\n";
			} elseif ($action->destructor === builtin_drop::sequence || $action->destructor === inline_member_reset::buffer) {
				if (isset($this->function->forwarded_storage[$action->name])) {
					$text .= $this->local_buffer($action->receiver, 'drop');
					continue;
				}
				$ops = $this->buffer_ops($action->receiver->buffer);
				$text .= "  call void $ops.drop(ptr %$action->name)\n";
			} elseif ($action->destructor === builtin_drop::shared) {
				$this->ownership();
				$text .= "  $id = load ptr, ptr %$action->name\n  call void @release(ptr $id)\n";
			} elseif ($action->destructor === builtin_drop::pending) {
				$text .= "  $id = load i64, ptr %$action->name\n" . $this->discard($id);
			} else {
				throw new \RuntimeException("runtime_2 missing cleanup {$action->type_name()}");
			}
		}
		return $text;
	}

	private function deliver_owner(string $slot): string
	{
		$this->ownership();
		$id = '%return.' . $this->next++;
		return "  $id = load ptr, ptr $slot\n  call void @retain(ptr $id)\n"
			. $this->drops() . "  store ptr $id, ptr %out\n" . $this->delivery->send('0');
	}
}
