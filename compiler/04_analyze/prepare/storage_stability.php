<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * One transient proof per protected selection. Never retain facts across preparation revisions.
 * Stage 3. Prove storage stability once per protected selection in either body path.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::STORAGE)]
#[Responsibilities(Responsibility::EFFECTS, Responsibility::BORROWING)]
#[MigrationPending('M08')]
final class Storage_Stability
{
	/** PROPERTIES */
	public private(set) ?storage_effect $conflict = null;

	/** @var ast_call_expression[] Obligations of this proof only, discarded on failure. */
	public private(set) array $calls /** list<ast_call_expression> */ = [];

	/** CONSTRUCTOR */
	public function __construct(
		public private(set) storage_interval $interval,
		private ast_expression|ast_local_binding|null $protected = null,
		private bool $track_calls = false,
		private ?ast_function_declaration $scalar_family = null
	)
	{
	}

	/** METHODS */
	/**
	 * A producer can decline a proof without knowing which hazard applies. Preserve the first known conflict.
	 * Stage 3. Prove storage stability once per protected selection in either body path.
	 */
	#[Migrated('M08')]
	#[Action('observe_storage')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_OWNERSHIP)]
	public function observe(ast_expression|ast_statement|ast_statement_block $node): bool
	{
		return $this->conflict === null && ($node->observe_storage($this) || $this->effect(storage_effect::unknown));
	}

	/** Defaults include named holes. Their prepared conversion is independent of the argument conversions. */
	public function defaults(ast_invocation_expression $call, ast_function_declaration $target): bool
	{
		if (count($call->arguments) === count($target->parameters)) return true;
		// Named binding appends omitted slots after the written argument prefix.
		$supplied = array_slice($call->named->slots ?? array_keys($call->arguments), 0, count($call->arguments));
		foreach ($target->parameters as $slot => $parameter) {
			if (in_array($slot, $supplied, true)) continue;
			$value = $parameter->effective_default();
			if ($value === null || !$this->value($value) || !$this->conversion($parameter->default_conversion())) return false;
		}
		return true;
	}

	/** The scoped call already has a callee watch and a proof for every other operand. */
	public function iteration_call(ast_writable_element $element): bool
	{
		return $this->interval === storage_interval::iteration && $this->protected === $element;
	}

	/** Only committed selections and conditional invocation proofs can retain direct call obligations. */
	public function direct_call(ast_call_expression $call, ast_function_declaration $target, ?generic_call_binding $binding = null): bool
	{
		if (!$this->track_calls || !$target->supports_storage_summary($binding !== null)
			|| ($binding && !self::scalar_binding($binding, $this->scalar_family))) return $this->effect(storage_effect::unknown);
		foreach ($call->arguments as $index => $argument) {
			if (!$this->value($argument) || !$this->conversion($call->conversion($index))) return false;
		}
		if (!$this->defaults($call, $target)) return false;
		$this->calls[] = $call;
		return true;
	}

	/** Only committed proofs require coordinator validation after the callee bodies settle. */
	public function publish(ast_function_body $owner, ?Dependency_Watches $dependencies): void
	{
		foreach ($this->calls as $call) $dependencies->projection_call($owner, $call);
	}

	/** Disjoint ordinary locals cannot denote an enclosing collection or an escaped reference slot. */
	public function effect(storage_effect $effect, ?ast_local_binding $binding = null): bool
	{
		if ($this->conflict !== null) return false;
		if ($effect === storage_effect::read) return true;
		if ($effect === storage_effect::write && $binding !== null) {
			if ($this->interval === storage_interval::invocation && $this->protected === null
				&& $binding instanceof ast_parameter_declaration && self::plain($binding->type_def())) return true;
			if ($this->interval === storage_interval::iteration && $this->protected instanceof ast_writable_element
				&& ($binding === $this->protected || $binding === $this->protected->parent->key)) return true;
			if (($this->protected !== null || $this->interval === storage_interval::invocation)
				&& $binding::class === ast_local_declaration::class && $binding !== $this->protected
				&& self::plain($binding->type_def())) return true;
		}
		$this->conflict = $effect;
		return false;
	}

	/** A settled scalar truth operation reads its operand once. Carrier extraction needs separate evidence. */
	public function condition(ast_expression $operand): bool
	{
		return $operand->checked_result === null && $operand->type_def()->supports_scalar_condition()
			&& $this->value($operand) && $this->conversion($operand->operand_conversion());
	}

	/** Conversions participate even when the operand itself was an ordinary read. */
	public function conversion(int $operation /** uint16 */): bool
	{
		return $this->conflict === null && (value_conversion::preserves_inline_storage($operation) || $this->effect(storage_effect::unknown));
	}

	/** A detached scalar value requires no authored retirement at the end of its scope. */
	public function value(ast_expression $value): bool
	{
		return self::plain($value->type_def(), $this->scalar_family) ? $this->observe($value) : $this->effect(storage_effect::unknown);
	}

	/** Only a callee summary may write the inline receiver itself. */
	public function payload(ast_expression $receiver): bool
	{
		if ($this->interval === storage_interval::invocation && $this->protected === null && $receiver instanceof ast_this_expression) return true;
		if (!$receiver instanceof ast_name_expression) return $this->effect(storage_effect::unknown);
		$origin = $receiver->local_binding();
		// The field producer has already proved a scalar leaf and an uninterrupted inline path.
		if ($this->interval === storage_interval::invocation && $this->protected === null
			&& $origin instanceof ast_parameter_declaration) return true;
		return $origin !== null && $this->effect(storage_effect::write, $origin);
	}

	/** STATIC METHODS */
	/** A family summary assumes scalar cleanup for every binder, including those absent from the result. */
	public static function scalar_binding(generic_call_binding $binding, ?ast_function_declaration $family = null): bool
	{
		return $binding->receiver === null
			&& array_all($binding->generic_arguments, static fn(type_definition $type): bool => self::plain($type, $family));
	}

	public static function plain(type_definition $type, ?ast_function_declaration $scalar_family = null): bool
	{
		return $type->has_scalar_storage_effects() || ($scalar_family && in_array($type, $scalar_family->generic_arguments, true));
	}
}
