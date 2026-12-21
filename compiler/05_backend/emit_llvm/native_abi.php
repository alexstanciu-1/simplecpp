<?php
declare(strict_types=1);
namespace scpp\compiler;

/** Direct calls use the qualified ABI, including exact-width results and borrowed projections. */
trait Llvm_Native_Abi
{
	/** @param lowered_cleanup_local[] $actions */
	private function native_abi(lowered_runtime_call $step, Llvm_Control $flow, array $actions, string &$scratch): string
	{
		$plan = $step->abi;
		$id = $flow->name('native');
		$text = '';
		$values = ['null' => 'null', 'record' => "%$id.record"];
		foreach ($step->arguments as $i => $argument) {
			if ($argument->kind === 'static_bytes') {
				$values["data:$i"] = $this->literal($argument->value);
				$values["length:$i"] = strlen($argument->value);
				continue;
			}
			$value = self::operand($argument->value);
			if ($argument->kind !== 'string') {
				$values[$i] = $value;
				continue;
			}
			$this->uses_string_storage = true;
			$this->scalar_helpers['string_data'] = "declare ptr @scpp_string_data(ptr) nounwind\n";
			$values["data:$i"] = "%$id.data.$i";
			$values["length:$i"] = "%$id.length.$i";
			$text .= "  %$id.data.$i = call ptr @scpp_string_data(ptr $value)\n"
				. "  %$id.length.$i = call i64 @scpp_string_size(ptr $value)\n";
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
