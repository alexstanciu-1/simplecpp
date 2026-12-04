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
		return $type instanceof enum_type_definition && $type->backing() === type_int64::instance();
	}

	public static function collection(type_definition $type): ?string
	{
		if ($type instanceof vector_type_definition && $type->write_type() instanceof record_type_definition) return 'vector_inline_record';
		if ($type instanceof hash_type_definition && $type->key_type === type_string::instance()
			&& $type->write_type() instanceof record_type_definition) return 'hash_inline_record_string';
		return null;
	}

	public static function storage(type_definition $type): string
	{
		if (self::integer_enum($type)) return Llvm_String_Abi::type_id(type_int64::instance());
		if ($type instanceof record_type_definition) return 'inline_record';
		if (self::payload($type) !== null) return 'class_record';
		return self::collection($type) ?? Llvm_String_Abi::type_id($type);
	}

	public static function symbol(record_type_definition $type): string
	{
		return 'scpp_record_' . bin2hex($type->declaration->symbol_key());
	}

	public static function field(record_type_definition $type, string $field): string
	{
		return self::symbol($type) . '_field_' . bin2hex($field);
	}

	public static function static_slot(ast_global_declaration $property): string
	{
		return 'scpp_static_' . bin2hex($property->symbol_key());
	}

	/** Each interface method owns a linker-unique slot identity and its call trampoline. */
	public static function interface_method(ast_function_declaration $method): string
	{
		if ($method->return_type_def() !== type_int64::instance()) throw new \RuntimeException('LLVM interface dispatch requires an int result');
		$args = [];
		foreach ($method->parameters as $index => $parameter) {
			if ($parameter->type_def() !== type_int64::instance() || $parameter->mode !== passing_mode::value
				|| $parameter->default_value !== null || $parameter->type_reference instanceof ast_variadic_type_reference) {
				throw new \RuntimeException('LLVM interface dispatch requires required int value parameters');
			}
			$args[] = "i64 %arg$index";
		}
		$args[] = 'ptr %receiver';
		$parameters = implode(', ', $args);
		$name = Llvm_Unit::symbol($method);
		return "@{$name}_slot = constant i8 0\n"
			. "define i64 @$name($parameters) {\n  %impl = call ptr @scpp_llvm_record_method(ptr %receiver, ptr @{$name}_slot)\n"
			. "  %result = call i64 %impl($parameters)\n  ret i64 %result\n}\n";
	}

	public static function emit(ast_record_declaration $record, array &$defined, array &$declarations, Llvm_Embedded_Enums $enums): string
	{
		if ($record->kind === record_kind::interface_type && $record->base_reference === null && $record->interface_references === []) return '';
		if (!in_array($record->kind, [record_kind::structure, record_kind::class_type], true)
			|| $record->base_reference !== null) {
			throw new \RuntimeException('LLVM record lowering requires a class or struct without bases');
		}
		$name = self::symbol($record->definition);
		$defined[$name] = true;
		$globals = $accessors = '';
		$body = "  %value = call ptr @scpp_llvm_record_new(ptr %frame)\n";
		$declarations['scpp_llvm_record_new'] = "declare ptr @scpp_llvm_record_new(ptr)\n";
		$slots = [];
		foreach ($record->definition->interface_requirements() as $contract) {
			$implementation = $record->methods[$contract->short_name] ?? throw new \RuntimeException('LLVM interface method needs a direct implementation');
			$slot = Llvm_Unit::symbol($contract) . '_slot';
			$declarations[$slot] = "@$slot = external constant i8\n";
			$target = Llvm_Unit::symbol($implementation);
			$slots[] = "{ ptr, ptr } { ptr @$slot, ptr @$target }";
		}
		if ($slots !== []) {
			$count = count($slots);
			$globals .= "@{$name}_methods = private constant [$count x { ptr, ptr }] [" . implode(', ', $slots) . "]\n";
			$declarations['scpp_llvm_record_bind'] = "declare void @scpp_llvm_record_bind(ptr, ptr, i64)\n";
			$body .= "  call void @scpp_llvm_record_bind(ptr %value, ptr @{$name}_methods, i64 $count)\n";
		}
		foreach (array_values($record->fields) as $index => $field) {
			$init = $field->initializer;
			$collection = $field->type_def() instanceof vector_type_definition || $field->type_def() instanceof hash_type_definition;
			if ($field->type_def() === type_int64::instance() || self::integer_enum($field->type_def())) {
				$kind = 'int';
				$value = $init === null ? 0 : (self::integer_enum($field->type_def()) ? $enums->value($init) : $init->constant());
				if (!is_int($value)) throw new \RuntimeException('LLVM record field needs an integer constant default');
				$args = "i64 $value";
				$types = 'i64';
			} elseif ($field->type_def() === type_string::instance()) {
				$kind = 'string';
				$value = $init === null ? '' : constant_dispatch::string_label_bytes($init);
				if ($value === null) throw new \RuntimeException('LLVM record field needs a string literal default');
				$length = strlen($value);
				$hex = implode('', array_map(static fn(string $byte): string => '\\' . $byte, str_split(bin2hex($value), 2)));
				$globals .= "@{$name}_bytes_$index = private constant [$length x i8] c\"$hex\"\n";
				$args = "ptr @{$name}_bytes_$index, i64 $length";
				$types = 'ptr, i64';
			} elseif ($field->type_def() instanceof record_type_definition && $init === null) {
				$kind = 'inline_record';
				$constructor = self::symbol($field->type_def());
				$declarations[$constructor] = "declare ptr @$constructor(ptr)\n";
				$body .= "  %child$index = call ptr @$constructor(ptr %frame)\n";
				$args = "ptr %child$index";
				$types = 'ptr';
			} elseif ($collection && $init === null) {
				$kind = self::storage($field->type_def());
				$args = $types = '';
			} else throw new \RuntimeException('Unsupported LLVM record field type or initializer');
			$add = 'scpp_llvm_record_add_' . $kind;
			$get = 'scpp_llvm_record_' . ($collection ? 'collection' : $kind);
			$types = $types === '' ? '' : ', ' . $types;
			$args = $args === '' ? '' : ', ' . $args;
			$declarations[$add] = "declare void @$add(ptr$types)\n";
			$declarations[$get] = "declare ptr @$get(ptr, i64)\n";
			$body .= "  call void @$add(ptr %value$args)\n";
			$accessor = self::field($record->definition, $field->short_name);
			$defined[$accessor] = true;
			$accessors .= "define ptr @$accessor(ptr %value) {\n  %slot = call ptr @$get(ptr %value, i64 $index)\n  ret ptr %slot\n}\n";
		}
		foreach ($record->static_properties as $property) {
			if ($property->type_def() !== type_int64::instance() || !is_int($property->initializer?->constant())) {
				throw new \RuntimeException('LLVM static properties require an int literal initializer');
			}
			$slot = self::static_slot($property);
			$defined[$slot] = true;
			$globals .= "@$slot = global i64 " . $property->initializer->constant() . "\n";
		}
		return $globals . "define ptr @$name(ptr %frame) {\n" . $body . "  ret ptr %value\n}\n" . $accessors;
	}
}

/** Per-module inventory of nominal case values actually written into IR. */
final class Llvm_Embedded_Enums
{
	public array $cases = [];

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
