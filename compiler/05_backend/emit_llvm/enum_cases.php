<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Intern each prepared case projection in its consuming unit and borrow it for a synchronous lookup. */
trait Llvm_Enum_Cases
{
	/** @var string[] Table symbols keyed by canonical enum name and selected text projection. */
	private array $enum_tables /** array<string,string> */ = [];

	/** @param lowered_cleanup_local[] $actions */
	private function enum_call(lowered_runtime_call $step, Llvm_Control $flow,
		array $actions /** list<lowered_cleanup_local> */): string
	{
		$plan = $step->enum_cases;
		$backing = $plan->use !== enum_case_use::name && $plan->use !== enum_case_use::membership;
		$key = ($backing ? 'value:' : 'name:') . $plan->name;
		$table = $this->enum_tables[$key] ??= $this->enum_table($plan, $backing);
		$count = count($plan->cases);
		$out = self::operand($step->result);
		$operand = self::operand($step->arguments[0]->value);
		$arguments = "ptr $out, ptr $table, i64 $count";
		$this->uses_string_storage = true;
		$call = match ($plan->use) {
			enum_case_use::membership => "void @scpp_enum_check($arguments, i64 $operand)",
			enum_case_use::name, enum_case_use::value => "void @scpp_enum_text($arguments, i64 $operand)",
			enum_case_use::lookup, enum_case_use::try_lookup =>
				"void @scpp_enum_lookup($arguments, ptr $operand, i64 " . (int)($plan->use === enum_case_use::try_lookup) . ')',
		};
		return $flow->call($call, '', $actions);
	}

	/** Keep literal lengths independent of NUL bytes, including for the empty backing. */
	private function enum_table(lowered_enum_cases $plan, bool $backing): string
	{
		$this->scalar_helpers['enum_cases'] = "%enum.case = type { i64, ptr, i64 }\n"
			. "declare void @scpp_enum_check(ptr, ptr, i64, i64)\n"
			. "declare void @scpp_enum_text(ptr, ptr, i64, i64)\n"
			. "declare void @scpp_enum_lookup(ptr, ptr, i64, ptr, i64)\n";
		$rows = [];
		foreach ($plan->cases as $name => $case) {
			$bytes = $backing ? $case->backing_bytes : $name;
			$rows[] = "%enum.case { i64 $case->value, ptr " . $this->literal($bytes) . ', i64 ' . strlen($bytes) . ' }';
		}
		$table = '@enum.cases.' . count($this->enum_tables);
		$this->definitions .= "$table = private constant [" . count($rows) . ' x %enum.case] [' . implode(",\n", $rows) . "]\n";
		return $table;
	}
}
