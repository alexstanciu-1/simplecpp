<?php

declare(strict_types=1);
namespace scpp\compiler;

/** LLVM's coroutine split pass spills values live across each explicit suspension. */
trait Llvm_Tasks
{
	private bool $uses_tasks = false;

	private function task_declarations(): string
	{
		if (!$this->uses_tasks) return '';
		return <<<'IR'
declare token @llvm.coro.id(i32, ptr, ptr, ptr)
declare i1 @llvm.coro.alloc(token)
declare i64 @llvm.coro.size.i64()
declare ptr @llvm.coro.begin(token, ptr)
declare ptr @llvm.coro.free(token, ptr)
declare token @llvm.coro.save(ptr)
declare i8 @llvm.coro.suspend(token, i1)
declare i1 @llvm.coro.end(ptr, i1, token)
declare ptr @scpp_task_allocate(i64)
declare void @scpp_task_free(ptr) nounwind
declare void @scpp_task_init(ptr) nounwind
declare void @scpp_task_drop(ptr) nounwind
declare void @scpp_task_return(ptr, i64) nounwind
declare void @scpp_task_complete(ptr) nounwind
declare void @scpp_task_failure(ptr, ptr) nounwind
declare void @scpp_task_timer(ptr, i64)
declare void @scpp_task_child(ptr, ptr)
declare i64 @scpp_task_result(ptr)
declare i64 @scpp_task_wait(ptr)

IR;
	}

	/** Publish a lazy handle; the entry bridge or a parent schedules its first resume. */
	private static function task_start(): string
	{
		return <<<'IR'
  %promise = alloca [3 x i64], align 8
  %id = call token @llvm.coro.id(i32 16, ptr %promise, ptr null, ptr null)
  %allocate = call i1 @llvm.coro.alloc(token %id)
  br i1 %allocate, label %heap, label %begin
heap:
  %size = call i64 @llvm.coro.size.i64()
  %memory = call ptr @scpp_task_allocate(i64 %size)
  br label %begin
begin:
  %storage = phi ptr [null, %entry], [%memory, %heap]
  %frame = call ptr @llvm.coro.begin(token %id, ptr %storage)
  call void @scpp_task_init(ptr %promise)
  %initial = call i8 @llvm.coro.suspend(token none, i1 false)
  switch i8 %initial, label %suspended [ i8 0, label %start i8 1, label %destroy ]
start:

IR;
	}

	/** Only the caller destroys a completed child, after reading its result or failure. */
	private static function task_end(): string
	{
		return <<<'IR'
complete:
  call void @scpp_task_complete(ptr %promise)
  %final = call i8 @llvm.coro.suspend(token none, i1 true)
  switch i8 %final, label %suspended [ i8 0, label %invalid i8 1, label %destroy ]
invalid:
  unreachable
destroy:
  call void @scpp_task_drop(ptr %promise)
  %release = call ptr @llvm.coro.free(token %id, ptr %frame)
  call void @scpp_task_free(ptr %release)
  br label %suspended
suspended:
  call i1 @llvm.coro.end(ptr null, i1 false, token none)
  ret ptr %frame

IR;
	}

	/** Save the continuation before handing control to the scheduler. @param lowered_cleanup_local[] $actions */
	private function task_operation(scalar_instruction $step, Llvm_Control $flow, array $actions): string
	{
		$this->uses_tasks = true;
		$label = $flow->name('await');
		if ($step->op === scalar_opcode::timer) {
			$ms = self::operand($step->arguments[0]);
			$text = "  %$label.ready = icmp sle i64 $ms, 0\n  br i1 %$label.ready, label %$label.resume, label %$label.schedule\n$label.schedule:\n";
			$schedule = "void @scpp_task_timer(ptr %frame, i64 $ms)";
		} else {
			$text = $flow->call(self::call($step), "$label.child", $actions);
			if ($step->op === scalar_opcode::wait_child) return $text . $flow->call("i64 @scpp_task_wait(ptr %$label.child)", $step->callee->string_result() ? '' : $step->result, $actions);
			$schedule = "void @scpp_task_child(ptr %$label.child, ptr %frame)";
		}
		$text .= "  %$label.saved = call token @llvm.coro.save(ptr %frame)\n" . $flow->call($schedule, '', $actions)
			. "  %$label.state = call i8 @llvm.coro.suspend(token %$label.saved, i1 false)\n"
			. "  switch i8 %$label.state, label %suspended [ i8 0, label %$label.resume i8 1, label %destroy ]\n$label.resume:\n";
		if ($step->op === scalar_opcode::await_child) $text .= $flow->call("i64 @scpp_task_result(ptr %$label.child)", $step->callee->string_result() ? '' : $step->result, $actions);
		return $text;
	}
}
