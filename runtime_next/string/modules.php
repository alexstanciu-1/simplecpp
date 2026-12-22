<?php
declare(strict_types=1);
namespace scpp\compiler;

/** Select qualified leaves from the configured compiler publication. Compile the same OS operations
 * against the SDK's own headers. An absent optional binding set contributes no module.
 * @return array<string,array>
 */
function publish_modules(Library_Build $builder, string $dir, string $root, array &$native): array
{
    $modules = [];
    $providers = [
        'process'=>['process/memory.inc', ['php:func:memory_get_usage', 'php:func:memory_get_peak_usage']],
        'filesystem'=>['filesystem/values.inc', [
            'general:func:fs_exists', 'general:func:fs_is_file', 'general:func:fs_is_dir', 'general:func:fs_is_link',
            'general:func:fs_is_windows', 'general:func:fs_basename', 'general:func:fs_dirname', 'general:func:fs_rename',
            'general:func:fs_remove', 'general:func:fs_mkdir', 'general:func:fs_rmdir', 'general:func:fs_copy',
            'general:func:fs_touch', 'php:func:unlink',
            'general:func:fs_get', 'general:func:fs_put', 'general:func:fs_stage', 'general:func:fs_realpath',
            'general:func:fs_size', 'general:func:fs_mtime', 'general:func:fs_read_snapshot',
            'php:func:file_get_contents', 'php:func:file_put_contents', 'php:func:realpath',
            'php:func:filesize', 'php:func:filemtime',
        ]],
    ];
    $bridges = [
        'filesystem'=>['general:func:fs_scan'=>'scpp_scan', 'php:func:scandir'=>'scpp_scan'],
    ];
    foreach ($providers as $alias => [$source, $keys]) {
        if (!runtime_functions::resolve($keys[0])) continue;
        $profile = Sdk_Modules::profile($alias, $keys);
        $unit = '';
        foreach (array_unique(array_column($profile, 'header')) as $header) {
            if (!is_dir(dirname("$dir/$header"))) mkdir(dirname("$dir/$header"), 0777, true);
            Library_Build::write("$dir/$header", file_get_contents("$root/runtime/generated/public/$header"));
            $unit .= "#include <$header>\n";
        }
        $extra = '';
        if (isset($bridges[$alias])) {
            $native += $bridges[$alias];
            $profile += Sdk_Modules::profile($alias, array_keys($bridges[$alias]));
            $extra = "#include \"$alias.inc\"\n";
        }
        $work = "$dir/modules/$alias";
        if (!is_dir($work)) mkdir($work, 0777, true);
        Library_Build::write("$work/provider.cpp", $unit . "#include <$source>\n" . $extra);
        $builder->archive($work, ['provider.o'=>'provider.cpp']);
        Library_Build::write("$dir/$alias.module.json", json_encode(Sdk_Modules::manifest($alias), JSON_THROW_ON_ERROR));
        $modules[$alias] = $profile;
    }
    return $modules;
}
