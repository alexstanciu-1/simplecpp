<?php

declare(strict_types=1);
namespace scpp\compiler;

if (($argv[1] ?? '') === 'arguments') {
	file_put_contents('args.json', json_encode(array_slice($argv, 2), JSON_THROW_ON_ERROR));
	exit(0);
}

$compiler = __DIR__ . '/../../../../compiler';
require_once "$compiler/host/build_records.php";
require_once "$compiler/host/native_build.php";
require_once "$compiler/host/windows_publication.php";

function must_fail(\Closure $operation): void
{
	try {
		$operation();
	} catch (\RuntimeException $error) {
		return;
	}
	throw new \LogicException('Expected publication refusal');
}

function check(bool $ok, string $reason): void
{
	if (!$ok) throw new \RuntimeException($reason);
}

$before = getcwd();
$root = sys_get_temp_dir() . '/scpp publish ' . bin2hex(random_bytes(6));
$work = "$root/.scpp/debug/compiler";
$public = "$root/build/debug/hello world";
if (!mkdir("$work/native/llvm-generations", 0777, true) || !mkdir(dirname($public), 0777, true)
	|| !chdir("$work/native")) throw new \RuntimeException('Expected fresh scratch');
try {
	$driver = Native_Build::executable('clang');
	$flags = ['--no-default-config', '--target=x86_64-pc-windows-msvc19.33.0', '-march=x86-64-v2'];
	$link = Llvm_Coff::link_flags();
	$generations = [];
	check(Windows_Publication::current() === null, 'Expected empty pointer');
	file_put_contents('llvm-current', '../escape');
	must_fail(Windows_Publication::current(...));
	unlink('llvm-current');
	foreach ([17, 29] as $status) {
		$generation = 'llvm-generations/' . bin2hex(random_bytes(16));
		$generations[] = $generation;
		mkdir($generation);
		$exe = "$generation/program.exe";
		$build = Native_Build::execute([$driver, ...$flags, '-x', 'c', '-', ...$link, '-o', $exe],
			getcwd(), "__declspec(dllimport) void __stdcall Sleep(unsigned long);\n"
			. "int main(int argc, char **argv) { if (argc > 1) Sleep(5000); return $status; }\n");
		check(!$build->exit_code, $build->stderr);
		if ($status === 29) {
			must_fail(static fn() => Windows_Publication::activate($generation));
			check(Windows_Publication::current() === $generations[0], 'Failed generation displaced current');
			check(Native_Build::execute(["$public.exe"], getcwd())->exit_code === 17, 'Lost previous product');
		}
		file_put_contents("$generation/build.json", json_encode(['digest'=>hash_file('sha256', $exe)], JSON_THROW_ON_ERROR));
		Windows_Publication::activate($generation);
		$source = Windows_Publication::executable();
		if ($status === 29) {
			$running = proc_open(["$public.exe", 'hold'], [['null'], ['null'], ['null']], $pipes);
			if (!$running) throw new \RuntimeException('Cannot start previous generation');
			try {
				must_fail(static fn() => Windows_Publication::product($work, $public, $source));
				check(Native_Build::execute(["$public.exe"], getcwd())->exit_code === 17, 'Lost running product');
			} finally {
				proc_terminate($running);
				proc_close($running);
			}
		}
		$product = Windows_Publication::product($work, $public, $source);
		check($product === "$public.exe" && !is_link($product), 'Expected a copied executable');
		check(Native_Build::execute([$product], getcwd())->exit_code === $status, 'Unexpected executable');
	}
	$previous = getcwd() . '/' . $generations[0] . '/program.exe';
	must_fail(static fn() => Windows_Publication::product($work, $public, $previous));
	unlink($product);
	Windows_Publication::product($work, $public, $source);
	check(is_file($product), 'Missing product was not restored');
	file_put_contents($product, 'foreign');
	must_fail(static fn() => Windows_Publication::product($work, $public, $source));
	Windows_Publication::clean($work, $public);
	check(file_get_contents($product) === 'foreign', 'Foreign file was cleaned');
	unlink($product);
	Windows_Publication::product($work, $public, $source);
	Windows_Publication::clean($work, $public);
	check(!file_exists($product), 'Owned executable survived cleanup');

	$args = ['a b', 'x!y', '%PATH%', 'trailing \\', 'embedded"quote', '', 'a$b', '&'];
	$command = Windows_Publication::ninja_command([PHP_BINARY, '-n', __FILE__, 'arguments', ...$args]);
	$compile = Windows_Publication::ninja_command([$driver, ...$flags]);
	$ar = Windows_Publication::ninja_command([Native_Build::executable('llvm-ar')]);
	$graph = ['rule args', '  command = ' . $command, 'build args.json: args', 'rule compile',
		'  command = ' . $compile . ' -c $in -o $out', 'build demo.o: compile demo.c',
		'rule archive', '  command = ' . $ar . ' rcs $out $in', 'build provider.a: archive demo.o'];
	file_put_contents('build.ninja', implode("\n", $graph) . "\n");
	file_put_contents('demo.c', "int answer(void) { return 42; }\n");
	$run = Native_Build::execute([Native_Build::executable('ninja'), '-j1', 'args.json', 'provider.a'], getcwd());
	check(!$run->exit_code, $run->stdout . $run->stderr);
	check(json_decode(file_get_contents('args.json'), true) === $args, 'Ninja changed argument boundaries');
	$hash = hash_file('sha256', 'provider.a');
	$text = json_encode(['archives'=>[$hash]], JSON_THROW_ON_ERROR);
	$id = hash('sha256', $text);
	mkdir($id);
	copy('provider.a', "$id/$hash.a");
	file_put_contents("$id/interface.json", $text);
	file_put_contents('module.json', json_encode(['kind'=>'archive', 'publication'=>$id], JSON_THROW_ON_ERROR));
	Windows_Publication::product($work, $public, null);
	Windows_Publication::product($work, $public, null);
	check(hash_file('sha256', "$public/$id/$hash.a") === $hash, 'Library archive changed');
	file_put_contents("$public/foreign", 'keep');
	Windows_Publication::clean($work, $public);
	check(is_file("$public/foreign") && !file_exists("$public/module.json"), 'Library ownership mismatch');
	echo "Windows generations, replacement, cleanup, Ninja arguments and archive publication passed\n";
} finally {
	chdir($before);
	$iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
		\RecursiveIteratorIterator::CHILD_FIRST);
	foreach ($iterator as $entry) {
		if ($entry->isDir() && !$entry->isLink()) rmdir($entry->getPathname());
		else unlink($entry->getPathname());
	}
	rmdir($root);
}
