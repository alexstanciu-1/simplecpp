<?php
declare(strict_types=1);
namespace scpp\compiler;

/** Publish one physical entry per supported signature. The consuming program never supplies recipes. */
final class Independent_Operations
{
    /** @var array<string,lowered_runtime_call|Llvm_Field_Adapter> */
    private array $calls = [];
    /** @var array<string,type_definition> */
    private array $types = [];

    private function add(lowered_runtime_call $call): void
    {
        $key = Fixed_Operations::runtime_symbol($call);
        if (isset($this->calls[$key])) {
            $old = $this->calls[$key];
            if ($old->operation !== $call->operation || $old->policy_argument !== $call->policy_argument
                || $old->adapter?->lambda !== $call->adapter?->lambda) {
                throw new \LogicException('Ambiguous SDK service ' . json_encode(Fixed_Operations::service($call)));
            }
        }
        $this->calls[$key] = $call;
    }

    private static function slot(type_definition $type): string
    {
        return $type->scalar_kind() !== null && $type->scalar_kind() !== value_kind::string
            && ($type->integer_fits_int64() || in_array($type->scalar_kind(), [value_kind::boolean, value_kind::floating], true))
            ? 'i64' : Scalar_Function_Lowering::native_value_name($type);
    }

    private function storage(type_definition $type): void
    {
        $name = self::slot($type);
        if (isset($this->types[$name]) || $name === 'i64' || $name === 'string') return;
        $this->types[$name] = $type;
        $header = $type->cpp_headers()[0];
        $slot = new scalar_place('slot', $name);
        if (isset(lowered_layout::NATIVE_FIELDS[$name])) {
            $this->calls["scpp_{$name}_default_field"] = new lowered_runtime_call("scpp::$name", $header, [], $slot, native_access::construct);
            foreach (['acquire','stage','deliver'] as $op) $this->calls["scpp_{$name}_slot_$op"] = new Llvm_Field_Adapter($name, $op);
            if (isset(type_registry::NATIVE_STORAGE[$name])) $this->calls["g_buffer_$name"] = new Llvm_Field_Adapter($name, 'range');
        }
        if ($type instanceof carrier_type_definition) {
            $payload = $type->payload_type;
            if ($type->family === 'result' && $payload->scalar_kind() === value_kind::boolean) {
                $conversion = value_conversion::EXTRACT | value_conversion::identity;
                $recipes = [
                    new cpp_inline_adapter('truth', [new cpp_adapter_parameter($type, 'value', cpp_adapter_mode::const_reference)],
                        $payload, 'return ' . $payload->lower_cpp_condition('value.checked_ref()') . ';', false, headers: $type->condition_headers(), variant: 'checked'),
                    new cpp_inline_adapter('convert_carrier', [new cpp_adapter_parameter($type, 'input', cpp_adapter_mode::const_reference)],
                        $payload, 'return ' . $payload->lower_cpp_conversion($conversion, 'input', null, $type) . ';', false,
                        headers: [...$type->cpp_headers(), ...$payload->conversion_headers($conversion)], variant: (string)$conversion),
                ];
                foreach ($recipes as $recipe) $this->add(new lowered_runtime_call($recipe->pattern, $header,
                    [new lowered_runtime_argument($name, $slot)], new scalar_place('out'), adapter: new lowered_native_adapter($recipe)));
            }
            $success = $type->family !== 'nullable';
            $recipe = Native_Carrier_Recipes::presence($type, $success);
            $this->add(new lowered_runtime_call($recipe->pattern, $recipe->headers[0],
                [new lowered_runtime_argument($success ? 'native_result' : $name, $slot)], new scalar_place('out'),
                adapter: new lowered_native_adapter($recipe)));
        }
        if (!in_array($name, ['result_string','exception'], true)) {
            $this->add(new lowered_runtime_call("scpp::$name", $header, [], $slot, native_access::construct));
        }
    }

    /** Resolve core services against the same publication that rendered the SDK headers. */
    private function scalar_services(string $dir): void
    {
        [$plan, $metadata] = sdk_runtime_plan(dirname(__DIR__, 2));
        $keys = ['func:string_byte_from_int'];
        foreach ($plan['string_functions'] as $binding) {
            foreach ($binding['adapters'] ?? [] as $flavor => $entry) {
                if (!is_file("$dir/" . $entry['header'])) continue;
                $keys[] = $flavor . ($flavor === 'php' ? ':func:' : ':string:') . $entry['name'];
            }
        }
        foreach ($plan['text_helpers'] as $name => $helper) {
            if (in_array($helper['header'], [...Sdk_Text::HEADERS, 'scpp/str/string_byte_slice.hpp'], true)) $keys[] = "general:func:$name";
        }
        $this->bind($keys);
        $text = type_string::instance();
        $integer = type_registry::integer();
        $in = new lowered_runtime_argument('string', new scalar_place('src', 'string'));
        $this->recipe(new cpp_inline_adapter('truth', [new cpp_adapter_parameter($text, 'value', cpp_adapter_mode::const_reference)],
            type_bool::instance(), 'return ' . $text->lower_cpp_condition('value') . ';', false, headers: $text->condition_headers()), [$in], 'i64');
        $this->recipe(new cpp_inline_adapter('from_string', [new cpp_adapter_parameter($text, 'input', cpp_adapter_mode::const_reference)],
            $integer, 'return ' . $integer->lower_cpp_conversion(value_conversion::decimal_text, 'input', source_type: $text) . ';',
            false, headers: $integer->conversion_headers(value_conversion::decimal_text)), [$in], 'i64');
        foreach ([type_null::instance(), type_float64::instance()] as $type) {
            $floating = $type->scalar_kind() === value_kind::floating;
            $conversion = $floating ? value_conversion::format_float64 : value_conversion::format_null_t;
            $arguments = $floating ? [new lowered_runtime_argument('float64_bits', 0)] : [];
            $parameters = $floating ? [new cpp_adapter_parameter($type, 'input', cpp_adapter_mode::value)] : [];
            $operand = $floating ? 'input' : 'nullptr';
            $this->recipe(new cpp_inline_adapter('convert_text', $parameters, $text,
                'return ' . $text->lower_cpp_conversion($conversion, $operand, source_type: $type) . ';',
                false, headers: [...$text->cpp_headers(), ...$type->cpp_headers(), ...$text->conversion_headers($conversion)], variant: (string)$conversion), $arguments, 'string');
            $symbol = $metadata->compiler->php_scalar_output->{$type->name};
            $parameters = $floating ? [new cpp_adapter_parameter($type, 'value', cpp_adapter_mode::value)] : [];
            $operand = $floating ? 'value' : 'nullptr';
            $this->recipe(new cpp_inline_adapter($type->name . '_output', $parameters, type_void::instance(),
                "scpp::$symbol($operand);", false, headers: $type->output_headers()), $arguments, null);
        }
        foreach ([$integer, type_float64::instance()] as $type) {
            $kind = $type === $integer ? 'int' : 'float64_bits';
            foreach (binary_operator::cases() as $op) {
                if (!in_array($type->numeric_execution_strategy($op), [numeric_execution::native_floating, numeric_execution::native_word], true)) continue;
                // Native comparisons and the three direct IEEE operations do not need a bridge.
                if (in_array($op, [binary_operator::compare, binary_operator::add, binary_operator::subtract, binary_operator::multiply], true)) continue;
                $result = $type->binary_result($op, $type);
                if (!$result) continue;
                $expression = $type->lower_cpp_binary($op, 'left', 'right', $type);
                $arg = new lowered_runtime_argument($kind, 0);
                foreach (['scalar_compound','numeric_arithmetic'] as $pattern) {
                    $this->recipe(new cpp_inline_adapter($pattern, [
                        new cpp_adapter_parameter($type, 'left', cpp_adapter_mode::value),
                        new cpp_adapter_parameter($type, 'right', cpp_adapter_mode::value),
                    ], $result, "return $expression;", false, headers: $type->binary_headers($op), variant: $pattern === 'scalar_compound' ? $op->name . '/' . value_conversion::identity : $op->name), [$arg, $arg], 'i64',
                        $result->scalar_kind() === value_kind::floating);
                }
            }
        }
    }

    /** @param list<lowered_runtime_argument> $args */
    private function recipe(cpp_inline_adapter $adapter, array $args, ?string $out, bool $float = false): void
    {
        $this->add(new lowered_runtime_call($adapter->pattern, $adapter->headers[0] ?? $adapter->parameters[0]->type->cpp_headers()[0],
            $args, $out === null ? null : new scalar_place('out', $out), adapter: new lowered_native_adapter($adapter), float_result_bits: $float));
    }

    private function operation(runtime_function $fn, int $arity): void
    {
        $args = [];
        foreach (array_slice($fn->parameters, 0, $arity) as $i => $type) {
            if ($type instanceof callback_type_definition) {
                if ($type->result !== type_bool::instance() || $type->inputs !== [type_registry::integer()]) return;
                $args[] = new lowered_runtime_argument('byte_predicate', new scalar_place('predicate', 'function'));
                continue;
            }
            $name = self::slot($type);
            if ($name === 'i64') {
                if ($fn->is_reference($i)) {
                    if ($type !== type_registry::integer()) return;
                    $args[] = new lowered_runtime_argument('int_ref', new scalar_place('input'));
                    continue;
                }
                $args[] = new lowered_runtime_argument($type->scalar_kind() === value_kind::floating
                    ? 'float64_bits' : lowered_runtime_argument::word_kind($type, $fn, $i), 0);
            } else {
                if ($type instanceof carrier_type_definition) {
                    $input = (new lowered_carrier_descriptor($type))->native_input;
                    if (!$input) $this->storage($type);
                    $name = $input ?? $name;
                } elseif ($name !== 'string' && !isset(type_registry::MODULE_VALUE_HEADERS[$name])
                    && !isset(type_registry::BOXED_STORAGE[$name])) return;
                $kind = Scalar_Function_Lowering::native_parameter_kind($type, $fn, $i, $name);
                $args[] = new lowered_runtime_argument($kind, new scalar_place('input', $name));
            }
        }
        $result = $fn->return_type_def();
        $out = null;
        if ($result !== type_void::instance()) {
            $name = self::slot($result);
            if ($result instanceof carrier_type_definition) {
                if ($result->payload_type instanceof dense_storage_type || $result->payload_type instanceof hash_type_definition) return;
                $split = (new lowered_carrier_descriptor($result))->split();
                if (in_array($split, ['ir_nullable_int64','ir_nullable_bool_t','ir_false_int64'], true)) $name = $split;
                else $this->storage($result);
            } elseif (!in_array($name, ['string','i64'], true) && !isset(type_registry::MODULE_VALUE_HEADERS[$name])) return;
            $out = new scalar_place('out', $name);
        }
        $this->add(new lowered_runtime_call(ltrim($fn->symbol, ':'), $fn->header, $args, $out,
            $fn->receiver_method ? native_access::method : native_access::function_call,
            float_result_bits: $result->scalar_kind() === value_kind::floating,
            policy_argument: $arity === count($fn->parameters) ? $fn->full_arity_argument : null, binding: $fn));
    }

    /** @param string[] $keys */
    public function bind(array $keys): void
    {
        foreach ($keys as $key) {
            if (str_starts_with($key, 'overload:')) {
                [$fn, $arity] = runtime_overloads::published_variant($key);
                $this->operation($fn, $arity);
            } else {
                $fn = runtime_functions::resolve($key);
                if ($fn instanceof runtime_overloads) {
                    foreach ($fn->by_arity as $arity => $members) foreach ($members as $member) $this->operation($member, $arity);
                    foreach ($fn->fixed as $arity => $member) $this->operation($member, $arity);
                    continue;
                }
                if (!$fn instanceof runtime_function) continue;
                for ($arity = $fn->required_parameters; $arity <= count($fn->parameters); ++$arity) $this->operation($fn, $arity);
            }
        }
    }

    /** @param string[] $fields */
    public function fields(type_definition $owner, array $fields): void
    {
        $this->storage($owner);
        foreach ($fields as $field) {
            $kind = self::slot($owner->runtime_field($field));
            $this->add(new lowered_runtime_call($field, $owner->cpp_headers()[0],
                [new lowered_runtime_argument($owner->name, new scalar_place('input', $owner->name))],
                new scalar_place('out', $kind), $owner instanceof runtime_field_getters ? native_access::method : native_access::field));
        }
    }

    /** @param array<string,array> $modules @param string[] $flags @return array<string,array> */
    public static function publish(string $dir, array $modules, array $flags): array
    {
        $core = new self();
        if (is_file("$dir/scpp/boxed.hpp")) foreach (sdk_box_operations() as $call) $core->add($call);
        $core->scalar_services($dir);
        $core->storage(type_registry::specialize('result', type_string::instance()));
        $groups = ['core'=>$core];
        foreach ($modules as $alias => $profile) {
            if (!in_array($alias, ['filesystem', 'datetime', 'numeric', 'io', 'json'], true)) continue;
            $group = $groups[$alias] = new self();
            // The collections ABI already publishes projections and callbacks separately.
            foreach (array_keys($profile) as $key) {
                if (!str_starts_with($key, 'general:func:') && !str_starts_with($key, 'overload:')) continue;
                if (!Sdk_Modules::projected($key)) $group->bind([$key]);
            }
            if ($alias === 'json') {
                foreach (['json_node','json_document'] as $name) $group->storage(type_registry::resolve($name));
                $group->fields(type_registry::resolve('json_parse_error'), ['category','message','byte_offset']);
            }
            if ($alias === 'io') $group->storage(type_registry::resolve('file_stream'));
        }
        // An archive member pulled for a common carrier must not pull in a sibling module.
        foreach ($groups as $group) {
            foreach ($group->types as $type) {
                if ($type instanceof carrier_type_definition && $type->payload_type->scalar_kind() !== null) $core->storage($type);
            }
        }
        $published = $objects = [];
        foreach ($groups as $alias => $group) {
            $calls = array_diff_key($group->calls, $published);
            if (!$calls) continue;
            $code = Scalar_Llvm::runtime_adapters($calls);
            $file = "private_$alias";
            Library_Build::write("$dir/$file.cpp", $code);
            sdk_llvm_command($dir, ['clang++', ...$flags, '-c', "$file.cpp", '-o', "$file.o"]);
            $objects[] = "$file.o";
            foreach ($calls as $name=>$op) {
                $published[$name] = str_starts_with($name, 'scpp_runtime_')
                    ? [$alias, Fixed_Operations::service($op)] : [$alias];
            }
        }
        sdk_llvm_command($dir, ['clang++', ...$flags, '-c', __DIR__ . '/independent.cpp', '-o', 'independent.o']);
        sdk_llvm_command($dir, ['clang++', ...$flags, '-c', __DIR__ . '/enum_cases.cpp', '-o', 'enum_cases.o']);
        $objects[] = 'enum_cases.o';
        if (is_file("$dir/scpp/encoder.hpp")) {
            if (is_file("$dir/scpp/boxed.hpp")) $flags[] = '-DSCPP_SDK_BOXED';
            $units = ['structural_writer'];
            if (is_file("$dir/scpp/boxed.hpp")) $units[] = 'boxed_operations';
            if (isset($modules['json']['structural:general:func:json_decode_as'])) $units[] = 'structural_reader';
            if (isset($modules['json']['structural:general:func:json_encode'])) $units[] = 'structural_json';
            foreach ($units as $unit) {
                sdk_llvm_command($dir, ['clang++', ...$flags, '-c', __DIR__ . "/$unit.cpp", '-o', "$unit.o"]);
                $objects[] = "$unit.o";
            }
        }
        $archive = "$dir/independent.a";
        if (is_file($archive)) unlink($archive);
        sdk_llvm_command($dir, ['ar','rcs',$archive,'independent.o',...$objects]);
        $nm = sdk_llvm_command($dir, ['nm','--defined-only','-g',$archive]);
        preg_match_all('/^\w+ [A-Z] (\w+)$/m', $nm, $matches);
        $defined = array_count_values($matches[1]);
        foreach ($published as $symbol=>$_) check(($defined[$symbol] ?? 0) === 1, "Missing independent operation $symbol");
        foreach ($defined as $symbol=>$count) if (str_starts_with($symbol, 'scpp_')) $published[$symbol] ??= ['support'];
        ksort($published);
        return $published;
    }
}
