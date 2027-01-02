<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Reserve inactive output storage and bind its commit destination.
 * Stage 3: share construction with concrete fields without relaxing the publication boundary.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::STORAGE)]
#[Responsibilities(Responsibility::CONSTRUCTION, Responsibility::DESCRIPTORS)]
#[MigrationPending('M08')]
trait Lowering_Construction
{
	/**
	 * A projected callee acquires into inactive storage before committing to an initialized field.
	 * Stage 3: keep fresh storage distinct from a live field until either provider completes.
	 */
	#[Action('construct_output')]
	#[Consumes(Contract::SEMANTIC_DESTINATION)]
	#[Produces(Contract::PHYSICAL_DESTINATION)]
	#[MigrationPending('M08')]
	public function projected_output(scalar_place $slot, lowered_descriptor $provider): lowered_field_commit
	{
		$fresh = $this->place('element');
		$owner = $provider->role === descriptor_role::element ? compact_buffer::nested_owner($provider->slot) : null;
		if ($owner !== null) $fresh->bind_buffer($owner);
		elseif ($provider->role === descriptor_role::element && isset($this->layouts[$slot->type]) && $provider->slot === $slot->type)
			$this->projected_storage[$fresh->name] = $slot->type;
		return new lowered_field_commit($slot, $fresh, $provider);
	}
}
