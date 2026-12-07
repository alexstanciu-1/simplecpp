<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Render the ordered actions supplied by lowering on a normal or exceptional edge. */
trait Llvm_Cleanup
{
	public bool $has_landing_pad = false;

	/** @param lowered_cleanup_local[] $actions */
	public function drops(array $actions): string
	{
		$text = '';
		foreach ($actions as $local) $text .= "  call void @drop_{$local->destructor->record}()\n";
		return $text;
	}

	/** Form a cleanup-only landing pad when a call can unwind across live destructors. @param lowered_cleanup_local[] $actions */
	public function call(string $invocation, string $result, array $actions): string
	{
		$prefix = $result === '' ? '  ' : "  %$result = ";
		$drops = $this->drops($actions);
		if ($drops === '') return $prefix . "call $invocation\n";
		$this->has_landing_pad = true;
		$edge = $this->name('unwind');
		return $prefix . "invoke $invocation to label %$edge.ok unwind label %$edge\n"
			. "$edge:\n  %$edge.ex = landingpad { ptr, i32 } cleanup\n" . $drops . "  resume { ptr, i32 } %$edge.ex\n$edge.ok:\n";
	}
}

/** Unit-local bytes for authored destructor output and source exception construction. */
trait Llvm_Cleanup_Unit
{
	private string $literal_definitions = '';
	private int $next_literal /** uint32 */ = 0;
	private bool $uses_repeat = false;
	private bool $uses_output = false;
	private bool $uses_echo = false;
	private bool $uses_throw = false;
	private bool $uses_personality = false;

	private function literal(string $bytes): string
	{
		$name = '@literal.' . $this->next_literal++;
		$data = preg_replace_callback('/[^a-zA-Z0-9 ._\/-]/s', static fn($m) => sprintf('\\%02X', ord($m[0])), $bytes);
		$this->literal_definitions .= "$name = private unnamed_addr constant [" . (strlen($bytes) + 1) . " x i8] c\"$data\\00\"\n";
		return $name;
	}

	/** Define the nonthrowing cleanup target shared by all exits of this type. */
	public function destructor(lowered_destructor $drop): void
	{
		if (isset($this->defined_drops[$drop->record])) return;
		$this->defined_drops[$drop->record] = true;
		$this->definitions .= "define internal void @drop_$drop->record() nounwind {\n";
		foreach ($drop->outputs as $bytes) {
			$this->uses_echo = true;
			$this->definitions .= '  call void @scpp_cleanup_echo(ptr ' . $this->literal($bytes) . ', i64 ' . strlen($bytes) . ")\n";
		}
		$this->definitions .= "  ret void\n}\n";
	}

	private function cleanup_declarations(): string
	{
		return $this->literal_definitions . ($this->uses_echo ? "declare void @scpp_cleanup_echo(ptr, i64) nounwind\n" : '')
			. ($this->uses_repeat ? "declare void @scpp_output_repeat(ptr, i64, i64)\n" : '')
			. ($this->uses_output ? "declare void @scpp_output_bytes(ptr, i64)\n" : '')
			. ($this->uses_throw ? "declare void @scpp_cleanup_throw(ptr, i64, i64, ptr) noreturn\n" : '')
			. ($this->uses_personality ? "declare i32 @__gxx_personality_v0(...)\n" : '');
	}
}
