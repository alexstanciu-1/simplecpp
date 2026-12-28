<?php

declare(strict_types=1);
namespace scpp\compiler;

/** The lifecycle provider keeps the libcurl process initialization and error messages private. */
trait Llvm2_Curl
{
	private function curl_lifecycle(lowered_runtime_call $step, string $id): string
	{
		$argument = $step->arguments[0] ?? null;
		$out = $step->result;
		if (($step->declaration[0] ?? null) !== 'curl-lifecycle-companion' || $out === null) {
			throw new \LogicException('Unqualified Runtime 2 curl lifecycle binding');
		}
		if ($step->operation === 'curl.global_init' && !$step->arguments && $out->type === 'i64') {
			$this->globals['scpp_curl_lifecycle_global_init'] = "declare i32 @scpp_curl_lifecycle_global_init()\n";
			return "  $id.status = call i32 @scpp_curl_lifecycle_global_init()\n"
				. "  $id = zext i32 $id.status to i64\n  store i64 $id, ptr " . self::operand($out) . "\n";
		}
		if ($step->operation !== 'curl.error_text' || count($step->arguments) !== 1
			|| $argument->kind !== 'int' || $out->type !== 'string') {
			throw new \LogicException('Unqualified Runtime 2 curl error text binding');
		}
		$this->globals['curl_easy_strerror'] = "declare ptr @curl_easy_strerror(i32)\n";
		$length = $this->external('c_string_length');
		$append = '@' . Llvm2_Target::text()['roles']['append_text']['name'];
		$this->globals['append_text'] = "declare i64 $append(ptr, ptr)\n";
		$code = self::operand($argument->value);
		$target = self::operand($out);
		$ops = $this->text_ops();
		$label = substr($id, 1);
		return <<<IR
  $id.code = trunc i64 $code to i32
  $id.bytes = call ptr @curl_easy_strerror(i32 $id.code)
  $id.length = call $length(ptr $id.bytes)
  $id.count = add i64 $id.length, 1
  $id.range.start = insertvalue {ptr,i64,i64} poison, ptr $id.bytes, 0
  $id.range.used = insertvalue {ptr,i64,i64} $id.range.start, i64 $id.count, 1
  $id.range = insertvalue {ptr,i64,i64} $id.range.used, i64 $id.count, 2
  $id.view = alloca {ptr,i64,i64}, align 8
  store {ptr,i64,i64} $id.range, ptr $id.view, align 8
  call void $ops.init(ptr $target)
  $id.state = call i64 $append(ptr $target, ptr $id.view)
  $id.failed = icmp ne i64 $id.state, 0
  br i1 $id.failed, label %$label.fail, label %$label.ok
$label.fail:
  call void $ops.drop(ptr $target)
IR
			. "\n" . $this->propagate("$id.state") . "$label.ok:\n";
	}
}
