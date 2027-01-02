<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Address of the actual checked element slot borrowed by a worker.
 * Stage 3: join workers before exposing ordinary or projected result slots.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::RESOURCES, Responsibility::CONTROL_FLOW)]
#[MigrationPending('M14')]
final readonly class lowered_segment_slot implements lowered_operation
{
	public function __construct(public scalar_place $segment, public int|string $index, public bool $readonly, public scalar_place $slot)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/**
 * An admitted writable hash grant exposes the live value until the next cursor advance.
 * Stage 3: join workers before exposing ordinary or projected result slots.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::RESOURCES, Responsibility::CONTROL_FLOW)]
#[MigrationPending('M14')]
final class lowered_segment_value_slot implements lowered_operation
{
	public function __construct(public private(set) scalar_place $segment, public private(set) string $position,
		public private(set) scalar_place $slot, public private(set) bool $readonly = false, public private(set) bool $key = false)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/**
 * A stable pair of physical buffers in one prepared insertion-ordered hash grant.
 * Stage 3: join workers before exposing ordinary or projected result slots.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::RESOURCES, Responsibility::CONTROL_FLOW)]
#[MigrationPending('M14')]
final class lowered_hash_grant
{
	public function __construct(public private(set) lowered_layout $layout,
		public private(set) string $values, public private(set) string $keys)
	{
	}
}

/**
 * Fixed batch of workers. Each range is evaluated before the runtime admits the batch.
 * Stage 3: join workers before exposing ordinary or projected result slots.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::RESOURCES, Responsibility::CONTROL_FLOW)]
#[MigrationPending('M14')]
final readonly class lowered_parallel_join implements lowered_operation
{
	/** PROPERTIES */
	public scalar_place $output;
	public int|string $workers;
	public ?scalar_place $batch;
	public bool $threaded;
	/** @var list<array{scalar_signature,list<array{scalar_place,int|string,int|string,bool,int|string|lowered_hash_grant|null,int}>,list<int|string>}> */
	public array $jobs;

	/** CONSTRUCTOR */
	/** @param list<array{scalar_signature,list<array{scalar_place,int|string,int|string,bool,int|string|lowered_hash_grant|null,int}>,list<int|string>}> $jobs */
	public function __construct(scalar_place $output, array $jobs, int|string $workers, ?scalar_place $batch = null, bool $threaded = false)
	{
		$this->output = $output;
		$this->jobs = $jobs;
		$this->workers = $workers;
		$this->batch = $batch;
		$this->threaded = $threaded;
	}

	/** METHODS */
	public function may_throw(): bool
	{
		return true;
	}

	/** STATIC METHODS */
	public static function container_kind(scalar_place $source): int
	{
		return match ($source->type) {
			'hash_int64' => 1, 'hash_string' => 2, 'hash_record' => 3, 'hash_record_string' => 4, 'vector_float64' => 5, 'vector_bool_t' => 6, 'hash_byte' => 7, default => 0
		};
	}
}

/**
 * Allocate the batch that will receive lowered worker entries.
 * Stage 3: join workers before exposing ordinary or projected result slots.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::RESOURCES, Responsibility::CONTROL_FLOW)]
#[MigrationPending('M14')]
final readonly class lowered_batch_create implements lowered_operation
{
	public function __construct(public scalar_place $batch)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/**
 * Describe a worker call and the values or segments granted to it.
 * Stage 3: join workers before exposing ordinary or projected result slots.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::RESOURCES, Responsibility::CONTROL_FLOW)]
#[MigrationPending('M14')]
final readonly class lowered_batch_entry implements lowered_operation
{
	public function __construct(public scalar_place $batch, public int|string $count, public int|string $workers)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/**
 * Join the populated batch at its result destination.
 * Stage 3: join workers before exposing ordinary or projected result slots.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::RESOURCES, Responsibility::CONTROL_FLOW)]
#[MigrationPending('M14')]
final readonly class lowered_batch_finish implements lowered_operation
{
	public function __construct(public scalar_place $batch, public scalar_place $output, public int|string $workers, public bool $capped)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/**
 * Consume prepared segment grants and register each worker signature as a caller dependency.
 * Stage 3: join workers before exposing ordinary or projected result slots.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXECUTION)]
#[Responsibilities(Responsibility::RESOURCES, Responsibility::CONTROL_FLOW)]
#[MigrationPending('M14')]
trait Lowered_Parallel
{
	/** Check that the selected segment element has a worker ABI. */
	public static function supports_segment(segment_type $segment, bool $installed = false): bool
	{
		if ($installed) return $segment->is_caller_grant(true);
		$element = $segment->element;
		if ($segment->key === null) return $element instanceof record_type_definition
			|| Physical_Storage::direct_field_word($element)
			|| ($element->scalar_kind() === value_kind::floating && type_registry::is_numeric_scalar($element));
		if (!segment_type::supports_key($segment->key)) return false;
		return $element instanceof record_type_definition || $element->signed_word_scalar()
			|| ($segment->key->signed_word_scalar() && type_registry::is_numeric_scalar($element) && Physical_Storage::byte_member($element));
	}

	/**
	 * Materialize job descriptors and join the workers before exposing their results.
	 * Stage 3: keep direct and projected job results private until the join completes.
	 */
	#[Action('parallel_join')]
	#[Consumes(Contract::SEMANTIC_CALL)]
	#[Produces(Contract::PHYSICAL_CALL)]
	private function parallel_join(scalar_place $output, ast_call_expression $batch): void
	{
		$workers = match (true) {
			$batch->receiver === null => 0,
			$batch->caller_vector_segment && !$batch->runtime_worker_batch => 1,
			default => $this->function->define(scalar_opcode::worker_limit, [$this->value($batch->receiver)]),
		};
		foreach ($batch->arguments as $call) {
			if ($call instanceof ast_inline_job && $call->iteration !== null) {
				$this->begin_flow();
				$this->scoped(function () use ($batch, $output, $workers) {
					$storage = $this->function->temporary_place('job_batch');
					$this->function->instructions[] = new lowered_batch_create($storage);
					$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::job_batch, $storage);
					++$this->next_guard;
					$capped = false;
					foreach ($batch->arguments as $entry) {
						$per_entry_limit = $entry instanceof ast_inline_job && ($entry->arguments[0] ?? null) instanceof ast_job_repetition;
						$capped = $capped || $per_entry_limit;
						$this->batch_entry($storage, $output, $entry, $batch->caller_vector_segment);
					}
					$this->function->instructions[] = new lowered_batch_finish($storage, $output, $workers, $capped);
				});
				return;
			}
		}
		$jobs = [];
		$caller_segment = $batch->caller_vector_segment;
		foreach ($batch->arguments as $call) $jobs[] = $this->parallel_job($call, caller_segment: $caller_segment);
		$this->function->instructions[] = new lowered_parallel_join($output, $jobs, $workers, threaded: $batch->runtime_worker_batch);
	}

	/** Evaluate a worker's arguments and add its descriptor to the batch. */
	private function batch_entry(scalar_place $batch, scalar_place $output, ast_call_expression $call, bool $caller_segment): void
	{
		if (!$call instanceof ast_inline_job || $call->iteration === null) {
			$this->function->instructions[] = new lowered_batch_entry($batch, 1, 1);
			$this->function->instructions[] = new lowered_parallel_join($output, [$this->parallel_job($call, caller_segment: $caller_segment)], 0, $batch);
			return;
		}
		$settings = $call->arguments[0];
		$bound = $settings instanceof ast_job_repetition ? $settings->arguments[0] : $settings;
		$count = $this->function->define(scalar_opcode::each_bound, [$this->value($bound)]);
		$limit = $settings instanceof ast_job_repetition ? $this->value($settings->arguments[1]) : PHP_INT_MAX;
		$this->function->instructions[] = new lowered_batch_entry($batch, $count, $limit);
		$position = $this->function->place();
		$this->function->store($position, 0);
		$test = $this->label('each_test');
		$body = $this->label('each_snapshot');
		$end = $this->label('each_done');
		$this->function->instructions[] = $test;
		$index = $this->function->load($position);
		$this->function->instructions[] = new lowered_branch('slt', $index, $count, $body, $end);
		$this->function->instructions[] = $body;
		$this->scoped(function () use ($index, $call, $batch, $output, $position, $caller_segment) {
			$id = spl_object_id($call->iteration);
			$this->locals[$id] = $position;
			$this->function->instructions[] = new lowered_parallel_join($output, [$this->parallel_job($call, $index, $caller_segment)], 0, $batch);
			unset($this->locals[$id]);
			$this->function->store($position, $this->function->define(scalar_opcode::add, [$index, 1]));
		});
		$this->jump($test);
		$this->function->instructions[] = $end;
	}

	/**
	 * Collect the worker entry, grants and bound scalar arguments.
	 * @return array{scalar_signature,list<array{scalar_place,int|string,int|string,bool,int|string|lowered_hash_grant|null,int}>,list<int|string>}
	 */
	private function parallel_job(ast_call_expression $call, ?string $index = null, bool $caller_segment = false): array
	{
		$grants = [];
		$values = [];
		foreach ($call->arguments as $i => $grant) {
			if ($call instanceof ast_inline_job && $call->binding_kinds[$i] === 'each') {
				$values[] = $index;
				continue;
			}
			if ($call instanceof ast_inline_job && $call->binding_kinds[$i] === 'value') {
				$values[] = $this->word_operand($grant->type_def(), $grant, value_conversion::identity);
				continue;
			}
			if (!$grant instanceof ast_call_expression || $grant->mt_operation !== 'segment' || !in_array(count($grant->arguments), [2, 3], true)) Scalar_Lowering::unsupported($grant);
			$type = $grant->arguments[0]->type_def();
			$segment = $grant->type_def();
			if (!$segment instanceof segment_type || !self::supports_segment($segment, $caller_segment)) Scalar_Lowering::unsupported($grant);
			$record = null;
			$vector = $this->reference($grant->arguments[0]);
			[$offset, $length] = $this->segment_bounds($grant);
			if (($projection = $grant->segment_projection) !== null) {
				$layout = $this->function->layouts[$vector->type];
				$value = $segment->element instanceof record_type_definition
					? $this->sequence_type($segment->element->buffer_type()) : compact_buffer::slot($segment->element);
				$key = compact_buffer::slot($segment->key);
				if ($layout->buffer_slot($projection->values) !== $value || $layout->buffer_slot($projection->keys) !== $key
					|| $layout->sparse_field($projection->keys) || $layout->sparse_field($projection->values)) {
					throw new \LogicException('Expected verified dense hash segment buffers');
				}
				$kind = $projection->text_key ? 2 : 1;
				$record = new lowered_hash_grant($layout, $projection->values, $projection->keys);
			} elseif ($type instanceof record_type_definition) {
				// Keep the owner address until every bound has been evaluated. The
				// provider resolves the live backing and checks all overlaps at join.
				if ($segment->key === null) $vector = $this->collection_prefix($vector, $type);
				$kind = $segment->key === null ? 0 : ($segment->key->scalar_kind() === value_kind::string ? 2 : 1);
				$record = $segment->element instanceof record_type_definition
					? $this->sequence_type($segment->element->buffer_type())
					: (new lowered_element_layout(compact_buffer::slot($segment->element)))->stride;
			} else {
				$kind = lowered_parallel_join::container_kind($vector);
				if ($type instanceof dense_storage_type && native_index_layout::of($type) === native_index_layout::dense
					&& $segment->element instanceof record_type_definition) {
					$record = $this->sequence_type($type);
				}
			}
			$grants[] = [$vector, $offset, $length, $segment->read_only, $record, $kind];
		}
		$worker = $call instanceof ast_inline_job ? $this->inline_segment_worker($call, $caller_segment)
			: ($this->signatures[spl_object_id($call->implementation())] ?? Scalar_Lowering::unsupported($call));
		$this->function->signatures[$worker->name] = $worker;
		return [$worker, $grants, $values];
	}

	/** A capture-free job body is emitted as a private callable with explicit grant parameters. */
	private function inline_segment_worker(ast_inline_job $job, bool $caller_segment): scalar_signature
	{
		$lambda = $job->receiver;
		if ($lambda->captures || array_diff($job->binding_kinds, ['read', 'write', 'value', 'each'])) Scalar_Lowering::unsupported($job);
		$name = 'Q_job_' . bin2hex($this->function->signature->name) . '_' . count($this->function->closures);
		$count = count($lambda->parameters);
		$types = [];
		foreach ($job->binding_kinds as $i => $kind) if ($kind === 'read' || $kind === 'write') $types[$i] = 'segment';
		$entry = new scalar_signature($name, array_fill(0, $count, 'value'), null, false, $types, caller_vector_segment: $caller_segment);
		$worker = new self($this->signatures, $this->declarations, requirements: $this->requirements);
		$this->function->closures[] = $worker->closure_body($lambda, $entry);
		return $entry;
	}

	/** Bind hash entries within the granted worker range. */
	private function hash_segment_loop(ast_foreach_statement $s, segment_type $type): void
	{
		if (!self::supports_segment($type, $this->function->signature->caller_vector_segment) || $s->conversion !== value_conversion::identity || $s->destination !== $s->value) Scalar_Lowering::unsupported($s);
		$table = $this->reference($s->source_value);
		$position = $this->function->place();
		$this->function->store($position, 0);
		$id = spl_object_id($s);
		$test = $this->continues[$id] = $this->label('hash_grant_next');
		$end = $this->breaks[$id] = $this->label('hash_grant_end');
		$body = $this->label('hash_grant_item');
		$this->function->instructions[] = $test;
		$ready = $this->function->define(scalar_opcode::segment_next, [$table, $position]);
		$this->function->instructions[] = new lowered_branch('ne', $ready, 0, $body, $end);
		$this->function->instructions[] = $body;
		$this->scoped(function () use ($s, $table, $type, $position) {
			$cursor = $this->function->load($position);
			$key = $s->keys_only ? $s->value : $s->key;
			if ($key !== null && $type->key?->scalar_kind() === value_kind::string) {
				if ($this->function->signature->caller_vector_segment) {
					$slot = $this->locals[spl_object_id($key)] = $this->function->temporary_place('string');
					$this->function->instructions[] = new lowered_segment_value_slot($table, $cursor, $slot, readonly: true, key: true);
				} else {
					$slot = $this->locals[spl_object_id($key)] = $this->string_literal_slot('');
					$this->function->define(scalar_opcode::segment_string_key, [$slot, $table, $cursor]);
				}
			} elseif ($key !== null) $this->initialize($key, $this->function->define(scalar_opcode::segment_key, [$table, $cursor]));
			if (!$s->keys_only) {
				if ($type->read_only && $type->element->signed_word_scalar()) $this->initialize($s->value, $this->function->define(scalar_opcode::segment_value, [$table, $cursor]));
				else {
					$layout = match (true) {
						$type->element instanceof record_type_definition => $this->declarations->layout($type->element, $this->function)->name,
						$this->function->signature->caller_vector_segment => compact_buffer::slot($type->element),
						default => Lowered_Declarations::integer_layout_kind($type->element) ?? Scalar_Lowering::unsupported($s),
					};
					$slot = $this->function->temporary_place($layout);
					$this->function->instructions[] = new lowered_segment_value_slot($table, $cursor, $slot, $type->read_only);
					$this->locals[spl_object_id($s->value)] = $slot;
				}
			}
			$this->block_statements($s->body);
		});
		$this->jump($test);
		$this->function->instructions[] = $end;
		unset($this->breaks[$id], $this->continues[$id]);
	}

	/**
	 * Resolve the two admitted grant spellings to already evaluated coordinates.
	 * @return array{int|string,int|string}
	 */
	private function segment_bounds(ast_call_expression $grant): array
	{
		if (count($grant->arguments) === 3) return [$this->value($grant->arguments[1]), $this->value($grant->arguments[2])];
		$range = $grant->arguments[1];
		$place = $this->range_place($range);
		return [$this->function->load($this->function->field($place, 'offset')), $this->function->load($this->function->field($place, 'length'))];
	}

	private function range_layout(): string
	{
		$this->function->layouts['ir_segment_range'] ??= new lowered_layout('ir_segment_range', ['offset' => 'i64', 'length' => 'i64']);
		return 'ir_segment_range';
	}

	/** Compute an owned pair of coordinates before borrowing the collection. */
	private function range_place(ast_expression $range): scalar_place
	{
		if ($range->type_def() !== type_segment_range::instance()) Scalar_Lowering::unsupported($range);
		if ($range instanceof ast_name_expression) return $this->reference($range);
		if ($range instanceof ast_selection_expression) {
			$place = $this->function->place($this->range_layout());
			$this->write_conditional($range, function (ast_expression $arm, int $conversion) use ($place) {
				if ($conversion !== value_conversion::identity) Scalar_Lowering::unsupported($arm);
				$this->write_selected_value($place, $arm);
			});
			return $place;
		}
		if (!$range instanceof ast_call_expression) Scalar_Lowering::unsupported($range);
		$place = $this->function->place($this->range_layout());
		if (($binding = $this->runtime_binding($range, $range->type_def())) !== null) {
			$this->function->instructions[] = $this->runtime_call($binding, $range, $place);
		} else {
			$value = $this->call($range);
			$this->function->store($place, $value instanceof scalar_place ? $this->function->load($value) : $value);
		}
		return $place;
	}
}
