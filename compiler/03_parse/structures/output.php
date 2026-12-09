<?php

declare(strict_types=1);
namespace scpp\compiler;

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
	/** Native owning syntax children, in output order. @var ast_expression[] */
	public private(set) array $values /** list<ast_expression> */;

	/** Prepared fact: only operands requiring an implicit formatter have entries, indexed in source order.
	 * @var array<int,callable_signature>
	 */
	public array $formatters /** array<uint32,callable_signature> */ = [];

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
		foreach ($values as $value) {
			$value->attach($this);
		}
	}
}
