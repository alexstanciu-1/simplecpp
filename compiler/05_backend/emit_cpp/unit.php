<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../native/box_export.php';
require_once __DIR__ . '/dump.php';
require_once __DIR__ . '/../native/record_table.php';
require_once __DIR__ . '/../cpp_support/partitions.php';
require_once __DIR__ . '/../cpp_support/restricted_union.php';

require_once __DIR__ . '/function.php';
require_once __DIR__ . '/packs.php';
require_once __DIR__ . '/task_record.php';
require_once __DIR__ . '/sequences.php';
require_once __DIR__ . '/hashes.php';
require_once __DIR__ . '/generators.php';
require_once __DIR__ . '/record_decoder.php';

/** Render the scalar instruction stream as a standalone C++ unit against the existing runtime. */
final class Scalar_Cpp
{
	use Cpp_Dumps;
	use Cpp_Sequences, Cpp_Hashes;
	use Scalar_Cpp_Function, Scalar_Cpp_Packs, Cpp_Generators, Scalar_Cpp_Record_Decoder;

	/** PROPERTIES */
	/** Shared with the lowered unit until its final preamble has been assembled. */
	private Runtime_Requirements $requirements;
	/** @var array<string,string> */
	private array $declarations = [];
	/** @var array<string,string> Published headers used by this unit. */
	private array $module_headers = [];
	/** @var array<string,string> Capture-free adapters used by this unit. */
	private array $shared_adapters = [];
	/** @var array<string,string> */
	private array $dump_visitors = [];
	/** @var array<string,string> Task definitions requiring a complete application layout. */
	private array $record_tasks = [];
	/** @var array<string,lowered_record_table> */
	private array $record_tables = [];
	private bool $uses_stored_optional = false;
	/** @var array<string,lowered_destructor> */
	private array $defined_drops = [];
	private string $definitions = '';
	/** @var array<string,string> Partitionable definitions keyed by stable lowered signature. */
	private array $partition_definitions = [];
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
	/** @var array<string,bool> */
	private array $box_types = [];
	private bool $uses_tasks = false;
	private bool $uses_owners = false;
	private bool $uses_exact_owners = false;
	private bool $physical_owners = false;
	private bool $uses_callable_check = false;
	private bool $uses_integer_conversion = false;
	private bool $uses_string_storage = false;
	private bool $uses_string_library = false;
	private bool $uses_output = false;
	private bool $throws = false;
	/** @var array<string,string> */
	private array $sequence_layouts = [];
	private bool $uses_callback_tables = false;
	private bool $uses_application_hashes = false;
	private bool $uses_weak_hashes = false;
	private bool $uses_callback_views = false;
	private bool $uses_hashes = false;
	private bool $uses_sparse = false;
	private bool $uses_sequences = false;
	private bool $uses_buffer_range = false;
	private bool $uses_inline_buffers = false;
	private bool $uses_destination_append = false;
	private bool $uses_fixed = false;
	private bool $uses_pack = false;
	private bool $uses_parallel = false;
	private bool $has_entry = false;
	private bool $uses_arguments = false;

	private bool $cross_unit;
	private ?Cpp_Native_Models $native_models;
	private string $application_scope;
	private bool $partitionable;
	private int $entry_digits /** uint8 */;
	private ?string $sequence_header;
	private ?string $literal_failure;
	private ?string $exception_failure;

	/** CONSTRUCTOR */
	/** Direct IR clients can emit individual functions before attaching a complete source unit. */
	public function __construct(bool $cross_unit = false, ?Cpp_Native_Models $native_models = null,
		string $application_scope = 'scpp_scalar', bool $partitionable = false,
		int $entry_digits /** uint8 */ = 31, ?string $sequence_header = null,
		?string $literal_failure = null, ?string $exception_failure = null)
	{
		$this->cross_unit = $cross_unit;
		$this->native_models = $native_models;
		$this->application_scope = $application_scope;
		$this->partitionable = $partitionable;
		$this->entry_digits = $entry_digits;
		$this->sequence_header = $sequence_header;
		$this->literal_failure = $literal_failure;
		$this->exception_failure = $exception_failure;
		$this->requirements = new Runtime_Requirements();
	}

	/** METHODS */
	/** Register the SDK file at include selection, before assembling the source text. */
	private function header(string $path): string
	{
		if (str_starts_with($path, 'scpp/')) $this->requirements->need("header:$path", 'C++ include');
		return "#include <$path>\n";
	}

	/** Each output binding uses the same header, with separate physical implementations. */
	private function output(string $role, string $call): string
	{
		$this->uses_output = true;
		$this->requirements->need($role, 'C++ output');
		return $call;
	}

	/** The explicit check and a checked return share one exit binding. */
	private function checked_exit(string $value): string
	{
		$this->requirements->need('entry', 'C++ checked exit');
		return "scpp::entry_exit_checked($value)";
	}

	/** Emit the lowered definitions belonging to this source. */
	public function unit(structured_unit $unit): void
	{
		$this->requirements = $unit->requirements;
		$this->physical_owners = isset($unit->primitives['roles']);
		if ($unit->algorithms || $unit->shared_imports) {
			require_once __DIR__ . '/generics.php';
			$this->module_headers['generic_storage'] ??= file_get_contents(__DIR__ . '/../native/generic_storage.hpp');
			foreach ($unit->descriptors as $name => $projection) {
				if ($projection === generic_collection_layout::compact) $this->buffer_dependencies(substr($name, 8));
				if ($name === 'equal_text') {
					$this->uses_string_library = true;
					$this->definitions .= "static int64_t g_equal_text(const void* a, const void* b) { return scpp::str::compare_bytes(*static_cast<const scpp::string*>(a), *static_cast<const scpp::string*>(b), false) == 0; }\n";
				} elseif ($projection instanceof lowered_equality) $this->definitions .= Cpp_Generics::equality($name, $projection);
				if ($projection instanceof table_provider) {
					$this->module_headers['hashes'] = $this->header('scpp/hashes.hpp');
					if ($projection->kind === 'hash_owner') $this->uses_application_hashes = true;
					$this->module_headers['generic_table'] ??= file_get_contents(__DIR__ . '/../native/generic_table.hpp');
				}
				if ($projection instanceof lowered_element_layout && $projection->owner) $this->uses_owners = true;

			}
			$this->definitions .= Cpp_Generics::algorithms($unit, $this->definition(...), $this->module_headers);
			if (isset($this->module_headers['dense_vector'])) {
				$this->requirements->need('header:scpp/detail/shared_vector_storage.hpp', 'C++ generic parameter');
			}
		}
		foreach ($unit->symbols as $symbol) {
			if ($symbol instanceof structured_function_symbol) {
				if (!$symbol->abstract) $this->function($symbol->body);
			} elseif ($symbol instanceof lowered_generator) $this->generator($symbol);
			elseif ($symbol instanceof lowered_destructor) $this->destructor($symbol);
			elseif ($symbol instanceof lowered_global) $this->storage($symbol);
			elseif (!$symbol instanceof structured_record_symbol && !$symbol instanceof lowered_constant && !$symbol instanceof lowered_constant_table) {
				throw new \LogicException('Unknown lowered C++ unit symbol ' . $symbol::class);
			}
		}
	}

	/** Emit the nonthrowing destructor used by this unit. */
	public function destructor(lowered_destructor $drop): void
	{
		if (isset($this->defined_drops[$drop->record])) return;
		$this->defined_drops[$drop->record] = $drop;
		$this->layouts += $drop->receiver_layouts;
		$guard = 'cleanup_' . $drop->record;
		if ($drop->callable !== null) $this->cleanup_types .= self::signature($drop->callable) . ";\n";
		$this->cleanup_types .= $drop->needs_receiver()
			? "struct $guard {\n    const void* receiver;\n    ~$guard() noexcept { if (receiver) drop(receiver); }\n    static void drop([[maybe_unused]] const void* self) noexcept {\n"
			: "struct $guard {\n    ~$guard() noexcept { drop(); }\n    static void drop() noexcept {\n";
		if ($drop->callable !== null) $this->cleanup_types .= "        fn_{$drop->callable->name}(*static_cast<$drop->record*>(const_cast<void*>(self)));\n";
		foreach ($drop->outputs as $out) {
			$this->requirements->need($out instanceof lowered_drop_field ? 'integer-output' : 'text-output', "destructor $drop->record");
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
			$type = match ($field->type) {
				'i64' => 'int64_t', 'u64' => 'uint64_t', default => 'const void*'
			};
			$layout = $field->parent;
			$path = [];
			foreach ($field->path as [$name]) {
				$path[] = $this->projected_field($layout->name, $name);
				$layout = $this->layouts[$layout->fields[$name]] ?? null;
			}
			$read = "static_cast<const {$field->parent->name}*>(model)->" . implode('.', $path);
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

	/** Register the global slot and its dependent layouts before emitting the unit. */
	public function storage(lowered_global $global): void
	{
		$this->storage[$global->name] = $global;
		$this->layouts += $global->layouts;
		if (lowered_layout::carrier_layout_name($global->type)) $this->layouts[$global->type] ??= lowered_layout::scalar_carrier($global->type);
		if (isset(type_registry::BOXED_STORAGE[$global->type])) $this->box_types[$global->type] = true;
		if ($global->type === 'string') $this->uses_string_storage = true;
		if ($global->type === 'nullable_string') $this->uses_carriers = true;
	}

	/** An empty outer buffer can be the only reference to its child's owner or native header. */
	private function buffer_dependencies(string $owner): void
	{
		$this->requirements->need('compact-buffers', "C++ buffer $owner");
		if (compact_buffer::extent($owner)) $this->uses_inline_buffers = true;
		$child = compact_buffer::child($owner);
		if (str_starts_with($child, 'compact_')) $this->buffer_dependencies(substr($child, 8));
		if (($header = lowered_layout::NATIVE_FIELDS[$child] ?? null) !== null) $this->module_headers[$header] = $this->header($header);
	}

	/** Render one definition and record its direct dependencies. */
	public function function(scalar_function $fn): void
	{
		foreach ($fn->places as $place) {
			if ($place->buffer !== null) $this->buffer_dependencies($place->buffer);
			elseif ($place->inline_slots) $this->uses_inline_buffers = true;
		}
		foreach ($fn->closures as $closure) $this->function($closure);
		$this->record_tables += $fn->record_tables;
		foreach ($fn->record_tables as $table) {
			if (!$table->optional) continue;
			$this->uses_stored_optional = true;
			break;
		}
		if ($fn->record_tables) $this->uses_application_hashes = true;
		foreach ([$fn->signature, ...$fn->signatures] as $contract) {
			foreach ($contract->buffers as $owner) $this->buffer_dependencies($owner);
			if ($contract->output === 'cursor_frame' || in_array('cursor_frame', $contract->parameter_types, true))
				$this->uses_cursors = $this->uses_owners = true;
			foreach ($contract->callbacks as $callback) {
				if ($callback->owner_payloads || $callback->owner_result_payload !== null) $this->uses_owners = true;
			}
			foreach ([...$contract->parameter_types, $contract->output] as $kind) {
				if (lowered_weak_hash::uses_storage($kind)) $this->uses_weak_hashes = true;
			}
			if (array_any([...$contract->parameter_types, $contract->output], self::needs_hash_aliases(...))) $this->uses_application_hashes = true;
			if (in_array('optional_owner_hash', $contract->parameter_types, true) || $contract->output === 'optional_owner_hash') $this->uses_application_hashes = true;
			if (array_intersect(['hash_integer_sequence', 'hash_string_sequence'], [...$contract->parameter_types, $contract->output]) || in_array('optional_sequence', $contract->parameter_types, true) || $contract->output === 'optional_sequence' || $contract->sequence_element !== null || in_array('sequence', $contract->parameter_types, true)) $this->uses_sequences = true;
			if ($contract->async && ($contract->record_table !== null || $contract->sequence_element !== null)) {
				$name = 'task_' . $contract->output;
				$this->record_tasks[$name] ??= \Scpp\Api\asyncTaskHeader(
					new cpp_task_record($contract->output, $contract->record_table !== null
						? ($this->cross_unit ? $this->application_scope : '') : 'scpp_ir'), $name, true, 'scpp_ir', standalone: false);
			} elseif ($contract->owned_task_result()) {
				$name = 'task_' . $contract->output;
				if (!isset($this->module_headers[$name])) {
					$native = match ($contract->output) {
						'vector' => type_vector_int64::instance(),
						'hash_int64' => type_hash_int64_int64::instance(),
						default => type_registry::resolve($contract->output) ?? throw new \LogicException('Missing task result provider'),
					};
					$this->module_headers[$name] = \Scpp\Api\asyncTaskHeader(new cpp_concrete_type($native, ''), $name, true, 'scpp_ir', standalone: false);
				}
			}
			foreach ($contract->callbacks as $callback) {
				if (array_intersect(['vector', 'vector_string'], $callback->parameter_types)) $this->uses_pack = true;
				foreach ($callback->native_headers as $header) $this->module_headers[$header] = $this->header($header);
			}
			foreach ($contract->native_headers as $header) $this->module_headers[$header] = $this->header($header);
			if (in_array($contract->output, ['vector', 'vector_string'], true) || in_array('vector_string', $contract->parameter_types, true)) $this->uses_pack = true;
			foreach ($contract->parameter_types as $kind) if (isset(type_registry::BOXED_STORAGE[$kind])) $this->box_types[$kind] = true;
			if (in_array($contract->output, ['result_int64', 'exception'], true) || array_intersect(['exception', 'result_int64'], $contract->parameter_types)) $this->uses_errors = true;
		}
		$this->uses_tasks = $this->uses_tasks || $fn->signature->async;
		foreach ($fn->destructors as $drop) $this->destructor($drop);
		if (in_array('pack', $fn->signature->inputs, true) || in_array('vector', $fn->signature->parameter_types, true)) $this->uses_pack = true;
		if ($fn->signature->name === '@entry') $this->has_entry = true;
		if (in_array('callback_view', $fn->signature->parameter_types, true)) $this->uses_callback_views = true;
		if ($fn->signature->owner_payloads || $fn->signature->owner_result_payload !== null) $this->uses_owners = true;
		if ($fn->signature->output === 'string' || in_array('string', $fn->signature->parameter_types, true)) $this->uses_string_storage = true;
		foreach ($fn->signatures as $name => $callee) {
			if (in_array('callback_view', $callee->parameter_types, true)) $this->uses_callback_views = true;
			if ($callee->owner_payloads || $callee->owner_result_payload !== null) $this->uses_owners = true;
			if (in_array('vector', $callee->parameter_types, true)) $this->uses_pack = true;
			if ($callee->output === 'string' || in_array('string', $callee->parameter_types, true)) $this->uses_string_storage = true;
			if ($callee->async && !$callee->owned_task_result()) $this->module_headers['task_forward'] = "namespace scpp_ir { struct task_i64; }\n";
			$this->declarations[$name] = self::signature($callee) . ";\n";
		}
		$this->layouts += $fn->layouts;
		$this->type_ids += $fn->type_ids;
		$this->type_sets += $fn->type_sets;
		$this->interface_ids += $fn->interface_ids;
		$this->implementations += $fn->implementations;
		$this->owned_layouts += $fn->owned_layouts;
		$this->imports += $fn->globals;
		foreach ($fn->globals as $place) {
			if (isset(type_registry::BOXED_STORAGE[$place->type])) $this->box_types[$place->type] = true;
			if ($place->type === 'string') $this->uses_string_storage = true;
			if ($place->type === 'nullable_string') $this->uses_carriers = true;
		}
		$definition = $this->definition($fn);
		if ($this->partitionable) $this->partition_definitions[self::signature($fn->signature)] = $definition;
		else $this->definitions .= $definition;
		if ($this->cross_unit && $fn->signature->async && $fn->signature->output === 'i64' && !$fn->signature->owned_task_result()) {
			$args = array_map(static fn($i) => "p$i", array_keys($fn->signature->inputs));
			$this->definitions .= self::signature($fn->signature, blocking: true) . " { return scpp_ir::wait_task(fn_"
				. $fn->signature->name . '(' . implode(', ', $args) . ")); }\n";
		}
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
		foreach ($this->layouts as $layout) if ($layout->stored_value !== null) {
			$text .= "inline void destroy_stored_$layout->name(const void*) noexcept;\n";
		}
		foreach ($this->native_models?->names ?? [] as $layout => $native) {
			$text .= "using $layout = $native;\n";
			$declared[$layout] = true;
		}
		foreach ($this->layouts as $layout) {
			if (isset($this->native_models->names[$layout->name])) continue;
			if ($layout->provider) {
				$text .= "using $layout->name = scpp::{$layout->provider->value};\n";
				$declared[$layout->name] = true;
				continue;
			}
			$declared[$layout->name] = true;
			foreach ($layout->slots as $slot) {
				foreach ([$slot->output, ...$slot->parameter_types] as $type) {
					if (isset($declared[$type]) || (!str_starts_with($type, 'r_') && !lowered_layout::carrier_layout_name($type))) continue;
					$text .= "struct $type;\n";
					$declared[$type] = true;
				}
			}
			if ($layout->union_words !== 0) {
				$text .= Cpp_Restricted_Union::declaration($layout, self::result_type(...));
				continue;
			}
			$text .= "struct $layout->name {\n";
			foreach ($layout->fields as $field => $type) {
				if (str_starts_with($field, lowered_layout::COMPLETE)) {
					$text .= '    ' . self::result_type($type) . ' ' . self::field_name($field) . "{};\n";
				} elseif (str_starts_with($type, 'bytes_')) {
					$text .= '    unsigned char ' . self::field_name($field) . '[' . substr($type, 6) . "];\n";
				} elseif ($compact = $layout->buffer_slot($field)) {
					$text .= '    ' . self::owner_type($compact, $layout->sparse_field($field)) . ' ' . self::field_name($field) . "{};\n";
				} elseif ($type === 'sequence') {
					$element = $layout->sequence_elements[$field];
					$descriptor = match (true) {
						($this->layouts[$element] ?? null)?->stored_value !== null => "scpp_ir::stored_value<$element, destroy_stored_$element>::layout",
						$element === 'shared', $element === 'weak' => 'scpp_ir::' . $element . '_elements',
						default => 'scpp::detail::vector_element_layout<' . $this->sequence_record_type(self::result_type($element)) . '>',
					};
					$text .= '    scpp_ir::sequence ' . self::field_name($field) . "{{$descriptor}};\n";
				} elseif ($type === 'method') {
					$slot = $layout->slots[$field];
					$text .= '    ' . self::signature_result($slot) . ' (*' . self::field_name($field) . ')(' . self::method_parameters($slot, false) . "void*);\n";
				} else {
					$table = $layout->record_tables[$type] ?? null;
					$storage = $table === null ? self::result_type($type) : Native_Record_Table::storage($table, $this->layouts, 'nullptr');
					if (field_lifetime::guarded($type)) $storage = "scpp_ir::inactive_field<$storage>";
					$text .= '    ' . $storage . ' ' . self::field_name($field) . ";\n";
				}
			}
			$children = $layout->range_fields;
			if ($children) $text .= "    static const scpp_ir::buffer_record_layout scpp_range;\n";
			$text .= "};\n";
			if ($children) {
				$name = $layout->name;
				$text .= "static_assert(__is_standard_layout($name));\ninline constexpr scpp_ir::record_field fields_$name" . "[] = {\n";
				$begin = "auto* row = ::new (p) $name{}; (void)row;";
				$count = 0;
				foreach ($layout->range_entries() as $field => [$child, $bits, $extent]) {
					++$count;
					$member = self::field_name($field);
					$text .= "    {offsetof($name, $member), &" . self::buffer_layout($child) . ", $bits, $extent},\n";
				}
				foreach ($children as $field => $_) {
					$member = self::field_name($field);
					// A trivial aggregate may be returned by value. Keep its inert words initialized.
					if ($layout->end_default($field)) $begin .= " scpp_ir::end_default(row->$member);";
				}
				$body = 'nullptr';
				if ($drop = $this->defined_drops[$name] ?? null) {
					$body = "retire_$name";
					$text .= "};\ninline void $body(const void*) noexcept;\n";
					$arg = $drop->needs_receiver() ? 'row' : '';
					$this->cleanup_types .= "inline void $body([[maybe_unused]] const void* row) noexcept { cleanup_$name::drop($arg); }\n";
				} else $text .= "};\n";
				$optional = $layout->optional_payload !== null ? 'true' : 'false';
				$text .= "inline constexpr scpp_ir::buffer_record_layout $name::scpp_range{{ sizeof($name), alignof($name),"
					. " scpp_ir::buffer_record_layout::copy, scpp_ir::buffer_record_layout::move, scpp_ir::buffer_record_layout::destroy,"
					. " scpp_ir::buffer_record_layout::shift, scpp_ir::buffer_record_layout::release }, fields_$name, [](void* p) noexcept { $begin }, " . $count . ", $body, $optional};\n";
			}
		}
		$text .= $this->cleanup_types;
		if ($this->uses_stored_optional) foreach ($this->layouts as $layout) {
			if ($layout->optional_payload === null) continue;
			$drop = $this->defined_drops[$layout->fields['payload']] ?? null;
			$callback = 'nullptr';
			if ($drop !== null) {
				$callback = "drop_stored_$layout->name";
				$parameter = $drop->needs_receiver() ? 'const void* value' : 'const void*';
				$argument = $drop->needs_receiver() ? 'value' : '';
				$text .= "inline void $callback($parameter) noexcept { cleanup_$drop->record::drop($argument); }\n";
			}
			$text .= "using stored_$layout->name = scpp_ir::stored_optional<$layout->name, $callback>;\n";
		}
		foreach ($this->layouts as $layout) if ($layout->stored_value !== null) {
			$text .= "inline void destroy_stored_$layout->name(const void* value) noexcept { cleanup_$layout->name::drop(value); }\n";
		}
		$finished = [];
		foreach ($this->layouts as $layout) $finished += $layout->completed_members;
		foreach ($finished as $name => $members) {
			if (!isset($this->defined_drops[$name])) continue;
			$text .= "struct finish_$name {\n    $name* receiver;\n    ~finish_$name() noexcept { if (receiver) drop(receiver); }\n"
				. "    static void drop($name* row) noexcept {\n        cleanup_$name::drop(row);\n";
			foreach ($members as $field => $kind) {
				$slot = 'row->' . self::field_name($field);
				$text .= $kind === 'shared' ? "        scpp_ir::drop_shared(scpp_ir::take($slot));\n" : "        $slot = {};\n";
			}
			$text .= "    }\n};\n";
		}
		foreach ($this->record_tables as $table) {
			if ($table->optional) {
				$key = $table->kind === builtin_drop::hash_record_string ? lowered_nullable_hash_key::text : lowered_nullable_hash_key::integer;
				$text .= "using $table->name = scpp_ir::application_hash<{$key->native_type()}, stored_$table->element, {$key->native_policy()}>;\n";
				continue;
			}
			$drop = 'nullptr';
			if ($table->authored_drop) {
				$drop = "drop_$table->name";
				$text .= "inline void $drop(const void* raw) noexcept {\n";
				foreach ($table->drops as $step) {
					$receiver = 'raw';
					if ($step->path) $receiver = "&static_cast<const $table->element*>(raw)->" . implode('.', array_map(self::field_name(...), $step->path));
					if (isset($this->layouts[$table->element]->completed_members[$step->layout])) {
						$text .= "    finish_{$step->layout}::drop(const_cast<$step->layout*>($receiver));\n";
					} else $text .= "    cleanup_{$step->layout}::drop($receiver);\n";
				}
				$text .= "}\n";
			}
			$text .= "using $table->name = " . Native_Record_Table::storage($table, $this->layouts, $drop) . ";\n";
		}
		foreach ($this->owned_layouts as $layout) $text .= $this->owned_destruction($layout);
		foreach (array_diff_key($this->imports, $this->storage) as $place) $text .= 'extern ' . self::result_type($place->type) . " $place->name;\n";
		foreach ($this->storage as $global) {
			if (lowered_layout::carrier_layout_name($global->type)) {
				$value = $global->initial === null ? '{}' : '{1, ' . self::operand($global->initial) . '}';
			} else $value = match ($global->type) {
				'nullable_string' => $global->initial === null ? '{}' : 'scpp::nullable_string{scpp::string{' . self::literal($global->initial) . ', ' . strlen($global->initial) . '}}',
				'vector' => !$global->words ? '{}' : '[] { scpp::int64 words[] = {' . implode(', ', array_map(self::operand(...), $global->words)) . '}; return scpp::vector_int64::from_owned(words, ' . count($global->words) . '); }()',
				'string' => 'scpp::string{' . self::literal($global->initial) . ', ' . strlen($global->initial) . '}',
				default => $global->initial === null ? '{}' : self::operand($global->initial),
			};
			if ($global->type === 'f64') $value = "__builtin_bit_cast(double, static_cast<int64_t>($value))";
			$text .= self::result_type($global->type) . " $global->name = $value;\n";
			if ($global->initializer !== null) {
				$text .= self::signature($global->initializer) . ";\n";
				$text .= "[[maybe_unused]] static const bool init_$global->name = (fn_{$global->initializer->name}(), true);\n";
			}
			if ($global->type === 'shared') $text .= "scpp_ir::scope_drop guard_$global->name{{$global->name}, scpp_ir::drop_shared};\n";
		}
		return $text;
	}

	/** Drop completed authored subobjects and unwind their storage in field order. */
	private function owned_destruction(lowered_layout $layout): string
	{
		$name = $layout->name;
		$ordered = $layout->ordered_owned_fields() ? 'true' : 'false';
		$text = "inline void destroy_fields_$name(void* raw, [[maybe_unused]] bool ordered) noexcept {\n"
			. "    [[maybe_unused]] auto* row = static_cast<$name*>(raw);\n";
		if ($layout->optional_payload !== null && ($drop = $this->defined_drops[$layout->fields['payload']] ?? null) !== null) {
			$text .= '    ' . self::optional_record_drop($drop, 'row->f_present', '&row->f_payload') . "\n";
		}
		foreach ($layout->release_fields($this->owned_layouts) as $field => $type) {
			$slot = 'row->' . $this->projected_field($name, $field);
			$flag = $layout->owned_subobjects[$field] ?? null;
			$nested = $this->owned_layouts[$type] ?? null;
			if ($flag !== null && ($drop = $this->defined_drops[$type] ?? null) !== null) {
				$text .= '    if (row->' . self::field_name($flag) . ") cleanup_$type::drop(" . ($drop->needs_receiver() ? "&$slot" : '') . ");\n";
			}
			// A native destructor releases C++ members, but raw handles still need explicit retirement.
			if ($flag !== null || ($field === lowered_layout::BASE && $layout->owned_base) || $nested?->managed_value) {
				$text .= "    destroy_fields_$type(&$slot, ordered);\n";
			} elseif (in_array($type, ['shared', 'weak'], true) && !isset($this->native_models->names[$name])) {
				$text .= "    scpp_ir::drop_$type($slot);\n";
			} elseif ($layout->native_field($field)) {
				$text .= "    if (ordered) scpp_ir::destroy_field($slot);\n";
			}
		}
		$drop = $this->defined_drops[$name] ?? null;
		$call = $drop === null ? '' : "    cleanup_$name::drop(" . ($drop->needs_receiver() ? 'raw' : '') . ");\n";
		$split = $drop !== null && ($drop->after_constructor || $layout->owned_subobjects);
		$fields = "    destroy_fields_$name(raw, $ordered);\n";
		$text .= "}\ninline void destroy_$name(void* raw) noexcept {\n" . ($split ? '' : $call) . $fields . "}\n";
		if ($drop !== null) {
			$native = $layout->ordered_owned_fields() ? '' : "    static_cast<$name*>(raw)->~$name();\n";
			$text .= "inline void destroy_completed_$name(void* raw) noexcept {\n" . $call . $fields . $native . "}\n";
		}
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

	/** Assemble this source unit. Native hosts can supply their own process entry. */
	public function finish(bool $with_main = true): string
	{
		$scope = $this->cross_unit ? $this->application_scope . '::' : '';
		if ($with_main && $this->has_entry) $this->requirements->need('entry', 'C++ main');
		return $this->preamble() . $this->definitions . "}\n"
			. ($with_main && $this->has_entry ? "int main(int argc, char** argv) { return scpp::run_entry_with_exceptions({$scope}entry, argc, argv); }\n" : '');
	}

	/** Supply the process adapter and any native support needed in a single-file build. */
	public function finish_standalone(): string
	{
		$this->requirements->need('entry', 'C++ standalone main');
		$text = $this->finish(with_main: false);
		if (!$this->has_entry) $text .= "namespace {$this->application_scope} { int entry() { return 0; } }\n";
		if ($this->uses_parallel) {
			$native = __DIR__ . '/../native/';
			$text .= file_get_contents($native . 'sequence.hpp') . Native_Record_Table::header();
			$impl = str_replace('#include "parallel_jobs.hpp"', file_get_contents($native . 'parallel_jobs.hpp'),
				file_get_contents($native . 'parallel_impl.hpp'));
			// Its generated local includes are already embedded in this translation unit.
			$text .= str_replace(["#include \"parallel.hpp\"\n", "#include \"sequence.hpp\"\n", "#include \"application_hash.hpp\"\n"], '', $impl);
		}
		return $text . Cpp_Bundle_Assembly::main_adapter($this->application_scope, 'entry');
	}

	/** Make one unsplit rendering and a private preamble that also declares sibling definitions.
	 * @return array{string,cpp_partition_source|null}
	 */
	public function finish_partitionable(): array
	{
		$preamble = $this->preamble();
		$definitions = array_values($this->partition_definitions);
		$text = $preamble . Cpp_Partitions::literal_lines(implode('', $definitions)) . "}\n";
		if (strlen($text) < Cpp_Partitions::MINIMUM_BYTES) return [$text, null];
		$keys = array_keys($this->partition_definitions);
		$prototypes = implode(";\n", $keys) . ";\n";
		return [$text, new cpp_partition_source($preamble . $prototypes . "}\n", $definitions, $keys, names: $keys)];
	}

	/** Render includes, layouts and declarations inside the application namespace. */
	private function preamble(): string
	{
		$stored_header = '';
		if ($this->uses_stored_optional) $this->module_headers['stored_optional'] = file_get_contents(__DIR__ . '/../native/stored_optional.hpp');
		foreach ($this->layouts as $layout) {
			if (array_intersect(['shared', 'weak', 'unique'], $layout->fields)) $this->uses_owners = true;
			foreach ($layout->slots as $slot) {
				$types = [$slot->output, ...$slot->parameter_types];
				if (array_intersect(['shared', 'weak', 'unique'], $types)) $this->uses_owners = true;
				if (in_array('string', $types, true)) $this->uses_string_storage = true;
				if (in_array('nullable_string', $types, true)) $this->uses_carriers = true;
				foreach ($slot->native_headers as $header) $this->module_headers[$header] = $this->header($header);
			}
			if ($stored_header === '' && $layout->stored_value !== null) $stored_header = file_get_contents(__DIR__ . '/../native/stored_value.hpp');
			foreach (array_intersect($layout->fields, array_keys(type_registry::BOXED_STORAGE)) as $kind) $this->box_types[$kind] = true;
			if (in_array('string', $layout->fields, true)) $this->uses_string_storage = true;
			if (in_array('nullable_string', $layout->fields, true)) $this->uses_carriers = true;
			if (in_array('optional_owner_hash', $layout->fields, true)) $this->uses_application_hashes = true;
			if ($layout->range_fields !== null) {
				$this->uses_sequences = true;
				$this->uses_inline_buffers = true;
			}
			if (in_array('optional_sequence', $layout->fields, true) || $layout->sequence_elements || array_intersect(['hash_integer_sequence', 'hash_string_sequence'], $layout->fields)) $this->uses_sequences = true;
			if ($layout->provider) {
				$header = type_registry::BUILDER_HEADERS[$layout->provider->value];
				$this->module_headers[$header] = $this->header($header);
			}
			foreach ($layout->sequence_elements as $slot) {
				if (!$slot instanceof compact_buffer) continue;
				$this->buffer_dependencies($slot->element);
				if ($slot->sparse) $this->uses_sparse = true;
			}
			if (array_any($layout->sequence_elements, static fn($slot): bool => in_array($slot, lowered_layout::APPLICATION_HASH_MEMBERS, true))) $this->uses_application_hashes = true;
			foreach ($layout->fields as $kind) {
				if (($header = lowered_layout::NATIVE_FIELDS[$kind] ?? null) !== null) $this->module_headers[$header] = $this->header($header);
				if (field_lifetime::guarded($kind)) $this->module_headers['inactive_field'] ??= file_get_contents(__DIR__ . '/../native/inactive_field.hpp');
				if (isset(type_registry::NATIVE_STORAGE[$kind])) $this->module_headers["check_$kind"] = lowered_layout::storage_checks($kind);
				if (lowered_weak_hash::uses_storage($kind)) $this->uses_weak_hashes = true;
			}
			if ($layout->record_tables || array_any($layout->fields, self::needs_hash_aliases(...))) $this->uses_application_hashes = true;
			if (in_array('hash_string', $layout->sequence_elements, true) || array_intersect($layout->fields, lowered_layout::HASH_MEMBERS)) $this->uses_hashes = true;
			if (!$this->physical_owners && $this->sequence_header === null && $layout->has_native_fields()) $this->module_headers['vectors'] = $this->header('scpp/vectors.hpp');
		}
		foreach ($this->storage + $this->imports as $global) {
			if ($global->type === 'vector') $this->uses_pack = true;
			if (in_array($global->type, ['hash_record', 'hash_record_string'], true)) $this->uses_application_hashes = true;
			if (in_array($global->type, lowered_layout::HASH_MEMBERS, true)) $this->uses_hashes = true;
			if (self::needs_hash_aliases($global->type)) $this->uses_application_hashes = true;
			if (lowered_weak_hash::uses_storage($global->type)) $this->uses_weak_hashes = true;
		}
		if ($stored_header !== '') $this->uses_string_storage = true;
		foreach ($this->storage as $global) {
			if ($global->type !== 'shared') continue;
			$this->uses_owners = true;
			break;
		}
		foreach ($this->native_models?->headers ?? [] as $header) {
			$this->requirements->need("header:$header", 'C++ native models');
		}
		$scope = $this->cross_unit ? $this->application_scope : '';
		if ($this->uses_string_storage || $this->uses_string_library) $this->requirements->need('canonical-string', 'C++ string storage');
		if ($this->uses_parallel) $this->requirements->need('parallel', 'C++ parallel support');
		if ($this->uses_errors) $this->requirements->need('exceptions', 'C++ error support');
		if ($this->uses_tasks) $this->requirements->need('async', 'C++ task support');
		if ($this->uses_callable_check) $this->requirements->need('callable-check', 'C++ callable access');
		if ($this->uses_application_hashes || $this->uses_weak_hashes) $this->requirements->need('hashes', 'C++ record tables');
		if ($this->uses_exact_owners) $this->requirements->need('exact-ownership', 'C++ exact owner');
		if ($this->uses_sequences && $this->physical_owners) {
			$this->requirements->need('header:scpp/detail/buffer_boot.hpp', 'C++ sequence storage');
			$this->requirements->need('header:scpp/owner_access.hpp', 'C++ sequence storage');
			if (Generic_Policy::compact_buffers() || $this->uses_buffer_range) {
				$this->requirements->need('header:scpp/detail/physical_storage.hpp', 'C++ compact storage');
			}
		}
		$string_headers = $this->uses_string_library ? $this->header('scpp/string.hpp') : '';
		if ($this->uses_string_storage && !$this->uses_string_library) {
			foreach (type_string::instance()->cpp_headers() as $header) $string_headers .= $this->header($header);
		}
		return $stored_header . ($this->native_models !== null ? "#include \"native_models.hpp\"\n" : '') . ($this->uses_parallel ? file_get_contents(__DIR__ . '/../native/parallel.hpp') : '') . implode('', $this->module_headers) . ($this->uses_errors ? file_get_contents(__DIR__ . '/../native/errors.hpp') : '') . ($this->uses_carriers ? $this->header('scpp/carriers.hpp') : '') . implode('', array_map(fn($type) => $this->header("scpp/$type.hpp"), array_keys($this->box_types))) . ($this->uses_box_cursor ? file_get_contents(__DIR__ . '/../native/generator_box.hpp') : '') . ($this->uses_hash_cursor ? file_get_contents(__DIR__ . '/../native/generator_hash.hpp') : '') . ($this->uses_vector_cursor ? file_get_contents(__DIR__ . '/../native/generator_vector.hpp') : '') . (($this->uses_application_hashes || $this->uses_weak_hashes) ? Native_Record_Table::header($this->uses_application_hashes) : '') . ($this->uses_weak_hashes ? file_get_contents(__DIR__ . '/../native/weak_hash.hpp') : '') . ($this->uses_callback_tables ? file_get_contents(__DIR__ . '/../native/callback_table.hpp') : '') . ($this->uses_hashes ? $this->header('scpp/hashes.hpp') : "") . ($this->uses_sequences ? ($this->sequence_header ?? file_get_contents(__DIR__ . '/../native/sequence.hpp')) . ((Generic_Policy::compact_buffers() || $this->uses_buffer_range) ? file_get_contents(__DIR__ . '/../native/compact_buffer.hpp') : '')
			. ($this->uses_buffer_range || $this->uses_inline_buffers ? file_get_contents(__DIR__ . '/../native/buffer_range.hpp') : '')
			. ($this->uses_inline_buffers ? str_replace('#include "buffer_range.hpp"', '', file_get_contents(__DIR__ . '/../native/inline_buffer.hpp')) : '')
			. ($this->uses_sparse || array_any($this->layouts, static fn(lowered_layout $l): bool => $l->range_fields !== null)
				? file_get_contents(__DIR__ . '/../native/sparse_owner.hpp') : '')
			. (array_any($this->layouts, static fn(lowered_layout $l): bool => $l->range_fields !== null) ? file_get_contents(__DIR__ . '/../native/buffer_record.hpp') : '') : '') . ($this->uses_destination_append ? file_get_contents(__DIR__ . '/destination_append.hpp') : '') . ($this->uses_tasks ? file_get_contents(__DIR__ . '/../native/task_i64.hpp') : '') . ($this->physical_owners && $this->uses_owners ? $this->header('scpp/owned_record.hpp')
				: ($this->uses_owners ? file_get_contents(__DIR__ . '/../native/owner_support.hpp') : '')
				. ($this->uses_exact_owners ? file_get_contents(__DIR__ . '/../native/exact_owner.hpp') : '')) . ($this->uses_callable_check ? file_get_contents(__DIR__ . '/../native/callable_support.hpp') : '') . $this->header('scpp/entry.hpp') . ($this->uses_fixed ? $this->header('scpp/fixed_array.hpp') : '') . ($this->uses_pack ? $this->header('scpp/vectors.hpp') : '') . ($this->uses_arguments ? $this->header('scpp/cli/argument_count.hpp') : '')
			. ($this->uses_integer_conversion ? $this->header('scpp/conversions.hpp') : '')
			. $string_headers . ($this->throws ? $this->header('scpp/exception.hpp') : '') . ($this->uses_output || $this->cleanup_types !== '' ? $this->header('scpp/output.hpp') : '')
			. "SCPP_REQUIRE_ENTRY_TARGET({$this->entry_digits});\nnamespace $scope {\n" . ($this->uses_callback_views ? "struct callback_view { const void* context; void (*invoke)(const void*); };\n" : '') . ($this->uses_cursors ? self::cursor_frame() : '') . $this->declarations()
			. ($this->record_tasks ? "}\n" . implode('', $this->record_tasks) . "namespace $scope {\n" : '')
			. implode('', $this->sequence_layouts) . implode('', $this->declarations) . implode('', $this->dump_visitors) . $this->interface_tables()
			. implode('', $this->shared_adapters);
	}

	/** A native model exposes its actual payload fields to the catalog. */
	private function projected_field(string $layout, string $field): string
	{
		if (isset($this->native_models->projections[$layout][$field])) return $this->native_models->projections[$layout][$field];
		return str_starts_with($layout, 'r_') && isset($this->native_models->names[$layout]) ? Cpp_Identifier::source($field) : self::field_name($field);
	}

	/** STATIC METHODS */
	/** Map synthetic fields to the native member names used by generated record layouts. */
	private static function field_name(string $field): string
	{
		if (str_starts_with($field, '@method_') || str_starts_with($field, lowered_layout::COMPLETE)) return substr($field, 1);
		return match ($field) {
			lowered_layout::BASE => 'base',
			lowered_layout::UNION_ACTIVE => 'scpp_union_active',
			default => 'f_' . $field,
		};
	}

	/** Encode arbitrary prepared bytes as fixed-width octal escapes. */
	private static function literal(string $bytes): string
	{
		return '"' . preg_replace_callback('/[^a-zA-Z0-9 ._\/-]/s', static fn($m) => sprintf('\\%03o', ord($m[0])), $bytes) . '"';
	}
}
