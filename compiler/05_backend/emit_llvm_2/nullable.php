<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Physical nullable storage over an owned payload with a reserved state. */
trait Llvm2_Nullable
{
	/** Verify the published geometry against the actual installed payload. */
	private function nullable_type(string $slot): string
	{
		$layout = type_registry::NULLABLE_STORAGE[$slot];
		$key = $this->text_key();
		$header = sequence_header::owner($key);
		$extent = compact_buffer::extent($key);
		$physical = $header->layout(1, 1, $extent);
		if ($layout !== (Llvm2_Target::facts()['nullable_storage'][$slot] ?? null)
			|| $layout['payload'] !== 'string' || $layout['kind'] !== 'reserved_byte'
			|| $header !== sequence_header::wide || $physical['size'] !== $layout['size']
			|| $physical['tag'] !== $layout['offset'] || $layout['alignment'] !== 8
			|| $extent > 127 || $layout['null'] <= (128 | $extent)) {
			throw new \RuntimeException("Incompatible runtime_2 nullable storage $slot");
		}
		return $this->buffer_type($key);
	}

	/** The absent byte is never passed to a payload operation as a live value. */
	private function nullable_ops(string $slot): string
	{
		$name = "@nullable.$slot";
		if (isset($this->globals[$name])) return $name;
		$type = $this->nullable_type($slot);
		$layout = type_registry::NULLABLE_STORAGE[$slot];
		[$offset, $null, $align, $size] = [$layout['offset'], $layout['null'], $layout['alignment'], $layout['size']];
		$key = $this->text_key();
		$ops = $this->buffer_ops($key);
		$copy = $this->owner_copy($key, $ops);
		$this->globals[$name] = <<<IR
define internal void $name.init(ptr %slot) {
  store $type zeroinitializer, ptr %slot
  %tag = getelementptr i8, ptr %slot, i64 $offset
  store i8 $null, ptr %tag
  ret void
}
define internal i1 $name.present(ptr %slot) {
  %tag = getelementptr i8, ptr %slot, i64 $offset
  %state = load i8, ptr %tag
  %live = icmp ne i8 %state, $null
  ret i1 %live
}
define internal void $name.drop(ptr %slot) {
  %live = call i1 $name.present(ptr %slot)
  br i1 %live, label %retire, label %done
retire:
  call void $ops.drop(ptr %slot)
  call void $name.init(ptr %slot)
  br label %done
done:
  ret void
}
define internal void $name.deliver(ptr %dst, ptr %src) {
  call void @llvm.memcpy.p0.p0.i64(ptr %dst, ptr %src, i64 $size, i1 false)
  call void $name.init(ptr %src)
  ret void
}
define internal void $name.move(ptr %dst, ptr %src) {
  %same = icmp eq ptr %dst, %src
  br i1 %same, label %done, label %transfer
transfer:
  call void $name.drop(ptr %dst)
  call void $name.deliver(ptr %dst, ptr %src)
  br label %done
done:
  ret void
}
define internal i1 $name.wrap(ptr %dst, ptr %src) {
  %same = icmp eq ptr %dst, %src
  br i1 %same, label %done, label %stage
stage:
  %tmp = alloca $type, align $align
  call void $ops.init(ptr %tmp)
  %ok = call i1 $copy(ptr %tmp, ptr %src)
  br i1 %ok, label %commit, label %rollback
rollback:
  call void $ops.drop(ptr %tmp)
  ret i1 false
commit:
  call void $name.move(ptr %dst, ptr %tmp)
  br label %done
done:
  ret i1 true
}
define internal i1 $name.assign(ptr %dst, ptr %src) {
  %live = call i1 $name.present(ptr %src)
  br i1 %live, label %copy, label %clear
copy:
  %ok = call i1 $name.wrap(ptr %dst, ptr %src)
  ret i1 %ok
clear:
  call void $name.drop(ptr %dst)
  ret i1 true
}

IR;
		return $name;
	}

	private function nullable_write(lowered_nullable_string_write $step, string $id): string
	{
		$ops = $this->nullable_ops($step->destination->type);
		$dst = self::operand($step->destination);
		if ($step->source === null) return "  call void $ops.drop(ptr $dst)\n";
		$src = self::operand($step->source);
		return "  $id.ok = call i1 $ops.{$step->op->name}(ptr $dst, ptr $src)\n"
			. $this->guard("$id.ok", 'allocation_failed');
	}

	private function nullable_instruction(scalar_instruction $step, string $id): ?string
	{
		$index = $step->op === scalar_opcode::result_copy_payload ? 1 : 0;
		$slot = $step->arguments[$index] ?? null;
		if (!$slot instanceof scalar_place || !isset(type_registry::NULLABLE_STORAGE[$slot->type])) return null;
		$a = self::operand($step->arguments[0]);
		$b = self::operand($step->arguments[1] ?? 0);
		switch ($step->op) {
			case scalar_opcode::error_init:
				return '  call void ' . $this->nullable_ops($slot->type) . ".init(ptr $a)\n";
			case scalar_opcode::result_present:
				$ops = $this->nullable_ops($slot->type);
				return "  $id.live = call i1 $ops.present(ptr $a)\n  $id = zext i1 $id.live to i64\n";
			case scalar_opcode::result_copy_payload:
				$ops = $this->nullable_ops($slot->type);
				$tmp = '%text.extract.' . $this->next++;
				$payload = new scalar_place($slot->name, 'string');
				return "  $tmp.live = call i1 $ops.present(ptr $b)\n"
					. $this->guard("$tmp.live", 'carrier_no_value') . $this->transfer($payload, $a, false, $tmp);
			case scalar_opcode::collection_move_replace:
				return '  call void ' . $this->nullable_ops($slot->type) . ".move(ptr $a, ptr $b)\n";
			default:
				return null;
		}
	}
}
