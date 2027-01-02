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
	/** Check the lowered manifest before adding target-specific encoding dependencies. */
	#[Migrated('M01')]
	#[Action('verify_services')]
	#[Consumes(Contract::LOWERED_IR)]
	#[Produces(Contract::LOWERED_IR)]
	private function verify_services(structured_unit $unit, string $source): void
	{
		$services = $this->installed_services($unit);
		$unit->requirements->validate($services, $source, 'runtime_2');
		if (isset($unit->requirements->all()['canonical-string'])) Llvm2_Target::text();
	}

	/** @return string[] Installed and unit-authorized services. */
	private function installed_services(structured_unit $unit): array /** array<string,string> */
	{
		$services = Llvm2_Target::services();
		foreach ([Runtime_Requirements::IO_STREAM, Runtime_Requirements::IO_STDIO, Runtime_Requirements::IO_UNIX] as $io) {
			if ($unit->requirements->provides($io)) $services[$io] = 'llvm';
		}
		foreach ([Runtime_Requirements::COOPERATIVE_WORDS, Runtime_Requirements::WEAK_IDENTITY] as $private) {
			if ($unit->requirements->provides($private)) $services[$private] = 'llvm';
		}
		if ($this->provider) {
			unset($services['canonical-string']);
			$services['exceptions'] = 'llvm';
		}
		if ($this->trusted_sparse !== null) {
			if (!$this->trusted_sparse->includes($unit)) throw new \LogicException('Unverified sparse unit');
			$services['sparse-storage'] = 'llvm';
		}
		return $services;
	}
}
