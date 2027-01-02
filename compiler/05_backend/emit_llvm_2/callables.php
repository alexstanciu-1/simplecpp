<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Emit lexical functions and resolve callback operands.
 * Stage 3 M13 use one symbol binding per ordinary or generic callable.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::CLOSURES)]
#[Responsibilities(Responsibility::ABI, Responsibility::LLVM_INSTRUCTIONS)]
#[MigrationPending('M13')]
trait Llvm2_Callables
{
	/** METHODS */
	/**
	 * Lexical captures travel as private call operands in the unit that holds them. @param array<string,true> $defined
	 * Stage 3 M13 emit nested bodies once across ordinary and generic callers.
	 */
	#[Migrated('M13')]
	#[Action('closure_bodies')]
	#[Consumes(Contract::PHYSICAL_CLOSURE)]
	#[Produces(Contract::LLVM_IR)]
	private function closure_bodies(scalar_function $fn, array &$defined): string
	{
		$text = '';
		foreach ($fn->closures as $closure) {
			$identity = $closure->signature->link_identity();
			if (!$fn->publishes_closure($closure->signature) || isset($defined[$identity])) continue;
			$defined[$identity] = true;
			$text .= $this->body($closure, internal: true) . $this->closure_bodies($closure, $defined);
		}
		return $text;
	}

	/**
	 * A named callback carries its published code address in either calling convention.
	 * Stage 3 M13 share callback address operands across both call conventions.
	 */
	#[Migrated('M13')]
	#[Action('argument_operand')]
	#[Consumes(Contract::PHYSICAL_CALL)]
	#[Produces(Contract::LLVM_IR)]
	private function argument_operand(int|string|scalar_place $value): string
	{
		if (!$value instanceof scalar_place || $value->type !== 'function') return self::operand($value);
		$entry = $this->function->signatures[$value->name];
		$this->imports[$entry->link_identity()] = $entry;
		return $this->function_address($entry);
	}

	/** Stage 3 M13 use a single physical symbol for ordinary and generic references. */
	#[Migrated('M13')]
	#[Action('function_address')]
	#[Consumes(Contract::PHYSICAL_SIGNATURE)]
	#[Produces(Contract::LLVM_IR)]
	private function function_address(scalar_signature $s): string
	{
		return ($this->provider ? '@r2.' : '@fn_') . $s->link_identity();
	}
}
