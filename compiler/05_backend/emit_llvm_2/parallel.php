<?php

declare(strict_types=1);
namespace scpp\compiler;

/** The standalone target's fixed caller-executed read segment. */
trait Llvm2_Parallel
{
	private const string CALLER_SEGMENT = '{ptr, i64}';

	private function caller_segment_read(scalar_instruction $step, string $id): string
	{
		$view = self::CALLER_SEGMENT;
		$segment = self::operand($step->arguments[0]);
		$text = "  $id.length.addr = getelementptr $view, ptr $segment, i32 0, i32 1\n";
		if ($step->op === scalar_opcode::segment_size) return $text . "  $id = load i64, ptr $id.length.addr\n";
		$index = self::operand($step->arguments[1]);
		return $text . "  $id.length = load i64, ptr $id.length.addr\n  $id.valid = icmp ult i64 $index, $id.length\n"
			. $this->checked("$id.valid", 'Segment index')
			. "  $id.data = load ptr, ptr $segment\n  $id.addr = getelementptr i64, ptr $id.data, i64 $index\n"
			. "  $id = load i64, ptr $id.addr\n";
	}

	/** The grant first borrows the current owner after all offsets and scalar values have been evaluated. */
	private function caller_vector_join(lowered_parallel_join $step): string
	{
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
		return $this->view($vector, $id)
			. "  $id.start = icmp ule i64 $offset, $id.size\n" . $this->checked("$id.start", 'Segment bounds')
			. "  $id.remaining = sub nuw i64 $id.size, $offset\n  $id.length = icmp ule i64 $length, $id.remaining\n"
			. $this->checked("$id.length", 'Segment bounds')
			. "  $call = call $type $helper($arguments)\n" . $layout->check($call)
			. "  br i1 $call.failed, label $id.fail, label $id.ok\n" . substr($id, 1) . ".fail:\n"
			. $this->propagate($layout->state($call)) . substr($id, 1) . ".ok:\n"
			. "  $id.grown = call i1 $ops.grow(ptr %$out->name, i64 1)\n" . $this->guard("$id.grown", 'allocation_failed')
			. $this->view($out, "$id.out") . $layout->read($call, substr($id, 1) . '.value')
			. "  store i64 $id.value, ptr $id.out.data\n  call void $ops.publish(ptr %$out->name, i64 1)\n";
	}

	/** The borrowed view stays within the call even when the join occurs inside a source loop. */
	private function caller_segment_invoke(scalar_signature $worker): string
	{
		$helper = '@caller.segment.' . $worker->name;
		$view = self::CALLER_SEGMENT;
		$type = $this->result_layout($worker)->type();
		$parameters = ['ptr %data', 'i64 %offset', 'i64 %length'];
		$args = [];
		foreach (array_keys($worker->inputs) as $index) {
			if (($worker->parameter_types[$index] ?? null) === 'segment') {
				$args[] = 'ptr %view';
			} else {
				$value = "i64 %value.$index";
				$args[] = $value;
				$parameters[] = $value;
			}
		}
		$inputs = implode(', ', $parameters);
		$arguments = implode(', ', $args);
		$this->imports[$this->identity($worker)] = $worker;
		$target = $this->function_address($worker);
		$this->globals[$helper] = <<<IR
define internal $type $helper($inputs) {
entry:
  %view = alloca $view, align 8
  %start = getelementptr i64, ptr %data, i64 %offset
  store ptr %start, ptr %view
  %length.addr = getelementptr $view, ptr %view, i32 0, i32 1
  store i64 %length, ptr %length.addr
  %result = call $type $target($arguments)
  ret $type %result
}

IR;
		return $helper;
	}
}
