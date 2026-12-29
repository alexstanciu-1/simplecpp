<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Emit LLVM frame storage, tagged advances and lexical cleanup from the published cursor plan. */
trait Llvm2_Generators
{
	/** @var array<string,bool> Referenced cursor close entries and their local definitions. */
	private array $cursor_closes = [];

	/** @var array<string,lowered_cursor_frame_plan> */
	private array $cursor_plans = [];
	/** @var array<string,true> */
	public private(set) array $cursor_uses = [];

	private function cursor_plan(?string $producer): lowered_cursor_frame_plan
	{
		$plan = $this->cursor_plans[$producer] ?? throw new \LogicException('Missing producer frame plan');
		$this->cursor_uses[$producer] = true;
		return $plan;
	}

	/** Verify the target geometry before spelling a producer frame in this unit. */
	private function cursor_frame(?string $producer): string
	{
		$plan = $this->cursor_plan($producer);
		if ((Llvm2_Target::facts()['scalar_cursor'] ?? null) !== [
			'size' => 16, 'alignment' => 8, 'resume_offset' => 0, 'finalizer_offset' => 4, 'integer_capture_offset' => 8,
		] || $plan->alignment !== 8) {
			throw new \LogicException('Unqualified scalar cursor layout');
		}
		$offset = 0;
		$types = [];
		foreach ($plan->slots as $index => $slot) {
			if ($slot['role'] === 'record_local') {
				$layout = $plan->records[$index];
				if ($slot['kind'] !== $layout->name || $slot['offset'] !== $offset || $offset % 8 !== 0
					|| !$layout->fields || array_any($layout->fields, static fn(string $kind): bool => $kind !== 'i64')) {
					throw new \LogicException('Invalid scalar cursor record slot');
				}
				$types[] = $this->record_type($layout);
				$offset += count($layout->fields) * 8;
				continue;
			}
			$kind = match (true) {
				$index < 2 => 'i32',
				($index === 2 || in_array($index, $plan->captures, true))
					&& in_array($slot['role'], ['owned_capture', 'weak_capture'], true) => 'ptr',
				$slot['role'] === 'owner_local' => 'ptr',
				in_array($index, $plan->captures, true) && in_array($slot['kind'], ['u8', 'f64'], true) => $slot['kind'],
				in_array($slot['role'], ['owned_text_capture', 'text_local'], true) => 'string',
				$index === 3 && $slot['role'] === 'iteration_pin' => 'ptr',
				default => 'i64',
			};
			if ($slot['kind'] !== $kind || $slot['offset'] !== $offset) throw new \LogicException('Invalid scalar cursor slot');
			$types[] = $this->cursor_slot_type($kind);
			$offset += match ($kind) {
				'i32' => 4,
				'string' => compact_buffer::bytes($this->text_key()),
				default => 8,
			};
		}
		if ($plan->size !== $offset) throw new \LogicException('Invalid scalar cursor frame size');
		$kinds = implode(', ', $types);
		$name = '%r2.cursor.frame.' . $producer;
		$this->globals['cursor-frame:' . $producer] = "$name = type { $kinds }\n";
		return $name;
	}

	/** Keep binary64 bits in the ordinary word slot and use native byte storage for byte. */
	private function cursor_slot_type(string $kind): string
	{
		if ($kind === 'string') return $this->buffer_type($this->text_key());
		return match ($kind) {
			'u8' => 'i8',
			'f64' => 'i64',
			default => str_starts_with($kind, 'r_') ? '%' . $kind : $kind,
		};
	}

	/** Capture staging is complete before the opener transfers any ownership. */
	private function cursor_open_mixed_capture(lowered_cursor_open $step): string
	{
		$name = $step->frame->cursor_producer;
		if ($name !== $step->contract->name || $step->contract->capture_types !== ['i64', 'string'] || count($step->arguments) !== 2) {
			throw new \LogicException('Invalid mixed cursor capture');
		}
		[$word, $text] = $step->arguments;
		if (!$text instanceof scalar_place || $text->type !== 'string') throw new \LogicException('Invalid cursor text capture');
		$type = $this->cursor_frame($name);
		[$word_field, $text_field] = array_values($this->cursor_plan($name)->captures);
		$frame = self::operand($step->frame);
		$value = self::operand($word);
		$id = '%capture.' . $this->next++;
		$ops = $this->text_ops();
		return "  store $type zeroinitializer, ptr $frame\n"
			. "  $id.word = getelementptr $type, ptr $frame, i32 0, i32 $word_field\n  store i64 $value, ptr $id.word\n"
			. "  $id.text = getelementptr $type, ptr $frame, i32 0, i32 $text_field\n  call void $ops.init(ptr $id.text)\n"
			. $this->transfer($text, "$id.text", true, "$id.move");
	}

	/** Publish controlled captures after ordinary argument evaluation has succeeded. */
	private function cursor_open_owned_captures(lowered_cursor_open $step): string
	{
		$name = $step->frame->cursor_producer;
		$contract = $step->contract;
		$operands = $contract->packed_captures() ? $step->arguments : [$step->capture];
		if ($name !== $contract->name || count($operands) !== count($contract->capture_types)) {
			throw new \LogicException('Invalid controlled cursor capture');
		}
		$type = $this->cursor_frame($name);
		$fields = $this->cursor_plan($name)->captures;
		$frame = self::operand($step->frame);
		$id = '%capture.' . $this->next++;
		$text = "  store $type zeroinitializer, ptr $frame\n";
		foreach ($contract->capture_types as $index => $kind) {
			$operand = $operands[$index];
			$field = $fields[$contract->capture_offsets[$index]];
			$slot = "$id.$index";
			$source = self::operand($operand);
			$text .= "  $slot = getelementptr $type, ptr $frame, i32 0, i32 $field\n";
			if ($kind === 'i64' || $kind === 'f64') {
				$text .= "  store i64 $source, ptr $slot\n";
				continue;
			}
			if ($kind === 'u8') {
				$text .= "  $slot.byte = trunc i64 $source to i8\n  store i8 $slot.byte, ptr $slot\n";
				continue;
			}
			if (!$operand instanceof scalar_place || $operand->type !== $kind || $operand->exact_owner?->direct) {
				throw new \LogicException('Invalid controlled cursor owner');
			}
			if ($kind === 'string') {
				$ops = $this->text_ops();
				$text .= "  call void $ops.init(ptr $slot)\n" . $this->transfer($operand, $slot, true, "$slot.move");
				continue;
			}
			$text .= "  $slot.value = load ptr, ptr $source\n  store ptr $slot.value, ptr $slot\n  store ptr null, ptr $source\n";
		}

		return $text;
	}

	private function close_cursor(lowered_cursor_contract $contract, string $slot): string
	{
		$name = $contract->name;
		$this->cursor_plan($name);
		$this->cursor_closes[$name] ??= false;
		return "  call void @cursor_close_$name(ptr %$slot)\n";
	}

	private function cursor_imports(): string
	{
		$text = '';
		foreach ($this->cursor_closes as $name => $defined) {
			if (!$defined) $text .= "declare void @cursor_close_$name(ptr)\n";
		}
		return $text;
	}

	/** A failing finalizer replaces the owned pending failure and drains the enclosing scopes. */
	private function cursor_drain(lowered_generator $generator, string $name, string $frame): string
	{
		if (!$generator->locals) {
			return "define internal i64 @cursor_drain_$name(ptr %frame, i32 %stop, i64 %initial) {\n  ret i64 %initial\n}\n";
		}
		$text = <<<IR
define internal i64 @cursor_drain_$name(ptr %frame, i32 %stop, i64 %initial) {
entry:
  %active = getelementptr $frame, ptr %frame, i32 0, i32 1
  br label %test
test:
  %until = phi i32 [%stop, %entry], [%limit, %advance]
  %pending = phi i64 [%initial, %entry], [%result, %advance]
  %current = load i32, ptr %active
  %done = icmp eq i32 %current, %until
  br i1 %done, label %finish, label %dispatch
dispatch:
  switch i32 %current, label %invalid [
IR;
		$incoming = [];
		$cleanups = '';
		foreach ($generator->locals as $slot => $local) {
			$index = $slot + 1;
			$cleanup = $this->cursor_plan($name)->cleanup[$slot];
			$parent = $cleanup['parent'];
			$text .= "\n    i32 $index, label %cleanup.$index";
			$cleanups .= "cleanup.$index:\n  store i32 $parent, ptr %active\n";
			$failure = '0';
			if ($local instanceof lowered_destructor) {
				$target = $this->authored_drop($local);
				$cleanups .= "  call void $target(ptr null)\n";
			} elseif ($local instanceof generator_record_guard) {
				$field = $cleanup['fields'][0];
				$target = $this->authored_drop($local->drop);
				$place = "%record.$index";
				$cleanups .= "  $place = getelementptr $frame, ptr %frame, i32 0, i32 $field\n"
					. "  call void $target(ptr $place)\n";
			} elseif (in_array($cleanup['kind'], ['iteration_pin', 'owner_drop'], true)) {
				$field = $cleanup['fields'][0];
				$pin = $cleanup['kind'] === 'iteration_pin';
				$place = $pin ? "%pin.$index" : "%local.$index";
				$drop = $pin ? "%pin.owner.$index" : "%owner.drop.$index";
				$cleanups .= "  $place = getelementptr $frame, ptr %frame, i32 0, i32 $field\n";
				$cleanups .= $this->reset_owner($place, $drop, weak: $cleanup['target'] === 'weak');
			} elseif ($cleanup['kind'] === 'text_drop') {
				$field = $cleanup['fields'][0];
				$ops = $this->text_ops();
				$cleanups .= "  %local.$index = getelementptr $frame, ptr %frame, i32 0, i32 $field\n"
					. "  call void $ops.drop(ptr %local.$index)\n";
			} else {
				$signature = $local->operation->signature;
				$this->imports[$signature->name] = $signature;
				$target = $this->function_address($signature);
				$failure = "%failure.$index";
				$arguments = [];
				foreach ($cleanup['fields'] as $argument => $field) {
					$place = "%local.$index.$argument";
					$cleanups .= "  $place = getelementptr $frame, ptr %frame, i32 0, i32 $field\n";
					$arguments[] = "ptr $place";
				}
				$cleanups .= "  $failure = call i64 $target(" . implode(', ', $arguments) . ")\n";
			}
			$cleanups .= "  br label %merge\n";
			$incoming[] = "[$failure, %cleanup.$index]";
		}
		$text .= "\n  ]\n" . $cleanups . "merge:\n  %failure = phi i64 " . implode(', ', $incoming) . "\n";
		$discard = $this->discard('%pending');
		return $text . <<<IR
  %failed = icmp ne i64 %failure, 0
  br i1 %failed, label %replace, label %preserve
replace:
{$discard}  br label %advance
preserve:
  br label %advance
advance:
  %result = phi i64 [%failure, %replace], [%pending, %preserve]
  %limit = phi i32 [0, %replace], [%until, %preserve]
  br label %test
finish:
  ret i64 %pending
invalid:
  unreachable
}

IR;
	}

	/** Emit resume states and retire the frame capture after the last active cleanup. */
	private function generator(lowered_generator $generator): string
	{
		if (!$generator->fits_scalar_frame() && !$generator->fits_integer_collection_frame()) throw new \LogicException('Invalid cursor frame');
		$name = $generator->contract->name;
		$this->cursor_closes[$name] = true;
		$frame = $this->cursor_frame($name);
		$key_output = $generator->contract->key_type === null ? '' : ', ptr %key.out';
		$retire = $this->cursor_capture_release($name);
		$text = $this->cursor_drain($generator, $name, $frame);
		$text .= "define {i64, i64} @fn_Q_cursor_next_$name(ptr %frame, ptr %out$key_output) {\nentry:\n"
			. "  %active = getelementptr $frame, ptr %frame, i32 0, i32 1\n";
		if ($generator->contract->key_type === 'string') {
			$key_slot = $this->buffer_type($this->text_key());
			$ops = $this->text_ops();
			$text .= "  %key.stage = alloca $key_slot, align 8\n  call void $ops.init(ptr %key.stage)\n";
		}
		if ($generator->contract->capture_type !== null && !$generator->contract->packed_typed_capture) {
			$text .= "  %input = getelementptr $frame, ptr %frame, i32 0, i32 2\n";
		}
		if ($generator->contract->borrowed_collection) {
			$text .= "  %iteration.pin = getelementptr $frame, ptr %frame, i32 0, i32 3\n";
		}
		$plan = $this->cursor_plan($name);
		$owner_writes = $generator->contract->weak_yield || $generator->contract->shared_lock_yield || $generator->contract->packed_typed_capture
			|| $generator->contract->shared_field_effects
			|| ($generator->contract->owned_word_capture && $generator->contract->capture_type === 'unique');
		if (array_any($generator->states, static fn(array $state): bool =>
			array_any($state, static fn(mixed $step): bool => (($owner_writes && $step instanceof generator_owner_write
				&& $step->activate === null) || $step instanceof generator_owner_yield) && $step->source instanceof generator_operation))) {
			$text .= "  %owner.stage = alloca ptr, align 8\n";
		}
		foreach ($plan->owners as $slot => $field) {
			$text .= "  %local.owner.$slot = getelementptr $frame, ptr %frame, i32 0, i32 $field\n";
		}
		for ($slot = 0; $slot < $generator->word_count(); ++$slot) {
			$field = $plan->words[$slot];
			$text .= "  %local.word.$slot = getelementptr $frame, ptr %frame, i32 0, i32 $field\n";
		}
		$text .= "  %resume = load i32, ptr %frame\n  switch i32 %resume, label %closed [\n";
		foreach ($generator->states as $i => $state) $text .= "    i32 $i, label %resume.$i\n";
		$text .= "  ]\n";
		foreach ($generator->states as $i => $state) {
			$text .= "resume.$i:\n";
			$continues = true;
			$key = null;
			foreach ($state as $j => $step) {
				$id = "$i.$j";
				if ($step instanceof generator_finalizer || $step instanceof generator_guard_activation) {
					$text .= "  store i32 {$step->live}, ptr %active\n";
					continue;
				}
				if ($step instanceof generator_record_activation) {
					$field = $plan->cleanup[$step->live - 1]['fields'][0];
					$text .= $this->cursor_computed_value($step->operation, $name, $id, $field);
					$text .= "  store i32 {$step->live}, ptr %active\n";
					continue;
				}
				if ($step instanceof lowered_output) {
					$text .= $this->cursor_output($step, $name, $id);
					continue;
				}
				if ($step instanceof generator_call_statement) {
					$this->cursor_resume_call($step->call, $name, $text);
					continue;
				}
				if ($step instanceof generator_key) {
					if ($step->value instanceof generator_box_key) {
						$text .= $this->cursor_boxed_key($step->value, $name, $id);
						$key = '%key.stage';
					} elseif ($step->value instanceof generator_string_value) {
						$text .= $this->cursor_text_copy($step->value, $name, "key.$id", 'key.stage');
						$key = '%key.stage';
					} else $key = $this->cursor_local_word($step->value, $name, "key.$id", $text);
					continue;
				}
				if ($step instanceof generator_operation && $step->signature->void) {
					$text .= $this->cursor_computed_value($step, $name, $id);
					continue;
				}
				if ($step instanceof generator_owner_write) {
					$text .= $owner_writes ? $this->cursor_local_owner_write($step, $generator->contract, $id)
						: $this->cursor_pin_receiver($name, $id, $step->activate);
					continue;
				}
				if ($step instanceof generator_word_write) {
					$value = $this->cursor_local_word($step->value, $name, "write.$id", $text);
					$text .= "  store i64 $value, ptr %local.word.{$step->slot->index}\n";
					continue;
				}
				if ($step instanceof generator_text_write) {
					$text .= $this->cursor_text_local($step, $name, $frame, $id);
					continue;
				}
				if ($step instanceof generator_boxed_advance) {
					$text .= $this->cursor_boxed_advance($step, $name, $id);
				} elseif ($step instanceof generator_jump) {
					$text .= $this->cursor_jump($step, $name, $id);
				} elseif ($step instanceof generator_test) {
					$left = $this->cursor_local_word($step->left, $name, "left.$id", $text);
					$right = $this->cursor_local_word($step->right, $name, "right.$id", $text);
					$text .= "  %test.$id = icmp $step->predicate i64 $left, $right\n"
						. "  br i1 %test.$id, label %resume.{$step->yes->state}, label %resume.{$step->no->state}\n";
				} elseif ($step instanceof generator_owner_yield) {
					$text .= $this->cursor_owner_yield($step, $generator->contract, $id, $i + 1, $key);
				} elseif ($step instanceof generator_string_value) {
					$text .= $this->cursor_text_yield($step, $generator->contract, $id, $i + 1, $key);
				} elseif ($step instanceof generator_operation) {
					$text .= $this->cursor_computed_value($step, $name, $id);
					$text .= $this->cursor_yield($generator->contract, $id, "%value.$id", $i + 1, $key);
				} elseif ($step instanceof generator_word_slot || $step instanceof generator_word_binary || $step instanceof generator_box_integer) {
					$value = $this->cursor_local_word($step, $name, "yield.$id", $text);
					$text .= $this->cursor_yield($generator->contract, $id, $value, $i + 1, $key);
				} elseif (is_int($step) || $step === generator_scalar_step::capture) {
					if ($step === generator_scalar_step::capture) {
						$value = "%value.$id";
						$text .= "  $value = load i64, ptr %input\n";
					} else $value = (string)$step;
					$text .= $this->cursor_yield($generator->contract, $id, $value, $i + 1, $key);
				} else $text .= "  br label %complete\n";
				$continues = false;
				break;
			}
			if ($continues) $text .= "  br label %complete\n";
		}
		$discard = $this->discard('%status');
		$terminate = $this->external('terminate');
		return $text . <<<IR
complete:
  store i32 -1, ptr %frame
  %status = call i64 @cursor_drain_$name(ptr %frame, i32 0, i64 0)
{$retire}  %done = insertvalue {i64, i64} zeroinitializer, i64 %status, 1
  ret {i64, i64} %done
closed:
  ret {i64, i64} zeroinitializer
}
define void @cursor_close_$name(ptr %frame) {
  store i32 -1, ptr %frame
  %status = call i64 @cursor_drain_$name(ptr %frame, i32 0, i64 0)
{$retire}  %failed = icmp ne i64 %status, 0
  br i1 %failed, label %terminate, label %done
terminate:
{$discard}  call $terminate(i32 1)
  unreachable
done:
  ret void
}

IR;
	}

	/** Render an already qualified word expression in its prepared evaluation order. */
	private function cursor_local_word(int|generator_word_slot|generator_word_binary|generator_operation|generator_box_integer|generator_boxed_limit|generator_word_call $value,
		string $name, string $id, string &$text): string
	{
		if (is_int($value)) return (string)$value;
		if ($value instanceof generator_word_call) return '%' . $this->cursor_resume_call($value, $name, $text);
		if ($value instanceof generator_box_integer) {
			$text .= $this->cursor_boxed_slot($value->kind, $name, $id, 'current');
			$guard = fn(string $valid, string $message): string => $this->cursor_guard($valid, $message, $name, substr($valid, 1));
			$text .= $this->inline_box_to_int($this->inline_box_type($value->kind), "%box.slot.$id", "%word.$id",
				type_registry::INLINE_BOXED_SCALARS['tags'], guard: $guard);
			return "%word.$id";
		}
		if ($value instanceof generator_boxed_limit) {
			$text .= $this->cursor_boxed_slot($value->kind, $name, $id, 'items')
				. "  %word.$id = call i64 @boxed.limit(ptr %box.slot.$id)\n"
				. "  %valid.$id = icmp sge i64 %word.$id, 0\n"
				. $this->cursor_guard("%valid.$id", 'boxed_expected_container', $name, $id);
			return "%word.$id";
		}
		if ($value instanceof generator_operation) {
			$text .= $this->cursor_computed_value($value, $name, $id);
			return "%value.$id";
		}
		if ($value instanceof generator_word_slot) {
			$place = $value->index === null ? '%input' : "%local.word.{$value->index}";
			if ($value->parameter) $place = $this->cursor_binding($value, $name, "word.$id", $text);
			$text .= "  %word.$id = load i64, ptr $place\n";
		} else {
			$left = $this->cursor_local_word($value->left, $name, "left.$id", $text);
			$right = $this->cursor_local_word($value->right, $name, "right.$id", $text);
			$op = match ($value->op) {
				scalar_opcode::add => 'add',
				scalar_opcode::subtract => 'sub',
				scalar_opcode::multiply => 'mul',
			};
			$text .= "  %word.$id = $op nsw i64 $left, $right\n";
		}
		return "%word.$id";
	}

	/** Project the stored box from the active frame's ordinary private snapshot. */
	private function cursor_boxed_slot(string $kind, string $name, string $id, string $field): string
	{
		$this->private_boxed_tables();
		$layout = lowered_cursor_contract::boxed_snapshot($kind, $this->cursor_plan($name)->key_type === 'string');
		$type = $this->record_type($layout);
		return "  %box.owner.$id = load ptr, ptr %input\n"
			. "  %box.payload.$id = getelementptr %control, ptr %box.owner.$id, i32 1\n"
			. "  %box.slot.$id = getelementptr $type, ptr %box.payload.$id, i32 0, i32 {$layout->indices[$field]}\n";
	}

	/** Advance the boxed cursor with its staged value and optional key slots. */
	private function cursor_boxed_advance(generator_boxed_advance $step, string $name, string $id): string
	{
		$key = $step->keyed ? "%box.slot.$id.key" : 'null';
		return $this->cursor_boxed_slot($step->kind, $name, "$id.items", 'items')
			. $this->cursor_boxed_slot($step->kind, $name, "$id.current", 'current')
			. ($step->keyed ? $this->cursor_boxed_slot($step->kind, $name, "$id.key", 'key') : '')
			. "  %limit.$id = load i64, ptr %local.word.{$step->limit->index}\n"
			. "  %ready.$id = call i64 @boxed.next(ptr %box.slot.$id.items, ptr %local.word.{$step->position->index}, i64 %limit.$id, ptr %box.slot.$id.current, ptr $key)\n"
			. "  %valid.$id = icmp sge i64 %ready.$id, 0\n"
			. $this->cursor_guard("%valid.$id", 'boxed_expected_container', $name, $id)
			. "  %reached.$id = icmp ne i64 %ready.$id, 0\n"
			. "  br i1 %reached.$id, label %resume.{$step->body->state}, label %resume.{$step->end->state}\n";
	}

	/** Stage the canonical spelling before evaluating the yielded row value. */
	private function cursor_boxed_key(generator_box_key $key, string $name, string $id): string
	{
		$type = $this->inline_box_type($key->kind);
		$tags = type_registry::INLINE_BOXED_SCALARS['tags'];
		return $this->cursor_boxed_slot($key->kind, $name, $id, 'key')
			. "  %key.box.$id = load $type, ptr %box.slot.$id\n"
			. "  %key.tag.$id = extractvalue $type %key.box.$id, 0\n  %key.word.$id = extractvalue $type %key.box.$id, 1\n"
			. "  switch i64 %key.tag.$id, label %key.invalid.$id [i64 {$tags['string']}, label %key.text.$id i64 {$tags['int64']}, label %key.number.$id]\n"
			. "key.invalid.$id:\n" . $this->cursor_fail($name, "$id.key.invalid", self::diagnostic('boxed_scalar_kind'))
			. "key.text.$id:\n  %key.owner.$id = inttoptr i64 %key.word.$id to ptr\n"
			. "  %key.payload.$id = getelementptr %control, ptr %key.owner.$id, i32 1\n"
			. $this->text_call('append_text', ['%key.stage', "%key.payload.$id"], fail: fn(string $status): string => $this->cursor_fail($name, "$id.key.text", $status))
			. "  br label %key.done.$id\nkey.number.$id:\n"
			. $this->text_call('format_decimal', ['%key.stage', "%key.word.$id"], fail: fn(string $status): string => $this->cursor_fail($name, "$id.key.number", $status))
			. "  br label %key.done.$id\nkey.done.$id:\n";
	}

	/** Retire the staged text key before draining the cursor after a failed advance. */
	private function cursor_fail(string $name, string $id, string $status): string
	{
		$drop = '';
		if ($this->cursor_plan($name)->key_type === 'string') {
			$ops = $this->text_ops();
			$drop = "  call void $ops.drop(ptr %key.stage)\n";
		}
		return $drop . "  %status.$id = call i64 @cursor_drain_$name(ptr %frame, i32 0, i64 $status)\n"
			. $this->cursor_advance_failed($name, $id);
	}

	private function cursor_guard(string $valid, string $message, string $name, string $id): string
	{
		return "  br i1 $valid, label %guard.ok.$id, label %guard.fail.$id\nguard.fail.$id:\n"
			. $this->cursor_fail($name, $id, self::diagnostic($message)) . "guard.ok.$id:\n";
	}

	/** The byte check finishes before the yielded output or next resume index is published. */
	private function cursor_yield(lowered_cursor_contract $contract, string $id, string $value, int $next, ?string $key): string
	{
		$text = '';
		$storage = 'i64';
		if ($contract->value_type === 'u8') {
			$error = self::diagnostic('integer_cast_out_of_range');
			$text = "  %valid.$id = icmp ule i64 $value, 255\n"
				. "  br i1 %valid.$id, label %yield.ok.$id, label %yield.fail.$id\nyield.fail.$id:\n"
				. $this->cursor_fail($contract->name, "narrow.$id", $error) . "yield.ok.$id:\n"
				. "  %narrow.$id = trunc i64 $value to i8\n";
			$value = "%narrow.$id";
			$storage = 'i8';
		}
		return $text . $this->cursor_commit_key($contract, $id, $key)
			. "  store $storage $value, ptr %out\n  store i32 $next, ptr %frame\n  ret {i64, i64} {i64 1, i64 0}\n";
	}

	/** Transfer the staged key after the last fallible yield operation. */
	private function cursor_commit_key(lowered_cursor_contract $contract, string $id, ?string $key): string
	{
		if (($key !== null) !== ($contract->key_type !== null)) throw new \LogicException('Invalid cursor key publication');
		if ($contract->key_type === 'string') {
			return $this->transfer(new scalar_place('key.stage', 'string'), '%key.out', true, "%commit.key.$id");
		}
		return $key === null ? '' : "  store i64 $key, ptr %key.out\n";
	}

	/** Evaluate in written order before placing each operand in its prepared parameter slot. */
	private function cursor_resume_call(generator_word_call $step, string $name, string &$text): string
	{
		$id = 'resume.call.' . $this->next++;
		$args = [];
		foreach ($step->arguments as $position => $argument) {
			$args[$position] = is_int($argument) ? $argument
				: substr($this->cursor_local_word($argument, $name, "$id.argument.$position", $text), 1);
		}
		ksort($args);
		$signature = $step->signature;
		$this->imports[$signature->name] = $signature;
		$layout = $this->result_layout($signature);
		$call = "%$id";
		$status = $layout->state($call);
		$text .= "  $call = call " . $this->signature($signature, $args) . "\n" . $layout->check($call)
			. "  br i1 $call.failed, label %$id.fail, label %$id.ok\n$id.fail:\n"
			. "  %status.$id = call i64 @cursor_drain_$name(ptr %frame, i32 0, i64 $status)\n"
			. $this->cursor_advance_failed($name, $id) . "$id.ok:\n"
			. $layout->read($call, "value.$id");
		return "value.$id";
	}

	/** Publish an independent owner only after observing the prepared helper's successful status. */
	private function cursor_owner_yield(generator_owner_yield $step, lowered_cursor_contract $contract, string $id, int $next, ?string $key): string
	{
		$kind = $contract->value_type;
		$out = new scalar_place('out', $kind);
		$text = '';
		$write = "%yield.$id";
		if ($step->source instanceof generator_operation) {
			$write = "%deliver.$id";
			$stage = new scalar_place('owner.stage', $kind);
			$text = $this->cursor_computed_value($step->source, $contract->name, $id, output: $stage);
			$delivery = new lowered_owner_write($out, owner_opcode::take, $stage, null, false);
		} else {
			$source = $this->cursor_owner_place($step->source->slot, $kind, $contract->name, "yield.owner.$id", $text);
			$delivery = new lowered_owner_write($out, owner_opcode::retain, $source, null, false);
		}
		return $text . $this->cursor_commit_key($contract, $id, $key) . $this->write_owner($delivery, $write)
			. "  store i32 $next, ptr %frame\n  ret {i64, i64} {i64 1, i64 0}\n";
	}

	/** Execute a prepared helper using only the verified addresses of its frame operands. */
	private function cursor_computed_value(generator_operation $step, string $name, string $id,
		?int $record_field /** uint32 */ = null, ?scalar_place $output = null, string $rollback = ''): string
	{
		$signature = $step->signature;
		$this->imports[$signature->name] = $signature;
		$target = $this->function_address($signature);
		$layout = $this->result_layout($signature);
		$call = "%yield.$id";
		$status = $layout->state($call);
		$addresses = '';
		$arguments = $output === null ? [] : ['ptr ' . self::operand($output)];
		foreach ($step->arguments as $index => $slot) {
			if ($slot instanceof generator_record_guard) {
				if ($record_field === null || $index !== 0) throw new \LogicException('Unqualified cursor record operand');
				$frame = $this->cursor_frame($name);
				$place = "%record.$id";
				$addresses .= "  $place = getelementptr $frame, ptr %frame, i32 0, i32 $record_field\n";
				$arguments[] = "ptr $place";
				continue;
			}
			$place = match (true) {
				$slot === null => '%input',
				$slot instanceof generator_owner_slot && $slot->iteration_pin => '%iteration.pin',
				$slot instanceof generator_word_slot && !$slot->parameter => "%local.word.$slot->index",
				default => $this->cursor_binding($slot, $name, "helper.$id.$index", $addresses),
			};
			$arguments[] = "ptr $place";
		}
		return $addresses . "  $call = call {$layout->type()} $target(" . implode(', ', $arguments) . ")\n" . $layout->check($call)
			. "  br i1 $call.failed, label %computed.fail.$id, label %computed.ok.$id\ncomputed.fail.$id:\n"
			. $rollback . $this->cursor_fail($name, $id, $status) . "computed.ok.$id:\n" . $layout->read($call, "value.$id");
	}

	private function cursor_binding(generator_word_slot|generator_text_slot|generator_owner_slot $slot, string $name, string $id, string &$text): string
	{
		$frame = $this->cursor_frame($name);
		$field = $this->cursor_plan($name)->binding_field($slot);
		$place = "%slot.$id";
		$text .= "  $place = getelementptr $frame, ptr %frame, i32 0, i32 $field\n";
		return $place;
	}

	/** Copy a snapshot or projection into the initialized output or staging slot. */
	private function cursor_text_copy(generator_string_value $value, string $name, string $id, string $target): string
	{
		if ($value->operation !== null) {
			return $this->cursor_computed_value($value->operation, $name, $id, output: new scalar_place($target, 'string'));
		}
		if ($value->bytes !== null) {
			return $value->bytes === '' ? '' : $this->text_call('append_text', ["%$target", $this->text_input($value->bytes)],
				fail: fn(string $status): string => $this->cursor_fail($name, $id, $status));
		}
		$text = '';
		$source = $this->cursor_binding($value->slot, $name, "text.$id", $text);
		$copy = $this->owner_copy($this->text_key(), $this->text_ops());
		return $text . "  %copied.$id = call i1 $copy(ptr %$target, ptr $source)\n"
			. $this->cursor_guard("%copied.$id", 'allocation_failed', $name, "text.$id");
	}

	private function cursor_text_yield(generator_string_value $value, lowered_cursor_contract $contract, string $id, int $next, ?string $key): string
	{
		return $this->cursor_text_copy($value, $contract->name, $id, 'out') . $this->cursor_commit_key($contract, $id, $key)
			. "  store i32 $next, ptr %frame\n  ret {i64, i64} {i64 1, i64 0}\n";
	}

	/** A local text lifetime begins only after its ordinary construction succeeds. */
	private function cursor_text_local(generator_text_write $step, string $name, string $frame, string $id): string
	{
		$field = $this->cursor_plan($name)->binding_field($step->target);
		$place = "%text.local.$id";
		$ops = $this->text_ops();
		$address = "  $place = getelementptr $frame, ptr %frame, i32 0, i32 $field\n";
		if ($step->value->operation !== null) {
			$initialize = $step->activate !== null;
			$text = $address . ($initialize ? "  call void $ops.init(ptr $place)\n" : '');
			$text .= $this->cursor_computed_value($step->value->operation, $name, "text.$id",
				output: new scalar_place("text.local.$id", 'string'), rollback: $initialize ? "  call void $ops.drop(ptr $place)\n" : '');
			return $text . ($initialize ? "  store i32 {$step->activate}, ptr %active\n" : '');
		}
		if ($step->activate === null && $step->value->slot !== null) {
			if ($step->target === $step->value->slot) return '';
			return $address . $this->cursor_text_copy($step->value, $name, "text.$id", "text.local.$id");
		}
		$bytes = $step->value->bytes ?? throw new \LogicException('Unqualified text local source');
		return $address . "  call void $ops.init(ptr $place)\n"
			. ($bytes === '' ? '' : $this->text_call('append_text', [$place, $this->text_input($bytes)],
				rollback: "  call void $ops.drop(ptr $place)\n", fail: fn(string $status): string => $this->cursor_fail($name, "text.$id", $status)))
			. "  store i32 {$step->activate}, ptr %active\n";
	}

	/** Perform a literal write and drain the producer if the write fails. */
	private function cursor_output(lowered_output $step, string $name, string $id): string
	{
		$this->output_helper();
		$bytes = $this->literal($step->bytes);
		$length = strlen($step->bytes);
		[$message, $diagnostic] = $this->output_failure();
		$error = self::diagnostic($message, $diagnostic);
		return "  %written.$id = call i1 @output(ptr $bytes, i64 $length)\n"
			. "  br i1 %written.$id, label %output.ok.$id, label %output.fail.$id\noutput.fail.$id:\n"
			. "  %status.$id = call i64 @cursor_drain_$name(ptr %frame, i32 0, i64 $error)\n"
			. $this->cursor_advance_failed($name, $id) . "output.ok.$id:\n";
	}

	/** Transfer to the target state after draining every crossed cleanup. */
	private function cursor_jump(generator_jump $step, string $name, string $id): string
	{
		$target = $step->target;
		if (!$step->drops) return "  br label %resume.{$target->state}\n";
		return "  %status.$id = call i64 @cursor_drain_$name(ptr %frame, i32 {$target->live}, i64 0)\n"
			. "  %ok.$id = icmp eq i64 %status.$id, 0\n"
			. "  br i1 %ok.$id, label %resume.{$target->state}, label %jump.fail.$id\njump.fail.$id:\n"
			. $this->cursor_advance_failed($name, $id);
	}

	/** Check and retain the selected shared receiver before activating its traversal cleanup. */
	private function cursor_pin_receiver(string $name, string $id, int $active /** uint32 */): string
	{
		$this->ownership();
		$error = self::diagnostic('ownership_empty_access');
		return "  %pin.owner.$id = load ptr, ptr %input\n"
			. "  %pin.present.$id = icmp ne ptr %pin.owner.$id, null\n"
			. "  br i1 %pin.present.$id, label %pin.ok.$id, label %pin.fail.$id\npin.fail.$id:\n"
			. "  %status.$id = call i64 @cursor_drain_$name(ptr %frame, i32 0, i64 $error)\n"
			. $this->cursor_advance_failed($name, $id)
			. "pin.ok.$id:\n  call void @retain(ptr %pin.owner.$id)\n"
			. "  store ptr %pin.owner.$id, ptr %iteration.pin\n  store i32 $active, ptr %active\n";
	}

	/** Resolve a frame owner without loading it before its prepared operation. */
	private function cursor_owner_place(?generator_owner_slot $slot, string $kind, string $name, string $id, string &$text): scalar_place
	{
		$place = match (true) {
			$slot === null => '%input',
			$slot->parameter => $this->cursor_binding($slot, $name, $id, $text),
			default => "%local.owner.$slot->index",
		};
		return new scalar_place(substr($place, 1), $kind);
	}

	/** Activate or replace a frame owner only after acquiring the selected source. */
	private function cursor_local_owner_write(generator_owner_write $step, lowered_cursor_contract $contract, string $id): string
	{
		$name = $contract->name;
		$text = '';
		$target = $step->target;
		$slot = $this->cursor_owner_place($target, $target?->kind->value ?? $contract->capture_type, $name, "owner.target.$id", $text);
		$source = $step->source;
		$initialize = $step->activate !== null;
		if ($source === null) {
			$write = new lowered_owner_write($slot, owner_opcode::empty, null, null, $initialize);
			$text .= $this->write_owner($write, "%owner.$id");
		} elseif ($source instanceof generator_owner_value) {
			$input = $this->cursor_owner_place($source->slot, $source->slot?->kind->value ?? $slot->type, $name, "owner.source.$id", $text);
			if ($source->require) {
				$text .= "  %required.$id = load ptr, ptr %$input->name\n  %present.$id = icmp ne ptr %required.$id, null\n"
					. $this->cursor_guard("%present.$id", 'ownership_empty_access', $name, $id);
			}
			$op = $slot->type === 'unique' ? owner_opcode::take : owner_opcode::retain;
			$write = new lowered_owner_write($slot, $op, $input, null, $initialize);
			$text .= $this->write_owner($write, "%owner.$id");
		} else {
			$staged = $initialize ? $slot : new scalar_place('owner.stage', $slot->type);
			$text .= $this->cursor_computed_value($source, $name, $id, output: $staged);
			if (!$initialize) {
				$write = new lowered_owner_write($slot, owner_opcode::take, $staged, null, false);
				$text .= $this->write_owner($write, "%owner.commit.$id");
			}
		}
		return $text . ($initialize ? "  store i32 {$step->activate}, ptr %active\n" : '');
	}

	/** Retire captured owners in reverse declaration order after lexical drain. */
	private function cursor_capture_release(string $name): string
	{
		$key = "cursor-retire:$name";
		if (!isset($this->globals[$key])) {
			$release = '';
			foreach (array_reverse($this->cursor_plan($name)->slots, true) as $index => $fact) {
				$role = $fact['role'];
				if (!in_array($role, ['owned_text_capture', 'owned_capture', 'weak_capture'], true)) continue;
				$type = $this->cursor_frame($name);
				$slot = "%slot.$index";
				$release .= "  $slot = getelementptr $type, ptr %frame, i32 0, i32 $index\n";
				if ($role === 'owned_text_capture') {
					$ops = $this->text_ops();
					$release .= "  call void $ops.drop(ptr $slot)\n  call void $ops.init(ptr $slot)\n";
				} else $release .= $this->reset_owner($slot, "%owner.$index", weak: $role === 'weak_capture');
			}
			if ($release === '') return '';
			$this->globals[$key] = "define internal void @cursor_retire_$name(ptr %frame) {\n{$release}  ret void\n}\n";
		}
		return "  call void @cursor_retire_$name(ptr %frame)\n";
	}

	private function cursor_advance_failed(string $name, string $id): string
	{
		return "  store i32 -1, ptr %frame\n" . $this->cursor_capture_release($name)
			. "  %result.$id = insertvalue {i64, i64} zeroinitializer, i64 %status.$id, 1\n"
			. "  ret {i64, i64} %result.$id\n";
	}
}
