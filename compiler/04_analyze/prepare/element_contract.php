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
	private bool $slot_access = false;
	private bool $removal = false;
	private bool $key_snapshot = false;

	/** CONSTRUCTOR */
	public function __construct(private generic_parameter_type $element, private ?type_definition $collection = null)
	{
	}

	/** METHODS */
	/** Only direct receiver parameters and exact typed slots use the erased convention. */
	private function receiver_name(ast_expression $e): bool
	{
		return $e instanceof ast_name_expression && $e->type_def() === $this->collection && $e->local_binding() instanceof ast_parameter_declaration;
	}

	/** Retain the current iteration key only if the body actually indexes with it. */
	private function index(ast_expression $e): bool
	{
		if (!$this->collection instanceof hash_type_definition) return $e->type_def() === type_registry::integer() && $this->expression($e);
		if (!$e instanceof ast_name_expression || $e->type_def() !== $this->collection->key_type) return false;
		if ($e->local_binding() instanceof ast_parameter_declaration) return true;
		if (!$e->local_binding() instanceof ast_produced_binding) return false;
		$this->key_snapshot = true;
		return true;
	}

	/** Restrict physical operations to prepared collection members and exact value transfers. */
	private function operation(ast_call_expression $call): bool
	{
		if (!$this->collection || isset($call->named)) return false;
		if (!$call->runtime_binding() && !$call->cardinality) return false;
		if (!$call->receiver) return in_array($call->name, ['count', 'empty'], true) && count($call->arguments) === 1 && $this->receiver_name($call->arguments[0]);
		if (!$this->receiver_name($call->receiver)) return false;
		$args = $call->arguments;
		if ($call->name === 'remove') $this->removal = true;
		if ($call->name === 'resize') $this->slot_access = true;
		if (in_array($call->name, ['has', 'remove'], true)) return count($args) === 1 && $this->index($args[0]);
		if (!$this->collection instanceof vector_type_definition) return false;
		return match ($call->name) {
			'capacity', 'clear', 'compact' => !$args,
			'reserve' => count($args) === 1 && $this->index($args[0]),
			'resize' => count($args) === 2 && $this->index($args[0]) && $args[1]->type_def() === $this->element && $this->expression($args[1]),
			default => false,
		};
	}

	/** Consume a settled statement in the original preparation traversal. */
	public function observe(ast_statement $s): bool
	{
		++$this->cost;
		if ($this->collection) {
			if ($this->collection instanceof vector_type_definition && $this->collection->element_type !== $this->element) {
				return $s instanceof ast_return_statement && $s->value instanceof ast_index_expression
					&& ($inner = $s->value->receiver) instanceof ast_index_expression && $this->receiver_name($inner->receiver)
					&& $this->index($inner->index) && $this->index($s->value->index);
			}
			if ($s instanceof ast_call_statement) return $s->value instanceof ast_call_expression && $this->operation($s->value);
			if ($s instanceof ast_index_assignment || $s instanceof ast_append_statement) {
				++$this->slots;
				return $this->receiver_name($s->receiver) && ($s instanceof ast_index_assignment ? $this->index($s->index)
					: $this->collection instanceof vector_type_definition) && $s->value->type_def() === $this->element && $this->expression($s->value);
			}
			if ($s instanceof ast_foreach_statement) {
				++$this->slots;
				return $this->receiver_name($s->source_value) && !$s->keys_only && $s->value === $s->destination && $s->conversion === value_conversion::identity;
			}
			if ($s::class === ast_local_declaration::class && $s->type_def() === type_registry::integer())
				return $s->initializer && $this->expression($s->initializer);
			if ($s instanceof ast_return_statement && !$s->value) return true;
		}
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
		if ($this->collection && $value instanceof ast_index_expression) {
			$this->slot_access = true;
			return $this->receiver_name($value->receiver) && $this->index($value->index);
		}
		if ($this->collection && $value instanceof ast_call_expression && $this->operation($value)) return true;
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
			if ($this->collection && $p->type_def() === $this->collection && $p->mode !== passing_mode::value) {
				$inputs[] = count($binders);
				$worker = false;
				continue;
			}
			if ($p->mode === passing_mode::reference) return null;
			if ($p->mode !== passing_mode::value) $worker = false;
			$slot = array_search($p->type_def(), $binders, true);
			if ($slot === false && ($p->mode !== passing_mode::value ||
				!in_array($p->type_def(), [type_registry::integer(), type_bool::instance()], true))) return null;
			$inputs[] = $slot === false ? -1 : $slot;
		}
		// Header operations never materialize an element. Isolated stores can still use a retained slot provider.
		$header = $this->collection instanceof vector_type_definition && $this->collection->element_type === $type
			&& !$this->slot_access && !$this->slots && !$this->edges && !in_array(0, $inputs, true) && $fn->return_type_def() !== $type;
		if (!$header && $this->collection instanceof vector_type_definition && count($fn->body()->statements) === 1
			&& ($primitive = generic_vector_op::prepare($fn)) && !isset($primitive->uses['read'])) return $primitive;
		if ($this->collection && !in_array($fn->return_type_def(), [$type, type_registry::integer(), type_bool::instance(), type_void::instance()], true)) return null;
		if (!shared_generic_plan::fits($this->slots)) return null;
		return new shared_generic_plan($fn->name(), $inputs, $result, null, null, null, [], [], [],
			$worker, null, [], ordinary: true, edges: $this->edges, cost: $this->cost,
			storage_only: !$this->collection && !$this->replacement && !$type->promises(Generic_Capabilities::INTEGER),
			fixed_result: $fn->return_type_def() !== $type, removal: $this->removal, key_snapshot: $this->key_snapshot,
			collection: match (true) {
				$header => 'header',
				$this->collection instanceof hash_type_definition => 'hash',
				$this->collection instanceof vector_type_definition => $this->collection->element_type === $type ? 'vector' : 'rows',
				default => null,
			});
	}

	/** STATIC METHODS */
	/** Qualify a receiver by its declared binders, independently of the concrete application. */
	public static function receiver(ast_function_declaration $fn): ?type_definition
	{
		$first = $fn->parameters[0] ?? null;
		if (!$first || $first->mode === passing_mode::value) return null;
		$type = $first->type_def();
		$args = array_values($fn->generic_arguments);
		if ($type instanceof vector_type_definition && $args === [$type->element_type]) return $type;
		if ($type instanceof vector_type_definition && $type->element_type instanceof vector_type_definition
			&& $args === [$type->element_type->element_type]) return $type;
		if ($type instanceof hash_type_definition && $args === [$type->value_type, $type->key_type]) return $type;
		return null;
	}
}
