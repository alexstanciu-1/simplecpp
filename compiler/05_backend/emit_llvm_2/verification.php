<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Validate installed services before emitting unit definitions.
 * Stage 3 M01 share service checks across ordinary and generic units.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::INFRASTRUCTURE)]
#[Responsibilities(Responsibility::VERIFICATION, Responsibility::TARGET)]
#[MigrationPending('M01')]
trait Llvm2_Verification
{
	/** METHODS */
	/** Stage 3 M01 validate the same service manifest for ordinary and generic bodies. */
	#[Action('verify_services')]
	#[Consumes(Contract::LOWERED_IR)]
	#[Produces(Contract::LOWERED_IR)]
	private function verify_services(structured_unit $unit, string $source): void
	{
		$services = Llvm2_Target::services();
		foreach ([Runtime_Requirements::IO_STREAM, Runtime_Requirements::IO_STDIO, Runtime_Requirements::IO_UNIX] as $io) {
			if ($unit->requirements->provides($io)) $services[$io] = true;
		}
		foreach ([Runtime_Requirements::COOPERATIVE_WORDS, Runtime_Requirements::WEAK_IDENTITY] as $private) {
			if ($unit->requirements->provides($private)) $services[$private] = true;
		}
		if ($this->provider) {
			unset($services['canonical-string']);
			$services['exceptions'] = true;
		}
		if ($this->trusted_sparse !== null) {
			if (!$this->trusted_sparse->includes($unit)) throw new \LogicException('Unverified sparse unit');
			$services['sparse-storage'] = true;
		}
		$unit->requirements->validate($services, $source, 'runtime_2');
		if (isset($unit->requirements->all()['canonical-string'])) Llvm2_Target::text();
	}
}
