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
    $descriptors = [];
    foreach (['bool_t', 'string', 'int64'] as $identity) {
        $type = $definitions[$identity];
        $name = $type['class'];
        $methods = '';
        if ($type['literal_family'] === 'integer') {
            $maximum = (int)$type['maximum'];
            $methods = strtr(readFile(__DIR__ . '/../templates/scalars/literal_value.phs.tpl'), [
                '@max_decimal@' => $type['maximum'], '@min_decimal@' => $type['magnitude'],
                '@max_octal@' => decoct($maximum), '@min_octal@' => decoct(-$maximum - 1),
                '@max_hex@' => dechex($maximum), '@min_hex@' => dechex(-$maximum - 1),
            ]);
        }
        $descriptors[$name] = ['type_definition', var_export($identity, true), $type['cpp'],
            $type['cpp_header'] ?? $type['storage']['header'], $methods];
    }
    $templates = __DIR__ . '/../templates/compiler_phs/';
    foreach ($runtime['vectors'] as $row) {
        if ($row['element'] !== 'string') continue;
        $methods = strtr(readFile($templates . 'collection_members.phs.tpl'), [
            '@element@' => 'element_type', '@key@' => 'type_int64::instance()', '@kind@' => 'Vector',
        ]) . readFile($templates . 'vector_members.phs.tpl');
        $descriptors[$row['name']] = ['vector_type_definition', var_export($row['source_type'], true) . ', type_string::instance()',
            'scpp::' . $row['name'], $runtime['vectors_header'], $methods];
    }
    foreach ($runtime['carriers'] as $row) {
        if ($row['family'] !== 'result_or_false' || $row['payload'] !== 'string') continue;
        $descriptors[$row['name']] = ['carrier_type_definition', "'result_or_false', type_string::instance()",
            'scpp::' . $row['name'], $runtime['carriers_header'], readFile($templates . 'false_carrier.phs.tpl')];
    }
    if (isset($runtime['json_handles']['json_pull_reader'])) {
        $descriptors['json_pull_reader'] = ['type_definition', "'json_pull_reader'", 'scpp::json_pull_reader',
            $runtime['json_handles']['json_pull_reader']['header'], ''];
    }
    $hash = $runtime['hashes']['specializations'][0] ?? null;
    if ($hash !== null) {
        $recipe = ['enable_shared_lookup' => '', 'enable_owner_presence' => ''] + applicationHashRecipeArguments($runtime, $hash, false);
        $entries = [];
        foreach ($recipe as $key => $value) $entries[] = var_export($key, true) . ' => ' . var_export($value, true);
        $files['types/application_hash.phs'] = strtr(readFile($templates . 'callback_table.phs.tpl'), [
            '@recipe@' => var_export(hashConcreteRecipe($hash), true), '@arguments@' => '[' . implode(",\n            ", $entries) . ']',
            '@header@' => var_export($definitions[$runtime['hashes']['count_type']]['cpp_header'], true),
            '@members@' => strtr(readFile($templates . 'collection_members.phs.tpl'), [
                '@element@' => 'value_type', '@key@' => '$this->key_type', '@kind@' => 'Hash',
            ]),
        ]);
    }
    $cases = [];
    foreach ($descriptors as $name => [$base, $arguments, $cpp, $header, $methods]) {
        $files["types/$name.phs"] = strtr(readFile(__DIR__ . '/../templates/scalars/descriptor.phs.tpl'), [
            '@class@' => "type_$name", '@base@' => $base, '@arguments@' => $arguments,
            '@cpp@' => var_export($cpp, true), '@header@' => var_export($header, true), '@methods@' => $methods,
        ]);
        $cases[] = "        if (\$name === '$name') { return type_$name::instance(); }";
    }
    $files['types/descriptor_registry.phs'] = "// Generated from the selected runtime publication.\nnamespace scpp\\compiler {\n"
        . "final class descriptor_registry {\n    public static function lookup(string \$name): type_definition {\n"
        . implode("\n", $cases) . "\n        throw new \\Exception('Unpublished runtime type: ' . \$name);\n    }\n}\n}\n";
    $files['inventory.json'] = encode(['generator' => 'scpp-compiler-declarations', 'version' => 2, 'files' => array_keys($files)]);
    return $files;
}
