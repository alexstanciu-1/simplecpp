<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Physical nullable storage over an owned payload with a reserved state.
 * Stage 3 M06 materialize the selected presence test and payload layout for both paths.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::EXPRESSIONS)]
#[Responsibilities(Responsibility::LLVM_INSTRUCTIONS, Responsibility::LLVM_CONTROL)]
#[MigrationPending('M06')]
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
		$target = Llvm2_Target::facts()['nullable_storage'];
		$expected = $slot === 'ir_bool_text'
			? json_decode(file_get_contents(__DIR__ . '/../../metadata/reserved-text-sentinel.json'), true, flags: JSON_THROW_ON_ERROR)
			: ($target[$slot] ?? null);
		if ($layout !== $expected
			|| ($slot === 'ir_bool_text' && ($layout !== array_diff_key($target['nullable_string'], ['null'=>true]) + ['false'=>255, 'true'=>254]
				|| $layout['true'] <= (128 | $extent)))
			|| $layout['payload'] !== 'string' || $layout['kind'] !== 'reserved_byte'
			|| $header !== sequence_header::wide || $physical['size'] !== $layout['size']
			|| $physical['tag'] !== $layout['offset'] || $layout['alignment'] !== 8
			|| $extent > 127 || ($layout['null'] ?? $layout['false']) <= (128 | $extent)) {
			throw new \RuntimeException("Incompatible runtime_2 nullable storage $slot");
		}
		return $this->buffer_type($key);
	}

	/** The reserved absent state is never passed to a payload operation as a live value. */
	private function nullable_ops(string $slot, bool $projected = false): string
	{
		$name = $projected ? "@nullable.projected.$slot" : "@nullable.$slot";
		if (isset($this->globals[$name])) return $name;
		$record = $this->records[$slot] ?? null;
		if ($projected && $record?->reserved_owner !== 'nullable_vector') throw new \LogicException('Unqualified projected nullable owner');
		if ($record?->nullable_inline_element) return $this->nullable_inline_ops($record, $name);
		$compound = null;
		$after_drop = '';
		$copy_absent = "  call void $name.drop(ptr %dst)\n";
		if (($profile = $record?->reserved_owner) !== null) {
			$layout = type_registry::NULLABLE_STORAGE[$profile];
			$payload = $this->records[$record->fields['payload']];
			$key = $payload->buffer_slot($layout['member']);
			$physical = $this->geometry($payload->name);
			$element_layout = match ($profile) {
				'nullable_vector' => in_array($key, ['i64', 'string', 'u8', 'f64'], true),
				'nullable_hash' => in_array($key, ['i64', 'u8', 'string'], true)
				&& in_array($payload->buffer_slot('values'), ['string', 'i64'], true),
				default => false,
			};
			$qualified = $projected
				? $profile === 'nullable_vector' && $key === null && !$record->nullable_reserved_element
				: $key !== null && compact_buffer::erased_owner($key) && (!$record->nullable_reserved_element || ($layout['shared_value'] && $element_layout));
			if ($layout !== Llvm2_Target::facts()['nullable_storage'][$profile]
				|| $layout['kind'] !== 'reserved_owner' || $layout['offset'] !== 0 || !$qualified
				|| $physical->stride !== $layout['size']
				|| $physical->alignment !== $layout['alignment'] || $layout['counter_bits'] !== 32 || $layout['null'] !== [null, 1, 0]) {
				throw new \RuntimeException("Incompatible runtime_2 nullable storage $slot");
			}
			$type = $projected ? $this->record_type($payload) : $this->buffer_type($key);
			if (count($layout['members']) > 1) {
				$type = $this->record_type($payload);
				$compound = $this->physical_descriptor(new lowered_descriptor(descriptor_role::element, $payload->name));
			}
			$align = $layout['alignment'];
			$size = $layout['size'];
			[, $live, $cap] = $layout['null'];
			$header = $projected ? sequence_header::compact : sequence_header::owner($key);
			$live_at = $header->counter(false);
			$cap_at = $header->counter(true);
			$init = <<<IR
  store ptr null, ptr %slot
  %live.at = getelementptr i8, ptr %slot, i64 $live_at
  %cap.at = getelementptr i8, ptr %slot, i64 $cap_at
  store i32 $live, ptr %live.at
  store i32 $cap, ptr %cap.at
IR;
			$init .= "\n";
			if ($compound !== null) $init = "  store $type zeroinitializer, ptr %slot\n" . $init;
			$null_counts = ($cap << 32) | $live;
			$present = <<<IR
  %ptr = load ptr, ptr %slot
  %counts.at = getelementptr i8, ptr %slot, i64 $live_at
  %counts = load i64, ptr %counts.at, align 8
  %active.data = icmp ne ptr %ptr, null
  %active.counts = icmp ne i64 %counts, $null_counts
  %active = or i1 %active.data, %active.counts
  ret i1 %active
IR;
		} else {
			$type = $this->nullable_type($slot);
			$layout = type_registry::NULLABLE_STORAGE[$slot];
			[$offset, $null, $align, $size] = [$layout['offset'], $layout['null'] ?? $layout['false'], $layout['alignment'], $layout['size']];
			$key = $this->text_key();
			$init = <<<IR
  store $type zeroinitializer, ptr %slot
  %tag = getelementptr i8, ptr %slot, i64 $offset
  store i8 $null, ptr %tag
IR;
			$init .= "\n";
			$present = <<<IR
  %tag = getelementptr i8, ptr %slot, i64 $offset
  %state = load i8, ptr %tag
  %live = icmp ne i8 %state, $null
  ret i1 %live
IR;
			if ($slot === 'ir_bool_text') {
				$true = $layout['true'];
				$present = <<<IR
  %tag = getelementptr i8, ptr %slot, i64 $offset
  %state = load i8, ptr %tag
  %not.false = icmp ne i8 %state, $null
  %not.true = icmp ne i8 %state, $true
  %live = and i1 %not.false, %not.true
  ret i1 %live
IR;
				$after_drop = "  call void $name.init(ptr %slot)\n";
				$copy_absent = <<<IR
  %src.tag = getelementptr i8, ptr %src, i64 $offset
  %state = load i8, ptr %src.tag
  call void $name.drop(ptr %dst)
  %dst.tag = getelementptr i8, ptr %dst, i64 $offset
  store i8 %state, ptr %dst.tag

IR;
			}
		}
		$context = '';
		if ($projected) {
			// A pending return needs only initialization, presence and guarded retirement.
			$this->globals['memcpy'] = "declare void @llvm.memcpy.p0.p0.i64(ptr, ptr, i64, i1 immarg)\n";
			$context = ', ptr %descriptor';
			$drop_old = $this->retire(lowered_descriptor::operand('descriptor'), 'old', '%retire.vector');
		} elseif ($compound === null) {
			$ops = $this->buffer_ops($key);
			$copy = $this->owner_copy($key, $ops);
			$reset_source = "  call void $ops.init(ptr %src)\n";
			$stage_copy = "  call void $ops.init(ptr %tmp)\n  %ok = call i1 $copy(ptr %tmp, ptr %src)\n";
			$drop = fn(string $place): string => "  call void $ops.drop(ptr $place)\n";
			$rollback = $drop('%tmp');
		} else {
			$reset_source = "  store $type zeroinitializer, ptr %src\n";
			$stage_copy = "  %ok = call i1 @compound.acquire(ptr $compound, ptr %tmp, ptr %src, i64 1)\n";
			$drop = fn(string $place): string => "  call void @compound.retire(ptr $compound, ptr $place, i64 1)\n";
			// Compound acquisition retires its initialized prefix before returning failure.
			$rollback = '';
		}
		if ($profile !== null) {
			if (!$projected) $drop_old = $drop('%old');
			$retire = <<<IR
  %old = alloca $type, align $align
  call void @llvm.memcpy.p0.p0.i64(ptr %old, ptr %slot, i64 $size, i1 false)
  call void $name.init(ptr %slot)
$drop_old
IR;
		} else {
			$retire = $drop('%slot') . ($after_drop === '' ? "  call void $name.init(ptr %slot)\n" : '');
		}
		$this->globals[$name] = <<<IR
define internal void $name.init(ptr %slot) {
{$init}  ret void
}
define internal i1 $name.present(ptr %slot) {
$present
}
define internal void $name.drop(ptr %slot$context) {
  %live = call i1 $name.present(ptr %slot)
  br i1 %live, label %retire, label %done
retire:
{$retire}  br label %done
done:
{$after_drop}  ret void
}

IR;
		if ($projected) return $name;
		$move = <<<IR
  call void $name.drop(ptr %dst)
  call void $name.deliver(ptr %dst, ptr %src)

IR;
		$commit = $take = '';
		if ($profile !== null) {
			$take_body = <<<IR
  call void $name.drop(ptr %dst)
  call void @llvm.memcpy.p0.p0.i64(ptr %dst, ptr %src, i64 $size, i1 false)
$reset_source
IR;
			if ($profile === 'nullable_hash') {
				// Final strong release can write to the destination after the replacement is visible.
				$commit = <<<IR
define internal void $name.commit(ptr %dst, ptr %src, i1 %wrapped) {
  %same = icmp eq ptr %dst, %src
  br i1 %same, label %done, label %transfer
transfer:
  %old = alloca $type, align $align
  call void @llvm.memcpy.p0.p0.i64(ptr %old, ptr %dst, i64 $size, i1 false)
  call void @llvm.memcpy.p0.p0.i64(ptr %dst, ptr %src, i64 $size, i1 false)
  br i1 %wrapped, label %absent, label %empty
absent:
  call void $name.init(ptr %src)
  br label %retire
empty:
{$reset_source}  br label %retire
retire:
  call void $name.drop(ptr %old)
  br label %done
done:
  ret void
}

IR;
				$move = "  call void $name.commit(ptr %dst, ptr %src, i1 true)\n";
				$take_body = "  call void $name.commit(ptr %dst, ptr %src, i1 false)\n";
			}
			$take = <<<IR
define internal void $name.take(ptr %dst, ptr %src) {
{$take_body}  ret void
}
IR;
			$take .= "\n";
		}
		$this->globals[$name] .= <<<IR
define internal void $name.deliver(ptr %dst, ptr %src) {
  call void @llvm.memcpy.p0.p0.i64(ptr %dst, ptr %src, i64 $size, i1 false)
  call void $name.init(ptr %src)
  ret void
}
define internal void $name.move(ptr %dst, ptr %src) {
  %same = icmp eq ptr %dst, %src
  br i1 %same, label %done, label %transfer
transfer:
{$move}  br label %done
done:
  ret void
}
{$commit}{$take}define internal i1 $name.wrap(ptr %dst, ptr %src) {
  %same = icmp eq ptr %dst, %src
  br i1 %same, label %done, label %stage
stage:
  %tmp = alloca $type, align $align
{$stage_copy}  br i1 %ok, label %commit, label %rollback
rollback:
{$rollback}  ret i1 false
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
{$copy_absent}  ret i1 true
}

IR;
		return $name;
	}

	/** Only acquire or retire payload fields after checking their existing presence word. */
	private function nullable_inline_ops(lowered_layout $record, string $name): string
	{
		$payload = $record->fields['payload'] ?? null;
		if ($payload === null || $record->fields !== ['present' => 'i64', 'payload' => $payload]
			|| $record->indices !== ['present' => 0, 'payload' => 1]) {
			throw new \LogicException('Unqualified inline nullable descriptor');
		}
		$type = $this->record_type($record);
		$descriptor = $this->physical_descriptor(new lowered_descriptor(descriptor_role::element, $payload));
		$retire = $this->bound_call($descriptor, physical_operation::retire);
		$authored = $this->element_binding($record->name)->private_discard;
		$release = $authored ? "$name.release" : "$name.drop";
		$policy = $authored ? ', i1 %published' : '';
		$drop = !$authored ? '' : <<<IR
define internal void $name.drop(ptr %slot) {
  call void $release(ptr %slot, i1 true)
  ret void
}
define internal void $name.discard(ptr %slot) {
  call void $release(ptr %slot, i1 false)
  ret void
}

IR;
		$dispose = !$authored ? '' : <<<IR
  br i1 %published, label %authored, label %discard
discard:
  call void @compound.discard(ptr $descriptor, ptr %payload, i64 1)
  br label %done
authored:

IR;
		$this->globals[$name] = <<<IR
define internal void $name.init(ptr %slot) {
  store i64 0, ptr %slot
  ret void
}
{$drop}define internal void $release(ptr %slot$policy) {
  %state = load i64, ptr %slot
  %present = icmp ne i64 %state, 0
  br i1 %present, label %retire, label %done
retire:
  store i64 0, ptr %slot
  %payload = getelementptr $type, ptr %slot, i32 0, i32 1
{$dispose}  call void {$retire}ptr %payload, i64 1)
  br label %done
done:
  ret void
}
define internal i1 $name.assign(ptr %dst, ptr %src) {
  %source.state = load i64, ptr %src
  %source.live = icmp ne i64 %source.state, 0
  br i1 %source.live, label %select, label %clear
clear:
  call void $name.drop(ptr %dst)
  ret i1 true
select:
  %from = getelementptr $type, ptr %src, i32 0, i32 1
  %to = getelementptr $type, ptr %dst, i32 0, i32 1
  %target.state = load i64, ptr %dst
  %target.live = icmp ne i64 %target.state, 0
  br i1 %target.live, label %replace, label %acquire
replace:
  %replaced = call i1 @compound.replace_value(ptr $descriptor, ptr %to, ptr %from, i1 false)
  ret i1 %replaced
acquire:
  %acquired = call i1 @compound.acquire(ptr $descriptor, ptr %to, ptr %from, i64 1)
  br i1 %acquired, label %publish, label %fail
publish:
  store i64 1, ptr %dst
  ret i1 true
fail:
  ret i1 false
}

IR;
		return $name;
	}

	/** Write the nullable text member through the selected presence and ownership operation. */
	private function nullable_write(lowered_nullable_string_write $step, string $id): string
	{
		$ops = $this->nullable_ops($step->destination->type);
		$dst = self::operand($step->destination);
		if ($step->source === null) return "  call void $ops.drop(ptr $dst)\n";
		$src = self::operand($step->source);
		return "  $id.ok = call i1 $ops.{$step->op->name}(ptr $dst, ptr $src)\n"
			. $this->guard("$id.ok", 'allocation_failed');
	}

	/** Route prepared nullable operations to their matching physical helper. */
	private function nullable_instruction(scalar_instruction $step, string $id): ?string
	{
		$index = $step->op === scalar_opcode::result_copy_payload ? 1 : 0;
		$slot = $step->arguments[$index] ?? null;
		if (!$slot instanceof scalar_place || (!isset(type_registry::NULLABLE_STORAGE[$slot->type])
			&& ($this->records[$slot->type]->reserved_owner ?? null) === null)) return null;
		$a = self::operand($step->arguments[0]);
		$b = self::operand($step->arguments[1] ?? 0);
		switch ($step->op) {
			case scalar_opcode::result_alternate:
				$layout = type_registry::NULLABLE_STORAGE[$slot->type];
				$this->nullable_ops($slot->type);
				return "  $id.tag = getelementptr i8, ptr $a, i64 {$layout['offset']}\n"
					. "  $id.state = load i8, ptr $id.tag\n  $id.true = icmp eq i8 $id.state, {$layout['true']}\n"
					. "  $id = zext i1 $id.true to i64\n";
			case scalar_opcode::result_set_alternate:
				$layout = type_registry::NULLABLE_STORAGE[$slot->type];
				$ops = $this->nullable_ops($slot->type);
				$state = $step->arguments[1] === 1 ? $layout['true'] : $layout['false'];
				return "  call void $ops.drop(ptr $a)\n  $id.tag = getelementptr i8, ptr $a, i64 {$layout['offset']}\n"
					. "  store i8 $state, ptr $id.tag\n";
			case scalar_opcode::error_init:
				$ops = $this->nullable_ops($slot->type, isset($this->records[$slot->type]->reserved_owner, $this->function->forwarded_storage[$slot->name]));
				return "  call void $ops.init(ptr $a)\n";
			case scalar_opcode::result_present:
				$ops = $this->nullable_ops($slot->type, isset($this->records[$slot->type]->reserved_owner, $this->function->forwarded_storage[$slot->name]));
				return "  $id.live = call i1 $ops.present(ptr $a)\n  $id = zext i1 $id.live to i64\n";
			case scalar_opcode::result_copy_payload:
				if (!in_array($slot->type, ['nullable_string', 'ir_bool_text'], true)) return null;
				$ops = $this->nullable_ops($slot->type);
				$tmp = '%text.extract.' . $this->next++;
				$payload = new scalar_place($slot->name, 'string');
				return "  $tmp.live = call i1 $ops.present(ptr $b)\n"
					. $this->guard("$tmp.live", 'carrier_no_value') . $this->transfer($payload, $a, false, $tmp);
			case scalar_opcode::error_assign:
				if (!in_array($slot->type, ['nullable_string', 'ir_bool_text'], true) && ($this->records[$slot->type]->reserved_owner ?? null) === null) return null;
				$id = '%nullable.copy.' . $this->next++;
				$ops = $this->nullable_ops($slot->type);
				return "  $id.ok = call i1 $ops.assign(ptr $a, ptr $b)\n" . $this->guard("$id.ok", 'allocation_failed');
			case scalar_opcode::nullable_take:
				$ops = $this->nullable_ops($slot->type);
				if (!in_array($slot->type, ['nullable_string', 'ir_bool_text'], true)) return "  call void $ops.take(ptr $a, ptr $b)\n";
				// The disjoint source is an acquired ordinary text value and keeps its ordinary cleanup.
				$text = $this->text_ops();
				$bytes = type_registry::NULLABLE_STORAGE[$slot->type]['size'];
				return "  call void $ops.drop(ptr $a)\n"
					. "  call void @llvm.memcpy.p0.p0.i64(ptr $a, ptr $b, i64 $bytes, i1 false)\n"
					. "  call void $text.init(ptr $b)\n";
			case scalar_opcode::collection_move_replace:
				return '  call void ' . $this->nullable_ops($slot->type) . ".move(ptr $a, ptr $b)\n";
			default:
				return null;
		}
	}
}
