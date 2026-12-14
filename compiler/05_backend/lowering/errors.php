<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Borrow the field storage of a source-defined exception through its owning runtime view. */
final readonly class lowered_exception_fields implements lowered_operation
{
	public function __construct(public scalar_place $exception, public scalar_place $result)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}
}

/** Construct one exception allocation with initialized source fields and cleanup owned by the exception. */
final readonly class lowered_field_exception implements lowered_operation
{
	public function __construct(public scalar_place $out, public lowered_layout $layout, public scalar_place $message,
		public scalar_place $file, public int $line, public scalar_place $ancestry)
	{
	}

	public function may_throw(): bool
	{
		return true;
	}

	public function has_managed_fields(): bool
	{
		return $this->layout->has_native_fields() || in_array('shared', $this->layout->fields, true);
	}
}

/** Value operations over the published result and exception contracts. */
trait Lowered_Errors
{
	public static function string_result_carrier(type_definition $type): bool
	{
		return $type instanceof carrier_type_definition && $type->family === 'result' && $type->payload_type === type_string::instance();
	}

	public static function error_type(type_definition $type): ?string
	{
		if ($type instanceof carrier_type_definition && $type->family === 'result' && $type->payload_type === type_int64::instance()) return 'result_int64';
		if ($type instanceof type_exception || ($type instanceof shared_record_type_definition && $type->payload->exception_descendant())) return 'exception';
		return null;
	}

	private function exception_operand(ast_expression $operand): bool
	{
		return self::error_type($operand->type_def()) === 'exception' || ($operand instanceof ast_this_expression && $this->exception_receiver !== null);
	}

	private function native_value_slot(string $type): scalar_place
	{
		$place = $this->function->place($type);
		$this->function->define(scalar_opcode::error_init, [$place]);
		$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::from($type), $place);
		++$this->next_guard;
		return $place;
	}

	/** Only the observed word escapes the lifetime of a temporary result. */
	private function observe_result(ast_expression $source, scalar_opcode $operation, string $type = 'result_int64'): string
	{
		$out = $this->function->place();
		$this->scoped(fn() => $this->function->store($out, $this->function->define($operation, [$this->error_value($source, $type)])));
		return $this->function->load($out);
	}

	/** Read the native Result or the prepared error slot of an inline record Result. */
	private function checked_result_error(ast_expression $source, ?scalar_place $destination): lowered_runtime_call
	{
		$type = $source->type_def();
		$exception = type_registry::exception();
		$header = $exception->cpp_headers()[0];
		if ($type instanceof record_result_type_definition) {
			$value = $this->optional_record_operand($source)->error ?? Scalar_Lowering::unsupported($source);
			$argument = new lowered_runtime_argument('exception', $value);
			$recipe = new cpp_inline_adapter('checked_record_result_error',
				[new cpp_adapter_parameter($exception, 'error', cpp_adapter_mode::const_reference)], $exception,
				'if (!error.has_error()) throw std::runtime_error("result_no_error"); return error;', false,
				headers: [$header, 'stdexcept']);
		} else {
			$value = self::error_type($type) === 'result_int64' ? $this->error_value($source, 'result_int64')
				: $this->runtime_carrier_operand($source);
			$argument = new lowered_runtime_argument('native_result', $value);
			$recipe = new cpp_inline_adapter('checked_native_result_error',
				[new cpp_adapter_parameter($type, 'result', cpp_adapter_mode::const_reference)], $exception,
				'return result.error();', false, headers: [$header]);
		}
		return new lowered_runtime_call($recipe->pattern, $header, [$argument], $destination, adapter: new lowered_native_adapter($recipe));
	}

	/** Materialize the selected exception or result in an addressable slot. */
	private function error_value(ast_expression $e, string $type, int $conversion = value_conversion::identity): scalar_place
	{
		$e = $this->awaited_operand($e);
		$source = $e->type_def();
		if ($type === 'exception' && $conversion === value_conversion::require_owner) {
			$slot = $this->error_value($e, $type);
			$recipe = new cpp_inline_adapter('require_exception', [
				new cpp_adapter_parameter($source, 'error', cpp_adapter_mode::const_reference),
			], type_void::instance(), $source->lower_cpp_require('error'),
				false, headers: type_registry::exception()->scalar_conversion_headers($conversion));
			$this->function->instructions[] = new lowered_runtime_call($recipe->pattern, $recipe->headers[0],
				[new lowered_runtime_argument($type, $slot)], null, adapter: new lowered_native_adapter($recipe));
			return $slot;
		}
		$same = self::error_type($source) === $type || ($type === 'result_string' && self::string_result_carrier($source));
		if ($e instanceof ast_this_expression && $type === 'exception' && $this->exception_receiver !== null) return $this->exception_receiver;
		if (($e instanceof ast_name_expression && $same) || ($type === 'exception' && $source instanceof type_exception && $e instanceof ast_field_expression)) return $this->reference($e);
		$slot = $this->native_value_slot($type);
		if ($type === 'exception' && $source === type_null::instance()) {
			$this->value($e);
			return $slot;
		}
		if ($type === 'exception' && $e instanceof ast_ownership_expression && $e->operation === 'lock') {
			$this->function->define(scalar_opcode::error_lock, [$slot, $this->reference($e->operand)]);
		} elseif ($e instanceof ast_update_expression && $e->update::class === ast_update_statement::class && $source instanceof type_result_int64 && $same) {
			$this->update_numeric_result($e->update, $source, $slot);
		} elseif (($e instanceof ast_ternary_expression || $e instanceof ast_match_expression) && $same && $conversion === value_conversion::identity) {
			if ($e instanceof ast_ternary_expression && $e->when_true === null) $this->write_result_elvis($slot, $e);
			else $this->write_conditional($e, function (ast_expression $arm, int $convert) use ($slot, $type) {
				if ($arm instanceof ast_throw_expression) $this->write_selected_value($slot, $arm);
				else $this->function->define(scalar_opcode::error_assign, [$slot, $this->error_value($arm, $type, $convert)]);
			});
		} elseif ($type === 'exception' && $e instanceof ast_call_expression && ($binding = $e->runtime_binding()) instanceof result_error_function) {
			$this->scoped(fn() => $this->function->instructions[] = $this->runtime_call($binding, $e, $slot));
		} elseif ($e instanceof ast_call_expression && $e->has_direct_signature() && $e->implementation() instanceof ast_function_declaration && $same) $this->call($e, $slot);
		elseif (in_array($type, ['result_int64', 'result_string'], true)) {
			if ($e instanceof ast_call_expression && $same && ($binding = $this->runtime_binding($e, $source)) !== null) {
				$this->function->instructions[] = $this->runtime_call($binding, $e, $slot);
			} elseif (self::error_type($source) === 'exception') $this->function->define(scalar_opcode::result_failure, [$slot, $this->error_value($e, 'exception')]);
			elseif ($type === 'result_string' && $source === type_string::instance() && $conversion === (value_conversion::WRAP | value_conversion::identity)) {
				$this->function->define(scalar_opcode::result_success, [$slot, $this->string_operand($e)]);
			} elseif ($type === 'result_int64' && ($conversion & value_conversion::WRAP)) $this->function->define(scalar_opcode::result_success, [$slot, $this->word_operand(type_int64::instance(), $e, $conversion & ~value_conversion::WRAP)]);
			elseif ($type === 'result_int64' && $source === type_int64::instance()) $this->function->define(scalar_opcode::result_success, [$slot, $this->value($e)]);
			else Scalar_Lowering::unsupported($e);
		} elseif ($e instanceof ast_new_expression || ($e instanceof ast_call_expression && ($e->constructed_record() !== null || $e->runtime_binding() === type_registry::exception()->factory))) {
			$record = $e->type_def() instanceof shared_record_type_definition ? $e->type_def()->payload : null;
			$types = [];
			for ($t = $record; $t !== null; $t = $t->base()) {
				if ($t !== $record) {
					if ($t->declaration->fields) Scalar_Lowering::unsupported($e);
					foreach ($t->declaration->methods as $method) if (!$method->is_abstract) Scalar_Lowering::unsupported($e);
				}
				$types[] = $t->declaration->name();
			}
			$file = $this->string_literal_slot($e->source()->logical_path ?? $e->source()->path);
			$line = $e->source()->location($e->byte_start())->line;
			$ancestry = $this->string_literal_slot(implode('|', $types));
			if ($record !== null && ($record->declaration->methods || $record->declaration->fields)) {
				$layout = $this->declarations->layout($record, $this->function, true);
				$fields = $layout->fields;
				unset($fields[lowered_layout::BASE]);
				if ($record->declaration->method('__destruct') !== null) Scalar_Lowering::unsupported($e);
				if (!$layout->scalar_fields_only($this->function->layouts)) {
					$word_fields = ['i64', 'u64', 'f64', ...lowered_layout::NARROW_WORDS, 'string', 'shared'];
					foreach ($fields as $field) {
						if (!in_array($field, $word_fields, true) && !lowered_layout::carrier_layout_name($field)) Scalar_Lowering::unsupported($e);
					}
				}
				$constructor = $record->constructor();
				if ($constructor === null && $e->arguments) Scalar_Lowering::unsupported($e);
				$signature = $constructor === null ? null : ($this->signatures[spl_object_id($constructor)] ?? Scalar_Lowering::unsupported($e));
				$args = $signature === null ? [] : $this->arguments($e, $signature, true, $constructor);
				$allocation = new lowered_field_exception($slot, $layout, $this->string_literal_slot('Exception'), $file, $line, $ancestry);
				if ($allocation->has_managed_fields()) $this->register_owned_layout($layout);
				$this->function->instructions[] = $allocation;
				if ($signature !== null) $this->function->define(scalar_opcode::call, [...$args, $slot], $signature);
				else $this->initialize_fields($this->function->require_owner($slot, $layout), $record, []);
			} else {
				if ($e->arguments && (count($e->arguments) !== 1 || $record !== null || $e->arguments[0]->type_def() !== type_string::instance())) Scalar_Lowering::unsupported($e);
				$msg = $e->arguments ? $this->string_operand($e->arguments[0]) : $this->string_literal_slot('Exception');
				$this->function->define(scalar_opcode::error_make, [$slot, $msg, $file, $line, $ancestry]);
			}
		} else Scalar_Lowering::unsupported($e);
		return $slot;
	}
}
