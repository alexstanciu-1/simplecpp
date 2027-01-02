<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Invoke a selected callee and publish its result on success.
 * Stage 3 M09 consume the same physical call plan for direct and shared targets.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::CALLS)]
#[Responsibilities(Responsibility::ABI, Responsibility::LLVM_INSTRUCTIONS, Responsibility::LLVM_CONTROL)]
#[MigrationPending('M09')]
trait Llvm2_Calls
{
	/** METHODS */
	/** Stage 3 M09 share argument binding, rollback and result publication for ordinary and generic calls. */
	#[Migrated('M09')]
	#[Action('call')]
	#[Consumes(Contract::PHYSICAL_CALL)]
	#[Produces(Contract::LLVM_IR)]
	private function emit_call(scalar_instruction $step, string $id): string
	{
		$args = $step->arguments;
		$s = $step->callee;
		if (!$step->indirect) $this->imports[$s->link_identity()] = $s;
		$layout = $this->result_layout($s);
		$label = 'call.' . $this->next++;
		$call = "%$label";
		$load = $this->bind_shared_callbacks($s, $args, $label);
		$target = null;
		if ($step->indirect) {
			if ($s->shared) throw new \RuntimeException('runtime_2 shared indirect call');
			if ($step->indirect->type === 'method') {
				$target = "$call.target";
				$load = "  $target = load ptr, ptr %{$step->indirect->name}\n";
			} elseif ($step->indirect->type === 'callback' && $s->synchronous_named_callback) {
				$target = self::operand($step->indirect);
			} else throw new \RuntimeException('runtime_2 unsupported indirect call');
		}
		// The consumer's bounded chain carries constants through forwarded operations.
		$inline = isset($this->inline_calls[spl_object_id($this->function)][spl_object_id($s)])
			? ' alwaysinline' : '';
		$out = $step->result;
		$publish = '';
		$word_result = $s->result_transport === physical_result_transport::compact_word;
		if ($s->result_transport === physical_result_transport::compact_indirect) {
			$out = "$label.payload";
			$type = $this->indirect_result_type($s->output);
			$load .= "  %$out = getelementptr $type, ptr $id, i32 0, i32 1\n";
			$publish = "  store i64 $call, ptr $id\n";
		} elseif ($word_result) {
			$publish = "  store {i64, i64} $call, ptr $id\n";
		}
		$rollback = '';
		$staged = $this->function->scratch_frame->slots[$out][2] ?? false;
		if ($staged !== isset($this->function->staged_storage[$out])) throw new \LogicException('Stale call scratch reservation');
		if ($staged) {
			if (!$s->shared || $s->output !== 'element' || $s->void || $target !== null) {
				throw new \LogicException('Unqualified shared scratch call result');
			}
			$stage = $this->scratch_storage();
			$load .= $this->acquire_scratch($id, $stage);
			$rollback = "  call void $stage.release(ptr $id, i1 $id.stack)\n";
		}
		return $load . "  $call = call " . $this->signature($s, $args, $out, $target) . "$inline\n" . $layout->check($call)
			. "  br i1 $call.failed, label %$label.fail, label %$label.ok\n$label.fail:\n"
			. $rollback . $this->propagate($layout->state($call)) . "$label.ok:\n" . $publish . ($word_result ? '' : $layout->read($call, $step->result));
	}
}
