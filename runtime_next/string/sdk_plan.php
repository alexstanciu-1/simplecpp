<?php
declare(strict_types=1);
namespace scpp\compiler;

/** Prepare once per SDK generation against the same target and API selection as the compiler.
 * @return array{array,object}
 */
function sdk_runtime_plan(string $root): array
{
    static $plans = [];
    if (isset($plans[$root])) return $plans[$root];
    foreach (['input', 'target', 'scalars', 'families', 'render', 'render_sequences', 'render_modules'] as $part) {
        require_once "$root/tools/api_generator/php/$part.php";
    }
    $read = static fn(string $file) => \Scpp\Api\decode(file_get_contents($file), $file);
    $layout = "$root/build/clang/native-layout";
    $target = \Scpp\Api\targetFacts($read("$layout/facts.json"), $read("$layout/context.json"));
    $metadata = $read("$root/runtime/metadata/runtime.json");
    return $plans[$root] = [\Scpp\Api\prepareRuntime($metadata, $read("$root/build/clang/runtime-publication.json"), $target), $metadata];
}
