<?php
declare(strict_types=1);
namespace scpp\compiler;

define('SCPP_RUNTIME_PRIMITIVES', true);
if (getenv('SPARSE_COST_CONTROL')) define('SCPP_COUNT_MARKERS', true);
if (getenv('SPARSE_REPLACE_CONTROL')) define('SCPP_OUTLINE_REPLACE', true);
if (getenv('SPARSE_OWN_VISIT')) define('SCPP_OWN_VISIT', true);
if (getenv('SPARSE_TRACE')) define('SCPP_TRACE_POLICY', true);
if (getenv('SPARSE_VISIBLE') === '1') define('SCPP_VISIBLE_STORAGE', true);
if (getenv('SPARSE_POLICIES') === '1') define('SCPP_PROVIDER_LOOPS', true);
define('SCPP_SPARSE_STUDY', true);
define('SCPP_BENCHMARK_CONTEXT', true);
require_once dirname(__DIR__, 2) . '/compiler/boot.php';
require_once dirname(__DIR__, 2) . '/compiler/host/sdk.php';

require_once dirname(__DIR__, 2) . '/runtime_next/string/publish.php';
require_once "$root/compiler/host/native_build.php";
[, $output, $mode] = $argv;
$source = getenv('SPARSE_SCAN') === '1' ? __DIR__ . '/scan' : __DIR__;
Generic_Policy::select_compact(true);
check(in_array($mode, ['cpp','llvm'], true) && Generic_Policy::compact_buffers(), 'build');
if (!is_dir($output)) mkdir($output, 0777, true);
$output = realpath($output);
$lock = fopen("$output/publish.lock", 'c');
if (!$lock || !flock($lock, LOCK_EX)) throw new \RuntimeException('SDK lock failed');
$work = "$output/work";
if (getenv('SPARSE_BY_VALUE') === '1') {
    $source = "$output/by-value";
    if (!is_dir($source)) mkdir($source, 0777, true);
    Library_Build::write("$source/module.json", file_get_contents(__DIR__ . '/module.json'));
    $body = str_replace('probe(const K &$key,', 'probe(K $key,', file_get_contents(__DIR__ . '/table.phs'), $edits);
    if ($edits !== 1) throw new \RuntimeException('Expected one probe declaration');
    Library_Build::write("$source/table.phs", $body);
}
if (getenv('SPARSE_CHECK_SLOT') === '1') {
    $source = "$output/check-slot";
    if (!is_dir($source)) mkdir($source, 0777, true);
    Library_Build::write("$source/module.json", file_get_contents(__DIR__ . '/module.json'));
    $body = str_replace('public function position(', 'public function candidate(int $i, K $key):int {
        if (__scpp_key_equal(__runtime_sparse_read($this->slots,$i,"key"),$key)) {return 1;} return 0;
    }
    public function position(', file_get_contents(__DIR__ . '/table.phs'), $edits);
    check($edits === 1, 'Expected one position declaration');
    Library_Build::write("$source/table.phs", $body);
}
$test = getenv('SPARSE_PRODUCT_TEST');
if ($test) {
    $source = "$output/product";
    if (!is_dir($source)) mkdir($source, 0777, true);
    Library_Build::write("$source/module.json", file_get_contents(__DIR__ . '/module.json'));
    $body = str_replace('public K $key; public V $value;', 'public V $value; public K $key; public V $snapshot;', file_get_contents(__DIR__ . '/table.phs'));
    $args = match ($test) {
        'three', 'unknown' => '$value,$key,$value',
        'short' => '$value,$key',
        'wrong' => '$key,$value,$value',
        default => throw new \LogicException('Invalid fixture'),
    };
    $body = str_replace('127),$key,$value);', '127),' . $args . ');', $body, $edits);
    check($edits === 1, 'Expected one insertion');
    if ($test === 'unknown') $body = str_replace('"value"', '"missing"', $body);
    Library_Build::write("$source/table.phs", $body);
}
$position = getenv('SPARSE_SHARED_POSITION');
if ($position === '1' || $position === 'local') {
    $source = "$output/shared-position";
    if (!is_dir($source)) mkdir($source, 0777, true);
    Library_Build::write("$source/module.json", file_get_contents(__DIR__ . '/module.json'));
    $body = file_get_contents(__DIR__ . '/table.phs');
    $start = strpos($body, "\n", strpos($body, 'public function position(')) + 1;
    $end = strpos($body, "    }\n    public function put", $start);
    check($end !== false, 'Missing position boundary');
    $control = file_get_contents(__DIR__ . '/shared_position.inc');
    if ($position === 'local') {
        $first = strpos($body, "\n", strpos($body, 'public function probe(')) + 1;
        $last = strpos($body, "    }\n\n    public function reserve", $first);
        check($last !== false, 'Missing probe boundary');
        $control = '        $h = __scpp_key_hash($key);' . "\n"
            . str_replace('return $first;', 'if ($first < 0) {return 0;} return $first;', substr($body, $first, $last-$first));
    }
    Library_Build::write("$source/table.phs", substr_replace($body, $control, $start, $end-$start));
}
if (getenv('SPARSE_VISIT')) {
    $source = "$output/visit";
    if (!is_dir($source)) mkdir($source);
    Library_Build::write("$source/module.json", file_get_contents(__DIR__ . '/module.json'));
    $body = str_replace('where K:HashKey', 'where K:HashKey,V:HashKey',file_get_contents(__DIR__.'/table.phs'));
    Library_Build::write("$source/table.phs",substr($body,0,strrpos($body,'}')).file_get_contents(__DIR__.'/visit.inc')."}\n");
}
$profile = hash_file('sha256', "$root/build/clang/runtime-publication.json");
$dir = realpath("$root/build/clang/standard-sdk/work/$profile/library-llvm");
check($dir !== false, 'build scpp_standard_sdk first');
$flags = ['-I' . __DIR__, '-O2','-std=c++23','-stdlib=libc++','-Wno-override-module','-Wno-unused-command-line-argument',
    "-I$dir", '-I' . $root . '/runtime_next/string', "-I$root/compiler/05_backend/native", "-I$root/runtime/generated/private",
    "-I$root/runtime/generated/public", "-I$root/runtime/src", "-I$root/runtime/src/sequence",
    "-I$root/runtime/src/boxed", "-I$root/runtime/src/hash", "-I$root/runtime/src/ownership",
    "-I$root/runtime/src/datetime", "-I$root/runtime/src/json", "-I$root/runtime/src/numeric"];
if (runtime_functions::resolve('general:func:regex_test')) $flags[] = "-I$root/build/clang/regex-deps";
if (getenv('SANITIZE') === '1') array_push($flags, '-fsanitize=address,undefined', '-fno-sanitize-recover=all');
$config = native_toolchain_configuration::from_fields(['cxx'=>'clang++','flags'=>$flags]);
$package = "$output/pkg";
if (getenv('SPARSE_CONSUMER')) {
    $source = "$output/client";
    if (!is_dir($source)) mkdir($source);
    $dep = realpath(getenv('SPARSE_PROVIDER') ?: "build/n8/visible/$mode/pkg");
    Library_Build::write("$source/module.json", json_encode(['name'=>'trial','kind'=>'library','sources'=>['client.phs'],
        'dependencies'=>['collections'=>['path'=>$dep]]],JSON_THROW_ON_ERROR));
    Library_Build::write("$source/client.phs",file_get_contents(getenv('SPARSE_CLIENT_SOURCE') ?: __DIR__.'/client.inc'));
}
$session = (new Module_Loader(null,null,Installed_Sdk::fingerprint()))->load("$source/module.json");
foreach ($session->entry->sources as $unit) {
    if (!getenv('SPARSE_CONSUMER')) $session->authorize_buffer_operations($unit);
}
$session->bind_value_abi(Installed_Sdk::fingerprint());
$publisher = new Library_Build($config, "$dir/native-layout/facts.json", $work, $mode === 'llvm');
$published = $publisher->publish($session, "$work/collections", $package, runtime_guards: true);
if (getenv('SPARSE_REBUILD_TRACE')) echo (int)$published['rebuilt'], PHP_EOL;
