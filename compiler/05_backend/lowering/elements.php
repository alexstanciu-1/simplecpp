<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Shared physical contract for both targets. */
final class lowered_element_layout
{
	public private(set) int $low;
	public private(set) int $high;

	public function __construct(public private(set) string $word, public private(set) string $copy,
		public private(set) string $read, public private(set) int $size)
	{
		[$this->low, $this->high] = $word === 'string' || $word === 'f64' ? [0, 0] : Lowered_Declarations::integer_bounds($word);
	}
}

/** Physical operations available at a symbolic place. */
enum element_action
{
	case copy;
	case bytes;
	case commit;
	case widen;
	case checked;
}

/** Physical leaves participate in ordinary lexical cleanup and exceptional edges. */
final class lowered_element implements lowered_operation
{
	public function __construct(public private(set) element_action $action, public private(set) scalar_place $to,
		public private(set) scalar_place $from)
	{
	}

	public function may_throw(): bool
	{
		return $this->action === element_action::copy || $this->action === element_action::checked;
	}
}

/** Construct and observe abstract values inside ordinary functions. */
trait Lowered_Elements
{
	private bool $integer_element = false;

	/** Address parameters refer to independent caller snapshots or borrowed input storage. */
	public function element_body(ast_function_declaration $fn): scalar_function
	{
		$this->integer_element = $fn->return_type_def()->promises(Generic_Capabilities::INTEGER);
		$signature = new scalar_signature($fn->name(), array_fill(0, count($fn->parameters), 'view'), null, true, output: 'element');
		return $this->body($fn, signature: $signature);
	}

	/** Arm managed cleanup only after acquisition succeeds. */
	private function element_acquire(ast_expression $value): scalar_place
	{
		$slot = $this->function->place('element');
		$this->element_construct($slot, $value);
		if ($this->integer_element) return $slot;
		$this->function->instructions[] = new lowered_cleanup_local(new lowered_descriptor_drop('d0'), $slot);
		++$this->next_guard;
		return $slot;
	}

	/** Deliver into inactive storage and retain argument snapshots through the call. */
	private function element_construct(scalar_place $to, ast_expression $value): void
	{
		if ($value instanceof ast_call_expression) {
			$binding = $value->function_def();
			$fn = $binding->generic_family->declaration();
			$signature = new scalar_signature($fn->name(), array_fill(0, count($value->arguments), 'view'), null, false, output: 'element');
			$signature->forward_element($fn->generic_summary);
			$this->scoped(function () use ($value, $signature, $fn, $to) {
				$args = [];
				foreach ($value->arguments as $i => $arg) {
					$args[] = $fn->parameters[$i]->mode === passing_mode::readonly_reference && $arg instanceof ast_name_expression
						? $this->locals[spl_object_id($arg->local_binding())] : $this->element_acquire($arg);
				}
				$this->function->define(scalar_opcode::call, $args, $signature, $to);
			});
		} elseif ($value instanceof ast_name_expression && $value->type_def() instanceof generic_parameter_type) {
			$this->function->instructions[] = new lowered_element($this->integer_element ? element_action::bytes : element_action::copy, $to,
				$this->locals[spl_object_id($value->local_binding())]);
		} else {
			$word = $this->function->place();
			$this->function->store($word, $this->value($value));
			$this->function->instructions[] = new lowered_element(element_action::checked, $to, $word);
		}
	}

	private function element_word(ast_expression $value): string
	{
		$source = $value instanceof ast_name_expression ? $this->locals[spl_object_id($value->local_binding())] : $this->element_acquire($value);
		$word = $this->function->place();
		$this->function->instructions[] = new lowered_element(element_action::widen, $word, $source);
		return $this->function->load($word);
	}
}
