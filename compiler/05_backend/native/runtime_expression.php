<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Render a prepared native expression in generated C++ units and LLVM ABI adapters. */
final class Native_Expression
{
	/** Select the prepared contiguous ID prefix. Only the legacy word vector needs a cursor. */
	public static function position_index(lowered_position_index $step, string $ids, string $strategy, string $budget): string
	{
		if ($step->ids->buffer !== null) {
			$data = "$ids.data";
			$count = "$ids.live";
		} elseif ($step->key === 'int64') {
			return "::scpp::index_positions($ids, $strategy, $budget)";
		} else {
			$data = "$ids.data()";
			$count = "$ids.size()";
		}
		$key = $step->key . '_t';
		return "::scpp::position_index<$key>(reinterpret_cast<const $key*>($data), $count, $strategy, $budget)";
	}

	/** @param list<string> $arguments */
	public static function render(lowered_runtime_call $binding, array $arguments, ?string $shared_adapter = null): string
	{
		if ($binding->policy_argument !== null) $arguments[] = $binding->policy_argument;
		if ($binding->adapter !== null) {
			$target = $shared_adapter ?? '(' . $binding->adapter->lambda . ')';
			$call = $target . '(' . implode(', ', $arguments) . ')';
		} else {
			$target = match ($binding->access) {
				native_access::method, native_access::field => '(' . array_shift($arguments) . ').' . $binding->operation,
				default => '::' . $binding->operation,
			};
			$call = $binding->access === native_access::field ? $target : $target . '(' . implode(', ', $arguments) . ')';
		}
		return $binding->float_result_bits ? "__builtin_bit_cast(int64_t, $call)" : $call;
	}
}
