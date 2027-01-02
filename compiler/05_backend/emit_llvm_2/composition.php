<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Physical constants belong to the using unit. The value carries no type information.
 * Stage 3 M04 use resolved geometry for ordinary and generic slots and verify LLVM padding.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::GENERICS)]
#[Responsibilities(Responsibility::LLVM_TYPES, Responsibility::ABI, Responsibility::VERIFICATION)]
#[MigrationPending('M04')]
trait Llvm2_Composition
{
	/** @var array<string,lowered_layout> */
	private array $records = [];
	/** @var array<string,lowered_slot_layout> */
	private array $dimensions = [];
	/** @var array<string,true> */
	private array $visiting = [];
	/** @var array<string,string> Constant descriptor to statically known range operation family. */
	private array $operations_by_descriptor = [];

	/** Non-owning reference to the consuming unit's settled element and owner bindings. */
	private Physical_Elements $elements;

	/** A private drop entry overrides the unit binding only inside its declaring body. */
	private function element_binding(string $slot): physical_element_binding
	{
		if ($slot === 'string_parts_builder') $this->parts_builder_layout();
		return $this->function->private_elements[$slot] ?? $this->elements->slots[$slot]
			?? throw new \LogicException("Missing physical element binding $slot");
	}

	private function descriptor_types(): void
	{
		$this->globals['descriptor'] = "%physical = type {i64,i64,ptr,ptr,ptr,i1,ptr,i64}\n%member = type {i64,ptr,i1}\n";
	}

	/** Check the services required by the leaf slot and by each enclosing dense owner. */
	private function supports_slot(string $slot): bool
	{
		while (($child = compact_buffer::dense_child($slot)) !== null) {
			if (!$this->requirements->provides('composed-elements')) return false;
			$slot = $child;
		}
		$element = $this->element_binding($slot);
		return $element->kind !== physical_element_kind::unavailable && $this->requirements->provides($element->leaf_service);
	}

	/** Match natural LLVM struct padding, including narrow fields and final array stride. */
	private function geometry(string $slot): lowered_slot_layout
	{
		if (isset($this->dimensions[$slot])) return $this->dimensions[$slot];
		$r = $slot === 'string_parts_builder' ? $this->parts_builder_layout() : ($this->records[$slot] ?? null);
		if (!$r) return new lowered_element_layout($slot);
		if ($r->scalar_union_slot !== null) {
			$this->record_type($r);
			return $this->dimensions[$slot] = self::verified_slot($r, $r->scalar_union_slot->geometry);
		}
		if ($r->nullable_reserved_element) {
			$this->record_type($r);
			$payload = $this->geometry($r->fields['payload']);
			return $this->dimensions[$slot] = self::verified_slot($r, $payload->geometry);
		}
		// Copying inactive bytes is safe only when no payload operation
		// needs to inspect them. Children still pass the ordinary lifetime checks.
		$guarded = $r->optional_payload !== null && !$r->nullable_inline_element
			&& !($this->records[$r->fields['payload']] ?? null)?->scalar_fields_only($this->records);
		if ($r->provider || ($r->active_cases && !$r->inert_words() && !$r->tagged_range()) || $guarded || $r->union_words
			|| $r->has_heap_only_subobjects() || $r->owned_base || isset($this->visiting[$slot])
			|| ($r->range_source !== null && !isset($this->function->destructors[$slot]))) {
			throw new \RuntimeException("Unsupported composed storage $slot");
		}
		$this->visiting[$slot] = true;
		$product = new physical_layout_builder();
		$composition = $r->physical?->composition;
		$offsets = $composition?->offsets;
		foreach ($composition?->completion ?? [] as $field => $offset) {
			$flag = $r->owned_subobjects[$field] ?? throw new \LogicException("Missing completion word $slot.$field");
			$offsets[$flag] = $offset;
		}
		if ($offsets !== null && count($offsets) !== count($r->fields)) throw new \LogicException("Physical field count mismatch: $slot");
		foreach ($r->physical_fields() as $field => [$kind, $mode]) {
			if ($mode !== lowered_layout::DIRECT_FIELD) {
				$key = $r->buffer_slot($field);
				if (!$key || !in_array($mode, [32, 64], true)) throw new \RuntimeException("Unsupported composed buffer $slot.$field");
				$member = new physical_geometry(compact_buffer::bytes($key), 8);
			} elseif ($this->supports_slot($kind)) {
				$member = $this->geometry($kind)->geometry;
			} else throw new \RuntimeException("Unsupported composed field $slot.$field ($kind)");
			$offset = $product->append($member->stride, $member->alignment);
			if ($offsets !== null && ($offsets[$field] ?? null) !== $offset) {
				throw new \LogicException("Physical field offset mismatch: $slot.$field");
			}
			$selected = $composition->children[$field]->geometry ?? null;
			if ($selected !== null && ($selected->size !== $member->size || $selected->alignment !== $member->alignment)) {
				throw new \LogicException("Physical field geometry mismatch: $slot.$field");
			}
		}
		unset($this->visiting[$slot]);
		$this->record_type($r);
		return $this->dimensions[$slot] = self::verified_slot($r, $product->geometry());
	}

	/** Use selected geometry only after checking the actual LLVM field representation. */
	private static function verified_slot(lowered_layout $record, physical_geometry $emitted): lowered_slot_layout
	{
		if ($emitted->alignment > 8) throw new \RuntimeException("Unsupported composite alignment: $record->name");
		$selected = $record->physical?->geometry;
		if ($selected !== null && ($selected->size !== $emitted->size || $selected->alignment !== $emitted->alignment)) {
			throw new \LogicException("Physical slot geometry mismatch: $record->name");
		}
		return new lowered_slot_layout($selected ?? $emitted);
	}

	/**
	 * A statically bound operation can pass its constant directly. Leaf bodies ignore context.
	 * Stage 3 M04 emit ordinary and forwarded operations from one binding.
	 */
	#[Migrated('M04')]
	#[Action('bound_call')]
	#[Consumes(Contract::PHYSICAL_OPERATION)]
	#[Produces(Contract::LLVM_IR)]
	private function bound_call(string $life, physical_operation $op): string
	{
		$stem = $this->operations_by_descriptor[$life] ?? null;
		if (!$stem) return "$life.$op->name(ptr null, ";
		if ($op === physical_operation::replace) $stem = '@compound';
		return "$stem.$op->name(ptr $life, ";
	}

	/** One immutable table per layout. Field offsets follow the emitted aggregate. */
	private function composite(physical_element_binding $binding, lowered_slot_layout $layout): string
	{
		$slot = $binding->slot;
		$name = "@physical.$slot";
		if (isset($this->globals[$name])) return $name;
		$fields = [];
		$this->descriptor_types();
		$this->compound_ops();
		if ($binding->kind === physical_element_kind::strong || $binding->kind === physical_element_kind::weak) {
			$life = $this->owner_element_ops($binding->kind === physical_element_kind::weak);
		} elseif ($binding->kind === physical_element_kind::dense_owner) {
			$life = '@compound';
			$child = $this->physical_descriptor($binding->child);
			$fields[] = "%member { i64 0, ptr $child, i1 true }";
		} else {
			$life = '@compound';
			$r = $binding->record;
			$type = $this->record_type($r);
			if (($drop = $this->function->destructors[$slot] ?? null) !== null) {
				$life = $this->authored_compound_ops($drop, $type);
			}
			$this->globals[$name] = '';
			foreach ($binding->members as $field => $provider) {
				$child = $this->physical_descriptor($provider);
				$dense = $provider->role === descriptor_role::element ? 'false' : 'true';
				$offset = "ptrtoint (ptr getelementptr ($type, ptr null, i32 0, i32 {$r->indices[$field]}) to i64)";
				$fields[] = "%member { i64 $offset, ptr $child, i1 $dense }";
			}
		}
		$this->operations_by_descriptor[$name] = $life;
		$count = count($fields);
		$table = $count ? "$name.fields" : 'null';
		if ($count) $this->globals[$table] = "$table = private constant [$count x %member] [" . implode(', ', $fields) . "]\n";
		$this->globals[$name] = "$name = private constant %physical {i64 $layout->stride, i64 $layout->alignment, ptr $life.acquire, ptr $life.retire, ptr @compound.replace, i1 false, ptr $table, i64 $count}\n";
		return $name;
	}

	/** Bind each tag to existing compound operations over only that case's prepared fields. */
	private function tagged_composite(physical_element_binding $binding, lowered_slot_layout $layout): string
	{
		$record = $binding->record;
		$name = "@physical.$record->name";
		if (isset($this->globals[$name])) return $name;
		$this->descriptor_types();
		$this->compound_ops();
		$type = $this->record_type($record);
		$tag = $record->indices['case_tag'];
		$rows = [];
		$tag_field = $this->tagged_member($type, $tag, $binding->members['case_tag']);
		foreach ($record->active_cases as $field => $tags) {
			$member = $this->tagged_member($type, $record->indices[$field], $binding->members[$field]);
			foreach ($tags as $case) $rows[$case][] = $member;
		}
		$this->tagged_case_descriptor("$name.empty", $layout, [$tag_field]);
		$dispatch = '';
		$cases = '';
		foreach ($rows as $case => $members) {
			$this->tagged_case_descriptor("$name.case.$case", $layout, [$tag_field, ...$members]);
			$dispatch .= " i64 $case, label %case.$case";
			$cases .= "case.$case:\n  ret ptr $name.case.$case\n";
		}
		$life = "@tagged.$record->name";
		$this->operations_by_descriptor[$name] = $life;
		$this->globals[$name] = "$name = private constant %physical {i64 $layout->stride, i64 $layout->alignment, ptr $life.acquire, ptr $life.retire, ptr @compound.replace, i1 false, ptr null, i64 0}\n";
		$this->globals[$life] = <<<IR
define internal ptr $life.case(ptr %row) {
  %slot = getelementptr $type, ptr %row, i32 0, i32 $tag
  %tag = load i64, ptr %slot
  switch i64 %tag, label %empty [$dispatch ]
empty:
  ret ptr $name.empty
$cases}
define internal void $life.retire(ptr %ctx, ptr %base, i64 %count) {
entry:
  br label %test
test:
  %left = phi i64 [%count, %entry], [%i, %drop]
  %done = icmp eq i64 %left, 0
  br i1 %done, label %return, label %drop
drop:
  %i = sub nuw i64 %left, 1
  %row = getelementptr [$layout->stride x i8], ptr %base, i64 %i
  %case = call ptr $life.case(ptr %row)
  call void @compound.retire(ptr %case, ptr %row, i64 1)
  br label %test
return:
  ret void
}
define internal i1 $life.acquire(ptr %ctx, ptr %dst, ptr %src, i64 %count) {
entry:
  br label %test
test:
  %i = phi i64 [0, %entry], [%next, %copy]
  %done = icmp eq i64 %i, %count
  br i1 %done, label %return, label %copy
copy:
  %from = getelementptr [$layout->stride x i8], ptr %src, i64 %i
  %to = getelementptr [$layout->stride x i8], ptr %dst, i64 %i
  %case = call ptr $life.case(ptr %from)
  %ok = call i1 @compound.acquire(ptr %case, ptr %to, ptr %from, i64 1)
  %next = add nuw i64 %i, 1
  br i1 %ok, label %test, label %rollback
rollback:
  call void $life.retire(ptr %ctx, ptr %dst, i64 %i)
  ret i1 false
return:
  ret i1 true
}

IR;
		return $name;
	}

	/** The case descriptor stores offsets in the complete enum slot. */
	private function tagged_member(string $type, int $index /** uint32 */, lowered_descriptor $operand): string
	{
		$child = $this->physical_descriptor($operand);
		$offset = "ptrtoint (ptr getelementptr ($type, ptr null, i32 0, i32 $index) to i64)";
		return "%member { i64 $offset, ptr $child, i1 false }";
	}

	/** Reuse ordinary compound acquisition and rollback within one active alternative. @param string[] $fields */
	private function tagged_case_descriptor(string $name, lowered_slot_layout $layout, array $fields): void
	{
		$count = count($fields);
		$this->globals["$name.fields"] = "$name.fields = private constant [$count x %member] [" . implode(', ', $fields) . "]\n";
		$this->globals[$name] = "$name = private constant %physical {i64 $layout->stride, i64 $layout->alignment, ptr @compound.acquire, ptr @compound.retire, ptr @compound.replace, i1 false, ptr $name.fields, i64 $count}\n";
	}

	/** Allocate only when the reached acquisition cannot use its reserved stack slot. */
	private function replacement_storage(): string
	{
		$name = '@element.replace.scratch';
		if (isset($this->globals[$name])) return $name;
		$allocate = $this->external('allocate');
		$release = $this->external('release');
		$this->globals[$name] = <<<IR
define internal ptr $name(ptr %backing, i64 %width, i1 %stack) {
entry:
  br i1 %stack, label %local, label %heap
local:
  ret ptr %backing
heap:
  %storage = call $allocate(i64 %width)
  ret ptr %storage
}
define internal void $name.release(ptr %storage, i1 %stack) {
entry:
  %empty = icmp eq ptr %storage, null
  %borrowed = or i1 %stack, %empty
  br i1 %borrowed, label %done, label %heap
heap:
  call $release(ptr %storage)
  br label %done
done:
  ret void
}

IR;
		return $name;
	}

	/** A null cache has not attempted allocation. The cache's own address records a failed attempt
	 * so a handler or finalizer cannot allocate a second time during the same invocation. */
	private function scratch_storage(): string
	{
		$name = '@element.scratch';
		if (isset($this->globals[$name])) return $name;
		$allocate = $this->external('allocate');
		$this->globals[$name] = <<<IR
define internal ptr $name(ptr %owner, i64 %bytes, i64 %offset) {
entry:
  %invalid = icmp eq i64 %bytes, 0
  br i1 %invalid, label %fail, label %lookup
lookup:
  %cached = load ptr, ptr %owner
  %empty = icmp eq ptr %cached, null
  br i1 %empty, label %allocate, label %check
check:
  %unavailable = icmp eq ptr %cached, %owner
  br i1 %unavailable, label %fail, label %ready
allocate:
  %heap = call $allocate(i64 %bytes)
  %failed = icmp eq ptr %heap, null
  %result = select i1 %failed, ptr %owner, ptr %heap
  store ptr %result, ptr %owner
  br i1 %failed, label %fail, label %publish
publish:
  br label %ready
ready:
  %base = phi ptr [ %cached, %check ], [ %heap, %publish ]
  %slot = getelementptr i8, ptr %base, i64 %offset
  ret ptr %slot
fail:
  ret ptr null
}

IR;
		return $name;
	}

	/** Payload cleanup has completed before the shared delivery block releases its backing. */
	private function release_scratch(): string
	{
		if ($this->function->scratch_frame?->offsets) {
			$release = $this->external('release');
			return "  br i1 %frame.ready, label %frame.release, label %frame.done\nframe.release:\n"
				. "  call $release(ptr %frame.fixed)\n  br label %frame.done\nframe.done:\n";
		}
		if (!$this->function->scratch_frame?->stages) return '';
		$release = $this->external('release');
		return "  %frame.final = load ptr, ptr %frame.owner\n"
			. "  %frame.empty = icmp eq ptr %frame.final, null\n"
			. "  %frame.failed = icmp eq ptr %frame.final, %frame.owner\n"
			. "  %frame.inactive = or i1 %frame.failed, %frame.empty\n"
			. "  %frame.borrowed = or i1 %frame.stack, %frame.inactive\n"
			. "  br i1 %frame.borrowed, label %frame.done, label %frame.release\nframe.release:\n"
			. "  call $release(ptr %frame.final)\n  br label %frame.done\nframe.done:\n";
	}

	/** Enter the fresh acquisition after its operands are available. */
	private function acquire_scratch(string $slot, string $stage): string
	{
		return "  $slot = call ptr $stage(ptr %frame.owner, i64 %frame.bytes, i64 $slot.offset)\n"
			. "  $slot.ready = icmp ne ptr $slot, null\n" . $this->guard("$slot.ready", 'allocation_failed');
	}

	/** Publish a disjoint acquisition before releasing the old value. Its destructor may write the target again. */
	private function exchange_element(): string
	{
		$name = '@element.exchange';
		$this->globals[$name] ??= <<<IR
define internal void $name(ptr noalias %dst, ptr noalias %stage, i64 %width) {
entry:
  br label %test
test:
  %i = phi i64 [0, %entry], [%next, %swap]
  %end = icmp eq i64 %i, %width
  br i1 %end, label %done, label %swap
swap:
  %target = getelementptr i8, ptr %dst, i64 %i
  %scratch = getelementptr i8, ptr %stage, i64 %i
  %old = load i8, ptr %target
  %new = load i8, ptr %scratch
  store i8 %new, ptr %target
  store i8 %old, ptr %scratch
  %next = add nuw i64 %i, 1
  br label %test
done:
  ret void
}

IR;
		return $name;
	}

	/** Release initialized storage separately from retiring published inline records. */
	private function compound_ops(): void
	{
		if (isset($this->globals['compound'])) return;
		$dense = $this->buffer_ops(null);
		$scratch = $this->replacement_storage();
		$exchange = $this->exchange_element();
		$limit = Generic_Capabilities::FRAME_BYTES;
		$this->globals['compound'] = <<<IR
define internal void @compound.fields(ptr %ctx, ptr %row, i64 %count, i1 %members_only, i1 %unpublished) {
entry:
  %tab = getelementptr %physical, ptr %ctx, i32 0, i32 6
  %fields = load ptr, ptr %tab
  br label %test
test:
  %left = phi i64 [%count, %entry], [%i, %next]
  %empty = icmp eq i64 %left, 0
  br i1 %empty, label %done, label %drop
drop:
  %i = sub nuw i64 %left, 1
  %p = getelementptr %member, ptr %fields, i64 %i
  %field = load %member, ptr %p
  %off = extractvalue %member %field, 0
  %child = extractvalue %member %field, 1
  %dense = extractvalue %member %field, 2
  %slot = getelementptr i8, ptr %row, i64 %off
  br i1 %dense, label %owner, label %direct
owner:
  br i1 %unpublished, label %owner_discard, label %owner_retire
owner_discard:
  %owner.view = call {ptr,i64,i64} $dense.view(ptr %child, ptr %slot)
  %owner.data = extractvalue {ptr,i64,i64} %owner.view, 0
  %owner.count = extractvalue {ptr,i64,i64} %owner.view, 1
  call void @compound.discard(ptr %child, ptr %owner.data, i64 %owner.count)
  call void $dense.publish(ptr %child, ptr %slot, i64 0)
  br label %owner_retire
owner_retire:
  call void $dense.drop(ptr %child, ptr %slot)
  br label %next
direct:
  br i1 %members_only, label %discard, label %retire
discard:
  call void @compound.release_members(ptr %child, ptr %slot, i1 %unpublished)
  br label %next
retire:
  %addr = getelementptr %physical, ptr %child, i32 0, i32 3
  %fn = load ptr, ptr %addr
  call void %fn(ptr %child, ptr %slot, i64 1)
  br label %next
next:
  br label %test
done:
  ret void
}
define internal void @compound.release_members(ptr %ctx, ptr %row, i1 %unpublished) {
  %np = getelementptr %physical, ptr %ctx, i32 0, i32 7
  %n = load i64, ptr %np
  %leaf = icmp eq i64 %n, 0
  br i1 %leaf, label %guard, label %fields
fields:
  call void @compound.fields(ptr %ctx, ptr %row, i64 %n, i1 true, i1 %unpublished)
  ret void
guard:
  br i1 %unpublished, label %companion, label %retire
companion:
  %tab = getelementptr %physical, ptr %ctx, i32 0, i32 6
  %private = load ptr, ptr %tab
  %has = icmp ne ptr %private, null
  br i1 %has, label %discard, label %retire
discard:
  %fn = load ptr, ptr %private
  call void %fn(ptr %row)
  ret void
retire:
  %r = getelementptr %physical, ptr %ctx, i32 0, i32 3
  %drop = load ptr, ptr %r
  call void %drop(ptr %ctx, ptr %row, i64 1)
  ret void
}
define internal void @compound.retire(ptr %ctx, ptr %base, i64 %count) {
  call void @compound.release_range(ptr %ctx, ptr %base, i64 %count, i1 false, i1 false)
  ret void
}
define internal void @compound.discard(ptr %ctx, ptr %base, i64 %count) {
  call void @compound.release_range(ptr %ctx, ptr %base, i64 %count, i1 true, i1 true)
  ret void
}
define internal void @compound.assign_range(ptr %ctx, ptr %base, i64 %count) {
  call void @compound.release_range(ptr %ctx, ptr %base, i64 %count, i1 true, i1 false)
  ret void
}
define internal void @compound.release_range(ptr %ctx, ptr %base, i64 %count, i1 %members_only, i1 %unpublished) {
entry:
  %width = load i64, ptr %ctx
  %np = getelementptr %physical, ptr %ctx, i32 0, i32 7
  %n = load i64, ptr %np
  br label %test
test:
  %left = phi i64 [%count, %entry], [%i, %next]
  %empty = icmp eq i64 %left, 0
  br i1 %empty, label %done, label %drop
drop:
  %i = sub nuw i64 %left, 1
  %off = mul nuw i64 %i, %width
  %row = getelementptr i8, ptr %base, i64 %off
  br i1 %members_only, label %discard, label %retire
discard:
  call void @compound.release_members(ptr %ctx, ptr %row, i1 %unpublished)
  br label %next
retire:
  call void @compound.fields(ptr %ctx, ptr %row, i64 %n, i1 false, i1 false)
  br label %next
next:
  br label %test
done:
  ret void
}
define internal i1 @compound.acquire(ptr %ctx, ptr %dst, ptr %src, i64 %count) {
entry:
  %width = load i64, ptr %ctx
  %np = getelementptr %physical, ptr %ctx, i32 0, i32 7
  %n = load i64, ptr %np
  %tab = getelementptr %physical, ptr %ctx, i32 0, i32 6
  %fields = load ptr, ptr %tab
  br label %rows
rows:
  %i = phi i64 [0, %entry], [%next, %advance]
  %end = icmp eq i64 %i, %count
  br i1 %end, label %done, label %begin
begin:
  %offset = mul nuw i64 %i, %width
  %row = getelementptr i8, ptr %dst, i64 %offset
  %input = getelementptr i8, ptr %src, i64 %offset
  br label %test
test:
  %j = phi i64 [0, %begin], [%after, %more]
  %full = icmp eq i64 %j, %n
  br i1 %full, label %advance, label %copy
copy:
  %p = getelementptr %member, ptr %fields, i64 %j
  %field = load %member, ptr %p
  %off = extractvalue %member %field, 0
  %child = extractvalue %member %field, 1
  %dense = extractvalue %member %field, 2
  %to = getelementptr i8, ptr %row, i64 %off
  %from = getelementptr i8, ptr %input, i64 %off
  %addr = getelementptr %physical, ptr %child, i32 0, i32 2
  %fn = load ptr, ptr %addr
  br i1 %dense, label %owner, label %direct
direct:
  %ok = call i1 %fn(ptr %child, ptr %to, ptr %from, i64 1)
  br i1 %ok, label %more, label %fail
owner:
  call void $dense.init(ptr %child, ptr %to)
  %v = call {ptr,i64,i64} $dense.view(ptr %child, ptr %from)
  %len = extractvalue {ptr,i64,i64} %v, 1
  %room = call i1 $dense.grow(ptr %child, ptr %to, i64 %len)
  br i1 %room, label %items, label %fail
items:
  %out = call {ptr,i64,i64} $dense.view(ptr %child, ptr %to)
  %data = extractvalue {ptr,i64,i64} %out, 0
  %source = extractvalue {ptr,i64,i64} %v, 0
  %ready = call i1 %fn(ptr %child, ptr %data, ptr %source, i64 %len)
  br i1 %ready, label %publish, label %discard
publish:
  call void $dense.publish(ptr %child, ptr %to, i64 %len)
  br label %more
discard:
  call void $dense.drop(ptr %child, ptr %to)
  br label %fail
more:
  %after = add nuw i64 %j, 1
  br label %test
advance:
  %next = add nuw i64 %i, 1
  br label %rows
fail:
  call void @compound.fields(ptr %ctx, ptr %row, i64 %j, i1 true, i1 true)
  call void @compound.discard(ptr %ctx, ptr %dst, i64 %i)
  ret i1 false
done:
  ret i1 true
}
define internal i1 @compound.replace(ptr %ctx, ptr %dst, ptr %src) {
  %ok = call i1 @compound.replace_value(ptr %ctx, ptr %dst, ptr %src, i1 true)
  ret i1 %ok
}
define internal i1 @compound.replace_value(ptr %ctx, ptr %dst, ptr %src, i1 %assigning) {
  %same = icmp eq ptr %dst, %src
  br i1 %same, label %unchanged, label %stage
unchanged:
  ret i1 true
stage:
  %width = load i64, ptr %ctx
  %stack = icmp ule i64 %width, $limit
  %stackwidth = select i1 %stack, i64 %width, i64 0
  %backing = alloca i8, i64 %stackwidth, align 8
  %tmp = call ptr $scratch(ptr %backing, i64 %width, i1 %stack)
  %ready = icmp ne ptr %tmp, null
  br i1 %ready, label %acquire, label %fail
fail:
  ret i1 false
acquire:
  %a = getelementptr %physical, ptr %ctx, i32 0, i32 2
  %copy = load ptr, ptr %a
  %ok = call i1 %copy(ptr %ctx, ptr %tmp, ptr %src, i64 1)
  br i1 %ok, label %commit, label %done
commit:
  call void $exchange(ptr %dst, ptr %tmp, i64 %width)
  br i1 %assigning, label %assign, label %retire
assign:
  call void @compound.release_members(ptr %ctx, ptr %tmp, i1 false)
  br label %done
retire:
  %r = getelementptr %physical, ptr %ctx, i32 0, i32 3
  %drop = load ptr, ptr %r
  call void %drop(ptr %ctx, ptr %tmp, i64 1)
  br label %done
done:
  call void $scratch.release(ptr %tmp, i1 %stack)
  ret i1 %ok
}

IR;
	}

	/** An authored destructor runs on complete rows before their children. */
	private function authored_compound_ops(lowered_destructor $drop, string $type): string
	{
		$name = "@authored.range.$drop->record";
		$destroy = $this->authored_drop($drop);
		$this->globals[$name] = <<<IR
define internal i1 $name.acquire(ptr %ctx, ptr %dst, ptr %src, i64 %count) {
  %ok = call i1 @compound.acquire(ptr %ctx, ptr %dst, ptr %src, i64 %count)
  ret i1 %ok
}
define internal void $name.retire(ptr %ctx, ptr %base, i64 %count) {
entry:
  br label %test
test:
  %left = phi i64 [%count, %entry], [%i, %drop]
  %empty = icmp eq i64 %left, 0
  br i1 %empty, label %done, label %drop
drop:
  %i = sub nuw i64 %left, 1
  %row = getelementptr $type, ptr %base, i64 %i
  call void $destroy(ptr %row)
  call void @compound.retire(ptr %ctx, ptr %row, i64 1)
  br label %test
done:
  ret void
}

IR;
		return $name;
	}

	/** Shared and weak elements use the retain and release for their own count. */
	private function owner_element_ops(bool $weak): string
	{
		if ($weak) $this->weak_ownership();
		else $this->ownership();
		$life = $weak ? '@weak.element' : '@strong';
		$retain = $weak ? '@retain.weak' : '@retain';
		$release = $weak ? '@release.weak' : '@release';
		$this->globals[$life] ??= <<<IR
define internal i1 $life.acquire(ptr %ctx, ptr %dst, ptr %src, i64 %count) {
entry:
  br label %test
test:
  %i = phi i64 [0, %entry], [%next, %copy]
  %end = icmp eq i64 %i, %count
  br i1 %end, label %done, label %copy
copy:
  %from = getelementptr ptr, ptr %src, i64 %i
  %owner = load ptr, ptr %from
  call void $retain(ptr %owner)
  %to = getelementptr ptr, ptr %dst, i64 %i
  store ptr %owner, ptr %to
  %next = add nuw i64 %i, 1
  br label %test
done:
  ret i1 true
}
define internal void $life.retire(ptr %ctx, ptr %base, i64 %count) {
entry:
  br label %test
test:
  %left = phi i64 [%count, %entry], [%i, %drop]
  %end = icmp eq i64 %left, 0
  br i1 %end, label %done, label %drop
drop:
  %i = sub nuw i64 %left, 1
  %p = getelementptr ptr, ptr %base, i64 %i
  %owner = load ptr, ptr %p
  call void $release(ptr %owner)
  br label %test
done:
  ret void
}

IR;
		return $life;
	}
}
