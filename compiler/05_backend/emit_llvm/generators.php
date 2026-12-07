<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Resume and close are ordinary functions; unwind closes the same initialized frame. */
trait Llvm_Generators
{
	private bool $uses_cursors = false;
	/** @var array<string,bool> Referenced close functions, including imported producers. */
	private array $cursor_closes = [];

	private function cursor_declarations(): string
	{
		if (!$this->uses_cursors) return '';
		$text = "%cursor_frame = type { i64, i64, ptr }\n";
		foreach ($this->cursor_closes as $name => $defined) if (!$defined) $text .= "declare void @cursor_close_$name(ptr) nounwind\n";
		return $text;
	}

	/** Emit the producer resume dispatch and its idempotent close operation. */
	public function generator(lowered_generator $generator): void
	{
		$this->uses_cursors = $this->uses_owners = true;
		$name = $generator->contract->name;
		$this->defined['Q_cursor_next_' . $name] = $this->cursor_closes[$name] = true;
		$text = "define void @cursor_close_$name(ptr %frame) nounwind {\n  store i64 -1, ptr %frame\n"
			. "  %live = getelementptr %cursor_frame, ptr %frame, i32 0, i32 1\n";
		foreach (array_reverse($generator->locals, true) as $i => $drop) {
			$this->destructor($drop);
			$parent = $generator->parents[$i];
			$text .= "  %count$i = load i64, ptr %live\n  %active$i = icmp eq i64 %count$i, " . ($i + 1) . "\n  br i1 %active$i, label %drop$i, label %after$i\ndrop$i:\n"
				. "  call void @drop_{$drop->record}()\n  store i64 $parent, ptr %live\n  br label %after$i\nafter$i:\n";
		}
		$release = "  call void @scpp_owner_drop_shared(ptr %capture)\n";
		if ($generator->contract->vector_capture) {
			$this->scalar_helpers['vector_cursor'] = "declare void @scpp_cursor_drop_vector(ptr) nounwind\ndeclare void @scpp_cursor_start_vector(ptr)\ndeclare i1 @scpp_cursor_next_vector(ptr)\ndeclare i64 @scpp_cursor_current_vector(ptr) nounwind\n";
			$release = "  %buffer = load ptr, ptr %capture\n  call void @scpp_cursor_drop_vector(ptr %buffer)\n";
		}
		$text .= "  %capture = getelementptr %cursor_frame, ptr %frame, i32 0, i32 2\n" . $release . "  store ptr null, ptr %capture\n  ret void\n}\n";
		$vector = $generator->contract->vector_capture ? "  %capture = getelementptr %cursor_frame, ptr %frame, i32 0, i32 2\n  %buffer = load ptr, ptr %capture\n" : '';
		$text .= "define i64 @fn_Q_cursor_next_$name(ptr %frame, ptr %out) personality ptr @__gxx_personality_v0 {\n"
			. $vector . "  %pc = load i64, ptr %frame\n  %live = getelementptr %cursor_frame, ptr %frame, i32 0, i32 1\n  switch i64 %pc, label %done [";
		foreach ($generator->states as $i => $_) $text .= " i64 $i, label %state$i";
		$text .= " ]\n";
		$live = $echo = 0;
		foreach ($generator->states as $i => $state) {
			$text .= "state$i:\n";
			foreach ($state as $step) {
				if ($step instanceof lowered_output) {
					$this->uses_output = true;
					++$echo;
					$text .= '  invoke void @scpp_output_bytes(ptr ' . $this->literal($step->bytes) . ', i64 ' . strlen($step->bytes)
						. ") to label %echo$echo unwind label %failure\necho$echo:\n";
				} elseif ($step instanceof lowered_destructor) $text .= '  store i64 ' . ++$live . ", ptr %live\n";
				elseif ($step === generator_vector_step::start) $text .= "  invoke void @scpp_cursor_start_vector(ptr %buffer) to label %state" . ($i + 1) . " unwind label %failure\n";
				elseif ($step instanceof generator_advance) $text .= "  %ready$i = invoke i1 @scpp_cursor_next_vector(ptr %buffer) to label %check$i unwind label %failure\n"
					. "check$i:\n  br i1 %ready$i, label %state" . ($i+1) . ", label %state$step->exhausted\n";
				elseif ($step instanceof generator_backedge) {
					foreach ($step->drops as $drop) $text .= "  call void @drop_{$drop->record}()\n";
					$text .= "  store i64 $step->live, ptr %live\n  br label %state$step->target\n";
				} else {
					$value = $step;
					if ($step === generator_vector_step::yield_current) {
						$value = "%value$i";
						$text .= "  $value = call i64 @scpp_cursor_current_vector(ptr %buffer)\n";
					}
					$text .= "  store i64 $value, ptr %out\n  store i64 " . ($i + 1) . ", ptr %frame\n  ret i64 1\n";
				}
			}
		}
		$this->uses_personality = true;
		$text .= "  call void @cursor_close_$name(ptr %frame)\n  br label %done\n";
		$this->definitions .= $text . "done:\n  ret i64 0\nfailure:\n"
			. "  %exception = landingpad {ptr, i32} cleanup\n  call void @cursor_close_$name(ptr %frame)\n  resume {ptr, i32} %exception\n}\n";
	}
}
