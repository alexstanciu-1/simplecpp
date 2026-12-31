<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Typed constant syntax; namespace publication shares the existing declaration pipeline. */
final class Constant_Syntax
{
	/** Normalize required flavor type/name spelling and retain one initializer node. */
	public static function read(Parser $parser, member_visibility $visibility = member_visibility::public, bool $namespace_constant = false, ?string $owner = null): ast_constant_declaration
	{
		$cursor = $parser->cursor;
		$start = $cursor->position();
		if ($cursor->keyword('static')) {
			$cursor->take_keyword('static');
			if ($cursor->at_end() || $cursor->tokens->text_at($cursor->position()) !== 'constexpr') {
				throw new diagnostic($cursor->tokens->source, $cursor->offset(), 'Expected constexpr');
			}
			$cursor->take(token_kind::identifier, 'constexpr');
		} else {
			$cursor->take_keyword('const');
		}
		if ($cursor->tokens->source->flavor === flavor::js) {
			$name = $cursor->name(token_kind::identifier);
			$cursor->take(token_kind::colon, ': (explicit constant type)');
			$type = $parser->named_type();
		}
		else {
			$type = $parser->named_type();
			$name = $cursor->name(token_kind::identifier);
		}
		$cursor->take(token_kind::assign, '=');
		if ($owner !== null && $cursor->tokens->source->flavor === flavor::php && in_array($type->name, type_registry::EXTENT_FAMILIES, true)) {
			$list = $parser->table_initializer($owner);
			$end = $cursor->take(token_kind::semicolon, '; after constant table') + 1;
			return new ast_member_table_constant($start, $end, $name, $parser->source_namespace(), $type, $list, $visibility);
		}
		$initializer = (($namespace_constant && type_registry::integer()->accepts_name($type->spelling()))
			|| ($owner !== null && $cursor->tokens->source->flavor === flavor::php
				&& type_registry::resolve($type->spelling())?->scalar_kind() === value_kind::integer))
			? $parser->integer_initializer($owner) : $parser->literal_initializer('Constant initializer requires a literal');
		$end = $cursor->take(token_kind::semicolon, '; after constant initializer') + 1;
		if (type_registry::literal_type($initializer) === null) {
			return new ast_computed_integer_constant($start, $end, $name, $parser->source_namespace(), $type, $initializer, $visibility);
		}
		return new ast_constant_declaration($start, $end, $name, $parser->source_namespace(), $type, $initializer, $visibility);
	}
}
