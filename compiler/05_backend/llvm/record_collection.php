<?php

declare(strict_types=1);
namespace scpp\compiler;

/** The vector keeps a single erased allocation. Its immutable descriptor identifies the element layout across units. */
final class Record_Collection extends Native_Layout
{
	/** PROPERTIES */
	public readonly string $descriptor;

	/** CONSTRUCTOR */
	public function __construct(public readonly Plain_Layout|Owner_Layout $element, ast_record_declaration $record, public readonly bool $keyed = false, public readonly bool $integer_key = false)
	{
		parent::__construct($keyed ? 'hash_record' : 'vector_record', $keyed ? 16 : 24);
		$this->descriptor = $this->prefix . ($integer_key ? '_integer' : '') . ($element instanceof Owner_Layout ? '_owner_' : '_layout_') . bin2hex($record->symbol_key());
	}

	/** METHODS */
	/** An empty record collection still needs the element descriptor for later writes. */
	public function initialize(Function_Plan $plan, Plan_Value $slot): void
	{
		$plan->vectors[$this->descriptor] = $this;
		$plan->steps[] = new Plan_Native($this->prefix . '_init', [$slot, new Plan_Value(Plan_Kind::address, '@' . $this->descriptor)]);
	}

	/** Entry callbacks and key-bearing operations have distinct ABIs for integer keys. */
	public function entry_prefix(): string
	{
		return $this->integer_key ? 'fresh_integer_entry' : 'fresh_entry';
	}

	public function keyed_operation(string $method): string
	{
		return ($this->integer_key ? 'hash_record_integer_' : 'hash_record_') . $method;
	}

	/** Retain the converted inputs until construction succeeds or the partial hash has unwound. */
	public function from_entries(Function_Plan $plan, Llvm_Expressions $expr, ast_keyed_collection_expression $source): Plan_Value
	{
		$base = count($plan->life->live);
		$inputs = [];
		Keyed_Input::emit($source, static function(ast_expression $key) use ($plan, $expr): Plan_Value {
			$saved = $expr->operand($key);
			$plan->life->own($saved, $plan);
			return $saved;
		}, function(int $i, Plan_Value $key, ast_expression $input, int $conversion) use ($plan, $expr, &$inputs): void {
			$value = $expr->converted($input, $conversion, $this->element);
			$inputs[] = [$key, Llvm_Owners::stage($plan, $value)];
		});
		$result = $this->slot($plan);
		$this->initialize($plan, $result);
		$depth = count($plan->life->live);
		$plan->life->own($result, $plan);
		$plan->life->invoke($plan, new Plan_Native('hash_record_reserve_input', [$result, new Plan_Value(Plan_Kind::integer, (string)count($inputs))]));
		foreach ($inputs as [$key, $value]) {
			$plan->life->invoke($plan, new Plan_Native($this->keyed_operation('insert_input'), [$result, $key, $value]));
		}
		$plan->life->close($plan, $depth, false);
		$plan->life->close($plan, $base);
		return $result;
	}

	/** Emit an ODR descriptor only in a module that constructs this concrete vector. */
	public function definition(): string
	{
		$id = $this->descriptor;
		$rows = [];
		if ($this->element instanceof Owner_Layout) $rows[] = [0, 2];
		else $this->flatten($this->element, 0, $rows);
		$type = '{ i64, i64 }';
		$entries = implode(', ', array_map(static fn(array $pair): string => "$type { i64 {$pair[0]}, i64 {$pair[1]} }", $rows));
		$count = count($rows);
		$text = "@{$id}_fields = private constant [$count x $type] [$entries]\n";
		$text .= "@{$id}_shape = private constant { i64, i64, ptr } { i64 {$this->element->bytes}, i64 $count, ptr @{$id}_fields }\n";
		if ($this->keyed) {
			$entry = $this->entry_prefix();
			$actions = ['copy' => 'ptr %dst, ptr %src', 'relocate' => 'ptr %dst, ptr %src, ptr %live, i64 %count',
				'drop' => 'ptr %entry', 'construct' => 'ptr %dst, ptr %key, ptr %value'];
			foreach ($actions as $name => $args) {
				$text .= "define internal void @{$id}_$name($args) {\n  call void @{$entry}_$name($args, ptr @{$id}_shape)\n  ret void\n}\n";
			}
			$stride = $this->element->bytes + ($this->integer_key ? 8 : String_Layout::SIZE);
			return $text . "@$id = linkonce_odr constant { i64, i64, ptr, ptr, ptr, ptr, ptr, ptr } { i64 $stride, i64 8, "
				. "ptr @{$id}_copy, ptr @{$id}_relocate, ptr @{$id}_drop, ptr @{$entry}_hash, ptr @{$id}_construct, ptr @{$id}_shape }\n";
		}
		$callbacks = [];
		foreach (['copy', 'move', 'drop', 'shift'] as $name) {
			$args = in_array($name, ['drop', 'shift'], true) ? 'ptr %a, i64 %n' : 'ptr %a, ptr %b, i64 %n';
			$text .= "define internal void @{$id}_$name($args) {\n  call void @fresh_elements_$name($args, ptr @{$id}_shape)\n  ret void\n}\n";
			$callbacks[] = "ptr @{$id}_$name";
		}
		return $text . "@$id = linkonce_odr constant { i64, i64, ptr, ptr, ptr, ptr } { i64 {$this->element->bytes}, i64 8, "
			. implode(', ', $callbacks) . " }\n";
	}

	/** Flatten only the field representations supported by the native copy/move/destruction callbacks. @param list<array{int,int}> $rows */
	private function flatten(Plain_Layout $layout, int $offset, array &$rows): void
	{
		$base = $offset;
		for ($i = 0, $n = count($layout->fields); $i < $n; ++$i) {
			if ($layout->offsets) $offset = $base + $layout->offsets[$i];
			$field = $layout->members[$i] ?? null;
			if ($field instanceof Plain_Layout) $this->flatten($field, $offset, $rows);
			elseif ($field instanceof Interface_Layout || ($field instanceof Native_Layout && $field->prefix === 'weak_interface')) {
				// The first word owns a control reference; the second borrows the static dispatch table.
				$rows[] = [$offset, $field instanceof Interface_Layout ? 2 : 3];
				$rows[] = [$offset + 8, 0];
			} else {
				$kind = match (true) {
					($layout->scalars[$i] ?? null) === Plan_Kind::uint8 => 5, ($layout->scalars[$i] ?? null) === Plan_Kind::uint32 => 4, $field === null => 0, $field instanceof String_Layout => 1,
					$field instanceof Owner_Layout && $field->family === 'shared' => 2,
					$field instanceof Owner_Layout && $field->family === 'weak' => 3,
					default => throw new \RuntimeException('Fresh LLVM record vector element requires a supported field layout'),
				};
				$rows[] = [$offset, $kind];
			}
			$offset += $field?->bytes ?? 8;
		}
	}
}
