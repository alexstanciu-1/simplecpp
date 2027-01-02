<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Identify guarded non-escaping copies eligible for scratch reuse.
 * Stage 3: retain the acquisition and guard proof for ordinary and projected slots.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::STORAGE)]
#[Responsibilities(Responsibility::RESOURCES, Responsibility::LIFETIME)]
#[MigrationPending('M08')]
trait Lowering_Scratch
{
	/** A reservation precedes construction. The cleanup guard follows successful delivery. */
	public function reserve_staged_storage(scalar_place $slot): void
	{
		if (!$this->independent_scratch($slot) || isset($this->scoped_scratch[$slot->name]) || isset($this->staged_storage[$slot->name])) {
			throw new \LogicException('Invalid staged scratch reservation');
		}
		$this->staged_storage[$slot->name] = true;
	}

	/** A staged reservation and a reusable guard both require a fresh, independent element. */
	private function independent_scratch(scalar_place $slot): bool
	{
		$name = $slot->name;
		return $slot->type === 'element' && $this->scratch_frame === null && isset($this->forwarded_storage[$name])
			&& !isset($this->scratch_backing[$name]) && !isset($this->projected_storage[$name]);
	}

	/**
	 * Only a single non-escaping copy can reuse storage from a retired guard.
	 * Stage 3: apply the same non-escape proof before sharing ordinary or projected storage.
	 */
	#[Migrated('M08')]
	#[Action('scratch_reuse')]
	#[Consumes(Contract::PHYSICAL_PLAN)]
	#[Produces(Contract::PHYSICAL_PLAN)]
	public function allow_scratch_reuse(scalar_place $slot): void
	{
		$last = array_key_last($this->instructions);
		$guard = $this->instructions[$last] ?? null;
		$copy = $this->instructions[$last - 1] ?? null;
		if ($guard instanceof lowered_cleanup_local && $guard->receiver === $slot
			&& $copy instanceof lowered_element && $copy->binding?->operation === physical_operation::acquire
			&& $copy->binding->primitive === element_action::copy && $copy->to === $slot
			&& $this->independent_scratch($slot) && $guard->destructor instanceof lowered_descriptor_drop
			&& $guard->destructor->descriptor === $this->forwarded_storage[$slot->name]) {
			$this->scoped_scratch[$slot->name] = $guard;
		}
	}

	/** @param string[] $assignments Reusable backing names by guarded slot. */
	public function publish_scratch(array $assignments /** array<string,string> */): void
	{
		foreach ($assignments as $name => $backing) {
			if (!isset($this->scoped_scratch[$name], $this->scoped_scratch[$backing])
				|| ($assignments[$backing] ?? null) !== $backing || !$this->independent_scratch($this->scoped_scratch[$name]->receiver)) {
				throw new \LogicException('Unqualified scratch assignment');
			}
		}
		$this->scratch_backing += $assignments;
	}
}
