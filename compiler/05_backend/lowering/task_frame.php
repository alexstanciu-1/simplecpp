<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Internal failure indexed by the original storage order, before frame packing.
 * Stage 3: retain suspension cleanup when unifying concrete and shared frame layouts.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::RESOURCES, Responsibility::CLEANUP, Responsibility::STORAGE)]
#[MigrationPending('M14')]
final class missing_task_slot extends \RuntimeException
{
	public function __construct(public private(set) int $index, string $type)
	{
		parent::__construct("No typed async frame slot for $type");
	}
}

/**
 * Fixed storage and lexical retirement for the private direct word task.
 * Stage 3: retain suspension cleanup when unifying concrete and shared frame layouts.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::RESOURCES, Responsibility::CLEANUP, Responsibility::STORAGE)]
#[MigrationPending('M14')]
final class lowered_task_frame_plan
{
	/** CONSTANTS */
	public const int ALIGNMENT = 8;

	/** PROPERTIES */
	/** @var list<array{kind:string,offset:int,role:string}> */
	public private(set) array $slots = [];
	/** @var array<string,int> */
	public private(set) array $places = [];
	/** @var array<int,string> */
	public private(set) array $owned_inputs = [];
	/** @var array<int,array{fields:array<int,string>,bytes:int}> */
	public private(set) array $buffer_inputs = [];
	/** @var array<string,lowered_projection> */
	public private(set) array $projections = [];
	/** @var array<string,lowered_projection> Caller storage is borrowed on resume. */
	public private(set) array $output_projections = [];
	/** @var array<int,array{resume:int,child:?int,cleanup:list<lowered_cleanup_local>}> */
	public private(set) array $suspensions = [];
	public private(set) int $size = 56;

	/** CONSTRUCTOR */
	/** Assign task frame slots and record the cleanup required at suspension points. */
	public function __construct(scalar_function $body)
	{
		// The first four fields match the existing scheduler's private terminal view.
		$this->slots = [
			['kind' => 'i64', 'offset' => 0, 'role' => 'parent'],
			['kind' => 'i64', 'offset' => 8, 'role' => 'word'],
			['kind' => 'i64', 'offset' => 16, 'role' => 'failure'],
			['kind' => 'i64', 'offset' => 24, 'role' => 'done'],
			['kind' => 'ptr', 'offset' => 32, 'role' => 'resume_entry'],
			['kind' => 'ptr', 'offset' => 40, 'role' => 'destroy_entry'],
			['kind' => 'i32', 'offset' => 48, 'role' => 'resume'],
			['kind' => 'i32', 'offset' => 52, 'role' => 'active_cleanup'],
		];
		if ($body->signature->direct_task_staging()) $this->places['output.slot'] = $this->add_slot('ptr', 'caller_staging');
		// Only the private packed provider can retain a box across suspension.
		$boxed_slots = inline_box_type_definition::has_private_packed_history() ? type_registry::BOXED_STORAGE : [];
		$buffer_records = [];
		$frame_records = [];
		$record_output = $body->signature->record_result && $body->signature->direct_task_staging();
		foreach ($body->signature->inputs as $index => $mode) {
			$type = $body->signature->parameter_types[$index] ?? null;
			$record = $body->layouts[$type] ?? null;
			if ($mode === 'snapshot' && $record?->managed_value && ($fields = self::collection_fields($record, capture: true)) !== []) {
				$bytes = array_sum(array_map(compact_buffer::bytes(...), $fields));
				$this->places["p$index"] = $this->add_slot($type, 'owned_input', $bytes);
				$this->owned_inputs[$index] = 'buffer_record';
				$this->buffer_inputs[$index] = ['fields' => $fields, 'bytes' => $bytes];
				$buffer_records[$type] = $this->buffer_inputs[$index];
				continue;
			}
			if ($mode === 'snapshot' && isset($boxed_slots[$type])) {
				$this->places["p$index"] = $this->add_slot($type, 'owned_input', $boxed_slots[$type]['size']);
				$this->owned_inputs[$index] = $type;
				continue;
			}
			if ($mode !== ($type === 'nullable_string' ? 'snapshot' : 'value'))
				throw new \RuntimeException('Private direct task requires owned value parameters');
			if (in_array($type, ['string', 'nullable_string'], true)
				|| (in_array($type, ['shared', 'unique', 'weak'], true) && isset($body->signature->owner_payloads[$index]))) {
				[$kind, $bytes] = match ($type) {
					'string' => ['text', lowered_slot_layout::TEXT_WORDS * 8],
					'nullable_string' => ['nullable_text', type_registry::NULLABLE_STORAGE[$type]['size']],
					'shared', 'unique', 'weak' => ['ptr', 8],
				};
				$this->places["p$index"] = $this->add_slot($kind, 'owned_input', $bytes);
				$this->owned_inputs[$index] = $type;
				continue;
			}
			if ($type !== null && lowered_layout::nullable_word_name($type)) {
				$this->places["capture.$index"] = $this->add_nullable_slot($type, 'capture', $record);
			} elseif ($record !== null && !$record->managed_value && $record->fields
				&& !array_diff($record->fields, ['i64', 'f64'])) {
				$this->places["capture.$index"] = $this->add_slot($type, 'capture', count($record->fields) * 8);
			} else $this->places["capture.$index"] = $this->add_slot('i64', 'capture');
		}
		// Producer pending returns and caller staging use the same verified compact owner.
		foreach ([$body->signature, ...array_values($body->signatures)] as $signature) {
			if (!$signature->staged_task_collection) continue;
			$record = $body->layouts[$signature->output] ?? null;
			$fields = $record?->managed_value ? self::collection_fields($record, capture: false) : [];
			if (!$fields) throw new \LogicException('Unqualified cooperative compact collection result layout');
			$buffer_records[$signature->output] = ['fields' => $fields,
				'bytes' => array_sum(array_map(compact_buffer::bytes(...), $fields))];
		}
		// Slots must precede child handles. Retain only frame-relevant operations until offsets are known.
		$construction_slots = $deferred = [];
		foreach (self::operation_steps($body->instructions) as $step) {
			$operation = $step instanceof lowered_cleanup_edge ? $step->step : $step;
			if ($step instanceof lowered_projection || ($operation instanceof scalar_instruction
				&& in_array($operation->op, [scalar_opcode::timer, scalar_opcode::await_child], true))) {
				$deferred[] = $step;
				continue;
			}
			if (!$operation instanceof lowered_owner_write || $operation->op !== owner_opcode::allocate
				|| $operation->slot->type !== 'shared' || $operation->drop !== null || $operation->initial_value === null) continue;
			$initial = $operation->initial_value;
			$record = $body->layouts[$initial->type] ?? null;
			if (isset($record?->fields[lowered_layout::BASE])
				&& ($fields = self::construction_fields($record, $body->layouts)) !== null) {
				$construction_slots[$initial->name] = lowered_slot_layout::cooperative_record($fields);
			}
		}
		foreach ($body->places as $place_index => $place) {
			$record = $body->layouts[$place->type] ?? null;
			if ($record?->checked_result_service === 'authored-result-nullable-int') {
				$payload = $body->layouts['ir_nullable_int64'] ?? null;
				if ($record->fields !== ['present' => 'i64', 'payload' => 'ir_nullable_int64', 'error' => 'exception']
					|| $payload?->fields !== lowered_layout::scalar_carrier('ir_nullable_int64')->fields) {
					throw new \LogicException('Unqualified cooperative checked nullable integer layout');
				}
				$this->places[$place->name] = $this->add_slot($place->type, 'owned_local', 32);
				$frame_records[$place->name] = true;
				continue;
			}
			if ($record?->cooperative_record_slot !== null) {
				$slot = $record->cooperative_record_slot;
				$this->places[$place->name] = $this->add_slot($place->type, 'record_local', $slot->stride, $slot->alignment);
				$frame_records[$place->name] = true;
				continue;
			}
			if ($record?->managed_value && $record->fields && !$record->subobject_drops
				&& !$record->active_cases && !$record->has_heap_only_subobjects()
				&& !array_diff($record->fields, ['shared', 'weak'])) {
				// The lexical member guards already own these two handle kinds separately.
				$this->places[$place->name] = $this->add_slot($place->type, 'record_local', count($record->fields) * 8);
				$frame_records[$place->name] = true;
				continue;
			}
			if (($slot = $construction_slots[$place->name] ?? null) !== null) {
				$this->places[$place->name] = $this->add_slot($place->type, 'construction', $slot->stride, $slot->alignment);
				continue;
			}
			// A local uses the same qualified compact fields as a staged collection.
			// Its existing lexical guards, not the frame input cleanup, retire its buffers.
			if (!isset($buffer_records[$place->type]) && $record?->managed_value
				&& ($fields = self::collection_fields($record, capture: false)) !== []) {
				$buffer_records[$place->type] = ['fields' => $fields,
					'bytes' => array_sum(array_map(compact_buffer::bytes(...), $fields))];
			}
			if (isset($buffer_records[$place->type])) {
				$this->places[$place->name] = $this->add_slot($place->type, 'record_local', $buffer_records[$place->type]['bytes']);
				continue;
			}
			if (isset(lowered_layout::NARROW_NULLABLE_PAYLOADS[$place->type])) {
				$this->places[$place->name] = $this->add_nullable_slot($place->type, 'record_local', $record);
				continue;
			}
			if ($record !== null && $record->fields && !array_diff($record->fields, ['i64', 'f64'])) {
				$this->places[$place->name] = $this->add_slot($place->type, 'record_local', count($record->fields) * 8);
				continue;
			}
			if (isset($boxed_slots[$place->type])) {
				$this->places[$place->name] = $this->add_slot($place->type, 'owned_local', $boxed_slots[$place->type]['size']);
				continue;
			}
			$kind = match ($place->type) {
				// Narrow scalar places use their ordinary width at the start of a word-aligned slot.
				'i8', 'u8', 'i16', 'u16', 'i32', 'u32', 'i64', 'u64', 'f64', 'pending' => 'i64',
				'shared', 'unique', 'weak', 'exception' => 'ptr',
				'string' => 'text',
				'nullable_string' => 'nullable_text',
				'ir_bool_text', 'result_int64', 'result_string' => $place->type,
				default => throw new missing_task_slot($place_index, $place->type),
			};
			$role = match ($place->type) {
				'pending' => 'pending_failure',
				'shared', 'unique', 'weak', 'exception', 'string', 'nullable_string', 'ir_bool_text', 'result_int64', 'result_string' => 'owned_local',
				default => 'local',
			};
			$bytes = match ($kind) {
				'text', 'nullable_text' => lowered_slot_layout::TEXT_WORDS * 8,
				'ir_bool_text' => carrier_storage::reserved_layout($kind)['size'],
				'result_int64' => 16,
				'result_string' => (1 + lowered_slot_layout::TEXT_WORDS) * 8,
				default => 8,
			};
			$this->places[$place->name] = $this->add_slot($kind, $role, $bytes);
		}
		foreach ($deferred as $step) {
			if ($step instanceof lowered_projection) {
				if (isset($frame_records[$step->base->name])) {
					// Resume and cancellation both address the saved result and its nested fields.
					$this->projections[$step->result->name] = $step;
					$frame_records[$step->result->name] = true;
				} elseif (isset($buffer_records[$step->base->type]['fields'][$step->index], $this->places[$step->base->name])) {
					$this->projections[$step->result->name] = $step;
				} elseif (($record_output && $step->base->name === 'result')
					|| isset($this->output_projections[$step->base->name])) {
					$this->output_projections[$step->result->name] = $step;
				}
			} else $this->add_suspension($step);
		}
		$this->size = physical_geometry::align($this->size, self::ALIGNMENT);
	}

	/** METHODS */
	/** Child slots follow locals. Retain the exact cleanup edge attached to each suspension. */
	private function add_suspension(scalar_instruction|lowered_cleanup_edge $step): void
	{
		$edge = $step instanceof lowered_cleanup_edge ? $step : null;
		$operation = $edge?->step ?? $step;
		$this->suspensions[spl_object_id($operation)] = [
			'resume' => count($this->suspensions) + 1,
			'child' => $operation->op === scalar_opcode::await_child ? $this->add_slot('ptr', 'awaited_child') : null,
			'cleanup' => $edge?->suspension_actions() ?? [],
		];
	}

	/** Use the same split scalar geometry for task captures and suspended locals. */
	private function add_nullable_slot(string $kind, string $role, ?lowered_layout $layout): int
	{
		if ($layout?->fields !== lowered_layout::scalar_carrier($kind)->fields)
			throw new \LogicException('Unqualified cooperative nullable scalar layout');
		$payload = lowered_layout::SPLIT_PAYLOADS[$kind]::instance();
		$geometry = Physical_Storage::split_scalar($payload);
		return $this->add_slot($kind, $role, $geometry->stride, $geometry->alignment);
	}

	private function add_slot(string $kind, string $role, int $size = 8, int $alignment = 8): int
	{
		$this->size = physical_geometry::align($this->size, $alignment);
		$index = count($this->slots);
		$this->slots[] = ['kind' => $kind, 'offset' => $this->size, 'role' => $role];
		$this->size += $size;
		return $index;
	}

	/** STATIC METHODS */
	/** A shared allocation may take a completed scratch value with only word fields and an inline base.
	 * @param array<string,lowered_layout> $layouts
	 * @return ?list<string>
	 */
	private static function construction_fields(lowered_layout $record, array $layouts): ?array
	{
		if ($record->managed_value || $record->subobject_drops || $record->optional_payload !== null
			|| $record->union_words !== 0 || $record->active_cases || !$record->fields) return null;
		$fields = [];
		foreach ($record->fields as $name => $type) {
			if ($name === lowered_layout::BASE && isset($layouts[$type])) {
				$base = self::construction_fields($layouts[$type], $layouts);
				if ($base === null) return null;
				array_push($fields, ...$base);
			} elseif ($type === 'i64' || $type === 'f64') $fields[] = $type;
			else return null;
		}
		return $fields;
	}

	/** Visit the existing operations of each lazy branch and lexical scope.
	 * @param list<object> $steps
	 * @return \Generator<int,object>
	 */
	private static function operation_steps(array $steps): \Generator
	{
		foreach ($steps as $step) {
			$children = match (true) {
				$step instanceof structured_logical => [...$step->left, ...$step->right],
				$step instanceof structured_if => [$step->test, ...$step->body],
				$step instanceof structured_region => $step->steps,
				$step instanceof structured_for => $step->body,
				default => null,
			};
			if ($children === null) yield $step;
			else yield from self::operation_steps($children);
		}
	}

	/**
	 * The installed vector and hash layouts use only complete compact buffer owners.
	 * The dense Boolean field is qualified for captured input storage.
	 * @return string[] Buffer provider by physical field index.
	 */
	private static function collection_fields(lowered_layout $record, bool $capture): array
	{
		$physical = $record->physical_fields();
		foreach ($physical as [$provider, $mode, $extent]) {
			if ($mode !== 32 || $extent !== 0) return [];
		}
		$providers = array_column($physical, 0);
		$qualified = match (array_keys($physical)) {
			['items'] => in_array($providers, [['i64'], ['string']], true) || ($capture && $providers === ['u8']),
			['keys', 'values', 'hashes', 'buckets'] => in_array($providers, [
				['i64', 'i64', 'i64', 'i64'], ['string', 'i64', 'i64', 'i64'],
				['string', 'string', 'i64', 'i64'], ['i64', 'string', 'i64', 'i64'],
				['i64', 'u8', 'i64', 'i64'],
			], true),
			default => false,
		};
		return $qualified ? $providers : [];
	}
}
