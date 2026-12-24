<?php

declare(strict_types=1);
namespace scpp\compiler;

/** One bounded provider guard for a shared loop. The fallback keeps its ordinary ABI. */
final class lowered_provider_loop
{
	/** Count nested operations too. This is a conservative study budget, not machine bytes. */
	private const MAX_STEPS = 160;

	/** The same physical equality provider must have one address across independently built units. */
	public static function provider(?string $kind): ?string
	{
		return defined('SCPP_RUNTIME_PRIMITIVES') && defined('SCPP_PROVIDER_LOOPS') && $kind === 'equal_word'
			? 'key_equal_word' : $kind;
	}

	/** @param list<object> $steps */
	private static function fits(array $steps, int &$remaining, bool &$loop): bool
	{
		foreach ($steps as $step) {
			// Labels and scope markers generate no independent operation. Count nested instructions once.
			if ((defined('SCPP_COUNT_MARKERS') || !($step instanceof lowered_label || $step instanceof structured_region)) && --$remaining < 0) return false;
			if ($step instanceof structured_region) {
				$loop = $loop || in_array($step->role, ['while', 'do_while', 'while_else', 'for'], true);
				if (!self::fits($step->steps, $remaining, $loop)) return false;
			} elseif ($step instanceof structured_for || $step instanceof structured_if) {
				if ($step instanceof structured_for) $loop = true;
				elseif (!self::fits([$step->test], $remaining, $loop)) return false;
				if (!self::fits($step->body, $remaining, $loop)) return false;
			} elseif ($step instanceof structured_logical) {
				if (!self::fits($step->left, $remaining, $loop) || !self::fits($step->right, $remaining, $loop)) return false;
			}
		}
		return true;
	}

	/** @return array<string,string> Projected operand to physical provider symbol. */
	public static function bindings(shared_generic_plan $plan, scalar_function $body): array
	{
		if (!defined('SCPP_PROVIDER_LOOPS') || !defined('SCPP_RUNTIME_PRIMITIVES') || $body->signature->async) return [];
		$equal = $hash = [];
		foreach ($plan->projections() as $name => [$slot, $kind]) {
			if ($kind === generic_projection::equality) $equal[$name] = $slot;
			if ($kind === generic_projection::hashing) $hash[$slot] = $name;
		}
		if (count($equal) !== 1) return [];
		$remaining = self::MAX_STEPS;
		$loop = false;
		$fits = self::fits($body->instructions, $remaining, $loop);
		if (defined('SCPP_TRACE_POLICY')) fprintf(STDERR, "%s loop=%d steps=%d budget=%d\n", $plan->name, $loop, self::MAX_STEPS - $remaining, self::MAX_STEPS);
		if (!$fits || !$loop) return [];
		$key = array_key_first($equal);
		$bindings = [$key => 'g_key_equal_word'];
		$paired = $hash[$equal[$key]] ?? null;
		if ($paired !== null) $bindings[$paired] = 'g_key_hash_word';
		return $bindings;
	}
}

/** Shared physical contract for both targets. */
final class lowered_element_layout extends lowered_slot_layout
{
	/** PROPERTIES */
	public private(set) int $low;
	public private(set) int $high;
	public private(set) string $copy;
	public private(set) ?string $native;
	public private(set) bool $aggregate;
	public private(set) bool $owner;

	/** CONSTRUCTOR */
	/** Reuse the canonical slot and copy representation for every descriptor view. */
	public function __construct(string $word)
	{
		$this->aggregate = str_starts_with($word, 'r_') || str_starts_with($word, 'ir_nullable_') || str_starts_with($word, Lowered_Declarations::OPTIONAL_RECORD_PREFIX);
		$this->owner = self::owner_slot($word);
		if ($this->aggregate || $this->owner) {
			parent::__construct($this->owner ? 8 : shared_generic_plan::SLOT_BYTES, 8);
			$this->copy = $word;
			$this->native = null;
			$this->low = $this->high = 0;
			return;
		}
		if ($profile = self::native_profile($word)) {
			parent::__construct($profile['size'], $profile['alignment']);
			$this->copy = $word;
			$this->native = "scpp::$word";
			$this->low = $this->high = 0;
			return;
		}
		if (str_starts_with($word, 'compact_')) {
			parent::__construct(compact_buffer::bytes(substr($word, 8)), 8);
			$this->copy = $word;
			$this->native = null;
			$this->low = $this->high = 0;
			return;
		}
		$collection = generic_collection_layout::tryFrom($word);
		$this->native = $word === 'string' ? self::TEXT_TYPE : $collection?->cpp();
		$bytes = $collection?->stride() ?? ($word === 'string' ? self::TEXT_STRIDE : self::width($word));
		parent::__construct($bytes, $word === 'string' ? self::TEXT_ALIGNMENT : min(8, $bytes));
		$this->copy = $this->native ? $word : self::physical_copy($bytes);
		[$this->low, $this->high] = $this->native || $word === 'f64' ? [0, 0] : Lowered_Declarations::integer_bounds($word);
	}

	/** STATIC METHODS */
	/** Physical facts for native values reused by both emitters. @return array<string,int|bool>|null */
	public static function native_profile(string $kind): ?array
	{
		if (isset(type_registry::OPTIONAL_COLLECTION_HEADERS[$kind])) return ['size'=>8, 'alignment'=>8];
		if ($kind !== 'hash_vector_string_string' && str_starts_with($kind, 'hash_') && !generic_collection_layout::tryFrom($kind)) return ['size'=>8, 'alignment'=>8];
		return type_registry::NATIVE_STORAGE[$kind] ?? type_registry::BOXED_STORAGE[$kind] ?? match ($kind) {
			'nullable_string', 'hash_vector_string_string' => ['size'=>8, 'alignment'=>8],
			'vector_float64' => ['size'=>24, 'alignment'=>8],
			default => null,
		};
	}


	public static function owner_slot(string $word): bool
	{
		return $word === 'shared' || $word === 'weak';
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
		public private(set) scalar_place $from, public private(set) string $descriptor = 'd0', public private(set) bool $destination_parameter = false,
		public private(set) bool $address_of_source = false, public private(set) ?string $storage = null)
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

/** A checked sparse operation consumes the projected layout and borrowed fields. */
final class sparse_leaf implements lowered_operation
{
	public function __construct(public private(set) string $name, public private(set) array $args,
		public private(set) scalar_place $out, public private(set) array $fields = []) {}
	public function may_throw(): bool { return true; }
}

/** Pure bit operations on already materialized words. */
final class runtime_word_operation implements lowered_operation {
    public function __construct(public private(set) string $op,public private(set) array $args, public private(set) scalar_place $out){}
    public function may_throw(): bool {return false;}
}

		/** Observe a live key using the policy supplied by its caller. */
final class element_key_hash implements lowered_operation
{
	public function __construct(public private(set) scalar_place $input, public private(set) scalar_place $out,
		public private(set) string $provider)
	{
	}

	public function may_throw(): bool
	{
		return false;
	}
}

/** Compare two live physical operands through their common equality provider. */
final class element_comparison implements lowered_operation
{
	public function __construct(public private(set) scalar_place $left, public private(set) scalar_place $right,
		public private(set) scalar_place $out, public private(set) string $provider)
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
		$this->binders = record_projection::binders($fn);
		foreach ($plan->shapes as $slot => $_) $this->binders[$slot] = $fn->parameters[array_search($slot, $plan->inputs, true)]->type_def();
		$element = $this->binders[$plan->result] ?? null;
		$this->integer_element = $plan->record
			? array_any($this->binders, static fn($type) => $type->promises(Generic_Capabilities::INTEGER))
			: !$plan->whole && ($element?->promises(Generic_Capabilities::INTEGER) ?? false);
		$signature = new scalar_signature($plan->name, array_fill(0, count($fn->parameters), 'view'), null, true, output: 'element');
		$signature->forward_element($plan);
		return $this->body($fn, signature: $signature);
	}

	/** Single-provider algorithms receive d0. A projected method keeps the declaration position. */
	private function element_descriptor(type_definition $type): string
	{
		$plan = $this->function->signature->shared;
		return $plan->record || $plan->whole ? $this->descriptor_for($type) : 'd0';
	}

	/** Caller-owned inputs stay borrowed until a written by-value parameter needs independent storage. */
	private function private_inputs(ast_function_declaration $fn, shared_generic_plan $plan): void
	{
		foreach ($fn->parameters as $i => $p) {
			if (!isset($plan->writes[$i])) continue;
			$id = spl_object_id($p);
			$descriptor = $this->element_descriptor($p->type_def());
			$copy = $this->function->place('element');
			$integer = $p->type_def()->promises(Generic_Capabilities::INTEGER);
			$this->function->instructions[] = new lowered_element($integer ? element_action::bytes : element_action::copy,
				$copy, $this->locals[$id], $descriptor);
			$this->locals[$id] = $copy;
			if ($integer) continue;
			$this->function->forwarded_storage[$copy->name] = $descriptor;
			$this->function->instructions[] = new lowered_cleanup_local(new lowered_descriptor_drop($descriptor), $copy);
			++$this->next_guard;
		}
	}

	/** Locals and private copies have canonical storage. A reference keeps the caller's slot. */
	private static function destination_provider(ast_local_binding $local): ?string
	{
		return $local instanceof ast_parameter_declaration && $local->mode === passing_mode::reference ? "slot$local->id" : null;
	}

	/** Forward a live caller slot through an arbitrary parameter permutation.
	 * @param list<string> $providers @return list<string> */
	private function forward_destinations(ast_call_expression $site, shared_generic_plan $plan, array $providers): array
	{
		foreach ($plan->destinations as $index => $_) {
			$argument = $site->arguments[isset($site->named) ? array_search($index, $site->named->slots, true) : $index];
			$local = $argument instanceof ast_name_expression ? $argument->local_binding() : null;
			$source = $local ? self::destination_provider($local) : null;
			$providers[] = $source ?? $this->iteration_destination($local) ?? $this->element_descriptor($argument->type_def());
		}
		return $providers;
	}

	/** A writable iteration binding retains its collection's physical width when forwarded. */
	private function iteration_destination(?ast_local_binding $local): ?string
	{
		if (!$local instanceof ast_writable_element) return null;
		$source = $local->parent->source_value;
		return $source->type_def() instanceof hash_type_definition
			? 'entry_' . $this->table_policy($source) : $this->slot_stride($local->type_def());
	}

	/** Named values have a live source. Acquire other expressions before committing the replacement. */
	private function replace_element(ast_assignment_statement $statement): void
	{
		$local = $statement->local_def();
		$type = $local->type_def();
		$target = $this->locals[spl_object_id($local)];
		$destination = self::destination_provider($local);
		$storage = $destination ?? $this->iteration_destination($local);
		$provider = $storage ?? $this->element_descriptor($type);
		$value = $statement->value;
		if ($value instanceof ast_name_expression && $value->type_def() === $type) {
			$source = $this->reference($value);
			if ($storage) $source = $this->slot_input($source, $type, $storage);
			$this->function->instructions[] = new lowered_element(element_action::replace, $target, $source, $provider, $destination !== null);
			return;
		}
		$this->scoped(function () use ($value, $type, $target, $provider, $storage, $destination) {
			$temp = $this->function->place('element');
			$this->function->forwarded_storage[$temp->name] = $this->element_descriptor($type);
			$this->element_construct($temp, $value, $type);
			if ($storage) $temp = $this->slot_input($temp, $type, $storage);
			$this->function->instructions[] = new lowered_element(element_action::commit, $target, $temp, $provider, $destination !== null);
		});
	}

	/** Arm managed cleanup only after acquisition succeeds. */
	private function element_acquire(ast_expression $value, string $descriptor = 'd0', ?type_definition $target = null,
		bool $vector_slot = false, ?scalar_place &$staged_word = null, bool $forwarding = false): scalar_place
	{
		$slot = $this->function->place('element');
		$plan = $this->function->signature->shared;
		// The admitted callback ABI constructs a trivial scalar. Argument snapshots own their own guards.
		if ($plan->callbacks && $value instanceof ast_call_expression && $value->callable_binding()) {
			$this->element_construct($slot, $value);
			return $slot;
		}
		if ($plan->whole || $plan->callbacks || $plan->vector_output) $descriptor = $this->descriptor_for($value->type_def());
		// A vector-to-vector snapshot can stay in its retained representation until delivery.
		$retained = $vector_slot && $value instanceof ast_index_expression && $value->type_def() === $target
			&& $value->receiver->type_def() instanceof vector_type_definition;
		if ($retained) {
			$descriptor = $this->slot_stride($target);
			$this->collection_access($value, $slot, $descriptor);
		} elseif ($plan->record) {
			$target ??= $value->type_def();
			$descriptor = $this->descriptor_for($target);
			$this->element_construct($slot, $value, $target);
		} elseif ($plan->whole || $descriptor === 'd0') $this->element_construct($slot, $value);
		else {
			$from = $this->reference($value);
			$this->function->instructions[] = new lowered_element(element_action::copy, $slot, $from, $descriptor, address_of_source: $from->type === 'i64');
		}
		if ($this->integer_element && ($plan->record ? $target instanceof generic_parameter_type && $target->promises(Generic_Capabilities::INTEGER) : $descriptor === 'd0')) return $slot;
		// Replacement and forwarded snapshots can exceed the fixed scalar scratch.
		if (!$retained) $this->function->forwarded_storage[$slot->name] = $descriptor;
		// Forwarding a private argument is an acquisition, not a new source local.
		$range = null;
		if ($forwarding && $plan->record && $target instanceof generic_parameter_type) {
			$provider = $this->buffer_layout($target);
			if (isset($plan->record->providers[$provider])) $range = $provider;
		}
		$this->function->instructions[] = new lowered_cleanup_local(new lowered_descriptor_drop($descriptor, $range), $slot);
		++$this->next_guard;
		return $vector_slot && !$retained ? $this->slot_input($slot, $target, staged_word: $staged_word) : $slot;
	}

	/** Deliver into inactive storage and retain argument snapshots through the call. */
	private function element_construct(scalar_place $to, ast_expression $value, ?type_definition $target = null): void
	{
		if ($value instanceof ast_probe_word && $value->op === '__runtime_sparse_read') {
			$this->function->instructions[] = new lowered_element(element_action::copy, $to, $this->projected_input($value), $this->element_descriptor($value->type_def()));
		} elseif ($value instanceof ast_call_expression && ($callback = $value->callable_binding())) {
			$this->scoped(function () use ($callback, $value, $to) {
				$arg = $value->arguments[0];
				$input = $callback->type_def()->input_mode(0) === passing_mode::value ? $this->element_acquire($arg) : $this->reference($arg);
				$this->function->instructions[] = new lowered_callback_invoke($this->locals[spl_object_id($callback)], $input, $to);
			});
		} elseif ($value instanceof ast_call_expression && $value->runtime_binding()?->receiver_method && $value->receiver?->type_def() instanceof buffer_type_definition
			&& $value->name === 'read_initialized') {
			$slot = $this->checked_element_slot($value);
            $this->function->instructions[] = new lowered_element(element_action::copy, $to, $slot, $this->element_descriptor($value->type_def()));
		} elseif ($this->function->signature->shared?->vector_output && $value->type_def() instanceof vector_type_definition) {
			$this->function->instructions[] = new lowered_vector_construct($to, $this->reference($value));
		} elseif ($this->function->signature->shared?->record) {
			$this->construct_leaf($to, $value, $target);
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
			$this->checked_element($to, $value, 'd0');
		}
	}

	private function checked_element(scalar_place $to, ast_expression $value, string $descriptor): void
	{
		$word = $this->function->place();
		$this->function->store($word, $this->value($value));
		$this->function->instructions[] = new lowered_element(element_action::checked, $to, $word, $descriptor);
	}

	/** The enclosing method can use arithmetic and equality on different binders. */
	private function compares_elements(ast_expression $e): bool
	{
		return $this->function->signature->shared && $e instanceof ast_binary_expression
			&& $e->left->type_def() instanceof generic_parameter_type && in_array(self::predicate($e->operator), ['eq', 'ne'], true);
	}

	/** A projected address remains valid only through the immediate observer or copy. */
	private function projected_input(ast_expression $value): scalar_place
	{
		if (!$value instanceof ast_probe_word || !in_array($value->op, ['__runtime_sparse_read','__runtime_sparse_replace'], true)) return $this->comparison_input($value);
		[$base, $index] = $value->args;
		$owner = $this->reference($base);
		$slot = $this->function->temporary_place('element');
		$this->function->instructions[] = new collection_leaf('sparse_slot', $owner, $this->value($index), slot: $slot,
			buffer: 'layoutsparse_' . $base->field, member: $value->member);
		return $slot;
	}

	/** Checked address valid through immediate comparison or copying only. */
    private function checked_element_slot(ast_call_expression $value): scalar_place
    {
        $base = $this->reference($value->receiver);
			$policy = $value->receiver->type_def();
			$base->bind_policy($policy->wide, $policy->inline);
			$slot = $this->function->temporary_place('element');
			$index = $this->value($value->arguments[0]);
			$this->function->instructions[] = new collection_leaf('buffer_index', $base, $index, buffer: $this->buffer_layout($value->type_def()));
			$this->function->instructions[] = new collection_leaf('slot', $base, $index, slot: $slot,
				stride: $this->slot_stride($value->type_def()), buffer: $this->buffer_layout($value->type_def()));
			return $slot;
    }

    /** Equality observes the field as stored, even when another read must check presence. */
	private function comparison_input(ast_expression $value): scalar_place
	{
		if ($value instanceof ast_name_expression) return $this->reference($value);
		if ($value instanceof ast_field_expression) return $this->copy_leaf($this->reference($value), $value->type_def());
		return $this->element_acquire($value);
	}

	/** Acquire operands in source order and end temporary lifetimes before branching. */
	private function element_comparison(ast_binary_expression $site): string
	{
		$result = $this->function->place();
		$this->scoped(function () use ($site, $result) {
			// Only a trusted, synchronous key observer may see a checked slot.
			// The RHS is already bound and cannot invalidate the left operand.
			$observe = defined('SCPP_RUNTIME_PRIMITIVES') && $site instanceof ast_key_equivalence
				&& self::buffer_read($site->left) && $site->left->arguments[0] instanceof ast_name_expression
				&& $site->right instanceof ast_name_expression && $site->right->local_binding() instanceof ast_parameter_declaration
				&& $site->left->type_def() === $site->right->type_def() && $site->left->type_def()->has_hash_policy();
			if ($observe) {
				$receiver = $site->left->receiver;
				$observe = $receiver instanceof ast_name_expression
					|| (defined('SCPP_VISIBLE_STORAGE') && $receiver instanceof ast_field_expression
						&& $receiver->receiver instanceof ast_this_expression && $this->function->signature->shared?->record
						&& $site->right->local_binding()->mode === passing_mode::value);
			}
			$borrow = $site instanceof ast_key_equivalence && $site->right instanceof ast_name_expression
				&& $site->right->local_binding() instanceof ast_parameter_declaration;
			$left = $observe ? $this->checked_element_slot($site->left)
				: ($borrow ? $this->projected_input($site->left) : $this->comparison_input($site->left));
			$right = $this->comparison_input($site->right);
			$provider = $this->function->signature->shared->record ? $this->equality_for($site->left->type_def()) : 'eq';
			$this->function->instructions[] = new element_comparison($left, $right, $result, $provider);
		});
		$word = $this->function->load($result);
		return self::predicate($site->operator) === 'eq' ? $word : $this->function->define(scalar_opcode::is_zero, [$word]);
	}

	/** Restore the prepared execution width before a later promoted operation. */
	private function element_calculation(binary_operator $op, int|string $left, int|string $right, type_definition $execution): string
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
		if (!$execution instanceof generic_parameter_type) return $value;
		$word = $this->function->place();
		$this->function->store($word, $value);
		$slot = $this->function->place('element');
		$descriptor = $this->element_descriptor($execution);
		$this->function->instructions[] = new lowered_element(element_action::truncate, $slot, $word, $descriptor);
		return $this->element_load($slot, $descriptor);
	}

	/** Check a selected place before evaluating the RHS and commit only on success. */
	private function element_compound(ast_assignment_statement $site): void
	{
		$destination = $storage = null;
		if ($site instanceof ast_index_compound) {
			$type = $site->target->type_def();
			$base = $this->reference($site->target->receiver);
			$slot = $this->function->temporary_place('element');
			$this->function->instructions[] = new collection_leaf('slot', $base, $this->value($site->target->index), slot: $slot, stride: $this->slot_stride($type));
		} else {
			$local = $site->local_def();
			$type = $local->type_def();
			$slot = $this->locals[spl_object_id($local)];
			$destination = self::destination_provider($local);
			$storage = $destination ?? $this->iteration_destination($local);
		}
		$descriptor = $this->element_descriptor($type);
		$left = $this->element_load($slot, $descriptor);
		$value = $this->element_calculation($site->operator, $left, $this->value($site->value), $site->execution_type());
		$word = $this->function->place();
		$this->function->store($word, $value);
		// Check the declared width before committing to a possibly wider caller slot.
		$this->function->instructions[] = new lowered_element(element_action::checked, $slot, $word, $descriptor, $destination !== null, storage: $storage);
	}

	private function element_word(ast_expression $value): string
	{
		$source = $value instanceof ast_name_expression || $value instanceof ast_field_expression ? $this->reference($value) : $this->element_acquire($value);
		return $this->element_load($source, $this->element_descriptor($value->type_def()));
	}

	private function element_load(scalar_place $source, string $descriptor): string
	{
		$word = $this->function->place();
		$this->function->instructions[] = new lowered_element(element_action::widen, $word, $source, $descriptor);
		return $this->function->load($word);
	}
}
