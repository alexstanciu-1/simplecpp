<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Select LLVM blocks for a structured count-up loop. Shared lowering already resolved its exits. */
final class Llvm_Structured
{
	/** @param object[] $steps @return \Generator<int,object> */
	public static function instructions(array $steps): \Generator
	{
		foreach ($steps as $step) {
			if ($step instanceof structured_region) {
				yield from self::instructions($step->steps);
				continue;
			}
			if ($step instanceof structured_logical) {
				yield from self::instructions($step->left);
				yield $step->rhs;
				yield from self::instructions($step->right);
				continue;
			}
			if ($step instanceof structured_if) {
				yield from self::instructions([$step->test]);
				yield $step->test->yes;
				yield from self::instructions($step->body);
				yield $step->test->no;
				continue;
			}
			if (!$step instanceof structured_for) {
				yield $step;
				continue;
			}
			yield from $step->header;
			yield from self::instructions($step->body);
			yield from $step->latch;
		}
	}
}
