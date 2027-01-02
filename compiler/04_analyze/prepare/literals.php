<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Settle namespace literal declarations and global storage initialization before any executable body reads them.
 * Stage 3. Reuse destination conversion checks when preparing globals and typed constants.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::TYPES)]
#[Responsibilities(Responsibility::DECLARATIONS, Responsibility::CONVERSIONS)]
#[MigrationPending('M02')]
final class Literal_Declaration_Preparation
{
	/**
	 * All literal declarations are validated, including unused declarations; unchanged settled AST facts can be reused.
	 * Stage 3. Reuse destination conversion checks when preparing globals and typed constants.
	 */
	#[Migrated('M02')]
	#[Action('literal_declarations')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_VALUE)]
	public static function declarations(scope $symbols, Dependency_Watches $dependencies): void
	{
		$path = [];
		foreach ($symbols->declarations as $declaration)
		{
			if (!($declaration instanceof ast_literal_declaration) || $declaration->initializer === null || $declaration->type_ready()
				|| $declaration instanceof ast_enum_global_declaration
				|| ($declaration instanceof ast_global_declaration && $declaration->parent instanceof ast_record_declaration)
				|| ($declaration->initializer instanceof ast_collection_expression && !($declaration instanceof ast_member_table_constant)) || $declaration->initializer instanceof ast_keyed_collection_expression) {
				continue;
			}
			self::prepare($declaration, $symbols, $dependencies, $path);
		}
	}

	/** Resolve a namespace global's case after enum contracts have settled. */
	public static function enum_global(ast_enum_global_declaration $global, scope $symbols, Dependency_Watches $dependencies): void
	{
		$global->reset_preparation();
		$global->begin_evaluation($symbols, $dependencies);
		$initializer = $global->initializer;
		if (!Enum_Preparation::reference($initializer, $symbols, $global, $dependencies) || !$initializer->type_def()->permits_program_storage(static: false)) {
			throw new diagnostic($initializer->source(), $initializer->byte_start(), 'Global initializer requires an integer-backed enum case: ' . $initializer->name);
		}
		$type = $initializer->type_def();
		if ($global->type_reference !== null && Type_Resolution::storage($global->type_reference, $symbols, $global->namespace, $global, $dependencies) !== $type) {
			throw new diagnostic($initializer->source(), $initializer->byte_start(), 'Global initializer requires a case of ' . $global->type_reference->spelling());
		}
		$global->settle_case($type, $initializer->declaration()->initializer->constant());
	}

	/**
	 * Evaluate a literal declaration and record its resolved value.
	 * @param array<string,ast_computed_integer_constant> $path
	 */
	private static function prepare(ast_literal_declaration $declaration, scope $symbols, Dependency_Watches $dependencies, array &$path /** array<string,ast_computed_integer_constant> */): void
	{
		if ($declaration instanceof ast_member_table_constant) {
			self::member_table($declaration, $symbols, $dependencies);
			return;
		}
		if ($declaration instanceof ast_computed_integer_constant) {
			$key = $declaration->symbol_key();
			if (isset($path[$key])) {
				throw self::cycle($path, $key);
			}
			$path[$key] = $declaration;
			$retry = $declaration->begin_evaluation($symbols, $dependencies);
			try {
				self::operand($declaration->initializer, $declaration, $symbols, $dependencies, $path, $retry);
				$type = Type_Resolution::resolve($declaration->type_reference);
				$declaration->settle_type($type, $type->prepare_declaration_conversion($declaration->initializer, conversion_context::typed_destination));
			} finally {
				unset($path[$key]);
			}
			return;
		}
		$declaration->reset_preparation();
		type_registry::prepare_literal($declaration->initializer);
		$type = $declaration->type_reference === null ? $declaration->initializer->type_def()
			: Type_Resolution::resolve($declaration->type_reference);
		if ($type === null) {
			throw new diagnostic($declaration->source(), $declaration->byte_start(),
				'Unknown or unsupported ' . ($declaration instanceof ast_global_declaration ? 'global' : 'constant')
				. ' type: ' . $declaration->type_reference?->spelling());
		}
		if ($declaration instanceof ast_global_declaration) {
			if (!$type->permits_program_storage(static: false)) {
				throw new diagnostic($declaration->source(), $declaration->byte_start(), 'Unsupported namespace-global storage type: ' . $type->name);
			}
			if ($declaration->initializer instanceof ast_string_expression && Resolved_Value::payload($type) !== $declaration->initializer->type_def()) {
				throw new diagnostic($declaration->source(), $declaration->initializer->byte_start(), 'String literal global initializer requires string storage');
			}
			self::check_integer_storage_initializer($declaration, $type, $declaration->initializer);
		}
		$conversion = $type->prepare_declaration_conversion($declaration->initializer, $declaration->type_reference !== null ? conversion_context::typed_destination : conversion_context::inference);
		$declaration->settle_type($type, $conversion);
	}

	/** Optional integer storage uses the same literal boundary in namespace and record scopes. */
	public static function check_integer_storage_initializer(ast_global_declaration $declaration, type_definition $type, ast_expression $initializer): void
	{
		if ($type->scalar_kind() !== value_kind::integer || type_registry::required_module($type->name) === null) return;
		$place = $declaration->parent instanceof ast_record_declaration ? 'static property' : 'namespace global';
		if (!type_registry::is_numeric_scalar($type)) {
			throw new diagnostic($declaration->source(), $declaration->byte_start(), 'Unsupported integer type for ' . $place . ': ' . $type->name);
		}
		if (!($initializer instanceof ast_integer_expression)) {
			throw new diagnostic($declaration->source(), $initializer->byte_start(), 'Optional integer ' . $place . ' requires an integer literal');
		}
	}

	/** Resolve every entry against the declared nominal enum, including across source edits. */
	private static function member_table(ast_member_table_constant $declaration, scope $symbols, Dependency_Watches $dependencies): void
	{
		$declaration->begin_evaluation($symbols, $dependencies);
		$syntax = $declaration->type_reference->first_child;
		$bound = $syntax?->next_sibling;
		$list = $declaration->initializer;
		if (!($bound instanceof ast_extent_literal) || $bound->extent !== count($list->elements)) {
			throw new diagnostic($list->source(), $list->byte_start(), 'Constant table requires a literal extent matching its element count');
		}
		$element = $syntax->first_child === null ? type_registry::resolve($syntax->name) : null;
		if ($element?->scalar_kind() === value_kind::string) {
			foreach ($list->elements as $item) {
				if (!($item instanceof ast_string_expression)) throw new diagnostic($item->source(), $item->byte_start(), 'String table requires string literals');
				$item->reset_preparation();
				$element->prepare_literal($item);
			}
			$type = new constant_table_type($element, $bound->extent);
			$list->settle_collection($type);
			$declaration->settle_type($type);
			return;
		}
		$entry = $symbols->entry($syntax->lexical_root()->type_key($syntax->name));
		$dependencies->watch($entry, $declaration);
		$enum = $entry->declaration();
		if (!($enum instanceof ast_enum_declaration) || $syntax->first_child !== null) throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Enum table requires a nominal enum element');
		foreach ($list->elements as $item) {
			$item->reset_preparation();
			if ($item::class !== ast_name_expression::class || !Enum_Preparation::reference($item, $symbols, $declaration, $dependencies) || $item->type_def() !== $enum->definition) {
				throw new diagnostic($item->source(), $item->byte_start(), 'Expected a case of ' . $enum->name());
			}
		}
		$type = new constant_table_type($enum->definition, $bound->extent);
		$list->settle_collection($type);
		$declaration->settle_type($type);
	}

	/**
	 * Report the same cycle and location regardless of which dependent was prepared first.
	 * @param array<string,ast_computed_integer_constant> $path
	 */
	private static function cycle(array $path /** array<string,ast_computed_integer_constant> */, string $key): diagnostic
	{
		$cycle = array_keys($path);
		$cycle = array_slice($cycle, array_search($key, $cycle, true));
		$first = min($cycle);
		$offset = array_search($first, $cycle, true);
		$site = $path[$first];
		return new diagnostic($site->source(), $site->byte_start(), 'Cyclic integer constant dependency: '
			. implode(' -> ', [...array_slice($cycle, $offset), ...array_slice($cycle, 0, $offset), $first]));
	}

	/**
	 * Evaluate a constant operand and retain its declaration dependencies.
	 * @param array<string,ast_computed_integer_constant> $path
	 */
	private static function operand(ast_expression $expr, ast_computed_integer_constant $owner, scope $symbols,
		Dependency_Watches $dependencies, array &$path /** array<string,ast_computed_integer_constant> */, bool $retry): int /** int64 */
	{
		if ($retry) $expr->reset_preparation();
		$integer = type_registry::integer();
		$flavor = $expr->source()->flavor;
		if ($expr instanceof ast_integer_expression) {
			$integer->prepare_literal($expr);
			return $expr->constant();
		}
		if ($expr::class === ast_name_expression::class
			&& ($expr->constant_only || $flavor !== flavor::php)) {
			return self::reference($expr, $owner, $symbols, $dependencies, $path);
		}
		if ($expr instanceof ast_binary_expression) {
			$left = self::operand($expr->left, $owner, $symbols, $dependencies, $path, $retry);
			$right = self::operand($expr->right, $owner, $symbols, $dependencies, $path, $retry);
			if ($integer->calculation($expr->operator, $integer, $flavor) === $integer) {
				if ($expr->operator === binary_operator::divide || $expr->operator === binary_operator::remainder) {
					if ($right === 0) throw new diagnostic($expr->source(), $expr->byte_start(), 'Division by zero in integer constant');
					if ($left === PHP_INT_MIN && $right === -1) throw new diagnostic($expr->source(), $expr->byte_start(), 'Integer constant out of range');
				}
				$value = match ($expr->operator) {
					binary_operator::bit_and => $left & $right,
					binary_operator::bit_or => $left | $right,
					binary_operator::bit_xor => $left ^ $right,
					binary_operator::add => $left + $right,
					binary_operator::subtract => $left - $right,
					binary_operator::multiply => $left * $right,
					binary_operator::divide => intdiv($left, $right),
					binary_operator::remainder => $left % $right,
					default => null,
				};
				if (is_int($value)) {
					$expr->settle_binary($integer, $integer, folded: $value);
					return $value;
				}
				if ($value !== null) throw new diagnostic($expr->source(), $expr->byte_start(), 'Integer constant out of range');
			}
		}
		if ($expr instanceof ast_unary_expression && $expr->operator !== unary_operator::bit_not
			&& $integer->unary_result($expr->operator) === $integer) {
			$value = self::operand($expr->operand, $owner, $symbols, $dependencies, $path, $retry);
			if ($expr->operator === unary_operator::negative) {
				if ($value === PHP_INT_MIN) throw new diagnostic($expr->source(), $expr->byte_start(), 'Integer constant out of range');
				$value = -$value;
			}
			$expr->settle_unary($integer, $value);
			return $value;
		}
		throw new diagnostic($expr->source(), $expr->byte_start(), 'Unsupported integer constant expression');
	}

	/** Bind a PHP scalar member constant in a declaration initializer and watch its declaring symbol. */
	public static function bind_member_default(ast_expression $value, ast_node $context, scope $symbols, dependency_watcher $owner,
		?Dependency_Watches $dependencies): bool
	{
		if ($value::class !== ast_name_expression::class || $value->source()->flavor !== flavor::php
			|| !$value->constant_only || !str_contains($value->name, '::')) return false;
		$entry = self::member_constant($value, $context, $symbols, $owner, $dependencies);
		if ($entry->declaration() instanceof ast_member_table_constant) {
			throw new diagnostic($value->source(), $value->byte_start(), 'Declaration default requires a scalar member constant');
		}
		$value->settle_constant($entry);
		return true;
	}

	/** Resolve a member constant for either an initializer or a parameter default. */
	public static function member_constant(ast_name_expression $expr, ast_node $context, scope $symbols, dependency_watcher $owner,
		?Dependency_Watches $dependencies): symbol_entry
	{
		[$qualifier, $name] = explode('::', $expr->name, 2);
		$type = $symbols->entry($expr->lexical_root()->type_key($qualifier));
		$dependencies?->watch($type, $owner);
		$record = $type->declaration();
		if (!($record instanceof ast_record_declaration)) throw new diagnostic($expr->source(), $expr->byte_start(), 'Unknown constant owner: ' . $qualifier);
		$visited = [];
		do {
			$entry = $symbols->entry('const:' . $record->name() . '::' . $name);
			$dependencies?->watch($entry, $owner);
			if ($entry->declaration() !== null) break;
			$record = self::constant_base($record, $symbols, $dependencies, $owner, $visited);
		} while ($record !== null);
		$target = $entry->declaration();
		if (!($target instanceof ast_constant_declaration)) throw new diagnostic($expr->source(), $expr->byte_start(), 'Unknown member constant: ' . $expr->name);
		if ($target->visibility !== member_visibility::public && $context !== $target->parent) {
			$visited = [];
			while ($target->visibility === member_visibility::protected && $context instanceof ast_record_declaration && $context !== $target->parent) {
				$context = self::constant_base($context, $symbols, $dependencies, $owner, $visited);
			}
			if ($context !== $target->parent) throw new diagnostic($expr->source(), $expr->byte_start(), 'Constant is inaccessible: ' . $expr->name);
		}
		return $entry;
	}

	/**
	 * Resolve a written base before layout publication, observing each cross-file edge.
	 *
	 * @param bool[] $visited
	 */
	private static function constant_base(ast_record_declaration $record, scope $symbols, ?Dependency_Watches $dependencies,
		dependency_watcher $owner, array &$visited /** array<string,bool> */): ?ast_record_declaration
	{
		$base = $record->base_reference;
		if ($base === null || isset($visited[$record->name()])) return null;
		$visited[$record->name()] = true;
		$entry = $symbols->entry($base->lexical_root()->type_key($base->name));
		$dependencies?->watch($entry, $owner);
		$parent = $entry->declaration();
		return $parent instanceof ast_record_declaration ? $parent : null;
	}

	/**
	 * Resolve a constant reference and evaluate its declaration.
	 * @param array<string,ast_computed_integer_constant> $path
	 */
	private static function reference(ast_name_expression $expr, ast_computed_integer_constant $owner, scope $symbols,
		Dependency_Watches $dependencies, array &$path /** array<string,ast_computed_integer_constant> */): int /** int64 */
	{
		$file = $owner->lexical_root();
		$member = str_contains($expr->name, '::');
		if ($member && $expr->source()->flavor !== flavor::php) throw new diagnostic($expr->source(), $expr->byte_start(), 'Unsupported integer constant expression');
		if (!$expr->constant_only) {
			$storage = $symbols->entry('var:' . Source_Names::resolve($expr->name, $owner->namespace));
			$dependencies->watch($storage, $owner);
			if ($storage->declaration() !== null) {
				throw new diagnostic($expr->source(), $expr->byte_start(), 'Integer constant cannot read global storage');
			}
		}
		if ($member) {
			$entry = self::member_constant($expr, $owner->parent, $symbols, $owner, $dependencies);
		} else {
			$entry = $symbols->entry($file->constant_key($expr->name));
		}
		$dependencies->watch($entry, $owner);
		$target = $entry->declaration();
		if (!$member && $target === null) {
			$runtime = $file->type_availability->runtime_constant($file->runtime_constant_key($expr->name), $expr->source()->flavor);
			if ($runtime !== null) {
				$expr->settle_runtime_constant($runtime);
				return $runtime->value;
			}
		}
		if (!($target instanceof ast_constant_declaration) || $member !== ($target->parent instanceof ast_record_declaration)) {
			throw new diagnostic($expr->source(), $expr->byte_start(), ($member ? 'Unknown member integer constant: ' : 'Unknown namespace integer constant: ') . $expr->name);
		}

		if (!$target->type_ready()) self::prepare($target, $symbols, $dependencies, $path);
		if (($member ? $target->type_def()->scalar_kind() !== value_kind::integer : !$target->type_def()->signed_word_scalar())
			|| !is_int($target->constant())) {
			throw new diagnostic($expr->source(), $expr->byte_start(), 'Integer constant operand required: ' . $expr->name);
		}
		$expr->settle_constant($entry);
		return $expr->constant();
	}
}
