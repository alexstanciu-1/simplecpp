<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../native/record_table.php';
require_once __DIR__ . '/native_record_layout.php';

/** The shared entry point and concrete operations use the same native row declaration. */
final class Llvm_Table_Policy
{
	/** @param array<string,lowered_layout> $layouts */
	public function __construct(private table_provider $provider, private array $layouts)
	{
	}

	/** @param array<string,string> $headers */
	public function adapter(array &$headers): string
	{
		$name = $this->provider->name();
		$prefix = 'scpp_' . $name;
		$headers['generic_table'] ??= file_get_contents(__DIR__ . '/../native/generic_table.hpp');
		$headers[$prefix] ??= "namespace {$prefix}_abi {\n" . Llvm_Native_Record_Layout::declarations([$this->provider->row], $this->layouts) . "}\n";
		$args = Native_Record_Table::generic_arguments($this->provider);
		return "namespace {$prefix}_abi {\n"
			. "extern \"C\" void* scpp_table_$name(int64_t op, const void* t, int64_t index, const void* key, const void* input, void* out) {\n"
			. "    return scpp_generic::table_operation<$args>(op, t, index, key, input, out);\n}\n}\n";
	}
}

/** Native operations for one LLVM record-table layout. Keys use the existing private hash ABI. */
final readonly class Llvm_Record_Table
{
	/** @param array<string,lowered_layout> $layouts */
	public function __construct(public lowered_record_table $table, private array $layouts)
	{
	}

	/** Generate the native record-table adapter for this concrete entry layout. @param array<string,string> $headers */
	public function adapter(array &$headers): string
	{
		$table = $this->table;
		$prefix = 'scpp_' . $table->name;
		$string_key = $table->kind === builtin_drop::hash_record_string;
		$key = $string_key ? 'scpp::string' : 'int64_t';
		$input = $string_key ? 'const key_type* k' : 'key_type k';
		$k = $string_key ? '*k' : 'k';
		$policy = $string_key ? 'string_identity' : 'integer_identity';
		$headers[$prefix] ??= "namespace {$prefix}_abi {\n" . Llvm_Native_Record_Layout::declarations([$table->element], $this->layouts) . "}\n";
		$text = "namespace {$prefix}_abi {\nusing row = $table->element;\nusing key_type = $key;\n";
		if ($table->authored_drop) $text .= "extern \"C\" void {$prefix}_destruct(const void*) noexcept;\n";
		$value = Native_Record_Table::value($table, $this->layouts, $table->authored_drop ? "{$prefix}_destruct" : 'nullptr');
		if ($table->optional && $table->authored_drop) {
			$text .= "extern \"C\" void {$prefix}_payload_drop(const void*) noexcept;\n";
			$value = Native_Record_Table::value($table, $this->layouts, "{$prefix}_payload_drop");
		}
		$text .= "using table_type = scpp_ir::application_hash<key_type, $value, scpp_ir::$policy>;\n"
			. "static_assert(sizeof(table_type) == sizeof(void*) && alignof(table_type) == alignof(void*));\n";
		$set = $table->optional ? "set_optional_value($k, *v)" : ($table->authored_drop ? "set_value($k, *v)" : "set($k, *v)");
		$read = $table->optional ? "at($k).copy_into(*v)" : "read_value($k, *v)";
		$input_value = $table->optional ? 'row* v' : 'const row* v';
		$text .= <<<CPP
extern "C" void {$prefix}_init(void* p) { new(p) table_type(); }
extern "C" void {$prefix}_copy(void* p, const table_type* s) { new(p) table_type(*s); }
extern "C" void {$prefix}_assign(table_type* p, const table_type* s) { *p = *s; }
extern "C" void {$prefix}_take(table_type* p, table_type* s) { p->take(*s); }
extern "C" void {$prefix}_move_replace(table_type* p, table_type* s) noexcept { p->move_replace(*s); }
extern "C" void {$prefix}_drop(table_type* p) { p->~table_type(); }
extern "C" void {$prefix}_reserve(table_type* p, int64_t n) { p->reserve(n); }
extern "C" void {$prefix}_require_absent(const table_type* p, $input) { scpp_ir::require_absent(*p, $k); }
extern "C" void {$prefix}_set(table_type* p, $input, $input_value) { p->$set; }
extern "C" void {$prefix}_read(const table_type* p, $input, row* v) { p->$read; }
extern "C" int64_t {$prefix}_remove(table_type* p, $input) { return p->remove($k); }
extern "C" int64_t {$prefix}_has(const table_type* p, $input) { return p->has($k); }
extern "C" int64_t {$prefix}_size(const table_type* p) { return p->size(); }
extern "C" int64_t {$prefix}_iteration_limit(const table_type* p) { return p->iteration_limit(); }
extern "C" int64_t {$prefix}_iteration_next(table_type* p, int64_t* pos, int64_t end, key_type* k, row* v) { return p->advance(*pos, end, k, v); }
extern "C" int64_t {$prefix}_iteration_value(table_type* p, int64_t* pos, int64_t end, row* v) { return p->advance(*pos, end, static_cast<key_type*>(nullptr), v); }
extern "C" int64_t {$prefix}_select(table_type* p, int64_t* pos, int64_t end, key_type* k) { return p->select(*pos, end, k); }

CPP;
		if ($table->optional) $text .= "extern \"C\" int64_t {$prefix}_has_value(const table_type* p, $input) { return p->has_value($k); }\n";
		else $text .= "extern \"C\" row* {$prefix}_current(table_type* p, const int64_t* pos) { return &p->current(*pos); }\n";
		if ($table->authored_drop && !$table->optional) $text .= "extern \"C\" void {$prefix}_insert(table_type* p, $input, const row* v) { p->insert_value($k, *v); }\n";
		return $text . "}\n";
	}

	/** Generate the native callback that destroys a stored record entry. */
	public function destructor(): string
	{
		$table = $this->table;
		if ($table->optional) {
			$step = $table->drops[0];
			$arguments = $this->layouts[$step->layout]->fields ? 'ptr %record' : '';
			return "define weak_odr void @scpp_{$table->name}_payload_drop(ptr %record) nounwind {\n"
				. "  call void @drop_$step->layout($arguments)\n  ret void\n}\n";
		}
		$text = "define weak_odr void @scpp_{$table->name}_destruct(ptr %record) nounwind {\n";
		foreach ($table->drops as $i => $step) {
			$type = $table->element;
			$receiver = '%record';
			$indices = '';
			foreach ($step->path as $field) {
				$layout = $this->layouts[$type];
				$indices .= ', i32 ' . array_search($field, array_keys($layout->fields), true);
				$type = $layout->fields[$field];
			}
			if ($indices !== '') {
				$receiver = "%member$i";
				$text .= "  $receiver = getelementptr %$table->element, ptr %record, i32 0$indices\n";
			}
			$callback = isset($this->layouts[$table->element]->completed_members[$step->layout]) ? 'finish_' : 'drop_';
			$text .= "  call void @$callback{$step->layout}(ptr $receiver)\n";
		}
		return $text . "  ret void\n}\n";
	}

}
