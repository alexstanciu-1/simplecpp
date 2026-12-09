<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Fields reached across every selection of this record in a catalog. */
final class selector_model
{
	public private(set) record_type_definition $type;
	/** @var array<string,prepared_selector_node> */
	public array $fields /** array<string,prepared_selector_node> */ = [];

	public function __construct(record_type_definition $type)
	{
		$this->type = $type;
	}
}

/** One interned selection plan with child plan indices (-1 for scalar leaves). */
final class selector_plan_entry
{
	public private(set) string $model_name;
	/** @var array<string,int> */
	public private(set) array $members /** array<string,int> */;

	/** @param array<string,int> $members */
	public function __construct(string $model_name, array $members /** array<string,int> */)
	{
		$this->model_name = $model_name;
		$this->members = $members;
	}
}

require_once __DIR__ . '/selector_decoder.php';
require_once __DIR__ . '/selector_reflection.php';

/** Emit one concrete traversal per reached record and one immutable plan per distinct selected subtree. */
final class Selector_Writer
{
	/** Exact local lookup key for an ordered selector subtree. @param array<string,int> $members */
	private static function subtree_key(string $type, array $members /** array<string,int> */): string
	{
		return serialize([$type, $members]);
	}

	/** Intern canonical subtrees, combine the demanded fields per type and publish a header.
	 * @param array<string,list<prepared_selector_node>> $selections
	 * @param array<string,string> $published_headers Private artifact key to published include path.
	 */
	public static function emit(array $selections /** array<string,list<prepared_selector_node>> */, string $catalog = 'projection', string $namespace = 'App', array $published_headers /** array<string,string> */ = []): string
	{
		$models = $shapes = $roots = $body = $entries = $slots = $writers = $relations = $options = $cases = [];
		$prefix = $namespace === '' ? '::' : '::' . $namespace . '::';
		$root = reset($selections)[0]->type;
		foreach ($selections as $alias => $nodes) {
			$plans = [];
			if ($nodes[0]->type !== $root) throw new \RuntimeException('Selector catalog requires a common root');
			if (!preg_match('/^[A-Za-z_][A-Za-z_0-9]*$/D', $alias)) throw new \RuntimeException('Selector name must be an identifier: ' . $alias);
			for ($i = count($nodes) - 1; $i >= 0; --$i) {
				$node = $nodes[$i];
				if (!$node->type instanceof record_type_definition) continue;
				$type = $node->type;
				$model = $models[$type->name] ??= new selector_model($type);
				$members = [];
				foreach ($node->children as $name => $id) {
					$model->fields[$name] = $nodes[$id];
					$members[$name] = $plans[$id] ?? -1;
				}
				$key = self::subtree_key($type->name, $members);
				$plans[$i] = $shapes[$key] ??= count($shapes);
				$entries[$plans[$i]] = new selector_plan_entry($type->name, $members);
			}
			$roots[$alias] = $plans[0];
		}
		$layout_includes = [];
		foreach ($models as $model => $data) {
			$record = $data->type->declaration;
			$layout = $published_headers['units/' . Cpp_Headers::layout_header($record)]
				?? $published_headers['units/' . Cpp_Headers::record_header($record)] ?? null;
			if ($layout !== null) $layout_includes[] = '#include "' . $layout . '"';
			$slots[$model] = array_flip(array_keys(selector_fields_in_order($data->type)));
			$writers[$model] = 'write_' . count($body);
			$args = 'const ' . $prefix . $data->type->cpp_type() . '& value, const plan& p, visitor& out, location at';
			$body[] = 'inline void ' . $writers[$model] . "($args);";
			$relations[$model] = [];
			foreach ($data->fields as $name => $field) {
				if ($field->type instanceof record_type_definition) $relations[$model][$name] = count($relations[$model]);
			}
		}
		$initializers = [];
		$reflection = '';
		foreach ($entries as $id => $entry) {
			$model = $entry->model_name;
			$words = array_fill(0, intdiv(($slots[$model] ? max($slots[$model]) : 0), 32) + 1, 0);
			$children = array_fill(0, count($relations[$model]), 'nullptr');
			foreach ($entry->members as $name => $target) {
				$slot = $slots[$model][$name];
				$words[intdiv($slot, 32)] |= 1 << ($slot % 32);
				if ($target >= 0) $children[$relations[$model][$name]] = "&p_$target";
			}
			$initializers[] = "inline constexpr std::uint32_t bits_{$id}[]{" . implode(',', $words) . '};';
			if ($children) $initializers[] = "inline constexpr const plan* edges_{$id}[]{" . implode(',', $children) . '};';
			$edges = $children ? "edges_$id" : 'nullptr';
			$initializers[] = "inline constexpr plan p_$id{bits_$id,$edges};";
		}
		foreach ($models as $model => $data) {
			$cpp = $prefix . $data->type->cpp_type();
			$label = Cpp_String_Literals::bytes($model);
			$is_data = $data->type->declaration->is_data;
			if ($is_data) $reflection .= Model_Reflection::emit($data->type, $prefix);
			else foreach ($data->fields as $name => $entry) {
				$symbol = 'property_' . Cpp_Identifier::source($name);
				$args = Model_Reflection::property_arguments($model,$name,$entry->field,$slots[$model][$name]);
				$body[] = "inline constexpr property {$writers[$model]}_$symbol{{$args}};";
			}
			$body[] = "inline void {$writers[$model]}(const $cpp& value, const plan& p, visitor& out, location at) {";
			$body[] = "    out.begin_object(at,$label,&value);";
			foreach ($slots[$model] as $name => $slot) {
				if (!isset($data->fields[$name])) continue;
				$descriptor = ($is_data ? "reflection<$cpp>::" : $writers[$model] . '_') . 'property_' . Cpp_Identifier::source($name);
				$body[] = self::field($name, $slot, $data->fields[$name], $writers, $relations[$model][$name] ?? null, $descriptor);
			}
			$body[] = '    out.end_object();';
			$body[] = '}';
		}
		$cpp = $prefix . $root->cpp_type();
		$writer = $writers[$root->name];
		foreach ($roots as $alias => $id) $options[] = "use_$alias = $id";
		$options = implode(', ', $options);
		foreach (array_unique($roots) as $id) $cases[] = "case $id: return p_$id;";
		$cases = implode(' ', $cases);
		$definitions = implode("\n", array_merge($initializers, $body));
		$readers = Selector_Decoder::emit($entries,$models,$roots);
		$includes = implode("\n", $layout_includes);
		$id = hash('sha256', $includes . $definitions . $readers . $options . $catalog);
		$catalog_namespace = $namespace === '' ? 'selectors' : $namespace . '::selectors';
		$support = Model_Reflection::support() . file_get_contents(__DIR__ . '/selector_rows.hpp');
		$nominal = $root->record_result()->cpp_type();
		$forward = $namespace === '' ? "struct $nominal;" : "namespace $namespace { struct $nominal; }";
		$full_result = $prefix . $nominal;
		return <<<CPP
#ifndef SCPP_SELECTOR_CATALOG_$id
#define SCPP_SELECTOR_CATALOG_$id
$includes
$support
$reflection
$forward
namespace App::selected::s_$id {
namespace internal {
struct plan {
    const std::uint32_t* words;
    const plan* const* children;
    bool has(unsigned slot) const { return words[slot/32] & (std::uint32_t{1} << (slot%32)); }
};
$definitions
inline const plan& lookup(int id) { switch(id) { $cases default: throw std::invalid_argument("invalid selector"); } }
}
enum class selection { $options };
inline void visit(const $cpp& value, selection s, visitor& out) {
    internal::$writer(value,internal::lookup(static_cast<int>(s)),out,{});
}
inline auto encode_selected(const $cpp& value, selection s) {
    struct input { const $cpp& value; const internal::plan& plan; } in{value,internal::lookup(static_cast<int>(s))};
    return ::scpp::json::encode_fields(&in, [](const void* ptr, ::scpp::Encoder& json) {
        const auto& x = *static_cast<const input*>(ptr);
        detail::JsonConsumer consumer(json);
        internal::$writer(x.value,x.plan,consumer,{});
    });
}
// Nominal overloads forward to the model's published full typed codec.
template<class Record = $cpp> requires std::is_same_v<Record,$cpp>
inline auto encode(const Record& value) -> decltype(Record::scpp_escape_json_encode(value)) {
    return Record::scpp_escape_json_encode(value);
}
template<class Result = $full_result> requires std::is_same_v<Result,$full_result>
inline auto decode(const ::scpp::string& text) -> decltype(Result::from_text(text)) {
    return Result::from_text(text);
}
template<selection S> inline auto encode(const $cpp& value) { return encode_selected(value,S); }
template<selection S> inline auto encode_selected(const $cpp& value) { return encode_selected(value,S); }
#if __has_include(<scpp/json/decode_record.hpp>)
namespace internal {
$readers
}
template<selection S> inline auto decode_selected(const ::scpp::string& text) {
    using decoder = internal::projection<S>;
    using value_type = typename decoder::type;
    using result_type = std::expected<value_type,::scpp::exception>;
    value_type result;
    auto error = ::scpp::json::read_projected_record(text,&result,[](void* slot,::scpp::json::projection_decoder& d) {
        *static_cast<value_type*>(slot) = decoder::read(d);
    });
    if (error.has_error()) return result_type(std::unexpected(std::move(error)));
    return result_type(std::move(result));
}
#endif
#if __has_include(<scpp/json/decode_record.hpp>)
template<selection S> inline auto decode(const ::scpp::string& text) { return decode_selected<S>(text); }
#endif
inline void bind_rows(const $cpp& value, selection s, ::scpp::int64 root_id, row_batch& batch, identity_reader identity = {}) {
    const auto& plan = internal::lookup(static_cast<int>(s));
    auto rows=batch.rows.size(), cells=batch.cells.size(), sequences=batch.sequences.size();
    try { detail::RowConsumer consumer(batch,root_id,identity); internal::$writer(value,plan,consumer,{}); }
    catch (...) { batch.rows.resize(rows); batch.cells.resize(cells); batch.sequences.resize(sequences); throw; }
}
}
namespace $catalog_namespace { namespace catalog_$catalog = ::App::selected::s_$id; }
#endif

CPP;
	}

	/** Lower one prepared field and its optional occurrence-specific relationship edge.
	 * @param array<string,string> $writers
	 */
	private static function field(string $name, int $slot, prepared_selector_node $field, array $writers /** array<string,string> */, ?int $edge, string $descriptor): string
	{
		$body = [];
		$read = 'value.' . Cpp_Identifier::source($name);
		$storage = $field->storage_type;
		$list = $storage instanceof native_sequence_type;
		$index = $list ? 'i' : '-1';
		$body[] = "    if (p.has($slot)) {";
		if ($list) {
			$count = $storage->lower_cpp_cardinality(collection_cardinality::count, $read);
			$item = $storage->lower_cpp_element_read($read, 'i');
			$body[] = "        const auto size = $count; out.begin_sequence({&$descriptor,-1},size);";
			$body[] = '        for (::scpp::int64 i=0; i<size; ++i) {';
			$read = "detail::read_slot($read,i,[&]() -> decltype(auto) { return $item; })";
		}
		$body[] = "        const auto& v = $read;";
		if ($field->type instanceof record_type_definition) {
			$child = $writers[$field->type->name];
			$value = $field->shared_handle ? '*v.operator->()' : 'v';
			$action = "$child($value,*p.children[$edge],out,{&$descriptor,$index});";
			if ($field->shared_handle && !$field->shared_handle->required) $action = "if (v) $action else out.absent({&$descriptor,$index});";
		} else {
			$type = $field->type;
			$optional = $type instanceof carrier_type_definition;
			$value = $optional ? $type->lower_cpp_borrow('v') : 'v';
			$shape = ($optional ? $type->payload_type : $type)->structural_encoding();
			$value = match ($shape) {
				encoding_shape::signed_integer => "static_cast<::scpp::int64>($value)",
				encoding_shape::unsigned_integer => "static_cast<std::uint64_t>($value)",
				default => $value,
			};
			$action = $shape === encoding_shape::null_value ? "out.absent({&$descriptor,$index});" : "out.scalar({&$descriptor,$index},$value);";
			if ($optional) $action = 'if (' . $type->lower_cpp_presence('v') . ") $action else out.absent({&$descriptor,$index});";
		}
		$body[] = "        $action";
		if ($list) $body[] = '        } out.end_sequence();';
		$body[] = '    }';
		return implode("\n", $body);
	}

}
