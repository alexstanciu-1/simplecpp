<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Each operation produces one owned strong or weak reference, including an empty result. */
enum owner_opcode: string
{
	case empty = 'empty';
	case allocate = 'allocate';
	case retain = 'retain';
	case take = 'take';
	case observe = 'observe';
	case lock = 'lock';
}

/** Construct an ownership slot. Assignment publishes the new control before releasing the old one. */
final readonly class lowered_owner_write implements lowered_operation
{
	public function __construct(public scalar_place $slot, public owner_opcode $op, public ?scalar_place $source,
		public ?lowered_destructor $drop, public bool $initialize, public ?scalar_place $initial_value = null, public ?string $allocated_type = null, public ?lowered_layout $default_layout = null)
	{
	}

	public function may_throw(): bool
	{
		return $this->op === owner_opcode::allocate;
	}
}

/** Arm the authored drop only after the constructor returned normally. */
final readonly class lowered_owner_constructed implements lowered_operation
{
	public function __construct(public scalar_place $owner, public lowered_destructor $drop)
	{
	}

	public function may_throw(): bool
	{
		return false;
	}
}

/** Select the payload place, raising the standard empty-owner error on an empty handle. */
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

/** Resolve handle acquisition from prepared operand types and activate cleanup after success. */
trait Lowered_Owners
{
	/** Replace an already constructed native field. */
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

	/** Computed shared receivers hold their selected payload across RHS evaluation.
	 * Ordinary assignment resolves its destination after evaluating the RHS.
	 */
	private function assign_field(ast_field_assignment $statement): void
	{
		$target = $statement->target;
		$type = $target->type_def();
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
					self::narrow_integer($type) => $this->word_operand($type, $statement->value, $statement->conversion),
					$type === type_uint8::instance() => $this->byte_operand($statement->value, $statement->conversion),
					$type === type_float64::instance() || $statement->conversion !== value_conversion::identity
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
		$selection = $statement->retain_selected_owner ? field_write_selection::retain_before_rhs : field_write_selection::after_rhs;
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
		if (self::stored_native_handle($type) || $type instanceof type_vector_bool_t || $type instanceof type_nullable_process_channel || $type instanceof type_nullable_vector_string || self::nullable_hash($type)) {
			$this->with_field_write_destination($target, $selection, function (\Closure $destination) use ($statement, $type) {
				$value = $this->opaque_slot($type);
				$this->write_native_value($value, $type, $statement->value, $statement->conversion);
				$this->function->define(scalar_opcode::collection_assign, [$destination(), $value]);
			});
			return;
		}
		if (($kind = self::box_kind($target->type_def())) !== null && ($target instanceof ast_name_expression || $target->key_write_root === null)) {
			$this->with_field_write_destination($target, $selection, function (\Closure $destination) use ($statement, $kind) {
				$value = $this->boxed_input($kind, $statement->value, $statement->conversion);
				$this->function->define(scalar_opcode::box_assign, [$destination(), $value]);
			});
			return;
		}
		if ($target instanceof ast_field_expression && ($kind = Lowered_Declarations::sequence_handle($type)) !== null) {
			$conversion = $statement->conversion;
			if ($conversion !== value_conversion::identity && $conversion !== value_conversion::owner_view
				&& !($kind === builtin_drop::shared && ($conversion === value_conversion::empty_owner || self::requires_owner($conversion)))) {
				Scalar_Lowering::unsupported($statement);
			}
			$this->with_field_write_destination($target, $selection, function (\Closure $destination) use ($statement, $kind, $conversion) {
				$acquired = $this->owner_snapshot($kind, $statement->value, $conversion);
				$this->function->instructions[] = new lowered_owner_write($destination(), owner_opcode::take, $acquired, null, false);
			});
			return;
		}
		$carrier = self::carrier_name($target->type_def());
		$scalar = Lowered_Declarations::scalar_storage($type) !== null;
		if ($carrier === null && !$target->type_def() instanceof type_nullable_string && !$scalar && $statement->conversion !== value_conversion::identity
			&& !($type === type_string::instance() && $statement->conversion === (value_conversion::EXTRACT | value_conversion::identity))
			&& !($type === type_string::instance() && self::box_kind($statement->value->type_def()) !== null
				&& in_array($statement->conversion, [value_conversion::unbox_typed, value_conversion::unbox_assignment], true))
			&& !($statement->conversion === value_conversion::empty_owner && $target->type_def() instanceof shared_record_type_definition)
			&& !(in_array($statement->conversion, [value_conversion::owner_view, value_conversion::require_owner, value_conversion::require_owner_view], true)
			&& $target->type_def() instanceof shared_record_type_definition && $statement->value->type_def() instanceof shared_record_type_definition
			&& in_array($target->type_def()->payload->declaration->kind, [record_kind::class_type, record_kind::interface_type], true))) Scalar_Lowering::unsupported($statement);
		if ($type instanceof vector_type_definition && (self::nested_sequence($type) || Lowered_Declarations::sequence_handle($type->element_type) !== null
			|| $type->element_type instanceof record_type_definition || self::native_integer_hash($type->element_type) === builtin_drop::hash_string)) {
			$this->with_field_write_destination($target, $selection, function (\Closure $destination) use ($statement, $type) {
				$value = $statement->transfer ? $this->reference($statement->value) : $this->sequence_snapshot($type, $statement->value);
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
		if ($type === type_vector_int64::instance() || Lowered_Declarations::managed_record($type)) {
			$this->with_field_write_destination($target, $selection, function (\Closure $destination) use ($statement, $type) {
				if ($type === type_vector_int64::instance()) {
					$value = $this->function->place('vector');
					$this->initialize_vector($value, $statement->value);
					$this->function->define(scalar_opcode::collection_assign, [$destination(), $value]);
				} else {
					$value = $this->record_source($statement->value);
					$this->copy_record($destination(), $value);
				}
			});
			return;
		}
		if ($type instanceof type_nullable_string || in_array($type, [type_string::instance(), type_vector_string::instance()], true)) {
			$this->with_field_write_destination($target, $selection, function (\Closure $destination) use ($statement, $type) {
				if ($type instanceof type_nullable_string) {
					$value = $this->native_value_slot('nullable_string');
					$this->write_nullable_string($value, $statement->value, $statement->conversion);
					$place = $destination();
					$this->function->instructions[] = new lowered_nullable_string_write($place, $value);
					return;
				}
				$string = $type === type_string::instance();
				$value = $string ? $this->string_operand($statement->value, $statement->conversion) : $this->string_vector_operand($statement->value, false);
				$place = $destination();
				if ($string) $this->function->instructions[] = new lowered_string_transfer(string_transfer::replace, $place, $value);
				else $this->function->define(scalar_opcode::collection_assign, [$place, $value]);
			});
			return;
		}
		if (Lowered_Declarations::shared_slot($type) && $target instanceof ast_name_expression && $target->declaration() instanceof ast_global_declaration) {
			$this->with_field_write_destination($target, $selection, function (\Closure $destination) use ($statement) {
				$acquired = $this->shared_argument($statement->value, $statement->conversion);
				$this->function->instructions[] = new lowered_owner_write($destination(), owner_opcode::take, $acquired, null, false);
			});
			return;
		}
		$rhs = fn() => match (true) {
			$carrier !== null => $this->carrier_value($carrier, $statement->value, $statement->conversion),
			$scalar => $this->scalar_field_operand($type, $statement->value, $statement->conversion),
			default => $this->value($statement->value),
		};
		$base = $target;
		while ($base instanceof ast_field_expression && $base->receiver->type_def() instanceof record_type_definition) $base = $base->receiver;
		if ($selection === field_write_selection::after_rhs
			&& !($base instanceof ast_field_expression && $base->receiver->type_def() instanceof record_handle_definition)) {
			$selection = field_write_selection::before_rhs;
		}
		$this->with_field_write_destination($target, $selection, function (\Closure $destination) use ($rhs) {
			$value = $rhs();
			$this->function->store($destination(), $value);
		}, scoped: $statement->retain_selected_owner);
	}

	/** Keep the selected destination live while staging the RHS and committing the store. */
	private function with_field_write_destination(ast_storage_root $target, field_write_selection $selection, \Closure $write, bool $scoped = true): void
	{
		$assign = function () use ($target, $selection, $write) {
			$selected = match ($selection) {
				field_write_selection::before_rhs => $this->reference($target),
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
		$string = $type === type_string::instance();
		$selection = $field->write_selection;
		$this->with_field_write_destination($field, $selection, function (\Closure $destination) use ($statement, $type, $string) {
			if ($string) {
				$value = $this->string_operand($statement->value, $statement->conversion);
				$this->store_string($destination(), $value, owned: false);
			} else {
				$value = $this->scalar_field_operand($type, $statement->value, $statement->conversion);
				$this->function->store($destination(), $value);
			}
		}, scoped: $string || $selection === field_write_selection::retain_before_rhs);
	}

	/** Give the local one cleanup action after acquiring its initial reference. */
	private function owner_local(ast_local_declaration $s): void
	{
		$kind = match (true) {
			$s->type_def() instanceof unique_record_type_definition => builtin_drop::unique,
			$s->type_def() instanceof weak_record_type_definition => builtin_drop::weak,
			default => builtin_drop::shared,
		};
		$this->locals[spl_object_id($s)] = $this->owner_snapshot($kind, $s->initializer, $s->initialization(),
			scope_source: self::ownership_temporary($s->initializer));
	}

	/** Replace a local or borrowed owner slot after the prepared check succeeds. */
	private function assign_owner(scalar_place $slot, ast_expression $value, int $conversion /** uint16 */): void
	{
		if (self::requires_owner($conversion)) {
			$this->scoped(function () use ($slot, $value, $conversion) {
				$acquired = $this->owner_snapshot(builtin_drop::from($slot->type), $value, $conversion);
				$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::take, $acquired, null, false);
			});
		} elseif (self::ownership_temporary($value)) $this->scoped(fn() => $this->write_owner($slot, $value, false));
		else $this->write_owner($slot, $value, false);
	}

	/** Computed ownership operands keep their snapshots until the full expression ends. */
	private static function ownership_temporary(ast_expression $expression): bool
	{
		if (!$expression instanceof ast_ownership_expression) return false;
		$operand = $expression->operand;
		$computed_call = $operand instanceof ast_call_expression && $operand->reference_origin() === null;
		return match ($expression->operation) {
			'weak' => $computed_call || $operand instanceof ast_new_expression,
			'lock' => $computed_call || $operand instanceof ast_ownership_expression,
			default => false,
		};
	}

	/** Stage an owner and apply any required presence check after registering cleanup. */
	private function owner_snapshot(builtin_drop $kind, ast_expression $value, int $conversion /** uint16 */ = value_conversion::identity,
		bool $scope_source = false): scalar_place
	{
		$slot = $this->function->place($kind->value);
		if ($scope_source) $this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::empty, null, null, true);
		else $this->write_owner($slot, $value, true);
		$this->function->instructions[] = new lowered_cleanup_local($kind, $slot);
		++$this->next_guard;
		if ($scope_source) $this->scoped(fn() => $this->write_owner($slot, $value, false));
		if (self::requires_owner($conversion)) $this->function->instructions[] = new lowered_owner_require($slot);
		return $slot;
	}

	/** Both required-owner conversions check presence before exposing the acquired handle. */
	private static function requires_owner(int $conversion /** uint16 */): bool
	{
		return $conversion === value_conversion::require_owner || $conversion === value_conversion::require_owner_view;
	}

	/** Hold the converted handle through subsequent operands and fail before publication if required. */
	private function shared_argument(ast_expression $source, int $conversion): scalar_place
	{
		return $this->owner_snapshot(builtin_drop::shared, $source, $conversion);
	}

	/** Publish the new owner only after its complete payload has been initialized. */
	private function initialize_owned_fields(scalar_place $slot, record_type_definition $type, lowered_layout $layout, bool $initialize, ast_keyed_collection_expression|ast_collection_expression|null $source = null): void
	{
		$this->register_owned_layout($layout);
		if ($initialize) $this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::empty, null, null, true);
		$this->scoped(function () use ($slot, $layout, $type, $source) {
			$values = $source === null ? [] : $this->record_arguments($type, $source, $source->record_call);
			$tmp = $this->function->place($slot->type);
			$this->function->instructions[] = new lowered_owner_write($tmp, owner_opcode::allocate, null, null, true, allocated_type: $this->allocated_type($type), default_layout: $layout);
			$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::from($tmp->type), $tmp);
			++$this->next_guard;
			$this->initialize_fields($this->function->require_owner($tmp, $layout), $type, $values);
			if ($layout->owned_subobjects && ($drop = $this->declarations->destructors[$type->declaration->name()] ?? null) !== null) {
				$this->function->destructors[$drop->record] = $drop;
				$this->function->instructions[] = new lowered_owner_constructed($tmp, $drop);
			}
			$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::take, $tmp, null, false);
		});
	}

	/** Determine the source, retain policy and the concrete payload's destructor. */
	private function write_owner(scalar_place $slot, ast_expression $e, bool $initialize): void
	{
		if ($e instanceof ast_this_expression && $this->receiver_control !== null) {
			$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::retain, $this->receiver_control, null, $initialize);
			return;
		}
		if ($this->guarded_receivers && ($selected = $this->guarded_receivers[spl_object_id($e)] ?? null) !== null) {
			$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::retain, $selected, null, $initialize);
			return;
		}
		$e = $this->awaited_operand($e);
		if ($slot->type === 'shared' && $e->type_def() instanceof record_result_type_definition
			&& $e->type_def()->payload_type instanceof shared_record_type_definition) {
			$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::retain,
				$this->checked_record_payload($e), null, $initialize);
			return;
		}
		if ($slot->type === 'shared' && $e instanceof ast_binary_expression && $e->operator === binary_operator::coalesce
			&& $e->left instanceof ast_index_expression && $e->left->coalescing_lookup !== null && self::owner_hash_kind($e->left->receiver->type_def()) !== null) {
			$this->begin_flow();
			$this->coalesce_hash_owner($slot, $e, $initialize);
			return;
		}
		if ($e instanceof ast_binary_expression && $e->operator === binary_operator::coalesce
			&& ($e->type_def() instanceof shared_record_type_definition || $e->type_def() instanceof unique_record_type_definition)) {
			if ($e->left instanceof ast_index_expression && $e->left->coalescing_lookup !== null) Scalar_Lowering::unsupported($e);
			$this->write_owner_fallback($slot, $e->left, $e->right, $e->right_conversion, $initialize);
			return;
		}
		if ($e instanceof ast_ternary_expression && $e->when_true === null
			&& (($e->condition->type_def() instanceof shared_record_type_definition && $e->type_def() instanceof shared_record_type_definition)
				|| $e->type_def() instanceof unique_record_type_definition)) {
			$this->write_owner_fallback($slot, $e->condition, $e->when_false, $e->false_conversion, $initialize);
			return;
		}
		if ((($e instanceof ast_match_expression || $e instanceof ast_ternary_expression) && Lowered_Declarations::shared_slot($e->type_def()))
			|| ($e instanceof ast_ternary_expression && $e->when_true !== null && in_array($slot->type, ['weak', 'unique'], true))) {
			if ($initialize) $this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::empty, null, null, true);
			$this->write_conditional($e, fn(ast_expression $arm, int $conversion) => $this->write_owner_arm($slot, $arm, $conversion));
			return;
		}
		if ($e instanceof ast_nullsafe_member && ($e->type_def() instanceof shared_record_type_definition || $e->type_def() instanceof owned_callable_type)) {
			$selected = $this->function->place('shared');
			$this->function->instructions[] = new lowered_owner_write($selected, owner_opcode::empty, null, null, true);
			$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::shared, $selected);
			++$this->next_guard;
			$this->with_present_receiver($e, fn() => $this->write_owner($selected, $e->operand, false));
			$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::take, $selected, null, $initialize);
			return;
		}
		$source = $drop = $initial = $allocated = null;
		if ($e instanceof ast_index_expression && $e->receiver->member_borrow !== null
			&& ($kind = self::owner_optional($e->receiver->type_def())) !== null) {
			if ($initialize) $this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::empty, null, null, true);
			$this->scoped(function () use ($e, $slot, $kind) {
				$optional = $this->optional_operand($e->receiver, $kind, value_conversion::identity);
				$key = $this->hash_key($e->index);
				$payload = $this->optional_collection_payload($optional);
				$type = $e->receiver->member_type();
				if ($type instanceof vector_type_definition) {
					$element = $this->function->temporary_place('shared');
					$this->sequence_op(sequence_action::select, $type, $payload, $element, $key);
					$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::retain, $element, null, false);
				} else $this->function->define(scalar_opcode::hash_read, [$payload, $key, $slot]);
			});
			return;
		}
		if ($e instanceof ast_index_expression && $e->receiver->type_def() instanceof vector_type_definition && Lowered_Declarations::shared_slot($e->type_def())) {
			$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::retain, $this->sequence_source($e), null, $initialize);
			return;
		}
		if ($e instanceof ast_call_expression && $e->runtime_binding()?->name() === 'hash_get_or_null'
			&& self::owner_hash_kind($e->arguments[0]->type_def()) !== null) {
			if ($initialize) $this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::empty, null, null, true);
			$this->scoped(function () use ($e, $slot) {
				$selected = $this->function->place('shared');
				$this->function->instructions[] = new lowered_owner_write($selected, owner_opcode::empty, null, null, true);
				$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::shared, $selected);
				++$this->next_guard;
				$source = $e->arguments[0];
				$table = $source instanceof ast_call_expression && $source->reference_origin() === null
					? $this->call($source) : $this->collection_place($source);
				if (!$table instanceof scalar_place) Scalar_Lowering::unsupported($source);
				$this->function->define(scalar_opcode::hash_probe, [$table, $this->hash_key($e->arguments[1]), $selected]);
				$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::take, $selected, null, false);
			});
			return;
		}
		if ($e instanceof ast_call_expression && ($map = $e->receiver?->type_def()) instanceof weak_key_map_type
			&& $e->runtime_binding() === $map->runtime_method('get')) {
			if ($initialize) $this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::empty, null, null, true);
			$this->scoped(function () use ($e, $slot) {
				$table = $this->collection_place($e->receiver);
				$key = $this->owner_snapshot(builtin_drop::shared, $e->arguments[0]);
				$this->function->define(scalar_opcode::hash_read, [$table, $key, $slot]);
			});
			return;
		}
		if ($e instanceof ast_call_expression && ($cache = $e->receiver?->type_def()) instanceof weak_hash_type
			&& $e->runtime_binding() === $cache->runtime_method('lock')) {
			if ($initialize) $this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::empty, null, null, true);
			$this->scoped(function () use ($e, $slot) {
				$table = $this->collection_place($e->receiver);
				$this->function->define(scalar_opcode::hash_lock, [$table, $this->hash_key($e->arguments[0]), $slot]);
			});
			return;
		}
		if ($e instanceof ast_index_expression && $e->receiver->type_def() instanceof hash_type_definition && ($e->type_def() instanceof owned_callable_type || self::owner_hash_kind($e->receiver->type_def()) !== null || lowered_weak_hash::from_type($e->receiver->type_def()) !== null)) {
			if ($initialize) $this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::empty, null, null, true);
			$this->hash_read_into($e, $slot);
			return;
		}
		if ($e instanceof ast_callable_reference) {
			$this->owned_function_reference($slot, $e, $initialize);
			return;
		}
		if ($e instanceof ast_lambda_expression) {
			$this->owned_closure($slot, $e, $initialize);
			return;
		}
		if ($e instanceof ast_object_access_expression && !$e->test) {
			if ($initialize) $this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::empty, null, null, true);
			$this->scoped(function () use ($e, $slot) {
				$selected = $this->owner_snapshot(builtin_drop::shared, $e->operand);
				$this->object_access($e, $selected, null);
				$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::take, $selected, null, false);
			});
			return;
		}
		if ($slot->type === 'shared' && $e instanceof ast_call_expression && $e->type_def() instanceof shared_record_type_definition
			&& ($e->callable_binding()?->type_def() instanceof owned_callable_type
				|| ($e->qualifier === call_qualifier::stored_value && $e->receiver->type_def() instanceof owned_callable_type))) {
			if ($initialize) {
				$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::empty, null, null, true);
				$this->call($e, $slot);
			} else $this->scoped(function () use ($e, $slot) {
				$source = $this->owner_snapshot(builtin_drop::shared, $e);
				$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::take, $source, null, false);
			});
			return;
		}
		if ($e instanceof ast_call_expression && Lowered_Declarations::handle($e->type_def()) && $e->reference_origin() === null
			&& ($e->callable_binding()?->type_def() instanceof callback_type_definition
				|| ($e->has_direct_signature() && $e->implementation() instanceof ast_function_declaration))) {
			if ($initialize) {
				$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::empty, null, null, true);
				$this->scoped(fn() => $this->call($e, $slot));
			} else $this->scoped(function () use ($e, $slot) {
				$source = $this->owner_snapshot(builtin_drop::from($slot->type), $e);
				$this->function->instructions[] = new lowered_owner_write($slot, $slot->type === 'unique' ? owner_opcode::take : owner_opcode::retain, $source, null, false);
			});
			return;
		}
		if (($e instanceof ast_keyed_collection_expression || $e instanceof ast_collection_expression) && $e->record_call !== null
			&& ($owner = $e->type_def()) instanceof shared_record_type_definition) {
			$record = $owner->payload;
			if (($constructor = $record->constructor()) !== null) {
				$this->construct_owner($slot, $e->record_call, $constructor, $initialize);
				return;
			}
			$layout = $this->declarations->layout($record, $this->function, true);
			if (($layout->has_native_fields() || in_array('shared', $layout->fields, true)) && $record->declaration->kind === record_kind::class_type && !$record->declaration->method('__destruct')) {
				$this->initialize_owned_fields($slot, $record, $layout, $initialize, $e);
				return;
			}
			if (!$layout->scalar_fields_only($this->function->layouts) || $record->declaration->method('__destruct') !== null) Scalar_Lowering::unsupported($e);
			$initial = $this->function->place($layout->name);
			$this->initialize_record($initial, $e);
			$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::allocate, null, null, $initialize, $initial, $this->allocated_type($record));
			return;
		}
		if (($e instanceof ast_new_expression || $e instanceof ast_call_expression && $e->constructed_record() !== null)
			&& ($e->type_def() instanceof shared_record_type_definition || $e->type_def() instanceof unique_record_type_definition)) {
			$record = $e->type_def()->payload->declaration;
			$type = $e->type_def()->payload;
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
			if ($drop === null || $drop->has_fields) {
				$layout ??= $this->declarations->layout($type, $this->function, true);
				if ($layout->has_native_fields()) {
					$this->initialize_owned_fields($slot, $type, $layout, $initialize);
					return;
				}
				$initial = $this->function->place($layout->name);
				$layout = $this->function->layouts[$initial->type];
				if ($drop !== null || in_array('shared', $layout->fields, true)) $this->function->owned_layouts[$layout->name] = $layout;
				$this->initialize_fields($initial, $type, []);
			}
			$allocated = $this->allocated_type($record->definition);
			$op = owner_opcode::allocate;
		} elseif ($e instanceof ast_ownership_expression) {
			$op = match ($e->operation) {
				'lock' => owner_opcode::lock,
				'weak' => owner_opcode::observe,
				'move' => owner_opcode::take,
			};
			$operand = $e->operand;
			if ($op === owner_opcode::observe && $operand instanceof ast_this_expression && $this->receiver_control !== null) {
				$this->function->instructions[] = new lowered_owner_write($slot, $op, $this->receiver_control, null, $initialize);
				return;
			}
			if ($op === owner_opcode::observe && self::error_type($operand->type_def()) === 'exception') {
				if ($initialize) $this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::empty, null, null, true);
				$this->scoped(fn() => $this->function->define(scalar_opcode::error_observe, [$slot, $this->error_value($operand, 'exception')]));
				return;
			}
			if ($op === owner_opcode::observe && $operand instanceof ast_index_expression
				&& self::owner_hash_kind($operand->receiver->type_def()) !== null) {
				if ($initialize) $this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::empty, null, null, true);
				$this->scoped(function () use ($slot, $operand) {
					$source = $this->owner_snapshot(builtin_drop::shared, $operand);
					$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::observe, $source, null, false);
				});
				return;
			}
			if ($op === owner_opcode::observe && ($operand instanceof ast_new_expression
				|| ($operand instanceof ast_call_expression && $operand->reference_origin() === null))) {
				$source = $this->owner_snapshot(builtin_drop::shared, $operand);
			} elseif ($op === owner_opcode::lock && ($operand instanceof ast_ownership_expression
				|| ($operand instanceof ast_index_expression && lowered_weak_hash::from_type($operand->receiver->type_def()) !== null)
				|| ($operand instanceof ast_call_expression && $operand->reference_origin() === null))) {
				$source = $this->owner_snapshot(builtin_drop::weak, $operand);
			} else $source = $this->reference($operand);
		} elseif (($e instanceof ast_name_expression || $e instanceof ast_field_expression || ($e instanceof ast_call_expression && $e->reference_origin() !== null)) && Lowered_Declarations::handle($e->type_def())) {
			$op = owner_opcode::retain;
			$source = $this->reference($e);
		} elseif ($e->type_def() === type_null::instance()) {
			$this->value($e);
			$op = owner_opcode::empty;
		} elseif ($e instanceof ast_struct_default) $op = owner_opcode::empty;
		else Scalar_Lowering::unsupported($e);
		$this->function->instructions[] = new lowered_owner_write($slot, $op, $source, $drop, $initialize, $initial, $allocated);
	}

	/** Preserve the observed left owner until a needed fallback has completed. */
	private function write_owner_fallback(scalar_place $slot, ast_expression $left, ast_expression $right,
		int $conversion /** uint16 */, bool $initialize): void
	{
		$this->begin_flow();
		$selected = $this->owner_snapshot(builtin_drop::from($slot->type), $left);
		$absent = $this->label('absent');
		$done = $this->label('coalesced');
		$present = $this->function->define(scalar_opcode::owner_present, [$selected]);
		$this->function->instructions[] = new lowered_branch('ne', $present, 0, $done, $absent);
		$this->function->instructions[] = $absent;
		$this->scoped(fn() => $this->write_owner_arm($selected, $right, $conversion));
		$this->jump($done);
		$this->function->instructions[] = $done;
		$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::take, $selected, null, $initialize);
	}

	/** An admitted shared view keeps the erased control pointer. Check required conversions before writing. */
	private function write_owner_arm(scalar_place $slot, ast_expression $arm, int $conversion /** uint16 */): void
	{
		if ($arm instanceof ast_throw_expression) {
			$this->function->define(scalar_opcode::error_throw, [$this->error_value($arm->operand, 'exception')]);
		} elseif (self::requires_owner($conversion)) {
			$acquired = $this->shared_argument($arm, $conversion);
			$this->function->instructions[] = new lowered_owner_write($slot, owner_opcode::take, $acquired, null, false);
		} elseif (in_array($conversion, [value_conversion::identity, value_conversion::empty_owner, value_conversion::owner_view], true)) {
			$this->write_owner($slot, $arm, false);
		} else Scalar_Lowering::unsupported($arm);
	}
}
