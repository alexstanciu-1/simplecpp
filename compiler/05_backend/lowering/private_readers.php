<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Publish a stable borrowed entry for a direct call with inert arguments.
 * Stage 3: retain the prepared borrow proof when sharing reader implementations.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::FUNCTIONS)]
#[Responsibilities(Responsibility::SIGNATURES, Responsibility::ARGUMENTS)]
#[MigrationPending('M05')]
final class Lowered_Private_Readers
{
	/**
	 * Keep the alternate entry stable across body edits that invalidate the proof.
	 * Stage 3: reuse the public signature when no private read proof applies.
	 */
	#[Migrated('M05')]
	#[Action('reader_signature')]
	#[Consumes(Contract::SEMANTIC_SIGNATURE)]
	#[Produces(Contract::PHYSICAL_SIGNATURE)]
	public static function signature(ast_function_declaration $fn, scalar_signature $ordinary): ?scalar_signature
	{
		if ($ordinary->inputs === [] || $ordinary->inputs[0] !== 'snapshot' || $ordinary->output !== 'i64'
			|| $ordinary->void || $ordinary->callbacks || $ordinary->variadic !== null
			|| !in_array($ordinary->parameter_types[0] ?? null, ['vector', 'hash_int64'], true)
			|| (isset($fn->parameters[1]) && $fn->parameters[1]->type_def() !== type_int64::instance())
			|| $fn->private_reader_input() === null) return null;
		$inputs = $ordinary->inputs;
		$inputs[0] = 'view';
		return new scalar_signature('Q_collection_reader_' . $ordinary->name, $inputs, null, false,
			$ordinary->parameter_types, defaults: $ordinary->defaults, native_headers: $ordinary->native_headers,
			default_symbols: $ordinary->default_symbols);
	}

	/** The original entry owns no snapshot. This wrapper keeps the copied value alive through the call. */
	public static function copying_body(scalar_signature $entry, scalar_signature $ordinary): scalar_function
	{
		$fn = new scalar_function($entry);
		$fn->instructions[] = new lowered_region();
		$type = $entry->parameter_types[0];
		$slot = $fn->place($type);
		$fn->define($type === 'vector' ? scalar_opcode::vector_copy : scalar_opcode::hash_copy, [$slot, new scalar_place('p0', $type)]);
		$fn->instructions[] = new lowered_cleanup_local(builtin_drop::from($type), $slot);
		$args = count($entry->inputs) === 1 ? [$slot] : [$slot, 'p1'];
		$result = $fn->define(scalar_opcode::call, $args, $ordinary);
		$fn->instructions[] = new lowered_exit(scalar_return::integer, $result);
		$fn->instructions[] = lowered_scope::leave;
		$fn->instructions = (new Cleanup_Planner())->body($fn->instructions);
		$fn->return_kind = scalar_return::unreachable;
		return $fn;
	}

	/** Return supplied operand positions only when neither read can change the borrowed collection. @return array{int,?int}|null */
	public static function operands(ast_call_expression $site, ast_function_declaration $fn): ?array
	{
		if (!$site->has_direct_signature() || $site->receiver !== null || ($site->unpacked ?? false)) return null;
		$slots = isset($site->named) ? array_slice($site->named->slots, 0, count($site->arguments)) : array_keys($site->arguments);
		$positions = array_flip($slots);
		$collection = $positions[0] ?? null;
		if ($collection === null) return null;
		$argument = $site->arguments[$collection];
		if (!self::local_read($argument, collection: true) || $site->conversion($collection) !== value_conversion::identity
			|| $argument->type_def() !== $fn->parameters[0]->type_def()) return null;

		$key = $positions[1] ?? null;
		if (isset($fn->parameters[1])) {
			$parameter = $fn->parameters[1];
			$value = $key === null ? $parameter->default_value : $site->arguments[$key];
			$conversion = $key === null ? $parameter->default_conversion() : $site->conversion($key);
			if ($value === null || $conversion !== value_conversion::identity || $value->type_def() !== $parameter->type_def()
				|| (!$value->is_effect_free_literal() && !self::local_read($value))) return null;
		}
		return [$collection, $key];
	}

	/** A plain binding can supply a place without evaluation that changes the collection. */
	private static function local_read(ast_expression $expression, bool $collection = false): bool
	{
		if (!$expression instanceof ast_name_expression) return false;
		$binding = $expression->local_binding();
		if ($binding instanceof ast_parameter_declaration) {
			return !$binding->type_reference instanceof ast_variadic_type_reference
				&& ($collection || $binding->mode === passing_mode::value);
		}
		return $binding !== null && $binding::class === ast_local_declaration::class;
	}
}
