<?php

declare(strict_types=1);

/** Build the explicit reference variant of a controlled PHS fixture without changing its declarations in place. */
function specialize_fixture(string $source): string
{
	// Use token boundaries so examples inside strings and comments remain untouched.
	$input = '<?php ' . $source;
	$tokens = PhpToken::tokenize($input);
	$prefix = '';
	$record = false;
	$depth = 0;
	$start = null;
	foreach ($tokens as $i => $token) {
		if ($token->isIgnorable()) continue;
		$start ??= $i;
		if ($token->id === T_FUNCTION && $depth === (int)$record
			&& ($record || preg_match('/\G\s+\w+\s*</', $input, offset: $token->pos + strlen($token->text)))
			&& !str_contains($prefix, '#[Specialize]') && !str_contains($prefix, 'export')) {
			// Attributes precede the visibility modifier of a method.
			$tokens[$start]->text = '#[Specialize] ' . $tokens[$start]->text;
		}
		if ($token->text === '{') {
			if (!$depth) $record = str_contains($prefix, 'datastruct') && str_contains($prefix, '<') && !str_contains($prefix, 'export');
			++$depth;
		} elseif ($token->text === '}') {
			--$depth;
			if (!$depth) $record = false;
		}
		if (in_array($token->text, ['{', '}', ';'], true)) {
			$prefix = '';
			$start = null;
		} else $prefix .= $token->text;
	}
	return implode('', array_column(array_slice($tokens, 1), 'text'));
}

/** Copy one flat module into an independent source directory for the comparison build. */
function specialize_module(string $source, string $target): void
{
	if (!is_dir($target)) mkdir($target, recursive: true);
	if (realpath($source) === realpath($target)) throw new RuntimeException('Expected separate fixture directories');
	copy("$source/module.json", "$target/module.json");
	foreach (glob("$source/*.phs") as $path) {
		file_put_contents($target . '/' . basename($path), specialize_fixture(file_get_contents($path)));
	}
}

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
	if ($argc !== 3) throw new RuntimeException('Expected SOURCE_DIR TARGET_DIR');
	specialize_module($argv[1], $argv[2]);
}
