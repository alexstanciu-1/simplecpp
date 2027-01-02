<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Gate individual body requests on prepared generation readiness.
 * Stage 3: preserve the generation check for ordinary and shared requests.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::INFRASTRUCTURE)]
#[Responsibilities(Responsibility::INVALIDATION)]
#[MigrationPending('M01')]
trait Lowering_Incremental
{
	/**
	 * Request one body from this exact prepared generation.
	 * Stage 3: check generation readiness before reusing either body form.
	 */
	#[Migrated('M01')]
	#[Action('request_body')]
	#[Consumes(Contract::SEMANTIC_FACTS)]
	#[Produces(Contract::PHYSICAL_PLAN)]
	public function body(string $path, string $key): scalar_function
	{
		$this->prepared->require_prepared();
		return $this->lower($path, $key);
	}
}
