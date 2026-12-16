<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Storage for an optional value. The payload is live only while present is set. */
final class lowered_optional_record
{
	public private(set) scalar_place $storage;
	public private(set) scalar_place $payload;
	public private(set) scalar_place $present;
	public private(set) ?lowered_cleanup_local $cleanup;
	public private(set) ?scalar_place $error;
	public private(set) ?scalar_place $alternate;

	/** Bind one success slot and the protocol-specific alternative if present. */
	public function __construct(scalar_place $storage, scalar_place $payload, scalar_place $present,
		?lowered_cleanup_local $cleanup, ?scalar_place $error = null, ?scalar_place $alternate = null)
	{
		$this->storage = $storage;
		$this->payload = $payload;
		$this->present = $present;
		$this->cleanup = $cleanup;
		$this->error = $error;
		$this->alternate = $alternate;
	}
}

/** Lower optional values using the existing record copy and cleanup operations. */
trait Lowered_Optional_Records
{
	private ?lowered_layout $optional_record_result = null;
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
	private function initialize_optional_record(lowered_optional_record $slot, ast_expression $source, int $conversion /** uint16 */): void
	{
		if ($source->checked_result === null && $source instanceof ast_call_expression && self::record_carrier($source->type_def())
			&& $conversion === value_conversion::identity) {
			$this->scoped(fn() => $this->call_optional_record($source, $slot->storage));
		} elseif ($conversion !== value_conversion::empty_carrier || !$source instanceof ast_keyword_expression) {
			$this->write_optional_record($slot, $source, $conversion);
		}
	}

	/** Resolve the concrete payload in both defining and calling units. */
	private function optional_record_layout(nullable_record_type_definition|aggregate_result_type_definition $optional, ast_node $site): lowered_layout
	{
		if ($this->function->signature->async) Scalar_Lowering::unsupported($site);
		$payload = $optional->payload_type;
		if ($payload instanceof nullable_record_type_definition) $this->optional_record_layout($payload, $site);
		if ($payload instanceof record_type_definition) {
			$this->declarations->layout($payload, $this->function, true);
			if (($drop = $this->declarations->destructors[$payload->name] ?? null) !== null) {
				$this->function->destructors[$drop->record] = $drop;
			}
		}
		$layout = $this->declarations->collect_optional_record_layout($optional, $this->function->layouts, $site);
		return $layout;
	}

	/** Initialize storage and arm cleanup before a callee can publish a result. */
	private function optional_record_storage(nullable_record_type_definition|aggregate_result_type_definition $type, ast_node $site): lowered_optional_record
	{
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
		$this->function->store($slot->present, 0);
		if ($slot->alternate !== null) $this->function->store($slot->alternate, 0);
		if ($slot->cleanup !== null) {
			$this->function->instructions[] = $slot->cleanup;
			++$this->next_guard;
		}
	}

	/** Resolve the presence flag and authored reset operation for any initialized storage. */
	private function optional_record_parts(scalar_place $storage): lowered_optional_record
	{
		$present = $this->function->field($storage, 'present');
		$payload = $this->function->field($storage, 'payload');
		$source = $this->function->layouts[$storage->type]->optional_payload;
		$drop = $source === null ? null : ($this->declarations->destructors[$source] ?? null);
		$cleanup = null;
		if ($drop !== null) {
			$this->function->destructors[$drop->record] = $drop;
			$cleanup = new lowered_cleanup_local($drop, $payload, present: $present);
		}
		$error = isset($this->function->layouts[$storage->type]->fields['error']) ? $this->function->field($storage, 'error') : null;
		$alternate = isset($this->function->layouts[$storage->type]->fields['alternate']) ? $this->function->field($storage, 'alternate') : null;
		return new lowered_optional_record($storage, $payload, $present, $cleanup, $error, $alternate);
	}

	/** Bind the private caller snapshot. Explicit writes can reset it, but scope exit belongs to the caller. */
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
		if (!$outer && $source->checked_result !== null) return $this->optional_record_parts($this->checked_record_payload($source));
		$storage = $source->checked_result ?? $source->type_def();
		if ($source instanceof ast_index_expression && $source->type_def() instanceof nullable_record_type_definition) {
			$type = $source->receiver->type_def();
			if ($type instanceof vector_type_definition) return $this->optional_record_parts($this->sequence_source($source));
			if ($type instanceof hash_type_definition) {
				$result = $this->optional_record_storage($storage, $source);
				$this->hash_read_into($source, $result->storage);
				return $result;
			}
		}
		if ($source instanceof ast_call_expression && self::record_carrier($storage)) {
			$result = $this->optional_record_storage($storage, $source);
			$this->call_optional_record($source, $result->storage);
			return $result;
		}
		if (($source instanceof ast_ternary_expression || $source instanceof ast_match_expression)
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
		if (($binding = $source->runtime_binding()) instanceof record_decode_function && $binding->name() === 'json_decode_as') {
			$this->decode_json_record($source, $binding, $result);
			return;
		}
		if (!$source->has_direct_signature() || !$source->implementation() instanceof ast_function_declaration) {
			Scalar_Lowering::unsupported($source);
		}
		$this->call($source, $result);
	}

	/** Lower the prepared schema and publish only a completed decoder result. */
	private function decode_json_record(ast_call_expression $source, record_decode_function $binding, scalar_place $result): void
	{
		$schemas = $drops = $owned_children = $owner_inputs = $inline_inputs = $factories = [];
		if ($binding->target->declaration->kind === record_kind::structure) $inline_inputs[$binding->target->name] = true;
		foreach ($binding->schemas as $type) {
			foreach ($type->declaration->data_constructor->parameters as $field) {
				$input = $field->storage_type();
				if ($input instanceof shared_record_type_definition) {
					$owned_children[$input->payload->name] = true;
					$owner_inputs[$type->name] = true;
				} else {
					$leaf = $input instanceof native_sequence_type ? $input->write_type() : $input;
					if ($leaf instanceof record_type_definition) $inline_inputs[$leaf->name] = true;
				}
			}
		}
		$root = null;
		foreach ($binding->schemas as $type) {
			$stage = isset($owned_children[$type->name]) || ($type->declaration->kind === record_kind::class_type
				&& ($type->base() !== null || isset($owner_inputs[$type->name])));
			$schema = Record_Decode_Publication::publish($type, $this->declarations, $stage, source_json: true);
			$schemas[$schema->layout->name] = $schema;
			if (isset($owned_children[$type->name])) {
				$factories[$schema->layout->name] = $this->decoded_owner_factory($type, $schema);
			}
			if ($stage && isset($inline_inputs[$type->name])) {
				// An inline use needs the actual struct layout as well as the factory's inputs.
				$stage = false;
				$schema = Record_Decode_Publication::publish($type, $this->declarations, source_json: true);
				$schemas[$schema->layout->name] = $schema;
			}
			if ($type === $binding->target) $root = $schema;
			if (!$stage && ($drop = $this->declarations->destructors[$type->name] ?? null) !== null) {
				$drops[$schema->layout->name] = $drop;
			}
		}
		$slot = $this->optional_record_parts($result);
		$text = $this->string_operand($source->arguments[0], $source->conversion(0));
		if ($slot->payload->type === 'shared') {
			$this->decode_json_owner($binding, $slot, $text, $root ?? Scalar_Lowering::unsupported($source), $schemas, $drops, $factories);
			return;
		}
		$this->function->instructions[] = new lowered_json_record_decode($slot->payload->type, $schemas, $drops,
			$text, $slot->payload, $slot->present, $slot->error, $factories);
	}

	/** @param array<string,lowered_record_decoder> $schemas @param array<string,lowered_destructor> $drops @param array<string,scalar_signature> $factories */
	private function decode_json_owner(record_decode_function $binding, lowered_optional_record $slot, scalar_place $text,
		lowered_record_decoder $schema, array $schemas, array $drops, array $factories): void
	{
		$type = $binding->target;
		$this->function->layouts += $schema->layouts;
		$stage = $this->record_layout_slot($schema->layout);
		$decoded = $this->function->place();
		$this->function->store($decoded, 0);
		$this->function->instructions[] = new lowered_json_record_decode($stage->type, $schemas, $drops,
			$text, $stage, $decoded, $slot->error, $factories);
		$this->begin_flow();
		$commit = $this->label('decode_owner');
		$done = $this->label('decode_done');
		$this->function->instructions[] = new lowered_branch('ne', $this->function->load($decoded), 0, $commit, $done);
		$this->function->instructions[] = $commit;
		$this->scoped(function () use ($slot, $stage, $type, $schema) {
			$this->publish_optional_record($slot, $this->construct_decoded_owner($type, $schema, $stage));
		});
		$this->jump($done);
		$this->function->instructions[] = $done;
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
		$layout = $this->declarations->layout($type, $this->function, true);
		$this->register_owned_layout($layout);
		$owner = $this->function->place('shared');
		$this->function->instructions[] = new lowered_owner_write($owner, owner_opcode::allocate, null, null, true,
			allocated_type: $this->allocated_type($type), default_layout: $layout);
		$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::shared, $owner);
		++$this->next_guard;
		$receiver = $this->function->require_owner($owner, $layout);
		if ($stage->type === $layout->name) {
			$this->copy_record($receiver, $stage, move_strings: true, move_collections: true, heap: true);
		} else {
			$this->initialize_fields($receiver, $type, $this->decoded_constructor_inputs($stage, $schema), heap: true);
		}
		if (($drop = $this->declarations->destructors[$type->name] ?? null) !== null) {
			$this->function->destructors[$drop->record] = $drop;
			$this->function->instructions[] = new lowered_owner_constructed($owner, $drop);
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
		if (($frame = end($this->finalizers)) !== false) {
			$this->initialize_optional_record($this->optional_record_parts($frame->saved), $statement->value, $statement->conversion());
			return;
		}
		if ($statement->conversion() === value_conversion::empty_carrier && $statement->value instanceof ast_keyword_expression) return;
		$result = new scalar_place('result', $this->optional_record_result->name);
		if ($statement->value instanceof ast_call_expression && $statement->conversion() === value_conversion::identity) {
			$this->call_optional_record($statement->value, $result);
			return;
		}
		$this->write_optional_record($this->optional_record_parts($result), $statement->value, $statement->conversion());
	}

	/** Transfer the saved value into an empty slot after successful finalization. */
	private function resume_optional_record(scalar_place $saved): void
	{
		$outer = end($this->finalizers);
		$result = $outer ? $outer->saved : new scalar_place('result', $this->optional_record_result->name);
		$from = $this->optional_record_parts($saved);
		$target = $this->optional_record_parts($result);
		if ($target->error !== null) $this->function->define(scalar_opcode::error_assign, [$target->error, $from->error]);
		if ($target->alternate !== null) $this->function->store($target->alternate, $this->function->load($from->alternate));
		$transfer = $this->label('optional_return_present');
		$done = $this->label('optional_return_ready');
		$this->function->instructions[] = new lowered_branch('ne', $this->function->load($from->present), 0, $transfer, $done);
		$this->function->instructions[] = $transfer;
		$this->scoped(function () use ($from, $target) {
			$this->transfer_success($target->payload, $from, true);
			$this->function->store($target->present, 1);
		});
		$this->function->instructions[] = $done;
	}

	/** Clear an old value after evaluating its replacement, or handle assignment of null. */
	private function retire_optional_record(lowered_optional_record $slot): void
	{
		if ($slot->cleanup === null) $this->function->store($slot->present, 0);
		else $this->function->instructions[] = new lowered_optional_record_reset($slot->cleanup);
	}

	/** Reset releases owned payload members without constructing a new source value. */
	private function reset_optional_record(lowered_optional_record $slot): void
	{
		if ($slot->error !== null || $slot->alternate !== null) {
			$this->retire_optional_record($slot);
			return;
		}
		$layout = $this->function->layouts[$slot->payload->type];
		$empty = $layout->managed_value ? $this->record_layout_slot($layout) : null;
		$this->retire_optional_record($slot);
		if ($empty !== null) $this->reset_record_members($slot->payload, $empty);
	}

	/** Move empty owning members into retired payload storage without reading uninitialized scalars. */
	private function reset_record_members(scalar_place $target, scalar_place $empty): void
	{
		$layout = $this->function->layouts[$target->type];
		foreach ($layout->fields as $field => $kind) {
			$nested = $this->function->layouts[$kind] ?? null;
			if (!$nested?->managed_value && !in_array($kind, ['shared', 'weak', 'string', ...lowered_layout::VECTOR_MEMBERS, 'sequence'], true)) continue;
			$to = $this->function->field($target, $field);
			$from = $this->function->field($empty, $field);
			if ($nested !== null) $this->reset_record_members($to, $from);
			else $this->copy_field($layout, $field, $to, $from, move_strings: true, move_collections: true);
		}
	}

	/** Stage all potentially throwing work before retiring the destination. */
	private function write_optional_record(lowered_optional_record $slot, ast_expression $source, int $conversion /** uint16 */): void
	{
		$this->scoped(function () use ($slot, $source, $conversion) {
			if ($source instanceof ast_throw_expression) {
				$this->write_selected_value($slot->storage, $source);
				return;
			}
			if ($conversion === value_conversion::identity
				&& ($source instanceof ast_ternary_expression || $source instanceof ast_match_expression)) {
				if ($source instanceof ast_ternary_expression && $source->when_true === null && self::record_carrier($source->condition->type_def())) {
					$this->write_inline_record_elvis($slot, $source);
				} else {
					$this->write_conditional($source, fn(ast_expression $arm, int $convert) => $this->write_optional_record($slot, $arm, $convert));
				}
				return;
			}
			if ($slot->error !== null && self::error_type($source->type_def()) === 'exception') {
				$error = $this->error_value($source, 'exception');
				$this->require_record_result_error($error);
				$this->reset_optional_record($slot);
				$this->function->define(scalar_opcode::error_assign, [$slot->error, $error]);
				return;
			}
			if ($conversion === value_conversion::sentinel_carrier) {
				$this->function->store($slot->alternate, $source->type_def()->state === 'true' ? 1 : 0);
				$this->function->store($slot->present, 0);
				return;
			}
			if ($conversion & value_conversion::RESULT_SUCCESS) {
				$this->construct_success($slot, $source, $conversion & ~value_conversion::RESULT_SUCCESS);
				$this->function->store($slot->present, 1);
				return;
			}
			if ($conversion === value_conversion::empty_carrier) {
				$this->value($source);
				$this->reset_optional_record($slot);
				return;
			}
			if ($conversion === (value_conversion::WRAP | value_conversion::identity)) {
				$stage = $this->record_layout_slot($this->function->layouts[$slot->payload->type]);
				$this->initialize_record_value($stage, $source);
				$this->publish_optional_record($slot, $stage);
				return;
			}
			if ($conversion !== value_conversion::identity) Scalar_Lowering::unsupported($source);
			$move = $source instanceof ast_ownership_expression && $source->operation === 'move';
			$from = $this->optional_record_operand($move ? $source->operand : $source);
			$this->copy_optional_record($slot, $from, $move || $source instanceof ast_call_expression);
		});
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
		elseif ($layout !== null) $this->initialize_record_value($target, $source);
		elseif ($kind === 'string') $this->function->instructions[] = new lowered_string_transfer(string_transfer::replace, $target, $this->string_operand($source, $conversion));
		else $this->function->store($target, $this->word_operand($kind === 'f64' ? type_float64::instance() : type_int64::instance(), $source, $conversion));
	}

	/** Copy or consume one live field through the ordinary value transfer operations. */
	private function transfer_success(scalar_place $target, lowered_optional_record $from, bool $consume): void
	{
		if ($consume && in_array($target->type, ['shared', 'weak', 'unique'], true)) {
			$this->function->instructions[] = new lowered_owner_write($target, owner_opcode::take, $from->payload, null, false);
		} else {
			$this->copy_field($this->function->layouts[$from->storage->type], 'payload', $target, $from->payload,
				move_strings: $consume, move_collections: $consume);
		}
		if ($consume) $this->function->store($from->present, 0);
	}

	/** Successful inline records are truthy, so a present left arm already selects its payload. */
	private function write_inline_record_elvis(lowered_optional_record $target, ast_ternary_expression $site): void
	{
		$source = $this->optional_record_operand($site->condition);
		$this->begin_flow();
		$this->short_selection($this->function->load($source->present), function () use ($target, $source) {
			if ($source === $target) return;
			$stage = $this->record_layout_slot($this->function->layouts[$source->payload->type]);
			$this->copy_record($stage, $source->payload);
			$this->publish_optional_record($target, $stage);
		}, fn() => $this->write_optional_record($target, $site->when_false, $site->false_conversion));
	}

	/** Validate the failure before replacing the destination's selected state. */
	private function require_record_result_error(scalar_place $error): void
	{
		$type = type_registry::exception();
		$recipe = new cpp_inline_adapter('require_record_result_error',
			[new cpp_adapter_parameter($type, 'error', cpp_adapter_mode::const_reference)], type_void::instance(),
			'if (!error.has_error()) throw std::invalid_argument("result_requires_real_error");', false,
			headers: ['stdexcept', ...$type->cpp_headers()]);
		$this->function->instructions[] = new lowered_runtime_call($recipe->pattern, $recipe->headers[0],
			[new lowered_runtime_argument('exception', $error)], null, adapter: new lowered_native_adapter($recipe));
	}

	/** Copy the live payload before retiring the target, or consume an already staged value. */
	private function copy_optional_record(lowered_optional_record $slot, lowered_optional_record $from, bool $consume = false, bool $assign_payload = false): void
	{
		if ($from === $slot) return;
		$this->begin_flow();
		$copy = $this->label('optional_present');
		$reset = $this->label('optional_absent');
		$done = $this->label('optional_copied');
		$this->function->instructions[] = new lowered_branch('ne', $this->function->load($from->present), 0, $copy, $reset);
		$this->function->instructions[] = $copy;
		$this->scoped(function () use ($slot, $from, $consume, $assign_payload) {
			if ($slot->error !== null || $slot->alternate !== null) {
				$this->transfer_success($slot->payload, $from, $consume);
				$this->function->store($slot->present, 1);
				return;
			}
			if ($consume) {
				$this->publish_optional_record($slot, $from->payload);
				$this->function->store($from->present, 0);
				return;
			}
			$stage = $this->record_layout_slot($this->function->layouts[$slot->payload->type]);
			$this->copy_record($stage, $from->payload);
			$this->publish_optional_record($slot, $stage, $assign_payload);
		});
		$this->jump($done);
		$this->function->instructions[] = $reset;
		$this->scoped(function () use ($slot, $from) {
			$this->reset_optional_record($slot);
			if ($slot->error !== null) $this->function->define(scalar_opcode::error_assign, [$slot->error, $from->error]);
			if ($slot->alternate !== null) $this->function->store($slot->alternate, $this->function->load($from->alternate));
		});
		$this->function->instructions[] = $done;
	}

	/** Commit using nonthrowing field transfers. Staging owns no authored cleanup. */
	private function publish_optional_record(lowered_optional_record $slot, scalar_place $stage, bool $assign_payload = false): void
	{
		if (!$assign_payload) $this->retire_optional_record($slot);
		if ($slot->payload->type === 'shared') {
			$this->function->instructions[] = new lowered_owner_write($slot->payload, owner_opcode::take, $stage, null, false);
		} else $this->copy_record($slot->payload, $stage, move_strings: true, move_collections: true);
		$this->clear_record_result_error($slot);
		$this->function->store($slot->present, 1);
	}

	private function clear_record_result_error(lowered_optional_record $slot): void
	{
		if ($slot->error !== null) $this->function->define(scalar_opcode::error_assign, [$slot->error, $this->native_value_slot('exception')]);
	}

	/** Extract a copy, or construct only the selected fallback for a local coalescing expression. */
	private function initialize_from_optional_record(scalar_place $target, ast_expression $source): bool
	{
		if (self::record_carrier($source->type_def()) && $source->type_def()->payload_type instanceof record_type_definition) {
			$this->scoped(function () use ($target, $source) {
				$this->copy_record($target, $this->checked_record_payload($source));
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
		$slot = $this->optional_record_operand($source, outer: true);
		$this->function->define(scalar_opcode::carrier_checked, [$this->function->load($slot->present), 0]);
		return $slot->payload;
	}

	/** Complete the checked copy before replacing any field of an existing destination. */
	private function assign_checked_record(scalar_place $target, ast_expression $source): void
	{
		$selected = $this->checked_record_payload($source);
		$stage = $this->record_layout_slot($this->function->layouts[$selected->type]);
		$this->copy_record($stage, $selected);
		$this->copy_record($target, $stage, move_strings: true, move_collections: true);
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
		$slot = $this->optional_record_operand($source, outer: true);
		$this->begin_flow();
		$this->short_selection($this->function->load($slot->present),
			fn() => $this->with_operands([spl_object_id($source) => $slot->payload], fn() => $success($slot->payload)),
			fn() => $failure($slot->alternate === null ? $slot->error : $this->function->load($slot->alternate)), $branches);
	}

	/** Publish a copied record only on success and preserve the stored Exception handle. */
	private function take_record_result(ast_take_expression $take): string
	{
		$type = $take->input->type_def();
		$slots = [];
		foreach ($take->slots as $binding) {
			$slot = $this->aliases[$binding->declaration_key()] ?? $this->locals[spl_object_id($binding)] ?? $this->optional_records[spl_object_id($binding)]->storage ?? null;
			if (!$slot instanceof scalar_place) Scalar_Lowering::unsupported($take);
			$slots[] = $slot;
		}
		$this->begin_flow();
		$status = $this->function->place();
		$cleanup = $this->take_record_presence[spl_object_id($take->slots[0])] ?? null;
		$this->scoped(function () use ($take, $type, $slots, $status, $cleanup) {
			$source = $this->optional_record_operand($take->input);
			$present = $this->function->load($source->present);
			$this->function->store($status, $present);
			$copy = $this->label('take_record');
			$done = $this->label('take_status');
			$this->function->instructions[] = new lowered_branch('ne', $present, 0, $copy, $done);
			$this->function->instructions[] = $copy;
			$this->scoped(function () use ($type, $slots, $source) {
				if (!$type->payload_type instanceof record_type_definition) {
					$this->transfer_success($slots[0], $source, $type->consumes_payload());
					return;
				}
				$stage = $this->record_slot($type->payload_type);
				$this->copy_record($stage, $source->payload);
				$this->copy_record($slots[0], $stage, move_strings: true, move_collections: true);
			});
			if ($cleanup !== null) $this->function->store($cleanup, 1);
			$this->jump($done);
			$this->function->instructions[] = $done;
			if (isset($slots[1]) && $slots[1]->type === 'exception') {
				$this->function->define(scalar_opcode::error_assign, [$slots[1], $source->error]);
			}
			$last = end($slots);
			if (count($slots) > 1 && $last->type === 'i64') $this->function->store($last, $present);
		});
		return $this->function->load($status);
	}

	/** A fresh output owns authored cleanup only after its first successful take. */
	private function take_record_output(ast_produced_binding $binding): scalar_place
	{
		$type = $binding->type_def();
		$slot = $this->record_slot($type);
		if (($drop = $this->declarations->destructors[$type->name] ?? null) !== null) {
			$present = $this->take_record_presence[spl_object_id($binding)] = $this->function->place();
			$this->function->store($present, 0);
			$this->function->destructors[$drop->record] = $drop;
			$this->function->instructions[] = new lowered_cleanup_local($drop, $slot, present: $present);
			++$this->next_guard;
		}
		return $slot;
	}

	/** Keep a returned temporary alive through extraction, then release it at the expression boundary. */
	private function coalesce_optional_record(scalar_place $target, ast_expression $left, ast_expression $right): void
	{
		$slot = $this->optional_record_operand($left);
		$this->begin_flow();
		$this->short_selection($this->slot_presence($slot, carrier_storage::aggregate),
			fn() => $this->copy_record($target, $slot->payload),
			fn() => $this->initialize_record_value($target, $right));
	}
}
