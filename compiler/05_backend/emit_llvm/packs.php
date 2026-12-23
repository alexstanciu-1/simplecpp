<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Emit Llvm operations for scalar variadic packs. */
trait Scalar_Llvm_Packs
{
	private const string PACK_DECLARATIONS = "%pack = type { ptr, i64 }\ndeclare ptr @scpp_scalar_element(ptr, i64, i64)\ndeclare void @llvm.memcpy.p0.p0.i64(ptr, ptr, i64, i1 immarg)\n";
	private int $next_access = 0;

	/** @var array<string,true> Private data emitted once per consuming source unit. */
	private array $constant_tables /** array<string,true> */ = [];

	/** Validate the index before reading a backing word or constructing a fresh owned string.
	 * @param lowered_cleanup_local[] $actions */
	private function constant_table_read(lowered_runtime_call $step, Llvm_Control $flow, array $actions /** list<lowered_cleanup_local> */): string
	{
		$table = $step->constant_table;
		$count = count($table->values);
		$text = $step->result->type === 'string';
		$element = $text ? '{ ptr, i64 }' : 'i64';
		$name = '@' . $table->name;
		$type = "[$count x $element]";
		if (!isset($this->constant_tables[$name])) {
			$rows = [];
			foreach ($table->values as $value) {
				$rows[] = $text ? "$element { ptr " . $this->literal($value) . ', i64 ' . strlen($value) . ' }' : "i64 $value";
			}
			$this->definitions .= "$name = private constant $type [" . implode(', ', $rows) . "]\n";
			$this->constant_tables[$name] = true;
		}

		$out = self::operand($step->result);
		$index = self::operand($step->arguments[0]->value);
		$id = $flow->name('table');
		$this->scalar_helpers['fixed_check'] = "declare i64 @scpp_fixed_index(i64, i64)\n";
		$read = $flow->call("i64 @scpp_fixed_index(i64 $index, i64 $count)", "$id.index", $actions)
			. "  %$id.ptr = getelementptr inbounds $type, ptr $name, i64 0, i64 %$id.index\n"
			. "  %$id = load $element, ptr %$id.ptr\n";
		if (!$text) return $read . "  store i64 %$id, ptr $out\n";
		$this->uses_string_storage = true;
		return $read . "  %$id.bytes = extractvalue $element %$id, 0\n  %$id.size = extractvalue $element %$id, 1\n"
			. $flow->call("void @scpp_string_bytes(ptr $out, ptr %$id.bytes, i64 %$id.size)", '', $actions);
	}

	/**
	 * Allocate once per frame. Fill from the already evaluated words and addresses at each call.
	 * @param list<lowered_runtime_argument> $operands
	 * @param list<string> $arguments
	 */
	private function argument_pack(lowered_argument_pack $pack, array $operands, Llvm_Control $flow,
		string &$scratch, array &$arguments): string
	{
		$id = $flow->name('native.pack');
		$count = count($pack->tags);
		$row = '{ i32, i64 }';
		$text = '';
		if ($count) $scratch .= "  %$id = alloca $row, i64 $count\n";
		foreach ($pack->tags as $index => $tag) {
			$input = $operands[$pack->start + $index]->value;
			$type = $input instanceof scalar_place ? 'ptr' : 'i64';
			$text .= "  %$id.$index = getelementptr $row, ptr %$id, i64 $index\n"
				. "  store i32 $tag, ptr %$id.$index\n"
				. "  %$id.$index.payload = getelementptr $row, ptr %$id.$index, i32 0, i32 1\n"
				. "  store $type " . self::operand($input) . ", ptr %$id.$index.payload\n";
		}
		$arguments[] = $count ? "ptr %$id" : 'ptr null';
		$arguments[] = "i64 $count";
		return $text;
	}

	/**
	 * Emit a fixed-array operation using its known extent and element type.
	 * @param string[] $args
	 * @param lowered_cleanup_local[] $actions
	 */
	private function fixed_instruction(scalar_instruction $step, array $args, Llvm_Control $flow, array $actions): string
	{
		if ($step->op === scalar_opcode::bytes_contains) {
			$this->scalar_helpers['memchr'] = "declare ptr @memchr(ptr, i32, i64) nounwind\n";
			$byte = $flow->name('needle');
			$found = $flow->name('found');
			$present = $flow->name('present');
			return "  %$byte = trunc i64 $args[1] to i32\n  %$found = call ptr @memchr(ptr $args[0], i32 %$byte, i64 $args[2])\n"
				. "  %$present = icmp ne ptr %$found, null\n  %$step->result = zext i1 %$present to i64\n";
		}

		$id = $step->result;
		if ($step->op === scalar_opcode::byte_load) return "  %$id.byte = load i8, ptr $args[0]\n  %$id = zext i8 %$id.byte to i64\n";
		if ($step->op === scalar_opcode::byte_store) {
			$name = $flow->name('byte');
			return "  %$name = trunc i64 $args[1] to i8\n  store i8 %$name, ptr $args[0]\n";
		}
		if ($step->op === scalar_opcode::bytes_zero) {
			$this->scalar_helpers['bytes_zero'] = "declare void @llvm.memset.p0.i64(ptr, i8, i64, i1 immarg)\n";
			return "  call void @llvm.memset.p0.i64(ptr $args[0], i8 0, i64 $args[1], i1 false)\n";
		}
		if ($step->op === scalar_opcode::bytes_copy) {
			$this->scalar_helpers['bytes_copy'] = "declare void @llvm.memmove.p0.p0.i64(ptr, ptr, i64, i1 immarg)\n";
			return "  call void @llvm.memmove.p0.p0.i64(ptr $args[0], ptr $args[1], i64 $args[2], i1 false)\n";
		}
		$this->scalar_helpers['fixed_check'] = "declare i64 @scpp_fixed_index(i64, i64)\n";
		return $flow->call("i64 @scpp_fixed_index(i64 $args[1], i64 $args[2])", "$id.index", $actions)
			. "  %$id.offset = mul i64 %$id.index, $args[3]\n  %$id = getelementptr inbounds i8, ptr $args[0], i64 %$id.offset\n";
	}

	/** Named pack values carry an address and count. The caller owns the temporary array through the call. @param lowered_cleanup_local[] $actions */
	private function pack_instruction(scalar_instruction $step, Llvm_Control $flow, array $actions): string
	{
		$id = $step->result;
		$args = array_map(self::operand(...), $step->arguments);
		if ($step->op === scalar_opcode::vector_pack) {
			$this->scalar_helpers['vec_size'] = "declare i64 @scpp_vec_size(ptr)\n";
			$this->scalar_helpers['vec_read_all'] = "declare void @scpp_vec_read_all(ptr, ptr, i64)\n";
			return "  %$id.size = call i64 @scpp_vec_size(ptr $args[0])\n  %$id.data = alloca i64, i64 %$id.size\n"
				. $flow->call("void @scpp_vec_read_all(ptr $args[0], ptr %$id.data, i64 %$id.size)", '', $actions)
				. "  %$id.base = insertvalue %pack poison, ptr %$id.data, 0\n  %$id = insertvalue %pack %$id.base, i64 %$id.size, 1\n";
		}
		if ($step->op === scalar_opcode::vector_copy && is_string($step->arguments[1])) {
			$data = $flow->name('pack_data');
			$size = $flow->name('pack_size');
			$this->scalar_helpers['vec_from_pack'] = "declare void @scpp_vec_from_pack(ptr, ptr, i64)
";
			$this->scalar_helpers['vec_drop'] = "declare void @scpp_vec_drop(ptr) nounwind
";
			return "  %$data = extractvalue %pack $args[1], 0
  %$size = extractvalue %pack $args[1], 1
"
				. $flow->call("void @scpp_vec_from_pack(ptr $args[0], ptr %$data, i64 %$size)", '', $actions);
		}
		$native = match ($step->op) {
			scalar_opcode::vector_read_string => 'read', scalar_opcode::vector_init => 'init', scalar_opcode::vector_copy => 'copy', scalar_opcode::vector_append => 'append',
			scalar_opcode::vector_set => 'set', scalar_opcode::vector_at => 'at', scalar_opcode::vector_size => 'size',
			scalar_opcode::vector_next => 'next', default => null,
		};
		if ($native !== null) {
			$prefix = $step->arguments[0] instanceof scalar_place && $step->arguments[0]->type === 'vector_string' ? 'vector_string' : 'vec';
			$result = $native === 'next' ? 'zeroext i1' : ($id === '' ? 'void' : 'i64');
			$types = array_map(static fn($v) => $v instanceof scalar_place ? 'ptr' : 'i64', $step->arguments);
			$this->scalar_helpers[$prefix . '_' . $native] = "declare $result @scpp_{$prefix}_$native(" . implode(', ', $types) . ")\n";
			if ($native === 'init' || $native === 'copy') $this->scalar_helpers[$prefix . '_drop'] = "declare void @scpp_{$prefix}_drop(ptr) nounwind\n";
			$actual = array_map(static fn($t, $v) => "$t $v", $types, $args);
			$call = "$result @scpp_{$prefix}_$native(" . implode(', ', $actual) . ')';
			if ($native === 'next') return $flow->call($call, "$id.ready", $actions) . "  %$id = zext i1 %$id.ready to i64\n";
			return $flow->call($call, $id, $actions);
		}
		if ($step->op === scalar_opcode::pack_size) return "  %$id = extractvalue %pack $args[0], 1\n";
		if ($step->op === scalar_opcode::pack_at || $step->op === scalar_opcode::pack_set) {
			$id = 'access' . $this->next_access++;
			$text = "  %$id.data = extractvalue %pack $args[0], 0\n  %$id.size = extractvalue %pack $args[0], 1\n"
				. $flow->call("ptr @scpp_scalar_element(ptr %$id.data, i64 %$id.size, i64 $args[1])", "$id.ptr", $actions);
			return $text . ($step->op === scalar_opcode::pack_set ? "  store i64 $args[2], ptr %$id.ptr\n" : "  %$step->result = load i64, ptr %$id.ptr\n");
		}
		if ($step->op === scalar_opcode::pack_copy) {
			$count = "%$id.size";
			$text = "  %$id.src = extractvalue %pack $args[0], 0\n  $count = extractvalue %pack $args[0], 1\n"
				. "  %$id.data = alloca i64, i64 $count\n  %$id.bytes = mul i64 $count, 8\n"
				. "  call void @llvm.memcpy.p0.p0.i64(ptr %$id.data, ptr %$id.src, i64 %$id.bytes, i1 false)\n";
		} else {
			$count = count($args);
			$text = "  %$id.data = alloca i64, i64 $count\n";
			foreach ($args as $i => $value) {
				$text .= "  %$id.$i = getelementptr i64, ptr %$id.data, i64 $i\n  store i64 $value, ptr %$id.$i\n";
			}
		}
		return $text . "  %$id.base = insertvalue %pack poison, ptr %$id.data, 0\n  %$id = insertvalue %pack %$id.base, i64 $count, 1\n";
	}
}
