<?php

declare(strict_types=1);
namespace scpp\compiler;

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

/** Inline scalar carriers have no cleanup obligations. Their presence is independent of their payload. */
trait Lowered_Carriers
{
	private function nullable_string_operand(ast_expression $source): scalar_place
	{
		if ($source instanceof ast_name_expression) return $this->reference($source);
		$slot = $this->native_value_slot('nullable_string');
		$this->write_nullable_string($slot, $source, value_conversion::identity);
		return $slot;
	}

	private function write_nullable_string(scalar_place $destination, ast_expression $source, int $conversion): void
	{
		if ($conversion === value_conversion::identity && $source->type_def() instanceof type_nullable_string) {
			if ($source instanceof ast_call_expression && $source->has_direct_signature() && $source->implementation() instanceof ast_function_declaration) {
				$this->call($source, $destination);
				return;
			}
			if ($source instanceof ast_index_expression && self::native_collection($source->receiver->type_def())) {
				$this->function->instructions[] = $this->native_collection_call($source->receiver, 'at', $source->index, $destination);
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
		if ($source instanceof ast_call_expression) {
			$type = $source->type_def();
			if ($type instanceof type_nullable_string) {
				$carrier = $this->native_value_slot('nullable_string');
				$this->write_nullable_string($carrier, $source, value_conversion::identity);
			} else {
				$binding = $this->runtime_binding($source, $type) ?? Scalar_Lowering::unsupported($source);
				$carrier = $this->native_value_slot($type->family . '_string');
				$this->function->instructions[] = $this->runtime_call($binding, $source, $carrier);
			}
		} else $carrier = $this->reference($source);
		$this->function->define(scalar_opcode::result_copy_payload, [$destination, $carrier]);
	}

	public static function carrier_name(type_definition $type): ?string
	{
		if (!$type instanceof carrier_type_definition) return null;
		return match (true) {
			$type instanceof nullable_enum_type_definition,
			$type->family === 'nullable' && $type->payload_type === type_int64::instance() => 'ir_nullable_int64',
			$type->family === 'nullable' && $type->payload_type === type_float64::instance() => 'ir_nullable_float64',
			$type->family === 'nullable' && $type->payload_type === type_bool::instance() => 'ir_nullable_bool_t',
			$type->family === 'result_or_false' && $type->payload_type === type_int64::instance() => 'ir_false_int64',
			$type->family === 'result_or_false' && $type->payload_type === type_bool::instance() => 'ir_false_bool',
			$type->family === 'result_or_bool' && $type->payload_type === type_int64::instance() => 'ir_bool_sentinel_int64',
			$type->family === 'result_or_bool' && $type->payload_type === type_bool::instance() => 'ir_bool_sentinel_bool',
			default => null,
		};
	}

	private static function carrier_layout_name(string $name): bool
	{
		return in_array($name, ['ir_nullable_int64', 'ir_nullable_bool_t', 'ir_nullable_float64', 'ir_false_bool', 'ir_bool_sentinel_bool', 'ir_bool_sentinel_int64', 'ir_false_int64'], true);
	}

	private function carrier_layout(string $name): void
	{
		$this->function->layouts[$name] ??= lowered_layout::scalar_carrier($name);
	}

	private function carrier_presence(scalar_place $place, bool $include_true): string
	{
		$present = $this->function->load($this->function->field($place, 'present'));
		if (!$include_true || !in_array($place->type, ['ir_bool_sentinel_bool', 'ir_bool_sentinel_int64'], true)) return $present;
		$payload = $this->function->load($this->function->field($place, 'payload'));
		$zero = $this->function->define(scalar_opcode::is_zero, [$this->function->define(scalar_opcode::bit_or, [$present, $payload])]);
		return $this->function->define(scalar_opcode::is_zero, [$zero]);
	}

	private function carrier_operand(ast_expression $source): scalar_place
	{
		if ($source instanceof ast_field_expression || $source instanceof ast_name_expression || ($source instanceof ast_call_expression && $source->reference_origin() !== null)) return $this->reference($source);
		if (!$source instanceof ast_call_expression) Scalar_Lowering::unsupported($source);
		$name = self::carrier_name($source->type_def()) ?? Scalar_Lowering::unsupported($source);
		$this->carrier_layout($name);
		$place = $this->function->place($name);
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

	/** Compare two-state carriers. Snapshot each operand before its sibling can mutate its slot. */
	private function carrier_comparison(ast_binary_expression $e, string $predicate, lowered_label $yes, lowered_label $no): bool
	{
		$left = $e->left->type_def();
		$right = $e->right->type_def();
		if (($left instanceof type_nullable_string && $right === type_null::instance()) || ($right instanceof type_nullable_string && $left === type_null::instance())) {
			$presence = fn(ast_expression $operand) => $operand->type_def() instanceof type_nullable_string
				? $this->function->define(scalar_opcode::result_present, [$this->nullable_string_operand($operand)]) : $this->value($operand);
			$lhs = $presence($e->left);
			$rhs = $presence($e->right);
			$this->function->instructions[] = new lowered_branch($predicate, $lhs, $rhs, $yes, $no);
			return true;
		}
		$lc = self::carrier_name($left) !== null;
		$rc = self::carrier_name($right) !== null;
		if (!$lc && !$rc) return false;
		$peer = $e->peer_equality;
		$carrier = $lc ? $left : $right;
		$plain = $lc ? $right : $left;
		if (!$lc || !$rc) {
			$null = $peer === null && $plain === type_null::instance() && $carrier->accepts_empty();
			$success = $peer?->observation === result_observation::success && $plain === type_bool::instance();
			if ($null || $success) {
				$observe = function (ast_expression $op) use ($success) {
					if (self::carrier_name($op->type_def()) === null) return $this->value($op);
					return $this->carrier_presence($this->carrier_operand($op), $success);
				};
				$this->function->instructions[] = new lowered_branch($predicate, $observe($e->left), $observe($e->right), $yes, $no);
				return true;
			}
		}
		if ($peer === null || $peer->observation !== null || !in_array($peer->execution, [type_int64::instance(), type_bool::instance()], true)
			|| ($peer->left_conversion | $peer->right_conversion) !== value_conversion::identity
			|| ($lc ? $left->payload_type : $left) !== $peer->execution || ($rc ? $right->payload_type : $right) !== $peer->execution
			|| ($lc && $rc && $left->family !== $right->family)) return false;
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
		if ($lc && $rc && $left->family === 'result_or_bool') $this->jump($compare);
		else $this->function->instructions[] = new lowered_branch('ne', $lc ? $lp : $rp, 0, $compare, $lc && $rc ? $equal : $different);
		$this->function->instructions[] = $compare;
		$this->function->instructions[] = new lowered_branch('eq', $lv, $rv, $equal, $different);
		return true;
	}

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
		$binding_call = $input instanceof ast_call_expression && $type instanceof carrier_type_definition
			&& (self::opaque_falseable($type) || ($type->family === 'result' && ($type->payload_type === type_vector_string::instance() || $type->payload_type === type_bool::instance() || self::box_kind($type->payload_type) !== null))
				|| (in_array($type->family, ['result', 'result_or_false'], true) && ($type->payload_type === type_string::instance() || self::native_handle($type->payload_type)))) ? $this->runtime_binding($input, $type) : null;
		$stored = $input instanceof ast_name_expression && self::opaque_falseable($type);
		$result = $stored || $binding_call !== null || self::error_type($type) === 'result_int64';
		if (!$result && self::carrier_name($take->input->type_def()) === null) Scalar_Lowering::unsupported($take);
		$this->begin_flow();
		$slots = [];
		foreach ($take->slots as $binding) {
			$slot = $this->aliases[$binding->declaration_key()] ?? $this->locals[spl_object_id($binding)] ?? null;
			if (!$slot instanceof scalar_place) Scalar_Lowering::unsupported($take);
			$slots[] = $slot;
		}
		$status = $this->function->place();
		$this->scoped(function () use ($take, $type, $result, $slots, $status, $binding_call, $stored) {
			if ($binding_call !== null) {
				$source = (self::opaque_falseable($type) || self::native_handle($type->payload_type)) ? $this->opaque_slot($type) : $this->native_value_slot($type->payload_type === type_bool::instance() ? 'result_bool_t' : $type->family . '_' . $slots[0]->type);
				$this->function->instructions[] = $this->runtime_call($binding_call, $take->input, $source);
			} elseif ($stored) $source = $this->reference($take->input);
			else $source = $result ? $this->error_value($take->input, 'result_int64') : $this->carrier_operand($take->input);
			$present = $result ? $this->function->define(scalar_opcode::result_present, [$source]) : $this->function->load($this->function->field($source, 'present'));
			$this->function->store($status, $present);
			$write = $this->label('take_value');
			$done = $this->label('take_status');
			$this->function->instructions[] = new lowered_branch('ne', $present, 0, $write, $done);
			$this->function->instructions[] = $write;
			if ($stored || $binding_call !== null) $this->function->define(scalar_opcode::result_copy_payload, [$slots[0], $source]);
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
		return $this->checked_payload($this->carrier_operand($source));
	}

	private function checked_payload(scalar_place $place): string
	{
		return $this->function->define(scalar_opcode::carrier_checked, [
			$this->function->load($this->function->field($place, 'present')),
			$this->function->load($this->function->field($place, 'payload')),
		]);
	}

	private function coalesce_scalar(ast_binary_expression $source): string
	{
		if (!Lowered_Declarations::integer($source->type_def()) || $source->right->type_def() !== $source->type_def()) Scalar_Lowering::unsupported($source);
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
