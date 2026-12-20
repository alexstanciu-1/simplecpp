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

/** A synchronous invocation borrows its target and constructs a result on success. */
final class lowered_callback_invoke implements lowered_operation
{
	public function __construct(public private(set) scalar_place $callback, public private(set) scalar_place $input,
		public private(set) scalar_place $output)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/** Construct empty storage or transfer an independent vector into an inactive destination. */
final class lowered_vector_construct implements lowered_operation
{
	public function __construct(public private(set) scalar_place $to, public private(set) ?scalar_place $source = null)
	{
	}

	public function may_throw(): bool
	{
		return false;
	}
}

/** Physical operations available at a symbolic place. */
enum element_action
{
	case copy;
	case bytes;
	case replace;
	case commit;
	case flag;
	case word;
	case widen;
	case checked;
	case truncate;
}

/** Physical leaves participate in ordinary lexical cleanup and exceptional edges. */
final class lowered_element implements lowered_operation
{
	public function __construct(public private(set) element_action $action, public private(set) scalar_place $to,
		public private(set) scalar_place $from, public private(set) string $descriptor = 'd0', public private(set) bool $destination_parameter = false, public private(set) bool $address_of_source = false)
	{
	}

	public function may_throw(): bool
	{
		return $this->action === element_action::copy || $this->action === element_action::replace || $this->action === element_action::checked;
	}
}

/** Publish a fully acquired independent slot through the concrete descriptor. */
final class lowered_field_commit implements lowered_operation
{
	public function __construct(public private(set) scalar_place $target, public private(set) scalar_place $source,
		public private(set) string $provider)
	{
	}

	public function may_throw(): bool
	{
		return false;
	}
}

/** Division uses the ordinary exceptional edge and two evaluated words. */
final class integer_quotient implements lowered_operation
{
	public function __construct(public private(set) int|string $left, public private(set) int|string $right,
		public private(set) scalar_place $out, public private(set) bool $remainder)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/** Compare two live physical operands through their common equality provider. */
final class element_comparison implements lowered_operation
{
	public function __construct(public private(set) scalar_place $left, public private(set) scalar_place $right,
		public private(set) scalar_place $out)
	{
	}

	public function may_throw(): bool
	{
		return false;
	}
}

/** Construct and observe abstract values inside ordinary functions. */
require_once __DIR__ . '/field_places.php';

/** Deliver open values through the ordinary statement and cleanup paths. */
trait Lowered_Elements
{
	use Lowered_Field_Places;
	private bool $integer_element = false;

	/** Address parameters refer to independent caller snapshots or borrowed input storage. @param array<string,ast_function_declaration> $owners */
	public function element_body(ast_function_declaration $fn, array $owners = []): scalar_function
	{
		$this->shared_owners = $owners;
		$plan = $fn->shared_plan ?? $fn->generic_summary;
		$this->binders = array_values($fn->generic_arguments);
		foreach ($plan->shapes as $slot => $_) $this->binders[$slot] = $fn->parameters[array_search($slot, $plan->inputs, true)]->type_def();
		$element = $this->binders[$plan->result] ?? null;
		$this->integer_element = !$plan->record && !$plan->whole && ($element?->promises(Generic_Capabilities::INTEGER) ?? false);
		$signature = new scalar_signature($plan->name, array_fill(0, count($fn->parameters), 'view'), null, true, output: 'element');
		$signature->forward_element($plan);
		return $this->body($fn, signature: $signature);
	}

	/** Arm managed cleanup only after acquisition succeeds. */
	private function element_acquire(ast_expression $value, string $descriptor = 'd0'): scalar_place
	{
		$slot = $this->function->place('element');
		$plan = $this->function->signature->shared;
		// The admitted callback ABI constructs a trivial scalar. Argument snapshots own their own guards.
		if ($plan->callbacks && $value instanceof ast_call_expression && $value->callable_binding()) {
			$this->element_construct($slot, $value);
			return $slot;
		}
		if ($plan->whole || $plan->callbacks || $plan->vector_output) $descriptor = $this->descriptor_for($value->type_def());
		if ($plan->whole || ($plan->storage_only && $plan->edges)) $this->function->forwarded_storage[$slot->name] = $descriptor;
		if ($plan->record) {
			$descriptor = $this->descriptor_for($value->type_def());
			$this->element_construct($slot, $value);
		} elseif ($plan->whole || $descriptor === 'd0') $this->element_construct($slot, $value);
		else $this->function->instructions[] = new lowered_element(element_action::copy, $slot, $this->reference($value), $descriptor);
		if ($this->integer_element && $descriptor === 'd0') return $slot;
		$this->function->instructions[] = new lowered_cleanup_local(new lowered_descriptor_drop($descriptor), $slot);
		++$this->next_guard;
		return $slot;
	}

	/** Deliver into inactive storage and retain argument snapshots through the call. */
	private function element_construct(scalar_place $to, ast_expression $value): void
	{
		if ($value instanceof ast_call_expression && ($callback = $value->callable_binding())) {
			$this->scoped(function () use ($callback, $value, $to) {
				$arg = $value->arguments[0];
				$input = $callback->type_def()->input_mode(0) === passing_mode::value ? $this->element_acquire($arg) : $this->reference($arg);
				$this->function->instructions[] = new lowered_callback_invoke($this->locals[spl_object_id($callback)], $input, $to);
			});
		} elseif ($this->function->signature->shared?->vector_output && $value->type_def() instanceof vector_type_definition) {
			$this->function->instructions[] = new lowered_vector_construct($to, $this->reference($value));
		} elseif ($this->function->signature->shared?->record) {
			$this->construct_leaf($to, $value);
		} elseif ($value instanceof ast_index_expression && $this->function->signature->shared?->collection) {
			$this->collection_access($value, $to);
		} elseif ($value instanceof ast_call_expression) {
			$signature = $this->published_direct_signature($value);
			$this->scoped(fn() => $this->bound_call($value, $signature, $to));
		} elseif ($value instanceof ast_name_expression && ($this->function->signature->shared?->whole || $this->function->signature->shared?->callbacks)) {
			$this->function->instructions[] = new lowered_element(element_action::copy, $to, $this->reference($value),
				$this->descriptor_for($value->type_def()));
		} elseif ($value instanceof ast_name_expression && $value->type_def() instanceof generic_parameter_type) {
			$this->function->instructions[] = new lowered_element($this->integer_element ? element_action::bytes : element_action::copy, $to,
				$this->locals[spl_object_id($value->local_binding())]);
		} else {
			$word = $this->function->place();
			$this->function->store($word, $this->value($value));
			$this->function->instructions[] = new lowered_element(element_action::checked, $to, $word);
		}
	}

	/** Acquire operands in source order and end temporary lifetimes before branching. */
	private function element_comparison(ast_binary_expression $site): string
	{
		$result = $this->function->place();
		$this->scoped(function () use ($site, $result) {
			$left = $site->left instanceof ast_name_expression ? $this->reference($site->left) : $this->element_acquire($site->left);
			$right = $site->right instanceof ast_name_expression ? $this->reference($site->right) : $this->element_acquire($site->right);
			$this->function->instructions[] = new element_comparison($left, $right, $result);
		});
		$word = $this->function->load($result);
		return self::predicate($site->operator) === 'eq' ? $word : $this->function->define(scalar_opcode::is_zero, [$word]);
	}

	/** Restore the prepared execution width before a later promoted operation. */
	private function element_calculation(binary_operator $op, int|string $left, int|string $right, bool $restore): string
	{
		if ($op === binary_operator::divide || $op === binary_operator::remainder) {
			$out = $this->function->place();
			$this->function->instructions[] = new integer_quotient($left, $right, $out, $op === binary_operator::remainder);
			$value = $this->function->load($out);
		} else $value = $this->function->define(match ($op) {
			binary_operator::add => scalar_opcode::wrapping_add,
			binary_operator::subtract => scalar_opcode::wrapping_subtract,
			binary_operator::multiply => scalar_opcode::wrapping_multiply,
		}, [$left, $right]);
		if (!$restore) return $value;
		$word = $this->function->place();
		$this->function->store($word, $value);
		$slot = $this->function->place('element');
		$this->function->instructions[] = new lowered_element(element_action::truncate, $slot, $word);
		return $this->element_load($slot);
	}

	/** Check a selected place before evaluating the RHS and commit only on success. */
	private function element_compound(ast_assignment_statement $site): void
	{
		if ($site instanceof ast_index_compound) {
			$base = $this->reference($site->target->receiver);
			$slot = $this->function->temporary_place('element');
			$this->function->instructions[] = new collection_leaf('slot', $base, $this->value($site->target->index), slot: $slot);
		} else $slot = $this->locals[spl_object_id($site->local_def())];
		$left = $this->element_load($slot);
		$value = $this->element_calculation($site->operator, $left, $this->value($site->value), $site->execution_type() instanceof generic_parameter_type);
		$word = $this->function->place();
		$this->function->store($word, $value);
		$this->function->instructions[] = new lowered_element(element_action::checked, $slot, $word);
	}

	private function element_word(ast_expression $value): string
	{
		$source = $value instanceof ast_name_expression ? $this->locals[spl_object_id($value->local_binding())] : $this->element_acquire($value);
		return $this->element_load($source);
	}

	private function element_load(scalar_place $source): string
	{
		$word = $this->function->place();
		$this->function->instructions[] = new lowered_element(element_action::widen, $word, $source);
		return $this->function->load($word);
	}
}
