<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Check allocation identity, or only presence for a cast with a statically compatible target.
 * Stage 3: distinguish presence checks from dynamic identity checks using the prepared cast facts.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::PHYSICAL_RESOLUTION, Responsibility::CONTROL_FLOW)]
#[MigrationPending('M03')]
final class lowered_object_access implements lowered_operation
{
	public private(set) scalar_place $owner;
	/** Null for a cast that checks presence alone. */
	public private(set) ?string $target;
	/** Null for a cast that raises on failure. */
	public private(set) ?scalar_place $test_result;

	public function __construct(scalar_place $owner, ?string $target, ?scalar_place $test_result)
	{
		$this->owner = $owner;
		$this->target = $target;
		$this->test_result = $test_result;
	}

	public function may_throw(): bool
	{
		return $this->test_result === null;
	}
}

/**
 * Obtain the callable in the concrete allocation's interface table.
 * Stage 3: read the selected method contract from the retained allocation's interface table.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CALLS)]
#[Responsibilities(Responsibility::SIGNATURES, Responsibility::PROVIDERS)]
#[MigrationPending('M09')]
final readonly class lowered_interface_lookup implements lowered_operation
{
	public function __construct(public scalar_place $owner, public scalar_signature $contract, public scalar_place $result)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/**
 * Lower object access using the runtime identities published at allocation.
 * Stage 3: reuse published allocation identities for concrete and projected object views.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::PHYSICAL_RESOLUTION, Responsibility::PROVIDERS)]
#[MigrationPending('M03')]
trait Lowered_Object_Views
{
	/** Core interface declarations live in the prepared scope without a source unit. */
	private function interface_contract(ast_function_declaration $method): scalar_signature
	{
		$id = spl_object_id($method);
		if (isset($this->signatures[$id])) return $this->signatures[$id];
		if ($method->parent instanceof ast_record_declaration && ($method->parent->name() === Stringable_Contract::NAME || ($method->is_static && $method->parent->kind === record_kind::interface_type))) {
			return Scalar_Lowering::signature($method, $this->declarations);
		}
		Scalar_Lowering::unsupported($method);
	}

	/** An erased method thunk returns the concrete value in its own translation unit. */
	private function publish_method_target(ast_function_declaration $method): scalar_signature
	{
		$target = $this->signatures[spl_object_id($method)];
		$result = $method->return_type_def();
		if ($result instanceof record_type_definition) $this->declarations->layout($result, $this->function, $target->record_result);
		$this->function->signatures[$target->name] = $target;
		return $target;
	}

	/** Register only identities needed by this body. */
	private function runtime_identity(record_type_definition $type): string
	{
		$id = Lowered_Declarations::symbol($type->name);
		$this->function->type_ids[$id] = true;
		return $id;
	}

	/** Include the full base and interface closure once per concrete type in this body. */
	private function allocated_type(record_type_definition $type): string
	{
		$id = $this->runtime_identity($type);
		if (!isset($this->function->type_sets[$id])) {
			$seen = [];
			$pending = [$type];
			while ($pending) {
				$current = array_pop($pending);
				$name = $this->runtime_identity($current);
				if (isset($seen[$name])) continue;
				$seen[$name] = true;
				if (($parent = $current->base()) !== null) $pending[] = $parent;
				foreach ($current->interfaces() as $interface) $pending[] = $interface;
			}
			$this->function->type_sets[$id] = array_keys($seen);
			foreach ($type->interface_requirements() as $requirement) {
				$implementation = $type;
				while ($implementation !== null && ($method = $implementation->declaration->method($requirement->short_name)) === null) $implementation = $implementation->base();
				if ($implementation === null || $method->is_abstract) Scalar_Lowering::unsupported($type->declaration);
				$target = $this->publish_method_target($type->forward_implementation($method));
				$contract = $this->interface_contract($requirement);
				foreach ([$method, $requirement] as $decl) {
					foreach ($decl->parameters as $p) if (!Lowered_Declarations::dispatch_parameter($p)) Scalar_Lowering::unsupported($p);
				}
				$this->declarations->layout($implementation, $this->function, true);
				$this->function->interface_ids[$contract->name] = true;
				$this->function->implementations[$id][$contract->name] = $target;
			}
		}
		return $id;
	}

	/** Use the settled relationship to decide whether this check needs an allocation identity. */
	private function object_access(ast_object_access_expression $e, scalar_place $owner, ?scalar_place $result): void
	{
		if ($e->dynamic_check()) $this->requirements?->require_at('object-identity', $e);
		$target = $e->dynamic_check() ? $this->runtime_identity($e->target_type()->payload) : null;
		if ($target === null && $result !== null) {
			$this->function->store($result, $this->function->define(scalar_opcode::owner_present, [$owner]));
			return;
		}
		$this->function->instructions[] = new lowered_object_access($owner, $target, $result);
	}
}
