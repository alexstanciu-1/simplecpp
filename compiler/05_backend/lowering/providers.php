<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Choose native lifetime entries and their failure behavior.
 * Stage 3: reuse these provider effects for concrete and erased operations.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::PROVIDERS, Responsibility::PHYSICAL_RESOLUTION)]
#[MigrationPending('M03')]
trait Lowering_Providers
{
	/**
	 * Fresh and live guarded storage have different native entry points.
	 * Stage 3: keep fresh and live entries distinct for direct and descriptor providers.
	 */
	#[Migrated('M03')]
	#[Action('native_provider')]
	#[Consumes(Contract::SEMANTIC_OPERATION)]
	#[Produces(Contract::PHYSICAL_OPERATION)]
	private static function native(physical_operation $operation, string $kind, bool $replace_guard): physical_binding
	{
		$entry = match ($operation) {
			physical_operation::initialize => field_lifetime::start,
			physical_operation::acquire => field_lifetime::copy_new,
			physical_operation::replace => field_lifetime::copy,
			physical_operation::relocate => field_lifetime::move_new,
			physical_operation::commit => $replace_guard ? field_lifetime::replace : field_lifetime::move,
			physical_operation::retire, physical_operation::discard => field_lifetime::finish,
		};
		return new physical_binding($operation, physical_route::provider, $kind, $entry, self::field_may_throw($kind, $entry));
	}
}
