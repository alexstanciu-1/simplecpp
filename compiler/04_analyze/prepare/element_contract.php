<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Check physical obligations without building a second executable representation. */
final class Element_Contract
{
	/** PROPERTIES */
	/** @var array<string,int> Calls in the owning source, keyed by declaration. */
	private array $edges = [];
	private int $slots = 0;
	private int $cost = 0;
	private bool $replacement = false;

	/** CONSTRUCTOR */
	public function __construct(private generic_parameter_type $element)
	{
	}

	/** METHODS */
	/** Consume a settled statement in the original preparation traversal. */
	public function observe(ast_statement $s): bool
	{
		++$this->cost;
		if ($s instanceof ast_if_statement) {
			foreach ($s->arms as $arm) {
				if ($arm->condition && !$this->expression($arm->condition)) return false;
			}
		} elseif ($s instanceof ast_while_statement) {
			if (!$this->expression($s->condition)) return false;
		} elseif ($s::class === ast_local_declaration::class) {
			if ($s->type_def() !== $this->element || !$s->initializer || !$this->delivery($s->initializer)) return false;
			++$this->slots;
		} elseif ($s::class === ast_assignment_statement::class) {
			$type = $s->local_def()->type_def();
			if ($type === $this->element) {
				$this->replacement = true;
				if ($s->local_def() instanceof ast_parameter_declaration || $s->operator || !$this->element->promises(Generic_Capabilities::ELEMENT) || !$this->delivery($s->value)) return false;
				++$this->slots;
			} elseif ($type !== type_registry::integer() || !$this->expression($s->value)) return false;
		} elseif ($s instanceof ast_return_statement) {
			if (!$s->value || !$this->delivery($s->value)) return false;
		} else return false;
		return true;
	}

	private function delivery(ast_expression $value): bool
	{
		// Substitution must still diagnose a literal outside a particular binding's range.
		if ($value->constant_known() && ($value->constant() < 0 || $value->constant() > type_registry::INTEGER_COMMON_MAX)) return false;
		return $this->expression($value);
	}

	/** Collect same-binder edges and reject operations without a physical provider. */
	private function expression(ast_expression $value): bool
	{
		++$this->cost;
		if ($value instanceof ast_name_expression) return $value->local_binding() instanceof ast_local_binding
			&& (!$value->type_def() instanceof generic_parameter_type || $value->type_def() === $this->element);
		if ($value instanceof ast_integer_expression) return true;
		if ($value instanceof ast_binary_expression) {
			if ($value->type_def() === type_bool::instance()) {
				if ($value->left->type_def() !== type_registry::integer() || $value->right->type_def() !== type_registry::integer()) return false;
			} elseif (!in_array($value->operator, [binary_operator::add, binary_operator::subtract, binary_operator::multiply], true)
				|| $value->execution_type() === $this->element) return false;
			return $this->expression($value->left) && $this->expression($value->right);
		}
		if (!$value instanceof ast_call_expression || !$value->has_direct_signature()) return false;
		$target = $value->function_def();
		if (!$target instanceof generic_call_binding || $target->generic_arguments !== [$this->element]
			|| $target->return_type_def() !== $this->element) return false;
		$fn = $target->generic_family->declaration();
		foreach ($value->arguments as $i => $argument) {
			if (($value->named->slots[$i] ?? $i) !== $i || $target->parameter_type($i) !== $this->element
				|| $argument->type_def() !== $this->element || !$this->expression($argument)) return false;
			++$this->slots;
		}
		$this->edges[$fn->name()] = count($value->arguments);
		return true;
	}

	/** Prove the address convention before any concrete use. */
	public function summary(ast_function_declaration $fn): ?shared_generic_plan
	{
		$type = $this->element;
		$binders = array_values($fn->generic_arguments);
		$result = array_search($type, $binders, true);
		if ($result === false || !$type->supports_value_copy()) return null;
		$inputs = [];
		$worker = true;
		foreach ($fn->parameters as $p) {
			if ($p->mode === passing_mode::reference) return null;
			if ($p->mode !== passing_mode::value) $worker = false;
			$slot = array_search($p->type_def(), $binders, true);
			if ($slot === false && ($p->mode !== passing_mode::value ||
				!in_array($p->type_def(), [type_registry::integer(), type_bool::instance()], true))) return null;
			$inputs[] = $slot === false ? -1 : $slot;
		}
		if (!shared_generic_plan::fits($this->slots)) return null;
		return new shared_generic_plan($fn->name(), $inputs, $result, null, null, null, [], [], [],
			$worker, null, [], ordinary: true, edges: $this->edges, cost: $this->cost,
			storage_only: !$this->replacement && !$type->promises(Generic_Capabilities::INTEGER));
	}
}
