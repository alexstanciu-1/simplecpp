<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Read-only declaration queries shared by source functions and published runtime bindings. */
interface callable_signature
{
	public function name(): string;
	public function return_type_def(): type_definition;
}

/** Statement-position invocation owns the same call expression used in value positions: ping(); */
final class ast_call_statement extends ast_statement
{
	/** PROPERTIES */
	/** Native owning call expression. */
	public private(set) ast_call_expression $value;
	public private(set) ?string $private_delivery = null;

	/** CONSTRUCTOR */
	/** $start/$end: statement token positions including its semicolon. */
	public function __construct(int $start /** uint32 */, int $end /** uint32 */, ast_call_expression $value)
	{
		parent::__construct($start, $end);
		$this->value = $value;
		$value->attach($this, observe: true);
	}

	/** METHODS */
	public function observe_storage(Storage_Stability $proof): bool
	{
		return $this->private_delivery === null && $proof->observe($this->value);
	}

	public function prepare_delivery(?string $projection): void
	{
		$this->private_delivery = $projection;
	}

	public function symbol_key(): string
	{
		return $this->value->symbol_key();
	}

	/** Inspection requires completion of the enclosing function, including calls inside nested arms. */
	public function function_def(): callable_signature
	{
		$owner = $this->parent;
		while (!($owner instanceof ast_function_body)) {
			$owner = $owner->parent;
		}
		$owner->require_prepared();
		return $this->value->function_def();
	}
}

/** Direct task consumption, such as return await read_value(). */
final class ast_await_expression extends ast_expression
{
	public private(set) ast_call_expression $operand;

	/** Prepared fact: suspend this coroutine or wait at the synchronous boundary; set during each preparation. */
	public private(set) bool $suspends = false;

	public function __construct(int $start /** uint32 */, ast_call_expression $operand)
	{
		parent::__construct($start, $operand->end);
		$this->operand = $operand;
		$operand->attach($this, observe: true);
	}

	public function settle(bool $suspends): void
	{
		$this->suspends = $suspends;
		$this->settle_value($this->operand->type_def(), null);
	}

	public function observe_storage(Storage_Stability $proof): bool
	{
		return $proof->effect($this->suspends ? storage_effect::suspend : storage_effect::unknown);
	}
}

/** Discard the result of an expression at a statement boundary. */
final class ast_discard_statement extends ast_statement
{
	public private(set) ast_expression $value;

	public function __construct(ast_expression $value, int $end /** uint32 */)
	{
		parent::__construct($value->start, $end);
		$this->value = $value;
		$value->attach($this, observe: true);
	}
}

/** Await the timer at statement position: await async_sleep_ms(1); */
final class ast_delay_statement extends ast_statement
{
	public private(set) ast_expression $value;

	public function __construct(int $start /** uint32 */, int $end /** uint32 */, ast_expression $value)
	{
		parent::__construct($start, $end);
		$this->value = $value;
		$value->attach($this, observe: true);
	}
}

/** Lexical self and parent calls forward the enclosing static implementation's called type. */
enum call_qualifier: int /** uint8 */
{
	case ordinary = 0;
	case lexical_self = 1;
	case lexical_parent = 2;
	case called_type = 3;
	case local = 4;
	case stored_value = 5;
}

/** A named callable used as an argument. The target is resolved against the expected parameter type. */
final class ast_callable_reference extends ast_expression implements reference_call_site
{
	/** Native non-owning stable symbol or selected static implementation. */
	private ?named_callable_target $target = null;

	public function __construct(public private(set) string $name, int $start /** uint32 */, int $end /** uint32 */)
	{
		parent::__construct($start, $end);
	}

	public function settle_target(named_callable_target $target, callback_type_definition $signature): void
	{
		$this->target = $target;
		$this->settle_value($signature, null);
	}

	public function implementation(): ast_function_declaration
	{
		return $this->target?->callable_implementation()
			?? throw new \LogicException('Callback target is not settled');
	}

	public function reset_preparation(): void
	{
		parent::reset_preparation();
		$this->target = null;
	}
}

/** The callable whose result contract applies to returns in a statement block. */
interface statement_return_target
{
	/** @var ast_parameter_declaration[] */
	public array $parameters /** list<ast_parameter_declaration> */ {
		get;
	}
	public bool $returns_reference {
		get;
	}
	public ?int $reference_return_origin {
		get;
	}
	public bool $is_implicit_entry {
		get;
	}
	public bool $is_async {
		get;
	}
	public function return_type_def(): type_definition;
}

/** Arity of a source parameter list with trailing defaults or a typed tail. */
trait ast_parameter_list
{
	public function parameter_type(int $index /** uint32 */): type_definition
	{
		return $this->parameters[$index]->type_def();
	}

	public function input_mode(int $index /** uint32 */): passing_mode
	{
		return $this->parameters[$index]->mode;
	}

	public function requires_fixed_argument(int $index /** uint32 */): bool
	{
		return $this->parameters[$index]->effective_default() === null;
	}

	public function variadic_slot(): ?int /** uint32|null */
	{
		$last = count($this->parameters) - 1;
		return ($this->parameters[$last]->type_reference ?? null) instanceof ast_variadic_type_reference ? $last : null;
	}

	/** Defaults form a trailing suffix; only the first omitted parameter needs inspection. */
	public function accepts_argument_count(int $supplied /** uint32 */): bool
	{
		$count = count($this->parameters);
		if ($supplied >= $count) return $supplied === $count || $this->variadic_slot() !== null;
		return !$this->requires_fixed_argument($supplied) || $this->parameters[$supplied]->type_reference instanceof ast_variadic_type_reference;
	}
}

/** A lexical capture bound to its enclosing storage at creation. */
final class ast_closure_capture extends ast_local_declaration
{
	/** PREP FACTS */
	/** Prepared fact: a lexical slot borrows its declaring function's descriptor. */
	public private(set) ?physical_binder $provider = null;
	/** Prepared fact: projected siblings keep field order and their enclosing binder positions. @var array<string,int|string> */
	public private(set) array $row_slots = [];
	/** Prepared fact: a compact owner keeps the distinct member bindings used by its operations. @var array<int|string,true> */
	public private(set) array $owner_slots = [];

	/** CONSTRUCTOR */
	public function __construct(string $name, int $start /** uint32 */, ?int $string_offset /** uint32|null */ = null,
		public private(set) bool $by_reference = false)
	{
		$read = $string_offset === null ? new ast_name_expression($name, $start, $start + 1)
			: new ast_interpolation_name($name, $start, $string_offset);
		parent::__construct($start, $start + 1, $name, null, $read);
	}

	/** METHODS */
	public function bind_provider(?physical_binder $provider): void
	{
		$this->provider = $provider;
	}

	/** @param array<string,int|string> $slots */
	public function bind_row_slots(array $slots): void
	{
		$this->row_slots = $slots;
	}

	/** @param array<int|string,true> $slots */
	public function bind_owner_slots(array $slots): void
	{
		$this->owner_slots = $slots;
	}

	public function reset_preparation(): void
	{
		parent::reset_preparation();
		$this->provider = null;
		$this->row_slots = [];
		$this->owner_slots = [];
	}

	/** STATIC METHODS */
	/** Follow settled reference captures to their source. A by-value capture owns a distinct slot. */
	public static function source_binding(?ast_local_binding $binding): ?ast_local_binding
	{
		while ($binding instanceof self && $binding->by_reference) {
			$binding = $binding->initializer->local_def();
		}
		return $binding;
	}
}

/** Owns the signature and body while its enclosing function owns incremental preparation. */
final class ast_lambda_expression extends ast_expression implements named_argument_signature, statement_return_target, reference_call_node, reference_call_target, reference_call_site
{
	use published_inputs;

	use ast_parameter_list;

	/** PROPERTIES */
	/** @var array<int|string,physical_binder> Lexical entry inputs by position and the optional result provider. */
	public private(set) array $entry_providers = [];
	/** @var array<int|string,true> Physical slots used by independent local owners in this entry. */
	public private(set) array $local_owner_slots = [];

	/** Prepared result conversion. */
	public private(set) int $conversion /** uint16 */ = value_conversion::identity;

	/** Prepared by-value snapshots for a qualified owned regex callable. */
	public private(set) bool $regex_capture_snapshot = false;

	/** Prepared capture permission for a synchronous collection callback. */
	public private(set) bool $lexical_capture_call = false;

	/** At least one resolved call invokes this exact local lambda. */
	public private(set) bool $local_invocation = false;

	/** @var int[] Prepared enclosing storage IDs that invocation may write. */
	public private(set) array $borrowed_writes /** list<uint32> */ = [];

	public ?int $reference_return_origin {
		get => $this->type_def?->signature->reference_origin;
	}
	public bool $is_implicit_entry {
		get => false;
	}
	public bool $is_async {
		get => false;
	}

	/** CONSTRUCTOR */
	/** @param ast_parameter_declaration[] $parameters @param ast_closure_capture[] $captures */
	public function __construct(int $start /** uint32 */, public private(set) array $parameters /** list<ast_parameter_declaration> */,
		public private(set) ?ast_type_reference $result, public private(set) ast_closure_body $body, public private(set) array $captures /** list<ast_closure_capture> */ = [],
		public private(set) bool $explicit_receiver = false, public private(set) bool $returns_reference = false)
	{
		parent::__construct($start, $body->end);
		$this->attach_children([...$parameters, ...$captures, $result, $body]);
	}

	/** METHODS */
	public function cycle_return_target(): ?statement_return_target
	{
		return $this;
	}

	public function cycle_callee(): ?reference_call_node
	{
		return $this;
	}

	public function return_type_def(): type_definition
	{
		return $this->type_def()->signature->result;
	}

	/** Inferred declarations preserve the lexical environment at the creation site. */
	public function inferred_local(): bool
	{
		$local = $this->parent;
		return $local instanceof ast_local_declaration && $local->type_reference === null && $local->initializer === $this;
	}

	/** Only direct calls of the inferred local may consume this lexical borrow. */
	public function borrows_selected_element(): bool
	{
		foreach ($this->captures as $capture) {
			if ($capture->by_reference && ast_writable_element::origin($capture->initializer->local_def()) !== null) return true;
		}
		return false;
	}

	/** @param array<int|string,true> $slots */
	public function require_owner_slots(array $slots): void
	{
		$this->local_owner_slots += $slots;
	}

	/** Entry descriptors are independent of captured values. @param array<int|string,physical_binder> $providers */
	public function bind_entry(array $providers): void
	{
		$this->entry_providers = $providers;
	}

	/** Publish the signature, result conversion and effects together. @param int[] $borrowed_writes */
	public function settle_lambda(lambda_type_definition $type, int $conversion /** uint16 */, array $borrowed_writes /** list<uint32> */): void
	{
		$this->conversion = $conversion;
		$this->borrowed_writes = $borrowed_writes;
		$this->settle_value($type, null);
	}

	public function settle_regex_capture_snapshot(): void
	{
		$this->regex_capture_snapshot = true;
	}

	public function settle_lexical_capture_call(): void
	{
		$this->lexical_capture_call = true;
	}

	/** Record the use independently of its eventual capture and entry convention. */
	public function settle_local_invocation(): void
	{
		$this->local_invocation = true;
	}

	/** Clear callable-use grants and conversion facts before preparing the body again. */
	public function reset_preparation(): void
	{
		parent::reset_preparation();
		$this->entry_providers = [];
		$this->local_owner_slots = [];
		$this->borrowed_writes = [];
		$this->regex_capture_snapshot = false;
		$this->lexical_capture_call = false;
		$this->local_invocation = false;
		$this->conversion = value_conversion::identity;
	}
}

/** A named invocation owns arguments and their conversion facts; example: identity("hello"). */
class ast_call_expression extends ast_invocation_expression implements ast_member_site, prepared_call_target
{
	use prepared_collection_site;

	use indirect_call_target;

	/** PROPERTIES */
	public private(set) string $name;
	/** Written member separator; JS dotted names may resolve to namespace functions. */
	public private(set) ?token_kind $member_separator;
	/** Native owning receiver; a relative JS dotted path may instead resolve as a namespace call. */
	public private(set) ?ast_expression $receiver;
	/** Written lexical qualifier, retained independently of the name used in lookup. */
	public private(set) call_qualifier $qualifier;
	public private(set) ?ast_payload_enum_case $payload_case = null;
	/** @var ast_type_reference[] Written type arguments in source order. */
	public private(set) array $generic_arguments /** list<ast_type_reference> */ = [];

	/** PREP FACTS */
	/** Prepared fact: fixed ancestor implementation on the current instance; false before preparation/reset. */
	public private(set) bool $ancestor_dispatch = false;
	/** Prepared fact: borrow or retain the selected record through argument evaluation. */
	public private(set) ?record_access $receiver_access = null;
	/** Prepared fact: receiver selects an interface slot although the original implementation is nonvirtual. */
	public bool $interface_dispatch = false;
	/** Prepared fact: builtin operation when the watched name resolves to a collection query. */
	public private(set) ?collection_cardinality $cardinality = null;
	/** Prepared fact: reselect each reached prefix after the next key effect. */
	public private(set) bool $project_cardinality = false;
	/** Prepared fact: first written argument which exits before invocation, or null for a reachable call. */
	public private(set) ?int $terminal_argument /** ?uint32 */ = null;
	/** Prepared fact: evaluating the receiver or an argument can suspend this coroutine. */
	public bool $suspending_operands = false;
	/** Prepared fact: a direct method reprojects its retained receiver after the awaited argument. */
	public private(set) bool $reproject_suspended_receiver = false;
	/** Prepared fact: this call can use the normal signature within a shared body. */
	private bool $ordinary_dispatch = false;
	/** Prepared fact: stable lexical reads in the inert suffix of a synchronous call, indexed in written order. */
	public private(set) int $stable_reads /** uint32 */ = 0;
	/** Prepared fact: a generated value-call surface supplies operands to an ordinary library export. */
	public private(set) bool $library_alias = false;
	/** Prepared fact: joined-batch intrinsic, or null for ordinary calls. */
	public private(set) ?string $mt_operation = null;
	/** Prepared fact: one checked read-only vector grant executes on the caller. */
	public private(set) bool $caller_vector_segment = false;
	/** Prepared fact: this call uses the installed worker batch operation. */
	public private(set) bool $runtime_worker_batch = false;
	/** Prepared fact: checked dense columns selected for a hash grant. */
	public private(set) ?structural_collection $segment_projection = null;

	/** Prepared fact: formatter borrows the original trailing operands without reparenting them. */
	private ?ast_collection_call $formatted_input = null;
	/** @var library_function[]|null Prepared fact: ordered rule readers keyed by hash identity. */
	public private(set) ?array $regex_rule_readers = null;
	/** Prepared fact: native non-owning target binding or direct producer operand; null before preparation or after reset. */
	private ?prepared_call_target $function_symbol = null;
	/** @var int[] Prepared fact: approved positional conversions; empty before preparation or after reset. */
	private array $conversions /** list<uint16> */ = [];

	/** Prepared fact: non-owning identity of the iteration slot whose arguments and scoped call were checked. */
	private ?ast_writable_element $iteration_borrow = null;

	/** CONSTRUCTOR */
	/**
	 * $start/$end: token positions.
	 * @param ast_expression[] $arguments
	 */
	public function __construct(int $start /** uint32 */, int $end /** uint32 */, string $name,
		?token_kind $member_separator, array $arguments /** list<ast_expression> */, ?ast_expression $receiver = null, call_qualifier $qualifier = call_qualifier::ordinary)
	{
		parent::__construct($start, $end, $arguments);
		$this->name = $name;
		$this->member_separator = $member_separator;
		$this->receiver = $receiver;
		$this->qualifier = $qualifier;
		$this->attach_call_operands($receiver, $arguments);
	}

	/** METHODS */
	public function publish_use(operation_requirements $inputs): bool
	{
		return $inputs->invocation($this);
	}

	/** @param list<ast_expression> $arguments */
	protected function attach_call_operands(?ast_expression $receiver, array $arguments): void
	{
		$receiver?->attach($this);
		foreach ($arguments as $argument) {
			$argument->attach($this);
		}
	}

	/** A value followed by :: selects a static method through its declared type. */
	public function expression_qualified(): bool
	{
		return $this->member_separator === token_kind::scope && $this->receiver !== null;
	}

	public function symbol_key(): string
	{
		return $this->lexical_root()->function_key($this->name);
	}

	public function settle_mt(string $operation, type_definition $type, ?structural_collection $projection = null): void
	{
		$this->mt_operation = $operation;
		$this->segment_projection = $projection;
		$this->settle_value($type, null);
	}

	public function settle_caller_vector_segment(type_definition $result, bool $runtime_worker_batch): void
	{
		$this->settle_mt('mt_join', $result);
		$this->caller_vector_segment = true;
		$this->runtime_worker_batch = $runtime_worker_batch;
	}

	public function settle_cardinality(collection_cardinality $operation, type_definition $result, bool $project = false): void
	{
		$this->cardinality = $operation;
		$this->project_cardinality = $project;
		$this->conversions = [value_conversion::identity];
		$this->settle_value($result, null);
	}

	/** The explicit bridge reuses its existing operand and its checked argument conversions. */
	public function settle_blocking_wait(ast_call_expression $producer): void
	{
		$this->function_symbol = $producer;
		$this->settle_value($producer->type_def(), null);
	}

	public function blocking_producer(): ?ast_call_expression
	{
		return $this->function_symbol instanceof ast_call_expression ? $this->function_symbol : null;
	}

	public function has_direct_signature(): bool
	{
		return $this->payload_case === null && $this->mt_operation === null && $this->qualifier !== call_qualifier::stored_value && $this->cardinality === null && $this->callable_binding() === null && $this->blocking_producer() === null && $this->constructed_record() === null;
	}

	public function target_name(): string
	{
		if ($this->qualifier === call_qualifier::stored_value) return $this->name;
		if ($this->blocking_producer() !== null) return 'async_wait';
		return $this->mt_operation ?? $this->cardinality?->name ?? $this->callable_binding()?->name()
			?? $this->constructed_record()?->name() ?? $this->function_def()->name();
	}

	/** Attach explicit type operands in written order. @param ast_type_reference[] $arguments */
	public function set_generic_arguments(array $arguments /** list<ast_type_reference> */): void
	{
		foreach ($arguments as $argument) $argument->attach($this);
		$this->generic_arguments = $arguments;
	}

	/** A call-shaped construction watches the same stable class entry as type resolution. */
	public function constructed_record(): ?ast_record_declaration
	{
		$target = $this->function_symbol instanceof symbol_entry ? $this->function_symbol->declaration() : null;
		return $target instanceof ast_record_declaration ? $target : null;
	}

	/** @param int[] $conversions */
	public function settle_construction(symbol_entry $target, shared_record_type_definition $type, array $conversions /** list<uint16> */): void
	{
		$this->function_symbol = $target;
		$this->conversions = $conversions;
		$this->settle_value($type, null);
	}

	public function runtime_binding(): ?runtime_function
	{
		return $this->function_symbol instanceof runtime_function ? $this->function_symbol : null;
	}

	/** @param int[] $conversions */
	public function settle_function(symbol_entry|generic_call_binding $symbol, array $conversions /** list<uint16> */, bool $ancestor_dispatch = false, ?called_method_instance $instance = null): void
	{
		$function = $symbol instanceof generic_call_binding ? $symbol : $symbol->declaration();
		if (!($function instanceof ast_function_declaration || $function instanceof generic_call_binding) || count($conversions) !== count($this->arguments)) {
			throw new \LogicException('Invalid settled call');
		}
		$result = $this->terminal_argument === null ? $function->return_type_def() : return_behavior::discarded(false);
		$this->settle_value($result->call_result_type($this), null);
		$this->function_symbol = $instance ?? $symbol;
		$this->ordinary_dispatch = $function instanceof generic_call_binding ? $function->closed_specialization()
			: !$function->has_receiver() && !$function->generic_origin && !$function->generic_method_origin;
		$this->ancestor_dispatch = $ancestor_dispatch;
		if (!$ancestor_dispatch && ($function instanceof generic_call_binding ? $function->receiver !== null : $function->has_receiver()) && $this->receiver?->member_type()->receiver_record() !== null) {
			$this->receiver_access = record_access::select($this->receiver);
		}
		$this->conversions = $conversions;
	}

	/** Later arguments remain subject to ordinary preparation. */
	public function stop_at_argument(int $index /** uint32 */): void
	{
		$this->terminal_argument ??= $index;
	}

	/** Mark the retained receiver of a qualified cooperative call. */
	public function retain_suspended_receiver(): void
	{
		$this->reproject_suspended_receiver = true;
	}

	/** @return ast_expression[] Runtime operands in evaluation order; a type qualifier does not evaluate. */
	public function runtime_operands(?runtime_function $binding = null): array /** list<ast_expression> */
	{
		$binding ??= $this->function_symbol instanceof runtime_function ? $this->function_symbol : null;
		if ($this->formatted_input !== null) return [$this->arguments[0], $this->formatted_input];
		if ($binding instanceof layout_query_function) return [];
		if ($binding instanceof record_decode_function && $binding->name() === 'json_decode_as'
			&& $this->source()->flavor !== flavor::php) return [$this->arguments[0]];
		if (($this->arguments[0] ?? null) instanceof ast_type_marker
			&& ($binding?->name() === 'enum_from_value' || $binding?->name() === 'enum_try_from_value')) {
			return array_slice($this->arguments, 1);
		}
		return $this->receiver === null || $binding?->type_qualified ? $this->arguments : [$this->receiver, ...$this->arguments];
	}

	/** @param int[] $conversions Approved payload argument conversions. */
	public function settle_payload_case(ast_payload_enum_case $case, record_type_definition $type, array $conversions): void
	{
		$this->payload_case = $case;
		$this->conversions = $conversions;
		$this->settle_value($type, null);
	}

	/**
	 * @param int[] $conversions Approved runtime operand conversions; empty denotes exact arguments.
	 * @param library_function[]|null $regex_rule_readers Ordered rule readers keyed by hash identity.
	 */
	public function settle_runtime(runtime_function $function, array $conversions /** list<uint16> */ = [], int $stable_reads /** uint32 */ = 0,
		bool $library_alias = false, ?ast_collection_call $formatted_input = null, ?array $regex_rule_readers = null): void
	{
		$this->stable_reads = $stable_reads;
		$this->library_alias = $library_alias;
		$this->formatted_input = $formatted_input;
		$this->regex_rule_readers = $regex_rule_readers;
		$this->settle_value($function->return_type_def(), null);
		$this->function_symbol = $function;
		$this->conversions = $conversions;
	}

	/** @param int[] $conversions */
	public function settle_callable_call(?ast_local_binding $parameter, callback_type_definition $signature, array $conversions /** list<uint16> */): void
	{
		$this->settle_value($signature->result, null);
		$this->function_symbol = $parameter;
		$this->ordinary_dispatch = false;
		$this->conversions = $conversions;
	}

	/** The local's transport is known only after its initialization demand has been bound. */
	public function bind_callable_dispatch(): void
	{
		$binding = $this->callable_binding() ?? throw new \LogicException('Unsettled local callable');
		$this->ordinary_dispatch = $binding->ordinary_storage();
	}

	public function borrow_iteration(ast_writable_element $element): void
	{
		$this->iteration_borrow = $element;
	}

	/** A settled direct source call can request validation without reading another body's statements. */
	public function observe_storage(Storage_Stability $proof): bool
	{
		if ($this->suspending_operands) return $proof->effect(storage_effect::suspend);
		if ($this->iteration_borrow !== null) return $proof->iteration_call($this->iteration_borrow);
		if ($this->receiver !== null || $this->terminal_argument !== null || $this->interface_dispatch
			|| ($this::class !== self::class && !$this instanceof ast_named_call)) {
			return $proof->effect(storage_effect::unknown);
		}
		$callback = $this->callable_binding()?->type_def();
		if ($callback instanceof callable_signature_source) {
			$signature = $callback->invocation_signature();
			if ($signature->variadic_slot !== null || count($signature->inputs) !== count($this->arguments))
				return $proof->effect(storage_effect::unknown);
			foreach ($this->arguments as $index => $argument) {
				if (!$proof->value($argument) || !$proof->conversion($this->conversion($index))) return false;
			}
			return $proof->effect(storage_effect::reenter);
		}
		$binding = $this->function_symbol instanceof generic_call_binding ? $this->function_symbol : null;
		$symbol = $binding?->generic_family ?? $this->function_symbol;
		$target = $symbol instanceof symbol_entry ? $symbol->declaration() : null;
		return $target instanceof ast_function_declaration && $proof->direct_call($this, $target, $binding);
	}

	/** Recheck the live implementation after generic publication and body-only edits. */
	public function projection_body(?ast_function_declaration $caller = null): ?ast_function_body
	{
		$target = $this->implementation();
		// A typed bridge has a concrete signature but the family still owns its executable body.
		$declaration = $target instanceof ast_function_declaration ? $target : null;
		if ($declaration?->shared_body && $this->function_symbol instanceof generic_call_binding) {
			$target = $this->function_symbol;
		}
		if ($target instanceof generic_call_binding) {
			$family = $target->generic_family->declaration();
			if (!$family instanceof ast_function_declaration || !Storage_Stability::scalar_binding($target, $family, $caller)) return null;
			$body = $family->optional_body();
			if ($body?->preserves_projection || $body?->preserves_scalar_projection) return $body;
		} else {
			$body = $declaration?->optional_body();
			if ($body?->preserves_projection) return $body;
		}
		if (!$body?->projection_calls) return null;
		// An interior reference admitted directly by the call binder still requires a leaf proof.
		// Nested edges have already checked every actual against the forwarding formal.
		if ($caller === null) {
			foreach ($this->arguments as $written => $argument) {
				if (!$argument->direct_local_read() && ($family ?? $target)->input_mode($this->formal_slot($written)) !== passing_mode::value) return null;
			}
		}
		return $body;
	}

	public function callable_binding(): ?ast_local_binding
	{
		return $this->function_symbol instanceof ast_local_binding ? $this->function_symbol : null;
	}

	public function function_def(): callable_signature
	{
		return $this->function_symbol?->direct_signature() ?? throw new \LogicException('Call target is not settled or was removed');
	}

	public function ordinary_dispatch(): bool
	{
		return $this->ordinary_dispatch || ($this->runtime_binding() && (!$this->receiver || $this->ordinary_receiver()) && !Generic_Capabilities::symbolic($this->type_def())
			&& !array_any($this->runtime_operands(), static fn($arg) => Generic_Capabilities::symbolic($arg->type_def())));
	}

	/** A concrete receiver can still invoke a method with open argument providers. */
	public function ordinary_receiver(): bool
	{
		if (!$this->receiver?->ordinary_storage()) return false;
		$target = $this->has_direct_signature() ? $this->function_def() : null;
		return !$target instanceof generic_call_binding || !array_any($target->generic_arguments, Generic_Capabilities::symbolic(...));
	}

	public function receiver_lifetime(): receiver_lifetime
	{
		return $this->reference_origin() === null ? receiver_lifetime::returned : receiver_lifetime::slot;
	}

	public function value_delivery(): value_delivery
	{
		return $this->receiver_lifetime() === receiver_lifetime::slot ? value_delivery::copy : value_delivery::construct;
	}

	/** Return the caller's bound slot when this call yields a reference to one argument. */
	public function reference_origin(): ?ast_local_binding
	{
		$function = $this->function_symbol instanceof symbol_entry ? $this->function_symbol->declaration() : null;
		$slot = $function instanceof ast_function_declaration ? $function->reference_return_origin : null;
		if ($this->function_symbol instanceof ast_local_binding) {
			$type = $this->function_symbol->type_def();
			$signature = $type->invocation_signature();
			$slot = $signature->reference_origin;
		}
		if ($this->qualifier === call_qualifier::stored_value) $slot = $this->receiver->type_def()->invocation_signature()->reference_origin;
		if ($slot === null) return null;
		$index = $this->written_index($slot);
		$argument = $index === null ? null : $this->arguments[$index];
		return $argument?->reference_origin();
	}

	/** Lower only after the coordinator has settled all reachable implementations. */
	public function implementation(): callable_signature
	{
		return $this->function_symbol instanceof called_method_instance ? $this->function_symbol->implementation : $this->function_def();
	}

	/** Later arguments may observe or replace a checked receiver. */
	public function has_nonliteral_arguments(): bool
	{
		foreach ($this->arguments as $argument) if (!$argument->is_effect_free_literal()) return true;
		return false;
	}

	/** Runtime calls keep the conversion list empty when every operand passes directly. */
	public function has_runtime_conversions(): bool
	{
		return $this->conversions !== [];
	}

	/** $index: argument ordinal. */
	public function conversion(int $index /** uint32 */): int /** uint16 */
	{
		if ($this->function_symbol instanceof runtime_function && isset($this->function_symbol->parameters[$index])) {
			return $this->conversions[$index] ?? value_conversion::identity;
		}
		return $this->conversions[$index] ?? throw new \LogicException('Argument conversion is not settled');
	}

	/** Clear invocation binding, dispatch and conversions together after invalidation. */
	public function reset_preparation(): void
	{
		$this->collection_call = null;
		parent::reset_preparation();
		$this->function_symbol = null;
		$this->payload_case = null;
		$this->ancestor_dispatch = false;
		$this->ordinary_dispatch = false;
		$this->receiver_access = null;
		$this->iteration_borrow = null;
		$this->interface_dispatch = false;
		$this->mt_operation = null;
		$this->caller_vector_segment = $this->runtime_worker_batch = false;
		$this->segment_projection = null;
		$this->cardinality = null;
		$this->project_cardinality = false;
		$this->suspending_operands = false;
		$this->terminal_argument = null;
		$this->reproject_suspended_receiver = false;
		$this->stable_reads = 0;
		$this->library_alias = false;
		$this->formatted_input = null;
		$this->regex_rule_readers = null;
		$this->conversions = [];
	}
}

/** The final positional operand supplies the whole variadic vector. */
final class ast_unpacked_call extends ast_call_expression
{
	public bool $unpacked {
		get => true;
	}
}

/** Caller-side repetition settings share ordinary operand traversal and reset. */
final class ast_job_repetition extends ast_call_expression
{
	public function __construct(ast_expression $bound, ast_expression $workers)
	{
		parent::__construct($bound->start, $workers->end, 'each', null, [$bound, $workers]);
	}
}

/** Prepared view of an operation on a statically conforming receiver. */
final class ast_collection_call extends ast_call_expression
{
	/** Prepared fact: this synthetic call uses a validated standard observer. */
	public private(set) bool $observes_receiver = false;

	public function ordinary_receiver(): bool
	{
		if ($this->receiver) return parent::ordinary_receiver();
		$owner = $this->parent;
		return $owner instanceof ast_collection_literal && !Generic_Capabilities::symbolic($owner->type_def());
	}

	public function settle_observation(): void
	{
		$this->observes_receiver = true;
	}

	/** The caller already proved the selector expression. Include its bound conversion once. */
	public function preserves_selection(Storage_Stability $proof): bool
	{
		$plan = $this->runtime_binding();
		if ($plan instanceof prepared_map_lookup) {
			return $plan->erase_expired === null && $plan->probe->preserves_selection($proof)
				&& $plan->read->preserves_selection($proof);
		}
		return $this->observes_receiver && count($this->arguments) === 1 && $proof->conversion($this->conversion(0));
	}

	public function reset_preparation(): void
	{
		$this->observes_receiver = false;
		parent::reset_preparation();
	}

	/** Original syntax retains ownership of both receiver and arguments. @param list<ast_expression> $arguments */
	protected function attach_call_operands(?ast_expression $receiver, array $arguments): void
	{
	}
}

/** An ordinary archive call whose written syntax retains ownership of its operands. */
final class ast_archive_call extends ast_call_expression
{
	/** @param list<ast_expression> $arguments */
	protected function attach_call_operands(?ast_expression $receiver, array $arguments): void
	{
	}
}

/** An inline launch owns its capture-free worker as receiver and caller-side binding expressions as operands. */
final class ast_inline_job extends ast_call_expression
{
	/** @param ast_expression[] $inputs @param list<string> $binding_kinds Written access mode for each operand. */
	public function __construct(ast_lambda_expression $worker, array $inputs /** list<ast_expression> */, public private(set) array $binding_kinds /** list<string> */, public private(set) ?ast_produced_binding $iteration)
	{
		parent::__construct($worker->start, $worker->end, 'job', null, $inputs, $worker);
	}

	/** @param list<ast_expression> $arguments */
	protected function attach_call_operands(?ast_expression $receiver, array $arguments): void
	{
		$this->attach_children([$receiver, ...$arguments, $this->iteration]);
	}
}

/** A joined group owns its written worker calls, without resolving a function named parallel. */
final class ast_parallel_expression extends ast_call_expression
{
	/** @param ast_expression[] $jobs */
	public function __construct(int $start, int $end, array $jobs /** list<ast_expression> */, ?ast_expression $workers)
	{
		parent::__construct($start, $end, 'parallel', null, $jobs, $workers);
	}
}

/** Written labels and the recomputable parameter permutation of a labeled call or construction. */
final class Named_Arguments
{
	/** @var int[] Prepared parameter slots in written order, then omitted defaults in declaration order. */
	public private(set) array $slots /** list<uint32> */ = [];

	/** @param string[] $labels Written labels indexed by source argument position. */
	public function __construct(public private(set) array $labels /** array<uint32,string> */)
	{
	}

	/** Resolve against the current published signature. Only explicit operands can consume a slot. */
	public function bind_slots(ast_invocation_expression $site, named_argument_signature|runtime_function $function,
		?int $variadic = null): void
	{
		$names = [];
		if ($function instanceof runtime_function) $names = array_flip($function->parameter_names);
		else foreach ($function->parameters as $slot => $parameter) {
			$names[$parameter->name()] = $slot;
		}
		$slots = [];
		$used = [];
		foreach ($site->arguments as $position => $argument) {
			$label = $this->labels[$position] ?? null;
			$slot = $label === null ? $position : ($names[$label] ?? null);
			if ($slot === null) {
				$target = $function instanceof ast_lambda_expression ? $site->name : $function->name();
				throw new diagnostic($site->source(), $argument->byte_start(), 'Unknown named argument: ' . $label . ' on ' . $target);
			}
			if ($slot === $variadic && ($label !== null || !($site->unpacked ?? false))) throw new diagnostic($site->source(), $argument->byte_start(), 'Named arguments may only bind fixed parameters');
			if (!isset($function->parameters[$slot])) throw new diagnostic($site->source(), $argument->byte_start(), 'Too many positional arguments');
			if (isset($used[$slot])) throw new diagnostic($site->source(), $argument->byte_start(), 'Parameter supplied twice: ' . $label);
			$used[$slot] = true;
			$slots[] = $slot;
		}
		foreach ($names as $name => $slot) {
			if ($slot === $variadic || isset($used[$slot])) continue;
			if ($function instanceof runtime_function && $slot >= $function->required_parameters && $slot >= count($slots)) continue;
			if ($function instanceof runtime_function || $function->requires_fixed_argument($slot)) {
				throw new diagnostic($site->source(), $site->byte_start(), 'Missing required argument: ' . $name);
			}
			$slots[] = $slot;
		}
		$this->slots = $slots;
	}

	/** True when native parameter order differs from the required evaluation order. */
	public function reordered(): bool
	{
		foreach ($this->slots as $index => $slot) {
			if ($index !== $slot) return true;
		}
		return false;
	}

	public function reset_preparation(): void
	{
		$this->slots = [];
	}
}

/** Source function or method call with at least one written argument label. */
final class ast_named_call extends ast_call_expression
{
	public const string UNSUPPORTED_TARGET = 'Named arguments require a direct source function, method, constructor or local lambda, or a runtime free function with published parameter names';

	public private(set) Named_Arguments $named;

	/** @param ast_expression[] $arguments @param string[] $labels */
	public function __construct(int $start /** uint32 */, int $end /** uint32 */, string $name, ?token_kind $separator,
		array $arguments /** list<ast_expression> */, ?ast_expression $receiver, array $labels /** array<uint32,string> */, call_qualifier $qualifier,
		public private(set) bool $unpacked = false)
	{
		parent::__construct($start, $end, $name, $separator, $arguments, $receiver, $qualifier);
		$this->named = new Named_Arguments($labels);
	}

	public function reset_preparation(): void
	{
		parent::reset_preparation();
		$this->named->reset_preparation();
	}
}

/**
 * Source-owned body syntax and local collection are published together after its closing brace.
 *
 * PHP-flavor body:
 * ```text
 * function ping(): void { echo 8; return; }
 * ```
 * The body owns the echo and return statements, local collection and completed body facts.
 */
final class ast_function_body extends ast_statement_block implements dependency_watcher, reference_call_node
{
	/** PROPERTIES */
	public bool $owns_receiver = false;
	/**
	 * Calls that forward the current payload, separated from calls made without a transferable owner.
	 *
	 * @var ast_call_expression[] Non-owning references to calls in the body.
	 */
	public array $receiver_calls /** list<ast_call_expression> */ = [];
	/** @var ast_call_expression[] Non-owning references to calls without an available receiver. */
	public array $unavailable_receiver_calls /** list<ast_call_expression> */ = [];
	/** Native non-owning queue reference; null outside incremental ownership or after retirement. */
	private ?preparation_work $preparation_work = null;
	/** Native weak<ast_local_declaration>; the statement tree owns the selected length initializer. */
	public ?ast_local_declaration $byte_view_length = null;

	/** PREP FACTS */
	/** Prepared fact: a direct invocation only observes or updates scalar payloads without escape or re-entry. */
	public private(set) bool $preserves_projection = false;
	/** Prepared fact: a value call preserves storage when its signature binders are scalar. */
	public private(set) bool $preserves_scalar_projection = false;
	/** Prepared fact: non-owning direct calls required by an otherwise successful invocation proof. @var ast_call_expression[] */
	public private(set) array $projection_calls /** list<ast_call_expression> */ = [];
	/** Preparation state: true only after successful whole-body preparation. */
	private bool $prepared = false;
	/** Prepared fact: symbolic uses for this generation. Absent for ordinary or invalidated bodies. */
	private ?body_demands $demands = null;
	/** Prepared fact: the selected PHP entry reaches its implicit zero exit. */
	public bool $implicit_zero_exit = false;
	/** Prepared cache: entry-target context; null for ordinary function bodies. */
	private ?int $exit_digits /** uint8 */ = null;
	/** Preparation statistics: statements visited by the last successful body preparation; zero before completion. */
	public int $statement_visits /** uint32 */ = 0;
	/** Preparation statistics: expressions visited by the last successful body preparation; zero before completion. */
	public int $expression_visits /** uint32 */ = 0;
	/** Preparation statistics: name lookups performed by the last successful body preparation; zero before completion. */
	public int $name_lookups /** uint32 */ = 0;

	/** METHODS */
	public function cycle_return_target(): ?statement_return_target
	{
		return $this->parent;
	}

	/** Attach only after successful frontend publication; null retires replaced or removed syntax. */
	public function attach_preparation_work(?preparation_work $work, string $source_key = ''): void
	{
		if (($work !== null) && ($source_key === '')) {
			throw new \LogicException('Preparation work requires a source key');
		}
		$source_key = $work === null ? '' : $source_key;
		if (($this->preparation_work === $work) && ($this->dependency_source_key() === $source_key)) {
			return;
		}
		if (!$this->parent->is_static) $this->preparation_work?->retire($this->dependency_source_key(), $this);
		$this->preparation_work = $work;
		$this->parent->bind_source_key($source_key);
		if (!$this->parent->is_static) $work?->register($source_key, $this);
	}

	/** Full-program preparation binds its logical source identity before registering any watches. */
	public function bind_source_key(string $source_key): void
	{
		if ($this->preparation_work !== null) {
			throw new \LogicException('Attached source identity belongs to the incremental coordinator');
		}
		$this->parent->bind_source_key($source_key);
	}

	/** Bound logical source key; standalone analysis uses its source path as the unit identity. */
	public function dependency_source_key(): string
	{
		return $this->parent->dependency_source_key();
	}

	/** Invalidate completion only; observers never rebuild or traverse cached statements here. */
	public function invalidate_dependencies(): void
	{
		$this->prepared = false;
		$this->detach_demands();
		$this->implicit_zero_exit = false;
		$this->queue_change();
		$this->root()->begin_preparation();
	}

	/** Authored static bodies signal defining-unit edits. Only reachable private instances run their executable work. */
	private function queue_change(): void
	{
		if ($this->preparation_work === null) return;
		if ($this->parent->is_static) $this->preparation_work->change_source($this->dependency_source_key());
		else $this->preparation_work->enqueue($this->dependency_source_key(), $this);
	}

	public function is_prepared(?entry_target $target = null): bool
	{
		return ($this->prepared) && ($this->exit_digits === $target?->digits);
	}

	/** Release the bindings and cached results of the previous preparation. */
	public function reset_preparation(): void
	{
		$this->prepared = false;
		$this->detach_demands();
		$this->preserves_projection = $this->preserves_scalar_projection = false;
		$this->projection_calls = [];
		$this->queue_change();
		$this->byte_view_length = null;
		$this->owns_receiver = false;
		$this->receiver_calls = $this->unavailable_receiver_calls = [];
		if ($this->parent->is_constructor()) $this->parent->parent->observes_constructing_receiver = false;
		$this->name_lookups = 0;
		$this->expression_visits = 0;
		$this->statement_visits = 0;
	}

	/** Detach the summary with its source generation. Keep the published plan for ABI comparison. */
	private function detach_demands(): void
	{
		if (!$this->demands) return;
		$this->parent->summarize_generic(null);
		$this->demands = null;
	}

	/** Only a successfully prepared symbolic body has a readable demand sequence. */
	public function demands(): body_demands
	{
		if (!$this->prepared || !$this->demands) throw new \LogicException('Missing prepared body demands');
		return $this->demands;
	}

	/** Publish body completion and the target context only after all statement facts settle. */
	public function settle_preparation(int $statements /** uint32 */, int $expressions /** uint32 */, int $lookups /** uint32 */,
		?entry_target $target = null, ?body_demands $demands = null): void
	{
		if ($this->prepared) {
			throw new \LogicException('Function body is already prepared');
		}
		// Publish only this body's evidence. The coordinator checks callers after every callee has settled.
		$function = $this->parent;
		if ($target === null && $function->supports_scoped_borrow()) {
			$candidate = $function->has_receiver();
			foreach ($function->parameters as $parameter) {
				if ($parameter->mode !== passing_mode::value) $candidate = true;
			}
			$scalar_inputs = $function->supports_storage_summary();
			if ($candidate || $scalar_inputs) {
				$proof = new Storage_Stability(storage_interval::invocation, track_calls: $scalar_inputs);
				if ($proof->observe($this)) {
					$this->projection_calls = $proof->calls;
					$this->preserves_projection = !$this->projection_calls;
				}
			}
			if ($function->is_generic_template() && $function->supports_storage_summary(true)) {
				$this->preserves_scalar_projection = $this->preserves_projection;
				if (!$this->preserves_projection && !$this->projection_calls) {
					$proof = new Storage_Stability(storage_interval::invocation, track_calls: true, scalar_family: $function);
					if ($proof->observe($this)) {
						$this->projection_calls = $proof->calls;
						$this->preserves_scalar_projection = !$this->projection_calls;
					}
				}
			}
		}
		if ($function->is_symbolic_generic() !== ($demands !== null)) throw new \LogicException('Inconsistent symbolic body demands');
		$demands?->publish(Last_Use_Transfer::terminal_buffer_write($this));
		$this->demands = $demands;
		$this->statement_visits = $statements;
		$this->expression_visits = $expressions;
		$this->name_lookups = $lookups;
		$this->exit_digits = $target?->digits;
		$this->prepared = true;
		$this->preparation_work?->complete($this->dependency_source_key(), $this);
	}

	/** Borrow a direct identity return from this lexical body. The immediate form
	 * excludes intervening observers between construction and the final read. */
	public function returned_local(bool $immediate = false): ?ast_local_declaration
	{
		$this->require_prepared();
		$last = count($this->statements) - 1;
		$return = $this->statements[$last] ?? null;
		if (!$return instanceof ast_return_statement || !$return->value instanceof ast_name_expression
			|| $return->conversion() !== value_conversion::identity) return null;
		$local = $return->value->local_binding();
		if (!$local || $local::class !== ast_local_declaration::class) return null;
		if ($immediate) return ($this->statements[$last - 1] ?? null) === $local ? $local : null;
		return $local->parent === $this ? $local : null;
	}

	/** Query the prepared operation only when lowering this body's private collection-reader entry. */
	public function reads_parameter_without_copy(ast_parameter_declaration $parameter, ?ast_parameter_declaration $key): bool
	{
		$count = count($this->statements);
		if ($count < 1 || $count > 2) return false;
		$return = $this->statements[$count - 1];
		if (!($return instanceof ast_return_statement) || $return->value === null || $return->conversion() !== value_conversion::identity) return false;
		$value = $return->value;
		if ($value->type_def() !== $this->parent->return_type_def()) return false;
		if ($count === 2) {
			$local = $this->statements[0];
			if ($local::class !== ast_local_declaration::class || !($value instanceof ast_name_expression) || !$value->refers_to($local)
				|| $local->initialization() !== value_conversion::identity || $local->initializer->type_def() !== $local->type_def()) return false;
			$value = $local->initializer;
		}

		return $this->reads_collection($value, $parameter, $key);
	}

	/** Match a prepared read of the collection parameter and its optional key parameter. */
	private function reads_collection(ast_expression $value, ast_parameter_declaration $collection, ?ast_parameter_declaration $key): bool
	{
		$index = null;
		if ($value instanceof ast_index_expression) {
			if (!($value->receiver->type_def() instanceof readonly_index_lookup_type)) return false;
			$receiver = $value->receiver;
			$index = $value->index;
		} elseif ($value instanceof ast_call_expression && $value->cardinality !== null) {
			$receiver = $value->arguments[0];
		} elseif ($value instanceof ast_call_expression && $value->receiver === null && count($value->arguments) === 2
			&& ($binding = $value->runtime_binding()) !== null && ($type = $collection->type_def()) instanceof key_presence_type
			&& $binding === $type->presence_function() && $value->conversion(0) === value_conversion::identity
			&& $value->conversion(1) === value_conversion::identity) {
			[$receiver, $index] = $value->arguments;
		} else {
			return false;
		}
		if (!($receiver instanceof ast_name_expression) || !$receiver->refers_to($collection)) return false;
		if ($key !== null) return $index instanceof ast_name_expression && $index->refers_to($key);
		return $index === null || $index->is_effect_free_literal();
	}

	public function require_prepared(): void
	{
		if (!$this->prepared) {
			throw new \LogicException('Function preparation is not complete');
		}
	}

}

/**
 * Stable discovery identity: header fields never change, and only its source owner fills later slots.
 *
 * PHP-flavor function:
 * ```text
 * function ping(): void { return; }
 * ```
 * short_name is ping, return_type_reference names void, and return_type_def() is unavailable until declaration preparation.
 */
class ast_function_declaration extends ast_node implements named_argument_signature, ast_record_member, dependency_watcher, callable_signature, statement_return_target
{
	use ast_declaration { name as private namespace_name; }
	use ast_parameter_list;
	use trait_member_origin;

	/** PROPERTIES */
	public private(set) bool $exported = false;
	/** Written #[Specialize] policy, retained on reparsed implementation headers. */
	public private(set) bool $physical_specialization = false;
	public private(set) ?library_projection_export $projection_export = null;

	public private(set) bool $is_private;
	public private(set) bool $is_protected;
	/** Written free-function modifier; the return type names the eventual value. */
	public bool $is_async = false;
	public private(set) bool $is_implicit_entry;
	public private(set) bool $is_static;
	/** Written method intent, populated by Record_Syntax before publication. */
	public bool $is_virtual = false;
	public bool $is_abstract = false;
	/** Stable logical source identity belongs to the callable, including declarations without a body. */
	private string $source_key = '';
	/** @var array<string,int> Declared binders in written order with their capability flags. */
	public private(set) array $generic_parameters /** array<string,int> */ = [];
	/** @var array<string,type_definition> Abstract or concrete bindings indexed by declared name. */
	public private(set) array $generic_arguments /** array<string,type_definition> */ = [];
	/** Source-local return edge, before graph closure. */
	public private(set) ?shared_generic_plan $generic_summary = null;
	/** Source-local reason a valid symbolic operation has no shared implementation. */
	public private(set) ?string $generic_failure = null;
	/** Signature-only binding to the prepared declaration owned by this unit. */
	public private(set) ?ast_function_declaration $shared_body = null;
	/** Settled implementation or adapter convention after all sources join. */
	public private(set) ?shared_generic_plan $shared_plan = null;

	public bool $is_override = false;
	public bool $is_final = false;
	/** First callable modifier token, null for unmarked declarations. */
	public ?int $modifier_start /** uint32|null */ = null;
	/** Native owning return type syntax; absence is distinct from an unresolved return type. */
	public private(set) ?ast_type_reference $return_type_reference;
	/** @var ast_parameter_declaration[] Native owning signature syntax in positional order. */
	public private(set) array $parameters /** list<ast_parameter_declaration> */;
	/** Exclusive header token boundary. */
	public private(set) int $header_end /** uint32 */;
	/** Native owning; function syntax child. */
	private ?ast_function_body $body = null;
	/** Native non-owning coordinator for signatures that depend on application payload identities. */
	private ?Dependency_Watches $signature_dependencies = null;
	/** Private callable slot for a concrete generic signature. */
	private ?symbol_entry $signature_symbol = null;
	/** Original method syntax supplies tokens and imports for a receiver-bound implementation. */
	public private(set) ?ast_function_declaration $generic_origin = null;
	public private(set) ?ast_function_declaration $generic_method_origin = null;

	/** PREP FACTS */
	/** Prepared fact: non-owning called-type identity of a private implementation. */
	public private(set) ?called_method_instance $instance = null;
	/** Prepared fact: inherited callable contract validated after signature settlement. */
	public bool $method_contract_ready = false;
	/** Prepared fact: nearest overridden declaration needing a shared-value bridge; native non-owning. */
	public ?self $adapted_base = null;
	/** Prepared fact: calling convention shared by every implementation of a virtual slot. */
	public bool $needs_receiver_control = false;
	/** Prepared fact: this override introduces its own signature alongside the inherited slots. */
	public bool $introduces_slot = false;
	/** Prepared fact: canonical return type; settled before any body consumes this declaration. */
	protected ?type_definition $return_type_def = null;
	/** Prepared fact: ordinal of the sole writable parameter supplying returned storage. */
	public private(set) ?int $reference_return_origin /** uint32|null */ = null;

	/** CONSTRUCTOR */
	/**
	 * Initialize syntax identity and attach supplied children to their owning node.
	 *
	 * $start: token position.
	 * $header_end: exclusive token position.
	 * @param ast_parameter_declaration[] $parameters
	 */
	public function __construct(string $name, ?ast_type_reference $return_type_reference, int $start /** uint32 */,
		int $header_end /** uint32 */,
		bool $is_implicit_entry = false, ?string $namespace = null, array $parameters /** list<ast_parameter_declaration> */ = [], bool $static = false, bool $private = false, bool $protected = false,
		public private(set) bool $returns_reference = false)
	{
		$this->is_static = $static;
		$this->is_protected = $protected;
		$this->short_name = $name;
		$this->namespace = $namespace;
		$this->is_private = $is_implicit_entry || $private;
		$this->is_implicit_entry = $is_implicit_entry;
		$this->return_type_reference = $return_type_reference;
		$return_type_reference?->attach($this);
		$this->header_end = $header_end;
		$this->parameters = $parameters;
		foreach ($parameters as $parameter) {
			$parameter->attach($this);
		}
		parent::__construct($start, $header_end, true);
	}

	/** METHODS */
	public function mark_specialized(int $start /** uint32 */): void
	{
		$this->physical_specialization = true;
		$this->modifier_start = $start;
	}

	public function mark_exported(): void
	{
		$this->exported = true;
	}

	public function settle_projection_export(library_projection_export $export): void
	{
		$this->projection_export = $export;
	}

	public function summarize_generic(?shared_generic_plan $summary, ?string $failure = null): void
	{
		$this->generic_summary = $summary;
		$this->generic_failure = $summary ? null : $failure;
	}

	public function bind_shared_body(?self $body): void
	{
		$this->shared_body = $body;
	}

	public function publish_shared_plan(?shared_generic_plan $plan): void
	{
		$this->shared_plan = $plan;
	}

	/** Retain authored binders and their capabilities. @param array<string,int> $parameters */
	public function set_generic_parameters(array $parameters /** array<string,int> */): void
	{
		$this->generic_parameters = $parameters;
	}

	/** Associate the binders with abstract or concrete types in declared order. @param type_definition[] $arguments */
	public function bind_generic_arguments(array $arguments /** list<type_definition> */): void
	{
		$this->generic_arguments = array_combine(array_keys($this->generic_parameters), $arguments);
	}

	public function is_generic_template(): bool
	{
		return $this->generic_parameters !== [] && ($this->generic_arguments === [] || self::has_symbolic_argument($this->generic_arguments));
	}

	/** Abstract contract checks do not request executable specializations. */
	public function is_symbolic_generic(): bool
	{
		return $this->is_generic_template() || ($this->parent instanceof ast_record_declaration
			&& self::has_symbolic_argument($this->parent->generic_arguments));
	}

	/** Shared algorithms distinguish application owners shadowing private SDK collection names.
	 * Diagnostics and source indexes retain the authored qualified name. */
	public function name(bool $shared = false): string
	{
		if (!(($this->parent ?? null) instanceof ast_method_owner)) return $this->namespace_name();
		$owner = $this->parent;
		$name = $owner->name();
		if ($shared) {
			$types = $owner->root()->type_availability;
			$family = array_search($name, $types->standard_collections, true);
			if ($family !== false && $owner->symbol_key() !== $types->collection_symbol($family)) $name = $owner->symbol_key();
		}
		return $name . '::' . $this->short_name;
	}

	public function duplicate_category(): declaration_duplicate_category
	{
		return declaration_duplicate_category::function_declaration;
	}

	/** Canonical global handle; the local declaration key remains usable by source-scope indexes. */
	public function symbol_key(): string
	{
		if (($this->parent ?? null) instanceof ast_method_owner) return 'method:' . $this->name();
		return 'func:' . ($this->is_implicit_entry ? 'main' : $this->name());
	}

	/** Signature-only eligibility keeps cross-unit declarations stable across reader/writer edits. */
	public function private_reader_input(): ?ast_parameter_declaration
	{
		if ($this->parameters === [] || count($this->parameters) > 2 || $this->parent instanceof ast_method_owner || $this->is_async || $this->returns_reference
			|| !$this->return_type_def()->copy_has_no_observable_effects()) return null;
		$key = $this->parameters[1] ?? null;
		if ($key !== null && ($key->mode !== passing_mode::value || !$key->type_def()->copy_has_no_observable_effects())) return null;
		$input = $this->parameters[0];
		return $input->mode === passing_mode::value && !($input->type_reference instanceof ast_variadic_type_reference)
			&& $input->type_def()->private_copy_allocation_only() ? $input : null;
	}

	/** Written virtual intent is validated before emission; inherited overrides stay virtual. */
	public function has_virtual_dispatch(): bool
	{
		return $this->is_virtual || $this->is_override || $this->is_abstract;
	}

	/** Scalar inputs can be forwarded. The caller must prove each reference effect against its selected storage. */
	public function supports_storage_summary(bool $scalar_arguments = false): bool
	{
		if (!$this->supports_scoped_borrow() || $this->has_receiver() || $this->variadic_slot() !== null
			|| !$this->return_type_ready() || $this->optional_body() === null) return false;
		$family = $scalar_arguments ? $this : null;
		foreach ($this->parameters as $parameter) {
			if (!Storage_Stability::plain($parameter->type_def(), $family)) return false;
		}
		$result = $this->return_type_def();
		return $result->return_behavior() === return_behavior::no_value || Storage_Stability::plain($result, $family);
	}

	/** A stable slot can be lent for the duration of this direct call. */
	public function supports_scoped_borrow(): bool
	{
		return !$this->returns_reference && $this->supports_direct_borrow();
	}

	/** Whole parameter slots may also be forwarded by a same-origin reference return. */
	public function supports_direct_borrow(): bool
	{
		return !$this->is_async && !$this->is_constructor()
			&& !$this->has_virtual_dispatch() && !ast_function_declaration::produces_iterator($this);
	}

	/** An explicitly final instance method with a single concrete implementation and no virtual slot. */
	public function is_direct_final_method(): bool
	{
		return $this->is_final && !$this->is_static && !$this->has_virtual_dispatch()
			&& $this->parent instanceof ast_record_declaration && $this->parent->kind !== record_kind::interface_type;
	}

	public function has_receiver(): bool
	{
		return $this->parent instanceof ast_method_owner && !$this->is_static;
	}

	/** Enforce lexical access for a call or an implicit inline-field initialization. */
	public function require_access(ast_node $context, ast_node $site, ?record_type_definition $receiver = null,
		?dependency_watcher $watcher = null): void
	{
		if ($this->parent instanceof ast_file_node && ($family = $this->parent->type_availability->source_collection) !== null
			&& ($family === 'weak_identity' || ($this->parent->type_availability->collection_projections[$family]['ordinal'] ?? null) === $this->short_name)
			&& $site->lexical_root() !== $this->parent) {
			throw new diagnostic($site->source(), $site->byte_start(), 'Private collection operation');
		}
		if ($this->is_protected && !$this->parent->definition->permits_protected_access($context,
			($this->is_constructor() || $this->is_static) ? null : $receiver, $watcher)) {
			$kind = $this->is_constructor() ? 'constructor' : 'method';
			throw new diagnostic($site->source(), $site->byte_start(), 'Cannot call protected ' . $kind . ' ' . $this->name());
		}
		if ($this->is_private && $context !== $this->parent) {
			$kind = $this->is_constructor() ? 'constructor' : 'method';
			throw new diagnostic($site->source(), $site->byte_start(), 'Cannot call private ' . $kind . ' ' . $this->name());
		}
	}

	/** Hidden receiver operand used by owning methods and observing constructor chains. */
	public function takes_receiver_control(): bool
	{
		return $this->needs_receiver_control || ($this->is_constructor() && $this->parent->definition->needs_construction_control());
	}

	public function is_constructor(): bool
	{
		return $this->short_name === '__construct' && ($this->parent ?? null) instanceof ast_record_declaration;
	}

	public function is_destructor(): bool
	{
		return $this->short_name === '__destruct' && ($this->parent ?? null) instanceof ast_record_declaration;
	}

	public function bind_instance(?called_method_instance $instance): void
	{
		$this->instance = $instance;
	}

	public function set_adapted_base(?ast_function_declaration $base): void
	{
		$this->adapted_base = $base;
	}

	/** Borrow the settled signature and lexical parent. Only the new executable subtree owns mutable body facts. */
	public function instantiate(called_method_instance $instance): self
	{
		$method = clone $this;
		$method->bind_instance($instance);
		$method->body = Parser::instance_body($this);
		$method->body->attach($method);
		return $method;
	}

	/** Attach the completed body once and settle the function token boundary. */
	public function complete_body(ast_function_body $body): void
	{
		if ($this->is_abstract || isset($this->end) || $body->start < $this->header_end) {
			throw new \LogicException('Invalid function body publication');
		}
		$body->attach($this);
		$this->settle_end($body->end);
		$this->body = $body;
	}

	/** Complete a bodyless declaration without inventing executable syntax. */
	public function complete_abstract(int $end /** uint32 */): void
	{
		if (!$this->is_abstract || isset($this->end) || $end < $this->header_end) {
			throw new \LogicException('Invalid abstract method completion');
		}
		$this->settle_end($end);
	}

	/** Null means no executable body; body() remains the checked concrete-body accessor. */
	public function optional_body(): ?ast_function_body
	{
		return $this->body;
	}

	public function bind_source_key(string $source_key): void
	{
		$this->source_key = $source_key;
	}

	/** Queue only executable bodies; signatures retain their own source identity. */
	public function attach_preparation_work(?preparation_work $work, string $source_key = ''): void
	{
		$this->body?->attach_preparation_work($work, $source_key);
		$this->source_key = $source_key;
	}

	public function body(): ast_function_body
	{
		return $this->body ?? throw new \LogicException('Function body is not complete');
	}

	/** Borrow this generation's original occurrences after admission, including symbolic bodies.
	 * An entry reader also checks the target used to settle its exit conversions. */
	public function prepared_body(?entry_target $target = null): ast_function_body
	{
		$body = $this->body();
		$body->require_prepared();
		if ($target !== null && !$body->is_prepared($target)) {
			throw new \LogicException('Entry preparation target changed');
		}
		return $body;
	}

	/** Start a new sequential analysis run; incremental reader quiescence is not implemented here. */
	public function reset_preparation(): void
	{
		$this->generic_summary = $this->shared_plan = $this->shared_body = null;
		$this->generic_failure = null;
		$this->projection_export = null;
		$this->return_type_def = null;
		$this->reference_return_origin = null;
		$this->method_contract_ready = false;
		$this->needs_receiver_control = false;
		$this->set_adapted_base(null);
		$this->introduces_slot = false;
		foreach ($this->parameters as $parameter) {
			$parameter->reset_preparation();
		}
		$this->body?->reset_preparation();
	}

	public function settle_return_type(type_definition $type, ?int $reference_origin /** uint32|null */ = null): void
	{
		if ($this->return_type_def !== null) {
			throw new \LogicException('Function return type is already settled');
		}
		$this->reference_return_origin = $reference_origin;
		$this->return_type_def = $type;
	}

	/** Preserve nominal dependency edges across replacement until the new signature settles. */
	public function retire_signature(?ast_function_declaration $replacement): void
	{
		$dependencies = $this->signature_dependencies;
		if ($dependencies === null) return;
		if ($replacement !== null) {
			$replacement->bind_source_key($this->dependency_source_key());
			$replacement->watch_signature($dependencies);
			$dependencies->replace_signature($this, $replacement);
		} else {
			$dependencies->forget($this);
			$dependencies->changed($this->root()->scope->parent->entry($this->symbol_key()));
		}
		$this->signature_dependencies = null;
	}

	public function bind_generic_origin(self $origin): void
	{
		$this->generic_origin = $origin;
		if ($origin->physical_specialization) $this->mark_specialized($origin->modifier_start);
	}

	public function bind_generic_method_origin(ast_function_declaration $origin): void
	{
		$this->generic_method_origin = $origin;
		if ($origin->physical_specialization) $this->mark_specialized($origin->modifier_start);
	}

	public function generic_method_source(): ?ast_file_node
	{
		return $this->generic_method_origin?->root();
	}

	/** Notify the callers of this instance when preparation retires its signature. */
	public function bind_signature_symbol(symbol_entry $symbol): void
	{
		$this->signature_symbol = $symbol;
	}

	public function watch_signature(?Dependency_Watches $dependencies): void
	{
		$this->signature_dependencies = $dependencies;
	}

	public function dependency_source_key(): string
	{
		return $this->source_key !== '' ? $this->source_key : $this->root()->source()->path;
	}

	/** A replaced payload changes the prepared function contract even when its written name stays the same. */
	public function invalidate_dependencies(): void
	{
		$this->return_type_def = null;
		$this->reference_return_origin = null;
		$this->method_contract_ready = false;
		$this->needs_receiver_control = false;
		$this->set_adapted_base(null);
		$this->introduces_slot = false;
		$this->body?->invalidate_dependencies();
		$this->root()->begin_preparation();
		$this->signature_dependencies?->changed($this->signature_symbol ?? $this->root()->scope->parent->entry($this->symbol_key()));
	}

	public function return_type_ready(): bool
	{
		return $this->return_type_def !== null;
	}

	public function return_type_def(): type_definition
	{
		return $this->return_type_def ?? throw new \LogicException('Function return type is not settled');
	}

	/** Return: token position. */
	public function name_position(): int /** uint32 */
	{
		if ($this->is_constructor() || $this->is_destructor()) return $this->return_type_reference->start;
		if ($this->source()->flavor === flavor::js && ($this->parent instanceof ast_method_owner)
			&& $this->lexical_root()->tokens->text_at($this->start) !== 'function') return $this->start;
		return $this->is_implicit_entry ? $this->start
			: ($this->source()->flavor === flavor::cpp ? $this->return_type_reference->end : $this->start + ($this->returns_reference ? 2 : 1));
	}

	/** Return: token position. */
	public function return_type_position(): int /** uint32 */
	{
		return $this->return_type_reference?->start ?? $this->start;
	}

	/** STATIC METHODS */
	/** Only an Iterator annotation defines a producer. Returning a cursor does not suspend an ordinary body. */
	public static function produces_iterator(statement_return_target $function): bool
	{
		return $function instanceof self && $function->return_type_reference?->name === Iterator_Contract::NAME;
	}

	/** Test whether the bound types still include a placeholder. @param type_definition[] $arguments */
	private static function has_symbolic_argument(array $arguments /** array<string,type_definition> */): bool
	{
		foreach ($arguments as $type) {
			if (Generic_Capabilities::symbolic($type)) return true;
		}
		return false;
	}
}

/**
 * Return syntax retains an optional value; analysis selects the enclosing body's return contract.
 *
 * Return syntax:
 * ```text
 * return 8;
 * return;
 * ```
 * Preparation checks the owning function return type; the entry retains its separate process-exit conversion.
 */
final class ast_return_statement extends ast_statement
{
	/** PROPERTIES */
	/** Native owning; optional return expression child. */
	public private(set) ?ast_expression $value;

	/** PREP FACTS */
	/** Prepared fact: entry or function return conversion; null before preparation or for a bare return. */
	protected ?int $conversion /** uint16|null */ = null;
	/** Prepared fact: the returned slot outlives this invocation. */
	private bool $returns_slot = false;

	/** CONSTRUCTOR */
	/**
	 * $start: token position.
	 * $end: exclusive token position.
	 */
	public function __construct(int $start /** uint32 */, int $end /** uint32 */,
		?ast_expression $value)
	{
		$this->value = $value;
		parent::__construct($start, $end);
		$value?->attach($this, observe: true);
	}

	/** METHODS */
	/** A private source can transfer only at its own direct final return. */
	public function transfers_private_result(): bool
	{
		$body = $this->parent;
		return $body instanceof ast_function_body && ($body->statements[array_key_last($body->statements)] ?? null) === $this
			&& $body->returned_local(immediate: true)?->type_def() instanceof private_value_transfer_type;
	}

	public function settle_conversion(int $conversion /** uint16 */, bool $returns_slot = false): void
	{
		if ($this->conversion !== null) {
			throw new \LogicException('Return conversion already settled');
		}
		$this->conversion = $conversion;
		$this->returns_slot = $returns_slot;
	}

	public function conversion(): int /** uint16 */
	{
		return $this->conversion ?? throw new \LogicException('Entry conversion is not settled');
	}

	public function reset_preparation(): void
	{
		$this->conversion = null;
		$this->returns_slot = false;
	}

	public function observe_storage(Storage_Stability $proof): bool
	{
		if (!$this->value) return true;
		if (!$proof->value($this->value) || !$proof->conversion($this->conversion())) return false;
		return !$this->returns_slot || $proof->effect(storage_effect::escape);
	}
}

/** A provider selects the concrete function during preparation. Host expressions own its arguments. */
final class ast_provider_call extends ast_call_expression
{
	public private(set) provider_syntax $syntax;

	/** @param ast_name_expression[] $arguments */
	public function __construct(int $start, int $end, string $name, array $arguments /** list<ast_name_expression> */, provider_syntax $syntax)
	{
		parent::__construct($start,$end,$name,null,$arguments);
		$this->syntax = $syntax;
	}
}

/** Callable file body, published only under its selected source path. */
final class ast_file_body extends ast_function_declaration
{
	/** @param ast_parameter_declaration[] $parameters */
	public function __construct(source_file $source, ast_type_reference $type, int $start /** uint32 */, int $end /** uint32 */, ?string $namespace, array $parameters /** list<ast_parameter_declaration> */)
	{
		parent::__construct(':file_' . hash('sha256', $source->logical_path ?? $source->path), $type, $start, $end,
			namespace: $namespace, parameters: $parameters);
	}

	public function symbol_key(): string
	{
		return 'file:' . $this->source()->path;
	}
}

/** A require or require_once call with its resolved file path. */
final class ast_file_call extends ast_call_expression
{
	/** @param ast_expression[] $arguments */
	public function __construct(int $start /** uint32 */, int $end /** uint32 */, public private(set) string $path, public private(set) bool $once, array $arguments /** list<ast_expression> */)
	{
		parent::__construct($start, $end, $once ? 'require_once' : 'require', null, $arguments);
	}
}
