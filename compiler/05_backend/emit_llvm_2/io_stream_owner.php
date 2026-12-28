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
		if ($step->operation === 'io.stream_require_mode') {
			$valid = self::operand($step->arguments[0]->value);
			return "  $id.valid = icmp ne i64 $valid, 0\n" . $this->guard("$id.valid", 'unsupported stream mode', $diagnostics['unsupported stream mode'] ?? null);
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
		if ($value instanceof scalar_place) throw new \LogicException('Expected a stream owner proof word');
		$word = self::operand($value);
		$check = "  $id.valid = icmp ne i64 $word, 0\n";
		if ($step->operation !== 'io.stream_close') throw new \LogicException('Unknown stream owner proof operation');
		$close = $this->external('filesystem_close');
		return $check . $this->guard("$id.valid", 'stream is closed', $diagnostics['stream is closed'] ?? null)
			. "  $id.file = inttoptr i64 $word to ptr\n  $id.status = call $close(ptr $id.file)\n"
			. "  $id.ok = icmp eq i32 $id.status, 0\n  $id.word = zext i1 $id.ok to i64\n  store i64 $id.word, ptr $result\n";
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
