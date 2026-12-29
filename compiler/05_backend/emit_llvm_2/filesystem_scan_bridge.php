<?php

declare(strict_types=1);
namespace scpp\compiler;

/** The private directory scanner stages bound name bytes before any next host read. */
trait Llvm2_Filesystem_Scan_Bridge
{
	/** Project only qualified canonical vector storage for the authored scanner. */
	private function filesystem_scan_call(lowered_runtime_call $step, string $id): string
	{
		$vector = $step->arguments[0]->value;
		$key = $vector instanceof scalar_place ? $vector->buffer : null;
		if ($key === null || compact_buffer::child($key) !== 'string' || compact_buffer::extent($key) !== 0
			|| sequence_header::owner($key) !== sequence_header::compact) {
			throw new \LogicException('Unqualified Runtime 2 filename vector');
		}
		$owner = self::operand($vector);
		if ($step->operation === 'filesystem.scan_into') {
			$path = $step->arguments[1]->value;
			if (!$path instanceof scalar_place || $path->type !== 'string' || $step->result?->type !== 'result_int64') {
				throw new \LogicException('Unqualified Runtime 2 directory scan');
			}
			if (!isset($this->globals[$step->operation])) $this->filesystem_scan_bridge_helper($key);
			return $this->filesystem_word_call('filesystem.scan_into', 'ptr ' . self::operand($path) . ", ptr $owner", $step->result, $id);
		}
		$ops = $this->buffer_ops($key);
		$left = self::operand($step->arguments[1]->value);
		$right = self::operand($step->arguments[2]->value);
		$stride = $this->geometry('string')->stride;
		$text = <<<IR
  $id.view = call {ptr,i64,i64} $ops.view(ptr $owner)
  $id.data = extractvalue {ptr,i64,i64} $id.view, 0
  $id.size = extractvalue {ptr,i64,i64} $id.view, 1
  $id.left.ok = icmp ult i64 $left, $id.size
  $id.right.ok = icmp ult i64 $right, $id.size
  $id.pair.ok = and i1 $id.left.ok, $id.right.ok

IR;
		$text .= $this->checked("$id.pair.ok", 'sequence_index_out_of_range') . <<<IR
  $id.left = getelementptr [$stride x i8], ptr $id.data, i64 $left
  $id.right = getelementptr [$stride x i8], ptr $id.data, i64 $right

IR;
		if ($step->operation === 'filesystem.scan_compare' && $step->result?->type === 'i64') {
			$ordered = substr($id, 1) . '.order';
			return $text . $this->text_call('compare_bytes', ["$id.left", "$id.right"], $ordered)
				. "  store i64 %$ordered, ptr " . self::operand($step->result) . "\n";
		}
		if ($step->operation !== 'filesystem.scan_swap' || $step->result !== null) {
			throw new \LogicException('Unqualified Runtime 2 filename operation');
		}
		$slot = $this->buffer_type($this->text_key());
		return $text . <<<IR
  $id.first = load $slot, ptr $id.left, align 8
  $id.second = load $slot, ptr $id.right, align 8
  store $slot $id.second, ptr $id.left, align 8
  store $slot $id.first, ptr $id.right, align 8

IR;
	}

	/** Close the directory before delivering names or an error. */
	private function filesystem_scan_bridge_helper(string $key): void
	{
		$layout = Llvm2_Target::filesystem_directory();
		$this->filesystem_path_helper();
		$this->filesystem_error_helper();
		$vector = $this->buffer_type($key);
		$bytes = compact_buffer::bytes($key);
		$ops = $this->buffer_ops($key);
		$text_ops = $this->text_ops();
		$element = $this->geometry('string');
		$stride = $element->stride;
		$maximum = sequence_header::owner($key)->layout($stride, $element->alignment)['maximum'];
		$open = $this->external('filesystem_scan_open');
		$next = $this->external('filesystem_scan_next');
		$close = $this->external('filesystem_scan_close');
		$errno = $this->external('filesystem_scan_errno');
		$find = $this->external('find_byte');
		$append = '@' . Llvm2_Target::text()['roles']['append_text']['name'];
		$this->globals['append_text'] = "declare i64 $append(ptr, ptr)\n";
		$range = $this->foreign_byte_range('%source', '%name', '%name.size', '%view');
		$invalid = $this->text_input('fs_scan: invalid path');
		$enumerate = $this->text_input('fs_scan: cannot enumerate directory');
		$oom = self::diagnostic('allocation_failed');
		$delivery = Llvm2_Return::compact_word();
		$type = $delivery->type();
		$success = $delivery->send('0', '0');
		$propagate = $delivery->send('%propagation');
		$invalid_path = $delivery->send('%invalid.error');
		$unavailable = $delivery->send('%enumerate.error');
		$return = $delivery->finish();
		$this->globals['filesystem.scan_into'] = <<<IR
define internal $type @filesystem.scan_into(ptr %path.owner, ptr %out) {
entry:
  %fresh = alloca $vector, align 8
  %view = alloca {ptr,i64,i64}, align 8
  %path = call ptr @filesystem.path(ptr %path.owner)
  %valid = icmp ne ptr %path, null
  br i1 %valid, label %open, label %invalid
open:
  %directory = call $open(ptr %path)
  %opened = icmp ne ptr %directory, null
  br i1 %opened, label %initialize, label %unavailable
initialize:
  call void $ops.init(ptr %fresh)
  %errno = call $errno()
  br label %next
next:
  store i32 0, ptr %errno, align {$layout['errno_alignment']}
  %record = call $next(ptr %directory)
  %found = icmp ne ptr %record, null
  br i1 %found, label %length, label %finished
length:
  %length.slot = getelementptr inbounds i8, ptr %record, i64 {$layout['record_length_offset']}
  %record.length = load i16, ptr %length.slot, align {$layout['record_length_alignment']}
  %bounded = icmp ugt i16 %record.length, {$layout['name_offset']}
  br i1 %bounded, label %terminator, label %read.error
terminator:
  %record.size = zext i16 %record.length to i64
  %available = sub nuw i64 %record.size, {$layout['name_offset']}
  %name = getelementptr inbounds i8, ptr %record, i64 {$layout['name_offset']}
  %end = call $find(ptr %name, i32 0, i64 %available)
  %terminated = icmp ne ptr %end, null
  br i1 %terminated, label %size, label %read.error
size:
  %empty = icmp eq ptr %name, %end
  br i1 %empty, label %read.error, label %dot
dot:
  %end.addr = ptrtoint ptr %end to i64
  %name.addr = ptrtoint ptr %name to i64
  %name.size = sub i64 %end.addr, %name.addr
  switch i64 %name.size, label %copy [
    i64 1, label %one
    i64 2, label %two
  ]
one:
  %first = load i8, ptr %name, align 1
  %single.dot = icmp eq i8 %first, 46
  br i1 %single.dot, label %next, label %copy
two:
  %first.two = load i16, ptr %name, align 1
  %double.dot = icmp eq i16 %first.two, 11822
  br i1 %double.dot, label %next, label %copy
copy:
  %before = call {ptr,i64,i64} $ops.view(ptr %fresh)
  %count = extractvalue {ptr,i64,i64} %before, 1
  %capacity = extractvalue {ptr,i64,i64} %before, 2
  %room = icmp ult i64 %count, %capacity
  br i1 %room, label %construct, label %growth
growth:
  %needed = add nuw i64 %count, 1
  %representable = icmp ule i64 %needed, $maximum
  br i1 %representable, label %reserve, label %full
reserve:
  %double = shl nuw i64 %capacity, 1
  %attempt = add nuw i64 %double, 1
  %large = icmp ugt i64 %attempt, $maximum
  %target = select i1 %large, i64 $maximum, i64 %attempt
  %grown = call i1 $ops.resize(ptr %fresh, {ptr,i64,i64} %before, i64 %target)
  br i1 %grown, label %construct, label %full
construct:
  %storage = call {ptr,i64,i64} $ops.view(ptr %fresh)
  %data = extractvalue {ptr,i64,i64} %storage, 0
  %element = getelementptr [$stride x i8], ptr %data, i64 %count
$range  call void $text_ops.init(ptr %element)
  %state = call i64 $append(ptr %element, ptr %view)
  %copied = icmp eq i64 %state, 0
  br i1 %copied, label %publish, label %copy.error
publish:
  %live = add nuw i64 %count, 1
  call void $ops.publish(ptr %fresh, i64 %live)
  br label %next
finished:
  %code = load i32, ptr %errno, align {$layout['errno_alignment']}
  %eof = icmp eq i32 %code, 0
  br i1 %eof, label %close, label %read.error
read.error:
  br label %close
full:
  br label %copy.failed
copy.error:
  call void $text_ops.drop(ptr %element)
  br label %copy.failed
copy.failed:
  %copy.state = phi i64 [%state, %copy.error], [$oom, %full]
  br label %close
close:
  %outcome = phi i32 [0, %finished], [1, %read.error], [2, %copy.failed]
  %propagation = phi i64 [0, %finished], [0, %read.error], [%copy.state, %copy.failed]
  call $close(ptr %directory)
  %ready = icmp eq i32 %outcome, 0
  br i1 %ready, label %success, label %drop
success:
  call void $ops.drop(ptr %out)
  call void @llvm.memcpy.p0.p0.i64(ptr %out, ptr %fresh, i64 $bytes, i1 false)
$success
drop:
  call void $ops.drop(ptr %fresh)
  %native.error = icmp eq i32 %outcome, 1
  br i1 %native.error, label %unavailable, label %propagate
propagate:
$propagate
invalid:
  %invalid.error = call i64 @filesystem.error(ptr $invalid)
$invalid_path
unavailable:
  %enumerate.error = call i64 @filesystem.error(ptr $enumerate)
$unavailable$return}

IR;
	}
}
