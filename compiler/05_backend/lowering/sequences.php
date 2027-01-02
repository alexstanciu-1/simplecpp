<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Static projection of the same physical slot used by a dense sequence.
 * Stage 3: preserve bounds and initialization order for direct and projected sequences.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::CONSTRUCTION)]
#[MigrationPending('M12')]
final class compact_buffer
{
	/** PROPERTIES */
	public private(set) string $element;
	public private(set) bool $sparse;

	/** CONSTRUCTOR */
	public function __construct(string $element, bool $sparse = false)
	{
		$this->element = $element;
		$this->sparse = $sparse;
	}

	/** STATIC METHODS */
	/** The owner key includes counter policy. The range provider depends on T alone. */
	public static function owner(buffer_type_definition $type, ?string $element = null): string
	{
		$element = Physical_Storage::compact_nullable_text($type) ? 'shared' : ($element ?? self::slot($type->element_type));
		$prefix = $type->wide ? 'wide_' : '';
		if (!$type->inline) return $prefix . $element;
		$size = $type->storage_bound();
		if (!$size || $size > Generic_Capabilities::INLINE_OWNER_BYTES) throw new \LogicException('Unqualified inline buffer owner');
		return $prefix . "in{$type->inline}x{$size}_$element";
	}

	public static function wide(?string $owner): bool
	{
		return $owner !== null && sequence_header::owner($owner) === sequence_header::wide;
	}

	/** A dense map owns each published value in insertion order. Its scratch
	 * copies and element storage retain the ordinary physical representation.
	 */
	public static function forward_values(record_type_definition $record): ?ast_instance_field
	{
		if (!(Collection_Roles::mask($record) & Generic_Capabilities::MAP)) return null;
		$values = $record->collection_projection($record->declaration->root()->type_availability)['values'] ?? null;
		if ($values === null) return null;
		$field = $record->declaration->fields[$values];
		$type = $field->type_def()->element_type;
		if ($type instanceof nullable_record_type_definition) $type = $type->payload_type;
		if (!$type instanceof record_type_definition || !($type->storage_facts() & Value_Storage::AUTHORED_DROP_MASK)) return null;
		return Element_Provider::composed_record($type) ? $field : null;
	}

	public static function child(string $owner): string
	{
		$key = self::provider($owner);
		return lowered_descriptor::forward_slot($key) ?? $key;
	}

	public static function provider(string $owner): string
	{
		$key = self::wide($owner) ? substr($owner, 5) : $owner;
		return str_starts_with($key, 'in') ? substr($key, strpos($key, '_') + 1) : $key;
	}

	public static function extent(string $owner): int
	{
		$key = self::wide($owner) ? substr($owner, 5) : $owner;
		return str_starts_with($key, 'in') ? (int)substr($key, 2) : 0;
	}

	public static function bytes(string $owner): int
	{
		return self::extent($owner) ? (int)substr($owner, strpos($owner, 'x') + 1) : sequence_header::owner($owner)->size();
	}

	public static function slot(type_definition $type): string
	{
		return Scalar_Function_Lowering::dense_slot($type->buffer_type())
			?? throw new \LogicException("Missing physical provider for $type->name");
	}

	/** Recover the complete owner policy before selecting its element provider. */
	public static function nested_owner(string $slot): ?string
	{
		return str_starts_with($slot, 'compact_') ? substr($slot, 8) : null;
	}

	public static function dense_child(string $slot): ?string
	{
		$key = self::nested_owner($slot);
		return $key === null ? null : self::child($key);
	}

	/** Only a header without inline storage and with 32-bit counters uses erased dense field operations. */
	public static function erased_owner(string $key): bool
	{
		return !self::wide($key) && !self::extent($key);
	}

	public static function trivial(string $slot): bool
	{
		return in_array($slot, lowered_layout::DIRECT_WORDS, true);
	}
}

/**
 * Inline record and nested-vector storage operations. An indexed selection checks bounds and optionally designates the slot.
 * Stage 3: preserve bounds and initialization order for direct and projected sequences.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::CONSTRUCTION)]
#[MigrationPending('M12')]
enum sequence_action: string
{
	case initialize = 'init';
	case copy = 'copy';
	case clear = 'clear';
	case select = 'slot';
	case append = 'append';
	case reserve = 'reserve';
	case compact = 'compact';
	case resize = 'resize';
	case set = 'set';
}

/**
 * Assignment between initialized sequences with the same element layout.
 * Stage 3: preserve bounds and initialization order for direct and projected sequences.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::CONSTRUCTION)]
#[MigrationPending('M12')]
enum sequence_assignment: string
{
	case copy = 'copy_assign';
	case move = 'move_assign';
}

/**
 * Copy builds an independent buffer before replacing the destination. A failed copy preserves both values.
 * Move transfers the buffer, releases the old destination, and leaves the source valid for cleanup.
 * Stage 3: preserve bounds and initialization order for direct and projected sequences.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::CONSTRUCTION)]
#[MigrationPending('M12')]
final readonly class lowered_sequence_assignment implements lowered_operation
{
	public function __construct(public sequence_assignment $mode, public string $element,
		public scalar_place $destination, public scalar_place $source)
	{
	}

	public function may_throw(): bool
	{
		return $this->mode === sequence_assignment::copy;
	}
}

/**
 * The item layout determines the lifetime operation for each typed slot.
 * Stage 3: preserve bounds and initialization order for direct and projected sequences.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::CONSTRUCTION)]
#[MigrationPending('M12')]
final readonly class lowered_sequence_op implements lowered_operation
{
	public function __construct(public sequence_action $action, public string $element, public ?lowered_destructor $drop,
		public scalar_place $container, public ?scalar_place $item = null, public int|string $index = 0, public bool $managed_element = false,
		public bool $checked_slot = false)
	{
	}

	public function may_throw(): bool
	{
		return !in_array($this->action, [sequence_action::initialize, sequence_action::clear], true);
	}
}

/**
 * Construct a proven scalar record at the end of a sequence. Growth can throw before publication.
 * Stage 3: preserve bounds and initialization order for direct and projected sequences.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::CONSTRUCTION)]
#[MigrationPending('M12')]
final readonly class lowered_destination_append implements lowered_operation
{
	public scalar_place $container;
	public string $element;
	/** @var list<int|string> */
	public array $fields;

	/** @param list<int|string> $fields */
	public function __construct(scalar_place $container, string $element, array $fields)
	{
		$this->container = $container;
		$this->element = $element;
		$this->fields = $fields;
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/**
 * Lower checked selections and independent copies at application vector boundaries.
 * Stage 3: preserve bounds and initialization order for direct and projected sequences.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::CONSTRUCTION)]
#[MigrationPending('M12')]
trait Lowered_Sequences
{
	/** @param list<ast_field_assignment> $writes Writes in the prepared record's field order. */
	private function destination_append(ast_append_statement $append, array $writes): void
	{
		$base = $this->collection_place($append->receiver);
		$element = $this->sequence_type($append->receiver->type_def());
		$fields = [];
		foreach ($writes as $write) $fields[] = $this->value($write->value);
		$this->function->instructions[] = new lowered_destination_append($base, $element, $fields);
	}

	public static function nested_sequence(type_definition $type): bool
	{
		return $type instanceof dense_storage_type && !self::published_text_collection($type)
			&& self::sequence_collection_element($type->element_type) !== null;
	}

	/** Derive nested storage from the resolved child collection contract. */
	public static function sequence_collection_element(type_definition $element): ?string
	{
		if ($element instanceof buffer_type_definition) return 'sequence';
		if ($element instanceof vector_type_definition) {
			$kind = vector_storage_kind::of($element);
			if ($kind === null) return null;
			if ($kind !== vector_storage_kind::sequence) return $kind->value;
			return self::sequence_slot_kind($element->element_type) !== null ? 'sequence' : null;
		}
		if (self::native_integer_hash($element) === builtin_drop::hash_string) return 'hash_string';
		if ($element instanceof hash_type_definition) {
			if (self::string_hash($element)) return self::native_value_name($element);
			$kind = self::application_hash_field($element);
			if (in_array($kind, ['hash_callable', 'hash_nested_string', 'hash_nested_integer'], true)) return $kind;
		}
		return null;
	}

	/** Integer sequence layouts shared by local, parameter and field storage. */
	public static function sequence_word_kind(type_definition $element): ?string
	{
		if ($element instanceof enum_type_definition) {
			$backing = $element->backing();
			if ($backing->signed_word_scalar() || $backing->scalar_kind() === value_kind::string) return 'i64';
			if (Lowered_Declarations::integer_layout_kind($backing) === 'u8') return 'u8';
			$element = $backing;
		}
		if (!Lowered_Declarations::narrow_integer($element)) return null;
		return Lowered_Declarations::integer_layout_kind($element);
	}

	/** Resolve a closed sequence slot without materializing its record layout in the current function. */
	public static function sequence_slot_kind(type_definition $element): ?string
	{
		$kind = self::sequence_word_kind($element) ?? self::optional_collection_element($element)
			?? Lowered_Declarations::sequence_handle($element)?->value ?? self::sequence_collection_element($element);
		if ($kind !== null) return $kind;
		if ($element instanceof record_type_definition && (Lowered_Declarations::scalar_value_record($element)
			|| Lowered_Declarations::vector_value_record($element) || lowered_stored_value::from($element) !== null))
			return 'r_' . Lowered_Declarations::symbol($element->name);
		return null;
	}

	/** Buffers use the exact scalar width, independently of native vector publication. */
	public static function dense_slot(dense_storage_type $type): ?string
	{
		$element = $type->element_type;
		if ($type instanceof buffer_type_definition) {
			if ($slot = Element_Provider::managed_slot($element)) return $slot;
			if (Generic_Policy::compact_buffers()) {
				if ($element instanceof native_snapshot_value) return self::native_value_name($element);
				if ($element instanceof buffer_type_definition) return 'compact_' . compact_buffer::owner($element);
				if ($element instanceof nullable_record_type_definition) return Lowered_Declarations::optional_record_name($element);
			}
			if (Element_Provider::composed_record($element)) return 'r_' . Lowered_Declarations::symbol($element->name);
			if ($kind = self::dense_scalar_slot($element)) return $kind;
		}
		return self::sequence_slot_kind($element);
	}

	/** Dense scalar elements retain their physical widths even when a call widens the value. */
	public static function dense_scalar_slot(type_definition $element): ?string
	{
		return self::vector_word($element) ?? Lowered_Declarations::integer_layout_kind($element)
			?? Lowered_Declarations::owned_text_storage($element);
	}

	/** Keep the extra borrowed record forms separate from owned result eligibility. */
	public static function vector_parameter(dense_storage_type $type, passing_mode $mode, bool $async): ?vector_storage_kind
	{
		$kind = vector_storage_kind::of($type);
		if ($kind !== vector_storage_kind::sequence) return $async && $kind?->scalar_wrapper() ? null : $kind;
		$element = $type->element_type;
		if (!$async && self::dense_slot($type) !== null) return $kind;
		if ($async && (self::sequence_word_kind($element) !== null || self::nested_sequence($type)
			|| Lowered_Declarations::sequence_handle($element) !== null || Lowered_Declarations::vector_value_record($element))) return $kind;
		$extra = self::native_integer_hash($element) === builtin_drop::hash_string || self::owner_hash_kind($element) === builtin_drop::hash_callable
			|| Lowered_Declarations::scalar_value_record($element, element_drop: !$async)
			|| ($mode !== passing_mode::value && $element instanceof record_type_definition
				&& $element->declaration->kind === record_kind::structure && Lowered_Declarations::word_and_string_fields($element));
		return $extra ? $kind : null;
	}

	/** Identify the storage contract for the resolved vector element. */
	private function sequence_type(dense_storage_type $type): string
	{
		$element = $type->element_type;
		if ($element instanceof nullable_record_type_definition) {
			$layout = $this->optional_record_layout($element, $element->payload_type->declaration);
			if ($type instanceof buffer_type_definition) $layout->require_range($this->function->layouts, type: $element);
			return $layout->name;
		}
		if ($element instanceof buffer_type_definition && Generic_Policy::compact_buffers()) $this->sequence_type($element);
		if (!$element instanceof record_type_definition && ($kind = self::dense_slot($type)) !== null) {
			if (lowered_layout::carrier_layout_name($kind)) $this->carrier_layout($kind);
			return $kind;
		}
		if (self::integer_vector_hash($element)) return 'hash_vector';
		if ($element instanceof vector_type_definition) return 'sequence';
		if (!$element instanceof record_type_definition) throw new \RuntimeException("Unsupported vector element: $element->name");
		$layout = $this->declarations->layout($element, $this->function, true);
		if ($type instanceof buffer_type_definition) {
			$layout->require_range($this->function->layouts, type: $element);
			if ($layout->composed_range) return $layout->name;
		}
		$compact = $type instanceof buffer_type_definition && Generic_Policy::compact_buffers();
		if ($layout->stored_value === null && $layout->fields
			&& !$layout->scalar_fields_only($this->function->layouts, allow_empty: $compact)
			&& !Lowered_Declarations::vector_value_record($element)) Scalar_Lowering::unsupported($element->declaration);
		return $layout->name;
	}

	/** Record a sequence operation with its concrete element contract. */
	private function sequence_op(sequence_action $action, dense_storage_type $type, scalar_place $container,
		?scalar_place $item = null, int|string $index = 0): void
	{
		if ($type instanceof buffer_type_definition && Generic_Policy::compact_buffers()) {
			// A field may refine retirement order while projecting the same physical element.
			$bound = $container->buffer;
			$owner = compact_buffer::owner($type);
			if ($bound !== 'forward_' . $owner) $container->bind_buffer($owner);
			if ($action === sequence_action::select && $type->element_type instanceof buffer_type_definition) {
				$item->bind_buffer(compact_buffer::owner($type->element_type));
			}
		}
		$element = $this->sequence_type($type);
		$drop = $type->element_type instanceof record_type_definition ? ($this->declarations->destructors[$type->element_type->declaration->name()] ?? null) : null;
		if ($drop !== null) $this->function->destructors[$element] = $drop;
		if ($drop !== null && $this->function->layouts[$element]->stored_value === null && in_array($action, [sequence_action::append, sequence_action::set], true)) {
			$argument = $this->function->place($element);
			$this->function->store($argument, $this->function->load($item));
			$item = $argument;
		}
		$this->function->instructions[] = new lowered_sequence_op($action, $element, $drop, $container, $item, $index,
			($this->function->layouts[$element] ?? null)?->managed_value ?? false, $type instanceof buffer_type_definition);
	}

	/** Subword projections widen only on read. Floating slots keep their full bit pattern. */
	public static function vector_word(type_definition $type): ?string
	{
		return match ($type->scalar_kind()) {
			value_kind::boolean => 'u8', value_kind::floating => 'f64',
			default => self::sequence_word_kind($type),
		};
	}

	/** Snapshot an address argument in its physical layout at its written position. */
	private function physical_input(type_definition $type, ast_expression $value, int $conversion): scalar_place
	{
		if (self::error_type($type) === 'exception') {
			$slot = $this->native_value_slot('exception');
			$this->function->define(scalar_opcode::error_assign, [$slot, $this->error_value($value, 'exception', $conversion)]);
			return $slot;
		}
		if ($type instanceof boxed_type_definition) return $this->boxed_input($type, $value, $conversion);
		if ($type instanceof native_snapshot_value) return $this->native_snapshot($type, $value, $conversion);
		if ($type->scalar_kind() === value_kind::string) return $this->string_operand($value, $conversion);
		if ($type instanceof nullable_record_type_definition) return $this->optional_record_argument($type, $value, $conversion);
		if ($type instanceof nullable_type_definition) return $this->optional_collection_value($type, $value, $conversion);
		if ($handle = Lowered_Declarations::sequence_handle($type)) return $this->owner_snapshot($handle, $value, $conversion);
		if ($type instanceof record_type_definition) return $this->stage_record($this->record_source($value));
		if ($hash = self::native_integer_hash($type)) return $this->hash_snapshot($type, $hash, $value);
		if ($type instanceof dense_storage_type || self::string_hash($type)) {
			$kind = vector_storage_kind::of($type);
			if ($kind === vector_storage_kind::strings) return $this->string_vector_operand($value, true);
			if ($kind === vector_storage_kind::integers) {
				$item = $this->function->place('vector');
				$this->initialize_vector($item, $value);
				return $item;
			}
			if ($kind === vector_storage_kind::sequence) return $this->owned_sequence_value($type, $value);
			$item = $this->opaque_slot($type);
			$this->write_native_value($item, $type, $value, $conversion);
			return $item;
		}
		$item = $this->function->place(self::vector_word($type) ?? Lowered_Declarations::integer_layout_kind($type) ?? Scalar_Lowering::unsupported($value));
		$this->function->store($item, $this->word_operand($type, $value, $conversion));
		return $item;
	}

	/** Select the receiver once and evaluate the index before acquiring the input. */
	private function vector_write(ast_append_statement|ast_index_assignment $statement, vector_type_definition $type): void
	{
		if ($this->function->signature->shared?->collection) {
			$this->element_store($statement);
			return;
		}
		$kind = vector_storage_kind::of($type);
		$base = match ($kind) {
			vector_storage_kind::integers => $this->pack($statement->receiver),
			vector_storage_kind::strings, vector_storage_kind::flags, vector_storage_kind::floating => $this->collection_place($statement->receiver),
			default => $this->sequence_source($statement->receiver),
		};
		$index = $statement instanceof ast_index_assignment ? $this->value($statement->index) : null;
		$value = $statement->value;
		$conversion = $statement->conversion();
		if ($kind?->scalar_wrapper()) {
			$this->write_native_scalar_vector($type, $base, $value, $conversion, $index);
			return;
		}
		if ($kind !== vector_storage_kind::integers && $kind !== vector_storage_kind::strings) {
			$this->write_sequence_item($index === null ? sequence_action::append : sequence_action::set, $type, $base, $value, $index ?? 0, $conversion);
			return;
		}
		if ($index === null && !$base instanceof scalar_place) Scalar_Lowering::unsupported($statement);
		if ($kind === vector_storage_kind::strings && !in_array($conversion, [value_conversion::identity, value_conversion::EXTRACT | value_conversion::identity], true))
			Scalar_Lowering::unsupported($statement);
		$input = $kind === vector_storage_kind::strings ? $this->string_operand($value, $conversion) : $this->word_operand($type->element_type, $value, $conversion);
		if ($index === null) $this->function->define(scalar_opcode::vector_append, [$base, $input]);
		else $this->function->define($base instanceof scalar_place ? scalar_opcode::vector_set : scalar_opcode::pack_set, [$base, $index, $input]);
	}

	/** Materialize the element before mutating the destination sequence. */
	private function write_sequence_item(sequence_action $action, dense_storage_type $type, scalar_place $base,
		ast_expression $value, int|string $index = 0, int $conversion = value_conversion::identity): void
	{
		$element = $type->element_type;
		$handle = Lowered_Declarations::sequence_handle($element);
		$physical = $element instanceof nullable_record_type_definition || self::optional_collection_element($element) !== null
			|| self::sequence_word_kind($element) !== null || $handle !== null;
		if ($conversion !== value_conversion::identity && (!$physical || ($handle !== null && !self::owner_slot_conversion($handle, $conversion))))
			Scalar_Lowering::unsupported($value);

		$vector = vector_storage_kind::of($element);
		$hash = self::owner_hash_kind($element) === builtin_drop::hash_callable ? 'hash_callable' : self::sequence_collection_element($element);
		$stage_hash = in_array($hash, ['hash_callable', 'hash_nested_string', 'hash_nested_integer'], true);
		if ($physical || $stage_hash || self::published_text_collection($type)
			|| $vector === vector_storage_kind::strings || self::string_hash($element) || $vector?->native_slot()
			|| ($vector === vector_storage_kind::sequence && $value instanceof ast_collection_expression)) {
			$this->scoped(function () use ($action, $type, $base, $value, $index, $conversion, $element, $stage_hash, $hash) {
				$item = $stage_hash ? $this->staged_hash_element($hash, $value) : $this->physical_input($element, $value, $conversion);
				if (!self::published_text_collection($type)) {
					$this->sequence_op($action, $type, $base, $item, $index);
					return;
				}
				$args = [new lowered_runtime_argument($base->type . '_ref', $base)];
				if ($action === sequence_action::set) $args[] = new lowered_runtime_argument('exact_int', $index);
				$args[] = new lowered_runtime_argument($item->type, $item);
				$this->function->instructions[] = new lowered_runtime_call($action->value, $type->cpp_headers()[0], $args, null, native_access::method);
			});
			return;
		}
		$item = match (true) {
			self::integer_vector_hash($element), self::native_integer_hash($element) === builtin_drop::hash_string,
			$vector === vector_storage_kind::integers && ($value instanceof ast_collection_expression || $value instanceof ast_call_expression)
				=> $this->scalar_collection_operand($value),
			Lowered_Declarations::vector_value_record($element), $element instanceof record_type_definition && lowered_stored_value::from($element) !== null
				=> $this->record_source($value),
			default => $this->sequence_source($value),
		};
		$this->sequence_op($action, $type, $base, $item, $index);
	}

	/** A nested table is fully initialized before the destination is selected again. */
	private function staged_hash_element(string $kind, ast_expression $value): scalar_place
	{
		$item = $this->function->place($kind);
		$this->initialize_hash($item, builtin_drop::from($kind), $value);
		return $item;
	}

	/** Result storage is a typed sequence initialized by the caller before a direct call. */
	public static function sequence_result_element(dense_storage_type $type, bool $include_scalar_record): bool
	{
		$element = $type->element_type;
		return $include_scalar_record ? self::dense_slot($type) !== null
			: Lowered_Declarations::sequence_handle($element) !== null || Lowered_Declarations::vector_value_record($element);
	}

	/** Select or materialize sequence storage for a prepared expression. */
	private function sequence_source(ast_expression $e): scalar_place
	{
		if (self::buffer_read($e)) {
			$base = $this->sequence_source($e->receiver);
			$slot = $this->function->temporary_place('sequence');
			$index = $this->value($e->arguments[0]);
			$this->function->instructions[] = new collection_leaf('buffer_index', $base, $index, buffer: $this->buffer_layout($e->type_def(), $e->receiver->type_def()->inline > 0));
			$this->sequence_op(sequence_action::select, $e->receiver->type_def(), $base, $slot, $index);
			$copy = $this->function->place('sequence');
			$this->sequence_op(sequence_action::copy, $e->type_def(), $copy, $slot);
			$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::sequence, $copy);
			++$this->next_guard;
			return $copy;
		}
		$awaited = $e instanceof ast_await_expression;
		$e = $this->awaited_operand($e);
		if ($e instanceof ast_call_expression && $e->runtime_binding()?->name() === 'vector_filled' && $e->type_def() instanceof vector_type_definition) {
			return $this->sequence_snapshot($e->type_def(), $e);
		}
		if ($e instanceof ast_call_expression && $e->reference_origin() === null
			&& $e->type_def() instanceof dense_storage_type && self::sequence_result_element($e->type_def(), !$awaited && $e->runtime_binding() === null)) {
			$slot = $this->function->place('sequence');
			if ($this->construct_shared_result($e, $slot, builtin_drop::sequence)) return $slot;
			$this->sequence_op(sequence_action::initialize, $e->type_def(), $slot);
			$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::sequence, $slot);
			++$this->next_guard;
			$this->scoped(fn() => $this->call($e, $slot));
			return $slot;
		}
		if (self::explicit_selection($e)) return $this->sequence_snapshot($e->type_def(), $e);
		if (!$e instanceof ast_index_expression) return $this->collection_place($e);
		if (lowered_hash_storage::tryFrom(self::application_hash_field($e->receiver->type_def()) ?? '')?->entry_lifetime() === builtin_drop::sequence) {
			$slot = $this->empty_sequence_slot($e->type_def());
			$this->hash_read_into($e, $slot);
			return $slot;
		}
		$type = $e->receiver->type_def();
		if (!$type instanceof vector_type_definition || vector_storage_kind::of($type) === vector_storage_kind::integers) Scalar_Lowering::unsupported($e);
		$base = $this->sequence_source($e->receiver);
		$result = $this->function->temporary_place($this->sequence_type($type));
		$this->sequence_op(sequence_action::select, $type, $base, $result, $this->value($e->index));
		return $result;
	}

	/** Enter the lookup only when its signed index names a live element. */
	private function sequence_present(scalar_place $base, int|string $index, lowered_label $done, ?string $count = null): void
	{
		$nonnegative = $this->label('nonnegative');
		$found = $this->label('present');
		$count ??= $this->function->define(scalar_opcode::sequence_size, [$base]);
		$this->function->instructions[] = new lowered_branch('sge', $index, 0, $nonnegative, $done);
		$this->function->instructions[] = $nonnegative;
		$this->function->instructions[] = new lowered_branch('slt', $index, $count, $found, $done);
		$this->function->instructions[] = $found;
	}

	/** Walk the original extent against live storage and publish each selected element before entering the body. */
	private function sequence_loop(ast_foreach_statement $s, ?\Closure $source = null): void
	{
		$type = $s->source_value->member_type();
		$element = $type->element_type;
		$nested_vector = $element instanceof vector_type_definition && self::sequence_collection_element($element) !== null;
		$handle = Lowered_Declarations::sequence_handle($element);
		$optional = self::optional_collection_element($element);
		$optional_record = $element instanceof nullable_record_type_definition;
		$borrow = $s->mode === iteration_delivery::borrowed_write;
		$addressable = self::vector_word($element) !== null || $element instanceof record_type_definition || $handle !== null || $nested_vector
			|| ($optional !== null && lowered_layout::carrier_layout_name($optional));
		if ((!$addressable && ($borrow || (!$nested_vector && $optional === null && !$optional_record)))
			|| $s->keys_only || ($borrow && $s->destination !== $s->value)
			|| $s->conversion !== value_conversion::identity) Scalar_Lowering::unsupported($s);
		$table = match (true) {
			$source !== null => $source(),
			$nested_vector => $this->vector_address($s->source_value, vector_storage_kind::of($type)),
			default => $this->sequence_source($s->source_value),
		};
		$limit = $this->function->define(scalar_opcode::sequence_size, [$table]);
		$position = $this->function->place();
		$this->function->store($position, 0);
		if ($borrow) {
			$this->writable_sequence_loop($s, $type, $table, $position, $limit);
			return;
		}
		$enter = $this->label('nonempty');
		$end = $this->label('exhausted');
		$this->function->instructions[] = new lowered_branch('ne', $limit, 0, $enter, $end);
		$this->function->instructions[] = $enter;
		$this->scoped(function () use ($s, $type, $element, $nested_vector, $optional_record, $optional, $handle, $table, $limit, $position, $source) {
			$id = spl_object_id($s);
			$next = $this->continues[$id] = $this->label('advance');
			$done = $this->breaks[$id] = $this->label('done');
			$body = $this->label('item');
			$output = match (true) {
				vector_storage_kind::of($type)?->scalar_wrapper() => $this->function->place(),
				$optional_record => $this->optional_iteration_slot($s, $element)->storage,
				$nested_vector => $this->nested_vector_iteration_output($s, $type, $element),
				$optional === 'nullable_string' => $this->native_value_slot('nullable_string'),
				$optional !== null && self::nullable_native_vector($element) => $this->opaque_slot($element),
				Lowered_Declarations::managed_record($element) => $this->record_slot($element),
				default => $this->function->place($this->sequence_type($type)),
			};
			$drop = $handle ?? ($element instanceof record_type_definition ? ($this->declarations->destructors[$element->declaration->name()] ?? null) : null);
			if ($handle !== null) $this->function->instructions[] = new lowered_owner_write($output, owner_opcode::empty, null, null, true);
			// An authored destructor applies only after the first element is published.
			$this->publish_sequence_element($type, $table, 0, $output);
			if ($drop !== null) {
				$this->function->instructions[] = new lowered_cleanup_local($drop, $output);
				++$this->next_guard;
			}
			$this->jump($body);
			$this->function->instructions[] = $next;
			$this->scoped(function () use ($position, $limit, $table, $done, $type, $output, $source) {
				$index = $this->function->load($position);
				$check = $this->label('check_size');
				$select = $this->label('select');
				$this->function->instructions[] = new lowered_branch('slt', $index, $limit, $check, $done);
				$this->function->instructions[] = $check;
				if ($source !== null) $table = $source();
				$size = $this->function->define(scalar_opcode::sequence_size, [$table]);
				$this->function->instructions[] = new lowered_branch('slt', $index, $size, $select, $done);
				$this->function->instructions[] = $select;
				$this->publish_sequence_element($type, $table, $index, $output);
			});
			$this->jump($body);
			$this->function->instructions[] = $body;
			$this->scoped(function () use ($s, $position, $output, $nested_vector, $optional_record) {
				$index = $this->function->load($position);
				if ($s->key !== null) $this->initialize($s->key, $index);
				$this->function->store($position, $this->function->define(scalar_opcode::add, [$index, 1]));
				if (!$nested_vector && !$optional_record) $this->publish_iteration_value($s, $output);
				$this->locals[spl_object_id($s->value)] = $this->iteration_binding($s, $output);
				$this->block_statements($s->body);
			});
			$this->jump($next);
			$this->function->instructions[] = $done;
			unset($this->breaks[$id], $this->continues[$id]);
		});
		$this->jump($end);
		$this->function->instructions[] = $end;
	}

	/** Assign copies to a reused local, or guard a new vector slot before the first copy. */
	private function nested_vector_iteration_output(ast_foreach_statement $s, vector_type_definition $container,
		vector_type_definition $element): scalar_place
	{
		$kind = $this->sequence_type($container);
		if ($s->destination !== $s->value) {
			$output = $this->locals[spl_object_id($s->destination)] ?? null;
			if (!$output instanceof scalar_place || $output->type !== $kind) Scalar_Lowering::unsupported($s);
			return $output;
		}
		$output = $this->function->place($kind);
		if (vector_storage_kind::tryFrom($kind)?->native_slot()) return $this->opaque_slot($element);
		if ($kind === 'sequence') $this->sequence_op(sequence_action::initialize, $element, $output);
		else $this->function->define(scalar_opcode::vector_init, [$output]);
		$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::from($kind), $output);
		++$this->next_guard;
		return $output;
	}

	/** Preparation protects the wrapper against relocation for the lifetime of this binding. */
	private function writable_sequence_loop(ast_foreach_statement $s, vector_type_definition $type, scalar_place $table,
		scalar_place $position, string $limit): void
	{
		$id = spl_object_id($s);
		$test = $this->continues[$id] = $this->label('advance');
		$body = $this->label('item');
		$end = $this->breaks[$id] = $this->label('exhausted');
		$this->function->instructions[] = $test;
		$index = $this->function->load($position);
		$this->function->instructions[] = new lowered_branch('slt', $index, $limit, $body, $end);
		$this->function->instructions[] = $body;
		$this->scoped(function () use ($s, $type, $table, $position, $index) {
			if ($s->key !== null) $this->initialize($s->key, $index);
			if (vector_storage_kind::of($type)?->scalar_wrapper()) {
				// A live native flag is a bool reference even though its copied word occupies one byte.
				$kind = $type->element_type->scalar_kind() === value_kind::boolean ? 'bool' : self::vector_word($type->element_type);
				$slot = $this->function->temporary_place($kind);
				$this->function->instructions[] = new lowered_vector_binding($table, $index, $slot);
			} else {
				$slot = $this->function->temporary_place($this->sequence_type($type));
				$this->sequence_op(sequence_action::select, $type, $table, $slot, $index);
			}
			$this->locals[spl_object_id($s->value)] = $slot;
			$this->function->store($position, $this->function->define(scalar_opcode::add, [$index, 1]));
			$this->block_statements($s->body);
		});
		$this->jump($test);
		$this->function->instructions[] = $end;
		unset($this->breaks[$id], $this->continues[$id]);
	}

	/** Copy a checked element into its iteration destination using the element storage contract. */
	private function publish_sequence_element(dense_storage_type $type, scalar_place $table, int|string $index,
		scalar_place $output): void
	{
		if (vector_storage_kind::of($type)?->scalar_wrapper()) {
			$this->function->instructions[] = new lowered_runtime_call('at', $type->cpp_headers()[0], [
				new lowered_runtime_argument($table->type, $table), new lowered_runtime_argument('exact_int', $index),
			], $output, native_access::method, float_result_bits: $type->element_type->scalar_kind() === value_kind::floating);
			return;
		}
		$slot = $this->function->temporary_place($output->type);
		$this->sequence_op(sequence_action::select, $type, $table, $slot, $index);
		if (self::box_kind($type->element_type)) {
			$this->function->define(scalar_opcode::box_assign, [$output, $slot]);
			return;
		}
		if ($type->element_type->scalar_kind() === value_kind::string) {
			$this->store_string($output, $slot, false);
			return;
		}
		if ($type->element_type instanceof nullable_record_type_definition) {
			$this->copy_optional_record($this->optional_record_parts($output), $this->optional_record_parts($slot), assign_payload: true);
			return;
		}
		if (self::optional_collection_element($type->element_type) === 'nullable_string') {
			$this->function->instructions[] = new lowered_nullable_string_write($output, $slot);
			return;
		}
		if ($output->type === 'exception'
			|| (self::optional_collection_element($type->element_type) !== null && self::nullable_native_vector($type->element_type))) {
			$this->function->define(scalar_opcode::error_assign, [$output, $slot]);
			return;
		}
		if ($type->element_type instanceof dense_storage_type) {
			if ($output->type === 'sequence') $this->function->instructions[] = new lowered_sequence_assignment(sequence_assignment::copy,
				$this->sequence_type($type->element_type), $output, $slot);
			else $this->function->define(scalar_opcode::collection_assign, [$output, $slot]);
			return;
		}
		if (Lowered_Declarations::sequence_handle($type->element_type) !== null) {
			$this->function->instructions[] = new lowered_owner_write($output, owner_opcode::retain, $slot, null, false);
			return;
		}
		if (Lowered_Declarations::managed_record($type->element_type)) {
			$this->copy_record($output, $slot);
			return;
		}
		$value = $this->function->load($slot);
		$this->function->store($output, $value);
	}

	/**
	 * Select the live vector and evaluate captures in written argument order.
	 * @return array{scalar_place|string,lowered_closure}
	 */
	private function record_transform_operands(ast_call_expression $site, int $source_index): array
	{
		foreach ($site->arguments as $i => $argument) {
			if ($site->formal_slot($i) !== $source_index) {
				$callback = $this->transform_closure($argument) ?? Scalar_Lowering::unsupported($argument);
			} elseif ($argument instanceof ast_field_expression && Resolved_Value::storage_mode($argument->receiver->type_def()) === value_storage_mode::shared) {
				$source = $this->record_field_place($argument, retain_shared: true);
			} elseif (vector_storage_kind::of($argument->type_def()) !== vector_storage_kind::integers) {
				$source = $this->vector_address($argument, vector_storage_kind::of($argument->type_def()));
			} elseif ($argument instanceof ast_name_expression) {
				$source = $this->pack($argument);
				if (!$source instanceof scalar_place) Scalar_Lowering::unsupported($argument);
			} else {
				$source = $this->function->place('vector');
				$this->initialize_vector($source, $argument);
			}
		}
		return [$source, $callback];
	}

	/** A native callback adapter cannot pass nested vectors. Reuse the checked record cursor. */
	private static function mapped_rows(ast_expression $site): ?vector_type_definition
	{
		if (!$site instanceof ast_call_expression || !($fn = $site->runtime_binding()) instanceof collection_transform_function || $fn->filter) return null;
		$type = $fn->parameters[$fn->source_index];
		if (!$type instanceof vector_type_definition) return null;
		if (vector_storage_kind::of($type->element_type) === vector_storage_kind::strings || self::application_callback_row($type)) return $type;
		return $type->element_type instanceof record_type_definition && vector_storage_kind::of($site->type_def()) === vector_storage_kind::strings ? $type : null;
	}

	/** Require a matching capture representation for the selected callback row. */
	private static function application_callback_row(vector_type_definition $type): bool
	{
		if (!$type instanceof application_collection_type) return false;
		$element = $type->element_type;
		$slot = self::sequence_collection_element($element);
		if ($slot === null) return false;
		$input = Lowered_Declarations::native_vector_storage($element) ?? self::native_integer_hash($element)?->value;
		return $input === $slot || (self::string_hash($element) && Lowered_Callables::capture_row($slot));
	}

	private function callback_row_copy(type_definition $element, scalar_place $slot): scalar_place
	{
		if (self::string_hash($element)) return $this->opaque_slot($element, $slot);
		$copy = $this->function->place($slot->type);
		$this->function->define($element instanceof vector_type_definition ? scalar_opcode::vector_copy : scalar_opcode::hash_copy, [$copy, $slot]);
		return $this->guard_native_slot($copy);
	}

	/** Visit a live vector in order, copying each managed row before invoking the callback. */
	private function map_vector_entries(ast_call_expression $site, vector_type_definition $type, scalar_place $result): void
	{
		$element = $type->element_type;
		if ($element instanceof record_type_definition && (Lowered_Declarations::managed_record($element) || $element->declaration->method('__destruct') !== null)) Scalar_Lowering::unsupported($site);
		$this->scoped(function () use ($site, $type, $result) {
			[$source, $callback] = $this->record_transform_operands($site, $site->runtime_binding()->source_index);
			$limit = $this->function->define(scalar_opcode::sequence_size, [$source]);
			$position = $this->function->place();
			$this->function->store($position, 0);
			$test = $this->label('map_next');
			$check = $this->label('map_size');
			$body = $this->label('map_item');
			$done = $this->label('map_done');
			$this->function->instructions[] = $test;
			$index = $this->function->load($position);
			$this->function->instructions[] = new lowered_branch('slt', $index, $limit, $check, $done);
			$this->function->instructions[] = $check;
			$this->scoped(fn() => $this->function->instructions[] = new lowered_branch('slt', $index, $this->function->define(scalar_opcode::sequence_size, [$source]), $body, $done));
			$this->function->instructions[] = $body;
			$this->scoped(function () use ($source, $callback, $type, $index, $result, $site) {
				$item = $this->function->temporary_place($this->sequence_type($type));
				$this->sequence_op(sequence_action::select, $type, $source, $item, $index);
				$input = $type->element_type instanceof record_type_definition ? $this->function->load($item) : $this->callback_row_copy($type->element_type, $item);
				if ($site->runtime_binding()->filter) {
					$private = $this->callback_row_copy($type->element_type, $input);
					$answer = $this->function->define(scalar_opcode::call, $callback->operands([$private]), $callback->entry);
					$keep = $this->label('keep');
					$next = $this->label('next');
					$this->function->instructions[] = new lowered_branch('ne', $answer, 0, $keep, $next);
					$this->function->instructions[] = $keep;
					$this->sequence_op(sequence_action::append, $type, $result, $input);
					$this->jump($next);
					$this->function->instructions[] = $next;
					return;
				}
				if ($result->type === 'vector') {
					$value = $this->function->define(scalar_opcode::call, $callback->operands([$input]), $callback->entry);
					$this->function->define(scalar_opcode::vector_append, [$result, $value]);
					return;
				}
				$text = $this->mapped_text($callback->entry, $callback->operands([$input]));
				$this->function->define(scalar_opcode::vector_append, [$result, $text]);
			});
			$this->function->store($position, $this->function->define(scalar_opcode::add, [$index, 1]));
			$this->jump($test);
			$this->function->instructions[] = $done;
		});
	}

	/** Map each visited integer into fresh application-record storage. */
	private function map_record_vector(ast_call_expression $site, collection_transform_function $fn, vector_type_definition $type, scalar_place $result): void
	{
		$source_index = $fn->source_index;
		if (vector_storage_kind::of($fn->parameters[$source_index]) !== vector_storage_kind::integers || !$type->element_type instanceof record_type_definition) Scalar_Lowering::unsupported($site);
		[$input, $callback] = $this->record_transform_operands($site, $source_index);
		$limit = $this->function->define(scalar_opcode::vector_size, [$input]);
		$position = $this->function->place();
		$item = $this->function->place();
		$this->function->store($position, 0);
		$test = $this->label('map_next');
		$body = $this->label('map_record');
		$done = $this->label('map_done');
		$this->function->instructions[] = $test;
		$ready = $this->function->define(scalar_opcode::vector_next, [$input, $position, $limit, $item]);
		$this->function->instructions[] = new lowered_branch('ne', $ready, 0, $body, $done);
		$this->function->instructions[] = $body;
		$this->scoped(function () use ($callback, $item, $type, $result) {
			$record = $this->function->place($this->sequence_type($type));
			$this->function->store($record, $this->function->define(scalar_opcode::call, $callback->operands([$this->function->load($item)]), $callback->entry));
			$drop = $this->declarations->destructors[$type->element_type->declaration->name()] ?? null;
			if ($drop !== null) {
				$this->function->instructions[] = new lowered_cleanup_local($drop, $record);
				++$this->next_guard;
			}
			$this->sequence_op(sequence_action::append, $type, $result, $record);
		});
		$this->jump($test);
		$this->function->instructions[] = $done;
	}

	/** Visit a live record vector, keeping one iteration output across predicate calls. */
	private function record_transform(ast_call_expression $site, collection_transform_function $fn, vector_type_definition $type, scalar_place $result): void
	{
		if (Lowered_Declarations::managed_record($type->element_type)) Scalar_Lowering::unsupported($site);
		if (!$fn->filter) {
			$this->map_record_vector($site, $fn, $type, $result);
			return;
		}
		if ($fn->parameters[$fn->source_index] !== $type || count($fn->parameters) !== 2) Scalar_Lowering::unsupported($site);
		if (self::application_callback_row($type)) {
			$this->map_vector_entries($site, $type, $result);
			return;
		}
		[$source, $callback] = $this->record_transform_operands($site, $fn->source_index);
		$limit = $this->function->define(scalar_opcode::sequence_size, [$source]);
		$start = $this->label('filter_first');
		$end = $this->label('filter_done');
		$this->function->instructions[] = new lowered_branch('ne', $limit, 0, $start, $end);
		$this->function->instructions[] = $start;
		$this->scoped(function () use ($type, $source, $callback, $limit, $result) {
			$kind = $this->sequence_type($type);
			// A by-value predicate may change its parameter. Keep the original visited value for insertion.
			$snapshot = $kind === 'nullable_string' ? $this->native_value_slot($kind) : null;
			$item = $snapshot ? $this->native_value_slot($kind) : $this->function->place($kind);
			$this->publish_sequence_element($type, $source, 0, $item);
			if (($drop = $this->function->destructors[$item->type] ?? null) !== null) {
				$this->function->instructions[] = new lowered_cleanup_local($drop, $item);
				++$this->next_guard;
			}
			$position = $this->function->place();
			$this->function->store($position, 0);
			$visit = $this->label('predicate');
			$keep = $this->label('keep');
			$next = $this->label('advance');
			$check = $this->label('check_size');
			$read = $this->label('read');
			$done = $this->label('exhausted');
			$this->function->instructions[] = $visit;
			if ($snapshot) $this->function->instructions[] = new lowered_nullable_string_write($snapshot, $item);
			$accepted = $this->function->define(scalar_opcode::call, $callback->operands([$snapshot ?? $this->function->load($item)]), $callback->entry);
			$this->function->instructions[] = new lowered_branch('ne', $accepted, 0, $keep, $next);
			$this->function->instructions[] = $keep;
			$this->scoped(fn() => $this->sequence_op(sequence_action::append, $type, $result, $item));
			$this->jump($next);
			$this->function->instructions[] = $next;
			$index = $this->function->define(scalar_opcode::add, [$this->function->load($position), 1]);
			$this->function->store($position, $index);
			$this->function->instructions[] = new lowered_branch('slt', $index, $limit, $check, $done);
			$this->function->instructions[] = $check;
			$this->scoped(function () use ($source, $index, $read, $done) {
				$size = $this->function->define(scalar_opcode::sequence_size, [$source]);
				$this->function->instructions[] = new lowered_branch('slt', $index, $size, $read, $done);
			});
			$this->function->instructions[] = $read;
			$this->scoped(fn() => $this->publish_sequence_element($type, $source, $index, $item));
			$this->jump($visit);
			$this->function->instructions[] = $done;
		});
		$this->jump($end);
		$this->function->instructions[] = $end;
	}

	/** Bind a produced sequence directly or make an owned snapshot for the local. */
	private function sequence_local(ast_local_declaration $local): void
	{
		$type = $local->type_def();
		if ($type instanceof buffer_type_definition && $this->function->signature->shared && !$local->ordinary_storage()) {
			$slot = $this->locals[spl_object_id($local)] = $this->function->place('sequence');
			$slot->bind_policy($type->wide, $type->inline);
			$this->function->forwarded_storage[$slot->name] = $this->buffer_layout($type->element_type, $type->inline > 0);
			$this->function->instructions[] = new lowered_owner_construct($slot);
			$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::sequence, $slot);
			++$this->next_guard;
			return;
		}
		if ($type instanceof buffer_type_definition) $this->require_buffer_element($type, $local);
		$this->locals[spl_object_id($local)] = $this->owned_sequence_value($type, $local->initializer);
	}

	/** A live empty destination can receive a transfer or be dropped on any intervening exit. */
	private function empty_sequence_slot(dense_storage_type $type): scalar_place
	{
		$slot = $this->function->place('sequence');
		$this->sequence_op(sequence_action::initialize, $type, $slot);
		$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::sequence, $slot);
		++$this->next_guard;
		return $slot;
	}

	/** An owned call result already has a guarded slot. Borrowed calls still need a snapshot. */
	private static function fresh_sequence(dense_storage_type $type, ast_expression $src): bool
	{
		$direct = $src instanceof ast_call_expression && $src->has_direct_signature() && $src->reference_origin() === null;
		return ($direct || $src instanceof ast_await_expression)
			&& self::sequence_result_element($type, $direct && $src->runtime_binding() === null);
	}

	/** Secure a consumed value at its evaluation point, before another argument can throw.
	 * An immediate replacement can take directly from the source with no intervening effects. */
	private function owned_sequence_value(dense_storage_type $type, ast_expression $src, bool $immediate = false): scalar_place
	{
		if ($type instanceof buffer_type_definition && ($moved = self::moved_source($src)) !== null) {
			$source = $this->reference($moved);
			if ($immediate) return $source;
			$slot = $this->empty_sequence_slot($type);
			$this->function->instructions[] = new lowered_sequence_assignment(sequence_assignment::move, $this->sequence_type($type), $slot, $source);
			return $slot;
		}
		if (self::fresh_sequence($type, $src)) return $this->sequence_source($src);
		return $this->sequence_snapshot($type, $src);
	}

	/** Initialize and guard the destination before populating elements that may throw. */
	private function sequence_snapshot(dense_storage_type $type, ast_expression $src): scalar_place
	{
		if (self::explicit_selection($src) && $src->type_def() === $type) {
			$slot = $this->empty_sequence_slot($type);
			$element = $this->sequence_type($type);
			$this->write_collection_conditional($src, function (ast_expression $arm) use ($type, $slot, $element) {
				$selected = $this->owned_sequence_value($type, $arm);
				$this->function->instructions[] = new lowered_sequence_assignment(sequence_assignment::move, $element, $slot, $selected);
			});
			return $slot;
		}
		if (self::owner_optional($src->type_def()) === 'optional_sequence') {
			$slot = $this->empty_sequence_slot($type);
			$this->scoped(fn() => $this->function->define(scalar_opcode::result_copy_payload, [$slot, $this->optional_operand($src, 'optional_sequence', value_conversion::identity)]));
			return $slot;
		}
		if ($src instanceof ast_index_expression && lowered_hash_storage::tryFrom(self::application_hash_field($src->receiver->type_def()) ?? '')?->entry_lifetime() === builtin_drop::sequence) {
			return $this->sequence_source($src);
		}
		$slot = $this->function->place('sequence');
		$transform = $src instanceof ast_call_expression ? $src->runtime_binding() : null;
		$filled = $transform?->name() === 'vector_filled';
		if ($src instanceof ast_collection_expression || $transform instanceof collection_transform_function || $filled) $this->sequence_op(sequence_action::initialize, $type, $slot);
		else $this->sequence_op(sequence_action::copy, $type, $slot, $this->sequence_source($src));
		$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::sequence, $slot);
		++$this->next_guard;
		if ($filled) {
			$this->scoped(function () use ($type, $slot, $src) {
				$count = $this->value($src->arguments[0]);
				$this->resize_sequence($type, $slot, $count, $src->arguments[1], $src->conversion(1));
			});
		} elseif ($transform instanceof collection_transform_function) {
			$this->scoped(fn() => $this->record_transform($src, $transform, $type, $slot));
		} elseif ($src instanceof ast_collection_expression) {
			foreach ($src->elements as $i => $element) {
				$this->write_sequence_item(sequence_action::append, $type, $slot, $element, conversion: $src->element_conversion($i));
			}
		}
		return $slot;
	}
}
