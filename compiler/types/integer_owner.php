<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Canonical source handles backed by the selected runtime's concrete primitive ownership publication. */
class integer_owner_type extends type_definition
{
	/** STATIC PROPERTIES */
	/** @var array<string,array<string,self>> Canonical owners by family and integer payload. */
	private static array $instances = [];

	/** PROPERTIES */
	/** @var array<string,runtime_function> Lazily resolved ownership operations. */
	private array $bindings = [];

	/** CONSTRUCTOR */
	protected function __construct(public readonly string $family, public readonly type_definition $payload)
	{
		parent::__construct($family . '<' . $payload->name . '>');
	}

	/** METHODS */
	/** @return string[] */
	public function cpp_headers(): array
	{
		return [type_registry::INTEGER_OWNER_HEADERS[$this->payload->name]];
	}

	public function cpp_type(): string
	{
		return 'scpp::' . $this->family . '_' . $this->payload->name;
	}

	/** Require explicit transfer from named unique owners and allow empty initialization. */
	public function prepare_scalar_conversion(ast_expression $value, conversion_context $context): int
	{
		if ($this->family === 'unique' && $value->type_def() === $this
			&& !$value instanceof ast_struct_default
			&& !($value instanceof ast_call_expression && $value->reference_origin() === null)) {
			throw new diagnostic($value->source(), $value->byte_start(), 'Use move() to transfer a named unique integer owner');
		}
		if ($value->type_def() === type_null::instance() && $context !== conversion_context::explicit_cast) return value_conversion::empty_owner;
		return parent::prepare_scalar_conversion($value, $context);
	}

	public function lower_scalar_conversion(int $conversion, string $value, ?ast_expression $syntax = null, ?type_definition $source_type = null): string
	{
		if ($conversion === value_conversion::empty_owner) return '((void)(' . $value . '), ' . $this->cpp_type() . '{})';
		return parent::lower_scalar_conversion($conversion, $value, $syntax, $source_type);
	}

	public function convert_scalar_constant(int $conversion, int|float|bool|null $value): int|float|bool|null|constant_evaluation
	{
		return $conversion === value_conversion::empty_owner ? null : parent::convert_scalar_constant($conversion, $value);
	}

	/** Native factories and transfer operations keep the payload width selected at their source argument. */
	public function operation(string $name): runtime_function
	{
		$header = $this->cpp_headers()[0];
		return $this->bindings[$name] ??= match ($name) {
			'make' => new runtime_function('make_' . $this->family, [$this->payload], $this, $this->cpp_type() . '::make', $header, overloaded_first: true),
			'move' => new runtime_function('move', [$this], $this, $this->cpp_type() . '::take', $header, reference_mask: 1),
			'get' => new runtime_function('get', [$this], $this->payload, 'get', $header, const_reference_mask: 1, receiver_method: true, retains_receiver: false),
			'set' => new runtime_function('set', [$this, $this->payload], type_void::instance(), 'set', $header, reference_mask: 1, receiver_method: true, retains_receiver: false),
		};
	}

	public function runtime_method(string $name): runtime_function|runtime_overloads|null
	{
		return $this->family !== 'weak' && in_array($name, ['get', 'set'], true) ? $this->operation($name) : null;
	}

	/** STATIC METHODS */
	public static function resolve(string $family, type_definition $payload): ?self
	{
		if (!isset(type_registry::INTEGER_OWNER_HEADERS[$payload->name])) return null;
		return self::$instances[$family][$payload->name] ??= $family === 'weak'
			? new self($family, $payload) : new strong_integer_owner_type($family, $payload);
	}
}

/** Strong integer owners support checked access and presence tests. */
final class strong_integer_owner_type extends integer_owner_type implements presence_test_type
{
	/** Restrict comparisons to presence tests against null. */
	public function prepare_binary(ast_binary_expression $expr): void
	{
		$peer = $expr->left->type_def() === $this ? $expr->right : $expr->left;
		if ($peer->type_def() !== type_null::instance() || !in_array($expr->operator,
			[binary_operator::equal, binary_operator::identical, binary_operator::not_equal, binary_operator::not_identical], true)) {
			throw new diagnostic($expr->source(), $expr->byte_start(), 'Integer owner comparison requires equality with null');
		}
		$expr->settle_binary(type_bool::instance(), $this);
	}

	/** The presence comparison consumes each operand once, without copying the owner. */
	public function cpp_direct_binary(ast_binary_expression $expr, bool $operands_safe, bool $same_spelling): bool
	{
		return true;
	}

	public function lower_prepared_binary(ast_binary_expression $expr, string $left, string $right, bool $typed_initializer = false,
		bool $bare_comparison = false): string
	{
		$first = $expr->left->type_def() === $this;
		return $this->lower_null_presence_comparison($expr, $this->lower_cpp_presence($first ? $left : $right), $first ? $right : $left);
	}

	public function supports_scalar_condition(): bool
	{
		return true;
	}

	public function prepare_condition(ast_expression $value): void
	{
	}

	public function lower_cpp_condition(string $value, bool $negated = false): string
	{
		return ($negated ? '!' : '') . '(' . $value . ').has_value()';
	}

	public function lower_cpp_presence(string $value): string
	{
		return $this->lower_cpp_condition($value);
	}
}
