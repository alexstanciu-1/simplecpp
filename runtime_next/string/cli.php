<?php
declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/sdk_plan.php';

/** Use a single invocation context for the generated count and the authored vector bridge.
 * Environment lookup requires the scalar text profile's result and error types.
 * @return array<string,string>
 */
function publish_cli(string $dir, string $root, bool $collections): array
{
    [$plan] = sdk_runtime_plan($root);
    $keys = ['argument_count'];
    $objects = ['cli.o'=>'cli.cpp'];
    $includes = "#include <scpp/entry.hpp>\n";
    if ($collections) {
        $keys[] = 'environment';
        $includes .= "#include <scpp/value_error.hpp>\n";
        $objects['source_path.o'] = "$root/runtime/src/entry/source_path.cpp";
    }
    $files = ['src/runtime.cpp'=>$includes];
    $plan['cli_helpers'] = array_intersect_key($plan['cli_helpers'], array_flip($keys));
    \Scpp\Api\renderCliHelpers($plan, $files);
    if (!is_dir("$dir/scpp/cli")) mkdir("$dir/scpp/cli", 0777, true);
    foreach ($keys as $key) {
        $header = $plan['cli_helpers'][$key]['header'];
        Library_Build::write("$dir/$header", $files["public/$header"]);
    }
    Library_Build::write("$dir/cli_context.hpp", $files['private/cli_context.hpp']);
    Library_Build::write("$dir/cli.cpp", $files['src/runtime.cpp']);
    return $objects;
}
