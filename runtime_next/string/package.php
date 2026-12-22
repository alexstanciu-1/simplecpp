<?php
declare(strict_types=1);
namespace scpp\compiler;

require_once dirname(__DIR__, 2) . '/compiler/boot.php';
require_once dirname(__DIR__, 2) . '/compiler/host/sdk.php';

[, $action, $output] = $argv;
if ($action === 'check') {
    // Diagnostic inspection of a local publication. The build driver always requires its own pin.
    echo Installed_Sdk::resolve(['root'=>realpath($output), 'sha256'=>trim(file_get_contents("$output/current"))]), "\n";
    exit;
}
require_once __DIR__ . '/publish.php';
require_once "$root/compiler/host/native_build.php";
[, , , $mode, $source, $metadata] = $argv;
$collections = $action === 'publish-collections';
if ($collections) Generic_Policy::select_compact(true);
check(($collections || $action === 'publish') && in_array($mode, ['cpp','llvm'], true) && Generic_Policy::compact_buffers(), 'build');
if (!is_dir($output)) mkdir($output, 0777, true);
$output = realpath($output);
$lock = fopen("$output/publish.lock", 'c');
if (!$lock || !flock($lock, LOCK_EX)) throw new \RuntimeException('SDK lock failed');
$facts = "$root/build/clang/native-layout/facts.json";
$work = "$output/work";
$dir = "$work/library-$mode";
$flags = ['-O2','-std=c++23','-stdlib=libc++','-Wno-override-module','-Wno-unused-command-line-argument',
    "-I$dir", '-I' . __DIR__, "-I$root/compiler/05_backend/native", "-I$root/runtime/generated/private",
    "-I$root/runtime/generated/public", "-I$root/runtime/src", "-I$root/runtime/src/sequence"];
if (getenv('SANITIZE') === '1') array_push($flags, '-fsanitize=address,undefined', '-fno-sanitize-recover=all');
$config = native_toolchain_configuration::from_fields(['cxx'=>'clang++','flags'=>$flags]);
$builder = new Library_Build($config, $facts, $work, $mode === 'llvm');
$session = (new Module_Loader())->load("$source/module.json");
check($session->type_availability->library === 'sdktext', 'SDK module');
$report = $builder->publish($session, $work, $output,
    function ($program, $unit, $dir) use ($mode, $metadata, $root, $facts, $collections) {
        bind_storage($mode, $dir, $metadata, emit_storage($program, $unit, $mode), $collections);
        foreach (Installed_Sdk::HEADERS as $name) {
            $dest = "$dir/scpp/$name";
            if (!is_dir(dirname($dest))) mkdir(dirname($dest), 0777, true);
            Library_Build::write($dest, file_get_contents("$root/runtime/generated/public/scpp/$name"));
        }
        Library_Build::write("$dir/scpp/detail/qualification_scalar.hpp", file_get_contents("$root/runtime/src/numeric/scalar_semantics.hpp"));
        if (!is_dir("$dir/native-layout")) mkdir("$dir/native-layout");
        Library_Build::write("$dir/native-layout/facts.json", file_get_contents($facts));
        Library_Build::write("$dir/boot.hpp", file_get_contents(__DIR__ . '/boot.hpp'));
        Library_Build::write("$dir/scpp/detail/buffer_boot.hpp", file_get_contents(__DIR__ . '/storage.hpp'));
        $objects = ['provider.o'=>'provider.cpp', 'client.o'=>__DIR__.'/llvm_client.cpp',
            'arithmetic.o'=>"$root/runtime/src/numeric/arithmetic.cpp",
            'key_hash.o'=>"$root/runtime/src/hash/key_hash.cpp",
            'output.o'=>"$root/runtime/src/output/output.cpp", 'entry.o'=>__DIR__.'/entry.cpp',
            'format.o'=>__DIR__.'/format.cpp', 'main.o'=>__DIR__.'/main.cpp'];
        $objects += ['boot.o'=>__DIR__.'/boot.cpp', 'optional_buffer.o'=>__DIR__.'/optional_buffer.cpp'];
        if ($collections) {
            if (!is_dir("$dir/scpp/str")) mkdir("$dir/scpp/str");
            foreach (['checked_byte_view', 'string_byte_slice'] as $name) {
                Library_Build::write("$dir/scpp/str/$name.hpp", file_get_contents(__DIR__ . "/$name.hpp"));
            }
            // Publish the ordinary pinned nullable carrier without importing the legacy runtime.
            foreach (['input', 'render', 'render_sequences'] as $part) require_once "$root/tools/api_generator/php/$part.php";
            $header = $body = '';
            $native = json_decode(file_get_contents($facts), true, flags: JSON_THROW_ON_ERROR)['fixed_integers']['int64'];
            foreach (['string','int64'] as $payload) {
                [$decl, $impl] = \Scpp\Api\renderCarrier(['types'=>[['name'=>'int64'] + $native]],
                    ['name'=>'nullable_' . $payload, 'payload'=>$payload, 'family'=>'nullable', 'extraction'=>'implicit'],
                    literalFailure: 'scpp_boot::raise');
                $header .= $decl;
                $body .= $impl;
            }
            Library_Build::write("$dir/scpp/carriers.hpp", "#pragma once\n#include <scpp/core/scalars.hpp>\n#include <scpp/string.hpp>\nnamespace scpp {\n$header}\n");
            Library_Build::write("$dir/nullable.cpp", "#include \"boot.hpp\"\n#include <scpp/carriers.hpp>\n#include <sequence/carrier_semantics.hpp>\n"
                . "namespace scpp {\n$body}\n#include \"$root/compiler/05_backend/emit_llvm/native/nullable_string.inc\"\n");
            $objects['nullable.o'] = 'nullable.cpp';
            $objects += bind_ordinal($dir, $root, $facts, $mode);
            Library_Build::write("$dir/scpp/owner_access.hpp", file_get_contents("$root/runtime/generated/public/scpp/owner_access.hpp"));
            Library_Build::write("$dir/scpp/exception.hpp", "#include \"../boot.hpp\"\n" . file_get_contents("$root/runtime/generated/public/scpp/exception.hpp"));
            $objects['exception.o'] = __DIR__ . '/exception.cpp';
            $objects += ['collection_io.o'=>__DIR__.'/collection_io.cpp', 'owner.o'=>__DIR__.'/owner.cpp',
                'owners.o'=>"$root/compiler/05_backend/emit_llvm/native/owners.cpp"];
        }
        if ($mode === 'llvm') $objects['storage.o'] = 'storage.ll';
        return ['objects'=>$objects, 'support'=>['main.o'], 'interface'=>Installed_Sdk::contract()];
    });
$contract = $report['interface'];
require_once __DIR__ . '/modules.php';
$bridges = [];
require_once __DIR__ . '/generated_modules.php';
$modules = $collections ? publish_modules($builder, $dir, $root, $bridges) + publish_generated_modules($builder, $dir, $root) : [];
Library_Build::write("$dir/module.json", json_encode(Installed_Sdk::manifest($modules), JSON_THROW_ON_ERROR));
$files = [];
$symbols = $collections && getenv('SANITIZE') !== '1'
    ? sdk_optimization_roles(json_decode(file_get_contents($metadata), true, flags: JSON_THROW_ON_ERROR)) : [];
if ($symbols) sdk_publish_optimization($dir, $mode, $flags, $symbols);
foreach (Installed_Sdk::files($collections, (bool)$symbols, $collections, $modules) as $name) $files[$name] = hash_file('sha256', "$dir/$name");
$api = ['schema'=>2, 'module'=>'runtime', 'target'=>library_package::target(),
    'contract'=>$contract, 'backend'=>$mode, 'functions'=>[], 'requires'=>[],
    'supplies'=>['string'=>Installed_Sdk::fingerprint()], 'files'=>$files];
if ($collections) {
    if ($modules) $api['modules'] = $modules;
    // Bootstrap against this generation's string headers and LLVM support. The
    // ordinary package has no SDK imports until it becomes part of the SDK.
    $fields = "$work/fields-$mode";
    $package = "$fields/collections";
    $session = (new Module_Loader())->load("$root/runtime_next/src/collections/module.json");
    $session->bind_value_abi(Installed_Sdk::fingerprint());
    $publisher = new Library_Build($config, "$dir/native-layout/facts.json", $work, $mode === 'llvm');
    $published = $publisher->publish($session, "$work/collections", $package);
    $pin = basename(dirname($published['interface']));
    $profile = json_decode(file_get_contents(__DIR__ . '/collections.json'), true, flags: JSON_THROW_ON_ERROR);
    $profile['native'] += $bridges;
    $api['collections'] = ['publication'=>$pin] + $profile;
    $provider = Installed_Sdk::validate_collections($package, $api['collections']);
    require_once __DIR__ . '/fields.php';
    $archive = publish_fields($dir, $fields, $mode, $api['collections'], $flags);
    $api['files']['provider.a'] = hash_file('sha256', $archive);
}
$bytes = json_encode($api, JSON_THROW_ON_ERROR);
$hash = hash('sha256', $bytes);
if (!is_dir("$output/$hash")) {
    $stage = "$output/.pending-" . bin2hex(random_bytes(6));
    foreach (array_keys($files) as $name) {
        if (!is_dir(dirname("$stage/$name"))) mkdir(dirname("$stage/$name"), 0777, true);
        if (!copy($collections && $name === 'provider.a' ? $archive : "$dir/$name", "$stage/$name")) throw new \RuntimeException("Cannot stage $name");
    }
    if ($collections) {
        $dest = "$stage/collections/$pin";
        mkdir($dest, 0777, true);
        foreach ([$published['interface'], ...$provider->artifacts] as $file) {
            if (!copy($file, $dest . '/' . basename($file))) throw new \RuntimeException('Cannot stage collections');
        }
        Library_Build::write("$stage/collections/module.json", file_get_contents("$package/module.json"));
    }
    Library_Build::write("$stage/interface.json", $bytes);
    if (!rename($stage, "$output/$hash")) throw new \RuntimeException('SDK rename failed');
}
$generation = Installed_Sdk::resolve(['root'=>$output,'sha256'=>$hash]);
Library_Build::write("$output/current", $hash);
echo "$generation\n";
