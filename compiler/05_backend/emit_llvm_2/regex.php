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
		$compile = $this->external('regex_compile');
		$allocate = $this->external('regex_match_data');
		$match = $this->external('regex_match');
		$bounds = $this->external('regex_match_bounds');
		$free_data = $this->external('regex_match_data_free');
		$free_code = $this->external('regex_code_free');
		$this->globals['regex-empty'] = "@regex.empty = private constant i8 0\n";
		$this->globals[$name] = "define internal i64 $name(ptr %pattern, ptr %subject, i64 %length, i64 %flags, i64 %offset, ptr %start, ptr %end) {\nentry:\n"
			. $this->key_view('pattern') . $this->key_view('subject') . <<<IR
  %err = alloca i32, align 4
  %errpos = alloca i64, align 8
  %body.valid = icmp ult i64 %length, %pattern.n
  %offset.valid = icmp ule i64 %offset, %subject.n
  %valid = and i1 %body.valid, %offset.valid
  br i1 %valid, label %compile, label %invalid
compile:
  %body = getelementptr i8, ptr %pattern.data, i64 1
  %options = trunc i64 %flags to i32
  %compiled = call $compile(ptr %body, i64 %length, i32 %options, ptr %err, ptr %errpos, ptr null)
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
}
