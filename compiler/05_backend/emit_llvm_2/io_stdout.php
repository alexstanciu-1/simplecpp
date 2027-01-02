<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Buffered echo and ordinary stream delivery share the selected libc stdout stream.
 * Stage 3 M15 route buffered output through the selected stream provider.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::ABI, Responsibility::LLVM_INSTRUCTIONS)]
#[MigrationPending('M15')]
trait Llvm2_Io_Stdout
{
	/** Send an authored form warning to stderr without changing its pending result. */
	private function form_stderr_warning(lowered_runtime_call $step, string $id): string
	{
		$data = $step->arguments[0]->value ?? null;
		if (count($step->arguments) !== 1 || !$data instanceof scalar_place || $data->type !== 'string'
			|| $step->result !== null || ($step->declaration[0] ?? null) !== Runtime_Requirements::FORM_WARNING) {
			throw new \LogicException('Unqualified Runtime 2 form warning');
		}
		$this->requirements->need(Runtime_Requirements::FORM_WARNING);
		$size = substr($id, 1) . '.length';
		return $this->text_call('size_of', [self::operand($data)], $size) . $this->view($data, $id)
			. '  call ' . $this->external('write') . "(i32 2, ptr $id.data, i64 %$size)\n";
	}

	/** Lower a checked write against the selected stdout backend. */
	private function io_stdout_write(lowered_runtime_call $step, string $id): string
	{
		$data = $step->arguments[0]->value;
		if (count($step->arguments) !== 1 || !$data instanceof scalar_place || $data->type !== 'string'
			|| $step->result?->type !== 'i64' || ($step->declaration[0] ?? null) !== 'io-stdout-byte-sink') {
			throw new \LogicException('Unqualified Runtime 2 stdout byte sink');
		}
		if (!isset($this->globals['io.stdout_write'])) $this->io_stdout_writer();
		return "  $id = call i64 @io.stdout_write(ptr " . self::operand($data) . ")\n"
			. "  store i64 $id, ptr " . self::operand($step->result) . "\n";
	}

	/** Format any signed or unsigned LP64 word with room for its terminating byte. */
	private function stdout_word(string $format, string $word, bool $cleanup): string
	{
		$this->stdout_word_helper();
		$id = '%echo.word.' . $this->next++;
		return "  $id = call i1 @stdout.word(ptr @$format, i64 $word)\n"
			. ($cleanup ? $this->cleanup_output_guard($id, substr($id, 1)) : $this->output_guard($id));
	}

	/** Format one integer into bounded storage and pass the produced bytes to the stdout writer. */
	private function stdout_word_helper(): void
	{
		$this->output_helper();
		if (!isset($this->globals['stdout.word'])) {
			$format_word = $this->external('stdout_format_word',
				Llvm2_Target::buffered_stdout() ? null : Llvm2_Target::io_stdio_external());
			$this->globals['stdout.word'] = <<<IR
define internal i1 @stdout.word(ptr %format, i64 %word) {
  %buffer = alloca [21 x i8], align 1
  %count = call $format_word(ptr %buffer, i64 21, ptr %format, i64 %word)
  %valid = icmp ult i32 %count, 21
  br i1 %valid, label %write, label %invalid
write:
  %size = zext i32 %count to i64
  %complete = call i1 @output(ptr %buffer, i64 %size)
  ret i1 %complete
invalid:
  ret i1 false
}

IR;
		}
	}

	/** The final application supplies the same output policy to all its archives. */
	private function publish_stdout_dispatch(): void
	{
		$this->output_helper();
		$buffered = $this->buffered_output();
		$message = $buffered ? 'echo: stdout write failed' : 'output_failed';
		$diagnostics = Llvm2_Target::facts()['diagnostics'] + Llvm2_Target::io_stdio_output_diagnostic();
		$failure = ($diagnostics[$message] << 2) | 3;
		$this->globals['r2.stdout.bytes'] = <<<IR
define hidden i64 @r2.stdout.bytes(ptr %bytes, i64 %size) {
  %written = call i1 @output(ptr %bytes, i64 %size)
  %status = select i1 %written, i64 0, i64 $failure
  ret i64 %status
}

IR;
		if ($buffered) {
			$this->stdout_word_helper();
			$body = "  %written = call i1 @stdout.word(ptr %format, i64 %word)\n"
				. "  %status = select i1 %written, i64 0, i64 $failure\n  ret i64 %status\n";
		} else {
			$decimal = $this->external('decimal');
			$body = "  call $decimal(i32 1, ptr %format, i64 %word)\n  ret i64 0\n";
		}
		$this->globals['r2.stdout.word'] = "define hidden i64 @r2.stdout.word(ptr %format, i64 %word) {\n$body}\n";
	}

	/** Forward writes through the selected archive adapter and preserve the caller's cleanup path. */
	private function archive_stdout_call(string $kind, string $arguments, string $id, bool $cleanup = false): string
	{
		$this->requirements->need(Runtime_Requirements::ARCHIVE_STDOUT, 'echo');
		$name = 'r2.stdout.' . $kind;
		$this->globals[$name] = "declare hidden i64 @$name(ptr, i64)\n";
		$label = substr($id, 1) . '.output';
		$text = "  $id.status = call i64 @$name($arguments)\n"
			. "  $id.written = icmp eq i64 $id.status, 0\n"
			. "  br i1 $id.written, label %$label.ok, label %$label.fail\n$label.fail:\n";
		$failure = $cleanup ? '  call ' . $this->external('terminate') . "(i32 1)\n  unreachable\n"
			: $this->propagate("$id.status");
		return $text . $failure . "$label.ok:\n";
	}

	/** Flush returns success. The error query reads the existing flag without clearing it. */
	private function io_stdout_flag(lowered_runtime_call $step, string $id): string
	{
		if ($step->arguments || $step->result?->type !== 'i64' || ($step->declaration[0] ?? null) !== 'io-stdout-byte-sink') {
			throw new \LogicException('Unqualified Runtime 2 stdout operation');
		}
		[$role, $predicate] = match ($step->operation) {
			'io.stdout_flush' => ['stdout_flush', 'eq'],
			'io.stdout_error' => ['filesystem_read_error', 'ne'],
		};
		$load = $this->stdout_stream("$id.file");
		$operation = $this->external($role);
		return $load . "  $id.code = call $operation(ptr $id.file)\n"
			. "  $id = icmp $predicate i32 $id.code, 0\n"
			. "  $id.word = zext i1 $id to i64\n  store i64 $id.word, ptr " . self::operand($step->result) . "\n";
	}

	private function stdout_stream(string $id): string
	{
		$declaration = Llvm2_Target::buffered_stdout() ? Llvm2_Target::io_stdout() : Llvm2_Target::io_standard_streams()['stdout'];
		return $this->load_std_stream($declaration, $id);
	}

	/** @param array{string,string,int} $declaration Host global and alignment or accessor and stream index. */
	private function load_std_stream(array $declaration, string $id): string
	{
		[$stdout, $type, $alignment] = $declaration;
		if ($type === 'accessor') {
			$accessor = $this->external('io_standard_stream', Llvm2_Target::io_stream_external());
			return "  $id = call $accessor(i32 $alignment)\n";
		}
		$this->globals[$stdout] = "@$stdout = external global $type, align $alignment\n";
		return "  $id = load $type, ptr @$stdout, align $alignment\n";
	}

	/** Issue exactly one write, leaving count interpretation and flushing to its caller. */
	private function stdout_byte_writer(): void
	{
		if (isset($this->globals['stdout.write'])) return;
		$write = $this->external('filesystem_write');
		$this->globals['stdout.write'] = <<<IR
define internal i64 @stdout.write(ptr %file, ptr %bytes, i64 %size) {
  %written = call $write(ptr %bytes, i64 1, i64 %size, ptr %file)
  ret i64 %written
}

IR;
	}

	/** Publish the selected stdout writing helper and its checked stream behavior. */
	private function io_stdout_writer(): void
	{
		$this->stdout_byte_writer();
		$load = $this->stdout_stream('%file');
		$ops = $this->text_ops();
		$error = $this->external('filesystem_read_error');
		$empty = $this->literal('');
		$this->globals['io.stdout_write'] = <<<IR
define internal i64 @io.stdout_write(ptr %owner) {
entry:
{$load}  %data = call {ptr,i64,i64} $ops.view(ptr %owner)
  %bytes = extractvalue {ptr,i64,i64} %data, 0
  %used = extractvalue {ptr,i64,i64} %data, 1
  %empty = icmp eq i64 %used, 0
  %ptr = select i1 %empty, ptr $empty, ptr %bytes
  %without.sentinel = sub i64 %used, 1
  %size = select i1 %empty, i64 0, i64 %without.sentinel
  %written = call i64 @stdout.write(ptr %file, ptr %ptr, i64 %size)
  %nonempty = icmp ne i64 %size, 0
  %zero = icmp eq i64 %written, 0
  %check.error = and i1 %nonempty, %zero
  br i1 %check.error, label %error, label %success
error:
  %state = call $error(ptr %file)
  %failed = icmp ne i32 %state, 0
  %count = select i1 %failed, i64 -1, i64 0
  ret i64 %count
success:
  ret i64 %written
}

IR;
	}
}
