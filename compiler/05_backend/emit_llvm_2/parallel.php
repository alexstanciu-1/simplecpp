<?php

declare(strict_types=1);
namespace scpp\compiler;

/** The standalone target's fixed caller-executed read segment. */
trait Llvm2_Parallel
{
	private const string CALLER_SEGMENT = '{ptr, i64}';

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

	/** The grant first borrows the current owner after all offsets and scalar values have been evaluated. */
	private function caller_vector_join(lowered_parallel_join $step): string
	{
		if ($step->batch === null && $step->workers === 1) return $this->caller_fixed_batch($step);
		if ($step->batch !== null || $step->workers !== 0 || count($step->jobs) !== 1) {
			throw new \LogicException('Expected one caller-executed segment job');
		}
		[[$worker, $grants, $values]] = $step->jobs;
		if (!$worker->caller_vector_segment || count($grants) !== 1) throw new \LogicException('Expected a prepared caller segment grant');
		[[$vector, $offset, $length, $read, $stride, $kind]] = $grants;
		$out = $step->output;
		if (!$read || $stride !== 8 || $kind !== 0 || $vector->buffer !== 'i64' || $out->buffer !== 'i64') {
			throw new \LogicException('Expected canonical integer vector storage');
		}
		$id = '%segment.' . $this->next++;
		$offset = self::operand($offset);
		$length = self::operand($length);
		$helper = $this->caller_segment_invoke($worker);
		$layout = $this->result_layout($worker);
		$type = $layout->type();
		$call = "$id.result";
		$args = ["ptr $id.data", "i64 $offset", "i64 $length"];
		foreach ($values as $value) $args[] = 'i64 ' . self::operand($value);
		$arguments = implode(', ', $args);
		$ops = $this->buffer_ops($out->buffer);
		return $this->caller_segment_bounds($vector, $offset, $length, $id)
			. "  $call = call $type $helper($arguments)\n" . $layout->check($call)
			. "  br i1 $call.failed, label $id.fail, label $id.ok\n" . substr($id, 1) . ".fail:\n"
			. $this->propagate($layout->state($call)) . substr($id, 1) . ".ok:\n"
			. "  $id.grown = call i1 $ops.grow(ptr %$out->name, i64 1)\n" . $this->guard("$id.grown", 'allocation_failed')
			. $this->view($out, "$id.out") . $layout->read($call, substr($id, 1) . '.value')
			. "  store i64 $id.value, ptr $id.out.data\n  call void $ops.publish(ptr %$out->name, i64 1)\n";
	}

	/** Check coordinates against the live backing before forming an endpoint. */
	private function caller_segment_bounds(scalar_place $vector, string $offset, string $length, string $id): string
	{
		return $this->view($vector, $id)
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
			$args = [];
			foreach ($grants as [$vector, $offset, $length, $read, $stride, $kind]) {
				if ($stride !== 8 || $kind !== 0 || $vector->buffer !== 'i64') throw new \LogicException('Expected canonical integer vector storage');
				$id = '%segment.admit.' . $this->next++;
				$offset = self::operand($offset);
				$length = self::operand($length);
				$text .= $this->caller_segment_bounds($vector, $offset, $length, $id)
					. "  $id.end = add nuw i64 $offset, $length\n  $id.nonempty = icmp ne i64 $length, 0\n"
					. $this->caller_segment_overlap($id, $offset, $read, $prior);
				$prior[] = [$id, $offset, $read];
				array_push($args, "ptr $id.data", "i64 $offset", "i64 $length");
			}
			foreach ($values as $value) $args[] = 'i64 ' . self::operand($value);
			$helper = $this->caller_segment_invoke($worker);
			$calls[] = [$helper, implode(', ', $args)];
		}
		$id = '%segment.batch.' . $this->next++;
		$label = substr($id, 1);
		$jobs = [];
		foreach ($calls as $i => [$helper, $args]) {
			$job = "$id.job.$i";
			$text .= "  $job = call { i64, i64 } $helper($args)\n";
			$jobs[] = $job;
		}
		$text .= $this->caller_batch_delivery($jobs, $out, $id, $label);
		return $text;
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

	/** The borrowed view stays within the call even when the join occurs inside a source loop. */
	private function caller_segment_invoke(scalar_signature $worker): string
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
				++$grant;
				array_push($parameters, "ptr %data$suffix", "i64 %offset$suffix", "i64 %length$suffix");
				$args[] = "ptr %view$suffix";
				$views .= "  %view$suffix = alloca $view, align 8\n"
					. "  %start$suffix = getelementptr i64, ptr %data$suffix, i64 %offset$suffix\n"
					. "  store ptr %start$suffix, ptr %view$suffix\n"
					. "  %length.addr$suffix = getelementptr $view, ptr %view$suffix, i32 0, i32 1\n"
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
