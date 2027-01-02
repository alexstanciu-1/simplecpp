<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Select the result convention from the published signature.
 * Stage 3: preserve ordinary results when only input storage is projected.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CALLS)]
#[Responsibilities(Responsibility::SIGNATURES, Responsibility::STORAGE)]
#[MigrationPending('M09')]
trait Lowering_Delivery
{
	/**
	 * Projecting inputs does not by itself change the return convention.
	 * Stage 3: choose delivery from the result contract independently of projected inputs.
	 */
	#[Action('result_delivery')]
	#[Consumes(Contract::SEMANTIC_SIGNATURE)]
	#[Produces(Contract::PHYSICAL_SIGNATURE)]
	#[MigrationPending('M09')]
	public function uses_element_result(): bool
	{
		return $this->shared !== null && $this->shared->ordinary_result === null;
	}
}
