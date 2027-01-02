<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/scratch_requirements.php';

require_once __DIR__ . '/input_requirements.php';
require_once __DIR__ . '/call_requirements.php';
require_once __DIR__ . '/storage_requirements.php';
require_once __DIR__ . '/signature_requirements.php';

/**
 * Collect physical obligations at committed operations. Only the settled
 * range requirements and ordered bindings are published to callers.
 * Stage 3. Collect binder demands from admitted operations without a second semantic traversal.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::GENERICS)]
#[Responsibilities(Responsibility::PHYSICAL_RESOLUTION, Responsibility::RESOURCES)]
#[MigrationPending('M04')]
final class operation_requirements
{
	use Input_Requirements, Call_Requirements, Storage_Requirements, Signature_Requirements;

	/** PROPERTIES */
	private ?native_index_storage_type $vector_output = null;
	private bool $whole = false;
	private bool $ordinary_calls = false;
	/** @var array<int,true> Body-local ordinals whose complete row lives in a descriptor snapshot. */
	private array $row_snapshots = [];
	private int $cost = 0;
	private bool $replacement = false;
	/** @var array<int,true> Symbolic table types with writes in this body. */
	private array $entries = [];
	private bool $insertion = false;
	private bool $slot_access = false;
	private bool $buffer_layout = false;
	private bool $traversal = false;
	private bool $removal = false;
	private bool $key_snapshot = false;
	/** @var array<int,type_definition> Hash iteration keys for this shared candidate. */
	private array $iteration_keys = [];
	private bool $equality = false;
	private bool $presence = false;
	private bool $saved_return = false;

	public private(set) shared_scratch $scratch;
	/** @var list<generic_call_edge> Ordered substitutions at each prepared call. */
	public private(set) array $edges = [];
	/** @var array<string,typed_adapter_requirement> Direct specialized calls in first-use order. */
	public private(set) array $specializations = [];
	/** @var list<array{?type_definition,ast_expression}> Null denotes the declaring function's return type. */
	private array $constants = [];
	/** @var array<int,array{?type_definition,ast_expression}> First use of each provider. Zero denotes an unsupported transport. */
	public private(set) array $cast_providers = [];
	/** @var list<int> Storage operations needing a descriptor. */
	public private(set) array $required = [];
	/** @var list<int> Private copies in a plain relay if a child later requires projections. */
	public private(set) array $relay_slots = [];
	/** @var array<int,true> Written value parameters, indexed in declaration order. */
	public private(set) array $writes = [];

	/** CONSTRUCTOR */
	/** @param list<type_definition> $binders */
	private function __construct(private type_definition $element, private array $binders, private ?type_definition $collection, private ?record_projection $record = null)
	{
		$this->scratch = new shared_scratch();
	}

	/** METHODS */
	/** Stage 3. Count each prepared statement once for the shared body cost estimate. */
	#[Migrated('M04')]
	#[Action('count_statement')]
	#[Consumes(Contract::SEMANTIC_FACTS)]
	#[Produces(Contract::PHYSICAL_PLAN)]
	public function count_statement(): void
	{
		++$this->cost;
	}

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
		if ($edge->adapter) {
			$this->specializations[$edge->adapter->key()] = $edge->adapter;
			return;
		}
		$this->edges[] = $edge;
	}

	/** A write through a forwarded reference has the same obligation as a local assignment. */
	public function write_parameter(ast_parameter_declaration $parameter): void
	{
		// Lexical parameters belong to the invocation frame, not the enclosing declaration.
		if ($parameter->parent instanceof ast_lambda_expression) return;
		if ($parameter->mode === passing_mode::value && !isset($this->writes[$parameter->id])) $this->scratch->reserve();
		$this->writes[$parameter->id] = true;
	}

	/** The selected conversion identifies the descriptor side. Keep the complete
	 * operation so carrier extraction cannot be mistaken for a plain word cast. */
	public function cast(ast_cast_expression $cast): void
	{
		$source = $cast->operand->type_def();
		$target = $cast->type_def();
		$this->conversion($cast->operand, $cast->conversion(), $target);
		if (!Generic_Capabilities::symbolic($source) && !Generic_Capabilities::symbolic($target)) return;
		// Widening a computed Integer first materializes the provider result. Addressable
		// names and fields already supply the word source to element_word().
		if ($this->record && $cast->conversion() === value_conversion::integer_widen
			&& !record_projection::word_address($cast->operand) && $this->scratch->new_backing(null, false))
			$this->scratch->reserve();
		// Extraction uses the payload's integer operations while the wrapper owns the state check.
		$operation = $cast->conversion();
		if (($operation & value_conversion::EXTRACT) && self::integer_carrier($source)) {
			$source = $source->operand_payload();
			$operation &= ~value_conversion::EXTRACT;
		}
		$provider = match ($operation) {
			value_conversion::integer_checked, value_conversion::identity => $target,
			value_conversion::integer_widen => $source,
			default => null,
		};
		$this->cast_providers[$provider ? spl_object_id($provider) : 0] ??= [$provider, $cast];
	}

	/** Only a checked conversion can restrict a binder. Word operands and compound RHS values stay independent. */
	public function conversion(ast_expression $value, int $conversion /** uint16 */, ?type_definition $target): void
	{
		if ($target && ($conversion & value_conversion::WRAP) && self::integer_carrier($target)) {
			$target = $target->operand_payload();
			$conversion &= ~value_conversion::WRAP;
			if ($conversion === value_conversion::integer_checked)
				$this->cast_providers[spl_object_id($target)] ??= [$target, $value];
		}
		if ($conversion !== value_conversion::integer_checked || !$value->constant_known()) return;
		if ($target !== null && !$target instanceof generic_parameter_type) return;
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
	/** Existing word and fixed descriptor conventions remain available. A closed
	 * result with independent ordinary storage needs no projected output places. */
	public static function ordinary_result(type_definition $type, bool $pending = false): bool
	{
		if ($type->return_behavior() !== return_behavior::value || Physical_Storage::direct_field_word($type)
			|| (!$pending && Physical_Storage::binding_position($type, []) !== null)) return false;
		$payload = $type->result_protocol()?->payload_type ?? Resolved_Value::payload($type);
		return ($payload && self::local_storage($payload)) || self::projected_payload($type) !== null
			|| self::integer_carrier($type);
	}

	/** Integer wrappers share a normalized word while the binder controls payload delivery. */
	public static function integer_carrier(type_definition $type): bool
	{
		return $type instanceof symbolic_nullable_type || self::integer_result($type);
	}

	/** A checked integer result also carries the exception alternative. */
	public static function integer_result(type_definition $type): bool
	{
		return $type instanceof symbolic_result_type;
	}

	/** The enclosing carrier has an ordinary layout. Its compact payload retains its own descriptor. */
	public static function projected_payload(type_definition $type): ?record_type_definition
	{
		$payload = $type->result_protocol()?->payload_type ?? Resolved_Value::implicit_nullable_payload($type);
		return $payload instanceof record_type_definition && Type_Resolution::open_vector_carrier($payload) ? $payload : null;
	}

	/** A complete inline layout or normalized scalar can
	 * travel as one ordinary address. A symbolic input still needs its binder. */
	public static function ordinary_parameter(type_definition $type): bool
	{
		if (Generic_Capabilities::symbolic($type)) return false;
		if ($type instanceof stored_callable_source) return true;
		if ($type instanceof nullable_record_type_definition && nullable_record_type_definition::reserved_owner($type->payload_type)) return true;
		if (Physical_Storage::normalized_word_slot($type) || self::nullable_word($type)) return true;
		if (Physical_Storage::binding_position($type, []) !== null) return false;
		return Resolved_Value::record_layout($type) === $type
			|| (Resolved_Value::record_owner($type) && Type_Resolution::lexical_value_transport($type));
	}

	/** Closed local values use the same storage as in an ordinary function.
	 * Closed collection owners retain their ordinary initializer calls and lifetime. */
	public static function local_storage(type_definition $type): bool
	{
		if (Generic_Capabilities::symbolic($type)) return self::integer_carrier($type);
		if ($type instanceof carrier_type_definition) {
			$payload = $type->result_protocol()?->payload_type ?? Resolved_Value::payload($type);
			if ($payload && self::local_storage($payload)) return true;
		}
		return $type->scalar_kind() !== null || Resolved_Value::record_layout($type) !== null
			|| $type instanceof application_collection_type || $type instanceof callable_signature_source
			|| ($type instanceof dense_storage_type && $type instanceof private_value_transfer_type);
	}
}
