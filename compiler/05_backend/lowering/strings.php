<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * A static span and a scoped owner. Project the owner only at the read.
 * Equality consumers need only zero/nonzero. Ordered consumers use the sign.
 * Stage 3: keep captured text live through ordinary and projected consumption.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXPRESSIONS)]
#[Responsibilities(Responsibility::REPRESENTATIONS, Responsibility::LIFETIME)]
#[MigrationPending('M06')]
final class lowered_literal_comparison implements lowered_operation
{
	public function __construct(public private(set) string $result, public private(set) scalar_place $owner,
		public private(set) string $bytes, public private(set) bool $literal_left, public private(set) bool $ordered)
	{
	}

	public function may_throw(): bool
	{
		return false;
	}
}

/**
 * Output one prepared byte string with its explicit length.
 * Stage 3: pass the explicit byte length through output even when text contains zero bytes.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::ARGUMENTS, Responsibility::REPRESENTATIONS)]
#[MigrationPending('M15')]
final readonly class lowered_output implements lowered_operation
{
	public function __construct(public string $bytes)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/**
 * Construct string storage from a byte literal.
 * Stage 3: initialize fresh string storage from the exact literal bytes.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::STORAGE)]
#[Responsibilities(Responsibility::CONSTRUCTION)]
#[MigrationPending('M08')]
final readonly class lowered_string_init implements lowered_operation
{
	public function __construct(public scalar_place $place, public string $bytes)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/**
 * Construct the executable-relative path string for a prepared PHP source location.
 * Stage 3: construct the path from the prepared source location using executable-relative storage.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::STORAGE)]
#[Responsibilities(Responsibility::CONSTRUCTION)]
#[MigrationPending('M08')]
final readonly class lowered_source_path implements lowered_operation
{
	public function __construct(public scalar_place $place, public string $path)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/**
 * A static suffix mutates an owner. Two counted inputs construct fresh storage.
 * Stage 3: distinguish mutation of a live suffix destination from fresh concatenation.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXPRESSIONS)]
#[Responsibilities(Responsibility::CONSTRUCTION, Responsibility::LIFETIME)]
#[MigrationPending('M06')]
final class lowered_string_bytes implements lowered_operation
{
	public function __construct(public private(set) scalar_place $destination,
		public private(set) string|scalar_place $right, public private(set) string|scalar_place|null $left = null)
	{
		if ($left === null && !is_string($right)) throw new \LogicException('Owner append uses string transfer');
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/**
 * String-to-string operations on resolved places. Only construction starts a new lifetime.
 * Stage 3: separate operations that begin a string lifetime from updates to live storage.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OWNERSHIP)]
#[Responsibilities(Responsibility::LIFETIME, Responsibility::CONSTRUCTION)]
#[MigrationPending('M08')]
enum string_transfer: string
{
	case copy = 'copy';
	case replace = 'replace';
	case move = 'move';
	case append = 'append';
}

/**
 * Transfer binary string contents between two resolved storage locations.
 * Stage 3: apply the selected copy or move to the already resolved source and target slots.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::OWNERSHIP)]
#[Responsibilities(Responsibility::LIFETIME, Responsibility::STORAGE)]
#[MigrationPending('M08')]
final readonly class lowered_string_transfer implements lowered_operation
{
	public function __construct(public string_transfer $op, public scalar_place $destination, public scalar_place $source)
	{
	}

	public function may_throw(): bool
	{
		return $this->op !== string_transfer::move;
	}
}

/**
 * Construct an owned string using the formatter selected during preparation.
 * Stage 3: construct the owned text through the formatter chosen during preparation.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::CONVERSIONS)]
#[Responsibilities(Responsibility::PROVIDERS, Responsibility::CONSTRUCTION)]
#[MigrationPending('M06')]
final readonly class lowered_string_format implements lowered_operation
{
	public function __construct(public scalar_place $place, public string $formatter, public int|string $value)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/**
 * Reserve the result across its argument evaluation scope. Its lifetime starts on successful return.
 * Stage 3: reserve the result across argument evaluation and start its lifetime on success.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::RETURNS)]
#[Responsibilities(Responsibility::STORAGE, Responsibility::LIFETIME)]
#[MigrationPending('M11')]
final readonly class lowered_string_result implements lowered_operation
{
	public function __construct(public scalar_place $place)
	{
	}

	public function may_throw(): bool
	{
		return false;
	}
}

/**
 * Read one initialized binary string for output.
 * Stage 3: keep initialized binary text live through the output call.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::RUNTIME)]
#[Responsibilities(Responsibility::ARGUMENTS, Responsibility::LIFETIME)]
#[MigrationPending('M15')]
final readonly class lowered_string_echo implements lowered_operation
{
	public function __construct(public scalar_place $place)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/**
 * Lower output operands in written order.
 * Stage 3: keep captured text live through ordinary and projected consumption.
 */
#[Stage(Stage::LOWERING)]
#[Subject(Subject::EXPRESSIONS)]
#[Responsibilities(Responsibility::REPRESENTATIONS, Responsibility::LIFETIME)]
#[MigrationPending('M06')]
trait Lowered_String_Output
{
	private static function formatter_call(ast_call_expression $call): bool
	{
		return $call->receiver !== null && $call->runtime_binding() !== null
			&& $call->runtime_binding() === $call->receiver->type_def()->native_string_formatter();
	}

	/** Use the formatter preparation selected and hold a user receiver through dispatch. */
	private function format_string(scalar_place $place, ast_expression $input, runtime_function|ast_function_declaration $formatter): void
	{
		$type = $input->type_def();
		if ($formatter instanceof library_function) {
			$this->function->instructions[] = new lowered_string_result($place);
			$this->function->define(scalar_opcode::call, [$this->reference($input)], Scalar_Lowering::library_signature($formatter), $place);
		} elseif ($formatter instanceof runtime_function && $type->scalar_kind() === value_kind::null) {
			$this->function->instructions[] = $this->converted_text($place, $input, value_conversion::format_null_t);
		} elseif ($formatter instanceof runtime_function && $input->operand_type()->scalar_kind() === value_kind::integer
			&& $input->operand_type()->integer_fits_int64() && $formatter === $input->operand_type()->native_string_formatter()) {
			// Decimal formatting consumes the normalized word regardless of the stored integer width.
			$word = $this->numeric_operand_word($input, $input->operand_conversion(), $input->operand_type());
			$this->function->instructions[] = new lowered_string_format($place, 'int64', $word);
		} elseif ($formatter instanceof runtime_function && $type instanceof text_builder_type && $formatter->header === '') {
			$this->function->instructions[] = new lowered_runtime_call($formatter->symbol, '',
				[$this->native_formatter_input($input)], $place, native_access::method, binding: $formatter);
		} elseif ($formatter instanceof runtime_function && $formatter->header === '') {
			$this->function->instructions[] = match ($type->scalar_kind()) {
				value_kind::string => new lowered_string_transfer(string_transfer::copy, $place, $this->string_operand($input)),
				value_kind::boolean => new lowered_string_format($place, 'bool', $this->value($input)),
				value_kind::floating => $this->converted_text($place, $input, value_conversion::format_float64),
				default => Scalar_Lowering::unsupported($input),
			};
		} elseif ($formatter instanceof runtime_function) {
			$payload = $input->operand_type();
			$conversion = $input->operand_conversion();
			$argument = match (true) {
				$payload->scalar_kind() === value_kind::string && $type === $payload => new lowered_runtime_argument('string', $this->string_operand($input)),
				Lowered_Declarations::scalar_storage($payload) === 'u64' && $type === $payload => new lowered_runtime_argument('uint64', $this->value($input)),
				$payload->signed_word_scalar(), self::word_scalar($payload) => new lowered_runtime_argument(
					self::payload_argument($payload, 'exact_int'), $this->numeric_operand_word($input, $conversion, $payload)),
				self::native_handle($type), $type instanceof text_builder_type => $this->native_formatter_input($input),
				default => Scalar_Lowering::unsupported($input),
			};
			$this->function->instructions[] = new lowered_runtime_call(ltrim($formatter->symbol, ':'), $formatter->header, [$argument], $place,
				$formatter->receiver_method ? native_access::method : native_access::function_call, binding: $formatter);
		} else {
			$owner = Resolved_Value::record_owner($type);
			if ($owner === null || Resolved_Value::storage_mode($owner) !== value_storage_mode::shared) Scalar_Lowering::unsupported($input);
			$this->function->instructions[] = new lowered_string_result($place);
			$this->scoped(function () use ($place, $input, $owner, $formatter) {
				$selected = $this->owner_snapshot(builtin_drop::shared, $input);
				// A concrete class can use its existing virtual slot even when
				// the prepared formatting contract came from an interface.
				$formatter = self::formatter_slot($owner->payload, $formatter);
				if ($formatter->parent->kind === record_kind::interface_type) {
					$this->requirements?->require_at('object-identity', $input);
					$signature = $this->interface_contract($formatter);
					$receiver = $this->function->require_owner($selected, null);
					$target = $this->function->interface_target($selected, $signature);
				} else {
					$signature = $this->signatures[spl_object_id($formatter)] ?? Scalar_Lowering::unsupported($input);
					$receiver = $this->function->require_owner($selected, $this->declarations->layout($owner->payload, $this->function, true));
					$receiver = $this->function->base_place($receiver, $signature->parameter_types[0]);
					$target = $formatter->has_virtual_dispatch() ? $this->function->field($receiver, '@method_' . $formatter->short_name) : null;
				}
				$this->function->define(scalar_opcode::call, [$receiver], $signature, $place, $target);
			});
		}
		$this->guard_native_slot($place);
	}

	/** Preserve erased dispatch when there is no concrete class slot. */
	private static function formatter_slot(record_type_definition $receiver, ast_function_declaration $contract): ast_function_declaration
	{
		if ($contract->parent->kind !== record_kind::interface_type) return $contract;
		for ($r = $receiver; $r !== null && $r->declaration->kind === record_kind::class_type; $r = $r->base()) {
			$method = $r->declaration->method($contract->short_name);
			if ($method !== null) return $method->has_virtual_dispatch() && !$method->is_abstract ? $method : $contract;
		}
		return $contract;
	}

	private function native_formatter_input(ast_expression $input): lowered_runtime_argument
	{
		$source = $this->reference($input);
		return new lowered_runtime_argument($source->type, $source);
	}

	private function string_literal_slot(string $bytes): scalar_place
	{
		$place = $this->function->place('string');
		$this->function->instructions[] = new lowered_string_init($place, $bytes);
		$this->guard_native_slot($place);
		return $place;
	}

	/**
	 * Use the conversion selected for a typed destination, cast or interpolation.
	 * Stage 3: retain the captured operand across ordinary and shared text conversion.
	 */
	#[Migrated('M06')]
	#[Action('text_conversion')]
	#[Consumes(Contract::SEMANTIC_CONVERSION)]
	#[Produces(Contract::PHYSICAL_CONVERSION)]
	private function converted_text(scalar_place $place, ast_expression $input, int $conversion, bool $interpolation = false): lowered_runtime_call|lowered_string_format
	{
		if ($conversion === value_conversion::format_float64 && $this->requirements?->provides('binary64-text')) {
			$this->requirements->need('binary64-text');
			return new lowered_string_format($place, 'binary64', $this->float_operand($input));
		}
		$type = $input->type_def();
		$boxed = self::box_kind($type) !== null;
		if ($conversion === value_conversion::format_null_t) {
			$this->value($input);
			$arguments = $parameters = [];
			$operand = 'nullptr';
		} elseif ($boxed) {
			$box = $this->boxed_text_operand($input, $interpolation);
			if ($type instanceof inline_box_type_definition && in_array($conversion, [value_conversion::unbox_typed, value_conversion::unbox_assignment], true)) {
				return $this->checked_box_extraction($place, $box, value_kind::string, $conversion);
			}
			$arguments = [new lowered_runtime_argument($type->name, $box)];
			$parameters = [new cpp_adapter_parameter($type, 'input', cpp_adapter_mode::const_reference)];
			$operand = 'input';
		} else {
			$arguments = [new lowered_runtime_argument('float64_bits', $this->float_operand($input))];
			$parameters = [new cpp_adapter_parameter($type, 'input', cpp_adapter_mode::value)];
			$operand = 'input';
		}
		$text = type_string::instance();
		$recipe = new cpp_inline_adapter('convert_text', $parameters,
			$text, 'return ' . $text->lower_cpp_conversion($conversion, $operand, source_type: $type) . ';', false,
			headers: array_merge($text->cpp_headers(), $type->cpp_headers(), $text->conversion_headers($conversion)), variant: (string)$conversion);
		return new lowered_runtime_call($recipe->pattern, $recipe->headers[0], $arguments, $place, adapter: new lowered_native_adapter($recipe));
	}

	/** Render the name or string backing of an already selected enum tag. */
	private function enum_text(scalar_place $place, enum_type_definition $type, int|string $tag_value, bool $name): lowered_runtime_call
	{
		if ($name && ($lookup = $this->declarations->integer_enum_lookup($type)) !== null) {
			$this->function->constants += $lookup->embeds;
			return new lowered_runtime_call('integer_enum_name', 'scpp/string.hpp', [new lowered_runtime_argument('int', $tag_value)], $place, adapter: $lookup->names(),
				enum_cases: new lowered_enum_cases($type->name, enum_case_use::name, $lookup->cases));
		}
		$cases = $constants = [];
		foreach ($type->declaration->cases as $case) {
			$key = 'case:' . $type->name . '::' . $case->short_name;
			$contract = $this->declarations->constants[$key];
			$this->function->constants[$key] = $contract->value;
			$constants[$case->short_name] = $contract;
			$text = $name ? $case->short_name : $contract->backing_bytes;
			$tag = $contract->cpp_word();
			$cases[] = 'case ' . $tag . ': return scpp::string{' . Cpp_String_Literals::bytes($text) . ', ' . strlen($text) . '};';
		}
		$recipe = new cpp_inline_adapter('integer_enum_name', [new cpp_adapter_parameter(type_int64::instance(), 'value', cpp_adapter_mode::value)],
			$type->helper_function($name ? dependency_use::enum_name : dependency_use::enum_value)->return_type_def(),
			'switch (value) { ' . implode(' ', $cases) . ' default: throw std::runtime_error("Invalid value for enum helper"); }', false, headers: ['scpp/string.hpp', 'stdexcept']);
		return new lowered_runtime_call($recipe->pattern, 'scpp/string.hpp', [new lowered_runtime_argument('int', $tag_value)], $place,
			adapter: new lowered_native_adapter($recipe),
			enum_cases: new lowered_enum_cases($type->name, $name ? enum_case_use::name : enum_case_use::value, $constants));
	}

	/** A keyed interpolation requires its entry before applying the ordinary scalar text policy. */
	private function boxed_text_operand(ast_expression $value, bool $interpolation): scalar_place
	{
		$type = $value->type_def();
		if ($interpolation && $type instanceof boxed_type_definition && $type instanceof literal_key_interpolation_type
			&& $value instanceof ast_index_expression && $value->index instanceof ast_string_expression) {
			return $this->boxed_interpolation_entry($value, $type);
		}
		return $this->box_operand($value);
	}

	/** Construct owned text using the same prepared formatter for casts and insertions. */
	private function initialize_formatted_text(scalar_place $place, ast_expression $value, prepared_text_format $format, bool $interpolation = false): void
	{
		if ($format->formatter !== null) {
			$this->format_string($place, $value, $format->formatter);
			return;
		}
		$conversion = $format->conversion ?? throw new \LogicException('Expected an owned text formatter');
		if ($conversion === (value_conversion::EXTRACT | value_conversion::identity) && $value->value_type()->scalar_kind() === value_kind::string) {
			$this->initialize_string($place, $value, $conversion);
			return;
		}
		if ($conversion & value_conversion::EXTRACT) {
			$this->write_carrier_conversion($place, type_string::instance(), $value, $conversion);
		} elseif ($conversion === value_conversion::identity && !$value instanceof ast_interpolation_name) {
			$this->initialize_string($place, $value);
			return;
		} elseif ($conversion === value_conversion::unbox_explicit && (!$interpolation || $this->requirements?->provides('inline-boxed-scalars'))) {
			$this->function->define(scalar_opcode::box_to_string, [$this->boxed_text_operand($value, $interpolation), $place]);
		} else {
			$this->function->instructions[] = match ($conversion) {
				value_conversion::identity => new lowered_string_transfer(string_transfer::copy, $place, $this->reference($value)),
				value_conversion::format_null_t, value_conversion::format_float64, value_conversion::unbox_explicit =>
					$this->converted_text($place, $value, $conversion, $interpolation),
				value_conversion::format_uint8 => new lowered_string_format($place, 'uint8', $this->value($value)),
				value_conversion::format_int64 => new lowered_string_format($place, 'int64', $this->value($value)),
				value_conversion::format_bool_t => new lowered_string_format($place, 'bool', $this->value($value)),
				default => Scalar_Lowering::unsupported($value),
			};
		}
		$this->guard_native_slot($place);
	}

	/** Publish a new lifetime immediately after successful construction, before later operands. */
	private function initialize_string(scalar_place $place, ast_expression $expr, int $conversion = value_conversion::identity): void
	{
		if ($expr instanceof ast_call_expression && self::weak_lookup($expr) !== null) {
			$this->function->instructions[] = new lowered_string_init($place, '');
			$this->guard_native_slot($place);
			$this->call($expr, $place);
			return;
		}
		if ($expr instanceof ast_field_expression) $expr = $expr->archive_read ?? $expr;
		if ($expr instanceof ast_index_expression && $expr->collection_call) $expr = $expr->collection_call;
		if ($conversion === value_conversion::identity && ($selected = $this->selected_string_operand($expr)) !== null) {
			$this->function->instructions[] = new lowered_string_transfer(string_transfer::copy, $place, $selected);
			$this->guard_native_slot($place);
			return;
		}
		if ($conversion === value_conversion::identity && self::buffer_read($expr)) {
			$this->function->instructions[] = new lowered_string_init($place, '');
			$this->guard_native_slot($place);
			$this->scoped(fn() => $this->call($expr, $place));
			return;
		}
		if (($moved = self::moved_source($expr)) !== null && $conversion === value_conversion::identity) {
			$this->function->instructions[] = new lowered_string_init($place, '');
			$this->guard_native_slot($place);
			$this->store_string($place, $this->reference($moved), true);
			return;
		}
		$expr = $this->awaited_operand($expr);
		if ($conversion === value_conversion::identity && $expr instanceof ast_cast_expression
			&& $expr->type_def()->scalar_kind() === value_kind::string && $expr->alternative_conversion !== null
			&& self::reserved_text_sentinel($expr->operand->type_def())) {
			$this->function->instructions[] = new lowered_string_init($place, '');
			$this->guard_native_slot($place);
			$this->scoped(function () use ($place, $expr) {
				$source = $this->runtime_carrier_operand($expr->operand);
				$present = $this->function->define(scalar_opcode::result_present, [$source]);
				$this->on_success($present, fn() => $this->function->define(scalar_opcode::result_copy_payload, [$place, $source]));
			});
			return;
		}
		if ($expr instanceof ast_cast_expression && $expr->text_format !== null) {
			if ($expr->alternative_conversion !== null && ($expr->operand->has_projected_sentinel()
				|| $this->split_sentinel($expr->operand->type_def())
				|| ($expr->operand->type_def() instanceof aggregate_result_type_definition && $expr->operand->type_def()->has_reserved_text_alternatives()))) {
				$this->function->instructions[] = new lowered_string_init($place, '');
				$this->guard_native_slot($place);
				$this->active_result($expr->operand, function () use ($place, $expr) {
					$part = $this->function->place('string');
					$this->initialize_formatted_text($part, $expr->operand, $expr->text_format);
					$this->function->instructions[] = new lowered_string_transfer(string_transfer::move, $place, $part);
				}, function ($word) use ($place, $expr) {
					$part = $this->function->place('string');
					$this->convert_sentinel($part, $expr, $word);
					$this->guard_native_slot($part);
					$this->function->instructions[] = new lowered_string_transfer(string_transfer::move, $place, $part);
				});
			} elseif ($expr->alternative_conversion !== null) {
				$this->convert_active_value($place, $expr);
				$this->guard_native_slot($place);
			} else $this->initialize_formatted_text($place, $expr->operand, $expr->text_format);
			return;
		}
		if ($expr instanceof ast_interpolation_expression || $expr instanceof ast_interpolation_name) {
			$format = $expr->text_format ?? throw new \LogicException('Interpolation is not prepared');
			$this->initialize_formatted_text($place, $expr instanceof ast_interpolation_expression ? $expr->operand : $expr, $format, interpolation: true);
			return;
		}
		if ($expr instanceof ast_call_expression && self::formatter_call($expr)) {
			$this->format_string($place, $expr->receiver, $expr->runtime_binding());
			return;
		}
		$lookup = prepared_map_lookup::immediate_for($expr);
		if (($lookup || $expr instanceof ast_selection_expression) && $conversion === value_conversion::identity && $expr->type_def()->scalar_kind() === value_kind::string) {
			$this->function->instructions[] = new lowered_string_init($place, '');
			$this->guard_native_slot($place);
			$write = function (ast_expression $arm, int $convert) use ($place) {
				if ($arm->completion() === return_behavior::no_continuation) {
					$this->write_selected_value($place, $arm);
					return;
				}
				if ($convert === value_conversion::identity) $source = $this->string_operand($arm);
				else {
					$source = $this->materialize_string($arm, $convert);
				}
				$this->function->instructions[] = new lowered_string_transfer(string_transfer::replace, $place, $source);
			};
			if ($lookup) {
				$this->map_read($lookup, $place, fallback: fn() => $write($expr->right, $expr->right_conversion));
			} elseif ($expr instanceof ast_ternary_expression && $expr->when_true === null) {
				$this->short_string($place, $expr, $write);
			} else $this->write_conditional($expr, $write);
			return;
		}
		if ($expr instanceof ast_binary_expression && $expr->operator === binary_operator::coalesce
			&& ($expr->left->type_def() instanceof carrier_type_definition || ($expr->left instanceof ast_index_expression && $expr->left->coalescing_lookup !== null && self::string_hash($expr->left->receiver->type_def())))) {
			$this->function->instructions[] = new lowered_string_init($place, '');
			$this->guard_native_slot($place);
			$carrier = $expr->left->type_def() instanceof carrier_type_definition ? null : $this->coalescing_hash_lookup($expr->left);
			$this->write_native_coalesce($place, $expr, $carrier);
			return;
		}
		if ($conversion === (value_conversion::EXTRACT | value_conversion::identity) && $expr->value_type()->scalar_kind() === value_kind::string) {
			$this->function->instructions[] = new lowered_string_init($place, '');
			$this->guard_native_slot($place);
			$this->scoped(fn() => $this->extract_string($place, $expr));
			return;
		}
		if ($expr instanceof ast_name_expression && ($decl = $expr->declaration()) instanceof ast_constant_declaration && $expr->type_def()->scalar_kind() === value_kind::string) {
			$key = $this->constant_key($expr, $decl);
			$bytes = $this->declarations->constants[$key]->backing_bytes;
			$this->function->constants[$key] = 'bytes=' . bin2hex($bytes);
			$init = new lowered_string_init($place, $bytes);
		} elseif ($expr instanceof ast_name_expression && ($source = $expr->declaration()) instanceof php_source_path) {
			$path = $expr->source()->path;
			$root = $this->declarations->source_root;
			if (str_starts_with($path, '/')) $path = $root === null ? basename($path) : Program_Loader::displacement($root, $path);
			$init = new lowered_source_path($place, $source === php_source_path::directory ? dirname($path) : $path);
		} elseif (in_array($conversion, [value_conversion::unbox_typed, value_conversion::unbox_assignment], true) && self::box_kind($expr->type_def()) !== null) {
			$init = $this->converted_text($place, $expr, $conversion);
		} elseif ($expr instanceof ast_call_expression && in_array($expr->runtime_binding()?->name(), ['enum_name', 'enum_value'], true)) {
			$operand = $expr->runtime_operands()[0];
			$type = $operand->type_def();
			if (!$type instanceof enum_type_definition) Scalar_Lowering::unsupported($expr);
			$init = $this->enum_text($place, $type, $this->value($operand), $expr->runtime_binding()->name() === 'enum_name');
		} elseif ($expr instanceof ast_field_expression && self::published_field($expr)) {
			$init = $this->native_field($expr, $place);
		} elseif ($expr instanceof ast_index_expression && $expr->receiver->type_def() instanceof constant_table_type) {
			$init = $this->constant_table_read($this->constant_table_source($expr->receiver), $this->value($expr->index), $place);
		} elseif ($expr instanceof ast_index_expression && $expr->receiver->member_borrow !== null) {
			$this->nullable_collection_read($expr, $place);
			$init = null;
		} elseif ($expr instanceof ast_index_expression && self::string_hash($expr->receiver->type_def())) {
			$init = $this->native_collection_call($expr->receiver, 'at', $expr->index, $place);
		} elseif (($segment = $this->segment_text_operand($expr)) !== null) {
			$init = new lowered_string_transfer(string_transfer::copy, $place, $segment);
		} elseif ($expr instanceof ast_index_expression && vector_storage_kind::of($expr->receiver->type_def()) === vector_storage_kind::strings) {
			$vector = $this->string_vector_operand($expr->receiver, false);
			$this->function->define(scalar_opcode::vector_read_string, [$vector, $this->value($expr->index), $place]);
			$init = null;
		} elseif ($expr instanceof ast_call_expression && $expr->receiver !== null && $this->exception_operand($expr->receiver) && $expr->implementation() instanceof runtime_function && in_array($expr->name, ['get_message', 'get_file'], true) && !$expr->arguments) {
			$this->function->define($expr->name === 'get_file' ? scalar_opcode::error_file : scalar_opcode::error_message, [$this->error_value($expr->receiver, 'exception'), $place]);
			$init = null;
		} elseif ($expr instanceof ast_call_expression && $expr->type_def()->scalar_kind() === value_kind::string
			&& ($binding = $this->runtime_binding($expr, $expr->type_def())) !== null) {
			$init = $this->runtime_call($binding, $expr, $place);
		} elseif ($expr instanceof ast_string_expression) $init = new lowered_string_init($place, $expr->bytes());
		elseif ($expr instanceof ast_interpolated_string) {
			foreach ($expr->parts as $i => $part) {
				if ($i === 0) $this->initialize_string($place, $part);
				else $this->scoped(fn() => $this->append_operand($place, $part));
			}
			return;
		} elseif ($this->borrowed_string($expr)) $init = new lowered_string_transfer(string_transfer::copy, $place, $this->reference($expr));
		elseif ($expr instanceof ast_binary_expression && $expr->execution_type() instanceof boxed_type_definition) {
			$this->function->instructions[] = new lowered_string_result($place);
			$this->boxed_operation($expr, $place);
			$init = null;
		} elseif ($expr instanceof ast_binary_expression && $expr->string_append
			&& in_array($expr->left_conversion, [value_conversion::identity, value_conversion::EXTRACT | value_conversion::identity], true)
			&& in_array($expr->right_conversion, [value_conversion::identity, value_conversion::EXTRACT | value_conversion::identity], true)) {
			if ($expr->left_conversion === value_conversion::identity && $expr->right_conversion === value_conversion::identity
				&& self::static_join($expr->left, $expr->right)) {
				$left = $this->join_input($expr->left);
				$init = new lowered_string_bytes($place, $this->join_input($expr->right), $left);
			} else {
				$this->initialize_string_operator_operand($place, $expr->left, $expr->left_conversion);
				$this->scoped(fn() => $this->append_operand($place, $expr->right, $expr->right_conversion));
				return;
			}
		} elseif ($expr instanceof ast_call_expression && ($expr->qualifier === call_qualifier::stored_value
			|| $expr->callable_binding() !== null || $expr->blocking_producer() !== null
			|| $expr->implementation() instanceof ast_function_declaration || $expr->implementation() instanceof generic_call_binding
			|| $expr->implementation() instanceof library_function || $expr->runtime_binding() instanceof runtime_byte_operation) && $expr->reference_origin() === null) {
			$this->function->instructions[] = new lowered_string_result($place);
			$this->scoped(fn() => $this->call($expr, $place));
			$init = null;
		} else Scalar_Lowering::unsupported($expr);
		if ($init !== null) $this->function->instructions[] = $init;
		$this->guard_native_slot($place);
	}

	/** Only a literal and a side-effect-free local or another literal can share one acquisition. */
	private static function static_join(ast_expression $left, ast_expression $right): bool
	{
		$first = $left->static_bytes(value_conversion::identity) !== null;
		$second = $right->static_bytes(value_conversion::identity) !== null;
		return ($first && ($second || $right->direct_local_read())) || ($second && $left->direct_local_read());
	}

	/** Stabilize both string payloads in evaluation order before comparing their bytes. */
	private function compare_strings(ast_binary_expression $expr): int|string
	{
		$left_bytes = $expr->left->static_bytes($expr->left_conversion);
		$right_bytes = $expr->right->static_bytes($expr->right_conversion);
		if ($left_bytes !== null && $right_bytes !== null) return strcmp($left_bytes, $right_bytes) <=> 0;
		if ($left_bytes !== null || $right_bytes !== null) {
			$first = $left_bytes !== null;
			$owner = $first ? $this->string_operator_operand($expr->right, $expr->right_conversion)
				: $this->string_operator_operand($expr->left, $expr->left_conversion);
			$bytes = $left_bytes ?? $right_bytes;
			$result = $this->function->fresh_word();
			$this->function->instructions[] = new lowered_literal_comparison($result, $owner, $bytes, $first, $expr->operator->ordering());
			return $result;
		}
		// Both reads must be stable. A call can replace the selected owner even when it returns a reference.
		if (($expr->left_conversion | $expr->right_conversion) === value_conversion::identity
			&& $expr->left->direct_local_read()
			&& $expr->right->direct_local_read()) {
			$left = $this->reference($expr->left);
		} else {
			$left = $this->function->place('string');
			$this->initialize_string_operator_operand($left, $expr->left, $expr->left_conversion);
		}
		$right = $this->string_operator_operand($expr->right, $expr->right_conversion);
		return $this->function->define(scalar_opcode::string_compare, [$left, $right]);
	}

	/** Names and calls returning a reference designate live source storage. */
	private function borrowed_string(ast_expression $expr, int $conversion /** uint16 */ = value_conversion::identity): bool
	{
		return $conversion === value_conversion::identity && Lowered_Declarations::owned_text_storage($expr->type_def()) !== null
			&& (($expr instanceof ast_name_expression && !$expr->declaration() instanceof ast_constant_declaration && !$expr->declaration() instanceof php_source_path)
			|| ($expr instanceof ast_field_expression && !self::published_field($expr))
			|| ($expr instanceof ast_call_expression && $expr->reference_origin() !== null));
	}

	/** Reuse borrowed storage or materialize an owned expression in the active scope. */
	private function string_operand(ast_expression $expr, int $conversion = value_conversion::identity): scalar_place
	{
		if ($conversion === value_conversion::identity && ($selected = $this->selected_string_operand($expr)) !== null) return $selected;
		if ($expr instanceof ast_field_expression) $expr = $expr->archive_read ?? $expr;
		if ($this->borrowed_string($expr, $conversion)) return $this->reference($expr);
		return $this->materialize_string($expr, $conversion);
	}

	/** Capture the committed text in independent storage before the next operand runs. */
	private function mutation_text(ast_expression $expression): scalar_place
	{
		return $this->mutation_snapshot($expression, function (scalar_place $slot, $step) {
			if ($step instanceof ast_assignment_statement && $step->string_append) $this->append_string_compound($slot, $step);
			else {
				$conversion = $step->conversion();
				$this->replace_string($slot, $step->value, $conversion, $step->replacement);
			}
			return $this->copy_string_slot($slot);
		});
	}

	/** Borrow a selected string only after its compact carrier has been checked. */
	private function selected_string_operand(ast_expression $expr): ?scalar_place
	{
		$selected = $this->staged_operands[spl_object_id($expr)] ?? null;
		if ($selected?->type === 'string') return $selected;
		if ($expr instanceof prepared_mutation) return $this->mutation_text($expr);
		$carrier = $expr->checked_result;
		return $carrier instanceof aggregate_result_type_definition && $carrier->has_reserved_text_alternatives()
			? $this->checked_record_payload($expr) : null;
	}

	/** Construct an independently owned operand in the active scope. */
	private function materialize_string(ast_expression $expr, int $conversion /** uint16 */ = value_conversion::identity): scalar_place
	{
		$place = $this->function->place('string');
		$this->initialize_string($place, $expr, $conversion);
		return $place;
	}

	/** The reserved state is the only representation that cannot be used as ordinary text. */
	private function checked_nullable_text(scalar_place $slot): scalar_place
	{
		$present = $this->function->define(scalar_opcode::result_present, [$slot]);
		$this->function->define(scalar_opcode::carrier_checked, [$present, 0]);
		return new scalar_place($slot->name, 'string');
	}

	/** Lend a live text slot to an immediate read. Owning uses copy through ordinary text transfer. */
	private function segment_text_operand(ast_expression $expr): ?scalar_place
	{
		if (!$this->function->signature->caller_vector_segment || !$expr instanceof ast_index_expression
			|| !($type = $expr->receiver->type_def()) instanceof segment_type || !$type->reads_vector_text()) return null;
		return $this->reference($expr);
	}

	/** Stabilize a temporary receiver until its checked read completes. */
	private function string_byte(ast_index_expression $expr): int|string
	{
		$field = $expr->receiver;
		if ($this->byte_view !== null && $field instanceof ast_field_expression && $field->receiver instanceof ast_name_expression) {
			$stable = $this->byte_view_length->initializer->arguments[0];
			if ($field->field === $stable->field && $field->receiver->refers_to($stable->receiver->local_def())) {
				return $this->function->define(scalar_opcode::view_at, [$this->byte_view, $this->value($expr->index)]);
			}
		}
		$conversion = value_conversion::identity;
		$type = $expr->receiver->type_def();
		if ($expr->byte_access === byte_index_access::native_member
			&& !(Lowered_Declarations::owned_text_storage($type) !== null && $this->requirements?->provides('canonical-string'))) {
			$spelling = $type->lower_cpp_index($expr->index, 'input', 'index');
			$out = $this->function->place();
			$this->scoped(function () use ($expr, $type, $spelling, $out, $conversion) {
				$recipe = new cpp_inline_adapter('string_index', [new cpp_adapter_parameter($type, 'input', cpp_adapter_mode::const_reference),
					new cpp_adapter_parameter(type_int64::instance(), 'index', cpp_adapter_mode::value)],
					$expr->type_def(), "return $spelling;", false, headers: $type->cpp_headers());
				$this->numeric_recipe($recipe, [new lowered_runtime_argument('string', $this->string_operand($expr->receiver, $conversion)), $this->value($expr->index)], $out);
			});
			return $this->function->load($out);
		}
		$read = fn() => $this->function->define(scalar_opcode::string_at,
			[$this->segment_text_operand($expr->receiver) ?? $this->string_operand($expr->receiver, $conversion), $this->value($expr->index)]);
		if ($expr->receiver instanceof ast_name_expression) return $read();
		$result = $this->function->place();
		$this->scoped(fn() => $this->function->store($result, $read()));
		return $this->function->load($result);
	}

	/** Evaluate the saved key and convert the RHS before checking current string bounds. */
	private function write_string_byte(ast_index_assignment $site): void
	{
		$place = $this->reference($site->receiver);
		$index = $this->value($site->index);
		$type = $site->receiver->type_def();
		$value = $this->word_operand($type->write_type(), $site->value, $site->conversion());
		if ($site->byte_access === byte_index_access::direct
			|| (Lowered_Declarations::owned_text_storage($type) !== null && $this->requirements?->provides('canonical-string'))) {
			$this->function->define(scalar_opcode::string_set, [$place, $index, $value]);
			return;
		}
		$parameters = [new cpp_adapter_parameter($type, 'target', cpp_adapter_mode::reference),
			new cpp_adapter_parameter(type_int64::instance(), 'index', cpp_adapter_mode::value),
			new cpp_adapter_parameter($type->write_type(), 'value', cpp_adapter_mode::value)];
		$body = $type->lower_cpp_write('target', $type->lower_cpp_key($site->index, 'index'), 'value');
		$recipe = new cpp_inline_adapter('string_index_replace', $parameters, type_void::instance(),
			$body . ';', false, headers: $type->cpp_headers());
		$this->function->instructions[] = new lowered_runtime_call($recipe->pattern, $recipe->headers[0],
			[new lowered_runtime_argument('string_ref', $place), new lowered_runtime_argument('int', $index),
				new lowered_runtime_argument('int', $value)], null, adapter: new lowered_native_adapter($recipe));
	}

	/** Select the ordinary string compound worker from the prepared operation. */
	public static function string_field_mutation(ast_statement $site): bool
	{
		return $site instanceof ast_property_compound && $site->string_append
			&& (($site->target instanceof ast_field_expression && $site->target->key_write_root === null)
				|| ($site->target instanceof ast_name_expression && $site->target->declaration() instanceof ast_global_declaration));
	}

	/** Select the destination once. An effectful RHS can replace its owner or change its contents. */
	private function append_string_field(ast_property_compound $site): void
	{
		$slot = $this->field_write_destination($site->target);
		if ($site->left_conversion() & value_conversion::EXTRACT) $this->append_carried_string($site, $slot);
		else $this->append_string_compound($slot, $site);
	}

	/** Preparation admits only identity literals and stable locals for a fresh join. */
	private function join_input(ast_expression $input): string|scalar_place
	{
		return $input->static_bytes(value_conversion::identity) ?? $this->reference($input);
	}

	/** Destination selection and write-back stay with the caller. */
	private function append_operand(scalar_place $target, ast_expression $input, int $conversion = value_conversion::identity): void
	{
		if (($bytes = $input->static_bytes($conversion)) !== null) {
			if ($bytes !== '') $this->function->instructions[] = new lowered_string_bytes($target, $bytes);
			return;
		}
		$source = $this->string_operator_operand($input, $conversion);
		$this->function->instructions[] = new lowered_string_transfer(string_transfer::append, $target, $source);
	}

	private function string_operator_operand(ast_expression $input, int $conversion): scalar_place
	{
		return $this->checked_string_operator_payload($input, $conversion) ?? $this->string_operand($input, $conversion);
	}

	/** Own the left operand across later effects. */
	private function initialize_string_operator_operand(scalar_place $place, ast_expression $input, int $conversion): void
	{
		$source = $this->checked_string_operator_payload($input, $conversion);
		if ($source === null) {
			$this->initialize_string($place, $input, $conversion);
			return;
		}
		$this->function->instructions[] = new lowered_string_transfer(string_transfer::copy, $place, $source);
		$this->guard_native_slot($place);
	}

	/** Check the result state before exposing its string storage to an eager operation. */
	private function checked_string_operator_payload(ast_expression $input, int $conversion): ?scalar_place
	{
		if ($conversion !== (value_conversion::EXTRACT | value_conversion::identity)) return null;
		$type = $input->type_def();
		if ($type instanceof aggregate_result_type_definition && $type->has_reserved_text_alternatives()) return $this->checked_record_payload($input);
		if (!self::string_result_carrier($type) || !$this->authored_text_result()) return null;
		$carrier = $this->native_payload_operand($input);
		$present = $this->function->define(scalar_opcode::result_present, [$carrier]);
		$this->function->define(scalar_opcode::carrier_checked, [$present, 0]);
		return new scalar_place($this->function->define(scalar_opcode::result_payload, [$carrier, 1]), 'string');
	}

	/** Keep a private copy of selected text across later writes to its source. */
	private function copy_string_slot(scalar_place $source): scalar_place
	{
		$copy = $this->function->place('string');
		$this->function->instructions[] = new lowered_string_transfer(string_transfer::copy, $copy, $source);
		return $this->guard_native_slot($copy);
	}

	/** Preserve the old value across RHS effects and publish the completed concatenation. */
	private function append_string_compound(scalar_place $target, ast_assignment_statement $site): void
	{
		if (($site->conversion() & ~value_conversion::EXTRACT) !== value_conversion::identity || $site->left_conversion() !== value_conversion::identity
			|| $site->write_back() !== value_conversion::identity) Scalar_Lowering::unsupported($site);
		if ($site->simple_compound_rhs() || $site->value instanceof ast_string_expression) {
			$this->append_operand($target, $site->value, $site->conversion());
			return;
		}
		$snapshot = $this->copy_string_slot($target);
		$this->append_operand($snapshot, $site->value, $site->conversion());
		$this->store_string($target, $snapshot, owned: true);
	}

	/** Replace initialized storage, taking bytes only from a private temporary. */
	private function store_string(scalar_place $target, scalar_place $value, bool $owned): void
	{
		$transfer = $owned ? string_transfer::move : string_transfer::replace;
		$this->function->instructions[] = new lowered_string_transfer($transfer, $target, $value);
	}

	/** Keep RHS temporaries live through mutation and release them at the statement boundary. */
	private function string_assignment(scalar_place $place, ast_assignment_statement $s): void
	{
		if ($s->string_append) {
			$this->scoped(fn() => $this->append_string_compound($place, $s));
			return;
		}
		$this->scoped(fn() => $this->replace_string($place, $s->value, $s->conversion(), $s->replacement));
	}

	/** Materialize the RHS before any delayed selection. Transfer private temporaries directly. */
	private function replace_string(scalar_place|\Closure $destination, ast_expression $rhs, int $conversion /** uint16 */,
		?replacement_mode $mode): void
	{
		$consume = $mode === replacement_mode::consume && $destination instanceof scalar_place;
		$borrowed = !$consume && $this->borrowed_string($rhs, $conversion);
		$value = $consume ? $this->reference($rhs->operand)
			: ($borrowed ? $this->reference($rhs) : $this->materialize_string($rhs, $conversion));
		$this->store_string($destination instanceof scalar_place ? $destination : $destination(), $value, owned: !$borrowed);
	}

	/** Evaluate and write each operand within its own lifetime boundary. */
	private function output(ast_echo_statement $statement): void
	{
		foreach ($statement->values as $i => $value) {
			$format = $statement->text_formats[$i];
			if ($format->formatter !== null) {
				$this->scoped(function () use ($value, $format) {
					$place = $this->function->place('string');
					$this->format_string($place, $value, $format->formatter);
					$this->function->instructions[] = new lowered_string_echo($place);
				});
				continue;
			}
			if ($format->output === text_output_transport::discard) {
				$this->discard_expression($value);
				return;
			}
			$this->direct_text_output($value, $format->output);
		}
	}

	/** Consume the selected writer with its native operand transport. */
	private function direct_text_output(ast_expression $value, text_output_transport $transport): void
	{
		switch ($transport) {
			case text_output_transport::bytes:
				if ($value instanceof ast_string_expression) {
					$this->function->instructions[] = new lowered_output($value->bytes());
				} elseif ($value instanceof ast_name_expression && $this->borrowed_string($value)) {
					$this->function->instructions[] = new lowered_string_echo($this->reference($value));
				} else {
					$this->scoped(fn() => $this->function->instructions[] = new lowered_string_echo($this->string_operand($value)));
				}
				return;
			case text_output_transport::integer:
			case text_output_transport::boolean:
				$op = $transport === text_output_transport::boolean ? scalar_opcode::echo_php_bool : scalar_opcode::echo_int;
				$this->scoped(fn() => $this->output_word($value, $op));
				return;
			case text_output_transport::tagged:
				$this->scoped(fn() => $this->tagged_output($value));
				return;
			case text_output_transport::floating:
			case text_output_transport::unsigned_integer:
			case text_output_transport::null_value:
				$this->native_text_output($value, $transport, $value->type_def());
				return;
		}
	}

	/** A checked by-value vector element survives through its field's output. */
	private function output_word(ast_expression $value, scalar_opcode $op): void
	{
		if ($value instanceof ast_field_expression && $value->receiver instanceof ast_index_expression
			&& ($vector = $value->receiver->receiver->type_def()) instanceof vector_type_definition
			&& $vector->element_type instanceof record_type_definition
			&& ($drop = $this->declarations->destructors[$vector->element_type->declaration->name()] ?? null) !== null) {
			$record = $this->function->place($this->sequence_type($vector));
			$this->function->store($record, $this->function->load($this->sequence_source($value->receiver)));
			$this->function->instructions[] = new lowered_cleanup_local($drop, $record);
			++$this->next_guard;
			$word = $this->function->load($this->function->field($record, $value->field));
		} else $word = $this->value($value);
		$this->function->define($op, [$word]);
	}

	/** Invoke the selected writer for a floating value, a full-width unsigned word or an evaluated null. */
	private function native_text_output(ast_expression $value, text_output_transport $transport, type_definition $type, ?scalar_place $floating = null): void
	{
		if ($transport === text_output_transport::floating && $this->requirements?->provides('binary64-text')) {
			$this->requirements->need('binary64-text');
			$this->scoped(function () use ($value, $floating) {
				$word = $floating === null ? $this->float_operand($value) : $this->function->load($floating);
				$place = $this->function->place('string');
				$this->function->instructions[] = new lowered_string_format($place, 'binary64', $word);
				$this->guard_native_slot($place);
				$this->function->instructions[] = new lowered_string_echo($place);
			});
			return;
		}
		if ($transport === text_output_transport::unsigned_integer && $this->requirements?->provides('unsigned-integer-output')) {
			$this->scoped(fn() => $this->output_word($value, scalar_opcode::echo_uint));
			return;
		}
		$operand = 'value';
		if ($transport === text_output_transport::null_value) {
			$this->value($value);
			if ($this->requirements?->provides('canonical-string')) {
				$this->function->instructions[] = new lowered_output('null');
				return;
			}
			$parameters = $arguments = [];
			$operand = 'nullptr';
		} else {
			$parameters = [new cpp_adapter_parameter($type, $operand, cpp_adapter_mode::value)];
			$arguments = [$transport === text_output_transport::floating
				? new lowered_runtime_argument('float64_bits', $floating === null ? $this->float_operand($value) : $this->function->load($floating))
				: new lowered_runtime_argument('uint64', $this->value($value))];
		}
		$recipe = new cpp_inline_adapter($type->name . '_output', $parameters, type_void::instance(),
			$type->lower_cpp_output($value, $operand), false, headers: $type->output_headers());
		$this->function->instructions[] = new lowered_runtime_call($recipe->pattern, $recipe->headers[0],
			$arguments, null, adapter: new lowered_native_adapter($recipe));
	}

	/** Pass the evaluated box or carrier state to the type's output strategy. */
	private function tagged_output(ast_expression $value, ?scalar_place $payload_slot = null, ?type_definition $type = null): void
	{
		$type ??= $value->type_def();
		if ($type instanceof aggregate_result_type_definition) {
			$this->active_result($value, fn($payload) => $this->tagged_output($value, $payload, $type->payload_type), function ($alternative) use ($type) {
				if ($type->false_only_sentinel()) return;
				if ($type->projection === value_projection::bool_sentinel) {
					$this->function->define(scalar_opcode::echo_php_bool, [$alternative]);
					return;
				}
				$message = $this->function->place('string');
				$this->function->define(scalar_opcode::error_message, [$alternative, $message]);
				$this->guard_native_slot($message);
				$this->function->instructions[] = new lowered_string_echo($message);
			});
			return;
		}
		if ($payload_slot !== null && $type->scalar_kind() === value_kind::string) {
			$this->function->instructions[] = new lowered_string_echo($payload_slot);
			return;
		}
		if ($payload_slot !== null && $type->scalar_kind() === value_kind::floating) {
			$this->native_text_output($value, text_output_transport::floating, $type, $payload_slot);
			return;
		}
		if ($payload_slot !== null && ($type->integer_fits_int64() || $type->scalar_kind() === value_kind::boolean)) {
			$op = $type->scalar_kind() === value_kind::boolean ? scalar_opcode::echo_php_bool : scalar_opcode::echo_int;
			$this->function->define($op, [$this->function->load($payload_slot)]);
			return;
		}
		$slot = $payload_slot ?? ($type instanceof boxed_type_definition ? $this->box_operand($value) : $this->native_payload_operand($value));
		if (self::reserved_text_sentinel($type)
			|| ($slot->type === 'nullable_string' && carrier_storage::reserved_layout($slot->type) !== null)) {
			$this->begin_flow();
			$present = $this->function->define(scalar_opcode::result_present, [$slot]);
			$this->on_success($present,
				fn() => $this->function->instructions[] = new lowered_string_echo(new scalar_place($slot->name, 'string')));
			return;
		}
		if (($slot->type === 'result_string' && $this->authored_text_result())
			|| $this->authored_word_result($slot->type)) {
			$word_result = lowered_word_result::tryFrom($slot->type);
			$this->begin_flow();
			$present = $this->function->define(scalar_opcode::result_present, [$slot]);
			$this->short_selection($present, function () use ($slot, $value, $word_result) {
				$payload = $this->function->define(scalar_opcode::result_payload, [$slot, 1]);
				if ($word_result === null) $this->function->instructions[] = new lowered_string_echo(new scalar_place($payload, 'string'));
				elseif ($word_result->payload()->scalar_kind() === value_kind::floating) {
					$word = $this->function->place('f64');
					$this->function->store($word, $payload);
					$this->native_text_output($value, text_output_transport::floating, $word_result->payload(), $word);
				} else $this->function->define($word_result->payload()->scalar_kind() === value_kind::boolean ? scalar_opcode::echo_php_bool : scalar_opcode::echo_int, [$payload]);
			}, function () use ($slot) {
				$error = $this->native_value_slot('exception');
				$this->function->define(scalar_opcode::result_error, [$error, $slot]);
				$message = $this->function->place('string');
				$this->function->define(scalar_opcode::error_message, [$error, $message]);
				$this->guard_native_slot($message);
				$this->function->instructions[] = new lowered_string_echo($message);
			});
			return;
		}
		if ($this->carrier_name($type) !== null) {
			// A split payload alone cannot distinguish an absent nullable from a boolean sentinel.
			$this->begin_flow();
			$present = $this->function->load($this->function->field($slot, 'present'));
			$payload = $this->function->field($slot, 'payload');
			$this->short_selection($present, fn() => $this->tagged_output($value, $payload, $type->payload_type), function () use ($type, $payload) {
				if ($type->result_protocol()?->projection === value_projection::bool_sentinel) {
					$this->function->define(scalar_opcode::echo_php_bool, [$this->function->load($payload)]);
				}
			});
			return;
		}
		if ($type instanceof boxed_type_definition && $this->requirements?->provides('inline-boxed-scalars')) {
			$this->requirements->need('inline-boxed-scalars');
			$owned = $this->function->place('string');
			$args = [$slot, $owned];
			if (inline_box_type_definition::has_private_packed_history()) $args[] = $type instanceof type_dynamic ? 'Object' : 'Array';
			$this->function->define(scalar_opcode::box_to_string, $args);
			$this->guard_native_slot($owned);
			$this->function->instructions[] = new lowered_string_echo($owned);
			return;
		}
		$parameters = [new cpp_adapter_parameter($type, 'input', cpp_adapter_mode::const_reference)];
		$args = [new lowered_runtime_argument($slot->type, $slot)];
		$body = $type->lower_cpp_output($value, 'input');
		$headers = $type->output_headers();
		$recipe = new cpp_inline_adapter('tagged_output', $parameters, type_void::instance(), $body, false, headers: $headers);
		$this->function->instructions[] = new lowered_runtime_call($recipe->pattern, $headers[0], $args, null, adapter: new lowered_native_adapter($recipe));
	}
}
