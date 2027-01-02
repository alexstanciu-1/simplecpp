<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Resolve a selected base subobject without reevaluating its receiver.
 * Stage 3: use the same base chain for concrete and applied layouts.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::DESTINATIONS)]
#[Responsibilities(Responsibility::STORAGE)]
#[MigrationPending('M07')]
trait Lowering_Destinations
{
	/**
	 * Project the subobject belonging to the declaring type.
	 * Stage 3: select the same declaring subobject for direct and applied layouts.
	 */
	#[Action('base_destination')]
	#[Consumes(Contract::SEMANTIC_DESTINATION)]
	#[Produces(Contract::PHYSICAL_DESTINATION)]
	#[MigrationPending('M07')]
	public function base_place(scalar_place $place, string $owner): scalar_place
	{
		while ($place->type !== $owner) $place = $this->field($place, lowered_layout::BASE);
		return $place;
	}
}
