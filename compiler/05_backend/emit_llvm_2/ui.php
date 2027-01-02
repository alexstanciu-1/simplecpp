<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Project opaque GTK window storage and canonical title bytes to the private adapter.
 * Stage 3 M15 retain opaque window token handling at the GTK boundary.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::ABI, Responsibility::LLVM_INSTRUCTIONS)]
#[MigrationPending('M15')]
trait Llvm2_Ui
{
	/** Lower the GTK companion role using its qualified handle, argument and result conventions. */
	private function ui_gtk(lowered_runtime_call $step, string $id): string
	{
		$role = substr($step->operation, strlen('ui.'));
		[$shape, $result] = match ($role) {
			'initialize', 'owner', 'event_order' => [[], 'i64'],
			'require_owner', 'poll' => [[], null],
			'title_valid' => [['string'], 'i64'],
			'window' => [['string', 'int', 'int'], 'i64'],
			'show', 'close', 'drop' => [['int'], null],
			'closed_at' => [['int'], 'i64'],
			default => throw new \LogicException('Unknown Runtime 2 GTK host operation'),
		};
		$output = $step->result;
		if (array_column($step->arguments, 'kind') !== $shape || $output?->type !== $result) {
			throw new \LogicException('Invalid Runtime 2 GTK host signature');
		}
		$text = '';
		$inputs = $types = [];
		foreach ($step->arguments as $argument) {
			$value = $argument->value;
			if ($argument->kind === 'string') {
				if (!$value instanceof scalar_place || $value->type !== 'string') throw new \LogicException('Expected GTK title bytes');
				$empty = $this->literal('');
				$text .= $this->view($value, $id)
					. "  $id.empty = icmp eq i64 $id.size, 0\n"
					. "  $id.title = select i1 $id.empty, ptr $empty, ptr $id.data\n";
				$types[] = 'ptr';
				$inputs[] = "ptr $id.title";
				if ($role === 'title_valid') {
					$text .= "  $id.used = sub i64 $id.size, 1\n"
						. "  $id.count = select i1 $id.empty, i64 0, i64 $id.used\n";
					$types[] = 'i64';
					$inputs[] = "i64 $id.count";
				}
			} elseif ($role === 'window') {
				$types[] = 'i64';
				$inputs[] = 'i64 ' . self::operand($value);
			} else {
				$text .= "  $id.widget = inttoptr i64 " . self::operand($value) . " to ptr\n";
				$types[] = 'ptr';
				$inputs[] = "ptr $id.widget";
			}
		}
		$name = "scpp_ui_host_$role";
		$type = $role === 'window' ? 'ptr' : ($result ?? 'void');
		$this->globals[$name] = "declare $type @$name(" . implode(', ', $types) . ")\n";
		$call = "call $type @$name(" . implode(', ', $inputs) . ")\n";
		if ($output === null) return $text . "  $call";
		$text .= "  $id.native = $call";
		if ($role === 'window') $text .= "  $id.word = ptrtoint ptr $id.native to i64\n";
		return $text . '  store i64 ' . ($role === 'window' ? "$id.word" : "$id.native")
			. ', ptr ' . self::operand($output) . "\n";
	}
}
