<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Function-owned concrete cursor identity; Iterator<T,K> describes its outputs, not erased storage. */
final class generator_type_definition extends type_definition implements iterable_type
{
	use stored_value_type;

	/** STATIC PROPERTIES */
	/** Observers live outside serialized preparation facts. @var \WeakMap<self,\WeakReference<ast_function_declaration>>|null */
	private static ?\WeakMap $functions = null;

	/** PROPERTIES */
	private string $cursor_name;
	/** Native shared canonical output identity. */
	private type_definition $element;
	/** Native shared canonical optional key identity. */
	private ?type_definition $key;

	/** CONSTRUCTOR */
	/** Yield producers are free functions; capture their ABI spelling before the signature is published. */
	public function __construct(ast_function_declaration $function, type_definition $element, ?type_definition $key)
	{
		$name = Source_Names::resolve($function->short_name, $function->namespace);
		parent::__construct('cursor:func:' . $name);
		$this->cursor_name = Cpp_Identifier::qualified_path($name) . '_cursor';
		self::$functions ??= new \WeakMap();
		self::$functions[$this] = \WeakReference::create($function);
		$this->element = $element;
		$this->key = $key;
	}

	/** METHODS */
	public function supports_selection_result(): bool
	{
		return false;
	}

	/** Return this generation's producer while its syntax is still available for lowering. */
	public function producer(): ast_function_declaration
	{
		return (self::$functions[$this] ?? null)?->get() ?? throw new \LogicException('Generator producer has expired');
	}

	public function cpp_type(): string
	{
		return $this->cursor_name;
	}

	public function supports_inferred_local(): bool
	{
		return true;
	}

	/** Separately published signatures refer to the same producer and its output contract. */
	public function matches(type_definition $other): bool
	{
		return $other instanceof self && $this->name === $other->name && $this->element->matches($other->element)
			&& ($this->key === null ? $other->key === null : ($other->key !== null && $this->key->matches($other->key)));
	}

	/** Inference opens a new cursor. A parameter can also consume a named owned frame. */
	public function prepare_scalar_conversion(ast_expression $value, conversion_context $context): int /** uint16 */
	{
		if ($value->type_def() === $this && $value instanceof ast_call_expression
			&& $context === conversion_context::inference) return value_conversion::identity;
		if ($context === conversion_context::typed_destination && $this->matches($value->type_def())
			&& $value instanceof ast_ownership_expression && $value->operation === 'move') return value_conversion::identity;
		throw new diagnostic($value->source(), $value->byte_start(), 'Generator cursors are move-only; pass a named cursor with move() or borrow it');
	}

	public function iteration_method(): ?ast_function_declaration
	{
		return null;
	}

	public function iteration_value_type(): type_definition
	{
		return $this->element;
	}

	public function iteration_key_type(): ?type_definition
	{
		return $this->key;
	}

	public function lower_cpp_iteration_storage(bool $keyed): string
	{
		return $this->key !== null && !$keyed ? $this->key->cpp_type() . ' iteration_key{};' : '';
	}

	public function lower_cpp_iteration_initialize(string $receiver, string $prefix = ''): string
	{
		return '';
	}

	public function lower_cpp_iteration_next(string $receiver, string $value, ?string $key, string $prefix = ''): string
	{
		return '(' . $receiver . ').next(' . $value . ($this->key === null ? '' : ', ' . ($key ?? $prefix . 'iteration_key')) . ')';
	}

	/** @return string[] Output storage also covers a discarded key's required native headers. */
	public function cpp_headers(): array /** list<string> */
	{
		return array_merge($this->element->cpp_headers(), $this->key?->cpp_headers() ?? []);
	}

	/** One required boxed value may be captured by an integer value producer. */
	public function admits_boxed_capture(ast_function_declaration $function, ast_parameter_declaration $parameter,
		type_definition $type): bool
	{
		return $type instanceof inline_box_type_definition && inline_box_type_definition::has_private_packed_history()
			&& $function->source()->flavor === flavor::php && !$function->is_async && !$function->returns_reference
			&& !$function->parent instanceof ast_method_owner && $function->parameters === [$parameter]
			&& $parameter->mode === passing_mode::value && $parameter->default_value === null
			&& !$parameter->type_reference instanceof ast_variadic_type_reference
			&& ($this->key === null || $this->key->signed_word_scalar() || $this->key->scalar_kind() === value_kind::string)
			&& $this->element->signed_word_scalar();
	}

	/** STATIC METHODS */
	/** Only an Iterator annotation defines a producer. A cursor return uses an ordinary function body. */
	public static function produces(statement_return_target $function): bool
	{
		return $function instanceof ast_function_declaration && $function->return_type_reference?->name === Iterator_Contract::NAME;
	}
}
