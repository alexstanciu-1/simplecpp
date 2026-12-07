<?php

declare(strict_types=1);
namespace scpp\compiler;
require_once __DIR__ . '/../../boot.php';
require_once __DIR__ . '/../../05_backend/llvm/native_layout.php';
require_once __DIR__ . '/../../05_backend/llvm/bindings.php';

/** Collect resolved overloads; each arity calls the runtime's actual C++ adapter with its published defaults.
 * @param array<string,bool> $includes
 * @param array<string,string> $functions
 * @param array<string,type_definition> $types
 */
function string_bridges(runtime_function $binding, array &$includes, array &$functions, array &$types): void
{
	$includes[$binding->header] = true;
	$result = $binding->return_type_def();
	foreach ([$result, ...$binding->parameters] as $type) {
		foreach ($type->cpp_headers() as $header) $includes[$header] = true;
		if (!$type instanceof type_void && !$type instanceof position_index_type) $types[$type->name] = $type;
	}
	if ($binding instanceof position_lookup_function) {
		[$index, $key] = $binding->parameters;
		$name = 'scpp_llvm_find_position_' . Llvm_String_Abi::type_id($key);
		$functions[$name] = "extern \"C\" uint32_t $name(const " . $index->cpp_type() . '* index, const ' . $key->cpp_type()
			. "* key) { return index->find_position(*key); }\n";
	}
	for ($arity = $binding->required_parameters; $arity <= count($binding->parameters); ++$arity) {
		$name = Llvm_String_Abi::symbol($binding, $arity);
		$args = $params = [];
		foreach (array_slice($binding->parameters, 0, $arity) as $i => $type) {
			$params[] = $type->cpp_type() . "* a$i";
			$args[] = "*a$i";
		}
		if ($binding->full_arity_argument !== null && $arity === count($binding->parameters)) $args[] = $binding->full_arity_argument;
		$symbol = $binding->symbol;
		if ($binding->receiver_method) {
			array_shift($args);
			$symbol = 'a0->' . $symbol;
		}
		$expression = $symbol . '(' . implode(', ', $args) . ')';
		if (Fresh_Binding::accepts($binding, $arity)) {
			$fresh_params = Native_Layout::managed($result) ? ['void* out'] : [];
			$fresh_args = [];
			foreach (array_slice($binding->parameters, 0, $arity) as $i => $type) {
				$indirect = Native_Layout::managed($type) || $binding->is_reference($i);
				$fresh_params[] = $indirect ? $type->cpp_type() . "* a$i" : match ($type) {
					type_float64::instance() => "double v$i", type_uint32::instance() => "uint32_t v$i", default => "int64_t v$i",
				};
				$fresh_args[] = $indirect ? "*a$i" : ($type === type_bool::instance() ? "(v$i != 0)" : "v$i");
			}
			if ($binding->full_arity_argument !== null && $arity === count($binding->parameters)) $fresh_args[] = $binding->full_arity_argument;
			if ($binding->receiver_method) array_shift($fresh_args);
			$fresh_expr = $symbol . '(' . implode(', ', $fresh_args) . ')';
			$name_fresh = 'fresh_' . Fresh_Binding::name($binding, $arity);
			$word = $result === type_int64::instance() || $result === type_bool::instance();
			$return_fresh = $word ? 'int64_t' : match ($result) {
				type_float64::instance() => 'double', type_uint32::instance() => 'uint32_t', default => 'void',
			};
			if (Native_Layout::managed($result)) $fresh_expr = "new (out) " . $result->cpp_type() . "($fresh_expr)";
			elseif ($return_fresh !== 'void') $fresh_expr = "return $fresh_expr";
			$functions[$name_fresh] = "extern \"C\" $return_fresh $name_fresh(" . implode(', ', $fresh_params) . ") { $fresh_expr; }\n";
		}
		$returns = $result instanceof type_void ? 'void' : 'void*';
		if ($result instanceof position_index_type) $expression = 'return frame->construct([&] { return ' . $expression . '; })';
		elseif (!$result instanceof type_void) $expression = 'return frame->own(' . $expression . ')';
		$signature = implode(', ', ['llvm_string_frame* frame', ...$params]);
		$functions[$name] = "extern \"C\" $returns $name($signature) { (void)frame; $expression; }\n";
	}
}

$functions = $includes = $types = [];
$json = $json_headers = $regex = $regex_headers = [];
$providers = ['json' => &$json];
$provider_headers = ['json' => &$json_headers];
$catalog = json_decode(file_get_contents($argv[7]), true, flags: JSON_THROW_ON_ERROR);
$resource_bindings = [];
foreach (Llvm_String_Abi::RESOURCE_PROVIDERS as $family) {
	$providers[$family] = $provider_headers[$family] = [];
	foreach ($catalog['resource_modules'][$family]['ops'] ?? [] as $op) {
		if ($op['slotPack']) {
			$provider_headers[$family]['llvm_db_bind.hpp'] = true;
			continue;
		}
		foreach ($op['surfaces'] as $key) {
			$binding = runtime_functions::resolve($key);
			if ($binding instanceof runtime_function) $resource_bindings[$key] = $binding;
			elseif ($binding instanceof runtime_overloads) {
				foreach ($binding->by_arity as $variants) foreach ($variants as $variant) {
					$resource_bindings[Llvm_String_Abi::symbol($variant, count($variant->parameters))] = $variant;
				}
			}
		}
	}
}
$datetime = $datetime_headers = ['datetime' => [], 'date' => [], 'strtotime' => []];
foreach ([...Llvm_String_Abi::bindings(), ...Llvm_String_Abi::regex_callbacks(), ...Llvm_String_Abi::regex_rewrites(), ...$resource_bindings] as $binding) {
	$module = substr($binding->required_module ?? '', 8);
	if (isset($providers[$module])) {
		string_bridges($binding, $provider_headers[$module], $providers[$module], $types);
		foreach ([$binding->return_type_def(), ...$binding->parameters] as $used) {
			if (Llvm_String_Abi::provider($used) !== null) {
				if ($used instanceof carrier_type_definition) $types[$used->payload_type->name] = $used->payload_type;
				continue;
			}
			foreach ($used->cpp_headers() as $header) $includes[$header] = true;
		}
	} elseif ($binding->required_module === 'runtime-regex') {
		if ($binding instanceof regex_callback_function) {
			$row = $binding->callback->signature->inputs[0];
			$subject = $binding->parameters[$binding->table ? 1 : 2]->cpp_type();
			$regex_headers[$binding->header] = true;
			$regex_headers['llvm_regex_callback.hpp'] = true;
			$types[$row->name] = $row;
			foreach ($row->cpp_headers() as $header) $includes[$header] = true;
			$name = Llvm_String_Abi::symbol($binding, count($binding->parameters));
			$invoke = 'llvm_regex_callback<' . $row->cpp_type() . '>';
			$capture = $binding->capture_flags !== null;
			if ($binding->table) {
				$regex_headers['llvm_regex_table.hpp'] = true;
				$result = $binding->return_type_def()->cpp_type();
				$args = "pattern, callback, $invoke, current, limit ? *limit : -1";
				$call = $binding->symbol . '(' . $args . ($capture ? ', n, flags ? *flags : 0' : '') . ')';
				if (!$capture && $binding->is_reference(3)) $call = "n ? {$binding->symbol}($args, *n) : $call";
				$expected = $binding->capture_flags ?? 0;
				$regex[$name] = "extern \"C\" void* $name(llvm_string_frame* frame, const void* table, const $subject* subject, const scpp::int64* limit, scpp::int64* count, const scpp::int64* flags) { return llvm_regex_table<$result>(frame, table, *subject, limit, count, flags, $expected, {$binding->allowed_flags}, [&](const auto& pattern, const void* callback, const auto& current, [[maybe_unused]] scpp::int64* n) { return $call; }); }\n";
			} else {
				$pattern = $binding->parameters[0]->cpp_type();
				$args = "*pattern, callback, $invoke, *subject, limit ? *limit : -1";
				$call = $binding->symbol . '(' . $args . ($capture ? ', count, flags ? *flags : 0' : '') . ')';
				if (!$capture && $binding->is_reference(4)) $call = "count ? {$binding->symbol}($args, *count) : $call";
				$regex[$name] = "extern \"C\" void* $name(llvm_string_frame* frame, const $pattern* pattern, const void* callback, const $subject* subject, const scpp::int64* limit, [[maybe_unused]] scpp::int64* count, [[maybe_unused]] const scpp::int64* flags) { return frame->own($call); }\n";
			}
		} else string_bridges($binding, $regex_headers, $regex, $types);
		foreach ([$binding->return_type_def(), ...$binding->parameters] as $used) {
			if ($used instanceof owned_callable_type || ($binding instanceof regex_callback_function && $binding->table && $used === $binding->parameters[0])) continue;
			while (true) {
				foreach ($used->cpp_headers() as $header) $includes[$header] = true;
				if ($used instanceof carrier_type_definition) $used = $used->payload_type;
				elseif ($used instanceof vector_type_definition || $used instanceof hash_type_definition) $used = $used->write_type();
				else break;
				$types[$used->name] = $used;
			}
		}
	} elseif ($binding->required_module === 'runtime-datetime') {
		$group = match ($binding->name()) {
			'date', 'strtotime' => $binding->name(),
			default => 'datetime',
		};
		string_bridges($binding, $datetime_headers[$group], $datetime[$group], $types);
		foreach ([$binding->return_type_def(), ...$binding->parameters] as $used) {
			foreach ($used->cpp_headers() as $header) $includes[$header] = true;
		}
	} else string_bridges($binding, $includes, $functions, $types);
}
// Scalar and byte operations use the same published type spelling and conversion policy as the C++ backend.
foreach ([type_string::instance(), type_int64::instance(), type_uint8::instance(), type_float64::instance(),
	type_bool::instance(), type_null::instance()] as $type) $types[$type->name] = $type;
foreach (Llvm_String_Abi::indexed_collections() as $type) {
	$types[$type->name] = $type;
	foreach ($type->cpp_headers() as $header) $includes[$header] = true;
}
foreach (['int8', 'int16', 'uint16', 'int32', 'uint32', 'uint64', 'mixed', 'dynamic'] as $name) {
	$type = type_registry::resolve($name);
	if ($type === null) continue;
	$types[$type->name] = $type;
	foreach ($type->cpp_headers() as $header) $includes[$header] = true;
}
foreach ([type_int64::instance(), type_bool::instance(), type_float64::instance(), type_uint8::instance(), type_string::instance(), ...Llvm_String_Abi::indexed_collections()] as $payload) {
	$nullable = Type_Resolution::nullable_value($payload);
	if ($nullable === null) continue;
	$types[$nullable->name] = $nullable;
	foreach ($nullable->cpp_headers() as $header) $includes[$header] = true;
}
foreach ($types as $payload) {
	foreach (['result', 'result_or_false', 'result_or_bool'] as $family) {
		$carrier = type_registry::specialize($family, $payload);
		if ($carrier === null) continue;
		$types[$carrier->name] = $carrier;
		foreach ($carrier->cpp_headers() as $header) {
			if (($provider = Llvm_String_Abi::provider($carrier)) !== null) $provider_headers[$provider][$header] = true;
			else $includes[$header] = true;
		}
	}
}
foreach (array_keys(type_registry::INTEGER_OWNER_HEADERS) as $name) {
	$payload = type_registry::resolve($name);
	$weak = integer_owner_type::resolve('weak', $payload);
	$types[$weak->name] = $weak;
	$shared = integer_owner_type::resolve('shared', $payload)->cpp_type();
	$cpp = $weak->cpp_type();
	$functions[] = "extern \"C\" void* scpp_llvm_weak_$name(llvm_string_frame* frame, const $shared* v) { return frame->own($cpp(*v)); }\n";
	$functions[] = "extern \"C\" void* scpp_llvm_lock_$name(llvm_string_frame* frame, const $cpp* v) { return frame->own(v->lock()); }\n";
}
// Structural lookup uses the same value-copy containers as the C++ backend.
$nested = new Cpp_Concrete_Collections('');
foreach (Llvm_String_Abi::concrete_collections() as $type) {
	$types[$type->name] = $type;
	if ($type instanceof application_collection_type) $nested->request($type);
	foreach ($type->cpp_headers() as $header) $includes[$header] = true;
}
$adapters = new Cpp_Adapters('');
$site = (new Source_Frontend())->collect(new source_file('string-abi.phs', '$v int=0; return $v;', flavor::php));
[$local, $return] = $site->main()->body()->statements;
$read = $return->value;
$core = $functions;
$core_headers = $includes;
$dump = runtime_functions::resolve('php:func:var_dump') instanceof dump_contract;
$json_encoder = runtime_functions::resolve('php:func:json_encode');
if ($json_encoder instanceof json_encoder_overloads) {
	$json_headers[$json_encoder->record_header] = true;
	$json[] = '#include "llvm_encoding.hpp"' . "\n"
		. 'extern "C" void* scpp_llvm_json_record(llvm_string_frame* frame, const void* slot, llvm_encoding_visit::walk walk) { llvm_encoding_visit context{slot, walk}; return frame->own(scpp::json::encode_fields(&context, llvm_encoding_visit::visit)); }' . "\n";
}
$json_decoder = runtime_functions::resolve('php:func:json_decode_as');
if ($json_decoder instanceof json_decoder_contract) {
	$json_headers[$json_decoder->header] = true;
	$json[] = <<<'CPP'
#include "llvm_decoding.hpp"
extern "C" void* scpp_llvm_record_result(llvm_string_frame*, void*, const scpp::exception*, int);
extern "C" void* scpp_llvm_decode_text(llvm_string_frame* frame, const scpp::string* text, llvm_decode_value read, int by_value, int borrow) {
    llvm_string_frame inputs;
    llvm_decode_context context{&inputs, read};
    auto parse = borrow ? scpp::json::read_leaf_record : scpp::json::read_record;
    auto error = parse(*text, &context, llvm_decode_context::consume);
    return scpp_llvm_record_result(frame, context.result, &error, by_value);
}
CPP;
	if (type_registry::resolve('json_pull_reader') !== null) {
		$json[] = <<<'CPP'
extern "C" void* scpp_llvm_decode_cursor(llvm_string_frame* frame, const scpp::json_pull_reader* reader, llvm_decode_value read) {
    llvm_decode_context context{frame, read};
    reader->with_decoder(&context, llvm_decode_context::consume);
    return context.result;
}
CPP;
	}
}
foreach ($types as $name => $type) {
	$cpp = $type->cpp_type();
	$id = Llvm_String_Abi::type_id($type);
	$optional = Llvm_String_Abi::provider($type);
	if ($optional) {
		$functions =& $providers[$optional];
		$includes =& $provider_headers[$optional];
		foreach ($type->cpp_headers() as $header) $includes[$header] = true;
	} else {
		$functions =& $core;
		$includes =& $core_headers;
	}
	if ($json_decoder instanceof json_decoder_contract && isset($json_decoder->sequences[$type::class])) {
		$reader = $json_decoder->sequences[$type::class];
		$json[] = "extern \"C\" void* scpp_llvm_decode_leaf_$id(llvm_string_frame* frame, scpp::Decoder& d) { $cpp value; d.$reader(value); return frame->own(std::move(value)); }\n";
	} elseif ($json_decoder instanceof json_decoder_contract && ($reader = $type->structural_reader()) !== null) {
		$json[] = "extern \"C\" void* scpp_llvm_decode_leaf_$id(llvm_string_frame* frame, scpp::Decoder& d) { return frame->own(d.$reader()); }\n";
	}
	if ($dump || $json_encoder instanceof json_encoder_overloads) {
		$write = match ($type->structural_encoding()) {
			encoding_shape::signed_integer => 'out.write(static_cast<int64_t>(*v))',
			encoding_shape::unsigned_integer => 'out.write_unsigned(*v)',
			encoding_shape::leaf => 'out.write(*v)',
			default => null,
		};
		if ($type instanceof boxed_type_definition && $type->supports_record_export()) {
			$functions[] = '#include "llvm_encoding.hpp"' . "\n"
				. "extern \"C\" void* scpp_llvm_export_$id(llvm_string_frame* frame, const void* slot, llvm_encoding_visit::walk walk) { llvm_encoding_visit context{slot, walk}; return frame->own($cpp::from_record(&context, llvm_encoding_visit::visit)); }\n";
		}
		if ($write !== null) {
			$includes['scpp/encoder.hpp'] = true;
			$functions[] = "extern \"C\" void scpp_llvm_encode_leaf_$id(scpp::Encoder& out, const $cpp* v) { $write; }\n";
		}
		if (in_array($name, ['uint32', 'int64', 'int'], true)) {
			$functions[] = "extern \"C\" void scpp_llvm_encode_key_$id(scpp::Encoder& out, const $cpp* v) { out.integer_key(*v); }\n";
		}
	}
	if (defined(type_registry::class . '::MT_JOIN_COLLECT') && $type instanceof segment_source) {
		$includes['scpp/mt_segments.hpp'] = true;
		$borrows = [];
		if ($type instanceof read_segment_source) $borrows['read'] = $type->read_segment_borrow();
		if ($type instanceof write_segment_source) $borrows['write'] = $type->write_segment_borrow();
		foreach ($borrows as $mode => $borrow) {
			$functions[] = "extern \"C\" void scpp_llvm_grant_{$mode}_$id(std::vector<scpp::mt::segment>* grants, void* source, int64_t offset, int64_t length) { grants->emplace_back($borrow(*static_cast<$cpp*>(source), offset, length)); }\n";
		}
	}
	if (Llvm_Records::runtime_value_field($type)) {
		$functions[] = "extern \"C\" void scpp_llvm_record_add_$id(void* owner, const $cpp* initial) { llvm_record_add_collection(owner, initial ? llvm_collection_field(std::in_place_type<$cpp>, *initial) : llvm_collection_field(std::in_place_type<$cpp>)); }\n";
	}
	if ($type instanceof runtime_kind_type) {
		foreach (value_kind::cases() as $kind) {
			$expr = $type->lower_cpp_kind_test('(*v)', $kind);
			$functions[] = "extern \"C\" void* scpp_llvm_kind_{$id}_{$kind->name}(llvm_string_frame* frame, const $cpp* v) { return frame->own(bool($expr)); }\n";
		}
	}
	if (Llvm_String_Abi::regex_capture($type)) {
		foreach (['text', 'byte_offset'] as $field) {
			$functions[] = "extern \"C\" void* scpp_llvm_{$id}_$field(llvm_string_frame* frame, const $cpp* v) { return frame->own(v->{$field}()); }\n";
		}
	}
	if ($type instanceof runtime_field_type && isset($catalog['resource_types'][$type->name]['fields'])) {
		foreach (array_keys($catalog['resource_types'][$type->name]['fields']) as $field) {
			$functions[] = "extern \"C\" void* scpp_llvm_{$id}_$field(llvm_string_frame* frame, const $cpp* v) { return frame->own(v->$field); }\n";
		}
	}
	if ($type instanceof type_json_parse_error) {
		foreach (['byte_offset', 'message', 'category'] as $field) {
			$functions[] = "extern \"C\" void* scpp_llvm_json_error_$field(llvm_string_frame* frame, const $cpp* v) { return frame->own(v->$field); }\n";
		}
	}
	$local->reset_preparation();
	$local->settle_type($type, null);
	$read->reset_preparation();
	$read->settle_local($local);
	if ($type instanceof carrier_type_definition && in_array($type->family, ['result', 'result_or_false', 'result_or_bool'], true)) {
		$payload = $type->payload_type->cpp_type();
		$slot = 'scpp_llvm_take_slot_' . Llvm_Records::storage($type->payload_type);
		$functions[$slot] = "extern \"C\" void* $slot(llvm_string_frame* frame) { return llvm_take_slot<$payload>::create(frame); }\n";
		$functions[] = "extern \"C\" void scpp_llvm_take_emplace_$id(llvm_take_output* slot, const $cpp* source) { static_cast<llvm_take_slot<$payload>*>(slot)->emplace(source->value()); }\n";
		$functions[] = "extern \"C\" void* scpp_llvm_has_payload_$id(llvm_string_frame* frame, const $cpp* source) { return frame->own(bool(source->has_value())); }\n";
		foreach (['false', 'true'] as $state) {
			$factory = $type->sentinel_factory($state);
			if ($factory !== null) $functions[] = "extern \"C\" void* scpp_llvm_{$state}_$id(llvm_string_frame* frame) { return frame->own($cpp::$factory()); }\n";
		}
		$functions[] = "extern \"C\" void* scpp_llvm_extract_$id(llvm_string_frame* frame, const $cpp* source) { return frame->own(source->value()); }\n";
		if ($type->family === 'result') {
			$functions[] = "extern \"C\" void* scpp_llvm_error_$id(llvm_string_frame* frame, const $cpp* source, const bool* ok) { return frame->own(*ok ? scpp::exception{} : source->error()); }\n";
			$functions[] = "extern \"C\" void* scpp_llvm_forward_$id(llvm_string_frame* frame, const scpp::exception* e) { return frame->own($cpp(*e)); }\n";
		}
	}
	if ($type instanceof type_exception) {
		$functions[] = "extern \"C\" void* scpp_llvm_not_$id(llvm_string_frame* frame, const $cpp* v) { return frame->own(!v->has_error()); }\n";
		$functions[] = "#include \"llvm_exception_region.hpp\"\n";
		$functions[] = "extern \"C\" int32_t scpp_llvm_truth_$id(const $cpp* v) { return v->has_error(); }\n";
		$functions[] = "extern \"C\" void scpp_llvm_record_add_$id(void* owner) { llvm_record_add_collection(owner, llvm_collection_field(std::in_place_type<$cpp>)); }\n";
		$functions[] = "extern \"C\" void* scpp_llvm_exception_new(llvm_string_frame* frame, const scpp::string* message, int64_t line, const scpp::string* file) { return frame->own($cpp(*message, line, *file)); }\n";
		$functions[] = "extern \"C\" void scpp_llvm_throw(const $cpp* e) { scpp::throw_exception(*e); }\n";
		$functions[] = "extern \"C\" void* scpp_llvm_empty_$id(llvm_string_frame* frame) { return frame->own($cpp{}); }\n";
	}
	if ($type instanceof default_reset_type || $type instanceof carrier_type_definition) {
		$functions[] = "extern \"C\" void* scpp_llvm_default_$id(llvm_string_frame* frame) { return frame->own($cpp{}); }\n";
	}
	if ($type instanceof default_reset_type || $type instanceof carrier_type_definition || $type instanceof integer_owner_type) {
		$functions[] = "extern \"C\" void scpp_llvm_reset_$id($cpp* d) { *d = $cpp{}; }\n";
	}
	if ($type instanceof text_builder_type || $type instanceof type_segment_range || $optional || $type === type_int64::instance() || $type instanceof boxed_type_definition || Llvm_Unit::frame_scalar($type) || $type instanceof integer_owner_type || $type instanceof vector_type_definition
		|| $type instanceof hash_type_definition || $type === type_string::instance()) {
		if ($type instanceof vector_type_definition || $type instanceof hash_type_definition) {
			$functions[] = "extern \"C\" void* scpp_llvm_call_result_take_$id(llvm_string_frame* frame, $cpp* (*body)(llvm_string_frame*, void*), void* args) { llvm_string_frame callee; return frame->own(std::move(*body(&callee, args))); }\n";
		}
		if ($type instanceof vector_type_definition || $type instanceof hash_type_definition || $type instanceof integer_owner_type
			|| $type instanceof boxed_type_definition || $type === type_string::instance()) {
			$functions[] = "extern \"C\" void scpp_llvm_assign_move_$id($cpp* dest, $cpp* src) { *dest = std::move(*src); }\n";
		}
		$select = $type instanceof integer_owner_type && $type->family === 'unique' ? 'std::move(*body(&callee, args))' : '*body(&callee, args)';
		$functions[] = "extern \"C\" void* scpp_llvm_call_result_$id(llvm_string_frame* frame, $cpp* (*body)(llvm_string_frame*, void*), void* args) { llvm_string_frame callee; return frame->own($select); }\n";
		if ($type instanceof integer_owner_type) $functions[] = "extern \"C\" void* scpp_llvm_empty_$id(llvm_string_frame* frame) { return frame->own($cpp{}); }\n";
		$functions["take_$id"] = "extern \"C\" void* scpp_llvm_take_$id(llvm_string_frame* frame, $cpp* v) { return frame->own(std::move(*v)); }\n";
	}
	if ($type instanceof integer_owner_type && $type->family === 'unique') {
		$functions["store_$id"] = "extern \"C\" void scpp_llvm_store_$id($cpp* d, $cpp* v) { *d = std::move(*v); }\n";
	} else {
		$functions["copy_$id"] = "extern \"C\" void* scpp_llvm_copy_$id(llvm_string_frame* frame, const $cpp* v) { return frame->own(*v); }\n";
		$functions["store_$id"] = "extern \"C\" void scpp_llvm_store_$id($cpp* d, const $cpp* v) { *d = *v; }\n";
	}
	if ($type instanceof hash_type_definition || $type instanceof vector_type_definition || $type instanceof boxed_type_definition) {
		$expr = $type->lower_cpp_empty();
		$functions[] = "extern \"C\" void* scpp_llvm_empty_$id(llvm_string_frame* frame) { return frame->own($cpp($expr)); }\n";
		if ($type instanceof counted_collection_type || $type instanceof vector_type_definition || $type instanceof hash_type_definition) {
			foreach ([collection_cardinality::count, collection_cardinality::empty] as $op) {
				$expr = $type->lower_cpp_cardinality($op, '(*d)');
				if ($type instanceof boxed_type_definition) $functions[] = "extern \"C\" int64_t fresh_{$id}_{$op->name}(const $cpp* d) { return $expr; }\n";
				$functions[] = "extern \"C\" void* scpp_llvm_cardinality_{$op->name}_$id(llvm_string_frame* frame, const $cpp* d) { return frame->own($expr); }\n";
			}
		}
		if ($type instanceof appendable_collection_type || $type instanceof vector_type_definition) {
			$element = $type->write_type()->cpp_type();
			$expr = $type->lower_cpp_append_value('(*d)', '(*v)');
			$functions[] = "extern \"C\" void scpp_llvm_push_$id($cpp* d, const $element* v) { $expr; }\n";
			if ($type->write_type() instanceof vector_type_definition || $type->write_type() instanceof hash_type_definition) {
				$move = $type->lower_cpp_append_value('(*d)', 'std::move(*v)');
				$functions[] = "extern \"C\" void scpp_llvm_push_take_$id($cpp* d, $element* v) { $move; }\n";
			}
		}
		if ($type instanceof boxed_type_definition) {
			$prefix = 'fresh_' . $type->name;
			$short = $type->name;
			$functions[] = "static_assert(sizeof($cpp) == 24 && alignof($cpp) <= 8);\n"
				. "extern \"C\" void {$prefix}_default(void* dst) noexcept { new (dst) $cpp(); }\n"
				. "extern \"C\" void {$prefix}_from_null(void* dst) noexcept { new (dst) $cpp(); }\n"
				. "extern \"C\" void {$prefix}_copy(void* dst, const $cpp* src) noexcept { new (dst) $cpp(*src); }\n"
				. "extern \"C\" void {$prefix}_replace($cpp* dst, $cpp* src) noexcept { *dst = std::move(*src); }\n"
				. "extern \"C\" void {$prefix}_return(void* dst, $cpp* src) noexcept { new (dst) $cpp(std::move(*src)); src->~$short(); }\n"
				. "extern \"C\" void {$prefix}_drop($cpp* src) noexcept { src->~$short(); }\n"
				. "extern \"C\" void {$prefix}_append($cpp* dst, const $cpp* v) { dst->append(*v); }\n";
			foreach (['container', 'python_list'] as $factory) {
				$functions[] = "extern \"C\" void {$prefix}_$factory(void* dst) { new (dst) $cpp($cpp::$factory()); }\n";
			}
			foreach (['integer' => ['int64_t', 'v'], 'boolean' => ['int64_t', 'v != 0'], 'floating' => ['double', 'v'], 'string' => ['const scpp::string*', '*v']] as $kind => [$arg, $value]) {
				$functions[] = "extern \"C\" void {$prefix}_from_$kind(void* dst, $arg v) { new (dst) $cpp($cpp::from_$kind($value)); }\n";
			}
			$functions[] = "extern \"C\" bool {$prefix}_python_contains(const $cpp* d, const $cpp* key) { return d->python_contains(*key); }\n";
			$functions[] = "extern \"C\" bool {$prefix}_python_equal(const $cpp* a, const $cpp* b) { return a->python_equal(*b); }\n";
			foreach (value_kind::cases() as $kind) {
				$test = $type->lower_cpp_kind_test('(*src)', $kind);
				$functions[] = "extern \"C\" int64_t {$prefix}_is_{$kind->name}(const $cpp* src) { return $test; }\n";
			}
			foreach (binary_operator::cases() as $op) {
				if ($type->supports_compound($op) && $type->binary_result($op, $type) === $type) {
					$name = 'boxed_' . $op->name . '_' . $id . '_' . $id;
					$functions[] = "extern \"C\" void fresh_{$id}_compound_{$op->name}($cpp* v, const $cpp* rhs, int64_t mask) { *v = scpp::$name(*v, *rhs, static_cast<unsigned>(mask)); }\n";
				}
				foreach ([$type, type_null::instance(), type_bool::instance(), type_int64::instance(), type_float64::instance(), type_string::instance()] as $peer) {
					foreach ([true, false] as $box_left) {
						if (!$type->admits_pair($op, $peer, $box_left)) continue;
						[$left, $right] = $box_left ? [$type, $peer] : [$peer, $type];
						$name = 'boxed_' . $op->name . '_' . $left->name . '_' . $right->name;
						$functions[$name] = "extern \"C\" void* scpp_llvm_$name(llvm_string_frame* frame, const " . $left->cpp_type() . "* a, const " . $right->cpp_type() . "* b, unsigned mask) { return frame->own(scpp::$name(*a, *b, mask)); }\n";
					}
				}
			}
			$functions[] = "extern \"C\" void* scpp_llvm_null_$id(llvm_string_frame* frame, const $cpp* v) { return frame->own(v->kind() == scpp::boxed_kind::null); }\n";
			foreach (update_operator::cases() as $op) {
				if (!$type->supports_update($op)) continue;
				$update = $type->lower_cpp_update($op, '(*v)', false);
				$functions[] = "extern \"C\" void fresh_{$id}_update_{$op->name}($cpp* v) { $update; }\n";
				$name = "scpp_llvm_update_{$id}_{$op->name}";
				$functions[] = "extern \"C\" void $name($cpp* v) { $update; }\n";
				$functions[] = "extern \"C\" void* {$name}_post(llvm_string_frame* frame, $cpp* v) { auto old = *v; $update; return frame->own(std::move(old)); }\n";
				$functions[] = "extern \"C\" void* {$name}_pre(llvm_string_frame* frame, $cpp* v) { $update; return frame->own(*v); }\n";
			}
			$functions[] = "extern \"C\" void* scpp_llvm_python_list_$id(llvm_string_frame* frame) { return frame->own($cpp::python_list()); }\n";
			$functions[] = "extern \"C\" void* scpp_llvm_tuple_slots_$id(llvm_string_frame* frame, scpp::int64 count) { std::vector<$cpp> values; values.reserve(count); return frame->own(std::move(values)); }\n";
			$functions[] = "extern \"C\" void scpp_llvm_tuple_push_$id(std::vector<$cpp>* slots, const $cpp* item) { slots->push_back(*item); }\n";
			$functions[] = "extern \"C\" void* scpp_llvm_python_tuple_$id(llvm_string_frame* frame, std::vector<$cpp>* slots) { return frame->own($cpp::from_tuple(slots ? slots->data() : nullptr, slots ? slots->size() : 0)); }\n";
			foreach (['equal', 'contains'] as $test) {
				$functions[] = "extern \"C\" void* scpp_llvm_python_{$test}_$id(llvm_string_frame* frame, const $cpp* receiver, const $cpp* operand) { return frame->own(receiver->python_$test(*operand)); }\n";
			}
			$init = $type->lower_cpp_iteration_initialize('(*d)');
			$functions[] = "extern \"C\" scpp::int64 scpp_llvm_limit_$id(const $cpp* d) { scpp::int64 iteration_position{}, iteration_limit{}; $init (void)iteration_position; return iteration_limit; }\n";
			foreach (['value', 'keyed', 'python'] as $mode) {
				$next = $mode === 'python' ? 'd->python_next(iteration_position, iteration_limit, item)'
					: $type->lower_cpp_iteration_next('(*d)', 'item', $mode === 'keyed' ? '(*key)' : null);
				$args = $mode === 'keyed' ? ', scpp::mixed* key' : '';
				$transport = $mode === 'keyed' ? 'scpp::int64 iteration_key_index{}; scpp::string iteration_key_text{};' : '';
				$functions[] = "extern \"C\" void* scpp_llvm_next_{$mode}_$id(llvm_string_frame* frame, const $cpp* d, scpp::int64& iteration_position, scpp::int64 iteration_limit$args) { $cpp item; $transport if ($next) return frame->own(std::move(item)); return nullptr; }\n";
			}
			$functions[] = "extern \"C\" void scpp_llvm_set_transform_$id($cpp* d, const scpp::mixed* key, const $cpp* value) { if (scpp::is_int(*key)) d->set(key->get_integer(), *value); else d->set(key->get_string(), *value); }\n";
			$probe = $type->lower_cpp_entry_presence('(*d)', '(*key)');
			$functions[] = "extern \"C\" bool fresh_{$id}_entry_present(const $cpp* d, const scpp::boxed_text_key* key) { return $probe; }\n";
			$functions[] = "extern \"C\" void fresh_{$id}_child(void* dst, const $cpp* d, const scpp::boxed_text_key* key) { d->source_check_container(); auto child = d->source_require(*key); child.source_check_container(); new (dst) $cpp(std::move(child)); }\n";
			$functions[] = "extern \"C\" void fresh_{$id}_entry_read(void* dst, const $cpp* d, const scpp::boxed_text_key* key) { new (dst) $cpp(d->source_require(*key)); }\n"
				. "extern \"C\" void fresh_{$id}_require_key(const $cpp* d, const scpp::boxed_text_key* key) { (void)d->source_require(*key); }\n";
			$functions[] = "extern \"C\" void fresh_{$id}_tuple_slots_init($cpp** dst, int64_t n) { *dst = n ? new {$cpp}[n] : nullptr; }\n"
				. "extern \"C\" void fresh_{$id}_tuple_slots_put($cpp** dst, int64_t i, const $cpp* v) { (*dst)[i] = *v; }\n"
				. "extern \"C\" void fresh_{$id}_tuple_finish(void* dst, $cpp** items, int64_t n) { new (dst) $cpp($cpp::from_tuple(*items, n)); }\n"
				. "extern \"C\" void fresh_{$id}_tuple_slots_drop($cpp** dst) noexcept { delete[] *dst; }\n";
			$entry = "{$cpp}::keyed_entry";
			$functions[] = "extern \"C\" void fresh_{$id}_entries_init($entry** dst, int64_t n) { *dst = new {$entry}[n]{}; }\n"
				. "extern \"C\" void fresh_{$id}_entries_put($entry** dst, int64_t i, const scpp::boxed_text_key* key, const $cpp* v) { (*dst)[i] = {*key, *v}; }\n"
				. "extern \"C\" void fresh_{$id}_entries_finish(void* dst, $entry** entries, int64_t n) { new (dst) $cpp($cpp::from_entries(*entries, n)); }\n"
				. "extern \"C\" void fresh_{$id}_entries_drop($entry** dst) noexcept { delete[] *dst; }\n";
			$entries = "std::vector<{$cpp}::keyed_entry>";
			$functions[] = "extern \"C\" void* scpp_llvm_box_entries_$id(llvm_string_frame* frame, int64_t count) { $entries items; items.reserve(count); return frame->own(std::move(items)); }\n";
			$functions[] = "extern \"C\" void scpp_llvm_box_entry_$id($entries* items, const scpp::boxed_text_key* key, const $cpp* value) { items->push_back({*key, *value}); }\n";
			$functions[] = "extern \"C\" void* scpp_llvm_box_literal_$id(llvm_string_frame* frame, $entries* items) { return frame->own({$cpp}::from_entries(items->data(), items->size())); }\n";
			$functions[] = "extern \"C\" void scpp_llvm_check_container_$id(const $cpp* d) { d->source_check_container(); }\n";
			foreach ([type_int64::instance(), type_string::instance()] as $key_type) {
				$key = $type->lower_cpp_key($read, '(*k)');
				$expr = $type->lower_cpp_write('(*d)', $key, '(*v)');
				$suffix = Llvm_String_Abi::type_id($key_type);
				$key_cpp = $key_type->cpp_type();
				$normalized = $key_type === type_int64::instance() ? 'scpp::boxed_text_key{scpp::boxed_key(*key), {}}' : 'scpp::boxed_key(*key)';
				$functions[] = "extern \"C\" void* scpp_llvm_box_key_{$id}_$suffix(llvm_string_frame* frame, const $key_cpp* key) { return frame->own($normalized); }\n";

				$functions[] = "extern \"C\" void* scpp_llvm_python_get_{$id}_$suffix(llvm_string_frame* frame, const $cpp* receiver, const $key_cpp* key) { return frame->own(receiver->python_read(*key)); }\n";
				$functions[] = "extern \"C\" void scpp_llvm_python_set_{$id}_$suffix($cpp* receiver, const $key_cpp* key, const $cpp* value) { receiver->python_set(*key, *value); }\n";
				$key_read = clone $read;
				$key_read->reset_preparation();
				$key_read->settle_local($local, unknown: true, view: $key_type);
				$lookup = $type->lower_cpp_index($key_read, '(*d)', '(*k)');
				$probe = $type->lower_cpp_entry_presence('(*d)', $key);
				$functions[] = "extern \"C\" void* scpp_llvm_entry_{$id}_$suffix(llvm_string_frame* frame, const $cpp* d, const " . $key_type->cpp_type()
					. "* k) { return frame->own(bool($probe)); }\n";
				$required = $type->lower_cpp_mutation_read($key_read, '(*d)', '(*k)');
				$functions[] = "extern \"C\" void* scpp_llvm_require_entry_{$id}_$suffix(llvm_string_frame* frame, const $cpp* d, const " . $key_type->cpp_type()
					. "* k) { return frame->own($required); }\n";
				$present = $type->lower_cpp_key_presence('(*d)', '(*k)');
				$text_key = $key_type === type_string::instance();
				$input = $text_key ? 'const scpp::string* key' : 'int64_t key';
				$operand = $text_key ? '*key' : 'key';
				$read_key = $type->lower_cpp_index($key_read, '(*d)', $operand);
				$functions[] = "extern \"C\" void fresh_{$id}_read_{$key_type->name}(void* dst, const $cpp* d, $input) { new (dst) $cpp($read_key); }\n";
				$functions[] = "extern \"C\" void fresh_{$id}_python_read_{$key_type->name}(void* dst, const $cpp* d, $input) { new (dst) $cpp(d->python_read($operand)); }\n";
				$functions[] = "extern \"C\" void fresh_{$id}_python_set_{$key_type->name}($cpp* d, $input, const $cpp* v) { d->python_set($operand, *v); }\n";
				$native_key = $text_key ? 'scpp::boxed_key(*key)' : 'scpp::boxed_text_key{scpp::boxed_key(key), {}}';
				$functions['fresh_key_' . $key_type->name] = "extern \"C\" void fresh_boxed_key_{$key_type->name}(void* dst, $input) { new (dst) scpp::boxed_text_key($native_key); }\n";
				$functions['fresh_key_drop'] = "static_assert(sizeof(scpp::boxed_text_key) == 32 && alignof(scpp::boxed_text_key) <= 8);\n"
					. "extern \"C\" void fresh_boxed_key_drop(scpp::boxed_text_key* key) noexcept { key->~boxed_text_key(); }\n";
				$store = $type->lower_cpp_write('(*d)', '(*key)', '(*v)');
				$functions['fresh_set_' . $id] = "extern \"C\" void fresh_{$id}_set($cpp* d, const scpp::boxed_text_key* key, const $cpp* v) { $store; }\n";
				$test = $type->lower_cpp_key_presence('(*d)', $operand);
				$functions[] = "extern \"C\" bool fresh_{$id}_has_{$key_type->name}(const $cpp* d, $input) { return $test; }\n";
				$functions[] = "extern \"C\" void* scpp_llvm_has_key_{$id}_$suffix(llvm_string_frame* frame, const $cpp* d, const " . $key_type->cpp_type()
					. "* k) { return frame->own(bool($present)); }\n";
				$functions[] = "extern \"C\" void* scpp_llvm_get_{$id}_$suffix(llvm_string_frame* frame, const $cpp* d, const " . $key_type->cpp_type()
					. "* k) { return frame->own($lookup); }\n";
				$functions[] = "extern \"C\" void scpp_llvm_set_{$id}_$suffix($cpp* d, const " . $key_type->cpp_type()
					. "* k, const $cpp* v) { $expr; }\n";
			}
		}
		if ($type instanceof hash_type_definition || $type instanceof vector_type_definition) {
			if ($type instanceof vector_type_definition) {
				foreach ($types as $needle) {
					if (!$needle->cpp_trivial_value() && $needle !== type_string::instance()) continue;
					if ($needle !== $type->element_type && !((type_registry::is_numeric_scalar($needle) || $needle === type_bool::instance())
						&& (type_registry::is_numeric_scalar($type->element_type) || $type->element_type === type_bool::instance()))) continue;
					$place = clone $local;
					$place->reset_preparation();
					$place->settle_type($needle, null);
					$input = clone $read;
					$input->reset_preparation();
					$input->settle_local($place);
					$expr = $type->lower_cpp_membership($input, '(*key)', '(*d)', $includes);
					$prefix = Native_Layout::vector($type);
					if (in_array($prefix, ['vector_int64', 'vector_string', 'vector_float64', 'vector_bool_t'], true)
						&& in_array($needle, [type_int64::instance(), type_bool::instance(), type_float64::instance(), type_string::instance()], true)) {
						$param = $needle === type_string::instance() ? 'const scpp::string* key' : ($needle === type_float64::instance() ? 'double key' : 'int64_t key');
						$test = $type->lower_cpp_membership($input, $needle === type_string::instance() ? '(*key)' : 'key', '(*d)', $includes);
						$functions[] = "extern \"C\" bool fresh_{$prefix}_contains_{$needle->name}(const $cpp* d, $param) { return $test; }\n";
					}
					$name = 'scpp_llvm_contains_' . $id . '_' . Llvm_String_Abi::type_id($needle);
					$functions[] = "extern \"C\" void* $name(llvm_string_frame* frame, const $cpp* d, const " . $needle->cpp_type() . "* key) { return frame->own(bool($expr)); }\n";
				}
			}
			if ($type instanceof writable_iteration_type) {
				$functions[] = "extern \"C\" void* scpp_llvm_iteration_slot_$id($cpp* d, const int64_t* pos) { return &d->iteration_reference(*pos); }\n";
			}
			$functions[] = "SCPP_LLVM_NESTED_TYPE($id, $cpp)\n";
			$functions[] = "extern \"C\" void scpp_llvm_record_add_$id(void* owner) { llvm_record_add_collection(owner, llvm_collection_field(std::in_place_type<$cpp>)); }\n";
			$element = $type->write_type()->cpp_type();
			$key_type = $type instanceof hash_type_definition ? $type->key_type : type_int64::instance();
			$key = $key_type->cpp_type();
			if ($type instanceof hash_type_definition) {
				$functions[] = "extern \"C\" int64_t scpp_llvm_limit_$id(const $cpp* d) { return d->iteration_limit(); }\n";
				$functions[] = "extern \"C\" void* scpp_llvm_next_key_$id(llvm_string_frame* frame, const $cpp* d, int64_t* pos, int64_t limit) { $key key{}; if (!d->iteration_next_key(*pos, limit, key)) return nullptr; return frame->own(std::move(key)); }\n";
				$functions[] = "extern \"C\" void* scpp_llvm_current_$id(llvm_string_frame* frame, const $cpp* d, const int64_t* pos) { return frame->own(d->iteration_current_value(*pos)); }\n";
			}
			$key_read = clone $read;
			$key_read->reset_preparation();
			$key_local = clone $local;
			$key_local->reset_preparation();
			$key_local->settle_type($key_type, null);
			$key_read->settle_local($key_local);
			$expr = $type->lower_cpp_index($key_read, '(*d)', '(*k)');
			$functions[] = "extern \"C\" void* scpp_llvm_get_$id(llvm_string_frame* frame, const $cpp* d, const $key* k) { return frame->own($expr); }\n";
			if ($type instanceof nested_index_storage_type && ($type->write_type() instanceof vector_type_definition || $type->write_type() instanceof hash_type_definition)) {
				$slot = $type->lower_cpp_slot('(*d)', $type->lower_cpp_key($key_read, '(*k)'));
				$functions[] = "extern \"C\" void* scpp_llvm_nested_slot_$id($cpp* d, const $key* k) { return &($slot); }\n";
			}
			if ($type instanceof coalescing_index_read_type) {
				$lookup = $type->lower_cpp_coalescing_lookup($key_read, '(*d)', '(*k)');
				$functions[] = "extern \"C\" void* scpp_llvm_lookup_$id(llvm_string_frame* frame, const $cpp* d, const $key* k) { auto entry = $lookup; return entry.found ? frame->own(std::move(entry.value)) : nullptr; }\n";
			}
			if ($type instanceof conditional_index_store_type) {
				$probe = $type->lower_cpp_entry_presence('(*d)', '(*k)');
				$functions[] = "extern \"C\" void* scpp_llvm_entry_$id(llvm_string_frame* frame, $cpp* d, const $key* k) { return frame->own(bool($probe)); }\n";
			}
			if ($type instanceof indexed_presence_type && $type->supports_indexed_presence()) {
				$type->require_entry_probe($nested, $includes);
				$functions[] = "extern \"C\" void* scpp_llvm_isset_$id(llvm_string_frame* frame, const $cpp* d, const $key* k) { return frame->own(bool(scpp::php::isset(*d, *k))); }\n";
			}
			$expr = $type->lower_cpp_write('(*d)', '(*k)', '(*v)');
			$functions[] = "extern \"C\" void scpp_llvm_set_$id($cpp* d, const $key* k, const $element* v) { $expr; }\n";
			if ($type->write_type() instanceof vector_type_definition || $type->write_type() instanceof hash_type_definition) {
				$move = $type->lower_cpp_write('(*d)', '(*k)', 'std::move(*v)');
				$functions[] = "extern \"C\" void scpp_llvm_set_take_$id($cpp* d, const $key* k, $element* v) { $move; }\n";
			}
			if ($type instanceof hash_type_definition) {
				$functions[] = "extern \"C\" void scpp_llvm_insert_literal_$id($cpp* d, const $key* k, const $element* v) { if (d->has(*k)) throw std::invalid_argument(\"duplicate_initializer_key\"); $expr; }\n";
				if ($type->write_type() instanceof vector_type_definition || $type->write_type() instanceof hash_type_definition) {
					$functions[] = "extern \"C\" void scpp_llvm_insert_literal_take_$id($cpp* d, const $key* k, $element* v) { if (d->has(*k)) throw std::invalid_argument(\"duplicate_initializer_key\"); $move; }\n";
				}
			}
		}
	}
	if ($type instanceof carrier_type_definition && $type->supports_coalescing()) {
		$expr = $type->lower_cpp_extract('(*v)');
		$test = $type->lower_cpp_presence('(*v)');
		$functions[] = "extern \"C\" void* scpp_llvm_coalesced_$id(llvm_string_frame* frame, const $cpp* v) { if (!($test)) throw std::domain_error(\"coalesce_selected_branch_has_no_usable_value_domain\"); return frame->own($expr); }\n";
		$includes['stdexcept'] = true;
	}
	if ($type instanceof presence_test_type) {
		$expr = $type->lower_cpp_presence('(*v)');
		$functions[] = "extern \"C\" void* scpp_llvm_present_$id(llvm_string_frame* frame, const $cpp* v) { return frame->own(bool($expr)); }\n";
	}
	if ($type instanceof carrier_type_definition && $type->payload_type instanceof runtime_handle_type && $type->false_only_sentinel()) {
		$present = $type->lower_cpp_presence('(*v)');
		$functions[] = "extern \"C\" int32_t scpp_llvm_truth_$id(const $cpp* v) { return $present; }\n";
		$functions[] = "extern \"C\" void* scpp_llvm_not_$id(llvm_string_frame* frame, const $cpp* v) { return frame->own(!($present)); }\n";
	} elseif ($type->supports_scalar_condition() || ($type instanceof carrier_type_definition && $type->payload_type->supports_scalar_condition())) {
		$truth = $type->lower_cpp_condition('(*v)');
		$functions[] = "extern \"C\" int32_t scpp_llvm_truth_$id(const $cpp* v) { (void)v; return $truth; }\n";
		$expr = $type->lower_cpp_condition('(*v)', true);
		foreach ($type->condition_headers() as $header) $includes[$header] = true;
		$functions[] = "extern \"C\" void* scpp_llvm_not_$id(llvm_string_frame* frame, const $cpp* v) { (void)v; return frame->own(!($expr)); }\n";
	}
	if ($type->supports_output(flavor::php)) {
		foreach ($type->output_headers() as $header) $includes[$header] = true;
		$expr = $type->lower_cpp_output($read, '(*v)');
		$functions["echo_$id"] = "extern \"C\" void scpp_llvm_print_$id(const $cpp* v) { (void)v; $expr }\n";
	}
	// The scalar conversion codes are selected during preparation. Probe a typed
	// local at generation time, including the proven and checked integer cases.
	foreach ($types as $dest) {
		if ($dest === $type) continue;
		foreach ([conversion_context::explicit_cast, conversion_context::assignment, conversion_context::typed_destination] as $context) {
			try {
				$code = $dest->prepare_conversion($read, $context);
			}
			catch (diagnostic) {
				continue;
			}
			$codes = [$code];
			if ($code === value_conversion::integer_checked) $codes[] = value_conversion::integer_proven;
			if ($code === value_conversion::floating_integer_checked) $codes[] = value_conversion::floating_integer_proven;
			foreach ($codes as $conversion) {
				
				$symbol = Llvm_String_Abi::conversion($type, $dest, $conversion);
				if (($provider = $optional ?? Llvm_String_Abi::provider($dest)) !== null) {
					$output =& $providers[$provider];
					$headers =& $provider_headers[$provider];
				} else {
					$output =& $core;
					$headers =& $core_headers;
				}
				if (isset($output[$symbol])) continue;
				$expr = $dest->lower_cpp_conversion($conversion, '(*v)', $read, $type, $adapters);
				foreach ($dest->conversion_headers($conversion) as $header) $headers[$header] = true;
				$out = $dest->cpp_type();
				if ($type instanceof boxed_type_definition && in_array($conversion, [value_conversion::unbox_explicit, value_conversion::unbox_typed, value_conversion::unbox_assignment], true)
					&& in_array($dest, [type_int64::instance(), type_bool::instance(), type_float64::instance(), type_uint32::instance(), type_string::instance()], true)) {
					$name = "fresh_{$id}_extract_{$conversion}_{$dest->name}";
					$return = match ($dest) {
						type_float64::instance() => 'double', type_uint32::instance() => 'uint32_t', default => 'int64_t',
					};
					$output[$name] = $dest === type_string::instance()
						? "extern \"C\" void $name(void* dst, const $cpp* v) { new (dst) $out($expr); }\n"
						: "extern \"C\" $return $name(const $cpp* v) { return $expr; }\n";
				}
				$output[$symbol] = "extern \"C\" void* $symbol(llvm_string_frame* frame, const $cpp* v) { (void)v; return frame->own(static_cast<$out>($expr)); }\n";
			}
		}
	}
}
// A failed search is observable without extracting its payload. The C++ type
// owns the comparison of the two states as well as comparison of present bytes.
foreach ($types as $left) foreach ($types as $right) {
	if (($provider = Llvm_String_Abi::provider($left) ?? Llvm_String_Abi::provider($right)) !== null) $functions =& $providers[$provider];
	else $functions =& $core;
	$carrier = $left instanceof carrier_type_definition ? $left : $right;
	if (!$carrier instanceof carrier_type_definition) continue;
	foreach ([binary_operator::equal, binary_operator::not_equal, binary_operator::identical, binary_operator::not_identical] as $operator) {
		$peer = peer_equality_binding($left, $right, flavor::php, $operator);
		if ($peer === null || ($peer->observation === result_observation::null_payload && !$carrier->can_hold_null_payload())) continue;
		if ($peer->execution !== null && $peer->execution->binary_result($peer->operator, $peer->execution) !== type_bool::instance()) continue;
		$a = new ast_name_expression('a', 0, 1);
		$b = new ast_name_expression('b', 1, 2);
		$a->settle_local($local, unknown: true, view: $left);
		$b->settle_local($local, unknown: true, view: $right);
		$site = new ast_binary_expression($a, $operator, $b);
		$site->settle_binary(type_bool::instance(), $carrier, peer_equality: $peer);
		$x = $peer->observation?->lower_operand($a, '(*a)') ?? '(*a)';
		$y = $peer->observation?->lower_operand($b, '(*b)') ?? '(*b)';
		$expr = $carrier->lower_prepared_binary($site, $x, $y);
		if ($left === $right && $operator === binary_operator::identical && $carrier->family === 'nullable' && ($prefix = Native_Layout::carrier($carrier)) !== null) {
			$cpp = $carrier->cpp_type();
			$functions[] = "extern \"C\" bool fresh_{$prefix}_equal(const $cpp* a, const $cpp* b) { return $expr; }\n";
		}
		if ($left === $carrier && $right === $carrier->payload_type && $operator === binary_operator::identical && $carrier->family === 'nullable' && ($prefix = Native_Layout::carrier($carrier)) !== null) {
			$cpp = $carrier->cpp_type();
			$param = match ($right) {
				type_bool::instance(), type_int64::instance() => 'int64_t value', type_float64::instance() => 'double value', default => 'const scpp::string* b',
			};
			$bind = $right === type_string::instance() ? '' : 'const ' . $right->cpp_type() . ' payload(value); const auto* b = &payload; ';
			$functions[] = "extern \"C\" bool fresh_{$prefix}_payload_equal(const $cpp* a, $param) { $bind" . "return $expr; }\n";
		}
		$key = Llvm_String_Abi::peer($left, $right, $operator);
		$functions[] = 'extern "C" void* ' . $key . '(llvm_string_frame* frame, const ' . $left->cpp_type()
			. '* a, const ' . $right->cpp_type() . "* b) { (void)a; (void)b; return frame->own(bool($expr)); }\n";
	}
}
// Keep checked operations and exceptional cases identical to the native provider.
$functions =& $core;
$includes =& $core_headers;
foreach ($types as $type) {
	$small = Llvm_String_Abi::small_scalar($type);
	$payload = $type instanceof carrier_type_definition ? carrier_write_payload($type, flavor::php) : $type;
	if ($small || ($type instanceof carrier_type_definition && $payload !== null)) {
		foreach (update_operator::cases() as $op) {
			if (!$payload->supports_update($op)) continue;
			$cpp = $type->cpp_type();
			$symbol = 'scpp_llvm_update_' . Llvm_String_Abi::type_id($type) . '_' . $op->name;
			$expr = $type->lower_cpp_update($op, '(*v)', false);
			$functions[] = "extern \"C\" void $symbol($cpp* v) { $expr; }\n";
			if ($type instanceof carrier_type_definition && $payload === type_int64::instance()) {
				foreach (['pre' => false, 'post' => true] as $suffix => $postfix) {
					$expr = $type->lower_cpp_update($op, '(*v)', $postfix, true);
					$functions[] = "extern \"C\" void* {$symbol}_$suffix(llvm_string_frame* frame, $cpp* v) { return frame->own($expr); }\n";
				}
			}
		}
	}
	if (!$small && Llvm_String_Abi::numeric_ir($type) === null) continue;
	$cpp = $type->cpp_type();
	if ($small) {
		$id = Llvm_String_Abi::type_id($type);
		foreach ([unary_operator::negative, unary_operator::bit_not] as $operator) {
			try {
				$expr = $type->lower_cpp_unary($operator, '(*v)');
			} catch (\LogicException) {
				continue;
			}
			$functions[] = "extern \"C\" void* scpp_llvm_unary_{$id}_{$operator->name}(llvm_string_frame* frame, const $cpp* v) { return frame->own(static_cast<$cpp>($expr)); }\n";
		}

	}
	$signature = $small ? "const $cpp* a, const $cpp* b" : "$cpp a, $cpp b";
	foreach (Llvm_String_Abi::numeric_operators() as $operator) {
		$result = $type->binary_result($operator, $type);
		if ($result === null) continue;
		foreach ($type->binary_headers($operator) as $header) $includes[$header] = true;
		$name = 'scpp_llvm_numeric_' . Llvm_String_Abi::type_id($type) . '_' . $operator->name;
		$expr = $type->lower_cpp_binary($operator, $small ? '(*a)' : 'a', $small ? '(*b)' : 'b', $type);
		$functions[] = "extern \"C\" void* $name(llvm_string_frame* frame, $signature) { return frame->own(static_cast<" . $result->cpp_type() . ">($expr)); }\n";
	}
}
foreach ($types as $carrier) {
	$prefix = Native_Layout::carrier($carrier);
	if ($prefix === null) continue;
	$cpp = $carrier->cpp_type();
	$short = substr($cpp, strrpos($cpp, ':') + 1);
	$payload = $carrier->payload_type;
	$read = $carrier->lower_cpp_extract('(*src)');
	$present = $carrier->lower_cpp_presence('(*src)');
	$word = $payload === type_int64::instance() || $payload === type_bool::instance();
	if ($carrier->family === 'nullable') {
		$input = $word ? 'int64_t value' : ($payload === type_float64::instance() ? 'double value' : 'const scpp::string* value');
		$arg = $payload === type_string::instance() ? '*value' : ($payload === type_bool::instance() ? '(value != 0)' : 'value');
		$functions[] = "extern \"C\" void fresh_{$prefix}_wrap(void* dst, $input) { new (dst) $cpp($arg); }\n";
	}
	if ($prefix === 'nullable_bool') $functions[] = "extern \"C\" bool fresh_nullable_bool_matches(const $cpp* src, int64_t value) { return $present && $read == (value != 0); }\n";
	$get = $payload === type_float64::instance() ? "double fresh_{$prefix}_get(const $cpp* src) { return $read; }" : ($word ? "int64_t fresh_{$prefix}_get(const $cpp* src) { return $read; }"
		: "void fresh_{$prefix}_get(void* dst, const $cpp* src) { new (dst) " . $payload->cpp_type() . "($read); }");
	$functions[] = "static_assert(sizeof($cpp) == 8 && alignof($cpp) <= 8);\n"
		. "extern \"C\" void fresh_{$prefix}_default(void* dst) noexcept { new (dst) $cpp(); }\n"
		. "extern \"C\" void fresh_{$prefix}_copy(void* dst, const $cpp* src) { new (dst) $cpp(*src); }\n"
		. "extern \"C\" void fresh_{$prefix}_replace($cpp* dst, $cpp* src) noexcept { *dst = static_cast<$cpp&&>(*src); }\n"
		. "extern \"C\" void fresh_{$prefix}_return(void* dst, $cpp* src) noexcept { new (dst) $cpp(static_cast<$cpp&&>(*src)); src->~$short(); }\n"
		. "extern \"C\" void fresh_{$prefix}_drop($cpp* src) noexcept { src->~$short(); }\n"
		. "extern \"C\" bool fresh_{$prefix}_present(const $cpp* src) { return $present; }\n"
		. "extern \"C\" $get\n";
}
foreach (Llvm_String_Abi::indexed_collections() as $vector) {
	$prefix = Native_Layout::collection($vector);
	if ($vector instanceof hash_type_definition && $vector instanceof keyed_initializer_type
		&& in_array($vector->key_type, [type_int64::instance(), type_string::instance()], true)
		&& in_array($vector->write_type(), [type_int64::instance(), type_string::instance()], true)) {
		$binding = $vector->keyed_initialization();
		$entry = $binding->element;
		$cpp = $vector->cpp_type();
		$text_key = $vector->key_type === type_string::instance();
		$text_value = $vector->write_type() === type_string::instance();
		$key = $text_key ? 'scpp::string* key' : 'int64_t key';
		$input = $text_value ? 'scpp::string* value' : 'int64_t value';
		$k = $text_key ? 'static_cast<scpp::string&&>(*key)' : 'key';
		$v = $text_value ? 'static_cast<scpp::string&&>(*value)' : 'value';
		$functions[] = "extern \"C\" void fresh_{$prefix}_input_init($entry** data, int64_t n) { *data = new {$entry}[n]{}; }\n"
			. "extern \"C\" void fresh_{$prefix}_input_entry($entry** data, int64_t i, $key, $input) { (*data)[i] = { $k, $v }; }\n"
			. "extern \"C\" void fresh_{$prefix}_input_finish(void* dst, $entry** data, int64_t n) { new (dst) $cpp($binding->factory(*data, n)); }\n"
			. "extern \"C\" void fresh_{$prefix}_input_drop($entry** data) noexcept { delete[] *data; }\n";
	}
	if ($vector instanceof hash_type_definition && !in_array($prefix, ['hash_string_string','hash_int64_string','hash_string_int64'], true)) continue;
	if ($prefix === null) continue;
	$cpp = $vector->cpp_type();
	$size = $vector instanceof hash_type_definition ? 8 : 24;
	$functions[] = "static_assert(sizeof($cpp) == $size && alignof($cpp) <= 8);\n"
		. "extern \"C\" void fresh_{$prefix}_default(void* dst) noexcept { new (dst) $cpp(); }\n"
		. "extern \"C\" void fresh_{$prefix}_copy(void* dst, const $cpp* src) { new (dst) $cpp(*src); }\n"
		. "extern \"C\" void fresh_{$prefix}_replace($cpp* dst, $cpp* src) noexcept { *dst = static_cast<$cpp&&>(*src); }\n"
		. "extern \"C\" void fresh_{$prefix}_return(void* dst, $cpp* src) noexcept { new (dst) $cpp(static_cast<$cpp&&>(*src)); src->~$prefix(); }\n"
		. "extern \"C\" void fresh_{$prefix}_drop($cpp* src) noexcept { src->~$prefix(); }\n";
	if ($vector instanceof hash_type_definition) {
		$word = $vector->write_type() === type_int64::instance();
		$key = $vector->key_type === type_string::instance() ? 'const scpp::string* key' : 'int64_t key';
		$k = $vector->key_type === type_string::instance() ? '*key' : 'key';
		$get = $word ? "int64_t fresh_{$prefix}_at(const $cpp* src, $key) { return src->at($k); }"
			: "void fresh_{$prefix}_at(void* dst, const $cpp* src, $key) { new (dst) scpp::string(src->at($k)); }";
		$input = $word ? 'int64_t value' : 'const scpp::string* value';
		$arg = $word ? 'value' : '*value';
		$functions[] = "extern \"C\" $get\n"
			. "extern \"C\" void fresh_{$prefix}_set($cpp* src, $key, $input) { src->set($k,$arg); }\n"
			. "extern \"C\" int64_t fresh_{$prefix}_has(const $cpp* src, $key) { return src->has($k); }\n"
			. "extern \"C\" int64_t fresh_{$prefix}_remove($cpp* src, $key) { return src->remove($k); }\n"
			. "extern \"C\" int64_t fresh_{$prefix}_size(const $cpp* src) { return src->size(); }\n"
			. "extern \"C\" int64_t fresh_{$prefix}_empty(const $cpp* src) { return src->empty(); }\n";
		continue;
	}
	$text_element = $vector->write_type() === type_string::instance();
	$scalar = $vector->write_type() === type_float64::instance() ? 'double' : 'int64_t';
	$input = $text_element ? 'const scpp::string* value' : "$scalar value";
	$boolean = $vector->write_type() === type_bool::instance();
	$value = $text_element ? '*value' : ($boolean ? '(value != 0)' : 'value');
	$read = $vector->lower_cpp_element_read('(*src)', 'i');
	$get = $text_element ? "void fresh_{$prefix}_at(void* dst, const $cpp* src, int64_t i) { new (dst) scpp::string($read); }"
		: "$scalar fresh_{$prefix}_at(const $cpp* src, int64_t i) { return $read; }";
	$present = $vector->lower_cpp_entry_presence('(*src)', 'i');
	$functions[] = "extern \"C\" void fresh_{$prefix}_check_index($cpp* src, int64_t i) { (void)($present); }\n";
	$append = $vector->lower_cpp_append_value('(*dst)', $value);
	$set = $vector->lower_cpp_write('(*dst)', 'i', $value);
	$element = $vector->write_type()->cpp_type();
	if (!$boolean) {
		$functions[] = "extern \"C\" bool fresh_{$prefix}_advance(const $cpp*, int64_t* pos, int64_t limit, int64_t* key) { if (*pos >= limit) return false; *key = (*pos)++; return true; }\n";
		$functions[] = "extern \"C\" $element* fresh_{$prefix}_slot($cpp* src, int64_t i) { return &src->iteration_reference(i); }\n";
	}
	foreach ([false, true] as $keyed) {
		$key_param = $keyed ? 'int64_t* key, ' : '';
		$key_arg = $keyed ? '*key, ' : '';
		$op = $keyed ? 'key_next' : 'next';
		$out = $boolean ? 'int64_t' : $element;
		$body = $boolean ? "bool item; if (!src->iteration_next(*pos, limit, {$key_arg}item)) return false; *v = item; return true;"
			: "return src->iteration_next(*pos, limit, {$key_arg}*v);";
		$functions[] = "extern \"C\" bool fresh_{$prefix}_$op(const $cpp* src, int64_t* pos, int64_t limit, {$key_param}$out* v) { $body }\n";
	}
	$functions[] = "extern \"C\" $get\n"
		. "extern \"C\" void fresh_{$prefix}_append($cpp* dst, $input) { $append; }\n"
		. "extern \"C\" void fresh_{$prefix}_set($cpp* dst, int64_t i, $input) { $set; }\n"
		. "extern \"C\" int64_t fresh_{$prefix}_size(const $cpp* src) { return src->size(); }\n"
		. "extern \"C\" int64_t fresh_{$prefix}_empty(const $cpp* src) { return src->empty(); }\n";
}
$string = type_string::instance();
foreach ([binary_operator::add, binary_operator::concatenate, binary_operator::equal, binary_operator::not_equal,
	binary_operator::identical, binary_operator::not_identical, binary_operator::less, binary_operator::greater,
	binary_operator::less_equal, binary_operator::greater_equal, binary_operator::compare] as $operator) {
	$expr = $string->lower_cpp_binary($operator, '(*a)', '(*b)', $string);
	$functions[] = "extern \"C\" void* scpp_llvm_str_{$operator->name}(llvm_string_frame* frame, const scpp::string* a, const scpp::string* b) { return frame->own($expr); }\n";
}
$text = "#include \"string_frame.hpp\"\n#include \"llvm_collection_field.hpp\"\n#include \"llvm_take_slot.hpp\"\n";
if (defined(type_registry::class . '::MT_JOIN_COLLECT')) {
	$text .= "#include <span>\n#include <scpp/mt_segments.hpp>\n";
	$collect = type_registry::MT_JOIN_COLLECT;
	$functions[] = "extern \"C\" void* scpp_llvm_join_results(llvm_string_frame* frame, const scpp::mt::job* data, size_t size) { std::span jobs(data, size); return frame->own([&](){ $collect }()); }\n";
}
foreach (array_keys($includes) as $header) $text .= "#include <$header>\n";
if (($argv[4] ?? '') !== '') {
	$prefix = "#include \"string_frame.hpp\"\n#include \"llvm_collection_field.hpp\"\n#include \"llvm_take_slot.hpp\"\n";
	foreach (array_keys($json_headers) as $header) $prefix .= "#include <$header>\n";
	Cpp_Publication::write($argv[4], $prefix . implode('', $json));
}
if (($argv[5] ?? '') !== '') {
	$prefix = "#include \"string_frame.hpp\"\n";
	foreach (array_keys($regex_headers) as $header) $prefix .= "#include <$header>\n";
	Cpp_Publication::write($argv[5], $prefix . implode('', $regex));
}
if (($argv[6] ?? '') !== '') {
	foreach ($datetime as $group => $bridges) {
		$prefix = "#include \"string_frame.hpp\"\n";
		foreach (array_keys($datetime_headers[$group]) as $header) $prefix .= "#include <$header>\n";
		Cpp_Publication::write($argv[6] . '/' . $group . '.cpp', $prefix . implode('', $bridges));
	}
}
foreach (Llvm_String_Abi::RESOURCE_PROVIDERS as $provider) {
	$path = $provider === 'filesystem' ? ($argv[3] ?? '') : $argv[8] . '/' . $provider . '.cpp';
	if ($path === '' || ($provider !== 'filesystem' && !isset($catalog['resource_modules'][$provider]))) continue;
	$prefix = "#include \"string_frame.hpp\"\n#include \"llvm_take_slot.hpp\"\n#include \"llvm_collection_field.hpp\"\n";
	foreach (array_keys($provider_headers[$provider]) as $header) $prefix .= "#include <$header>\n";
	Cpp_Publication::write($path, $prefix . implode('', $providers[$provider]));
}
$nested_files = $nested->files();
$nested_includes = '';
foreach (array_keys($nested_files) as $path) $nested_includes .= '#include "' . basename($path) . '"' . "\n";
$text .= Cpp_Emitter::inline_headers($nested_includes, $nested_files);
Cpp_Publication::write($argv[1], $text . implode('', $adapters->files()) . implode('', $functions));

// Changes to any loaded compiler recipe must regenerate the runtime bridge, even
// when the API publication still contains the same function signatures.
$escape = static fn(string $path): string => strtr($path, [' ' => '\\ ', '#' => '\\#', '$' => '$$']);
$inputs = array_map($escape, get_included_files());
Cpp_Publication::write($argv[2], $escape($argv[1]) . ': ' . implode(' ', $inputs) . "\n");
