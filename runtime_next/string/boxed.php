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
    foreach ([...Sdk_Text::BOXED_HEADERS, ...Sdk_Text::COLLECTION_ALGORITHMS] as $path) {
        // The metadata generator also provides standalone declarations and generic cursor algorithms.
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
