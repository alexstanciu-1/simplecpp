<?php

declare(strict_types=1);
namespace scpp\compiler;

/** A source can deliver a native pointer after validating the occurrence's environment. */
interface pointer_callable_source
{
	public function pointer_signature(ast_expression $site): callback_type_definition;
}

/** Invocation does not imply conversion to a pointer or acquisition by an owning slot. */
interface callable_signature_source
{
	public function invocation_signature(): callback_type_definition;
}

/** A saved environment belongs to its original declaration, even after its inputs change. */
interface lexical_callable_source extends callable_signature_source
{
	public function saved_initializer(ast_local_declaration $binding): ?ast_lambda_expression;
}

/** An owning destination must be able to acquire the source's saved environment. */
interface owning_callable_source extends callable_signature_source
{
	public function owned_signature(ast_expression $site): callback_type_definition;
}

/** An indirect call through an owning slot can reach captured targets as well as native pointers. */
interface stored_callable_source extends owning_callable_source, reference_call_node
{
}

/** A callable signature owned by its declaring parameter, with canonical component types. */
final class callback_type_definition extends type_definition implements argument_signature, reference_call_node, pointer_callable_source, owning_callable_source
{
	use stored_value_type;

	/** CONSTRUCTOR */
	/**
	 * @param type_definition[] $inputs
	 * @param passing_mode[] $modes Reference positions in ascending input order.
	 */
	public function __construct(public private(set) type_definition $result, public private(set) array $inputs /** list<type_definition> */,
		private array $modes /** array<uint32,passing_mode> */ = [], public private(set) ?int $reference_origin /** uint32|null */ = null,
		public private(set) ?int $variadic_slot = null)
	{
		$name = $result->name . ($reference_origin === null ? '' : '&');
		foreach ($inputs as $i => $input) $name .= ',' . $this->input_spelling($i);
		parent::__construct('callback<' . $name . '>');
	}

	/** METHODS */
	public function supports_callback_component(passing_mode $mode): bool
	{
		return false;
	}

	public function cycle_return_target(): ?statement_return_target
	{
		return null;
	}

	public function input_spelling(int $index): string
	{
		$type = $this->inputs[$index];
		return $index === $this->variadic_slot ? Type_Resolution::pack_element($type)->name . '...' : $this->input_mode($index)->qualify($type->name);
	}

	public function result_suffix(): string
	{
		return $this->reference_origin === null ? '' : '&';
	}

	public function parameter_type(int $index /** uint32 */): type_definition
	{
		return $this->inputs[$index];
	}

	public function variadic_slot(): ?int /** uint32|null */
	{
		return $this->variadic_slot;
	}

	/** A single fixed input with no returned reference. The input itself may be borrowed. */
	public function unary_value_result(): bool
	{
		return $this->reference_origin === null && $this->variadic_slot === null && count($this->inputs) === 1;
	}

	public function accepts_argument_count(int $supplied /** uint32 */): bool
	{
		return $this->variadic_slot === null ? $supplied === count($this->inputs) : $supplied >= $this->variadic_slot;
	}

	public function input_mode(int $index /** uint32 */): passing_mode
	{
		return $this->modes[$index] ?? passing_mode::value;
	}

	/** Spell the concrete native function pointer and its parameter types. */
	public function cpp_declarator(string $name = ''): string
	{
		$result = static function (type_definition $type): string {
			$native = $type->cpp_type();
			return str_starts_with($native, 'scpp::') ? '::' . $native : $native;
		};
		$inputs = [];
		foreach ($this->inputs as $i => $input) $inputs[] = $this->input_mode($i)->qualify($result($input));
		return $result($this->result) . $this->result_suffix() . ' (*' . $name . ')(' . implode(', ', $inputs) . ')';
	}

	public function cpp_type(): string
	{
		return $this->cpp_declarator();
	}

	public function cpp_trivial_value(): bool
	{
		return true;
	}

	/** @return string[] */
	public function cpp_headers(): array /** list<string> */
	{
		$headers = $this->result->cpp_headers();
		foreach ($this->inputs as $input) array_push($headers, ...$input->cpp_headers());
		return $headers;
	}

	public function matches(type_definition $other): bool
	{
		return $other instanceof self && $other->result === $this->result && $other->inputs === $this->inputs && $other->variadic_slot === $this->variadic_slot && $other->modes === $this->modes && $other->reference_origin === $this->reference_origin;
	}

	public function invocation_signature(): self
	{
		return $this;
	}

	public function pointer_signature(ast_expression $site): self
	{
		return $this;
	}

	public function owned_signature(ast_expression $site): self
	{
		return $this;
	}

	/** A native pointer cannot carry an environment. Its result and parameter modes must match exactly. */
	public function prepare_scalar_conversion(ast_expression $value, conversion_context $context): int /** uint16 */
	{
		$source = $value->type_def();
		if ($source instanceof pointer_callable_source && $this->matches($source->pointer_signature($value))) {
			return value_conversion::identity;
		}
		throw new diagnostic($value->source(), $value->byte_start(), 'Expected exact callback signature ' . $this->name);
	}

	/** Validate the callable target against its prepared signature. */
	public function require_target(ast_callable_reference $site, ast_function_declaration $target): void
	{
		$matches = $target->variadic_slot() === $this->variadic_slot && $target->reference_return_origin === $this->reference_origin && $target->return_type_def() === $this->result && count($target->parameters) === count($this->inputs);
		if ($matches) {
			foreach ($target->parameters as $index => $parameter) {
				if ($parameter->mode !== $this->input_mode($index) || $parameter->type_def() !== $this->inputs[$index]) {
					$matches = false;
					break;
				}
			}
		}
		if (!$matches) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Callback target signature mismatch: ' . $site->name . ' requires ' . $this->name);
		}
	}

	/** STATIC METHODS */
	/** The ordinary byte search callback receives one byte as an integer and returns a Boolean. */
	public static function byte_predicate(): self
	{
		static $signature = null;
		return $signature ??= new self(type_bool::instance(), [type_int64::instance()]);
	}
}

/** Non-owning context and invocation function for a synchronous nullary consumer. */
final class callback_view_type extends type_definition
{
	use stored_value_type;

	public private(set) callback_type_definition $signature;

	public function __construct()
	{
		parent::__construct('callback_view<void>');
		$this->signature = new callback_type_definition(type_void::instance(), []);
	}

	public function cpp_type(): string
	{
		return 'std::pair<const void*, void (*)(const void*)>';
	}

	/** @return string[] */
	public function cpp_headers(): array /** list<string> */
	{
		return ['utility'];
	}

	public function lower_scalar_conversion(int $conversion /** uint16 */, string $value, ?ast_expression $syntax = null, ?type_definition $source_type = null): string
	{
		if ($source_type instanceof self) return $value;
		// The first consumer borrows the existing named lambda environment.
		return $this->cpp_type() . '{&' . $value . ', [](const void* context) { (*static_cast<const decltype(' . $value . ')*>(context))(); }}';
	}
}

/** Intern collection element contracts by ordered component identity, without retaining retired declarations. */
final class callable_signature_index
{
	/** @var \WeakMap<type_definition,callable_signature_index>|null */
	private ?\WeakMap $children /** weak_key_map<callable_signature_index,type_definition> */ = null;
	private ?self $reference_inputs = null;
	private ?self $readonly_inputs = null;
	private ?self $variadic = null;
	/** @var \WeakReference<owned_callable_type>|null */
	private ?\WeakReference $element = null;

	/** Follow canonical component objects in signature order and reuse the live leaf. */
	public static function element(callback_type_definition $signature): owned_callable_type
	{
		static $root = new self();
		$node = $signature->reference_origin === null ? $root : ($root->reference_inputs ??= new self());
		if ($signature->variadic_slot !== null) $node = $node->variadic ??= new self();
		foreach ([$signature->result, ...$signature->inputs] as $i => $component) {
			if ($i > 0) {
				$node = match ($signature->input_mode($i - 1)) {
					passing_mode::value => $node,
					passing_mode::reference => $node->reference_inputs ??= new self(),
					passing_mode::readonly_reference => $node->readonly_inputs ??= new self(),
				};
			}
			$node->children ??= new \WeakMap();
			$node = $node->children[$component] ??= new self();
		}
		$element = $node->element?->get();
		if ($element !== null) return $element;
		$element = new owned_callable_type($signature);
		$node->element = \WeakReference::create($element);
		return $element;
	}
}

/** Explicit callable storage owns a copy of its target and has an absent default state. */
final class owned_callable_type extends type_definition implements presence_test_type, default_reset_type, stored_callable_source, default_construction_provider
{
	use copyable_value_type;
	use collection_specializations;

	public function __construct(public private(set) callback_type_definition $signature)
	{
		$inputs = [];
		foreach ($signature->inputs as $i => $input) $inputs[] = $signature->input_spelling($i);
		parent::__construct('function<' . $signature->result->name . $signature->result_suffix() . '(' . implode(',', $inputs) . ')>');
	}

	public function default_construction(): default_construction
	{
		return default_construction::empty;
	}

	public function storage_facts(): int /** uint32 */
	{
		return Value_Storage::STORABLE | Value_Storage::NATIVE | Value_Storage::MANAGED | Value_Storage::OWNER;
	}

	public function cycle_return_target(): ?statement_return_target
	{
		return null;
	}

	public function matches(type_definition $other): bool
	{
		return $other instanceof self && $this->signature->matches($other->signature);
	}

	public function cpp_type(): string
	{
		$inputs = [];
		foreach ($this->signature->inputs as $i => $input) $inputs[] = $this->signature->input_mode($i)->qualify($input->cpp_type());
		return 'std::function<' . $this->signature->result->cpp_type() . $this->signature->result_suffix() . '(' . implode(', ', $inputs) . ')>';
	}

	/** @return string[] */
	public function cpp_headers(): array /** list<string> */
	{
		return ['functional', ...$this->signature->cpp_headers()];
	}

	public function supports_instance_field(): bool
	{
		return true;
	}

	public function supports_inferred_local(): bool
	{
		return true;
	}

	/** Empty and present storage both have a defined presence test. */
	public function prepare_condition(ast_expression $value): void
	{
	}

	public function lower_cpp_condition(string $value, bool $negated = false): string
	{
		return $this->lower_cpp_presence($value);
	}

	public function lower_cpp_presence(string $value): string
	{
		return 'static_cast<bool>(' . $value . ')';
	}

	public function invocation_signature(): callback_type_definition
	{
		return $this->signature;
	}

	public function owned_signature(ast_expression $site): callback_type_definition
	{
		return $this->signature;
	}

	/** Validate environment delivery before matching the exact erased signature. */
	public function prepare_scalar_conversion(ast_expression $value, conversion_context $context): int /** uint16 */
	{
		$source = $value->type_def();
		if ($source instanceof owning_callable_source && $this->signature->matches($source->owned_signature($value))) {
			return value_conversion::identity;
		}
		throw new diagnostic($value->source(), $value->byte_start(), 'Expected exact callable signature ' . $this->name);
	}
}

/** Each prepared lambda expression owns its distinct concrete type. Its signature is structural. */
final class lambda_type_definition extends type_definition implements pointer_callable_source, owning_callable_source, lexical_callable_source
{
	use stored_value_type;

	/** PROPERTIES */
	public private(set) bool $has_capture;

	/** CONSTRUCTOR */
	public function __construct(public private(set) callback_type_definition $signature, bool $has_local_captures, public private(set) bool $borrows_receiver = false,
		public private(set) bool $has_borrow = false, public private(set) bool $has_defaults = false)
	{
		$this->has_capture = $has_local_captures || $borrows_receiver;
		parent::__construct('lambda ' . $signature->name);
	}

	/** METHODS */
	public function saved_initializer(ast_local_declaration $binding): ?ast_lambda_expression
	{
		$source = $binding->initializer;
		return $binding->type_def() === $this && $source instanceof ast_lambda_expression && $source->type_def() === $this ? $source : null;
	}

	/** Native function pointers carry neither a capture environment nor defaults on a reference-result contract. */
	public function admits_pointer(): bool
	{
		return !$this->has_capture && (!$this->has_defaults || $this->signature->reference_origin === null);
	}

	/** Preserve the distinct diagnostics for captures and defaults on a reference result. */
	public function pointer_signature(ast_expression $site): callback_type_definition
	{
		if ($this->has_capture) throw new diagnostic($site->source(), $site->byte_start(), 'Typed callbacks require a capture-free callable');
		if (!$this->admits_pointer()) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Reference-returning callbacks require a target without parameter defaults');
		}
		return $this->signature;
	}

	public function invocation_signature(): callback_type_definition
	{
		return $this->signature;
	}

	public function owned_signature(ast_expression $site): callback_type_definition
	{
		if ($this->has_borrow) throw new diagnostic($site->source(), $site->byte_start(), 'Owned callable cannot erase a borrowed environment');
		if ($this->has_defaults) throw new diagnostic($site->source(), $site->byte_start(), 'Owned callable cannot erase parameter defaults');
		return $this->signature;
	}

	/** The native callable type has no standalone spelling. */
	public function cpp_type(): string
	{
		throw new \LogicException('Lambda types are deduced at their concrete declarations');
	}

	public function cpp_trivial_value(): bool
	{
		return true;
	}

	public function supports_inferred_local(): bool
	{
		return true;
	}
}
