<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Isolated proof of the single ordinary byte write to a known-live writable stream. */
trait Llvm2_Io_Stdout
{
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

	private function io_stdout_writer(): void
	{
		[$stdout, $type, $alignment] = Llvm2_Target::io_stdout();
		$this->globals[$stdout] = "@$stdout = external global $type, align $alignment\n";
		$ops = $this->text_ops();
		$write = $this->external('filesystem_write');
		$error = $this->external('filesystem_read_error');
		$empty = $this->literal('');
		$this->globals['io.stdout_write'] = <<<IR
define internal i64 @io.stdout_write(ptr %owner) {
entry:
  %file = load $type, ptr @$stdout, align $alignment
  %data = call {ptr,i64,i64} $ops.view(ptr %owner)
  %bytes = extractvalue {ptr,i64,i64} %data, 0
  %used = extractvalue {ptr,i64,i64} %data, 1
  %empty = icmp eq i64 %used, 0
  %ptr = select i1 %empty, ptr $empty, ptr %bytes
  %without.sentinel = sub i64 %used, 1
  %size = select i1 %empty, i64 0, i64 %without.sentinel
  %written = call $write(ptr %ptr, i64 1, i64 %size, ptr %file)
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
