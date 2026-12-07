<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/quantity_plan.php';

/** Lowers prepared string operations to LLVM calls. Native temporaries have full-statement lifetimes. */
final class Llvm_String_Body
{
	use Llvm_Exception_Regions;
	use Llvm_Quantity_Emission;
	use Llvm_Callables;
	use Llvm_Parallel;
	use Llvm_Encoding;
	use Llvm_Decoding;
	use Llvm_Take;
	use Llvm_Generators;

	/** PROPERTIES */
	private string $globals = '';
	private string $body = '';
	/** Set only while determining the destruction boundary of a staged scalar argument. */
	private ?bool $argument_touches_record = null;
	private bool $returning_integer = false;
	private bool $returning_reference = false;
	private bool $elide_record_local = false;
	private bool $returning_void = false;
	private bool $has_receiver = false;
	/** Receiver captured by a nullsafe run. Nested runs restore the enclosing selection. */
	private ?ast_expression $guarded_receiver = null;
	private string $guarded_slot = '';
	/** @var array<string,bool> Nominal lookup definitions emitted by this source unit. */
	private array $enum_lookups = [];
	/** @var array<int,string> Evaluated operands of the current Python comparison link, keyed by AST identity. */
	private array $comparison_slots /** array<uint32,string> */ = [];
	private bool $region = false;
	private ?string $caught = null;
	/** @var array<string,array{int,int,bool}> Region exit code, target identity and continue flag. */
	private array $external_transfers = [];
	private ?type_definition $returning_owner = null;
	private bool $returning_string = false;
	/** @var string[] External declarations keyed by C symbol. */
	private array $declarations /** array<string,string> */ = [];
	/** @var string[] Stable addresses of locals by declaration identity. */
	private array $locals /** array<uint32,string> */ = [];
	/** @var array<int,array{string,string,string}> Iteration mark, condition label and exit label by active loop. */
	private array $loops = [];
	private int $next /** uint32 */ = 0;

	/** CONSTRUCTOR */
	public function __construct(private readonly Llvm_Module_Inputs $inputs = new Llvm_Module_Inputs())
	{
	}

	/** METHODS */
	/**
	 * Emit each prepared entry statement in source order.
	 * @param ast_statement[] $statements
	 * @param array<string,bool> $defined
	 */
	public function emit(array $statements /** list<ast_statement> */, array $defined = [], bool $implicit_zero = false): string
	{
		$this->locals = [];
		$this->body = '';
		$this->returning_owner = null;
		$this->has_receiver = $this->returning_void = false;
		$this->returning_reference = $this->returning_integer = $this->returning_string = false;
		if (!$this->block($statements)) $this->body .= $implicit_zero ? "  ret i32 0\n" : "  unreachable\n";
		$cli = Cpp_Entry_Binding::ARGUMENTS;
		$boundary = $cli ? 'scpp_llvm_run_entry_args(ptr, i32, ptr)' : 'scpp_llvm_run_entry(ptr)';
		$invoke = $cli ? 'scpp_llvm_run_entry_args(ptr @entry_body, i32 %argc, ptr %argv)' : 'scpp_llvm_run_entry(ptr @entry_body)';
		return $this->provider_header($defined)
			. "declare i32 @$boundary\ndeclare i32 @scpp_llvm_string_scope(ptr)\n"
			. "define internal i32 @string_body(ptr %frame) {\n$this->body}\n"
			. "define internal i32 @entry_body() {\n  %r = call i32 @scpp_llvm_string_scope(ptr @string_body)\n  ret i32 %r\n}\n"
			. "define i32 @main(i32 %argc, ptr %argv) {\n  %r = call i32 @$invoke\n  ret i32 %r\n}\n";
	}

	/** A selected record or collection owns its result even when the arm names a borrowed field. */
	private function selection_result(type_definition $type, ast_expression $arm, string $address): string
	{
		if (self::shared_value($type) && !self::fresh_shared($arm)) return $this->copy($type, $address);
		if ($type instanceof record_type_definition && !self::fresh_record($arm)) return $this->copy($type, $address);
		if (($type instanceof vector_type_definition || $type instanceof hash_type_definition) && !self::fresh_collection($arm)) return $this->copy($type, $address);
		if ($type instanceof owned_callable_type && !self::fresh_callable($arm)) return $this->copy($type, $address);
		return $address;
	}

	/** Save a borrowed collection before the wrapper consumes a by-value return. */
	private function collection_result(ast_expression $expression, string $address): string
	{
		$type = $this->returning_owner;
		if ($this->region || (!$type instanceof vector_type_definition && !$type instanceof hash_type_definition && !$type instanceof owned_callable_type)) return $address;
		$local = $expression instanceof ast_name_expression ? $expression->local_binding() : null;
		if (($local instanceof ast_local_declaration && $local::class === ast_local_declaration::class)
			|| ($local instanceof ast_parameter_declaration && $local->mode === passing_mode::value)
			|| ($type instanceof owned_callable_type ? self::fresh_callable($expression) : self::fresh_collection($expression))) return $address;
		return $this->copy($type, $address);
	}

	/** Run the prepared body in a native scope that releases owned locals on return or exception.
	 * @param string[] $inputs Native types and parameter names in declaration order. */
	public function framed_function(ast_function_declaration $function, string $symbol, array $inputs): string
	{
		$this->locals = [];
		$this->body = '';
		$this->returning_string = false;
		$result_type = $function->return_type_def();
		$this->has_receiver = $function->has_receiver();
		$this->returning_void = $result_type instanceof type_void;
		$this->returning_reference = $function->returns_reference;
		$this->returning_owner = !$this->returning_reference && Llvm_Unit::frame_result($result_type) ? $result_type : null;
		$this->returning_integer = !$this->returning_reference && $result_type === type_int64::instance();
		$count = count($inputs);
		$fields = implode(', ', array_map(static fn(string $input): string => explode(' ', $input)[0], $inputs));
		$layout = "{ $fields }";
		$wrapper = $count ? "  %args = alloca $layout\n" : '';
		// In a single-input free call the caller's full expression owns the by-value record or collection
		// parameter. Its prepared argument is already an independent, writable slot.
		$expression_input = self::expression_input($function);
		$caller_owns_input = self::single_value_input($function)
			&& ($function->parameters[0]->type_def() instanceof vector_type_definition
				|| $function->parameters[0]->type_def() instanceof hash_type_definition
				|| $function->parameters[0]->type_def() instanceof owned_callable_type
				|| $function->parameters[0]->type_def() instanceof record_type_definition
				|| self::shared_value($function->parameters[0]->type_def()));
		foreach ($function->parameters as $i => $parameter) {
			$slot = "  %slot$i = getelementptr $layout, ptr %args, i32 0, i32 $i\n";
			$wrapper .= $slot . "  store {$inputs[$i]}, ptr %slot$i\n";
			$this->body .= $slot;
			$slot_name = "%slot$i";
			if (!Llvm_Unit::register_int($parameter)) {
				$slot_name = "%collection$i";
				$this->body .= "  $slot_name = load ptr, ptr %slot$i\n";
				if (!$caller_owns_input && $i !== $expression_input && $parameter->mode === passing_mode::value && !$parameter->type_def() instanceof segment_type) {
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
		$statements = $function->body()->statements;
		$this->elide_record_local = $result_type instanceof record_type_definition && self::returns_owned_local($statements);
		if ($function->is_constructor()) {
			$type = $function->parent->definition;
			$first = $statements[0] ?? null;
			$site = $first instanceof ast_base_statement ? array_shift($statements)->value : null;
			$base = $type->base();
			if ($base !== null && $base->constructor() !== null) {
				$mark = $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']);
				$args = $this->declared_arguments($base->constructor(), $site);
				$this->initialize_constructed($base, $args, '%self');
				$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", 'i32 0']);
			}
			$this->call(Llvm_Records::symbol($type) . '_fields', 'void', ['ptr %frame', 'ptr %self']);
		}
		$plan = $this->returning_integer ? Llvm_Quantity_Plan::prepare($function, $statements) : null;
		if ($plan !== null) $this->quantity_body($function, $plan);
		elseif (!$this->block($statements)) $this->body .= $result_type instanceof type_void ? "  ret void\n" : "  unreachable\n";
		$native = $result_type instanceof type_void ? 'void' : ($this->returning_integer ? 'i64' : 'ptr');
		$body = "define internal $native @{$symbol}_body(ptr %frame, ptr %args) {\n$this->body}\n";
		$this->body = $wrapper;
		$arg = $count ? '%args' : 'null';
		$parameters = $inputs;
		$args = ["ptr @{$symbol}_body", "ptr $arg"];
		$bridge = $result_type instanceof type_void ? 'scpp_llvm_call_void' : 'scpp_llvm_call_int';
		if ($this->returning_reference) $bridge = 'scpp_llvm_call_reference';
		if ($this->returning_owner !== null) {
			array_unshift($parameters, 'ptr %caller');
			array_unshift($args, 'ptr %caller');
			$bridge = 'scpp_llvm_call_result_' . Llvm_Records::storage($this->returning_owner);
			if ($result_type instanceof vector_type_definition || $result_type instanceof hash_type_definition || $result_type instanceof owned_callable_type) {
				$bridge = 'scpp_llvm_call_result_take_' . Llvm_Records::storage($result_type);
			} elseif ($result_type instanceof record_type_definition) {
				// This bridge retains the allocation while the returning frame unwinds.
				$bridge = 'scpp_llvm_call_result_class_record';
			}
		}
		$result = $this->call($bridge, $native, $args);
		if ($function->is_constructor() && isset($function->parent->methods['__destruct'])) {
			$target = Llvm_Unit::symbol($function->parent->methods['__destruct']);
			$this->call('scpp_llvm_record_complete', 'void', ['ptr %receiver', "ptr @$target"]);
		}
		$signature = implode(', ', $parameters);
		$wrapper = "$this->body  ret $native $result\n";
		if ($expression_input !== null) {
			// Both entries invoke one user body in one frame. A staged call moves its
			// parameter to that frame. Direct construction leaves it with the caller.
			$body .= "define $native @{$symbol}_expression($signature) {\n$wrapper}\n";
			$wrapper = str_replace("@{$symbol}_body,", "@{$symbol}_staged_body,", $wrapper);
			$body .= "define internal $native @{$symbol}_staged_body(ptr %frame, ptr %args) {\n"
				. "  %slot = getelementptr $layout, ptr %args, i32 0, i32 $expression_input\n"
				. "  %source = load ptr, ptr %slot\n";
			$this->body = '';
			$storage = Llvm_Records::storage($function->parameters[$expression_input]->type_def());
			$input = $this->call("scpp_llvm_take_$storage", 'ptr', ['ptr %frame', 'ptr %source']);
			$body .= $this->body . "  store ptr $input, ptr %slot\n";
			$assignment = $native === 'void' ? '' : '%result = ';
			$operand = $native === 'void' ? '' : ' %result';
			$body .= "  {$assignment}tail call $native @{$symbol}_body(ptr %frame, ptr %args)\n  ret $native$operand\n}\n";
		}
		return $body . "define $native @$symbol($signature) {\n$wrapper}\n";
	}

	/** Emit a private body borrowing its own frame, and the public caller-owned result ABI. */
	public function string_function(ast_function_declaration $function, string $symbol): string
	{
		$this->body = '';
		$this->locals = [];
		$this->returning_reference = $this->returning_integer = false;
		$this->returning_owner = null;
		$this->returning_string = $function->return_type_def() === type_string::instance();
		$this->has_receiver = false;
		$this->returning_void = !$this->returning_string;
		$parameter = $function->parameters[0] ?? null;
		$input = $parameter === null ? '' : ', ptr %argument';
		if ($parameter !== null) $this->locals[spl_object_id($parameter)] = '%argument';
		if (!$this->block($function->body()->statements)) {
			// Preparation rejects reachable fallthrough in a value function.
			$this->body .= $this->returning_string ? "  unreachable\n" : "  ret void\n";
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
		return $this->globals . implode('', array_diff_key($this->declarations, $defined + $this->enum_lookups));
	}

	/** Return true when this block has already emitted a terminator. @param ast_statement[] $statements */
	private function block(array $statements /** list<ast_statement> */): bool
	{
		$this->take_locals(($statements[0] ?? null)?->parent);
		$destructure_mark = null;
		$loop_locals = (self::scalar_mode() & 2) && !$this->region && !$this->lambda_body
			&& $this->generator === null && $this->async_result === null && !$this->returning_reference
			&& array_any($statements, static fn(ast_statement $s): bool => $s instanceof ast_tested_loop || $s instanceof ast_for_statement);
		foreach ($statements as $statement) {
			if ($statement instanceof ast_rethrow_statement) {
				if ($this->caught === null) throw new \LogicException('Unbound LLVM rethrow');
				$this->call('scpp_llvm_throw', 'void', ['ptr ' . $this->caught]);
				$this->body .= "  unreachable\n";
				return true;
			}
			if ($statement instanceof ast_throw_statement) {
				$this->raise($statement->operation);
				return true;
			}
			if ($statement instanceof ast_delay_statement) {
				$mark = $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']);
				$delay = $this->integer_operand($statement->value);
				$this->call('scpp_llvm_task_delay', 'void', ['ptr %state', "i64 $delay"]);
				$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", 'i32 0']);
				$this->suspend_coroutine(false);
				continue;
			}
			if ($statement instanceof ast_yield_statement) {
				$this->generator_yield($statement);
				continue;
			}
			if ($statement instanceof ast_return_statement) {
				if ($this->generator !== null && !$this->lambda_body) {
					$this->body .= "  br label %complete\n";
					return true;
				}
				$expression = $statement->value;
				if ($expression === null || $expression->type_def() instanceof type_void) {
					if ($expression !== null) $this->value($expression);
					$this->emit_return('void', '');
					return true;
				}
				if ($this->returning_reference) {
					$address = $this->value($expression);
					$this->emit_return('ptr', $address);
					return true;
				}
				if ($this->returning_string || $this->returning_owner !== null) {
					$value = $this->converted($expression, $this->returning_owner ?? type_string::instance(), $statement->conversion());
					$value = $this->collection_result($expression, $value);
					$this->emit_return('ptr', $value, $expression);
					return true;
				}
				if ($this->returning_integer) {
					$operand = $statement->conversion() === value_conversion::identity ? $this->integer_operand($expression)
						: $this->scalar_load('i64', $this->converted($expression, type_int64::instance(), $statement->conversion()));
					$this->emit_return('i64', $operand);
					return true;
				}
				if ($expression->type_def() !== type_int64::instance()) throw new \RuntimeException('Expected int64 LLVM entry result');
				$value = $this->value($expression);
				$exit = $this->call('scpp_llvm_exit_int', 'i32', ['ptr ' . $value]);
				$this->emit_return('i32', $exit);
				return true;
			}
			if ($statement instanceof ast_loop_transfer) {
				$this->transfer(spl_object_id($statement->target), $statement instanceof ast_continue_statement);
				return true;
			}
			// Allocate once per activation. LLVM promotes nonescaping slots and builds the loop phis.
			if ($loop_locals && $statement::class === ast_local_declaration::class
				&& $statement->type_def() === type_int64::instance() && $statement->initialization() === value_conversion::identity
				&& $statement->initializer instanceof ast_integer_expression) {
				$slot = '%scalar.local.' . $this->next++;
				$this->body = "  $slot = alloca i64, align 8\n" . $this->body;
				$this->body .= "  store i64 " . $statement->initializer->integer() . ", ptr $slot\n";
				$this->locals[spl_object_id($statement)] = $slot;
				continue;
			}
			if ($statement::class === ast_update_statement::class && ($local = $statement->local_def()) !== null
				&& str_starts_with($this->locals[spl_object_id($local)] ?? '', '%scalar.local.')) {
				$this->update_number($this->local_address($local), $local->type_def(), $statement);
				continue;
			}
			if ($statement instanceof ast_destructure_source && $statement->borrow) {
				$source = $statement->initializer;
				$root = $source instanceof ast_field_expression ? $source->receiver : $source;
				if ($root instanceof ast_name_expression && $root->local_binding()?->type_def() === $root->type_def()) {
					$this->locals[spl_object_id($statement)] = $this->value($source, true);
					continue;
				}
			}
			$mark = $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']);
			if ($statement instanceof ast_destructure_source) $destructure_mark = $mark;
			if ($statement instanceof ast_local_declaration && $statement->initialization() === value_conversion::identity
				&& ($statement->initializer instanceof ast_struct_default || $statement->initializer instanceof ast_new_expression)
				&& ($fresh = Llvm_Records::payload($statement->type_def())) !== null && $fresh->constructor() === null) {
				// The constructor registers the parent first. Discard its field temporaries and keep the original slot as the local.
				$this->locals[spl_object_id($statement)] = $this->value($statement->initializer);
				$after_local = '%local_end' . $this->next++;
				$this->body .= "  $after_local = add i64 $mark, 1\n";
				$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $after_local", 'i32 0']);
				continue;
			}
			if ($statement instanceof ast_local_alias) {
				if ($statement->initializer instanceof ast_call_expression) $this->value($statement->initializer);
				$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", 'i32 0']);
				continue;
			}
			$scope = $statement instanceof ast_local_declaration ? null : $this->locals;
			if ($statement instanceof ast_try_statement) {
				if ($this->exception_region($statement)) return true;
			}
			elseif ($statement instanceof ast_block_statement) {
				if ($this->block($statement->body->statements)) return true;
			}
			elseif ($statement instanceof ast_if_statement) $this->branch($statement, $mark);
			elseif ($statement instanceof ast_foreach_statement) $this->collection_loop($statement);
			elseif ($statement instanceof ast_switch_statement) $this->switch_statement($statement, $mark);
			elseif ($statement instanceof ast_tested_loop || $statement instanceof ast_for_statement) $this->loop($statement, $mark);
			else $this->statement($statement, $mark);
			if ($scope !== null) $this->locals = $scope;
			$keep = $statement instanceof ast_local_declaration ? '1' : '0';
			$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", "i32 $keep"]);
			if ($destructure_mark !== null) {
				$read = $statement instanceof ast_local_declaration ? $statement->initializer : ($statement instanceof ast_assignment_statement ? $statement->value : null);
				if ($read instanceof ast_destructure_read && $read->last) {
					$this->call('scpp_llvm_release_slot', 'void', ['ptr %frame', "i64 $destructure_mark"]);
					$destructure_mark = null;
				}
			}
		}
		return false;
	}

	/** Read one prepared int64 operand at the evaluation point, using immediate IR for literals. */
	private function integer_operand(ast_expression $expression): string
	{
		if ($expression instanceof ast_integer_expression) return (string)$expression->integer();
		$register = '';
		$address = $this->value($expression, false, $register);
		if ($register !== '') return $register;
		$name = '%integer' . $this->next++;
		$this->body .= "  $name = load i64, ptr $address, align 1\n";
		return $name;
	}

	/** A staged operand ends its own full expression. Plain reads and direct value helpers need no intermediate cleanup. */
	private function operand_mark(ast_binary_expression $binary, ast_expression $operand): ?string
	{
		if (isset($this->comparison_slots[spl_object_id($operand)]) || $operand instanceof ast_name_expression || $operand instanceof ast_integer_expression || $operand instanceof ast_float_expression
			|| $operand instanceof ast_string_expression || $operand instanceof ast_keyword_expression) return null;
		$type = $binary->execution_type();
		if ($type->cpp_value_helper($binary->operator)) return null;
		if ($binary->left_conversion === value_conversion::identity && $binary->right_conversion === value_conversion::identity) {
			$literal_peer = $binary->left instanceof ast_integer_expression || $binary->right instanceof ast_integer_expression;
			if (($literal_peer && $type->cpp_binary_reorderable($binary->operator, false)) || $type->cpp_direct_binary($binary, false, false)) return null;
		}
		return $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']);
	}

	/** Snapshot the prepared operand before retiring its temporary receivers. Pointer-valued snapshots retain their result slot. */
	private function binary_operand(ast_binary_expression $binary, bool $left, ?string $ir, ?type_definition $storage = null): string
	{
		$operand = $left ? $binary->left : $binary->right;
		$conversion = $left ? $binary->left_conversion : $binary->right_conversion;
		if ($ir === 'i64' && $operand instanceof ast_integer_expression && $conversion === value_conversion::identity) return (string)$operand->integer();
		$type = $binary->execution_type();
		$mark = $this->operand_mark($binary, $operand);
		if ($ir === 'i64' && $conversion === value_conversion::identity) $value = $this->integer_operand($operand);
		else {
			$slot = $storage === null ? $this->converted($operand, $type, $conversion) : $this->value($operand);
			if ($ir !== null) $value = $this->scalar_load($ir, $slot);
			elseif ($left || $mark !== null) $value = $this->copy($storage ?? $type, $slot);
			else $value = $slot;
		}
		if ($mark !== null) {
			$keep = (int)($ir === null);
			$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", "i32 $keep"]);
		}
		return $value;
	}

	/** Consume a native int64 comparison directly when the branch requires its boolean result. */
	private function truth(ast_expression $expression, ?string $condition_mark = null): string
	{
		if ($expression instanceof ast_binary_expression && !($expression instanceof ast_key_comparison && $expression->tests_key())
			&& $expression->execution_type() === type_int64::instance()
			&& $expression->left->type_def() === type_int64::instance() && $expression->right->type_def() === type_int64::instance()) {
			$predicate = match ($expression->operator) {
				binary_operator::identical, binary_operator::equal => 'eq',
				binary_operator::not_identical, binary_operator::not_equal => 'ne',
				binary_operator::less => 'slt', binary_operator::less_equal => 'sle',
				binary_operator::greater => 'sgt', binary_operator::greater_equal => 'sge',
				default => null,
			};
			if ($predicate !== null) {
				$left = $this->binary_operand($expression, true, 'i64');
				$right = $this->binary_operand($expression, false, 'i64');
				$test = '%test' . $this->next++;
				$this->body .= "  $test = icmp $predicate i64 $left, $right\n";
				if ($condition_mark !== null && !($expression->left_conversion === value_conversion::identity
					&& $expression->right_conversion === value_conversion::identity
					&& self::plain_integer($expression->left) && self::plain_integer($expression->right))) {
					$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $condition_mark", 'i32 0']);
				}
				return $test;
			}
		}
		$test = $this->slot_truth($expression->type_def(), $this->value($expression));
		if ($condition_mark !== null) $this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $condition_mark", 'i32 0']);
		return $test;
	}

	private function slot_truth(type_definition $type, string $value): string
	{
		$id = Llvm_Records::storage($type);
		$truth = $this->call("scpp_llvm_truth_$id", 'i32', ["ptr $value"]);
		$test = '%test' . $this->next++;
		$this->body .= "  $test = icmp ne i32 $truth, 0\n";
		return $test;
	}

	/** Hold the wrapper and initial extent across advances. Each fetched value belongs to one iteration. */
	private function collection_loop(ast_foreach_statement $loop): void
	{
		$type = $loop->source_value->type_def();
		$iterator = $type->iteration()?->iteration_method();
		if ($iterator === null && !$type instanceof vector_type_definition && !$type instanceof hash_type_definition
			&& !$type instanceof segment_type && !$type instanceof fixed_array_type && !$type instanceof generator_type_definition && !$type instanceof boxed_type_definition) {
			throw new \RuntimeException('Expected an LLVM iterable collection');
		}
		$id = $this->next++;
		$source = $this->value($loop->source_value);
		$output = null;
		$existing = null;
		if ($iterator !== null) {
			if ($type instanceof shared_record_type_definition) {
				$source = $this->copy($type, $source);
				$source = $this->call('scpp_llvm_require_class_record', 'ptr', ["ptr $source"]);
			}
			[$item, $key, $mark, $cursor] = $this->iterator_advance($iterator, $source, $id);
		} elseif ($type instanceof generator_type_definition) {
			$existing = $loop->destination !== $loop->value && $loop->conversion === value_conversion::identity
				? $this->local_address($loop->destination) : null;
			[$item, $key, $mark, $cursor] = $this->generator_advance($type, $source, $id, $existing);
		} elseif ($type instanceof boxed_type_definition) {
			$python = $loop->source()->flavor === flavor::python;
			if ($python) $source = $this->copy($type, $source);
			[$item, $key, $mark, $cursor] = $this->boxed_advance($type, $source, $id, $python ? 'python' : ($loop->key === null ? 'value' : 'keyed'));
		} else {
			$writable = $loop->value instanceof ast_writable_element;
			if (!$writable && !$loop->keys_only && ($type instanceof vector_type_definition || $type instanceof hash_type_definition)
				&& ($type->write_type() instanceof record_type_definition || $type->write_type() instanceof shared_record_type_definition)) {
				$output = $this->call('scpp_llvm_empty_class_record', 'ptr', ['ptr %frame']);
			}
			[$item, $key, $mark, $cursor] = $this->collection_advance($type, $source, $id, $writable || $output !== null, $loop->keys_only);
			if ($output !== null) {
				if ($type->write_type() instanceof record_type_definition) {
					$stages = (int)($type instanceof vector_type_definition || $loop->key !== null);
					$this->call('scpp_llvm_publish_iteration_record', 'void', ["ptr $output", "ptr $item", "i32 $stages"]);
				} else $this->call('scpp_llvm_store_class_record', 'void', ["ptr $output", "ptr $item"]);
				$item = $output;
			}
		}
		if ($loop->key !== null) {
			$this->locals[spl_object_id($loop->key)] = ($iterator !== null || $type instanceof boxed_type_definition || $type instanceof hash_type_definition || $type instanceof generator_type_definition || ($type instanceof segment_type && $type->key !== null)) ? $key : $this->copy(type_int64::instance(), $key);
		}
		if ($loop->conversion !== value_conversion::identity) {
			$destination = $loop->destination->type_def();
			$name = Llvm_String_Abi::conversion($loop->value->type_def(), $destination, $loop->conversion);
			$item = $this->call($name, 'ptr', ['ptr %frame', "ptr $item"]);
		}
		$dest = spl_object_id($loop->destination);
		if ($loop->destination === $loop->value) $this->locals[$dest] = $item;
		else {
			$destination = $existing ?? $this->local_address($loop->destination);
			if ($destination !== $item) {
				$element = $loop->value->type_def();
				$move = $output !== null || ($iterator !== null && ($element === type_string::instance()
					|| $element instanceof integer_owner_type || $element instanceof vector_type_definition || $element instanceof hash_type_definition
					|| $element instanceof boxed_type_definition || $element instanceof record_type_definition
					|| Llvm_Records::representation($element) instanceof record_handle_definition));
				$op = $move && $loop->conversion === value_conversion::identity ? 'assign_move' : 'store';
				$this->call("scpp_llvm_{$op}_" . Llvm_Records::storage($loop->destination->type_def()), 'void', ["ptr $destination", "ptr $item"]);
			}
		}
		$this->loops[spl_object_id($loop)] = [$mark, "step.$id", "done.$id"];
		if (!$this->block($loop->body->statements)) {
			$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", 'i32 0']);
			$this->body .= "  br label %step.$id\n";
		}
		unset($this->loops[spl_object_id($loop)]);
		$this->collection_step($type, $cursor, $id);
	}

	/** Traverse the live boxed receiver under its initial physical extent. Python mappings yield keys. @return string[] Item, key, iteration mark and cursor. */
	private function boxed_advance(boxed_type_definition $type, string $source, int $id, string $mode): array
	{
		$storage = Llvm_Records::storage($type);
		$cursor = $this->call('scpp_llvm_literal_int', 'ptr', ['ptr %frame', 'i64 0']);
		$limit = $this->call("scpp_llvm_limit_$storage", 'i64', ["ptr $source"]);
		$key = $mode === 'keyed' ? $this->call('scpp_llvm_empty_mixed', 'ptr', ['ptr %frame']) : 'null';
		$this->body .= "  br label %advance.$id\nadvance.$id:\n";
		$mark = $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']);
		$args = ['ptr %frame', "ptr $source", "ptr $cursor", "i64 $limit"];
		if ($mode === 'keyed') $args[] = "ptr $key";
		$item = $this->call("scpp_llvm_next_{$mode}_$storage", 'ptr', $args);
		$this->body .= "  %live$id = icmp ne ptr $item, null\n  br i1 %live$id, label %item.$id, label %done.$id\nitem.$id:\n";
		return [$item, $key, $mark, $cursor];
	}

	/** Select the next entry under the initial extent and mark its temporary lifetime. @return string[] Item, key, iteration mark and cursor. */
	private function collection_advance(type_definition $type, string $source, int $id, bool $borrow_item = false, bool $keys_only = false): array
	{
		$storage = Llvm_Records::storage($type);
		$cursor = $this->call('scpp_llvm_literal_int', 'ptr', ['ptr %frame', 'i64 0']);
		if ($type instanceof segment_type) return $this->segment_advance($type, $source, $id, $cursor, $keys_only);
		if ($type instanceof hash_type_definition) {
			$limit = $this->call("scpp_llvm_limit_$storage", 'i64', ["ptr $source"]);
			$this->body .= "  br label %advance.$id\nadvance.$id:\n";
			$mark = $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']);
			$key = $this->call("scpp_llvm_next_key_$storage", 'ptr', ['ptr %frame', "ptr $source", "ptr $cursor", "i64 $limit"]);
			$this->body .= "  %live$id = icmp ne ptr $key, null\n  br i1 %live$id, label %item.$id, label %done.$id\nitem.$id:\n";
			if ($borrow_item) $item = $this->call("scpp_llvm_iteration_slot_$storage", 'ptr', ["ptr $source", "ptr $cursor"]);
			else $item = $keys_only ? $key : $this->call("scpp_llvm_current_$storage", 'ptr', ['ptr %frame', "ptr $source", "ptr $cursor"]);
		} elseif ($type instanceof fixed_array_type) {
			$this->body .= "  br label %advance.$id\nadvance.$id:\n";
			$mark = $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']);
			$this->body .= "  %index$id = load i64, ptr $cursor\n  %live$id = icmp ult i64 %index$id, {$type->extent}\n"
				. "  br i1 %live$id, label %item.$id, label %done.$id\nitem.$id:\n";
			$slot = $this->fixed_slot($type, $source, "%index$id");
			$item = $borrow_item ? $slot : $this->copy($type->element, $slot);
			$key = $cursor;
		} else {
			$count = "scpp_llvm_cardinality_count_$storage";
			$initial = $this->call($count, 'ptr', ['ptr %frame', "ptr $source"]);
			$this->body .= "  %limit$id = load i64, ptr $initial\n  br label %advance.$id\nadvance.$id:\n";
			$mark = $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']);
			$current = $this->call($count, 'ptr', ['ptr %frame', "ptr $source"]);
			$this->body .= "  %extent$id = load i64, ptr $current\n  %index$id = load i64, ptr $cursor\n"
				. "  %within$id = icmp ult i64 %index$id, %extent$id\n  %before$id = icmp ult i64 %index$id, %limit$id\n"
				. "  %live$id = and i1 %within$id, %before$id\n  br i1 %live$id, label %item.$id, label %done.$id\nitem.$id:\n";
			$item = $borrow_item ? $this->call("scpp_llvm_iteration_slot_$storage", 'ptr', ["ptr $source", "ptr $cursor"])
				: $this->call("scpp_llvm_get_$storage", 'ptr', ['ptr %frame', "ptr $source", "ptr $cursor"]);
			$key = $cursor;
		}
		return [$item, $key, $mark, $cursor];
	}

	private function collection_step(type_definition $type, string $cursor, int $id): void
	{
		$this->body .= "step.$id:\n";
		if ($type instanceof vector_type_definition || $type instanceof fixed_array_type || ($type instanceof segment_type && $type->key === null)) $this->body .= "  %next$id = add i64 %index$id, 1\n  store i64 %next$id, ptr $cursor\n";
		$this->body .= "  br label %advance.$id\ndone.$id:\n";
	}

	/** Map/filter call the selected callback once per visited entry and publish the result on success. */
	private function collection_transform(ast_call_expression $call, collection_transform_function $function): string
	{
		$first = $function->name() === 'array_map';
		$input = $call->arguments[$first ? 1 : 0];
		$callback = $call->arguments[$first ? 0 : 1] ?? null;
		$type = $input->type_def();
		if (!$type instanceof vector_type_definition && !$type instanceof hash_type_definition && !$type instanceof fixed_array_type && !$type instanceof boxed_type_definition) throw new \RuntimeException('Unsupported LLVM collection transform source: ' . $type->name);
		if (!$first) $source = $this->value($input);
		$target = $callback === null ? null : $this->copy($callback->type_def(), $this->value($callback));
		if ($first) $source = $this->value($input);
		$out = $function->return_type_def();
		$storage = Llvm_Records::storage($out);
		$result = $this->call("scpp_llvm_empty_$storage", 'ptr', ['ptr %frame']);
		$id = $this->next++;
		[$item, $key, $mark, $cursor] = $type instanceof boxed_type_definition
			? $this->boxed_advance($type, $source, $id, 'keyed') : $this->collection_advance($type, $source, $id);
		if ($target !== null) {
			$arg = $function->filter ? $this->copy($type->iteration_value_type(), $item) : $item;
			$this->body = "  %argument$id = alloca ptr\n" . $this->body . "  store ptr $arg, ptr %argument$id\n";
			$mapped = $this->call('scpp_llvm_invoke', 'ptr', ['ptr %frame', "ptr $target", "ptr %argument$id"]);
		}
		if ($function->filter) {
			$test = $target === null ? $this->slot_truth($type->iteration_value_type(), $item) : $this->slot_truth(type_bool::instance(), $mapped);
			$this->body .= "  br i1 $test, label %keep.$id, label %release.$id\nkeep.$id:\n";
		} else $item = $mapped;
		if ($out instanceof vector_type_definition) $this->call("scpp_llvm_push_$storage", 'void', ["ptr $result", "ptr $item"]);
		elseif ($out instanceof boxed_type_definition) $this->call("scpp_llvm_set_transform_$storage", 'void', ["ptr $result", "ptr $key", "ptr $item"]);
		else $this->call("scpp_llvm_set_$storage", 'void', ["ptr $result", "ptr $key", "ptr $item"]);
		$this->body .= "  br label %release.$id\nrelease.$id:\n";
		$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", 'i32 0']);
		$this->body .= "  br label %step.$id\n";
		$this->collection_step($type, $cursor, $id);
		return $result;
	}

	private function text_case(type_definition $type, string $subject, ast_expression $label): string
	{
		$bytes = $this->literal(Llvm_Records::string_enum($type) ? $this->inputs->bytes($label) : constant_dispatch::string_label_bytes($label));
		$equal = $this->call('scpp_llvm_str_identical', 'ptr', ['ptr %frame', "ptr $subject", "ptr $bytes"]);
		return $this->slot_truth(type_bool::instance(), $equal);
	}

	/** Absent carriers select the default. Only the present edge may extract the payload. */
	private function dispatch_payload(type_definition $type, string $address, string $default, int $id): string
	{
		if ($type->dispatch_label_type() === $type) return $address;
		$storage = Llvm_Records::storage($type);
		$present = $this->call("scpp_llvm_present_$storage", 'ptr', ['ptr %frame', "ptr $address"]);
		$test = $this->slot_truth(type_bool::instance(), $present);
		$this->body .= "  br i1 $test, label %dispatch.value.$id, label %$default\ndispatch.value.$id:\n";
		$extract = $type->supports_coalescing() ? 'scpp_llvm_coalesced_' : 'scpp_llvm_extract_';
		return $this->call($extract . $storage, 'ptr', ['ptr %frame', "ptr $address"]);
	}

	/** Dispatch the prepared subject to case labels and retire its temporary storage. */
	private function switch_statement(ast_switch_statement $statement, string $mark): void
	{
		$source_type = $statement->subject->type_def();
		$type = $source_type->dispatch_label_type();
		$text = $type === type_string::instance() || Llvm_Records::string_enum($type);
		$enum = Llvm_Records::integer_enum($type);
		$width = self::dispatch_width($type);
		$id = $this->next++;
		$subject = $this->value($statement->subject);
		if ($statement->arms === []) return;
		$end = "switch.end.$id";
		$default = $end;
		foreach ($statement->arms as $index => $arm) if ($arm->condition === null) $default = "case.$id.$index";
		$only_default = count($statement->arms) === 1 && $statement->arms[0]->condition === null;
		if (!$only_default) $subject = $this->dispatch_payload($source_type, $subject, $default, $id);
		$cases = [];
		foreach ($statement->arms as $index => $arm) {
			$label = "case.$id.$index";
			if ($arm->condition === null) continue;
			if ($text) {
				$test = $this->text_case($type, $subject, $arm->condition);
				$next = "switch.test.$id.$index";
				$this->body .= "  br i1 $test, label %$label, label %$next\n$next:\n";
			} else {
				$value = $enum ? $this->inputs->value($arm->condition) : $arm->condition->constant();
				if (!is_int($value)) throw new \RuntimeException('Expected LLVM integer case');
				$cases[] = "$width $value, label %$label";
			}
		}
		if ($text || $only_default) $this->body .= "  br label %$default\n";
		else {
			$number = $this->scalar_load($width, $subject);
			$this->body .= "  switch $width $number, label %$default [ " . implode(' ', $cases) . " ]\n";
		}
		$this->loops[spl_object_id($statement)] = [$mark, $end, $end];
		foreach ($statement->arms as $index => $arm) {
			$this->body .= "case.$id.$index:\n";
			$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", 'i32 0']);
			if (!$this->block($arm->body->statements)) {
				$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", 'i32 0']);
				$next = isset($statement->arms[$index + 1]) ? "case.$id." . ($index + 1) : $end;
				$this->body .= "  br label %$next\n";
			}
		}
		unset($this->loops[spl_object_id($statement)]);
		$this->body .= "$end:\n";
	}

	/** Dispatch a settled match and evaluate only the selected result. */
	private function match_value(ast_match_expression $match): string
	{
		$mark = $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']);
		$id = $this->next++;
		$source_type = $match->subject->type_def();
		$type = $source_type->dispatch_label_type();
		$conditional = ast_match_expression::is_condition_subject($match->subject);
		$subject = $conditional ? null : $this->value($match->subject);
		$default = null;
		foreach ($match->arms as $index => $arm) {
			if ($arm->labels === []) $default = $index;
		}
		$only_default = count($match->arms) === 1 && $default !== null;
		if (!$only_default && $subject !== null) $subject = $this->dispatch_payload($source_type, $subject, "arm.$id.$default", $id);
		if ($only_default) $this->body .= "  br label %arm.$id.$default\n";
		elseif ($subject !== null && ($type->constant_dispatch() === constant_dispatch::integer_switch || Llvm_Records::integer_enum($type))) {
			$width = self::dispatch_width($type);
			$cases = [];
			foreach ($match->arms as $index => $arm) {
				foreach ($arm->labels as $label) {
					$case = Llvm_Records::integer_enum($type) ? $this->inputs->value($label) : $label->constant();
					if (!is_int($case)) throw new \RuntimeException('Expected an integer match label');
					$cases[] = "$width $case, label %arm.$id.$index";
				}
			}
			$number = $this->scalar_load($width, $subject);
			$this->body .= "  switch $width $number, label %arm.$id.$default [ " . implode(' ', $cases) . " ]\n";
		} else {
			if (!$conditional && $type !== type_string::instance() && !Llvm_Records::string_enum($type)) throw new \RuntimeException('Unsupported LLVM match subject');
			foreach ($match->arms as $index => $arm) {
				foreach ($arm->labels as $position => $label) {
					$test = $conditional ? $this->truth($label) : $this->text_case($type, $subject, $label);
					if ($conditional) $this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", 'i32 0']);
					$next = "match.next.$id.$index.$position";
					$this->body .= "  br i1 $test, label %arm.$id.$index, label %$next\n$next:\n";
				}
			}
			$this->body .= "  br label %arm.$id.$default\n";
		}
		$results = [];
		foreach ($match->arms as $index => $arm) {
			$this->body .= "arm.$id.$index:\n";
			if (!$conditional) $this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", 'i32 0']);
			if ($arm->result instanceof ast_throw_expression) {
				$this->raise($arm->result);
				continue;
			}
			$result = $this->value($arm->result);
			$type = $match->type_def();
			$direct_return = $match->parent instanceof ast_return_statement && !$this->region && !$this->lambda_body && $this->async_result === null;
			if ($direct_return && $this->returning_owner === $type && $type instanceof record_type_definition && !self::fresh_record($arm->result)) {
				if (!$this->elide_record_local) $result = $this->record_return_operand($arm->result, $result);
			} elseif ($direct_return && ($type instanceof vector_type_definition || $type instanceof hash_type_definition || $type instanceof owned_callable_type)) {
				$result = $this->collection_result($arm->result, $result);
			} else {
				$result = $this->selection_result($type, $arm->result, $result);
			}
			$exit = "arm.end.$id.$index";
			$this->body .= "  br label %$exit\n$exit:\n  br label %match.end.$id\n";
			$results[] = "[$result, %$exit]";
		}
		$this->body .= "match.end.$id:\n  %matched$id = phi ptr " . implode(', ', $results) . "\n";
		return "%matched$id";
	}

	/** Emit the test, body and update blocks with their prepared control-transfer targets. */
	private function loop(ast_tested_loop|ast_for_statement $loop, string $mark): void
	{
		$id = $this->next++;
		$condition = "test.$id";
		$body = "loop.$id";
		$end = "done.$id";
		$next = $condition;
		$exhausted = $loop instanceof ast_while_else_statement ? "exhausted.$id" : $end;
		if ($loop instanceof ast_for_statement) {
			$this->block($loop->initializers);
			$mark = $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']);
			$next = "update.$id";
		}
		$first = $loop instanceof ast_do_while_statement ? $body : $condition;
		$this->body .= "  br label %$first\n$condition:\n";
		if ($loop instanceof ast_for_statement) {
			$test = 'true';
			$last = array_key_last($loop->conditions);
			foreach ($loop->conditions as $index => $expression) {
				if ($index === $last) $test = $this->truth($expression);
				else $this->value($expression);
			}
			$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", 'i32 0']);
		} elseif (self::cleanup_mode() !== 0) {
			// Entry and every loop transfer restore this mark. Plain integer tests add no slots.
			$test = $this->truth($loop->condition, $mark);
		} else {
			$test = $this->truth($loop->condition);
			$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", 'i32 0']);
		}
		$this->body .= "  br i1 $test, label %$body, label %$exhausted\n$body:\n";
		$this->loops[spl_object_id($loop)] = [$mark, $next, $end];
		if (!$this->block($loop->body->statements)) {
			$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", 'i32 0']);
			$this->body .= "  br label %$next\n";
		}
		unset($this->loops[spl_object_id($loop)]);
		if ($loop instanceof ast_for_statement) {
			$this->body .= "$next:\n";
			$this->block($loop->updates);
			$this->body .= "  br label %$condition\n";
		}
		if ($loop instanceof ast_while_else_statement) {
			$this->body .= "$exhausted:\n";
			if (!$this->block($loop->otherwise->statements)) $this->body .= "  br label %$end\n";
		}
		$this->body .= "$end:\n";
	}

	/** Each arm has a lexical scope. Release its locals at the enclosing statement mark on fallthrough. */
	private function branch(ast_if_statement $statement, string $mark): void
	{
		$id = $this->next++;
		$end = "end.$id";
		$scope = $this->locals;
		foreach ($statement->arms as $index => $arm) {
			$this->locals = $scope;
			$next = "next.$id.$index";
			if ($arm->condition !== null) {
				$test = $this->truth($arm->condition, $mark);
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
		if (str_contains($symbol, '__of__') && preg_match('/^scpp_llvm_(.+?)_(nested_slots|nested_hash_(?:int64|uint32|string|shared_key))__of__(\w+)$/D', $symbol, $parts)) {
			[, $operation, $storage, $child] = $parts;
			$native = "scpp_llvm_{$operation}_$storage";
			if (in_array($operation, ['push', 'push_take', 'set', 'set_take', 'insert_literal', 'insert_literal_take', 'resize', 'filled'], true)) {
				$descriptor = 'scpp_llvm_nested_type_' . $child;
				$this->declarations[$descriptor] = "@$descriptor = external constant { ptr, ptr, ptr, ptr }\n";
				$arguments[] = "ptr @$descriptor";
				$native .= '_with_type';
			}
			$slot = $this->call($native, $result, $arguments);
			if (in_array($operation, ['get', 'lookup', 'current', 'iteration_slot', 'nested_slot'], true)) {
				return $this->call('scpp_llvm_nested_child_address', 'ptr', ["ptr $slot"]);
			}
			return $slot;
		}
		$attributes = '';
		if (($symbol === 'scpp_llvm_mark' || $symbol === 'scpp_llvm_release') && ($mode = self::cleanup_mode()) !== 0) {
			if ($symbol === 'scpp_llvm_mark') $attributes = ' nounwind willreturn memory(argmem: read)';
			if ($arguments[0] === 'ptr %frame' && ($symbol === 'scpp_llvm_mark' || $arguments[2] === 'i32 0')) {
				$prior = $this->frame_tail();
				if ($prior !== null) {
					[$saved, $released] = $prior;
					if ($symbol === 'scpp_llvm_mark' && !$released && $mode === 2) return $saved;
					if ($symbol === 'scpp_llvm_release' && $arguments[1] === "i64 $saved" && (!$released || $mode === 2)) return '';
				}
			}
		}
		$types = array_map(static fn(string $arg): string => explode(' ', $arg, 2)[0], $arguments);
		$this->declarations[$symbol] = "declare $result @$symbol(" . implode(', ', $types) . ")$attributes\n";
		$value = $result === 'void' ? '' : '%v' . $this->next++;
		$prefix = $value === '' ? '' : "$value = ";
		$this->body .= "  {$prefix}call $result @$symbol(" . implode(', ', $arguments) . ")\n";
		return $value;
	}

	/**
	 * Inspect a bounded suffix of the current block. Body swaps, inserted argument markers,
	 * labels, unknown instructions and all other calls are barriers. Only scalar SSA operations
	 * and stores to our own integer allocas can intervene. A release proves an upper bound,
	 * never an exact depth for a subsequent mark.
	 * @return array{string,bool}|null
	 */
	private function frame_tail(): ?array
	{
		$tail = substr($this->body, -384);
		if (!preg_match('~(?:^|\n)  (?:(%v\d+) = call i64 @scpp_llvm_mark\(ptr %frame\)'
			. '|call void @scpp_llvm_release\(ptr %frame, i64 (%v\d+), i32 0\))\n'
			. '(?:  (?:%[\w.]+ = (?:load|add|sub|mul|icmp) [^\n]+'
			. '|store i64 [^,\n]+, ptr %scalar\.local\.\d+(?:, align \d+)?)\n)*\z~', $tail, $match)) return null;
		return isset($match[2]) ? [$match[2], true] : [$match[1], false];
	}

	/** Publish bytes in this module and return their private IR symbol. */
	private function byte_constant(string $bytes): string
	{
		$name = 'bytes.' . $this->next;
		$len = strlen($bytes);
		$hex = preg_replace('/../', '\\\\$0', bin2hex($bytes));
		$this->globals .= "@$name = private unnamed_addr constant [$len x i8] c\"$hex\"\n";
		return $name;
	}

	/** Emit length-delimited constant storage and either borrow its bytes or construct a runtime owner. */
	private function literal(string $bytes, bool $output = false): string
	{
		$name = $this->byte_constant($bytes);
		$len = strlen($bytes);
		if ($output) {
			++$this->next;
			return $this->call('scpp_llvm_echo_bytes', 'void', ["ptr @$name", "i64 $len"]);
		}
		return $this->call('scpp_llvm_literal_string', 'ptr', ['ptr %frame', "ptr @$name", "i64 $len"]);
	}

	private function fixed_slot(fixed_array_type $type, string $base, string $index): string
	{
		$width = $type->element instanceof fixed_array_type ? $type->element->bytes : 1;
		return $this->call('scpp_llvm_fixed_at', 'ptr', ["ptr $base", "i64 $index", "i64 $type->extent", "i64 $width"]);
	}

	private function fixed_store(type_definition $type, string $slot, string $value): void
	{
		$bytes = $type instanceof fixed_array_type ? $type->bytes : 1;
		$this->call('llvm.memmove.p0.p0.i64', 'void', ["ptr $slot", "ptr $value", "i64 $bytes", 'i1 false']);
	}

	private function copy(type_definition $type, string $operand): string
	{
		if ($type instanceof fixed_array_type) return $this->call('scpp_llvm_fixed_buffer', 'ptr', ['ptr %frame', "i64 $type->bytes", "ptr $operand"]);
		$operation = $type instanceof generator_type_definition || ($type instanceof integer_owner_type && $type->family === 'unique') ? 'take' : 'copy';
		return $this->call("scpp_llvm_{$operation}_" . Llvm_Records::storage($type), 'ptr', ['ptr %frame', "ptr $operand"]);
	}

	/** Emit a prepared field literal into the factory frame. @return array{string,string} Instructions and value address. */
	public function field_default(ast_instance_field $field): array
	{
		$outer = $this->body;
		$this->body = '';
		$value = $this->converted($field->initializer, $field->type_def(), $field->conversion);
		$instructions = $this->body;
		$this->body = $outer;
		return [$instructions, $value];
	}

	/** Apply the conversion selected by preparation before storing or passing a value. */
	private function converted(ast_expression $expression, type_definition $destination, int $code /** uint16 */, ?string $evaluated = null): string
	{
		if ($code === value_conversion::sentinel_carrier && ($source = $expression->type_def()) instanceof carrier_sentinel_type_definition) {
			return $this->call('scpp_llvm_' . $source->state . '_' . Llvm_Records::storage($destination), 'ptr', ['ptr %frame']);
		}
		if ($evaluated === null && $destination instanceof owned_callable_type && $expression instanceof ast_lambda_expression) {
			return $this->callable_value($expression, true);
		}
		$value = $evaluated ?? $this->value($expression);
		if ($destination instanceof record_type_definition && $destination::needs_assignment_snapshot($expression)) return $this->copy($destination, $value);
		if ($destination instanceof type_exception && $expression->type_def() instanceof shared_record_type_definition
			&& $expression->type_def()->payload->exception_descendant()) {
			return $this->call('scpp_llvm_exception_view', 'ptr', ['ptr %frame', "ptr $value"]);
		}
		if ($code === value_conversion::identity) return $value;
		if ($code === value_conversion::forwarded_error) {
			if ($expression->type_def() instanceof shared_record_type_definition) {
				$value = $this->call('scpp_llvm_exception_view', 'ptr', ['ptr %frame', "ptr $value"]);
			}
			return $this->call('scpp_llvm_forward_' . Llvm_Records::storage($destination), 'ptr', ['ptr %frame', "ptr $value"]);
		}
		if ($destination instanceof record_result_type_definition && ($code & value_conversion::WRAP) !== 0) {
			$by_value = (int)($destination->payload_type instanceof record_type_definition);
			return $this->call('scpp_llvm_wrap_record_result', 'ptr', ['ptr %frame', "ptr $value", "i32 $by_value"]);
		}
		if ($code === value_conversion::export_record) {
			$walk = $this->encoding_walk($expression->type_def());
			return $this->call('scpp_llvm_export_' . Llvm_String_Abi::type_id($destination), 'ptr', ['ptr %frame', "ptr $value", "ptr @$walk"]);
		}
		if ($destination instanceof callback_view_type && Llvm_Records::callable($expression->type_def())) return $value;
		if (Llvm_Records::representation($destination) instanceof shared_record_type_definition) {
			if ($code === value_conversion::empty_owner) return $this->call('scpp_llvm_empty_class_record', 'ptr', ['ptr %frame']);
			if (in_array($code, [value_conversion::owner_view, value_conversion::intersection_base, value_conversion::intersection_capability, value_conversion::guarded_intersection], true)) return $value;
			if ($code === value_conversion::require_owner || $code === value_conversion::require_owner_view) return $this->call('scpp_llvm_require_class_record', 'ptr', ["ptr $value"]);
		}
		if ($destination instanceof weak_record_type_definition && $expression->type_def() instanceof weak_record_type_definition
			&& $code === value_conversion::owner_view) return $value;
		if ($code === value_conversion::decimal_literal) {
			$integer = (int)constant_dispatch::string_label_bytes($expression);
			return $this->call('scpp_llvm_literal_int', 'ptr', ['ptr %frame', "i64 $integer"]);
		}
		return $this->convert_slot($expression->type_def(), $destination, $code, $value);
	}

	/** Convert an already evaluated slot using the code selected in preparation. */
	private function convert_slot(type_definition $source, type_definition $destination, int $code /** uint16 */, string $value): string
	{
		if ($code === value_conversion::identity) return $value;
		if ($source instanceof record_result_type_definition && $destination === $source->payload_type) {
			return $this->call('scpp_llvm_extract_record_result', 'ptr', ['ptr %frame', "ptr $value"]);
		}
		$name = Llvm_String_Abi::conversion(Llvm_Records::representation($source), Llvm_Records::representation($destination), $code);
		return $this->call($name, 'ptr', ['ptr %frame', "ptr $value"]);
	}

	/** Snapshot the scalar before the following operand can assign to its source. */
	private function scalar_load(string $ir, string $address): string
	{
		$name = '%scalar' . $this->next++;
		$this->body .= "  $name = load $ir, ptr $address, align 1\n";
		return $name;
	}

	private function numeric_result(type_definition $execution, binary_operator $operator, string $ir, string $left, string $rhs): string
	{
		$name = 'scpp_llvm_numeric_' . Llvm_String_Abi::type_id($execution) . '_' . $operator->name;
		return $this->call($name, 'ptr', ['ptr %frame', "$ir $left", "$ir $rhs"]);
	}

	/** Read and write the target once. An expression consumes the old or the new scalar. */
	private function update_number(string $slot, type_definition $type, ast_update_statement $update, bool $result = false): string
	{
		if (Llvm_String_Abi::numeric_ir($type) === null) {
			$symbol = 'scpp_llvm_update_' . Llvm_Records::storage($type) . '_' . $update->operator->name;
			if ($result) $symbol .= $update->postfix ? '_post' : '_pre';
			return $this->call($symbol, $result ? 'ptr' : 'void', $result ? ['ptr %frame', "ptr $slot"] : ["ptr $slot"]);
		}
		$id = $this->next++;
		$float = $type === type_float64::instance();
		$ir = $float ? 'double' : 'i64';
		$operation = ($float ? 'f' : '') . ($update->operator === update_operator::increment ? 'add' : 'sub');
		$one = $float ? '1.0' : '1';
		$this->body .= "  %prior$id = load $ir, ptr $slot, align 1\n  %updated$id = $operation $ir %prior$id, $one\n  store $ir %updated$id, ptr $slot, align 1\n";
		if (!$result) return '';
		$value = $update->postfix ? "%prior$id" : "%updated$id";
		return $this->call($float ? 'scpp_llvm_literal_float' : 'scpp_llvm_literal_int', 'ptr', ['ptr %frame', "$ir $value"]);
	}

	/** The caller selects the writable operand once, before evaluating the right side. */
	private function assign(ast_assignment_statement $statement, type_definition $type, string $slot): void
	{
		if (str_starts_with($slot, '%scalar.local.') && $statement->operator === null
			&& $statement->conversion() === value_conversion::identity && $statement->value->type_def() === type_int64::instance()) {
			$value = $this->integer_operand($statement->value);
			$this->body .= "  store i64 $value, ptr $slot\n";
			return;
		}
		if ($type instanceof boxed_type_definition && $statement->operator !== null && $type->supports_compound($statement->operator)) {
			$left = $this->copy($type, $slot);
			$right = $this->converted($statement->value, $type, $statement->conversion());
			$name = "scpp_llvm_boxed_{$statement->operator->name}_{$type->name}_{$type->name}";
			$result = $this->call($name, 'ptr', ['ptr %frame', "ptr $left", "ptr $right", 'i32 ' . $type->operator_mask($statement)]);
			$this->call('scpp_llvm_store_' . Llvm_Records::storage($type), 'void', ["ptr $slot", "ptr $result"]);
			return;
		}
		if ($type instanceof fixed_array_type && $statement->operator === null) {
			$this->fixed_store($type, $slot, $this->value($statement->value));
			return;
		}
		if ($statement->operator === binary_operator::coalesce && $type instanceof carrier_type_definition) {
			$id = $this->next++;
			$storage = Llvm_Records::storage($type);
			$present = $this->call("scpp_llvm_present_$storage", 'ptr', ['ptr %frame', "ptr $slot"]);
			$test = $this->slot_truth(type_bool::instance(), $present);
			$this->body .= "  br i1 $test, label %stored.$id, label %write.$id\nwrite.$id:\n";
			$value = $this->converted($statement->value, $type, $statement->conversion());
			$this->call("scpp_llvm_store_$storage", 'void', ["ptr $slot", "ptr $value"]);
			$this->body .= "  br label %stored.$id\nstored.$id:\n";
			return;
		}
		if ($statement->operator !== null && in_array($statement->operator, Llvm_String_Abi::numeric_operators(), true)) {
			$execution = $statement->execution_type();
			$ir = Llvm_String_Abi::numeric_ir($execution);
			if ($ir !== null || Llvm_String_Abi::small_scalar($execution)) {
				$left = $this->convert_slot($type, $execution, $statement->left_conversion(), $slot);
				if ($ir !== null) {
					$left = $this->scalar_load($ir, $left);
					$right = $this->scalar_load($ir, $this->converted($statement->value, $execution, $statement->conversion()));
					$value = $this->numeric_result($execution, $statement->operator, $ir, $left, $right);
				} else {
					$left = $this->copy($execution, $left);
					$right = $this->converted($statement->value, $execution, $statement->conversion());
					$symbol = 'scpp_llvm_numeric_' . Llvm_String_Abi::type_id($execution) . '_' . $statement->operator->name;
					$value = $this->call($symbol, 'ptr', ['ptr %frame', "ptr $left", "ptr $right"]);
				}
				$result = $execution->binary_result($statement->operator, $execution);
				$value = $this->convert_slot($result, $type, $statement->write_back(), $value);
				$this->call('scpp_llvm_store_' . Llvm_Records::storage($type), 'void', ["ptr $slot", "ptr $value"]);
				return;
			}
		}
		if ($type === type_string::instance() && in_array($statement->operator, [binary_operator::add, binary_operator::concatenate], true)
			&& !$statement->value instanceof ast_name_expression && !$statement->value instanceof ast_string_expression) {
			$old = $this->copy($type, $slot);
			$right = $this->converted($statement->value, $type, $statement->conversion());
			$this->call('scpp_llvm_append_string', 'void', ["ptr $old", "ptr $right"]);
			$this->call('scpp_llvm_store_string', 'void', ["ptr $slot", "ptr $old"]);
			return;
		}
		$value = $this->converted($statement->value, $type, $statement->conversion());
		if ($type instanceof record_type_definition && $statement->local_def() instanceof ast_writable_element) {
			$element = $statement->local_def();
			if ($statement->value instanceof ast_name_expression && $statement->value->refers_to($element)) return;
			// The collection setter takes an independent record; hash set forwards it once more.
			if (!self::fresh_record($statement->value) && !$type::needs_assignment_snapshot($statement->value)) $value = $this->copy($type, $value);
			if ($element->parent->source_value->type_def() instanceof hash_type_definition) {
				$value = $this->call('scpp_llvm_stage_inline_record', 'ptr', ['ptr %frame', "ptr $value"]);
			}
			$this->call('scpp_llvm_assign_move_inline_record', 'void', ["ptr $slot", "ptr $value"]);
			return;
		}
		$name = match ($statement->operator) {
			null => self::store_operation($type, $statement->value),
			binary_operator::concatenate, binary_operator::add => $type === type_string::instance()
				? 'scpp_llvm_append_string' : throw new \RuntimeException('Expected string compound assignment'),
			default => throw new \RuntimeException('Unsupported LLVM string compound assignment'),
		};
		$this->call($name, 'void', ["ptr $slot", "ptr $value"]);
	}

	/** Save each key before RHS effects, then resolve the writable chain from the retained storage root. */
	private function boxed_write(ast_index_assignment|ast_append_statement|ast_field_assignment $statement): void
	{
		if ($statement instanceof ast_index_assignment && $statement->source()->flavor === flavor::python) {
			$type = $statement->receiver->type_def();
			$item = $this->copy($type, $this->converted($statement->value, $type, $statement->conversion()));
			$receiver = $this->value($statement->receiver);
			if ($type->mutates_referenced_value()) $receiver = $this->copy($type, $receiver);
			$key = $this->value($statement->index);
			$symbol = 'scpp_llvm_python_set_' . Llvm_Records::storage($type) . '_' . Llvm_String_Abi::type_id($statement->index->type_def());
			$this->call($symbol, 'void', ["ptr $receiver", "ptr $key", "ptr $item"]);
			return;
		}
		$field = $statement instanceof ast_field_assignment;
		$row = $field ? $statement->target->receiver : $statement->receiver;
		$type = $row->type_def();
		$leaf = $field ? $statement->target->field : ($statement instanceof ast_index_assignment ? $statement->index : null);
		[$root, $keys, $last] = $this->boxed_keys($row, $leaf);
		$item = $this->converted($statement->value, $type->write_type(), $field ? $statement->conversion : $statement->conversion());
		$item = $this->copy($type->write_type(), $item);
		$this->store_boxed_path($type, $root, $keys, $last, $item);
	}

	/** @return array{string,array,?array} Stable root, intermediate keys and final key, in evaluation order. */
	private function boxed_keys(ast_expression $row, ast_expression|string|null $leaf): array
	{
		$family = Llvm_Records::storage($row->type_def());
		$path = [];
		while ($row instanceof ast_index_expression || ($row instanceof ast_field_expression && $row->is_dynamic_key())) {
			$path[] = $row instanceof ast_index_expression ? $row->index : $row->field;
			$row = $row->receiver;
		}
		$root = $this->value($row);
		$path = array_reverse($path);
		if ($leaf !== null) $path[] = $leaf;
		$keys = [];
		foreach ($path as $key) {
			$key_type = is_string($key) ? type_string::instance() : $key->type_def();
			$saved = is_string($key) ? $this->literal($key) : $this->copy($key_type, $this->value($key));
			$keys[] = [$family . '_' . Llvm_String_Abi::type_id($key_type), $saved];
		}
		$last = $leaf === null ? null : array_pop($keys);
		return [$root, $keys, $last];
	}

	/** @param array $keys Saved key type and slot pairs. @return array{string,array} Current leaf container and parent chain. */
	private function boxed_parent(string $family, string $root, array $keys): array
	{
		$receiver = $root;
		$parents = [];
		if ($keys !== []) $this->call("scpp_llvm_check_container_$family", 'void', ["ptr $root"]);
		foreach ($keys as [$id, $key]) {
			$child = $this->call("scpp_llvm_require_entry_$id", 'ptr', ['ptr %frame', "ptr $receiver", "ptr $key"]);
			$this->call("scpp_llvm_check_container_$family", 'void', ["ptr $child"]);
			$parents[] = [$id, $receiver, $key, $child];
			$receiver = $child;
		}
		return [$receiver, $parents];
	}

	/** Resolve the destination again after RHS effects, then write changed mixed children back to the root.
	 * @param array $keys Saved intermediate keys.
	 * @param array|null $last Final key or append.
	 */
	private function store_boxed_path(boxed_type_definition $type, string $root, array $keys, ?array $last, string $item, bool $require = false): void
	{
		$family = Llvm_Records::storage($type);
		[$receiver, $parents] = $this->boxed_parent($family, $root, $keys);
		if ($require) $this->call('scpp_llvm_require_entry_' . $last[0], 'ptr', ['ptr %frame', "ptr $receiver", 'ptr ' . $last[1]]);
		if ($last === null) $this->call("scpp_llvm_push_$family", 'void', ["ptr $receiver", "ptr $item"]);
		else $this->call('scpp_llvm_set_' . $last[0], 'void', ["ptr $receiver", 'ptr ' . $last[1], "ptr $item"]);
		if (!$type->mutates_referenced_value()) {
			foreach (array_reverse($parents) as [$id, $parent, $key, $child]) {
				$this->call("scpp_llvm_set_$id", 'void', ["ptr $parent", "ptr $key", "ptr $child"]);
			}
		}
	}

	/** Read before the RHS, recheck after it, and publish only a completed boxed assignment. */
	private function boxed_mutation(ast_index_compound|ast_property_compound|ast_index_update|ast_property_update $statement): void
	{
		$target = $statement->target;
		$type = $target->receiver->type_def();
		[$root, $keys, $last] = $this->boxed_keys($target->receiver, $target instanceof ast_index_expression ? $target->index : $target->field);
		[$parent] = $this->boxed_parent(Llvm_Records::storage($type), $root, $keys);
		$args = ['ptr %frame', "ptr $parent", 'ptr ' . $last[1]];
		if ($statement->operator === binary_operator::coalesce) {
			$present = $this->call('scpp_llvm_entry_' . $last[0], 'ptr', $args);
			$test = $this->slot_truth(type_bool::instance(), $present);
			$id = $this->next++;
			$this->body .= "  br i1 $test, label %stored.$id, label %write.$id\nwrite.$id:\n";
			$item = $this->converted($statement->value, $type, $statement->conversion());
			$this->store_boxed_path($type, $root, $keys, $last, $item);
			$this->body .= "  br label %stored.$id\nstored.$id:\n";
			return;
		}
		$item = $this->call('scpp_llvm_require_entry_' . $last[0], 'ptr', $args);
		if ($statement instanceof ast_update_statement) $this->update_number($item, $type, $statement);
		else $this->assign($statement, $type, $item);
		$this->store_boxed_path($type, $root, $keys, $last, $item, true);
	}

	/** Evaluate a typed collection root and its intermediate keys in written order. @return array{string,list<array{string,string}>} */
	private function typed_path(ast_expression $row): array
	{
		$path = [];
		while ($row instanceof ast_index_expression) {
			$path[] = $row;
			$row = $row->receiver;
		}
		$root = $this->value($row);
		$keys = [];
		foreach (array_reverse($path) as $step) {
			$keys[] = [Llvm_Records::storage($step->receiver->type_def()), $this->copy($step->index->type_def(), $this->value($step->index))];
		}
		return [$root, $keys];
	}

	/** Resolve the current leaf after all key effects; never hold an intermediate slot across the fallback. @param list<array{string,string}> $keys */
	private function typed_parent(string $root, array $keys): string
	{
		foreach ($keys as [$storage, $key]) {
			$root = $this->call("scpp_llvm_nested_slot_$storage", 'ptr', ["ptr $root", "ptr $key"]);
		}
		return $root;
	}

	/** A missing hash key can be inserted. A vector index must pass its bounds check before evaluating the fallback. */
	private function conditional_entry(ast_index_compound $statement): void
	{
		$target = $statement->target;
		$type = $target->receiver->type_def();
		$storage = Llvm_Records::storage($type);
		[$root, $keys] = $this->typed_path($target->receiver);
		$key = $this->copy($target->index->type_def(), $this->value($target->index));
		$receiver = $this->typed_parent($root, $keys);
		$args = ['ptr %frame', "ptr $receiver", "ptr $key"];
		if (Llvm_Records::collection($type) === null) {
			$present = $this->call("scpp_llvm_entry_$storage", 'ptr', $args);
		} elseif ($type instanceof hash_type_definition) {
			$op = $type->probes_stored_owner() ? 'isset' : 'has';
			$present = $this->call("scpp_llvm_{$op}_$storage", 'ptr', $args);
		} else {
			$slot = $this->call("scpp_llvm_iteration_slot_$storage", 'ptr', ["ptr $receiver", "ptr $key"]);
			$element = $type->write_type();
			if (!$element instanceof presence_test_type && !($element instanceof shared_record_type_definition && !$element->required)) return;
			$present = $this->call('scpp_llvm_present_' . Llvm_Records::storage($element), 'ptr', ['ptr %frame', "ptr $slot"]);
		}
		$test = $this->slot_truth(type_bool::instance(), $present);
		$id = $this->next++;
		$this->body .= "  br i1 $test, label %stored.$id, label %write.$id\nwrite.$id:\n";
		$value = $this->converted($statement->value, $type->write_type(), $statement->conversion());
		$destination = $this->typed_parent($root, $keys);
		$op = self::collection_set_operation($type->write_type(), $statement->value);
		$this->call("scpp_llvm_{$op}_$storage", 'void', ["ptr $destination", "ptr $key", "ptr $value"]);
		$this->body .= "  br label %stored.$id\nstored.$id:\n";
	}

	/** Read once, compute the result, and resolve the destination again after any RHS effects. */
	private function typed_mutation(ast_index_compound|ast_index_update $statement): void
	{
		$target = $statement->target;
		$type = $target->receiver->type_def();
		$storage = Llvm_Records::storage($type);
		[$root, $keys] = $this->typed_path($target->receiver);
		$key = $this->copy($target->index->type_def(), $this->value($target->index));
		$receiver = $this->typed_parent($root, $keys);
		$item = $this->call("scpp_llvm_get_$storage", 'ptr', ['ptr %frame', "ptr $receiver", "ptr $key"]);
		if ($statement instanceof ast_index_update) {
			$this->update_number($item, $target->type_def(), $statement);
		} else {
			$this->assign($statement, $target->type_def(), $item);
			$receiver = $this->typed_parent($root, $keys);
			// Replacement must still find a hash key deleted during RHS evaluation.
			if ($type instanceof hash_type_definition) $this->call("scpp_llvm_get_$storage", 'ptr', ['ptr %frame', "ptr $receiver", "ptr $key"]);
		}
		$this->call("scpp_llvm_set_$storage", 'void', ["ptr $receiver", "ptr $key", "ptr $item"]);
	}

	/** Emit local and output effects while the native scope owns the current statement's values. */
	private function statement(ast_statement $statement, string $mark): void
	{
		if ($statement instanceof ast_local_declaration) {
			$value = $this->converted($statement->initializer, $statement->type_def(), $statement->initialization());
			$type = $statement->type_def();
			// The constructed value can follow its argument temporaries into the surviving local slot.
			$initializer = $statement->initializer;
			if (($type instanceof vector_type_definition || $type instanceof hash_type_definition) && self::fresh_collection($initializer)) {
				$value = $this->call('scpp_llvm_take_' . Llvm_Records::storage($type), 'ptr', ['ptr %frame', "ptr $value"]);
			} elseif ($type instanceof record_type_definition && self::fresh_record($initializer)) {
				$value = $this->call('scpp_llvm_take_inline_record', 'ptr', ['ptr %frame', "ptr $value"]);
			} elseif (($type instanceof lambda_type_definition && $initializer instanceof ast_lambda_expression)
				|| ($type instanceof owned_callable_type && self::fresh_callable($initializer))) {
				$value = $this->call('scpp_llvm_take_callable', 'ptr', ['ptr %frame', "ptr $value"]);
			} elseif (!$type instanceof position_index_type) {
				$value = $this->copy($type, $value);
			}
			$this->locals[spl_object_id($statement)] = $value;
		}
		elseif (($statement instanceof ast_index_compound || $statement instanceof ast_index_update
			|| (($statement instanceof ast_property_compound || $statement instanceof ast_property_update) && $statement->target instanceof ast_field_expression && $statement->target->is_dynamic_key()))
			&& $statement->target->receiver->type_def() instanceof boxed_type_definition) {
			$this->boxed_mutation($statement);
		}
		elseif ($statement instanceof ast_property_compound
			&& ($statement->target instanceof ast_name_expression || $statement->target->key_write_root === null)) {
			$this->assign($statement, $statement->target->type_def(), $this->value($statement->target));
		}
		elseif ($statement instanceof ast_index_compound && $statement->operator === binary_operator::coalesce
			&& ($statement->target->receiver->type_def() instanceof hash_type_definition || $statement->target->receiver->type_def() instanceof vector_type_definition)) {
			$this->conditional_entry($statement);
		}
		elseif (($statement instanceof ast_index_compound || $statement instanceof ast_index_update)
			&& ($statement->target->receiver->type_def() instanceof hash_type_definition || $statement->target->receiver->type_def() instanceof vector_type_definition)) {
			$this->typed_mutation($statement);
		}
		elseif ($statement instanceof ast_assignment_statement && !$statement instanceof ast_property_compound && !$statement instanceof ast_index_compound) {
			$local = $statement->local_def();
			$this->assign($statement, $local->type_def(), $this->local_address($local));
		}
		elseif ($statement instanceof ast_reset_statement) {
			$local = $statement->local_def();
			$type = $local->type_def();
			$storage = Llvm_Records::storage($type);
			$slot = $this->local_address($local);
			if ($type instanceof record_handle_definition || Llvm_Records::collection($type) !== null) {
				$empty = $this->call("scpp_llvm_empty_$storage", 'ptr', ['ptr %frame']);
				$this->call("scpp_llvm_store_$storage", 'void', ["ptr $slot", "ptr $empty"]);
			} else $this->call("scpp_llvm_reset_$storage", 'void', ["ptr $slot"]);
		}
		elseif ((($statement instanceof ast_index_assignment || $statement instanceof ast_append_statement) && $statement->receiver->type_def() instanceof boxed_type_definition)
			|| ($statement instanceof ast_field_assignment && $statement->target instanceof ast_field_expression && $statement->target->is_dynamic_key())) {
			$this->boxed_write($statement);
		}
		elseif ($statement instanceof ast_index_assignment && ($type = $statement->receiver->type_def()) instanceof segment_type) {
			$slot = $this->segment_slot($statement->receiver, $statement->index);
			$item = $this->converted($statement->value, $type->element, $statement->conversion());
			$this->call('scpp_llvm_store_' . Llvm_Records::storage($type->element), 'void', ["ptr $slot", "ptr $item"]);
		}
		elseif ($statement instanceof ast_index_assignment && ($type = $statement->receiver->type_def()) instanceof fixed_array_type) {
			$base = $this->value($statement->receiver);
			$key = $this->scalar_load('i64', $this->value($statement->index));
			$slot = $this->fixed_slot($type, $base, $key);
			$item = $this->converted($statement->value, $type->element, $statement->conversion());
			$this->fixed_store($type->element, $slot, $item);
		}
		elseif ($statement instanceof ast_field_assignment) {
			$type = $statement->target->type_def();
			// An ordinary assignment through a named receiver selects its current payload after the nonsuspending RHS.
			$late = $statement->target instanceof ast_field_expression && $statement->target->receiver instanceof ast_name_expression
				&& !$statement->value->suspends && !$statement->retain_selected_owner;
			if (!$late) $slot = $this->value($statement->target);
			$value = $this->converted($statement->value, $type, $statement->conversion);
			if ($late) $slot = $this->value($statement->target);
			$this->call(self::store_operation($type, $statement->value), 'void', ["ptr $slot", "ptr $value"]);
		}
		elseif ($statement instanceof ast_property_update
			&& ($statement->target instanceof ast_name_expression || $statement->target->key_write_root === null)) {
			$this->update_number($this->value($statement->target), $statement->target->type_def(), $statement);
		}
		elseif (get_class($statement) === ast_update_statement::class && ($local = $statement->local_def()) !== null) {
			$this->update_number($this->local_address($local), $local->type_def(), $statement);
		}
		elseif ($statement instanceof ast_index_update && $statement->target->type_def() === type_int64::instance()) {
			$target = $statement->target;
			$storage = Llvm_Records::storage($target->receiver->type_def());
			$receiver = $this->value($target->receiver);
			$key = $this->value($target->index);
			$prior = $this->call("scpp_llvm_get_$storage", 'ptr', ['ptr %frame', "ptr $receiver", "ptr $key"]);
			$this->update_number($prior, type_int64::instance(), $statement);
			$this->call("scpp_llvm_set_$storage", 'void', ["ptr $receiver", "ptr $key", "ptr $prior"]);
		}
		elseif (($statement instanceof ast_append_statement || $statement instanceof ast_index_assignment)
			&& ($statement->receiver->type_def() instanceof hash_type_definition || $statement->receiver->type_def() instanceof vector_type_definition)) {
			$type = $statement->receiver->type_def();
			[$root, $keys] = $statement->prepared_root === null ? [$this->value($statement->receiver), []] : $this->typed_path($statement->receiver);
			$args = [];
			$op = 'push';
			if ($statement instanceof ast_append_statement) $op = self::collection_push_operation($type, $statement->value);
			if ($statement instanceof ast_index_assignment) {
				$key = $statement->index;
				$args[] = 'ptr ' . $this->copy($key->type_def(), $this->value($key));
				$op = self::collection_set_operation($type->write_type(), $statement->value);
			}
			$args[] = 'ptr ' . $this->converted($statement->value, $type->write_type(), $statement->conversion());
			array_unshift($args, 'ptr ' . $this->typed_parent($root, $keys));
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
				// Printing consumes a snapshot. Do not expose the loop slot to the opaque print ABI.
				if (str_starts_with($value, '%scalar.local.') && !isset($statement->formatters[$i])) {
					$integer = $this->scalar_load('i64', $value);
					$value = $this->call('scpp_llvm_literal_int', 'ptr', ['ptr %frame', "i64 $integer"]);
				}
				if (isset($statement->formatters[$i])) {
					$formatter = $statement->formatters[$i];
					$value = $this->formatted($formatter, $expression, $value);
					$type = $formatter->return_type_def();
				}
				$this->call('scpp_llvm_print_' . Llvm_String_Abi::type_id($type), 'void', ["ptr $value"]);
				// Each output operand ends its full expression before the next operand is evaluated.
				if ($i !== array_key_last($statement->values)) $this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", 'i32 0']);
			}
		}
		elseif ($statement instanceof ast_take_statement || $statement instanceof ast_call_statement || $statement instanceof ast_discard_statement) {
			$this->value($statement->value);
		}
		else throw new \RuntimeException('Unsupported LLVM string statement: ' . $statement::class);
	}

	/** Use the formatter selected by preparation, including virtual source Stringable methods. */
	private function formatted(runtime_function|ast_function_declaration $formatter, ast_expression $site, string $address): string
	{
		$type = $site->type_def();
		if ($type instanceof carrier_type_definition) {
			$address = $this->converted($site, $type->payload_type, value_conversion::EXTRACT | value_conversion::identity, $address);
		}
		if ($formatter instanceof runtime_function) return $this->runtime_call($formatter, [$address]);
		$target = Llvm_Unit::symbol($formatter);
		if ($formatter->parent->kind !== record_kind::interface_type && $formatter->has_virtual_dispatch()) $target .= '_dispatch';
		$owner = $this->call('scpp_llvm_copy_class_record', 'ptr', ['ptr %frame', "ptr $address"]);
		return $this->call($target, 'ptr', ['ptr %frame', "ptr $owner"]);
	}

	/** @param string[] $operands Native addresses in signature order, including a member receiver. */
	private function runtime_call(runtime_function $binding, array $operands /** list<string> */): string
	{
		if ($binding instanceof borrowed_slot_function) {
			$tags = '';
			foreach (array_slice($binding->parameters, 2) as $type) {
				$tags .= match ($type) {
					type_int64::instance() => 'i', type_float64::instance() => 'd', type_string::instance() => 's',
					default => 'm',
				};
			}
			$count = strlen($tags);
			$label = 'db.bind.' . $this->next++;
			$this->globals .= "@$label = private constant [$count x i8] c\"$tags\"\n";
			$slots = $this->argument_array(array_slice($operands, 2));
			return $this->call('scpp_llvm_db_bind', 'ptr', ['ptr %frame', 'ptr ' . $operands[0], 'ptr ' . $operands[1], "ptr @$label", "ptr $slots", "i64 $count"]);
		}
		if ($binding->receiver_method && $binding->parameters[0] instanceof weak_record_type_definition && $binding->name() === 'is_empty') {
			return $this->call('scpp_llvm_weak_record_is_empty', 'ptr', ['ptr %frame', 'ptr ' . $operands[0]]);
		}
		if ($binding->name() === 'vector_filled' && ($result = $binding->return_type_def()) instanceof vector_type_definition
			&& ($storage = Llvm_Records::collection($result)) !== null) {
			return $this->call("scpp_llvm_filled_$storage", 'ptr', ['ptr %frame', 'ptr ' . $operands[0], 'ptr ' . $operands[1]]);
		}
		if ($binding->receiver_method && $binding->parameters[0] instanceof vector_type_definition
			&& ($storage = Llvm_Records::collection($binding->parameters[0])) !== null
			&& in_array($binding->name(), ['capacity', 'reserve', 'compact', 'clear', 'has', 'resize', 'remove'], true)) {
			$name = 'scpp_llvm_' . $binding->name() . '_' . $storage;
			$args = ['ptr %frame', 'ptr ' . $operands[0]];
			foreach (array_slice($operands, 1) as $operand) $args[] = 'ptr ' . $operand;
			if ($binding->name() === 'compact' && count($operands) === 1) $args[] = 'ptr null';
			return $this->call($name, $binding->return_type_def() instanceof type_void ? 'void' : 'ptr', $args);
		}
		if ($binding->receiver_method && $binding->name() === 'reserve' && $binding->parameters[0] instanceof hash_type_definition
			&& ($storage = Llvm_Records::collection($binding->parameters[0])) !== null) {
			return $this->call("scpp_llvm_reserve_$storage", 'void', ['ptr ' . $operands[0], 'ptr ' . $operands[1]]);
		}
		if ($binding->receiver_method && $binding->name() === 'clear' && $binding->parameters[0] instanceof hash_type_definition
			&& ($storage = Llvm_Records::collection($binding->parameters[0])) !== null) {
			return $this->call("scpp_llvm_clear_$storage", 'void', ['ptr ' . $operands[0]]);
		}
		if ($binding->receiver_method && $binding->parameters[0] instanceof hash_type_definition
			&& ($storage = Llvm_Records::collection($binding->parameters[0])) !== null
			&& in_array($binding->name(), ['has', 'remove', 'hash_get_or_null', 'hash_contains'], true)) {
			$operation = match ($binding->name()) {
				'hash_get_or_null' => 'get_or_null', 'hash_contains' => 'has', default => $binding->name(),
			};
			return $this->call('scpp_llvm_' . $operation . '_' . $storage, 'ptr',
				['ptr %frame', 'ptr ' . $operands[0], 'ptr ' . $operands[1]]);
		}
		if ($binding instanceof regex_callback_function) {
			$args = ['ptr %frame'];
			foreach (array_pad($operands, $binding->table ? 5 : 6, 'null') as $operand) $args[] = 'ptr ' . $operand;
			return $this->call(Llvm_String_Abi::symbol($binding, count($binding->parameters)), 'ptr', $args);
		}
		$name = $binding->llvm_frame_symbol ?? Llvm_String_Abi::symbol($binding, count($operands));
		if ($binding->llvm_frame_symbol === null && !isset(Llvm_String_Abi::RESOURCE_PROVIDERS[$binding->required_module ?? ''])
			&& !Llvm_String_Abi::admits($name)) throw new \RuntimeException('Unsupported LLVM runtime call: ' . $binding->name());
		$args = ['ptr %frame'];
		foreach ($operands as $operand) $args[] = 'ptr ' . $operand;
		return $this->call($name, $binding->return_type_def() instanceof type_void ? 'void' : 'ptr', $args);
	}

	/** A later argument can modify an earlier value. Mutable-reference arguments keep their prepared slot address. */
	private function invocation(ast_call_expression $call, runtime_function $binding): string
	{
		$operands = [];
		$inputs = $call->runtime_operands();
		// Converted method arguments are staged after the selected receiver.
		$staged_method = $binding->receiver_method && ($call->has_runtime_conversions() || $call instanceof ast_named_call);
		$mark = $staged_method ? $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']) : null;
		foreach ($inputs as $i => $expression) {
			$slot = $call instanceof ast_named_call ? $call->named->slots[$i] : $i;
			$type = $binding->parameters[$slot];
			$read_field = $slot === 0 && $binding->receiver_method && $binding->name() === 'has'
				&& $type instanceof hash_type_definition && Llvm_Records::collection($type) !== null && count($inputs) === 2
				&& $call->conversion($i) === value_conversion::identity && self::simple_key($inputs[1]);
			$final_borrow = $i === array_key_last($inputs) && $type instanceof record_type_definition && $binding->is_const_reference($slot);
			// A hash strategy index borrows its proven-stable ID buffer for its entire lexical scope.
			$index_borrow = $slot === 0 && $binding->return_type_def() instanceof position_index_type && $inputs[1]->constant() === 0;
			$borrow = $index_borrow || $final_borrow || $binding->is_reference($slot) || ($slot === 0 && $binding->receiver_method);
			$projected = !$borrow && count($inputs) > 1 && (!$binding->receiver_method || $staged_method)
				&& self::temporary_projection($expression);
			$input_mark = $projected ? $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']) : null;
			if ($expression === $call->receiver && $type instanceof runtime_handle_type && ($carrier = $expression->member_borrow) !== null) {
				$value = $this->call('scpp_llvm_extract_' . Llvm_Records::storage($carrier), 'ptr', ['ptr %frame', 'ptr ' . $this->value($expression)]);
			} else $value = $read_field ? $this->value($expression, true) : $this->converted($expression, $type, $call->conversion($i));
			$operands[$slot] = $borrow ? $value : $this->copy($type, $value);
			if ($input_mark !== null) $this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $input_mark", 'i32 1']);
		}
		ksort($operands);
		$result = $this->runtime_call($binding, $operands);
		if ($mark !== null) {
			$keep = $binding->return_type_def() instanceof type_void ? 0 : 1;
			$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", "i32 $keep"]);
		}
		return $result;
	}

	/** Emit one case table for a unit that performs a name or checked lookup. */
	private function enum_lookup(ast_enum_declaration $enum): string
	{
		$type = $enum->definition;
		$name = 'scpp_enum_lookup_' . bin2hex($enum->symbol_key());
		if (isset($this->enum_lookups[$name])) return $name;
		$this->enum_lookups[$name] = true;
		$outer = $this->body;
		$this->body = '';
		$integer = Llvm_Records::integer_enum($type);
		if ($integer) $number = $this->scalar_load('i64', '%input');
		foreach (array_values($enum->cases) as $i => $case) {
			$this->inputs->cases[$enum->symbol_key() . '::' . $case->short_name] = $integer ? $case->initializer->integer() : bin2hex($case->initializer->bytes());
			if ($integer) {
				$test = "%match$i";
				$this->body .= "  $test = icmp eq i64 $number, " . $case->initializer->integer() . "\n";
			} else {
				$key = $this->literal($case->initializer->bytes());
				$equal = $this->call('scpp_llvm_str_equal', 'ptr', ['ptr %frame', 'ptr %input', "ptr $key"]);
				$test = $this->slot_truth(type_bool::instance(), $equal);
			}
			$this->body .= "  br i1 $test, label %case.$i, label %next.$i\ncase.$i:\n  br i1 %want_name, label %name.$i, label %valid\nname.$i:\n";
			$text = $this->literal($case->short_name);
			$this->body .= "  ret ptr $text\nnext.$i:\n";
		}
		$this->globals .= "define internal ptr @$name(ptr %frame, ptr %input, i1 %want_name) {\n{$this->body}  ret ptr null\nvalid:\n  ret ptr %input\n}\n";
		$this->body = $outer;
		return $name;
	}

	/** Dispatch a backed enum helper to its nominal lookup or backing conversion. */
	private function enum_operation(enum_type_definition $type, string $operation, string $input): string
	{
		if ($operation === 'enum_value') {
			if ($type->backing() === Llvm_Records::representation($type)) return $input;
			return $this->convert_slot(type_int64::instance(), $type->backing(), value_conversion::integer_proven, $input);
		}
		$symbol = $this->enum_lookup($type->declaration);
		$lookup = $this->call($symbol, 'ptr', ['ptr %frame', "ptr $input", $operation === 'enum_name' ? 'i1 true' : 'i1 false']);
		$id = $this->next++;
		$this->body .= "  %found$id = icmp ne ptr $lookup, null\n  br i1 %found$id, label %valid.$id, label %invalid.$id\ninvalid.$id:\n";
		if ($operation !== 'enum_try_from_value') {
			$this->call('scpp_llvm_invalid_enum', 'void', []);
			$this->body .= "  unreachable\nvalid.$id:\n";
			return $lookup;
		}
		$empty = $this->call('scpp_llvm_default_' . Llvm_Records::storage($type->nullable), 'ptr', ['ptr %frame']);
		$this->body .= "  br label %enum.end.$id\nvalid.$id:\n";
		$wrapped = $this->convert_slot($type, $type->nullable, value_conversion::WRAP | value_conversion::identity, $lookup);
		$this->body .= "  br label %enum.end.$id\nenum.end.$id:\n  %enum$id = phi ptr [$empty, %invalid.$id], [$wrapped, %valid.$id]\n";
		return "%enum$id";
	}

	/** Direct integer globals keep their existing ABI. Nontrivial storage is initialized once per process. @param array<string,bool> $defined */
	public function global_storage(ast_global_declaration $global, array &$defined): string
	{
		$slot = Llvm_Records::static_slot($global);
		$type = $global->type_def();
		$init = $global->initializer;
		if ($type === type_int64::instance()) {
			$value = $init === null ? 0 : $type->evaluate_constant($global->initialization(), $init);
			if (!is_int($value)) throw new \RuntimeException('Expected an LLVM integer global initializer');
			$defined[$slot] = true;
			return "@$slot = global i64 $value\n";
		}
		$defined[$slot . '_address'] = true;
		$this->body = '';
		$this->locals = [];
		$storage = Llvm_Records::storage($type);
		if ($init !== null) $value = $this->converted($init, $type, $global->initialization());
		elseif ($type instanceof record_handle_definition || $type instanceof owned_callable_type || $type instanceof vector_type_definition || $type instanceof hash_type_definition) {
			$value = $this->call("scpp_llvm_empty_$storage", 'ptr', ['ptr %frame']);
		} else $value = $this->call("scpp_llvm_default_$storage", 'ptr', ['ptr %frame']);
		$this->declarations['scpp_llvm_static_slot'] = "declare ptr @scpp_llvm_static_slot(ptr, ptr)\n";
		return "@{$slot}_cache = private global ptr null\n"
			. "define internal ptr @{$slot}_init(ptr %frame) {\n{$this->body}  ret ptr $value\n}\n"
			. "define ptr @{$slot}_address() {\n  %slot = call ptr @scpp_llvm_static_slot(ptr @{$slot}_cache, ptr @{$slot}_init)\n  ret ptr %slot\n}\n";
	}

	/** Embedded value fields call the declaring module for their complete default construction. */
	public function default_record(record_type_definition $type, string $symbol): string
	{
		$this->body = '';
		$this->locals = [];
		$value = $this->construct($type, null);
		return "define ptr @$symbol(ptr %frame) {\n$this->body  ret ptr $value\n}\n";
	}

	/** Evaluate constructor inputs before allocating and initializing the record. */
	private function construct(record_type_definition $type, ast_construction_expression|ast_call_expression|null $site): string
	{
		$constructor = $type->constructor();
		if ($constructor === null && ($site?->arguments ?? []) !== []) throw new \RuntimeException('Unsupported LLVM record construction arguments');
		$records = [];
		foreach ($constructor?->parameters ?? [] as $slot => $parameter) {
			if ($parameter->mode === passing_mode::value && $parameter->type_def() instanceof record_type_definition) $records[] = $slot;
		}
		$ordered = $records !== [] && count($constructor->parameters) > 1;
		$mark = $ordered ? $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']) : null;
		$args = $constructor === null ? [] : $this->declared_arguments($constructor, $site);
		if ($records !== [] && $site?->type_def() instanceof shared_record_type_definition) {
			// The allocation factory forwards value parameters through the allocation
			// constructor into the payload. A direct call keeps its outer parameter.
			$mark ??= $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']);
			$steps = $type->exception_descendant() ? 3 : 2;
			for ($step = 0; $step < $steps; ++$step) {
				foreach ($records as $slot) {
					$args[$slot] = 'ptr ' . $this->call('scpp_llvm_stage_inline_record', 'ptr', ['ptr %frame', $args[$slot]]);
				}
			}
		}
		$record = $this->call(Llvm_Records::symbol($type), 'ptr', ['ptr %frame']);
		if ($type->exception_descendant() && $site !== null) {
			$source = $site->source();
			$file = $this->literal($source->logical_path ?? $source->path);
			$line = $source->location($site->byte_start())['line'];
			$this->call('scpp_llvm_exception_record_site', 'void', ["ptr $record", "i64 $line", "ptr $file"]);
		}
		if ($constructor !== null) $this->initialize_constructed($type, $args, $record);
		return $this->finish_construction($mark, $record);
	}

	/** Written fields are evaluated and snapshotted before omitted defaults. */
	private function data_record(record_type_definition $type, ast_data_construction $site): string
	{
		if ($type->constructor() !== null) return $this->construct($type, $site);
		$parameters = $type->declaration->data_constructor->parameters;
		$records = [];
		if (count($parameters) > 1) {
			foreach ($parameters as $slot => $field) {
				if ($field->type_def() instanceof record_type_definition) $records[] = $slot;
			}
		}
		$scope = $records === [] ? null : $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']);
		$args = [];
		foreach ($site->arguments as $position => $expression) {
			$slot = $site->named->slots[$position];
			$field = $parameters[$slot]->type_def();
			$mark = count($parameters) > 1 && self::temporary_projection($expression)
				? $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']) : null;
			$value = $this->converted($expression, $field, $site->conversion($position));
			$args[$slot] = 'ptr ' . $this->value_argument($field, $expression, $value, true);
			if ($mark !== null) $this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", 'i32 1']);
		}
		foreach ($parameters as $slot => $field) {
			if (isset($args[$slot])) continue;
			$args[$slot] = 'ptr ' . $this->data_field_default($field);
		}
		foreach ($records as $slot) {
			$args[$slot] = 'ptr ' . $this->call('scpp_llvm_stage_inline_record', 'ptr', ['ptr %frame', $args[$slot]]);
		}
		ksort($args);
		array_unshift($args, 'ptr %frame');
		$record = $this->call(Llvm_Records::symbol($type) . '_data', 'ptr', $args);
		return $this->finish_construction($scope, $record);
	}

	/** Field initialization may allocate after the result. Transfer its handle before retiring inputs. */
	private function finish_construction(?string $mark, string $record): string
	{
		if ($mark === null) return $record;
		$result = $this->call('scpp_llvm_take_inline_record', 'ptr', ['ptr %frame', "ptr $record"]);
		$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", 'i32 1']);
		return $result;
	}

	/** Materialize an omitted data field after all explicit inputs have been evaluated. */
	private function data_field_default(ast_instance_field $field): string
	{
		$storage = $field->type_def();
		if ($field->initializer !== null) return $this->converted($field->initializer, $storage, $field->conversion);
		if ($storage instanceof record_type_definition) return $this->construct($storage, null);
		$op = $storage instanceof record_handle_definition || $storage instanceof vector_type_definition
			|| $storage instanceof hash_type_definition || $storage instanceof owned_callable_type || $storage instanceof type_exception ? 'empty' : 'default';
		return $this->call("scpp_llvm_{$op}_" . Llvm_Records::storage($storage), 'ptr', ['ptr %frame']);
	}

	/** Evaluate fixed arguments in written order, fill omitted defaults, then materialize the tail.
	 * @return string[] */
	private function declared_arguments(ast_function_declaration $function, ast_construction_expression|ast_call_expression|null $site, ?int $staged_input /** uint32|null */ = null): array
	{
		$args = [];
		$staged = [];
		$tail = ($site->unpacked ?? false) ? null : $function->variadic_slot();
		foreach ($site?->arguments ?? [] as $position => $expression) {
			if ($tail !== null && $position >= $tail) break;
			$slot = $site->named->slots[$position] ?? $position;
			$parameter = $function->parameters[$slot];
			// A terminal scalar can run during native parameter initialization unless it evaluates a record.
			if ($staged !== [] && $tail === null && $parameter->mode === passing_mode::value
				&& $parameter->type_def()->cpp_trivial_value() && !$expression->suspends
				&& !self::later_value_argument($function, $site, $position)) {
				// Operand lowering can prepend entry-block allocas. Keep the insertion point
				// inside the live body so those allocas stay outside loops.
				$marker = "; pending record inputs " . $this->next++ . "\n";
				$this->body .= $marker;
				$outer = $this->argument_touches_record;
				$this->argument_touches_record = false;
				try {
					$args[$slot] = $this->user_argument($parameter, $expression, $site->conversion($position));
				} finally {
					$touches = $this->argument_touches_record;
					$this->argument_touches_record = $outer === null ? null : $outer || $touches;
				}
				$body = $this->body;
				$this->body = '';
				if (!$touches) $this->move_record_arguments($staged, $args, $slot);
				$this->body = str_replace($marker, $this->body, $body);
				continue;
			}
			$direct = ($parameter->type_def() instanceof record_type_definition && self::direct_record_input($function, $site, $position))
				|| (self::shared_value($parameter->type_def()) && !$function->is_async
					&& !$function->return_type_def() instanceof generator_type_definition);
			// In a staged call, even the final projection finishes before entering the callee.
			$type = $parameter->type_def();
			$input_mark = $slot === $staged_input || ($parameter->mode === passing_mode::value
				&& !$type instanceof segment_type && self::temporary_projection($expression)
				&& !self::direct_record_input($function, $site, $position))
				? $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']) : null;
			if (!$direct && $parameter->mode === passing_mode::value && $type instanceof record_type_definition
				&& $type === $expression->type_def()) {
				$input = $this->converted($expression, $type, $site->conversion($position));
				$staged[$slot] = self::fresh_record($expression) ? $input : $this->copy($type, $input);
				$args[$slot] = 'ptr ' . $staged[$slot];
			} else $args[$slot] = $this->user_argument($parameter, $expression, $site->conversion($position), $direct);
			if ($input_mark !== null) {
				$keep = Llvm_Unit::register_int($parameter) ? 0 : 1;
				$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $input_mark", "i32 $keep"]);
			}
		}
		foreach ($function->parameters as $slot => $parameter) {
			if ($slot === $tail) $args[$slot] = 'ptr ' . $this->variadic_pack($parameter->type_def(), $site, $slot);
			elseif (!isset($args[$slot])) $args[$slot] = $this->user_argument($parameter, $parameter->default_value, $parameter->default_conversion());
		}
		$this->move_record_arguments($staged, $args);
		ksort($args);
		return $args;
	}

	/** Initialize native record parameters in declaration order.
	 * @param array<int,string> $staged Value slots, removed as each is consumed.
	 * @param array<int,string> $args Native operands indexed by parameter position.
	 */
	private function move_record_arguments(array &$staged, array &$args, ?int $before /** uint32|null */ = null): void
	{
		ksort($staged);
		foreach ($staged as $slot => $input) {
			if ($before !== null && $slot >= $before) break;
			$args[$slot] = 'ptr ' . $this->call('scpp_llvm_stage_inline_record', 'ptr', ['ptr %frame', "ptr $input"]);
			unset($staged[$slot]);
		}
	}

	/** Append each converted tail element immediately so later arguments can modify earlier source slots. */
	private function variadic_pack(type_definition $type, ast_construction_expression|ast_call_expression|null $site, int $start): string
	{
		$storage = Llvm_Records::storage($type);
		$pack = $this->call("scpp_llvm_empty_$storage", 'ptr', ['ptr %frame']);
		for ($i = $start; $i < count($site?->arguments ?? []); ++$i) {
			$expression = $site->arguments[$i];
			// Each append finishes before evaluation of the next variadic operand.
			$mark = $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']);
			$item = $this->converted($expression, $type->write_type(), $site->conversion($i));
			$operation = self::collection_push_operation($type, $expression);
			$this->call("scpp_llvm_{$operation}_$storage", 'void', ["ptr $pack", "ptr $item"]);
			$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", 'i32 0']);
		}
		return $pack;
	}

	/** Call the selected constructor and register inherited cleanup phases. @param string[] $args */
	private function initialize_constructed(record_type_definition $type, array $args, string $record): void
	{
		$constructor = $type->constructor();
		$args[] = "ptr $record";
		$this->call(Llvm_Unit::symbol($constructor), 'void', $args);
		$inherited = [];
		for (; $type !== $constructor->parent->definition; $type = $type->base()) $inherited[] = $type;
		foreach (array_reverse($inherited) as $child) {
			$this->call(Llvm_Records::symbol($child) . '_fields', 'void', ['ptr %frame', "ptr $record"]);
		}
	}

	private function raise(ast_throw_expression $throw): void
	{
		$exception = $this->converted($throw->operand, type_registry::exception(), $throw->conversion);
		$this->call('scpp_llvm_throw', 'void', ["ptr $exception"]);
		$this->body .= "  unreachable\n";
	}

	/** A by-value parameter consumes fresh record or collection storage, or a snapshot of the caller's value. */
	private function value_argument(type_definition $type, ast_expression $argument, string $address, bool $direct = false): string
	{
		if ($direct && self::shared_value($type) && self::fresh_shared($argument)) return $address;
		if ($type instanceof owned_callable_type && self::fresh_callable($argument)) return $address;
		if ($direct && $type instanceof record_type_definition && $argument->type_def() === $type && self::fresh_record($argument)) return $address;
		if (($type instanceof vector_type_definition || $type instanceof hash_type_definition) && self::fresh_collection($argument)) return $address;
		return $this->copy($type, $address);
	}

	/** Evaluate a supplied argument or its settled default into the provider's ABI. */
	private function user_argument(ast_parameter_declaration $parameter, ast_expression $argument, int $conversion /** uint16 */, bool $direct = false): string
	{
		$type = $parameter->type_def();
		if (Llvm_Unit::register_int($parameter) && $argument instanceof ast_integer_expression && $conversion === value_conversion::identity) {
			return 'i64 ' . $argument->integer();
		}
		$operand = $this->converted($argument, $type, $conversion);
		if (Llvm_Unit::register_int($parameter)) return 'i64 ' . $this->scalar_load('i64', $operand);
		if ($parameter->mode !== passing_mode::value || $type instanceof segment_type) return "ptr $operand";
		if (!$direct && $type instanceof record_type_definition && $argument->type_def() === $type && self::fresh_record($argument)) {
			return 'ptr ' . $this->call('scpp_llvm_stage_inline_record', 'ptr', ['ptr %frame', "ptr $operand"]);
		}
		return 'ptr ' . $this->value_argument($type, $argument, $operand, $direct);
	}

	/** Evaluate the receiver once and keep it alive across the selected member run. */
	private function nullsafe(ast_nullsafe_member $selection): string
	{
		$source = $selection->guarded_member->receiver;
		$owner = $source->type_def();
		if (!$owner instanceof shared_record_type_definition && !$owner instanceof nullable_enum_type_definition) throw new \RuntimeException('Unsupported LLVM nullsafe receiver: ' . $owner->name);
		$receiver = $this->copy($owner, $this->value($source));
		$present = $owner instanceof nullable_enum_type_definition
			? $this->slot_truth(type_bool::instance(), $this->call('scpp_llvm_present_' . Llvm_Records::storage($owner), 'ptr', ['ptr %frame', "ptr $receiver"]))
			: $this->slot_truth($owner, $receiver);
		$id = $this->next++;
		$this->body .= "  br i1 $present, label %member.$id, label %empty.$id\nmember.$id:\n";
		$outer = $this->guarded_receiver;
		$saved = $this->guarded_slot;
		$this->guarded_receiver = $source;
		$this->guarded_slot = $receiver;
		$type = $selection->type_def();
		try {
			if ($owner instanceof nullable_enum_type_definition) {
				$this->guarded_slot = $this->convert_slot($owner, $owner->payload_type, value_conversion::EXTRACT | value_conversion::identity, $receiver);
			}
			if ($selection->enum_property !== null) {
				$selected = $this->enum_operation($owner->payload_type, $selection->enum_property->name, $this->guarded_slot);
			} else $selected = $this->value($selection->operand);
			if (!$type instanceof type_void) $selected = $this->converted($selection->operand, $type, $selection->conversion, $selected);
			if ($type instanceof shared_record_type_definition) $selected = $this->selection_result($type, $selection->operand, $selected);
		} finally {
			$this->guarded_receiver = $outer;
			$this->guarded_slot = $saved;
		}
		$this->body .= "  br label %member.end.$id\nmember.end.$id:\n  br label %guard.end.$id\nempty.$id:\n";
		if (!$type instanceof type_void) {
			$empty = $type instanceof shared_record_type_definition || $type instanceof owned_callable_type ? 'empty' : 'default';
			$absent = $this->call('scpp_llvm_' . $empty . '_' . Llvm_Records::storage($type), 'ptr', ['ptr %frame']);
		}
		$this->body .= "  br label %guard.end.$id\nguard.end.$id:\n";
		if ($type instanceof type_void) return '';
		$this->body .= "  %guarded$id = phi ptr [$selected, %member.end.$id], [$absent, %empty.$id]\n";
		return "%guarded$id";
	}

	/** A chain local owns its snapshot after the receiver that produced the operand is retired. */
	private function chain_operand(ast_expression $operand): string
	{
		if ($operand instanceof ast_integer_expression || $operand instanceof ast_float_expression
			|| $operand instanceof ast_keyword_expression) return $this->value($operand);
		$mark = $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']);
		$result = $this->copy($operand->type_def(), $this->value($operand));
		$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", 'i32 1']);
		return $result;
	}

	/** Snapshot adjacent operands once and branch before starting the next comparison. */
	private function comparison_chain(ast_comparison_chain $chain): string
	{
		$id = $this->next++;
		$scope = $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']);
		$left = $this->chain_operand($chain->links[0]->left);
		$last = array_key_last($chain->links);
		foreach ($chain->links as $i => $link) {
			$right = $i === $last && $link->operator->membership() && !$chain->suspends
				? $this->value($link->right) : $this->chain_operand($link->right);
			$outer = $this->comparison_slots;
			$this->comparison_slots = [spl_object_id($link->left) => $left, spl_object_id($link->right) => $right] + $outer;
			try {
				$test = $this->truth($link);
			} finally {
				$this->comparison_slots = $outer;
			}
			$this->body .= "  br i1 $test, label %chain.$id.$i, label %chain.false.$id\nchain.$id.$i:\n";
			$left = $right;
		}
		$this->body .= "  br label %chain.end.$id\nchain.false.$id:\n  br label %chain.end.$id\nchain.end.$id:\n"
			. "  %chain$id = phi i32 [1, %chain.$id.$last], [0, %chain.false.$id]\n";
		$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $scope", 'i32 0']);
		return $this->call('scpp_llvm_literal_bool', 'ptr', ['ptr %frame', "i32 %chain$id"]);
	}

	/** Capture every slot before evaluating its successor, including repeated reads of a rebound local. */
	private function python_tuple(ast_tuple_expression $tuple, boxed_type_definition $type): string
	{
		$n = count($tuple->elements);
		$id = Llvm_Records::storage($type);
		$items = $n === 0 ? 'null' : $this->call("scpp_llvm_tuple_slots_$id", 'ptr', ['ptr %frame', "i64 $n"]);
		foreach ($tuple->elements as $i => $element) {
			$value = $this->converted($element, $type, $tuple->element_conversion($i));
			$this->call("scpp_llvm_tuple_push_$id", 'void', ["ptr $items", "ptr $value"]);
		}
		return $this->call("scpp_llvm_python_tuple_$id", 'ptr', ['ptr %frame', "ptr $items"]);
	}

	/** A static expression qualifier finishes before arguments, property reads or writes begin. */
	private function discard_qualifier(ast_expression $receiver): void
	{
		$mark = $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']);
		$this->value($receiver);
		$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", 'i32 0']);
	}

	/** Return a slot unless the caller supplies a register sink and receives a native i64 there. */
	private function value(ast_expression $value, bool $read_field = false, ?string &$register = null): string
	{
		if ($this->argument_touches_record === false) {
			$type = $value->type_def();
			$this->argument_touches_record = $type instanceof record_handle_definition || $type instanceof record_type_definition;
		}
		if ($value instanceof ast_take_expression) return $this->take_result($value);
		if ($this->comparison_slots !== [] && isset($this->comparison_slots[$key = spl_object_id($value)])) return $this->comparison_slots[$key];
		if ($value instanceof ast_call_expression && $value->mt_operation === 'mt_join') return $this->joined_jobs($value);
		if ($value instanceof ast_index_expression && $value->receiver->type_def() instanceof segment_type) return $this->segment_slot($value->receiver, $value->index);
		if ($value instanceof ast_await_expression) return $this->await_call($value->operand, $value->suspends);
		if ($value instanceof ast_call_expression && ($producer = $value->blocking_producer()) !== null) return $this->await_call($producer, false);
		if ($value instanceof ast_comparison_chain) return $this->comparison_chain($value);
		if ($value === $this->guarded_receiver) return $this->guarded_slot;
		if ($value instanceof ast_qualified_data) $this->discard_qualifier($value->receiver);
		if ($value instanceof ast_nullsafe_member) return $this->nullsafe($value);
		if (($value instanceof ast_struct_default || $value instanceof ast_collection_expression) && ($type = $value->type_def()) instanceof fixed_array_type) {
			$buffer = $this->call('scpp_llvm_fixed_buffer', 'ptr', ['ptr %frame', "i64 $type->bytes", 'ptr null']);
			foreach ($value->elements ?? [] as $i => $element) {
				$slot = $this->fixed_slot($type, $buffer, (string)$i);
				$item = $this->converted($element, $type->element, $value->element_conversion($i));
				$this->fixed_store($type->element, $slot, $item);
			}
			return $buffer;
		}
		if ($value instanceof ast_index_expression && ($type = $value->receiver->type_def()) instanceof fixed_array_type) {
			$base = $this->value($value->receiver);
			return $this->fixed_slot($type, $base, $this->scalar_load('i64', $this->value($value->index)));
		}
		if ($value instanceof ast_name_expression && Llvm_Records::string_enum($value->type_def()) && $value->local_binding() === null) {
			return $this->literal($this->inputs->bytes($value));
		}
		if ($value instanceof ast_name_expression && Llvm_Records::integer_enum($value->type_def()) && $value->local_binding() === null) {
			return $this->call('scpp_llvm_literal_int', 'ptr', ['ptr %frame', 'i64 ' . $this->inputs->value($value)]);
		}
		if ($value instanceof ast_unary_expression && $value->type_def() === $value->operand->type_def()
			&& Llvm_String_Abi::small_scalar($type = $value->type_def()) && $type !== type_bool::instance()) {
			$operand = $this->value($value->operand);
			if ($value->operator === unary_operator::positive) return $operand;
			$symbol = 'scpp_llvm_unary_' . Llvm_Records::storage($type) . '_' . $value->operator->name;
			return $this->call($symbol, 'ptr', ['ptr %frame', "ptr $operand"]);
		}
		if ($value instanceof ast_unary_expression && $value->type_def() === $value->operand->type_def()
			&& ($ir = Llvm_String_Abi::numeric_ir($value->type_def())) !== null) {
			$address = $this->value($value->operand);
			if ($value->operator === unary_operator::positive) return $address;
			$operand = $this->scalar_load($ir, $address);
			$name = '%unary' . $this->next++;
			$operation = match ($value->operator) {
				unary_operator::negative => $ir === 'double' ? "fneg double $operand" : "sub i64 0, $operand",
				unary_operator::bit_not => "xor i64 $operand, -1",
				default => throw new \RuntimeException('Unsupported LLVM numeric unary operation'),
			};
			$this->body .= "  $name = $operation\n";
			return $this->call($ir === 'double' ? 'scpp_llvm_literal_float' : 'scpp_llvm_literal_int', 'ptr', ['ptr %frame', "$ir $name"]);
		}
		if ($value instanceof ast_new_expression && ($type = $value->type_def()) instanceof runtime_handle_type) {
			$factory = runtime_functions::resolve($value->source()->flavor->name . ':new:' . $type->name);
			if ($factory instanceof runtime_function) {
				$args = [];
				foreach ($value->arguments as $i => $argument) {
					$input = $factory->parameters[$i];
					$args[] = $this->copy($input, $this->converted($argument, $input, $value->conversion($i)));
				}
				return $this->runtime_call($factory, $args);
			}
		}
		if (($value instanceof ast_new_expression && $value->type_def() instanceof type_exception)
			|| ($value instanceof ast_call_expression && $value->runtime_binding() !== null && $value->runtime_binding() === type_registry::exception()?->factory)) {
			$message = $this->value($value->arguments[0]);
			$source = $value->source();
			$file = $this->literal($source->logical_path ?? $source->path);
			$line = $source->location($value->byte_start())['line'];
			return $this->call('scpp_llvm_exception_new', 'ptr', ['ptr %frame', "ptr $message", "i64 $line", "ptr $file"]);
		}
		if ($value instanceof ast_struct_default && $value->type_def() instanceof type_exception) {
			return $this->call('scpp_llvm_empty_' . Llvm_Records::storage($value->type_def()), 'ptr', ['ptr %frame']);
		}
		if ($value instanceof ast_callable_reference || $value instanceof ast_lambda_expression) return $this->callable_value($value);
		if ($value instanceof ast_call_expression && ($value->callable_binding() !== null || $value->qualifier === call_qualifier::stored_value)) {
			return $this->invoke_callable($value);
		}
		if ($value instanceof ast_struct_default && $value->type_def() instanceof owned_callable_type) {
			return $this->call('scpp_llvm_empty_callable', 'ptr', ['ptr %frame']);
		}
		if ($value instanceof ast_object_access_expression) {
			$key = 'null';
			if ($value->dynamic_check()) {
				$tag = Llvm_Records::symbol($value->target_type()->payload) . '_type';
				$this->declarations[$tag] = "@$tag = external constant i8\n";
				$key = "@$tag";
			}
			$receiver = $this->value($value->operand);
			return $this->call($value->test ? 'scpp_llvm_record_test' : 'scpp_llvm_record_cast', 'ptr', ['ptr %frame', "ptr $receiver", "ptr $key"]);
		}
		if ($value instanceof ast_this_expression) return '%self';
		if ($value instanceof ast_name_expression && ($location = $value->declaration()) instanceof php_source_path) {
			$this->inputs->uses_source_path = true;
			$path = $location->relative_path($value->source()->path, $this->inputs->source_root);
			$bytes = $this->byte_constant($path . "\0");
			return $this->call('scpp_llvm_source_path', 'ptr', ['ptr %frame', "ptr @$bytes"]);
		}
		if ($value instanceof ast_name_expression && ($constant = $value->declaration()) instanceof ast_constant_declaration) {
			if ($constant->type_def() === type_int64::instance() && is_int($integer = $constant->constant())) {
				return $this->call('scpp_llvm_literal_int', 'ptr', ['ptr %frame', "i64 $integer"]);
			}
			return $this->converted($constant->initializer, $constant->type_def(), $constant->initialization());
		}
		if ($value instanceof ast_interpolated_string) {
			$result = $this->literal('');
			foreach ($value->parts as $part) {
				if ($part instanceof ast_interpolation_text) $piece = $this->literal($part->bytes());
				elseif ($part->text_formatter !== null) $piece = $this->formatted($part->text_formatter, $part, $this->value($part));
				else $piece = $this->converted($part, type_string::instance(), $part->conversion());
				$this->call('scpp_llvm_append_string', 'void', ["ptr $result", "ptr $piece"]);
			}
			return $result;
		}
		if ($value instanceof ast_string_expression) return $this->literal($value->bytes());
		if ($value instanceof ast_name_expression && ($local = $value->local_binding()) !== null && isset($this->locals[spl_object_id($local)])) {
			$address = $this->local_address($local);
			$storage = $local->type_def();
			if ($value->type_def() === $storage) return $address;
			// A prepared arm or capability view uses the same allocation and dispatch table.
			if (($storage instanceof class_union_type_definition || $storage instanceof intersection_type_definition)
				&& $value->type_def() instanceof shared_record_type_definition) return $address;
			if ($storage instanceof carrier_type_definition && $storage->payload_type === $value->type_def()) {
				return $this->convert_slot($storage, $storage->payload_type, value_conversion::EXTRACT | value_conversion::identity, $address);
			}
			throw new \RuntimeException('Unsupported LLVM local narrowing: ' . $storage->name);
		}
		if ($value instanceof ast_struct_default && $value->type_def() instanceof shared_record_type_definition) {
			return $this->call('scpp_llvm_empty_class_record', 'ptr', ['ptr %frame']);
		}
		if (($value instanceof ast_struct_default || $value instanceof ast_new_expression || ($value instanceof ast_call_expression && $value->constructed_record() !== null))
			&& ($payload = Llvm_Records::payload($value->type_def())) !== null) {
			return $this->construct($payload, $value);
		}
		if ($value instanceof ast_name_expression && ($property = $value->declaration()) instanceof ast_global_declaration) {
			$slot = Llvm_Records::static_slot($property);
			if ($property->type_def() !== type_int64::instance()) return $this->call($slot . '_address', 'ptr', []);
			$this->declarations[$slot] = "@$slot = external global i64\n";
			return "@$slot";
		}
		if ($value instanceof ast_field_expression && $value->receiver->type_def() instanceof type_segment_range) {
			return $this->call('scpp_llvm_range_' . $value->field, 'ptr', ['ptr ' . $this->value($value->receiver)]);
		}
		if ($value instanceof ast_field_expression && ($native = $value->receiver->member_type()) instanceof runtime_field_type
			&& (Llvm_String_Abi::regex_capture($native) || (!$native instanceof type_json_parse_error && Llvm_String_Abi::provider($native) !== null))) {
			$slot = $this->value($value->receiver);
			if (($carrier = $value->receiver->member_borrow) !== null) {
				$extract = $carrier->supports_coalescing() ? 'scpp_llvm_coalesced_' : 'scpp_llvm_extract_';
				$slot = $this->call($extract . Llvm_Records::storage($carrier), 'ptr', ['ptr %frame', "ptr $slot"]);
			}
			if ($native instanceof runtime_handle_type) {
				$property = runtime_functions::resolve($value->source()->flavor->name . ':property:' . $native->name . ':' . $value->field);
				if ($property instanceof runtime_function) return $this->runtime_call($property, [$slot]);
			}
			$storage = Llvm_Records::storage($value->receiver->member_type());
			return $this->call("scpp_llvm_{$storage}_$value->field", 'ptr', ['ptr %frame', "ptr $slot"]);
		}
		if ($value instanceof ast_field_expression && $value->receiver->member_type() instanceof type_json_parse_error) {
			$slot = $this->value($value->receiver);
			if (($carrier = $value->receiver->member_borrow) !== null) {
				$slot = $this->call('scpp_llvm_coalesced_' . Llvm_Records::storage($carrier), 'ptr', ['ptr %frame', "ptr $slot"]);
			}
			return $this->call('scpp_llvm_json_error_' . $value->field, 'ptr', ['ptr %frame', "ptr $slot"]);
		}
		if ($value instanceof ast_field_expression && ($carrier = $value->receiver->member_borrow) instanceof record_result_type_definition) {
			$receiver = $this->value($value->receiver);
			$slot = $this->call('scpp_llvm_borrow_record_result', 'ptr', ['ptr %frame', "ptr $receiver"]);
			return $this->call(Llvm_Records::field(Llvm_Records::payload($carrier->payload_type), $value->field), 'ptr', ["ptr $slot"]);
		}
		if ($value instanceof ast_field_expression && ($payload = Llvm_Records::payload($value->receiver->type_def())) !== null) {
			$receiver = $this->value($value->receiver);
			// A field read on a writable traversal value uses the checked value copy.
			// Only the prepared immediate field assignment borrows the selected element.
			if ($value->receiver instanceof ast_name_expression && $value->receiver->type_def() instanceof record_type_definition
				&& ast_writable_element::origin($value->receiver->local_binding()) !== null
				&& !($value->parent instanceof ast_field_assignment && $value->parent->target === $value
					&& $value->parent->selected_record_element() !== null)) {
				$receiver = $this->copy($payload, $receiver);
			}
			if ($value->receiver->type_def() instanceof shared_record_type_definition
				&& !($read_field && $value->receiver instanceof ast_name_expression && $value->receiver->local_binding() !== null)) {
				$receiver = $this->copy($value->receiver->type_def(), $receiver);
			}
			return $this->call(Llvm_Records::field($payload, $value->field), 'ptr', ["ptr $receiver"]);
		}
		if ($value instanceof ast_struct_default && $value->type_def() instanceof integer_owner_type) {
			return $this->call('scpp_llvm_empty_' . Llvm_String_Abi::type_id($value->type_def()), 'ptr', ['ptr %frame']);
		}
		if ($value instanceof ast_key_comparison && $value->tests_key()) {
			$index = $value->left;
			$type = $index->receiver->type_def();
			$receiver = $this->value($index->receiver);
			if (!self::simple_key($index->index)) $receiver = $this->copy($type, $receiver);
			$key = $this->value($index->index);
			$symbol = 'scpp_llvm_has_key_' . Llvm_Records::storage($type) . '_' . Llvm_String_Abi::type_id($index->index->type_def());
			$present = $this->call($symbol, 'ptr', ['ptr %frame', "ptr $receiver", "ptr $key"]);
			if ($value->operator !== binary_operator::identical) return $present;
			return $this->call('scpp_llvm_not_' . Llvm_Records::storage(type_bool::instance()), 'ptr', ['ptr %frame', "ptr $present"]);
		}
		if ($value instanceof ast_binary_expression && $value->execution_type() instanceof shared_record_type_definition
			&& in_array($value->operator, [binary_operator::equal, binary_operator::identical, binary_operator::not_equal, binary_operator::not_identical], true)) {
			$pair = $value->left->type_def() instanceof shared_record_type_definition
				&& $value->right->type_def() instanceof shared_record_type_definition;
			$locals = $value->left instanceof ast_name_expression && $value->left->local_binding()?->type_def() === $value->left->type_def()
				&& $value->right instanceof ast_name_expression && $value->right->local_binding()?->type_def() === $value->right->type_def();
			$mark = $pair && !$locals ? $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']) : null;
			$args = ['ptr %frame'];
			foreach ([$value->left, $value->right] as $index => $expression) {
				if ($expression instanceof ast_keyword_expression && $expression->type_def() === type_null::instance()) {
					$args[] = 'ptr null';
					continue;
				}
				$address = $mark !== null ? $this->binary_operand($value, $index === 0, null, $expression->type_def()) : $this->value($expression);
				$args[] = $expression->type_def() instanceof shared_record_type_definition ? "ptr $address" : 'ptr null';
			}
			$args[] = 'i32 ' . (int)in_array($value->operator, [binary_operator::not_equal, binary_operator::not_identical], true);
			$result = $this->call('scpp_llvm_record_identity', 'ptr', $args);
			if ($mark !== null) $this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", 'i32 1']);
			return $result;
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
		if ($value instanceof ast_ownership_expression && $value->type_def() instanceof record_handle_definition) {
			$op = $value->lock ? 'lock' : 'weak';
			return $this->call("scpp_llvm_{$op}_record", 'ptr', ['ptr %frame', 'ptr ' . $this->value($value->operand)]);
		}
		if ($value instanceof ast_struct_default && $value->type_def() instanceof weak_record_type_definition) {
			return $this->call('scpp_llvm_empty_weak_record', 'ptr', ['ptr %frame']);
		}
		if ($value instanceof ast_ownership_expression && $value->type_def() instanceof integer_owner_type) {
			$op = $value->lock ? 'lock' : 'weak';
			$name = 'scpp_llvm_' . $op . '_' . $value->type_def()->payload->name;
			return $this->call($name, 'ptr', ['ptr %frame', 'ptr ' . $this->value($value->operand)]);
		}
		if ($value instanceof ast_call_expression && $value->cardinality !== null) {
			$receiver = $value->arguments[0];
			if ($receiver->type_def() instanceof segment_type) {
				$count = $this->call('scpp_llvm_segment_count', 'i64', ['ptr ' . $this->value($receiver)]);
				if ($value->cardinality === collection_cardinality::count) return $this->call('scpp_llvm_literal_int', 'ptr', ['ptr %frame', "i64 $count"]);
				$id = $this->next++;
				$this->body .= "  %empty$id = icmp eq i64 $count, 0\n  %bit$id = zext i1 %empty$id to i32\n";
				return $this->call('scpp_llvm_literal_bool', 'ptr', ['ptr %frame', "i32 %bit$id"]);
			}
			if (($type = $receiver->type_def()) instanceof fixed_array_type) {
				$this->value($receiver);
				if ($value->cardinality === collection_cardinality::count) return $this->call('scpp_llvm_literal_int', 'ptr', ['ptr %frame', "i64 $type->extent"]);
				return $this->call('scpp_llvm_literal_bool', 'ptr', ['ptr %frame', 'i32 ' . (int)($type->extent === 0)]);
			}
			$id = Llvm_Records::storage($receiver->type_def());
			return $this->call("scpp_llvm_cardinality_{$value->cardinality->name}_$id", 'ptr', ['ptr %frame', 'ptr ' . $this->value($receiver)]);
		}
		if ($value instanceof ast_field_expression && $value->is_dynamic_key()) {
			$type = $value->receiver->type_def();
			$receiver = $this->value($value->receiver);
			$key = $this->literal($value->field);
			return $this->call('scpp_llvm_get_' . Llvm_Records::storage($type) . '_string', 'ptr', ['ptr %frame', "ptr $receiver", "ptr $key"]);
		}
		if ($value instanceof ast_index_expression && $value->receiver->type_def() instanceof boxed_type_definition) {
			$type = $value->receiver->type_def();
			$receiver = $this->value($value->receiver);
			$python = $value->source()->flavor === flavor::python;
			if ($python) $receiver = $this->copy($type, $receiver);
			$key = $this->value($value->index);
			$name = ($python ? 'scpp_llvm_python_get_' : 'scpp_llvm_get_') . Llvm_Records::storage($type) . '_' . Llvm_String_Abi::type_id($value->index->type_def());
			return $this->call($name, 'ptr', ['ptr %frame', "ptr $receiver", "ptr $key"]);
		}
		if ($value instanceof ast_index_expression && ($value->receiver->type_def() instanceof vector_type_definition
			|| $value->receiver->type_def() instanceof hash_type_definition)) {
			$id = Llvm_Records::storage($value->receiver->type_def());
			$collection = $this->value($value->receiver, self::simple_key($value->index));
			$key = $this->value($value->index);
			return $this->call("scpp_llvm_get_$id", 'ptr', ['ptr %frame', "ptr $collection", "ptr $key"]);
		}
		if ($value instanceof ast_call_expression && ($binding = $value->runtime_binding()) !== null) {
			if ($binding instanceof record_decode_function) return $this->decode_record_call($value, $binding);
			if ($binding instanceof dump_function || $binding instanceof record_encode_function) {
				$input = $this->value($value->arguments[0]);
				$walk = $this->encoding_walk($binding->parameters[0]);
				if ($binding instanceof dump_function) return $this->call('scpp_llvm_dump', 'void', ["ptr $input", "ptr @$walk"]);
				return $this->call('scpp_llvm_json_record', 'ptr', ['ptr %frame', "ptr $input", "ptr @$walk"]);
			}
			if ($binding instanceof prepared_kind_predicate) {
				$slot = $this->value($value->arguments[0]);
				if ($binding->answer !== null) return $this->call('scpp_llvm_literal_bool', 'ptr', ['ptr %frame', 'i32 ' . (int)$binding->answer]);
				$name = 'scpp_llvm_kind_' . Llvm_Records::storage($binding->parameters[0]) . '_' . $binding->kind->name;
				return $this->call($name, 'ptr', ['ptr %frame', "ptr $slot"]);
			}
			if ($binding instanceof collection_transform_function) return $this->collection_transform($value, $binding);
			$operation = $binding->name();
			if (in_array($operation, ['enum_name', 'enum_value', 'enum_from_value', 'enum_try_from_value'], true)) {
				[$argument] = $value->runtime_operands();
				$type = match ($operation) {
					'enum_from_value' => $value->type_def(),
					'enum_try_from_value' => $value->type_def()->payload_type,
					default => $argument->type_def(),
				};
				$input = $this->converted($argument, $binding->parameters[0], $value->conversion(0));
				return $this->enum_operation($type, $operation, $input);
			}
			return $this->invocation($value, $binding);
		}
		if ($value instanceof ast_call_expression && $value->has_direct_signature() && ($function = $value->implementation()) instanceof ast_function_declaration) {
			$symbol = Llvm_Unit::symbol($function);
			if ($function->has_virtual_dispatch() && $function->parent->kind !== record_kind::interface_type && !$value->ancestor_dispatch) {
				$symbol .= '_dispatch';
			} elseif ($value->interface_dispatch && !$value->ancestor_dispatch && !$function->has_virtual_dispatch()) {
				// The static receiver can introduce an interface slot for an ordinary inherited method.
				$record = Llvm_Records::payload($value->receiver->member_type());
				$contracts = $record->interface_requirements($function->short_name);
				$symbol = Llvm_Unit::symbol($contracts[0]);
			}
			$result = $function->return_type_def();
			if ($value->expression_qualified()) $this->discard_qualifier($value->receiver);
			if (Llvm_Unit::string_abi($function)) {
				$args = $result instanceof type_void ? [] : ['ptr %frame'];
				if ($value->arguments !== []) {
					$argument = $value->arguments[0];
					$args[] = 'ptr ' . $this->converted($argument, type_string::instance(), $value->conversion(0));
				}
				return $this->call($symbol, $result instanceof type_void ? 'void' : 'ptr', $args);
			}
			$method_mark = null;
			if ($function->has_receiver()) {
				$direct_borrow = $value->receiver?->member_borrow !== null && !$value->has_nonliteral_arguments();
				if (!$direct_borrow && !$function->returns_reference && !$function->parent instanceof ast_enum_declaration
					&& $value->receiver !== null && !$value->receiver instanceof ast_this_expression
					&& (!$value->receiver instanceof ast_name_expression || $value->has_nonliteral_arguments())) {
					$method_mark = $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']);
				}
				$receiver = $value->receiver === null ? '%self' : $this->value($value->receiver);
				if ($value->receiver?->member_borrow instanceof record_result_type_definition) {
					$receiver = $this->call('scpp_llvm_borrow_record_result', 'ptr', ['ptr %frame', "ptr $receiver"]);
				} elseif ($function->parent instanceof ast_enum_declaration) {
					$receiver = $this->copy($function->parent->definition, $receiver);
				} elseif ($value->receiver?->type_def() instanceof shared_record_type_definition) {
					if (!self::fresh_shared($value->receiver)) $receiver = $this->copy($value->receiver->type_def(), $receiver);
					if ($method_mark !== null && self::temporary_projection($value->receiver)) {
						$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $method_mark", 'i32 1']);
					}
					$receiver = $this->call('scpp_llvm_require_class_record', 'ptr', ["ptr $receiver"]);
				}
			}
			$input = self::expression_input($function);
			$direct = false;
			if ($input !== null) {
				foreach ($value->arguments as $position => $_) {
					if (($value->named->slots[$position] ?? $position) !== $input) continue;
					$direct = self::direct_record_input($function, $value, $position);
					break;
				}
			}
			if ($direct) $symbol .= '_expression';
			// A staged call's argument temporaries end before the enclosing expression uses its result.
			$mark = $method_mark;
			$packed = $function->variadic_slot() !== null && !($value->unpacked ?? false);
			if ($mark === null && ($packed || ($input !== null ? !$direct : self::stages_record_arguments($function, $value)))) {
				$mark = $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']);
			}
			$arguments = $this->declared_arguments($function, $value, $direct ? null : $input);
			if ($function->has_receiver()) $arguments[] = "ptr $receiver";
			$owned = !$function->returns_reference && Llvm_Unit::frame_result($result);
			if ($owned) array_unshift($arguments, 'ptr %frame');
			$native = $function->returns_reference || $owned ? 'ptr' : ($result instanceof type_void ? 'void' : 'i64');
			$output = $this->call($symbol, $native, $arguments);
			if ($mark !== null) $this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", $owned ? 'i32 1' : 'i32 0']);
			if ($native === 'i64' && $register !== null && (self::scalar_mode() & 1)) {
				$register = $output;
				return '';
			}
			return $native === 'i64' ? $this->call('scpp_llvm_literal_int', 'ptr', ['ptr %frame', "i64 $output"]) : $output;
		}
		if ($value instanceof ast_collection_expression || $value instanceof ast_keyed_collection_expression) {
			$type = $value->type_def();
			if ($value->record_call !== null) return $this->data_record(Llvm_Records::payload($type), $value->record_call);
			if (!$type instanceof vector_type_definition && !$type instanceof hash_type_definition
				&& !$type instanceof boxed_type_definition) throw new \RuntimeException('Unsupported LLVM collection');
			$id = Llvm_Records::storage($type);
			if ($value instanceof ast_tuple_expression) return $this->python_tuple($value, $type);
			$python_list = $type instanceof boxed_type_definition && $value instanceof ast_collection_expression && $value->source()->flavor === flavor::python;
			if ($value instanceof ast_keyed_collection_expression && $type instanceof boxed_type_definition
				&& $value->source()->flavor !== flavor::python && $value->entries !== []) {
				$mark = $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']);
				$input = $this->call("scpp_llvm_box_entries_$id", 'ptr', ['ptr %frame', 'i64 ' . count($value->entries)]);
				foreach ($value->entries as $entry) {
					$key = $this->value($entry->key);
					$key = $this->call("scpp_llvm_box_key_{$id}_" . Llvm_String_Abi::type_id($entry->key->type_def()), 'ptr', ['ptr %frame', "ptr $key"]);
					$item = $this->converted($entry->value, $type->write_type(), $entry->conversion);
					$this->call("scpp_llvm_box_entry_$id", 'void', ["ptr $input", "ptr $key", "ptr $item"]);
				}
				$list = $this->call("scpp_llvm_box_literal_$id", 'ptr', ['ptr %frame', "ptr $input"]);
				$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", 'i32 1']);
				return $list;
			}
			if ($value instanceof ast_keyed_collection_expression && $type instanceof hash_type_definition
				&& $value->entries !== []) {
				// Finish the literal input array before publishing any entry to the hash.
				$mark = $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']);
				$entries = [];
				$element = $type->write_type();
				$collection_value = $element instanceof vector_type_definition || $element instanceof hash_type_definition;
				foreach ($value->entries as $entry) {
					$key = $this->copy($entry->key->type_def(), $this->value($entry->key));
					$item = $this->converted($entry->value, $type->write_type(), $entry->conversion);
					$fresh = match (true) {
						$element instanceof record_type_definition => self::fresh_record($entry->value),
						$collection_value => self::fresh_collection($entry->value),
						default => $entry->value instanceof ast_call_expression && $entry->value->source_function_binding()?->returns_reference === false,
					};
					if (!$fresh) $item = $this->copy($element, $item);
					$entries[] = [$key, $item];
				}
				$count = Llvm_Records::collection($type) === null ? null
					: $this->call('scpp_llvm_literal_int', 'ptr', ['ptr %frame', 'i64 ' . count($entries)]);
				$list = $this->call("scpp_llvm_empty_$id", 'ptr', ['ptr %frame']);
				if ($count !== null) $this->call("scpp_llvm_reserve_$id", 'void', ["ptr $list", "ptr $count"]);
				$insert = $collection_value ? 'insert_literal_take' : 'insert_literal';
				foreach ($entries as [$key, $item]) $this->call("scpp_llvm_{$insert}_$id", 'void', ["ptr $list", "ptr $key", "ptr $item"]);
				$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", 'i32 1']);
				return $list;
			}
			$list = $this->call($python_list ? "scpp_llvm_python_list_$id" : "scpp_llvm_empty_$id", 'ptr', ['ptr %frame']);
			foreach ($value->elements ?? [] as $i => $element) {
				$item = $this->converted($element, $type->write_type(), $value->element_conversion($i));
				$op = self::collection_push_operation($type, $element);
				$this->call("scpp_llvm_{$op}_$id", 'void', ["ptr $list", "ptr $item"]);
			}
			foreach ($value->entries ?? [] as $entry) {
				$key_type = $entry->key->type_def();
				$key = $this->copy($key_type, $this->value($entry->key));
				$setter = "scpp_llvm_set_$id";
				if ($type instanceof boxed_type_definition && $value->source()->flavor === flavor::python) $setter = "scpp_llvm_python_set_$id";
				if ($type instanceof boxed_type_definition) $setter .= '_' . Llvm_String_Abi::type_id($key_type);
				$item = $this->converted($entry->value, $type->write_type(), $entry->conversion);
				$this->call($setter, 'void', ["ptr $list", "ptr $key", "ptr $item"]);
			}
			return $list;
		}
		if ($value instanceof ast_isset_expression && ($index = $value->operand) instanceof ast_index_expression
			&& $index->type_def() instanceof owned_callable_type) {
			return $this->callable_presence($index);
		}
		if ($value instanceof ast_isset_expression && ($index = $value->indexed_entry) !== null) {
			$symbol = 'scpp_llvm_isset_' . Llvm_Records::storage($index->receiver->type_def());
			$receiver = $this->value($index->receiver);
			$key = $this->value($index->index);
			return $this->call($symbol, 'ptr', ['ptr %frame', "ptr $receiver", "ptr $key"]);
		}
		if ($value instanceof ast_isset_expression || $value instanceof ast_not_expression) {
			$id = Llvm_Records::storage($value->operand->type_def());
			$op = $value instanceof ast_not_expression ? 'not' : 'present';
			return $this->call("scpp_llvm_{$op}_$id", 'ptr', ['ptr %frame', 'ptr ' . $this->value($value->operand)]);
		}
		if ($value instanceof ast_cast_expression && $value->text_formatter !== null) {
			return $this->formatted($value->text_formatter, $value->operand, $this->value($value->operand));
		}
		if ($value instanceof ast_cast_expression) return $this->converted($value->operand, $value->type_def(), $value->conversion());
		if ($value instanceof ast_index_expression && $value->receiver->type_def() === type_string::instance()) {
			$receiver = $this->value($value->receiver);
			$key = $this->value($value->index);
			return $this->call('scpp_llvm_string_byte', 'ptr', ['ptr %frame', "ptr $receiver", "ptr $key"]);
		}
		if ($value instanceof ast_match_expression) return $this->match_value($value);
		if ($value instanceof ast_update_expression && get_class($value->update) === ast_update_statement::class
			&& ($local = $value->update->local_def()) !== null) {
			return $this->update_number($this->local_address($local), $local->type_def(), $value->update, true);
		}
		if ($value instanceof ast_condition_assignment) {
			$type = $value->target->type_def();
			$slot = $this->value($value->target);
			$right = $this->converted($value->value, $type, $value->conversion);
			$this->call(self::store_operation($type, $value->value), 'void', ["ptr $slot", "ptr $right"]);
			return $slot;
		}
		if ($value instanceof ast_ternary_expression) {
			$id = $this->next++;
			$saved = $value->when_true === null ? $this->value($value->condition) : null;
			$test = $saved === null ? $this->truth($value->condition) : $this->slot_truth($value->condition->type_def(), $saved);
			$this->body .= "  br i1 $test, label %yes.$id, label %no.$id\nyes.$id:\n";
			$yes = $this->converted($value->when_true ?? $value->condition, $value->type_def(), $value->true_conversion, $saved);
			$yes = $this->selection_result($value->type_def(), $value->when_true ?? $value->condition, $yes);
			$this->body .= "  br label %yes_end.$id\nyes_end.$id:\n  br label %selected.$id\nno.$id:\n";
			$no = $this->converted($value->when_false, $value->type_def(), $value->false_conversion);
			$no = $this->selection_result($value->type_def(), $value->when_false, $no);
			$this->body .= "  br label %no_end.$id\nno_end.$id:\n  br label %selected.$id\nselected.$id:\n";
			$this->body .= "  %choice$id = phi ptr [$yes, %yes_end.$id], [$no, %no_end.$id]\n";
			return "%choice$id";
		}
		if ($value instanceof ast_binary_expression && $value->operator === binary_operator::coalesce) {
			$type = $value->left->type_def();
			$index = $value->left instanceof ast_index_expression && $value->left->coalescing_lookup !== null ? $value->left : null;
			$carrier = $type instanceof carrier_type_definition && $type->supports_coalescing();
			$has_presence = $carrier || $type instanceof shared_record_type_definition;
			if ($index === null && !$has_presence) throw new \RuntimeException('Unsupported LLVM coalescing subject');
			$result_type = $value->type_def();
			$owned = $result_type instanceof record_type_definition || $result_type instanceof shared_record_type_definition
				|| $result_type instanceof vector_type_definition || $result_type instanceof hash_type_definition;
			$mark = $owned ? $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']) : null;
			$id = $this->next++;
			$storage = Llvm_Records::storage($type);
			$position = null;
			if ($value->left instanceof ast_call_expression && ($lookup = $value->left->runtime_binding()) instanceof position_lookup_function) {
				$receiver = $this->value($value->left->receiver);
				$key = $this->value($value->left->arguments[0]);
				$position = $this->call('scpp_llvm_find_position_' . Llvm_String_Abi::type_id($lookup->parameters[1]), 'i32', ["ptr $receiver", "ptr $key"]);
				$test = "%found$id";
				$this->body .= "  $test = icmp ne i32 $position, -1\n";
			} elseif ($index !== null) {
				$container = Llvm_Records::storage($index->receiver->type_def());
				$simple = self::simple_key($index->index);
				$lookup_mark = $index->receiver instanceof ast_name_expression && $simple ? null
					: ($mark ?? $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']));
				$receiver = $this->value($index->receiver, $simple);
				$key = $this->value($index->index);
				$left = $this->call("scpp_llvm_lookup_$container", 'ptr', ['ptr %frame', "ptr $receiver", "ptr $key"]);
				$test = "%found$id";
				$this->body .= "  $test = icmp ne ptr $left, null\n";
				if ($lookup_mark !== null) {
					// The lookup owns its hit. Release the receiver and key before selecting a branch.
					$this->body .= "  %keep_lookup$id = zext i1 $test to i32\n";
					$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $lookup_mark", "i32 %keep_lookup$id"]);
				}
				if ($has_presence) $this->body .= "  br i1 $test, label %found.$id, label %absent.$id\nfound.$id:\n";
			} elseif ($value->left instanceof ast_nullsafe_member) {
				// Bind the guarded value before testing it; its temporary receiver ends here.
				$guard_mark = $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']);
				$left = $this->value($value->left);
				if (!$type instanceof shared_record_type_definition) $left = $this->copy($type, $left);
				$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $guard_mark", 'i32 1']);
			} else $left = $this->value($value->left);
			if ($has_presence && $position === null) {
				$present = $this->call("scpp_llvm_present_$storage", 'ptr', ['ptr %frame', "ptr $left"]);
				$test = $this->slot_truth(type_bool::instance(), $present);
			}
			$this->body .= "  br i1 $test, label %present.$id, label %absent.$id\npresent.$id:\n";
			if ($position !== null) {
				$this->body .= "  %position$id = zext i32 $position to i64\n";
				$yes = $this->call('scpp_llvm_literal_int', 'ptr', ['ptr %frame', "i64 %position$id"]);
			} else $yes = $carrier ? $this->call("scpp_llvm_coalesced_$storage", 'ptr', ['ptr %frame', "ptr $left"]) : $left;
			if ($result_type instanceof record_type_definition) {
				$yes = $this->call('scpp_llvm_stage_inline_record', 'ptr', ['ptr %frame', "ptr $yes"]);
			} elseif ($result_type instanceof shared_record_type_definition && $index === null) {
				$yes = $this->selection_result($result_type, $value->left, $yes);
			}
			$this->body .= "  br label %coalesced.$id\nabsent.$id:\n";
			if ($value->right instanceof ast_throw_expression) {
				$this->raise($value->right);
				$this->body .= "coalesced.$id:\n";
				$result = $yes;
			} else {
				$no = $this->value($value->right);
				if ($carrier && $value->right->type_def() === $type) {
					$no = $this->call("scpp_llvm_coalesced_$storage", 'ptr', ['ptr %frame', "ptr $no"]);
				} elseif ($owned) $no = $this->selection_result($result_type, $value->right, $no);
				$this->body .= "  br label %fallback.$id\nfallback.$id:\n  br label %coalesced.$id\ncoalesced.$id:\n";
				$result = "%choice$id";
				$this->body .= "  $result = phi ptr [$yes, %present.$id], [$no, %fallback.$id]\n";
			}
			if ($mark !== null) {
				$result = $this->call('scpp_llvm_take_' . Llvm_Records::storage($result_type), 'ptr', ['ptr %frame', "ptr $result"]);
				$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", 'i32 1']);
			}
			return $result;
		}
		if ($value instanceof ast_binary_expression && $value->operator === binary_operator::logical_xor) {
			$bits = [];
			foreach ([$value->left, $value->right] as $operand) {
				$mark = $operand instanceof ast_keyword_expression || self::simple_key($operand) ? null : $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']);
				$bits[] = $this->truth($operand, $mark);
			}
			[$left, $right] = $bits;
			$id = $this->next++;
			$this->body .= "  %xor$id = xor i1 $left, $right\n  %wide$id = zext i1 %xor$id to i32\n";
			return $this->call('scpp_llvm_literal_bool', 'ptr', ['ptr %frame', "i32 %wide$id"]);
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
		if ($value instanceof ast_binary_expression && $value->operator->membership()
			&& (($collection = $value->right->type_def()) instanceof hash_type_definition || $collection instanceof vector_type_definition
				|| ($collection instanceof boxed_type_definition && $value->source()->flavor === flavor::python))) {
			$mark = !isset($this->comparison_slots[spl_object_id($value->left)]) && $value->stages_membership_key() ? $this->call('scpp_llvm_mark', 'i64', ['ptr %frame']) : null;
			$needle = $value->left->type_def();
			$key = $collection instanceof boxed_type_definition && $needle !== $collection
				? $this->converted($value->left, $collection, value_conversion::box_scalar) : $this->value($value->left);
			if ($mark !== null) {
				$key = $this->copy($collection instanceof boxed_type_definition ? $collection : $needle, $key);
				$this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", 'i32 1']);
			}
			$source = $this->value($value->right);
			if ($collection instanceof hash_type_definition) $result = $this->runtime_call($collection->presence_function(), [$source, $key]);
			elseif ($collection instanceof boxed_type_definition) {
				$result = $this->call('scpp_llvm_python_contains_' . Llvm_Records::storage($collection), 'ptr', ['ptr %frame', "ptr $source", "ptr $key"]);
			} elseif ($collection->element_type instanceof shared_record_type_definition && ($needle instanceof shared_record_type_definition || $needle === type_null::instance())) {
				$result = $this->call('scpp_llvm_contains_vector_class_record', 'ptr', ['ptr %frame', "ptr $source", $needle === type_null::instance() ? 'ptr null' : "ptr $key"]);
			} elseif ($needle === $collection->element_type || ((type_registry::is_numeric_scalar($needle) || $needle === type_bool::instance())
				&& (type_registry::is_numeric_scalar($collection->element_type) || $collection->element_type === type_bool::instance()))) {
				$name = 'scpp_llvm_contains_' . Llvm_Records::storage($collection) . '_' . Llvm_String_Abi::type_id($needle);
				$result = $this->call($name, 'ptr', ['ptr %frame', "ptr $source", "ptr $key"]);
			} else $result = $this->call('scpp_llvm_literal_bool', 'ptr', ['ptr %frame', 'i32 0']);
			$result = $value->operator === binary_operator::key_in ? $result
				: $this->call('scpp_llvm_not_' . Llvm_Records::storage(type_bool::instance()), 'ptr', ['ptr %frame', "ptr $result"]);
			if ($mark !== null) $this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", 'i32 1']);
			return $result;
		}
		if ($value instanceof ast_binary_expression && $value->source()->flavor === flavor::python
			&& ($box = $value->execution_type()) instanceof boxed_type_definition
			&& in_array($value->operator, [binary_operator::equal, binary_operator::not_equal], true)) {
			$left = $this->binary_operand($value, true, null);
			$right = $this->binary_operand($value, false, null);
			$result = $this->call('scpp_llvm_python_equal_' . Llvm_Records::storage($box), 'ptr', ['ptr %frame', "ptr $left", "ptr $right"]);
			return $value->operator === binary_operator::not_equal
				? $this->call('scpp_llvm_not_' . Llvm_Records::storage(type_bool::instance()), 'ptr', ['ptr %frame', "ptr $result"]) : $result;
		}
		if ($value instanceof ast_binary_expression && ($box = $value->execution_type()) instanceof boxed_type_definition && !$value->operator->lazy()) {
			$left = $value->left->type_def();
			$right = $value->right->type_def();
			$peer = $left === $box ? $value->right : $value->left;
			if ($peer instanceof ast_keyword_expression && $peer->type_def() === type_null::instance()
				&& in_array($value->operator, [binary_operator::identical, binary_operator::not_identical], true)) {
				$operand = $left === $box ? $value->left : $value->right;
				$mark = $this->operand_mark($value, $operand);
				$slot = $this->value($operand);
				$result = $this->call('scpp_llvm_null_' . Llvm_Records::storage($box), 'ptr', ['ptr %frame', "ptr $slot"]);
				if ($mark !== null) $this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", 'i32 1']);
				return $value->operator === binary_operator::identical ? $result
					: $this->call('scpp_llvm_not_' . Llvm_Records::storage(type_bool::instance()), 'ptr', ['ptr %frame', "ptr $result"]);
			}
			if ($box->admits_pair($value->operator, $peer->type_def(), $left === $box)) {
				$a = $this->binary_operand($value, true, null, $left);
				$b = $this->binary_operand($value, false, null, $right);
				$name = "scpp_llvm_boxed_{$value->operator->name}_{$left->name}_{$right->name}";
				return $this->call($name, 'ptr', ['ptr %frame', "ptr $a", "ptr $b", 'i32 ' . $box->operator_mask($value)]);
			}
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
				$left = $this->binary_operand($value, true, 'i64');
				$right = $this->binary_operand($value, false, 'i64');
				$this->body .= "  %op$id = $operation i64 $left, $right\n";
				if ($value->type_def() === type_int64::instance()) {
					if ($register !== null && (self::scalar_mode() & 2)) {
						$register = "%op$id";
						return '';
					}
					return $this->call('scpp_llvm_literal_int', 'ptr', ['ptr %frame', "i64 %op$id"]);
				}
				$this->body .= "  %bool$id = zext i1 %op$id to i32\n";
				return $this->call('scpp_llvm_literal_bool', 'ptr', ['ptr %frame', "i32 %bool$id"]);
			}
		}
		if ($value instanceof ast_binary_expression && Llvm_Records::string_enum($value->left->type_def())
			&& $value->left->type_def() === $value->right->type_def()
			&& in_array($value->operator, [binary_operator::equal, binary_operator::identical, binary_operator::not_equal, binary_operator::not_identical], true)) {
			$left = $this->binary_operand($value, true, null, type_string::instance());
			$right = $this->binary_operand($value, false, null, type_string::instance());
			return $this->call('scpp_llvm_str_' . $value->operator->name, 'ptr', ['ptr %frame', "ptr $left", "ptr $right"]);
		}
		if ($value instanceof ast_binary_expression && $value->peer_equality === null
			&& ($carrier = $value->execution_type()) instanceof carrier_type_definition && $carrier->accepts_empty()
			&& in_array($value->operator, [binary_operator::identical, binary_operator::not_identical], true)
			&& ($value->left->type_def() === type_null::instance() || $value->right->type_def() === type_null::instance())) {
			$null_first = $value->left->type_def() === type_null::instance();
			$null = $null_first ? $value->left : $value->right;
			if ($null_first && !$null instanceof ast_keyword_expression) $this->value($null);
			$slot = $this->value($null_first ? $value->right : $value->left);
			$present = $this->call('scpp_llvm_present_' . Llvm_Records::storage($carrier), 'ptr', ['ptr %frame', "ptr $slot"]);
			if (!$null_first && !$null instanceof ast_keyword_expression) $this->value($null);
			return $value->operator === binary_operator::not_identical ? $present
				: $this->call('scpp_llvm_not_' . Llvm_Records::storage(type_bool::instance()), 'ptr', ['ptr %frame', "ptr $present"]);
		}
		if ($value instanceof ast_binary_expression && $value->peer_equality?->observation === result_observation::success
			&& ($value->left->type_def() instanceof record_result_type_definition || $value->right->type_def() instanceof record_result_type_definition)) {
			$bits = [];
			foreach ([$value->left, $value->right] as $operand) {
				$slot = $this->value($operand);
				if ($operand->type_def() instanceof record_result_type_definition) {
					$slot = $this->call('scpp_llvm_present_record_result', 'ptr', ['ptr %frame', "ptr $slot"]);
				}
				$bits[] = $this->slot_truth(type_bool::instance(), $slot);
			}
			$id = $this->next++;
			$test = in_array($value->operator, [binary_operator::not_identical, binary_operator::not_equal], true) ? 'ne' : 'eq';
			$this->body .= "  %state$id = icmp $test i1 $bits[0], $bits[1]\n  %bit$id = zext i1 %state$id to i32\n";
			return $this->call('scpp_llvm_literal_bool', 'ptr', ['ptr %frame', "i32 %bit$id"]);
		}
		if ($value instanceof ast_binary_expression && $value->peer_equality !== null) {
			$left = $this->binary_operand($value, true, null, $value->left->type_def());
			$right = $this->binary_operand($value, false, null, $value->right->type_def());
			$name = Llvm_String_Abi::peer($value->left->type_def(), $value->right->type_def(), $value->operator);
			return $this->call($name, 'ptr', ['ptr %frame', "ptr $left", "ptr $right"]);
		}
		if ($value instanceof ast_binary_expression && ($ir = Llvm_String_Abi::numeric_ir($value->execution_type())) !== null) {
			$type = $value->execution_type();
			if (($value->left_conversion !== value_conversion::identity || $value->left->type_def() === $type)
				&& ($value->right_conversion !== value_conversion::identity || $value->right->type_def() === $type)
				&& in_array($value->operator, Llvm_String_Abi::numeric_operators(), true)
				&& $type->binary_result($value->operator, $type) === $value->type_def()) {
				$left = $this->binary_operand($value, true, $ir);
				$right = $this->binary_operand($value, false, $ir);
				return $this->numeric_result($type, $value->operator, $ir, $left, $right);
			}
		}
		if ($value instanceof ast_binary_expression && Llvm_String_Abi::small_scalar($type = $value->execution_type())
			&& in_array($value->operator, Llvm_String_Abi::numeric_operators(), true)
			&& ($value->left_conversion !== value_conversion::identity || $value->left->type_def() === $type)
			&& ($value->right_conversion !== value_conversion::identity || $value->right->type_def() === $type)
			&& $type->binary_result($value->operator, $type) === $value->type_def()) {
			$left = $this->binary_operand($value, true, null);
			$right = $this->binary_operand($value, false, null);
			$name = 'scpp_llvm_numeric_' . Llvm_String_Abi::type_id($type) . '_' . $value->operator->name;
			return $this->call($name, 'ptr', ['ptr %frame', "ptr $left", "ptr $right"]);
		}
		if ($value instanceof ast_binary_expression && in_array($value->operator, [binary_operator::identical, binary_operator::not_identical], true)
			&& ($value->left->type_def() === type_string::instance() || $value->right->type_def() === type_string::instance())
			&& $value->left->type_def() !== $value->right->type_def() && !$value->execution_type() instanceof boxed_type_definition) {
			foreach ([$value->left, $value->right] as $operand) {
				$mark = $this->operand_mark($value, $operand);
				$this->value($operand);
				if ($mark !== null) $this->call('scpp_llvm_release', 'void', ['ptr %frame', "i64 $mark", 'i32 0']);
			}
			return $this->call('scpp_llvm_literal_bool', 'ptr', ['ptr %frame', 'i32 ' . (int)($value->operator === binary_operator::not_identical)]);
		}
		if ($value instanceof ast_binary_expression && $value->execution_type() === type_string::instance()
			&& $value->peer_equality === null && !$value->operator->lazy()) {
			$left = $this->binary_operand($value, true, null);
			$right = $this->binary_operand($value, false, null);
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

	/** STATIC METHODS */
	/** Narrowed carriers can materialize a projection even when written as a name. */
	private static function plain_integer(ast_expression $value): bool
	{
		return $value instanceof ast_integer_expression || ($value instanceof ast_name_expression
			&& $value->local_binding()?->type_def() === type_int64::instance());
	}

	/** Pin the cleanup experiment in the incremental publication identity. */
	public static function cleanup_mode(): int
	{
		static $mode = null;
		return $mode ??= match (getenv('SCPP_LLVM_CLEANUP')) {
			false, '', 'off' => 0, 'empty' => 1, 'both' => 2,
			default => throw new \RuntimeException('Unknown LLVM cleanup mode'),
		};
	}

	/** Select independent scalar experiments for the lifetime of the compiler session. */
	public static function scalar_mode(): int
	{
		static $mode = null;
		return $mode ??= match (getenv('SCPP_LLVM_SCALARS')) {
			'off' => 0, 'calls' => 1, 'locals' => 2, false, '', 'both' => 3,
			default => throw new \RuntimeException('Unknown LLVM scalar mode'),
		};
	}

	/**
	 * Elide the top-level result local when every return selects that same object.
	 * @param ast_statement[] $statements
	 */
	private static function returns_owned_local(array $statements /** list<ast_statement> */): bool
	{
		$return = $statements[array_key_last($statements)] ?? null;
		if (!$return instanceof ast_return_statement) return false;
		$locals = $statements;
		$local = null;
		while ($statements !== []) {
			$statement = array_pop($statements);
			if ($statement instanceof ast_return_statement) {
				$values = $statement->value instanceof ast_match_expression
					? array_map(static fn(ast_match_arm $arm) => $arm->result, $statement->value->arms) : [$statement->value];
				foreach ($values as $value) {
					if ($value instanceof ast_throw_expression) continue;
					if (!$value instanceof ast_name_expression) return false;
					$local ??= $value->local_binding();
					if (!$local instanceof ast_local_declaration || $local::class !== ast_local_declaration::class || !$value->refers_to($local)) return false;
				}
			} elseif ($statement instanceof ast_try_statement) {
				// A protected return constructs its own pending result before running cleanup.
				if ($statement->completion & statement_completion::returns) return false;
			} elseif ($statement instanceof ast_branch_statement) {
				foreach ($statement->arms as $arm) array_push($statements, ...$arm->body->statements);
			} elseif ($statement instanceof ast_repeating_statement || $statement instanceof ast_block_statement) {
				array_push($statements, ...$statement->body->statements);
				if ($statement instanceof ast_while_else_statement) array_push($statements, ...$statement->otherwise->statements);
			}
		}
		return $local !== null && in_array($local, $locals, true);
	}

	/** A fresh struct result can occupy the by-value append parameter itself. */
	private static function collection_push_operation(type_definition $type, ast_expression $element): string
	{
		if (!$type instanceof vector_type_definition && !$type instanceof hash_type_definition) return 'push';
		$target = $type->write_type();
		if ($target instanceof record_type_definition && self::fresh_record($element)) return 'push_take';
		if ($target instanceof owned_callable_type && self::fresh_callable($element)) return 'push_take';
		return ($target instanceof vector_type_definition || $target instanceof hash_type_definition) && self::fresh_collection($element)
			? 'push_take' : 'push';
	}

	/** Select the by-value input transport for both unconditional and conditional writes. */
	private static function collection_set_operation(type_definition $element, ast_expression $value): string
	{
		if ($element instanceof record_type_definition) return self::fresh_record($value) ? 'set_take_arg' : 'set_copy_arg';
		if ($element instanceof owned_callable_type && self::fresh_callable($value)) return 'set_take';
		if (($element instanceof vector_type_definition || $element instanceof hash_type_definition) && self::fresh_collection($value)) return 'set_take';
		return 'set';
	}

	/** A callable returning by reference still names somebody else's writable slot. */
	private static function fresh_callable_result(ast_expression $expression): bool
	{
		if (!$expression instanceof ast_call_expression || ($expression->callable_binding() === null
			&& $expression->qualifier !== call_qualifier::stored_value)) return false;
		$type = $expression->callable_binding()?->type_def() ?? $expression->receiver->type_def();
		$signature = $type instanceof callback_type_definition ? $type : $type->signature;
		return $signature->reference_origin === null;
	}

	/** A fresh callable owns its target. Named inputs and reference-returning calls remain borrowed. */
	private static function fresh_callable(ast_expression $expression): bool
	{
		return $expression instanceof ast_selection_expression || $expression instanceof ast_lambda_expression || $expression instanceof ast_callable_reference
			|| ($expression instanceof ast_index_expression && ($expression->receiver->type_def() instanceof vector_type_definition
				|| $expression->receiver->type_def() instanceof hash_type_definition))
			|| ($expression instanceof ast_call_expression && ($expression->source_function_binding()?->returns_reference === false
				|| self::fresh_callable_result($expression)));
	}

	/** A constructed record or a by-value function result already owns its evaluation slot. */
	private static function fresh_record(ast_expression $expression): bool
	{
		return ($expression instanceof ast_binary_expression && $expression->operator === binary_operator::coalesce)
			|| $expression instanceof ast_selection_expression || $expression instanceof ast_await_expression || $expression instanceof ast_construction_expression
			|| ($expression instanceof ast_index_expression && ($expression->receiver->type_def() instanceof vector_type_definition
				|| $expression->receiver->type_def() instanceof hash_type_definition))
			|| (($expression instanceof ast_collection_expression || $expression instanceof ast_keyed_collection_expression) && $expression->record_call !== null)
			|| ($expression instanceof ast_call_expression && ($expression->blocking_producer() !== null || $expression->source_function_binding()?->returns_reference === false));
	}

	/** Shared integer owners and nominal application owners both have observable strong counts. */
	private static function shared_value(type_definition $type): bool
	{
		return ($type instanceof integer_owner_type && $type->family === 'shared')
			|| Llvm_Records::representation($type) instanceof shared_record_type_definition;
	}

	/** These expressions provide an independent strong-owner slot. */
	private static function fresh_shared(ast_expression $value): bool
	{
		return self::shared_value($value->type_def())
			&& (($value instanceof ast_binary_expression && $value->operator === binary_operator::coalesce)
				|| $value instanceof ast_selection_expression || $value instanceof ast_construction_expression || $value instanceof ast_await_expression
				|| $value instanceof ast_nullsafe_member || self::fresh_callable_result($value) || ($value instanceof ast_ownership_expression && $value->lock)
				|| ($value instanceof ast_index_expression && ($value->receiver->type_def() instanceof vector_type_definition
					|| $value->receiver->type_def() instanceof hash_type_definition))
				|| ($value instanceof ast_call_expression && ($value->blocking_producer() !== null || $value->source_function_binding()?->returns_reference === false
					|| $value->runtime_binding()?->name() === 'make_shared')));
	}

	/** Identify fresh collection results that the destination may consume. */
	private static function fresh_collection(ast_expression $expression): bool
	{
		// A checked collection read already owns an independent snapshot of the element.
		if ($expression instanceof ast_index_expression && ($expression->receiver->type_def() instanceof vector_type_definition
			|| $expression->receiver->type_def() instanceof hash_type_definition)) return true;
		// A keyed literal populates its final table; copying it here would copy its stored children.
		if ($expression instanceof ast_keyed_collection_expression && $expression->type_def() instanceof hash_type_definition) return true;
		// A sequence built by append keeps its growth capacity. A published list factory returns exact-size storage.
		if ($expression instanceof ast_collection_expression && ($sequence = $expression->type_def()) instanceof vector_type_definition
			&& $sequence instanceof sequence_initializer_type && $sequence->list_initialization() === null) return true;
		if (($expression instanceof ast_binary_expression && $expression->operator === binary_operator::coalesce)
			|| $expression instanceof ast_selection_expression || $expression instanceof ast_await_expression) return true;
		if (self::fresh_callable_result($expression)) return true;
		return $expression instanceof ast_call_expression && ($expression->blocking_producer() !== null
			|| $expression->source_function_binding()?->returns_reference === false
			|| $expression->runtime_binding() instanceof collection_transform_function
			|| $expression->runtime_binding()?->name() === 'vector_filled');
	}

	/** An independently owned result can move its members into the existing destination slots. */
	private static function store_operation(type_definition $type, ast_expression $expression): string
	{
		$fresh = ($type instanceof vector_type_definition || $type instanceof hash_type_definition) && self::fresh_collection($expression);
		if ($type instanceof owned_callable_type) {
			if ($expression instanceof ast_lambda_expression) return 'scpp_llvm_assign_lambda';
			$fresh = self::fresh_callable($expression);
		}
		if ($type instanceof record_type_definition) $fresh = self::fresh_record($expression) || $type::needs_assignment_snapshot($expression);
		return ($fresh ? 'scpp_llvm_assign_move_' : 'scpp_llvm_store_') . Llvm_Records::storage($type);
	}

	/** The caller already owns the sole parameter slot of an ordinary synchronous free function. */
	private static function single_value_input(ast_function_declaration $function): bool
	{
		return count($function->parameters) === 1 && $function->variadic_slot() === null
			&& !$function->parent instanceof ast_method_owner && !$function->is_async
			&& !$function->return_type_def() instanceof generator_type_definition;
	}

	/** An owning value among scalar peers may be constructed directly in its caller's full expression. */
	public static function expression_input(ast_function_declaration|callback_type_definition $function): ?int /** uint32|null */
	{
		if ($function instanceof callback_type_definition) {
			if ($function->variadic_slot !== null) return null;
			$parameters = $function->inputs;
		} else {
			if ($function->parent instanceof ast_method_owner || $function->is_async || $function->variadic_slot() !== null
				|| $function->return_type_def() instanceof generator_type_definition) return null;
			$parameters = $function->parameters;
		}
		if (count($parameters) < 2) return null;
		$input = null;
		foreach ($parameters as $slot => $parameter) {
			$mode = $function instanceof callback_type_definition ? $function->input_mode($slot) : $parameter->mode;
			if ($mode !== passing_mode::value) return null;
			$type = $function instanceof callback_type_definition ? $parameter : $parameter->type_def();
			if ($type->cpp_trivial_value()) continue;
			if ($input !== null || !(self::shared_value($type) || $type instanceof record_type_definition
				|| $type instanceof vector_type_definition || $type instanceof hash_type_definition)) return null;
			$input = $slot;
		}
		return $input;
	}

	/** Integer labels have the exact prepared subject type. Enum slots use the private i64 representation. */
	private static function dispatch_width(type_definition $type): string
	{
		return match ($type::class) {
			type_uint8::class, type_int8::class => 'i8',
			type_int16::class, type_uint16::class => 'i16',
			type_int32::class, type_uint32::class => 'i32',
			default => 'i64',
		};
	}

	/** A projected field or key can keep a temporary receiver alive until the operand is saved. */
	private static function temporary_projection(ast_expression $value): bool
	{
		if ($value instanceof ast_nullsafe_member) $value = $value->guarded_member;
		if (!$value instanceof ast_field_expression && !$value instanceof ast_index_expression) return false;
		do {
			$value = $value->receiver;
		} while ($value instanceof ast_field_expression || $value instanceof ast_index_expression);
		return !$value instanceof ast_name_expression && !$value instanceof ast_this_expression;
	}

	/** A later nonliteral value argument forces the preceding field read to finish in written order. */
	private static function later_value_argument(ast_function_declaration $function, ast_construction_expression|ast_call_expression $site, int $position /** uint32 */): bool
	{
		for ($i = $position + 1; $i < count($site->arguments); ++$i) {
			$parameter = $function->parameters[$site->named->slots[$i] ?? $i] ?? null;
			if ($parameter !== null && $parameter->mode === passing_mode::value
				&& !Call_Arguments::inert_literal_argument($site->arguments[$i], $parameter->type_def(), $site->conversion($i))) return true;
		}
		return false;
	}

	/** Moved-from record inputs of an ordered call retire before the enclosing expression resumes. */
	private static function stages_record_arguments(ast_function_declaration $function, ast_call_expression $site): bool
	{
		if (!$function->has_receiver() && count($function->parameters) < 2) return false;
		foreach ($site->arguments as $position => $argument) {
			if (!$argument->type_def() instanceof record_type_definition) continue;
			$slot = $site->named->slots[$position] ?? $position;
			$parameter = $function->parameters[$slot] ?? null;
			if ($parameter?->mode === passing_mode::value && $parameter->type_def() === $argument->type_def()
				&& !self::direct_record_input($function, $site, $position)) return true;
		}
		return false;
	}

	/** A sole record result needs no staging when all its peers are inert value literals. */
	private static function direct_record_input(ast_function_declaration $function, ast_construction_expression|ast_call_expression $site, int $position /** uint32 */): bool
	{
		if ($function->has_receiver() && !$function->is_constructor()) return false;
		if (count($function->parameters) === 1) return true;
		if ($function->variadic_slot() !== null || $function->has_receiver()) return false;
		$missing = count($site->arguments) !== count($function->parameters) ? $function->parameters : [];
		foreach ($site->arguments as $index => $argument) {
			$slot = $site->named->slots[$index] ?? $index;
			unset($missing[$slot]);
			if ($index === $position) continue;
			$parameter = $function->parameters[$slot];
			if ($parameter->mode !== passing_mode::value || !Call_Arguments::inert_literal_argument($argument, $parameter->type_def(), $site->conversion($index))) return false;
		}
		foreach ($missing as $parameter) {
			if ($parameter->mode !== passing_mode::value || $parameter->default_value === null
				|| !Call_Arguments::inert_literal_argument($parameter->default_value, $parameter->type_def(), $parameter->default_conversion())) return false;
		}
		return true;
	}

	/** Such a key cannot replace the owner between field selection and the checked lookup. */
	private static function simple_key(ast_expression $key): bool
	{
		return ($key instanceof ast_name_expression && $key->local_binding() !== null)
			|| $key instanceof ast_string_expression || $key instanceof ast_integer_expression;
	}
}
