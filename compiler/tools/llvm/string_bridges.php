<?php

declare(strict_types=1);
namespace scpp\compiler;
require_once __DIR__ . '/../../boot.php';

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
		if (!$type instanceof type_void) $types[$type->name] = $type;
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
		$returns = $result instanceof type_void ? 'void' : 'void*';
		if (!$result instanceof type_void) $expression = 'return frame->own(' . $expression . ')';
		$signature = implode(', ', ['llvm_string_frame* frame', ...$params]);
		$functions[$name] = "extern \"C\" $returns $name($signature) { (void)frame; $expression; }\n";
	}
}

$functions = $includes = $types = [];
$filesystem = [];
foreach (Llvm_String_Abi::bindings() as $binding) {
	if ($binding->required_module === 'runtime-filesystem') string_bridges($binding, $includes, $filesystem, $types);
	else string_bridges($binding, $includes, $functions, $types);
}
// Scalar and byte operations use the same published type spelling and conversion policy as the C++ backend.
foreach ([type_string::instance(), type_int64::instance(), type_uint8::instance(), type_float64::instance(),
	type_bool::instance(), type_null::instance()] as $type) $types[$type->name] = $type;
foreach (array_keys(type_registry::INTEGER_OWNER_HEADERS) as $name) {
	$payload = type_registry::resolve($name);
	$weak = integer_owner_type::resolve('weak', $payload);
	$types[$weak->name] = $weak;
	$shared = integer_owner_type::resolve('shared', $payload)->cpp_type();
	$cpp = $weak->cpp_type();
	$functions[] = "extern \"C\" void* scpp_llvm_weak_$name(llvm_string_frame* frame, const $shared* v) { return frame->own($cpp(*v)); }\n";
	$functions[] = "extern \"C\" void* scpp_llvm_lock_$name(llvm_string_frame* frame, const $cpp* v) { return frame->own(v->lock()); }\n";
}
$adapters = new Cpp_Adapters('');
$site = (new Source_Frontend())->collect(new source_file('string-abi.phs', '$v int=0; return $v;', flavor::php));
[$local, $return] = $site->main()->body()->statements;
$read = $return->value;
foreach ($types as $name => $type) {
	$cpp = $type->cpp_type();
	$id = Llvm_String_Abi::type_id($type);
	$local->reset_preparation();
	$local->settle_type($type, null);
	$read->reset_preparation();
	$read->settle_local($local);
	if ($type instanceof integer_owner_type || $type === type_string::instance()) {
		$select = $type instanceof integer_owner_type && $type->family === 'unique' ? 'std::move(*body(&callee, args))' : '*body(&callee, args)';
		$functions[] = "extern \"C\" void* scpp_llvm_call_result_$id(llvm_string_frame* frame, $cpp* (*body)(llvm_string_frame*, void*), void* args) { llvm_string_frame callee; return frame->own($select); }\n";
		if ($type instanceof integer_owner_type) $functions[] = "extern \"C\" void* scpp_llvm_empty_$id(llvm_string_frame* frame) { return frame->own($cpp{}); }\n";
	}
	if ($type === type_string::instance() || $type instanceof integer_owner_type || $type instanceof vector_type_definition || $type instanceof hash_type_definition) {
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
		if ($type instanceof appendable_collection_type || $type instanceof vector_type_definition) {
			$element = $type->write_type()->cpp_type();
			$expr = $type->lower_cpp_append_value('(*d)', '(*v)');
			$functions[] = "extern \"C\" void scpp_llvm_push_$id($cpp* d, const $element* v) { $expr; }\n";
		}
		if ($type instanceof boxed_type_definition) {
			foreach ([type_int64::instance(), type_string::instance()] as $key_type) {
				$key = $type->lower_cpp_key($read, '(*k)');
				$expr = $type->lower_cpp_write('(*d)', $key, '(*v)');
				$suffix = Llvm_String_Abi::type_id($key_type);
				$functions[] = "extern \"C\" void scpp_llvm_set_{$id}_$suffix($cpp* d, const " . $key_type->cpp_type()
					. "* k, const $cpp* v) { $expr; }\n";
			}
		}
		if ($type instanceof hash_type_definition || $type instanceof vector_type_definition) {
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
			foreach ([collection_cardinality::count, collection_cardinality::empty] as $op) {
				$expr = $type->lower_cpp_cardinality($op, '(*d)');
				$functions[] = "extern \"C\" void* scpp_llvm_cardinality_{$op->name}_$id(llvm_string_frame* frame, const $cpp* d) { return frame->own($expr); }\n";
			}
			$expr = $type->lower_cpp_write('(*d)', '(*k)', '(*v)');
			$functions[] = "extern \"C\" void scpp_llvm_set_$id($cpp* d, const $key* k, const $element* v) { $expr; }\n";
		}
	}
	if ($type instanceof presence_test_type) {
		$expr = $type->lower_cpp_presence('(*v)');
		$functions[] = "extern \"C\" void* scpp_llvm_present_$id(llvm_string_frame* frame, const $cpp* v) { return frame->own(bool($expr)); }\n";
	}
	if ($type->supports_scalar_condition() || ($type instanceof carrier_type_definition && $type->payload_type->supports_scalar_condition())) {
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
				if (isset($functions[$symbol])) continue;
				$expr = $dest->lower_cpp_conversion($conversion, '(*v)', $read, $type, $adapters);
				foreach ($dest->conversion_headers($conversion) as $header) $includes[$header] = true;
				$out = $dest->cpp_type();
				$functions[$symbol] = "extern \"C\" void* $symbol(llvm_string_frame* frame, const $cpp* v) { (void)v; return frame->own(static_cast<$out>($expr)); }\n";
			}
		}
	}
}
// A failed search is observable without extracting its payload. The C++ type
// owns the comparison of the two states as well as comparison of present bytes.
foreach ($types as $left) foreach ($types as $right) {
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
		$key = Llvm_String_Abi::peer($left, $right, $operator);
		$functions[] = 'extern "C" void* ' . $key . '(llvm_string_frame* frame, const ' . $left->cpp_type()
			. '* a, const ' . $right->cpp_type() . "* b) { (void)a; (void)b; return frame->own(bool($expr)); }\n";
	}
}
$string = type_string::instance();
foreach ([binary_operator::add, binary_operator::concatenate, binary_operator::equal, binary_operator::not_equal,
	binary_operator::identical, binary_operator::not_identical, binary_operator::less, binary_operator::greater,
	binary_operator::less_equal, binary_operator::greater_equal, binary_operator::compare] as $operator) {
	$expr = $string->lower_cpp_binary($operator, '(*a)', '(*b)', $string);
	$functions[] = "extern \"C\" void* scpp_llvm_str_{$operator->name}(llvm_string_frame* frame, const scpp::string* a, const scpp::string* b) { return frame->own($expr); }\n";
}
$text = "#include \"string_frame.hpp\"\n#include \"llvm_collection_field.hpp\"\n";
foreach (array_keys($includes) as $header) $text .= "#include <$header>\n";
if (isset($argv[3])) Cpp_Publication::write($argv[3], $text . implode('', $filesystem));
Cpp_Publication::write($argv[1], $text . implode('', $adapters->files()) . implode('', $functions));

// Changes to any loaded compiler recipe must regenerate the runtime bridge, even
// when the API publication still contains the same function signatures.
$escape = static fn(string $path): string => strtr($path, [' ' => '\\ ', '#' => '\\#', '$' => '$$']);
$inputs = array_map($escape, get_included_files());
Cpp_Publication::write($argv[2], $escape($argv[1]) . ': ' . implode(' ', $inputs) . "\n");
