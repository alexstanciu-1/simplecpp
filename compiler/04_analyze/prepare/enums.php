<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * One declaration-local pass validates literal cases; temporary value membership is discarded afterwards.
 * Stage 3. Publish enum identities before ordinary and generic case references resolve.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::TYPES)]
#[Responsibilities(Responsibility::DECLARATIONS, Responsibility::TYPES)]
#[MigrationPending('M02')]
final class Enum_Preparation
{
	/**
	 * Validate values once and select the smallest representation covering both extrema.
	 * Stage 3. Publish enum identities before ordinary and generic case references resolve.
	 */
	#[Action('enum_declaration')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_TYPE)]
	public static function declaration(ast_enum_declaration $enum, scope $symbols, Dependency_Watches $dependencies): void
	{
		if ($enum->definition->prepared()) return;
		if ($enum instanceof ast_dependent_enum) $enum->begin_evaluation($symbols, $dependencies);
		$written = $enum->backing;
		$backing = $written === null ? type_registry::integer() : Type_Resolution::resolve($written);
		$text = $backing?->scalar_kind() === value_kind::string;
		if (!$text && !$backing?->integer_fits_int64()) {
			throw new diagnostic($enum->source(), $enum->byte_start(), 'Enum backing requires an available integer type or string');
		}
		if ($enum->cases === []) throw new diagnostic($enum->source(), $enum->byte_start(), 'Enum requires at least one case');
		$seen = [];
		$minimum = PHP_INT_MAX;
		$maximum = PHP_INT_MIN;
		foreach ($enum->cases as $case) {
			if ($case->duplicate_element() !== null) {
				throw new diagnostic($case->source(), $case->duplicate_element()->byte_start(), 'Duplicate enum case: ' . $case->short_name);
			}
			$case->initializer->reset_preparation();
			if ($text) {
				if (!($case->initializer instanceof ast_string_expression)) {
					throw new diagnostic($case->source(), $case->byte_start(), 'String-backed enum requires string literals');
				}
				$backing->prepare_literal($case->initializer);
				$key = "\0" . $case->initializer->bytes();
				$value = count($seen);
			} else {
				if ($case->initializer instanceof ast_integer_expression) {
					type_registry::integer()->prepare_literal($case->initializer);
				} elseif ($case->initializer instanceof ast_name_expression && $enum instanceof ast_dependent_enum) {
					$entry = Literal_Declaration_Preparation::member_constant($case->initializer, $enum, $symbols, $enum, $dependencies);
					$case->initializer->settle_constant($entry);
					if ($case->initializer->type_def()->scalar_kind() !== value_kind::integer || !is_int($case->initializer->constant())) {
						throw new diagnostic($case->source(), $case->byte_start(), 'Integer-backed enum requires an integer constant');
					}
				} else {
					throw new diagnostic($case->source(), $case->byte_start(), 'Integer-backed enum requires integer literals');
				}
				$value = $case->initializer->constant();
				if ($value < $backing::MINIMUM || $value > $backing::MAXIMUM) {
					throw new diagnostic($case->source(), $case->byte_start(), 'Enum value is outside ' . $backing->name . ' range');
				}
				$key = $value;
			}
			if (isset($seen[$key])) throw new diagnostic($case->source(), $case->byte_start(), 'Duplicate enum value: ' . ($text ? $case->short_name : $value));
			$seen[$key] = true;
			$minimum = min($minimum, $value);
			$maximum = max($maximum, $value);
		}
		$storage = $backing;
		// An explicit fixed width keeps that width even when it resolves to the same type as int.
		if ($text || $written === null || $written->name === 'int') {
			$storage = type_registry::compact_enum_storage($minimum, $maximum);
		}
		$enum->definition->settle($backing, $storage);
	}

	/** Resolve an exact PHS case path against the watched nominal declaration. */
	public static function payload_case(ast_expression $site, string $path, scope $symbols, dependency_watcher $watcher,
		?Dependency_Watches $dependencies): ?ast_payload_enum_case
	{
		$separator = strrpos($path, '::');
		if ($separator === false) return null;
		$symbol = $symbols->entry($site->lexical_root()->type_key(substr($path, 0, $separator)));
		$enum = $symbol->declaration();
		if (!$enum instanceof ast_payload_enum_declaration) return null;
		$dependencies?->watch($symbol, $watcher);
		return $enum->variants[substr($path, $separator + 2)]
			?? throw new diagnostic($site->source(), $site->byte_start(), 'Unknown enum case: ' . $path);
	}

	/** Observe the enum's stable identity even for a missing case or removed declaration. */
	public static function reference(ast_name_expression $syntax, scope $symbols, dependency_watcher $watcher, ?Dependency_Watches $dependencies): bool
	{
		if ($syntax->source()->flavor === flavor::php && !$syntax->constant_only) return false;
		$name = $syntax->name;
		$separator = strrpos($name, '::');
		$width = 2;
		if ($separator === false && $syntax->source()->flavor !== flavor::php) {
			$separator = strrpos($name, '\\');
			$width = 1;
		}
		if ($separator === false) return false;
		$symbol = $symbols->entry($syntax->lexical_root()->type_key(substr($name, 0, $separator)));
		$dependencies?->watch($symbol, $watcher);
		$enum = $symbol->declaration();
		if (!($enum instanceof ast_enum_declaration)) return false;
		$case = $enum->cases[substr($name, $separator + $width)] ?? null;
		if ($case === null && $symbols->resolve('const:' . $enum->name() . '::' . substr($name, $separator + $width)) instanceof ast_member_table_constant) return false;
		if ($case === null) throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Unknown enum case: ' . $name);
		$syntax->settle_enum_case($case);
		return true;
	}
}
