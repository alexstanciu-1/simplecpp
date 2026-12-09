<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Emit the runtime descriptors and worker adapters for one admitted batch. */
trait Cpp_Parallel
{
	/** Materialize job descriptors and join the workers before exposing their results. */
	private function parallel_join(lowered_parallel_join $step): string
	{
		$this->uses_parallel = true;
		$jobs = [];
		$ranges = [];
		$snapshots = '';
		foreach ($step->jobs as $id => [$worker, $grants, $values]) {
			$args = [];
			foreach ($grants as [$vector, $offset, $length, $readonly, $record]) {
				$ranges[] = "{&$vector->name, " . $this->value($offset) . ', ' . $this->value($length) . ', ' . (int)$readonly . ', ' . ($record === null ? '0' : "sizeof($record)") . ', ' . lowered_parallel_join::container_kind($vector) . '}';
			}
			$view = $value = 0;
			foreach ($worker->inputs as $i => $_) {
				if (($worker->parameter_types[$i] ?? null) === 'segment') $args[] = 'scpp_segment_nth(views, ' . $view++ . ')';
				else $args[] = 'values[' . $value++ . ']';
			}
			$views_param = $view ? 'const void* views' : 'const void*';
			$values_param = $value ? 'const int64_t* values' : 'const int64_t*';
			$callback = "[]($views_param, $values_param) { return fn_" . $worker->name . '(' . implode(', ', $args) . '); }';
			if ($values) $snapshots .= "      const int64_t values{$id}[]{" . implode(', ', array_map($this->value(...), $values)) . "};\n";
			$jobs[] = '{' . count($grants) . ", $callback, " . ($values ? "values$id" : 'nullptr') . '}';
		}
		$range_data = $ranges ? 'ranges' : 'nullptr';
		$dispatch = $step->batch !== null
			? "scpp_job_batch_push({$step->batch->name}, jobs, $range_data, " . count($step->jobs[0][2]) . ')'
			: "scpp_segments_join(&{$step->output->name}, jobs, " . count($jobs) . ", $range_data, " . $this->value($step->workers) . ')';
		return "    {\n" . $snapshots . ($ranges ? "      const scpp_segment_grant ranges[]{" . implode(', ', $ranges) . "};\n" : '')
			. "      const scpp_segment_job jobs[]{" . implode(', ', $jobs) . "}; $dispatch; }\n";
	}
}
