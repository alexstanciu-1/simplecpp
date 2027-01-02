<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Each operation produces one owned strong or weak reference, including an empty result.
 * Stage 3: preserve control identity when unifying direct and projected ownership.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OWNERSHIP)]
#[Responsibilities(Responsibility::LIFETIME, Responsibility::PROVIDERS)]
#[MigrationPending('M08')]
enum owner_opcode: string
{
	case empty = 'empty';
	case allocate = 'allocate';
	case retain = 'retain';
	case take = 'take';
	case observe = 'observe';
	case lock = 'lock';
}

/**
 * Construct an ownership slot. Assignment publishes the new control before releasing the old one.
 * Stage 3: preserve control identity when unifying direct and projected ownership.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OWNERSHIP)]
#[Responsibilities(Responsibility::LIFETIME, Responsibility::PROVIDERS)]
#[MigrationPending('M08')]
final class lowered_owner_write implements lowered_operation
{
	/** @param array<string,string> $capture_descriptors Owned tail fields mapped to incoming descriptor names. */
	public function __construct(public private(set) scalar_place $slot, public private(set) owner_opcode $op, public private(set) ?scalar_place $source,
		public private(set) ?lowered_destructor $drop,
		public private(set) bool $initialize, public private(set) ?scalar_place $initial_value = null,
		public private(set) ?string $allocated_type = null, public private(set) ?lowered_layout $default_layout = null,
		public private(set) bool $constructing = false, public private(set) array $capture_descriptors = [])
	{
	}

	/** Erased consumers need the concrete descriptor through the control prefix. */
	public function dynamic_record(): bool
	{
		return $this->slot->type === 'shared' && $this->allocated_type !== null
			&& ($this->default_layout !== null || $this->initial_value !== null);
	}

	public function may_throw(): bool
	{
		return $this->op === owner_opcode::allocate;
	}

	/** Empty handles can be published into either a fresh slot or an occupied destination. */
	public static function publish(scalar_place $slot, bool $initialize, ?scalar_place $source = null, bool $consume = false): self
	{
		$operation = $source === null ? physical_operation::initialize : physical_operation::write($initialize, $consume);
		$binding = Physical_Resolver::resolve($operation, physical_target::handle, $slot->type);
		return new self($slot, $binding->primitive, $source, null, $initialize);
	}
}

/**
 * Publish completion after the entire construction succeeds.
 * Stage 3: preserve control identity when unifying direct and projected ownership.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OWNERSHIP)]
#[Responsibilities(Responsibility::LIFETIME, Responsibility::PROVIDERS)]
#[MigrationPending('M08')]
final class lowered_owner_constructed implements lowered_operation
{
	public function __construct(public private(set) scalar_place $owner, public private(set) ?lowered_destructor $drop,
		public private(set) string $allocated_type)
	{
	}

	public function may_throw(): bool
	{
		return false;
	}
}

/**
 * Select the payload place, raising the standard empty-owner error on an empty handle.
 * Stage 3: preserve control identity when unifying direct and projected ownership.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OWNERSHIP)]
#[Responsibilities(Responsibility::LIFETIME, Responsibility::PROVIDERS)]
#[MigrationPending('M08')]
final readonly class lowered_owner_require implements lowered_operation
{
	public function __construct(public scalar_place $owner, public ?scalar_place $result = null, public bool $callable = false)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/**
 * Resolve handle acquisition from prepared operand types and activate cleanup after success.
 * Stage 3: preserve control identity when unifying direct and projected ownership.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OWNERSHIP)]
#[Responsibilities(Responsibility::LIFETIME, Responsibility::PROVIDERS)]
#[MigrationPending('M08')]
trait Lowered_Owners
{
	/** Only the unused empty input of the weak-key adapter may omit the owner guard. */
	private function empty_shared_slot(bool $guard = true): scalar_place
	{
		$slot = $this->function->place('shared');
		$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::empty, null, null, true);
		if ($guard) {
			$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::shared, $slot);
			++$this->next_guard;
		}
		return $slot;
	}

	/** Publish owned child layouts before the enclosing payload. */
	private function register_owned_layout(lowered_layout $layout): void
	{
		if (isset($this->function->owned_layouts[$layout->name])) return;
		foreach ($layout->fields as $field => $type) {
			$nested = $this->function->layouts[$type] ?? null;
			if ($nested !== null && ($nested->managed_value || isset($layout->owned_subobjects[$field]) || ($field === lowered_layout::BASE && $layout->owned_base))) {
				$this->register_owned_layout($nested);
			}
		}
		$this->function->owned_layouts[$layout->name] = $layout;
	}

	private function assign_native_field(scalar_place $place, ast_expression $source): void
	{
		if ($place->type === 'string') $this->function->instructions[] = new lowered_string_transfer(string_transfer::replace, $place, $this->string_operand($source));
		else $this->function->define(scalar_opcode::collection_assign, [$place, $this->string_vector_operand($source, false)]);
	}

	/** Stage and store a property assignment in its prepared destination order. */
	private function assign_field(ast_field_assignment $statement): void
	{
		$target = $statement->target;
		$type = $target->type_def();
		if ($statement->replacement === replacement_mode::initialize) {
			$slot = $this->function->field($this->receiver, $target->field);
			$this->establish_record($slot, $statement->value, $statement->conversion);
			$this->complete_subobject($this->receiver, $target->field, $type, $slot, true, false);
			return;
		}
		if ($target instanceof ast_field_expression && $target->is_restricted_union_member()) {
			$this->scoped(function () use ($statement, $target, $type) {
				$base = $this->collection_place($target->receiver);
				if ($type instanceof fixed_array_type) {
					$value = $this->function->place('bytes_' . $type->bytes);
					$this->fixed_initialize($value, $type, $statement->value);
					$this->function->write_union($base, $target->field, $value);
					return;
				}
				$value = match (true) {
					$type instanceof record_type_definition => $this->value($statement->value),
					Lowered_Declarations::subword_integer($type) => $this->word_operand($type, $statement->value, $statement->conversion),
					$type->scalar_kind() === value_kind::floating || $statement->conversion !== value_conversion::identity
						=> $this->word_operand($type, $statement->value, $statement->conversion),
					default => $this->value($statement->value),
				};
				$this->function->write_union($base, $target->field, $value);
			});
			return;
		}
		if ($statement->transfer && ($type instanceof hash_type_definition || self::box_kind($type) !== null)) {
			// Preparation proves a private source and a field of a value-record local.
			$source = $this->reference($statement->value);
			$destination = $this->reference($target);
			if ($source->type !== $destination->type) Scalar_Lowering::unsupported($statement);
			$this->function->define(scalar_opcode::collection_move_replace, [$destination, $source]);
			return;
		}
		if ($target instanceof ast_field_expression && $target->key_write_root !== null) {
			$this->scoped(fn() => $this->box_path_write($statement, $target->key_write_root, $target->receiver, $target->field));
			return;
		}
		if ($target instanceof ast_field_expression && $target->write_selection !== null) {
			$this->assign_prepared_field($statement, $target);
			return;
		}
		$selection = $statement->write_selection;
		if ($type instanceof nullable_record_type_definition) {
			$this->with_field_write_destination($target, $selection, function (\Closure $destination) use ($statement, $type) {
				$value = $this->optional_record_storage($type, $statement);
				$this->initialize_optional_record($value, $statement->value, $statement->conversion);
				$this->copy_optional_record($this->optional_record_parts($destination()), $value, consume: true);
			});
			return;
		}
		if (($optional = self::owner_optional($type)) !== null) {
			$this->with_field_write_destination($target, $selection, function (\Closure $destination) use ($statement, $optional) {
				$value = $this->optional_operand($statement->value, $optional, $statement->conversion);
				$this->function->define(scalar_opcode::error_assign, [$destination(), $value]);
			});
			return;
		}
		if ($type instanceof type_exception && $target instanceof ast_field_expression) {
			$this->with_field_write_destination($target, $selection, function (\Closure $destination) use ($statement) {
				$value = $this->error_value($statement->value, 'exception', $statement->conversion);
				$this->function->define(scalar_opcode::error_assign, [$destination(), $value]);
			});
			return;
		}
		if ($type instanceof native_snapshot_value || $type instanceof type_vector_bool_t || self::native_nullable_handle_signature($type) || $type instanceof published_collection_optional) {
			$this->with_field_write_destination($target, $selection, function (\Closure $destination) use ($statement, $type) {
				$value = $this->native_snapshot($type, $statement->value, $statement->conversion);
				$this->commit_field($destination(), $value, field_lifetime::replace);
			});
			return;
		}
		if ($target->type_def() instanceof boxed_type_definition && ($target instanceof ast_name_expression || $target->key_write_root === null)) {
			$this->with_field_write_destination($target, $selection, function (\Closure $destination) use ($statement, $target) {
				$value = $this->boxed_input($target->type_def(), $statement->value, $statement->conversion);
				$this->function->define(scalar_opcode::box_assign, [$destination(), $value]);
			});
			return;
		}
		if ($target instanceof ast_field_expression && ($kind = Lowered_Declarations::sequence_handle($type)) !== null) {
			$conversion = $statement->conversion;
			if (!self::owner_slot_conversion($kind, $conversion)) Scalar_Lowering::unsupported($statement);
			$this->with_field_write_destination($target, $selection, function (\Closure $destination) use ($statement, $kind, $conversion) {
				$acquired = $this->owner_snapshot($kind, $statement->value, $conversion);
				$this->function->instructions[] = lowered_owner_write::publish($destination(), false, $acquired, consume: true);
			});
			return;
		}
		$carrier = $this->carrier_name($target->type_def());
		$scalar = Lowered_Declarations::scalar_storage($type) !== null;
		if ($carrier === null && carrier_storage::of($target->type_def()) !== carrier_storage::nullable_text && !$scalar && $statement->conversion !== value_conversion::identity
			&& !($type->scalar_kind() === value_kind::string && $statement->conversion === (value_conversion::EXTRACT | value_conversion::identity))
			&& !($type->scalar_kind() === value_kind::string && self::box_kind($statement->value->type_def()) !== null
				&& in_array($statement->conversion, [value_conversion::unbox_typed, value_conversion::unbox_assignment], true))
			&& !($statement->conversion === value_conversion::empty_owner && Resolved_Value::storage_mode($target->type_def()) === value_storage_mode::shared)
			&& !(in_array($statement->conversion, [value_conversion::owner_view, value_conversion::require_owner, value_conversion::require_owner_view], true)
			&& Resolved_Value::storage_mode($target->type_def()) === value_storage_mode::shared && Resolved_Value::storage_mode($statement->value->type_def()) === value_storage_mode::shared
			&& in_array($target->type_def()->payload->declaration->kind, [record_kind::class_type, record_kind::interface_type], true))) Scalar_Lowering::unsupported($statement);
		if ($type instanceof dense_storage_type && ($type instanceof buffer_type_definition || self::nested_sequence($type) || Lowered_Declarations::sequence_handle($type->element_type) !== null
			|| $type->element_type instanceof record_type_definition || self::native_integer_hash($type->element_type) === builtin_drop::hash_string)) {
			$this->with_field_write_destination($target, $selection, function (\Closure $destination) use ($statement, $type) {
				$value = $statement->transfer ? $this->reference($statement->value) : $this->owned_sequence_value($type, $statement->value);
				$this->function->instructions[] = new lowered_sequence_assignment(sequence_assignment::move, $this->sequence_type($type), $destination(), $value);
			});
			return;
		}
		if (self::string_hash($target->type_def())) {
			$this->with_field_write_destination($target, $selection, function (\Closure $destination) use ($statement, $type) {
				$value = $this->opaque_slot($type);
				$this->write_native_value($value, $type, $statement->value, $statement->conversion);
				$this->function->define(scalar_opcode::collection_assign, [$destination(), $value]);
			});
			return;
		}
		$storage = lowered_weak_hash::from_type($type) ?? lowered_hash_storage::tryFrom(self::application_hash_field($type) ?? '');
		$hash = $storage !== null ? builtin_drop::from($storage->value) : (self::word_hash_storage($type) ?? self::record_hash($type));
		if ($hash !== null) {
			$this->with_field_write_destination($target, $selection, function (\Closure $destination) use ($statement, $type, $hash, $storage) {
				$value = $this->hash_snapshot($type, $hash, $statement->value);
				$write = $storage !== null ? scalar_opcode::hash_take
					: (in_array($hash, [builtin_drop::hash_record, builtin_drop::hash_record_string], true) ? scalar_opcode::collection_move_replace : scalar_opcode::collection_assign);
				$this->function->define($write, [$destination(), $value]);
			});
			return;
		}
		if (vector_storage_kind::of($type) === vector_storage_kind::integers || Lowered_Declarations::managed_record($type)) {
			$this->with_field_write_destination($target, $selection, function (\Closure $destination) use ($statement, $type) {
				if (vector_storage_kind::of($type) === vector_storage_kind::integers) {
					$value = $this->function->place('vector');
					$this->initialize_vector($value, $statement->value);
					$this->function->define(scalar_opcode::collection_assign, [$destination(), $value]);
				} else {
					$this->assign_record($statement, $destination);
				}
			});
			return;
		}
		if (carrier_storage::of($type) === carrier_storage::nullable_text || $type->scalar_kind() === value_kind::string || vector_storage_kind::of($type) === vector_storage_kind::strings) {
			$this->with_field_write_destination($target, $selection, function (\Closure $destination) use ($statement, $type) {
				if (carrier_storage::of($type) === carrier_storage::nullable_text) {
					$value = $this->native_value_slot('nullable_string');
					$this->write_nullable_string($value, $statement->value, $statement->conversion);
					$place = $destination();
					$this->function->instructions[] = new lowered_nullable_string_write($place, $value);
					return;
				}
				if ($type->scalar_kind() === value_kind::string) {
					$this->replace_string($destination, $statement->value, $statement->conversion, $statement->replacement);
					return;
				}
				$value = $this->string_vector_operand($statement->value, false);
				$this->function->define(scalar_opcode::collection_assign, [$destination(), $value]);
			});
			return;
		}
		if (Lowered_Declarations::shared_slot($type) && $target instanceof ast_name_expression && $target->declaration() instanceof ast_global_declaration) {
			$this->with_field_write_destination($target, $selection, function (\Closure $destination) use ($statement) {
				$acquired = $this->shared_argument($statement->value, $statement->conversion);
				$this->function->instructions[] = lowered_owner_write::publish($destination(), false, $acquired, consume: true);
			});
			return;
		}
		$rhs = fn() => match (true) {
			$carrier !== null => $this->carrier_value($carrier, $statement->value, $statement->conversion),
			$scalar => $this->word_operand($type, $statement->value, $statement->conversion),
			default => $this->value($statement->value),
		};
		$this->with_field_write_destination($target, $selection, function (\Closure $destination) use ($rhs) {
			$value = $rhs();
			$this->function->store($destination(), $value);
		}, scoped: $selection === field_write_selection::retain_before_rhs);
	}

	/** Keep the selected destination live while staging the RHS and committing the store. */
	private function with_field_write_destination(ast_storage_root $target, field_write_selection $selection, \Closure $write, bool $scoped = true): void
	{
		$assign = function () use ($target, $selection, $write) {
			if ($selection === field_write_selection::reproject_after_suspend) {
				if (!$target instanceof ast_field_expression) throw new \LogicException('Expected a retained instance-field write');
				$owner = $this->owner_snapshot(builtin_drop::shared, $target->receiver);
				// Check the selected receiver before the RHS, then use its retained slot after resumption.
				$this->function->instructions[] = new lowered_owner_require($owner);
				$layout = $this->declarations->layout($target->field_record, $this->function, true);
				$write(fn() => $this->function->field($this->function->require_owner($owner, $layout), $target->field));
				return;
			}
			$selected = match ($selection) {
				field_write_selection::before_rhs => $this->assignable_place($target),
				field_write_selection::retain_before_rhs => $this->collection_place($target),
				field_write_selection::after_rhs => null,
			};
			$write(fn() => $selected ?? $this->reference($target));
		};
		if ($scoped) $this->scoped($assign);
		else $assign();
	}

	/** Convert the RHS and commit one store in the approved receiver order. */
	private function assign_prepared_field(ast_field_assignment $statement, ast_field_expression $field): void
	{
		$type = $field->type_def();
		$string = $type->scalar_kind() === value_kind::string;
		$selection = $field->write_selection;
		$this->with_field_write_destination($field, $selection, function (\Closure $destination) use ($statement, $type, $string) {
			if ($string) {
				$this->replace_string($destination, $statement->value, $statement->conversion, $statement->replacement);
			} else {
				$value = $this->word_operand($type, $statement->value, $statement->conversion);
				$this->function->store($destination(), $value);
			}
		}, scoped: $string || $field->writes_inline_element() || $selection === field_write_selection::retain_before_rhs);
	}

	/** Give the local one cleanup action after acquiring its initial reference. */
	private function owner_local(ast_local_declaration $s): void
	{
		$type = Resolved_Value::record_owner($s->type_def());
		$kind = $type === null ? builtin_drop::shared : Lowered_Declarations::owner_kind($type);
		$this->locals[spl_object_id($s)] = $this->owner_snapshot($kind, $s->initializer, $s->initialization(),
			scope_source: self::ownership_temporary($s->initializer));
	}

	/** Keep the incoming owner independent of any reentrant replacement during retirement.
	 * @param list<ast_storage_write> $steps */
	private function indexed_owner_result(ast_index_assignment $write, ast_index_expression $target, array $steps,
		?\Closure $after, ?lowered_label $missing = null, bool $truth = false, ?lowered_label $false = null): scalar_place
	{
		$out = $this->empty_shared_slot();
		$this->scoped(function () use ($write, $target, $steps, $after, $missing, $truth, $false, $out) {
			$receiver = $target->receiver;
			$type = $receiver->member_type();
			$store = $write->collection_call;
			if ($store) $select = $this->collection_destination($receiver);
			elseif ($write->prepared_root !== null) $select = $this->nested_collection_selector($receiver, $write->prepared_root);
			else {
				$base = $this->collection_place($receiver);
				$select = static fn() => $base;
			}
			$key = $this->hash_key($target->index);
			$hash = self::owner_hash_kind($type) !== null;
			$checked = $missing !== null || $false !== null;
			if ($checked) $this->scoped(function () use ($select, $store, $target, $key, $truth, $missing, $hash, $type, $false) {
				$table = $select();
				if ($store) $old = $this->provider_slot($table, $target, $key, $truth ? null : $missing);
				elseif ($hash) {
					if ($missing !== null && !$truth) $this->branch_absent($this->function->define(scalar_opcode::hash_has, [$table, $key]), $missing);
					$old = $this->empty_shared_slot();
					$this->function->define(scalar_opcode::hash_read, [$table, $key, $old]);
				} else {
					$old = $this->function->temporary_place('shared');
					$this->sequence_op(sequence_action::select, $type, $table, $old, $key);
				}
				if ($missing !== null) $this->test_destination($target, $old, $missing, $truth);
				if ($false !== null) $this->test_destination($target, $old, $false, true);
			});
			foreach ([$write, ...$steps] as $i => $step) {
				$conversion = $i === 0 ? $store?->conversion(1) ?? $step->conversion() : $step->conversion();
				$this->assign_owner($out, $step->value, $conversion);
				$table = $select();
				if ($store) {
					if ($checked && $target->position_probe !== null) $this->provider_slot($table, $target, $key);
					$this->emit_bound_call($store, $this->published_direct_signature($store), null, $table, null, null, [$key, $out]);
				} elseif ($hash) {
					if ($checked) $this->scoped(fn() => $this->function->define(scalar_opcode::hash_read, [$table, $key, $this->empty_shared_slot()]));
					$this->function->define(scalar_opcode::hash_set, [$table, $key, $out]);
				} else $this->sequence_op(sequence_action::set, $type, $table, $out, $key);
				$checked = true;
				if ($after !== null) $after($i, $out);
			}
		});
		return $out;
	}

	/** Replace a local or borrowed owner slot after the prepared check succeeds. */
	private function assign_owner(scalar_place $slot, ast_expression $value, int $conversion /** uint16 */): void
	{
		if (self::requires_owner($conversion)) {
			$this->scoped(function () use ($slot, $value, $conversion) {
				$acquired = $this->owner_snapshot(builtin_drop::from($slot->type), $value, $conversion);
				$this->function->instructions[] = lowered_owner_write::publish($slot, false, $acquired, consume: true);
			});
		} elseif (self::ownership_temporary($value)) $this->scoped(fn() => $this->write_owner($slot, $value, false));
		else $this->write_owner($slot, $value, false);
	}

	/** Field and computed observer operands may own temporaries until the full expression ends. */
	private static function ownership_temporary(ast_expression $expression): bool
	{
		return $expression instanceof ast_ownership_expression && $expression->operation !== 'move'
			&& !$expression->operand instanceof ast_name_expression && !$expression->operand instanceof ast_this_expression;
	}

	/** Stage an owner and apply any required presence check after registering cleanup. */
	private function owner_snapshot(builtin_drop $kind, ast_expression $value, int $conversion /** uint16 */ = value_conversion::identity,
		bool $scope_source = false): scalar_place
	{
		$slot = $this->function->place($kind->value);
		if ($scope_source) $this->function->instructions[] = lowered_owner_write::publish($slot, true);
		else $this->write_owner($slot, $value, true);
		$this->function->instructions[] = new lowered_cleanup_local($kind, $slot);
		++$this->next_guard;
		if ($scope_source) $this->scoped(fn() => $this->write_owner($slot, $value, false));
		if (self::requires_owner($conversion)) $this->function->instructions[] = new lowered_owner_require($slot);
		return $slot;
	}

	/** Borrow a selected slot or guard a produced handle through its observation. */
	private function owner_read_place(ast_expression $value, builtin_drop $kind): scalar_place
	{
		if (($selected = $this->selected_operand($value)) !== null) return $selected;
		$borrow = $value instanceof ast_name_expression || $value instanceof ast_field_expression
			|| ($value instanceof ast_call_expression && $value->reference_origin() !== null)
			|| ($value instanceof ast_index_expression && $value->receiver->type_def() instanceof vector_type_definition
				&& $value->receiver->member_borrow === null);
		return $borrow ? $this->reference($value) : $this->owner_snapshot($kind, $value);
	}

	/** Strong application handles use the owner slot presence operation. */
	public static function uses_owner_presence(type_definition $type): bool
	{
		return $type instanceof presence_test_type && carrier_storage::of($type) === carrier_storage::owner;
	}

	/** Both required-owner conversions check presence before exposing the acquired handle. */
	private static function requires_owner(int $conversion /** uint16 */): bool
	{
		return $conversion === value_conversion::require_owner || $conversion === value_conversion::require_owner_view;
	}

	/** Shared and weak storage can keep the prepared view without changing the owner pointer. */
	private static function owner_slot_conversion(?builtin_drop $kind, int $conversion /** uint16 */): bool
	{
		return $kind !== null && ($conversion === value_conversion::identity || $conversion === value_conversion::owner_view
			|| ($kind === builtin_drop::shared && ($conversion === value_conversion::empty_owner || self::requires_owner($conversion))));
	}

	/** Hold the converted handle through subsequent operands and fail before publication if required. */
	private function shared_argument(ast_expression $source, int $conversion): scalar_place
	{
		return $this->owner_snapshot(builtin_drop::shared, $source, $conversion);
	}

	private function owner_tracks_completion(scalar_place $slot): bool
	{
		if ($slot->type !== 'shared' || !$this->requirements?->provides('owner-completion-v2')) return false;
		$this->requirements->need('owner-completion-v2', 'shared construction');
		return true;
	}

	/** Publish the new owner only after its complete payload has been initialized. */
	private function initialize_owned_fields(scalar_place $slot, record_type_definition $type, lowered_layout $layout, bool $initialize, ast_keyed_collection_expression|ast_collection_expression|null $source = null): void
	{
		$this->register_owned_layout($layout);
		if ($initialize) $this->function->instructions[] = lowered_owner_write::publish($slot, true);
		$this->scoped(function () use ($slot, $layout, $type, $source) {
			$values = $source === null ? [] : $this->record_arguments($type, $source, $source->record_call);
			$tmp = $this->function->place($slot->type);
			$tracks_completion = $this->owner_tracks_completion($tmp);
			$this->function->instructions[] = new lowered_owner_write($tmp, owner_opcode::allocate, null, null, true,
				allocated_type: $this->allocated_type($type), default_layout: $layout, constructing: $tracks_completion);
			$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::from($tmp->type), $tmp);
			++$this->next_guard;
			$this->initialize_fields($this->function->require_owner($tmp, $layout), $type, $values, heap: true);
			$drop = $this->declarations->destructors[$type->declaration->name()] ?? null;
			if ($drop !== null) $this->function->destructors[$drop->record] = $drop;
			if ($drop !== null || $tracks_completion) {
				$this->function->instructions[] = new lowered_owner_constructed($tmp, $drop, $this->allocated_type($type));
			}
			$this->function->instructions[] = lowered_owner_write::publish($slot, false, $tmp, consume: true);
		});
	}

	/** Determine the source, retain policy and the concrete payload's destructor. */
	private function write_owner(scalar_place $slot, ast_expression $e, bool $initialize): void
	{
		$lookup = $e instanceof ast_index_expression ? $e->collection_call : $e;
		if ($lookup instanceof ast_call_expression && ($plan = $lookup->runtime_binding()) instanceof prepared_map_lookup) {
			if ($initialize) $this->function->instructions[] = lowered_owner_write::publish($slot, true);
			$this->map_read($plan, $slot);
			return;
		}
		if (self::buffer_read($e)) {
			if ($initialize) $this->function->instructions[] = lowered_owner_write::publish($slot, true);
			$this->buffer_operation($e, $slot);
			return;
		}
		if ($e instanceof prepared_mutation && $slot->type === 'shared') {
			// Retiring the previous owner can write the same destination again. Keep the incoming snapshot.
			$incoming = $this->mutation_snapshot($e, function (scalar_place $target, $write) {
				$conversion = $write->conversion();
				$value = $this->owner_snapshot(builtin_drop::shared, $write->value, $conversion);
				$this->function->instructions[] = lowered_owner_write::publish($target, false, $value);
				return $value;
			});
			$this->function->instructions[] = lowered_owner_write::publish($slot, $initialize, $incoming, consume: true);
			return;
		}
		if ($e instanceof ast_this_expression && $this->receiver_control !== null) {
			$this->function->instructions[] = lowered_owner_write::publish($slot, $initialize, $this->receiver_control);
			return;
		}
		if ($this->guarded_receivers && ($selected = $this->guarded_receivers[spl_object_id($e)] ?? null) !== null) {
			$this->function->instructions[] = lowered_owner_write::publish($slot, $initialize, $selected);
			return;
		}
		$e = $this->awaited_operand($e);
		$selected = $this->selected_operand($e);
		if ($selected !== null || $e->type_def() instanceof aggregate_result_type_definition) {
			$this->function->instructions[] = lowered_owner_write::publish($slot, $initialize, $selected ?? $this->checked_record_payload($e));
			return;
		}
		if ($slot->type === 'shared' && $e instanceof ast_binary_expression && $e->operator === binary_operator::coalesce
			&& $e->left instanceof ast_index_expression && $e->left->coalescing_lookup !== null && self::owner_hash_kind($e->left->receiver->type_def()) !== null) {
			$this->begin_flow();
			$this->coalesce_hash_owner($slot, $e, $initialize);
			return;
		}
		if ($e instanceof ast_binary_expression && $e->operator === binary_operator::coalesce
			&& (Resolved_Value::is_strong_owner($e->type_def()) || $e->type_def() instanceof stored_callable_source)) {
			if ($e->left instanceof ast_index_expression && $e->left->coalescing_lookup !== null) Scalar_Lowering::unsupported($e);
			$this->write_owner_fallback($slot, $e->left, $e->right, $e->right_conversion, $initialize);
			return;
		}
		if ($e instanceof ast_ternary_expression && $e->when_true === null
			&& Resolved_Value::is_strong_owner($e->type_def()) && Resolved_Value::is_strong_owner($e->condition->type_def())) {
			$this->write_owner_fallback($slot, $e->condition, $e->when_false, $e->false_conversion, $initialize);
			return;
		}
		if (($e instanceof ast_match_expression && in_array($slot->type, ['shared', 'weak'], true))
			|| ($e instanceof ast_ternary_expression && $e->when_true !== null && Lowered_Declarations::handle($e->type_def()))) {
			if ($initialize) $this->function->instructions[] = lowered_owner_write::publish($slot, true);
			$this->write_conditional($e, fn(ast_expression $arm, int $conversion) => $this->write_owner_arm($slot, $arm, $conversion));
			return;
		}
		if ($e instanceof ast_nullsafe_member && (Resolved_Value::storage_mode($e->type_def()) === value_storage_mode::shared || $e->type_def() instanceof owned_callable_type)) {
			$selected = $this->function->place('shared');
			$this->function->instructions[] = lowered_owner_write::publish($selected, true);
			$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::shared, $selected);
			++$this->next_guard;
			$this->with_present_receiver($e, fn() => $this->write_owner($selected, $e->operand, false));
			$this->function->instructions[] = lowered_owner_write::publish($slot, $initialize, $selected, consume: true);
			return;
		}
		$source = $drop = $initial = $allocated = null;
		if ($e instanceof ast_index_expression && $e->receiver->member_borrow !== null
			&& ($kind = self::owner_optional($e->receiver->type_def())) !== null) {
			if ($initialize) $this->function->instructions[] = lowered_owner_write::publish($slot, true);
			$this->scoped(function () use ($e, $slot, $kind) {
				$optional = $this->optional_operand($e->receiver, $kind, value_conversion::identity);
				$key = $this->hash_key($e->index);
				$payload = $this->optional_collection_payload($optional);
				$type = $e->receiver->member_type();
				if ($type instanceof vector_type_definition) {
					$element = $this->function->temporary_place('shared');
					$this->sequence_op(sequence_action::select, $type, $payload, $element, $key);
					$this->function->instructions[] = lowered_owner_write::publish($slot, false, $element);
				} else $this->function->define(scalar_opcode::hash_read, [$payload, $key, $slot]);
			});
			return;
		}
		if ($e instanceof ast_index_expression && $e->receiver->type_def() instanceof vector_type_definition && Lowered_Declarations::sequence_handle($e->type_def()) !== null) {
			$this->function->instructions[] = lowered_owner_write::publish($slot, $initialize, $this->sequence_source($e));
			return;
		}
		if ($e instanceof ast_call_expression && $e->runtime_binding()?->name() === 'hash_get_or_null'
			&& self::owner_hash_kind($e->arguments[0]->type_def()) !== null) {
			if ($initialize) $this->function->instructions[] = lowered_owner_write::publish($slot, true);
			$this->scoped(function () use ($e, $slot) {
				$selected = $this->function->place('shared');
				$this->function->instructions[] = lowered_owner_write::publish($selected, true);
				$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::shared, $selected);
				++$this->next_guard;
				$table = $this->hash_lookup_receiver($e->arguments[0]);
				$this->function->define(scalar_opcode::hash_probe, [$table, $this->hash_key($e->arguments[1]), $selected]);
				$this->function->instructions[] = lowered_owner_write::publish($slot, false, $selected, consume: true);
			});
			return;
		}
		if ($e instanceof ast_call_expression && ($map = self::weak_lookup($e)) !== null) {
			if ($initialize) $this->function->instructions[] = lowered_owner_write::publish($slot, true);
			$this->weak_identity_call($e, $map, $slot);
			return;
		}
		if ($e instanceof ast_call_expression && ($cache = $e->receiver?->type_def()) instanceof weak_hash_type
			&& $e->runtime_binding() === $cache->runtime_method('lock')) {
			if ($initialize) $this->function->instructions[] = lowered_owner_write::publish($slot, true);
			$this->scoped(function () use ($e, $slot) {
				$table = $this->collection_place($e->receiver);
				$this->function->define(scalar_opcode::hash_lock, [$table, $this->hash_key($e->arguments[0]), $slot]);
			});
			return;
		}
		if ($e instanceof ast_index_expression && $e->receiver->type_def() instanceof hash_type_definition && ($e->type_def() instanceof owned_callable_type || self::owner_hash_kind($e->receiver->type_def()) !== null || lowered_weak_hash::from_type($e->receiver->type_def()) !== null)) {
			if ($initialize) $this->function->instructions[] = lowered_owner_write::publish($slot, true);
			$this->hash_read_into($e, $slot);
			return;
		}
		if ($e instanceof ast_callable_reference) {
			$this->owned_function_reference($slot, $e, $initialize);
			return;
		}
		if ($e instanceof ast_name_expression && $e->type_def() instanceof lexical_callable_source) {
			$this->write_lexical_callable($slot, $e, $initialize);
			return;
		}
		if ($e instanceof ast_lambda_expression) {
			$this->owned_closure($slot, $e, $initialize);
			return;
		}
		if ($e instanceof ast_object_access_expression && !$e->test) {
			if ($initialize) $this->function->instructions[] = lowered_owner_write::publish($slot, true);
			$this->scoped(function () use ($e, $slot) {
				$selected = $this->owner_snapshot(builtin_drop::shared, $e->operand);
				$this->object_access($e, $selected, null);
				$this->function->instructions[] = lowered_owner_write::publish($slot, false, $selected, consume: true);
			});
			return;
		}
		if ($e instanceof ast_call_expression && Lowered_Declarations::handle($e->type_def()) && $e->reference_origin() === null
			&& ($e->runtime_binding() instanceof record_decode_function || $e->callable_binding()?->type_def() instanceof callback_type_definition
				|| $e->callable_binding()?->type_def() instanceof owned_callable_type
				|| $e->callable_binding()?->type_def() instanceof lambda_type_definition
				|| ($e->qualifier === call_qualifier::stored_value && $e->receiver->type_def() instanceof owned_callable_type)
				|| ($e->has_direct_signature() && ($e->implementation() instanceof ast_function_declaration || $e->implementation() instanceof generic_call_binding)))) {
			if ($initialize) {
				$this->function->instructions[] = lowered_owner_write::publish($slot, true);
				$this->scoped(fn() => $this->call($e, $slot));
			} else $this->scoped(function () use ($e, $slot) {
				$source = $this->owner_snapshot(builtin_drop::from($slot->type), $e);
				$this->function->instructions[] = lowered_owner_write::publish($slot, false, $source, consume: true);
			});
			return;
		}
		if (($e instanceof ast_keyed_collection_expression || $e instanceof ast_collection_expression) && $e->record_call !== null
			&& Resolved_Value::storage_mode($e->type_def()) === value_storage_mode::shared) {
			$record = Resolved_Value::record_owner($e->type_def())->payload;
			if (($constructor = $record->constructor()) !== null) {
				$this->construct_owner($slot, $e->record_call, $constructor, $initialize);
				return;
			}
			$layout = $this->declarations->layout($record, $this->function, true);
			if ($layout->needs_owner_initialization() || $record->declaration->method('__destruct') !== null) {
				$this->initialize_owned_fields($slot, $record, $layout, $initialize, $e);
				return;
			}
			if (!$layout->scalar_fields_only($this->function->layouts)) Scalar_Lowering::unsupported($e);
			$initial = $this->function->place($layout->name);
			$this->initialize_record($initial, $e);
			$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::allocate, null, null, $initialize, $initial, $this->allocated_type($record));
			return;
		}
		if (($e instanceof ast_new_expression || $e instanceof ast_call_expression && $e->constructed_record() !== null)
			&& Resolved_Value::is_strong_owner($e->type_def())) {
			$type = Resolved_Value::payload($e->type_def());
			$record = $type->declaration;
			$layout = null;
			if (Lowered_Declarations::nested_drop_value($type)) {
				$layout = $this->declarations->layout($type, $this->function, true);
				if (!$layout->owned_subobjects) Scalar_Lowering::unsupported($e);
			}
			if (($constructor = $record->definition->constructor()) !== null) {
				$this->construct_owner($slot, $e, $constructor, $initialize);
				return;
			}
			$drop = $this->declarations->destructors[$record->name()] ?? null;
			if ($drop !== null) $this->function->destructors[$drop->record] = $drop;
			// The private unique proof needs the concrete layout even when the payload is fieldless.
			$private = $slot->type === 'unique' && $this->requirements?->provides('private-exact-unique');
			if ($private || $drop === null || $drop->needs_receiver() || array_any($record->methods,
				static fn(ast_function_declaration $method): bool => $method->has_receiver() && !$method->is_destructor())) {
				$layout ??= $this->declarations->layout($type, $this->function, true);
				if ($layout->needs_owner_initialization()) {
					$this->initialize_owned_fields($slot, $type, $layout, $initialize);
					return;
				}
				$initial = $this->function->place($layout->name);
				$layout = $this->function->layouts[$initial->type];
				if ($drop !== null) $this->function->owned_layouts[$layout->name] = $layout;
				$this->initialize_fields($initial, $type, []);
			}
			$allocated = $this->allocated_type($record->definition);
			$op = owner_opcode::allocate;
		} elseif ($e instanceof ast_ownership_expression) {
			if ($e->operation === 'move') {
				$this->function->instructions[] = lowered_owner_write::publish($slot, $initialize, $this->reference($e->operand), consume: true);
				return;
			}
			$op = match ($e->operation) {
				'lock' => owner_opcode::lock,
				'weak' => owner_opcode::observe,
			};
			$operand = $e->operand;
			if ($op === owner_opcode::observe && $operand instanceof ast_this_expression && $this->receiver_control !== null) {
				$this->function->instructions[] = new lowered_owner_write($slot, $op, $this->receiver_control, null, $initialize);
				return;
			}
			if ($op === owner_opcode::observe && self::error_type($operand->type_def()) === 'exception') {
				if ($initialize) $this->function->instructions[] = lowered_owner_write::publish($slot, true);
				$this->scoped(function () use ($slot, $operand) {
					$source = $this->error_value($operand, 'exception');
					if (Resolved_Value::storage_mode($operand->type_def()) === value_storage_mode::shared
						&& $this->requirements?->provides('authored-derived-exception')) {
						$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::observe, $source, null, false);
					} else $this->function->define(scalar_opcode::error_observe, [$slot, $source]);
				});
				return;
			}
			$source = match ($op) {
				owner_opcode::observe => $this->owner_read_place($operand, builtin_drop::shared),
				owner_opcode::lock => $this->owner_read_place($operand, builtin_drop::weak),
			};
		} elseif (($e instanceof ast_name_expression || $e instanceof ast_field_expression || ($e instanceof ast_call_expression && $e->reference_origin() !== null)) && Lowered_Declarations::handle($e->type_def())) {
			$this->function->instructions[] = lowered_owner_write::publish($slot, $initialize, $this->reference($e));
			return;
		} else {
			if ($e->type_def()->scalar_kind() === value_kind::null) $this->value($e);
			elseif (!$e instanceof ast_struct_default) Scalar_Lowering::unsupported($e);
			$this->function->instructions[] = lowered_owner_write::publish($slot, $initialize);
			return;
		}
		$this->function->instructions[] = new lowered_owner_write($slot, $op, $source, $drop, $initialize, $initial, $allocated);
	}

	/** Preserve the observed left owner until a needed fallback has completed. */
	private function write_owner_fallback(scalar_place $slot, ast_expression $left, ast_expression $right,
		int $conversion /** uint16 */, bool $initialize): void
	{
		$this->begin_flow();
		$selected = $this->owner_snapshot(builtin_drop::from($slot->type), $left);
		$this->short_selection($this->slot_presence($selected, carrier_storage::owner),
			null, fn() => $this->write_owner_arm($selected, $right, $conversion));
		$this->function->instructions[] = lowered_owner_write::publish($slot, $initialize, $selected, consume: true);
	}

	/** An admitted shared view keeps the erased control pointer. Check required conversions before writing. */
	private function write_owner_arm(scalar_place $slot, ast_expression $arm, int $conversion /** uint16 */): void
	{
		if ($arm->completion() === return_behavior::no_continuation) {
			$this->discard_expression($arm);
		} elseif (self::requires_owner($conversion)) {
			$acquired = $this->shared_argument($arm, $conversion);
			$this->function->instructions[] = lowered_owner_write::publish($slot, false, $acquired, consume: true);
		} elseif (self::owner_slot_conversion(builtin_drop::from($slot->type), $conversion)) {
			$this->write_owner($slot, $arm, false);
		} else Scalar_Lowering::unsupported($arm);
	}
}
