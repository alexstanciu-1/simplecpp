<?php

declare(strict_types=1);

namespace scpp\compiler;

/**
 * Inventory direct source-type dependencies without loading the compiler or executing templates.
 * Each occurrence retains its one-based line, enclosing declaration, rule and normalized reference.
 *
 * @return array[]
 */
function type_dependency_sites(string $source): array /** list<array{uint64,string,string,string}> */
{
	return (new Type_Dependency_Scan())->scan($source);
}

/** Walk significant PHP tokens, including incomplete generator fragments, in source order. */
final class Type_Dependency_Scan
{
	/** PROPERTIES */
	/** @var \PhpToken[] Owned significant tokens for this input. */
	private array $tokens /** list<\PhpToken> */ = [];

	/** @var string[] Class or function import by local spelling. */
	private array $aliases /** array<string,string> */ = [];

	/** @var array[] Occurrences in lexical order. */
	private array $sites /** list<array{uint64,string,string,string}> */ = [];

	/** METHODS */
	/**
	 * Track enclosing declarations and dispatch subjects while walking one input.
	 *
	 * @return array[]
	 */
	public function scan(string $source, ?\Closure $classify = null): array /** list<array{uint64,string,string,string}> */
	{
		$this->tokens = [];
		$this->aliases = [];
		$this->sites = [];
		if (!str_starts_with(ltrim($source), '<?')) $source = '<?php ' . $source;
		foreach (\PhpToken::tokenize($source) as $token) {
			if (!$token->isIgnorable()) $this->tokens[] = $token;
		}

		$scope = '<file>';
		$parents = [];
		$pending = null;
		$contexts = [];
		for ($i = 0; isset($this->tokens[$i]); ++$i) {
			$token = $this->tokens[$i];
			$text = $token->text;
			$next = $this->tokens[$i + 1] ?? null;
			$previous = $this->tokens[$i - 1] ?? null;
			if ($token->id === T_NAMESPACE) $this->aliases = [];
			if (($token->id === T_USE) && ($scope === '<file>') && ($next?->text !== '(')) {
				$i = $this->imports($i + 1, $classify === null);
				continue;
			}
			if ($token->is([T_CLASS, T_INTERFACE, T_TRAIT, T_ENUM, T_FUNCTION]) && ($previous?->id !== T_DOUBLE_COLON)) {
				$name = $this->tokens[$i + ($next?->text === '&' ? 2 : 1)] ?? null;
				if (($name?->text === '@') && (($this->tokens[$i + 3]->text ?? '') === '@')) {
					$pending = $scope;
					$scope = '@' . $this->tokens[$i + 2]->text . '@';
					$i += 3;
					continue;
				}
				if ($name?->id === T_STRING) {
					$pending = $scope;
					$scope = ($token->id === T_FUNCTION && $scope !== '<file>' ? $scope . '::' : '') . $name->text;
					continue;
				}
			}
			if ($token->is([ord('{'), T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES])) {
				$parents[] = $pending ?? $scope;
				$pending = null;
			}
			elseif ($token->id === ord('}')) {
				$scope = array_pop($parents) ?? '<file>';
			}
			elseif (($token->id === ord(';')) && ($pending !== null)) {
				$scope = $pending;
				$pending = null;
			}

			if ($classify !== null) {
				if ($token->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE])) {
					$name = $this->aliases[strtolower($text)] ?? self::basename($text);
					$rule = $classify($name, $previous, $next);
					if ($rule !== null) $this->sites[] = [$token->line, $scope, $rule, $name];
				}
				continue;
			}
			if ($token->is([ord('('), ord('['), ord('{'), T_CURLY_OPEN, T_DOLLAR_OPEN_CURLY_BRACES, T_ATTRIBUTE])) {
				$contexts[] = $this->dispatch($i, end($contexts) ?: '');
			}
			elseif ($token->is([ord(')'), ord(']'), ord('}')])) {
				array_pop($contexts);
			}
			elseif ($token->id === T_CONSTANT_ENCAPSED_STRING) {
				$this->name_site($i, $scope, end($contexts) ?: '');
			}
			elseif ($token->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED, T_NAME_RELATIVE])) {
				$this->reference($i, $scope);
			}
		}
		return $this->sites;
	}

	/** Consume a single, comma-separated or grouped import, retaining aliases for later uses. */
	private function imports(int $i /** uint32 */, bool $record): int /** uint32 */
	{
		for (; isset($this->tokens[$i]); ++$i) {
			$token = $this->tokens[$i];
			if ($token->text === ';') break;
			$next = $this->tokens[$i + 1] ?? null;
			if (!$token->is([T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED]) || $next?->id === T_NS_SEPARATOR) continue;
			$name = self::basename($token->text);
			$alias = $name;
			if (($next?->id === T_AS) && isset($this->tokens[$i + 2])) {
				$alias = strtolower($this->tokens[$i + 2]->text);
				$i += 2;
			}
			$this->aliases[$alias] = $name;
			if ($record && (self::concrete($name) || self::predicate($name))) $this->sites[] = [$token->line, '<file>', 'import', $name];
		}
		return $i;
	}

	/** Classify references by their PHP syntax so method and variable names cannot masquerade as classes. */
	private function reference(int $i /** uint32 */, string $scope): void
	{
		$token = $this->tokens[$i];
		$previous = $this->tokens[$i - 1] ?? null;
		$next = $this->tokens[$i + 1] ?? null;
		$name = $this->aliases[strtolower($token->text)] ?? self::basename($token->text);
		if (($next?->text === '(') && ($previous?->id !== T_FUNCTION) && (self::predicate($name)
			|| ($previous?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON])
				&& in_array($name, ['is_string', 'is_int', 'is_integer', 'is_bool', 'is_float', 'is_null'], true)))) {
			$this->sites[] = [$token->line, $scope, 'predicate', $name];
			return;
		}
		if ($previous?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_CLASS, T_TRAIT, T_INTERFACE, T_ENUM])) return;
		if (($name === 'type_registry') && ($next?->id === T_DOUBLE_COLON)) {
			$member = strtolower($this->tokens[$i + 2]->text ?? '');
			$argument = $this->tokens[$i + 4] ?? null;
			if (in_array($member, ['resolve', 'specialize', 'lookup', 'role', 'by_role', 'resolve_role'], true)
				&& $argument?->id === T_CONSTANT_ENCAPSED_STRING) {
				$member .= '(' . substr($argument->text, 1, -1) . ')';
			}
			elseif (!preg_match('/^(integer|floating|string|boolean|bool|exception|void|never|null|mixed|dynamic|mt_join_result|\w*role\w*|string_provider|standard_collections)$/D', $member)) {
				return;
			}
			$this->sites[] = [$token->line, $scope, 'registry', $name . '::' . $member];
			return;
		}
		if (!self::concrete($name)) return;
		if ($next?->id === T_DOUBLE_COLON) {
			$rule = ($this->tokens[$i + 3]->text ?? '') === '(' ? 'static-call' : 'class-constant';
			$name .= '::' . strtolower($this->tokens[$i + 2]->text ?? '');
		}
		elseif ($previous?->id === T_INSTANCEOF) {
			$rule = 'instanceof';
		}
		elseif ($previous?->id === T_NEW) {
			$rule = 'new';
		}
		elseif ($next?->is([T_VARIABLE, T_ELLIPSIS, '|', '&']) || $previous?->is([':', '?', '|', '&', T_EXTENDS, T_IMPLEMENTS])) {
			$rule = 'hint';
		}
		else {
			return;
		}
		$this->sites[] = [$token->line, $scope, $rule, $name];
	}

	private function selector_start(int $i /** uint32 */): string
	{
		while (($this->tokens[$i + 1] ?? null)?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR])) $i += 2;
		return $this->selector($i);
	}

	/** Identify a type-name selector independently of any strings in its result expressions. */
	private function selector(int $i /** int64 */): string
	{
		$subject = strtolower($this->tokens[$i]->text ?? '');
		if (($subject === 'name') && ($this->tokens[$i - 1] ?? null)?->is([T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR])) {
			$subject = strtolower($this->tokens[$i - 2]->text ?? '');
			return str_contains($subject, 'type') ? 'type' : 'name';
		}
		if (preg_match('/(^|[$_])(type|types|family|element|payload|scalar|source_type|type_name|type_key|type_id)$/D', $subject)) return 'type';
		return in_array($subject, ['$name', '$identity', '$spelling', '$kind'], true) ? 'name' : '';
	}

	/** Propagate the selector only into the corresponding case labels or membership list. */
	private function dispatch(int $i /** uint32 */, string $context): string
	{
		$previous = $this->tokens[$i - 1] ?? null;
		if (($this->tokens[$i]->text === '(') && (self::basename($previous?->text ?? '') === 'in_array')) {
			return 'in_array:' . $this->selector_start($i + 1);
		}
		if (str_starts_with($context, 'in_array:') && (($this->tokens[$i]->text === '[') || ($previous?->id === T_ARRAY))) return $context;
		if (($this->tokens[$i]->text !== '{') || ($previous?->text !== ')')) return '';
		$depth = 1;
		for ($j = $i - 2; $j >= 0; --$j) {
			$text = $this->tokens[$j]->text;
			if ($text === ')') ++$depth;
			if (($text === '(') && (--$depth === 0)) {
				$keyword = $this->tokens[$j - 1] ?? null;
				if (!$keyword?->is([T_SWITCH, T_MATCH])) return '';
				return strtolower($keyword->text) . ':' . $this->selector($i - 2);
			}
		}
		return '';
	}

	/** Record source spellings in comparisons and dispatch labels, excluding unrelated string literals. */
	private function name_site(int $i /** uint32 */, string $scope, string $context): void
	{
		$token = $this->tokens[$i];
		$previous = $this->tokens[$i - 1] ?? null;
		$next = $this->tokens[$i + 1] ?? null;
		$comparisons = [T_IS_EQUAL, T_IS_IDENTICAL, T_IS_NOT_EQUAL, T_IS_NOT_IDENTICAL];
		$selector = '';
		if ($previous?->is($comparisons)) {
			$selector = $this->selector($i - 2);
		}
		elseif ($next?->is($comparisons)) {
			$selector = $this->selector_start($i + 2);
		}
		elseif (($previous?->id === T_CASE && str_starts_with($context, 'switch:'))
			|| ($next?->is([',', T_DOUBLE_ARROW]) && $previous?->is(['{', ',']) && str_starts_with($context, 'match:'))
			|| str_starts_with($context, 'in_array:')) {
			$selector = explode(':', $context)[1];
		}
		if ($selector === '') return;
		$value = substr($token->text, 1, -1);
		if (in_array($value, ['', 'cpp', 'c++', 'php', 'js', 'python', 'default'], true)) return;
		if ($selector === 'name' && !preg_match('/^(u?int\d*|float\d*|double|bool|boolean|string|mixed|dynamic|void|never|null|exception|vector|hash|buffer|result(_or_\w+)?|nullable|array|json_\w+|mysqli_\w+)(<.*>)?$/Di', $value)) return;
		$this->sites[] = [$token->line, $scope, 'name', $value];
	}

	/** STATIC METHODS */
	private static function basename(string $text): string
	{
		$parts = explode('\\', strtolower($text));
		return end($parts);
	}

	/** Recognize generated identities, family bases and handwritten implementations with other naming conventions. */
	private static function concrete(string $name): bool
	{
		if (str_starts_with($name, 'type_')) {
			return !in_array($name, ['type_definition', 'type_registry', 'type_resolution', 'type_availability', 'type_dependency_scan'], true);
		}
		return str_ends_with($name, '_type_definition') || in_array($name, [
			'library_collection', 'record_handle_definition', 'dense_storage_type', 'application_optional_type',
			'published_collection_optional', 'nullable_owner_collection_type', 'position_index_type',
			'segment_type', 'weak_hash_type', 'weak_key_map_type', 'callback_view_type',
			'owned_callable_type', 'fixed_array_type', 'constant_table_type',
		], true);
	}

	private static function predicate(string $name): bool
	{
		return preg_match('/^is_(vector|hash|buffer|nullable|result|mixed|dynamic|boxed|int\d+|uint\d+|float\d+)(_|$)/D', $name) === 1;
	}
}
