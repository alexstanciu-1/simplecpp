<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Emit the runtime descriptors and worker adapters for one admitted batch. */
trait Llvm_Parallel
{
	/**
	 * Materialize job descriptors and join the workers before exposing their results.
	 * @param lowered_cleanup_local[] $actions
	 */
	private function parallel_join(lowered_parallel_join $step, Llvm_Control $flow, array $actions, string &$scratch): string
	{
		$text = '';
		$this->scalar_helpers['join'] = "declare void @scpp_segments_join(ptr, ptr, i64, ptr, i64)\n";
		$jobs = [];
		$ranges = [];
		foreach ($step->jobs as [$worker, $grants, $values]) {
			$callback = "@segment_worker_$worker->name";
			$wrapper = "define internal i64 $callback(ptr %views, ptr %values) {\n";
			$args = [];
			$view = $value = 0;
			foreach ($worker->inputs as $i => $_) {
				if (($worker->parameter_types[$i] ?? null) === 'segment') {
					$this->scalar_helpers['segment_nth'] = "declare ptr @scpp_segment_nth(ptr, i64) nounwind\n";
					$wrapper .= "  %v$i = call ptr @scpp_segment_nth(ptr %views, i64 $view)\n";
					$args[] = "ptr %v$i";
					++$view;
				} else {
					$wrapper .= "  %addr$i = getelementptr i64, ptr %values, i64 $value\n  %v$i = load i64, ptr %addr$i\n";
					$args[] = "i64 %v$i";
					++$value;
				}
			}
			$this->scalar_helpers[$callback] = $wrapper . "  %r = call i64 @fn_$worker->name(" . implode(', ', $args) . ")\n  ret i64 %r\n}\n";
			$storage = 'null';
			if ($values) {
				$rows = array_map(static fn($v) => ['i64 ' . self::operand($v)], $values);
				$storage = '%' . $this->descriptor_array($rows, '{ i64 }', $flow, $scratch, $text);
			}
			$jobs[] = ['i64 ' . count($grants), "ptr $callback", "ptr $storage"];
			foreach ($grants as [$vector, $offset, $length, $read, $record]) {
				$ranges[] = ["ptr %$vector->name", 'i64 ' . self::operand($offset), 'i64 ' . self::operand($length), 'i64 ' . (int)$read,
					$record === null ? 'i64 0' : "i64 ptrtoint (ptr getelementptr (%$record, ptr null, i32 1) to i64)", 'i64 ' . lowered_parallel_join::container_kind($vector)];
			}
		}
		$workers = $this->descriptor_array($jobs, '{ i64, ptr, ptr }', $flow, $scratch, $text);
		$views = $this->descriptor_array($ranges, '{ ptr, i64, i64, i64, i64, i64 }', $flow, $scratch, $text);
		if ($step->batch !== null) {
			$this->scalar_helpers['batch_push'] = "declare void @scpp_job_batch_push(ptr, ptr, ptr, i64)\n";
			return $text . $flow->call("void @scpp_job_batch_push(ptr %{$step->batch->name}, ptr %$workers, ptr %$views, i64 " . count($step->jobs[0][2]) . ')', '', $actions);
		}
		$text .= $flow->call("void @scpp_segments_join(ptr %{$step->output->name}, ptr %$workers, i64 " . count($jobs) . ", ptr %$views, i64 " . self::operand($step->workers) . ")", '', $actions);
		return $text;
	}

	/**
	 * Place a fixed descriptor array in the entry block and populate it at the call site.
	 * @param string[][] $rows
	 */
	private function descriptor_array(array $rows, string $type, Llvm_Control $flow, string &$scratch, string &$text): string
	{
		$slot = $flow->name('descriptors');
		$scratch .= "  %$slot = alloca [" . count($rows) . " x $type]\n";
		foreach ($rows as $i => $fields) foreach ($fields as $j => $field) {
			$addr = $flow->name('field');
			$text .= "  %$addr = getelementptr $type, ptr %$slot, i64 $i, i32 $j\n  store $field, ptr %$addr\n";
		}
		return $slot;
	}
}
