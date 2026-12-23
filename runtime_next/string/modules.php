<?php
declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/resources.php';
require_once __DIR__ . '/regex_cells.php';
require_once __DIR__ . '/boxed.php';
require_once __DIR__ . '/map_io.php';

/** Select qualified leaves from the configured compiler publication. Compile the same OS operations
 * against the SDK's own headers. An absent optional binding set contributes no module.
 * @return array<string,array>
 */
function publish_modules(Library_Build $builder, string $dir, string $root, array &$native, array $map): array
{
    $modules = [];
    $providers = [
        'regex'=>['regex/rows.inc', [
            'general:func:regex_replace', 'overload:2:-:php:func:preg_match', 'overload:2:-:php:func:preg_match_all',
            'overload:3:string:php:func:preg_filter', 'overload:4:string:php:func:preg_filter', 'overload:5:string:php:func:preg_filter',
            'overload:3:string:php:func:preg_replace', 'overload:4:string:php:func:preg_replace', 'overload:5:string:php:func:preg_replace',
            'general:func:regex_test', 'general:func:regex_find_span', 'general:func:regex_quote',
            'general:func:regex_jit_available', 'general:func:string_grapheme_count',
            'general:func:string_grapheme_slice', 'php:func:preg_quote', 'php:func:preg_jit_available',
        ]],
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
        'regex'=>['general:func:regex_match_all'=>'scpp_regex_rows',
            'general:func:regex_match_named'=>'scpp_regex_named', 'general:func:regex_match_all_named'=>'scpp_regex_named_rows',
            'general:func:regex_match_all_pattern_order'=>'scpp_regex_columns',
            'general:func:regex_match'=>'scpp_regex_match', 'general:func:regex_split'=>'scpp_regex_split',
            'php:func:preg_split'=>'scpp_regex_split', 'general:func:regex_grep'=>'scpp_regex_grep',
            'general:func:regex_filter'=>'scpp_regex_filter'],
        'filesystem'=>['general:func:fs_scan'=>'scpp_scan', 'php:func:scandir'=>'scpp_scan'],
    ];
    $bridges['regex']['overload:2:vector<string>:php:func:preg_grep'] = 'scpp_regex_grep_map';
    $rewrites = [];
    foreach (['filter', 'replace'] as $rewrite) {
        $inputs = ['hash<string,int64>'=>'word', 'hash<string,string>'=>'text'];
        if ($rewrite === 'filter') $inputs['vector<string>'] = 'word';
        foreach ($inputs as $input => $kind) {
            $symbol = "scpp_regex_{$rewrite}_$kind";
            $rewrites[$symbol] = sdk_keyed_rewrite($symbol, $rewrite === 'replace', $kind === 'word' ? 'int64' : 'string');
            foreach ([3, 4, 5] as $arity) {
                $bridges['regex']["overload:$arity:$input:php:func:preg_$rewrite"] = $symbol;
            }
        }
    }
    foreach ([3, 4, 5] as $arity) {
        $bridges['regex']["overload:$arity:vector<string>:php:func:preg_replace"] = 'scpp_regex_replace_rows';
    }
    foreach ($providers as $alias => [$source, $keys]) {
        if (!runtime_functions::resolve($keys[0])) continue;
        $boxedRegex = [];
        if ($alias === 'regex') {
            [$plan] = sdk_runtime_plan($root);
            if (sdk_boxed($plan)) {
                foreach (['preg_match', 'preg_match_all', 'preg_filter', 'preg_grep'] as $name) {
                    if (isset($plan['regex']['functions'][$name])) {
                        array_push($boxedRegex, ...sdk_regex_overloads($plan, $name, 'mixed'));
                    }
                }
            }
        }
        array_push($keys, ...$boxedRegex);
        $profile = Sdk_Modules::profile($alias, $keys);
        $unit = '';
        foreach (array_unique(array_column($profile, 'header')) as $header) {
            if (!is_dir(dirname("$dir/$header"))) mkdir(dirname("$dir/$header"), 0777, true);
            Library_Build::write("$dir/$header", file_get_contents("$root/runtime/generated/public/$header"));
            $unit .= "#include <$header>\n";
        }
        $extra = '';
        $bindings = '';
        if ($alias === 'regex') {
            $unit .= sdk_map_operations($map);
            $bindings = sdk_regex_bindings($root, $bridges[$alias]);
            if ($plan['regex_records'] ?? []) $unit .= '#include <' . $plan['regex_mode_publication']['header'] . ">\n";
        }
        if (isset($bridges[$alias])) {
            $native += $bridges[$alias];
            $profile += Sdk_Modules::profile($alias, array_keys($bridges[$alias]));
            $extra = "#include \"$alias.inc\"\n";
            if ($boxedRegex) {
                $extra .= "#include <regex/boxed.inc>\n";
                if ($plan['regex_modes'] ?? []) $extra .= "#include \"callbacks.inc\"\n";
            }
            if ($alias === 'regex') {
                $extra .= implode('', $rewrites) . "#include \"rules.inc\"\n";
                $profile += Sdk_Modules::profile($alias, ['rules:php:func:preg_filter', 'rules:php:func:preg_replace']);
                if ($boxedRegex && ($plan['regex_modes'] ?? [])) {
                    $profile += Sdk_Modules::profile($alias, ['callback:general:func:regex_replace_callback',
                        'callback:general:func:regex_replace_callback_array', 'callback:php:func:preg_replace_callback',
                        'callback:php:func:preg_replace_callback_array']);
                }
                if ($boxedRegex) $extra .= <<<'CPP'
extern "C" void scpp_rules_mixed(void* out, const void* patterns, const void* replacements, scpp::int64 many,
    const void* subject, scpp::int64 limit, void* count) {
    scalar_rules<true, scpp::result_or_false_mixed, scpp::mixed>(out, patterns, replacements, many, subject, limit, count);
}

CPP;
                foreach (['word'=>'int64', 'text'=>'string'] as $name => $type) {
                    $extra .= <<<CPP

extern "C" void scpp_rules_$name(void* present, void* k, void* v, void* h, void* b, const void* patterns,
    const void* replacements, scpp::int64 many, const void* keys, const void* items, scpp::int64 limit, void* count, scpp::int64 filter) {
    map_rules<scpp::$type>(present, k, v, h, b, patterns, replacements, many, keys, items, limit, count, filter);
}

CPP;
                }
            }
        }
        $work = "$dir/modules/$alias";
        if (!is_dir($work)) mkdir($work, 0777, true);
        Library_Build::write("$work/provider.cpp", $unit . "#include <$source>\n" . $extra . $bindings);
        $objects = ['provider.o'=>'provider.cpp'];
        if ($alias === 'filesystem') {
            [$plan] = sdk_runtime_plan($root);
            if (isset($plan['resource_modules'][$alias])) {
                [$files, $grants] = sdk_resource_files($plan, $alias, ['file_pin_handle', 'file_lock_handle', 'file_stamp'],
                    ['pin_open', 'pin_matches', 'pin_read', 'pin_present', 'stamp',
                     'lock_empty', 'lock_transfer', 'lock_release', 'lock_try', 'lock_wait']);
                $profile += Sdk_Modules::profile($alias, $grants);
                foreach ($files as $name => $bytes) {
                    $dest = "$dir/" . substr($name, strpos($name, '/') + 1);
                    Library_Build::write($dest, $bytes);
                }
                $objects['locks.o'] = "$root/runtime/src/filesystem/file_lock.cpp";
            }
        }
        if ($alias === 'regex') {
            $profile += Sdk_Modules::profile($alias, publish_regex_cells($dir, $root));
            $profile += Sdk_Modules::profile($alias, ['constant:const:PREG_SET_ORDER', 'constant:const:PREG_PATTERN_ORDER', 'constant:const:PREG_SPLIT_NO_EMPTY', 'constant:const:PREG_SPLIT_DELIM_CAPTURE']);
            if ($plan['regex_modes'] ?? []) {
                $profile += Sdk_Modules::profile($alias, ['constant:const:PREG_OFFSET_CAPTURE',
                    'constant:const:PREG_UNMATCHED_AS_NULL', 'constant:const:PREG_SPLIT_OFFSET_CAPTURE']);
            }
            $objects['graphemes.o'] = "$root/runtime/src/regex/graphemes.cpp";
        }
        $builder->archive($work, $objects);
        Library_Build::write("$dir/$alias.module.json", json_encode(Sdk_Modules::manifest($alias), JSON_THROW_ON_ERROR));
        $modules[$alias] = $profile;
    }
    return $modules;
}
