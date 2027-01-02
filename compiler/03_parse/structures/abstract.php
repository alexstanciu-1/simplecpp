<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Fixed input types and arity after the caller has selected a source or published signature. */
interface call_inputs
{
	public function parameter_type(int $index /** uint32 */): type_definition;
	public function accepts_argument_count(int $supplied /** uint32 */): bool;
}

/** Source parameter modes and typed tails remain declared when a generic binding substitutes types. */
interface argument_signature extends call_inputs
{
	public function input_mode(int $index /** uint32 */): passing_mode;
	public function variadic_slot(): ?int /** uint32|null */;
}

/** A labeled call may omit a fixed input only when its declaration supplies a default. */
interface named_argument_signature extends argument_signature
{
	/** @var ast_parameter_declaration[]|ast_instance_field[] */
	public array $parameters /** list<ast_parameter_declaration>|list<ast_instance_field> */ {
		get;
	}

	public function requires_fixed_argument(int $index /** uint32 */): bool;
}

/** Ordinary method selected for a syntax operation during preparation. */
trait prepared_collection_site
{
	public private(set) ?ast_call_expression $collection_call = null;

	public function select_collection_call(ast_call_expression $call): void
	{
		$this->collection_call = $call;
	}
}

/** A contributed member observes its authored declaration for token and import lookup. */
trait trait_member_origin
{
	/** @var \WeakReference<ast_trait_declaration>|null */
	private ?\WeakReference $trait_origin = null;

	public function bind_trait_origin(ast_trait_declaration $origin): void
	{
		$this->trait_origin = \WeakReference::create($origin);
	}

	public function member_origin(): ?ast_trait_declaration
	{
		if ($this->trait_origin === null) return null;
		return $this->trait_origin->get() ?? throw new \LogicException('Trait lexical source expired');
	}
}

/** Declared visibility of a static property or constant; native uint8. */
enum member_visibility: int
{
	case public = 0;
	case protected = 1;
	case private = 2;
}

/** Parameter transport intent; native uint8. Reference binds exact stable storage without conversion. */
enum passing_mode: int
{
	case value = 0;
	case reference = 1;
	case readonly_reference = 2;

	/** Spell a callable input with its reference qualification in source or native type syntax. */
	public function qualify(string $type): string
	{
		return match ($this) {
			self::value => $type,
			self::reference => $type . '&',
			self::readonly_reference => 'const ' . $type . '&',
		};
	}
}

/**
 * Syntax ownership only; semantic references never become parent links.
 *
 * Source syntax:
 * ```text
 * echo 8;
 * ```
 * The statement spans all three tokens; its integer child spans only the token 8.
 */
abstract class ast_node
{
	/** STATIC PROPERTIES */
	/** @var \WeakMap<ast_node,\WeakReference<ast_node>>|null The entry survives parent expiry to enforce single attachment. */
	private static ?\WeakMap $observed_parents = null;

	/** PROPERTIES */
	/** Inclusive token position. */
	public private(set) int $start /** uint32 */;
	/** Exclusive token position; functions settle at body completion. */
	public private(set) int $end /** uint32 */;
	/** Null at the file root, before attachment or after an observed parent expires. */
	public private(set) ?ast_node $parent = null {
		get => $this->parent ?? (self::$observed_parents[$this] ?? null)?->get();
	}

	/** CONSTRUCTOR */
	/**
	 * Validate token boundaries while allowing a function end to settle after its body.
	 *
	 * $start: token position.
	 * $end: exclusive token position.
	 */
	public function __construct(int $start /** uint32 */, int $end /** uint32 */,
		bool $defer_end = false)
	{
		if (($start < 0) || ($end < $start)) {
			throw new \InvalidArgumentException('Invalid AST token range');
		}
		$this->start = $start;
		if (!$defer_end) {
			$this->end = $end;
		}
	}

	/** METHODS */
	/** Publish the token boundary after a deferred body has been validated. */
	protected function settle_end(int $end): void
	{
		$this->end = $end;
	}

	/** Attach exactly once; permit bottom-up construction but reject ownership cycles. */
	public function attach(ast_node $parent, bool $observe = false): void
	{
		if (($this instanceof ast_file_node) || isset($this->parent) || isset(self::$observed_parents[$this])) {
			throw new \LogicException('AST parent is already settled');
		}
		$ancestor = $parent;
		while (true)
		{
			if ($ancestor === $this) {
				throw new \LogicException('AST ownership cycle');
			}
			if (!isset($ancestor->parent)) {
				break;
			}
			$ancestor = $ancestor->parent;
		}
		if ($observe) {
			self::$observed_parents ??= new \WeakMap();
			self::$observed_parents[$this] = \WeakReference::create($parent);
		} else {
			$this->parent = $parent;
		}
	}

	/** Install this constructor's lexical edges together. Null denotes an omitted child.
	 * @param list<?ast_node> $children
	 */
	final protected function attach_children(array $children /** list<?ast_node> */): void
	{
		$completed = 0;
		try {
			foreach ($children as $child) {
				$child?->attach($this, observe: true);
				++$completed;
			}
		} catch (\Throwable $error) {
			foreach ($children as $child) {
				if ($completed-- === 0) break;
				if ($child !== null) unset(self::$observed_parents[$child]);
			}
			throw $error;
		}
	}

	/** Source queries walk ownership; ordinary semantic work uses named node fields. */
	public function root(): ast_file_node
	{
		$node = $this;
		while (!($node instanceof ast_file_node)) {
			$node = $node->parent ?? throw new \LogicException('AST node is not attached to a file');
		}
		return $node;
	}

	/** Token and import owner; a contributed member switches lexical roots at its boundary. */
	public function lexical_root(): ast_file_node
	{
		$node = $this;
		while (!($node instanceof ast_file_node)) {
			if ($node instanceof ast_function_declaration && ($file = $node->generic_method_source()) !== null) return $file;
			if (($node instanceof ast_function_declaration || $node instanceof ast_instance_field || $node instanceof ast_literal_declaration) && ($origin = $node->member_origin()) !== null) {
				return $origin->root();
			}
			$node = $node->parent ?? throw new \LogicException('AST node is not attached to a file');
		}
		return $node;
	}

	public function source(): source_file
	{
		return $this->lexical_root()->tokens->source;
	}

	/** Return: source byte offset. */
	public function byte_start(): int /** uint32 */
	{
		return $this->lexical_root()->byte_at($this->start);
	}

	/**
	 * Recover the exclusive source-byte end from the final token or an empty-span anchor.
	 *
	 * Return: exclusive source byte offset.
	 */
	public function byte_end(): int /** uint32 */
	{
		$root = $this->lexical_root();
		if ($this->start === $this->end) {
			return $root->byte_at($this->start);
		}
		$token = $root->tokens->tokens[$this->end - 1];
		return $token->offset + $token->length;
	}

	/** Recover exact source bytes with one ownership walk; trivia between tokens is retained. */
	public function source_text(): string
	{
		$root = $this->lexical_root();
		$start = $root->byte_at($this->start);
		if ($this->start === $this->end) {
			return '';
		}
		$last = $root->tokens->tokens[$this->end - 1];
		return substr($root->tokens->source->content, $start, $last->offset + $last->length - $start);
	}
}

/** Declaration families that can share a duplicate chain for the same symbol key. */
enum declaration_duplicate_category: int /** uint8 */ {
	case local_binding = 1;
	case type_declaration = 2;
	case global_declaration = 3;
	case instance_field = 4;
	case enum_case = 5;
	case constant_declaration = 6;
	case function_declaration = 7;
}

/**
 * Supplies a declaration's local lookup key; index owners add category prefixes.
 *
 * Example: function ping(): void {} supplies ping, while its file index uses func:ping.
 * Qualified symbol keys are separate from the short scope-local declaration key.
 */
interface ast_declaration_interface {
	public function name(): string;
	public function declaration_key(): string;
	public function symbol_key(): string;
	public function duplicate_category(): declaration_duplicate_category;
	public function duplicate_element(): ?ast_declaration_interface;
	public function link_duplicate(ast_declaration_interface $duplicate_element): void;
	public function clear_duplicate(): void;
}

/** Lexical name location for diagnostics, including a catch binding used as the first declaration. */
interface ast_declaration_site
{
	public function name(): string;
	public function name_position(): int /** uint32 */;
	public function lexical_root(): ast_file_node;
}

/** A declaration in the file inventory, including published members and the implicit entry. */
interface ast_file_declaration extends ast_declaration_interface, ast_declaration_site
{
}

/** Lexically owned function, constant or static property declared inside a record. */
interface ast_record_member extends ast_file_declaration
{
	public function attach(ast_node $parent): void;
}

/** One source fragment in the ordered parts of an interpolated string. */
interface ast_interpolation_part
{
	public function attach(ast_node $parent): void;
	public function reset_preparation(): void;
}

/** An authored or parser-produced output slot in a take expression. */
interface ast_take_output
{
	public function attach(ast_node $parent): void;
	public function reset_preparation(): void;
}

/** Resolve a prepared name without pinning a declaration replaced by a later edit. */
interface prepared_name_target
{
	public function bound_name(): ?name_binding;
}

/** Locals, cases and runtime constants are already their own resolved identity. */
trait direct_name_target
{
	public function bound_name(): name_binding
	{
		return $this;
	}
}

/** Identity of a prepared value name, including runtime constants such as STR_PAD_LEFT. */
interface name_binding extends prepared_name_target
{
	public function symbol_key(): string;
}

/** Prepared local initializer or assignment fact; known null is distinct from an unknown value. */
interface local_scalar_fact
{
	public function constant(): int|float|bool|null /** int64|float64|bool|null */;
	public function constant_known(): bool;
}

/** Local callable values and explicit wait producers carry identity for indirect invocation. */
trait indirect_call_target
{
	public function direct_signature(): ?callable_signature
	{
		return null;
	}
}

/** Shared mutable body storage contract for local declarations and by-value parameters. */
interface ast_local_binding extends prepared_call_target, local_scalar_fact, ast_declaration_interface, ast_declaration_site, name_binding {
	public function storage_id(): int /** uint32 */;
	public function ordinary_storage(): bool;
	public function type_def(): type_definition;
}

/**
 * Shared declaration identity; visibility and type facts stay with their specific owners.
 *
 * PHP-flavor declarations:
 * ```text
 * $value int = 3;
 * function ping(): void {}
 * ```
 * The trait supplies short/namespace identity and a derived name; local type and function return facts have different owners.
 */
trait ast_declaration
{
	public private(set) string $short_name;
	/** Canonical namespace path without leading/trailing separator; null denotes the source root. */
	public private(set) ?string $namespace;
	/**
	 * Next erroneous same-key declaration; only the declaring scope publishes this chain.
	 * Native non-owning; declaring scope maintains the link.
	 */
	protected ?ast_declaration_interface $duplicate_element = null;

	public function duplicate_element(): ?ast_declaration_interface
	{
		return $this->duplicate_element;
	}

	/** The declaring scope links unchained declarations after successful collection, with no active readers. */
	public function link_duplicate(ast_declaration_interface $duplicate_element): void
	{
		if (!($this instanceof ast_declaration_interface) || ($this->duplicate_element !== null)
			|| ($duplicate_element === $this) || ($duplicate_element->duplicate_element() !== null)
			|| ($duplicate_element->duplicate_category() !== $this->duplicate_category())
			|| ($duplicate_element->symbol_key() !== $this->symbol_key())) {
			throw new \LogicException('Invalid duplicate declaration link');
		}
		$this->duplicate_element = $duplicate_element;
	}

	/** Publication-only reset; other indexes must never mutate the declaring scope chain. */
	public function clear_duplicate(): void
	{
		$this->duplicate_element = null;
	}

	/** Qualified identity without a root marker; local variables keep a null namespace. */
	public function name(): string
	{
		return $this->namespace === null ? $this->short_name : $this->namespace . '\\' . $this->short_name;
	}

	/** Default local key; neither a declaration category nor a namespace is included. */
	public function declaration_key(): string
	{
		return $this->short_name;
	}
}

/** The closure owns one body node, either a value expression or an authored block. */
interface ast_closure_body
{
	public int $end /** uint32 */ {
		get;
	}
	public function attach(ast_node $parent): void;
}

/** Operation requested by a consumer of a prepared occurrence. */
enum expression_request
{
	case read_value;
	case borrow_value;
	case select_destination;
	case construct_value;
	case discard_expression;
}

/** Caller demand is independent of the access a producer can supply. */
enum expression_use
{
	case discard;
	case void_return;
	case value;
	case condition;
	case replacement;
	case update;
	case readonly_reference;
	case mutable_reference;
	case construction;

	/** The consumer requests construction explicitly, even when the destination type is inferred. */
	public function request(): expression_request
	{
		return match ($this) {
			self::value, self::condition => expression_request::read_value,
			self::readonly_reference, self::mutable_reference => expression_request::borrow_value,
			self::replacement, self::update => expression_request::select_destination,
			self::construction => expression_request::construct_value,
			self::discard, self::void_return => expression_request::discard_expression,
		};
	}

	/** A void return demands no value on every normal path, while discard also accepts values. */
	public function allows_void(): bool
	{
		return $this->request() === expression_request::discard_expression;
	}

	/** Destination selection checks each normal arm independently of value delivery. */
	public function selects_destination(): bool
	{
		return $this->request() === expression_request::select_destination;
	}

	public function selects_slot(): bool
	{
		$request = $this->request();
		return $request === expression_request::select_destination || $request === expression_request::borrow_value;
	}

	/** Only value delivery needs a common arm type. Conditions convert each arm independently. */
	public function joins_values(): bool
	{
		return match ($this->request()) {
			expression_request::read_value => $this !== self::condition,
			expression_request::construct_value => true,
			default => false,
		};
	}

	/** A continued write reuses its destination. A void return must still reject a value result. */
	public function consumes_assignment_result(): bool
	{
		return $this !== self::discard && !$this->selects_destination();
	}
}

/** Result representation for an occurrence whose storage depends on a projected signature. */
enum projected_delivery
{
	case whole_row;
	case split_row;
	case owner;
	case local_owner;
	case owner_argument;
	case fixed_argument;
}

/** Storage evidence for a prepared occurrence. Borrow checks still validate type, lifetime and escape. */
enum expression_access
{
	case detached;
	case replaceable;
	/** A checked projection lends an interior place only for the current mutation. */
	case scoped_element;
	case readonly_slot;
	case mutable_slot;

	public function can_replace(): bool
	{
		return $this === self::replaceable || $this === self::scoped_element || $this === self::mutable_slot;
	}

	public function can_borrow(bool $readonly): bool
	{
		return $this === self::mutable_slot || ($readonly && $this === self::readonly_slot);
	}
}

/** How a record receiver obtains its owner before projecting a field or calling a method. */
enum receiver_lifetime
{
	case slot;
	case temporary;
	case returned;
	case locked;
}

/** These producers finish publishing their inputs during ordinary preparation.
 * Delivery to a particular destination can still require a physical operation. */
trait published_inputs
{
	public function inputs_published(): bool
	{
		return true;
	}
}

/** Literal producers can prove that evaluating and discarding their value loses no observable work. */
trait literal_evaluation
{
	use published_inputs;

	/** Evaluation may fail but must leave any previously selected inline storage in place. */
	public function observe_storage(Storage_Stability $proof): bool
	{
		return true;
	}

	public function is_effect_free_literal(): bool
	{
		return $this->type_def()->copy_has_no_observable_effects();
	}
}

/**
 * Base for value-producing source syntax; parsing preserves intent while preparation resolves its meaning.
 *
 * Value syntax:
 * ```text
 * return 8;
 * ```
 * Only 8 is the expression; the enclosing return is a statement.
 */
abstract class ast_expression extends ast_node implements ast_closure_body
{
	/** Prepared fact: the acquisition convention is independent of writable access. */
	public private(set) ?projected_delivery $projection = null;

	/** Prepared fact: access is independent of the type and constant value of a read. */
	public private(set) expression_access $access = expression_access::detached;

	/** Prepared fact: checked projection selected for this occurrence as an arrow receiver. */
	public ?nullable_type_definition $member_borrow = null;
	/** Prepared fact: the selected payload must stay alive after its carrier can change or expire. */
	public bool $retain_member_borrow = false;

	/** Prepared fact: exact payload requested by a required operand use. */
	private ?type_definition $required_payload = null;

	/** Prepared fact: outer storage checked before this occurrence supplies its nullable value. */
	public private(set) ?aggregate_result_type_definition $checked_result = null;

	/** Prepared fact: a dominating presence test still applies to this occurrence's storage. */
	public private(set) bool $nullable_present = false;

	/** Prepared fact: this condition uses the owned byte sequence directly. */
	public private(set) bool $byte_truth = false;

	/** Prepared fact: canonical value type; null until preparation succeeds. */
	protected ?type_definition $type_def = null;
	/** Prepared fact: scalar payload; constant_known distinguishes a known null from an unknown value. */
	protected int|float|bool|null $constant /** int64|float64|bool|null */ = null;
	/** Prepared fact: scalar payload is known; false for strings, unknown values, and before preparation or after reset. */
	protected bool $constant_known = false;

	public function type_def(): type_definition
	{
		return $this->type_def ?? throw new \LogicException('Expression type is not settled');
	}

	/** Only a projected boolean alternative can replace ordinary truth on failure. */
	public function has_projected_sentinel(): bool
	{
		return $this->checked_result?->projection->has_sentinel() ?? false;
	}

	/** Delegate the admitted operation to the exact success type, retaining the original storage contract. */
	public function project_result_payload(): type_definition
	{
		$type = $this->type_def();
		if ($type->result_protocol()?->success_payload() !== null) {
			$this->checked_result = $type;
			$this->access = expression_access::detached;
			$this->type_def = $type->payload_type;
		}
		return $this->type_def();
	}

	public function prove_presence(): void
	{
		if (value_projection::resolve($this->type_def()) === value_projection::nullable) $this->nullable_present = true;
	}

	/** A producer can narrow the possible runtime kinds of a successful value. */
	public function possible_kinds(): int /** uint16 */
	{
		return kind_support::possible($this->type_def());
	}

	/** Existing slots and explicit transfers override the default construction of a fresh value. */
	public function value_delivery(): value_delivery
	{
		return value_delivery::construct;
	}

	/** Computed handles need a snapshot unless the producer can lend its actual slot. */
	public function receiver_lifetime(): receiver_lifetime
	{
		return receiver_lifetime::temporary;
	}

	/** Construction producers report whether their destination is initialized in place. */
	public function constructs_inline_record(): bool
	{
		return false;
	}

	public function member_type(): type_definition
	{
		return $this->member_borrow?->payload_type ?? $this->type_def();
	}

	/** Select byte truth for the stored value. Carrier conditions own their payload access. */
	public function settle_byte_truth(type_definition $operand): void
	{
		$this->byte_truth = $this->type_def() === $operand;
	}

	public function prepare_member_borrow(): void
	{
		$type = $this->type_def();
		if ($type->result_protocol() !== null) {
			throw new diagnostic($this->source(), $this->byte_start(), 'Extract the result payload before member access');
		}
		if (Resolved_Value::optional_payload($type) !== null) $this->member_borrow = $type;
	}

	/** Select a checked collection view without changing the receiver's storage type. */
	public function prepare_collection_borrow(): type_definition
	{
		$type = $this->type_def();
		$payload = Resolved_Value::implicit_nullable_payload($type);
		if ($payload instanceof index_read_type || ($payload instanceof published_collection_application && $payload->standard_arguments() !== null)) {
			$this->prepare_member_borrow();
		}
		return $this->member_type();
	}

	/** Admit an exact value while preserving the original type for storage and extraction. */
	public function prepare_exact_operand(type_definition $required): bool
	{
		$type = $this->type_def();
		if ($type === $required) return true;
		if (Resolved_Value::implicit_nullable_payload($type) !== $required) return false;
		$this->required_payload = $required;
		return true;
	}

	/** Bind the already admitted payload of an explicit formatting cast. */
	public function settle_formatter_payload(type_definition $payload): void
	{
		if ($payload !== $this->value_type()) throw new \LogicException('Formatter payload does not match the selected operand');
		$this->required_payload = $payload;
	}

	/** Type seen by an operation after its prepared value read. */
	public function operand_type(): type_definition
	{
		return $this->required_payload ?? $this->type_def();
	}

	/** Transport for an exact operand use. */
	public function operand_conversion(): int /** uint16 */
	{
		return value_conversion::identity | ($this->required_payload === null ? 0 : value_conversion::EXTRACT);
	}

	/** True only for a place anchored in ordinary local or borrowed parameter storage. */
	public function ordinary_storage(): bool
	{
		return false;
	}

	/** A scoped interior projection or replacement recipe cannot establish a caller-owned origin. */
	public function reference_origin(): ?ast_local_binding
	{
		return null;
	}

	/** Normal completion may produce a value, complete without one, or be impossible. */
	public function completion(): return_behavior
	{
		return $this->type_def()->return_behavior();
	}

	/** A second consumer must agree with the producer's representation. */
	public function publish_projection(projected_delivery $delivery): void
	{
		if ($this->projection !== null && $this->projection !== $delivery)
			throw new \LogicException('Conflicting projected delivery');
		$this->projection = $delivery;
	}

	/** Publish access only after preparation proves that the selected storage supports it. */
	public function select_access(expression_access $access): void
	{
		if ($this->access !== expression_access::detached || $access === expression_access::detached
			|| $this->completion() !== return_behavior::value) {
			throw new \LogicException('Invalid expression access transition');
		}
		$this->access = $access;
	}

	/** A checked view no longer denotes the original slot, even when both share a representation. */
	protected function detach_access(): void
	{
		$this->access = expression_access::detached;
	}

	/** Evaluation may fail but must leave any previously selected inline storage in place. */
	public function preserves_inline_storage(): bool
	{
		return (new Storage_Stability(storage_interval::selection))->observe($this);
	}

	/** A receiver projects through its storage without materializing a detached value. */
	public function observe_receiver(Storage_Stability $proof): bool
	{
		return $this->observe_storage($proof);
	}

	/** Unclassified operations cannot preserve a live interior borrow. */
	public function observe_storage(Storage_Stability $proof): bool
	{
		return $proof->effect(storage_effect::unknown);
	}

	/** An unclassified producer must still provide a physical binding. */
	public function inputs_published(): bool
	{
		return false;
	}

	/** Return bytes only for an effect-free, statically available value with the requested conversion. */
	public function static_bytes(int $conversion /** uint16 */): ?string
	{
		return null;
	}

	/** A direct local read performs no invocation, conversion or guarded projection. */
	public function direct_local_read(): bool
	{
		return false;
	}

	/** A known result alone says nothing about operand effects, failure or retirement. */
	public function is_effect_free_literal(): bool
	{
		return false;
	}

	/** Only a delegated operand needs extraction. Strong owners keep their handle identity. */
	public function operator_extraction(): int /** uint16 */
	{
		$type = $this->type_def();
		return $type->operand_payload() === $type ? 0 : value_conversion::EXTRACT;
	}

	/** Operator/conversion view of one payload layer; the stored expression type remains unchanged. */
	public function value_type(): type_definition
	{
		return $this->type_def()->operand_payload();
	}

	public function constant(): int|float|bool|null /** int64|float64|bool|null */
	{
		$this->type_def();
		return $this->constant;
	}

	public function constant_known(): bool
	{
		$this->type_def();
		return $this->constant_known;
	}

	/** Set occurrence facts once; $known preserves null as a value independently of readiness. */
	protected function settle_value(type_definition $type, int|float|bool|null|constant_evaluation $constant /** int64|float64|bool|null|constant_evaluation */, bool $known = false): void
	{
		if ($this->type_def !== null) {
			throw new \LogicException('Expression is already prepared');
		}
		$this->type_def = $type;
		$this->constant = $constant === constant_evaluation::unavailable ? null : $constant;
		$this->constant_known = $constant !== constant_evaluation::unavailable && ($known || ($constant !== null));
	}

	/** Clear operand-use and value facts before preparing this expression again. */
	public function reset_preparation(): void
	{
		$this->projection = null;
		$this->access = expression_access::detached;
		$this->member_borrow = null;
		$this->retain_member_borrow = false;
		$this->required_payload = null;
		$this->checked_result = null;
		$this->nullable_present = false;
		$this->byte_truth = false;
		$this->type_def = null;
		$this->constant = null;
		$this->constant_known = false;
	}

	public function publish_use(operation_requirements $inputs): bool
	{
		return $inputs->missing_input($this);
	}
}

/**
 * Retains original flavor spelling intent; PHP first writes are collected as declarations before this node is built.
 *
 * Backing: IDs 1..2.
 */
enum assignment_intent: int /** uint8 */ {
	case existing_binding = 1;
	case declare_or_assign = 2;
}

/** Written import filter; plain imports admit supported symbol kinds independently. Backing: IDs 1..3. */
enum import_kind: int /** uint8 */ {
	case symbol = 1;
	case function_only = 2;
	case constant_only = 3;
}

/** Both forms of an authored record body own the fields attached by record parsing. */
abstract class ast_field_owner extends ast_node
{
	/** @var ast_instance_field[] */
	public private(set) array $fields /** array<string,ast_instance_field> */;

	/** @param array<string,ast_instance_field> $fields */
	protected function __construct(int $start /** uint32 */, int $end /** uint32 */, array $fields /** array<string,ast_instance_field> */)
	{
		parent::__construct($start, $end);
		$this->fields = $fields;
	}
}

/** An authored name, field or subscript in the receiver of an indexed write. */
abstract class ast_index_path extends ast_expression
{
	public function value_delivery(): value_delivery
	{
		return value_delivery::copy;
	}
}

/** A local or a field anchoring a checked path across evaluation of its keys and RHS. */
abstract class ast_storage_root extends ast_index_path
{
	public function receiver_lifetime(): receiver_lifetime
	{
		return receiver_lifetime::slot;
	}

	public function observe_write(Storage_Stability $proof): bool
	{
		return $proof->effect(storage_effect::unknown);
	}
}

/** Integer or string literal supplying an enum backing value or a destructuring key. */
abstract class ast_key_literal extends ast_expression {
}

/** A function or construction site owns its written arguments in evaluation order. */
abstract class ast_invocation_expression extends ast_expression
{
	/** PROPERTIES */
	/** @var ast_expression[] */
	public private(set) array $arguments /** list<ast_expression> */;

	/** PREP FACTS */
	/** Prepared fact: vector initializer observing the written tail. Unpack supplies its own vector. */
	public private(set) ?ast_collection_expression $argument_pack = null;

	/** CONSTRUCTOR */
	/** @param list<ast_expression> $arguments */
	protected function __construct(int $start /** uint32 */, int $end /** uint32 */, array $arguments /** list<ast_expression> */)
	{
		parent::__construct($start, $end);
		$this->arguments = $arguments;
	}

	/** METHODS */
	/** Prepared named slots follow evaluation order. Positional operands retain their written index. */
	public function formal_slot(int $written /** uint32 */): int /** uint32 */
	{
		return $this->named->slots[$written] ?? $written;
	}

	/** Named slots can include trailing defaults. Only explicit arguments have a source position. */
	public function written_index(int $slot /** uint32 */): ?int /** uint32 */
	{
		$index = isset($this->named) ? array_search($slot, $this->named->slots, true) : $slot;
		return $index !== false && isset($this->arguments[$index]) ? $index : null;
	}

	public function settle_pack(ast_collection_expression $pack): void
	{
		$this->argument_pack = $pack;
	}

	public function reset_preparation(): void
	{
		parent::reset_preparation();
		$this->argument_pack = null;
	}
}

/** Source position identifies the lexical destination of a prepared break or continue. */
interface ast_transfer_destination
{
	public int $start /** uint32 */ {
		get;
	}
}

/** Checked indices and members retain their receiver in a continuous access chain. */
interface ast_chain_site
{
	public ?ast_expression $receiver {
		get;
	}
}

/** The first guarded step is always a field access or member invocation. */
interface ast_member_site extends ast_chain_site
{
}

/**
 * Base for executable syntax owned by a function body, including the implicit entry body.
 *
 * Statement syntax:
 * ```text
 * echo 8;
 * return 8;
 * ```
 * These are two ordered statements in the implicit entry function body.
 */
abstract class ast_statement extends ast_node {
	/** Unclassified operations cannot preserve a live interior borrow. */
	public function observe_storage(Storage_Stability $proof): bool
	{
		return $proof->effect(storage_effect::unknown);
	}
}

/** Shared established-storage write owner; e.g. x = 1, x += 2 or x++; syntax children remain on concrete nodes. */
abstract class ast_storage_write extends ast_statement
{
	/** PROPERTIES */
	public private(set) string $name;

	/** PREP FACTS */
	/** Prepared fact: native non-owning local/parameter binding; null before settlement or after reset. */
	protected ?ast_local_binding $binding = null;
	/** Prepared fact: operations for alternative destinations, each checked against its own storage. */
	public private(set) ?mutation_branches $branches = null;

	/** CONSTRUCTOR */
	/** $start/$end: token positions for the complete write statement or header clause. */
	public function __construct(int $start /** uint32 */, int $end /** uint32 */, string $name)
	{
		parent::__construct($start, $end);
		$this->name = $name;
	}

	/** METHODS */
	public function select_branches(mutation_branches $branches): void
	{
		if ($this->branches !== null) throw new \LogicException('Mutation alternatives already prepared');
		$this->branches = $branches;
	}

	public function local_def(): ast_local_binding
	{
		return $this->binding ?? throw new \LogicException('Write binding is not settled');
	}

	/** Property and indexed writes have a selected place rather than a plain storage binding. */
	public function writes_to(ast_local_binding $local): bool
	{
		return $this->binding === $local;
	}

	/** Publish the resolved storage only after semantic admission succeeds. */
	protected function settle_binding(ast_local_binding $local): void
	{
		if ($this->binding !== null) {
			throw new \LogicException('Write is already prepared');
		}
		$this->binding = $local;
	}

	public function reset_preparation(): void
	{
		$this->binding = null;
		$this->branches = null;
	}
}

/** Update direction is independent of prefix/postfix spelling; native uint8. */
enum update_operator: int
{
	case increment = 1;
	case decrement = 2;
}

/** A published nominal application type; struct layout and enum cases keep their distinct owners. */
interface ast_type_declaration extends ast_file_declaration
{
	public function type_definition(): type_definition;
}

/** A nominal declaration owning methods; instance storage remains specific to the defining type. */
interface ast_method_owner extends ast_type_declaration
{
	public function method(string $name): ?ast_function_declaration;
}

/** One name index of method heads; duplicate occurrences remain in the declaring scope's chain. */
trait ast_methods
{
	/** @var ast_function_declaration[] Native non-owning method index into the source declaration inventory. */
	public private(set) array $methods /** array<string,ast_function_declaration> */;

	public function method(string $name): ?ast_function_declaration
	{
		return $this->methods[$name] ?? null;
	}
}
