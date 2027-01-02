<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/worker_binding.php';

/**
 * The standalone target's fixed caller-executed read segment.
 * Stage 3 M14 consume the selected caller segment and bounds plan.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::ABI, Responsibility::LLVM_INSTRUCTIONS)]
#[MigrationPending('M14')]
trait Llvm2_Parallel
{
	private const string CALLER_SEGMENT = '{ptr, i64}';
	private const string CALLER_HASH_SEGMENT = '{ptr, i64, ptr}';

	/** Check the published domains before invoking the authored partition helper. */
	private function balanced_segment_range(lowered_runtime_call $step): string
	{
		if ($step->result?->type !== 'ir_segment_range' || count($step->arguments) !== 3) {
			throw new \LogicException('Expected an owned segment_range value');
		}
		$this->requirements->need(Runtime_Requirements::WORKER_BATCH);
		$partition = $this->worker_partition();
		$pair = '{ i64, i64 }';
		[$length, $parts, $part] = array_map(static fn(lowered_runtime_argument $arg): string => self::operand($arg->value), $step->arguments);
		$id = '%balanced.range.' . $this->next++;
		$slot = self::operand($step->result);
		$type = $this->record_type($this->records[$step->result->type]);
		return "  $id.length = icmp sge i64 $length, 0\n  $id.parts = icmp sgt i64 $parts, 0\n"
			. "  $id.part = icmp ult i64 $part, $parts\n  $id.width = and i1 $id.length, $id.parts\n"
			. "  $id.valid = and i1 $id.width, $id.part\n"
			. $this->checked("$id.valid", 'balanced_range requires length >= 0, parts > 0 and 0 <= part < parts')
			. "  $id.next = add nuw i64 $part, 1\n"
			. "  $id.first = call $pair $partition(i64 $length, i64 $parts, i64 $part)\n"
			. "  $id.last = call $pair $partition(i64 $length, i64 $parts, i64 $id.next)\n"
			. "  $id.offset = extractvalue $pair $id.first, 0\n  $id.end = extractvalue $pair $id.last, 0\n"
			. "  $id.size = sub nuw i64 $id.end, $id.offset\n"
			. "  $id.a = insertvalue $type poison, i64 $id.offset, 0\n  $id.b = insertvalue $type $id.a, i64 $id.size, 1\n"
			. "  store $type $id.b, ptr $slot, align 8\n";
	}

	private function worker_partition(): string
	{
		$partition = '@' . Llvm2_Worker_Binding::schedule_symbol('partition');
		$this->globals[$partition] = "declare { i64, i64 } $partition(i64, i64, i64)\n";
		return $partition;
	}

	/** Bounds-check the caller's segment before reading or writing a word. */
	private function caller_segment_access(scalar_instruction $step, string $id): string
	{
		$view = self::CALLER_SEGMENT;
		$write = $step->op === scalar_opcode::segment_write;
		if ($write) $id = '%segment.write.' . $this->next++;
		$segment = self::operand($step->arguments[0]);
		$text = "  $id.length.addr = getelementptr $view, ptr $segment, i32 0, i32 1\n";
		if ($step->op === scalar_opcode::segment_size) return $text . "  $id = load i64, ptr $id.length.addr\n";
		$index = self::operand($step->arguments[1]);
		$text .= "  $id.length = load i64, ptr $id.length.addr\n  $id.valid = icmp ult i64 $index, $id.length\n"
			. $this->checked("$id.valid", 'Segment index')
			. "  $id.data = load ptr, ptr $segment\n  $id.addr = getelementptr i64, ptr $id.data, i64 $index\n";
		return $text . ($write
			? '  store i64 ' . self::operand($step->arguments[2]) . ", ptr $id.addr\n"
			: "  $id = load i64, ptr $id.addr\n");
	}

	/** Field access projects the existing layout from a checked, borrowed element. */
	private function caller_segment_slot(lowered_segment_slot $step): string
	{
		if (!$this->function->signature->caller_vector_segment) throw new \LogicException('Expected an admitted vector segment');
		$id = self::operand($step->slot);
		$view = self::CALLER_SEGMENT;
		$segment = self::operand($step->segment);
		$index = self::operand($step->index);
		if ($step->slot->type === 'string' && !$step->readonly) throw new \LogicException('Expected a read-only text segment');
		$element = $this->caller_segment_element($step->slot->type);
		return "  $id.length.addr = getelementptr $view, ptr $segment, i32 0, i32 1\n"
			. "  $id.length = load i64, ptr $id.length.addr\n  $id.valid = icmp ult i64 $index, $id.length\n"
			. $this->checked("$id.valid", 'Segment index')
			. "  $id.data = load ptr, ptr $segment\n  $id = getelementptr $element, ptr $id.data, i64 $index\n";
	}

	private function caller_segment_element(string $name): string
	{
		if ($name === 'string' || in_array($name, lowered_layout::DIRECT_WORDS, true)) {
			$stride = $this->geometry($name)->stride;
			return "[$stride x i8]";
		}
		return $this->caller_segment_record($name);
	}

	/** Require a qualified scalar or inert tagged layout before emitting a segment record. */
	private function caller_segment_record(string $name): string
	{
		$layout = $this->records[$name] ?? null;
		if ($layout?->scalar_union_slot !== null) return $this->record_type($layout);
		if (!$layout || $layout->union_words || !$layout->scalar_fields_only($this->records, allow_empty: true)
			|| ($layout->active_cases && ($layout->managed_value || !$layout->composed_range
				|| ($layout->fields['case_tag'] ?? null) !== 'i64'))) {
			throw new \LogicException('Expected a segment record with an inline scalar layout');
		}
		return $this->record_type($layout);
	}

	/** Match the prepared segment grant against the canonical element layout and stride. */
	private function caller_grant_element(scalar_place $owner, int|string|lowered_hash_grant|null $stride, int $kind, bool $read): string|lowered_hash_grant
	{
		if ($stride instanceof lowered_hash_grant) return $stride;
		if ($kind !== 0 || $owner->buffer === null) throw new \LogicException('Expected canonical vector storage');
		$element = compact_buffer::child($owner->buffer);
		if (is_int($stride) && (($read && $element === 'string') || in_array($element, lowered_layout::DIRECT_WORDS, true))
			&& $stride === $this->geometry($element)->stride) {
			return $this->caller_segment_element($element);
		}
		if ($stride !== $element) throw new \LogicException('Mismatched vector segment layout');
		return $this->caller_segment_record($element);
	}

	/** For hashes, admission uses the canonical owner because there are two physical buffers. */
	private function caller_grant_view(scalar_place $owner, string|lowered_hash_grant $element): string
	{
		if (!$element instanceof lowered_hash_grant) {
			$ops = $this->buffer_ops($owner->buffer);
			return "$ops.view";
		}
		$record = $this->record_type($element->layout);
		$name = '@segment.hash.view.' . $element->layout->name;
		$ops = $this->buffer_ops($element->layout->buffer_slot($element->values));
		$values = $element->layout->indices[$element->values];
		$this->globals[$name] = <<<IR
define internal {ptr,i64,i64} $name(ptr %owner) {
entry:
  %values = getelementptr $record, ptr %owner, i32 0, i32 $values
  %view = call {ptr,i64,i64} $ops.view(ptr %values)
  %result = insertvalue {ptr,i64,i64} %view, ptr %owner, 0
  ret {ptr,i64,i64} %result
}

IR;
		return $name;
	}

	/** The grant traversal produces one-based positions, as in common lowering. */
	private function caller_hash_segment_access(scalar_instruction $step, string $id): string
	{
		$view = self::CALLER_HASH_SEGMENT;
		$segment = self::operand($step->arguments[0]);
		$position = self::operand($step->arguments[1]);
		if ($step->op === scalar_opcode::segment_next) {
			return "  $id.limit.addr = getelementptr $view, ptr $segment, i32 0, i32 1\n"
				. "  $id.limit = load i64, ptr $id.limit.addr\n  $id.position = load i64, ptr $position\n"
				. "  $id.ready = icmp ult i64 $id.position, $id.limit\n"
				. "  $id = zext i1 $id.ready to i64\n  $id.next = add i64 $id.position, $id\n"
				. "  store i64 $id.next, ptr $position\n";
		}
		$key = $step->op === scalar_opcode::segment_key;
		return $this->caller_hash_item_address($segment, $position, $id, "$id.item", $key) . "  $id = load i64, ptr $id.item\n";
	}

	/** Address a key or value in the borrowed hash segment using its physical stride. */
	private function caller_hash_item_address(string $segment, string $position, string $id, string $target, bool $key = false, string $kind = 'i64'): string
	{
		$view = self::CALLER_HASH_SEGMENT;
		$stride = $this->geometry($kind)->stride;
		$field = $key ? 2 : 0;
		return "  $id.addr = getelementptr $view, ptr $segment, i32 0, i32 $field\n"
			. "  $id.base = load ptr, ptr $id.addr\n  $id.index = sub i64 $position, 1\n"
			. "  $target = getelementptr [$stride x i8], ptr $id.base, i64 $id.index\n";
	}

	/** The grant first borrows the current owner after all offsets and scalar values have been evaluated. */
	private function caller_vector_join(lowered_parallel_join $step): string
	{
		if ($step->batch === null && ($step->threaded || $step->workers === 1)) return $this->caller_fixed_batch($step);
		if ($step->batch !== null || $step->workers !== 0 || count($step->jobs) !== 1) {
			throw new \LogicException('Expected one caller-executed segment job');
		}
		[[$worker, $grants, $values]] = $step->jobs;
		if (!$worker->caller_vector_segment || !$grants) throw new \LogicException('Expected prepared caller segment grants');
		if (count($grants) !== 1 || !$grants[0][3]) return $this->caller_fixed_batch($step);
		[[$vector, $offset, $length, $read, $stride, $kind]] = $grants;
		$out = $step->output;
		if (!$read || $out->buffer !== 'i64') throw new \LogicException('Expected a read-only vector segment and integer result');
		$element = $this->caller_grant_element($vector, $stride, $kind, $read);
		$id = '%segment.' . $this->next++;
		$offset = self::operand($offset);
		$length = self::operand($length);
		$helper = $this->caller_segment_invoke($worker, [$element]);
		$layout = $this->result_layout($worker);
		$type = $layout->type();
		$call = "$id.result";
		$args = ["ptr $id.data", "i64 $offset", "i64 $length"];
		foreach ($values as $value) $args[] = 'i64 ' . self::operand($value);
		$arguments = implode(', ', $args);
		$ops = $this->buffer_ops($out->buffer);
		return $this->caller_segment_bounds($vector, $element, $offset, $length, $id)
			. "  $call = call $type $helper($arguments)\n" . $layout->check($call)
			. "  br i1 $call.failed, label $id.fail, label $id.ok\n" . substr($id, 1) . ".fail:\n"
			. $this->propagate($layout->state($call)) . substr($id, 1) . ".ok:\n"
			. "  $id.grown = call i1 $ops.grow(ptr %$out->name, i64 1)\n" . $this->guard("$id.grown", 'allocation_failed')
			. $this->view($out, "$id.out") . $layout->read($call, substr($id, 1) . '.value')
			. "  store i64 $id.value, ptr $id.out.data\n  call void $ops.publish(ptr %$out->name, i64 1)\n";
	}

	/** Check coordinates against the live backing before forming an endpoint. */
	private function caller_segment_bounds(scalar_place $owner, string|lowered_hash_grant $element, string $offset, string $length, string $id): string
	{
		$view = $this->caller_grant_view($owner, $element);
		return "  $id.v = call {ptr,i64,i64} $view(ptr %$owner->name)\n"
			. "  $id.data = extractvalue {ptr,i64,i64} $id.v, 0\n  $id.size = extractvalue {ptr,i64,i64} $id.v, 1\n"
			. "  $id.start = icmp ule i64 $offset, $id.size\n" . $this->checked("$id.start", 'Segment bounds')
			. "  $id.remaining = sub nuw i64 $id.size, $offset\n  $id.length = icmp ule i64 $length, $id.remaining\n"
			. $this->checked("$id.length", 'Segment bounds');
	}

	/** Compare earlier grants in submission order, including grants from the same job.
	 * @param list<array{string,string,bool}> $prior
	 */
	private function caller_segment_overlap(string $id, string $offset, bool $read, array $prior): string
	{
		$text = '';
		foreach ($prior as $ordinal => [$previous, $first, $previous_read]) {
			if ($read && $previous_read) continue;
			$pair = "$id.pair.$ordinal";
			$message = $read || $previous_read ? 'Overlapping read and write segments' : 'Overlapping exclusive segments';
			$text .= "  $pair.same = icmp eq ptr $id.data, $previous.data\n"
				. "  $pair.left = icmp ult i64 $first, $id.end\n"
				. "  $pair.right = icmp ult i64 $offset, $previous.end\n"
				. "  $pair.nonempty = and i1 $id.nonempty, $previous.nonempty\n"
				. "  $pair.interval = and i1 $pair.left, $pair.right\n"
				. "  $pair.possible = and i1 $pair.same, $pair.nonempty\n"
				. "  $pair.conflict = and i1 $pair.possible, $pair.interval\n"
				. "  $pair.valid = xor i1 $pair.conflict, true\n"
				. $this->checked("$pair.valid", $message);
		}
		return $text;
	}

	/** Admit every grant before the caller starts executing jobs. */
	private function caller_fixed_batch(lowered_parallel_join $step): string
	{
		$out = $step->output;
		if ($out->buffer !== 'i64' || !$step->jobs) throw new \LogicException('Expected a fixed vector segment batch');
		$text = '';
		$prior = $calls = [];
		foreach ($step->jobs as [$worker, $grants, $values]) {
			if (!$worker->caller_vector_segment || !$grants) throw new \LogicException('Expected a prepared caller segment job');
			$args = $elements = [];
			foreach ($grants as [$vector, $offset, $length, $read, $stride, $kind]) {
				$elements[] = $element = $this->caller_grant_element($vector, $stride, $kind, $read);
				$id = '%segment.admit.' . $this->next++;
				$offset = self::operand($offset);
				$length = self::operand($length);
				$text .= $this->caller_segment_bounds($vector, $element, $offset, $length, $id)
					. "  $id.end = add nuw i64 $offset, $length\n  $id.nonempty = icmp ne i64 $length, 0\n"
					. $this->caller_segment_overlap($id, $offset, $read, $prior);
				$prior[] = [$id, $offset, $read];
				array_push($args, "ptr $id.data", "i64 $offset", "i64 $length");
			}
			foreach ($values as $value) $args[] = 'i64 ' . self::operand($value);
			$helper = $this->caller_segment_invoke($worker, $elements);
			$calls[] = [$helper, $args];
		}
		$id = '%segment.batch.' . $this->next++;
		$label = substr($id, 1);
		$jobs = array_map(static fn(int $i): string => "$id.job.$i", array_keys($calls));
		if ($step->threaded) {
			$workers = self::operand($step->workers);
			if ($step->workers === 0) {
				$text .= $this->worker_pool_capacity($id);
				$workers = "$id.capacity";
			}
			$text .= $this->threaded_batch_call($id, $workers, $calls, $jobs);
		} else {
			foreach ($calls as $i => [$helper, $args]) {
				$arguments = implode(', ', $args);
				$text .= "  {$jobs[$i]} = call { i64, i64 } $helper($arguments)\n";
			}
		}
		$text .= $this->caller_batch_delivery($jobs, $out, $id, $label);
		return $text;
	}

	private function worker_pool_capacity(string $id): string
	{
		$this->globals['r2.worker.online_count'] = "declare i64 @r2.worker.online_count()\n";
		return "  $id.online = call i64 @r2.worker.online_count()\n"
			. "  $id.room = icmp sgt i64 $id.online, 2\n"
			. "  $id.capacity = select i1 $id.room, i64 $id.online, i64 2\n";
	}

	/** The submit helper keeps reservation, all contexts and the job table inside one stack activation.
	 * @param list<array{string,list<string>}> $calls
	 * @param list<string> $jobs
	 */
	private function threaded_batch_call(string $id, string $workers, array $calls, array $jobs): string
	{
		$this->requirements->need(Runtime_Requirements::WORKER_BATCH);
		$shape = Llvm2_Worker_Binding::JOB;
		$count = count($jobs);
		$pair = '{ i64, i64 }';
		$batch = "{ $pair, [$count x $pair] }";
		$submit = '@submit.' . substr($id, 1);
		$dispatch = '@' . Llvm2_Worker_Binding::dispatch_symbol();
		$this->globals[$dispatch] = "declare $pair $dispatch(i64, i64, i64, i64)\n";
		$body = "  %table = alloca [$count x $shape], align 8\n";
		$inputs = ["i64 $id.active", "i64 $workers"];
		$parameters = ['i64 %active', 'i64 %cap'];
		$serial = '';
		foreach ($calls as $i => [$worker, $arguments]) {
			[$thunk, $layout] = $this->threaded_job($submit . '.job.' . $i, $pair, $worker, $arguments);
			$context = "%context.$i";
			$serial .= "  call void $thunk(ptr $context)\n";
			$body .= "  $context = alloca $layout, align 8\n"
				. "  %result.$i = getelementptr $layout, ptr $context, i32 0, i32 0\n"
				. "  store $pair zeroinitializer, ptr %result.$i, align 8\n"
				. "  %thunk.$i = getelementptr $shape, ptr %table, i32 $i, i32 0\n"
				. "  %payload.$i = getelementptr $shape, ptr %table, i32 $i, i32 1\n"
				. "  store ptr $thunk, ptr %thunk.$i, align 8\n"
				. "  store ptr $context, ptr %payload.$i, align 8\n";
			foreach ($arguments as $j => $argument) {
				[$type] = explode(' ', $argument, 2);
				$name = "%input.$i.$j";
				$field = $j + 1;
				$parameters[] = "$type $name";
				$inputs[] = $argument;
				$body .= "  %field.$i.$j = getelementptr $layout, ptr $context, i32 0, i32 $field\n"
					. "  store $type $name, ptr %field.$i.$j, align 8\n";
			}
		}
		$body .= "  %serial = icmp eq i64 %cap, 1\n"
			. "  br i1 %serial, label %serial.run, label %parallel.run\nserial.run:\n"
			. $serial . "  br label %deliver\nparallel.run:\n"
			. "  %jobs = ptrtoint ptr %table to i64\n"
			. "  %dispatch = call $pair $dispatch(i64 %jobs, i64 $count, i64 %cap, i64 %active)\n"
			. "  br label %deliver\ndeliver:\n"
			. "  %state = phi $pair [ zeroinitializer, %serial.run ], [ %dispatch, %parallel.run ]\n"
			. "  %batch = insertvalue $batch zeroinitializer, $pair %state, 0\n";
		$result = '%batch';
		foreach ($jobs as $i => $job) {
			$body .= "  %delivered.$i = load $pair, ptr %result.$i, align 8\n"
				. "  %assembled.$i = insertvalue $batch $result, $pair %delivered.$i, 1, $i\n";
			$result = "%assembled.$i";
		}
		$signature = implode(', ', $parameters);
		$this->globals[$submit] = "define internal $batch $submit($signature) {\nentry:\n{$body}  ret $batch $result\n}\n";
		$args = implode(', ', $inputs);
		$label = substr($id, 1);
		$text = $this->threaded_wait_mode($id, $workers) . "  $id.completed = call $batch $submit($args)\n"
			. "  $id.dispatch = extractvalue $batch $id.completed, 0\n"
			. "  $id.state = extractvalue $pair $id.dispatch, 1\n"
			. "  $id.start.failed = icmp ne i64 $id.state, 0\n"
			. "  br i1 $id.start.failed, label %$label.start.fail, label %$label.start.ok\n$label.start.fail:\n"
			. $this->propagate("$id.state")
			. "$label.start.ok:\n  $id.status = extractvalue $pair $id.dispatch, 0\n"
			. $this->threaded_start_status($id);
		foreach ($jobs as $i => $job) $text .= "  $job = extractvalue $batch $id.completed, 1, $i\n";
		return $text;
	}

	/** Select the worker wait mode from the environment, defaulting to sleep for serial execution. */
	private function threaded_wait_mode(string $id, string $workers): string
	{
		Llvm2_Target::worker_host();
		$environment = $this->external('environment');
		$match = $this->external('worker_wait_match');
		$this->globals['r2.worker.wait_mode'] = <<<IR
@r2.worker.wait_key = private constant [13 x i8] c"SCPP_MT_WAIT\\00"
@r2.worker.wait_sleep = private constant [6 x i8] c"sleep\\00"
@r2.worker.wait_active = private constant [7 x i8] c"active\\00"

define internal i64 @r2.worker.wait_mode(i64 %workers) {
entry:
  %serial = icmp eq i64 %workers, 1
  br i1 %serial, label %sleep, label %environment
environment:
  %value = call $environment(ptr @r2.worker.wait_key)
  %absent = icmp eq ptr %value, null
  br i1 %absent, label %sleep, label %match
match:
  %active.code = call $match(ptr %value, ptr @r2.worker.wait_active)
  %active = icmp eq i32 %active.code, 0
  br i1 %active, label %spin, label %check.sleep
spin:
  ret i64 1
check.sleep:
  %sleep.code = call $match(ptr %value, ptr @r2.worker.wait_sleep)
  %is.sleep = icmp eq i32 %sleep.code, 0
  br i1 %is.sleep, label %sleep, label %invalid
sleep:
  ret i64 0
invalid:
  ret i64 -1
}

IR;
		return "  $id.active = call i64 @r2.worker.wait_mode(i64 $workers)\n"
			. "  $id.wait.valid = icmp sge i64 $id.active, 0\n"
			. $this->checked("$id.wait.valid", 'SCPP_MT_WAIT must be sleep or active');
	}

	/** Map worker startup failures to the qualified diagnostics before continuing. */
	private function threaded_start_status(string $id): string
	{
		$facts = Llvm2_Target::facts()['worker_startup_status'];
		$result = '';
		foreach ([
			'resource_unavailable' => 'thread constructor failed: Resource temporarily unavailable',
			'operation_not_permitted' => 'thread constructor failed: Operation not permitted',
		] as $kind => $message) {
			$result .= "  $id.start.$kind = icmp ne i64 $id.status, {$facts[$kind]}\n"
				. $this->checked("$id.start.$kind", $message);
		}
		return $result . "  $id.started = icmp eq i64 $id.status, 0\n"
			. $this->checked("$id.started", 'Private worker startup failed');
	}

	/**
	 * The thunk owns only its assigned result slot and borrows the caller's staged arguments.
	 * @param string[] $arguments Typed LLVM operands borrowed from the caller, in parameter order.
	 * @return array{string,string} Thunk name and context layout.
	 */
	private function threaded_job(string $thunk, string $pair, string $worker, array $arguments): array
	{
		$fields = [$pair];
		$args = [];
		$body = '';
		foreach ($arguments as $i => $argument) {
			[$type] = explode(' ', $argument, 2);
			$fields[] = $type;
			$args[] = "$type %arg.$i";
		}
		$layout = '{ ' . implode(', ', $fields) . ' }';
		foreach (array_slice($fields, 1) as $i => $type) {
			$field = $i + 1;
			$body .= "  %field.$i = getelementptr $layout, ptr %context, i32 0, i32 $field\n"
				. "  %arg.$i = load $type, ptr %field.$i, align 8\n";
		}
		$params = implode(', ', $args);
		$this->globals[$thunk] = "define internal void $thunk(ptr %context) {\nentry:\n{$body}"
			. "  %result = call $pair $worker($params)\n  store $pair %result, ptr %context, align 8\n  ret void\n}\n";
		return [$thunk, $layout];
	}

	/** Select the first failure only after every job has released its borrow.
	 * @param list<string> $jobs
	 */
	private function caller_batch_delivery(array $jobs, scalar_place $out, string $id, string $label): string
	{
		$text = '';
		$first = '0';
		foreach ($jobs as $job) {
			$text .= "  $job.state = extractvalue { i64, i64 } $job, 1\n"
				. "  $job.earlier = icmp ne i64 $first, 0\n"
				. "  $job.later = select i1 $job.earlier, i64 $job.state, i64 0\n"
				. "  $job.pending = select i1 $job.earlier, i64 $first, i64 $job.state\n"
				. $this->discard("$job.later");
			$first = "$job.pending";
		}
		$count = count($jobs);
		$ops = $this->buffer_ops($out->buffer);
		$text .= "  $id.failed = icmp ne i64 $first, 0\n"
			. "  br i1 $id.failed, label %$label.fail, label %$label.ok\n$label.fail:\n"
			. $this->propagate($first) . "$label.ok:\n"
			. "  $id.grown = call i1 $ops.grow(ptr %$out->name, i64 $count)\n" . $this->guard("$id.grown", 'allocation_failed')
			. $this->view($out, "$id.out");
		foreach ($jobs as $i => $job) {
			$text .= "  $job.value = extractvalue { i64, i64 } $job, 0\n"
				. "  $job.slot = getelementptr i64, ptr $id.out.data, i64 $i\n"
				. "  store i64 $job.value, ptr $job.slot\n";
		}
		return $text . "  call void $ops.publish(ptr %$out->name, i64 $count)\n";
	}

	/** Load both column bases while the admitted source owner remains borrowed. */
	private function caller_hash_view(lowered_hash_grant $element, string $suffix): string
	{
		$shape = self::CALLER_HASH_SEGMENT;
		$record = $this->record_type($element->layout);
		$text = "  %view$suffix = alloca $shape, align 8\n";
		foreach (['values'=>0, 'keys'=>2] as $column => $field) {
			$prefix = "%$column$suffix";
			$member = $element->$column;
			$index = $element->layout->indices[$member];
			$buffer = $element->layout->buffer_slot($member);
			$ops = $this->buffer_ops($buffer);
			$stride = $this->geometry(compact_buffer::child($buffer))->stride;
			$text .= "  $prefix.owner = getelementptr $record, ptr %data$suffix, i32 0, i32 $index\n"
				. "  $prefix.view = call {ptr,i64,i64} $ops.view(ptr $prefix.owner)\n"
				. "  $prefix.base = extractvalue {ptr,i64,i64} $prefix.view, 0\n"
				. "  $prefix.start = getelementptr [$stride x i8], ptr $prefix.base, i64 %offset$suffix\n"
				. "  $prefix.target = getelementptr $shape, ptr %view$suffix, i32 0, i32 $field\n"
				. "  store ptr $prefix.start, ptr $prefix.target\n";
		}
		return $text;
	}

	/** The borrowed view stays within the call even when the join occurs inside a source loop.
	 * @param list<string|lowered_hash_grant> $elements Checked physical base type for each prepared grant.
	 */
	private function caller_segment_invoke(scalar_signature $worker, array $elements): string
	{
		$helper = '@caller.segment.' . $worker->name;
		$view = self::CALLER_SEGMENT;
		$type = $this->result_layout($worker)->type();
		$parameters = $values = $args = [];
		$views = '';
		$grant = 0;
		foreach (array_keys($worker->inputs) as $index) {
			if (($worker->parameter_types[$index] ?? null) === 'segment') {
				$suffix = $grant === 0 ? '' : ".$grant";
				$element = $elements[$grant++];
				array_push($parameters, "ptr %data$suffix", "i64 %offset$suffix", "i64 %length$suffix");
				$args[] = "ptr %view$suffix";
				if ($element instanceof lowered_hash_grant) {
					$shape = self::CALLER_HASH_SEGMENT;
					$views .= $this->caller_hash_view($element, $suffix);
				} else {
					$shape = $view;
					$views .= "  %view$suffix = alloca $view, align 8\n"
						. "  %start$suffix = getelementptr $element, ptr %data$suffix, i64 %offset$suffix\n"
						. "  store ptr %start$suffix, ptr %view$suffix\n";
				}
				$views .= "  %length.addr$suffix = getelementptr $shape, ptr %view$suffix, i32 0, i32 1\n"
					. "  store i64 %length$suffix, ptr %length.addr$suffix\n";
			} else {
				$value = "i64 %value.$index";
				$args[] = $values[] = $value;
			}
		}
		$inputs = implode(', ', [...$parameters, ...$values]);
		$arguments = implode(', ', $args);
		$this->imports[$this->identity($worker)] = $worker;
		$target = $this->function_address($worker);
		$this->globals[$helper] = <<<IR
define internal $type $helper($inputs) {
entry:
{$views}  %result = call $type $target($arguments)
  ret $type %result
}

IR;
		return $helper;
	}
}
