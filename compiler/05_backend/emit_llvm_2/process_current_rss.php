<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * The trusted current RSS bridge keeps its file stream and scan format private.
 * Stage 3 M15 isolate the host stream and scan format behind the RSS operation.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::ABI, Responsibility::LLVM_INSTRUCTIONS)]
#[MigrationPending('M15')]
trait Llvm2_Process_Current_Rss
{
	/** Deliver one resident-page sample and publish its page size on success. */
	private function process_current_rss_pages(lowered_runtime_call $step, string $id): string
	{
		$argument = $step->arguments[0] ?? null;
		$page_size = $argument?->value;
		if (count($step->arguments) !== 1 || $argument?->kind !== 'int_ref' || !$page_size instanceof scalar_place
			|| $page_size->type !== 'i64' || $step->result?->type !== 'i64'
			|| ($step->declaration[0] ?? null) !== 'process-current-rss') {
			throw new \LogicException('Unqualified Runtime 2 current RSS sample');
		}
		if (!isset($this->globals['process.current_rss_pages'])) $this->process_current_rss_reader();
		$output = self::operand($page_size);
		return "  $id = call i64 @process.current_rss_pages(ptr $output)\n"
			. "  store i64 $id, ptr " . self::operand($step->result) . "\n";
	}

	/** Finish the fixed-format observation before returning any payload to authored code. */
	private function process_current_rss_reader(): void
	{
		$layout = Llvm2_Target::process_current_rss();
		if (isset($layout['sample'])) {
			$host = $this->external($layout['sample']);
			$this->globals['process.current_rss_pages'] = <<<IR
define internal i64 @process.current_rss_pages(ptr %out.page_size) {
entry:
  %pages = call $host(ptr %out.page_size)
  ret i64 %pages
}

IR;
			return;
		}
		$open = $this->external('filesystem_open');
		$close = $this->external('filesystem_close');
		$page_size = $this->external('process_current_sysconf');
		$scan = $this->external('process_current_scan');
		$path = $this->literal('/proc/self/statm');
		$mode = $this->literal('r');
		$format = $this->literal('%*s %lld');
		$alignment = $layout['word_alignment'];
		$this->globals['process.current_rss_pages'] = <<<IR
define internal i64 @process.current_rss_pages(ptr %out.page_size) {
entry:
  %pages = alloca i64, align $alignment
  store i64 0, ptr %pages, align $alignment
  %file = call $open(ptr $path, ptr $mode)
  %page.size = call $page_size(i32 {$layout['page_size_selector']})
  %opened = icmp ne ptr %file, null
  br i1 %opened, label %opened.file, label %failed
opened.file:
  %page.valid = icmp sgt i64 %page.size, 0
  br i1 %page.valid, label %scan, label %close
scan:
  %assigned = call $scan(ptr %file, ptr $format, ptr %pages)
  %converted = icmp eq i32 %assigned, 1
  br label %close
close:
  %ready = phi i1 [false, %opened.file], [%converted, %scan]
  call $close(ptr %file)
  br i1 %ready, label %success, label %failed
success:
  %resident = load i64, ptr %pages, align $alignment
  store i64 %page.size, ptr %out.page_size, align $alignment
  ret i64 %resident
failed:
  ret i64 0
}

IR;
	}
}
