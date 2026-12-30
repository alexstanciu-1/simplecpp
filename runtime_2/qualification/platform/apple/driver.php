<?php

declare(strict_types=1);
namespace scpp\compiler;

$root = dirname(__DIR__, 4) . '/compiler';
require_once "$root/host/build_records.php";
require_once "$root/host/native_build.php";
require_once "$root/host/llvm_toolchain.php";
require_once "$root/host/llvm_macho.php";
require_once "$root/05_backend/cpp_support/publication.php";

[$script, $driver, $output] = $argv;
$plan = Llvm_Macho::plan();
$flags = ['--no-default-config', ...$plan['flags'], '-O2'];
$cache = "$output/qualification";
$abi = json_decode(file_get_contents("$output/desktop.json"), true, flags: JSON_THROW_ON_ERROR)['abi'];
$qualify = static fn(array $link): array =>
	Llvm_Macho::qualify($driver, $flags, $link, $cache, $abi, $plan['linker']);
[$key, $hit, $object_key, $context] = $qualify($plan['link']);
if ($hit || ($qualify($plan['link']) !== [$key, true, $object_key, $context])) {
	throw new \RuntimeException('Expected cold then warm macOS qualification');
}
[$changed, $reused, $objects] = $qualify([...$plan['link'], '-Wl,-dead_strip']);
if ($reused || ($changed === $key) || ($objects !== $object_key)) {
	throw new \RuntimeException('Link-only change affected object reuse or reused the link receipt');
}
$ir = "define i32 @main() { ret i32 0 }\n";
$object = "$output/main.o";
$program = "$output/main";
$commands = [
	[$driver, ...$flags, '-Wno-override-module', '-x', 'ir', '-c', '-', '-o', $object],
	[$driver, ...$flags, $object, ...$plan['link'], '-o', $program],
];
foreach ($commands as $command) {
	$result = Native_Build::execute($command, $output, $ir);
	if ($result->exit_code !== 0) {
		throw new \RuntimeException($result->stderr);
	}
}
if (!Llvm_Macho::binary($object, true) || !Llvm_Macho::binary($program, false)
	|| Llvm_Macho::binary($object, false) || Llvm_Macho::binary($program, true)
	|| Llvm_Macho::binary("$output/iphoneos", false) || Llvm_Macho::binary("$output/iphonesimulator", false)
	|| (Native_Build::execute([$program], $output)->exit_code !== 0)) {
	throw new \RuntimeException('Wrong Mach-O acceptance or native execution result');
}
$data = json_encode(compact('commands', 'key', 'changed', 'object_key', 'context'),
	JSON_PRETTY_PRINT | JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES) . "\n";
file_put_contents("$output/driver.json", $data);
echo $data;
