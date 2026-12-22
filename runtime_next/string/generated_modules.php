<?php
declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/sdk_plan.php';

/** Reuse the configured API generator plan. Filter before rendering so a narrow SDK never
 * compiles an aggregate translation unit against incompatible value or carrier layouts.
 * @return array<string,array>
 */
function publish_generated_modules(Library_Build $builder, string $dir, string $root): array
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
        $modules['numeric'] = publish_generated_provider($builder, $dir, 'numeric', $keys, $files);
    }
    if (isset($plan['datetime'], $modules['numeric'])) {
        $keys = [];
        $sources = ['native.o'=>"$root/runtime/src/datetime/datetime.cpp"];
        foreach ($plan['datetime']['operations'] as $index => $operation) {
            if (!in_array($operation['result'], ['int64', 'uint64', 'string', 'void'], true)) {
                unset($plan['datetime']['operations'][$index]);
                continue;
            }
            $keys[] = $operation['source_name'] ? 'general:func:' . $operation['source_name'] : 'php:func:' . $operation['php_name'];
            if ($operation['name'] === 'php_date') {
                foreach (['php_date', 'timelib/utc', 'timelib/dow'] as $source) {
                    $sources['native_' . basename($source) . '.o'] = "$root/runtime/src/datetime/$source.cpp";
                }
            }
        }
        $files = [];
        \Scpp\Api\renderDatetime($plan, $files);
        $manifest = json_decode(file_get_contents("$root/runtime/datetime.module.json"), true, flags: JSON_THROW_ON_ERROR);
        $modules['datetime'] = publish_generated_provider($builder, $dir, 'datetime', $keys, $files,
            $sources, $manifest['dependencies']['runtime']['modules']);
    }
    return $modules;
}

/** @param string[] $keys @param array<string,string> $files @param array<string,string> $objects
 * @param string[] $requires @return array<string,array>
 */
function publish_generated_provider(Library_Build $builder, string $dir, string $alias, array $keys, array $files,
    array $objects = [], array $requires = []): array
{
    $profile = Sdk_Modules::profile($alias, $keys);
    $work = "$dir/modules/$alias";
    foreach ($files as $name => $bytes) {
        $header = str_starts_with($name, 'public/');
        $path = $header ? "$dir/" . substr($name, 7) : "$work/" . basename($name);
        if (!is_dir(dirname($path))) mkdir(dirname($path), 0777, true);
        Library_Build::write($path, $bytes);
        if (!$header) $objects[basename($name, '.cpp') . '.o'] = basename($name);
    }
    $builder->archive($work, $objects);
    Library_Build::write("$dir/$alias.module.json", json_encode(Sdk_Modules::manifest($alias, $requires), JSON_THROW_ON_ERROR));
    return $profile;
}
