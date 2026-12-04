<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Lowers prepared string operations to LLVM calls. Native temporaries have full-statement lifetimes. */
final class Llvm_String_Body
{
	public function __construct(private readonly Llvm_Embedded_Enums $enums = new Llvm_Embedded_Enums()) {}

	private string $globals = '';
	private string $body = '';
	private bool $returning_integer = false;
	private ?type_definition $returning_owner = null;
	private bool $returning_string = false;
	/** @var string[] External declarations keyed by C symbol. */
	private array $declarations /** array<string,string> */ = [];
	/** @var string[] Stable addresses of locals by declaration identity. */
	private array $locals /** array<uint32,string> */ = [];
	/** @var array<int,array{string,string,string}> Iteration mark, condition label and exit label by active loop. */
	private array $loops = [];
	private int $next /** uint32 */ = 0;

	/** @param ast_statement[] $statements Emit each prepared statement in source order. */
	public function emit(array $statements /** list<ast_statement> */, array $defined = []): string
	{
		$this->locals = [];
		$this->body = '';
		$this->returning_owner = null;
		$this->returning_integer = $this->returning_string = false;
		$this->block($statements);
		$cli = runtime_functions::resolve('php:func:cli_argc') !== null;
		$boundary = $cli ? 'scpp_llvm_run_entry_args(ptr, i32, ptr)' : 'scpp_llvm_run_entry(ptr)';
		$invoke = $cli ? 'scpp_llvm_run_entry_args(ptr @entry_body, i32 %argc, ptr %argv)' : 'scpp_llvm_run_entry(ptr @entry_body)';
		return $this->provider_header($defined)
			. "declare i32 @$boundary\ndeclare i32 @scpp_llvm_string_scope(ptr)\n"
			. "define internal i32 @string_body(ptr %frame) {\n$this->body}\n"
			. "define internal i32 @entry_body() {\n  %r = call i32 @scpp_llvm_string_scope(ptr @string_body)\n  ret i32 %r\n}\n"
			. "define i32 @main(i32 %argc, ptr %argv) {\n  %r = call i32 @$invoke\n  ret i32 %r\n}\n";
	}

	/** Run the prepared body in a native scope that releases owned locals on return or exception. */
	public function framed_function(ast_function_declaration $function, string $symbol, array $inputs): string
	{
		$this->locals = [];
		$this->body = '';
		$this->returning_string = false;
		$result_type = $function->return_type_def();
		$this->returning_owner = ($result_type instanceof integer_owner_type || Llvm_Records::collection($result_type) !== null || Llvm_Records::payload($result_type) !== null || $result_type === type_string::instance()) ? $result_type : null;
		$this->returning_integer = $result_type === type_int64::instance();
		$count = count($inputs);
		$fields = implode(', ', array_map(static fn(string $input): string => explode(' ', $input)[0], $inputs));
		$layout = "{ $fields }";
		$wrapper = $count ? "  %args = alloca $layout\n" : '';
		foreach ($function->parameters as $i => $parameter) {
			$slot = "  %slot$i = getelementptr $layout, ptr %args, i32 0, i32 $i\n";
			$wrapper .= $slot . "  store {$inputs[$i]}, ptr %slot$i\n";
			$this->body .= $slot;
			$slot_name = "%slot$i";
			if ($parameter->type_def() !== type_int64::instance()) {
				$slot_name = "%collection$i";
				$this->body .= "  $slot_name = load ptr, ptr %slot$i\n";
				if ($parameter->mode === passing_mode::value) {
					$slot_name = $this->call('scpp_llvm_take_' . Llvm_Records::storage($parameter->type_def()), 'ptr', ['ptr %frame', "ptr $slot_name"]);
				}
			}
			$this->locals[spl_object_id($parameter)] = $slot_name;
		}
		if ($function->has_receiver()) {
			$index = count($function->parameters);
			$slot = "  %self_slot = getelementptr $layout, ptr %args, i32 0, i32 $index\n";
			$wrapper .= $slot . "  store ptr %receiver, ptr %self_slot\n";
			$this->body .= $slot . "  %self = load ptr, ptr %self_slot\n";
		}
		if (!$this->block($function->body()->statements)) $this->body .= $result_type instanceof type_void ? "  ret void\n" : "  unreachable\n";
		$native = $result_type instanceof type_void ? 'void' : ($this->returning_integer ? 'i64' : 'ptr');
		$body = "define internal $native @{$symbol}_body(ptr %frame, ptr %args) {\n$this->body}\n";
		$this->body = $wrapper;
		$arg = $count ? '%args' : 'null';
		$parameters = $inputs;
		$args = ["ptr @{$symbol}_body", "ptr $arg"];
		$bridge = $result_type instanceof type_void ? 'scpp_llvm_call_void' : 'scpp_llvm_call_int';
		if ($this->returning_owner !== null) {
			array_unshift($parameters, 'ptr %caller');
			array_unshift($args, 'ptr %caller');
			$bridge = 'scpp_llvm_call_result_' . Llvm_Records::storage($this->returning_owner);
		}
		$result = $this->call($bridge, $native, $args);
		return $body . "define $native @$symbol(" . implode(', ', $parameters) . ") {\n$this->body  ret $native $result\n}\n";
	}

	/** Emit a private body borrowing its own frame, and the public caller-owned result ABI. */
	public function string_function(ast_function_declaration $function, string $symbol): string
	{
		$this->body = '';
		$this->locals = [];
		$this->returning_integer = false;
		$this->returning_owner = null;
		$this->returning_string = $function->return_type_def() === type_string::instance();
		$parameter = $function->parameters[0] ?? null;
		$input = $parameter === null ? '' : ', ptr %argument';
		if ($parameter !== null) $this->locals[spl_object_id($parameter)] = '%argument';
		if (!$this->block($function->body()->statements)) {
			if ($this->returning_string) throw new \RuntimeException('LLVM string function requires a final return');
			$this->body .= "  ret void\n";
		}
		$result_type = $this->returning_string ? 'ptr' : 'void';
		$definition = "define internal $result_type @{$symbol}_body(ptr %frame$input) {\n$this->body}\n";
		$this->body = '';
		if (!$this->returning_string) {
			$this->call('scpp_llvm_call_string_ref', 'void', ["ptr @{$symbol}_body", 'ptr %argument']);
			return $definition . "define void @$symbol(ptr %argument) {\n$this->body  ret void\n}\n";
		}
		$args = ['ptr %caller', "ptr @{$symbol}_body"];
		$bridge = 'scpp_llvm_call_string';
		if ($parameter !== null) {
			$args[] = 'ptr %argument';
			$bridge .= $parameter->mode === passing_mode::reference ? '_with_reference' : '_with_value';
		}
		$result = $this->call($bridge, 'ptr', $args);
		return $definition . "define ptr @$symbol(ptr %caller$input) {\n$this->body  ret ptr $result\n}\n";
	}

	/** Share literal storage and declare only helpers and functions external to this unit.
	 * @param array<string,bool> $defined */
	public function provider_header(array $defined /** array<string,bool> */): string
	{
		return $this->globals . implode('', array_diff_key($this->declarations, $defined));
	}

	/** Return true when this block has already emitted a terminator. @param ast_statement[] $statements */
	private function block(array $statements /** list<ast_statement> */): bool
	{
		foreach ($statements as $statement) {
			if ($statement instanceof ast_return_statement) {
				$expression = $statement->value;
				if ($expression === null) {
					$this->body .= "  ret void\n";
					return true;
				}
				if ($this->returning_string || $this->returning_owner !== null) {
					$value = $this->converted($expression, $this->returning_owner ?? type_string::instance(), $statement->conversion());
					$this->body .= "  ret ptr $value\n";
					return true;
				}
				if ($expression->type_def() !== type_int64::instance()) throw new \RuntimeException('Expected int64 LLVM entry result');
				if ($this->returning_integer) {
					$operand = $this->integer_operand($expression);
					$this->body .= "  ret i64 $operand\n";
					return true;
				}
				$value = $this->value($expression);
				$exit = $this->call('scpp_llvm_exit_int', 'i32', ['ptr ' . $value]);
				$this->body .= "  ret i32 $exit\n";
				return true;
			}
			if ($statement instanceof ast_loop_transfer && isset($this->loops[spl_object_id($statement->target)])) {
				[$iteration, $condition, $end] = $this->loops[spl_object_id($statement->target)];
				$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $iteration", 'i32 0']);
				$target = $statement instanceof ast_continue_statement ? $condition : $end;
				$this->body .= "  br label %$target\n";
				return true;
			}
			$mark = $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']);
			if ($statement instanceof ast_if_statement) $this->branch($statement);
			elseif ($statement instanceof ast_foreach_statement) $this->collection_loop($statement);
			elseif ($statement instanceof ast_switch_statement) $this->integer_switch($statement, $mark);
			elseif ($statement instanceof ast_while_statement) $this->while_loop($statement, $mark);
			else $this->statement($statement);
			$keep = $statement instanceof ast_local_declaration ? '1' : '0';
			$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", "i32 $keep"]);
		}
		return false;
	}

	/** Read one prepared int64 operand at the evaluation point, using immediate IR for literals. */
	private function integer_operand(ast_expression $expression): string
	{
		if ($expression instanceof ast_integer_expression) return (string)$expression->integer();
		$address = $this->value($expression);
		$name = '%integer' . $this->next++;
		$this->body .= "  $name = load i64, ptr $address, align 1\n";
		return $name;
	}

	/** Consume a native int64 comparison directly when the branch requires its boolean result. */
	private function truth(ast_expression $expression): string
	{
		if ($expression instanceof ast_binary_expression && $expression->execution_type() === type_int64::instance()
			&& $expression->left->type_def() === type_int64::instance() && $expression->right->type_def() === type_int64::instance()) {
			$predicate = match ($expression->operator) {
				binary_operator::identical, binary_operator::equal => 'eq',
				binary_operator::not_identical, binary_operator::not_equal => 'ne',
				binary_operator::less => 'slt', binary_operator::less_equal => 'sle',
				binary_operator::greater => 'sgt', binary_operator::greater_equal => 'sge',
				default => null,
			};
			if ($predicate !== null) {
				$left = $this->integer_operand($expression->left);
				$right = $this->integer_operand($expression->right);
				$test = '%test' . $this->next++;
				$this->body .= "  $test = icmp $predicate i64 $left, $right\n";
				return $test;
			}
		}
		$id = Llvm_Records::storage($expression->type_def());
		$value = $this->value($expression);
		$truth = $this->call("scpp_llvm_truth_$id", 'i32', ["ptr $value"]);
		$test = '%test' . $this->next++;
		$this->body .= "  $test = icmp ne i32 $truth, 0\n";
		return $test;
	}

	/** Hold the wrapper and initial extent across advances. Each fetched value belongs to one iteration. */
	private function collection_loop(ast_foreach_statement $loop): void
	{
		$type = $loop->source_value->type_def();
		if ((!$type instanceof vector_type_definition && !$type instanceof hash_type_definition) || $loop->value instanceof ast_writable_element || $loop->keys_only || $loop->conversion !== value_conversion::identity) {
			throw new \RuntimeException('LLVM foreach requires by-value collection traversal with an exact element type');
		}
		$id = $this->next++;
		$source = $this->value($loop->source_value);
		$storage = Llvm_Records::storage($type);
		$cursor = $this->call('scpp_llvm_literal_int', 'ptr', ['ptr %frame', 'i64 0']);
		if ($type instanceof hash_type_definition) {
			$limit = $this->call("scpp_llvm_limit_$storage", 'i64', ["ptr $source"]);
			$this->body .= "  br label %advance.$id\nadvance.$id:\n";
			$mark = $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']);
			$key = $this->call("scpp_llvm_next_key_$storage", 'ptr', ['ptr %frame', "ptr $source", "ptr $cursor", "i64 $limit"]);
			$this->body .= "  %live$id = icmp ne ptr $key, null\n  br i1 %live$id, label %item.$id, label %done.$id\nitem.$id:\n";
			$item = $this->call("scpp_llvm_current_$storage", 'ptr', ['ptr %frame', "ptr $source", "ptr $cursor"]);
			if ($loop->key !== null) $this->locals[spl_object_id($loop->key)] = $key;
		} else {
			$count = "scpp_llvm_cardinality_count_$storage";
			$initial = $this->call($count, 'ptr', ['ptr %frame', "ptr $source"]);
			$this->body .= "  %limit$id = load i64, ptr $initial\n  br label %advance.$id\nadvance.$id:\n";
			$mark = $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']);
			$current = $this->call($count, 'ptr', ['ptr %frame', "ptr $source"]);
			$this->body .= "  %extent$id = load i64, ptr $current\n  %index$id = load i64, ptr $cursor\n"
				. "  %within$id = icmp ult i64 %index$id, %extent$id\n  %before$id = icmp ult i64 %index$id, %limit$id\n"
				. "  %live$id = and i1 %within$id, %before$id\n  br i1 %live$id, label %item.$id, label %done.$id\nitem.$id:\n";
			$item = $this->call("scpp_llvm_get_$storage", 'ptr', ['ptr %frame', "ptr $source", "ptr $cursor"]);
			if ($loop->key !== null) $this->locals[spl_object_id($loop->key)] = $this->copy(type_int64::instance(), $cursor);
		}
		$dest = spl_object_id($loop->destination);
		if ($loop->destination === $loop->value) $this->locals[$dest] = $item;
		else $this->call('scpp_llvm_store_' . Llvm_Records::storage($loop->destination->type_def()), 'void', ['ptr ' . $this->locals[$dest], "ptr $item"]);
		$this->loops[spl_object_id($loop)] = [$mark, "step.$id", "done.$id"];
		if (!$this->block($loop->body->statements)) {
			$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", 'i32 0']);
			$this->body .= "  br label %step.$id\n";
		}
		unset($this->loops[spl_object_id($loop)]);
		$this->body .= "step.$id:\n";
		if ($type instanceof vector_type_definition) $this->body .= "  %next$id = add i64 %index$id, 1\n  store i64 %next$id, ptr $cursor\n";
		$this->body .= "  br label %advance.$id\ndone.$id:\n";
	}

	private function integer_switch(ast_switch_statement $statement, string $mark): void
	{
		$type = $statement->subject->type_def();
		$enum = Llvm_Records::integer_enum($type);
		if (!$enum && $type !== type_int64::instance()) throw new \RuntimeException('LLVM switch requires an int or integer-backed enum');
		$id = $this->next++;
		$subject = $this->value($statement->subject);
		$end = "switch.end.$id";
		$default = $end;
		$cases = [];
		foreach ($statement->arms as $index => $arm) {
			$label = "case.$id.$index";
			if ($arm->condition === null) $default = $label;
			else {
				$value = $enum ? $this->enums->value($arm->condition) : $arm->condition->constant();
				if (!is_int($value)) throw new \RuntimeException('Expected LLVM integer case');
				$cases[] = "i64 $value, label %$label";
			}
		}
		$this->body .= "  %subject$id = load i64, ptr $subject, align 1\n  switch i64 %subject$id, label %$default [ " . implode(' ', $cases) . " ]\n";
		$this->loops[spl_object_id($statement)] = [$mark, $end, $end];
		foreach ($statement->arms as $index => $arm) {
			$this->body .= "case.$id.$index:\n";
			if (!$this->block($arm->body->statements)) {
				$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", 'i32 0']);
				$next = isset($statement->arms[$index + 1]) ? "case.$id." . ($index + 1) : $end;
				$this->body .= "  br label %$next\n";
			}
		}
		unset($this->loops[spl_object_id($statement)]);
		$this->body .= "$end:\n";
	}

	private function while_loop(ast_while_statement $loop, string $mark): void
	{
		$id = $this->next++;
		$condition = "test.$id";
		$end = "done.$id";
		$this->body .= "  br label %$condition\n$condition:\n";
		$test = $this->truth($loop->condition);
		$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", 'i32 0']);
		$this->body .= "  br i1 $test, label %loop.$id, label %$end\nloop.$id:\n";
		$this->loops[spl_object_id($loop)] = [$mark, $condition, $end];
		if (!$this->block($loop->body->statements)) {
			$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", 'i32 0']);
			$this->body .= "  br label %$condition\n";
		}
		unset($this->loops[spl_object_id($loop)]);
		$this->body .= "$end:\n";
	}

	/** Each arm has a lexical scope. Release its locals at the enclosing statement mark on fallthrough. */
	private function branch(ast_if_statement $statement): void
	{
		$id = $this->next++;
		$end = "end.$id";
		foreach ($statement->arms as $index => $arm) {
			$next = "next.$id.$index";
			if ($arm->condition !== null) {
				$test = $this->truth($arm->condition);
				$this->body .= "  br i1 $test, label %then.$id.$index, label %$next\nthen.$id.$index:\n";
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
		$operation = $type instanceof integer_owner_type && $type->family === 'unique' ? 'take' : 'copy';
		return $this->call("scpp_llvm_{$operation}_" . Llvm_Records::storage($type), 'ptr', ['ptr %frame', "ptr $operand"]);
	}

	/** Apply the conversion selected by preparation before storing or passing a value. */
	private function converted(ast_expression $expression, type_definition $destination, int $code /** uint16 */): string
	{
		$value = $this->value($expression);
		if ($code === value_conversion::identity) return $value;
		if ($destination instanceof shared_record_type_definition) {
			if ($code === value_conversion::empty_owner) return $this->call('scpp_llvm_empty_class_record', 'ptr', ['ptr %frame']);
			if ($code === value_conversion::owner_view) return $value;
			if ($code === value_conversion::require_owner || $code === value_conversion::require_owner_view) return $this->call('scpp_llvm_require_class_record', 'ptr', ["ptr $value"]);
		}
		if ($code === value_conversion::decimal_literal) {
			$integer = (int)constant_dispatch::string_label_bytes($expression);
			return $this->call('scpp_llvm_literal_int', 'ptr', ['ptr %frame', "i64 $integer"]);
		}
		$name = Llvm_String_Abi::conversion($expression->type_def(), $destination, $code);
		return $this->call($name, 'ptr', ['ptr %frame', "ptr $value"]);
	}

	/** Update one prepared integer storage address after selecting it once. */
	private function update_int64(string $slot, update_operator $operator): void
	{
		$id = $this->next++;
		$operation = $operator === update_operator::increment ? 'add' : 'sub';
		$this->body .= "  %prior$id = load i64, ptr $slot\n  %updated$id = $operation i64 %prior$id, 1\n  store i64 %updated$id, ptr $slot\n";
	}

	/** Emit local and output effects while the native scope owns the current statement's values. */
	private function statement(ast_statement $statement): void
	{
		if ($statement instanceof ast_local_declaration) {
			$value = $this->converted($statement->initializer, $statement->type_def(), $statement->initialization());
			$this->locals[spl_object_id($statement)] = $this->copy($statement->type_def(), $value);
		}
		elseif ($statement instanceof ast_assignment_statement && isset($this->locals[spl_object_id($statement->local_def())])) {
			$local = $statement->local_def();
			$value = $this->converted($statement->value, $local->type_def(), $statement->conversion());
			$name = match ($statement->operator) {
				null => 'scpp_llvm_store_' . Llvm_Records::storage($local->type_def()),
				binary_operator::concatenate, binary_operator::add => $local->type_def() === type_string::instance()
					? 'scpp_llvm_append_string' : throw new \RuntimeException('Expected string compound assignment'),
				default => throw new \RuntimeException('Unsupported LLVM string compound assignment'),
			};
			$this->call($name, 'void', ['ptr ' . $this->locals[spl_object_id($local)], "ptr $value"]);
		}
		elseif ($statement instanceof ast_field_assignment) {
			$slot = $this->value($statement->target);
			$type = $statement->target->type_def();
			$value = $this->converted($statement->value, $type, $statement->conversion);
			$this->call('scpp_llvm_store_' . Llvm_Records::storage($type), 'void', ["ptr $slot", "ptr $value"]);
		}
		elseif ($statement instanceof ast_property_update && $statement->target instanceof ast_field_expression
			&& $statement->target->key_write_root === null && $statement->target->type_def() === type_int64::instance()) {
			$this->update_int64($this->value($statement->target), $statement->operator);
		}
		elseif (get_class($statement) === ast_update_statement::class && ($local = $statement->local_def()) instanceof ast_local_declaration
			&& $local->type_def() === type_int64::instance()) {
			$this->update_int64($this->locals[spl_object_id($local)], $statement->operator);
		}
		elseif ($statement instanceof ast_index_update && $statement->target->type_def() === type_int64::instance()) {
			$target = $statement->target;
			$storage = Llvm_Records::storage($target->receiver->type_def());
			$receiver = $this->value($target->receiver);
			$key = $this->value($target->index);
			$prior = $this->call("scpp_llvm_get_$storage", 'ptr', ['ptr %frame', "ptr $receiver", "ptr $key"]);
			$this->update_int64($prior, $statement->operator);
			$this->call("scpp_llvm_set_$storage", 'void', ["ptr $receiver", "ptr $key", "ptr $prior"]);
		}
		elseif (($statement instanceof ast_append_statement || $statement instanceof ast_index_assignment)
			&& ($statement->receiver->type_def() instanceof hash_type_definition || $statement->receiver->type_def() instanceof vector_type_definition)) {
			$type = $statement->receiver->type_def();
			$args = ['ptr ' . $this->value($statement->receiver)];
			$op = 'push';
			if ($statement instanceof ast_index_assignment) {
				$key = $statement->index;
				$args[] = 'ptr ' . $this->copy($key->type_def(), $this->value($key));
				$op = 'set';
			}
			$args[] = 'ptr ' . $this->converted($statement->value, $type->write_type(), $statement->conversion());
			$this->call("scpp_llvm_{$op}_" . Llvm_Records::storage($type), 'void', $args);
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
		if ($binding->receiver_method && Llvm_Records::collection($binding->parameters[0]) === 'hash_inline_record_string'
			&& in_array($binding->name(), ['has', 'remove'], true)) {
			return $this->call('scpp_llvm_' . $binding->name() . '_hash_inline_record_string', 'ptr',
				['ptr %frame', 'ptr ' . $operands[0], 'ptr ' . $operands[1]]);
		}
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
		if ($value instanceof ast_name_expression && Llvm_Records::integer_enum($value->type_def()) && $value->local_binding() === null) {
			return $this->call('scpp_llvm_literal_int', 'ptr', ['ptr %frame', 'i64 ' . $this->enums->value($value)]);
		}
		if ($value instanceof ast_unary_expression && $value->operator === unary_operator::negative
			&& $value->type_def() === type_int64::instance() && $value->operand->type_def() === type_int64::instance()) {
			$operand = $this->value($value->operand);
			$id = $this->next++;
			$this->body .= "  %number$id = load i64, ptr $operand\n  %negative$id = sub i64 0, %number$id\n";
			return $this->call('scpp_llvm_literal_int', 'ptr', ['ptr %frame', "i64 %negative$id"]);
		}
		if ($value instanceof ast_this_expression) return '%self';
		if ($value instanceof ast_string_expression) return $this->literal($value->bytes());
		if ($value instanceof ast_name_expression && ($local = $value->local_binding()) !== null && isset($this->locals[spl_object_id($local)])) {
			$address = $this->locals[spl_object_id($local)];
			$storage = $local->type_def();
			if ($value->type_def() === $storage) return $address;
			if ($storage instanceof carrier_type_definition && $storage->payload_type === $value->type_def()) {
				$name = Llvm_String_Abi::conversion($storage, $storage->payload_type, value_conversion::EXTRACT | value_conversion::identity);
				return $this->call($name, 'ptr', ['ptr %frame', "ptr $address"]);
			}
			throw new \RuntimeException('Unsupported LLVM local narrowing: ' . $storage->name);
		}
		if ($value instanceof ast_struct_default && $value->type_def() instanceof shared_record_type_definition) {
			return $this->call('scpp_llvm_empty_class_record', 'ptr', ['ptr %frame']);
		}
		if (($value instanceof ast_struct_default || $value instanceof ast_new_expression)
			&& ($payload = Llvm_Records::payload($value->type_def())) !== null) {
			if ($value->arguments !== []) throw new \RuntimeException('LLVM property-only records require default construction');
			return $this->call(Llvm_Records::symbol($payload), 'ptr', ['ptr %frame']);
		}
		if ($value instanceof ast_name_expression && ($property = $value->declaration()) instanceof ast_global_declaration
			&& $property->parent instanceof ast_record_declaration && $property->type_def() === type_int64::instance()) {
			$slot = Llvm_Records::static_slot($property);
			$this->declarations[$slot] = "@$slot = external global i64\n";
			return "@$slot";
		}
		if ($value instanceof ast_field_expression && ($payload = Llvm_Records::payload($value->receiver->type_def())) !== null) {
			$receiver = $this->value($value->receiver);
			if ($value->receiver->type_def() instanceof shared_record_type_definition) {
				$receiver = $this->copy($value->receiver->type_def(), $receiver);
			}
			return $this->call(Llvm_Records::field($payload, $value->field), 'ptr', ["ptr $receiver"]);
		}
		if ($value instanceof ast_struct_default && $value->type_def() instanceof integer_owner_type) {
			return $this->call('scpp_llvm_empty_' . Llvm_String_Abi::type_id($value->type_def()), 'ptr', ['ptr %frame']);
		}
		if ($value instanceof ast_binary_expression && $value->execution_type() instanceof shared_record_type_definition) {
			$args = ['ptr %frame'];
			foreach ([$value->left, $value->right] as $expression) {
				$address = $this->value($expression);
				$args[] = $expression->type_def() instanceof shared_record_type_definition
					? 'ptr ' . $this->copy($expression->type_def(), $address) : 'ptr null';
			}
			$args[] = 'i32 ' . (int)in_array($value->operator, [binary_operator::not_equal, binary_operator::not_identical], true);
			return $this->call('scpp_llvm_record_identity', 'ptr', $args);
		}
		if ($value instanceof ast_binary_expression && $value->execution_type() instanceof strong_integer_owner_type) {
			$op = in_array($value->operator, [binary_operator::equal, binary_operator::identical], true) ? 'not' : 'present';
			foreach ([$value->left, $value->right] as $expr) {
				$operand = $this->value($expr);
				if ($expr->type_def() instanceof strong_integer_owner_type) {
					$id = Llvm_String_Abi::type_id($expr->type_def());
					$result = $this->call("scpp_llvm_{$op}_$id", 'ptr', ['ptr %frame', "ptr $operand"]);
				}
			}
			return $result;
		}
		if ($value instanceof ast_ownership_expression && $value->type_def() instanceof integer_owner_type) {
			$op = $value->lock ? 'lock' : 'weak';
			$name = 'scpp_llvm_' . $op . '_' . $value->type_def()->payload->name;
			return $this->call($name, 'ptr', ['ptr %frame', 'ptr ' . $this->value($value->operand)]);
		}
		if ($value instanceof ast_call_expression && $value->cardinality !== null) {
			$receiver = $value->arguments[0];
			$id = Llvm_Records::storage($receiver->type_def());
			return $this->call("scpp_llvm_cardinality_{$value->cardinality->name}_$id", 'ptr', ['ptr %frame', 'ptr ' . $this->value($receiver)]);
		}
		if ($value instanceof ast_index_expression && ($value->receiver->type_def() instanceof vector_type_definition
			|| $value->receiver->type_def() instanceof hash_type_definition)) {
			$id = Llvm_Records::storage($value->receiver->type_def());
			$collection = $this->value($value->receiver);
			$key = $this->value($value->index);
			return $this->call("scpp_llvm_get_$id", 'ptr', ['ptr %frame', "ptr $collection", "ptr $key"]);
		}
		if ($value instanceof ast_call_expression && ($binding = $value->runtime_binding()) !== null) {
			return $this->invocation($value, $binding);
		}
		if ($value instanceof ast_call_expression && $value->has_direct_signature() && ($function = $value->function_def()) instanceof ast_function_declaration) {
			$symbol = Llvm_Unit::symbol($function);
			$result = $function->return_type_def();
			if (($result instanceof type_void || $result === type_string::instance()) && !Llvm_Unit::uses_record_frame($function)) {
				$args = $result instanceof type_void ? [] : ['ptr %frame'];
				if ($value->arguments !== []) {
					$argument = $value->arguments[0];
					if ($function->parameters[0]->mode === passing_mode::reference) {
						$local = $argument instanceof ast_name_expression ? $argument->local_binding() : null;
						if ($local === null || $local->type_def() !== type_string::instance() || !isset($this->locals[spl_object_id($local)])) {
							throw new \RuntimeException('LLVM string reference requires a bound string slot');
						}
						$args[] = 'ptr ' . $this->locals[spl_object_id($local)];
					} else {
						$args[] = 'ptr ' . $this->converted($argument, type_string::instance(), $value->conversion(0));
					}
				}
				return $this->call($symbol, $result instanceof type_void ? 'void' : 'ptr', $args);
			}
			$arguments = [];
			if ($function->has_receiver()) {
				$receiver = $value->receiver === null ? '%self' : $this->value($value->receiver);
				if ($value->receiver?->type_def() instanceof shared_record_type_definition) {
					$receiver = $this->copy($value->receiver->type_def(), $receiver);
					$receiver = $this->call('scpp_llvm_require_class_record', 'ptr', ["ptr $receiver"]);
				}
			}
			foreach ($value->arguments as $position => $argument) {
				$slot = $value instanceof ast_named_call ? $value->named->slots[$position] : $position;
				$parameter = $function->parameters[$slot];
				$type = $parameter->type_def();
				if ($type instanceof vector_type_definition || $type instanceof hash_type_definition || $type instanceof integer_owner_type || Llvm_Records::payload($type) !== null || $type === type_string::instance()) {
					$operand = $this->converted($argument, $type, $value->conversion($position));
					$arguments[$slot] = 'ptr ' . ($parameter->mode === passing_mode::value ? $this->copy($type, $operand) : $operand);
				} elseif ($argument instanceof ast_integer_expression && $value->conversion($position) === value_conversion::identity) {
					$arguments[$slot] = 'i64 ' . $argument->integer();
				} else {
					$address = $this->converted($argument, type_int64::instance(), $value->conversion($position));
					$operand = '%v' . $this->next++;
					$this->body .= "  $operand = load i64, ptr $address, align 1\n";
					$arguments[$slot] = "i64 $operand";
				}
			}
			ksort($arguments);
			if ($function->has_receiver()) $arguments[] = "ptr $receiver";
			if ($result instanceof type_void) return $this->call($symbol, 'void', $arguments);
			if ($result instanceof integer_owner_type || Llvm_Records::collection($result) !== null || Llvm_Records::payload($result) !== null || $result === type_string::instance()) {
				array_unshift($arguments, 'ptr %frame');
				return $this->call($symbol, 'ptr', $arguments);
			}
			$integer = $this->call($symbol, 'i64', $arguments);
			return $this->call('scpp_llvm_literal_int', 'ptr', ['ptr %frame', "i64 $integer"]);
		}
		if ($value instanceof ast_collection_expression || $value instanceof ast_keyed_collection_expression) {
			$type = $value->type_def();
			if (!$type instanceof vector_type_definition && !$type instanceof hash_type_definition
				&& !$type instanceof boxed_type_definition) throw new \RuntimeException('Unsupported LLVM collection');
			$id = Llvm_Records::storage($type);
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
			$id = Llvm_Records::storage($value->operand->type_def());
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
		if ($value instanceof ast_binary_expression && $value->operator->lazy()) {
			$id = $this->next++;
			$left = $this->truth($value->left);
			$and = $value->operator === binary_operator::logical_and;
			$yes = $and ? "rhs.$id" : "short.$id";
			$no = $and ? "short.$id" : "rhs.$id";
			$this->body .= "  br i1 $left, label %$yes, label %$no\nshort.$id:\n  br label %merge.$id\nrhs.$id:\n";
			$right = $this->truth($value->right);
			// A nested logical expression can end in its own merge block.
			$this->body .= "  br label %evaluated.$id\nevaluated.$id:\n  br label %merge.$id\nmerge.$id:\n";
			$shortcut = $and ? 'false' : 'true';
			$this->body .= "  %logic$id = phi i1 [$shortcut, %short.$id], [$right, %evaluated.$id]\n  %wide$id = zext i1 %logic$id to i32\n";
			return $this->call('scpp_llvm_literal_bool', 'ptr', ['ptr %frame', "i32 %wide$id"]);
		}
		if ($value instanceof ast_binary_expression && $value->left->type_def() === $value->right->type_def()
			&& (($value->execution_type() === type_int64::instance() && $value->left->type_def() === type_int64::instance())
				|| (Llvm_Records::integer_enum($value->left->type_def()) && in_array($value->operator,
					[binary_operator::identical, binary_operator::not_identical, binary_operator::equal, binary_operator::not_equal], true)))) {
			$operation = match ($value->operator) {
				binary_operator::add => 'add', binary_operator::subtract => 'sub', binary_operator::multiply => 'mul',
				binary_operator::less => 'icmp slt', binary_operator::less_equal => 'icmp sle',
				binary_operator::greater => 'icmp sgt', binary_operator::greater_equal => 'icmp sge',
				binary_operator::equal, binary_operator::identical => 'icmp eq',
				binary_operator::not_equal, binary_operator::not_identical => 'icmp ne',
				default => null,
			};
			if ($operation !== null) {
				$id = $this->next++;
				$left = $this->value($value->left);
				$this->body .= "  %left$id = load i64, ptr $left, align 1\n";
				$right = $this->value($value->right);
				$this->body .= "  %right$id = load i64, ptr $right, align 1\n  %op$id = $operation i64 %left$id, %right$id\n";
				if ($value->type_def() === type_int64::instance()) {
					return $this->call('scpp_llvm_literal_int', 'ptr', ['ptr %frame', "i64 %op$id"]);
				}
				$this->body .= "  %bool$id = zext i1 %op$id to i32\n";
				return $this->call('scpp_llvm_literal_bool', 'ptr', ['ptr %frame', "i32 %bool$id"]);
			}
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
			|| ($value instanceof ast_name_expression && ($value->declaration() instanceof runtime_integer_constant || ($value->declaration() instanceof ast_constant_declaration && $value->type_def() === type_int64::instance())))) {
			$constant = $value->constant();
			if (is_int($constant)) return $this->call('scpp_llvm_literal_int', 'ptr', ['ptr %frame', "i64 $constant"]);
			if (is_float($constant)) return $this->call('scpp_llvm_literal_float', 'ptr', ['ptr %frame', 'double 0x' . bin2hex(pack('E', $constant))]);
			if (is_bool($constant)) return $this->call('scpp_llvm_literal_bool', 'ptr', ['ptr %frame', 'i32 ' . (int)$constant]);
			return $this->call('scpp_llvm_literal_null', 'ptr', ['ptr %frame']);
		}
		throw new \RuntimeException('Unsupported LLVM string operand: ' . $value::class);
	}
}
