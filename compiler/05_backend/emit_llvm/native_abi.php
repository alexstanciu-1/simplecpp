<?php
declare(strict_types=1);
namespace scpp\compiler;

/** Direct calls use the qualified ABI, including exact-width results and borrowed projections. */
trait Llvm_Native_Abi
{
	/** Project the owner at the read, never across later argument effects. @return array{string,string} */
	private function byte_span(string|scalar_place $input, string $id, string &$text): array
	{
		if (is_string($input)) return [$this->literal($input), (string)strlen($input)];
		$this->uses_string_storage = true;
		$this->binding('scpp_string_data', 'canonical-string');
		$this->scalar_helpers['string_data'] = "declare ptr @scpp_string_data(ptr) nounwind\n";
		$this->binding('scpp_string_size', 'canonical-string');
		$this->provider_calls['scpp_string_size'] = true;
		$owner = self::operand($input);
		$text .= "  %$id = call ptr @scpp_string_data(ptr $owner)\n"
			. "  %$id.length = call i64 @scpp_string_size(ptr $owner)\n";
		return ["%$id", "%$id.length"];
	}

	/** Compare only the common bytes. An equality test can reject differing lengths immediately. */
	private function literal_comparison(lowered_literal_comparison $step, Llvm_Control $flow): string
	{
		$id = $flow->name('literal');
		$this->uses_string_storage = true;
		$this->binding('scpp_string_size', 'canonical-string');
		$this->provider_calls['scpp_string_size'] = true;
		$owner = self::operand($step->owner);
		$text = "  %$id.size = call i64 @scpp_string_size(ptr $owner)\n";
		[$literal, $n] = $this->byte_span($step->bytes, $id, $text);
		$delta = $step->literal_left ? "$n, %$id.size" : "%$id.size, $n";
		if ($step->bytes === '') return $text . "  %$step->result = sub i64 $delta\n";
		$this->binding('scpp_string_data', 'canonical-string');
		$this->scalar_helpers['string_data'] = "declare ptr @scpp_string_data(ptr) nounwind\n";
		$this->scalar_helpers['memcmp'] = "declare i32 @memcmp(ptr, ptr, i64) nounwind\n";
		$args = $step->literal_left ? "ptr $literal, ptr %$id.data" : "ptr %$id.data, ptr $literal";
		$count = $n;
		if ($step->ordered) {
			$count = "%$id.count";
			$text .= "  %$id.short = icmp ult i64 %$id.size, $n\n"
				. "  $count = select i1 %$id.short, i64 %$id.size, i64 $n\n  %$id.read = icmp ne i64 $count, 0\n";
		} else $text .= "  %$id.read = icmp eq i64 %$id.size, $n\n";
		return $text . "  %$id.delta = sub i64 $delta\n"
			. "  br i1 %$id.read, label %$id.compare, label %$id.skip\n$id.skip:\n  br label %$id.done\n$id.compare:\n"
			. "  %$id.data = call ptr @scpp_string_data(ptr $owner)\n  %$id.raw = call i32 @memcmp($args, i64 $count)\n"
			. "  %$id.order = sext i32 %$id.raw to i64\n  %$id.tie = icmp eq i32 %$id.raw, 0\n"
			. "  %$id.value = select i1 %$id.tie, i64 %$id.delta, i64 %$id.order\n  br label %$id.done\n$id.done:\n"
			. "  %$step->result = phi i64 [ %$id.delta, %$id.skip ], [ %$id.value, %$id.compare ]\n";
	}

	/** Load the active storage only after evaluating every source argument. */
	private static function byte_storage(scalar_place $place, string $id): string
	{
		$base = self::operand($place);
		$wide = $place->wide_header;
		if ($n = $place->inline_slots) return self::inline_view($base, '', $n, $wide, $id, $place->buffer);
		return "  %$id.data = load ptr, ptr $base\n" . self::vector_header($base, "$id.live", false, true, $wide)
			. self::vector_header($base, "$id.cap", true, true, $wide);
	}

	/** A negative report leaves all bytes private. Reject over-reports before touching the owner.
	 * @param lowered_cleanup_local[] $actions */
	private function publish_bytes(scalar_place $place, string $id, string $written, string $limit, Llvm_Control $flow, array $actions): string
	{
		return "  %$id.success = icmp sge i64 $written, 0\n  br i1 %$id.success, label %$id.commit, label %$id.end\n$id.commit:\n"
			. $this->buffer_guard($flow, $actions, "$id.report", "ule i64 $written, $limit", 1)
			. self::commit_bytes($place, $id, $written);
	}

	/** The checked view ends before the fresh suffix even when the owner is shared by both operands.
	 * @param lowered_cleanup_local[] $actions */
	private function append_bytes(scalar_place $place, string $view, Llvm_Control $flow, array $actions): string
	{
		$id = $flow->name('append');
		$this->uses_memcpy = true;
		return self::byte_storage($place, $id)
			. "  %$id.room = sub nuw i64 %$id.cap, %$id.live\n"
			. $this->buffer_guard($flow, $actions, "$id.extent", "ule i64 $view.length, %$id.room", 0)
			. "  %$id.empty = icmp eq i64 $view.length, 0\n  br i1 %$id.empty, label %$id.end, label %$id.copy\n$id.copy:\n"
			. "  %$id.tail = getelementptr i8, ptr %$id.data, i64 %$id.live\n"
			. "  call void @llvm.memcpy.p0.p0.i64(ptr %$id.tail, ptr $view, i64 $view.length, i1 false)\n"
			. self::commit_bytes($place, $id, "$view.length");
	}

	/** Publish once the entire reported suffix is initialized and known to fit. */
	private static function commit_bytes(scalar_place $place, string $id, string $written): string
	{
		$text = "  %$id.next = add nuw i64 %$id.live, $written\n";
		if ($n = $place->inline_slots) $text .= self::inline_publish(self::operand($place), $n, $place->wide_header, $id, "%$id.next");
		elseif ($place->wide_header) $text .= "  store i64 %$id.next, ptr %$id.live.ptr\n";
		else $text .= "  %$id.raw = trunc i64 %$id.next to i32\n  store i32 %$id.raw, ptr %$id.live.ptr\n";
		return $text . "  br label %$id.end\n$id.end:\n";
	}

	/** @param lowered_cleanup_local[] $actions */
	private function native_abi(lowered_runtime_call $step, Llvm_Control $flow, array $actions, string &$scratch): string
	{
		$plan = $step->abi;
		$id = $flow->name('native');
		$text = '';
		$values = ['null' => 'null', 'record' => "%$id.record"];
		foreach ($step->arguments as $i => $argument) {
			if ($argument->kind === 'static_bytes' || $argument->kind === 'string') {
				[$values["data:$i"], $values["length:$i"]] = $this->byte_span($argument->value, "$id.$i", $text);
			} elseif ($argument->kind === 'float64_bits') {
				$values[$i] = "%$id.$i";
				$text .= "  %$id.$i = bitcast i64 " . self::operand($argument->value) . " to double\n";
			} else $values[$i] = self::operand($argument->value);
		}
		if ($output = $plan['output'] ?? null) {
			$i = $output['parameter'];
			$place = $step->arguments[$i]->value;
			$text .= self::byte_storage($place, $id) . "  %$id.room = sub nuw i64 %$id.cap, %$id.live\n";
			$limit = "%$id.room";
			if ($output['limit'] !== 'available') {
				$limit = $values[$output['limit']];
				$text .= $this->buffer_guard($flow, $actions, "$id.extent", "ule i64 $limit, %$id.room", 1);
			}
			$text .= "  %$id.tail = getelementptr i8, ptr %$id.data, i64 %$id.live\n";
			$values["output_data:$i"] = "%$id.tail";
			$values["output_limit:$i"] = $limit;
		}
		if ($record = $plan['record']) {
			$size = $record['size'];
			$scratch .= "  %$id.record = alloca [$size x i8], align {$record['align']}\n";
			$this->scalar_helpers['bytes_zero'] = "declare void @llvm.memset.p0.i64(ptr, i8, i64, i1 immarg)\n";
			$text .= "  call void @llvm.memset.p0.i64(ptr %$id.record, i8 0, i64 $size, i1 false)\n";
			foreach ($plan['write'] as $field => $input) {
				$text .= "  %$id.$field = getelementptr i8, ptr %$id.record, i64 {$record['offsets'][$field]}\n"
					. "  store i64 {$values[$input]}, ptr %$id.$field, align 1\n";
			}
		}
		$types = $args = [];
		foreach ($plan['args'] as [$type, $from]) {
			$types[] = $type;
			$value = is_array($from) ? $from['constant'] : $values[$from];
			if ($type === 'i32' && is_int($from)) {
				$n = count($args);
				$text .= "  %$id.arg.$n = trunc i64 $value to i32\n";
				$value = "%$id.arg.$n";
			}
			$args[] = "$type $value";
		}
		$type = $plan['result'];
		$this->scalar_helpers["native.$step->operation"] = "declare $type @$step->operation(" . implode(', ', $types) . ")\n";
		$text .= $flow->call("$type @$step->operation(" . implode(', ', $args) . ')', $id, $actions);
		$result = "%$id";
		if ($drop = $plan['release']) {
			$this->scalar_helpers["native.$drop"] = "declare void @$drop(ptr)\n";
			$text .= "  %$id.ok = icmp ne ptr %$id, null\n  br i1 %$id.ok, label %$id.release, label %$id.end\n$id.release:\n"
				. $flow->call("void @$drop(ptr %$id)", '', $actions)
				. "  br label %$id.end\n$id.end:\n  %$id.word = zext i1 %$id.ok to i64\n";
			$result = "%$id.word";
		} elseif ($field = $plan['read']) {
			$text .= "  %$id.ok = icmp eq i32 %$id, 0\n  %$id.ptr = getelementptr i8, ptr %$id.record, i64 {$record['offsets'][$field]}\n"
				. "  %$id.field = load i64, ptr %$id.ptr, align 1\n  %$id.word = select i1 %$id.ok, i64 %$id.field, i64 -1\n";
			$result = "%$id.word";
		} elseif ($type === 'i32') {
			$text .= "  %$id.word = sext i32 %$id to i64\n";
			$result = "%$id.word";
		}
		if ($output) $text .= $this->publish_bytes($place, $id, $result, $limit, $flow, $actions);
		if ($step->result) $text .= "  store i64 $result, ptr " . self::operand($step->result) . "\n";
		return $text;
	}
}
