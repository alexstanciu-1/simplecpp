<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Select control-block operations for ownership writes and release on lexical or unwind edges. */
trait Llvm_Owners
{
	/** @var array<string,bool> Direct calls need visibility. Address-only references need the ABI. */
	public private(set) array $owner_uses = [];

	/** Register the symbol at its use site, including cleanup and generator edges. */
	public function owner(string $operation, bool $direct = true): string
	{
		$name = 'scpp_owner_' . $operation;
		$this->owner_uses[$name] = $direct || ($this->owner_uses[$name] ?? false);
		return $name;
	}

	/** @param lowered_cleanup_local[] $actions Previously live slots survive failed allocation. */
	private function owner_write(lowered_owner_write $op, Llvm_Control $flow, array $actions): string
	{
		$text = '';
		$value = 'null';
		if ($op->op !== owner_opcode::empty) {
			$arg = '@drop_' . ($op->drop?->record ?? '');
			if ($op->op === owner_opcode::take) $arg = self::operand($op->source);
			elseif ($op->source !== null) {
				$arg = '%' . $flow->name('owner');
				$text .= "  $arg = load ptr, ptr " . self::operand($op->source) . "\n";
			}
			$fn = match ($op->op) {
				owner_opcode::retain => 'retain_' . $op->slot->type,
				owner_opcode::observe => 'retain_weak',
				default => $op->op->value,
			};
			if (($layout = $op->default_layout) !== null) {
				$fn = 'construct_record';
				$this->owner_initializers[$layout->name] = true;
				$arg = "null, i64 ptrtoint (ptr getelementptr (%$layout->name, ptr null, i32 1) to i64), ptr @init_$layout->name, ptr @destroy_fields_$layout->name";
			} elseif (($initial = $op->initial_value) !== null) {
				$fn = 'value';
				$arg = "%$initial->name, i64 ptrtoint (ptr getelementptr (%$initial->type, ptr null, i32 1) to i64)";
				if (isset($this->owned_layouts[$initial->type])) {
					$fn = 'record';
					$arg .= ", ptr @destroy_$initial->type";
				}
			}
			$result = $flow->name('acquired');
			$text .= $flow->call("ptr @{$this->owner($fn)}(ptr $arg)", $result, $actions);
			$value = '%' . $result;
			if ($op->allocated_type !== null) $text .= "  call void @{$this->owner('identify')}(ptr $value, ptr @members_$op->allocated_type, ptr " . (isset($this->implementations[$op->allocated_type]) ? "@methods_$op->allocated_type" : 'null') . ")\n";
		}
		$name = self::operand($op->slot);
		return $text . ($op->initialize ? "  store ptr $value, ptr $name\n"
			: "  call void @{$this->owner('replace_' . $op->slot->type)}(ptr $name, ptr $value)\n");
	}

	/** Assemble in publication order, independently of call order. */
	private function owner_declarations(): string
	{
		if (!$this->owner_uses) return '';
		static $index = null;
		$index ??= json_decode(file_get_contents(__DIR__ . '/owner_fast_paths.json'), true, flags: \JSON_THROW_ON_ERROR);
		$needed = $this->owner_uses;
		foreach ($this->owner_uses as $name => $direct) {
			if (!isset($index[$name])) throw new \RuntimeException('Unknown ownership helper: ' . $name);
			if ($direct) foreach ($index[$name]['needs'] ?? [] as $dependency) $needed[$dependency] ??= false;
		}
		$text = '';
		foreach (array_intersect_key($index, $needed) as $name => $entry) {
			$text .= $needed[$name] ? ($entry['body'] ?? $entry['abi']) : $entry['abi'];
		}
		return $text;
	}
}
