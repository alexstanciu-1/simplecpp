<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Confine Linux calendar and clock objects to private provider boundaries. */
trait Llvm2_Datetime
{
	private function datetime_utc_calendar(lowered_runtime_call $step, string $id): string
	{
		$result = $step->result;
		if (count($step->arguments) !== 7 || $result?->type !== 'i64'
			|| ($step->declaration[0] ?? null) !== 'datetime-utc-calendar'
			|| $step->arguments[0]->kind !== 'int') {
			throw new \LogicException('Unqualified Runtime 2 UTC calendar call');
		}
		$args = ['i64 ' . self::operand($step->arguments[0]->value)];
		foreach (array_slice($step->arguments, 1) as $argument) {
			$place = $argument->value;
			if ($argument->kind !== 'int_ref' || !$place instanceof scalar_place || $place->type !== 'i64') {
				throw new \LogicException('Unqualified Runtime 2 UTC calendar component');
			}
			$args[] = 'ptr ' . self::operand($place);
		}
		if (!isset($this->globals['datetime.utc_calendar'])) $this->datetime_utc_calendar_helper();
		$input = implode(', ', $args);
		$output = self::operand($result);
		return "  $id = call i1 @datetime.utc_calendar($input)\n"
			. "  $id.word = zext i1 $id to i64\n  store i64 $id.word, ptr $output\n";
	}

	private function datetime_utc_calendar_helper(): void
	{
		$layout = Llvm2_Target::datetime_utc();
		$host = $this->external('datetime_gmtime_r');
		$parameters = ['i64 %seconds'];
		$read = '';
		foreach ($layout['tm_offsets'] as $name => $offset) {
			$parameters[] = "ptr %$name";
			$read .= "  %$name.addr = getelementptr inbounds i8, ptr %calendar, i64 $offset\n"
				. "  %$name.int = load i32, ptr %$name.addr, align 4\n"
				. "  %$name.word = sext i32 %$name.int to i64\n"
				. "  store i64 %$name.word, ptr %$name\n";
		}
		$arguments = implode(', ', $parameters);
		$this->globals['datetime.utc_calendar'] = <<<IR
define internal i1 @datetime.utc_calendar($arguments) {
entry:
  %seconds.input = alloca i64, align {$layout['time_t_alignment']}
  %calendar = alloca [{$layout['tm_bytes']} x i8], align {$layout['tm_alignment']}
  store i64 %seconds, ptr %seconds.input, align {$layout['time_t_alignment']}
  %converted = call $host(ptr %seconds.input, ptr %calendar)
  %available = icmp ne ptr %converted, null
  br i1 %available, label %success, label %failure
success:
{$read}  ret i1 true
failure:
  ret i1 false
}

IR;
	}

	private function datetime_clock(lowered_runtime_call $step, string $id): string
	{
		$layout = Llvm2_Target::datetime_clock();
		[$clock, $units, $divisor, $floor, $unsigned] = match ($step->operation) {
			'datetime.clock.now_unix_seconds' => [$layout['realtime'], 1, 1000000000, 1, 0],
			'datetime.clock.now_unix_millis' => [$layout['realtime'], 1000, 1000000, 0, 0],
			'datetime.clock.monotonic_millis' => [$layout['monotonic'], 1000, 1000000, 0, 0],
			'datetime.clock.monotonic_micros' => [$layout['monotonic'], 1000000, 1000, 0, 1],
			'datetime.clock.monotonic_nanos' => [$layout['monotonic'], 1000000000, 1, 0, 1],
			default => throw new \LogicException('Unknown Runtime 2 clock operation'),
		};
		$argument = $step->arguments[0] ?? null;
		$status = $argument?->value;
		$result = $step->result;
		if (count($step->arguments) !== 1 || $argument?->kind !== 'int_ref' || !$status instanceof scalar_place
			|| $status->type !== 'i64' || $result?->type !== ($unsigned ? 'u64' : 'i64')) {
			throw new \LogicException('Unqualified Runtime 2 clock call');
		}
		if (!isset($this->globals['datetime.clock'])) $this->datetime_clock_helper($layout);
		$state = self::operand($status);
		$output = self::operand($result);
		return "  $id = call i64 @datetime.clock(i32 $clock, i64 $units, i64 $divisor, i1 $floor, i1 $unsigned, ptr $state)\n"
			. "  store i64 $id, ptr $output\n";
	}

	/** One clock sample, followed by checked conversion from normalized seconds and nanoseconds. */
	private function datetime_clock_helper(array $layout): void
	{
		$host = $this->external('datetime_clock_gettime');
		$this->globals['datetime.clock'] = <<<IR
define internal i64 @datetime.clock(i32 %clock, i64 %units, i64 %divisor, i1 %floor, i1 %unsigned, ptr %status) {
entry:
  %sample = alloca [{$layout['timespec_bytes']} x i8], align {$layout['timespec_alignment']}
  %read = call $host(i32 %clock, ptr %sample)
  %ready = icmp eq i32 %read, 0
  br i1 %ready, label %component, label %failure
component:
  %seconds.addr = getelementptr inbounds i8, ptr %sample, i64 {$layout['seconds_offset']}
  %seconds = load i64, ptr %seconds.addr, align 8
  %nanos.addr = getelementptr inbounds i8, ptr %sample, i64 {$layout['nanos_offset']}
  %nanos = load i64, ptr %nanos.addr, align 8
  %normal = icmp ult i64 %nanos, 1000000000
  br i1 %normal, label %convert, label %failure
convert:
  ; Work on the nonnegative fraction first. A truncated negative sample rounds up if
  ; the fraction has a remainder, whereas whole Unix seconds are already floored.
  %fraction = udiv i64 %nanos, %divisor
  %remainder = urem i64 %nanos, %divisor
  %negative = icmp slt i64 %seconds, 0
  %subunit = icmp ne i64 %remainder, 0
  %negative.remainder = and i1 %negative, %subunit
  %truncate = xor i1 %floor, true
  %correction = and i1 %negative.remainder, %truncate
  %next = zext i1 %correction to i64
  %adjusted = add nuw i64 %fraction, %next
  %seconds.wide = sext i64 %seconds to i128
  %units.wide = zext i64 %units to i128
  %fraction.wide = zext i64 %adjusted to i128
  %whole = mul nsw i128 %seconds.wide, %units.wide
  %value = add nsw i128 %whole, %fraction.wide
  %minimum = select i1 %unsigned, i128 0, i128 -9223372036854775808
  %maximum = select i1 %unsigned, i128 18446744073709551615, i128 9223372036854775807
  %too.low = icmp slt i128 %value, %minimum
  %too.high = icmp sgt i128 %value, %maximum
  %overflow = or i1 %too.low, %too.high
  br i1 %overflow, label %failure, label %publish
publish:
  %word = trunc i128 %value to i64
  store i64 0, ptr %status
  ret i64 %word
failure:
  %code = phi i64 [1, %entry], [2, %component], [3, %convert]
  store i64 %code, ptr %status
  ret i64 0
}

IR;
	}
}
