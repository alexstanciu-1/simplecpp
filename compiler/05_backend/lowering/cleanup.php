<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * An i64 projected from the receiver during destruction.
 * Stage 3: retain reverse cleanup order on ordinary and projected exits.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OWNERSHIP)]
#[Responsibilities(Responsibility::CLEANUP, Responsibility::LIFETIME)]
#[MigrationPending('M08')]
final readonly class lowered_drop_field
{
	public function __construct(public string $field, public int $index)
	{
	}
}

/**
 * An application record's nonthrowing destructor.
 * Stage 3: preserve nonthrowing destruction for concrete and applied records.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OWNERSHIP)]
#[Responsibilities(Responsibility::LIFETIME, Responsibility::CLEANUP)]
#[MigrationPending('M08')]
final readonly class lowered_destructor
{
	/** PROPERTIES */
	public string $record;
	private bool $has_fields;
	public bool $after_constructor;
	public ?scalar_signature $callable;
	/** @var list<string|lowered_drop_field> */
	public array $outputs;
	/** @var array<string,lowered_layout> Layouts needed by receiver projections. */
	public array $receiver_layouts;

	/** CONSTRUCTOR */
	/** Publish the identity before lowering the destructor body. */
	public function __construct(ast_record_declaration $record)
	{
		if (!in_array($record->kind, [record_kind::structure, record_kind::class_type], true)) Scalar_Lowering::unsupported($record);
		$this->has_fields = (bool)$record->fields || $record->base_reference !== null;
		$this->after_constructor = $record->definition->constructor() !== null;
		$this->record = 'r_' . Lowered_Declarations::symbol($record->name());
	}

	/** METHODS */
	/** Lower the prepared destructor body when materializing this generation. @param array<string,lowered_layout> $layouts */
	public function lower(ast_function_declaration $method, array $layouts): void
	{
		$outputs = [];
		$layout = $layouts[$this->record] ?? null;
		$reads_receiver = false;
		$body = $method->body();
		$body->require_prepared();
		foreach ($body->statements as $s) {
			if (!$s instanceof ast_echo_statement) {
				$this->use_method_body($method, $layouts);
				return;
			}
			foreach ($s->values as $i => $v) {
				if ($v instanceof ast_string_expression) $outputs[] = $v->bytes();
				elseif ($v instanceof ast_field_expression && $v->receiver instanceof ast_this_expression
					&& $s->text_formats[$i]->output === text_output_transport::integer
					&& ($layout->fields[$v->field] ?? null) === 'i64') {
					$outputs[] = new lowered_drop_field($v->field, $layout->indices[$v->field]);
					$reads_receiver = true;
				} else {
					$this->use_method_body($method, $layouts);
					return;
				}
			}
		}
		$this->callable = null;
		$this->receiver_layouts = $reads_receiver ? $layouts : [];
		$this->outputs = $outputs;
	}

	/** Delegate general bodies to ordinary function lowering with their concrete receiver.
	 * @param array<string,lowered_layout> $layouts */
	private function use_method_body(ast_function_declaration $method, array $layouts): void
	{
		$this->callable = Scalar_Lowering::signature($method);
		$this->receiver_layouts = $layouts;
		$this->outputs = [];
	}

	/** Field cleanup and ordinary method bodies need a concrete payload, even when it is empty. */
	public function needs_receiver(): bool
	{
		return $this->has_fields || $this->callable !== null;
	}

	public function dump(): string
	{
		if ($this->callable !== null) return "destructor $this->record(ref self) noexcept\n  call " . $this->callable->name . "(ref self)\n";
		return "destructor $this->record(ref self) noexcept\n" . implode('', array_map(static fn($v) => $v instanceof lowered_drop_field ? "  echo.i64 self.$v->field\n" : '  echo.bytes ' . bin2hex($v) . "\n", $this->outputs));
	}
}

/**
 * Native lifetime operations for built-in storage.
 * Stage 3: retain reverse cleanup order on ordinary and projected exits.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OWNERSHIP)]
#[Responsibilities(Responsibility::CLEANUP, Responsibility::LIFETIME)]
#[MigrationPending('M08')]
enum builtin_drop: string
{
	case text = 'string';
	case result_or_bool_string = 'result_or_bool_string';
	case result_or_false_string = 'result_or_false_string';
	case job_batch = 'job_batch';
	case vector_string = 'vector_string';
	case result_dynamic = 'result_dynamic';
	case vector_vector_nullable_string = 'vector_vector_nullable_string';
	case vector_hash_nullable_string_string = 'vector_hash_nullable_string_string';
	case vector_vector_regex_offset_capture = 'vector_vector_regex_offset_capture';
	case vector_hash_regex_offset_capture_string = 'vector_hash_regex_offset_capture_string';
	case vector_vector_regex_nullable_offset_capture = 'vector_vector_regex_nullable_offset_capture';
	case vector_hash_regex_nullable_offset_capture_string = 'vector_hash_regex_nullable_offset_capture_string';
	case hash_vector_nullable_string_string = 'hash_vector_nullable_string_string';
	case hash_vector_regex_offset_capture_string = 'hash_vector_regex_offset_capture_string';
	case hash_vector_regex_nullable_offset_capture_string = 'hash_vector_regex_nullable_offset_capture_string';
	case vector_nullable_string = 'vector_nullable_string';
	case vector_regex_nullable_offset_capture = 'vector_regex_nullable_offset_capture';
	case hash_nullable_string_string = 'hash_nullable_string_string';
	case hash_regex_nullable_offset_capture_string = 'hash_regex_nullable_offset_capture_string';
	case hash_regex_offset_capture_string = 'hash_regex_offset_capture_string';
	case hash_mysqli_stmt_string = 'hash_mysqli_stmt_string';
	case vector_regex_offset_capture = 'vector_regex_offset_capture';
	case result_or_false_vector_regex_offset_capture = 'result_or_false_vector_regex_offset_capture';
	case result_or_false_mixed = 'result_or_false_mixed';
	case result_mixed = 'result_mixed';
	case result_or_false_vector_string = 'result_or_false_vector_string';
	case vector_vector_string = 'vector_vector_string';
	case vector_hash_string_string = 'vector_hash_string_string';
	case hash_vector_string_string = 'hash_vector_string_string';
	case result_or_false_vector_vector_string = 'result_or_false_vector_vector_string';
	case result_or_false_vector_hash_string_string = 'result_or_false_vector_hash_string_string';
	case hash_string_int64 = 'hash_string_int64';
	case hash_string_string = 'hash_string_string';
	case result_or_false_hash_string_int64 = 'result_or_false_hash_string_int64';
	case result_or_false_hash_string_string = 'result_or_false_hash_string_string';
	case result_vector_string = 'result_vector_string';
	case nullable_process_channel = 'nullable_process_channel';
	case result_process_handle = 'result_process_handle';
	case result_process_output = 'result_process_output';
	case result_or_bool_mysqli_result = 'result_or_bool_mysqli_result';
	case result_or_false_mysqli_result = 'result_or_false_mysqli_result';
	case result_or_false_mysqli_stmt = 'result_or_false_mysqli_stmt';
	case result_or_false_mysqli_cursor = 'result_or_false_mysqli_cursor';
	case vector_bool_t = 'vector_bool_t';
	case vector_float64 = 'vector_float64';
	case result_mysqli = 'result_mysqli';
	case result_ui_app = 'result_ui_app';
	case result_ui_window = 'result_ui_window';
	case result_webview = 'result_webview';
	case nullable_ui_window = 'nullable_ui_window';
	case nullable_ui_event = 'nullable_ui_event';
	case nullable_webview = 'nullable_webview';
	case nullable_fcgi_exchange = 'nullable_fcgi_exchange';
	case result_curl_handle = 'result_curl_handle';
	case result_or_false_curl_handle = 'result_or_false_curl_handle';
	case result_curl_response = 'result_curl_response';
	case result_or_false_file_stream = 'result_or_false_file_stream';
	case text_builder = 'text_builder';
	case string_parts_builder = 'string_parts_builder';
	case result_file_stamp = 'result_file_stamp';
	case result_file_pin_handle = 'result_file_pin_handle';
	case result_file_lock_handle = 'result_file_lock_handle';
	case result_json_document = 'result_json_document';
	case result_json_node = 'result_json_node';
	case nullable_json_parse_error = 'nullable_json_parse_error';
	case result_bool_t = 'result_bool_t';
	case result_float64 = 'result_float64';
	case result_or_false_float64 = 'result_or_false_float64';
	case optional_sequence = 'optional_sequence';
	case optional_owner_hash = 'optional_owner_hash';
	case nullable_string = 'nullable_string';
	case ir_bool_text = 'ir_bool_text';
	case nullable_owner = 'nullable_owner';
	case result_or_bool_vector_string = 'result_or_bool_vector_string';
	case result_string = 'result_string';
	case word_result = 'word_result';
	case result_int64 = 'result_int64';
	case result_int32 = 'result_int32';
	case result_uint8 = 'result_uint8';
	case result_uint16 = 'result_uint16';
	case result_uint32 = 'result_uint32';
	case exception = 'exception';
	case pending = 'pending';
	case mixed = 'mixed';
	case dynamic = 'dynamic';
	case vector = 'vector';
	case sequence = 'sequence';
	case hash_string_vector_string = 'hash_string_vector_string';
	case hash_string_vector = 'hash_string_vector';
	case hash_integer_sequence = 'hash_integer_sequence';
	case hash_string_sequence = 'hash_string_sequence';
	case hash_nested_string = 'hash_nested_string';
	case hash_nested_integer = 'hash_nested_integer';
	case hash_string_integer_table_map = 'hash_string_integer_table_map';
	case hash_string_text_table = 'hash_string_text_table';
	case hash_optional_text = 'hash_optional_text';
	case hash_integer_optional_text = 'hash_integer_optional_text';
	case hash_integer_optional_vector = 'hash_integer_optional_vector';
	case hash_string_optional_vector = 'hash_string_optional_vector';
	case hash_optional_word = 'hash_optional_word';
	case hash_string_optional_word = 'hash_string_optional_word';
	case hash_optional_text_table = 'hash_optional_text_table';
	case hash_string_observer_table = 'hash_string_observer_table';
	case hash_string_integer_owner_table = 'hash_string_integer_owner_table';
	case hash_integer_observer_table = 'hash_integer_observer_table';
	case hash_integer_grouped_owner_table = 'hash_integer_grouped_owner_table';
	case hash_integer_name_owner_table = 'hash_integer_name_owner_table';
	case hash_integer_flag_table = 'hash_integer_flag_table';
	case hash_identity_cursor = 'hash_identity_cursor';
	case weak_identity_flags = 'weak_identity_flags';
	case weak_identity_owners = 'weak_identity_owners';
	case hash_string_owner_table = 'hash_string_owner_table';
	case hash_string_vector_table = 'hash_string_vector_table';
	case hash_nested = 'hash_nested';
	case hash_weak_owner = 'hash_weak_owner';
	case hash_live_weak_owner = 'hash_live_weak_owner';
	case hash_weak_string = 'hash_weak_string';
	case hash_weak_integer = 'hash_weak_integer';
	case hash_live_weak_string = 'hash_live_weak_string';
	case hash_live_weak_integer = 'hash_live_weak_integer';
	case hash_identity_owner = 'hash_identity_owner';
	case hash_integer_owner = 'hash_integer_owner';
	case hash_callable = 'hash_callable';
	case hash_owner = 'hash_owner';
	case hash_record_string = 'hash_record_string';
	case hash_record = 'hash_record';
	case hash_vector = 'hash_vector';
	case hash_string = 'hash_string';
	case hash_byte = 'hash_byte';
	case hash_int64 = 'hash_int64';
	case weak = 'weak';
	case shared = 'shared';
	case file_invocation = 'file_leave';
	case file_attempt = 'file_retry';
	case construction = 'construction';
	case unique = 'unique';

	public function is_owner(): bool
	{
		return $this === self::shared || $this === self::weak || $this === self::unique;
	}
}

/**
 * Clear a live member while leaving empty backing storage for its storage guard.
 * Stage 3: leave empty backing live for the storage guard after member reset.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OWNERSHIP)]
#[Responsibilities(Responsibility::LIFETIME, Responsibility::CLEANUP)]
#[MigrationPending('M08')]
enum inline_member_reset: string
{
	case text = 'string';
	case vector = 'vector';
	case shared = 'shared';
	case weak = 'weak';
	case slot = 'slot';
	case buffer = 'buffer';

	public static function for_storage(string $kind, string|compact_buffer|null $element): ?self
	{
		if ($element instanceof compact_buffer) return self::buffer;
		return field_lifetime::guarded($kind) ? self::slot : self::tryFrom($kind);
	}
}

/**
 * Private descriptor argument providing the nonthrowing drop for an acquired place.
 * Stage 3: retain the private drop binding until its acquired place is retired.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OWNERSHIP)]
#[Responsibilities(Responsibility::DESCRIPTORS, Responsibility::CLEANUP)]
#[MigrationPending('M08')]
final class lowered_descriptor_drop
{
	public private(set) lowered_descriptor $provider;
	public string $descriptor {
		get => $this->provider->name;
	}
	/** Owned range binding for private discard. A parameter supplies its companion at runtime. */
	public private(set) ?lowered_descriptor $companion;
	public ?string $private_range {
		get => $this->companion?->range_provider() ?? $this->companion?->name;
	}

	/** The cleanup retains the same concrete or forwarded operand as the acquisition. */
	public function __construct(lowered_descriptor|string $descriptor, ?string $private_range = null)
	{
		$this->provider = lowered_descriptor::operand($descriptor);
		$operation = $private_range === null ? physical_operation::retire : physical_operation::discard;
		$binding = Physical_Resolver::resolve($operation, physical_target::descriptor, $this->provider->name, private_range: $private_range);
		if ($binding->private_range === null) {
			$this->companion = null;
		}
		elseif ($this->provider->role === descriptor_role::element) {
			$this->companion = lowered_descriptor::range($binding->private_range);
			if ($this->companion->slot !== $this->provider->slot) {
				throw new \LogicException('Mismatched private discard range');
			}
		}
		else {
			$this->companion = lowered_descriptor::operand($binding->private_range);
		}
	}
}

/**
 * Activate a destructor after default construction at this position in the lexical body.
 * Stage 3: arm the lexical guard only after the slot becomes live.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OWNERSHIP)]
#[Responsibilities(Responsibility::LIFETIME, Responsibility::CLEANUP)]
#[MigrationPending('M08')]
final class lowered_cleanup_local
{
	/** PROPERTIES */
	public private(set) string $name;
	public private(set) lowered_destructor|builtin_drop|lowered_cursor_contract|native_destructor|inline_member_reset|lowered_descriptor_drop $destructor;
	public private(set) scalar_place $receiver;
	public private(set) bool $finish_members;
	public private(set) ?scalar_place $present;
	public private(set) bool $clear_presence;

	/** CONSTRUCTOR */
	/** Only the final guarded action retires the shared presence flag. */
	public function __construct(lowered_destructor|builtin_drop|lowered_cursor_contract|native_destructor|inline_member_reset|lowered_descriptor_drop $destructor,
		scalar_place $receiver, bool $finish_members = false, ?scalar_place $present = null, bool $clear_presence = true,
		public private(set) bool $activate_result = false, public private(set) bool $unpublished_buffer = false)
	{
		$this->clear_presence = $clear_presence;
		$this->name = $receiver->name;
		$this->destructor = $destructor;
		$this->receiver = $receiver;
		$this->finish_members = $finish_members;
		$this->present = $present;
	}

	/** METHODS */
	public function type_name(): string
	{
		if ($this->destructor instanceof native_destructor) return $this->receiver->type;
		if ($this->destructor instanceof inline_member_reset) return 'reset.' . $this->destructor->value;
		if ($this->destructor instanceof lowered_cursor_contract) return 'cursor.' . $this->destructor->name;
		if ($this->destructor instanceof lowered_descriptor_drop) return 'descriptor.' . $this->destructor->descriptor;
		return $this->destructor instanceof builtin_drop ? $this->destructor->value : ($this->finish_members ? 'finish.' : '') . $this->destructor->record;
	}

	/** STATIC METHODS */
	/** Register an initialized owned slot using its published storage recipe or existing built-in drop. */
	public static function owned_storage(scalar_place $receiver): self
	{
		$binding = Physical_Resolver::resolve(physical_operation::retire, physical_target::owned, $receiver->type);
		return new self($binding->primitive, $receiver);
	}
}

/**
 * Run a prepared cleanup now when a live record changes state.
 * Stage 3: retain reverse cleanup order on ordinary and projected exits.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OWNERSHIP)]
#[Responsibilities(Responsibility::CLEANUP, Responsibility::LIFETIME)]
#[MigrationPending('M08')]
final class lowered_record_reset implements lowered_operation
{
	public private(set) lowered_cleanup_local $cleanup;

	public function __construct(lowered_cleanup_local $cleanup)
	{
		$this->cleanup = $cleanup;
	}

	public function may_throw(): bool
	{
		return false;
	}
}

/**
 * Throw a new root exception with its prepared literal message and authored construction origin.
 * Stage 3: preserve prepared constructor inputs and message when building the root exception.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXCEPTIONS)]
#[Responsibilities(Responsibility::CONSTRUCTION, Responsibility::CONTROL_FLOW)]
#[MigrationPending('M11')]
final class lowered_throw implements lowered_operation
{
	/** PROPERTIES */
	public private(set) bool $catalog_failure;
	public private(set) string $message;
	public private(set) string $file;
	public private(set) int $line /** uint32 */;

	/** CONSTRUCTOR */
	/** Preserve the exception construction site even when the throw spans multiple lines. */
	public function __construct(ast_throw_statement $s)
	{
		$e = $s->operation->operand;
		if (!self::literal_root($e) || count($e->arguments) !== 1) Scalar_Lowering::unsupported($s);
		$this->catalog_failure = $e->lexical_root()->type_availability->catalog_failures;
		$this->message = $e->arguments[0]->bytes();
		$this->file = $e->source()->logical_path ?? $e->source()->path;
		$this->line = $e->source()->location($e->byte_start())->line;
	}

	/** METHODS */
	public function may_throw(): bool
	{
		return true;
	}

	/** STATIC METHODS */
	/** Nullable roots and derived owners share the exception slot but cannot use the literal factory. */
	public static function literal_root(ast_expression $operand): bool
	{
		return $operand instanceof ast_new_expression && $operand->type_def() === type_registry::exception()
			&& ($operand->arguments[0] ?? null) instanceof ast_string_expression;
	}
}

/**
 * Transfer the fresh exact-root owner into the pending exception edge.
 * Stage 3: transfer the fresh owner exactly once into the pending exception.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXCEPTIONS)]
#[Responsibilities(Responsibility::LIFETIME, Responsibility::CONTROL_FLOW)]
#[MigrationPending('M11')]
final class lowered_root_throw implements lowered_operation
{
	public function __construct(public private(set) scalar_place $owner, public private(set) bool $catchable = true)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/**
 * Persistent lexical stack. Edges share the prefix of guards that was live at their origin.
 * Stage 3: retain shared guard prefixes when direct and projected exits diverge.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OWNERSHIP)]
#[Responsibilities(Responsibility::LIFETIME, Responsibility::CLEANUP)]
#[MigrationPending('M08')]
final readonly class lowered_live_guard
{
	public function __construct(public lowered_cleanup_local $local, public ?self $previous)
	{
	}
}

/**
 * An exit describes the live guards down to (but excluding) each destination's stack.
 * Stage 3: stop each unwind at its own destination depth and preserve transferred results.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OWNERSHIP)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::CLEANUP)]
#[MigrationPending('M08')]
final class lowered_cleanup_edge
{
	/** PROPERTIES */
	public private(set) object $step;
	private ?lowered_live_guard $live;
	private ?lowered_live_guard $stop;
	private ?lowered_live_guard $other_stop;
	public private(set) ?lowered_protection $protection;
	public ?lowered_label $unwind {
		get => $this->protection?->handler;
	}
	private ?scalar_place $published_record;

	/** CONSTRUCTOR */
	/** Snapshot the guard range and any destination published at this edge. */
	public function __construct(object $step, ?lowered_live_guard $live, ?lowered_live_guard $stop,
		?lowered_live_guard $other_stop, ?lowered_protection $protection, ?scalar_place $published_record = null)
	{
		// Both arms leave the same live prefix when they branch to the same lexical depth.
		if (($step instanceof lowered_branch) && ($step->yes->depth === $step->no->depth) && ($stop !== $other_stop)) {
			throw new \LogicException('Inconsistent branch cleanup at equal depth');
		}
		$this->step = $step;
		$this->live = $live;
		$this->stop = $stop;
		$this->other_stop = $other_stop;
		$this->protection = $protection;
		$this->published_record = $published_record;
	}

	/** METHODS */
	private function transfer_target(): ?scalar_place
	{
		if ($this->step instanceof lowered_exit && $this->step->kind === scalar_return::record_transfer_out) return $this->step->value;
		return $this->published_record;
	}

	/** Guards disarmed after record construction or return commits. */
	public function transferred(): \Generator
	{
		$target = $this->transfer_target();
		if ($target === null) return;
		for ($node = $this->live; $node !== $this->stop; $node = $node->previous) {
			if (self::transfers($node->local, $target)) yield $node->local;
		}
	}

	/** Expand ordered destruction only for consumers that explicitly emit or inspect it.
	 * @return lowered_cleanup_local[]
	 */
	public function actions(bool $otherwise = false): array
	{
		$actions = [];
		$stop = $otherwise ? $this->other_stop : $this->stop;
		$kind = !$otherwise && $this->step instanceof lowered_exit ? $this->step->kind : null;
		$target = $otherwise ? null : $this->transfer_target();
		for ($node = $this->live; $node !== $stop; $node = $node->previous) {
			if ($target !== null && self::transfers($node->local, $target)) continue;
			if ($kind === scalar_return::record_transfer && $node->local->receiver === $this->step->value) continue;
			$actions[] = $node->local;
		}
		return $actions;
	}

	/**
	 * A failed return keeps the enclosing handler's live prefix until its finalizer runs.
	 * @return lowered_cleanup_local[] Actions in destruction order.
	 */
	public function failure_actions(): array /** list<lowered_cleanup_local> */
	{
		return $this->actions($this->step instanceof lowered_exit);
	}

	/** Abandoning a suspended frame retires every armed lexical slot.
	 * @return list<lowered_cleanup_local>
	 */
	public function suspension_actions(): array
	{
		$actions = [];
		for ($node = $this->live; $node !== null; $node = $node->previous) $actions[] = $node->local;
		return $actions;
	}

	/** STATIC METHODS */
	private static function transfers(lowered_cleanup_local $local, scalar_place $target): bool
	{
		return ($local->destructor instanceof lowered_destructor || $local->destructor instanceof inline_member_reset || $local->destructor instanceof lowered_descriptor_drop)
			&& ($local->receiver === $target || $local->receiver->aggregate === $target);
	}

	/** @param lowered_cleanup_local[] $actions */
	public static function names(array $actions): string
	{
		return '[' . implode(', ', array_map(static fn($v) => $v->name . ':' . $v->type_name(), $actions)) . ']';
	}
}

/**
 * Resolve the live guard range for each exit before either target runs.
 * Stage 3: settle guard ranges before reusing backing storage for disjoint lifetimes.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OWNERSHIP)]
#[Responsibilities(Responsibility::CLEANUP, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M08')]
final class Cleanup_Planner
{
	private ?lowered_live_guard $live = null;
	/** @var list<?lowered_live_guard> Live stack at entry to each lexical region. */
	private array $regions = [];
	/** @var list<lowered_protection> Innermost exceptional successor retains its enclosing scope. */
	private array $handlers = [];
	/** @var array<string,lowered_cleanup_local> Exact guards of non-escaping copies. */
	private array $scoped_scratch = [];
	/** @var array<string,string> Backing place for each already visited scratch guard. */
	private array $scratch_backing = [];
	/** @var string[] First backing at each simultaneous guard depth. */
	private array $scratch_pool /** list<string> */ = [];
	/** @var int[] Live scratch prefix at each lexical region entry. */
	private array $scratch_marks /** list<uint32> */ = [];
	private int $scratch_depth /** uint32 */ = 0;

	/** A transfer within the current region leaves all its guards live. */
	private function destination(int $depth): ?lowered_live_guard
	{
		return $depth >= count($this->regions) ? $this->live : $this->regions[$depth];
	}

	/**
	 * A scalar body can acquire a temporary during its final expression even without an owning block.
	 * Publish an explicit return only when an outermost guard still needs that exit.
	 * Stage 3: settle exits for concrete and shared bodies before assigning reusable slots.
	 */
	#[Migrated('M11')]
	#[Action('cleanup_edges')]
	#[Consumes(Contract::PHYSICAL_PLAN)]
	#[Produces(Contract::PHYSICAL_PLAN)]
	public function finish(scalar_function $function): void
	{
		$this->scoped_scratch = $function->scoped_scratch;
		$function->instructions = $this->body($function->instructions);
		$function->publish_scratch($this->scratch_backing);
		if ($this->live === null || $function->return_kind === scalar_return::unreachable) return;
		$exit = new lowered_exit($function->signature, $function->return_kind, $function->return_value ?? 0);
		$function->instructions[] = $this->body([$exit])[0];
		$function->return_kind = scalar_return::unreachable;
		unset($function->return_value);
	}

	/** A guarded scratch reservation expires only when its enclosing lexical region retires. */
	private function assign_scratch(string $name): void
	{
		if (isset($this->scratch_backing[$name])) throw new \LogicException('Repeated scratch acquisition guard');
		$depth = $this->scratch_depth++;
		$this->scratch_backing[$name] = $this->scratch_pool[$depth] ??= $name;
	}

	/** @param object[] $steps @return object[] Attach obligations at the execution point where the edge originates. */
	public function body(array $steps): array
	{
		foreach ($steps as $i => $step) {
			$live = $stop = $other_stop = $this->live;
			$unwind = null;
			$published_record = null;
			if ($step instanceof structured_for) $step->body = $this->body($step->body);
			elseif ($step instanceof structured_region) $steps[$i] = new structured_region($step->role, $this->body($step->steps));
			elseif ($step instanceof structured_logical) $steps[$i] = new structured_logical($step->and, $this->body($step->left),
				$this->body($step->right), $step->rhs, $step->yes, $step->no);
			elseif ($step instanceof structured_if) {
				$test = $step->test instanceof structured_logical ? $this->body([$step->test])[0] : $step->test;
				$steps[$i] = new structured_if($test, $this->body($step->body));
			}
			elseif ($step instanceof lowered_protection) {
				if ($step->enter) $this->handlers[] = $step;
				else array_pop($this->handlers);
			}
			elseif ($step instanceof lowered_region) {
				$this->regions[] = $live;
				if ($this->scoped_scratch) $this->scratch_marks[] = $this->scratch_depth;
			}
			elseif ($step instanceof lowered_cleanup_local) {
				if ($this->regions && ($this->scoped_scratch[$step->name] ?? null) === $step) $this->assign_scratch($step->name);
				$this->live = new lowered_live_guard($step, $live);
			}
			elseif ($step === lowered_scope::leave || $step instanceof lowered_scope_publish_record) {
				if ($step instanceof lowered_scope_publish_record) {
					$published_record = $step->record;
					$steps[$i] = $step = lowered_scope::leave;
				}
				$this->live = $stop = array_pop($this->regions);
				if ($this->scoped_scratch) $this->scratch_depth = array_pop($this->scratch_marks);
			}
			elseif ($step instanceof structured_continue) $stop = $this->destination($step->update->depth);
			elseif ($step instanceof lowered_jump) $stop = $this->destination($step->target->depth);
			elseif ($step instanceof lowered_branch) {
				$stop = $this->destination($step->yes->depth);
				$other_stop = $this->destination($step->no->depth);
			} elseif ($step instanceof lowered_exit || ($step instanceof lowered_operation && $step->may_throw())) {
				$may_throw = $step->may_throw();
				$unwind = $may_throw ? (end($this->handlers) ?: null) : null;
				// Depth zero is still inside the function. Only a local handler retains its prefix.
				$stop = $step instanceof lowered_exit || $unwind === null ? null : $this->destination($unwind->handler->depth);
				if ($step instanceof lowered_exit && $may_throw) {
					$other_stop = $unwind === null ? null : $this->destination($unwind->handler->depth);
				}
				// A nonthrowing transfer needs no edge if every remaining guard belongs to its receiver.
				if ($step instanceof lowered_exit && $step->kind === scalar_return::record_transfer) {
					while ($stop !== $live && $live->local->receiver === $step->value && $other_stop === $live) {
						$other_stop = $live = $live->previous;
					}
				}
			} elseif (!$step instanceof lowered_operation && !$step instanceof lowered_label) {
				throw new \LogicException('Unclassified cleanup effect: ' . $step::class);
			}
			if ($live !== $stop || $live !== $other_stop || $unwind !== null) {
				$steps[$i] = new lowered_cleanup_edge($step, $live, $stop, $other_stop, $unwind, $published_record);
			}
		}
		return $steps;
	}
}
