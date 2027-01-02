<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Physical snapshots consumed by the ordinary authored worker pool.
 * Stage 3 M14 preserve batch entry and result lifetime across worker joins.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::ABI, Responsibility::LLVM_INSTRUCTIONS)]
#[MigrationPending('M14')]
trait Llvm2_Parallel_Each
{
	private function each_batch_storage(): string
	{
		$this->globals['r2.each.types'] = <<<'IR'
%r2.each = type { ptr, ptr, ptr, ptr, ptr, i64 }
%r2.each.entry = type { ptr, i64, i64, ptr, i64 }
%r2.each.job = type { ptr, ptr, { i64, i64 }, i64, [0 x %r2.each.grant] }
%r2.each.grant = type { ptr, i64, i64, i1, ptr }
%r2.each.chunk = type { ptr, ptr }

IR;
		return '%r2.each';
	}

	/**
	 * The common lowering gives each batch an SSA temporary. Materialize its LLVM 2 storage once.
	 * @param object[] $instructions Prepared operations, structured regions and cleanup edges.
	 */
	private function each_batch_places(array $instructions): string
	{
		$text = '';
		foreach (Llvm_Structured::instructions($instructions) as $instruction) {
			$step = $instruction instanceof lowered_cleanup_edge ? $instruction->step : $instruction;
			if ($step instanceof lowered_batch_create) {
				$type = $this->each_batch_storage();
				$text .= "  %{$step->batch->name} = alloca $type, align 8\n";
			}
		}
		return $text;
	}

	private function each_batch_create(lowered_batch_create $step): string
	{
		$this->requirements->need(Runtime_Requirements::WORKER_BATCH);
		$this->each_batch_storage();
		return "  store %r2.each zeroinitializer, ptr %{$step->batch->name}, align 8\n";
	}

	private function each_batch_drop(string $name): string
	{
		$release = $this->external('release');
		$this->globals['r2.each.release'] = <<<IR
define internal void @r2.each.release_list(ptr %head) {
entry:
  br label %next
next:
  %current = phi ptr [ %head, %entry ], [ %following, %drop ]
  %done = icmp eq ptr %current, null
  br i1 %done, label %exit, label %drop
drop:
  %following = load ptr, ptr %current
  %data.addr = getelementptr %r2.each.entry, ptr %current, i32 0, i32 3
  %data = load ptr, ptr %data.addr
  call $release(ptr %data)
  call $release(ptr %current)
  br label %next
exit:
  ret void
}

define internal void @r2.each.release(ptr %batch) {
entry:
  %table.addr = getelementptr %r2.each, ptr %batch, i32 0, i32 4
  %entries = load ptr, ptr %batch
  %table = load ptr, ptr %table.addr
  call void @r2.each.release_list(ptr %entries)
  call $release(ptr %table)
  ret void
}

IR;
		return "  call void @r2.each.release(ptr %$name)\n";
	}

	private function each_batch_allocate(string $id, string $type): string
	{
		$allocate = $this->external('allocate');
		return "  $id = call $allocate(i64 ptrtoint (ptr getelementptr ($type, ptr null, i32 1) to i64))\n"
			. "  $id.valid = icmp ne ptr $id, null\n" . $this->guard("$id.valid", 'allocation_failed');
	}

	private function each_batch_append(string $batch, string $id, int $slot): string
	{
		$this->globals['r2.each.append'] = <<<'IR'
define internal void @r2.each.append(ptr %head, ptr %tail, ptr %node) {
entry:
  store ptr null, ptr %node
  %prior = load ptr, ptr %tail
  %empty = icmp eq ptr %prior, null
  %link = select i1 %empty, ptr %head, ptr %prior
  store ptr %node, ptr %link
  store ptr %node, ptr %tail
  ret void
}

IR;
		return "  $id.head = getelementptr %r2.each, ptr $batch, i32 0, i32 $slot\n"
			. "  $id.tail = getelementptr %r2.each, ptr $batch, i32 0, i32 " . ($slot + 1) . "\n"
			. "  call void @r2.each.append(ptr $id.head, ptr $id.tail, ptr $id)\n";
	}

	/** Validate the worker limit before appending a new entry to the batch. */
	private function each_batch_entry(lowered_batch_entry $step): string
	{
		$id = '%each.entry.' . $this->next++;
		$count = self::operand($step->count);
		$workers = self::operand($step->workers);
		$batch = self::operand($step->batch);
		return "  $id.limit.valid = icmp sgt i64 $workers, 0\n"
			. $this->checked("$id.limit.valid", 'Job workers must be positive')
			. $this->each_batch_allocate($id, '%r2.each.entry')
			. "  $id.count = getelementptr %r2.each.entry, ptr $id, i32 0, i32 1\n"
			. "  $id.limit = getelementptr %r2.each.entry, ptr $id, i32 0, i32 2\n"
			. "  $id.data = getelementptr %r2.each.entry, ptr $id, i32 0, i32 3\n"
			. "  $id.initialized = getelementptr %r2.each.entry, ptr $id, i32 0, i32 4\n"
			. "  store i64 $count, ptr $id.count\n  store i64 $workers, ptr $id.limit\n"
			. "  store ptr null, ptr $id.data\n  store i64 0, ptr $id.initialized\n"
			. $this->each_batch_append($batch, $id, 0);
	}

	/** Allocate stable storage once, before publishing any job from the written entry. */
	private function each_batch_job_slot(string $batch, string $id, string $layout): string
	{
		$allocate = $this->external('allocate');
		$maximum = PHP_INT_MAX;
		$this->globals['r2.each.slot'] = <<<IR
define internal ptr @r2.each.slot(ptr %entry.record, i64 %stride) {
entry:
  %count.addr = getelementptr %r2.each.entry, ptr %entry.record, i32 0, i32 1
  %data.addr = getelementptr %r2.each.entry, ptr %entry.record, i32 0, i32 3
  %initialized.addr = getelementptr %r2.each.entry, ptr %entry.record, i32 0, i32 4
  %count = load i64, ptr %count.addr
  %index = load i64, ptr %initialized.addr
  %space = icmp ult i64 %index, %count
  br i1 %space, label %load, label %failed
load:
  %data = load ptr, ptr %data.addr
  %needs.storage = icmp eq ptr %data, null
  br i1 %needs.storage, label %check, label %slot
check:
  %limit = udiv i64 $maximum, %stride
  %fits = icmp ule i64 %count, %limit
  br i1 %fits, label %allocate, label %failed
allocate:
  %size = mul nuw i64 %count, %stride
  %storage = call $allocate(i64 %size)
  %ready = icmp ne ptr %storage, null
  br i1 %ready, label %publish, label %failed
publish:
  store ptr %storage, ptr %data.addr
  br label %slot
slot:
  %base = phi ptr [ %data, %load ], [ %storage, %publish ]
  %offset = mul nuw i64 %index, %stride
  %job = getelementptr i8, ptr %base, i64 %offset
  %next = add nuw i64 %index, 1
  store i64 %next, ptr %initialized.addr
  ret ptr %job
failed:
  ret ptr null
}

IR;
		$stride = "ptrtoint (ptr getelementptr ($layout, ptr null, i32 1) to i64)";
		return "  $id.entry.addr = getelementptr %r2.each, ptr $batch, i32 0, i32 1\n"
			. "  $id.entry = load ptr, ptr $id.entry.addr\n"
			. "  $id = call ptr @r2.each.slot(ptr $id.entry, i64 $stride)\n"
			. "  $id.valid = icmp ne ptr $id, null\n" . $this->guard("$id.valid", 'allocation_failed');
	}

	/**
	 * Stage one worker thunk, its grants and value arguments in the batch job slot.
	 * Stage 3 M14 preserve join snapshots for ordinary and generic batches.
	 */
	#[Action('batch_snapshot')]
	#[Consumes(Contract::LOWERED_IR)]
	#[Produces(Contract::LLVM_IR)]
	private function each_batch_snapshot(lowered_parallel_join $step): string
	{
		if (count($step->jobs) !== 1) throw new \LogicException('Expected one staged job');
		[[$worker, $grants, $values]] = $step->jobs;
		$grant_count = count($grants);
		$value_count = count($values);
		$layout = "{ %r2.each.job, [$grant_count x %r2.each.grant], [$value_count x i64] }";
		$id = '%each.job.' . $this->next++;
		$batch = self::operand($step->batch);
		$thunk = '@r2.' . substr($id, 1);
		$pair = '{ i64, i64 }';
		$thunk_body = '';
		$args = $elements = [];
		$text = $this->each_batch_job_slot($batch, $id, $layout)
			. "  $id.thunk = getelementptr %r2.each.job, ptr $id, i32 0, i32 1\n"
			. "  $id.state = getelementptr %r2.each.job, ptr $id, i32 0, i32 2\n"
			. "  $id.grants = getelementptr %r2.each.job, ptr $id, i32 0, i32 3\n"
			. "  store ptr $thunk, ptr $id.thunk\n"
			. "  store $pair zeroinitializer, ptr $id.state\n  store i64 $grant_count, ptr $id.grants\n";
		foreach ($grants as $i => [$owner, $offset, $length, $read, $stride, $kind]) {
			$elements[] = $element = $this->caller_grant_element($owner, $stride, $kind, $read);
			$view = $this->caller_grant_view($owner, $element);
			$base = "getelementptr $layout, ptr $id, i32 0, i32 1, i32 $i";
			$source = "getelementptr $layout, ptr %context, i32 0, i32 1, i32 $i";
			foreach ([
				['ptr', self::operand($owner)],
				['i64', self::operand($offset)],
				['i64', self::operand($length)],
				['i1', (int)$read],
				['ptr', $view],
			] as $field => [$type, $value]) {
				$text .= "  $id.g.$i.$field = $base, i32 $field\n  store $type $value, ptr $id.g.$i.$field\n";
				if ($field >= 3) continue;
				$thunk_body .= "  %g.address.$i.$field = $source, i32 $field\n"
					. "  %grant.$i.$field = load $type, ptr %g.address.$i.$field\n";
				$args[] = "$type %grant.$i.$field";
			}
		}
		foreach ($values as $i => $value) {
			$operand = self::operand($value);
			$text .= "  $id.v.$i = getelementptr $layout, ptr $id, i32 0, i32 2, i32 $i\n"
				. "  store i64 $operand, ptr $id.v.$i\n";
			$thunk_body .= "  %v.address.$i = getelementptr $layout, ptr %context, i32 0, i32 2, i32 $i\n"
				. "  %value.$i = load i64, ptr %v.address.$i\n";
			$args[] = "i64 %value.$i";
		}
		$arguments = implode(', ', $args);
		$target = $this->caller_segment_invoke($worker, $elements);
		$this->globals[$thunk] = "define internal void $thunk(ptr %context) {\nentry:\n{$thunk_body}"
			. "  %result = call $pair $target($arguments)\n"
			. "  %slot = getelementptr %r2.each.job, ptr %context, i32 0, i32 2\n"
			. "  store $pair %result, ptr %slot\n  ret void\n}\n";
		return $text . $this->each_batch_append($batch, $id, 2)
			. "  $id.total.addr = getelementptr %r2.each, ptr $batch, i32 0, i32 5\n"
			. "  $id.old.total = load i64, ptr $id.total.addr\n  $id.total = add nuw i64 $id.old.total, 1\n"
			. "  store i64 $id.total, ptr $id.total.addr\n";
	}

	/** Resolve a grant only after every snapshot. Previously resolved views remain within this batch. */
	private function each_batch_admission(): void
	{
		$this->globals['r2.each.admit'] = <<<IR
define internal i64 @r2.each.overlap(ptr %head, ptr %current.job, i64 %current.index, ptr %data, i64 %offset, i64 %end, i1 %read) {
entry:
  br label %jobs
jobs:
  %job = phi ptr [ %head, %entry ], [ %next, %next.job ]
  %last = icmp eq ptr %job, %current.job
  %count.addr = getelementptr %r2.each.job, ptr %job, i32 0, i32 3
  %count = load i64, ptr %count.addr
  %limit = select i1 %last, i64 %current.index, i64 %count
  br label %grants
grants:
  %index = phi i64 [ 0, %jobs ], [ %advance, %continue ]
  %exhausted = icmp eq i64 %index, %limit
  br i1 %exhausted, label %job.end, label %test
test:
  %grant = getelementptr %r2.each.job, ptr %job, i32 0, i32 4, i64 %index
  %base = load ptr, ptr %grant
  %same = icmp eq ptr %base, %data
  br i1 %same, label %interval, label %continue
interval:
  %start.addr = getelementptr %r2.each.grant, ptr %grant, i32 0, i32 1
  %length.addr = getelementptr %r2.each.grant, ptr %grant, i32 0, i32 2
  %read.addr = getelementptr %r2.each.grant, ptr %grant, i32 0, i32 3
  %start = load i64, ptr %start.addr
  %length = load i64, ptr %length.addr
  %earlier.read = load i1, ptr %read.addr
  %paired.read = and i1 %earlier.read, %read
  %respects.access = xor i1 %paired.read, true
  %earlier.end = add nuw i64 %start, %length
  %nonempty = icmp ne i64 %length, 0
  %left = icmp ult i64 %start, %end
  %right = icmp ult i64 %offset, %earlier.end
  %spans = and i1 %left, %right
  %live = and i1 %nonempty, %respects.access
  %conflict = and i1 %spans, %live
  br i1 %conflict, label %rejected, label %continue
rejected:
  %either.read = or i1 %earlier.read, %read
  %diagnostic = select i1 %either.read, i64 2, i64 3
  ret i64 %diagnostic
continue:
  %advance = add nuw i64 %index, 1
  br label %grants
job.end:
  br i1 %last, label %done, label %next.job
next.job:
  %next = load ptr, ptr %job
  br label %jobs
done:
  ret i64 0
}

define internal i64 @r2.each.admit(ptr %head) {
entry:
  br label %jobs
jobs:
  %job = phi ptr [ %head, %entry ], [ %next, %next.job ]
  %done = icmp eq ptr %job, null
  br i1 %done, label %accepted, label %load
load:
  %count.addr = getelementptr %r2.each.job, ptr %job, i32 0, i32 3
  %count = load i64, ptr %count.addr
  br label %grants
grants:
  %index = phi i64 [ 0, %load ], [ %advance, %publish ]
  %exhausted = icmp eq i64 %index, %count
  br i1 %exhausted, label %next.job, label %bounds
bounds:
  %grant = getelementptr %r2.each.job, ptr %job, i32 0, i32 4, i64 %index
  %owner = load ptr, ptr %grant
  %offset.addr = getelementptr %r2.each.grant, ptr %grant, i32 0, i32 1
  %length.addr = getelementptr %r2.each.grant, ptr %grant, i32 0, i32 2
  %offset = load i64, ptr %offset.addr
  %length = load i64, ptr %length.addr
  %view.addr = getelementptr %r2.each.grant, ptr %grant, i32 0, i32 4
  %owner.view = load ptr, ptr %view.addr
  %view = call {ptr,i64,i64} %owner.view(ptr %owner)
  %size = extractvalue {ptr,i64,i64} %view, 1
  %start.valid = icmp ule i64 %offset, %size
  br i1 %start.valid, label %check.length, label %invalid
check.length:
  %remaining = sub nuw i64 %size, %offset
  %length.valid = icmp ule i64 %length, %remaining
  br i1 %length.valid, label %check.overlap, label %invalid
check.overlap:
  %data = extractvalue {ptr,i64,i64} %view, 0
  %empty = icmp eq i64 %length, 0
  br i1 %empty, label %publish, label %compare
compare:
  %read.addr = getelementptr %r2.each.grant, ptr %grant, i32 0, i32 3
  %read = load i1, ptr %read.addr
  %end = add nuw i64 %offset, %length
  %overlap = call i64 @r2.each.overlap(ptr %head, ptr %job, i64 %index, ptr %data, i64 %offset, i64 %end, i1 %read)
  %disjoint = icmp eq i64 %overlap, 0
  br i1 %disjoint, label %publish, label %rejected
publish:
  store ptr %data, ptr %grant
  %advance = add nuw i64 %index, 1
  br label %grants
next.job:
  %next = load ptr, ptr %job
  br label %jobs
accepted:
  ret i64 0
invalid:
  ret i64 1
rejected:
  ret i64 %overlap
}

IR;
	}

	/** The authored helpers choose balanced chunk widths. This adapter serializes their borrow ranges. */
	private function each_batch_plan(): void
	{
		$chunks = '@' . Llvm2_Worker_Binding::schedule_symbol('chunk_count');
		$partition = $this->worker_partition();
		$shape = Llvm2_Worker_Binding::JOB;
		$pair = '{ i64, i64 }';
		$this->globals['r2.each.plan'] = <<<IR
declare $pair $chunks(i64, i64, i64)

define internal ptr @r2.each.advance(ptr %first, i64 %count) {
entry:
  br label %test
test:
  %current = phi ptr [ %first, %entry ], [ %next, %step ]
  %remaining = phi i64 [ %count, %entry ], [ %rest, %step ]
  %done = icmp eq i64 %remaining, 0
  br i1 %done, label %end, label %step
step:
  %next = load ptr, ptr %current
  %rest = sub nuw i64 %remaining, 1
  br label %test
end:
  ret ptr %current
}

define internal void @r2.each.run_chunk(ptr %context) {
entry:
  %first = load ptr, ptr %context
  %end.addr = getelementptr %r2.each.chunk, ptr %context, i32 0, i32 1
  %end = load ptr, ptr %end.addr
  call void @r2.each.run(ptr %first, ptr %end)
  ret void
}

define internal void @r2.each.run(ptr %first, ptr %end) {
entry:
  br label %test
test:
  %job = phi ptr [ %first, %entry ], [ %next, %execute ]
  %done = icmp eq ptr %job, %end
  br i1 %done, label %exit, label %execute
execute:
  %thunk.addr = getelementptr %r2.each.job, ptr %job, i32 0, i32 1
  %thunk = load ptr, ptr %thunk.addr
  call void %thunk(ptr %job)
  %next = load ptr, ptr %job
  br label %test
exit:
  ret void
}

define internal i64 @r2.each.units(ptr %entry.head, i64 %count, i64 %cap, i1 %capped) {
entry:
  br i1 %capped, label %entries, label %flat
flat:
  %flat.result = call $pair $chunks(i64 %count, i64 %cap, i64 %cap)
  %flat.units = extractvalue $pair %flat.result, 0
  ret i64 %flat.units
entries:
  %item = phi ptr [ %entry.head, %entry ], [ %next, %count.entry ]
  %units = phi i64 [ 0, %entry ], [ %total, %count.entry ]
  %done = icmp eq ptr %item, null
  br i1 %done, label %exit, label %count.entry
count.entry:
  %count.addr = getelementptr %r2.each.entry, ptr %item, i32 0, i32 1
  %limit.addr = getelementptr %r2.each.entry, ptr %item, i32 0, i32 2
  %size = load i64, ptr %count.addr
  %limit = load i64, ptr %limit.addr
  %planned = call $pair $chunks(i64 %size, i64 %limit, i64 %cap)
  %parts = extractvalue $pair %planned, 0
  %total = add nuw i64 %units, %parts
  %next = load ptr, ptr %item
  br label %entries
exit:
  ret i64 %units
}

define internal void @r2.each.plan(ptr %entry.head, ptr %job.head, i64 %count, i64 %cap, i1 %capped, ptr %table, ptr %contexts) {
entry:
  %flat = alloca %r2.each.entry, align 8
  %flat.count = getelementptr %r2.each.entry, ptr %flat, i32 0, i32 1
  %flat.cap = getelementptr %r2.each.entry, ptr %flat, i32 0, i32 2
  store ptr null, ptr %flat
  store i64 %count, ptr %flat.count
  store i64 %cap, ptr %flat.cap
  %head = select i1 %capped, ptr %entry.head, ptr %flat
  br label %entries
entries:
  %item = phi ptr [ %head, %entry ], [ %following, %next.entry ]
  %first = phi ptr [ %job.head, %entry ], [ %begin, %next.entry ]
  %initial = phi i64 [ 0, %entry ], [ %slot, %next.entry ]
  %done = icmp eq ptr %item, null
  br i1 %done, label %exit, label %load
load:
  %count.addr = getelementptr %r2.each.entry, ptr %item, i32 0, i32 1
  %limit.addr = getelementptr %r2.each.entry, ptr %item, i32 0, i32 2
  %size = load i64, ptr %count.addr
  %limit = load i64, ptr %limit.addr
  %planned = call $pair $chunks(i64 %size, i64 %limit, i64 %cap)
  %parts = extractvalue $pair %planned, 0
  br label %parts.test
parts.test:
  %part = phi i64 [ 0, %load ], [ %part.next, %parts.add ]
  %previous = phi i64 [ 0, %load ], [ %boundary, %parts.add ]
  %begin = phi ptr [ %first, %load ], [ %end, %parts.add ]
  %slot = phi i64 [ %initial, %load ], [ %slot.next, %parts.add ]
  %entry.done = icmp eq i64 %part, %parts
  br i1 %entry.done, label %next.entry, label %parts.add
parts.add:
  %part.next = add nuw i64 %part, 1
  %result = call $pair $partition(i64 %size, i64 %parts, i64 %part.next)
  %boundary = extractvalue $pair %result, 0
  %width = sub nuw i64 %boundary, %previous
  %end = call ptr @r2.each.advance(ptr %begin, i64 %width)
  %chunk = getelementptr %r2.each.chunk, ptr %contexts, i64 %slot
  %chunk.end = getelementptr %r2.each.chunk, ptr %chunk, i32 0, i32 1
  store ptr %begin, ptr %chunk
  store ptr %end, ptr %chunk.end
  %thunk = getelementptr $shape, ptr %table, i64 %slot, i32 0
  %context = getelementptr $shape, ptr %table, i64 %slot, i32 1
  store ptr @r2.each.run_chunk, ptr %thunk
  store ptr %chunk, ptr %context
  %slot.next = add nuw i64 %slot, 1
  br label %parts.test
next.entry:
  %following = load ptr, ptr %item
  br label %entries
exit:
  ret void
}

IR;
	}

	/** Emit helpers to select the first reported failure and collect successful job results. */
	private function each_batch_results(?string $buffer): string
	{
		$pair = '{ i64, i64 }';
		$ops = $this->buffer_ops($buffer);
		$select = '@r2.each.first_failure';
		$discard = $this->discard('%later');
		$this->globals[$select] = <<<IR
define internal i64 $select(ptr %head) {
entry:
  br label %test
test:
  %job = phi ptr [ %head, %entry ], [ %next, %take ]
  %first = phi i64 [ 0, %entry ], [ %pending, %take ]
  %done = icmp eq ptr %job, null
  br i1 %done, label %exit, label %take
take:
  %slot = getelementptr %r2.each.job, ptr %job, i32 0, i32 2
  %address = getelementptr $pair, ptr %slot, i32 0, i32 1
  %state = load i64, ptr %address
  store i64 0, ptr %address
  %earlier = icmp ne i64 %first, 0
  %later = select i1 %earlier, i64 %state, i64 0
  %pending = select i1 %earlier, i64 %first, i64 %state
{$discard}  %next = load ptr, ptr %job
  br label %test
exit:
  ret i64 %first
}

IR;
		$name = '@r2.each.results.' . $buffer;
		$this->globals[$name] = <<<IR
define internal void $name(ptr %head, ptr %output, i64 %count) {
entry:
  %view = call {ptr,i64,i64} $ops.view(ptr %output)
  %data = extractvalue {ptr,i64,i64} %view, 0
  br label %test
test:
  %job = phi ptr [ %head, %entry ], [ %next, %copy ]
  %index = phi i64 [ 0, %entry ], [ %advance, %copy ]
  %done = icmp eq ptr %job, null
  br i1 %done, label %publish, label %copy
copy:
  %slot = getelementptr %r2.each.job, ptr %job, i32 0, i32 2
  %value = load i64, ptr %slot
  %destination = getelementptr i64, ptr %data, i64 %index
  store i64 %value, ptr %destination
  %next = load ptr, ptr %job
  %advance = add nuw i64 %index, 1
  br label %test
publish:
  call void $ops.publish(ptr %output, i64 %count)
  ret void
}

IR;
		return $name;
	}

	/** Collect the worker outcomes and release the batch storage before forwarding a failure. */
	private function each_batch_finish(lowered_batch_finish $step): string
	{
		$id = '%each.finish.' . $this->next++;
		$label = substr($id, 1);
		$batch = self::operand($step->batch);
		$output = self::operand($step->output);
		$workers = self::operand($step->workers);
		$capped = (int)$step->capped;
		$this->each_batch_admission();
		$this->each_batch_plan();
		$results = $this->each_batch_results($step->output->buffer);
		$ops = $this->buffer_ops($step->output->buffer);
		$allocate = $this->external('allocate');
		$pair = '{ i64, i64 }';
		$shape = Llvm2_Worker_Binding::JOB;
		$pair_stride = "ptrtoint (ptr getelementptr ({ $shape, %r2.each.chunk }, ptr null, i32 1) to i64)";
		$maximum = PHP_INT_MAX;
		$dispatch = '@' . Llvm2_Worker_Binding::dispatch_symbol();
		$this->globals[$dispatch] = "declare $pair $dispatch(i64, i64, i64, i64)\n";
		$text = <<<IR
  $id.jobs.addr = getelementptr %r2.each, ptr $batch, i32 0, i32 2
  $id.count.addr = getelementptr %r2.each, ptr $batch, i32 0, i32 5
  $id.jobs = load ptr, ptr $id.jobs.addr
  $id.count = load i64, ptr $id.count.addr
  $id.admission = call i64 @r2.each.admit(ptr $id.jobs)

IR;
		foreach ([1=>'Segment bounds', 2=>'Overlapping read and write segments', 3=>'Overlapping exclusive segments'] as $code => $diagnostic) {
			$text .= "  $id.admitted.$code = icmp ne i64 $id.admission, $code\n"
				. $this->checked("$id.admitted.$code", $diagnostic);
		}
		$text .= <<<IR
  $id.caller.cap = icmp eq i64 $workers, 1
  $id.caller.size = icmp ule i64 $id.count, 1
  $id.caller = or i1 $id.caller.cap, $id.caller.size
  br i1 $id.caller, label %$label.serial, label %$label.plan
$label.plan:

IR;
		$text .= $this->worker_pool_capacity($id) . <<<IR
  $id.has.limit = icmp ne i64 $workers, 0
  $id.under.limit = icmp ult i64 $workers, $id.capacity
  $id.clamp = and i1 $id.has.limit, $id.under.limit
  $id.cap = select i1 $id.clamp, i64 $workers, i64 $id.capacity
  $id.entries = load ptr, ptr $batch
  $id.tasks = call i64 @r2.each.units(ptr $id.entries, i64 $id.count, i64 $id.cap, i1 $capped)
  $id.solo = icmp ule i64 $id.tasks, 1
  br i1 $id.solo, label %$label.serial, label %$label.prepare
$label.prepare:
  $id.table.maximum = udiv i64 $maximum, $pair_stride
  $id.table.fits = icmp ule i64 $id.tasks, $id.table.maximum

IR;
		$text .= $this->guard("$id.table.fits", 'allocation_failed');
		$text .= <<<IR
  $id.table.size = mul nuw i64 $id.tasks, $pair_stride
  $id.table = call $allocate(i64 $id.table.size)
  $id.table.ready = icmp ne ptr $id.table, null

IR;
		$text .= $this->guard("$id.table.ready", 'allocation_failed');
		$text .= <<<IR
  $id.table.addr = getelementptr %r2.each, ptr $batch, i32 0, i32 4
  store ptr $id.table, ptr $id.table.addr
  $id.chunks = getelementptr $shape, ptr $id.table, i64 $id.tasks
  call void @r2.each.plan(ptr $id.entries, ptr $id.jobs, i64 $id.count, i64 $id.cap, i1 $capped, ptr $id.table, ptr $id.chunks)
  br label %$label.dispatch
$label.serial:
  call void @r2.each.run(ptr $id.jobs, ptr null)
  br label %$label.delivery
$label.dispatch:

IR;
		$text .= $this->threaded_wait_mode($id, "$id.cap");
		$text .= <<<IR
  $id.table.word = ptrtoint ptr $id.table to i64
  $id.dispatched = call $pair $dispatch(i64 $id.table.word, i64 $id.tasks, i64 $id.cap, i64 $id.active)
  $id.state = extractvalue $pair $id.dispatched, 1
  $id.start.failed = icmp ne i64 $id.state, 0
  br i1 $id.start.failed, label %$label.start.fail, label %$label.start.ok
$label.start.fail:

IR;
		$text .= $this->propagate("$id.state")
			. "$label.start.ok:\n  $id.status = extractvalue $pair $id.dispatched, 0\n"
			. $this->threaded_start_status($id) . "  br label %$label.delivery\n";
		return $text . <<<IR
$label.delivery:
  $id.failure = call i64 @r2.each.first_failure(ptr $id.jobs)
  $id.has.failure = icmp ne i64 $id.failure, 0
  br i1 $id.has.failure, label %$label.failed, label %$label.results
$label.failed:

IR
			. $this->propagate("$id.failure")
			. "$label.results:\n  $id.grown = call i1 $ops.grow(ptr $output, i64 $id.count)\n"
			. $this->guard("$id.grown", 'allocation_failed')
			. "  call void $results(ptr $id.jobs, ptr $output, i64 $id.count)\n";
	}
}
