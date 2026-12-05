<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Prepare joined launches in source order. The native executor admits the complete batch before dispatch. */
trait Llvm_Parallel
{
	/** Each executor callback receives the resolved grant slots in the worker's parameter order. */
	private function joined_jobs(ast_call_expression $batch): string
	{
		$limit = $batch instanceof ast_parallel_expression && $batch->receiver !== null ? $this->integer_operand($batch->receiver) : '9223372036854775807';
		$work = $this->call('scpp_llvm_parallel_new', 'ptr', ['ptr %frame', "i64 $limit"]);
		$capped = false;
		foreach ($batch->arguments as $launch) {
			if ($launch instanceof ast_inline_job && $launch->arguments[0] instanceof ast_job_repetition) $capped = true;
		}
		$pending = [];
		foreach ($batch->arguments as $launch) {
			$id = $this->next++;
			$wrapper = "joined.$id";
			$inline = $launch instanceof ast_inline_job;
			$target = $inline ? $this->callable_value($launch->receiver) : 'null';
			$iteration = $inline ? $launch->iteration : null;
			$bound = $limit = '1';
			if ($iteration !== null) {
				$settings = $launch->arguments[0];
				$bound = $this->integer_operand($settings instanceof ast_job_repetition ? $settings->arguments[0] : $settings);
				$this->call('scpp_llvm_parallel_bound', 'void', ["i64 $bound"]);
				$limit = $settings instanceof ast_job_repetition ? $this->integer_operand($settings->arguments[1]) : '9223372036854775807';
			}
			if ($capped) $this->call('scpp_llvm_parallel_group', 'void', ["ptr $work", "i64 $bound", "i64 $limit"]);
			if ($iteration !== null) {
				$index = $this->call('scpp_llvm_literal_int', 'ptr', ['ptr %frame', 'i64 0']);
				$this->locals[spl_object_id($iteration)] = $index;
				$this->body .= "  br label %jobs.$id\njobs.$id:\n  %i$id = load i64, ptr $index\n  %more$id = icmp slt i64 %i$id, $bound\n  br i1 %more$id, label %schedule.$id, label %scheduled.$id\nschedule.$id:\n";
			}
			$count = count($launch->arguments);
			$job = $this->call('scpp_llvm_parallel_job', 'ptr', ["ptr $work", "ptr @$wrapper", "ptr $target", "i64 $count"]);
			$body = '';
			$args = [];
			foreach ($launch->arguments as $i => $grant) {
				$kind = $inline ? $launch->binding_kinds[$i] : '';
				if ($kind === 'value' || $kind === 'each') {
					$slot = $kind === 'each' ? $index : $this->value($grant);
					$snapshot = $this->copy($kind === 'each' ? type_int64::instance() : $grant->type_def(), $slot);
					$this->call('scpp_llvm_parallel_input', 'void', ["ptr $job", "i64 $i", "ptr $snapshot"]);
				} elseif ($iteration === null && count($grant->arguments) === 3) {
					// Ordinary local bounds are read after the last range or scalar snapshot.
					$pending[] = [$job, $i, $grant];
				} else $this->joined_grant($job, $i, $grant);
				if (!$inline) {
					$body .= "  %s$i = getelementptr ptr, ptr %args, i64 $i\n  %p$i = load ptr, ptr %s$i\n";
					$args[] = "ptr %p$i";
				}
			}
			if ($iteration !== null) {
				unset($this->locals[spl_object_id($iteration)]);
				$this->body .= "  %step$id = add i64 %i$id, 1\n  store i64 %step$id, ptr $index\n  br label %jobs.$id\nscheduled.$id:\n";
			}
			if ($inline) {
				$this->declarations['scpp_llvm_invoke'] = "declare ptr @scpp_llvm_invoke(ptr, ptr, ptr)\n";
				$body = "  %slot = call ptr @scpp_llvm_invoke(ptr %frame, ptr %target, ptr %args)\n  %r = load i64, ptr %slot\n";
			} else {
				$worker = Llvm_Unit::symbol($launch->implementation());
				$this->declarations[$worker] = "declare i64 @$worker(" . implode(', ', array_fill(0, $count, 'ptr')) . ")\n";
				$body .= "  %r = call i64 @$worker(" . implode(', ', $args) . ")\n";
			}
			$this->globals .= "define internal i64 @$wrapper(ptr %frame, ptr %target, ptr %args) {\n{$body}  ret i64 %r\n}\n";
		}
		foreach ($pending as [$job, $i, $grant]) $this->joined_grant($job, $i, $grant);
		return $this->call('scpp_llvm_parallel_join', 'ptr', ['ptr %frame', "ptr $work"]);
	}

	/** Capture the selected coordinates and defer borrowing storage until all launch inputs are settled. */
	private function joined_grant(string $job, int $i, ast_call_expression $grant): void
	{
		$source = $grant->arguments[0];
		$collection = $this->value($source);
		if (count($grant->arguments) === 3) {
			$start = $this->integer_operand($grant->arguments[1]);
			$extent = $this->integer_operand($grant->arguments[2]);
		} else {
			$range = $this->value($grant->arguments[1]);
			$start = $this->scalar_load('i64', $this->call('scpp_llvm_range_offset', 'ptr', ["ptr $range"]));
			$extent = $this->scalar_load('i64', $this->call('scpp_llvm_range_length', 'ptr', ["ptr $range"]));
		}
		$mode = $grant->type_def()->read_only ? 'read' : 'write';
		$borrow = "scpp_llvm_grant_{$mode}_" . Llvm_Records::storage($source->type_def());
		$this->declarations[$borrow] = "declare void @$borrow(ptr, ptr, i64, i64)\n";
		$this->call('scpp_llvm_parallel_grant', 'void', ["ptr $job", "i64 $i", "ptr $collection", "i64 $start", "i64 $extent", "ptr @$borrow"]);
	}

	private function segment_slot(ast_expression $receiver, ast_expression $index): string
	{
		$source = $this->value($receiver);
		$key = $this->integer_operand($index);
		$mode = $receiver->type_def()->read_only ? 'read' : 'write';
		$slot = $this->call("scpp_llvm_segment_$mode", 'ptr', ["ptr $source", "i64 $key"]);
		return $receiver->type_def()->element instanceof record_type_definition ? $this->call('scpp_llvm_segment_record_slot', 'ptr', ["ptr $slot"]) : $slot;
	}

	/** @return array{string,string,string,string} Item, key, iteration mark and cursor. */
	private function segment_advance(segment_type $type, string $source, int $id, string $cursor, bool $keys_only): array
	{
		$length = $this->call('scpp_llvm_segment_count', 'i64', ["ptr $source"]);
		$this->body .= "  br label %advance.$id\nadvance.$id:\n";
		$mark = $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']);
		if ($type->key !== null) {
			$live = $this->call('scpp_llvm_segment_next', 'i32', ["ptr $source", "ptr $cursor"]);
			$this->body .= "  %live$id = icmp ne i32 $live, 0\n";
		}
		$this->body .= "  %index$id = load i64, ptr $cursor\n";
		if ($type->key === null) $this->body .= "  %live$id = icmp ult i64 %index$id, $length\n";
		$this->body .= "  br i1 %live$id, label %item.$id, label %done.$id\nitem.$id:\n";
		$args = ["ptr $source", "i64 %index$id"];
		$key = $type->key === null ? $cursor : $this->call('scpp_llvm_segment_key', 'ptr', $args);
		$mode = $type->key === null ? ($type->read_only ? 'read' : 'write') : ($type->read_only ? 'value' : 'writable_value');
		$item = $keys_only ? $key : $this->call("scpp_llvm_segment_$mode", 'ptr', $args);
		if ($type->key === null && $type->element instanceof record_type_definition) $item = $this->call('scpp_llvm_segment_record_slot', 'ptr', ["ptr $item"]);
		return [$item, $key, $mark, $cursor];
	}
}
