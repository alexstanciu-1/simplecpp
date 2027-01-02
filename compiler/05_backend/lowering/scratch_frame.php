<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Physical stack reservations for a completed body. Dynamic widths retain the original descriptor indices. */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::STORAGE)]
#[Responsibilities(Responsibility::RESOURCES, Responsibility::STORAGE)]
#[MigrationPending('M08')]
final class scratch_frame
{
	/** PROPERTIES */
	/** @var array[] Distinct width sources and member descriptors for each reused allocation. */
	public private(set) array $groups /** array<string,array{array<int,?string>,array<string,string>}> */;
	/** @var string[] Slot to shared backing. */
	public private(set) array $reused /** array<string,string> */;
	/** @var array[] Descriptor, upper bound, staged overflow and variable width by independent slot. */
	public private(set) array $slots /** array<string,array{?string,int,bool,bool}> */;
	public private(set) int $reserved /** uint64 */;

	/** CONSTRUCTOR */
	/**
	 * @param array[] $groups
	 * @param string[] $reused
	 * @param array[] $slots
	 */
	public function __construct(array $groups /** array<string,array{array<int,?string>,array<string,string>}> */,
		array $reused /** array<string,string> */, array $slots /** array<string,array{?string,int,bool,bool}> */, int $reserved /** uint64 */)
	{
		$this->groups = $groups;
		$this->reused = $reused;
		$this->slots = $slots;
		$this->reserved = $reserved;
	}

	/** METHODS */
	/** Only an independent reservation may need rollback before its value is initialized. */
	public function staged(string $name): bool
	{
		return $this->slots[$name][2] ?? false;
	}
}

/** Size each distinct backing after cleanup has proved disjoint lifetimes. */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::STORAGE)]
#[Responsibilities(Responsibility::RESOURCES, Responsibility::STORAGE)]
#[MigrationPending('M08')]
final class Scratch_Planning
{
	/** Joint limits charge the widest simultaneously live bindings once, including lexical captures. */
	#[Migrated('M08')]
	#[Action('plan_scratch_frame')]
	#[Consumes(Contract::PHYSICAL_PLAN)]
	#[Produces(Contract::PHYSICAL_PLAN)]
	public static function frame(scalar_function $fn): scratch_frame
	{
		$plan = $fn->signature->shared;
		$record = $plan?->record;
		$remaining = $record?->joint ?? [];
		$reserved = 0;
		$groups = $reused = $slots = [];
		foreach (self::groups($fn) as $backing => $members) {
			if (count($members) < 2) continue;
			$charges = $descriptors = [];
			foreach ($members as $name => [, $limit, $descriptor]) {
				$charges[$descriptor] ??= self::backing_charge($record, $remaining, $descriptor, $limit);
				$reused[$name] = $backing;
				$descriptors[$name] = $descriptor;
			}
			$reserved += max($charges);
			$groups[$backing] = [array_unique(array_column($members, 0)), $descriptors];
		}
		$iteration_limit = null;
		if ($record?->staged_iteration) {
			$count = count($fn->staged_storage);
			if ($count !== 4 || $count > $record->scratch_places) throw new \LogicException('Unqualified shared iteration scratch');
			$fixed = ($record->scratch_places - $count) * Generic_Capabilities::SLOT_BYTES;
			$iteration_limit = intdiv(Generic_Capabilities::FRAME_BYTES - $fixed, $count) & -8;
		}
		foreach ($fn->task_frame === null ? $fn->places : [] as $place) {
			$name = $place->name;
			if ($place->type !== 'element' || isset($reused[$name]) || isset($fn->projected_storage[$name])) continue;
			$id = $fn->forwarded_storage[$name] ?? null;
			$staged = isset($fn->staged_storage[$name]);
			$limit = $staged && $iteration_limit !== null ? $iteration_limit : $fn->scratch_bytes($id);
			$limit = max(Generic_Capabilities::SLOT_BYTES, $limit);
			$dynamic = $limit > Generic_Capabilities::SLOT_BYTES;
			if (($dynamic || $staged) && $id === null) throw new \LogicException("Missing scratch descriptor $name");
			$slots[$name] = [$id, $limit, $staged, $dynamic];
			$reserved += self::backing_charge($record, $remaining, $id, $limit);
		}
		if (array_diff_key($fn->staged_storage, $slots)) throw new \LogicException('Unpublished staged scratch reservation');
		// A normalized Integer can use a fixed place instead of a descriptor.
		// Only consumed multiplicities draw on the binding's joint allowance.
		if ($record && $remaining !== $record->joint)
			$reserved += $record->joint_bytes - array_sum($remaining) * Generic_Capabilities::SLOT_BYTES;
		if (($plan || $fn->lexical_storage) && $reserved > Generic_Capabilities::FRAME_BYTES) {
			throw new \LogicException("Internal shared scratch plan mismatch in {$fn->signature->name}: "
				. "lowered backing requires $reserved bytes, budget " . Generic_Capabilities::FRAME_BYTES
				. " bytes after cleanup-region reuse");
		}
		return new scratch_frame($groups, $reused, $slots, $reserved);
	}

	/** @return array<string,array<string,array{?string,int,string}>> */
	private static function groups(scalar_function $fn): array
	{
		$groups = [];
		$record = $fn->signature->shared?->record;
		foreach ($fn->scratch_backing as $name => $backing) {
			$descriptor = $fn->forwarded_storage[$name] ?? null;
			if (!$record || $descriptor === null || isset($fn->staged_storage[$name])) continue;
			$limit = $fn->scratch_bytes($descriptor);
			$groups[$backing][$name] = [$limit > Generic_Capabilities::SLOT_BYTES ? $descriptor : null,
				max(Generic_Capabilities::SLOT_BYTES, $limit), $descriptor];
		}
		return $groups;
	}

	/**
	 * Debit a descriptor at most once per backing. The joint portion is already
	 * bounded for every binding. Any excess occurrence pays its full independent limit.
	 * @param array<int|string,int> $remaining
	 * Stage 3 M08 debit ordinary and generic backing budgets once per binding.
	 */
	#[Migrated('M08')]
	#[Action('backing_charge')]
	#[Consumes(Contract::PHYSICAL_PLAN)]
	#[Produces(Contract::PHYSICAL_PLAN)]
	private static function backing_charge(?record_projection $record, array &$remaining, ?string $descriptor, int $limit /** uint32 */): int /** uint32 */
	{
		if ($remaining && $descriptor !== null && ($provider = $record->providers[$descriptor] ?? null)
			&& ($remaining[$provider->slot] ?? 0) > 0) {
			--$remaining[$provider->slot];
			return 0;
		}
		return $limit;
	}
}
