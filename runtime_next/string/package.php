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
// The standard build reuses one publication root across module profiles.
// Keep module-specific generated headers and archives in separate build trees.
$standard = $collections && ($argv[6] ?? null) === '--standard';
$work = "$output/work";
if ($standard) $work .= '/' . hash_file('sha256', "$root/build/clang/runtime-publication.json");
$dir = "$work/library-$mode";
$flags = ['-O2','-std=c++23','-stdlib=libc++','-Wno-override-module','-Wno-unused-command-line-argument',
    "-I$dir", "-I$root/runtime_next/native", '-I' . __DIR__, "-I$root/compiler/05_backend/native", "-I$root/runtime/generated/private",
    "-I$root/runtime/generated/public", "-I$root/runtime/src", "-I$root/runtime/src/sequence",
    "-I$root/runtime/src/boxed", "-I$root/runtime/src/hash", "-I$root/runtime/src/ownership",
    "-I$root/runtime/src/datetime", "-I$root/runtime/src/json", "-I$root/runtime/src/numeric"];
if ($collections && runtime_functions::resolve('general:func:regex_test')) $flags[] = "-I$root/build/clang/regex-deps";
if (getenv('SANITIZE') === '1') array_push($flags, '-fsanitize=address,undefined', '-fno-sanitize-recover=all');
$config = native_toolchain_configuration::from_fields(['cxx'=>'clang++','flags'=>$flags]);
$builder = new Library_Build($config, $facts, $work, $mode === 'llvm');
$session = (new Module_Loader())->load("$source/module.json");
check($session->type_availability->library === 'sdktext', 'SDK module');
$plan = $algorithms = [];
if ($collections) {
    require_once __DIR__ . '/boxed.php';
    [$plan] = sdk_runtime_plan($root);
    $algorithms = \Scpp\Api\collectionAlgorithms($plan);
}
try {
    $report = $builder->publish($session, $work, $output, function ($program, $unit, $dir) use ($mode, $metadata, $root, $facts, $collections, $algorithms) {
        bind_storage($mode, $dir, $metadata, emit_storage($program, $unit, $mode), $collections);
        $tasks = $collections && type_registry::HAS_ASYNC_FRAMES;
        $headers = $tasks ? [...Installed_Sdk::HEADERS, ...Installed_Sdk::TASK_HEADERS] : Installed_Sdk::HEADERS;
        if ($collections) array_push($headers, 'fixed_array.hpp', 'detail/weak_identity_table.hpp', 'detail/hash_storage.hpp', 'detail/concrete_index.hpp');
        if ($collections && type_registry::HAS_MT_SEGMENTS) {
            $headers[] = 'mt_segment.hpp';
        }
        if ($collections && type_registry::POSITION_INDEX_KEYS) {
            array_push($headers, 'position_index.hpp', 'detail/trivial_append_cursor.hpp');
        }
        foreach ($headers as $name) {
            $dest = "$dir/scpp/$name";
            if (!is_dir(dirname($dest))) mkdir(dirname($dest), 0777, true);
            Library_Build::write($dest, file_get_contents("$root/runtime/generated/public/scpp/$name"));
        }
        Library_Build::write("$dir/scpp/detail/qualification_scalar.hpp", file_get_contents("$root/runtime/src/numeric/scalar_semantics.hpp"));
        if (!is_dir("$dir/native-layout")) mkdir("$dir/native-layout");
        Library_Build::write("$dir/native-layout/facts.json", file_get_contents($facts));
        Library_Build::write("$dir/boot.hpp", file_get_contents(__DIR__ . '/boot.hpp'));
        Library_Build::write("$dir/scpp/detail/buffer_boot.hpp", file_get_contents(__DIR__ . '/storage.hpp'));
        $objects = ['integer_error.o'=>"$root/compiler/05_backend/emit_llvm/native/integer_error.cpp", 'provider.o'=>'provider.cpp', 'client.o'=>__DIR__.'/llvm_client.cpp',
            'arithmetic.o'=>"$root/runtime/src/numeric/arithmetic.cpp",
            'key_hash.o'=>"$root/runtime/src/hash/key_hash.cpp",
            'output.o'=>"$root/runtime/src/output/output.cpp", 'entry.o'=>__DIR__.'/entry.cpp', 'entry_exit.o'=>"$root/runtime/src/entry/entry.cpp",
            'format.o'=>__DIR__.'/format.cpp', 'main.o'=>"$root/compiler/05_backend/emit_llvm/native/entry.cpp"];
        $objects += ['boot.o'=>__DIR__.'/boot.cpp', 'optional_buffer.o'=>__DIR__.'/optional_buffer.cpp'];
        if ($collections && type_registry::HAS_MT_SEGMENTS) {
            $objects += ['segments.o'=>"$root/runtime/src/mt/segments.cpp", 'parallel.o'=>__DIR__.'/segments.cpp'];
        }
        if ($tasks) {
            $objects += ['scheduler.o'=>"$root/runtime/src/async/task.cpp", 'tasks.o'=>"$root/compiler/05_backend/emit_llvm/native/tasks.cpp"];
        }
        require_once __DIR__ . '/cli.php';
        $objects += publish_cli($dir, $root, $collections);
        if ($collections) {
            if (!is_dir("$dir/scpp/str")) mkdir("$dir/scpp/str");
            foreach (['checked_byte_view', 'string_byte_slice'] as $name) {
                Library_Build::write("$dir/scpp/str/$name.hpp", file_get_contents(__DIR__ . "/$name.hpp"));
            }
            foreach ($algorithms as $path => $content) Library_Build::write("$dir/$path", $content);
            require_once __DIR__ . '/carriers.php';
            $objects += publish_value_carriers($dir, $root);
            if (type_registry::POSITION_INDEX_KEYS) {
                $code = "#include <scpp/position_index.hpp>\n#include <hash/position_index_impl.hpp>\n";
                foreach (type_registry::POSITION_INDEX_KEYS as $key => $_) {
                    $code .= "template class scpp::position_index<{$key}_t>;\n";
                }
                Library_Build::write("$dir/position_index.cpp", $code);
                $objects['position_index.o'] = 'position_index.cpp';
            }
            $objects['standalone_storage.o'] = "$root/runtime/src/hash/standalone_storage.cpp";
            $objects['weak_tables.o'] = "$root/compiler/05_backend/emit_llvm/native/weak_tables.cpp";
            $objects['sparse_buffer.o'] = "$root/compiler/05_backend/emit_llvm/native/sparse_buffer.cpp";
            require_once __DIR__ . '/scalar_text.php';
            $objects += publish_scalar_text($dir, $root);
            require_once "$root/compiler/05_backend/emit_llvm/unit.php";
            Library_Build::write("$dir/fixed.cpp", Scalar_Llvm::runtime_adapters(Fixed_Operations::bindings()));
            $objects['fixed.o'] = 'fixed.cpp';
            $objects += publish_diagnostic_output($dir, $root);
            $objects += publish_boxes($dir, $root);
            $objects += bind_ordinal($dir, $root, $facts, $mode);
            Library_Build::write("$dir/scpp/owner_access.hpp", file_get_contents("$root/runtime/generated/public/scpp/owner_access.hpp"));
            Library_Build::write("$dir/scpp/exception.hpp", "#include \"../boot.hpp\"\n" . file_get_contents("$root/runtime/generated/public/scpp/exception.hpp"));
            $objects['exception.o'] = __DIR__ . '/exception.cpp';
            $objects['owner_access.o'] = "$root/runtime/src/ownership/owner_access.cpp";
            $objects['fixed_array.o'] = "$root/runtime/src/sequence/fixed_array.cpp";
            $objects += ['decimal.o'=>"$root/runtime_next/native/decimal.cpp", 'collection_io.o'=>__DIR__.'/collection_io.cpp', 'owner.o'=>__DIR__.'/owner.cpp',
                'owners.o'=>"$root/compiler/05_backend/emit_llvm/native/owners.cpp"];
        }
        if ($mode === 'llvm') $objects['storage.o'] = 'storage.ll';
        return ['objects'=>$objects, 'support'=>['main.o','integer_error.o'], 'interface'=>Installed_Sdk::contract()];
    });
} catch (\UnexpectedValueException $error) {
    fwrite(STDERR, $error->getMessage() . ". Check $metadata against the SDK provider declarations and rebuild.\n");
    exit(1);
}
$contract = $report['interface'];
require_once __DIR__ . '/modules.php';
$bridges = [];
if ($collections) {
    // Bootstrap against this generation's string headers and LLVM support. The
    // ordinary package has no SDK imports until it becomes part of the SDK.
    $fields = "$work/fields-$mode";
    $package = "$fields/collections";
    $session = (new Module_Loader())->load("$root/runtime_next/src/collections/module.json");
    foreach ($session->entry->sources as $unit) {
        if (in_array(basename($unit->disk_path), ['vector.phs', 'hash.phs'], true)) $session->authorize_buffer_operations($unit);
    }
    $session->bind_value_abi(Installed_Sdk::fingerprint());
    $publisher = new Library_Build($config, "$dir/native-layout/facts.json", $work, $mode === 'llvm');
    $published = $publisher->publish($session, "$work/collections", $package, runtime_guards: true);
    $pin = basename(dirname($published['interface']));
    $profile = json_decode(file_get_contents(__DIR__ . '/collections.json'), true, flags: JSON_THROW_ON_ERROR);
    $profile['role_profile'] = 'builders-v5';
    $profile['aliases'] = Authored_Roles::catalog();
    $mapping = Installed_Sdk::validate_collections($package, ['publication'=>$pin] + $profile);
    $map = $mapping->records[$profile['bindings']['hash']];
}
require_once __DIR__ . '/generated_modules.php';
$modules = $collections ? publish_modules($builder, $dir, $root, $bridges, $map) + publish_generated_modules($builder, $dir, $root, $bridges) : [];
foreach (array_keys($modules) as $alias) {
    foreach (Sdk_Modules::dependencies($alias) as $dependency) {
        if (!is_dir(dirname("$dir/$dependency"))) mkdir(dirname("$dir/$dependency"), 0777, true);
        // Materialize the configured artifact, never its build-tree symlink.
        $bytes = file_get_contents("$root/build/clang/$dependency");
        if ($bytes === false) throw new \RuntimeException("Missing configured SDK dependency $dependency");
        Library_Build::write("$dir/$dependency", $bytes);
    }
}
Library_Build::write("$dir/module.json", json_encode(Installed_Sdk::manifest($modules), JSON_THROW_ON_ERROR));
$files = [];
if ($collections) {
    require_once __DIR__ . '/independent.php';
    $independent = Independent_Operations::publish($dir, $modules, $flags);
}
$symbols = $collections && getenv('SANITIZE') !== '1'
    ? sdk_optimization_roles(json_decode(file_get_contents($metadata), true, flags: JSON_THROW_ON_ERROR)) : [];
if ($symbols) sdk_publish_optimization($dir, $mode, $flags, $symbols);
$selected = ['scpp/cli/argument_count.hpp'=>true];
if ($collections) {
    $selected += array_filter([
        'independent.a'=>true,
        'optimization.json'=>(bool)$symbols, 'scpp/str/checked_byte_view.hpp'=>true, 'scpp/php/string.hpp'=>true,
        'scpp/mt_segment.hpp'=>type_registry::HAS_MT_SEGMENTS,
        'scpp/async/frame.hpp'=>type_registry::HAS_ASYNC_FRAMES, 'scpp/fixed_array.hpp'=>true,
        'scpp/position_index.hpp'=>(bool)type_registry::POSITION_INDEX_KEYS,
        'scpp/detail/weak_identity_table.hpp'=>true,
        'scpp/encoder.hpp'=>isset($plan['structural_encoder']), 'scpp/boxed.hpp'=>sdk_boxed($plan),
    ]) + array_fill_keys(array_keys($algorithms), true);
}
foreach (Installed_Sdk::files($collections, $modules, $selected) as $name) $files[$name] = hash_file('sha256', "$dir/$name");
$api = ['schema'=>$collections ? 3 : 2, 'module'=>'runtime', 'target'=>library_package::target(),
    'contract'=>$contract, 'backend'=>$mode, 'functions'=>[], 'requires'=>[],
    'supplies'=>['string'=>Installed_Sdk::fingerprint()], 'files'=>$files];
if ($collections) {
    if ($modules) $api['modules'] = $modules;
    $profile['native'] += $bridges;
    if (type_registry::HAS_MT_SEGMENTS) $profile['segment_storage'] = true;
    if (type_registry::POSITION_INDEX_KEYS) $profile['position_index_keys'] = type_registry::POSITION_INDEX_KEYS;
    $api['collections'] = ['publication'=>$pin] + $profile;
    $provider = Installed_Sdk::validate_collections($package, $api['collections']);
    $api['fixed'] = Installed_Sdk::fixed_contract();
    $api['independent'] = $independent;
    $bootstrap = $api['collections'];
    unset($bootstrap['aliases']);
    $bootstrap['bootstrap_roles'] = true;
    $session = (new Module_Loader($fields, null, Installed_Sdk::fingerprint(), $bootstrap))
        ->load("$root/runtime_next/src/fields/module.json");
    require_once "$root/runtime_next/qualify.php";
    $native = "$root/runtime_next/native";
    $metadata = "$root/runtime_next/metadata/fields.json";
    $probe = "$work/fields-abi";
    if (!is_dir($probe)) mkdir($probe, 0777, true);
    $plan = \qualify(json_decode(file_get_contents($metadata), true, flags: JSON_THROW_ON_ERROR), $probe, 'clang++', ["$native/decimal.cpp"]);
    $session->authorize_native_operations(native_abi_package::embedded($plan,
        [$metadata, "$root/runtime_next/qualify.php", "$native/decimal.hpp", "$native/decimal.cpp"]));
    $session->bind_value_abi(Installed_Sdk::fingerprint(), fixed: $api['fixed']['provider.a']);
    if ($mode === 'llvm') $session->select_independent_llvm($independent);
    foreach ($session->entry->sources as $unit) {
        $path = basename($unit->disk_path);
        if (in_array($path, ['builders.phs', 'split.phs', 'csv.phs', 'write.phs', 'bytes.phs', 'casing.phs', 'ranges.phs', 'transforms.phs', 'boolean.phs', 'search.phs', 'spans.phs', 'url.phs', 'decimal.phs', 'float_query.phs'], true)) $session->authorize_byte_operations($unit);
        if ($path === 'controls.phs') $controls = $unit;
    }
    if ($mode === 'cpp') {
        $field_config = native_toolchain_configuration::from_fields(['cxx'=>'clang++', 'flags'=>[...$flags, '-include', __DIR__ . '/sdk_value_error.hpp']]);
        $publisher = new Library_Build($field_config, "$dir/native-layout/facts.json", $work, false);
    }
    $field_report = $publisher->publish($session, "$work/fields", "$fields/runtime-fields", value_errors: $controls);
    $api['collections']['fields'] = basename(dirname($field_report['interface']));
    $functions = Installed_Sdk::validate_fields("$fields/runtime-fields", $api['collections']);
    foreach (['provider.a'=>"$dir/provider.a", 'libscpp_llvm_support.a'=>"$dir/libscpp_llvm_support.a"] as $owner => $file) {
        $symbols = sdk_llvm_command($dir, ['nm', '--defined-only', '-g', $file]);
        preg_match_all('/^\w+ [A-Z] (\w+)$/m', $symbols, $matches);
        $counts = array_count_values($matches[1]);
        foreach ($api['fixed'][$owner] as $symbol => $_) {
            check(($counts[$symbol] ?? 0) === 1, "Expected one definition of $symbol in $owner");
        }
    }
}
$bytes = json_encode($api, JSON_THROW_ON_ERROR);
$hash = hash('sha256', $bytes);
if (!is_dir("$output/$hash")) {
    $stage = "$output/.pending-" . bin2hex(random_bytes(6));
    foreach (array_keys($files) as $name) {
        if (!is_dir(dirname("$stage/$name"))) mkdir(dirname("$stage/$name"), 0777, true);
        if (!copy("$dir/$name", "$stage/$name")) throw new \RuntimeException("Cannot stage $name");
    }
    if ($collections) {
        // Ordinary archives carry their complete closure. Share identical installed bytes within this generation.
        $archives = [];
        foreach ($files as $name => $digest) {
            if (str_ends_with($name, '.a')) $archives[$digest] = "$stage/$name";
        }
        foreach (['collections'=>$provider, 'runtime-fields'=>$functions] as $name => $library) {
            $id = $library->providers[$name];
            $dest = "$stage/$name/$id";
            mkdir($dest, 0777, true);
            foreach (["$fields/$name/$id/interface.json", ...$library->artifacts] as $file) {
                $path = $dest . '/' . basename($file);
                $digest = pathinfo($file, PATHINFO_FILENAME);
                if (isset($archives[$digest]) && @link($archives[$digest], $path)) continue;
                if (!copy($file, $path)) throw new \RuntimeException("Cannot stage $name");
                if (str_ends_with($file, '.a')) $archives[$digest] = $path;
            }
            Library_Build::write("$stage/$name/module.json", file_get_contents("$fields/$name/module.json"));
        }
    }
    Library_Build::write("$stage/interface.json", $bytes);
    if (!rename($stage, "$output/$hash")) throw new \RuntimeException('SDK rename failed');
}
$generation = Installed_Sdk::resolve(['root'=>$output,'sha256'=>$hash]);
Library_Build::write("$output/current", $hash);
// Publish the trusted selection only after validating the complete immutable generation.
if ($standard) Library_Build::write("$output/selection.json", json_encode(['sha256'=>$hash], JSON_THROW_ON_ERROR));
echo "$generation\n";
