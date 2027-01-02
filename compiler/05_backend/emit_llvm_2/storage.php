<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Encode prequalified scratch reservations and validate their member identities.
 * Stage 3 M08 take physical scratch extents from lowering for both conventions.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::STORAGE)]
#[Responsibilities(Responsibility::LLVM_TYPES, Responsibility::LLVM_INSTRUCTIONS)]
#[MigrationPending('M08')]
trait Llvm2_Storage
{
	/** METHODS */
	/** Emit each planned allocation once, then alias its lifetime-disjoint members. */
	#[Migrated('M08')]
	#[Action('reusable_scratch')]
	#[Consumes(Contract::PHYSICAL_DESTINATION)]
	#[Produces(Contract::LLVM_IR)]
	private function reusable_scratch(scalar_function $fn, scratch_frame $frame): string
	{
		if (($fn->signature->shared || $fn->lexical_storage) && $frame->reserved > Generic_Capabilities::FRAME_BYTES) {
			throw new \LogicException('Unqualified shared scratch frame');
		}
		$text = '';
		$remaining = $frame->reused;
		foreach ($frame->groups as $backing => [$widths, $members]) {
			if ((count($members) < 2) || !$widths) {
				throw new \LogicException("Invalid scratch group $backing");
			}
			$base = "%scratch.$backing";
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
			foreach ($members as $name => $descriptor) {
				if (($fn->scratch_backing[$name] ?? null) !== $backing || ($remaining[$name] ?? null) !== $backing
					|| !isset($fn->forwarded_storage[$name]) || ($fn->forwarded_storage[$name] !== $descriptor)
					|| isset($fn->staged_storage[$name]) || isset($fn->projected_storage[$name]) || isset($frame->slots[$name])) {
					throw new \LogicException("Stale scratch backing $name");
				}
				unset($remaining[$name]);
				$text .= "  %$name = getelementptr i8, ptr $base, i64 0\n";
			}
		}
		if ($remaining) {
			throw new \LogicException('Unbound reusable scratch slot');
		}
		return $text;
	}

	/** The final frame must still contain the independent reservation selected at acquisition. */
	private function verify_acquisition(scalar_place $place, bool $staged): void
	{
		if ($staged !== ($this->function->scratch_frame?->staged($place->name) ?? false)) {
			throw new \LogicException('Stale element scratch reservation');
		}
	}

	/** A consuming commit requires independent storage. Borrowed replacements may alias their destination. */
	private static function require_independent_commit(?scratch_frame $frame, scalar_place $target, scalar_place $source): void
	{
		$to = ($target->aggregate ?? $target)->name;
		$from = ($source->aggregate ?? $source)->name;
		if (($target->name === $source->name) || ($target->name === $from) || ($source->name === $to)
			|| (($to !== $from) && isset($frame->reused[$to]) && ($frame->reused[$to] === ($frame->reused[$from] ?? null)))) {
			throw new \LogicException('Aliased descriptor commit storage');
		}
	}
}
