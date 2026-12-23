<?php
declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/sdk_plan.php';

/** The two dispatch families share scalar conversions, private packed storage and LLVM support. */
function sdk_boxed(array $plan): bool
{
    $families = array_column($plan['boxed']['families'] ?? [], 'name');
    return isset($plan['boxed_dispatch'], $plan['structural_encoder'], $plan['structural_decoder'])
        && in_array('mixed', $families, true) && in_array('dynamic', $families, true);
}

/** Generate the ordinary public boxes against the SDK string. Only the private table owns a packed key pool.
 * @return array<string,string>
 */
function publish_boxes(string $dir, string $root): array
{
    [$plan] = sdk_runtime_plan($root);
    if (!sdk_boxed($plan)) return [];
    $files = $groups = [];
    // The structural reader consumes one element at a time through the standard collection projection.
    $plan['vectors'] = [];
    \Scpp\Api\renderStructuralDecoder($plan, $files);
    \Scpp\Api\renderBoxed($plan, $files, $groups);
    foreach ($groups as $group) {
        $path = \Scpp\Api\providerHeader($plan['submodules'], $group['provider']);
        $files["public/$path"] = file_get_contents("$root/runtime/generated/public/$path");
    }
    // Append just the mixed argument helper. cli.cpp already owns the invocation context.
    $plan['cli_helpers'] = array_intersect_key($plan['cli_helpers'], ['mixed_arguments'=>true]);
    $files['src/runtime.cpp'] = '';
    \Scpp\Api\renderCliHelpers($plan, $files);
    // Typed overloads consume SDK list/map projections in collection_io.cpp. Generate only the boxed table walk.
    $plan['query_builder']['inputs'] = array_filter($plan['query_builder']['inputs'], static fn(array $shape): bool => !$shape);
    $plan['query_builder']['includes'] = ['scpp/mixed.hpp', $plan['carriers_header']];
    \Scpp\Api\renderQueryBuilder($plan, $files);
    Library_Build::write("$dir/http_build_query.cpp", $files['src/http_build_query.cpp']);
    foreach (Sdk_Text::BOXED_HEADERS as $path) {
        // The metadata generator also provides standalone declarations.
        $content = $files["public/$path"] ?? file_get_contents("$root/runtime/generated/public/$path");
        Library_Build::write("$dir/$path", $content);
    }
    Library_Build::write("$dir/boxed.cpp", $files['src/boxed.cpp']);
    return [
        'boxed.o'=>'boxed.cpp',
        'http_build_query.o'=>'http_build_query.cpp',
        'parse_str.o'=>"$root/runtime/src/boxed/parse_str.cpp",
        'boxed_value.o'=>"$root/runtime/src/boxed/boxed_value.cpp",
        'boxed_conversion.o'=>"$root/runtime/src/boxed/boxed_conversion.cpp",
        'packed_key.o'=>"$root/runtime/src/hash/packed_key.cpp",
        'standalone_storage.o'=>"$root/runtime/src/hash/standalone_storage.cpp",
        'boxed_support.o'=>"$root/compiler/05_backend/emit_llvm/native/boxed.cpp",
    ];
}

/** Publish the same checked conversion bodies and transport as ordinary lowered calls.
 * @return list<lowered_runtime_call>
 */
function sdk_box_operations(): array
{
    [$plan] = sdk_runtime_plan(dirname(__DIR__, 2));
    $calls = [];
    foreach (array_keys(type_registry::BOXED_STORAGE) as $family) {
        $box = type_registry::resolve($family);
        $args = [new lowered_runtime_argument($family, new scalar_place('input', $family))];
        $parameters = [new cpp_adapter_parameter($box, 'input', cpp_adapter_mode::const_reference)];
        foreach (array_keys($plan['boxed_dispatch']['casts']) as $name) {
            $target = type_registry::resolve(type_registry::scalar_source_spelling($name));
            $text = $target === type_string::instance();
            foreach ([value_conversion::unbox_explicit => conversion_context::explicit_cast,
                value_conversion::unbox_typed => conversion_context::typed_destination,
                value_conversion::unbox_assignment => conversion_context::assignment] as $conversion => $context) {
                if (!$box->admits_extraction($target, $context)) continue;
                $body = $target->lower_cpp_conversion($conversion, 'input', source_type: $box);
                $headers = $text ? [...$target->cpp_headers(), ...$box->cpp_headers(), ...$target->conversion_headers($conversion)] : [];
                $recipe = new cpp_inline_adapter($text ? 'convert_text' : 'unbox_word', $parameters, $target,
                    "return $body;", false, headers: $headers, variant: (string)$conversion);
                $calls[] = new lowered_runtime_call($recipe->pattern, $headers[0] ?? $box->cpp_headers()[0], $args,
                    new scalar_place('out', $text ? 'string' : 'i64'), adapter: new lowered_native_adapter($recipe),
                    float_result_bits: $target->scalar_kind() === value_kind::floating);
            }
        }
        foreach (binary_operator::cases() as $operator) {
            if (!$box->supports_compound($operator)) continue;
            $recipe = $box->compound_adapter($operator);
            $calls[] = new lowered_runtime_call($recipe->pattern, $recipe->headers[0],
                [$args[0], $args[0], new lowered_runtime_argument('int', 0)], new scalar_place('out', $family),
                adapter: new lowered_native_adapter($recipe));
        }
        foreach (array_keys(type_registry::BOXED_STORAGE) as $other) {
            if ($other === $family || !$plan['boxed']['scalar_conversions']) continue;
            $recipe = type_registry::resolve($other)->cpp_conversion_adapter(value_conversion::box_family_scalar, $box);
            $calls[] = new lowered_runtime_call($recipe->pattern, $recipe->headers[0], $args, new scalar_place('out', $other),
                adapter: new lowered_native_adapter($recipe));
        }
    }
    return $calls;
}
