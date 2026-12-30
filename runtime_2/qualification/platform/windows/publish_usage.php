<?php

declare(strict_types=1);
namespace scpp\compiler;

// Focused Windows replay only. A complete Wide install still requires the managed child provider.
$root = __DIR__ . '/compiler';
require_once "$root/boot.php";
require_once "$root/metadata/sdk_target.php";
require_once "$root/host/library.php";
require_once "$root/host/native_build.php";
require_once "$root/05_backend/emit_llvm_2/target.php";

Llvm2_Target::process_peak_rss();
Llvm2_Target::process_current_rss();
$catalog = __DIR__ . '/runtime_2';
$runtime = json_decode(file_get_contents("$catalog/module.json"), true, flags: JSON_THROW_ON_ERROR);
if (isset($runtime['modules']['process'])) throw new \RuntimeException('Expected an unused process module');
$output = "$catalog/process";
$work = __DIR__ . '/usage-build';
$source = __DIR__ . '/process/usage.json';
Library_Build::write($source, json_encode(['name'=>'runtime-process', 'kind'=>'library',
    'sources'=>['peak.phs', 'current.phs']], JSON_THROW_ON_ERROR));
$facts = Sdk_Target::path();
$config = native_toolchain_configuration::scalar_target(['cxx'=>Native_Build::executable('clang'), 'flags'=>['-O1']], default_collections: true);
$config->bind_sdk($facts, $output);
$report = $config->with_storage(static function () use ($config, $facts, $work, $output, $source) {
    $libraries = new Library_Build($config, $facts, "$work/dependencies", true);
    $session = $libraries->session($source, $work);
    $session->type_availability->bind_runtime_process_engine(usage_only: true);
    return $libraries->publish($session, $work, $output);
});
$package = library_package::load($output, 'runtime-process', basename(dirname($report['interface'])), Llvm2_Target::abi());
Authored_Roles::runtime_process_usage($package);
$runtime['modules']['process'] = 'process';
Library_Build::write("$catalog/module.json", json_encode($runtime, JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR) . "\n");
