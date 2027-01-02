<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Whole-slot identity within a prepared frame. Distinct slots may still contain handles to the same object. */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::STORAGE)]
#[Responsibilities(Responsibility::BORROWING, Responsibility::EFFECTS)]
#[MigrationPending('M08')]
enum storage_relation
{
	case same;
	case disjoint;
	case may_alias;
}

/** Query settled storage paths on demand. No selection, key or call is evaluated by these queries. */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::STORAGE)]
#[Responsibilities(Responsibility::BORROWING, Responsibility::EFFECTS)]
#[MigrationPending('M08')]
final class Storage_Origin
{
	/** Lexical aliases already name their binding. Keep a capture's frame ID for invalidation. */
	public static function frame(ast_expression $leaf): ?ast_local_binding
	{
		return $leaf instanceof ast_name_expression ? $leaf->local_binding() : $leaf->reference_origin();
	}

	/** Compare whole bindings visible in one body. Only direct owners exclude aliasing with another input. */
	public static function relation(ast_local_binding $left, ast_local_binding $right): storage_relation
	{
		if ($left === $right || ast_closure_capture::source_binding($left) === ast_closure_capture::source_binding($right)) {
			return storage_relation::same;
		}
		if (self::owns_slot($left) || self::owns_slot($right)) return storage_relation::disjoint;
		return storage_relation::may_alias;
	}

	/** Explicit moves require a direct local or a by-value parameter. Captures keep their own restrictions. */
	public static function owned_input(?ast_local_binding $binding): bool
	{
		return ($binding !== null && $binding::class === ast_local_declaration::class)
			|| ($binding instanceof ast_parameter_declaration && $binding->mode === passing_mode::value);
	}

	private static function owns_slot(ast_local_binding $binding): bool
	{
		return self::owned_input($binding) || ($binding instanceof ast_closure_capture && !$binding->by_reference);
	}

	public static function borrows_mutably(ast_local_binding $binding): bool
	{
		return ($binding instanceof ast_parameter_declaration && $binding->mode === passing_mode::reference)
			|| ($binding instanceof ast_closure_capture && $binding->by_reference);
	}

	/** Return the field whose receiver must stay live while a chain of keys is evaluated. */
	public static function indexed_field(ast_expression $receiver): ?ast_field_expression
	{
		while ($receiver instanceof ast_index_expression) $receiver = $receiver->receiver;
		return $receiver instanceof ast_field_expression ? $receiver : null;
	}

	/** @return \Generator<int,ast_field_expression> Include fields selected before a continued write in an arm. */
	public static function selected_fields(ast_expression $target): \Generator
	{
		foreach (Semantic_Destination::leaves($target) as $leaf) {
			if ($leaf instanceof ast_field_expression) yield $leaf;
			elseif ($leaf instanceof ast_index_expression) {
				if (($field = self::indexed_field($leaf->receiver)) !== null) yield $field;
			} elseif ($leaf instanceof prepared_mutation) {
				$write = $leaf->mutation();
				if ($write instanceof ast_index_assignment || $write instanceof ast_index_update || $write instanceof ast_index_compound) {
					$receiver = $write instanceof ast_index_assignment ? $write->receiver : $write->target->receiver;
					if (($field = self::indexed_field($receiver)) !== null) yield $field;
					continue;
				}
				if ($write instanceof ast_field_assignment || $write instanceof ast_property_update || $write instanceof ast_property_compound) {
					if ($write->target instanceof ast_field_expression) yield $write->target;
				} elseif (($write instanceof ast_assignment_statement || $write instanceof ast_update_statement) && $write->selected !== null) {
					yield from self::selected_fields($write->selected);
				}
			}
		}
	}
}
