<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Stage all field replacements before changing any live destination.
 * Stage 3: preserve all-or-nothing acquisition for both applied and concrete rows.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::ASSIGNMENTS)]
#[Responsibilities(Responsibility::CONSTRUCTION, Responsibility::LIFETIME)]
#[MigrationPending('M07')]
trait Lowering_Assignments
{
	/**
	 * No live field changes until acquisition of the entire replacement succeeds.
	 * Stage 3: acquire the full replacement before committing ordinary or projected fields.
	 * @param scalar_place[] $target Live slots keyed by field name.
	 */
	#[Action('replace')]
	#[Consumes(Contract::SEMANTIC_DESTINATION)]
	#[Produces(Contract::PHYSICAL_DESTINATION)]
	private function replace_fields(array $target /** array<string,scalar_place> */, ast_expression $source): void
	{
		$fresh = [];
		foreach ($target as $name => $place) $fresh[$name] = $this->function->place('element');
		$this->scoped(fn() => $this->deliver_fields($source, $fresh));
		foreach ($fresh as $name => $place) {
			$type = $source->type_def()->declaration->fields[$name]->type_def();
			$d = $this->descriptor_for($type);
			$this->function->forwarded_storage[$place->name] = $d;
			$this->function->instructions[] = lowered_element::transfer(physical_operation::commit, $target[$name], $place, $d);
		}
	}
}
