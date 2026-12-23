<?php
declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/resources.php';

/** Reuse the configured API generator plan. Filter before rendering so a narrow SDK never
 * compiles an aggregate translation unit against incompatible value or carrier layouts.
 * @return array<string,array>
 */
function publish_generated_modules(Library_Build $builder, string $dir, string $root, array &$native): array
{
    [$plan, $metadata] = sdk_runtime_plan($root);
    $modules = [];

    if (isset($plan['text_helpers']['stable_hash_string_u64'])) {
        $keys = ['general:func:stable_hash_string_u64'];
        $names = $metadata->compiler->modules->{'runtime-numeric'}->types;
        foreach ($metadata->compiler->published_transport_types as $name => $owner) {
            if ($owner === 'runtime-numeric') $names[] = $name;
        }
        foreach ($names as $name) {
            if (type_registry::resolve($name) !== null) $keys[] = 'type:' . $name;
        }
        $files = ['src/runtime.cpp'=>''];
        \Scpp\Api\renderTextHelpers(['text_helpers'=>['stable_hash_string_u64'=>$plan['text_helpers']['stable_hash_string_u64']]], $files);
        [, $helpers] = \Scpp\Api\renderOptionalIntegerHelpers($plan);
        if ($helpers !== '') {
            $files['src/widths.cpp'] = "#include <scpp/arithmetic.hpp>\n#include <numeric/scalar_semantics.hpp>\nnamespace scpp {\n$helpers}\n";
        }
        $modules['numeric'] = publish_generated_provider($builder, $dir, 'numeric', $keys, $files);
    }
    if (isset($plan['datetime'], $modules['numeric'])) {
        $keys = [];
        foreach ($plan['datetime']['operations'] as $operation) {
            $keys[] = $operation['source_name'] ? 'general:func:' . $operation['source_name'] : 'php:func:' . $operation['php_name'];
        }
        $sources = [];
        foreach ($plan['datetime']['build']['private_sources'] as $source) {
            $sources['native_' . pathinfo($source, PATHINFO_FILENAME) . '.o'] = "$root/$source";
        }
        $files = [];
        \Scpp\Api\renderDatetime($plan, $files);
        $manifest = json_decode(file_get_contents("$root/runtime/datetime.module.json"), true, flags: JSON_THROW_ON_ERROR);
        $modules['datetime'] = publish_generated_provider($builder, $dir, 'datetime', $keys, $files,
            $sources, $manifest['dependencies']['runtime']['modules'], ['-DHAVE_STRTOLL=1']);
    }
    if (isset($plan['resource_modules']['curl']) && sdk_boxed($plan)) {
        [$files, $keys] = sdk_resource_files($plan, 'curl', ['curl_handle', 'curl_response'], [
            'init', 'php_init', 'exec', 'php_exec', 'getinfo', 'php_getinfo', 'reset', 'php_reset', 'close', 'php_close',
            'setopt_string', 'php_setopt_string', 'setopt_integer', 'php_setopt_integer', 'setopt_boolean',
            'php_setopt_boolean', 'php_setopt_mixed', 'errno_code', 'error_string', 'strerror',
        ]);
        $bridges = ['overload:3:vector<string>:general:func:curl_request_setopt'=>'scpp_curl_set_headers',
            'overload:3:vector<string>:php:func:curl_setopt'=>'scpp_curl_php_set_headers'];
        $native += $bridges;
        array_push($keys, ...array_keys($bridges));
        foreach (array_keys($plan['resource_modules']['curl']['constants']) as $name) {
            $keys[] = "constant:const:$name";
            $keys[] = "constant:general:const:$name";
        }
        $files['src/provider.cpp'] = "#include \"boot.hpp\"\n#include <curl/curl.cpp>\n#include \"curl.inc\"\n";
        $modules['curl'] = publish_generated_provider($builder, $dir, 'curl', $keys, $files,
            cxx_flags: sdk_provider_flags($root, $dir, 'curl'));
    }
    if (isset($plan['resource_modules']['mysqli']) && sdk_boxed($plan)) {
        $catalog = $plan['resource_modules']['mysqli'];
        // Native scalar_bind and db_slot tags are positional in the independent LLVM ABI.
        check($catalog['ops']['execute_id_slice']['valueTail'] === ['int64','float64','string','null_t']
            && $catalog['ops']['bind_param']['retainsSlots'] === ['int64','float64','string','mixed'],
            'Incompatible mysqli pack tags');
        $types = ['mysqli', 'mysqli_batch', 'mysqli_cursor', 'mysqli_layout', 'mysqli_result', 'mysqli_stmt',
            'mysqli_transaction_state'];
        [$files, $keys] = sdk_resource_files($plan, 'mysqli', $types, array_keys($catalog['ops']));
        foreach (['batch_add_ints'=>'scpp_db_add_ints', 'batch_add_floats'=>'scpp_db_add_floats',
                  'batch_add_strings'=>'scpp_db_add_strings', 'batch_add_blobs'=>'scpp_db_add_blobs',
                  'execute_id_slice'=>'execute_id_slice'] as $name => $bridge) {
            foreach ($catalog['ops'][$name]['surfaces'] as $key) $native[$key] = $bridge;
        }
        $files['src/provider.cpp'] = "#include \"boot.hpp\"\n#include <mysqli/mysqli.cpp>\n#include \"mysqli.inc\"\n";
        $modules['mysqli'] = publish_generated_provider($builder, $dir, 'mysqli', $keys, $files,
            cxx_flags: sdk_provider_flags($root, $dir, 'mysqli'));
    }
    if (isset($plan['resource_modules']['ui'])) {
        [$files, $keys] = sdk_resource_files($plan, 'ui', ['ui_app', 'ui_window', 'ui_event'], [
            'ui_app_create', 'ui_window_create', 'ui_window_show', 'ui_window_close', 'ui_app_poll', 'ui_app_exit',
            'ui_app_next_event', 'ui_event_type', 'ui_event_text', 'ui_event_message', 'ui_event_url', 'ui_event_window',
        ]);
        $files['src/provider.cpp'] = "#include \"boot.hpp\"\n#include <ui/ui.cpp>\n";
        $modules['ui'] = publish_generated_provider($builder, $dir, 'ui', $keys, $files,
            cxx_flags: sdk_provider_flags($root, $dir, 'ui'));
    }
    if (isset($plan['resource_modules']['webview'], $modules['ui'])) {
        [$files, $keys] = sdk_resource_files($plan, 'webview', ['webview'], array_keys($plan['resource_modules']['webview']['ops']));
        $files['src/provider.cpp'] = "#include \"boot.hpp\"\n#include <webview/webview.cpp>\n";
        $modules['webview'] = publish_generated_provider($builder, $dir, 'webview', $keys, $files, requires: ['ui'],
            cxx_flags: [...sdk_provider_flags($root, $dir, 'webview'), '-iquote', "$dir/modules/ui"]);
    }
    if (isset($plan['resource_modules']['fcgi'])) {
        [$files, $keys] = sdk_resource_files($plan, 'fcgi', ['fcgi_listener', 'fcgi_exchange', 'fcgi_request'],
            array_keys($plan['resource_modules']['fcgi']['ops']));
        $files['src/provider.cpp'] = "#include \"boot.hpp\"\n#include <fcgi/fcgi.cpp>\n";
        $modules['fcgi'] = publish_generated_provider($builder, $dir, 'fcgi', $keys, $files,
            cxx_flags: sdk_provider_flags($root, $dir, 'fcgi'));
    }
    if (isset($plan['resource_modules']['process'])) {
        [$files, $keys] = sdk_resource_files($plan, 'process', ['process_channel', 'process_handle', 'process_output',
            'fragment_session', 'function_fragment'], [
            'fragment_open', 'fragment_register', 'fragment_parse', 'fragment_close',
            'channel_renew', 'channel_step', 'channel_close', 'resident_bytes', 'peak_resident_bytes',
            'shell_exec', 'poll', 'wait', 'stop', 'collect', 'close',
        ]);
        $bridges = ['general:func:process_start'=>'scpp_process_start',
            'general:func:process_channel_open'=>'scpp_channel_open', 'php:new:process_channel'=>'scpp_channel_open'];
        $native += $bridges;
        array_push($keys, ...array_keys($bridges));
        $files['src/provider.cpp'] = <<<'CPP'
#include "boot.hpp"
#include "process_provider.hpp"
#include <scpp/process/result_process_handle.hpp>
#include <process/operations.inc>
#include <process/channel.hpp>
#include <process/fragment_client.hpp>
#include "process_values.hpp"
#include "process.inc"
CPP;
        $modules['process'] = publish_generated_provider($builder, $dir, 'process', $keys, $files);
    }
    if (isset($plan['resource_modules']['io'])) {
        [$files, $keys] = sdk_resource_files($plan, 'io', ['file_stream', 'unix_listener', 'unix_connection'], [
            'unix_listen', 'unix_listening', 'unix_accept', 'unix_connect', 'unix_connected',
            'unix_close_listener', 'unix_close_connection', 'unix_read_line', 'unix_set_timeout', 'unix_write_all',
            'standard_input', 'standard_output', 'standard_error', 'error', 'open', 'tell', 'write',
            'read', 'read_line', 'seek', 'rewind', 'flush', 'eof', 'close',
        ]);
        $native['php:func:fputcsv'] = 'scpp_write_csv';
        $keys[] = 'php:func:fputcsv';
        foreach (['SEEK_SET', 'SEEK_CUR', 'SEEK_END'] as $name) {
            $keys[] = "constant:const:$name";
            $keys[] = "constant:general:const:$name";
        }
        $files['src/provider.cpp'] = <<<'CPP'
#include "boot.hpp"
#include "io_provider.hpp"
#include <io/streams.inc>
#include "csv_writer.inc"
#include <io/unix_socket.hpp>
#include "io_values.hpp"
CPP;
        $modules['io'] = publish_generated_provider($builder, $dir, 'io', $keys, $files);
    }
    if (isset($plan['json_handles']['json_document'])) {
        // Retain the scalar writer by itself when the private boxed store is unavailable.
        $files = [];
        $encoder = $plan;
        $objects = [];
        if (sdk_boxed($plan)) {
            $objects['json_native.o'] = "$root/runtime/src/json/json_native.cpp";
            $headers = "#include \"json_native.hpp\"\n#include \"ownership_semantics.hpp\"\n";
        } else {
            $encoder['json']['operations'] = array_filter($plan['json']['operations'],
                static fn(array $op): bool => $op['name'] === 'encode' && $op['family'] === null);
            $headers = "#include \"json_scalar_writer.inc\"\n";
        }
        $headers .= <<<'CPP'
#include "boot.hpp"
#include "scalar_semantics.hpp"
namespace scpp::detail {
static string own_string(std::string&& bytes) { return string{bytes.data(), checked_integer_cast<std::int64_t>(bytes.size())}; }
}

CPP;
        $encoder['vectors'] = [];
        $decode = in_array('decode', array_column($plan['json']['operations'], 'id'), true);
        if ($decode) \Scpp\Api\renderStructuralDecoder($encoder, $files);
        $files['public/scpp/encoder.hpp'] = file_get_contents("$root/runtime/generated/public/scpp/encoder.hpp");
        \Scpp\Api\renderJsonOperations($encoder, $files, $headers, $decode);
        \Scpp\Api\renderJsonHandles($plan, $files, literalFailure: 'scpp_boot::guard');
        $keys = ['type:json_document', 'type:json_node', 'type:json_parse_error'];
        foreach (\Scpp\Api\JSON_DOCUMENT_OPERATIONS as $method => $_) $keys[] = "general:func:json_$method";
        if (isset($plan['json_handles']['json_pull_reader'])) {
            // Publish with_decoder exactly when the same module supplies structural decoding.
            \Scpp\Api\renderJsonReader($plan, $files);
            $keys[] = 'type:json_pull_reader';
            $keys[] = 'general:func:json_pull_reader_create';
            foreach (\Scpp\Api\JSON_READER_METHODS as $method => $_) $keys[] = "php:json_pull_reader:$method";
        }
        if ($decode) $keys[] = 'structural:general:func:json_decode_as';
        if ($encoder['json']['operations']) $keys[] = 'structural:general:func:json_encode';
        foreach (['general:func:json_decode', 'php:func:json_decode', 'general:func:json_decode_mixed', 'general:func:json_encode_publication'] as $binding) {
            $operation = runtime_functions::resolve($binding);
            if ($operation && isset($files['public/' . $operation->header])) $keys[] = $binding;
        }
        foreach (['general:func:json_encode', 'php:func:json_encode'] as $surface) {
            $overloads = runtime_functions::resolve($surface);
            foreach ($overloads?->by_arity[1] ?? [] as $variant) {
                if (isset($files['public/' . $variant->header])) {
                    $keys[] = 'overload:1:' . $variant->parameters[0]->name . ':' . $surface;
                }
            }
        }
        $modules['json'] = publish_generated_provider($builder, $dir, 'json', $keys, $files, $objects);
    }
    return $modules;
}

/** @param string[] $keys @param array<string,string> $files @param array<string,string> $objects
 * @param string[] $requires @param string[] $c_flags @param string[] $cxx_flags @return array<string,array>
 */
function publish_generated_provider(Library_Build $builder, string $dir, string $alias, array $keys, array $files,
    array $objects = [], array $requires = [], array $c_flags = [], array $cxx_flags = []): array
{
    $profile = Sdk_Modules::profile($alias, $keys);
    $work = "$dir/modules/$alias";
    foreach ($files as $name => $bytes) {
        $header = str_starts_with($name, 'public/');
        $path = $header ? "$dir/" . substr($name, 7) : "$work/" . basename($name);
        if (!is_dir(dirname($path))) mkdir(dirname($path), 0777, true);
        Library_Build::write($path, $bytes);
        if (!$header && str_ends_with($name, '.cpp')) $objects[basename($name, '.cpp') . '.o'] = basename($name);
    }
    $builder->archive($work, $objects, c_flags: $c_flags, cxx_flags: $cxx_flags);
    Library_Build::write("$dir/$alias.module.json", json_encode(Sdk_Modules::manifest($alias, $requires), JSON_THROW_ON_ERROR));
    return $profile;
}

/** Use only the selected package's compile flags on its private provider edge. @return string[] */
function sdk_provider_flags(string $root, string $dir, string $alias): array
{
    $flags = file("$root/build/clang/$alias-deps/provider-flags.txt", FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($flags === false) throw new \RuntimeException("Missing configured compile flags for $alias");
    return [...$flags, '-iquote', "$dir/modules/$alias"];
}
