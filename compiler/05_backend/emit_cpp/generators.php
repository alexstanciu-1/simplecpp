<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Stack frame with an explicit continuation and an initialized prefix of locals. */
trait Cpp_Generators
{
	private bool $uses_cursors = false;

	private function cursor_contract(lowered_cursor_contract $contract): void
	{
		$this->uses_cursors = $this->uses_owners = true;
		$this->declarations['cursor_close_' . $contract->name] = "void cursor_close_{$contract->name}(cursor_frame&) noexcept;\n";
	}

	/** Emit the producer resume dispatch and its idempotent close operation. */
	public function generator(lowered_generator $generator): void
	{
		$this->cursor_contract($generator->contract);
		$name = $generator->contract->name;
		$text = "void cursor_close_$name(cursor_frame& frame) noexcept {\n    frame.resume = -1;\n";
		foreach (array_reverse($generator->locals, true) as $index => $drop) {
			$this->destructor($drop);
			$text .= "    if (frame.live > $index) {$drop->record}::drop();\n";
		}
		$text .= "    frame.live = 0;\n    scpp_ir::drop_shared(scpp_ir::take(frame.capture));\n}\n";
		$text .= "int64_t fn_Q_cursor_next_$name(cursor_frame& frame, int64_t& value) {\n    try {\n        switch (frame.resume) {\n";
		foreach ($generator->states as $i => $state) {
			$text .= "        case $i:\n";
			foreach ($state as $step) {
				if ($step instanceof lowered_output) {
					$this->uses_output = true;
					$text .= '            scpp::echo_bytes(' . self::literal($step->bytes) . ', ' . strlen($step->bytes) . ");\n";
				} elseif ($step instanceof lowered_destructor) $text .= "            ++frame.live;\n";
				else $text .= "            value = $step;\n            frame.resume = " . ($i + 1) . ";\n            return 1;\n";
			}
		}
		$this->definitions .= $text . "            cursor_close_$name(frame);\n        }\n        return 0;\n    } catch (...) { cursor_close_$name(frame); throw; }\n}\n";
	}
}
