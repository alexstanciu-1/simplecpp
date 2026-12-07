<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../middleware/exception.php';
require_once __DIR__ . '/floating.php';
require_once __DIR__ . '/data.php';
require_once __DIR__ . '/selection.php';

/** Evaluate operands and field projections into one function plan. */
final class Llvm_Expressions implements Ownership_Backend
{
	/** PROPERTIES */
	/** @var array<int,array{ast_lambda_expression,Function_Abi,list<Plan_Value>}> Direct lexical closure environments. */
	private array $closures = [];
	private ?ast_expression $guarded_receiver = null;
	private ?Plan_Value $guarded_payload = null;

	/** CONSTRUCTOR */
	public function __construct(private Function_Plan $plan, private Llvm_Contracts $contracts)
	{
	}

	/** METHODS */
	/** Capture once at declaration. Borrowed slots stay with their lexical owner. */
	public function capture_lambda(ast_local_declaration $local): void
	{
		$lambda = $local->initializer;
		$name = 'closure_' . $this->plan->name . '_' . $local->storage_id();
		$abi = $this->contracts->signature($lambda, $name, $this->plan->receiver?->layout);
		$captures = [];
		Closure_Captures::emit($lambda, function(ast_closure_capture $capture, ast_local_binding $origin, bool $borrow) use (&$captures): void {
			$captures[] = $borrow ? $this->plan->address($origin)
				: Llvm_Owners::stage($this->plan, $this->to_type($capture->initializer, $capture->initialization(), $capture->type_def()));
		});
		if ($lambda->type_def()->borrows_receiver) $captures[] = $this->plan->receiver;
		$this->closures[spl_object_id($local)] = [$lambda, $abi, $captures];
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

	public function capture_field_reference(ast_field_expression $field, int $slot): Plan_Value
	{
		return $this->projection($field, true);
	}

	/** @param list<mixed> $arguments */
	public function invoke_selected(ast_function_declaration $method, mixed $receiver, array $arguments): Plan_Value
	{
		$receiver = $this->declaring_receiver($receiver, $method);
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

	/** Typed destinations distinguish boolean and integer extraction even when both travel in one word. */
	public function to_type(ast_expression $source, int $conversion, type_definition $destination, bool $initialize = false): Plan_Value
	{
		if ($destination instanceof owned_callable_type && $conversion === value_conversion::identity && !$source->type_def() instanceof owned_callable_type) {
			$pointer = $this->to_type($source, $conversion, $destination->signature);
			$slot = $this->layout($destination)->slot($this->plan);
			$this->plan->steps[] = new Plan_Native('callable_init', [$slot, $pointer]);
			return $slot;
		}
		if ($destination instanceof callback_type_definition && $conversion === value_conversion::identity) {
			if ($source instanceof ast_callable_reference) {
				$abi = $this->contracts->signature($source->implementation());
				$this->plan->function_addresses[$abi->name] = $abi->declaration;
			} elseif ($source instanceof ast_lambda_expression && $source->type_def()->admits_pointer()) {
				$abi = $this->contracts->signature($source, 'closure_inline_' . $this->plan->name . '_' . $source->start);
			} elseif ($source instanceof ast_name_expression && $source->type_def() instanceof lambda_type_definition && $source->type_def()->admits_pointer()) {
				[, $abi] = $this->closures[spl_object_id($source->local_def())];
			} else return $this->operand($source);
			return new Plan_Value(Plan_Kind::function_pointer, '@' . $abi->name);
		}
		if ($source->type_def() instanceof boxed_type_definition && in_array($conversion, [value_conversion::unbox_explicit, value_conversion::unbox_typed, value_conversion::unbox_assignment], true)) {
			return Llvm_Boxed::extract($this->plan, $this, $source, $conversion, $destination);
		}
		return $this->converted($source, $conversion, $this->layout($destination), $initialize, Plan_Kind::scalar($destination));
	}

	/** Honor prepared empty and required-owner conversions at every transport boundary. */
	public function converted(ast_expression $source, int $conversion, Plain_Layout|Owner_Layout|Native_Layout|null $layout, bool $initialize = false, Plan_Kind $scalar = Plan_Kind::integer): Plan_Value
	{
		if ($conversion === value_conversion::box_scalar && $layout instanceof Native_Layout) return Llvm_Boxed::scalar($this->plan, $this, $source, $layout);
		if ($conversion === value_conversion::boolean_integer || $conversion === value_conversion::identity) return $this->operand($source, $initialize);
		if (in_array($conversion, [value_conversion::owner_view, value_conversion::require_owner_view], true) && $layout instanceof Native_Layout && $layout->prefix === 'exception'
			&& $source->type_def() instanceof shared_record_type_definition && $source->type_def()->payload->exception_descendant()) {
			$value = $this->operand($source);
			if ($conversion === value_conversion::require_owner_view) $this->plan->life->invoke($this->plan, new Plan_Native('require', [$value], $this->plan->temporary(Plan_Kind::address)));
			$error = $layout->slot($this->plan);
			$this->plan->steps[] = new Plan_Native('exception_adopt', [$error, $value]);
			return $error;
		}
		if ($conversion === value_conversion::integer_widen && $scalar === Plan_Kind::integer && $source instanceof ast_name_expression
			&& ($constant = $source->declaration()) instanceof ast_constant_declaration && is_int($n = $constant->constant())) {
			if ($source instanceof ast_qualified_data) $this->discard($source->receiver);
			return new Plan_Value(Plan_Kind::integer, (string)$n);
		}
		if ($conversion === value_conversion::decimal_literal) {
			return new Plan_Value(Plan_Kind::integer, (string)type_int64::instance()->evaluate_constant($conversion, $source));
		}
		if (($conversion & ~value_conversion::EXTRACT) === value_conversion::decimal_text) {
			$depth = count($this->plan->life->live);
			$text = ($conversion & value_conversion::EXTRACT) ? $this->inspect_carrier($source, false) : $this->operand($source);
			$this->plan->life->own($text, $this->plan);
			$result = $this->plan->temporary(Plan_Kind::integer);
			$this->plan->life->invoke($this->plan, new Plan_Native('parse_decimal_int64', [$text], $result));
			$this->plan->life->close($this->plan, $depth);
			return $result;
		}
		if ($scalar === Plan_Kind::integer && $source->type_def() === type_float64::instance()
			&& in_array($conversion, [value_conversion::floating_integer_proven, value_conversion::floating_integer_checked], true)) {
			$input = $this->operand($source);
			$result = $this->plan->temporary(Plan_Kind::integer);
			if ($conversion === value_conversion::floating_integer_checked) $this->plan->life->invoke($this->plan, new Plan_Native('checked_float64_to_int64', [$input], $result));
			else $this->plan->steps[] = new Plan_Unary($result, 'fptosi', $input);
			return $result;
		}
		if (in_array($scalar, [Plan_Kind::uint8, Plan_Kind::uint32], true) && $source->type_def() === type_int64::instance()
			&& in_array($conversion, [value_conversion::integer_proven, value_conversion::integer_checked], true)) {
			return $this->narrow_integer($this->operand($source), $scalar, $conversion);
		}
		if (in_array($source->type_def(), [type_uint8::instance(), type_uint32::instance()], true) && $conversion === value_conversion::integer_widen && $scalar === Plan_Kind::integer) {
			$input = $this->operand($source);
			$result = $this->plan->temporary(Plan_Kind::integer);
			$this->plan->steps[] = new Plan_Unary($result, 'zext', $input);
			return $result;
		}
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
				$layout->initialize($this->plan, $slot);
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
		if (in_array($conversion, [value_conversion::intersection_base, value_conversion::intersection_capability, value_conversion::guarded_intersection], true)) {
			if (!$layout instanceof Owner_Layout) Function_Plan::unsupported($source);
			$value = $this->operand($source);
			if (!$value->layout instanceof Owner_Layout) Function_Plan::unsupported($source);
			return new Plan_Value(Plan_Kind::record, $value->name, $layout);
		}
		if (!$layout instanceof Owner_Layout) Function_Plan::unsupported($source);
		if ($conversion === value_conversion::empty_owner && $source instanceof ast_keyword_expression) return new Plan_Value(Plan_Kind::record, 'null', $layout);
		if (in_array($conversion, [value_conversion::owner_view, value_conversion::require_owner_view], true)
			&& ($source->type_def() instanceof shared_record_type_definition || $source->type_def() instanceof class_union_type_definition) && $this->layout($source->type_def()) instanceof Owner_Layout && $layout->family === 'shared') {
			$value = $this->operand($source);
			if ($conversion === value_conversion::require_owner_view) $this->plan->life->invoke($this->plan, new Plan_Native('require', [$value], $this->plan->temporary(Plan_Kind::address)));
			return new Plan_Value(Plan_Kind::record, $value->name, $layout);
		}
		if ($conversion !== value_conversion::require_owner) Function_Plan::unsupported($source);
		$value = $this->operand($source);
		$this->plan->life->invoke($this->plan, new Plan_Native('require', [$value], $this->plan->temporary(Plan_Kind::address)));
		return $value;
	}

	/** Compare two captured native values and end both argument lifetimes before branching. */
	public function comparison(ast_binary_expression $source, string $operation, Plan_Kind $kind = Plan_Kind::predicate, bool $reverse = false): Plan_Value
	{
		$depth = count($this->plan->life->live);
		$left = $this->converted($source->left, $source->left_conversion, $this->layout($source->execution_type()));
		$this->plan->life->own($left, $this->plan);
		$right = $this->converted($source->right, $source->right_conversion, $this->layout($source->execution_type()));
		$this->plan->life->own($right, $this->plan);
		$result = $this->plan->temporary($kind);
		$call = new Plan_Native($operation, $reverse ? [$right, $left] : [$left, $right], $result);
		if ($source->execution_type() instanceof boxed_type_definition) $this->plan->life->invoke($this->plan, $call);
		else $this->plan->steps[] = $call;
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

	/** Keep the evaluated source alive across the test or throwing cast. */
	public function view_operand(ast_expression $source, View_Input $input): Plan_Value
	{
		if ($input === View_Input::owned_value) return $this->operand($source);
		$slot = $this->plan->address($source->local_binding());
		return $slot->layout instanceof Owner_Layout ? $this->plan->read($slot) : $slot;
	}

	/** Protect an evaluated temporary until the checked view succeeds or unwinds. */
	private function checked_access(ast_object_access_expression $site, Plan_Value $value, View_Input $input, View_Result $result): Plan_Value
	{
		$depth = count($this->plan->life->live);
		if ($input === View_Input::owned_value) Llvm_Owners::stage($this->plan, $value);
		$view = Llvm_Owners::access($this->plan, $this, $site, $value, $result);
		// The invoke recorded the staged cleanup on unwind. The success edge transferred it.
		if ($result === View_Result::transfer) $this->plan->life->close($this->plan, $depth, false);
		return $view;
	}

	/** Capture operands at their evaluation points before planning any later effects. */
	public function operand(ast_expression $expression, bool $initialize = false): Plan_Value
	{
		$type = $expression->type_def();
		$layout = $type === type_int64::instance() ? null : $this->contracts->layout($type);
		if (Plan_Kind::scalar($type) === Plan_Kind::integer && !$type instanceof type_void && $layout === null && !Llvm_Contracts::word($type)) Function_Plan::unsupported($expression);
		if ($expression instanceof ast_name_expression && ($published = $expression->declaration()) instanceof runtime_integer_constant) {
			return new Plan_Value(Plan_Kind::integer, (string)$published->value);
		}
		if ($expression instanceof ast_name_expression && ($constant = $expression->declaration()) instanceof ast_constant_declaration) {
			if ($expression instanceof ast_qualified_data) $this->discard($expression->receiver);
			if ($layout instanceof String_Layout) return $this->to_type($constant->initializer, $constant->initialization(), $type);
			$n = $constant->constant();
			if (is_float($n)) return Float_Constant::operand($n);
			if (is_int($n) || is_bool($n)) return new Plan_Value(Plan_Kind::scalar($type), (string)(int)$n);
			Function_Plan::unsupported($expression);
		}
		if ($expression instanceof ast_name_expression && $expression->declaration() instanceof ast_global_declaration) {
			return Llvm_Owners::copy($this->plan, $this->global_place($expression));
		}
		if ($expression instanceof ast_object_access_expression) {
			$depth = count($this->plan->life->live);
			$result = Owning_View::access($expression, $this->view_operand(...), $this->checked_access(...));
			$this->plan->life->close($this->plan, $depth);
			return $result;
		}
		if ($expression instanceof ast_nullsafe_member) return $this->nullsafe($expression, $layout);
		if ($expression instanceof ast_name_expression && ($location = $expression->declaration()) instanceof php_source_path) {
			$path = $this->contracts->source_path($location, $expression) . "\0";
			$name = 'bytes_' . hash('sha256', $path);
			$this->plan->literals[$name] = $path;
			$result = $layout->slot($this->plan);
			$this->plan->life->invoke($this->plan, new Plan_Native('source_path', [$result, new Plan_Value(Plan_Kind::address, '@' . $name)]));
			return $result;
		}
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
		if (($expression instanceof ast_collection_expression || $expression instanceof ast_keyed_collection_expression) && $expression->record_call !== null) {
			return Llvm_Data::make($this->plan, $this, $this->contracts, $expression->record_call, $type, $initialize);
		}
		if ($expression instanceof ast_keyed_collection_expression && $type instanceof boxed_type_definition) return Llvm_Boxed::keyed($this->plan, $this, $expression, $layout);
		if ($expression instanceof ast_keyed_collection_expression && $type instanceof hash_type_definition && $layout instanceof Native_Layout) {
			return Llvm_Vectors::keyed_literal($this->plan, $this, $expression, $layout);
		}
		if ($expression instanceof ast_index_expression && $expression->receiver->type_def() === type_string::instance()) {
			return Llvm_Strings::index($this->plan, $this, $expression);
		}
		if ($expression instanceof ast_index_expression && $expression->receiver->type_def() instanceof boxed_type_definition) {
			return Llvm_Boxed::read($this->plan, $this, $expression);
		}
		if ($expression instanceof ast_cast_expression && $expression->operand->type_def() instanceof boxed_type_definition) {
			return $this->to_type($expression->operand, $expression->conversion(), $type);
		}
		if ($expression instanceof ast_index_expression && (Native_Layout::collection($expression->receiver->type_def()) !== null)) {
			return Llvm_Vectors::read($this->plan, $this, $expression->receiver, $expression->index,
				guarded_field: Guarded_Index::field($expression, $this->guarded_receiver));
		}
		if ($expression instanceof ast_call_expression && $expression->cardinality !== null && $expression->arguments[0]->type_def() instanceof boxed_type_definition) {
			$depth = count($this->plan->life->live);
			$slot = $this->operand($expression->arguments[0]);
			$this->plan->life->own($slot, $this->plan);
			$result = $this->plan->temporary(Plan_Kind::integer);
			$this->plan->life->invoke($this->plan, new Plan_Native($slot->layout->prefix . '_' . $expression->cardinality->name, [$slot], $result));
			$this->plan->life->close($this->plan, $depth);
			return $result;
		}
		if ($expression instanceof ast_call_expression && $expression->cardinality !== null && Native_Layout::collection($expression->arguments[0]->type_def()) !== null) {
			return Llvm_Vectors::read($this->plan, $this, $expression->arguments[0], null, $expression->cardinality);
		}
		if ($type instanceof boxed_type_definition && $expression instanceof ast_collection_expression) {
			return Llvm_Boxed::literal($this->plan, $this, $expression, $layout);
		}
		if ($layout instanceof Native_Layout && !$layout instanceof String_Layout && ($expression instanceof ast_collection_expression || $expression instanceof ast_struct_default)) {
			return Llvm_Vectors::literal($this->plan, $this, $expression, $layout);
		}
		if ($expression instanceof ast_field_expression) {
			if ($expression->is_dynamic_key()) return Llvm_Boxed::read($this->plan, $this, $expression);
			$depth = count($this->plan->life->live);
			$value = Llvm_Owners::copy($this->plan, $this->projection($expression));
			$this->plan->life->close($this->plan, $depth);
			return $value;
		}
		if ($expression instanceof ast_binary_expression && $expression->operator === binary_operator::coalesce) {
			return Llvm_Selection::coalesce($this->plan, $this, $expression);
		}
		if ($expression instanceof ast_ternary_expression) {
			return Llvm_Selection::ternary($this->plan, $this, $expression, $layout);
		}
		if ($expression instanceof ast_match_expression) return Llvm_Selection::matched($this->plan, $this, $expression, $layout);
		if ($layout instanceof String_Layout && !$expression instanceof ast_call_expression) return Llvm_Strings::make($this->plan, $this, $expression, $layout);
		if ($expression instanceof ast_ownership_expression) return Llvm_Handles::observe($this->plan, $this, $expression, $layout);
		if ($expression instanceof ast_call_expression && ($binding = $expression->runtime_binding()) !== null && $binding->receiver_method
			&& $binding->name() === 'is_empty' && $binding->parameters[0] instanceof weak_record_type_definition) {
			return Llvm_Handles::empty_observer($this->plan, $this, $expression->runtime_operands()[0]);
		}
		if ($expression instanceof ast_call_expression && ($binding = $expression->runtime_binding()) !== null && $binding->receiver_method
			&& ($collection = Native_Layout::collection($binding->parameters[0])) !== null
			&& (($collection === 'hash_record' && in_array($binding->name(), ['clear', 'reserve'], true))
				|| ($collection === 'vector_record' && in_array($binding->name(), ['clear', 'reserve', 'capacity', 'compact'], true)))) {
			return Llvm_Vectors::storage_method($this->plan, $this, $expression, $binding->name());
		}
		if ($expression instanceof ast_call_expression && ($binding = $expression->runtime_binding()) !== null && $binding->receiver_method
			&& ($binding->parameters[0] instanceof hash_type_definition && Native_Layout::collection($binding->parameters[0]) !== null) && in_array($binding->name(), ['has', 'remove', 'hash_contains'], true)) {
			return Llvm_Vectors::probe($this->plan, $this, $expression, $binding->name() === 'hash_contains' ? 'has' : $binding->name());
		}
		if ($expression instanceof ast_call_expression && ($binding = $expression->runtime_binding()) !== null && $binding->receiver_method
			&& $binding->name() === 'hash_get_or_null' && $binding->parameters[0] instanceof hash_type_definition
			&& Native_Layout::record_map($binding->parameters[0]) && $layout instanceof Owner_Layout) {
			return Llvm_Vectors::probe($this->plan, $this, $expression, 'get_or_null');
		}
		if ($expression instanceof ast_call_expression && $expression->runtime_binding()?->name() === 'enum_value') {
			[$input] = $expression->runtime_operands();
			if ($input->type_def() instanceof enum_type_definition && $input->type_def()->backing() === type_int64::instance()) return $this->operand($input);
			Function_Plan::unsupported($expression);
		}
		if ($expression instanceof ast_call_expression && ($predicate = $expression->runtime_binding()) instanceof prepared_kind_predicate) {
			if ($predicate->answer === null) {
				$argument = $expression->arguments[0];
				if (!$argument->type_def() instanceof boxed_type_definition) Function_Plan::unsupported($argument);
				$depth = count($this->plan->life->live);
				$slot = $this->operand($argument);
				$this->plan->life->own($slot, $this->plan);
				$result = $this->plan->temporary(Plan_Kind::integer);
				$this->plan->steps[] = new Plan_Native($slot->layout->prefix . '_is_' . $predicate->kind->name, [$slot], $result);
				$this->plan->life->close($this->plan, $depth);
				return $result;
			}
			$argument = $expression->arguments[0];
			if ($argument->type_def() !== type_null::instance()) {
				$value = $this->operand($argument);
				if ($value->layout !== null) Llvm_Owners::stage($this->plan, $value);
			} elseif (!$argument instanceof ast_keyword_expression) Function_Plan::unsupported($argument);
			return new Plan_Value(Plan_Kind::integer, $predicate->answer ? '1' : '0');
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
		if ($layout instanceof Plain_Layout && $type instanceof record_type_definition && $type->constructor() !== null
			&& ($expression instanceof ast_struct_default || ($expression instanceof ast_call_expression && $expression->constructed_record() !== null))) {
			return Record_Values::construct($this->plan, $this, $this->contracts, $expression, $type->constructor(), $layout, $initialize);
		}
		if ($expression instanceof ast_struct_default && $layout !== null) {
			if ($type instanceof record_type_definition && $type->declaration->data_constructor !== null) Function_Plan::unsupported($expression);
			if ($layout instanceof Plain_Layout && $layout->address_only) {
				$slot = Record_Values::slot($this->plan, $layout);
				Record_Values::initialize($this->plan, $slot);
				if ($layout->has_initializers) {
					$depth = count($this->plan->life->live);
					$this->plan->life->own($slot, $this->plan);
					Record_Values::initialize_members($this->plan, $this, $this->contracts, $slot);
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

		if ($expression instanceof ast_keyword_expression && $type === type_bool::instance()) return new Plan_Value(Plan_Kind::integer, $expression->constant() ? '1' : '0');
		if ($type === type_bool::instance() && ($expression instanceof ast_binary_expression || $expression instanceof ast_comparison_chain || $expression instanceof ast_not_expression || $expression instanceof ast_isset_expression)) {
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
		if ($expression instanceof ast_cast_expression && ($type === type_float64::instance() || $type === type_uint32::instance() || $type === type_uint8::instance() || $type === type_int64::instance())) {
			return $this->converted($expression->operand, $expression->conversion(), null, scalar: Plan_Kind::scalar($type));
		}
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
		if ($expression instanceof ast_name_expression) {
			$binding = $expression->local_binding();
			$slot = $this->plan->address($binding);
			$stored = $binding->type_def();
			if ($stored instanceof intersection_type_definition && Owning_View::occurrence($stored, $type) === value_conversion::intersection_capability) {
				// The slot owns the base throughout selection. Acquire the capability only after its check.
				return $layout->select($this->plan, $this->plan->read($slot), View_Result::acquire, required: true);
			}
			$value = Llvm_Owners::copy($this->plan, $slot);
			// Preparation may narrow this occurrence to one arm while the slot keeps its union type.
			if ($binding->type_def() instanceof class_union_type_definition && $type instanceof shared_record_type_definition && $layout instanceof Owner_Layout) {
				return new Plan_Value(Plan_Kind::record, $value->name, $layout);
			}
			return $value;
		}
		if ($expression instanceof ast_binary_expression) return $this->binary($expression, Plan_Kind::integer);
		if (!$expression instanceof ast_call_expression) Function_Plan::unsupported($expression);
		return $this->direct_call($expression, $initialize);
	}

	/** Preparation proves that a returned reference originates at a caller-owned writable parameter. */
	public function reference(ast_expression $source): Plan_Value
	{
		if ($source instanceof ast_name_expression) return $this->plan->address($source->local_binding());
		if (!$source instanceof ast_call_expression || $source->reference_origin() === null) Function_Plan::unsupported($source);
		return $this->direct_call($source, false, true);
	}

	/** Select the receiver and emit the prepared call, preserving a borrowed result when requested. */
	private function direct_call(ast_call_expression $expression, bool $initialize, bool $borrow = false): Plan_Value
	{
		$binding = $expression->callable_binding();
		$stored = $expression->qualifier === call_qualifier::stored_value ? $expression->receiver : null;
		$type = $stored?->type_def() ?? $binding?->type_def();
		if ($type instanceof owned_callable_type) {
			$signature = $type->signature;
			$depth = count($this->plan->life->live);
			if (Call_Arguments::snapshot_callable($expression, $signature)) {
				$slot = $stored !== null ? $this->operand($stored) : Llvm_Owners::copy($this->plan, $this->plan->address($binding));
				$this->plan->life->own($slot, $this->plan);
			} else $slot = $this->plan->address($binding);
			$result = Llvm_Calls::plan($this->plan, $this, $this->contracts->callback($signature, $expression), $expression, $initialize,
				borrow: $borrow, callable: $signature, owned_target: $slot);
			$this->plan->life->close($this->plan, $depth);
			return $result;
		}
		if ($binding?->type_def() instanceof callback_type_definition) {
			$type = $binding->type_def();
			$target = $this->plan->read($this->plan->address($binding));
			return Llvm_Calls::plan($this->plan, $this, $this->contracts->callback($type, $expression), $expression, $initialize,
				target: $target, borrow: $borrow, callable: $type);
		}
		if ($binding !== null && isset($this->closures[spl_object_id($binding)])) {
			[$lambda, $abi, $captures] = $this->closures[spl_object_id($binding)];
			return Llvm_Calls::plan($this->plan, $this, $abi, $expression, $initialize, borrow: $borrow, captures: $captures, callable: $lambda);
		}
		if (!$expression->has_direct_signature()
			|| $expression->runtime_binding() !== null
			|| !($function = $expression->implementation()) instanceof ast_function_declaration) Function_Plan::unsupported($expression);
		$depth = count($this->plan->life->live);
		if (!$function->has_receiver() && $expression->expression_qualified()) $this->discard($expression->receiver);
		$dispatch = Method_Dispatch::for_call($expression, $function);
		if ($dispatch === Method_Dispatch::virtual_slot) {
			$value = Llvm_Virtual::invoke($this->plan, $this, $this->contracts, $expression, $function, $initialize, $borrow);
			$this->plan->life->close($this->plan, $depth);
			return $value;
		}
		if ($dispatch === Method_Dispatch::interface_slot) {
			$value = Interface_Layout::invoke($this->plan, $this, $this->contracts, $expression, $function, $initialize);
			$this->plan->life->close($this->plan, $depth);
			return $value;
		}
		if ($function->has_receiver() && Ownership_Walk::supports_receiver($expression, $function)) {
			$value = Ownership_Walk::selected($expression, $function, $this);
			$this->plan->life->close($this->plan, $depth);
			return $value;
		}
		$receiver = null;
		if ($function->has_receiver()) {
			$lifetime = Receiver_Lifetime::for_call($expression);
			$receiver = $lifetime === Receiver_Lifetime::current_instance ? $this->plan->receiver
				: $this->receiver($expression->receiver, $lifetime === Receiver_Lifetime::saved_owner);
			$receiver = $this->declaring_receiver($receiver, $function);
		}
		$value = Llvm_Calls::plan($this->plan, $this, $this->contracts->signature($function), $expression, $initialize, $receiver, borrow: $borrow);
		$this->plan->life->close($this->plan, $depth);
		return $value;
	}

	/** An ordinary predicate call in an echoed ternary keeps its argument temporaries through printing. */
	public function echo_operand(ast_expression $value): Plan_Value
	{
		if ($value instanceof ast_ternary_expression && $value->when_true !== null
			&& ($call = $value->condition) instanceof ast_call_expression && $call->has_direct_signature()
			&& !($call->unpacked ?? false) && $call->receiver === null && $call->type_def() === type_bool::instance()
			&& ($function = $call->implementation()) instanceof ast_function_declaration && !$function->has_receiver()) {
			$condition = Llvm_Calls::plan($this->plan, $this, $this->contracts->signature($function), $call, false, keep_arguments: true);
			return Llvm_Selection::ternary($this->plan, $this, $value, $this->layout($value->type_def()), $condition);
		}
		return $this->operand($value);
	}

	/** Release a discarded expression at the end of its evaluation. */
	public function discard(ast_expression $expression): void
	{
		$value = $this->operand($expression);
		if ($value->layout instanceof Native_Layout) $this->plan->steps[] = new Plan_Native($value->layout->drop, [$value]);
		elseif ($value->layout instanceof Owner_Layout || $value->layout?->members) {
			$depth = count($this->plan->life->live);
			Llvm_Owners::stage($this->plan, $value);
			$this->plan->life->close($this->plan, $depth);
		}
	}

	/** Pin an effectful receiver before evaluating arguments or the assignment RHS. */
	private function receiver(ast_expression $expression, bool $pin): Plan_Value
	{
		if ($expression === $this->guarded_receiver) return $this->guarded_payload;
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

	/** Capture the guarded owner once and evaluate the entire member run only on the present edge. */
	public function nullsafe(ast_nullsafe_member $source, Native_Layout|Owner_Layout|Plain_Layout|null $layout, bool $keep_receiver = false): Plan_Value
	{
		$receiver = $source->guarded_member->receiver;
		$type = $receiver->type_def();
		if (!$type instanceof shared_record_type_definition || !$this->layout($type) instanceof Owner_Layout
			|| ($layout === null && $source->type_def() !== type_void::instance())
			|| ($layout instanceof Native_Layout && Native_Layout::carrier($source->type_def()) === null)
			|| $layout instanceof Plain_Layout) Function_Plan::unsupported($source);
		$plan = $this->plan;
		$depth = count($plan->life->live);
		$owner = $this->operand($receiver);
		Llvm_Owners::stage($plan, $owner);
		$id = $plan->label_id();
		$result = $layout instanceof Native_Layout ? $layout->slot($plan) : $plan->temporary(Plan_Kind::address, $layout);
		if ($layout instanceof Owner_Layout) $plan->slots[] = $result;
		$test = $plan->temporary(Plan_Kind::predicate);
		$plan->steps[] = new Plan_Native('present', [$owner], $test);
		$plan->steps[] = new Plan_Branch($test, "member$id", "absent$id");
		$plan->steps[] = new Plan_Label("member$id");
		$payload = $plan->temporary(Plan_Kind::address, $this->layout($type->payload));
		$plan->steps[] = new Plan_Native('payload', [$owner], $payload);
		[$outer, $place] = [$this->guarded_receiver, $this->guarded_payload];
		$this->guarded_receiver = $receiver;
		$this->guarded_payload = $payload;
		try {
			$value = $this->converted($source->operand, $source->conversion, $layout);
		} finally {
			$this->guarded_receiver = $outer;
			$this->guarded_payload = $place;
		}
		if ($layout instanceof Native_Layout) $plan->steps[] = new Plan_Native($layout->prefix . '_return', [$result, $value]);
		elseif ($layout !== null) $plan->steps[] = new Plan_Store($value, $result);
		$plan->steps[] = new Plan_Jump("guard_end$id");
		$plan->steps[] = new Plan_Label("absent$id");
		if ($layout instanceof Native_Layout) $layout->initialize($plan, $result);
		elseif ($layout !== null) $plan->steps[] = new Plan_Store(new Plan_Value(Plan_Kind::record, 'null', $layout), $result);
		$plan->steps[] = new Plan_Jump("guard_end$id");
		$plan->steps[] = new Plan_Label("guard_end$id");
		if (!$keep_receiver) $plan->life->close($plan, $depth);
		return $layout instanceof Native_Layout ? $result : ($layout !== null ? $plan->read($result) : new Plan_Value(Plan_Kind::integer, '0'));
	}

	/** Each single base is the first embedded member. Select the prepared method's declaring layout. */
	private function declaring_receiver(Plan_Value $receiver, ast_function_declaration $method): Plan_Value
	{
		$declaring = $this->contracts->layout($method->parent->definition);
		while ($receiver->layout !== $declaring) {
			if (!$receiver->layout instanceof Plain_Layout || $receiver->layout->base === null) Function_Plan::unsupported($method);
			$receiver = Record_Values::field($this->plan, $receiver, 0);
		}
		return $receiver;
	}

	/** Evaluate any expression qualifier once before reading or writing type-owned storage. */
	public function global_place(ast_name_expression $source): Plan_Value
	{
		if ($source instanceof ast_qualified_data) $this->discard($source->receiver);
		$global = $source->declaration();
		if (!$global instanceof ast_global_declaration) Function_Plan::unsupported($source);
		$slot = Llvm_Globals::slot($global, $this->contracts);
		$this->plan->globals[substr($slot->name, 1)] = "$slot->name = external global " . ($slot->layout?->type ?? $slot->pointee->ir()) . "\n";
		return $slot;
	}

	/** Project a field through a checked receiver. */
	public function projection(ast_field_expression $field, bool $pin = false): Plan_Value
	{
		$root = $this->receiver($field->receiver, $pin);
		while (($index = array_search($field->field, array_keys($root->layout?->fields ?? []), true)) === false) {
			if (!$root->layout instanceof Plain_Layout || $root->layout->base === null) Function_Plan::unsupported($field);
			$root = Record_Values::field($this->plan, $root, 0);
		}
		return Record_Values::field($this->plan, $root, $index);
	}

	/** Convert a captured integer before publishing its destination. */
	public function narrow_integer(Plan_Value $input, Plan_Kind $kind, int $conversion): Plan_Value
	{
		$result = $this->plan->temporary($kind);
		if ($conversion === value_conversion::integer_checked) $this->plan->life->invoke($this->plan, new Plan_Native('checked_int64_to_' . $kind->name, [$input], $result));
		else $this->plan->steps[] = new Plan_Unary($result, 'trunc', $input);
		return $result;
	}

	/** Select arithmetic and comparisons using the prepared execution type. */
	public function binary(ast_binary_expression $expression, Plan_Kind $kind): Plan_Value
	{
		if ($expression->execution_type() === type_float64::instance()) return Llvm_Floating::binary($this->plan, $this, $expression, $kind);
		if (!Llvm_Contracts::word($expression->execution_type())
			|| ($expression instanceof ast_key_comparison && $expression->tests_key())) Function_Plan::unsupported($expression);
		return $this->calculate($expression, $expression->operator, $kind, $this->converted($expression->left, $expression->left_conversion, null), $this->converted($expression->right, $expression->right_conversion, null));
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
