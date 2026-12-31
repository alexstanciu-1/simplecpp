<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../native/runtime_expression.php';

require_once __DIR__ . '/function.php';
require_once __DIR__ . '/control.php';
require_once __DIR__ . '/packs.php';
require_once __DIR__ . '/sequences.php';
require_once __DIR__ . '/hashes.php';
require_once __DIR__ . '/record_tables.php';
require_once __DIR__ . '/box_export.php';
require_once __DIR__ . '/result_dump.php';
require_once __DIR__ . '/stored_value.php';
require_once __DIR__ . '/owners.php';
require_once __DIR__ . '/generators.php';
require_once __DIR__ . '/tasks.php';
require_once __DIR__ . '/fixed.php';
require_once __DIR__ . '/structural_writer.php';
require_once __DIR__ . '/structural_reader.php';
require_once __DIR__ . '/enum_cases.php';

/** Render scalar functions directly as LLVM IR. The native entry bridge supplies the runtime ABI. */
final class Scalar_Llvm
{
	use Llvm_Enum_Cases, Llvm_Structural_Reader, Llvm_Structural_Writer, Llvm_Sequences, Llvm_Hashes, Llvm_Fields;
	use Scalar_Llvm_Function, Scalar_Llvm_Packs, Llvm_Cleanup_Unit, Llvm_Owners, Llvm_Generators, Llvm_Tasks;

	/** CONSTANTS */
	private const string TEXT_STORAGE = '[' . lowered_slot_layout::TEXT_WORDS . ' x i64]';
	private const string TEXT_SLOT = self::TEXT_STORAGE . ', align ' . lowered_slot_layout::TEXT_ALIGNMENT;

	/** These native vectors reserve exactly three words in local slots and C++ adapters. */
	private const array THREE_WORD_VECTORS = [
		'vector_bool_t', 'vector_float64', 'vector_vector_nullable_string', 'vector_hash_nullable_string_string',
		'vector_vector_regex_offset_capture', 'vector_hash_regex_offset_capture_string',
		'vector_vector_regex_nullable_offset_capture', 'vector_hash_regex_nullable_offset_capture_string',
		'vector_nullable_string', 'vector_regex_nullable_offset_capture', 'vector_regex_offset_capture',
		'vector_vector_string', 'vector_hash_string_string',
	];

	/** PROPERTIES */
	/** @var array<string,bool> */
	private array $defined = [];
	/** @var array<string,scalar_signature> */
	private array $called = [];
	/** @var array<string,Llvm_Field_Adapter|lowered_position_index|lowered_runtime_call|Llvm_Record_Table|Llvm_Table_Policy|Llvm_Stored_Value|Llvm_Structural_Export|Llvm_Structural_Dump|lowered_source_path|Llvm_Native_Sequence_Element|Llvm_Native_Optional_Hash> Published native calls requiring a C ABI adapter. */
	public array $runtime_calls = [];
	private bool $uses_stack_scopes = false;
	private bool $uses_pack = false;
	private bool $uses_memcpy = false;
	/** @var array<string,lowered_destructor> */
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
	/** @var array<string,true> Layouts whose allocation explicitly takes the initializer address. */
	private array $owner_initializers = [];
	/** @var array<string,scalar_place> */
	private array $imports = [];
	/** @var array<string,lowered_global> */
	private array $storage = [];
	/** @var array<string,true> Direct observations in this unit. */
	public private(set) array $provider_calls = [];

	public private(set) bool $source_path = false;
	public private(set) Runtime_Requirements $requirements;

	/** CONSTRUCTOR */
	/** @param array<string,array> $fixed Qualified provider operations by link symbol. */
	public function __construct(private bool $cross_unit = false, private string $literal_failure = 'scpp_cleanup_throw', private array $fixed = [], private bool $independent = false,
		private ?string $exception_failure = null)
	{
		$this->requirements = new Runtime_Requirements();
	}

	/** METHODS */
	/** Register a selected external target without adding a use for an unused declaration. */
	public function binding(string $symbol, string $role = ''): string
	{
		if ($role !== '') $this->requirements->need($role, $symbol);
		$this->requirements->need('symbol:' . $symbol, $symbol);
		return $symbol;
	}

	/** Read selected fields through a synchronous opaque model borrow. */
	public function selector(Lowered_Selector $selector): void
	{
		$this->layouts += $selector->layouts;
		$id = Lowered_Declarations::symbol($selector->model);
		$this->type_ids[$id] = true;
		$borrow = 'scpp_select_' . $selector->catalog . '_borrow';
		$this->definitions .= "define ptr @$borrow(ptr %owner) {\n"
			. "  %view = call ptr @{$this->owner('borrow_model')}(ptr %owner, ptr @type_$id)\n  ret ptr %view\n}\n";
		foreach ($selector->projections() as $field) {
			$type = in_array($field->type, ['i64', 'u64'], true) ? 'i64' : 'ptr';
			$indices = implode(', ', array_map(static fn($part) => 'i32 ' . $part[1], $field->path));
			$read = "  ret ptr %field\n";
			if ($type === 'i64') $read = "  %value = load i64, ptr %field\n  ret i64 %value\n";
			if ($field->nullable_scalar) {
				$flag = isset(lowered_layout::NARROW_NULLABLE_PAYLOADS[$field->type]) ? 'i8' : 'i64';
				$read = "  %present = load $flag, ptr %field\n  %has = icmp ne $flag %present, 0\n"
					. "  %payload = getelementptr %{$field->type}, ptr %field, i32 0, i32 1\n"
					. "  %view = select i1 %has, ptr %payload, ptr null\n  ret ptr %view\n";
			} elseif ($field->type === 'shared') {
				$read = ($field->optional ? "  %owner = load ptr, ptr %field\n  %empty = icmp eq ptr %owner, null\n  br i1 %empty, label %absent, label %present\nabsent:\n  ret ptr null\npresent:\n" : '')
					. "  %view = call ptr @{$this->owner('require')}(ptr %field)\n  ret ptr %view\n";
			}
			$this->definitions .= "define $type @$field->symbol(ptr %model) {\n"
				. "  %field = getelementptr %{$field->parent->name}, ptr %model, i32 0, $indices\n"
				. $read . "}\n";
			if ($field->sequence_element !== null) {
				$this->scalar_helpers['sequence_size'] = "declare i64 @scpp_seq_size(ptr) nounwind\n";
				$this->definitions .= "define i64 @{$field->symbol}_size(ptr %v) {\n  %n = call i64 @scpp_seq_size(ptr %v)\n  ret i64 %n\n}\n";
				$element = $field->sequence_element;
				if ($element === 'shared') {
					$this->scalar_helpers['ptr @scpp_seq_at_owner'] = "declare ptr @scpp_seq_at_owner(ptr, i64)\n";
					$read = "  %slot = call ptr @scpp_seq_at_owner(ptr %v, i64 %i)\n";
					if ($field->optional) $read .= "  %owner = load ptr, ptr %slot\n  %empty = icmp eq ptr %owner, null\n  br i1 %empty, label %absent, label %present\nabsent:\n  ret ptr null\npresent:\n";
					$read .= "  %value = call ptr @{$this->owner('require')}(ptr %slot)\n";
				} else {
					$this->scalar_helpers['ptr @scpp_seq_at'] = "declare ptr @scpp_seq_at(ptr, i64, i64)\n";
					$read = "  %value = call ptr @scpp_seq_at(ptr %v, i64 %i, i64 ptrtoint (ptr getelementptr (%$element, ptr null, i32 1) to i64))\n";
				}
				$this->definitions .= "define ptr @{$field->symbol}_at(ptr %v, i64 %i) {\n" . $read . "  ret ptr %value\n}\n";
			}
		}
	}

	private function field_buffer_drop(string $owner, int $index /** uint32 */, bool $sparse): string
	{
		return '  call ' . $this->owner_operation($owner, 'drop', "ptr %f$index", $sparse) . "\n";
	}

	/** Feed a lowered source unit into the LLVM emitter. */
	public function unit(structured_unit $unit): void
	{
		$this->requirements = $unit->requirements;
		$this->primitive_index = $unit->primitives['index'] ?? null;
		if (Generic_Policy::compact_buffers()) {
			$this->scalar_helpers['buffer_discard_one'] = "declare void @scpp_buffer_discard_one(ptr, ptr) nounwind\n";
			foreach (['', '64'] as $suffix) {
				$this->scalar_helpers["buffer_deliver$suffix"] = "declare void @scpp_buffer{$suffix}_deliver(ptr, ptr, ptr, ptr)\n";
				$this->scalar_helpers["buffer_write_deliver$suffix"] = "declare void @scpp_buffer{$suffix}_write_deliver(ptr, ptr, i64, ptr, ptr)\n";
				$this->scalar_helpers["buffer_construct_repeated$suffix"] = "declare void @scpp_buffer{$suffix}_construct_repeated(ptr, ptr, i64, ptr)\n";
				$this->scalar_helpers["buffer_write$suffix"] = "declare void @scpp_buffer{$suffix}_write(ptr, ptr, i64, ptr)\n";
				foreach (['copy', 'assign', 'replace', 'append', 'grow', 'compact', 'erase', 'truncate', 'drop'] as $op) {
					$arg = match ($op) {
						'drop' => '', 'grow', 'compact', 'erase', 'truncate' => ', i64', default => ', ptr',
					};
					$this->scalar_helpers["buffer_op_{$suffix}_$op"] = "declare void @scpp_buffer{$suffix}_$op(ptr, ptr$arg)\n";
				}
			}
		}
		if ($unit->algorithms || $unit->shared_imports) require_once __DIR__ . '/generics.php';
		foreach ($unit->symbols as $symbol) {
			if ($symbol instanceof structured_function_symbol) {
				if ($symbol->abstract) continue;
				$symbol = $symbol->body;
			}
			if ($symbol instanceof lowered_generator) $this->generator($symbol);
			elseif ($symbol instanceof lowered_destructor) $this->destructor($symbol);
			elseif ($symbol instanceof lowered_global) $this->storage($symbol);
			elseif (!($symbol instanceof structured_record_symbol || $symbol instanceof lowered_constant || $symbol instanceof lowered_constant_table)) $this->function($symbol);
		}
		// Record replacement providers need the layouts collected from caller bodies.
		if ($unit->algorithms || $unit->shared_imports) {
			$this->generic_algorithms($unit);
		}
	}

	/** Publish the local descriptor constants, shared definitions and external dependencies. */
	private function generic_algorithms(structured_unit $unit): void
	{
		$this->scalar_helpers['generic.descriptor'] = "%g.desc = type { i64, i64, ptr, ptr, ptr }\n";
		$external = [];
		foreach ($unit->shared_imports as $name => [$projections, $arity]) $external[$name] = [count($projections), $arity];
		foreach ($unit->descriptors as $kind => $projection) {
			if ($projection instanceof physical_member_layout) {
				$this->definitions .= "@g_$kind = private constant {i64, i1} {i64 $projection->offset, i1 " . (int)$projection->normalized . "}\n";
				continue;
			}
			if ($projection === generic_collection_layout::compact) {
				$this->buffer_descriptor($kind);
				continue;
			}
			if ($projection instanceof lowered_element_layout && str_starts_with($projection->copy, 'compact_')) {
				$this->definitions .= "@g_$kind = internal alias %g.buffer, ptr @g_{$projection->copy}\n";
				continue;
			}
			if ($kind === 'element_required') {
				$this->definitions .= "define internal void @g.copy.required(ptr %d, ptr %dst, ptr %src) {\n"
					. "  call ptr @{$this->owner('require')}(ptr %src)\n  call void @g.copy.shared(ptr %d, ptr %dst, ptr %src)\n  ret void\n}\n"
					. "@g_element_required = private constant %g.desc { i64 8, i64 8, ptr @g.copy.required, ptr @g.drop.shared, ptr null }\n";
				continue;
			}
			if ($kind === 'key_equal_word') {
				$this->scalar_helpers[$kind] = "declare i64 @g_key_equal_word(ptr, ptr) nounwind\n";
				continue;
			}
			if (str_starts_with($kind, 'presence_')) {
				$body = $kind === 'presence_always' ? 'ret i64 1' : "%tag = load i64, ptr %p, align 1\n  ret i64 %tag";
				$this->definitions .= "define internal i64 @g_$kind(ptr %p) nounwind {\n  $body\n}\n";
				continue;
			}
			if (str_starts_with($kind, 'key_hash_')) {
				$this->scalar_helpers[$kind] = "declare i64 @g_$kind(ptr) nounwind\n";
				continue;
			}
			if (str_starts_with($kind, 'equal_')) {
				$this->definitions .= "define internal i64 @g_$kind(ptr %a, ptr %b) nounwind {\n";
				if ($kind === 'equal_text') {
					$this->uses_string_storage = true;
					$this->definitions .= "  %cmp = call i64 @scpp_string_compare(ptr %a, ptr %b)\n  %same = icmp eq i64 %cmp, 0\n";
				} else $this->definitions .= Llvm_Generics::equality($projection);
				$this->definitions .= "  %word = zext i1 %same to i64\n  ret i64 %word\n}\n";
				continue;
			}
			if ($projection instanceof table_provider) {
				if ($projection->row !== null) $this->runtime_calls[$kind] = new Llvm_Table_Policy($projection, $this->layouts);
				$this->definitions .= Llvm_Generics::table($projection, $unit->visibility !== null);
				continue;
			}
			if ($projection instanceof lowered_element_layout) {
				$copy = $projection->copy;
				$children = generic_collection_layout::tryFrom($copy) ? "@g.args.$copy" : 'null';
				$assign = $move = "g.copy.$copy";
				$size = $projection->stride;
				$alignment = $projection->alignment;
				if ($projection->aggregate) {
					$size = "ptrtoint (ptr getelementptr (%$copy, ptr null, i32 1) to i64)";
					$alignment = "ptrtoint (ptr getelementptr ({ i8, %$copy }, ptr null, i32 0, i32 1) to i64)";
					if (($unit->provider_layouts[$copy] ?? null)?->composed_range) {
						$this->buffer_record_value($kind, $copy, $size, $alignment);
						continue;
					}
					if (isset($unit->record_providers[$copy])) {
						[$acquire, $release] = $unit->record_providers[$copy];
						$this->definitions .= $this->definition($acquire, "define internal void @g.copy.$copy(ptr %d, ptr %dst, ptr %src)")
							. $this->definition($release, "define internal void @g.drop.$copy(ptr %d, ptr %dst) nounwind")
							. "@g_$kind = private constant %g.desc { i64 $size, i64 $alignment, ptr @g.copy.$copy, ptr @g.drop.$copy, ptr null }\n";
						continue;
					}
					$this->definitions .= "define internal void @$assign(ptr %d, ptr %dst, ptr %src) nounwind {\n"
						. "  %v = load %$copy, ptr %src\n  store %$copy %v, ptr %dst\n  ret void\n}\n"
						. "define internal void @g.drop.$copy(ptr %d, ptr %slot) nounwind {\n  ret void\n}\n";
				}
				if ($projection->owner) {
					$assign = "g.replace.$copy";
					$move = "g.commit.$copy";
					$retain = $this->owner('retain_' . $copy);
					$release = $this->owner('drop_' . $copy);
					$replace = $this->owner('replace_' . $copy);
					$this->definitions .= "define internal void @g.copy.$copy(ptr %d, ptr %dst, ptr %src) nounwind {\n"
						. "  %v = load ptr, ptr %src\n  %held = call ptr @$retain(ptr %v)\n  store ptr %held, ptr %dst\n  ret void\n}\n"
						. "define internal void @g.drop.$copy(ptr %d, ptr %slot) nounwind {\n"
						. "  call void @$release(ptr %slot)\n  ret void\n}\n"
						. "define internal void @$assign(ptr %d, ptr %dst, ptr %src) nounwind {\n"
						. "  %v = load ptr, ptr %src\n  %held = call ptr @$retain(ptr %v)\n  call void @$replace(ptr %dst, ptr %held)\n  ret void\n}\n"
						. "define internal void @$move(ptr %d, ptr %dst, ptr %src) nounwind {\n"
						. "  %v = load ptr, ptr %src\n  call void @$replace(ptr %dst, ptr %v)\n  ret void\n}\n";
				}
				if ($projection->native) {
					$assign = "g.replace.$copy";
					$move = "g.commit.$copy";
					$boxed = isset(type_registry::BOXED_STORAGE[$copy]);
					if (!$boxed && lowered_element_layout::native_profile($copy) && !isset(type_registry::NATIVE_STORAGE[$copy])) {
						if ($copy !== 'hash_vector_string_string' && str_starts_with($copy, 'hash_')) {
							$this->bind_native_optional_hash($copy);
							$acquire = "scpp_{$copy}_copy";
						} elseif ($copy === 'nullable_string') $acquire = "scpp_{$copy}_acquire";
						else $acquire = $this->field_binding($copy, 'acquire');
						$this->scalar_helpers[$acquire] = "declare void @$acquire(ptr, ptr)\n";
						$this->scalar_helpers[$copy] = "declare void @scpp_{$copy}_drop(ptr) nounwind\n";
						$this->scalar_helpers["scpp_{$copy}_move_replace"] = "declare void @scpp_{$copy}_move_replace(ptr, ptr) nounwind\n";
						$this->definitions .= "define internal void @g.copy.$copy(ptr %d, ptr %dst, ptr %src) {\n"
							. "  call void @$acquire(ptr %dst, ptr %src)\n  ret void\n}\n"
							. "define internal void @g.drop.$copy(ptr %d, ptr %slot) nounwind {\n  call void @scpp_{$copy}_drop(ptr %slot)\n  ret void\n}\n"
							. "@g_$kind = private constant %g.desc { i64 $size, i64 $alignment, ptr @g.copy.$copy, ptr @g.drop.$copy, ptr null }\n";
						continue;
					}
					if ($boxed || isset(type_registry::NATIVE_STORAGE[$copy])) {
						if ($boxed || $copy === 'exception') {
							$acquire = $boxed ? "scpp_{$copy}_box_copy" : "scpp_{$copy}_acquire";
							$replace = $boxed ? "scpp_{$copy}_box_assign" : "scpp_{$copy}_assign";
							foreach ([$acquire, $replace] as $symbol) $this->scalar_helpers[$symbol] = "declare void @$symbol(ptr, ptr)\n";
						} else {
							$acquire = $this->field_binding($copy, 'acquire');
							$replace = $this->field_binding($copy, 'stage');
							$this->field_replace($copy);
						}
						$this->scalar_helpers[$copy] = "declare void @scpp_{$copy}_drop(ptr) nounwind\n";
						$this->definitions .= "define internal void @g.copy.$copy(ptr %d, ptr %dst, ptr %src) {\n"
							. "  call void @$acquire(ptr %dst, ptr %src)\n  ret void\n}\n"
							. "define internal void @g.drop.$copy(ptr %d, ptr %slot) nounwind {\n"
							. "  call void @scpp_{$copy}_drop(ptr %slot)\n  ret void\n}\n";
					} else $replace = $this->replacement_symbol($copy);
					$transfer = match ($copy) {
						'string' => 'scpp_string_move',
						'sequence' => 'scpp_seq_replace',
						default => "scpp_{$copy}_move_replace",
					};
					if ($copy !== 'string') $this->scalar_helpers[$copy === 'sequence' ? 'seq_replace' : $transfer] = "declare void @$transfer(ptr, ptr) nounwind\n";
					$this->definitions .= "define internal void @$assign(ptr %d, ptr %dst, ptr %src) {\n"
						. "  call void @$replace(ptr %dst, ptr %src)\n  ret void\n}\n"
						. "define internal void @$move(ptr %d, ptr %dst, ptr %src) nounwind {\n"
						. "  call void @$transfer(ptr %dst, ptr %src)\n  call void @g.drop.$copy(ptr %d, ptr %src)\n  ret void\n}\n";
				}
				$this->definitions .= "@g_$kind = private constant { %g.desc, i64, i64, ptr, ptr } { %g.desc { i64 $size, i64 $alignment,"
					. " ptr @g.copy.$copy, ptr @g.drop.$copy, ptr $children }, i64 $projection->low, i64 $projection->high, ptr @$move, ptr @$assign }\n";
				continue;
			}
			if ($kind === 'string') {
				$this->uses_string_storage = true;
				$this->declare_native_drop(type_registry::native_destructor('string'));
			}
			if ($projection instanceof generic_collection_layout) {
				$layout = $projection;
				$symbol = $layout->symbol();
				$hash = str_starts_with($kind, 'hash_');
				$prefix = $layout === generic_collection_layout::sequence ? 'void @scpp_' : ($hash ? 'scpp_' : '');
				$this->scalar_helpers[$prefix . $symbol . '_copy'] = "declare void @scpp_{$symbol}_copy(ptr, ptr)\n";
				$this->scalar_helpers[$hash || $layout === generic_collection_layout::vector_bool ? $symbol : $symbol . '_drop'] = "declare void @scpp_{$symbol}_drop(ptr) nounwind\n";
				$this->definitions .= Llvm_Generics::collection($layout);
			} else $this->definitions .= Llvm_Generics::descriptor($kind, $projection);
		}
		$visible = $unit->visibility?->plans ?? [];
		$bodies = $unit->algorithms + $visible;
		if ($bodies) {
			$this->scalar_helpers['integer_error'] = "declare void @scpp_generic_integer_error(i32) cold noreturn\n";
		}
		foreach ($bodies as $name => $plan) {
			$prefix = isset($unit->algorithms[$name]) ? '' : 'available_externally ';
			$force = $unit->visibility?->inline($plan) ? ' alwaysinline' : '';
			$params = array_map(static fn(string $id): string => "ptr %$id", array_keys($plan->projections()));
			$entry = '';
			foreach ($plan->inputs as $i => $slot) {
				$params[] = $slot < 0 ? "ptr %raw$i" : "ptr %p$i";
				if ($slot < 0) $entry .= "  %p$i = alloca i64\n  %fixed$i = load i64, ptr %raw$i\n  store i64 %fixed$i, ptr %p$i\n";
			}
			$params[] = 'ptr %out';
			$header = "define {$prefix}void @scpp_g_" . Lowered_Declarations::symbol($plan->link_name) . '(' . implode(', ', $params) . ')' . $force;
			unset($external[$plan->link_name]);
			$bindings = $unit->provider_loops[$name] ?? [];
			if ($bindings)
			{
				$this->scalar_helpers['key_equal_word'] = "declare i64 @g_key_equal_word(ptr, ptr) nounwind\n";
				$this->scalar_helpers['sparse_word_equal'] = "define internal i64 @sparse_word_equal(ptr %a, ptr %b) alwaysinline nounwind {
  %x = load i64, ptr %a, align 1
  %y = load i64, ptr %b, align 1
  %same = icmp eq i64 %x, %y
  %result = zext i1 %same to i64
  ret i64 %result
}\n";
				$id = 'body_' . Lowered_Declarations::symbol($plan->link_name);
				$dispatch = "$header {\n";
				$guard = null;
				$direct = $params;
				foreach ($bindings as $field => $symbol)
				{
					if ($symbol === 'g_key_hash_word') {
						$this->scalar_helpers['key_hash_word'] = "declare i64 @g_key_hash_word(ptr) nounwind\n";
					}
					$direct[array_search("ptr %$field", $params, true)] = $symbol === 'g_key_equal_word'
						? 'ptr @sparse_word_equal' : "ptr @$symbol";
					$dispatch .= "  %is.$field = icmp eq ptr %$field, @$symbol\n";
					if ($guard !== null) $dispatch .= "  %both = and i1 $guard, %is.$field\n";
					$guard = $guard === null ? "%is.$field" : '%both';
				}
				$this->definitions .= $dispatch . "  br i1 $guard, label %direct, label %general\ndirect:\n"
					. "  call void @$id(" . implode(', ', $direct) . ") alwaysinline\n  ret void\ngeneral:\n"
					. "  call void @$id(" . implode(', ', $params) . ") noinline\n  ret void\n}\n";
				$header = "define internal void @$id(" . implode(', ', $params) . ')';
			}
			$this->definitions .= $this->definition($unit->operations[$name], $header, $entry);
		}
		foreach ($external as $name => [$descriptors, $inputs]) {
			$this->definitions .= 'declare void @scpp_g_' . Lowered_Declarations::symbol($name) . '('
				. str_repeat('ptr, ', $descriptors + $inputs) . "ptr)\n";
		}
	}

	public function storage(lowered_global $global): void
	{
		$this->storage[$global->name] = $global;
		$this->layouts += $global->layouts;
		if ($global->layouts) $this->owned_layouts[$global->type] = $global->layouts[$global->type];
		if (lowered_layout::carrier_layout_name($global->type)) $this->layouts[$global->type] ??= lowered_layout::scalar_carrier($global->type);
	}

	/** Render one definition and record its direct dependencies. */
	public function function(scalar_function $fn): void
	{
		foreach ($fn->record_tables as $table) {
			if (isset($this->runtime_calls[$table->name])) continue;
			$adapter = new Llvm_Record_Table($table, $fn->layouts);
			$this->runtime_calls[$table->name] = $adapter;
			if ($table->authored_drop) $this->definitions .= $adapter->destructor();
		}
		foreach ([$fn->signature, ...$fn->signatures] as $contract) {
			if ($contract->owned_task_result()) throw new \LogicException("LLVM task result transport does not support $contract->output");
		}
		foreach ($fn->closures as $closure) $this->function($closure);
		foreach ($fn->destructors as $drop) $this->destructor($drop);
		foreach ($fn->layouts as $layout) foreach ($layout->completed_members as $name => $members) {
			if (isset($fn->destructors[$name])) $this->completed_record($fn->layouts[$name], $members);
		}
		$this->defined[$fn->signature->name] = true;
		if (in_array('pack', $fn->signature->inputs, true)) $this->uses_pack = true;
		$this->called += $fn->signatures;
		$this->layouts += $fn->layouts;
		$this->type_ids += $fn->type_ids;
		$this->type_sets += $fn->type_sets;
		$this->interface_ids += $fn->interface_ids;
		$this->implementations += $fn->implementations;
		$this->owned_layouts += $fn->owned_layouts;
		$this->imports += $fn->globals;
		if (Generic_Policy::compact_buffers()) {
			foreach ($fn->signature->buffers as $slot) $this->buffer_provider($slot);
			foreach ($fn->places as $place) if ($place->buffer !== null) $this->buffer_provider($place->buffer);
			foreach ($fn->shared_calls as $call) {
				foreach ($call->bindings as $binding) {
					if (($range = $binding?->range_provider()) !== null) $this->buffer_provider($range);
				}
			}
		}
		$this->definitions .= $this->definition($fn);
	}

	/** The same field operations end live storage on normal and partial exit. */
	private function field_drop(lowered_layout $layout, string $type): string
	{
		if (field_lifetime::guarded($type)) return $this->field_adapter($type, 'drop');
		if (isset($layout->record_tables[$type]) || isset(lowered_layout::OPTIONAL_COLLECTION_WORDS[$type])
			|| isset(lowered_layout::NATIVE_FIELDS[$type]) || isset(type_registry::BOXED_STORAGE[$type])
			|| in_array($type, lowered_layout::APPLICATION_HASH_MEMBERS, true) || in_array($type, lowered_layout::HASH_MEMBERS, true)
			|| $type === 'vector_bool_t' || $type === 'nullable_string') return "scpp_{$type}_drop";
		return match ($type) {
			'shared', 'weak' => $this->owner('drop_' . $type),
			'vector' => 'scpp_vec_drop',
			'sequence' => 'scpp_seq_drop',
			default => "scpp_{$type}_destroy_field",
		};
	}

	private function fallible_fields(lowered_layout $layout): bool
	{
		foreach ($layout->fields as $type) {
			if (!field_lifetime::guarded($type) && (type_registry::NATIVE_STORAGE[$type]['fallible_default'] ?? false)) return true;
			if (isset($this->owned_layouts[$type]) && $this->fallible_fields($this->owned_layouts[$type])) return true;
		}
		return false;
	}

	/** On failure the owner frees the allocation. End only the already constructed prefix here. */
	private function construct_field(lowered_layout $layout, string $field, string $initializer, bool $fallible, string $extra = ''): string
	{
		$i = $layout->indices[$field];
		$call = "@$initializer(ptr %f$i$extra)";
		$text = "  %f$i = getelementptr %$layout->name, ptr %raw, i32 0, i32 $i\n";
		if (!$fallible) return $text . "  call void $call\n";
		$drops = '';
		foreach ($layout->fields as $previous => $type) {
			if ($previous === $field) break;
			if (field_lifetime::guarded($type)) continue; // Only reserved during heap layout initialization.
			$nested = $this->owned_layouts[$type] ?? null;
			if ($nested?->has_native_fields()) $drop = "destroy_fields_$type";
			elseif ($layout->native_field($previous)) $drop = $this->field_drop($layout, $type);
			else continue;
			$j = $layout->indices[$previous];
			if ($layout->buffer_slot($previous) === null && str_starts_with($drop, "scpp_")) $this->binding($drop);
			$drops = (($compact = $layout->buffer_slot($previous)) !== null
				? $this->field_buffer_drop($compact, $j, $layout->sparse_field($previous))
				: "  call void @$drop(ptr %f$j)\n") . $drops;
		}
		if ($drops === '') return $text . "  call void $call\n";
		$this->uses_personality = true;
		return $text . "  invoke void $call to label %next$i unwind label %rollback$i\n"
			. "rollback$i:\n  %ex$i = landingpad { ptr, i32 } cleanup\n" . $drops
			. "  resume { ptr, i32 } %ex$i\nnext$i:\n";
	}

	/** Emit the concrete layouts and addressable symbols needed by this unit. */
	private function declarations(): string
	{
		$text = '';
		foreach ($this->interface_ids as $name => $_) $text .= "@slot_$name = linkonce_odr constant i8 0\n";
		foreach ($this->implementations as $id => $methods) {
			$entries = [];
			foreach ($methods as $name => $sig) $entries[] = "{ ptr, ptr } { ptr @slot_$name, ptr @fn_$sig->name }";
			$entries[] = '{ ptr, ptr } zeroinitializer';
			$text .= "@methods_$id = linkonce_odr constant [" . count($entries) . ' x { ptr, ptr }] [' . implode(', ', $entries) . "]\n";
		}
		foreach ($this->type_ids as $id => $_) $text .= "@type_$id = linkonce_odr constant i8 0\n";
		foreach ($this->type_sets as $id => $ids) {
			$text .= "@members_$id = linkonce_odr constant [" . (count($ids) + 1) . ' x ptr] [' . implode(', ', array_map(static fn($v) => "ptr @type_$v", $ids)) . ", ptr null]\n";
		}
		foreach ($this->layouts as $layout) {
			$members = $layout->union_words !== 0 ? ['i64', "[$layout->union_words x i64]"]
				: array_map(static fn(string $type): string => self::layout_member_type($layout, $type), $layout->fields);
			foreach ($layout->sequence_elements as $field => $slot) {
				if (!$slot instanceof compact_buffer) continue;
				$this->buffer_provider($slot->element);
				$members[$field] = $slot->sparse ? '[3 x i64]' : self::owner_storage($slot->element);
			}
			$text .= "%$layout->name = type { " . implode(', ', $members ?: ['i8']) . " }\n";
		}
		foreach ($this->owned_layouts as $layout) {
			if (isset($this->owner_initializers[$layout->name]) || $layout->needs_owner_initialization()) {
				$attributes = $this->fallible_fields($layout) ? 'personality ptr @__gxx_personality_v0' : 'nounwind';
				if ($attributes !== 'nounwind') $this->uses_personality = true;
				$text .= "define internal void @init_$layout->name(ptr %raw, ptr %unused) $attributes {\n  store %$layout->name zeroinitializer, ptr %raw\n";
				foreach ($layout->fields as $field => $type) {
					$nested = $this->owned_layouts[$type] ?? null;
					if ($nested?->needs_owner_initialization()) {
						$text .= $this->construct_field($layout, $field, "init_$type", $this->fallible_fields($nested), ', ptr null');
						continue;
					}
					if ($type === 'vector_bool_t') {
						$i = $layout->indices[$field];
						$this->scalar_helpers['vector_bool_t_init'] = "declare void @scpp_vector_bool_t_init(ptr) nounwind\n";
						$this->scalar_helpers['vector_bool_t'] = "declare void @scpp_vector_bool_t_drop(ptr)\n";
						$text .= "  %f$i = getelementptr %$layout->name, ptr %raw, i32 0, i32 $i\n  call void @scpp_vector_bool_t_init(ptr %f$i)\n";
						continue;
					}
					if (($init = $this->text_hash_constructor($type)) !== null) {
						$i = $layout->indices[$field];
						$text .= "  %f$i = getelementptr %$layout->name, ptr %raw, i32 0, i32 $i\n  call void @$init(ptr %f$i)\n";
						continue;
					}
					if (isset(lowered_layout::OPTIONAL_COLLECTION_WORDS[$type]) || isset($layout->record_tables[$type]) || in_array($type, ['hash_int64', 'hash_string', 'hash_byte', 'hash_record', 'hash_record_string', ...lowered_layout::APPLICATION_HASH_MEMBERS], true)) {
						$this->bind_native_optional_hash($type);
						$i = $layout->indices[$field];
						$this->scalar_helpers["scpp_{$type}_init"] = "declare void @scpp_{$type}_init(ptr)\n";
						$this->scalar_helpers[$type] = "declare void @scpp_{$type}_drop(ptr) nounwind\n";
						$text .= "  %f$i = getelementptr %$layout->name, ptr %raw, i32 0, i32 $i\n  call void @scpp_{$type}_init(ptr %f$i)\n";
						continue;
					}
					if ($type === 'sequence') {
						$i = $layout->indices[$field];
						$element = $layout->sequence_elements[$field];
						$text .= "  %f$i = getelementptr %$layout->name, ptr %raw, i32 0, i32 $i\n";
						if (($compact = $layout->buffer_slot($field)) !== null) {
							$text .= $this->empty_owner($compact, "%f$i", $layout->sparse_field($field));
							continue;
						}
						$text .= $this->initialize_sequence_field($element, "%f$i", "%layout$i");
						continue;
					}
					if (isset(type_registry::BOXED_STORAGE[$type])) {
						$i = $layout->indices[$field];
						$init = "scpp_{$type}_box_null";
						$this->scalar_helpers[$init] = "declare void @$init(ptr)\n";
						$this->scalar_helpers[$type] = "declare void @scpp_{$type}_drop(ptr)\n";
						$text .= "  %f$i = getelementptr %$layout->name, ptr %raw, i32 0, i32 $i\n  call void @$init(ptr %f$i)\n";
						continue;
					}
					if ($type === 'exception') {
						$i = $layout->indices[$field];
						$this->scalar_helpers['scpp_exception_init'] = "declare void @scpp_exception_init(ptr)\n";
						$this->scalar_helpers['exception'] = "declare void @scpp_exception_drop(ptr)\n";
						$text .= "  %f$i = getelementptr %$layout->name, ptr %raw, i32 0, i32 $i\n  call void @scpp_exception_init(ptr %f$i)\n";
						continue;
					}
					if (isset(lowered_layout::NATIVE_FIELDS[$type])) {
						// The aggregate zero store has already cleared the live byte.
						if (field_lifetime::guarded($type)) continue;
						$init = $this->native_field_initializer($type);
						$text .= $this->construct_field($layout, $field, $init, type_registry::NATIVE_STORAGE[$type]['fallible_default'] ?? false);
						continue;
					}
					if ($type === 'nullable_string') {
						$i = $layout->indices[$field];
						$this->scalar_helpers['scpp_nullable_string_init'] = "declare void @scpp_nullable_string_init(ptr)\n";
						$this->scalar_helpers[$type] = "declare void @scpp_nullable_string_drop(ptr)\n";
						$text .= "  %f$i = getelementptr %$layout->name, ptr %raw, i32 0, i32 $i\n  call void @scpp_nullable_string_init(ptr %f$i)\n";
						continue;
					}
					if (!in_array($type, ['string', 'vector', 'vector_string'], true)) continue;
					$i = $layout->indices[$field];
					if ($type === 'string') $this->binding('scpp_string_default_field');
					$name = $type === 'vector' ? 'scpp_vec_init' : 'scpp_' . $type . '_default_field';
					$text .= "  %f$i = getelementptr %$layout->name, ptr %raw, i32 0, i32 $i\n  call void @$name(ptr %f$i)\n";
					$this->scalar_helpers[$type === 'vector' ? 'vec_init' : $name] = "declare void @$name(ptr) nounwind\n";
					$name = $type === 'vector' ? 'scpp_vec_drop' : 'scpp_' . $type . '_destroy_field';
					$this->scalar_helpers[$type === 'vector' ? 'vec_drop' : $name] = "declare void @$name(ptr) nounwind\n";
				}
				$text .= "  ret void\n}\n";
			}
			$name = $layout->name;
			$drop = $this->defined_drops[$name] ?? null;
			$call = $drop === null ? '' : "  call void @drop_$name(" . ($drop->needs_receiver() ? 'ptr %raw' : '') . ")\n";
			$split = $drop !== null && ($drop->after_constructor || $layout->owned_subobjects);
			$finish = "  call void @destroy_fields_$name(ptr %raw)\n  ret void\n}\n";
			$text .= "define internal void @destroy_$name(ptr %raw) nounwind {\n" . ($split ? '' : $call) . $finish;
			if ($drop !== null) $text .= "define internal void @destroy_completed_$name(ptr %raw) nounwind {\n" . $call . $finish;
			$text .= "define internal void @destroy_fields_$name(ptr %raw) nounwind {\n";
			if ($layout->optional_payload !== null && ($payload_drop = $this->defined_drops[$layout->fields['payload']] ?? null) !== null) {
				$text .= "  %present = getelementptr %$name, ptr %raw, i32 0, i32 {$layout->indices['present']}\n"
					. "  %flag = load i64, ptr %present\n  %live = icmp ne i64 %flag, 0\n"
					. "  br i1 %live, label %drop_payload, label %members\ndrop_payload:\n  store i64 0, ptr %present\n";
				if ($payload_drop->needs_receiver()) $text .= "  %payload = getelementptr %$name, ptr %raw, i32 0, i32 {$layout->indices['payload']}\n";
				$text .= "  call void @drop_{$payload_drop->record}(" . ($payload_drop->needs_receiver() ? 'ptr %payload' : '') . ")\n"
					. "  br label %members\nmembers:\n";
			}
			foreach ($layout->release_fields($this->owned_layouts) as $field => $type) {
				$i = $layout->indices[$field];
				$flag = $layout->owned_subobjects[$field] ?? null;
				if ($flag !== null || ($this->owned_layouts[$type] ?? null)?->managed_value || ($field === lowered_layout::BASE && $layout->owned_base)) {
					$text .= "  %f$i = getelementptr %$name, ptr %raw, i32 0, i32 $i\n";
					if ($flag !== null && ($member_drop = $this->defined_drops[$type] ?? null) !== null) {
						$index = $layout->indices[$flag];
						$text .= "  %flag$i = getelementptr %$name, ptr %raw, i32 0, i32 $index\n"
							. "  %completed$i = load i64, ptr %flag$i\n  %live$i = icmp ne i64 %completed$i, 0\n"
							. "  br i1 %live$i, label %drop$i, label %fields$i\ndrop$i:\n"
							. "  call void @drop_$type(" . ($member_drop->needs_receiver() ? "ptr %f$i" : '') . ")\n"
							. "  br label %fields$i\nfields$i:\n";
					}
					$text .= "  call void @destroy_fields_$type(ptr %f$i)\n";
					continue;
				}
				if (($compact = $layout->buffer_slot($field)) !== null) {
					$text .= "  %f$i = getelementptr %$layout->name, ptr %raw, i32 0, i32 $i\n"
						. $this->field_buffer_drop($compact, $i, $layout->sparse_field($field));
					continue;
				}
				$drop = $this->field_drop($layout, $type);
				$this->binding($drop);
				$text .= "  %f$i = getelementptr %$layout->name, ptr %raw, i32 0, i32 $i\n  call void @$drop(ptr %f$i)\n";
			}
			$text .= "  ret void\n}\n";
		}
		foreach (array_diff_key($this->imports, $this->storage) as $place) {
			$type = isset(type_registry::BOXED_STORAGE[$place->type]) ? self::native_storage_type($place->type) : match ($place->type) {
				'string' => self::TEXT_STORAGE,
				'vector' => '[4 x i64]',
				'shared', 'nullable_string' => 'ptr',
				default => isset($this->layouts[$place->type]) ? '%' . $place->type
					: (in_array($place->type, [...lowered_layout::HASH_MEMBERS, ...lowered_layout::APPLICATION_HASH_MEMBERS], true) ? 'ptr' : 'i64'),
			};
			$text .= "@$place->name = external global $type\n";
		}
		$constructors = $destructors = [];
		foreach ($this->storage as $global) {
			if ($global->layouts) {
				$text .= "@$global->name = global %$global->type zeroinitializer, align 8\n";
				if ($global->initializer !== null) $constructors[] = "call void @fn_{$global->initializer->name}()";
				$destructors[] = "call void @destroy_$global->type(ptr @$global->name)";
			} elseif (lowered_layout::carrier_layout_name($global->type)) {
				$layout = $this->layouts[$global->type];
				$state = self::layout_member_type($layout, $layout->fields['present']);
				$payload = self::layout_member_type($layout, $layout->fields['payload']);
				$value = $global->initial === null ? 'zeroinitializer' : "{ $state 1, $payload $global->initial }";
				$text .= "@$global->name = global %$global->type $value\n";
			} elseif ($global->type === 'nullable_string') {
				$text .= "@$global->name = global ptr null\n";
				$this->scalar_helpers['scpp_nullable_string_init'] = "declare void @scpp_nullable_string_init(ptr)\n";
				$this->scalar_helpers['nullable_string'] = "declare void @scpp_nullable_string_drop(ptr)\n";
				$constructors[] = "call void @scpp_nullable_string_init(ptr @$global->name)";
				$destructors[] = "call void @scpp_nullable_string_drop(ptr @$global->name)";
				if ($global->initial !== null) {
					$this->uses_string_storage = true;
					$this->scalar_helpers['scpp_nullable_string_wrap'] = "declare void @scpp_nullable_string_wrap(ptr, ptr)\n";
					$drop = $this->declare_native_drop(type_registry::native_destructor('string'));
					$literal = $this->literal($global->initial);
					$length = strlen($global->initial);
					$constructors[] = "%$global->name.text = alloca " . self::TEXT_SLOT;
					$constructors[] = "call void @scpp_string_bytes(ptr %$global->name.text, ptr $literal, i64 $length)";
					$constructors[] = "call void @scpp_nullable_string_wrap(ptr @$global->name, ptr %$global->name.text)";
					$constructors[] = "call void @$drop(ptr %$global->name.text)";
				}
			} elseif (isset(type_registry::BOXED_STORAGE[$global->type])) {
				$type = $global->type;
				$alignment = type_registry::BOXED_STORAGE[$type]['alignment'];
				$text .= "@$global->name = global " . self::native_storage_type($type) . " zeroinitializer, align $alignment\n";
				$constructors[] = "call void @scpp_{$type}_box_null(ptr @$global->name)";
				$destructors[] = "call void @scpp_{$type}_drop(ptr @$global->name)";
				$this->scalar_helpers["scpp_{$type}_box_null"] = "declare void @scpp_{$type}_box_null(ptr)\n";
				$this->scalar_helpers[$type] = "declare void @scpp_{$type}_drop(ptr)\n";
			} elseif ($global->type === 'vector') {
				$text .= "@$global->name = global [4 x i64] zeroinitializer, align 8\n";
				$count = count($global->words);
				$data = 'null';
				if ($count) {
					$data = "@$global->name.words";
					$text .= "$data = private constant [$count x i64] [i64 " . implode(', i64 ', $global->words) . "]\n";
				}
				$this->scalar_helpers['vec_from_pack'] = "declare void @scpp_vec_from_pack(ptr, ptr, i64)\n";
				$this->scalar_helpers['vec_drop'] = "declare void @scpp_vec_drop(ptr) nounwind\n";
				$constructors[] = "call void @scpp_vec_from_pack(ptr @$global->name, ptr $data, i64 $count)";
				$destructors[] = "call void @scpp_vec_drop(ptr @$global->name)";
			} elseif ($global->type === 'string') {
				$text .= "@$global->name = global " . self::TEXT_STORAGE . " zeroinitializer, align " . lowered_slot_layout::TEXT_ALIGNMENT . "\n";
				$literal = $this->literal($global->initial);
				$length = strlen($global->initial);
				$constructors[] = "call void @scpp_string_bytes(ptr @$global->name, ptr $literal, i64 $length)";
				$drop = type_registry::native_destructor($global->type) ?? throw new \LogicException('Missing native destructor');
				$binding = $this->declare_native_drop($drop);
				$destructors[] = "call void @$binding(ptr @$global->name)";
				$this->uses_string_storage = true;
			} elseif (in_array($global->type, [...lowered_layout::HASH_MEMBERS, ...lowered_layout::APPLICATION_HASH_MEMBERS], true)) {
				$type = $global->type;
				$text .= "@$global->name = global ptr null\n";
				$init = $this->text_hash_constructor($type);
				if ($init === null) {
					$init = "scpp_{$type}_init";
					$this->scalar_helpers[$init] = "declare void @$init(ptr)\n";
					$this->scalar_helpers[$type] = "declare void @scpp_{$type}_drop(ptr) nounwind\n";
				}
				$constructors[] = "call void @$init(ptr @$global->name)";
				$destructors[] = "call void @scpp_{$type}_drop(ptr @$global->name)";
			} elseif ($global->type === 'shared') {
				$text .= "@$global->name = global ptr null\n";
				$destructors[] = "call void @{$this->owner('drop_shared')}(ptr @$global->name)";
			} else $text .= "@$global->name = global i64 $global->initial\n";
		}
		if ($constructors) $text .= self::storage_lifetime('ctors', $constructors);
		if ($destructors) $text .= self::storage_lifetime('dtors', array_reverse($destructors));
		return $text;
	}

	/**
	 * Assemble declarations and definitions for this source unit.
	 *
	 * @param array<string,array{body:string,declarations:string[]}> $optimization
	 */
	public function finish(array $optimization = []): string
	{
		$imports = '';
		foreach (array_diff_key($this->called, $this->defined) as $callee) {
			$type = self::result_type($callee);
			if (in_array('pack', $callee->inputs, true)) $this->uses_pack = true;
			$args = self::parameters($callee);
			$imports .= "declare $type @fn_{$callee->name}($args)" . ($callee->noreturn ? " noreturn" : "") . "\n";
		}
		$pack = $this->uses_pack ? self::PACK_DECLARATIONS : '';
		if ($this->uses_pack || $this->uses_memcpy) $pack .= "declare void @llvm.memcpy.p0.p0.i64(ptr, ptr, i64, i1 immarg)\n";
		$stack = $this->uses_stack_scopes ? "declare ptr @llvm.stacksave()\ndeclare void @llvm.stackrestore(ptr)\n" : '';
		$declarations = $this->declarations();
		$header = $this->task_declarations() . $this->cursor_declarations() . $this->owner_declarations() . $declarations . $this->cleanup_declarations() . $stack . $pack . "declare i64 @scpp_scalar_argc()\ndeclare i32 @scpp_scalar_exit(i64)\n" . $imports;
		$dependencies = [];
		$bodies = '';
		foreach (array_intersect_key($optimization, $this->provider_calls) as $name => $entry) {
			$header = preg_replace("/^declare i64 @$name\\([^\\n]*\\n/m", '', $header);
			$bodies .= $entry['body'] . "\n";
			foreach ($entry['declarations'] as $symbol => $line) {
				if (!str_contains($header, "@$symbol(")) $dependencies[$symbol] = $line . "\n";
			}
		}
		return $header . implode('', $dependencies) . $bodies . $this->definitions;
	}

	/** Emit a single static binding for both heap and inline default construction. */
	private function native_field_initializer(string $type): string
	{
		$init = "scpp_{$type}_default_field";
		if ($type === 'exception') $init = 'scpp_exception_init';
		elseif (!isset($this->fixed[$init])) {
			$this->runtime_calls[$init] = new lowered_runtime_call("scpp::$type", lowered_layout::NATIVE_FIELDS[$type], [],
				new scalar_place('field', $type), native_access::construct);
		}
		$this->scalar_helpers[$init] = "declare void @$init(ptr)\n";
		$this->scalar_helpers[$type] = "declare void @scpp_{$type}_drop(ptr)\n";
		return $init;
	}

	/** STATIC METHODS */
	/**
	 * Emit each used adapter once across all source units.
	 * @param array<string,Llvm_Field_Adapter|lowered_position_index|lowered_runtime_call|lowered_json_record_decode|Llvm_Record_Table|Llvm_Table_Policy|Llvm_Stored_Value|Llvm_Structural_Export|Llvm_Structural_Dump|lowered_source_path|Llvm_Native_Sequence_Element|Llvm_Native_Optional_Hash> $calls
	 */
	public static function runtime_adapters(array $calls): string
	{
		ksort($calls, SORT_STRING);
		return self::finish_adapters(...self::render_adapters($calls));
	}

	/** Render plain text while lowered contracts are live. Retained units keep no references to preparation.
	 * @param array<string,object> $calls
	 * @return array<string,array{array<string,string>,string,array<string,bool>}>
	 */
	public static function adapter_parts(array $calls /** array<string,object> */): array
	{
		$parts = [];
		foreach ($calls as $symbol => $binding) $parts[$symbol] = self::render_adapters([$symbol => $binding]);
		return $parts;
	}

	/** @param array<string,object> $calls
	 * @return array{array<string,string>,string,array<string,bool>}
	 */
	private static function render_adapters(array $calls /** array<string,object> */): array
	{
		$headers = [];
		$bodies = '';
		$native_values = [];
		foreach ($calls as $symbol => $binding) {
			if ($binding instanceof Llvm_Field_Adapter) {
				$header = lowered_layout::NATIVE_FIELDS[$binding->type] ?? match ($binding->type) {
					'vector_float64' => 'scpp/vectors.hpp',
					'hash_vector_string_string' => 'scpp/hashes.hpp',
				};
				$headers[$header] = "#include <$header>\n";
				$headers['new'] = "#include <new>\n";
				if ($binding->operation === 'range') $headers['range'] = "#include <scpp/detail/vector_application_storage.hpp>\n";
				$native_values[$binding->type] = true;
				$bodies .= $binding->body($symbol);
				$type = $binding->type;
				if ($binding->operation === 'acquire' && !isset(type_registry::NATIVE_STORAGE[$type])) {
					$bodies .= "extern \"C\" void scpp_{$type}_move_replace(scpp::$type* dst, scpp::$type* src) noexcept { *dst = static_cast<scpp::$type&&>(*src); }\n";
				}
				continue;
			}
			if ($binding instanceof lowered_position_index) {
				$headers['position_index'] = "#include <scpp/position_index.hpp>\n";
				$headers['sequence'] ??= file_get_contents(__DIR__ . '/../native/sequence.hpp');
				if ($binding->ids->buffer !== null) $headers['compact_buffer'] ??= file_get_contents(__DIR__ . '/../native/compact_buffer.hpp');
				$storage = $binding->ids->buffer !== null ? 'scpp_ir::buffer_header'
					: ($binding->key === 'int64' ? 'scpp::vector_int64' : 'scpp_ir::sequence');
				$key = $binding->key . '_t';
				$type = "scpp::position_index<$key>";
				$init = Native_Expression::position_index($binding, 'ids', 'strategy', 'budget');
				$bodies .= <<<CPP

extern "C" $type* $symbol(const $storage* source, int64_t strategy, int64_t budget) {
    const auto& ids = *source;
    return new $type($init);
}
extern "C" void {$symbol}_find(void* out, const $type* table, int64_t id) noexcept {
    const auto slot = table->find_position(static_cast<$key>(id));
    const int64_t result[] = {slot != UINT32_MAX, slot == UINT32_MAX ? 0 : static_cast<int64_t>(slot)};
    __builtin_memcpy(out, result, sizeof(result));
}
extern "C" void {$symbol}_drop($type* table) noexcept { delete table; }

CPP;
				continue;
			}
			if ($binding instanceof lowered_source_path) {
				$headers['source_path'] = Cpp_String_Literals::SOURCE_PATH_HEADER . "#include <new>\n#include <string>\n";
				$bodies .= <<<'CPP'
extern "C" void scpp_source_path(void* destination, const char* suffix) {
    std::string path{SCPP_SOURCE_ROOT_FROM_EXE "/"};
    path += suffix;
    ::new (destination) scpp::string(scpp::php::source_path(path.c_str()));
}

CPP;
				continue;
			}
			if ($binding instanceof Llvm_Structural_Dump) {
				$bodies .= $binding->adapter($symbol);
				continue;
			}
			if ($binding instanceof lowered_json_record_decode) {
				require_once __DIR__ . '/../emit_cpp/unit.php';
				$headers['sequence'] ??= file_get_contents(__DIR__ . '/../native/sequence.hpp');
				if (Generic_Policy::compact_buffers()) $headers['compact_buffer'] ??= file_get_contents(__DIR__ . '/../native/compact_buffer.hpp');
				$bodies .= (new Scalar_Cpp())->finish_json_adapter($binding, $headers);
				continue;
			}
			if ($binding instanceof Llvm_Native_Optional_Hash) {
				$headers['record_table'] ??= Native_Record_Table::header();
				$headers['application_hash_bindings'] ??= file_get_contents(__DIR__ . '/../native/application_hash_bindings.hpp');
				$bodies .= $binding->adapter();
				continue;
			}
			if ($binding instanceof Llvm_Native_Sequence_Element) {
				$headers[$binding->header] = "#include <$binding->header>\n";
				$headers['sequence'] ??= file_get_contents(__DIR__ . '/../native/sequence.hpp');
				$bodies .= $binding->adapter();
				continue;
			}
			if ($binding instanceof Llvm_Structural_Export) {
				if ($binding->uses_owners()) $headers['owner_support'] ??= file_get_contents(__DIR__ . '/../native/owner_support.hpp');
				$headers[$binding->header()] ??= "#include <{$binding->header()}>\n";
				$headers['structural_export'] ??= "#include <scpp/encoder.hpp>\n#include <scpp/string/type.hpp>\n";
				$headers['sequence'] ??= file_get_contents(__DIR__ . '/../native/sequence.hpp');
				if (Generic_Policy::compact_buffers()) $headers['compact_buffer'] ??= file_get_contents(__DIR__ . '/../native/compact_buffer.hpp');
				$bodies .= $binding->adapter($headers);
				continue;
			}
			if ($binding instanceof Llvm_Stored_Value) {
				if ($binding->layout->sequence_elements) {
					$headers['sequence'] ??= file_get_contents(__DIR__ . '/../native/sequence.hpp');
					$headers['compact_buffer'] ??= file_get_contents(__DIR__ . '/../native/compact_buffer.hpp');
				}
				$headers['stored_value'] ??= "#include <scpp/string/type.hpp>\n" . file_get_contents(__DIR__ . '/../native/stored_value.hpp');
				if ($binding->layout->optional_payload !== null) $headers['stored_optional'] ??= file_get_contents(__DIR__ . '/../native/stored_optional.hpp');
				$headers['sequence'] ??= file_get_contents(__DIR__ . '/../native/sequence.hpp');
				$binding->declarations($headers);
				$bodies .= $binding->adapter(str_starts_with($symbol, 'g_buffer_'));
				continue;
			}
			if ($binding instanceof Llvm_Record_Table || $binding instanceof Llvm_Table_Policy) {
				$headers['record_table'] ??= Native_Record_Table::header();
				if ($binding instanceof Llvm_Record_Table && $binding->table->optional)
					$headers['stored_optional'] ??= file_get_contents(__DIR__ . '/../native/stored_optional.hpp');
				$bodies .= $binding->adapter($headers);
				continue;
			}
			if ($binding->access === native_access::construct) $native_values[$binding->result->type] = true;
			$headers[$binding->header] = "#include <$binding->header>\n";
			foreach ($binding->adapter?->headers ?? [] as $header) $headers[$header] = "#include <$header>\n";
			$borrow = $binding->access === native_access::borrow;
			$params = $binding->result === null || $borrow ? [] : ['void* out'];
			$args = [];
			$setup = '';
			foreach ($binding->arguments as $i => $arg) {
				if ($arg->kind === 'word_callback' && !$arg->captures) {
					$params[] = "std::int64_t (*value$i)(std::int64_t)";
					$args[] = "value$i";
					continue;
				}
				if ($arg->kind === 'byte_predicate') {
					$headers['byte_predicate'] = file_get_contents(__DIR__ . '/../native/byte_predicate.hpp');
					$params[] = "std::int64_t (*value$i)(std::int64_t)";
					$args[] = "scpp_ir::byte_predicate(value$i).get()";
					continue;
				}
				if (str_starts_with($arg->kind, 'table_')) {
					$row = 'scpp::' . substr($arg->kind, 6);
					$headers['callback_table'] = Native_Record_Table::header() . file_get_contents(__DIR__ . '/../native/callback_table.hpp');
					$params[] = "void (*invoke$i)(void*, $row*, void*)";
					$params[] = "const scpp_ir::callable_hash* table$i";
					$args[] = "scpp_ir::callback_table<$row>(*table$i, [=]($row& row, scpp::application_control*& owner) { "
						. "alignas(scpp::string) unsigned char storage[sizeof(scpp::string)]; invoke$i(storage, &row, &owner); "
						. "auto* p = __builtin_launder(reinterpret_cast<scpp::string*>(storage)); scpp::string result(static_cast<scpp::string&&>(*p)); p->~string(); return result; })";
					continue;
				}
				if (in_array($arg->kind, ['word_string_callback', 'word_callback'], true) || str_ends_with($arg->kind, '_word_callback') || str_starts_with($arg->kind, 'callback_')) {
					$word = $arg->kind === 'word_callback' || str_ends_with($arg->kind, '_word_callback');
					$scalar_input = $arg->kind === 'word_callback' || $arg->kind === 'word_string_callback';
					$boxed = str_starts_with($arg->kind, 'callback_box_');
					$row = $boxed ? 'scpp::' . substr($arg->kind, 13) : ($scalar_input ? 'std::int64_t' : 'scpp::' . ($word ? substr($arg->kind, 0, -14) : substr($arg->kind, 9)));
					$types = $word ? [] : ['void*'];
					$actuals = $word ? [] : ['bytes'];
					$types[] = $scalar_input ? $row : "$row*";
					$actuals[] = $scalar_input ? 'row' : '&row';
					$bound = [];
					foreach ($arg->captures as $j => $capture) {
						$name = "capture{$i}_$j";
						if ($capture instanceof scalar_place && $capture->type === 'hash_string_string') {
							$headers['scpp/hashes.hpp'] = "#include <scpp/hashes.hpp>\n";
						}
						$type = $capture instanceof scalar_place ? match ($capture->type) {
							'string' => 'scpp::string*',
							'hash_string_string' => 'scpp::hash_string_string*',
							'shared' => 'void*',
							default => 'std::int64_t*',
						} : 'std::int64_t';
						$types[] = $type;
						$actuals[] = $name;
						$bound[] = "$type $name";
					}
					$params[] = ($word ? 'std::int64_t' : 'void') . " (*value$i)(" . implode(', ', $types) . ')';
					array_push($params, ...$bound);
					if ($word) {
						$args[] = "[=]($row row) { return value$i(" . implode(', ', $actuals) . "); }";
						continue;
					}
					if ($boxed) {
						$actuals[0] = '&result';
						$args[] = "[=]($row row) { $row result; value$i(" . implode(', ', $actuals) . "); return result; }";
						continue;
					}
					$args[] = "[=]($row row) { alignas(scpp::string) unsigned char bytes[sizeof(scpp::string)]; "
						. "value$i(" . implode(', ', $actuals) . "); auto* built = __builtin_launder(reinterpret_cast<scpp::string*>(bytes)); "
						. "scpp::string result(static_cast<scpp::string&&>(*built)); built->~string(); return result; }";
					continue;
				}
				[$type, $value] = match (isset(type_registry::OPTIONAL_COLLECTION_HEADERS[$arg->kind]) ? 'native_optional' : $arg->kind) {
					'native_optional' => ['const scpp::' . $arg->kind . '*', "*value$i"],
					'sequence' => ['const void*', "value$i"],
					'fixed_bytes' => ['const unsigned char*', "value$i"],
					'string' => ['const scpp::string*', "*value$i"],
					'exception' => ['const scpp::exception*', "*value$i"],
					'native_transfer' => ["scpp::{$arg->value->type}*", "*value$i"],
					'native_result' => ["const scpp::{$arg->value->type}*", "*value$i"],
					'nullable_int64' => ['const void*', "(words{$i}[0] ? scpp::nullable_int64(words{$i}[1]) : scpp::nullable_int64{})"],
					'nullable_bool_t' => ['const void*', "(words{$i}[0] ? scpp::nullable_bool_t(bool(words{$i}[1])) : scpp::nullable_bool_t{})"],
					'nullable_float64' => ['const void*', "(words{$i}[0] ? scpp::nullable_float64(__builtin_bit_cast(double, words{$i}[1])) : scpp::nullable_float64{})"],
					'vector_int64' => ['const scpp::vector_int64*', "*value$i"],
					'vector_string' => ['const scpp::vector_string*', "*value$i"],
					'hash_int64_int64', 'hash_int64_string', 'hash_uint8_int64', 'regex_nullable_offset_capture', 'vector_vector_nullable_string', 'vector_hash_nullable_string_string', 'vector_vector_regex_offset_capture', 'vector_hash_regex_offset_capture_string', 'vector_vector_regex_nullable_offset_capture', 'vector_hash_regex_nullable_offset_capture_string', 'hash_vector_nullable_string_string', 'hash_vector_regex_offset_capture_string', 'hash_vector_regex_nullable_offset_capture_string', 'vector_nullable_string', 'vector_regex_nullable_offset_capture', 'hash_nullable_string_string', 'hash_regex_nullable_offset_capture_string', 'hash_regex_offset_capture_string', 'hash_mysqli_stmt_string', 'regex_offset_capture', 'vector_regex_offset_capture', 'hash_string_int64', 'hash_string_string', 'vector_vector_string', 'vector_hash_string_string', 'hash_vector_string_string' => ["const scpp::{$arg->kind}*", "*value$i"],
					'vector_int64_ref', 'hash_int64_int64_ref', 'hash_int64_string_ref', 'hash_uint8_int64_ref', 'vector_bool_t_ref', 'vector_float64_ref', 'vector_vector_nullable_string_ref', 'vector_hash_nullable_string_string_ref', 'vector_vector_regex_offset_capture_ref', 'vector_hash_regex_offset_capture_string_ref', 'vector_vector_regex_nullable_offset_capture_ref', 'vector_hash_regex_nullable_offset_capture_string_ref', 'hash_vector_nullable_string_string_ref', 'hash_vector_regex_offset_capture_string_ref', 'hash_vector_regex_nullable_offset_capture_string_ref', 'vector_nullable_string_ref', 'vector_regex_nullable_offset_capture_ref', 'hash_nullable_string_string_ref', 'hash_regex_nullable_offset_capture_string_ref', 'hash_regex_offset_capture_string_ref', 'hash_mysqli_stmt_string_ref', 'vector_regex_offset_capture_ref', 'hash_string_int64_ref', 'hash_string_string_ref', 'vector_vector_string_ref', 'vector_hash_string_string_ref', 'hash_vector_string_string_ref' => ['scpp::' . substr($arg->kind, 0, -4) . '*', "*value$i"],
					'vector_string_ref' => ['scpp::vector_string*', "*value$i"],
					'nullable_collection_ref' => ["scpp::{$arg->value->type}*", "*value$i"],
					'text_builder_ref', 'string_parts_builder_ref' => ['scpp::' . substr($arg->kind, 0, -4) . '*', "*value$i"],
					'file_lock_ref' => ['scpp::file_lock_handle*', "*value$i"],
					'nullable_json_parse_error' => ['scpp::nullable_json_parse_error*', "*value$i"],
					'function_fragment', 'fragment_session', 'process_channel', 'nullable_process_channel', 'process_handle', 'process_output', 'fcgi_listener', 'mysqli_transaction_state', 'mysqli_result', 'result_or_bool_mysqli_result', 'result_or_false_mysqli_result', 'mysqli_stmt', 'result_or_false_mysqli_stmt', 'mysqli_cursor', 'result_or_false_mysqli_cursor', 'vector_bool_t', 'vector_float64', 'mysqli_batch', 'mysqli_layout', 'mysqli', 'result_mysqli', 'ui_app', 'ui_window', 'ui_event', 'webview', 'nullable_ui_window', 'nullable_ui_event', 'nullable_webview', 'fcgi_request', 'fcgi_exchange', 'nullable_fcgi_exchange', 'curl_handle', 'curl_response', 'file_stream', 'text_builder', 'string_parts_builder', 'unix_listener', 'unix_connection', 'file_stamp', 'result_file_stamp', 'file_pin_handle', 'file_lock_handle', 'json_parse_error', 'json_document', 'json_node', 'json_pull_reader', 'nullable_string', 'mixed', 'dynamic' => ["const scpp::{$arg->kind}*", "*value$i"],
					'result_vector_string', 'result_or_bool_vector_string', 'result_or_false_vector_string', 'result_bool_t', 'result_process_output', 'result_float64', 'result_or_false_float64', 'result_string', 'result_int64', 'result_mixed', 'result_dynamic', 'result_or_false_mixed', 'result_or_false_string', 'result_or_bool_string', 'result_json_document', 'result_json_node' => ['const scpp::' . $arg->kind . '*', "*value$i"],
					'dynamic_ref' => ['scpp::dynamic*', "*value$i"],
					'mixed_ref' => ['scpp::mixed*', "*value$i"],
					'string_ref' => ['scpp::string*', "*value$i"],
					'float_ref' => ['double*', "*value$i"],
					'int_ref' => ['std::int64_t*', "*value$i"],
					'int', 'exact_int' => ['std::int64_t', "value$i"],
					'uint64' => ['std::uint64_t', "value$i"],
					'float64_bits' => ['std::int64_t', "__builtin_bit_cast(double, value$i)"],
					'null' => ['std::int64_t', 'nullptr'],
					'bool' => ['std::int64_t', "bool(value$i)"],
				};
				if (in_array($arg->kind, ['nullable_int64', 'nullable_bool_t', 'nullable_float64'], true)) $setup .= "    std::int64_t words{$i}[2]; __builtin_memcpy(words$i, value$i, sizeof(words$i));\n";
				$params[] = "$type value$i";
				$args[] = $value;
			}
			$call = Native_Expression::render($binding, $args);
			$result = $borrow ? 'void*' : 'void';
			$bodies .= "extern \"C\" $result $symbol(" . implode(', ', $params) . ") {\n"
				. $setup . ($borrow ? "    return $call;\n" : ($binding->access === native_access::construct ? "    ::new (out) scpp::{$binding->result->type}($call);\n" : match ((isset(type_registry::MODULE_VALUE_HEADERS[$binding->result?->type]) || isset(type_registry::OPTIONAL_COLLECTION_HEADERS[$binding->result?->type])) ? 'module_value' : $binding->result?->type) {
					null => "    (void)($call);\n",
					'ir_nullable_int64', 'ir_false_int64', 'ir_nullable_bool_t' => "    const auto selected = $call;\n    const std::int64_t words[]{selected.has_value(), selected.has_value() ? selected.value() : 0};\n    __builtin_memcpy(out, words, sizeof(words));\n",
					'ir_segment_range' => "    const auto range = $call;\n    const std::int64_t bounds[]{range.offset, range.length};\n    __builtin_memcpy(out, bounds, sizeof(bounds));\n",
					'string' => "    ::new (out) scpp::{$binding->result->type}($call);\n",
					'exception' => "    *static_cast<scpp::exception*>(out) = $call;\n",
					'module_value', 'nullable_json_parse_error', 'nullable_process_channel', 'result_process_handle', 'result_process_output', 'result_or_bool_mysqli_result', 'result_or_false_mysqli_result', 'result_or_false_mysqli_stmt', 'result_or_false_mysqli_cursor', 'vector_bool_t', 'vector_float64', 'result_mysqli', 'result_ui_app', 'result_ui_window', 'result_webview', 'nullable_ui_window', 'nullable_ui_event', 'nullable_webview', 'nullable_fcgi_exchange', 'result_curl_handle', 'result_or_false_curl_handle', 'result_curl_response', 'nullable_string', 'mixed', 'dynamic', 'result_or_false_file_stream', 'text_builder', 'string_parts_builder', 'result_file_stamp', 'result_file_pin_handle', 'result_file_lock_handle', 'result_json_document', 'result_json_node', 'vector_string', 'result_bool_t', 'result_float64', 'result_or_false_float64', 'result_int64', 'result_dynamic', 'result_mixed', 'vector_vector_nullable_string', 'vector_hash_nullable_string_string', 'vector_vector_regex_offset_capture', 'vector_hash_regex_offset_capture_string', 'vector_vector_regex_nullable_offset_capture', 'vector_hash_regex_nullable_offset_capture_string', 'hash_vector_nullable_string_string', 'hash_vector_regex_offset_capture_string', 'hash_vector_regex_nullable_offset_capture_string', 'vector_nullable_string', 'vector_regex_nullable_offset_capture', 'hash_nullable_string_string', 'hash_regex_nullable_offset_capture_string', 'hash_regex_offset_capture_string', 'hash_mysqli_stmt_string', 'vector_regex_offset_capture', 'result_or_false_vector_regex_offset_capture', 'result_or_false_mixed', 'result_or_false_vector_string', 'hash_string_int64', 'hash_string_string', 'result_or_false_hash_string_int64', 'result_or_false_hash_string_string', 'vector_vector_string', 'vector_hash_string_string', 'hash_vector_string_string', 'result_or_false_vector_vector_string', 'result_or_false_vector_hash_string_string', 'result_vector_string', 'result_or_bool_vector_string', 'result_string', 'result_or_false_string', 'result_or_bool_string', 'result_or_false_string' => "    *static_cast<scpp::{$binding->result->type}*>(out) = $call;\n",
					'vector', 'hash_int64', 'hash_string', 'hash_byte' => '    *static_cast<scpp::' . match ($binding->result->type) {
						'vector' => 'vector_int64', 'hash_int64' => 'hash_int64_int64', 'hash_string' => 'hash_int64_string', 'hash_byte' => 'hash_uint8_int64',
					} . "*>(out) = $call;\n",
					'u64' => "    *static_cast<std::uint64_t*>(out) = $call;\n",
					'i64' => "    *static_cast<std::int64_t*>(out) = $call;\n",
				})) . "}\n";
		}
		return [$headers, $bodies, $native_values];
	}

	/** Assemble the deterministic union, including singleton helpers shared by several symbols.
	 * @param array<string,array{array<string,string>,string,array<string,bool>}> $parts
	 */
	public static function assemble_adapters(array $parts): string
	{
		ksort($parts, SORT_STRING);
		$headers = $native_values = [];
		$bodies = '';
		foreach ($parts as [$includes, $body, $values]) {
			$headers += $includes;
			$bodies .= $body;
			$native_values += $values;
		}
		return self::finish_adapters($headers, $bodies, $native_values);
	}

	/** Complete shared constructors and cleanup after all source contributions.
	 * @param array<string,string> $headers
	 * @param array<string,bool> $native_values
	 */
	private static function finish_adapters(array $headers, string $bodies, array $native_values): string
	{
		foreach (array_keys($native_values) as $type) {
			if (isset(type_registry::PRECOMPILED_OPTIONALS[$type]) || in_array($type, ['nullable_string', 'result_bool_t', 'result_float64', 'result_or_false_float64',
				'result_int64', 'result_string', 'result_or_false_string', 'result_or_bool_string',
				'result_vector_string', 'vector_bool_t', ...array_keys(type_registry::BOXED_STORAGE)], true)) continue; // Already supplied by the native helpers.
			if ($type === 'exception') {
				$bodies .= lowered_layout::storage_checks($type);
				continue;
			}
			$native_guard = match ($type) {
				'result_mixed' => '__has_include(<scpp/json/decode_mixed.hpp>) || __has_include(<scpp/curl/getinfo.hpp>)',
				'result_dynamic' => '__has_include(<scpp/json/decode.hpp>)',
				default => null,
			};
			if ($native_guard !== null) $bodies .= "#if !($native_guard)\n";
			$profile = type_registry::NATIVE_STORAGE[$type] ?? null;
			if ($profile !== null) {
				$bodies .= lowered_layout::storage_checks($type)
					. "extern \"C\" void scpp_{$type}_move_replace(scpp::$type* dst, scpp::$type* src) noexcept { *dst = static_cast<scpp::$type&&>(*src); }\n";
			} else {
				$words = in_array($type, self::THREE_WORD_VECTORS, true) ? 3 : 1;
				$bodies .= "static_assert(sizeof(scpp::$type) == $words * sizeof(void*) && alignof(scpp::$type) <= alignof(void*));\n";
			}
			$rhs = ($profile['fallible_copy'] ?? false) ? "scpp::$type(*src)" : '*src';
			$bodies .= "extern \"C\" void scpp_{$type}_drop(scpp::$type* p) { p->~$type(); }\n"
				. "extern \"C\" void scpp_{$type}_assign(scpp::$type* dst, const scpp::$type* src) { *dst = $rhs; }\n";
			if (str_starts_with($type, 'nullable_') || str_starts_with($type, 'result_')) {
				$bodies .= "extern \"C\" std::int64_t scpp_{$type}_present(const scpp::$type* p) { return p->has_value(); }\n";
			}
			if (str_starts_with($type, 'nullable_')) {
				$payload = substr($type, strlen('nullable_'));
				$bodies .= "extern \"C\" void scpp_{$type}_copy_payload(scpp::$payload* dst, const scpp::$type* p) { *dst = p->value(); }\n";
			}
			if (str_starts_with($type, 'result_')) {
				$prefix = match (true) {
					str_starts_with($type, 'result_or_false_') => 'result_or_false_',
					str_starts_with($type, 'result_or_bool_') => 'result_or_bool_',
					default => 'result_',
				};
				$payload = substr($type, strlen($prefix));
				$bodies .= "extern \"C\" void scpp_{$type}_copy_payload(scpp::$payload* dst, const scpp::$type* p) { *dst = p->value(); }\n";
				if ($prefix === 'result_') $bodies .= "extern \"C\" void scpp_{$type}_error(scpp::exception* dst, const scpp::$type* p) { *dst = p->has_value() ? scpp::exception{} : p->error(); }\n";
			}
			if ($native_guard !== null) $bodies .= "#endif\n";
		}
		return "// Generated by lowered_ir LLVM runtime bindings.\n#include <new>\n#include <cstdint>\n" . implode('', $headers) . $bodies;
	}

	private static function native_storage_type(string $type): string
	{
		if ($type === 'exception') return '[2 x ptr]';
		$profile = type_registry::NATIVE_STORAGE[$type] ?? type_registry::BOXED_STORAGE[$type];
		$unit = $profile['alignment'];
		return '[' . intdiv($profile['size'], $unit) . ' x i' . (8 * $unit) . ']';
	}

	/** Map ABI storage kinds for both record declarations and layout queries. */
	private static function layout_member_type(lowered_layout $layout, string $type): string
	{
		if (isset(lowered_stored_value::NATIVE_MEMBERS[$type])) return '[' . lowered_stored_value::NATIVE_MEMBERS[$type][1] . ' x i64]';
		if (field_lifetime::guarded($type)) return '{ ' . self::native_storage_type($type) . ', i8 }';
		if (isset(type_registry::NATIVE_STORAGE[$type]) || isset(type_registry::BOXED_STORAGE[$type])) return self::native_storage_type($type);
		if (isset(lowered_layout::NATIVE_FIELDS[$type]) || isset($layout->record_tables[$type])
			|| in_array($type, [...lowered_layout::APPLICATION_HASH_MEMBERS, ...lowered_layout::HASH_MEMBERS], true)) return 'ptr';
		if (isset(lowered_layout::OPTIONAL_COLLECTION_WORDS[$type])) return '[' . lowered_layout::OPTIONAL_COLLECTION_WORDS[$type] . ' x i64]';
		return match ($type) {
			'i8', 'u8' => 'i8', 'i16', 'u16' => 'i16', 'i32', 'u32' => 'i32', 'i64', 'u64' => 'i64', 'f64' => 'double',
			'shared', 'weak', 'unique', 'method', 'nullable_string' => 'ptr',
			'sequence' => '[3 x i64]',
			default => str_starts_with($type, 'bytes_') ? '[' . substr($type, 6) . ' x i8]' : '%' . $type,
		};
	}

	/** @param string[] $calls Calls for this unit's static object construction or destruction. */
	private static function storage_lifetime(string $list, array $calls): string
	{
		$entry = '{ i32, ptr, ptr }';
		$text = "@llvm.global_$list = appending global [1 x $entry] [$entry { i32 65535, ptr @storage_$list, ptr null }]\n"
			. "define internal void @storage_$list() {\n";
		foreach ($calls as $call) $text .= "  $call\n";
		return $text . "  ret void\n}\n";
	}
}
