<?php

declare(strict_types=1);
namespace scpp\compiler;

/** The source context requesting the Stringable formatting capability. */
enum text_use
{
	case echo_statement;
	case explicit_cast;
	case interpolation;
}

/** Transport for a published writer that sends text directly to stdout. */
enum text_output_transport
{
	case bytes;
	case integer;
	case unsigned_integer;
	case floating;
	case boolean;
	case null_value;
	case tagged;
	case discard;
}

/** The selected formatter for a text consumer. Exactly one strategy is set. */
final class prepared_text_format
{
	public function __construct(
		public private(set) ?int $conversion /** uint16 */ = null,
		public private(set) ?callable_signature $formatter = null,
		public private(set) ?text_output_transport $output = null,
	)
	{
	}
}

/**
 * Ordered output of an integer or string value.
 *
 * Output syntax:
 * ```text
 * echo 8;
 * echo "hello", 8;
 * ```
 * Each statement owns its operands; echo never inserts a separator or newline automatically.
 */
final class ast_echo_statement extends ast_statement
{
	/** PROPERTIES */
	/** Native owning syntax children, in output order. @var ast_expression[] */
	public private(set) array $values /** list<ast_expression> */;

	/** PREP FACTS */
	/** Prepared fact: formatting plans in operand order, empty before preparation. @var prepared_text_format[] */
	public private(set) array $text_formats /** list<prepared_text_format> */ = [];

	/** CONSTRUCTOR */
	/**
	 * @param ast_expression[] $values
	 * $start: token position.
	 * $end: exclusive token position.
	 */
	public function __construct(int $start /** uint32 */, int $end /** uint32 */,
		array $values /** list<ast_expression> */)
	{
		$this->values = $values;
		parent::__construct($start, $end);
		$this->attach_children($values);
	}

	/** METHODS */
	public function add_text_format(prepared_text_format $format): void
	{
		$this->text_formats[] = $format;
	}

	public function reset_preparation(): void
	{
		$this->text_formats = [];
	}

	public function observe_storage(Storage_Stability $proof): bool
	{
		foreach ($this->values as $i => $value) {
			if ($this->text_formats[$i]->formatter || !$proof->value($value)) return false;
		}
		return true;
	}
}
