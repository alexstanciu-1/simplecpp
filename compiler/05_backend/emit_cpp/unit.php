<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/function.php';
require_once __DIR__ . '/packs.php';
require_once __DIR__ . '/sequences.php';
require_once __DIR__ . '/hashes.php';
require_once __DIR__ . '/generators.php';

/** Render the scalar instruction stream as a standalone C++ unit against the existing runtime. */
final class Scalar_Cpp
{
	use Cpp_Sequences, Cpp_Hashes;
	use Scalar_Cpp_Function, Scalar_Cpp_Packs, Cpp_Generators;

	/** PROPERTIES */
	/** @var array<string,string> */
	private array $declarations = [];
	/** @var array<string,string> Published headers used by this unit. */
	private array $module_headers = [];
	/** @var array<string,bool> */
	private array $defined_drops = [];
	private string $definitions = '';
	/** @var array<string,lowered_layout> */
	private array $layouts = [];
	/** @var array<string,bool> */
	private array $type_ids = [];
	/** @var array<string,list<string>> */
	private array $type_sets = [];
	/** @var array<string,bool> */
	private array $interface_ids = [];
	/** @var array<string,array<string,scalar_signature>> */
	private array $implementations = [];
	/** @var array<string,lowered_layout> */
	private array $owned_layouts = [];
	/** @var array<string,scalar_place> */
	private array $imports = [];
	/** @var array<string,lowered_global> */
	private array $storage = [];
	private string $cleanup_types = '';
	private bool $uses_errors = false;
	private bool $uses_carriers = false;
	private array $box_types = [];
	private bool $uses_tasks = false;
	private bool $uses_owners = false;
	private bool $uses_callable_check = false;
	private bool $uses_byte_conversion = false;
	private bool $uses_repeat = false;
	private bool $uses_output = false;
	private bool $throws = false;
	private array $sequence_layouts = [];
	private bool $uses_callback_tables = false;
	private bool $uses_application_hashes = false;
	private bool $uses_callback_views = false;
	private bool $uses_hashes = false;
	private bool $uses_sequences = false;
	private bool $uses_fixed = false;
	private bool $uses_pack = false;
	private bool $uses_parallel = false;
	private bool $has_entry = false;
	private bool $uses_arguments = false;

	/** CONSTRUCTOR */
	public function __construct(private readonly bool $cross_unit = false)
	{
	}

	/** METHODS */
	/** Emit the nonthrowing destructor used by this unit. */
	public function destructor(lowered_destructor $drop): void
	{
		if (isset($this->defined_drops[$drop->record])) return;
		$this->defined_drops[$drop->record] = true;
		$this->layouts += $drop->receiver_layouts;
		$guard = $drop->has_fields ? 'cleanup_' . $drop->record : $drop->record;
		$this->cleanup_types .= $drop->has_fields
			? "struct $guard {\n    const void* receiver;\n    ~$guard() noexcept { if (receiver) drop(receiver); }\n    static void drop([[maybe_unused]] const void* self) noexcept {\n"
			: "struct $guard {\n    ~$guard() noexcept { drop(); }\n    static void drop() noexcept {\n";
		foreach ($drop->outputs as $out) {
			$this->cleanup_types .= $out instanceof lowered_drop_field
				? "        scpp::echo_int(static_cast<const $drop->record*>(self)->" . self::field_name($out->field) . ");\n"
				: '        scpp::echo_bytes(' . self::literal($out) . ', ' . strlen($out) . ");\n";
		}
		$this->cleanup_types .= "    }\n};\n";
	}

	/** Read selected fields through a synchronous opaque model borrow. */
	public function selector(Lowered_Selector $selector): void
	{
		$this->layouts += $selector->layouts;
		$id = Lowered_Declarations::symbol($selector->model);
		$this->type_ids[$id] = $this->uses_owners = true;
		$borrow = 'scpp_select_' . $selector->catalog . '_borrow';
		$this->definitions .= "extern \"C\" const void* $borrow(scpp::application_control* owner) {\n"
			. "    return scpp_ir::borrow_model(owner, &type_$id);\n}\n";
		foreach ($selector->projections() as $field) {
			$type = match ($field->type) { 'i64' => 'int64_t', 'u64' => 'uint64_t', default => 'const void*' };
			$read = "static_cast<const {$field->parent->name}*>(model)->" . implode('.', array_map(static fn($part) => self::field_name($part[0]), $field->path));
			if ($field->nullable_scalar) $read = "($read.f_present ? &$read.f_payload : nullptr)";
			elseif ($field->type === 'shared') {
				$this->uses_owners = true;
				$read = $field->optional ? "($read ? scpp_ir::require($read) : nullptr)" : "scpp_ir::require($read)";
			} elseif ($type === 'const void*') $read = '&' . $read;
			$this->definitions .= "extern \"C\" $type $field->symbol(const void* model) { return $read; }\n";
			if ($field->sequence_element !== null) {
				$element = $field->sequence_element;
				$this->definitions .= "extern \"C\" int64_t {$field->symbol}_size(const void* values) { return static_cast<const scpp_ir::sequence*>(values)->size(); }\n";
				$slot = 'static_cast<const scpp_ir::sequence*>(values)->slot(index, ';
				$body = $element === 'shared'
					? "auto owner = *reinterpret_cast<const scpp_ir::sequence_owner*>({$slot}sizeof(scpp_ir::sequence_owner))); return " . ($field->optional ? 'owner ? scpp_ir::require(owner) : nullptr' : 'scpp_ir::require(owner)')
					: "return {$slot}sizeof($element))";
				$this->definitions .= "extern \"C\" const void* {$field->symbol}_at(const void* values, int64_t index) { $body; }\n";
			}
		}
	}

	public function storage(lowered_global $global): void
	{
		$this->storage[$global->name] = $global;
	}

	/** Render one definition and record its direct dependencies. */
	public function function(scalar_function $fn): void
	{
		foreach ($fn->closures as $closure) $this->function($closure);
		foreach ([$fn->signature, ...$fn->signatures] as $contract) {
			foreach ($contract->native_headers as $header) $this->module_headers[$header] = "#include <$header>\n";
			if (in_array($contract->output, ['vector', 'vector_string'], true) || in_array('vector_string', $contract->parameter_types, true)) $this->uses_pack = true;
			if (in_array('mixed', $contract->parameter_types, true)) $this->box_types['mixed'] = true;
			if (in_array($contract->output, ['result_int64', 'exception'], true) || array_intersect(['exception', 'result_int64'], $contract->parameter_types)) $this->uses_errors = true;
		}
		$this->uses_tasks = $this->uses_tasks || $fn->signature->async;
		foreach ($fn->destructors as $drop) $this->destructor($drop);
		if (in_array('pack', $fn->signature->inputs, true) || in_array('vector', $fn->signature->parameter_types, true)) $this->uses_pack = true;
		if ($fn->signature->name === '@entry') $this->has_entry = true;
		if (in_array('callback_view', $fn->signature->parameter_types, true)) $this->uses_callback_views = true;
		if ($fn->signature->owner_payloads || $fn->signature->owner_result_payload !== null) $this->uses_owners = true;
		if ($fn->signature->output === 'string' || in_array('string', $fn->signature->parameter_types, true)) $this->uses_repeat = true;
		foreach ($fn->signatures as $name => $callee) {
			if (in_array('callback_view', $callee->parameter_types, true)) $this->uses_callback_views = true;
			if ($callee->owner_payloads || $callee->owner_result_payload !== null) $this->uses_owners = true;
			if (in_array('vector', $callee->parameter_types, true)) $this->uses_pack = true;
			if ($callee->output === 'string' || in_array('string', $callee->parameter_types, true)) $this->uses_repeat = true;
			$this->declarations[$name] = self::signature($callee) . ";\n";
		}
		$this->layouts += $fn->layouts;
		$this->type_ids += $fn->type_ids;
		$this->type_sets += $fn->type_sets;
		$this->interface_ids += $fn->interface_ids;
		$this->implementations += $fn->implementations;
		$this->owned_layouts += $fn->owned_layouts;
		$this->imports += $fn->globals;
		$this->definitions .= $this->definition($fn);
	}

	/** Emit the concrete layouts and addressable symbols needed by this unit. */
	private function declarations(): string
	{
		$text = '';
		foreach ($this->type_ids as $id => $_) $text .= "inline constexpr char type_$id = 0;\n";
		foreach ($this->type_sets as $id => $ids) {
			$text .= "inline constexpr const char* members_$id" . '[] = {' . implode(', ', array_map(static fn($v) => "&type_$v", $ids)) . ", nullptr};\n";
		}
		$declared = [];
		foreach ($this->layouts as $layout) {
			$declared[$layout->name] = true;
			foreach ($layout->slots as $slot) {
				foreach ($slot->parameter_types as $type) {
					if (!str_starts_with($type, 'r_') || isset($declared[$type])) continue;
					$text .= "struct $type;\n";
					$declared[$type] = true;
				}
			}
			$text .= "struct $layout->name {\n";
			foreach ($layout->fields as $field => $type) {
				if (str_starts_with($type, 'bytes_')) {
					$text .= '    unsigned char ' . self::field_name($field) . '[' . substr($type, 6) . "];\n";
				} elseif ($type === 'sequence') {
					$element = $layout->sequence_elements[$field];
					$descriptor = $element === 'shared' ? 'scpp_ir::shared_elements' : "scpp::detail::vector_element_layout<$element>";
					$text .= '    scpp_ir::sequence ' . self::field_name($field) . "{{$descriptor}};\n";
				} elseif ($type === 'method') {
					$slot = $layout->slots[$field];
					$text .= '    ' . ($slot->void ? 'void' : self::result_type($slot->output)) . ' (*' . self::field_name($field) . ')(' . self::method_parameters($slot, false) . "void*);\n";
				} else $text .= '    ' . self::result_type($type) . ' ' . self::field_name($field) . ";\n";
			}
			$text .= "};\n";
		}
		$text .= $this->cleanup_types;
		foreach ($this->owned_layouts as $layout) {
			$text .= "inline void destroy_$layout->name([[maybe_unused]] void* raw) noexcept {\n";
			if (isset($this->defined_drops[$layout->name])) $text .= "    cleanup_{$layout->name}::drop(raw);\n";
			foreach (array_reverse($layout->fields, true) as $field => $type) {
				if ($type === 'shared') $text .= "    scpp_ir::drop_shared(static_cast<$layout->name*>(raw)->f_$field);\n";
			}
			$text .= "}\n";
		}
		foreach (array_diff_key($this->imports, $this->storage) as $place) $text .= "extern int64_t $place->name;\n";
		foreach ($this->storage as $global) $text .= "int64_t $global->name = " . self::operand($global->initial) . ";\n";
		return $text;
	}

	/** Emit each concrete table after its target functions have been declared. */
	private function interface_tables(): string
	{
		$text = '';
		foreach ($this->interface_ids as $name => $_) $text .= "inline constexpr char slot_$name = 0;\n";
		foreach ($this->implementations as $id => $methods) {
			$text .= "inline const scpp_ir::method_entry methods_$id" . "[] = {\n";
			foreach ($methods as $name => $target) $text .= "    {&slot_$name, reinterpret_cast<scpp_ir::erased_method>(" . self::method_thunk($target) . ")},\n";
			$text .= "    {nullptr, nullptr}\n};\n";
		}
		return $text;
	}

	/** Assemble declarations and definitions for this source unit. */
	public function finish(): string
	{
		foreach ($this->layouts as $layout) {
			if (in_array('nullable_string', $layout->fields, true)) $this->uses_carriers = true;
			if ($layout->sequence_elements) $this->uses_sequences = true;
			if (array_intersect($layout->fields, lowered_layout::HASH_MEMBERS)) $this->uses_hashes = true;
			if ($layout->has_native_fields()) $this->module_headers['vectors'] = "#include <scpp/vectors.hpp>\n";
		}
		$scope = $this->cross_unit ? 'scpp_scalar' : '';
		$entry = $this->cross_unit ? 'scpp_scalar::entry' : 'entry';
		return ($this->uses_parallel ? file_get_contents(__DIR__ . '/../native/parallel.hpp') : '') . implode('', $this->module_headers) . ($this->uses_errors ? file_get_contents(__DIR__ . '/../native/errors.hpp') : '') . ($this->uses_carriers ? "#include <scpp/carriers.hpp>\n" : '') . implode('', array_map(static fn($type) => "#include <scpp/$type.hpp>\n", array_keys($this->box_types))) . ($this->uses_box_cursor ? file_get_contents(__DIR__ . '/../native/generator_box.hpp') : '') . ($this->uses_hash_cursor ? file_get_contents(__DIR__ . '/../native/generator_hash.hpp') : '') . ($this->uses_vector_cursor ? file_get_contents(__DIR__ . '/../native/generator_vector.hpp') : '') . ($this->uses_application_hashes ? file_get_contents(__DIR__ . '/../native/application_hash.hpp') : '') . ($this->uses_callback_tables ? file_get_contents(__DIR__ . '/../native/callback_table.hpp') : '') . ($this->uses_hashes ? "#include <scpp/hashes.hpp>\n" : "") . ($this->uses_sequences ? file_get_contents(__DIR__ . '/../native/sequence.hpp') : '') . ($this->uses_tasks ? file_get_contents(__DIR__ . '/../native/task_i64.hpp') : '') . ($this->uses_owners ? file_get_contents(__DIR__ . '/../native/owner_support.hpp') : '') . ($this->uses_callable_check ? file_get_contents(__DIR__ . '/../native/callable_support.hpp') : '') . "#include <scpp/entry.hpp>\n" . ($this->uses_fixed ? "#include <scpp/fixed_array.hpp>\n" : '') . ($this->uses_pack ? "#include <scpp/vectors.hpp>\n" : '') . ($this->uses_arguments ? "#include <scpp/cli/argument_count.hpp>\n" : '')
			. ($this->uses_byte_conversion ? "#include <scpp/conversions.hpp>\n" : '')
			. ($this->uses_repeat ? "#include <scpp/string.hpp>\n" : '') . ($this->throws ? "#include <scpp/exception.hpp>\n" : '') . ($this->uses_output || $this->cleanup_types !== '' ? "#include <scpp/output.hpp>\n" : '')
			. "SCPP_REQUIRE_ENTRY_TARGET(31);\nnamespace $scope {\n" . ($this->uses_callback_views ? "struct callback_view { const void* context; void (*invoke)(const void*); };\n" : '') . ($this->uses_cursors ? "struct cursor_frame { int64_t resume, live; void* capture; int64_t scalar; void* iteration_owner; void* vector; int64_t position, limit; int64_t* words; void* strings; scpp_ir::control** owners; };\n" : '') . $this->declarations() . implode('', $this->sequence_layouts) . implode('', $this->declarations) . $this->interface_tables() . $this->definitions
			. "}\n" . ($this->has_entry ? "int main(int argc, char** argv) { return scpp::run_entry_with_exceptions($entry, argc, argv); }\n" : '');
	}

	/** STATIC METHODS */
	private static function field_name(string $field): string
	{
		if (str_starts_with($field, '@method_')) return substr($field, 1);
		return $field === lowered_layout::BASE ? 'base' : 'f_' . $field;
	}

	/** Encode arbitrary prepared bytes as fixed-width octal escapes. */
	private static function literal(string $bytes): string
	{
		return '"' . preg_replace_callback('/[^a-zA-Z0-9 ._\/-]/s', static fn($m) => sprintf('\\%03o', ord($m[0])), $bytes) . '"';
	}
}
