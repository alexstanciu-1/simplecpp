<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Proof shared by trusted sparse units of one isolated compilation generation.
 * Stage 3 M12 verify header offsets and row layouts once per generation and retain the exact approved units.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::VERIFICATION, Responsibility::ABI)]
#[MigrationPending('M12')]
final class llvm2_sparse_scope
{
	/** @var array<int,structured_unit> Shared-owning verified units for this private emission. */
	private array $units;
	public private(set) bool $managed_rows = false;

	/** @param array<string,structured_unit> $units All lowered units of the private generation. */
	public function __construct(array $units, bool $archive = false)
	{
		if ([sparse_header::DATA, sparse_header::CONTROLS, sparse_header::LIVE, sparse_header::LIMIT] !== [0, 8, 16, 20]) {
			throw new \LogicException('Unqualified Runtime 2 sparse header');
		}
		$records /** array<string,lowered_layout> */ = [];
		$this->units = [];
		foreach ($units as $unit) {
			$this->units[spl_object_id($unit)] = $unit;
			$records += $unit->provider_layouts;
			foreach ($archive ? $unit->symbols : [] as $symbol) {
				if ($symbol instanceof structured_function_symbol && $symbol->body !== null) $records += $symbol->body->layouts;
			}
		}
		$verified = false;
		foreach ($records as $layout) foreach (array_keys($layout->sequence_elements) as $name) {
			if (!$layout->sparse_field($name)) continue;
			$entry = $records[$layout->buffer_slot($name)] ?? null;
			$managed_pair = !$archive && $entry?->managed_value && in_array($entry->fields,
				[['key'=>'string', 'value'=>'string'], ['key'=>'i64', 'value'=>'string']], true);
			$word_pair = $entry && array_values($entry->fields) === ['i64', 'i64'] && !$entry->managed_value;
			if ((!$managed_pair && !$word_pair) || $entry->provider || $entry->subobject_drops || $entry->union_words || $entry->active_cases) {
				throw new \RuntimeException('Unqualified Runtime 2 sparse product');
			}
			$this->managed_rows = $this->managed_rows || $managed_pair;
			if (($archive || $managed_pair) && ($name !== 'slots' || $layout->fields !== ['slots'=>'sequence', 'plan'=>'sequence']
				|| $layout->sparse_field('plan') || $layout->buffer_slot('plan') !== 'i64' || $layout->subobject_drops
				|| sequence_header::compact->size() !== 16 || ($archive && $entry->fields !== ['key'=>'i64', 'value'=>'i64']))) {
				throw new \RuntimeException($archive ? 'Unqualified Runtime 2 sparse archive owner' : 'Unqualified Runtime 2 managed sparse source owner');
			}
			$verified = true;
		}
		if (!$verified) throw new \RuntimeException('Missing concrete Runtime 2 sparse product');
	}

	public function includes(structured_unit $unit): bool
	{
		return ($this->units[spl_object_id($unit)] ?? null) === $unit;
	}
}

/**
 * Checked physical sparse operations for verified source and archive layouts.
 * Stage 3 M12 preserve occupancy and bounds checks when sharing leaf emission across verified sparse layouts.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::LLVM_TYPES, Responsibility::LLVM_INSTRUCTIONS, Responsibility::LLVM_CONTROL)]
#[MigrationPending('M12')]
trait Llvm2_Sparse
{
	private const string SPARSE = '{ptr, ptr, i32, i32}';

	/** Preserve the common plan's current bounds, original occupancy and checked component projection. */
	private function sparse_leaf(collection_leaf $step, string $id): string
	{
		$this->sparse_storage();
		$p = self::operand($step->receiver);
		$i = self::operand($step->index);
		$out = $step->output === null ? '' : self::operand($step->output);
		$header = self::SPARSE;
		if ($step->op === 'sparse_word') return "  $id.word = load i64, ptr $p, align 1\n  store i64 $id.word, ptr $out\n";
		$index = $step->op === 'sparse_count' ? 2 : 3;
		$text = "  $id.lp = getelementptr $header, ptr $p, i32 0, i32 $index\n"
			. "  $id.n = load i32, ptr $id.lp\n  $id.limit = zext i32 $id.n to i64\n";
		if ($step->op === 'sparse_count' || $step->op === 'sparse_capacity') return $text . "  store i64 $id.limit, ptr $out\n";
		if ($step->op === 'sparse_masks') {
			$tag = "$id.needle";
			$text .= "  $tag = load i64, ptr " . self::operand($step->input) . "\n";
			$error = 'buffer_index_out_of_range';
			return $text . "  $id.start = icmp ule i64 $i, $id.limit\n"
				. "  $id.tag = icmp ult i64 $tag, 128\n  $id.nonempty = icmp ne i64 $id.limit, 0\n"
				. "  $id.range = and i1 $id.nonempty, $id.start\n  $id.valid = and i1 $id.range, $id.tag\n"
				. $this->checked("$id.valid", $error)
				. "  $id.mask = call i64 @sparse.masks(ptr $p, i64 $i, i64 $tag)\n  store i64 $id.mask, ptr $out\n";
		}
		$text .= "  $id.valid = icmp ult i64 $i, $id.limit\n" . $this->checked("$id.valid", 'buffer_index_out_of_range')
			. "  $id.cp = getelementptr $header, ptr $p, i32 0, i32 1\n  $id.ctrl = load ptr, ptr $id.cp\n"
			. "  $id.byte.ptr = getelementptr i8, ptr $id.ctrl, i64 $i\n  $id.byte = load i8, ptr $id.byte.ptr\n";
		if ($step->op === 'sparse_control') return $text . "  $id.control = zext i8 $id.byte to i64\n  store i64 $id.control, ptr $out\n";
		if ($step->op !== 'sparse_slot') throw new \LogicException("Unknown sparse read $step->op");
		$empty = sparse_header::EMPTY;
		$text .= "  $id.live = icmp ult i8 $id.byte, $empty\n" . $this->checked("$id.live", 'buffer_index_out_of_range')
			. "  $id.data = load ptr, ptr $p\n";
		$member = $step->member ?? 0;
		if (!in_array($member, [0, 1], true)) throw new \LogicException('Unqualified sparse projection');
		if ($this->trusted_sparse->managed_rows) {
			$context = $this->sparse_projection($step->buffer);
			return $text . self::address("$id.row", "$id.data", $i, $context, 0)
				. "  $id.member = call %member @sparse.member(ptr $context, i64 $member)\n"
				. "  $id.offset = extractvalue %member $id.member, 0\n"
				. "  %{$step->slot->name} = getelementptr i8, ptr $id.row, i64 $id.offset\n";
		}
		return $text . "  $id.row = getelementptr [2 x i64], ptr $id.data, i64 $i\n"
			. "  %{$step->slot->name} = getelementptr [2 x i64], ptr $id.row, i32 0, i32 $member\n";
	}

	/** Call the checked leaf after all inputs have been evaluated by common lowering. */
	private function sparse_mutation(sparse_mutation $step, string $id): string
	{
		$this->sparse_storage();
		$args = array_map(self::operand(...), $step->args);
		$out = self::operand($step->out);
		$owner = $args[0];
		$ctx = $this->trusted_sparse->managed_rows ? 'ptr ' . $this->sparse_projection($step->layout) . ', ' : '';
		$text = match ($step->name) {
			'sparse_insert' => count($step->fields) === 2 ? "  $id = call i64 @sparse.insert({$ctx}ptr $owner, i64 {$args[1]}, i64 {$args[2]}, ptr "
				. self::operand($step->fields[0]) . ', ptr ' . self::operand($step->fields[1]) . ")\n" : throw new \LogicException('Unqualified sparse insert'),
			'sparse_erase' => "  $id = call i64 @sparse.erase({$ctx}ptr $owner, i64 {$args[1]})\n",
			'sparse_relocate' => "  $id = call i64 @sparse.relocate({$ctx}ptr $owner, ptr {$args[1]})\n",
			'sparse_retire' => "  call void @sparse." . ((string)$args[1] === '0' ? 'clear' : 'drop') . "({$ctx}ptr $owner)\n  $id = add i64 0, 0\n",
			'replace_live' => $this->replace_sparse_member($id, $ctx, $owner, $args[1], $step->member),
			default => throw new \LogicException("Unknown sparse mutation $step->name"),
		};
		$this->builtin_error_helper();
		$label = substr($id, 1);
		$oom = self::diagnostic('allocation_failed');
		return $text . "  $id.ok = icmp eq i64 $id, 0\n  br i1 $id.ok, label %$label.done, label %$label.fail\n$label.fail:\n"
			. "  $id.allocation = icmp eq i64 $id, $oom\n  br i1 $id.allocation, label %$label.forward, label %$label.exception\n$label.exception:\n"
			. "  $id.code = lshr i64 $id, 2\n  $id.error = call i64 @builtin.error(i64 $id.code)\n  br label %$label.forward\n$label.forward:\n"
			. "  $id.state = phi i64 [$id, %$label.fail], [$id.error, %$label.exception]\n"
			. $this->propagate("$id.state") . "$label.done:\n  store i64 1, ptr $out\n";
	}

	/** Published sparse methods already receive the entry descriptor in their shared signature. */
	private function sparse_projection(?string $projection): string
	{
		if ($projection === null || !isset($this->function->signature->shared?->projections()[$projection])) {
			throw new \LogicException('Missing prepared sparse layout projection');
		}
		return "%$projection";
	}

	/** Concrete copy and drop use the verified entry type bound to the sparse slot. */
	private function sparse_context(?string $slot): string
	{
		if (!$this->trusted_sparse->managed_rows) return '';
		if ($slot === null) throw new \LogicException('Missing concrete sparse entry layout');
		return 'ptr ' . $this->physical_descriptor(lowered_descriptor::range(compact_buffer::provider($slot))) . ', ';
	}

	private function replace_sparse_member(string $id, string $ctx, string $target, string $source, ?int $member): string
	{
		if ($member === null) throw new \LogicException('Unqualified sparse replacement');
		if ($ctx !== '') return "  $id = call i64 @sparse.replace({$ctx}ptr $target, ptr $source, i64 $member)\n";
		return "  $id.word = load i64, ptr $source, align 1\n  store i64 $id.word, ptr $target, align 1\n"
			. "  $id = add i64 0, 0\n";
	}

	/** Preserve the caller's destination when copying a sparse owner fails. */
	private function sparse_status(string $id, string $call): string
	{
		$done = substr($id, 1);
		return "  $id = $call\n  $id.ok = icmp eq i64 $id, 0\n  br i1 $id.ok, label %$done.done, label %$done.fail\n$done.fail:\n"
			. $this->propagate($id) . "$done.done:\n";
	}

	/** Use ordinary record-field and Element callbacks for the qualified source rows. */
	private function sparse_managed_elements(string $oom, int $empty): void
	{
		$this->descriptor_types();
		$this->globals['sparse.managed.elements'] = <<<IR
define internal void @sparse.reset_controls(ptr %ctrl, i64 %limit) {
  %bytes = add i64 %limit, 16
  call void @llvm.memset.p0.i64(ptr %ctrl, i8 $empty, i64 %bytes, i1 false)
  %sentinel = getelementptr i8, ptr %ctrl, i64 %limit
  store i8 255, ptr %sentinel
  ret void
}
define internal %member @sparse.member(ptr %layout, i64 %index) {
  %table = getelementptr %physical, ptr %layout, i32 0, i32 6
  %fields = load ptr, ptr %table
  %slot = getelementptr %member, ptr %fields, i64 %index
  %field = load %member, ptr %slot
  ret %member %field
}
define internal i1 @sparse.acquire_member(ptr %layout, ptr %row, ptr %source, i64 %index) {
  %field = call %member @sparse.member(ptr %layout, i64 %index)
  %offset = extractvalue %member %field, 0
  %child = extractvalue %member %field, 1
  %target = getelementptr i8, ptr %row, i64 %offset
  %entry = getelementptr %physical, ptr %child, i32 0, i32 2
  %acquire = load ptr, ptr %entry
  %ok = call i1 %acquire(ptr %child, ptr %target, ptr %source, i64 1)
  ret i1 %ok
}
define internal i64 @sparse.replace(ptr %layout, ptr %target, ptr %source, i64 %index) {
  %field = call %member @sparse.member(ptr %layout, i64 %index)
  %child = extractvalue %member %field, 1
  %entry = getelementptr %physical, ptr %child, i32 0, i32 4
  %replace = load ptr, ptr %entry
  %ok = call i1 %replace(ptr %child, ptr %target, ptr %source)
  %status = select i1 %ok, i64 0, i64 $oom
  ret i64 %status
}
define internal void @sparse.retire_rows(ptr %layout, ptr %data, ptr %ctrl, i64 %limit) {
entry:
  %stride = load i64, ptr %layout
  %retire.entry = getelementptr %physical, ptr %layout, i32 0, i32 3
  %retire = load ptr, ptr %retire.entry
  br label %walk
walk:
  %left = phi i64 [%limit, %entry], [%i, %next]
  %done = icmp eq i64 %left, 0
  br i1 %done, label %finish, label %slot
slot:
  %i = sub nuw i64 %left, 1
  %code = getelementptr i8, ptr %ctrl, i64 %i
  %tag = load i8, ptr %code
  %active = icmp ult i8 %tag, $empty
  br i1 %active, label %drop, label %next
drop:
  call void @sparse.mark(ptr %ctrl, i64 %limit, i64 %i, i8 $empty)
  %offset = mul nuw i64 %i, %stride
  %row = getelementptr i8, ptr %data, i64 %offset
  call void %retire(ptr %layout, ptr %row, i64 1)
  br label %next
next:
  br label %walk
finish:
  ret void
}

IR;
	}

	/** Bind the already qualified LP64 header and retirement helpers in the current unit. */
	private function sparse_storage(): void
	{
		if ($this->trusted_sparse === null) throw new \RuntimeException('Runtime 2 sparse storage is unavailable in this unit');
		if (isset($this->globals['sparse'])) return;
		$header = self::SPARSE;
		$allocate = $this->external('allocate');
		$release = $this->external('release');
		$invalid = self::diagnostic('buffer_index_out_of_range');
		$bounds = self::diagnostic('buffer_capacity_out_of_range');
		$oom = self::diagnostic('allocation_failed');
		$empty = sparse_header::EMPTY;
		$tombstone = sparse_header::DELETED;
		$managed = $this->trusted_sparse->managed_rows;
		$ctx = $managed ? 'ptr %layout, ' : '';
		$width = $managed ? '%stride' : '16';
		$allocate_width = $managed ? "  %stride = load i64, ptr %layout\n" : '';
		$reset_controls = $managed ? "  call void @sparse.reset_controls(ptr %ctrl, i64 %limit)\n" : <<<IR
  %bytes = add i64 %limit, 16
  call void @llvm.memset.p0.i64(ptr %ctrl, i8 $empty, i64 %bytes, i1 false)
  %sentinel = getelementptr i8, ptr %ctrl, i64 %limit
  store i8 255, ptr %sentinel

IR;
		$initialize_owner = $managed ? "  %live = getelementptr $header, ptr %out, i32 0, i32 2\n"
			. "  store i32 0, ptr %live\n$reset_controls" : "  call void @sparse.clear(ptr %out)\n";
		$clear_rows = $managed ? "  %rows = load ptr, ptr %owner\n  call void @sparse.retire_rows(ptr %layout, ptr %rows, ptr %ctrl, i64 %limit)\n" : '';
		$detach_limit = $managed ? "  %lp = getelementptr $header, ptr %owner, i32 0, i32 3\n"
			. "  %n = load i32, ptr %lp\n  %limit = zext i32 %n to i64\n" : '';
		$drop_rows = $managed ? "  call void @sparse.retire_rows(ptr %layout, ptr %rows, ptr %ctrl, i64 %limit)\n" : '';
		$insert = $managed ? <<<IR
  %stride = load i64, ptr %layout
  %offset = mul nuw i64 %index, %stride
  %row = getelementptr i8, ptr %data, i64 %offset
  %key.ok = call i1 @sparse.acquire_member(ptr %layout, ptr %row, ptr %key, i64 0)
  br i1 %key.ok, label %value.copy, label %failed
value.copy:
  %value.ok = call i1 @sparse.acquire_member(ptr %layout, ptr %row, ptr %value, i64 1)
  br i1 %value.ok, label %publish.row, label %rollback
rollback:
  call void @compound.fields(ptr %layout, ptr %row, i64 1, i1 false, i1 false)
  br label %failed
failed:
  ret i64 $oom
publish.row:

IR : <<<'IR'
  %row = getelementptr [2 x i64], ptr %data, i64 %index
  %into = getelementptr i64, ptr %row, i64 1
  %k = load i64, ptr %key, align 1
  %v = load i64, ptr %value, align 1
  store i64 %k, ptr %row
  store i64 %v, ptr %into

IR;
		$erase_row = $managed ? <<<IR
  %stride = load i64, ptr %layout
  %data = load ptr, ptr %owner
  %offset = mul nuw i64 %index, %stride
  %row = getelementptr i8, ptr %data, i64 %offset
  %retire.entry = getelementptr %physical, ptr %layout, i32 0, i32 3
  %retire = load ptr, ptr %retire.entry
  call void %retire(ptr %layout, ptr %row, i64 1)

IR : '';
		if ($managed) {
			$this->compound_ops();
			$this->sparse_managed_elements($oom, $empty);
		}
		$this->globals['memcpy'] = "declare void @llvm.memcpy.p0.p0.i64(ptr, ptr, i64, i1 immarg)\n";
		$this->globals['memset'] = "declare void @llvm.memset.p0.i64(ptr, i8, i64, i1 immarg)\n";
		$this->globals['sparse'] = <<<IR
define internal void @sparse.clear({$ctx}ptr %owner) {
entry:
  %cp = getelementptr $header, ptr %owner, i32 0, i32 1
  %np = getelementptr $header, ptr %owner, i32 0, i32 2
  %lp = getelementptr $header, ptr %owner, i32 0, i32 3
  %ctrl = load ptr, ptr %cp
  %n = load i32, ptr %lp
  %exists = icmp ne i32 %n, 0
  br i1 %exists, label %reset, label %done
reset:
  %limit = zext i32 %n to i64
{$clear_rows}{$reset_controls}  store i32 0, ptr %np
  br label %done
done:
  ret void
}
define internal void @sparse.drop({$ctx}ptr %owner) {
  %cp = getelementptr $header, ptr %owner, i32 0, i32 1
  %ctrl = load ptr, ptr %cp
  %rows = load ptr, ptr %owner
{$detach_limit}  store $header zeroinitializer, ptr %owner
{$drop_rows}  call $release(ptr %rows)
  call $release(ptr %ctrl)
  ret void
}
define internal i64 @sparse.allocate({$ctx}ptr %out, i64 %limit) {
entry:
  %minimum = icmp uge i64 %limit, 15
  %maximum = icmp ule i64 %limit, 4294967295
  %valid = and i1 %minimum, %maximum
  br i1 %valid, label %alloc.controls, label %invalid
invalid:
  ret i64 $bounds
alloc.controls:
  %ctl.bytes = add i64 %limit, 16
  %ctrl = call $allocate(i64 %ctl.bytes)
  %empty = icmp eq ptr %ctrl, null
  br i1 %empty, label %failed, label %alloc.rows
alloc.rows:
{$allocate_width}  %row.bytes = mul i64 %limit, $width
  %rows = call $allocate(i64 %row.bytes)
  %absent = icmp eq ptr %rows, null
  br i1 %absent, label %rollback, label %publish
rollback:
  call $release(ptr %ctrl)
  br label %failed
failed:
  ret i64 $oom
publish:
  %ctl = getelementptr $header, ptr %out, i32 0, i32 1
  %lp = getelementptr $header, ptr %out, i32 0, i32 3
  %n = trunc i64 %limit to i32
  store ptr %rows, ptr %out
  store ptr %ctrl, ptr %ctl
  store i32 %n, ptr %lp
{$initialize_owner}  ret i64 0
}
define internal void @sparse.mark(ptr %ctrl, i64 %limit, i64 %index, i8 %tag) {
entry:
  %p = getelementptr i8, ptr %ctrl, i64 %index
  store i8 %tag, ptr %p
  %mirror = icmp ult i64 %index, 15
  br i1 %mirror, label %write, label %done
write:
  %first = add i64 %limit, 1
  %n = add i64 %first, %index
  %tail = getelementptr i8, ptr %ctrl, i64 %n
  store i8 %tag, ptr %tail
  br label %done
done:
  ret void
}
define internal i64 @sparse.masks(ptr %owner, i64 %start, i64 %tag) {
entry:
  %cp = getelementptr $header, ptr %owner, i32 0, i32 1
  %ctrl = load ptr, ptr %cp
  %group = getelementptr i8, ptr %ctrl, i64 %start
  %key = trunc i64 %tag to i8
  br label %lane
lane:
  %i = phi i64 [0, %entry], [%next, %lane]
  %acc = phi i64 [0, %entry], [%result, %lane]
  %p = getelementptr i8, ptr %group, i64 %i
  %code = load i8, ptr %p
  %hit = icmp eq i8 %code, %key
  %empty = icmp eq i8 %code, $empty
  %deleted = icmp eq i8 %code, $tombstone
  %live = icmp ult i8 %code, $empty
  %bit = shl i64 1, %i
  %e = shl i64 %bit, 16
  %d = shl i64 %bit, 32
  %l = shl i64 %bit, 48
  %a = select i1 %hit, i64 %bit, i64 0
  %b = select i1 %empty, i64 %e, i64 0
  %c = select i1 %deleted, i64 %d, i64 0
  %f = select i1 %live, i64 %l, i64 0
  %ab = or i64 %a, %b
  %cf = or i64 %c, %f
  %row = or i64 %ab, %cf
  %result = or i64 %acc, %row
  %next = add i64 %i, 1
  %finished = icmp eq i64 %next, 16
  br i1 %finished, label %done, label %lane
done:
  ret i64 %result
}
define internal i64 @sparse.insert({$ctx}ptr %owner, i64 %index, i64 %tag, ptr %key, ptr %value) {
entry:
  %lp = getelementptr $header, ptr %owner, i32 0, i32 3
  %n = load i32, ptr %lp
  %limit = zext i32 %n to i64
  %in = icmp ult i64 %index, %limit
  %tag.valid = icmp ult i64 %tag, 128
  %valid = and i1 %in, %tag.valid
  br i1 %valid, label %check, label %invalid
check:
  %cp = getelementptr $header, ptr %owner, i32 0, i32 1
  %ctrl = load ptr, ptr %cp
  %p = getelementptr i8, ptr %ctrl, i64 %index
  %code = load i8, ptr %p
  %vacant = icmp uge i8 %code, $empty
  br i1 %vacant, label %write, label %invalid
invalid:
  ret i64 $invalid
write:
  %data = load ptr, ptr %owner
{$insert}  %byte = trunc i64 %tag to i8
  call void @sparse.mark(ptr %ctrl, i64 %limit, i64 %index, i8 %byte)
  %np = getelementptr $header, ptr %owner, i32 0, i32 2
  %count = load i32, ptr %np
  %next = add i32 %count, 1
  store i32 %next, ptr %np
  ret i64 0
}
define internal i64 @sparse.erase({$ctx}ptr %owner, i64 %index) {
entry:
  %lp = getelementptr $header, ptr %owner, i32 0, i32 3
  %n = load i32, ptr %lp
  %limit = zext i32 %n to i64
  %in = icmp ult i64 %index, %limit
  br i1 %in, label %check, label %invalid
check:
  %cp = getelementptr $header, ptr %owner, i32 0, i32 1
  %ctrl = load ptr, ptr %cp
  %p = getelementptr i8, ptr %ctrl, i64 %index
  %code = load i8, ptr %p
  %live = icmp ult i8 %code, $empty
  br i1 %live, label %erase, label %invalid
invalid:
  ret i64 $invalid
erase:
  call void @sparse.mark(ptr %ctrl, i64 %limit, i64 %index, i8 $tombstone)
  %np = getelementptr $header, ptr %owner, i32 0, i32 2
  %count = load i32, ptr %np
  %next = sub i32 %count, 1
  store i32 %next, ptr %np
{$erase_row}  ret i64 0
}

IR;
		$this->sparse_transfer_helpers($allocate, $release, $invalid, $bounds, $oom);
	}

	/** Build and validate a replacement before moving an initialized owner. */
	private function sparse_transfer_helpers(string $allocate, string $release, string $invalid, string $bounds, string $oom): void
	{
		$header = self::SPARSE;
		$empty = sparse_header::EMPTY;
		$managed = $this->trusted_sparse->managed_rows;
		$ctx = $managed ? 'ptr %layout, ' : '';
		$copy_shape = <<<IR
  %count = add i64 %limit, 16
  call void @llvm.memcpy.p0.p0.i64(ptr %nctrl, ptr %sctrl, i64 %count, i1 false)
  %snp = getelementptr $header, ptr %src, i32 0, i32 2
  %live = load i32, ptr %snp
  %nnp = getelementptr $header, ptr %next, i32 0, i32 2
  store i32 %live, ptr %nnp

IR;
		$prepare_copy = $managed ? "  %stride = load i64, ptr %layout\n"
			. "  %acquire.entry = getelementptr %physical, ptr %layout, i32 0, i32 2\n"
			. "  %acquire = load ptr, ptr %acquire.entry\n" : $copy_shape;
		$copy_target = $managed ? 'copy.commit' : 'publish';
		$finish_copy = $managed ? "copy.commit:\n$copy_shape  br label %publish\n" : '';
		$copy_entry = $managed ? <<<IR
  %offset = mul nuw i64 %i, %stride
  %from = getelementptr i8, ptr %sdata, i64 %offset
  %to = getelementptr i8, ptr %ndata, i64 %offset
  %copied = call i1 %acquire(ptr %layout, ptr %to, ptr %from, i64 1)
  br i1 %copied, label %mark, label %rollback
rollback:
  call void @sparse.drop(ptr %layout, ptr %next)
  ret i64 $oom
mark:
  call void @sparse.mark(ptr %nctrl, i64 %limit, i64 %i, i8 %tag)

IR : <<<'IR'
  %from = getelementptr [2 x i64], ptr %sdata, i64 %i
  %to = getelementptr [2 x i64], ptr %ndata, i64 %i
  call void @llvm.memcpy.p0.p0.i64(ptr %to, ptr %from, i64 16, i1 false)

IR;
		$relocate_width = $managed ? "  %stride = load i64, ptr %layout\n" : '';
		$relocate_entry = $managed ? <<<'IR'
  %old.offset = mul nuw i64 %old.slot, %stride
  %new.offset = mul nuw i64 %j, %stride
  %from = getelementptr i8, ptr %old.data, i64 %old.offset
  %to = getelementptr i8, ptr %new.data, i64 %new.offset
  call void @llvm.memcpy.p0.p0.i64(ptr %to, ptr %from, i64 %stride, i1 false)

IR : <<<'IR'
  %from = getelementptr [2 x i64], ptr %old.data, i64 %old.slot
  %to = getelementptr [2 x i64], ptr %new.data, i64 %j
  call void @llvm.memcpy.p0.p0.i64(ptr %to, ptr %from, i64 16, i1 false)

IR;
		// Once every live row has moved, release the detached allocation as raw storage.
		$relocate_publish = $managed ? <<<IR
  %replacement = load $header, ptr %next
  store $header %replacement, ptr %owner
  call $release(ptr %old.data)
  call $release(ptr %ctrl)

IR : "  call void @sparse.move(ptr %owner, ptr %next)\n";
		$this->globals['sparse.transfer'] = <<<IR
define internal void @sparse.move({$ctx}ptr %dst, ptr %src) {
entry:
  %same = icmp eq ptr %dst, %src
  br i1 %same, label %done, label %transfer
transfer:
  call void @sparse.drop({$ctx}ptr %dst)
  %value = load $header, ptr %src
  store $header zeroinitializer, ptr %src
  store $header %value, ptr %dst
  br label %done
done:
  ret void
}
define internal i64 @sparse.copy({$ctx}ptr %dst, ptr %src) {
entry:
  %next = alloca $header, align 8
  store $header zeroinitializer, ptr %next
  %same = icmp eq ptr %dst, %src
  br i1 %same, label %done, label %test
test:
  %slp = getelementptr $header, ptr %src, i32 0, i32 3
  %n = load i32, ptr %slp
  %limit = zext i32 %n to i64
  %empty = icmp eq i64 %limit, 0
  br i1 %empty, label %publish, label %allocate
allocate:
  %status = call i64 @sparse.allocate({$ctx}ptr %next, i64 %limit)
  %ok = icmp eq i64 %status, 0
  br i1 %ok, label %start, label %failed
failed:
  ret i64 %status
start:
  %scp = getelementptr $header, ptr %src, i32 0, i32 1
  %sctrl = load ptr, ptr %scp
  %ncp = getelementptr $header, ptr %next, i32 0, i32 1
  %nctrl = load ptr, ptr %ncp
  %sdata = load ptr, ptr %src
  %ndata = load ptr, ptr %next
{$prepare_copy}  br label %loop
loop:
  %i = phi i64 [0, %start], [%after, %advance]
  %cell = getelementptr i8, ptr %sctrl, i64 %i
  %tag = load i8, ptr %cell
  %active = icmp ult i8 %tag, $empty
  br i1 %active, label %copy, label %advance
copy:
{$copy_entry}  br label %advance
advance:
  %after = add i64 %i, 1
  %finished = icmp eq i64 %after, %limit
  br i1 %finished, label %$copy_target, label %loop
{$finish_copy}publish:
  call void @sparse.move({$ctx}ptr %dst, ptr %next)
  br label %done
done:
  ret i64 0
}
define internal i64 @sparse.relocate({$ctx}ptr %owner, ptr %plan) {
entry:
  %next = alloca $header, align 8
  store $header zeroinitializer, ptr %next
  %pnp = getelementptr {ptr,i32,i32}, ptr %plan, i32 0, i32 1
  %plp = getelementptr {ptr,i32,i32}, ptr %plan, i32 0, i32 2
  %onp = getelementptr $header, ptr %owner, i32 0, i32 2
  %olp = getelementptr $header, ptr %owner, i32 0, i32 3
  %pn = load i32, ptr %pnp
  %pcap = load i32, ptr %plp
  %live = load i32, ptr %onp
  %old = load i32, ptr %olp
  %fits = icmp ule i32 %pn, %pcap
  %enough = icmp uge i32 %pn, %live
  %minimum = icmp uge i32 %pn, 15
  %limited = and i1 %fits, %enough
  %dimension = and i1 %limited, %minimum
  br i1 %dimension, label %prepare, label %bad.bounds
bad.bounds:
  ret i64 $bounds
prepare:
  %before = zext i32 %old to i64
  %rounded = add i64 %before, 7
  %bytes = lshr i64 %rounded, 3
  %size = add i64 %bytes, 1
  %seen = call $allocate(i64 %size)
  %oom = icmp eq ptr %seen, null
  br i1 %oom, label %bad.alloc, label %start
bad.alloc:
  ret i64 $oom
start:
  call void @llvm.memset.p0.i64(ptr %seen, i8 0, i64 %size, i1 false)
  %limit = zext i32 %pn to i64
  %items = load ptr, ptr %plan
  %ocp = getelementptr $header, ptr %owner, i32 0, i32 1
  %ctrl = load ptr, ptr %ocp
  br label %validate
validate:
  %i = phi i64 [0, %start], [%after, %advance]
  %count = phi i32 [0, %start], [%count.next, %advance]
  %item = getelementptr i64, ptr %items, i64 %i
  %word = load i64, ptr %item
  %vacant = icmp eq i64 %word, 0
  br i1 %vacant, label %advance, label %range
range:
  %source = sub i64 %word, 1
  %in = icmp ult i64 %source, %before
  br i1 %in, label %control, label %bad.plan
control:
  %ctl = getelementptr i8, ptr %ctrl, i64 %source
  %tag = load i8, ptr %ctl
  %occupied = icmp ult i8 %tag, $empty
  br i1 %occupied, label %unique, label %bad.plan
unique:
  %offset = lshr i64 %source, 3
  %bit.num = and i64 %source, 7
  %shift = trunc i64 %bit.num to i8
  %bit = shl i8 1, %shift
  %p = getelementptr i8, ptr %seen, i64 %offset
  %previous = load i8, ptr %p
  %hit = and i8 %previous, %bit
  %first = icmp eq i8 %hit, 0
  br i1 %first, label %remember, label %bad.plan
remember:
  %fresh = or i8 %previous, %bit
  store i8 %fresh, ptr %p
  %added = add i32 %count, 1
  br label %advance
advance:
  %count.next = phi i32 [%count, %validate], [%added, %remember]
  %after = add i64 %i, 1
  %finished = icmp eq i64 %after, %limit
  br i1 %finished, label %complete, label %validate
complete:
  %all = icmp eq i32 %count.next, %live
  br i1 %all, label %allocate, label %bad.plan
bad.plan:
  call $release(ptr %seen)
  ret i64 $invalid
allocate:
  call $release(ptr %seen)
  %status = call i64 @sparse.allocate({$ctx}ptr %next, i64 %limit)
  %ok = icmp eq i64 %status, 0
  br i1 %ok, label %ready, label %allocation
allocation:
  ret i64 %status
ready:
  %ncp = getelementptr $header, ptr %next, i32 0, i32 1
  %nctrl = load ptr, ptr %ncp
  %old.data = load ptr, ptr %owner
  %new.data = load ptr, ptr %next
{$relocate_width}  %nnp = getelementptr $header, ptr %next, i32 0, i32 2
  store i32 %live, ptr %nnp
  br label %relocate
relocate:
  %j = phi i64 [0, %ready], [%j.next, %step]
  %which = getelementptr i64, ptr %items, i64 %j
  %old.word = load i64, ptr %which
  %unused = icmp eq i64 %old.word, 0
  br i1 %unused, label %step, label %transfer
transfer:
  %old.slot = sub i64 %old.word, 1
  %old.ctrl = getelementptr i8, ptr %ctrl, i64 %old.slot
  %byte = load i8, ptr %old.ctrl
{$relocate_entry}  call void @sparse.mark(ptr %nctrl, i64 %limit, i64 %j, i8 %byte)
  br label %step
step:
  %j.next = add i64 %j, 1
  %done = icmp eq i64 %j.next, %limit
  br i1 %done, label %publish, label %relocate
publish:
{$relocate_publish}  ret i64 0
}

IR;
	}
}
