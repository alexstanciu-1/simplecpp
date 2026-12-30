<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Native stdio integration for the trusted readonly text filesystem provider. */
trait Llvm2_Filesystem
{
	/** Deliver only an ordinary text-result alternative to the local result slot. */
	private function filesystem_text_call(lowered_runtime_call $step, string $id): string
	{
		$path = $step->arguments[0]->value;
		$result = $step->result;
		$service = match ($step->operation) {
			'filesystem.snapshot' => 'filesystem-snapshot',
		};
		if ($result?->type !== 'result_string' || !$path instanceof scalar_place || $path->type !== 'string'
			|| ($step->declaration[0] ?? null) !== $service) {
			throw new \LogicException('Unqualified Runtime 2 filesystem text operation');
		}
		$input = 'ptr ' . self::operand($path);
		if ($step->operation === 'filesystem.snapshot') {
			if (count($step->arguments) !== 3) throw new \LogicException('Unqualified Runtime 2 filesystem snapshot arguments');
			foreach (array_slice($step->arguments, 1) as $argument) {
				if ($argument->kind !== 'int' || $argument->value instanceof scalar_place) {
					throw new \LogicException('Unqualified Runtime 2 filesystem snapshot word');
				}
				$input .= ', i64 ' . self::operand($argument->value);
			}
		}
		if (!isset($this->globals[$step->operation])) {
			match ($step->operation) {
				'filesystem.snapshot' => $this->filesystem_snapshot_helper(),
			};
		}
		$type = $this->text_result_type();
		$destination = self::operand($result);
		$label = substr($id, 1);
		$delivery = Llvm2_Return::text_result();
		return "  $id.payload = getelementptr $type, ptr $destination, i32 0, i32 1\n"
			. "  $id = call i64 @{$step->operation}(ptr $id.payload, $input)\n"
			. $delivery->check($id)
			. "  br i1 $id.failed, label %$label.fail, label %$label.ok\n$label.fail:\n"
			. $this->propagate($id) . "$label.ok:\n  store i64 $id, ptr $destination\n";
	}

	/** @return list<string> Writable diagnostic output operands. */
	private static function filesystem_words(lowered_runtime_call $step, int $offset): array
	{
		$args = [];
		foreach (array_slice($step->arguments, $offset) as $argument) {
			if ($argument->kind !== 'int_ref' || !$argument->value instanceof scalar_place || $argument->value->type !== 'i64') {
				throw new \LogicException('Expected a filesystem diagnostic word');
			}
			$args[] = self::operand($argument->value);
		}
		return $args;
	}

	/** Return a count or a private failure reason to the authored provider. */
	private function filesystem_write(lowered_runtime_call $step, string $id): string
	{
		$path = $step->arguments[0]->value;
		$data = $step->arguments[1]->value;
		$result = $step->result;
		if ($result?->type !== 'i64' || count($step->arguments) !== 4 || !$path instanceof scalar_place || $path->type !== 'string'
			|| !$data instanceof scalar_place || $data->type !== 'string'
			|| ($step->declaration[0] ?? null) !== 'filesystem-write') {
			throw new \LogicException('Unqualified Runtime 2 filesystem write');
		}
		if (!isset($this->globals['filesystem.write'])) $this->filesystem_write_helper();
		$args = [self::operand($path), self::operand($data), ...self::filesystem_words($step, 2)];
		return "  $id = call i64 @filesystem.write(ptr " . implode(', ptr ', $args) . ")\n"
			. "  store i64 $id, ptr " . self::operand($result) . "\n";
	}

	/** Publish the checked text-write helper that closes the host stream on completion or failure. */
	private function filesystem_write_helper(): void
	{
		$this->filesystem_path_helper();
		$this->filesystem_capture_helper();
		$ops = $this->text_ops();
		$open_file = $this->external('filesystem_open');
		$write_file = $this->external('filesystem_write');
		$close_file = $this->external('filesystem_close');
		$mode = $this->literal('wb');
		$empty = $this->literal('');
		$this->globals['filesystem.write'] = <<<IR
define internal i64 @filesystem.write(ptr %path.owner, ptr %data.owner, ptr %code, ptr %native) {
entry:
  %path = call ptr @filesystem.path(ptr %path.owner)
  %valid = icmp ne ptr %path, null
  br i1 %valid, label %open, label %invalid
invalid:
  ret i64 -1
open:
  %file = call $open_file(ptr %path, ptr $mode)
  %opened = icmp ne ptr %file, null
  br i1 %opened, label %write, label %open.error
open.error:
  call void @filesystem.capture(ptr %code, ptr %native)
  ret i64 -2
write:
  %data = call {ptr,i64,i64} $ops.view(ptr %data.owner)
  %data.ptr = extractvalue {ptr,i64,i64} %data, 0
  %data.used = extractvalue {ptr,i64,i64} %data, 1
  %data.empty = icmp eq i64 %data.used, 0
  %data.bytes = select i1 %data.empty, ptr $empty, ptr %data.ptr
  %data.without.sentinel = sub i64 %data.used, 1
  %data.size = select i1 %data.empty, i64 0, i64 %data.without.sentinel
  %written = call $write_file(ptr %data.bytes, i64 1, i64 %data.size, ptr %file)
  %written.all = icmp eq i64 %written, %data.size
  br i1 %written.all, label %close, label %short
short:
  call void @filesystem.capture(ptr %code, ptr %native)
  call $close_file(ptr %file)
  ret i64 -3
close:
  %closed = call $close_file(ptr %file)
  %closed.ok = icmp eq i32 %closed, 0
  br i1 %closed.ok, label %success, label %close.error
close.error:
  call void @filesystem.capture(ptr %code, ptr %native)
  ret i64 -3
success:
  ret i64 %written
}

IR;
	}

	/** Read only the qualified field and widen its bit pattern before testing flags or identity. */
	private static function filesystem_stat_field(string $result, string $address, int $bytes, int $bits): string
	{
		$width = 8 * $bytes;
		if ($width === $bits) return "$result = load i$bits, ptr $address, align $bytes";
		if ($width * 2 !== $bits || !in_array($bits, [32, 64], true)) {
			throw new \LogicException('Unqualified Runtime 2 stat field width');
		}
		return "$result.raw = load i$width, ptr $address, align $bytes\n"
			. "  $result = zext i$width $result.raw to i$bits";
	}

	/** Deliver the two fields and regular-file flag from one qualified stat object to the authored provider. */
	private function filesystem_stat_words(lowered_runtime_call $step, string $id): string
	{
		$path = $step->arguments[0]->value;
		if ($step->result?->type !== 'i64' || count($step->arguments) !== 4
			|| ($step->declaration[0] ?? null) !== 'filesystem-measure'
			|| !$path instanceof scalar_place || $path->type !== 'string') {
			throw new \LogicException('Unqualified Runtime 2 filesystem stat call');
		}
		$args = ['ptr ' . self::operand($path)];
		foreach (array_slice($step->arguments, 1) as $argument) {
			$word = $argument->value;
			if ($argument->kind !== 'int_ref' || !$word instanceof scalar_place || $word->type !== 'i64') {
				throw new \LogicException('Unqualified Runtime 2 filesystem stat output');
			}
			$args[] = 'ptr ' . self::operand($word);
		}
		if (!isset($this->globals[$step->operation])) {
			$layout = Llvm2_Target::filesystem_status();
			$this->filesystem_lookup_helper($layout);
			$bytes = $layout['stat_bytes'];
			$load_mode = self::filesystem_stat_field('%mode', '%mode.addr', $layout['mode_bytes'], 32);
			$this->globals[$step->operation] = <<<IR
define internal i32 @filesystem.stat_words(ptr %owner, ptr %mtime.out, ptr %size.out, ptr %regular.out) {
entry:
  %status = alloca [$bytes x i8], align {$layout['stat_alignment']}
  %lookup = call i32 @filesystem.lookup(ptr %owner, ptr %status, i32 0)
  %ok = icmp eq i32 %lookup, 0
  br i1 %ok, label %success, label %failed
success:
  %mode.addr = getelementptr inbounds i8, ptr %status, i64 {$layout['mode_offset']}
  $load_mode
  %kind = and i32 %mode, {$layout['type_mask']}
  %regular = icmp eq i32 %kind, {$layout['regular']}
  %flag = zext i1 %regular to i64
  store i64 %flag, ptr %regular.out
  %mtime.addr = getelementptr inbounds i8, ptr %status, i64 {$layout['mtime_seconds_offset']}
  %size.addr = getelementptr inbounds i8, ptr %status, i64 {$layout['size_offset']}
  %mtime = load i64, ptr %mtime.addr, align {$layout['word_alignment']}
  %size = load i64, ptr %size.addr, align {$layout['word_alignment']}
  store i64 %mtime, ptr %mtime.out
  store i64 %size, ptr %size.out
  ret i32 0
failed:
  ret i32 %lookup
}

IR;
		}
		$input = implode(', ', $args);
		$output = self::operand($step->result);
		return "  $id = call i32 @filesystem.stat_words($input)\n"
			. "  $id.word = zext i32 $id to i64\n  store i64 $id.word, ptr $output\n";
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

	/**
	 * Keep the platform stat object in the helper's stack frame.
	 * @param int[] $layout Qualified native stat geometry and mode constants indexed by field.
	 */
	private function filesystem_status_helper(array $layout): void
	{
		$this->filesystem_lookup_helper($layout);
		$bytes = $layout['stat_bytes'];
		$align = $layout['stat_alignment'];
		$offset = $layout['mode_offset'];
		$load_mode = self::filesystem_stat_field('%mode', '%mode.addr', $layout['mode_bytes'], 32);
		$mask = $layout['type_mask'];
		$this->globals['filesystem.status'] = <<<IR
define internal i1 @filesystem.status(ptr %owner, i32 %flags, i32 %expected) {
entry:
  %status = alloca [$bytes x i8], align $align
  %lookup = call i32 @filesystem.lookup(ptr %owner, ptr %status, i32 %flags)
  %ok = icmp eq i32 %lookup, 0
  br i1 %ok, label %found, label %failed
found:
  %mode.addr = getelementptr inbounds i8, ptr %status, i64 $offset
  $load_mode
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

	/** The trusted filesystem publisher may issue exactly these pathname mutations. */
	private function filesystem_mutation(lowered_runtime_call $step, string $id): string
	{
		$target = match ($step->operation) {
			'filesystem.rename' => 'filesystem_rename',
			'filesystem.mkdir' => 'filesystem_mkdir',
			'filesystem.rmdir' => 'filesystem_rmdir',
			'filesystem.remove' => 'filesystem_remove',
			'filesystem.unlink' => 'filesystem_unlink',
			'filesystem.touch' => 'filesystem_utimensat',
			'filesystem.copy' => 'filesystem_snapshot_open',
			default => throw new \LogicException('Unknown Runtime 2 filesystem mutation'),
		};
		$two_paths = in_array($step->operation, ['filesystem.rename', 'filesystem.copy'], true);
		$result = $step->result;
		if ($result?->type !== 'i64' || count($step->arguments) !== ($two_paths ? 2 : 1)) {
			throw new \LogicException('Unqualified Runtime 2 filesystem mutation');
		}
		$arguments = [];
		foreach ($step->arguments as $argument) {
			$path = $argument->value;
			if (!$path instanceof scalar_place || $path->type !== 'string') {
				throw new \LogicException('Unqualified Runtime 2 filesystem mutation path');
			}
			$arguments[] = 'ptr ' . self::operand($path);
		}
		if (!isset($this->globals[$step->operation])) {
			$name = substr($step->operation, strlen('filesystem.'));
			$direct = Sdk_Target::descriptor()['services']['filesystem']['mutations'][$name] ?? null;
			if ($direct !== null) {
				if ((Llvm2_Target::facts()['external']["filesystem_$name"] ?? null) !== $direct) {
					throw new \RuntimeException("Mismatched filesystem mutation binding for $name");
				}
				$this->filesystem_mutation_helper($step->operation, "filesystem_$name", $two_paths, true);
			} elseif ($step->operation === 'filesystem.touch') $this->filesystem_touch_helper();
			elseif ($step->operation === 'filesystem.copy') $this->filesystem_copy_helper();
			else $this->filesystem_mutation_helper($step->operation, $target, $two_paths);
		}
		$input = implode(', ', $arguments);
		$output = self::operand($result);
		return "  $id = call i1 @{$step->operation}($input)\n"
			. "  $id.word = zext i1 $id to i64\n  store i64 $id.word, ptr $output\n";
	}

	/** Validate the borrowed bytes of every pathname before calling libc. */
	private function filesystem_mutation_helper(string $operation, string $target, bool $two_paths, bool $paths_only = false): void
	{
		$this->filesystem_path_helper();
		$host = $this->external($target);
		$parameters = 'ptr %first.owner';
		$arguments = 'ptr %first';
		$validation = '';
		$valid = '%first.valid';
		if ($two_paths) {
			$parameters .= ', ptr %second.owner';
			$arguments .= ', ptr %second';
			$validation = <<<IR
  %second = call ptr @filesystem.path(ptr %second.owner)
  %second.valid = icmp ne ptr %second, null
  %paths.valid = and i1 %first.valid, %second.valid

IR;
			$valid = '%paths.valid';
		} elseif (!$paths_only && $operation === 'filesystem.mkdir') {
			$mode_type = Llvm2_Target::filesystem_status()['mode_bytes'] === 2 ? 'i16 zeroext' : 'i32';
			$arguments .= ", $mode_type " . Llvm2_Target::filesystem_mkdir_mode();
		}
		$this->globals[$operation] = <<<IR
define internal i1 @$operation($parameters) {
entry:
  %first = call ptr @filesystem.path(ptr %first.owner)
  %first.valid = icmp ne ptr %first, null
$validation  br i1 $valid, label %mutate, label %failed
mutate:
  %code = call $host($arguments)
  %ok = icmp eq i32 %code, 0
  ret i1 %ok
failed:
  ret i1 false
}

IR;
	}

	/** Update mtime alone and use append-mode creation only when the path is missing. */
	private function filesystem_touch_helper(): void
	{
		$this->filesystem_path_helper();
		$facts = Llvm2_Target::filesystem_touch();
		$update = $this->external('filesystem_utimensat');
		$errno = $this->external('filesystem_snapshot_errno');
		$open = $this->external('filesystem_open');
		$close = $this->external('filesystem_close');
		$mode = $this->literal('ab');
		$bytes = 2 * $facts['timespec_bytes'];
		$mtime = $facts['timespec_bytes'] + $facts['nanos_offset'];
		$this->globals['filesystem.touch'] = <<<IR
define internal i1 @filesystem.touch(ptr %owner) {
entry:
  %path = call ptr @filesystem.path(ptr %owner)
  %valid = icmp ne ptr %path, null
  br i1 %valid, label %update, label %failed
update:
  %times = alloca [$bytes x i8], align {$facts['timespec_alignment']}
  store [$bytes x i8] zeroinitializer, ptr %times, align {$facts['timespec_alignment']}
  %atime = getelementptr inbounds i8, ptr %times, i64 {$facts['nanos_offset']}
  %mtime = getelementptr inbounds i8, ptr %times, i64 $mtime
  store i64 {$facts['time_omit']}, ptr %atime
  store i64 {$facts['time_now']}, ptr %mtime
  %updated = call $update(i32 {$facts['current_directory']}, ptr %path, ptr %times, i32 0)
  %ok = icmp eq i32 %updated, 0
  br i1 %ok, label %done, label %inspect
inspect:
  %errno = call $errno()
  %code = load i32, ptr %errno, align {$facts['errno_alignment']}
  %missing = icmp eq i32 %code, {$facts['no_entry']}
  br i1 %missing, label %create, label %failed
create:
  %file = call $open(ptr %path, ptr $mode)
  %opened = icmp ne ptr %file, null
  br i1 %opened, label %close, label %failed
close:
  %closed = call $close(ptr %file)
  %success = icmp eq i32 %closed, 0
  ret i1 %success
done:
  ret i1 true
failed:
  ret i1 false
}

IR;
	}

	/**
	 * Reject NUL paths before observing one host status object.
	 * @param int[] $layout Qualified native stat geometry and directory selector indexed by field.
	 */
	private function filesystem_lookup_helper(array $layout): void
	{
		if (isset($this->globals['filesystem.lookup'])) return;
		if (isset(Sdk_Target::descriptor()['services']['filesystem']['status'])) {
			$host = $this->external('filesystem_status');
			$ops = $this->text_ops();
			$this->globals['filesystem.lookup'] = <<<IR
define internal i32 @filesystem.lookup(ptr %owner, ptr %status, i32 %flags) {
entry:
  %path = call {ptr,i64,i64} $ops.view(ptr %owner)
  %data = extractvalue {ptr,i64,i64} %path, 0
  %span = extractvalue {ptr,i64,i64} %path, 1
  %empty = icmp eq i64 %span, 0
  %count = sub i64 %span, 1
  %length = select i1 %empty, i64 0, i64 %count
  %mtime = getelementptr inbounds i8, ptr %status, i64 {$layout['mtime_seconds_offset']}
  %size = getelementptr inbounds i8, ptr %status, i64 {$layout['size_offset']}
  %code = call $host(ptr %data, i64 %length, i32 %flags, ptr %status, ptr %mtime, ptr %size)
  ret i32 %code
}

IR;
			return;
		}
		$this->filesystem_path_helper();
		$host = $this->external('filesystem_fstatat');
		$cwd = $layout['current_directory'];
		$errno = $this->external('filesystem_snapshot_errno');
		$alignment = Llvm2_Target::filesystem_snapshot()['errno_alignment'];
		$this->globals['filesystem.lookup'] = <<<IR
define internal i32 @filesystem.lookup(ptr %owner, ptr %status, i32 %flags) {
entry:
  %path = call ptr @filesystem.path(ptr %owner)
  %valid = icmp ne ptr %path, null
  br i1 %valid, label %lookup, label %failed
lookup:
  %code = call $host(i32 $cwd, ptr %path, ptr %status, i32 %flags)
  %ok = icmp eq i32 %code, 0
  br i1 %ok, label %success, label %failure
success:
  ret i32 0
failure:
  %location = call $errno()
  %native = load i32, ptr %location, align $alignment
  ret i32 %native
failed:
  ret i32 -1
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

	/** Read a provider's saved path failure before dropping any temporary. */
	private function filesystem_path_failure(): string
	{
		$source = Sdk_Target::descriptor()['services']['filesystem']['external']['filesystem_path_error'] ?? null;
		if ($source !== null) {
			if ((Llvm2_Target::facts()['external']['filesystem_path_error'] ?? null) !== $source) {
				throw new \RuntimeException('Mismatched filesystem error service');
			}
			$error = $this->external('filesystem_path_error');
			return "  %native = call $error()\n";
		}
		$errno = $this->external('filesystem_snapshot_errno');
		return "  %address = call $errno()\n  %native = load i32, ptr %address, align 4\n";
	}

	/** Snapshot both the C diagnostic and any native companion code before cleanup. */
	private function filesystem_capture_helper(): void
	{
		if (isset($this->globals['filesystem.capture'])) return;
		$errno = $this->external('filesystem_snapshot_errno');
		$source = Sdk_Target::descriptor()['services']['filesystem']['external']['filesystem_file_code'] ?? null;
		$native = '0';
		$load = '';
		if ($source !== null) {
			if ((Llvm2_Target::facts()['external']['filesystem_file_code'] ?? null) !== $source) {
				throw new \RuntimeException('Mismatched filesystem diagnostic service');
			}
			$call = $this->external('filesystem_file_code');
			$load = "  %original = call $call()\n";
			$native = '%original';
		}
		$this->globals['filesystem.capture'] = <<<IR
define internal void @filesystem.capture(ptr %code, ptr %native) {
entry:
  %location = call $errno()
  %raw = load i32, ptr %location, align 4
  %word = sext i32 %raw to i64
{$load}  store i64 %word, ptr %code, align 8
  store i64 $native, ptr %native, align 8
  ret void
}

IR;
	}

	/** The provider receives owned text and failure details. Only acquisition failure unwinds. */
	private function filesystem_owned_text(lowered_runtime_call $step, string $id): string
	{
		$path = $step->arguments[0]->value;
		[$service, $outputs] = match ($step->operation) {
			'filesystem.realpath' => ['filesystem-realpath', 1],
			'filesystem.stage' => ['filesystem-stage', 3],
			'filesystem.read' => ['filesystem-read', 3],
		};
		if (($step->declaration[0] ?? null) !== $service || count($step->arguments) !== 1 + $outputs
			|| !$path instanceof scalar_place || $path->type !== 'string' || $step->result?->type !== 'string') {
			throw new \LogicException('Unqualified Runtime 2 path operation');
		}
		$args = [self::operand($step->result), self::operand($path)];
		array_push($args, ...self::filesystem_words($step, 1));
		if (!isset($this->globals[$step->operation])) {
			match ($step->operation) {
				'filesystem.realpath' => $this->filesystem_realpath_helper(),
				'filesystem.stage' => $this->filesystem_stage_helper(),
				'filesystem.read' => $this->filesystem_read_helper(),
			};
		}
		$label = substr($id, 1);
		return "  $id = call i64 @{$step->operation}(ptr " . implode(', ptr ', $args) . ")\n  $id.failed = icmp ne i64 $id, 0\n"
			. "  br i1 $id.failed, label %$label.fail, label %$label.ok\n$label.fail:\n"
			. $this->propagate($id) . "$label.ok:\n";
	}

	/** Copy a successful libc resolution before releasing it and publishing owned text. */
	private function filesystem_realpath_helper(): void
	{
		$this->filesystem_path_helper();
		$capture = $this->filesystem_path_failure();
		$key = $this->text_key();
		$text = $this->buffer_type($key);
		$bytes = compact_buffer::bytes($key);
		$ops = $this->text_ops();
		$resolve = $this->external('filesystem_realpath');
		$measure = $this->external('c_string_length');
		$release = $this->external('release');
		$append = '@' . Llvm2_Target::text()['roles']['append_text']['name'];
		$this->globals['append_text'] = "declare i64 $append(ptr, ptr)\n";
		$dot = $this->literal('.');
		$allocation_failed = self::diagnostic('allocation_failed');
		$this->globals['filesystem.realpath'] = <<<IR
define internal i64 @filesystem.realpath(ptr %out, ptr %path.owner, ptr %code) {
entry:
  store i64 0, ptr %code, align 8
  %fresh = alloca $text, align 8
  %view = alloca {ptr,i64,i64}, align 8
  %path = call ptr @filesystem.path(ptr %path.owner)
  %valid = icmp ne ptr %path, null
  br i1 %valid, label %resolve, label %invalid
resolve:
  %first = load i8, ptr %path, align 1
  %empty = icmp eq i8 %first, 0
  %input = select i1 %empty, ptr $dot, ptr %path
  %resolved = call $resolve(ptr %input, ptr null)
  %found = icmp ne ptr %resolved, null
  br i1 %found, label %prepare, label %error
prepare:
  call void $ops.init(ptr %fresh)
  %length = call $measure(ptr %resolved)
  %fits = icmp ule i64 %length, 9223372036854775806
  br i1 %fits, label %copy, label %release
copy:
  %used = add nuw nsw i64 %length, 1
  %range.0 = insertvalue {ptr,i64,i64} poison, ptr %resolved, 0
  %range.1 = insertvalue {ptr,i64,i64} %range.0, i64 %used, 1
  %range = insertvalue {ptr,i64,i64} %range.1, i64 %used, 2
  store {ptr,i64,i64} %range, ptr %view, align 8
  %copied = call i64 $append(ptr %fresh, ptr %view)
  br label %release
release:
  %state = phi i64 [$allocation_failed, %prepare], [%copied, %copy]
  call $release(ptr %resolved)
  %ok = icmp eq i64 %state, 0
  br i1 %ok, label %success, label %failed
success:
  call void @llvm.memcpy.p0.p0.i64(ptr %out, ptr %fresh, i64 $bytes, i1 false)
  ret i64 0
failed:
  call void $ops.drop(ptr %fresh)
  ret i64 %state
error:
{$capture}  %number = zext i32 %native to i64
  %known = icmp ne i32 %native, 0
  %reason = select i1 %known, i64 %number, i64 -1
  store i64 %reason, ptr %code, align 8
  br label %empty.result
invalid:
  store i64 -1, ptr %code, align 8
  br label %empty.result
empty.result:
  call void $ops.init(ptr %out)
  ret i64 0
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
		$this->filesystem_capture_helper();
		$append = '@' . Llvm2_Target::text()['roles']['append_text']['name'];
		$this->globals['append_text'] = "declare i64 $append(ptr, ptr)\n";
		$open_file = $this->external('filesystem_open');
		$read_file = $this->external('filesystem_read');
		$read_error = $this->external('filesystem_read_error');
		$close_file = $this->external('filesystem_close');
		$mode = $this->literal('rb');
		$this->globals['filesystem.read'] = <<<IR
define internal i64 @filesystem.read(ptr %out, ptr %path.owner, ptr %code, ptr %native, ptr %operation) {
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
  br i1 %opened, label %start, label %open.error
open.error:
  call void @filesystem.capture(ptr %code, ptr %native)
  br label %error
start:
  call void $ops.init(ptr %fresh)
  br label %read
read:
  %total = phi i64 [0, %start], [%next, %appended]
  %count = call $read_file(ptr %chunk, i64 1, i64 8192, ptr %file)
  %short = icmp ult i64 %count, 8192
  br i1 %short, label %read.status, label %length
read.status:
  call void @filesystem.capture(ptr %code, ptr %native)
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
  %reason = phi i64 [-1, %entry], [1, %open.error], [2, %close.read.error], [-2, %close.large]
  store i64 %reason, ptr %operation, align 8
  call void $ops.init(ptr %out)
  ret i64 0
}

IR;
	}
}
