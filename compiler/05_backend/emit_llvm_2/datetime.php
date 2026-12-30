<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Confine Linux calendar and clock objects to private provider boundaries. */
trait Llvm2_Datetime
{
	/** Call the qualified UTC or host-local calendar helper with writable scalar projections. */
	private function datetime_calendar(lowered_runtime_call $step, string $id): string
	{
		$result = $step->result;
		$local = $step->operation === 'datetime.local_calendar';
		$service = $local ? 'datetime-local-calendar' : 'datetime-utc-calendar';
		if (count($step->arguments) !== 7 || $result?->type !== 'i64'
			|| ($step->declaration[0] ?? null) !== $service || $step->arguments[0]->kind !== 'int') {
			throw new \LogicException('Unqualified Runtime 2 calendar call');
		}
		$args = ['i64 ' . self::operand($step->arguments[0]->value)];
		foreach (array_slice($step->arguments, 1) as $argument) {
			$place = $argument->value;
			if ($argument->kind !== 'int_ref' || !$place instanceof scalar_place || $place->type !== 'i64') {
				throw new \LogicException('Unqualified Runtime 2 calendar component');
			}
			$args[] = 'ptr ' . self::operand($place);
		}
		$operation = $step->operation;
		if (!isset($this->globals[$operation])) $this->datetime_calendar_helper($operation, $local);
		$input = implode(', ', $args);
		$output = self::operand($result);
		return "  $id = call i1 @$operation($input)\n"
			. "  $id.word = zext i1 $id to i64\n  store i64 $id.word, ptr $output\n";
	}

	/** Project the C calendar fields only when host conversion reports success. */
	private function datetime_calendar_helper(string $operation, bool $local): void
	{
		$layout = $local ? Llvm2_Target::datetime_local() : Llvm2_Target::datetime_utc();
		$host = $this->external($local ? 'datetime_localtime_r' : 'datetime_gmtime_r');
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
		$this->globals[$operation] = <<<IR
define internal i1 @$operation($arguments) {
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

	/** Convert the prepared fields to native time and project the host normalization for the ambiguous -1 case. */
	private function datetime_mktime(lowered_runtime_call $step, string $id): string
	{
		$result = $step->result;
		if (count($step->arguments) !== 6 || $result?->type !== 'i64'
			|| ($step->declaration[0] ?? null) !== 'datetime-local-calendar') {
			throw new \LogicException('Unqualified Runtime 2 mktime call');
		}
		$args = [];
		foreach ($step->arguments as $argument) {
			$place = $argument->value;
			if ($argument->kind !== 'int_ref' || !$place instanceof scalar_place || $place->type !== 'i64') {
				throw new \LogicException('Unqualified Runtime 2 mktime component');
			}
			$args[] = 'ptr ' . self::operand($place);
		}
		if (!isset($this->globals['datetime.mktime'])) $this->datetime_mktime_helper();
		$arguments = implode(', ', $args);
		return "  $id = call i64 @datetime.mktime($arguments)\n"
			. "  store i64 $id, ptr " . self::operand($result) . "\n";
	}

	/** Initialize a complete struct tm using the geometry checked by utc_abi.c. */
	private function datetime_mktime_helper(): void
	{
		$layout = Llvm2_Target::datetime_mktime();
		if (isset(Llvm2_Target::facts()['external']['datetime_mktime'])) {
			$mktime = $this->external('datetime_mktime');
		} else {
			$this->globals['mktime'] = "declare i64 @mktime(ptr)\n";
			$mktime = 'i64 @mktime';
		}
		$parameters = [];
		$store = $load = '';
		foreach ($layout['tm_offsets'] as $name => $offset) {
			$parameters[] = "ptr %$name";
			$store .= "  %$name.addr = getelementptr inbounds i8, ptr %calendar, i64 $offset\n"
				. "  %$name.word = load i64, ptr %$name\n"
				. "  %$name.int = trunc i64 %$name.word to i32\n"
				. "  store i32 %$name.int, ptr %$name.addr, align 4\n";
			$load .= "  %$name.normalized = load i32, ptr %$name.addr, align 4\n"
				. "  %$name.wide = sext i32 %$name.normalized to i64\n"
				. "  store i64 %$name.wide, ptr %$name\n";
		}
		$arguments = implode(', ', $parameters);
		$geometry = '[' . $layout['tm_bytes'] . ' x i8]';
		$alignment = $layout['tm_alignment'];
		$this->globals['datetime.mktime'] = <<<IR
define internal i64 @datetime.mktime($arguments) {
entry:
  %calendar = alloca $geometry, align $alignment
  store $geometry zeroinitializer, ptr %calendar, align $alignment
  %daylight = getelementptr inbounds i8, ptr %calendar, i64 {$layout['tm_isdst_offset']}
  store i32 -1, ptr %daylight, align 4
{$store}  %epoch = call $mktime(ptr %calendar)
  %ambiguous = icmp eq i64 %epoch, -1
  br i1 %ambiguous, label %normalized, label %done
normalized:
{$load}  br label %done
done:
  ret i64 %epoch
}

IR;
	}

	/** Borrow the full counted string during the private parser operation. */
	private function datetime_strtotime(lowered_runtime_call $step, string $id): string
	{
		$text = $step->arguments[0]->value;
		$base = $step->arguments[1]->value;
		$out = $step->arguments[2]->value;
		if (count($step->arguments) !== 3 || $step->result?->type !== 'i64'
			|| ($step->declaration[0] ?? null) !== 'datetime-strtotime-companion'
			|| !$text instanceof scalar_place || $text->type !== 'string'
			|| $step->arguments[1]->kind !== 'int' || !$out instanceof scalar_place || $out->type !== 'i64'
			|| $step->arguments[2]->kind !== 'int_ref') {
			throw new \LogicException('Unqualified Runtime 2 strtotime call');
		}
		$this->globals['scpp_datetime_strtotime'] = "declare i32 @scpp_datetime_strtotime(ptr, i64, i64, ptr)\n";
		$seconds = self::operand($base);
		$output = self::operand($out);
		$success = self::operand($step->result);
		return $this->view($text, $id)
			. "  $id.length = sub i64 $id.size, 1\n"
			. "  $id.status = call i32 @scpp_datetime_strtotime(ptr $id.data, i64 $id.length, i64 $seconds, ptr $output)\n"
			. "  $id.available = icmp sge i32 $id.status, 0\n"
			. $this->guard("$id.available", 'allocation_failed')
			. "  $id.ok = icmp ne i32 $id.status, 0\n"
			. "  $id.word = zext i1 $id.ok to i64\n  store i64 $id.word, ptr $success\n";
	}

	/** Materialize the C calendar projection into the authored integer slots. */
	private function datetime_date_calendar(lowered_runtime_call $step, string $id): string
	{
		if (count($step->arguments) !== 13 || $step->result !== null
			|| ($step->declaration[0] ?? null) !== 'datetime-date-companion' || $step->arguments[0]->kind !== 'int') {
			throw new \LogicException('Unqualified Runtime 2 date calendar call');
		}
		$this->globals['scpp_datetime_date_calendar'] = "declare void @scpp_datetime_date_calendar(i64, ptr)\n";
		$seconds = self::operand($step->arguments[0]->value);
		$text = "  $id = alloca [12 x i64], align 8\n"
			. "  call void @scpp_datetime_date_calendar(i64 $seconds, ptr $id)\n";
		foreach (array_slice($step->arguments, 1) as $slot => $argument) {
			$place = $argument->value;
			if ($argument->kind !== 'int_ref' || !$place instanceof scalar_place || $place->type !== 'i64') {
				throw new \LogicException('Unqualified Runtime 2 date calendar component');
			}
			$out = self::operand($place);
			$text .= "  $id.field.$slot = getelementptr inbounds [12 x i64], ptr $id, i64 0, i64 $slot\n"
				. "  $id.word.$slot = load i64, ptr $id.field.$slot, align 8\n"
				. "  store i64 $id.word.$slot, ptr $out\n";
		}
		return $text;
	}

	/** Return a single realtime reading to the authored string formatter. */
	private function datetime_realtime_parts(lowered_runtime_call $step, string $id): string
	{
		$result = $step->result;
		if (count($step->arguments) !== 2 || $result?->type !== 'i64'
			|| ($step->declaration[0] ?? null) !== 'datetime-clock') {
			throw new \LogicException('Unqualified Runtime 2 realtime parts call');
		}
		$args = [];
		foreach ($step->arguments as $argument) {
			$place = $argument->value;
			if ($argument->kind !== 'int_ref' || !$place instanceof scalar_place || $place->type !== 'i64') {
				throw new \LogicException('Unqualified Runtime 2 realtime part');
			}
			$args[] = 'ptr ' . self::operand($place);
		}
		$layout = Llvm2_Target::datetime_clock();
		$this->datetime_clock_reader($layout);
		$parts = implode(', ', $args);
		$output = self::operand($result);
		return "  $id = call i64 @datetime.clock.read(i32 {$layout['realtime']}, $parts)\n"
			. "  store i64 $id, ptr $output\n";
	}

	/** Read and validate a clock sample before writing either ordinary integer slot.
	 * @param array<string,int> $layout
	 */
	private function datetime_clock_reader(array $layout): void
	{
		if (isset($this->globals['datetime.clock.read'])) return;
		$host = $this->external('datetime_clock_gettime');
		$this->globals['datetime.clock.read'] = <<<IR
define internal i64 @datetime.clock.read(i32 %clock, ptr %out.seconds, ptr %out.nanos) {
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
  br i1 %normal, label %publish, label %failure
publish:
  store i64 %seconds, ptr %out.seconds, align 8
  store i64 %nanos, ptr %out.nanos, align 8
  ret i64 0
failure:
  %code = phi i64 [1, %entry], [2, %component]
  ret i64 %code
}

IR;
	}

	/** Select the sampled clock, scale and rounding policy from the prepared operation. */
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

	/**
	 * One clock sample, followed by checked conversion from normalized seconds and nanoseconds.
	 * @param int[] $layout Verified clock and timespec facts indexed by field.
	 */
	private function datetime_clock_helper(array $layout): void
	{
		$this->datetime_clock_reader($layout);
		$this->globals['datetime.clock'] = <<<IR
define internal i64 @datetime.clock(i32 %clock, i64 %units, i64 %divisor, i1 %floor, i1 %unsigned, ptr %status) {
entry:
  %seconds.input = alloca i64, align 8
  %nanos.input = alloca i64, align 8
  %read = call i64 @datetime.clock.read(i32 %clock, ptr %seconds.input, ptr %nanos.input)
  %ready = icmp eq i64 %read, 0
  br i1 %ready, label %convert, label %failure
convert:
  %seconds = load i64, ptr %seconds.input, align 8
  %nanos = load i64, ptr %nanos.input, align 8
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
  %code = phi i64 [%read, %entry], [3, %convert]
  store i64 %code, ptr %status
  ret i64 0
}

IR;
	}

	/** Lower one qualified sleep chunk to the host helper and store its completion flag. */
	private function datetime_sleep_chunk(lowered_runtime_call $step, string $id): string
	{
		$milliseconds = $step->arguments[0] ?? null;
		$result = $step->result;
		if (count($step->arguments) !== 1 || $milliseconds?->kind !== 'int' || $result?->type !== 'i64'
			|| ($step->declaration[0] ?? null) !== 'datetime-sleep') {
			throw new \LogicException('Unqualified Runtime 2 sleep call');
		}
		if (!isset($this->globals['datetime.sleep_chunk'])) $this->datetime_sleep_helper(Llvm2_Target::datetime_clock());
		$duration = self::operand($milliseconds->value);
		$output = self::operand($result);
		return "  $id = call i1 @datetime.sleep_chunk(i64 $duration)\n"
			. "  $id.word = zext i1 $id to i64\n  store i64 $id.word, ptr $output\n";
	}

	/**
	 * Restart an interrupted relative sleep with the host's validated remainder.
	 * @param int[] $layout Verified clock and timespec facts indexed by field.
	 */
	private function datetime_sleep_helper(array $layout): void
	{
		$host = $this->external('datetime_clock_nanosleep');
		$this->globals['datetime.sleep_chunk'] = <<<IR
define internal i1 @datetime.sleep_chunk(i64 %milliseconds) {
entry:
  %prior = sub i64 %milliseconds, 1
  %bounded = icmp ult i64 %prior, 86400000
  br i1 %bounded, label %prepare, label %failure
prepare:
  %request = alloca [{$layout['timespec_bytes']} x i8], align {$layout['timespec_alignment']}
  %remaining = alloca [{$layout['timespec_bytes']} x i8], align {$layout['timespec_alignment']}
  %request.seconds = getelementptr inbounds i8, ptr %request, i64 {$layout['seconds_offset']}
  %request.nanos = getelementptr inbounds i8, ptr %request, i64 {$layout['nanos_offset']}
  %seconds = udiv i64 %milliseconds, 1000
  %partial = urem i64 %milliseconds, 1000
  %nanos = mul nuw i64 %partial, 1000000
  br label %sleep
sleep:
  %seconds.next = phi i64 [%seconds, %prepare], [%seconds.left, %remainder]
  %nanos.next = phi i64 [%nanos, %prepare], [%nanos.left, %remainder]
  store i64 %seconds.next, ptr %request.seconds, align 8
  store i64 %nanos.next, ptr %request.nanos, align 8
  %status = call $host(i32 {$layout['monotonic']}, i32 0, ptr %request, ptr %remaining)
  switch i32 %status, label %failure [
    i32 0, label %success
    i32 {$layout['interrupted']}, label %remainder
  ]
remainder:
  %remaining.seconds = getelementptr inbounds i8, ptr %remaining, i64 {$layout['seconds_offset']}
  %remaining.nanos = getelementptr inbounds i8, ptr %remaining, i64 {$layout['nanos_offset']}
  %seconds.left = load i64, ptr %remaining.seconds, align 8
  %nanos.left = load i64, ptr %remaining.nanos, align 8
  %seconds.within = icmp ult i64 %seconds.left, 86400
  %nanos.within = icmp ult i64 %nanos.left, 1000000000
  %short = and i1 %seconds.within, %nanos.within
  %day.seconds = icmp eq i64 %seconds.left, 86400
  %day.nanos = icmp eq i64 %nanos.left, 0
  %day = and i1 %day.seconds, %day.nanos
  %valid = or i1 %short, %day
  br i1 %valid, label %sleep, label %failure
success:
  ret i1 true
failure:
  ret i1 false
}

IR;
	}
}
