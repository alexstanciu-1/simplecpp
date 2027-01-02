<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Borrow packed boxed rows during a synchronous diagnostic.
 * Stage 3 M15 keep diagnostic row borrows within the synchronous visit.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::ABI, Responsibility::LLVM_INSTRUCTIONS)]
#[MigrationPending('M15')]
trait Llvm2_Dump_Box
{
	/** Observe a borrowed packed value without staging another owner. */
	private function dump_box(string $family, string $source, int|string $depth, string $id): string
	{
		if ($this->archive || !inline_box_type_definition::has_private_packed_history()) {
			throw new \RuntimeException('Unavailable in runtime_2: packed boxed Result diagnostics require an application unit');
		}
		$this->dump_box_helpers();
		$dynamic = $family === 'dynamic' ? 'true' : 'false';
		return $this->dump_call_status("@dump.box(ptr $source, i64 $depth, i1 $dynamic, ptr null)", $id);
	}

	private function dump_call_status(string $call, string $id): string
	{
		$label = substr($id, 1);
		return "  $id.status = call i64 $call\n"
			. "  $id.written = icmp eq i64 $id.status, 0\n"
			. "  br i1 $id.written, label %$label.ok, label %$label.failed\n$label.failed:\n"
			. ($this->dump_visitor ? "  ret i64 $id.status\n" : $this->propagate("$id.status")) . "$label.ok:\n";
	}

	/** Each write must finish before the next, including writes inside a recursively visited table.
	 * @param string[] $steps */
	private function dump_box_steps(string $prefix, array $steps, string $next): string
	{
		$text = '';
		$count = count($steps);
		foreach ($steps as $index => $step) {
			$label = $prefix . '.' . $index;
			$success = $index + 1 === $count ? $next : $prefix . '.' . ($index + 1);
			if ($index > 0) $text .= "$label:\n";
			$text .= "  %$label.written = call i1 $step\n  br i1 %$label.written, label %$success, label %output.failed\n";
		}
		return $text;
	}

	private function dump_box_fragment(string $bytes): string
	{
		return '@output(ptr ' . $this->literal($bytes) . ', i64 ' . strlen($bytes) . ')';
	}

	/** Emit the packed-row walker and the helpers shared by its scalar leaves. */
	private function dump_box_helpers(): void
	{
		if (isset($this->globals['dump.box'])) return;
		$this->dump_path_helpers();
		$this->private_boxed_tables();
		$this->stdout_word_helper();
		$format = $this->literal('%ld');
		$word = static fn(string $value): string => "@stdout.word(ptr $format, i64 $value)";
		$write = $this->dump_box_fragment(...);
		$close = $write("}\n");
		$null = $write("NULL\n");
		$cycle = $write("*RECURSION*\n");
		$true = $this->literal("bool(true)\n");
		$false = $this->literal("bool(false)\n");
		$array = $this->literal('array(');
		$object = $this->literal('object(dynamic)(');
		$indent = '@dump.indent(i64 %depth)';
		$integer = $this->dump_box_steps('int', [$write('int('), $word('%bits'), $write(")\n")], 'done');
		$text = $this->dump_box_steps('string', [$write('string('), $word('%n'), $write(') "'),
			'@output(ptr %bytes, i64 %n)', $write("\"\n")], 'done');
		$container = $this->dump_box_steps('header', ['@output(ptr %title, i64 %title.length)',
			$word('%count'), $write(") {\n")], 'iterate');
		$key_prefix = $this->dump_box_steps('key.prefix', ['@dump.indent(i64 %deeper)', $write('[')], 'key.select');
		$text_key = $this->dump_box_steps('key.text', [$write('"'), '@output(ptr %key.bytes, i64 %key.length)', $write('"')], 'key.done');
		$key_close = $this->dump_box_steps('key.close', [$write("]=>\n")], 'child');
		$end = $this->dump_box_steps('end', [$indent, $close], 'done');
		$this->dump_float_helpers();
		$tags = type_registry::INLINE_BOXED_SCALARS['tags'];
		$io_status = $this->dump_output_status();
		$kind_status = self::diagnostic('boxed_scalar_kind');
		$this->globals['dump.box'] = <<<IR
define internal i64 @dump.box(ptr %slot, i64 %depth, i1 %dynamic, ptr %active) {
entry:
  %frame = alloca {ptr,ptr}, align 8
  %value = load %boxed.value, ptr %slot
  %tag = extractvalue %boxed.value %value, 0
  %bits = extractvalue %boxed.value %value, 1
  %indented = call i1 $indent
  br i1 %indented, label %kind, label %output.failed
kind:
  switch i64 %tag, label %invalid [
    i64 {$tags['null_t']}, label %null
    i64 {$tags['bool_t']}, label %bool
    i64 {$tags['int64']}, label %int
    i64 {$tags['float64']}, label %float
    i64 {$tags['string']}, label %string
    i64 4, label %container
  ]
null:
  %none = call i1 $null
  br i1 %none, label %done, label %output.failed
bool:
  %truth = icmp ne i64 %bits, 0
  %bool.bytes = select i1 %truth, ptr $true, ptr $false
  %bool.length = select i1 %truth, i64 11, i64 12
  %bool.ok = call i1 @output(ptr %bool.bytes, i64 %bool.length)
  br i1 %bool.ok, label %done, label %output.failed
int:
$integer
float:
  %float.status = call i64 @dump.float(i64 %bits)
  ret i64 %float.status
string:
  %owner = inttoptr i64 %bits to ptr
  %text = getelementptr %control, ptr %owner, i32 1
  %view = call {ptr,i64} @dump.text.view(ptr %text)
  %bytes = extractvalue {ptr,i64} %view, 0
  %n = extractvalue {ptr,i64} %view, 1
$text
container:
  %table.owner = inttoptr i64 %bits to ptr
  %repeated = call i1 @dump.path.contains(ptr %active, ptr %table.owner)
  br i1 %repeated, label %cycle, label %header
cycle:
  %cycle.ok = call i1 $cycle
  br i1 %cycle.ok, label %done, label %output.failed
header:
  store ptr %table.owner, ptr %frame
  %parent = getelementptr {ptr,ptr}, ptr %frame, i32 0, i32 1
  store ptr %active, ptr %parent
  %table = getelementptr %control, ptr %table.owner, i32 1
  %rows = load ptr, ptr %table
  %count.slot = getelementptr %boxed.table, ptr %table, i32 0, i32 1
  %count = load i64, ptr %count.slot
  %title = select i1 %dynamic, ptr $object, ptr $array
  %title.length = select i1 %dynamic, i64 16, i64 6
  %deeper = add i64 %depth, 1
$container
iterate:
  br label %check
check:
  %idx = phi i64 [0, %iterate], [%next, %row.done]
  %end = icmp eq i64 %idx, %count
  br i1 %end, label %end.table, label %row
row:
  %row.slot = getelementptr %boxed.row, ptr %rows, i64 %idx
  %key = load i64, ptr %row.slot
  %key.owner = call ptr @boxed.key.owner(i64 %key)
$key_prefix
key.select:
  %is.text = icmp ne ptr %key.owner, null
  br i1 %is.text, label %text.key, label %int.key
text.key:
  %key.text.ptr = getelementptr %control, ptr %key.owner, i32 1
  %key.view = call {ptr,i64} @dump.text.view(ptr %key.text.ptr)
  %key.bytes = extractvalue {ptr,i64} %key.view, 0
  %key.length = extractvalue {ptr,i64} %key.view, 1
$text_key
int.key:
  %key.index = lshr i64 %key, 1
  %key.word.ok = call i1 {$word('%key.index')}
  br i1 %key.word.ok, label %key.done, label %output.failed
key.done:
$key_close
child:
  %element = getelementptr %boxed.row, ptr %row.slot, i32 0, i32 1
  %status = call i64 @dump.box(ptr %element, i64 %deeper, i1 %dynamic, ptr %frame)
  %ok = icmp eq i64 %status, 0
  br i1 %ok, label %row.done, label %child.failed
row.done:
  %next = add i64 %idx, 1
  br label %check
child.failed:
  ret i64 %status
end.table:
$end
done:
  ret i64 0
invalid:
  ret i64 $kind_status
output.failed:
  ret i64 $io_status
}

IR;
	}


	/** Both walkers borrow a stack of active control pointers for the current descent. */
	private function dump_path_helpers(): void
	{
		if (isset($this->globals['dump.path'])) return;
		$this->output_helper();
		$spaces = $this->dump_box_fragment('  ');
		$this->globals['dump.path'] = <<<IR
define internal i1 @dump.indent(i64 %depth) {
entry:
  br label %test
test:
  %i = phi i64 [%depth, %entry], [%next, %advance]
  %complete = icmp eq i64 %i, 0
  br i1 %complete, label %done, label %write
write:
  %written = call i1 $spaces
  br i1 %written, label %advance, label %failed
advance:
  %next = sub i64 %i, 1
  br label %test
failed:
  ret i1 false
done:
  ret i1 true
}

define internal i1 @dump.path.contains(ptr %active, ptr %owner) {
entry:
  br label %scan
scan:
  %ancestor = phi ptr [%active, %entry], [%older, %advance]
  %outermost = icmp eq ptr %ancestor, null
  br i1 %outermost, label %absent, label %seen
seen:
  %prior = load ptr, ptr %ancestor
  %repeated = icmp eq ptr %prior, %owner
  br i1 %repeated, label %present, label %advance
advance:
  %older.slot = getelementptr {ptr,ptr}, ptr %ancestor, i32 0, i32 1
  %older = load ptr, ptr %older.slot
  br label %scan
present:
  ret i1 true
absent:
  ret i1 false
}

IR;
	}

	/** Reuse the authored shortest round-trip formatter and retire the temporary after writing. */
	private function dump_float_helpers(): void
	{
		if (isset($this->globals['dump.float'])) return;
		$this->requirements->need('binary64-text');
		$this->output_helper();
		$ops = $this->text_ops();
		$writer = Llvm2_Target::text()['roles']['format_binary64']['name'];
		$this->globals['format_binary64'] = "declare i64 @$writer(ptr, i64)\n";
		$text_type = $this->buffer_type($this->text_key());
		$open = $this->dump_box_fragment('float(');
		$close = $this->dump_box_fragment(")\n");
		$io_status = $this->dump_output_status();
		$this->globals['dump.float'] = <<<IR
define internal {ptr,i64} @dump.text.view(ptr %text) {
  %view = call {ptr,i64,i64} $ops.view(ptr %text)
  %data = extractvalue {ptr,i64,i64} %view, 0
  %span = extractvalue {ptr,i64,i64} %view, 1
  %present = icmp ne i64 %span, 0
  %bytes = sub i64 %span, 1
  %length = select i1 %present, i64 %bytes, i64 0
  %pair = insertvalue {ptr,i64} poison, ptr %data, 0
  %result = insertvalue {ptr,i64} %pair, i64 %length, 1
  ret {ptr,i64} %result
}

define internal i64 @dump.float(i64 %bits) {
entry:
  %text = alloca $text_type, align 8
  call void $ops.init(ptr %text)
  %formatted = call i64 @$writer(ptr %text, i64 %bits)
  %ready = icmp eq i64 %formatted, 0
  br i1 %ready, label %write.begin, label %failed
write.begin:
  %open = call i1 $open
  br i1 %open, label %write.value, label %output.failed
write.value:
  %view = call {ptr,i64} @dump.text.view(ptr %text)
  %bytes = extractvalue {ptr,i64} %view, 0
  %length = extractvalue {ptr,i64} %view, 1
  %written = call i1 @output(ptr %bytes, i64 %length)
  br i1 %written, label %write.end, label %output.failed
write.end:
  %closed = call i1 $close
  br i1 %closed, label %done, label %output.failed
done:
  call void $ops.drop(ptr %text)
  ret i64 0
failed:
  call void $ops.drop(ptr %text)
  ret i64 %formatted
output.failed:
  call void $ops.drop(ptr %text)
  ret i64 $io_status
}

IR;
	}
}
