<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Lowers prepared string operations to LLVM calls. Native temporaries have full-statement lifetimes. */
final class Llvm_String_Body
{
	private string $globals = '';
	private string $body = '';
	private bool $returning_string = false;
	/** @var string[] External declarations keyed by C symbol. */
	private array $declarations /** array<string,string> */ = [];
	/** @var string[] Stable addresses of locals by collected ordinal. */
	private array $locals /** array<uint32,string> */ = [];
	private int $next /** uint32 */ = 0;

	/** @param ast_statement[] $statements Emit each prepared statement in source order. */
	public function emit(array $statements /** list<ast_statement> */): string
	{
		$this->block($statements);
		return $this->globals . implode('', $this->declarations)
			. "declare i32 @scpp_llvm_run_entry(ptr)\ndeclare i32 @scpp_llvm_string_scope(ptr)\n"
			. "define internal i32 @string_body(ptr %frame) {\n$this->body}\n"
			. "define internal i32 @entry_body() {\n  %r = call i32 @scpp_llvm_string_scope(ptr @string_body)\n  ret i32 %r\n}\n"
			. "define i32 @main() {\n  %r = call i32 @scpp_llvm_run_entry(ptr @entry_body)\n  ret i32 %r\n}\n";
	}

	/** Emit a private body borrowing its own frame, and the public caller-owned result ABI. */
	public function string_function(ast_function_body $function, string $symbol): string
	{
		$this->body = '';
		$this->locals = [];
		$this->returning_string = true;
		if (!$this->block($function->statements)) throw new \RuntimeException('LLVM string function requires a final return');
		return "define internal ptr @{$symbol}_body(ptr %frame) {\n$this->body}\n"
			. "define ptr @$symbol(ptr %caller) {\n  %result = call ptr @scpp_llvm_call_string(ptr %caller, ptr @{$symbol}_body)\n  ret ptr %result\n}\n";
	}

	/** Share literal storage and declare only helpers and functions external to this unit.
	 * @param array<string,bool> $defined */
	public function provider_header(array $defined /** array<string,bool> */): string
	{
		if (!$this->returning_string) return '';
		return $this->globals . implode('', array_diff_key($this->declarations, $defined))
			. "declare ptr @scpp_llvm_call_string(ptr, ptr)\n";
	}

	/** Return true when this block has already emitted a terminator. @param ast_statement[] $statements */
	private function block(array $statements /** list<ast_statement> */): bool
	{
		foreach ($statements as $statement) {
			if ($statement instanceof ast_return_statement) {
				$expression = $statement->value;
				if ($this->returning_string) {
					$value = $this->converted($expression, type_string::instance(), $statement->conversion());
					$this->body .= "  ret ptr $value\n";
					return true;
				}
				if ($expression->type_def() !== type_int64::instance()) throw new \RuntimeException('Expected int64 LLVM entry result');
				$value = $this->value($expression);
				$exit = $this->call('scpp_llvm_exit_int', 'i32', ['ptr ' . $value]);
				$this->body .= "  ret i32 $exit\n";
				return true;
			}
			$mark = $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']);
			if ($statement instanceof ast_if_statement) $this->branch($statement);
			else $this->statement($statement);
			$keep = $statement instanceof ast_local_declaration ? '1' : '0';
			$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", "i32 $keep"]);
		}
		return false;
	}

	/** Each arm has a lexical scope. Release its locals at the enclosing statement mark on fallthrough. */
	private function branch(ast_if_statement $statement): void
	{
		$id = $this->next++;
		$end = "end.$id";
		foreach ($statement->arms as $index => $arm) {
			$next = "next.$id.$index";
			if ($arm->condition !== null) {
				$condition = $arm->condition;
				$operand = $this->value($condition);
				$type = Llvm_String_Abi::type_id($condition->type_def());
				$truth = $this->call("scpp_llvm_truth_$type", 'i32', ["ptr $operand"]);
				$test = '%v' . $this->next++;
				$this->body .= "  $test = icmp ne i32 $truth, 0\n  br i1 $test, label %then.$id.$index, label %$next\nthen.$id.$index:\n";
			}
			if (!$this->block($arm->body->statements)) $this->body .= "  br label %$end\n";
			if ($arm->condition !== null) $this->body .= "$next:\n";
		}
		if ($statement->arms[array_key_last($statement->arms)]->condition !== null) $this->body .= "  br label %$end\n";
		$this->body .= "$end:\n";
	}

	/** @param string[] $arguments Typed LLVM operands, e.g. ptr %v1. */
	private function call(string $symbol, string $result, array $arguments /** list<string> */): string
	{
		$types = array_map(static fn(string $arg): string => explode(' ', $arg, 2)[0], $arguments);
		$this->declarations[$symbol] = "declare $result @$symbol(" . implode(', ', $types) . ")\n";
		$value = $result === 'void' ? '' : '%v' . $this->next++;
		$prefix = $value === '' ? '' : "$value = ";
		$this->body .= "  {$prefix}call $result @$symbol(" . implode(', ', $arguments) . ")\n";
		return $value;
	}

	/** Emit length-delimited constant storage and either borrow its bytes or construct a runtime owner. */
	private function literal(string $bytes, bool $output = false): string
	{
		$name = 'bytes.' . $this->next;
		$len = strlen($bytes);
		$hex = preg_replace('/../', '\\\\$0', bin2hex($bytes));
		$this->globals .= "@$name = private unnamed_addr constant [$len x i8] c\"$hex\"\n";
		if ($output) {
			++$this->next;
			return $this->call('scpp_llvm_echo_bytes', 'void', ["ptr @$name", "i64 $len"]);
		}
		return $this->call('scpp_llvm_literal_string', 'ptr', ['ptr %frame', "ptr @$name", "i64 $len"]);
	}

	private function copy(type_definition $type, string $operand): string
	{
		return $this->call('scpp_llvm_copy_' . Llvm_String_Abi::type_id($type), 'ptr', ['ptr %frame', "ptr $operand"]);
	}

	/** Apply the conversion selected by preparation before storing or passing a value. */
	private function converted(ast_expression $expression, type_definition $destination, int $code /** uint16 */): string
	{
		$value = $this->value($expression);
		if ($code === value_conversion::identity) return $value;
		if ($code === value_conversion::decimal_literal) {
			$integer = (int)constant_dispatch::string_label_bytes($expression);
			return $this->call('scpp_llvm_literal_int', 'ptr', ['ptr %frame', "i64 $integer"]);
		}
		$name = Llvm_String_Abi::conversion($expression->type_def(), $destination, $code);
		return $this->call($name, 'ptr', ['ptr %frame', "ptr $value"]);
	}

	/** Emit local and output effects while the native scope owns the current statement's values. */
	private function statement(ast_statement $statement): void
	{
		if ($statement instanceof ast_local_declaration) {
			$value = $this->converted($statement->initializer, $statement->type_def(), $statement->initialization());
			$this->locals[$statement->id] = $this->copy($statement->type_def(), $value);
		}
		elseif ($statement instanceof ast_assignment_statement && $statement->local_def() instanceof ast_local_declaration) {
			$local = $statement->local_def();
			$value = $this->converted($statement->value, $local->type_def(), $statement->conversion());
			$name = match ($statement->operator) {
				null => 'scpp_llvm_store_' . Llvm_String_Abi::type_id($local->type_def()),
				binary_operator::concatenate, binary_operator::add => $local->type_def() === type_string::instance()
					? 'scpp_llvm_append_string' : throw new \RuntimeException('Expected string compound assignment'),
				default => throw new \RuntimeException('Unsupported LLVM string compound assignment'),
			};
			$this->call($name, 'void', ['ptr ' . $this->locals[$local->id], "ptr $value"]);
		}
		elseif ($statement instanceof ast_index_assignment && $statement->receiver->type_def() === type_string::instance()) {
			$receiver = $this->value($statement->receiver);
			$key = $this->copy(type_int64::instance(), $this->value($statement->index));
			$byte = $this->converted($statement->value, type_uint8::instance(), $statement->conversion());
			$this->call('scpp_llvm_set_string_byte', 'void', ["ptr $receiver", "ptr $key", "ptr $byte"]);
		}
		elseif ($statement instanceof ast_echo_statement) {
			foreach ($statement->values as $i => $expression) {
				if ($expression instanceof ast_string_expression) {
					$this->literal($expression->bytes(), true);
					continue;
				}
				$value = $this->value($expression);
				$type = $expression->type_def();
				if (isset($statement->formatters[$i])) {
					$formatter = $statement->formatters[$i];
					if (!$formatter instanceof runtime_function) throw new \RuntimeException('LLVM user-defined formatter needs a function body');
					$value = $this->runtime_call($formatter, [$value]);
					$type = $formatter->return_type_def();
				}
				$this->call('scpp_llvm_print_' . Llvm_String_Abi::type_id($type), 'void', ["ptr $value"]);
			}
		}
		elseif ($statement instanceof ast_call_statement || $statement instanceof ast_discard_statement) {
			$this->value($statement->value);
		}
		else throw new \RuntimeException('Unsupported LLVM string statement: ' . $statement::class);
	}

	/** @param string[] $operands Native addresses in signature order, including a member receiver. */
	private function runtime_call(runtime_function $binding, array $operands /** list<string> */): string
	{
		$name = Llvm_String_Abi::symbol($binding, count($operands));
		if (!Llvm_String_Abi::admits($name)) throw new \RuntimeException('Unsupported LLVM runtime call: ' . $binding->name());
		$args = ['ptr %frame'];
		foreach ($operands as $operand) $args[] = 'ptr ' . $operand;
		return $this->call($name, $binding->return_type_def() instanceof type_void ? 'void' : 'ptr', $args);
	}

	/** A later argument can modify an earlier value. Mutable-reference arguments keep their prepared slot address. */
	private function invocation(ast_call_expression $call, runtime_function $binding): string
	{
		$operands = [];
		foreach ($call->runtime_operands() as $i => $expression) {
			$slot = $call instanceof ast_named_call ? $call->named->slots[$i] : $i;
			$type = $binding->parameters[$slot];
			$value = $this->converted($expression, $type, $call->conversion($i));
			$operands[$slot] = ($binding->is_reference($slot) || ($slot === 0 && $binding->receiver_method)) ? $value : $this->copy($type, $value);
		}
		ksort($operands);
		return $this->runtime_call($binding, $operands);
	}

	/** Evaluate a prepared operand once and return the address of its native value. */
	private function value(ast_expression $value): string
	{
		if ($value instanceof ast_string_expression) return $this->literal($value->bytes());
		if ($value instanceof ast_name_expression && ($local = $value->local_binding()) instanceof ast_local_declaration) {
			$address = $this->locals[$local->id];
			$storage = $local->type_def();
			if ($value->type_def() === $storage) return $address;
			if ($storage instanceof carrier_type_definition && $storage->payload_type === $value->type_def()) {
				$name = Llvm_String_Abi::conversion($storage, $storage->payload_type, value_conversion::EXTRACT | value_conversion::identity);
				return $this->call($name, 'ptr', ['ptr %frame', "ptr $address"]);
			}
			throw new \RuntimeException('Unsupported LLVM local narrowing: ' . $storage->name);
		}
		if ($value instanceof ast_call_expression && ($binding = $value->runtime_binding()) !== null) {
			return $this->invocation($value, $binding);
		}
		if ($value instanceof ast_call_expression && ($function = $value->free_function_binding()) !== null) {
			$symbol = Llvm_Unit::symbol($function);
			if ($function->return_type_def() === type_string::instance()) return $this->call($symbol, 'ptr', ['ptr %frame']);
			$arguments = [];
			foreach ($value->arguments as $position => $argument) {
				$slot = $value instanceof ast_named_call ? $value->named->slots[$position] : $position;
				if ($argument instanceof ast_integer_expression && $value->conversion($position) === value_conversion::identity) {
					$arguments[$slot] = 'i64 ' . $argument->integer();
				} else {
					$address = $this->converted($argument, type_int64::instance(), $value->conversion($position));
					$operand = '%v' . $this->next++;
					$this->body .= "  $operand = load i64, ptr $address, align 1\n";
					$arguments[$slot] = "i64 $operand";
				}
			}
			ksort($arguments);
			$integer = $this->call($symbol, 'i64', $arguments);
			return $this->call('scpp_llvm_literal_int', 'ptr', ['ptr %frame', "i64 $integer"]);
		}
		if ($value instanceof ast_collection_expression || $value instanceof ast_keyed_collection_expression) {
			$type = $value->type_def();
			if (!$type instanceof vector_type_definition && !$type instanceof hash_type_definition
				&& !$type instanceof boxed_type_definition) throw new \RuntimeException('Unsupported LLVM collection');
			$id = Llvm_String_Abi::type_id($type);
			$list = $this->call("scpp_llvm_empty_$id", 'ptr', ['ptr %frame']);
			foreach ($value->elements ?? [] as $i => $element) {
				$item = $this->converted($element, $type->write_type(), $value->element_conversion($i));
				$this->call("scpp_llvm_push_$id", 'void', ["ptr $list", "ptr $item"]);
			}
			foreach ($value->entries ?? [] as $entry) {
				$key_type = $entry->key->type_def();
				$key = $this->copy($key_type, $this->value($entry->key));
				$setter = "scpp_llvm_set_$id";
				if ($type instanceof boxed_type_definition) $setter .= '_' . Llvm_String_Abi::type_id($key_type);
				$item = $this->converted($entry->value, $type->write_type(), $entry->conversion);
				$this->call($setter, 'void', ["ptr $list", "ptr $key", "ptr $item"]);
			}
			return $list;
		}
		if ($value instanceof ast_isset_expression && $value->indexed_entry === null || $value instanceof ast_not_expression) {
			$id = Llvm_String_Abi::type_id($value->operand->type_def());
			$op = $value instanceof ast_not_expression ? 'not' : 'present';
			return $this->call("scpp_llvm_{$op}_$id", 'ptr', ['ptr %frame', 'ptr ' . $this->value($value->operand)]);
		}
		if ($value instanceof ast_cast_expression && $value->text_formatter instanceof runtime_function) {
			return $this->runtime_call($value->text_formatter, [$this->value($value->operand)]);
		}
		if ($value instanceof ast_cast_expression) return $this->converted($value->operand, $value->type_def(), $value->conversion());
		if ($value instanceof ast_index_expression && $value->receiver->type_def() === type_string::instance()) {
			$receiver = $this->value($value->receiver);
			$key = $this->value($value->index);
			return $this->call('scpp_llvm_string_byte', 'ptr', ['ptr %frame', "ptr $receiver", "ptr $key"]);
		}
		if ($value instanceof ast_interpolated_string) {
			$text = $this->literal('');
			foreach ($value->parts as $part) {
				$next = $part instanceof ast_interpolation_text ? $this->literal($part->bytes())
					: ($part->text_formatter instanceof runtime_function ? $this->runtime_call($part->text_formatter, [$this->value($part)])
						: $this->converted($part, type_string::instance(), $part->conversion()));
				$this->call('scpp_llvm_append_string', 'void', ["ptr $text", "ptr $next"]);
			}
			return $text;
		}
		if ($value instanceof ast_binary_expression && $value->peer_equality !== null) {
			$left = $this->copy($value->left->type_def(), $this->value($value->left));
			$right = $this->value($value->right);
			$name = Llvm_String_Abi::peer($value->left->type_def(), $value->right->type_def(), $value->operator);
			return $this->call($name, 'ptr', ['ptr %frame', "ptr $left", "ptr $right"]);
		}
		if ($value instanceof ast_binary_expression && in_array($value->operator, [binary_operator::identical, binary_operator::not_identical], true)
			&& ($value->left->type_def() === type_string::instance() || $value->right->type_def() === type_string::instance())
			&& $value->left->type_def() !== $value->right->type_def() && !$value->execution_type() instanceof boxed_type_definition) {
			$this->value($value->left);
			$this->value($value->right);
			return $this->call('scpp_llvm_literal_bool', 'ptr', ['ptr %frame', 'i32 ' . (int)($value->operator === binary_operator::not_identical)]);
		}
		if ($value instanceof ast_binary_expression && $value->execution_type() === type_string::instance()
			&& $value->peer_equality === null && !$value->operator->lazy()) {
			$left = $this->copy(type_string::instance(), $this->converted($value->left, type_string::instance(), $value->left_conversion));
			$right = $this->converted($value->right, type_string::instance(), $value->right_conversion);
			return $this->call('scpp_llvm_str_' . $value->operator->name, 'ptr', ['ptr %frame', "ptr $left", "ptr $right"]);
		}
		if ($value instanceof ast_integer_expression || $value instanceof ast_float_expression || $value instanceof ast_keyword_expression
			|| ($value instanceof ast_name_expression && $value->declaration() instanceof runtime_integer_constant)) {
			$constant = $value->constant();
			if (is_int($constant)) return $this->call('scpp_llvm_literal_int', 'ptr', ['ptr %frame', "i64 $constant"]);
			if (is_float($constant)) return $this->call('scpp_llvm_literal_float', 'ptr', ['ptr %frame', 'double 0x' . bin2hex(pack('E', $constant))]);
			if (is_bool($constant)) return $this->call('scpp_llvm_literal_bool', 'ptr', ['ptr %frame', 'i32 ' . (int)$constant]);
			return $this->call('scpp_llvm_literal_null', 'ptr', ['ptr %frame']);
		}
		throw new \RuntimeException('Unsupported LLVM string operand: ' . $value::class);
	}
}
