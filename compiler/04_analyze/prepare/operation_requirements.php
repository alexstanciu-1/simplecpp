<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/scratch_requirements.php';

/** Collect physical obligations of prepared operations for one symbolic body.
 * No expression dispatch or capability decisions belong here. Only the settled
 * range requirements and ordered bindings are published to callers. */
final class operation_requirements
{
	/** PROPERTIES */
	public private(set) shared_scratch $scratch;
	/** @var list<generic_call_edge> Ordered substitutions at each prepared call. */
	public private(set) array $edges = [];
	/** @var list<array{?type_definition,ast_expression}> Null denotes the declaring function's return type. */
	private array $constants = [];
	/** @var list<int> Storage operations needing a descriptor. */
	public private(set) array $required = [];
	/** @var list<int> Private copies in a plain relay if a child later requires projections. */
	public private(set) array $relay_slots = [];
	/** @var array<int,true> Written value parameters, indexed in declaration order. */
	public private(set) array $writes = [];

	/** CONSTRUCTOR */
	public function __construct()
	{
		$this->scratch = new shared_scratch();
	}

	/** METHODS */
	public function storage(int $position /** uint32 */): void
	{
		$this->required[] = $position;
	}

	public function relay(int $position /** uint32 */): void
	{
		$this->relay_slots[] = $position;
	}

	public function call(generic_call_edge $edge): void
	{
		$this->edges[] = $edge;
	}

	/** A write through a forwarded reference has the same obligation as a local assignment. */
	public function write_parameter(ast_parameter_declaration $parameter): void
	{
		if ($parameter->mode === passing_mode::value && !isset($this->writes[$parameter->id])) $this->scratch->reserve();
		$this->writes[$parameter->id] = true;
	}

	/** Only a checked conversion can restrict a binder. Word operands and compound RHS values stay independent. */
	public function constant_range(ast_expression $value, ?type_definition $target): void
	{
		if (!$value->constant_known()) return;
		$constant = $value->constant();
		if (is_int($constant) && ($constant < 0 || $constant > type_registry::INTEGER_COMMON_MAX))
			$this->constants[] = [$target, $value];
	}

	/** Resolve inferred return targets only after the body has settled.
	 * @param array<int|string,type_definition> $binders
	 * @return array<int,array<int,integer_range_requirement>> */
	public function ranges(array $binders, type_definition $result): array
	{
		$ranges = [];
		foreach ($this->constants as [$type, $value]) {
			$type ??= $result;
			if (!$type instanceof generic_parameter_type) continue;
			$slot = array_search($type, $binders, true);
			if (!is_int($slot)) throw new \LogicException('Missing integer binder for checked conversion');
			$ranges[$slot][$value->constant()] ??= new integer_range_requirement($value->constant(), $type->name, $value);
		}
		return $ranges;
	}

	/** STATIC METHODS */
	/** Closed local values use the same storage as in an ordinary function.
	 * Closed collection owners retain their ordinary initializer calls and lifetime. */
	public static function local_storage(type_definition $type): bool
	{
		if (Generic_Capabilities::symbolic($type)) return false;
		return $type->scalar_kind() !== null || Resolved_Value::record_layout($type) !== null
			|| $type instanceof application_collection_type || $type instanceof callable_signature_source;
	}
}
