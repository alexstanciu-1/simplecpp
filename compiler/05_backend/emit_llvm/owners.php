<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Select control-block operations for ownership writes and release on lexical or unwind edges. */
trait Llvm_Owners
{
	private bool $uses_owners = false;

	/** @param lowered_cleanup_local[] $actions Previously live slots survive failed allocation. */
	private function owner_write(lowered_owner_write $op, Llvm_Control $flow, array $actions): string
	{
		$this->uses_owners = true;
		$text = '';
		$value = 'null';
		if ($op->op !== owner_opcode::empty) {
			$arg = '@drop_' . ($op->drop?->record ?? '');
			if ($op->op === owner_opcode::take) $arg = self::operand($op->source);
			elseif ($op->source !== null) {
				$arg = '%' . $flow->name('owner');
				$text .= "  $arg = load ptr, ptr " . self::operand($op->source) . "\n";
			}
			$fn = match ($op->op) {
				owner_opcode::retain => 'retain_' . $op->slot->type,
				owner_opcode::observe => 'retain_weak',
				default => $op->op->value,
			};
			if (($layout = $op->default_layout) !== null) {
				$fn = 'construct_record';
				$arg = "null, i64 ptrtoint (ptr getelementptr (%$layout->name, ptr null, i32 1) to i64), ptr @init_$layout->name, ptr @destroy_fields_$layout->name";
			} elseif (($initial = $op->initial_value) !== null) {
				$fn = 'value';
				$arg = "%$initial->name, i64 ptrtoint (ptr getelementptr (%$initial->type, ptr null, i32 1) to i64)";
				if (isset($this->owned_layouts[$initial->type])) {
					$fn = 'record';
					$arg .= ", ptr @destroy_$initial->type";
				}
			}
			$result = $flow->name('acquired');
			$text .= $flow->call("ptr @scpp_owner_$fn(ptr $arg)", $result, $actions);
			$value = '%' . $result;
			if ($op->allocated_type !== null) $text .= "  call void @scpp_owner_identify(ptr $value, ptr @members_$op->allocated_type, ptr " . (isset($this->implementations[$op->allocated_type]) ? "@methods_$op->allocated_type" : 'null') . ")\n";
		}
		$name = self::operand($op->slot);
		return $text . ($op->initialize ? "  store ptr $value, ptr $name\n"
			: "  call void @scpp_owner_replace_{$op->slot->type}(ptr $name, ptr $value)\n");
	}

	/** Native control-block entry points shared by units with handle operations. */
	private function owner_declarations(): string
	{
		if (!$this->uses_owners) return '';
		$text = "declare void @scpp_owner_identify(ptr, ptr, ptr) nounwind\ndeclare i64 @scpp_owner_is_type(ptr, ptr) nounwind\ndeclare void @scpp_owner_check_type(ptr, ptr)\ndeclare ptr @scpp_owner_value(ptr, i64)\ndeclare ptr @scpp_owner_construct_record(ptr, i64, ptr, ptr)\ndeclare ptr @scpp_owner_record(ptr, i64, ptr)\ndeclare ptr @scpp_owner_allocate(ptr)\ndeclare ptr @scpp_owner_lock(ptr) nounwind\n";
		static $fast_paths = null;
		$fast_paths ??= file_get_contents(__DIR__ . '/owner_fast_paths.ll');
		if ($fast_paths === false) throw new \RuntimeException('Cannot read LLVM ownership helpers');
		$text .= $fast_paths . "declare ptr @scpp_owner_retain_weak(ptr) nounwind\ndeclare void @scpp_owner_drop_weak(ptr) nounwind\n"
			. "declare void @scpp_owner_replace_shared(ptr, ptr) nounwind\ndeclare void @scpp_owner_replace_weak(ptr, ptr) nounwind\n";
		return $text . "declare ptr @scpp_owner_take(ptr) nounwind\ndeclare void @scpp_owner_drop_unique(ptr) nounwind\ndeclare void @scpp_owner_replace_unique(ptr, ptr) nounwind\n";
	}
}
