<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/worker_host.php';

/**
 * Bind the closed authored worker host unit to qualified host operations.
 * Stage 3 M14 check frame layouts and host signatures before attaching the selected worker bridge.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::VERIFICATION, Responsibility::ABI, Responsibility::LLVM_INSTRUCTIONS)]
#[MigrationPending('M14')]
final class Llvm2_Worker_Binding
{
	public const string MODULE = 'runtime-worker-probe';
	public const string JOB = '{ ptr, ptr }';

	public static function schedule_symbol(string $operation): string
	{
		return self::worker_function($operation, self::MODULE);
	}

	/** Verify the private authored arithmetic leaves called by the chunk table adapter. */
	public static function check_schedule(string $schedule): void
	{
		foreach (['chunk_count', 'partition'] as $name) {
			$symbol = self::schedule_symbol($name);
			self::checked_text($schedule, "define { i64, i64 } @$symbol(i64 %p0, i64 %p1, i64 %p2)");
		}
	}

	public static function dispatch_symbol(): string
	{
		return self::worker_function('run_jobs', self::MODULE);
	}

	/** Verify the emitted authoring contract before attaching physical code to the stub entries. */
	public static function ir(string $worker, string $stubs, bool $wrap = false, ?string $caller = null, ?string $module = null): string
	{
		$frame = self::worker_record('WorkerFrame');
		$mutex = self::worker_record('WorkerMutex');
		$condition = self::worker_record('WorkerCondition');
		$definitions = [
			"$mutex = type { i64, i64, i64, i64, i64, i64, i64, i64 }",
			"$condition = type { i64, i64, i64, i64, i64, i64 }",
			"$frame = type { $mutex, $condition, i64, i64, i64, i64 }",
		];
		foreach ($definitions as $definition) {
			foreach ([$worker, $stubs] as $body) self::checked_text($body, $definition);
		}
		$node = self::worker_record('WorkerNode');
		self::checked_text($worker, "$node = type { $frame }");
		self::checked_text($worker, "getelementptr { %control, $node }, ptr null, i32 1");
		if (($caller !== null && str_contains($caller, "alloca $frame")) || str_contains($worker, "alloca $frame")) {
			throw new \RuntimeException('Expected only coallocated, stable worker frames');
		}

		$loop = self::worker_function('worker_loop', $module);
		$start = self::worker_function('host_start', $module);
		$join = self::worker_function('host_join', $module);
		$load = self::worker_function('host_load', $module);
		$store = self::worker_function('host_store', $module);
		$pause = self::worker_function('host_pause', $module);
		$stop = self::worker_function('host_stop_process', $module);
		$run = self::worker_function('host_run_job', $module);
		$job = self::JOB;
		$pair = '{ i64, i64 }';
		self::checked_text($worker, "define i64 @$loop(ptr %p0)");
		self::checked_text($stubs, "define $pair @$start(ptr %p0, ptr %p1)");
		self::checked_text($stubs, "define $pair @$join(i64 %p0)");
		self::checked_text($stubs, "define $pair @$load(ptr %p0)");
		self::checked_text($stubs, "define i64 @$store(ptr %p0, i64 %p1)");
		self::checked_text($stubs, "define i64 @$pause()");
		self::checked_text($stubs, "define i64 @$stop()");
		self::checked_text($stubs, "define i64 @$run(i64 %p0, i64 %p1)");
		$dispatch = self::worker_function('run_jobs', $module);
		self::checked_text($worker, "define $pair @$dispatch(i64 %p0, i64 %p1, i64 %p2, i64 %p3)");
		foreach ([$load, $store] as $access) {
			$prefix = $access === $load ? "define $pair" : 'define i64';
			$body = strstr($stubs, "$prefix @$access(");
			self::checked_text(strstr($body, "\n}", true), "getelementptr $frame, ptr %p0, i32 0, i32 3");
		}
		[$exit] = Llvm2_Target::facts()['external']['terminate'];
		[$hint_declaration, $hint_call] = match (Sdk_Target::descriptor()['workers']['spin_hint'] ?? null) {
			'x86-pause' => ['llvm.x86.sse2.pause()', 'llvm.x86.sse2.pause()'],
			'arm-yield' => ['llvm.aarch64.hint(i32)', 'llvm.aarch64.hint(i32 1)'],
			default => throw new \RuntimeException('Missing qualified worker spin hint'),
		};
		$prefix = $wrap ? '__wrap_' : '';
		$ir = Llvm2_Worker_Host::ir() . "\n" . implode("\n", $definitions) . "\n";
		$ir .= <<<IR

declare void @$exit(i32)
declare void @$hint_declaration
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

define hidden $pair @{$prefix}$start(ptr %out, ptr %context) {
entry:
  %status = call i32 @r2.worker.start(ptr %out, ptr @r2.worker.qualifier.entry, ptr %context)
  %word = sext i32 %status to i64
  %result = insertvalue $pair zeroinitializer, i64 %word, 0
  ret $pair %result
}

define hidden $pair @{$prefix}$join(i64 %thread) {
entry:
  %status = call i32 @r2.worker.join(i64 %thread)
  %word = sext i32 %status to i64
  %result = insertvalue $pair zeroinitializer, i64 %word, 0
  ret $pair %result
}

define hidden $pair @{$prefix}$load(ptr %frame) {
entry:
  %command = getelementptr $frame, ptr %frame, i32 0, i32 3
  %value = load atomic i64, ptr %command acquire, align 8
  %result = insertvalue $pair zeroinitializer, i64 %value, 0
  ret $pair %result
}

define hidden i64 @{$prefix}$store(ptr %frame, i64 %value) {
entry:
  %command = getelementptr $frame, ptr %frame, i32 0, i32 3
  store atomic i64 %value, ptr %command release, align 8
  ret i64 0
}

define hidden i64 @{$prefix}$pause() {
entry:
  call void @$hint_call
  ret i64 0
}

define hidden i64 @{$prefix}$run(i64 %jobs, i64 %index) {
entry:
  %base = inttoptr i64 %jobs to ptr
  %job = getelementptr $job, ptr %base, i64 %index
  %thunk = load ptr, ptr %job, align 8
  %context.addr = getelementptr $job, ptr %job, i32 0, i32 1
  %context = load ptr, ptr %context.addr, align 8
  call void %thunk(ptr %context)
  ret i64 0
}

define hidden i64 @{$prefix}$stop() {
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
			$symbol = self::worker_function($call, $module);
			self::checked_text($stubs, "define $pair @$symbol(ptr %p0)");
			[$entry] = $physical;
			$text = $parameters = [];
			foreach (array_slice($physical, 1) as $index => $slot) {
				$text[] = "  %slot.$index = getelementptr $frame, ptr %frame, i32 0, i32 $slot";
				$parameters[] = "ptr %slot.$index";
			}
			$places = implode("\n", $text);
			$args = implode(', ', $parameters);
			$ir .= <<<IR

define hidden $pair @{$prefix}$symbol(ptr %frame) {
entry:
$places
  %status = call i32 @r2.worker.$entry($args)
  %word = sext i32 %status to i64
  %result = insertvalue $pair zeroinitializer, i64 %word, 0
  ret $pair %result
}

IR;
		}
		return $ir;
	}

	private static function worker_function(string $name, ?string $module): string
	{
		$source = 'runtime_workers\\' . $name;
		return 'fn_' . ($module === null ? Link_Identity::symbol($source) : library_function::identity($module, $source, false));
	}

	private static function worker_record(string $name): string
	{
		return '%r_' . Link_Identity::symbol('runtime_workers\\' . $name);
	}

	private static function checked_text(string $source, string $expected): void
	{
		if (!str_contains($source, $expected)) throw new \RuntimeException("Missing qualified worker IR: $expected");
	}
}
