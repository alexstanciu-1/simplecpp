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
		if (($step->declaration[0] ?? null) !== 'curl-lifecycle-companion') {
			throw new \LogicException('Unqualified Runtime 2 curl lifecycle binding');
		}
		if (str_starts_with($step->operation, 'curl.capture_')) return $this->curl_capture($step, $id);
		if ($out === null) throw new \LogicException('Expected Runtime 2 curl lifecycle output');
		if (in_array($step->operation, ['curl.global_init', 'curl.code_limit'], true) && !$step->arguments && $out->type === 'i64') {
			$operation = 'scpp_curl_lifecycle_' . substr($step->operation, strlen('curl.'));
			$this->globals[$operation] = "declare i32 @$operation()\n";
			return "  $id.status = call i32 @$operation()\n"
				. "  $id = zext i32 $id.status to i64\n  store i64 $id, ptr " . self::operand($out) . "\n";
		}
		if ($step->operation !== 'curl.error_text' || count($step->arguments) !== 1
			|| $argument->kind !== 'int' || $out->type !== 'string') {
			throw new \LogicException('Unqualified Runtime 2 curl error text binding');
		}
		$this->globals['curl_easy_strerror'] = "declare ptr @curl_easy_strerror(i32)\n";
		$length = $this->external('c_string_length');
		$code = self::operand($argument->value);
		$read = "  $id.code = trunc i64 $code to i32\n"
			. "  $id.bytes = call ptr @curl_easy_strerror(i32 $id.code)\n"
			. "  $id.length = call $length(ptr $id.bytes)\n";
		return $read . $this->curl_capture_text($out, $id);
	}

	/** Project opaque native captures through fixed functions, leaving all C layouts private. */
	private function curl_capture(lowered_runtime_call $step, string $id): string
	{
		$shape = match ($step->operation) {
			'curl.capture_run' => [10, 'i64'],
			'curl.capture_word' => [2, 'i64'],
			'curl.capture_text' => [2, 'string'],
			'curl.capture_drop' => [1, null],
		};
		$out = $step->result;
		if ([count($step->arguments), $out?->type] !== $shape) throw new \LogicException('Invalid curl capture shape');
		$operation = 'scpp_' . str_replace('.', '_', $step->operation);
		$args = $step->arguments;
		if ($step->operation === 'curl.capture_run') {
			$this->globals[$operation] = "declare ptr @$operation(ptr, ptr, ptr, ptr, i64, i64, i64, i64, i64, i64, i64)\n";
			$reads = '';
			$inputs = [];
			foreach (array_slice($args, 0, 4) as $slot => $argument) {
				if (!$argument->value instanceof scalar_place || $argument->value->type !== 'string') {
					throw new \LogicException('Invalid curl capture text operand');
				}
				$reads .= $this->view($argument->value, "$id.text$slot");
				$inputs[] = "ptr $id.text{$slot}.data";
			}
			$reads .= "  $id.body_bytes = sub i64 $id.text3.size, 1\n";
			$inputs[] = "i64 $id.body_bytes";
			foreach (array_slice($args, 4) as $argument) {
				if ($argument->kind !== 'int') throw new \LogicException('Invalid curl capture word operand');
				$inputs[] = 'i64 ' . self::operand($argument->value);
			}
			return $reads . "  $id.owner = call ptr @$operation(" . implode(', ', $inputs) . ")\n"
				. "  $id.present = icmp ne ptr $id.owner, null\n" . $this->guard("$id.present", 'allocation_failed')
				. "  $id = ptrtoint ptr $id.owner to i64\n  store i64 $id, ptr " . self::operand($out) . "\n";
		}
		foreach ($args as $argument) if ($argument->kind !== 'int') throw new \LogicException('Invalid curl capture token operand');
		$token = self::operand($args[0]->value);
		$text = "  $id.owner = inttoptr i64 $token to ptr\n";
		if ($step->operation === 'curl.capture_drop') {
			$this->globals[$operation] = "declare void @$operation(ptr)\n";
			return $text . "  call void @$operation(ptr $id.owner)\n";
		}
		$selector = self::operand($args[1]->value);
		if ($step->operation === 'curl.capture_word') {
			$this->globals[$operation] = "declare i64 @$operation(ptr, i64)\n";
			return $text . "  $id = call i64 @$operation(ptr $id.owner, i64 $selector)\n"
				. "  $id.available = icmp sge i64 $id, 0\n" . $this->guard("$id.available", 'allocation_failed')
				. "  store i64 $id, ptr " . self::operand($out) . "\n";
		}
		$this->globals[$operation] = "declare ptr @$operation(ptr, i64, ptr)\n";
		$text .= "  $id.length.slot = alloca i64, align 8\n"
			. "  $id.bytes = call ptr @$operation(ptr $id.owner, i64 $selector, ptr $id.length.slot)\n"
			. "  $id.length = load i64, ptr $id.length.slot, align 8\n";
		return $text . $this->curl_capture_text($out, $id);
	}

	/** Copy a synchronous counted C view before the lexical owner can release it. */
	private function curl_capture_text(scalar_place $out, string $id): string
	{
		$append = '@' . Llvm2_Target::text()['roles']['append_text']['name'];
		$this->globals['append_text'] = "declare i64 $append(ptr, ptr)\n";
		$target = self::operand($out);
		$ops = $this->text_ops();
		$label = substr($id, 1);
		return <<<IR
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
