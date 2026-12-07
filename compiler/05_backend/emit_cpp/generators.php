<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Stack frame with an explicit continuation and an initialized prefix of locals. */
trait Cpp_Generators
{
	private bool $uses_cursors = false;
	private bool $uses_vector_cursor = false;

	private function cursor_contract(lowered_cursor_contract $contract): void
	{
		$this->uses_cursors = $this->uses_owners = true;
		if ($contract->vector_capture) $this->uses_vector_cursor = true;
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
			$parent = $generator->parents[$index];
			$text .= "    if (frame.live == " . ($index + 1) . ") { {$drop->record}::drop(); frame.live = $parent; }\n";
		}
		$release = $generator->contract->vector_capture ? 'delete static_cast<scpp_ir::generator_vector*>(frame.capture)' : 'scpp_ir::drop_shared(static_cast<scpp_ir::control*>(frame.capture))';
		$text .= "    $release;\n    frame.capture = nullptr;\n}\n";
		$vector = "static_cast<scpp_ir::generator_vector*>(frame.capture)";
		$text .= "int64_t fn_Q_cursor_next_$name(cursor_frame& frame, int64_t& value) {\n    try {\n        for (;;) switch (frame.resume) {\n";
		$active = 0;
		foreach ($generator->states as $i => $state) {
			$text .= "        case $i:\n";
			foreach ($state as $step) {
				if ($step instanceof lowered_output) {
					$this->uses_output = true;
					$text .= '            scpp::echo_bytes(' . self::literal($step->bytes) . ', ' . strlen($step->bytes) . ");\n";
				} elseif ($step instanceof lowered_destructor) $text .= "            frame.live = " . ++$active . ";\n";
				elseif ($step === generator_vector_step::start) $text .= "            {$vector}->start();\n";
				elseif ($step instanceof generator_advance) $text .= "            frame.resume = {$vector}->advance() ? " . ($i+1) . " : $step->exhausted; continue;\n";
				elseif ($step instanceof generator_backedge) {
					foreach ($step->drops as $drop) $text .= "            {$drop->record}::drop();\n";
					$text .= "            frame.live = $step->live; frame.resume = $step->target; continue;\n";
				} else $text .= "            value = " . ($step === generator_vector_step::yield_current ? "{$vector}->current" : $step) . ";\n            frame.resume = " . ($i + 1) . ";\n            return 1;\n";
			}
		}
		$this->definitions .= $text . "            cursor_close_$name(frame);\n        default: return 0;\n        }\n    } catch (...) { cursor_close_$name(frame); throw; }\n}\n";
	}
}
