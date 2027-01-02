<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Keep libc stream tokens within the trusted authored provider.
 * Stage 3 M15 retain stream token lifetime inside the provider.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::ABI, Responsibility::LLVM_INSTRUCTIONS)]
#[MigrationPending('M15')]
trait Llvm2_Io_Stream_Owner
{
	/** Lower qualified owned-stream operations using the provider's handle and result conventions. */
	private function io_stream_owner(lowered_runtime_call $step, string $id): string
	{
		if (($step->declaration[0] ?? null) === Runtime_Requirements::IO_STDIO) {
			if ($step->arguments || $step->result?->type !== 'i64') throw new \LogicException('Unqualified Runtime 2 standard stream');
			$stream = match ($step->operation) {
				'io.stream_stdin' => 'stdin',
				'io.stream_stdout' => 'stdout',
				'io.stream_stderr' => 'stderr',
				default => throw new \LogicException('Unknown Runtime 2 standard stream'),
			};
			return $this->load_std_stream(Llvm2_Target::io_standard_streams()[$stream], "$id.file")
				. "  $id.token = ptrtoint ptr $id.file to i64\n"
				. "  store i64 $id.token, ptr " . self::operand($step->result) . "\n";
		}
		$diagnostics = ($step->declaration[0] ?? null) === Runtime_Requirements::IO_STREAM
			? Llvm2_Target::io_stream_diagnostics() : [];
		$message = match ($step->operation) {
			'io.stream_require_mode' => 'unsupported stream mode',
			'io.stream_require_open' => 'stream is closed',
			'io.stream_require_writable' => 'stream is not writable',
			'io.stream_require_readable' => 'stream is not readable',
			'io.stream_require_count' => 'invalid byte count',
			'io.stream_require_width' => 'line width must be positive',
			default => null,
		};
		if ($message !== null) {
			$valid = self::operand($step->arguments[0]->value);
			return "  $id.valid = icmp ne i64 $valid, 0\n" . $this->guard("$id.valid", $message, $diagnostics[$message] ?? null);
		}
		if ($step->operation === 'io.stream_clear') {
			$token = self::operand($step->arguments[0]->value);
			$host = $this->external('io_clear', Llvm2_Target::io_stream_external());
			return "  $id.file = inttoptr i64 $token to ptr\n  call $host(ptr $id.file)\n";
		}
		if ($step->operation === 'io.stream_read') return $this->io_stream_read($step, $id);
		if ($step->result?->type !== 'i64') throw new \LogicException('Expected a stream owner proof result slot');
		$result = self::operand($step->result);
		$value = $step->arguments[0]->value;
		if ($step->operation === 'io.stream_open') {
			$mode = $step->arguments[1]->value;
			if (!$value instanceof scalar_place || !$mode instanceof scalar_place || $value->type !== 'string' || $mode->type !== 'string') {
				throw new \LogicException('Expected owned pathname and mode text');
			}
			$this->io_stream_open_helper();
			return "  $id = call i64 @io.stream_open(ptr " . self::operand($value) . ', ptr ' . self::operand($mode) . ")\n"
				. "  store i64 $id, ptr $result\n";
		}
		if ($value instanceof scalar_place) throw new \LogicException('Expected a file stream token');
		$token = self::operand($value);
		if ($step->operation === 'io.stream_write') return $this->io_stream_write($step, $token, $result, $id);
		if ($step->operation === 'io.stream_getc') {
			$host = $this->external('io_getc', Llvm2_Target::io_stream_external());
			return "  $id.file = inttoptr i64 $token to ptr\n  $id.byte = call $host(ptr $id.file)\n"
				. "  $id.word = sext i32 $id.byte to i64\n  store i64 $id.word, ptr $result\n";
		}
		if ($step->operation === 'io.stream_seek') {
			$offset = self::operand($step->arguments[1]->value);
			$origin = self::operand($step->arguments[2]->value);
			$host = $this->external('io_seek', Llvm2_Target::io_stream_external());
			return "  $id.file = inttoptr i64 $token to ptr\n  $id.origin = trunc i64 $origin to i32\n"
				. "  $id.status = call $host(ptr $id.file, i64 $offset, i32 $id.origin)\n"
				. "  $id.ok = icmp eq i32 $id.status, 0\n  $id.word = zext i1 $id.ok to i64\n  store i64 $id.word, ptr $result\n";
		}
		[$role, $predicate, $bindings] = match ($step->operation) {
			'io.stream_close' => ['filesystem_close', 'eq', null],
			'io.stream_error' => ['filesystem_read_error', 'ne', null],
			'io.stream_tell' => ['io_tell', null, Llvm2_Target::io_stream_external()],
			'io.stream_flush' => ['io_flush', 'eq', Llvm2_Target::io_stream_external()],
			'io.stream_eof' => ['io_eof', 'ne', Llvm2_Target::io_stream_external()],
			default => throw new \LogicException('Unknown file stream operation'),
		};
		$host = $this->external($role, $bindings);
		$text = '';
		if ($step->operation === 'io.stream_close') {
			$text = "  $id.valid = icmp ne i64 $token, 0\n"
				. $this->guard("$id.valid", 'stream is closed', $diagnostics['stream is closed'] ?? null);
		}
		$text .= "  $id.file = inttoptr i64 $token to ptr\n  $id.status = call $host(ptr $id.file)\n";
		if ($predicate === null) return $text . "  store i64 $id.status, ptr $result\n";
		return $text . "  $id.ok = icmp $predicate i32 $id.status, 0\n  $id.word = zext i1 $id.ok to i64\n  store i64 $id.word, ptr $result\n";
	}

	/** Pass a borrowed byte span to exactly one host write. Source owns status policy. */
	private function io_stream_write(lowered_runtime_call $step, string $token, string $result, string $id): string
	{
		$owner = $step->arguments[1]->value;
		if (!$owner instanceof scalar_place || $owner->type !== 'string') throw new \LogicException('Expected file stream bytes');
		$input = self::operand($owner);
		$ops = $this->text_ops();
		$empty = $this->literal('');
		$write = $this->external('filesystem_write');
		return <<<IR
  $id.file = inttoptr i64 $token to ptr
  $id.view = call {ptr,i64,i64} $ops.view(ptr $input)
  $id.bytes = extractvalue {ptr,i64,i64} $id.view, 0
  $id.used = extractvalue {ptr,i64,i64} $id.view, 1
  $id.empty = icmp eq i64 $id.used, 0
  $id.ptr = select i1 $id.empty, ptr $empty, ptr $id.bytes
  $id.nonempty.size = sub i64 $id.used, 1
  $id.size = select i1 $id.empty, i64 0, i64 $id.nonempty.size
  $id.count = call $write(ptr $id.ptr, i64 1, i64 $id.size, ptr $id.file)
  store i64 $id.count, ptr $result

IR;
	}

	/** Stage one host read in fresh canonical storage, exposing only completed bytes. */
	private function io_stream_read(lowered_runtime_call $step, string $id): string
	{
		if (count($step->arguments) !== 2 || $step->result?->type !== 'string') {
			throw new \LogicException('Unqualified Runtime 2 stream read');
		}
		$token = self::operand($step->arguments[0]->value);
		$length = self::operand($step->arguments[1]->value);
		$out = self::operand($step->result);
		$ops = $this->text_ops();
		if (!isset($this->globals['io.stream_read'])) {
			$read = $this->external('io_read', Llvm2_Target::io_stream_external());
			$oom = self::diagnostic('allocation_failed');
			$this->globals['io.stream_read'] = <<<IR
define internal i64 @io.stream_read(ptr %out, i64 %token, i64 %length) {
entry:
  %file = inttoptr i64 %token to ptr
  call void $ops.init(ptr %out)
  %empty = icmp eq i64 %length, 0
  br i1 %empty, label %empty.request, label %reserve
empty.request:
  %zero = alloca i8, align 1
  call $read(ptr %zero, i64 1, i64 0, ptr %file)
  ret i64 0
reserve:
  %needed = add nuw i64 %length, 1
  %reserved = call i1 $ops.grow(ptr %out, i64 %needed)
  br i1 %reserved, label %read, label %oom
read:
  %view = call {ptr,i64,i64} $ops.view(ptr %out)
  %buffer = extractvalue {ptr,i64,i64} %view, 0
  %count = call $read(ptr %buffer, i64 1, i64 %length, ptr %file)
  %nothing = icmp eq i64 %count, 0
  br i1 %nothing, label %discard, label %publish
publish:
  %terminal = getelementptr inbounds i8, ptr %buffer, i64 %count
  store i8 0, ptr %terminal
  %used = add nuw i64 %count, 1
  call void $ops.publish(ptr %out, i64 %used)
  ret i64 0
discard:
  call void $ops.drop(ptr %out)
  ret i64 0
oom:
  ret i64 $oom
}

IR;
		}
		$label = substr($id, 1);
		return "  $id = call i64 @io.stream_read(ptr $out, i64 $token, i64 $length)\n"
			. "  $id.failed = icmp ne i64 $id, 0\n  br i1 $id.failed, label %$label.fail, label %$label.ok\n$label.fail:\n"
			. "  call void $ops.drop(ptr $out)\n" . $this->propagate($id) . "$label.ok:\n";
	}

	private function io_stream_open_helper(): void
	{
		if (isset($this->globals['io.stream_open'])) return;
		$this->filesystem_path_helper();
		$open = $this->external('io_open', Llvm2_Target::io_stream_external());
		$this->globals['io.stream_open'] = <<<IR
define internal i64 @io.stream_open(ptr %path.owner, ptr %mode.owner) {
entry:
  %path = call ptr @filesystem.path(ptr %path.owner)
  %mode = call ptr @filesystem.path(ptr %mode.owner)
  %valid.path = icmp ne ptr %path, null
  %valid.mode = icmp ne ptr %mode, null
  %valid = and i1 %valid.path, %valid.mode
  br i1 %valid, label %open, label %failure
open:
  %file = call $open(ptr %path, ptr %mode)
  %token = ptrtoint ptr %file to i64
  ret i64 %token
failure:
  ret i64 0
}

IR;
	}
}
