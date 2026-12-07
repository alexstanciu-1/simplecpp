<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Inline scalar carriers have no cleanup obligations. Their presence is independent of their payload. */
trait Lowered_Carriers
{
	public static function carrier_name(type_definition $type): ?string
	{
		if (!$type instanceof carrier_type_definition) return null;
		return match (true) {
			$type->family === 'nullable' && $type->payload_type === type_int64::instance() => 'ir_nullable_int64',
			$type->family === 'result_or_false' && $type->payload_type === type_bool::instance() => 'ir_false_bool',
			default => null,
		};
	}

	private static function carrier_layout_name(string $name): bool
	{
		return in_array($name, ['ir_nullable_int64', 'ir_false_bool'], true);
	}

	private function carrier_layout(string $name): void
	{
		$this->function->layouts[$name] ??= new lowered_layout($name, ['present' => 'i64', 'payload' => 'i64']);
	}

	private function carrier_operand(ast_expression $source): scalar_place
	{
		if ($source instanceof ast_name_expression || ($source instanceof ast_call_expression && $source->reference_origin() !== null)) return $this->reference($source);
		if (!$source instanceof ast_call_expression) Scalar_Lowering::unsupported($source);
		$name = self::carrier_name($source->type_def()) ?? Scalar_Lowering::unsupported($source);
		$place = $this->function->place($name);
		$this->function->store($place, $this->call($source));
		return $place;
	}

	private function carrier_value(string $name, ast_expression $source, int $conversion): string
	{
		$this->carrier_layout($name);
		if ($conversion === value_conversion::identity && self::carrier_name($source->type_def()) === $name) {
			return $this->function->load($this->carrier_operand($source));
		}
		$present = $conversion === (value_conversion::WRAP | value_conversion::identity);
		if (!$present && !$source instanceof ast_keyword_expression) Scalar_Lowering::unsupported($source);
		if (!$present && !in_array($conversion, [value_conversion::empty_carrier, value_conversion::sentinel_carrier], true)) Scalar_Lowering::unsupported($source);
		$payload = $present ? $this->value($source) : 0;
		$place = $this->function->place($name);
		$this->function->store($this->function->field($place, 'present'), (int)$present);
		$this->function->store($this->function->field($place, 'payload'), $payload);
		return $this->function->load($place);
	}

	private function carrier_extract(ast_expression $source): string
	{
		$place = $this->carrier_operand($source);
		return $this->function->define(scalar_opcode::carrier_checked, [
			$this->function->load($this->function->field($place, 'present')),
			$this->function->load($this->function->field($place, 'payload')),
		]);
	}

	private function coalesce_scalar(ast_binary_expression $source): string
	{
		if ($source->right->type_def() !== type_int64::instance() || $source->type_def() !== type_int64::instance()) Scalar_Lowering::unsupported($source);
		$this->begin_flow();
		$value = $this->carrier_operand($source->left);
		$yes = $this->label('present');
		$no = $this->label('absent');
		$end = $this->label('selected');
		$result = $this->function->place();
		$this->function->instructions[] = new lowered_branch('ne', $this->function->load($this->function->field($value, 'present')), 0, $yes, $no);
		$this->function->instructions[] = $yes;
		$this->scoped(fn() => $this->function->store($result, $this->function->load($this->function->field($value, 'payload'))));
		$this->jump($end);
		$this->function->instructions[] = $no;
		$this->scoped(fn() => $this->function->store($result, $this->value($source->right)));
		$this->jump($end);
		$this->function->instructions[] = $end;
		return $this->function->load($result);
	}
}
