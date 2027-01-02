<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/generator_words.php';
require_once __DIR__ . '/generator_control.php';

/**
 * Qualified copyable provider shape for a private cursor capture.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
enum cursor_snapshot_kind
{
	case dense_integer_vector;
	case checked_integer_hash;
	case checked_integer_sparse;
	case boxed_values;
}

/**
 * Capture storage and output types of a function-specific cursor.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final class lowered_cursor_contract
{
	/** PROPERTIES */
	public private(set) string $name;
	public private(set) ?string $capture_type;
	public private(set) ?string $key_type;
	public private(set) string $value_type;
	/** @var list<string> Native capture kind in parameter order. */
	public private(set) array $capture_types;
	/** @var list<int> Capture offsets in native words. */
	public private(set) array $capture_offsets = [];
	public private(set) int $capture_words /** uint32 */ = 0;
	public private(set) ?generator_record_collection $record_collection;
	/** The canonical collection snapshot owned by the sole by-value parameter, if qualified. */
	public private(set) ?cursor_snapshot_kind $private_snapshot;
	/** The sole parameter owns a shared receiver from which traversal pins a collection field. */
	public private(set) bool $borrowed_collection;
	/** The text parameter occupies canonical inline text storage in the direct frame. */
	public private(set) bool $owned_text_capture;
	/** The sole parameter and unkeyed yield share one exact shared owner type. */
	public private(set) bool $shared_yield;
	/** Deliver an owned weak output from a capture or frame local. */
	public private(set) bool $weak_yield;
	/** A controlled owner with a checked field read and an optional signed word. */
	public private(set) bool $owned_word_capture;
	/** A weak capture can be locked to produce an independently owned shared value. */
	public private(set) bool $shared_lock_yield;
	/** A captured shared receiver supplies checked numeric field effects on resume. */
	public private(set) bool $shared_field_effects;
	/** Captured shared fields can supply owned text values or keys. */
	public private(set) bool $shared_text_fields;
	/** A unique temporary can supply a copied text field without becoming frame-owned. */
	public private(set) bool $temporary_text_field;
	/** Lock the weak capture in a synchronous key helper. */
	public private(set) bool $weak_text_key;
	/** Addressable, declaration-ordered owner, text and word capture slots. */
	public private(set) bool $packed_typed_capture;
	/** The sole shared capture supplies a nullable owner field. */
	public private(set) bool $shared_field_yield;

	/** CONSTRUCTOR */
	/** @param list<string> $capture_types */
	public function __construct(string $name, ?string $key_type, string $value_type, array $capture_types,
		?generator_record_collection $record_collection = null, ?cursor_snapshot_kind $private_snapshot = null, bool $borrowed_collection = false,
		bool $owned_text_capture = false, bool $shared_yield = false, bool $weak_yield = false, bool $owned_word_capture = false, bool $shared_lock_yield = false, bool $shared_field_effects = false, bool $shared_text_fields = false, bool $temporary_text_field = false, bool $weak_text_key = false, bool $packed_typed_capture = false, bool $shared_field_yield = false)
	{
		$this->name = $name;
		$this->capture_type = $capture_types[0] ?? null;
		$this->key_type = $key_type;
		$this->value_type = $value_type;
		$this->capture_types = $capture_types;
		foreach ($capture_types as $kind) {
			$this->capture_offsets[] = $this->capture_words;
			$this->capture_words += $kind === 'string' ? lowered_slot_layout::TEXT_WORDS : 1;
		}
		$this->record_collection = $record_collection;
		$this->private_snapshot = $private_snapshot;
		$this->borrowed_collection = $borrowed_collection;
		$this->owned_text_capture = $owned_text_capture;
		$this->shared_yield = $shared_yield;
		$this->weak_yield = $weak_yield;
		$this->owned_word_capture = $owned_word_capture;
		$this->shared_lock_yield = $shared_lock_yield;
		$this->shared_field_effects = $shared_field_effects;
		$this->shared_text_fields = $shared_text_fields;
		$this->temporary_text_field = $temporary_text_field;
		$this->weak_text_key = $weak_text_key;
		$this->packed_typed_capture = $packed_typed_capture;
		$this->shared_field_yield = $shared_field_yield;
	}

	/** METHODS */
	/** An inline by-value capture carried in the existing owner slot is a private snapshot. */
	public function snapshot_parameter(ast_function_declaration $producer): ?ast_parameter_declaration
	{
		$first = $producer->parameters[0] ?? null;
		return $this->capture_type === 'shared' && $first !== null && ($this->private_snapshot === cursor_snapshot_kind::boxed_values
			|| self::snapshot_type($first->type_def()) !== null) ? $first : null;
	}

	/** Use addressable parameter storage for multiple captures or a typed slot. */
	public function packed_captures(): bool
	{
		return count($this->capture_types) > 1 || in_array($this->capture_type, ['f64', ...lowered_layout::NARROW_WORDS], true);
	}

	/** Owner captures move their staged slot into the cursor, which releases it on close. */
	public function owner_capture(int $position /** uint32 */ = 0): ?builtin_drop
	{
		$kind = $this->capture_types[$position] ?? null;
		return in_array($kind, ['shared', 'weak', 'unique'], true) ? builtin_drop::from($kind) : null;
	}

	/** The LLVM cursor owns a private collection snapshot or a shared collection receiver. */
	public function collection_frame(): bool
	{
		return $this->private_snapshot !== null || $this->borrowed_collection;
	}

	/** Direct frame storage takes ownership of a staged strong or weak control pointer. */
	public function direct_owner_capture(): bool
	{
		return $this->collection_frame() || $this->shared_yield || $this->shared_field_yield || $this->owned_word_capture || $this->shared_lock_yield
			|| $this->shared_field_effects || $this->shared_text_fields
			|| $this->weak_text_key || ($this->weak_yield && $this->capture_type !== null);
	}

	/** STATIC METHODS */
	/** Use ordinary boxed field lifetime for the capture and the row reached by the cursor. */
	public static function boxed_snapshot(string $kind, bool $keyed): lowered_layout
	{
		$fields = ['items' => $kind, 'current' => $kind];
		if ($keyed) $fields['key'] = $kind;
		return new lowered_layout(($keyed ? 'r_Q_keyed_cursor_' : 'r_Q_cursor_') . $kind, $fields, managed_value: true);
	}

	/** Store standard collection records and native string vectors in private frame owners. */
	public static function snapshot_type(type_definition $type): ?type_definition
	{
		if (vector_storage_kind::of($type) === vector_storage_kind::strings) return $type;
		return Lowered_Declarations::collection_record($type)
			|| ($type instanceof record_type_definition && Collection_Roles::sparse_cursor($type)) ? $type : null;
	}
}

/**
 * Stable frame geometry and the lifetime interface consumed across source units.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final class lowered_cursor_frame_plan
{
	/** PROPERTIES */
	public private(set) int $size /** uint32 */;
	public private(set) int $alignment /** uint32 */;
	public private(set) ?string $key_type;
	/** @var list<array{kind:string,offset:int,role:string}> */
	public private(set) array $slots;
	/** @var list<array{parent:int,kind:string,target:string,fields:list<int>}> */
	public private(set) array $cleanup;
	/** @var array<int,int> Capture word index to physical field. */
	public private(set) array $captures = [];
	/** @var list<int> Suspended word-local fields in binding order. */
	public private(set) array $words = [];
	/** @var list<int> Suspended text-local fields in binding order. */
	public private(set) array $text = [];
	/** @var array<int,lowered_layout> Detached signed-word layouts by physical frame field. */
	public private(set) array $records = [];
	/** @var array<int,int> Suspended owner-local logical slot to physical field. */
	public private(set) array $owners = [];

	/** CONSTRUCTOR */
	/** Publish qualified frame storage without retaining lowered bodies or AST bindings. */
	public function __construct(lowered_generator $producer)
	{
		$this->alignment = 8;
		$this->key_type = $producer->contract->key_type;
		$this->slots = [
			['kind' => 'i32', 'offset' => 0, 'role' => 'resume'],
			['kind' => 'i32', 'offset' => 4, 'role' => 'active_cleanup'],
		];
		$owner_capture = $producer->contract->direct_owner_capture();
		if ($owner_capture) {
			$role = $producer->contract->capture_type === 'weak' ? 'weak_capture' : 'owned_capture';
			$this->slots[] = ['kind' => 'ptr', 'offset' => 8, 'role' => $role];
		}
		$pin_offset = 16;
		foreach ($producer->locals as $local) {
			if (!$local instanceof generator_owner_slot || !$local->iteration_pin) continue;
			$this->owners[$local->index] = count($this->slots);
			$pin_offset = $this->append_slot('ptr', 'iteration_pin', $pin_offset);
		}
		if ($producer->contract->owned_word_capture) {
			$this->captures[0] = 2;
			$this->size = 16;
			if (isset($producer->contract->capture_types[1])) {
				$this->captures[1] = count($this->slots);
				$this->size = $this->append_slot('i64', 'capture', $this->size);
			}
			for ($i = 0; $i < $producer->word_count(); ++$i) {
				$this->words[] = count($this->slots);
				$this->size = $this->append_slot('i64', 'local', $this->size);
			}
		} elseif ($producer->contract->shared_text_fields && $producer->text_count()) {
			$this->text[0] = count($this->slots);
			$this->size = $this->append_slot('string', 'text_local', 16);
		} elseif ($producer->contract->owned_text_capture || $producer->contract->packed_typed_capture) {
			$offset = 8;
			foreach ($producer->contract->capture_types as $index => $kind) {
				$this->captures[$producer->contract->capture_offsets[$index]] = count($this->slots);
				$role = match ($kind) {
					'string' => 'owned_text_capture',
					'weak' => 'weak_capture',
					'shared', 'unique' => 'owned_capture',
					default => 'capture',
				};
				$physical = in_array($kind, ['shared', 'weak', 'unique'], true) ? 'ptr' : $kind;
				$offset = $this->append_slot($physical, $role, $offset);
			}
			for ($i = 0; $i < $producer->word_count(); ++$i) {
				$this->words[] = count($this->slots);
				$offset = $this->append_slot('i64', 'local', $offset);
			}
			for ($i = 0; $i < $producer->text_count(); ++$i) {
				$this->text[] = count($this->slots);
				$offset = $this->append_slot('string', 'text_local', $offset);
			}
			$this->size = $offset;
		} else {
			$captured_word = !$owner_capture && $producer->contract->capture_type === 'i64';
			if ($captured_word) $this->slots[] = ['kind' => 'i64', 'offset' => 8, 'role' => 'capture'];
			$words = $producer->word_count();
			if (!$owner_capture && !$captured_word && !$producer->contract->weak_yield) $words = max(1, $words);
			$role = $producer->word_count() ? 'local' : 'reserved';
			$offset = (count($this->slots) - 1) * 8;
			for ($i = 0; $i < $words; ++$i) {
				$this->words[] = count($this->slots);
				$offset = $this->append_slot('i64', $role, $offset);
			}
			$this->size = $offset;
		}
		$this->cleanup = [];
		foreach ($producer->locals as $slot => $local) {
			$operation = $local instanceof generator_finalizer ? $local->operation : null;
			$record_field = null;
			if ($local instanceof generator_owner_slot && !$local->iteration_pin) {
				$this->owners[$local->index] = count($this->slots);
				$this->size = $this->append_slot('ptr', 'owner_local', $this->size);
			}
			if ($local instanceof generator_record_guard) {
				$record_field = count($this->slots);
				$layout = $local->layout;
				$this->records[$record_field] = new lowered_layout($layout->name, $layout->fields);
				$this->slots[] = ['kind' => $layout->name, 'offset' => $this->size, 'role' => 'record_local'];
				$this->size += count($layout->fields) * 8;
			}
			$this->cleanup[] = [
				'parent' => $producer->parents[$slot],
				'kind' => match (true) {
					$local instanceof generator_owner_slot => $local->iteration_pin ? 'iteration_pin' : 'owner_drop',
					$local instanceof generator_text_slot => 'text_drop',
					$local instanceof generator_record_guard => 'record_drop',
					$operation === null => 'destructor',
					default => 'finally',
				},
				'target' => match (true) {
					$local instanceof generator_owner_slot => $local->kind->value,
					$local instanceof generator_text_slot => 'string',
					$local instanceof generator_record_guard => $local->drop->record,
					default => $operation?->signature->name ?? $local->record,
				},
				'fields' => match (true) {
					$local instanceof generator_owner_slot => [$this->binding_field($local)],
					$local instanceof generator_text_slot => [$this->binding_field($local)],
					$local instanceof generator_record_guard => [$record_field],
					default => array_map($this->binding_field(...), $operation?->arguments ?? []),
				},
			];
		}
	}

	/** METHODS */
	private function append_slot(string $kind, string $role, int $offset): int
	{
		$this->slots[] = ['kind' => $kind, 'offset' => $offset, 'role' => $role];
		return $offset + ($kind === 'string' ? lowered_slot_layout::TEXT_WORDS * 8 : 8);
	}

	/** Resolve the qualified logical value to the same physical field for all consumers. */
	public function binding_field(generator_word_slot|generator_text_slot|generator_owner_slot|null $slot): int
	{
		return match (true) {
			$slot === null => 2,
			$slot->parameter => $this->captures[$slot->index],
			$slot instanceof generator_owner_slot => $this->owners[$slot->index],
			$slot instanceof generator_text_slot => $this->text[$slot->index],
			default => $this->words[$slot->index],
		};
	}
}

/**
 * Select a frame handle independently of the retain policy used for publication.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final class generator_owner_value
{
	public private(set) ?generator_owner_slot $slot;
	public private(set) bool $require;

	public function __construct(?generator_owner_slot $slot, bool $require)
	{
		$this->slot = $slot;
		$this->require = $require;
	}

	public function name(): string
	{
		return $this->slot === null ? 'capture' : $this->slot->name();
	}
}

/**
 * Evaluate a result or execute a write using ordinary lowering and borrowed cursor storage.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final class generator_operation implements generator_word
{
	public private(set) scalar_signature $signature;
	/** @var list<generator_owner_slot|generator_word_slot|generator_text_slot|generator_handle_slot|generator_record_guard|null> Null selects the leading capture. */
	public private(set) array $arguments;
	public private(set) bool $owner_field_read;
	public private(set) bool $weak_lock_value;
	public private(set) bool $capture_field_write;
	public private(set) bool $moves_unique_capture;
	public private(set) bool $selects_weak_owner;
	public private(set) bool $temporary_word_projection;
	public private(set) bool $owner_condition;
	public private(set) bool $captured_owner_cast;
	public private(set) bool $captured_method;

	/** @param list<generator_owner_slot|generator_word_slot|generator_text_slot|generator_handle_slot|generator_record_guard|null> $arguments */
	public function __construct(scalar_signature $signature, array $arguments,
		bool $owner_field_read = false, bool $weak_lock_value = false, bool $capture_field_write = false, bool $moves_unique_capture = false, bool $selects_weak_owner = false,
		bool $temporary_word_projection = false, bool $owner_condition = false, bool $captured_owner_cast = false, bool $captured_method = false)
	{
		$this->signature = $signature;
		$this->arguments = $arguments;
		$this->owner_field_read = $owner_field_read;
		$this->weak_lock_value = $weak_lock_value;
		$this->capture_field_write = $capture_field_write;
		$this->moves_unique_capture = $moves_unique_capture;
		$this->selects_weak_owner = $selects_weak_owner;
		$this->temporary_word_projection = $temporary_word_projection;
		$this->owner_condition = $owner_condition;
		$this->captured_owner_cast = $captured_owner_cast;
		$this->captured_method = $captured_method;
	}
}

/**
 * Publish an acquired owner as the next iterator value.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final class generator_owner_yield
{
	public private(set) generator_owner_value|generator_operation|null $source;

	public function __construct(generator_owner_value|generator_operation|null $source)
	{
		$this->source = $source;
	}
}

/**
 * Address an owning handle retained across suspension and record its release policy.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final class generator_owner_slot
{
	/** PROPERTIES */
	public private(set) int $index /** uint32 */;
	public private(set) builtin_drop $kind;
	public private(set) bool $parameter;
	public private(set) bool $iteration_pin;

	/** CONSTRUCTOR */
	public function __construct(int $index /** uint32 */, builtin_drop $kind, bool $parameter = false, bool $iteration_pin = false)
	{
		$this->index = $index;
		$this->kind = $kind;
		$this->parameter = $parameter;
		$this->iteration_pin = $iteration_pin;
	}

	/** METHODS */
	public function name(): string
	{
		return ($this->parameter ? 'parameter.' : 'owner.') . $this->index;
	}
}

/**
 * Activate or replace a frame owner. A null target is the capture; a null source is empty.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final class generator_owner_write
{
	public private(set) ?generator_owner_slot $target;
	public private(set) generator_owner_value|generator_operation|null $source;
	public private(set) ?int $activate /** uint32 */;

	public function __construct(?generator_owner_slot $target, generator_owner_value|generator_operation|null $source, ?int $activate /** uint32 */ = null)
	{
		if ($target === null && $activate !== null) throw new \LogicException('A cursor capture is already active');
		$this->target = $target;
		$this->source = $source;
		$this->activate = $activate;
	}
}

/**
 * Evaluate the resolved key before the corresponding value.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final class generator_key
{
	public private(set) int|generator_string_value|generator_vector_step|generator_word|generator_box_key $value;
	public private(set) bool $format_integer;

	public function __construct(int|generator_string_value|generator_vector_step|generator_word|generator_box_key $value, bool $format_integer = false)
	{
		$this->value = $value;
		$this->format_integer = $format_integer;
	}
}

/**
 * A collection loop ends its advance state at a resolved exhausted destination.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final class generator_advance
{
	public int $exhausted;

	public function __construct(public readonly ?generator_iteration_pin $field_loop = null, public readonly ?scalar_signature $method = null, public readonly bool $keyed = false)
	{
	}
}

/**
 * Load a field from a captured inline record.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final class generator_inline_capture_field
{
	public private(set) lowered_layout $layout;
	public private(set) string $field;

	public function __construct(lowered_layout $layout, string $field)
	{
		$this->layout = $layout;
		$this->field = $field;
	}
}

/**
 * An iteration retains its selected source through suspension and releases it on scope exit.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
abstract readonly class generator_iteration_pin
{
	public function __construct(public int $live, public int $parent)
	{
	}
}

require_once __DIR__ . '/generator_records.php';

/**
 * A loop owns its current copied record until the loop exits.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final readonly class generator_record_range extends generator_iteration_pin
{
	public generator_record_collection $collection;
	public ?lowered_layout $receiver;
	public ?string $field;
	public ?generator_record_local $destination;

	/** Use a captured collection or a field of the owner selected when iteration begins. */
	public function __construct(generator_record_collection $collection, int $live, int $parent, ?lowered_layout $receiver, ?string $field, ?generator_record_local $destination)
	{
		parent::__construct($live, $parent);
		$this->collection = $collection;
		$this->receiver = $receiver;
		$this->field = $field;
		$this->destination = $destination;
	}
}

/**
 * Re-address the vector through the owner selected on entry to this traversal.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final readonly class generator_vector_field
{
	public function __construct(public lowered_layout $layout, public string $field, public generator_owner_slot $owner)
	{
	}
}

/**
 * Keep a temporary collection alive through generator traversal.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final readonly class generator_collection_temporary extends generator_iteration_pin
{
	public function __construct(public scalar_signature $factory, public ?generator_word_slot $item, int $live, int $parent)
	{
		parent::__construct($live, $parent);
	}
}

/**
 * Select the boxed key for the current yield.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final readonly class generator_box_key
{
	public function __construct(public string $kind, public bool $temporary)
	{
	}
}

/**
 * Replace the captured handle with the factory result.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final readonly class generator_capture_replace
{
	public function __construct(public scalar_signature $factory)
	{
	}
}

/**
 * Hold a record during traversal across yield points.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final readonly class generator_record_temporary extends generator_iteration_pin
{
	public function __construct(public scalar_signature $factory, int $live, int $parent)
	{
		parent::__construct($live, $parent);
	}
}

/**
 * End the pinned field traversal at its cleanup boundary.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final readonly class generator_field_end
{
	public function __construct(public generator_iteration_pin $loop)
	{
	}
}

/**
 * Read a literal, a frame string or a prepared string projection.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final class generator_string_value
{
	/** PROPERTIES */
	public private(set) ?string $bytes;
	public private(set) ?generator_text_slot $slot;
	public private(set) ?generator_operation $operation;
	public private(set) bool $temporary_unique_field;
	public private(set) bool $captured_text_method;

	/** CONSTRUCTOR */
	public function __construct(?string $bytes, ?generator_text_slot $slot = null, ?generator_operation $operation = null,
		bool $temporary_unique_field = false, bool $captured_text_method = false)
	{
		$this->bytes = $bytes;
		$this->slot = $slot;
		$this->operation = $operation;
		$this->temporary_unique_field = $temporary_unique_field;
		$this->captured_text_method = $captured_text_method;
	}

	/** METHODS */
	/** Describe this source in a lowered cursor dump. */
	public function describe(): string
	{
		return $this->operation?->signature->name ?? ($this->slot !== null ? 'text.' . $this->slot->index
			: ($this->bytes === null ? 'capture' : bin2hex($this->bytes)));
	}
}

/**
 * Publish the successful advance into the loop's existing scalar destination.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final readonly class generator_iteration_write
{
	public function __construct(public generator_word_slot $slot)
	{
	}
}

/**
 * A string object in the producer's private frame storage.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final class generator_text_slot
{
	public private(set) int $index /** uint32 */;
	public private(set) bool $parameter;

	public function __construct(int $index /** uint32 */, bool $parameter = false)
	{
		$this->index = $index;
		$this->parameter = $parameter;
	}
}

/**
 * A retained provider handle has one pointer of storage and a nonthrowing empty constructor.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final class generator_handle_slot
{
	public function __construct(public private(set) string $storage, public private(set) generator_word_slot $word,
		public private(set) int $live /** uint32 */)
	{
	}
}

/**
 * Assign a string value to its suspended local slot.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final readonly class generator_text_write
{
	public function __construct(public generator_text_slot $target, public generator_string_value $value, public ?int $activate)
	{
	}
}

/**
 * Operations on the generator's scalar or owner capture.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
enum generator_scalar_step {
	case capture;
}

/**
 * Operations on the pinned collection and its traversal position.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
enum generator_vector_step
{
	case start;
	case yield_current;
	case current_key;
	case temporary_hash_key;
	case clear_capture;
}

/**
 * Release the iteration scope before jumping back to its advance state.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final readonly class generator_backedge
{
	/** @param list<lowered_destructor|generator_iteration_pin|generator_text_slot|generator_owner_slot|generator_handle_slot|generator_finalizer|generator_record_guard> $drops */
	public function __construct(public int $target, public array $drops, public int $live)
	{
	}
}

/**
 * Each yield ends a state. Completion closes the frame.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final class lowered_generator
{
	use Generator_Records;
	use Generator_Words, Generator_Control;

	/** PROPERTIES */
	/** @var list<list<lowered_output|generator_guard_activation|generator_advance|generator_backedge|generator_vector_step|generator_key|int>> */
	public array $states = [];
	/** @var array<string,lowered_layout> Concrete layouts read while resuming. */
	public array $layouts = [];
	/** Only protected cursors need a throwing completion path. */
	public private(set) bool $has_finalizers = false;
	/** @var list<lowered_destructor|generator_iteration_pin|generator_text_slot|generator_owner_slot|generator_handle_slot|generator_finalizer|generator_record_guard> Frame cleanup actions in activation order. */
	public array $locals = [];
	/** @var int[] Parent cleanup chain for each activated local, zero means only the capture is live. */
	public array $parents = [];
	/** @var array<int,generator_text_slot> Local declaration identity is resolved only during lowering. */
	private array $text_slots = [];
	/** @var array<int,generator_text_slot> Captured strings constructed when the cursor opens. */
	private array $parameter_text = [];
	/** @var array<int,generator_handle_slot> */
	private array $handle_slots = [];
	/** @var array<int,true> Bindings that need the ordinary conversion and storage operations. */
	private array $typed_words = [];
	/** @var array<int,type_definition> Private values accessed through the frame's owned slots during lowering. */
	private array $snapshots = [];
	/** @var array<int,generator_owner_slot> */
	private array $owner_slots = [];
	/** @var array<int,generator_owner_slot> Captured owner bindings already live at cursor open. */
	private array $parameter_owners = [];
	/** Publishes a synchronous helper while lowering the cursor body. */
	private \Closure $lower_operation;
	/** Keep both declared conversion targets until the suspended operations have been built. */
	private iterable_type $outputs;
	/** Bound only while resolving a suspended keyed iterator body. */
	private bool $temporary_box = false;
	private ?ast_local_binding $boxed_element = null;
	private ?ast_local_binding $iteration_key = null;
	private ?ast_local_binding $temporary_hash_key = null;
	private bool $snapshot_extent_considered = false;
	private ?ast_local_binding $record_element = null;
	private ?lowered_layout $record_element_layout = null;

	/** CONSTRUCTOR */
	public function __construct(public private(set) lowered_cursor_contract $contract, private bool $scalar_provider = false)
	{
	}

	/** METHODS */
	/**
	 * Split the prepared producer at value publications and record each activated local.
	 * Stage 3: split direct and shared producers only at prepared suspension points.
	 */
	#[Migrated('M14')]
	#[Action('generator_body')]
	#[Consumes(Contract::SEMANTIC_FACTS)]
	#[Produces(Contract::PHYSICAL_PLAN)]
	public function lower(ast_function_declaration $fn, Lowered_Declarations $declarations, \Closure $lower_operation): void
	{
		$fn->body()->require_prepared();
		$state = [];
		if ($this->contract->private_snapshot !== cursor_snapshot_kind::boxed_values && ($snapshot = $this->contract->snapshot_parameter($fn))) {
			$this->snapshots[spl_object_id($snapshot)] = $snapshot->type_def();
		}
		foreach ($fn->parameters as $i => $parameter) {
			$id = spl_object_id($parameter);
			$type = $parameter->type_def();
			if (Lowered_Declarations::word_value($type) && !Physical_Storage::direct_field_word($type)) $this->typed_words[$id] = true;
			if (!$this->contract->packed_captures()) continue;
			$kind = $this->contract->owner_capture($i);
			$offset = $this->contract->capture_offsets[$i];
			$storage = $this->contract->capture_types[$i];
			if ($kind !== null) $this->parameter_owners[$id] = new generator_owner_slot($offset, $kind, parameter: true);
			elseif ($storage === 'string') $this->parameter_text[$id] = new generator_text_slot($offset, parameter: true);
			else $this->parameter_words[$id] = new generator_word_slot($offset, parameter: true, storage: $storage);
		}
		$this->outputs = $fn->return_type_def();
		$this->lower_operation = $lower_operation;
		try {
			$this->steps($fn->body()->statements, $fn->parameters[0] ?? null, null, $declarations, $state, 0);
		} finally {
			$this->snapshots = [];
			unset($this->lower_operation, $this->outputs);
		}
		$this->states[] = $state;
	}

	public function owner_count(): int
	{
		return count($this->owner_slots);
	}

	/** Resolve a named handle to its frame storage using the prepared handle conversion. */
	private function owner_value(ast_expression $e, int $conversion /** uint16 */, ?ast_parameter_declaration $capture, builtin_drop $kind = builtin_drop::shared): generator_owner_value
	{
		$type = Resolved_Value::record_owner($e->type_def());
		if (!$e instanceof ast_name_expression || $type === null || Lowered_Declarations::owner_kind($type) !== $kind
			|| ($binding = $e->local_binding()) === null
			|| !in_array($conversion, [value_conversion::identity, value_conversion::owner_view, value_conversion::require_owner_view, value_conversion::require_owner], true)) Scalar_Lowering::unsupported($e);
		$id = spl_object_id($binding);
		$slot = $this->parameter_owners[$id] ?? $this->owner_slots[$id] ?? ($binding === $capture ? null : Scalar_Lowering::unsupported($e));
		return new generator_owner_value($slot, in_array($conversion, [value_conversion::require_owner_view, value_conversion::require_owner], true));
	}

	/** Select the source before activation or replacement of a typed frame slot. */
	private function owner_source(ast_expression $source, int $conversion /** uint16 */, ?ast_parameter_declaration $capture,
		builtin_drop $kind): generator_owner_value|generator_operation|null
	{
		if ($source instanceof ast_struct_default || ($source instanceof ast_keyword_expression
			&& $source->type_def()->scalar_kind() === value_kind::null && $conversion === value_conversion::empty_owner)) return null;
		if ($source instanceof ast_name_expression && $source->local_binding() !== null)
			return $this->owner_value($source, $conversion, $capture, $kind);
		if ($source instanceof ast_ownership_expression && $source->operand instanceof ast_name_expression
			&& $source->operand->local_binding() !== null) {
			if ($kind === builtin_drop::unique && $source->transfer === move_postcondition::empty_owner)
				return $this->owner_value($source->operand, $conversion, $capture, $kind);
			if ($kind === builtin_drop::weak && $source->operation === 'weak')
				return $this->owner_value($source->operand, value_conversion::identity, $capture);
		}
		return $this->computed_operation($source, $conversion, $capture, $kind);
	}

	/** @return \Generator<int,ast_local_binding> Resolved frame bindings used by the source operation. */
	private function frame_bindings(ast_expression|ast_statement $source): \Generator
	{
		if ($source instanceof ast_foreach_statement) {
			yield $source->source_value->local_binding();
			return;
		}
		if ($source instanceof ast_collection_call && $source->parent instanceof ast_foreach_statement) {
			// A synthetic loop operation observes only its receiver, never the loop body.
			$root = $source->receiver;
			if ($root instanceof ast_field_expression) $root = $root->receiver;
			yield $root->local_binding();
			return;
		}
		if ($source instanceof ast_try_statement) {
			yield from $this->finalizer_bindings($source->finalizer);
			return;
		}
		if ($source::class === ast_local_declaration::class) yield $source;
		if ($source::class === ast_assignment_statement::class || $source::class === ast_update_statement::class) yield $source->local_def();
		$block = $source->parent;
		while ($block !== null && !$block instanceof ast_statement_block) $block = $block->parent;
		foreach ($block?->references ?? [] as $reference) {
			if ($reference->start < $source->start || $reference->end > $source->end || ($binding = $reference->local_binding()) === null) continue;
			yield $binding;
		}
	}

	/**
	 * Visit finalizer reads and write-only targets, including nested lexical scopes.
	 * @return \Generator<int,ast_local_binding>
	 */
	private function finalizer_bindings(ast_block $block): \Generator
	{
		foreach ($block->references as $read) if (($local = $read->local_binding()) !== null) yield $local;
		foreach ($block->statements as $s) {
			if ($s::class === ast_assignment_statement::class || $s::class === ast_update_statement::class) yield $s->local_def();
			if ($s instanceof ast_if_statement) {
				foreach ($s->arms as $arm) yield from $this->finalizer_bindings($arm->body);
			} elseif ($s instanceof ast_try_statement) {
				yield from $this->finalizer_bindings($s->body);
				yield from $this->finalizer_bindings($s->finalizer);
			} elseif ($s instanceof ast_repeating_statement || $s instanceof ast_block_statement) {
				if ($s instanceof ast_for_statement) {
					foreach ([...$s->initializers, ...$s->updates] as $op) yield from $this->frame_bindings($op);
				}
				yield from $this->finalizer_bindings($s->body);
			}
		}
	}

	/** A borrowed destructuring source aliases the existing frame storage for its ordered reads. */
	private function frame_storage(ast_local_binding $binding): ast_local_binding
	{
		if ($binding instanceof ast_destructure_source && $binding->borrow && $binding->initializer instanceof ast_name_expression
			&& ($original = $binding->initializer->local_binding()) !== null && isset($this->snapshots[spl_object_id($original)])) return $original;
		return $binding;
	}

	/** Bind native handles, owned snapshots and non-word numeric parameters through ordinary prepared operations. */
	private function uses_frame_operation(ast_expression|ast_statement $source): bool
	{
		if (($source instanceof ast_call_expression || $source instanceof ast_call_statement) && $this->scalar_operation($source)) return true;
		$collection = in_array($this->contract->capture_type, ['vector', 'hash'], true);
		if (!$collection && !$this->snapshots && !$this->typed_words && !$this->handle_slots) return false;
		foreach ($this->frame_bindings($source) as $binding) {
			$id = spl_object_id($this->frame_storage($binding));
			if ($collection && $binding instanceof ast_parameter_declaration) return true;
			if (isset($this->snapshots[$id]) || isset($this->typed_words[$id]) || isset($this->handle_slots[$id])) return true;
		}
		return false;
	}

	/** Bind the expression's resolved locals directly to their suspended frame slots. */
	private function computed_operation(ast_expression|ast_statement $source, int $conversion /** uint16 */, ?ast_parameter_declaration $capture,
		?builtin_drop $kind = null, ?type_definition $destination = null, bool $condition = false,
		?generator_word_slot $position = null, bool $temporary_word_projection = false): generator_operation
	{
		$slots = $types = $snapshots = [];
		foreach ($this->frame_bindings($source) as $binding) {
			$argument = spl_object_id($binding);
			if (isset($types[$argument])) continue;
			$binding = $this->frame_storage($binding);
			$id = spl_object_id($binding);
			if (isset($this->snapshots[$id])) $snapshots[$argument] = $this->snapshots[$id];
			$slot = $this->handle_slots[$id] ?? $this->owner_slots[$id] ?? $this->parameter_owners[$id] ?? $this->parameter_words[$id]
				?? $this->word_slots[$id] ?? $this->text_slots[$id] ?? $this->parameter_text[$id] ?? $this->record_guards[$id] ?? null;
			if ($slot instanceof generator_record_guard && $source !== $binding) Scalar_Lowering::unsupported($source);
			// Both size and item operations must keep reading the owner selected on loop entry.
			if ($source instanceof ast_collection_call && $source->receiver instanceof ast_field_expression
				&& $source->parent instanceof ast_foreach_statement) $slot = $this->owner_slots[spl_object_id($source->parent)];
			if ($slot === null && $binding !== $capture) continue;
			$type = match (true) {
				$slot instanceof generator_owner_slot => $slot->kind->value,
				$slot instanceof generator_word_slot, $slot instanceof generator_handle_slot => $slot->storage,
				$slot instanceof generator_text_slot => 'string',
				$slot instanceof generator_record_guard => $slot->layout->name,
				default => $this->contract->capture_type === 'hash' ? 'hash_string' : $this->contract->capture_type,
			};
			if (!$slot instanceof generator_handle_slot && !$slot instanceof generator_record_guard && !in_array($type, ['shared', 'weak', 'unique', 'i64', 'f64', 'string', 'hash_string', 'vector', ...lowered_layout::NARROW_WORDS], true)) Scalar_Lowering::unsupported($source);
			$slots[$argument] = $slot;
			$types[$argument] = $type;
		}
		if ($position !== null) {
			$id = spl_object_id($source instanceof ast_foreach_statement ? $source->value : $source->arguments[0]);
			$types[$id] = 'i64';
			$slots[$id] = $position;
		}
		$text_projection = $this->contract->shared_text_fields || $this->contract->weak_text_key
			|| ($this->contract->weak_yield && $this->contract->key_type === 'string');
		$owner_field_read = ($this->contract->owned_word_capture || $this->contract->shared_field_yield || $text_projection)
			&& $source instanceof ast_field_expression
			&& ($source->type_def() === $this->outputs->iteration_value_type() || ($text_projection && $source->type_def()->scalar_kind() === value_kind::string))
			&& self::owner_field($source)
			&& ($this->reads_captured_receiver($source->receiver, $capture)
				|| ($source->receiver instanceof ast_name_expression && ($binding = $source->receiver->local_binding()) !== null
					&& ($local = $this->owner_slots[spl_object_id($binding)] ?? null) !== null
					&& (($this->contract->capture_type === 'unique' && self::unique_frame_local($local))
						|| ($this->contract->shared_field_effects && self::shared_frame_local($local)))));
		$weak_lock_value = $this->contract->shared_lock_yield && $kind === builtin_drop::shared
			&& $source instanceof ast_ownership_expression && $source->operation === 'lock'
			&& $source->operand instanceof ast_name_expression && Resolved_Value::storage_mode($source->operand->type_def()) === value_storage_mode::weak;
		$write = $source instanceof ast_property_write_expression ? $source->write : $source;
		$unique_numeric_write = $this->contract->owned_word_capture && $this->contract->capture_types === ['unique']
			&& $this->contract->key_type === null && $source === $write && $write instanceof ast_statement
			&& Scalar_Function_Lowering::numeric_field_mutation($write) && $write->target instanceof ast_field_expression
			&& $write->target->field_access === record_access::checked_unique
			&& $write->target->write_selection === field_write_selection::before_rhs
			&& $write->target->type_def()->signed_word_scalar();
		$capture_field_write = $write instanceof ast_statement
			&& ($unique_numeric_write || ($this->contract->shared_field_effects && Scalar_Function_Lowering::numeric_field_mutation($write))
				|| ($this->contract->shared_text_fields && Scalar_Function_Lowering::string_field_mutation($write)))
			&& $write->target instanceof ast_field_expression && self::owner_field($write->target)
			&& $this->reads_captured_receiver($write->target->receiver, $capture);
		$moves_unique_capture = $this->contract->owned_word_capture && $capture !== null && Resolved_Value::storage_mode($capture->type_def()) === value_storage_mode::unique
			&& $source instanceof ast_call_expression && (
				($this->contract->key_type === 'string' && $source->type_def()->signed_word_scalar())
				|| ($this->contract->capture_types === ['unique', 'i64'] && $kind === builtin_drop::unique
					&& $source->type_def() === $capture->type_def())
			) && $this->moves_unique_capture($source, $capture);
		$selects_weak_owner = $kind === builtin_drop::weak && $source instanceof ast_match_expression
			&& $source->type_def() === $this->outputs->iteration_value_type();
		$owner_condition = $source instanceof ast_expression && (
			($this->contract->shared_field_effects && $source->type_def()->scalar_kind() === value_kind::boolean && self::owner_condition($source))
			|| ($this->contract->owned_word_capture && $this->contract->capture_types === ['weak']
				&& self::weak_capture_condition($source, $capture))
		);
		$captured_owner_cast = $this->contract->shared_field_effects && $source instanceof ast_object_access_expression
			&& !$source->test && $kind === builtin_drop::shared && $this->reads_captured_receiver($source->operand, $capture);
		$interface_capture = $this->contract->owned_word_capture && $this->contract->capture_types === ['shared']
			&& $capture !== null && Resolved_Value::storage_mode($capture->type_def()) === value_storage_mode::shared
			&& !Resolved_Value::allows_absence($capture->type_def()) && Resolved_Value::record_owner($capture->type_def())->payload->declaration->kind === record_kind::interface_type;
		$captured_method = ($this->contract->shared_field_effects || $interface_capture)
			&& $this->captured_method($source, $capture);
		return new generator_operation(($this->lower_operation)($source, $conversion, $kind, $types, $destination, $condition, $snapshots),
			array_values($slots), $owner_field_read, $weak_lock_value, $capture_field_write, $moves_unique_capture, $selects_weak_owner,
			$temporary_word_projection, $owner_condition, $captured_owner_cast, $captured_method);
	}

	/** Recognize a synchronous operation on the selected shared capture. */
	private function captured_method(ast_expression|ast_statement $source, ?ast_parameter_declaration $capture): bool
	{
		$discard = $source instanceof ast_discard_statement;
		$member = $discard ? $source->value : $source;
		if ($member::class === ast_binary_expression::class && $member->operator === binary_operator::coalesce
			&& $member->type_def()->signed_word_scalar()) $member = $member->left;
		if ($member instanceof ast_nullsafe_member && !$member->has_suffix()) $member = $member->operand;
		return $member instanceof ast_call_expression && $member->receiver !== null
			&& $this->reads_captured_receiver($member->receiver, $capture)
			&& $member->has_direct_signature() && ($target = $member->implementation()) instanceof ast_function_declaration
			&& $target->has_receiver() && !$target->is_async && !$target->returns_reference && $target->variadic_slot() === null
			&& ($discard ? $target->return_type_def()->return_behavior() === return_behavior::no_value : $target->return_type_def()->signed_word_scalar());
	}

	/** Check the prepared move against the target's by-value parameter and written operand order. */
	private function moves_unique_capture(ast_call_expression $call, ast_parameter_declaration $capture): bool
	{
		if (!$call->has_direct_signature() || !($callee = $call->implementation()) instanceof ast_function_declaration
			|| $callee->has_receiver() || $callee->is_async || $callee->returns_reference || count($callee->parameters) !== 2
			|| count($call->arguments) !== 2 || $callee->variadic_slot() !== null) return false;
		foreach ($call->arguments as $written => $argument) {
			if (!$argument instanceof ast_ownership_expression || $argument->transfer !== move_postcondition::empty_owner
				|| !$argument->operand instanceof ast_name_expression || $argument->operand->local_binding() !== $capture) continue;
			$index = $call->named->slots[$written] ?? $written;
			$owner = $callee->parameters[$index];
			$suffix = $callee->parameters[1 - $index];
			return $owner->mode === passing_mode::value && $owner->type_def() === $capture->type_def()
				&& $suffix->mode === passing_mode::value && $suffix->type_def()->signed_word_scalar();
		}
		return false;
	}

	/** A checked field borrows either the owner capture or a temporary lock of its observer. */
	private function reads_captured_receiver(ast_expression $receiver, ?ast_parameter_declaration $capture): bool
	{
		if ($this->contract->capture_type === 'weak') {
			if (!$receiver instanceof ast_ownership_expression || $receiver->operation !== 'lock') return false;
			$receiver = $receiver->operand;
		}
		return $receiver instanceof ast_name_expression && $receiver->local_binding() === $capture;
	}

	public function has_handles(): bool
	{
		return $this->handle_slots !== [];
	}

	public function text_count(): int
	{
		return count($this->text_slots);
	}

	/** Resolve a string yield or assignment from a literal, capture or frame slot. */
	private function text_value(ast_expression $e, ?ast_parameter_declaration $capture): generator_string_value
	{
		if ($e instanceof ast_string_expression) return new generator_string_value($e->bytes());
		if (($e instanceof ast_field_expression && self::owner_field($e)) || ($e instanceof ast_call_expression && self::call_uses_owner($e))
			|| $this->uses_frame_operation($e)) {
			$temporary = ($this->contract->temporary_text_field || $this->contract->shared_text_fields) && $e instanceof ast_field_expression
				&& $e->type_def()->scalar_kind() === value_kind::string && $e->field_access === record_access::temporary_unique
				&& ($receiver = $e->receiver) instanceof ast_call_expression && !$receiver->arguments && $receiver->has_direct_signature()
				&& ($factory = $receiver->implementation()) instanceof ast_function_declaration && !$factory->parameters
				&& !$factory->is_async && !$factory->has_receiver() && !$factory->returns_reference;
			$method = $this->contract->shared_text_fields && $e instanceof ast_call_expression
				&& $e->receiver !== null && $this->reads_captured_receiver($e->receiver, $capture)
				&& !$e->arguments && $e->has_direct_signature()
				&& ($target = $e->implementation()) instanceof ast_function_declaration && $target->has_receiver()
				&& !$target->parameters && !$target->is_async && !$target->returns_reference && $e->type_def()->scalar_kind() === value_kind::string;
			return new generator_string_value(null, operation: $this->computed_operation($e, value_conversion::identity, $capture),
				temporary_unique_field: $temporary, captured_text_method: $method);
		}
		if ($e instanceof ast_name_expression && ($local = $e->local_binding()) !== null) {
			$id = spl_object_id($local);
			if (($slot = $this->text_slots[$id] ?? $this->parameter_text[$id] ?? null) !== null) return new generator_string_value(null, $slot);
			if ($this->contract->capture_type === 'string' && $local === $capture) return new generator_string_value(null);
		}
		Scalar_Lowering::unsupported($e);
	}

	/**
	 * Give each traversal its own position, limit, key and current item.
	 * @param array<int,object|int> $state
	 */
	private function word_collection_loop(ast_foreach_statement $s, ?ast_parameter_declaration $capture, Lowered_Declarations $declarations,
		array &$state, int $live, ?generator_vector_field $field = null): void
	{
		$remaining /** uint32 */ = 64;
		$stable = $this->stable_snapshot_candidate($s, $capture)
			&& $this->snapshot_neutral_states($this->states, 0, $remaining)
			&& $this->snapshot_neutral_state($state, $remaining);
		$position = $this->temporary_word();
		$limit = $this->temporary_word();
		$state[] = new generator_word_write($position, 0);
		$native = $s->source_value instanceof ast_name_expression && $s->limit_call === null
			&& isset($this->snapshots[spl_object_id($s->source_value->local_binding())]);
		$limit_source = $native ? $s : $s->limit_call;
		$size = $limit_source ? $this->computed_operation($limit_source, value_conversion::identity, $capture)
			: new generator_vector_read(field: $field);
		$state[] = new generator_word_write($limit, $size);
		$test = new generator_target($live);
		$test->state = count($this->states) + 1;
		$this->goto_state($state, $test, $live);
		$check = new generator_target($live);
		$check->state = $test->state + 1;
		$body = new generator_target($live);
		$end = new generator_target($live);
		$this->end_state($state, new generator_test($position, 'slt', $limit, $check, $end));
		if ($s->sparse_next === null) {
			$this->end_state($state, new generator_test($position, 'slt', $size, $body, $end));
		} else {
			$this->checked_sparse_selection($s->sparse_next, $capture, $position, $limit, $size, $body, $end, $state, $live);
		}
		$body->state = count($this->states);
		$iteration = $live;
		if ($s->key !== null && $s->key_call) {
			$key = $this->computed_operation($s->key_call, value_conversion::identity, $capture, position: $position);
			$this->store_iteration($s->key, $key, $state, $iteration);
		}
		$read = $native ? $s : ($s->keys_only ? $s->key_call : $s->item_call);
		$value = $read ? $this->computed_operation($read, value_conversion::identity, $capture, destination: $native ? $s->value->type_def() : null, position: $position)
			: new generator_vector_read($position, $field);
		$this->store_iteration($s->value, $value, $state, $iteration);
		if ($s->key !== null && !$s->key_call) $this->store_iteration($s->key, $position, $state, $iteration);
		if ($s->destination !== $s->value) {
			$state[] = new generator_word_write($this->word_binding($s->destination, $capture, $s), $this->word_slots[spl_object_id($s->value)]);
		}
		$state[] = new generator_word_write($position, new generator_word_binary(scalar_opcode::add, $position, 1));
		$id = spl_object_id($s);
		$this->loop_targets[$id] = [$end, $test];
		$inner = $this->steps($s->body->statements, $capture, $s->value, $declarations, $state, $iteration);
		$this->goto_state($state, $test, $inner);
		$end->state = count($this->states);
		if ($stable && $this->snapshot_neutral_states($this->states, $body->state, $remaining, $value)) {
			$this->states[$test->state] = [new generator_test($position, 'slt', $limit, $body, $end)];
			$this->states[$check->state] = [new generator_jump($body, [])];
		}
		unset($this->loop_targets[$id]);
	}

	/** The table owns iteration order. Save its initial bound and reload its current rows at each resume.
	 * @param array<int,object|int> $state */
	private function boxed_collection_loop(ast_foreach_statement $s, ast_parameter_declaration $capture, Lowered_Declarations $declarations,
		array &$state, int $live): void
	{
		$kind = $capture->type_def()->name;
		$position = $this->temporary_word();
		$limit = $this->temporary_word();
		$state[] = new generator_word_write($position, 0);
		$state[] = new generator_word_write($limit, new generator_boxed_limit($kind));
		$advance = new generator_target($live);
		$advance->state = count($this->states) + 1;
		$this->goto_state($state, $advance, $live);
		$body = new generator_target($live);
		$body->state = $advance->state + 1;
		$end = new generator_target($live);
		$this->end_state($state, new generator_boxed_advance($kind, $position, $limit, $body, $end, $s->key !== null));
		$this->boxed_element = $s->value;
		$this->iteration_key = $s->key;
		$id = spl_object_id($s);
		$this->loop_targets[$id] = [$end, $advance];
		$inner = $this->steps($s->body->statements, $capture, $s->value, $declarations, $state, $live);
		$this->goto_state($state, $advance, $inner);
		$end->state = count($this->states);
		$this->boxed_element = $this->iteration_key = null;
		unset($this->loop_targets[$id]);
	}

	/** A checked provider selects a live slot. Both extents still bound each visit.
	 * @param array<int,object|int> $state */
	private function checked_sparse_selection(ast_collection_call $advance, ?ast_parameter_declaration $capture, generator_word_slot $position,
		generator_word_slot $limit, generator_word $size, generator_target $body, generator_target $end, array &$state, int $live /** uint32 */): void
	{
		$next = $this->temporary_word();
		$state[] = new generator_word_write($next, $this->computed_operation($advance, value_conversion::identity, $capture, position: $position));
		$within_initial = new generator_target($live);
		$this->end_state($state, new generator_test($next, 'sgt', $position, $within_initial, $end));
		$within_initial->state = count($this->states);
		$within_current = new generator_target($live);
		$this->end_state($state, new generator_test($next, 'sle', $limit, $within_current, $end));
		$within_current->state = count($this->states);
		$this->end_state($state, new generator_test($next, 'sle', $size, $body, $end));
		$state[] = new generator_word_write($position, new generator_word_binary(scalar_opcode::subtract, $next, 1));
	}

	/** Limit this proof to the first direct traversal of a canonical private dense snapshot. */
	private function stable_snapshot_candidate(ast_foreach_statement $loop, ?ast_parameter_declaration $capture): bool
	{
		if ($this->snapshot_extent_considered || $this->contract->private_snapshot !== cursor_snapshot_kind::dense_integer_vector
			|| $capture === null || $capture->mode !== passing_mode::value
			|| !$loop->source_value instanceof ast_name_expression || $loop->source_value->local_binding() !== $capture
			|| $loop->limit_call?->name !== 'size' || $loop->item_call?->name !== 'at' || $loop->key_call !== null) return false;
		$this->snapshot_extent_considered = true;
		for ($scope = $loop->parent; !$scope instanceof ast_function_body; $scope = $scope->parent) {
			if (!$scope instanceof ast_block && !$scope instanceof ast_block_statement && !$scope instanceof ast_try_statement) return false;
		}
		return true;
	}

	/** A bounded scan of already lowered effects rejects unknown uses of the captured slot.
	 * @param list<list<object|int>> $states
	 */
	private function snapshot_neutral_states(array $states, int $first /** uint32 */, int &$remaining /** uint32 */,
		int|generator_word|null $selection = null): bool
	{
		for ($i = $first, $end = count($states); $i < $end; ++$i) {
			if (!$this->snapshot_neutral_state($states[$i], $remaining, $selection)) return false;
		}
		return true;
	}

	/** @param list<object|int> $state */
	private function snapshot_neutral_state(array $state, int &$remaining /** uint32 */, int|generator_word|null $selection = null): bool
	{
		foreach ($state as $step) {
			if (!$this->snapshot_neutral_step($step, $remaining, $selection)) return false;
		}
		return true;
	}

	/** A finalizer activation is inert. Check its prepared operands at transfers that execute it. */
	private function snapshot_neutral_step(mixed $step, int &$remaining /** uint32 */, int|generator_word|null $selection = null): bool
	{
		if ($remaining === 0) return false;
		--$remaining;
		return match (true) {
			is_int($step), $step instanceof generator_word_slot, $step instanceof lowered_output,
			$step instanceof generator_guard_activation, $step instanceof generator_finalizer, $step === generator_exit::complete => true,
			$step instanceof generator_operation => $step === $selection || !in_array(null, $step->arguments, true),
			$step instanceof generator_word_write => $this->snapshot_neutral_step($step->value, $remaining, $selection),
			$step instanceof generator_key => $this->snapshot_neutral_step($step->value, $remaining, $selection),
			$step instanceof generator_word_binary, $step instanceof generator_test =>
				$this->snapshot_neutral_step($step->left, $remaining, $selection)
				&& $this->snapshot_neutral_step($step->right, $remaining, $selection),
			$step instanceof generator_jump => $this->snapshot_neutral_drain($step, $remaining),
			default => false,
		};
	}

	/** An executed cleanup may write through operands even when its activation did not. */
	private function snapshot_neutral_drain(generator_jump $jump, int &$remaining /** uint32 */): bool
	{
		foreach ($jump->drops as $drop) {
			if ($remaining === 0) return false;
			--$remaining;
			if ($drop instanceof lowered_destructor && !$drop->needs_receiver()) continue;
			if (!$drop instanceof generator_finalizer || in_array(null, $drop->operation->arguments, true)) return false;
		}
		return true;
	}

	/** Copy each produced value to an independent frame slot before advancing.
	 * @param array<int,object|int> $state */
	private function store_iteration(ast_produced_binding $binding, generator_word $value, array &$state, int &$live): void
	{
		$id = spl_object_id($binding);
		if ($binding->type_def()->scalar_kind() === value_kind::string) {
			$slot = $this->text_slots[$id] = new generator_text_slot($this->text_count());
			$this->parents[] = $live;
			$this->locals[] = $slot;
			$live = count($this->locals);
			$state[] = new generator_text_write($slot, new generator_string_value(null, operation: $value), $live);
		} else {
			$slot = $this->word_slots[$id] = new generator_word_slot($this->word_count());
			$state[] = new generator_word_write($slot, $value);
		}
	}

	/**
	 * Pin this receiver until its traversal exits, including transfers to an enclosing loop.
	 * @param array<int,object|int> $state
	 */
	private function field_collection_loop(ast_foreach_statement $s, ast_field_expression $source, ast_parameter_declaration $capture,
		Lowered_Declarations $declarations, array &$state, int $parent): void
	{
		$layout = $declarations->collect_layout($capture->type_def()->payload, $this->layouts);
		if (!$s->item_call && ($layout->fields[$source->field] ?? null) !== 'vector') Scalar_Lowering::unsupported($source);
		$owner = $this->owner_slots[spl_object_id($s)] = new generator_owner_slot($this->owner_count(), builtin_drop::shared, iteration_pin: true);
		$this->parents[] = $parent;
		$this->locals[] = $owner;
		$live = count($this->locals);
		$state[] = new generator_owner_write($owner, new generator_owner_value($this->parameter_owners[spl_object_id($capture)] ?? null, true), $live);
		$this->word_collection_loop($s, $capture, $declarations, $state, $live, new generator_vector_field($layout, $source->field, $owner));
		$after = new generator_target($parent);
		$this->goto_state($state, $after, $live);
		$after->state = count($this->states);
	}

	/** Native integer vector parameters already have a cursor. Locals use private ownership. */
	private function local_snapshot(type_definition $type): ?type_definition
	{
		if (vector_storage_kind::of($type) === vector_storage_kind::integers) return $type;
		if ($type instanceof nullable_enum_type_definition && carrier_storage::of($type) === carrier_storage::split) return $type;
		return lowered_cursor_contract::snapshot_type($type);
	}

	/**
	 * Partition the prepared statements at transfers and suspension points.
	 * @param ast_statement[] $statements
	 * @param array<int,object|int> $state
	 */
	private function steps(array $statements, ?ast_parameter_declaration $capture, ?ast_local_binding $element,
		Lowered_Declarations $declarations, array &$state, int $live): int
	{
		foreach ($statements as $s) {
			if ($s instanceof ast_destructure_source && $this->frame_storage($s) !== $s) continue;
			if ($s instanceof ast_destructure_source && $s->borrow && $this->contract->capture_type === 'vector'
				&& $s->initializer instanceof ast_name_expression && $s->initializer->local_binding() === $capture) {
				$this->destructure_vectors[spl_object_id($s)] = true;
			} elseif ($s::class === ast_local_declaration::class && $s->type_def() instanceof runtime_handle_type
				&& $s->type_def()->supports_value_copy() && $s->initializer !== null) {
				$this->parents[] = $live;
				$live = count($this->locals) + 1;
				$slot = new generator_handle_slot(Scalar_Function_Lowering::native_value_name($s->type_def()), $this->temporary_word(), $live);
				$this->handle_slots[spl_object_id($s)] = $slot;
				$this->locals[] = $state[] = $slot;
				$state[] = $this->computed_operation($s, $s->initialization(), $capture);
			} elseif (($write = $this->frame_statement($s, $capture)) !== null) {
				$state[] = $write;
			} elseif ($s instanceof ast_throw_statement) {
				$state[] = $this->computed_operation($s, value_conversion::identity, $capture);
				break;
			} elseif ($s instanceof ast_block_statement || $s instanceof ast_try_statement) {
				$scope = $live;
				if ($s instanceof ast_try_statement) {
					$this->has_finalizers = true;
					$scope = count($this->locals) + 1;
					$this->parents[] = $live;
					$operation = $this->computed_operation($s, value_conversion::identity, $capture);
					$this->locals[] = $state[] = new generator_finalizer($operation, $scope, $live);
				}
				$inner = $this->steps($s->body->statements, $capture, $element, $declarations, $state, $scope);
				if ($live !== $inner) {
					$after = new generator_target($live);
					$this->goto_state($state, $after, $inner);
					$after->state = count($this->states);
				}
			} elseif (($s::class === ast_local_declaration::class || $s instanceof ast_destructure_source) && $s->initializer !== null
				&& (($snapshot = $this->local_snapshot($s->type_def())) !== null
					|| (($owner = Resolved_Value::record_owner($s->type_def())) !== null && Scalar_Function_Lowering::error_type($s->type_def()) === null))) {
				if ($snapshot !== null) {
					$kind = builtin_drop::shared;
					$value = $this->computed_operation($s->initializer, $s->initialization(), $capture, $kind, $snapshot);
					$this->snapshots[spl_object_id($s)] = $snapshot;
				} else {
					$kind = Lowered_Declarations::owner_kind($owner);
					$value = $this->owner_source($s->initializer, $s->initialization(), $capture, $kind);
				}
				$slot = $this->owner_slots[spl_object_id($s)] = new generator_owner_slot($this->owner_count(), $kind);
				$this->parents[] = $live;
				$this->locals[] = $slot;
				$live = count($this->locals);
				$state[] = new generator_owner_write($slot, $value, $live);
			} elseif (($s::class === ast_assignment_statement::class && $s->operator === null || $s instanceof ast_unset_statement)
				&& (($slot = $this->owner_slots[spl_object_id($s->local_def())] ?? $this->parameter_owners[spl_object_id($s->local_def())] ?? null) !== null
					|| ($s->local_def() === $capture && $this->contract->owner_capture() !== null))) {
				$kind = $slot?->kind ?? $this->contract->owner_capture();
				$value = $s instanceof ast_unset_statement ? null : $this->owner_source($s->value, $s->conversion(), $capture, $kind);
				$state[] = new generator_owner_write($slot, $value);
			} elseif ($s::class === ast_local_declaration::class && $s->type_def()->scalar_kind() === value_kind::string && $s->initialization() === value_conversion::identity) {
				$value = $this->text_value($s->initializer, $capture);
				$slot = $this->text_slots[spl_object_id($s)] = new generator_text_slot($this->text_count());
				$this->parents[] = $live;
				$this->locals[] = $slot;
				$live = count($this->locals);
				$state[] = new generator_text_write($slot, $value, $live);
			} elseif ($s::class === ast_assignment_statement::class && $s->operator === null && $s->conversion() === value_conversion::identity
				&& (($slot = $this->text_slots[spl_object_id($s->local_def())] ?? $this->parameter_text[spl_object_id($s->local_def())] ?? null) !== null)) {
				$state[] = new generator_text_write($slot, $this->text_value($s->value, $capture), null);
			} elseif ($s::class === ast_assignment_statement::class && $capture !== null && $s->local_def() === $capture
				&& isset(type_registry::BOXED_STORAGE[$this->contract->capture_type]) && $s->operator === null
				&& $s->conversion() === value_conversion::identity && $s->value instanceof ast_call_expression
				&& $s->value->has_direct_signature() && ($factory = $s->value->implementation()) instanceof ast_function_declaration
				&& !$factory->parameters && !$factory->has_receiver() && !$factory->returns_reference && !$factory->is_async) {
				$state[] = new generator_capture_replace(Scalar_Lowering::signature($factory));
			} elseif ($s instanceof ast_if_statement) {
				$this->branch_states($s, $capture, $element, $declarations, $state, $live);
			} elseif ($s instanceof ast_for_statement || $s instanceof ast_while_statement || $s instanceof ast_do_while_statement) {
				$this->loop_states($s, $capture, $element, $declarations, $state, $live);
			} elseif ($s instanceof ast_loop_transfer) {
				$targets = $this->loop_targets[spl_object_id($s->target)] ?? Scalar_Lowering::unsupported($s);
				$this->goto_state($state, $targets[(int)($s instanceof ast_continue_statement)], $live);
				break;
			} elseif ($s instanceof ast_call_statement && in_array($this->contract->capture_type, ['vector', 'hash'], true)
				&& $s->value->receiver instanceof ast_name_expression && $s->value->receiver->local_binding() === $capture
				&& $s->value->name === 'clear' && !$s->value->arguments && $s->value->member_separator !== token_kind::scope) {
				$state[] = generator_vector_step::clear_capture;
			} elseif (($s instanceof ast_call_statement && (self::call_uses_owner($s->value) || $this->uses_frame_operation($s)))
				|| $s instanceof ast_discard_statement) {
				$state[] = $this->computed_operation($s, value_conversion::identity, $capture);
			} elseif ($s instanceof ast_call_statement && ($s->value->type_def()->return_behavior() === return_behavior::no_value
				|| Physical_Storage::direct_field_word($s->value->type_def()))) {
				$state[] = new generator_call_statement($this->word_call($s->value, $capture));
			} elseif ($s instanceof ast_echo_statement) {
				if ($this->uses_frame_operation($s)) {
					$state[] = $this->computed_operation($s, value_conversion::identity, $capture);
					continue;
				}
				foreach ($s->values as $v) {
					if (!$v instanceof ast_string_expression) Scalar_Lowering::unsupported($v);
					$state[] = new lowered_output($v->bytes());
				}
			} elseif ($s instanceof ast_local_declaration && $s->type_def() instanceof record_type_definition && $s->initializer instanceof ast_struct_default) {
				if (($local = $this->record_local($s, $capture, $declarations, $live)) !== null) {
					$this->parents[] = $live;
					$this->locals[] = $state[] = $local;
					$live = $local->live;
					continue;
				}
				$drop = $declarations->destructors[$s->type_def()->name] ?? Scalar_Lowering::unsupported($s);
				if ($drop->needs_receiver()) {
					$record = $this->record_guard($s, $drop, $declarations) ?? Scalar_Lowering::unsupported($s);
					$this->record_guards[spl_object_id($s)] = $record;
					$operation = $this->computed_operation($s, value_conversion::identity, $capture);
					$this->parents[] = $live;
					$this->locals[] = $record;
					$live = count($this->locals);
					$state[] = new generator_record_activation($record, $operation, $live);
					continue;
				}
				$this->parents[] = $live;
				$this->locals[] = $drop;
				$live = count($this->locals);
				$state[] = new generator_guard_activation($drop, $live);
			} elseif ($s instanceof ast_foreach_statement && $s->source_value instanceof ast_name_expression
				&& ($s->item_call || (!$s->keys_only && $s->value::class === ast_produced_binding::class
					&& native_index_layout::of($s->source_value->type_def()) === native_index_layout::dense))
				&& isset($this->snapshots[spl_object_id($s->source_value->local_binding())])
				&& $s->destination === $s->value && $s->conversion === value_conversion::identity) {
				$this->word_collection_loop($s, $capture, $declarations, $state, $live);
			} elseif ($s instanceof ast_foreach_statement && $s->source_value instanceof ast_name_expression && $capture !== null
				&& $s->source_value->local_binding() === $capture && $this->contract->capture_type === 'vector'
				&& $s->value::class === ast_produced_binding::class && $s->destination === $s->value
				&& !$s->keys_only && $s->conversion === value_conversion::identity) {
				$this->word_collection_loop($s, $capture, $declarations, $state, $live);
			} elseif ($s instanceof ast_foreach_statement && $this->contract->capture_type === 'shared' && $capture !== null
				&& ($src = $s->source_value) instanceof ast_field_expression && ($s->item_call || vector_storage_kind::of($src->type_def()) === vector_storage_kind::integers)
				&& $src->receiver instanceof ast_name_expression && $src->receiver->local_binding() === $capture
				&& $s->value::class === ast_produced_binding::class && !$s->keys_only && $s->conversion === value_conversion::identity) {
				$this->field_collection_loop($s, $src, $capture, $declarations, $state, $live);
			} elseif ($s instanceof ast_foreach_statement && $element === null
				&& $this->contract->private_snapshot === cursor_snapshot_kind::boxed_values && $capture !== null
				&& $s->source_value instanceof ast_name_expression && $s->source_value->local_binding() === $capture
				&& $s->value::class === ast_produced_binding::class && $s->destination === $s->value
				&& ($s->key === null || $this->contract->key_type === 'string') && !$s->keys_only
				&& $s->conversion === value_conversion::identity) {
				$this->boxed_collection_loop($s, $capture, $declarations, $state, $live);
			} elseif ($s instanceof ast_foreach_statement && $element === null
				&& $s->value::class === ast_produced_binding::class
				&& ($s->conversion === value_conversion::identity || ($s->conversion === value_conversion::unbox_assignment
					&& $s->destination->type_def()->signed_word_scalar() && Scalar_Function_Lowering::box_kind($s->source_value->type_def()) !== null))) {
				$src = $s->source_value;
				$field = null;
				$method = null;
				$record = $src->type_def();
				if (($field = $this->record_range($s, $capture, $declarations, $live)) !== null) {
					$this->parents[] = $live;
					$this->locals[] = $state[] = $field;
				} elseif ($this->contract->capture_type === 'record' && $record instanceof record_type_definition
					&& ($next = $record->iteration()?->iteration_method()) !== null && !$next->has_virtual_dispatch()
					&& $record->iteration()->iteration_value_type()->signed_word_scalar()
					&& (($key = $record->iteration()->iteration_key_type()) === null || $key->signed_word_scalar())) {
					$this->layouts += $declarations->required_layouts['r_' . Lowered_Declarations::symbol($record->name)];
					$method = Scalar_Lowering::signature($next);
					if ($src instanceof ast_call_expression && $src->has_direct_signature() && ($factory = $src->implementation()) instanceof ast_function_declaration
						&& !$factory->parameters && !$factory->has_receiver() && !$factory->returns_reference && !$factory->is_async) {
						$layout = $declarations->collect_layout($record, $this->layouts);
						if (!$layout->scalar_fields_only($this->layouts) || $record->declaration->method('__destruct') !== null) Scalar_Lowering::unsupported($src);
						$field = new generator_record_temporary(Scalar_Lowering::signature($factory), count($this->locals) + 1, $live);
						$this->parents[] = $live;
						$this->locals[] = $state[] = $field;
					} elseif (!$src instanceof ast_name_expression || $src->local_binding() !== $capture) Scalar_Lowering::unsupported($src);
				} elseif ((isset(type_registry::BOXED_STORAGE[$this->contract->capture_type]) || $this->contract->capture_type === 'hash') && !$s->keys_only && $src instanceof ast_name_expression && $src->local_binding() === $capture) {
					$state[] = generator_vector_step::start;
				} elseif (((vector_storage_kind::of($record) === vector_storage_kind::integers && $s->key === null && !$s->keys_only) || (Scalar_Function_Lowering::box_kind($record) !== null && !$s->keys_only) || Scalar_Function_Lowering::native_integer_hash($record) === builtin_drop::hash_string) && $src instanceof ast_call_expression && $src->has_direct_signature()
					&& ($factory = $src->implementation()) instanceof ast_function_declaration && !$factory->parameters
					&& !$factory->has_receiver() && !$factory->returns_reference && !$factory->is_async) {
					$item = Scalar_Function_Lowering::box_kind($record) !== null ? null : $this->word_slots[spl_object_id($s->value)] = new generator_word_slot($this->word_count());
					$field = new generator_collection_temporary(Scalar_Lowering::signature($factory), $item, count($this->locals) + 1, $live);
					$this->parents[] = $live;
					$this->locals[] = $state[] = $field;
				} elseif ($s->key !== null || $s->keys_only) Scalar_Lowering::unsupported($s);
				elseif ($this->contract->capture_type === 'vector' && $src instanceof ast_name_expression && $src->local_binding() === $capture) {
					$state[] = generator_vector_step::start;
				} else Scalar_Lowering::unsupported($s);
				if ($method !== null && $field === null) {
					$enter = new generator_target($live);
					$enter->state = count($this->states) + 1;
					$state[] = new generator_jump($enter, []);
				}
				$this->states[] = $state;
				$advance = new generator_advance($field, $method, $s->key !== null || $s->keys_only);
				$target = count($this->states);
				$this->states[] = [$advance];
				$state = [];
				$loop_live = $field?->live ?? $live;
				$again = new generator_target($loop_live);
				$again->state = $target;
				$end = new generator_target($loop_live);
				$this->loop_targets[spl_object_id($s)] = [$end, $again];
				if ($s->destination !== $s->value && !$field instanceof generator_record_range) {
					$slot = $this->word_binding($s->destination, $capture, $s);
					if ($s->conversion === value_conversion::unbox_assignment) $state[] = new generator_word_write($slot, new generator_box_integer($record->name, true, $field !== null));
					else $state[] = $field instanceof generator_collection_temporary ? new generator_word_write($slot, $field->item) : new generator_iteration_write($slot);
				}
				$this->temporary_box = $field instanceof generator_collection_temporary;
				$this->boxed_element = Scalar_Function_Lowering::box_kind($record) !== null ? $s->value : null;
				$this->iteration_key = $s->key;
				if ($field instanceof generator_collection_temporary && $field->factory->output === 'hash_string') $this->temporary_hash_key = $s->keys_only ? $s->value : $s->key;
				$inner = $this->steps($s->body->statements, $capture, $s->value, $declarations, $state, $loop_live);
				$this->temporary_box = false;
				$this->boxed_element = $this->iteration_key = $this->temporary_hash_key = null;
				if ($field instanceof generator_record_range) $this->record_element = $this->record_element_layout = null;
				$state[] = new generator_backedge($target, $this->drops_to($loop_live, $inner), $loop_live);
				$this->states[] = $state;
				$end->state = $advance->exhausted = count($this->states);
				unset($this->loop_targets[spl_object_id($s)]);
				$state = $field === null ? [] : [new generator_field_end($field)];
			} elseif ($s instanceof ast_yield_statement) {
				$yield_type = $this->outputs->iteration_value_type();
				$numeric_value = in_array($this->contract->value_type, ['i64', 'u8'], true)
					&& ((!$yield_type->signed_word_scalar() && !Physical_Storage::byte_member($yield_type)) || $this->uses_frame_operation($s->value));
				$numeric_key = $s->key !== null && $this->contract->key_type === 'i64' && $this->uses_frame_operation($s->key);
				if (!$numeric_value && $s->conversion !== value_conversion::identity
					&& !($this->contract->value_type === 'weak' && $s->conversion === value_conversion::owner_view)
					&& !($this->contract->value_type === 'u8' && in_array($s->conversion, [value_conversion::integer_checked, value_conversion::integer_proven], true))
					&& ($this->contract->value_type !== 'shared'
					|| !in_array($s->conversion, [value_conversion::owner_view, value_conversion::require_owner_view, value_conversion::require_owner, value_conversion::empty_owner], true))) Scalar_Lowering::unsupported($s);
				if (!$numeric_key && $s->key !== null && $s->key_conversion !== value_conversion::identity) Scalar_Lowering::unsupported($s);
				$key_operand = $s->key;
				if ($key_operand instanceof ast_cast_expression && $key_operand->conversion() === value_conversion::identity && $key_operand->type_def() === $key_operand->operand->type_def()) $key_operand = $key_operand->operand;
				if ($numeric_key) $state[] = new generator_key($this->computed_operation($s->key, $s->key_conversion, $capture, destination: $this->outputs->iteration_key_type()));
				elseif ($s->key instanceof ast_integer_expression) $state[] = new generator_key($s->key->integer());
				elseif ($key_operand instanceof ast_cast_expression && $key_operand->conversion() === value_conversion::format_int64
					&& $this->contract->key_type === 'string') $state[] = new generator_key($this->word_expression($key_operand->operand, $capture), true);
				elseif ($this->boxed_element !== null && $key_operand instanceof ast_cast_expression && $key_operand->conversion() === value_conversion::unbox_explicit
					&& $key_operand->type_def()->scalar_kind() === value_kind::string && $key_operand->operand instanceof ast_name_expression
					&& $this->iteration_key !== null && $key_operand->operand->local_binding() === $this->iteration_key) $state[] = new generator_key(new generator_box_key($this->boxed_element->type_def()->name, $this->temporary_box));
				elseif ($this->temporary_hash_key !== null && $key_operand instanceof ast_name_expression && $key_operand->local_binding() === $this->temporary_hash_key) $state[] = new generator_key(generator_vector_step::temporary_hash_key);
				elseif ($this->iteration_key !== null && $key_operand instanceof ast_name_expression && $key_operand->local_binding() === $this->iteration_key) $state[] = new generator_key(generator_vector_step::current_key);
				elseif ($element !== null && $s->key instanceof ast_name_expression && $s->key->local_binding() === $element) $state[] = new generator_key($this->word_slots[spl_object_id($element)] ?? generator_vector_step::yield_current);
				elseif ($key_operand !== null && $this->contract->key_type === 'string') $state[] = new generator_key($this->text_value($key_operand, $capture));
				elseif ($s->key !== null && $this->contract->key_type === 'i64') $state[] = new generator_key($this->word_expression($s->key, $capture));
				elseif ($s->key !== null || $this->contract->key_type !== null) Scalar_Lowering::unsupported($s);
				$value = $s->value;
				while ($value instanceof ast_cast_expression && $value->conversion() === value_conversion::identity
					&& $value->type_def() === $value->operand->type_def()) $value = $value->operand;
				if (in_array($this->contract->value_type, ['shared', 'weak'], true)) {
					$state[] = new generator_owner_yield($this->owner_source($value, $s->conversion, $capture, builtin_drop::from($this->contract->value_type)));
				} elseif ($this->contract->value_type === 'string') {
					$state[] = $this->temporary_hash_key !== null && $value instanceof ast_name_expression && $value->local_binding() === $this->temporary_hash_key
						? generator_vector_step::temporary_hash_key : $this->text_value($value, $capture);
				} elseif ($numeric_value) {
					$state[] = $this->computed_operation($value, $s->conversion, $capture, destination: $yield_type);
				} elseif ($value instanceof ast_integer_expression) $state[] = $value->integer();
				elseif (count($this->contract->capture_types) === 1 && $this->contract->capture_type === 'i64' && $value instanceof ast_name_expression && $value->local_binding() === $capture) $state[] = generator_scalar_step::capture;
				elseif ($value instanceof ast_field_expression && $value->type_def()->signed_word_scalar()
					&& $this->contract->capture_type === 'record' && $value->receiver instanceof ast_name_expression
					&& $value->receiver->local_binding() === $capture) {
					$layout = $declarations->collect_layout($value->receiver->type_def(), $this->layouts);
					if (($layout->fields[$value->field] ?? null) !== 'i64') Scalar_Lowering::unsupported($s);
					$state[] = new generator_inline_capture_field($layout, $value->field);
				}
				elseif ($element !== null && $value instanceof ast_name_expression && $value->local_binding() === $element) $state[] = $this->word_slots[spl_object_id($element)] ?? generator_vector_step::yield_current;
				else $state[] = $this->word_expression($value, $capture);
				$this->states[] = $state;
				$state = [];
			} elseif ($s instanceof ast_return_statement && $s->value === null) {
				$this->end_state($state, generator_exit::complete);
				break;
			}
			else Scalar_Lowering::unsupported($s);
		}
		return $live;
	}

	/** Show continuation destinations and the cleanup required at each suspension. */
	public function dump(): string
	{
		$capture = $this->contract->capture_type === null ? '' : 'capture.' . $this->contract->capture_type;
		if ($this->contract->packed_captures()) $capture = 'parameters [' . implode(', ', $this->contract->capture_types) . ']';
		$text = "generator {$this->contract->name} frame { resume, live, $capture }\n";
		$live = $capture === '' ? [] : [$capture];
		foreach ($this->states as $i => $state) {
			$text .= "  resume $i\n";
			foreach ($state as $step) {
				if ($step instanceof generator_jump) $text .= "    jump {$step->target->state} cleanup " . count($step->drops) . "\n";
				elseif ($step instanceof generator_test) $text .= '    branch ' . self::dump_word($step->left) . " $step->predicate " . self::dump_word($step->right) . " ? {$step->yes->state} : {$step->no->state}\n";
				elseif ($step instanceof generator_finalizer) $text .= "    enter finally $step->live parent $step->parent\n";
				elseif ($step === generator_exit::complete) $text .= "    close; return\n";
				elseif ($step instanceof generator_text_write) {
					if ($step->activate !== null) array_unshift($live, 'text.' . $step->target->index);
					$text .= "    store.string text.{$step->target->index}\n";
				}
				elseif ($step instanceof generator_capture_replace) $text .= "    replace capture from {$step->factory->name}\n";
				elseif ($step instanceof generator_word_write) $text .= '    store ' . $step->slot->name() . ' = ' . self::dump_word($step->value) . "\n";
				elseif ($step instanceof generator_owner_write) {
					$slot = $step->target?->name() ?? 'capture';
					$kind = $step->target?->kind ?? $this->contract->owner_capture();
					if ($step->activate !== null) array_unshift($live, $slot);
					$source = match (true) {
						$step->source === null => 'empty',
						$step->source instanceof generator_operation => 'evaluate ' . $step->source->signature->name,
						default => ($kind === builtin_drop::unique ? 'take ' : 'retain.' . $kind->value . ' ') . $step->source->name(),
					};
					$text .= "    $source into $slot\n";
				}
				elseif ($step instanceof generator_owner_yield) {
					$source = match (true) {
						$step->source === null => 'empty',
						$step->source instanceof generator_operation => $step->source->signature->name,
						default => ($step->source->require ? 'require ' : '') . $step->source->name(),
					};
					$text .= "    yield.{$this->contract->value_type} $source resume " . ($i + 1) . "\n";
				}
				elseif ($step instanceof generator_operation && $step->signature->void) $text .= "    execute {$step->signature->name}\n";
				elseif ($step instanceof generator_word) $text .= '    yield.' . $this->contract->value_type . ' ' . self::dump_word($step) . ' resume ' . ($i + 1) . ' close [' . implode(', ', $live) . "]\n";
				elseif ($step instanceof lowered_output) $text .= '    echo.bytes ' . bin2hex($step->bytes) . "\n";
				elseif ($step instanceof generator_guard_activation) {
					array_unshift($live, $step->drop->record);
					$text .= "    activate {$step->drop->record}\n";
				} elseif ($step instanceof generator_record_activation) {
					array_unshift($live, $step->slot->drop->record);
					$text .= "    construct {$step->slot->layout->name} (cleanup {$step->live})\n";
				} elseif ($step instanceof generator_key) $text .= '    publish.key.' . ($step->value instanceof generator_string_value ? ($step->value->bytes === null ? 'string ' : 'bytes ') . $step->value->describe() : ($step->value instanceof generator_box_key ? 'string ' . $step->value->kind . '.key' : 'i64 ' . ($step->value instanceof generator_vector_step ? $step->value->name : self::dump_word($step->value)))) . "\n";
				elseif ($step instanceof generator_record_temporary || $step instanceof generator_collection_temporary) {
					array_unshift($live, 'iteration.owner');
					$text .= "    pin result of {$step->factory->name}\n";
				} elseif ($step instanceof generator_record_range) {
					array_unshift($live, 'iteration.record');
					$text .= "    start.record.range {$step->collection->element}" . ($step->field === null ? '' : " pin {$step->receiver->name}.$step->field") . "\n";
				} elseif ($step instanceof generator_record_local) {
					array_unshift($live, 'record.' . $step->slot);
					$text .= "    construct {$step->layout->name} into record.$step->slot\n";
				} elseif ($step instanceof generator_field_end) {
					array_shift($live);
					if ($step->loop instanceof generator_record_range)
						$text .= '    release iteration.record' . ($step->loop->receiver === null ? '' : ', iteration.owner') . "\n";
					else $text .= "    release iteration.owner\n";
				}
				elseif ($step instanceof generator_call_statement) $text .= '    discard ' . self::dump_word($step->call) . "\n";
				elseif ($step === generator_vector_step::clear_capture) $text .= "    clear capture.vector\n";
				elseif ($step === generator_vector_step::temporary_hash_key) $text .= "    yield.string iteration.key resume " . ($i+1) . "\n";
				elseif ($step === generator_vector_step::start) $text .= "    start.vector\n";
				elseif ($step instanceof generator_advance) $text .= '    ' . ($step->method === null ? 'next.vector' : 'call ' . $step->method->name) . " body " . ($i + 1) . " exhausted $step->exhausted\n";
				elseif ($step instanceof generator_boxed_advance) {
					$operation = 'next.' . $step->kind . ($step->keyed ? '.keyed' : '');
					$text .= "    $operation({$step->position->name()}, {$step->limit->name()}) body {$step->body->state} exhausted {$step->end->state}\n";
				}
				elseif ($step instanceof generator_backedge) {
					$text .= "    drop [" . implode(', ', array_splice($live, 0, count($step->drops))) . "] resume $step->target\n";
				} elseif ($step instanceof generator_iteration_write) $text .= '    store.current ' . $step->slot->name() . "\n";
				elseif ($step instanceof generator_string_value) $text .= '    yield.string ' . $step->describe() . ' resume ' . ($i + 1) . ' close [' . implode(', ', $live) . "]\n";
				else $text .= "    yield.{$this->contract->value_type} " . (match ($step) {
					generator_vector_step::yield_current => "current", generator_scalar_step::capture => "capture.i64", default => $step instanceof generator_inline_capture_field ? "capture.$step->field" : $step
				}) . " resume " . ($i + 1) . ' close [' . implode(', ', $live) . "]\n";
			}
		}
		return $text . '    complete; close [' . implode(', ', $live) . "]\n";
	}

	/** Both resume states and live cleanup indices occupy signed 32-bit frame fields. */
	private function frame_indices_fit(): bool
	{
		return max(count($this->states), count($this->locals)) <= 0x7FFFFFFF;
	}

	/** These frames have no local slots for finalizer operands. */
	private function only_nullary_finalizers(): bool
	{
		foreach ($this->locals as $local) {
			if (!$local instanceof generator_finalizer || !$local->operation->signature->void || $local->operation->arguments) return false;
		}
		return true;
	}

	/** Qualify the producer's direct scalar or text frame and its lexical cleanup. */
	public function fits_scalar_frame(): bool
	{
		if (!$this->frame_indices_fit()) return false;
		$captures = $this->contract->capture_types;
		if ($captures === [] && $this->contract->key_type === 'string' && $this->contract->value_type === 'i64') {
			return $this->fits_literal_key_frame();
		}
		if ($this->contract->shared_yield || $this->contract->shared_field_yield) return $this->fits_shared_capture_frame();
		if ($this->contract->shared_lock_yield) return $this->fits_shared_lock_frame();
		if ($this->contract->weak_yield) return $this->fits_weak_yield_frame();
		if ($this->contract->shared_field_effects) return $this->fits_shared_field_frame();
		if ($this->contract->shared_text_fields) return $this->fits_shared_text_field_frame();
		if ($this->contract->weak_text_key) return $this->fits_weak_text_key_frame();
		if ($this->contract->temporary_text_field) return $this->fits_temporary_text_projection();
		if ($this->contract->owned_word_capture) return $this->fits_owned_word_capture_frame();
		if ($this->contract->packed_typed_capture) return $this->fits_packed_typed_frame();
		if ($this->contract->owned_text_capture && $captures === ['i64', 'string']) return $this->fits_mixed_capture_frame();
		$captured_word_local = $captures === ['i64'] && $this->contract->value_type === 'i64' && $this->word_count() === 1;
		$local_word = ($captured_word_local || (!$captures && in_array($this->word_count(), [1, 2], true)))
			&& !$this->owner_count() && !$this->text_count() && !$this->has_handles();
		if (($captures !== [] && $captures !== ['i64'] && !$this->contract->owned_text_capture) || $this->contract->key_type !== null
			|| !in_array($this->contract->value_type, ['i64', 'u8'], true) || ($this->word_count() && !$local_word)) return false;
		foreach ($this->locals as $local) {
			if ($local instanceof lowered_destructor && !$local->needs_receiver()) continue;
			if ($local instanceof generator_record_guard) continue;
			if (!$local instanceof generator_finalizer || !$local->operation->signature->void) return false;
			$operation = $local->operation;
			if (!$operation->arguments || $this->reads_scalar_capture($operation)) continue;
			if ($local_word && $captured_word_local && $this->fits_captured_word_finalizer($operation)) continue;
			if (!$local_word || count($operation->arguments) !== 1 || !self::scalar_local_slot($operation->arguments[0] ?? null)
				|| $operation->signature->inputs !== ['place'] || $operation->signature->parameter_types !== ['i64']) return false;
		}
		foreach ($this->states as $state) foreach ($state as $step) {
			if ($step === generator_scalar_step::capture && $captures === ['i64']) continue;
			if ($captures === ['i64'] && $this->contract->value_type === 'i64'
				&& !$this->locals && !$this->word_count() && !$this->owner_count() && !$this->text_count() && !$this->has_handles()) {
				if ($step instanceof generator_operation && $step->temporary_word_projection && $this->reads_scalar_capture($step)) continue;
				if ($step instanceof generator_test && $step->left instanceof generator_operation
					&& $step->left->temporary_word_projection && $this->reads_scalar_capture($step->left)
					&& $step->predicate === 'ne' && $step->right === 0) continue;
			}
			if ($step instanceof generator_record_activation
				&& $this->fits_record_activation($step, $captures === ['i64'], $local_word)) continue;
			if ($step instanceof generator_call_statement
				&& $step->call->fits_scalar_resume($captures === ['i64'], $local_word ? $this->word_count() : 0)) continue;
			if ($this->contract->owned_text_capture && $step instanceof generator_operation && $step->signature->void
				&& (!$step->arguments || $this->reads_scalar_capture($step))) continue;
			if ($local_word && (
				self::scalar_local_word($step)
				|| ($step instanceof generator_word_write && self::scalar_local_slot($step->slot) && self::scalar_local_word($step->value))
				|| ($step instanceof generator_test && self::scalar_local_word($step->left) && self::scalar_local_word($step->right)))) continue;
			if ($step instanceof generator_operation && !$captures && $this->contract->value_type === 'i64') {
				$signature = $step->signature;
				if ($step->arguments || $signature->inputs || $signature->void || $signature->output !== 'i64'
					|| $signature->return_origin !== null || $signature->indirect_result() || $signature->shared) return false;
				continue;
			}
			if (!is_int($step) && !$step instanceof lowered_output && !$step instanceof generator_finalizer
				&& !$step instanceof generator_guard_activation
				&& !$step instanceof generator_jump && $step !== generator_exit::complete) return false;
		}
		return true;
	}

	/** Literal keys use the canonical advance staging slot without owning a capture. */
	private function fits_literal_key_frame(): bool
	{
		if ($this->word_count() || $this->text_count() || $this->owner_count() || $this->has_handles()) return false;
		if (!$this->only_nullary_finalizers()) return false;
		foreach ($this->states as $state) foreach ($state as $step) {
			if ($step instanceof generator_key && $step->value instanceof generator_string_value && $step->value->bytes !== null) continue;
			if (is_int($step) || $step instanceof lowered_output || $step instanceof generator_finalizer
				|| $step instanceof generator_guard_activation || $step instanceof generator_jump || $step === generator_exit::complete) continue;
			return false;
		}
		return true;
	}

	/** The initializer borrows its destination and any existing scalar input slots. */
	private function fits_record_activation(generator_record_activation $step, bool $integer_capture, bool $local_word): bool
	{
		$helper = $step->operation;
		$arguments = $helper->arguments;
		$signature = $helper->signature;
		if (!$signature->void || ($arguments[0] ?? null) !== $step->slot
			|| $signature->inputs !== array_fill(0, count($arguments), 'place')) return false;
		foreach (array_slice($arguments, 1) as $argument) {
			if ($argument === null && $integer_capture) continue;
			if ($local_word && self::scalar_local_slot($argument)) continue;
			return false;
		}
		return $signature->parameter_types === [$step->slot->layout->name, ...array_fill(1, count($arguments) - 1, 'i64')];
	}

	/** Deliver the capture or an independently retained field snapshot. */
	private function fits_shared_capture_frame(): bool
	{
		if ($this->contract->capture_types !== ['shared'] || $this->contract->value_type !== 'shared'
			|| $this->contract->key_type !== null || $this->word_count() || $this->owner_count() || $this->text_count()
			|| $this->has_handles()) return false;
		if (!$this->only_nullary_finalizers()) return false;
		foreach ($this->states as $state) foreach ($state as $step) {
			if ($step instanceof generator_owner_yield) {
				$source = $step->source;
				if ($this->contract->shared_yield && $source instanceof generator_owner_value
					&& $source->slot === null && !$source->require) continue;
				if ($source instanceof generator_operation && $source->owner_field_read && $source->signature->owner_result()
					&& $source->signature->output === 'shared' && $this->borrows_shared_capture($source)) continue;
			}
			if (!$step instanceof lowered_output && !$step instanceof generator_finalizer && !$step instanceof generator_guard_activation
				&& !$step instanceof generator_jump && $step !== generator_exit::complete) return false;
		}
		return true;
	}

	/** Lock a captured observer and one saved copy. The sole strong local can be reset between yields. */
	private function fits_shared_lock_frame(): bool
	{
		if ($this->contract->capture_types !== ['weak'] || $this->contract->value_type !== 'shared'
			|| $this->contract->key_type !== null || $this->word_count() || $this->text_count() || $this->has_handles()
			|| $this->owner_count() !== 2) return false;
		$weak = $shared = null;
		foreach ($this->locals as $local) {
			if ($local instanceof generator_owner_slot && !$local->parameter && !$local->iteration_pin) {
				if ($local->kind === builtin_drop::shared && $shared === null) {
					$shared = $local;
					continue;
				}
				if ($local->kind === builtin_drop::weak && $weak === null) {
					$weak = $local;
					continue;
				}
			}
			if (!$local instanceof generator_finalizer || !$local->operation->signature->void || $local->operation->arguments) return false;
		}
		if ($shared === null || $weak === null) return false;
		foreach ($this->states as $state) foreach ($state as $step) {
			if ($step instanceof generator_owner_write) {
				$source = $step->source;
				$activation = $step->activate;
				if ($activation !== null && ($this->locals[$activation - 1] ?? null) !== $step->target) return false;
				if ($step->target === $shared && ($source === null || self::cursor_lock($source, $weak))) continue;
				if ($step->target === $weak && $source instanceof generator_owner_value && $source->slot === null && !$source->require) continue;
				if ($step->target === null && $source === null && $activation === null) continue;
			}
			if ($step instanceof generator_owner_yield) {
				$source = $step->source;
				if ($source instanceof generator_owner_value && $source->slot === $shared && !$source->require) continue;
				if (self::cursor_lock($source, $weak)) continue;
			}
			if (!$step instanceof lowered_output && !$step instanceof generator_finalizer && !$step instanceof generator_guard_activation
				&& !$step instanceof generator_jump && $step !== generator_exit::complete) return false;
		}
		return true;
	}

	/** Run the checked call only after staging the key; ordinary call lowering owns the move and unwind. */
	private function fits_keyed_unique_capture_frame(): bool
	{
		if ($this->contract->capture_types !== ['unique'] || $this->contract->key_type !== 'string'
			|| $this->contract->value_type !== 'i64' || $this->word_count() || $this->text_count() || $this->owner_count()
			|| $this->has_handles()) return false;
		if (!$this->only_nullary_finalizers()) return false;
		foreach ($this->states as $state) foreach ($state as $step) {
			if ($step instanceof generator_key && $step->value instanceof generator_string_value && $step->value->bytes !== null) continue;
			if ($step instanceof generator_test && $step->left instanceof generator_operation
				&& $step->predicate === 'ne' && $step->right === 0 && self::borrows_unique_capture_word($step->left)) continue;
			if ($step instanceof generator_operation && $step->moves_unique_capture && self::borrows_unique_capture_word($step)) continue;
			if (is_int($step) || $step instanceof lowered_output || $step instanceof generator_finalizer
				|| $step instanceof generator_guard_activation || $step instanceof generator_jump || $step === generator_exit::complete) continue;
			return false;
		}
		return true;
	}

	/** Qualify controlled unique locals and the packed fallible replacement call. */
	private function fits_unique_locals_frame(): bool
	{
		$computed_replacement = $this->contract->capture_types === ['unique', 'i64'];
		if ($this->contract->value_type !== 'i64' || $this->owner_count() > ($computed_replacement ? 1 : 2)
			|| $this->word_count() !== (int)$computed_replacement || $this->text_count() || $this->has_handles()) return false;
		foreach ($this->locals as $local) {
			if (self::unique_frame_local($local)) continue;
			if (!$local instanceof generator_finalizer || !$local->operation->signature->void || $local->operation->arguments) return false;
		}
		foreach ($this->states as $state) foreach ($state as $step) {
			if ($step instanceof generator_owner_write && $this->fits_unique_frame_write($step, $computed_replacement)) continue;
			if ($computed_replacement && $step instanceof generator_word_write
				&& self::scalar_local_slot($step->slot) && self::scalar_local_word($step->value)) continue;
			if ($step instanceof generator_operation && $step->owner_field_read && !$step->signature->void
				&& $step->signature->inputs === ['place'] && $step->signature->parameter_types === ['unique']
				&& $step->signature->output === 'i64'
				&& ($step->arguments === [null] || self::unique_frame_local($step->arguments[0] ?? null))) continue;
			if (is_int($step) || $step instanceof lowered_output || $step instanceof generator_finalizer
				|| $step instanceof generator_guard_activation || $step instanceof generator_jump || $step === generator_exit::complete) continue;
			return false;
		}
		return true;
	}

	/** A move consumes an existing slot; construction commits only on success. */
	private function fits_unique_frame_write(generator_owner_write $step, bool $computed_replacement): bool
	{
		$target = $step->target;
		$active = $step->activate;
		if ($target !== null && !self::unique_frame_local($target)) return false;
		if ($active !== null && ($target === null || ($this->locals[$active - 1] ?? null) !== $target)) return false;
		$source = $step->source;
		if ($source === null) return true;
		if ($source instanceof generator_operation) {
			if (!$source->signature->owner_result() || $source->signature->output !== 'unique') return false;
			return !$source->arguments || ($computed_replacement && $target !== null && $active === null
				&& self::fits_unique_frame_call($source));
		}
		return !$source->require && ($source->slot === null || self::unique_frame_local($source->slot));
	}

	/** Resume a bounded checked field read with the optional captured word. */
	private function fits_owned_word_capture_frame(): bool
	{
		if ($this->contract->key_type !== null) return $this->fits_keyed_unique_capture_frame();
		$captures = $this->contract->capture_types;
		if ($this->contract->capture_type === 'unique' && $this->owner_count()) return $this->fits_unique_locals_frame();
		$supported = match ($this->contract->value_type) {
			'i64' => in_array($captures, [['unique'], ['unique', 'i64'], ['shared'], ['weak']], true),
			'u8' => $captures === ['shared'],
			default => false,
		};
		if (!$supported || $this->word_count() || $this->owner_count()
			|| $this->text_count() || $this->has_handles()) return false;
		foreach ($this->locals as $local) {
			if ($captures !== ['shared'] || !$local instanceof lowered_destructor || $local->needs_receiver()) return false;
		}
		foreach ($this->states as $state) foreach ($state as $step) {
			if ($captures === ['shared'] && ($step instanceof generator_guard_activation || $step instanceof generator_jump)) continue;
			if ($captures === ['shared'] && $step instanceof generator_call_statement && $step->call->fits_scalar_resume(false, 0)) continue;
			if ($step instanceof generator_operation && $step->owner_field_read && !$step->signature->void
				&& $step->signature->inputs === ['place'] && $step->signature->parameter_types === [$captures[0]]) continue;
			if ($captures === ['shared'] && $this->contract->value_type === 'i64'
				&& $step instanceof generator_operation && $step->captured_method && !$step->signature->void
				&& $step->signature->output === 'i64' && $this->borrows_shared_capture($step)) continue;
			if ($captures === ['weak']) {
				if ($step instanceof generator_jump && !$step->drops) continue;
				if ($step instanceof generator_test && $step->predicate === 'ne' && $step->right === 0
					&& ($operation = $step->left) instanceof generator_operation && $operation->owner_condition
					&& !$operation->signature->void && $operation->signature->output === 'i64'
					&& $operation->arguments === [null] && $operation->signature->inputs === ['place']
					&& $operation->signature->parameter_types === ['weak']) continue;
			}
			if ($captures === ['unique'] && $step instanceof generator_operation && $step->capture_field_write
				&& $step->signature->void && $step->arguments === [null]
				&& $step->signature->inputs === ['place'] && $step->signature->parameter_types === ['unique']) continue;
			if ($step instanceof generator_word_slot && $step->parameter && $step->index === 1 && ($captures[1] ?? null) === 'i64') continue;
			if (!is_int($step) && !$step instanceof lowered_output && $step !== generator_exit::complete) return false;
		}
		return true;
	}

	/** Compose checked field helpers with the existing signed word locals and control states. */
	private function fits_shared_field_frame(): bool
	{
		if ($this->contract->capture_types !== ['shared'] || $this->contract->value_type !== 'i64'
			|| !in_array($this->contract->key_type, [null, 'i64'], true) || $this->text_count() || $this->has_handles()) return false;
		if ($this->owner_count()) return $this->fits_shared_owner_local_frame();
		foreach ($this->locals as $local) {
			// Receiver-free guards only need the active cleanup entry already in the frame.
			if ($local instanceof lowered_destructor && !$local->needs_receiver()) continue;
			if (!$local instanceof generator_finalizer || !$local->operation->signature->void || $local->operation->arguments) return false;
		}
		foreach ($this->states as $state) foreach ($state as $step) {
			if ($this->contract->key_type === 'i64' && $step instanceof generator_key && $this->shared_field_word($step->value)) continue;
			if ($step instanceof generator_word_write && $this->collection_word_slot($step->slot) && $this->shared_field_word($step->value)) continue;
			if ($step instanceof generator_test && $this->shared_field_word($step->left) && $this->shared_field_word($step->right)) continue;
			if ($step instanceof generator_call_statement && $step->call->fits_scalar_resume(false, $this->word_count())) continue;
			if ($step instanceof generator_operation && $step->signature->void && $step->capture_field_write
				&& $this->borrows_shared_capture($step)) continue;
			if ($step instanceof generator_operation && $step->captured_method && !$step->signature->void
				&& $step->signature->output === 'i64' && $this->borrows_shared_capture($step)) continue;
			if ($this->shared_field_word($step) || $step instanceof lowered_output || $step instanceof generator_finalizer
				|| $step instanceof generator_guard_activation || $step instanceof generator_jump || $step === generator_exit::complete) continue;
			return false;
		}
		return true;
	}

	/** Preserve one shared alias or checked view while using the captured owner. */
	private function fits_shared_owner_local_frame(): bool
	{
		if ($this->owner_count() !== 1 || $this->word_count() > 1 || count($this->locals) !== 1
			|| !self::shared_frame_local($this->locals[0])) return false;
		$method_frame = $this->word_count() === 0;
		foreach ($this->states as $state) foreach ($state as $step) {
			if ($step instanceof generator_owner_write) {
				if ($step->target === null && $step->source === null && $step->activate === null) continue;
				if ($step->target !== $this->locals[0] || $step->activate !== 1) return false;
				$source = $step->source;
				if (!$method_frame && $source instanceof generator_owner_value && $source->slot === null && !$source->require) continue;
				if ($method_frame && $source instanceof generator_operation && $source->captured_owner_cast
					&& $source->signature->owner_result() && $source->signature->output === 'shared'
					&& $this->borrows_shared_capture($source)) continue;
			}
			if ($method_frame && $step instanceof generator_operation && $step->captured_method
				&& $step->signature->output === 'i64' && $this->borrows_shared_capture($step)) continue;
			if ($step instanceof generator_word_write && self::scalar_local_slot($step->slot)
				&& $this->shared_owner_condition($step->value)) continue;
			if ($step instanceof generator_test && $step->predicate === 'ne' && $step->right === 0
				&& $this->shared_owner_condition($step->left)) continue;
			if ($step instanceof generator_operation && $step->owner_field_read && !$step->signature->void
				&& $step->signature->output === 'i64' && $step->signature->inputs === ['place']
				&& $step->signature->parameter_types === ['shared']
				&& ($step->arguments === [null] || $step->arguments === [$this->locals[0]])) continue;
			if (is_int($step) || $step instanceof lowered_output || $step instanceof generator_jump
				|| $step === generator_exit::complete) continue;
			return false;
		}
		return true;
	}

	/** The ordinary boolean helper may address only the frame's capture, alias and condition word. */
	private function shared_owner_condition(mixed $value): bool
	{
		if (!$value instanceof generator_operation || !$value->owner_condition || $value->signature->void
			|| $value->signature->output !== 'i64' || !$value->arguments
			|| $value->signature->inputs !== array_fill(0, count($value->arguments), 'place')) return false;
		foreach ($value->arguments as $argument) {
			if ($argument !== null && $argument !== $this->locals[0] && !self::scalar_local_slot($argument)) return false;
		}
		return true;
	}

	/** A temporary unique owner is acquired and retired inside a synchronous text helper. */
	private function fits_temporary_text_projection(): bool
	{
		if ($this->contract->capture_types || $this->contract->value_type !== 'string'
			|| $this->contract->key_type !== null || $this->word_count() || $this->text_count() || $this->owner_count()
			|| $this->has_handles()) return false;
		if (!$this->only_nullary_finalizers()) return false;
		foreach ($this->states as $state) foreach ($state as $step) {
			if ($step instanceof generator_string_value && self::temporary_text_field_value($step)) continue;
			if ($step instanceof lowered_output || $step instanceof generator_finalizer || $step instanceof generator_guard_activation
				|| $step instanceof generator_jump || $step === generator_exit::complete) continue;
			return false;
		}
		return true;
	}

	/** Each method call reads the same shared capture through ordinary prepared dispatch. */
	private function fits_keyed_method_text_frame(): bool
	{
		if ($this->contract->capture_types !== ['shared'] || $this->word_count() || $this->text_count() || $this->owner_count()
			|| $this->has_handles()) return false;
		if (!$this->only_nullary_finalizers()) return false;
		foreach ($this->states as $state) foreach ($state as $step) {
			if ($step instanceof generator_key && $step->value instanceof generator_string_value
				&& self::captured_text_method_value($step->value)) continue;
			if ($step instanceof generator_string_value && self::captured_text_method_value($step)) continue;
			if ($step instanceof lowered_output || $step instanceof generator_finalizer || $step instanceof generator_guard_activation
				|| $step instanceof generator_jump || $step === generator_exit::complete) continue;
			return false;
		}
		return true;
	}

	/** Ordinary match lowering reads and retains only the selected prepared operand. */
	private function fits_packed_weak_selection_frame(): bool
	{
		if ($this->contract->capture_types !== ['i64', 'weak', 'weak'] || $this->contract->key_type !== null
			|| $this->word_count() || $this->text_count() || $this->owner_count() || $this->has_handles()) return false;
		foreach ($this->locals as $local) {
			if (!$local instanceof generator_finalizer || !$local->operation->signature->void
				|| !$this->packed_capture_operation($local->operation, 'i64')) return false;
		}
		foreach ($this->states as $state) foreach ($state as $step) {
			if ($step instanceof generator_owner_yield && $step->source instanceof generator_operation
				&& $step->source->selects_weak_owner && $step->source->signature->owner_result()
				&& $this->packed_capture_operation($step->source, 'weak')) continue;
			if ($step instanceof lowered_output || $step instanceof generator_finalizer || $step instanceof generator_guard_activation
				|| $step instanceof generator_jump || $step === generator_exit::complete) continue;
			return false;
		}
		return true;
	}

	/** Qualify operations borrowing the parameter slots of the existing packed frame. */
	private function fits_packed_typed_frame(): bool
	{
		if ($this->contract->value_type === 'weak') return $this->fits_packed_weak_selection_frame();
		if (!in_array($this->contract->key_type, [null, 'i64', 'string'], true) || $this->contract->value_type !== 'i64'
			|| $this->word_count() || $this->text_count() || $this->owner_count() || $this->has_handles()) return false;
		foreach ($this->locals as $local) {
			if (!$local instanceof generator_finalizer || !$local->operation->signature->void
				|| !$this->packed_capture_operation($local->operation, 'i64')) return false;
		}
		foreach ($this->states as $state) foreach ($state as $step) {
			if ($this->packed_capture_word($step)) continue;
			if ($step instanceof generator_key && $this->contract->key_type === 'i64' && !$step->format_integer
				&& $this->packed_capture_word($step->value)) continue;
			if ($step instanceof generator_operation && $step->signature->void
				&& $this->packed_capture_operation($step, 'i64')) continue;
			if ($this->contract->key_type === 'string') {
				if ($step instanceof generator_key && $step->value instanceof generator_string_value
					&& $step->value->slot?->parameter) continue;
				if ($step instanceof generator_text_write && $step->target->parameter && $step->activate === null
					&& $step->value->slot?->parameter) continue;
			}
			if ($step instanceof generator_test && $this->packed_capture_word($step->left)
				&& $this->packed_capture_word($step->right)) continue;
			if ($step instanceof generator_owner_write && $step->target?->parameter && $step->activate === null
				&& in_array($step->target->kind, [builtin_drop::shared, builtin_drop::weak], true)) {
				$source = $step->source;
				if ($source === null) continue;
				if ($source instanceof generator_operation && $source->signature->owner_result()
					&& $this->packed_capture_operation($source, $step->target->kind->value)) continue;
				if ($source instanceof generator_owner_value && !$source->require && $source->slot?->parameter
					&& ($step->target->kind === $source->slot->kind
						|| ($step->target->kind === builtin_drop::weak && $source->slot->kind === builtin_drop::shared))) continue;
			}
			if ($step instanceof lowered_output || $step instanceof generator_finalizer || $step instanceof generator_guard_activation
				|| $step instanceof generator_jump || $step === generator_exit::complete) continue;
			return false;
		}
		return true;
	}

	/** Check each prepared operand against its published parameter slot. */
	private function packed_capture_operation(generator_operation $operation, string $result): bool
	{
		$signature = $operation->signature;
		if ($signature->output !== $result || $signature->return_origin !== null || $signature->shared
			|| $signature->inputs !== array_fill(0, count($operation->arguments), 'place')) return false;
		foreach ($operation->arguments as $index => $slot) {
			if (!$slot instanceof generator_owner_slot && !$slot instanceof generator_word_slot) return false;
			$kind = $signature->parameter_types[$index];
			$position = array_search($slot->index, $this->contract->capture_offsets, true);
			if (!$slot->parameter || $position === false || $this->contract->capture_types[$position] !== $kind) return false;
		}
		return true;
	}

	private function packed_capture_word(mixed $word): bool
	{
		return is_int($word) || ($word instanceof generator_word_slot && $word->parameter && $word->storage === 'i64')
			|| ($word instanceof generator_operation && !$word->signature->void && !$word->signature->indirect_result()
				&& $this->packed_capture_operation($word, 'i64'))
			|| ($word instanceof generator_word_binary && in_array($word->op, [scalar_opcode::add, scalar_opcode::subtract, scalar_opcode::multiply], true)
				&& $this->packed_capture_word($word->left) && $this->packed_capture_word($word->right));
	}

	/** Qualify owned text delivery or paired text keys and word values from one shared capture. */
	private function fits_shared_text_field_frame(): bool
	{
		$keyed = $this->contract->key_type === 'string';
		if ($keyed && $this->contract->value_type === 'string') return $this->fits_keyed_method_text_frame();
		if ($this->contract->capture_types !== ['shared'] || ($keyed ? $this->contract->value_type !== 'i64'
			: $this->contract->key_type !== null || $this->contract->value_type !== 'string')
			|| $this->word_count() || ($keyed ? $this->text_count() > 1 : $this->text_count() !== 1) || $this->owner_count()
			|| $this->has_handles()) return false;
		foreach ($this->locals as $local) {
			if ($local instanceof generator_text_slot && !$local->parameter && $local->index === 0) continue;
			if ($local instanceof lowered_destructor && !$local->needs_receiver()) continue;
			if (!$local instanceof generator_finalizer || !$local->operation->signature->void || $local->operation->arguments) return false;
		}
		foreach ($this->states as $state) foreach ($state as $step) {
			if ($step instanceof generator_text_write && !$step->target->parameter && $step->target->index === 0
				&& self::captured_text_read($step->value->operation)) continue;
			if (!$keyed && $step instanceof generator_string_value && self::shared_text_field_value($step)) continue;
			if ($keyed && $step instanceof generator_key && $step->value instanceof generator_string_value
				&& ($step->value->bytes !== null || self::shared_text_field_value($step->value) || self::temporary_text_field_value($step->value))) continue;
			if ($keyed && is_int($step)) continue;
			if ($step instanceof generator_operation && $this->borrows_shared_capture($step)
				&& ($keyed ? $step->signature->output === 'i64' && $step->signature->return_origin === null
					&& !$step->signature->indirect_result() && !$step->signature->shared
					: $step->signature->void && $step->capture_field_write)) continue;
			if ($step instanceof lowered_output || $step instanceof generator_finalizer || $step instanceof generator_guard_activation
				|| $step instanceof generator_jump || $step === generator_exit::complete) continue;
			return false;
		}
		return true;
	}

	/** An ephemeral lock copies the key before a value helper can observe the weak capture. */
	private function fits_weak_text_key_frame(): bool
	{
		if ($this->contract->capture_types !== ['weak'] || $this->contract->key_type !== 'string'
			|| $this->contract->value_type !== 'i64' || $this->word_count() || $this->text_count() || $this->owner_count()
			|| $this->has_handles()) return false;
		if (!$this->only_nullary_finalizers()) return false;
		foreach ($this->states as $state) foreach ($state as $step) {
			if ($step instanceof generator_key && $step->value instanceof generator_string_value
				&& self::captured_text_read($step->value->operation, 'weak')) continue;
			if ($step instanceof generator_operation && !$step->signature->void && $step->arguments === [null]
				&& $step->signature->inputs === ['place'] && $step->signature->parameter_types === ['weak']
				&& $step->signature->output === 'i64' && $step->signature->return_origin === null
				&& !$step->signature->indirect_result() && !$step->signature->shared) continue;
			if (is_int($step) || $step instanceof lowered_output || $step instanceof generator_finalizer
				|| $step instanceof generator_guard_activation || $step instanceof generator_jump || $step === generator_exit::complete) continue;
			return false;
		}
		return true;
	}

	private function shared_field_word(mixed $value): bool
	{
		return is_int($value) || $this->collection_word_slot($value) || ($value instanceof generator_operation
			&& ($value->owner_field_read || $value->capture_field_write) && !$value->signature->void
			&& $value->signature->output === 'i64' && $this->borrows_shared_capture($value));
	}

	private function borrows_shared_capture(generator_operation $operation): bool
	{
		return $operation->arguments === [null] && $operation->signature->inputs === ['place']
			&& $operation->signature->parameter_types === ['shared'];
	}

	/** Pair the exact captured weak value with its prepared text or signed word key. */
	private function fits_keyed_weak_yield_frame(): bool
	{
		$text_key = $this->contract->key_type === 'string';
		if (($text_key ? $this->contract->capture_types !== ['shared'] : ($this->contract->key_type !== 'i64'
				|| $this->contract->capture_types !== ['weak', 'i64'] || !$this->contract->owned_word_capture))
			|| $this->contract->value_type !== 'weak' || $this->word_count() || $this->text_count() || $this->owner_count()
			|| $this->has_handles()) return false;
		if (!$this->only_nullary_finalizers()) return false;
		foreach ($this->states as $state) foreach ($state as $step) {
			if ($step instanceof generator_key && !$step->format_integer) {
				$key = $step->value;
				if ($text_key ? $key instanceof generator_string_value && self::captured_text_read($key->operation)
					: is_int($key) || ($key instanceof generator_word_slot && $key->parameter
						&& $key->storage === 'i64' && $key->index === 1)) continue;
			}
			if ($step instanceof generator_owner_yield && $step->source instanceof generator_owner_value && !$step->source->require) {
				$slot = $step->source->slot;
				if ($text_key ? $slot === null : $slot !== null && $slot->parameter && $slot->index === 0
					&& $slot->kind === builtin_drop::weak) continue;
			}
			if (!$text_key && $step instanceof generator_call_statement && $step->call->fits_scalar_resume(false, 0)) continue;
			if ($step instanceof lowered_output || $step instanceof generator_finalizer || $step instanceof generator_guard_activation
				|| $step instanceof generator_jump || $step === generator_exit::complete) continue;
			return false;
		}
		return true;
	}

	/** A weak capture can be cleared or copied into two weak locals alongside one strong source. */
	private function fits_captured_weak_locals_frame(): bool
	{
		$weak = $shared = 0;
		foreach ($this->locals as $local) {
			if (self::observer_frame_local($local)) {
				if ($local->kind === builtin_drop::weak) ++$weak;
				else ++$shared;
				continue;
			}
			if (!$local instanceof generator_finalizer || !$local->operation->signature->void || $local->operation->arguments) return false;
		}
		if ($weak === 0 || $weak > 2 || $shared > 1) return false;
		foreach ($this->states as $state) foreach ($state as $step) {
			if ($step instanceof generator_owner_write && $this->fits_observer_frame_write($step)) continue;
			if ($step instanceof generator_owner_yield && $step->source instanceof generator_owner_value && !$step->source->require
				&& ($step->source->slot === null || self::observer_frame_local($step->source->slot))) continue;
			if ($step instanceof lowered_output || $step instanceof generator_finalizer || $step instanceof generator_guard_activation
				|| $step instanceof generator_jump || $step === generator_exit::complete) continue;
			return false;
		}
		return true;
	}

	/** Replacements either borrow a live slot or stage an ordinary checked owner result. */
	private function fits_observer_frame_write(generator_owner_write $step): bool
	{
		$target = $step->target;
		$source = $step->source;
		$active = $step->activate;
		if ($target === null) return $source === null && $active === null;
		if (!self::observer_frame_local($target) || ($active !== null && ($this->locals[$active - 1] ?? null) !== $target)) return false;
		if ($source === null) return true;
		if ($source instanceof generator_operation) return !$source->arguments && $source->signature->owner_result()
			&& $source->signature->output === $target->kind->value;
		if ($source->require) return false;
		if ($source->slot === null) return $target->kind === builtin_drop::weak;
		return self::observer_frame_local($source->slot)
			&& ($target->kind === builtin_drop::weak || $target->kind === $source->slot->kind);
	}

	/** A copied weak capture or a weak view of live shared frame slots. */
	private function fits_weak_yield_frame(): bool
	{
		if ($this->contract->key_type !== null) return $this->fits_keyed_weak_yield_frame();
		$weak_capture = $this->contract->capture_types === ['weak'];
		$shared_capture = $this->contract->capture_types === ['shared'];
		$no_capture = $this->contract->capture_types === [];
		$owner_counts = $weak_capture ? [0, 1, 2, 3] : ($shared_capture ? [1] : [1, 2]);
		if ((!$weak_capture && !$shared_capture && !$no_capture) || $this->contract->value_type !== 'weak'
			|| $this->word_count() || $this->text_count() || $this->has_handles()
			|| !in_array($this->owner_count(), $owner_counts, true)) return false;
		if ($weak_capture && $this->owner_count()) return $this->fits_captured_weak_locals_frame();
		foreach ($this->locals as $local) {
			if (!$weak_capture && self::shared_frame_local($local)) continue;
			if (!$local instanceof generator_finalizer || !$local->operation->signature->void || $local->operation->arguments) return false;
		}
		foreach ($this->states as $state) foreach ($state as $step) {
			if ($step instanceof generator_owner_write && !$weak_capture && self::shared_frame_local($step->target)) {
				$active = $step->activate;
				if ($active !== null && ($this->locals[$active - 1] ?? null) !== $step->target) return false;
				$source = $step->source;
				if ($source === null) continue;
				if ($source instanceof generator_owner_value) {
					if ($shared_capture && $source->slot === null) continue;
					if ($no_capture && !$source->require && self::shared_frame_local($source->slot)) continue;
				}
				if ($source instanceof generator_operation && !$source->arguments
					&& $source->signature->owner_result() && $source->signature->output === 'shared') continue;
			}
			if ($step instanceof generator_owner_yield && $step->source instanceof generator_owner_value && !$step->source->require) {
				$slot = $step->source->slot;
				if ($weak_capture ? $slot === null : self::shared_frame_local($slot)) continue;
			}
			if ($step instanceof generator_call_statement && $step->call->fits_scalar_resume(false, 0)) continue;
			if (!$step instanceof lowered_output && !$step instanceof generator_finalizer && !$step instanceof generator_guard_activation
				&& !$step instanceof generator_jump && $step !== generator_exit::complete) return false;
		}
		return true;
	}

	/** One word and one text capture, each with at most one suspended local of its kind. */
	private function fits_mixed_capture_frame(): bool
	{
		if ($this->contract->key_type !== null || $this->contract->value_type !== 'i64'
			|| $this->word_count() > 1 || $this->text_count() > 1 || $this->owner_count() || $this->has_handles()
			|| iterator_to_array($this->typed_slots()) !== []) return false;
		foreach ($this->locals as $local) {
			if ($local instanceof lowered_destructor && !$local->needs_receiver()) continue;
			if ($local instanceof generator_text_slot && !$local->parameter && $local->index < $this->text_count()) continue;
			if (!$local instanceof generator_finalizer || !$this->fits_mixed_frame_helper($local->operation)) return false;
		}
		foreach ($this->states as $state) foreach ($state as $step) {
			if ($this->mixed_frame_word($step) || $step instanceof lowered_output || $step instanceof generator_finalizer
				|| $step instanceof generator_guard_activation || $step instanceof generator_jump || $step === generator_exit::complete) continue;
			if ($step instanceof generator_test && $this->mixed_frame_word($step->left) && $this->mixed_frame_word($step->right)) continue;
			if ($step instanceof generator_word_write && !$step->slot->parameter && $this->mixed_frame_word($step->slot)
				&& $this->mixed_frame_word($step->value)) continue;
			if ($step instanceof generator_text_write && !$step->target->parameter && $this->mixed_frame_slot($step->target) === 'string'
				&& $step->value->bytes !== null && $step->activate !== null) continue;
			if ($step instanceof generator_operation && $this->fits_mixed_frame_helper($step)) continue;
			return false;
		}
		return true;
	}

	private function mixed_frame_word(mixed $value): bool
	{
		return is_int($value) || ($value instanceof generator_word_slot && $this->mixed_frame_slot($value) === 'i64');
	}

	private function mixed_frame_slot(generator_word_slot|generator_text_slot $slot): ?string
	{
		if ($slot instanceof generator_word_slot && $slot->index === 0 && $slot->storage === 'i64'
			&& ($slot->parameter || $this->word_count())) return 'i64';
		if ($slot instanceof generator_text_slot && $slot->index === ($slot->parameter ? 1 : 0)
			&& ($slot->parameter || $this->text_count())) return 'string';
		return null;
	}

	/** Admit only void helpers that borrow matching word or text slots directly from the mixed frame. */
	private function fits_mixed_frame_helper(generator_operation $operation): bool
	{
		$signature = $operation->signature;
		if (!$signature->void || count($signature->parameter_types) !== count($operation->arguments)
			|| $signature->inputs !== array_fill(0, count($operation->arguments), 'place')) return false;
		foreach ($operation->arguments as $index => $slot) {
			if ((!$slot instanceof generator_word_slot && !$slot instanceof generator_text_slot)
				|| ($kind = $this->mixed_frame_slot($slot)) === null || $kind !== $signature->parameter_types[$index]) return false;
		}
		return true;
	}

	/** Bind the inner helper's original word operands to separate capture and local addresses. */
	private function fits_captured_word_finalizer(generator_operation $operation): bool
	{
		$arguments = $operation->arguments;
		$signature = $operation->signature;
		return count($arguments) === 2 && in_array(null, $arguments, true)
			&& count(array_filter($arguments, static fn($slot): bool => self::scalar_local_slot($slot))) === 1
			&& $signature->inputs === ['place', 'place'] && $signature->parameter_types === ['i64', 'i64'];
	}

	/** A helper may read the sole capture directly from its typed address. */
	private function reads_scalar_capture(generator_operation $operation): bool
	{
		$capture = $this->contract->capture_type;
		return in_array($capture, ['i64', 'string'], true) && $operation->arguments === [null]
			&& $operation->signature->inputs === ['place'] && $operation->signature->parameter_types === [$capture];
	}

	/** Qualify prepared operations borrowing a checked collection snapshot or a pinned shared receiver. */
	public function fits_integer_collection_frame(): bool
	{
		if (!$this->frame_indices_fit()) return false;
		if (!$this->contract->collection_frame() || $this->contract->capture_types !== ['shared']
			|| (!in_array($this->contract->key_type, [null, 'i64'], true) && !$this->boxed_text_key())
			|| !in_array($this->contract->value_type, ['i64', 'u8'], true)
			|| $this->text_count() || $this->has_handles()) return false;
		foreach ($this->locals as $local) {
			if ($local instanceof lowered_destructor && !$local->needs_receiver()) continue;
			if ($this->collection_pin($local)) continue;
			if (!$local instanceof generator_finalizer || !$local->operation->signature->void
				|| !$this->collection_operation($local->operation)) return false;
		}
		foreach ($this->states as $state) foreach ($state as $step) {
			if ($step instanceof generator_owner_write && $this->collection_pin($step->target) && $step->activate !== null
				&& ($this->locals[$step->activate - 1] ?? null) === $step->target
				&& $step->source instanceof generator_owner_value && $step->source->slot === null && $step->source->require) continue;
			if ($this->contract->private_snapshot === cursor_snapshot_kind::boxed_values && $step instanceof generator_boxed_advance
				&& (!$step->keyed || $this->boxed_text_key()) && $this->collection_word_slot($step->position)
				&& $this->collection_word_slot($step->limit)) continue;
			if ($step instanceof generator_key && !$step->format_integer && ($this->boxed_text_key()
				? $step->value instanceof generator_box_key && !$step->value->temporary : $this->collection_word($step->value))) continue;
			if ($step instanceof generator_word_write && $this->collection_word_slot($step->slot)
				&& ($this->collection_word($step->value) || ($this->contract->private_snapshot === cursor_snapshot_kind::boxed_values
					&& $step->value instanceof generator_boxed_limit))) continue;
			if ($step instanceof generator_test && $this->collection_word($step->left) && $this->collection_word($step->right)) continue;
			if ($step instanceof generator_call_statement && $step->call->fits_scalar_resume(false, $this->word_count())) continue;
			if ($this->collection_word($step) || ($step instanceof generator_operation && $this->collection_operation($step))) continue;
			if (!$step instanceof lowered_output && !$step instanceof generator_finalizer && !$step instanceof generator_guard_activation
				&& !$step instanceof generator_jump && $step !== generator_exit::complete) return false;
		}
		return true;
	}

	private function boxed_text_key(): bool
	{
		return $this->contract->private_snapshot === cursor_snapshot_kind::boxed_values && $this->contract->key_type === 'string';
	}

	private function collection_pin(mixed $slot): bool
	{
		return $this->contract->borrowed_collection && $slot instanceof generator_owner_slot && !$slot->parameter
			&& $slot->iteration_pin && $slot->kind === builtin_drop::shared && $slot->index < $this->owner_count();
	}

	private function collection_word_slot(mixed $value): bool
	{
		return $value instanceof generator_word_slot && !$value->parameter && $value->index < $this->word_count() && $value->storage === 'i64';
	}

	/** Check that a collection cursor can evaluate the word within its private frame. */
	private function collection_word(mixed $value): bool
	{
		return is_int($value) || $this->collection_word_slot($value)
			|| ($this->contract->private_snapshot === cursor_snapshot_kind::boxed_values
				&& $value instanceof generator_box_integer && !$value->assignment && !$value->temporary)
			|| ($value instanceof generator_operation && !$value->signature->void && $this->collection_operation($value))
			|| ($value instanceof generator_word_call && !$value->signature->void && $value->fits_scalar_resume(false, $this->word_count()))
			|| ($value instanceof generator_word_binary && in_array($value->op, [scalar_opcode::add, scalar_opcode::subtract, scalar_opcode::multiply], true)
				&& $this->collection_word($value->left) && $this->collection_word($value->right));
	}

	/** Only addressable capture and local words may cross into a producer helper. */
	private function collection_operation(generator_operation $operation): bool
	{
		$signature = $operation->signature;
		if ($signature->inputs !== array_fill(0, count($operation->arguments), 'place')
			|| $signature->output !== 'i64' || $signature->return_origin !== null || $signature->indirect_result() || $signature->shared) return false;
		foreach ($operation->arguments as $index => $argument) {
			$kind = $signature->parameter_types[$index] ?? null;
			if ($kind === 'shared' && ($argument === null || $this->collection_pin($argument))) continue;
			if (!$this->collection_word_slot($argument) || $kind !== 'i64') return false;
		}
		return true;
	}

	/** STATIC METHODS */
	private static function cursor_lock(generator_owner_value|generator_operation|null $source, generator_owner_slot $saved): bool
	{
		return $source instanceof generator_operation && $source->weak_lock_value && $source->signature->owner_result()
			&& $source->signature->output === 'shared' && $source->signature->inputs === ['place']
			&& $source->signature->parameter_types === ['weak'] && ($source->arguments === [null] || $source->arguments === [$saved]);
	}

	private static function captured_text_read(?generator_operation $operation, string $owner_kind = 'shared'): bool
	{
		return $operation !== null && $operation->owner_field_read && $operation->signature->void
			&& $operation->arguments === [null] && $operation->signature->inputs === ['place', 'place']
			&& $operation->signature->parameter_types === ['string', $owner_kind];
	}

	private static function captured_text_method_value(generator_string_value $value): bool
	{
		$operation = $value->operation;
		return $value->captured_text_method && $operation->signature->void && $operation->arguments === [null]
			&& $operation->signature->inputs === ['place', 'place'] && $operation->signature->parameter_types === ['string', 'shared'];
	}

	/** A fallible move call binds the packed capture and its signed operands by address. */
	private static function fits_unique_frame_call(generator_operation $operation): bool
	{
		if (!$operation->moves_unique_capture || $operation->signature->inputs !== ['place', 'place', 'place']) return false;
		$owner = $captured_word = $local_word = false;
		foreach ($operation->arguments as $argument) {
			if ($argument instanceof generator_owner_slot && $argument->parameter && $argument->kind === builtin_drop::unique) $owner = true;
			elseif ($argument instanceof generator_word_slot && $argument->parameter && $argument->storage === 'i64') $captured_word = true;
			elseif (self::scalar_local_slot($argument)) $local_word = true;
			else return false;
		}
		return $owner && $captured_word && $local_word;
	}

	/** Distinguish an empty observer from an expired owner using settled weak operations. */
	private static function weak_capture_condition(ast_expression $source, ?ast_parameter_declaration $capture): bool
	{
		$type = $capture?->type_def();
		if ($type === null || Resolved_Value::storage_mode($type) !== value_storage_mode::weak) return false;
		if ($source instanceof ast_ownership_expression && $source->operation === 'lock') $operand = $source->operand;
		elseif ($source instanceof ast_call_expression && ($binding = $source->runtime_binding()) !== null
			&& $binding->receiver_method && $binding === $type->runtime_method('is_empty')) $operand = $source->receiver;
		else return false;
		return $operand instanceof ast_name_expression && $operand->local_binding() === $capture;
	}

	private static function shared_frame_local(mixed $slot): bool
	{
		return $slot instanceof generator_owner_slot && !$slot->parameter && !$slot->iteration_pin && $slot->kind === builtin_drop::shared;
	}

	private static function unique_frame_local(mixed $slot): bool
	{
		return $slot instanceof generator_owner_slot && !$slot->parameter && !$slot->iteration_pin && $slot->kind === builtin_drop::unique;
	}

	private static function observer_frame_local(mixed $slot): bool
	{
		return $slot instanceof generator_owner_slot && !$slot->parameter && !$slot->iteration_pin
			&& in_array($slot->kind, [builtin_drop::shared, builtin_drop::weak], true);
	}

	private static function shared_text_field_value(generator_string_value $value): bool
	{
		return self::captured_text_read($value->operation)
			|| ($value->slot !== null && !$value->slot->parameter && $value->slot->index === 0);
	}

	private static function temporary_text_field_value(generator_string_value $value): bool
	{
		return $value->temporary_unique_field && $value->operation->signature->void && !$value->operation->arguments
			&& $value->operation->signature->inputs === ['place'] && $value->operation->signature->parameter_types === ['string'];
	}

	private static function borrows_unique_capture_word(generator_operation $operation): bool
	{
		$signature = $operation->signature;
		return !$signature->void && !$signature->shared && !$signature->indirect_result() && $signature->return_origin === null
			&& $signature->output === 'i64' && $operation->arguments === [null] && $signature->inputs === ['place']
			&& $signature->parameter_types === ['unique'];
	}

	private static function scalar_local_slot(mixed $value): bool
	{
		return $value instanceof generator_word_slot && !$value->parameter && in_array($value->index, [0, 1], true) && $value->storage === 'i64';
	}

	private static function scalar_local_word(mixed $value): bool
	{
		return is_int($value) || self::scalar_local_slot($value) || ($value instanceof generator_word_binary
			&& in_array($value->op, [scalar_opcode::add, scalar_opcode::subtract, scalar_opcode::multiply], true)
			&& self::scalar_local_word($value->left) && self::scalar_local_word($value->right));
	}
}

/**
 * Initialize at producer call, without entering its first resume state.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final class lowered_cursor_open implements lowered_operation
{
	/** PROPERTIES */
	public private(set) scalar_place $frame;
	public private(set) scalar_place|string|int|null $capture;
	public private(set) lowered_cursor_contract $contract;
	/** @var list<scalar_place|int|string> Staged operands for a packed capture list. */
	public private(set) array $arguments;

	/** CONSTRUCTOR */
	/** @param list<scalar_place|int|string> $arguments */
	public function __construct(scalar_place $frame, scalar_place|string|int|null $capture, lowered_cursor_contract $contract,
		array $arguments = [])
	{
		$this->frame = $frame;
		$this->capture = $capture;
		$this->contract = $contract;
		$this->arguments = $arguments;
	}

	/** METHODS */
	public function may_throw(): bool
	{
		return ($this->arguments !== [] && !$this->contract->owned_word_capture) || (isset(type_registry::BOXED_STORAGE[$this->contract->capture_type]) || in_array($this->contract->capture_type, ['vector', 'hash', 'string'], true));
	}
}

/**
 * Transfer the suspended state into initialized-for-use, otherwise empty storage.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
final class lowered_cursor_move implements lowered_operation
{
	public function __construct(public private(set) scalar_place $destination, public private(set) scalar_place $source)
	{
	}

	public function may_throw(): bool
	{
		return false;
	}
}

/**
 * A named cursor remains live after an iteration breaks.
 * Stage 3: retain activated cursor slots across direct and projected suspension points.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::CONTROL_FLOW, Responsibility::LIFETIME, Responsibility::RESOURCES)]
#[MigrationPending('M14')]
trait Lowered_Cursors
{
	private function cursor_contract(generator_type_definition $type): lowered_cursor_contract
	{
		return $this->declarations->cursors[$type->producer()->symbol_key()];
	}

	/** Hold a moved argument until invocation, including unwinding a later argument. */
	private function cursor_argument(ast_parameter_declaration $parameter, ast_expression $operand): scalar_place
	{
		if ($parameter->mode === passing_mode::reference) return $this->reference($operand);
		$moved = ast_ownership_expression::cursor_source($operand) ?? Scalar_Lowering::unsupported($operand);
		$source = $this->reference($moved);
		$frame = $this->function->place('cursor_frame');
		$frame->bind_cursor($this->cursor_contract($parameter->type_def())->name);
		$this->function->instructions[] = new lowered_cursor_move($frame, $source);
		$this->function->instructions[] = new lowered_cleanup_local($this->cursor_contract($parameter->type_def()), $frame);
		++$this->next_guard;
		return $frame;
	}

	/** Copy a plain record into private frame storage while its source is still alive. */
	private function cursor_record_snapshot(ast_expression $argument): scalar_place
	{
		$type = $argument->type_def();
		$layout = $this->declarations->layout($type, $this->function);
		if (!$layout->scalar_fields_only($this->function->layouts)) Scalar_Lowering::unsupported($argument);
		$initial = $this->function->place($layout->name);
		$this->initialize_record($initial, $argument);
		$held = $this->function->place('shared');
		$this->function->instructions[] = new lowered_owner_write($held, owner_opcode::allocate, null, null, true, $initial);
		$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::shared, $held);
		++$this->next_guard;
		return $held;
	}

	/** Open a producer or receive a transferred frame, then own it in the current scope. */
	private function open_cursor(ast_expression $call): scalar_place
	{
		if (!$call instanceof ast_call_expression || !$call->implementation() instanceof ast_function_declaration) Scalar_Lowering::unsupported($call);
		$contract = $this->cursor_contract($call->type_def());
		$frame = $this->function->place('cursor_frame');
		$frame->bind_cursor($contract->name);
		if (!ast_function_declaration::produces_iterator($call->implementation())) {
			$this->scoped(fn() => $this->call($call, $frame));
			$this->function->instructions[] = new lowered_cleanup_local($contract, $frame);
			++$this->next_guard;
			return $frame;
		}
		if ($contract->packed_captures() || $contract->owner_capture() !== null || $contract->capture_type === 'i64' || $contract->owned_text_capture) {
			$this->scoped(fn() => $this->open_ordered_cursor($call, $frame, $contract));
		} elseif ($contract->capture_type === null) $this->function->instructions[] = new lowered_cursor_open($frame, null, $contract);
		else $this->scoped(function () use ($call, $frame, $contract) {
			$argument = $call->arguments[0];
			$capture = match ($contract->capture_type) {
				'record_collection' => $contract->record_collection->hash === null
					? $this->sequence_snapshot($argument->type_def(), $argument)
					: $this->hash_snapshot($argument->type_def(), $contract->record_collection->hash, $argument),
				'string' => $this->string_operand($call->arguments[0]),
				'vector' => $call->arguments[0] instanceof ast_name_expression ? $this->pack($call->arguments[0]) : $this->scalar_collection_operand($call->arguments[0]),
				'mixed', 'dynamic' => $this->box_operand($call->arguments[0]),
				'hash' => $this->scalar_collection_operand($call->arguments[0]),
				'record' => $this->cursor_record_snapshot($call->arguments[0]),
				default => Scalar_Lowering::unsupported($argument),
			};
			if (!$capture instanceof scalar_place) Scalar_Lowering::unsupported($call);
			$this->function->instructions[] = new lowered_cursor_open($frame, $capture, $contract);
		});
		$this->function->instructions[] = new lowered_cleanup_local($contract, $frame);
		++$this->next_guard;
		return $frame;
	}

	/** Reuse the published field lifetime inside a private owner for native vectors.
	 * Standard collections and split carriers already have their own physical record. */
	private function cursor_snapshot_layout(type_definition $type): lowered_layout
	{
		if ($type instanceof record_type_definition) return $this->declarations->layout($type, $this->function, true);
		if ($kind = vector_storage_kind::of($type)) {
			$name = 'r_Q_cursor_' . $kind->value;
			return $this->function->layouts[$name] ??= new lowered_layout($name, ['items' => $kind->value], managed_value: true);
		}
		$name = $this->carrier_name($type) ?? throw new \LogicException('Unqualified cursor snapshot');
		$this->carrier_layout($name);
		return $this->function->layouts[$name];
	}

	private function cursor_snapshot_place(type_definition $type, scalar_place $owner): scalar_place
	{
		$record = $this->function->require_owner($owner, $this->cursor_snapshot_layout($type));
		return native_index_layout::of($type) === native_index_layout::dense ? $this->function->field($record, 'items') : $record;
	}

	/** Publish a private value only after all fallible source and allocation work succeeds. */
	private function cursor_value_snapshot(type_definition $type, ast_expression $source, int $conversion = value_conversion::identity,
		?lowered_layout $layout = null): scalar_place
	{
		$layout ??= $this->cursor_snapshot_layout($type);
		$this->function->layouts[$layout->name] ??= $layout;
		$stage = $this->record_layout_slot($layout);
		if ($type instanceof record_type_definition) $this->initialize_record_value($stage, $source, fresh: true);
		elseif (native_index_layout::of($type) === native_index_layout::dense) {
			$input = $this->vector_address($source, vector_storage_kind::of($type));
			$this->copy_field($layout, 'items', $this->function->field($stage, 'items'), $input);
		} elseif ($type instanceof inline_box_type_definition) {
			$this->copy_field($layout, 'items', $this->function->field($stage, 'items'), $this->box_operand($source));
		} else $this->write_direct_carrier($stage, $source, $conversion);
		$this->register_owned_layout($layout);
		$owner = $this->function->place('shared');
		$this->function->instructions[] = new lowered_owner_write($owner, owner_opcode::allocate, null, null, true, default_layout: $layout);
		$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::shared, $owner);
		++$this->next_guard;
		$this->copy_record($this->function->require_owner($owner, $layout), $stage, physical_operation::commit, move_strings: true, heap: true);
		return $owner;
	}

	/** Reuse ordinary binding and keep every staged owner guarded until the frame opens. */
	private function open_ordered_cursor(ast_call_expression $call, scalar_place $frame, lowered_cursor_contract $contract): void
	{
		if (($first = $contract->snapshot_parameter($call->implementation())) !== null) {
			$type = $first->type_def();
			$layout = $contract->private_snapshot === cursor_snapshot_kind::boxed_values
				? lowered_cursor_contract::boxed_snapshot($type->name, $contract->key_type === 'string') : null;
			$owner = $this->cursor_value_snapshot($type, $call->arguments[0], layout: $layout);
			$this->function->instructions[] = new lowered_cursor_open($frame, $owner, $contract);
			return;
		}
		$arguments = $this->arguments($call, Scalar_Lowering::signature($call->implementation()), false);
		$this->function->instructions[] = $contract->packed_captures()
			? new lowered_cursor_open($frame, null, $contract, $arguments)
			: new lowered_cursor_open($frame, $arguments[0], $contract);
	}

	/** Retain the producer for the loop. A failed next call never publishes its output to an existing binding. */
	private function iterator_method_loop(ast_foreach_statement $s, ast_function_declaration $next): void
	{
		$source = $s->source_value;
		$type = $source->type_def();
		$value_type = $s->value->type_def();
		$key_type = $type->iteration()->iteration_key_type();
		$word_output = $value_type->signed_word_scalar() || $value_type->scalar_kind() === value_kind::floating;
		if ($s->keys_only || $s->conversion !== value_conversion::identity || (!$word_output && $value_type->scalar_kind() !== value_kind::string)
			|| ($key_type !== null && !$key_type->signed_word_scalar() && $key_type->scalar_kind() !== value_kind::string)) Scalar_Lowering::unsupported($s);
		if (Resolved_Value::storage_mode($type) === value_storage_mode::shared) {
			$held = $this->owner_snapshot(builtin_drop::shared, $source);
			$receiver = $this->function->require_owner($held, $this->declarations->layout($type->payload, $this->function, true));
		} elseif ($type instanceof record_type_definition && $source instanceof ast_call_expression && $source->reference_origin() === null) {
			if (Lowered_Declarations::managed_record($type)) $receiver = $this->record_source($source);
			else {
				$receiver = $this->function->place($this->declarations->layout($type, $this->function, true)->name);
				$this->initialize_record($receiver, $source);
			}
			if (($drop = $this->declarations->destructors[$type->declaration->name()] ?? null) !== null) {
				$this->function->destructors[$drop->record] = $drop;
				$this->function->instructions[] = new lowered_cleanup_local($drop, $receiver);
				++$this->next_guard;
			}
		} elseif ($type instanceof record_type_definition) $receiver = $this->reference($source);
		else Scalar_Lowering::unsupported($s);
		$slot = function (type_definition $type): scalar_place {
			if ($type->scalar_kind() === value_kind::string) return $this->string_literal_slot('');
			$slot = $this->function->place($type->scalar_kind() === value_kind::floating ? 'f64' : 'i64');
			$this->function->store($slot, 0);
			return $slot;
		};
		$out = $slot($value_type);
		$args = [$out];
		if ($key_type !== null) {
			$key = $slot($key_type);
			if ($s->key !== null) $this->locals[spl_object_id($s->key)] = $key;
			$args[] = $key;
		}
		$args[] = $receiver;
		$id = spl_object_id($s);
		$test = $this->continues[$id] = $this->label('next');
		$end = $this->breaks[$id] = $this->label('exhausted');
		$body = $this->label('item');
		$this->function->instructions[] = $test;
		$ready = $this->function->define(scalar_opcode::call, $args, $this->signatures[spl_object_id($next)]);
		$this->function->instructions[] = new lowered_branch('ne', $ready, 0, $body, $end);
		$this->function->instructions[] = $body;
		if ($s->destination === $s->value) $this->locals[spl_object_id($s->value)] = $out;
		else {
			$dest = $this->locals[spl_object_id($s->destination)] ?? null;
			if (!$dest instanceof scalar_place || !$word_output) Scalar_Lowering::unsupported($s);
			$this->function->store($dest, $this->function->load($out));
		}
		$this->scoped(fn() => $this->block_statements($s->body));
		$this->jump($test);
		$this->function->instructions[] = $end;
		unset($this->breaks[$id], $this->continues[$id]);
	}

	/** Advance before each iteration and keep the selected frame alive across break. */
	private function cursor_loop(ast_foreach_statement $s): void
	{
		$type = $s->source_value->type_def();
		$contract = $this->cursor_contract($type);
		if ($s->keys_only || ($s->conversion !== value_conversion::identity && ($contract->value_type !== 'shared'
			|| !in_array($s->conversion, [value_conversion::owner_view, value_conversion::require_owner_view, value_conversion::require_owner], true)))) Scalar_Lowering::unsupported($s);
		$frame = $s->source_value instanceof ast_name_expression ? $this->reference($s->source_value) : $this->open_cursor($s->source_value);
		$out = $this->locals[spl_object_id($s->value)] = match ($contract->value_type) {
			'string' => $this->string_literal_slot(''), 'shared', 'weak', 'u8' => $this->function->place($contract->value_type), default => $this->function->place(),
		};
		if (in_array($out->type, ['shared', 'weak'], true)) {
			$this->function->instructions[] = new lowered_owner_write($out, owner_opcode::empty, null, null, true);
			$this->function->instructions[] = new lowered_cleanup_local($out->type === 'weak' ? builtin_drop::weak : builtin_drop::shared, $out);
			++$this->next_guard;
		}
		$id = spl_object_id($s);
		$test = $this->continues[$id] = $this->label('next');
		$end = $this->breaks[$id] = $this->label('exhausted');
		$body = $this->label('item');
		$arguments = [$frame, $out];
		$modes = ['place', 'place'];
		$types = [0 => 'cursor_frame'];
		if ($contract->value_type !== 'i64') $types[1] = $contract->value_type;
		if ($contract->key_type !== null) {
			$key = $contract->key_type === 'string' ? $this->string_literal_slot('') : $this->function->place();
			if ($s->key !== null) $this->locals[spl_object_id($s->key)] = $key;
			$modes[] = 'place';
			if ($contract->key_type === 'string') $types[2] = 'string';
			$arguments[] = $key;
		}
		$this->function->instructions[] = $test;
		$signature = new scalar_signature('Q_cursor_next_' . $contract->name, $modes, null, false, $types);
		$signature->bind_cursor_input(0, $contract->name);
		$ready = $this->function->define(scalar_opcode::call, $arguments, $signature);
		$this->function->instructions[] = new lowered_branch('ne', $ready, 0, $body, $end);
		$this->function->instructions[] = $body;
		if (in_array($s->conversion, [value_conversion::require_owner_view, value_conversion::require_owner], true)) $this->function->instructions[] = new lowered_owner_require($out);
		$this->publish_iteration_value($s, $out);
		$this->locals[spl_object_id($s->value)] = $this->iteration_binding($s, $out);
		$this->scoped(fn() => $this->block_statements($s->body));
		$this->jump($test);
		$this->function->instructions[] = $end;
		unset($this->breaks[$id], $this->continues[$id]);
	}
}
