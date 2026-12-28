<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Fixed scalar/byte projection for the private Linux child ABI. */
trait Llvm2_Process_Child
{
	private function process_child(lowered_runtime_call $step, string $id): string
	{
		$bindings = match ($step->operation) {
			'process.child_sigchld' => ['scpp_child_sigchld', [], 'i64'],
			'process.child_owned' => ['scpp_child_owned', ['token'], 'i64'],
			'process.child_observe' => ['scpp_child_observe', ['token', 'int'], 'i64'],
			'process.child_signal' => ['scpp_child_signal', ['token'], 'i64'],
			'process.child_reap' => ['scpp_child_reap', ['token', 'int_ref', 'int_ref'], 'i64'],
			'process.child_elapsed' => ['scpp_child_elapsed', ['token'], 'i64'],
			'process.child_delay' => ['scpp_child_delay', [], null],
			'process.child_close' => ['scpp_child_close', ['token'], 'i64'],
			'process.child_drop' => ['scpp_child_drop', ['token'], null],
			'process.child_launch' => ['scpp_child_start', ['string', 'string', 'string', 'int', 'string', 'int_ref', 'int_ref'], 'i64'],
			'process.child_capture' => ['scpp_child_capture', ['token', 'int', 'int_ref'], 'string'],
			'process.child_error_text' => ['strerror', ['int'], 'string'],
			'process.channel_launch' => ['scpp_channel_start', ['string', 'string', 'string', 'int', 'int_ref', 'int_ref'], 'i64'],
			'process.channel_now' => ['scpp_channel_now', [], 'i64'],
			'process.channel_ready' => ['scpp_channel_ready', ['token', 'int', 'int'], 'i64'],
			'process.channel_receive' => ['scpp_channel_receive', ['token'], 'i64'],
			'process.channel_take' => ['scpp_channel_bytes', ['token', 'int'], 'string'],
			'process.channel_send' => ['scpp_channel_send', ['token', 'string', 'int'], 'i64'],
			'process.fragment_launch' => ['scpp_fragment_start', ['string', 'string', 'string', 'int', 'int_ref', 'int_ref'], 'i64'],
			'process.fragment_ready' => ['scpp_fragment_ready', ['token', 'int', 'int'], 'i64'],
			'process.fragment_stderr' => ['scpp_fragment_stderr', ['token'], 'i64'],
		};
		[$host, $operands, $output] = $bindings;
		$out = $step->result;
		$service = match (true) {
			str_starts_with($step->operation, 'process.fragment_') => Runtime_Requirements::PROCESS_FRAGMENT,
			str_starts_with($step->operation, 'process.channel_') => Runtime_Requirements::PROCESS_CHANNEL,
			default => Runtime_Requirements::PROCESS_CHILD,
		};
		if (count($step->arguments) !== count($operands) || $out?->type !== $output || ($step->declaration[0] ?? null) !== $service) {
			throw new \LogicException('Unqualified Runtime 2 process child boundary');
		}
		$text = '';
		$input = $types = [];
		foreach ($operands as $slot => $mode) {
			$argument = $step->arguments[$slot];
			$value = $argument->value;
			if ($argument->kind !== ($mode === 'token' ? 'int' : $mode)) {
				throw new \LogicException('Invalid process child operand');
			}
			if ($mode === 'string') {
				if (!$value instanceof scalar_place || $value->type !== 'string') throw new \LogicException('Expected child byte input');
				$view = "$id.part$slot";
				$empty = $this->literal('');
				$text .= $this->view($value, $view)
					. "  $view.empty = icmp eq i64 $view.size, 0\n"
					. "  $view.ptr = select i1 $view.empty, ptr $empty, ptr $view.data\n";
				$input[] = "ptr $view.ptr";
				$types[] = 'ptr';
				if ($slot === 2 || $slot === 4 || $host === 'scpp_channel_send') {
					$text .= "  $view.used = sub i64 $view.size, 1\n"
						. "  $view.count = select i1 $view.empty, i64 0, i64 $view.used\n";
					$input[] = "i64 $view.count";
					$types[] = 'i64';
				}
			} elseif ($mode === 'token') {
				$token = self::operand($value);
				$text .= "  $id.child = inttoptr i64 $token to ptr\n";
				$input[] = "ptr $id.child";
				$types[] = 'ptr';
			} else {
				$type = $mode === 'int_ref' ? 'ptr' : 'i64';
				$input[] = "$type " . self::operand($value);
				$types[] = $type;
			}
		}
		if ($host === 'scpp_child_capture') return $text . $this->process_child_capture($out, $id, $input);
		if ($host === 'scpp_channel_bytes') {
			$this->globals[$host] = "declare ptr @$host(ptr)\n";
			$count = self::operand($step->arguments[1]->value);
			return $text . "  $id.bytes = call ptr @$host(ptr $id.child)\n"
				. "  $id.count = add i64 $count, 0\n" . $this->process_child_range($id)
				. $this->fresh_text($out, 'append_text', ["$id.view"]);
		}
		if ($host === 'strerror') {
			$this->globals['strerror'] = "declare ptr @strerror(i32)\n";
			$errno = self::operand($step->arguments[0]->value);
			$length = $this->external('c_string_length');
			return "  $id.errno = trunc i64 $errno to i32\n  $id.bytes = call ptr @strerror(i32 $id.errno)\n"
				. "  $id.count = call $length(ptr $id.bytes)\n" . $this->process_child_range($id)
				. $this->fresh_text($out, 'append_text', ["$id.view"]);
		}
		if ($host === 'scpp_child_reap') {
			array_splice($input, 1, 0, ['i64 0']);
			array_splice($types, 1, 0, ['i64']);
		}
		$type = $output ?? 'void';
		$call = "$type @$host(" . implode(', ', $input) . ')';
		$this->globals[$host] = "declare $type @$host(" . implode(', ', $types) . ")\n";
		if ($out === null) return $text . "  call $call\n";
		$text .= "  $id.result = call $call\n";
		if (in_array($host, ['scpp_child_start', 'scpp_channel_start', 'scpp_fragment_start'], true)) {
			$text .= "  $id.available = icmp sge i64 $id.result, 0\n" . $this->guard("$id.available", 'allocation_failed');
		}
		return $text . "  store i64 $id.result, ptr " . self::operand($out) . "\n";
	}

	/** Copy a completed host capture and release its staging allocation on both paths. */
	private function process_child_capture(scalar_place $out, string $id, array $input): string
	{
		$ops = $this->text_ops();
		$append = '@' . Llvm2_Target::text()['roles']['append_text']['name'];
		$this->globals['append_text'] = "declare i64 $append(ptr, ptr)\n";
		$this->globals['scpp_child_capture'] = "declare ptr @scpp_child_capture(ptr, i64, ptr, ptr)\n";
		$release = $this->external('release');
		$target = self::operand($out);
		$label = substr($id, 1);
		[$child, $which, $error] = $input;
		$raw_error = substr($error, 4);
		$text = <<<IR
  $id.length = alloca i64, align 8
  call void $ops.init(ptr $target)
  $id.bytes = call ptr @scpp_child_capture($child, $which, ptr $id.length, $error)
  $id.result = load i64, ptr $raw_error, align 8
  $id.available = icmp sge i64 $id.result, 0

IR;
		$text .= $this->guard("$id.available", 'allocation_failed');
		$text .= <<<IR
  $id.found = icmp ne ptr $id.bytes, null
  br i1 $id.found, label %$label.copy, label %$label.done
$label.copy:
  $id.count = load i64, ptr $id.length, align 8

IR;
		return $text . $this->process_child_range($id) . <<<IR
  $id.state = call i64 $append(ptr $target, ptr $id.view)
  call $release(ptr $id.bytes)
  $id.failed = icmp ne i64 $id.state, 0
  br i1 $id.failed, label %$label.fail, label %$label.done
$label.fail:
  call void $ops.drop(ptr $target)

IR
			. $this->propagate("$id.state") . "$label.done:\n";
	}

	private function process_child_range(string $id): string
	{
		return <<<IR
  $id.used = add nuw i64 $id.count, 1
  $id.range.start = insertvalue {ptr,i64,i64} poison, ptr $id.bytes, 0
  $id.range.used = insertvalue {ptr,i64,i64} $id.range.start, i64 $id.used, 1
  $id.range = insertvalue {ptr,i64,i64} $id.range.used, i64 $id.used, 2
  $id.view = alloca {ptr,i64,i64}, align 8
  store {ptr,i64,i64} $id.range, ptr $id.view, align 8

IR;
	}
}
