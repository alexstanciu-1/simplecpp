<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Emit unit global definitions. Stage 3 M08 preserve the defining unit and initializer for every physical global. */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::STORAGE)]
#[Responsibilities(Responsibility::LLVM_TYPES, Responsibility::LLVM_INSTRUCTIONS)]
#[MigrationPending('M08')]
trait Llvm2_Globals
{
	/** METHODS */
	/**
	 * Emit prepared startup values without a runtime constructor.
	 * Stage 3 M08 share initializer spelling for ordinary and generic storage.
	 */
	#[Migrated('M08')]
	#[Action('global_definition')]
	#[Consumes(Contract::LOWERED_IR)]
	#[Produces(Contract::LLVM_IR)]
	private function global_definition(lowered_global $global, bool $entry_owned): string
	{
		if ($layout = $global->collection_layout()) {
			if (!$entry_owned || $this->archive) throw new \RuntimeException('Static collections require application entry storage');
			$type = $this->record_type($layout);
			return "@r2.$global->name = hidden global $type zeroinitializer\n";
		}
		if ($global->owner_global_service !== null) return "@r2.$global->name = hidden global ptr null, align 8\n";
		if (lowered_layout::owned_text_global_name($global->type)) return $this->global_text_definition($global, $entry_owned);
		if (lowered_layout::owned_dynamic_global_name($global->type)) {
			$type = $this->inline_box_type($global->type);
			$this->private_boxed_tables();
			return "@r2.$global->name = hidden global $type zeroinitializer\n";
		}
		if ($global->initializer === null && !is_string($global->initial)) {
			if (lowered_layout::nullable_word_name($global->type)) {
				$layout = lowered_layout::scalar_carrier($global->type);
				$type = $this->record_type($layout);
				$state = $this->member_type($layout, 'present');
				$payload = $this->member_type($layout, 'payload');
				$initial = $global->initial === null ? 'zeroinitializer' : "{ $state 1, $payload $global->initial }";
				return "@r2.$global->name = hidden global $type $initial\n";
			}
			if ($global->initial !== null && in_array($global->type, ['i64', 'f64'], true)) {
				return "@r2.$global->name = hidden global i64 $global->initial, align 8\n";
			}
		}
		throw new \RuntimeException("runtime_2 unsupported global $global->name");
	}
}
