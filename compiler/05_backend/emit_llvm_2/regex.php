<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Borrow canonical byte spans and own both PCRE2 handles through one checked search.
 * Stage 3 M15 use the selected PCRE2 handle lifetime and byte span ABI.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::ABI, Responsibility::LLVM_INSTRUCTIONS)]
#[MigrationPending('M15')]
trait Llvm2_Regex
{
	/** Materialize the non-root diagnostic selected by an authored option check. */
	private function regex_validate_option(lowered_runtime_call $step, string $id): string
	{
		if ($step->header !== '' || count($step->arguments) !== 1 || $step->result !== null
			|| ($step->declaration[0] ?? null) !== Runtime_Requirements::REGEX_PREG_NUMBERED) {
			throw new \LogicException('Invalid PCRE2 option binding');
		}
		$valid = self::operand($step->arguments[0]->value);
		$message = match ($step->operation) {
			'regex.require_plain_match_flags' => 'unsupported match flags',
			'regex.require_capture_output_flags' => 'capture flags do not match the output type',
			'regex.require_capture_rows_order' => 'capture rows require PREG_SET_ORDER',
			'regex.require_capture_columns_order' => 'capture columns require PREG_PATTERN_ORDER',
			'regex.require_named_rows_order' => 'preg_match_all named rows require PREG_SET_ORDER',
			'regex.require_named_columns_order' => 'preg_match_all named columns require PREG_PATTERN_ORDER',
			'regex.require_limit' => 'regex limit must be -1 or nonnegative',
			'regex.require_split_flags' => 'regex_split offset captures are unsupported',
			'regex.require_filter_pattern' => 'preg_filter: invalid pattern',
			'regex.require_filter_match' => 'preg_filter: matching failed',
			'regex.require_callback_flags' => 'capture flags do not match callback row',
			'regex.require_boxed_callback_flags' => 'unsupported regex callback capture flags',
		};
		$code = Llvm2_Target::regex_preg_diagnostics()[$message];
		return "  $id.valid = icmp ne i64 $valid, 0\n" . $this->guard("$id.valid", $message, $code);
	}

	/** Report whether this process can JIT a compiled pattern with the selected PCRE2. */
	private function regex_jit_available(lowered_runtime_call $step, string $id): string
	{
		if ($step->header !== '' || $step->arguments || $step->result?->type !== 'i64'
			|| ($step->declaration[0] ?? null) !== 'regex-pcre2') throw new \LogicException('Invalid PCRE2 JIT binding');
		$this->requirements->need('regex-pcre2');
		$query = $this->regex_jit_helper();
		return "  $id = call i64 $query()\n  store i64 $id, ptr %{$step->result->name}\n";
	}

	/** One caller performs the probe. The atomic state publishes the result to all other callers. */
	private function regex_jit_helper(): string
	{
		$name = '@regex.pcre2.jit.available';
		if (isset($this->globals[$name])) return $name;
		$facts = Llvm2_Target::regex_pcre2_jit();
		$config = $this->external('regex_config', $facts['external']);
		$jit = $this->external('regex_jit_compile', $facts['external']);
		$compile = $this->regex_compile_helper();
		$free = $this->external('regex_code_free');
		$config_jit = $facts['config_jit'];
		$jit_complete = $facts['jit_complete'];
		$this->globals[$name] = <<<IR
@regex.jit.pattern = private constant [3 x i8] c"/a/"
@regex.jit.state = internal global i8 0, align 1

define internal i64 $name() {
entry:
  %configured = alloca i32, align 4
  br label %load
load:
  %cached = load atomic i8, ptr @regex.jit.state acquire, align 1
  switch i8 %cached, label %load [
    i8 0, label %claim
    i8 2, label %unavailable
    i8 3, label %available
  ]
claim:
  %attempt = cmpxchg ptr @regex.jit.state, i8 0, i8 1 acq_rel acquire
  %claimed = extractvalue {i8,i1} %attempt, 1
  br i1 %claimed, label %configuration, label %load
configuration:
  %read = call $config(i32 $config_jit, ptr %configured)
  %read.ok = icmp eq i32 %read, 0
  br i1 %read.ok, label %enabled, label %reject
enabled:
  %setting = load i32, ptr %configured, align 4
  %can.jit = icmp ne i32 %setting, 0
  br i1 %can.jit, label %compile, label %reject
compile:
  %code = call ptr $compile(ptr @regex.jit.pattern, i64 1, i64 0)
  %code.ok = icmp ne ptr %code, null
  br i1 %code.ok, label %probe, label %reject
probe:
  %jit.result = call $jit(ptr %code, i32 $jit_complete)
  call $free(ptr %code)
  %jit.ok = icmp eq i32 %jit.result, 0
  br i1 %jit.ok, label %accept, label %reject
accept:
  store atomic i8 3, ptr @regex.jit.state release, align 1
  br label %available
reject:
  store atomic i8 2, ptr @regex.jit.state release, align 1
  br label %unavailable
available:
  ret i64 1
unavailable:
  ret i64 0
}

IR;
		return $name;
	}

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

	/** Snapshot native metadata while the producing PCRE2 handles are live. */
	private function regex_captures(lowered_runtime_call $step, string $id): string
	{
		$named = $step->operation === 'regex.pcre2_named';
		if ($step->header !== '' || count($step->arguments) !== ($named ? 8 : 6) || $step->result?->type !== 'string'
			|| ($step->declaration[0] ?? null) !== 'regex-pcre2') throw new \LogicException('Invalid PCRE2 captures binding');
		$args = array_map(self::operand(...), array_column($step->arguments, 'value'));
		[$pattern, $subject, $length, $flags, $offset, $status] = $args;
		$metadata = $named ? ", ptr $args[6], ptr $args[7]" : '';
		$helper = $this->regex_captures_helper($named);
		$out = self::operand($step->result);
		$ops = $this->text_ops();
		$label = substr($id, 1);
		return "  $id = call i64 $helper(ptr $out, ptr $pattern, ptr $subject, i64 $length, i64 $flags, i64 $offset, ptr $status$metadata)\n"
			. "  $id.failed = icmp ne i64 $id, 0\n  br i1 $id.failed, label %$label.fail, label %$label.ok\n$label.fail:\n"
			. "  call void $ops.drop(ptr $out)\n" . $this->propagate($id) . "$label.ok:\n";
	}

	/** Copy the reported offset pairs followed by the optional engine name table. */
	private function regex_captures_helper(bool $named): string
	{
		$name = $named ? '@regex.pcre2.named' : '@regex.pcre2.numbered';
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
		$extra = $named ? ', ptr %capture.bytes, ptr %name.stride' : '';
		$shape = $named ? $this->regex_name_shape() : '';
		$next = $named ? '%name.shape' : '%reserve';
		$span = $named ? '%span' : '%width';
		$named_span = $named ? "  %span = add nuw i64 %width, %names.width\n" : '';
		$metadata = $named ? <<<IR
  store i64 %width, ptr %capture.bytes
  store i64 %stride, ptr %name.stride
  %names.target = getelementptr i8, ptr %target, i64 %width
  call void @llvm.memcpy.p0.p0.i64(ptr %names.target, ptr %names.source, i64 %names.width, i1 false)

IR : '';
		$this->globals[$name] = "define internal i64 $name(ptr %out, ptr %pattern, ptr %subject, i64 %length, i64 %flags, i64 %offset, ptr %status$extra) {\nentry:\n"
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
  br i1 %fits, label $next, label %invalid.capture
invalid.capture:
  store i64 1, ptr %status
  br label %done
{$shape}reserve:
  %pairs = zext i32 %rc to i64
  %width = mul nuw i64 %pairs, 16
{$named_span}  %used = add nuw i64 $span, 1
  %reserved = call i1 $ops.grow(ptr %out, i64 %used)
  br i1 %reserved, label %copy, label %oom
copy:
  %source = call $bounds(ptr %data)
  %view = call {ptr,i64,i64} $ops.view(ptr %out)
  %target = extractvalue {ptr,i64,i64} %view, 0
  call void @llvm.memcpy.p0.p0.i64(ptr %target, ptr %source, i64 %width, i1 false)
{$metadata}  %terminal = getelementptr i8, ptr %target, i64 $span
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

	/** Validate the native name table span before including it in the owned snapshot. */
	private function regex_name_shape(): string
	{
		$facts = Llvm2_Target::regex_pcre2_names();
		$info = $this->external('regex_pattern_info', $facts['external']);
		['count'=>$count, 'stride'=>$stride, 'table'=>$table, 'group_bytes'=>$group] = $facts;
		$minimum = $group + 1;
		$maximum = PHP_INT_MAX - 0x7fffffff * 16 - 1;
		return <<<IR
name.shape:
  %name.count.slot = alloca i32, align 4
  %stride.slot = alloca i32, align 4
  %table.slot = alloca ptr, align 8
  %count.rc = call $info(ptr %compiled, i32 $count, ptr %name.count.slot)
  %count.ok = icmp eq i32 %count.rc, 0
  br i1 %count.ok, label %name.count, label %invalid.capture
name.count:
  %name.count.raw = load i32, ptr %name.count.slot
  %unnamed = icmp eq i32 %name.count.raw, 0
  br i1 %unnamed, label %name.span, label %name.info
name.info:
  %stride.rc = call $info(ptr %compiled, i32 $stride, ptr %stride.slot)
  %table.rc = call $info(ptr %compiled, i32 $table, ptr %table.slot)
  %status.words = or i32 %stride.rc, %table.rc
  %info.ok = icmp eq i32 %status.words, 0
  br i1 %info.ok, label %name.geometry, label %invalid.capture
name.geometry:
  %stride.raw = load i32, ptr %stride.slot
  %table.ptr = load ptr, ptr %table.slot
  %table.ok = icmp ne ptr %table.ptr, null
  %stride.ok = icmp uge i32 %stride.raw, $minimum
  %geometry.ok = and i1 %table.ok, %stride.ok
  br i1 %geometry.ok, label %name.span, label %invalid.capture
name.span:
  %table.stride = phi i32 [0, %name.count], [%stride.raw, %name.geometry]
  %names.source = phi ptr [@regex.empty, %name.count], [%table.ptr, %name.geometry]
  %name.count.wide = zext i32 %name.count.raw to i64
  %stride = zext i32 %table.stride to i64
  %names.width = mul nuw i64 %name.count.wide, %stride
  %name.width.ok = icmp ule i64 %names.width, $maximum
  br i1 %name.width.ok, label %reserve, label %invalid.capture

IR;
	}

}
