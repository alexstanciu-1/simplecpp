<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../../../../compiler/host/build_records.php';
require_once __DIR__ . '/../../../../compiler/host/native_build.php';
require_once __DIR__ . '/../../../../compiler/host/process_channel.php';

if (($argv[1] ?? '') === 'echo') {
	fwrite(STDOUT, json_encode([getcwd(), array_slice($argv, 2)], JSON_THROW_ON_ERROR) . "\n");
	fwrite(STDERR, str_repeat("err\0\r\n", 32768));
	fwrite(STDOUT, stream_get_contents(STDIN));
	exit(37);
}
if (($argv[1] ?? '') === 'channel') {
	while (($line = fgets(STDIN)) !== false) {
		if ($line === "quit\n") exit(0);
		if ($line === "flood\n") fwrite(STDOUT, str_repeat("y", 1048576));
		if ($line === "wait\n") { sleep(5); break; }
		fwrite(STDOUT, $line);
	}
	exit(0);
}

$work = sys_get_temp_dir() . '/scpp host ' . bin2hex(random_bytes(6));
if (!mkdir($work)) throw new \RuntimeException('Cannot create scratch directory');
$old_path = getenv('PATH');
$old_ext = getenv('PATHEXT');
try {
	$windows = DIRECTORY_SEPARATOR === '\\';
	if (in_array('--clang', $argv, true)) {
		$clang = Native_Build::executable('clang');
		$compile = [$clang, '-x', 'c', '-c', '-', '-o', 'object file.o'];
		$result = Native_Build::execute($compile, $work, "int probe(void) { return 7; }\n");
		if ($result->exit_code !== 0 || !is_file("$work/object file.o")) {
			throw new \RuntimeException("Clang failed: $result->stderr");
		}
		unlink("$work/object file.o");
		$result = Native_Build::execute($compile, $work, "#error expected-diagnostic\n");
		if ($result->exit_code === 0 || !str_contains($result->stderr, 'expected-diagnostic')) {
			throw new \RuntimeException('Expected Clang failure and diagnostic');
		}
		echo "Clang compilation and diagnostics passed: $clang\n";
	}
	$binary = PHP_BINARY;
	$directory = dirname($binary);
	$name = basename($binary, $windows ? '.exe' : '');
	putenv('PATH=' . $work . PATH_SEPARATOR . ($windows ? '"' . $directory . '"' : $directory));
	if ($windows) {
		putenv('PATHEXT=.CMD;.BAT');
		try {
			Native_Build::executable($name);
			throw new \LogicException('Unexpected extension match');
		} catch (\RuntimeException $error) {
			if (!str_starts_with($error->getMessage(), 'Native executable not found:')) throw $error;
		}
		putenv('PATHEXT=.CMD;.EXE;.COM');
	}
	foreach ([$name, $binary, str_replace('\\', '/', $binary)] as $spelling) {
		$full = Native_Build::executable($spelling);
		if (realpath($full) !== realpath($binary)) throw new \RuntimeException("Wrong executable: $full");
	}
	$args = ['a b', '', 'c"d', 'trailing slash\\', '%PATH%', '!x!', '&', 'λ'];
	foreach ([null, str_repeat("ab\0\r\n\x1a", 32768)] as $input) {
		$result = Native_Build::execute([$full, '-n', __FILE__, 'echo', ...$args], $work, $input);
		[$header, $body] = explode("\n", $result->stdout, 2);
		if ($result->exit_code !== 37 || $result->stderr !== str_repeat("err\0\r\n", 32768)
			|| json_decode($header, true, flags: JSON_THROW_ON_ERROR) !== [realpath($work), $args]
			|| $body !== ($input ?? '')) {
			throw new \RuntimeException('Native argument, status or capture mismatch: ' . $header . ' status ' . $result->exit_code);
		}
	}
	echo "Native command checks passed\n";
	$channel = new process_channel($binary, ['-n', __FILE__, 'channel'], $work);
	foreach (["first\n", "flood\n" . str_repeat("a\0b", 524288) . "\n", "again\n"] as $wire) {
		$expected = (str_starts_with($wire, "flood\n") ? str_repeat('y', 1048576) : '') . $wire;
		$channel->renew(3000);
		$sent = 0;
		$reply = '';
		while (strlen($reply) < strlen($expected)) $reply .= $channel->step($wire, $sent);
		if ($sent !== strlen($wire) || $reply !== $expected) throw new \RuntimeException('Channel mismatch');
	}
	$channel->renew(50);
	$sent = 0;
	try {
		while (true) $channel->step("wait\n", $sent);
	} catch (\RuntimeException $error) {
		if ($error->getMessage() !== 'timed out') throw $error;
	}
	$channel->close();
	$channel->close();
	$channel = new process_channel($binary, ['-n', __FILE__, 'channel'], $work);
	$channel->renew(1500);
	$sent = 0;
	try {
		while (true) $channel->step("quit\n", $sent);
	} catch (\RuntimeException $error) {
		if ($error->getMessage() !== 'worker closed its output') throw $error;
	}
	echo "Duplex channel checks passed\n";
} finally {
	putenv($old_path === false ? 'PATH' : "PATH=$old_path");
	putenv($old_ext === false ? 'PATHEXT' : "PATHEXT=$old_ext");
	if (is_file("$work/object file.o")) unlink("$work/object file.o");
	rmdir($work);
}
