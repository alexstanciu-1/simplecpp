<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Normalize PHP case declarations and C++/JS comma-separated cases without resolving values. */
final class Enum_Syntax
{
	/** Retain cases and source callables. @param ast_record_member[] $members */
	public static function read(Parser $parser, statement_grammar $grammar, array &$members /** list<ast_record_member> */): ast_enum_declaration|ast_payload_enum_declaration
	{
		$c = $parser->cursor;
		$start = $c->position();
		$flavor = $c->tokens->source->flavor;
		$c->take_keyword('enum');
		$name = $c->name(token_kind::identifier);
		if (type_registry::resolve($name) !== null || type_registry::generic_arity($name) !== null || $name === 'void' || ($flavor === flavor::php && $name === 'never') || $name === Iterator_Contract::NAME) {
			throw new diagnostic($c->tokens->source, $c->offset(), 'Reserved type name: ' . $name);
		}
		$referenced = false;
		$backing = null;
		if ($c->is(token_kind::colon)) {
			$c->take(token_kind::colon, ':');
			$backing = $parser->named_type();
		}
		$c->take(token_kind::lbrace, '{');
		$cases = [];
		$variants = [];
		while (!$c->is(token_kind::rbrace)) {
			$at = $c->position();
			$static = false;
			$private = false;
			if ($flavor === flavor::php) {
				// PHP permits visibility on either side of static.
				$static = $c->keyword('static');
				if ($static) $c->take_keyword('static');
				$private = $c->keyword('private');
				if ($private) $c->take_keyword('private');
				elseif ($c->keyword('public')) $c->take_keyword('public');
				if (!$static && $c->keyword('static')) {
					$c->take_keyword('static');
					$static = true;
				}
				if (($private && !$static) || $c->keyword('protected')) {
					throw new diagnostic($c->tokens->source, $c->offset(), 'PHP enum methods require public instance or public/private static declarations');
				}
				if ($static && !$grammar->function_start($parser)) {
					throw new diagnostic($c->tokens->source, $c->offset(), 'Expected static enum method');
				}
			} elseif ($c->keyword('public')) {
				$c->take_keyword('public');
				if ($flavor === flavor::cpp) {
					$c->take(token_kind::colon, ':'); continue;
				}
			}
			if ($flavor === flavor::php && $c->keyword('const')) {
				$constant = Constant_Syntax::read($parser, owner: $name);
				if (!($constant instanceof ast_member_table_constant)) throw new diagnostic($c->tokens->source, $c->tokens->tokens[$at]->offset, 'Enum constants require a fixed enum table');
				$members[] = $constant;
				continue;
			}
			if ($c->keyword('private') || $c->keyword('static') || $c->keyword('protected')) {
				throw new diagnostic($c->tokens->source, $c->offset(), 'Enum methods must be public instance methods');
			}
			$js_method = $flavor === flavor::js && $c->is(token_kind::identifier) && $c->next_is(token_kind::lparen);
			$method = $js_method ? $parser->named_function_header(false, false, false)
				: ($grammar->function_start($parser) ? $grammar->function_header($parser, static: $static, private: $private, method: true) : null);
			if ($method !== null) {
				if (in_array($method->short_name, ['__construct', 'constructor'], true)) {
					throw new diagnostic($c->tokens->source, $c->offset(), 'Enums do not have constructors');
				}
				$members[] = $parser->callable_body($grammar, $method, $name);
				continue;
			}
			if ($flavor === flavor::php) $c->take_keyword('case');
			$case_name = $c->enum_case_name();
			if ($flavor === flavor::php && !$c->is(token_kind::assign)) {
				$payloads = [];
				if ($c->is(token_kind::lparen)) {
					$c->take(token_kind::lparen, '(');
					while (true) {
						$written = $parser->named_type();
						$payload_name = $c->is(token_kind::variable) ? $c->binding_name(token_kind::variable) : null;
						$payloads[] = new ast_enum_payload($written, $payload_name, $c->position());
						if (!$c->is(token_kind::comma)) break;
						$c->take(token_kind::comma, ',');
						if ($c->is(token_kind::rparen)) break;
					}
					$c->take(token_kind::rparen, ') after enum payloads');
				}
				$end = $c->take(token_kind::semicolon, ';') + 1;
				if (isset($variants[$case_name])) {
					throw new diagnostic($c->tokens->source, $c->tokens->tokens[$at]->offset, 'Duplicate enum case: ' . $case_name);
				}
				$variants[$case_name] = new ast_payload_enum_case($case_name, count($variants), $payloads, $at, $end);
				continue;
			}
			$c->take(token_kind::assign, '= (explicit enum value)');
			$value = $parser->literal_initializer('Enum case requires an integer literal or string literal', $flavor === flavor::php);
			if ($value::class === ast_name_expression::class && $value->constant_only && str_contains($value->name, '::')) {
				$referenced = true;
			} elseif (!($value instanceof ast_integer_expression) && !($value instanceof ast_string_expression)) {
				throw new diagnostic($c->tokens->source, $c->tokens->tokens[$value->start]->offset, 'Enum case requires an integer literal or string literal');
			}
			$end = $c->position();
			if ($flavor === flavor::php) $end = $c->take(token_kind::semicolon, ';') + 1;
			elseif (!$c->is(token_kind::rbrace)) {
				if ($c->is(token_kind::semicolon)) $c->take(token_kind::semicolon, ';');
				else $c->take(token_kind::comma, ',');
			}
			$case = new ast_enum_case($case_name, $value, $at, $end);
			if (isset($cases[$case_name])) {
				$tail = $cases[$case_name];
				while ($tail->duplicate_element() !== null) $tail = $tail->duplicate_element();
				$tail->link_duplicate($case);
			} else $cases[$case_name] = $case;
		}
		$c->take(token_kind::rbrace, '}');
		if ($flavor === flavor::cpp && $c->is(token_kind::semicolon)) $c->take(token_kind::semicolon, ';');
		foreach ($members as $member) {
			if ($member instanceof ast_member_table_constant && isset($cases[$member->short_name])) throw new diagnostic($c->tokens->source, $c->tokens->tokens[$member->start]->offset, 'Enum table conflicts with case: ' . $member->short_name);
		}
		if ($variants) {
			if ($backing !== null || $cases || $members) {
				throw new diagnostic($c->tokens->source, $c->tokens->tokens[$start]->offset,
					'Payload enums require unbacked cases without methods');
			}
			return new ast_payload_enum_declaration($name, $parser->source_namespace(), $variants, $start, $c->position());
		}
		if ($referenced) return new ast_dependent_enum($name, $parser->source_namespace(), $backing, $cases, $start, $c->position(), $members);
		return new ast_enum_declaration($name, $parser->source_namespace(), $backing, $cases, $start, $c->position(), $members);
	}
}
