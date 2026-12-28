<?php

declare(strict_types=1);
namespace scpp\compiler;

trait Llvm2_Entry
{
	/** Snapshot startup-owned bytes into the lowered canonical text sequence. */
	private function entry_arguments(scalar_place $result, string $id): string
	{
		$buffer = $result->buffer;
		if ($buffer === null || compact_buffer::child($buffer) !== 'string') throw new \LogicException('Unqualified argument storage');
		$helper = '@entry.arguments.' . $buffer;
		if (!isset($this->globals[$helper])) $this->entry_arguments_helper($helper, $buffer);
		$label = substr($id, 1);
		$destination = self::operand($result);
		return "  $id = call i64 $helper(ptr $destination)\n  $id.failed = icmp ne i64 $id, 0\n"
			. "  br i1 $id.failed, label %$label.fail, label %$label.ok\n$label.fail:\n"
			. $this->propagate($id) . "$label.ok:\n";
	}

	private function entry_arguments_helper(string $helper, string $buffer): void
	{
		$this->globals['argc'] ??= "@r2.argc = external hidden global i32\n";
		$this->globals['argv'] ??= "@r2.argv = external hidden global ptr\n";
		$ops = $this->buffer_ops($buffer);
		$text_ops = $this->text_ops();
		$stride = $this->geometry('string')->stride;
		$measure = $this->external('c_string_length');
		$append = '@' . Llvm2_Target::text()['roles']['append_text']['name'];
		$this->globals['append_text'] = "declare i64 $append(ptr, ptr)\n";
		$failure = self::diagnostic('allocation_failed');
		$this->globals[$helper] = <<<IR
define internal i64 $helper(ptr %out) {
entry:
  %source = alloca {ptr,i64,i64}, align 8
  %count = load i32, ptr @r2.argc, align 4
  %limit = zext i32 %count to i64
  %argv = load ptr, ptr @r2.argv, align 8
  call void $ops.init(ptr %out)
  %grown = call i1 $ops.grow(ptr %out, i64 %limit)
  br i1 %grown, label %start, label %no.buffer
no.buffer:
  ret i64 $failure
start:
  %storage = call {ptr,i64,i64} $ops.view(ptr %out)
  %data = extractvalue {ptr,i64,i64} %storage, 0
  br label %test
test:
  %i = phi i64 [0, %start], [%next, %publish]
  %done = icmp eq i64 %i, %limit
  br i1 %done, label %finish, label %copy
copy:
  %cell = getelementptr ptr, ptr %argv, i64 %i
  %bytes = load ptr, ptr %cell, align 8
  %length = call $measure(ptr %bytes)
  %empty = icmp eq i64 %length, 0
  %terminated = add nuw i64 %length, 1
  %used = select i1 %empty, i64 0, i64 %terminated
  %base = insertvalue {ptr,i64,i64} poison, ptr %bytes, 0
  %sized = insertvalue {ptr,i64,i64} %base, i64 %used, 1
  %view = insertvalue {ptr,i64,i64} %sized, i64 %used, 2
  store {ptr,i64,i64} %view, ptr %source, align 8
  %element = getelementptr [$stride x i8], ptr %data, i64 %i
  call void $text_ops.init(ptr %element)
  %state = call i64 $append(ptr %element, ptr %source)
  %failed = icmp ne i64 %state, 0
  br i1 %failed, label %rollback, label %publish
rollback:
  call void $text_ops.drop(ptr %element)
  call void $ops.drop(ptr %out)
  ret i64 %state
publish:
  %next = add nuw i64 %i, 1
  call void $ops.publish(ptr %out, i64 %next)
  br label %test
finish:
  ret i64 0
}

IR;
	}
}
