<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Storage for an optional value. The payload is live only while present is set.
 * Stage 3: activate each concrete or projected record only after construction succeeds.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::STORAGE)]
#[Responsibilities(Responsibility::CONSTRUCTION, Responsibility::CLEANUP)]
#[MigrationPending('M08')]
final class lowered_optional_record
{
	public private(set) scalar_place $storage;
	public private(set) scalar_place $payload;
	public private(set) ?scalar_place $present;
	/** @var list<lowered_cleanup_local> Guards in construction order. */
	public private(set) array $cleanup;
	public private(set) ?scalar_place $error;
	public private(set) ?scalar_place $alternate;

	/** Bind one success slot and the protocol-specific alternative if present.
	 * @param list<lowered_cleanup_local> $cleanup */
	public function __construct(scalar_place $storage, scalar_place $payload, ?scalar_place $present,
		array $cleanup, ?scalar_place $error = null, ?scalar_place $alternate = null)
	{
		$this->storage = $storage;
		$this->payload = $payload;
		$this->present = $present;
		$this->cleanup = $cleanup;
		$this->error = $error;
		$this->alternate = $alternate;
	}
}

/**
 * Lower optional values using the existing record copy and cleanup operations.
 * Stage 3: activate each concrete or projected record only after construction succeeds.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::STORAGE)]
#[Responsibilities(Responsibility::CONSTRUCTION, Responsibility::CLEANUP)]
#[MigrationPending('M08')]
trait Lowered_Optional_Records
{
	private ?lowered_layout $optional_record_result = null;
	/** Compact payloads by full carrier layout, independent of the function result.
	 * @var array<string,record_type_definition> */
	private array $projected_payloads = [];
	/** Evaluated operands borrowed within one selected operation. @var scalar_place[] */
	private array $staged_operands /** array<int,scalar_place> */ = [];
	/** @var array<int,lowered_optional_record> Local optional storage by prepared declaration identity. */
	private array $optional_records = [];
	/** @var array<int,scalar_place> Presence for authored cleanup of a fresh take binding. */
	private array $take_record_presence = [];
	/** @var array<string,scalar_signature> Owner factories shared by decode sites in this function. */
	private array $json_owner_factories = [];

	private static function record_carrier(type_definition $type): bool
	{
		return $type instanceof carrier_type_definition && carrier_storage::of($type) === carrier_storage::aggregate;
	}

	/** A local and a caller-owned result use exactly the same representation. */
	private function optional_record_local(ast_local_declaration $local): void
	{
		$slot = $this->optional_records[spl_object_id($local)] = $this->optional_record_storage($local->type_def(), $local);
		$this->initialize_optional_record($slot, $local->initializer, $local->initialization());
	}

	/** Give a direct call the fresh slot, or initialize it with the prepared conversion. */
	private function initialize_optional_record(lowered_optional_record|scalar_place $slot, ast_expression $source, int $conversion /** uint16 */): void
	{
		$source = $this->awaited_operand($source);
		$storage = $slot instanceof scalar_place ? $slot : $slot->storage;
		$payload = $this->projected_payloads[$storage->type] ?? null;
		if ($payload && $source->type_def() === $payload) {
			$parts = $slot instanceof scalar_place ? $this->optional_record_parts($slot) : $slot;
			// Relocation clears the original headers, so their existing cleanup stays valid
			// even if a finalizer cancels delivery of the pending result.
			if ($moved = self::moved_source($source)) $owner = $this->reference($moved);
			elseif ($source instanceof ast_collection_literal) $owner = $this->fresh_owner($payload, $source);
			else $owner = $this->element_acquire($source);
			$this->function->instructions[] = new lowered_owner_construct($parts->payload, $owner, $payload);
			if ($parts->present) $this->function->store($parts->present, 1);
			return;
		}
		if ($source->checked_result === null && $source instanceof ast_call_expression && self::record_carrier($source->type_def())
			&& $conversion === value_conversion::identity) {
			if ($slot instanceof scalar_place) $this->call_optional_record($source, $slot);
			else $this->scoped(fn() => $this->call_optional_record($source, $slot->storage));
		} elseif ($conversion !== value_conversion::empty_carrier || !$source instanceof ast_keyword_expression) {
			$this->write_optional_record($slot instanceof scalar_place ? $this->optional_record_parts($slot) : $slot, $source, $conversion, fresh: true);
		}
	}

	/** A compact owner has fixed geometry. Only its descriptor can copy or retire the storage. */
	private function projected_carrier_layout(type_definition $type, record_type_definition $payload): lowered_layout
	{
		$name = Lowered_Declarations::optional_record_name($type);
		if (isset($this->projected_payloads[$name])) return $this->function->layouts[$name];
		$this->projected_payloads[$name] = $payload;
		$header = 'r_' . Lowered_Declarations::symbol($payload->name);
		$words = [];
		for ($i = 0; $i < sequence_header::compact->size(); $i += 8) $words['word' . $i] = 'i64';
		$this->function->layouts[$header] = new lowered_layout($header, $words);
		$checked = $type->result_protocol() !== null;
		$fields = $checked ? ['present'=>'i64', 'payload'=>$header, 'error'=>'exception'] : ['payload'=>$header];
		return $this->function->layouts[$name] = new lowered_layout($name, $fields, managed_value: true,
			optional_payload: $payload->name, reserved_owner: $checked ? null : 'nullable_' . $payload->source_arguments()->collection_family(),
			checked_result_service: $checked ? 'authored-result-record' : null);
	}

	/** Resolve the concrete payload in both defining and calling units. */
	private function optional_record_layout(nullable_record_type_definition|aggregate_result_type_definition $optional, ast_node $site): lowered_layout
	{
		$payload = $optional->payload_type;
		if ($payload instanceof nullable_record_type_definition) $this->optional_record_layout($payload, $site);
		if ($payload instanceof record_type_definition) {
			$this->declarations->layout($payload, $this->function, true);
			if (($drop = $this->declarations->destructors[$payload->name] ?? null) !== null) {
				$this->function->destructors[$drop->record] = $drop;
			}
		}
		return $this->declarations->collect_optional_record_layout($optional, $this->function->layouts, $site);
	}

	/** Initialize storage and arm cleanup before a callee can publish a result. */
	private function optional_record_storage(nullable_record_type_definition|aggregate_result_type_definition $type, ast_node $site): lowered_optional_record
	{
		if ($payload = operation_requirements::projected_payload($type))
			return $this->optional_record_parts($this->saved_projected_carrier($this->projected_carrier_layout($type, $payload)));
		return $this->new_optional_record($this->optional_record_layout($type, $site));
	}

	private function new_optional_record(lowered_layout $layout): lowered_optional_record
	{
		$slot = $this->optional_record_parts($this->record_layout_slot($layout));
		$this->arm_optional_record($slot);
		return $slot;
	}

	/** Activate the presence guard after initializing the backing members. */
	private function arm_optional_record(lowered_optional_record $slot): void
	{
		if ($slot->present === null) $this->function->define(scalar_opcode::error_init, [$slot->storage]);
		else $this->function->store($slot->present, 0);
		if ($slot->alternate !== null) $this->function->store($slot->alternate, 0);
		foreach ($slot->cleanup as $guard) {
			$this->function->instructions[] = $guard;
			++$this->next_guard;
		}
	}

	/** Resolve the presence flag and authored reset operation for any initialized storage. */
	private function optional_record_parts(scalar_place $storage): lowered_optional_record
	{
		if ($storage->type === 'ir_bool_text' || $this->function->layouts[$storage->type]->reserved_owner !== null) {
			return new lowered_optional_record($storage, $this->function->field($storage, 'payload'), null,
				[new lowered_cleanup_local(builtin_drop::nullable_owner, $storage)]);
		}
		$present = $this->function->field($storage, 'present');
		$payload = $this->function->field($storage, 'payload');
		$source = $this->function->layouts[$storage->type]->optional_payload;
		$cleanup = $source === null ? [] : $this->payload_guards($payload, $source, $present);
		$fields = $this->function->layouts[$storage->type]->fields;
		return new lowered_optional_record($storage, $payload, $present, $cleanup,
			isset($fields['error']) ? $this->function->field($storage, 'error') : null,
			isset($fields['alternate']) ? $this->function->field($storage, 'alternate') : null);
	}

	/** A complete payload owns its subobjects in declaration order. The last
	 * guard to run clears the common flag. @return list<lowered_cleanup_local> */
	private function payload_guards(scalar_place $payload, string $source, scalar_place $present): array
	{
		$guards = [];
		foreach ($this->completed_subobjects($payload) as [$member, $drop]) {
			$this->function->destructors[$drop->record] = $drop;
			$guards[] = new lowered_cleanup_local($drop, $member, present: $present, clear_presence: !$guards);
		}
		if (($drop = $this->declarations->destructors[$source] ?? null) !== null) {
			$this->function->destructors[$drop->record] = $drop;
			$guards[] = new lowered_cleanup_local($drop, $payload, present: $present, clear_presence: !$guards);
		}
		return $guards;
	}

	/** Bind the caller snapshot or exact borrowed slot. The caller owns cleanup in both cases. */
	private function bind_optional_record_parameter(ast_parameter_declaration $parameter, int $index /** uint32 */): void
	{
		$type = $parameter->type_def();
		$layout = $this->optional_record_layout($type, $parameter);
		$storage = new scalar_place("p$index", $layout->name);
		$this->optional_records[spl_object_id($parameter)] = $this->optional_record_parts($storage);
	}

	/** Finish the snapshot at the written argument position, before the next operand can change its source. */
	private function optional_record_argument(nullable_record_type_definition $type,
		ast_expression $source, int $conversion /** uint16 */): scalar_place
	{
		$slot = $this->optional_record_storage($type, $source);
		$this->initialize_optional_record($slot, $source, $conversion);
		return $slot->storage;
	}

	private function optional_record_binding(ast_local_binding $local): lowered_optional_record
	{
		return $this->optional_records[spl_object_id($local)] ?? Scalar_Lowering::unsupported($local);
	}

	/** Reuse an existing destination, or own one output for this traversal. */
	private function optional_iteration_slot(ast_foreach_statement $s, nullable_record_type_definition $type): lowered_optional_record
	{
		$slot = $s->destination === $s->value
			? $this->optional_record_storage($type, $s)
			: $this->optional_record_binding($s->destination);
		$this->optional_records[spl_object_id($s->value)] = $slot;
		return $slot;
	}

	/** Borrow a local or give a direct call an initialized result slot in the current scope. */
	private function optional_record_operand(ast_expression $source, bool $outer = false): lowered_optional_record
	{
		if ($selected = $this->guarded_receivers[spl_object_id($source)] ?? null) return $this->optional_record_parts($selected);
		$source = $this->awaited_operand($source);
		if (!$outer && $source->checked_result !== null) return $this->optional_record_parts($this->checked_record_payload($source));
		$storage = $source->checked_result ?? $source->type_def();
		if ($source instanceof ast_index_expression && $source->collection_call?->runtime_binding() instanceof prepared_map_lookup) {
			$source = $source->collection_call;
		}
		if ($source instanceof ast_index_expression && $source->type_def() instanceof nullable_record_type_definition) {
			$type = $source->receiver->type_def();
			if ($type instanceof vector_type_definition) return $this->optional_record_parts($this->sequence_source($source));
			if ($type instanceof hash_type_definition) {
				$result = $this->optional_record_storage($storage, $source);
				$this->hash_read_into($source, $result->storage);
				return $result;
			}
		}
		// Indexed list payloads are copied immediately from a checked slot.
		if ($source instanceof ast_collection_call && $storage instanceof nullable_record_type_definition
			&& Lowered_Declarations::collection_record($source->receiver?->member_type())
			&& isset(Collection_Roles::of($source->receiver->member_type())['List'])) {
			$select = $this->collection_destination($source->receiver);
			$index = $this->value($source->arguments[0]);
			return $this->optional_record_parts($this->projected_slot($select(), $source->receiver, $index, 'buffer_list'));
		}
		if ($source instanceof ast_call_expression && self::record_carrier($storage)) {
			$result = $this->optional_record_storage($storage, $source);
			$this->call_optional_record($source, $result->storage);
			return $result;
		}
		if (($source instanceof ast_selection_expression)
			&& self::record_carrier($storage)) {
			$result = $this->optional_record_storage($storage, $source);
			$this->write_optional_record($result, $source, value_conversion::identity);
			return $result;
		}
		if ($source instanceof ast_field_expression) return $this->optional_record_parts($this->reference($source));
		if (!$source instanceof ast_name_expression || $source->local_binding() === null) {
			Scalar_Lowering::unsupported($source);
		}
		return $this->optional_record_binding($source->local_binding());
	}

	/** Use the direct function contract for a caller-owned optional result. */
	private function call_optional_record(ast_call_expression $source, scalar_place $result): void
	{
		if (self::buffer_read($source)) {
			$this->buffer_operation($source, $result);
			return;
		}
		if (($lookup = $source->runtime_binding()) instanceof prepared_map_lookup) {
			$this->map_read($lookup, $result);
			return;
		}
		if ($lookup instanceof Collection_IO) {
			$this->function->instructions[] = $this->runtime_call($lookup, $source, $result);
			return;
		}
		if (($binding = $source->runtime_binding()) instanceof record_decode_function && !$binding->cursor) {
			$this->decode_json_record($source, $binding, $result);
			return;
		}
		if (!$source->has_direct_signature() || !($source->implementation() instanceof ast_function_declaration
			|| $source->implementation() instanceof generic_call_binding || $source->implementation() instanceof library_function)) {
			Scalar_Lowering::unsupported($source);
		}
		$this->call($source, $result);
	}

	/** Lower the prepared schema and publish only a completed decoder result. */
	private function decode_json_record(ast_call_expression $source, record_decode_function $binding, scalar_place $result): void
	{
		if ($binding->nominal_text !== null) {
			if ($binding->record_steps) $this->decode_json_record_steps($source, $binding, $result);
			elseif ($binding->nominal_tree) $this->decode_json_nominal_tree($source, $binding, $result);
			else $this->decode_json_nominal_record($source, $binding, $result);
			return;
		}
		$schemas = $drops = $owned_children = $owner_inputs = $inline_inputs = $factories = [];
		if ($binding->target->declaration->kind === record_kind::structure) $inline_inputs[$binding->target->name] = true;
		foreach ($binding->schemas as $type) {
			foreach ($type->declaration->data_constructor->parameters as $field) {
				$input = $field->storage_type();
				if ($input instanceof shared_record_type_definition) {
					$owned_children[$input->payload->name] = true;
					$owner_inputs[$type->name] = true;
				} else {
					$leaf = isset($binding->lists[$input->name]) ? $binding->lists[$input->name]->element
						: ($input instanceof native_sequence_type ? $input->write_type() : $input);
					if (isset($binding->lists[$input->name]) && $leaf instanceof shared_record_type_definition) {
						$owned_children[$leaf->payload->name] = true;
					} elseif ($leaf instanceof record_type_definition) $inline_inputs[$leaf->name] = true;
				}
			}
		}
		$root = null;
		foreach ($binding->schemas as $type) {
			$stage = isset($owned_children[$type->name]) || ($type->declaration->kind === record_kind::class_type
				&& ($type->base() !== null || isset($owner_inputs[$type->name])));
			$schema = Record_Decode_Publication::publish($type, $this->declarations, $stage, source_json: true, lists: $binding->lists, contract: $binding->contract);
			$schemas[$schema->layout->name] = $schema;
			if (isset($owned_children[$type->name])) {
				$factories[$schema->layout->name] = $this->decoded_owner_factory($type, $schema);
			}
			if ($stage && isset($inline_inputs[$type->name])) {
				// An inline use needs the actual struct layout as well as the factory's inputs.
				$stage = false;
				$schema = Record_Decode_Publication::publish($type, $this->declarations, source_json: true, lists: $binding->lists, contract: $binding->contract);
				$schemas[$schema->layout->name] = $schema;
			}
			if ($type === $binding->target) $root = $schema;
			if (!$stage && ($drop = $this->declarations->destructors[$type->name] ?? null) !== null) {
				$drops[$schema->layout->name] = $drop;
			}
		}
		$slot = $this->optional_record_parts($result);
		$cursor = $binding->cursor;
		$input = $cursor ? $this->reference($source->arguments[0]) : $this->string_operand($source->arguments[0], $source->conversion(0));
		if ($slot->payload->type === 'shared') {
			$this->decode_json_owner($binding, $slot, $input, $root ?? Scalar_Lowering::unsupported($source), $schemas, $drops, $factories);
			return;
		}
		$this->function->instructions[] = new lowered_json_record_decode($slot->payload->type, $schemas, $drops,
			$input, $slot->payload, $slot->present, $slot->error, $factories, $cursor);
	}

	/** The private reader stages validated field bytes before constructing a nominal value. */
	private function decode_json_nominal_record(ast_call_expression $source, record_decode_function $binding, scalar_place $result): void
	{
		if (!$binding->cursor) $this->requirements?->use_json_structural();
		$reader = $binding->nominal_text;
		$type = $binding->target;
		$schema = Record_Decode_Publication::publish($type, $this->declarations, source_json: true,
			lists: $binding->lists, contract: $binding->contract);
		$input = $binding->cursor ? $this->record_source($source->arguments[0])
			: $this->string_operand($source->arguments[0], $source->conversion(0));
		$names = $this->json_schema_vector($reader->parameters[1], array_column($schema->fields, 'name'));
		$defaults = $this->json_schema_vector($reader->parameters[2], array_map(static fn($field) => $field->schema_default(), $schema->fields));
		$descriptors = $this->json_schema_vector($reader->parameters[3], array_map(static fn($field) => $field->schema_flags($source), $schema->fields));
		$stage = $this->optional_record_storage($reader->return_type_def(), $source);
		$signature = Scalar_Lowering::library_signature($reader);
		$this->function->define(scalar_opcode::call, [$input, $names, $defaults, $descriptors], $signature, $stage->storage);
		$slot = $this->optional_record_parts($result);
		$this->begin_flow();
		$this->short_selection($this->optional_record_presence($stage), function () use ($schema, $type, $stage, $slot, $reader, $binding) {
			$payload = $reader->return_type_def()->payload_type;
			$text = $binding->nominal_sequences ? $this->function->field($stage->payload, 'text') : $stage->payload;
			$text_type = $binding->nominal_sequences ? $payload->declaration->fields['text']->storage_type() : $payload;
			[$storage, $buffer] = $this->json_vector_items($text, $text_type);
			$values = [];
			foreach ($schema->fields as $index => $field) {
				if ($field->sequence) {
					$vector = $type->declaration->fields[$field->name]->storage_type();
					$values[$field->name] = $this->json_nominal_vector($stage->payload, $payload, $vector, $index, $field->reader === 'read_string');
					continue;
				}
				$element = $this->json_vector_element($storage, $buffer, 'string', $index);
				if ($field->reader === 'read_string') {
					$values[$field->name] = $element;
				} else {
					$word = $this->function->place();
					$this->write_decimal_slot(type_int64::instance(), $element, value_conversion::decimal_text, $word);
					$values[$field->name] = $this->function->load($word);
				}
			}
			$record = $this->record_slot($type);
			$this->initialize_fields($record, $type, $values);
			$this->publish_optional_record($slot, $record);
		}, fn() => $this->function->define(scalar_opcode::error_assign, [$slot->error, $stage->error]));
	}

	/** Publish the schema graph through the checked staging archive. */
	private function decode_json_nominal_tree(ast_call_expression $source, record_decode_function $binding, scalar_place $result): void
	{
		$reader = $binding->nominal_text;
		$schemas = [];
		foreach ($binding->schemas as $type) {
			$schemas[$type->name] = Record_Decode_Publication::publish($type, $this->declarations,
				stage_inputs: $type->declaration->kind === record_kind::class_type, source_json: true,
				lists: $binding->lists, contract: $binding->contract);
		}
		$names = $defaults = $offsets = [];
		$descriptors = [count($schemas[$binding->target->name]->fields)];
		$this->json_tree_schema($binding->target, $binding->lists, $schemas, $names, $defaults, $descriptors, $offsets);
		$inputs = [$binding->cursor ? $this->record_source($source->arguments[0])
			: $this->string_operand($source->arguments[0], $source->conversion(0))];
		foreach ([$names, $defaults, $descriptors] as $index => $items) {
			$inputs[] = $this->json_schema_vector($reader->parameters[$index + 1], $items);
		}
		$carrier = $reader->return_type_def();
		$stage = $this->optional_record_storage($carrier, $source);
		$this->function->define(scalar_opcode::call, $inputs, Scalar_Lowering::library_signature($reader), $stage->storage);
		$slot = $this->optional_record_parts($result);
		$this->begin_flow();
		$this->short_selection($this->optional_record_presence($stage), function () use ($binding, $schemas, $stage, $carrier, $slot) {
			$builders = $binding->recursive_tree ? $this->publish_json_tree_builders($binding, $schemas, $carrier->payload_type, $stage->payload) : null;
			$pools = $builders === null ? $this->json_tree_pools($stage->payload, $carrier->payload_type) : [];
			$record = $this->json_tree_value($binding->target, $binding->lists, $schemas, $pools, 0,
				$slot->payload->type === 'shared', $builders);
			$this->publish_optional_record($slot, $record);
		}, fn() => $this->function->define(scalar_opcode::error_assign, [$slot->error, $stage->error]));
	}

	/**
	 * Project the staged collection storage for each reader pool.
	 * @return array<string,array{scalar_place,buffer_type_definition}> Storage and buffer type by pool name.
	 */
	private function json_tree_pools(scalar_place $stage, record_type_definition $type): array
	{
		$pools = [];
		foreach ($type->declaration->fields as $name => $field) {
			$pools[$name] = $this->json_vector_items($this->function->field($stage, $name), $field->storage_type());
		}
		return $pools;
	}

	/**
	 * Emit a private typed builder for each used schema and delivery mode.
	 * @param lowered_record_decoder[] $schemas Checked decoder schemas by record type name.
	 */
	private function publish_json_tree_builders(record_decode_function $binding, array $schemas,
		record_type_definition $stage_type, scalar_place $stage): json_tree_builders
	{
		$prefix = 'Q_json_tree_' . bin2hex($this->function->signature->name) . '_' . count($this->function->closures) . '_';
		$root_shared = $binding->target->default_type() instanceof shared_record_type_definition;
		$modes = [$binding->target->name => [(int)$root_shared => true]];
		foreach ($binding->schemas as $type) {
			foreach ($type->declaration->data_constructor->parameters as $parameter) {
				$input = $parameter->storage_type();
				$leaf = ($binding->lists[$input->name] ?? null)?->element ?? $input;
				if ($leaf instanceof shared_record_type_definition) $modes[$leaf->payload->name][1] = true;
				elseif ($leaf instanceof record_type_definition) $modes[$leaf->name][0] = true;
			}
		}
		$entries = $bodies = [];
		foreach ($modes as $name => $delivery) {
			$type = $binding->schemas[$name];
			foreach (array_keys($delivery) as $shared) {
				$output = $shared ? 'shared' : $this->declarations->layout($type, $this->function, true)->name;
				$entry = new scalar_signature($prefix . count($bodies), ['place', 'place', 'value'], null, true,
					[$output, $stage->type, 'i64'], internal_helper: true);
				$entries[$name][$shared] = $entry;
				$bodies[] = [$type, $entry];
			}
		}
		foreach ($bodies as [$type, $entry]) {
			$worker = new self($this->signatures, $this->declarations, requirements: $this->requirements);
			$fn = $worker->function = new scalar_function($entry);
			$fn->layouts = $this->function->layouts;
			$stage_input = new scalar_place('p1', $stage->type);
			$builders = new json_tree_builders($entries, $stage_input);
			$destination = new scalar_place('p0', $entry->parameter_types[0]);
			$worker->begin_flow();
			$worker->scoped(function () use ($worker, $fn, $binding, $type, $schemas, $stage_input, $stage_type, $builders, $destination) {
				$pools = $worker->json_tree_pools($stage_input, $stage_type);
				$values = $worker->json_tree_fields($type, $binding->lists, $schemas, $pools, 'p2', $builders);
				if ($destination->type === 'shared') {
					$owner = $worker->initialize_decoded_owner($type,
						fn(scalar_place $receiver) => $worker->initialize_fields($receiver, $type, $values, heap: true));
					$fn->instructions[] = new lowered_owner_write($destination, owner_opcode::take, $owner, null, false);
				} else $worker->initialize_fields($destination, $type, $values);
			});
			$fn->instructions = (new Cleanup_Planner())->body($fn->instructions);
			$fn->return_kind = scalar_return::absent;
			$this->function->closures[] = $fn;
		}
		return new json_tree_builders($entries, $stage);
	}

	/**
	 * Append a record's contiguous schema row before visiting its child types.
	 * @param structural_collection[] $lists Prepared sequence projections by source type name.
	 * @param lowered_record_decoder[] $schemas Checked decoder schemas by record type name.
	 * @param string[] $names Published field names in schema row order.
	 * @param string[] $defaults Encoded defaults parallel to field names.
	 * @param int[] $descriptors Contiguous field flags and child spans.
	 * @param int[] $offsets First schema row by record type name.
	 */
	private function json_tree_schema(record_type_definition $type, array $lists, array $schemas,
		array &$names, array &$defaults, array &$descriptors, array &$offsets): int
	{
		if (isset($offsets[$type->name])) return $offsets[$type->name];
		$start = $offsets[$type->name] = count($names);
		$fields = $schemas[$type->name]->fields;
		foreach ($fields as $field) {
			$names[] = $field->name;
			$defaults[] = $field->schema_default();
			array_push($descriptors, $field->schema_flags(), 0, 0);
		}
		foreach (array_values($type->declaration->data_constructor->parameters) as $index => $parameter) {
			$field = $fields[$index];
			if ($field->reader !== null) continue;
			$input = $parameter->storage_type();
			$leaf = ($lists[$input->name] ?? null)?->element ?? $input;
			$child = $leaf instanceof shared_record_type_definition ? $leaf->payload : $leaf;
			$offset = 1 + 3 * ($start + $index);
			$descriptors[$offset + 1] = $this->json_tree_schema($child, $lists, $schemas, $names, $defaults, $descriptors, $offsets);
			$descriptors[$offset + 2] = count($schemas[$child->name]->fields);
		}
		return $start;
	}

	/**
	 * Construct a typed record or shared owner from one validated staging row.
	 * @param structural_collection[] $lists Prepared sequence projections by source type name.
	 * @param lowered_record_decoder[] $schemas Checked decoder schemas by record type name.
	 * @param array<string,array{scalar_place,buffer_type_definition}> $pools Staged buffers by pool name.
	 */
	private function json_tree_value(record_type_definition $type, array $lists, array $schemas, array $pools,
		int|string $row, bool $shared, ?json_tree_builders $builders): scalar_place
	{
		if ($builders !== null) {
			$record = $shared ? $this->empty_shared_slot() : $this->record_slot($type);
			$this->call_json_tree_builder($type, $record, $row, $builders);
			return $record;
		}
		$values = $this->json_tree_fields($type, $lists, $schemas, $pools, $row, null);
		if ($shared) return $this->initialize_decoded_owner($type,
			fn(scalar_place $receiver) => $this->initialize_fields($receiver, $type, $values, heap: true));
		$record = $this->record_slot($type);
		$this->initialize_fields($record, $type, $values);
		return $record;
	}

	/**
	 * Recover constructor inputs from the stage and build nested values through the checked schemas.
	 * @param structural_collection[] $lists Prepared sequence projections by source type name.
	 * @param lowered_record_decoder[] $schemas Checked decoder schemas by record type name.
	 * @param array<string,array{scalar_place,buffer_type_definition}> $pools Staged buffers by pool name.
	 * @return (scalar_place|string)[] Prepared constructor inputs by field name.
	 */
	private function json_tree_fields(record_type_definition $type, array $lists, array $schemas, array $pools,
		int|string $row, ?json_tree_builders $builders): array
	{
		[$spans, $span_buffer] = $pools['spans'];
		[$text, $text_buffer] = $pools['text'];
		$values = [];
		$fields = $schemas[$type->name]->fields;
		foreach (array_values($type->declaration->data_constructor->parameters) as $index => $parameter) {
			$field = $fields[$index];
			$input = $parameter->storage_type();
			$offset = $this->function->define(scalar_opcode::add, [$row, 2 * $index]);
			$first = $this->function->load($this->json_vector_element($spans, $span_buffer, 'i64', $offset));
			if ($field->sequence) {
				$count_offset = $this->function->define(scalar_opcode::add, [$offset, 1]);
				$count = $this->function->load($this->json_vector_element($spans, $span_buffer, 'i64', $count_offset));
				$child = $field->reader === null ? $lists[$input->name]->element : null;
				$pool = $pools[$field->reader === 'read_string' ? 'text' : 'words'];
				$values[$field->name] = $this->json_copy_staged_vector($input, $pool, $first, $count,
					$child === null ? null : function (scalar_place $item) use ($child, $lists, $schemas, $pools, $builders): scalar_place {
						$shared = $child instanceof shared_record_type_definition;
						return $this->json_tree_value($shared ? $child->payload : $child, $lists, $schemas, $pools,
							$this->function->load($item), $shared, $builders);
					});
			} elseif ($input instanceof shared_record_type_definition) {
				$read = fn(): scalar_place => $this->json_tree_value($input->payload, $lists, $schemas, $pools, $first, true, $builders);
				if ($input->required) $values[$field->name] = $read();
				else {
					$child = $values[$field->name] = $this->empty_shared_slot();
					$this->short_selection($this->missing_json_tree_field($first), null, function () use ($child, $read) {
						$owner = $read();
						$this->function->instructions[] = new lowered_owner_write($child, owner_opcode::take, $owner, null, false);
					});
				}
			} elseif ($field->reader === null) {
				$child = $values[$field->name] = $this->record_slot($input);
				$read = $builders !== null ? fn() => $this->call_json_tree_builder($input, $child, $first, $builders)
					: fn() => $this->initialize_fields($child, $input, $this->json_tree_fields($input, $lists, $schemas, $pools, $first, null));
				if ($field->required) $read();
				else $this->short_selection($this->missing_json_tree_field($first),
					fn() => $this->initialize_fields($child, $input, []), $read);
			} else {
				$item = $this->json_vector_element($text, $text_buffer, 'string', $first);
				if ($field->reader === 'read_string') $values[$field->name] = $item;
				else {
					$word = $this->function->place();
					$this->write_decimal_slot(type_int64::instance(), $item, value_conversion::decimal_text, $word);
					$values[$field->name] = $this->function->load($word);
				}
			}
		}
		return $values;
	}

	private function call_json_tree_builder(record_type_definition $type, scalar_place $destination,
		int|string $row, json_tree_builders $builders): void
	{
		$this->function->define(scalar_opcode::call, [$destination, $builders->stage, $row], $builders->entries[$type->name][(int)($destination->type === 'shared')]);
	}

	private function missing_json_tree_field(int|string $first): string
	{
		$after_missing = $this->function->define(scalar_opcode::add, [$first, 1]);
		return $this->function->define(scalar_opcode::is_zero, [$after_missing]);
	}

	/** Copy a validated span into an independently owned field vector. */
	private function json_nominal_vector(scalar_place $stage, record_type_definition $stage_type,
		record_type_definition $vector, int $field, bool $text): scalar_place
	{
		$fields = $stage_type->declaration->fields;
		[$spans, $span_buffer] = $this->json_vector_items($this->function->field($stage, 'spans'), $fields['spans']->storage_type());
		$begin = $this->function->load($this->json_vector_element($spans, $span_buffer, 'i64', 2 * $field));
		$count = $this->function->load($this->json_vector_element($spans, $span_buffer, 'i64', 2 * $field + 1));
		$pool = $text ? 'text' : 'words';
		$items = $this->json_vector_items($this->function->field($stage, $pool), $fields[$pool]->storage_type());
		return $this->json_copy_staged_vector($vector, $items, $begin, $count);
	}

	/**
	 * Copy a checked scalar span or rebuild its ordinary typed record elements.
	 * @param array{scalar_place,buffer_type_definition} $pool Staged storage and buffer type for the selected span.
	 */
	private function json_copy_staged_vector(record_type_definition $vector, array $pool,
		int|string $begin, int|string $count, ?\Closure $record = null): scalar_place
	{
		[$items, $buffer] = $pool;
		$element = $buffer->element_type === type_string::instance() ? 'string' : 'i64';
		$result = $this->record_slot($vector);
		[$storage, $destination] = $this->json_vector_items($result, $vector);
		$layout = $this->buffer_layout($destination->element_type);
		$this->function->instructions[] = new collection_leaf('reserve', $storage, $count, buffer: $layout);
		$position = $this->function->place();
		$this->function->store($position, 0);
		$test = $this->label('json_vector_test');
		$body = $this->label('json_vector_item');
		$end = $this->label('json_vector_end');
		$this->jump($test);
		$this->function->instructions[] = $test;
		$index = $this->function->load($position);
		$this->function->instructions[] = new lowered_branch('slt', $index, $count, $body, $end);
		$this->function->instructions[] = $body;
		$append = function () use ($begin, $index, $items, $buffer, $element, $record, $storage, $layout) {
			$source = $this->function->define(scalar_opcode::add, [$begin, $index]);
			$item = $this->json_vector_element($items, $buffer, $element, $source);
			if ($record !== null) $item = $record($item);
			$this->function->instructions[] = new collection_leaf('append', $storage, input: $item, buffer: $layout);
		};
		if ($record === null) $append();
		else $this->scoped($append);
		$this->function->store($position, $this->function->define(scalar_opcode::add, [$index, 1]));
		$this->jump($test);
		$this->function->instructions[] = $end;
		return $result;
	}

	private function json_vector_element(scalar_place $storage, buffer_type_definition $buffer, string $kind, int|string $index): scalar_place
	{
		$slot = $this->function->temporary_place($kind);
		$this->function->instructions[] = new collection_leaf('buffer_index', $storage, $index, buffer: $this->buffer_layout($buffer->element_type));
		$this->sequence_op(sequence_action::select, $buffer, $storage, $slot, $index);
		return $slot;
	}

	/** Materialize an ordered schema through the same provider-owned buffer as an ordinary vector.
	 * @param list<int|string> $items */
	private function json_schema_vector(record_type_definition $type, array $items): scalar_place
	{
		$slot = $this->record_layout_slot($this->declarations->collect_layout($type, $this->function->layouts));
		[$storage, $buffer] = $this->json_vector_items($slot, $type);
		$layout = $this->buffer_layout($buffer->element_type);
		$this->function->instructions[] = new collection_leaf('reserve', $storage, count($items), buffer: $layout);
		foreach ($items as $item) {
			if (is_string($item)) $value = $this->string_literal_slot($item);
			else {
				$value = $this->function->place();
				$this->function->store($value, $item);
			}
			$this->function->instructions[] = new collection_leaf('append', $storage, input: $value, buffer: $layout);
		}
		return $slot;
	}

	/** @return array{scalar_place,buffer_type_definition} */
	private function json_vector_items(scalar_place $slot, record_type_definition $type): array
	{
		$member = $type->declaration->root()->type_availability->collection_projections['vector']['values'];
		$buffer = $type->declaration->fields[$member]->type_def();
		return [$this->function->field($slot, $member), $buffer];
	}

	/** @param array<string,lowered_record_decoder> $schemas @param array<string,lowered_destructor> $drops @param array<string,scalar_signature> $factories */
	private function decode_json_owner(record_decode_function $binding, lowered_optional_record $slot, scalar_place $input,
		lowered_record_decoder $schema, array $schemas, array $drops, array $factories): void
	{
		$type = $binding->target;
		$this->function->layouts += $schema->layouts;
		$stage = $this->record_layout_slot($schema->layout);
		$decoded = $this->function->place();
		$this->function->store($decoded, 0);
		$this->function->instructions[] = new lowered_json_record_decode($stage->type, $schemas, $drops,
			$input, $stage, $decoded, $slot->error, $factories, $binding->cursor);
		$this->begin_flow();
		$this->on_success($this->function->load($decoded),
			fn() => $this->publish_optional_record($slot, $this->construct_decoded_owner($type, $schema, $stage)));
	}

	/** Expose ordinary generated class construction to the nested reader in either backend. */
	private function decoded_owner_factory(record_type_definition $type, lowered_record_decoder $schema): scalar_signature
	{
		$key = $schema->layout->name;
		if (isset($this->json_owner_factories[$key])) return $this->json_owner_factories[$key];
		$name = 'Q_json_owner_' . bin2hex($this->function->signature->name) . '_' . count($this->function->closures);
		$signature = new scalar_signature($name, ['place'], null, false, [$schema->layout->name],
			output: 'shared', owner_result_payload: $type->name);
		$worker = new self($this->signatures, $this->declarations);
		$fn = $worker->function = new scalar_function($signature);
		$fn->layouts += $schema->layouts;
		$worker->begin_flow();
		$worker->scoped(function () use ($worker, $type, $schema) {
			$inputs = new scalar_place('p0', $schema->layout->name);
			$worker->route_return(scalar_return::owner, $worker->construct_decoded_owner($type, $schema, $inputs));
		});
		$fn->instructions = (new Cleanup_Planner())->body($fn->instructions);
		$fn->return_kind = scalar_return::unreachable;
		$this->function->closures[] = $fn;
		$this->function->signatures[$name] = $signature;
		return $this->json_owner_factories[$key] = $signature;
	}

	/** Allocate and initialize a fully read class using ordinary ownership and unwind rules. */
	private function construct_decoded_owner(record_type_definition $type, lowered_record_decoder $schema, scalar_place $stage): scalar_place
	{
		return $this->initialize_decoded_owner($type, function (scalar_place $receiver) use ($type, $schema, $stage) {
			if ($stage->type === $receiver->type) {
				$this->copy_record($receiver, $stage, physical_operation::commit, move_strings: true, heap: true);
			} else {
				$this->initialize_fields($receiver, $type, $this->decoded_constructor_inputs($stage, $schema), heap: true);
			}
		});
	}

	/** Guard the allocated owner before initializing its fields and mark authored construction after success. */
	private function initialize_decoded_owner(record_type_definition $type, \Closure $initialize): scalar_place
	{
		$layout = $this->declarations->layout($type, $this->function, true);
		$this->register_owned_layout($layout);
		$owner = $this->function->place('shared');
		$this->function->instructions[] = new lowered_owner_write($owner, owner_opcode::allocate, null, null, true,
			allocated_type: $this->allocated_type($type), default_layout: $layout);
		$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::shared, $owner);
		++$this->next_guard;
		$receiver = $this->function->require_owner($owner, $layout);
		$initialize($receiver);
		if (($drop = $this->declarations->destructors[$type->name] ?? null) !== null) {
			$this->function->destructors[$drop->record] = $drop;
			$this->function->instructions[] = new lowered_owner_constructed($owner, $drop, $this->allocated_type($type));
		}
		return $owner;
	}

	/** @return array<string,int|string|scalar_place> Operands in the ordinary generated constructor's representation. */
	private function decoded_constructor_inputs(scalar_place $stage, lowered_record_decoder $schema): array
	{
		$values = [];
		foreach ($schema->fields as $field) {
			$place = $this->function->field($stage, $field->name);
			$layout = $this->function->layouts[$place->type] ?? null;
			$values[$field->name] = $field->sequence || in_array($place->type, ['string', 'shared'], true) || $layout?->managed_value
				? $place : $this->function->load($place);
		}
		return $values;
	}

	/** Save the return value before leaving its lexical scope. */
	private function return_optional_record(ast_return_statement $statement): void
	{
		$frame = end($this->finalizers);
		$slot = $frame ? $this->optional_record_parts($frame->saved) : new scalar_place('result', $this->optional_record_result->name);
		$source = $statement->value;
		$this->initialize_optional_record($slot, $source, $statement->conversion());
	}

	/** Transfer the saved value into an empty slot after successful finalization. */
	private function resume_optional_record(scalar_place $saved): void
	{
		$outer = end($this->finalizers);
		$result = $outer ? $outer->saved : new scalar_place('result', $this->optional_record_result->name);
		if (isset($this->projected_payloads[$saved->type])) $this->resume_projected_carrier($saved, $result);
		else $this->copy_optional_record($this->optional_record_parts($result), $this->optional_record_parts($saved), consume: true, fresh: true);
	}

	/** Read presence through the representation selected by preparation. */
	private function optional_record_presence(lowered_optional_record $slot): string
	{
		return $slot->present === null ? $this->function->define(scalar_opcode::result_present, [$slot->storage])
			: $this->function->load($slot->present);
	}

	/** Clear an old value after evaluating its replacement, or handle assignment of null. */
	private function retire_optional_record(lowered_optional_record $slot): void
	{
		if (!$slot->cleanup) $this->function->store($slot->present, 0);
		foreach (array_reverse($slot->cleanup) as $guard) $this->function->instructions[] = new lowered_record_reset($guard);
	}

	/** Reset releases owned payload members without constructing a new source value. */
	private function reset_optional_record(lowered_optional_record $slot): void
	{
		if ($slot->payload->type === 'mixed') {
			$this->function->instructions[] = new lowered_record_reset(lowered_cleanup_local::owned_storage($slot->payload));
		}
		if ($slot->present === null || $slot->error !== null || $slot->alternate !== null || !$this->function->layouts[$slot->payload->type]->managed_value) {
			$this->retire_optional_record($slot);
			return;
		}
		$this->begin_flow();
		$done = $this->label('retired');
		$live = $this->label('live');
		$this->function->instructions[] = new lowered_branch('eq', $this->optional_record_presence($slot), 0, $done, $live);
		$this->function->instructions[] = $live;
		$this->scoped(function () use ($slot) {
			$this->retire_optional_record($slot);
			$this->reset_record_members($slot->payload);
		});
		$this->jump($done);
		$this->function->instructions[] = $done;
	}

	/** Inert backing survives retirement. Visit only owning fields, in scope-exit order. */
	private function reset_record_members(scalar_place $target): void
	{
		$layout = $this->function->layouts[$target->type];
		$empty = null;
		foreach (array_reverse($layout->fields, true) as $field => $kind) {
			$nested = $this->function->layouts[$kind] ?? null;
			if ($nested?->optional_payload !== null) {
				$this->reset_optional_record($this->optional_record_parts($this->function->field($target, $field)));
			} elseif ($kind === 'nullable_string') {
				$this->clear_direct_carrier($this->function->field($target, $field));
			} elseif ($nested?->managed_value) {
				$this->reset_record_members($this->function->field($target, $field));
			} elseif (isset($layout->root_exception_fields[$field])) {
				$this->function->define(scalar_opcode::error_assign, [$this->function->field($target, $field), $this->native_value_slot('exception')]);
			} elseif (($reset = inline_member_reset::tryFrom($kind)) !== null) {
				$this->reset_inline_member($target, $field, $reset);
			} elseif (field_lifetime::guarded($kind)) {
				$this->function->instructions[] = new lowered_field_lifetime($this->function->field($target, $field), physical_operation::retire);
			} elseif (isset(type_registry::NATIVE_STORAGE[$kind]) || $kind === 'sequence' || in_array($kind, lowered_layout::VECTOR_MEMBERS, true)) {
				// Reuse only backing whose default has been proved inert.
				$empty ??= $this->record_layout_slot($layout);
				$this->copy_field($layout, $field, $this->function->field($target, $field),
					$this->function->field($empty, $field), physical_operation::commit, move_strings: true);
			}
		}
	}

	/** Stage all potentially throwing work before retiring the destination. */
	private function write_optional_record(lowered_optional_record $slot, ast_expression $source, int $conversion /** uint16 */, bool $fresh = false): void
	{
		$source = $this->awaited_operand($source);
		$this->scoped(function () use ($slot, $source, $conversion, $fresh) {
			if (!$fresh && isset($this->projected_payloads[$slot->storage->type])) {
				// Finish the fallible construction first. Both relocations are disjoint and nonthrowing.
				$layout = $this->function->layouts[$slot->storage->type];
				$next = $this->saved_projected_carrier($layout);
				$this->initialize_optional_record($next, $source, $conversion);
				$old = $this->saved_projected_carrier($layout);
				$this->resume_projected_carrier($slot->storage, $old);
				$this->resume_projected_carrier($next, $slot->storage);
				return;
			}
			if ($source->completion() === return_behavior::no_continuation) {
				$this->write_selected_value($slot->storage, $source);
				return;
			}
			if ($conversion === value_conversion::identity
				&& ($source instanceof ast_selection_expression)) {
				if ($source instanceof ast_ternary_expression && $source->when_true === null && self::record_carrier($source->condition->type_def())) {
					$this->write_inline_record_elvis($slot, $source);
				} else {
					$this->write_conditional($source, fn(ast_expression $arm, int $convert) => $fresh
						? $this->initialize_optional_record($slot, $arm, $convert)
						: $this->write_optional_record($slot, $arm, $convert));
				}
				return;
			}
			if ($slot->error !== null && self::error_type($source->type_def()) === 'exception') {
				$error = $this->error_value($source, 'exception');
				$this->function->instructions[] = $this->function->layouts[$slot->storage->type]->checked_result_service !== null
					? new lowered_root_result_error(root_result_error_operation::validate, $error)
					: Native_Carrier_Recipes::validate_error($error);
				$this->reset_optional_record($slot);
				$this->function->define(scalar_opcode::error_assign, [$slot->error, $error]);
				return;
			}
			if ($conversion === value_conversion::sentinel_carrier) {
				if ($slot->storage->type === 'ir_bool_text') {
					$this->function->define(scalar_opcode::result_set_alternate, [$slot->storage, (int)($source->type_def()->state === 'true')]);
					return;
				}
				if (!$fresh && $slot->payload->type === 'mixed') $this->reset_optional_record($slot);
				$this->function->store($slot->alternate, $source->type_def()->state === 'true' ? 1 : 0);
				$this->function->store($slot->present, 0);
				return;
			}
			if ($conversion & value_conversion::RESULT_SUCCESS) {
				if ($slot->storage->type === 'ir_bool_text') {
					$stage = $this->materialize_string($source, $conversion & ~value_conversion::RESULT_SUCCESS);
					$this->publish_optional_record($slot, $stage);
					return;
				}
				$this->construct_success($slot, $source, $conversion & ~value_conversion::RESULT_SUCCESS);
				$this->function->store($slot->present, 1);
				return;
			}
			if ($conversion === value_conversion::empty_carrier) {
				$this->value($source);
				if (!$fresh) $this->reset_optional_record($slot);
				return;
			}
			if ($conversion === (value_conversion::WRAP | value_conversion::identity)) {
				if ($fresh && $slot->present !== null) {
					$this->construct_payload($slot->payload, $source, true);
					$this->function->store($slot->present, 1);
					return;
				}
				$stage = $this->record_layout_slot($this->function->layouts[$slot->payload->type]);
				$this->construct_payload($stage, $source, true);
				$this->publish_optional_record($slot, $stage);
				return;
			}
			if ($conversion !== value_conversion::identity) Scalar_Lowering::unsupported($source);
			$move = $source instanceof ast_ownership_expression && $source->operation === 'move';
			$from = $this->optional_record_operand($move ? $source->operand : $source);
			$this->copy_optional_record($slot, $from, $move || $source instanceof ast_call_expression, fresh: $fresh);
		});
	}

	/** During construction subobject guards own rollback. On success the carrier owns them. */
	private function construct_payload(scalar_place $target, ast_expression $source, bool $fresh): void
	{
		if (!$this->function->layouts[$target->type]->subobject_drops) {
			$this->initialize_record_value($target, $source, $fresh);
			return;
		}
		$this->scoped(fn() => $this->initialize_record_value($target, $source, $fresh),
			published_record: $target->aggregate ?? $target);
	}

	/** Construct only the selected alternative. The caller publishes success after completion. */
	private function construct_success(lowered_optional_record $slot, ast_expression $source, int $conversion /** uint16 */): void
	{
		$target = $slot->payload;
		$kind = $target->type;
		$layout = $this->function->layouts[$kind] ?? null;
		if (in_array($kind, ['shared', 'weak', 'unique'], true)) $this->assign_owner($target, $source, $conversion);
		elseif ($layout?->optional_payload !== null) $this->initialize_optional_record($this->optional_record_parts($target), $source, $conversion);
		elseif (lowered_layout::direct_carrier($kind)) $this->write_direct_carrier($target, $source, $conversion);
		elseif ($layout !== null) $this->construct_payload($target, $source, false);
		elseif ($kind === 'mixed') {
			$payload = $this->boxed_input(type_registry::resolve('mixed'), $source, $conversion);
			$this->function->define(scalar_opcode::box_assign, [$target, $payload]);
		}
		elseif ($kind === 'string') $this->function->instructions[] = new lowered_string_transfer(string_transfer::replace, $target, $this->string_operand($source, $conversion));
		else $this->function->store($target, $this->word_operand($kind === 'f64' ? type_float64::instance() : type_int64::instance(), $source, $conversion));
	}

	/** Copy or consume one live field through the ordinary value transfer operations. */
	private function transfer_success(scalar_place $target, lowered_optional_record $from, bool $consume, bool $fresh = false, bool $heap = false): void
	{
		if ($from->storage->type === 'ir_bool_text') {
			$this->function->define(scalar_opcode::result_copy_payload, [$target, $from->storage]);
			return;
		}
		if ($consume && in_array($target->type, ['shared', 'weak', 'unique'], true)) {
			$this->function->instructions[] = new lowered_owner_write($target, owner_opcode::take, $from->payload, null, false);
		} else {
			$this->copy_field($this->function->layouts[$from->storage->type], 'payload', $target, $from->payload,
				physical_operation::write($fresh, $consume), move_strings: $consume, heap: $heap);
		}
		if ($consume) {
			if ($from->payload->type === 'mixed') {
				$this->function->instructions[] = new lowered_record_reset(lowered_cleanup_local::owned_storage($from->payload));
			}
			$this->function->store($from->present, 0);
		}
	}

	/** Successful inline records are truthy, so a present left arm already selects its payload. */
	private function write_inline_record_elvis(lowered_optional_record $target, ast_ternary_expression $site): void
	{
		$source = $this->optional_record_operand($site->condition);
		$this->begin_flow();
		$this->short_selection($this->optional_record_presence($source), function () use ($target, $source) {
			if ($source === $target) return;
			$this->publish_optional_record($target, $this->stage_record($source->payload));
		}, fn() => $this->write_optional_record($target, $site->when_false, $site->false_conversion));
	}

	/** Copy the live payload before retiring the target, or consume an already staged value. */
	private function copy_optional_record(lowered_optional_record $slot, lowered_optional_record $from, bool $consume = false,
		bool $assign_payload = false, bool $fresh = false): void
	{
		if ($from === $slot) return;
		if ($fresh && ($payload = $this->projected_payloads[$slot->storage->type] ?? null)) {
			if ($consume) {
				$this->resume_projected_carrier($from->storage, $slot->storage);
				return;
			}
			$this->begin_flow();
			$this->short_selection($this->optional_record_presence($from), function () use ($slot, $from, $payload) {
				$owner = $this->copy_leaf($from->payload, $payload);
				$this->function->instructions[] = new lowered_owner_construct($slot->payload, $owner, $payload);
				if ($slot->present) $this->function->store($slot->present, 1);
			}, function () use ($slot, $from) {
				if ($slot->error) $this->function->define(scalar_opcode::error_assign, [$slot->error, $from->error]);
			});
			return;
		}
		if ($slot->present === null) {
			$this->function->define($consume ? scalar_opcode::collection_move_replace : scalar_opcode::error_assign,
				[$slot->storage, $from->storage]);
			return;
		}
		$this->begin_flow();
		$this->short_selection($this->optional_record_presence($from), function () use ($slot, $from, $consume, $assign_payload, $fresh) {
			if ($fresh || $slot->error !== null || $slot->alternate !== null) {
				$this->transfer_success($slot->payload, $from, $consume, $fresh);
				$this->function->store($slot->present, 1);
			} else {
				$this->publish_optional_record($slot, $consume ? $from->payload : $this->stage_record($from->payload), $assign_payload);
				if ($consume) $this->function->store($from->present, 0);
			}
		}, function () use ($slot, $from, $fresh) {
			if (!$fresh) $this->reset_optional_record($slot);
			if ($slot->error !== null) $this->function->define(scalar_opcode::error_assign, [$slot->error, $from->error]);
			if ($slot->alternate !== null) $this->function->store($slot->alternate, $this->function->load($from->alternate));
		});
	}

	/** Commit using nonthrowing field transfers. Staging owns no authored cleanup. */
	private function publish_optional_record(lowered_optional_record $slot, scalar_place $stage, bool $assign_payload = false): void
	{
		if ($slot->present === null) {
			$this->function->define(scalar_opcode::nullable_take, [$slot->storage, $stage]);
			return;
		}
		if (!$assign_payload) $this->reset_optional_record($slot);
		if ($slot->payload->type === 'shared') {
			$this->function->instructions[] = new lowered_owner_write($slot->payload, owner_opcode::take, $stage, null, false);
		} else $this->copy_record($slot->payload, $stage, physical_operation::commit, move_strings: true);
		if ($slot->error !== null) $this->function->define(scalar_opcode::error_assign, [$slot->error, $this->native_value_slot('exception')]);
		$this->function->store($slot->present, 1);
	}

	/** Extract a copy, or construct only the selected fallback for a local coalescing expression. */
	private function initialize_from_optional_record(scalar_place $target, ast_expression $source): bool
	{
		if (self::record_carrier($source->type_def()) && $source->type_def()->payload_type instanceof record_type_definition) {
			$this->scoped(function () use ($target, $source) {
				if ($source instanceof ast_call_expression && $source->type_def() instanceof aggregate_result_type_definition
					&& $source->type_def()->payload_type->supports_value_move() && !isset($this->staged_operands[spl_object_id($source)])) {
					$operand = $this->evaluate_carrier($source, outer: true);
					$this->require_aggregate_success($operand);
					$this->transfer_success($target, $operand->slot, true);
				} else $this->copy_record($target, $this->checked_record_payload($source));
			});
			return true;
		}
		if ($source instanceof ast_ternary_expression && $source->when_true === null) {
			$left = $source->condition;
			$right = $source->when_false;
		} elseif ($source instanceof ast_binary_expression && $source->operator === binary_operator::coalesce) {
			$left = $source->left;
			$right = $source->right;
		} else return false;
		if (!$left->type_def() instanceof nullable_record_type_definition) return false;
		$this->scoped(fn() => $this->coalesce_optional_record($target, $left, $right));
		return true;
	}

	/** Check presence while keeping the selected payload alive for the current use. */
	private function checked_record_payload(ast_expression $source): scalar_place
	{
		if (isset($this->staged_operands[spl_object_id($source)])) return $this->staged_operands[spl_object_id($source)];
		$operand = $this->evaluate_carrier($source, outer: true);
		$this->require_aggregate_success($operand);
		return $operand->slot->payload;
	}

	/** Check the outer state before exposing the inline payload. */
	private function require_aggregate_success(lowered_carrier_operand $operand): void
	{
		$this->function->define(scalar_opcode::carrier_checked, [$this->carrier_success($operand), 0]);
	}

	/** A staged operand has already passed any outer result check. Otherwise project at its read site. */
	private function selected_operand(ast_expression $source): ?scalar_place
	{
		return $this->staged_operands[spl_object_id($source)]
			?? ($source->checked_result !== null ? $this->checked_record_payload($source) : null);
	}

	/** Expose snapshots only while lowering the selected operation, including nested selections.
	 * @param scalar_place[] $slots */
	private function with_operands(array $slots, \Closure $operation): void
	{
		$outer = $this->staged_operands;
		$this->staged_operands = $slots + $outer;
		try {
			$operation();
		} finally {
			$this->staged_operands = $outer;
		}
	}

	/** Visit one active state. A condition sends both arms directly to their successors. */
	private function active_result(ast_expression $source, \Closure $success, \Closure $failure, bool $branches = false): void
	{
		$operand = $this->evaluate_carrier($source, outer: true);
		$slot = $operand->slot;
		$selected = $slot instanceof lowered_optional_record ? $slot->payload : $slot;
		$error = $slot instanceof lowered_optional_record ? $slot->error : null;
		$this->begin_flow();
		$this->short_selection($this->carrier_success($operand),
			fn() => $this->with_operands([spl_object_id($source) => $selected], fn() => $success($selected)),
			fn() => $failure($error ?? $this->sentinel_word($operand)), $branches);
	}

	/** A fresh output owns authored cleanup only after its first successful take. */
	private function take_record_output(ast_produced_binding $binding): scalar_place
	{
		$type = $binding->type_def();
		$slot = $this->record_slot($type);
		if (isset($this->declarations->destructors[$type->name]) || $this->function->layouts[$slot->type]->subobject_drops) {
			$present = $this->take_record_presence[spl_object_id($binding)] = $this->function->place();
			$this->function->store($present, 0);
			foreach ($this->payload_guards($slot, $type->name, $present) as $guard) {
				$this->function->instructions[] = $guard;
				++$this->next_guard;
			}
		}
		return $slot;
	}

	/** Keep a returned temporary alive through extraction, then release it at the expression boundary. */
	private function coalesce_optional_record(scalar_place $target, ast_expression $left, ast_expression $right): void
	{
		$operand = $this->evaluate_carrier($left);
		$this->begin_flow();
		$this->short_selection($this->carrier_success($operand),
			fn() => $this->copy_record($target, $operand->slot->payload),
			fn() => $this->initialize_record_value($target, $right));
	}
}
