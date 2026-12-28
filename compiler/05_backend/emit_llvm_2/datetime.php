<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Confine host calendar objects to the private provider boundary. */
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
}
