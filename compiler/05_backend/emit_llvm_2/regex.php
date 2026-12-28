<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Borrow canonical byte spans and own both PCRE2 handles through one checked search. */
trait Llvm2_Regex
{
	/** Translate only the publisher's normalized pattern body and its two writable outputs. */
	private function regex_search(lowered_runtime_call $step, string $id): string
	{
		if ($step->header !== '' || count($step->arguments) !== 7 || $step->result?->type !== 'i64'
			|| ($step->declaration[0] ?? null) !== 'regex-pcre2') throw new \LogicException('Invalid PCRE2 search binding');
		$operands = array_map(self::operand(...), array_column($step->arguments, 'value'));
		[$pattern, $subject, $length, $flags, $offset, $start, $end] = $operands;
		$search = $this->regex_search_helper();
		return "  $id = call i64 $search(ptr $pattern, ptr $subject, i64 $length, i64 $flags, i64 $offset, ptr $start, ptr $end)\n"
			. "  store i64 $id, ptr %{$step->result->name}\n";
	}

	/** PCRE2 returns zero for a hit when only the full-match output pair fits. */
	private function regex_search_helper(): string
	{
		$name = '@regex.pcre2.search';
		if (isset($this->globals[$name])) return $name;
		Llvm2_Target::regex_pcre2();
		$this->requirements->need('regex-pcre2');
		$compile = $this->regex_compile_helper();
		$allocate = $this->external('regex_match_data');
		$match = $this->external('regex_match');
		$bounds = $this->external('regex_match_bounds');
		$free_data = $this->external('regex_match_data_free');
		$free_code = $this->external('regex_code_free');
		$this->globals['regex-empty'] = "@regex.empty = private constant i8 0\n";
		$this->globals[$name] = "define internal i64 $name(ptr %pattern, ptr %subject, i64 %length, i64 %flags, i64 %offset, ptr %start, ptr %end) {\nentry:\n"
			. $this->key_view('pattern') . $this->key_view('subject') . <<<IR
  %body.valid = icmp ult i64 %length, %pattern.n
  %offset.valid = icmp ule i64 %offset, %subject.n
  %valid = and i1 %body.valid, %offset.valid
  br i1 %valid, label %compile, label %invalid
compile:
  %compiled = call ptr $compile(ptr %pattern.data, i64 %length, i64 %flags)
  %compiled.ok = icmp ne ptr %compiled, null
  br i1 %compiled.ok, label %allocate, label %invalid
invalid:
  ret i64 2
allocate:
  %data = call $allocate(i32 1, ptr null)
  %data.ok = icmp ne ptr %data, null
  br i1 %data.ok, label %search, label %allocation
allocation:
  call $free_code(ptr %compiled)
  ret i64 3
search:
  %has.bytes = icmp ne ptr %subject.data, null
  %bytes = select i1 %has.bytes, ptr %subject.data, ptr @regex.empty
  %rc = call $match(ptr %compiled, ptr %bytes, i64 %subject.n, i64 %offset, i32 0, ptr %data, ptr null)
  %found = icmp sge i32 %rc, 0
  br i1 %found, label %hit, label %failure
hit:
  %pair = call $bounds(ptr %data)
  %exclusive = getelementptr i64, ptr %pair, i64 1
  %left = load i64, ptr %pair
  %right = load i64, ptr %exclusive
  store i64 %left, ptr %start
  store i64 %right, ptr %end
  br label %done
failure:
  %miss = icmp eq i32 %rc, -1
  %status = select i1 %miss, i64 0, i64 3
  br label %done
done:
  %outcome = phi i64 [1, %hit], [%status, %failure]
  call $free_data(ptr %data)
  call $free_code(ptr %compiled)
  ret i64 %outcome
}

IR;
		return $name;
	}

	/** The caller already proved the delimited body lies within the pattern bytes. */
	private function regex_compile_helper(): string
	{
		$name = '@regex.pcre2.compile';
		if (!isset($this->globals[$name])) {
			$compile = $this->external('regex_compile');
			$this->globals[$name] = <<<IR
define internal ptr $name(ptr %pattern, i64 %length, i64 %flags) {
  %err = alloca i32, align 4
  %errpos = alloca i64, align 8
  %body = getelementptr i8, ptr %pattern, i64 1
  %options = trunc i64 %flags to i32
  %compiled = call $compile(ptr %body, i64 %length, i32 %options, ptr %err, ptr %errpos, ptr null)
  ret ptr %compiled
}

IR;
		}
		return $name;
	}

	/** Snapshot native offsets before disposing of the match data. */
	private function regex_numbered(lowered_runtime_call $step, string $id): string
	{
		if ($step->header !== '' || count($step->arguments) !== 6 || $step->result?->type !== 'string'
			|| ($step->declaration[0] ?? null) !== 'regex-pcre2') throw new \LogicException('Invalid PCRE2 numbered binding');
		[$pattern, $subject, $length, $flags, $offset, $status] = array_map(self::operand(...), array_column($step->arguments, 'value'));
		$helper = $this->regex_numbered_helper();
		$out = self::operand($step->result);
		$ops = $this->text_ops();
		$label = substr($id, 1);
		return "  $id = call i64 $helper(ptr $out, ptr $pattern, ptr $subject, i64 $length, i64 $flags, i64 $offset, ptr $status)\n"
			. "  $id.failed = icmp ne i64 $id, 0\n  br i1 $id.failed, label %$label.fail, label %$label.ok\n$label.fail:\n"
			. "  call void $ops.drop(ptr $out)\n" . $this->propagate($id) . "$label.ok:\n";
	}

	/** Copy only the reported 16-byte pairs into owned text, including the unset marker. */
	private function regex_numbered_helper(): string
	{
		$name = '@regex.pcre2.numbered';
		if (isset($this->globals[$name])) return $name;
		$captures = Llvm2_Target::regex_pcre2_captures();
		$this->requirements->need('regex-pcre2');
		$compile = $this->regex_compile_helper();
		$allocate = $this->external('regex_match_data_from_pattern', $captures);
		$match = $this->external('regex_match');
		$bounds = $this->external('regex_match_bounds');
		$count = $this->external('regex_match_count', $captures);
		$free_data = $this->external('regex_match_data_free');
		$free_code = $this->external('regex_code_free');
		$ops = $this->text_ops();
		$oom = self::diagnostic('allocation_failed');
		$this->globals['regex-empty'] = "@regex.empty = private constant i8 0\n";
		$this->globals[$name] = "define internal i64 $name(ptr %out, ptr %pattern, ptr %subject, i64 %length, i64 %flags, i64 %offset, ptr %status) {\nentry:\n"
			. $this->key_view('pattern') . $this->key_view('subject') . <<<IR
  call void $ops.init(ptr %out)
  store i64 0, ptr %status
  %body.valid = icmp ult i64 %length, %pattern.n
  br i1 %body.valid, label %compile, label %invalid
compile:
  %compiled = call ptr $compile(ptr %pattern.data, i64 %length, i64 %flags)
  %compiled.ok = icmp ne ptr %compiled, null
  br i1 %compiled.ok, label %allocate, label %invalid
invalid:
  store i64 1, ptr %status
  ret i64 0
allocate:
  %data = call $allocate(ptr %compiled, ptr null)
  %data.ok = icmp ne ptr %data, null
  br i1 %data.ok, label %offset.check, label %allocation
allocation:
  call $free_code(ptr %compiled)
  br label %invalid
offset.check:
  %offset.valid = icmp ule i64 %offset, %subject.n
  br i1 %offset.valid, label %search, label %done
search:
  %has.bytes = icmp ne ptr %subject.data, null
  %bytes = select i1 %has.bytes, ptr %subject.data, ptr @regex.empty
  %rc = call $match(ptr %compiled, ptr %bytes, i64 %subject.n, i64 %offset, i32 0, ptr %data, ptr null)
  %hit = icmp sgt i32 %rc, 0
  br i1 %hit, label %shape, label %no.capture
no.capture:
  %error = icmp slt i32 %rc, -1
  %failed = zext i1 %error to i64
  store i64 %failed, ptr %status
  br label %done
shape:
  %capacity = call $count(ptr %data)
  %fits = icmp ule i32 %rc, %capacity
  br i1 %fits, label %reserve, label %invalid.capture
invalid.capture:
  store i64 1, ptr %status
  br label %done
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
oom:
  br label %done
done:
  %outcome = phi i64 [0, %offset.check], [0, %no.capture], [0, %invalid.capture], [0, %copy], [$oom, %oom]
  call $free_data(ptr %data)
  call $free_code(ptr %compiled)
  ret i64 %outcome
}

IR;
		return $name;
	}
}
