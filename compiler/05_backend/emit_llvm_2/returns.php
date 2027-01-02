<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Physical result of one authored signature. Native entry and foreign services keep their own ABI.
 * Stage 3 M11 merge status and payload values at a common exit for ordinary and generic functions.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::RETURNS)]
#[Responsibilities(Responsibility::ABI, Responsibility::LLVM_TYPES, Responsibility::LLVM_CONTROL, Responsibility::LLVM_INSTRUCTIONS)]
#[MigrationPending('M11')]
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
	public function finish(?string $word_terminal = null): string
	{
		if (!$this->states) return '';
		$text = "deliver:\n  %status = phi i64 " . implode(', ', $this->states) . "\n";
		if ($this->payload === null) return $text . "  ret i64 %status\n";
		$type = $this->type();
		$text .= "  %payload = phi $this->payload " . implode(', ', $this->payloads) . "\n";
		if ($word_terminal !== null) {
			if ($this->payload !== 'i64' || $this->alternatives) throw new \LogicException('Expected an ordinary tagged word terminal');
			return $text . $word_terminal;
		}
		return $text . "  %partial = insertvalue $type poison, $this->payload %payload, 0\n"
			. "  %complete = insertvalue $type %partial, i64 %status, 1\n  ret $type %complete\n";
	}

	/** Ordinary R2-2 signatures have only zero on success. A compact carrier can also return even alternatives. */
	public function failure_test(string $id, string $state): string
	{
		return $this->alternatives ? "  $id = trunc i64 $state to i1\n" : "  $id = icmp ne i64 $state, 0\n";
	}

	/** STATIC METHODS */
	/** A scalar result carries the full word and a distinct ordinary failure alternative. */
	public static function compact_word(): self
	{
		return new self('i64', alternatives: true);
	}

	/** Ordinary failure leaves the indirect text payload inactive. */
	public static function text_result(): self
	{
		return new self(null, true, alternatives: true);
	}

	public static function direct(bool $void, string $payload = 'i64'): self
	{
		return new self($void ? null : $payload);
	}

	/** Select physical return storage from the prepared signature and optional direct record layout. */
	public static function layout(scalar_signature $s, ?string $direct_record = null): self
	{
		if ($s->uses_element_result()) return self::direct(true);
		// A lexical entry has no shared plan. Its caller lends an inactive element
		// slot as the first argument and arms cleanup only after a zero status.
		if ($s->output === 'element') return new self(null, true);
		if ($s->return_origin !== null) return new self('ptr');
		if (lowered_word_result::tryFrom($s->output) !== null) return self::compact_word();
		if (isset(lowered_layout::INDIRECT_PAYLOADS[$s->output])) return self::text_result();
		if ($s->root_exception_result || $s->boxed_result()) return new self(null, true);
		if ($s->string_result() || in_array($s->output, ['text_builder', 'string_parts_builder'], true) || isset(type_registry::NULLABLE_STORAGE[$s->output]) || $s->owner_result() || $s->record_result || isset($s->buffers['result'])) return new self(null, true);
		return self::direct($s->void, $direct_record ?? 'i64');
	}
}

/**
 * Target-owned failure representation. The ordinary cleanup planner selects the actions.
 * Stage 3 M11 route ordinary and generic failures through the selected cleanup and handler edges.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::EXCEPTIONS)]
#[Responsibilities(Responsibility::LLVM_CONTROL, Responsibility::LLVM_INSTRUCTIONS, Responsibility::ABI)]
#[MigrationPending('M11')]
trait Llvm2_Failures
{
	private Llvm2_Return $delivery;
	private bool $entry;
	/** @var array<string,scalar_place> */
	private array $pending = [];
	/** @var list<string> */
	private array $unhandled = [];

	private static function diagnostic(string $message, ?int $extension_code = null): string
	{
		$code = $extension_code ?? Llvm2_Target::facts()['diagnostics'][$message]
			?? Llvm2_Target::boxed_json_diagnostics()[$message] ?? throw new \LogicException($message);
		return (string)(($code << 2) | 3);
	}

	/** A distinct link-time identity lets the entry decode errors from other units. */
	private function builtin_identity(): void
	{
		$this->ownership();
		$group = $this->identity_comdat('@builtin.finish');
		$this->globals['builtin.finish'] = "define linkonce_odr hidden void @builtin.finish(ptr %self, i1 %armed)$group { ret void }\n@builtin.descriptor = private constant %owner_descriptor {ptr @builtin.finish,ptr null,ptr null}\n";
	}

	/** Return an owned root exception for checked storage failures. */
	private function builtin_error_helper(): void
	{
		if (isset($this->globals['builtin.error'])) return;
		$this->builtin_identity();
		$allocate = $this->external('allocate');
		$fallback = self::diagnostic('allocation_failed');
		$tag = self::pack_owner('%state', '%owner', true);
		$this->globals['builtin.error'] = <<<IR
define internal i64 @builtin.error(i64 %code) {
  %size = ptrtoint ptr getelementptr ({ %control, i64 }, ptr null, i32 1) to i64
  %owner = call $allocate(i64 %size)
  %failed = icmp eq ptr %owner, null
  br i1 %failed, label %fail, label %publish
fail:
  ret i64 $fallback
publish:
  store %control {i32 1, i32 1, i32 1, ptr @builtin.descriptor}, ptr %owner
  %payload = getelementptr %control, ptr %owner, i32 1
  store i64 %code, ptr %payload
{$tag}  ret i64 %state
}

IR;
	}

	/** Allocate an exception only on a failing edge. A failed acquisition needs no storage. */
	private function checked(string $valid, string $message): string
	{
		$this->builtin_error_helper();
		$id = 'builtin.' . $this->next++;
		$code = Llvm2_Target::facts()['diagnostics'][$message];
		return "  br i1 $valid, label %$id.ok, label %$id.fail\n$id.fail:\n"
			. "  %$id = call i64 @builtin.error(i64 $code)\n" . $this->propagate("%$id") . "$id.ok:\n";
	}

	private function guard(string $valid, string $message, ?int $extension_code = null): string
	{
		$id = 'check.' . $this->next++;
		$state = self::diagnostic($message, $extension_code);
		return "  br i1 $valid, label %$id.ok, label %$id.fail\n$id.fail:\n"
			. $this->propagate($state) . "$id.ok:\n";
	}

	/**
	 * Run planned actions before entering a local handler or forwarding the state.
	 * Stage 3 M11 preserve the selected unwind edge for ordinary and generic calls.
	 */
	#[Action('propagate_failure')]
	#[Consumes(Contract::PHYSICAL_CONTROL)]
	#[Produces(Contract::LLVM_IR)]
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
		$this->builtin_identity();
		$incoming = implode(', ', $this->unhandled);
		$text = <<<IR
report:
  %failure = phi i64 $incoming
  %bits = and i64 %failure, 3
  %owned = icmp eq i64 %bits, 1
  br i1 %owned, label %inspect, label %static
inspect:
  %raw = and i64 %failure, -4
  %owner = inttoptr i64 %raw to ptr
  %finish = call ptr @owner.finish(ptr %owner)
  %builtin = icmp eq ptr %finish, @builtin.finish
  br i1 %builtin, label %decode, label %inspect.root
decode:
  %address = getelementptr %control, ptr %owner, i32 1
  %code = load i64, ptr %address
  br label %dispatch
static:
  %number = lshr i64 %failure, 2
  br label %dispatch
dispatch:
  %diagnostic = phi i64 [%code, %decode], [%number, %static]
  switch i64 %diagnostic, label %unknown [

IR;
		$blocks = '';
		$diagnostics = Llvm2_Target::facts()['diagnostics'] + Llvm2_Target::boxed_json_diagnostics();
		if ($this->requirements->provides(Runtime_Requirements::IO_STREAM)) $diagnostics += Llvm2_Target::io_stream_diagnostics();
		if ($this->requirements->provides(Runtime_Requirements::IO_STDIO)) $diagnostics += Llvm2_Target::io_stdio_output_diagnostic();
		if ($this->requirements->provides(Runtime_Requirements::IO_UNIX)) $diagnostics += Llvm2_Target::io_unix_diagnostics();
		if ($this->requirements->provides(Runtime_Requirements::REGEX_PREG_NUMBERED)) $diagnostics += Llvm2_Target::regex_preg_diagnostics();
		if ($this->requirements->provides(Runtime_Requirements::MYSQLI_CURSOR)) $diagnostics += Llvm2_Target::mysqli_cursor_diagnostics();
		if ($this->requirements->provides(Runtime_Requirements::FCGI_HOST)) {
			foreach (Runtime_Requirements::FCGI_FAILURES as [$message, $code]) {
				if (isset($diagnostics[$message]) || in_array($code, $diagnostics, true)) {
					throw new \LogicException('Conflicting FastCGI diagnostics');
				}
				$diagnostics[$message] = $code;
			}
		}
		if ($this->requirements->provides(Runtime_Requirements::RESULT_DIAGNOSTICS)) {
			$message = Runtime_Requirements::MISSING_RESULT_ERROR_LABEL;
			$code = Runtime_Requirements::MISSING_RESULT_ERROR_LABEL_CODE;
			if (isset($diagnostics[$message]) || in_array($code, $diagnostics, true)) {
				throw new \LogicException('Conflicting Result diagnostic');
			}
			$diagnostics[$message] = $code;
		}
		foreach ($diagnostics + ['Unhandled exception' => 0] as $message => $code) {
			$label = $code ? "diagnostic.$code" : 'unknown';
			// Preserve the installed text provider's status while reporting the preview bounds diagnostic.
			if ($message === 'string_index_out_of_range') $message = 'sequence_index_out_of_range';
			$n = strlen($message) + 1;
			$this->globals[$label] = "@$label = private constant [$n x i8] c\"$message\\0A\"\n";
			if ($code) $text .= '    i64 ' . $code . ", label %$label\n";
			$blocks .= "$label:\n" . "  call $write(i32 2, ptr @$label, i64 $n)\n  br label %reported\n";
		}
		return $text . "  ]\n" . $blocks . $this->report_root_error($write) . "reported:\n" . $this->discard('%failure') . "  ret i32 1\n";
	}
}
