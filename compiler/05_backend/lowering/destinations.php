<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Project base subobjects and members without reevaluating the selected receiver.
 * Stage 3: preserve the selected owner for fixed and forwarded offsets.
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
	#[Migrated('M07')]
	#[Action('base_destination')]
	#[Consumes(Contract::SEMANTIC_DESTINATION)]
	#[Produces(Contract::PHYSICAL_DESTINATION)]
	public function base_place(scalar_place $place, string $owner): scalar_place
	{
		while ($place->type !== $owner) $place = $this->field($place, lowered_layout::BASE);
		return $place;
	}

	/**
	 * A fixed byte offset fits the owner frame. A forwarded offset names its physical input.
	 * Only reads that need descriptor adjustment supply a read descriptor.
	 */
	public function member_place(scalar_place $owner, int|string $offset /** uint32|string */,
		string $storage = 'element', ?string $read_descriptor = null): scalar_place
	{
		$address = $this->temporary_place($storage);
		$this->instructions[] = new lowered_owner_member($owner, $offset, $address, $read_descriptor);
		return $address;
	}
}
