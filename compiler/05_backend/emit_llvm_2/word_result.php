<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Owned local state for a compact synchronous word result.
 * Stage 3 M11 use shared result publication for compact word payloads.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::RETURNS)]
#[Responsibilities(Responsibility::ABI, Responsibility::LLVM_INSTRUCTIONS)]
#[MigrationPending('M11')]
trait Llvm2_Word_Result
{
	private function word_result_reset(string $slot): string
	{
		// 3 is local inactive state. It is never a completed ordinary return.
		return "  store {i64, i64} {i64 0, i64 3}, ptr $slot\n";
	}

	private function word_result_state(string $slot, string $state): string
	{
		return "  $state.addr = getelementptr {i64, i64}, ptr $slot, i32 0, i32 1\n  $state = load i64, ptr $state.addr\n";
	}

	private static function word_result_owner(string $state, string $owner): string
	{
		return "  $owner.raw = and i64 $state, -4\n  $owner = inttoptr i64 $owner.raw to ptr\n";
	}

	private function drop_word_result(string $slot, string $id): string
	{
		$this->ownership();
		return $this->word_result_state($slot, "$id.state") . $this->word_result_reset($slot)
			. self::word_result_owner("$id.state", "$id.owner") . "  call void @release(ptr $id.owner)\n";
	}

	/** Dispatch prepared word result operations through the tagged storage layout. */
	private function word_result_instruction(scalar_instruction $step, string $id): ?string
	{
		$args = $step->arguments;
		$source = $args[match ($step->op) {
			scalar_opcode::result_copy_payload, scalar_opcode::result_error => 1,
			default => 0,
		}] ?? null;
		if (!$source instanceof scalar_place || ($kind = lowered_word_result::tryFrom($source->type)) === null) return null;
		$this->requirements->need($kind->service());
		$this->ownership();
		$a = self::operand($args[0]);
		$b = self::operand($args[1] ?? 0);
		$tmp = '%word.result.' . $this->next++;
		switch ($step->op) {
			case scalar_opcode::error_init:
				return $this->word_result_reset($a);
			case scalar_opcode::result_present:
				return $this->word_result_state($a, "$id.state")
					. "  $id.live = icmp eq i64 $id.state, 0\n  $id = zext i1 $id.live to i64\n";
			case scalar_opcode::result_success:
				return $this->drop_word_result($a, "$tmp.old")
					. "  $tmp.value = insertvalue {i64, i64} zeroinitializer, i64 $b, 0\n  store {i64, i64} $tmp.value, ptr $a\n";
			case scalar_opcode::result_failure:
				return "  $tmp.owner = load ptr, ptr $b\n  $tmp.live = icmp ne ptr $tmp.owner, null\n"
					. $this->guard("$tmp.live", 'result_requires_real_error')
					. "  call void @retain(ptr $tmp.owner)\n" . $this->drop_word_result($a, "$tmp.old")
					. self::pack_owner("$tmp.state", "$tmp.owner", false)
					. "  $tmp.value = insertvalue {i64, i64} zeroinitializer, i64 $tmp.state, 1\n  store {i64, i64} $tmp.value, ptr $a\n";
			case scalar_opcode::result_error:
				$text = $this->word_result_state($b, "$tmp.state");
				if (($args[2] ?? 0) === 1) {
					$text .= "  $tmp.tag = and i64 $tmp.state, 3\n  $tmp.live = icmp eq i64 $tmp.tag, 2\n"
						. $this->guard("$tmp.live", 'result_no_error');
				}
				return $text . self::word_result_owner("$tmp.state", "$tmp.owner")
					. $this->replace_root_error($a, "$tmp.owner", "$tmp.old", true);
			case scalar_opcode::error_assign:
			case scalar_opcode::collection_move_replace:
				$text = "  $tmp.value = load {i64, i64}, ptr $b\n";
				if ($step->op === scalar_opcode::error_assign) {
					$text .= "  $tmp.state = extractvalue {i64, i64} $tmp.value, 1\n"
						. self::word_result_owner("$tmp.state", "$tmp.owner") . "  call void @retain(ptr $tmp.owner)\n";
				} else $text .= $this->word_result_reset($b);
				return $text . $this->drop_word_result($a, "$tmp.old") . "  store {i64, i64} $tmp.value, ptr $a\n";
			case scalar_opcode::result_payload:
				return (($args[1] ?? 0) === 1 ? '' : $this->check_word_result($a, $tmp))
					. "  $id = load i64, ptr $a\n";
			case scalar_opcode::result_copy_payload:
				return $this->check_word_result($b, $tmp)
					. "  $tmp.value = load i64, ptr $b\n  store i64 $tmp.value, ptr $a\n";
			default:
				return null;
		}
	}

	/** Failed reads report a missing value without throwing the stored language error. */
	private function check_word_result(string $slot, string $id): string
	{
		return $this->word_result_state($slot, "$id.state")
			. "  $id.live = icmp eq i64 $id.state, 0\n"
			. $this->guard("$id.live", 'carrier_no_value');
	}
}
