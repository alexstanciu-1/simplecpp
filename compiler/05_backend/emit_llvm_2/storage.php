<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Account for backing reservations before allocating scratch.
 * Stage 3 M08 take physical scratch extents from lowering for both conventions.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::STORAGE)]
#[Responsibilities(Responsibility::LLVM_TYPES, Responsibility::LLVM_INSTRUCTIONS)]
#[MigrationPending('M08')]
trait Llvm2_Storage
{
	/** METHODS */
	/**
	 * Reserve each qualified backing at the widest member's physical size.
	 * @param array<int|string,int> $remaining
	 * @return array{string,array<string,true>,int}
	 * Stage 3 M08 share physical backing limits across ordinary and generic reservations.
	 */
	#[Action('reusable_scratch')]
	#[Consumes(Contract::PHYSICAL_DESTINATION)]
	#[Produces(Contract::LLVM_IR)]
	private function reusable_scratch(scalar_function $fn, array &$remaining): array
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
		$text = '';
		$reused = [];
		$reserved = 0;
		foreach ($groups as $backing => $members) {
			if (count($members) < 2) continue;
			$base = "%scratch.$backing";
			$widths = array_unique(array_column($members, 0));
			$width = in_array(null, $widths, true) ? (string)Generic_Capabilities::SLOT_BYTES : '0';
			foreach ($widths as $i => $descriptor) {
				if ($descriptor === null) continue;
				$id = "$base.$i";
				$text .= "  $id.width = load i64, ptr %$descriptor, align 8\n";
				if ($width === '0') $width = "$id.width";
				else {
					$text .= "  $id.wider = icmp ugt i64 $id.width, $width\n"
						. "  $id.max = select i1 $id.wider, i64 $id.width, i64 $width\n";
					$width = "$id.max";
				}
			}
			$text .= "  $base = alloca i8, i64 $width, align 8\n";
			foreach ($members as $name => $_) {
				$text .= "  %$name = getelementptr i8, ptr $base, i64 0\n";
				$reused[$name] = true;
			}
			$charges = [];
			foreach ($members as [, $limit, $descriptor]) {
				$charges[$descriptor ?? ''] ??= self::backing_charge($record, $remaining, $descriptor, $limit);
			}
			$reserved += max($charges);
		}
		return [$text, $reused, $reserved];
	}

	/**
	 * Debit a descriptor at most once per backing. The joint portion is already
	 * bounded for every binding. Any excess occurrence pays its full independent limit.
	 * @param array<int|string,int> $remaining
	 * Stage 3 M08 debit ordinary and generic backing budgets once per binding.
	 */
	#[Action('backing_charge')]
	#[Consumes(Contract::PHYSICAL_DESTINATION)]
	#[Produces(Contract::LLVM_IR)]
	private static function backing_charge(?record_projection $record, array &$remaining, ?string $descriptor, int $limit): int
	{
		if ($remaining && $descriptor !== null && ($provider = $record->providers[$descriptor] ?? null)
			&& ($remaining[$provider->slot] ?? 0) > 0) {
			--$remaining[$provider->slot];
			return 0;
		}
		return $limit;
	}
}
