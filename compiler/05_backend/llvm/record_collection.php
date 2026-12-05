<?php

declare(strict_types=1);
namespace scpp\compiler;

/** The vector keeps a single erased allocation. Its immutable descriptor identifies the element layout across units. */
final class Record_Collection extends Native_Layout
{
	public readonly string $descriptor;

	public function __construct(public readonly Plain_Layout|Owner_Layout $element, ast_record_declaration $record, public readonly bool $keyed = false)
	{
		parent::__construct($keyed ? 'hash_record' : 'vector_record', $keyed ? 16 : 24);
		$this->descriptor = $this->prefix . ($element instanceof Owner_Layout ? '_owner_' : '_layout_') . bin2hex($record->symbol_key());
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
			$actions = ['copy' => 'ptr %dst, ptr %src', 'relocate' => 'ptr %dst, ptr %src, ptr %live, i64 %count',
				'drop' => 'ptr %entry', 'construct' => 'ptr %dst, ptr %key, ptr %value'];
			foreach ($actions as $name => $args) {
				$text .= "define internal void @{$id}_$name($args) {\n  call void @fresh_entry_$name($args, ptr @{$id}_shape)\n  ret void\n}\n";
			}
			$stride = $this->element->bytes + String_Layout::SIZE;
			return $text . "@$id = linkonce_odr constant { i64, i64, ptr, ptr, ptr, ptr, ptr, ptr } { i64 $stride, i64 8, "
				. "ptr @{$id}_copy, ptr @{$id}_relocate, ptr @{$id}_drop, ptr @fresh_entry_hash, ptr @{$id}_construct, ptr @{$id}_shape }\n";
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
		for ($i = 0, $n = count($layout->fields); $i < $n; ++$i) {
			$field = $layout->members[$i] ?? null;
			if ($field instanceof Plain_Layout) $this->flatten($field, $offset, $rows);
			else {
				$kind = match (true) {
					$field === null => 0, $field instanceof String_Layout => 1,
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
