<?php
declare(strict_types=1);
namespace scpp\compiler;

define('STUDY_BUNDLE', true);
require_once dirname(__DIR__, 2) . '/compiler/boot.php';
require_once dirname(__DIR__, 2) . '/compiler/host/sdk.php';

require_once dirname(__DIR__, 2) . '/runtime_next/string/publish.php';
require_once "$root/compiler/host/native_build.php";
[, $output, $mode] = $argv;
$source = __DIR__;
$action = 'publish-collections';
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
    "-I$dir", '-I' . $root . '/runtime_next/string', "-I$root/compiler/05_backend/native", "-I$root/runtime/generated/private",
    "-I$root/runtime/generated/public", "-I$root/runtime/src", "-I$root/runtime/src/sequence",
    "-I$root/runtime/src/boxed", "-I$root/runtime/src/hash", "-I$root/runtime/src/ownership",
    "-I$root/runtime/src/datetime", "-I$root/runtime/src/json", "-I$root/runtime/src/numeric"];
if ($collections && runtime_functions::resolve('general:func:regex_test')) $flags[] = "-I$root/build/clang/regex-deps";
if (getenv('SANITIZE') === '1') array_push($flags, '-fsanitize=address,undefined', '-fno-sanitize-recover=all');
$config = native_toolchain_configuration::from_fields(['cxx'=>'clang++','flags'=>$flags]);

$profile = hash_file('sha256', "$root/build/clang/runtime-publication.json");
$dir = realpath("$root/build/clang/standard-sdk/work/$profile/library-llvm");
check($dir !== false, 'build scpp_standard_sdk first');
$config = native_toolchain_configuration::from_fields(['cxx'=>'clang++','flags'=>["-I$dir",...$flags]]);
$package = "$output/pkg";
$session = (new Module_Loader())->load("$source/module.json");
    foreach ($session->entry->sources as $unit) {
        $session->authorize_buffer_operations($unit);
    }
    $session->bind_value_abi(Installed_Sdk::fingerprint());
    $publisher = new Library_Build($config, "$dir/native-layout/facts.json", $work, $mode === 'llvm');
    $published = $publisher->publish($session, "$work/collections", $package, runtime_guards: true);
