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
		if (($fn->signature->shared || $fn->lexical_storage) && $frame->reserved > Generic_Capabilities::FRAME_BYTES && !$frame->offsets) {
			throw new \LogicException('Unqualified shared scratch frame');
		}
		$text = $this->staged_scratch($frame);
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
			$text .= $frame->offsets
				? "  $base = getelementptr i8, ptr %frame.fixed, i64 {$frame->offsets[$backing]}\n"
				: "  $base = alloca i8, i64 $width, align 8\n";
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

	/** Reserve aligned offsets once. Bounded descriptor widths make every padded prefix sum representable. */
	private function staged_scratch(scratch_frame $frame): string
	{
		$prefix = $frame->offsets ? $frame->reserved : 0;
		if (!$frame->stages) {
			if (!$prefix) return '';
			$allocate = $this->external('allocate');
			return "  %frame.fixed = call $allocate(i64 $prefix)\n"
				. "  %frame.ready = icmp ne ptr %frame.fixed, null\n" . $this->guard('%frame.ready', 'allocation_failed');
		}
		$limit = intdiv(PHP_INT_MAX - $prefix, count($frame->stages)) & -8;
		$budget = Generic_Capabilities::FRAME_BYTES - $frame->reserved;
		$text = '';
		$total = (string)$prefix;
		$valid = 'true';
		$widths = [];
		foreach ($frame->stages as $backing => $members) {
			$base = "%frame.$backing";
			$width = '0';
			foreach (array_unique($members) as $name => $descriptor) {
				if (!isset($widths[$descriptor])) {
					$input = "%$name.width";
					$text .= "  $input = load i64, ptr %$descriptor, align 8\n"
						. "  $input.fits = icmp ule i64 $input, $limit\n"
						. "  $input.valid = and i1 $valid, $input.fits\n";
					$valid = "$input.valid";
					$widths[$descriptor] = $input;
				}
				$input = $widths[$descriptor];
				if ($width === '0') $width = $input;
				else {
					$text .= "  %$name.wider = icmp ugt i64 $input, $width\n"
						. "  %$name.max = select i1 %$name.wider, i64 $input, i64 $width\n";
					$width = "%$name.max";
				}
			}
			foreach ($members as $name => $descriptor) {
				if (!$frame->staged($name) || $frame->slots[$name][0] !== $descriptor)
					throw new \LogicException("Stale staged descriptor $name");
				$text .= "  %$name.offset = add i64 $total, 0\n";
			}
			$text .= "  $base.padded = add i64 $width, 7\n"
				. "  $base.aligned = and i64 $base.padded, -8\n"
				. "  $base.end = add i64 $total, $base.aligned\n";
			$total = "$base.end";
		}
		$text .= "  %frame.bytes = select i1 $valid, i64 $total, i64 0\n";
		if ($prefix) {
			$stage = $this->scratch_storage();
			return $text . "  %frame.owner = alloca ptr, align 8\n  store ptr null, ptr %frame.owner\n"
				. "  %frame.fixed = call ptr $stage(ptr %frame.owner, i64 %frame.bytes, i64 0)\n"
				. "  %frame.ready = icmp ne ptr %frame.fixed, null\n" . $this->guard('%frame.ready', 'allocation_failed');
		}
		return $text . "  %frame.stack = icmp ule i64 %frame.bytes, $budget\n"
			. "  %frame.local = select i1 %frame.stack, i64 %frame.bytes, i64 0\n"
			. "  %frame.backing = alloca i8, i64 %frame.local, align 8\n"
			. "  %frame.initial = select i1 %frame.stack, ptr %frame.backing, ptr null\n"
			. "  %frame.owner = alloca ptr, align 8\n  store ptr %frame.initial, ptr %frame.owner\n";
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
			|| (($to !== $from) && $frame && $frame->backing($to) === $frame->backing($from))) {
			throw new \LogicException('Aliased descriptor commit storage');
		}
	}
}
