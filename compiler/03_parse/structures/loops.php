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

	protected function attach_tested_body(): void
	{
		$this->attach_children([$this->body, $this->condition, $this->otherwise]);
	}
}

/** Execute the body before testing: do { echo "once"; } while (false); */
final class ast_do_while_statement extends ast_tested_loop
{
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
}

/** Transfer with a non-owning prepared destination. Numbered forms retain their literal in the syntax span. */
abstract class ast_loop_transfer extends ast_statement
{
	private int $exit_depth /** int64 */;

	/** Prepared fact: native non-owning target; null until resolved or after invalidation. */
	public ?ast_transfer_destination $target = null;

	public function __construct(int $start /** uint32 */, int $end /** uint32 */, int $depth /** int64 */)
	{
		parent::__construct($start, $end);
		$this->exit_depth = $depth;
	}

	public function numbered(): bool
	{
		return $this->end - $this->start > 2;
	}

	public function depth(): int
	{
		return $this->exit_depth;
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

/** foreach (items as key => value) owns its source, produced bindings and braced body. */
final class ast_foreach_statement extends ast_repeating_statement implements ast_resume_scope
{
	/** PROPERTIES */
	public private(set) ast_expression $source_value;
	public private(set) ?ast_produced_binding $key;
	public private(set) ast_produced_binding $value;
	/** JS for-in requires keys; Python for selects keys or values from its source. */
	public private(set) bool $requires_key;
	public private(set) scope $scope;

	/** PREP FACTS */
	/** Prepared fact: the collection type selected by a checked Result extraction. */
	public private(set) ?type_definition $result_payload_type = null;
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
	/** Record a checked source conversion, or clear it before preparation. */
	public function prepare_result_payload(?type_definition $type): void
	{
		$this->result_payload_type = $type;
	}
}
