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
			$id = $step->update->name;
			$depth = $step->update->depth;
			$test = new lowered_label($id . '.test', $depth);
			$body = new lowered_label($id . '.body', $depth);
			$end = new lowered_label($id . '.end', $depth);
			$initial = $step->initial;
			if ($initial instanceof scalar_place) {
				yield new scalar_load($id . '.init', $initial);
				$initial = $id . '.init';
			}
			yield new scalar_store($step->index, $initial);
			yield $test;
			yield new scalar_load($id . '.i', $step->index);
			$limit = $step->limit;
			if ($limit instanceof scalar_place) {
				yield new scalar_load($id . '.limit', $limit);
				$limit = $id . '.limit';
			}
			yield new lowered_branch('slt', $id . '.i', $limit, $body, $end);
			yield $body;
			yield from self::instructions($step->body);
			yield $step->update;
			yield new scalar_load($id . '.old', $step->index);
			yield new scalar_instruction(scalar_opcode::add, $id . '.next', [$id . '.old', 1], null);
			yield new scalar_store($step->index, $id . '.next');
			yield new lowered_jump($test);
			yield $end;
		}
	}
}
