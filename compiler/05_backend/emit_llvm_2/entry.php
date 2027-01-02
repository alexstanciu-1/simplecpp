<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Materialize command-line arguments and environment lookups through the qualified host entry ABI.
 * Stage 3 M05 preserve startup byte ownership and unwind partial argument copies on failure.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::FUNCTIONS)]
#[Responsibilities(Responsibility::ABI, Responsibility::TARGET, Responsibility::LLVM_INSTRUCTIONS, Responsibility::LLVM_CONTROL)]
#[MigrationPending('M05')]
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

	/** Copy host arguments into owned text in a compact buffer, unwinding the completed prefix on failure. */
	private function entry_arguments_helper(string $helper, string $buffer): void
	{
		$this->globals['argc'] ??= "@r2.argc = external hidden global i32\n";
		$this->globals['argv'] ??= "@r2.argv = external hidden global ptr\n";
		$ops = $this->buffer_ops($buffer);
		$text_ops = $this->text_ops();
		$stride = $this->geometry('string')->stride;
		$this->c_string_view();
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
  %view = call {ptr,i64,i64} @entry.c_string_view(ptr %bytes)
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

	/** Present a libc-terminated range to the canonical readonly text operation. */
	private function c_string_view(): void
	{
		if (isset($this->globals['entry.c_string_view'])) return;
		$measure = $this->external('c_string_length');
		$this->globals['entry.c_string_view'] = <<<IR
define internal {ptr,i64,i64} @entry.c_string_view(ptr %bytes) {
  %length = call $measure(ptr %bytes)
  %empty = icmp eq i64 %length, 0
  %terminated = add nuw i64 %length, 1
  %used = select i1 %empty, i64 0, i64 %terminated
  %base = insertvalue {ptr,i64,i64} poison, ptr %bytes, 0
  %sized = insertvalue {ptr,i64,i64} %base, i64 %used, 1
  %view = insertvalue {ptr,i64,i64} %sized, i64 %used, 2
  ret {ptr,i64,i64} %view
}

IR;
	}

	/** Revalidate the source bytes before lookup and publish an owned result after copying. */
	private function entry_environment(scalar_place $result, scalar_place $name, string $id): string
	{
		if ($result->type !== 'nullable_string' || $name->type !== 'string') throw new \LogicException('Unqualified environment storage');
		if (!isset($this->globals['entry.environment'])) $this->entry_environment_helper();
		$label = substr($id, 1);
		$destination = self::operand($result);
		$input = self::operand($name);
		return "  $id = call i64 @entry.environment(ptr $destination, ptr $input)\n  $id.failed = icmp ne i64 $id, 0\n"
			. "  br i1 $id.failed, label %$label.fail, label %$label.ok\n$label.fail:\n"
			. $this->propagate($id) . "$label.ok:\n";
	}

	/** Copy a found environment value into the optional owner and clear that owner when the name is absent. */
	private function entry_environment_helper(): void
	{
		$this->c_string_view();
		$lookup = $this->external('environment');
		$find = $this->external('find_byte');
		$empty_name = $this->literal('');
		$text_ops = $this->text_ops();
		$type = $this->buffer_type($this->text_key());
		$optional = $this->nullable_ops('nullable_string');
		$append = '@' . Llvm2_Target::text()['roles']['append_text']['name'];
		$this->globals['append_text'] = "declare i64 $append(ptr, ptr)\n";
		$invalid = self::diagnostic('environment name must not contain NUL');
		$this->globals['entry.environment'] = <<<IR
define internal i64 @entry.environment(ptr %out, ptr %name) {
entry:
  %source = alloca {ptr,i64,i64}, align 8
  %fresh = alloca $type, align 8
  %range = call {ptr,i64,i64} $text_ops.view(ptr %name)
  %bytes = extractvalue {ptr,i64,i64} %range, 0
  %used = extractvalue {ptr,i64,i64} %range, 1
  %empty = icmp eq i64 %used, 0
  br i1 %empty, label %lookup, label %validate
validate:
  %length = sub nuw i64 %used, 1
  %invalid = call $find(ptr %bytes, i32 0, i64 %length)
  %valid = icmp eq ptr %invalid, null
  br i1 %valid, label %lookup, label %bad.name
bad.name:
  ret i64 $invalid
lookup:
  %key = phi ptr [$empty_name, %entry], [%bytes, %validate]
  %value = call $lookup(ptr %key)
  %missing = icmp eq ptr %value, null
  br i1 %missing, label %clear, label %copy
clear:
  call void $optional.drop(ptr %out)
  ret i64 0
copy:
  %view = call {ptr,i64,i64} @entry.c_string_view(ptr %value)
  store {ptr,i64,i64} %view, ptr %source, align 8
  call void $text_ops.init(ptr %fresh)
  %state = call i64 $append(ptr %fresh, ptr %source)
  %failed = icmp ne i64 %state, 0
  br i1 %failed, label %rollback, label %publish
rollback:
  call void $text_ops.drop(ptr %fresh)
  ret i64 %state
publish:
  call void $optional.move(ptr %out, ptr %fresh)
  ret i64 0
}

IR;
	}
}
