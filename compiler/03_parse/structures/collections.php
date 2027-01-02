<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Contextual keyed record invocation is discarded whenever its literal is prepared again. */
abstract class ast_collection_literal extends ast_expression
{
	/** PROPERTIES */
	public ?ast_data_construction $record_call = null;

	/** PREP FACTS */
	/** Prepared fact: ordinary construction and all of its ordered inputs were published. */
	private bool $published = false;

	/** METHODS */
	public function publish_use(operation_requirements $inputs): bool
	{
		return $inputs->invocation($this);
	}

	public function publish_inputs(): void
	{
		$this->published = true;
	}

	public function inputs_published(): bool
	{
		return $this->published;
	}

	public function reset_preparation(): void
	{
		parent::reset_preparation();
		$this->published = false;
		$this->record_call = null;
	}

	public function settle_record(ast_data_construction $call): void
	{
		$this->record_call = $call;
		$this->settle_value($call->type_def(), null);
	}
}

/** Typed [] or [a, b] initializer; owns ordered syntax and uses the destination's collection contract. */
class ast_collection_expression extends ast_collection_literal
{
	/** PROPERTIES */
	/** @var ast_expression[] Native owning elements, in source order. */
	public private(set) array $elements /** list<ast_expression> */;

	/** PREP FACTS */
	/** Prepared fact: an operand suspends in the enclosing coroutine. */
	public bool $suspends = false;
	/** @var int[] Prepared fact: approved element conversions; empty before preparation or after reset. */
	private array $conversions /** list<uint16> */ = [];

	/** CONSTRUCTOR */
	/** $start/$end: token boundaries. @param ast_expression[] $elements */
	public function __construct(int $start /** uint32 */, int $end /** uint32 */, array $elements /** list<ast_expression> */ = [])
	{
		parent::__construct($start, $end);
		$this->elements = $elements;
		$this->attach_children($elements);
	}

	/** METHODS */
	/** @param int[] $conversions */
	public function settle_collection((type_definition&indexed_collection_type)|(type_definition&empty_local_collection)|buffer_type_definition $type, array $conversions /** list<uint16> */ = []): void
	{
		$this->conversions = $conversions;
		$this->settle_value($type, null);
	}

	public function element_conversion(int $position /** uint32 */): int /** uint16 */
	{
		return $this->conversions[$position] ?? throw new \LogicException('Collection element is not prepared');
	}

	public function reset_preparation(): void
	{
		parent::reset_preparation();
		$this->conversions = [];
	}

	/** STATIC METHODS */
	/** A prepared argument pack observes existing syntax. Do not reparent the written operands. */
	public static function argument_tail(ast_invocation_expression $site, int $first /** uint32 */): self
	{
		$view = new self($site->start, $site->end);
		$view->attach($site);
		$view->elements = array_slice($site->arguments, $first);
		return $view;
	}
}

/** Parenthesized Python tuple display. The slots share the ordered initializer model. */
final class ast_tuple_expression extends ast_collection_expression
{
}

/** One ordered key/value input occurrence, e.g. key() => value(); owns both expressions. */
final class ast_keyed_entry extends ast_node
{
	public private(set) ast_expression $key;
	public private(set) ast_expression $value;
	/** Null until value conversion is prepared, or after reset. Keys use the strict identity contract. */
	public ?int $conversion /** uint16 */ = null;

	public function __construct(ast_expression $key, ast_expression $value)
	{
		parent::__construct($key->start, $value->end);
		$this->key = $key;
		$this->value = $value;
		$this->attach_children([$key, $value]);
	}
}

/** Nonempty bracket-keyed input; duplicates remain ordered syntax, never a PHP map. */
final class ast_keyed_collection_expression extends ast_collection_literal
{
	/** @var ast_keyed_entry[] Native owning entries. */
	public private(set) array $entries /** list<ast_keyed_entry> */;

	/** Prepared fact: an operand suspends in the enclosing coroutine. */
	public bool $suspends = false;

	/** @param ast_keyed_entry[] $entries */
	public function __construct(int $start /** uint32 */, int $end /** uint32 */, array $entries /** list<ast_keyed_entry> */)
	{
		parent::__construct($start, $end);
		$this->entries = $entries;
		$this->attach_children($entries);
	}

	public function settle_collection((type_definition&keyed_initializer_type)|boxed_type_definition $type): void
	{
		$this->settle_value($type, null);
	}
}

/** Lowering route for a checked byte offset published by a native provider. */
enum byte_index_access
{
	case direct;
	case native_member;
}

/** Value-copy indexed read, e.g. values[0]; owns its receiver and index, never represents mutable element storage. */
class ast_index_expression extends ast_index_path implements ast_chain_site
{
	use prepared_collection_site;

	/** PROPERTIES */
	/** Native owning receiver expression. */
	public private(set) ast_expression $receiver;
	/** Native owning index expression. */
	public private(set) ast_expression $index;

	/** PREP FACTS */
	/** Prepared fact: provider for the direct indexed operand of PHP ??; selects an owned hit/miss snapshot. */
	public ?coalescing_index_read_type $coalescing_lookup = null;
	/** Prepared fact: checked lookup without an authored access or retirement effect. */
	public private(set) bool $stable_read = false;
	/** Prepared fact: saved Map key to current ordinal for scoped storage access. */
	public private(set) ?ast_collection_call $position_probe = null;
	/** Prepared fact: checked byte read, or null for a different indexed operation. */
	public private(set) ?byte_index_access $byte_access = null;

	/** CONSTRUCTOR */
	/** $end: exclusive token position after ]. */
	public function __construct(ast_expression $receiver, ast_expression $index, int $end /** uint32 */)
	{
		parent::__construct($receiver->start, $end);
		$this->receiver = $receiver;
		$this->index = $index;
		$this->attach_children([$receiver, $index]);
	}

	/** METHODS */
	public function publish_use(operation_requirements $inputs): bool
	{
		return $inputs->indexed_input($this);
	}

	public function ordinary_storage(): bool
	{
		return $this->receiver->ordinary_storage();
	}

	/** A dense element lends a slot. A lookup or a checked nullable container delivers a snapshot. */
	public function receiver_lifetime(): receiver_lifetime
	{
		if ($this->collection_call !== null) return $this->collection_call->receiver_lifetime();
		return native_index_layout::of($this->receiver->type_def()) === native_index_layout::dense
			? receiver_lifetime::slot : receiver_lifetime::temporary;
	}

	public function select_probe(ast_collection_call $probe): void
	{
		$this->position_probe = $probe;
	}

	public function settle_stable_read(): void
	{
		$this->stable_read = true;
	}

	public function observe_storage(Storage_Stability $proof): bool
	{
		return $this->stable_read && $this->receiver->observe_receiver($proof) && $this->observe_selector($proof);
	}

	/** The checked native operation has no provider call. A bound observer also converts the saved key. */
	public function observe_selector(Storage_Stability $proof): bool
	{
		return $proof->observe($this->index)
			&& ($this->collection_call === null || $this->collection_call->preserves_selection($proof))
			&& ($this->position_probe === null || $this->position_probe->preserves_selection($proof));
	}

	/** Retire indexed access and writable element facts before preparing this expression again. */
	public function reset_preparation(): void
	{
		$this->stable_read = false;
		$this->position_probe = null;
		$this->collection_call = null;
		parent::reset_preparation();
		$this->coalescing_lookup = null;
		$this->byte_access = null;
	}

	public function settle_element(type_definition $type, ?byte_index_access $byte_access = null): void
	{
		$this->settle_value($type, null);
		$this->byte_access = $byte_access;
	}

	/** STATIC METHODS */
	/** Computed names share the boxed path rooted in a local or stable declared dynamic field. */
	public static function boxed_path_root(ast_expression $row, bool $computed_key = false): ?ast_storage_root
	{
		if ($row->source()->flavor === flavor::python) return null;
		$root = $row;
		while ($root instanceof ast_index_expression || ($root instanceof ast_field_expression && $root->is_dynamic_key())) {
			$computed_key = $computed_key || $root instanceof ast_computed_member_read;
			$root = $root->receiver;
		}
		if ($root === $row && !$computed_key) return null;
		$place = $root->type_def() instanceof indexed_path_storage ? self::collection_storage_root($root) : null;
		if ($computed_key && $root instanceof ast_name_expression && $root->source()->flavor === flavor::php
			&& !($root instanceof ast_qualified_data || $root instanceof ast_called_type_name)
			&& $root->type_def() instanceof named_key_access_type && $root->declaration() instanceof ast_global_declaration
			&& $root->declaration()->parent instanceof ast_record_declaration) return $root;
		if ($computed_key && (!($root->type_def() instanceof named_key_access_type) || $place === null)) {
			throw new diagnostic($row->source(), $row->byte_start(), 'Computed member write requires a dynamic local, stable instance field or named static property');
		}
		return $root === $row ? null : $place;
	}

	/** Find local or instance-field storage reached through checked collection slots. */
	public static function nested_collection_root(ast_expression $row): ?ast_storage_root
	{
		if (!($row instanceof ast_index_expression)) return null;
		$root = $row;
		do {
			if (!($root->member_type() instanceof nested_index_storage_type)
				&& !(Collection_Roles::mask($root->member_type()) & Generic_Capabilities::ELEMENT_ACCESS)) return null;
			$root = $root->receiver;
		} while ($root instanceof ast_index_expression);
		if (!($root->type_def() instanceof nested_index_storage_type)
			&& !(Collection_Roles::mask($root->type_def()) & Generic_Capabilities::ELEMENT_ACCESS)) return null;
		return self::collection_storage_root($root);
	}

	/** Keep inline paths rooted in local storage or in a retainable receiver. */
	public static function collection_storage_root(ast_expression $root): ?ast_storage_root
	{
		$base = $root instanceof ast_field_expression && $root->member_borrow !== null
			&& ($root->member_type() instanceof indexed_collection_type
				|| (Collection_Roles::mask($root->member_type()) & Generic_Capabilities::ELEMENT_ACCESS))
			&& !$root->receiver->member_type() instanceof runtime_field_type
			? $root->receiver : $root;
		while ($base instanceof ast_field_expression && $base->shares_receiver_storage()) {
			$base = $base->receiver;
		}
		if ($root instanceof ast_field_expression && ($base instanceof ast_this_expression
			|| Resolved_Value::storage_mode($base->member_type()) === value_storage_mode::shared)) return $root;
		return $base instanceof ast_name_expression && $base->local_binding() !== null ? $root : null;
	}
}

/** Each destination uses the ordinary checked index provider. The last write ends the receiver lifetime. */
final class ast_destructure_read extends ast_index_expression
{
	public function __construct(ast_name_expression $receiver, ast_expression $index, int $end /** uint32 */, public private(set) bool $last)
	{
		parent::__construct($receiver, $index, $end);
	}
}

/** PHP $d->{expr} retains the computed spelling for string-key reads and local read-modify-write targets. */
final class ast_computed_member_read extends ast_index_expression
{
}

/** Append statement, e.g. values[] = 8; owns operands and caches the approved element conversion. */
final class ast_append_statement extends ast_statement
{
	use prepared_collection_site;

	/** PROPERTIES */
	/** Native owning receiver; preparation requires a writable local, field or indexed local path. */
	public private(set) ast_index_path $receiver;
	/** Native owning appended value. */
	public private(set) ast_expression $value;

	/** PREP FACTS */
	/** Prepared fact: a synchronous producer cannot mutate this local during append. */
	public private(set) bool $independent_producer = false;
	/** Prepared fact: the direct nullable receiver is present after evaluation of the append argument. */
	public private(set) bool $receiver_present = false;
	/** Prepared fact: non-owning root of a checked typed or boxed path; null for a direct receiver or after reset. */
	public ?ast_storage_root $prepared_root = null;
	/** Prepared fact: checked element conversion; null until preparation succeeds or after reset. */
	protected ?int $conversion /** uint16 */ = null;

	/** CONSTRUCTOR */
	/** $end: exclusive token position after the semicolon. */
	public function __construct(ast_index_path $receiver, ast_expression $value, int $end /** uint32 */)
	{
		parent::__construct($receiver->start, $end);
		$this->receiver = $receiver;
		$this->value = $value;
		$this->attach_children([$receiver, $value]);
	}

	/** METHODS */
	public function prove_independent_producer(): void
	{
		$this->independent_producer = true;
	}

	public function prove_receiver_presence(): void
	{
		$this->receiver_present = true;
	}

	public function settle_append(int $conversion /** uint16 */, ?ast_storage_root $prepared_root): void
	{
		$this->conversion = $conversion;
		$this->prepared_root = $prepared_root;
	}

	public function conversion(): int /** uint16 */
	{
		return $this->conversion ?? throw new \LogicException('Append is not prepared');
	}

	public function reset_preparation(): void
	{
		$this->collection_call = null;
		$this->independent_producer = false;
		$this->receiver_present = false;
		$this->conversion = null;
		$this->prepared_root = null;
	}

	public function observe_storage(Storage_Stability $proof): bool
	{
		return $proof->effect(storage_effect::structural_change);
	}
}

/** Keyed store, e.g. values["count"] = 8; owns syntax and retains the approved value conversion. */
class ast_index_assignment extends ast_statement
{
	use prepared_collection_site;

	/** PROPERTIES */
	/** Native owning writable storage expression. */
	public private(set) ast_index_path $receiver;
	/** Native owning key expression. The receiver binding determines store argument ordering. */
	public private(set) ast_expression $index;
	/** Native owning assigned expression. */
	public private(set) ast_expression $value;

	/** PREP FACTS */
	/** Prepared fact: non-owning root of a checked typed or boxed path; null for a direct receiver or after reset. */
	public ?ast_storage_root $prepared_root = null;
	/** Prepared fact: value conversion; null before successful preparation or after reset. */
	protected ?int $conversion /** uint16 */ = null;
	/** Prepared fact: checked byte replacement, or null for a different indexed operation. */
	public private(set) ?byte_index_access $byte_access = null;

	/** CONSTRUCTOR */
	/** $end: exclusive token position after the semicolon. */
	public function __construct(ast_index_path $receiver, ast_expression $index, ast_expression $value, int $end /** uint32 */,
		?ast_condition_assignment $expression = null)
	{
		parent::__construct($receiver->start, $end);
		$this->receiver = $receiver;
		$this->index = $index;
		$this->value = $value;
		if ($expression !== null) $this->attach($expression, observe: true);
		else $this->attach_children([$receiver, $index, $value]);
	}

	/** METHODS */
	public function settle_write(int $conversion /** uint16 */, ?ast_storage_root $prepared_root, ?byte_index_access $byte_access = null): void
	{
		$this->conversion = $conversion;
		$this->prepared_root = $prepared_root;
		$this->byte_access = $byte_access;
	}

	public function conversion(): int /** uint16 */
	{
		return $this->conversion ?? throw new \LogicException('Keyed write is not prepared');
	}

	public function reset_preparation(): void
	{
		$this->collection_call = null;
		$this->conversion = null;
		$this->prepared_root = null;
		$this->byte_access = null;
	}
}

/** PHP $d->{name()} = rhs() uses a string name on local dynamic storage and the ordinary ordered indexed store. */
final class ast_computed_member_assignment extends ast_index_assignment {
}

/** Non-owning prepared root shared by indexed compound and update statements. */
trait prepared_index_mutation
{
	public private(set) ?ast_collection_call $store_call = null;

	public function select_store(ast_collection_call $call): void
	{
		$this->store_call = $call;
	}

	/** Prepared fact: storage selected before evaluating the keys. */
	public ?ast_storage_root $prepared_root = null;

	public function reset_preparation(): void
	{
		parent::reset_preparation();
		$this->store_call = null;
		$this->prepared_root = null;
	}
}

/** Indexed compound, e.g. factory()->items[key()] += rhs(); reuses compound facts on one indexed target. */
final class ast_index_compound extends ast_assignment_statement
{
	use prepared_index_mutation { reset_preparation as private reset_index_preparation; }

	/** PROPERTIES */
	/** Settled only for a staged Runtime 2 boxed calculation. */
	public private(set) ?inline_box_calculation_plan $box_calculation = null;
	/** Native owning indexed target; its receiver is any prepared collection expression. */
	public private(set) ast_index_expression $target;

	/** CONSTRUCTOR */
	/** $end: exclusive token position after the semicolon. */
	public function __construct(ast_index_expression $target, ast_expression $value, binary_operator $operator, int $end /** uint32 */,
		?ast_condition_assignment $expression = null)
	{
		$this->target = $target;
		parent::__construct($target->start, $end, '', $value, assignment_intent::existing_binding, $operator, $expression);
	}

	/** METHODS */
	public function settle_inline_box(inline_box_type_definition $type, inline_box_calculation_plan $plan, int $conversion /** uint16 */): void
	{
		$this->settle_compound($type, value_conversion::identity, $conversion, value_conversion::identity);
		$this->box_calculation = $plan;
	}

	public function reset_preparation(): void
	{
		$this->reset_index_preparation();
		$this->box_calculation = null;
	}

	protected function attach_assignment_value(ast_expression $value): void
	{
		$this->attach_children([$value, $this->target]);
	}

	/** Conditional insertion converts the fallback exactly like an ordinary keyed write. */
	public function prepare_conditional_store(type_definition $element): void
	{
		$this->conversion = $element->prepare_conversion($this->value, conversion_context::typed_destination);
	}
}

/** Discarded indexed update, e.g. factory()->items[key()]++; shares generated numeric update admission. */
final class ast_index_update extends ast_update_statement
{
	use prepared_index_mutation;

	/** Native owning indexed target; receiver and key are evaluated once. */
	public private(set) ast_index_expression $target;

	/** A grouped conditional write owns the target when the update consumes its destination. */
	public private(set) ?ast_index_compound $coalescing_write;

	/** $start/$end: token positions including the update operator and statement delimiter. */
	public function __construct(int $start /** uint32 */, int $end /** uint32 */, ast_index_expression|ast_index_compound $target,
		update_operator $operator, bool $postfix, ?ast_update_statement $selection = null)
	{
		parent::__construct($start, $end, '', $operator, $postfix);
		$this->coalescing_write = $target instanceof ast_index_compound ? $target : null;
		$this->target = $this->coalescing_write?->target ?? $target;
		if ($selection !== null) $this->attach($selection, observe: true);
		else $target->attach($this, observe: true);
	}
}
