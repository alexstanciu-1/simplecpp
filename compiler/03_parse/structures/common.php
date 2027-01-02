<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Analysis selects the default type and checks range; parsing retains exact decimal spelling.
 *
 * Literal syntax:
 * ```text
 * return 0008;
 * ```
 * The node retains the token spelling 0008; preparation later checks and normalizes it to 8.
 */
class ast_integer_expression extends ast_key_literal
{
	use literal_evaluation;

	public function settle_integer(int $value /** int64 */): void
	{
		$this->settle_value(type_registry::integer(), $value);
	}

	public function integer(): int /** int64 */
	{
		return $this->constant() ?? throw new \LogicException('Integer value is not prepared');
	}
}

/** An implicit integer key in a positional PHP binding. */
final class ast_destructure_position extends ast_integer_expression
{
	public function __construct(int $start /** uint32 */, public private(set) int $position /** uint32 */)
	{
		parent::__construct($start, $start + 1);
	}
}

/**
 * Decimal floating syntax retains its exact source tokens; preparation owns the rounded binary64 payload.
 * Example: $amount float = -1.25e-3; spans the sign and literal, without an independent unary operator node.
 */
final class ast_float_expression extends ast_expression
{
	use literal_evaluation;

	public function settle_floating(float $value /** float64 */): void
	{
		$this->settle_value(type_registry::floating(), $value);
	}

	public function floating(): float /** float64 */
	{
		$value = $this->constant();
		return is_float($value) ? $value : throw new \LogicException('Floating value is not prepared');
	}
}

/**
 * A core keyword literal, such as true, false or null; metadata supplies its semantic identity and value.
 * Example: $ready bool = false; stores false as syntax, then prepares a known boolean payload.
 */
final class ast_keyword_expression extends ast_expression
{
	use literal_evaluation;

	public private(set) string $word;

	/** $start and $end are token boundaries, with exclusive end. */
	public function __construct(string $word, int $start /** uint32 */, int $end /** uint32 */)
	{
		parent::__construct($start, $end);
		$this->word = $word;
	}

	public function settle_boolean(type_definition $type, bool $value): void
	{
		$this->settle_value($type, $value, true);
	}

	/** Null and explicit carrier sentinels are known by their literal type alone. */
	public function settle_keyword(type_definition $type): void
	{
		$this->settle_value($type, null, true);
	}
}

/**
 * A value-name read; preparation selects local/global storage or an immutable constant through its normalized name.
 *
 * PHP-flavor reference:
 * ```text
 * echo $value;
 * ```
 * The expression stores value as its name; source tokens retain the leading dollar.
 */
class ast_name_expression extends ast_storage_root implements ast_take_output
{
	/** PROPERTIES */
	public private(set) string $name;
	/** JS dotted value/member ambiguity; rooted paths bypass local values. */
	public private(set) bool $member_syntax;
	/** PHP bare names select constants; dollar-prefixed syntax selects variable storage. */
	public private(set) bool $constant_only;

	/** PREP FACTS */
	/**
	 * Prepared fact: local AST identity, stable source symbol or runtime constant; null until prepared.
	 * Native non-owning; locals belong to body syntax, parameters to signatures, stable entries to the compilation scope.
	 */
	protected ?prepared_name_target $binding = null;
	/** Prepared fact: selected enum case, borrowed from its declaration. */
	public private(set) ?ast_payload_enum_case $payload_case = null;

	/** CONSTRUCTOR */
	/**
	 * $start: token position.
	 * $end: exclusive.
	 */
	public function __construct(string $name, int $start /** uint32 */, int $end /** uint32 */, bool $member_syntax = false, bool $constant_only = false)
	{
		$this->name = $name;
		$this->member_syntax = $member_syntax;
		$this->constant_only = $constant_only;
		parent::__construct($start, $end);
	}

	/** METHODS */
	public function publish_use(operation_requirements $inputs): bool
	{
		return $inputs->read_input($this);
	}

	/** Snapshot the latest write or initializer; unknown suppresses stale facts after borrowing or through aliases. */
	public function settle_local(ast_local_binding $local, ?local_scalar_fact $write = null, bool $unknown = false, ?type_definition $view = null): void
	{
		if ($write !== null && $write !== $local && (!($write instanceof ast_assignment_statement) || $write->local_def() !== $local)) {
			throw new \LogicException('Read and latest write must refer to the same local');
		}
		$current = $write ?? $local;
		$this->settle_value($view ?? $local->type_def(), $unknown ? null : $current->constant(), !$unknown && $current->constant_known());
		$this->binding = $local;
		if ($view === null || $view === $local->type_def()) {
			$this->select_access(Readonly_Access::readonly_origin($local) === null
				? expression_access::mutable_slot : expression_access::readonly_slot);
		}
	}

	/** Bind this read through its dominating test; a selected union arm supplies the occurrence type. */
	public function settle_guard(ast_object_access_expression $guard, bool $narrow = false): void
	{
		if ($narrow) $this->settle_value($guard->target_type(), null);
		$this->detach_access();
		$this->binding = $guard;
		$guard->used_as_guard = true;
	}

	public function guard(): ?ast_object_access_expression
	{
		return $this->binding instanceof ast_object_access_expression ? $this->binding : null;
	}

	/** Case reads retain only the owned case link; nominal identity is never a scalar constant fact. */
	public function settle_enum_case(ast_enum_case $case): void
	{
		$this->binding = $case;
		$this->settle_value($case->parent->definition, null);
	}

	public function settle_payload_case(ast_payload_enum_case $case, record_type_definition $type): void
	{
		$this->payload_case = $case;
		$this->settle_value($type, null);
	}

	/** Global storage is mutable in intent; its initializer is not a constant fact at a read occurrence. */
	public function settle_global(symbol_entry $symbol): void
	{
		$global = $symbol->declaration();
		if (!($global instanceof ast_global_declaration)) {
			throw new \LogicException('Expected a global variable symbol');
		}
		$this->settle_value($global->type_def(), null);
		$this->binding = $symbol;
	}

	/** Constant reads retain their live symbol and occurrence value fact; strings stay on the initializer AST. */
	public function settle_constant(symbol_entry $symbol): void
	{
		$constant = $symbol->declaration();
		if (!($constant instanceof ast_constant_declaration)) {
			throw new \LogicException('Expected a constant symbol');
		}
		if ($this instanceof ast_qualified_data) $this->settle_value($constant->type_def(), null);
		else $this->settle_value($constant->type_def(), $constant->constant(), $constant->constant_known());
		$this->binding = $symbol;
	}

	/** Installation paths are strings with a runtime origin and no foldable byte value. */
	public function settle_source_path(php_source_path $constant): void
	{
		$this->binding = $constant;
		$this->settle_value(type_registry::string(), null);
	}

	/** Module constants provide the value after ordinary source lookup has been observed. */
	public function settle_runtime_constant(runtime_integer_constant $constant): void
	{
		$this->settle_value(type_registry::integer(), $constant->value);
		$this->binding = $constant;
	}

	/** Resolve a published declaration through its live identity; direct local links stay within the owning body. */
	public function declaration(): name_binding
	{
		return $this->binding?->bound_name() ?? throw new \LogicException('Name reference is not settled or was removed');
	}

	public function refers_to(ast_local_binding $local): bool
	{
		return $this->binding === $local || ($this->binding instanceof ast_object_access_expression && $this->binding->operand->refers_to($local));
	}

	/** A lexical read has no effectful receiver. A reference-returning call has its own effects. */
	public function observe_storage(Storage_Stability $proof): bool
	{
		$origin = $this->reference_origin();
		return $origin !== null && $proof->effect(storage_effect::read, $origin);
	}

	public function direct_local_read(): bool
	{
		return $this->declaration() instanceof ast_local_binding;
	}

	public function reference_origin(): ?ast_local_binding
	{
		return $this->access->can_borrow(true) ? $this->local_binding() : null;
	}

	/** A resolved nonlocal constant has no parameter slot. A folded local may
	 * still name a projected address and must retain that binding. */
	public function inputs_published(): bool
	{
		if ($this->binding instanceof symbol_entry) return $this->binding->declaration() instanceof ast_constant_declaration;
		return !$this->local_binding() && $this->constant_known();
	}

	public function ordinary_storage(): bool
	{
		return $this->local_binding()?->ordinary_storage() ?? false;
	}

	/** Return local storage for this occurrence, following a narrowing guard to its original variable. */
	public function local_binding(): ?ast_local_binding
	{
		if ($this->binding instanceof ast_object_access_expression) return $this->binding->operand->local_binding();
		return $this->binding instanceof ast_local_binding ? $this->binding : null;
	}

	public function local_def(): ast_local_binding
	{
		return $this->local_binding() ?? throw new \LogicException('Local reference is not settled');
	}

	public function reset_preparation(): void
	{
		parent::reset_preparation();
		$this->binding = null;
		$this->payload_case = null;
	}
}

/** A static data access whose qualifier must run, e.g. produce()::$count or (p)::LIMIT. */
final class ast_qualified_data extends ast_name_expression
{
	/** Native owning qualifier expression. */
	public private(set) ast_expression $receiver;

	public function __construct(ast_expression $receiver, string $name, int $end /** uint32 */, bool $constant_only)
	{
		parent::__construct($name, $receiver->start, $end, constant_only: $constant_only);
		$this->receiver = $receiver;
		$receiver->attach($this, observe: true);
	}
}

/** Data selected from the current called type, e.g. static::$count or Static::STEP. */
final class ast_called_type_name extends ast_name_expression
{
}

/** A lexical ancestor data name, e.g. parent::$count or super.STEP. */
final class ast_ancestor_name extends ast_name_expression
{
}

/**
 * Owns a local name, optional written type and initializer; collection assigns its ID and preparation settles its type and known value.
 *
 * PHP-flavor declaration:
 * ```text
 * $value int = 3;
 * ```
 * short_name is value, type_reference names int, and the initializer is an integer expression.
 */
class ast_local_declaration extends ast_statement implements ast_local_binding
{
	use direct_name_target;
	use indirect_call_target;

	use ast_declaration;

	/** PROPERTIES */
	/** Native owning written type syntax; null when omitted, independently of later resolution. */
	public private(set) ?ast_type_reference $type_reference;
	/** Body-local declaration ordinal, assigned by collection. */
	public private(set) int $id /** uint32 */;
	/** Native owning; initializer syntax child. */
	public private(set) ast_expression $initializer;

	/** PREP FACTS */
	/** Prepared fact: a shared body can give this local ordinary contiguous storage and ordinary cleanup. */
	public private(set) bool $ordinary_storage = false;
	/** Prepared fact: canonical local type; null until successful declaration preparation or after reset. */
	protected ?type_definition $type_def = null;
	/** Prepared fact: initializer payload; known null is distinguished by constant_known. */
	protected int|float|bool|null $constant /** int64|float64|bool|null */ = null;
	/** Prepared fact: whether the initializer payload is known; false before settlement or after reset. */
	protected bool $constant_known = false;
	/** Prepared fact: destination-bound conversion; null until initialization is approved. */
	protected ?int $initialization /** uint16 */ = null;

	/** CONSTRUCTOR */
	/**
	 * $start: token position.
	 * $end: exclusive token position.
	 */
	public function __construct(int $start /** uint32 */, int $end /** uint32 */,
		string $name,
		?ast_type_reference $type_reference, ast_expression $initializer)
	{
		$this->short_name = $name;
		$this->namespace = null;
		$this->type_reference = $type_reference;
		$this->initializer = $initializer;
		parent::__construct($start, $end);
		$this->attach_children([$type_reference, $initializer]);
	}

	/** METHODS */
	public function duplicate_category(): declaration_duplicate_category
	{
		return declaration_duplicate_category::local_binding;
	}

	public function symbol_key(): string
	{
		return 'var:' . $this->declaration_key();
	}

	public function ordinary_storage(): bool
	{
		return $this->ordinary_storage;
	}

	public function storage_id(): int /** uint32 */
	{
		return $this->id;
	}

	/** Keep the omitted initializer as the syntax owner for incremental re-preparation. */
	public function supply_default(ast_expression $value): void
	{
		$value->attach($this->initializer);
		$this->initializer = $value;
	}

	public function identify(int $id /** uint32 */): void
	{
		$this->id = $id;
	}

	/** Restore the written initializer and discard its derived storage and conversion facts. */
	public function reset_preparation(): void
	{
		if (($this->initializer->parent ?? null) instanceof ast_struct_default) $this->initializer = $this->initializer->parent;
		$this->type_def = null;
		$this->constant = null;
		$this->constant_known = false;
		$this->initialization = null;
		$this->ordinary_storage = false;
	}

	/** Select only after the initializer, implicit construction and conversion have settled. */
	public function use_ordinary_storage(): void
	{
		$this->initialization();
		$this->ordinary_storage = $this::class === self::class;
	}

	/** Attach the approved initialization facts after source preparation and conversion checks succeed. */
	public function settle_type(type_definition $type, int|float|bool|null|constant_evaluation $constant /** int64|float64|bool|null|constant_evaluation */,
		bool $known = false, int $conversion /** uint16 */ = value_conversion::identity): void
	{
		if ($this->type_def !== null) {
			throw new \LogicException('Local type is already settled');
		}
		$this->type_def = $type;
		$this->constant = $constant === constant_evaluation::unavailable ? null : $constant;
		$this->constant_known = $constant !== constant_evaluation::unavailable && ($known || ($constant !== null));
		$this->initialization = $conversion;
	}

	public function type_def(): type_definition
	{
		return $this->type_def ?? throw new \LogicException('Local type is not settled');
	}

	/** Return: when known. */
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

	public function initialization(): int /** uint16 */
	{
		return $this->initialization ?? throw new \LogicException('Initialization is not prepared');
	}

	/**
	 * Recover the name position from the existing flavor grammar, without a retained wrapper/index.
	 *
	 * Return: token position.
	 */
	public function name_position(): int /** uint32 */
	{
		return $this->source()->flavor === flavor::cpp && $this->type_reference !== null
			? $this->type_reference->end : $this->start + ($this->source()->flavor === flavor::php ? 0 : 1);
	}

	/**
	 * Locate the authored type nominator for diagnostics without storing another span.
	 *
	 * Return: token position; requires a written type.
	 */
	public function type_position(): int /** uint32 */
	{
		if ($this->type_reference === null) {
			throw new \LogicException('No written local type');
		}
		return $this->type_reference->start;
	}

	public function observe_storage(Storage_Stability $proof): bool
	{
		return $this::class === self::class && Storage_Stability::plain($this->type_def())
			&& $proof->value($this->initializer) && $proof->conversion($this->initialization());
	}
}

/** Statement-scoped original RHS, inaccessible by a source identifier. */
final class ast_assignment_snapshot extends ast_local_declaration
{
	public function __construct(int $start /** uint32 */, int $end /** uint32 */, public private(set) string $context_target, ast_expression $value)
	{
		parent::__construct($start, $end, ':rhs_' . $start, null, $value);
	}
}

/** Statement-local receiver shared by the reads in a flat destructuring assignment. */
final class ast_destructure_source extends ast_local_declaration
{
	/** Prepared fact: earlier writes leave the selected local storage and its contents stable. */
	public bool $borrow = false;

	public function reset_preparation(): void
	{
		parent::reset_preparation();
		$this->borrow = false;
	}
}

/** Lexical alias declaration. Preparation publishes the original binding under this name. */
final class ast_local_alias extends ast_local_declaration
{
}

/** The source operation determines which reset permissions apply. */
enum reset_intent
{
	case restore_default;
	case restore_collection_before_release;
	case absence;
	case release;
}

/** Preparation selects the operation after validating source permissions. */
abstract class ast_reset_statement extends ast_storage_write
{
	public private(set) ?reset_intent $intent = null;

	protected function settle_reset(ast_local_binding $local, reset_intent $intent): void
	{
		$this->settle_binding($local);
		$this->intent = $intent;
	}

	public function reset_preparation(): void
	{
		parent::reset_preparation();
		$this->intent = null;
	}

	/** Dropping a slot's ownership need not destroy its last referent. */
	public function observe_storage(Storage_Stability $proof): bool
	{
		if ($this->intent === reset_intent::release) return $proof->effect(storage_effect::release);
		if ($this->intent === reset_intent::restore_collection_before_release
			|| ($this->intent === reset_intent::restore_default && Collection_Roles::mask($this->local_def()->type_def())))
			return $proof->effect(storage_effect::replace);
		return $proof->effect(storage_effect::unknown);
	}

	abstract public function prepare_reset(ast_local_binding $local): void;
}

/** Resets the value held in initialized local storage. */
final class ast_clean_statement extends ast_reset_statement
{
	public const string OPERATION = 'clean';

	/** Validate the target storage before recording the reset binding. */
	public function prepare_reset(ast_local_binding $local): void
	{
		$type = $local->type_def();
		if (Resolved_Value::record_layout($type) === $type && ($intent = Element_Provider::collection_reset($type)) !== null) {
			$this->settle_reset($local, $intent);
			return;
		}
		if (!$type instanceof default_reset_type && !Type_Resolution::published_collection($type) instanceof default_reset_type) {
			throw new diagnostic($this->source(), $this->byte_start(), 'Cannot clean storage of type ' . $type->diagnostic_name());
		}
		$this->settle_reset($local, $type instanceof stored_callable_source ? reset_intent::release : reset_intent::restore_default);
	}
}

/** Clear a single declared weak field on an existing receiver. */
final class ast_field_unset extends ast_statement
{
	public private(set) ast_field_expression $target;

	public function __construct(int $start /** uint32 */, int $end /** uint32 */, ast_field_expression $target)
	{
		parent::__construct($start, $end);
		$this->target = $target;
		$target->attach($this, observe: true);
	}
}

/** Reset the existing slot to its type's absent state. */
final class ast_unset_statement extends ast_reset_statement
{
	public const string OPERATION = 'unset';

	/** Validate the target storage before recording the reset binding. */
	public function prepare_reset(ast_local_binding $local): void
	{
		// Aliases always introduce a new name and resolve to their original slot.
		if (($local instanceof ast_closure_capture && $local->by_reference && ast_writable_element::origin($local) === null) || $this->name !== $local->declaration_key()
			|| ($local instanceof ast_parameter_declaration && $local->mode === passing_mode::reference)) {
			throw new diagnostic($this->source(), $this->byte_start(), 'Cannot unset a native alias or reference parameter');
		}
		$type = $local->type_def();
		if (Resolved_Value::optional_payload($type) !== null) {
			$type->require_write($this, true);
			$this->settle_reset($local, reset_intent::absence);
			return;
		}
		$release = Resolved_Value::allows_absence($type)
			&& in_array(Resolved_Value::storage_mode($type), [value_storage_mode::shared, value_storage_mode::weak], true);
		if (!$release && !$type instanceof stored_callable_source) {
			throw new diagnostic($this->source(), $this->byte_start(), 'Cannot unset storage of type ' . $type->name);
		}
		$this->settle_reset($local, reset_intent::release);
	}
}

/**
 * An authored write to an existing local; preparation attaches its binding and approved conversion.
 *
 * PHP-flavor write syntax:
 * ```text
 * $value = 3;
 * $value += 2;
 * ```
 * PHP first writes become declarations during parsing; this node represents a write to an existing local.
 */
class ast_assignment_statement extends ast_storage_write implements local_scalar_fact
{
	/** PROPERTIES */
	/** Native owning; assignment expression child. */
	public private(set) ast_expression $value;
	public private(set) assignment_intent $intent;
	/** Null is plain assignment; otherwise retain the underlying operation without a synthetic binary tree. */
	public private(set) ?binary_operator $operator;

	/** PREP FACTS */
	/** Prepared fact: publication into a plain destination after RHS conversion. */
	public private(set) ?replacement_mode $replacement = null;
	/** Prepared fact: approved RHS conversion for assignment or compound; null before settlement or after reset. */
	protected ?int $conversion /** uint16 */ = null;
	/** Prepared fact: compound settlement retains the calculation descriptor until reset. */
	protected ?type_definition $execution_type = null;
	/** Prepared fact: append text to the saved destination before write-back. */
	public private(set) bool $string_append = false;
	/** Prepared fact: conversion of the saved destination into the calculation type. */
	protected int $left_conversion /** uint16 */ = value_conversion::identity;
	/** Prepared fact: conversion of the calculated result back into the destination type. */
	protected int $write_back /** uint16 */ = value_conversion::identity;

	/** CONSTRUCTOR */
	/**
	 * $start: token position.
	 * $end: exclusive token position.
	 */
	public function __construct(int $start /** uint32 */, int $end /** uint32 */,
		string $name,
		ast_expression $value, assignment_intent $intent, ?binary_operator $operator = null,
		?ast_condition_assignment $expression = null, public private(set) ?ast_expression $selected = null)
	{
		$this->value = $value;
		$this->intent = $intent;
		$this->operator = $operator;
		parent::__construct($start, $end, $name);
		if ($expression !== null) $this->attach($expression, observe: true);
		else $this->attach_assignment_value($value);
	}

	/** METHODS */
	protected function attach_assignment_value(ast_expression $value): void
	{
		$value->attach($this, observe: true);
	}

	/** A literal integer or a direct local read permits the simple compound lowering. */
	public function simple_compound_rhs(): bool
	{
		return $this->value instanceof ast_integer_expression || ($this->value instanceof ast_name_expression
			&& $this->value->local_binding() !== null);
	}

	/** A continuing assignment already has a selected destination and therefore needs no second lookup. */
	public function settle_selected(type_definition $type, int $conversion /** uint16 */): void
	{
		$this->conversion = $conversion;
		$this->replacement = replacement_mode::prepare($type, $this->value, $conversion);
	}

	public function settle_assignment(ast_local_binding $local, int $conversion /** uint16 */): void
	{
		$this->settle_binding($local);
		$this->conversion = $conversion;
		$this->replacement = replacement_mode::prepare($local->type_def(), $this->value, $conversion, $local);
	}

	/** A guarded store uses ordinary assignment conversion even if presence skips its RHS at runtime. */
	public function prepare_coalescing_assignment(type_definition $storage, ?ast_local_binding $local = null): void
	{
		if (!$storage->supports_coalescing()) {
			throw new diagnostic($this->source(), $this->byte_start(), 'Coalescing assignment requires a published nullable carrier');
		}
		$this->conversion = $this->value->completion() === return_behavior::no_continuation
			? value_conversion::identity : $storage->prepare_conversion($this->value, conversion_context::assignment);
		$storage->require_write($this, $this->conversion === value_conversion::empty_carrier);
		if ($local !== null) $this->settle_binding($local);
	}

	/** Conditional writes select a branch; only eager compounds have calculation facts. */
	public function calculates_value(): bool
	{
		return $this->operator !== null && $this->operator !== binary_operator::coalesce;
	}

	/** Settle the calculation before publishing the local binding. */
	public function prepare_local_compound(ast_local_binding $local): void
	{
		$this->prepare_storage_compound($local->type_def(), direct: true);
		$this->settle_binding($local);
	}

	/** Resolve a scalar compound using the payloads, then attach checked reads and the final rebox. */
	public function prepare_storage_compound(type_definition $storage, bool $direct = false): void
	{
		$right = $this->value->type_def();
		$flavor = $this->source()->flavor;
		$intact = $storage->requires_intact_compound_operands();
		$checked_rhs = $direct && $flavor === flavor::php && !$intact;
		if ($storage->result_protocol() !== null || (!$checked_rhs && $right->result_protocol() !== null)) {
			throw new diagnostic($this->source(), $this->byte_start(), 'Compound assignment requires an extracted result payload');
		}
		$left_payload = $storage->update_operand($flavor, $direct);
		if ($checked_rhs) {
			$right = $this->value->project_result_payload();
			if ($this->operator === binary_operator::concatenate && $right->result_protocol()?->has_error_alternative()
				&& $right->operand_payload()->scalar_kind() === value_kind::string) {
				$right->require_extraction($this->value, conversion_context::assignment);
				$right_payload = $right->operand_payload();
			} else $right_payload = $right->operator_operand($this->value);
		} else $right_payload = $right->update_operand($flavor, $direct);
		if ($left_payload === null || $right_payload === null || $intact
			|| ($left_payload !== $storage && $this instanceof ast_index_compound)) {
			$storage->prepare_compound($this, $right);
			return;
		}
		if ($left_payload !== $storage) $storage->require_extraction($this, conversion_context::assignment);
		if (!$checked_rhs && $right_payload !== $right) $right->operator_operand($this->value);
		$left_payload->prepare_compound($this, $right_payload);
		if ($left_payload !== $storage) {
			$this->left_conversion |= value_conversion::EXTRACT;
			$this->write_back |= value_conversion::WRAP;
		}
		if ($right_payload !== $right) $this->conversion |= value_conversion::EXTRACT;
	}

	/** Attach calculation and write-back decisions without constructing synthetic expression nodes. */
	public function settle_compound(type_definition $execution,
		int $left /** uint16 */, int $right /** uint16 */, int $write_back /** uint16 */): void
	{
		if ($this->operator === null) {
			throw new \LogicException('Compound facts require an operator');
		}
		$this->conversion = $right;
		$this->execution_type = $execution;
		$this->string_append = $execution->uses_string_append($this->operator);
		$this->left_conversion = $left;
		$this->write_back = $write_back;
	}

	public function execution_type(): type_definition
	{
		return $this->execution_type ?? throw new \LogicException('Compound execution type is not settled');
	}

	public function left_conversion(): int /** uint16 */
	{
		$this->execution_type();
		return $this->left_conversion;
	}

	public function write_back(): int /** uint16 */
	{
		$this->execution_type();
		return $this->write_back;
	}

	public function conversion(): int /** uint16 */
	{
		return $this->conversion ?? throw new \LogicException('Assignment conversion is not settled');
	}

	/** Plain writes derive the converted payload; compound results remain unknown without arithmetic folding. */
	public function constant(): int|float|bool|null /** int64|float64|bool|null */
	{
		$type = $this->local_def()->type_def();
		$value = $this->operator === null ? $type->evaluate_constant($this->conversion(), $this->value) : constant_evaluation::unavailable;
		return $value === constant_evaluation::unavailable ? null : $value;
	}

	public function constant_known(): bool
	{
		$this->local_def();
		return $this->operator === null
			&& $this->local_def()->type_def()->evaluate_constant($this->conversion(), $this->value) !== constant_evaluation::unavailable;
	}

	/** Clear assignment and compound calculation facts before rebinding the destination. */
	public function reset_preparation(): void
	{
		parent::reset_preparation();
		$this->replacement = null;
		$this->conversion = null;
		$this->execution_type = null;
		$this->string_append = false;
		$this->left_conversion = value_conversion::identity;
		$this->write_back = value_conversion::identity;
	}

	public function observe_storage(Storage_Stability $proof): bool
	{
		return $this->binding !== null && $this->selected === null && $this->branches === null
			&& Storage_Stability::plain($this->binding->type_def())
			&& $proof->effect(storage_effect::write, $this->binding) && $this->observe_calculation($proof);
	}

	protected function observe_calculation(Storage_Stability $proof): bool
	{
		return $proof->conversion($this->left_conversion) && $proof->value($this->value)
			&& $proof->conversion($this->conversion()) && $proof->conversion($this->write_back);
	}
}

/** Property compound, e.g. $p->x += 1; the target retains the selected field or static property. */
final class ast_property_compound extends ast_assignment_statement
{
	public private(set) ast_storage_root $target;

	public function __construct(ast_storage_root $target, ast_expression $value, binary_operator $operator, int $end /** uint32 */,
		?ast_condition_assignment $expression = null)
	{
		$this->target = $target;
		parent::__construct($target->start, $end, $target instanceof ast_field_expression ? $target->field : $target->name, $value, assignment_intent::existing_binding, $operator, $expression);
	}

	protected function attach_assignment_value(ast_expression $value): void
	{
		$this->attach_children([$value, $this->target]);
	}

	public function continues_destination(): bool
	{
		return true;
	}

	public function observe_storage(Storage_Stability $proof): bool
	{
		return $this->target->observe_write($proof) && $this->observe_calculation($proof);
	}
}

/** Discarded-value update, e.g. ++i or i--; no operand copy or synthetic literal is retained. */
class ast_update_statement extends ast_storage_write
{
	/** PROPERTIES */
	public private(set) update_operator $operator;
	public private(set) bool $postfix;

	/** CONSTRUCTOR */
	/** $start/$end: token positions, including the statement delimiter where present. */
	public function __construct(int $start /** uint32 */, int $end /** uint32 */, string $name,
		update_operator $operator, bool $postfix, public private(set) ?ast_expression $selected = null)
	{
		parent::__construct($start, $end, $name);
		$selected?->attach($this, observe: true);
		$this->operator = $operator;
		$this->postfix = $postfix;
	}

	/** METHODS */
	/** Check writable PHP carrier updates against their scalar payload capability. */
	public function require_update_type(type_definition $type, bool $direct = true): void
	{
		$operand = $this instanceof ast_index_update ? $type : ($type->update_operand($this->source()->flavor, $direct) ?? $type);
		if ($operand !== $type) $type->require_extraction($this, conversion_context::assignment);
		if (!$operand->supports_update($this->operator)) {
			throw new diagnostic($this->source(), $this->byte_start(), 'Unsupported update type: ' . $operand->name);
		}
	}

	public function settle_update(ast_local_binding $local): void
	{
		$this->settle_binding($local);
	}

	public function continues_destination(): bool
	{
		return !$this->postfix;
	}

	public function observe_storage(Storage_Stability $proof): bool
	{
		return $this->binding !== null && $this->selected === null && $this->branches === null
			&& Storage_Stability::plain($this->binding->type_def())
			&& $proof->effect(storage_effect::write, $this->binding);
	}
}

/** A discarded numeric update with a writable property target, e.g. ++$p->x. */
final class ast_property_update extends ast_update_statement
{
	public private(set) ast_storage_root $target;

	public function __construct(int $start /** uint32 */, int $end /** uint32 */, ast_storage_root $target,
		update_operator $operator, bool $postfix, ?ast_update_statement $selection = null)
	{
		parent::__construct($start, $end, $target instanceof ast_field_expression ? $target->field : $target->name, $operator, $postfix);
		$this->target = $target;
		if ($selection !== null) $this->attach($selection, observe: true);
		else $target->attach($this, observe: true);
	}

	public function observe_storage(Storage_Stability $proof): bool
	{
		return $this->target->observe_write($proof);
	}
}
