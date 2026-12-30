<?php

declare(strict_types=1);
namespace scpp\compiler;

$root = __DIR__ . '/compiler';
require_once "$root/boot.php";
require_once "$root/metadata/sdk_target.php";
require_once "$root/05_backend/lowering/requirements.php";
require_once "$root/05_backend/emit_llvm_2/text_archive.php";
require_once "$root/host/native_build.php";
require_once "$root/host/llvm_archive.php";

set_exception_handler(static function (\Throwable $error): never {
    fwrite(\STDERR, $error->getMessage() . "\n");
    exit(1);
});

$optimization = $argv[2] ?? '-O1';
if (count($argv) < 2 || count($argv) > 3 || !in_array($optimization, ['-O1', '-O2'], true)) {
    throw new \RuntimeException('Usage: php publish_text_archive.php <native-work-directory> [-O1|-O2]');
}
$work = $argv[1];
if (!is_dir($work) && !mkdir($work, 0777, true) && !is_dir($work)) throw new \RuntimeException('Cannot create archive work directory');
$lock = cpp_bundle_reservation::acquire($work, true);
$provider = Llvm2_Target::text();
$unit = Llvm2_Target::text_generation();
Cpp_Publication::write("$work/$unit.ll", $provider['ir']);
Llvm_Archive::build($work, ["$unit.o"=>"$unit.ll"], native_toolchain_configuration::runtime_text_publisher($optimization),
    Sdk_Target::path());
$archive = file_get_contents("$work/provider.a");
if ($archive === false) throw new \RuntimeException('Cannot read canonical text archive');
echo Llvm2_Text_Archive::publish($archive, $optimization), "\n";
