<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Owned local state behind the status word and fresh indirect payload of an authored call.
 * Stage 3 M11 preserve indirect payload activation on success for ordinary and generic calls.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::RETURNS)]
#[Responsibilities(Responsibility::ABI, Responsibility::LLVM_TYPES, Responsibility::LLVM_INSTRUCTIONS)]
#[MigrationPending('M11')]
trait Llvm2_Text_Result
{
	private function text_result_type(): string
	{
		$text = $this->buffer_type($this->text_key());
		$this->globals['r2.result.string'] = "%r2.result.string = type { i64, $text }\n";
		return '%r2.result.string';
	}

	/** Map the prepared result slot to its physical LLVM type. */
	private function indirect_result_type(string $slot): string
	{
		$family = lowered_layout::INDIRECT_PAYLOADS[$slot];
		if ($family === 'string') return $this->text_result_type();
		$box = $this->inline_box_type($family);
		$name = "r2.result.$family";
		$this->globals[$name] = "%$name = type { i64, $box }\n";
		return "%$name";
	}

	/** Select ownership operations for the prepared indirect result storage. */
	private function indirect_result_ops(string $slot): string
	{
		$family = lowered_layout::INDIRECT_PAYLOADS[$slot];
		$boxed = $family !== 'string';
		$name = $boxed ? "@$family.result" : '@text.result';
		if (isset($this->globals[$name])) return $name;
		$this->ownership();
		$type = $this->indirect_result_type($slot);
		if ($boxed) {
			$this->private_boxed_tables();
			$bytes = type_registry::BOXED_STORAGE[$family]['size'];
			$clear = 'store %boxed.value zeroinitializer, ptr %src';
			$drop = 'call void @boxed.reset(ptr %payload)';
			$copy = "call void @boxed.copy(ptr %payload, ptr %src)\n  br label %commit";
		} else {
			$key = $this->text_key();
			$ops = $this->buffer_ops($key);
			$copy_owner = $this->owner_copy($key, $ops);
			$bytes = compact_buffer::bytes($key);
			$clear = "call void $ops.init(ptr %src)";
			$drop = "call void $ops.drop(ptr %payload)";
			$copy = <<<IR
call void $ops.init(ptr %payload)
  %ok = call i1 $copy_owner(ptr %payload, ptr %src)
  br i1 %ok, label %commit, label %rollback
rollback:
  $drop
  ret i1 false
IR;
		}
		// 3 is local inactive state. Only 0 and a nonzero owner tagged 2 may be delivered.
		$this->globals[$name] = <<<IR
define internal void $name.drop(ptr %slot) {
  %state = load i64, ptr %slot
  store i64 3, ptr %slot
  %live = icmp eq i64 %state, 0
  br i1 %live, label %success, label %error
success:
  %payload = getelementptr $type, ptr %slot, i32 0, i32 1
  $drop
  ret void
error:
  %raw = and i64 %state, -4
  %owner = inttoptr i64 %raw to ptr
  call void @release(ptr %owner)
  ret void
}
define internal i64 $name.deliver(ptr %out, ptr %src) {
  %state = load i64, ptr %src
  %live = icmp eq i64 %state, 0
  br i1 %live, label %success, label %done
success:
  %payload = getelementptr $type, ptr %src, i32 0, i32 1
  call void @llvm.memcpy.p0.p0.i64(ptr %out, ptr %payload, i64 $bytes, i1 false)
  br label %done
done:
  store i64 3, ptr %src
  ret i64 %state
}
define internal void $name.move(ptr %dst, ptr %src) {
  %same = icmp eq ptr %dst, %src
  br i1 %same, label %done, label %transfer
transfer:
  call void $name.drop(ptr %dst)
  %out = getelementptr $type, ptr %dst, i32 0, i32 1
  %state = call i64 $name.deliver(ptr %out, ptr %src)
  store i64 %state, ptr %dst
  br label %done
done:
  ret void
}
define internal i1 $name.wrap(ptr %dst, ptr %src, i1 %move) {
  %tmp = alloca $type, align 8
  %payload = getelementptr $type, ptr %tmp, i32 0, i32 1
  br i1 %move, label %transfer, label %copy
transfer:
  call void @llvm.memcpy.p0.p0.i64(ptr %payload, ptr %src, i64 $bytes, i1 false)
  $clear
  br label %commit
copy:
  $copy
commit:
  store i64 0, ptr %tmp
  call void $name.move(ptr %dst, ptr %tmp)
  ret i1 true
}
define internal i1 $name.assign(ptr %dst, ptr %src) {
  %state = load i64, ptr %src
  %live = icmp eq i64 %state, 0
  br i1 %live, label %success, label %error
success:
  %payload = getelementptr $type, ptr %src, i32 0, i32 1
  %ok = call i1 $name.wrap(ptr %dst, ptr %payload, i1 false)
  ret i1 %ok
error:
  %raw = and i64 %state, -4
  %owner = inttoptr i64 %raw to ptr
  call void @retain(ptr %owner)
  call void $name.drop(ptr %dst)
  store i64 %state, ptr %dst
  ret i1 true
}

IR;
		return $name;
	}

	/** Dispatch the prepared indirect result transfers to their matching storage operations. */
	private function indirect_result_instruction(scalar_instruction $step, string $id): ?string
	{
		$args = $step->arguments;
		$slot = $args[match ($step->op) {
			scalar_opcode::result_copy_payload, scalar_opcode::result_error => 1,
			default => 0,
		}] ?? null;
		if (!$slot instanceof scalar_place || !isset(lowered_layout::INDIRECT_PAYLOADS[$slot->type])) return null;
		if ($step->op === scalar_opcode::error_init) return "  store i64 3, ptr %$slot->name\n";
		$ops = $this->indirect_result_ops($slot->type);
		$type = $this->indirect_result_type($slot->type);
		$a = self::operand($args[0]);
		$b = self::operand($args[1] ?? 0);
		$flag = ($args[2] ?? 0) === 1;
		$tmp = '%' . substr($ops, 1) . '.' . $this->next++;
		switch ($step->op) {
			case scalar_opcode::result_present:
				return "  $id.state = load i64, ptr $a\n  $id.live = icmp eq i64 $id.state, 0\n  $id = zext i1 $id.live to i64\n";
			case scalar_opcode::result_success:
				$move = $flag ? 'true' : 'false';
				return "  $tmp.ok = call i1 $ops.wrap(ptr $a, ptr $b, i1 $move)\n" . $this->guard("$tmp.ok", 'allocation_failed');
			case scalar_opcode::result_failure:
				return "  $tmp.owner = load ptr, ptr $b\n  $tmp.live = icmp ne ptr $tmp.owner, null\n"
					. $this->guard("$tmp.live", 'result_requires_real_error')
					. "  call void @retain(ptr $tmp.owner)\n  call void $ops.drop(ptr $a)\n"
					. self::pack_owner("$tmp.state", "$tmp.owner", false) . "  store i64 $tmp.state, ptr $a\n";
			case scalar_opcode::result_error:
				$text = "  $tmp.state = load i64, ptr $b\n";
				if ($flag) {
					$text .= "  $tmp.live = icmp ne i64 $tmp.state, 0\n" . $this->guard("$tmp.live", 'result_no_error');
				}
				return $text . self::indirect_result_error("$tmp.state", "$tmp.owner")
					. $this->replace_root_error($a, "$tmp.owner", "$tmp.old", true);
			case scalar_opcode::error_assign:
				return "  $tmp.ok = call i1 $ops.assign(ptr $a, ptr $b)\n" . $this->guard("$tmp.ok", 'allocation_failed');
			case scalar_opcode::collection_move_replace:
				return "  call void $ops.move(ptr $a, ptr $b)\n";
			case scalar_opcode::result_payload:
				return (($args[1] ?? 0) === 1 ? '' : $this->check_indirect_result($a, $tmp))
					. "  $id = getelementptr $type, ptr $a, i32 0, i32 1\n";
			case scalar_opcode::result_copy_payload:
				if (lowered_layout::INDIRECT_PAYLOADS[$slot->type] !== 'string') {
					return $this->check_indirect_result($b, $tmp)
						. "  $tmp.payload = getelementptr $type, ptr $b, i32 0, i32 1\n"
						. "  call void @boxed.assign(ptr $a, ptr $tmp.payload)\n";
				}
				$key = $this->text_key();
				$copy = $this->owner_copy($key, $this->buffer_ops($key));
				return $this->check_indirect_result($b, $tmp)
					. "  $tmp.payload = getelementptr $type, ptr $b, i32 0, i32 1\n"
					. "  $tmp.copied = call i1 $copy(ptr $a, ptr $tmp.payload)\n"
					. $this->guard("$tmp.copied", 'allocation_failed');
			default:
				return null;
		}
	}

	/** Checked payload access reports the missing value and leaves error observation to the carrier. */
	private function check_indirect_result(string $slot, string $id): string
	{
		return "  $id.state = load i64, ptr $slot\n  $id.live = icmp eq i64 $id.state, 0\n"
			. $this->guard("$id.live", 'carrier_no_value');
	}

	private static function indirect_result_error(string $state, string $owner): string
	{
		return "  $owner.raw = and i64 $state, -4\n  $owner = inttoptr i64 $owner.raw to ptr\n";
	}
}
