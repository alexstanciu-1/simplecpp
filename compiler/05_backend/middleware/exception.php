<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Recognize creation of the language's root exception at its prepared source site. */
final class Exception_Construction
{
	public static function message(ast_expression $site): ?ast_expression
	{
		if (!$site->type_def() instanceof type_exception) return null;
		if ($site instanceof ast_new_expression || ($site instanceof ast_call_expression && ($site->constructed_record() !== null
			|| $site->runtime_binding() === $site->type_def()->factory))) return $site->arguments[0];
		return null;
	}
}
