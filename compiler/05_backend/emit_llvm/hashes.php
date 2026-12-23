<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Bind the selected key transport and published optional entry to native hash storage. */
final class Llvm_Native_Optional_Hash
{
	public function __construct(public private(set) lowered_hash_storage $storage)
	{
	}

	/** Emit the native operations for the selected optional hash value and key representation. */
	public function adapter(): string
	{
		$name = $this->storage->value;
		$type = $this->storage->native_optional_table();
		$value = $this->storage->native_optional_value();
		$key = $this->storage->native_optional_key();
		$key_type = $key->native_type();
		$input = $key === lowered_nullable_hash_key::text ? "const $key_type*" : $key_type;
		$prefix = 'scpp_' . $name;
		$text = <<<CPP
namespace {$prefix}_abi {
using entry_value = scpp::$value;
using table_type = $type;
SCPP_VALUE_TABLE($name, table_type, entry_value, $key_type, $input)
extern "C" int64_t {$prefix}_has_value(const table_type* table, $input key) noexcept { return table->has_value(scpp_ir::hash_binding_key(key)); }
extern "C" void {$prefix}_reserve(table_type* table, int64_t count) { table->reserve(count); }
extern "C" void {$prefix}_move_replace(table_type* dst, table_type* src) noexcept { dst->move_replace(*src); }

CPP;
		if ($key === lowered_nullable_hash_key::integer) {
			$text .= "extern \"C\" void {$prefix}_append(table_type* table, const entry_value* value) { table->append(*value); }\n";
		}
		return $text . "}\n\n";
	}
}

/** Emit operations over the two native integer-value hash specializations. */
trait Llvm_Hashes
{
	private function bind_native_optional_hash(string $type): void
	{
		$storage = lowered_hash_storage::tryFrom($type);
		if ($storage?->native_optional_value() !== null) {
			$this->runtime_calls[$type] ??= new Llvm_Native_Optional_Hash($storage);
		}
	}

	/** Register the same native value lifetime helpers used by addressable table locals. */
	private function text_hash_constructor(string $type): ?string
	{
		if (!in_array($type, ['hash_string_int64', 'hash_string_string'], true)) return null;
		$symbol = 'scpp_field_init_' . $type;
		$this->runtime_calls[$symbol] = new lowered_runtime_call("scpp::$type", 'scpp/hashes.hpp', [], new scalar_place('field', $type), native_access::construct);
		$this->scalar_helpers[$symbol] = "declare void @$symbol(ptr) nounwind\n";
		$this->scalar_helpers[$type] = "declare void @scpp_{$type}_drop(ptr)\n";
		return $symbol;
	}

	/**
	 * Emit the runtime operation for the table's lowered key and value representation.
	 * @param lowered_cleanup_local[] $actions
	 */
	private function hash_instruction(scalar_instruction $step, Llvm_Control $flow, array $actions): string
	{
		$table = $step->arguments[0]->type;
		if ($step->op === scalar_opcode::hash_init && ($init = $this->text_hash_constructor($table)) !== null) {
			return "  call void @$init(ptr " . self::operand($step->arguments[0]) . ")\n";
		}
		$this->bind_native_optional_hash($table);
		$name = 'scpp_' . $table . '_' . explode('.', $step->op->value)[0];
		$return = $step->result === '' ? 'void' : 'i64';
		$types = $args = [];
		foreach ($step->arguments as $v) {
			$type = $v instanceof scalar_place ? 'ptr' : 'i64';
			$types[] = $type;
			$args[] = $type . ' ' . self::operand($v);
		}
		if ($step->op === scalar_opcode::hash_begin_live) $this->scalar_helpers['hash_identity_cursor'] = "declare void @scpp_hash_identity_cursor_drop(ptr) nounwind\n";
		if ($step->op === scalar_opcode::hash_next_live && count($args) === 3) {
			$types[] = 'ptr';
			$args[] = 'ptr null';
		}
		if ($step->op === scalar_opcode::hash_select && count($args) === 3) {
			$types[] = 'ptr';
			$args[] = 'ptr null';
		}
		if ($table === 'hash_record' && $step->op === scalar_opcode::hash_append) {
			$types[] = 'i64';
			$record = $step->arguments[1]->type;
			$args[] = "i64 ptrtoint (ptr getelementptr (%$record, ptr null, i32 1) to i64)";
		}
		if (in_array($table, ['hash_record', 'hash_record_string'], true) && in_array($step->op, [scalar_opcode::hash_insert_record, scalar_opcode::hash_set], true)) {
			$types[] = 'i64';
			$record = $step->arguments[2]->type;
			$args[] = "i64 ptrtoint (ptr getelementptr (%$record, ptr null, i32 1) to i64)";
			$types[] = 'ptr';
			$args[] = $step->record_drop === null ? 'ptr null' : 'ptr @drop_' . $step->record_drop->record;
		}
		$this->scalar_helpers[$name] = "declare $return @$name(" . implode(', ', $types) . ")\n";
		$this->scalar_helpers[$table] = "declare void @scpp_{$table}_drop(ptr) nounwind\n";
		return $flow->call("$return @$name(" . implode(', ', $args) . ')', $step->result, $actions);
	}
}
