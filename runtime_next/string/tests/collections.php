<?php
declare(strict_types=1);
namespace scpp\compiler;

// On demand. Pass an installed publish-collections generation and a fresh disposable directory.
require_once dirname(__DIR__, 3) . '/compiler/boot.php';
require_once dirname(__DIR__, 3) . '/compiler/host/sdk.php';
require_once dirname(__DIR__, 3) . '/compiler/host/library.php';

function denied(\Closure $check, string $reason): void
{
    try {
        $check();
    } catch (\RuntimeException $error) {
        if (str_contains($error->getMessage(), $reason)) return;
        throw $error;
    }
    throw new \RuntimeException("Expected $reason");
}

$dir = realpath($argv[1]);
if (!mkdir($argv[2], 0777, true)) throw new \RuntimeException('Expected disposable directory');
$work = realpath($argv[2]);
$config = native_toolchain_configuration::from_fields(['cxx'=>'clang++', 'flags'=>[],
    'sdk'=>['root'=>dirname($dir), 'sha256'=>basename($dir)]]);
$pin = $config->collections['publication'];
$base = "$dir/collections/$pin";
$api = json_decode(file_get_contents("$dir/interface.json"), true, flags: JSON_THROW_ON_ERROR);
$row = json_decode(file_get_contents("$base/interface.json"), true, flags: JSON_THROW_ON_ERROR);
$bindings = $api['collections']['bindings'];
$native = $api['collections']['native'];
$output = 'general:func:cli_arguments';
denied(fn() => Collection_IO::operations([$output=>'bad symbol'] + $native), 'Invalid collection ABI operation');
$join = $native['php:func:implode'] ?? $native['overload:2:hash<string,string>:php:func:implode']
    ?? $native['php:func:http_build_query'] ?? $native['overload:1:vector<float64>:php:func:http_build_query'] ?? $native[$output];
denied(fn() => Collection_IO::operations([$output=>$join, 'overload:1:vector<float64>:php:func:http_build_query'=>$join] + $native), 'Incompatible collection ABI signature');
denied(fn() => Collection_IO::operations([$output=>$native[$output]]), 'Incomplete collection ABI');
$build = new Library_Build($config, "$dir/native-layout/facts.json", $work, false);
mkdir("$work/app");
file_put_contents("$work/app/main.phs", "echo 1;\n");
$open = function (bool $library, ?string $package) use ($build, $work): compilation_session {
    $app = ['name'=>'fields', 'sources'=>['main.phs']];
    if ($library) $app['kind'] = 'library';
    if ($package !== null) $app['dependencies'] = ['collections'=>['path'=>$package]];
    file_put_contents("$work/app/module.json", json_encode($app, JSON_THROW_ON_ERROR));
    return $build->session("$work/app", "$work/objects");
};
$providers = ['collections'=>$pin];
if (isset($config->collections['fields'])) $providers['runtime-fields'] = $config->collections['fields'];
foreach ([false, true] as $library) {
    $implicit = $open($library, null);
    $explicit = $open($library, "$dir/collections");
    foreach ([$implicit, $explicit] as $session) {
        if ($session->library_providers !== $providers || $session->type_availability->standard_collections !== $bindings
            || $session->type_availability->explicit_collections !== ($session === $explicit)
            || count($session->entry->dependencies) !== count($providers) + (int)!$library) throw new \RuntimeException('Ambiguous SDK dependency');
    }
    $types = $implicit->type_availability;
    if ($types->byte_operations || $types->runtime_function('func:__scpp_bytes', flavor::php)
        || $types->imported('func:fields\\split_fields') || $types->imported('func:fields\\check_split')
        || $types->imported('func:join_strings') || $types->imported('func:fields\\field_capacity')
        || isset($providers['runtime-fields']) !== ($types->imported('func:fields\\join_strings') instanceof library_function)) {
        throw new \RuntimeException('Unexpected SDK field visibility');
    }
    if ($implicit->binding_digest() === $explicit->binding_digest()) throw new \RuntimeException('Visibility missing from cache identity');
}

// Re-pin each modified provider and SDK so failures exercise the semantic checks.
$trial = "$work/trial";
mkdir($trial);
foreach ($api['files'] as $name => $digest) {
    if (!is_dir(dirname("$trial/$name"))) mkdir(dirname("$trial/$name"), 0777, true);
    copy("$dir/$name", "$trial/$name");
}
$checks = ['closure','previous-owner','abi','layout','constraint','roles','replace-role','replace-effect','replace-field','replace-key','method',
    'position','position-effect','projection','archive'];
foreach ($checks as $case) {
    $changed = $row;
    $vector = $bindings['vector'];
    $map = $bindings['hash'];
    switch ($case) {
        case 'closure': $changed['requires']['extra'] = $pin; $error = 'collections closure'; break;
        case 'previous-owner':
            $changed['target'] = PHP_OS_FAMILY . '-' . php_uname('m') . '-lp64-c-i64-v1';
            $error = 'Incompatible library: collections';
            break;
        case 'abi': $changed['value_abis']['string'] = $pin; $error = 'canonical value ABI'; break;
        case 'layout': $changed['records'][$map]['fields'] = array_reverse($changed['records'][$map]['fields']); $error = 'SDK layout'; break;
        case 'constraint': $changed['records'][$map]['binders'] = array_reverse($changed['records'][$map]['binders']); $error = 'SDK record'; break;
        case 'roles': unset($changed['records'][$map]['roles']['Map']); $error = 'SDK role'; break;
        case 'replace-role': unset($changed['records'][$map]['roles']['IndexReplaceable']); $error = 'SDK role'; break;
        case 'replace-effect': $changed['records'][$map]['methods']['replace']['projection']['mutates_receiver'] = false;
            $error = 'SDK replacement'; break;
        case 'replace-field': unset($changed['records'][$map]['methods']['replace']['projection']['vectors']['values']);
            $error = 'SDK replacement'; break;
        case 'replace-key': $changed['records'][$map]['methods']['replace']['parameters']['key'][0] = 'V';
            $error = 'SDK operation'; break;
        case 'method': unset($changed['records'][$vector]['methods']['resize']); $error = 'SDK operation'; break;
        case 'position': unset($changed['records'][$map]['methods']['position']); $error = 'SDK internal'; break;
        case 'position-effect': $changed['records'][$map]['methods']['position']['projection']['mutates_receiver'] = true;
            $error = 'SDK internal'; break;
        case 'projection': $changed['records'][$map]['fields']['keys2'] = $changed['records'][$map]['fields']['keys'];
            unset($changed['records'][$map]['fields']['keys']); $error = 'storage projection'; break;
        case 'archive': $error = 'Missing or stale archive'; break;
    }
    $bytes = json_encode($changed, JSON_THROW_ON_ERROR);
    $new = hash('sha256', $bytes);
    $stage = "$trial/collections/$new";
    mkdir($stage, 0777, true);
    file_put_contents("$stage/interface.json", $bytes);
    foreach ($row['archives'] as $hash) {
        if ($case !== 'archive') copy("$base/$hash.a", "$stage/$hash.a");
    }
    file_put_contents("$trial/collections/module.json", json_encode(['name'=>'collections','kind'=>'archive','publication'=>$new], JSON_THROW_ON_ERROR));
    $api['collections']['publication'] = $new;
    $bytes = json_encode($api, JSON_THROW_ON_ERROR);
    $test = hash('sha256', $bytes);
    file_put_contents("$trial/interface.json", $bytes);
    rename($trial, "$work/$test");
    denied(fn() => Installed_Sdk::resolve(['root'=>$work, 'sha256'=>$test]), $error);
    if ($case === 'layout') denied(fn() => $open(false, "$work/$test/collections"), 'Conflicting standard collections provider');
    rename("$work/$test", $trial);
}
// Restore the exact published bytes. Decoding and re-encoding can change the archive pin.
$api = json_decode(file_get_contents("$dir/interface.json"), true, flags: JSON_THROW_ON_ERROR);
if (!is_dir("$trial/collections/$pin")) mkdir("$trial/collections/$pin");
copy("$dir/collections/module.json", "$trial/collections/module.json");
copy("$base/interface.json", "$trial/collections/$pin/interface.json");
foreach ($row['archives'] as $hash) copy("$base/$hash.a", "$trial/collections/$pin/$hash.a");
$probes = [
    ['vector', 'projection', 'fresh_append', 1, 'fresh append'],
    ['hash', 'projection', 'fresh_append', true, 'fresh append'],
    ['vector', 'projection', 'values', 'absent', 'storage projection'],
    ['hash', 'projection', 'values', 'keys', 'storage projection'],
    ['vector', 'projection', 'position', 'position', 'storage projection'],
    ['hash', 'projection', 'position', 'size', 'storage projection'],
    ['hash', 'internal', 'insert_initial', ['void', 0, 1], 'SDK internal'],
    ['hash', 'operations', 'insert_initial', ['void', 1, 0], 'SDK internal'],
    ['hash', 'internal', 'position', ['int', 0], 'SDK internal'],
    ['hash', 'operations', 'position', ['int', 1], 'SDK internal'],
    ['vector', null, 'writable_iteration', 1, 'SDK access permissions'],
    ['hash', null, 'element_access', false, 'SDK access permissions'],
];
foreach ($probes as [$family, $container, $field, $value, $error]) {
    $changed = $api;
    if ($container === null) $changed['collections']['requirements'][$family][$field] = $value;
    else $changed['collections']['requirements'][$family][$container][$field] = $value;
    denied(fn() => Installed_Sdk::validate_collections("$trial/collections", $changed['collections']), $error);
    $bytes = json_encode($changed, JSON_THROW_ON_ERROR);
    $test = hash('sha256', $bytes);
    file_put_contents("$trial/interface.json", $bytes);
    rename($trial, "$work/$test");
    denied(fn() => Installed_Sdk::resolve(['root'=>$work, 'sha256'=>$test]), $error);
    rename("$work/$test", $trial);
}
$field_checks = [];
if (isset($providers['runtime-fields'])) {
    $id = $providers['runtime-fields'];
    $folder = "$dir/runtime-fields/$id";
    $original = json_decode(file_get_contents("$folder/interface.json"), true, flags: JSON_THROW_ON_ERROR);
    // The provider must not re-enter its own roles through native bootstrap calls.
    $bootstrap = $api['collections'];
    unset($bootstrap['aliases'], $bootstrap['fields']);
    $bootstrap['bootstrap_roles'] = true;
    $open(false, null);
    $session = (new Module_Loader($dir, null, Installed_Sdk::fingerprint(), $bootstrap))->load("$work/app/module.json");
    $collections = in_array($bootstrap['role_profile'] ?? null, ['collections-v3', 'numeric-v4', 'builders-v5'], true);
    $ordinary = $collections || ($bootstrap['role_profile'] ?? null) === 'ordinary-v2';
    $blocked = ['strrev', 'str_rot13', 'urlencode', 'rawurlencode', 'urldecode', 'rawurldecode'];
    if ($ordinary) array_push($blocked, 'str_contains', 'strpos', 'strstr', 'strchr', 'strspn', 'htmlspecialchars', 'str_replace', 'str_decrement');
    if (($bootstrap['role_profile'] ?? null) === 'builders-v5') {
        foreach (array_keys(array_diff_key(Authored_Roles::catalog('builders-v5'), Authored_Roles::catalog('numeric-v4'))) as $role) {
            if ($session->type_availability->allows_call(runtime_functions::resolve($role))) {
                throw new \RuntimeException("Bootstrap re-entered $role");
            }
        }
    }
    foreach ($blocked as $name) {
        if ($session->type_availability->allows_call(runtime_functions::resolve("php:func:$name"))) {
            throw new \RuntimeException("Bootstrap re-entered $name");
        }
    }
    $field_checks = ['stale','wrong-provider','missing-export','wrong-result','wrong-mode','bad-arity','missing-archive','native-fallback','unknown-alias','same-signature','untrusted','effect','scalar-mode','scalar-result'];
    if ($collections) array_push($field_checks, 'hash-provider','hash-selector','hash-write');
    if ($collections) {
        array_push($field_checks, 'query-withdrawn', 'query-arity', 'query-group');
    }
    if ($ordinary) array_push($field_checks, 'role-profile', 'downgrade', 'bool-marker', 'sentinel-input',
        'nullable-output', 'writable-count', 'false-payload', 'bool-mode', 'alias-policy');
    if (($api['collections']['role_profile'] ?? null) === 'builders-v5') {
        array_push($field_checks, 'builder-mode', 'builder-identity', 'builder-create', 'builder-alias');
    }
    foreach ($field_checks as $case) {
        $profile = $api['collections'];
        $changed = $original;
        switch ($case) {
            case 'builder-mode':
                $changed['functions']['fields\\text_builder_clear']['parameters'][0]['mode'] = 'readonly_reference';
                $error = 'field parameter';
                break;
            case 'builder-identity':
                $changed['functions']['fields\\text_builder_append_string']['parameters'][0]['type'] = 'string_parts_builder';
                $error = 'field export';
                break;
            case 'builder-create':
                $changed['functions']['fields\\string_parts_builder_create']['result'] = 'text_builder';
                $error = 'field export';
                break;
            case 'builder-alias':
                $profile['aliases']['general:func:text_builder_take_string'] = ['text_builder_to_string'];
                $error = 'field alias';
                break;
            case 'query-withdrawn':
                $role = 'overload:2:vector<int64>:php:func:http_build_query';
                unset($profile['aliases'][$role]);
                $profile['native'][$role] = 'scpp_query';
                $error = 'Conflicting SDK field provider';
                break;
            case 'query-group':
                $profile['native']['php:func:http_build_query'] = 'scpp_query';
                $error = 'Conflicting SDK field provider';
                break;
            case 'query-arity':
                $profile['aliases']['overload:2:vector<int64>:php:func:http_build_query'] = ['query_ints_mode'];
                $error = 'field alias';
                break;
            case 'hash-provider':
                $profile['native']['overload:2:hash<string,int64>:php:func:implode'] = 'scpp_join_hash';
                $error = 'Conflicting SDK field provider';
                break;
            case 'hash-selector':
                $changed['functions']['fields\\implode_integer_keys']['parameters'][1]['type'] = 'hash<string,string>';
                $error = 'field export';
                break;
            case 'hash-write':
                $changed['functions']['fields\\implode_integer_keys']['parameters'][1]['mode'] = 'reference';
                $error = 'Invalid parameter';
                break;
            case 'role-profile': $profile['role_profile'] = 'future'; $error = 'Unknown SDK role profile'; break;
            case 'downgrade': unset($profile['role_profile']); $error = 'field alias'; break;
            case 'bool-marker': $changed['functions']['fields\\has_prefix']['abi'] = 'managed-v1'; $error = 'Invalid exported signature'; break;
            case 'sentinel-input': $changed['functions']['fields\\span_window']['parameters'][3]['type'] = 'result_or_false<int64>'; $error = 'Invalid parameter'; break;
            case 'nullable-output': $changed['functions']['fields\\span_window']['result'] = 'nullable<int64>'; $error = 'Invalid exported signature'; break;
            case 'writable-count': $changed['functions']['fields\\replace_counted']['parameters'][3]['mode'] = 'value'; $error = 'Invalid exported signature'; break;
            case 'false-payload': $changed['functions']['fields\\decode_hex']['result'] = 'result_or_false<int64>'; $error = 'field export'; break;
            case 'bool-mode': $changed['functions']['fields\\newline_breaks']['parameters'][1]['mode'] = 'reference'; $error = 'Invalid parameter'; break;
            case 'alias-policy': $profile['aliases']['php:func:strchr'] = $profile['aliases']['php:func:stristr']; $error = 'field alias'; break;
            case 'stale': $error = 'fields binding'; break;
            case 'wrong-provider': $changed['requires']['collections'] = $id; $error = 'fields closure'; break;
            case 'missing-export': unset($changed['functions']['fields\\join_strings']); $error = 'field export'; break;
            case 'wrong-result': $changed['functions']['fields\\csv']['result'] = 'string'; $error = 'field export'; break;
            case 'wrong-mode': $changed['functions']['fields\\csv']['parameters'][0]['mode'] = 'value'; $error = 'Invalid parameter'; break;
            case 'bad-arity': array_pop($profile['aliases']['php:func:str_getcsv']); $error = 'field alias'; break;
            case 'missing-archive': $error = 'Missing or stale archive'; break;
            case 'native-fallback':
                unset($profile['aliases']['php:func:explode']);
                $profile['native']['php:func:explode'] = 'scpp_split_php';
                $error = 'Unexpected native SDK field operation';
                break;
            case 'same-signature': $profile['aliases']['php:func:strrev'] = ['encode_form']; $error = 'field alias'; break;
            case 'untrusted': $profile['aliases']['php:func:str_repeat'] = ['reverse_bytes']; $error = 'field alias'; break;
            case 'effect': $changed['functions']['fields\\reverse_bytes']['async'] = true; $error = 'Invalid exported signature'; break;
            case 'scalar-mode': $changed['functions']['fields\\reverse_bytes']['parameters'][0]['mode'] = 'value'; $error = 'Invalid parameter'; break;
            case 'scalar-result': $changed['functions']['fields\\reverse_bytes']['result'] = 'int64'; $error = 'field export'; break;
            case 'unknown-alias': $profile['aliases']['unknown'] = ['csv']; $error = 'field alias'; break;
        }
        $bytes = json_encode($changed, JSON_THROW_ON_ERROR);
        $new = hash('sha256', $bytes);
        $root = "$work/$case/runtime-fields";
        mkdir("$root/$new", 0777, true);
        file_put_contents("$root/$new/interface.json", $bytes);
        foreach ($original['archives'] as $hash) {
            if ($case !== 'missing-archive') copy("$folder/$hash.a", "$root/$new/$hash.a");
        }
        file_put_contents("$root/module.json", json_encode(['name'=>'runtime-fields','kind'=>'archive','publication'=>$new], JSON_THROW_ON_ERROR));
        if ($case !== 'stale') $profile['fields'] = $new;
        denied(fn() => Installed_Sdk::validate_fields($root, $profile), $error);
    }
}
echo 'Collections SDK activation, visibility, conflict and ', count($checks) + count($probes) + count($field_checks), " re-pinned checks passed\n";
