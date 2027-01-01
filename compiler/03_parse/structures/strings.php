<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Quoted source spelling is preserved; semantic preparation owns byte decoding.
 *
 * String literal syntax:
 * ```text
 * echo "line\n";
 * ```
 * The expression retains quoted source spelling; preparation decodes the newline.
 */
class ast_string_expression extends ast_key_literal
{
	use literal_evaluation;

	/** Prepared fact: decoded bytes; null means unprepared, empty string is valid. */
	protected ?string $decoded_bytes = null;

	public function settle_bytes(string $bytes): void
	{
		if ($this->decoded_bytes !== null) {
			throw new \LogicException('String is already decoded');
		}
		$this->settle_value(type_registry::string(), null);
		$this->decoded_bytes = $bytes;
	}

	/** A counted literal must also fit the compact provider with its trailing zero. */
	public function static_bytes(int $conversion /** uint16 */): ?string
	{
		return $conversion === value_conversion::identity && strlen($this->bytes()) < 0xffffffff ? $this->bytes() : null;
	}

	public function bytes(): string
	{
		return $this->decoded_bytes ?? throw new \LogicException('String is not decoded');
	}

	public function reset_preparation(): void
	{
		parent::reset_preparation();
		$this->decoded_bytes = null;
	}
}

/** Unquoted brace property name whose spelling supplies literal string bytes. */
final class ast_property_name_string extends ast_string_expression {
}

/** A subrange of a single quoted token, measured in source bytes. */
trait ast_string_part_range
{
	public private(set) int $offset /** uint32 */;
	public private(set) int $length /** uint32 */;

	public function byte_start(): int /** uint32 */
	{
		return parent::byte_start() + $this->offset;
	}

	public function byte_end(): int /** uint32 */
	{
		return $this->byte_start() + $this->length;
	}

	public function source_text(): string
	{
		return substr($this->source()->content, $this->byte_start(), $this->length);
	}
}

/** String expression spanning part of an enclosing token. */
abstract class ast_string_token_slice extends ast_string_expression
{
	use ast_string_part_range;

	public function __construct(int $token /** uint32 */, int $offset /** uint32 */, int $length /** uint32 */)
	{
		parent::__construct($token, $token + 1);
		$this->offset = $offset;
		$this->length = $length;
	}
}

/** Literal bytes between insertion markers. */
final class ast_interpolation_text extends ast_string_token_slice implements ast_interpolation_part {
}

/** Prepared formatting shared by shorthand and expression insertions. */
trait ast_interpolation_conversion
{
	/** Prepared fact: selected text strategy, null before preparation or after a reset. */
	public private(set) ?prepared_text_format $text_format = null;

	public function settle_text(prepared_text_format $format): void
	{
		$this->text_format = $format;
	}

	/** Report the selected conversion for compilation inspection. */
	public function conversion(): int /** uint16 */
	{
		$format = $this->text_format ?? throw new \LogicException('Interpolation is not prepared');
		return $format->conversion ?? value_conversion::stringable_text;
	}

	public function reset_preparation(): void
	{
		parent::reset_preparation();
		$this->text_format = null;
	}
}

/** Local or parameter insertion; its name span points inside the quoted token. */
final class ast_interpolation_name extends ast_name_expression implements ast_interpolation_part
{
	use ast_string_part_range;
	use ast_interpolation_conversion;

	public function __construct(string $name, int $token /** uint32 */, int $offset /** uint32 */)
	{
		parent::__construct($name, $token, $token + 1);
		$this->offset = $offset;
		$this->length = strlen($name);
	}
}

/** A braced PHP insertion owns one ordinarily parsed value expression. */
final class ast_interpolation_expression extends ast_expression implements ast_interpolation_part
{
	use ast_interpolation_conversion;

	/** Native owning expression evaluated before formatting. */
	public private(set) ast_expression $operand;

	public function __construct(ast_expression $operand)
	{
		parent::__construct($operand->start, $operand->end);
		$this->operand = $operand;
		$operand->attach($this, observe: true);
	}

	public function settle_operand(): void
	{
		$this->settle_value($this->operand->type_def(), null);
	}
}

/** Ordered text and local references that produce one owned string, e.g. "Hello $name". */
final class ast_interpolated_string extends ast_expression
{
	use published_inputs;

	/** @var ast_interpolation_part[] */
	public private(set) array $parts /** list<ast_interpolation_part> */;

	/** @param ast_interpolation_part[] $parts */
	public function __construct(int $token /** uint32 */, array $parts /** list<ast_interpolation_part> */, ?int $end /** uint32 */ = null)
	{
		parent::__construct($token, $end ?? $token + 1);
		$this->parts = $parts;
		$this->attach_children($parts);
	}

	public function settle_string(type_definition $string): void
	{
		$this->settle_value($string, null);
	}
}
