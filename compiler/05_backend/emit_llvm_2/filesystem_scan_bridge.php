<?php

declare(strict_types=1);
namespace scpp\compiler;

/** The private directory scanner stages bound name bytes before any next host read. */
trait Llvm2_Filesystem_Scan_Bridge
{
	/** Close the directory before delivering either the framed names or an error. */
	private function filesystem_scan_bridge_helper(): void
	{
		$layout = Llvm2_Target::filesystem_directory();
		$this->filesystem_path_helper();
		$this->filesystem_error_helper();
		$key = $this->text_key();
		$text = $this->buffer_type($key);
		$bytes = compact_buffer::bytes($key);
		$ops = $this->text_ops();
		$open = $this->external('filesystem_scan_open');
		$next = $this->external('filesystem_scan_next');
		$close = $this->external('filesystem_scan_close');
		$errno = $this->external('filesystem_scan_errno');
		$find = $this->external('find_byte');
		$append = '@' . Llvm2_Target::text()['roles']['append_text']['name'];
		$this->globals['append_text'] = "declare i64 $append(ptr, ptr)\n";
		$separator = $this->text_input("\0");
		$invalid = $this->text_input('fs_scan: invalid path');
		$enumerate = $this->text_input('fs_scan: cannot enumerate directory');
		$this->globals['filesystem.scan_framed'] = <<<IR
define internal i64 @filesystem.scan_framed(ptr %out, ptr %path.owner) {
entry:
  %fresh = alloca $text, align 8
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
  %used = add nuw i64 %name.size, 1
  %range.0 = insertvalue {ptr,i64,i64} poison, ptr %name, 0
  %range.1 = insertvalue {ptr,i64,i64} %range.0, i64 %used, 1
  %range = insertvalue {ptr,i64,i64} %range.1, i64 %used, 2
  store {ptr,i64,i64} %range, ptr %view, align 8
  %name.state = call i64 $append(ptr %fresh, ptr %view)
  %name.copied = icmp eq i64 %name.state, 0
  br i1 %name.copied, label %separator, label %copy.error
separator:
  %separator.state = call i64 $append(ptr %fresh, ptr $separator)
  %separator.copied = icmp eq i64 %separator.state, 0
  br i1 %separator.copied, label %next, label %copy.error
finished:
  %code = load i32, ptr %errno, align {$layout['errno_alignment']}
  %eof = icmp eq i32 %code, 0
  br i1 %eof, label %close, label %read.error
read.error:
  br label %close
copy.error:
  %copy.state = phi i64 [%name.state, %copy], [%separator.state, %separator]
  br label %close
close:
  %outcome = phi i32 [0, %finished], [1, %read.error], [2, %copy.error]
  %propagation = phi i64 [0, %finished], [0, %read.error], [%copy.state, %copy.error]
  call $close(ptr %directory)
  %ready = icmp eq i32 %outcome, 0
  br i1 %ready, label %success, label %drop
success:
  call void @llvm.memcpy.p0.p0.i64(ptr %out, ptr %fresh, i64 $bytes, i1 false)
  ret i64 0
drop:
  call void $ops.drop(ptr %fresh)
  %native.error = icmp eq i32 %outcome, 1
  br i1 %native.error, label %unavailable, label %propagate
propagate:
  ret i64 %propagation
invalid:
  %invalid.error = call i64 @filesystem.error(ptr $invalid)
  ret i64 %invalid.error
unavailable:
  %enumerate.error = call i64 @filesystem.error(ptr $enumerate)
  ret i64 %enumerate.error
}

IR;
	}
}
