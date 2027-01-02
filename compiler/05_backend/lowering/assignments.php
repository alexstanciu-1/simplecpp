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
	#[Migrated('M07')]
	#[Action('replace')]
	#[Consumes(Contract::SEMANTIC_DESTINATION)]
	#[Produces(Contract::PHYSICAL_DESTINATION)]
	private function replace_fields(array $target /** array<string,scalar_place> */, ast_expression $source): void
	{
		$fresh = $this->stage_fields($source, array_keys($target));
		foreach ($fresh as $name => $place) {
			$d = $this->function->forwarded_storage[$place->name];
			$this->function->instructions[] = lowered_element::transfer($this->function, physical_operation::commit, $target[$name], $place, $d);
		}
	}

	/**
	 * Acquire a complete row under the source's rollback scope before handing any field to its consumer.
	 * @param string[] $fields Requested fields in physical order.
	 * @return scalar_place[]
	 */
	private function stage_fields(ast_expression $source, array $fields /** list<string> */): array /** array<string,scalar_place> */
	{
		$fresh = [];
		foreach ($fields as $name) $fresh[$name] = $this->function->place('element');
		$this->scoped(fn() => $this->deliver_fields($source, $fresh));
		$members = $source->type_def()->declaration->fields;
		foreach ($fresh as $name => $place) {
			$this->function->forwarded_storage[$place->name] = $this->descriptor_for($members[$name]->type_def());
		}
		return $fresh;
	}
}
