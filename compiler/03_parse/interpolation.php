<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Parse only flavor-specific insertion boundaries; escape decoding and binding belong to preparation. */
final class Interpolation
{
	/** Split a whole quoted token only when it contains a named insertion. */
	public static function parse(token_list $tokens, int $token /** uint32 */, ?Arrow_Captures $arrow = null): ast_expression
	{
		$text = $tokens->text_at($token);
		$flavor = $tokens->source->flavor;
		if ($flavor === flavor::php) {
			if (!str_contains($text, '$')) return new ast_string_expression($token, $token + 1);
			$parts = self::php_text($tokens, $token, 1, strlen($text) - 1, $arrow);
			foreach ($parts as $part) if ($part instanceof ast_interpolation_name) return new ast_interpolated_string($token, $parts);
			return new ast_string_expression($token, $token + 1);
		}
		$start = $flavor === flavor::cpp ? 2 : 1;
		$end = strlen($text) - 1;
		$parts = [];
		$pattern = $flavor === flavor::js ? '/\G[A-Za-z_$][A-Za-z_$0-9]*/' : '/\G[A-Za-z_][A-Za-z_0-9]*/';
		for ($i = $start; $i < $end; ++$i) {
			$c = $text[$i];
			$next = $text[$i + 1];
			if ($c === '\\') {
				++$i;
				continue;
			}
			if ($flavor === flavor::cpp) {
				if ($c !== '{' && $c !== '}') {
					continue;
				}
				if ($next === $c) {
					++$i;
					continue;
				}
				if ($c === '}') {
					throw new diagnostic($tokens->source, $tokens->tokens[$token]->offset + $i, 'Unmatched interpolation brace');
				}
				$name_at = $i + 1;
			}
			else {
				if ($c !== '$' || $next !== '{') {
					continue;
				}
				$name_at = $i + 2;
			}
			$after /** int64 */ = $name_at;
			$match_start = regex_find_span($pattern, $text, $name_at, $after);
			if ($match_start === -1) {
				throw new diagnostic($tokens->source, $tokens->tokens[$token]->offset + $i, 'Expected an interpolation name');
			}
			$name = substr($text, $match_start, $after - $match_start);
			$arrow?->read($name, $token, $match_start);
			$part = new ast_interpolation_name($name, $token, $match_start);
			if ($text[$after] !== '}') {
				throw new diagnostic($tokens->source, $tokens->tokens[$token]->offset + $after, 'Expected closing interpolation brace');
			}
			if ($start < $i) {
				$parts[] = new ast_interpolation_text($token, $start, $i - $start);
			}
			$parts[] = $part;
			$start = $after + 1;
			$i = $start - 1;
		}
		if ($parts === []) {
			return new ast_string_expression($token, $token + 1);
		}
		if ($start < $end) {
			$parts[] = new ast_interpolation_text($token, $start, $end - $start);
		}
		return new ast_interpolated_string($token, $parts);
	}

	/** Parse braced insertions with the surrounding PHP parser and its lexical context. */
	public static function php_expression_string(Parser $parser, ?Arrow_Captures $arrow): ast_interpolated_string
	{
		$cursor = $parser->cursor;
		$start = $cursor->take(token_kind::interpolated_string_start, 'opening string quote');
		$parts = [];
		while (!$cursor->is(token_kind::interpolated_string_end)) {
			if ($cursor->is(token_kind::interpolated_string_text)) {
				$token = $cursor->take(token_kind::interpolated_string_text, 'string text');
				array_push($parts, ...self::php_text($cursor->tokens, $token, 0, $cursor->tokens->tokens[$token]->length, $arrow));
				continue;
			}
			$cursor->take(token_kind::lbrace, 'opening interpolation brace');
			$operand = $parser->value();
			$cursor->take(token_kind::rbrace, 'closing interpolation brace');
			$parts[] = new ast_interpolation_expression($operand);
		}
		$cursor->take(token_kind::interpolated_string_end, 'closing string quote');
		return new ast_interpolated_string($start, $parts, $cursor->position());
	}

	/** Split unbraced PHP names from text, retaining the original token's byte offsets.
	 * @return ast_interpolation_part[]
	 */
	private static function php_text(token_list $tokens, int $token /** uint32 */, int $start /** uint32 */, int $end /** uint32 */,
		?Arrow_Captures $arrow): array /** list<ast_interpolation_part> */
	{
		$text = $tokens->text_at($token);
		$parts = [];
		for ($i = $start; $i < $end; ++$i) {
			if ($text[$i] === '\\') {
				++$i;
				continue;
			}
			if ($text[$i] !== '$') continue;
			$next = $text[$i + 1] ?? '';
			$name_at = $after = $i + 1;
			$match = regex_find_span('/\G[A-Za-z_][A-Za-z_0-9]*/', $text, $name_at, $after);
			if ($match === -1) {
				if ($next === '' || (!str_contains('{$', $next) && ord($next) < 128)) continue;
				throw new diagnostic($tokens->source, $tokens->tokens[$token]->offset + $i, 'Expected an interpolation name');
			}
			$suffix = $text[$after] ?? '';
			if ($suffix !== '' && (str_contains('[(', $suffix) || ord($suffix) >= 128 || substr($text, $after, 2) === '->')) {
				throw new diagnostic($tokens->source, $tokens->tokens[$token]->offset + $after, 'Unsupported interpolation expression or suffix');
			}
			$name = substr($text, $match, $after - $match);
			$arrow?->read($name, $token, $match);
			if ($start < $i) $parts[] = new ast_interpolation_text($token, $start, $i - $start);
			$parts[] = new ast_interpolation_name($name, $token, $match);
			$start = $after;
			$i = $after - 1;
		}
		if ($start < $end) $parts[] = new ast_interpolation_text($token, $start, $end - $start);
		return $parts;
	}
}
