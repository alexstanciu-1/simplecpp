<?php

declare(strict_types=1);
namespace scpp\compiler;

/** The use of a settled occurrence or the boundary of its lexical lifetime. */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::OPERATIONS, Responsibility::EVALUATION)]
#[MigrationPending('M04')]
enum demand_kind
{
	case input;
	case output;
	case delivery;
	case mutation;
	case probe;
	case key_hash;
	case binary;
	case cast;
	case owner_result;
	case initializer;
	case literal;
	case callable_use;
	case lambda_entry;
	case lambda_exit;
	case block_begin;
	case block_end;
	case statement_begin;
	case statement_end;
	case branch_test;
	case arm_conversion;
	case return_conversion;
	case yield_value;
	case base_call;
	case iteration;
	case handler;
	case alias;
	case local;
	case weak_release;
	case field_replace;
	case field_assign;
	case index_replace;
	case index_assign;
	case append;
	case write;
	case suspend;
	case discard_call;
	case return_value;

	/** These effects exclude worker execution under every binding, even inside a concrete closure. */
	public function excludes_worker(): bool
	{
		return match ($this) {
			self::output, self::handler, self::lambda_exit => true,
			default => false,
		};
	}
}

/** Preserve the original formation site without retaining the prepared tree in a caller. */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::GENERICS)]
#[Responsibilities(Responsibility::TYPES, Responsibility::CAPABILITIES)]
#[MigrationPending('M04')]
final class carrier_requirement
{
	private source_file $source;
	private int $offset /** uint32 */;

	public function __construct(private string $family, ast_node $site)
	{
		$this->source = $site->source();
		$this->offset = $site->byte_start();
	}

	public function require_public(type_definition $payload): void
	{
		if (!Generic_Capabilities::supports_integer($payload))
			throw new diagnostic($this->source, $this->offset, "Export requires an explicit $this->family payload guarantee for " . $payload->name);
	}

	/** The current shared ABI can carry a word. A published managed carrier requires its own layout. */
	public function check(type_definition|string $type): void
	{
		$name = $this->family . '<' . (is_string($type) ? $type : $type->diagnostic_name()) . '>';
		if (is_string($type)) throw new diagnostic($this->source, $this->offset, 'Unavailable shared carrier layout: ' . $name);
		if (type_registry::specialize($this->family, $type) === null)
			throw new diagnostic($this->source, $this->offset, 'Unavailable runtime specialization: ' . $name);
		if (!Generic_Capabilities::supports_integer($type))
			throw new diagnostic($this->source, $this->offset, 'Unavailable shared carrier layout: ' . $name);
	}
}

/**
 * Ordered uses in one symbolic body. Parallel lists keep one borrowed site per kind
 * without allocating an object per use. Nested lambdas share the enclosing generation.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::OPERATIONS, Responsibility::EVALUATION)]
#[MigrationPending('M04')]
final class body_demands
{
	/** PROPERTIES */
	/** @var demand_kind[] */
	public private(set) array $kinds /** list<demand_kind> */ = [];
	/** @var ast_node[] Native non-owning references to this body's occurrences. */
	public private(set) array $sites /** list<ast_node> */ = [];
	public private(set) ?ast_call_expression $terminal_write = null;
	public private(set) bool $excludes_worker = false;
	private bool $published = false;
	/** @var array<int,array<string,carrier_requirement>> Separate the checked and optional providers for one binder. */
	public private(set) array $carriers = [];

	/** @var list<type_definition> Source binder order includes enclosing method parameters. */
	private array $binders;
	private bool $exported;

	/** CONSTRUCTOR */
	public function __construct(ast_function_declaration $fn)
	{
		$owner = $fn->generic_method_origin ? array_values($fn->parent->generic_arguments) : [];
		$this->binders = [...$owner, ...array_values($fn->generic_arguments)];
		$this->exported = $fn->exported;
	}

	/** METHODS */
	/** Capture a symbolic carrier at its declaration without walking the body again. */
	public function carrier(type_definition $type, ast_node $site): void
	{
		if ($this->published) throw new \LogicException('Cannot extend published body demands');
		$protocol = $type->result_protocol();
		$payload = $protocol?->payload_type ?? Resolved_Value::optional_payload($type);
		if (!$payload) return;
		$slot = array_search($payload, $this->binders, true);
		if ($slot === false) return;
		$family = $protocol?->family ?? 'nullable';
		$requirement = $this->carriers[$slot][$family] ??= new carrier_requirement($family, $site);
		if ($this->exported) $requirement->require_public($payload);
	}

	public function record(demand_kind $kind, ast_node $site): void
	{
		if ($this->published) throw new \LogicException('Cannot extend published body demands');
		$this->kinds[] = $kind;
		$this->sites[] = $site;
		if ($kind->excludes_worker() || ($kind === demand_kind::local && !Mt_Rules::shared_local($site))) $this->excludes_worker = true;
	}

	public function publish(?ast_call_expression $terminal_write): void
	{
		if ($this->published) throw new \LogicException('Body demands already published');
		$this->terminal_write = $terminal_write;
		$this->published = true;
	}
}

/**
 * Publish requirements while visiting the selected operation, preserving its exact source occurrence.
 * Lowering binds providers after successful publication of the complete sequence.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::OPERATIONS, Responsibility::CAPABILITIES)]
#[MigrationPending('M04')]
trait Semantic_Requirements
{
	/** Preserve the use even when a previous occurrence has no implementation. */
	#[Migrated('M04')]
	#[Action('publish_input')]
	#[Consumes(Contract::SEMANTIC_FACTS)]
	#[Produces(Contract::SEMANTIC_OPERATION)]
	private function publish_input(ast_expression $value, bool $output = false, bool $delivery = false): void
	{
		$this->demands?->record($output ? demand_kind::output : ($delivery ? demand_kind::delivery : demand_kind::input), $value);
	}
}
