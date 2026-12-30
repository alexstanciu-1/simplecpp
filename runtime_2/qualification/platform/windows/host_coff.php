<?php

declare(strict_types=1);
namespace scpp\compiler;

$compiler = __DIR__ . '/../../../../compiler';
require_once "$compiler/host/build_records.php";
require_once "$compiler/host/native_build.php";
require_once "$compiler/host/llvm_toolchain.php";
require_once "$compiler/host/llvm_coff.php";
require_once "$compiler/05_backend/cpp_support/publication.php";

$old = getcwd();
$work = sys_get_temp_dir() . '/scpp coff ' . bin2hex(random_bytes(6));
if (!mkdir($work) || !chdir($work)) throw new \RuntimeException('Cannot initialize scratch directory');
try {
	$driver = Native_Build::executable('clang');
	$flags = ['--no-default-config', '--target=x86_64-pc-windows-msvc19.33.0', '-march=x86-64-v2', '-O2'];
	$compile = Native_Build::execute([$driver, ...$flags, '-x', 'c', '-c', '-', '-o', 'main.o'], getcwd(), "int main(void) { return 0; }\n");
	if ($compile->exit_code !== 0 || !Llvm_Coff::binary('main.o', true) || Llvm_Coff::binary('main.o', false)) {
		throw new \RuntimeException("Expected COFF object: $compile->stderr");
	}
	$object = file_get_contents('main.o');
	foreach (['', substr($object, 0, 20), "\x64\xaa" . substr($object, 2)] as $bad) {
		file_put_contents('bad', $bad);
		if (Llvm_Coff::binary('bad', true)) throw new \RuntimeException('Accepted invalid object');
	}
	echo "AMD64 COFF checks passed\n";
	if (DIRECTORY_SEPARATOR === '/') return;
	$link = Llvm_Coff::link_flags();
	$linker = Native_Build::executable('lld-link');
	$abi = 'runtime_2-' . hash('sha256', 'coff fixture');
	$first = Llvm_Coff::qualify($driver, $flags, $link, 'cache', $abi, $linker);
	$second = Llvm_Coff::qualify($driver, $flags, $link, 'cache', $abi, $linker);
	if ($first[1] || !$second[1] || $first[0] !== $second[0] || $first[2] !== $second[2]) {
		throw new \RuntimeException('Invalid cold or warm qualification');
	}
	file_put_contents('oldnames.lib', 'shadow');
	try {
		Llvm_Coff::qualify($driver, $flags, $link, 'cache', $abi, $linker);
		throw new \LogicException('Reused a qualification with shadowed startup libraries');
	} catch (\RuntimeException $error) {
		if ($error->getMessage() !== 'Shadowed Windows C startup library') throw $error;
	}
	unlink('oldnames.lib');
	$exe = Native_Build::execute([$driver, ...$flags, 'main.o', ...$link, '-o', 'main.exe'], getcwd());
	$debug = [...array_slice($flags, 0, -1), '-O0', '-g'];
	$changed = Llvm_Coff::qualify($driver, $debug, $link, 'cache', $abi, $linker);
	if ($changed[1] || $changed[0] === $first[0] || $changed[2] === $first[2]) {
		throw new \RuntimeException('Debug flags reused release qualification');
	}
	foreach ([[$flags, $driver], [[...$flags, '-march=x86-64-v3'], $linker], [[...$flags, '-mavx2'], $linker]] as [$options, $tool]) {
		try {
			Llvm_Coff::qualify($driver, $options, $link, 'cache', $abi, $tool);
			throw new \LogicException('Unexpected LLVM toolchain admission');
		} catch (\RuntimeException $error) {
			if (!str_starts_with($error->getMessage(), 'Unexpected Win64') &&
				!str_starts_with($error->getMessage(), 'Expected Win64')) throw $error;
		}
	}
	if ($exe->exit_code || !Llvm_Coff::binary('main.exe', false) || Llvm_Coff::binary('main.exe', true)) {
		throw new \RuntimeException("Expected PE executable: $exe->stderr");
	}
	if (Native_Build::execute([getcwd() . '/main.exe'], getcwd())->exit_code !== 0) throw new \RuntimeException('PE launch failed');
	$pe = file_get_contents('main.exe');
	$coff = unpack('V', $pe, 60)[1] + 4;
	foreach ([substr($pe, 0, $coff + 20), substr_replace($pe, "\x64\xaa", $coff, 2),
		substr_replace($pe, "\x0b\x01", $coff + 20, 2), substr_replace($pe, "\x02\x20", $coff + 18, 2)] as $bad) {
		file_put_contents('bad', $bad);
		if (Llvm_Coff::binary('bad', false)) throw new \RuntimeException('Accepted invalid executable');
	}
	echo "PE execution and cold/warm LLVM qualification passed\n";
} finally {
	chdir($old);
	foreach (glob("$work/cache/*") as $file) unlink($file);
	if (is_dir("$work/cache")) rmdir("$work/cache");
	foreach (glob("$work/*") as $file) unlink($file);
	rmdir($work);
}
