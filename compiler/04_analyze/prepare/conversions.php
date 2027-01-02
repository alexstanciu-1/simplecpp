<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Selects scalar conversions in the requested source context.
 * Stage 3. Resolve concrete and promised integer widening here while preserving context and constant proofs.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::CONVERSIONS)]
#[Responsibilities(Responsibility::CONVERSIONS, Responsibility::TYPES)]
#[MigrationPending('M06')]
trait Preparation_Conversions
{
	/**
	 * Conversion contexts are independent of operator promotions. Retain the source
	 * expression for provider-specific constant proofs, diagnostics and copy checks.
	 * Stage 3. Resolve concrete and promised integer widening here while preserving context and constant proofs.
	 */
	#[Migrated('M06')]
	#[Action('integer_widen')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_CONVERSION)]
	public static function conversion(type_definition $destination, ast_expression $value, conversion_context $context, ?type_definition $source = null): int /** uint16 */
	{
		$source ??= $value->type_def();
		if ($source !== $destination && ($destination instanceof generic_parameter_type || $source instanceof generic_parameter_type)) {
			$to_binder = self::integer_pair($destination, $source);
			if ($to_binder !== null) {
				$operation = type_registry::integer_conversion($context, $to_binder);
				if ($operation !== null) return $operation;
			}
		}
		return $destination->prepare_scalar_conversion($value, $context);
	}
}
