<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Count references to scalar results across the entire function, including uses in nested bodies. */
final class Cpp_Scalar_Uses
{
	/** PROPERTIES */
	/** @var array<string,int> */
	private array $counts = [];

	/** CONSTRUCTOR */
	public function __construct(scalar_function $fn)
	{
		$this->count($fn->return_value ?? 0);
		$this->body($fn->instructions);
	}

	/** METHODS */
	private function count(int|string|scalar_place $value): void
	{
		if (is_string($value)) $this->counts[$value] = ($this->counts[$value] ?? 0) + 1;
	}

	/** @param object[] $steps */
	private function body(array $steps): void
	{
		foreach ($steps as $step) {
			if ($step instanceof lowered_cleanup_edge) $step = $step->step;
			if ($step instanceof structured_region) $this->body($step->steps);
			elseif ($step instanceof structured_for) $this->body($step->body);
			elseif ($step instanceof structured_logical) {
				$this->body($step->left);
				$this->body($step->right);
			} elseif ($step instanceof structured_if) {
				$this->body([$step->test]);
				$this->body($step->body);
			} elseif ($step instanceof lowered_callback_view) {
				foreach ($step->closure->captures as $capture) $this->count($capture);
			} elseif ($step instanceof lowered_repeat_output) $this->count($step->count);
			elseif ($step instanceof lowered_hash_slot) $this->count($step->key);
			elseif ($step instanceof lowered_destination_append) {
				foreach ($step->fields as $field) $this->count($field);
			} elseif ($step instanceof lowered_buffer_range) {
				if ($step->minimum !== null) $this->count($step->minimum);
				$this->count($step->at);
				$this->count($step->start);
				$this->count($step->count);
			} elseif (($step instanceof runtime_word_operation) || ($step instanceof sparse_mutation)) {
				foreach ($step->args as $arg) $this->count($arg);
			}
			elseif ($step instanceof collection_leaf) $this->count($step->index);
			elseif ($step instanceof collection_word_result) $this->count($step->word);
			elseif ($step instanceof lowered_vector_binding || $step instanceof lowered_sequence_op) $this->count($step->index);
			elseif ($step instanceof lowered_exit || $step instanceof scalar_store) $this->count($step->value);
			elseif ($step instanceof lowered_branch) {
				$this->count($step->left);
				$this->count($step->right);
			} elseif ($step instanceof lowered_runtime_call) {
				foreach ($step->arguments as $arg) {
					if ($arg->kind !== 'static_bytes') $this->count($arg->value);
					foreach ($arg->captures as $capture) $this->count($capture);
				}
			} elseif ($step instanceof scalar_instruction) {
				foreach ($step->arguments as $v) $this->count($v);
			}
		}
	}

	/** A result with no observed scalar consumer still evaluates its initializer for effects. */
	public function result_attribute(string $name): string
	{
		return isset($this->counts[$name]) ? '' : '[[maybe_unused]] ';
	}

	/** Only fuse a pure producer into its immediate consumer. No intervening writes, calls or boundaries. */
	public function fold(string $result, ?object $next): bool
	{
		if (($this->counts[$result] ?? 0) !== 1) return false;
		if ($next instanceof structured_if) $next = $next->test;
		if ($next instanceof scalar_store || $next instanceof lowered_exit) return $next->value === $result;
		if ($next instanceof lowered_branch) return $next->left === $result || $next->right === $result;
		return $next instanceof scalar_instruction && !$next->op->may_throw() && in_array($result, $next->arguments, true)
			&& in_array($next->op, [scalar_opcode::add, scalar_opcode::subtract, scalar_opcode::multiply], true);
	}
}
