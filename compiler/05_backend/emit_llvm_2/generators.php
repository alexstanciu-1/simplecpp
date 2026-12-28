<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Execute the shared lowering plan for an inline scalar cursor. */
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

	private function cursor_frame(?string $producer): string
	{
		$plan = $this->cursor_plan($producer);
		if ((Llvm2_Target::facts()['scalar_cursor'] ?? null) !== [
			'size' => 16, 'alignment' => 8, 'resume_offset' => 0, 'finalizer_offset' => 4, 'integer_capture_offset' => 8,
		] || $plan->alignment !== 8 || $plan->size !== (count($plan->slots) - 1) * 8) {
			throw new \LogicException('Unqualified scalar cursor layout');
		}
		foreach ($plan->slots as $index => $slot) {
			$kind = $index < 2 ? 'i32' : 'i64';
			$offset = $index < 2 ? $index * 4 : ($index - 1) * 8;
			if ($slot['kind'] !== $kind || $slot['offset'] !== $offset) throw new \LogicException('Invalid scalar cursor slot');
		}
		$kinds = implode(', ', array_column($plan->slots, 'kind'));
		$name = '%r2.cursor.frame.' . $producer;
		$this->globals['cursor-frame:' . $producer] = "$name = type { $kinds }\n";
		return $name;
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
			} else {
				$signature = $local->operation->signature;
				$this->imports[$signature->name] = $signature;
				$target = $this->function_address($signature);
				$failure = "%failure.$index";
				$arguments = '';
				if ($local->operation->arguments) {
					$field = $cleanup['fields'][0];
					$cleanups .= "  %local.$index = getelementptr $frame, ptr %frame, i32 0, i32 $field\n";
					$arguments = "ptr %local.$index";
				}
				$cleanups .= "  $failure = call i64 $target($arguments)\n";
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

	private function generator(lowered_generator $generator): string
	{
		if (!$generator->fits_scalar_frame()) throw new \LogicException('Invalid scalar cursor frame');
		$name = $generator->contract->name;
		$this->cursor_closes[$name] = true;
		$frame = $this->cursor_frame($name);
		$text = $this->cursor_drain($generator, $name, $frame);
		$text .= "define {i64, i64} @fn_Q_cursor_next_$name(ptr %frame, ptr %out) {\nentry:\n"
			. "  %active = getelementptr $frame, ptr %frame, i32 0, i32 1\n";
		if ($generator->contract->capture_type !== null) {
			$text .= "  %input = getelementptr $frame, ptr %frame, i32 0, i32 2\n  %capture = load i64, ptr %input\n";
		} elseif ($generator->word_count()) {
			for ($slot = 0; $slot < $generator->word_count(); ++$slot) {
				$field = $slot + 2;
				$text .= "  %local.word.$slot = getelementptr $frame, ptr %frame, i32 0, i32 $field\n";
			}
		}
		$text .= "  %resume = load i32, ptr %frame\n  switch i32 %resume, label %closed [\n";
		foreach ($generator->states as $i => $state) $text .= "    i32 $i, label %resume.$i\n";
		$text .= "  ]\n";
		foreach ($generator->states as $i => $state) {
			$text .= "resume.$i:\n";
			$continues = true;
			foreach ($state as $j => $step) {
				$id = "$i.$j";
				if ($step instanceof generator_finalizer || $step instanceof generator_guard_activation) {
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
				if ($step instanceof generator_word_write) {
					$value = $this->cursor_local_word($step->value, "write.$id", $text);
					$text .= "  store i64 $value, ptr %local.word.{$step->slot->index}\n";
					continue;
				}
				if ($step instanceof generator_jump) {
					$text .= $this->cursor_jump($step, $name, $id);
				} elseif ($step instanceof generator_test) {
					$left = $this->cursor_local_word($step->left, "left.$id", $text);
					$right = $this->cursor_local_word($step->right, "right.$id", $text);
					$text .= "  %test.$id = icmp $step->predicate i64 $left, $right\n"
						. "  br i1 %test.$id, label %resume.{$step->yes->state}, label %resume.{$step->no->state}\n";
				} elseif ($step instanceof generator_operation) {
					$text .= $this->cursor_computed_value($step, $name, $id);
					$text .= $this->cursor_yield($generator->contract, $id, "%value.$id", $i + 1);
				} elseif ($step instanceof generator_word_slot || $step instanceof generator_word_binary) {
					$value = $this->cursor_local_word($step, "yield.$id", $text);
					$text .= $this->cursor_yield($generator->contract, $id, $value, $i + 1);
				} elseif (is_int($step) || $step === generator_scalar_step::capture) {
					$value = is_int($step) ? (string)$step : '%capture';
					$text .= $this->cursor_yield($generator->contract, $id, $value, $i + 1);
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
  %done = insertvalue {i64, i64} zeroinitializer, i64 %status, 1
  ret {i64, i64} %done
closed:
  ret {i64, i64} zeroinitializer
}
define void @cursor_close_$name(ptr %frame) {
  store i32 -1, ptr %frame
  %status = call i64 @cursor_drain_$name(ptr %frame, i32 0, i64 0)
  %failed = icmp ne i64 %status, 0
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
	private function cursor_local_word(int|generator_word_slot|generator_word_binary $value, string $id, string &$text): string
	{
		if (is_int($value)) return (string)$value;
		if ($value instanceof generator_word_slot) {
			$text .= "  %word.$id = load i64, ptr %local.word.{$value->index}\n";
		} else {
			$left = $this->cursor_local_word($value->left, "left.$id", $text);
			$right = $this->cursor_local_word($value->right, "right.$id", $text);
			$op = match ($value->op) {
				scalar_opcode::add => 'add',
				scalar_opcode::subtract => 'sub',
				scalar_opcode::multiply => 'mul',
			};
			$text .= "  %word.$id = $op nsw i64 $left, $right\n";
		}
		return "%word.$id";
	}

	/** The byte check finishes before the yielded output or next resume index is published. */
	private function cursor_yield(lowered_cursor_contract $contract, string $id, string $value, int $next): string
	{
		$text = '';
		$storage = 'i64';
		if ($contract->value_type === 'u8') {
			$error = self::diagnostic('integer_cast_out_of_range');
			$text = "  %valid.$id = icmp ule i64 $value, 255\n"
				. "  br i1 %valid.$id, label %yield.ok.$id, label %yield.fail.$id\nyield.fail.$id:\n"
				. "  %status.$id = call i64 @cursor_drain_{$contract->name}(ptr %frame, i32 0, i64 $error)\n"
				. $this->cursor_advance_failed($id) . "yield.ok.$id:\n"
				. "  %narrow.$id = trunc i64 $value to i8\n";
			$value = "%narrow.$id";
			$storage = 'i8';
		}
		return $text . "  store $storage $value, ptr %out\n  store i32 $next, ptr %frame\n  ret {i64, i64} {i64 1, i64 0}\n";
	}

	/** Evaluate in written order before placing each operand in its prepared parameter slot. */
	private function cursor_resume_call(generator_word_call $step, string $name, string &$text): string
	{
		$args = [];
		foreach ($step->arguments as $position => $argument) {
			$args[$position] = match (true) {
				is_int($argument) => $argument,
				$argument instanceof generator_word_slot => 'capture',
				default => $this->cursor_resume_call($argument, $name, $text),
			};
		}
		ksort($args);
		$signature = $step->signature;
		$this->imports[$signature->name] = $signature;
		$layout = $this->result_layout($signature);
		$id = 'resume.call.' . $this->next++;
		$call = "%$id";
		$status = $layout->state($call);
		$text .= "  $call = call " . $this->signature($signature, $args) . "\n" . $layout->check($call)
			. "  br i1 $call.failed, label %$id.fail, label %$id.ok\n$id.fail:\n"
			. "  %status.$id = call i64 @cursor_drain_$name(ptr %frame, i32 0, i64 $status)\n"
			. $this->cursor_advance_failed($id) . "$id.ok:\n"
			. $layout->read($call, "value.$id");
		return "value.$id";
	}

	private function cursor_computed_value(generator_operation $step, string $name, string $id): string
	{
		$signature = $step->signature;
		$this->imports[$signature->name] = $signature;
		$target = $this->function_address($signature);
		$layout = $this->result_layout($signature);
		$call = "%yield.$id";
		$status = $layout->state($call);
		return "  $call = call {$layout->type()} $target()\n" . $layout->check($call)
			. "  br i1 $call.failed, label %computed.fail.$id, label %computed.ok.$id\ncomputed.fail.$id:\n"
			. "  %status.$id = call i64 @cursor_drain_$name(ptr %frame, i32 0, i64 $status)\n"
			. $this->cursor_advance_failed($id) . "computed.ok.$id:\n" . $layout->read($call, "value.$id");
	}

	private function cursor_output(lowered_output $step, string $name, string $id): string
	{
		$this->output_helper();
		$bytes = $this->literal($step->bytes);
		$length = strlen($step->bytes);
		$error = self::diagnostic('output_failed');
		return "  %written.$id = call i1 @output(ptr $bytes, i64 $length)\n"
			. "  br i1 %written.$id, label %output.ok.$id, label %output.fail.$id\noutput.fail.$id:\n"
			. "  %status.$id = call i64 @cursor_drain_$name(ptr %frame, i32 0, i64 $error)\n"
			. $this->cursor_advance_failed($id) . "output.ok.$id:\n";
	}

	private function cursor_jump(generator_jump $step, string $name, string $id): string
	{
		$target = $step->target;
		if (!$step->drops) return "  br label %resume.{$target->state}\n";
		return "  %status.$id = call i64 @cursor_drain_$name(ptr %frame, i32 {$target->live}, i64 0)\n"
			. "  %ok.$id = icmp eq i64 %status.$id, 0\n"
			. "  br i1 %ok.$id, label %resume.{$target->state}, label %jump.fail.$id\njump.fail.$id:\n"
			. $this->cursor_advance_failed($id);
	}

	private function cursor_advance_failed(string $id): string
	{
		return "  store i32 -1, ptr %frame\n"
			. "  %result.$id = insertvalue {i64, i64} zeroinitializer, i64 %status.$id, 1\n"
			. "  ret {i64, i64} %result.$id\n";
	}
}
