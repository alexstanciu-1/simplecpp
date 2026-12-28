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

	/** A complete write publishes the existing compact word result after checking propagation. */
	private function filesystem_write(lowered_runtime_call $step, string $id): string
	{
		$path = $step->arguments[0]->value;
		$data = $step->arguments[1]->value;
		$result = $step->result;
		if ($result?->type !== 'result_int64' || !$path instanceof scalar_place || $path->type !== 'string'
			|| !$data instanceof scalar_place || $data->type !== 'string'
			|| ($step->declaration[0] ?? null) !== 'filesystem-write') {
			throw new \LogicException('Unqualified Runtime 2 filesystem write');
		}
		if (!isset($this->globals['filesystem.write'])) $this->filesystem_write_helper();
		$delivery = Llvm2_Return::compact_word();
		$type = $delivery->type();
		$label = substr($id, 1);
		return "  $id = call $type @filesystem.write(ptr " . self::operand($path) . ", ptr " . self::operand($data) . ")\n"
			. $delivery->check($id)
			. "  br i1 $id.failed, label %$label.fail, label %$label.ok\n$label.fail:\n"
			. $this->propagate($delivery->state($id)) . "$label.ok:\n  store $type $id, ptr " . self::operand($result) . "\n";
	}

	private function filesystem_write_helper(): void
	{
		$this->filesystem_path_helper();
		$this->filesystem_error_helper();
		$ops = $this->text_ops();
		$open_file = $this->external('filesystem_open');
		$write_file = $this->external('filesystem_write');
		$close_file = $this->external('filesystem_close');
		$mode = $this->literal('wb');
		$empty = $this->literal('');
		$nul = $this->text_input('fs_put: path contains a NUL byte');
		$open = $this->text_input('fs_put: cannot open file');
		$write = $this->text_input('fs_put: cannot write complete file');
		$delivery = Llvm2_Return::compact_word();
		$type = $delivery->type();
		$success = $delivery->send('0', '%written');
		$failure = $delivery->send('%error.state', '0');
		$return = $delivery->finish();
		$this->globals['filesystem.write'] = <<<IR
define internal $type @filesystem.write(ptr %path.owner, ptr %data.owner) {
entry:
  %path = call ptr @filesystem.path(ptr %path.owner)
  %valid = icmp ne ptr %path, null
  br i1 %valid, label %open, label %error
open:
  %file = call $open_file(ptr %path, ptr $mode)
  %opened = icmp ne ptr %file, null
  br i1 %opened, label %write, label %error
write:
  %data = call {ptr,i64,i64} $ops.view(ptr %data.owner)
  %data.ptr = extractvalue {ptr,i64,i64} %data, 0
  %data.used = extractvalue {ptr,i64,i64} %data, 1
  %data.empty = icmp eq i64 %data.used, 0
  %data.bytes = select i1 %data.empty, ptr $empty, ptr %data.ptr
  %data.without.sentinel = sub i64 %data.used, 1
  %data.size = select i1 %data.empty, i64 0, i64 %data.without.sentinel
  %written = call $write_file(ptr %data.bytes, i64 1, i64 %data.size, ptr %file)
  %closed = call $close_file(ptr %file)
  %written.all = icmp eq i64 %written, %data.size
  %closed.ok = icmp eq i32 %closed, 0
  %complete.write = and i1 %written.all, %closed.ok
  br i1 %complete.write, label %success, label %error
success:
$success
error:
  %message = phi ptr [$nul, %entry], [$open, %open], [$write, %write]
  %error.state = call i64 @filesystem.error(ptr %message)
$failure$return}

IR;
	}

	/** Predicates borrow a validated path and publish only a Boolean. */
	private function filesystem_status(lowered_runtime_call $step, string $id): string
	{
		$path = $step->arguments[0]->value;
		$result = $step->result;
		if ($result?->type !== 'i64' || !$path instanceof scalar_place || $path->type !== 'string') {
			throw new \LogicException('Unqualified Runtime 2 filesystem predicate');
		}
		$layout = Llvm2_Target::filesystem_status();
		$type = match ($step->operation) {
			'filesystem.exists' => 0,
			'filesystem.is_file' => $layout['regular'],
			'filesystem.is_dir' => $layout['directory'],
			'filesystem.is_link' => $layout['symbolic_link'],
			default => throw new \LogicException('Unknown Runtime 2 filesystem predicate'),
		};
		$flags = $step->operation === 'filesystem.is_link' ? $layout['no_follow'] : 0;
		if (!isset($this->globals['filesystem.status'])) $this->filesystem_status_helper($layout);
		$input = self::operand($path);
		$output = self::operand($result);
		return "  $id = call i1 @filesystem.status(ptr $input, i32 $flags, i32 $type)\n"
			. "  $id.word = zext i1 $id to i64\n  store i64 $id.word, ptr $output\n";
	}

	/** Keep the platform stat object in the helper's stack frame. */
	private function filesystem_status_helper(array $layout): void
	{
		$this->filesystem_path_helper();
		$host = $this->external('filesystem_fstatat');
		$bytes = $layout['stat_bytes'];
		$align = $layout['stat_alignment'];
		$offset = $layout['mode_offset'];
		$mode_align = $layout['mode_bytes'];
		$cwd = $layout['current_directory'];
		$mask = $layout['type_mask'];
		$this->globals['filesystem.status'] = <<<IR
define internal i1 @filesystem.status(ptr %owner, i32 %flags, i32 %expected) {
entry:
  %status = alloca [$bytes x i8], align $align
  %path = call ptr @filesystem.path(ptr %owner)
  %valid = icmp ne ptr %path, null
  br i1 %valid, label %lookup, label %failed
lookup:
  %code = call $host(i32 $cwd, ptr %path, ptr %status, i32 %flags)
  %ok = icmp eq i32 %code, 0
  br i1 %ok, label %found, label %failed
found:
  %mode.addr = getelementptr inbounds i8, ptr %status, i64 $offset
  %mode = load i32, ptr %mode.addr, align $mode_align
  %type = and i32 %mode, $mask
  %any = icmp eq i32 %expected, 0
  %match = icmp eq i32 %type, %expected
  %result = or i1 %any, %match
  ret i1 %result
failed:
  ret i1 false
}

IR;
	}

	/** Borrow a C pathname only after rejecting interior NUL. */
	private function filesystem_path_helper(): void
	{
		if (isset($this->globals['filesystem.path'])) return;
		$ops = $this->text_ops();
		$find = $this->external('find_byte');
		$empty_c = $this->literal('');
		$this->globals['filesystem.path'] = <<<IR
define internal ptr @filesystem.path(ptr %owner) {
entry:
  %path = call {ptr,i64,i64} $ops.view(ptr %owner)
  %size = extractvalue {ptr,i64,i64} %path, 1
  %empty = icmp eq i64 %size, 0
  br i1 %empty, label %empty.path, label %validate
empty.path:
  ret ptr $empty_c
validate:
  %data = extractvalue {ptr,i64,i64} %path, 0
  %length = sub nuw i64 %size, 1
  %nul = call $find(ptr %data, i32 0, i64 %length)
  %valid = icmp eq ptr %nul, null
  %checked = select i1 %valid, ptr %data, ptr null
  ret ptr %checked
}

IR;
	}

	/** Allocate an ordinary filesystem error with an unspecified origin. */
	private function filesystem_error_helper(): void
	{
		if (isset($this->globals['filesystem.error'])) return;
		$this->root_error_ops();
		$empty_text = $this->text_input('');
		$alloc_failed = self::diagnostic('allocation_failed');
		$status = self::pack_owner('%error.state', '%owner', false);
		$this->globals['filesystem.error'] = <<<IR
define internal i64 @filesystem.error(ptr %message) {
entry:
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

	/** Keep the opaque stream and initialized byte span within the physical boundary. */
	private function filesystem_read_helper(): void
	{
		$key = $this->text_key();
		$text = $this->buffer_type($key);
		$bytes = compact_buffer::bytes($key);
		$ops = $this->text_ops();
		$this->filesystem_path_helper();
		$this->filesystem_error_helper();
		$append = '@' . Llvm2_Target::text()['roles']['append_text']['name'];
		$this->globals['append_text'] = "declare i64 $append(ptr, ptr)\n";
		$open_file = $this->external('filesystem_open');
		$read_file = $this->external('filesystem_read');
		$read_error = $this->external('filesystem_read_error');
		$close_file = $this->external('filesystem_close');
		$mode = $this->literal('rb');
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
  %c.path = call ptr @filesystem.path(ptr %path.owner)
  %path.valid = icmp ne ptr %c.path, null
  br i1 %path.valid, label %open, label %error
open:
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
  %message = phi ptr [$nul, %entry], [$open, %open], [$read, %close.read.error], [$large, %close.large]
  %error.state = call i64 @filesystem.error(ptr %message)
  ret i64 %error.state
}

IR;
	}
}
