<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../lowering/requirements.php';
require_once __DIR__ . '/target.php';

/**
 * Private pthread bridge for authored scheduling and synchronization.
 * Stage 3 M14 keep pthread storage and synchronization inside the target bridge.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::TARGET, Responsibility::ABI, Responsibility::LLVM_TYPES, Responsibility::LLVM_INSTRUCTIONS)]
#[MigrationPending('M14')]
final class Llvm2_Worker_Host
{
	/** @return array{thread:string,mutex:string,condition:string} Fixed opaque slots with target alignment. */
	public static function storage_types(): array
	{
		$layout = Llvm2_Target::worker_host();
		$mutex_words = intdiv($layout['mutex_bytes'], $layout['mutex_alignment']);
		$condition_words = intdiv($layout['condition_bytes'], $layout['condition_alignment']);
		return ['thread' => 'i64', 'mutex' => "[$mutex_words x i64]", 'condition' => "[$condition_words x i64]"];
	}

	/** The caller owns initialization, predicates, status handling and shutdown. */
	public static function ir(): string
	{
		$layout = Llvm2_Target::worker_host();
		$external = Llvm2_Target::facts()['external'];
		[$start] = $external['worker_thread_start'];
		[$count] = $external['process_current_sysconf'];
		$alignment = $layout['thread_alignment'];
		$online = $layout['online_processors'];
		[$join, , $join_types] = $external['worker_thread_join'];
		$token = $join_types[0];
		// The authored pool stores one opaque word. Convert only at a pointer-valued pthread boundary.
		$publish = match ($token) {
			'i64' => "  %thread = load i64, ptr %fresh, align $alignment",
			'ptr' => "  %native = load ptr, ptr %fresh, align $alignment\n  %thread = ptrtoint ptr %native to i64",
			default => throw new \LogicException('Unqualified pthread token'),
		};
		$text = <<<IR
declare i32 @$start(ptr, ptr, ptr, ptr)
declare i64 @$count(i32)

define hidden i32 @r2.worker.start(ptr %out, ptr %callback, ptr %context) {
entry:
  %fresh = alloca $token, align $alignment
  %status = call i32 @$start(ptr %fresh, ptr null, ptr %callback, ptr %context)
  %started = icmp eq i32 %status, 0
  br i1 %started, label %publish, label %done
publish:
$publish
  store i64 %thread, ptr %out, align $alignment
  br label %done
done:
  ret i32 %status
}

define hidden i64 @r2.worker.online_count() {
entry:
  %online = call i64 @$count(i32 $online)
  ret i64 %online
}

IR;
		$operations = [
			'join' => ['worker_thread_join', '%thread', 'null'],
			'mutex.init' => ['worker_mutex_init', '%mutex', 'null'],
			'mutex.destroy' => ['worker_mutex_destroy', '%mutex'],
			'mutex.lock' => ['worker_mutex_lock', '%mutex'],
			'mutex.unlock' => ['worker_mutex_unlock', '%mutex'],
			'condition.init' => ['worker_condition_init', '%condition', 'null'],
			'condition.destroy' => ['worker_condition_destroy', '%condition'],
			'park' => ['worker_condition_park', '%condition', '%mutex'],
			'wake_one' => ['worker_condition_wake_one', '%condition'],
			'wake_all' => ['worker_condition_wake_all', '%condition'],
		];
		if ($token === 'ptr')
		{
			unset($operations['join']);
			$text .= <<<IR

declare i32 @$join(ptr, ptr)
define hidden i32 @r2.worker.join(i64 %thread) {
entry:
  %native = inttoptr i64 %thread to ptr
  %status = call i32 @$join(ptr %native, ptr null)
  ret i32 %status
}

IR;
		}
		foreach ($operations as $entry => $operation) {
			[$native, $result, $types] = $external[$operation[0]];
			$parameters = $operands = [];
			foreach (array_slice($operation, 1) as $i => $argument) {
				$parameter = $types[$i] . ' ' . $argument;
				if ($argument !== 'null') $parameters[] = $parameter;
				$operands[] = $parameter;
			}
			$text .= "
declare $result @$native(" . implode(', ', $types) . ")
"
				. "define hidden $result @r2.worker.$entry(" . implode(', ', $parameters) . ") {
"
				. "entry:
  %status = call $result @$native(" . implode(', ', $operands) . ")
"
				. "  ret $result %status
}
";
		}
		return $text;
	}
}
