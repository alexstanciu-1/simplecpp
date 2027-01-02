<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/delivery.php';

require_once __DIR__ . '/scratch.php';
require_once __DIR__ . '/scratch_frame.php';

require_once __DIR__ . '/construction.php';

require_once __DIR__ . '/destinations.php';

require_once __DIR__ . '/implementations.php';

require_once __DIR__ . '/lowering.php';
require_once __DIR__ . '/control_ir.php';
require_once __DIR__ . '/projection_binding.php';
require_once __DIR__ . '/instructions.php';

/**
 * Scalar instructions produce i64 values. Direct calls can also borrow i64 places.
 * Stage 3: keep one primitive vocabulary and failure classification for concrete and shared instructions.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::PHYSICAL_RESOLUTION)]
#[MigrationPending('M03')]
enum scalar_opcode: string
{
	case file_enter = 'file.enter';
	case file_try = 'file.try';
	case file_finish = 'file.finish';
	case float_add = 'add.f64';
	case float_subtract = 'sub.f64';
	case float_multiply = 'mul.f64';
	case float_compare = 'order.checked.f64';
	case float_divide = 'div.checked.f64';
	case float_power = 'power.checked.f64';
	case float_remainder = 'rem.checked.f64';
	case float_floor_remainder = 'rem.floor.checked.f64';
	case integer_true_divide = 'div.true.i64';
	case integer_floor_divide = 'div.floor.i64';
	case integer_floor_remainder = 'rem.floor.i64';
	case integer_power = 'power.checked.i64';
	case integer_to_float = 'itof.f64';
	case float_to_integer = 'ftoi.checked';
	case truncate_integer = 'truncate.integer';
	case shift_left = 'shift.left';
	case shift_right = 'shift.right';
	case is_zero = 'zero.i64';
	case sign = 'sign.i64';
	case each_bound = 'check.each_bound';
	case worker_limit = 'check.worker_limit';
	case segment_next = 'advance.segment';
	case segment_string_key = 'string_key.segment';
	case segment_key = 'key.segment';
	case segment_value = 'value.segment';
	case segment_size = 'count.segment';
	case segment_read = 'read.segment';
	case segment_write = 'write.segment';
	case pending_matches = 'match.pending';
	case pending_rethrow = 'rethrow.pending';
	case exit_check = 'check.entry_exit';
	case error_init = 'init.error_storage';
	case error_assign = 'assign.error_storage';
	case error_require = 'require.exception';
	case error_make = 'make.exception';
	case error_same = 'same.exception';
	case error_owner_same = 'same.exception.owner';
	case error_throw = 'throw.exception';
	case error_file = 'file.exception';
	case error_line = 'line.exception';
	case error_present = 'present.exception';
	case error_observe = 'observe.exception';
	case error_lock = 'lock.exception';
	case error_message = 'message.exception';
	case result_success = 'success.result';
	case result_failure = 'failure.result';
	case result_alternate = 'result.alternate';
	case result_set_alternate = 'result.set_alternate';
	case result_present = 'present.result';
	case optional_collection_payload = 'borrow_payload.optional_collection';
	case result_copy_payload = 'copy_payload.result';
	case result_payload = 'payload.result';
	case result_error = 'error.result';
	case carrier_checked = 'extract.checked.carrier';
	case union_require = 'union.require';
	case coalesce_checked = 'coalesce.checked.fallback';
	case box_append = 'append_integer.box';
	case box_size = 'count.box';
	case box_has_index = 'has_index.box';
	case box_floating = 'float64_bits.box';
	case box_lookup = 'lookup.box';
	case box_lookup_index = 'lookup_index.box';
	case box_to_string = 'extract_string.box';
	case box_boolean = 'boolean.box';
	case box_null = 'null.box';
	case box_string = 'string.box';
	case box_assign = 'assign.box';
	case box_set_index = 'set_index.box';
	case box_read_index = 'read_index.box';
	case box_container = 'container.box';
	case box_integer = 'integer.box';
	case box_copy = 'copy.box';
	case box_read = 'read_integer.box';
	case box_set = 'set_integer.box';
	case box_extract = 'extract_integer.box';
	case owner_present = 'present.owner';
	case owner_same = 'same.owner';
	case echo_int = 'echo.i64';
	case echo_uint = 'echo.u64';
	case echo_php_bool = 'echo.php_bool';
	case byte_push = 'push.byte.string';
	case byte_append = 'append.range.string';
	case view_find = 'find.bytes.view';
	case view_matches = 'matches.bytes.view';
	case view_slice = 'slice.bytes.view';
	case buffer_view = 'borrow.bytes.buffer';
	case append_bytes = 'append.bytes.buffer';
	case view_string = 'construct.string.view';
	case byte_view = 'borrow.bytes.string';
	case view_size = 'size.bytes.view';
	case view_at = 'at.bytes.view';
	case string_at = 'at.byte.string';
	case string_set = 'set.byte.string';
	/** Normalized word, physical bit width and signedness. */
	case checked_integer = 'checked.integer';
	case string_truth = 'truth.string';
	case string_size = 'size.string';
	case string_compare = 'compare.string';
	case bytes_zero = 'zero.bytes';
	case bytes_copy = 'copy.bytes';
	case bytes_contains = 'contains.bytes';
	case bytes_index = 'select.checked.bytes';
	case byte_store = 'store.byte';
	case byte_load = 'load.byte';
	case hash_init = 'init.hash';
	case hash_copy = 'copy.hash';
	case hash_read = 'read.hash';
	case hash_probe = 'probe.hash';
	case hash_append = 'append.hash';
	case hash_remove = 'remove.hash';
	case hash_lock = 'lock.hash';
	case hash_begin_live = 'begin_live.hash';
	case hash_next_live = 'next_live.hash';
	case hash_prune = 'prune.hash';
	case hash_size = 'size.hash';
	case hash_has = 'has.hash';
	case hash_has_value = 'has_value.hash';
	case hash_at = 'at.hash';
	case hash_insert_record = 'insert.hash';
	case hash_reserve = 'reserve.hash';
	case hash_take = 'take.hash';
	case hash_select = 'select.hash';
	case hash_absent = 'require_absent.hash';
	case hash_set = 'set.hash';
	case hash_limit = 'iteration_limit.hash';
	case hash_next_value = 'iteration_value.hash';
	case hash_next = 'iteration_next.hash';
	case vector_init = 'init.vector.i64';
	case vector_append = 'append.vector.i64';
	case vector_read_string = 'read_string.vector';
	case vector_at = 'at.vector.i64';
	case vector_set = 'set.vector.i64';
	case collection_assign = 'assign.collection';
	/** Consume a private source and release the replaced value before the next operation. */
	case collection_move_replace = 'move.replace.collection';
	case nullable_take = 'take.nullable_payload';
	case sequence_size = 'size.sequence';
	case sequence_has = 'has.sequence';
	case sequence_capacity = 'capacity.sequence';
	case sequence_remove = 'remove.sequence';
	case vector_size = 'size.vector.i64';
	case vector_next = 'next.vector.i64';
	case vector_copy = 'copy.vector.i64';
	case vector_pack = 'snapshot.vector.i64';
	case pack = 'pack.i64';
	case pack_copy = 'copy.pack.i64';
	case pack_size = 'count.pack.i64';
	case pack_at = 'at.pack.i64';
	case pack_set = 'set.pack.i64';
	case wrapping_add = 'add.wrap.i64';
	case wrapping_subtract = 'sub.wrap.i64';
	case wrapping_multiply = 'mul.wrap.i64';
	case add = 'add.i64';
	case subtract = 'sub.i64';
	case multiply = 'mul.i64';
	case bit_and = 'and.i64';
	case bit_or = 'or.i64';
	case bit_xor = 'xor.i64';
	case call = 'call.i64';
	case await_child = 'await.child.i64';
	case wait_child = 'wait.child.i64';
	case timer = 'await.timer';
	case argument_count = 'argument_count.i64';

	public function is_error_operation(): bool
	{
		return $this === self::optional_collection_payload || str_starts_with($this->name, 'error_') || str_starts_with($this->name, 'result_') || str_starts_with($this->name, 'pending_');
	}

	public function is_boxed(): bool
	{
		return str_ends_with($this->value, '.box');
	}

	public function is_hash(): bool
	{
		return match ($this) {
			self::hash_take, self::hash_init, self::hash_copy, self::hash_insert_record, self::hash_reserve, self::hash_select, self::hash_read, self::hash_probe, self::hash_append, self::hash_remove, self::hash_begin_live, self::hash_next_live, self::hash_lock, self::hash_prune, self::hash_size, self::hash_has, self::hash_has_value, self::hash_at, self::hash_absent, self::hash_set, self::hash_limit, self::hash_next_value, self::hash_next => true,
			default => false,
		};
	}

	/** Identify operations that require an exceptional cleanup edge. */
	public function may_throw(): bool
	{
		return match ($this) {
			self::float_compare, self::float_divide, self::float_power, self::float_remainder, self::float_floor_remainder, self::integer_true_divide, self::integer_floor_divide, self::integer_floor_remainder, self::integer_power, self::string_truth, self::file_try, self::segment_string_key, self::segment_key, self::segment_value, self::each_bound, self::worker_limit, self::segment_read, self::segment_write, self::error_file, self::exit_check, self::pending_rethrow, self::error_assign, self::error_lock, self::error_make, self::error_require, self::error_throw, self::error_message, self::result_success, self::result_failure, self::result_copy_payload, self::optional_collection_payload, self::result_payload, self::box_append, self::box_size, self::box_has_index, self::box_lookup, self::box_lookup_index, self::box_to_string, self::box_set_index, self::box_read_index, self::box_string, self::coalesce_checked, self::union_require, self::carrier_checked, self::box_container, self::box_set, self::box_extract, self::box_read, self::hash_begin_live, self::hash_next_live, self::hash_lock, self::hash_prune, self::hash_insert_record, self::hash_reserve, self::hash_select, self::hash_read, self::hash_probe, self::hash_append, self::hash_remove, self::hash_at, self::hash_copy, self::hash_absent, self::hash_set, self::hash_next_value, self::hash_next, self::bytes_index, self::collection_assign, self::vector_append, self::vector_read_string, self::vector_at, self::vector_set, self::vector_pack, self::vector_copy, self::await_child, self::wait_child, self::timer, self::byte_push, self::byte_append, self::append_bytes, self::view_string, self::view_find, self::view_matches, self::view_slice, self::view_at, self::string_at, self::string_set, self::checked_integer, self::float_to_integer, self::shift_left, self::shift_right, self::echo_int, self::echo_uint, self::echo_php_bool, self::call, self::argument_count, self::pack, self::pack_copy, self::pack_at, self::pack_set => true,
			self::float_add, self::float_subtract, self::float_multiply,
			self::wrapping_add, self::wrapping_subtract, self::wrapping_multiply, self::truncate_integer,
			self::file_enter, self::file_finish, self::integer_to_float, self::is_zero, self::sign, self::segment_next, self::segment_size, self::error_line, self::error_present, self::pending_matches, self::error_same, self::error_owner_same, self::error_observe, self::error_init, self::result_present, self::result_alternate, self::result_set_alternate, self::result_error, self::box_floating, self::box_assign, self::collection_move_replace, self::nullable_take, self::box_boolean, self::box_null, self::box_copy, self::box_integer, self::hash_take, self::hash_has, self::hash_has_value, self::hash_size, self::hash_init, self::hash_limit, self::bytes_contains, self::bytes_zero, self::bytes_copy, self::byte_load, self::byte_store, self::vector_init, self::sequence_size, self::sequence_has, self::sequence_capacity, self::sequence_remove, self::vector_size, self::vector_next, self::owner_present, self::owner_same, self::byte_view, self::buffer_view, self::view_size, self::string_size, self::string_compare, self::pack_size, self::add, self::subtract, self::bit_and, self::bit_or, self::bit_xor, self::multiply => false,
		};
	}
}

/**
 * Register names denote earlier i64 definitions. PHP integers denote immediate i64 values.
 * Stage 3: preserve operand order and explicit call targets when sharing instruction construction.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::PHYSICAL_RESOLUTION, Responsibility::ARGUMENTS)]
#[MigrationPending('M03')]
final class scalar_instruction implements lowered_operation
{
	/** PROPERTIES */
	public private(set) scalar_opcode $op;
	public private(set) string $result;
	/** @var (int|string|scalar_place)[] Borrowed places belong to the enclosing function. */
	public private(set) array $arguments /** list<int|string|scalar_place> */;
	/** Non-owning reference to the selected physical signature. */
	public private(set) ?scalar_signature $callee;
	/** Non-owning reference to the caller's method slot or callback pointer. */
	public private(set) ?scalar_place $indirect;
	/** Non-owning reference to the unit's record destructor. */
	public private(set) ?lowered_destructor $record_drop;
	public private(set) bool $load_target;
	/** Acquire backing before invocation and release it on failure before propagating. */
	public private(set) bool $staged_result;

	/** CONSTRUCTOR */
	/**
	 * Qualify the invocation before publishing the instruction to the enclosing body.
	 * @param (int|string|scalar_place)[] $arguments
	 */
	public function __construct(scalar_opcode $op, string $result, array $arguments /** list<int|string|scalar_place> */,
		?scalar_signature $callee, ?scalar_place $indirect = null, ?lowered_destructor $record_drop = null,
		bool $staged_result = false, public private(set) ?lowered_integer_width $width = null)
	{
		$shift = $op === scalar_opcode::shift_left || $op === scalar_opcode::shift_right;
		$cast = $op === scalar_opcode::checked_integer || $op === scalar_opcode::float_to_integer || $op === scalar_opcode::truncate_integer;
		if (($shift || $cast) !== ($width !== null)) throw new \LogicException('Mismatched integer width');
		if ($width !== null && (count($arguments) !== ($shift ? 2 : 1) || ($cast && $width->descriptor)
			|| ($op === scalar_opcode::truncate_integer && $width->bits === 64))) {
			throw new \LogicException('Invalid integer width instruction');
		}
		$this->op = $op;
		$this->result = $result;
		$this->arguments = $arguments;
		$this->callee = $callee;
		$this->indirect = $indirect;
		$this->record_drop = $record_drop;
		if (($op === scalar_opcode::call) && ($callee === null)) {
			throw new \LogicException('Missing physical call signature');
		}
		if ($op === scalar_opcode::call) {
			if (!array_is_list($arguments) || count($arguments) !== count($callee->input_sources))
				throw new \LogicException('Mismatched physical operand count');
			foreach ($callee->address_inputs as $index => $address) {
				if ($address && is_int($arguments[$index] ?? 0)) throw new \LogicException('Missing physical input address');
			}
			if ($result === '' && ($callee->result_transport === physical_result_transport::indirect
				|| $callee->result_transport === physical_result_transport::compact_indirect || $callee->direct_task_staging()))
				throw new \LogicException('Missing indirect result operand');
		}
		if (($op === scalar_opcode::call) && ($indirect !== null))
		{
			if ($callee->shared) {
				throw new \RuntimeException('runtime_2 shared indirect call');
			}
			$this->load_target = match (true) {
				$indirect->type === 'method' => true,
				($indirect->type === 'callback') && $callee->synchronous_named_callback => false,
				default => throw new \RuntimeException('runtime_2 unsupported indirect call'),
			};
		}
		else {
			$this->load_target = false;
		}
		if ($staged_result && (($op !== scalar_opcode::call) || !$callee?->shared || ($callee->output !== 'element')
			|| $callee->void || ($indirect !== null))) {
			throw new \LogicException('Unqualified shared scratch call result');
		}
		$this->staged_result = $staged_result;
	}

	/** METHODS */
	public function may_throw(): bool
	{
		return $this->op->may_throw() || ($this->op === scalar_opcode::result_error && ($this->arguments[2] ?? 0) === 1);
	}
}

/**
 * An owned closure stores the static element descriptor beside the captured bytes.
 * Stage 3: keep the element descriptor beside the owned bytes through capture destruction.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CLOSURES)]
#[Responsibilities(Responsibility::DESCRIPTORS, Responsibility::LIFETIME)]
#[MigrationPending('M13')]
final class lowered_capture_descriptor implements lowered_operation
{
	public function __construct(public private(set) scalar_place $slot, public private(set) string $descriptor,
		public private(set) bool $load)
	{
	}

	public function may_throw(): bool
	{
		return false;
	}
}

/**
 * An enclosing arm that must remain active when writing through an earlier projection.
 * Stage 3: retain the selected arm until write-back through a previously projected place.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::DESTINATIONS)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::LIFETIME)]
#[MigrationPending('M07')]
final class lowered_union_selection
{
	public function __construct(public private(set) scalar_place $active, public private(set) int $member,
		public private(set) ?self $parent)
	{
	}
}

/**
 * Local or borrowed i64 storage. Only loads produce values that can be used as arithmetic operands.
 * Stage 3: preserve slot identity, aggregate ancestry and borrow origins across projections.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::STORAGE)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::REPRESENTATIONS)]
#[MigrationPending('M08')]
final class scalar_place
{
	/** PROPERTIES */
	public private(set) string $name;
	/** The selected owner family determines which layout the target must supply for a transfer. */
	public private(set) physical_transfer_layout $transfer_layout;
	public private(set) ?string $buffer = null;
	public private(set) ?string $cursor_producer = null;
	public private(set) bool $sparse = false;
	public private(set) ?exact_owner $exact_owner = null;
	private ?buffer_policy $policy = null;
	public bool $wide_header {
		get => $this->policy?->wide ?? false;
	}
	public int $inline_slots {
		get => $this->policy?->slots ?? 0;
	}

	/** CONSTRUCTOR */
	/** Bind intrinsic text owners immediately. Sequence projections supply their buffer layout separately. */
	public function __construct(string $name, public private(set) string $type = 'i64', public private(set) bool $global = false, public private(set) ?self $aggregate = null,
		public private(set) ?lowered_union_selection $union_selection = null, public private(set) ?string $owner_global_service = null,
		public private(set) bool $collection_global = false)
	{
		$this->transfer_layout = match ($type) {
			'string' => physical_transfer_layout::text,
			'text_builder' => physical_transfer_layout::builder,
			'string_parts_builder' => physical_transfer_layout::parts,
			default => physical_transfer_layout::buffer,
		};
		$this->name = $name;
	}

	/** METHODS */
	public function bind_cursor(string $producer): void
	{
		if ($this->type !== 'cursor_frame' || $this->cursor_producer !== null) {
			throw new \LogicException('Cursor storage already bound or invalid');
		}
		$this->cursor_producer = $producer;
	}

	public function bind_exact_owner(exact_owner $contract): void
	{
		if ($this->exact_owner) throw new \LogicException('Owner contract already settled');
		$this->exact_owner = $contract;
	}

	public function bind_policy(bool $wide, int $slots): void
	{
		if (!$this->policy) $this->policy = new buffer_policy($wide, $slots);
		elseif ($this->policy->wide !== $wide || $this->policy->slots !== $slots)
			throw new \LogicException('Conflicting buffer storage policies');
	}

	/** The layout belongs to this typed place, never to its object bytes. */
	public function bind_buffer(string $slot, bool $sparse = false): void
	{
		if (($this->buffer !== null) && (($slot !== $this->buffer) || ($sparse !== $this->sparse))) {
			throw new \LogicException('Conflicting buffer layout');
		}
		if ($sparse) $this->transfer_layout = physical_transfer_layout::sparse;
		$this->sparse = $sparse;
		$this->buffer = $slot;
		$this->bind_policy(compact_buffer::wide($slot), compact_buffer::extent($slot));
	}
}

/**
 * Snapshot a place at this point in the instruction stream.
 * Stage 3: snapshot direct and projected places at the same evaluation point.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXPRESSIONS)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::REPRESENTATIONS)]
#[MigrationPending('M06')]
final class scalar_load implements lowered_operation
{
	/** PROPERTIES */
	public private(set) string $result;
	public private(set) ?int $narrow_bits /** uint8 */;
	public private(set) bool $sign_extend;
	public private(set) scalar_place $place;

	/** CONSTRUCTOR */
	public function __construct(string $result, scalar_place $place)
	{
		$this->result = $result;
		$this->place = $place;
		$this->narrow_bits = lowered_slot_layout::narrow_bits($place->type);
		$this->sign_extend = $this->narrow_bits !== null && $place->type[0] === 'i';
	}

	/** METHODS */
	public function may_throw(): bool
	{
		return false;
	}
}

/**
 * Publish a previously evaluated value to the selected place.
 * Stage 3: write the captured value to the selected place without repeating either evaluation.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::ASSIGNMENTS)]
#[Responsibilities(Responsibility::STORAGE)]
#[MigrationPending('M07')]
final class scalar_store implements lowered_operation
{
	public private(set) scalar_place $place;
	public private(set) ?int $narrow_bits /** uint8 */;
	public private(set) int|string $value /** int64|string */;

	public function __construct(scalar_place $place, int|string $value /** int64|string */)
	{
		$this->place = $place;
		$this->narrow_bits = lowered_slot_layout::narrow_bits($place->type);
		$this->value = $value;
	}

	public function may_throw(): bool
	{
		return false;
	}
}

/**
 * The entry boundary returns a native int. Ordinary scalar functions return i64.
 * Stage 3: retain entry, borrow and value conventions when sharing exit lowering.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::RETURNS)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::REPRESENTATIONS)]
#[MigrationPending('M11')]
enum scalar_return: string
{
	case record_transfer = 'return.transfer';
	case record_transfer_out = 'return.transfer.out';
	case unreachable = 'unreachable';
	case absent = 'return.void';
	case result = 'return.result';
	case sequence_transfer = 'return.sequence.transfer';
	case string = 'return.string';
	case string_transfer = 'return.string.transfer';
	case owner = 'return.owner';
	case integer = 'return.i64';
	case reference = 'return.ref.i64';
	case checked = 'return.checked_exit';
	case proven = 'return.proven_exit';
}

/** The tagged ABI separates the ordinary status word from payload transport and alternative states. */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::FUNCTIONS)]
#[Responsibilities(Responsibility::SIGNATURES, Responsibility::REPRESENTATIONS)]
#[MigrationPending('M05')]
enum physical_result_transport
{
	case status;
	case value;
	case address;
	case indirect;
	case compact_word;
	case compact_indirect;

	/** STATIC METHODS */
	/** Select the result transport after binding the current signature and its payload convention. */
	public static function select(scalar_signature $s): self
	{
		if ($s->uses_element_result()) return self::status;
		if ($s->output === 'element') return self::indirect;
		if ($s->return_origin !== null) return self::address;
		if (lowered_word_result::tryFrom($s->output) !== null) return self::compact_word;
		if (isset(lowered_layout::INDIRECT_PAYLOADS[$s->output])) return self::compact_indirect;
		if ($s->root_exception_result || $s->boxed_result() || $s->string_result()
			|| in_array($s->output, ['text_builder', 'string_parts_builder'], true)
			|| isset(type_registry::NULLABLE_STORAGE[$s->output]) || $s->owner_result() || $s->record_result
			|| isset($s->buffers['result'])) return self::indirect;
		return $s->void ? self::status : self::value;
	}
}

/**
 * The callee and its users share the same lowered positional signature.
 * Stage 3: keep caller and callee in agreement on formal modes, descriptors and result storage.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::FUNCTIONS)]
#[Responsibilities(Responsibility::SIGNATURES, Responsibility::ARGUMENTS, Responsibility::DESCRIPTORS)]
#[MigrationPending('M05')]
final class scalar_signature
{
	use Lowering_Delivery;

	/** PROPERTIES */
	/** @var array<int,string> Producer identities for cursor parameters by position. */
	public private(set) array $cursor_inputs = [];
	public private(set) ?string $cursor_output = null;
	public private(set) bool $weak_identity_helper = false;
	public private(set) string $name;
	/** @var list<string> Value, writable place, readonly place, caller-owned native snapshot, or pack. */
	public private(set) array $inputs;
	/** @var bool[] Address transport by physical input position, including hidden operands. */
	public private(set) array $address_inputs /** list<bool> */ = [];
	public private(set) physical_result_transport $result_transport;
	/** @var array[] Physical order to source parameter, receiver, control or output and optional member path. */
	public private(set) array $input_sources /** list<array{int|string,?string}> */ = [];
	/** @var string[] Projected formals with no requested physical place, keyed by source position. */
	public private(set) array $omitted_inputs /** array<uint32,string> */ = [];
	/** @var lowered_descriptor[] Bound output field providers keyed by physical input position. */
	public private(set) array $output_fields /** array<uint32,lowered_descriptor> */ = [];
	public private(set) ?int $return_origin;
	public private(set) bool $void;
	/** @var array<int,string> Concrete record parameters indexed by position. */
	public private(set) array $parameter_types;
	/** @var array<int,string> Payload identities of erased owner parameters. */
	public private(set) array $owner_payloads;
	public private(set) string $output;
	/** @var array<int,int|string|null> Scalar words, string bytes or empty values keyed by parameter index. */
	public private(set) array $defaults;
	public private(set) ?int $variadic;

	public private(set) ?string $owner_result_payload;
	public private(set) bool $async;
	/** @var array<int,scalar_signature> */
	public private(set) array $callbacks;
	/** The callback contract can borrow a named entry using ordinary tagged delivery. */
	public private(set) bool $synchronous_named_callback;
	/** @var list<string> */
	public private(set) array $native_headers;
	public private(set) bool $record_result;
	/** @var array<int,string> */
	public private(set) array $default_symbols;
	public private(set) ?string $sequence_element;
	public private(set) ?lowered_record_table $record_table;
	/** A private caller slot stays alive until completion and owns the delivered payload. */
	public private(set) bool $task_slot;
	public private(set) bool $native_task_carrier;
	public private(set) bool $noreturn;
	public private(set) bool $static_method;
	/** Published native storage for a result written using ordinary native value operations. */
	public private(set) ?type_definition $native_result_storage;
	public private(set) ?shared_generic_plan $shared = null;
	/** @var array<string,scalar_place> Hidden typed targets keyed by the callee's requirements. */
	public private(set) array $specializations = [];
	/** @var array<string,lowered_integer_width> Compact Element inputs requiring a typed integer bridge. */
	public private(set) array $adapter_widths = [];
	/** @var physical_projection[] Descriptor demands in the bound convention, indexed by parameter name. */
	public private(set) array $projections /** array<string,physical_projection> */ = [];
	/** @var string[] Companion parameter by projected inline buffer or private delivery name. */
	public private(set) array $companions /** array<string,string> */ = [];
	/** Physical call after ordinary argument and receiver evaluation. */
	public private(set) ?scalar_signature $projected = null;
	/** Fresh result storage is inactive until this call returns normally. */
	public private(set) ?scalar_place $fresh_result = null;
	/** @var list<?lowered_descriptor> Optional providers retain their position even when absent. */
	public private(set) array $bindings = [];
	/** @var array<string,?string> Resolved provider identities by demand before positional delivery. */
	private array $providers = [];
	/** @var list<string> Value, borrow and snapshot modes selected for this binding. */
	private array $modes;
	/** @var list<array{int|string,?string}> Direct source and hidden parameter mapping. */
	private array $sources;
	/** @var array{string,bool,bool,?string} Shared result payload and ownership before call-site placement. */
	private array $delivery;
	/** @var array<string,string> The enclosing requirement key or direct definition selected at substitution. */
	private array $targets = [];
	/** @var array<string,array{int,bool}> Concrete element adapter representation by demand. */
	private array $widths = [];
	/** @var array<int,string> Physical callback adapters by input position. */
	public private(set) array $adapters = [];
	/** The enclosing symbolic body handles argument delivery. Each provider has its own binding. */
	public private(set) bool $forwarded = false;
	public private(set) string $result_slot = 'i64';
	/** A transparent managed record borrows its sole member's physical provider. */
	public private(set) bool $managed_output = false;
	public private(set) ?string $element_member = null;
	/** @var array<int,string> Field projection for each managed input, independent of the result. */
	public private(set) array $input_members = [];
	/** The source pack has an ordinary by-value authored vector slot. */
	public private(set) bool $authored_int_pack;

	/** CONSTRUCTOR */
	/**
	 * @param list<string> $inputs @param array<int,string> $parameter_types @param array<int,int|string|null> $defaults @param array<int,string> $owner_payloads @param array<int,scalar_signature> $callbacks @param string[] $native_headers
	 * @param array<int,string> $default_symbols @param array<int|string,string> $buffers
	 * @param array<int,true> $derived_exception_inputs Addressable derived exception parameters and the hidden receiver.
	 * @param array<int,true> $root_exception_inputs Caller-owned snapshots of exact-root exception parameters, including nullable slots.
	 */
	public function __construct(string $name, array $inputs, ?int $return_origin, bool $void, array $parameter_types = [], string $output = 'i64', array $defaults = [], ?int $variadic = null, array $owner_payloads = [], ?string $owner_result_payload = null, bool $async = false, array $callbacks = [], array $native_headers = [], bool $record_result = false, array $default_symbols = [], ?string $sequence_element = null, ?lowered_record_table $record_table = null, bool $native_task_carrier = false, bool $noreturn = false, bool $static_method = false, ?type_definition $native_result_storage = null, bool $task_slot = false, public private(set) array $buffers = [], public private(set) bool $c_linkage = false,
		public private(set) bool $caller_vector_segment = false, public private(set) bool $root_exception_result = false,
		public private(set) bool $lexical_owner_closure = false, public private(set) bool $synchronous_named_callable = false,
		bool $synchronous_named_callback = false, public private(set) array $derived_exception_inputs = [],
		public private(set) bool $internal_helper = false, public private(set) array $root_exception_inputs = [],
		public private(set) bool $staged_task_scalar = false, public private(set) bool $staged_task_record = false,
		public private(set) bool $staged_task_owner = false, public private(set) bool $staged_task_collection = false, bool $authored_int_pack = false)
	{
		$this->name = $name;
		$this->modes = $this->inputs = $inputs;
		foreach (array_keys($inputs) as $position) $this->input_sources[] = [$position, null];
		$this->sources = $this->input_sources;
		$this->return_origin = $return_origin;
		$this->void = $void;
		$this->parameter_types = $parameter_types;
		$this->owner_payloads = $owner_payloads;
		$this->output = $output;
		$this->defaults = $defaults;
		$this->variadic = $variadic;
		$this->authored_int_pack = $authored_int_pack;
		$this->owner_result_payload = $owner_result_payload;
		$this->async = $async;
		$this->callbacks = $callbacks;
		$this->synchronous_named_callback = $synchronous_named_callback;
		$this->native_headers = $native_headers;
		$this->record_result = $record_result;
		$this->default_symbols = $default_symbols;
		$this->sequence_element = $sequence_element;
		$this->record_table = $record_table;
		$this->task_slot = $task_slot;
		$this->native_task_carrier = $native_task_carrier;
		$this->noreturn = $noreturn;
		$this->static_method = $static_method;
		$this->native_result_storage = $native_result_storage;
		foreach (array_keys($inputs) as $position) $this->address_inputs[] = $this->address_input($position);
		$this->result_transport = physical_result_transport::select($this);
	}

	/** METHODS */
	/** A retained receiver control immediately precedes the receiver address. */
	public function receiver_control_input(): bool
	{
		return ($this->input_sources[count($this->inputs) - 2][0] ?? null) === 'control';
	}

	/** Hidden receiver operands follow written formals. A projected formal can supply several fields or none. */
	public function map_formals(int $count /** uint32 */): void
	{
		if (!$this->shared?->record) {
			$extra = count($this->inputs) - $count;
			if ($extra < 0 || $extra > 2) throw new \LogicException('Unmapped ordinary parameter');
			if ($extra === 2) $this->input_sources[$count] = ['control', null];
			if ($extra) $this->input_sources[$count + $extra - 1] = ['this', null];
			$this->sources = $this->input_sources;
			return;
		}
		$omitted = array_fill(0, $count, 'no projected place');
		foreach ($this->input_sources as [$index]) {
			if (!is_int($index)) continue;
			if ($index < 0 || $index >= $count) throw new \LogicException('Unmapped projected parameter');
			unset($omitted[$index]);
		}
		$this->omitted_inputs = $omitted;
	}

	/** A snapshot already owns its contents when the callee receives its address. */
	private function address_input(int $position /** uint32 */): bool
	{
		$kind = $this->inputs[$position];
		$slot = $this->parameter_types[$position] ?? 'i64';
		return match ($kind) {
			'value' => isset($this->root_exception_inputs[$position]) || isset($this->derived_exception_inputs[$position])
				|| isset($this->callbacks[$position]) || isset($this->owner_payloads[$position])
				|| $slot === 'string' || ($this->caller_vector_segment && $slot === 'segment'),
			'place', 'view', 'snapshot' => true,
			default => false,
		};
	}

	/** @param int[] $references Source positions that need distinct destination descriptors. */
	public function map_environment(int $arity /** uint32 */, int $captures /** uint32 */, array $references /** list<uint32> */): void
	{
		if ($arity + $captures + count($references) !== count($this->inputs)) throw new \LogicException('Invalid closure environment');
		for ($i = 0; $i < $captures; ++$i) $this->input_sources[$arity + $i] = ['capture', (string)$i];
		foreach ($references as $i => $index) {
			if ($index < 0 || $index >= $arity) throw new \LogicException('Missing closure reference input');
			$this->input_sources[$arity + $captures + $i] = ['destination', (string)$index];
		}
		$this->sources = $this->input_sources;
	}

	/** Bind fresh result construction to the supplied slot, cloning the projection before changing it. */
	public function construct_into(scalar_place $place): void
	{
		if ($this->projected?->managed_output) {
			$projection = clone $this->projected;
			$projection->construct_into($place);
			$this->projected = $projection;
			return;
		}
		if (!$this->shared || $this->fresh_result || $place->type !== $this->output || $place->aggregate || $place->global)
			throw new \LogicException('Invalid fresh result binding');
		if (isset($this->buffers['result'])) $place->bind_buffer($this->buffers['result']);
		$this->fresh_result = $place;
	}

	/** The caller already owns and guards every managed member of the destination. */
	public function project_fields(shared_generic_plan $plan, ast_function_declaration|generic_call_binding $fn): void
	{
		$template = $fn instanceof generic_call_binding ? $fn->generic_family->declaration() : $fn->shared_body;
		$physical = new self($plan->name, Scalar_Lowering::input_views($plan), null,
			$this->void || ($plan->ordinary_result === null && $template->return_type_def() instanceof record_type_definition
				&& !$plan->record?->initializes_owner()), output: $template->return_type_def() instanceof symbolic_nullable_type
					? 'ir_nullable_int64' : $this->output, buffers: $this->buffers,
			owner_result_payload: $plan->ordinary_result !== null ? $this->owner_result_payload : null,
			record_result: $plan->ordinary_result !== null && $this->record_result);
		$physical->bind_convention($plan);
		$physical->map_formals(count($template->parameters));
		$receiver = $fn instanceof generic_call_binding ? $fn->receiver : null;
		$values = $receiver ? compact_buffer::forward_values($receiver) : null;
		$physical->bind_providers($plan, $fn, $values?->type_def()->element_type);
		foreach ($template->parameters as $i => $parameter) {
			if (!$parameter->type_def() instanceof generic_parameter_type) continue;
			$type = $fn instanceof generic_call_binding ? $fn->parameter_type($i) : $fn->parameters[$i]->type_def();
			$physical->bind_input_member($i, $type);
		}
		foreach ($physical->input_sources as $position => [$source, $field]) {
			if ($source !== 'out') continue;
			$binders ??= record_projection::body_binders($template, $plan->record);
			$type = $template->return_type_def()->declaration->fields[$field]->type_def();
			$index = Physical_Storage::binding_position($type, $binders);
			$physical->output_fields[$position] = $physical->projected_binding($index);
		}
		foreach ($plan->record->fixed_references as $position => $kind) {
			if ($kind !== 'adapter') continue;
			[$source] = $physical->input_sources[$position];
			$type = $fn instanceof generic_call_binding ? $fn->parameter_type($source) : $fn->parameters[$source]->type_def();
			$physical->adapters[$position] = self::callback_adapter($type);
		}
		$this->projected = $physical;
	}

	/** Address shared definitions by their published symbol, regardless of the caller's substitution. */
	public function link_identity(): string
	{
		return $this->shared?->tagged_link_name() ?? $this->name;
	}

	/** Resolve descriptor order once against the current substitution, before attaching operands. */
	private function bind_convention(shared_generic_plan $plan): void
	{
		if ($plan->record !== null) $this->input_sources = $plan->record->places;
		$this->projections = $plan->projections();
		$this->companions = [];
		foreach ($this->projections as $name => $projection) {
			$kind = match ($projection->kind) {
				generic_projection::inline_buffer => generic_projection::inline_codec,
				generic_projection::delivery => generic_projection::element,
				default => null,
			};
			if ($kind !== null) {
				$companion = physical_projection::name_in($this->projections, $projection->slot, $kind);
				if ($companion !== null) $this->companions[$name] = $companion;
			}
		}
		$this->shared = $plan;
		$this->address_inputs = array_fill(0, count($this->input_sources), true);
		$this->result_transport = physical_result_transport::select($this);
	}

	/** Strings name enclosing parameters. A closed demand uses a concrete descriptor or an absent optional provider.
	 * @param list<string|lowered_descriptor|null> $providers */
	public function forward_providers(shared_generic_plan $plan, array $providers): void
	{
		$this->bind_convention($plan);
		$this->bind_operands($providers);
	}

	/** @param array<string|lowered_descriptor|null> $providers */
	private function bind_operands(array $providers /** list<string|lowered_descriptor|null> */): void
	{
		$this->forwarded = true;
		$this->bindings = array_map(static fn(string|lowered_descriptor|null $provider): ?lowered_descriptor =>
			$provider === null ? null : lowered_descriptor::operand($provider), $providers);
		$this->index_providers();
	}

	/** Keep the resolved demand independent of the operand order used by the encoder. */
	private function index_providers(): void
	{
		if (count($this->projections) !== count($this->bindings)) throw new \LogicException('Incomplete physical descriptor bindings');
		$this->providers = array_combine(array_keys($this->projections), array_map(
			static fn(?lowered_descriptor $provider): ?string => $provider?->name, $this->bindings));
		$this->delivery = [$this->output, $this->void, $this->managed_output, $this->owner_result_payload];
	}

	/** Check the selected delivery independently of the encoded operand list. */
	public function validate_transport(): void
	{
		if ($this->result_transport !== physical_result_transport::select($this))
			throw new \LogicException('Mismatched physical result transport');
		if (count($this->inputs) !== count($this->address_inputs) || count($this->inputs) !== count($this->input_sources))
			throw new \LogicException('Mismatched physical input count');
		foreach ($this->inputs as $index => $mode) {
			if (($this->address_inputs[$index] ?? null) !== ($this->shared !== null || $this->address_input($index)))
				throw new \LogicException('Mismatched physical input address');
		}
		if ($this->inputs !== $this->modes) throw new \LogicException('Mismatched physical input ownership');
		if ($this->input_sources !== ($this->shared?->record?->places ?? $this->sources))
			throw new \LogicException('Mismatched physical source mapping');
		if (!$this->shared) return;
		$plan = $this->shared;
		if (count($plan->inputs) !== count($this->inputs)) throw new \LogicException('Mismatched shared arity');
		if ($this->delivery !== [$this->output, $this->void, $this->managed_output, $this->owner_result_payload])
			throw new \LogicException('Mismatched physical result ownership');
		$demands = $plan->projections();
		if (array_keys($this->projections) !== array_keys($demands) || $this->projections != $demands)
			throw new \LogicException('Mismatched physical projection order');
		if (array_keys($this->providers) !== array_keys($demands) || !array_is_list($this->bindings))
			throw new \LogicException('Mismatched physical provider order');
		foreach (array_keys($demands) as $index => $name) {
			$provider = $this->bindings[$index];
			if ($this->providers[$name] !== $provider?->name)
				throw new \LogicException('Mismatched physical provider identity');
			if ($provider?->delivery !== null || $provider?->scratch !== null)
				throw new \LogicException('Premature descriptor delivery');
		}
		if (array_keys($this->widths) !== array_keys($this->adapter_widths))
			throw new \LogicException('Mismatched specialized target width');
		if ($this->fresh_result && $this->fresh_result->type !== $this->output)
			throw new \LogicException('Mismatched fresh result storage');
	}

	/** Forwarded binders may be substituted in a different order than their callee. */
	public function validate_target(string $key, string $identity): void
	{
		if (($this->targets[$key] ?? null) !== $identity) throw new \LogicException('Mismatched specialized target identity');
		$width = $this->adapter_widths[$key] ?? null;
		if (($this->widths[$key] ?? null) !== ($width ? [$width->bits, $width->signed] : null))
			throw new \LogicException('Mismatched specialized target width');
	}

	/** A shared signature can be reused by several invocations at the same binding. */
	public function add_specialization(typed_adapter_requirement $requirement, scalar_place $target, ?lowered_integer_width $width = null,
		?typed_adapter_requirement $mapped = null): void
	{
		$key = $requirement->key();
		if (isset($this->specializations[$key]) && $this->specializations[$key] != $target)
			throw new \LogicException('Conflicting specialized targets');
		$this->specializations[$key] = $target;
		$this->targets[$key] = $mapped?->key() ?? $target->name;
		if ($width) {
			$this->widths[$key] = [$width->bits, $width->signed];
			$this->adapter_widths[$key] = $width;
		}
	}

	public function forward_element(shared_generic_plan $plan): void
	{
		$this->bind_convention($plan);
		$this->bind_operands(array_keys($this->projections));
	}

	/** A result field takes its binder's value provider independently of writable parameter overrides. */
	public function projected_binding(int|string $slot): lowered_descriptor
	{
		foreach (array_values($this->projections) as $position => $reference) {
			if ($reference->matches($slot, generic_projection::element)) {
				return $this->bindings[$position] ?? throw new \LogicException('Missing projected element binding');
			}
		}
		throw new \LogicException('Unbound projected result element');
	}

	/**
	 * Bind the private calling convention after semantic substitution.
	 * Stage 3: apply the same physical signature rules to shared and ordinary calls.
	 */
	#[Migrated('M04')]
	#[Action('shared_signature')]
	#[Consumes(Contract::SEMANTIC_SIGNATURE)]
	#[Produces(Contract::PHYSICAL_SIGNATURE)]
	public function bind_shared(shared_generic_plan $plan, generic_call_binding $binding): void
	{
		$this->bind_convention($plan);
		$this->bind_providers($plan, $binding);
		if (!$plan->storage_only) {
			foreach (array_keys($plan->inputs) as $index) $this->bind_input_member($index, $binding->parameter_type($index));
		}
		foreach ($plan->callbacks as $index => $_) $this->adapters[$index] = self::callback_adapter($binding->parameter_type($index));
		if ($plan->callbacks || $plan->vector_output) $this->result_slot = Scalar_Function_Lowering::vector_word($binding->return_type_def()) === 'u8' ? 'u8' : 'i64';
		if ($plan->fixed_result) $this->result_slot = 'i64';
	}

	public function bind_weak_identity_helper(): void
	{
		$this->weak_identity_helper = true;
	}

	public function bind_cursor_input(int $index /** uint32 */, string $producer): void
	{
		if (($this->parameter_types[$index] ?? null) !== 'cursor_frame' || isset($this->cursor_inputs[$index])) {
			throw new \LogicException('Invalid cursor parameter binding');
		}
		$this->cursor_inputs[$index] = $producer;
	}

	public function bind_cursor_output(string $producer): void
	{
		if ($this->output !== 'cursor_frame' || $this->cursor_output !== null) {
			throw new \LogicException('Invalid cursor result binding');
		}
		$this->cursor_output = $producer;
	}

	/**
	 * A normalized local and a compact field can both be bound to the same writable parameter.
	 * Keep the published signature immutable across independent calls. @param list<scalar_place|string> $arguments
	 * Stage 3: adapt only call-local destination bindings for direct and projected storage.
	 */
	#[Migrated('M04')]
	#[Action('destination_binding')]
	#[Consumes(Contract::SEMANTIC_DESTINATION)]
	#[Produces(Contract::PHYSICAL_DESTINATION)]
	public function for_destinations(array $arguments): self
	{
		$bound = $this;
		foreach (array_values($this->projections) as $position => $reference) {
			$index = $reference->destination;
			if ($index === null) continue;
			$place = $arguments[$index];
			$binding = $this->bindings[$position];
			if ($place instanceof scalar_place && $place->type === 'i64' && $binding?->role === descriptor_role::element
				&& in_array($binding->slot, lowered_layout::NARROW_WORDS, true)) {
				if ($bound === $this) $bound = clone $this;
				$bound->bindings[$position] = new lowered_descriptor(descriptor_role::element, 'i64');
			}
		}
		if ($bound !== $this) $bound->index_providers();
		return $bound;
	}

	/** A transparent managed input uses its single member's descriptor. */
	private function bind_input_member(int $index /** uint32 */, type_definition $type): void
	{
		if (Lowered_Declarations::managed_record($type) && !Element_Provider::record_transfer($type)) {
			$this->input_members[$index] = current($type->declaration->fields)->short_name;
		}
	}

	/** Resolve each provider in projection order and retain the binding for validation. */
	private function bind_providers(shared_generic_plan $plan, ast_function_declaration|generic_call_binding $header,
		?type_definition $forward_element = null): void
	{
		foreach ($this->projections as $reference) {
			$type = Generic_Requirements::source($plan, $header, $reference);
			$forward = $reference->kind === generic_projection::buffer && $type === $forward_element;
			$this->bind_projection(projection_binding::resolve(Generic_Requirements::bind($plan, $reference, $type), $forward));
		}
		$this->index_providers();
	}

	/** Apply only the result facts carried by this projection. Other providers may follow it. */
	private function bind_projection(projection_binding $binding): void
	{
		$this->bindings[] = $binding->descriptor;
		if ($binding->managed_output) $this->managed_output = true;
		if ($binding->output !== null) {
			$this->output = $binding->output;
			$this->result_transport = physical_result_transport::select($this);
		}
		if ($binding->element_member !== null) $this->element_member = $binding->element_member;
		if ($binding->result_slot !== null) $this->result_slot = $binding->result_slot;
	}

	public function owner_result(): bool
	{
		return $this->owner_result_payload !== null && $this->return_origin === null;
	}

	/** A child and its producer must use the same cooperative status and staging protocol. */
	public function direct_word_task(): bool
	{
		return $this->async && (($this->output === 'i64' && !$this->task_slot)
			|| ($this->direct_task_staging() && ($this->staged_task_scalar || $this->staged_task_record || $this->staged_task_collection || $this->staged_task_owner
				|| in_array($this->output, ['unique', 'string', 'nullable_string', 'ir_bool_text', 'result_int64', 'result_string'], true))));
	}

	/** Borrow a fresh caller slot until successful direct task completion. */
	public function direct_task_staging(): bool
	{
		return $this->async && $this->task_slot && ($this->staged_task_scalar || $this->staged_task_record || $this->staged_task_collection || $this->owner_result()
			|| in_array($this->output, ['string', 'nullable_string', 'ir_bool_text', 'result_string', 'result_int64'], true));
	}

	/** Synchronous authored producers construct into a private fresh output. */
	public function constructs_native_result(): bool
	{
		return !$this->async && $this->native_result_storage instanceof native_module_value && field_lifetime::guarded($this->output);
	}

	/** Select the caller-owned output convention independently of fresh construction. */
	public function indirect_result(): bool
	{
		if ($this->shared === null && $this->output === 'element') return true;
		if ($this->native_result_storage !== null || $this->native_task_carrier || $this->record_table !== null || $this->record_result) return true;
		if ($this->return_origin !== null) return false;
		return $this->boxed_result() || isset(lowered_layout::NATIVE_POINTER_FIELDS[$this->output])
			|| isset(lowered_layout::INDIRECT_PAYLOADS[$this->output]) || isset(lowered_layout::OPTIONAL_COLLECTION_WORDS[$this->output])
			|| lowered_hash_storage::tryFrom($this->output) !== null || lowered_weak_hash::tryFrom($this->output) !== null
			|| in_array($this->output, [...lowered_layout::HASH_MEMBERS, 'hash_owner', 'text_builder', 'string_parts_builder',
				'sequence', 'vector', 'vector_string', 'string', 'nullable_string', 'result_int64', 'result_or_false_mixed'], true)
			|| Generic_Policy::projected_locals() && lowered_word_result::tryFrom($this->output) !== null;
	}

	/** These task results own a native payload until delivery or frame destruction. */
	public function owned_task_result(): bool
	{
		return $this->async && !$this->task_slot && ($this->record_table !== null
			|| $this->output === 'sequence' || isset(type_registry::BOXED_STORAGE[$this->output]));
	}

	public function boxed_result(): bool
	{
		return $this->return_origin === null && isset(type_registry::BOXED_STORAGE[$this->output]);
	}

	/** Across producer languages use the same explicit live destination as LLVM assignment. */
	public function exported_assignment(): bool
	{
		return $this->c_linkage && $this->native_result_storage !== null && !$this->constructs_native_result();
	}

	/** A C entry constructs the returned text in caller-provided, initially inactive storage. */
	public function exported_string_result(): bool
	{
		return $this->c_linkage && $this->string_result();
	}

	public function string_result(): bool
	{
		return $this->output === 'string' && $this->return_origin === null;
	}

	/** @return list<string> */
	public function parameters(string $value, string $place, string $view, string $pack, ?\Closure $record = null, ?\Closure $callback = null): array
	{
		$parameters = [];
		foreach ($this->inputs as $i => $kind) {
			if (isset($this->callbacks[$i])) {
				$parameters[] = $callback === null ? "callback p$i" : $callback($this->callbacks[$i], "p$i");
				continue;
			}
			$prefix = match ($kind) {
				'value' => $value,
				'place', 'snapshot' => $place,
				'view' => $view,
				'pack' => $pack,
			};
			if (isset($this->parameter_types[$i])) $prefix = $record === null ? $kind . '.' . $this->parameter_types[$i] . (isset($this->owner_payloads[$i]) ? '<' . $this->owner_payloads[$i] . '>' : '') . ' ' : $record($kind, $this->parameter_types[$i]);
			$parameters[] = $prefix . 'p' . $i;
		}
		return $parameters;
	}

	/** STATIC METHODS */
	/** Adapt only the concrete input and output of this callback, independent of the enclosing result. */
	private static function callback_adapter(callback_type_definition $type): string
	{
		$input = $type->inputs[0];
		$transport = $type->input_mode(0) !== passing_mode::value || Lowered_Declarations::shared_slot($input)
			? 'address' : (Physical_Storage::byte_member($input) ? 'u8' : (Scalar_Function_Lowering::vector_word($input) ?? 'i64'));
		return $transport . (Scalar_Function_Lowering::vector_word($type->result) === 'u8' ? '_flag' : '');
	}

}

/**
 * One function with lexical regions, explicit control edges and direct dependencies.
 * Stage 3: expose settled signature, slots and task frame through the same Physical_Plan view.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::FUNCTIONS)]
#[Responsibilities(Responsibility::SIGNATURES, Responsibility::STORAGE, Responsibility::CONTROL_FLOW, Responsibility::RESOURCES)]
#[MigrationPending('M05')]
final class scalar_function implements Physical_Plan
{
	use Lowering_Scratch;

	use Lowering_Construction;

	use Lowering_Destinations;

	use Lowering_Implementations;

	/** PROPERTIES */
	public readonly scalar_signature $signature;
	/** @var list<scalar_signature> Shared calls consume private descriptors instead of typed imports. */
	public private(set) array $shared_calls = [];
	private int $next_value = 0;
	/** @var bool[] Capture-free callback entries referenced by this body's shared calls. */
	private array $callback_targets /** array<string,true> */ = [];
	/** @var list<scalar_function> Nested callable definitions owned by this body. */
	public array $closures = [];
	/** @var scalar_place[] Non-owning index of lexical job batches in creation order. */
	public private(set) array $batch_places /** array<string,scalar_place> */ = [];
	/** @var list<scalar_place> */
	public array $places = [];
	/** @var array<string,string> Forwarding storage with size and alignment supplied by the caller. */
	public array $forwarded_storage = [];
	/** @var array<string,true> Independently acquired descriptor slots eligible for private overflow storage. */
	public private(set) array $staged_storage = [];
	/** @var array<string,lowered_cleanup_local> Precise acquisition guards eligible for reuse. */
	public private(set) array $scoped_scratch = [];
	/** @var array<string,string> Element slots assigned reusable backing by the cleanup planner. */
	public private(set) array $scratch_backing = [];
	/** @var list<scalar_place> Trivial storage returned only after widening to an independent word. */
	private array $free_words = [];
	/** @var array<string,list<string>> Independent row backing names per descriptor. */
	private array $row_pool = [];
	/** @var array<string,int> Occupied prefix, including inactive construction destinations. */
	private array $row_depth = [];
	/** @var list<string> Acquisitions in lexical order. */
	private array $row_stack = [];
	/** @var array<string,string> Inactive projected outputs sized and aligned by their applied record layout. */
	public private(set) array $projected_storage = [];
	/** @var list<lowered_element|lowered_slot_input|lowered_buffer_range|append_window|collection_leaf|integer_quotient|element_comparison|scalar_instruction|scalar_load|scalar_store|lowered_projection|lowered_region|lowered_scope|lowered_label|lowered_jump|lowered_branch|lowered_exit> */
	public array $instructions = [];
	/** @var array<string,scalar_signature> Direct call dependencies. */
	public array $signatures = [];
	/** @var array<string,lowered_layout> Embedded layouts in dependency order. */
	public array $layouts = [];
	/** @var array<string,lowered_layout> Heap payloads requiring a typed destruction callback. */
	public array $owned_layouts = [];
	/** @var array<string,lowered_record_table> Concrete hash specializations consumed in this body. */
	public array $record_tables = [];
	/** @var array<string,scalar_place> Names of referenced static storage. */
	public array $globals = [];
	/** @var array<string,bool> Referenced runtime type identities. */
	public array $type_ids = [];
	/** @var array<string,list<string>> Membership of each allocated concrete type. */
	public array $type_sets = [];
	/** @var array<string,bool> Interface method identities used by calls or concrete bindings. */
	public array $interface_ids = [];
	/** @var array<string,array<string,scalar_signature>> Concrete type and interface method to implementation. */
	public array $implementations = [];
	/** @var array<string,int> Constants embedded by this body. */
	public array $constants = [];

	/** @var physical_element_binding[] Nullable copies requiring local destructor entries. */
	public private(set) array $private_elements /** array<string,physical_element_binding> */ = [];
	/** @var array<string,lowered_destructor> Directly used default-constructed nontrivial records. */
	public array $destructors = [];
	/** Settled after cleanup. Synthetic storage-free target helpers need no frame. */
	public private(set) ?scratch_frame $scratch_frame = null;
	public bool $structured_control = false;
	public ?lowered_region $region = null;
	public private(set) ?lowered_task_frame_plan $task_frame = null;
	public scalar_return $return_kind;
	/** Explicit returns carry the same delivery facts on their own edges. */
	public private(set) lowered_exit $fallthrough;
	public int|string|scalar_place $return_value;

	/** CONSTRUCTOR */
	/** @param array<string,physical_projection> $lexical_projections */
	public function __construct(scalar_signature $signature,
		public private(set) array $lexical_projections /** map<string,physical_projection> */ = [],
		public private(set) ?record_projection $lexical_storage = null,
		public private(set) ?scalar_place $projection_source = null)
	{
		$this->signature = $signature;
	}

	/** METHODS */
	/** Bind nullable and authored range drops after this body settles its destructor table. */
	public function bind_private_elements(Physical_Elements $elements): void
	{
		if (!$this->destructors) return;
		foreach ($this->layouts as $name => $record) {
			if ($record->range_source !== null && isset($this->destructors[$name])) {
				$this->private_elements[$name] ??= Physical_Resolver::element($name, $this->layouts, $this->destructors,
					$elements->supports_authored_forward_fields($record, $this));
			} elseif ($record->nullable_inline_element && isset($this->destructors[$record->fields['payload']])) {
				$this->private_elements[$name] ??= Physical_Resolver::element($name, $this->layouts, $this->destructors);
			}
		}
	}

	/** Settle the residual exit after cleanup has promoted any guarded final expression. */
	public function bind_fallthrough(): void
	{
		$this->fallthrough ??= new lowered_exit($this->signature, $this->return_kind, $this->return_value ?? 0);
	}

	/** A shared definition can be published by several consuming units. */
	public function plan_frame(): void
	{
		$this->scratch_frame ??= Scratch_Planning::frame($this);
	}

	/** A referenced capture-free callback participates in the same lexical publication as an ordinary entry. */
	public function publishes_closure(scalar_signature $entry): bool
	{
		return $entry->caller_vector_segment || $entry->lexical_owner_closure || $entry->synchronous_named_callable
			|| $entry->internal_helper || isset($this->callback_targets[$entry->name]);
	}

	public function row_mark(): int
	{
		return count($this->row_stack);
	}

	/** Reserve before lowering the first member. The cleanup guard is armed only on success. */
	public function begin_row(scalar_place $place, string $descriptor): void
	{
		if (!$this->signature->shared?->record) return;
		$depth = $this->row_depth[$descriptor] ?? 0;
		$this->scratch_backing[$place->name] = $this->row_pool[$descriptor][$depth] ??= $place->name;
		$this->row_depth[$descriptor] = $depth + 1;
		$this->row_stack[] = $descriptor;
	}

	public function end_rows(int $mark): void
	{
		shared_scratch::retire($this->row_stack, $this->row_depth, $mark);
	}

	public function take_word_storage(): scalar_place
	{
		return array_pop($this->free_words) ?? $this->place('element');
	}

	public function release_word_storage(scalar_place $place): void
	{
		$this->free_words[] = $place;
	}

	/** A child receives the same bound on a captured value through its own descriptor name. */
	public function scratch_bytes(?string $descriptor): int
	{
		if ($descriptor === null) return Generic_Capabilities::SLOT_BYTES;
		$plan = $this->signature->shared;
		$storage = $plan?->record ?? $this->lexical_storage;
		if (!$storage) return $plan?->frame->local_limit ?? Generic_Capabilities::SLOT_BYTES;
		$slot = ($this->lexical_projections[$descriptor] ?? $storage->providers[$descriptor] ?? null)?->slot;
		return $slot === null ? Generic_Capabilities::SLOT_BYTES : $storage->local_limit($slot);
	}

	/** Stage 3: finalize live ordinary and projected slots after cleanup planning. */
	#[Migrated('M14')]
	#[Action('task_frame')]
	#[Consumes(Contract::PHYSICAL_PLAN)]
	#[Produces(Contract::PHYSICAL_PLAN)]
	public function publish_task_frame(): void
	{
		if ($this->task_frame !== null) throw new \LogicException('Task frame was already planned');
		$this->task_frame = new lowered_task_frame_plan($this);
	}

	/** Checked integer words share the same exceptional edge in ordinary and generic calculations. */
	public function quotient(int|string $left, int|string $right, bool $remainder): string
	{
		$out = $this->place();
		$this->instructions[] = new integer_quotient($left, $right, $out, $remainder);
		return $this->load($out);
	}

	/** @param list<int|string|scalar_place> $arguments */
	public function define(scalar_opcode $op, array $arguments, ?scalar_signature $callee = null, ?scalar_place $destination = null,
		?scalar_place $indirect = null, ?lowered_integer_width $width = null): string
	{
		if ($op === scalar_opcode::call && $callee?->cursor_output !== null
			&& ($destination === null || $destination->cursor_producer !== $callee->cursor_output)) {
			throw new \LogicException('Mismatched cursor call result plan');
		}
		$result = $destination !== null ? $destination->name : ($callee?->void || in_array($op, [scalar_opcode::byte_push, scalar_opcode::byte_append, scalar_opcode::append_bytes, scalar_opcode::view_string, scalar_opcode::file_enter, scalar_opcode::file_finish, scalar_opcode::segment_string_key, scalar_opcode::vector_read_string, scalar_opcode::result_copy_payload, scalar_opcode::segment_write, scalar_opcode::error_file, scalar_opcode::pending_rethrow, scalar_opcode::error_init, scalar_opcode::union_require, scalar_opcode::error_assign, scalar_opcode::error_require, scalar_opcode::error_observe, scalar_opcode::error_lock, scalar_opcode::error_make, scalar_opcode::error_throw, scalar_opcode::error_message, scalar_opcode::result_success, scalar_opcode::result_failure, scalar_opcode::result_error, scalar_opcode::box_append, scalar_opcode::box_floating, scalar_opcode::box_lookup, scalar_opcode::box_lookup_index, scalar_opcode::box_to_string, scalar_opcode::box_assign, scalar_opcode::box_string, scalar_opcode::box_boolean, scalar_opcode::box_null, scalar_opcode::box_container, scalar_opcode::box_integer, scalar_opcode::box_copy, scalar_opcode::box_set, scalar_opcode::box_set_index, scalar_opcode::hash_reserve, scalar_opcode::hash_take, scalar_opcode::hash_insert_record, scalar_opcode::collection_assign, scalar_opcode::collection_move_replace, scalar_opcode::hash_begin_live, scalar_opcode::hash_lock, scalar_opcode::hash_read, scalar_opcode::hash_append, scalar_opcode::hash_init, scalar_opcode::hash_copy, scalar_opcode::hash_absent, scalar_opcode::hash_set, scalar_opcode::bytes_zero, scalar_opcode::bytes_copy, scalar_opcode::byte_store, scalar_opcode::vector_init, scalar_opcode::vector_copy, scalar_opcode::vector_append, scalar_opcode::vector_set, scalar_opcode::timer, scalar_opcode::string_set, scalar_opcode::pack_set, scalar_opcode::echo_int, scalar_opcode::echo_uint, scalar_opcode::echo_php_bool], true) ? '' : 'v' . $this->next_value++);
		if ($this->region !== null && ($op === scalar_opcode::pack || $op === scalar_opcode::pack_copy || $op === scalar_opcode::vector_pack)) $this->region->allocates_pack = true;
		$drop = in_array($op, [scalar_opcode::hash_set, scalar_opcode::hash_insert_record], true)
			&& in_array($arguments[0]->type, ['hash_record', 'hash_record_string'], true)
			? ($this->destructors[$arguments[2]->type] ?? null) : null;
		$step = new scalar_instruction($op, $result, $arguments, $callee, $indirect, $drop,
			($op === scalar_opcode::call) && isset($this->staged_storage[$result]), $width);
		if ($callee?->shared !== null) {
			if ($callee->uses_element_result() && ($callee->void !== ($destination === null)
				|| ($callee->fresh_result && $callee->fresh_result !== $destination)))
				throw new \LogicException('Mismatched hidden result operand');
			$this->bind_shared_callbacks($step);
			$this->shared_calls[] = $callee;
		}
		elseif (($callee !== null) && ($indirect === null)) {
			$this->signatures[$callee->name] = $callee;
		}
		$this->instructions[] = $step;
		return $result;
	}

	/** Bind adapter positions to borrowed callback pointers or published capture-free entries. */
	private function bind_shared_callbacks(scalar_instruction $step): void
	{
		foreach ($step->callee->adapters as $index => $_)
		{
			$argument = $step->arguments[$index] ?? null;
			if (!($argument instanceof scalar_place) || !in_array($argument->type, ['function', 'callback'], true)) {
				throw new \LogicException('Unqualified shared callback target');
			}
			if ($argument->type === 'function') {
				$entry = $this->signatures[$argument->name] ?? throw new \LogicException('Unbound physical callback');
				$this->callback_targets[$entry->name] = true;
			}
		}
	}

	/** A checked borrow refers to existing storage and consumes no stack slot. */
	public function require_owner(scalar_place $owner, ?lowered_layout $layout, bool $callable = false): scalar_place
	{
		$result = new scalar_place('v' . $this->next_value++, $layout?->name ?? 'char');
		$this->instructions[] = $owner->type === 'exception' && $layout !== null
			? new lowered_exception_fields($owner, $result)
			: new lowered_owner_require($owner, $result, $callable);
		return $result;
	}

	/** Select the nearest declared field on an inline base chain. */
	public function field(scalar_place $base, string $field, bool $activate = false): scalar_place
	{
		$layout = $this->layouts[$base->type];
		if (!isset($layout->indices[$field]) && isset($layout->indices[lowered_layout::BASE])) {
			return $this->field($this->field($base, lowered_layout::BASE), $field);
		}
		$index = $layout->indices[$field] ?? null;
		if ($index === null) throw new \LogicException("Unknown lowered field $field");
		$selection = $base->union_selection;
		if ($layout->union_words !== 0 && $field !== lowered_layout::UNION_ACTIVE && !$activate) {
			$active = $this->field($base, lowered_layout::UNION_ACTIVE);
			$member = array_search($field, array_keys($layout->fields), true);
			$this->define(scalar_opcode::union_require, [$this->load($active), $member]);
			$selection = new lowered_union_selection($active, $member, $selection);
		}
		$result = new scalar_place('v' . $this->next_value++, $layout->fields[$field], aggregate: $base->aggregate ?? $base,
			union_selection: $selection);
		if ($slot = $layout->buffer_slot($field)) $result->bind_buffer($slot, $layout->sparse_field($field));
		$this->instructions[] = new lowered_projection($base, $layout, $index, $field, $result, $activate);
		return $result;
	}

	/** Publish the active member after storing the already evaluated replacement. */
	public function write_union(scalar_place $base, string $field, int|string|scalar_place $value): void
	{
		$this->require_active_unions($base->union_selection);
		$target = $this->field($base, $field, activate: true);
		if ($value instanceof scalar_place) $this->define(scalar_opcode::bytes_copy, [$target, $value, (int)substr($value->type, 6)]);
		else $this->store($target, $value);
		$member = array_search($field, array_keys($this->layouts[$base->type]->fields), true);
		$this->store($this->field($base, lowered_layout::UNION_ACTIVE), $member);
	}

	/** Register prologue storage while appending the only initialization of the batch. */
	public function create_batch(): scalar_place
	{
		$batch = $this->temporary_place('job_batch');
		$this->batch_places[$batch->name] = $batch;
		$this->instructions[] = new lowered_batch_create($batch);
		return $batch;
	}

	public function temporary_place(string $type): scalar_place
	{
		return new scalar_place('v' . $this->next_value++, $type);
	}

	public function place(string $type = 'i64'): scalar_place
	{
		return $this->places[] = new scalar_place('s' . count($this->places), $type);
	}

	public function fresh_word(): string
	{
		return 'v' . $this->next_value++;
	}

	public function load(scalar_place $place): string
	{
		$result = $this->fresh_word();
		$this->instructions[] = new scalar_load($result, $place);
		return $result;
	}

	/** A projected parameter is an address. Only an explicit reference may store it directly. */
	public function store(scalar_place $place, int|string $value): void
	{
		if (is_string($value) && str_starts_with($value, 'p') && $this->signature->shared?->record
			&& preg_match('/^p([0-9]+)$/D', $value, $match)
			&& (!isset($this->signature->inputs[$match[1]]) || !str_starts_with($place->type, 'ref_')))
			throw new \LogicException('Invalid projected parameter store');
		$this->require_active_unions($place->union_selection);
		$this->instructions[] = new scalar_store($place, $value);
	}

	private function require_active_unions(?lowered_union_selection $selection): void
	{
		if ($selection === null) return;
		$this->require_active_unions($selection->parent);
		$this->define(scalar_opcode::union_require, [$this->load($selection->active), $selection->member]);
	}

	/** Render places, instructions and the terminator in evaluation order. */
	public function dump(): string
	{
		$text = $this->signature->name . '(' . implode(', ', $this->signature->parameters('i64 ', 'ref.i64 ', 'view.i64 ', 'pack.i64 ')) . ")\n";
		if ($this->signature->owner_result_payload !== null) $text .= "  result {$this->signature->output}<{$this->signature->owner_result_payload}>\n";
		foreach ($this->layouts as $layout) $text .= '  layout ' . $layout->name . ' { ' . implode(', ', array_map(
			static fn($field, $type) => "$field:$type", array_keys($layout->fields), $layout->fields)) . " }\n";
		foreach ($this->constants as $name => $value) $text .= "  embeds $name = $value\n";
		foreach ($this->globals as $place) $text .= "  uses storage $place->name\n";
		if ($this->task_frame !== null) {
			$plan = $this->task_frame;
			$text .= '  task.frame ' . $plan->size . ' align ' . lowered_task_frame_plan::ALIGNMENT . "\n";
			foreach ($plan->slots as $slot) $text .= "    $slot[role]:$slot[kind] at $slot[offset]\n";
			foreach ($plan->suspensions as $point) {
				$text .= '    retire.' . $point['resume'] . ' ' . lowered_cleanup_edge::names($point['cleanup']) . "\n";
			}
		}
		foreach ($this->places as $place) $text .= "  $place->name = slot.$place->type\n";
		foreach ($this->closures as $closure) $text .= "closure {\n" . preg_replace('/^(.+)/m', '  $1', $closure->dump()) . "}\n";
		return $text . $this->dump_steps($this->instructions) . $this->dump_exit($this->return_kind, $this->return_value ?? 0);
	}

	/** @param object[] $steps Render the body tree without looking up source names. */
	private function dump_steps(array $steps): string
	{
		$text = '';
		foreach ($steps as $step) {
			if ($step instanceof lowered_cleanup_edge) {
				$op = $step->step;
				$kind = $op instanceof lowered_operation && $op->may_throw() ? ($op instanceof lowered_exit ? 'drop or unwind to caller' : 'unwind to caller') : 'drop';
				if ($step->unwind !== null) $kind = $op instanceof lowered_exit ? 'drop' : 'unwind to ' . $step->unwind->name;
				$text .= rtrim($this->dump_steps([$op])) . " ; $kind " . lowered_cleanup_edge::names($step->actions())
					. ($op instanceof lowered_branch ? ' else ' . lowered_cleanup_edge::names($step->actions(true)) : '')
					. ($op instanceof lowered_exit && $step->unwind !== null ? ' unwind to ' . $step->unwind->name . ' ' . lowered_cleanup_edge::names($step->actions(true)) : '') . "\n";
				continue;
			}
			if ($step instanceof integer_quotient) {
				$op = $step->remainder ? 'rem' : 'div';
				$text .= "  {$step->out->name} = checked.$op.i64 $step->left, $step->right\n";
				continue;
			}
			if ($step instanceof lowered_segment_value_slot) {
				$text .= "  {$step->slot->name} = borrow.segment.value {$step->segment->name} at $step->position\n";
				continue;
			}
			if ($step instanceof lowered_segment_slot) {
				$text .= "  {$step->slot->name} = borrow.segment<{$step->slot->type}> {$step->segment->name} at $step->index\n";
				continue;
			}
			if ($step instanceof lowered_batch_create || $step instanceof lowered_batch_entry || $step instanceof lowered_batch_finish) {
				$text .= "  {$step->batch->name} " . match(true) {
					$step instanceof lowered_batch_entry => "entry count=$step->count workers=$step->workers",
					$step instanceof lowered_batch_finish => "dispatch -> {$step->output->name}",
					default => 'create.batch',
				} . "\n";
				continue;
			}
			if ($step instanceof lowered_parallel_join) {
				foreach ($step->jobs as [$fn, $grants, $values]) {
					foreach ($grants as [$v, $start, $length, $read]) $text .= "  grant " . ($read ? 'read' : 'write') . " {$v->name}[$start,$length] -> $fn->name\n";
					foreach ($values as $v) $text .= "  snapshot.i64 $v -> $fn->name\n";
				}
				$text .= $step->batch !== null ? "  snapshot.job -> {$step->batch->name}\n" : "  join workers=$step->workers -> {$step->output->name}\n";
				continue;
			}
			if ($step instanceof lowered_vector_binding) {
				$source = $step->source instanceof scalar_place ? $step->source->name : $step->source;
				$text .= "  {$step->slot->name} = borrow.vector $source at $step->index\n";
				continue;
			}
			if ($step instanceof lowered_hash_slot) {
				$key = $step->key instanceof scalar_place ? $step->key->name : $step->key;
				$text .= "  {$step->slot->name} = checked.slot {$step->table->name}[$key]\n";
				continue;
			}
			if ($step instanceof lowered_hash_binding) {
				$text .= "  {$step->slot->name} = borrow.hash<{$step->slot->type}> {$step->table->name} at {$step->position->name}\n";
				continue;
			}
			if ($step instanceof lowered_destination_append) {
				$text .= "  append.fields<$step->element> {$step->container->name} (" . implode(', ', $step->fields) . ")\n";
				continue;
			}
			if ($step instanceof lowered_sequence_assignment) {
				$text .= "  {$step->mode->value}.sequence<$step->element> destination={$step->destination->name} source={$step->source->name}\n";
				continue;
			}
			if ($step instanceof lowered_sequence_op) {
				$text .= "  {$step->action->value}.sequence<$step->element> {$step->container->name} " . ($step->item?->name ?? '') . " index $step->index\n";
				continue;
			}
			if ($step instanceof lowered_cursor_open) {
				$arguments = array_map(fn($v) => $v instanceof scalar_place ? 'take ' . $v->name : (string)$v, $step->arguments);
				$text .= "  open.cursor {$step->contract->name} {$step->frame->name}" . ($arguments ? ' bind (' . implode(', ', $arguments) . ')' : '') . ($step->capture === null ? "" : ($step->contract->owner_capture() !== null ? ' take ' : ' copy ') . ($step->capture instanceof scalar_place ? $step->capture->name : $step->capture)) . "\n";
				continue;
			}
			if ($step instanceof lowered_cursor_move) {
				$text .= "  move.cursor {$step->source->name} -> {$step->destination->name}\n";
				continue;
			}
			if ($step instanceof lowered_cleanup_local) {
				$condition = $step->present === null ? '' : " if {$step->present->name}";
				$text .= "  live $step->name drop " . $step->type_name() . " at scope exit$condition\n";
				continue;
			}
			if ($step instanceof lowered_record_reset) {
				$text .= $step->cleanup->present === null ? "  reset.member {$step->cleanup->name}\n"
					: "  reset.optional {$step->cleanup->name} if {$step->cleanup->present->name}\n";
				continue;
			}
			if ($step instanceof lowered_nullable_string_write) {
				$text .= '  write.nullable_string ' . $step->destination->name . ', ' . ($step->source?->name ?? 'null') . "\n";
				continue;
			}
			if ($step instanceof lowered_layout_query) {
				$member = $step->field === null ? '' : '.' . $step->field;
				$text .= "  {$step->result->name} = {$step->query->value} {$step->layout->name}$member\n";
				continue;
			}
			if ($step instanceof lowered_runtime_call) {
				$text .= '  ' . ($step->result === null ? '' : $step->result->name . ' = ') . 'call.runtime.' . ($step->result?->type ?? 'void') . " $step->operation " . implode(', ', array_map(fn($arg) => $arg->kind . ' ' . ($arg->kind === 'static_bytes' ? bin2hex($arg->value) : ($arg->value instanceof scalar_place ? $arg->value->name : $arg->value)), $step->arguments)) . "\n";
				continue;
			}
			if ($step instanceof lowered_string_init) {
				$text .= "  init.string {$step->place->name} bytes " . bin2hex($step->bytes) . "\n";
				continue;
			}
			if ($step instanceof lowered_source_path) {
				$text .= "  resolve.source_path {$step->place->name} bytes " . bin2hex($step->path) . "\n";
				continue;
			}
			if ($step instanceof lowered_json_record_decode) {
				$text .= "  decode.json {$step->record} {$step->input->name} -> {$step->payload->name}\n";
				continue;
			}
			if ($step instanceof lowered_structural_export) {
				$text .= "  {$step->destination->name} = export.{$step->destination->type}<{$step->shape->storage}> {$step->source->name}\n";
				continue;
			}
			if ($step instanceof lowered_dump) {
				$value = $step->value instanceof scalar_place ? $step->value->name : $step->value;
				$text .= "  dump.{$step->shape->storage} $value\n";
				continue;
			}
			if ($step instanceof lowered_position_index) {
				$text .= "  {$step->result->name} = index.position.{$step->key} {$step->ids->name}\n";
				continue;
			}
			if ($step instanceof lowered_position_lookup) {
				$text .= "  {$step->result->name} = find.position.{$step->key_type} {$step->index->name}, $step->key\n";
				continue;
			}
			if ($step instanceof lowered_string_format) {
				$text .= "  format.{$step->formatter} {$step->place->name}, $step->value\n";
				continue;
			}
			if ($step instanceof lowered_empty_field) {
				$text .= "  empty.field {$step->field->name}\n";
				continue;
			}
			if ($step instanceof lowered_callback_view || $step instanceof lowered_view_invoke) {
				$text .= $step instanceof lowered_view_invoke ? "  invoke.view {$step->view->name}\n" : "  {$step->frame->name} = borrow.closure {$step->closure->entry->name}\n";
				continue;
			}
			if ($step instanceof lowered_interface_lookup) {
				$text .= "  {$step->result->name} = interface.method {$step->owner->name} {$step->contract->name}\n";
				continue;
			}
			if ($step instanceof lowered_object_access) {
				if ($step->target === null) $text .= "  check.cast_presence {$step->owner->name}\n";
				else {
					$operation = $step->test_result === null ? 'check.type' : $step->test_result->name . ' = test.type';
					$text .= "  $operation {$step->owner->name} $step->target\n";
				}
				continue;
			}
			if ($step instanceof lowered_capture_descriptor) {
				$text .= $step->load ? "  $step->descriptor = load.descriptor {$step->slot->name}\n"
					: "  store.descriptor $step->descriptor, {$step->slot->name}\n";
				continue;
			}
			if ($step instanceof lowered_method_binding) {
				$text .= "  bind.method {$step->slot->name} = {$step->target->name}\n";
				continue;
			}
			if ($step instanceof lowered_derived_exception) {
				$text .= "  allocate.derived_exception {$step->out->name} {$step->layout->name}\n";
				continue;
			}
			if ($step instanceof lowered_field_exception) {
				$text .= "  construct.exception {$step->out->name} as {$step->layout->name} line $step->line\n";
				continue;
			}
			if ($step instanceof lowered_exception_fields) {
				$text .= "  {$step->result->name} = exception.fields {$step->exception->name} as {$step->result->type}\n";
				continue;
			}
			if ($step instanceof lowered_owner_constructed) {
				$text .= $step->drop === null ? "  complete.owner {$step->owner->name}\n"
					: "  arm.destructor {$step->drop->record} on {$step->owner->name}\n";
				continue;
			}
			if ($step instanceof lowered_owner_require) {
				$text .= $step->result === null ? "  require.nonempty {$step->owner->name}\n" : "  {$step->result->name} = require.owner {$step->owner->name} as {$step->result->type}\n";
				continue;
			}
			if ($step instanceof lowered_owner_write) {
				$text .= '  ' . ($step->initialize ? 'init' : 'replace') . ".{$step->slot->type} {$step->slot->name} = {$step->op->value}"
					. ($step->source === null ? '' : ' ' . $step->source->name) . ($step->drop === null ? '' : ' ' . $step->drop->record) . ($step->default_layout === null ? '' : ' default ' . $step->default_layout->name) . ($step->initial_value === null ? '' : ' from ' . $step->initial_value->name) . "\n";
				continue;
			}
			if ($step instanceof lowered_string_result) {
				$text .= "  result.storage.string {$step->place->name}\n";
				continue;
			}
			if ($step instanceof lowered_string_transfer) {
				$text .= "  {$step->op->value}.string {$step->destination->name}, {$step->source->name}\n";
				continue;
			}
			if ($step instanceof lowered_string_echo) {
				$text .= "  echo.string {$step->place->name}\n";
				continue;
			}
			if ($step instanceof lowered_literal_comparison) {
				$mode = $step->ordered ? 'ordered' : 'equal';
				$bytes = 'bytes.' . bin2hex($step->bytes);
				$owner = $step->owner->name;
				$operands = $step->literal_left ? "$bytes, $owner" : "$owner, $bytes";
				$text .= "  $step->result = compare.literal.$mode $operands\n";
				continue;
			}
			if ($step instanceof lowered_output) {
				$text .= '  echo.bytes ' . bin2hex($step->bytes) . "\n";
				continue;
			}
			if ($step instanceof lowered_throw) {
				$text .= '  throw Exception ' . json_encode($step->message) . "\n";
				continue;
			}
			if ($step instanceof structured_region) {
				$text .= "  $step->role {\n" . preg_replace('/^(.+)/m', '  $1', $this->dump_steps($step->steps)) . "  }\n";
				continue;
			}
			if ($step instanceof append_window) {
				$text .= '  append.' . ($step->publish ? 'publish' : 'begin') . " {$step->owner->name} {$step->index->name}\n";
				continue;
			}
			if ($step instanceof structured_for) {
				$initial = $step->initial instanceof scalar_place ? $step->initial->name : $step->initial;
				$limit = $step->limit instanceof scalar_place ? $step->limit->name : $step->limit;
				$text .= "  for.i64 {$step->update->name} ({$step->index->name} = $initial; < $limit; +1) {\n";
				$text .= preg_replace('/^(.+)/m', '  $1', $this->dump_steps($step->body)) . "  }\n";
				continue;
			}
			if ($step instanceof structured_logical) {
				$text .= '  ' . ($step->and ? 'and_then' : 'or_else') . " {\n" . $this->dump_steps($step->left)
					. "  } rhs {\n" . $this->dump_steps($step->right) . "  }\n";
				continue;
			}
			if ($step instanceof structured_if) {
				$b = $step->test;
				$text .= $b instanceof structured_logical ? $this->dump_steps([$b]) . "  if.true {\n" : "  if.$b->predicate $b->left, $b->right {\n";
				$text .= preg_replace('/^(.+)/m', '  $1', $this->dump_steps($step->body)) . "  }\n";
				continue;
			}
			if ($step instanceof structured_continue) {
				$packs = count(array_filter($step->leaves, static fn($region) => $region->allocates_pack));
				$text .= "  continue {$step->update->name} leave " . count($step->leaves) . " regions ($packs pack regions)\n";
				continue;
			}
			if ($step instanceof lowered_label) {
				$text .= "$step->name:\n";
				continue;
			}
			if ($step instanceof lowered_jump) {
				$text .= "  jump {$step->target->name}\n";
				continue;
			}
			if ($step instanceof lowered_branch) {
				$text .= "  branch.$step->predicate $step->left, $step->right -> {$step->yes->name}, {$step->no->name}\n";
				continue;
			}
			if ($step instanceof lowered_protection) {
				$text .= $step->enter ? "  protect -> {$step->handler->name} capture {$step->pending->name}\n" : "  end.protect\n";
				continue;
			}
			if ($step instanceof lowered_scope || $step instanceof lowered_region) {
				$text .= $step instanceof lowered_region ? "  scope.enter\n" : "  scope.leave\n";
				continue;
			}
			if ($step instanceof lowered_exit) {
				$text .= $this->dump_exit($step->kind, $step->value);
				continue;
			}
			if ($step instanceof lowered_field_lifetime) {
				$text .= "  field.{$step->operation->name} {$step->slot->name}\n";
				continue;
			}
			if ($step instanceof lowered_record_begin || $step instanceof lowered_member_init) {
				$text .= "  init.{$step->slot->type} {$step->slot->name}\n";
				continue;
			}
			if ($step instanceof lowered_projection) {
				$text .= "  {$step->result->name} = field {$step->base->name}.{$step->field}\n";
				continue;
			}
			if ($step instanceof lowered_element) {
				$text .= "  element.{$step->action->name}<$step->descriptor> {$step->to->name}, {$step->from->name}\n";
				continue;
			}
			if ($step instanceof lowered_field_commit) {
				$text .= "  field.commit.$step->provider {$step->target->name}, {$step->source->name}\n";
				continue;
			}
			if ($step instanceof scalar_store) {
				$text .= "  store.{$step->place->type} {$step->place->name}, $step->value\n";
				continue;
			}
			if ($step instanceof scalar_load) {
				$text .= "  $step->result = load.{$step->place->type} {$step->place->name}\n";
				continue;
			}
			$op = $step->op->value;
			if ($step->width !== null) {
				$width = $step->width;
				$domain = $width->descriptor?->name ?? (($width->signed ? 'i' : 'u') . $width->bits);
				$op .= "<$domain>";
			}
			if ($step->callee !== null) {
				$op = $step->callee->void ? 'call.void' : 'call.' . ($step->callee->return_origin !== null ? 'ref.' : '') . $step->callee->output;
				if ($step->callee->async) {
					$prefix = $step->op === scalar_opcode::wait_child ? 'wait.child.' : 'await.child.';
					$op = $prefix . ($step->callee->void ? 'void' : $step->callee->output);
				}
				$op .= $step->indirect === null ? ' ' . $step->callee->name : ' indirect ' . $step->indirect->name . ' as ' . $step->callee->name;
			}
			$text .= '  ' . ($step->result === '' ? '' : $step->result . ' = ') . $op;
			$text .= '(' . implode(', ', array_map(static fn($v) => $v instanceof scalar_place ? '&' . $v->name : $v, $step->arguments)) . ")\n";
		}
		return $text;
	}

	private function dump_exit(scalar_return $kind, int|string|scalar_place $value): string
	{
		if (in_array($kind, [scalar_return::record_transfer, scalar_return::record_transfer_out, scalar_return::sequence_transfer, scalar_return::string_transfer], true)) return '  ' . $kind->value . ' ' . $value->name . "\n";
		if ($kind === scalar_return::unreachable || $kind === scalar_return::absent) return '  ' . $kind->value . "\n";
		$op = $this->signature->output === 'i64' ? $kind->value : 'return.' . ($kind === scalar_return::reference ? 'ref.' : '') . $this->signature->output;
		return '  ' . $op . ' ' . ($value instanceof scalar_place ? $value->name : $value) . "\n";
	}
}
