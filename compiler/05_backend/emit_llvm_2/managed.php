<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Statically resolved dense element operations. Slots never carry a descriptor.
 * Stage 3 M08 share element lifetime instructions across direct and descriptor-backed slots.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::OWNERSHIP)]
#[Responsibilities(Responsibility::LLVM_INSTRUCTIONS, Responsibility::LLVM_CONTROL)]
#[MigrationPending('M08')]
trait Llvm2_Managed
{
	/** A fallible byte-owner copy acquires capacity before modifying an existing value. */
	private function byte_copy(string $ops, int $width /** uint32 */ = 1): string
	{
		$name = "$ops.copy";
		$this->globals[$name] ??= <<<IR
define internal i1 $name(ptr %dst, ptr %src) {
  %v = call {ptr,i64,i64} $ops.view(ptr %src)
  %n = extractvalue {ptr,i64,i64} %v, 1
  %ok = call i1 $ops.grow(ptr %dst, i64 %n)
  br i1 %ok, label %commit, label %fail
commit:
  %d = call {ptr,i64,i64} $ops.view(ptr %dst)
  %to = extractvalue {ptr,i64,i64} %d, 0
  %from = extractvalue {ptr,i64,i64} %v, 0
  %length = mul nuw i64 %n, $width
  call void @llvm.memcpy.p0.p0.i64(ptr %to, ptr %from, i64 %length, i1 false)
  call void $ops.publish(ptr %dst, i64 %n)
  ret i1 true
fail:
  ret i1 false
}

IR;
		return $name;
	}

	/** One range lifetime per physical child, independent of the enclosing header policy. */
	private function element_ops(physical_element_binding $element): ?string
	{
		if ($element->trivial) return null;
		$slot = $element->slot;
		if ($element->kind === physical_element_kind::unavailable) throw new \RuntimeException("Unsupported element lifetime $slot");
		$name = '@element.' . $slot;
		if (isset($this->globals[$name])) return $name;
		if ($element->kind === physical_element_kind::boxed) return $this->boxed_element_ops();
		$discard = $element->private_discard;
		if ($element->kind === physical_element_kind::nullable || $element->kind === physical_element_kind::tagged_text) {
			$ops = $element->kind === physical_element_kind::nullable
				? $this->nullable_ops($slot) : $this->tagged_text_slot($element->record);
			$copy = "$ops.assign";
			$width = $this->geometry($slot)->stride;
		} else {
			$key = match ($element->kind) {
				physical_element_kind::text => $this->text_key(),
				physical_element_kind::builder => $this->builder_key(),
				physical_element_kind::dense_owner => $element->composed() ? null : $element->owner,
				default => null,
			};
			if ($key === null) return $this->physical_descriptor(new lowered_descriptor(descriptor_role::element, $slot));
			$ops = $this->buffer_ops($key);
			$copy = $this->owner_copy($key, $ops);
			$width = compact_buffer::bytes($key);
		}
		$release = $discard ? "$name.release" : "$name.retire";
		$policy = $discard ? ', ptr %dispose' : '';
		$drop = $discard ? '%dispose' : "$ops.drop";
		$dispose = $discard && $element->owner !== null ? $this->discard_buffer($element->owner, $ops) : "$ops.discard";
		$retire = $discard ? <<<IR
define internal void $name.retire(ptr %context, ptr %base, i64 %count) {
  call void $release(ptr %context, ptr %base, i64 %count, ptr $ops.drop)
  ret void
}
define internal void $name.discard(ptr %context, ptr %base, i64 %count) {
  call void $release(ptr %context, ptr %base, i64 %count, ptr $dispose)
  ret void
}

IR : '';
		$rollback = $discard ? "$name.discard" : "$name.retire";
		$this->globals[$name] = <<<IR
{$retire}define internal void $release(ptr %context, ptr %base, i64 %count$policy) {
entry:
  br label %test
test:
  %left = phi i64 [%count, %entry], [%i, %drop]
  %empty = icmp eq i64 %left, 0
  br i1 %empty, label %done, label %drop
drop:
  %i = sub nuw i64 %left, 1
  %slot = getelementptr [$width x i8], ptr %base, i64 %i
  call void $drop(ptr %slot)
  br label %test
done:
  ret void
}
define internal i1 $name.acquire(ptr %context, ptr %dst, ptr %src, i64 %count) {
entry:
  br label %test
test:
  %i = phi i64 [0, %entry], [%next, %copy]
  %done = icmp eq i64 %i, %count
  br i1 %done, label %success, label %copy
copy:
  %to = getelementptr [$width x i8], ptr %dst, i64 %i
  %from = getelementptr [$width x i8], ptr %src, i64 %i
  call void $ops.init(ptr %to)
  %ok = call i1 $copy(ptr %to, ptr %from)
  %next = add nuw i64 %i, 1
  br i1 %ok, label %test, label %rollback
rollback:
  call void $rollback(ptr %context, ptr %dst, i64 %i)
  ret i1 false
success:
  ret i1 true
}
define internal i1 $name.replace(ptr %context, ptr %dst, ptr %src) {
  %same = icmp eq ptr %dst, %src
  br i1 %same, label %done, label %copy
copy:
  %ok = call i1 $copy(ptr %dst, ptr %src)
  ret i1 %ok
done:
  ret i1 true
}

IR;
		return $name;
	}

	/** Initialize an empty shell, then publish the case only after checked text acquisition. */
	private function tagged_text_slot(lowered_layout $record): string
	{
		$name = '@tagged.text.' . $record->name;
		$type = $this->record_type($record);
		$empty = $record->tagged_text_empty_case;
		$payload = $record->indices[array_key_first($record->active_cases)];
		$tag = $record->indices['case_tag'];
		$key = $this->text_key();
		$text = $this->buffer_ops($key);
		$copy = $this->owner_copy($key, $text);
		$this->globals[$name] = <<<IR
define internal void $name.init(ptr %dst) {
  %value = getelementptr $type, ptr %dst, i32 0, i32 $payload
  call void $text.init(ptr %value)
  %tag = getelementptr $type, ptr %dst, i32 0, i32 $tag
  store i64 $empty, ptr %tag
  ret void
}
define internal void $name.drop(ptr %dst) {
  %tag = getelementptr $type, ptr %dst, i32 0, i32 $tag
  %case = load i64, ptr %tag
  %active = icmp ne i64 %case, $empty
  br i1 %active, label %release, label %done
release:
  %value = getelementptr $type, ptr %dst, i32 0, i32 $payload
  call void $text.drop(ptr %value)
  store i64 $empty, ptr %tag
  br label %done
done:
  ret void
}
define internal i1 $name.assign(ptr %dst, ptr %src) {
  %tag = getelementptr $type, ptr %src, i32 0, i32 $tag
  %case = load i64, ptr %tag
  %active = icmp ne i64 %case, $empty
  br i1 %active, label %acquire, label %clear
clear:
  call void $name.drop(ptr %dst)
  ret i1 true
acquire:
  %from = getelementptr $type, ptr %src, i32 0, i32 $payload
  %to = getelementptr $type, ptr %dst, i32 0, i32 $payload
  %ok = call i1 $copy(ptr %to, ptr %from)
  br i1 %ok, label %publish, label %failed
publish:
  %out = getelementptr $type, ptr %dst, i32 0, i32 $tag
  store i64 %case, ptr %out
  ret i1 true
failed:
  ret i1 false
}

IR;
		return $name;
	}

	/** Detach the old owner, publish the incoming one and empty its source before
	 * a retiring element can observe or replace either owner. Keep scratch local
	 * to this call so repeated assignments in a loop reuse the same stack space. */
	private function owner_commit(string $key, string $ops): string
	{
		$name = "$ops.commit";
		if (isset($this->globals[$name])) return $name;
		$type = $this->buffer_type($key);
		$bytes = compact_buffer::bytes($key);
		$this->globals[$name] = <<<IR
define internal void $name(ptr %dst, ptr %src) {
  %old = alloca $type, align 8
  call void @llvm.memcpy.p0.p0.i64(ptr %old, ptr %dst, i64 $bytes, i1 false)
  call void @llvm.memcpy.p0.p0.i64(ptr %dst, ptr %src, i64 $bytes, i1 false)
  call void $ops.init(ptr %src)
  call void $ops.drop(ptr %old)
  ret void
}

IR;
		return $name;
	}

	/** Copy a complete owner into separate storage before retiring the old destination. */
	private function owner_copy(string $key, string $ops): string
	{
		$slot = compact_buffer::child($key);
		$element = $this->element_binding($slot);
		if ($element->trivial) return $this->byte_copy($ops, $this->geometry($slot)->stride);
		$lifetime = $this->element_ops($element) ?? throw new \LogicException('Missing owner copy lifetime');
		$provider = compact_buffer::provider($key);
		$range = lowered_descriptor::range($provider);
		if ($range->role === descriptor_role::forward_buffer && !$element->record?->nullable_inline_element) {
			$descriptor = $this->physical_descriptor($range);
			$acquire = "@element.$provider.acquire(ptr $descriptor, ";
		} else {
			$acquire = $this->bound_call($lifetime, physical_operation::acquire);
		}
		$name = "$ops.copy";
		$type = $this->buffer_type($key);
		$commit = $this->owner_commit($key, $ops);
		$this->globals[$name] ??= <<<IR
define internal i1 $name(ptr %dst, ptr %src) {
  %tmp = alloca $type, align 8
  call void $ops.init(ptr %tmp)
  %v = call {ptr,i64,i64} $ops.view(ptr %src)
  %n = extractvalue {ptr,i64,i64} %v, 1
  %room = call i1 $ops.grow(ptr %tmp, i64 %n)
  br i1 %room, label %copy, label %fail
copy:
  %d = call {ptr,i64,i64} $ops.view(ptr %tmp)
  %to = extractvalue {ptr,i64,i64} %d, 0
  %from = extractvalue {ptr,i64,i64} %v, 0
  %ok = call i1 {$acquire}ptr %to, ptr %from, i64 %n)
  br i1 %ok, label %commit, label %fail
commit:
  call void $ops.publish(ptr %tmp, i64 %n)
  call void $commit(ptr %dst, ptr %tmp)
  ret i1 true
fail:
  call void $ops.drop(ptr %tmp)
  ret i1 false
}

IR;
		return $name;
	}

	/** The old prefix is assigned in place. Scratch owns only unpublished acquisitions.
	 * @return array{string,string,string,string,string} Context, prologue, acquisition, assignment release and private discard. */
	private function range_binding(?physical_element_binding $element, string $life): array
	{
		if (!$element) {
			$this->compound_ops();
			$load = "  %stride = load i64, ptr %desc\n" . self::callback('desc', '%take', physical_operation::acquire);
			return ['ptr %desc, ', $load, '%take.fn(ptr %desc, ', '@compound.assign_range(ptr %desc, ', '@compound.discard(ptr %desc, '];
		}
		$acquire = $this->bound_call($life, physical_operation::acquire);
		if ($element->composed()) return ['', '', $acquire, "@compound.assign_range(ptr $life, ", "@compound.discard(ptr $life, "];
		$retire = $this->bound_call($life, physical_operation::retire);
		return ['', '', $acquire, $retire, $element->private_discard ? "$life.discard(ptr null, " : $retire];
	}

	/** Acquire the overwritten prefix privately and construct only the extension in fresh slots.
	 * @param array{string,string,string,string,string} $binding */
	private function stage_range(string $life, ?int $width /** uint32 */, array $binding): string
	{
		$name = "$life.stage";
		$direct = $width === null ? "  %flag = getelementptr %physical, ptr %desc, i32 0, i32 5\n"
			. "  %trivial = load i1, ptr %flag\n  %direct.copy = or i1 %trivial, %fresh\n" : '';
		$test = $width === null ? '%direct.copy' : '%fresh';
		[$ctx, $load, $acquire, $assign, $discard] = $binding;
		$width ??= '%stride';
		$allocate = $this->external('allocate');
		$free = $this->external('release');
		$this->globals[$name] ??= <<<IR
define internal i1 $name({$ctx}ptr %dst, ptr %src, i64 %count, i64 %old) {
entry:
{$load}  %fresh = icmp eq i64 %old, 0
{$direct}  br i1 $test, label %direct, label %scratch
direct:
  %ok = call i1 {$acquire}ptr %dst, ptr %src, i64 %count)
  ret i1 %ok
scratch:
  %small = alloca [64 x i8], align 8
  %bytes = mul nuw i64 %old, $width
  %fits = icmp ule i64 %bytes, 64
  br i1 %fits, label %stage, label %allocate
allocate:
  %heap = call $allocate(i64 %bytes)
  %failed = icmp eq ptr %heap, null
  br i1 %failed, label %fail, label %stage
fail:
  ret i1 false
stage:
  %tmp = phi ptr [%small, %scratch], [%heap, %allocate]
  %block = phi ptr [null, %scratch], [%heap, %allocate]
  %ready = call i1 {$acquire}ptr %tmp, ptr %src, i64 %old)
  br i1 %ready, label %tail, label %finish
tail:
  %extra = sub nuw i64 %count, %old
  %to = getelementptr i8, ptr %dst, i64 %bytes
  %from = getelementptr i8, ptr %src, i64 %bytes
  %complete = call i1 {$acquire}ptr %to, ptr %from, i64 %extra)
  br i1 %complete, label %commit, label %rollback
rollback:
  call void {$discard}ptr %tmp, i64 %old)
  br label %finish
commit:
  call void {$assign}ptr %dst, i64 %old)
  call void @llvm.memcpy.p0.p0.i64(ptr %dst, ptr %tmp, i64 %bytes, i1 false)
  br label %finish
finish:
  %done = phi i1 [false, %stage], [false, %rollback], [true, %commit]
  call $free(ptr %block)
  ret i1 %done
}

IR;
		return $name;
	}

	/** On growth keep every input live until all throwing copies have succeeded. */
	private function managed_range(string $ops, string $life, ?physical_element_binding $element, ?int $width /** uint32 */): string
	{
		$name = "$ops.range";
		$binding = $this->range_binding($element, $life);
		$stage = $this->stage_range($life, $width, $binding);
		[$ctx, $load, $acquire, $assign] = $binding;
		$width ??= '%stride';
		$allocate = $this->external('allocate');
		$free = $this->external('release');
		$this->globals[$name] ??= <<<IR
define internal i1 $name({$ctx}ptr %owner, i64 %at, ptr %src, i64 %count, i64 %want) {
{$load}  %view = call {ptr,i64,i64} $ops.view({$ctx}ptr %owner)
  %data = extractvalue {ptr,i64,i64} %view, 0
  %live = extractvalue {ptr,i64,i64} %view, 1
  %capacity = extractvalue {ptr,i64,i64} %view, 2
  %end = add nuw i64 %at, %count
  %extends = icmp ugt i64 %end, %live
  %next = select i1 %extends, i64 %end, i64 %live
  %stop = select i1 %extends, i64 %live, i64 %end
  %old = sub nuw i64 %stop, %at
  %prefix = mul nuw i64 %at, $width
  %dst = getelementptr i8, ptr %data, i64 %prefix
  %fits = icmp ule i64 %want, %capacity
  br i1 %fits, label %same, label %grow
same:
  %ready = call i1 $stage({$ctx}ptr %dst, ptr %src, i64 %count, i64 %old)
  br i1 %ready, label %commit, label %fail
commit:
  call void $ops.publish({$ctx}ptr %owner, i64 %next)
  ret i1 true
grow:
  %bytes = mul nuw i64 %want, $width
  %block = call $allocate(i64 %bytes)
  %failed = icmp eq ptr %block, null
  br i1 %failed, label %fail, label %copy
copy:
  %out = getelementptr i8, ptr %block, i64 %prefix
  %ok = call i1 {$acquire}ptr %out, ptr %src, i64 %count)
  br i1 %ok, label %relocate, label %rollback
rollback:
  call $free(ptr %block)
  br label %fail
fail:
  ret i1 false
relocate:
  call void @llvm.memcpy.p0.p0.i64(ptr %block, ptr %data, i64 %prefix, i1 false)
  %offset = mul nuw i64 %stop, $width
  %tail = sub nuw i64 %live, %stop
  %length = mul nuw i64 %tail, $width
  %to = getelementptr i8, ptr %block, i64 %offset
  %from = getelementptr i8, ptr %data, i64 %offset
  call void @llvm.memcpy.p0.p0.i64(ptr %to, ptr %from, i64 %length, i1 false)
  call void {$assign}ptr %dst, i64 %old)
  call void $ops.install({$ctx}ptr %owner, ptr %data, ptr %block, i64 %want, i64 %next)
  ret i1 true
}

IR;
		return $name;
	}
}
