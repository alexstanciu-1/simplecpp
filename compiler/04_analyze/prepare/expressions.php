<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Dispatches expression uses in source order.
 * Stage 3. Dispatch symbolic and concrete expressions by the same use and contextual destination.
 */
#[Stage(Stage::PREPARATION)]
#[Subject(Subject::EXPRESSIONS)]
#[Responsibilities(Responsibility::EVALUATION, Responsibility::TYPES)]
#[MigrationPending('M06')]
trait Preparation_Expressions
{
	/**
	 * Resolve each expression once; a reference retains its exact declaration binding.
	 * Stage 3. Dispatch symbolic and concrete expressions by the same use and contextual destination.
	 */
	#[Action('expression_value')]
	#[Consumes(Contract::SOURCE)]
	#[Produces(Contract::SEMANTIC_VALUE)]
	private function value(ast_expression $syntax, ?string $initializing = null, bool $allow_callback = false, ?type_definition $destination = null,
		bool $cooperative_argument = false, expression_use $use = expression_use::value): void
	{
		if ($syntax instanceof ast_take_expression) {
			$this->prepare_take($syntax, $initializing);
			return;
		}
		if ($syntax instanceof ast_collection_position) {
			$syntax->prepare_position();
			return;
		}
		if ($syntax instanceof ast_field_selector) throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Selector requires a projection consumer');
		if ($syntax instanceof ast_type_marker) throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Type marker is only valid as an enum lookup or object_cast target');
		$this->expression_visits++;
		if ($syntax instanceof ast_throw_expression) {
			$this->prepare_throw($syntax, $initializing);
			return;
		}
		if ($syntax instanceof ast_keyed_collection_expression || $syntax instanceof ast_collection_expression) {
			$this->literal($syntax, $destination, $initializing);
			return;
		}
		if ($syntax instanceof ast_update_expression) {
			$this->write($syntax->update, $initializing, use: $use);
			if ($use !== expression_use::discard && $syntax->update instanceof ast_index_update && $syntax->update->coalescing_write === null) {
				$this->require_index_result($syntax->update->target);
			}
			$syntax->settle_update();
			$this->demands?->record(demand_kind::mutation, $syntax);
			if ($this->requirements && !Generic_Routes::attempt(fn() => $this->requirements->mutation_input($syntax), $this->generic_failure))
				$this->requirements = null;
			return;
		}
		if ($syntax instanceof ast_property_write_expression) {
			$write = $syntax->write;
			if ($write instanceof ast_property_compound) $this->prepare_property_compound($write, $initializing, consumes_result: true);
			else $this->prepare_property_update($write, $initializing, consumes_result: true);
			$syntax->settle_write();
			$this->demands?->record(demand_kind::mutation, $syntax);
			if ($this->requirements && !Generic_Routes::attempt(fn() => $this->requirements->mutation_input($syntax), $this->generic_failure))
				$this->requirements = null;
			return;
		}
		if ($syntax instanceof ast_condition_assignment) {
			$this->assignment_expression($syntax, $initializing, $use);
			$this->demands?->record(demand_kind::mutation, $syntax);
			if ($this->requirements && !Generic_Routes::attempt(fn() => $this->requirements->mutation_input($syntax), $this->generic_failure))
				$this->requirements = null;
			return;
		}
		if ($syntax instanceof ast_ternary_expression) {
			$collection_context = $destination instanceof nullable_type_definition && $syntax->when_true !== null
				&& ($destination->payload_type instanceof native_sequence_type
					|| ($destination instanceof nullable_record_type_definition
						&& nullable_record_type_definition::reserved_owner($destination->payload_type) !== null)
					|| Type_Resolution::published_collection($destination->payload_type) instanceof native_sequence_type);
			$this->ternary($syntax, $initializing, $collection_context ? $destination : null, $use, $destination);
			return;
		}
		if ($syntax instanceof ast_match_expression) {
			$syntax->suspends = false;
			$this->value($syntax->subject, $initializing);
			$this->publish_input($syntax->subject);
			$subject = $syntax->subject->type_def();
			if ($subject instanceof record_type_definition && $subject->declaration instanceof ast_payload_enum_declaration) {
				$this->prepare_payload_match($syntax, $subject->declaration, $initializing, $destination, $use);
				return;
			}
			$type = $subject->dispatch_label_type();
			$conditional = ast_match_expression::is_condition_subject($syntax->subject);
			$dispatch = $type->constant_dispatch();
			if (!$conditional && $dispatch === null) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Match subject requires constant-label dispatch or literal true');
			}
			$seen = $conditional ? null : new seen_case_labels();
			$default = null;
			$result = null;
			$storage_join = [];
			foreach ($syntax->arms as $arm) {
				if ($arm->labels === []) {
					if ($default !== null) throw new diagnostic($arm->source(), $arm->byte_start(), 'Duplicate match default');
					$default = $arm;
					continue;
				}
				foreach ($arm->labels as $label) {
					if ($label instanceof ast_payload_pattern) {
						throw new diagnostic($label->source(), $label->byte_start(), 'Payload case patterns require a payload enum subject');
					}
					$this->value($label, $initializing);
					$this->publish_input($label);
					if ($seen !== null) $this->case_label($label, $type, $dispatch, $seen, 'Match');
					elseif ($label->type_def() !== $type) throw new diagnostic($label->source(), $label->byte_start(), 'Match label type must equal subject type');
				}
				// Carry condition effects to the next arm and join selected results separately.
				$remaining_storage = $this->unavailable;
				$this->selection_result($arm->result, $result, $initializing, $use, $destination);
				$this->publish_input($arm->result, delivery: true);
				if ($arm->result->completion() !== return_behavior::no_continuation) $storage_join = self::join_storage($storage_join, $this->unavailable);
				$this->unavailable = $remaining_storage;
			}
			if ($default === null) {
				$this->require_exhaustive_enum_match($syntax, $seen);
			} else {
				// Fallback runs after conditions, even when written first. Preserve reference-call invalidation.
				$this->selection_result($default->result, $result, $initializing, $use, $destination);
				$this->publish_input($default->result, delivery: true);
				if ($default->result->completion() !== return_behavior::no_continuation) $storage_join = self::join_storage($storage_join, $this->unavailable);
			}
			$this->unavailable = $storage_join;
			$syntax->settle_dispatch($default, $conditional);
			$syntax->settle_result($result ?? return_behavior::discarded(false), $use === expression_use::condition && $result !== null);
			return;
		}
		if ($syntax instanceof ast_object_access_expression) {
			$this->value($syntax->operand, $initializing);
			Object_Access_Preparation::prepare($syntax, $this->symbols, $this->owner, $this->dependencies);
			return;
		}
		if ($syntax instanceof ast_ownership_expression) {
			if ($syntax->operation === 'weak' && $syntax->operand instanceof ast_this_expression && $this->enclosing_lambda === null
				&& $this->owner->parent->is_constructor()) {
				$record = $this->receiver_owner($syntax);
				if ($record instanceof ast_record_declaration && $record->kind === record_kind::class_type) {
					$this->dependencies?->watch($this->symbols->entry($record->symbol_key()), $this->owner);
					$syntax->prepare_constructor_observer($record->definition);
					return;
				}
			}
			$this->value($syntax->operand, $initializing);
			if ($syntax->operation === 'move' && $syntax->operand instanceof ast_name_expression
				&& ($source = $syntax->operand->local_binding()) !== null) {
				$this->require_unselected_unique_slot($source->storage_id());
				$type = $source->type_def();
				if ($type instanceof unique_record_type_definition) {
					$syntax->prepare(move_postcondition::empty_owner);
					return;
				}
				$protocol = $type->result_protocol();
				if ($protocol === null && !$type instanceof generator_type_definition) {
					$this->move_value($syntax, $source);
					return;
				}
				if ($protocol?->consumes_payload()) {
					if (!$syntax->parent instanceof ast_return_statement || $destination !== $protocol) {
						throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Move a result only when forwarding the exact return protocol');
					}
					$syntax->prepare(move_postcondition::consumed_result);
					$this->unavailable[$source->storage_id()] = $this->consumed_on_exit[$source->storage_id()] = unavailable_storage::consumed;
					return;
				}
			}
			if ($syntax->operation === 'move' && ($cursor = $syntax->operand->type_def()) instanceof generator_type_definition) {
				$source = $syntax->operand instanceof ast_name_expression ? $syntax->operand->local_binding() : null;
				if (!$destination instanceof generator_type_definition || !$cursor->matches($destination)
					|| !(($source !== null && $source::class === ast_local_declaration::class)
						|| ($source instanceof ast_parameter_declaration && $source->mode === passing_mode::value))) {
					throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Cursor move requires an owned named cursor and a matching cursor destination');
				}
				$syntax->prepare(move_postcondition::closed_cursor);
				return;
			}
			$syntax->prepare();
			return;
		}
		if ($syntax instanceof ast_this_expression) {
			if ($this->enclosing_lambda !== null) $this->borrow_receiver($syntax);
			$record = $this->receiver_owner($syntax);
			$parent = $syntax->parent;
			$is_receiver = ($parent instanceof ast_field_expression || $parent instanceof ast_call_expression
				|| $parent instanceof ast_qualified_data) && $parent->receiver === $syntax;
			if (!$is_receiver && $this->enclosing_lambda !== null) throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Borrowed this can only be used as a receiver');
			if (!$is_receiver && $this->owner->parent->is_destructor()) throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Copying this during destruction is forbidden');
			if (!$is_receiver && $this->owner->parent->is_constructor() && !($parent instanceof ast_return_statement)) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Copying this during construction is deferred');
			}
			if (!$is_receiver && $record instanceof ast_record_declaration) {
				if ($record->kind === record_kind::class_type && $syntax->source()->flavor === flavor::php && !$this->owner->parent->is_constructor()) {
					$this->dependencies?->watch($this->symbols->entry($record->symbol_key()), $this->owner);
					$this->owner->owns_receiver = true;
					$this->dependencies?->owning_receiver($this->owner);
					$syntax->settle_owner($record->definition);
					return;
				}
				if ($record->kind !== record_kind::structure) throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Owning this values for classes are deferred');
				$record->definition->require_complete_value($syntax);
			}
			// Receiver facts depend on the current layout, including inherited types and access.
			$this->dependencies?->watch($this->symbols->entry($record->symbol_key()), $this->owner);
			$syntax->settle_receiver($record->definition);
			return;
		}
		if ($syntax instanceof ast_new_expression) {
			if ($syntax->target instanceof ast_called_type_reference) {
				$record = $this->called_record($syntax, 'Late-static construction');
				if ($record->kind !== record_kind::class_type) throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Late-static construction requires a class');
				$payload = $record->definition;
			} else {
				$payload = Type_Resolution::local($syntax->target, $this->symbols, $this->owner, $this->dependencies);
			}
			$availability = $syntax->root()->type_availability;
			$flavor = $syntax->source()->flavor;
			$source = $payload === null ? null : ($availability->process_channel_operation($payload, 'open', $flavor)
				?? $availability->mysqli_member($payload, $payload->name, $flavor, 'new'));
			if ($source !== null) {
				if ($syntax->named !== null || $syntax->unpacked) {
					throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Invalid runtime constructor arguments');
				}
				$call = new ast_archive_call($syntax->start, $syntax->end, $source->name(), null, $syntax->arguments);
				$call->attach($syntax);
				$this->runtime_call($call, $source);
				$syntax->settle_construction($payload, array_fill(0, count($syntax->arguments), value_conversion::identity));
				$syntax->settle_archive_factory($call);
				return;
			}
			$factory = $payload instanceof runtime_handle_type ? runtime_functions::resolve($syntax->source()->flavor->name . ':new:' . $payload->name) : null;
			if ($factory instanceof runtime_function) {
				$factory = $this->project_runtime_call($syntax, $factory);
				$syntax->settle_runtime_factory($factory);
				if ($syntax->named !== null || count($syntax->arguments) < $factory->required_parameters || count($syntax->arguments) > count($factory->parameters)) {
					throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Invalid runtime constructor arguments');
				}
				foreach ($syntax->arguments as $index => $argument) {
					$type = $factory->parameters[$index];
					$this->value($argument, destination: $type);
					if ($argument->type_def() !== $type) throw new diagnostic($argument->source(), $argument->byte_start(), 'Constructor requires ' . $type->name);
				}
				$syntax->settle_construction($payload, array_fill(0, count($syntax->arguments), value_conversion::identity));
				return;
			}
			if ($payload instanceof type_exception && !$payload->nullable) {
				if ($syntax->unpacked) throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Unpacking requires a variadic constructor');
				if ($syntax->named !== null) throw new diagnostic($syntax->source(), $syntax->byte_start(), ast_named_call::UNSUPPORTED_TARGET);
				$factory = $payload->factory;
				if (count($syntax->arguments) !== count($factory->parameters)) {
					throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Argument count mismatch for Exception constructor');
				}
				$message = $syntax->arguments[0];
				$this->value($message, $initializing);
				if ($message->type_def() !== $factory->parameters[0]) {
					throw new diagnostic($message->source(), $message->byte_start(), 'Exception constructor requires ' . $factory->parameters[0]->name);
				}
				$syntax->settle_construction($factory->return_type_def(), [value_conversion::identity]);
				return;
			}
			$record = Resolved_Value::declared_record($payload);
			if ($record === null || Resolved_Value::allows_absence($payload)) {
				throw new diagnostic($syntax->source(), $syntax->target->byte_start(), 'Shared construction requires a record: ' . $syntax->target->name);
			}
			$this->construction($syntax, $record->construction_type($destination?->result_protocol()?->payload_type ?? $destination), $initializing);
			return;
		}
		if ($syntax instanceof ast_nullsafe_member) {
			$member = $syntax->operand;
			$this->value($member, $initializing, use: $use->allows_void() ? $use : expression_use::value);
			$guarded = $syntax->guarded_member;
			$kind = $guarded instanceof ast_call_expression ? 'method call' : 'field read';
			$owner = $guarded->receiver->type_def();
			if (!($owner instanceof nullable_enum_type_definition) && !($owner instanceof shared_record_type_definition && !$owner->required)) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Nullsafe ' . $kind . ' requires an optional shared owner or nullable enum');
			}
			$payload = $member->type_def();
			for ($hop = $member; $hop !== $guarded->receiver; $hop = $hop->receiver) {
				if ($hop instanceof ast_index_expression && !self::checked_indexed_read($hop)) {
					throw new diagnostic($hop->source(), $hop->byte_start(), 'Nullsafe indexed read requires a typed vector or hash');
				}
				if ($hop instanceof ast_call_expression) $this->check_nullsafe_call($hop);
			}
			$result = $payload->return_behavior() === return_behavior::no_value || ($payload instanceof nullable_type_definition)
				|| ($member instanceof ast_field_expression && $payload instanceof stored_callable_source)
				? $payload : Type_Resolution::nullable_value($payload);
			if ($result === null) {
				$kind = $member instanceof ast_index_expression ? 'indexed element' : ($member instanceof ast_call_expression ? 'method result' : 'field type');
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'No optional representation for ' . $kind . ' ' . $payload->name);
			}
			$syntax->settle_result($result);
			$this->publish_input($member);
			return;
		}
		if ($syntax instanceof ast_field_expression) {
			$continue = $use->selects_destination() && ($syntax->receiver instanceof ast_field_expression
				|| ($syntax->receiver instanceof ast_condition_assignment && $syntax->receiver->operator === binary_operator::coalesce));
			$this->value($syntax->receiver, $initializing, use: $continue ? $use : expression_use::value);
			if ($syntax->is_dynamic_key() && $syntax->source()->flavor !== flavor::python) {
				$syntax->settle_field($syntax->receiver->type_def());
				return;
			}
			if (in_array($syntax->source()->flavor, [flavor::php, flavor::cpp], true)) $syntax->receiver->prepare_member_borrow();
			$type = $syntax->receiver->member_type();
			$guard = $syntax->parent;
			if ($type instanceof enum_type_definition && $syntax->receiver->member_borrow instanceof nullable_enum_type_definition
				&& $guard instanceof ast_nullsafe_member && $guard->guarded_member === $syntax) {
				$guard->enum_property = match ($syntax->field) {
					'name' => dependency_use::enum_name,
					'value' => dependency_use::enum_value,
					default => throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Unknown enum property ' . $type->name . '.' . $syntax->field),
				};
				$syntax->settle_field($this->enum_projection($type, $guard->enum_property)->return_type_def());
				return;
			}
			if (($source = $syntax->root()->type_availability->mysqli_member($type, $syntax->field, $syntax->source()->flavor, 'field')) !== null) {
				$call = new ast_archive_call($syntax->start, $syntax->end, $source->name(), token_kind::member, [], $syntax->receiver);
				$call->attach($syntax);
				$this->runtime_call($call, $source, $syntax->receiver);
				$syntax->settle_archive_read($call);
				return;
			}
			if ($type instanceof runtime_field_type) {
				$field = $type->runtime_field($syntax->field);
				if ($field === null || ($type instanceof runtime_handle_type && $syntax->source()->flavor !== flavor::php)) throw $syntax->unknown_field($type);
				$availability = $syntax->root()->type_availability;
				if ($field instanceof native_sequence_type && $availability->standard_collections) {
					$output = $availability->collection_fields[$type->name][$syntax->field] ?? throw $syntax->unknown_field($type);
					$syntax->settle_field($this->runtime_collection($field, $syntax), $output);
				} else $syntax->settle_field($field);
				return;
			}
			if ($type instanceof type_segment_range) {
				if ($syntax->field !== 'offset' && $syntax->field !== 'length') throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Unknown segment_range field: ' . $syntax->field);
				$syntax->settle_field(type_registry::integer());
				return;
			}
			$record = $type->receiver_record();
			if ($record === null) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Member reads are not supported in this slice for type ' . $type->name);
			}
			$type = $record;
			$field = $type->field($syntax->field);
			if ($field === null) {
				throw $syntax->unknown_field($type);
			}
			if ($field->is_private && $this->owner->parent->parent !== $field->parent) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Cannot access private field ' . $type->name . '::' . $syntax->field);
			}
			$context = $this->owner->parent->parent;
			if ($field->is_protected && !$field->parent->definition->permits_protected_access($context, $type, $this->access_watcher())) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Cannot access protected field ' . $syntax->field);
			}
			$field_type = $field->type_def();
			if ($field_type instanceof fixed_array_type) {
				$base = $syntax->receiver;
				while ($base instanceof ast_field_expression && $base->type_def() instanceof record_type_definition) $base = $base->receiver;
				if (!($base instanceof ast_name_expression && $base->local_binding() !== null
				&& Resolved_Value::declared_record($base->type_def()) !== null)) {
					throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Fixed-array field access requires a named record or shared owner');
				}
			}
			$syntax->settle_field($field_type instanceof class_union_type_definition ? ($field_type->receiver_view($syntax) ?? $field_type) : $field_type);
			$syntax->prepare_record_field($record);
			if (!(($syntax->parent instanceof ast_field_assignment) && $syntax->parent->target === $syntax)) {
				$this->constructor_initialization?->read($syntax, $field);
			}
			return;
		}
		if ($syntax instanceof ast_index_expression) {
			$continue = $use === expression_use::update && $syntax->receiver instanceof ast_condition_assignment
				&& $syntax->receiver->operator === binary_operator::coalesce
				&& ($syntax->parent instanceof ast_index_compound || $syntax->parent instanceof ast_condition_assignment)
				&& $syntax->parent->operator === binary_operator::coalesce;
			$this->value($syntax->receiver, $initializing, use: $continue ? $use : expression_use::value);
			$owner = self::indexed_field($syntax->receiver)?->record_field_root();
			if ($owner?->field_access === record_access::checked_unique && !$this->stable_operand($syntax->index)) {
				$this->with_unique_borrow($owner->receiver, $syntax, fn() => $this->prepare_index_read($syntax, $initializing, $use));
			} else $this->prepare_index_read($syntax, $initializing, $use);
			if (self::checked_indexed_read($syntax) && ($syntax->type_def()->has_scalar_storage_effects()
				|| Element_Provider::writable_product($syntax->type_def()))) $syntax->settle_stable_read();
			return;
		}
		if ($syntax instanceof ast_interpolated_string) {
			$string = type_registry::string();
			foreach ($syntax->parts as $part) {
				$value = $part instanceof ast_interpolation_expression ? $part->operand : $part;
				$this->value($value, $initializing);
				if ($part instanceof ast_interpolation_expression) {
					if ($value instanceof ast_index_expression && $value->index instanceof ast_string_expression) {
						$receiver = $value->receiver->type_def();
						$roles = Collection_Roles::mask($receiver);
						if (!$receiver instanceof literal_key_interpolation_type
							&& !(($roles & Generic_Capabilities::ELEMENT_ACCESS) && ($roles & Generic_Capabilities::MAP))) {
							throw new diagnostic($value->source(), $value->receiver->byte_start(), 'Keyed interpolation requires a hash or mixed row');
						}
					}
					if ($value instanceof ast_field_expression && $value->is_dynamic_key()) {
						throw new diagnostic($value->source(), $value->byte_start(), 'Field interpolation requires a declared record field');
					}
					$part->settle_operand();
				}
				if (!($part instanceof ast_interpolation_text)) {
					$part->settle_text($this->prepare_text_format($part, text_use::interpolation));
					$this->publish_input($value);
				}
			}
			$syntax->settle_string($string);
			return;
		}
		if ($syntax instanceof ast_cast_expression) {
			$written = $syntax->type_reference;
			$availability = $syntax->lexical_root()->type_availability;
			$opaque = $availability->installed_opaque_value($written->name);
			$inline_payload = $availability->installed_checked_inline_payload($written->name);
			$type = $opaque === null && $inline_payload === null ? Type_Resolution::resolve($written, watcher: $this->owner)
				: Type_Resolution::named($written, $this->symbols, $this->owner->scope->namespace, $this->owner, $this->dependencies);
			$this->value($syntax->operand, $initializing, destination: $type instanceof boxed_type_definition ? $type : null);
			if ($type === null) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Unsupported cast target: ' . $syntax->type_reference->spelling());
			}
			$this->require_inline_box_body($type, $syntax);
			$source = $syntax->operand->project_result_payload();
			if ($opaque !== null && ($type !== $opaque || $syntax->operand->checked_result?->payload_type !== $opaque
				|| !$opaque->supports_carrier_storage() || !$opaque->supports_value_copy())) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), "Cast to $opaque->name requires a checked result with the same opaque value");
			}
			if ($inline_payload !== null && ($type !== $inline_payload || $syntax->operand->checked_result?->projection !== value_projection::checked
				|| $syntax->operand->checked_result->payload_type !== $inline_payload)) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), "Cast to $inline_payload->name requires result<$inline_payload->name>");
			}
			$schema = $source instanceof native_sequence_reader_type ? $source->collection_element() : $source;
			if ($type->scalar_kind() === value_kind::string) {
				$syntax->settle_text_cast($type, $this->prepare_text_format($syntax->operand, text_use::explicit_cast));
			} elseif ($type instanceof inline_box_type_definition && inline_box_type_definition::has_private_packed_history()
				&& Collection_Roles::standard($source, Generic_Capabilities::POSITIONAL)
				&& ($list = self::structural_collection($source, $syntax)) !== null && $list->keys === null
				&& $type->exports_scalar($list->element)) {
				$this->watch_encode_schema($source);
				$syntax->settle_cast($type, value_conversion::export_list, [$source->name => $list]);
			} elseif ($type instanceof boxed_type_definition && $schema instanceof record_type_definition) {
				$seen = $path = $lists = [];
				$this->check_boxed_schema($schema, $type, $syntax, $seen, $path, $lists);
				$syntax->settle_cast($type, value_conversion::export_record, $lists);
			} else $syntax->settle_cast($type, $type->prepare_conversion($syntax->operand, conversion_context::explicit_cast),
				checked_inline_result: $inline_payload !== null);
			$this->demands?->record(demand_kind::cast, $syntax);
			$this->requirements?->cast($syntax);
			$this->publish_input($syntax->operand, delivery: $type instanceof generic_parameter_type);
			return;
		}
		if ($syntax instanceof ast_unary_expression) {
			$this->value($syntax->operand, $initializing);
			$syntax->operand->project_result_payload();
			if ($syntax->operator === unary_operator::bit_not && $syntax->source()->flavor === flavor::python
				&& !type_registry::is_numeric_scalar($syntax->operand->type_def())) {
				throw new diagnostic($syntax->source(), $syntax->operand->byte_start(), 'Unsupported unary operand: Python bitwise operators require integer scalars');
			}
			$syntax->operand->type_def()->operator_operand($syntax->operand)->prepare_unary($syntax);
			$this->publish_input($syntax->operand);
			return;
		}
		if ($syntax instanceof ast_isset_expression) {
			$this->value($syntax->operand, $initializing);
			$type = $syntax->operand->type_def();
			$entry = $syntax->operand;
			if ($syntax->success_query) {
				if ($type->result_protocol() === null) throw new diagnostic($syntax->source(), $syntax->byte_start(), 'is_success requires a result');
				$syntax->settle_presence();
				$this->publish_input($syntax->operand);
				return;
			}
			if ($entry instanceof ast_index_expression && self::projected_probe_path($entry)) {
				$this->prepare_projection($entry);
				$syntax->settle_presence($entry);
				$this->publish_input($syntax->operand);
				return;
			}
			if ($entry instanceof ast_index_expression && $entry->collection_call?->name === 'has') {
				$syntax->settle_presence($entry);
				$this->publish_input($syntax->operand);
				return;
			}
			$type = $entry->project_result_payload();
			if ($entry instanceof ast_index_expression && $type instanceof stored_callable_source) $this->retain_member_place($entry);
			if ($syntax->source()->flavor === flavor::php && $entry instanceof ast_index_expression
				&& $entry->receiver->type_def() instanceof boxed_type_definition) {
				$syntax->settle_presence($entry);
				$this->publish_input($syntax->operand);
				return;
			}
			if ($syntax->source()->flavor === flavor::php && $entry instanceof ast_index_expression
				&& ($entry->receiver instanceof ast_field_expression
					|| ($entry->receiver instanceof ast_name_expression && $entry->receiver->local_binding() !== null))
				&& ($provider = $entry->receiver->type_def()) instanceof indexed_presence_type
				&& $provider->supports_indexed_presence()) {
				$syntax->settle_presence($entry);
				$this->publish_input($syntax->operand);
				return;
			}
			if ($syntax->source()->flavor === flavor::php && $entry instanceof ast_index_expression
				&& $entry->receiver->member_borrow !== null
				&& ($provider = $entry->receiver->member_type()) instanceof indexed_presence_type
				&& $provider instanceof conditional_index_store_type && $provider->supports_indexed_presence()) {
				$syntax->settle_presence($entry);
				$this->publish_input($syntax->operand);
				return;
			}
			if ($syntax->source()->flavor === flavor::php && $type->result_protocol() !== null) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Result payload does not support isset. Use is_success to test success');
			}
			if (!($type instanceof presence_test_type) && !($type instanceof enum_type_definition && !$entry instanceof ast_index_expression)) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'This isset slice requires a carrier or owned callable');
			}
			// A missing entry cannot be read as a value before checking the payload's presence.
			$probe = $entry instanceof ast_index_expression && $entry->receiver->member_borrow === null
				&& $entry->receiver->type_def() instanceof nested_index_storage_type
				&& ($type instanceof nullable_type_definition || $type instanceof stored_callable_source || Resolved_Value::is_strong_owner($type));
			$syntax->settle_presence($probe ? $entry : null);
			$this->publish_input($syntax->operand);
			return;
		}
		if ($syntax instanceof ast_probe_word) {
			if (!$syntax->lexical_root()->type_availability->buffer_operations)
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Runtime primitive requires trusted buffer access');
			if (isset(ast_probe_word::SPARSE[$syntax->op])) {
				$this->sparse_operation($syntax, $initializing);
				$this->demands?->record(demand_kind::probe, $syntax);
				if ($this->requirements && !Generic_Routes::attempt(fn() => $this->requirements->probe_input($syntax), $this->generic_failure))
					$this->requirements = null;
				return;
			}
			foreach ($syntax->args as $i => $x) {
				$this->value($x, $initializing);
				$type = $x->type_def();
				if ($syntax->op === '__runtime_weak_identity') {
					if ($syntax->lexical_root()->type_availability->source_collection !== 'weak_identity'
						|| !$type instanceof weak_record_type_definition || !$x instanceof ast_name_expression) {
						throw new diagnostic($x->source(), $x->byte_start(), 'Weak identity requires a private weak-key slot');
					}
				} elseif ($syntax->op === '__runtime_weak_alive' && $i === 0) {
					$root = $syntax->lexical_root();
					if ($root->type_availability->source_collection !== 'hash' || !Physical_Storage::compact_header($type)
						|| !$x instanceof ast_field_expression || $x->field !== 'values'
						|| !$x->receiver instanceof ast_this_expression) {
						throw new diagnostic($x->source(), $x->byte_start(), 'Weak liveness requires the compact hash value field');
					}
				} elseif ($syntax->op === '__runtime_group_masks' && $i === 0) {
					if (!Physical_Storage::compact_header($type)
						|| !($x instanceof ast_name_expression || ($x instanceof ast_field_expression && $x->receiver instanceof ast_this_expression))) {
						throw new diagnostic($x->source(), $x->byte_start(), 'Expected a stable compact runtime buffer');
					}
					$element = $type->element_type;
					if (!$element->integer_fits_int64()) {
						throw new diagnostic($x->source(), $x->byte_start(), 'Expected fixed-width integer storage');
					}
					$stride = Physical_Storage::integer_stride($element);
					if ($stride < 1 || 32 % $stride !== 0) {
						throw new diagnostic($x->source(), $x->byte_start(), 'Control group must contain complete slots');
					}
				} elseif (!$type->integer_fits_int64()) {
					throw new diagnostic($x->source(), $x->byte_start(), 'Expected an integer representable in a word');
				}
			}
			$syntax->settle_word();
			$this->demands?->record(demand_kind::probe, $syntax);
			if ($this->requirements && !Generic_Routes::attempt(fn() => $this->requirements->probe_input($syntax), $this->generic_failure))
				$this->requirements = null;
			return;
		}
		if ($syntax instanceof ast_key_hash) {
			$this->value($syntax->operand, $initializing);
			$key = $syntax->operand->type_def();
			if (!$key instanceof generic_parameter_type || !$key->has_hash_policy()) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Key hashing requires a HashKey binder');
			}
			Iteration_Observation::observe_key($syntax->operand);
			$syntax->settle_hash();
			$this->demands?->record(demand_kind::key_hash, $syntax);
			if ($this->requirements && !Generic_Routes::attempt(fn() => $this->requirements->key_input($syntax), $this->generic_failure))
				$this->requirements = null;
			return;
		}
		if ($syntax instanceof ast_not_expression) {
			$this->value($syntax->operand, $initializing, use: expression_use::condition);
			$this->logical_operand($syntax->operand);
			$syntax->settle_not();
			$this->publish_input($syntax->operand);
			return;
		}
		if ($syntax instanceof ast_comparison_chain) {
			$syntax->suspends = false;
			foreach ($syntax->links as $link) {
				$this->value($link, $initializing);
				$this->publish_input($link);
				if ($link->type_def()->scalar_kind() !== value_kind::boolean) {
					throw new diagnostic($link->source(), $link->byte_start(), 'Comparison chain requires a boolean comparison');
				}
			}
			$syntax->settle_chain();
			return;
		}
		if ($syntax instanceof ast_binary_expression) {
			$this->binary($syntax, $initializing, $use);
			$this->demands?->record(demand_kind::binary, $syntax);
			if ($this->requirements && !Generic_Routes::attempt(fn() => $this->requirements->binary($syntax), $this->generic_failure))
				$this->requirements = null;
			return;
		}
		if ($syntax instanceof ast_lambda_expression) {
			if ((!$allow_callback && !($destination instanceof stored_callable_source)) || ast_function_declaration::produces_iterator($this->owner->parent)) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Lambda requires an inferred local initializer or typed callback argument, or an owned callable destination');
			}
			$signature = $destination instanceof stored_callable_source ? $destination->invocation_signature() : $destination;
			$this->lambda($syntax, $signature instanceof callback_type_definition ? $signature : null);
			return;
		}
		if ($syntax instanceof ast_callable_reference) {
			if ($destination instanceof stored_callable_source || ($allow_callback && $destination instanceof callback_type_definition)) {
				$this->callback_reference($syntax, $destination instanceof stored_callable_source ? $destination->invocation_signature() : $destination);
				return;
			}
			throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Callable reference requires a typed callback argument');
		}
		if ($syntax instanceof ast_await_expression) {
			$expected = $this->prepare_await_context($syntax, $cooperative_argument, $use);
			$suspends = $this->owner->parent->is_async;
			if ($suspends) ++$this->suspension_count;
			$target = $this->async_producer($syntax->operand, $initializing,
				$suspends ? dependency_use::async_task : dependency_use::async_wait, $syntax);
			if ($expected !== null && $target->return_type_def() !== $expected) {
				throw self::unsupported_await($syntax);
			}
			if ($target->return_type_def()->return_behavior() === return_behavior::no_value && $destination?->return_behavior() !== return_behavior::no_value && !$use->allows_void()) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Void call cannot be used as a value');
			}
			$syntax->settle($suspends);
			return;
		}
		if ($syntax instanceof ast_call_expression) {
			$this->call($syntax, $initializing);
			if ($use->selects_destination() && $syntax->completion() === return_behavior::value && $syntax->reference_origin() !== null) {
				$syntax->select_access(expression_access::mutable_slot);
			}
			if (!$use->allows_void() && $syntax->completion() === return_behavior::no_value && $destination?->return_behavior() !== return_behavior::no_value) {
				throw new diagnostic($syntax->source(), $syntax->byte_start(), 'Void call cannot be used as a value');
			}
			return;
		}
		if ($syntax instanceof ast_destructure_position) {
			$syntax->settle_integer($syntax->position);
			return;
		}
		if (($syntax instanceof ast_integer_expression) || ($syntax instanceof ast_float_expression)
			|| ($syntax instanceof ast_keyword_expression) || ($syntax instanceof ast_string_expression)) {
			type_registry::prepare_literal($syntax);
			return;
		}
		if ($syntax instanceof ast_name_expression) {
			if ($this->resolve_value_name($syntax, $initializing, $allow_callback || $destination instanceof stored_callable_source, $destination)) return;
			$name = $syntax->name;
			throw new diagnostic($syntax->source(), $syntax->byte_start(),
				$syntax->constant_only ? 'Unknown constant: ' . $name : 'Unknown or not-yet-initialized local/global: ' . $name,
				$syntax->byte_start(), $syntax->byte_end());
		}
		throw new \LogicException('Unhandled expression preparation');
	}
}
