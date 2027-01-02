<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * The trusted peak RSS host bridge keeps the resource-usage record private.
 * Stage 3 M15 keep resource usage layout in the qualified peak RSS binding.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::ABI, Responsibility::LLVM_INSTRUCTIONS)]
#[MigrationPending('M15')]
trait Llvm2_Process_Peak_Rss
{
	/** Deliver one signed KiB sample without exposing the host record or a stale field. */
	private function process_peak_rss_kib(lowered_runtime_call $step, string $id): string
	{
		if ($step->arguments !== [] || $step->result?->type !== 'i64'
			|| ($step->declaration[0] ?? null) !== 'process-peak-rss') {
			throw new \LogicException('Unqualified Runtime 2 peak RSS sample');
		}
		if (!isset($this->globals['process.peak_rss_kib'])) {
			$layout = Llvm2_Target::process_peak_rss();
			if (isset($layout['sample'])) {
				$host = $this->external($layout['sample']);
				return "  $id = call $host()\n  store i64 $id, ptr " . self::operand($step->result) . "\n";
			}
			$host = $this->external('process_peak_getrusage');
			$this->globals['process.peak_rss_kib'] = <<<IR
define internal i64 @process.peak_rss_kib() {
entry:
  %sample = alloca [{$layout['record_size']} x i8], align {$layout['record_alignment']}
  store [{$layout['record_size']} x i8] zeroinitializer, ptr %sample, align {$layout['record_alignment']}
  %status = call $host(i32 {$layout['selector']}, ptr %sample)
  %ready = icmp eq i32 %status, 0
  br i1 %ready, label %success, label %failed
success:
  %field = getelementptr inbounds i8, ptr %sample, i64 {$layout['peak_offset']}
  %value = load i64, ptr %field, align 8
  ret i64 %value
failed:
  ret i64 0
}

IR;
		}
		return "  $id = call i64 @process.peak_rss_kib()\n  store i64 $id, ptr " . self::operand($step->result) . "\n";
	}
}
