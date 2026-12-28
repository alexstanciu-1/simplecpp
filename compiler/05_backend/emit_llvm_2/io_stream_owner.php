<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Keep libc stream tokens within the trusted authored provider. */
trait Llvm2_Io_Stream_Owner
{
	private function io_stream_owner(lowered_runtime_call $step, string $id): string
	{
		$diagnostics = ($step->declaration[0] ?? null) === Runtime_Requirements::IO_STREAM
			? Llvm2_Target::io_stream_diagnostics() : [];
		$message = match ($step->operation) {
			'io.stream_require_mode' => 'unsupported stream mode',
			'io.stream_require_open' => 'stream is closed',
			'io.stream_require_writable' => 'stream is not writable',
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

	private function io_stream_open_helper(): void
	{
		if (isset($this->globals['io.stream_open'])) return;
		$this->filesystem_path_helper();
		$open = $this->external('filesystem_open');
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
