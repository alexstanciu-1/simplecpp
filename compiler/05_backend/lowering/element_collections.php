<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Fixed scalar results use the normalized call word even for narrow elements.
 * Stage 3: bind concrete and projected elements to the same checked access protocol.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::PROVIDERS, Responsibility::DESCRIPTORS, Responsibility::STORAGE)]
#[MigrationPending('M12')]
final class collection_word_result implements lowered_operation
{
	public function __construct(public private(set) int|string $word, public private(set) ?bool $present = null)
	{
	}

	public function may_throw(): bool
	{
		return false;
	}
}

/**
 * A single native entry point per physical table keeps key comparison inside the provider.
 * Stage 3: bind concrete and projected elements to the same checked access protocol.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::PROVIDERS, Responsibility::DESCRIPTORS, Responsibility::STORAGE)]
#[MigrationPending('M12')]
final class table_provider
{
	public const array OPS = ['count', 'empty', 'has', 'read', 'put', 'remove', 'limit', 'next', 'snapshot', 'lookup', 'checked_slot'];

	public function __construct(public private(set) string $kind, public private(set) ?string $row = null, public private(set) bool $bytes = false)
	{
	}

	public function name(): string
	{
		return $this->row === null ? $this->kind : $this->kind . '_' . $this->row;
	}

	public function application(): bool
	{
		return in_array($this->kind, ['hash_vector', 'hash_owner', 'hash_callable', 'hash_integer_owner', 'hash_optional_word', 'hash_string_optional_word', 'hash_record', 'hash_record_string'], true);
	}
}

/**
 * Owner places remain valid across argument evaluation. Load their headers only at execution.
 * Stage 3: bind concrete and projected elements to the same checked access protocol.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::PROVIDERS, Responsibility::DESCRIPTORS, Responsibility::STORAGE)]
#[MigrationPending('M12')]
final class lowered_buffer_range implements lowered_operation
{
	public function __construct(public private(set) scalar_place $destination, public private(set) int|string $at,
		public private(set) scalar_place $source, public private(set) int|string $start,
		public private(set) int|string $count, public private(set) ?string $layout, public private(set) int|string|null $minimum,
		public private(set) ?string $comparison = null)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/**
 * Prepared physical leaf. A selected address never survives a structural mutation.
 * Stage 3: bind concrete and projected elements to the same checked access protocol.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::PROVIDERS, Responsibility::DESCRIPTORS, Responsibility::STORAGE)]
#[MigrationPending('M12')]
final class collection_leaf implements lowered_operation
{
	/** PROPERTIES */
	/** A pure header operation needs no descriptor on a projected owner without inline slots. */
	public private(set) bool $omit_descriptor;
	/** An inline read may need to release private overflow storage on either failing callback. */
	public private(set) bool $staged_result;
	public private(set) ?scalar_place $window = null;
	public private(set) ?int $member /** uint32 */;

	/** CONSTRUCTOR */
	public function __construct(public private(set) string $op, public private(set) scalar_place $receiver,
		public private(set) int|string $index = 0, public private(set) ?scalar_place $key = null,
		public private(set) ?scalar_place $input = null, public private(set) ?scalar_place $output = null,
		public private(set) ?scalar_place $slot = null, public private(set) string $stride = 'd0',
		public private(set) ?string $policy = null, public private(set) ?scalar_place $word = null,
		public private(set) ?string $buffer = null, public private(set) ?string $delivery = null,
		?int $member /** uint32 */ = null, public private(set) bool $header_only = false, bool $staged_result = false)
	{
		$this->staged_result = $staged_result;
		$this->omit_descriptor = !$receiver->inline_slots && in_array($op,
			['group_masks', 'count', 'capacity', 'buffer_spare', 'buffer_index', 'buffer_map', 'buffer_list'], true);
		$this->member = $member;
	}

	/** METHODS */
	public function uses_buffer(): bool
	{
		return $this->header_only || $this->buffer !== null;
	}

	public function bind_window(scalar_place $index): void
	{
		$this->window = $index;
	}

	public function may_throw(): bool
	{
		return $this->window === null;
	}
}

/**
 * An equal-width input stays borrowed. A compact tag needs a full-width word for the retained slot.
 * Stage 3: bind concrete and projected elements to the same checked access protocol.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::PROVIDERS, Responsibility::DESCRIPTORS, Responsibility::STORAGE)]
#[MigrationPending('M12')]
final class lowered_slot_input implements lowered_operation
{
	public function __construct(public private(set) scalar_place $source, public private(set) scalar_place $word,
		public private(set) scalar_place $address, public private(set) string $value, public private(set) string $slot)
	{
	}

	public function may_throw(): bool
	{
		return false;
	}
}

/**
 * Keep all algorithm control flow and temporary lifetimes in the ordinary function.
 * Stage 3: bind concrete and projected elements to the same checked access protocol.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::PROVIDERS, Responsibility::DESCRIPTORS, Responsibility::STORAGE)]
#[MigrationPending('M12')]
trait Element_Collections
{
	private static function buffer_read(ast_expression $e): bool
	{
		return $e instanceof ast_call_expression && $e->runtime_binding()?->receiver_method
			&& $e->receiver?->type_def() instanceof buffer_type_definition && $e->runtime_binding()->name() === 'read_initialized';
	}

	/** Select the policy for the prepared table place, independent of the order of its type parameters. */
	private function table_policy(ast_expression $base): ?string
	{
		if (native_index_layout::of($base->type_def()) !== native_index_layout::table) return null;
		$projection = $this->function->signature->shared->record;
		if (!$projection) return 'table';
		return $projection->tables[$base instanceof ast_field_expression ? $base->field : $base->local_binding()->id]
			?? throw new \LogicException('Unbound table policy');
	}

	/** Concrete layouts live in static storage. Symbolic layouts travel with the call. */
	private function buffer_layout(type_definition $element, bool $inline = false): ?string
	{
		if (!Generic_Policy::compact_buffers()) return null;
		if ($this->function->signature->shared || $this->function->lexical_projections) {
			$kind = $inline && Generic_Policy::projected_locals() ? generic_projection::inline_buffer : generic_projection::buffer;
			$layout = $this->projection_name($element, $kind);
			if ($layout !== null) return $layout;
			if (Generic_Capabilities::symbolic($element)) throw new \LogicException("Unbound buffer layout $element->name");
		}
		// A fixed provider can identify a concrete element even when this body takes no layout parameter.
		return 'buffer_' . (Physical_Storage::compact_text_cell($element, $inline) ? 'shared' : compact_buffer::slot($element));
	}

	/** An inline buffer can have an independent slot-to-value transport. */
	private function buffer_codec(type_definition $element): string
	{
		return $this->projection_name($element, generic_projection::inline_codec)
			?? throw new \LogicException("Unbound inline buffer codec $element->name");
	}

	/** Vector slots can be wider than their standalone values, in particular integer enums. */
	private function slot_stride(type_definition $element): string
	{
		$plan = $this->function->signature->shared;
		if (!$plan && $this->function->lexical_projections) return $this->projection_name($element, generic_projection::stride)
			?? throw new \LogicException("Unbound lexical stride $element->name");
		if ($plan->record) return 'stride' . Physical_Storage::binding_position($element, $this->binders);
		return isset($plan->uses['stride']) && $plan->collection === generic_collection_projection::dense ? 'stride0' : 'd0';
	}

	/** The only differing slot representation admitted by preparation is an integral word. */
	private function slot_input(scalar_place $source, type_definition $element, ?string $destination = null, ?scalar_place &$staged_word = null): scalar_place
	{
		$value = $this->element_descriptor($element);
		$slot = $destination ?? $this->slot_stride($element);
		$integer = $element->signed_word_scalar()
			|| ($element instanceof generic_parameter_type && $element->promises(Generic_Capabilities::INTEGER));
		if ($slot === $value || (!$destination && $integer)) return $source;
		$address = $this->function->temporary_place('element');
		$staged_word = $this->function->place();
		$this->function->instructions[] = new lowered_slot_input($source, $staged_word, $address, $value, $slot);
		return $address;
	}

	/** A synchronous table lookup can borrow a stable key. Other keys need an owned temporary. */
	private function table_key(ast_expression $key): scalar_place
	{
		return $key->access->can_borrow(true) ? $this->reference($key) : $this->element_acquire($key);
	}

	/** A key hit selects a snapshot. Missing keys and absent payloads both take the lazy fallback. */
	private function element_lookup(scalar_place $out, ast_binary_expression $value): void
	{
		$this->begin_flow();
		$entry = $value->left;
		$lookup = prepared_map_lookup::immediate_for($value);
		if ($lookup) $position = $this->value($lookup->probe);
		else {
			$hit = $this->function->place();
			$this->function->instructions[] = new collection_leaf('lookup', $this->reference($entry->receiver),
				key: $this->table_key($entry->index), output: $out, slot: $hit, stride: $this->element_descriptor($entry->type_def()),
				policy: $this->table_policy($entry->receiver), word: $this->function->place());
			$position = $this->function->load($hit);
		}
		$missing = $this->label('missing');
		$done = $this->label('lookup_done');
		$found = $this->label('found');
		$provider = $this->function->signature->shared->record
			? $this->projection_name($value->type_def(), generic_projection::presence) : 'present0';
		$present = $this->function->place();
		$this->function->instructions[] = new lowered_branch('eq', $position, 0, $missing, $found);
		$this->function->instructions[] = $found;
		if ($lookup) {
			$id = spl_object_id($lookup->read->arguments[0]);
			$this->locals[$id] = $this->map_offset($position, null);
			$this->element_construct($out, $lookup->read);
			unset($this->locals[$id]);
		}
		// A key hit and a present payload are independent. An absent carrier is inert.
		$this->function->instructions[] = new element_observation($out, $present, $provider);
		$this->function->instructions[] = new lowered_branch('eq', $this->function->load($present), 0, $missing, $done);
		$this->function->instructions[] = $missing;
		$this->scoped(function () use ($out, $value, $present, $provider) {
			$this->element_construct($out, $value->right);
			// Homogeneous nullable values require a usable payload from the selected fallback.
			$this->function->instructions[] = new element_observation($out, $present, $provider);
			$this->function->define(scalar_opcode::coalesce_checked, [$this->function->load($present), 0]);
		});
		$this->jump($done);
		$this->function->instructions[] = $done;
	}

	/** Select each checked address before reading the final element. */
	private function collection_access(ast_index_expression $e, scalar_place $out, ?string $copy = null): void
	{
		if ($e->receiver instanceof ast_index_expression) {
			$row = $e->receiver;
			$base = $this->function->temporary_place('element');
			$this->function->instructions[] = new collection_leaf('row', $this->reference($row->receiver), $this->value($row->index), slot: $base);
		} else $base = $this->reference($e->receiver);
		if (($policy = $this->table_policy($e->receiver)) !== null) {
			$this->function->instructions[] = new collection_leaf('read', $base, key: $this->table_key($e->index),
				output: $out, stride: $this->element_descriptor($e->type_def()), policy: $policy, word: $this->function->place());
			return;
		}
		$slot = $this->function->temporary_place('element');
		$this->function->instructions[] = new collection_leaf('slot', $base, $this->value($e->index), slot: $slot,
			stride: $this->slot_stride($e->type_def()));
		$this->function->instructions[] = lowered_element::transfer($this->function, physical_operation::acquire, $out, $slot,
			$copy ?? $this->element_descriptor($e->type_def()));
	}

	/** Save the selector once and reacquire storage at each write. An intermediate
	 * snapshot expires before the following RHS. Only the last result escapes.
	 * @param list<ast_assignment_statement> $steps */
	private function indexed_element_result(ast_index_assignment $first, array $steps /** list<ast_assignment_statement> */,
		scalar_place $result): void
	{
		$call = $first->collection_call;
		$base = $call ? null : $this->reference($first->receiver);
		$policy = $call ? null : $this->table_policy($first->receiver);
		$element = $first->value->type_def();
		if ($call) {
			if (Physical_Storage::direct_field_word($first->index->type_def())) {
				$key = $this->function->place();
				$this->function->store($key, $this->value($first->index));
			} else $key = $this->element_acquire($first->index, forwarding: true);
		} else $key = $policy ? $this->reference($first->index) : $this->value($first->index);
		$this->commit_element_steps([$first, ...$steps], $element, $result, function (scalar_place $slot) use ($element, $call, $base, $policy, $key) {
			if ($call) {
				$this->forward_places($call, [], null, saved: [$key, $slot]);
				return;
			}
			$input = $this->slot_input($slot, $element, $policy ? 'entry_' . $policy : null);
			if ($policy) $this->function->instructions[] = new collection_leaf('put', $base, key: $key, input: $input, policy: $policy);
			else $this->replace_element_slot($base, $key, $element, $input);
		});
	}

	/** Capture a key or index before evaluating the input. Acquire any aliased source before growth. */
	private function element_store(ast_index_assignment|ast_append_statement $s): void
	{
		$base = $this->reference($s->receiver);
		$policy = $this->table_policy($s->receiver);
		$hash = $policy !== null;
		$key = $hash ? $this->reference($s->index) : null;
		$index = !$hash && $s instanceof ast_index_assignment ? $this->value($s->index) : 0;
		$element = $s->receiver->type_def()->write_type();
		$input = $s->value instanceof ast_name_expression && $s->value->type_def() === $element
			? $this->reference($s->value) : null;
		// Only the private widened word survives growth unconditionally. The other arm can borrow the vector.
		$staged_word = null;
		if ($input && !$hash) $input = $this->slot_input($input, $element, staged_word: $staged_word);
		$input ??= $this->element_acquire($s->value, target: $element, vector_slot: !$hash, staged_word: $staged_word);
		if ($hash) $input = $this->slot_input($input, $element, 'entry_' . $policy);
		if ($hash || $s instanceof ast_append_statement) {
			$this->function->instructions[] = new collection_leaf($hash ? 'put' : 'append', $base, $index, $key, $input,
				policy: $policy, word: $staged_word);
			return;
		}
		$this->replace_element_slot($base, $index, $element, $input);
	}

	/** Selection and replacement share the physical stride of the same stored element. */
	private function replace_element_slot(scalar_place $base, int|string $index, type_definition $element, scalar_place $input): void
	{
		$stride = $this->slot_stride($element);
		$slot = $this->function->temporary_place('element');
		$this->function->instructions[] = new collection_leaf('slot', $base, $index, slot: $slot, stride: $stride);
		$this->function->instructions[] = lowered_element::transfer($this->function, physical_operation::replace, $slot, $input, $stride);
	}

	/** Observe a weak slot without acquiring a strong owner. */
	private function weak_buffer_alive(scalar_place $buffer, int|string $index, type_definition $element): string
	{
		$out = $this->function->place();
		$this->function->instructions[] = new collection_leaf('weak_alive', $buffer, $index, output: $out,
			buffer: $this->buffer_layout($element));
		return $this->function->load($out);
	}

	/** A reduced provider publishes independent permissions for physical element slots. */
	private function require_buffer_element(buffer_type_definition $type, ast_node $site): void
	{
		// The concrete descriptor publisher owns the leaf service for an open element.
		if ($this->function->signature->shared && Generic_Capabilities::symbolic($type->element_type)) return;
		if ($this->requirements?->provides('dense-element-contracts')) {
			while ($type->element_type instanceof buffer_type_definition
				&& compact_buffer::dense_child(compact_buffer::slot($type->element_type)) !== null) {
				$this->requirements->require_at('composed-elements', $site);
				$type = $type->element_type;
			}
			$slot = compact_buffer::slot($type->element_type);
			if ($this->requirements->provides('composed-elements')) {
				if ($type->element_type instanceof record_type_definition) {
					$this->declarations->layout($type->element_type, $this->function, true);
				} elseif ($type->element_type instanceof nullable_record_type_definition || lowered_layout::carrier_layout_name($slot)) {
					$this->sequence_type($type);
				}
			}
			$this->requirements->require_at(isset($this->function->layouts[$slot]) ? 'composed-elements' : "buffer-element:$slot", $site);
		}
	}

	/** Evaluate once in source order. The physical receiver can be an ordinary place or a projected address. */
	private function buffer_operation(ast_call_expression $call, ?scalar_place $destination): int|string|scalar_place
	{
		$binding = $call->runtime_binding();
		$operation = $binding->name();
		$shared = $this->function->signature->shared?->collection !== null && !$call->receiver->ordinary_storage();
		$base = $shared ? $this->reference($call->receiver) : $this->sequence_source($call->receiver);
		$type = $call->receiver->type_def();
		$element = $type->element_type;
		$compact_text = Physical_Storage::compact_nullable_text($type);
		$this->require_buffer_element($type, $call);
		$base->bind_policy($type->wide, $type->inline);
		// Header observations do not demand an element projection for a heap-only owner.
		if (!$type->inline && $this->function->signature->shared && Generic_Policy::compact_buffers()
			&& in_array($operation, ['initialized_count', 'capacity'], true)) {
			$out = $this->function->place();
			$op = $operation === 'initialized_count' ? 'count' : 'capacity';
			$this->function->instructions[] = new collection_leaf($op, $base, output: $out, header_only: true);
			return $this->function->load($out);
		}
		$compare = $operation === 'compare_range';
		if ($compare) {
			// A byte range has a fixed stride even inside a shared generic caller.
			$slot = compact_buffer::slot($element);
			if ($slot !== 'u8') throw new \LogicException('Invalid byte range layout');
			$layout = Generic_Policy::compact_buffers() ? 'buffer_' . $slot : null;
		} else $layout = $this->buffer_layout($element, $type->inline > 0);
		$append = $operation === 'construct_next';
		$index = $call->arguments && !$append ? $this->word_operand($binding->parameters[1], $call->arguments[0], $call->conversion(1)) : 0;
		if ($compare || $operation === 'copy_from' || $operation === 'grow_and_copy_from') {
			$this->requirements?->need('buffer-ranges');
			$i = 1;
			$minimum = null;
			if ($operation === 'grow_and_copy_from') {
				$minimum = $index;
				$index = $this->word_operand($binding->parameters[$i + 1], $call->arguments[$i], $call->conversion($i + 1));
				++$i;
			}
			$peer = $call->arguments[$i];
			$source = $shared ? $this->reference($peer) : $this->sequence_source($peer);
			// The prepared range signature requires both operands to have the same buffer policy.
			if ($shared) $source->bind_policy($type->wide, $type->inline);
			$start = $this->word_operand($binding->parameters[$i + 2], $call->arguments[$i + 1], $call->conversion($i + 2));
			$count = $this->word_operand($binding->parameters[$i + 3], $call->arguments[$i + 2], $call->conversion($i + 3));
			$result = $compare ? $this->function->fresh_word() : null;
			$this->function->instructions[] = new lowered_buffer_range($base, $index, $source, $start, $count, $layout, $minimum, $result);
			return $result === null ? 0 : $this->function->define(scalar_opcode::sign, [$result, 0]);
		}
		if ($append || $operation === 'replace_initialized' || $operation === 'construct_repeated') {
			$i = $append ? 0 : 1;
			$rhs = $call->arguments[$i];
			$input = !$shared ? $this->physical_input($element, $rhs, $call->conversion($i + 1))
				: ($rhs instanceof ast_name_expression ? $this->slot_input($this->reference($rhs), $element)
					: $this->element_acquire($rhs, target: $element, vector_slot: true));
			if ($operation === 'construct_repeated') {
				$this->function->instructions[] = new collection_leaf('construct_repeated', $base, $index, input: $input, buffer: $layout);
				return 0;
			}
			if ($compact_text) {
				$this->function->instructions[] = new collection_leaf($append ? 'append_compact_text' : 'replace_compact_text',
					$base, $index, input: $input, buffer: $layout);
				return 0;
			}
			// Positive-N append checks the active alternative and publishes in the same operation.
			if (!$append || !$type->inline) $this->function->instructions[] = new collection_leaf($append ? 'buffer_spare' : 'buffer_index', $base, $index, buffer: $layout);
			if ($layout !== null) {
				$delivery = $shared && $call->parent instanceof ast_call_statement ? $call->parent->private_delivery : null;
				$this->function->instructions[] = new collection_leaf($append ? 'append' : 'replace', $base, $index,
					input: $input, delivery: $delivery, buffer: $layout);
			} elseif (!$shared) $this->sequence_op($append ? sequence_action::append : sequence_action::set, $type, $base, $input, $index);
			elseif ($append) $this->function->instructions[] = new collection_leaf('append', $base, input: $input, buffer: $layout);
			else $this->replace_element_slot($base, $index, $element, $input);
			return 0;
		}
		if ($operation === 'read_initialized') {
			$this->function->instructions[] = new collection_leaf('buffer_index', $base, $index, buffer: $layout);
			if ($compact_text) {
				$out = $destination ?? $this->native_value_slot('nullable_string');
				$this->function->instructions[] = new collection_leaf('read_compact_text', $base, $index, output: $out,
					slot: $this->function->place('nullable_string'), buffer: $layout);
				return $out;
			}
			if (!$shared && $element instanceof native_snapshot_value && $destination) {
				$slot = $this->function->temporary_place($destination->type);
				$this->sequence_op(sequence_action::select, $type, $base, $slot, $index);
				$this->function->instructions[] = new lowered_field_lifetime($destination, physical_operation::acquire, $slot, standalone: true);
				return $destination;
			}
			if ($shared && $element->signed_word_scalar()) {
				$slot = $this->function->temporary_place('element');
				$this->function->instructions[] = new collection_leaf('slot', $base, $index, slot: $slot, buffer: $layout);
				$out = $destination ?? $this->function->place();
				$this->function->instructions[] = new lowered_element(element_action::word, $out, $slot);
				return $destination ?? $this->function->load($out);
			}
			$out = $destination ?? $this->function->place($this->sequence_type($type));
			$this->publish_sequence_element($type, $base, $index, $out);
			return $destination ?? $this->function->load($out);
		}
		if ($operation === 'reset' && $layout === null) {
			$this->function->instructions[] = new collection_leaf('clear', $base);
			$this->function->instructions[] = new collection_leaf('compact', $base);
			return 0;
		}
		if ($operation === 'erase' && $layout === null) {
			$this->function->instructions[] = new collection_leaf('buffer_index', $base, $index);
			$this->function->instructions[] = new collection_leaf('remove', $base, $index, output: $this->function->place());
			return 0;
		}
		if ($operation === 'grow_to' || $operation === 'compact') $this->function->instructions[] = new collection_leaf('buffer_capacity', $base, $index, buffer: $layout);
		$op = match ($operation) {
			'initialized_count' => 'count', 'grow_to' => 'reserve', default => $operation,
		};
		$out = $call->type_def()->return_behavior() === return_behavior::no_value ? null : $this->function->place();
		$this->function->instructions[] = new collection_leaf($op, $base, $index, output: $out, buffer: $layout);
		return $out ? $this->function->load($out) : 0;
	}

	/** Count and presence do not acquire a copy of the value. */
	private function collection_operation(ast_call_expression $call): int|string
	{
		$base = $call->receiver ?? $call->arguments[0];
		$args = $call->receiver ? $call->arguments : [];
		$receiver = $this->reference($base);
		$policy = $this->table_policy($base);
		$key = $args && $policy !== null ? $this->reference($args[0]) : null;
		$index = $args && !$key ? $this->value($args[0]) : 0;
		$input = isset($args[1]) ? $this->element_acquire($args[1], target: $args[1]->type_def(), vector_slot: true) : null;
		$out = $call->type_def()->return_behavior() === return_behavior::no_value ? null : $this->function->place();
		$this->function->instructions[] = new collection_leaf($call->name, $receiver, $index, $key, $input, $out,
			stride: $input ? $this->slot_stride($args[1]->type_def()) : 'd0', policy: $policy);
		return $out ? $this->function->load($out) : 0;
	}

	/** Advance against a fixed limit. A value binding snapshots its slot before the body runs. */
	private function element_loop(ast_foreach_statement $s): void
	{
		$this->begin_flow();
		$base = $this->reference($s->source_value);
		$policy = $this->table_policy($s->source_value);
		$hash = $policy !== null;
		$position = $this->function->place();
		$limit = $this->function->place();
		$this->function->store($position, 0);
		$this->function->instructions[] = new collection_leaf($hash ? 'limit' : 'count', $base, output: $limit, policy: $policy);
		$id = spl_object_id($s);
		$test = $this->continues[$id] = $this->label('advance');
		$body = $this->label('item');
		$end = $this->breaks[$id] = $this->label('exhausted');
		$this->function->instructions[] = $test;
		$index = $this->function->load($position);
		$bound = $this->function->load($limit);
		$slot = $this->function->temporary_place('element');
		$ready = $this->function->place();
		$key = $hash && $s->key && $this->function->signature->shared->key_snapshot ? $this->function->place('element') : null;
		$snapshot = $hash && !$key && $s->mode !== iteration_delivery::borrowed_write ? $this->function->place('element') : null;
		$this->function->instructions[] = new collection_leaf($snapshot ? 'snapshot' : 'next', $base, $bound, $position, $key,
			output: $ready, slot: $snapshot ?? $slot, stride: $hash ? 'd0' : $this->slot_stride($s->value->type_def()), policy: $policy);
		$this->function->instructions[] = new lowered_branch('ne', $this->function->load($ready), 0, $body, $end);
		$this->function->instructions[] = $body;
		$this->scoped(function () use ($s, $slot, $index, $hash, $snapshot, $key) {
			if ($key) {
				$this->locals[spl_object_id($s->key)] = $key;
				$this->function->instructions[] = new lowered_cleanup_local(new lowered_descriptor_drop($this->function->signature->shared->record ? $this->descriptor_for($s->key->type_def()) : 'd1'), $key);
				++$this->next_guard;
			}
			if (!$hash && $s->key !== null) $this->initialize($s->key, $index);
			$item = $slot;
			if ($s->mode !== iteration_delivery::borrowed_write) {
				$item = $snapshot ?? $this->function->place('element');
				$provider = $this->element_descriptor($s->value->type_def());
				if (!$snapshot) $this->function->instructions[] = lowered_element::transfer($this->function, physical_operation::acquire, $item, $slot, $provider);
				$this->function->instructions[] = new lowered_cleanup_local(new lowered_descriptor_drop($provider), $item);
				++$this->next_guard;
			}
			$this->locals[spl_object_id($s->value)] = $item;
			$this->block_statements($s->body);
		});
		$this->jump($test);
		$this->function->instructions[] = $end;
		unset($this->breaks[$id], $this->continues[$id]);
	}
}
