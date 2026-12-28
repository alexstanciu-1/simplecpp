<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Private integer-key tables use the target's shared control and one ordered row buffer. */
trait Llvm2_Private_Boxed_Tables
{
	/** Render the bounded table operations and their existing unwind edges.
	 * @param array<string,int> $tags
	 */
	private function private_boxed_instruction(scalar_instruction $step, string $slot, array $tags): ?string
	{
		$id = '%boxed.' . $this->next++;
		switch ($step->op) {
			case scalar_opcode::box_copy:
			case scalar_opcode::box_assign:
				$this->private_boxed_tables();
				$operation = $step->op === scalar_opcode::box_copy ? 'copy' : 'assign';
				$from = self::operand($step->arguments[1]);
				return "  call void @boxed.$operation(ptr $slot, ptr $from)\n";
			case scalar_opcode::box_container:
				$this->private_boxed_tables();
				return "  $id = call ptr @boxed.new(i64 0)\n  $id.ok = icmp ne ptr $id, null\n"
					. $this->guard("$id.ok", 'allocation_failed')
					. "  call void @boxed.publish(ptr $slot, ptr $id)\n";
			case scalar_opcode::box_set_index:
				$this->private_boxed_tables();
				$key = self::operand($step->arguments[1]);
				$value = $step->arguments[2];
				$mixed = (int)($step->arguments[0]->type === 'mixed');
				$operand = self::operand($value);
				$input = $value instanceof scalar_place ? "  $id.value = load %boxed.value, ptr $operand\n"
					: "  $id.value = insertvalue %boxed.value {i64 {$tags['int64']}, i64 0, i64 0}, i64 $operand, 1\n";
				return $input . "  $id.state = call i64 @boxed.set(ptr $slot, i1 $mixed, i64 $key, %boxed.value $id.value)\n"
					. $this->private_boxed_check("$id.state", $id);
			case scalar_opcode::box_size:
				$this->private_boxed_tables();
				$out = '%' . $step->result;
				return "  $out = call i64 @boxed.limit(ptr $slot)\n"
					. "  $id.valid = icmp sge i64 $out, 0\n"
					. $this->guard("$id.valid", 'boxed_expected_container');
			case scalar_opcode::box_read_index:
			case scalar_opcode::box_lookup_index:
				$this->private_boxed_tables();
				$key = self::operand($step->arguments[1]);
				$text = "  $id = call {i64, %boxed.value} @boxed.get(ptr $slot, i64 $key)\n"
					. "  $id.state = extractvalue {i64, %boxed.value} $id, 0\n"
					. $this->private_boxed_check("$id.state", $id)
					. "  $id.value = extractvalue {i64, %boxed.value} $id, 1\n";
				if ($step->op === scalar_opcode::box_read_index) {
					return $text . $this->inline_box_to_int('%boxed.value', "$id.value", '%' . $step->result, $tags, false);
				}
				$out = self::operand($step->arguments[2]);
				return $text . "  $id.owner = call ptr @boxed.owner(%boxed.value $id.value)\n"
					. "  call void @retain(ptr $id.owner)\n  store %boxed.value $id.value, ptr $out\n";
			default:
				return null;
		}
	}

	/** Dispatch only the private table equivalents of prepared boxed calls. */
	private function private_boxed_call(lowered_runtime_call $step, string $id): ?string
	{
		$source = $step->arguments[0]->value ?? null;
		if (!$source instanceof scalar_place || !isset(type_registry::BOXED_STORAGE[$source->type])) return null;
		$slot = self::operand($source);
		switch ($step->operation) {
			case 'clear':
				$this->private_boxed_tables();
				$mixed = (int)($source->type === 'mixed');
				return "  $id.state = call i64 @boxed.clear(ptr $slot, i1 $mixed)\n"
					. $this->private_boxed_check("$id.state", $id);
			case 'iteration_limit':
				$this->private_boxed_tables();
				$out = self::operand($step->result);
				return "  $id.limit = call i64 @boxed.limit(ptr $slot)\n"
					. "  $id.valid = icmp sge i64 $id.limit, 0\n"
					. $this->guard("$id.valid", 'boxed_expected_container')
					. "  store i64 $id.limit, ptr $out\n";
			case 'iteration_next':
				$this->private_boxed_tables();
				$out = self::operand($step->result);
				$position = self::operand($step->arguments[1]->value);
				$limit = self::operand($step->arguments[2]->value);
				$value = self::operand($step->arguments[3]->value);
				$key = isset($step->arguments[4]) ? self::operand($step->arguments[4]->value) : 'null';
				return "  $id.ready = call i64 @boxed.next(ptr $slot, ptr $position, i64 $limit, ptr $value, ptr $key)\n"
					. "  $id.valid = icmp sge i64 $id.ready, 0\n"
					. $this->guard("$id.valid", 'boxed_expected_container')
					. "  store i64 $id.ready, ptr $out\n";
			default:
				return null;
		}
	}

	private function private_boxed_check(string $state, string $id): string
	{
		$label = substr($id, 1);
		return "  $id.valid = icmp eq i64 $state, 0\n  br i1 $id.valid, label %$label.ok, label %$label.fail\n$label.fail:\n"
			. $this->propagate($state) . "$label.ok:\n";
	}

	private function private_boxed_tables(): void
	{
		if (isset($this->globals['boxed.tables'])) return;
		$this->ownership();
		$allocate = $this->external('allocate');
		$free = $this->external('release');
		$key_error = self::diagnostic('packed_integer_key_limit');
		$kind_error = self::diagnostic('boxed_expected_container');
		$allocation_error = self::diagnostic('allocation_failed');
		$dynamic_error = self::diagnostic('dynamic_requires_container');
		$this->globals['boxed.tables'] = <<<IR
%boxed.value = type {i64, i64, i64}
%boxed.row = type {i64, %boxed.value}
%boxed.table = type {ptr, i64, i64}
@boxed.descriptor = private constant %owner_descriptor {ptr @boxed.finish, ptr null, ptr null}

define internal ptr @boxed.owner(%boxed.value %value) {
  %tag = extractvalue %boxed.value %value, 0
  %managed = icmp eq i64 %tag, 4
  %payload = extractvalue %boxed.value %value, 1
  %owner = inttoptr i64 %payload to ptr
  %selected = select i1 %managed, ptr %owner, ptr null
  ret ptr %selected
}

define internal void @boxed.copy(ptr %to, ptr %from) {
  %value = load %boxed.value, ptr %from
  %owner = call ptr @boxed.owner(%boxed.value %value)
  call void @retain(ptr %owner)
  store %boxed.value %value, ptr %to
  ret void
}

define internal void @boxed.assign(ptr %to, ptr %from) {
  %previous = load %boxed.value, ptr %to
  call void @boxed.copy(ptr %to, ptr %from)
  %owner = call ptr @boxed.owner(%boxed.value %previous)
  call void @release(ptr %owner)
  ret void
}

define internal void @boxed.reset(ptr %slot) {
  %previous = load %boxed.value, ptr %slot
  store %boxed.value zeroinitializer, ptr %slot
  %owner = call ptr @boxed.owner(%boxed.value %previous)
  call void @release(ptr %owner)
  ret void
}

define internal void @boxed.retire(ptr %table) {
  %rows = load ptr, ptr %table
  %size.slot = getelementptr %boxed.table, ptr %table, i32 0, i32 1
  %size = load i64, ptr %size.slot
  store %boxed.table zeroinitializer, ptr %table
  br label %test
test:
  %i = phi i64 [0, %0], [%next, %drop]
  %end = icmp eq i64 %i, %size
  br i1 %end, label %done, label %drop
drop:
  %value = getelementptr %boxed.row, ptr %rows, i64 %i, i32 1
  call void @boxed.reset(ptr %value)
  %next = add i64 %i, 1
  br label %test
done:
  call $free(ptr %rows)
  ret void
}

define internal void @boxed.finish(ptr %table, i1 %complete) {
  call void @boxed.retire(ptr %table)
  ret void
}

define internal ptr @boxed.rows(i64 %capacity) {
  %end = getelementptr %boxed.row, ptr null, i64 %capacity
  %bytes = ptrtoint ptr %end to i64
  %rows = call $allocate(i64 %bytes)
  ret ptr %rows
}

define internal ptr @boxed.new(i64 %capacity) {
  %owner = call $allocate(i64 ptrtoint (ptr getelementptr ({%control, %boxed.table}, ptr null, i32 1) to i64))
  %failed = icmp eq ptr %owner, null
  br i1 %failed, label %none, label %reserve
reserve:
  %empty = icmp eq i64 %capacity, 0
  br i1 %empty, label %publish, label %rows
rows:
  %buffer = call ptr @boxed.rows(i64 %capacity)
  %denied = icmp eq ptr %buffer, null
  br i1 %denied, label %abort, label %publish
abort:
  call $free(ptr %owner)
  br label %none
publish:
  %data = phi ptr [null, %reserve], [%buffer, %rows]
  store %control {i32 1, i32 1, i32 1, ptr @boxed.descriptor}, ptr %owner
  %table = getelementptr %control, ptr %owner, i32 1
  %cap = getelementptr %boxed.table, ptr %table, i32 0, i32 2
  store %boxed.table zeroinitializer, ptr %table
  store ptr %data, ptr %table
  store i64 %capacity, ptr %cap
  ret ptr %owner
none:
  ret ptr null
}

define internal void @boxed.publish(ptr %slot, ptr %owner) {
  %payload = ptrtoint ptr %owner to i64
  %value = insertvalue %boxed.value {i64 4, i64 0, i64 0}, i64 %payload, 1
  store %boxed.value %value, ptr %slot
  ret void
}

define internal i64 @boxed.find(ptr %rows, i64 %size, i64 %key) {
  br label %test
test:
  %i = phi i64 [0, %0], [%next, %advance]
  %end = icmp eq i64 %i, %size
  br i1 %end, label %done, label %visit
visit:
  %row = getelementptr %boxed.row, ptr %rows, i64 %i
  %actual = load i64, ptr %row
  %same = icmp eq i64 %actual, %key
  br i1 %same, label %done, label %advance
advance:
  %next = add i64 %i, 1
  br label %test
done:
  ret i64 %i
}

; Until both acquisitions succeed the old table and all its values are untouched.
; Detaching copies values. Growing a unique mixed or shared dynamic transfers them.
define internal void @boxed.relocate(ptr %to, ptr %from, i64 %size, i1 %retain) {
  br label %test
test:
  %i = phi i64 [0, %0], [%next, %advance]
  %end = icmp eq i64 %i, %size
  br i1 %end, label %done, label %visit
visit:
  %source = getelementptr %boxed.row, ptr %from, i64 %i
  %target = getelementptr %boxed.row, ptr %to, i64 %i
  %row = load %boxed.row, ptr %source
  store %boxed.row %row, ptr %target
  br i1 %retain, label %hold, label %advance
hold:
  %value = extractvalue %boxed.row %row, 1
  %owner = call ptr @boxed.owner(%boxed.value %value)
  call void @retain(ptr %owner)
  br label %advance
advance:
  %next = add i64 %i, 1
  br label %test
done:
  ret void
}

; Return an existing Runtime 2 failure word or commit with no fallible operation left.
define internal i64 @boxed.set(ptr %slot, i1 %mixed, i64 %key, %boxed.value %value) {
  %valid = icmp ule i64 %key, 2147483647
  br i1 %valid, label %select, label %bad.key
select:
  %old = load %boxed.value, ptr %slot
  %owner = call ptr @boxed.owner(%boxed.value %old)
  %empty = icmp eq ptr %owner, null
  br i1 %empty, label %bootstrap, label %lookup
bootstrap:
  %tag = extractvalue %boxed.value %old, 0
  %null = icmp eq i64 %tag, 0
  br i1 %null, label %null.binding, label %bad.kind
null.binding:
  br i1 %mixed, label %new, label %bad.dynamic
lookup:
  %old.table = getelementptr %control, ptr %owner, i32 1
  %old.size.slot = getelementptr %boxed.table, ptr %old.table, i32 0, i32 1
  %old.cap.slot = getelementptr %boxed.table, ptr %old.table, i32 0, i32 2
  %old.rows = load ptr, ptr %old.table
  %old.size = load i64, ptr %old.size.slot
  %old.cap = load i64, ptr %old.cap.slot
  %found = call i64 @boxed.find(ptr %old.rows, i64 %old.size, i64 %key)
  %missing = icmp eq i64 %found, %old.size
  %count = load i32, ptr %owner
  %shared = icmp ugt i32 %count, 1
  %detach = and i1 %mixed, %shared
  %full = icmp eq i64 %old.size, %old.cap
  %grow = and i1 %missing, %full
  ; There are at most 2^31 distinct qualified keys, so doubling remains bounded.
  %double = shl i64 %old.cap, 1
  %zero = icmp eq i64 %old.cap, 0
  %next = select i1 %zero, i64 1, i64 %double
  %capacity = select i1 %grow, i64 %next, i64 %old.cap
  br i1 %detach, label %new, label %reuse
new:
  %new.cap = phi i64 [1, %null.binding], [%capacity, %lookup]
  %from = phi ptr [null, %null.binding], [%old.rows, %lookup]
  %length = phi i64 [0, %null.binding], [%old.size, %lookup]
  %index = phi i64 [0, %null.binding], [%found, %lookup]
  %insert = phi i1 [true, %null.binding], [%missing, %lookup]
  %new.owner = call ptr @boxed.new(i64 %new.cap)
  %new.denied = icmp eq ptr %new.owner, null
  br i1 %new.denied, label %bad.alloc, label %clone
clone:
  %new.table = getelementptr %control, ptr %new.owner, i32 1
  %new.rows = load ptr, ptr %new.table
  call void @boxed.relocate(ptr %new.rows, ptr %from, i64 %length, i1 true)
  br label %commit
reuse:
  br i1 %grow, label %reserve, label %commit
reserve:
  %grown = call ptr @boxed.rows(i64 %capacity)
  %grow.denied = icmp eq ptr %grown, null
  br i1 %grow.denied, label %bad.alloc, label %move
move:
  call void @boxed.relocate(ptr %grown, ptr %old.rows, i64 %old.size, i1 false)
  store ptr %grown, ptr %old.table
  store i64 %capacity, ptr %old.cap.slot
  call $free(ptr %old.rows)
  br label %commit
commit:
  %table = phi ptr [%new.table, %clone], [%old.table, %reuse], [%old.table, %move]
  %rows = phi ptr [%new.rows, %clone], [%old.rows, %reuse], [%grown, %move]
  %i = phi i64 [%index, %clone], [%found, %reuse], [%found, %move]
  %added = phi i1 [%insert, %clone], [%missing, %reuse], [%missing, %move]
  %replacement = phi ptr [%new.owner, %clone], [null, %reuse], [null, %move]
  %previous.size = phi i64 [%length, %clone], [%old.size, %reuse], [%old.size, %move]
  %row = getelementptr %boxed.row, ptr %rows, i64 %i
  %entry = getelementptr %boxed.row, ptr %row, i32 0, i32 1
  %new.value.owner = call ptr @boxed.owner(%boxed.value %value)
  call void @retain(ptr %new.value.owner)
  br i1 %added, label %append, label %replace
append:
  store i64 %key, ptr %row
  %count.after = add i64 %previous.size, 1
  br label %put
replace:
  call void @boxed.reset(ptr %entry)
  br label %put
put:
  %final.size = phi i64 [%count.after, %append], [%previous.size, %replace]
  store %boxed.value %value, ptr %entry
  %size.slot = getelementptr %boxed.table, ptr %table, i32 0, i32 1
  store i64 %final.size, ptr %size.slot
  %replaced = icmp ne ptr %replacement, null
  br i1 %replaced, label %publish, label %done
publish:
  call void @boxed.publish(ptr %slot, ptr %replacement)
  call void @release(ptr %owner)
  br label %done
done:
  ret i64 0
bad.alloc:
  ret i64 $allocation_error
bad.key:
  ret i64 $key_error
bad.kind:
  ret i64 $kind_error
bad.dynamic:
  ret i64 $dynamic_error
}

define internal {i64, %boxed.value} @boxed.get(ptr %slot, i64 %key) {
  %valid = icmp ule i64 %key, 2147483647
  br i1 %valid, label %select, label %bad.key
select:
  %value = load %boxed.value, ptr %slot
  %owner = call ptr @boxed.owner(%boxed.value %value)
  %empty = icmp eq ptr %owner, null
  br i1 %empty, label %check.null, label %lookup
check.null:
  %tag = extractvalue %boxed.value %value, 0
  %null = icmp eq i64 %tag, 0
  br i1 %null, label %absent, label %bad.kind
lookup:
  %table = getelementptr %control, ptr %owner, i32 1
  %size.slot = getelementptr %boxed.table, ptr %table, i32 0, i32 1
  %rows = load ptr, ptr %table
  %size = load i64, ptr %size.slot
  %i = call i64 @boxed.find(ptr %rows, i64 %size, i64 %key)
  %missing = icmp eq i64 %i, %size
  br i1 %missing, label %absent, label %read
read:
  %entry = getelementptr %boxed.row, ptr %rows, i64 %i, i32 1
  %item = load %boxed.value, ptr %entry
  %result = insertvalue {i64, %boxed.value} zeroinitializer, %boxed.value %item, 1
  ret {i64, %boxed.value} %result
absent:
  ret {i64, %boxed.value} zeroinitializer
bad.key:
  ret {i64, %boxed.value} {i64 $key_error, %boxed.value zeroinitializer}
bad.kind:
  ret {i64, %boxed.value} {i64 $kind_error, %boxed.value zeroinitializer}
}

define internal i64 @boxed.limit(ptr %slot) {
  %value = load %boxed.value, ptr %slot
  %owner = call ptr @boxed.owner(%boxed.value %value)
  %empty = icmp eq ptr %owner, null
  br i1 %empty, label %invalid, label %read
read:
  %table = getelementptr %control, ptr %owner, i32 1
  %size.slot = getelementptr %boxed.table, ptr %table, i32 0, i32 1
  %size = load i64, ptr %size.slot
  ret i64 %size
invalid:
  ret i64 -1
}

define internal i64 @boxed.next(ptr %slot, ptr %position, i64 %limit, ptr %value.out, ptr %key.out) {
  %value = load %boxed.value, ptr %slot
  %owner = call ptr @boxed.owner(%boxed.value %value)
  %empty = icmp eq ptr %owner, null
  br i1 %empty, label %invalid, label %test
test:
  %table = getelementptr %control, ptr %owner, i32 1
  %size.slot = getelementptr %boxed.table, ptr %table, i32 0, i32 1
  %size = load i64, ptr %size.slot
  %i = load i64, ptr %position
  %under.bound = icmp ult i64 %i, %limit
  %under.size = icmp ult i64 %i, %size
  %reached = and i1 %under.bound, %under.size
  br i1 %reached, label %read, label %done
read:
  %rows = load ptr, ptr %table
  %row = getelementptr %boxed.row, ptr %rows, i64 %i
  %key = load i64, ptr %row
  %entry = getelementptr %boxed.row, ptr %row, i32 0, i32 1
  %next = add i64 %i, 1
  store i64 %next, ptr %position
  call void @boxed.assign(ptr %value.out, ptr %entry)
  %keyed = icmp ne ptr %key.out, null
  br i1 %keyed, label %deliver.key, label %ready
deliver.key:
  call void @boxed.reset(ptr %key.out)
  %key.value = insertvalue %boxed.value {i64 2, i64 0, i64 0}, i64 %key, 1
  store %boxed.value %key.value, ptr %key.out
  br label %ready
ready:
  ret i64 1
done:
  ret i64 0
invalid:
  ret i64 -1
}

define internal i64 @boxed.clear(ptr %slot, i1 %mixed) {
  %value = load %boxed.value, ptr %slot
  %owner = call ptr @boxed.owner(%boxed.value %value)
  %empty = icmp eq ptr %owner, null
  br i1 %empty, label %invalid, label %select
select:
  %count = load i32, ptr %owner
  %shared = icmp ugt i32 %count, 1
  %detach = and i1 %mixed, %shared
  br i1 %detach, label %prepare, label %in.place
prepare:
  %new = call ptr @boxed.new(i64 0)
  %denied = icmp eq ptr %new, null
  br i1 %denied, label %failed, label %publish
publish:
  call void @boxed.publish(ptr %slot, ptr %new)
  call void @release(ptr %owner)
  ret i64 0
in.place:
  %table = getelementptr %control, ptr %owner, i32 1
  call void @boxed.retire(ptr %table)
  ret i64 0
invalid:
  ret i64 $kind_error
failed:
  ret i64 $allocation_error
}

IR;
	}
}
