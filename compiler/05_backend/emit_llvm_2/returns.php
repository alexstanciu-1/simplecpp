<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Physical result of one authored signature. Native entry and foreign services keep their own ABI. */
final class Llvm2_Return
{
	/** PROPERTIES */
	/** @var list<string> */
	private array $states = [];
	/** @var list<string> */
	private array $payloads = [];

	/** CONSTRUCTOR */
	private function __construct(public private(set) ?string $payload, public private(set) bool $indirect = false, private bool $alternatives = false)
	{
	}

	/** METHODS */
	public function type(): string
	{
		return $this->payload === null ? 'i64' : "{ $this->payload, i64 }";
	}

	public function state(string $id): string
	{
		return $this->payload === null ? $id : "$id.state";
	}

	public function check(string $id): string
	{
		$state = $this->state($id);
		return ($this->payload === null ? '' : "  $state = extractvalue {$this->type()} $id, 1\n")
			. $this->failure_test("$id.failed", $state);
	}

	public function read(string $id, string $result): string
	{
		return $this->payload === null || $result === '' ? ''
			: "  %$result = extractvalue {$this->type()} $id, 0\n";
	}

	/** Merge single words first. Keep aggregate construction out of the individual exit blocks. */
	public function send(string $state, ?string $value = null): string
	{
		$label = 'send.' . count($this->states);
		$this->states[] = "[ $state, %$label ]";
		$value ??= 'zeroinitializer';
		$this->payloads[] = "[ $value, %$label ]";
		return "  br label %$label\n$label:\n  br label %deliver\n";
	}

	/** Pack the return only after all control flow joins. */
	public function finish(): string
	{
		if (!$this->states) return '';
		$text = "deliver:\n  %status = phi i64 " . implode(', ', $this->states) . "\n";
		if ($this->payload === null) return $text . "  ret i64 %status\n";
		$type = $this->type();
		return $text . "  %payload = phi $this->payload " . implode(', ', $this->payloads) . "\n"
			. "  %partial = insertvalue $type poison, $this->payload %payload, 0\n"
			. "  %complete = insertvalue $type %partial, i64 %status, 1\n  ret $type %complete\n";
	}

	/** Ordinary R2-2 signatures have only zero on success. A compact carrier can also return even alternatives. */
	public function failure_test(string $id, string $state): string
	{
		return $this->alternatives ? "  $id = trunc i64 $state to i1\n" : "  $id = icmp ne i64 $state, 0\n";
	}

	/** STATIC METHODS */
	/** Reserved for the physical carrier probe until authored result bindings are qualified. */
	public static function compact_word(): self
	{
		return new self('i64', alternatives: true);
	}

	public static function layout(scalar_signature $s): self
	{
		if ($s->return_origin !== null) return new self('ptr');
		if ($s->owner_result() || $s->record_result) return new self(null, true);
		return new self($s->void ? null : 'i64');
	}
}

/** Target-owned failure representation. The ordinary cleanup planner selects the actions. */
trait Llvm2_Failures
{
	private Llvm2_Return $delivery;
	private bool $entry;
	/** @var array<string,scalar_place> */
	private array $pending = [];
	/** @var list<string> */
	private array $unhandled = [];

	private static function diagnostic(string $message): string
	{
		$code = Llvm2_Target::facts()['diagnostics'][$message] ?? throw new \LogicException($message);
		return (string)(($code << 2) | 3);
	}

	private function guard(string $valid, string $message): string
	{
		$id = 'check.' . $this->next++;
		return "  br i1 $valid, label %$id.ok, label %$id.fail\n$id.fail:\n"
			. $this->propagate(self::diagnostic($message)) . "$id.ok:\n";
	}

	/** Run planned actions before entering a local handler or forwarding the state. */
	private function propagate(string $state): string
	{
		$cleanup = $this->drops($this->edge?->step instanceof lowered_exit);
		if ($handler = $this->edge?->unwind) {
			$slot = $this->pending[$handler->name];
			return $cleanup . "  store i64 $state, ptr %$slot->name\n  br label %$handler->name\n";
		}
		if (!$this->entry) return $cleanup . $this->delivery->send($state);
		$label = 'unhandled.' . count($this->unhandled);
		$this->unhandled[] = "[ $state, %$label ]";
		return $cleanup . "  br label %$label\n$label:\n  br label %report\n";
	}

	/** Consume a present aligned owner. Its source slot is no longer live. */
	public static function pack_owner(string $id, string $owner, bool $propagate): string
	{
		$tag = $propagate ? 1 : 2;
		return "  $id.raw = ptrtoint ptr $owner to i64\n  $id = or i64 $id.raw, $tag\n";
	}

	/** Consume an ordinary failed result without acquiring a second strong reference. */
	public static function throw_result(string $id, string $state): string
	{
		return "  $id = xor i64 $state, 3\n";
	}

	/** Pending diagnostics and normal alternatives own no reference. */
	private function discard(string $state): string
	{
		$this->ownership();
		return "  $state.tag = and i64 $state, 3\n  $state.bias = sub i64 $state.tag, 1\n"
			. "  $state.owned = icmp ult i64 $state.bias, 2\n  $state.bits = and i64 $state, -4\n"
			. "  $state.address = inttoptr i64 $state.bits to ptr\n"
			. "  $state.ref = select i1 $state.owned, ptr $state.address, ptr null\n"
			. "  call void @release(ptr $state.ref)\n";
	}

	/** The native entry alone reports an unhandled failure after cleanup. */
	private function reporter(): string
	{
		if (!$this->unhandled) return '';
		$write = $this->external('write');
		$text = "report:\n  %failure = phi i64 " . implode(', ', $this->unhandled)
			. "\n  switch i64 %failure, label %unknown [\n";
		$blocks = '';
		foreach (Llvm2_Target::facts()['diagnostics'] + ['Unhandled exception' => 0] as $message => $code) {
			$label = $code ? "diagnostic.$code" : 'unknown';
			$n = strlen($message) + 1;
			$this->globals[$label] = "@$label = private constant [$n x i8] c\"$message\\0A\"\n";
			if ($code) $text .= '    i64 ' . self::diagnostic($message) . ", label %$label\n";
			$blocks .= "$label:\n" . ($code ? '' : $this->discard('%failure')) . "  call $write(i32 2, ptr @$label, i64 $n)\n  ret i32 1\n";
		}
		return $text . "  ]\n" . $blocks;
	}
}
