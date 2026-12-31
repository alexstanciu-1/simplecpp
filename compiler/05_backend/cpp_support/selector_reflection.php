<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Publish one shared native descriptor per public property of an opted-in model. */
final class Model_Reflection
{
	public static function support(): string
	{
		return file_get_contents(__DIR__ . '/selector_reflection.hpp');
	}

	/** Describe the prepared field and its collection element, if present. */
	public static function property_arguments(string $model, string $name, ast_instance_field $member, int $slot): string
	{
		$storage = $member->type_def();
		$element = $storage instanceof native_sequence_reader_type ? $storage->collection_element() : null;
		$value = $element ?? $storage;
		$owner = Resolved_Value::owner_mode($value);
		$weak = $owner === value_storage_mode::weak;
		$nullable = ($owner === value_storage_mode::shared && Resolved_Value::allows_absence($value))
			|| value_projection::resolve($value) === value_projection::nullable;
		return implode(',', [Cpp_String_Literals::bytes($model), Cpp_String_Literals::bytes($name),
			Cpp_String_Literals::bytes($storage->name), Cpp_String_Literals::bytes($element?->name ?? ''),
			$weak ? 'true' : 'false', $nullable ? 'true' : 'false', $slot]);
	}

	private static function forward(string $native): string
	{
		$at = strrpos($native, '::');
		$scope = trim(substr($native, 0, $at), ':');
		$decl = 'struct ' . substr($native, $at + 2) . ';';
		return $scope === '' ? $decl : "namespace $scope { $decl }";
	}

	/** Publish immutable descriptors in declaration order across translation units. */
	public static function emit(record_type_definition $type, string $prefix): string
	{
		$cpp = $prefix . $type->cpp_type();
		$members = $references = [];
		$definitions = '';
		foreach (selector_fields_in_order($type) as $name => $field) {
			if ($field->is_private || $field->is_protected) continue;
			$symbol = 'property_' . Cpp_Identifier::source($name);
			$args = self::property_arguments($type->name,$name,$field,count($references));
			$references[] = '&' . $symbol;
			$set = self::attributes($field,$prefix,$symbol,$members,$definitions);
			$members[] = "    static constexpr property $symbol{{$args},$set};";
		}
		$set = self::attributes($type->declaration,$prefix,'model',$members,$definitions);
		$members[] = "    static constexpr attribute_set attributes$set;";
		$members[] = '    static constexpr std::array<const property*, ' . count($references)
			. '> properties{' . implode(',', $references) . '};';
		$guard = 'SCPP_MODEL_REFLECTION_' . hash('sha256', $cpp);
		return $definitions . "#ifndef $guard\n#define $guard\n" . self::forward($cpp)
			. "\nnamespace App::selected { template<> struct reflection<$cpp> {\n" . implode("\n",$members) . "\n}; }\n#endif\n";
	}

	/** Emit typed immutable views of the registration fields; lookup is paid only by the caller that binds an attribute.
	 * @param string[] $members
	 */
	private static function attributes(ast_node $owner, string $prefix, string $symbol, array &$members /** list<string> */, string &$definitions): string
	{
		$bindings = $owner->root()->reflection_attributes[spl_object_id($owner)]->bindings ?? [];
		$entries = [];
		foreach ($bindings as $i => $binding) {
			$native_model = $prefix . $binding->declaration->definition->cpp_type();
			$forward = self::forward($native_model);
			$type = "attribute<$native_model>";
			$guard = 'SCPP_ATTRIBUTE_' . hash('sha256', $type);
			$fields = $initializers = [];
			foreach ($binding->values as $key => $value) {
				$native = match ($value->kind) {
					value_kind::string => 'std::string_view',
					value_kind::boolean => 'bool',
					value_kind::integer => 'std::int64_t',
				};
				$fields[] = "$native " . Cpp_Identifier::source($key) . ';';
				$initializers[] = match ($value->kind) {
					value_kind::string => 'std::string_view{' . Cpp_String_Literals::bytes($value->text) . ',' . strlen($value->text) . '}',
					value_kind::boolean => $value->boolean ? 'true' : 'false',
					value_kind::integer => $value->integer === PHP_INT_MIN ? 'INT64_MIN' : (string)$value->integer,
				};
			}
			$definitions .= "#ifndef $guard\n#define $guard\n$forward\nnamespace App::selected { template<> struct $type { "
				. implode(' ', $fields) . " }; }\n#endif\n";
			$value_name = "value_{$symbol}_$i";
			$members[] = "    static constexpr $type $value_name{" . implode(',', $initializers) . '};';
			$entries[] = "{&attribute_id<$type>, &$value_name}";
		}
		if ($entries === []) return '{}';
		$members[] = "    static constexpr attribute_entry bindings_{$symbol}[]{" . implode(',', $entries) . '};';
		return "{bindings_$symbol," . count($entries) . '}';
	}

}
