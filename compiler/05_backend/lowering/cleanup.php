<?php

declare(strict_types=1);
namespace scpp\compiler;

/** An application record's nonthrowing destructor. Each entry is one authored literal output operation. */
final readonly class lowered_destructor
{
	/** PROPERTIES */
	public string $record;
	public bool $has_fields;
	/** @var string[] */
	public array $outputs;

	/** CONSTRUCTOR */
	/** Publish the identity before lowering the destructor body. */
	public function __construct(ast_record_declaration $record)
	{
		if ($record->kind !== record_kind::structure || $record->base_reference !== null
			|| $record->definition->constructor() !== null) Scalar_Lowering::unsupported($record);
		$this->has_fields = (bool)$record->fields;
		$this->record = 'r_' . Lowered_Declarations::symbol($record->name());
	}

	/** METHODS */
	/** Lower the prepared destructor body when materializing this generation. */
	public function lower(ast_function_declaration $method): void
	{
		$outputs = [];
		$body = $method->body();
		$body->require_prepared();
		foreach ($body->statements as $s) {
			if (!$s instanceof ast_echo_statement) Scalar_Lowering::unsupported($s);
			foreach ($s->values as $v) {
				if (!$v instanceof ast_string_expression) Scalar_Lowering::unsupported($v);
				$outputs[] = $v->bytes();
			}
		}
		$this->outputs = $outputs;
	}

	public function dump(): string
	{
		return "destructor $this->record noexcept\n" . implode('', array_map(static fn($v) => '  echo.bytes ' . bin2hex($v) . "\n", $this->outputs));
	}
}

/** Native lifetime operations for built-in storage. */
enum builtin_drop: string
{
	case string = 'string';
	case vector = 'vector';
	case weak = 'weak';
	case shared = 'shared';
	case unique = 'unique';
}

/** Activate a destructor after default construction at this position in the lexical body. */
final readonly class lowered_cleanup_local
{
	public function __construct(public lowered_destructor|builtin_drop|lowered_cursor_contract $destructor, public string $name)
	{
	}

	public function type_name(): string
	{
		if ($this->destructor instanceof lowered_cursor_contract) return 'cursor.' . $this->destructor->name;
		return $this->destructor instanceof builtin_drop ? $this->destructor->value : $this->destructor->record;
	}
}

/** Throw a new root exception with its prepared literal message and authored construction origin. */
final readonly class lowered_throw implements lowered_operation
{
	public string $message;
	public string $file;
	public int $line /** uint32 */;

	/** Preserve the exception construction site even when the throw spans multiple lines. */
	public function __construct(ast_throw_statement $s)
	{
		$e = $s->operation->operand;
		if (!$e instanceof ast_new_expression || $e->type_def() !== type_registry::exception() || count($e->arguments) !== 1
			|| !$e->arguments[0] instanceof ast_string_expression) Scalar_Lowering::unsupported($s);
		$this->message = $e->arguments[0]->bytes();
		$this->file = $e->source()->logical_path ?? $e->source()->path;
		$this->line = $e->source()->location($e->byte_start())['line'];
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/** One instruction with its statically ordered cleanup obligations. A branch has one list per successor. */
final readonly class lowered_cleanup_edge
{
	/** @param lowered_cleanup_local[] $actions @param lowered_cleanup_local[] $otherwise */
	public function __construct(public object $step, public array $actions, public array $otherwise = [])
	{
	}

	/** @param lowered_cleanup_local[] $actions */
	public static function names(array $actions): string
	{
		return '[' . implode(', ', array_map(static fn($v) => $v->name . ':' . $v->type_name(), $actions)) . ']';
	}
}

/** Resolve exit actions once, on the function's lowered lexical regions, before either target runs. */
final class Cleanup_Planner
{
	/** @var list<list<lowered_cleanup_local>> */
	private array $regions = [];

	/** @return lowered_cleanup_local[] */
	private function leaving(int $depth /** uint32 */): array
	{
		$actions = [];
		for ($i = count($this->regions) - 1; $i >= $depth; --$i) {
			foreach (array_reverse($this->regions[$i]) as $local) $actions[] = $local;
		}
		return $actions;
	}

	/** @param object[] $steps @return object[] Attach obligations at the execution point where the edge originates. */
	public function body(array $steps): array
	{
		foreach ($steps as $i => $step) {
			$actions = $otherwise = [];
			if ($step instanceof structured_for) $step->body = $this->body($step->body);
			elseif ($step instanceof structured_region) $steps[$i] = new structured_region($step->role, $this->body($step->steps));
			elseif ($step instanceof structured_logical) $steps[$i] = new structured_logical($step->and, $this->body($step->left),
				$this->body($step->right), $step->rhs, $step->yes, $step->no);
			elseif ($step instanceof structured_if) {
				$test = $step->test instanceof structured_logical ? $this->body([$step->test])[0] : $step->test;
				$steps[$i] = new structured_if($test, $this->body($step->body));
			}
			elseif ($step instanceof lowered_region) $this->regions[] = [];
			elseif ($step instanceof lowered_cleanup_local) $this->regions[array_key_last($this->regions)][] = $step;
			elseif ($step === lowered_scope::leave) $actions = array_reverse(array_pop($this->regions));
			elseif ($step instanceof structured_continue) $actions = $this->leaving($step->update->depth);
			elseif ($step instanceof lowered_jump) $actions = $this->leaving($step->target->depth);
			elseif ($step instanceof lowered_branch) {
				$actions = $this->leaving($step->yes->depth);
				$otherwise = $this->leaving($step->no->depth);
			} elseif ($step instanceof lowered_exit || ($step instanceof lowered_operation && $step->may_throw())) {
				$actions = $this->leaving(0);
			} elseif (!$step instanceof lowered_operation && !$step instanceof lowered_label) {
				throw new \LogicException('Unclassified cleanup effect: ' . $step::class);
			}
			if ($actions || $otherwise) $steps[$i] = new lowered_cleanup_edge($step, $actions, $otherwise);
		}
		return $steps;
	}
}
