<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Function-owned concrete cursor identity; Iterator<T,K> describes its outputs, not erased storage. */
final class generator_type_definition extends type_definition implements iterable_type
{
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

	/** Only a fresh producer result may initialize storage; named cursor copies/moves are deferred. */
	public function prepare_scalar_conversion(ast_expression $value, conversion_context $context): int /** uint16 */
	{
		if ($value->type_def() === $this && $value instanceof ast_call_expression
			&& $context === conversion_context::inference) return value_conversion::identity;
		throw new diagnostic($value->source(), $value->byte_start(), 'Generator cursors are move-only; initialize from a producer call');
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
}
