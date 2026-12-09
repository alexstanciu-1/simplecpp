<?php
declare(strict_types=1);
namespace Scpp\Api;

/** Publish the descriptor surface used by the native compiler mirror. */
function renderCompilerPhs(object $metadata, array $facts, array $runtime): array {
    $metadata = compilerProviderMetadata($metadata, $runtime['submodules']);
    $definitions = compilerTypePlan($metadata, $facts, registry($metadata, $facts), $runtime['submodules']);
    $cases = [];
    foreach (array_keys(valueKinds()) as $tag => $name) {
        $cases[] = "    case $name = $tag;";
    }
    $files = ['types/value_kind.phs' => "// Generated from runtime/src/boxed/value_kinds.def.\nnamespace scpp\\compiler {\nenum value_kind: int {\n"
        . implode("\n", $cases) . "\n}\n}\n"];
    foreach (['bool_t', 'string', 'int64'] as $identity) {
        $type = $definitions[$identity];
        $name = $type['class'];
        $files["types/$name.phs"] = strtr(readFile(__DIR__ . '/../templates/scalars/descriptor.phs.tpl'), [
            '@class@' => "type_$name", '@identity@' => var_export($identity, true),
            '@cpp@' => var_export($type['cpp'], true),
            '@header@' => var_export($type['cpp_header'] ?? $type['storage']['header'], true),
        ]);
    }
    $files['inventory.json'] = encode(['generator' => 'scpp-compiler-declarations', 'version' => 2, 'files' => array_keys($files)]);
    return $files;
}
