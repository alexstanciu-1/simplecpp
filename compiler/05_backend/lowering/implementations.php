<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Bind dynamic targets from retained receiver contracts.
 * Stage 3: reuse the lookup for projected and direct receiver storage.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CALLS)]
#[Responsibilities(Responsibility::SIGNATURES, Responsibility::PROVIDERS)]
#[MigrationPending('M09')]
trait Lowering_Implementations
{
	/**
	 * Read the method contract from an already retained receiver.
	 * Stage 3: look up ordinary and applied implementations on the retained receiver.
	 */
	#[Action('interface_target')]
	#[Consumes(Contract::SEMANTIC_CALL)]
	#[Produces(Contract::PHYSICAL_CALL)]
	#[MigrationPending('M09')]
	public function interface_target(scalar_place $owner, scalar_signature $contract): scalar_place
	{
		$result = new scalar_place('v' . $this->next_value++, 'method');
		$this->interface_ids[$contract->name] = true;
		$this->instructions[] = new lowered_interface_lookup($owner, $contract, $result);
		return $result;
	}
}
