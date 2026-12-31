<?php

declare(strict_types=1);
namespace scpp\compiler;

$root = __DIR__ . '/compiler';
require_once "$root/boot.php";
require_once "$root/metadata/sdk_target.php";
require_once "$root/host/library.php";
require_once "$root/host/native_build.php";
require_once "$root/05_backend/emit_llvm_2/target.php";

$lock = null;
$work = null;
$status = 0;
try {
	if ($argc !== 2 || $argv[1] !== '--activate' || !is_file(__DIR__ . '/scpp') || !async_task_binding::cooperative_words()) {
		throw new \RuntimeException('Expected an explicit Runtime 2 cooperative installation with --activate and a cooperative catalog');
	}
	Llvm2_Target::datetime_clock();
	$prefix = Llvm2_Cooperative_Archive::root();
	if (is_link($prefix) || (!is_dir($prefix) && !mkdir($prefix))) {
		throw new \RuntimeException('Cannot initialize private Runtime 2 cooperative installation');
	}
	$lock = fopen("$prefix/publish.lock", 'c');
	if (!$lock || !flock($lock, LOCK_EX)) throw new \RuntimeException('Cannot lock private Runtime 2 cooperative publication');
	$work = "$prefix/build-" . bin2hex(random_bytes(8));
	if (!mkdir($work)) throw new \RuntimeException('Cannot stage private Runtime 2 cooperative archive');

	$facts = Sdk_Target::path();
	$clang = Native_Build::executable('clang');
	$ar = Native_Build::executable(Sdk_Target::descriptor()['object']['format'] === 'elf' ? 'ar' : 'llvm-ar');
	$config = native_toolchain_configuration::scalar_target(['cxx' => $clang, 'flags' => ['-O1']]);
	$config->bind_sdk($facts, "$work/dependencies");
	$report = $config->with_storage(static function () use ($config, $facts, $work): array {
		$libraries = new Library_Build($config, $facts, "$work/dependencies", true);
		$session = $libraries->session(__DIR__ . '/cooperative', "$work/source");
		$session->type_availability->bind_runtime_cooperative_scheduler();
		$session->authorize_originless_errors($session->entry->sources['clock_error.phs']);
		return $libraries->publish($session, "$work/source", "$work/ordinary");
	});

	$interface = json_decode(file_get_contents($report['interface']), true, flags: JSON_THROW_ON_ERROR);
	$roles = [
		'timer_ready' => [['value'], 'bool'],
		'arm_timer' => [['reference', 'reference', 'value', 'value'], 'bool'],
		'queue_child' => [['reference', 'reference', 'value', 'value'], 'bool'],
		'complete' => [['reference', 'value', 'reference', 'reference', 'reference', 'value', 'value'], 'bool'],
		'take_terminal' => [['reference', 'reference', 'reference'], 'bool'],
		'drive' => [['value', 'reference', 'reference', 'reference', 'reference'], 'int64'],
		'wait_failure' => [['value'], 'bool'],
	];
	$bindings = [];
	$services = ['authored-derived-exception', 'authored-result-string', 'authored-root-result', 'authored-root-throw',
		'canonical-string', 'datetime-sleep', 'storage:i64', 'storage:u8'];
	if (count($interface['functions']) !== count($roles) || $interface['services'] !== $services
		|| $interface['module'] !== 'runtime-cooperative-scheduler-probe' || $interface['target'] !== library_package::target(Llvm2_Target::abi())
		|| count($interface['archives']) !== 1) {
		throw new \RuntimeException('Unexpected authored Runtime 2 cooperative interface');
	}
	foreach ($roles as $name => [$modes, $output]) {
		$qualified = 'cooperative_scheduler\\' . $name;
		$row = $interface['functions'][$qualified] ?? null;
		$symbol = library_function::identity($interface['module'], $qualified, true);
		if (!$row || $row['abi'] !== 'ordinary-v2' || $row['result'] !== $output || $row['symbol'] !== 'fn_' . $symbol
			|| array_column($row['parameters'], 'mode') !== $modes
			|| array_column($row['parameters'], 'type') !== array_fill(0, count($modes), 'int64')) {
			throw new \RuntimeException("Invalid authored cooperative role $name");
		}
		$bindings['@authored_' . $name] = '@' . $row['symbol'];
	}

	$digest = $interface['archives'][0];
	$archive = dirname($report['interface']) . "/$digest.a";
	if (hash_file('sha256', $archive) !== $digest || !copy($archive, "$work/provider.a")) {
		throw new \RuntimeException('Cannot acquire exact authored cooperative archive');
	}
	$bridge = strtr(file_get_contents(__DIR__ . '/cooperative/adapter.ll.in'), $bindings);
	Library_Build::write("$work/adapter.ll", $bridge);
	$target = Llvm2_Target::facts()['triple'];
	$headers = Sdk_Target::driver_flags(true);
	if (Sdk_Target::descriptor()['object']['format'] === 'coff') $headers[] = '-ffreestanding';
	$abi = Native_Build::execute([$clang, ...$headers, "--target=$target", '-std=c17', '-Wall', '-Wextra', '-Werror',
		'-fsyntax-only', __DIR__ . '/datetime/clock_abi.c'], $work);
	if ($abi->exit_code !== 0) throw new \RuntimeException("Incompatible Runtime 2 host sleep ABI\n" . $abi->stderr);
	foreach ([
		[$clang, ...Sdk_Target::driver_flags(), "--target=$target", '-O1', '-Wno-override-module', '-c', "$work/adapter.ll", '-o', "$work/adapter.o"],
		[$ar, 'rcsD', "$work/provider.a", "$work/adapter.o"],
	] as $command) {
		$result = Native_Build::execute($command, $work);
		if ($result->exit_code !== 0) throw new \RuntimeException('Private Runtime 2 cooperative build failed' . "\n" . $result->stderr);
	}

	$bytes = file_get_contents("$work/provider.a");
	$digest = hash('sha256', $bytes);
	$receipt = json_encode(Llvm2_Cooperative_Archive::interface($digest), JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT) . "\n";
	$pin = hash('sha256', $receipt);
	$generation = "$prefix/$pin";
	if (is_link($generation) || (!is_dir($generation) && !mkdir($generation))) {
		throw new \RuntimeException('Cannot stage private Runtime 2 cooperative generation');
	}
	Library_Build::write("$generation/$digest.a", $bytes);
	Library_Build::write("$generation/interface.json", $receipt);
	Llvm2_Cooperative_Archive::archive("$pin\n", active: false);
	Library_Build::write("$prefix/active", "$pin\n");
	echo $pin, "\n", "$generation/$digest.a", "\n";
} catch (\Throwable $error) {
	fwrite(STDERR, $error->getMessage() . "\n");
	$status = 1;
} finally {
	if ($work !== null && is_dir($work)) {
		$files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($work, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
		foreach ($files as $file) {
			if ($file->isDir() && !$file->isLink()) rmdir($file->getPathname());
			else unlink($file->getPathname());
		}
		rmdir($work);
	}
	if (is_resource($lock)) fclose($lock);
}
exit($status);
