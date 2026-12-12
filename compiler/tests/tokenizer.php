<?php

declare(strict_types=1);
require_once __DIR__ . '/../boot.php';

use scpp\compiler\{diagnostic, flavor, source_file, Source_Frontend, token, token_kind, token_list};

function check(bool $condition, string $message): void
{
	if (!$condition) {
		throw new RuntimeException($message);
	}
}

$frontend = new Source_Frontend();
function scan(string $text, flavor $flavor = flavor::php): token_list
{
	global $frontend;
	return $frontend->scan(new source_file('memory', $text, $flavor));
}

foreach ([['int count = 3;', flavor::cpp, ['identifier', 'identifier', '=', 'integer', ';']],
		['$count int = 3;', flavor::php, ['variable', 'identifier', '=', 'integer', ';']],
		['let count: int = 3;', flavor::js, ['keyword', 'identifier', ':', 'identifier', '=', 'integer', ';']]] as [$text,
		$flavor, $expected]) {
	$list = scan($text, $flavor);
	check(array_map(fn(token $token): string => $token->kind->label(), $list->tokens) === $expected,
		'Equivalent declaration tokens');
	check($list->source->flavor === $flavor, 'Flavor retained per source');
}
foreach ([flavor::cpp, flavor::php, flavor::js] as $flavor)
{
	$list = scan('echo auto let int true', $flavor);
	$expected = match ($flavor) {
		flavor::php => ['keyword', 'identifier', 'identifier', 'identifier', 'keyword'],
			flavor::cpp => ['keyword', 'keyword', 'identifier', 'identifier', 'keyword'],
			flavor::js => ['keyword', 'identifier', 'keyword', 'identifier', 'keyword'],
	};
	check(array_map(fn(token $token): string => $token->kind->label(), $list->tokens) === $expected,
		'Flavor keyword boundary');
	check(scan(" \t\r\n/* bytes é 😀 */ // tail", $flavor)->tokens === [], 'Trivia and empty generation');
}
check(scan('')->tokens === [], 'Empty source');
check(scan('$a$b', flavor::js)->text_at(0) === '$a$b', 'JS dollar identifier');
check(count(scan('$a$b')->tokens) === 2, 'PHP variable boundary');
check(scan("# comment\n#[A]")->tokens[0]->kind === token_kind::attribute, 'Attribute is not a comment');
$list = scan('<< < < >> >/* gap */> <<= >>=');
check($list->operator_text_at(0) === '<<', 'Adjacent left angles');
check($list->operator_text_at(2) === '<', 'Whitespace prevents shift');
check($list->operator_text_at(4) === '>>', 'Adjacent right angles');
check($list->operator_text_at(6) === '>', 'Comment prevents shift');
check(($list->text_at(8) === '<<=') && ($list->text_at(9) === '>>='), 'Compound shifts');
check(array_map(fn(token $token): string => $token->kind->label(), scan('0 .5 12. 1e-3 -2 +3')->tokens) ===
	['integer', 'floating', 'floating', 'floating', '-', 'integer', '+', 'integer'], 'Decimal boundaries');
$text = "'a\\'b' \"é\0\"";
$list = scan($text);
check(($list->text_at(0) === "'a\\'b'") && ($list->text_at(1) === "\"é\0\""), 'Lossless quoted bytes');
foreach ([['$', flavor::php, 0], ['$1', flavor::php, 0], ['$a', flavor::cpp, 0],
		['#[A]', flavor::js, 0], ['# x', flavor::cpp, 0], ['1e+', flavor::php, 0],
		['12abc', flavor::php, 0], ['0x1g', flavor::cpp, 0], ['1.2.3', flavor::js, 0],
		["ok;\n/*", flavor::php, 4], ["'unfinished", flavor::php, 0], ["\0", flavor::js, 0],
		["\xff", flavor::php, 0]] as [$text, $flavor, $offset])
{
	try {
		scan($text, $flavor);
		throw new RuntimeException('Expected lexical failure: ' . bin2hex($text));
	}
	catch (diagnostic $error) {
		check($error->offset === $offset, 'Error points to opening byte');
	}
}
$source = new source_file('lines', "a\r\nb\n", flavor::cpp);
check($source->location(3) == new \scpp\compiler\source_location(2, 1), 'LF lines');
check($source->location(5) == new \scpp\compiler\source_location(3, 1), 'EOF location');
$content = "\né\r\n\n\0abc\n🙂";
$snapshot = new source_file('byte-columns', $content, flavor::php);
$line = $column = 1;
for ($offset = 0; $offset <= strlen($content); ++$offset) {
	check($snapshot->location($offset) == new \scpp\compiler\source_location($line, $column), 'Location at byte ' . $offset);
	if ($offset < strlen($content) && $content[$offset] === "\n") {
		++$line;
		$column = 1;
	} else {
		++$column;
	}
}
$old = scan('old');
scan('new', flavor::js);
check(($old->text_at(0) === 'old') && ($old->source->flavor === flavor::php), 'Old generation stays intact');
foreach ([[new token(0, 2, token_kind::identifier), new token(1, 1, token_kind::identifier)], [new token(5, 1,
				token_kind::identifier)]] as $tokens)
{
	try {
		new token_list($source, $tokens);
		throw new RuntimeException('Expected invalid publication');
	}
	catch (InvalidArgumentException) {
	}
}
try {
	$old->tokens = [];
	throw new RuntimeException('Expected immutable publication');
}
catch (Error) {
}
check(count(scan(str_repeat('x;', 10000))->tokens) === 20000, 'Long flat source');
// The public token boundary rejects arbitrary strings, even valid serialized labels.
try {
	new token(0, 1, 'identifier');
	throw new RuntimeException('Expected enum-only kind');
}
catch (TypeError) {
}
check(token_kind::tryFrom(0) === null, 'Unknown lexical kind rejected');
check(token_kind::identifier->value === 1, 'Explicit identifier ID');
check(token_kind::variable->value === 2, 'Explicit variable ID');
foreach (token_kind::cases() as $kind)
{
	check(is_int($kind->value) && ($kind->value > 0) && ($kind->value <= 127), 'Kind ID fits seven bits');
	check(token_kind::from($kind->value) === $kind, 'Integer kind round trip');
	if (!in_array($kind, [token_kind::identifier, token_kind::variable, token_kind::integer,
				token_kind::floating, token_kind::single_string, token_kind::double_string, token_kind::template_string, token_kind::keyword,
				token_kind::interpolated_string_start, token_kind::interpolated_string_text, token_kind::interpolated_string_end,
				token_kind::newline, token_kind::indent, token_kind::dedent],
			true)) {
		$python_only = in_array($kind, [token_kind::at_sign, token_kind::double_slash], true);
		$list = scan($kind->label(), $python_only ? flavor::python : flavor::php);
		check((count($list->tokens) === ($python_only ? 2 : 1)) && ($list->tokens[0]->kind === $kind),
			'Punctuation enum classification');
	}
}
$interpolation = scan('"é{raw} {$row["}"] ?? "{text}"}!"', flavor::php);
check(array_map(fn(token $t): token_kind => $t->kind, $interpolation->tokens) === [
	token_kind::interpolated_string_start, token_kind::interpolated_string_text, token_kind::lbrace,
	token_kind::variable, token_kind::lbracket, token_kind::double_string, token_kind::rbracket,
	token_kind::coalesce, token_kind::double_string, token_kind::rbrace, token_kind::interpolated_string_text,
	token_kind::interpolated_string_end,
], 'PHP interpolation retains ordinary tokens within the braced expression');
check($interpolation->text_at(1) === 'é{raw} ' && $interpolation->text_at(5) === '"}"'
	&& $interpolation->text_at(10) === '!', 'Literal braces and quotes retain their source bytes');
foreach ([flavor::php, flavor::cpp, flavor::js] as $flavor) {
	$list = scan('0..<3', $flavor);
	check(array_map(fn(token $t): token_kind => $t->kind, $list->tokens) === [
		token_kind::integer, token_kind::dot, token_kind::dot, token_kind::less, token_kind::integer,
	], 'Compact each range retains its integer and delimiter');
}
// Consumers distinguish keywords by retained spelling, not by a separate token tag.
foreach ([flavor::cpp, flavor::php, flavor::js] as $flavor)
{
	$list = scan('if else return', $flavor);
	foreach (['if', 'else', 'return'] as $index => $word) {
		check($list->tokens[$index]->kind === token_kind::keyword, 'Shared keyword kind');
		check($list->text_at($index) === $word, 'Consumer reads exact keyword spelling');
	}
	$list = scan('iffy Else returning', $flavor);
	foreach ($list->tokens as $token) {
		check($token->kind === token_kind::identifier, 'Keyword matching is exact and case-sensitive');
	}
}

// UTF-8 is a whole-source precondition; token and diagnostic locations remain byte-based.
foreach ([flavor::cpp, flavor::php, flavor::js] as $flavor)
{
	$text = "// Ελληνικά 😀\n'Română 日本語 é\0' ;";
	$list = scan($text, $flavor);
	check(count($list->tokens) === 2, 'Unicode comment/string token count');
	check($list->tokens[0]->offset === strpos($text, "'"), 'Unicode prefix byte offset');
	check($list->tokens[0]->length === strlen("'Română 日本語 é\0'"), 'Unicode token byte length');
	check($list->tokens[1]->offset === strlen($text) - 1, 'Following punctuation byte offset');
	foreach (["\x80", "\xC0\xAF", "\xE2\x82", "\xED\xA0\x80", "\xF4\x90\x80\x80", "\xFF"] as $invalid)
	{
		foreach (["// é\n'", "// é\n// ", "// é\n/* "] as $prefix)
		{
			try {
				scan($prefix . $invalid . "' */", $flavor);
				throw new RuntimeException('Invalid UTF-8 accepted');
			}
			catch (diagnostic $error) {
				check($error->offset === strlen($prefix), 'Invalid sequence start byte');
				check(str_ends_with($error->getMessage(), 'Invalid UTF-8 source'), 'UTF-8 diagnostic');
			}
		}
	}
	foreach (['café', "x\u{00A0}", "\u{FEFF}x"] as $text)
	{
		try {
			scan($text, $flavor);
			throw new RuntimeException('Unicode identifiers/whitespace/BOM silently admitted');
		}
		catch (diagnostic $error) {
			check(str_ends_with($error->getMessage(), 'Unsupported token'), 'ASCII lexical policy retained');
		}
	}
	foreach ([['1e+', 'Expected exponent digits'], ['12abc', 'Unsupported numeric literal'],
			['1.2.3', 'Unsupported numeric literal'], ['/*', 'Unterminated block comment'], ['/*/',
				'Unterminated block comment'],
			["'unfinished\\", 'Unterminated quoted string']] as [$bad, $message])
	{
		try {
			scan("// é\n" . $bad, $flavor);
			throw new RuntimeException('Malformed lexeme accepted');
		}
		catch (diagnostic $error) {
			check($error->offset === strlen("// é\n"), 'Original diagnostic anchor retained');
			check(str_ends_with($error->getMessage(), $message), 'Original diagnostic text retained');
		}
	}
}
// Exercise regex repetition without depending on source-size-specific engine limits.
$long = '"' . str_repeat('a\\"😀', 20000) . '"';
check(scan($long)->tokens[0]->length === strlen($long), 'Long escaped Unicode string');
check(scan('/*' . str_repeat('**é', 20000) . '*/')->tokens === [], 'Long block comment');
try {
	scan(str_repeat('a', 16777216));
	throw new RuntimeException('Oversized token accepted');
}
catch (diagnostic $error) {
	check(($error->offset === 0) && str_ends_with($error->getMessage(), 'Token length exceeds 24-bit capacity'),
		'Token size diagnostic retained');
}
foreach ([['/*' . str_repeat('x/*', 20000), 'Unterminated block comment'],
		['"' . str_repeat('a\\"', 20000), 'Unterminated quoted string']] as [$text, $message])
{
	try {
		scan($text);
		throw new RuntimeException('Long malformed lexeme accepted');
	}
	catch (diagnostic $error) {
		check(($error->offset === 0) && str_ends_with($error->getMessage(), $message),
			'Long malformed diagnostic');
	}
}
echo "Tokenizer checks passed\n";
