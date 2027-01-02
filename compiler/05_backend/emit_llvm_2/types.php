<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Spell physical memory types. Stage 3 M02 take width and extent from the resolved slot layout. */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::TYPES)]
#[Responsibilities(Responsibility::LLVM_TYPES)]
#[MigrationPending('M02')]
trait Llvm2_Types
{
	/** METHODS */
	/**
	 * Narrow integers occupy their declared width only in memory.
	 * Stage 3 M02 share narrow memory types for ordinary and generic slots.
	 */
	#[Migrated('M02')]
	#[Action('narrow_type')]
	#[Consumes(Contract::PHYSICAL_TYPE)]
	#[Produces(Contract::LLVM_IR)]
	private static function narrow(string $slot): ?string
	{
		$bits = lowered_slot_layout::narrow_bits($slot);
		return $bits === null ? null : "i$bits";
	}

	/** Stage 3 M02 spell fixed arrays from one ordinary and generic slot layout. */
	#[Migrated('M02')]
	#[Action('fixed_bytes_type')]
	#[Consumes(Contract::PHYSICAL_TYPE)]
	#[Produces(Contract::LLVM_IR)]
	private static function fixed_bytes(string $slot): ?string
	{
		$extent = lowered_slot_layout::fixed_extent($slot);
		return $extent === null ? null : "[$extent x i8]";
	}
}
