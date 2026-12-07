<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/boxed.php';
require_once __DIR__ . '/errors.php';
require_once __DIR__ . '/folding.php';
require_once __DIR__ . '/conditions.php';

/** Render individual function definitions and their operands. */
trait Scalar_Cpp_Function
{
	use Cpp_Conditions, Cpp_Boxes, Cpp_Errors;

	private Cpp_Scalar_Uses $uses;
	private bool $in_task = false;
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
		$this->in_task = $fn->signature->async;
		$text = "$signature {\n";
		foreach ($fn->places as $place) {
			if (str_starts_with($place->type, 'bytes_')) {
				$text .= "    unsigned char $place->name" . '[' . substr($place->type, 6) . "];\n";
				continue;
			}
			if (!in_array($place->type, ['exception', 'pending', 'result_int64', 'mixed', 'dynamic', 'hash_nested', 'hash_owner', 'hash_record', 'hash_vector', 'hash_string', 'hash_int64', 'sequence', 'vector', 'string', 'shared', 'weak', 'unique'], true)) $text .= '    ' . ($place->type === 'i64' ? 'int64_t' : $place->type) . " $place->name;\n";
		}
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
			if ($step instanceof lowered_protection) {
				$this->uses_errors = true;
				$text .= $step->enter ? "    try {\n" : "    } catch (...) { {$step->pending->name} = std::current_exception(); goto {$step->handler->name}; }\n";
				continue;
			}
			if ($step instanceof lowered_vector_binding) {
				$source = $this->value($step->source);
				$text .= "    auto& {$step->slot->name} = $source.iteration_reference($step->index);\n";
				continue;
			}
			if ($step instanceof lowered_hash_binding) {
				$current = $step->table->name . '.current(' . $step->position->name . ')';
				if (in_array($step->table->type, ['hash_string', 'hash_int64'], true))
					$current = $step->table->name . '.iteration_reference(' . $step->position->name . ')';
				if ($step->table->type === 'hash_record') $current = "*reinterpret_cast<{$step->slot->type}*>($current.data)";
				$text .= "    auto& {$step->slot->name} = $current;\n";
				continue;
			}
			if ($step instanceof lowered_sequence_op) {
				$text .= $this->sequence_instruction($step);
				continue;
			}
			if ($step instanceof lowered_cursor_open) {
				$this->cursor_contract($step->contract);
				$acquire = $step->contract->vector_capture ? "new scpp_ir::generator_vector({$step->capture->name})" : "scpp_ir::take({$step->capture->name})";
				$text .= "    {$step->frame->name} = {0, 0, $acquire};\n";
				continue;
			}
			if ($step instanceof lowered_interface_lookup) {
				$sig = $step->contract;
				$type = ($sig->void ? 'void' : 'int64_t') . '(*)(' . self::method_parameters($sig, false) . 'void*)';
				$text .= "    auto {$step->result->name} = reinterpret_cast<$type>(*scpp_ir::lookup({$step->owner->name}, &slot_$sig->name));\n";
				continue;
			}
			if ($step instanceof lowered_object_access) {
				$args = "{$step->owner->name}, &type_{$step->target}";
				$text .= $step->test_result === null ? "    scpp_ir::check_type($args);\n" : "    {$step->test_result->name} = scpp_ir::is_type($args);\n";
				continue;
			}
			if ($step instanceof lowered_method_binding) {
				$signature = $step->target;
				$text .= "    {$step->slot->name} = " . self::method_thunk($signature) . ";\n";
				continue;
			}
			if ($step instanceof lowered_empty_field) {
				$text .= "    {$step->field->name} = nullptr;\n";
				continue;
			}
			if ($step instanceof lowered_owner_require) {
				if ($step->callable) $this->uses_callable_check = true;
				$this->uses_owners = true;
				$text .= $step->result === null ? "    (void)scpp_ir::require({$step->owner->name});\n" : "    auto& {$step->result->name} = *static_cast<{$step->result->type}*>(scpp_ir::" . ($step->callable ? 'require_callable' : 'require') . "({$step->owner->name}));\n";
				continue;
			}
			if ($step instanceof lowered_owner_write) {
				$this->uses_owners = true;
				$rhs = match ($step->op) {
					owner_opcode::empty => 'nullptr',
					owner_opcode::allocate => $step->initial_value === null ? "new scpp_ir::allocation({$step->drop->record}::drop)"
						: "new scpp_ir::allocation(&{$step->initial_value->name}, sizeof({$step->initial_value->type})" . (isset($this->owned_layouts[$step->initial_value->type]) ? ", destroy_{$step->initial_value->type})" : ')'),
					owner_opcode::take => "scpp_ir::take({$step->source->name})",
					owner_opcode::retain => "scpp_ir::retain_{$step->slot->type}({$step->source->name})",
					owner_opcode::observe => "scpp_ir::retain_weak({$step->source->name})",
					owner_opcode::lock => "scpp_ir::lock({$step->source->name})",
				};
				if ($step->allocated_type !== null) $rhs = "scpp_ir::identify($rhs, members_$step->allocated_type, " . (isset($this->implementations[$step->allocated_type]) ? "methods_$step->allocated_type" : 'nullptr') . ')';
				$text .= $step->initialize ? "    scpp_ir::control* {$step->slot->name} = $rhs;\n"
					: "    scpp_ir::replace({$step->slot->name}, $rhs, scpp_ir::drop_{$step->slot->type});\n";
				continue;
			}
			if ($step instanceof lowered_string_init) {
				$this->uses_repeat = true;
				$rhs = 'scpp::string{' . self::literal($step->bytes) . ', ' . strlen($step->bytes) . '}';
				if ($step->count !== null) $rhs = 'scpp::str::repeat(' . $rhs . ', ' . $this->value($step->count) . ')';
				$text .= "    scpp::string {$step->place->name} = $rhs;\n";
				continue;
			}
			if ($step instanceof lowered_string_format) {
				$this->uses_repeat = true;
				$text .= "    scpp::string {$step->place->name} = scpp::str::format_{$step->formatter}(" . $this->value($step->value) . ");\n";
				continue;
			}
			if ($step instanceof lowered_string_result) {
				$this->uses_repeat = true;
				$text .= "    scpp::string {$step->place->name};\n";
				continue;
			}
			if ($step instanceof lowered_string_transfer) {
				$dest = $step->destination->name;
				$src = $step->source->name;
				$text .= match ($step->op) {
					string_transfer::copy => "    scpp::string $dest = $src;\n",
					string_transfer::move => "    $dest = static_cast<scpp::string&&>($src);\n",
					string_transfer::replace => "    $dest = $src;\n",
					string_transfer::append => "    $dest.append($src);\n",
				};
				continue;
			}
			if ($step instanceof lowered_string_echo) {
				$this->uses_output = true;
				$text .= "    scpp::echo_string({$step->place->name});\n";
				continue;
			}
			if ($step instanceof lowered_cleanup_local) {
				if ($step->destructor instanceof lowered_cursor_contract) {
					$text .= "    struct guard_$step->name { cursor_frame& frame; ~guard_$step->name() { cursor_close_{$step->destructor->name}(frame); } } close_$step->name{{$step->name}};\n";
					continue;
				}
				if (in_array($step->destructor, [builtin_drop::exception, builtin_drop::result_int64, builtin_drop::pending, builtin_drop::mixed, builtin_drop::dynamic, builtin_drop::string, builtin_drop::vector, builtin_drop::sequence, builtin_drop::hash_nested, builtin_drop::hash_owner, builtin_drop::hash_record, builtin_drop::hash_vector, builtin_drop::hash_string, builtin_drop::hash_int64], true)) continue;
				if ($step->destructor instanceof builtin_drop) {
					$text .= "    scpp_ir::scope_drop guard_$step->name{{$step->name}, scpp_ir::drop_{$step->destructor->value}};\n";
					continue;
				}
				$guard = ($step->destructor->has_fields ? 'cleanup_' : '') . $step->destructor->record;
				$text .= $step->destructor->has_fields ? "    $guard guard_$step->name{&$step->name};\n" : "    $guard $step->name{};\n";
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
				$text .= "    auto& {$step->result->name} = {$step->base->name}." . self::field_name($step->field) . ";\n";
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
			if ($step->op->is_error_operation()) {
				$text .= $this->error_instruction($step, $args);
				continue;
			}
			if ($step->op->is_boxed()) {
				$text .= $this->box_instruction($step, $args);
				continue;
			}
			if ($step->op === scalar_opcode::carrier_checked) {
				$this->uses_carriers = true;
				$text .= "    const int64_t $step->result = $args[0] ? $args[1] : scpp::nullable_int64{}.value();\n";
				continue;
			}
			if ($step->op === scalar_opcode::collection_assign) {
				$text .= "    $args[0] = $args[1];\n";
				continue;
			}
			if ($step->op === scalar_opcode::sequence_size) {
				$text .= "    const int64_t $step->result = $args[0].size();\n";
				continue;
			}
			if ($step->op->is_hash()) {
				$text .= $this->hash_instruction($step, $args);
				continue;
			}
			if ($step->op === scalar_opcode::bytes_index) {
				$this->uses_fixed = true;
				$text .= "    auto* $step->result = $args[0] + scpp::fixed_array_index($args[1], $args[2]) * $args[3];\n";
				continue;
			}
			if (in_array($step->op, [scalar_opcode::vector_init, scalar_opcode::vector_copy, scalar_opcode::vector_pack, scalar_opcode::vector_append, scalar_opcode::vector_size, scalar_opcode::vector_at, scalar_opcode::vector_set, scalar_opcode::vector_next, scalar_opcode::pack, scalar_opcode::pack_copy, scalar_opcode::pack_at, scalar_opcode::pack_set, scalar_opcode::pack_size], true)) {
				$this->uses_pack = true;
				$text .= self::pack_instruction($step, $args);
				continue;
			}
			if (in_array($step->op, [scalar_opcode::echo_int, scalar_opcode::echo_php_bool], true)) $this->uses_output = true;
			if ($step->indirect?->type === 'method') $args[array_key_last($args)] = '&' . end($args);
			$rhs = match ($step->op) {
				scalar_opcode::exit_check => "scpp::entry_exit_checked($args[0])",
				scalar_opcode::byte_load => "*$args[0]",
				scalar_opcode::byte_store => "*$args[0] = static_cast<unsigned char>($args[1])",
				scalar_opcode::bytes_copy => "__builtin_memmove($args[0], $args[1], $args[2])",
				scalar_opcode::bytes_zero => "__builtin_memset($args[0], 0, $args[1])",
				scalar_opcode::string_at => "$args[0].byte_at($args[1])",
				scalar_opcode::string_set => "$args[0].set_byte($args[1], $args[2])",
				scalar_opcode::checked_byte => "scpp::checked_int64_to_uint8($args[0])",
				scalar_opcode::echo_int => "scpp::echo_int($args[0])",
				scalar_opcode::echo_php_bool => "scpp::echo_php_bool($args[0])",
				scalar_opcode::owner_present => "($args[0] != nullptr)",
				scalar_opcode::string_size => "$args[0].size()",
				scalar_opcode::string_compare => "scpp::str::compare_bytes($args[0], $args[1], false)",
				scalar_opcode::add => implode(' + ', $args),
				scalar_opcode::subtract => implode(' - ', $args),
				scalar_opcode::multiply => implode(' * ', $args),
				scalar_opcode::call => ($step->indirect?->name ?? 'fn_' . $step->callee->name) . '(' . implode(', ', $args) . ')',
				scalar_opcode::timer => "co_await scpp::async::delay_ms($args[0])",
				scalar_opcode::await_child => 'co_await fn_' . $step->callee->name . '(' . implode(', ', $args) . ')',
				scalar_opcode::wait_child => 'scpp_ir::wait_task(fn_' . $step->callee->name . '(' . implode(', ', $args) . '))',
				scalar_opcode::argument_count => 'scpp::cli::argument_count()',
			};
			if (in_array($step->op, [scalar_opcode::add, scalar_opcode::subtract, scalar_opcode::multiply], true)
				&& $this->uses->fold($step->result, $steps[$position + 1] ?? null)) {
				$this->expressions[$step->result] = "($rhs)";
				continue;
			}
			if ($step->op === scalar_opcode::wait_child) $this->uses_tasks = true;
			if ($step->op === scalar_opcode::checked_byte) $this->uses_byte_conversion = true;
			if ($step->op === scalar_opcode::argument_count) $this->uses_arguments = true;
			if ($step->callee?->indirect_result() || $step->callee?->owner_result()) {
				$text .= "    $step->result = $rhs;\n";
				continue;
			}
			$result = $step->callee?->output ?? 'i64';
			$type = self::result_type($result);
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

	/** Acquire an owned result before lexical cleanup runs on return. */
	private function exit_code(scalar_return $kind, int|string|scalar_place $value): string
	{
		if ($kind === scalar_return::unreachable) return "    __builtin_unreachable();\n";
		if ($kind === scalar_return::absent) return "    return;\n";
		$result = $this->value($value);
		if ($kind === scalar_return::owner && $value->type === 'unique') $result = "scpp_ir::take($result)";
		elseif ($kind === scalar_return::owner) $result = "scpp_ir::retain_{$value->type}($result)";
		if ($kind === scalar_return::checked) $result = "scpp::entry_exit_checked($result)";
		if ($this->in_task) return "    co_return $result;\n";
		return "    return $result;\n";
	}

	/** Spell the lowered result identically at its definition and each call. */
	private static function result_type(string $output): string
	{
		return match ($output) {
			'result_int64', 'exception' => 'scpp::' . $output,
			'i64' => 'int64_t',
			'string' => 'scpp::string',
			'shared', 'weak', 'unique' => 'scpp_ir::control*',
			default => $output,
		};
	}

	/** Erased receiver thunks preserve the argument modes of the original contract. */
	private static function method_parameters(scalar_signature $signature, bool $named): string
	{
		$text = '';
		foreach (array_slice($signature->inputs, 0, -1) as $i => $mode) {
			$text .= match ($mode) {
				'value' => 'int64_t',
				'place' => 'int64_t&',
				'view' => 'const int64_t&',
			};
			$text .= ($named ? " p$i" : '') . ', ';
		}
		return $text;
	}

	/** Adapt the opaque receiver to the implementation signature. */
	private static function method_thunk(scalar_signature $signature): string
	{
		$args = [];
		$last = count($signature->inputs) - 1;
		for ($i = 0; $i < $last; ++$i) {
			$args[] = "p$i";
		}
		$args[] = "*static_cast<{$signature->parameter_types[$last]}*>(self)";
		return "+[](" . self::method_parameters($signature, true) . "void* self) { return fn_$signature->name(" . implode(', ', $args) . "); }";
	}

	private static function signature(scalar_signature $signature): string
	{
		$name = $signature->name === '@entry' ? 'int entry'
			: ($signature->async ? 'scpp_ir::task_i64' : ($signature->void ? 'void' : (self::result_type($signature->output) . ($signature->return_origin !== null ? '&' : '')))) . ' fn_' . $signature->name;
		return $name . '(' . implode(', ', $signature->parameters('int64_t ', 'int64_t& ', 'const int64_t& ', 'scpp::vector_int64& ', self::record_parameter(...), self::callback_parameter(...))) . ')';
	}

	/** Render the named function pointer from the same argument modes used for invocation. */
	private static function callback_parameter(scalar_signature $contract, string $name): string
	{
		$output = $contract->void ? 'void' : ($contract->return_origin === null ? 'int64_t' : 'int64_t&');
		return "$output (*$name)(" . implode(', ', $contract->parameters('int64_t ', 'int64_t& ', 'const int64_t& ', '')) . ')';
	}

	/** Choose the native spelling for a concrete parameter and its passing mode. */
	private static function record_parameter(string $kind, string $type): string
	{
		if (in_array($type, ['shared', 'weak', 'unique'], true)) return $kind === 'view' ? 'scpp_ir::control* const& ' : 'scpp_ir::control*& ';
		if (in_array($type, ['exception', 'result_int64'], true)) return ($kind === 'view' ? 'const ' : '') . "scpp::$type& ";
		if ($type === 'vector') return ($kind === 'view' ? 'const ' : '') . 'scpp::vector_int64& ';
		if ($type === 'string') return ($kind === 'view' ? 'const ' : '') . 'scpp::string& ';
		return match ($kind) {
			'value' => "$type ",
			'view' => "const $type& ",
			'place' => "$type& ",
		};
	}

	private static function operand(int|string|scalar_place $value): string
	{
		if ($value instanceof scalar_place) return $value->type === 'function' ? '&fn_' . $value->name : $value->name;
		if (is_string($value)) return $value;
		return $value === PHP_INT_MIN ? 'INT64_MIN' : "INT64_C($value)";
	}
}
