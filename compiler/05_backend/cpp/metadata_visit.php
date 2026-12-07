<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Publish an immutable module schema and the requested metadata traversal. */
final class Metadata_Visit
{
	/** Filter bound attributes during compilation and reuse the reflected payloads.
	 * @param string[] $definitions
	 */
	private static function matches(ast_node $owner, string $reflection, string $symbol, ?string $group, string $id, array &$definitions /** list<string> */): string
	{
		$source = $reflection . '::' . ($symbol === 'model' ? 'attributes' : $symbol . '.attributes');
		if ($group === null) return $source;
		$bindings = $owner->root()->reflection_attributes[spl_object_id($owner)]->bindings ?? [];
		$matches = [];
		foreach ($bindings as $i => $binding) {
			if ($group === $binding->group) $matches[] = "$source.entries[$i]";
		}
		if ($matches === []) return '{}';
		if (count($matches) === count($bindings)) return $source;
		$definitions[] = "inline constexpr attribute_entry {$id}[]{" . implode(',', $matches) . '};';
		return '{' . $id . ',' . count($matches) . '}';
	}

	/** Relationships point into the same module inventory, including backward and weak edges.
	 * @param array<string,int> $indices
	 */
	private static function target(type_definition $type, array $indices /** array<string,int> */): string
	{
		if ($type instanceof native_sequence_type) $type = $type->write_type();
		if ($type instanceof record_handle_definition) $type = $type->payload;
		return $type instanceof record_type_definition && isset($indices[$type->name]) ? '&schema::m_' . $indices[$type->name] : 'nullptr';
	}

	/** Emit one schema per module and one prefiltered view for the requested group.
	 * @param array<string,record_type_definition> $models
	 */
	public static function emit(array $models /** array<string,record_type_definition> */, string $prefix, string $module, ?string $group, ?record_type_definition $entry): string
	{
		foreach ([$module,$group] as $name) {
			if ($name !== null && !preg_match('/^[A-Za-z_][A-Za-z_0-9]*$/D', $name)) throw new \RuntimeException('Expected metadata module or group identifier');
		}
		$scope = trim($prefix . 'metadata::module_' . $module, ':');
		$view = $group === null ? 'all' : 'group_' . $group;
		$indices = array_flip(array_keys($models));
		$declarations = $schema = $definitions = $rows = [];
		foreach ($models as $name => $model) {
			$i = $indices[$name];
			$declarations[] = "static const model_descriptor m_$i;";
			$reflection = 'reflection<' . $prefix . $model->cpp_type() . '>';
			$properties = $matches = [];
			foreach (selector_fields_in_order($model) as $key => $field) {
				if ($field->is_private || $field->is_protected) continue;
				$slot = count($properties);
				$symbol = 'property_' . Cpp_Identifier::source($key);
				$properties[] = "{&$reflection::$symbol," . self::target($field->type_def(), $indices) . '}';
				$attrs = self::matches($field,$reflection,$symbol,$group,"attr_{$i}_$slot",$definitions);
				if ($attrs !== '{}') $matches[] = "{&props_{$i}[$slot],$attrs}";
			}
			$schema[] = self::table('schema_property', "props_$i", $properties);
			$schema[] = "inline constexpr model_descriptor schema::m_$i{" . Cpp_String_Literals::bytes($name) . ",$reflection::attributes,props_$i};";
			$native = $prefix . $model->cpp_type();
			$schema[] = "template<> struct model_info<$native> { static constexpr auto& descriptor = schema::m_$i; };";
			$attrs = self::matches($model->declaration,$reflection,'model',$group,"attr_$i",$definitions);
			if ($attrs === '{}' && $matches === []) continue;
			$definitions[] = self::table('::App::selected::detail::member_match', "members_$i", $matches);
			$rows[] = "{&schema::m_$i,$attrs,members_$i}";
		}
		$definitions[] = self::table('::App::selected::detail::model_match','models',$rows);
		$guard = 'SCPP_METADATA_' . hash('sha256', $scope);
		$view_guard = $guard . '_' . $view;
		$binding = '';
		if ($entry !== null) {
			$type = $prefix . $entry->cpp_type();
			$entry_guard = $guard . '_ENTRY_' . hash('sha256', $type);
			$binding = "#ifndef $entry_guard\n#define $entry_guard\nnamespace $scope { inline constexpr auto& entry_model = model_of<$type>; }\n#endif\n";
		}
		return file_get_contents(__DIR__ . '/metadata_visit.hpp')
			. "\n#ifndef $guard\n#define $guard\nnamespace $scope {\nusing namespace ::App::selected;\ntemplate<class T> struct model_info;\ntemplate<class T> inline constexpr auto& model_of = model_info<T>::descriptor;\nstruct schema {\n"
			. implode("\n",$declarations) . "\n};\n" . implode("\n",$schema) . "\n}\n#endif\n" . $binding
			. "#ifndef $view_guard\n#define $view_guard\nnamespace $scope::$view {\n" . implode("\n",$definitions)
			. "\ninline void visit(metadata_visitor& out) { ::App::selected::detail::visit_metadata(models,out); }\n}\n#endif\n";
	}

	/** Zero-sized tables use the same span conversion as populated tables. @param string[] $entries */
	private static function table(string $type, string $name, array $entries /** list<string> */): string
	{
		return 'inline constexpr std::array<' . $type . ',' . count($entries) . "> $name{{" . implode(',', $entries) . '}};';
	}
}
