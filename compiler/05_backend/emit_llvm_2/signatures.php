<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Spell declaration, definition and invocation signatures.
 * Stage 3 M05 consume settled parameter and result layouts for both conventions.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::FUNCTIONS)]
#[Responsibilities(Responsibility::ABI, Responsibility::LLVM_TYPES)]
#[MigrationPending('M05')]
trait Llvm2_Signatures
{
	/** METHODS */
	/**
	 * Direct inline records carry their actual LLVM type beside the ordinary failure word.
	 * Stage 3 M05 bind ordinary and generic return carriers from the physical signature.
	 */
	#[Action('result_layout')]
	#[Consumes(Contract::PHYSICAL_SIGNATURE)]
	#[Produces(Contract::LLVM_IR)]
	private function result_layout(scalar_signature $s): Llvm2_Return
	{
		$layout = $this->records[$s->output] ?? null;
		$direct = $layout && !$s->record_result && !$s->uses_element_result() && $s->return_origin === null;
		return Llvm2_Return::layout($s, $direct ? $this->record_type($layout) : null);
	}


	/**
	 * Share one ABI between declarations, definitions and calls.
	 * @param list<int|string|scalar_place>|null $arguments
	 * Stage 3 M05 use one argument order for ordinary and generic ABI plans.
	 */
	#[Action('signature')]
	#[Consumes(Contract::PHYSICAL_SIGNATURE)]
	#[Produces(Contract::LLVM_IR)]
	private function signature(scalar_signature $s, ?array $arguments = null, string $out = 'out', ?string $target = null): string
	{
		if ($s->shared) return $this->shared_signature($s, $arguments, $out);
		foreach ($s->buffers as $key) $this->buffer_type($key);
		if ($s->name === '@entry') return 'i32 @main(i32 %argc, ptr %argv)';
		if ($s->output === 'cursor_frame') $this->cursor_frame($s->cursor_output);
		$layout = $this->result_layout($s);
		$type = $s->async ? 'ptr' : $layout->type();
		if ($s->record_result && $arguments === null) $out = 'result';
		$indirect = $layout->indirect || $s->direct_task_staging();
		if ($indirect && $out === '') throw new \RuntimeException('runtime_2 missing indirect storage');
		$args = $indirect ? ["ptr %$out"] : [];
		foreach ($s->inputs as $i => $kind) {
			$slot = $s->parameter_types[$i] ?? 'i64';
			$transport = match ($kind) {
				'value' => match (true) {
					isset($s->root_exception_inputs[$i]), isset($s->derived_exception_inputs[$i]) => 'ptr',
					isset($s->callbacks[$i]), isset($s->owner_payloads[$i]), $slot === 'string', $s->caller_vector_segment && $slot === 'segment' => 'ptr',
					isset($this->records[$slot]) => $this->record_type($this->records[$slot]),
					default => 'i64',
				},
				// Lowering owns acquisition and cleanup of a snapshot before transport.
				'place', 'view', 'snapshot' => 'ptr',
				default => throw new \RuntimeException("runtime_2 missing parameter transport $kind"),
			};
			$value = $arguments === null ? null : $arguments[$i];
			if ($slot === 'cursor_frame') {
				$producer = $s->cursor_inputs[$i] ?? null;
				$this->cursor_frame($producer);
				if ($arguments !== null && (!$value instanceof scalar_place || $value->cursor_producer !== $producer)) {
					throw new \LogicException('Mismatched cursor input plan');
				}
			}
			$operand = $value === null ? "%p$i" : $this->argument_operand($value);
			$args[] = $transport . ' ' . $operand;
		}
		$target ??= $this->function_address($s);
		return "$type $target(" . implode(', ', $args) . ')';
	}
}
