<?php

declare(strict_types=1);
namespace scpp\compiler;

/** A use-site method adaptation. A null alias marks the contributed method as an override. */
final class trait_method_adaptation
{
	public private(set) string $original_name;
	public private(set) ?string $alias_name;
	public private(set) int $adaptation_token /** uint32 */;

	public function __construct(string $original_name, ?string $alias_name, int $adaptation_token /** uint32 */)
	{
		$this->original_name = $original_name;
		$this->alias_name = $alias_name;
		$this->adaptation_token = $adaptation_token;
	}
}

/** Parse record members and preserve their declaration order and visibility. */
final class Record_Syntax
{
	/** Parse members in source order. @param ast_record_member[] $members */
	public static function read(Parser $parser, statement_grammar $grammar, array &$members /** list<ast_record_member> */, ?string $specialized_name = null): ast_field_owner
	{
		$c = $parser->cursor;
		$flavor = $c->tokens->source->flavor;
		$start = $c->position();
		$abstract = false;
		$final = false;
		$data = false;
		$readonly_class = false;
		while (!$c->at_end() && in_array($modifier = $c->tokens->text_at($c->position()), ['abstract', 'final', 'data', 'readonly'], true)) {
			if ($modifier === 'readonly' && $flavor !== flavor::php) break;
			if (($modifier === 'readonly' && $readonly_class) || ($modifier === 'abstract' && $abstract) || ($modifier === 'final' && $final) || ($modifier === 'data' && $data)) {
				throw new diagnostic($c->tokens->source, $c->offset(), 'Duplicate class modifier: ' . $modifier);
			}
			if ($modifier === 'abstract') $abstract = true;
			elseif ($modifier === 'final') $final = true;
			elseif ($modifier === 'readonly') $readonly_class = true;
			else $data = true;
			$c->take($c->tokens->tokens[$c->position()]->kind, $modifier);
		}
		if ($readonly_class && !$c->keyword('class')) throw new diagnostic($c->tokens->source, $c->offset(), 'Readonly requires a class');
		if ($data && !($c->keyword('class') || $c->keyword('struct'))) throw new diagnostic($c->tokens->source, $c->offset(), 'Data requires a class or struct');
		$trait = $c->keyword('trait');
		$union = $c->keyword('union');
		$kind = $c->keyword('interface') ? record_kind::interface_type
			: ($c->keyword('class') ? record_kind::class_type : record_kind::structure);
		$c->take_keyword($trait ? 'trait' : match ($kind) {
			record_kind::interface_type => 'interface',
			record_kind::class_type => 'class',
			default => $union ? 'union' : 'struct',
		});
		if ($kind === record_kind::interface_type) $abstract = true;
		$name_at = $c->position();
		$name = $c->name(token_kind::identifier);
		if ($flavor === flavor::cpp && !$c->at_end() && $c->tokens->text_at($c->position()) === 'final') {
			if ($final) throw new diagnostic($c->tokens->source, $c->offset(), 'Duplicate class modifier: final');
			$c->take($c->tokens->tokens[$c->position()]->kind, 'final');
			$final = true;
		}
		if ($final && ($abstract || $kind !== record_kind::class_type)) throw new diagnostic($c->tokens->source, $c->offset(), 'Final requires a non-abstract class');
		if (type_registry::resolve($name) !== null || type_registry::generic_arity($name) !== null || $name === 'void' || ($flavor === flavor::php && $name === 'never') || $name === Iterator_Contract::NAME) {
			throw new diagnostic($c->tokens->source, $c->tokens->tokens[$start + 1]->offset, 'Reserved type name: ' . $name);
		}
		$generic = [];
		if ($c->is(token_kind::less) && $flavor === flavor::php) {
			if (!$data || $kind !== record_kind::structure || $trait || $union || $abstract) {
				throw new diagnostic($c->tokens->source, $c->offset(), 'Authored generic records require a data struct');
			}
			$generic = self::generic_parameters($c, $name);
		}
		$base = null;
		if ($flavor === flavor::python && $c->is(token_kind::lparen)) {
			$c->take(token_kind::lparen, '(');
			$base = $parser->named_type();
			$c->take(token_kind::rparen, ') after a single base class');
		} elseif ($flavor !== flavor::python && ($flavor === flavor::cpp ? $c->is(token_kind::colon) : $c->keyword('extends'))) {
			if ($flavor === flavor::cpp) {
				$c->take(token_kind::colon, ':');
				if ($c->keyword('public')) $c->take_keyword('public');
			} else $c->take_keyword('extends');
			$base = $parser->named_type();
		}
		$interfaces = [];
		if ($kind === record_kind::interface_type && $base !== null) {
			$interfaces[] = $base;
			$base = null;
		}
		if ($flavor !== flavor::python && ($c->keyword('implements') || (($interfaces !== [] || ($flavor === flavor::cpp && $base !== null)) && $c->is(token_kind::comma)))) {
			if ($c->keyword('implements')) {
				if ($kind === record_kind::interface_type) throw new diagnostic($c->tokens->source, $c->offset(), 'Interfaces extend other interfaces');
				$c->take_keyword('implements');
			}
			else $c->take(token_kind::comma, ',');
			do {
				if ($flavor === flavor::cpp && $c->keyword('public')) $c->take_keyword('public');
				$interfaces[] = $parser->named_type();
				if (!$c->is(token_kind::comma)) break;
				$c->take(token_kind::comma, ',');
			} while (true);
		}
		if ($trait && ($abstract || $final || $base !== null || $interfaces !== [])) throw new diagnostic($c->tokens->source, $c->offset(), 'Traits require an ordinary member body');
		$body_start = $c->position();
		$uses = [];
		$adaptations_by_trait = [];
		$previous = $parser->enter_declaring_type($name);
		try {
			$fields = self::members($parser, $grammar, $name, $kind, $base !== null || $trait, $trait, $members, $uses, $adaptations_by_trait, readonly_class: $readonly_class);
		} finally {
			$parser->enter_declaring_type($previous);
		}
		if ($union && ($abstract || $base !== null || $interfaces || $uses || $members || !$fields)) {
			throw new diagnostic($c->tokens->source, $c->tokens->tokens[$start]->offset,
				'Restricted unions require a nonempty instance-field body');
		}
		if ($trait) return new ast_trait_declaration($name, $parser->source_namespace(), $start, $c->position(), $body_start, $fields, $members, $uses);
		$hooks = [];
		$parser->contribute($name, $uses, $adaptations_by_trait, $fields, $members, $hooks);
		$end = $c->position();
		if ($flavor === flavor::python) {
			while ($c->tokens->tokens[$end - 1]->kind === token_kind::dedent) --$end;
		}
		if ($generic !== [] && ($base !== null || $interfaces !== [] || $uses !== [])) {
			throw new diagnostic($c->tokens->source, $c->tokens->tokens[$name_at]->offset,
				'Generic data structs do not support inheritance or traits');
		}
		if ($generic !== []) {
			$names = [];
			foreach ($members as $member) {
				if (!$member instanceof ast_function_declaration || $member->is_static || $member->is_private || $member->is_protected
					|| $member->is_constructor() || $member->is_destructor() || $member->is_async || $member->is_abstract
					|| $member->has_virtual_dispatch() || $member->returns_reference) {
					throw new diagnostic($c->tokens->source, $c->tokens->tokens[$member->start]->offset,
						'Generic data structs support ordinary public instance methods');
				}
				if (($parameter = array_key_first($member->generic_parameters)) !== null
					&& (isset($generic[$parameter]) || Type_Resolution::registered_builtin($parameter))) {
					throw new diagnostic($c->tokens->source, $c->tokens->tokens[$member->start]->offset,
						'A method type parameter must differ from the receiver type parameter and runtime type names');
				}
				if (isset($names[$member->short_name])) {
					throw new diagnostic($c->tokens->source, $c->tokens->tokens[$member->start]->offset,
						'Duplicate generic record method: ' . $member->short_name);
				}
				$names[$member->short_name] = true;
			}
			foreach ($fields as $field) {
				if ($field->type_reference instanceof ast_compound_type_reference) {
					throw new diagnostic($c->tokens->source, $c->tokens->tokens[$field->start]->offset,
						'Generic data struct fields require a single storage type');
				}
			}
		}
		if ($generic !== [] && $specialized_name === null) {
			$template = new ast_generic_record_declaration($name, $parser->source_namespace(), $fields, $start, $end, $generic, $name_at, $members);
			$members = [];
			return $template;
		}
		// Receiver-bound implementations are materialized by method demand.
		if ($specialized_name !== null) $members = [];
		$record = new ast_record_declaration($specialized_name ?? $name, $parser->source_namespace(), $fields, $start, $end, $members, $base, $kind, $abstract, $interfaces, $final, $hooks, $data, $name_at, $readonly_class, $union);
		foreach ($uses as $use) $use->attach($record);
		return $record;
	}

	/** Read one or two distinct record binders and their constraints. @return array<string,int> */
	private static function generic_parameters(Syntax_Cursor $c, string $record): array /** array<string,int> */
	{
		$c->take(token_kind::less, '<');
		$parameters = [];
		do {
			if ($parameters !== []) $c->take(token_kind::comma, ', between type parameters');
			$at = $c->offset();
			if (count($parameters) === 2) {
				throw new diagnostic($c->tokens->source, $at, 'Generic data structs support at most two type parameters');
			}
			$name = $c->name(token_kind::identifier);
			if ($name === $record || in_array($name, $parameters, true) || Type_Resolution::registered_builtin($name)) {
				throw new diagnostic($c->tokens->source, $at, 'Generic data structs require distinct type parameter names: ' . $name);
			}
			$parameters[] = $name;
		} while ($c->is(token_kind::comma));
		$c->close_type();
		return self::constraints($c, $parameters, true);
	}

	/** Preserve declaration order even when where clauses appear in a different order.
	 * @param string[] $parameters @return array<string,int> */
	public static function constraints(Syntax_Cursor $c, array $parameters /** list<string> */, bool $record): array /** array<string,int> */
	{
		$at = $c->offset();
		if ($c->name(token_kind::identifier) !== 'where') {
			throw new diagnostic($c->tokens->source, $at, 'Generic ' . ($record ? 'data structs' : 'functions') . ' require Copyable, Movable or DefaultConstructible constraints');
		}
		$constraints = array_fill_keys($parameters, 0);
		foreach ($parameters as $position => $_) {
			if ($position > 0) $c->take(token_kind::comma, ', between type parameter constraints');
			$at = $c->offset();
			$name = $c->name(token_kind::identifier);
			if (($constraints[$name] ?? null) !== 0) {
				throw new diagnostic($c->tokens->source, $at, 'Expected one constraint for each type parameter: ' . $name);
			}
			$c->take(token_kind::colon, ':');
			do {
				if ($constraints[$name]) $c->take(token_kind::comma, ',');
				$at = $c->offset();
				$word = $c->name(token_kind::identifier);
				$flag = Generic_Capabilities::FLAGS[$word] ?? 0;
				if (!$flag || ($constraints[$name] & $flag)) {
					throw new diagnostic($c->tokens->source, $at, 'Unknown or duplicate generic capability: ' . $word);
				}
				$constraints[$name] |= $flag;
			} while ($c->is(token_kind::comma) && ($c->tokens->tokens[$c->position() + 2]->kind ?? null) !== token_kind::colon);
			if ($constraints[$name] === Generic_Capabilities::EQUALITY) {
				throw new diagnostic($c->tokens->source, $at, $record ? 'Generic data struct type parameters require Copyable: ' . $name : 'Expected Copyable generic capability');
			}
		}
		return $constraints;
	}

	/**
	 * @param ast_record_member[] $members
	 * @param array<string,list<trait_method_adaptation>> $adaptations_by_trait Trait method adaptations in source order.
	 * @param ast_type_reference[] $uses
	 * @return ast_instance_field[]
	 */
	public static function members(Parser $parser, statement_grammar $grammar, string $name, record_kind $kind,
		bool $derived, bool $trait, array &$members /** list<ast_record_member> */, array &$uses /** array<string,ast_type_reference> */, array &$adaptations_by_trait /** array<string,list<trait_method_adaptation>> */, ?string $origin_name = null, bool $readonly_class = false): array /** array<string,ast_instance_field> */
	{
		$c = $parser->cursor;
		$flavor = $c->tokens->source->flavor;
		$python = $flavor === flavor::python;
		$parser->open_suite($grammar, '{');
		$close = $python ? token_kind::dedent : token_kind::rbrace;
		$fields = [];
		$private_section = false;
		$protected_section = false;
		while (!$c->is($close)) {
			if ($python && $c->keyword('pass')) {
				$c->take_keyword('pass');
				$c->take(token_kind::newline, 'NEWLINE');
				continue;
			}
			if ($c->keyword('use')) {
				if ($kind === record_kind::interface_type) throw new diagnostic($c->tokens->source, $c->offset(), 'Interfaces cannot compose traits');
				$c->take_keyword('use');
				$group = false;
				do {
					$use = $parser->named_type();
					if ($use->first_child !== null) throw new diagnostic($c->tokens->source, $c->offset(), 'Expected a trait name');
					if (isset($uses[$use->name])) throw new diagnostic($c->tokens->source, $c->offset(), 'Duplicate trait use: ' . $use->name);
					$uses[$use->name] = $use;
					if (!$c->is(token_kind::comma)) break;
					$c->take(token_kind::comma, ',');
					$group = true;
				} while (true);
				if ($c->is(token_kind::lbrace)) {
					if ($trait || $group) throw new diagnostic($c->tokens->source, $c->offset(), 'Trait aliases require one direct use in a class or struct');
					$c->take(token_kind::lbrace, '{');
					while (!$c->is(token_kind::rbrace)) {
						$at = $c->position();
						$original = $c->method_name();
						if ($flavor === flavor::php && $original === 'override' && !$c->at_end() && $c->tokens->text_at($c->position()) !== 'as') {
							$adaptations_by_trait[$use->name][] = new trait_method_adaptation($c->method_name(), null, $at);
							$c->take(token_kind::semicolon, '; after trait override');
							continue;
						}
						foreach (['as', 'private'] as $word) {
							if ($c->at_end() || $c->tokens->text_at($c->position()) !== $word) throw new diagnostic($c->tokens->source, $c->offset(), 'Expected ' . $word . ' in trait alias');
							$c->take($c->tokens->tokens[$c->position()]->kind, $word);
						}
						$alias = $c->method_name();
						if (in_array($alias, ['__construct', '__destruct'], true) || ($flavor === flavor::js && in_array($alias, ['constructor', 'destructor'], true)) || ($flavor === flavor::cpp && $alias === $name)) throw new diagnostic($c->tokens->source, $c->offset(), 'Expected ordinary trait method alias');
						$adaptations_by_trait[$use->name][] = new trait_method_adaptation($original, $alias, $at);
						$c->take(token_kind::semicolon, '; after trait alias');
					}
					$c->take(token_kind::rbrace, '}');
				} else $c->take(token_kind::semicolon, '; after trait use');
				continue;
			}
			$field_start = $c->position();
			$attributes = [];
			if (($flavor === flavor::js && $c->is(token_kind::at_sign))
				|| ($c->is(token_kind::attribute) && ($c->tokens->tokens[$field_start + 2]->kind ?? null) === token_kind::dot)) {
				$attributes = $parser->reflection_attributes();
			}
			$modifiers = [];
			self::modifiers($c, $modifiers, true);
			// JS visibility spellings are contextual identifiers; recognize them only before a member.
			$js_visibility = $flavor === flavor::js && $c->is(token_kind::identifier)
				&& ($c->next_is(token_kind::identifier) || $c->next_is(token_kind::keyword))
				&& in_array($c->tokens->text_at($c->position()), ['private', 'protected'], true);
			$protected = $c->keyword('protected') || ($js_visibility && $c->tokens->text_at($c->position()) === 'protected');
			$private = $c->keyword('private') || ($js_visibility && !$protected);
			$public = $c->keyword('public');
			$private_set = false;
			if ($private || $protected || $public) {
				$c->take($js_visibility ? token_kind::identifier : token_kind::keyword, 'visibility');
				if ($flavor === flavor::php && ($public || $protected) && $c->keyword('private')) {
					$c->take_keyword('private');
					$c->take(token_kind::lparen, '(set)');
					$c->take_keyword('set');
					$c->take(token_kind::rparen, ') after set');
					$private_set = true;
				}
				if ($flavor === flavor::cpp) {
					$c->take(token_kind::colon, ':');
					$private_section = $private;
					$protected_section = $protected;
					continue;
				}
			}
			if ($flavor === flavor::cpp) {
				$private = $private_section;
				$protected = $protected_section;
			}
			self::modifiers($c, $modifiers, false);
			$static = $c->keyword('static');
			if ($private_set && ($static || $c->keyword('const'))) {
				throw new diagnostic($c->tokens->source, $c->offset(), 'private(set) requires an instance field');
			}
			if ($attributes && ($static || $private || $protected || $c->keyword('function') || $c->keyword('const'))) {
				throw new diagnostic($c->tokens->source, $c->offset(), 'Reflection attributes require a public instance property');
			}
			if ($kind === record_kind::interface_type && (($static && $flavor !== flavor::php) || $private || $protected || $c->keyword('const'))) throw new diagnostic($c->tokens->source, $c->offset(), 'Interfaces admit only public method contracts');
			$visibility = $private ? member_visibility::private : ($protected ? member_visibility::protected : member_visibility::public);
			if ($static && $flavor === flavor::cpp && $c->next_is(token_kind::identifier)
				&& $c->tokens->text_at($c->position() + 1) === 'constexpr') {
				$members[] = Constant_Syntax::read($parser, $visibility, owner: $name);
				continue;
			}
			if ($static) $c->take_keyword('static');
			self::modifiers($c, $modifiers, false);
			if (!$static && $flavor !== flavor::cpp && $c->keyword('const')) {
				$members[] = Constant_Syntax::read($parser, $visibility, owner: $name);
				continue;
			}
			$readonly = !$python && $c->tokens->text_at($c->position()) === 'readonly';
			if ($readonly) {
				$c->take($c->is(token_kind::keyword) ? token_kind::keyword : token_kind::identifier, 'readonly');
				if ($static) throw new diagnostic($c->tokens->source, $c->offset(), 'Readonly static properties are deferred');
			}
			$constructor = match ($flavor) {
				flavor::php => $c->keyword('function') && $c->tokens->text_at($c->position() + 1) === '__construct',
				flavor::cpp => $c->tokens->text_at($c->position()) === ($origin_name ?? $name) && $c->next_is(token_kind::lparen),
				flavor::js => $c->tokens->text_at($c->position()) === 'constructor' && $c->next_is(token_kind::lparen),
				flavor::python => $c->keyword('def') && $c->tokens->text_at($c->position() + 1) === '__init__',
			};
			$destructor = match ($flavor) {
				flavor::php => $c->keyword('function') && $c->tokens->text_at($c->position() + 1) === '__destruct',
				flavor::cpp => $c->tokens->text_at($c->position()) === '~',
				flavor::js => $c->tokens->text_at($c->position()) === 'destructor' && $c->next_is(token_kind::lparen),
				flavor::python => false,
			};
			if ($constructor && $kind === record_kind::interface_type) throw new diagnostic($c->tokens->source, $c->offset(), 'Interface constructors are forbidden');
			if ($destructor) {
				if ($static || $kind === record_kind::interface_type || $modifiers !== []) throw new diagnostic($c->tokens->source, $c->offset(), 'Expected ordinary instance destructor');
				if ($flavor === flavor::php) $c->take_keyword('function');
				elseif ($flavor === flavor::cpp) $c->take($c->tokens->tokens[$c->position()]->kind, '~');
				$at = $c->position();
				$written = $c->name(token_kind::identifier);
				if ($flavor === flavor::cpp && $written !== ($origin_name ?? $name)) throw new diagnostic($c->tokens->source, $c->offset(), 'Destructor must name the declaring record or trait');
				$c->take(token_kind::lparen, '(');
				$c->take(token_kind::rparen, ') after zero destructor parameters');
				$method = new ast_function_declaration('__destruct', new ast_type_reference($at, $at, 'void'),
					$field_start, $c->position(), false, $parser->source_namespace(), private: $private, protected: $protected);
			} elseif ($constructor) {
				if ($static) throw new diagnostic($c->tokens->source, $c->offset(), 'Constructor cannot be static');
				if ($flavor === flavor::php) $c->take_keyword('function');
				if ($python) $c->take_keyword('def');
				$at = $c->position();
				$c->name(token_kind::identifier);
				$parameters = $parser->parameters($python, constructor: true);
				foreach ($parameters as $parameter) {
					if ($parameter->mode === passing_mode::reference) {
						throw new diagnostic($c->tokens->source, $c->offset(), 'Constructors cannot take writable reference parameters');
					}
				}
				$void = new ast_type_reference($at, $at, 'void');
				$method = new ast_function_declaration('__construct', $void, $field_start, $c->position(), false,
					$parser->source_namespace(), $parameters, private: $private, protected: $protected);
			} else {
				$js_method = $flavor === flavor::js && $c->is(token_kind::identifier) && $c->next_is(token_kind::lparen);
				$method = $python && $grammar->function_start($parser) ? $parser->named_function_header(python_receiver: true)
					: ($js_method ? $parser->named_function_header(false, $static, $private, $protected)
					: (($kind === record_kind::interface_type && $flavor === flavor::cpp || $grammar->function_start($parser)) ? $grammar->function_header($parser, $static, $private, $protected, method: true) : null));
				if ($method?->short_name === '__destruct') throw new diagnostic($c->tokens->source, $c->offset(), 'Expected a destructor declaration');
				if ($method?->short_name === '__construct' || ($flavor === flavor::js && $method?->short_name === 'constructor')) {
					throw new diagnostic($c->tokens->source, $c->offset(), 'Expected a constructor declaration');
				}
			}
			if ($method !== null) {
				if ($attributes) throw new diagnostic($c->tokens->source, $c->tokens->tokens[$field_start]->offset, 'Reflection attributes require a public instance property');
				if ($private_set) throw new diagnostic($c->tokens->source, $c->offset(), 'private(set) requires an instance field');
				if ($readonly) throw new diagnostic($c->tokens->source, $c->offset(), 'Readonly applies to instance fields');
				if ($flavor === flavor::cpp) self::modifiers($c, $modifiers, false);
				$method->is_abstract = isset($modifiers['abstract']);
				$method->is_virtual = isset($modifiers['virtual']);
				$method->is_override = isset($modifiers['override']);
				$method->is_final = isset($modifiers['final']);
				$method->modifier_start = $modifiers === [] ? null : min($modifiers);
				if ($flavor === flavor::cpp && $method->is_abstract) throw new diagnostic($c->tokens->source, $c->offset(), 'Use = 0 for C++ abstract methods');
				if ($flavor === flavor::cpp && $c->is(token_kind::assign)) {
					if (!$method->is_virtual && !$method->is_override) throw new diagnostic($c->tokens->source, $c->offset(), 'Pure virtual method requires virtual or override');
					$c->take(token_kind::assign, '=');
					if (!$c->is(token_kind::integer) || $c->tokens->text_at($c->position()) !== '0') throw new diagnostic($c->tokens->source, $c->offset(), 'Pure virtual declaration requires = 0');
					$c->take(token_kind::integer, '0');
					$method->is_abstract = true;
				}
				if ($trait) {
					$allowed = $method->is_abstract ? ($flavor === flavor::cpp ? 'virtual' : 'abstract') : null;
					if (($method->is_abstract && ($private || $static || $constructor))
						|| ($modifiers !== [] && array_keys($modifiers) !== [$allowed])) {
						throw new diagnostic($c->tokens->source, $c->offset(), 'Trait hooks require public or protected abstract instance methods');
					}
				}
				if ($kind === record_kind::interface_type) $method->is_abstract = true;
				if ($method->is_abstract) {
					$method->complete_abstract($c->take(token_kind::semicolon, '; after abstract method') + 1);
					$members[] = $method;
				} else $members[] = $parser->callable_body($grammar, $method, $name, $constructor && $derived);
				continue;
			}
			if ($kind === record_kind::interface_type) throw new diagnostic($c->tokens->source, $c->offset(), 'Interface fields are forbidden');
			if ($modifiers !== []) throw new diagnostic($c->tokens->source, $c->offset(), 'Method modifier requires a method');
			if ($static) {
				$members[] = Global_Syntax::read($parser, true, $visibility);
				continue;
			}
			if ($flavor === flavor::js || $python) {
				$field = $c->name(token_kind::identifier);
				$c->take(token_kind::colon, ':');
				$type = $parser->named_type(allow_union: $readonly);
			} elseif ($flavor === flavor::php && $c->is(token_kind::variable)) {
				$field = $c->name(token_kind::variable);
				$type = $parser->named_type(allow_union: $readonly);
			} else {
				$type = $parser->named_type(allow_union: $readonly);
				$field = $c->name($flavor === flavor::php ? token_kind::variable : token_kind::identifier);
			}
			$initializer = null;
			if ($c->is(token_kind::assign)) {
				$c->take(token_kind::assign, '=');
				$initializer = $parser->literal_initializer('Field initializer requires a literal or enum case', allow_case: true, allow_collection: true);
			}
			$end = $c->take($python ? token_kind::newline : token_kind::semicolon, $python ? 'NEWLINE' : ';') + 1;
			$node = new ast_instance_field($field, $type, $field_start, $end, $private, $initializer, $protected, $readonly || $readonly_class, $private_set);
			if ($attributes) $parser->attach_attributes($node, $attributes);
			if (isset($fields[$field])) {
				$tail = $fields[$field];
				while ($tail->duplicate_element() !== null) $tail = $tail->duplicate_element();
				$tail->link_duplicate($node);
			} else {
				$fields[$field] = $node;
			}
		}
		$c->take($close, $close->label());
		if ($flavor === flavor::cpp && $c->is(token_kind::semicolon)) $c->take(token_kind::semicolon, ';');
		return $fields;
	}

	/** Recognize only the bounded method markers; no general attribute interpretation. @param int[] $modifiers */
	private static function modifiers(Syntax_Cursor $c, array &$modifiers /** array<string,uint32> */, bool $attributes): void
	{
		$python = $c->tokens->source->flavor === flavor::python;
		while (true) {
			$at = $c->position();
			if ($python) {
				if (!$attributes || !$c->is(token_kind::at_sign)) return;
				$c->take(token_kind::at_sign, '@');
				$name = $c->name(token_kind::identifier);
				if (!in_array($name, ['virtual', 'override'], true)) throw new diagnostic($c->tokens->source, $c->tokens->tokens[$at]->offset, 'Unsupported method marker');
				$c->take(token_kind::newline, 'NEWLINE after method marker');
			} elseif ($attributes && $c->is(token_kind::attribute)) {
				$c->take(token_kind::attribute, '#[');
				if ($c->is(token_kind::backslash)) $c->take(token_kind::backslash, '\\');
				$name = $c->name(token_kind::identifier);
				if (!in_array($name, ['Virtual', 'Override'], true)) throw new diagnostic($c->tokens->source, $c->offset(), 'Unsupported method attribute');
				if ($c->is(token_kind::lparen)) throw new diagnostic($c->tokens->source, $c->offset(), 'Method attributes take no arguments');
				$c->take(token_kind::rbracket, ']');
				$name = strtolower($name);
			} else {
				$name = $c->tokens->text_at($at);
				if (!in_array($name, ['virtual', 'override', 'final', 'abstract'], true)) return;
				$c->take($c->is(token_kind::keyword) ? token_kind::keyword : token_kind::identifier, $name);
			}
			if (isset($modifiers[$name])) throw new diagnostic($c->tokens->source, $c->tokens->tokens[$at]->offset, 'Duplicate method modifier: ' . $name);
			$modifiers[$name] = $at;
		}
	}

}
