<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../middleware/exception.php';
require_once __DIR__ . '/floating.php';

/** Evaluate operands and field projections into one function plan. */
final class Llvm_Expressions implements Ownership_Backend
{
	public function __construct(private Function_Plan $plan, private Llvm_Contracts $contracts)
	{
	}

	public function read_operand(ast_expression $source): Plan_Value
	{
		return $this->operand($source);
	}

	public function capture_owner(ast_name_expression $source): Plan_Value
	{
		return $this->receiver($source, true);
	}

	public function capture_argument(ast_expression $argument, int $slot, bool $reference): Plan_Value
	{
		return $reference ? $this->plan->address($argument->local_binding()) : $this->operand($argument);
	}

	/** @param list<mixed> $arguments */
	public function invoke_selected(ast_function_declaration $method, mixed $receiver, array $arguments): Plan_Value
	{
		$value = $this->plan->temporary(Plan_Kind::integer);
		$this->plan->life->invoke($this->plan, new Plan_Call($value, $this->contracts->signature($method), [...$arguments, $receiver]));
		return $value;
	}

	public function store_and_return(ast_field_expression $target, mixed $value): void
	{
		$slot = $this->projection($target);
		$this->plan->steps[] = new Plan_Store($value, $slot);
		$this->plan->life->close($this->plan, 0);
		$this->plan->steps[] = new Plan_Return($value);
	}

	/** Honor prepared empty and required-owner conversions at every transport boundary. */
	public function converted(ast_expression $source, int $conversion, Plain_Layout|Owner_Layout|Native_Layout|null $layout, bool $initialize = false): Plan_Value
	{
		if ($conversion === value_conversion::identity) return $this->operand($source, $initialize);
		if ($conversion === value_conversion::numeric_floating && $source->type_def() === type_int64::instance()) {
			$value = $this->operand($source);
			$result = $this->plan->temporary(Plan_Kind::floating);
			$this->plan->steps[] = new Plan_Unary($result, 'sitofp', $value);
			return $result;
		}
		if ($conversion === (value_conversion::EXTRACT | value_conversion::identity) && Native_Layout::carrier($source->type_def()) !== null) {
			return $this->inspect_carrier($source, false);
		}
		if ($layout instanceof Native_Layout && str_starts_with($layout->prefix, 'nullable_')) {
			$slot = $layout->slot($this->plan);
			if ($conversion === value_conversion::empty_carrier && $source instanceof ast_keyword_expression) {
				$this->plan->steps[] = new Plan_Native($layout->prefix . '_default', [$slot]);
				return $slot;
			}
			if ($conversion === (value_conversion::WRAP | value_conversion::identity)) {
				$depth = count($this->plan->life->live);
				$value = $this->operand($source);
				if ($value->layout !== null) $this->plan->life->own($value, $this->plan);
				$this->plan->life->invoke($this->plan, new Plan_Native($layout->prefix . '_wrap', [$slot, $value]));
				$this->plan->life->close($this->plan, $depth);
				return $slot;
			}
		}
		if ($layout instanceof Interface_Layout) return $layout->convert($this->plan, $this, $source, $conversion);
		if (!$layout instanceof Owner_Layout) Function_Plan::unsupported($source);
		if ($conversion === value_conversion::empty_owner && $source instanceof ast_keyword_expression) return new Plan_Value(Plan_Kind::record, 'null', $layout);
		if ($conversion !== value_conversion::require_owner) Function_Plan::unsupported($source);
		$value = $this->operand($source);
		$this->plan->life->invoke($this->plan, new Plan_Native('require', [$value], $this->plan->temporary(Plan_Kind::address)));
		return $value;
	}

	/** Compare two captured native values and end both argument lifetimes before branching. */
	public function equal(ast_binary_expression $source, string $operation): Plan_Value
	{
		$depth = count($this->plan->life->live);
		$left = $this->operand($source->left);
		$this->plan->life->own($left, $this->plan);
		$right = $this->operand($source->right);
		$this->plan->life->own($right, $this->plan);
		$result = $this->plan->temporary(Plan_Kind::predicate);
		$this->plan->steps[] = new Plan_Native($operation, [$left, $right], $result);
		$this->plan->life->close($this->plan, $depth);
		return $result;
	}

	/** Observe one carrier. An owned temporary remains live until a checked extraction completes. */
	public function inspect_carrier(ast_expression $source, bool $presence, ?bool $matches = null): Plan_Value
	{
		$depth = count($this->plan->life->live);
		if ($source instanceof ast_name_expression && $source->local_binding() !== null) $slot = $this->plan->address($source->local_binding());
		else {
			$slot = $this->operand($source);
			$this->plan->life->own($slot, $this->plan);
		}
		$type = $source->type_def();
		$layout = $presence ? null : $this->contracts->layout($type->payload_type);
		$result = $layout instanceof Native_Layout ? $layout->slot($this->plan) : $this->plan->temporary($presence ? Plan_Kind::predicate : ($type->payload_type === type_float64::instance() ? Plan_Kind::floating : Plan_Kind::integer));
		$name = $slot->layout->prefix . ($matches !== null ? '_matches' : ($presence ? '_present' : '_get'));
		$args = $layout === null ? [$slot] : [$result, $slot];
		if ($matches !== null) $args[] = new Plan_Value(Plan_Kind::integer, $matches ? '1' : '0');
		$this->plan->life->invoke($this->plan, new Plan_Native($name, $args, $layout === null ? $result : null));
		$this->plan->life->close($this->plan, $depth);
		return $result;
	}

	public function layout(type_definition $type): Plain_Layout|Owner_Layout|Native_Layout|null
	{
		return $this->contracts->layout($type);
	}

	/** Capture operands at their evaluation points before planning any later effects. */
	public function operand(ast_expression $expression, bool $initialize = false): Plan_Value
	{
		$type = $expression->type_def();
		$layout = $type === type_int64::instance() ? null : $this->contracts->layout($type);
		if ($type !== type_float64::instance() && !$type instanceof type_void && $layout === null && !Llvm_Contracts::word($type)) Function_Plan::unsupported($expression);
		if ($type instanceof type_exception && ($message = Exception_Construction::message($expression)) !== null) {
			$depth = count($this->plan->life->live);
			$conversion = $expression instanceof ast_call_expression ? $expression->conversion(0) : value_conversion::identity;
			$text = $this->converted($message, $conversion, $this->layout(type_string::instance()));
			$this->plan->life->own($text, $this->plan);
			$source = $expression->source();
			$file = $source->logical_path ?? $source->path;
			$name = 'bytes_' . hash('sha256', $file);
			$this->plan->literals[$name] = $file;
			$error = $layout->slot($this->plan);
			$this->plan->life->invoke($this->plan, new Plan_Native('exception_init', [$error, $text,
				new Plan_Value(Plan_Kind::integer, (string)$source->location($expression->byte_start())['line']),
				new Plan_Value(Plan_Kind::address, '@' . $name), new Plan_Value(Plan_Kind::integer, (string)strlen($file))]));
			$this->plan->life->close($this->plan, $depth);
			return $error;
		}
		if ($expression instanceof ast_index_expression && (Native_Layout::collection($expression->receiver->type_def()) !== null)) {
			return Llvm_Vectors::read($this->plan, $this, $expression->receiver, $expression->index);
		}
		if ($expression instanceof ast_call_expression && $expression->cardinality !== null && Native_Layout::collection($expression->arguments[0]->type_def()) !== null) {
			return Llvm_Vectors::read($this->plan, $this, $expression->arguments[0], null, $expression->cardinality);
		}
		if ($layout instanceof Native_Layout && !$layout instanceof String_Layout && ($expression instanceof ast_collection_expression || $expression instanceof ast_struct_default)) {
			return Llvm_Vectors::literal($this->plan, $this, $expression, $layout);
		}
		if ($expression instanceof ast_field_expression) {
			if ($expression->is_dynamic_key()) Function_Plan::unsupported($expression);
			$depth = count($this->plan->life->live);
			$value = Llvm_Owners::copy($this->plan, $this->projection($expression));
			$this->plan->life->close($this->plan, $depth);
			return $value;
		}
		if ($layout instanceof String_Layout && !$expression instanceof ast_call_expression) return Llvm_Strings::make($this->plan, $this, $expression, $layout);
		if ($expression instanceof ast_ownership_expression && $layout instanceof Owner_Layout) return Llvm_Handles::observe($this->plan, $this, $expression, $layout);
		if ($expression instanceof ast_call_expression && ($binding = $expression->runtime_binding()) !== null && $binding->receiver_method
			&& ($binding->parameters[0] instanceof hash_type_definition && Native_Layout::collection($binding->parameters[0]) !== null) && in_array($binding->name(), ['has', 'remove', 'hash_contains'], true)) {
			return Llvm_Vectors::probe($this->plan, $this, $expression, $binding->name() === 'hash_contains' ? 'has' : $binding->name());
		}
		if ($expression instanceof ast_call_expression && ($binding = $expression->runtime_binding()) !== null && Fresh_Binding::accepts($binding, count($expression->runtime_operands()))) {
			return Fresh_Binding::invoke($this->plan, $this, $expression);
		}
		if ($expression instanceof ast_call_expression && $expression->runtime_binding() !== null && ($layout === null || $layout instanceof Owner_Layout)) {
			return Llvm_Handles::integer($this->plan, $this, $expression, $layout);
		}
		if ($layout instanceof Owner_Layout && $expression instanceof ast_struct_default) return new Plan_Value(Plan_Kind::record, 'null', $layout);
		if ($type instanceof shared_record_type_definition && ($expression instanceof ast_new_expression || ($expression instanceof ast_call_expression && $expression->constructed_record() !== null))) {
			return Llvm_Owners::construct($this->plan, $this, $this->contracts, $expression);
		}
		if ($expression instanceof ast_struct_default && $layout !== null) {
			if ($type instanceof record_type_definition && $type->declaration->data_constructor !== null) Function_Plan::unsupported($expression);
			if ($layout instanceof Plain_Layout && $layout->address_only) {
				$slot = Record_Values::slot($this->plan, $layout);
				Record_Values::initialize($this->plan, $slot);
				if ($layout->has_initializers) {
					$depth = count($this->plan->life->live);
					$this->plan->life->own($slot, $this->plan);
					Record_Values::literals($this->plan, $slot);
					$this->plan->life->close($this->plan, $depth, false);
				}
				return $slot;
			}
			$defaults = $layout->defaults();
			return new Plan_Value(Plan_Kind::record, $defaults, $layout);
		}
		if ($expression instanceof ast_name_expression && $expression->declaration() instanceof ast_enum_case && Llvm_Contracts::word($type)) {
			return new Plan_Value(Plan_Kind::integer, (string)$this->contracts->case_value($expression));
		}
		if ($expression instanceof ast_name_expression && $expression->declaration() instanceof ast_constant_declaration && is_int($n = $expression->declaration()->constant())) {
			return new Plan_Value(Plan_Kind::integer, (string)$n);
		}
		if ($expression instanceof ast_keyword_expression && $type === type_bool::instance()) return new Plan_Value(Plan_Kind::integer, $expression->constant() ? '1' : '0');
		if ($type === type_bool::instance() && ($expression instanceof ast_binary_expression || $expression instanceof ast_not_expression || $expression instanceof ast_isset_expression)) {
			$slot = $this->plan->temporary(Plan_Kind::address);
			$this->plan->slots[] = $slot;
			$id = $this->plan->label_id();
			(new Llvm_Control($this->plan, $this))->condition($expression, "true$id", "false$id");
			foreach (['true' => '1', 'false' => '0'] as $label => $bit) {
				$this->plan->steps[] = new Plan_Label($label . $id);
				$this->plan->steps[] = new Plan_Store(new Plan_Value(Plan_Kind::integer, $bit), $slot);
				$this->plan->steps[] = new Plan_Jump("bool$id");
			}
			$this->plan->steps[] = new Plan_Label("bool$id");
			return $this->plan->read($slot);
		}
		if ($expression instanceof ast_cast_expression && $type === type_float64::instance()) return $this->converted($expression->operand, $expression->conversion(), null);
		if ($expression instanceof ast_unary_expression && $type === type_float64::instance()) {
			$value = $this->operand($expression->operand);
			if ($expression->operator === unary_operator::positive) return $value;
			if ($expression->operator !== unary_operator::negative) Function_Plan::unsupported($expression);
			$result = $this->plan->temporary(Plan_Kind::floating);
			$this->plan->steps[] = new Plan_Unary($result, 'fneg', $value);
			return $result;
		}
		if ($expression instanceof ast_unary_expression && $type === type_int64::instance()) {
			$value = $this->operand($expression->operand);
			if ($expression->operator === unary_operator::positive) return $value;
			$result = $this->plan->temporary(Plan_Kind::integer);
			$flip = $expression->operator === unary_operator::bit_not;
			$this->plan->steps[] = new Plan_Binary($result, $flip ? 'xor' : 'sub', new Plan_Value(Plan_Kind::integer, $flip ? '-1' : '0'), $value);
			return $result;
		}
		if ($expression instanceof ast_float_expression) return Float_Constant::operand($expression->constant());
		if ($expression instanceof ast_integer_expression) return new Plan_Value(Plan_Kind::integer, (string)$expression->integer());
		if ($expression instanceof ast_name_expression) return Llvm_Owners::copy($this->plan, $this->plan->address($expression->local_binding()));
		if ($expression instanceof ast_binary_expression) return $this->binary($expression, Plan_Kind::integer);
		if (!$expression instanceof ast_call_expression || !$expression->has_direct_signature()
			|| $expression->runtime_binding() !== null
			|| !($function = $expression->implementation()) instanceof ast_function_declaration
			|| ($expression->unpacked ?? false)) Function_Plan::unsupported($expression);
		$depth = count($this->plan->life->live);
		if (!$function->has_receiver() && $expression->expression_qualified()) Function_Plan::unsupported($expression);
		if ($function->has_receiver() && Method_Dispatch::for_call($expression, $function) === Method_Dispatch::interface_slot) {
			$value = Interface_Layout::invoke($this->plan, $this, $this->contracts, $expression, $function, $initialize);
			$this->plan->life->close($this->plan, $depth);
			return $value;
		}
		if ($function->has_receiver() && Ownership_Walk::supports_receiver($expression, $function)) {
			$value = Ownership_Walk::selected($expression, $function, $this);
			$this->plan->life->close($this->plan, $depth);
			return $value;
		}
		$receiver = $function->has_receiver() ? $this->receiver($expression->receiver, Receiver_Lifetime::for_call($expression) === Receiver_Lifetime::saved_owner) : null;
		$value = Llvm_Calls::plan($this->plan, $this, $this->contracts->signature($function), $expression, $initialize, $receiver);
		$this->plan->life->close($this->plan, $depth);
		return $value;
	}

	/** Pin an effectful receiver before evaluating arguments or the assignment RHS. */
	private function receiver(ast_expression $expression, bool $pin): Plan_Value
	{
		if ($expression instanceof ast_this_expression) return $this->plan->receiver;
		if ($expression instanceof ast_field_expression && !$expression->is_dynamic_key()) $slot = $this->projection($expression, $pin);
		elseif ($expression instanceof ast_name_expression) $slot = $this->plan->address($expression->local_binding());
		elseif ($expression instanceof ast_call_expression || $expression instanceof ast_index_expression || $expression instanceof ast_new_expression) {
			$slot = Llvm_Owners::stage($this->plan, $this->operand($expression));
			$pin = false;
		} else Function_Plan::unsupported($expression);
		if (!$slot->layout instanceof Owner_Layout) return $slot;
		if (!$expression->type_def() instanceof shared_record_type_definition) Function_Plan::unsupported($expression);
		$value = $pin ? Llvm_Owners::copy($this->plan, $slot) : $this->plan->read($slot);
		if ($pin) Llvm_Owners::stage($this->plan, $value);
		$root = $this->plan->temporary(Plan_Kind::address, $this->contracts->layout($expression->type_def()->payload));
		$this->plan->life->invoke($this->plan, new Plan_Native('require', [$value], $root));
		return $root;
	}

	/** Project a field through a checked receiver. */
	public function projection(ast_field_expression $field, bool $pin = false): Plan_Value
	{
		$root = $this->receiver($field->receiver, $pin);
		$index = array_search($field->field, array_keys($root->layout?->fields ?? []), true);
		if ($index === false) Function_Plan::unsupported($field);
		return Record_Values::field($this->plan, $root, $index);
	}

	/** Select arithmetic and comparisons using the prepared execution type. */
	public function binary(ast_binary_expression $expression, Plan_Kind $kind): Plan_Value
	{
		if ($expression->execution_type() === type_float64::instance()) return Llvm_Floating::binary($this->plan, $this, $expression, $kind);
		if (!Llvm_Contracts::word($expression->execution_type()) || $expression->left_conversion !== value_conversion::identity
			|| $expression->right_conversion !== value_conversion::identity
			|| ($expression instanceof ast_key_comparison && $expression->tests_key())) Function_Plan::unsupported($expression);
		return $this->calculate($expression, $expression->operator, $kind, $this->operand($expression->left), $this->operand($expression->right));
	}

	/** Consume two captured operands after applying the prepared evaluation order. */
	public function calculate(ast_node $site, binary_operator $operator, Plan_Kind $kind, Plan_Value $left, Plan_Value $right): Plan_Value
	{
		$native = match ($operator) {
			binary_operator::divide => 'divide', binary_operator::remainder => 'remainder',
			binary_operator::shift_left => 'shift_left', binary_operator::shift_right => 'shift_right', default => null,
		};
		if ($native !== null && $kind === Plan_Kind::integer) {
			$args = [$left, $right];
			$result = $this->plan->temporary($kind);
			$this->plan->life->invoke($this->plan, new Plan_Native($native, $args, $result));
			return $result;
		}
		$op = match ($operator) {
			binary_operator::bit_and => 'and', binary_operator::bit_or => 'or', binary_operator::bit_xor => 'xor',
			binary_operator::add => 'add', binary_operator::subtract => 'sub', binary_operator::multiply => 'mul',
			binary_operator::less => 'slt', binary_operator::less_equal => 'sle',
			binary_operator::greater => 'sgt', binary_operator::greater_equal => 'sge',
			binary_operator::identical, binary_operator::equal => 'eq',
			binary_operator::not_identical, binary_operator::not_equal => 'ne',
			default => Function_Plan::unsupported($site),
		};
		if (in_array($op, ['add', 'sub', 'mul', 'and', 'or', 'xor'], true) !== ($kind === Plan_Kind::integer)) Function_Plan::unsupported($site);
		$result = $this->plan->temporary($kind);
		$this->plan->steps[] = new Plan_Binary($result, $op, $left, $right);
		return $result;
	}
}
