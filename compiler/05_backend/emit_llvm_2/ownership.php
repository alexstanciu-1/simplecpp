<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Thread-confined owners and observers share one coallocated control. */
trait Llvm2_Ownership
{
	private scalar_function $function;
	private ?lowered_cleanup_edge $edge = null;

	/** The target currently qualifies word fields, strong slots and dense byte owners. */
	private function record_type(lowered_layout $layout): string
	{
		$name = "%$layout->name";
		if (!isset($this->globals[$name])) {
			$fields = $layout->union_words ? ['i64', "[$layout->union_words x i64]"] : [];
			if (!$layout->union_words) foreach ($layout->fields as $field => $kind) {
				if ($layout->indices[$field] !== count($fields)) throw new \RuntimeException("runtime_2 unsupported field layout $name");
				$fields[] = $this->member_type($layout, $field);
			}
			// A record with no physical fields still has a distinct array address.
			if ($fields === []) $fields[] = 'i8';
			$this->globals[$name] = "$name = type { " . implode(', ', $fields) . " }\n";
		}
		return $name;
	}

	/** Size queries and field access must agree on the exact in-memory width. */
	private function member_type(lowered_layout $layout, string $field): string
	{
		$kind = $layout->fields[$field];
		if (isset($layout->root_exception_fields[$field]) || ($layout->checked_result_service !== null && $field === 'error')) return 'ptr';
		if (isset(type_registry::NULLABLE_STORAGE[$kind])) return $this->nullable_type($kind);
		if (isset(type_registry::BOXED_STORAGE[$kind])) return $this->inline_box_type($kind);
		return self::fixed_bytes($kind) ?? self::narrow($kind) ?? match ($kind) {
			'i64', 'u64', 'f64' => 'i64',
			'shared', 'weak', 'unique', 'method', 'element', 'descriptor' => 'ptr',
			'sequence' => $layout->sparse_field($field) ? self::SPARSE : $this->buffer_type($layout->buffer_slot($field)),
			'string' => $this->buffer_type($this->text_key()),
			'text_builder' => $this->buffer_type($this->builder_key()),
			'string_parts_builder' => $this->parts_builder_type(),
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

	/** Declare the shared ownership operations and their target-specific physical support. */
	private function ownership(): void
	{
		if (isset($this->globals['control'])) return;
		Llvm2_Target::owner_control();
		$release = $this->external('release');
		$exit = $this->external('terminate');
		$this->globals['control'] = <<<IR
%control = type { i32, i32, i32, ptr }
%owner_descriptor = type {ptr,ptr,ptr}
define internal ptr @owner.finish(ptr %owner) {
  %slot = getelementptr %control, ptr %owner, i32 0, i32 3
  %descriptor = load ptr, ptr %slot
  %finish = load ptr, ptr %descriptor
  ret ptr %finish
}
define internal void @owner.count.retain(ptr %slot) {
  %count = load i32, ptr %slot
  %full = icmp eq i32 %count, -1
  %dead = icmp eq i32 %count, 0
  %invalid = or i1 %full, %dead
  br i1 %invalid, label %fatal, label %increment
increment:
  %next = add nuw i32 %count, 1
  store i32 %next, ptr %slot
  ret void
fatal:
  call $exit(i32 1)
  unreachable
}
define internal i1 @owner.count.release(ptr %slot) {
  %count = load i32, ptr %slot
  %dead = icmp eq i32 %count, 0
  br i1 %dead, label %fatal, label %decrement
decrement:
  %next = sub nuw i32 %count, 1
  store i32 %next, ptr %slot
  %last = icmp eq i32 %next, 0
  ret i1 %last
fatal:
  call $exit(i32 1)
  unreachable
}
define internal void @retain(ptr %owner) {
  %empty = icmp eq ptr %owner, null
  br i1 %empty, label %done, label %hold
hold:
  call void @owner.count.retain(ptr %owner)
  br label %done
done:
  ret void
}
define internal void @release.weak(ptr %owner) {
  %empty = icmp eq ptr %owner, null
  br i1 %empty, label %done, label %drop
drop:
  %slot = getelementptr %control, ptr %owner, i32 0, i32 1
  %last = call i1 @owner.count.release(ptr %slot)
  br i1 %last, label %dispose, label %done
dispose:
  %strong = load i32, ptr %owner
  %expired = icmp eq i32 %strong, 0
  br i1 %expired, label %free, label %fatal
free:
  call $release(ptr %owner)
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
  %last = call i1 @owner.count.release(ptr %owner)
  br i1 %last, label %destroy, label %done
destroy:
  %finish = call ptr @owner.finish(ptr %owner)
  %flag = getelementptr %control, ptr %owner, i32 0, i32 2
  %armed = load i32, ptr %flag
  %complete = icmp ne i32 %armed, 0
  %payload = getelementptr %control, ptr %owner, i32 1
  call void %finish(ptr %payload, i1 %complete)
  call void @release.weak(ptr %owner)
  br label %done
done:
  ret void
}

IR;
	}

	/** Retain the control through a weak slot. Lock never exposes an unfinished payload. */
	private function weak_ownership(): void
	{
		$this->ownership();
		$this->globals['weak_ownership'] ??= <<<'IR'
define internal void @retain.weak(ptr %owner) {
  %empty = icmp eq ptr %owner, null
  br i1 %empty, label %done, label %hold
hold:
  %slot = getelementptr %control, ptr %owner, i32 0, i32 1
  call void @owner.count.retain(ptr %slot)
  br label %done
done:
  ret void
}
define internal i1 @observe.weak(ptr %owner) {
  %empty = icmp eq ptr %owner, null
  br i1 %empty, label %expired, label %inspect
inspect:
  %count = load i32, ptr %owner
  %live = icmp ne i32 %count, 0
  %flag = getelementptr %control, ptr %owner, i32 0, i32 2
  %state = load i32, ptr %flag
  %complete = icmp ne i32 %state, 0
  %eligible = and i1 %live, %complete
  ret i1 %eligible
expired:
  ret i1 false
}
define internal ptr @lock.weak(ptr %owner) {
  %eligible = call i1 @observe.weak(ptr %owner)
  br i1 %eligible, label %hold, label %expired
hold:
  call void @owner.count.retain(ptr %owner)
  ret ptr %owner
expired:
  ret ptr null
}

IR;
	}

	/** The allocating unit owns the immutable lifetime, ancestry and method bindings. */
	private function owner_descriptor(?string $allocation, string $finish): string
	{
		$name = $finish . '.descriptor.' . ($allocation ?? 'none');
		if (isset($this->globals[$name])) return $name;
		$members = 'null';
		$methods = 'null';
		if ($allocation !== null && ($types = $this->function->type_sets[$allocation] ?? []) !== []) {
			$members = "@owner.members.$allocation";
			$entries = [];
			foreach ($types as $type) $entries[] = 'ptr ' . $this->owner_key('type', $type);
			$entries[] = 'ptr null';
			$this->globals[$members] = "$members = private constant [" . count($entries) . ' x ptr] [' . implode(', ', $entries) . "]\n";
		}
		if ($allocation !== null && ($targets = $this->function->implementations[$allocation] ?? []) !== []) {
			$methods = "@owner.methods.$allocation";
			$entries = [];
			foreach ($targets as $id => $target) {
				$key = $this->owner_key('slot', $id);
				$this->imports[$this->identity($target)] = $target;
				$entries[] = "{ptr,ptr} {ptr $key, ptr " . $this->function_address($target) . '}';
			}
			$entries[] = '{ptr,ptr} zeroinitializer';
			$this->globals[$methods] = "$methods = private constant [" . count($entries) . ' x {ptr,ptr}] [' . implode(', ', $entries) . "]\n";
		}
		$this->globals[$name] = "$name = private constant %owner_descriptor {ptr $finish, ptr $members, ptr $methods}\n";
		return $name;
	}

	/** Keep a single address for each identity on targets requiring explicit COMDAT groups. */
	private function identity_comdat(string $symbol): string
	{
		if (!(Llvm2_Target::facts()['odr_comdat'] ?? false)) return '';
		$group = '$' . substr($symbol, 1);
		$this->globals[$group] = "$group = comdat any\n";
		return ' comdat';
	}

	/** Link equivalent prepared identities across units while retaining distinct addresses. */
	private function owner_key(string $role, string $id): string
	{
		$name = '@owner.' . $role . '.' . $id;
		$group = $this->identity_comdat($name) === '' ? '' : ', comdat';
		$this->globals[$name] = "$name = linkonce_odr hidden constant i8 0$group\n";
		return $name;
	}

	/** Resolve a prepared interface slot on the host owner and extract its addressable value. */
	private function interface_lookup(lowered_interface_lookup $step, string $id): string
	{
		$this->ownership();
		$this->globals['owner.lookup'] ??= <<<'IR'
define internal ptr @owner.lookup(ptr %owner, ptr %key) {
entry:
  %where = getelementptr %control, ptr %owner, i32 0, i32 3
  %descriptor = load ptr, ptr %where
  %field = getelementptr %owner_descriptor, ptr %descriptor, i32 0, i32 2
  %table = load ptr, ptr %field
  %empty = icmp eq ptr %table, null
  br i1 %empty, label %miss, label %scan
scan:
  %row = phi ptr [%table, %entry], [%next, %advance]
  %id = load ptr, ptr %row
  %end = icmp eq ptr %id, null
  br i1 %end, label %miss, label %compare
compare:
  %match = icmp eq ptr %id, %key
  br i1 %match, label %found, label %advance
advance:
  %next = getelementptr {ptr,ptr}, ptr %row, i64 1
  br label %scan
found:
  %value = getelementptr {ptr,ptr}, ptr %row, i32 0, i32 1
  ret ptr %value
miss:
  ret ptr null
}

IR;
		$key = $this->owner_key('slot', $step->contract->name);
		$owner = self::operand($step->owner);
		return "  $id.owner = load ptr, ptr $owner\n  $id.target = call ptr @owner.lookup(ptr $id.owner, ptr $key)\n"
			. "  $id.ok = icmp ne ptr $id.target, null\n" . $this->guard("$id.ok", 'invalid_object_cast')
			. "  %{$step->result->name} = getelementptr i8, ptr $id.target, i64 0\n";
	}

	/** Extract the control address losslessly on the qualified 64-bit target. */
	private function weak_identity_word(lowered_weak_control_word $step, string $id): string
	{
		if ($step->slot->type !== 'weak') throw new \LogicException('Expected a weak control slot');
		$slot = self::operand($step->slot);
		return "  $id.control = load ptr, ptr $slot\n  $id.word = ptrtoint ptr $id.control to i64\n"
			. "  store i64 $id.word, ptr %{$step->result->name}\n";
	}

	/** Publish the existing descriptor-table lookup for all nominal owner tests. */
	private function owner_membership(): void
	{
		$this->ownership();
		$this->globals['owner.includes'] ??= <<<'IR'
define internal i1 @owner.includes(ptr %owner, ptr %key) {
entry:
  %absent = icmp eq ptr %owner, null
  br i1 %absent, label %miss, label %read
read:
  %where = getelementptr %control, ptr %owner, i32 0, i32 3
  %descriptor = load ptr, ptr %where
  %field = getelementptr %owner_descriptor, ptr %descriptor, i32 0, i32 1
  %table = load ptr, ptr %field
  %empty = icmp eq ptr %table, null
  br i1 %empty, label %miss, label %scan
scan:
  %row = phi ptr [%table, %read], [%next, %advance]
  %id = load ptr, ptr %row
  %end = icmp eq ptr %id, null
  br i1 %end, label %miss, label %compare
compare:
  %match = icmp eq ptr %id, %key
  br i1 %match, label %found, label %advance
advance:
  %next = getelementptr ptr, ptr %row, i64 1
  br label %scan
found:
  ret i1 true
miss:
  ret i1 false
}

IR;
	}

	/** Enforce the prepared owner access rule before exposing the selected payload address. */
	private function typed_owner_access(lowered_object_access $step, string $id): string
	{
		$this->owner_membership();
		$key = $this->owner_key('type', $step->target);
		$owner = self::operand($step->owner);
		$text = "  $id.owner = load ptr, ptr $owner\n  $id.match = call i1 @owner.includes(ptr $id.owner, ptr $key)\n";
		if ($step->test_result === null) return $text . $this->guard("$id.match", 'invalid_object_cast');
		return $text . "  $id.word = zext i1 $id.match to i64\n  store i64 $id.word, ptr %{$step->test_result->name}\n";
	}

	/** Both inline guards and the last strong release invoke the same nonthrowing body. */
	private function authored_drop(lowered_destructor $drop): string
	{
		$name = "@destroy.$drop->record";
		if (isset($this->globals[$name])) return $name;
		$text = "define internal void $name(ptr %self) {\n";
		if ($drop->callable) {
			$s = $drop->callable;
			$this->imports[$s->name] = $s;
			$exit = $this->external('terminate');
			$text .= '  %status = call ' . $this->signature($s, ['self']) . "\n"
				. Llvm2_Return::layout($s)->check('%status')
				. "  br i1 %status.failed, label %fatal, label %done\nfatal:\n  call $exit(i32 1)\n  unreachable\n";
		} else {
			foreach ($drop->outputs ?? [] as $i => $output) {
				if (is_string($output)) {
					$text .= $this->output_bytes($this->literal($output), (string)strlen($output), "%echo.$i", true);
					continue;
				}
				$type = $this->record_type($drop->receiver_layouts[$drop->record]);
				$text .= "  %addr.$i = getelementptr $type, ptr %self, i32 0, i32 $output->index\n"
					. "  %word.$i = load i64, ptr %addr.$i\n" . $this->print_word("%word.$i", cleanup: true);
			}
			$text .= "  br label %done\n";
		}
		$this->globals[$name] = $text . "done:\n  ret void\n}\n";
		return $name;
	}

	/** Run the armed destructor before releasing member references in reverse order. */
	private function final_release(?lowered_layout $layout, ?lowered_destructor $drop): string
	{
		$name = '@finish.' . ($layout?->name ?? $drop?->record ?? 'empty');
		if (isset($this->globals[$name])) return $name;
		$type = $layout ? $this->record_type($layout) : '';
		$text = "define internal void $name(ptr %self, i1 %armed) {\n"
			. "  br i1 %armed, label %authored, label %fields\nauthored:\n";
		if ($drop) $text .= '  call void ' . $this->authored_drop($drop) . "(ptr %self)\n";
		$text .= "  br label %fields\nfields:\n";
		// Inactive backing fields still own their physical resources. Only
		// a published payload is entitled to the authored destructor.
		if ($layout?->reserved_owner !== null) {
			$ops = $this->nullable_ops($layout->name);
			$this->globals[$name] = $text . "  call void $ops.drop(ptr %self)\n  ret void\n}\n";
			return $name;
		}
		if ($layout?->optional_payload !== null && ($member = $this->function->destructors[$layout->fields['payload']] ?? null)) {
			$text .= "  %present = getelementptr $type, ptr %self, i32 0, i32 {$layout->indices['present']}\n"
				. "  %status = load i64, ptr %present\n  %live = icmp ne i64 %status, 0\n"
				. "  br i1 %live, label %retire, label %members\nretire:\n  store i64 0, ptr %present\n"
				. "  %payload = getelementptr $type, ptr %self, i32 0, i32 {$layout->indices['payload']}\n"
				. '  call void ' . $this->authored_drop($member) . "(ptr %payload)\n  br label %members\nmembers:\n";
		}
		foreach ($layout?->release_fields($this->records) ?? [] as $field => $kind) {
			$i = $layout->indices[$field];
			$text .= "  %slot.$i = getelementptr $type, ptr %self, i32 0, i32 $i\n";
			if (isset($layout->element_captures[$field])) {
				$descriptor = $layout->indices[$layout->element_captures[$field]];
				$text .= $this->retire_capture($type, $i, $descriptor);
			} elseif ($layout->sparse_field($field)) {
				$this->sparse_storage();
				$ctx = $this->sparse_context($layout->buffer_slot($field));
				$text .= "  call void @sparse.drop({$ctx}ptr %slot.$i)\n";
			} elseif ($kind === 'sequence' || $kind === 'string') {
				$ops = $this->buffer_ops($layout->buffer_slot($field) ?? $this->text_key());
				$text .= "  call void $ops.drop(ptr %slot.$i)\n";
			} elseif (isset(type_registry::NULLABLE_STORAGE[$kind])) {
				$ops = $this->nullable_ops($kind);
				$text .= "  call void $ops.drop(ptr %slot.$i)\n";
			} elseif (isset(type_registry::BOXED_STORAGE[$kind])) {
				$this->private_boxed_tables();
				$text .= "  call void @boxed.reset(ptr %slot.$i)\n";
			} elseif ($kind === 'shared' || isset($layout->root_exception_fields[$field])) {
				$text .= $this->reset_owner("%slot.$i", "%child.$i");
			} elseif ($kind === 'weak') {
				$text .= $this->reset_owner("%slot.$i", "%child.$i", weak: true);
			} elseif (isset($this->records[$kind])) {
				$flag = $layout->owned_subobjects[$field] ?? null;
				$member = $this->function->destructors[$kind] ?? null;
				$armed = 'false';
				if ($member && $flag !== null) {
					$index = $layout->indices[$flag];
					$text .= "  %flag.$i = getelementptr $type, ptr %self, i32 0, i32 $index\n"
						. "  %rank.$i = load i64, ptr %flag.$i\n  %live.$i = icmp ne i64 %rank.$i, 0\n";
					$armed = "%live.$i";
				}
				$child = $this->final_release($this->records[$kind], $member);
				$text .= "  call void $child(ptr %slot.$i, i1 $armed)\n";
			} else throw new \RuntimeException("runtime_2 unsupported member release $kind");
		}
		$this->globals[$name] = $text . "  ret void\n}\n";
		return $name;
	}

	/** All leaves must be safe to retire even when an earlier initializer fails. */
	private function empty_members(lowered_layout $layout, string $address): string
	{
		if ($layout->reserved_owner !== null) return '  call void ' . $this->nullable_ops($layout->name) . ".init(ptr $address)\n";
		$type = $this->record_type($layout);
		$text = '';
		foreach ($layout->fields as $field => $kind) {
			$i = $layout->indices[$field];
			$slot = "$address.$i";
			if ($layout->sparse_field($field)) {
				$init = "  store " . self::SPARSE . " zeroinitializer, ptr $slot\n";
			} elseif ($kind === 'sequence' || $kind === 'string') {
				$ops = $this->buffer_ops($layout->buffer_slot($field) ?? $this->text_key());
				$init = "  call void $ops.init(ptr $slot)\n";
			} elseif (isset(type_registry::NULLABLE_STORAGE[$kind])) {
				$ops = $this->nullable_ops($kind);
				$init = "  call void $ops.init(ptr $slot)\n";
			} elseif (isset($this->records[$kind])) {
				$init = $this->empty_members($this->records[$kind], $slot);
			} else continue;
			if ($init !== '') $text .= "  $slot = getelementptr $type, ptr $address, i32 0, i32 $i\n" . $init;
		}
		return $text;
	}

	/** A null descriptor marks a capture whose acquisition never completed. */
	private function retire_capture(string $type, int $index, int $descriptor): string
	{
		$id = "capture.$index";
		return "  %$id.slot = getelementptr $type, ptr %self, i32 0, i32 $descriptor\n"
			. "  %$id = load ptr, ptr %$id.slot\n  %$id.live = icmp ne ptr %$id, null\n"
			. "  br i1 %$id.live, label %$id.drop, label %$id.done\n$id.drop:\n"
			. "  store ptr null, ptr %$id.slot\n  %$id.value = load ptr, ptr %slot.$index\n"
			. self::callback($id, "%$id", physical_operation::retire)
			. "  call void %$id.fn(ptr %$id, ptr %$id.value, i64 1)\n  br label %$id.done\n$id.done:\n";
	}

	/** Append the owned snapshots to the same allocation as the control and environment.
	 * Descriptor alignments are powers of two no greater than the control alignment.
	 * @return array{string,string,string} Size calculation, allocation extent and tail bindings.
	 */
	private function capture_storage(lowered_owner_write $step, string $id, string $type): array
	{
		$this->descriptor_types();
		$layout = $step->default_layout;
		$size = "$id.size";
		$before = $after = '';
		foreach ($layout->element_captures as $field => $slot) {
			$descriptor = $step->capture_descriptors[$field];
			$i = $layout->indices[$field];
			$part = "$id.capture.$i";
			$before .= "  $part.width = load i64, ptr %$descriptor\n"
				. "  $part.slot = getelementptr %physical, ptr %$descriptor, i32 0, i32 1\n"
				. "  $part.align = load i64, ptr $part.slot\n  $part.mask = sub i64 0, $part.align\n"
				. "  $part.padding = sub i64 $part.align, 1\n  $part.end = add i64 $size, $part.padding\n"
				. "  $part.offset = and i64 $part.end, $part.mask\n  $part.size = add i64 $part.offset, $part.width\n"
				. "  $part.valid = icmp sgt i64 $part.size, $size\n" . $this->guard("$part.valid", 'allocation_failed');
			$size = "$part.size";
			$after .= "  $part = getelementptr i8, ptr $id, i64 $part.offset\n"
				. "  $part.field = getelementptr $type, ptr $id.payload, i32 0, i32 $i\n"
				. "  store ptr $part, ptr $part.field\n";
		}
		return [$before, $size, $after];
	}

	/** Allocate inactive storage and publish only after allocation succeeds. */
	private function acquire(lowered_owner_write $step, string $id): string
	{
		$initial = $step->initial_value;
		$layout = $step->default_layout ?? ($initial ? $this->function->layouts[$initial->type] : null);
		$drop = $step->drop ?? ($layout ? ($this->function->destructors[$layout->name] ?? null) : null);
		$type = $layout ? $this->record_type($layout) : '{}';
		$allocate = $this->external('allocate');
		$tail = '';
		if ($layout?->element_captures || $step->capture_descriptors) {
			if ($initial || $step->slot->type !== 'shared' || array_keys($layout?->element_captures ?? []) !== array_keys($step->capture_descriptors)) {
				throw new \LogicException('Expected one descriptor per owned capture in a fresh shared environment');
			}
		}
		if ($step->slot->exact_owner?->direct) {
			if ($layout !== $step->slot->exact_owner->layout) throw new \LogicException('Mismatched private unique payload');
			// Preserve a distinct allocation even for an empty record.
			$text = "  $id.end = getelementptr $type, ptr null, i32 1\n"
				. "  $id.size = ptrtoint ptr $id.end to i64\n  $id.empty = icmp eq i64 $id.size, 0\n"
				. "  $id.bytes = select i1 $id.empty, i64 1, i64 $id.size\n  $id = call $allocate(i64 $id.bytes)\n"
				. "  $id.ok = icmp ne ptr $id, null\n" . $this->guard("$id.ok", 'allocation_failed');
			$payload = $id;
		} else {
			$finish = $this->final_release($layout, $drop);
			$descriptor = $this->owner_descriptor($step->allocated_type, $finish);
			$complete = $step->constructing || ($drop && ($drop->after_constructor || $step->default_layout !== null)) ? 0 : 1;
			$extent = "$id.size";
			$measure = '';
			if ($step->capture_descriptors) [$measure, $extent, $tail] = $this->capture_storage($step, $id, $type);
			$text = "  $id.end = getelementptr { %control, $type }, ptr null, i32 1\n"
				. "  $id.size = ptrtoint ptr $id.end to i64\n" . $measure . "  $id = call $allocate(i64 $extent)\n"
				. "  $id.ok = icmp ne ptr $id, null\n" . $this->guard("$id.ok", 'allocation_failed')
				. "  store %control { i32 1, i32 1, i32 $complete, ptr $descriptor }, ptr $id\n";
			$payload = "$id.payload";
			if ($layout) $text .= "  $payload = getelementptr %control, ptr $id, i32 1\n";
		}
		if ($layout) {
			if ($initial) {
				if (array_intersect(['shared', 'weak', 'sequence', 'string', ...array_keys(type_registry::NULLABLE_STORAGE)], $layout->fields)) throw new \RuntimeException('runtime_2 requires memberwise transfer');
				$text .= "  $id.value = load $type, ptr %$initial->name\n  store $type $id.value, ptr $payload\n";
			} else {
				$text .= "  store $type zeroinitializer, ptr $payload\n";
				$text .= $this->empty_members($layout, $payload) . $tail;
			}
		}
		return $text;
	}

	/** The closed proof supplies completed or field-only disposal for this payload pointer. */
	private function unique_disposal(exact_owner $plan): string
	{
		$layout = $plan->layout;
		$phase = $plan->rollback ? 'rollback' : 'complete';
		$name = "@dispose.unique.$layout->name.$phase";
		if (isset($this->globals[$name])) return $name;
		$drop = $this->function->destructors[$layout->name] ?? null;
		$finish = $this->final_release($layout, $drop);
		$armed = $plan->rollback ? 'false' : 'true';
		$release = $this->external('release');
		$this->globals[$name] = <<<IR
define internal void $name(ptr %payload) {
  %empty = icmp eq ptr %payload, null
  br i1 %empty, label %done, label %dispose
dispose:
  call void $finish(ptr %payload, i1 $armed)
  call $release(ptr %payload)
  br label %done
done:
  ret void
}

IR;
		return $name;
	}

	/** Acquire first so replacement can safely alias the old owner. */
	private function write_owner(lowered_owner_write $step, string $id): string
	{
		$private = $step->slot->exact_owner?->direct ?? false;
		$weak = $step->slot->type === 'weak';
		if ($weak || $step->op === owner_opcode::lock) $this->weak_ownership();
		elseif (!$private) $this->ownership();
		$slot = '%' . $step->slot->name;
		$source = '%' . ($step->source?->name ?? '');
		$retain = $weak ? '@retain.weak' : '@retain';
		$release = $weak ? '@release.weak' : '@release';
		$text = match ($step->op) {
			owner_opcode::empty => '',
			owner_opcode::allocate => $this->acquire($step, $id),
			owner_opcode::retain, owner_opcode::observe => "  $id = load ptr, ptr $source\n  call void $retain(ptr $id)\n",
			owner_opcode::take => "  $id = load ptr, ptr $source\n  store ptr null, ptr $source\n",
			owner_opcode::lock => "  $id.weak = load ptr, ptr $source\n  $id = call ptr @lock.weak(ptr $id.weak)\n",
		};
		$value = $step->op === owner_opcode::empty ? 'null' : $id;
		if (!$step->initialize) $text .= "  $id.old = load ptr, ptr $slot\n";
		$text .= "  store ptr $value, ptr $slot\n";
		if (!$step->initialize) {
			$drop = $private ? $this->unique_disposal($step->slot->exact_owner) : $release;
			$text .= "  call void $drop(ptr $id.old)\n";
		}
		return $text;
	}

	/** Empty a slot before invoking the last release so parent guards can safely revisit it. */
	private function reset_owner(string $address, string $id, bool $weak = false): string
	{
		$this->ownership();
		$release = $weak ? '@release.weak' : '@release';
		return "  $id = load ptr, ptr $address\n  store ptr null, ptr $address\n  call void $release(ptr $id)\n";
	}

	/** A completed subobject may own a reverse-order member list in the enclosing plan. */
	private function inline_drop(lowered_cleanup_local $action, string $id): string
	{
		$drop = $action->destructor;
		$receiver = $drop->needs_receiver() ? "%$action->name" : 'null';
		$text = '  call void ' . $this->authored_drop($drop) . "(ptr $receiver)\n";
		if ($action->finish_members) {
			$outer = $this->function->layouts[$action->receiver->aggregate->type];
			$layout = $this->function->layouts[$action->receiver->type];
			$type = $this->record_type($layout);
			foreach ($outer->completed_members[$layout->name] as $field => $kind) {
				$i = $layout->indices[$field];
				$text .= "  $id.$i = getelementptr $type, ptr $receiver, i32 0, i32 $i\n";
				$text .= match ($kind) {
					'shared' => $this->reset_owner("$id.$i", "$id.child.$i"),
					'weak' => $this->reset_owner("$id.$i", "$id.child.$i", weak: true),
					'nullable_string' => '  call void ' . $this->nullable_ops($kind) . ".drop(ptr $id.$i)\n",
					'string' => '  call void ' . $this->text_ops() . ".drop(ptr $id.$i)\n",
					default => throw new \RuntimeException("runtime_2 unsupported completed member $kind"),
				};
			}
		}
		if (!$action->present) return $text;
		$flag = self::operand($action->present);
		$label = substr($id, 1);
		return "  $id.flag = load i64, ptr $flag\n  $id.live = icmp ne i64 $id.flag, 0\n"
			. "  br i1 $id.live, label %$label.run, label %$label.done\n$label.run:\n"
			. ($action->clear_presence ? "  store i64 0, ptr $flag\n" : '')
			. $text . "  br label %$label.done\n$label.done:\n";
	}

	/** Execute exactly the cleanup range selected for this edge. */
	private function drops(bool $otherwise = false): string
	{
		return $this->cleanup_actions($this->edge?->actions($otherwise) ?? []);
	}

	/** Inactive members of a replaced alternative use the same resets as scope cleanup.
	 * @param iterable<lowered_cleanup_local> $actions
	 */
	private function cleanup_actions(iterable $actions): string
	{
		$text = '';
		foreach ($actions as $action) {
			$id = '%drop.' . $this->next++;
			if ($action->destructor instanceof lowered_destructor) {
				$text .= $this->inline_drop($action, $id);
				continue;
			}
			if ($action->present) throw new \RuntimeException('runtime_2 missing guarded cleanup');
			if ($action->receiver->sparse) {
				$this->sparse_storage();
				$ctx = $this->sparse_context($action->receiver->buffer);
				$text .= "  call void @sparse.drop({$ctx}ptr %$action->name)\n";
			} elseif ($action->destructor instanceof lowered_cursor_contract) {
				$text .= $this->close_cursor($action->destructor, $action->name);
			} elseif ($action->destructor instanceof lowered_descriptor_drop) {
				$text .= $this->release_element_scratch($action, $action->destructor->provider, $id);
				if (isset($this->function->staged_storage[$action->name])) {
					$stage = $this->scratch_storage();
					$text .= "  call void $stage.release(ptr %$action->name, i1 %$action->name.stack)\n";
				}
			} elseif (in_array($action->receiver->type, ['text_builder', 'string_parts_builder'], true)) {
				$ops = $this->builder_ops($action->receiver->type);
				$text .= "  call void $ops.drop(ptr %$action->name)\n";
			} elseif ($action->destructor === builtin_drop::nullable_owner) {
				$descriptor = $this->function->forwarded_storage[$action->name] ?? null;
				$ops = $this->nullable_ops($action->receiver->type, $descriptor !== null);
				$context = $descriptor === null ? '' : ", ptr %$descriptor";
				$text .= "  call void $ops.drop(ptr %$action->name$context)\n";
			} elseif ($action->destructor instanceof builtin_drop && isset(type_registry::BOXED_STORAGE[$action->destructor->value])) {
				$this->inline_box_type($action->destructor->value);
				if (inline_box_type_definition::has_private_tables()) {
					$this->private_boxed_tables();
					$text .= "  call void @boxed.reset(ptr %$action->name)\n";
				}
			} elseif ($action->destructor instanceof builtin_drop && isset(type_registry::NULLABLE_STORAGE[$action->destructor->value])) {
				$ops = $this->nullable_ops($action->destructor->value);
				$text .= "  call void $ops.drop(ptr %$action->name)\n";
			} elseif ($action->destructor === builtin_drop::text || $action->destructor === inline_member_reset::text) {
				$ops = $this->text_ops();
				$text .= "  call void $ops.drop(ptr %$action->name)\n";
			} elseif ($action->destructor === builtin_drop::sequence || $action->destructor === inline_member_reset::buffer) {
				if (isset($this->function->forwarded_storage[$action->name])) {
					$text .= $this->local_buffer($action->receiver, 'drop');
					continue;
				}
				$ops = $this->buffer_ops($action->receiver->buffer);
				$dispose = $action->unpublished_buffer ? $this->discard_buffer($action->receiver->buffer, $ops) : "$ops.drop";
				$text .= "  call void $dispose(ptr %$action->name)\n";
			} elseif ($action->destructor === inline_member_reset::shared) {
				$text .= $this->reset_owner("%$action->name", $id);
			} elseif ($action->destructor === inline_member_reset::weak || $action->destructor === builtin_drop::weak) {
				$text .= $this->reset_owner("%$action->name", $id, weak: true);
			} elseif ($action->destructor === builtin_drop::unique && $action->receiver->exact_owner?->direct) {
				$drop = $this->unique_disposal($action->receiver->exact_owner);
				$text .= "  $id = load ptr, ptr %$action->name\n  store ptr null, ptr %$action->name\n  call void $drop(ptr $id)\n";
			} elseif ($action->destructor === builtin_drop::unique) {
				$text .= $this->reset_owner("%$action->name", $id);
			} elseif ($action->destructor instanceof builtin_drop && lowered_word_result::tryFrom($action->destructor->value) !== null) {
				$text .= $this->drop_word_result("%$action->name", $id);
			} elseif ($action->destructor instanceof builtin_drop && isset(lowered_layout::INDIRECT_PAYLOADS[$action->destructor->value])) {
				$ops = $this->indirect_result_ops($action->destructor->value);
				$text .= "  call void $ops.drop(ptr %$action->name)\n";
			} elseif ($action->destructor === builtin_drop::shared || $action->destructor === builtin_drop::exception) {
				$this->ownership();
				$text .= "  $id = load ptr, ptr %$action->name\n  call void @release(ptr $id)\n";
			} elseif ($action->destructor === builtin_drop::file_invocation) {
				$text .= "  $id = load ptr, ptr %$action->name\n  store ptr $id, ptr @r2.files\n";
			} elseif ($action->destructor === builtin_drop::file_attempt) {
				// Only the running state rolls back. Preserve a completed attempt.
				$text .= "  $id = load ptr, ptr %$action->name\n  $id.state = load i8, ptr $id\n"
					. "  $id.final = and i8 $id.state, 2\n  store i8 $id.final, ptr $id\n";
			} elseif ($action->destructor === builtin_drop::job_batch) {
				$text .= $this->each_batch_drop($action->name);
			} elseif ($action->destructor === builtin_drop::pending) {
				$text .= "  $id = load i64, ptr %$action->name\n" . $this->discard($id);
			} else {
				throw new \RuntimeException("runtime_2 missing cleanup {$action->type_name()}");
			}
		}
		return $text;
	}

	/** Keep the returned owner live across cleanup by transferring a unique slot or retaining a shared or weak slot. */
	private function deliver_owner(string $slot): string
	{
		$weak = $this->function->signature->output === 'weak';
		if ($weak) $this->weak_ownership();
		else $this->ownership();
		$retain = $weak ? '@retain.weak' : '@retain';
		$id = '%return.' . $this->next++;
		$transfer = $this->function->signature->output === 'unique'
			? "  store ptr null, ptr $slot\n" : "  call void $retain(ptr $id)\n";
		return "  $id = load ptr, ptr $slot\n" . $transfer
			. $this->drops() . "  store ptr $id, ptr %out\n" . $this->delivery->send('0');
	}
}
