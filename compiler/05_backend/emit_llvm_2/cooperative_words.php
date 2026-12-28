<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Qualification-only coroutine lowering over ordinary LLVM 2 control and failure edges. */
trait Llvm2_Cooperative_Words
{
	/** The authored scheduler resumes only one selected transitional frame. */
	private function cooperative_resume_frame(lowered_runtime_call $step, string $id): string
	{
		if ($step->result !== null || count($step->arguments) !== 1 || $step->arguments[0]->kind !== 'int'
			|| ($step->declaration[0] ?? null) !== 'cooperative-frame-resume') {
			throw new \LogicException('Unqualified Runtime 2 cooperative frame resume');
		}
		$this->globals['cooperative.resume_frame'] = "declare hidden void @scpp_r2_word_resume(ptr)\n";
		$token = self::operand($step->arguments[0]->value);
		return "  $id.frame = inttoptr i64 $token to ptr\n  call void @scpp_r2_word_resume(ptr $id.frame)\n";
	}

	private function word_frame_declarations(): void
	{
		$this->globals['cooperative.words'] = <<<'IR'
%r2.word.promise = type {i64, i64, i64, i64}
declare token @llvm.coro.id(i32, ptr, ptr, ptr)
declare i1 @llvm.coro.alloc(token)
declare i64 @llvm.coro.size.i64()
declare ptr @llvm.coro.begin(token, ptr)
declare ptr @llvm.coro.free(token, ptr)
declare token @llvm.coro.save(ptr)
declare i8 @llvm.coro.suspend(token, i1)
declare i1 @llvm.coro.end(ptr, i1, token)
declare hidden ptr @scpp_r2_word_alloc(i64)
declare hidden void @scpp_r2_word_free(ptr)
declare hidden i1 @scpp_r2_word_timer_ready(i64)
declare hidden void @scpp_r2_word_timer(ptr, i64)
declare hidden void @scpp_r2_word_child(ptr, ptr)
declare hidden void @scpp_r2_word_complete(ptr, i64, i64)
declare hidden {i64, i64} @scpp_r2_word_wait(ptr)
declare hidden {i64, i64} @scpp_r2_word_read(ptr)

IR;
	}

	private function word_frame_begin(): string
	{
		$this->word_frame_declarations();
		$s = $this->function->signature;
		if (!$this->requirements->provides(Runtime_Requirements::COOPERATIVE_WORDS) || $s->output !== 'i64' || $s->void || $s->task_slot
			|| array_any($s->inputs, static fn($input) => $input !== 'value')) throw new \LogicException('Unqualified cooperative word frame');
		return <<<'IR'
  %promise = alloca %r2.word.promise, align 8
  %coro.id = call token @llvm.coro.id(i32 8, ptr %promise, ptr null, ptr null)
  %coro.alloc = call i1 @llvm.coro.alloc(token %coro.id)
  br i1 %coro.alloc, label %coro.heap, label %coro.begin
coro.heap:
  %coro.size = call i64 @llvm.coro.size.i64()
  %coro.memory = call ptr @scpp_r2_word_alloc(i64 %coro.size)
  %coro.failed = icmp eq ptr %coro.memory, null
  br i1 %coro.failed, label %coro.fail, label %coro.begin
coro.fail:
  ret ptr null
coro.begin:
  %coro.storage = phi ptr [null, %entry], [%coro.memory, %coro.heap]
  %frame = call ptr @llvm.coro.begin(token %coro.id, ptr %coro.storage)
  store %r2.word.promise zeroinitializer, ptr %promise
  %initial = call i8 @llvm.coro.suspend(token none, i1 false)
  switch i8 %initial, label %coro.suspended [i8 0, label %coro.start i8 1, label %coro.destroy]
coro.start:

IR;
	}

	private function word_frame_terminal(): string
	{
		$error = '  %coro.status.slot = getelementptr %r2.word.promise, ptr %promise, i32 0, i32 2' . "\n"
			. '  %coro.discard = load i64, ptr %coro.status.slot' . "\n"
			. $this->discard('%coro.discard');
		return <<<IR
  call void @scpp_r2_word_complete(ptr %promise, i64 %payload, i64 %status)
  %final = call i8 @llvm.coro.suspend(token none, i1 true)
  switch i8 %final, label %coro.suspended [i8 0, label %coro.invalid i8 1, label %coro.destroy]
coro.invalid:
  unreachable
coro.destroy:
{$error}  %coro.release = call ptr @llvm.coro.free(token %coro.id, ptr %frame)
  call void @scpp_r2_word_free(ptr %coro.release)
  br label %coro.suspended
coro.suspended:
  call i1 @llvm.coro.end(ptr null, i1 false, token none)
  ret ptr %frame

IR;
	}

	private function word_frame_suspend(string $label, string $schedule): string
	{
		return "  %$label.saved = call token @llvm.coro.save(ptr %frame)\n"
			. "  call void $schedule\n"
			. "  %$label.state = call i8 @llvm.coro.suspend(token %$label.saved, i1 false)\n"
			. "  switch i8 %$label.state, label %coro.suspended [i8 0, label %$label.resume i8 1, label %coro.invalid]\n"
			. "$label.resume:\n";
	}

	private function word_frame_operation(scalar_instruction $step): string
	{
		if (!$this->requirements->provides(Runtime_Requirements::COOPERATIVE_WORDS)) {
			throw new \LogicException('Unqualified cooperative word operation');
		}
		$this->word_frame_declarations();
		$label = 'word.frame.' . $this->next++;
		if ($step->op === scalar_opcode::timer) {
			$ms = self::operand($step->arguments[0]);
			return "  %$label.ready = call i1 @scpp_r2_word_timer_ready(i64 $ms)\n"
				. "  br i1 %$label.ready, label %$label.resume, label %$label.schedule\n$label.schedule:\n"
				. $this->word_frame_suspend($label, "@scpp_r2_word_timer(ptr %frame, i64 $ms)");
		}
		$s = $step->callee;
		if (!$s->async || $s->void || $s->output !== 'i64' || $s->task_slot || $step->indirect !== null) {
			throw new \LogicException('Unqualified async word call');
		}
		$this->imports[$this->identity($s)] = $s;
		$text = "  %$label.child = call " . $this->signature($s, $step->arguments) . "\n"
			. "  %$label.alloc.failed = icmp eq ptr %$label.child, null\n"
			. "  br i1 %$label.alloc.failed, label %$label.alloc.fail, label %$label.alloc.ok\n$label.alloc.fail:\n"
			. $this->propagate(self::diagnostic('allocation_failed')) . "$label.alloc.ok:\n";
		$wait = $step->op === scalar_opcode::wait_child;
		if (!$wait) $text .= $this->word_frame_suspend($label, "@scpp_r2_word_child(ptr %$label.child, ptr %frame)");
		$result = "%$label.result";
		$consume = $wait ? '@scpp_r2_word_wait' : '@scpp_r2_word_read';
		$layout = $this->result_layout($s);
		return $text . "  $result = call {i64, i64} $consume(ptr %$label.child)\n"
			. $layout->check($result)
			. "  br i1 $result.failed, label %$label.fail, label %$label.ok\n$label.fail:\n"
			. $this->propagate($layout->state($result)) . "$label.ok:\n"
			. $layout->read($result, $step->result);
	}
}
