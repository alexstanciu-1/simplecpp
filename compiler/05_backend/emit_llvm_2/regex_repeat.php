<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Physical PCRE2 handle lifetime and offset snapshots for the authored match loop.
 * Stage 3 M15 keep match offsets valid across successive provider calls.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::ABI, Responsibility::LLVM_INSTRUCTIONS)]
#[MigrationPending('M15')]
trait Llvm2_Regex_Repeat
{
	/** Prepare the selected repeated match call and check the published PCRE2 result convention. */
	private function regex_repeat(lowered_runtime_call $step, string $id): string
	{
		$shape = match ($step->operation) {
			'regex.pcre2_repeat_open' => [5, 'i64'],
			'regex.pcre2_repeat_test' => [3, 'i64'],
			'regex.pcre2_repeat_grapheme_step' => [5, 'i64'],
			'regex.pcre2_repeat_next' => [6, 'string'],
			'regex.pcre2_repeat_names' => [3, 'string'],
			'regex.pcre2_repeat_capture_count' => [1, 'i64'],
			'regex.pcre2_repeat_close' => [2, null],
		};
		if ($step->header !== '' || [count($step->arguments), $step->result?->type] !== $shape
			|| ($step->declaration[0] ?? null) !== 'regex-pcre2') throw new \LogicException('Invalid PCRE2 repeat binding');
		$this->requirements->need('regex-pcre2');
		$args = array_map(self::operand(...), array_column($step->arguments, 'value'));
		if ($shape[1] === null) {
			[$code, $data] = $args;
			$drop_data = $this->external('regex_match_data_free');
			$drop_code = $this->external('regex_code_free');
			return "  $id.data = inttoptr i64 $data to ptr\n  call $drop_data(ptr $id.data)\n"
				. "  $id.code = inttoptr i64 $code to ptr\n  call $drop_code(ptr $id.code)\n";
		}
		if ($step->operation === 'regex.pcre2_repeat_capture_count') {
			$count = $this->regex_repeat_capture_count_helper();
			return "  $id = call i64 $count(i64 $args[0])\n  store i64 $id, ptr %{$step->result->name}\n";
		}
		if ($step->operation === 'regex.pcre2_repeat_test') {
			[$subject, $code, $data] = $args;
			$match = $this->regex_repeat_match_helper();
			return "  $id.status = call i32 $match(ptr $subject, i64 $code, i64 $data, i64 0, i64 0)\n"
				. "  $id = sext i32 $id.status to i64\n"
				. "  store i64 $id, ptr %{$step->result->name}\n";
		}
		if ($step->operation === 'regex.pcre2_repeat_grapheme_step') {
			[$subject, $code, $data, $offset, $end] = $args;
			$next = $this->regex_repeat_grapheme_step_helper();
			return "  $id = call i64 $next(ptr $subject, i64 $code, i64 $data, i64 $offset, ptr $end)\n"
				. "  store i64 $id, ptr %{$step->result->name}\n";
		}
		if ($shape[1] === 'i64') {
			[$pattern, $length, $flags, $code, $data] = $args;
			$open = $this->regex_repeat_open_helper();
			return "  $id = call i64 $open(ptr $pattern, i64 $length, i64 $flags, ptr $code, ptr $data)\n"
				. "  store i64 $id, ptr %{$step->result->name}\n";
		}
		$out = self::operand($step->result);
		$ops = $this->text_ops();
		$label = substr($id, 1);
		if ($step->operation === 'regex.pcre2_repeat_names') {
			[$code, $stride, $status] = $args;
			$names = $this->regex_repeat_names_helper();
			$call = "$names(ptr $out, i64 $code, ptr $stride, ptr $status)";
		} else {
			[$subject, $code, $data, $offset, $flags, $status] = $args;
			$next = $this->regex_repeat_next_helper();
			$call = "$next(ptr $out, ptr $subject, i64 $code, i64 $data, i64 $offset, i64 $flags, ptr $status)";
		}
		return "  $id = call i64 $call\n"
			. "  $id.failed = icmp ne i64 $id, 0\n  br i1 $id.failed, label %$label.fail, label %$label.ok\n$label.fail:\n"
			. "  call void $ops.drop(ptr $out)\n" . $this->propagate($id) . "$label.ok:\n";
	}

	/** Open both opaque handles before publishing either word to the source activation. */
	private function regex_repeat_open_helper(): string
	{
		$name = '@regex.pcre2.repeat.open';
		if (isset($this->globals[$name])) return $name;
		$captures = Llvm2_Target::regex_pcre2_captures();
		$facts = Llvm2_Target::regex_pcre2_repeat();
		$info = $this->external('regex_pattern_info', $facts['external']);
		$option_info = $facts['options'];
		$compile = $this->regex_compile_helper();
		$allocate = $this->external('regex_match_data_from_pattern', $captures);
		$free = $this->external('regex_code_free');
		$this->globals[$name] = "define internal i64 $name(ptr %pattern, i64 %length, i64 %flags, ptr %out.code, ptr %out.data) {\nentry:\n"
			. $this->key_view('pattern') . <<<IR
  %options.slot = alloca i32, align 4
  %valid = icmp ult i64 %length, %pattern.n
  br i1 %valid, label %compile, label %failed
compile:
  %code = call ptr $compile(ptr %pattern.data, i64 %length, i64 %flags)
  %compiled = icmp ne ptr %code, null
  br i1 %compiled, label %info, label %failed
info:
  %info.rc = call $info(ptr %code, i32 $option_info, ptr %options.slot)
  %info.ok = icmp eq i32 %info.rc, 0
  br i1 %info.ok, label %allocate, label %cleanup
allocate:
  %data = call $allocate(ptr %code, ptr null)
  %allocated = icmp ne ptr %data, null
  br i1 %allocated, label %publish, label %cleanup
publish:
  %code.word = ptrtoint ptr %code to i64
  %data.word = ptrtoint ptr %data to i64
  store i64 %code.word, ptr %out.code
  store i64 %data.word, ptr %out.data
  %options = load i32, ptr %options.slot
  %result = zext i32 %options to i64
  ret i64 %result
cleanup:
  call $free(ptr %code)
  br label %failed
failed:
  ret i64 -1
}

IR;
		return $name;
	}

	/** Borrow the existing compiled pattern and snapshot only the reported offset pairs. */
	/** Match against canonical bytes using handles owned by the authored caller. */
	private function regex_repeat_match_helper(): string
	{
		$name = '@regex.pcre2.repeat.match';
		if (isset($this->globals[$name])) return $name;
		$match = $this->external('regex_match');
		$this->globals['regex-empty'] = "@regex.empty = private constant i8 0\n";
		$this->globals[$name] = "define internal i32 $name(ptr %subject, i64 %code.word, i64 %data.word, i64 %offset, i64 %flags) {\nentry:\n"
			. $this->key_view('subject') . <<<IR
  %offset.valid = icmp ule i64 %offset, %subject.n
  br i1 %offset.valid, label %match, label %invalid
match:
  %has.bytes = icmp ne ptr %subject.data, null
  %bytes = select i1 %has.bytes, ptr %subject.data, ptr @regex.empty
  %code = inttoptr i64 %code.word to ptr
  %data = inttoptr i64 %data.word to ptr
  %options = trunc i64 %flags to i32
  %rc = call $match(ptr %code, ptr %bytes, i64 %subject.n, i64 %offset, i32 %options, ptr %data, ptr null)
  ret i32 %rc
invalid:
  ret i32 -2
}

IR;
		return $name;
	}

	/** Read one match endpoint without allocating an offset snapshot. */
	private function regex_repeat_grapheme_step_helper(): string
	{
		$name = '@regex.pcre2.repeat.grapheme.step';
		if (isset($this->globals[$name])) return $name;
		$match = $this->regex_repeat_match_helper();
		$bounds = $this->external('regex_match_bounds');
		$this->globals[$name] = <<<IR
define internal i64 $name(ptr %subject, i64 %code, i64 %data.word, i64 %offset, ptr %end) {
entry:
  %rc = call i32 $match(ptr %subject, i64 %code, i64 %data.word, i64 %offset, i64 1073741824)
  %matched = icmp sgt i32 %rc, 0
  br i1 %matched, label %read, label %done
read:
  %data = inttoptr i64 %data.word to ptr
  %pair = call $bounds(ptr %data)
  %exclusive = getelementptr i64, ptr %pair, i64 1
  %next = load i64, ptr %exclusive
  store i64 %next, ptr %end
  br label %done
done:
  %status = sext i32 %rc to i64
  ret i64 %status
}

IR;
		return $name;
	}

	/** Advance repeated matching with the qualified empty-match progress rules. */
	private function regex_repeat_next_helper(): string
	{
		$name = '@regex.pcre2.repeat.next';
		if (isset($this->globals[$name])) return $name;
		$captures = Llvm2_Target::regex_pcre2_captures();
		$match = $this->regex_repeat_match_helper();
		$bounds = $this->external('regex_match_bounds');
		$count = $this->external('regex_match_count', $captures);
		$ops = $this->text_ops();
		$oom = self::diagnostic('allocation_failed');
		$this->globals[$name] = <<<IR
define internal i64 $name(ptr %out, ptr %subject, i64 %code.word, i64 %data.word, i64 %offset, i64 %flags, ptr %status) {
entry:
  call void $ops.init(ptr %out)
  store i64 0, ptr %status
  %data = inttoptr i64 %data.word to ptr
  %rc = call i32 $match(ptr %subject, i64 %code.word, i64 %data.word, i64 %offset, i64 %flags)
  %hit = icmp sgt i32 %rc, 0
  br i1 %hit, label %shape, label %nomatch
nomatch:
  %miss = icmp eq i32 %rc, -1
  br i1 %miss, label %done, label %failed
shape:
  %capacity = call $count(ptr %data)
  %fits = icmp ule i32 %rc, %capacity
  br i1 %fits, label %reserve, label %failed
reserve:
  %pairs = zext i32 %rc to i64
  %width = mul nuw i64 %pairs, 16
  %used = add nuw i64 %width, 1
  %reserved = call i1 $ops.grow(ptr %out, i64 %used)
  br i1 %reserved, label %copy, label %oom
copy:
  %source = call $bounds(ptr %data)
  %view = call {ptr,i64,i64} $ops.view(ptr %out)
  %target = extractvalue {ptr,i64,i64} %view, 0
  call void @llvm.memcpy.p0.p0.i64(ptr %target, ptr %source, i64 %width, i1 false)
  %terminal = getelementptr i8, ptr %target, i64 %width
  store i8 0, ptr %terminal
  call void $ops.publish(ptr %out, i64 %used)
  br label %done
failed:
  store i64 1, ptr %status
  br label %done
oom:
  ret i64 $oom
done:
  ret i64 0
}

IR;
		return $name;
	}

	/** Read the declared capture count from the live compiled pattern. */
	private function regex_repeat_capture_count_helper(): string
	{
		$name = '@regex.pcre2.repeat.capture_count';
		if (isset($this->globals[$name])) return $name;
		$facts = Llvm2_Target::regex_pcre2_repeat();
		$info = $this->external('regex_pattern_info', $facts['external']);
		$selector = $facts['capture_count'];
		$this->globals[$name] = <<<IR
define internal i64 $name(i64 %code.word) {
entry:
  %slot = alloca i32, align 4
  %code = inttoptr i64 %code.word to ptr
  %rc = call $info(ptr %code, i32 $selector, ptr %slot)
  %ok = icmp eq i32 %rc, 0
  br i1 %ok, label %success, label %failed
success:
  %groups = load i32, ptr %slot
  %count = zext i32 %groups to i64
  ret i64 %count
failed:
  ret i64 -1
}

IR;
		return $name;
	}

	/** Copy the validated name table once while the authored caller owns the pattern. */
	private function regex_repeat_names_helper(): string
	{
		$name = '@regex.pcre2.repeat.names';
		if (isset($this->globals[$name])) return $name;
		$shape = $this->regex_name_shape();
		$ops = $this->text_ops();
		$oom = self::diagnostic('allocation_failed');
		$this->globals['regex-empty'] = "@regex.empty = private constant i8 0\n";
		$this->globals[$name] = <<<IR
define internal i64 $name(ptr %out, i64 %code.word, ptr %out.stride, ptr %status) {
entry:
  call void $ops.init(ptr %out)
  %compiled = inttoptr i64 %code.word to ptr
  store i64 0, ptr %status
  br label %name.shape
{$shape}reserve:
  store i64 %stride, ptr %out.stride
  %empty = icmp eq i64 %names.width, 0
  br i1 %empty, label %done, label %allocate
allocate:
  %used = add nuw i64 %names.width, 1
  %reserved = call i1 $ops.grow(ptr %out, i64 %used)
  br i1 %reserved, label %copy, label %oom
copy:
  %view = call {ptr,i64,i64} $ops.view(ptr %out)
  %target = extractvalue {ptr,i64,i64} %view, 0
  call void @llvm.memcpy.p0.p0.i64(ptr %target, ptr %names.source, i64 %names.width, i1 false)
  %terminal = getelementptr i8, ptr %target, i64 %names.width
  store i8 0, ptr %terminal
  call void $ops.publish(ptr %out, i64 %used)
  br label %done
invalid.capture:
  store i64 1, ptr %status
  br label %done
oom:
  ret i64 $oom
done:
  ret i64 0
}

IR;
		return $name;
	}

}
