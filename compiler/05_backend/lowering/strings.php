<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Output one prepared byte string with its explicit length. */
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

/** Repeat a byte literal and output its owned temporary within this full expression. */
final readonly class lowered_repeat_output implements lowered_operation
{
	public string $bytes;
	public int|string $count;

	public function __construct(string $bytes, int|string $count)
	{
		$this->bytes = $bytes;
		$this->count = $count;
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/** Construct string storage from a byte literal, optionally repeating it before publication. */
final readonly class lowered_string_init implements lowered_operation
{
	public function __construct(public scalar_place $place, public string $bytes, public int|string|null $count)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/** Construct the executable-relative path string for a prepared PHP source location. */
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

/** String-to-string operations on resolved places. Only construction starts a new lifetime. */
enum string_transfer: string
{
	case copy = 'copy';
	case replace = 'replace';
	case move = 'move';
	case append = 'append';
}

/** Transfer binary string contents between two resolved storage locations. */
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

/** Construct an owned string using the formatter selected during preparation. */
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

/** Reserve the result across its argument evaluation scope. Its lifetime starts on successful return. */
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

/** Read one initialized binary string for output. */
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

/** Lower output operands in written order. A repeated literal owns its result through the echo call. */
trait Lowered_String_Output
{
	/** Use the formatter preparation selected and hold a user receiver through dispatch. */
	private function format_string(scalar_place $place, ast_expression $input, runtime_function|ast_function_declaration $formatter): void
	{
		$type = $input->type_def();
		if ($formatter instanceof runtime_function) {
			$payload = $type instanceof carrier_type_definition ? carrier_operand_payload($type) : $type;
			$argument = match (true) {
				$payload === type_string::instance() && $type === $payload => new lowered_runtime_argument('string', $this->string_operand($input)),
				$payload instanceof type_uint64 && $type === $payload => new lowered_runtime_argument('uint64', $this->value($input)),
				$payload === type_float64::instance() => new lowered_runtime_argument('float64_bits', $type === $payload ? $this->float_operand($input) : $this->carrier_extract($input)),
				$payload === type_bool::instance() => new lowered_runtime_argument('bool', $type === $payload ? $this->value($input) : $this->carrier_extract($input)),
				$payload === type_int64::instance(), $payload === type_uint8::instance(), $payload !== null && self::narrow_integer($payload) => new lowered_runtime_argument('exact_int', $type === $payload ? $this->value($input) : $this->carrier_extract($input)),
				self::native_handle($type), $type instanceof string_parts_builder_type => $this->native_formatter_input($input),
				default => Scalar_Lowering::unsupported($input),
			};
			$this->function->instructions[] = new lowered_runtime_call(ltrim($formatter->symbol, ':'), $formatter->header, [$argument], $place,
				$formatter->receiver_method ? native_access::method : native_access::function_call);
		} else {
			$owner = Lowered_Declarations::owner($type);
			if (!$owner instanceof shared_record_type_definition) Scalar_Lowering::unsupported($input);
			$this->function->instructions[] = new lowered_string_result($place);
			$this->scoped(function () use ($place, $input, $owner, $formatter) {
				$selected = $this->owner_snapshot(builtin_drop::shared, $input);
				if ($formatter->parent->kind === record_kind::interface_type) {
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
		$this->function->instructions[] = lowered_cleanup_local::owned_storage($place);
		++$this->next_guard;
	}

	private function native_formatter_input(ast_expression $input): lowered_runtime_argument
	{
		$source = $this->reference($input);
		return new lowered_runtime_argument($source->type, $source);
	}

	private function literal_repeat(ast_expression $v): bool
	{
		return $v::class === ast_call_expression::class && $v->type_def() === type_string::instance() && $v->blocking_producer() === null && $v->callable_binding() === null && $v->qualifier !== call_qualifier::stored_value && $v->implementation() instanceof runtime_function
				&& $v->implementation()->name() === 'str_repeat' && $v->receiver === null
				&& count($v->arguments) === 2 && $v->arguments[0] instanceof ast_string_expression
				&& $v->conversion(0) === value_conversion::identity && $v->conversion(1) === value_conversion::identity
				&& ($v->arguments[1] instanceof ast_integer_expression || $v->arguments[1] instanceof ast_name_expression);
	}

	private function string_literal_slot(string $bytes): scalar_place
	{
		$place = $this->function->place('string');
		$this->function->instructions[] = new lowered_string_init($place, $bytes, null);
		$this->function->instructions[] = lowered_cleanup_local::owned_storage($place);
		++$this->next_guard;
		return $place;
	}

	/** Use the conversion selected for a typed destination, cast or interpolation. */
	private function converted_text(scalar_place $place, ast_expression $input, int $conversion, bool $interpolation = false): lowered_runtime_call
	{
		$type = $input->type_def();
		$boxed = self::box_kind($type) !== null;
		if ($conversion === value_conversion::format_null_t) {
			$this->value($input);
			$arguments = $parameters = [];
			$operand = 'nullptr';
		} elseif ($boxed) {
			$box = $interpolation && $type instanceof type_mixed && $input instanceof ast_index_expression && $input->index instanceof ast_string_expression
				? $this->boxed_interpolation_entry($input, $type) : $this->box_operand($input);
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
			headers: array_merge($text->cpp_headers(), $type->cpp_headers(), $text->conversion_headers($conversion)));
		return new lowered_runtime_call($recipe->pattern, $recipe->headers[0], $arguments, $place, adapter: new lowered_native_adapter($recipe));
	}

	/** Render the name or string backing of an already selected enum tag. */
	private function enum_text(scalar_place $place, enum_type_definition $type, int|string $tag_value, bool $name): lowered_runtime_call
	{
		if ($name && ($lookup = $this->declarations->integer_enum_lookup($type)) !== null) {
			$this->function->constants += $lookup->embeds;
			return new lowered_runtime_call('integer_enum_name', 'scpp/string.hpp', [new lowered_runtime_argument('int', $tag_value)], $place, adapter: $lookup->names());
		}
		$cases = [];
		foreach ($type->declaration->cases as $case) {
			$key = 'case:' . $type->name . '::' . $case->short_name;
			$contract = $this->declarations->constants[$key];
			$this->function->constants[$key] = $contract->value;
			$text = $name ? $case->short_name : $contract->backing_bytes;
			$tag = $contract->cpp_word();
			$cases[] = 'case ' . $tag . ': return scpp::string{' . Cpp_String_Literals::bytes($text) . ', ' . strlen($text) . '};';
		}
		$recipe = new cpp_inline_adapter('integer_enum_name', [new cpp_adapter_parameter(type_int64::instance(), 'value', cpp_adapter_mode::value)],
			type_string::instance(), 'switch (value) { ' . implode(' ', $cases) . ' default: throw std::runtime_error("Invalid value for enum helper"); }', false, headers: ['scpp/string.hpp', 'stdexcept']);
		return new lowered_runtime_call($recipe->pattern, 'scpp/string.hpp', [new lowered_runtime_argument('int', $tag_value)], $place, adapter: new lowered_native_adapter($recipe));
	}

	/** Evaluate the insertion once and apply the formatting selected during preparation. */
	private function initialize_interpolation(scalar_place $place, ast_interpolation_expression|ast_interpolation_name $part): void
	{
		$value = $part instanceof ast_interpolation_expression ? $part->operand : $part;
		if ($part->text_formatter !== null) {
			$this->format_string($place, $value, $part->text_formatter);
			return;
		}
		$conversion = $part->conversion();
		if ($conversion & value_conversion::EXTRACT) {
			$this->write_carrier_conversion($place, type_string::instance(), $value, $conversion);
			$this->function->instructions[] = lowered_cleanup_local::owned_storage($place);
			++$this->next_guard;
			return;
		}
		if ($conversion === value_conversion::identity && $part instanceof ast_interpolation_expression) {
			$this->initialize_string($place, $value);
			return;
		}
		$init = match ($conversion) {
			value_conversion::identity => new lowered_string_transfer(string_transfer::copy, $place, $this->reference($value)),
			value_conversion::format_null_t, value_conversion::format_float64, value_conversion::unbox_explicit => $this->converted_text($place, $value, $conversion, interpolation: true),
			value_conversion::format_uint8 => new lowered_string_format($place, 'uint8', $this->value($value)),
			value_conversion::format_int64 => new lowered_string_format($place, 'int64', $this->value($value)),
			value_conversion::format_bool_t => new lowered_string_format($place, 'bool', $this->value($value)),
			default => Scalar_Lowering::unsupported($part),
		};
		$this->function->instructions[] = $init;
		$this->function->instructions[] = lowered_cleanup_local::owned_storage($place);
		++$this->next_guard;
	}

	/** Publish a new lifetime immediately after successful construction, before later operands. */
	private function initialize_string(scalar_place $place, ast_expression $expr, int $conversion = value_conversion::identity): void
	{
		$expr = $this->awaited_operand($expr);
		if ($expr instanceof ast_cast_expression && $expr->text_formatter !== null && $expr->conversion() === value_conversion::stringable_text) {
			$this->format_string($place, $expr->operand, $expr->text_formatter);
			return;
		}
		if ($expr instanceof ast_interpolation_expression || $expr instanceof ast_interpolation_name) {
			$this->initialize_interpolation($place, $expr);
			return;
		}
		if ($expr instanceof ast_call_expression && $expr->receiver !== null && $expr->runtime_binding() !== null
			&& $expr->runtime_binding() === $expr->receiver->type_def()->native_string_formatter()) {
			$this->format_string($place, $expr->receiver, $expr->runtime_binding());
			return;
		}
		if (self::extracted_cast($expr) && $expr->type_def() === type_string::instance()) {
			$this->write_carrier_conversion($place, $expr->type_def(), $expr->operand, $expr->conversion());
			$this->function->instructions[] = lowered_cleanup_local::owned_storage($place);
			++$this->next_guard;
			return;
		}
		if (($expr instanceof ast_ternary_expression || $expr instanceof ast_match_expression) && $conversion === value_conversion::identity && $expr->type_def() === type_string::instance()) {
			$this->function->instructions[] = new lowered_string_init($place, '', null);
			$this->function->instructions[] = lowered_cleanup_local::owned_storage($place);
			++$this->next_guard;
			if ($expr instanceof ast_ternary_expression && $expr->when_true === null) {
				if ($expr->condition->type_def() !== type_string::instance() || $expr->true_conversion !== value_conversion::identity) Scalar_Lowering::unsupported($expr);
				$this->begin_flow();
				$this->scoped(function () use ($place, $expr) {
					$source = $this->string_operand($expr->condition);
					$truth = $this->native_truth(type_string::instance(), new lowered_runtime_argument('string', $source), cpp_adapter_mode::const_reference);
					$keep = $this->label('keep');
					$fallback = $this->label('fallback');
					$done = $this->label('selected');
					$this->function->instructions[] = new lowered_branch('ne', $truth, 0, $keep, $fallback);
					$this->function->instructions[] = $keep;
					$this->function->instructions[] = new lowered_string_transfer(string_transfer::replace, $place, $source);
					$this->jump($done);
					$this->function->instructions[] = $fallback;
					$this->scoped(function () use ($place, $expr) {
						$source = $this->function->place('string');
						$this->initialize_string($source, $expr->when_false, $expr->false_conversion);
						$this->function->instructions[] = new lowered_string_transfer(string_transfer::replace, $place, $source);
					});
					$this->function->instructions[] = $done;
				});
				return;
			}
			$this->write_conditional($expr, function (ast_expression $arm, int $convert) use ($place) {
				if ($arm instanceof ast_throw_expression) {
					$this->write_selected_value($place, $arm);
					return;
				}
				if ($convert === value_conversion::identity) $source = $this->string_operand($arm);
				else {
					$source = $this->function->place('string');
					$this->initialize_string($source, $arm, $convert);
				}
				$this->function->instructions[] = new lowered_string_transfer(string_transfer::replace, $place, $source);
			});
			return;
		}
		if ($expr instanceof ast_binary_expression && $expr->operator === binary_operator::coalesce
			&& ($expr->left->type_def() instanceof carrier_type_definition || ($expr->left instanceof ast_index_expression && $expr->left->coalescing_lookup !== null && self::string_hash($expr->left->receiver->type_def())))) {
			$this->function->instructions[] = new lowered_string_init($place, '', null);
			$this->function->instructions[] = lowered_cleanup_local::owned_storage($place);
			++$this->next_guard;
			$carrier = $expr->left->type_def() instanceof carrier_type_definition ? null : $this->coalescing_hash_lookup($expr->left);
			$this->write_native_coalesce($place, $expr, $carrier);
			return;
		}
		if ($conversion === (value_conversion::EXTRACT | value_conversion::identity) && $expr->type_def() instanceof carrier_type_definition && $expr->type_def()->payload_type === type_string::instance()) {
			$this->function->instructions[] = new lowered_string_init($place, '', null);
			$this->function->instructions[] = lowered_cleanup_local::owned_storage($place);
			++$this->next_guard;
			$this->extract_string($place, $expr);
			return;
		}
		if ($expr instanceof ast_name_expression && ($decl = $expr->declaration()) instanceof ast_constant_declaration && $expr->type_def() === type_string::instance()) {
			$key = $decl->symbol_key();
			$bytes = $this->declarations->constants[$key]->backing_bytes;
			$this->function->constants[$key] = 'bytes=' . bin2hex($bytes);
			$init = new lowered_string_init($place, $bytes, null);
		} elseif ($expr instanceof ast_name_expression && ($source = $expr->declaration()) instanceof php_source_path) {
			$path = $expr->source()->path;
			$root = $this->declarations->source_root;
			if (str_starts_with($path, '/')) $path = $root === null ? basename($path) : Program_Loader::displacement($root, $path);
			$init = new lowered_source_path($place, $source === php_source_path::directory ? dirname($path) : $path);
		} elseif (in_array($conversion, [value_conversion::unbox_typed, value_conversion::unbox_assignment], true) && self::box_kind($expr->type_def()) !== null) {
			$init = $this->converted_text($place, $expr, $conversion);
		} elseif ($expr instanceof ast_cast_expression && in_array($expr->conversion(), [value_conversion::format_null_t, value_conversion::format_float64], true)) {
			$init = $this->converted_text($place, $expr->operand, $expr->conversion());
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
		} elseif ($expr instanceof ast_index_expression && ($expr->receiver->type_def() === type_vector_string::instance()
			|| ($expr->extract_receiver && $expr->receiver->type_def() instanceof type_result_vector_string))) {
			$vector = $expr->extract_receiver ? $this->checked_string_vector($expr->receiver) : $this->string_vector_operand($expr->receiver, false);
			$this->function->define(scalar_opcode::vector_read_string, [$vector, $this->value($expr->index), $place]);
			$init = null;
		} elseif ($expr instanceof ast_call_expression && $expr->receiver !== null && $this->exception_operand($expr->receiver) && $expr->implementation() instanceof runtime_function && in_array($expr->name, ['get_message', 'get_file'], true) && !$expr->arguments) {
			$this->function->define($expr->name === 'get_file' ? scalar_opcode::error_file : scalar_opcode::error_message, [$this->error_value($expr->receiver, 'exception'), $place]);
			$init = null;
		} elseif ($expr instanceof ast_cast_expression && $expr->conversion() === value_conversion::identity && $expr->operand->type_def() === type_string::instance()) {
			$this->initialize_string($place, $expr->operand);
			return;
		} elseif ($expr instanceof ast_cast_expression && in_array($expr->conversion(), [value_conversion::format_uint8, value_conversion::format_int64, value_conversion::format_bool_t], true)) {
			$formatter = match ($expr->conversion()) {
				value_conversion::format_uint8 => 'uint8',
				value_conversion::format_int64 => 'int64',
				value_conversion::format_bool_t => 'bool',
			};
			$init = new lowered_string_format($place, $formatter, $this->value($expr->operand));
		} elseif ($expr instanceof ast_cast_expression && $expr->text_formatter instanceof runtime_function && self::narrow_integer($expr->operand->type_def())) {
			$binding = $expr->text_formatter;
			$recipe = new cpp_inline_adapter('numeric_string', [new cpp_adapter_parameter($expr->operand->type_def(), 'input', cpp_adapter_mode::value)],
				type_string::instance(), 'return ' . $binding->symbol . '(input);', false, headers: [$binding->header]);
			$init = new lowered_runtime_call($recipe->pattern, $binding->header, [new lowered_runtime_argument('int', $this->value($expr->operand))],
				$place, adapter: new lowered_native_adapter($recipe));
		} elseif ($expr instanceof ast_cast_expression && self::box_kind($expr->operand->type_def()) !== null && $expr->conversion() === value_conversion::unbox_explicit) {
			$this->function->define(scalar_opcode::box_to_string, [$this->box_operand($expr->operand), $place]);
			$init = null;
		} elseif ($this->literal_repeat($expr)) $init = new lowered_string_init($place, $expr->arguments[0]->bytes(), $this->value($expr->arguments[1]));
		elseif ($expr instanceof ast_call_expression && ($binding = $this->runtime_binding($expr, type_string::instance())) !== null) {
			$init = $this->runtime_call($binding, $expr, $place);
		} elseif ($expr instanceof ast_string_expression) $init = new lowered_string_init($place, $expr->bytes(), null);
		elseif ($expr instanceof ast_interpolated_string) {
			foreach ($expr->parts as $i => $part) {
				if ($i === 0) $this->initialize_string($place, $part);
				else $this->scoped(fn() => $this->function->instructions[] = new lowered_string_transfer(string_transfer::append, $place, $this->string_operand($part)));
			}
			return;
		} elseif ($this->borrowed_string($expr)) $init = new lowered_string_transfer(string_transfer::copy, $place, $this->reference($expr));
		elseif ($expr instanceof ast_binary_expression && ($expr->operator === binary_operator::concatenate
			|| ($expr->operator === binary_operator::add && $expr->left->type_def() === type_string::instance() && $expr->right->type_def() === type_string::instance()))
			&& in_array($expr->left_conversion, [value_conversion::identity, value_conversion::EXTRACT | value_conversion::identity], true)
			&& in_array($expr->right_conversion, [value_conversion::identity, value_conversion::EXTRACT | value_conversion::identity], true)) {
			$this->initialize_string($place, $expr->left, $expr->left_conversion);
			$this->scoped(function () use ($expr, $place) {
				if ($expr->right_conversion === value_conversion::identity) $right = $this->string_operand($expr->right);
				else {
					$right = $this->function->place('string');
					$this->initialize_string($right, $expr->right, $expr->right_conversion);
				}
				$this->function->instructions[] = new lowered_string_transfer(string_transfer::append, $place, $right);
			});
			return;
		} elseif ($expr instanceof ast_call_expression && ($expr->callable_binding() !== null || $expr->blocking_producer() !== null || $expr->implementation() instanceof ast_function_declaration) && $expr->reference_origin() === null) {
			$this->function->instructions[] = new lowered_string_result($place);
			$this->scoped(fn() => $this->call($expr, $place));
			$init = null;
		} else Scalar_Lowering::unsupported($expr);
		if ($init !== null) $this->function->instructions[] = $init;
		$this->function->instructions[] = lowered_cleanup_local::owned_storage($place);
		++$this->next_guard;
	}

	private static function string_comparison_operand(ast_expression $expression): bool
	{
		$type = $expression->type_def();
		return $type === type_string::instance() || ($type instanceof carrier_type_definition && $type->payload_type === type_string::instance());
	}

	/** Stabilize both string payloads in evaluation order before comparing their bytes. */
	private function compare_strings(ast_binary_expression $expr): string
	{
		$left = $this->function->place('string');
		$this->initialize_string($left, $expr->left, $expr->left_conversion);
		if ($expr->right_conversion === value_conversion::identity) $right = $this->string_operand($expr->right);
		else {
			$right = $this->function->place('string');
			$this->initialize_string($right, $expr->right, $expr->right_conversion);
		}
		if ($expr->operator === binary_operator::compare) {
			$type = type_string::instance();
			$recipe = new cpp_inline_adapter('string_three_way', [
				new cpp_adapter_parameter($type, 'left', cpp_adapter_mode::const_reference),
				new cpp_adapter_parameter($type, 'right', cpp_adapter_mode::const_reference),
			], type_int64::instance(), 'return ' . $type->lower_prepared_binary($expr, 'left', 'right') . ';', false, headers: $type->binary_headers($expr->operator));
			$out = $this->function->place();
			$this->numeric_recipe($recipe, [new lowered_runtime_argument('string', $left), new lowered_runtime_argument('string', $right)], $out);
			return $this->function->load($out);
		}
		return $this->function->define(scalar_opcode::string_compare, [$left, $right]);
	}

	/** Names and calls returning a reference designate live source storage. */
	private function borrowed_string(ast_expression $expr): bool
	{
		return $expr->type_def() === type_string::instance() && (($expr instanceof ast_name_expression && !$expr->declaration() instanceof ast_constant_declaration && !$expr->declaration() instanceof php_source_path)
			|| ($expr instanceof ast_field_expression && !self::published_field($expr))
			|| ($expr instanceof ast_call_expression && $expr->reference_origin() !== null));
	}

	/** Reuse borrowed storage or materialize an owned expression in the active scope. */
	private function string_operand(ast_expression $expr, int $conversion = value_conversion::identity): scalar_place
	{
		if ($conversion === value_conversion::identity && $this->borrowed_string($expr)) return $this->reference($expr);
		return $this->materialize_string($expr, $conversion);
	}

	/** Construct an independently owned operand in the active scope. */
	private function materialize_string(ast_expression $expr, int $conversion /** uint16 */): scalar_place
	{
		$place = $this->function->place('string');
		$this->initialize_string($place, $expr, $conversion);
		return $place;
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
		$type = type_string::instance();
		$spelling = $type->lower_cpp_index($expr->index, 'input', 'index');
		if (!str_starts_with($spelling, '(input).byte_at(')) {
			$out = $this->function->place();
			$this->scoped(function () use ($expr, $type, $spelling, $out) {
				$recipe = new cpp_inline_adapter('string_index', [new cpp_adapter_parameter($type, 'input', cpp_adapter_mode::const_reference),
					new cpp_adapter_parameter(type_int64::instance(), 'index', cpp_adapter_mode::value)],
					type_uint8::instance(), "return $spelling;", false, headers: $type->cpp_headers());
				$this->numeric_recipe($recipe, [new lowered_runtime_argument('string', $this->string_operand($expr->receiver)), $this->value($expr->index)], $out);
			});
			return $this->function->load($out);
		}
		$conversion = value_conversion::identity | ($expr->extract_receiver ? value_conversion::EXTRACT : 0);
		$read = fn() => $this->function->define(scalar_opcode::string_at, [$this->string_operand($expr->receiver, $conversion), $this->value($expr->index)]);
		if (!$expr->extract_receiver && $expr->receiver instanceof ast_name_expression) return $read();
		$result = $this->function->place();
		$this->scoped(fn() => $this->function->store($result, $read()));
		return $this->function->load($result);
	}

	/** Convert the assigned scalar before checking the destination byte index. */
	private function byte_operand(ast_expression $expr, int $conversion): int|string
	{
		$value = $this->value($expr);
		return match ($conversion) {
			value_conversion::integer_checked => $this->function->define(scalar_opcode::checked_byte, [$value]),
			value_conversion::boolean_integer, value_conversion::identity, value_conversion::integer_proven, value_conversion::integer_widen => $value,
			default => Scalar_Lowering::unsupported($expr),
		};
	}

	/** Select the destination once. An effectful RHS can replace its owner or change its contents. */
	private function append_string_field(ast_property_compound $site): void
	{
		$direct = $site->simple_compound_rhs();
		$target = $direct ? $this->reference($site->target) : $this->collection_place($site->target);
		$this->append_string_compound($target, $site, $direct);
	}

	/** Preserve the old value across RHS effects and publish the completed concatenation. */
	private function append_string_compound(scalar_place $target, ast_assignment_statement $site, bool $direct): void
	{
		if (!in_array($site->operator, [binary_operator::add, binary_operator::concatenate], true)
			|| $site->conversion() !== value_conversion::identity || $site->left_conversion() !== value_conversion::identity
			|| $site->write_back() !== value_conversion::identity) Scalar_Lowering::unsupported($site);
		if ($direct) {
			$this->function->instructions[] = new lowered_string_transfer(string_transfer::append, $target, $this->string_operand($site->value));
			return;
		}
		$snapshot = $this->function->place('string');
		$this->function->instructions[] = new lowered_string_transfer(string_transfer::copy, $snapshot, $target);
		$this->function->instructions[] = lowered_cleanup_local::owned_storage($snapshot);
		++$this->next_guard;
		$this->function->instructions[] = new lowered_string_transfer(string_transfer::append, $snapshot, $this->string_operand($site->value));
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
		if ($s->operator !== null) {
			$direct = $s->value instanceof ast_string_expression || $s->simple_compound_rhs();
			$this->scoped(fn() => $this->append_string_compound($place, $s, $direct));
			return;
		}
		$this->scoped(function () use ($place, $s) {
			$conversion = $s->conversion();
			$borrowed = $conversion === value_conversion::identity && $this->borrowed_string($s->value);
			$value = $borrowed ? $this->reference($s->value) : $this->materialize_string($s->value, $conversion);
			$this->store_string($place, $value, owned: !$borrowed);
		});
	}

	/** Evaluate and write each operand within its own lifetime boundary. */
	private function output(ast_echo_statement $statement): void
	{
		foreach ($statement->values as $i => $v) {
			if (($formatter = $statement->formatters[$i] ?? null) !== null) {
				$this->scoped(function () use ($v, $formatter) {
					$place = $this->function->place('string');
					$this->format_string($place, $v, $formatter);
					$this->function->instructions[] = new lowered_string_echo($place);
				});
				continue;
			}
			if ($v instanceof ast_field_expression && $v->receiver instanceof ast_index_expression
				&& ($vector = $v->receiver->receiver->type_def()) instanceof vector_type_definition
				&& $vector->element_type instanceof record_type_definition
				&& ($drop = $this->declarations->destructors[$vector->element_type->declaration->name()] ?? null) !== null
				&& in_array($v->type_def(), [type_int64::instance(), type_uint8::instance(), type_bool::instance()], true)) {
				// A checked by-value element lives through this output and dies before the next operand.
				$this->scoped(function () use ($v, $vector, $drop) {
					$record = $this->function->place($this->sequence_type($vector));
					$this->function->store($record, $this->function->load($this->sequence_source($v->receiver)));
					$this->function->instructions[] = new lowered_cleanup_local($drop, $record);
					++$this->next_guard;
					$op = $v->type_def() === type_bool::instance() ? scalar_opcode::echo_php_bool : scalar_opcode::echo_int;
					$this->function->define($op, [$this->function->load($this->function->field($record, $v->field))]);
				});
			} elseif ($v->type_def() === type_null::instance()) {
				$this->value($v);
				$type = $v->type_def();
				$recipe = new cpp_inline_adapter('null_output', [], type_void::instance(),
					$type->lower_cpp_output($v, 'nullptr'), false, headers: $type->output_headers());
				$this->function->instructions[] = new lowered_runtime_call($recipe->pattern, $recipe->headers[0], [], null, adapter: new lowered_native_adapter($recipe));
			} elseif ($v instanceof ast_string_expression) {
				$this->function->instructions[] = new lowered_output($v->bytes());
			} elseif ($v instanceof ast_name_expression && $this->borrowed_string($v)) {
				$this->function->instructions[] = new lowered_string_echo($this->reference($v));
			} elseif ($this->literal_repeat($v)) {
				$this->function->instructions[] = new lowered_repeat_output($v->arguments[0]->bytes(), $this->value($v->arguments[1]));
			} elseif ($v->type_def() === type_string::instance()) {
				$this->scoped(fn() => $this->function->instructions[] = new lowered_string_echo($this->string_operand($v)));
			} elseif ($v->type_def() instanceof boxed_type_definition || $v->type_def() instanceof carrier_type_definition) {
				$this->scoped(fn() => $this->tagged_output($v));
			} elseif ($v->type_def() === type_float64::instance() || $v->type_def() instanceof type_uint64) {
				$type = $v->type_def();
				$floating = $type === type_float64::instance();
				$recipe = new cpp_inline_adapter($type->name . '_output', [new cpp_adapter_parameter($type, 'value', cpp_adapter_mode::value)],
					type_void::instance(), $type->lower_cpp_output($v, 'value'), false, headers: $type->output_headers());
				$this->function->instructions[] = new lowered_runtime_call($recipe->pattern, $recipe->headers[0],
					[new lowered_runtime_argument($floating ? 'float64_bits' : 'uint64', $floating ? $this->float_operand($v) : $this->value($v))], null, adapter: new lowered_native_adapter($recipe));
			} elseif (in_array($v->type_def(), [type_int64::instance(), type_bool::instance(), type_uint8::instance()], true)) {
				$op = $v->type_def() === type_bool::instance() ? scalar_opcode::echo_php_bool : scalar_opcode::echo_int;
				$this->scoped(fn() => $this->function->define($op, [$this->value($v)]));
			} else Scalar_Lowering::unsupported($v);
		}
	}

	/** Pass the evaluated box or carrier state to the type's output strategy. */
	private function tagged_output(ast_expression $value): void
	{
		$type = $value->type_def();
		if ($type instanceof carrier_type_definition && self::carrier_name($type) !== null) {
			$slot = $this->carrier_operand($value);
			$payload = $type->payload_type;
			$parameters = [new cpp_adapter_parameter(type_bool::instance(), 'present', cpp_adapter_mode::value),
				new cpp_adapter_parameter($payload, 'payload', cpp_adapter_mode::value)];
			$kind = $payload === type_float64::instance() ? 'float64_bits' : ($payload === type_bool::instance() ? 'bool' : 'int');
			$args = [new lowered_runtime_argument('bool', $this->function->load($this->function->field($slot, 'present'))),
				new lowered_runtime_argument($kind, $this->function->load($this->function->field($slot, 'payload')))];
			$body = 'if (present) { ' . $payload->lower_cpp_output($value, 'payload') . ' }';
			if ($type->family === 'result_or_bool') $body .= ' else scpp::echo_php_bool(bool(payload));';
		} else {
			$slot = match (true) {
				$type instanceof boxed_type_definition => $this->box_operand($value),
				$type instanceof type_nullable_string => $this->nullable_string_operand($value),
				self::error_type($type) === 'result_int64' => $this->error_value($value, 'result_int64'),
				default => $this->runtime_carrier_operand($value),
			};
			$parameters = [new cpp_adapter_parameter($type, 'input', cpp_adapter_mode::const_reference)];
			$args = [new lowered_runtime_argument($slot->type, $slot)];
			$body = $type->lower_cpp_output($value, 'input');
		}
		$headers = $type->output_headers();
		$recipe = new cpp_inline_adapter('tagged_output', $parameters, type_void::instance(), $body, false, headers: $headers);
		$this->function->instructions[] = new lowered_runtime_call($recipe->pattern, $headers[0], $args, null, adapter: new lowered_native_adapter($recipe));
	}
}
