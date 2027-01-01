<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Common owning statement sequence and lexical scope; function bodies add completion and dependency state. */
abstract class ast_statement_block extends ast_node
{
	/** PROPERTIES */
	/** Native owning; body declaration scope. */
	public private(set) scope $scope;
	/** @var ast_statement[] Native owning syntax children. */
	public private(set) array $statements /** list<ast_statement> */;
	/** @var ast_local_declaration[] Keyed by body statement position; native non-owning statement index. */
	public private(set) array $locals /** array<uint32,ast_local_declaration> */;
	/** @var ast_name_expression[] Native non-owning occurrence index. */
	public private(set) array $references /** list<ast_name_expression> */;

	/** CONSTRUCTOR */
	/**
	 * Initialize syntax identity and attach supplied children to their owning node.
	 *
	 * $start: token position.
	 * $end: exclusive token position.
	 *
	 * @param ast_statement[] $statements
	 * @param ast_local_declaration[] $locals
	 * @param ast_name_expression[] $references
	 */
	public function __construct(int $start /** uint32 */, int $end /** uint32 */,
		array $statements /** list<ast_statement> */,
		array $locals /** array<uint32,ast_local_declaration> */, array $references /** list<ast_name_expression> */,
		scope $scope)
	{
		parent::__construct($start, $end);
		$this->attach_children($statements);
		$this->statements = $statements;
		$this->locals = $locals;
		$this->references = $references;
		$this->scope = $scope;
	}

	/** METHODS */
	public function observe_storage(Storage_Stability $proof): bool
	{
		foreach ($this->statements as $statement) {
			if (!$proof->observe($statement)) return false;
		}
		return true;
	}
}

/** A nested braced lexical body: if (flag) { int value = 8; }. */
final class ast_block extends ast_statement_block implements ast_closure_body
{
}

/** A standalone lexical scope in statement position, e.g. { int temporary = compute(); }. */
final class ast_block_statement extends ast_statement
{
	public function __construct(public private(set) ast_block $body)
	{
		parent::__construct($body->start, $body->end);
		$body->attach($this, observe: true);
	}

	public function observe_storage(Storage_Stability $proof): bool
	{
		return $this->body->observe_storage($proof);
	}
}

/** One lexical clause; its expression is absent for else or default. */
abstract class ast_branch_arm extends ast_node
{
	public private(set) ?ast_expression $condition;
	public private(set) ast_block $body;

	/** $start/$end: token positions. */
	public function __construct(int $start /** uint32 */, int $end /** uint32 */, ?ast_expression $condition, ast_block $body)
	{
		parent::__construct($start, $end);
		$this->condition = $condition;
		$this->body = $body;
		$this->attach_children([$condition, $body]);
	}
}

/** Owns a valid ordered sequence of alternatives: if (...) {...} elseif (...) {...} else {...}. */
abstract class ast_branch_statement extends ast_statement
{
	/** @var ast_branch_arm[] Native owning syntax; multiple arms are valid. */
	public private(set) array $arms /** list<ast_branch_arm> */;

	/** $start/$end: token positions. @param ast_branch_arm[] $arms */
	public function __construct(int $start /** uint32 */, int $end /** uint32 */, array $arms /** list<ast_branch_arm> */)
	{
		parent::__construct($start, $end);
		$this->arms = $arms;
		$this->attach_arms($arms);
	}

	/** @param list<ast_branch_arm> $arms */
	protected function attach_arms(array $arms): void
	{
		$this->attach_children($arms);
	}
}

/** One conditional branch or its final else body. */
final class ast_if_arm extends ast_branch_arm
{
}

/** The ordered branches of an if statement. */
final class ast_if_statement extends ast_branch_statement
{

	public function observe_storage(Storage_Stability $proof): bool
	{
		foreach ($this->arms as $arm) {
			if ($arm->condition && !$proof->condition($arm->condition)) return false;
			if (!$arm->body->observe_storage($proof)) return false;
		}
		return true;
	}
}

/** A case or default label and its statement body. */
final class ast_switch_arm extends ast_branch_arm
{
	/** Prepared flow fact for an explicit native fallthrough annotation. */
	public bool $falls_through = false;
}

/** A switch subject and its ordered case bodies. */
final class ast_switch_statement extends ast_branch_statement implements ast_transfer_destination
{
	/** @param list<ast_switch_arm> $arms */
	public function __construct(int $start, int $end, public private(set) ast_expression $subject, array $arms /** list<ast_switch_arm> */)
	{
		parent::__construct($start, $end, $arms);
	}

	/** @param list<ast_branch_arm> $arms */
	protected function attach_arms(array $arms): void
	{
		$this->attach_children([...$arms, $this->subject]);
	}
}

/** Lexical storage populated by a foreach or catch header. */
class ast_produced_binding extends ast_expression implements ast_local_binding, ast_take_output
{
	use direct_name_target;
	use indirect_call_target;

	use ast_declaration;

	/** PROPERTIES */
	public private(set) int $id /** uint32 */;

	/** CONSTRUCTOR */
	/** $start: name token position; $id: function-local storage ordinal. */
	public function __construct(string $name, int $start /** uint32 */, int $id /** uint32 */)
	{
		parent::__construct($start, $start + 1);
		$this->short_name = $name;
		$this->namespace = null;
		$this->id = $id;
	}

	/** METHODS */
	public function name_position(): int /** uint32 */
	{
		return $this->start;
	}

	public function ordinary_storage(): bool
	{
		$loop = $this->parent;
		return ($loop instanceof ast_take_expression && !Generic_Capabilities::symbolic($this->type_def()))
			|| $loop instanceof ast_catch_clause || ($loop instanceof ast_foreach_statement && $loop->source_value->ordinary_storage());
	}

	public function storage_id(): int /** uint32 */
	{
		return $this->id;
	}

	public function duplicate_category(): declaration_duplicate_category
	{
		return declaration_duplicate_category::local_binding;
	}

	public function symbol_key(): string
	{
		return 'var:' . $this->declaration_key();
	}

	/** Only a take payload is conditionally initialized in its lexical block. */
	public function is_take_payload(): bool
	{
		return $this->parent instanceof ast_take_expression && $this === $this->parent->outputs[0];
	}

	public function settle_type(type_definition $type): void
	{
		$this->settle_value($type, null);
	}
}

/** A fresh PHP foreach name denoting the current vector slot by index. */
final class ast_writable_element extends ast_produced_binding
{
	/** Only direct inline fields share the active iteration place. Captures cannot extend this borrow. */
	public static function projection(ast_expression $value): ?self
	{
		while ($value instanceof ast_field_expression && $value->field_access === record_access::inline) {
			$value = $value->receiver;
		}
		$binding = $value instanceof ast_name_expression ? $value->local_binding() : null;
		return $binding instanceof self && Element_Provider::writable_product($binding->type_def()) ? $binding : null;
	}

	/** A reference capture retains the selected slot's access restrictions. */
	public static function origin(?ast_local_binding $binding): ?self
	{
		while ($binding instanceof ast_closure_capture && $binding->by_reference) {
			$binding = $binding->initializer->local_def();
		}
		return $binding instanceof self ? $binding : null;
	}
}

/** A throw exits without producing a value or a storage slot. */
final class ast_throw_expression extends ast_expression
{
	use published_inputs;

	public private(set) ast_expression $operand;

	/** Prepared fact: root view conversion, null until analyzed. */
	public private(set) ?int $conversion /** uint16 */ = null;

	public function __construct(int $start /** uint32 */, ast_expression $operand)
	{
		parent::__construct($start, $operand->end);
		$this->operand = $operand;
		$operand->attach($this, observe: true);
	}

	public function settle_throw(int $conversion /** uint16 */): void
	{
		$this->settle_value(return_behavior::discarded(false), null);
		$this->conversion = $conversion;
	}

	public function reset_preparation(): void
	{
		parent::reset_preparation();
		$this->conversion = null;
	}
}

/** A standalone throw owns the same operation as a fallback plus the statement terminator. */
final class ast_throw_statement extends ast_statement
{
	public private(set) ast_throw_expression $operation;

	public function __construct(ast_throw_expression $operation, int $end /** uint32 */)
	{
		parent::__construct($operation->start, $end);
		$this->operation = $operation;
		$operation->attach($this, observe: true);
	}

	public function observe_storage(Storage_Stability $proof): bool
	{
		$exception = $this->operation->operand;
		// Only the direct exception factory is inert. Descendants can have authored constructors.
		return $this->operation->conversion === value_conversion::identity && $exception instanceof ast_new_expression
			&& Resolved_Value::shared_payload($exception->type_def()) === null
			&& count($exception->arguments) === 1 && $proof->value($exception->arguments[0]);
	}
}

/** Bare throw; resumes the enclosing handler's original exception. */
final class ast_rethrow_statement extends ast_statement
{
}

/** Typed handler owns the binding and its lexical body. */
final class ast_catch_clause extends ast_node
{
	public private(set) ast_type_reference $type;
	public private(set) ast_produced_binding $binding;
	public private(set) ast_block $body;

	/** Attach the written type, its binding and the sibling handler body. */
	public function __construct(int $start /** uint32 */, ast_type_reference $type, ast_produced_binding $binding, ast_block $body)
	{
		parent::__construct($start, $body->end);
		$this->type = $type;
		$this->binding = $binding;
		$this->body = $body;
		$this->attach_children([$type, $binding, $body]);
	}
}

/** Protected body with a typed catch, a finally block, or both. */
final class ast_try_statement extends ast_statement
{
	/** PROPERTIES */
	public private(set) ast_block $body;
	/** @var ast_catch_clause[] Owned sibling handlers in source selection order. */
	public private(set) array $handlers /** list<ast_catch_clause> */;
	public private(set) ?ast_block $finalizer;
	/** Prepared non-owning destinations of transfers escaping the protected operation. */
	public ?ast_transfer_destination $break_target = null;
	public ?ast_repeating_statement $continue_target = null;

	/** PREP FACTS */
	/** Prepared fact: a handler can suspend, so its dispatch must run outside the native catch. */
	public bool $suspending_handlers = false;
	/** Prepared fact: exits from the protected operation before the finalizer; null until settled. */
	public ?int $protected_completion /** uint8 */ = null;
	/** Prepared fact: exits remaining after the finalizer; null until settled. */
	public ?int $completion /** uint8 */ = null;

	/** CONSTRUCTOR */
	/** Attach disjoint lexical regions; an empty written finalizer is still a block. @param ast_catch_clause[] $handlers */
	public function __construct(int $start /** uint32 */, ast_block $body, array $handlers /** list<ast_catch_clause> */, ?ast_block $finalizer)
	{
		parent::__construct($start, ($finalizer ?? $handlers[array_key_last($handlers)])->end);
		$this->body = $body;
		$this->handlers = $handlers;
		$this->finalizer = $finalizer;
		$this->attach_children([$body, ...$handlers, $finalizer]);
	}

	/** METHODS */
	/** Every protected exit may cross the finalizer, including a loop transfer. */
	public function observe_storage(Storage_Stability $proof): bool
	{
		if (!$proof->observe($this->body)) return false;
		if ($this->suspending_handlers) return $proof->effect(storage_effect::suspend);
		foreach ($this->handlers as $handler) {
			if (Resolved_Value::shared_payload($handler->binding->type_def()) !== null || !$proof->observe($handler->body)) return false;
		}
		return !$this->finalizer || $proof->observe($this->finalizer);
	}
}

/** A PHP take expression owns its source and output occurrences. */
final class ast_take_expression extends ast_expression
{
	/** Prepared destinations in source order. @var ast_local_binding[] */
	public array $slots /** list<ast_local_binding> */ = [];

	/** @param ast_take_output[] $outputs */
	public function __construct(int $start, public private(set) ast_expression $input, public private(set) array $outputs /** list<ast_take_output> */)
	{
		parent::__construct($start, $input->end);
		$this->attach_children([$input, ...$outputs]);
	}

	/** A successful take writes its output slots. Failed observation leaves the previous payload intact. */
	public function publish_use(operation_requirements $inputs): bool
	{
		return $inputs->take_input($this);
	}

	public function settle_take(): void
	{
		$this->settle_value(type_registry::boolean(), null);
	}
}

/** Standalone extraction whose status may also be written to a named slot. */
final class ast_take_statement extends ast_statement
{
	public function __construct(public private(set) ast_take_expression $value, int $end)
	{
		parent::__construct($value->start, $end);
		$value->attach($this, observe: true);
	}
}
