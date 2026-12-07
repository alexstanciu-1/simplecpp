<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/folding.php';
require_once __DIR__ . '/conditions.php';

/** Render individual function definitions and their operands. */
trait Scalar_Cpp_Function
{
	use Cpp_Conditions;

	private Cpp_Scalar_Uses $uses;
	/** @var array<string,string> Single-use scalar expressions keyed by their local IR value. */
	private array $expressions = [];

	private function value(int|string|scalar_place $v): string
	{
		return is_string($v) ? ($this->expressions[$v] ?? $v) : self::operand($v);
	}

	/** Emit the prepared operations and terminator for one function. */
	private function definition(scalar_function $fn): string
	{
		$signature = self::signature($fn->signature);
		$text = "$signature {\n";
		foreach ($fn->places as $place) $text .= '    ' . ($place->type === 'i64' ? 'int64_t' : $place->type) . " $place->name;\n";
		$this->uses = new Cpp_Scalar_Uses($fn);
		$this->expressions = [];
		$steps = $fn->instructions;
		$steps[] = new lowered_exit($fn->return_kind, $fn->return_value ?? 0);
		return $text . $this->steps($steps) . "}\n";
	}

	/** @param object[] $steps Render structured loops and ordinary scalar operations in order. */
	private function steps(array $steps, bool $enclosing_braces = false): string
	{
		$text = '';
		foreach ($steps as $position => $step) {
			if ($enclosing_braces && ($position === 0 || $position === array_key_last($steps))) continue;
			// Native lexical lifetimes implement the lowered exit actions.
			if ($step instanceof lowered_cleanup_edge) $step = $step->step;
			if ($step instanceof lowered_cleanup_local) {
				$text .= "    {$step->destructor->record} $step->name{};\n";
				continue;
			}
			if ($step instanceof lowered_repeat_output) {
				$this->uses_repeat = $this->uses_output = true;
				$text .= '    scpp::echo_string(scpp::str::repeat(scpp::string{' . self::literal($step->bytes) . ', ' . strlen($step->bytes)
					. '}, ' . self::operand($step->count) . "));\n";
				continue;
			}
			if ($step instanceof lowered_output) {
				$this->uses_output = true;
				$text .= '    scpp::echo_bytes(' . self::literal($step->bytes) . ', ' . strlen($step->bytes) . ");\n";
				continue;
			}
			if ($step instanceof lowered_throw) {
				$this->throws = true;
				$text .= '    scpp::throw_exception(scpp::make_exception(scpp::string{' . self::literal($step->message) . ', ' . strlen($step->message)
					. "}, $step->line, " . self::literal($step->file) . "));\n";
				continue;
			}
			if ($step instanceof structured_region) {
				$text .= $this->steps($step->steps);
				continue;
			}
			if ($step instanceof structured_if) {
				$b = $step->test;
				$text .= '    if (' . ($b instanceof structured_logical ? $this->logical($b) : $this->comparison($b)) . ") {\n";
				$text .= preg_replace('/^(.+)/m', '    $1', $this->steps($step->body, true)) . "    }\n";
				continue;
			}
			if ($step instanceof structured_for) {
				$i = $step->index->name;
				$text .= "    for ($i = " . self::operand($step->initial) . "; $i < " . self::operand($step->limit) . "; ++$i) {\n";
				$indent = $step->needs_update_label ? '        ' : '    ';
				if ($step->needs_update_label) $text .= "        {\n";
				$text .= preg_replace('/^(.+)/m', $indent . '$1', $this->steps($step->body, true));
				if ($step->needs_update_label) $text .= "        }\n    {$step->update->name}: ;\n";
				$text .= "    }\n";
				continue;
			}
			if ($step instanceof structured_continue) {
				$text .= $step->nearest ? "    continue;\n" : "    goto {$step->update->name};\n";
				continue;
			}
			if ($step instanceof lowered_scope || $step instanceof lowered_region) {
				$text .= $step instanceof lowered_region ? "    {\n" : "    }\n";
				continue;
			}
			if ($step instanceof lowered_label) {
				$text .= "$step->name: ;\n";
				continue;
			}
			if ($step instanceof lowered_jump) {
				$text .= "    goto {$step->target->name};\n";
				continue;
			}
			if ($step instanceof lowered_branch) {
				$text .= '    if (' . $this->comparison($step)
					. ") goto {$step->yes->name}; else goto {$step->no->name};\n";
				continue;
			}
			if ($step instanceof lowered_exit) {
				$text .= $this->exit_code($step->kind, $step->value);
				continue;
			}
			if ($step instanceof lowered_projection) {
				$text .= "    auto& {$step->result->name} = {$step->base->name}.f_$step->field;\n";
				continue;
			}
			if ($step instanceof scalar_store) {
				$text .= "    {$step->place->name} = " . $this->value($step->value) . ";\n";
				continue;
			}
			if ($step instanceof scalar_load) {
				if ($step->place->type === 'i64' && $this->uses->fold($step->result, $steps[$position + 1] ?? null)) {
					$this->expressions[$step->result] = $step->place->name;
					continue;
				}
				$text .= '    const ' . ($step->place->type === 'i64' ? 'int64_t' : $step->place->type) . " $step->result = {$step->place->name};\n";
				continue;
			}
			$args = array_map($this->value(...), $step->arguments);
			if (in_array($step->op, [scalar_opcode::pack, scalar_opcode::pack_copy, scalar_opcode::pack_at, scalar_opcode::pack_set, scalar_opcode::pack_size], true)) {
				$this->uses_pack = true;
				$text .= self::pack_instruction($step, $args);
				continue;
			}
			$rhs = match ($step->op) {
				scalar_opcode::add => implode(' + ', $args),
				scalar_opcode::subtract => implode(' - ', $args),
				scalar_opcode::multiply => implode(' * ', $args),
				scalar_opcode::call => 'fn_' . $step->callee->name . '(' . implode(', ', $args) . ')',
				scalar_opcode::argument_count => 'scpp::cli::argument_count()',
			};
			if (in_array($step->op, [scalar_opcode::add, scalar_opcode::subtract, scalar_opcode::multiply], true)
				&& $this->uses->fold($step->result, $steps[$position + 1] ?? null)) {
				$this->expressions[$step->result] = "($rhs)";
				continue;
			}
			if ($step->op === scalar_opcode::argument_count) $this->uses_arguments = true;
			$result = $step->callee?->output ?? 'i64';
			$type = $result === 'i64' ? 'int64_t' : $result;
			$type = $step->callee?->return_origin !== null ? $type . '&' : 'const ' . $type;
			$text .= $step->result === '' ? "    $rhs;\n" : "    $type $step->result = $rhs;\n";
		}
		return $text;
	}

	/** @param array<string,string> $local Expressions scoped to this comparison. */
	private function comparison(lowered_branch $step, array $local = []): string
	{
		$op = ['eq' => '==', 'ne' => '!=', 'slt' => '<', 'sle' => '<=', 'sgt' => '>', 'sge' => '>='][$step->predicate];
		$left = is_string($step->left) && isset($local[$step->left]) ? $local[$step->left] : $this->value($step->left);
		$right = is_string($step->right) && isset($local[$step->right]) ? $local[$step->right] : $this->value($step->right);
		return "$left $op $right";
	}

	private function exit_code(scalar_return $kind, int|string|scalar_place $value): string
	{
		if ($kind === scalar_return::unreachable) return "    __builtin_unreachable();\n";
		if ($kind === scalar_return::absent) return "    return;\n";
		$result = $this->value($value);
		if ($kind === scalar_return::checked) $result = "scpp::entry_exit_checked($result)";
		return "    return $result;\n";
	}

	private static function signature(scalar_signature $signature): string
	{
		$name = $signature->name === '@entry' ? 'int entry'
			: ($signature->void ? 'void' : (($signature->output === 'i64' ? 'int64_t' : $signature->output) . ($signature->return_origin !== null ? '&' : ''))) . ' fn_' . $signature->name;
		return $name . '(' . implode(', ', $signature->parameters('int64_t ', 'int64_t& ', 'const int64_t& ', 'scpp::vector_int64& ', self::record_parameter(...))) . ')';
	}

	private static function record_parameter(string $kind, string $type): string
	{
		return match ($kind) {
			'value' => "$type ",
			'view' => "const $type& ",
			'place' => "$type& ",
		};
	}

	private static function operand(int|string|scalar_place $value): string
	{
		if ($value instanceof scalar_place) return $value->name;
		if (is_string($value)) return $value;
		return $value === PHP_INT_MIN ? 'INT64_MIN' : "INT64_C($value)";
	}
}
