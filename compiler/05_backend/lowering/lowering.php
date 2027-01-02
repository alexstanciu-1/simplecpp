<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Create a private body worker against the settled declarations of this generation.
 * Stage 3: retain per-body ownership when merging generic and ordinary lowering.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::INFRASTRUCTURE)]
#[Responsibilities(Responsibility::INVALIDATION, Responsibility::RESOURCES)]
#[MigrationPending('M01')]
trait Lowering_Context
{
	/**
	 * Each body owns its lowering state and shares the generation's settled declarations.
	 * Stage 3: share declarations across ordinary and projected jobs, keeping local state private.
	 */
	#[Migrated('M01')]
	#[Action('lowering_context')]
	#[Consumes(Contract::SEMANTIC_FACTS)]
	#[Produces(Contract::PHYSICAL_PLAN)]
	private function worker(?Runtime_Requirements $requirements): Scalar_Function_Lowering
	{
		return new Scalar_Function_Lowering($this->signatures, $this->layouts, $this->file_slots, $requirements);
	}
}

/**
 * Borrow a completed function's physical decisions directly from the published body.
 * Stage 3: extend the same view for ordinary and shared bodies as each remaining decision moves into lowering.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::FUNCTIONS)]
#[Responsibilities(Responsibility::SIGNATURES, Responsibility::STORAGE, Responsibility::RESOURCES)]
#[MigrationPending('M05')]
interface Physical_Plan
{
	/** Non-owning reference to the body contract, including any descriptor bindings. */
	public scalar_signature $signature
	{
		get;
	}

	/** A complete body has chosen how control leaves its final block. */
	public scalar_return $return_kind
	{
		get;
	}

	/** @var scalar_signature[] Descriptor-bearing calls in this body. */
	public array $shared_calls /** list<scalar_signature> */
	{
		get;
	}

	/** @var scalar_function[] Child definitions in lexical order. */
	public array $closures /** list<scalar_function> */
	{
		get;
	}

	/** @var lowered_layout[] Embedded layouts in dependency order. */
	public array $layouts /** array<string,lowered_layout> */
	{
		get;
	}

	/** @var physical_projection[] Captured descriptor bindings. */
	public array $lexical_projections /** array<string,physical_projection> */
	{
		get;
	}

	/** @var scalar_place[] Borrowed frame slots in allocation order. */
	public array $places /** list<scalar_place> */
	{
		get;
	}

	/** @var string[] Reusable storage selected by cleanup, keyed by slot name. */
	public array $scratch_backing /** array<string,string> */
	{
		get;
	}

	/** Settled backing widths and budget after cleanup. */
	public ?scratch_frame $scratch_frame
	{
		get;
	}

	/** Borrowed lexical control root when the body has structured regions. */
	public ?lowered_region $region
	{
		get;
	}

	/** Borrowed cooperative frame, absent for bodies without a planned task. */
	public ?lowered_task_frame_plan $task_frame
	{
		get;
	}
}
