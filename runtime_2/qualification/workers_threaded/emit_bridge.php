<?php

declare(strict_types=1);
namespace scpp\compiler;

[$script, $stage, $caller_path, $worker_path, $stubs_path] = $argv;
require_once "$stage/compiler/boot.php";
require_once "$stage/compiler/05_backend/emit_llvm_2/worker_host.php";

function worker_function(string $name): string
{
	return 'fn_' . Link_Identity::symbol('runtime_workers\\' . $name);
}

function worker_record(string $name): string
{
	return '%r_' . Link_Identity::symbol('runtime_workers\\' . $name);
}

function checked_text(string $source, string $expected): void
{
	if (!str_contains($source, $expected)) throw new \RuntimeException("Missing qualified worker IR: $expected");
}

$caller = file_get_contents($caller_path);
$worker = file_get_contents($worker_path);
$stubs = file_get_contents($stubs_path);
$frame = worker_record('WorkerFrame');
$mutex = worker_record('WorkerMutex');
$condition = worker_record('WorkerCondition');
$definitions = [
	"$mutex = type { i64, i64, i64, i64, i64 }",
	"$condition = type { i64, i64, i64, i64, i64, i64 }",
	"$frame = type { $mutex, $condition, i64, i64, i64, i64 }",
];
foreach ($definitions as $definition) {
	foreach ([$worker, $stubs] as $body) checked_text($body, $definition);
}
$node = worker_record('WorkerNode');
checked_text($worker, "$node = type { $frame }");
checked_text($worker, "getelementptr { %control, $node }, ptr null, i32 1");
if (str_contains($caller, "alloca $frame") || str_contains($worker, "alloca $frame")) {
	throw new \RuntimeException('Expected only coallocated, stable worker frames');
}

$loop = worker_function('worker_loop');
$start = worker_function('host_start');
$join = worker_function('host_join');
$load = worker_function('host_load');
$store = worker_function('host_store');
$pause = worker_function('host_pause');
$stop = worker_function('host_stop_process');
$pair = '{ i64, i64 }';
checked_text($worker, "define i64 @$loop(ptr %p0)");
checked_text($stubs, "define $pair @$start(ptr %p0, ptr %p1)");
checked_text($stubs, "define $pair @$join(i64 %p0)");
checked_text($stubs, "define $pair @$load(ptr %p0)");
checked_text($stubs, "define i64 @$store(ptr %p0, i64 %p1)");
checked_text($stubs, "define i64 @$pause()");
checked_text($stubs, "define i64 @$stop()");
foreach ([$load, $store] as $access) {
	$prefix = $access === $load ? "define $pair" : 'define i64';
	$body = strstr($stubs, "$prefix @$access(");
	checked_text(strstr($body, "\n}", true), "getelementptr $frame, ptr %p0, i32 0, i32 3");
}
[$exit] = Llvm2_Target::facts()['external']['terminate'];
echo Llvm2_Worker_Host::ir(), "\n", implode("\n", $definitions), "\n";
echo <<<IR

declare void @$exit(i32)
declare void @llvm.x86.sse2.pause()
declare i64 @$loop(ptr)

define internal ptr @r2.worker.qualifier.entry(ptr %context) {
entry:
  %status = call i64 @$loop(ptr %context)
  %failed = icmp ne i64 %status, 0
  br i1 %failed, label %fatal, label %done
fatal:
  call void @$exit(i32 1)
  unreachable
done:
  ret ptr null
}

define hidden $pair @__wrap_$start(ptr %out, ptr %context) {
entry:
  %status = call i32 @r2.worker.start(ptr %out, ptr @r2.worker.qualifier.entry, ptr %context)
  %word = sext i32 %status to i64
  %result = insertvalue $pair zeroinitializer, i64 %word, 0
  ret $pair %result
}

define hidden $pair @__wrap_$join(i64 %thread) {
entry:
  %status = call i32 @r2.worker.join(i64 %thread)
  %word = sext i32 %status to i64
  %result = insertvalue $pair zeroinitializer, i64 %word, 0
  ret $pair %result
}

define hidden $pair @__wrap_$load(ptr %frame) {
entry:
  %command = getelementptr $frame, ptr %frame, i32 0, i32 3
  %value = load atomic i64, ptr %command acquire, align 8
  %result = insertvalue $pair zeroinitializer, i64 %value, 0
  ret $pair %result
}

define hidden i64 @__wrap_$store(ptr %frame, i64 %value) {
entry:
  %command = getelementptr $frame, ptr %frame, i32 0, i32 3
  store atomic i64 %value, ptr %command release, align 8
  ret i64 0
}

define hidden i64 @__wrap_$pause() {
entry:
  call void @llvm.x86.sse2.pause()
  ret i64 0
}

define hidden i64 @__wrap_$stop() {
entry:
  call void @$exit(i32 1)
  unreachable
}

IR;

foreach ([
	'host_mutex_init' => ['mutex.init', 0],
	'host_mutex_destroy' => ['mutex.destroy', 0],
	'host_mutex_lock' => ['mutex.lock', 0],
	'host_mutex_unlock' => ['mutex.unlock', 0],
	'host_condition_init' => ['condition.init', 1],
	'host_condition_destroy' => ['condition.destroy', 1],
	'host_wake' => ['wake_all', 1],
	'host_park' => ['park', 1, 0],
] as $call => $physical) {
	$symbol = worker_function($call);
	checked_text($stubs, "define $pair @$symbol(ptr %p0)");
	[$entry] = $physical;
	$text = $parameters = [];
	foreach (array_slice($physical, 1) as $index => $slot) {
		$text[] = "  %slot.$index = getelementptr $frame, ptr %frame, i32 0, i32 $slot";
		$parameters[] = "ptr %slot.$index";
	}
	$places = implode("\n", $text);
	$args = implode(', ', $parameters);
	echo <<<IR

define hidden $pair @__wrap_$symbol(ptr %frame) {
entry:
$places
  %status = call i32 @r2.worker.$entry($args)
  %word = sext i32 %status to i64
  %result = insertvalue $pair zeroinitializer, i64 %word, 0
  ret $pair %result
}

IR;
}
