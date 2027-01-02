<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Render private direct task frames over ordinary LLVM 2 control and failure edges.
 * Stage 3 M14 share resume and failure edges across ordinary and generic frames.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::ABI, Responsibility::LLVM_INSTRUCTIONS, Responsibility::LLVM_CONTROL)]
#[MigrationPending('M14')]
trait Llvm2_Cooperative_Words
{
	/**
	 * The authored scheduler resumes only one selected producer frame.
	 * Stage 3 M14 share resume state handling across ordinary and generic tasks.
	 */
	#[Action('resume_frame')]
	#[Consumes(Contract::LOWERED_IR)]
	#[Produces(Contract::LLVM_IR)]
	private function cooperative_resume_frame(lowered_runtime_call $step, string $id): string
	{
		if ($step->result !== null || count($step->arguments) !== 1 || $step->arguments[0]->kind !== 'int'
			|| ($step->declaration[0] ?? null) !== 'cooperative-frame-resume') {
			throw new \LogicException('Unqualified Runtime 2 cooperative frame resume');
		}
		$this->globals['cooperative.resume_frame'] = "declare hidden void @scpp_r2_word_resume(ptr)\n";
		$token = self::operand($step->arguments[0]->value);
		return "  $id.frame = inttoptr i64 $token to ptr\n  call void @scpp_r2_word_resume(ptr $id.frame)\n";
	}

	private function word_frame_declarations(): void
	{
		$this->globals['cooperative.words'] = <<<'IR'
declare hidden ptr @scpp_r2_word_alloc(i64)
declare hidden void @scpp_r2_word_free(ptr)
declare hidden i1 @scpp_r2_word_timer_ready(i64)
declare hidden void @scpp_r2_word_timer(ptr, i64)
declare hidden void @scpp_r2_word_child(ptr, ptr)
declare hidden void @scpp_r2_word_complete(ptr, i64, i64)
declare hidden {i64, i64} @scpp_r2_word_wait(ptr)
declare hidden {i64, i64} @scpp_r2_word_read(ptr)

IR;
	}

	private function word_frame_type(): string
	{
		return '%r2.task.frame.' . $this->function->signature->name;
	}

	/** Map the prepared capture kind to its physical field type in the cooperative frame. */
	private function word_frame_storage_type(string $kind): string
	{
		return match (true) {
			$kind === 'text' => $this->buffer_type($this->text_key()),
			$kind === 'nullable_text' => $this->nullable_type('nullable_string'),
			$kind === 'result_int64' => '{i64, i64}',
			$kind === 'result_string' => $this->text_result_type(),
			isset(type_registry::BOXED_STORAGE[$kind]) => $this->inline_box_type($kind),
			isset($this->records[$kind]) => $this->record_type($this->records[$kind]),
			default => $kind,
		};
	}

	/** Begin the producer's make/resume pair from the typed common frame plan. */
	private function word_frame_begin(): string
	{
		$this->word_frame_declarations();
		$s = $this->function->signature;
		$plan = $this->function->task_frame;
		if (!$this->requirements->provides(Runtime_Requirements::COOPERATIVE_WORDS) || !$this->direct_word_task($s) || $plan === null) throw new \LogicException('Unqualified direct word task frame');
		$name = $this->function_address($s);
		$type = $this->word_frame_type();
		$slots = array_column($plan->slots, 'kind');
		$kinds = implode(', ', array_map($this->word_frame_storage_type(...), $slots));
		$this->globals['task-frame:' . $s->name] = "$type = type { $kinds }\n";
		$text = 'define hidden ' . $this->signature($s) . <<<IR
 {
entry:
  %frame = call ptr @scpp_r2_word_alloc(i64 ptrtoint (ptr getelementptr ($type, ptr null, i32 1) to i64))
  %valid = icmp ne ptr %frame, null
  br i1 %valid, label %initialize, label %failed
failed:
  ret ptr null
initialize:
  store $type zeroinitializer, ptr %frame, align 8
  %resume.entry = getelementptr $type, ptr %frame, i32 0, i32 4
  %destroy.entry = getelementptr $type, ptr %frame, i32 0, i32 5
  store ptr $name.resume, ptr %resume.entry
  store ptr $name.destroy, ptr %destroy.entry

IR;
		if ($s->direct_task_staging()) {
			$slot = $plan->places['output.slot'];
			$output = $s->record_result ? '%result' : '%out';
			$text .= "  %output.slot = getelementptr $type, ptr %frame, i32 0, i32 $slot\n";
			$text .= "  store ptr $output, ptr %output.slot\n";
		}
		// Owned staging is consumed only after frame allocation succeeds.
		foreach ($s->inputs as $index => $mode) {
			$kind = $plan->owned_inputs[$index] ?? null;
			if (in_array($kind, ['shared', 'unique', 'weak'], true)) {
				$slot = $plan->places["p$index"];
				$text .= "  %capture.$index = getelementptr $type, ptr %frame, i32 0, i32 $slot\n"
					. "  %owner.$index = load ptr, ptr %p$index\n"
					. "  store ptr %owner.$index, ptr %capture.$index\n"
					. "  store ptr null, ptr %p$index\n";
				continue;
			}
			if ($kind === 'nullable_string') {
				$slot = $plan->places["p$index"];
				$ops = $this->nullable_ops($kind);
				$text .= "  %capture.$index = getelementptr $type, ptr %frame, i32 0, i32 $slot\n"
					. "  call void $ops.deliver(ptr %capture.$index, ptr %p$index)\n";
				continue;
			}
			if (isset(type_registry::BOXED_STORAGE[$kind])) {
				$slot = $plan->places["p$index"];
				$box = $this->inline_box_type($kind);
				$text .= "  %capture.$index = getelementptr $type, ptr %frame, i32 0, i32 $slot\n"
					. "  %owner.$index = load $box, ptr %p$index\n"
					. "  store $box %owner.$index, ptr %capture.$index\n"
					. "  store $box zeroinitializer, ptr %p$index\n";
				continue;
			}
			if ($kind === 'string' || $kind === 'buffer_record') {
				$slot = $plan->places["p$index"];
				$bytes = $kind === 'string' ? compact_buffer::bytes($this->text_key()) : $plan->buffer_inputs[$index]['bytes'];
				$text .= "  %capture.$index = getelementptr $type, ptr %frame, i32 0, i32 $slot\n"
					. "  call void @llvm.memcpy.p0.p0.i64(ptr %capture.$index, ptr %p$index, i64 $bytes, i1 false)\n"
					. ($kind === 'string'
						? '  call void ' . $this->text_ops() . ".init(ptr %p$index)\n"
						: $this->word_frame_buffer_fields($index, false));
				continue;
			}
			$slot = $plan->places["capture.$index"];
			$capture = $this->word_frame_storage_type($plan->slots[$slot]['kind']);
			$text .= "  %capture.$index = getelementptr $type, ptr %frame, i32 0, i32 $slot\n";
			$text .= "  store $capture %p$index, ptr %capture.$index\n";
		}
		return $text . "  ret ptr %frame\n}\n"
			. "define internal void $name.resume(ptr %frame) {\nentry:\n"
			. $this->word_frame_places();
	}

	/** Dispatch after recomputing entry-dominating aliases for this activation. */
	private function word_frame_dispatch(): string
	{
		$type = $this->word_frame_type();
		$text = "  %task.state = getelementptr $type, ptr %frame, i32 0, i32 6\n"
			. "  %task.active = getelementptr $type, ptr %frame, i32 0, i32 7\n"
			. "  %state = load i32, ptr %task.state\n"
			. "  store i32 0, ptr %task.active\n"
			. "  switch i32 %state, label %task.invalid [i32 0, label %task.start\n";
		foreach ($this->function->task_frame->suspensions as $point) $text .= "    i32 {$point['resume']}, label %task.resume.{$point['resume']}\n";
		return $text . "  ]\ntask.invalid:\n  unreachable\ntask.start:\n";
	}

	/** Project each lowered place once so both resume and retirement borrow the same address. */
	private function word_frame_places(bool $resume = true): string
	{
		$text = '';
		$type = $this->word_frame_type();
		foreach ($this->function->task_frame->places as $name => $index) {
			$text .= "  %$name = getelementptr $type, ptr %frame, i32 0, i32 $index\n";
		}
		foreach ($this->function->task_frame->projections as $projection) $text .= $this->record_projection($projection);
		if (!$resume) return $text;
		if ($this->function->signature->direct_task_staging()) {
			$output = $this->function->signature->record_result ? '%result' : '%out';
			$text .= "  $output = load ptr, ptr %output.slot\n";
			foreach ($this->function->task_frame->output_projections as $projection) $text .= $this->record_projection($projection);
		}
		$plan = $this->function->task_frame;
		foreach ($this->function->signature->inputs as $index => $mode) {
			if (isset($plan->owned_inputs[$index])) continue;
			$slot = $plan->places["capture.$index"];
			$capture = $this->word_frame_storage_type($plan->slots[$slot]['kind']);
			$text .= "  %p$index = load $capture, ptr %capture.$index\n";
		}
		return $text;
	}

	private function word_frame_terminal(): string
	{
		return "  store i32 -1, ptr %task.state\n"
			. "  call void @scpp_r2_word_complete(ptr %frame, i64 %payload, i64 %status)\n"
			. "  ret void\n";
	}

	/** Retire the owned inputs and the guards observed at the published suspension point. */
	private function word_frame_destroy(): string
	{
		$name = $this->function_address($this->function->signature);
		$type = $this->word_frame_type();
		$text = "define internal void $name.destroy(ptr %frame) {\nentry:\n" . $this->word_frame_places(false)
			. "  %task.active = getelementptr $type, ptr %frame, i32 0, i32 7\n"
			. "  %state = load i32, ptr %task.active\n"
			. "  store i32 0, ptr %task.active\n"
			. "  switch i32 %state, label %task.invalid [i32 0, label %task.release\n";
		$cleanup = '';
		foreach ($this->function->task_frame->suspensions as $point) {
			$resume = $point['resume'];
			$text .= "    i32 $resume, label %task.cleanup.$resume\n";
			$cleanup .= "task.cleanup.$resume:\n" . $this->cleanup_actions($point['cleanup']) . "  br label %task.release\n";
		}
		$inputs = '';
		foreach (array_reverse($this->function->task_frame->owned_inputs, true) as $index => $kind) {
			if (in_array($kind, ['shared', 'unique', 'weak'], true)) {
				$inputs .= $this->reset_owner("%p$index", "%release.input.$index", weak: $kind === 'weak');
			} elseif ($kind === 'buffer_record') {
				$inputs .= $this->word_frame_buffer_fields($index, true);
			} elseif (isset(type_registry::BOXED_STORAGE[$kind])) {
				$this->private_boxed_tables();
				$inputs .= "  call void @boxed.reset(ptr %p$index)\n";
			} else {
				$ops = match ($kind) {
					'nullable_string' => $this->nullable_ops($kind),
					'string' => $this->text_ops(),
				};
				$inputs .= "  call void $ops.drop(ptr %p$index)\n";
			}
		}
		return $text . "  ]\ntask.invalid:\n  unreachable\n" . $cleanup
			. "task.release:\n" . $inputs . "  %terminal = getelementptr $type, ptr %frame, i32 0, i32 2\n"
			. "  %failure = load i64, ptr %terminal\n"
			. $this->discard('%failure')
			. "  call void @scpp_r2_word_free(ptr %frame)\n  ret void\n}\n";
	}

	/** Initialize moved-from fields or retire frame-owned fields in reverse declaration order. */
	private function word_frame_buffer_fields(int $index, bool $retire): string
	{
		$fields = $this->function->task_frame->buffer_inputs[$index]['fields'];
		$record = $this->record_type($this->records[$this->function->signature->parameter_types[$index]]);
		$operation = $retire ? 'drop' : 'init';
		$text = '';
		foreach ($retire ? array_reverse($fields, true) : $fields as $field => $key) {
			$place = "%p$index";
			if ($field !== 0) {
				$place = "%capture.$index.field.$field";
				$text .= "  $place = getelementptr $record, ptr %p$index, i32 0, i32 $field\n";
			}
			$text .= '  call void ' . $this->buffer_ops($key) . ".$operation(ptr $place)\n";
		}
		return $text;
	}

	private function word_frame_suspend(scalar_instruction $step, string $schedule): string
	{
		$point = $this->function->task_frame->suspensions[spl_object_id($step)] ?? throw new \LogicException('Missing direct task suspension plan');
		$resume = $point['resume'];
		return "  store i32 $resume, ptr %task.state\n  store i32 $resume, ptr %task.active\n"
			. "  call void $schedule\n  ret void\ntask.resume.$resume:\n";
	}

	private function direct_word_task(scalar_signature $s): bool
	{
		return $s->async && (($s->output === 'i64' && !$s->task_slot)
			|| ($s->direct_task_staging() && ($s->staged_task_scalar || $s->staged_task_record || $s->staged_task_collection || $s->staged_task_owner
				|| in_array($s->output, ['unique', 'string', 'nullable_string', 'ir_bool_text', 'result_int64', 'result_string'], true))));
	}

	/** The wait bridge retires frames before returning its private status 2. */
	private function word_wait_error(string $id, string $state): string
	{
		$this->globals['word.wait.error'] ??= <<<IR
declare hidden i64 @scpp_r2_word_wait_error(i64)
define internal i64 @word.wait.error(i64 %state, i64 %native) {
entry:
  %host.failed = icmp eq i64 %state, 2
  br i1 %host.failed, label %host, label %unchanged
host:
  %error = call i64 @scpp_r2_word_wait_error(i64 %native)
  ret i64 %error
unchanged:
  ret i64 %state
}

IR;
		return "  $id.native = extractvalue {i64, i64} $id, 0\n"
			. "  $id.wait = call i64 @word.wait.error(i64 $state, i64 $id.native)\n";
	}

	/** Resume immediately for a ready timer or schedule the qualified operation with its saved frame. */
	private function word_frame_operation(scalar_instruction $step): string
	{
		if (!$this->requirements->provides(Runtime_Requirements::COOPERATIVE_WORDS)) {
			throw new \LogicException('Unqualified cooperative word operation');
		}
		$this->word_frame_declarations();
		$label = 'word.frame.' . $this->next++;
		if ($step->op === scalar_opcode::timer) {
			$ms = self::operand($step->arguments[0]);
			return "  %$label.ready = call i1 @scpp_r2_word_timer_ready(i64 $ms)\n"
				. "  br i1 %$label.ready, label %$label.continue, label %$label.schedule\n$label.schedule:\n"
				. $this->word_frame_suspend($step, "@scpp_r2_word_timer(ptr %frame, i64 $ms)")
				. "  br label %$label.continue\n$label.continue:\n";
		}
		$s = $step->callee;
		if (!$this->direct_word_task($s) || $step->indirect !== null) {
			throw new \LogicException('Unqualified async word call');
		}
		foreach ($s->owner_payloads as $index => $payload) {
			if ($s->parameter_types[$index] !== 'unique') continue;
			$argument = $step->arguments[$index];
			if (!$argument instanceof scalar_place || $argument->type !== 'unique' || $argument->exact_owner?->direct) {
				throw new \LogicException('Cooperative unique input requires a controlled owner slot');
			}
		}
		$this->imports[$s->link_identity()] = $s;
		$text = "  %$label.child = call " . $this->signature($s, $step->arguments, $step->result) . "\n"
			. "  %$label.alloc.failed = icmp eq ptr %$label.child, null\n"
			. "  br i1 %$label.alloc.failed, label %$label.alloc.fail, label %$label.alloc.ok\n$label.alloc.fail:\n"
			. $this->propagate(self::diagnostic('allocation_failed')) . "$label.alloc.ok:\n";
		$wait = $step->op === scalar_opcode::wait_child;
		$child = "%$label.child";
		if (!$wait) {
			$frame = $this->word_frame_type();
			$slot = $this->function->task_frame->suspensions[spl_object_id($step)]['child'];
			$text .= "  %$label.save = getelementptr $frame, ptr %frame, i32 0, i32 $slot\n"
				. "  store ptr $child, ptr %$label.save\n"
				. $this->word_frame_suspend($step, "@scpp_r2_word_child(ptr $child, ptr %frame)")
				. "  %$label.deliver = getelementptr $frame, ptr %frame, i32 0, i32 $slot\n";
			$child = "%$label.resumed.child";
			$text .= "  $child = load ptr, ptr %$label.deliver\n  store ptr null, ptr %$label.deliver\n";
		}
		$result = "%$label.result";
		$consume = $wait ? '@scpp_r2_word_wait' : '@scpp_r2_word_read';
		$layout = Llvm2_Return::direct(false);
		$state = $layout->state($result);
		$wait_error = $wait ? $this->word_wait_error($result, $state) : '';
		return $text . "  $result = call {i64, i64} $consume(ptr $child)\n"
			. $layout->check($result)
			. "  br i1 $result.failed, label %$label.fail, label %$label.ok\n$label.fail:\n"
			. $wait_error . $this->propagate($wait ? "$result.wait" : $state) . "$label.ok:\n"
			. ($s->direct_task_staging() ? '' : $layout->read($result, $step->result));
	}
}
