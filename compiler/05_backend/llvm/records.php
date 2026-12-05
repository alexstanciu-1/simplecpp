<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Only the declaring module knows field positions and default values. */
final class Llvm_Records
{
	public static function payload(type_definition $type): ?record_type_definition
	{
		if ($type instanceof record_type_definition) return $type;
		return $type instanceof shared_record_type_definition ? $type->payload : null;
	}

	public static function integer_enum(type_definition $type): bool
	{
		return $type instanceof enum_type_definition && $type->backing() !== type_string::instance();
	}

	public static function string_enum(type_definition $type): bool
	{
		return $type instanceof enum_type_definition && $type->backing() === type_string::instance();
	}

	/** Select shared native storage for a supported application collection. */
	public static function collection(type_definition $type): ?string
	{
		if ($type instanceof vector_type_definition && $type->write_type() instanceof owned_callable_type) return 'vector_callable';
		if ($type instanceof vector_type_definition && $type->write_type() instanceof shared_record_type_definition) return 'vector_class_record';
		if ($type instanceof vector_type_definition && $type->write_type() instanceof record_type_definition) return 'vector_inline_record';
		if ($type instanceof hash_type_definition && $type->key_type instanceof shared_record_type_definition) {
			$item = $type->write_type();
			if ($item instanceof owned_callable_type) return 'hash_callable_shared_key';
			if ($item instanceof weak_record_type_definition) return 'hash_weak_record_shared_key';
			if ($item instanceof record_type_definition) return 'hash_inline_record_shared_key';
			if ($item instanceof shared_record_type_definition) return 'hash_class_record_shared_key';
			if (in_array($item->name, ['bool_t', 'int32', 'uint32', 'int64', 'string'], true)) return 'hash_' . $item->name . '_shared_key';
			if ($item instanceof vector_type_definition && in_array($item->write_type()->name, ['int64', 'bool_t', 'float64', 'string'], true)) {
				return 'hash_vector_' . $item->write_type()->name . '_shared_key';
			}
		}
		if ($type instanceof hash_type_definition && in_array($type->key_type->name, ['string', 'int64', 'uint32'], true)) {
			$item = $type->write_type();
			if ($item instanceof owned_callable_type) return 'hash_callable_' . $type->key_type->name;
			if ($item instanceof weak_record_type_definition || self::payload($item) !== null) return 'hash_' . self::storage($item) . '_' . $type->key_type->name;
		}
		if ($type instanceof application_collection_type && ($type instanceof vector_type_definition || $type instanceof hash_type_definition)
			&& (($child = $type->write_type()) instanceof vector_type_definition || $child instanceof hash_type_definition)) {
			$element = self::collection($child);
			if ($element === null) {
				if (Llvm_String_Abi::precompiled_collection($type)
					|| !Llvm_String_Abi::precompiled_collection($child)) return null;
				$element = Llvm_String_Abi::type_id($child);
			}
			$shape = $type instanceof vector_type_definition ? 'vector_' . $element : 'hash_' . $element . '_' . $type->key_type->name;
			if (in_array($shape, ['hash_vector_class_record_string', 'vector_vector_inline_record', 'vector_vector_vector_inline_record',
				'vector_hash_inline_record_string', 'vector_hash_vector_inline_record_int64', 'hash_vector_inline_record_int64',
				'hash_hash_inline_record_string_int64', 'hash_vector_hash_inline_record_string_string',
				'hash_hash_hash_inline_record_string_int64_string', 'vector_vector_callable', 'vector_hash_callable_string',
				'vector_hash_callable_int64', 'vector_hash_callable_uint32', 'vector_hash_callable_shared_key'], true)) return $shape;
			$child_storage = self::native_storage($element);
			if ($type instanceof vector_type_definition) return 'nested_slots__of__' . $child_storage;
			$key = $type->key_type instanceof shared_record_type_definition ? 'shared_key' : $type->key_type->name;
			if (in_array($key, ['string', 'int64', 'uint32', 'shared_key'], true)) return 'nested_hash_' . $key . '__of__' . $child_storage;
		}
		return null;
	}

	/** Nested containers share a private representation for each key strategy. */
	public static function native_storage(string $storage): string
	{
		return str_starts_with($storage, 'nested_') ? explode('__of__', $storage, 2)[0] : $storage;
	}

	public static function callable(type_definition $type): bool
	{
		return $type instanceof callback_type_definition || $type instanceof lambda_type_definition || $type instanceof owned_callable_type || $type instanceof callback_view_type;
	}

	/** Nominal enum values keep their source identity in symbols and use backing storage privately. */
	public static function representation(type_definition $type): type_definition
	{
		if ($type instanceof class_union_type_definition || $type instanceof intersection_type_definition) return $type->base;
		if ($type instanceof nullable_enum_type_definition) return Type_Resolution::nullable_value(self::representation($type->payload_type));
		if (self::integer_enum($type)) return type_int64::instance();
		return self::string_enum($type) ? type_string::instance() : $type;
	}

	/** Resolve the private bridge suffix for a prepared value. */
	public static function storage(type_definition $type): string
	{
		if ($type instanceof generator_type_definition) return 'generator';
		if ($type instanceof record_result_type_definition) return 'record_result';
		$type = self::representation($type);
		if (self::callable($type)) return 'callable';
		if ($type instanceof weak_record_type_definition) return 'weak_record';
		if ($type instanceof record_type_definition) return 'inline_record';
		if (self::payload($type) !== null) return 'class_record';
		return self::collection($type) ?? Llvm_String_Abi::type_id($type);
	}

	/** These fields share the value representation and copy operation of an equivalent local. */
	public static function runtime_value_field(type_definition $type): bool
	{
		return $type instanceof text_builder_type || Llvm_String_Abi::regex_capture($type)
			|| ($type instanceof carrier_type_definition && $type->supports_coalescing()) || $type instanceof boxed_type_definition
			|| (Llvm_String_Abi::provider($type) !== null && ($type instanceof runtime_handle_type || $type instanceof runtime_field_type));
	}

	public static function symbol(record_type_definition $type): string
	{
		if ($type->name === Stringable_Contract::NAME) return 'scpp_llvm_stringable';
		return 'scpp_record_' . bin2hex($type->declaration->symbol_key());
	}

	public static function field(record_type_definition $type, string $field): string
	{
		while (!isset($type->declaration->fields[$field]) && $type->base() !== null) $type = $type->base();
		return self::symbol($type) . '_field_' . bin2hex($field);
	}

	public static function static_slot(ast_global_declaration $property): string
	{
		return 'scpp_static_' . bin2hex($property->symbol_key());
	}

	/** Each interface method owns a linker-unique slot identity and its call trampoline. */
	public static function dispatch_method(ast_function_declaration $method, string $dispatch): string
	{
		$result = $method->return_type_def();
		$return = $result instanceof type_void ? 'void' : ($result === type_int64::instance() ? 'i64' : 'ptr');
		$args = $return === 'ptr' ? ['ptr %caller'] : [];
		foreach ($method->parameters as $index => $parameter) {
			$args[] = (Llvm_Unit::register_int($parameter) ? 'i64' : 'ptr') . " %arg$index";
		}
		$args[] = 'ptr %receiver';
		$parameters = implode(', ', $args);
		$name = Llvm_Unit::symbol($method);
		$invoke = $return === 'void' ? "call void %impl($parameters)\n  ret void" : "%result = call $return %impl($parameters)\n  ret $return %result";
		return "@{$name}_slot = constant i8 0\n"
			. "define $return @$dispatch($parameters) {\n  %impl = call ptr @scpp_llvm_record_method(ptr %receiver, ptr @{$name}_slot)\n  $invoke\n}\n";
	}

	/** Emit nominal identity, allocation and field accessors for the defining unit.
	 * @param array<string,bool> $defined Symbols provided by this module.
	 * @param array<string,string> $declarations External declarations keyed by symbol.
	 */
	public static function emit(ast_record_declaration $record, array &$defined, array &$declarations, Llvm_Module_Inputs $inputs, Llvm_String_Body $emitter): string
	{
		$tag = self::symbol($record->definition) . '_type';
		$defined[$tag] = true;
		$identity = "@$tag = constant i8 0\n";
		if ($record->kind === record_kind::interface_type) return $identity;
		$base = $record->definition->base();
		if (!in_array($record->kind, [record_kind::structure, record_kind::class_type], true)) {
			throw new \RuntimeException('Unsupported LLVM record ancestry');
		}
		$name = self::symbol($record->definition);
		$defined[$name] = true;
		$globals = $accessors = '';
		$body = '';
		$allocator = $record->definition->exception_descendant() ? 'scpp_llvm_exception_record_new' : 'scpp_llvm_record_new';
		$declarations[$allocator] = "declare ptr @$allocator(ptr)\n";
		// A derived accessor obtains its prefix size from the base provider. A base layout edit
		// can move a derived field without baking the previous offset into the derived object.
		$count_symbol = $name . '_field_count';
		$defined[$count_symbol] = true;
		$packed = Llvm_Quantity_Plan::packed($record);
		$own_count = $packed ? 1 : count($record->fields);
		if ($base === null) {
			$accessors .= "define i64 @$count_symbol() {\n  ret i64 $own_count\n}\n";
		} else {
			$parent = self::symbol($base);
			$prefix = $parent . '_field_count';
			$declarations[$prefix] = "declare i64 @$prefix()\n";
			$accessors .= "define i64 @$count_symbol() {\n  %base = call i64 @$prefix()\n  %total = add i64 %base, $own_count\n  ret i64 %total\n}\n";
		}
		$methods = [];
		$contracts = $record->definition->interface_requirements();
		for ($owner = $record->definition; $owner !== null; $owner = $owner->base()) {
			foreach ($owner->effective_methods() as $method) {
				$methods[$method->short_name] ??= $method;
				if ($method->has_virtual_dispatch()) $contracts[] = $method;
			}
		}
		$slots = [];
		foreach ($contracts as $contract) {
			$implementation = $methods[$contract->short_name] ?? null;
			if ($implementation === null || $implementation->is_abstract) continue;
			$slot = Llvm_Unit::symbol($contract) . '_slot';
			$declarations[$slot] = "@$slot = external constant i8\n";
			$target = Llvm_Unit::symbol($implementation);
			$params = [];
			$result = $implementation->return_type_def();
			$return = $result instanceof type_void ? 'void' : ($result === type_int64::instance() ? 'i64' : 'ptr');
			if ($return === 'ptr') $params[] = 'ptr';
			foreach ($implementation->parameters as $parameter) $params[] = Llvm_Unit::register_int($parameter) ? 'i64' : 'ptr';
			$params[] = 'ptr';
			$declarations[$target] = "declare $return @$target(" . implode(', ', $params) . ")\n";
			$slots[$slot] = "{ ptr, ptr } { ptr @$slot, ptr @$target }";
		}
		if ($record->definition->polymorphic()) {
			$pending = [$record->definition];
			while ($pending !== []) {
				$type = array_pop($pending);
				$tag = self::symbol($type) . '_type';
				if (isset($slots[$tag])) continue;
				$declarations[$tag] = "@$tag = external constant i8\n";
				$slots[$tag] = "{ ptr, ptr } { ptr @$tag, ptr null }";
				array_push($pending, ...$type->interfaces());
				if ($type->base() !== null) $pending[] = $type->base();
			}
		}
		if ($slots !== []) {
			$count = count($slots);
			$globals .= "@{$name}_methods = private constant [$count x { ptr, ptr }] [" . implode(', ', $slots) . "]\n";
			$declarations['scpp_llvm_record_bind'] = "declare void @scpp_llvm_record_bind(ptr, ptr, i64)\n";
			$body .= "  call void @scpp_llvm_record_bind(ptr %value, ptr @{$name}_methods, i64 $count)\n";
		}
		$data = $record->definition->constructor() === null ? $record->data_constructor : null;
		$data_slots = [];
		foreach ($data?->parameters ?? [] as $slot => $field) $data_slots[spl_object_id($field)] = $slot;
		if ($packed) {
			$declarations['scpp_llvm_record_add_words'] = "declare ptr @scpp_llvm_record_add_words(ptr)\n";
			$declarations['scpp_llvm_record_words'] = "declare ptr @scpp_llvm_record_words(ptr)\n";
			$body .= "  %words = call ptr @scpp_llvm_record_add_words(ptr %value)\n";
		}
		$data_body = $body;
		foreach (array_values($record->fields) as $index => $field) {
			$start = strlen($body);
			$init = $field->initializer;
			$collection = $field->type_def() instanceof vector_type_definition || $field->type_def() instanceof hash_type_definition || $field->type_def() instanceof owned_callable_type || $field->type_def() instanceof type_exception;
			if ($field->type_def() === type_int64::instance() || self::integer_enum($field->type_def())) {
				$kind = 'int';
				$value = $init === null ? 0 : (self::integer_enum($field->type_def()) ? $inputs->value($init) : $field->type_def()->evaluate_constant($field->conversion, $init));
				if (!is_int($value)) throw new \RuntimeException('LLVM record field needs an integer constant default');
				$args = "i64 $value";
				$types = 'i64';
			} elseif (self::representation($field->type_def()) instanceof record_handle_definition && ($init === null || ($init instanceof ast_keyword_expression && $init->word === 'null'))) {
				$kind = $field->type_def() instanceof weak_record_type_definition ? 'weak_record' : 'class_record';
				$args = $types = '';
			} elseif ($field->type_def() === type_float64::instance()) {
				$kind = 'float';
				$value = $init === null ? 0.0 : $field->type_def()->evaluate_constant($field->conversion, $init);
				if (!is_float($value) && !is_int($value)) throw new \RuntimeException('Expected constant numeric field default');
				$types = 'double';
				$args = 'double 0x' . bin2hex(pack('E', $value));
			} elseif ($field->type_def() === type_bool::instance() || $field->type_def() === type_uint8::instance()) {
				$boolean = $field->type_def() === type_bool::instance();
				$kind = $boolean ? 'bool' : 'byte';
				$value = $init === null ? ($boolean ? false : 0) : $field->type_def()->evaluate_constant($field->conversion, $init);
				if (($boolean && !is_bool($value)) || (!$boolean && (!is_int($value) || $value < 0 || $value > 255))) {
					throw new \RuntimeException('Expected constant boolean or byte field default');
				}
				$types = 'i32';
				$args = 'i32 ' . (int)$value;
			} elseif (Llvm_String_Abi::small_scalar($field->type_def())) {
				$kind = self::storage($field->type_def());
				$value = $init === null ? 0 : $field->type_def()->evaluate_constant($field->conversion, $init);
				if (!is_int($value)) throw new \RuntimeException('Expected constant integer field default');
				$types = 'i64';
				$args = "i64 $value";
			} elseif ($field->type_def() === type_string::instance() || self::string_enum($field->type_def())) {
				$kind = 'string';
				$value = $init === null ? '' : (self::string_enum($field->type_def()) ? $inputs->bytes($init) : constant_dispatch::string_label_bytes($init));
				if ($value === null) throw new \RuntimeException('LLVM record field needs a string literal default');
				$length = strlen($value);
				$hex = implode('', array_map(static fn(string $byte): string => '\\' . $byte, str_split(bin2hex($value), 2)));
				$globals .= "@{$name}_bytes_$index = private constant [$length x i8] c\"$hex\"\n";
				$args = "ptr @{$name}_bytes_$index, i64 $length";
				$types = 'ptr, i64';
			} elseif ($field->type_def() instanceof record_type_definition && $init === null) {
				$kind = 'inline_record';
				$constructor = self::symbol($field->type_def()) . ($field->type_def()->constructor() === null ? '' : '_default');
				if ($field->type_def()->constructor() !== null && !$field->type_def()->constructor()->accepts_argument_count(0)) {
					$constructor = 'scpp_llvm_record_missing_default';
				}
				$declarations[$constructor] = "declare ptr @$constructor(ptr)\n";
				$body .= "  %child$index = call ptr @$constructor(ptr %frame)\n";
				$args = "ptr %child$index";
				$types = 'ptr';
			} elseif ($field->type_def() instanceof fixed_array_type && $init === null) {
				$kind = 'fixed';
				$args = 'i64 ' . $field->type_def()->bytes;
				$types = 'i64';
			} elseif (self::runtime_value_field($field->type_def())) {
				$kind = self::storage($field->type_def());
				$collection = true;
				$source = 'null';
				if ($init !== null) {
					[$instructions, $source] = $emitter->field_default($field);
					$body .= $instructions;
				}
				$args = "ptr $source";
				$types = 'ptr';
			} elseif ($collection && $init === null) {
				$kind = self::storage($field->type_def());
				$args = $types = '';
			} else throw new \RuntimeException('Unsupported LLVM record field type or initializer');
			$add = 'scpp_llvm_record_add_' . self::native_storage($kind);
			$get = 'scpp_llvm_record_' . ($collection ? 'collection' : $kind);
			$types = $types === '' ? '' : ', ' . $types;
			$args = $args === '' ? '' : ', ' . $args;
			$declarations[$add] = "declare void @$add(ptr$types)\n";
			$declarations[$get] = "declare ptr @$get(ptr, i64)\n";
			// A freshly constructed member already owns its cleanup. A data-constructor input is a value copy.
			$initialize = $kind === 'inline_record' ? 'scpp_llvm_record_adopt_inline_record' : $add;
			$declarations[$initialize] = "declare void @$initialize(ptr$types)\n";
			if ($packed) {
				$address = "getelementptr { i64, i64, i64 }, ptr %words, i32 0, i32 $index";
				$body .= "  %word$index = $address\n  store i64 $value, ptr %word$index\n";
			} else $body .= "  call void @$initialize(ptr %value$args)\n";
			$accessor = self::field($record->definition, $field->short_name);
			$defined[$accessor] = true;
			if ($data !== null) {
				$slot = $data_slots[spl_object_id($field)] ?? null;
				if ($slot === null) $data_body .= substr($body, $start);
				elseif ($kind === 'inline_record') {
					$declarations['scpp_llvm_record_move_data_member'] = "declare void @scpp_llvm_record_move_data_member(ptr, ptr)\n";
					$data_body .= "  call void @scpp_llvm_record_move_data_member(ptr %value, ptr %input$slot)\n";
				} elseif (self::runtime_value_field($field->type_def())) $data_body .= "  call void @$add(ptr %value, ptr %input$slot)\n";
				else {
					$input_type = $field->type_def();
					$transfer = $input_type instanceof vector_type_definition || $input_type instanceof hash_type_definition;
					$store = ($transfer ? 'scpp_llvm_assign_move_' : 'scpp_llvm_store_') . self::native_storage(self::storage($input_type));
					$declarations[$store] = "declare void @$store(ptr, ptr)\n";
					$data_body .= substr($body, $start) . "  %dest$slot = call ptr @$accessor(ptr %value)\n"
						. "  call void @$store(ptr %dest$slot, ptr %input$slot)\n";
				}
			}
			$offset = (string)$index;
			$accessors .= "define ptr @$accessor(ptr %value) {\n";
			if ($base !== null) {
				$accessors .= "  %base = call i64 @$prefix()\n  %offset = add i64 %base, $index\n";
				$offset = '%offset';
			}
			if ($packed) $accessors .= "  %words = call ptr @scpp_llvm_record_words(ptr %value)\n  %slot = $address\n  ret ptr %slot\n}\n";
			else $accessors .= "  %slot = call ptr @$get(ptr %value, i64 $offset)\n  ret ptr %slot\n}\n";
		}

		$initializer = $name . '_fields';
		$defined[$initializer] = true;
		$allocation = "  %value = call ptr @$allocator(ptr %frame)\n";
		$own = $body;
		if ($base !== null) {
			$declarations['scpp_llvm_record_reserve'] = "declare void @scpp_llvm_record_reserve(ptr, i64)\n";
			$allocation .= "  %count = call i64 @$count_symbol()\n  call void @scpp_llvm_record_reserve(ptr %value, i64 %count)\n";
		}
		$data_allocation = $allocation;
		if ($record->definition->constructor() === null) {
			$allocation .= "  call void @{$initializer}(ptr %frame, ptr %value)\n";
		}
		// In the absence of an authored base constructor its fields initialize as one prefix.
		if ($base !== null && $base->constructor() === null) {
			$parent_fields = self::symbol($base) . '_fields';
			$declarations[$parent_fields] = "declare void @$parent_fields(ptr, ptr)\n";
			$own = "  call void @$parent_fields(ptr %frame, ptr %value)\n" . $own;
		}
		$destructor = $record->methods['__destruct'] ?? null;
		if ($destructor !== null && ($record->definition->constructor()?->parent !== $record)) {
			$target = Llvm_Unit::symbol($destructor);
			$declarations['scpp_llvm_record_complete'] = "declare void @scpp_llvm_record_complete(ptr, ptr)\n";
			$complete = "  call void @scpp_llvm_record_complete(ptr %value, ptr @$target)\n";
			$own .= $complete;
			$data_body .= $complete;
		}
		if ($data !== null) {
			$params = '';
			foreach ($data->parameters as $slot => $_) $params .= ", ptr %input$slot";
			if ($base !== null) {
				$base_data = $base->declaration->data_constructor;
				$prefix_arguments = '';
				foreach ($base_data?->parameters ?? [] as $slot => $_) $prefix_arguments .= ", ptr %input$slot";
				$base_initializer = self::symbol($base) . ($base_data === null ? '_fields' : '_data_fields');
				$declarations[$base_initializer] = "declare void @$base_initializer(ptr, ptr" . str_repeat(', ptr', count($base_data?->parameters ?? [])) . ")\n";
				$data_body = "  call void @$base_initializer(ptr %frame, ptr %value$prefix_arguments)\n" . $data_body;
			}
			$defined[$name . '_data'] = $defined[$name . '_data_fields'] = true;
			$accessors .= "define void @{$name}_data_fields(ptr %frame, ptr %value$params) {\n{$data_body}  ret void\n}\n"
				. "define ptr @{$name}_data(ptr %frame$params) {\n{$data_allocation}  call void @{$name}_data_fields(ptr %frame, ptr %value$params)\n  ret ptr %value\n}\n";
		}
		return $identity . $globals . "define ptr @$name(ptr %frame) {\n" . $allocation . "  ret ptr %value\n}\n"
			. "define void @$initializer(ptr %frame, ptr %value) {\n" . $own . "  ret void\n}\n" . $accessors;
	}
}

/** Per-module inputs embedded in IR or required when linking that module. */
final class Llvm_Module_Inputs
{
	/** PROPERTIES */
	public readonly ?string $source_root;

	public bool $uses_source_path = false;

	/** @var array<string,int|string> Embedded integer values or hex-encoded string bytes by nominal case. */
	public array $cases = [];

	/** CONSTRUCTOR */
	public function __construct(?string $source_root = null)
	{
		$this->source_root = $source_root;
	}

	/** METHODS */
	/** Record the exact string case dependency and return its literal bytes. */
	public function bytes(ast_expression $expression): string
	{
		$case = $expression instanceof ast_name_expression ? $expression->declaration() : null;
		if (!$case instanceof ast_enum_case || !$case->initializer instanceof ast_string_expression) {
			throw new \RuntimeException('Expected an LLVM string-backed enum case');
		}
		$value = $case->initializer->bytes();
		$this->cases[$case->parent->symbol_key() . '::' . $case->short_name] = bin2hex($value);
		return $value;
	}

	/** Record the integer case dependency consumed by this module. */
	public function value(ast_expression $expression): int
	{
		$case = $expression instanceof ast_name_expression ? $expression->declaration() : null;
		if (!$case instanceof ast_enum_case || !$case->initializer instanceof ast_integer_expression) {
			throw new \RuntimeException('Expected an LLVM integer-backed enum case');
		}
		$value = $case->initializer->integer();
		$this->cases[$case->parent->symbol_key() . '::' . $case->short_name] = $value;
		return $value;
	}
}
