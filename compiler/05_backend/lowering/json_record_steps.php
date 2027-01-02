<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Complete typed child values between checked reader steps.
 * Stage 3: use the same prepared field schema for concrete and applied records.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::PROVIDERS, Responsibility::CONSTRUCTION)]
#[MigrationPending('M15')]
trait Lowered_Json_Record_Steps
{
	/** Lower checked reader steps and build typed entry points for the reachable record schemas. */
	private function decode_json_record_steps(ast_call_expression $source, record_decode_function $binding, scalar_place $result): void
	{
		$types = [$binding->target->default_type()->name => $binding->target->default_type()];
		$schemas = [];
		foreach ($binding->schemas as $type) {
			$schemas[$type->name] = Record_Decode_Publication::publish($type, $this->declarations,
				stage_inputs: $type->declaration->kind === record_kind::class_type, source_json: true,
				lists: $binding->lists, contract: $binding->contract, immediate: true);
			foreach ($type->declaration->data_constructor->parameters as $parameter) {
				$input = $parameter->storage_type();
				$element = ($binding->lists[$input->name] ?? null)?->element ?? $input;
				if ($element instanceof shared_record_type_definition) $element = $element->payload->required;
				if ($element instanceof record_type_definition || $element instanceof shared_record_type_definition) {
					$types[$element->name] = $element;
				}
			}
		}

		$steps = $binding->record_steps;
		$reader_type = $steps['open']->return_type_def()->payload_type;
		$reader_layout = $this->declarations->layout($reader_type, $this->function, true);
		$prefix = 'Q_json_steps_' . bin2hex($this->function->signature->name) . '_' . count($this->function->closures) . '_';
		$builders = [];
		foreach ($types as $name => $type) {
			$layout = $this->optional_record_layout(aggregate_result_type_definition::of('result', $type), $source);
			$builders[$name] = new scalar_signature($prefix . count($builders), ['view', 'place'], null, true,
				[$reader_layout->name, $layout->name], internal_helper: true);
		}

		foreach ($types as $name => $type) {
			$entry = $builders[$name];
			$worker = new self($this->signatures, $this->declarations, requirements: $this->requirements);
			$fn = $worker->function = new scalar_function($entry);
			$fn->layouts = $this->function->layouts;
			$reader = new scalar_place('p0', $reader_layout->name);
			$destination = $worker->optional_record_parts(new scalar_place('p1', $entry->parameter_types[1]));
			$worker->begin_flow();
			$exit = $worker->label('json_record_exit');
			$worker->scoped(fn() => $worker->read_json_record_steps($source, $binding, $schemas, $builders, $type, $reader, $destination, $exit));
			$fn->instructions[] = $exit;
			$fn->instructions = (new Cleanup_Planner())->body($fn->instructions);
			$fn->return_kind = scalar_return::absent;
			$this->function->closures[] = $fn;
		}

		$this->begin_flow();
		$exit = $this->label('json_decode_exit');
		$this->scoped(function () use ($source, $binding, $result, $steps, $builders, $exit) {
			$slot = $this->optional_record_parts($result);
			$reader = $binding->cursor ? $this->record_source($source->arguments[0])
				: $this->json_record_step($source, $steps['open'], [$this->string_operand($source->arguments[0], $source->conversion(0))],
					$slot->error, $exit);
			$this->function->define(scalar_opcode::call, [$reader, $result], $builders[$binding->target->default_type()->name]);
		});
		$this->function->instructions[] = $exit;
	}

	/**
	 * Input slots remain live in declaration order until publication or failure.
	 * @param lowered_record_decoder[] $schemas Reader fields by record type name.
	 * @param scalar_signature[] $builders Typed builders by delivery type name.
	 */
	private function read_json_record_steps(ast_call_expression $source, record_decode_function $binding, array $schemas,
		array $builders, type_definition $delivery, scalar_place $reader, lowered_optional_record $destination, lowered_label $exit): void
	{
		$type = $delivery instanceof shared_record_type_definition ? $delivery->payload : $delivery;
		$steps = $binding->record_steps;
		$error = $destination->error;
		$schema = $schemas[$type->name];
		$document = $this->json_record_step($source, $steps['begin'], [$reader], $error, $exit);
		$names = $this->json_schema_vector($steps['next']->parameters[1], array_column($schema->fields, 'name'));
		$values = $seen = $inputs = [];
		foreach (array_values($type->declaration->data_constructor->parameters) as $index => $parameter) {
			$field = $schema->fields[$index];
			$input = $inputs[$index] = $parameter->storage_type();
			$values[$field->name] = match (true) {
				$field->sequence => $this->record_slot($input),
				$input instanceof shared_record_type_definition => $this->empty_shared_slot(),
				$input instanceof record_type_definition && ($input->storage_facts() & Value_Storage::AUTHORED_DROP_MASK)
					=> $this->optional_record_storage(aggregate_result_type_definition::of('result', $input), $source),
				$field->reader === null => $this->record_slot($input),
				$field->reader === 'read_string' => $this->string_literal_slot($field->default ?? ''),
				default => $this->function->place(),
			};
			if (!$field->sequence && $field->reader !== null && $field->reader !== 'read_string') {
				$this->function->store($values[$field->name], (int)($field->default ?? 0));
			}
			if ($field->required || $field->sequence_default !== null || (!$field->sequence && $field->reader === null && $input instanceof record_type_definition)) {
				$seen[$index] = $this->function->place();
				$this->function->store($seen[$index], 0);
			}
		}

		$advance = $this->label('json_record_next');
		$field_index = $this->function->place();
		$this->function->instructions[] = $advance;
		$this->scoped(function () use ($source, $steps, $reader, $names, $document, $error, $exit, $field_index) {
			$index = $this->json_record_step($source, $steps['next'], [$reader, $names, $document], $error, $exit);
			$this->function->store($field_index, $index);
		});
		$index = $this->function->load($field_index);
		foreach ($schema->fields as $ordinal => $field) {
			$read = $this->label('json_record_field');
			$other = $this->label('json_record_test');
			$this->function->instructions[] = new lowered_branch('eq', $index, $ordinal, $read, $other);
			$this->function->instructions[] = $read;
			$input = $inputs[$ordinal];
			$place = $values[$field->name];
			$this->scoped(fn() => $this->read_json_record_field($source, $binding, $builders, $reader, $field, $input, $place, $error, $exit));
			if (isset($seen[$ordinal])) $this->function->store($seen[$ordinal], 1);
			$this->jump($advance);
			$this->function->instructions[] = $other;
		}
		foreach ($seen as $ordinal => $test) {
			$field = $schema->fields[$ordinal];
			$this->short_selection($this->function->load($test), null, function () use ($source, $steps, $reader, $field, $inputs, $ordinal, $values, $error, $exit) {
				if ($field->sequence_default !== null) {
					$this->initialize_record_value($values[$field->name], $field->sequence_default);
				} elseif (!$field->required) {
					$slot = $values[$field->name];
					$this->initialize_fields($slot instanceof lowered_optional_record ? $slot->payload : $slot, $inputs[$ordinal], []);
					if ($slot instanceof lowered_optional_record) $this->function->store($slot->present, 1);
				} else {
					$message = $this->string_literal_slot('missing required field: ' . $field->name);
					$this->json_record_step($source, $steps['reject'], [$reader, $message], $error, $exit);
				}
			});
		}
		foreach ($schema->fields as $field) {
			if (!$field->sequence && in_array($field->reader, ['read_integer', 'read_boolean'], true)) {
				$values[$field->name] = $this->function->load($values[$field->name]);
			}
		}
		if ($delivery instanceof shared_record_type_definition) {
			$record = $this->initialize_decoded_owner($type, fn(scalar_place $receiver) => $this->initialize_fields($receiver, $type, $values, heap: true));
		} else {
			$record = $this->record_slot($type);
			$this->initialize_fields($record, $type, $values);
		}
		$this->publish_optional_record($destination, $record);
	}

	/**
	 * Read the selected field and publish its scalar, child or sequence value.
	 * @param scalar_signature[] $builders Typed builders by delivery type name.
	 */
	private function read_json_record_field(ast_call_expression $source, record_decode_function $binding, array $builders,
		scalar_place $reader, lowered_decode_field $field, type_definition $input, scalar_place|lowered_optional_record $place, scalar_place $error,
		lowered_label $exit): void
	{
		$steps = $binding->record_steps;
		if ($field->sequence) {
			$this->json_record_step($source, $steps['begin_array'], [$reader], $error, $exit);
			[$storage, $buffer] = $this->json_vector_items($place, $input);
			$layout = $this->buffer_layout($buffer->element_type);
			$element = $buffer->element_type;
			$advance = $this->label('json_array_next');
			$read = $this->label('json_array_item');
			$done = $this->label('json_array_complete');
			$present = $this->function->place();
			$this->function->instructions[] = $advance;
			$this->scoped(function () use ($source, $steps, $reader, $error, $exit, $present) {
				$this->function->store($present, $this->json_record_step($source, $steps['next_element'], [$reader], $error, $exit));
			});
			$this->function->instructions[] = new lowered_branch('ne', $this->function->load($present), 0, $read, $done);
			$this->function->instructions[] = $read;
			$this->scoped(function () use ($source, $steps, $builders, $reader, $field, $element, $error, $exit, $storage, $layout) {
				$completed = null;
				if ($field->reader === null) {
					$slot = match (true) {
						$element instanceof shared_record_type_definition => $this->empty_shared_slot(),
						($element->storage_facts() & Value_Storage::AUTHORED_DROP_MASK) !== 0
							=> $this->optional_record_storage(aggregate_result_type_definition::of('result', $element), $source),
						default => $this->record_slot($element),
					};
					$this->read_json_child($source, $builders, $reader, $element, $slot, $error, $exit);
					if ($slot instanceof lowered_optional_record) $completed = $slot;
					$item = $completed?->payload ?? $slot;
				} else {
					$item = $this->json_record_step($source, $steps[$field->reader], [$reader], $error, $exit);
					if (is_string($item)) {
						$word = $this->function->place();
						$this->function->store($word, $item);
						$item = $word;
					}
				}
				$this->reserve_json_record_item($storage, $layout);
				$this->function->instructions[] = new collection_leaf('append', $storage, input: $item, buffer: $layout);
				// Publication transfers the authored lifetime. The staging guard still releases its backing members.
				if ($completed !== null) $this->function->store($completed->present, 0);
			});
			$this->jump($advance);
			$this->function->instructions[] = $done;
		} elseif ($field->reader === null) {
			$read = fn() => $this->read_json_child($source, $builders, $reader, $input, $place, $error, $exit);
			if ($field->nullable_owner) {
				$null = $this->json_record_step($source, $steps['take_null'], [$reader], $error, $exit);
				$this->short_selection($null, null, $read);
			} else $read();
		} else {
			$value = $this->json_record_step($source, $steps[$field->reader], [$reader], $error, $exit);
			if ($field->reader === 'read_string') $this->function->instructions[] = new lowered_string_transfer(string_transfer::move, $place, $value);
			else $this->function->store($place, $value);
		}
	}

	/** Grow checked vector storage only when the next decoded element needs space. */
	private function reserve_json_record_item(scalar_place $storage, string $layout): void
	{
		$count = $this->function->place();
		$capacity = $this->function->place();
		$this->function->instructions[] = new collection_leaf('count', $storage, output: $count, buffer: $layout);
		$this->function->instructions[] = new collection_leaf('capacity', $storage, output: $capacity, buffer: $layout);
		$cap = $this->function->load($capacity);
		$grow = $this->label('json_array_grow');
		$bounded = $this->label('json_array_grow_bounded');
		$saturate = $this->label('json_array_grow_saturated');
		$ready = $this->label('json_array_ready');
		$this->function->instructions[] = new lowered_branch('eq', $this->function->load($count), $cap, $grow, $ready);
		$this->function->instructions[] = $grow;
		$twice = $this->function->define(scalar_opcode::add, [$cap, $cap]);
		$next = $this->function->define(scalar_opcode::add, [$twice, 1]);
		$this->function->instructions[] = new lowered_branch('ule', $next, 4294967295, $bounded, $saturate);
		$this->function->instructions[] = $bounded;
		$this->function->instructions[] = new collection_leaf('reserve', $storage, $next, buffer: $layout);
		$this->jump($ready);
		$this->function->instructions[] = $saturate;
		$this->function->instructions[] = new collection_leaf('reserve', $storage, 4294967295, buffer: $layout);
		$this->jump($ready);
		$this->function->instructions[] = $ready;
		$this->function->instructions[] = new collection_leaf('buffer_spare', $storage, buffer: $layout);
	}

	/**
	 * Use a typed builder and deliver the child only after it succeeds.
	 * @param scalar_signature[] $builders Typed builders by delivery type name.
	 */
	private function read_json_child(ast_call_expression $source, array $builders, scalar_place $reader, type_definition $input,
		scalar_place|lowered_optional_record $place, scalar_place $error, lowered_label $exit): void
	{
		$payload = $input instanceof shared_record_type_definition ? $input->payload->required : $input;
		$result = $place instanceof lowered_optional_record ? $place
			: $this->optional_record_storage(aggregate_result_type_definition::of('result', $payload), $source);
		$this->function->define(scalar_opcode::call, [$reader, $result->storage], $builders[$payload->name]);
		$this->short_selection($this->optional_record_presence($result), null, function () use ($error, $result, $exit) {
			$this->function->define(scalar_opcode::error_assign, [$error, $result->error]);
			$this->jump($exit);
		});
		if ($place === $result) return;
		if ($input instanceof shared_record_type_definition) {
			$this->function->instructions[] = new lowered_owner_write($place, owner_opcode::take, $result->payload, null, false);
		} else $this->copy_record($place, $result->payload, physical_operation::commit, move_strings: true);
	}

	/**
	 * Preserve the archive's error and leave through the current typed cleanup region.
	 * @param (scalar_place|int|string)[] $arguments Prepared operands in archive parameter order.
	 */
	private function json_record_step(ast_call_expression $source, library_function $step, array $arguments,
		scalar_place $error, lowered_label $exit): scalar_place|string
	{
		$signature = Scalar_Lowering::library_signature($step);
		$type = $step->return_type_def();
		$slot = $type instanceof aggregate_result_type_definition ? $this->optional_record_storage($type, $source) : null;
		$storage = $slot?->storage ?? $this->native_value_slot($signature->output);
		$this->function->define(scalar_opcode::call, $arguments, $signature, $storage);
		$present = $slot ? $this->optional_record_presence($slot) : $this->function->define(scalar_opcode::result_present, [$storage]);
		$this->short_selection($present, null, function () use ($error, $slot, $storage, $exit) {
			if ($slot) $this->function->define(scalar_opcode::error_assign, [$error, $slot->error]);
			else $this->function->define(scalar_opcode::result_error, [$error, $storage]);
			$this->jump($exit);
		});
		if ($slot) return $slot->payload;
		$payload = $this->function->define(scalar_opcode::result_payload, [$storage, 1]);
		return $signature->output === 'result_string' ? new scalar_place($payload, 'string') : $payload;
	}
}
