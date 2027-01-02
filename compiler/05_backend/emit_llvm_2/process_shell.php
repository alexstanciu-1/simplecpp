<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Keep the Linux shell's ordinary stdout pipe inside the trusted process provider.
 * Stage 3 M15 preserve provider ownership of command output pipes.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::ABI, Responsibility::LLVM_INSTRUCTIONS)]
#[MigrationPending('M15')]
trait Llvm2_Process_Shell
{
	/** Lower the qualified shell role through the checked pipe helper and deliver its result. */
	private function process_shell(lowered_runtime_call $step, string $id): string
	{
		$argument = $step->arguments[0] ?? null;
		$value = $argument?->value;
		$out = $step->result;
		if (count($step->arguments) !== 1 || $out === null
			|| ($step->declaration[0] ?? null) !== Runtime_Requirements::PROCESS_SHELL) {
			throw new \LogicException('Unqualified Runtime 2 process shell operation');
		}
		$facts = Llvm2_Target::process_shell();
		if ($step->operation === 'process.pipe_open') {
			if (!$value instanceof scalar_place || $value->type !== 'string' || $out->type !== 'i64') {
				throw new \LogicException('Expected a borrowed command and one pipe token result');
			}
			$open = $this->external('process_pipe_open', $facts['external']);
			$mode = $this->literal($facts['mode']);
			return $this->view($value, $id) . "  $id.pipe = call $open(ptr $id.data, ptr $mode)\n"
				. "  $id.word = ptrtoint ptr $id.pipe to i64\n  store i64 $id.word, ptr " . self::operand($out) . "\n";
		}
		if ($argument->kind !== 'int') throw new \LogicException('Expected a private process pipe token');
		$token = self::operand($value);
		if ($step->operation === 'process.pipe_read' && $out->type === 'string') {
			return $this->process_shell_read($out, $token, $id, $facts['chunk_bytes']);
		}
		$stream = "  $id.pipe = inttoptr i64 $token to ptr\n";
		if ($out->type !== 'i64') throw new \LogicException('Expected a private process pipe status');
		[$host, $alternate] = match ($step->operation) {
			'process.pipe_failed' => [$this->external('filesystem_read_error'), 0],
			'process.pipe_close' => [$this->external('process_pipe_close', $facts['external']), -1],
		};
		return $stream . "  $id.status = call $host(ptr $id.pipe)\n"
			. "  $id.report = icmp ne i32 $id.status, $alternate\n  $id.word = zext i1 $id.report to i64\n"
			. "  store i64 $id.word, ptr " . self::operand($out) . "\n";
	}

	/** Read one bounded chunk before reserving canonical output storage. */
	private function process_shell_read(scalar_place $out, string $token, string $id, int $chunk): string
	{
		$ops = $this->text_ops();
		if (!isset($this->globals['process.pipe_read'])) {
			$read = $this->external('filesystem_read');
			$append = '@' . Llvm2_Target::text()['roles']['append_text']['name'];
			$this->globals['append_text'] = "declare i64 $append(ptr, ptr)\n";
			$storage = $chunk + 1;
			$this->globals['process.pipe_read'] = <<<IR
define internal i64 @process.pipe_read(ptr %out, i64 %token) {
entry:
  %pipe = inttoptr i64 %token to ptr
  %bytes = alloca [$storage x i8], align 16
  %count = call $read(ptr %bytes, i64 1, i64 $chunk, ptr %pipe)
  %tail = getelementptr inbounds i8, ptr %bytes, i64 %count
  store i8 0, ptr %tail, align 1
  %used = add nuw i64 %count, 1
  %range.start = insertvalue {ptr,i64,i64} poison, ptr %bytes, 0
  %range.used = insertvalue {ptr,i64,i64} %range.start, i64 %used, 1
  %range = insertvalue {ptr,i64,i64} %range.used, i64 %used, 2
  %view = alloca {ptr,i64,i64}, align 8
  store {ptr,i64,i64} %range, ptr %view, align 8
  call void $ops.init(ptr %out)
  %state = call i64 $append(ptr %out, ptr %view)
  ret i64 %state
}

IR;
		}
		$label = substr($id, 1);
		$target = self::operand($out);
		return "  $id.state = call i64 @process.pipe_read(ptr $target, i64 $token)\n"
			. "  $id.failed = icmp ne i64 $id.state, 0\n  br i1 $id.failed, label %$label.fail, label %$label.ok\n$label.fail:\n"
			. "  call void $ops.drop(ptr $target)\n" . $this->propagate("$id.state") . "$label.ok:\n";
	}
}
