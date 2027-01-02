<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Translate prepared parameter modes into the physical signature.
 * Stage 3: use the same passing modes for concrete and projected inputs.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::FUNCTIONS)]
#[Responsibilities(Responsibility::SIGNATURES, Responsibility::ARGUMENTS)]
#[MigrationPending('M05')]
trait Lowering_Signatures
{
	/**
	 * Snapshot only by-value inputs. Reference parameters retain their prepared access mode.
	 * Stage 3: keep projected and concrete borrows distinct from by-value snapshots.
	 */
	#[Action('parameter_mode')]
	#[Consumes(Contract::SEMANTIC_SIGNATURE)]
	#[Produces(Contract::PHYSICAL_SIGNATURE)]
	private static function snapshot_input(passing_mode $mode): string
	{
		return match ($mode) {
			passing_mode::value => 'snapshot',
			passing_mode::reference => 'place',
			passing_mode::readonly_reference => 'view',
		};
	}
}
