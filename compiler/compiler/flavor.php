<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Syntax selection belongs to each source, independently of project policy.
 *
 * Backing: Native backing width undecided; preserve cpp/php/js/py labels.
 */
enum flavor: string
{
	case cpp = 'cpp';
	case php = 'php';
	case js = 'js';
	case python = 'py';

	/** Canonical application source extension for this syntax flavor. */
	public function source_extension(): string
	{
		return $this === self::php ? 'phs' : $this->value;
	}

	/** Classic PHP scripts are outside the Simple C++ source inventory. */
	public static function require_source_path(string $path, ?self $selected = null): void
	{
		if (str_ends_with($path, '.php')) {
			throw new \RuntimeException("Classic PHP file '$path' cannot be compiled as Simple C++; use .phs for PHP-flavor source");
		}
		if ($selected !== null && $selected !== self::php && str_ends_with($path, '.phs')) {
			throw new \RuntimeException("Source '$path' requires the php flavor");
		}
	}

	/** Space-separated lexical inventory shared with the native scanner generator. */
	public function keyword_spellings(): string
	{
		return match ($this) {
			self::python => 'False None True and as assert async await break class continue def del elif else except finally for from global if import in is lambda nonlocal not or pass raise return self super try while with yield',
			self::cpp => 'async await trait match yield foreach interface implements abstract object_cast instanceof weak lock move xor global use as function echo auto class enum struct if else elseif return const true false null void for while do break continue switch case default namespace template typename new public private protected static try catch finally throw',
				self::js => 'trait match yield foreach interface implements abstract object_cast instanceof extends weak lock move enum struct public static xor global use as namespace export echo let function void class if else elseif return const true false null for while do break continue switch case default new try catch finally throw async await',
				self::php => 'yield global abstract and as async await break case catch class clean const continue data default do echo else elseif empty enum extends false final finally fn for foreach function if implements instanceof interface isset lock match move namespace new null object_cast or private protected public readonly return set static struct switch take template throw trait true try typename union unset use void weak while xor',
		};
	}

	/** Classify bounded lexical keywords; this does not establish semantic support. */
	public function word_kind(string $word): token_kind
	{
		return str_contains(' ' . $this->keyword_spellings() . ' ', ' ' . $word . ' ') ? token_kind::keyword : token_kind::identifier;
	}
}
