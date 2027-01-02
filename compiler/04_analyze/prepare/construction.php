<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Resolves construction arguments and base initialization.
 * Stage 3. Bind concrete and substituted constructors through the same argument checks.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::DESTINATIONS)]
#[Responsibilities(Responsibility::DECLARATIONS, Responsibility::EVALUATION)]
#[MigrationPending('M07')]
trait Preparation_Construction
{
	/**
	 * Inline and shared construction use the same published signature and argument checks.
	 * Stage 3. Bind concrete and substituted constructors through the same argument checks.
	 */
	#[Migrated('M07')]
	#[Action('construct')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_DESTINATION)]
	private function construction(ast_invocation_expression $site, type_definition $type, ?string $initializing,
		?symbol_entry $target = null): void
	{
		$payload = Resolved_Value::record_layout($type);
		$allocated = $payload !== null && $payload !== $type;
		if ($allocated && $site instanceof ast_struct_default) $payload = null;
		if (!$site instanceof ast_base_initialization) $payload?->require_complete_value($site, $allocated);
		if ($payload?->declaration->archive_projection) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Archived field projection requires a provider value');
		}
		if ($payload?->declaration instanceof ast_payload_enum_declaration) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Construct a payload enum through a named case');
		}
		$constructor = $payload?->constructor();
		if ($constructor === null && $site instanceof ast_data_construction) {
			$site->settle_construction($type, $this->bind_arguments($site, $payload->declaration->data_constructor, $initializing));
			return;
		}
		if ($constructor === null && $payload?->requires_constructor_inputs()) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Record requires named data inputs: ' . $payload->name);
		}
		if ($constructor === null && $site->arguments !== []) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Only zero-argument initialization is available for ' . $type->name);
		}
		if ($constructor !== null) {
			$this->dependencies?->watch($this->symbols->entry($constructor->symbol_key()), $this->owner,
				isset($site->named) ? Dependency_Watches::PARAMETER_NAMES : 0);
			$constructor->require_access($this->owner->parent->parent, $site, watcher: $this->access_watcher());
		}
		$conversions = $constructor === null ? [] : $this->bind_arguments($site, $constructor, $initializing);
		if ($site instanceof ast_base_initialization && $site->named?->reordered()) {
			$this->dependencies?->watch($this->symbols->entry($constructor->symbol_key()), $this->owner, dependency_use::reordered_base->value);
		}
		if ($site instanceof ast_call_expression) {
			$site->settle_construction($target, $type, $conversions);
		}
		else $site->settle_construction($type, $conversions);
	}

	/** Base arguments use the ordinary call boundary, before the current instance becomes available. */
	private function base_initialization(ast_base_initialization $site): void
	{
		$record = $this->owner->parent->parent;
		$base = $record->definition->base();
		$this->dependencies?->watch($this->symbols->entry($record->symbol_key()), $this->owner);
		if ($base === null) {
			if ($site->explicit) throw new diagnostic($site->source(), $site->byte_start(), 'Base initialization requires a base');
			// A C++ colon edge can resolve to an interface: omitted base initialization then does no work.
			$site->settle_construction(type_void::instance(), []);
			return;
		}
		if ($site->target !== null) {
			$target = Type_Resolution::named($site->target, $this->symbols, $record->namespace, $this->owner, $this->dependencies);
			if (($payload = Resolved_Value::shared_payload($target)) !== null && !Resolved_Value::allows_absence($target)) $target = $payload;
			if ($target !== $base) throw new diagnostic($site->source(), $site->byte_start(), 'Initializer must select the immediate base');
		}
		if ($site->explicit && $base->constructor() === null) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Explicit parent call requires an authored base constructor');
		}
		$this->initializing_base = true;
		try {
			$this->construction($site, $base, null);
		} finally {
			$this->initializing_base = false;
		}
	}
}
