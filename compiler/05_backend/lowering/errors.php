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

	private function error_slot(string $type): scalar_place
	{
		$place = $this->function->place($type);
		$this->function->define(scalar_opcode::error_init, [$place]);
		$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::from($type), $place);
		++$this->next_guard;
		return $place;
	}

	private function error_text(string $bytes): scalar_place
	{
		$place = $this->function->place('string');
		$this->function->instructions[] = new lowered_string_init($place, $bytes, null);
		$this->function->instructions[] = new lowered_cleanup_local(builtin_drop::string, $place);
		++$this->next_guard;
		return $place;
	}

	private function error_value(ast_expression $e, string $type): scalar_place
	{
		if ($e instanceof ast_name_expression && self::error_type($e->type_def()) === $type) return $this->reference($e);
		$slot = $this->error_slot($type);
		if ($e instanceof ast_call_expression && $e->implementation() instanceof ast_function_declaration && self::error_type($e->type_def()) === $type) $this->call($e, $slot);
		elseif ($type === 'result_int64') {
			if (self::error_type($e->type_def()) === 'exception') $this->function->define(scalar_opcode::result_failure, [$slot, $this->error_value($e, 'exception')]);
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
			$msg = $e->arguments ? $this->string_operand($e->arguments[0]) : $this->error_text('Exception');
			$file = $this->error_text($e->source()->logical_path ?? $e->source()->path);
			$line = $e->source()->location($e->byte_start())['line'];
			$this->function->define(scalar_opcode::error_make, [$slot, $msg, $file, $line, $this->error_text(implode('|', $types))]);
		} else Scalar_Lowering::unsupported($e);
		return $slot;
	}
}
