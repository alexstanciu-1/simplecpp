<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Canonical core Exception handle; source descendants reach it through settled nominal ancestry. */
final class type_exception extends inheritable_type_definition implements ordinary_presence_type, nullable_provider, native_field_value, default_construction_provider
{
	use copyable_value_type;
	use managed_value_storage;

	/** PROPERTIES */
	public private(set) runtime_function $factory;
	private runtime_function $message;

	private string $header;
	private string $handle;
	public private(set) bool $nullable;

	/** CONSTRUCTOR */
	/** Bind the native exception representation to its factory and message access. */
	private function __construct(string $name, string $header, string $handle, string $factory, string $message, bool $nullable = false)
	{
		parent::__construct($name);
		$this->header = $header;
		$this->handle = $handle;
		$this->nullable = $nullable;
		$this->factory = new runtime_function('make', [type_string::instance()], $this, $factory, $header, type_qualified: true);
		$this->message = new runtime_function('get_message', [$this], type_string::instance(), $message, $header, receiver_method: true);
	}

	/** METHODS */
	public function default_construction(): default_construction
	{
		return default_construction::empty;
	}

	public function nullable_type(): ?self
	{
		if ($this->nullable) return null;
		static $type = null;
		return $type ??= new self('?' . $this->name, $this->header, $this->handle,
			$this->factory->symbol, $this->message->symbol, true);
	}

	public function lower_cpp_presence(string $value): string
	{
		return $this->lower_cpp_condition($value);
	}

	public function exception_descendant(): bool
	{
		return true;
	}

	public function cpp_type(): string
	{
		return $this->handle;
	}

	/** @return string[] */
	public function cpp_headers(): array /** list<string> */
	{
		return [$this->header];
	}

	/** Transferring a retained member internally grants no explicit source move. */
	public function supports_value_move(): bool
	{
		return false;
	}

	public function supports_instance_field(): bool
	{
		return true;
	}

	/** Root diagnostic accessors also apply to source descendants. */
	public function runtime_method(string $name): ?runtime_function
	{
		if ($name === $this->message->name()) return $this->message;
		$result = match ($name) {
			'get_line' => type_registry::integer(),
			'get_file' => type_registry::string(),
			default => null,
		};
		return $result === null ? null : new runtime_function($name, [$this], $result, $name, $this->header, receiver_method: true);
	}

	public function supports_inferred_local(): bool
	{
		return true;
	}

	public function prepare_condition(ast_expression $value): void
	{
	}

	public function lower_cpp_condition(string $value, bool $negated = false): string
	{
		return '(' . $value . ').has_error()';
	}

	/** Source shared owners widen by transferring a retained reference, with an adjusted payload view. */
	public function prepare_scalar_conversion(ast_expression $value, conversion_context $context): int /** uint16 */
	{
		$source = $value->type_def();
		if ($this->nullable && ($source === type_registry::exception() || $source === type_null::instance())) {
			return value_conversion::identity;
		}
		if (!$this->nullable && $source instanceof self && $source->nullable) {
			return value_conversion::require_owner;
		}
		if ($source instanceof shared_record_type_definition && $source->payload->exception_descendant()) {
			return !$this->nullable && Resolved_Value::allows_absence($source)
				? value_conversion::require_owner_view : value_conversion::owner_view;
		}
		return parent::prepare_scalar_conversion($value, $context);
	}

	public function cpp_conversion_adapter(int $conversion /** uint16 */, ?type_definition $source): ?cpp_inline_adapter
	{
		if ($conversion !== value_conversion::owner_view && $conversion !== value_conversion::require_owner_view) return null;
		return Cpp_Shared_View::request($source, $this, $conversion === value_conversion::require_owner_view);
	}

	/** The required and nullable forms share the same retained exception handle. */
	public function lower_scalar_conversion(int $conversion, string $value, ?ast_expression $syntax = null, ?type_definition $source_type = null): string
	{
		if ($conversion === value_conversion::require_owner) {
			return '([](const auto& error) { ' . $this->lower_cpp_require('error') . ' return error; }(' . $value . '))';
		}
		return parent::lower_scalar_conversion($conversion, $value, $syntax, $source_type);
	}

	/** Check this native view before a required handle escapes. */
	public function lower_cpp_require(string $value): string
	{
		return 'if (!' . $this->lower_cpp_presence($value) . ') throw std::runtime_error("ownership_empty_access");';
	}

	/** @return string[] */
	public function scalar_conversion_headers(int $conversion): array
	{
		return $conversion === value_conversion::require_owner ? [...$this->cpp_headers(), 'stdexcept'] : parent::scalar_conversion_headers($conversion);
	}

	/** STATIC METHODS */
	/** The required and optional root and shared descendants retain both control and view. */
	public static function uses_handle(type_definition $type): bool
	{
		return $type instanceof self || ($type instanceof shared_record_type_definition && $type->payload->exception_descendant());
	}

	public static function instance(string $name, string $header, string $handle, string $factory, string $message): self
	{
		static $type = null;
		return $type ??= new self($name, $header, $handle, $factory, $message);
	}
}
