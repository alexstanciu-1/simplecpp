<?php

declare(strict_types=1);
namespace scpp\compiler;

/** One authored selector component and its parent occurrence (-1 for a root component). */
final class selector_occurrence
{
	public private(set) int $token /** uint32 */;
	public private(set) int $parent /** int64 */;
	public private(set) bool $explicit;

	public function __construct(int $token /** uint32 */, int $parent /** int64 */, bool $explicit)
	{
		$this->token = $token;
		$this->parent = $parent;
		$this->explicit = $explicit;
	}
}

/** One static selection. Each occurrence records its field token, parent occurrence and explicit leaf bit. */
final class ast_field_selector extends ast_expression
{
	public private(set) string $name;
	/** @var list<selector_occurrence> */
	public private(set) array $fields /** list<selector_occurrence> */;

	/** @param list<selector_occurrence> $fields */
	private function __construct(string $name, array $fields /** list<selector_occurrence> */, int $start /** uint32 */, int $end /** uint32 */)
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
	 * @param list<selector_occurrence> $fields
	 */
	private static function group(Syntax_Cursor $cursor, int $parent, array &$fields /** list<selector_occurrence> */): void
	{
		$cursor->take(token_kind::lbrace, '{ before selector fields');
		do {
			$owner = $parent;
			while (true) {
				if ($cursor->is(token_kind::star) || $cursor->is(token_kind::power)) {
					$kind = $cursor->is(token_kind::star) ? token_kind::star : token_kind::power;
					$fields[] = new selector_occurrence($cursor->take($kind, 'selector wildcard'), $owner, false);
					break;
				}
				$at = $cursor->take(token_kind::identifier, 'selector field');
				$end = !$cursor->is(token_kind::dot);
				$fields[] = new selector_occurrence($at, $owner, $end);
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
