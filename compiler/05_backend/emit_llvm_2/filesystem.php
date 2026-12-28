<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Linux stdio integration for the trusted readonly text filesystem provider. */
trait Llvm2_Filesystem
{
	/** Deliver only an ordinary text-result alternative to the local result slot. */
	private function filesystem_read(lowered_runtime_call $step, string $id): string
	{
		$path = $step->arguments[0]->value;
		$result = $step->result;
		if ($result?->type !== 'result_string' || !$path instanceof scalar_place || $path->type !== 'string'
			|| ($step->declaration[0] ?? null) !== 'filesystem-read') {
			throw new \LogicException('Unqualified Runtime 2 filesystem read');
		}
		if (!isset($this->globals['filesystem.read'])) $this->filesystem_read_helper();
		$type = $this->text_result_type();
		$destination = self::operand($result);
		$input = self::operand($path);
		$label = substr($id, 1);
		$delivery = Llvm2_Return::text_result();
		return "  $id.payload = getelementptr $type, ptr $destination, i32 0, i32 1\n"
			. "  $id = call i64 @filesystem.read(ptr $id.payload, ptr $input)\n"
			. $delivery->check($id)
			. "  br i1 $id.failed, label %$label.fail, label %$label.ok\n$label.fail:\n"
			. $this->propagate($id) . "$label.ok:\n  store i64 $id, ptr $destination\n";
	}

	/** Keep the opaque stream and initialized byte span within the physical boundary. */
	private function filesystem_read_helper(): void
	{
		$key = $this->text_key();
		$text = $this->buffer_type($key);
		$bytes = compact_buffer::bytes($key);
		$ops = $this->text_ops();
		$this->root_error_ops();
		$alloc_failed = self::diagnostic('allocation_failed');
		$status = self::pack_owner('%error.state', '%owner', false);
		$find = $this->external('find_byte');
		$append = '@' . Llvm2_Target::text()['roles']['append_text']['name'];
		$this->globals['append_text'] = "declare i64 $append(ptr, ptr)\n";
		$open_file = $this->external('filesystem_open');
		$read_file = $this->external('filesystem_read');
		$read_error = $this->external('filesystem_read_error');
		$close_file = $this->external('filesystem_close');
		$mode = $this->literal('rb');
		$empty_c = $this->literal('');
		$empty_text = $this->text_input('');
		$nul = $this->text_input('fs_get: path contains a NUL byte');
		$open = $this->text_input('fs_get: cannot open file');
		$read = $this->text_input('fs_get: cannot read file');
		$large = $this->text_input('fs_get: file is too large');
		$this->globals['filesystem.read'] = <<<IR
define internal i64 @filesystem.read(ptr %out, ptr %path.owner) {
entry:
  %fresh = alloca $text, align 8
  %chunk = alloca [8193 x i8], align 16
  %chunk.view = alloca {ptr,i64,i64}, align 8
  %path = call {ptr,i64,i64} $ops.view(ptr %path.owner)
  %path.size = extractvalue {ptr,i64,i64} %path, 1
  %path.empty = icmp eq i64 %path.size, 0
  br i1 %path.empty, label %open, label %validate
validate:
  %path.data = extractvalue {ptr,i64,i64} %path, 0
  %path.length = sub nuw i64 %path.size, 1
  %nul.byte = call $find(ptr %path.data, i32 0, i64 %path.length)
  %path.valid = icmp eq ptr %nul.byte, null
  br i1 %path.valid, label %open, label %error
open:
  %c.path = phi ptr [$empty_c, %entry], [%path.data, %validate]
  %file = call $open_file(ptr %c.path, ptr $mode)
  %opened = icmp ne ptr %file, null
  br i1 %opened, label %start, label %error
start:
  call void $ops.init(ptr %fresh)
  br label %read
read:
  %total = phi i64 [0, %start], [%next, %appended]
  %count = call $read_file(ptr %chunk, i64 1, i64 8192, ptr %file)
  %short = icmp ult i64 %count, 8192
  br i1 %short, label %read.status, label %length
read.status:
  %read.error = call $read_error(ptr %file)
  %read.ok = icmp eq i32 %read.error, 0
  br i1 %read.ok, label %empty.chunk, label %close.read.error
empty.chunk:
  %at.eof = icmp eq i64 %count, 0
  br i1 %at.eof, label %success, label %length
length:
  %remaining = sub nuw i64 9223372036854775806, %total
  %fits = icmp ule i64 %count, %remaining
  br i1 %fits, label %append, label %close.large
append:
  %end = getelementptr inbounds i8, ptr %chunk, i64 %count
  store i8 0, ptr %end, align 1
  %used = add nuw i64 %count, 1
  %range.0 = insertvalue {ptr,i64,i64} poison, ptr %chunk, 0
  %range.1 = insertvalue {ptr,i64,i64} %range.0, i64 %used, 1
  %range = insertvalue {ptr,i64,i64} %range.1, i64 %used, 2
  store {ptr,i64,i64} %range, ptr %chunk.view, align 8
  %append.state = call i64 $append(ptr %fresh, ptr %chunk.view)
  %appended.ok = icmp eq i64 %append.state, 0
  br i1 %appended.ok, label %appended, label %close.propagate
appended:
  %next = add nuw nsw i64 %total, %count
  br i1 %short, label %success, label %read
success:
  call $close_file(ptr %file)
  call void @llvm.memcpy.p0.p0.i64(ptr %out, ptr %fresh, i64 $bytes, i1 false)
  ret i64 0
close.propagate:
  call $close_file(ptr %file)
  call void $ops.drop(ptr %fresh)
  ret i64 %append.state
close.read.error:
  call $close_file(ptr %file)
  call void $ops.drop(ptr %fresh)
  br label %error
close.large:
  call $close_file(ptr %file)
  call void $ops.drop(ptr %fresh)
  br label %error
error:
  %message = phi ptr [$nul, %validate], [$open, %open], [$read, %close.read.error], [$large, %close.large]
  %owner = call ptr @root.error.make(ptr %message, ptr $empty_text, i64 0)
  %allocated = icmp ne ptr %owner, null
  br i1 %allocated, label %failed, label %allocate.failed
failed:
$status  ret i64 %error.state
allocate.failed:
  ret i64 $alloc_failed
}

IR;
	}
}
