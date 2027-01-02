<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Opaque runtime values copy and release through their published native types.
 * Stage 3: use validated storage providers for concrete and projected members.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::TYPES)]
#[Responsibilities(Responsibility::REPRESENTATIONS, Responsibility::PROVIDERS)]
#[MigrationPending('M02')]
trait Lowered_Native_Values
{
	public static function string_hash(type_definition $type): bool
	{
		return native_index_layout::of($type) === native_index_layout::table && $type->collection_element()->scalar_kind() === value_kind::string
			&& ($type->collection_key()->scalar_kind() === value_kind::string || Lowered_Declarations::word_hash_key($type->collection_key()));
	}

	/**
	 * Native string tables store integral keys in one lossless machine word.
	 * Stage 3: keep applied and direct storage tied to the selected native provider.
	 */
	#[Migrated('M02')]
	#[Action('native_storage')]
	#[Consumes(Contract::SEMANTIC_TYPE)]
	#[Produces(Contract::PHYSICAL_TYPE)]
	public static function native_storage_type(type_definition $type): type_definition
	{
		if (self::string_hash($type) && $type->collection_key()->scalar_kind() !== value_kind::string) return type_hash_string_int64::instance();
		return $type;
	}

	/** Spelling of a published storage type in the lowered ABI. */
	public static function native_value_name(type_definition $type): string
	{
		if (self::reserved_text_sentinel($type)) return 'nullable_string';
		if ($type instanceof published_collection_optional) return $type->storage;
		return substr(ltrim(self::native_storage_type($type)->cpp_type(), ':'), strlen('scpp::'));
	}

	/** The false-only protocol keeps its source identity and reuses the reserved text state privately. */
	public static function reserved_text_sentinel(type_definition $type): bool
	{
		return carrier_storage::reserved_layout('nullable_string') !== null && $type instanceof carrier_type_definition
			&& value_projection::resolve($type) === value_projection::false_sentinel && $type->payload_type->scalar_kind() === value_kind::string;
	}

	/** Published carriers use their native hash payload at the carrier boundary. */
	public static function nullable_hash(type_definition $type): bool
	{
		return $type instanceof published_collection_optional && native_index_layout::of($type->payload_type) === native_index_layout::table;
	}

	public static function optional_text_vector(type_definition $type): bool
	{
		return self::nullable_native_vector($type) && vector_storage_kind::of($type->payload_type) === vector_storage_kind::strings;
	}

	/** A checked native carrier delivers its published text sequence as an independent value. */
	public static function checked_text_vector(type_definition $type): bool
	{
		return value_projection::resolve($type) === value_projection::checked
			&& carrier_storage::of($type) !== carrier_storage::aggregate
			&& vector_storage_kind::of($type->operand_payload()) === vector_storage_kind::strings;
	}

	/** Published aggregates with typed text collection slots used across ordinary calls. */
	public static function published_text_collection(type_definition $type): bool
	{
		if (!$type instanceof nested_index_storage_type || $type instanceof application_collection_type) return false;
		if (self::published_optional_collection($type)) return true;
		if ($type instanceof hash_type_definition) return $type->collection_key()->scalar_kind() === value_kind::string && vector_storage_kind::of($type->value_type) === vector_storage_kind::strings;
		return $type instanceof vector_type_definition && (vector_storage_kind::of($type->element_type) === vector_storage_kind::strings
			|| self::string_hash($type->element_type)
			|| ($type->element_type instanceof vector_type_definition && self::published_optional_collection($type->element_type)));
	}

	/** Published optional collections retain their provider storage even outside capture calls. */
	private static function published_optional_collection(type_definition $type): bool
	{
		return $type instanceof iterable_type && self::native_collection($type)
			&& self::optional_collection_element($type->iteration_value_type()) === 'nullable_string';
	}

	private static function flagged_capture(type_definition $type): bool
	{
		return $type instanceof type_nullable_string || $type instanceof type_regex_offset_capture || $type instanceof type_regex_nullable_offset_capture;
	}

	/** Collections exposed by the native capture API have published element and copy operations. */
	private static function native_collection(type_definition $type): bool
	{
		if (self::string_hash($type) || $type instanceof type_hash_mysqli_stmt_string) return true;
		if ($type instanceof application_collection_type) return false;
		if ($type instanceof hash_type_definition && $type->collection_key()->scalar_kind() === value_kind::string) $element = $type->value_type;
		elseif ($type instanceof vector_type_definition) $element = $type->element_type;
		else return false;
		if ($element instanceof vector_type_definition) return vector_storage_kind::of($element) === vector_storage_kind::strings || self::flagged_capture($element->element_type);
		if ($type instanceof vector_type_definition && $element instanceof hash_type_definition && $element->key_type->scalar_kind() === value_kind::string) {
			return $element->value_type->scalar_kind() === value_kind::string || self::flagged_capture($element->value_type);
		}
		return self::flagged_capture($element);
	}

	public static function stored_native_handle(type_definition $type): bool
	{
		return ($type instanceof runtime_handle_type || $type instanceof type_json_document || $type instanceof type_json_node)
			&& isset(lowered_layout::NATIVE_POINTER_FIELDS[self::native_value_name($type)]);
	}

	/** Callback snapshots use the same published by-value storage as ordinary calls. */
	public static function callback_snapshot(type_definition $type): bool
	{
		return self::stored_native_handle($type) || ($type instanceof native_module_value && $type->supports_value_copy()
			&& (type_registry::NATIVE_STORAGE[self::native_value_name($type)]['inert_default'] ?? false));
	}

	public static function native_handle(type_definition $type): bool
	{
		return $type instanceof native_snapshot_value || vector_storage_kind::of($type)?->scalar_wrapper() || self::native_collection($type);
	}

	/** Published, owning result types whose by-value call arguments need independent storage. */
	public static function text_result(type_definition $type): bool
	{
		return $type instanceof carrier_type_definition && (vector_storage_kind::of($type->payload_type) === vector_storage_kind::strings
			|| ($type->result_protocol() !== null && $type->payload_type->scalar_kind() === value_kind::string));
	}

	/** Runtime carriers constructed and copied by their published native operations. */
	public static function native_payload_carrier(type_definition $type): bool
	{
		return self::nullable_hash($type) || self::native_module_carrier($type) || self::nullable_native_vector($type)
			|| self::native_scalar_result($type) || self::text_result($type) || self::boxed_carrier($type);
	}

	/** Published nullable vectors copy the payload through the native vector ABI. */
	public static function nullable_native_vector(type_definition $type): bool
	{
		return $type instanceof published_collection_optional && native_index_layout::of($type->payload_type) === native_index_layout::dense;
	}

	/** Scalar result signatures that use the published native carrier storage. */
	public static function native_scalar_result(type_definition $type): bool
	{
		return carrier_storage::of($type) === carrier_storage::native_scalar;
	}

	private static function falseable_string_vector(type_definition $type): bool
	{
		return $type instanceof carrier_type_definition && value_projection::resolve($type) === value_projection::false_sentinel && vector_storage_kind::of($type->payload_type) === vector_storage_kind::strings;
	}

	/** These result-or-false carriers use the published native constructors and payload accessors. */
	private static function opaque_falseable(type_definition $type): bool
	{
		return $type instanceof carrier_type_definition && value_projection::resolve($type) === value_projection::false_sentinel
			&& ($type->payload_type instanceof type_mixed || $type->payload_type->scalar_kind() === value_kind::string || vector_storage_kind::of($type->payload_type) === vector_storage_kind::strings || self::native_handle($type->payload_type));
	}

	/** Published wrappers use their provider's native slot for forwarding, wrapping and extraction.
	 * An authored aggregate over the same payload keeps its compiler-owned record layout. */
	public static function native_module_carrier(type_definition $type): bool
	{
		return $type instanceof carrier_type_definition && $type->payload_type instanceof native_module_value
			&& carrier_storage::of($type) !== carrier_storage::aggregate;
	}

	/** Published nullable handles with the same stable slot ABI as their required form. */
	public static function native_nullable_handle_signature(type_definition $type): bool
	{
		return $type instanceof nullable_type_definition && self::native_module_carrier($type);
	}

	private static function native_value(type_definition $type): bool
	{
		return self::native_payload_carrier($type) || self::opaque_falseable($type) || self::native_handle($type) || ($type->result_protocol() !== null && self::native_handle($type->payload_type));
	}

	private static function native_extract(type_definition $target, ast_expression $source, int $conversion): bool
	{
		$type = $source->type_def();
		return $conversion === (value_conversion::EXTRACT | value_conversion::identity) && $type instanceof carrier_type_definition
			&& ($type->result_protocol() !== null || self::nullable_native_vector($type) || self::nullable_hash($type) || self::native_nullable_handle_signature($type)) && $type->payload_type === $target;
	}

	/** Materialize a native carrier for a runtime call. */
	private function runtime_carrier_operand(ast_expression $source): scalar_place
	{
		$source = $this->awaited_operand($source);
		$type = $source->type_def();
		if (($boxed = self::boxed_result_slot($type)) !== null) return $this->error_value($source, $boxed);
		if (($slot = self::error_type($type)) !== null && lowered_word_result::tryFrom($slot) !== null) return $this->error_value($source, $slot);
		if ($source instanceof ast_index_expression && $source->receiver->type_def() instanceof application_vector_type
			&& self::nullable_native_vector($type) && self::optional_collection_element($type) !== null) return $this->sequence_source($source);
		if ($source instanceof ast_index_expression && self::native_optional_hash_read($source)) {
			$slot = $this->opaque_slot($type);
			$this->hash_read_into($source, $slot);
			return $slot;
		}
		if (self::native_scalar_result($type) || self::checked_text_vector($type)) {
			if ($source instanceof ast_name_expression || $source instanceof ast_field_expression
				|| ($source instanceof ast_call_expression && $source->reference_origin() !== null)) return $this->reference($source);
			$slot = $this->opaque_slot($type);
			$this->write_native_value($slot, $type, $source, value_conversion::identity);
			return $slot;
		}
		if (($source instanceof ast_selection_expression)
			&& $type instanceof carrier_type_definition && self::native_value($type)) {
			if (self::string_result_carrier($type)) return $this->error_value($source, 'result_string');
			$slot = $this->opaque_slot($type);
			$this->write_native_value($slot, $type, $source, value_conversion::identity);
			return $slot;
		}
		if (!$source instanceof ast_call_expression) return $this->reference($source);
		$encoder = $source->runtime_binding();
		if (self::string_result_carrier($type) && ($source->implementation() instanceof ast_function_declaration
			|| ($this->authored_text_result() && ($source->implementation() instanceof library_function
				|| ($encoder instanceof record_encode_function && $encoder->installed))))) {
			return $this->error_value($source, 'result_string');
		}
		if (self::native_value($type) && $source->implementation() instanceof ast_function_declaration) {
			$slot = $this->opaque_slot($type);
			$this->call($source, $slot);
			return $slot;
		}
		$fn = $this->runtime_binding($source, $type) ?? Scalar_Lowering::unsupported($source);
		$slot = $this->opaque_slot($type);
		$this->function->instructions[] = $this->runtime_call($fn, $source, $slot);
		return $slot;
	}

	/** Keep a guarded value across a producer scope or a finally edge. */
	private function guarded_native_slot(string $kind): scalar_place
	{
		$name = 'ir_slot_' . $kind;
		$layout = $this->function->layouts[$name] ??= new lowered_layout($name, ['item' => $kind], managed_value: true);
		return $this->function->field($this->record_layout_slot($layout), 'item');
	}

	/** Construct a fresh provider snapshot without acquiring a disposable default. */
	private function direct_native_input(type_definition $type, ast_expression $source, int $conversion /** uint16 */): ?scalar_place
	{
		if (!$type instanceof native_snapshot_value || $type !== $source->type_def() || $conversion !== value_conversion::identity) return null;
		if (self::buffer_read($source)) {
			$slot = $this->function->place(self::native_value_name($type));
			$this->buffer_operation($source, $slot);
			return $this->guard_native_slot($slot);
		}
		if ($source instanceof ast_name_expression || ($source instanceof ast_field_expression && $source->receiver instanceof ast_name_expression)) {
			return $this->opaque_slot($type, $this->reference($source));
		}
		$name = self::native_value_name($type);
		if ($source instanceof ast_call_expression && $source->has_direct_signature() && $source->implementation() instanceof generic_call_binding) {
			$slot = $this->function->place($name);
			if ($this->construct_shared_result($source, $slot, type_registry::native_destructor($name))) return $slot;
		}
		if (Generic_Policy::projected_locals() && in_array($name, ['text_builder', 'string_parts_builder'], true) && $source instanceof ast_call_expression
			&& ($fn = $source->runtime_binding())?->service_name === $name . '_create') {
			$slot = $this->function->place($name);
			$this->function->instructions[] = lowered_runtime_call::construct($fn, $slot);
			return $this->guard_native_slot($slot);
		}
		if (!field_lifetime::guarded($name)) return null;
		if (self::explicit_selection($source)) {
			$slot = $this->guarded_native_slot($name);
			$this->write_conditional($source, function (ast_expression $arm, int $convert) use ($slot, $type) {
				$this->commit_field($slot, $this->native_snapshot($type, $arm, $convert));
			});
			return $slot;
		}
		if (($input = self::moved_source($source)) !== null) {
			$place = $this->function->place($name);
			$binding = Physical_Resolver::resolve(physical_operation::relocate, physical_target::native, $name);
			$this->function->instructions[] = new lowered_field_lifetime($place, $binding, $this->reference($input), standalone: true);
			return $this->guard_native_slot($place);
		}
		if ($source instanceof ast_call_expression && $source->has_direct_signature()
			&& ($fn = $source->implementation()) instanceof ast_function_declaration && !$fn->is_async && !$fn->returns_reference) {
			$slot = $this->guarded_native_slot($name);
			$this->scoped(fn() => $this->call($source, $slot));
			return $slot;
		}
		if ($source instanceof ast_call_expression && !$source->arguments && ($fn = $this->runtime_binding($source, $type)) !== null
			&& !$fn->receiver_method && !$fn->parameters) {
			$place = $this->function->place($name);
			$this->function->instructions[] = lowered_runtime_call::construct($fn, $place);
			return $this->guard_native_slot($place);
		}
		return null;
	}

	/** Snapshot a source for an argument, field commit or return. */
	private function native_snapshot(type_definition $type, ast_expression $source, int $conversion /** uint16 */): scalar_place
	{
		$direct = $this->direct_native_input($type, $source, $conversion);
		if ($direct !== null) return $direct;
		$slot = $this->opaque_slot($type);
		$this->write_native_value($slot, $type, $source, $conversion);
		return $slot;
	}

	/** Initialize an opaque native value before registering its cleanup. */
	private function opaque_slot(type_definition $type, ?scalar_place $copy = null): scalar_place
	{
		if (self::reserved_text_sentinel($type)) {
			$place = $this->native_value_slot('nullable_string');
			if ($copy !== null) $this->function->instructions[] = new lowered_nullable_string_write($place, $copy);
			return $place;
		}
		$type = self::native_storage_type($type);
		$name = self::native_value_name($type);
		$place = $this->function->place($name);
		if (isset(type_registry::NATIVE_STORAGE[$name])) {
			$operation = $copy === null ? physical_operation::initialize : physical_operation::acquire;
			$binding = Physical_Resolver::resolve($operation, physical_target::native, $name);
			$this->function->instructions[] = new lowered_field_lifetime($place, $binding, $copy, standalone: true);
			return $this->guard_native_slot($place);
		}
		$args = $copy === null ? [] : [new lowered_runtime_argument($name, $copy)];
		$this->function->instructions[] = new lowered_runtime_call(ltrim($type->cpp_type(), ':'), $type->cpp_headers()[0], $args, $place, native_access::construct);
		return $this->guard_native_slot($place);
	}

	/** Recognize literals that can use the prepared runtime hash initializer. */
	private static function native_hash_literal(type_definition $type, ast_expression $source): bool
	{
		return $type instanceof hash_type_definition && (self::string_hash($type) || self::published_text_collection($type) || $type instanceof type_hash_mysqli_stmt_string)
			&& ($source instanceof ast_keyed_collection_expression || ($source instanceof ast_collection_expression && !$source->elements));
	}

	/** Share element staging between keyed initialization and individual writes. */
	private function published_hash_value(hash_type_definition $type, ast_expression $source, int $conversion): scalar_place
	{
		if (self::published_optional_collection($type)) return $this->optional_collection_value($type->value_type, $source, $conversion);
		if ($conversion !== value_conversion::identity) Scalar_Lowering::unsupported($source);
		if (vector_storage_kind::of($type->value_type) === vector_storage_kind::strings) return $this->string_vector_operand($source, true);
		if ($type instanceof type_hash_mysqli_stmt_string) {
			$value = $this->opaque_slot($type->value_type);
			$this->write_native_value($value, $type->value_type, $source, $conversion);
		} else {
			$value = $this->materialize_string($source);
		}
		return $value;
	}

	/** Snapshot entries in source order before the published factory checks keys and installs the table. */
	private function write_native_hash_literal(scalar_place $slot, hash_type_definition $type, ast_expression $source): void
	{
		$source_key = $type->key_type;
		$type = self::native_storage_type($type);
		$parameters = [new cpp_adapter_parameter($type, 'target', cpp_adapter_mode::reference)];
		$args = [new lowered_runtime_argument($slot->type . '_ref', $slot)];
		$elements = [];
		$text_key = $type->collection_key()->scalar_kind() === value_kind::string;
		$discarded_keys = '';
		foreach ($source instanceof ast_keyed_collection_expression ? $source->entries : [] as $i => $entry) {
			if ($entry->key->type_def() !== $source_key) Scalar_Lowering::unsupported($entry->value);
			$parameters[] = new cpp_adapter_parameter($type->key_type, "k$i", $text_key ? cpp_adapter_mode::const_reference : cpp_adapter_mode::value);
			$args[] = new lowered_runtime_argument($text_key ? 'string' : 'int', $this->hash_key($entry->key));
			$parameters[] = new cpp_adapter_parameter($type->value_type, "v$i", cpp_adapter_mode::const_reference);
			$value = $this->published_hash_value($type, $entry->value, $entry->conversion);
			$args[] = new lowered_runtime_argument($value->type, $value);
			$key = $type->lower_cpp_key($entry->key, "k$i");
			if (!str_contains($key, "k$i")) $discarded_keys .= "(void)k$i; ";
			$elements[] = '{' . $key . ", v$i}";
		}
		$initializer = $elements ? Cpp_List_Initialization::expression($type->keyed_initialization(), $elements) : $type->lower_cpp_empty();
		$recipe = new cpp_inline_adapter($slot->type . '_initialize_' . count($elements), $parameters,
			type_void::instance(), $discarded_keys . 'target = ' . $initializer . ';', false, headers: $type->cpp_headers());
		$this->function->instructions[] = new lowered_runtime_call($recipe->pattern, $recipe->headers[0], $args, null, adapter: new lowered_native_adapter($recipe));
	}

	/** Apply the prepared conversion into native destination storage. */
	private function write_native_value(scalar_place $slot, type_definition $target, ast_expression $source, int $conversion): void
	{
		if ($source instanceof prepared_mutation && $target === $source->type_def()
			&& $conversion === value_conversion::identity && self::native_collection($target)) {
			$result = $this->collection_mutation_result($source, function (scalar_place $destination, $write) use ($target) {
				$snapshot = $this->opaque_slot($target);
				$this->write_native_value($snapshot, $target, $write->value, $write->conversion());
				return $snapshot;
			});
			$this->function->define(scalar_opcode::error_assign, [$slot, $result]);
			return;
		}
		if ($target instanceof native_snapshot_value && self::buffer_read($source) && $target === $source->type_def()) {
			$this->function->define(scalar_opcode::collection_move_replace, [$slot, $this->native_snapshot($target, $source, $conversion)]);
			return;
		}
		if (($moved = self::moved_source($source)) !== null && $target === $source->type_def()) {
			if ($slot->transfer_layout->builder_owner()) {
				$this->function->define(scalar_opcode::collection_move_replace, [$slot, $this->reference($moved)]);
				return;
			}
			$recipe = new cpp_inline_adapter('transfer_' . $slot->type,
				[new cpp_adapter_parameter($target, 'input', cpp_adapter_mode::reference)], $target,
				'return std::move(input);', false, headers: [...$target->cpp_headers(), 'utility']);
			$this->numeric_recipe($recipe, [new lowered_runtime_argument('native_transfer', $this->reference($moved))], $slot);
			return;
		}
		$source = $this->awaited_operand($source);
		// An explicit checked extraction and a typed initializer use the same native payload copy.
		if ($conversion === value_conversion::identity && $source instanceof ast_cast_expression
			&& ($source->conversion() & value_conversion::EXTRACT)) {
			$conversion = $source->conversion();
			$source = $source->operand;
		}
		if (self::native_extract($target, $source, $conversion)) {
			$this->function->define(scalar_opcode::result_copy_payload, [$slot, $this->runtime_carrier_operand($source)]);
			return;
		}
		if ($source instanceof ast_selection_expression) {
			if ($conversion !== value_conversion::identity || $source->type_def() !== $target) Scalar_Lowering::unsupported($source);
			if ($source instanceof ast_ternary_expression && $source->when_true === null) $this->write_result_elvis($slot, $source);
			else $this->write_conditional($source, function (ast_expression $arm, int $convert) use ($slot, $target) {
				$this->write_native_value($slot, $target, $arm, $convert);
			});
			return;
		}
		if ($target->result_protocol()?->has_error_alternative() && self::error_type($source->type_def()) === 'exception') {
			$error = $this->error_value($source, 'exception');
			if (self::boxed_carrier($target)) {
				$recipe = Native_Carrier_Recipes::failure($target, $slot->type);
				$this->numeric_recipe($recipe, [new lowered_runtime_argument('exception', $error)], $slot);
			} else $this->function->define(scalar_opcode::result_failure, [$slot, $error]);
			return;
		}
		if (self::boxed_carrier($target) && ($conversion & value_conversion::EXTRACT)) {
			$this->write_carrier_conversion($slot, $target, $source, $conversion);
			return;
		}
		if (self::reserved_text_sentinel($target) && $conversion !== value_conversion::identity) {
			if ($conversion === value_conversion::sentinel_carrier) $value = null;
			elseif ($conversion & value_conversion::WRAP) $value = $this->string_operand($source, $conversion & ~value_conversion::WRAP);
			else Scalar_Lowering::unsupported($source);
			$this->function->instructions[] = new lowered_nullable_string_write($slot, $value);
			return;
		}
		if (self::native_payload_carrier($target) && $conversion !== value_conversion::identity) {
			$input = $source->type_def();
			$pattern = 'wrap_' . $slot->type;
			if ($conversion === value_conversion::empty_carrier && $input->scalar_kind() === value_kind::null) {
				$this->value($source);
				$this->clear_native_value($slot, $target);
				return;
			} elseif ($input instanceof carrier_sentinel_type_definition && $conversion === value_conversion::sentinel_carrier) {
				$pattern .= '_' . $input->state;
				$parameters = [];
				$args = [];
			} elseif (self::boxed_carrier($target) && $conversion === (value_conversion::WRAP | value_conversion::box_scalar)) {
				$input = $target->payload_type;
				$kind = self::box_kind($input);
				$parameters = [new cpp_adapter_parameter($input, 'input', cpp_adapter_mode::const_reference)];
				$args = [new lowered_runtime_argument($kind->value, $this->boxed_input($input, $source))];
				$conversion = value_conversion::WRAP | value_conversion::identity;
			} elseif (($conversion & value_conversion::WRAP) && self::native_scalar_result($target)) {
				$input = $target->payload_type;
				$payload_conversion = $conversion & ~value_conversion::WRAP;
				$args = [match ($input->scalar_kind()) {
					value_kind::boolean => new lowered_runtime_argument('bool', $this->word_operand($input, $source, $payload_conversion)),
					value_kind::floating => new lowered_runtime_argument('float64_bits', $this->word_operand($input, $source, $payload_conversion)),
					value_kind::string => new lowered_runtime_argument('string', $this->string_operand($source, $payload_conversion)),
				}];
				$parameters = [new cpp_adapter_parameter($input, 'input', cpp_adapter_mode::const_reference)];
				$conversion = value_conversion::WRAP | value_conversion::identity;
			} else {
				if ($conversion !== (value_conversion::WRAP | value_conversion::identity)) Scalar_Lowering::unsupported($source);
				if ($input->scalar_kind() === value_kind::boolean) $arg = new lowered_runtime_argument('bool', $this->value($source));
				elseif ($input->scalar_kind() === value_kind::string) $arg = new lowered_runtime_argument('string', $this->string_operand($source));
				elseif (($box = self::box_kind($input)) !== null) $arg = new lowered_runtime_argument($box->value, $this->box_operand($source));
				elseif (self::native_handle($input) && $input === $target->payload_type && $input instanceof native_module_value) {
					$handle = $this->opaque_slot($input);
					$this->write_native_value($handle, $input, $source, value_conversion::identity);
					$arg = new lowered_runtime_argument($handle->type, $handle);
				}
				elseif (self::nullable_hash($target) && $input === $target->payload_type) {
					if (self::string_hash($input)) {
						$payload = $this->opaque_slot($input);
						$this->write_native_value($payload, $input, $source, value_conversion::identity);
						$arg = new lowered_runtime_argument($payload->type, $payload);
					} else {
						$hash = $source instanceof ast_name_expression || $source instanceof ast_field_expression
							? $this->collection_place($source) : $this->hash_snapshot($input, builtin_drop::hash_string, $source);
						$bits = type_hash_int64_string::instance();
						$body = $input === $bits ? 'return ' . $target->cpp_type() . '(input);'
							: $input->cpp_type() . ' rows; scpp::int64 pos = 0, value; scpp::string key; '
								. 'const auto limit = input.iteration_limit(); while (input.iteration_next(pos,limit,key,value)) '
								. '{ rows.set(key,static_cast<' . $input->value_type->cpp_type() . '>(value)); } return ' . $target->cpp_type() . '(std::move(rows));';
						$recipe = new cpp_inline_adapter($pattern, [new cpp_adapter_parameter($bits, 'input', cpp_adapter_mode::const_reference)],
							$target, $body, false, headers: [...$target->cpp_headers(), 'utility']);
						$this->function->instructions[] = new lowered_runtime_call($pattern, $recipe->headers[0],
							[new lowered_runtime_argument('hash_int64_string', $hash)], $slot, adapter: new lowered_native_adapter($recipe));
						return;
					}
				}
				elseif (vector_storage_kind::of($input) === vector_storage_kind::strings) $arg = new lowered_runtime_argument('vector_string', $this->string_vector_operand($source, false));
				elseif (vector_storage_kind::of($input) === vector_storage_kind::integers && self::nullable_native_vector($target)) {
					$arg = new lowered_runtime_argument('vector_int64', $this->scalar_collection_operand($source));
				}
				else Scalar_Lowering::unsupported($source);
				$parameters = [new cpp_adapter_parameter($input, 'input', cpp_adapter_mode::const_reference)];
				$args = [$arg];
			}
			$body = $target->lower_cpp_conversion($conversion, $input->scalar_kind() === value_kind::null ? 'nullptr' : 'input', source_type: $input);
			$recipe = new cpp_inline_adapter($pattern, $parameters, $target, "return $body;", false, headers: $target->cpp_headers());
			$this->function->instructions[] = new lowered_runtime_call($recipe->pattern, $recipe->headers[0], $args, $slot, adapter: new lowered_native_adapter($recipe));
			return;
		}
		if (self::string_hash($target) && $source instanceof ast_call_expression
			&& ($fn = $source->runtime_binding()) instanceof collection_transform_function && self::uses_lowered_hash_cursor($fn)) {
			$built = $this->opaque_slot($target);
			$this->begin_flow();
			$this->scoped(fn() => $this->transform_hash_entries($source, $fn, $built));
			$this->function->define(scalar_opcode::collection_move_replace, [$slot, $built]);
			return;
		}
		if (self::native_hash_literal($target, $source)) {
			$this->write_native_hash_literal($slot, $target, $source);
			return;
		}
		if ($target instanceof dense_storage_type && self::published_text_collection($target) && $source instanceof ast_collection_expression) {
			$staged = $this->opaque_slot($target);
			foreach ($source->elements as $i => $element) {
				$this->scoped(fn() => $this->write_sequence_item(sequence_action::append, $target, $staged, $element, conversion: $source->element_conversion($i)));
			}
			$this->function->define(scalar_opcode::error_assign, [$slot, $staged]);
			return;
		}
		if (vector_storage_kind::of($target)?->scalar_wrapper() && $source instanceof ast_collection_expression) {
			// Publish the replacement only after every element has been evaluated.
			$temp = $this->opaque_slot($target);
			foreach ($source->elements as $i => $element) {
				$this->write_native_scalar_vector($target, $temp, $element, $source->element_conversion($i));
			}
			$this->function->define(scalar_opcode::error_assign, [$slot, $temp]);
			return;
		}
		$type = $source->type_def();
		if ($source instanceof ast_call_expression && $type === $target) {
			$target_call = $source->has_direct_signature() ? $source->implementation() : null;
			$direct = $target_call instanceof ast_function_declaration || $target_call instanceof library_function
				|| ($target_call instanceof generic_call_binding && $target_call->shared_plan !== null);
			$binding = $source->callable_binding();
			$callback = $binding?->type_def() instanceof stored_callable_source
				|| ($binding !== null && ($this->locals[spl_object_id($binding)] ?? null) instanceof lowered_closure)
				|| ($source->qualifier === call_qualifier::stored_value && $source->receiver->type_def() instanceof stored_callable_source);
			if (($target instanceof native_module_value && ($direct || $callback))
				|| ($direct && (vector_storage_kind::of($target)?->scalar_wrapper() || self::string_hash($target) || self::published_text_collection($target) || self::native_payload_carrier($target) || $target instanceof text_builder_type))) {
				$this->call($source, $slot);
				return;
			}
		}
		if ($conversion !== value_conversion::identity || $type !== $target) Scalar_Lowering::unsupported($source);
		if ($source instanceof ast_index_expression && self::native_optional_hash_read($source)) {
			$this->hash_read_into($source, $slot);
			return;
		}
		if ($source instanceof ast_index_expression && $source->receiver->type_def() instanceof application_vector_type
			&& self::nullable_native_vector($target) && self::optional_collection_element($target) !== null) {
			$this->function->define(scalar_opcode::error_assign, [$slot, $this->sequence_source($source)]);
			return;
		}
		if ($source instanceof ast_index_expression && self::nested_sequence($source->receiver->type_def()) && !self::native_collection($source->receiver->type_def())) {
			$this->function->define(scalar_opcode::error_assign, [$slot, $this->sequence_source($source)]);
			return;
		}
		if ($source instanceof ast_index_expression && self::application_hash_field($source->receiver->type_def()) === lowered_hash_storage::string_text_tables->value) {
			$this->hash_read_into($source, $slot);
			return;
		}
		if ($source instanceof ast_index_expression && self::native_collection($source->receiver->type_def())) {
			$this->function->instructions[] = $this->native_collection_call($source->receiver, 'at', $source->index, $slot);
			return;
		}
		if ($source instanceof ast_call_expression && $source->has_direct_signature() && $source->implementation() instanceof generic_call_binding) {
			$this->call($source, $slot);
			return;
		}
		if (($source instanceof ast_call_expression || $source instanceof ast_new_expression) && ($fn = $this->runtime_binding($source, $type)) !== null) {
			$this->function->instructions[] = $this->runtime_call($fn, $source, $slot);
			return;
		}
		$this->function->define(scalar_opcode::error_assign, [$slot, $this->reference($source)]);
	}

	/** Use the published inactive representation for both unset and null assignment. */
	private function clear_native_value(scalar_place $slot, type_definition $type): void
	{
		$this->function->define(scalar_opcode::error_assign, [$slot, $this->opaque_slot($type)]);
	}
}
