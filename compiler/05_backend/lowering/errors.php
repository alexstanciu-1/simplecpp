<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Value operations over the published result and exception contracts. */
trait Lowered_Errors
{
	public static function error_type(type_definition $type): ?string
	{
		if ($type instanceof carrier_type_definition && $type->family === 'result' && $type->payload_type === type_int64::instance()) return 'result_int64';
		if ($type === type_registry::exception() || ($type instanceof shared_record_type_definition && $type->payload->exception_descendant())) return 'exception';
		return null;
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
	private function observe_result(ast_expression $source, scalar_opcode $operation): string
	{
		$out = $this->function->place();
		$this->scoped(fn() => $this->function->store($out, $this->function->define($operation, [$this->error_value($source, 'result_int64')])));
		return $this->function->load($out);
	}

	private function error_value(ast_expression $e, string $type, int $conversion = value_conversion::identity): scalar_place
	{
		if ($e instanceof ast_name_expression && self::error_type($e->type_def()) === $type) return $this->reference($e);
		$slot = $this->native_value_slot($type);
		if ($e instanceof ast_call_expression && $e->implementation() instanceof ast_function_declaration && self::error_type($e->type_def()) === $type) $this->call($e, $slot);
		elseif ($type === 'result_int64') {
			if ($e instanceof ast_call_expression && self::error_type($e->type_def()) === $type
				&& ($binding = $this->runtime_binding($e, $e->type_def())) !== null) {
				$this->function->instructions[] = $this->runtime_call($binding, $e, $slot);
			} elseif (self::error_type($e->type_def()) === 'exception') $this->function->define(scalar_opcode::result_failure, [$slot, $this->error_value($e, 'exception')]);
			elseif ($conversion & value_conversion::WRAP) $this->function->define(scalar_opcode::result_success, [$slot, $this->word_operand(type_int64::instance(), $e, $conversion & ~value_conversion::WRAP)]);
			elseif ($e->type_def() === type_int64::instance()) $this->function->define(scalar_opcode::result_success, [$slot, $this->value($e)]);
			else Scalar_Lowering::unsupported($e);
		} elseif ($e instanceof ast_new_expression || ($e instanceof ast_call_expression && $e->implementation() === type_registry::exception()->factory)) {
			$record = $e->type_def() instanceof shared_record_type_definition ? $e->type_def()->payload : null;
			$types = [];
			for ($t = $record; $t !== null; $t = $t->base()) {
				if ($t->declaration->fields || $t->declaration->methods) Scalar_Lowering::unsupported($e);
				$types[] = $t->declaration->name();
			}
			if ($e->arguments && (count($e->arguments) !== 1 || $record !== null || $e->arguments[0]->type_def() !== type_string::instance())) Scalar_Lowering::unsupported($e);
			$msg = $e->arguments ? $this->string_operand($e->arguments[0]) : $this->string_literal_slot('Exception');
			$file = $this->string_literal_slot($e->source()->logical_path ?? $e->source()->path);
			$line = $e->source()->location($e->byte_start())['line'];
			$this->function->define(scalar_opcode::error_make, [$slot, $msg, $file, $line, $this->string_literal_slot(implode('|', $types))]);
		} else Scalar_Lowering::unsupported($e);
		return $slot;
	}
}
