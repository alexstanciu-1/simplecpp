<?php

declare(strict_types=1);
namespace scpp\compiler;

/** An existing local and its token position in a chain or parallel assignment. */
final class assignment_target
{
	public private(set) int $token /** uint32 */;
	public private(set) string $name;

	public function __construct(int $token /** uint32 */, string $name)
	{
		$this->token = $token;
		$this->name = $name;
	}
}

/** One PHP destructuring destination with its written or positional key. */
final class destructure_binding
{
	public private(set) int $token /** uint32 */;
	public private(set) string $name;
	public private(set) ast_key_literal $key;

	public function __construct(int $token /** uint32 */, string $name, ast_key_literal $key)
	{
		$this->token = $token;
		$this->name = $name;
		$this->key = $key;
	}
}

/** Operands in written order, sparse labels by operand position, and the trailing unpack marker. */
final class parsed_arguments
{
	/** @var ast_expression[] */
	public private(set) array $operands /** list<ast_expression> */;
	/** @var string[] */
	public private(set) array $labels /** array<uint32,string> */;
	public private(set) bool $unpacked;

	/** @param ast_expression[] $operands @param string[] $labels */
	public function __construct(array $operands /** list<ast_expression> */, array $labels /** array<uint32,string> */, bool $unpacked)
	{
		$this->operands = $operands;
		$this->labels = $labels;
		$this->unpacked = $unpacked;
	}

	public function named_binding(): ?Named_Arguments
	{
		return $this->labels === [] ? null : new Named_Arguments($this->labels);
	}
}

/**
 * Parser extension point for flavor-specific statements and function headers; all flavors produce the same AST families.
 */
interface statement_grammar {
	public function statement(Parser $parser, Body_Collection $collector, ?token_kind $terminator = token_kind::semicolon): ast_statement;
	public function function_start(Parser $parser): bool;
	public function function_header(Parser $parser, bool $static = false, bool $private = false, bool $protected = false, ?string $alias = null, bool $method = false): ast_function_declaration;
}

/** Names recognized only in expression position immediately before an opening brace. */
enum keyword_block: string
{
	case parallel = 'parallel';
}

/** Shared syntax construction; flavor grammars select declaration and assignment intent. */
final class Parser
{
	/** PROPERTIES */
	/** Native owning; parser-local cursor. */
	public private(set) Syntax_Cursor $cursor;
	/** Native owning; flavor-specific syntax adapter shares the parser cursor. */
	private Namespace_Syntax $names;
	/** Retain the active lexical collector while parsing its scope. */
	/** @var array<string,int> Scoped cast names during body parsing. */
	private array $cast_parameters = [];
	private ?Body_Collection $lexical = null;
	/** Temporary parameter names for JS dotted expressions within a lambda. @var bool[]|null */
	private ?array $lambda_names /** array<string,bool>|null */ = null;
	/** Active only while parsing a PHP arrow expression. */
	private ?Arrow_Captures $arrow = null;
	/** Candidate introducer during an ambiguous provider-prefix parse. */
	private ?int $provider_probe /** ?uint32 */ = null;
	private bool $started = false;
	private bool $integer_initializer = false;
	/** @var array<string,array<string,ast_trait_declaration>> Consumer-specific binding plan supplied after the source join. */
	private array $trait_bindings /** array<string,array<string,ast_trait_declaration>> */ = [];
	private ?string $declaring_type = null;
	/** Owning. Absent until the namespace is parsed or a fragment installs its lexical root. */
	private ?ast_file_node $root = null;
	/** Retain the optional declaration sink for the parser lifetime. */
	private ?declaration_sink $sink;
	/** Native shared-owning context passed unchanged to the file root. */
	private type_availability $availability;

	/** CONSTRUCTOR */
	public function __construct(token_list $tokens, ?declaration_sink $sink = null, type_availability $availability = new type_availability(), int $start /** uint32 */ = 0)
	{
		$this->cursor = new Syntax_Cursor($tokens, $start);
		$this->names = new Namespace_Syntax($this->cursor);
		$this->sink = $sink;
		$this->availability = $availability;
	}

	/** METHODS */
	/** The file retains this parser's immutable module selection for later reparses. */
	private function create_root(?string $namespace = null): ast_file_node
	{
		return new ast_file_node($this->cursor->tokens, $namespace, $this->availability);
	}

	private function required_root(): ast_file_node
	{
		return $this->root ?? throw new \LogicException('Parser root is not installed');
	}

	/** Return the first modifier token. Reflection attributes have arguments or a dotted name. */
	public function specialization_marker(): ?int /** uint32|null */
	{
		$c = $this->cursor;
		$start = null;
		while ($c->is(token_kind::attribute) && $c->next_is(token_kind::identifier)) {
			$at = $c->position();
			if ($c->tokens->text_at($at + 1) !== 'Specialize'
				|| ($c->tokens->tokens[$at + 2]->kind ?? null) !== token_kind::rbracket) break;
			if ($start !== null) throw new diagnostic($c->tokens->source, $c->offset(), 'Duplicate #[Specialize]');
			$start = $c->take(token_kind::attribute, '#[');
			$c->take(token_kind::identifier, 'Specialize');
			$c->take(token_kind::rbracket, ']');
		}
		return $start;
	}

	/** Report a misplaced policy at the marker even after reading the declaration header. */
	public function invalid_specialization(int $start /** uint32 */): never
	{
		throw new diagnostic($this->cursor->tokens->source, $this->required_root()->byte_at($start),
			'#[Specialize] requires a generic function or a method of a generic data struct');
	}

	/** Read dotted attribute names and named literal arguments, preserving source anchors.
	 * @return array<string,reflection_attribute_use>
	 */
	public function reflection_attributes(): array /** array<string,reflection_attribute_use> */
	{
		$c = $this->cursor;
		$uses = [];
		$js = $c->tokens->source->flavor === flavor::js;
		$opening = $js ? token_kind::at_sign : token_kind::attribute;
		while ($c->is($opening)) {
			$offset = $c->offset();
			$c->take($opening, $opening->label());
			$name = $c->name(token_kind::identifier);
			while ($c->is(token_kind::dot)) {
				$c->take(token_kind::dot, '.');
				$name .= '.' . $c->name(token_kind::identifier);
			}
			if (isset($uses[$name])) throw new diagnostic($c->tokens->source, $offset, "Duplicate reflection attribute $name");
			$args = [];
			$c->take(token_kind::lparen, '(');
			$object = $js && !$c->is(token_kind::rparen);
			if ($object) $c->take(token_kind::lbrace, '{ before named reflection arguments');
			$end = $object ? token_kind::rbrace : token_kind::rparen;
			while (!$c->is($end)) {
				$key = $c->name(token_kind::identifier);
				$c->take(token_kind::colon, ':');
				if (isset($args[$key])) throw new diagnostic($c->tokens->source, $c->offset(), "Duplicate attribute argument $key");
				$args[$key] = $this->literal_initializer('Attribute argument requires a literal');
				if (!$c->is(token_kind::comma)) break;
				$c->take(token_kind::comma, ',');
			}
			if ($object) $c->take(token_kind::rbrace, '}');
			$c->take(token_kind::rparen, ')');
			if (!$js) $c->take(token_kind::rbracket, ']');
			$uses[$name] = new reflection_attribute_use($offset, $args);
		}
		return $uses;
	}

	/** @param array<string,reflection_attribute_use> $uses */
	public function attach_attributes(ast_node $node, array $uses /** array<string,reflection_attribute_use> */): void
	{
		foreach ($uses as $use) foreach ($use->arguments as $argument) $argument->attach($node);
		$this->required_root()->reflection_attributes[spl_object_id($node)] = new declaration_attribute_entry($node, $uses);
	}

	/** Own one source parse and its local collection; failure exposes neither partial result. */
	public function parse(bool $included = false): ast_file_node
	{
		if ($this->started) {
			throw new \LogicException('A parser instance processes one source once');
		}
		$this->started = true;
		$namespace = null;
		$braced = false;
		if ($this->cursor->keyword('namespace')) {
			$namespace = $this->names->declaration();
			$braced = $this->cursor->is(token_kind::lbrace);
			$delimiter = $braced ? token_kind::lbrace : token_kind::semicolon;
			if ((!$braced) && ($this->cursor->tokens->source->flavor !== flavor::php)) {
				throw new diagnostic($this->cursor->tokens->source, $this->cursor->offset(), 'Expected { after namespace');
			}
			$this->cursor->take($delimiter, $braced ? '{' : ';');
		}
		$root = $this->create_root($namespace);
		$this->root = $root;
		$body_start = $this->cursor->position();
		$file_body = null;
		$source = $this->cursor->tokens->source;
		$collector = new Body_Collection($root->scope);
		$this->lexical = $collector;
		$declarations = new Scope_Collection($root->scope);
		$grammar = $this->grammar();
		$statements = [];
		/** @var list<ast_file_declaration> $nodes */
		$nodes = [];
		$imports = [];
		while (!$this->cursor->at_end() && (!$braced || !$this->cursor->is(token_kind::rbrace)))
		{
			$specialize = $this->cursor->is(token_kind::attribute) ? $this->specialization_marker() : null;
			$attributes = [];
			if (($specialize === null && $this->cursor->is(token_kind::attribute)) || ($this->cursor->is(token_kind::at_sign) && $grammar instanceof Js_Grammar)) {
				$attributes = $this->reflection_attributes();
			}
			if ($attributes && ($this->cursor->at_end() || $this->cursor->tokens->text_at($this->cursor->position()) !== 'data')) {
				throw new diagnostic($this->cursor->tokens->source, $this->cursor->offset(), 'Reflection attributes require a data class or data struct');
			}
			$word = $this->cursor->at_end() ? '' : $this->cursor->tokens->text_at($this->cursor->position());
			if ($specialize !== null) {
				if ($word === 'export')
					throw new diagnostic($source, $root->byte_at($specialize), '#[Specialize] is incompatible with a shared export');
				if (!$this->cursor->keyword('async') && !$grammar->function_start($this))
					$this->invalid_specialization($specialize);
			}
			if ($grammar instanceof Php_Grammar && $word === 'include' && $this->cursor->next_is(token_kind::keyword)
				&& $this->cursor->tokens->text_at($this->cursor->position() + 1) === 'as') {
				if ($statements !== []) throw new diagnostic($source, $this->cursor->offset(), 'include as must precede the first executable statement');
				if ($file_body !== null) throw new diagnostic($source, $this->cursor->offset(), 'Duplicate include as signature');
				$signature_start = $this->cursor->take(token_kind::identifier, 'include');
				$this->cursor->take_keyword('as');
				$parameters = $this->parameters();
				$this->cursor->take(token_kind::colon, ': before file result');
				$type = $this->return_type(allow_union: true);
				$this->cursor->take(token_kind::semicolon, '; after file signature');
				$file_body = new ast_file_body($source, $type, $signature_start, $this->cursor->position(), $namespace, $parameters);
				$body_start = $this->cursor->position();
				$this->lexical = $collector = new Body_Collection($root->scope, $parameters);
				continue;
			}
			$export_record = $word === 'export' && isset($this->cursor->tokens->tokens[$this->cursor->position() + 1])
				&& $this->cursor->tokens->text_at($this->cursor->position() + 1) === 'data';
			if ($export_record) {
				if ($root->type_availability->library === null) throw new diagnostic($source, $this->cursor->offset(), 'Expected a library module for export');
				$this->cursor->take(token_kind::identifier, 'export');
				$word = 'data';
			}
			$record_modifier = ($word === 'data' || ($word === 'readonly' && $this->cursor->tokens->source->flavor === flavor::php))
				&& isset($this->cursor->tokens->tokens[$this->cursor->position() + 1])
				&& in_array($this->cursor->tokens->text_at($this->cursor->position() + 1), ['class', 'struct', 'abstract', 'final', 'readonly', 'data', 'interface', 'trait'], true);
			if ($record_modifier || $this->cursor->keyword('trait') || $this->cursor->keyword('interface') || (!($grammar instanceof Python_Grammar) && $this->cursor->tokens->text_at($this->cursor->position()) === 'final') || $this->cursor->keyword('abstract') || $this->cursor->keyword('global') || $this->cursor->keyword('const') || $this->cursor->keyword('struct') || $this->cursor->keyword('union') || $this->cursor->keyword('class') || $this->cursor->keyword('enum')) {
				$members = [];
				$node = match ($this->cursor->tokens->text_at($this->cursor->position())) {
					'readonly', 'data', 'trait', 'abstract', 'final', 'struct', 'union', 'class', 'interface' => Record_Syntax::read($this, $grammar, $members),
					'enum' => Enum_Syntax::read($this, $grammar, $members),
					'const' => Constant_Syntax::read($this, namespace_constant: true),
					'global' => Global_Syntax::read($this),
				};
				$node->attach($root);
				if ($export_record) {
					if (!$node instanceof ast_generic_record_declaration
						&& (!$node instanceof ast_record_declaration || !$node->is_data || $node->kind !== record_kind::structure)) {
						throw new diagnostic($source, $node->byte_start(), 'Expected data struct export');
					}
					$node->mark_exported();
				}
				if ($attributes) $this->attach_attributes($node, $attributes);
				if ($node instanceof ast_trait_declaration) {
					$context = $root->trait_context ??= new trait_file_context();
					$key = 'class:' . $node->name();
					if (isset($context->origins[$key])) throw new diagnostic($node->source(), $node->byte_start(), 'Duplicate trait: ' . $node->name());
					$context->origins[$key] = $node;
					continue;
				}
				$this->sink?->discovered($node);
				$declarations->import($node);
				$nodes[] = $node;
				foreach ($members as $member) {
					$this->sink?->discovered($member);
					$declarations->import($member);
					$nodes[] = $member;
				}
				continue;
			}
			if ($this->cursor->keyword('use')) {
				foreach (Import_Syntax::read($this->cursor, $this->names) as $import) {
					$import->attach($root);
					$imports[] = $import;
				}
				continue;
			}
			$export = $word === 'export' && !$this->cursor->next_is(token_kind::lparen);
			if ($export) {
				if ($root->type_availability->library === null) throw new diagnostic($source, $this->cursor->offset(), 'Expected a library module for export');
				$this->cursor->take($this->cursor->tokens->tokens[$this->cursor->position()]->kind, 'export');
				if (!$grammar->function_start($this)) throw new diagnostic($source, $this->cursor->offset(), 'Expected individual function export');
			}
			if ($this->cursor->keyword('async') || $grammar->function_start($this)) {
				$function = $this->function_declaration($grammar, $specialize);
				if ($export) $function->mark_exported();
				$declarations->import($function);
				$nodes[] = $function;
				continue;
			}
			$this->collect_statement($grammar, $collector, $statements);
		}
		$body_end = $this->cursor->position();
		if ($braced) {
			$this->cursor->take(token_kind::rbrace, '}');
			if (!$this->cursor->at_end()) {
				throw new diagnostic($this->cursor->tokens->source, $this->cursor->offset(),
					'Only one namespace body per file is supported');
			}
		}
		if ($included && $file_body === null) {
			$file_body = new ast_file_body($source, new ast_type_reference($body_start, $body_start, 'void'), $body_start, $body_start, $namespace, []);
		}
		if ($file_body !== null) {
			$file_body->attach($root);
			$file_body->complete_body($collector->body($body_start, $body_end, $statements));
			$this->sink?->discovered($file_body);
			$declarations->import($file_body);
			$nodes[] = $file_body;
		} elseif ($statements !== []) {
			$main = new ast_function_declaration('main',
				new ast_type_reference($body_start, $body_start, 'int'), $body_start, $body_start, true, $namespace);
			$main->attach($root);
			$main->complete_body($collector->body($body_start, $body_end, $statements));
			$declarations->import($main);
			array_unshift($nodes, $main);
		}
		/** @var array<string,ast_file_declaration> $heads */
		$heads = $declarations->publish_references()->heads();
		if (isset($heads['func:main'])) {
			$heads = ['func:main' => $heads['func:main']] + $heads;
		}
		$root->complete($heads, $nodes, Declaration_Diagnostics::file($nodes), $imports);
		return $root;
	}

	/**
	 * Materialize into the consumer's pending inventories before record construction.
	 * @param array<string,list<ast_function_declaration>> $hooks
	 * @param array<string,list<trait_method_adaptation>> $adaptations_by_trait Trait method adaptations in source order.
	 * @param ast_type_reference[] $uses
	 * @param ast_instance_field[] $fields
	 * @param ast_record_member[] $members
	 */
	public function contribute(string $consumer, array $uses /** array<string,ast_type_reference> */,
		array $adaptations_by_trait /** array<string,list<trait_method_adaptation>> */, array &$fields /** array<string,ast_instance_field> */, array &$members /** list<ast_record_member> */, array &$hooks /** array<string,list<ast_function_declaration>> */): void
	{
		if ($uses === []) return;
		$root = $this->required_root();
		$context = $root->trait_context ??= new trait_file_context();
		$direct = [];
		$order = [];
		$local = [];
		$qualified_consumer = '\\' . Source_Names::resolve($consumer, $this->source_namespace());
		$offered = [];
		$data = [];
		foreach ($members as $member) {
			if ($member instanceof ast_function_declaration) $local[$member->short_name] = $member;
			if ($member instanceof ast_literal_declaration) $data[$member::class][$member->short_name] = $member;
		}
		foreach ($uses as $name => $use) {
			$context->uses[] = $use;
			$expansion = $this->trait_bindings[$name] ?? null;
			if ($expansion === null) continue;
			$key = array_key_first($expansion);
			if (isset($direct[$key])) throw new diagnostic($root->tokens->source, $root->byte_at($use->start), 'Duplicate trait use: ' . $name);
			$direct[$key] = $name;
			$order += $expansion;
		}
		foreach ($order as $symbol => $origin) {
			$adaptations = isset($direct[$symbol]) ? ($adaptations_by_trait[$direct[$symbol]] ?? []) : [];
			if ($origin->fields === [] && $origin->members === [] && $adaptations === []) continue;
			$file = $origin->root();
			$fragment = self::for_file($file, $origin->body_start);
			$fragment->root = $file;
			$contributions = [];
			$nested = [];
			$fragment_adaptations = [];
			$fragment->enter_declaring_type($qualified_consumer);
			$contributed = Record_Syntax::members($fragment, $fragment->grammar(), $qualified_consumer, record_kind::structure, true, true, $contributions, $nested, $fragment_adaptations, origin_name: $origin->short_name);
			foreach ($contributed as $key => $field) {
				if (isset($data[ast_global_declaration::class][$key])) $this->trait_conflict('property', $consumer, $key, $data[ast_global_declaration::class][$key]->member_origin(), $data[ast_global_declaration::class][$key]->start, $field->start, $origin);
				if (isset($fields[$key])) $this->trait_conflict('field', $consumer, $key, $fields[$key]->member_origin(), $fields[$key]->start, $field->start, $origin);
				if ($field->duplicate_element() !== null) {
					$field->bind_trait_origin($origin);
					$this->trait_conflict('field', $consumer, $key, $field->member_origin(), $field->start, $field->duplicate_element()->start, $origin);
				}
				$field->bind_trait_origin($origin);
				$fields[$key] = $field;
			}
			$originals = [];
			foreach ($contributions as $member) {
				$key = $member->short_name;
				if ($member instanceof ast_literal_declaration) {
					if ($member instanceof ast_global_declaration && isset($fields[$key])) $this->trait_conflict('property', $consumer, $key, $fields[$key]->member_origin(), $fields[$key]->start, $member->start, $origin);
					$first = $data[$member::class][$key] ?? null;
					if ($first !== null) $this->trait_conflict($member instanceof ast_constant_declaration ? 'constant' : 'static property', $consumer, $key, $first->member_origin(), $first->start, $member->start, $origin);
					$member->bind_trait_origin($origin);
					$data[$member::class][$key] = $member;
					$members[] = $member;
					continue;
				}
				if ($member->is_abstract) {
					$member->bind_trait_origin($origin);
					$hooks[$key][] = $member;
					continue;
				}
				if (isset($offered[$key])) $this->trait_conflict('method', $consumer, $key, $offered[$key]->member_origin(), $offered[$key]->start, $member->start, $origin);
				$member->bind_trait_origin($origin);
				$offered[$key] = $member;
				if (!$member->is_static && $key !== '__construct' && $key !== '__destruct') $originals[$key] = $member;
				if (isset($local[$key])) {
					if ($member->is_static || $local[$key]->is_static) $this->trait_conflict('method', $consumer, $key, $local[$key]->member_origin(), $local[$key]->start, $member->start, $origin);
					continue;
				}
				$members[] = $member;
			}
			foreach ($adaptations as $adaptation) {
				$original = $adaptation->original_name;
				$alias = $adaptation->alias_name;
				if ($alias === null) continue;
				$at = $adaptation->adaptation_token;
				$method = $originals[$original] ?? throw new diagnostic($root->source(), $root->byte_at($at), 'Unknown trait method for alias: ' . $original);
				if (isset($offered[$alias]) || isset($local[$alias])) throw new diagnostic($root->source(), $root->byte_at($at), 'Trait alias conflicts with method: ' . $alias);

				// Each effective name owns its signature, body and preparation facts.
				$copy = self::for_file($file, $method->start);
				$copy->root = $file;
				$grammar = $copy->grammar();
				$header = $file->tokens->source->flavor === flavor::js
					? $copy->named_function_header(false, private: true, alias: $alias)
					: $grammar->function_header($copy, private: true, alias: $alias, method: true);
				$header->bind_trait_origin($origin);
				$offered[$alias] = $header;
				$members[] = $copy->callable_body($grammar, $header, $qualified_consumer);
			}
		}
		// Nested uses may contribute the selected body after the direct origin is visited.
		foreach ($adaptations_by_trait as $name => $adaptations) {
			$expansion = $this->trait_bindings[$name] ?? null;
			if ($expansion === null) continue;
			foreach ($adaptations as $adaptation) {
				if ($adaptation->alias_name !== null) continue;
				$key = $adaptation->original_name;
				$method = $offered[$key] ?? null;
				$message = null;
				if ($method === null || $method->is_private || $method->is_static || in_array($key, ['__construct', '__destruct'], true)
					|| !isset($expansion['class:' . $method->member_origin()->name()])) $message = 'No eligible trait method for override: ';
				elseif (isset($local[$key])) $message = 'Trait override conflicts with local method: ';
				elseif ($method->is_override) $message = 'Duplicate trait override: ';
				if ($message !== null) throw new diagnostic($root->source(), $root->byte_at($adaptation->adaptation_token), $message . $key);
				$method->is_override = true;
			}
		}
	}

	/** Identify both declarations while their nodes are still pending attachment to the consumer. */
	private function trait_conflict(string $kind, string $consumer, string $name, ?ast_trait_declaration $first_origin,
		int $first_start /** uint32 */, int $next_start /** uint32 */, ast_trait_declaration $origin): never
	{
		$file = $first_origin?->root() ?? $this->required_root();
		$source = $file->source();
		$at = $source->location($file->byte_at($first_start));
		$owners = ($first_origin?->name() ?? $consumer) . ' and ' . $origin->name();
		throw new diagnostic($origin->source(), $origin->root()->byte_at($next_start), 'Conflicting trait ' . $kind . ' '
			. $name . ': ' . $owners . ' (first at ' . $source->path . ':' . $at->line . ':' . $at->column . ')');
	}

	/** Decode a numbered exit once. Depths larger than int64 still exceed every possible source nesting. */
	private function exit_depth(): int /** int64 */
	{
		$at = $this->cursor->take(token_kind::integer, 'exit depth');
		$text = $this->cursor->tokens->text_at($at);
		$length = strlen($text);
		$depth = 0;
		for ($i = 0; $i < $length; ++$i) {
			$digit = ord($text[$i]) - 48;
			if ($digit < 0 || $digit > 9) break;
			$depth = $depth > intdiv(PHP_INT_MAX - $digit, 10) ? PHP_INT_MAX : $depth * 10 + $digit;
		}
		if ($i < $length || $depth === 0) {
			throw new diagnostic($this->cursor->tokens->source, $this->cursor->tokens->tokens[$at]->offset,
				'Exit depth requires a positive decimal integer');
		}
		return $depth;
	}

	/** Collect a source statement, expanding flat PHP bindings in their enclosing lexical scope. @param ast_statement[] $statements */
	private function collect_statement(statement_grammar $grammar, Body_Collection $collector, array &$statements /** list<ast_statement> */): void
	{
		if ($this->cursor->tokens->source->flavor === flavor::php && $this->cursor->is(token_kind::lbracket) && $this->destructure_start()) {
			$this->destructure($collector, $statements);
			return;
		}
		$statement = $this->statement($grammar, $collector);
		$collector->statement($statement, count($statements));
		$statements[] = $statement;
	}

	/** A leading bracket denotes a binding list only when the matching bracket precedes an assignment. */
	private function destructure_start(): bool
	{
		$tokens = $this->cursor->tokens->tokens;
		$depth = 1;
		for ($i = $this->cursor->position() + 1; isset($tokens[$i]); ++$i) {
			if ($tokens[$i]->kind === token_kind::lbracket) ++$depth;
			elseif ($tokens[$i]->kind === token_kind::rbracket && --$depth === 0) return ($tokens[$i + 1]->kind ?? null) === token_kind::assign;
		}
		return false;
	}

	/** Publish the receiver once, then ordinary indexed assignments in written order. @param ast_statement[] $statements */
	private function destructure(Body_Collection $collector, array &$statements /** list<ast_statement> */): void
	{
		$c = $this->cursor;
		$start = $c->take(token_kind::lbracket, '[');
		$bindings = [];
		$keyed = !$c->is(token_kind::variable);
		do {
			$key = null;
			if (!$c->is(token_kind::variable)) {
				$key = $this->literal_initializer('Destructuring keys must be integer or string literals');
				if (!($key instanceof ast_integer_expression || $key instanceof ast_string_expression)) {
					throw new diagnostic($c->tokens->source, $c->offset(), 'Destructuring keys must be integer or string literals');
				}
				$c->take(token_kind::arrow, '=> after a destructuring key');
			}
			if ($keyed !== ($key !== null)) throw new diagnostic($c->tokens->source, $c->offset(), 'Cannot mix keyed and positional destructuring');
			$at = $c->position();
			$name = $c->binding_name(token_kind::variable);
			$bindings[] = new destructure_binding($at, $name, $key ?? new ast_destructure_position($at, count($bindings)));
			if (!$c->is(token_kind::comma)) break;
			$c->take(token_kind::comma, ',');
		} while (!$c->is(token_kind::rbracket));
		$c->take(token_kind::rbracket, '] after destructuring locals');
		$c->take(token_kind::assign, '= after destructuring locals');
		$value = $this->assignment_value();
		$end = $this->statement_end(token_kind::semicolon);
		$source = new ast_destructure_source($start, $end, ':destructure_' . $start, null, $value);
		$collector->statement($source, count($statements));
		$statements[] = $source;
		$last = count($bindings) - 1;
		foreach ($bindings as $i => $binding) {
			$at = $binding->token;
			$name = $binding->name;
			$receiver = new ast_name_expression($source->short_name, $at, $at + 1);
			$read = new ast_destructure_read($receiver, $binding->key, $at + 1, $i === $last);
			$statement = $collector->has_local($name)
				? new ast_assignment_statement($at, $end, $name, $read, assignment_intent::existing_binding)
				: new ast_local_declaration($at, $end, $name, null, $read);
			$collector->statement($statement, count($statements));
			$statements[] = $statement;
		}
	}

	/** Share body grammar while keeping function definitions out of executable statement inventories. */
	private function statement(statement_grammar $grammar, Body_Collection $collector): ast_statement
	{
		if ($this->file_call_start()) return $this->call_statement($this->file_call());
		if ($this->take_start()) {
			$value = $this->take_expression();
			return new ast_take_statement($value, $this->statement_end(token_kind::semicolon));
		}
		$name_kind = $this->cursor->tokens->source->flavor === flavor::php ? token_kind::variable : token_kind::identifier;
		if ($this->cursor->is($name_kind) && $this->cursor->next_is(token_kind::assign)) {
			$start = $this->cursor->position();
			$tokens = $this->cursor->tokens->tokens;
			if (($tokens[$start + 2]->kind ?? null) === $name_kind && ($tokens[$start + 3]->kind ?? null) === token_kind::assign) {
				return $this->assignment_chain($collector, $name_kind);
			}
		}
		if ($grammar instanceof Python_Grammar) return $this->python_statement($grammar, $collector);
		if ($this->cursor->keyword('unset') || $this->cursor->keyword('clean')) {
			$start = $this->cursor->position();
			$operation = $this->cursor->tokens->text_at($start);
			$this->cursor->take_keyword($operation);
			$this->cursor->take(token_kind::lparen, '(');
			if ($operation === 'unset' && $this->cursor->is(token_kind::variable) && $this->cursor->next_is(token_kind::member)) {
				$receiver = $this->atom();
				$this->cursor->take(token_kind::member, '->');
				$field = $this->instance_member($receiver);
				if (!($field instanceof ast_field_expression)) throw new diagnostic($this->cursor->tokens->source, $this->cursor->offset(), 'Expected a declared instance field for unset');
				$this->cursor->take(token_kind::rparen, ') after unset field');
				return new ast_field_unset($start, $this->statement_end(token_kind::semicolon), $field);
			}
			$name = $this->cursor->name(token_kind::variable);
			$this->cursor->take(token_kind::rparen, ') after a single whole-variable ' . $operation . ' operand');
			$end = $this->statement_end(token_kind::semicolon);
			return $operation === 'clean' ? new ast_clean_statement($start, $end, $name) : new ast_unset_statement($start, $end, $name);
		}
		if ($this->cursor->keyword('global') || $this->cursor->keyword('const')) {
			throw new diagnostic($this->cursor->tokens->source, $this->cursor->offset(),
				($this->cursor->keyword('const') ? 'Constant' : 'Global') . ' declarations are only allowed at file/namespace level');
		}
		if ($this->cursor->keyword('namespace') || $this->cursor->keyword('export') || $this->cursor->keyword('use')) {
			throw new diagnostic($this->cursor->tokens->source, $this->cursor->offset(),
				'Nested/additional namespaces, body-local use and export are not supported in this slice');
		}
		if ($this->cursor->is(token_kind::lbrace)) return new ast_block_statement($this->lexical_block($grammar, $collector, '{'));
		if ($this->cursor->keyword('foreach')) return $this->foreach_loop($grammar, $collector);
		if ($this->cursor->keyword('for')) {
			if ($this->js_key_loop_ahead()) return $this->foreach_loop($grammar, $collector);
			return $this->for_loop($grammar, $collector);
		}
		if ($this->cursor->keyword('while') || $this->cursor->keyword('do')) {
			return $this->loop($grammar, $collector);
		}
		if ($this->cursor->keyword('break') || $this->cursor->keyword('continue')) {
			return $this->loop_transfer(token_kind::semicolon);
		}
		if ($this->cursor->keyword('switch')) return $this->switch_statement($grammar, $collector);
		if ($this->cursor->keyword('if')) {
			return $this->conditional($grammar, $collector);
		}
		if ($this->cursor->keyword('try')) return $this->try_statement($grammar, $collector);
		if ($this->cursor->keyword('throw')) return $this->throw_statement('throw', token_kind::semicolon);
		if ($this->cursor->keyword('await')) return $this->await_statement(token_kind::semicolon);
		if ($this->cursor->keyword('yield')) return $this->yield_statement();
		if ($this->cursor->keyword('echo')) {
			return $this->echo_statement();
		}
		if ($grammar->function_start($this)) {
			throw new diagnostic($this->cursor->tokens->source, $this->cursor->offset(),
				'Nested functions are not supported');
		}
		if ($this->cursor->keyword('return')) {
			return $this->return_statement();
		}
		$action = $this->expression_action(token_kind::semicolon);
		if ($action !== null) return $action;
		if ($this->expression_statement_start()) {
			$value = $this->primary(field_target: true);
			if ($value instanceof ast_update_expression && $value->update instanceof ast_index_update) {
				return new ast_discard_statement($value, $this->statement_end(token_kind::semicolon));
			}
			if ($this->cursor->is(token_kind::lbracket) || $this->computed_member_start()) return $this->indexed_write($value);
			if ($value instanceof ast_called_type_name || $value instanceof ast_qualified_data
				|| ($value instanceof ast_field_expression && $this->cursor->tokens->source->flavor !== flavor::python)) return $this->property_write($value);
			return $this->call_statement($value);
		}
		if ($this->property_statement_start()) {
			$target = $this->primary(field_target: true);
			if ($target instanceof ast_nullsafe_member && ($this->cursor->is(token_kind::lbracket) || $this->computed_member_start())) {
				return $this->indexed_write($target);
			}
			if ($target instanceof ast_call_expression || $target instanceof ast_nullsafe_member) {
				return $this->call_statement($target);
			}
			if (!($target instanceof ast_field_expression) && !($target instanceof ast_name_expression)) {
				throw new diagnostic($this->cursor->tokens->source, $this->cursor->offset(), 'Expected writable struct field');
			}
			if ($this->cursor->is(token_kind::lbracket) || $this->computed_member_start()) {
				return $this->indexed_write($target);
			}
			return $this->property_write($target);
		}
		if ($this->cursor->is($name_kind) && $this->cursor->next_is(token_kind::lbracket)) {
			$start = $this->cursor->position();
			$name = $this->cursor->name($name_kind);
			$receiver = new ast_name_expression($name, $start, $start + 1);
			return $this->indexed_write($receiver);
		}
		return $this->update_start() ? $this->update_statement(token_kind::semicolon) : $grammar->statement($this, $collector);
	}

	/** Dispatch only the statements admitted by the initial Python surface. */
	private function python_statement(Python_Grammar $grammar, Body_Collection $collector): ast_statement
	{
		$c = $this->cursor;
		if ($c->is(token_kind::identifier) && $c->next_is(token_kind::comma)) return $this->python_parallel_assignment($collector);
		if ($c->is(token_kind::indent)) {
			throw new diagnostic($c->tokens->source, $c->offset(), 'Unexpected Python indentation');
		}
		if ($c->keyword('if')) return $this->conditional($grammar, $collector);
		if ($c->keyword('while')) return $this->loop($grammar, $collector);
		if ($c->keyword('for')) return $this->foreach_loop($grammar, $collector);
		if ($c->keyword('return')) return $this->return_statement(token_kind::newline);
		if ($c->keyword('break') || $c->keyword('continue')) return $this->loop_transfer(token_kind::newline);
		if ($c->keyword('pass')) {
			$start = $c->position();
			$c->take_keyword('pass');
			$end = $this->statement_end(token_kind::newline);
			return new ast_block_statement($collector->child()->block($start, $end, []));
		}
		if ($c->keyword('try')) return $this->try_statement($grammar, $collector);
		if ($c->keyword('await')) return $this->await_statement(token_kind::newline);
		if ($c->keyword('raise')) return $this->throw_statement('raise', token_kind::newline);
		$action = $this->expression_action(token_kind::newline);
		if ($action !== null) return $action;
		if ($c->keyword('super') || $c->keyword('self') || ($c->is(token_kind::identifier)
			&& ($c->next_is(token_kind::lparen) || $c->next_is(token_kind::dot) || $c->next_is(token_kind::lbracket)))) {
			$value = $this->primary(field_target: true);
			if ($c->is(token_kind::lbracket)) return $this->indexed_write($value, token_kind::newline);
			if ($value instanceof ast_call_expression) return $this->call_statement($value, token_kind::newline);
			if ($value instanceof ast_field_expression) {
				$c->take(token_kind::assign, '= after Python field');
				$right = $this->assignment_value();
				return new ast_field_assignment($value, $right, $this->statement_end(token_kind::newline));
			}
			throw new diagnostic($c->tokens->source, $c->offset(), 'Expected Python member assignment or call');
		}
		return $grammar->statement($this, $collector, token_kind::newline);
	}

	/** Other flavors accept an exit depth; Python only accepts an unlabelled transfer. */
	private function loop_transfer(token_kind $terminator): ast_loop_transfer
	{
		$is_break = $this->cursor->keyword('break');
		$start = $this->cursor->position();
		$this->cursor->take_keyword($is_break ? 'break' : 'continue');
		$depth = $terminator === token_kind::semicolon && $this->cursor->is(token_kind::integer) ? $this->exit_depth() : 1;
		$expected = $terminator === token_kind::semicolon ? '; after optional positive decimal exit depth' : $terminator->label();
		$end = $this->cursor->take($terminator, $expected) + 1;
		return $is_break ? new ast_break_statement($start, $end, $depth) : new ast_continue_statement($start, $end, $depth);
	}

	/** Parse alternatives in source order. Recursion binds each else to the nearest unmatched if. */
	private function conditional(statement_grammar $grammar, Body_Collection $collector): ast_if_statement
	{
		$start = $this->cursor->position();
		$this->cursor->take_keyword('if');
		$arms = [];
		$conditional = true;
		$python = $grammar instanceof Python_Grammar;
		$else_if = $python ? 'elif' : 'elseif';
		do {
			$arm_start = $this->cursor->position();
			$condition = null;
			if ($conditional) {
				if (!$python) $this->cursor->take(token_kind::lparen, '(');
				$condition = $this->value();
				if (!$python) $this->cursor->take(token_kind::rparen, ')');
			}
			$body = $this->arm_body($grammar, $collector);
			$arms[] = new ast_if_arm($arm_start, $body->end, $condition, $body);
			if (!$conditional) {
				break;
			}
			if ($this->cursor->keyword($else_if)) {
				$this->cursor->take_keyword($else_if);
			}
			elseif ($this->cursor->keyword('else')) {
				$this->cursor->take_keyword('else');
				$conditional = !$python && $this->cursor->keyword('if');
				if ($conditional) {
					$this->cursor->take_keyword('if');
				}
			}
			else {
				break;
			}
		} while (true);
		return new ast_if_statement($start, $this->cursor->position(), $arms);
	}

	/** Collect case bodies and their labels in source order. */
	private function switch_statement(statement_grammar $grammar, Body_Collection $collector): ast_switch_statement
	{
		$c = $this->cursor;
		$start = $c->position();
		$c->take_keyword('switch');
		$c->take(token_kind::lparen, '(');
		$subject = $this->value();
		$c->take(token_kind::rparen, ')');
		$c->take(token_kind::lbrace, '{');
		$arms = [];
		while (!$c->is(token_kind::rbrace)) {
			$arm_start = $c->position();
			$label = null;
			if ($c->keyword('default')) $c->take_keyword('default');
			else {
				$c->take_keyword('case');
				$label = $this->constant_label();
			}
			$c->take(token_kind::colon, ':');
			$child = $collector->child();
			$this->lexical = $child;
			$body_start = $c->position();
			$statements = [];
			while (!$c->keyword('case') && !$c->keyword('default') && !$c->is(token_kind::rbrace)) {
				$this->collect_statement($grammar, $child, $statements);
			}
			$this->lexical = $collector;
			$body = $child->block($body_start, $c->position(), $statements);
			$arms[] = new ast_switch_arm($arm_start, $body->end, $label, $body);
		}
		return new ast_switch_statement($start, $c->take(token_kind::rbrace, '}') + 1, $subject, $arms);
	}

	private function constant_label(): ast_expression
	{
		$c = $this->cursor;
		return ($c->is(token_kind::minus) || $c->is(token_kind::plus)) && $c->next_is(token_kind::integer)
			? $this->literal_initializer('Expected integer label', true) : $this->value();
	}

	/** Calls are not constant labels; recognize the PHS payload binding in that position. */
	private function match_label(): ast_expression
	{
		$label = $this->constant_label();
		if ($label::class !== ast_call_expression::class || $this->cursor->tokens->source->flavor !== flavor::php
			|| $label->member_separator !== token_kind::scope || !$label->arguments) return $label;
		foreach ($label->arguments as $argument) {
			if (!$argument instanceof ast_name_expression || $argument->constant_only) return $label;
		}
		$bindings = [];
		foreach ($label->arguments as $argument) {
			$bindings[] = $this->lexical->produced_binding($argument->name, $argument->start, false);
		}
		return new ast_payload_pattern($label->name, $bindings, $label->start, $label->end);
	}

	/** Parse the protected region and the optional clauses in source order. */
	private function try_statement(statement_grammar $grammar, Body_Collection $collector): ast_try_statement
	{
		$start = $this->cursor->position();
		$this->cursor->take_keyword('try');
		$body = $this->lexical_block($grammar, $collector, '{ after try');
		$handlers = [];
		$catch_keyword = $grammar instanceof Python_Grammar ? 'except' : 'catch';
		while ($this->cursor->keyword($catch_keyword)) $handlers[] = $this->catch_clause($grammar, $collector);
		$finalizer = null;
		if ($this->cursor->keyword('finally')) {
			$this->cursor->take_keyword('finally');
			$finalizer = $this->lexical_block($grammar, $collector, '{ after finally');
		}
		if ($handlers === [] && $finalizer === null) {
			throw new diagnostic($this->cursor->tokens->source, $this->cursor->offset(), 'Try requires catch or finally');
		}
		return new ast_try_statement($start, $body, $handlers, $finalizer);
	}

	/** Seed the handler's lexical collector with its one typed binding. */
	private function catch_clause(statement_grammar $grammar, Body_Collection $collector): ast_catch_clause
	{
		$start = $this->cursor->position();
		$flavor = $this->cursor->tokens->source->flavor;
		$python = $flavor === flavor::python;
		$this->cursor->take_keyword($python ? 'except' : 'catch');
		if ($python && !$this->cursor->is(token_kind::identifier)) {
			throw new diagnostic($this->cursor->tokens->source, $this->cursor->offset(), 'Expected exception type after except');
		}
		if (!$python) $this->cursor->take(token_kind::lparen, '(');
		if ($flavor === flavor::js) {
			$position = $this->cursor->position();
			$name = $this->cursor->name(token_kind::identifier);
			$this->cursor->take(token_kind::colon, ': before catch type');
			$type = $this->type_reference();
		} else {
			$type = $this->type_reference();
			if ($python) $this->cursor->take_keyword('as');
			$position = $this->cursor->position();
			$name = $this->cursor->binding_name($flavor === flavor::php ? token_kind::variable : token_kind::identifier);
		}
		if (!$python) $this->cursor->take(token_kind::rparen, ')');
		$child = $collector->child();
		$binding = $child->produced_binding($name, $position, true);
		$handler = $this->lexical_block($grammar, $collector, '{ after catch', $child);
		return new ast_catch_clause($start, $type, $binding, $handler);
	}

	/** A single-statement arm uses the same lexical scope and block representation as a braced arm. */
	private function arm_body(statement_grammar $grammar, Body_Collection $collector): ast_block
	{
		if ($grammar instanceof Python_Grammar || $this->cursor->is(token_kind::lbrace)) return $this->lexical_block($grammar, $collector, '{');
		$start = $this->cursor->position();
		$child = $collector->child();
		$this->lexical = $child;
		$statements = [];
		$this->collect_statement($grammar, $child, $statements);
		$this->lexical = $collector;
		return $child->block($start, $this->cursor->position(), $statements);
	}

	/** Parse a lexical block once, optionally with an existing header binding. */
	private function lexical_block(statement_grammar $grammar, Body_Collection $collector, string $expected, ?Body_Collection $child = null): ast_block
	{
		$start = $this->open_suite($grammar, $expected);
		$close = $grammar instanceof Python_Grammar ? token_kind::dedent : token_kind::rbrace;
		$child ??= $collector->child();
		$this->lexical = $child;
		$statements = [];
		while (!$this->cursor->is($close)) {
			if ($this->cursor->at_end()) {
				throw new diagnostic($this->cursor->tokens->source, $this->cursor->offset(), 'Expected }');
			}
			$this->collect_statement($grammar, $child, $statements);
		}
		$end = $this->close_suite($close, $statements);
		$this->lexical = $collector;
		return $child->block($start, $end, $statements);
	}

	/** Consume the opening layout of a callable body or nested suite. */
	public function open_suite(statement_grammar $grammar, string $expected): int /** uint32 */
	{
		if (!($grammar instanceof Python_Grammar)) return $this->cursor->take(token_kind::lbrace, $expected);
		$start = $this->cursor->take(token_kind::colon, ': before Python suite');
		$this->cursor->take(token_kind::newline, 'NEWLINE before Python suite');
		$this->cursor->take(token_kind::indent, 'INDENT for Python suite');
		return $start;
	}

	/** Consume the terminator and exclude Python dedent lookahead from the source span.
	 * @param ast_statement[] $statements
	 */
	private function close_suite(token_kind $close, array $statements /** list<ast_statement> */): int /** uint32 */
	{
		$position = $this->cursor->take($close, $close->label());
		return $close === token_kind::dedent ? $statements[array_key_last($statements)]->end : $position + 1;
	}

	/** Distinguish JS for (name in source) from the three-clause for header. */
	private function js_key_loop_ahead(): bool
	{
		$c = $this->cursor;
		$start = $c->position();
		return $c->tokens->source->flavor === flavor::js && $c->next_is(token_kind::lparen)
			&& ($c->tokens->tokens[$start + 2]->kind ?? null) === token_kind::identifier
			&& ($c->tokens->tokens[$start + 3]->kind ?? null) === token_kind::identifier
			&& $c->tokens->text_at($start + 3) === 'in';
	}

	/** All flavors normalize a bounded foreach header to the same produced bindings. */
	private function foreach_loop(statement_grammar $grammar, Body_Collection $collector): ast_foreach_statement
	{
		$c = $this->cursor;
		$start = $c->position();
		$python = $grammar instanceof Python_Grammar;
		$requires_key = !$python && $c->keyword('for');
		$writable = false;
		$key = null;
		$header = $collector->child();
		if ($python || $requires_key) {
			$c->take_keyword('for');
			if ($requires_key) $c->take(token_kind::lparen, '(');
			$value_pos = $c->position();
			$name = $c->name(token_kind::identifier);
			if ($python && $c->is(token_kind::comma)) {
				$c->take(token_kind::comma, ',');
				$key = $header->produced_binding($name, $value_pos, true);
				$value_pos = $c->position();
				$name = $c->name(token_kind::identifier);
				if ($name === $key->short_name) throw new diagnostic($c->tokens->source, $c->tokens->tokens[$value_pos]->offset, 'Foreach key and value must have different names');
			}
			if ($python) $c->take_keyword('in');
			else $c->take(token_kind::identifier, 'in');
			$source = $key === null ? $this->value() : $this->python_items_receiver();
			if ($requires_key) $c->take(token_kind::rparen, ')');
		}
		else {
			$c->take_keyword('foreach');
			$c->take(token_kind::lparen, '(');
			$source = $this->value();
			$c->take_keyword('as');
			$kind = $c->tokens->source->flavor === flavor::php ? token_kind::variable : token_kind::identifier;
			$writable = $kind === token_kind::variable && $c->is(token_kind::ampersand);
			if ($writable) $c->take(token_kind::ampersand, '&');
			$value_pos = $c->position();
			$name = $c->binding_name($kind);
			if (!$writable && $c->is(token_kind::arrow)) {
				$c->take(token_kind::arrow, '=>');
				$key = $header->produced_binding($name, $value_pos, true);
				$writable = $kind === token_kind::variable && $c->is(token_kind::ampersand);
				if ($writable) $c->take(token_kind::ampersand, '&');
				$value_pos = $c->position();
				$name = $c->binding_name($kind);
				if ($name === $key->short_name) throw new diagnostic($c->tokens->source, $c->offset(), 'Foreach key and value must have different names');
			}
			$c->take(token_kind::rparen, ')');
		}
		$value = $header->produced_binding($name, $value_pos, !$collector->has_local($name), $writable);
		$body = $this->lexical_block($grammar, $header, '{ (braced foreach body)');
		$this->lexical = $collector;
		return new ast_foreach_statement($start, $source, $key, $value, $body, $header->publish_scope(), $requires_key);
	}

	/** The header owns its separators; nested calls and constructors consume their own commas. */
	private function for_loop(statement_grammar $grammar, Body_Collection $collector): ast_for_statement
	{
		$c = $this->cursor;
		$start = $c->position();
		$c->take_keyword('for');
		$c->take(token_kind::lparen, '(');
		$header = $collector->child();
		$this->lexical = $header;
		$initializers = $this->for_actions($grammar, $header, true);
		$c->take(token_kind::semicolon, '; after for initialization');
		$conditions = [];
		if (!$c->is(token_kind::semicolon)) {
			do {
				$conditions[] = $this->value();
				if (!$c->is(token_kind::comma)) break;
				$c->take(token_kind::comma, ',');
			} while (true);
		}
		$c->take(token_kind::semicolon, '; after for conditions');
		$updates = $this->for_actions($grammar, $header, false);
		$c->take(token_kind::rparen, ') after for updates');
		$body = $this->lexical_block($grammar, $header, '{ (braced for body)');
		$this->lexical = $collector;
		return new ast_for_statement($start, $initializers, $conditions, $updates, $body, $header->publish_scope());
	}

	/** Parse declarations only during initialization. A null terminator leaves the delimiter with the header. @return ast_statement[] */
	private function for_actions(statement_grammar $grammar, Body_Collection $header, bool $initial): array /** list<ast_statement> */
	{
		$c = $this->cursor;
		$items = [];
		if ($c->is($initial ? token_kind::semicolon : token_kind::rparen)) return $items;
		do {
			$start = $c->position();
			$item = $this->expression_action(null);
			if ($item === null) {
				if ($this->update_start()) $item = $this->update_statement(null);
				elseif ($this->file_call_start() || $this->property_statement_start() || $this->expression_statement_start() || $c->next_is(token_kind::lbracket)) {
					$target = $this->primary(field_target: true);
					if ($c->is(token_kind::lbracket) || $this->computed_member_start()) $item = $this->indexed_write($target, null);
					elseif ($target instanceof ast_storage_root) $item = $this->property_write($target, null);
					else $item = $this->call_statement($target, null);
				} elseif ($initial) $item = $grammar->statement($this, $header, null);
				else {
					$name = $c->name($c->tokens->source->flavor === flavor::php ? token_kind::variable : token_kind::identifier);
					$item = $this->assignment($start, $name, assignment_intent::existing_binding, null);
				}
			}
			if ($item instanceof ast_local_declaration) $header->declare_local($item);
			$items[] = $item;
			if (!$c->is(token_kind::comma)) break;
			$c->take(token_kind::comma, ',');
		} while (true);
		return $items;
	}

	/** Parse pre-test/post-test loops with a required braced body and explicit do-while terminator. */
	private function loop(statement_grammar $grammar, Body_Collection $collector): ast_loop_statement
	{
		$start = $this->cursor->position();
		$python = $grammar instanceof Python_Grammar;
		$post_test = $this->cursor->keyword('do');
		$this->cursor->take_keyword($post_test ? 'do' : 'while');
		if ($post_test) {
			$body = $this->lexical_block($grammar, $collector, '{ (braced loop body)');
			$this->cursor->take_keyword('while');
		}
		if (!$python) $this->cursor->take(token_kind::lparen, '(');
		$condition = $this->value();
		if (!$python) $this->cursor->take(token_kind::rparen, ')');
		if ($post_test) {
			$end = $this->cursor->take(token_kind::semicolon, '; (do-while terminator)') + 1;
			return new ast_do_while_statement($start, $end, $condition, $body);
		}
		$body = $this->lexical_block($grammar, $collector, '{ (braced loop body)');
		if ($python && $this->cursor->keyword('else')) {
			$this->cursor->take_keyword('else');
			$otherwise = $this->lexical_block($grammar, $collector, 'Python while else suite');
			return new ast_while_else_statement($start, $condition, $body, $otherwise);
		}
		return new ast_while_statement($start, $body->end, $condition, $body);
	}

	/** Discover the stable header before parsing its body; local collection never enters the global index. */
	private function function_declaration(statement_grammar $grammar, ?int $specialize /** uint32|null */): ast_function_declaration
	{
		$modifier = $this->cursor->position();
		$async = $this->cursor->keyword('async');
		if ($async) $this->cursor->take_keyword('async');
		$function = $grammar->function_header($this);
		$function->is_async = $async;
		if ($async) $function->modifier_start = $modifier;
		$root = $this->required_root();
		$function->attach($root);
		$source = $this->cursor->tokens->source;
		if ($specialize !== null) {
			if (!$function->generic_parameters)
				$this->invalid_specialization($specialize);
			$function->mark_specialized($specialize);
		}
		if ($function->short_name === 'main') {
			throw new diagnostic($source, $root->byte_at($function->name_position()),
				'Explicit main is not supported yet');
		}
		$this->sink?->discovered($function);
		return $this->callable_body($grammar, $function);
	}

	/** Select the statement grammar for the active body context. */
	private function grammar(): statement_grammar
	{
		return match ($this->cursor->tokens->source->flavor) {
			flavor::cpp => new Cpp_Grammar(),
			flavor::php => new Php_Grammar(),
			flavor::js => new Js_Grammar(),
			flavor::python => new Python_Grammar(),
		};
	}

	/** Functions and methods share lexical collection, statement grammar and body ownership. @param array<string,int> $receiver_parameters */
	public function callable_body(statement_grammar $grammar, ast_function_declaration $function, ?string $declaring_type = null, bool $derived_constructor = false,
		array $receiver_parameters = [] /** array<string,int> */): ast_function_declaration
	{
		$function->complete_body($this->read_body($grammar, $function, $declaring_type, $derived_constructor, receiver_parameters: $receiver_parameters));
		return $function;
	}

	/** Build one body and its local scope on the current token cursor. @param array<string,int> $receiver_parameters */
	private function read_body(statement_grammar $grammar, ast_function_declaration $function, ?string $declaring_type, bool $derived_constructor, bool $signature_shared = false,
		array $receiver_parameters = [] /** array<string,int> */): ast_function_body
	{
		$source = $this->cursor->tokens->source;
		$previous_type = $this->enter_declaring_type($declaring_type);
		$previous_parameters = $this->cast_parameters;
		$this->cast_parameters = $function->generic_parameters + $receiver_parameters;
		$base = null;
		if ($derived_constructor && $source->flavor === flavor::cpp && $this->cursor->is(token_kind::colon)) {
			$start = $this->cursor->take(token_kind::colon, ':');
			$target = $this->named_type();
			$args = $this->arguments(allow_labels: true, allow_unpack: true);
			$base = new ast_base_initialization($start, $this->cursor->position(), $args->operands, true, $target, $args->named_binding(), $args->unpacked);
		}
		$body_start = $this->open_suite($grammar, '{');
		$close = $grammar instanceof Python_Grammar ? token_kind::dedent : token_kind::rbrace;
		$previous = $this->lexical;
		$body_collector = new Body_Collection($this->required_root()->scope, $function->parameters);
		$this->lexical = $body_collector;
		$statements = [];
		if ($derived_constructor) {
			$c = $this->cursor;
			$start = $c->position();
			$spelling = $c->tokens->text_at($start);
			if ($source->flavor === flavor::python && $c->keyword('super')
				&& isset($c->tokens->tokens[$start + 4]) && $c->tokens->text_at($start + 4) === '__init__') {
				$this->python_super_member();
				$args = $this->arguments(allow_labels: true, allow_unpack: true);
				$end = $c->take(token_kind::newline, 'NEWLINE') + 1;
				$base = new ast_base_initialization($start, $end, $args->operands, true, named: $args->named_binding(), unpacked: $args->unpacked);
			} elseif (($source->flavor === flavor::php && $spelling === 'parent'
					&& $c->tokens->text_at($start + 2) === '__construct')
				|| ($source->flavor === flavor::js && $spelling === 'super' && $c->next_is(token_kind::lparen))) {
				$c->name(token_kind::identifier);
				if ($source->flavor === flavor::php) {
					$c->take(token_kind::scope, '::');
					if ($c->name(token_kind::identifier) !== '__construct') throw new diagnostic($source, $c->offset(), 'Expected parent constructor');
				}
				$args = $this->arguments(allow_labels: true, allow_unpack: true);
				$end = $c->take(token_kind::semicolon, ';') + 1;
				$base = new ast_base_initialization($start, $end, $args->operands, true, named: $args->named_binding(), unpacked: $args->unpacked);
			}
			$base ??= new ast_base_initialization($start, $start, [], false);
			$statement = new ast_base_statement($base);
			$body_collector->statement($statement, 0);
			$statements[] = $statement;
		}
		while (!$this->cursor->is($close))
		{
			if ($this->cursor->at_end()) {
				throw new diagnostic($source, $this->cursor->offset(), 'Expected }');
			}
			$this->collect_statement($grammar, $body_collector, $statements);
		}
		$end = $this->close_suite($close, $statements);
		$this->lexical = $previous;
		$this->declaring_type = $previous_type;
		$this->cast_parameters = $previous_parameters;
		return $body_collector->body($body_start, $end, $statements, $signature_shared);
	}

	/** Read named headers with the flavor's function keyword and return separator. */
	public function named_function_header(bool $keyword = true, bool $static = false, bool $private = false, bool $protected = false, ?string $alias = null,
		bool $python_receiver = false, bool $method = false): ast_function_declaration
	{
		$start = $this->cursor->position();
		$python = $this->cursor->tokens->source->flavor === flavor::python;
		if ($keyword) $this->cursor->take_keyword($python ? 'def' : 'function');
		$returns_reference = $this->cursor->tokens->source->flavor === flavor::php && $this->cursor->is(token_kind::ampersand);
		if ($returns_reference) $this->cursor->take(token_kind::ampersand, '&');
		$name = $method ? $this->cursor->method_name() : $this->cursor->name(token_kind::identifier);
		$generic = [];
		$c = $this->cursor;
		if ($c->tokens->source->flavor === flavor::php && $c->is(token_kind::less)) {
			$c->take(token_kind::less, '<');
			$generic[] = $c->name(token_kind::identifier);
			while (!$method && $c->is(token_kind::comma)) {
				$c->take(token_kind::comma, ',');
				$at = $c->offset();
				$parameter = $c->name(token_kind::identifier);
				if (in_array($parameter, $generic, true)) {
					throw new diagnostic($c->tokens->source, $at, 'Duplicate generic type parameter: ' . $parameter);
				}
				$generic[] = $parameter;
			}
			$c->close_type();
		}
		$parameters = $this->parameters($python_receiver);
		$c->take($python ? token_kind::member : token_kind::colon, $python ? '-> (explicit return type)' : ': (explicit return type)');
		$type = $this->return_type(allow_union: true);
		$constraints = $generic === [] ? [] : Record_Syntax::constraints($this->cursor, $generic);
		$function = new ast_function_declaration($alias ?? $name, $type,
			$start, $this->cursor->position(), false, $this->required_root()->scope->namespace, $parameters, $static, $private, $protected, $returns_reference);
		if ($constraints !== []) $function->set_generic_parameters($constraints);
		return $function;
	}

	public function source_namespace(): ?string
	{
		return $this->required_root()->scope->namespace;
	}

	/**
	 * Parse explicit positional passing modes and optional literal-default syntax.
	 * @return ast_parameter_declaration[]
	 */
	public function parameters(bool $python_receiver = false, bool $lambda = false, bool $constructor = false): array /** list<ast_parameter_declaration> */
	{
		$this->cursor->take(token_kind::lparen, '(');
		if ($python_receiver) {
			$this->cursor->take_keyword('self');
			if (!$this->cursor->is(token_kind::rparen)) $this->cursor->take(token_kind::comma, ', after self');
		}
		$parameters = [];
		while (!$this->cursor->at_end() && !$this->cursor->is(token_kind::rparen)) {
			if ($constructor && $this->cursor->tokens->source->flavor === flavor::php
				&& in_array($this->cursor->tokens->text_at($this->cursor->position()), ['public', 'protected', 'private', 'readonly'], true)) {
				throw new diagnostic($this->cursor->tokens->source, $this->cursor->offset(),
					'Declare the field in the class body and assign it from a typed constructor parameter');
			}
			$start = $this->cursor->position();
			$field_input = $constructor && $this->cursor->tokens->source->flavor === flavor::php
				&& $this->cursor->tokens->text_at($start) === 'set' && $this->cursor->next_is(token_kind::colon);
			if ($field_input) {
				$this->cursor->take($this->cursor->tokens->tokens[$start]->kind, 'set');
				$this->cursor->take(token_kind::colon, ':');
				$name = $this->cursor->binding_name(token_kind::variable);
				$type = null;
				$mode = passing_mode::value;
			} elseif (in_array($this->cursor->tokens->source->flavor, [flavor::js, flavor::python], true)) {
				$mode = $this->cursor->tokens->source->flavor === flavor::python ? passing_mode::value : $this->parameter_mode();
				$name = $this->cursor->name(token_kind::identifier);
				$type = null;
				if (!$lambda || $this->cursor->is(token_kind::colon)) {
					$this->cursor->take(token_kind::colon, ': (explicit parameter type)');
					$type = $this->type_reference(allow_void: true, parameter: true);
				}
			}
			elseif ($lambda && $this->cursor->tokens->source->flavor === flavor::php && $this->cursor->keyword('const') && $this->cursor->next_is(token_kind::ampersand)) {
				$this->cursor->take_keyword('const');
				$this->cursor->take(token_kind::ampersand, '&');
				$type = null;
				$mode = passing_mode::readonly_reference;
				$name = $this->cursor->binding_name(token_kind::variable);
			}
			elseif ($lambda && ($this->cursor->is(token_kind::ampersand) || $this->cursor->is(token_kind::variable)
				|| ($this->cursor->tokens->source->flavor === flavor::php && $this->cursor->is(token_kind::ellipsis))
				|| ($this->cursor->tokens->source->flavor === flavor::cpp && $this->cursor->is(token_kind::identifier)
					&& ($this->cursor->next_is(token_kind::rparen) || $this->cursor->next_is(token_kind::comma) || $this->cursor->next_is(token_kind::assign))))) {
				$type = null;
				$mode = $this->parameter_mode();
				if ($this->cursor->tokens->source->flavor === flavor::php && $this->cursor->is(token_kind::ellipsis)) {
					$type = new ast_variadic_type_reference(null, $this->cursor->take(token_kind::ellipsis, '...') + 1, $mode === passing_mode::reference);
					$mode = passing_mode::value;
				}
				$name = $this->cursor->binding_name($this->cursor->tokens->source->flavor === flavor::php ? token_kind::variable : token_kind::identifier);
			}
			else {
				if ($this->cursor->tokens->source->flavor === flavor::php
					&& ($this->cursor->is(token_kind::variable)
						|| ($this->cursor->is(token_kind::ampersand) && $this->cursor->next_is(token_kind::variable)))) {
					throw new diagnostic($this->cursor->tokens->source, $this->cursor->offset(), 'Expected explicit parameter type before parameter name');
				}
				$readonly = $this->cursor->tokens->source->flavor === flavor::php && $this->cursor->keyword('const');
				if ($readonly) $this->cursor->take_keyword('const');
				$type = $this->type_reference(allow_void: true, parameter: true);
				if ($readonly) {
					$this->cursor->take(token_kind::ampersand, '& after const parameter type');
					$mode = passing_mode::readonly_reference;
				} else $mode = $this->parameter_mode();
				if ($mode !== passing_mode::readonly_reference && $this->cursor->tokens->source->flavor === flavor::php
					&& $this->cursor->is(token_kind::ellipsis)) {
					$type = new ast_variadic_type_reference($type, $this->cursor->take(token_kind::ellipsis, '...') + 1, $mode === passing_mode::reference);
					$mode = passing_mode::value;
				}
				$name = $this->cursor->binding_name($this->cursor->tokens->source->flavor === flavor::php
					? token_kind::variable : token_kind::identifier);
			}
			if ($type instanceof ast_variadic_type_reference && !$this->cursor->is(token_kind::rparen)) {
				throw new diagnostic($this->cursor->tokens->source, $this->cursor->offset(), 'Variadic parameter must be last and has no default');
			}
			$default = null;
			if ($this->cursor->is(token_kind::assign)) {
				$this->cursor->take(token_kind::assign, '=');
				$default = $field_input && ($this->cursor->is(token_kind::minus) || $this->cursor->is(token_kind::plus))
					&& $this->cursor->next_is(token_kind::integer)
					? $this->literal_initializer('Expected signed integer default') : $this->value();
			}
			$parameters[] = $field_input
				? new ast_field_parameter($name, null, count($parameters), $start, $this->cursor->position(), $default)
				: new ast_parameter_declaration($name, $type, count($parameters), $start, $this->cursor->position(), $default, $mode);
			if (!$this->cursor->is(token_kind::comma)) {
				break;
			}
			$this->cursor->take(token_kind::comma, ',');
			if ($this->cursor->is(token_kind::rparen)) {
				throw new diagnostic($this->cursor->tokens->source, $this->cursor->offset(), 'Trailing parameter comma is deferred');
			}
		}
		$this->cursor->take(token_kind::rparen, ') (typed parameters)');
		return $parameters;
	}

	/** Distinguish a C++ reference declarator (Base &name) from Base & Capability name. */
	private function intersection_follows(): bool
	{
		$c = $this->cursor;
		return $c->is(token_kind::ampersand) && $c->next_is(token_kind::identifier)
			&& ($c->tokens->source->flavor !== flavor::cpp
				|| in_array($c->tokens->tokens[$c->position() + 2]->kind ?? null, [token_kind::identifier, token_kind::ampersand], true));
	}

	/** The reference marker precedes the parameter name in each flavor. */
	private function parameter_mode(): passing_mode
	{
		if ($this->cursor->is(token_kind::ampersand)) {
			$this->cursor->take(token_kind::ampersand, '&');
			return passing_mode::reference;
		}
		return passing_mode::value;
	}

	/** Leave declaration and direct store syntax to the owning grammar. Nested writes belong to the value parser. */
	private function expression_action(?token_kind $terminator): ?ast_statement
	{
		$c = $this->cursor;
		$flavor = $c->tokens->source->flavor;
		$start = $c->position();
		$tokens = $c->tokens->tokens;
		$next = $tokens[$start + 1]->kind ?? null;
		if ($flavor === flavor::js && $c->keyword('let')) return null;
		if ($flavor === flavor::python && $next === token_kind::colon) return null;
		if ($flavor === flavor::php && $c->is(token_kind::variable)
			&& in_array($next, [token_kind::identifier, token_kind::keyword, token_kind::backslash], true)
			&& $c->tokens->text_at($start + 1) !== 'xor' && $c->tokens->text_at($start + 1) !== 'instanceof') return null;
		if ($flavor === flavor::cpp && ($c->keyword('auto') || $c->is(token_kind::question)
			|| (($c->is(token_kind::keyword) || $c->is(token_kind::identifier))
				&& ($next === token_kind::identifier || ($next === token_kind::less && !$this->lexical?->has_local($c->tokens->text_at($start))))))) return null;

		$depth = 0;
		$prefix = $c->is(token_kind::increment) || $c->is(token_kind::decrement);
		$nullable = $flavor === flavor::php && $c->is(token_kind::variable) && $next === token_kind::question
			&& in_array($tokens[$start + 2]->kind ?? null, [token_kind::identifier, token_kind::keyword, token_kind::backslash], true);
		$grouped = $c->is(token_kind::lparen) || ($prefix && $next === token_kind::lparen);
		for ($i = $start; isset($tokens[$i]); ++$i) {
			$kind = $tokens[$i]->kind;
			if ($depth === 0) {
				if ($kind === $terminator || ($terminator === null && in_array($kind, [token_kind::comma, token_kind::semicolon, token_kind::rparen], true))) break;
				if ($kind === token_kind::assign || binary_operator::compound($kind) !== null) {
					if ($grouped) break;
					return null;
				}
				if ($kind === token_kind::colon || ($kind === token_kind::question && !$nullable)) {
					$nullable = $prefix = false;
					break;
				}
				// An infix operator ends the standalone destination, even when its RHS ends in an update.
				if (!$nullable && (self::infix_operator($kind, $flavor) !== null
					|| ($kind === token_kind::keyword && $c->tokens->text_at($i) === 'xor'))) {
					$prefix = false;
					break;
				}
				if (($kind === token_kind::increment || $kind === token_kind::decrement) && $i !== $start && !$c->is(token_kind::lparen)
					&& in_array($tokens[$i + 1]->kind ?? null, [token_kind::semicolon, token_kind::comma, token_kind::rparen], true)) return null;
				if ($prefix && $i > $start + 1 && !in_array($kind, [token_kind::member, token_kind::dot, token_kind::scope,
					token_kind::identifier, token_kind::variable, token_kind::lparen, token_kind::lbracket, token_kind::backslash], true)) {
					$prefix = false;
					break;
				}
			}
			if (in_array($kind, [token_kind::lparen, token_kind::lbracket, token_kind::lbrace], true)) ++$depth;
			if (in_array($kind, [token_kind::rparen, token_kind::rbracket, token_kind::rbrace], true)) --$depth;
		}
		if (($prefix && !$grouped) || $nullable) return null;
		$value = $this->value();
		$end = $this->statement_end($terminator);
		return $value instanceof ast_call_expression ? new ast_call_statement($start, $end, $value) : new ast_discard_statement($value, $end);
	}

	/** Finish a discarded ordinary or member call. */
	private function call_statement(ast_expression $call, ?token_kind $terminator = token_kind::semicolon): ast_statement
	{
		if ($this->cursor->is(token_kind::assign) || $this->cursor->is(token_kind::increment)
			|| $this->cursor->is(token_kind::decrement) || $this->compound_operator() !== null) {
			$this->check_write_receiver($call);
		}
		if ($call instanceof ast_nullsafe_member && $call->operand instanceof ast_call_expression) {
			return new ast_discard_statement($call, $this->statement_end($terminator));
		}
		if (!($call instanceof ast_call_expression)) throw new diagnostic($this->cursor->tokens->source, $this->cursor->offset(), 'Expected call statement');
		$end = $this->statement_end($terminator);
		return new ast_call_statement($call->start, $end, $call);
	}

	/** Calls own ordinary value arguments; nested calls use the same parser and AST node. */
	private function call(): ast_expression
	{
		$start = $this->cursor->position();
		if ($this->cursor->is(token_kind::variable)) {
			$name = $this->cursor->name(token_kind::variable);
			$this->arrow?->read($name, $start);
			return $this->call_arguments($start, $name, null, null, call_qualifier::local);
		}
		$name = $this->names->path(true, call: true);
		if ($this->cursor->tokens->source->flavor === flavor::php && $this->cursor->is(token_kind::scope)) {
			$this->cursor->take(token_kind::scope, '::');
			$name .= '::' . $this->cursor->method_name();
			return $this->call_arguments($start, $name, token_kind::scope, null);
		}
		$member = $this->cursor->tokens->source->flavor === flavor::js
			&& !str_starts_with($name, '\\') && str_contains($name, '\\');
		$receiver = null;
		if ($member) {
			$prefix = substr($name, 0, strrpos($name, '\\'));
			$receiver = new ast_name_expression($prefix, $start, $this->cursor->position() - 2, str_contains($prefix, '\\'));
		}
		return $this->call_arguments($start, $name, $member ? token_kind::dot : null, $receiver);
	}

	/** Parse the common argument list after a function path or member name. */
	private function call_arguments(int $start /** uint32 */, string $name, ?token_kind $separator, ?ast_expression $receiver, call_qualifier $qualifier = call_qualifier::ordinary): ast_expression
	{
		if ($this->names->generic_call_follows($this->cursor->position())) {
			$this->cursor->take(token_kind::less, '<');
			$types = [$this->named_type()];
			while ($this->cursor->is(token_kind::comma)) {
				$this->cursor->take(token_kind::comma, ',');
				$types[] = $this->named_type();
			}
			$this->cursor->close_type();
			$args = $this->arguments(allow_labels: false, allow_unpack: false);
			$call = new ast_call_expression($start, $this->cursor->position(), $name, $separator, $args->operands, $receiver, $qualifier);
			$call->set_generic_arguments($types);
			return $call;
		}
		if ($this->cursor->next_is(token_kind::ellipsis)
			&& ($this->cursor->tokens->tokens[$this->cursor->position() + 2]->kind ?? null) === token_kind::rparen) {
			$this->cursor->take(token_kind::lparen, '(');
			$this->cursor->take(token_kind::ellipsis, '...');
			$end = $this->cursor->take(token_kind::rparen, ')') + 1;
			if ($qualifier !== call_qualifier::ordinary || ($receiver !== null
				&& !($separator === token_kind::dot && str_contains($name, '\\')))) {
				throw new diagnostic($this->cursor->tokens->source, $this->cursor->tokens->tokens[$start]->offset, 'Callback reference requires a named free function or explicitly qualified static method');
			}
			return new ast_callable_reference($name, $start, $end);
		}
		$args = $this->arguments(allow_labels: true, allow_unpack: true);
		if ($args->labels !== []) return new ast_named_call($start, $this->cursor->position(), $name, $separator, $args->operands, $receiver, $args->labels, $qualifier, $args->unpacked);
		if ($args->unpacked) return new ast_unpacked_call($start, $this->cursor->position(), $name, $separator, $args->operands, $receiver, $qualifier);
		if (!$receiver && $this->availability->buffer_operations && $qualifier === call_qualifier::ordinary
			&& ast_probe_word::accepts($name, count($args->operands))) {
			return new ast_probe_word($start, $this->cursor->position(), $name, $args->operands);
		}
		if (!$receiver && $name === '__scpp_key_hash' && count($args->operands) === 1 && $qualifier === call_qualifier::ordinary) {
			return new ast_key_hash($start, $this->cursor->position(), $args->operands[0]);
		}
		if (!$receiver && $name === '__scpp_key_equal' && count($args->operands) === 2 && $qualifier === call_qualifier::ordinary) {
			return new ast_key_equivalence($args->operands[0], binary_operator::identical, $args->operands[1]);
		}
		return new ast_call_expression($start, $this->cursor->position(), $name, $separator, $args->operands, $receiver, $qualifier);
	}

	/** Parse one argument list, retaining source order and the label positions used for later binding. */
	private function arguments(bool $allow_labels, bool $allow_unpack): parsed_arguments
	{
		$this->cursor->take(token_kind::lparen, '(');
		$arguments = [];
		$labels = [];
		$unpacked = false;
		while (!$this->cursor->is(token_kind::rparen)) {
			if (($this->cursor->is(token_kind::identifier) || $this->cursor->keyword('data')) && ($this->cursor->next_is(token_kind::colon)
				|| ($this->cursor->tokens->source->flavor === flavor::python && $this->cursor->next_is(token_kind::assign)))) {
				if (!$allow_labels) throw new diagnostic($this->cursor->tokens->source, $this->cursor->offset(), ast_named_call::UNSUPPORTED_TARGET);
				$labels[count($arguments)] = $this->cursor->name($this->cursor->keyword('data') ? token_kind::keyword : token_kind::identifier);
				$this->cursor->take($this->cursor->tokens->source->flavor === flavor::python ? token_kind::assign : token_kind::colon, 'argument label separator');
			} elseif ($labels && !$this->cursor->is(token_kind::ellipsis)) {
				throw new diagnostic($this->cursor->tokens->source, $this->cursor->offset(), 'Positional argument after named argument');
			}
			if ($this->cursor->is(token_kind::ellipsis)) {
				if (!$allow_unpack || isset($labels[count($arguments)])) throw new diagnostic($this->cursor->tokens->source, $this->cursor->offset(), 'An unpacked vector cannot have an argument label');
				$this->cursor->take(token_kind::ellipsis, '...');
				$unpacked = true;
			}
			$arguments[] = $this->value(argument_operand: true);
			if ($unpacked && !$this->cursor->is(token_kind::rparen)) {
				throw new diagnostic($this->cursor->tokens->source, $this->cursor->offset(), 'Unpacked vector must be the final argument');
			}
			if (!$this->cursor->is(token_kind::comma)) {
				break;
			}
			$this->cursor->take(token_kind::comma, ',');
			if ($this->cursor->is(token_kind::rparen)) {
				throw new diagnostic($this->cursor->tokens->source, $this->cursor->offset(), 'Trailing argument comma is deferred');
			}
		}
		$this->cursor->take(token_kind::rparen, ')');
		return new parsed_arguments($arguments, $labels, $unpacked);
	}

	public function return_type(bool $allow_union = false): ast_type_reference
	{
		return $this->type_reference(allow_void: true, allow_union: $allow_union);
	}

	/** Explicit outputs only; delegation and implicit keys are separate slices. */
	private function yield_statement(): ast_yield_statement
	{
		$start = $this->cursor->position();
		$this->cursor->take_keyword('yield');
		$first = $this->value();
		$key = null;
		if ($this->cursor->is(token_kind::arrow)) {
			$this->cursor->take(token_kind::arrow, '=>');
			$key = $first;
			$first = $this->value();
		}
		$end = $this->cursor->take(token_kind::semicolon, ';') + 1;
		return new ast_yield_statement($start, $end, $first, $key);
	}

	/** All flavors share return syntax; analysis distinguishes void bodies from the integer entry. */
	private function return_statement(token_kind $terminator = token_kind::semicolon): ast_return_statement
	{
		$start = $this->cursor->position();
		$this->cursor->take_keyword('return');
		$value = $this->cursor->is($terminator) ? null : $this->value();
		$end = $this->statement_end($terminator);
		return new ast_return_statement($start, $end, $value);
	}

	/** Type keywords and identifiers share generated registration; preparation owns argument admission. */
	public function named_type(bool $allow_union = false): ast_type_reference
	{
		return $this->type_reference(allow_union: $allow_union);
	}

	/** Build immutable ordered argument chains without an intermediate array; commas belong to the containing type. */
	private function type_reference(string $argument_of = '', bool $allow_void = false, bool $parameter = false, bool $allow_union = false): ast_type_reference
	{
		$start = $this->cursor->position();
		$readonly = $argument_of === 'callback' && $this->cursor->tokens->source->flavor === flavor::php && $this->cursor->keyword('const');
		if ($readonly) $this->cursor->take_keyword('const');
		$child = null;
		if ($this->cursor->is(token_kind::question)) {
			$this->cursor->take(token_kind::question, '?');
			$word = 'nullable';
			$child = $this->type_reference();
		} else {
			$word = $this->cursor->is(token_kind::keyword) ? $this->cursor->tokens->text_at($this->cursor->position()) : null;
			if ($word !== null && (($word === 'weak') || ($word === 'function' && $this->cursor->tokens->source->flavor === flavor::php)
				|| (type_registry::resolve($word) !== null) || ($allow_void && $word === 'void'))) {
				$this->cursor->take_keyword($word);
			} else {
				$word = $this->cursor->tokens->source->flavor === flavor::php
					? $this->names->path(true) : $this->cursor->name(token_kind::identifier);
			}
			if ($this->cursor->is(token_kind::less)) {
				$this->cursor->take(token_kind::less, '<');
				$child = $this->type_reference($word, true);
				$this->cursor->close_type();
			}
		}
		$end = $this->cursor->position();
		if ($this->cursor->tokens->source->flavor !== flavor::python
			&& ((($parameter || $allow_union) && $this->cursor->is(token_kind::pipe)) || ($parameter && $this->intersection_follows()))) {
			$operator = $this->cursor->tokens->tokens[$end]->kind;
			$separator = $operator === token_kind::pipe ? '|' : '&';
			$this->cursor->take($operator, $separator);
			$next = $this->named_type();
			$first = new ast_type_reference($start, $end, $word, $child, $next);
			return new ast_compound_type_reference($start, $next->end, $separator, $first);
		}
		if (!$readonly && $argument_of === 'callback' && $this->cursor->is(token_kind::ellipsis)) {
			$element = new ast_type_reference($start, $end, $word, $child);
			return new ast_variadic_type_reference($element, $this->cursor->take(token_kind::ellipsis, '...') + 1);
		}
		$reference = $readonly || (($argument_of === 'callback' || $argument_of === 'function') && $this->cursor->is(token_kind::ampersand));
		if ($reference) $end = $this->cursor->take(token_kind::ampersand, '&') + 1;
		$next = null;
		if ($argument_of === 'function') {
			$this->cursor->take(token_kind::lparen, '( after callable result type');
			// Inputs reuse the comma-separated callback component grammar.
			if (!$this->cursor->is(token_kind::rparen)) $next = $this->type_reference('callback');
			$this->cursor->take(token_kind::rparen, ') after callable inputs');
		} elseif ($argument_of === 'buffer' && $this->cursor->is(token_kind::comma)) {
			$this->cursor->take(token_kind::comma, ',');
			$at = $this->cursor->take(token_kind::integer, 'inline element count');
			if ($this->cursor->is(token_kind::comma)) {
				$this->cursor->take(token_kind::comma, ',');
				$next = new ast_extent_literal($this->cursor->tokens, $this->cursor->take(token_kind::integer, 'counter width'));
			}
			$next = new ast_extent_literal($this->cursor->tokens, $at, $next);
		} elseif ($argument_of !== '' && in_array($argument_of, type_registry::EXTENT_FAMILIES, true)) {
			$this->cursor->take(token_kind::comma, ", before $argument_of extent");
			$at = $this->cursor->position();
			if ($this->cursor->is(token_kind::integer)) {
				$this->cursor->take(token_kind::integer, 'extent');
				$next = new ast_extent_literal($this->cursor->tokens, $at);
			} else {
				$name = $this->names->path(true);
				$next = new ast_extent_reference($at, $this->cursor->position(), $name);
			}
		} elseif ($argument_of !== '' && $this->cursor->is(token_kind::comma)) {
			$this->cursor->take(token_kind::comma, ',');
			$next = $this->type_reference($argument_of, true);
		}
		if ($reference) {
			$mode = $readonly ? passing_mode::readonly_reference : passing_mode::reference;
			return new ast_callable_reference_component($start, $end, $word, $child, $next, $mode);
		}
		if ($this->cursor->angle_remainder !== null) {
			return new ast_joined_type_reference($start, $end + 1, $word, $child, $next, $this->cursor->offset());
		}
		return new ast_type_reference($start, $end, $word, $child, $next);
	}

	/** Parse ordered comma-separated echo operands. */
	private function echo_statement(): ast_echo_statement
	{
		$start = $this->cursor->position();
		$this->cursor->take_keyword('echo');
		$values = [$this->value()];
		while ($this->cursor->is(token_kind::comma)) {
			$this->cursor->take(token_kind::comma, ',');
			$values[] = $this->value();
		}
		$end = $this->cursor->take(token_kind::semicolon, ';') + 1;
		return new ast_echo_statement($start, $end, $values);
	}

	/** A bare throw or raise keeps its lexical rethrow context. */
	private function throw_statement(string $keyword, token_kind $terminator): ast_statement
	{
		if ($this->cursor->next_is($terminator)) {
			$start = $this->cursor->position();
			$this->cursor->take_keyword($keyword);
			return new ast_rethrow_statement($start, $this->statement_end($terminator));
		}
		$operation = $this->throw_expression($keyword);
		$expected = $terminator === token_kind::semicolon ? '; after throw' : $terminator->label();
		return new ast_throw_statement($operation, $this->cursor->take($terminator, $expected) + 1);
	}

	/** A selected throw evaluates its full operand up to the enclosing delimiter. */
	private function throw_expression(string $keyword = 'throw'): ast_throw_expression
	{
		$start = $this->cursor->position();
		$this->cursor->take_keyword($keyword);
		return new ast_throw_expression($start, $this->value());
	}

	/** Parse logical, comparison and arithmetic precedence; grouping uses the same expression parser. */
	public function value(int $minimum_precedence /** uint8 */ = 0, bool $argument_operand = false, bool $grouped = false): ast_expression
	{
		$python = $this->cursor->tokens->source->flavor === flavor::python;
		$start = $this->cursor->position();
		$c = $this->cursor;
		if (!$python && ($c->is(token_kind::increment) || $c->is(token_kind::decrement))) {
			$operator = $this->take_update_operator();
			$operand = $this->primary();
			while ($c->is(token_kind::increment) || $c->is(token_kind::decrement)) {
				$operand = $this->update_value($operand, $operand->start, $this->take_update_operator(), true);
			}
			$left = $this->update_value($operand, $start, $operator, false);
		} else {
			$left = $python && $c->keyword('not')
				? $this->python_not($minimum_precedence) : $this->primary(argument_operand: $argument_operand);
		}
		while (!$python && ($c->is(token_kind::increment) || $c->is(token_kind::decrement))) {
			$left = $this->update_value($left, $start, $this->take_update_operator(), true);
		}
		while (!$this->cursor->at_end()) {
			if ($this->cursor->keyword('instanceof') && $minimum_precedence <= binary_operator::power->precedence()) {
				$this->cursor->take_keyword('instanceof');
				$target = $this->named_type();
				$left = new ast_object_access_expression($left->start, $this->cursor->position(), $left, $target, true);
				continue;
			}
			if ($python && $minimum_precedence <= ast_ternary_expression::PRECEDENCE && $this->cursor->keyword('if')) {
				$this->cursor->take_keyword('if');
				$condition = $this->value(ast_ternary_expression::PRECEDENCE + 1);
				$this->cursor->take_keyword('else');
				$when_false = $this->value(ast_ternary_expression::PRECEDENCE);
				return new ast_ternary_expression($condition, $left, $when_false, $start, $this->cursor->position());
			}
			$kind = $this->cursor->tokens->tokens[$this->cursor->position()]->kind;
			if (!$python && $minimum_precedence <= 1 && ($kind === token_kind::assign || $this->compound_operator() !== null)) {
				$operator = $this->compound_operator();
				if ($grouped && $left instanceof ast_index_expression && $operator === binary_operator::coalesce) break;
				$this->check_write_receiver($left);
				$c->take($kind, 'assignment operator');
				$rhs = $this->value(1);
				$left = new ast_condition_assignment($start, $c->position(), $left, $rhs, $operator);
				continue;
			}
			if ($kind === token_kind::question && $minimum_precedence <= ast_ternary_expression::PRECEDENCE) {
				$this->cursor->take(token_kind::question, '?');
				$short = $this->cursor->is(token_kind::colon);
				if ($short && $this->cursor->tokens->source->flavor !== flavor::php) {
					throw new diagnostic($this->cursor->tokens->source, $this->cursor->offset(), 'Full ternary requires a true branch');
				}
				$when_true = $short ? null : ($c->keyword('throw') ? $this->throw_expression() : $this->value());
				$this->cursor->take(token_kind::colon, ': after ternary true branch');
				$when_false = $c->keyword('throw') ? $this->throw_expression() : $this->value(ast_ternary_expression::PRECEDENCE);
				$left = new ast_ternary_expression($left, $when_true, $when_false, $start, $this->cursor->position());
				continue;
			}
			$operator = $kind === token_kind::keyword ? match (true) {
				$python && $c->keyword('and') => binary_operator::logical_and,
				$python && $c->keyword('or') => binary_operator::logical_or,
				$c->keyword('xor') => binary_operator::logical_xor,
				$python => $this->python_word_comparison(),
				default => null,
			} : self::infix_operator($kind, $c->tokens->source->flavor);
			$shift = !$python && (($kind === token_kind::less) || ($kind === token_kind::greater))
				? $this->cursor->tokens->operator_text_at($this->cursor->position()) : '';
			if ($shift === '<<' || $shift === '>>') {
				$operator = $shift === '<<' ? binary_operator::shift_left : binary_operator::shift_right;
			}
			if ($operator === null) break;
			$precedence = $python ? Python_Grammar::precedence($operator) : $operator->precedence();
			if ($precedence < $minimum_precedence) break;
			$comparison = $python && $precedence === Python_Grammar::COMPARISON_PRECEDENCE;
			$this->take_binary_operator($kind, $operator);
			if ($shift === '<<' || $shift === '>>') {
				$this->cursor->take($kind, 'shift operator');
			}
			$rhs_start = $this->cursor->position();
			$right = $operator === binary_operator::coalesce && $this->cursor->keyword('throw')
				? $this->throw_expression()
				: $this->value($precedence + (($operator === binary_operator::power || $operator === binary_operator::coalesce) ? 0 : 1));
			$key_test = $left instanceof ast_index_expression && $right instanceof ast_name_expression
				&& ($operator === binary_operator::identical || $operator === binary_operator::not_identical)
				&& $right->name === 'undefined' && $this->cursor->position() === $rhs_start + 1
				&& $this->cursor->tokens->text_at($rhs_start) === 'undefined';
			$links = null;
			if ($comparison) {
				while (!$this->cursor->at_end()) {
					$next = $this->cursor->tokens->tokens[$this->cursor->position()]->kind;
					$continuation = $next === token_kind::keyword ? $this->python_word_comparison() : self::comparison_operator($next);
					if ($continuation === null) break;
					// Every interior operand is a value. The unbound missing-key marker belongs to standalone tests.
					$links ??= [new ast_binary_expression($left, $operator, $right)];
					$this->take_binary_operator($next, $continuation);
					$middle = $right;
					$right = $this->value($precedence + 1);
					$links[] = new ast_continued_comparison($middle, $continuation, $right);
				}
			}
			if ($links !== null) $left = new ast_comparison_chain($start, $this->cursor->position(), $links);
			elseif ($key_test) $left = new ast_key_comparison($left, $operator, $right);
			else $left = new ast_binary_expression($left, $operator, $right);
		}
		return $left;
	}

	/** Consume a binary operator, including the second keyword of Python's two-word comparisons. */
	private function take_binary_operator(token_kind $kind, binary_operator $operator): void
	{
		$this->cursor->take($kind, 'binary operator');
		if ($kind !== token_kind::keyword) return;
		if ($operator === binary_operator::key_not_in) $this->cursor->take_keyword('in');
		if ($operator === binary_operator::not_identical) $this->cursor->take_keyword('not');
	}

	/** Recognize both words of an identity or membership operator before consuming either. */
	private function python_word_comparison(): ?binary_operator
	{
		if ($this->cursor->keyword('is')) {
			return $this->cursor->next_is(token_kind::keyword) && $this->cursor->tokens->text_at($this->cursor->position() + 1) === 'not'
				? binary_operator::not_identical : binary_operator::identical;
		}
		if ($this->cursor->keyword('in')) return binary_operator::key_in;
		if ($this->cursor->keyword('not') && $this->cursor->next_is(token_kind::keyword)
			&& $this->cursor->tokens->text_at($this->cursor->position() + 1) === 'in') return binary_operator::key_not_in;
		return null;
	}

	/** Python not binds below comparisons and above and. */
	private function python_not(int $minimum_precedence /** uint8 */): ast_not_expression
	{
		$precedence = binary_operator::logical_and->precedence() + 1;
		if ($minimum_precedence > $precedence) {
			throw new diagnostic($this->cursor->tokens->source, $this->cursor->offset(), 'Parenthesize not in this Python operand');
		}
		$start = $this->cursor->position();
		$this->cursor->take_keyword('not');
		$operand = $this->value($precedence);
		return new ast_not_expression($start, $this->cursor->position(), $operand);
	}

	/** Recognize cast syntax and diagnose historical PHP cast targets at their source span. */
	private function cast_ahead(): bool
	{
		$tokens = $this->cursor->tokens;
		$start = $this->cursor->position();
		if (!$this->cursor->is(token_kind::lparen)
			|| (($tokens->tokens[$start + 2]->kind ?? null) !== token_kind::rparen)) {
			return false;
		}
		$type = $tokens->text_at($start + 1);
		$kind = $tokens->tokens[$start + 3]->kind ?? null;
		if ($kind === token_kind::lbracket && type_registry::resolve($type) instanceof bracket_cast_syntax) return true;
		if ($tokens->source->flavor === flavor::python) return false;
		$historical_cast = $tokens->source->flavor === flavor::php && ($type === 'object' || $type === 'array');
		if (!$historical_cast && !isset($this->cast_parameters[$type]) && type_registry::resolve($type) === null && $type !== 'void'
			&& $this->availability->installed_opaque_value($type) === null
			&& $this->availability->installed_checked_inline_payload($type) === null) {
			return false;
		}
		$has_operand = in_array($kind, [token_kind::identifier, token_kind::variable, token_kind::keyword,
			token_kind::integer, token_kind::floating, token_kind::single_string, token_kind::double_string, token_kind::template_string, token_kind::interpolated_string_start,
			token_kind::lparen, token_kind::bang, token_kind::tilde, token_kind::backslash, token_kind::scope], true)
			|| (!$historical_cast && (($kind === token_kind::minus) || ($kind === token_kind::plus))
				&& in_array($tokens->tokens[$start + 4]->kind ?? null, [token_kind::integer, token_kind::floating], true));
		if ($historical_cast && $has_operand) {
			throw new diagnostic($tokens->source, $this->cursor->offset(), 'Unsupported PHP (' . $type . ') cast');
		}
		return $has_operand;
	}

	/** An initializer ends above the binding power of xor. */
	public function assignment_value(): ast_expression
	{
		$value = $this->value(1);
		if ($this->cursor->keyword('xor')) {
			throw new diagnostic($this->cursor->tokens->source, $this->cursor->offset(),
				'Parenthesize xor in an initializer or assignment RHS');
		}
		return $value;
	}

	/** Updates bind to a single postfix path, before infix operations and assignments. */
	private function update_value(ast_expression $target, int $start /** uint32 */, update_operator $operator, bool $postfix): ast_expression
	{
		$this->check_write_receiver($target);
		$end = $this->cursor->position();
		if ($target instanceof ast_index_expression) {
			$write = new ast_index_update($start, $end, $target, $operator, $postfix);
		} elseif ($target instanceof ast_field_expression || $target instanceof ast_qualified_data || $target instanceof ast_called_type_name) {
			$write = $this->property_update($start, $target, $operator, $postfix, null);
			return new ast_property_write_expression($write, $start, $end);
		} elseif ($target instanceof ast_name_expression && !$target->constant_only) {
			$write = new ast_update_statement($start, $end, $target->name, $operator, $postfix);
		} else {
			$write = new ast_update_statement($start, $end, '', $operator, $postfix, $target);
		}
		return new ast_update_expression($write);
	}

	/** Install the lexical type while reading member signatures and their defaults. */
	public function enter_declaring_type(?string $owner): ?string
	{
		$previous = $this->declaring_type;
		$this->declaring_type = $owner;
		return $previous;
	}

	/** Preserve direct signed decimal literals (including INT64_MIN) inside a constant expression. */
	public function integer_initializer(?string $owner = null): ast_expression
	{
		$previous = $this->declaring_type;
		$this->declaring_type = $owner;
		$this->integer_initializer = true;
		try {
			return $this->value();
		} finally {
			$this->integer_initializer = false;
			$this->declaring_type = $previous;
		}
	}

	/** Parse an ordered table with the containing type available for self::Case. */
	public function table_initializer(string $owner): ast_collection_expression
	{
		$previous = $this->declaring_type;
		$this->declaring_type = $owner;
		try {
			$list = $this->value();
		} finally {
			$this->declaring_type = $previous;
		}
		if ($list::class !== ast_collection_expression::class) throw new diagnostic($this->cursor->tokens->source, $this->cursor->offset(), 'Expected an ordered enum case list');
		return $list;
	}

	/** Parse a declaration literal, optionally retaining a name for an enum field default. */
	public function literal_initializer(string $diagnostic, bool $allow_case = false, bool $allow_collection = false): ast_expression
	{
		$cursor = $this->cursor;
		$literal_start = $cursor->position();
		if (($cursor->is(token_kind::minus) || $cursor->is(token_kind::plus)) && $cursor->next_is(token_kind::integer)) {
			$cursor->take($cursor->is(token_kind::minus) ? token_kind::minus : token_kind::plus, 'sign');
			$cursor->take(token_kind::integer, 'integer literal');
			$initializer = new ast_integer_expression($literal_start, $cursor->position());
		}
		else {
			$initializer = $this->assignment_value();
		}
		if ($allow_collection && ($initializer instanceof ast_collection_expression || $initializer instanceof ast_keyed_collection_expression)) return $initializer;
		if (type_registry::literal_type($initializer) === null && !($allow_case && $initializer instanceof ast_name_expression
			&& !($initializer instanceof ast_qualified_data) && !($initializer instanceof ast_called_type_name))) {
			throw new diagnostic($cursor->tokens->source, $cursor->offset(), $diagnostic);
		}
		return $initializer;
	}

	/** Only the storage path is a write context. Indices and call arguments are reads. */
	private function check_write_receiver(ast_expression $target): void
	{
		if ($this->cursor->tokens->source->flavor !== flavor::php) return;
		while ($target instanceof ast_field_expression || $target instanceof ast_index_expression
			|| $target instanceof ast_qualified_data || ($target instanceof ast_call_expression && $target->receiver !== null)) {
			$target = $target->receiver;
		}
		if ($target instanceof ast_nullsafe_member) {
			throw new diagnostic($this->cursor->tokens->source, $this->cursor->offset(), 'Cannot write through the nullsafe operator (?->)');
		}
	}

	/** Parse the discarded write or update on an already selected property. */
	private function property_write(ast_storage_root $target, ?token_kind $terminator = token_kind::semicolon): ast_statement
	{
		$this->check_write_receiver($target);
		if ($this->cursor->is(token_kind::increment) || $this->cursor->is(token_kind::decrement)) {
			return $this->property_update($target->start, $target, $this->take_update_operator(), true, $terminator);
		}
		$operator = $this->compound_operator();
		if ($operator !== null) {
			return $this->property_compound($target, $operator, $terminator);
		}
		$this->cursor->take(token_kind::assign, '=');
		$value = $this->assignment_value();
		$end = $this->statement_end($terminator);
		return new ast_field_assignment($target, $value, $end);
	}

	/** Read a compound field write at a statement or grouped-expression boundary. */
	private function property_compound(ast_storage_root $target, binary_operator $operator, ?token_kind $terminator): ast_property_compound
	{
		$this->cursor->take($this->cursor->tokens->tokens[$this->cursor->position()]->kind, 'compound assignment');
		$value = $this->assignment_value();
		return new ast_property_compound($target, $value, $operator, $this->statement_end($terminator));
	}

	/** Parse ordered bracket entries, Python dictionary keys or PHP/JS brace property names. */
	private function collection_literal(bool $dictionary): ast_collection_literal
	{
		$c = $this->cursor;
		$open = $dictionary ? token_kind::lbrace : token_kind::lbracket;
		$close = $dictionary ? token_kind::rbrace : token_kind::rbracket;
		$separator = $dictionary ? token_kind::colon : token_kind::arrow;
		$start = $c->take($open, $open->label());
		$elements = [];
		$entries = [];
		while (!$c->is($close)) {
			if ($dictionary && $c->tokens->source->flavor !== flavor::python) {
				$at = $c->position();
				if ($c->is(token_kind::identifier) || $c->is(token_kind::keyword)) {
					$c->take($c->tokens->tokens[$at]->kind, 'property name');
					$element = new ast_property_name_string($at, $at + 1);
				} elseif ($c->is(token_kind::single_string) || $c->is(token_kind::double_string)) {
					$element = $this->atom();
					if (!($element instanceof ast_string_expression)) throw new diagnostic($c->tokens->source, $c->tokens->tokens[$at]->offset, 'Expected literal property name');
				} else throw new diagnostic($c->tokens->source, $c->offset(), 'Expected property name');
			} else $element = $this->value();
			if ($dictionary || $c->is($separator)) {
				if ($elements !== []) throw new diagnostic($c->tokens->source, $c->offset(), 'Cannot mix positional and keyed entries');
				$c->take($separator, $separator->label());
				$entries[] = new ast_keyed_entry($element, $this->value());
			} else {
				if ($entries !== []) throw new diagnostic($c->tokens->source, $c->offset(), 'Cannot mix keyed and positional entries');
				$elements[] = $element;
			}
			if (!$c->is(token_kind::comma)) break;
			$c->take(token_kind::comma, ',');
		}
		$end = $c->take($close, $close->label()) + 1;
		return $dictionary || $entries !== [] ? new ast_keyed_collection_expression($start, $end, $entries)
			: new ast_collection_expression($start, $end, $elements);
	}

	/** Parse a keyed write or append on a named local or field; preparation checks writability. */
	private function indexed_write(ast_expression $receiver, ?token_kind $terminator = token_kind::semicolon): ast_statement
	{
		$computed = $this->computed_member_start();
		if ($computed) {
			$index = $this->computed_member_key();
			$index_end = $this->cursor->position();
		} else {
			$this->cursor->take(token_kind::lbracket, '[');
			$index = $this->cursor->is(token_kind::rbracket) ? null : $this->value();
			$index_end = $this->cursor->take(token_kind::rbracket, ']') + 1;
		}
		$row = null;
		if ($index !== null && ($this->cursor->is(token_kind::lbracket) || $this->cursor->is(token_kind::member) || $this->cursor->is(token_kind::scope)
			|| $this->cursor->is(token_kind::lparen) || $this->cursor->is(token_kind::nullsafe_member) || $this->cursor->is(token_kind::dot))) {
			$row = $computed ? new ast_computed_member_read($receiver, $index, $index_end) : new ast_index_expression($receiver, $index, $index_end);
			if ($this->cursor->is(token_kind::lbracket) || $this->computed_member_start()) return $this->indexed_write($row, $terminator);
		}
		if ($terminator === token_kind::newline && ($index === null || (!$this->cursor->is(token_kind::assign)
			&& !$this->cursor->is(token_kind::dot) && !$this->cursor->is(token_kind::lparen)))) {
			throw new diagnostic($this->cursor->tokens->source, $this->cursor->offset(), 'Python indexed write requires one key and =');
		}
		if ($row !== null) {
			$field_target = $this->cursor->tokens->source->flavor !== flavor::python;
			$target = $this->postfix($row, field_target: $field_target);
			if ($field_target && ($this->cursor->is(token_kind::lbracket) || $this->computed_member_start())) return $this->indexed_write($target, $terminator);
			if ($target instanceof ast_field_expression && $terminator === token_kind::newline) {
				$this->cursor->take(token_kind::assign, '= after Python field');
				$value = $this->assignment_value();
				return new ast_field_assignment($target, $value, $this->statement_end($terminator));
			}
			if ($target instanceof ast_qualified_data || $target instanceof ast_field_expression) return $this->property_write($target, $terminator);
			return $this->call_statement($target, $terminator);
		}
		$this->check_write_receiver($receiver);
		if ($receiver instanceof ast_called_type_name) throw new diagnostic($this->cursor->tokens->source, $this->cursor->offset(), 'Indexed late-static property writes are deferred');
		if ($receiver instanceof ast_qualified_data) {
			throw new diagnostic($this->cursor->tokens->source, $this->cursor->offset(), 'Indexed expression-qualified static property writes are deferred');
		}
		$mutation = $this->indexed_mutation($receiver, $index, $index_end, $computed, $terminator);
		if ($mutation !== null) return $mutation;
		if (!($receiver instanceof ast_name_expression || $receiver instanceof ast_field_expression || $receiver instanceof ast_index_expression)) {
			throw new diagnostic($this->cursor->tokens->source, $this->cursor->offset(), 'Indexed assignment requires named or field storage');
		}
		return $this->index_store($receiver, $index, $terminator, $computed);
	}

	/** Consume a compound or postfix update after a subscript, leaving other continuations to the caller. */
	private function indexed_mutation(ast_expression $receiver, ?ast_expression $index, int $end /** uint32 */, bool $computed_member,
		?token_kind $terminator): ?ast_statement
	{
		$update = $this->cursor->is(token_kind::increment) || $this->cursor->is(token_kind::decrement);
		$operator = $this->compound_operator();
		if (!$update && $operator === null) return null;
		if ($index === null) {
			throw new diagnostic($this->cursor->tokens->source, $this->cursor->offset(), $update ? 'Indexed update requires a key' : 'Indexed compound requires a key');
		}
		$target = $computed_member ? new ast_computed_member_read($receiver, $index, $end) : new ast_index_expression($receiver, $index, $end);
		if ($update) {
			$direction = $this->take_update_operator();
			return new ast_index_update($target->start, $this->statement_end($terminator), $target, $direction, true);
		}
		$this->cursor->take($this->cursor->tokens->tokens[$this->cursor->position()]->kind, 'compound assignment');
		$value = $this->assignment_value();
		return new ast_index_compound($target, $value, $operator, $this->statement_end($terminator));
	}

	/** Finish a plain indexed store, retaining computed spelling for string-key admission. */
	private function index_store(ast_index_path $receiver, ?ast_expression $index,
		?token_kind $terminator, bool $computed): ast_statement
	{
		$this->cursor->take(token_kind::assign, '=');
		$value = $this->assignment_value();
		$end = $this->statement_end($terminator);
		if ($index === null) return new ast_append_statement($receiver, $value, $end);
		return $computed ? new ast_computed_member_assignment($receiver, $index, $value, $end)
			: new ast_index_assignment($receiver, $index, $value, $end);
	}

	/** Read the receiver of a paired Python loop without constructing an items call. */
	private function python_items_receiver(): ast_expression
	{
		$c = $this->cursor;
		$receiver = $this->postfix($this->atom(), false, stop_before_items: true);
		if (!$this->python_items_suffix_ahead()) {
			throw new diagnostic($c->tokens->source, $c->offset(), 'Python paired traversal requires terminal .items()');
		}
		$c->take(token_kind::dot, '.');
		$c->name(token_kind::identifier);
		$c->take(token_kind::lparen, '(');
		$c->take(token_kind::rparen, ')');
		return $receiver;
	}

	/** Recognize the contextual suffix only when it ends the loop header. */
	private function python_items_suffix_ahead(): bool
	{
		$c = $this->cursor;
		$at = $c->position();
		$tokens = $c->tokens->tokens;
		return $c->is(token_kind::dot) && $c->next_is(token_kind::identifier)
			&& $c->tokens->text_at($at + 1) === 'items'
			&& ($tokens[$at + 2]->kind ?? null) === token_kind::lparen
			&& ($tokens[$at + 3]->kind ?? null) === token_kind::rparen
			&& ($tokens[$at + 4]->kind ?? null) === token_kind::colon;
	}

	/** Admit generated core scalar literals and flavor-correct names without resolving declarations. */
	private function primary(bool $field_target = false, bool $argument_operand = false): ast_expression
	{
		return $this->postfix($this->atom($argument_operand), $field_target);
	}

	private function computed_member_start(): bool
	{
		return $this->cursor->tokens->source->flavor === flavor::php && $this->cursor->is(token_kind::member)
			&& $this->cursor->next_is(token_kind::lbrace);
	}

	/** Read the string-key expression shared by PHP computed reads and plain local stores. */
	private function computed_member_key(): ast_expression
	{
		$this->cursor->take(token_kind::member, '->');
		$this->cursor->take(token_kind::lbrace, '{');
		$key = $this->value();
		$this->cursor->take(token_kind::rbrace, '}');
		if ($this->cursor->is(token_kind::lparen)) {
			throw new diagnostic($this->cursor->tokens->source, $this->cursor->offset(), 'Computed member calls are not supported');
		}
		return $key;
	}

	/** Read the field or method after a consumed instance access operator. */
	private function instance_member(ast_expression $receiver): ast_member_site
	{
		$c = $this->cursor;
		$name = match (true) {
			$c->keyword('data'), $c->keyword('lock') => $c->name(token_kind::keyword),
			$c->next_is(token_kind::lparen) => $c->method_name(),
			$c->tokens->source->flavor === flavor::php && ($c->keyword('namespace') || $c->keyword('weak')) => $c->name(token_kind::keyword),
			default => $c->name(token_kind::identifier),
		};
		return ($c->is(token_kind::lparen) || $this->names->generic_call_follows($c->position()))
			? $this->call_arguments($receiver->start, $name, token_kind::member, $receiver)
			: new ast_field_expression($receiver, $name, $this->cursor->position());
	}

	/** Read one index on the selected receiver. */
	private function indexed_read(ast_expression $receiver): ast_index_expression
	{
		$this->cursor->take(token_kind::lbracket, '[');
		$index = $this->value();
		$end = $this->cursor->take(token_kind::rbracket, ']') + 1;
		return new ast_index_expression($receiver, $index, $end);
	}

	/** Continue member calls and indexing on the expression already parsed. */
	private function postfix(ast_expression $value, bool $field_target, bool $stop_before_items = false): ast_expression
	{
		while (true) {
			$flavor = $this->cursor->tokens->source->flavor;
			if ($this->cursor->is(token_kind::lparen)
				&& ($value instanceof ast_index_expression || ($flavor === flavor::php && $value instanceof ast_call_expression))) {
				$name = $value instanceof ast_index_expression ? 'indexed callable' : 'call result';
				$value = $this->call_arguments($value->start, $name, null, $value, call_qualifier::stored_value);
				continue;
			}
			if ($flavor === flavor::python && !$this->cursor->is(token_kind::dot) && !$this->cursor->is(token_kind::lbracket)) break;
			if ($this->cursor->is(token_kind::scope)) {
				$this->cursor->take(token_kind::scope, '::');
				$property = $flavor === flavor::php && $this->cursor->is(token_kind::variable);
				$name = !$property && $this->cursor->next_is(token_kind::lparen) ? $this->cursor->method_name()
					: $this->cursor->name($property ? token_kind::variable : token_kind::identifier);
				$value = !$property && $this->cursor->is(token_kind::lparen)
					? $this->call_arguments($value->start, $name, token_kind::scope, $value)
					: new ast_qualified_data($value, $name, $this->cursor->position(), $flavor === flavor::php && !$property);
				continue;
			}
			if ($this->cursor->is(token_kind::nullsafe_member)) {
				do {
					$this->cursor->take(token_kind::nullsafe_member, '?->');
					$guarded = $this->instance_member($value);
					$member = $guarded;
					while (true) {
						if ($this->computed_member_start() || ($this->cursor->is(token_kind::lbracket) && $this->cursor->next_is(token_kind::rbracket))) break;
						if ($this->cursor->is(token_kind::lbracket)) $member = $this->indexed_read($member);
						elseif ($this->cursor->is(token_kind::member)) {
							$this->cursor->take(token_kind::member, '->');
							$member = $this->instance_member($member);
						} else break;
					}
					if ($member instanceof ast_index_expression && $this->cursor->is(token_kind::lparen)) {
						$call = $this->call_arguments($member->start, 'indexed callable', null, $member, call_qualifier::stored_value);
						return new ast_nullsafe_member($call, $guarded);
					}
					$value = new ast_nullsafe_member($member, $guarded);
				} while ($this->cursor->is(token_kind::nullsafe_member));
				return $value;
			}
			if ($flavor !== flavor::js && $this->cursor->is(token_kind::member)) {
				if ($this->computed_member_start()) {
					if ($field_target && ($value instanceof ast_field_expression || $value instanceof ast_name_expression)) break;
					$key = $this->computed_member_key();
					$value = new ast_computed_member_read($value, $key, $this->cursor->position());
					continue;
				}
				$this->cursor->take(token_kind::member, '->');
				$value = $this->instance_member($value);
				continue;
			}
			if ($this->cursor->tokens->source->flavor !== flavor::php && $this->cursor->is(token_kind::dot)) {
				if ($stop_before_items && $this->python_items_suffix_ahead()) break;
				$this->cursor->take(token_kind::dot, '.');
				$name = $this->cursor->name($this->cursor->keyword('data') ? token_kind::keyword : token_kind::identifier);
				$value = ($flavor === flavor::js || $flavor === flavor::python) && !$this->cursor->is(token_kind::lparen)
					? new ast_field_expression($value, $name, $this->cursor->position())
					: $this->call_arguments($value->start, $name, token_kind::dot, $value);
				continue;
			}
			if ($field_target || !$this->cursor->is(token_kind::lbracket)) {
				break;
			}
			$value = $this->indexed_read($value);
		}
		return $value;
	}

	/** Consume the zero-argument ancestor qualifier and its named member. */
	private function python_super_member(): string
	{
		$c = $this->cursor;
		$c->take_keyword('super');
		$c->take(token_kind::lparen, '(');
		$c->take(token_kind::rparen, ') after super');
		$c->take(token_kind::dot, '. after super()');
		return $c->name(token_kind::identifier);
	}

	/** Recognize contextual member qualifiers according to flavor, separator and supported syntax. */
	private function member_qualifier(): ?call_qualifier
	{
		$c = $this->cursor;
		$scope = $c->next_is(token_kind::scope);
		$flavor = $c->tokens->source->flavor;
		if (!$scope && ($flavor !== flavor::js || !$c->next_is(token_kind::dot))) return null;
		$name = $c->tokens->text_at($c->position());
		if ($scope && $name === ($flavor === flavor::cpp ? 'Static' : 'static')) return call_qualifier::called_type;
		return match ($flavor) {
			flavor::php => match ($name) {
				'self' => call_qualifier::lexical_self, 'parent' => call_qualifier::lexical_parent, default => null,
			},
			flavor::cpp => match ($name) {
				'Self' => call_qualifier::lexical_self,
				'Parent' => ($c->tokens->tokens[$c->position() + 3]->kind ?? null) === token_kind::lparen ? call_qualifier::lexical_parent : null,
				default => null,
			},
			flavor::python => null,
			flavor::js => $scope ? null : match ($name) {
				'class' => call_qualifier::lexical_self, 'super' => call_qualifier::lexical_parent, default => null,
			},
		};
	}

	/** Self names the lexical owner. Parent and late-static member names are resolved during preparation. */
	private function qualified_member(call_qualifier $qualifier): ast_expression
	{
		$c = $this->cursor;
		$start = $c->position();
		$self = $qualifier === call_qualifier::lexical_self;
		if ($self && $this->declaring_type === null) throw new diagnostic($c->tokens->source, $c->offset(), 'Declaring-type qualifier requires a struct body or enum method body');
		$flavor = $c->tokens->source->flavor;
		$c->take($c->tokens->tokens[$start]->kind, 'type qualifier');
		$separator = $c->tokens->tokens[$c->position()]->kind;
		$c->take($separator, 'member separator');
		$variable = $flavor === flavor::php && $c->is(token_kind::variable);
		$name = match (true) {
			$variable => $c->name(token_kind::variable),
			$c->next_is(token_kind::lparen) => $c->method_name(),
			$self => $c->enum_case_name(),
			default => $c->name(token_kind::identifier),
		};
		if ($self) $name = $this->declaring_type . '::' . $name;
		if (!$variable && $c->is(token_kind::lparen)) return $this->call_arguments($start, $name, $self ? token_kind::scope : $separator, null, $qualifier);
		$constant = $flavor === flavor::php && !$variable;
		if ($qualifier === call_qualifier::called_type) return new ast_called_type_name($name, $start, $c->position(), constant_only: $constant);
		if (!$self) return new ast_ancestor_name($name, $start, $c->position(), constant_only: $constant);
		return new ast_name_expression($name, $start, $c->position(), constant_only: $constant);
	}

	/** A result-less C++ or JS arrow at a callback argument must remain distinguishable from a call before a match-arm separator. */
	private function lambda_start(bool $argument_operand): bool
	{
		$c = $this->cursor;
		if ($c->keyword('fn')) return true;
		if (!$c->is(token_kind::identifier) || !$c->next_is(token_kind::lparen)
			|| $c->tokens->text_at($c->position()) !== 'fn') return false;
		$depth = 1;
		$tokens = $c->tokens->tokens;
		for ($index = $c->position() + 2; isset($tokens[$index]); ++$index) {
			$kind = $tokens[$index]->kind;
			if ($kind === token_kind::lparen) ++$depth;
			elseif ($kind === token_kind::rparen && --$depth === 0) {
				$next = $tokens[$index + 1]->kind ?? null;
				return $next === token_kind::colon || ($argument_operand && $next === token_kind::arrow);
			}
		}
		return false;
	}

	/** Parse the parameters, return type and body of a closure. */
	private function lambda_expression(bool $block = false): ast_lambda_expression
	{
		$c = $this->cursor;
		$start = $c->take($c->tokens->tokens[$c->position()]->kind, 'fn');
		$reference = $c->tokens->source->flavor === flavor::php && $c->is(token_kind::ampersand);
		if ($reference) $c->take(token_kind::ampersand, '&');
		$parameters = $this->parameters(lambda: true);
		$captures = [];
		$receiver_capture = false;
		if ($block && $c->tokens->source->flavor === flavor::php && $c->keyword('use')) {
			$c->take_keyword('use');
			$c->take(token_kind::lparen, '( after use');
			while (true) {
				$mode = $this->parameter_mode();
				$at = $c->position();
				$name = $c->name(token_kind::variable);
				if ($name === 'this') {
					if ($mode === passing_mode::reference || $receiver_capture) {
						throw new diagnostic($c->tokens->source, $c->tokens->tokens[$at]->offset,
							$receiver_capture ? 'Duplicate closure capture: this' : 'The receiver cannot be captured with &$this');
					}
					$receiver_capture = true;
				} else {
					$captures[] = new ast_closure_capture($name, $at, by_reference: $mode === passing_mode::reference);
				}
				if (!$c->is(token_kind::comma)) break;
				$c->take(token_kind::comma, ',');
			}
			$c->take(token_kind::rparen, ') after captures');
		}
		$result = null;
		if ($c->is(token_kind::colon)) {
			$c->take(token_kind::colon, ': (lambda result type)');
			$result = $this->return_type();
		}
		if ($block) {
			$outer_scope = $this->lexical;
			$collector = new Body_Collection($this->required_root()->scope, $parameters);
			$outer_arrow = $this->arrow;
			foreach ($captures as $capture) {
				$collector->declare_local($capture);
				$outer_arrow?->read($capture->declaration_key(), $capture->start);
			}
			$this->arrow = null;
			try {
				$body = $this->lexical_block($this->grammar(), $collector, '{ before closure body', $collector);
				return new ast_lambda_expression($start, $parameters, $result, $body, $captures, $receiver_capture, $reference);
			} finally {
				$this->lexical = $outer_scope;
				$this->arrow = $outer_arrow;
			}
		}
		$c->take(token_kind::arrow, '=>');
		if ($c->tokens->source->flavor === flavor::php) {
			$outer_arrow = $this->arrow;
			$this->arrow = new Arrow_Captures($parameters, $outer_arrow, $this->lexical);
			try {
				$body = $this->value();
				return new ast_lambda_expression($start, $parameters, $result, $body, $this->arrow->captures(), returns_reference: $reference);
			} finally {
				$this->arrow = $outer_arrow;
			}
		}
		$outer = $this->lambda_names;
		$this->lambda_names = [];
		foreach ($parameters as $parameter) $this->lambda_names[$parameter->declaration_key()] = true;
		try {
			return new ast_lambda_expression($start, $parameters, $result, $this->value());
		} finally {
			$this->lambda_names = $outer;
		}
	}

	/** Braced and indented suites share await/timer syntax with their own terminator. */
	private function await_statement(token_kind $terminator): ast_statement
	{
		$c = $this->cursor;
		if ($c->next_is(token_kind::identifier) && $c->tokens->text_at($c->position() + 1) === 'async_sleep_ms') {
			$start = $c->position();
			$c->take_keyword('await');
			$c->take(token_kind::identifier, 'async_sleep_ms');
			$c->take(token_kind::lparen, '(');
			$duration = $this->value();
			$c->take(token_kind::rparen, ')');
			return new ast_delay_statement($start, $this->statement_end($terminator), $duration);
		}
		$value = $this->await_expression();
		return new ast_discard_statement($value, $this->statement_end($terminator));
	}

	/** Parse direct task consumption in either expression or statement position. */
	private function await_expression(): ast_await_expression
	{
		$c = $this->cursor;
		$start = $c->position();
		$c->take_keyword('await');
		$call = $this->call();
		if (!($call instanceof ast_call_expression)) throw new diagnostic($c->tokens->source, $c->offset(), 'Await requires a direct async call');
		return new ast_await_expression($start, $call);
	}

	/** Consume only host captures. Provider punctuation never enters the host expression grammar. */
	private function provider_expression(provider_syntax $syntax): ast_expression
	{
		$c = $this->cursor;
		$start = $c->position();
		$name = $c->name(token_kind::identifier);
		$c->take(token_kind::lbrace, '{');
		$arguments = [];
		while (!$c->is(token_kind::rbrace)) {
			$at = $c->position();
			$local = $c->name($c->tokens->source->flavor === flavor::php ? token_kind::variable : token_kind::identifier);
			$this->arrow?->read($local,$at);
			$arguments[] = new ast_name_expression($local,$at,$at + 1);
		}
		$c->take(token_kind::rbrace,'}');
		$call = new ast_provider_call($start,$c->position(),$name,$arguments,$syntax);
		return $syntax instanceof pipe_syntax && $syntax->property !== null ? new ast_field_expression($call,$syntax->property,$c->position()) : $call;
	}

	/** Contextual expression introducers. Ordinary names and calls keep their normal grammar. */
	private function keyword_block_start(): ?keyword_block
	{
		$c = $this->cursor;
		if (!$c->is(token_kind::identifier) || $c->tokens->source->flavor === flavor::python) return null;
		$kind = keyword_block::tryFrom($c->tokens->text_at($c->position()));
		if ($kind === null || $c->next_is(token_kind::lbrace)) return $kind;
		if (!$c->next_is(token_kind::lparen)) return null;
		// A settings list belongs to a block only when its closing parenthesis precedes a brace.
		$depth = 1;
		for ($i = $c->position() + 2; isset($c->tokens->tokens[$i]); ++$i) {
			$token = $c->tokens->tokens[$i]->kind;
			if ($token === token_kind::lparen) ++$depth;
			if ($token !== token_kind::rparen) continue;
			--$depth;
			if ($depth === 0) return ($c->tokens->tokens[$i + 1]->kind ?? null) === token_kind::lbrace ? $kind : null;
		}
		return null;
	}

	/** Only the introducer is shared. Each block parser owns its contents and builds its own expression. */
	private function keyword_block(keyword_block $kind): ast_expression
	{
		$start = $this->cursor->take(token_kind::identifier, $kind->value);
		return match ($kind) {
			keyword_block::parallel => $this->parallel_body($start),
		};
	}

	/** Read group settings and the ordered entries submitted together. */
	private function parallel_body(int $start /** uint32 */): ast_parallel_expression
	{
		$jobs = [];
		$c = $this->cursor;
		$workers = null;
		if ($c->is(token_kind::lparen)) {
			$c->take(token_kind::lparen, '(');
			if ($c->name(token_kind::identifier) !== 'workers') throw new diagnostic($c->tokens->source, $c->offset(), 'Expected group workers setting');
			$c->take(token_kind::colon, ': after workers');
			$workers = $this->value();
			$c->take(token_kind::rparen, ') after group workers');
		}
		$c->take(token_kind::lbrace, '{');
		while (!$c->is(token_kind::rbrace)) {
			if ($c->is(token_kind::identifier) && $c->tokens->text_at($c->position()) === 'job'
				&& $c->next_is(token_kind::lparen) && ($c->tokens->tokens[$c->position() + 3]->kind ?? null) === token_kind::colon) {
				$jobs[] = $this->inline_job();
				continue;
			}
			if (!$this->names->call_start()) throw new diagnostic($c->tokens->source,
				$c->offset(), 'Expected worker call or } in parallel block');
			$jobs[] = $this->call();
			$c->take(token_kind::semicolon, '; after parallel worker call');
		}
		$end = $c->take(token_kind::rbrace, '}') + 1;
		return new ast_parallel_expression($start, $end, $jobs, $workers);
	}

	/** Binding expressions belong to the caller; only their aliases enter the worker body. */
	private function inline_job(): ast_inline_job
	{
		$c = $this->cursor;
		$start = $c->take(token_kind::identifier, 'job');
		$c->take(token_kind::lparen, '(');
		$parameters = [];
		$inputs = [];
		$binding_kinds = [];
		$iteration = null;
		$outer_arrow = $this->arrow;
		do {
			if ($parameters !== []) $c->take(token_kind::comma, ',');
			$at = $c->position();
			$kind = $c->name(token_kind::identifier);
			if ($kind === 'workers') {
				if ($binding_kinds !== ['each'] || $inputs[0] instanceof ast_job_repetition)
					throw new diagnostic($c->tokens->source, $c->offset(), 'Job workers must appear once, immediately after each');
				$c->take(token_kind::colon, ': after workers');
				// The cap is evaluated outside the iteration scope, like the bound.
				$index_arrow = $this->arrow;
				$this->arrow = $outer_arrow;
				try {
					$workers = $this->value();
				} finally {
					$this->arrow = $index_arrow;
				}
				$inputs[0] = new ast_job_repetition($inputs[0], $workers);
				continue;
			}
			if (!in_array($kind, ['read', 'write', 'value', 'each'], true)) throw new diagnostic($c->tokens->source,
				$c->tokens->tokens[$at]->offset, 'Expected each, read, write or value in inline job');
			$binding_kinds[] = $kind;
			$c->take(token_kind::colon, ': after binding kind');
			$at = $c->position();
			$name = $c->binding_name($c->tokens->source->flavor === flavor::php ? token_kind::variable : token_kind::identifier);
			$parameters[] = new ast_parameter_declaration($name, null, count($parameters), $at, $c->position());
			if ($kind === 'each') {
				if (count($parameters) !== 1) throw new diagnostic($c->tokens->source, $c->offset(), 'each must be the first job clause');
				$iteration = $this->lexical->produced_binding($name, $at, false);
				if ($c->keyword('in')) $c->take_keyword('in');
				elseif ($c->name(token_kind::identifier) !== 'in') throw new diagnostic($c->tokens->source, $c->offset(), 'Expected in after each index');
				$zero = $c->take(token_kind::integer, '0 before ..<');
				if ($c->tokens->text_at($zero) !== '0') throw new diagnostic($c->tokens->source, $c->offset(), 'each ranges start at zero');
				$c->take(token_kind::dot, '..<');
				$c->take(token_kind::dot, '..<');
				$c->take(token_kind::less, '..<');
			} else $c->take(token_kind::assign, '= before binding expression');
			$inputs[] = $this->value();
			if ($kind === 'each' && $outer_arrow !== null) {
				// Supply the index locally while forwarding other capture requests to the enclosing arrow.
				$this->arrow = new Arrow_Captures([$parameters[0]], $outer_arrow, $this->lexical);
			}
		} while ($c->is(token_kind::comma));
		$this->arrow = $outer_arrow;
		$c->take(token_kind::rparen, ') after job bindings');
		$outer = $this->lexical;
		$arrow = $this->arrow;
		$names = $this->lambda_names;
		$this->arrow = null;
		$this->lambda_names = null;
		$collector = new Body_Collection($this->required_root()->scope, $parameters);
		try {
			$body = $this->lexical_block($this->grammar(), $collector, '{ before inline job body', $collector);
		} finally {
			$this->lexical = $outer;
			$this->arrow = $arrow;
			$this->lambda_names = $names;
		}
		return new ast_inline_job(new ast_lambda_expression($start, $parameters, null, $body), $inputs, $binding_kinds, $iteration);
	}

	/** Recognize output assignment without reserving ordinary calls to a function named take. */
	private function take_start(): bool
	{
		$c = $this->cursor;
		if ($c->tokens->source->flavor !== flavor::php) return false;
		$named = $c->keyword('take') && $c->next_is(token_kind::lparen);
		if (!$named && !($c->is(token_kind::lparen) && $c->next_is(token_kind::variable)
			&& ($c->tokens->tokens[$c->position() + 2]->kind ?? null) === token_kind::comma)) return false;
		$pos = $c->position() + ($named ? 2 : 1);
		while (($c->tokens->tokens[$pos]->kind ?? null) === token_kind::variable) {
			if (($c->tokens->tokens[++$pos]->kind ?? null) !== token_kind::comma) break;
			++$pos;
		}
		return ($c->tokens->tokens[$pos]->kind ?? null) === token_kind::rparen
			&& ($c->tokens->tokens[$pos + 1]->kind ?? null) === token_kind::assign;
	}

	/** Collect output slots in order and parse their single source expression. */
	private function take_expression(): ast_take_expression
	{
		$c = $this->cursor;
		$start = $c->position();
		if ($this->lexical === null || $this->arrow !== null) throw new diagnostic($c->tokens->source, $c->offset(), 'take outputs require a statement scope');
		if ($c->keyword('take')) $c->take_keyword('take');
		$c->take(token_kind::lparen, '(');
		$outputs = [];
		do {
			if ($outputs !== []) $c->take(token_kind::comma, ',');
			$at = $c->position();
			$name = $c->binding_name(token_kind::variable);
			if (isset($outputs[$name])) throw new diagnostic($c->tokens->source, $c->offset(), 'take requires distinct output slots');
			$outputs[$name] = $this->lexical->has_local($name) ? new ast_name_expression($name, $at, $at + 1)
				: $this->lexical->produced_binding($name, $at, true);
		} while ($c->is(token_kind::comma));
		$c->take(token_kind::rparen, ') after take outputs');
		$c->take(token_kind::assign, '= after take outputs');
		return new ast_take_expression($start, $this->value(), array_values($outputs));
	}

	/** Validate a literal require path and resolve it relative to the containing file. */
	private function file_call(): ast_file_call
	{
		$c = $this->cursor;
		$start = $c->position();
		$once = $c->name(token_kind::identifier) === 'require_once';
		$directory = $c->is(token_kind::identifier) && $c->tokens->text_at($c->position()) === '__DIR__';
		if ($directory) {
			$c->name(token_kind::identifier);
			$c->take(token_kind::dot, '. after __DIR__');
		}
		$literal = $c->take($c->is(token_kind::single_string) ? token_kind::single_string : token_kind::double_string, 'literal file path');
		$path = substr($c->tokens->text_at($literal), 1, -1);
		if ($path === '' || ($directory !== str_starts_with($path, '/')) || strpbrk($path, "\\$\0") !== false) {
			throw new diagnostic($c->tokens->source, $c->tokens->tokens[$literal]->offset, 'Expected a relative literal file path');
		}
		$parts = [];
		foreach (explode('/', dirname($c->tokens->source->path) . '/' . ltrim($path, '/')) as $part) {
			if ($part === '..' && $parts !== [] && end($parts) !== '..') array_pop($parts);
			elseif ($part !== '.' && $part !== '') $parts[] = $part;
		}
		$path = (str_starts_with($c->tokens->source->path, '/') ? '/' : '') . implode('/', $parts);
		$args = [];
		while ($c->is(token_kind::comma)) {
			$c->take(token_kind::comma, ',');
			$args[] = $this->value();
		}
		$call = new ast_file_call($start, $c->position(), $path, $once, $args);
		$root = $this->required_root();
		if ($once || !isset($root->file_calls[$path])) $root->file_calls[$path] = $call;
		return $call;
	}

	/** Recognize a file call and diagnose unsupported PHP directives in the same token lookup. */
	private function file_call_start(): bool
	{
		$c = $this->cursor;
		if ($c->tokens->source->flavor !== flavor::php || !$c->is(token_kind::identifier)) return false;
		$word = $c->tokens->text_at($c->position());
		if ($word === 'require' || $word === 'require_once') return true;
		$name = strtolower($word);
		if (in_array($name, ['include', 'include_once'], true)) {
			throw new diagnostic($c->tokens->source, $c->offset(), "$name is unsupported; select project sources in module.json");
		}
		if ($name === 'declare' && $c->next_is(token_kind::lparen)
			&& isset($c->tokens->tokens[$c->position() + 2]) && strtolower($c->tokens->text_at($c->position() + 2)) === 'strict_types') {
			throw new diagnostic($c->tokens->source, $c->offset(), 'Remove declare(strict_types); Simple C++ type checking is always enabled');
		}
		return false;
	}

	/** Parse one primary or prefix expression before postfix indexing. */
	private function atom(bool $argument_operand = false): ast_expression
	{
		$c = $this->cursor;
		if ($this->file_call_start()) return $this->file_call();
		if ($this->take_start()) return $this->take_expression();
		$position = $c->position();
		if ($this->provider_probe === $position) throw new provider_position_found();
		$provided = $c->tokens->expression_blocks[$position] ?? null;
		if ($provided !== null) return $this->provider_expression($provided);
		$block = $this->keyword_block_start();
		if ($block !== null) return $this->keyword_block($block);
		if ($c->keyword('await')) return $this->await_expression();
		if ($c->tokens->source->flavor === flavor::php && $c->keyword('function')) return $this->lambda_expression(true);
		if ($c->tokens->source->flavor !== flavor::python && $this->lambda_start($argument_operand)) return $this->lambda_expression();
		if ($c->keyword('throw')) return $this->throw_expression();
		if ($c->keyword('super') && $c->tokens->source->flavor === flavor::python) {
			$start = $c->position();
			$name = $this->python_super_member();
			if ($name === '__init__') throw new diagnostic($c->tokens->source, $c->tokens->tokens[$start]->offset, 'super().__init__ must start a derived constructor');
			return $this->call_arguments($start, $name, token_kind::dot, null, call_qualifier::lexical_parent);
		}
		$qualifier = $this->member_qualifier();
		if ($qualifier !== null) return $this->qualified_member($qualifier);
		if ($c->keyword('match')) {
			$start = $c->position();
			$c->take_keyword('match');
			$c->take(token_kind::lparen, '(');
			$subject = $this->value();
			$c->take(token_kind::rparen, ')');
			$c->take(token_kind::lbrace, '{');
			$arms = [];
			while (!$c->is(token_kind::rbrace)) {
				$arm_start = $c->position();
				$labels = [];
				if ($c->keyword('default')) $c->take_keyword('default');
				elseif (ast_match_expression::is_condition_subject($subject)) $labels[] = $this->value();
				else {
					$labels[] = $this->match_label();
					while ($c->is(token_kind::comma)) {
						$c->take(token_kind::comma, ',');
						$labels[] = $this->match_label();
					}
				}
				$c->take(token_kind::arrow, '=>');
				$result = $c->keyword('throw') ? $this->throw_expression() : $this->value();
				$arms[] = new ast_match_arm($labels, $result, $arm_start, $c->position());
				if (!$c->is(token_kind::comma)) break;
				$c->take(token_kind::comma, ',');
			}
			$c->take(token_kind::rbrace, '}');
			return new ast_match_expression($subject, $arms, $start, $c->position());
		}
		if ($this->cursor->keyword('new')) {
			$start = $this->cursor->position();
			$this->cursor->take_keyword('new');
			$at = $this->cursor->position();
			$called = $c->tokens->source->flavor === flavor::cpp ? 'Static' : 'static';
			if ($c->next_is(token_kind::lparen) && $c->tokens->text_at($at) === $called) {
				$c->take($c->tokens->tokens[$at]->kind, $called);
				$target = new ast_called_type_reference($at, $c->position(), $called);
			} else {
				$name = $this->names->path(true);
				$target = new ast_type_reference($at, $c->position(), $name);
			}
			if ($this->cursor->is(token_kind::lparen)) {
				$args = $this->arguments(allow_labels: true, allow_unpack: true);
				return new ast_new_expression($start, $this->cursor->position(), $target, $args->operands, $args->named_binding(), $args->unpacked);
			}
			if ($this->cursor->tokens->source->flavor !== flavor::php) $this->cursor->take(token_kind::lparen, '( after the constructed type');
			return new ast_new_expression($start, $this->cursor->position(), $target, [], null, false);
		}
		if ($this->cursor->keyword('object_cast')) {
			$start = $this->cursor->position();
			$this->cursor->take_keyword('object_cast');
			$this->cursor->take(token_kind::lparen, '(');
			$operand = $this->value();
			$this->cursor->take(token_kind::comma, ', before the target class marker');
			$at = $this->cursor->position();
			$path = $this->names->variable_path();
			if ($path->kind !== name_path_kind::type_marker) throw new diagnostic($this->cursor->tokens->source, $this->cursor->offset(), 'object_cast requires a class type marker');
			$target = new ast_type_reference($at, $this->cursor->position(), $path->name);
			$end = $this->cursor->take(token_kind::rparen, ')') + 1;
			return new ast_object_access_expression($start, $end, $operand, $target, false);
		}
		if ($this->cursor->keyword('weak') || $this->cursor->keyword('lock') || $this->cursor->keyword('move')) {
			$start = $this->cursor->position();
			$operation = $this->cursor->tokens->text_at($start);
			$this->cursor->take_keyword($operation);
			$this->cursor->take(token_kind::lparen, '(');
			$operand = $this->value();
			$end = $this->cursor->take(token_kind::rparen, ')') + 1;
			return new ast_ownership_expression($start, $end, $operand, $operation);
		}
		if (!$this->cursor->at_end() && in_array($query = $this->cursor->tokens->text_at($this->cursor->position()), ['isset', 'is_success'], true)) {
			$start = $this->cursor->position();
			$this->cursor->take($this->cursor->tokens->tokens[$start]->kind, $query);
			$this->cursor->take(token_kind::lparen, '(');
			$operand = $this->value();
			$this->cursor->take(token_kind::rparen, ')');
			return new ast_isset_expression($start, $this->cursor->position(), $operand, $query === 'is_success');
		}
		if ($this->cursor->is(token_kind::lbracket)) return $this->collection_literal(false);
		if ($this->cursor->is(token_kind::lbrace) && $this->cursor->tokens->source->flavor !== flavor::cpp) {
			return $this->collection_literal(true);
		}
		if ($this->cursor->is(token_kind::tilde) || (($this->cursor->is(token_kind::plus) || $this->cursor->is(token_kind::minus))
			&& !$this->cursor->next_is(token_kind::floating))) {
			$kind = $this->cursor->tokens->tokens[$this->cursor->position()]->kind;
			$start = $this->cursor->take($kind, 'unary sign');
			$operator = match ($kind) {
				token_kind::plus => unary_operator::positive,
				token_kind::minus => unary_operator::negative,
				token_kind::tilde => unary_operator::bit_not,
			};
			$operand = $this->value(binary_operator::power->precedence());
			// Keep the sign on a single integer token when its range must include the signed minimum.
			if ($kind !== token_kind::tilde && $operand instanceof ast_integer_expression
				&& $operand->start === $start + 1 && $operand->end === $start + 2 && $operand->end === $this->cursor->position()) {
				$digits = $this->cursor->tokens->text_at($operand->start);
				if ($this->integer_initializer || preg_match('/^0[xXoO]/', $digits) === 1
					|| ($kind === token_kind::minus && ltrim($digits, '0') === '9223372036854775808')) {
					return new ast_integer_expression($start, $operand->end);
				}
			}
			return new ast_unary_expression($start, $this->cursor->position(), $operator, $operand);
		}
		if ($this->cursor->is(token_kind::bang)) {
			$start = $this->cursor->take(token_kind::bang, '!');
			$operand = $this->value(binary_operator::power->precedence());
			return new ast_not_expression($start, $this->cursor->position(), $operand);
		}
		if ($this->cast_ahead()) {
			$start = $this->cursor->take(token_kind::lparen, '(');
			$type = $this->cursor->tokens->text_at($this->cursor->position());
			$type_start = $this->cursor->position();
			$this->cursor->take($this->cursor->tokens->tokens[$type_start]->kind, 'cast type');
			$type = new ast_type_reference($type_start, $this->cursor->position(), $type);
			$this->cursor->take(token_kind::rparen, ')');
			$operand = $c->is(token_kind::lbracket) ? $this->collection_literal(false) : $this->value(binary_operator::power->precedence());
			return new ast_cast_expression($start, $this->cursor->position(), $type, $operand);
		}
		if ($this->cursor->is(token_kind::lparen)) {
			$start = $c->take(token_kind::lparen, '(');
			$name_kind = $c->tokens->source->flavor === flavor::php ? token_kind::variable : token_kind::identifier;
			if ($c->tokens->source->flavor !== flavor::python && $c->is($name_kind) && $c->next_is(token_kind::assign)) {
				$at = $c->position();
				$target = new ast_name_expression($c->binding_name($name_kind), $at, $at + 1);
				$this->arrow?->read($target->name, $at);
				$c->take(token_kind::assign, '=');
				$rhs = $this->assignment_value();
				return new ast_condition_assignment($start, $c->take(token_kind::rparen, ') after assignment') + 1, $target, $rhs);
			}
			$python = $c->tokens->source->flavor === flavor::python;
			if ($python && $c->is(token_kind::rparen)) return new ast_tuple_expression($start, $c->take(token_kind::rparen, ')') + 1);
			$value = $this->value(argument_operand: $argument_operand, grouped: true);
			if (!$python && $value instanceof ast_index_expression
				&& $this->compound_operator() === binary_operator::coalesce) {
				$c->take($c->tokens->tokens[$c->position()]->kind, '??=');
				$fallback = $this->assignment_value();
				$end = $c->take(token_kind::rparen, ') after ??=') + 1;
				if (!$c->is(token_kind::increment) && !$c->is(token_kind::decrement)) {
					return new ast_condition_assignment($start, $end, $value, $fallback, binary_operator::coalesce);
				}
				$this->check_write_receiver($value);
				$write = new ast_index_compound($value, $fallback, binary_operator::coalesce, $end);
				$operator = $this->take_update_operator();
				return new ast_update_expression(new ast_index_update($start, $c->position(), $write, $operator, true));
			}
			if ($python && $c->is(token_kind::comma)) {
				$elements = [$value];
				while ($c->is(token_kind::comma)) {
					$c->take(token_kind::comma, ',');
					if ($c->is(token_kind::rparen)) break;
					$elements[] = $this->value();
				}
				return new ast_tuple_expression($start, $c->take(token_kind::rparen, ')') + 1, $elements);
			}
			$c->take(token_kind::rparen, ')');
			if ($c->tokens->source->flavor === flavor::php && $c->is(token_kind::lparen)) {
				if ($value instanceof ast_field_expression) return $this->call_arguments($start, $value->field, null, $value, call_qualifier::stored_value);
				if ($value instanceof ast_name_expression && $value->end === $value->start + 1
					&& $c->tokens->tokens[$value->start]->kind === token_kind::variable) {
					return $this->call_arguments($start, $value->name, null, null, call_qualifier::local);
				}
				$name = $value instanceof ast_name_expression ? $value->name : 'parenthesized expression';
				return $this->call_arguments($start, $name, null, $value, call_qualifier::stored_value);
			}
			return $value;
		}
		if (($this->declaring_type !== null || $this->arrow !== null) && !$this->cursor->at_end()) {
			$start = $this->cursor->position();
			$self = match ($c->tokens->source->flavor) {
				flavor::php => '$this',
				flavor::python => 'self',
				default => 'this',
			};
			if ($this->cursor->tokens->text_at($start) === $self) {
				$this->cursor->take($this->cursor->tokens->tokens[$start]->kind, $self);
				return new ast_this_expression($start, $start + 1);
			}
		}
		if ($c->tokens->source->flavor === flavor::js && $c->is(token_kind::identifier) && $c->next_is(token_kind::dot)) {
			$name = $c->tokens->text_at($c->position());
			if ($this->lambda_names === null ? $this->lexical?->has_local($name) : isset($this->lambda_names[$name])) {
				$start = $c->position();
				return new ast_name_expression($c->name(token_kind::identifier), $start, $start + 1);
			}
		}
		if ($this->names->call_start()) {
			return $this->call();
		}
		$start = $this->cursor->position();
		if ($this->cursor->is(token_kind::interpolated_string_start)) return Interpolation::php_expression_string($this, $this->arrow);
		if ($this->cursor->is(token_kind::single_string) || $this->cursor->is(token_kind::double_string)
			|| $this->cursor->is(token_kind::template_string)) {
			$kind = $this->cursor->tokens->tokens[$start]->kind;
			$this->cursor->take($kind, 'string literal');
			if ($kind === token_kind::template_string || ($kind === token_kind::double_string && $this->cursor->tokens->source->flavor === flavor::php)) {
				return Interpolation::parse($this->cursor->tokens, $start, $this->arrow);
			}
			return new ast_string_expression($start, $start + 1);
		}
		if (($this->cursor->is(token_kind::minus) || $this->cursor->is(token_kind::plus))
			&& $this->cursor->next_is(token_kind::floating)) {
			$this->cursor->take($this->cursor->is(token_kind::minus) ? token_kind::minus : token_kind::plus, 'sign');
		}
		if ($this->cursor->is(token_kind::floating)) {
			$this->cursor->take(token_kind::floating, 'floating literal');
			return new ast_float_expression($start, $this->cursor->position());
		}
		if ($this->cursor->is(token_kind::integer)) {
			$position = $this->cursor->take(token_kind::integer, 'integer');
			return new ast_integer_expression($position, $position + 1);
		}
		$start = $this->cursor->position();
		$word = $this->cursor->at_end() ? '' : $this->cursor->tokens->text_at($start);
		if ($this->cursor->tokens->source->flavor === flavor::python) {
			$word = match ($word) {
				'True' => 'true', 'False' => 'false', 'None' => 'null', 'true', 'false', 'null' => '', default => $word
			};
		}
		if (type_registry::literal($word) !== null) {
			$kind = $this->cursor->tokens->tokens[$start]->kind;
			$this->cursor->take($kind, 'scalar literal');
			return new ast_keyword_expression($word, $start, $start + 1);
		}
		$path = $this->names->variable_path(allow_selector: true);
		$name = $path->name;
		if ($path->kind === name_path_kind::selector) {
			return ast_field_selector::parse($c, $name, $start);
		}
		if ($path->kind === name_path_kind::type_marker) return new ast_type_marker($name, $start, $this->cursor->position());
		if ($this->arrow !== null && $c->tokens->tokens[$start]->kind === token_kind::variable) $this->arrow->read($name, $start);
		$member_syntax = ($this->cursor->tokens->source->flavor === flavor::js)
			&& (!str_starts_with($name, '\\')) && str_contains($name, '\\');
		return new ast_name_expression($name, $start, $this->cursor->position(), $member_syntax, $path->kind === name_path_kind::constant_name);
	}

	/** $start: token position. */
	public function declaration(int $start /** uint32 */, string $name, ?ast_type_reference $type_reference, ?token_kind $terminator = token_kind::semicolon): ast_local_declaration
	{
		if ($type_reference !== null && $this->cursor->is(token_kind::lparen)) {
			$at = $this->cursor->position();
			$args = $this->arguments(allow_labels: true, allow_unpack: true);
			if ($args->operands === []) throw new diagnostic($this->cursor->tokens->source, $this->cursor->offset(), 'Use a typed declaration without () for default initialization');
			$value = new ast_struct_default($at, $this->cursor->position(), $args->operands, $args->named_binding(), $args->unpacked);
			return new ast_local_declaration($start, $this->statement_end($terminator), $name, $type_reference, $value);
		}
		if ($type_reference !== null && ($this->cursor->is(token_kind::semicolon) || ($terminator === null && $this->cursor->is(token_kind::comma)))) {
			$at = $this->cursor->position();
			return new ast_local_declaration($start, $this->statement_end($terminator), $name, $type_reference, new ast_struct_default($at, $at));
		}
		$this->cursor->take(token_kind::assign, '=');
		if ($this->cursor->tokens->source->flavor === flavor::php && $this->cursor->is(token_kind::ampersand)) {
			if ($terminator !== token_kind::semicolon) {
				throw new diagnostic($this->cursor->tokens->source, $this->cursor->offset(), 'Local aliases require an ordinary statement block');
			}
			$this->cursor->take(token_kind::ampersand, '&');
			$target = $this->assignment_value();
			return new ast_local_alias($start, $this->statement_end($terminator), $name, $type_reference, $target);
		}
		$value = $this->assignment_value();
		$end = $this->statement_end($terminator);
		return new ast_local_declaration($start, $end, $name, $type_reference, $value);
	}

	/** Recognize expression-led calls and property targets before parsing their postfix operations. */
	private function expression_statement_start(): bool
	{
		$flavor = $this->cursor->tokens->source->flavor;
		$position = $this->cursor->position();
		return $this->provider_probe === $position || isset($this->cursor->tokens->expression_blocks[$position]) || $this->keyword_block_start() !== null || $this->names->call_start() || $this->cursor->is(token_kind::lparen) || ($this->cursor->is(token_kind::keyword)
				&& (in_array($this->cursor->tokens->text_at($this->cursor->position()), ['new', 'lock', 'object_cast', 'match'], true)
					|| ($this->cursor->next_is(token_kind::lparen) && $this->cursor->keyword('weak'))))
			|| ($flavor !== flavor::cpp && $this->cursor->is($flavor === flavor::php ? token_kind::variable : token_kind::identifier)
				&& $this->cursor->next_is(token_kind::scope))
			|| ($flavor === flavor::php && $this->cursor->is(token_kind::variable) && $this->cursor->next_is(token_kind::nullsafe_member))
			|| ($flavor === flavor::cpp && $this->cursor->is(token_kind::identifier) && $this->cursor->next_is(token_kind::dot));
	}

	/** Distinguish member writes from declarations and simple local updates. */
	private function property_statement_start(bool $prefix = false): bool
	{
		$flavor = $this->cursor->tokens->source->flavor;
		return ($this->cursor->is($flavor === flavor::php ? token_kind::variable : token_kind::identifier)
			&& $this->cursor->next_is($flavor === flavor::js ? token_kind::dot : token_kind::member))
			|| $this->member_qualifier() !== null || ($prefix
				? $this->cursor->next_is(token_kind::scope) || $this->cursor->next_is(token_kind::backslash)
					|| $this->cursor->is(token_kind::scope) || $this->cursor->is(token_kind::backslash)
				: $this->names->qualified_write());
	}

	private function take_update_operator(): update_operator
	{
		$kind = $this->cursor->is(token_kind::increment) ? token_kind::increment : token_kind::decrement;
		$this->cursor->take($kind, 'update operator');
		return $kind === token_kind::increment ? update_operator::increment : update_operator::decrement;
	}

	private function property_update(int $start /** uint32 */, ast_expression $target, update_operator $operator, bool $postfix,
		?token_kind $terminator = token_kind::semicolon): ast_property_update
	{
		if (!($target instanceof ast_field_expression) && !($target instanceof ast_name_expression)) {
			throw new diagnostic($this->cursor->tokens->source, $this->cursor->offset(), 'Expected writable property');
		}
		$end = $this->statement_end($terminator);
		return new ast_property_update($start, $end, $target, $operator, $postfix);
	}

	/** Recognize update syntax at discarded-value statement and header boundaries. */
	private function update_start(): bool
	{
		return $this->cursor->is(token_kind::increment) || $this->cursor->is(token_kind::decrement)
			|| $this->cursor->next_is(token_kind::increment) || $this->cursor->next_is(token_kind::decrement);
	}

	/** The caller distinguishes a value-producing update from a loop action when it owns the delimiter. */
	private function update_statement(?token_kind $terminator): ast_update_statement
	{
		$cursor = $this->cursor;
		$start = $cursor->position();
		$postfix = !$cursor->is(token_kind::increment) && !$cursor->is(token_kind::decrement);
		if (!$postfix) {
			$operator = $this->take_update_operator();
			if ($this->property_statement_start(true) || $this->expression_statement_start() || $cursor->next_is(token_kind::lbracket)) {
				$target = $this->primary();
				$this->check_write_receiver($target);
				if ($target instanceof ast_index_expression) {
					return new ast_index_update($start, $this->statement_end($terminator), $target, $operator, false);
				}
				return $this->property_update($start, $target, $operator, false, $terminator);
			}
		}
		$name = $cursor->name($cursor->tokens->source->flavor === flavor::php ? token_kind::variable : token_kind::identifier);
		if ($postfix) $operator = $this->take_update_operator();
		$end = $this->statement_end($terminator);
		return new ast_update_statement($start, $end, $name, $operator, $postfix);
	}

	/** Inspect only assignment spelling; the shared map does not authorize operand types. */
	public function compound_operator(): ?binary_operator
	{
		$kind = $this->cursor->tokens->tokens[$this->cursor->position()]->kind ?? null;
		if (($kind === token_kind::concat_assign) && ($this->cursor->tokens->source->flavor !== flavor::php)) {
			return null;
		}
		return $kind === null ? null : binary_operator::compound($kind);
	}

	/** Flat name lists have a statically known arity, including an explicit singleton with a trailing comma. */
	private function python_parallel_assignment(Body_Collection $collector): ast_block_statement
	{
		$c = $this->cursor;
		$targets = [];
		do {
			$at = $c->position();
			$name = $c->binding_name(token_kind::identifier);
			if (!$collector->has_local($name)) {
				throw new diagnostic($c->tokens->source, $c->tokens->tokens[$at]->offset, 'Parallel assignment requires an existing local: ' . $name);
			}
			$targets[] = new assignment_target($at, $name);
			if (!$c->is(token_kind::comma)) break;
			$c->take(token_kind::comma, ',');
		} while (!$c->is(token_kind::assign));
		$c->take(token_kind::assign, '=');
		$values = [$this->assignment_value()];
		if (!$c->is(token_kind::comma)) {
			throw new diagnostic($c->tokens->source, $c->offset(), 'Parallel assignment requires an explicit list of RHS expressions');
		}
		while ($c->is(token_kind::comma)) {
			$c->take(token_kind::comma, ',');
			if ($c->is(token_kind::newline)) break;
			$values[] = $this->assignment_value();
		}
		if (count($values) !== count($targets)) throw new diagnostic($c->tokens->source, $c->offset(), 'Parallel assignment target and value counts differ');
		return $this->python_assignment_block($collector, $targets, $values);
	}

	/** Snapshot expressions in source order before any write. A chain shares one snapshot across its targets.
	 * @param list<assignment_target> $targets
	 * @param ast_expression[] $values */
	private function python_assignment_block(Body_Collection $collector, array $targets /** list<assignment_target> */, array $values /** list<ast_expression> */): ast_block_statement
	{
		$end = $this->statement_end(token_kind::newline);
		$statements = [];
		foreach ($values as $i => $value) {
			$target = $targets[$i];
			$statements[] = new ast_assignment_snapshot($target->token, $value->end, $target->name, $value);
		}
		$single = count($values) === 1;
		foreach ($targets as $i => $target) {
			$position = $target->token;
			$snapshot = $statements[$single ? 0 : $i];
			$value = $snapshot->initializer;
			$read = new ast_name_expression($snapshot->short_name, $value->start, $value->end);
			$statements[] = new ast_assignment_statement($position, $end, $target->name, $read, assignment_intent::existing_binding);
		}
		$child = $collector->child();
		foreach ($statements as $i => $statement) $child->statement($statement, $i);
		return new ast_block_statement($child->block($targets[0]->token, $end, $statements));
	}

	/** Collect standalone chain targets before constructing the ordered writes for this flavor. */
	private function assignment_chain(Body_Collection $collector, token_kind $name_kind): ast_block_statement
	{
		$cursor = $this->cursor;
		$start = $cursor->position();
		$targets = [];
		while (true) {
			$position = $cursor->position();
			$name = $cursor->binding_name($name_kind);
			if (!$collector->has_local($name)) {
				throw new diagnostic($cursor->tokens->source, $cursor->tokens->tokens[$position]->offset, 'Chained assignment requires an existing local: ' . $cursor->tokens->text_at($position));
			}
			if (!$cursor->next_is($name_kind) || ($cursor->tokens->tokens[$cursor->position() + 2]->kind ?? null) !== token_kind::assign) break;
			$targets[] = new assignment_target($position, $name);
			$cursor->take(token_kind::assign, '=');
		}
		if ($cursor->tokens->source->flavor === flavor::python) {
			$targets[] = new assignment_target($position, $name);
			$cursor->take(token_kind::assign, '=');
			return $this->python_assignment_block($collector, $targets, [$this->assignment_value()]);
		}
		$write = $this->assignment($position, $name, assignment_intent::existing_binding);
		$end = $write->end;
		$writes = [$write];
		while ($targets !== []) {
			$outer = array_pop($targets);
			$read = new ast_name_expression($name, $position, $position + 1);
			$writes[] = new ast_assignment_statement($outer->token, $position + 1, $outer->name, $read, assignment_intent::existing_binding);
			$name = $outer->name;
			$position = $outer->token;
		}
		$child = $collector->child();
		foreach ($writes as $i => $statement) $child->statement($statement, $i);
		return new ast_block_statement($child->block($start, $end, $writes));
	}

	/** $start: token position. */
	public function assignment(int $start /** uint32 */, string $name, assignment_intent $intent,
		?token_kind $terminator = token_kind::semicolon): ast_assignment_statement
	{
		$operator = $this->compound_operator();
		$kind = $operator === null ? token_kind::assign : $this->cursor->tokens->tokens[$this->cursor->position()]->kind;
		$this->cursor->take($kind, 'assignment operator');
		$value = $this->assignment_value();
		$end = $this->statement_end($terminator);
		return new ast_assignment_statement($start, $end, $name, $value, $intent, $operator);
	}

	/** Header item spans exclude the separator; ordinary statement spans include their terminator. */
	private function statement_end(?token_kind $terminator): int /** uint32 */
	{
		return $terminator === null ? $this->cursor->position() : $this->cursor->take($terminator, $terminator->label()) + 1;
	}

	/** Classify an ambiguous prefix in this standalone parser. */
	private function probe_position(int $index): bool
	{
		$this->provider_probe = $index;
		try {
			$this->parse();
		}
		catch (provider_position_found) {
			return true;
		}
		catch (diagnostic|\OutOfRangeException) {
			// A partial declaration or other non-expression prefix ends at this brace.
		}
		return false;
	}

	/** STATIC METHODS */
	/** A fragment without an authored file starts with its own default selection. */
	private static function standalone(token_list $tokens, int $start /** uint32 */ = 0): Parser
	{
		return new Parser($tokens, availability: new type_availability(), start: $start);
	}

	/** Reparse the same token generation with the exact selection retained by its file. */
	public static function for_file(ast_file_node $file, int $start /** uint32 */ = 0): Parser
	{
		return new Parser($file->tokens, availability: $file->type_availability, start: $start);
	}

	/** Only ambiguous introducers need a prefix parse, e.g. a function return type before its body.
	 * @param token[] $tokens @param array<int,provider_syntax> $blocks
	 */
	public static function provider_position(source_file $source, array $tokens /** list<token> */, array $blocks /** array<int,provider_syntax> */, int $index, int $end): bool
	{
		$previous = $tokens[$index - 1] ?? null;
		if ($previous === null || in_array($previous->kind,[token_kind::assign,token_kind::lparen,token_kind::lbracket],true)
			|| ($previous->kind === token_kind::keyword && substr($source->content,$previous->offset,$previous->length) === 'return')) return true;
		$parser = self::standalone(new token_list($source,$tokens,$end,$blocks));
		return $parser->probe_position($index);
	}

	/** Shared recognition for expression parsing and the discarded statement lookahead. */
	private static function infix_operator(token_kind $kind, flavor $flavor): ?binary_operator
	{
		return match ($kind) {
			token_kind::coalesce => binary_operator::coalesce,
			token_kind::logical_and => binary_operator::logical_and,
			token_kind::logical_or => binary_operator::logical_or,
			token_kind::plus => binary_operator::add,
			token_kind::dot => $flavor === flavor::php ? binary_operator::concatenate : null,
			token_kind::minus => binary_operator::subtract,
			token_kind::star => binary_operator::multiply,
			token_kind::slash => $flavor === flavor::python ? binary_operator::true_divide : binary_operator::divide,
			token_kind::double_slash => binary_operator::floor_divide,
			token_kind::percent => $flavor === flavor::python ? binary_operator::floor_remainder : binary_operator::remainder,
			token_kind::ampersand => binary_operator::bit_and,
			token_kind::pipe => binary_operator::bit_or,
			token_kind::caret => binary_operator::bit_xor,
			token_kind::power => binary_operator::power,
			token_kind::spaceship => binary_operator::compare,
			token_kind::identical => binary_operator::identical,
			token_kind::not_identical => binary_operator::not_identical,
			default => self::comparison_operator($kind),
		};
	}

	/** Map a comparison token to its binary operator. */
	private static function comparison_operator(token_kind $kind): ?binary_operator
	{
		return match ($kind) {
			token_kind::equal => binary_operator::equal,
			token_kind::not_equal => binary_operator::not_equal,
			token_kind::less => binary_operator::less,
			token_kind::less_equal => binary_operator::less_equal,
			token_kind::greater => binary_operator::greater,
			token_kind::greater_equal => binary_operator::greater_equal,
			default => null,
		};
	}

	/** Reuse the consumer tokens and original trait token generations. @param array<string,array<string,ast_trait_declaration>> $bindings */
	public static function composed(ast_file_node $authored, array $bindings /** array<string,array<string,ast_trait_declaration>> */): ast_file_node
	{
		$parser = self::for_file($authored);
		$parser->trait_bindings = $bindings;
		$file = $parser->parse(isset($authored->declarations['file:' . $authored->source()->path]));
		// Preserve authored identities on a dependency-only rebuild, including traits in this consumer's file.
		$file->trait_context->retain_origins($authored);
		$file->trait_context->bindings = $bindings;
		return $file;
	}

	/** Parse one embedded JS fn(...) { ... } starting at its token index in the host source. */
	public static function js_function_fragment(token_list $tokens, int $start /** uint32 */): ast_lambda_expression
	{
		if ($tokens->source->flavor !== flavor::js) throw new \InvalidArgumentException('Expected JS tokens');
		$token = $tokens->tokens[$start] ?? throw new \OutOfRangeException('Fragment start outside token list');
		if ($tokens->text_at($start) !== 'fn') throw new diagnostic($tokens->source, $token->offset, 'Expected fn');
		$parser = self::standalone($tokens, $start);
		$root = $parser->create_root();
		$parser->root = $root;
		$function = $parser->lambda_expression(block: true);
		$function->attach($root);
		return $function;
	}

	/** Read a concrete signature without touching the foreign executable body. @param type_definition[] $arguments */
	public static function generic_instance(ast_function_declaration $origin, string $name,
		array $arguments /** list<type_definition> */): ast_function_declaration
	{
		$file = $origin->lexical_root();
		$parser = self::for_file($file, $origin->start);
		$parser->root = $file;
		$function = $parser->named_function_header(alias: $name);
		$function->attach($file);
		$function->bind_source_key($origin->dependency_source_key());
		$function->bind_generic_arguments($arguments);
		$function->bind_generic_origin($origin);
		return $function;
	}

	/** Read a concrete method header from the authored family's token inventory. */
	public static function generic_method_header(ast_record_declaration $record, ast_function_declaration $origin,
		?type_definition $element): ast_function_declaration
	{
		$file = $origin->root();
		$parser = self::for_file($file, $origin->start);
		$parser->root = $file;
		$name = $element === null ? null : ':generic_method:' . $origin->short_name . ':' . hash('sha256', $element->concrete_identity());
		$method = $parser->named_function_header(alias: $name, method: true);
		if ($element !== null) $method->bind_generic_arguments([$element]);
		$method->attach($record);
		$method->bind_generic_method_origin($origin);
		$method->bind_source_key($record->definition->dependency_source_key());
		return $method;
	}

	/** Materialize a generic instance's private executable subtree from the defining unit. */
	public static function generic_body(ast_function_declaration $function): void
	{
		$file = $function->lexical_root();
		$parser = self::for_file($file, $function->header_end);
		$parser->root = $file;
		$owner = $function->parent;
		$parser->callable_body($parser->grammar(), $function, $owner instanceof ast_record_declaration ? '\\' . $owner->name() : null,
			receiver_parameters: $owner instanceof ast_record_declaration ? ($owner->generic_origin?->generic_parameters ?? []) : []);
	}

	/** Parse only the demanded executable fragment, sharing the published signature and token inventory. */
	public static function instance_body(ast_function_declaration $method): ast_function_body
	{
		$file = $method->lexical_root();
		$parser = self::for_file($file, $method->body()->start);
		$parser->root = $file;
		return $parser->read_body($parser->grammar(), $method, '\\' . $method->parent->name(), false, signature_shared: true);
	}
}
