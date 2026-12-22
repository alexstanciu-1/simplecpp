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
		$this->scalar_helpers['string_data'] = "declare ptr @scpp_string_data(ptr) nounwind\n";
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
		$this->provider_calls['scpp_string_size'] = true;
		$owner = self::operand($step->owner);
		$text = "  %$id.size = call i64 @scpp_string_size(ptr $owner)\n";
		[$literal, $n] = $this->byte_span($step->bytes, $id, $text);
		$delta = $step->literal_left ? "$n, %$id.size" : "%$id.size, $n";
		if ($step->bytes === '') return $text . "  %$step->result = sub i64 $delta\n";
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
			} else $values[$i] = self::operand($argument->value);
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
			$args[] = "$type " . (is_array($from) ? $from['constant'] : $values[$from]);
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
		if ($step->result) $text .= "  store i64 $result, ptr " . self::operand($step->result) . "\n";
		return $text;
	}
}
