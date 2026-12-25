<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Select control-block operations for ownership writes and release on lexical or unwind edges. */
trait Llvm_Owners
{
	/** @var array<string,bool> Direct calls need visibility. Address-only references need the ABI. */
	public private(set) array $owner_uses = [];
	private ?array $primitive_index = null;

	/** Register the symbol at its use site, including cleanup and generator edges. */
	public function owner(string $operation, bool $direct = true): string
	{
		$name = 'scpp_owner_' . $operation;
		$this->owner_uses[$name] = $direct || ($this->owner_uses[$name] ?? false);
		$exact = str_starts_with($operation, 'exact_') || str_starts_with($operation, 'direct_');
		return $this->binding($name, $exact ? 'exact-ownership' : 'general-ownership');
	}

	/** The dynamic descriptor begins with the ordinary two-pointer lifecycle. */
	private function dynamic_descriptor(string $id, string $drop): string
	{
		$destroy = $this->owner('dynamic_destroy', false);
		$dispose = $this->owner('dynamic_dispose', false);
		$methods = isset($this->implementations[$id]) ? "@methods_$id" : 'null';
		$name = 'owner_' . $id . '_' . ltrim($drop, '@');
		$this->scalar_helpers[$name] = "@$name = private constant { ptr, ptr, ptr, ptr, ptr } "
			. "{ ptr @$destroy, ptr @$dispose, ptr $drop, ptr @members_$id, ptr $methods }\n";
		return "@$name";
	}

	/** Use target alignment for direct payloads and aligned header extent for counted ones. */
	private static function exact_storage_argument(exact_owner $plan): string
	{
		$prefix = $plan->direct ? 'i8' : 'i64';
		return "i64 ptrtoint (ptr getelementptr ({ $prefix, %{$plan->layout->name} }, ptr null, i32 0, i32 1) to i64)";
	}

	/** Additional release operands for slots whose header carries no descriptor. */
	public static function exact_release(scalar_place $slot): string
	{
		if (!$slot->exact_owner || $slot->type === 'weak') return '';
		$drop = $slot->exact_owner->drop;
		return ', ' . self::exact_storage_argument($slot->exact_owner) . ', ptr ' . ($drop ? "@$drop" : 'null');
	}

	/** @param lowered_cleanup_local[] $actions Previously live slots survive failed allocation. */
	private function owner_write(lowered_owner_write $op, Llvm_Control $flow, array $actions): string
	{
		$text = '';
		$value = 'null';
		$exact = $op->slot->exact_owner;
		$prefix = $exact ? ($exact->direct ? 'direct_' : 'exact_') : '';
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
			$drop = $construct = 'null';
			if (($layout = $op->default_layout) !== null) {
				$fn = 'construct_record';
				$this->owner_initializers[$layout->name] = true;
				$construct = "@init_$layout->name";
				$drop = "@destroy_fields_$layout->name";
				$arg = "null, i64 ptrtoint (ptr getelementptr (%$layout->name, ptr null, i32 1) to i64)";
			} elseif (($initial = $op->initial_value) !== null) {
				$fn = 'value';
				$arg = "%$initial->name, i64 ptrtoint (ptr getelementptr (%$initial->type, ptr null, i32 1) to i64)";
				if (isset($this->owned_layouts[$initial->type])) {
					$fn = 'record';
					$drop = "@destroy_$initial->type";
				}
			}
			if ($exact && $op->op === owner_opcode::allocate) {
				$arg .= ', ' . self::exact_storage_argument($exact);
				if ($op->default_layout) $arg .= ", ptr $construct";
				else $fn = 'value';
			} elseif ($op->dynamic_record()) {
				$fn = 'dynamic_record';
				$arg = $this->dynamic_descriptor($op->allocated_type, $drop) . ", ptr $arg, ptr $construct";
			} elseif ($fn === 'construct_record') $arg .= ", ptr $construct, ptr $drop";
			elseif ($fn === 'record') $arg .= ", ptr $drop";
			$result = $flow->name('acquired');
			$text .= $flow->call("ptr @{$this->owner($prefix . $fn)}(ptr $arg)", $result, $actions);
			$value = '%' . $result;
			if (!$exact && $op->allocated_type !== null && !$op->dynamic_record()) $text .= "  call void @{$this->owner('identify')}(ptr $value, ptr @members_$op->allocated_type, ptr " . (isset($this->implementations[$op->allocated_type]) ? "@methods_$op->allocated_type" : 'null') . ")\n";
		}
		$name = self::operand($op->slot);
		$release = self::exact_release($op->slot);
		return $text . ($op->initialize ? "  store ptr $value, ptr $name\n"
			: "  call void @{$this->owner($prefix . 'replace_' . $op->slot->type)}(ptr $name, ptr $value$release)\n");
	}

	/** Assemble in publication order, independently of call order. */
	private function owner_declarations(): string
	{
		if (!$this->owner_uses) return '';
		static $standard = null;
		$index = $this->primitive_index ?? ($standard ??= json_decode(file_get_contents(__DIR__ . '/owner_fast_paths.json'), true, flags: \JSON_THROW_ON_ERROR));
		$needed = $this->owner_uses;
		foreach ($this->owner_uses as $name => $direct) {
			if (!isset($index[$name])) throw new \RuntimeException('Unknown ownership helper: ' . $name);
			if (!$direct || !isset($index[$name]['body'])) continue;
			foreach ($index[$name]['needs'] ?? [] as $dependency) {
				if (str_starts_with($dependency, 'scpp_')) $this->binding($dependency);
				$needed[$dependency] ??= false;
			}
		}
		$text = '';
		foreach (array_intersect_key($index, $needed) as $name => $entry) {
			$text .= $needed[$name] ? ($entry['body'] ?? $entry['abi']) : $entry['abi'];
		}
		return $text;
	}
}
