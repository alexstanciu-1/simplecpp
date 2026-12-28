<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Project the trusted Connector/C calls through their fixed scalar and counted-byte boundary. */
trait Llvm2_MySqli
{
	private function mysqli_connector(lowered_runtime_call $step, string $id): string
	{
		[$inputs, $result] = match ($step->operation) {
			'mysqli.init' => [[], 'i64'],
			'mysqli.connect' => [['int', 'string', 'string', 'string', 'string', 'int', 'string'], 'i64'],
			'mysqli.close', 'mysqli.free_result' => [['int'], null],
			'mysqli.errno', 'mysqli.insert_id', 'mysqli.affected_rows', 'mysqli.num_rows',
			'mysqli.begin_transaction', 'mysqli.commit', 'mysqli.rollback', 'mysqli.transaction_status' => [['int'], 'i64'],
			'mysqli.error' => [['int'], 'string'],
			'mysqli.charset' => [['int', 'string'], 'i64'],
			'mysqli.query' => [['int', 'string', 'int_ref'], 'i64'],
		};
		$output = $step->result;
		if (array_column($step->arguments, 'kind') !== $inputs || $output?->type !== $result) {
			throw new \LogicException('Invalid Runtime 2 mysqli host signature');
		}
		$name = 'scpp_' . str_replace('.', '_', $step->operation);
		$text = '';
		$arguments = $types = [];
		foreach ($step->arguments as $index => $argument) {
			$value = $argument->value;
			if ($argument->kind === 'string') {
				if (!$value instanceof scalar_place || $value->type !== 'string') throw new \LogicException('Expected mysqli byte input');
				$view = "$id.part$index";
				$empty = $this->literal('');
				$text .= $this->view($value, $view)
					. "  $view.empty = icmp eq i64 $view.size, 0\n"
					. "  $view.ptr = select i1 $view.empty, ptr $empty, ptr $view.data\n";
				$arguments[] = "ptr $view.ptr";
				$types[] = 'ptr';
				if ($step->operation === 'mysqli.query') {
					$text .= "  $view.used = sub i64 $view.size, 1\n"
						. "  $view.count = select i1 $view.empty, i64 0, i64 $view.used\n";
					$arguments[] = "i64 $view.count";
					$types[] = 'i64';
				}
			} else {
				$type = $argument->kind === 'int_ref' ? 'ptr' : 'i64';
				$types[] = $type;
				$arguments[] = "$type " . self::operand($value);
			}
		}
		$type = match ($result) {'string' => 'ptr', null => 'void', default => $result};
		$this->globals[$name] = "declare $type @$name(" . implode(', ', $types) . ")\n";
		$call = "call $type @$name(" . implode(', ', $arguments) . ")\n";
		if ($output === null) return $text . "  $call";
		if ($result === 'string') {
			$length = $this->external('c_string_length');
			return $text . "  $id.bytes = $call"
				. "  $id.length = call $length(ptr $id.bytes)\n" . $this->fresh_counted_c_text($output, $id);
		}
		return $text . "  $id.result = $call  store i64 $id.result, ptr " . self::operand($output) . "\n";
	}
}
