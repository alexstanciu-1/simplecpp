<?php

declare(strict_types=1);
namespace scpp\compiler;

// Only this test publisher grants storage access to the checked-in runtime fixture.
$root = dirname(__DIR__, 4);
require_once "$root/compiler/boot.php";
require_once "$root/compiler/host/sdk.php";
require_once "$root/compiler/host/native_build.php";
require_once "$root/runtime_next/string/private_unit.php";

[, $out, $mode, $dir, $variant] = $argv;
Generic_Policy::select_compact(true);
Generic_Policy::select_sparse(!in_array($variant, ['control','direct'], true),
	!in_array($variant, ['control','guard'], true), $variant !== 'owned');
$src = "$out/src";
if (!is_dir($src)) mkdir($src, 0777, true);
$table = file_get_contents(__DIR__ . '/provider/table.phs');
if (in_array($variant, ['owned','borrowed'], true)) {
	$table = str_replace('where K:HashKey', 'where K:HashKey,V:HashKey', $table);
	$table = substr($table, 0, strrpos($table, '}')) . file_get_contents(__DIR__ . '/provider/visit.inc') . "}\n";
}
Library_Build::write("$src/table.phs", $table);
$files = ['table.phs'];
if ($variant === 'composition') {
	$files[] = 'composition.phs';
	Library_Build::write("$src/composition.phs", file_get_contents(__DIR__ . '/frontend/composition.phs'));
}
Library_Build::write("$src/module.json", json_encode(['kind'=>'library','name'=>'sparse_lib','sources'=>$files], JSON_THROW_ON_ERROR));
$flags = ['-O2','-std=c++23','-stdlib=libc++','-Wno-override-module','-Wno-unused-command-line-argument',
	"-I$dir", "-I$root/runtime_next/string", "-I$root/compiler/05_backend/native", "-I$root/runtime/generated/private",
	"-I$root/runtime/generated/public"];
if (getenv('SANITIZE') === '1') array_push($flags, '-fsanitize=address,undefined', '-fno-sanitize-recover=all');
$config = native_toolchain_configuration::from_fields(['cxx'=>'clang++','flags'=>$flags]);
$session = (new Module_Loader())->load("$src/module.json");
foreach ($session->entry->sources as $unit) $session->authorize_buffer_operations($unit);
$session->bind_value_abi(Installed_Sdk::fingerprint());
$publisher = new Library_Build($config, "$dir/native-layout/facts.json", $out, $mode === 'llvm');
$result = $publisher->publish($session, "$out/work", "$out/pkg", runtime_guards: true);
echo $result['interface'], "\n";
