<?php
declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/carriers.php';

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
        if (isset($this->calls[$key])) self::check_duplicate($key, $this->calls[$key], $call);
        $this->calls[$key] = $call;
    }

    private static function check_duplicate(string $key, lowered_runtime_call|Llvm_Field_Adapter $old,
        lowered_runtime_call|Llvm_Field_Adapter $call): void
    {
        if ($old instanceof Llvm_Field_Adapter || $call instanceof Llvm_Field_Adapter) {
            if ($old == $call) return;
        } elseif ($old->operation === $call->operation && $old->policy_argument === $call->policy_argument
            && $old->adapter?->lambda === $call->adapter?->lambda
            && Fixed_Operations::service($old) === Fixed_Operations::service($call)) return;
        throw new \LogicException("Ambiguous SDK service $key");
    }

    private static function slot(type_definition $type): string
    {
        if ($type instanceof type_uint64) return 'u64';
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
            if ($type->result_protocol()?->has_error_alternative()) {
                $this->error_access($type, $slot);
            }
            if (Scalar_Function_Lowering::native_payload_carrier($type)) {
                $input = self::slot($payload);
                $argument = $input === 'i64'
                    ? new lowered_runtime_argument(Scalar_Function_Lowering::payload_argument($payload), 0)
                    : new lowered_runtime_argument($input, new scalar_place('input', $input));
                $body = $type->lower_cpp_conversion(value_conversion::WRAP | value_conversion::identity, 'input', source_type: $payload);
                $this->recipe(new cpp_inline_adapter("wrap_$name",
                    [new cpp_adapter_parameter($payload, 'input', cpp_adapter_mode::const_reference)],
                    $type, "return $body;", false, headers: $type->cpp_headers()), [$argument], $name);
                foreach ([type_false_sentinel::instance(), type_true_sentinel::instance()] as $sentinel) {
                    if ($type->sentinel_factory($sentinel->state) === null) continue;
                    $body = $type->lower_cpp_conversion(value_conversion::sentinel_carrier, 'input', source_type: $sentinel);
                    $this->recipe(new cpp_inline_adapter("wrap_{$name}_$sentinel->state", [], $type,
                        "return $body;", false, headers: $type->cpp_headers()), [], $name);
                    foreach ([binary_operator::identical, binary_operator::not_identical] as $operator) {
                        $negate = $operator === binary_operator::not_identical ? '!' : '';
                        $parameter = new cpp_adapter_parameter($type, 'carrier', cpp_adapter_mode::const_reference);
                        $this->recipe(new cpp_inline_adapter('carrier_compare', [$parameter], type_bool::instance(),
                            "return {$negate}(carrier).is_$sentinel->state();", false, headers: $type->cpp_headers(),
                            variant: $sentinel->state . '/' . $operator->name),
                            [new lowered_runtime_argument('native_result', $slot)], 'i64');
                    }
                }
            }
            $sentinels = carrier_storage::of($type) === carrier_storage::native_scalar && $type->result_protocol()?->projection->has_sentinel();
            if (($type->family === 'nullable' || $sentinels) && !isset(type_registry::NATIVE_STORAGE[$name])) {
                $this->add(new lowered_runtime_call("scpp::$name", $header,
                    [new lowered_runtime_argument($name, $slot)], $slot, native_access::construct));
            }
            foreach ($sentinels ? [false, true] : [$type->family !== 'nullable'] as $success) {
                $recipe = Native_Carrier_Recipes::presence($type, $success);
                $this->add(new lowered_runtime_call($recipe->pattern, $recipe->headers[0],
                    [new lowered_runtime_argument($success ? 'native_result' : $name, $slot)], new scalar_place('out'),
                    adapter: new lowered_native_adapter($recipe)));
            }
        }
        if (!in_array($name, ['result_string','exception'], true)) {
            $this->add(new lowered_runtime_call("scpp::$name", $header, [], $slot, native_access::construct));
        }
    }

    /** Discarding the observed error still performs the same checked access. */
    private function error_access(?carrier_type_definition $type, scalar_place $slot): void
    {
        foreach ([null, new scalar_place('out', 'exception')] as $out) {
            $this->add(Native_Carrier_Recipes::error($type, $slot, $out));
        }
    }

    /** Publish the carrier identities supplied by the same plan as the SDK headers. */
    private function value_carriers(array $plan, object $metadata, bool $boxed): void
    {
        $error = new scalar_place('error', 'exception');
        $this->error_access(null, $error);
        $this->add(Native_Carrier_Recipes::validate_error($error));
        $texts = [];
        foreach (sdk_value_carriers($plan, $boxed) as $row) {
            $payload = type_registry::resolve(type_registry::scalar_source_spelling($row['payload']));
            $type = type_registry::specialize($row['family'], $payload);
            $descriptor = new lowered_carrier_descriptor($type);
            if ($boxed && lowered_carrier_descriptor::boxed_argument($descriptor->direct)) {
                foreach (array_keys(type_registry::BOXED_STORAGE) as $family) {
                    $box = type_registry::resolve($family);
                    if (!$box->admits_extraction($payload, conversion_context::typed_destination)) continue;
                    $this->recipe($type->cpp_conversion_adapter(value_conversion::boxed_nullable_argument, $box),
                        [new lowered_runtime_argument($family, new scalar_place('box', $family))], $descriptor->direct);
                }
            }
            if ($descriptor->split() !== null) {
                if ($type->result_protocol()?->projection->has_sentinel() && $payload->integer_fits_int64()) {
                    $this->split_conversions($type);
                }
                continue;
            }
            $this->storage($type);
            $name = self::slot($type);
            $slot = new scalar_place('slot', $name);
            $args = [new lowered_runtime_argument($name, $slot)];
            $ref = cpp_adapter_mode::const_reference;
            $this->recipe(Native_Carrier_Recipes::conversion($type, $payload, $ref, value_conversion::EXTRACT | value_conversion::identity),
                $args, self::slot($payload), $payload->scalar_kind() === value_kind::floating);
            if ($type->result_protocol()?->projection->has_sentinel() && ($alternate = $payload->explicit_boolean_conversion()) !== null) {
                $active = Native_Carrier_Recipes::active($type, $payload, [new cpp_adapter_parameter($type, 'input', $ref)], false,
                    value_conversion::EXTRACT | value_conversion::identity, $alternate);
                $this->recipe($active, $args, self::slot($payload), $payload->scalar_kind() === value_kind::floating);
            }
            if ($type->result_protocol()?->has_error_alternative()) {
                $this->recipe(Native_Carrier_Recipes::require_payload($type), $args, null);
                if ($payload instanceof boxed_type_definition) {
                    $this->recipe(Native_Carrier_Recipes::failure($type, $name),
                        [new lowered_runtime_argument('exception', new scalar_place('error', 'exception'))], $name);
                }
            }
            if ($type->can_hold_null_payload()) {
                $bool = type_bool::instance();
                $observation = $type->lower_result_observation(result_observation::null_payload, 'left');
                $left = new cpp_adapter_parameter($type, 'left', $ref);
                foreach ([binary_operator::identical, binary_operator::not_identical] as $operator) {
                    $body = $bool->lower_cpp_binary($operator, $observation, 'true', $bool);
                    $this->recipe(Native_Carrier_Recipes::peer([$left], $type->cpp_headers(), $body, $operator), $args, 'i64');
                }
            }
            if ($payload->scalar_kind() === null) continue;
            foreach ([false, true] as $checked) {
                $this->recipe(Native_Carrier_Recipes::truth($type, $ref, $checked), $args, 'i64');
            }
            $writer = $metadata->compiler->output->{$payload->name}->binding ?? $metadata->compiler->php_scalar_output->{$payload->name};
            $body = $type->output_state('input', "scpp::$writer((input).checked_ref());");
            $this->recipe(new cpp_inline_adapter('tagged_output', [new cpp_adapter_parameter($type, 'input', $ref)],
                type_void::instance(), $body, false, headers: $type->output_headers()), $args, null);
            if ($payload instanceof scoped_byte_read_type) {
                $texts[] = $type;
                $this->recipe(Native_Carrier_Recipes::conversion($type, type_registry::integer(), $ref,
                    value_conversion::EXTRACT | value_conversion::decimal_text), $args, 'i64');
                if ($type->accepts_empty()) $this->optional_bytes($type, $slot, $plan);
            }
        }
        foreach ($texts as $type) $this->text_carrier($type, $texts);
    }

    /** The split payload word carries the normalized boolean on the failed edge. */
    private function split_conversions(carrier_type_definition $type): void
    {
        $mode = cpp_adapter_mode::value;
        $payload = $type->payload_type;
        $bool = type_bool::instance();
        $text = type_string::instance();
        $input = new lowered_runtime_argument('int', 0);
        $flag = new lowered_runtime_argument('bool', 0);
        $parameters = [new cpp_adapter_parameter($bool, 'present', $mode), new cpp_adapter_parameter($payload, 'input', $mode)];
        $this->recipe(Native_Carrier_Recipes::conversion($payload, $text, $mode, value_conversion::format_int64), [$input], 'string');
        $this->recipe(Native_Carrier_Recipes::alternative($text, $text->explicit_boolean_conversion()), [$flag], 'string');
        foreach ([[$text, value_conversion::format_int64], [$bool, value_conversion::integer_boolean]] as [$target, $conversion]) {
            $active = Native_Carrier_Recipes::active($type, $target, $parameters, true, $conversion, $target->explicit_boolean_conversion());
            $this->recipe($active, [$flag, $input], self::slot($target));
        }
    }

    /** Borrow the selected optional only after evaluating the key and any replacement. */
    private function optional_bytes(carrier_type_definition $type, scalar_place $slot, array $plan): void
    {
        $text = $type->payload_type;
        $receiver = $type->lower_cpp_borrow('receiver');
        $ref = cpp_adapter_mode::const_reference;
        $parameters = [new cpp_adapter_parameter($type, 'receiver', $ref)];
        $args = [new lowered_runtime_argument($slot->type, $slot)];
        $headers = [...$type->cpp_headers(), ...$text->cpp_headers()];
        foreach (collection_cardinality::cases() as $op) {
            if (($result = $text->cardinality_result($op)) === null) continue;
            $count = $text->lower_cpp_cardinality($op, $receiver);
            $this->recipe(new cpp_inline_adapter('nullable_collection_cardinality', $parameters, $result,
                "return $count;", false, headers: $headers), $args, 'i64');
        }
        $read = $plan['string_index_read'];
        $key = type_registry::resolve(type_registry::scalar_source_spelling($read['key']));
        $element = type_registry::resolve(type_registry::scalar_source_spelling($read['result']));
        $parameters[] = new cpp_adapter_parameter($key, 'key', $ref);
        $args[] = new lowered_runtime_argument('exact_int', 0);
        $index = 'static_cast<' . $key->cpp_type() . '>(key)';
        $this->recipe(new cpp_inline_adapter('nullable_collection_read', $parameters, $element,
            "return ($receiver).{$read['name']}($index);", false, headers: $headers), $args, 'i64');
        if (!$text instanceof index_replace_type) return;
        $parameters[0] = new cpp_adapter_parameter($type, 'receiver', cpp_adapter_mode::reference);
        $parameters[] = new cpp_adapter_parameter($text->write_type(), 'value', $ref);
        $args[0] = new lowered_runtime_argument('nullable_collection_ref', $slot);
        $args[] = new lowered_runtime_argument('exact_int', 0);
        $this->recipe(new cpp_inline_adapter('nullable_collection_write', $parameters, type_void::instance(),
            $text->lower_cpp_write($receiver, $index, 'value') . ';', false, headers: $headers), $args, null);
    }

    /** Qualify both operand orders using the generated PHP peer contract. */
    private function text_carrier(carrier_type_definition $type, array $texts): void
    {
        $others = [type_string::instance(), ...$texts];
        if ($type->result_protocol()?->projection->has_sentinel()) $others[] = type_bool::instance();
        foreach ($others as $other) {
            foreach ([[$type, $other], [$other, $type]] as [$left, $right]) {
                $args = $parameters = [];
                foreach (['left'=>$left, 'right'=>$right] as $name => $input) {
                    $word = $input === type_bool::instance();
                    $parameters[] = new cpp_adapter_parameter($input, $name,
                        $word ? cpp_adapter_mode::value : cpp_adapter_mode::const_reference);
                    $args[] = $word ? new lowered_runtime_argument('bool', 0)
                        : new lowered_runtime_argument(self::slot($input), new scalar_place($name, self::slot($input)));
                }
                foreach ([binary_operator::identical, binary_operator::not_identical, binary_operator::equal, binary_operator::not_equal] as $operator) {
                    $peer = peer_equality_binding($left, $right, flavor::php, $operator);
                    if (!$peer?->admitted(flavor::php)) continue;
                    $peer->settle_operands($left, $right);
                    $body = carrier_type_definition::peer_comparison($peer, $operator, $left, $right, 'left', 'right', []);
                    $headers = [...$left->cpp_headers(), ...$right->cpp_headers()];
                    $this->recipe(Native_Carrier_Recipes::peer($parameters, $headers, $body, $operator), $args, 'i64');
                }
            }
        }
    }

    /** Resolve core services against the same publication that rendered the SDK headers. */
    private function scalar_services(string $dir): void
    {
        [$plan, $metadata] = sdk_runtime_plan(dirname(__DIR__, 2));
        $keys = ['func:string_byte_from_int'];
        foreach ($plan['cli_helpers'] ?? [] as $helper) {
            if (is_file("$dir/" . $helper['header'])) array_push($keys, ...$helper['keys']);
        }
        if (is_file("$dir/scpp/mt_segment.hpp")) $keys[] = 'func:balanced_range';
        foreach (sdk_native_text($plan)['string_functions'] as $binding) {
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
        if (($unsigned = type_registry::resolve('uint64')) !== null) {
            $symbol = $metadata->compiler->php_scalar_output->{$unsigned->name};
            $this->recipe(new cpp_inline_adapter($unsigned->name . '_output',
                [new cpp_adapter_parameter($unsigned, 'value', cpp_adapter_mode::value)], type_void::instance(),
                "scpp::$symbol(value);", false, headers: $unsigned->output_headers()), [new lowered_runtime_argument('uint64', 0)], null);
        }
        $float = type_float64::instance();
        $this->recipe(Native_Carrier_Recipes::truth($float, cpp_adapter_mode::value, false),
            [new lowered_runtime_argument('float64_bits', 0)], 'i64');
        foreach ([$integer, $float] as $type) {
            $kind = $type === $integer ? 'int' : 'float64_bits';
            foreach (binary_operator::cases() as $op) {
                if (!in_array($type->numeric_execution_strategy($op), [numeric_execution::native_floating, numeric_execution::native_word], true)) continue;
                // The three direct IEEE operations do not need a bridge.
                if (in_array($op, [binary_operator::add, binary_operator::subtract, binary_operator::multiply], true)) continue;
                $result = $type->binary_result($op, $type);
                if (!$result) continue;
                foreach ($op === binary_operator::power && $type === $float ? [$type, $integer] : [$type] as $right) {
                    $expression = $type->lower_cpp_binary($op, 'left', 'right', $right);
                    $args = [new lowered_runtime_argument($kind, 0), new lowered_runtime_argument(Scalar_Function_Lowering::payload_argument($right), 0)];
                    $this->recipe(new cpp_inline_adapter('numeric_arithmetic', [
                        new cpp_adapter_parameter($type, 'left', cpp_adapter_mode::value),
                        new cpp_adapter_parameter($right, 'right', cpp_adapter_mode::value),
                    ], $result, "return $expression;", false, headers: $type->binary_headers($op), variant: $op->name), $args, 'i64',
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
        if ($fn->retained_slot_types || $fn->value_tail_types) return;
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
                if ($fn->is_reference($i) && isset(type_registry::BOXED_STORAGE[$name])) $kind .= '_ref';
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
            } elseif ($result === type_segment_range::instance()) {
                // The caller owns the offset/length pair. Use the same delivery as range_place().
                $name = 'ir_segment_range';
            } elseif (!in_array($name, ['string','i64','u64'], true) && !isset(type_registry::MODULE_VALUE_HEADERS[$name])
                && !isset(type_registry::BOXED_STORAGE[$name])) return;
            $out = new scalar_place('out', $name);
            if (!$fn->parameters && !$fn->receiver_method && $result instanceof native_module_value) {
                $this->add(lowered_runtime_call::construct($fn, $out));
            }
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
        [$plan, $metadata] = sdk_runtime_plan(dirname(__DIR__, 2));
        $core->value_carriers($plan, $metadata, is_file("$dir/scpp/boxed.hpp"));
        $records = ($plan['resource_types'] ?? []) + ($plan['regex_records'] ?? []) + ($plan['json_handles'] ?? []);
        $groups = ['core'=>$core];
        foreach ($modules as $alias => $profile) {
            $group = $groups[$alias] = new self();
            foreach ($profile as $key => $signature) {
                if (isset($signature['type'], $signature['headers'])) {
                    $name = $signature['type'];
                    $fields = [];
                    foreach ($records[$name]['fields'] ?? [] as $field => $_) {
                        if (!isset($profile["field:$name:$field"])) $fields[] = $field;
                    }
                    $type = type_registry::resolve($name);
                    $group->fields($type, $fields);
                    // A projected call can still deliver a native carrier (e.g. process_start).
                    foreach (['nullable', 'result', 'result_or_false', 'result_or_bool'] as $family) {
                        $carrier = type_registry::specialize($family, $type);
                        if ($carrier !== null) $group->storage($carrier);
                    }
                }
                // Follow the published signature across source aliases, constructors and methods.
                // Projected calls already have their own compact provider entry.
                if (isset($signature['inputs'], $signature['symbol']) && !Sdk_Modules::projected($key)) {
                    $group->bind([$key]);
                }
            }
        }
        // An archive member pulled for a common carrier must not pull in a sibling module.
        foreach ($groups as $group) {
            foreach ($group->types as $type) {
                if ($type instanceof carrier_type_definition && ($type->payload_type->scalar_kind() !== null
                    || $type->payload_type instanceof boxed_type_definition)) $core->storage($type);
            }
        }
        $published = $objects = $definitions = [];
        foreach ($groups as $alias => $group) {
            foreach (array_intersect_key($group->calls, $definitions) as $key => $op) {
                self::check_duplicate($key, $definitions[$key], $op);
            }
            $calls = array_diff_key($group->calls, $definitions);
            $definitions += $calls;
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
