<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Stable C entry point for one published native overload and supplied arity. */
final class Llvm_String_Abi
{
	/** Modules whose prepared publication enumerates every concrete native call. */
	public const array RESOURCE_PROVIDERS = [
		'runtime-filesystem' => 'filesystem', 'runtime-io' => 'io', 'runtime-process' => 'process', 'runtime-curl' => 'curl', 'runtime-mysqli' => 'mysqli',
		'runtime-ui' => 'ui', 'runtime-webview' => 'webview', 'runtime-fcgi' => 'fcgi',
	];

	/** Yield the concrete overloads in the selected runtime publication. */
	public static function bindings(): \Generator
	{
		foreach (['bool', 'int8', 'byte', 'int16', 'uint16', 'int32', 'uint32', 'int64', 'uint64', 'float',
			'string', 'string_parts_builder', 'text_builder'] as $name) {
			$formatter = type_registry::resolve($name)?->native_string_formatter();
			if ($formatter !== null) yield $formatter;
		}
		if (($exception = type_registry::exception()) !== null) {
			foreach (['get_message', 'get_line', 'get_file'] as $name) yield $exception->runtime_method($name);
		}
		foreach (array_keys(type_registry::INTEGER_OWNER_HEADERS) as $name) {
			$payload = type_registry::resolve($name);
			foreach (['shared', 'unique'] as $family) {
				$owner = integer_owner_type::resolve($family, $payload);
				foreach (['make', 'get', 'set'] as $op) yield $owner->operation($op);
				if ($family === 'unique') yield $owner->operation('move');
			}
		}
		foreach (array_keys(type_registry::POSITION_INDEX_KEYS) as $name) {
			$key = type_registry::resolve($name);
			if ($key === null) continue;
			$ids = Type_Resolution::collection('vector', $key, null);
			$index = new position_index_type($key);
			$integer = type_int64::instance();
			foreach ([[$ids, $integer], [$ids, $integer, $integer]] as $inputs) {
				yield new runtime_function('index_positions', $inputs, $index, 'scpp::index_positions', position_index_type::HEADER, const_reference_mask: 1);
			}
			yield $index->runtime_method('find');
		}
		foreach ([...self::indexed_collections(), ...self::concrete_collections()] as $collection) {
			if ($collection instanceof filled_collection_type) yield $collection->filled_function();
			if ($collection instanceof key_presence_type) yield $collection->presence_function();
			if ($collection instanceof key_lookup_type) yield $collection->lookup_function();
			foreach (['has', 'remove', 'clear', 'reserve', 'resize', 'compact', 'size', 'capacity', 'append', 'at', 'set'] as $name) {
				$binding = $collection->runtime_method($name);
				if ($binding instanceof runtime_function) yield $binding;
			}
		}
		foreach (['dt_now', 'dt_now_ms', 'dt_monotonic_ms', 'dt_monotonic_us', 'dt_monotonic_ns', 'dt_sleep_ms',
			'dt_format_iso_utc', 'dt_parse_iso_utc', 'dt_format', 'dt_format_now', 'dt_parse'] as $name) {
			$binding = runtime_functions::resolve('general:func:' . $name);
			if ($binding instanceof runtime_function) yield $binding;
		}
		foreach (['start', 'kind', 'begin_object', 'begin_array', 'next_property', 'next_element', 'property_name',
			'read_string', 'read_number', 'read_integer', 'read_boolean', 'read_null', 'finish_document', 'reject'] as $name) {
			$binding = runtime_functions::resolve('php:json_pull_reader:' . $name);
			if ($binding instanceof runtime_function) yield $binding;
		}
		foreach (['document_parse', 'document_root', 'node_kind', 'node_size', 'node_at', 'node_key', 'node_has',
			'node_member', 'node_string', 'node_number', 'node_int', 'node_boolean'] as $name) {
			$binding = runtime_functions::resolve('general:func:json_' . $name);
			if ($binding instanceof runtime_function) yield $binding;
		}
		foreach ([...Llvm_String_Publication::KEYS, 'php:func:microtime', 'php:func:time', 'php:func:date', 'php:func:strtotime',
			'php:mixed:has', 'php:mixed:remove', 'php:mixed:clear',
			'php:dynamic:has', 'php:dynamic:remove', 'php:dynamic:clear', 'func:balanced_range', 'php:func:json_decode', 'general:func:json_decode_mixed',
			'php:func:json_encode', 'general:func:json_pull_reader_create'] as $key) {
			$binding = runtime_functions::resolve($key);
			if ($binding instanceof runtime_function) yield $binding;
			elseif ($binding instanceof runtime_overloads) {
				foreach ($binding->by_arity as $variants) {
					foreach (is_array($variants) ? $variants : [$variants] as $variant) yield $variant;
				}
			}
		}
	}

	/** Pattern collections pair with replacement collections by traversal position, independently of subject type. */
	public static function regex_rewrites(): \Generator
	{
		foreach (['preg_replace', 'preg_filter'] as $name) {
			$rules = runtime_functions::resolve('php:func:' . $name);
			if (!$rules instanceof rewrite_rule_overloads) continue;
			$seen = [];
			foreach ($rules->by_arity as $subjects) {
				foreach ($subjects as $published) {
					if (isset($seen[spl_object_id($published)])) continue;
					$seen[spl_object_id($published)] = true;
					foreach ($rules->rule_types as $pattern) {
						if ($pattern === type_string::instance()) continue;
						foreach ([type_string::instance(), ...$rules->rule_types] as $replacement) {
							$params = $published->parameters;
							$params[0] = $pattern;
							$params[1] = $replacement;
							yield $published->with_inputs($params, $rules->rule_header);
						}
					}
				}
			}
		}
	}

	/** Optional provider specializations use one private native entry across supplied arities. */
	public static function regex_callbacks(): \Generator
	{
		foreach (['', '_array'] as $suffix) {
			$callback = runtime_functions::resolve('general:func:regex_replace_callback' . $suffix);
			if ($callback instanceof regex_callback_function) yield $callback;
			$callbacks = runtime_functions::resolve('php:func:preg_replace_callback' . $suffix);
			if ($callbacks instanceof regex_callback_overloads) yield from $callbacks->implementations();
		}
	}

	/** These values have private lifetime operations supplied by the optional JSON archive. */
	public static function json_type(type_definition $type): bool
	{
		if ($type instanceof carrier_type_definition) $type = $type->payload_type;
		return $type instanceof type_json_pull_reader || $type instanceof type_json_document
			|| $type instanceof type_json_node || $type instanceof type_json_parse_error;
	}

	/** Native lifetime and result transport for these types belongs to the provider archive. */
	public static function provider(type_definition $type): ?string
	{
		if (self::json_type($type)) return 'json';
		if ($type instanceof carrier_type_definition) $type = $type->payload_type;
		return self::RESOURCE_PROVIDERS[type_registry::required_module($type->name) ?? ''] ?? null;
	}

	/** Published PCRE2 capture records have immutable text and byte-offset fields. */
	public static function regex_capture(type_definition $type): bool
	{
		return $type instanceof type_regex_offset_capture || $type instanceof type_regex_nullable_offset_capture;
	}

	/** Application recipes for admitted scalar leaves and the precompiled nested shapes. */
	public static function concrete_collections(): \Generator
	{
		$keys = [type_int64::instance(), type_string::instance()];
		if (($unsigned = type_registry::resolve('uint32')) !== null) $keys[] = $unsigned;
		foreach (['bool', 'int8', 'byte', 'int16', 'uint16', 'int32', 'uint32', 'int64', 'uint64', 'float', 'string'] as $name) {
			if (($element = type_registry::resolve($name)) === null) continue;
			foreach ([null, ...$keys] as $key) {
				$type = Type_Resolution::collection($key === null ? 'vector' : 'hash', $element, $key);
				if ($type instanceof application_collection_type) yield $type;
			}
		}
		$text = type_string::instance();
		$row = Type_Resolution::collection('hash', type_int64::instance(), $text);
		$rows = Type_Resolution::collection('vector', $row, null);
		yield $rows;
		yield Type_Resolution::collection('hash', $rows, $text);
		$values = Type_Resolution::collection('vector', type_int64::instance(), null);
		yield Type_Resolution::collection('hash', $values, $text);
		$matrix = Type_Resolution::collection('vector', $values, null);
		yield $matrix;
		yield Type_Resolution::collection('vector', $matrix, null);
		$integer_rows = Type_Resolution::collection('hash', $row, type_int64::instance());
		yield $integer_rows;
		yield Type_Resolution::collection('hash', $integer_rows, $text);
		$integer_vectors = Type_Resolution::collection('hash', $values, type_int64::instance());
		yield $integer_vectors;
		yield Type_Resolution::collection('vector', $integer_vectors, null);
		$branches = Type_Resolution::collection('hash', $row, $text);
		yield $branches;
		$groups = Type_Resolution::collection('vector', $branches, null);
		yield $groups;
		yield Type_Resolution::collection('vector', $groups, null);
	}

	/** Keep the native ABI of collections already published by the runtime. */
	public static function precompiled_collection(type_definition $type): bool
	{
		static $names = null;
		if ($names === null) {
			$names = [];
			foreach ([...self::indexed_collections(), ...self::concrete_collections()] as $collection) $names[$collection->name] = true;
			// Optional providers can publish native nested collections, including PCRE2 match rows.
			foreach (self::bindings() as $binding) {
				foreach ([$binding->return_type_def(), ...$binding->parameters] as $used) {
					if (!$used instanceof application_collection_type && ($used instanceof vector_type_definition || $used instanceof hash_type_definition)) $names[$used->name] = true;
				}
			}
		}
		return isset($names[$type->name]);
	}

	/** Published collection identities supported by LLVM's concrete indexed operations. */
	public static function indexed_collections(): \Generator
	{
		$keys = [type_int64::instance(), type_string::instance(), type_registry::resolve('uint32')];
		$pending = [];
		foreach (['bool', 'int8', 'byte', 'int16', 'uint16', 'int32', 'uint32', 'int64', 'uint64', 'float', 'string'] as $name) {
			if (($type = type_registry::resolve($name)) !== null) $pending[] = $type;
		}
		$seen = [];
		while ($pending !== []) {
			$element = array_pop($pending);
			foreach ([null, ...$keys] as $key) {
				$collection = $key === null ? type_registry::specialize('vector', $element) : type_registry::specialize('hash', $element, $key);
				if ($collection === null || isset($seen[$collection->name])) continue;
				$seen[$collection->name] = true;
				yield $collection;
				$pending[] = $collection;
			}
		}
	}

	/** Check the precise native overload before publishing a module that references it. */
	public static function admits(string $symbol): bool
	{
		static $symbols = null;
		if ($symbols === null) {
			$symbols = [];
			foreach (self::bindings() as $binding) {
				for ($arity = $binding->required_parameters; $arity <= count($binding->parameters); ++$arity) {
					$symbols[self::symbol($binding, $arity)] = true;
				}
			}
		}
		if (isset($symbols[$symbol])) return true;
		if (!str_starts_with($symbol, 'scpp_llvm_preg_replace_') && !str_starts_with($symbol, 'scpp_llvm_preg_filter_')) return false;
		static $rewrites = null;
		if ($rewrites === null) {
			$rewrites = [];
			foreach (self::regex_rewrites() as $binding) {
				for ($arity = $binding->required_parameters; $arity <= count($binding->parameters); ++$arity) {
					$rewrites[self::symbol($binding, $arity)] = true;
				}
			}
		}
		return isset($rewrites[$symbol]);
	}

	public static function type_id(type_definition $type): string
	{
		if ($type instanceof class_union_type_definition || $type instanceof intersection_type_definition) return 'view_' . bin2hex($type->name);
		return preg_replace('/[^a-zA-Z0-9_]/', '_', $type->name);
	}

	/** @return binary_operator[] */
	public static function numeric_operators(): array
	{
		return [binary_operator::add, binary_operator::subtract, binary_operator::multiply, binary_operator::divide,
		binary_operator::remainder, binary_operator::power, binary_operator::shift_left, binary_operator::shift_right,
		binary_operator::bit_and, binary_operator::bit_or, binary_operator::bit_xor, binary_operator::compare,
		binary_operator::less, binary_operator::less_equal, binary_operator::greater, binary_operator::greater_equal,
		binary_operator::equal, binary_operator::not_equal, binary_operator::identical, binary_operator::not_identical];
	}

	/** Published small integers and booleans use their exact runtime object representation. */
	public static function small_scalar(type_definition $type): bool
	{
		return $type === type_bool::instance() || (in_array($type->name, ['uint8', 'int8', 'int16', 'uint16', 'int32', 'uint32', 'uint64'], true)
			&& type_registry::resolve($type->name) === $type);
	}

	/** Primitive register ABI for the published numeric operators. */
	public static function numeric_ir(type_definition $type): ?string
	{
		return match ($type) {
			type_int64::instance() => 'i64',
			type_float64::instance() => 'double',
			default => null,
		};
	}

	public static function peer(type_definition $left, type_definition $right, binary_operator $operator): string
	{
		return 'scpp_llvm_peer_' . self::type_id($left) . '_' . self::type_id($right) . '_' . $operator->name;
	}

	public static function conversion(type_definition $source, type_definition $destination, int $code /** uint16 */): string
	{
		return 'scpp_llvm_convert_' . self::type_id($source) . '_' . self::type_id($destination) . '_' . $code;
	}

	/** Include the supplied arity so native default arguments are applied inside the provider. */
	public static function symbol(runtime_function $binding, int $arity /** uint32 */): string
	{
		$types = array_map(static fn(type_definition $type): string => $type->name, $binding->parameters);
		$key = [$binding->header, $binding->symbol, $binding->receiver_method, $binding->full_arity_argument,
			$types, $binding->return_type_def()->name, $arity];
		return 'scpp_llvm_' . $binding->name() . '_' . substr(hash('sha256', serialize($key)), 0, 20);
	}
}
