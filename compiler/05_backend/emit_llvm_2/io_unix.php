<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Marshal canonical bytes and descriptors into local stream operations.
 * Stage 3 M15 marshal stream descriptors from the qualified Unix binding.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::ABI, Responsibility::LLVM_INSTRUCTIONS)]
#[MigrationPending('M15')]
trait Llvm2_Io_Unix
{
	/** Select the qualified Unix stream role and its checked host argument and output handling. */
	private function io_unix(lowered_runtime_call $step, string $id): string
	{
		$role = substr($step->operation, strlen('io.unix_'));
		$diagnostics = [
			'require_timeout'=>'Invalid Unix stream timeout',
			'require_updated'=>'Cannot set Unix stream timeout',
			'require_write'=>'Cannot write service message',
		];
		if (isset($diagnostics[$role])) {
			$message = $diagnostics[$role];
			$valid = self::operand($step->arguments[0]->value);
			return "  $id.valid = icmp ne i64 $valid, 0\n"
				. $this->guard("$id.valid", $message, Llvm2_Target::io_unix_diagnostics()[$message]);
		}
		if ($role === 'close') {
			$bindings = Llvm2_Target::io_stream_external();
			if (isset($bindings['io_unix_close'])) {
				$close = $this->external('io_unix_close', $bindings);
				return "  call $close(i64 " . self::operand($step->arguments[0]->value) . ")\n";
			}
			$close = $this->external('filesystem_snapshot_close');
			$fd = self::operand($step->arguments[0]->value);
			return "  $id.fd = trunc i64 $fd to i32\n  call $close(i32 $id.fd)\n";
		}
		if ($role === 'receive') return $this->io_unix_receive($step, $id);

		[$host, $modes, $output] = match ($role) {
			'listen' => ['scpp_unix_listen', ['path', 'int_ref', 'int_ref'], 'i64'],
			'unlink' => ['scpp_unix_unlink_bound', ['path', 'int', 'int'], null],
			'connect' => ['scpp_unix_connect', ['path'], 'i64'],
			'accept' => ['scpp_unix_accept', ['int', 'float64_bits'], 'i64'],
			'valid_seconds' => ['scpp_unix_valid_seconds', ['float64_bits'], 'i64'],
			'send' => ['scpp_unix_send', ['int', 'bytes', 'int'], 'i64'],
			'set_timeout' => ['scpp_unix_set_timeout', ['int', 'int'], 'i64'],
			default => throw new \LogicException('Unknown Unix endpoint operation'),
		};
		if (count($step->arguments) !== count($modes) || $step->result?->type !== $output) {
			throw new \LogicException('Invalid Unix endpoint boundary');
		}
		$text = '';
		$parameters = $types = [];
		foreach ($modes as $index => $mode) {
			$argument = $step->arguments[$index];
			$value = $argument->value;
			$kind = $mode === 'path' || $mode === 'bytes' ? 'string' : $mode;
			if ($argument->kind !== $kind) throw new \LogicException('Invalid Unix endpoint operand');
			if ($mode === 'path' || $mode === 'bytes') {
				if (!$value instanceof scalar_place || $value->type !== 'string') throw new \LogicException('Expected Unix endpoint text');
				$view = "$id.part$index";
				$empty = $this->literal('');
				$text .= $this->view($value, $view)
					. "  $view.empty = icmp eq i64 $view.size, 0\n"
					. "  $view.ptr = select i1 $view.empty, ptr $empty, ptr $view.data\n";
				$parameters[] = "ptr $view.ptr";
				$types[] = 'ptr';
				if ($mode === 'bytes') {
					$text .= "  $view.used = sub i64 $view.size, 1\n"
						. "  $view.count = select i1 $view.empty, i64 0, i64 $view.used\n";
					$parameters[] = "i64 $view.count";
					$types[] = 'i64';
				}
			} elseif ($mode === 'float64_bits') {
				$text .= "  $id.seconds = bitcast i64 " . self::operand($value) . " to double\n";
				$parameters[] = "double $id.seconds";
				$types[] = 'double';
			} else {
				$type = $mode === 'int_ref' ? 'ptr' : 'i64';
				$parameters[] = "$type " . self::operand($value);
				$types[] = $type;
			}
		}
		$returns = $output ?? 'void';
		$invocation = "$returns @$host(" . implode(', ', $parameters) . ')';
		$this->globals[$host] = "declare $returns @$host(" . implode(', ', $types) . ")\n";
		if ($output === null) return $text . "  call $invocation\n";
		return $text . "  $id.result = call $invocation\n"
			. "  store i64 $id.result, ptr " . self::operand($step->result) . "\n";
	}

	/** Copy a bounded read into canonical text, with no accumulation in the host boundary. */
	private function io_unix_receive(lowered_runtime_call $step, string $id): string
	{
		if (count($step->arguments) !== 2 || $step->result?->type !== 'string') {
			throw new \LogicException('Unqualified Unix endpoint receive');
		}
		$ops = $this->text_ops();
		$append = '@' . Llvm2_Target::text()['roles']['append_text']['name'];
		$this->globals['append_text'] = "declare i64 $append(ptr, ptr)\n";
		$this->globals['scpp_unix_receive'] = "declare i64 @scpp_unix_receive(i64, ptr, i64)\n";
		$this->globals['io.unix_receive'] ??= <<<IR
define internal i64 @io.unix_receive(ptr %out, i64 %fd, ptr %status) {
  call void $ops.init(ptr %out)
  %buffer = alloca [4097 x i8], align 16
  %count = call i64 @scpp_unix_receive(i64 %fd, ptr %buffer, i64 4096)
  %positive = icmp sgt i64 %count, 0
  br i1 %positive, label %copy, label %empty
empty:
  %negative = sub i64 0, %count
  store i64 %negative, ptr %status
  ret i64 0
copy:
  store i64 0, ptr %status
  %end = getelementptr inbounds i8, ptr %buffer, i64 %count
  store i8 0, ptr %end
  %used = add nuw i64 %count, 1
  %view.0 = insertvalue {ptr,i64,i64} poison, ptr %buffer, 0
  %view.1 = insertvalue {ptr,i64,i64} %view.0, i64 %used, 1
  %view.2 = insertvalue {ptr,i64,i64} %view.1, i64 %used, 2
  %view = alloca {ptr,i64,i64}, align 8
  store {ptr,i64,i64} %view.2, ptr %view, align 8
  %state = call i64 $append(ptr %out, ptr %view)
  ret i64 %state
}

IR;
		$out = self::operand($step->result);
		$fd = self::operand($step->arguments[0]->value);
		$status = self::operand($step->arguments[1]->value);
		$label = substr($id, 1);
		return "  $id.state = call i64 @io.unix_receive(ptr $out, i64 $fd, ptr $status)\n"
			. "  $id.success = icmp eq i64 $id.state, 0\n"
			. "  br i1 $id.success, label %$label.ok, label %$label.fail\n$label.fail:\n"
			. "  call void $ops.drop(ptr $out)\n"
			. $this->propagate("$id.state") . "$label.ok:\n";
	}
}
