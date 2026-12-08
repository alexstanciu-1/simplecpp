<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Native operations for one LLVM record-table layout. Keys use the existing private hash ABI. */
final readonly class Llvm_Record_Table
{
	public function __construct(public lowered_record_table $table, private lowered_layout $layout) {}

	public function adapter(): string
	{
		$table = $this->table;
		$prefix = 'scpp_' . $table->name;
		$string_key = $table->kind === builtin_drop::hash_record_string;
		$key = $string_key ? 'scpp::string' : 'int64_t';
		$input = $string_key ? 'const key_type* k' : 'key_type k';
		$k = $string_key ? '*k' : 'k';
		$policy = $string_key ? 'string_identity' : 'integer_identity';
		$text = "namespace {$prefix}_abi {\nstruct row {\n";
		foreach ($this->layout->fields as $field => $kind) {
			$type = match ($kind) {
				'i8', 'bool' => 'int8_t', 'u8' => 'uint8_t', 'i16' => 'int16_t', 'u16' => 'uint16_t',
				'i32' => 'int32_t', 'u32' => 'uint32_t', 'i64' => 'int64_t', 'u64' => 'uint64_t', 'f64' => 'double',
				'shared' => 'scpp::application_control*', 'string' => 'scpp::string', 'vector' => 'scpp::vector_int64',
			};
			$text .= "    $type f_$field;\n";
			// LLVM reserves four aligned words for a vector field. Padding is never a copied member.
			if ($kind === 'vector') $text .= "    static_assert(sizeof(scpp::vector_int64) == 24 && alignof(scpp::vector_int64) == 8);\n    uint64_t : 64;\n";
		}
		$text .= "};\nusing key_type = $key;\n";
		$value = 'row';
		if ($table->authored_drop) {
			$text .= "extern \"C\" void {$prefix}_destruct(const void*) noexcept;\n";
		}
		if ($table->authored_drop || $table->shared_fields) {
			$parameters = ['row', $table->authored_drop ? "{$prefix}_destruct" : 'nullptr'];
			foreach ($table->shared_fields as $field) $parameters[] = "&row::f_$field";
			$value = 'scpp_ir::stored_record<' . implode(', ', $parameters) . '>';
		}
		$text .= "using table_type = scpp_ir::application_hash<key_type, $value, scpp_ir::$policy>;\n"
			. "static_assert(sizeof(table_type) == sizeof(void*) && alignof(table_type) == alignof(void*));\n";
		$set = $table->authored_drop ? 'set_value' : 'set';
		$text .= <<<CPP
extern "C" void {$prefix}_init(void* p) { new(p) table_type(); }
extern "C" void {$prefix}_copy(void* p, const table_type* s) { new(p) table_type(*s); }
extern "C" void {$prefix}_assign(table_type* p, const table_type* s) { *p = *s; }
extern "C" void {$prefix}_take(table_type* p, table_type* s) { p->take(*s); }
extern "C" void {$prefix}_drop(table_type* p) { p->~table_type(); }
extern "C" void {$prefix}_reserve(table_type* p, int64_t n) { p->reserve(n); }
extern "C" void {$prefix}_require_absent(const table_type* p, $input) { scpp_ir::require_absent(*p, $k); }
extern "C" void {$prefix}_set(table_type* p, $input, const row* v) { p->$set($k, *v); }
extern "C" void {$prefix}_read(const table_type* p, $input, row* v) { p->read_value($k, *v); }
extern "C" int64_t {$prefix}_remove(table_type* p, $input) { return p->remove($k); }
extern "C" int64_t {$prefix}_has(const table_type* p, $input) { return p->has($k); }
extern "C" int64_t {$prefix}_size(const table_type* p) { return p->size(); }
extern "C" int64_t {$prefix}_iteration_limit(const table_type* p) { return p->iteration_limit(); }
extern "C" int64_t {$prefix}_iteration_next(table_type* p, int64_t* pos, int64_t end, key_type* k, row* v) { return p->advance(*pos, end, k, v); }
extern "C" int64_t {$prefix}_iteration_value(table_type* p, int64_t* pos, int64_t end, row* v) { return p->advance(*pos, end, static_cast<key_type*>(nullptr), v); }
extern "C" int64_t {$prefix}_select(table_type* p, int64_t* pos, int64_t end, key_type* k) { return p->select(*pos, end, k); }
extern "C" row* {$prefix}_current(table_type* p, const int64_t* pos) { return &p->current(*pos); }

CPP;
		if ($table->authored_drop) $text .= "extern \"C\" void {$prefix}_insert(table_type* p, $input, const row* v) { p->insert_value($k, *v); }\n";
		return $text . "}\n";
	}
}
