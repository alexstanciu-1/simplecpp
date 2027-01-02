<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Project opaque request pointers and byte ranges at the qualified C boundary.
 * Stage 3 M15 consume resolved request handle and byte span contracts.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::ABI, Responsibility::LLVM_INSTRUCTIONS)]
#[MigrationPending('M15')]
trait Llvm2_Fcgi
{
	/** Lower a qualified FastCGI companion role with its checked output and handle convention. */
	private function fcgi(lowered_runtime_call $step, string $id): string
	{
		$role = substr($step->operation, strlen('fcgi.'));
		if (str_starts_with($role, 'fail_')) {
			[$message, $code] = Runtime_Requirements::FCGI_FAILURES[substr($role, strlen('fail_'))]
				?? throw new \LogicException('Unknown FastCGI failure');
			if ($step->arguments || $step->result !== null) throw new \LogicException('Invalid FastCGI failure boundary');
			return $this->guard('false', $message, $code);
		}
		[$modes, $output] = match ($role) {
			'listen' => [['cstr', 'int_ref', 'int_ref', 'int_ref'], 'i64'],
			'close' => [['int', 'cstr', 'int', 'int'], null],
			'ready' => [['int', 'int', 'int_ref'], 'i64'],
			'error_text' => [['int'], 'string'],
			'accept' => [['int'], 'i64'],
			'parameter' => [['token', 'cstr'], 'string'],
			'environment' => [['token', 'int'], 'string'],
			'read' => [['token'], 'i64'],
			'body' => [['token', 'int'], 'string'],
			'write' => [['token', 'bytes'], 'i64'],
			'flush' => [['token'], 'i64'],
			'finish' => [['token'], null],
			default => throw new \LogicException('Unknown FastCGI host operation'),
		};
		$out = $step->result;
		$discarded_write = $role === 'write' && $out === null;
		if (count($step->arguments) !== count($modes) || (!$discarded_write && $out?->type !== $output)) {
			throw new \LogicException('Unqualified Runtime 2 FastCGI boundary: ' . $role . ' '
				. count($step->arguments) . ' ' . ($out?->type ?? 'void'));
		}
		$text = '';
		$inputs = $types = [];
		foreach ($modes as $index => $mode) {
			$argument = $step->arguments[$index];
			$value = $argument->value;
			$kind = match ($mode) {
				'token'=>'int',
				'cstr', 'bytes'=>'string',
				default=>$mode
			};
			if ($argument->kind !== $kind) throw new \LogicException('Invalid FastCGI host operand');
			if ($role === 'body' && $index === 1) continue;
			if ($kind === 'string') {
				if (!$value instanceof scalar_place || $value->type !== 'string') throw new \LogicException('Expected FastCGI host text');
				$view = "$id.part$index";
				$empty = $this->literal('');
				$text .= $this->view($value, $view)
					. "  $view.empty = icmp eq i64 $view.size, 0\n"
					. "  $view.ptr = select i1 $view.empty, ptr $empty, ptr $view.data\n";
				$inputs[] = "ptr $view.ptr";
				$types[] = 'ptr';
				if ($mode === 'bytes') {
					$text .= "  $view.used = sub i64 $view.size, 1\n"
						. "  $view.count = select i1 $view.empty, i64 0, i64 $view.used\n";
					$inputs[] = "i64 $view.count";
					$types[] = 'i64';
				}
			} elseif ($mode === 'token') {
				$text .= "  $id.token = inttoptr i64 " . self::operand($value) . " to ptr\n";
				$inputs[] = "ptr $id.token";
				$types[] = 'ptr';
			} else {
				$type = $mode === 'int_ref' ? 'ptr' : 'i64';
				$inputs[] = "$type " . self::operand($value);
				$types[] = $type;
			}
		}
		$host = "scpp_fcgi_host_$role";
		$type = $output === 'string' || $role === 'accept' ? 'ptr' : ($output ?? 'void');
		$this->globals[$host] = "declare $type @$host(" . implode(', ', $types) . ")\n";
		$call = "$type @$host(" . implode(', ', $inputs) . ')';
		if ($out === null) return $text . "  call $call\n";
		$text .= "  $id.native = call $call\n";
		if ($output === 'string') {
			if ($role === 'body') {
				$count = self::operand($step->arguments[1]->value);
				$text .= $this->foreign_byte_range($id, "$id.native", $count);
			} else {
				$this->c_string_view();
				$text .= "  $id.native_view = call {ptr,i64,i64} @entry.c_string_view(ptr $id.native)\n"
					. "  $id.view = alloca {ptr,i64,i64}, align 8\n"
					. "  store {ptr,i64,i64} $id.native_view, ptr $id.view, align 8\n";
			}
			return $text . $this->fresh_text($out, 'append_text', ["$id.view"]);
		}
		if ($role === 'accept') $text .= "  $id.word = ptrtoint ptr $id.native to i64\n";
		return $text . '  store i64 ' . ($role === 'accept' ? "$id.word" : "$id.native")
			. ', ptr ' . self::operand($out) . "\n";
	}
}
