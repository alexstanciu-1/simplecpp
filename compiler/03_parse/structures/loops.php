<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Any repeating statement owns a lexical body and can be the target of a loop transfer. */
abstract class ast_repeating_statement extends ast_statement implements ast_transfer_destination
{
	public private(set) ast_block $body;

	public function __construct(int $start /** uint32 */, int $end /** uint32 */, ast_block $body)
	{
		parent::__construct($start, $end);
		$this->body = $body;
	}
}

/** Pre-test and post-test loops share the body and transfer target. */
abstract class ast_loop_statement extends ast_repeating_statement
{
}

/** While and do-while each own exactly one required condition. */
abstract class ast_tested_loop extends ast_loop_statement
{
	public private(set) ast_expression $condition;

	public function __construct(int $start /** uint32 */, int $end /** uint32 */, ast_expression $condition, ast_block $body)
	{
		parent::__construct($start, $end, $body);
		$this->condition = $condition;
		$this->attach_tested_body();
	}

	public function observe_storage(Storage_Stability $proof): bool
	{
		return $proof->condition($this->condition) && $proof->observe($this->body);
	}

	protected function attach_tested_body(): void
	{
		$this->attach_children([$this->body, $this->condition]);
	}
}

/** Test before every iteration: while (running) { running = false; }. */
final class ast_while_statement extends ast_tested_loop
{
	/** Prepared exclusive receiver for a checked self-append loop. */
	public ?ast_local_declaration $append_cursor = null;

	public function reset_preparation(): void
	{
		$this->append_cursor = null;
	}
}

/** Python pre-test loop with a sibling lexical suite on condition exhaustion. */
final class ast_while_else_statement extends ast_tested_loop
{
	public function __construct(int $start /** uint32 */, ast_expression $condition, ast_block $body, public private(set) ast_block $otherwise)
	{
		parent::__construct($start, $otherwise->end, $condition, $body);
	}

	public function observe_storage(Storage_Stability $proof): bool
	{
		return parent::observe_storage($proof) && $proof->observe($this->otherwise);
	}

	protected function attach_tested_body(): void
	{
		$this->attach_children([$this->body, $this->condition, $this->otherwise]);
	}
}

/** Execute the body before testing: do { echo "once"; } while (false); */
final class ast_do_while_statement extends ast_tested_loop
{
	public function observe_storage(Storage_Stability $proof): bool
	{
		return $proof->observe($this->body) && $proof->condition($this->condition);
	}
}

/** Each for clause owns its ordered syntax. An empty test list repeats until control leaves the loop. */
final class ast_for_statement extends ast_loop_statement
{
	/** @param ast_statement[] $initializers
	 * @param ast_expression[] $conditions
	 * @param ast_statement[] $updates
	 */
	public function __construct(int $start /** uint32 */, public private(set) array $initializers /** list<ast_statement> */,
		public private(set) array $conditions /** list<ast_expression> */, public private(set) array $updates /** list<ast_statement> */,
		ast_block $body, public private(set) scope $scope)
	{
		parent::__construct($start, $body->end, $body);
		$this->attach_children([$body, ...$initializers, ...$conditions, ...$updates]);
	}

	/** Observe discarded tests as values. Only the last test performs a truth conversion. */
	public function observe_storage(Storage_Stability $proof): bool
	{
		foreach ($this->initializers as $statement) if (!$proof->observe($statement)) return false;
		$last = array_key_last($this->conditions);
		foreach ($this->conditions as $i => $expression) {
			if (!($i === $last ? $proof->condition($expression) : $proof->value($expression))) return false;
		}
		if (!$proof->observe($this->body)) return false;
		foreach ($this->updates as $update) if (!$proof->observe($update)) return false;
		return true;
	}
}

/** Transfer with a non-owning prepared destination. Numbered forms retain their literal in the syntax span. */
abstract class ast_loop_transfer extends ast_statement
{
	/** PROPERTIES */
	private int $exit_depth /** int64 */;

	/** PREP FACTS */
	/** Prepared fact: native non-owning target; null until resolved or after invalidation. */
	public ?ast_transfer_destination $target = null;

	/** CONSTRUCTOR */
	public function __construct(int $start /** uint32 */, int $end /** uint32 */, int $depth /** int64 */)
	{
		parent::__construct($start, $end);
		$this->exit_depth = $depth;
	}

	/** METHODS */
	public function numbered(): bool
	{
		return $this->end - $this->start > 2;
	}

	public function depth(): int
	{
		return $this->exit_depth;
	}

	public function observe_storage(Storage_Stability $proof): bool
	{
		return true;
	}
}

/** Bare break; exits the resolved loop without running its update or test. */
final class ast_break_statement extends ast_loop_transfer
{
}

/** Bare continue; reaches the nearest loop's next test, including a do-while trailing condition. */
final class ast_continue_statement extends ast_loop_transfer
{
}

/** Compiler-owned index for traversal, lookup or a deferred append key. */
final class ast_collection_position extends ast_expression
{
	use published_inputs;

	/** @param array<string,string> $append Only an integer-key append needs the provider projection. */
	public function __construct(int $start /** uint32 */, int $end /** uint32 */, public private(set) array $append = [],
		private ?type_definition $saved_type = null, public private(set) ?ast_collection_call $ordinal = null)
	{
		parent::__construct($start, $end);
	}

	public function prepare_position(): void
	{
		$this->settle_value($this->saved_type ?? type_registry::integer(), null);
	}
}

/** Physical delivery for one iteration. Value admission remains independent of borrowing. */
enum iteration_delivery
{
	case owned;
	case borrowed_read;
	case borrowed_write;
}

/** The cache seeks after a stable ordinal and reads the selected dense position's ordinal. */
final class weak_cache_cursor_plan
{
	public function __construct(public private(set) ast_collection_call $seek, public private(set) ast_collection_call $ordinal)
	{
	}
}

/** Traversal owns its source, produced bindings and braced body. */
final class ast_foreach_statement extends ast_repeating_statement
{
	/** PROPERTIES */
	public private(set) ast_expression $source_value;
	public private(set) ?ast_produced_binding $key;
	public private(set) ast_produced_binding $value;
	/** JS for-in requires keys; Python for selects keys or values from its source. */
	public private(set) bool $requires_key;
	public private(set) scope $scope;
	/** Prepared after the body has been checked. */
	public private(set) iteration_delivery $mode = iteration_delivery::owned;

	/** PREP FACTS */
	/** Prepared fact: extent query for a static collection. */
	public private(set) ?ast_collection_call $limit_call = null;
	/** Prepared fact: value observation for the current position. */
	public private(set) ?ast_collection_call $item_call = null;
	/** Prepared fact: keyed traversal only. */
	public private(set) ?ast_collection_call $key_call = null;
	/** Prepared fact: checked search returning the next live physical index plus one, or zero. */
	public private(set) ?ast_collection_call $sparse_next = null;
	/** Prepared fact: stable ordinal traversal for a live weak cache. */
	public private(set) ?weak_cache_cursor_plan $cache_cursor = null;
	/** Prepared fact: ordinary delivery into a pre-existing binding. */
	public private(set) ?ast_assignment_statement $delivery = null;

	/** Prepared fact: non-owning existing local/parameter or this header's value; null until prepared. */
	public ?ast_local_binding $destination = null;
	/** Prepared fact: approved per-element assignment; null until prepared. */
	public ?int $conversion /** uint16 */ = null;
	/** Prepared fact: the written binding receives only the key. */
	public bool $keys_only = false;

	/** CONSTRUCTOR */
	/** $start: foreach token position. Children are owned syntax; scope indexes those children. */
	public function __construct(int $start /** uint32 */, ast_expression $source, ?ast_produced_binding $key,
		ast_produced_binding $value, ast_block $body, scope $scope, bool $requires_key = false)
	{
		parent::__construct($start, $body->end, $body);
		$this->source_value = $source;
		$this->requires_key = $requires_key;
		$this->key = $key;
		$this->value = $value;
		$this->scope = $scope;
		$this->attach_children([$body, $source, $key, $value]);
	}

	/** METHODS */
	/** A nested read keeps the enclosing selection protected throughout delivery and the body. */
	public function observe_storage(Storage_Stability $proof): bool
	{
		if ($this->mode !== iteration_delivery::owned || $this->destination !== $this->value
			|| $this->delivery || $this->keys_only || $this->sparse_next || $this->cache_cursor
			|| !Storage_Stability::plain($this->value->type_def()) || ($this->key && !Storage_Stability::plain($this->key->type_def()))) return false;
		return $this->source_value->observe_receiver($proof) && $this->limit_call?->observes_receiver && !$this->limit_call->arguments
			&& $this->item_call?->preserves_selection($proof) && (!$this->key_call || $this->key_call->preserves_selection($proof))
			&& $this->conversion !== null && $proof->conversion($this->conversion) && $proof->observe($this->body);
	}

	/** Reset and publish the prepared calls used by this traversal generation. */
	public function traversal(?ast_collection_call $limit, ?ast_collection_call $item, ?ast_collection_call $key, ?ast_collection_call $sparse_next = null,
		?weak_cache_cursor_plan $cache_cursor = null): void
	{
		$this->mode = $this->value instanceof ast_writable_element ? iteration_delivery::borrowed_write : iteration_delivery::owned;
		$this->limit_call = $limit;
		$this->item_call = $item;
		$this->key_call = $key;
		$this->sparse_next = $sparse_next;
		$this->cache_cursor = $cache_cursor;
		$this->delivery = null;
	}

	/** Retain the checked value contract and observe the slot for this visit only. */
	public function borrow_read(): void
	{
		$this->mode = iteration_delivery::borrowed_read;
	}

	/** Reuse the normal assignment contract for an owned iteration value. */
	public function prepare_delivery(ast_local_binding $destination): void
	{
		$source = new ast_name_expression($this->value->short_name, $this->start, $this->end);
		$source->settle_local($this->value, unknown: true);
		$this->delivery = new ast_assignment_statement($this->start, $this->end, $destination->short_name, $source, assignment_intent::existing_binding);
		$this->delivery->attach($this);
		$this->delivery->settle_assignment($destination, $this->conversion);
	}
}
