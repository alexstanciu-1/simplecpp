<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Check and read one descriptor under the trusted snapshot role.
 * Stage 3 M15 consume the qualified snapshot descriptor plan.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::ABI, Responsibility::LLVM_INSTRUCTIONS)]
#[MigrationPending('M15')]
trait Llvm2_Filesystem_Snapshot
{
	/** Materialize the path snapshot adapter with checked descriptor ownership and verified stat fields. */
	private function filesystem_snapshot_helper(): void
	{
		$layout = Llvm2_Target::filesystem_snapshot();
		$this->filesystem_path_helper();
		$this->filesystem_capture_helper();
		$this->filesystem_snapshot_match($layout);
		$key = $this->text_key();
		$text = $this->buffer_type($key);
		$bytes = compact_buffer::bytes($key);
		$ops = $this->text_ops();
		$append = '@' . Llvm2_Target::text()['roles']['append_text']['name'];
		$this->globals['append_text'] = "declare i64 $append(ptr, ptr)\n";
		$open = $this->external('filesystem_snapshot_open');
		$lstat = $this->external('filesystem_snapshot_lstat');
		$fstat = $this->external('filesystem_snapshot_fstat');
		$read = $this->external('filesystem_snapshot_read');
		$close = $this->external('filesystem_snapshot_close');
		$errno = $this->external('filesystem_snapshot_errno');
		$flags = $layout['open_readonly'] | $layout['open_close_on_exec'] | $layout['open_no_follow'] | $layout['open_nonblocking'];
		$stat = "[{$layout['stat_bytes']} x i8]";
		$align = $layout['stat_alignment'];
		$errno_alignment = $layout['errno_alignment'];
		$interrupted = $layout['interrupted'];

		// The sentinel byte belongs to the text view. The extra file byte detects growth.
		// The signed size preflight permits INT64_MAX, so the read limit uses unsigned arithmetic.
		$this->globals['filesystem.snapshot'] = <<<IR
define internal i64 @filesystem.snapshot(ptr %out, ptr %path.owner, i64 %mtime, i64 %size, ptr %code, ptr %native, ptr %operation) {
entry:
  store i64 0, ptr %operation, align 8
  %fresh = alloca $text, align 8
  %chunk = alloca [8193 x i8], align 16
  %chunk.view = alloca {ptr,i64,i64}, align 8
  %original = alloca $stat, align $align
  %observed = alloca $stat, align $align
  %path = call ptr @filesystem.path(ptr %path.owner)
  %path.valid = icmp ne ptr %path, null
  %size.valid = icmp sge i64 %size, 0
  %input.valid = and i1 %path.valid, %size.valid
  br i1 %input.valid, label %nonempty, label %preflight
nonempty:
  %first = load i8, ptr %path, align 1
  %path.nonempty = icmp ne i8 %first, 0
  br i1 %path.nonempty, label %initial, label %preflight
initial:
  %status.initial = call $lstat(ptr %path, ptr %original)
  %initial.ok = icmp eq i32 %status.initial, 0
  br i1 %initial.ok, label %initial.match, label %early.failed
initial.match:
  %original.match = call i1 @filesystem.snapshot.match(ptr %original, i64 %mtime, i64 %size)
  br i1 %original.match, label %acquire, label %error
acquire:
  %fd = call $open(ptr %path, i32 $flags)
  %fd.valid = icmp sge i32 %fd, 0
  br i1 %fd.valid, label %opened, label %early.failed
opened:
  call void $ops.init(ptr %fresh)
  %status.opened = call $fstat(i32 %fd, ptr %observed)
  %opened.ok = icmp eq i32 %status.opened, 0
  br i1 %opened.ok, label %opened.match, label %host.failed
opened.match:
  %opened.same = call i1 @filesystem.snapshot.same(ptr %original, ptr %observed, i64 %mtime, i64 %size)
  br i1 %opened.same, label %start, label %close
start:
  %read.limit = add nuw i64 %size, 1
  br label %range
range:
  %total = phi i64 [0, %start], [%next, %appended]
  %remaining = sub nuw i64 %read.limit, %total
  %bounded = icmp ult i64 %remaining, 8192
  %request = select i1 %bounded, i64 %remaining, i64 8192
  br label %read
read:
  %count = call $read(i32 %fd, ptr %chunk, i64 %request)
  %negative = icmp slt i64 %count, 0
  br i1 %negative, label %read.status, label %read.ok
read.status:
  %errno.addr = call $errno()
  %errno.value = load i32, ptr %errno.addr, align $errno_alignment
  %retry = icmp eq i32 %errno.value, $interrupted
  br i1 %retry, label %read, label %host.failed
read.ok:
  %eof = icmp eq i64 %count, 0
  br i1 %eof, label %length, label %append
append:
  %end = getelementptr inbounds i8, ptr %chunk, i64 %count
  store i8 0, ptr %end, align 1
  %used = add nuw i64 %count, 1
  %view.0 = insertvalue {ptr,i64,i64} poison, ptr %chunk, 0
  %view.1 = insertvalue {ptr,i64,i64} %view.0, i64 %used, 1
  %view = insertvalue {ptr,i64,i64} %view.1, i64 %used, 2
  store {ptr,i64,i64} %view, ptr %chunk.view, align 8
  %append.state = call i64 $append(ptr %fresh, ptr %chunk.view)
  %append.ok = icmp eq i64 %append.state, 0
  br i1 %append.ok, label %appended, label %append.failed
appended:
  %next = add nuw i64 %total, %count
  %grew = icmp ugt i64 %next, %size
  br i1 %grew, label %changed, label %range
length:
  %exact = icmp eq i64 %total, %size
  br i1 %exact, label %final.fd, label %changed
final.fd:
  %status.fd = call $fstat(i32 %fd, ptr %observed)
  %fd.ok = icmp eq i32 %status.fd, 0
  br i1 %fd.ok, label %fd.match, label %host.failed
fd.match:
  %fd.same = call i1 @filesystem.snapshot.same(ptr %original, ptr %observed, i64 %mtime, i64 %size)
  br i1 %fd.same, label %final.path, label %changed
final.path:
  %status.path = call $lstat(ptr %path, ptr %observed)
  %path.ok = icmp eq i32 %status.path, 0
  br i1 %path.ok, label %path.match, label %host.failed
path.match:
  %path.same = call i1 @filesystem.snapshot.same(ptr %original, ptr %observed, i64 %mtime, i64 %size)
  br i1 %path.same, label %matched, label %changed
host.failed:
  %failure = phi i64 [2, %opened], [3, %read.status], [4, %final.fd], [4, %final.path]
  call void @filesystem.capture(ptr %code, ptr %native)
  br label %close
changed:
  br label %close
append.failed:
  br label %close
matched:
  br label %close
close:
  %reason = phi i64 [2, %opened.match], [%failure, %host.failed], [4, %changed], [0, %append.failed], [0, %matched]
  %pending = phi i64 [0, %opened.match], [0, %host.failed], [0, %changed], [%append.state, %append.failed], [0, %matched]
  %closed = call $close(i32 %fd)
  %operation.ok = icmp eq i64 %reason, 0
  %acquisition.ok = icmp eq i64 %pending, 0
  %prior.ok = and i1 %operation.ok, %acquisition.ok
  br i1 %prior.ok, label %close.status, label %discard
close.status:
  %close.ok = icmp eq i32 %closed, 0
  br i1 %close.ok, label %deliver, label %close.failed
close.failed:
  call void @filesystem.capture(ptr %code, ptr %native)
  br label %discard
deliver:
  call void @llvm.memcpy.p0.p0.i64(ptr %out, ptr %fresh, i64 $bytes, i1 false)
  ret i64 0
discard:
  %closed.reason = phi i64 [%reason, %close], [5, %close.failed]
  call void $ops.drop(ptr %fresh)
  br i1 %acquisition.ok, label %error, label %propagate
propagate:
  ret i64 %pending
early.failed:
  %early = phi i64 [1, %initial], [2, %acquire]
  call void @filesystem.capture(ptr %code, ptr %native)
  br label %error
preflight:
  br label %error
error:
  %result = phi i64 [-1, %preflight], [1, %initial.match], [%early, %early.failed], [%closed.reason, %discard]
  store i64 %result, ptr %operation, align 8
  call void $ops.init(ptr %out)
  ret i64 0
}

IR;
	}

	/**
	 * Read fields only after the caller received a successful stat result.
	 * @param array<string,int> $layout
	 */
	private function filesystem_snapshot_match(array $layout): void
	{
		$device = $layout['device_offset'];
		$inode = $layout['inode_offset'];
		$identity_align = $layout['identity_alignment'];
		$mode = $layout['mode_offset'];
		$load_mode = self::filesystem_stat_field('%mode', '%mode.addr', $layout['mode_bytes'], 32);
		$device_bytes = $layout['device_bytes'] ?? 8;
		$original_device = self::filesystem_stat_field('%original.device', '%original.device.addr', $device_bytes, 64);
		$observed_device = self::filesystem_stat_field('%observed.device', '%observed.device.addr', $device_bytes, 64);
		$size = $layout['size_offset'];
		$mtime = $layout['mtime_seconds_offset'];
		$word_align = $layout['word_alignment'];
		$mask = $layout['type_mask'];
		$regular = $layout['regular'];
		$this->globals['filesystem.snapshot.match'] = <<<IR
define internal i1 @filesystem.snapshot.match(ptr %observed, i64 %mtime, i64 %size) {
entry:
  %mode.addr = getelementptr inbounds i8, ptr %observed, i64 $mode
  $load_mode
  %type = and i32 %mode, $mask
  %regular = icmp eq i32 %type, $regular
  %size.addr = getelementptr inbounds i8, ptr %observed, i64 $size
  %size.value = load i64, ptr %size.addr, align $word_align
  %size.matches = icmp eq i64 %size, %size.value
  %mtime.addr = getelementptr inbounds i8, ptr %observed, i64 $mtime
  %mtime.value = load i64, ptr %mtime.addr, align $word_align
  %mtime.matches = icmp eq i64 %mtime, %mtime.value
  %metadata.matches = and i1 %size.matches, %mtime.matches
  %matches = and i1 %regular, %metadata.matches
  ret i1 %matches
}

define internal i1 @filesystem.snapshot.same(ptr %original, ptr %observed, i64 %mtime, i64 %size) {
entry:
  %metadata.matches = call i1 @filesystem.snapshot.match(ptr %observed, i64 %mtime, i64 %size)
  %original.device.addr = getelementptr inbounds i8, ptr %original, i64 $device
  $original_device
  %observed.device.addr = getelementptr inbounds i8, ptr %observed, i64 $device
  $observed_device
  %device.matches = icmp eq i64 %original.device, %observed.device
  %original.inode.addr = getelementptr inbounds i8, ptr %original, i64 $inode
  %original.inode = load i64, ptr %original.inode.addr, align $identity_align
  %observed.inode.addr = getelementptr inbounds i8, ptr %observed, i64 $inode
  %observed.inode = load i64, ptr %observed.inode.addr, align $identity_align
  %inode.matches = icmp eq i64 %original.inode, %observed.inode
  %identity.matches = and i1 %device.matches, %inode.matches
  %matches = and i1 %metadata.matches, %identity.matches
  ret i1 %matches
}

IR;
	}
}
