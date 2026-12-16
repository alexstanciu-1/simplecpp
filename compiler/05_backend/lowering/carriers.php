<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/../native/carrier_recipes.php';

/** Replace a native nullable string from an absent value, a string, or another carrier. */
final readonly class lowered_nullable_string_write implements lowered_operation
{
	public function __construct(public scalar_place $destination, public ?scalar_place $source)
	{
	}

	public function may_throw(): bool
	{
		return $this->source !== null;
	}
}

/** Physical read of an admitted payload. A presence proof belongs to the source occurrence. */
enum payload_read
{
	case split_word;
	case result_integer;
	case native;
}

/** Inline scalar carriers have no cleanup obligations. Their presence is independent of their payload. */
trait Lowered_Carriers
{
	/** Storage shared by vectors and hashes of published nullable values. */
	public static function optional_collection_element(type_definition $type): ?string
	{
		if (!$type instanceof nullable_type_definition
			|| !$type->supports_collection_copy()) return null;
		if (self::nullable_native_vector($type)) return self::native_value_name($type);
		return $type instanceof type_nullable_string ? 'nullable_string' : self::carrier_name($type);
	}

	/** Stage an owned element before a collection operation that may fail. */
	private function optional_collection_value(type_definition $type, ast_expression $value, int $conversion): scalar_place
	{
		$storage = self::optional_collection_element($type) ?? Scalar_Lowering::unsupported($value);
		if ($storage === 'nullable_string') {
			$slot = $this->native_value_slot($storage);
			$this->write_nullable_string($slot, $value, $conversion);
		} elseif (isset(lowered_layout::NATIVE_POINTER_FIELDS[$storage])) {
			$slot = $this->opaque_slot($type);
			$this->write_native_value($slot, $type, $value, $conversion);
		} else {
			$this->carrier_layout($storage);
			$slot = $this->function->place($storage);
			$this->function->store($slot, $this->carrier_value($storage, $value, $conversion));
		}
		return $slot;
	}

	/** The optional owns an inline vector or table snapshot, including an empty one. */
	public static function owner_optional(type_definition $type): ?string
	{
		if (!$type instanceof nullable_owner_collection_type) return null;
		return $type->payload_type instanceof vector_type_definition ? 'optional_sequence' : 'optional_owner_hash';
	}

	/** Stage an optional owner collection and preserve the distinction between absent and empty. */
	private function optional_operand(ast_expression $e, string $kind, int $conversion): scalar_place
	{
		if ($conversion === value_conversion::identity && ($e instanceof ast_name_expression || $e instanceof ast_field_expression)) return $this->collection_place($e);
		$slot = $this->native_value_slot($kind);
		$this->scoped(function () use ($e, $kind, $conversion, $slot) {
			if ($conversion === value_conversion::empty_carrier) {
				$this->value($e);
				return;
			}
			if ($conversion === value_conversion::identity && $e instanceof ast_call_expression) {
				$this->call($e, $slot);
				return;
			}
			if ($conversion !== (value_conversion::WRAP | value_conversion::identity)) Scalar_Lowering::unsupported($e);
			$payload = $kind === 'optional_sequence' ? $this->sequence_source($e) : $this->scalar_collection_operand($e);
			$this->function->define(scalar_opcode::result_success, [$slot, $payload]);
		});
		return $slot;
	}

	public static function boxed_carrier(type_definition $type): bool
	{
		return $type instanceof carrier_type_definition && in_array($type->family, ['result', 'result_or_false'], true)
			&& self::box_kind($type->payload_type) !== null;
	}

	private static function extracted_cast(ast_expression $expr): bool
	{
		return $expr instanceof ast_cast_expression && ($expr->conversion() & value_conversion::EXTRACT) !== 0;
	}

	/** Select storage once at the common read boundary, independently of the consumer. */
	private static function payload_read(type_definition $type): payload_read
	{
		if (self::carrier_name($type) !== null) return payload_read::split_word;
		return self::error_type($type) === 'result_int64' ? payload_read::result_integer : payload_read::native;
	}

	/** Read the exact scalar before later operands, keeping native temporaries scoped to this read. */
	private function payload_word(ast_expression $source, ?payload_read $read = null): string
	{
		$read ??= self::payload_read($source->type_def());
		if ($read === payload_read::split_word) return $this->carrier_extract($source);
		if ($read === payload_read::result_integer) return $this->observe_result($source, scalar_opcode::result_payload);
		$out = $this->function->place();
		$this->scoped(fn() => $this->write_carrier_conversion($out, $source->value_type(), $source,
			value_conversion::EXTRACT | value_conversion::identity, $read));
		return $this->function->load($out);
	}

	/** Check presence once, then apply the conversion selected by preparation to its payload. */
	private function write_carrier_conversion(scalar_place $out, type_definition $target, ast_expression $source,
		int $conversion /** uint16 */, ?payload_read $read = null): void
	{
		$type = $source->type_def();
		if (!$type instanceof carrier_type_definition || !($conversion & value_conversion::EXTRACT)) Scalar_Lowering::unsupported($source);
		if (($read ?? self::payload_read($type)) === payload_read::split_word) {
			$input = $type->payload_type;
			$word = $this->carrier_extract($source);
			if ($target === type_int64::instance() && $conversion === (value_conversion::EXTRACT | value_conversion::boolean_integer)) {
				$this->function->store($out, $word);
				return;
			}
			$kind = self::payload_argument($input);
			$argument = new lowered_runtime_argument($kind, $word);
			$mode = cpp_adapter_mode::value;
			$conversion &= ~value_conversion::EXTRACT;
		} else {
			$input = $type;
			$slot = $this->native_payload_operand($source);
			$argument = new lowered_runtime_argument($slot->type, $slot);
			$mode = cpp_adapter_mode::const_reference;
		}
		$expression = $target->lower_cpp_conversion($conversion, 'input', $source, $input);
		$recipe = new cpp_inline_adapter('convert_carrier', [new cpp_adapter_parameter($input, 'input', $mode)],
			$target, "return $expression;", false, headers: [...$input->cpp_headers(), ...$target->conversion_headers($conversion)]);
		$this->numeric_recipe($recipe, [$argument], $out, $target === type_float64::instance());
	}

	/** Extract a checked scalar payload or apply the prepared cast recipe. */
	private function converted_carrier_word(ast_cast_expression $cast): string
	{
		if ($cast->alternative_conversion === null) return $this->word_operand($cast->type_def(), $cast->operand, $cast->conversion());
		// Split storage already carries the integer conversion of either sentinel (0 or 1).
		if ($cast->conversion() === (value_conversion::EXTRACT | value_conversion::identity)
			&& $cast->alternative_conversion === value_conversion::boolean_integer
			&& self::carrier_name($cast->operand->type_def()) !== null) {
			return $this->function->load($this->function->field($this->carrier_operand($cast->operand), 'payload'));
		}
		$out = $this->function->place();
		$this->scoped(fn() => $this->convert_active_value($out, $cast));
		return $this->function->load($out);
	}

	/** Join the two prepared conversions after evaluating a sentinel result once. */
	private function convert_active_value(scalar_place $out, ast_cast_expression $cast): void
	{
		$source = $cast->operand;
		$type = $source->type_def();
		$target = $cast->type_def();
		$bool = type_bool::instance();
		$conversion = $cast->conversion();
		$alternate = $cast->alternative_conversion;
		if (self::carrier_name($type) !== null) {
			$slot = $this->carrier_operand($source);
			$input = $type->payload_type;
			$parameters = [new cpp_adapter_parameter($bool, 'present', cpp_adapter_mode::value),
				new cpp_adapter_parameter($input, 'input', cpp_adapter_mode::value)];
			$args = [new lowered_runtime_argument('bool', $this->function->load($this->function->field($slot, 'present'))),
				new lowered_runtime_argument(self::payload_argument($input), $this->function->load($this->function->field($slot, 'payload')))];
			$conversion &= ~value_conversion::EXTRACT;
			$present = 'present';
			$sentinel = $type->false_only_sentinel() ? 'false' : 'bool(input)';
		} else {
			$slot = $this->native_payload_operand($source);
			$input = $type;
			$parameters = [new cpp_adapter_parameter($type, 'input', cpp_adapter_mode::const_reference)];
			$args = [new lowered_runtime_argument($slot->type, $slot)];
			$present = 'input.has_value()';
			$sentinel = $type->false_only_sentinel() ? 'false' : 'input.is_true()';
		}
		$value = $target->lower_cpp_conversion($conversion, 'input', $source, $input);
		$other = $target->lower_cpp_conversion($alternate, $sentinel, source_type: $bool);
		$headers = [...$input->cpp_headers(), ...$target->conversion_headers($conversion), ...$target->conversion_headers($alternate)];
		$recipe = new cpp_inline_adapter('convert_active', $parameters, $target,
			"return $present ? $value : $other;", false, headers: array_unique($headers));
		$this->numeric_recipe($recipe, $args, $out, $target === type_float64::instance());
	}

	/** Read the previous payload before the RHS, then publish only after append succeeds. */
	private function append_carried_string(ast_assignment_statement $statement, carrier_type_definition $type): void
	{
		$target = $this->aliases[$statement->name] ?? $this->locals[spl_object_id($statement->local_def())];
		$value = $this->string_literal_slot('');
		$this->function->define(scalar_opcode::result_copy_payload, [$value, $target]);
		$rhs = $this->function->place('string');
		$this->initialize_string($rhs, $statement->value, $statement->conversion());
		$this->function->instructions[] = new lowered_string_transfer(string_transfer::append, $value, $rhs);
		$recipe = new cpp_inline_adapter('wrap_string', [new cpp_adapter_parameter(type_string::instance(), 'value', cpp_adapter_mode::const_reference)],
			$type, 'return ' . $type->lower_cpp_conversion(value_conversion::WRAP | value_conversion::identity, 'value', source_type: type_string::instance()) . ';', false, headers: $type->cpp_headers());
		$this->function->instructions[] = new lowered_runtime_call($recipe->pattern, $recipe->headers[0], [new lowered_runtime_argument('string', $value)], $target, adapter: new lowered_native_adapter($recipe));
	}

	private function nullable_string_operand(ast_expression $source): scalar_place
	{
		if ($source instanceof ast_name_expression) return $this->reference($source);
		$slot = $this->native_value_slot('nullable_string');
		$this->write_nullable_string($slot, $source, value_conversion::identity);
		return $slot;
	}

	/** Both text destinations test the saved bytes once. Only a plain destination extracts them. */
	private function short_string(scalar_place $target, ast_ternary_expression $site, \Closure $write): void
	{
		$this->begin_flow();
		$this->scoped(function () use ($target, $site, $write) {
			$type = $site->condition->type_def();
			if ($type instanceof nullable_type_definition) {
				$left = $this->nullable_string_operand($site->condition);
				$truth = $this->native_truth($type, new lowered_runtime_argument($left->type, $left), cpp_adapter_mode::const_reference);
			} else {
				$left = $this->string_operand($site->condition);
				$truth = $this->byte_truth($site->condition, $left);
			}
			$this->short_selection($truth, function () use ($target, $left, $site) {
				if ($site->true_conversion & value_conversion::EXTRACT) {
					$this->function->define(scalar_opcode::result_copy_payload, [$target, $left]);
				} elseif ($target->type === 'nullable_string') {
					$this->function->instructions[] = new lowered_nullable_string_write($target, $left);
				} else $this->function->instructions[] = new lowered_string_transfer(string_transfer::replace, $target, $left);
			}, fn() => $write($site->when_false, $site->false_conversion));
		});
	}

	/** Assign presence and string payload together at the destination. */
	private function write_nullable_string(scalar_place $destination, ast_expression $source, int $conversion): void
	{
		if ($source instanceof ast_call_expression && $conversion === value_conversion::identity && $this->copied_hash_lookup($source, $destination)) return;
		$source = $this->awaited_operand($source);
		if ($conversion === value_conversion::identity && $source instanceof ast_ternary_expression) {
			$write = fn(ast_expression $arm, int $convert) => $this->write_nullable_string($destination, $arm, $convert);
			if ($source->when_true === null) $this->short_string($destination, $source, $write);
			else $this->write_conditional($source, $write);
			return;
		}
		if ($conversion === value_conversion::identity && $source->type_def() instanceof type_nullable_string) {
			if ($source instanceof ast_nullsafe_member) {
				$selected = $this->native_value_slot('nullable_string');
				$this->with_present_receiver($source, function (scalar_place $receiver) use ($selected, $source) {
					if ($source->enum_property === null) {
						$this->write_nullable_string($selected, $source->operand, $source->conversion);
						return;
					}
					$text = $this->function->place('string');
					$this->function->instructions[] = $this->enum_text($text, $source->guarded_member->receiver->type_def()->payload_type,
						$this->function->load($receiver), $source->enum_property === dependency_use::enum_name);
					$this->function->instructions[] = lowered_cleanup_local::owned_storage($text);
					++$this->next_guard;
					$this->function->instructions[] = new lowered_nullable_string_write($selected, $text);
				});
				$this->function->instructions[] = new lowered_nullable_string_write($destination, $selected);
				return;
			}
			if ($source instanceof ast_call_expression && $source->has_direct_signature() && $source->implementation() instanceof ast_function_declaration) {
				$this->call($source, $destination);
				return;
			}
			if ($source instanceof ast_index_expression
				&& lowered_hash_storage::tryFrom(self::application_hash_field($source->receiver->type_def()) ?? '')?->entry_lifetime() === builtin_drop::nullable_string) {
				$this->hash_read_into($source, $destination);
				return;
			}
			if ($source instanceof ast_index_expression && self::native_collection($source->receiver->type_def())) {
				$this->function->instructions[] = $this->native_collection_call($source->receiver, 'at', $source->index, $destination);
				return;
			}
			if ($source instanceof ast_index_expression && $source->receiver->type_def() instanceof vector_type_definition
				&& self::optional_collection_element($source->type_def()) === 'nullable_string') {
				$this->function->instructions[] = new lowered_nullable_string_write($destination, $this->sequence_source($source));
				return;
			}
			if ($source instanceof ast_field_expression && self::published_field($source)) {
				$this->function->instructions[] = $this->native_field($source, $destination);
				return;
			}
		}
		if ($conversion === value_conversion::identity && $source instanceof ast_call_expression && $source->type_def() instanceof type_nullable_string
			&& ($binding = $this->runtime_binding($source, $source->type_def())) !== null) {
			$this->function->instructions[] = $this->runtime_call($binding, $source, $destination);
			return;
		}
		if ($conversion === value_conversion::empty_carrier && $source->type_def() === type_null::instance()) $this->value($source);
		if (($conversion & value_conversion::WRAP) !== 0 && $conversion !== (value_conversion::WRAP | value_conversion::identity)) {
			$payload = $this->function->place('string');
			$this->initialize_string($payload, $source, $conversion & ~value_conversion::WRAP);
			$this->function->instructions[] = new lowered_nullable_string_write($destination, $payload);
			return;
		}
		$operand = match (true) {
			$conversion === value_conversion::empty_carrier && $source->type_def() === type_null::instance() => null,
			$conversion === value_conversion::identity && $source->type_def() instanceof type_nullable_string => $this->reference($source),
			$conversion === (value_conversion::WRAP | value_conversion::identity) && $source->type_def() === type_string::instance() => $this->string_operand($source),
			default => Scalar_Lowering::unsupported($source),
		};
		$this->function->instructions[] = new lowered_nullable_string_write($destination, $operand);
	}

	/** A checked extraction writes only after the source has produced a present string. */
	private function extract_string(scalar_place $destination, ast_expression $source): void
	{
		$carrier = $this->native_payload_operand($source);
		$this->function->define(scalar_opcode::result_copy_payload, [$destination, $carrier]);
	}

	/** Materialize the operand once and read its state without borrowing the payload. */
	private function observe_presence(ast_expression $source, presence_read $read): string
	{
		$slot = match ($read) {
			presence_read::split => $this->carrier_operand($source),
			presence_read::native => $this->nullable_string_operand($source),
			presence_read::record => $this->optional_record_operand($source)->storage,
			presence_read::owner => $this->owner_read_place($source, Lowered_Declarations::owner_kind($source->type_def())),
			presence_read::exception => $this->error_value($source, 'exception'),
		};
		return $this->slot_presence($slot, $read);
	}

	/** Coalescing preserves the materialized slot for the selected arm. */
	private function slot_presence(scalar_place $slot, presence_read $read): string
	{
		return match ($read) {
			presence_read::split, presence_read::record => $this->carrier_presence($slot, false),
			presence_read::native => $this->function->define(scalar_opcode::result_present, [$slot]),
			presence_read::owner => $this->function->define(scalar_opcode::owner_present, [$slot]),
			presence_read::exception => $this->function->define(scalar_opcode::error_present, [$slot]),
		};
	}

	/** Select the split scalar representation for an admitted carrier type. */
	public static function carrier_name(type_definition $type): ?string
	{
		if (!$type instanceof carrier_type_definition) return null;
		$payload = $type->operand_payload();
		if (Resolved_Value::allows_absence($type)) {
			if ($payload instanceof enum_type_definition) return 'ir_nullable_int64';
			if (($width = self::sequence_word_kind($payload)) !== null) return 'ir_nullable_' . $width;
			return match ($payload) {
				type_uint8::instance() => 'ir_nullable_u8',
				type_int64::instance() => 'ir_nullable_int64',
				type_float64::instance() => 'ir_nullable_float64',
				type_bool::instance() => 'ir_nullable_bool_t',
				default => null,
			};
		}
		$prefix = match ($type->family) {
			'result_or_false' => 'ir_false_',
			'result_or_bool' => 'ir_bool_sentinel_',
			default => null,
		};
		if ($prefix === null) return null;
		return match ($payload) {
			type_int64::instance() => $prefix . 'int64',
			type_bool::instance() => $prefix . 'bool',
			default => null,
		};
	}

	/** Transport a split payload without losing floating-point bits. */
	private static function payload_argument(type_definition $payload, string $integer = 'int'): string
	{
		return match ($payload->scalar_kind()) {
			value_kind::floating => 'float64_bits',
			value_kind::boolean => 'bool',
			default => $integer,
		};
	}

	private function carrier_layout(string $name): void
	{
		$this->function->layouts[$name] ??= lowered_layout::scalar_carrier($name);
	}

	/** Ask the published carrier whether its state counts as present, including true sentinels. */
	private function native_carrier_presence(ast_expression $source, ?scalar_place $slot = null, bool $success = false): string
	{
		$type = $source->type_def();
		$out = $this->function->place();
		$this->scoped(function () use ($source, $type, $out, $slot, $success) {
			$slot ??= $this->runtime_carrier_operand($source);
			$recipe = Native_Carrier_Recipes::presence($type, $success);
			$this->function->instructions[] = new lowered_runtime_call($recipe->pattern, $recipe->headers[0],
				[new lowered_runtime_argument($slot->type, $slot)], $out, adapter: new lowered_native_adapter($recipe));
		});
		return $this->function->load($out);
	}

	private function carrier_presence(scalar_place $place, bool $include_true): string
	{
		$present = $this->function->load($this->function->field($place, 'present'));
		if (!$include_true || !in_array($place->type, ['ir_bool_sentinel_bool', 'ir_bool_sentinel_int64'], true)) return $present;
		$payload = $this->function->load($this->function->field($place, 'payload'));
		$zero = $this->function->define(scalar_opcode::is_zero, [$this->function->define(scalar_opcode::bit_or, [$present, $payload])]);
		return $this->function->define(scalar_opcode::is_zero, [$zero]);
	}

	/** Locate or materialize the carrier before inspecting its components. */
	private function carrier_operand(ast_expression $source): scalar_place
	{
		if ($source->checked_result !== null) return $this->checked_record_payload($source);
		$source = $this->awaited_operand($source);
		if ($source instanceof ast_index_expression && $source->receiver->type_def() instanceof vector_type_definition
			&& self::optional_collection_element($source->type_def()) !== null) return $this->sequence_source($source);
		if ($source instanceof ast_index_expression && self::optional_word_hash($source->receiver->type_def()) !== null) {
			$slot = $this->optional_word_slot($source->type_def());
			$this->hash_read_into($source, $slot);
			return $slot;
		}
		if ($source instanceof ast_nullsafe_member) {
			$name = self::carrier_name($source->type_def()) ?? Scalar_Lowering::unsupported($source);
			$this->carrier_layout($name);
			$out = $this->function->place($name);
			$this->function->store($this->function->field($out, 'present'), 0);
			$this->function->store($this->function->field($out, 'payload'), 0);
			$this->with_present_receiver($source, function (scalar_place $receiver) use ($source, $name, $out) {
				if ($source->enum_property === dependency_use::enum_value) {
					$this->function->store($this->function->field($out, 'present'), 1);
					$this->function->store($this->function->field($out, 'payload'), $this->function->load($receiver));
				} else $this->function->store($out, $this->carrier_value($name, $source->operand, $source->conversion));
			});
			return $out;
		}
		if ($source instanceof ast_condition_assignment) {
			$slot = $this->reference($source->target);
			$this->function->store($slot, $this->carrier_value($slot->type, $source->value, $source->conversion));
			return $slot;
		}
		if ($source instanceof ast_field_expression || $source instanceof ast_name_expression || ($source instanceof ast_call_expression && $source->reference_origin() !== null)) return $this->reference($source);
		if ($source instanceof ast_update_expression && $source->update::class === ast_update_statement::class) {
			$place = $this->function->place(self::carrier_name($source->type_def()) ?? Scalar_Lowering::unsupported($source));
			$this->function->store($place, $this->update_local($source->update));
			return $place;
		}
		if ($source instanceof ast_match_expression || $source instanceof ast_ternary_expression) {
			$name = self::carrier_name($source->type_def()) ?? Scalar_Lowering::unsupported($source);
			$this->carrier_layout($name);
			$place = $this->function->place($name);
			$write = function (ast_expression $arm, int $conversion) use ($place, $name) {
				if ($arm instanceof ast_throw_expression) {
					$this->write_selected_value($place, $arm);
					return;
				}
				$this->function->store($place, $this->carrier_value($name, $arm, $conversion));
			};
			if ($source instanceof ast_ternary_expression && $source->when_true === null) {
				$this->begin_flow();
				$write($source->condition, $source->true_conversion);
				$this->short_selection($this->split_truth($place, $source->type_def()->operand_payload()),
					null, fn() => $write($source->when_false, $source->false_conversion));
			} else $this->write_conditional($source, $write);
			return $place;
		}
		if (!$source instanceof ast_call_expression) Scalar_Lowering::unsupported($source);
		$name = self::carrier_name($source->type_def()) ?? Scalar_Lowering::unsupported($source);
		$this->carrier_layout($name);
		$place = $this->function->place($name);
		if (($lookup = $source->runtime_binding()) instanceof position_lookup_function) {
			$key = $lookup->parameters[1];
			$index = $this->reference($source->receiver);
			$this->function->instructions[] = new lowered_position_lookup($place, $index, $key->name,
				$this->word_operand($key, $source->arguments[0], $source->conversion(1)));
			return $place;
		}
		if ($this->copied_hash_lookup($source, $place)) return $place;
		if ($source->type_def() instanceof nullable_enum_type_definition && $source->runtime_binding()?->name() === 'enum_try_from_value') {
			$tag = $this->lookup_string_enum($source->type_def()->payload_type, $source, true);
			$miss = $this->function->define(scalar_opcode::is_zero, [$this->function->define(scalar_opcode::add, [$tag, 1])]);
			$present = $this->function->define(scalar_opcode::is_zero, [$miss]);
			$this->function->store($this->function->field($place, 'present'), $present);
			$this->function->store($this->function->field($place, 'payload'), $tag);
			return $place;
		}
		if (in_array($name, ['ir_nullable_int64', 'ir_false_int64'], true) && ($fn = $this->runtime_binding($source, $source->type_def())) !== null) {
			$this->scoped(fn() => $this->function->instructions[] = $this->runtime_call($fn, $source, $place));
		} else $this->function->store($place, $this->call($source));
		return $place;
	}

	/** Adapt scalar slots and native carriers to the prepared peer comparison. Snapshot each operand at its read. */
	private function prepared_carrier_comparison(ast_binary_expression $site, lowered_label $yes, lowered_label $no): void
	{
		$arguments = $split = [];
		foreach (['left', 'right'] as $name) {
			$operand = $site->$name;
			$type = $operand->type_def();
			if (self::carrier_name($type) !== null) {
				$slot = $this->carrier_operand($operand);
				$payload = $type->payload_type;
				$split[$name] = true;
				$arguments[] = new lowered_runtime_argument('bool', $this->function->load($this->function->field($slot, 'present')));
				$kind = self::payload_argument($payload);
				$word = $this->function->load($this->function->field($slot, 'payload'));
				$arguments[] = new lowered_runtime_argument($kind, $word);
			} elseif ($type instanceof carrier_type_definition) {
				$from = $this->native_payload_operand($operand);
				if ($site->peer_equality->$name === equality_projection::checked) {
					// Complete checked access before the next operand even for a fixed comparison.
					$check = new cpp_inline_adapter('require_result', [new cpp_adapter_parameter($type, 'input', cpp_adapter_mode::const_reference)],
						type_void::instance(), '(void)input.checked_ref();', false, headers: $type->cpp_headers());
					$this->function->instructions[] = new lowered_runtime_call($check->pattern, $check->headers[0],
						[new lowered_runtime_argument($from->type, $from)], null, adapter: new lowered_native_adapter($check));
				}
				// Reading a local or a literal cannot replace the left carrier before comparison.
				$right = $site->right;
				if ($name === 'left' && !($right instanceof ast_name_expression && $right->local_binding() !== null)
					&& !$right instanceof ast_integer_expression && !$right instanceof ast_float_expression
					&& !$right instanceof ast_keyword_expression) $from = $this->opaque_slot($type, $from);
				$arguments[] = new lowered_runtime_argument($from->type, $from);
			} elseif ($type === type_string::instance()) {
				$from = $this->function->place('string');
				$this->initialize_string($from, $operand);
				$arguments[] = new lowered_runtime_argument('string', $from);
			} elseif ($type === type_null::instance()) {
				$this->value($operand);
			} else {
				if ($type !== type_int64::instance() && !self::word_scalar($type)) Scalar_Lowering::unsupported($operand);
				$kind = self::payload_argument($type);
				$arguments[] = new lowered_runtime_argument($kind, $this->word_operand($type, $operand, value_conversion::identity));
			}
		}
		$recipe = Native_Carrier_Recipes::comparison($site, $split);
		$out = $this->function->place();
		$this->numeric_recipe($recipe, $arguments, $out);
		$this->function->instructions[] = new lowered_branch('ne', $this->function->load($out), 0, $yes, $no);
	}

	/** Compare two-state carriers. Snapshot each operand before its sibling can mutate its slot. */
	private function carrier_comparison(ast_binary_expression $e, string $predicate, lowered_label $yes, lowered_label $no): bool
	{
		$left = $e->left->type_def();
		$right = $e->right->type_def();
		if ((self::owner_optional($left) !== null && $right === type_null::instance()) || (self::owner_optional($right) !== null && $left === type_null::instance())) {
			$presence = fn(ast_expression $operand) => ($kind = self::owner_optional($operand->type_def())) !== null
				? $this->function->define(scalar_opcode::result_present, [$this->optional_operand($operand, $kind, value_conversion::identity)]) : $this->value($operand);
			$this->function->instructions[] = new lowered_branch($predicate, $presence($e->left), $presence($e->right), $yes, $no);
			return true;
		}
		$native_nullable = static fn(type_definition $type): bool =>
			self::nullable_native_vector($type) || $type instanceof type_nullable_json_parse_error || self::nullable_hash($type);
		if (($native_nullable($left) && $right === type_null::instance()) || ($native_nullable($right) && $left === type_null::instance())) {
			$presence = fn(ast_expression $operand) => $native_nullable($operand->type_def())
				? $this->native_carrier_presence($operand) : $this->value($operand);
			$this->function->instructions[] = new lowered_branch($predicate, $presence($e->left), $presence($e->right), $yes, $no);
			return true;
		}
		$lc = self::carrier_name($left) !== null;
		$rc = self::carrier_name($right) !== null;
		if (!$lc && !$rc) return false;
		$peer = $e->peer_equality;
		if ($peer === null || $peer->observation !== null
			|| (!$peer->execution instanceof enum_type_definition && !in_array($peer->execution, [type_int64::instance(), type_bool::instance()], true))
			|| ($peer->left_conversion | $peer->right_conversion) !== value_conversion::identity
			|| ($lc ? $left->payload_type : $left) !== $peer->execution || ($rc ? $right->payload_type : $right) !== $peer->execution
			|| ($lc && $rc && $peer->left !== $peer->right)) return false;
		$read = function (ast_expression $operand, bool $carried): array {
			if (!$carried) return [1, $this->value($operand)];
			$slot = $this->carrier_operand($operand);
			return [$this->function->load($this->function->field($slot, 'present')), $this->function->load($this->function->field($slot, 'payload'))];
		};
		[$lp, $lv] = $read($e->left, $lc);
		[$rp, $rv] = $read($e->right, $rc);
		[$equal, $different] = $predicate === 'eq' ? [$yes, $no] : [$no, $yes];
		$compare = $this->label('compare_payloads');
		if ($lc && $rc) {
			$same = $this->label('same_presence');
			$this->function->instructions[] = new lowered_branch('eq', $lp, $rp, $same, $different);
			$this->function->instructions[] = $same;
		}
		if ($lc && $rc && $peer->left === equality_projection::bool_sentinel) $this->jump($compare);
		else $this->function->instructions[] = new lowered_branch('ne', $lc ? $lp : $rp, 0, $compare, $lc && $rc ? $equal : $different);
		$this->function->instructions[] = $compare;
		$this->function->instructions[] = new lowered_branch('eq', $lv, $rv, $equal, $different);
		return true;
	}

	/** Evaluate a scalar carrier payload under the requested conversion. */
	private function carrier_value(string $name, ast_expression $source, int $conversion): string
	{
		$this->carrier_layout($name);
		if ($conversion === value_conversion::identity && self::carrier_name($source->type_def()) === $name) {
			return $this->function->load($this->carrier_operand($source));
		}
		$present = (bool)($conversion & value_conversion::WRAP);
		if (!$present && $source->type_def() === type_null::instance()) $this->value($source);
		elseif (!$present && !$source instanceof ast_keyword_expression) Scalar_Lowering::unsupported($source);
		if (!$present && !in_array($conversion, [value_conversion::empty_carrier, value_conversion::sentinel_carrier], true)) Scalar_Lowering::unsupported($source);
		$payload = match (true) {
			!$present => (int)(in_array($name, ['ir_bool_sentinel_bool', 'ir_bool_sentinel_int64'], true) && $source->type_def() instanceof carrier_sentinel_type_definition && $source->type_def()->state === 'true'),
			isset(lowered_layout::NARROW_NULLABLE_PAYLOADS[$name]) => $this->word_operand(lowered_layout::NARROW_NULLABLE_PAYLOADS[$name]::instance(), $source, $conversion & ~value_conversion::WRAP),
			default => $this->word_operand(match ($name) {
				'ir_nullable_float64' => type_float64::instance(),
				'ir_nullable_bool_t', 'ir_false_bool', 'ir_bool_sentinel_bool' => type_bool::instance(),
				default => type_int64::instance(),
			}, $source, $conversion & ~value_conversion::WRAP),
		};
		$place = $this->function->place($name);
		$this->function->store($this->function->field($place, 'present'), (int)$present);
		$this->function->store($this->function->field($place, 'payload'), $payload);
		return $this->function->load($place);
	}

	/** Take evaluates its input once and preserves an existing destination on a miss. */
	private function take_scalar(ast_take_expression $take): string
	{
		$input = $take->input;
		$type = $input->type_def();
		if ($type instanceof aggregate_result_type_definition && self::record_carrier($type)) return $this->take_record_result($take);
		$materialized_result = self::native_scalar_result($type) || self::boxed_carrier($type);
		$binding_call = !$materialized_result && $input instanceof ast_call_expression && $type instanceof carrier_type_definition
			&& (self::opaque_falseable($type) || ($type->family === 'result' && $type->payload_type === type_vector_string::instance())
				|| (in_array($type->family, ['result', 'result_or_false'], true) && ($type->payload_type === type_string::instance() || self::native_handle($type->payload_type)))) ? $this->runtime_binding($input, $type) : null;
		$text_result = self::string_result_carrier($type);
		$stored = $input instanceof ast_name_expression && self::opaque_falseable($type);
		$native_payload = $materialized_result || $text_result || $stored || $binding_call !== null;
		$result = $native_payload || self::error_type($type) === 'result_int64';
		if (!$result && self::carrier_name($take->input->type_def()) === null) Scalar_Lowering::unsupported($take);
		$this->begin_flow();
		$slots = [];
		foreach ($take->slots as $binding) {
			$slot = $this->aliases[$binding->declaration_key()] ?? $this->locals[spl_object_id($binding)] ?? null;
			if (!$slot instanceof scalar_place) Scalar_Lowering::unsupported($take);
			$slots[] = $slot;
		}
		$status = $this->function->place();
		$this->scoped(function () use ($input, $type, $result, $slots, $status,
			$binding_call, $stored, $text_result, $materialized_result, $native_payload) {
			if ($materialized_result) $source = $this->runtime_carrier_operand($input);
			elseif ($binding_call !== null) {
				$source = (self::opaque_falseable($type) || self::native_handle($type->payload_type)) ? $this->opaque_slot($type) : $this->native_value_slot($type->family . '_' . $slots[0]->type);
				$this->function->instructions[] = $this->runtime_call($binding_call, $input, $source);
			} elseif ($text_result) $source = $this->error_value($input, 'result_string');
			elseif ($stored) $source = $this->reference($input);
			else $source = $result ? $this->error_value($input, 'result_int64') : $this->carrier_operand($input);
			$present = $result ? $this->function->define(scalar_opcode::result_present, [$source]) : $this->function->load($this->function->field($source, 'present'));
			$this->function->store($status, $present);
			$write = $this->label('take_value');
			$done = $this->label('take_status');
			$this->function->instructions[] = new lowered_branch('ne', $present, 0, $write, $done);
			$this->function->instructions[] = $write;
			if ($native_payload) $this->function->define(scalar_opcode::result_copy_payload, [$slots[0], $source]);
			else $this->scoped(fn() => $this->function->store($slots[0], $result ? $this->function->define(scalar_opcode::result_payload, [$source]) : $this->function->load($this->function->field($source, 'payload'))));
			$this->jump($done);
			$this->function->instructions[] = $done;
			if ($result && isset($slots[1]) && $slots[1]->type === 'exception') $this->function->define(scalar_opcode::result_error, [$slots[1], $source]);
			$last = end($slots);
			if (count($slots) > 1 && $last->type === 'i64') $this->function->store($last, $present);
		});
		return $this->function->load($status);
	}

	private function carrier_extract(ast_expression $source): string
	{
		$place = $this->carrier_operand($source);
		return $source->nullable_present ? $this->function->load($this->function->field($place, 'payload')) : $this->checked_payload($place);
	}

	private function checked_payload(scalar_place $place, scalar_opcode $check = scalar_opcode::carrier_checked): string
	{
		return $this->function->define($check, [
			$this->function->load($this->function->field($place, 'present')),
			$this->function->load($this->function->field($place, 'payload')),
		]);
	}

	/** Resolve native storage once for checked reads, comparisons and whole-state observations. */
	private function native_payload_operand(ast_expression $source): scalar_place
	{
		$type = $source->type_def();
		if ($type instanceof type_nullable_string) return $this->nullable_string_operand($source);
		return $this->runtime_carrier_operand($source);
	}

	/** Copy a payload only after its carrier has passed the appropriate presence check. */
	private function write_native_coalesce(scalar_place $result, ast_binary_expression $source, ?scalar_place $carrier = null): void
	{
		$this->begin_flow();
		$carrier ??= $this->native_payload_operand($source->left);
		$this->short_selection($this->slot_presence($carrier, presence_read::native),
			fn() => $this->function->define(scalar_opcode::result_copy_payload, [$result, $carrier]),
			function () use ($result, $source) {
				$right = $source->right;
				if ($right instanceof ast_throw_expression) {
					$this->write_selected_value($result, $right);
				} elseif ($right->type_def() instanceof carrier_type_definition) {
					$fallback = $this->native_payload_operand($right);
					$present = $this->function->define(scalar_opcode::result_present, [$fallback]);
					$this->function->define(scalar_opcode::coalesce_checked, [$present, 0]);
					$this->function->define(scalar_opcode::result_copy_payload, [$result, $fallback]);
				} elseif ($source->type_def() === type_string::instance()) {
					$this->function->instructions[] = new lowered_string_transfer(string_transfer::replace, $result, $this->string_operand($right));
				} else {
					$this->function->store($result, $this->word_operand($source->type_def(), $right, value_conversion::identity));
				}
			});
	}

	/** Evaluate the right operand and its conversion only on the absent edge. */
	private function write_absent_carrier(scalar_place $slot, \Closure $write): void
	{
		$this->begin_flow();
		$absent = $this->label('absent');
		$end = $this->label('assigned');
		$present = !lowered_layout::carrier_layout_name($slot->type)
			? $this->function->define(scalar_opcode::result_present, [$slot]) : $this->carrier_presence($slot, true);
		$this->function->instructions[] = new lowered_branch('ne', $present, 0, $end, $absent);
		$this->function->instructions[] = $absent;
		$this->scoped($write);
		$this->jump($end);
		$this->function->instructions[] = $end;
	}

	/** Branch on presence before evaluating the fallback scalar. */
	private function coalesce_scalar(ast_binary_expression $source): string
	{
		$floating = $source->type_def() === type_float64::instance();
		if (self::carrier_name($source->left->type_def()) === null) {
			$result = $this->function->place($floating ? 'f64' : 'i64');
			$this->scoped(fn() => $this->write_native_coalesce($result, $source));
			return $this->function->load($result);
		}
		$throws = $source->right instanceof ast_throw_expression;
		$same_carrier = !$throws && $source->left->type_def() === $source->right->type_def();
		if ((!$floating && !Lowered_Declarations::integer($source->type_def()) && !self::narrow_integer($source->type_def())
				&& !in_array($source->type_def(), [type_bool::instance(), type_uint8::instance()], true))
			|| (!$throws && !$same_carrier && $source->right->type_def() !== $source->type_def())) Scalar_Lowering::unsupported($source);
		$this->begin_flow();
		$value = $this->carrier_operand($source->left);
		$result = $this->function->place();
		$this->short_selection($this->slot_presence($value, presence_read::split),
			fn() => $this->function->store($result, $this->function->load($this->function->field($value, 'payload'))),
			function () use ($source, $result, $same_carrier, $floating, $throws) {
				if ($same_carrier) $this->function->store($result, $this->checked_payload($this->carrier_operand($source->right), scalar_opcode::coalesce_checked));
				elseif ($floating && !$throws) $this->function->store($result, $this->float_operand($source->right));
				else $this->write_selected_value($result, $source->right);
			});
		return $this->function->load($result);
	}
}
