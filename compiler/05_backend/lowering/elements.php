<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Shared physical contract for both targets. */
final class lowered_element_layout extends lowered_slot_layout
{
	public private(set) int $low;
	public private(set) int $high;
	public private(set) string $copy;
	public private(set) ?string $native;
	public private(set) bool $aggregate;
	public private(set) bool $owner;

	/** Reuse the canonical slot and copy representation for every descriptor view. */
	public function __construct(string $word)
	{
		$this->aggregate = str_starts_with($word, 'r_') || str_starts_with($word, 'ir_nullable_');
		$this->owner = $word === 'shared' || $word === 'weak';
		if ($this->aggregate || $this->owner) {
			parent::__construct($this->owner ? 8 : shared_generic_plan::SLOT_BYTES, 8);
			$this->copy = $word;
			$this->native = null;
			$this->low = $this->high = 0;
			return;
		}
		if ($profile = type_registry::NATIVE_STORAGE[$word] ?? null) {
			parent::__construct($profile['size'], $profile['alignment']);
			$this->copy = $word;
			$this->native = "scpp::$word";
			$this->low = $this->high = 0;
			return;
		}
		$collection = generic_collection_layout::tryFrom($word);
		$this->native = $word === 'string' ? 'scpp::string' : $collection?->cpp();
		$bytes = $collection?->stride() ?? ($word === 'string' ? self::TEXT_STRIDE : self::width($word));
		parent::__construct($bytes, min(8, $bytes));
		$this->copy = $this->native ? $word : self::physical_copy($bytes);
		[$this->low, $this->high] = $this->native || $word === 'f64' ? [0, 0] : Lowered_Declarations::integer_bounds($word);
	}
}

/** Physical operations available at a symbolic place. */
enum element_action
{
	case copy;
	case bytes;
	case replace;
	case commit;
	case widen;
	case checked;
}

/** Physical leaves participate in ordinary lexical cleanup and exceptional edges. */
final class lowered_element implements lowered_operation
{
	public function __construct(public private(set) element_action $action, public private(set) scalar_place $to,
		public private(set) scalar_place $from, public private(set) string $descriptor = 'd0')
	{
	}

	public function may_throw(): bool
	{
		return $this->action === element_action::copy || $this->action === element_action::replace || $this->action === element_action::checked;
	}
}

/** Construct and observe abstract values inside ordinary functions. */
trait Lowered_Elements
{
	private bool $integer_element = false;

	/** Address parameters refer to independent caller snapshots or borrowed input storage. */
	public function element_body(ast_function_declaration $fn): scalar_function
	{
		$plan = $fn->shared_plan ?? $fn->generic_summary;
		$element = array_values($fn->generic_arguments)[$plan->result] ?? null;
		$this->integer_element = $element?->promises(Generic_Capabilities::INTEGER) ?? false;
		$signature = new scalar_signature($fn->name(), array_fill(0, count($fn->parameters), 'view'), null, true, output: 'element');
		$signature->forward_element($plan);
		return $this->body($fn, signature: $signature);
	}

	/** Arm managed cleanup only after acquisition succeeds. */
	private function element_acquire(ast_expression $value, string $descriptor = 'd0'): scalar_place
	{
		$slot = $this->function->place('element');
		if ($descriptor === 'd0') $this->element_construct($slot, $value);
		else $this->function->instructions[] = new lowered_element(element_action::copy, $slot, $this->reference($value), $descriptor);
		if ($this->integer_element && $descriptor === 'd0') return $slot;
		$this->function->instructions[] = new lowered_cleanup_local(new lowered_descriptor_drop($descriptor), $slot);
		++$this->next_guard;
		return $slot;
	}

	/** Deliver into inactive storage and retain argument snapshots through the call. */
	private function element_construct(scalar_place $to, ast_expression $value): void
	{
		if ($value instanceof ast_index_expression && $this->function->signature->shared?->collection) {
			$this->collection_access($value, $to);
		} elseif ($value instanceof ast_call_expression) {
			$signature = $this->published_direct_signature($value);
			$this->scoped(fn() => $this->bound_call($value, $signature, $to));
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
