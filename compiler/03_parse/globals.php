<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Parse explicit global storage without treating its declaration as an implicit-main statement. */
final class Global_Syntax
{
	/** Flavor spelling is normalized before creating one shared global-declaration node. */
	public static function read(Parser $parser, bool $static = false, member_visibility $visibility = member_visibility::public): ast_global_declaration
	{
		$cursor = $parser->cursor;
		$start = $cursor->position() - ($static ? 1 : 0);
		if (!$static) $cursor->take_keyword('global');
		$type = null;
		switch ($cursor->tokens->source->flavor)
		{
			case flavor::cpp:
				if (!$static && $cursor->keyword('auto')) {
					$cursor->take_keyword('auto');
				}
				else {
					$type = $parser->named_type();
				}
				$name = $cursor->name(token_kind::identifier);
				break;
			case flavor::js:
				if (!$static) $cursor->take_keyword('let');
				$name = $cursor->name(token_kind::identifier);
				if ($static || $cursor->is(token_kind::colon)) {
					$cursor->take(token_kind::colon, ':');
					$type = $parser->named_type();
				}
				break;
			case flavor::php:
				if ($static && !$cursor->is(token_kind::variable)) $type = $parser->named_type();
				$name = $cursor->name(token_kind::variable);
				if ($type === null && ($static || !$cursor->is(token_kind::assign))) {
					$type = $parser->named_type();
				}
				break;
		}
		$initializer = null;
		if ($static && $cursor->tokens->source->flavor === flavor::php && $type?->name === 'function') {
			if (!$cursor->is(token_kind::semicolon)) throw new diagnostic($cursor->tokens->source, $cursor->offset(), 'Static callable property starts absent; assign its target in executable code');
		} elseif ($static && $cursor->tokens->source->flavor === flavor::php && $type?->name === 'dynamic') {
			if ($cursor->is(token_kind::assign)) {
				$cursor->take(token_kind::assign, '=');
				if ($cursor->tokens->text_at($cursor->position()) !== 'null') throw new diagnostic($cursor->tokens->source, $cursor->offset(), 'Static dynamic property starts as null; assign its container in executable code');
				$cursor->take($cursor->tokens->tokens[$cursor->position()]->kind, 'null');
			}
		} else {
			$cursor->take(token_kind::assign, '=');
			$initializer = $parser->literal_initializer('Expected scalar literal for global initializer', allow_case: !$static, allow_collection: $static);
		}
		if (!$static && $initializer instanceof ast_string_expression) {
			throw new diagnostic($cursor->tokens->source, $cursor->offset(), 'Expected scalar literal for global initializer');
		}
		$end = $cursor->take(token_kind::semicolon, '; (global initializer must be a scalar literal or enum case)') + 1;
		if (!$static && $initializer instanceof ast_name_expression) {
			if (!str_contains($initializer->name, '::') && !str_contains(ltrim($initializer->name, '\\'), '\\')) {
				throw new diagnostic($cursor->tokens->source, $cursor->offset(), 'Expected scalar literal or qualified enum case for global initializer');
			}
			return new ast_enum_global_declaration($start, $end, $name, $parser->source_namespace(), $type, $initializer, $visibility);
		}
		return new ast_global_declaration($start, $end, $name, $parser->source_namespace(), $type, $initializer, $visibility);
	}
}
