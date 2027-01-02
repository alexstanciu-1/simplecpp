<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Physical text delivery over the verified private byte owner and ordinary authored calls.
 * Stage 3 M15 share text delivery instructions across direct and descriptor operands.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::ABI, Responsibility::LLVM_INSTRUCTIONS)]
#[MigrationPending('M15')]
trait Llvm2_Text
{
	private function text_key(): string
	{
		if ($this->provider) throw new \RuntimeException('Recursive text provider dependency');
		$this->requirements->need('canonical-string');
		return Llvm2_Target::text()['key'];
	}

	private function builder_key(): string
	{
		$this->text_key();
		return Llvm2_Target::text()['builder_key'];
	}

	private function parts_builder_key(): string
	{
		$this->text_key();
		return Llvm2_Target::text()['parts_builder_key'];
	}

	private function parts_builder_layout(): lowered_layout
	{
		return $this->records['string_parts_builder'] ??= new lowered_layout('string_parts_builder',
			['parts'=>'sequence', 'length'=>'i64'], sequence_elements: ['parts'=>new compact_buffer($this->parts_builder_key())],
			managed_value: true, composed_range: true);
	}

	private function parts_builder_type(): string
	{
		return $this->record_type($this->parts_builder_layout());
	}

	private function builder_ops(string $type): string
	{
		return $this->buffer_ops($type === 'text_builder' ? $this->builder_key() : $this->parts_builder_key());
	}

	private function builder_init(string $type, string $to, bool $fresh = true): string
	{
		$ops = $this->builder_ops($type);
		$drop = $fresh ? '' : "  call void $ops.drop(ptr $to)\n";
		if ($type === 'text_builder') return $fresh ? "  call void $ops.init(ptr $to)\n" : $drop;
		return $drop . '  store ' . $this->parts_builder_type() . " zeroinitializer, ptr $to\n";
	}

	/** The public facades use the same slots and lifetime as their authored providers. */
	private function builder_lifetime(lowered_field_lifetime $step, string $id): string
	{
		$ops = $this->builder_ops($step->slot->type);
		$to = self::operand($step->slot);
		$init = $this->builder_init($step->slot->type, $to);
		return match ($step->operation) {
			field_lifetime::start => $init,
			field_lifetime::copy_new, field_lifetime::move_new => $init
				. $this->transfer($step->source, $to, $step->operation === field_lifetime::move_new, $id),
			field_lifetime::copy, field_lifetime::move => $this->transfer($step->source, $to, $step->operation === field_lifetime::move, $id),
			field_lifetime::finish => "  call void $ops.drop(ptr $to)\n",
			default => throw new \LogicException('Unqualified text builder lifetime'),
		};
	}

	/** Resolve the published builder operations after argument evaluation. */
	private function published_builder(lowered_runtime_call $step, string $id): ?string
	{
		if ($this->provider || $step->header !== '') return null;
		$role = $step->declaration[0] ?? null;
		return match ($role) {
			'text_builder_create', 'string_parts_builder_create' => $this->builder_init($step->result->type,
				self::operand($step->result), $step->access === native_access::construct),
			'text_builder_append_string' => $this->text_call('builder_append', [
				self::operand($step->arguments[0]->value), self::operand($step->arguments[1]->value),
			]),
			'text_builder_append_int', 'text_builder_reserve_bytes' => $this->text_call(
				$role === 'text_builder_append_int' ? 'builder_append_int' : 'builder_reserve', [
					self::operand($step->arguments[0]->value), self::operand($step->arguments[1]->value),
				]),
			'text_builder_append_bool' => $this->append_builder_bool($step, $id),
			'text_builder_capacity_bytes', 'text_builder_byte_len' => $this->text_call(
				$role === 'text_builder_capacity_bytes' ? 'builder_capacity' : 'builder_byte_len',
				[self::operand($step->arguments[0]->value)], substr($id, 1) . '.word')
				. "  store i64 $id.word, ptr %{$step->result->name}\n",
			'text_builder_to_string' => $this->fresh_text($step->result, 'builder_snapshot', [self::operand($step->arguments[0]->value)]),
			'text_builder_take_string' => $this->fresh_text($step->result, 'builder_take', [self::operand($step->arguments[0]->value)]),
			'text_builder_clear' => $this->text_call('builder_clear', [self::operand($step->arguments[0]->value)]),
			'string_parts_builder_append_string', 'string_parts_builder_append_int', 'string_parts_builder_reserve' => $this->text_call(
				match ($role) {
					'string_parts_builder_append_string' => 'parts_append',
					'string_parts_builder_append_int' => 'parts_append_int',
					'string_parts_builder_reserve' => 'parts_reserve',
				}, [self::operand($step->arguments[0]->value), self::operand($step->arguments[1]->value)]),
			'string_parts_builder_append_bool' => $this->append_builder_bool($step, $id, 'parts_append'),
			'string_parts_builder_capacity', 'string_parts_builder_count', 'string_parts_builder_byte_len' => $this->text_call(
				'parts_' . substr($role, strlen('string_parts_builder_')), [self::operand($step->arguments[0]->value)], substr($id, 1) . '.word')
				. "  store i64 $id.word, ptr %{$step->result->name}\n",
			'string_parts_builder_to_string' => $this->fresh_text($step->result, 'parts_snapshot', [self::operand($step->arguments[0]->value)]),
			'string_parts_builder_clear' => $this->text_call('parts_clear', [self::operand($step->arguments[0]->value)]),
			default => null,
		};
	}

	/** Borrow the canonical boolean spelling without allocating a text temporary. */
	private function append_builder_bool(lowered_runtime_call $step, string $id, string $role = 'builder_append'): string
	{
		$value = self::operand($step->arguments[1]->value);
		$yes = $this->text_input('true');
		$no = $this->text_input('false');
		return "  $id.truth = icmp ne i64 $value, 0\n  $id.text = select i1 $id.truth, ptr $yes, ptr $no\n"
			. $this->text_call($role, [self::operand($step->arguments[0]->value), "$id.text"]);
	}

	private function text_ops(): string
	{
		return $this->buffer_ops($this->text_key());
	}

	private function global_text_type(string $slot): string
	{
		return $slot === 'nullable_string' ? $this->nullable_type($slot) : $this->buffer_type($this->text_key());
	}

	/** Inline literals establish the mutable slot before entry without allocation. */
	private function global_text_definition(lowered_global $global, bool $entry_owned): string
	{
		$type = $this->global_text_type($global->type);
		$extent = compact_buffer::extent($this->text_key());
		$bytes = $global->initial;
		if ($global->initializer !== null || ($bytes !== null && !is_string($bytes))) {
			throw new \RuntimeException("Unavailable in runtime_2: owned text global startup for $global->name");
		}
		if ($bytes !== null && !$this->inline_global_text($bytes)) {
			if (!$entry_owned) throw new \RuntimeException("Unavailable in runtime_2: owned text global startup for $global->name");
			$bytes = $global->type === 'nullable_string' ? null : '';
		}
		$tag = $bytes === null ? type_registry::NULLABLE_STORAGE['nullable_string']['null']
			: (128 | ($bytes === '' ? 0 : strlen($bytes) + 1));
		$words = unpack('P*', str_pad($bytes ?? '', $extent, "\0") . chr($tag));
		$initial = implode(', ', array_map(static fn(int $word) => "i64 $word", $words));
		return "@r2.$global->name = hidden global $type [$initial], align 8\n";
	}

	private function inline_global_text(string $bytes): bool
	{
		return strlen($bytes) < compact_buffer::extent($this->text_key());
	}

	/** The defining unit materializes a long literal, while entry owns successful activation. */
	private function text_global_startup(lowered_global $global, scalar_signature $signature): string
	{
		$fn = new scalar_function($signature);
		$fn->return_kind = scalar_return::absent;
		$bytes = $global->initial;
		if (is_string($bytes) && !$this->inline_global_text($bytes)) {
			$slot = $fn->globals[$global->name] = new scalar_place($global->name, $global->type, global: true);
			// A present nullable uses the same canonical storage as plain text.
			$payload = new scalar_place($slot->name, 'string', global: true);
			$fn->instructions = [
				new lowered_region(),
				new lowered_member_init($payload),
				new lowered_cleanup_local(inline_member_reset::text, $payload),
				new lowered_string_bytes($payload, $bytes),
				new lowered_scope_publish_record($payload),
			];
			(new Cleanup_Planner())->finish($fn);
		}
		return $this->body($fn, hidden: true);
	}

	/** Read-only static storage. No writable owner or cleanup ever refers to this address. */
	private function literal(string $bytes): string
	{
		$id = '@literal.' . hash('sha256', $bytes);
		if (!isset($this->globals[$id])) {
			$n = strlen($bytes) + 1;
			$data = implode('', array_map(static fn(string $byte): string => sprintf('\\%02X', ord($byte)), str_split($bytes)));
			$this->globals[$id] = "$id = private unnamed_addr constant [$n x i8] c\"$data\\00\"\n";
		}
		return $id;
	}

	/** Present a terminated range synchronously to a validated readonly parameter. */
	private function text_input(string|scalar_place $input): string
	{
		if ($input instanceof scalar_place) return self::operand($input);
		$bytes = $this->literal($input);
		$n = $input === '' ? 0 : strlen($input) + 1;
		$view = "$bytes.view";
		$this->globals[$view] = "$view = private constant {ptr,i64,i64} {ptr $bytes, i64 $n, i64 $n}, align 8\n";
		return $view;
	}

	/** Published split values follow the same ABI as local structured returns. */
	private function text_output_type(string $slot): string
	{
		if ($slot === 'i64') return $slot;
		return $this->record_type($this->records[$slot] ?? throw new \RuntimeException("Missing text result layout $slot"));
	}

	/** Call a prepared provider signature. A failed second append retires the unpublished prefix.
	 * @param list<string> $args
	 */
	private function text_call(string $role, array $args, string $result = '', string $rollback = '', ?\Closure $fail = null): string
	{
		$this->text_key();
		$s = Llvm2_Target::text()['roles'][$role];
		if (count($args) !== count($s['inputs']) || $s['void'] !== ($result === '')) throw new \LogicException("Invalid text arguments for $role");
		$layout = Llvm2_Return::direct($s['void'], $this->text_output_type($s['output']));
		$types = $values = [];
		foreach ($s['inputs'] as $i => $mode) {
			$type = $mode === 'value' ? 'i64' : 'ptr';
			$types[] = $type;
			$values[] = "$type $args[$i]";
		}
		$name = $layout->type() . ' @' . $s['name'];
		$this->globals[$role] = "declare $name(" . implode(', ', $types) . ")\n";
		$label = 'text.' . $this->next++;
		$id = "%$label";
		return "  $id = call $name(" . implode(', ', $values) . ")\n" . $layout->check($id)
			. "  br i1 $id.failed, label %$label.fail, label %$label.ok\n$label.fail:\n"
			. $rollback . ($fail === null ? $this->propagate($layout->state($id)) : $fail($layout->state($id)))
			. "$label.ok:\n" . $layout->read($id, $result);
	}

	/** Borrow a sized foreign byte range for a subsequent canonical text copy. */
	private function foreign_byte_range(string $id, string $address, string $count, ?string $view = null): string
	{
		$allocation = $view === null ? "  $id.view = alloca {ptr,i64,i64}, align 8\n" : '';
		$view ??= "$id.view";
		return <<<IR
  $id.used = add nuw i64 $count, 1
  $id.range.start = insertvalue {ptr,i64,i64} poison, ptr $address, 0
  $id.range.used = insertvalue {ptr,i64,i64} $id.range.start, i64 $id.used, 1
  $id.range = insertvalue {ptr,i64,i64} $id.range.used, i64 $id.used, 2
{$allocation}  store {ptr,i64,i64} $id.range, ptr $view, align 8

IR;
	}

	/** Initialize a private result and retire any partial contents on failure.
	 * @param list<string> $args */
	private function fresh_text(scalar_place $place, string $role, array $args): string
	{
		$ops = $this->text_ops();
		$out = self::operand($place);
		return "  call void $ops.init(ptr $out)\n"
			. $this->text_call($role, [$out, ...$args], rollback: "  call void $ops.drop(ptr $out)\n");
	}

	/** Copy a synchronous counted C view before the lexical owner can release it. */
	private function fresh_counted_c_text(scalar_place $out, string $id, ?string $release = null): string
	{
		$append = '@' . Llvm2_Target::text()['roles']['append_text']['name'];
		$this->globals['append_text'] = "declare i64 $append(ptr, ptr)\n";
		$target = self::operand($out);
		$ops = $this->text_ops();
		$label = substr($id, 1);
		return <<<IR
  $id.count = add i64 $id.length, 1
  $id.range.start = insertvalue {ptr,i64,i64} poison, ptr $id.bytes, 0
  $id.range.used = insertvalue {ptr,i64,i64} $id.range.start, i64 $id.count, 1
  $id.range = insertvalue {ptr,i64,i64} $id.range.used, i64 $id.count, 2
  $id.view = alloca {ptr,i64,i64}, align 8
  store {ptr,i64,i64} $id.range, ptr $id.view, align 8
  call void $ops.init(ptr $target)
  $id.state = call i64 $append(ptr $target, ptr $id.view)
  $release$id.failed = icmp ne i64 $id.state, 0
  br i1 $id.failed, label %$label.fail, label %$label.ok
$label.fail:
  call void $ops.drop(ptr $target)
IR
			. "\n" . $this->propagate("$id.state") . "$label.ok:\n";
	}

	/** Tables contain immutable views or backing words. Copy the selected view into fresh storage. */
	private function constant_read(lowered_runtime_call $step, string $id): string
	{
		$table = $step->constant_table;
		$name = '@' . $table->name;
		$count = count($table->values);
		$text = $step->result->type === 'string';
		$kind = $text ? 'ptr' : 'i64';
		$type = "[$count x $kind]";
		if (!isset($this->globals[$name])) {
			$rows = [];
			foreach ($table->values as $v) $rows[] = $text ? 'ptr ' . $this->text_input($v) : "i64 $v";
			$this->globals[$name] = "$name = private constant $type [" . implode(', ', $rows) . "]\n";
		}
		$index = self::operand($step->arguments[0]->value);
		$read = "  $id.valid = icmp ult i64 $index, $count\n" . $this->checked("$id.valid", 'sequence_index_out_of_range')
			. "  $id.slot = getelementptr $type, ptr $name, i64 0, i64 $index\n  $id = load $kind, ptr $id.slot\n";
		return $read . ($text ? $this->fresh_text($step->result, 'append_text', [$id])
			: "  store i64 $id, ptr %{$step->result->name}\n");
	}

	/** Resolve only installed text signatures. Prepared arguments already preserve source evaluation order. */
	private function published_text(lowered_runtime_call $step, string $id): ?string
	{
		if ($this->provider || !$step->result) return null;
		if ($step->operation === 'convert_text' && !$step->arguments) {
			return $this->fresh_text($step->result, 'append_text', [$this->text_input('null')]);
		}
		if ($step->operation === 'from_string') $role = 'decimal_value';
		elseif ($step->header === '' && ($step->declaration[0] ?? null) === $step->operation) {
			$role = Llvm2_Target::text()['calls'][$step->operation][count($step->arguments)] ?? null;
		} else return null;
		if ($role === null) return null;
		$args = array_map(static fn($arg) => self::operand($arg->value), $step->arguments);
		if ($step->result->type === 'string') return $this->fresh_text($step->result, $role, $args);
		$slot = Llvm2_Target::text()['roles'][$role]['output'];
		if ($slot !== $step->result->type) throw new \RuntimeException("Mismatched text result $role");
		$type = $this->text_output_type($slot);
		return $this->text_call($role, $args, substr($id, 1)) . "  store $type $id, ptr %{$step->result->name}\n";
	}

	/** Scalar formatting consumes the normalized word produced by ordinary lowering. */
	private function format_word(lowered_string_format $step, string $id): string
	{
		$value = self::operand($step->value);
		if ($step->formatter === 'bool') {
			$yes = $this->text_input('true');
			$no = $this->text_input('false');
			return "  $id.truth = icmp ne i64 $value, 0\n  $id = select i1 $id.truth, ptr $yes, ptr $no\n"
				. $this->fresh_text($step->place, 'append_text', [$id]);
		}
		$role = $step->formatter === 'binary64' ? 'format_binary64' : 'format_decimal';
		return $this->fresh_text($step->place, $role, [$value]);
	}

	/** Skip empty writes and continue after a short successful write. */
	private function output_helper(): void
	{
		if (isset($this->globals['output'])) return;
		if ($this->buffered_output()) {
			$this->stdout_byte_writer();
			$load = $this->stdout_stream('%file');
			$this->globals['output'] = <<<IR
define internal i1 @output(ptr %base, i64 %n) {
{$load}  %written = call i64 @stdout.write(ptr %file, ptr %base, i64 %n)
  %complete = icmp eq i64 %written, %n
  ret i1 %complete
}

IR;
			return;
		}
		$write = $this->external('write');
		$this->globals['output'] = <<<IR
define internal i1 @output(ptr %base, i64 %n) {
  br label %test
test:
  %i = phi i64 [0, %0], [%next, %body]
  %complete = icmp eq i64 %i, %n
  br i1 %complete, label %done, label %body
body:
  %data = getelementptr i8, ptr %base, i64 %i
  %left = sub i64 %n, %i
  %written = call $write(i32 1, ptr %data, i64 %left)
  %next = add i64 %i, %written
  %ok = icmp sgt i64 %written, 0
  br i1 %ok, label %test, label %fail
fail:
  ret i1 false
done:
  ret i1 true
}

IR;
	}

	private function buffered_output(): bool
	{
		return Llvm2_Target::buffered_stdout() || $this->requirements->optional(Runtime_Requirements::IO_STDIO, 'echo');
	}

	private function output_guard(string $valid): string
	{
		[$message, $diagnostic] = $this->output_failure();
		return $this->guard($valid, $message, $diagnostic);
	}

	/** @return array{string,?int} Diagnostic for the selected stdout sink. */
	private function output_failure(): array
	{
		$message = 'echo: stdout write failed';
		if (Llvm2_Target::buffered_stdout()) return [$message, null];
		if ($this->requirements->provides(Runtime_Requirements::IO_STDIO)) {
			return [$message, Llvm2_Target::io_stdio_output_diagnostic()[$message]];
		}
		return ['output_failed', null];
	}

	private function output_bytes(string $data, string $n, string $id, bool $cleanup = false): string
	{
		if ($this->archive) return $this->archive_stdout_call('bytes', "ptr $data, i64 $n", $id, $cleanup);
		$this->output_helper();
		$text = "  $id.written = call i1 @output(ptr $data, i64 $n)\n";
		if (!$cleanup) return $text . $this->output_guard("$id.written");
		return $text . $this->cleanup_output_guard("$id.written", substr($id, 1));
	}

	/** Output inside a nonthrowing destructor cannot enter the surrounding cleanup edge. */
	private function cleanup_output_guard(string $written, string $label): string
	{
		return "  br i1 $written, label %$label.ok, label %$label.fail\n$label.fail:\n"
			. '  call ' . $this->external('terminate') . "(i32 1)\n  unreachable\n$label.ok:\n";
	}

	/** Both lookup modes search the same immutable bytes with the ordinary physical text equality. */
	private function enum_lookup(lowered_runtime_call $step, string $id): string
	{
		$plan = $step->enum_cases;
		$table = '@enum.keys.' . Lowered_Declarations::symbol($plan->name);
		if (!isset($this->globals[$table])) {
			$keys = [];
			foreach ($plan->cases as $case) {
				$bytes = $this->text_input($case->backing_bytes);
				$keys[] = "{ptr, i64} {ptr $bytes, i64 $case->value}";
			}
			$this->globals[$table] = "$table = private constant [" . count($keys) . " x {ptr, i64}] [" . implode(', ', $keys) . "]\n";
		}
		$equal = $this->key_operation(new lowered_descriptor(descriptor_role::equality, 'text'));
		$this->globals['enum.lookup'] ??= <<<IR
define internal i64 @enum.lookup(ptr %input, ptr %keys, i64 %count) {
entry:
  br label %test
test:
  %i = phi i64 [0, %entry], [%next, %read]
  %end = icmp eq i64 %i, %count
  br i1 %end, label %miss, label %read
read:
  %addr = getelementptr {ptr, i64}, ptr %keys, i64 %i
  %row = load {ptr, i64}, ptr %addr
  %bytes = extractvalue {ptr, i64} %row, 0
  %same = call i64 $equal(ptr %input, ptr %bytes)
  %match = icmp ne i64 %same, 0
  %next = add nuw i64 %i, 1
  br i1 %match, label %hit, label %test
hit:
  %value = extractvalue {ptr, i64} %row, 1
  ret i64 %value
miss:
  ret i64 -1
}

IR;
		$input = self::operand($step->arguments[0]->value);
		$text = "  $id = call i64 @enum.lookup(ptr $input, ptr $table, i64 " . count($plan->cases) . ")\n";
		if ($plan->use === enum_case_use::lookup) {
			$text .= "  $id.valid = icmp ne i64 $id, -1\n" . $this->guard("$id.valid", 'Invalid value for enum helper');
		}
		return $text . "  store i64 $id, ptr " . self::operand($step->result) . "\n";
	}

	/** Compare full backing words before any narrowing. Only the chosen text is materialized. */
	private function enum_projection(lowered_runtime_call $step, string $id): string
	{
		$plan = $step->enum_cases;
		$membership = $plan->use === enum_case_use::membership;
		if (in_array($plan->use, [enum_case_use::lookup, enum_case_use::try_lookup], true)) return $this->enum_lookup($step, $id);
		$name = '@enum.' . $plan->use->name . '.' . Lowered_Declarations::symbol($plan->name);
		$type = $membership ? 'i1' : 'ptr';
		if (!isset($this->globals[$name])) {
			$labels = $cases = '';
			foreach ($plan->cases as $key => $case) {
				$label = 'case.' . $case->value;
				$labels .= "    i64 $case->value, label %$label\n";
				$value = $membership ? 'true' : $this->text_input($plan->use === enum_case_use::value ? $case->backing_bytes : $key);
				$cases .= "$label:\n  ret $type $value\n";
			}
			$this->globals[$name] = "define internal $type $name(i64 %tag) {\n  switch i64 %tag, label %invalid [\n$labels  ]\n"
				. $cases . "invalid:\n  ret $type zeroinitializer\n}\n";
		}
		$word = self::operand($step->arguments[0]->value);
		$out = self::operand($step->result);
		$text = "  $id.selected = call $type $name(i64 $word)\n";
		if (!$membership) $text .= "  $id.valid = icmp ne ptr $id.selected, null\n";
		$text .= $this->guard($membership ? "$id.selected" : "$id.valid", 'Invalid value for enum helper');
		if ($membership) return $text . "  store i64 $word, ptr $out\n";
		return $text . '  call void ' . $this->text_ops() . ".init(ptr $out)\n"
			. $this->text_call('append_text', [$out, "$id.selected"]);
	}

	/** The caller owns a reserved slot. Publish only after successful acquisition. */
	private function text_operation(object $step, string $id): string
	{
		if ($step instanceof lowered_output) return $this->output_bytes($this->literal($step->bytes), (string)strlen($step->bytes), $id);
		$ops = $this->text_ops();
		if ($step instanceof lowered_string_result) return '';
		if ($step instanceof lowered_member_init) return "  call void $ops.init(ptr %{$step->slot->name})\n";
		if ($step instanceof lowered_literal_comparison) {
			$args = [self::operand($step->owner), $this->text_input($step->bytes)];
			return $this->text_call('compare_bytes', $step->literal_left ? array_reverse($args) : $args, $step->result);
		}
		if ($step instanceof lowered_string_echo) {
			$size = substr($id, 1) . '.length';
			return $this->text_call('size_of', [self::operand($step->place)], $size)
				. $this->view($step->place, $id) . $this->output_bytes("$id.data", "%$size", $id);
		}
		if ($step instanceof lowered_string_init) {
			$dst = self::operand($step->place);
			return "  call void $ops.init(ptr $dst)\n" . ($step->bytes === '' ? ''
				: $this->text_call('append_text', [$dst, $this->text_input($step->bytes)]));
		}
		$dst = self::operand($step->destination);
		$init = "  call void $ops.init(ptr $dst)\n";
		if ($step instanceof lowered_string_bytes) {
			$prefix = $rollback = '';
			if ($step->left !== null) {
				$prefix = $init . $this->text_call('append_text', [$dst, $this->text_input($step->left)]);
				$rollback = "  call void $ops.drop(ptr $dst)\n";
			}
			return $prefix . $this->text_call('append_text', [$dst, $this->text_input($step->right)], rollback: $rollback);
		}
		if ($step->op === string_transfer::append) return $this->text_call('append_text', [$dst, self::operand($step->source)]);
		// Projected text inputs carry an erased address. The transfer establishes its exact layout.
		$source = $step->source;
		if ($source->type === 'element') $source = new scalar_place($source->name, 'string');
		return ($step->op === string_transfer::copy ? $init : '')
			. $this->transfer($source, $dst, $step->op === string_transfer::move, $id);
	}
}
