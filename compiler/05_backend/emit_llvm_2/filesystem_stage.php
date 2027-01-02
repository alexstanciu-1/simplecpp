<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Reserve one exclusively created file and own its pathname until result publication.
 * Stage 3 M15 preserve pathname ownership until staged publication.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::ABI, Responsibility::LLVM_INSTRUCTIONS)]
#[MigrationPending('M15')]
trait Llvm2_Filesystem_Stage
{
	/** Emit the private stage adapter for creating a temporary file and publishing its owned name. */
	private function filesystem_stage_helper(): void
	{
		$flags = Llvm2_Target::filesystem_stage_flags();
		$this->filesystem_path_helper();
		$this->filesystem_capture_helper();
		$key = $this->text_key();
		$text = $this->buffer_type($key);
		$bytes = compact_buffer::bytes($key);
		$ops = $this->text_ops();
		$append = '@' . Llvm2_Target::text()['roles']['append_text']['name'];
		$this->globals['append_text'] = "declare i64 $append(ptr, ptr)\n";
		$measure = $this->external('c_string_length');
		$separator = $recount = '';
		$published = '%used';
		if ($flags === null) {
			// A provider may collapse an inserted separator or preserve a drive-relative spelling.
			$flags = '%inserted';
			$separator = "  %inserted = zext i1 %needs.slash to i32\n";
			$recount = "  %actual = call $measure(ptr %path)\n  %published = add nuw i64 %actual, 1\n";
			$published = '%published';
		}
		$allocate = $this->external('allocate');
		$release = $this->external('release');
		$reserve = $this->external('filesystem_stage_reserve');
		$close = $this->external('filesystem_snapshot_close');
		$unlink = $this->external('filesystem_unlink');
		$filename = '.scpp-stage-XXXXXX';
		$suffix = $this->literal($filename);
		$suffix_bytes = strlen($filename) + 1;
		$maximum_directory = PHP_INT_MAX - $suffix_bytes - 1;
		$allocation_failed = self::diagnostic('allocation_failed');

		$this->globals['filesystem.stage'] = <<<IR
define internal i64 @filesystem.stage(ptr %out, ptr %directory.owner, ptr %code, ptr %native, ptr %operation) {
entry:
  store i64 0, ptr %operation, align 8
  %fresh = alloca $text, align 8
  %view = alloca {ptr,i64,i64}, align 8
  %inline = alloca [256 x i8], align 1
  %directory = call ptr @filesystem.path(ptr %directory.owner)
  %valid = icmp ne ptr %directory, null
  br i1 %valid, label %first, label %preflight
first:
  %first.byte = load i8, ptr %directory, align 1
  %nonempty = icmp ne i8 %first.byte, 0
  br i1 %nonempty, label %size, label %preflight
size:
  %length = call $measure(ptr %directory)
  %fits = icmp ule i64 %length, $maximum_directory
  br i1 %fits, label %separator, label %acquisition.failed
separator:
  %last = sub nuw i64 %length, 1
  %last.addr = getelementptr inbounds i8, ptr %directory, i64 %last
  %last.byte = load i8, ptr %last.addr, align 1
  %needs.slash = icmp ne i8 %last.byte, 47
  %separator.bytes = zext i1 %needs.slash to i64
  %prefix = add nuw nsw i64 %length, %separator.bytes
  %used = add nuw nsw i64 %prefix, $suffix_bytes
  %fits.inline = icmp ule i64 %used, 256
  br i1 %fits.inline, label %prepare, label %acquire
acquire:
  %heap = call $allocate(i64 %used)
  %acquired = icmp ne ptr %heap, null
  br i1 %acquired, label %prepare, label %acquisition.failed
prepare:
  %path = phi ptr [%inline, %separator], [%heap, %acquire]
  %storage = phi ptr [null, %separator], [%heap, %acquire]
  call void @llvm.memcpy.p0.p0.i64(ptr %path, ptr %directory, i64 %length, i1 false)
  %after.directory = getelementptr inbounds i8, ptr %path, i64 %length
  store i8 47, ptr %after.directory, align 1
  %tail = getelementptr inbounds i8, ptr %path, i64 %prefix
  call void @llvm.memcpy.p0.p0.i64(ptr %tail, ptr $suffix, i64 $suffix_bytes, i1 false)
$separator  %descriptor = call $reserve(ptr %path, i32 $flags)
  %reserved = icmp sge i32 %descriptor, 0
  br i1 %reserved, label %seal, label %host.failed
seal:
  %closed = call $close(i32 %descriptor)
  %sealed = icmp eq i32 %closed, 0
  br i1 %sealed, label %copy, label %host.failed
copy:
  call void $ops.init(ptr %fresh)
$recount  %range.0 = insertvalue {ptr,i64,i64} poison, ptr %path, 0
  %range.1 = insertvalue {ptr,i64,i64} %range.0, i64 $published, 1
  %range = insertvalue {ptr,i64,i64} %range.1, i64 %used, 2
  store {ptr,i64,i64} %range, ptr %view, align 8
  %copied = call i64 $append(ptr %fresh, ptr %view)
  %ready = icmp eq i64 %copied, 0
  br i1 %ready, label %deliver, label %copy.failed
deliver:
  call $release(ptr %storage)
  call void @llvm.memcpy.p0.p0.i64(ptr %out, ptr %fresh, i64 $bytes, i1 false)
  ret i64 0
copy.failed:
  call void $ops.drop(ptr %fresh)
  br label %rollback
host.failed:
  %failure = phi i64 [1, %prepare], [2, %seal]
  call void @filesystem.capture(ptr %code, ptr %native)
  store i64 %failure, ptr %operation, align 8
  br i1 %reserved, label %rollback, label %reserve.failed
rollback:
  %pending = phi i64 [%copied, %copy.failed], [0, %host.failed]
  %ignored = call $unlink(ptr %path)
  call $release(ptr %storage)
  %close.failure = icmp eq i64 %pending, 0
  br i1 %close.failure, label %empty.result, label %propagate
propagate:
  ret i64 %pending
reserve.failed:
  call $release(ptr %storage)
  br label %empty.result
preflight:
  store i64 -1, ptr %operation, align 8
  br label %empty.result
empty.result:
  call void $ops.init(ptr %out)
  ret i64 0
acquisition.failed:
  ret i64 $allocation_failed
}

IR;
	}
}
