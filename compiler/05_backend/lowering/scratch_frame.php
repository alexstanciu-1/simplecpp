<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Physical scratch reservations for a completed body. Dynamic widths retain the original descriptor indices. */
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
	/** @var array<string,array<string,string>> Dynamic backing to guarded members and their width descriptors. */
	public private(set) array $stages;
	/** @var array<string,string> Reverse map for constant-time commit alias verification. */
	private array $stage_backing = [];
	/** @var array<string,int> Offsets in the fixed prefix when independent reservations alone require heap storage. */
	public private(set) array $offsets /** array<string,int> */;
	/** Independent bytes outside the dynamic part of the frame. */
	public private(set) int $reserved /** uint64 */;

	/** CONSTRUCTOR */
	/**
	 * @param array[] $groups
	 * @param string[] $reused
	 * @param array[] $slots
	 * @param array[] $stages
	 * @param array<string,int> $offsets
	 */
	public function __construct(array $groups /** array<string,array{array<int,?string>,array<string,string>}> */,
		array $reused /** array<string,string> */, array $slots /** array<string,array{?string,int,bool,bool}> */, int $reserved /** uint64 */,
		array $stages /** array<string,array<string,string>> */ = [], array $offsets /** array<string,int> */ = [])
	{
		$this->groups = $groups;
		$this->reused = $reused;
		$this->slots = $slots;
		$this->reserved = $reserved;
		$this->stages = $stages;
		$this->offsets = $offsets;
		foreach ($stages as $backing => $members) {
			if (!$members || isset($groups[$backing])) throw new \LogicException("Invalid staged backing $backing");
			foreach ($members as $slot => $descriptor) {
				if (!$this->staged($slot) || $slots[$slot][0] !== $descriptor || isset($this->stage_backing[$slot]) || isset($reused[$slot]))
					throw new \LogicException("Invalid staged descriptor $slot");
				$this->stage_backing[$slot] = $backing;
			}
		}
	}

	/** METHODS */
	/** Staged values acquire a frame address immediately before their producer runs. */
	public function staged(string $name): bool
	{
		return $this->slots[$name][2] ?? false;
	}

	/** A guarded member can share a retired backing, but never a consuming commit. */
	public function backing(string $name): string
	{
		if (!$this->staged($name)) return $this->reused[$name] ?? $name;
		return $this->stage_backing[$name] ?? throw new \LogicException("Unplanned staged scratch slot $name");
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
		if ($record?->staged_iteration) {
			$count = count($fn->staged_storage);
			if ($count !== 4 || $count > $record->scratch_places) throw new \LogicException('Unqualified shared iteration scratch');
		}
		$stages = [];
		foreach ($fn->task_frame === null ? $fn->places : [] as $place) {
			$name = $place->name;
			if ($place->type !== 'element' || isset($reused[$name]) || isset($fn->projected_storage[$name])) continue;
			$id = $fn->forwarded_storage[$name] ?? null;
			$staged = isset($fn->staged_storage[$name]);
			$limit = $fn->scratch_bytes($id);
			$limit = max(Generic_Capabilities::SLOT_BYTES, $limit);
			$dynamic = $limit > Generic_Capabilities::SLOT_BYTES;
			if (($dynamic || $staged) && $id === null) throw new \LogicException("Missing scratch descriptor $name");
			$slots[$name] = [$id, $limit, $staged, $dynamic];
			if ($staged) {
				$backing = $fn->scratch_backing[$name] ?? $name;
				$stages[$backing][$name] = $id;
			} else $reserved += self::backing_charge($record, $remaining, $id, $limit);
		}
		if (array_diff_key($fn->staged_storage, $slots)) throw new \LogicException('Unpublished staged scratch reservation');
		// A normalized Integer can use a fixed place instead of a descriptor.
		// Only consumed multiplicities draw on the binding's joint allowance.
		if ($record && $remaining !== $record->joint)
			$reserved += $record->joint_bytes - array_sum($remaining) * Generic_Capabilities::SLOT_BYTES;
		$offsets = [];
		if ($record && $reserved > Generic_Capabilities::FRAME_BYTES) {
			// Fixed moves are not acquisition sites. Bind all their addresses at entry, before any move or unwind.
			$offset = 0;
			foreach ($groups as $name => [$widths]) {
				$width = Generic_Capabilities::SLOT_BYTES;
				foreach ($widths as $descriptor) $width = max($width, $fn->scratch_bytes($descriptor));
				$offsets[$name] = $offset;
				$offset += $width;
			}
			foreach ($slots as $name => [, $limit, $staged]) {
				if ($staged) continue;
				$offsets[$name] = $offset;
				$offset += $limit;
			}
			if ($offset !== $reserved) throw new \LogicException('Unbalanced fixed scratch layout');
		} elseif (($plan || $fn->lexical_storage) && $reserved > Generic_Capabilities::FRAME_BYTES) {
			throw new \LogicException("Internal shared scratch plan mismatch in {$fn->signature->name}: "
				. "lowered backing requires $reserved bytes, budget " . Generic_Capabilities::FRAME_BYTES
				. " bytes after cleanup-region reuse");
		}
		return new scratch_frame($groups, $reused, $slots, $reserved, $stages, $offsets);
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
