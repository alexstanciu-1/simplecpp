<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Reusable result of one anchored host scan, including its original byte position. */
final class scanned_word
{
	public string $text;
	public int $start /** uint32 */;

	/** Leave the error diagnostic to the caller, which knows the enclosing grammar. */
	public function read(string $pattern, string $source, int $offset /** uint32 */): bool
	{
		if (preg_match($pattern, $source, $match, 0, $offset) !== 1) return false;
		$this->text = $match[0];
		$this->start = $offset;
		return true;
	}
}

/** UTF-8 bulk lexer for the PHP bootstrap; preserves byte spans and flavor-specific lexical rules. */
final class Tokenizer
{
	/** CONSTANTS */
	private const PUNCTUATION /** list<token_kind> */ = [
		token_kind::nullsafe_member,
		token_kind::ellipsis,
		token_kind::coalesce_assign,
		token_kind::power_assign,
		token_kind::left_assign,
		token_kind::right_assign,
		token_kind::identical,
		token_kind::not_identical,
		token_kind::spaceship,
		token_kind::attribute,
		token_kind::at_sign,
		token_kind::equal,
		token_kind::not_equal,
		token_kind::less_equal,
		token_kind::greater_equal,
		token_kind::arrow,
		token_kind::member,
		token_kind::scope,
		token_kind::coalesce,
		token_kind::logical_and,
		token_kind::logical_or,
		token_kind::increment,
		token_kind::decrement,
		token_kind::power,
		token_kind::plus_assign,
		token_kind::minus_assign,
		token_kind::star_assign,
		token_kind::slash_assign,
		token_kind::percent_assign,
		token_kind::concat_assign,
		token_kind::and_assign,
		token_kind::or_assign,
		token_kind::xor_assign,
		token_kind::semicolon,
		token_kind::lparen,
		token_kind::rparen,
		token_kind::lbrace,
		token_kind::rbrace,
		token_kind::question,
		token_kind::colon,
		token_kind::comma,
		token_kind::ampersand,
		token_kind::lbracket,
		token_kind::rbracket,
		token_kind::less,
		token_kind::greater,
		token_kind::plus,
		token_kind::minus,
		token_kind::star,
		token_kind::double_slash,
		token_kind::slash,
		token_kind::percent,
		token_kind::dot,
		token_kind::bang,
		token_kind::tilde,
		token_kind::pipe,
		token_kind::caret,
		token_kind::backslash,
		token_kind::assign,
	];

	/** STATIC PROPERTIES */
	/**
	 * Built once per process; no source state is retained in these lookup tables.
	 * Maps each flavor to its PCRE pattern.
	 *
	 * @var string[]
	 */
	private static array $patterns /** array<string,string> */ = [];
	/** @var array<string,array<string,token_kind>> Punctuation by flavor and spelling. */
	private static array $punctuation /** array<string,array<string,token_kind>> */ = [];

	/** PROPERTIES */
	/** Retain the immutable input throughout tokenization. */
	private source_file $source;

	/** CONSTRUCTOR */
	public function __construct(source_file $source)
	{
		$this->source = $source;
	}

	/** METHODS */
	/** Publish only a complete generation; UTF-8 or lexical failures expose no partial tokens. */
	public function tokenize(): token_list
	{
		$source = $this->source;
		$pattern = self::pattern($source->flavor) . 'u';
		$start_offset = 0;
		if ($source->flavor === flavor::php && str_starts_with($source->content, '<?php')
			&& (strlen($source->content) === 5 || str_contains(" \t\r\n", $source->content[5]))) {
			static $warned = false;
			if (!$warned) {
				fwrite(\STDERR, $source->path . ":1:1: warning: the <?php opening tag is deprecated; remove it\n");
				$warned = true;
			}
			$start_offset = 5;
		}
		if (($source->expressions !== null && ($source->flavor === flavor::php || $source->flavor === flavor::js))
			|| ($source->flavor === flavor::php && str_contains($source->content, '{$'))) return $this->segmented_tokens($start_offset);
		$result = preg_match_all($pattern, $source->content, $matches, 0, $start_offset);
		if ($result === false) {
			if (preg_last_error() === \PREG_BAD_UTF8_ERROR) {
				throw new diagnostic($source, self::invalid_utf8_offset($source->content),
					'Invalid UTF-8 source');
			}
			throw new diagnostic($source, 0, 'Tokenizer regular expression failed: ' . preg_last_error_msg());
		}
		return $this->classified_tokens($matches[0], $start_offset, strlen($source->content));
	}

	/** Use the segmented scanner for provider blocks and braced PHP string expressions. */
	private function segmented_tokens(int $start /** uint32 */): token_list
	{
		$source = $this->source;
		$text = $source->content;
		if (preg_match('//u', $text) !== 1) throw new diagnostic($source, self::invalid_utf8_offset($text), 'Invalid UTF-8 source');
		$tokens = $blocks = [];
		$end = $this->scan_host($start, $tokens, $blocks);
		return new token_list($source, $tokens, $end, $blocks);
	}

	/** Scan ordinary source, optionally stopping after the closing brace of an insertion.
	 * @param token[] $tokens
	 * @param array<int,provider_syntax> $blocks
	 */
	private function scan_host(int $start /** uint32 */, array &$tokens /** list<token> */, array &$blocks /** array<int,provider_syntax> */,
		bool $in_interpolation = false): int /** uint32 */
	{
		$source = $this->source;
		$text = $source->content;
		$providers = $source->expressions?->providers ?? [];
		$pattern = self::pattern($source->flavor) . 'A';
		$size = strlen($text);
		$segment = $at = $start;
		$words = [];
		$pending = null;
		$braces = 0;
		$scan = new scanned_word();
		while ($at < $size) {
			if (!$scan->read($pattern, $text, $at)) throw new diagnostic($source, $at, 'Tokenizer regular expression failed');
			$word = $scan->text;
			if ($source->flavor === flavor::php && $word[0] === '"' && str_contains($word, '{$')) {
				$boundary = $this->php_string_boundary($at + 1);
				if (($text[$boundary] ?? '') === '{') {
					foreach ($this->classified_tokens($words, $segment, $at)->tokens as $token) $tokens[] = $token;
					$words = [];
					$segment = $at = $this->scan_php_string($at, $boundary, $tokens, $blocks);
					$pending = null;
					continue;
				}
			}
			$words[] = $word;
			$at += strlen($word);
			$provider_block = false;
			if ($word === '{' && $pending !== null) {
				foreach ($this->classified_tokens($words,$segment,$at)->tokens as $token) $tokens[] = $token;
				$words = [];
				$index = count($tokens) - 2;
				if (Parser::provider_position($source,$tokens,$blocks,$index,$at)) {
					$parsed = $providers[$pending]->parse($source,$scan->start);
					if ($parsed->end <= $at || $parsed->end > $size || $text[$parsed->end - 1] !== '}') {
						throw new diagnostic($source,$scan->start,'Provider must consume through its closing brace');
					}
					$blocks[$index] = $parsed;
					$minimum = $at;
					$php = $source->flavor === flavor::php;
					$local = $php ? '/\G\$[A-Za-z_][A-Za-z0-9_]*/' : '/\G[A-Za-z_$][A-Za-z0-9_$]*/';
					foreach ($parsed->captures as $capture) {
						if (!is_int($capture) || $capture < $minimum || $capture >= $parsed->end - 1
							|| preg_match($local,$text,$name,0,$capture) !== 1 || $capture + strlen($name[0]) >= $parsed->end
							|| (!$php && $source->flavor->word_kind($name[0]) !== token_kind::identifier)) {
							throw new diagnostic($source,$scan->start,'Expected ordered local capture offsets inside provider expression');
						}
						$tokens[] = new token($capture,strlen($name[0]),$php ? token_kind::variable : token_kind::identifier);
						$minimum = $capture + strlen($name[0]);
					}
					$at = $parsed->end;
					$tokens[] = new token($at - 1,1,token_kind::rbrace);
					$provider_block = true;
				}
				$segment = $at;
			}
			if ($in_interpolation) {
				if ($word === '{' && !$provider_block) ++$braces;
				if ($word === '}' && $braces-- === 0) {
					foreach ($this->classified_tokens($words, $segment, $at)->tokens as $token) $tokens[] = $token;
					return $at;
				}
			}
			if (str_contains(" \t\r\n",$word[0]) || str_starts_with($word,'//') || str_starts_with($word,'/*')
				|| ($source->flavor === flavor::php && $word[0] === '#' && $word !== '#[')) continue;
			$pending = isset($providers[$word]) ? $word : null;
		}
		if ($in_interpolation) throw new diagnostic($source, $start - 1, 'Expected closing interpolation brace');
		foreach ($this->classified_tokens($words,$segment,$at)->tokens as $token) $tokens[] = $token;
		return $at;
	}

	/** Find the end of one PHP string text run, skipping escaped bytes. */
	private function php_string_boundary(int $start /** uint32 */): int /** uint32 */
	{
		$text = $this->source->content;
		$end = strlen($text);
		for ($at = $start; $at < $end; ++$at) {
			if ($text[$at] === '\\') ++$at;
			elseif ($text[$at] === '"' || ($text[$at] === '{' && ($text[$at + 1] ?? '') === '$')) return $at;
		}
		return $end;
	}

	/** Alternate between string segments and ordinary PHP tokens in the same source generation.
	 * @param token[] $tokens
	 * @param array<int,provider_syntax> $blocks
	 */
	private function scan_php_string(int $start /** uint32 */, int $boundary /** uint32 */, array &$tokens /** list<token> */,
		array &$blocks /** array<int,provider_syntax> */): int /** uint32 */
	{
		$tokens[] = new token($start, 1, token_kind::interpolated_string_start);
		$text = $this->source->content;
		$segment = $start + 1;
		while ($boundary < strlen($text)) {
			if ($boundary > $segment) $tokens[] = new token($segment, $boundary - $segment, token_kind::interpolated_string_text);
			if ($text[$boundary] === '"') {
				$tokens[] = new token($boundary, 1, token_kind::interpolated_string_end);
				return $boundary + 1;
			}
			$tokens[] = new token($boundary, 1, token_kind::lbrace);
			$segment = $this->scan_host($boundary + 1, $tokens, $blocks, in_interpolation: true);
			$boundary = $this->php_string_boundary($segment);
		}
		throw new diagnostic($this->source, $start, 'Unterminated interpolated string');
	}

	/** Scan one embedded JS fn block at a byte offset; host text surrounding it follows its own grammar. */
	public function js_function_tokens(int $start /** uint32 */): token_list
	{
		$source = $this->source;
		if ($source->flavor !== flavor::js) throw new \InvalidArgumentException('Expected JS source');
		$size = strlen($source->content);
		if ($start < 0 || $start > $size) throw new \OutOfRangeException('Fragment start outside source');
		if (substr($source->content, $start, 2) !== 'fn') throw new diagnostic($source, $start, 'Expected fn');
		// Byte mode keeps PCRE from validating the unrelated host prefix or suffix.
		$pattern = self::pattern(flavor::js) . 'A';
		$words = [];
		$end = $start;
		$parens = 0;
		$braces = 0;
		$scan = new scanned_word();
		while ($end < $size) {
			if (!$scan->read($pattern, $source->content, $end)) {
				throw new diagnostic($source, $end, 'Tokenizer regular expression failed: ' . preg_last_error_msg());
			}
			$word = $scan->text;
			if ($scan->start === $start && $word !== 'fn') throw new diagnostic($source, $start, 'Expected fn');
			$words[] = $word;
			$end += strlen($word);
			// Header defaults can contain braces inside the parameter list.
			if ($braces === 0 && $word === '(') ++$parens;
			elseif ($braces === 0 && $word === ')') {
				if ($parens === 0) break; // Let the parser diagnose this token before scanning host bytes.
				--$parens;
			}
			elseif ($parens === 0 && $word === '{') ++$braces;
			elseif ($parens === 0 && $word === '}') {
				--$braces;
				if ($braces <= 0) break;
			}
		}
		$fragment = substr($source->content, $start, $end - $start);
		if (preg_match('//u', $fragment) === false) {
			throw new diagnostic($source, $start + self::invalid_utf8_offset($fragment), 'Invalid UTF-8 source');
		}
		return $this->classified_tokens($words, $start, $end);
	}

	/** Classify lexemes at original byte offsets for both whole files and embedded source.
	 * All alternatives consume contiguous bytes, including trivia and unsupported code points.
	 * @param list<string> $words
	 */
	private function classified_tokens(array $words /** list<string> */, int $start_offset /** uint32 */, int $limit /** uint32 */): token_list
	{
		$source = $this->source;
		$tokens = [];
		$punctuation = self::$punctuation[$source->flavor->value];
		$layout = $source->flavor === flavor::python ? new Python_Layout($source) : null;
		$end = $start_offset;
		foreach ($words as $word)
		{
			$start = $end;
			$length = strlen($word);
			$end = $start + $length;
			$first = $word[0];
			if ($layout !== null && ($first === '#' || str_contains(" \t\r\n", $first))) {
				$layout->trivia($tokens, $word, $start);
				continue;
			}
			if (str_contains(" \t\r\n", $first) || ($layout === null && str_starts_with($word, '//'))
				|| (($source->flavor === flavor::php) && ($first === '#') && (!str_starts_with($word,
							'#[')))) {
				continue;
			}
			if (str_starts_with($word, '/*')) {
				if (($length < 4) || (!str_ends_with($word, '*/'))) {
					throw new diagnostic($source, $start, 'Unterminated block comment');
				}
				continue;
			}
			if ((($first === '`') && ($source->flavor === flavor::js)) || str_starts_with($word, 'f"')) {
				if (!self::closed_quote($word, $first === 'f' ? 1 : 0)) {
					throw new diagnostic($source, $start, 'Unterminated interpolated string');
				}
				$kind = token_kind::template_string;
			}
			elseif (($first === '"') || ($first === "'")) {
				if (!self::closed_quote($word)) {
					throw new diagnostic($source, $start, 'Unterminated quoted string');
				}
				$kind = $first === '"' ? token_kind::double_string : token_kind::single_string;
			}
			elseif (($first === '$') && ($source->flavor === flavor::php)) {
				if ($length === 1) {
					throw new diagnostic($source, $start, 'Expected variable name');
				}
				$kind = token_kind::variable;
			}
			elseif ((($first >= '0') && ($first <= '9')) || (($first === '.') && ($length > 1) && ($word[1] >= '0')
					&& ($word[1] <= '9')))
			{
				// Prefixed integers must be classified before hexadecimal e/E can look like an exponent.
				$prefixed = $length >= 2 && $word[0] === '0' && str_contains('xXoO', $word[1]);
				if ($prefixed && $length === 2) {
					throw new diagnostic($source, $start, 'Expected integer digits after radix prefix');
				}
				// The regex retains incomplete exponents so errors stay anchored at the number's start.
				$last = $word[$length - 1];
				if (!$prefixed && str_contains('eE+-', $last)) {
					throw new diagnostic($source, $start, 'Expected exponent digits');
				}
				$next = $source->content[$end] ?? '';
				if (($next === '.' && substr($source->content, $end, 3) !== '..<') || self::letter($next) || ($prefixed && $next >= '0' && $next <= '9')) {
					throw new diagnostic($source, $start, 'Unsupported numeric literal');
				}
				$kind = $prefixed || strpbrk($word, '.eE') === false ? token_kind::integer : token_kind::floating;
			}
			elseif (isset($punctuation[$word])) {
				if ($source->flavor === flavor::python && !self::python_accepts_punctuation($word)) {
					throw new diagnostic($source, $start, 'Unsupported punctuation in Python flavor');
				}
				$kind = $punctuation[$word];
			}
			elseif (self::letter($first) || (($first === '$') && ($source->flavor === flavor::js))) {
				$kind = $source->flavor->word_kind($word);
			}
			else {
				throw new diagnostic($source, $start, 'Unsupported token');
			}
			if ($length > 16777215) {
				throw new diagnostic($source, $start, 'Token length exceeds 24-bit capacity');
			}
			$layout?->before_token($tokens, $kind, $word, $start);
			$tokens[] = new token($start, $length, $kind);
		}
		if ($end !== $limit) {
			throw new diagnostic($source, $end, 'Unsupported token');
		}
		$layout?->finish($tokens, $end);
		return new token_list($source, $tokens, $limit);
	}

	/** STATIC METHODS */
	/** A failed quote match consumes the remaining source once, avoiding repeated suffix scans. */
	private static function closed_quote(string $word, int $opening /** uint8 */ = 0): bool
	{
		$last = strlen($word) - 1;
		if (($last === $opening) || ($word[$last] !== $word[$opening])) {
			return false;
		}
		$index = $last - 1;
		while (($index > 0) && ($word[$index] === '\\')) {
			$index--;
		}
		return (($last - 1 - $index) % 2) === 0;
	}

	private static function letter(string $byte): bool
	{
		return ($byte === '_') || (($byte >= 'a') && ($byte <= 'z')) || (($byte >= 'A') && ($byte <= 'Z'));
	}

	/** Longest-prefix order shared by the bootstrap lexer and translated scanner emitter.
	 * @return token_kind[]
	 */
	public static function punctuation_kinds(flavor $flavor): array /** list<token_kind> */
	{
		$kinds = [];
		foreach (self::PUNCTUATION as $kind) {
			if ($flavor === flavor::python && ($kind === token_kind::increment || $kind === token_kind::decrement)) continue;
			if ($kind === token_kind::double_slash && $flavor !== flavor::python) continue;
			if ($kind === token_kind::at_sign && $flavor !== flavor::python && $flavor !== flavor::js) continue;
			if (($kind === token_kind::attribute || $kind === token_kind::nullsafe_member) && $flavor !== flavor::php) continue;
			$kinds[] = $kind;
		}
		return $kinds;
	}

	public static function python_accepts_punctuation(string $word): bool
	{
		return in_array($word, [
			'(', ')', '[', ']', '{', '}', ':', ',', '->', '.', '@', '=', '+', '-', '*', '+=', '-=', '*=', '/', '//', '%', '==', '!=', '<', '<=', '>', '>=',
			'~', '&', '^', '|', '&=', '^=', '|=',
		], true);
	}

	/** Match complete lexemes, trivia and error openers; the final alternative consumes unsupported code points. */
	private static function pattern(flavor $flavor): string
	{
		if (isset(self::$patterns[$flavor->value])) {
			return self::$patterns[$flavor->value];
		}
		$parts = [];
		foreach (self::punctuation_kinds($flavor) as $kind) {
			$spelling = $kind->label();
			self::$punctuation[$flavor->value][$spelling] = $kind;
			$parts[] = preg_quote($spelling, '~');
		}
		$trivia = '[ \t\r\n]++|//[^\r\n]*+|/\*[^*]*+(?:\*(?!/)[^*]*+)*+\*/|/\*[\s\S]*+\z';
		if ($flavor === flavor::python) {
			$trivia = '[ \t]++|\r?\n|\\#[^\r\n]*+';
		}
		elseif ($flavor === flavor::php) {
			$trivia .= '|\#(?!\[)[^\r\n]*+';
		}
		$strings = <<<'REGEX'
"[^"\\]*+(?:\\[\s\S][^"\\]*+)*+"|'[^'\\]*+(?:\\[\s\S][^'\\]*+)*+'
REGEX;
		if ($flavor === flavor::cpp) {
			$strings = 'f?' . $strings . '|f"[\s\S]*+\z';
		}
		elseif ($flavor === flavor::js) {
			$strings .= '|' . str_replace('"', '`', strstr($strings, '|', true)) . '|`[\s\S]*+\z';
		}
		$names = match ($flavor) {
			flavor::php => '\$[A-Za-z_][A-Za-z_0-9]*+|[A-Za-z_][A-Za-z_0-9]*+',
				flavor::cpp, flavor::python => '[A-Za-z_][A-Za-z_0-9]*+',
				flavor::js => '[A-Za-z_$][A-Za-z_$0-9]*+',
		};
		$numbers = '0[xX][0-9a-fA-F]*+|0[oO][0-7]*+|(?:[0-9]++(?:\.(?!\.)[0-9]*+)?|\.[0-9]++)(?:[eE][+-]?[0-9]*+)?';
		return self::$patterns[$flavor->value] = '~(?:' . $trivia . '|' . $strings . '|' . $names . '|'
			. $numbers . '|' . implode('|', $parts) . '|["\'][\s\S]*+\z|[\s\S])~';
	}

	/**
	 * Slow failure-only locator: report the start of the first invalid UTF-8 sequence, not a PCRE
	 * offset guess.
	 *
	 * Return: byte offset.
	 */
	private static function invalid_utf8_offset(string $text): int /** uint32 */
	{
		$size = strlen($text);
		for ($offset = 0; $offset < $size;)
		{
			$lead = ord($text[$offset]);
			if ($lead < 0x80) {
				$offset++;
				continue;
			}
			$length = match (true) {
				($lead >= 0xC2) && ($lead <= 0xDF) => 2,
					($lead >= 0xE0) && ($lead <= 0xEF) => 3,
					($lead >= 0xF0) && ($lead <= 0xF4) => 4,
					default => 0,
			};
			if (($length === 0) || ($offset + $length > $size)) {
				return $offset;
			}
			for ($index = 1; $index < $length; $index++) {
				$byte = ord($text[$offset + $index]);
				if (($byte < 0x80) || ($byte > 0xBF)) {
					return $offset;
				}
			}
			$second = ord($text[$offset + 1]);
			if ((($lead === 0xE0) && ($second < 0xA0)) || (($lead === 0xED) && ($second > 0x9F))
				|| (($lead === 0xF0) && ($second < 0x90)) || (($lead === 0xF4) && ($second > 0x8F))) {
				return $offset;
			}
			$offset += $length;
		}
		throw new \LogicException('PCRE reported invalid UTF-8 for valid source');
	}
}
