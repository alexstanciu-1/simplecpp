<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Emit the installed record visitor using the verified scalar encoders.
 * Stage 3: use the same prepared field schema for concrete and applied records.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::PROVIDERS, Responsibility::CONSTRUCTION)]
#[MigrationPending('M15')]
trait Lowered_Json_Record_Encode
{
	/**
	 * Publish record visitor bodies and a checked root encoder that owns the output text.
	 * Stage 3: share field traversal for ordinary and applied encoder invocations.
	 */
	#[Migrated('M15')]
	#[Action('record_encoder')]
	#[Consumes(Contract::SEMANTIC_CALL)]
	#[Produces(Contract::PHYSICAL_CALL)]
	private function json_record_encoder(ast_call_expression $site, record_encode_function $binding, scalar_place $destination): scalar_instruction
	{
		$active = new lowered_layout('r_json_encoding_ancestors', ['owners'=>'sequence'], managed_value: true,
			sequence_elements: ['owners'=>new compact_buffer('shared')]);
		$this->function->layouts[$active->name] = $active;
		$encoders = $leaves = [];
		foreach ($binding->installed as $leaf) {
			$parameter = $leaf->parameters[0];
			$signature = Scalar_Lowering::library_signature($leaf);
			$key = match ($parameter) {
				type_bool::instance() => 'bool',
				type_int64::instance() => 'i64',
				type_float64::instance() => 'f64',
				default => $signature->parameter_types[0] ?? $parameter->name,
			};
			$encoders[$key] = $signature;
			$leaves[$parameter->name] = $key;
		}

		$visit = $this->structural_export($site->arguments[0], $destination, $binding->symbol, $binding->header, $binding->lists, $leaves);
		$prefix = 'Q_json_encode_' . bin2hex($this->function->signature->name) . '_' . count($this->function->closures) . '_';
		$entries = [];
		foreach ($visit->records as $name => $record) {
			$entries[$name] = new scalar_signature($prefix . count($entries), ['view', 'place', 'place', 'place'], null, false,
				[$name, 'string', $active->name, 'result_string'], internal_helper: true);
		}
		foreach ($entries as $name => $entry) {
			$worker = new self($this->signatures, $this->declarations, requirements: $this->requirements);
			$fn = $worker->function = new scalar_function($entry);
			$fn->layouts = $this->function->layouts;
			$input = new scalar_place('p0', $name);
			$text = new scalar_place('p1', 'string');
			$ancestors = new scalar_place('p2', $active->name);
			$result = new scalar_place('p3', 'result_string');
			$failed = $worker->label('json_write_failed');
			$worker->begin_flow();
			$worker->scoped(function () use ($worker, $input, $text, $ancestors, $result, $visit, $name, $entries, $encoders, $failed) {
				$worker->json_write_token($text, '{');
				$first = true;
				foreach ($visit->records[$name]->fields as $field => $shape) {
					$worker->json_write_token($text, ($first ? '' : ',') . '"' . $field . '":');
					$first = false;
					$worker->scoped(fn() => $worker->json_write_shape($shape, $worker->function->field($input, $field),
						$text, $ancestors, $result, $entries, $encoders, $failed));
				}
				$worker->json_write_token($text, '}');
				$worker->route_return(scalar_return::integer, 1);
			});
			$fn->instructions[] = $failed;
			$fn->return_kind = scalar_return::integer;
			$fn->return_value = 0;
			$fn->instructions = (new Cleanup_Planner())->body($fn->instructions);
			$this->function->closures[] = $fn;
		}

		$entry = new scalar_signature($prefix . 'root', ['view'], null, false, [$visit->shape->storage], 'result_string', internal_helper: true);
		$worker = new self($this->signatures, $this->declarations, requirements: $this->requirements);
		$fn = $worker->function = new scalar_function($entry);
		$fn->layouts = $this->function->layouts;
		$worker->begin_flow();
		$worker->scoped(function () use ($worker, $fn, $visit, $entries, $encoders, $active) {
			$result = $worker->native_value_slot('result_string');
			$done = $worker->label('json_write_done');
			$worker->scoped(function () use ($worker, $visit, $entries, $encoders, $active, $result, $done) {
				$source = new scalar_place('p0', $visit->shape->storage);
				$text = $worker->string_literal_slot('');
				$ancestors = $worker->record_layout_slot($active);
				$worker->json_write_shape($visit->shape, $source, $text, $ancestors, $result, $entries, $encoders, $done);
				$worker->function->define(scalar_opcode::result_success, [$result, $text, 1]);
			});
			$fn->instructions[] = $done;
			$worker->route_return(scalar_return::result, $result);
		});
		$fn->return_kind = scalar_return::unreachable;
		$fn->instructions = (new Cleanup_Planner())->body($fn->instructions);
		$this->function->closures[] = $fn;
		$this->function->signatures[$entry->name] = $entry;
		return new scalar_instruction(scalar_opcode::call, $destination->name, [$visit->source], $entry);
	}

	private function json_write_token(scalar_place $text, string $token): void
	{
		$this->scoped(function () use ($text, $token) {
			$bytes = $this->string_literal_slot($token);
			$this->function->instructions[] = new lowered_string_transfer(string_transfer::append, $text, $bytes);
		});
	}

	/**
	 * Emit the value selected by the prepared shape, recursing through owned records and collections.
	 * @param scalar_signature[] $entries Record visitors by lowered layout name.
	 * @param scalar_signature[] $encoders Leaf encoders by lowered storage name.
	 */
	private function json_write_shape(lowered_structural_shape $shape, scalar_place $source, scalar_place $text,
		scalar_place $ancestors, scalar_place $result, array $entries, array $encoders, lowered_label $failed): void
	{
		switch ($shape->shape) {
			case encoding_shape::owner:
				$present = $this->function->define(scalar_opcode::owner_present, [$source]);
				$this->short_selection($present, function () use ($shape, $source, $text, $ancestors, $result, $entries, $failed) {
					$active = $this->function->field($ancestors, 'owners');
					$count = $this->json_enter_owner($source, $active, $result, $failed);
					$layout = $this->function->layouts[$shape->record];
					$payload = $this->function->require_owner($source, $layout);
					$this->json_write_record($entries[$shape->record], $payload, $text, $ancestors, $result, $failed);
					$this->function->instructions[] = new collection_leaf('truncate', $active, $count, buffer: 'buffer_shared');
				}, fn() => $this->json_write_token($text, 'null'));
				return;
			case encoding_shape::record:
				$this->json_write_record($entries[$shape->record], $source, $text, $ancestors, $result, $failed);
				return;
			case encoding_shape::sequence:
				$this->json_write_vector($shape, $source, $text, $ancestors, $result, $entries, $encoders, $failed);
				return;
			case encoding_shape::null_value:
				$this->json_write_token($text, 'null');
				return;
			default:
				$signature = $encoders[$shape->storage] ?? throw new \LogicException("Unprepared installed JSON encoder for $shape->storage");
				$argument = $signature->inputs[0] === 'value' ? $this->function->load($source) : $source;
				$part = $this->native_value_slot('result_string');
				$this->function->define(scalar_opcode::call, [$argument], $signature, $part);
				$present = $this->function->define(scalar_opcode::result_present, [$part]);
				$this->short_selection($present, null, function () use ($part, $result, $failed) {
					$this->function->define(scalar_opcode::collection_move_replace, [$result, $part]);
					$this->jump($failed);
				});
				$payload = new scalar_place($this->function->define(scalar_opcode::result_payload, [$part, 1]), 'string');
				$this->function->instructions[] = new lowered_string_transfer(string_transfer::append, $text, $payload);
		}
	}

	private function json_write_record(scalar_signature $entry, scalar_place $source, scalar_place $text,
		scalar_place $ancestors, scalar_place $result, lowered_label $failed): void
	{
		$written = $this->function->define(scalar_opcode::call, [$source, $text, $ancestors, $result], $entry);
		$this->short_selection($written, null, fn() => $this->jump($failed));
	}

	/** Reject owner cycles and return the ancestor count to restore after the nested visit. */
	private function json_enter_owner(scalar_place $owner, scalar_place $active, scalar_place $result, lowered_label $failed): string
	{
		$layout = 'buffer_shared';
		$size = $this->function->place();
		$this->function->instructions[] = new collection_leaf('count', $active, output: $size, buffer: $layout);
		$count = $this->function->load($size);
		$position = $this->function->place();
		$this->function->store($position, 0);
		$test = $this->label('json_owner_test');
		$compare = $this->label('json_owner_compare');
		$cycle = $this->label('json_owner_cycle');
		$advance = $this->label('json_owner_advance');
		$enter = $this->label('json_owner_enter');
		$this->function->instructions[] = $test;
		$index = $this->function->load($position);
		$this->function->instructions[] = new lowered_branch('slt', $index, $count, $compare, $enter);
		$this->function->instructions[] = $compare;
		$ancestor = $this->function->temporary_place('shared');
		$this->function->instructions[] = new collection_leaf('slot', $active, $index, slot: $ancestor, buffer: $layout);
		$same = $this->function->define(scalar_opcode::owner_same, [$ancestor, $owner]);
		$this->function->instructions[] = new lowered_branch('ne', $same, 0, $cycle, $advance);
		$this->function->instructions[] = $advance;
		$this->function->store($position, $this->function->define(scalar_opcode::add, [$index, 1]));
		$this->jump($test);
		$this->function->instructions[] = $cycle;
		$this->scoped(function () use ($result, $failed) {
			$error = $this->native_value_slot('exception');
			$message = $this->string_literal_slot('json_encode: circular record reference');
			$file = $this->string_literal_slot('');
			$this->function->define(scalar_opcode::error_make, [$error, $message, $file, 0]);
			$this->function->define(scalar_opcode::result_failure, [$result, $error]);
			$this->jump($failed);
		});
		$this->function->instructions[] = $enter;
		$this->reserve_json_record_item($active, $layout);
		$this->function->instructions[] = new collection_leaf('append', $active, input: $owner, buffer: $layout);
		return $count;
	}

	/**
	 * Traverse the vector in order and encode each element using the prepared shape.
	 * @param scalar_signature[] $entries Record visitors by lowered layout name.
	 * @param scalar_signature[] $encoders Leaf encoders by lowered storage name.
	 */
	private function json_write_vector(lowered_structural_shape $shape, scalar_place $source, scalar_place $text,
		scalar_place $ancestors, scalar_place $result, array $entries, array $encoders, lowered_label $failed): void
	{
		$this->json_write_token($text, '[');
		$storage = $shape->projection === null ? $source : $this->function->field($source, $shape->projection);
		$layout = $storage->buffer === null ? null : 'buffer_' . $storage->buffer;
		$length = $this->function->place();
		$this->function->instructions[] = new collection_leaf('count', $storage, output: $length, buffer: $layout);
		$count = $this->function->load($length);
		$position = $this->function->place();
		$this->function->store($position, 0);
		$test = $this->label('json_vector_test');
		$write = $this->label('json_vector_write');
		$done = $this->label('json_vector_done');
		$this->function->instructions[] = $test;
		$index = $this->function->load($position);
		$this->function->instructions[] = new lowered_branch('slt', $index, $count, $write, $done);
		$this->function->instructions[] = $write;
		$this->short_selection($index, fn() => $this->json_write_token($text, ','), fn() => null);
		$element = $shape->element;
		$item = $this->function->temporary_place($element->storage === 'bool' ? 'u8' : $element->storage);
		$this->function->instructions[] = new collection_leaf('slot', $storage, $index, slot: $item, buffer: $layout);
		$this->scoped(fn() => $this->json_write_shape($element, $item, $text, $ancestors, $result, $entries, $encoders, $failed));
		$this->function->store($position, $this->function->define(scalar_opcode::add, [$index, 1]));
		$this->jump($test);
		$this->function->instructions[] = $done;
		$this->json_write_token($text, ']');
	}
}
