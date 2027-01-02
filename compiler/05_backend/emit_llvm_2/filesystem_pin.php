<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Qualify descriptor and stat operations. The authored provider owns every acquired descriptor.
 * Stage 3 M15 bind descriptor and stat projections from target facts.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::ABI, Responsibility::LLVM_INSTRUCTIONS)]
#[MigrationPending('M15')]
trait Llvm2_Filesystem_Pin
{
	/** Translate the private lock operations into host calls while preserving the explicit errno convention. */
	private function filesystem_lock(lowered_runtime_call $step, string $id): string
	{
		$role = substr($step->operation, strlen('filesystem.lock_'));
		$errno = $this->external('filesystem_snapshot_errno');
		if ($role === 'restore_errno') {
			$saved = self::operand($step->arguments[0]->value);
			return "  $id.errno = call $errno()\n  $id.saved = trunc i64 $saved to i32\n"
				. "  store i32 $id.saved, ptr $id.errno, align 4\n";
		}
		if ($step->result?->type !== 'i64') throw new \LogicException('Expected a file lock host result');
		$out = self::operand($step->result);
		$layout = Llvm2_Target::filesystem_lock();
		if ($role === 'would_block') {
			$code = $layout['would_block'] ?? 11;
			return "  store i64 $code, ptr $out\n";
		}
		if (in_array($role, ['open_base', 'open_no_follow', 'open_readwrite', 'open_create'], true)) {
			$flag = $role === 'open_base' ? $layout['open_close_on_exec'] | $layout['open_nonblocking'] : $layout[$role];
			return "  store i64 $flag, ptr $out\n";
		}
		$external = Llvm2_Target::filesystem_lock_external();
		if ($role === 'errno') {
			return "  $id.errno = call $errno()\n  $id.code = load i32, ptr $id.errno, align 4\n"
				. "  $id.word = zext i32 $id.code to i64\n  store i64 $id.word, ptr $out\n";
		}
		if ($role === 'process') {
			$host = $this->external('lock_getpid', $external);
			return "  $id.pid = call $host()\n  $id.word = sext i32 $id.pid to i64\n  store i64 $id.word, ptr $out\n";
		}
		$first = $step->arguments[0]->value;
		$label = substr($id, 1);
		if ($role === 'open') {
			$host = isset($external['lock_open']) ? $this->external('lock_open', $external) : $this->external('filesystem_snapshot_open');
			$flags = self::operand($step->arguments[1]->value);
			$text = $this->view($first, $id) . "  $id.flags = trunc i64 $flags to i32\n"
				. "  $id.raw = call $host(ptr $id.data, i32 $id.flags, i32 {$layout['create_mode']})\n"
				. "  $id.value = sext i32 $id.raw to i64\n";
		} else {
			$descriptor = self::operand($first);
			$text = "  $id.fd = trunc i64 $descriptor to i32\n";
			if ($role === 'apply') {
				$host = $this->external('lock_flock', $external);
				$operation = self::operand($step->arguments[1]->value);
				$text .= "  $id.op = trunc i64 $operation to i32\n  $id.raw = call $host(i32 $id.fd, i32 $id.op)\n";
			} elseif ($role === 'close') {
				$host = $this->external('filesystem_snapshot_close');
				$text .= "  $id.raw = call $host(i32 $id.fd)\n";
			} else {
				throw new \LogicException('Unknown file lock host operation');
			}
			$text .= "  $id.value = add i64 0, 0\n";
		}
		$negative = $role === 'open' ? "  $id.error = sub i64 0, $id.failure\n" : "  $id.error = add i64 $id.failure, 0\n";
		return $text . "  $id.ok = icmp sge i32 $id.raw, 0\n  br i1 $id.ok, label %$label.valid, label %$label.failed\n"
			. "$label.valid:\n  store i64 $id.value, ptr $out\n  br label %$label.done\n"
			. "$label.failed:\n  $id.errno = call $errno()\n  $id.code = load i32, ptr $id.errno, align 4\n"
			. "  $id.failure = zext i32 $id.code to i64\n" . $negative
			. "  store i64 $id.error, ptr $out\n  br label %$label.done\n$label.done:\n";
	}

	/** Dispatch descriptor open, close and observation through the checked pin operations. */
	private function filesystem_pin(lowered_runtime_call $step, string $id): string
	{
		$facts = Llvm2_Target::filesystem_snapshot();
		$role = substr($step->operation, strlen('filesystem.pin_'));
		$arguments = array_column($step->arguments, 'value');
		$first = $arguments[0];
		$input = self::operand($first);
		$errno = $this->external('filesystem_snapshot_errno');
		if ($role === 'close') {
			$close = $this->external('filesystem_snapshot_close');
			return "  $id.fd = trunc i64 $input to i32\n  $id.errno = call $errno()\n"
				. "  $id.saved = load i32, ptr $id.errno, align 4\n"
				. "  call $close(i32 $id.fd)\n  store i32 $id.saved, ptr $id.errno, align 4\n";
		}
		if ($step->result === null) throw new \LogicException('Expected a file pin host result');
		$out = self::operand($step->result);
		if ($role === 'open') {
			$open = $this->external('filesystem_snapshot_open');
			$flags = $facts['open_readonly'] | $facts['open_close_on_exec'] | $facts['open_no_follow'] | $facts['open_nonblocking'];
			$label = substr($id, 1);
			return $this->view($first, $id) . "  $id.fd = call $open(ptr $id.data, i32 $flags)\n"
				. "  $id.ok = icmp sge i32 $id.fd, 0\n  br i1 $id.ok, label %$label.valid, label %$label.failed\n"
				. "$label.valid:\n  $id.value = sext i32 $id.fd to i64\n  store i64 $id.value, ptr $out\n  br label %$label.done\n"
				. "$label.failed:\n  $id.errno = call $errno()\n  $id.code = load i32, ptr $id.errno, align 4\n"
				. "  $id.failure = zext i32 $id.code to i64\n  $id.negative = sub i64 0, $id.failure\n"
				. "  store i64 $id.negative, ptr $out\n  br label %$label.done\n$label.done:\n";
		}
		if ($role === 'fstat' || $role === 'lstat') {
			return $this->filesystem_pin_stat($role, $first, $arguments, $out, $id, $facts, $errno);
		}
		return $this->filesystem_pin_text($role, $arguments, $out, $id, $errno);
	}

	/**
	 * Read descriptor or path identity into temporary stat storage before publishing the qualified fields.
	 * @param (scalar_place|string|int)[] $arguments Prepared host operands in parameter order.
	 * @param int[] $facts Validated stat and descriptor geometry indexed by field.
	 */
	private function filesystem_pin_stat(string $role, mixed $first, array $arguments, string $out, string $id, array $facts, string $errno): string
	{
		$host = $this->external("filesystem_snapshot_$role");
		$device = self::operand($arguments[1]);
		$inode = self::operand($arguments[2]);
		$regular = self::operand($arguments[3]);
		if ($role === 'lstat') {
			$text = $this->view($first, $id);
			$input = "ptr $id.data";
		} else {
			$text = "  $id.fd = trunc i64 " . self::operand($first) . " to i32\n";
			$input = "i32 $id.fd";
		}
		$label = substr($id, 1);
		$load_device = self::filesystem_stat_field("$id.device", "$id.device.ptr", $facts['device_bytes'] ?? 8, 64);
		$load_mode = self::filesystem_stat_field("$id.mode", "$id.mode.ptr", $facts['mode_bytes'], 32);
		return $text . <<<IR
  $id.stat = alloca [{$facts['stat_bytes']} x i8], align {$facts['stat_alignment']}
  $id.result = call $host($input, ptr $id.stat)
  $id.ok = icmp eq i32 $id.result, 0
  br i1 $id.ok, label %$label.valid, label %$label.error
$label.valid:
  $id.device.ptr = getelementptr inbounds i8, ptr $id.stat, i64 {$facts['device_offset']}
  $id.inode.ptr = getelementptr inbounds i8, ptr $id.stat, i64 {$facts['inode_offset']}
  $id.mode.ptr = getelementptr inbounds i8, ptr $id.stat, i64 {$facts['mode_offset']}
  $load_device
  $id.inode = load i64, ptr $id.inode.ptr, align 8
  $load_mode
  $id.type = and i32 $id.mode, {$facts['type_mask']}
  $id.regular = icmp eq i32 $id.type, {$facts['regular']}
  $id.word = zext i1 $id.regular to i64
  store i64 $id.device, ptr $device
  store i64 $id.inode, ptr $inode
  store i64 $id.word, ptr $regular
  store i64 0, ptr $out
  br label %$label.done
$label.error:
  $id.errno = call $errno()
  $id.code = load i32, ptr $id.errno, align 4
  $id.failure = zext i32 $id.code to i64
  store i64 $id.failure, ptr $out
  br label %$label.done
$label.done:

IR;
	}

	/**
	 * Call the matching pinned-text helper and propagate its tagged failure.
	 * @param (scalar_place|string|int)[] $arguments Prepared host operands in parameter order.
	 */
	private function filesystem_pin_text(string $role, array $arguments, string $out, string $id, string $errno): string
	{
		$name = 'filesystem.pin_' . $role;
		$first = self::operand($arguments[0]);
		$input = "ptr $out, i64 $first";
		if ($role === 'read') $input .= ', i64 ' . self::operand($arguments[1]) . ', ptr ' . self::operand($arguments[2]);
		if (!isset($this->globals[$name])) $this->globals[$name] = $this->filesystem_pin_text_helper($role, $errno);
		$label = substr($id, 1);
		return "  $id.state = call i64 @$name($input)\n"
			. "  $id.failed = icmp ne i64 $id.state, 0\n"
			. "  br i1 $id.failed, label %$label.fail, label %$label.ok\n$label.fail:\n"
			. $this->propagate("$id.state") . "$label.ok:\n";
	}

	/** Build the pinned-text adapter with the qualified host signature and owned output handling. */
	private function filesystem_pin_text_helper(string $role, string $errno): string
	{
		$id = '%pin';
		$first = '%arg';
		$out = '%out';
		$parameters = 'ptr %out, i64 %arg';
		$external = Llvm2_Target::filesystem_pin_external();
		$label = substr($id, 1);
		$ops = $this->text_ops();
		$append = '@' . Llvm2_Target::text()['roles']['append_text']['name'];
		$this->globals['append_text'] = "declare i64 $append(ptr, ptr)\n";
		$text = "  call void $ops.init(ptr $out)\n  $id.arg = trunc i64 $first to i32\n";
		if ($role === 'read') {
			$host = $this->external('pin_pread', $external);
			$parameters .= ', i64 %offset, ptr %status';
			$offset = '%offset';
			$status = '%status';
			$text .= <<<IR
  $id.data = alloca [8193 x i8], align 16
  $id.count = call $host(i32 $id.arg, ptr $id.data, i64 8192, i64 $offset)
  $id.failed = icmp slt i64 $id.count, 0
  br i1 $id.failed, label %$label.read_error, label %$label.read
$label.read_error:
  $id.errno = call $errno()
  $id.code = load i32, ptr $id.errno, align 4
  $id.failure = zext i32 $id.code to i64
  store i64 $id.failure, ptr $status
  br label %$label.done
$label.read:
  store i64 0, ptr $status
  $id.empty = icmp eq i64 $id.count, 0
  br i1 $id.empty, label %$label.done, label %$label.copy
$label.copy:
  $id.end = getelementptr inbounds i8, ptr $id.data, i64 $id.count
  store i8 0, ptr $id.end

IR;
		} else {
			$host = $this->external('pin_strerror', $external);
			$strlen = $this->external('pin_strlen', $external);
			$text .= "  $id.buffer = alloca [256 x i8], align 8\n";
			if ($external['pin_strerror'][1] === 'i32') {
				$fallback = $this->literal('Unknown error');
				$text .= "  $id.status = call $host(i32 $id.arg, ptr $id.buffer, i64 256)\n"
					. "  $id.success = icmp eq i32 $id.status, 0\n"
					. "  $id.data = select i1 $id.success, ptr $id.buffer, ptr $fallback\n";
			} else {
				$text .= "  $id.data = call $host(i32 $id.arg, ptr $id.buffer, i64 256)\n";
			}
			$text .= "  $id.count = call $strlen(ptr $id.data)\n";
		}
		return "define internal i64 @filesystem.pin_$role($parameters) {\nentry:\n" . $text . <<<IR
  $id.used = add nuw i64 $id.count, 1
  $id.span = alloca {ptr,i64,i64}, align 8
  $id.view.0 = insertvalue {ptr,i64,i64} poison, ptr $id.data, 0
  $id.view.1 = insertvalue {ptr,i64,i64} $id.view.0, i64 $id.used, 1
  $id.view.2 = insertvalue {ptr,i64,i64} $id.view.1, i64 $id.used, 2
  store {ptr,i64,i64} $id.view.2, ptr $id.span, align 8
  $id.state = call i64 $append(ptr $out, ptr $id.span)
  $id.ok = icmp eq i64 $id.state, 0
  br i1 $id.ok, label %$label.done, label %$label.alloc
$label.alloc:
  call void $ops.drop(ptr $out)
  ret i64 $id.state
$label.done:
  ret i64 0
}

IR;
	}
}
