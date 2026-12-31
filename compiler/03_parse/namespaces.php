<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Distinguishes the four interpretations of a parsed value path. */
enum name_path_kind: int /** uint8 */
{
	case ordinary = 0;
	case constant_name = 1;
	case type_marker = 2;
	case selector = 3;
}

/** Canonical spelling and interpretation, consumed together by the expression parser. */
final class parsed_name_path
{
	public private(set) string $name;
	public private(set) name_path_kind $kind;

	public function __construct(string $name, name_path_kind $kind)
	{
		$this->name = $name;
		$this->kind = $kind;
	}
}

/** Flavor-specific path syntax; produces canonical backslashes and preserves a leading root marker. */
final class Namespace_Syntax
{
	/** PROPERTIES */
	/** Share the parser cursor so namespace reads advance the same position. */
	private Syntax_Cursor $cursor;
	private token_kind $separator;
	private token_kind $root_marker;

	/** CONSTRUCTOR */
	/** Select notation once for this cursor; namespace identity itself is flavor-independent. */
	public function __construct(Syntax_Cursor $cursor)
	{
		$this->cursor = $cursor;
		$this->separator = match ($cursor->tokens->source->flavor) {
			flavor::php => token_kind::backslash,
			flavor::cpp => token_kind::scope,
			flavor::js => token_kind::dot,
			flavor::python => token_kind::scope,
		};
		$this->root_marker = $cursor->tokens->source->flavor === flavor::cpp ? token_kind::scope : token_kind::backslash;
	}

	/** METHODS */
	/** PHP also permits an explicit global namespace body; anonymous C++ namespaces are outside this slice. */
	public function declaration(): ?string
	{
		$this->cursor->take_keyword('namespace');
		if (($this->cursor->tokens->source->flavor === flavor::php) && $this->cursor->is(token_kind::lbrace)) {
			return null;
		}
		return $this->path(false);
	}

	/** Look through a name path without consuming it; qualified variable reads are not calls. */
	public function call_start(): bool
	{
		$index = $this->cursor->position();
		$tokens = $this->cursor->tokens->tokens;
		if (($tokens[$index]->kind ?? null) === token_kind::variable) {
			return ($tokens[$index + 1]->kind ?? null) === token_kind::lparen;
		}
		if (($tokens[$index]->kind ?? null) === $this->root_marker) {
			$index++;
		}
		while (($tokens[$index]->kind ?? null) === token_kind::identifier) {
			$index++;
			if (($tokens[$index]->kind ?? null) === token_kind::lparen) {
				return true;
			}
			if (($tokens[$index]->kind ?? null) === token_kind::less) return $this->generic_call_follows($index);
			if ($this->cursor->tokens->source->flavor === flavor::php && ($tokens[$index]->kind ?? null) === token_kind::scope) {
				return ($tokens[$index + 2]->kind ?? null) === token_kind::lparen
					&& ($tokens[$index + 1]->kind === token_kind::identifier || ($tokens[$index + 1]->kind === token_kind::keyword
						&& $this->cursor->tokens->text_at($index + 1) === 'take'));
			}
			if (($tokens[$index]->kind ?? null) !== $this->separator) {
				return false;
			}
			$index++;
		}
		return (($tokens[$index]->kind ?? null) === token_kind::keyword)
			&& ($this->cursor->tokens->text_at($index) === 'empty')
			&& (($tokens[$index + 1]->kind ?? null) === token_kind::lparen);
	}

	/** Recognize a qualified statement write without consuming a qualified C++ declaration or call. */
	public function qualified_write(): bool
	{
		$i = $this->cursor->position();
		$tokens = $this->cursor->tokens->tokens;
		$qualified = ($tokens[$i]->kind ?? null) === $this->root_marker;
		if ($qualified) $i++;
		while (($tokens[$i]->kind ?? null) === token_kind::identifier) {
			$next = $tokens[++$i]->kind ?? null;
			if ($qualified && self::write_operator($next)) return true;
			if ($this->cursor->tokens->source->flavor === flavor::php && $next === token_kind::scope) {
				$operator = $tokens[$i + 2]->kind ?? null;
				return ($tokens[$i + 1]->kind ?? null) === token_kind::variable && (self::write_operator($operator) || $operator === token_kind::lbracket
					|| ($operator === token_kind::member && ($tokens[$i + 3]->kind ?? null) === token_kind::lbrace));
			}
			if ($next !== $this->separator) return false;
			$qualified = true;
			$i++;
		}
		return $qualified && $this->cursor->tokens->source->flavor === flavor::php
			&& ($tokens[$i]->kind ?? null) === token_kind::variable && self::write_operator($tokens[$i + 1]->kind ?? null);
	}

	/** A type argument list is a call only when immediately followed by an argument list. */
	public function generic_call_follows(int $index /** uint32 */): bool
	{
		$tokens = $this->cursor->tokens->tokens;
		if ($this->cursor->tokens->source->flavor !== flavor::php || ($tokens[$index]->kind ?? null) !== token_kind::less) return false;
		$name = $tokens[$index - 1];
		if ($name->offset + $name->length !== $tokens[$index]->offset) return false;
		$depth = 1;
		$signatures = [];
		while (($kind = $tokens[++$index]->kind ?? null) !== null) {
			if ($kind === token_kind::less) {
				++$depth;
				if ($this->cursor->tokens->text_at($index - 1) === 'function') $signatures[$depth] = false;
			} elseif ($kind === token_kind::lparen && ($signatures[$depth] ?? null) === false) {
				$signatures[$depth] = true;
			} elseif ($kind === token_kind::rparen && ($signatures[$depth] ?? false)) {
				unset($signatures[$depth]);
			} elseif (isset($signatures[$depth]) && ($kind === token_kind::ampersand || $kind === token_kind::ellipsis)) continue;
			elseif ($depth > 1 && $kind === token_kind::integer && $tokens[$index - 1]->kind === token_kind::comma) continue;
			elseif ($kind === token_kind::greater) {
				if (isset($signatures[$depth])) return false;
				if (--$depth === 0) return ($tokens[$index + 1]->kind ?? null) === token_kind::lparen;
			} elseif (!in_array($kind, [token_kind::identifier, token_kind::keyword, token_kind::backslash,
				token_kind::question, token_kind::comma], true)) return false;
		}
		return false;
	}

	/** PHP qualifies the final variable token (test\$value); other flavors qualify ordinary identifiers. */
	public function variable_path(bool $allow_selector = false): parsed_name_path
	{
		if ($this->cursor->tokens->source->flavor !== flavor::php) {
			$type_marker = false;
			$name = $this->scan_path(true, false, false, true, $type_marker);
			return new parsed_name_path($name, $type_marker ? name_path_kind::type_marker : name_path_kind::ordinary);
		}
		$name = '';
		if ($this->cursor->is($this->root_marker)) {
			$this->cursor->take($this->root_marker, 'root qualifier');
			$name = '\\';
		}
		while ($this->cursor->is(token_kind::identifier)) {
			$name .= $this->cursor->name(token_kind::identifier);
			if ($this->cursor->is(token_kind::scope)) {
				$this->cursor->take(token_kind::scope, '::');
				if ($allow_selector && $this->cursor->is(token_kind::lbrace)) {
					return new parsed_name_path($name, name_path_kind::selector);
				}
				if ($this->cursor->keyword('class')) {
					$this->cursor->take_keyword('class');
					return new parsed_name_path($name, name_path_kind::type_marker);
				}
				if ($this->cursor->is(token_kind::variable)) {
					return new parsed_name_path($name . '::' . $this->cursor->name(token_kind::variable), name_path_kind::ordinary);
				}
				return new parsed_name_path($name . '::' . $this->cursor->enum_case_name(), name_path_kind::constant_name);
			}
			if (!$this->cursor->is($this->separator)) {
				return new parsed_name_path($name, name_path_kind::constant_name);
			}
			$name .= '\\';
			$this->cursor->take($this->separator, 'namespace separator');
		}
		return new parsed_name_path($name . $this->cursor->name(token_kind::variable), name_path_kind::ordinary);
	}

	/** Normalize only admitted name-path syntax; JS value/member ambiguity is checked by body preparation. */
	public function path(bool $allow_root, bool $allow_group = false, bool $call = false): string
	{
		$type_marker = false;
		return $this->scan_path($allow_root, $allow_group, $call, false, $type_marker);
	}

	/** Consume a normalized path and report an admitted trailing class marker. */
	private function scan_path(bool $allow_root, bool $allow_group, bool $call, bool $allow_type_marker, bool &$type_marker): string
	{
		$rooted = ($allow_root) && $this->cursor->is($this->root_marker);
		if ($rooted) {
			$this->cursor->take($this->root_marker, 'root qualifier');
		}
		$name = $rooted ? '\\' : '';
		while (true) {
			// PHP tokenizes the empty call name as a keyword.
			$kind = $call && $this->cursor->keyword('empty') ? token_kind::keyword : token_kind::identifier;
			$name .= $this->cursor->name($kind);
			if (!($this->cursor->is($this->separator))) {
				break;
			}
			$this->cursor->take($this->separator, 'namespace separator');
			if ($allow_group && $this->cursor->is(token_kind::lbrace)) {
				break;
			}
			if ($allow_type_marker && $this->cursor->keyword('class')) {
				$this->cursor->take_keyword('class');
				$type_marker = true;
				break;
			}
			$name .= '\\';
		}
		return $name;
	}

	/** STATIC METHODS */
	private static function write_operator(?token_kind $kind): bool
	{
		return $kind !== null && ($kind === token_kind::assign || $kind === token_kind::increment
			|| $kind === token_kind::decrement || binary_operator::compound($kind) !== null);
	}
}
