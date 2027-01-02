<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Shared physical contract for both targets.
 * Stage 3: derive bounds and copy width from the same geometry for concrete and erased slots.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::TYPES)]
#[Responsibilities(Responsibility::REPRESENTATIONS, Responsibility::DESCRIPTORS)]
#[MigrationPending('M02')]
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
		$this->aggregate = str_starts_with($word, 'r_') || lowered_layout::nullable_word_name($word) || str_starts_with($word, Lowered_Declarations::OPTIONAL_RECORD_PREFIX);
		$this->owner = self::owner_slot($word);
		if ($this->aggregate || $this->owner) {
			parent::__construct(new physical_geometry($this->owner ? 8 : shared_scratch::SLOT_BYTES, 8));
			$this->copy = $word;
			$this->native = null;
			$this->low = $this->high = 0;
			return;
		}
		if ($profile = self::native_profile($word)) {
			parent::__construct(new physical_geometry($profile['size'], $profile['alignment']));
			$this->copy = $word;
			$this->native = "scpp::$word";
			$this->low = $this->high = 0;
			return;
		}
		if (($owner = compact_buffer::nested_owner($word)) !== null) {
			parent::__construct(new physical_geometry(compact_buffer::bytes($owner), 8));
			$this->copy = $word;
			$this->native = null;
			$this->low = $this->high = 0;
			return;
		}
		$collection = generic_collection_layout::tryFrom($word);
		$this->native = $word === 'string' ? self::TEXT_TYPE : $collection?->cpp();
		$bytes = $collection?->stride();
		parent::__construct($bytes === null ? self::scalar_geometry($word) : new physical_geometry($bytes, min(8, $bytes)));
		$this->copy = $this->native ? $word : self::physical_copy($this->geometry->size);
		// Full unsigned words are opaque Element slots outside the shared Integer domain.
		[$this->low, $this->high] = $this->native || in_array($word, ['f64', 'u64'], true)
			? [0, 0] : Lowered_Declarations::integer_bounds($word);
	}

	/** METHODS */
	public function needs_copy_provider(): bool
	{
		return !$this->aggregate && !$this->owner && !self::native_profile($this->copy);
	}

	/** STATIC METHODS */
	/** Physical facts for native values reused by both emitters. @return array<string,int|bool>|null */
	public static function native_profile(string $kind): ?array
	{
		if ($kind === 'nullable_string' && ($layout = carrier_storage::reserved_layout($kind)) !== null) {
			return ['size'=>$layout['size'], 'alignment'=>$layout['alignment']];
		}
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

/**
 * A synchronous invocation borrows its target and constructs a result on success.
 * Stage 3: borrow the callback through invocation and activate the result only on success.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CALLS)]
#[Responsibilities(Responsibility::ARGUMENTS, Responsibility::CONSTRUCTION, Responsibility::LIFETIME)]
#[MigrationPending('M09')]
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

/**
 * Construct empty storage or transfer an independent owner into an inactive destination.
 * Stage 3: distinguish empty initialization from relocation into an inactive owner slot.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OWNERSHIP)]
#[Responsibilities(Responsibility::CONSTRUCTION, Responsibility::LIFETIME)]
#[MigrationPending('M08')]
final class lowered_owner_construct implements lowered_operation
{
	/** PROPERTIES */
	public private(set) scalar_place $to;
	public private(set) ?scalar_place $source;
	public private(set) ?int $width /** uint32 */;
	public private(set) bool $terminal;
	private bool $fallible;

	/** CONSTRUCTOR */
	/** Compact headers have fixed geometry even with an abstract element. */
	public function __construct(scalar_place $to, ?scalar_place $source = null, ?type_definition $owner = null, bool $terminal = false)
	{
		$width = null;
		if ($owner) Physical_Storage::owner_offsets($owner, $width);
		$operation = $source === null ? physical_operation::initialize : physical_operation::relocate;
		$binding = Physical_Resolver::resolve($operation, physical_target::owner, $to->type);
		$this->to = $to;
		$this->source = match ($binding->primitive) {
			physical_primitive::empty_owner => null,
			physical_primitive::transfer_owner => $source,
		};
		$this->width = $width;
		$this->terminal = $terminal;
		$this->fallible = $binding->may_throw;
	}

	/** METHODS */
	public function may_throw(): bool
	{
		return $this->fallible;
	}
}

/**
 * Physical operations available at a symbolic place.
 * Stage 3: keep symbolic copy, replacement and integer operations aligned with direct primitives.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::PHYSICAL_RESOLUTION, Responsibility::DESCRIPTORS)]
#[MigrationPending('M03')]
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

/**
 * Physical leaves participate in ordinary lexical cleanup and exceptional edges.
 * Stage 3: use the resolved binding for failure and cleanup on ordinary and symbolic places.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::PHYSICAL_RESOLUTION, Responsibility::DESCRIPTORS, Responsibility::LIFETIME)]
#[MigrationPending('M03')]
final class lowered_element implements lowered_operation
{
	/** PROPERTIES */
	public private(set) element_action $action;
	public private(set) scalar_place $to;
	public private(set) scalar_place $from;
	public private(set) lowered_descriptor $provider;
	public string $descriptor {
		get => $this->provider->name;
	}
	public private(set) bool $destination_parameter;
	public private(set) bool $address_of_source;
	public private(set) ?string $storage;
	public private(set) ?physical_binding $binding;
	/** A projected delivery callback receives its companion element instead of a range count. */
	public private(set) ?string $delivery_element = null;
	/** A failed acquisition releases only the unpublished scratch allocation. */
	public private(set) bool $staged_result = false;
	/** Owned extension width for a normalized commit. Null for exchange and for non-commit operations. */
	public private(set) ?lowered_integer_width $commit_word;

	/** CONSTRUCTOR */
	/** Transfers carry the resolved effect. Scalar conversions retain their own checked operation. */
	public function __construct(element_action|physical_binding $action, scalar_place $to, scalar_place $from,
		lowered_descriptor|string $descriptor = 'd0', bool $destination_parameter = false, bool $address_of_source = false, ?string $storage = null,
		public private(set) ?string $member = null)
	{
		$this->binding = $action instanceof physical_binding ? $action : null;
		if ($action instanceof physical_binding) {
			$this->action = $action->primitive;
		} else {
			$this->action = $action;
			if (!in_array($action, [element_action::checked, element_action::flag, element_action::word, element_action::widen,
				element_action::truncate], true)) throw new \LogicException('Unbound element transfer');
		}
		$this->to = $to;
		$this->from = $from;
		$this->provider = lowered_descriptor::operand($descriptor);
		$this->commit_word = $this->binding?->operation === physical_operation::commit
			? Physical_Resolver::commit_word($to, $this->provider) : null;
		$this->destination_parameter = $destination_parameter;
		$this->address_of_source = $address_of_source;
		$this->storage = $storage;
	}

	/** METHODS */
	public function may_throw(): bool
	{
		return $this->binding?->may_throw ?? ($this->action === element_action::checked);
	}

	/** STATIC METHODS */
	/** Bind the operation after the caller has evaluated and selected both addresses. */
	public static function transfer(scalar_function $body, physical_operation $operation, scalar_place $to, scalar_place $from,
		lowered_descriptor|string $descriptor = 'd0', bool $destination_parameter = false, bool $address_of_source = false,
		?string $storage = null, bool $word = false, ?string $member = null): self
	{
		$provider = lowered_descriptor::operand($descriptor);
		$binding = Physical_Resolver::resolve($operation, physical_target::descriptor, $provider->name, word: $word);
		$step = new self($binding, $to, $from, $provider, $destination_parameter, $address_of_source, $storage, $member);
		if ($provider->role !== descriptor_role::parameter) {
			return $step;
		}
		$step->staged_result = ($step->action === element_action::copy) && isset($body->staged_storage[$to->name]);
		if (($body->signature->projections[$provider->name]->kind ?? null) === generic_projection::delivery)
		{
			if ($step->action !== element_action::copy) {
				throw new \LogicException('Unqualified projected delivery');
			}
			$step->delivery_element = $body->signature->companions[$provider->name]
				?? throw new \LogicException('Missing projected delivery element');
		}
		return $step;
	}
}

/**
 * Publish a fully acquired independent slot through the concrete descriptor.
 * Stage 3: consume the independently acquired slot only when committing to the live field.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::ASSIGNMENTS)]
#[Responsibilities(Responsibility::DESCRIPTORS, Responsibility::LIFETIME)]
#[MigrationPending('M07')]
final class lowered_field_commit implements lowered_operation
{
	/** PROPERTIES */
	public private(set) scalar_place $target;
	public private(set) scalar_place $source;
	public private(set) string $provider;
	public private(set) lowered_descriptor $binding;
	/** Owned extension width for a normalized commit. Null selects exchange and retirement. */
	public private(set) ?lowered_integer_width $commit_word;
	private bool $fallible;

	/** CONSTRUCTOR */
	/** The caller already owns an independent staged source. */
	public function __construct(scalar_place $target, scalar_place $source, lowered_descriptor $provider)
	{
		$this->binding = $provider;
		$binding = Physical_Resolver::resolve(physical_operation::commit, physical_target::descriptor, $provider->name);
		$this->target = $target;
		$this->source = $source;
		$this->provider = $binding->kind;
		$this->commit_word = Physical_Resolver::commit_word($target, $provider);
		$this->fallible = $binding->may_throw;
	}

	/** METHODS */
	public function may_throw(): bool
	{
		return $this->fallible;
	}
}

/**
 * Division uses the ordinary exceptional edge and two evaluated words.
 * Stage 3: share the checked division edge for quotient and remainder on evaluated words.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXPRESSIONS)]
#[Responsibilities(Responsibility::PHYSICAL_RESOLUTION, Responsibility::CONTROL_FLOW)]
#[MigrationPending('M06')]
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

/**
 * Pure bit operations on already materialized words.
 * Stage 3: reuse materialized words for the selected nonthrowing bit operation.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::PHYSICAL_RESOLUTION, Responsibility::REPRESENTATIONS)]
#[MigrationPending('M03')]
final class runtime_word_operation implements lowered_operation
{
	/** @param list<int|string> $args */
	public function __construct(public private(set) string $op, public private(set) array $args, public private(set) scalar_place $out)
	{
	}

	public function may_throw(): bool
	{
		return false;
	}
}

/**
 * Return one word from a live value through its prepared hash or presence provider.
 * Stage 3: route hash and presence reads through the bound provider while the slot is live.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::PROVIDERS, Responsibility::DESCRIPTORS)]
#[MigrationPending('M03')]
final class element_observation implements lowered_operation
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

/**
 * Compare two live physical operands through their common equality provider.
 * Stage 3: compare both live operands through the same qualified equality provider.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::PROVIDERS, Responsibility::DESCRIPTORS)]
#[MigrationPending('M03')]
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

/**
 * Deliver open values through the ordinary statement and cleanup paths.
 * Stage 3: share ordinary statement and cleanup paths when delivering open values.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::PHYSICAL_RESOLUTION, Responsibility::DESCRIPTORS, Responsibility::LIFETIME)]
#[MigrationPending('M03')]
trait Lowered_Elements
{
	use Lowered_Field_Places;

	/** Address parameters refer to independent caller snapshots or borrowed input storage. @param array<string,ast_function_declaration> $owners */
	public function element_body(ast_function_declaration $fn, array $owners = []): scalar_function
	{
		$this->shared_owners = $owners;
		$plan = $fn->shared_plan ?? $fn->generic_summary;
		$this->binders = record_projection::body_binders($fn, $plan->record) + ($plan->record?->temporaries ?? []);
		foreach ($plan->shapes as $slot => $_) $this->binders[$slot] = $fn->parameters[array_search($slot, $plan->inputs, true)]->type_def();
		$signature = $plan->ordinary_result !== null
			? Scalar_Lowering::signature($fn, $this->declarations, projected_inputs: $plan)
			: new scalar_signature($plan->name, Scalar_Lowering::input_views($plan), null, true, output: 'element');
		$signature->forward_element($plan);
		$signature->map_formals(count($fn->parameters));
		$this->body_projections = $signature->projections;
		return $this->body($fn, signature: $signature);
	}

	/** A shared body with a fixed result or no result can have no result binder. */
	private function result_binder(): ?type_definition
	{
		if ($this->lexical_result) return $this->lexical_result;
		$slot = $this->function->signature->shared->result;
		return $slot === null ? null : ($this->binders[$slot] ?? null);
	}

	/** Integer evidence belongs to this binder, even when another parameter also supplies arithmetic. */
	private function integer_element(type_definition $type): bool
	{
		$plan = $this->function->signature->shared;
		// A discharged carrier promises word transport only. Source operations still require their own constraints.
		$slot = $plan?->carriers ? array_search($type, $this->binders, true) : false;
		if ($slot !== false && isset($plan->carriers[$slot])) return true;
		return ($plan ? ($plan->record || $plan->whole || $type === $this->result_binder()) : $this->body_projections !== [])
			&& Physical_Storage::symbolic($type, $this->binders)?->integer();
	}

	/** Single-provider algorithms receive d0. A projected method keeps the declaration position. */
	private function element_descriptor(type_definition $type): string
	{
		$plan = $this->function->signature->shared;
		return !$plan || $plan->record || $plan->whole || $plan->callbacks ? $this->descriptor_for($type) : 'd0';
	}

	/** Caller-owned inputs stay borrowed until a written by-value parameter needs independent storage. */
	private function private_inputs(ast_function_declaration $fn, shared_generic_plan $plan): void
	{
		foreach ($fn->parameters as $i => $p) {
			if (!isset($plan->writes[$i])) continue;
			$id = spl_object_id($p);
			$descriptor = $this->element_descriptor($p->type_def());
			$copy = $this->function->place('element');
			$integer = Physical_Storage::symbolic($p->type_def(), $this->binders)?->integer() ?? false;
			$this->function->instructions[] = lowered_element::transfer($this->function, physical_operation::acquire,
				$copy, $this->locals[$id], $descriptor, word: $integer);
			$this->locals[$id] = $copy;
			if ($integer) continue;
			$this->function->forwarded_storage[$copy->name] = $descriptor;
			$this->guard_element($copy, $descriptor);
		}
	}

	/** @var array<int, string> Destination descriptors of lexical reference captures, by binding identity. */
	private array $capture_destinations = [];

	/** Locals and private copies have canonical storage. A reference keeps the caller's slot. */
	private function destination_provider(ast_local_binding $local): ?string
	{
		if (isset($this->capture_destinations[spl_object_id($local)])) return $this->capture_destinations[spl_object_id($local)];
		return $local instanceof ast_parameter_declaration && isset($this->function->signature->shared->destinations[$local->id]) ? "slot$local->id" : null;
	}

	/** Forward the actual write policy without reevaluating a named argument. */
	private function argument_destination(ast_call_expression $site, int $index /** uint32 */): string
	{
		$written = $site->written_index($index) ?? throw new \LogicException('Unbound destination input');
		$argument = $site->arguments[$written];
		$local = $argument instanceof ast_name_expression ? $argument->local_binding() : null;
		$source = $local ? $this->destination_provider($local) : null;
		return $source ?? $this->iteration_destination($local) ?? $this->element_descriptor($argument->type_def());
	}

	/** Forward a live caller slot through an arbitrary parameter permutation.
	 * @param list<string|lowered_descriptor|null> $providers @return list<string|lowered_descriptor|null> */
	private function forward_destinations(ast_call_expression $site, shared_generic_plan $plan, array $providers): array
	{
		foreach ($plan->destinations as $index => $_) $providers[] = $this->argument_destination($site, $index);
		return $providers;
	}

	/** A writable iteration binding retains its collection's physical width when forwarded. */
	private function iteration_destination(?ast_local_binding $local): ?string
	{
		if (!$local instanceof ast_writable_element) return null;
		$source = $local->parent->source_value;
		return native_index_layout::of($source->type_def()) === native_index_layout::table
			? 'entry_' . $this->table_policy($source) : $this->slot_stride($local->type_def());
	}

	/** Keep the selected destination and its provider together for the entire chain.
	 * Only the last write constructs the requested result. */
	private function element_mutation_result(scalar_place $result, ast_expression $expression): void
	{
		[, $first, $steps] = $this->mutation_chain($expression);
		if ($first instanceof ast_index_assignment) {
			$this->indexed_element_result($first, $steps, $result);
			return;
		}
		$commit = function (?ast_expression $leaf) use ($result, $first, $steps) {
			$write = $leaf ? $first->branches->operation($leaf) : $first;
			if ($write instanceof ast_field_assignment) {
				$tail = $leaf ? array_map(fn($step) => $step->branches?->operation($leaf) ?? $step, $steps) : $steps;
				$this->projected_member_store($write, $result, $tail);
				return;
			}
			$local = $leaf ? $leaf->local_binding() : $first->local_def();
			foreach ($steps as $step) {
				$this->replace_element($write, $local);
				$write = $step->branches?->operation($leaf) ?? $step;
			}
			$this->element_assignment_result($result, $write, $local);
		};
		if (isset($first->branches)) $this->visit_destination($first->selected, $commit);
		else $commit(null);
	}

	/** Each write owns its input before publication. A failing commit unwinds that
	 * input. An intermediate result expires before evaluating the next RHS.
	 * @param list<ast_statement> $writes
	 * @param \Closure(scalar_place):void $commit */
	private function commit_element_steps(array $writes /** list<ast_statement> */, type_definition $type,
		?scalar_place $result, \Closure $commit): void
	{
		$descriptor = $this->element_descriptor($type);
		foreach ($writes as $i => $write) {
			$escape = $i === array_key_last($writes) ? $result : null;
			$slot = $escape ?? $this->function->place('element');
			$this->scoped(function () use ($slot, $type, $write, $descriptor, $commit) {
				$this->element_construct($slot, $write->value, $type);
				$this->guard_element($slot, $descriptor);
				$commit($slot);
			}, $escape);
		}
	}

	/** Own the result before publishing the replacement. Retirement may reenter
	 * the caller and overwrite the same slot. A failed transfer unwinds the result. */
	private function element_assignment_result(scalar_place $result, ast_assignment_statement $write, ast_local_binding $local): void
	{
		$type = $local->type_def();
		$target = $this->locals[spl_object_id($local)];
		$descriptor = $this->element_descriptor($type);
		$destination = $this->destination_provider($local);
		$storage = $destination ?? $this->iteration_destination($local);
		$this->commit_element_steps([$write], $type, $result, function (scalar_place $result) use ($type, $target, $descriptor, $storage, $destination) {
			$source = $storage ? $this->slot_input($result, $type, $storage) : $result;
			$this->function->instructions[] = lowered_element::transfer($this->function, physical_operation::replace,
				$target, $source, $storage ?? $descriptor, $destination !== null);
		});
	}

	/** Named values have a live source. Acquire other expressions before committing the replacement. */
	private function replace_element(ast_assignment_statement $statement, ?ast_local_binding $local = null): void
	{
		$local ??= $statement->local_def();
		$type = $local->type_def();
		$target = $this->locals[spl_object_id($local)];
		$destination = $this->destination_provider($local);
		$storage = $destination ?? $this->iteration_destination($local);
		$provider = $storage ?? $this->element_descriptor($type);
		$value = $statement->value;
		if ($input = $this->integer_cast_source($value, $type)) {
			$this->checked_integer_store($type, $target, $this->value($input), $storage, $destination !== null);
			return;
		}
		if ($value instanceof ast_name_expression && $value->type_def() === $type) {
			$source = $this->reference($value);
			if ($storage) $source = $this->slot_input($source, $type, $storage);
			$this->function->instructions[] = lowered_element::transfer($this->function, physical_operation::replace, $target, $source, $provider, $destination !== null);
			return;
		}
		$temp = $this->function->place('element');
		$descriptor = $this->element_descriptor($type);
		$receiver_copy = $storage === null && $this->function->signature->shared?->record
			&& Physical_Storage::symbolic($type, $this->binders) !== null && $value->type_def() === $type
			&& $value instanceof ast_field_expression && $value->receiver instanceof ast_this_expression;
		$this->scoped(function () use ($value, $type, $target, $provider, $storage, $destination, $temp, $descriptor, $receiver_copy) {
			$this->function->forwarded_storage[$temp->name] = $descriptor;
			if ($value->projection === projected_delivery::whole_row) $this->function->begin_row($temp, $descriptor);
			$this->element_construct($temp, $value, $type);
			if ($receiver_copy) {
				// Transfer the checked copy into the local before leaving this scope.
				$this->guard_element($temp, $descriptor);
				$this->function->allow_scratch_reuse($temp);
			}
			if ($storage) $temp = $this->slot_input($temp, $type, $storage);
			$this->function->instructions[] = lowered_element::transfer($this->function, physical_operation::commit, $target, $temp, $provider, $destination !== null);
		}, $receiver_copy ? $temp : null);
	}

	/** Register a completed acquisition for normal and failure exits, preserving any private discard range. */
	private function guard_element(scalar_place $slot, lowered_descriptor|string $descriptor, ?string $range = null): void
	{
		$this->function->instructions[] = new lowered_cleanup_local(new lowered_descriptor_drop($descriptor, $range), $slot);
		++$this->next_guard;
	}

	/** Arm managed cleanup only after acquisition succeeds. */
	private function element_acquire(ast_expression $value, string $descriptor = 'd0', ?type_definition $target = null,
		bool $vector_slot = false, ?scalar_place &$staged_word = null, bool $forwarding = false, bool $staged_iteration = false,
		?scalar_place $slot = null): scalar_place
	{
		$slot ??= $this->function->place('element');
		$plan = $this->function->signature->shared;
		// The admitted callback ABI constructs a trivial scalar. Argument snapshots own their own guards.
		if ($plan?->callbacks && $value instanceof ast_call_expression && !$value->ordinary_dispatch() && $value->callable_binding()) {
			$this->element_construct($slot, $value);
			return $slot;
		}
		if ($plan && ($plan->whole || $plan->callbacks || $plan->vector_output)) $descriptor = $this->descriptor_for($value->type_def());
		// A vector-to-vector snapshot can stay in its retained representation until delivery.
		$retained = $vector_slot && $value instanceof ast_index_expression && $value->type_def() === $target
			&& native_index_layout::of($value->receiver->type_def()) === native_index_layout::dense;
		$construct = true;
		if ($retained) {
			$descriptor = $this->slot_stride($target);
		}
		elseif (!$plan || $plan->record) {
			$target ??= $value->type_def();
			$descriptor = $this->descriptor_for($target);
			if ($value->projection === projected_delivery::whole_row) {
				$this->function->begin_row($slot, $descriptor);
			}
		}
		elseif ($plan->whole || $plan->callbacks || ($descriptor === 'd0')) {
			$target ??= $plan->callbacks ? $value->type_def() : $this->result_binder();
		}
		else {
			$construct = false;
		}

		// Reserve before lowering the producer so a failed call can release its uninitialized backing.
		$trivial = (!$plan || $plan->record || $plan->callbacks || ($descriptor === 'd0'))
			&& $this->integer_element($target ?? $value->type_def());
		if (!$trivial)
		{
			if (!$retained) {
				$this->function->forwarded_storage[$slot->name] = $descriptor;
			}
			if (!$retained && $value->projection !== projected_delivery::whole_row && $plan?->record?->staged_snapshot($descriptor)) {
				$this->function->reserve_staged_storage($slot);
			}
			elseif ($plan?->frame->staged || $staged_iteration)
			{
				$named = ($value::class === ast_name_expression::class) || ($value::class === ast_call_expression::class);
				if ((($this->body_projections[$descriptor]->kind ?? null) !== generic_projection::element)
					|| (!$named && !($staged_iteration && ($value instanceof ast_collection_call)))) {
					throw new \LogicException('Unqualified shared scratch acquisition');
				}
				$this->function->reserve_staged_storage($slot);
			}
		}

		if ($retained) {
			$this->collection_access($value, $slot, $descriptor);
		}
		elseif ($construct) {
			$this->element_construct($slot, $value, $target);
		}
		else {
			$from = $this->reference($value);
			$this->function->instructions[] = lowered_element::transfer($this->function, physical_operation::acquire,
				$slot, $from, $descriptor, address_of_source: $from->type === 'i64');
		}
		if ($trivial) {
			return $slot;
		}
		// Forwarding a private argument is an acquisition, not a new source local.
		$range = null;
		if ($forwarding && $plan?->record && Physical_Storage::symbolic($target, $this->binders) !== null) {
			$range = $this->projection_name($target, generic_projection::buffer);
		}
		$this->guard_element($slot, $descriptor, $range);
		return $vector_slot && !$retained ? $this->slot_input($slot, $target, staged_word: $staged_word) : $slot;
	}

	/** Check the live prefix before taking the address for a copy or a prepared loop borrow. */
	private function checked_buffer_slot(scalar_place $base, int|string $index, type_definition $type, ?string $layout,
		string $guard = 'buffer_index'): scalar_place
	{
		$slot = $this->function->temporary_place('element');
		$this->function->instructions[] = new collection_leaf($guard, $base, $index, buffer: $layout);
		$this->function->instructions[] = new collection_leaf('slot', $base, $index, slot: $slot,
			stride: $this->slot_stride($type), buffer: $layout);
		return $slot;
	}

	/** Deliver into inactive storage and retain argument snapshots through the call. */
	private function element_construct(scalar_place $to, ast_expression $value, ?type_definition $target = null): void
	{
		$call = $value instanceof ast_call_expression;
		if ($call && $value->has_direct_signature()
			&& ($binding = $value->implementation()) instanceof generic_call_binding && ($adapter = $binding->adapter)) {
			if ($adapter->transport === adapter_transport::element) {
				$signature = new scalar_signature($adapter->name, ['view'], null, false, ['element'], 'element', synchronous_named_callback: true);
				$this->scoped(function () use ($value, $signature, $adapter, $to) {
					$input = $this->element_acquire($value->arguments[0], target: $value->type_def());
					$this->function->define(scalar_opcode::call, [$input], $signature, $to, $this->adapter_place($adapter));
				});
				return;
			}
			$defaults = $symbols = [];
			if (count($value->arguments) < $adapter->arity) {
				foreach ($binding->generic_family->declaration()->parameters as $slot => $parameter) {
					if ($value->written_index($slot) === null) Scalar_Lowering::constant_default($parameter, $slot, $defaults, $symbols);
				}
			}
			$signature = new scalar_signature($adapter->name, $adapter->inputs, null, false, $adapter->strings,
				defaults: $defaults, default_symbols: $symbols, synchronous_named_callback: true);
			$word = $this->bound_call($value, $signature, null, indirect: $this->adapter_place($adapter));
			// The ordinary call owns its failure edge. Only success activates the shared destination.
			$this->checked_integer_store($value->type_def(), $to, $word);
			return;
		}
		if ($target && operation_requirements::integer_carrier($value->type_def()) && $value->type_def()->operand_payload() === $target) {
			$this->checked_integer_store($target, $to, $this->payload_word($value));
			return;
		}
		if (($payload = operation_requirements::projected_payload($value->checked_result ?? $value->type_def())) && $target === $payload) {
			$from = $this->checked_record_payload($value);
			$this->function->instructions[] = lowered_element::transfer($this->function, physical_operation::acquire, $to, $from, $this->descriptor_for($payload));
			return;
		}
		if ($value instanceof ast_selection_expression) {
			$this->write_conditional($value, fn(ast_expression $arm) => $this->element_construct($to, $arm, $target));
			return;
		}
		if ($value instanceof ast_collection_literal && $value->record_call && Collection_Roles::mask($value->type_def())) {
			$source = $this->fresh_owner($value->type_def(), $value);
			$this->function->instructions[] = new lowered_owner_construct($to, $source, $value->type_def());
			return;
		}
		if ($value instanceof ast_binary_expression && $value->operator === binary_operator::coalesce
			&& ($payload = operation_requirements::projected_payload($value->left->type_def())) && $payload === $target) {
			$this->begin_flow();
			$operand = $this->evaluate_carrier($value->left);
			$this->short_selection($this->carrier_success($operand), function () use ($to, $operand, $payload) {
				$this->function->instructions[] = lowered_element::transfer($this->function, physical_operation::acquire,
					$to, $operand->slot->payload, $this->descriptor_for($payload));
			}, fn() => $this->element_construct($to, $value->right, $target));
			return;
		}
		if ($value instanceof ast_binary_expression && $value->operator === binary_operator::coalesce && $value->left instanceof ast_index_expression) {
			$this->element_lookup($to, $value);
			return;
		}
		if ($value instanceof ast_condition_assignment && !$value->operator && !$this->integer_element($value->type_def())) {
			$this->element_mutation_result($to, $value);
			return;
		}
		if (($value instanceof ast_probe_word) && ($value->op === '__runtime_sparse_read')) {
			$this->function->instructions[] = lowered_element::transfer($this->function, physical_operation::acquire, $to,
				$this->sparse_slot($value), $this->element_descriptor($value->type_def()));
			return;
		}
		if ($value instanceof ast_call_expression && !$value->ordinary_dispatch() && ($callback = $value->callable_binding())) {
			if (($this->locals[spl_object_id($callback)] ?? null) instanceof lowered_closure) {
				$this->scoped(fn() => $this->call($value, $to));
				return;
			}
			$this->scoped(function () use ($callback, $value, $to) {
				$arg = $value->arguments[0];
				$input = $callback->type_def()->input_mode(0) === passing_mode::value ? $this->element_acquire($arg) : $this->reference($arg);
				$this->function->instructions[] = new lowered_callback_invoke($this->locals[spl_object_id($callback)], $input, $to);
			});
		} elseif (self::buffer_read($value)) {
			$base = $this->reference($value->receiver);
			$policy = $value->receiver->type_def();
			$base->bind_policy($policy->wide, $policy->inline);
			$type = $value->type_def();
			$index = $this->value($value->arguments[0]);
			$layout = $this->buffer_layout($type, $policy->inline > 0);
			if (($this->body_projections[$layout]->kind ?? null) === generic_projection::inline_buffer) {
				$this->function->instructions[] = new collection_leaf('read_inline_buffer', $base, $index,
					output: $to, stride: $this->element_descriptor($type), buffer: $layout,
					staged_result: isset($this->function->staged_storage[$to->name]));
			} else {
				$slot = $this->checked_buffer_slot($base, $index, $type, $layout);
				$this->function->instructions[] = lowered_element::transfer($this->function, physical_operation::acquire, $to, $slot, $this->element_descriptor($type));
			}
		} elseif ($this->function->signature->shared?->vector_output && native_index_layout::of($value->type_def()) === native_index_layout::dense) {
			$this->function->instructions[] = new lowered_owner_construct($to, $this->reference($value));
		} elseif ($this->function->signature->shared?->record || $this->function->lexical_projections) {
			$this->construct_leaf($to, $value, $target);
		} elseif ($value instanceof ast_index_expression && $this->function->signature->shared?->collection) {
			$this->collection_access($value, $to);
		} elseif ($call) {
			$signature = $this->published_direct_signature($value);
			$this->scoped(fn() => $this->bound_call($value, $signature, $to));
		} elseif ($value instanceof ast_name_expression && ($this->function->signature->shared?->whole || $this->function->signature->shared?->callbacks)) {
			$this->function->instructions[] = lowered_element::transfer($this->function, physical_operation::acquire, $to, $this->reference($value),
				$this->descriptor_for($value->type_def()));
		} elseif ($value instanceof ast_name_expression && Physical_Storage::symbolic($value->type_def(), $this->binders) !== null) {
			$this->function->instructions[] = lowered_element::transfer($this->function, physical_operation::acquire, $to,
				$this->locals[spl_object_id($value->local_binding())], word: $this->integer_element($value->type_def()));
		} else {
			$target ??= $this->result_binder() ?? throw new \LogicException('Missing shared element target');
			$this->checked_element($to, $value, $target);
		}
	}

	/** Fuse a prepared canonical-to-binder cast with delivery to that same binder. */
	private function integer_cast_source(ast_expression $value, type_definition $target): ?ast_expression
	{
		return Generic_Policy::projected_locals() && Physical_Storage::symbolic($target, $this->binders)?->integer()
			&& $value instanceof ast_cast_expression && $value->type_def() === $target
			&& $value->conversion() === value_conversion::integer_checked && $value->operand->type_def()->signed_word_scalar()
			? $value->operand : null;
	}

	/** Direct delivery checks the destination once, including a cast to the same binder. */
	private function checked_element(scalar_place $to, ast_expression $value, type_definition $target): void
	{
		$input = $this->integer_cast_source($value, $target) ?? $value;
		$this->checked_integer_store($target, $to, $this->value($input));
	}

	/** The enclosing method can use arithmetic and equality on different binders. */
	private function compares_elements(ast_expression $e): bool
	{
		return ($this->function->signature->shared || $this->lexical_storage) && $e instanceof ast_binary_expression
			&& in_array(self::predicate($e->operator), ['eq', 'ne'], true)
			&& Physical_Storage::symbolic($e->left->type_def(), $this->binders) !== null;
	}

	/** Equality observes the field as stored, even when another read must check presence. */
	private function comparison_input(ast_expression $value): scalar_place
	{
		if (($value instanceof ast_probe_word) && $value->borrowed) {
			return $this->sparse_slot($value);
		}
		if ($value instanceof ast_name_expression) return $this->reference($value);
		if ($value instanceof ast_field_expression) {
			$slot = $this->copy_leaf($this->reference($value), $value->type_def());
			if ($value->receiver instanceof ast_this_expression) $this->function->allow_scratch_reuse($slot);
			return $slot;
		}
		return $this->element_acquire($value);
	}

	/** Acquire operands in source order and end temporary lifetimes before branching. */
	private function element_comparison(ast_binary_expression $site): string
	{
		$result = $this->function->place();
		$this->scoped(function () use ($site, $result) {
			$left = $this->comparison_input($site->left);
			$right = $this->comparison_input($site->right);
			$provider = ($this->function->signature->shared?->record ?? $this->lexical_storage) ? $this->equality_for($site->left->type_def()) : 'eq';
			$this->function->instructions[] = new element_comparison($left, $right, $result, $provider);
		});
		$word = $this->function->load($result);
		return self::predicate($site->operator) === 'eq' ? $word : $this->function->define(scalar_opcode::is_zero, [$word]);
	}

	/** Check a selected place before evaluating the RHS and commit only on success. */
	private function element_compound(ast_assignment_statement $site): void
	{
		$local = $site->local_def();
		$type = $local->type_def();
		$slot = $this->locals[spl_object_id($local)];
		$destination = $this->destination_provider($local);
		$storage = $destination ?? $this->iteration_destination($local);
		$this->integer_mutation($site, $slot, $type, $storage, $destination !== null);
	}

	/** Read before the RHS, commit once and preserve the requested prefix or postfix snapshot. */
	private function integer_mutation(ast_assignment_statement|ast_field_assignment|ast_update_statement $site, scalar_place $slot,
		type_definition $type, ?string $storage, bool $destination, ?string $member = null): int|string
	{
		$update = $site instanceof ast_update_statement;
		$fresh = null;
		if ($update || isset($site->operator)) {
			$old = $this->element_load($slot, $this->element_descriptor($type));
			$value = $update ? $this->numeric_update($site, $old, $type, $fresh) : $this->compound_word($site, $type, $old);
		} else $value = $this->word_operand($type, $site->value, $site->conversion());
		if ($member === null) $this->checked_integer_store($type, $slot, $value, $storage, $destination);
		else {
			// Increment and decrement already staged the result in the binder's width.
			if ($fresh === null) {
				$fresh = $this->function->place('element');
				$this->checked_integer_store($type, $fresh, $value);
			}
			$this->function->instructions[] = lowered_element::transfer($this->function, physical_operation::replace, $slot, $fresh,
				$this->element_descriptor($type), member: $member);
		}
		return $update && $site->postfix ? $old : $value;
	}

	/** A trivial operand remains reserved through nested construction and the consuming load. */
	private function element_word(ast_expression $value): string
	{
		$address = record_projection::word_address($value);
		$temporary = !$address && $this->function->signature->shared?->record && $this->integer_element($value->type_def())
			? $this->function->take_word_storage() : null;
		$source = $address ? $this->reference($value) : $this->element_acquire($value, slot: $temporary);
		$word = $this->element_load($source, $this->element_descriptor($value->type_def()));
		if ($temporary) $this->function->release_word_storage($temporary);
		return $word;
	}
}
