<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Capture scalar values and guard acquired owners in the region that uses them.
 * Stage 3: produce one immutable word from direct or projected storage before evaluating the next operand.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXPRESSIONS)]
#[Responsibilities(Responsibility::PHYSICAL_RESOLUTION, Responsibility::REPRESENTATIONS, Responsibility::LIFETIME)]
#[MigrationPending('M06')]
trait Lowered_Physical_Value
{
	/** Immediates and previously captured words need no further instruction. */
	private function read_word(int|string|scalar_place $value /** int64|string|scalar_place */): int|string /** int64|string */
	{
		return $value instanceof scalar_place ? $this->function->load($value) : $value;
	}

	/**
	 * Detach the result before the scope retires its receiver and argument snapshots.
	 * @param \Closure(): (int|string|scalar_place) $read
	 */
	private function scoped_word(\Closure $read, string $storage = 'i64'): string
	{
		$result = $this->function->place($storage);
		$this->scoped(fn() => $this->function->store($result, $this->read_word($read())));
		return $this->function->load($result);
	}

	/** Arm cleanup after acquisition and before checking presence or projecting the payload. */
	private function guard_owner_slot(scalar_place $slot): void
	{
		$kind = builtin_drop::from($slot->type);
		if (!$kind->is_owner()) {
			throw new \LogicException('Expected an initialized owner slot');
		}
		$this->function->instructions[] = new lowered_cleanup_local($kind, $slot);
		++$this->next_guard;
	}

	/** Hold a weak target through this visit or lookup. The caller handles expiry on its own branch. */
	private function lock_weak_slot(scalar_place $weak): scalar_place
	{
		$slot = $this->function->place('shared');
		$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::lock, $weak, null, true);
		$this->guard_owner_slot($slot);
		return $slot;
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
