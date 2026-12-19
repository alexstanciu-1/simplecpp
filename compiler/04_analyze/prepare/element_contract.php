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

	/** CONSTRUCTOR */
	private function __construct(private generic_parameter_type $element)
	{
	}

	/** METHODS */
	/** Bound live scratch conservatively across branches and loop iterations. */
	private function block(ast_statement_block $block): bool
	{
		foreach ($block->statements as $s) {
			++$this->cost;
			if ($s instanceof ast_if_statement) {
				foreach ($s->arms as $arm) {
					if (($arm->condition && !$this->expression($arm->condition)) || !$this->block($arm->body)) return false;
				}
			} elseif ($s instanceof ast_while_statement) {
				if (!$this->expression($s->condition) || !$this->block($s->body)) return false;
			} elseif ($s::class === ast_local_declaration::class) {
				if ($s->type_def() !== $this->element || !$s->initializer || !$this->delivery($s->initializer)) return false;
				++$this->slots;
			} elseif ($s::class === ast_assignment_statement::class) {
				$type = $s->local_def()->type_def();
				if ($type === $this->element) {
					if ($s->local_def() instanceof ast_parameter_declaration || $s->operator || !$this->element->promises(Generic_Capabilities::ELEMENT) || !$this->delivery($s->value)) return false;
					++$this->slots;
				} elseif ($type !== type_registry::integer() || !$this->expression($s->value)) return false;
			} elseif ($s instanceof ast_return_statement) {
				if (!$s->value || !$this->delivery($s->value)) return false;
			} else return false;
		}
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
		if ($value instanceof ast_name_expression) return $value->local_binding() instanceof ast_local_binding;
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

	/** STATIC METHODS */
	/** Prove the address convention before any concrete use. */
	public static function summary(ast_function_declaration $fn): ?shared_generic_plan
	{
		$type = array_values($fn->generic_arguments)[0];
		if ($fn->return_type_def() !== $type || !$type->supports_value_copy()) return null;
		$inputs = [];
		$worker = true;
		foreach ($fn->parameters as $p) {
			if ($p->mode === passing_mode::reference) return null;
			if ($p->mode !== passing_mode::value) $worker = false;
			$inputs[] = match ($p->type_def()) {
				$type => 0,
				type_registry::integer(), type_bool::instance() => 1,
				default => null,
			};
		}
		if (in_array(null, $inputs, true)) return null;
		$proof = new self($type);
		if (!$proof->block($fn->body()) || !shared_generic_plan::fits($proof->slots)) return null;
		return new shared_generic_plan($fn->name(), $inputs, 0, null, null, null, [], [], [],
			$worker, null, [], ordinary: true, edges: $proof->edges, cost: $proof->cost);
	}
}
