<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Native descriptor copy for the qualified filesystem provider.
 * Stage 3 M15 preserve descriptor ownership around native copy calls.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::ABI, Responsibility::LLVM_INSTRUCTIONS)]
#[MigrationPending('M15')]
trait Llvm2_Filesystem_Copy
{
	/** Compare open file identities before truncation and close both descriptors on every exit. */
	private function filesystem_copy_helper(): void
	{
		$this->filesystem_path_helper();
		$facts = Llvm2_Target::filesystem_copy();
		$open = $this->external('filesystem_snapshot_open');
		$close = $this->external('filesystem_snapshot_close');
		$path_stat = $this->external('filesystem_fstatat');
		$stat = $this->external('filesystem_snapshot_fstat');
		$truncate = $this->external('filesystem_copy_truncate');
		$chmod = $this->external('filesystem_copy_chmod');
		$errno = $this->external('filesystem_snapshot_errno');
		$read_flags = $facts['open_readonly'] | $facts['open_nonblocking'] | $facts['open_close_on_exec'];
		$write_flags = $facts['open_writeonly'] | $facts['open_nonblocking'] | $facts['open_close_on_exec'];
		$create_flags = $write_flags | $facts['open_create'];
		$stat_type = "[{$facts['stat_bytes']} x i8]";
		$mode_bytes = $facts['mode_bytes'];
		$device_bytes = $facts['device_bytes'] ?? 8;
		$source_path_mode = self::filesystem_stat_field('%source.path.mode', '%source.mode.addr', $mode_bytes, 32);
		$source_mode = self::filesystem_stat_field('%source.mode', '%source.mode.addr', $mode_bytes, 32);
		$source_dev = self::filesystem_stat_field('%source.dev', '%source.dev.addr', $device_bytes, 64);
		$destination_path_mode = self::filesystem_stat_field('%destination.path.mode', '%destination.mode.addr', $mode_bytes, 32);
		$destination_mode = self::filesystem_stat_field('%destination.mode', '%destination.mode.addr', $mode_bytes, 32);
		$destination_dev = self::filesystem_stat_field('%destination.dev', '%destination.dev.addr', $device_bytes, 64);
		$change_mode = $mode_bytes === 2
			? "%permissions.mode = trunc i32 %permissions to i16\n  %changed = call $chmod(i32 %destination, i16 zeroext %permissions.mode)"
			: "%changed = call $chmod(i32 %destination, i32 %permissions)";
		$this->filesystem_copy_bytes($facts);
		$this->globals['filesystem.copy'] = <<<IR
define internal i1 @filesystem.copy(ptr %source.owner, ptr %destination.owner) {
entry:
  %source.path = call ptr @filesystem.path(ptr %source.owner)
  %destination.path = call ptr @filesystem.path(ptr %destination.owner)
  %source.valid = icmp ne ptr %source.path, null
  %destination.valid = icmp ne ptr %destination.path, null
  %paths.valid = and i1 %source.valid, %destination.valid
  br i1 %paths.valid, label %inspect.paths, label %failed
inspect.paths:
  %source.info = alloca $stat_type, align {$facts['stat_alignment']}
  %destination.info = alloca $stat_type, align {$facts['stat_alignment']}
  %source.mode.addr = getelementptr inbounds i8, ptr %source.info, i64 {$facts['mode_offset']}
  %destination.mode.addr = getelementptr inbounds i8, ptr %destination.info, i64 {$facts['mode_offset']}
  %source.path.status = call $path_stat(i32 {$facts['current_directory']}, ptr %source.path, ptr %source.info, i32 0)
  %source.exists = icmp eq i32 %source.path.status, 0
  br i1 %source.exists, label %check.source.path, label %failed
check.source.path:
  $source_path_mode
  %source.path.type = and i32 %source.path.mode, {$facts['type_mask']}
  %source.path.regular = icmp eq i32 %source.path.type, {$facts['regular']}
  br i1 %source.path.regular, label %inspect.destination.path, label %failed
inspect.destination.path:
  %destination.path.status = call $path_stat(i32 {$facts['current_directory']}, ptr %destination.path, ptr %destination.info, i32 0)
  %destination.exists = icmp eq i32 %destination.path.status, 0
  br i1 %destination.exists, label %check.destination.path, label %check.destination.missing
check.destination.path:
  $destination_path_mode
  %destination.path.type = and i32 %destination.path.mode, {$facts['type_mask']}
  %destination.path.regular = icmp eq i32 %destination.path.type, {$facts['regular']}
  br i1 %destination.path.regular, label %open.source, label %failed
check.destination.missing:
  %errno.addr = call $errno()
  %path.error = load i32, ptr %errno.addr, align {$facts['errno_alignment']}
  %missing = icmp eq i32 %path.error, {$facts['no_entry']}
  br i1 %missing, label %open.source, label %failed
open.source:
  %source = call $open(ptr %source.path, i32 $read_flags)
  %source.open = icmp sge i32 %source, 0
  br i1 %source.open, label %inspect.source, label %failed
inspect.source:
  %source.status = call $stat(i32 %source, ptr %source.info)
  %source.stat.ok = icmp eq i32 %source.status, 0
  br i1 %source.stat.ok, label %check.source, label %close.source
check.source:
  $source_mode
  %source.type = and i32 %source.mode, {$facts['type_mask']}
  %source.regular = icmp eq i32 %source.type, {$facts['regular']}
  br i1 %source.regular, label %open.destination, label %close.source
open.destination:
  %permissions = and i32 %source.mode, {$facts['permission_mask']}
  %destination.flags = select i1 %destination.exists, i32 $write_flags, i32 $create_flags
  %destination = call $open(ptr %destination.path, i32 %destination.flags, i32 %permissions)
  %destination.open = icmp sge i32 %destination, 0
  br i1 %destination.open, label %inspect.destination, label %close.source
inspect.destination:
  %destination.status = call $stat(i32 %destination, ptr %destination.info)
  %destination.stat.ok = icmp eq i32 %destination.status, 0
  br i1 %destination.stat.ok, label %check.destination, label %close.destination
check.destination:
  $destination_mode
  %destination.type = and i32 %destination.mode, {$facts['type_mask']}
  %destination.regular = icmp eq i32 %destination.type, {$facts['regular']}
  %source.dev.addr = getelementptr inbounds i8, ptr %source.info, i64 {$facts['device_offset']}
  %destination.dev.addr = getelementptr inbounds i8, ptr %destination.info, i64 {$facts['device_offset']}
  %source.ino.addr = getelementptr inbounds i8, ptr %source.info, i64 {$facts['inode_offset']}
  %destination.ino.addr = getelementptr inbounds i8, ptr %destination.info, i64 {$facts['inode_offset']}
  $source_dev
  $destination_dev
  %source.ino = load i64, ptr %source.ino.addr, align {$facts['identity_alignment']}
  %destination.ino = load i64, ptr %destination.ino.addr, align {$facts['identity_alignment']}
  %different.dev = icmp ne i64 %source.dev, %destination.dev
  %different.ino = icmp ne i64 %source.ino, %destination.ino
  %different = or i1 %different.dev, %different.ino
  %safe = and i1 %different, %destination.regular
  br i1 %safe, label %check.permissions, label %close.destination
check.permissions:
  br i1 %destination.exists, label %permissions.set, label %resize
permissions.set:
  $change_mode
  %permissions.ok = icmp eq i32 %changed, 0
  br i1 %permissions.ok, label %resize, label %close.destination
resize:
  %truncated = call $truncate(i32 %destination, i64 0)
  %truncate.ok = icmp eq i32 %truncated, 0
  br i1 %truncate.ok, label %transfer, label %close.destination
transfer:
  %copied = call i1 @filesystem.copy.bytes(i32 %source, i32 %destination)
  br label %close.destination
close.destination:
  %copy.ok = phi i1 [false, %inspect.destination], [false, %check.destination], [false, %permissions.set], [false, %resize], [%copied, %transfer]
  %destination.closed = call $close(i32 %destination)
  %destination.close.ok = icmp eq i32 %destination.closed, 0
  %destination.ok = and i1 %copy.ok, %destination.close.ok
  br label %close.source
close.source:
  %done = phi i1 [false, %inspect.source], [false, %check.source], [false, %open.destination], [%destination.ok, %close.destination]
  %source.closed = call $close(i32 %source)
  %source.close.ok = icmp eq i32 %source.closed, 0
  %ok = and i1 %done, %source.close.ok
  ret i1 %ok
failed:
  ret i1 false
}

IR;
	}

	/**
	 * Keep memory bounded and retry interrupted transfers without replaying written bytes.
	 * @param int[] $facts Qualified descriptor read and error facts indexed by field.
	 */
	private function filesystem_copy_bytes(array $facts): void
	{
		$read = $this->external('filesystem_snapshot_read');
		$write = $this->external('write');
		$errno = $this->external('filesystem_snapshot_errno');
		$capacity = 16384;
		$this->globals['filesystem.copy.bytes'] = <<<IR
define internal i1 @filesystem.copy.bytes(i32 %source, i32 %destination) {
entry:
  %buffer = alloca [$capacity x i8], align 16
  br label %read
read:
  %count = call $read(i32 %source, ptr %buffer, i64 $capacity)
  %read.failed = icmp slt i64 %count, 0
  br i1 %read.failed, label %read.error, label %read.done
read.error:
  %read.errno.addr = call $errno()
  %read.errno = load i32, ptr %read.errno.addr, align {$facts['errno_alignment']}
  %read.retry = icmp eq i32 %read.errno, {$facts['interrupted']}
  br i1 %read.retry, label %read, label %failed
read.done:
  %eof = icmp eq i64 %count, 0
  br i1 %eof, label %done, label %write
write:
  %offset = phi i64 [0, %read.done], [%next, %write.done], [%offset, %write.error]
  %remaining = sub i64 %count, %offset
  %bytes = getelementptr inbounds i8, ptr %buffer, i64 %offset
  %written = call $write(i32 %destination, ptr %bytes, i64 %remaining)
  %write.ok = icmp sgt i64 %written, 0
  br i1 %write.ok, label %write.done, label %write.status
write.status:
  %short = icmp eq i64 %written, 0
  br i1 %short, label %failed, label %write.error
write.error:
  %write.errno.addr = call $errno()
  %write.errno = load i32, ptr %write.errno.addr, align {$facts['errno_alignment']}
  %write.retry = icmp eq i32 %write.errno, {$facts['interrupted']}
  br i1 %write.retry, label %write, label %failed
write.done:
  %next = add i64 %offset, %written
  %complete = icmp eq i64 %next, %count
  br i1 %complete, label %read, label %write
done:
  ret i1 true
failed:
  ret i1 false
}

IR;
	}
}
