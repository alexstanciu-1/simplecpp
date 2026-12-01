<?php

declare(strict_types=1);
namespace scpp\compiler;

/** One static selection. Each occurrence records its field token, parent occurrence and explicit leaf bit. */
final class ast_field_selector extends ast_expression
{
	public readonly string $name;
	/** @var array<int,array{int,int,bool}> */
	public readonly array $fields;

	/** @param array<int,array{int,int,bool}> $fields */
	private function __construct(string $name, array $fields, int $start /** uint32 */, int $end /** uint32 */)
	{
		parent::__construct($start, $end);
		$this->fields = $fields;
		$this->name = $name;
	}

	/** Preserve source order and anchors without creating an expression for each path component. */
	public static function parse(Syntax_Cursor $cursor, string $name, int $start /** uint32 */): self
	{
		$fields = [];
		self::group($cursor, -1, $fields);
		return new self($name, $fields, $start, $cursor->position());
	}

	/** Dots extend the current path and commas return to the group's parent.
	 * @param array<int,array{int,int,bool}> $fields
	 */
	private static function group(Syntax_Cursor $cursor, int $parent, array &$fields): void
	{
		$cursor->take(token_kind::lbrace, '{ before selector fields');
		do {
			$owner = $parent;
			while (true) {
				if ($cursor->is(token_kind::star) || $cursor->is(token_kind::power)) {
					$kind = $cursor->is(token_kind::star) ? token_kind::star : token_kind::power;
					$fields[] = [$cursor->take($kind, 'selector wildcard'), $owner, false];
					break;
				}
				$at = $cursor->take(token_kind::identifier, 'selector field');
				$end = !$cursor->is(token_kind::dot);
				$fields[] = [$at, $owner, $end];
				if ($end) break;
				$owner = array_key_last($fields);
				$cursor->take(token_kind::dot, '.');
				if ($cursor->is(token_kind::lbrace)) {
					self::group($cursor, $owner, $fields);
					break;
				}
			}
			if (!$cursor->is(token_kind::comma)) break;
			$cursor->take(token_kind::comma, ',');
		} while (!$cursor->is(token_kind::rbrace));
		$cursor->take(token_kind::rbrace, '} after selector fields');
	}
}
