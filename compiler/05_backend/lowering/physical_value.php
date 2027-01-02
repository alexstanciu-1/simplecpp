<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Capture a scalar at its use site. The caller retains borrowed storage and guards any acquisition.
 * Stage 3: produce one immutable word from direct or projected storage before evaluating the next operand.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXPRESSIONS)]
#[Responsibilities(Responsibility::PHYSICAL_RESOLUTION, Responsibility::REPRESENTATIONS)]
#[MigrationPending('M06')]
trait Lowered_Physical_Value
{
	/** Immediates and previously captured words need no further instruction. */
	private function read_word(int|string|scalar_place $value /** int64|string|scalar_place */): int|string /** int64|string */
	{
		return $value instanceof scalar_place ? $this->function->load($value) : $value;
	}

	/** Fixed fields have a known representation. An Integer parameter supplies its own widening descriptor. */
	private function element_load(scalar_place $source, value_kind|lowered_descriptor|string $representation): string
	{
		if ($representation instanceof value_kind) {
			if ($source->type === 'i64') return $this->function->load($source);
			$action = match ($representation) {
				value_kind::boolean => element_action::flag,
				value_kind::integer => element_action::word,
				default => throw new \LogicException('Expected a fixed word field'),
			};
			$word = $this->function->place();
			$this->function->instructions[] = new lowered_element($action, $word, $source);
		} else {
			$word = $this->function->place();
			$this->function->instructions[] = new lowered_element(element_action::widen, $word, $source, $representation);
		}
		return $this->function->load($word);
	}
}
