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
			. "  %live = getelementptr %cursor_frame, ptr %frame, i32 0, i32 1\n  %count = load i64, ptr %live\n  store i64 0, ptr %live\n";
		foreach (array_reverse($generator->locals, true) as $i => $drop) {
			$this->destructor($drop);
			$text .= "  %active$i = icmp ugt i64 %count, $i\n  br i1 %active$i, label %drop$i, label %after$i\ndrop$i:\n"
				. "  call void @drop_{$drop->record}()\n  br label %after$i\nafter$i:\n";
		}
		$text .= "  %capture = getelementptr %cursor_frame, ptr %frame, i32 0, i32 2\n  call void @scpp_owner_drop_shared(ptr %capture)\n  store ptr null, ptr %capture\n  ret void\n}\n";
		$text .= "define i64 @fn_Q_cursor_next_$name(ptr %frame, ptr %out) personality ptr @__gxx_personality_v0 {\n"
			. "  %pc = load i64, ptr %frame\n  %live = getelementptr %cursor_frame, ptr %frame, i32 0, i32 1\n  switch i64 %pc, label %done [";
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
				else $text .= "  store i64 $step, ptr %out\n  store i64 " . ($i + 1) . ", ptr %frame\n  ret i64 1\n";
			}
		}
		$this->uses_personality = true;
		$text .= "  call void @cursor_close_$name(ptr %frame)\n  br label %done\n";
		$this->definitions .= $text . "done:\n  ret i64 0\nfailure:\n"
			. "  %exception = landingpad {ptr, i32} cleanup\n  call void @cursor_close_$name(ptr %frame)\n  resume {ptr, i32} %exception\n}\n";
	}
}
