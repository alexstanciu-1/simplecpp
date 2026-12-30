<?php
declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/compiler/05_backend/emit_llvm_2/returns.php';

/** Test-only boundary for the reserved language exception alternatives. */
final class Owned_Probe
{
	use Llvm2_Failures;

	private function ownership(): void
	{
		// The containing module already emits its real @release and finalizer.
	}

	public function emit(string $mode): string
	{
		$text = "define { i64, i64 } @probe(i64 %v) {\n  %slot = alloca ptr\n"
			. "  %state = call i64 @fn_make(ptr %slot, i64 %v)\n  %ok = icmp eq i64 %state, 0\n"
			. "  br i1 %ok, label %made, label %fail\nfail:\n"
			. "  %failed = insertvalue { i64, i64 } zeroinitializer, i64 %state, 1\n  ret { i64, i64 } %failed\n"
			. "made:\n  %owner = load ptr, ptr %slot\n" . self::pack_owner('%tagged', '%owner', $mode === 'throw');
		$state = '%tagged';
		if ($mode === 'consume') {
			$text .= self::throw_result('%thrown', $state);
			$state = '%thrown';
		} elseif ($mode === 'discard') {
			$text .= Llvm2_Return::compact_word()->failure_test('%wrong', '%tagged') . "  br i1 %wrong, label %fail, label %ordinary\nordinary:\n"
				. $this->discard('%tagged');
			$state = '0';
		}
		return $text . "  %result = insertvalue { i64, i64 } zeroinitializer, i64 $state, 1\n"
			. "  ret { i64, i64 } %result\n}\n";
	}
}

echo (new Owned_Probe())->emit($argv[1]);
