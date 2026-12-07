<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Evaluate written operands before binding their results to positional ABI slots. */
trait Scalar_Calls
{
	private function pack(ast_expression $source): string|scalar_place
	{
		if (!$source instanceof ast_name_expression || $source->type_def() !== type_vector_int64::instance()) Scalar_Lowering::unsupported($source);
		$slot = $this->locals[spl_object_id($source->local_def())] ?? null;
		if (!is_string($slot) && !($slot instanceof scalar_place && $slot->type === 'vector')) Scalar_Lowering::unsupported($source);
		return $slot;
	}

	/** Construct a pack from a typed literal or snapshot existing vector storage. */
	private function pack_snapshot(ast_expression $source): string
	{
		if ($source::class !== ast_collection_expression::class) {
			$slot = $this->pack($source);
			return $this->function->define($slot instanceof scalar_place ? scalar_opcode::vector_pack : scalar_opcode::pack_copy, [$slot]);
		}
		$elements = [];
		foreach ($source->elements as $i => $element) {
			if ($source->element_conversion($i) !== value_conversion::identity) Scalar_Lowering::unsupported($element);
			$elements[] = $this->value($element);
		}
		return $this->function->define(scalar_opcode::pack, $elements);
	}

	/** Release caller-owned argument snapshots as soon as the discarded call completes. */
	private function scoped_call_statement(ast_call_expression $site): void
	{
		if (self::error_type($site->type_def()) !== null || $site->type_def() === type_string::instance() || $site->type_def() instanceof record_handle_definition) {
			$this->scoped(fn() => $this->call($site));
			return;
		}
		foreach ($site->arguments as $arg) {
			if (self::error_type($arg->type_def()) !== null || $arg->type_def() === type_string::instance() || Lowered_Declarations::handle($arg->type_def())) {
				$this->scoped(fn() => $this->call($site));
				return;
			}
		}
		$this->call($site);
	}

	/** Consume prepared labels and defaults. Unpacking takes a private snapshot at its written position. */
	private function call(ast_call_expression $site, ?scalar_place $destination = null): int|string|scalar_place
	{
		if (($binding = $site->callable_binding()) !== null) {
			if ($binding->type_def() instanceof owned_callable_type) return $this->invoke_owned($site, $binding);
			if (($closure = $this->locals[spl_object_id($binding)] ?? null) instanceof lowered_closure) {
				$args = [...$this->arguments($site, $closure->contract, false), ...$closure->captures];
				$result = $this->function->define(scalar_opcode::call, $args, $closure->entry);
				return $closure->contract->return_origin !== null ? new scalar_place($result) : $result;
			}
			if (!$binding->type_def() instanceof callback_type_definition) Scalar_Lowering::unsupported($site);
			$target = $this->locals[spl_object_id($binding)] ?? Scalar_Lowering::unsupported($site);
			return $this->bound_call($site, Lowered_Callables::signature($binding->type_def(), $site), $destination, null, $target);
		}
		if ($site->receiver?->type_def() instanceof hash_type_definition && $site->name === 'remove' && count($site->arguments) === 1) {
			$out = $this->function->place();
			$this->scoped(function () use ($site, $out) {
				$table = $this->reference($site->receiver);
				$key = $this->hash_key($site->arguments[0]);
				$this->function->store($out, $this->function->define(scalar_opcode::hash_remove, [$table, $key]));
			});
			return $this->function->load($out);
		}
		if ($site->receiver !== null && self::box_kind($site->receiver->type_def()) !== null && $site->name === 'has' && count($site->arguments) === 1 && $site->arguments[0]->type_def() === type_int64::instance()) {
			return $this->function->define(scalar_opcode::box_has_index, [$this->reference($site->receiver), $this->value($site->arguments[0])]);
		}
		if ($site->cardinality === collection_cardinality::count) {
			if (self::box_kind($site->arguments[0]->type_def()) !== null) return $this->function->define(scalar_opcode::box_size, [$this->reference($site->arguments[0])]);
			if ($site->arguments[0]->type_def() instanceof hash_type_definition)
				return $this->function->define(scalar_opcode::hash_size, [$this->reference($site->arguments[0])]);
			if (($type = $site->arguments[0]->type_def()) instanceof fixed_array_type) {
				$this->fixed_source($site->arguments[0]);
				return $type->extent;
			}
			$slot = $this->pack($site->arguments[0]);
			return $this->function->define($slot instanceof scalar_place ? scalar_opcode::vector_size : scalar_opcode::pack_size, [$slot]);
		}
		$callee = $site->implementation();
		if ($site->receiver && self::error_type($site->receiver->type_def()) === 'exception' && $callee instanceof runtime_function && $callee->name() === 'get_line') {
			$out = $this->function->place();
			$this->scoped(fn() => $this->function->store($out, $this->function->define(scalar_opcode::error_line, [$this->error_value($site->receiver, 'exception')])));
			return $this->function->load($out);
		}
		if ($callee instanceof runtime_function && $callee->name() === 'strlen' && count($site->arguments) === 1
			&& $site->arguments[0]->type_def() === type_string::instance()) {
			$result = $this->function->place();
			$this->scoped(function () use ($result, $site) {
				$size = $this->function->define(scalar_opcode::string_size, [$this->string_operand($site->arguments[0])]);
				$this->function->store($result, $size);
			});
			return $this->function->load($result);
		}
		if ($callee instanceof runtime_function && $callee->name() === 'cli_argc' && !$site->arguments) {
			return $this->function->define(scalar_opcode::argument_count, []);
		}
		if (!$callee instanceof ast_function_declaration || ($site->receiver !== null && !$callee->has_receiver())) Scalar_Lowering::unsupported($site);
		$signature = $this->signatures[spl_object_id($callee)] ?? Scalar_Lowering::unsupported($site);
		foreach ([...$signature->parameter_types, $signature->output] as $type) {
			if (self::carrier_layout_name($type)) $this->carrier_layout($type);
		}
		foreach ($signature->parameter_types as $i => $type) if (!isset($this->function->layouts[$type]) && !in_array($type, ['string', 'vector', 'exception', 'result_int64'], true) && !isset($signature->owner_payloads[$i])) $this->function->layouts += $this->declarations->required_layouts[$type] ?? Scalar_Lowering::unsupported($site);
		if (!isset($this->function->layouts[$signature->output]) && $signature->owner_result_payload === null && $signature->output !== 'i64' && !$signature->indirect_result()) $this->function->layouts += $this->declarations->required_layouts[$signature->output] ?? Scalar_Lowering::unsupported($site);
		if ($signature->indirect_result() && $signature->output !== 'string' && $destination === null) return $this->error_value($site, $signature->output);
		if ($signature->owner_result() && $destination === null) return $this->owner_snapshot(builtin_drop::from($signature->output), $site);
		if ($signature->string_result() && $destination === null) return $this->string_operand($site);
		if ($callee->has_receiver()) return $this->method_call($site, $signature);
		if (!$signature->void && $signature->output === 'i64' && $signature->return_origin === null && ($signature->owner_payloads || array_intersect(['string', 'result_int64', 'exception'], $signature->parameter_types))) {
			$result = $this->function->place();
			$this->scoped(function () use ($result, $site, $signature) {
				$this->function->store($result, $this->bound_call($site, $signature, null));
			});
			return $this->function->load($result);
		}
		return $this->bound_call($site, $signature, $destination);
	}

	/** Evaluate arguments inside the lifetime region selected by the enclosing expression. */
	private function bound_call(ast_call_expression $site, scalar_signature $signature, ?scalar_place $destination, ?scalar_place $receiver = null, ?scalar_place $indirect = null): string|scalar_place
	{
		$ordered = $this->arguments($site, $signature, $receiver !== null);
		if ($receiver !== null) $ordered[] = $receiver;
		$op = $signature->async ? ($this->function->signature->async ? scalar_opcode::await_child : scalar_opcode::wait_child) : scalar_opcode::call;
		$result = $this->function->define($op, $ordered, $signature, $destination, $indirect);
		return $signature->return_origin !== null ? new scalar_place($result, $signature->output) : $result;
	}

	/** Evaluate written operands before ordering them for a call or constructor. @return list<scalar_place|string|int> */
	private function arguments(ast_call_expression|ast_construction_expression $site, scalar_signature $signature, bool $has_receiver): array
	{
		$tail = $signature->variadic;
		$args = [];
		$elements = [];
		foreach ($site->arguments as $i => $operand) {
			$slot = $site->named->slots[$i] ?? $i;
			$conversion = $site->conversion($i);
			if (in_array($type = $signature->parameter_types[$slot] ?? '', ['result_int64', 'exception'], true)) {
				$src = $this->error_value($operand, $type);
				if ($signature->inputs[$slot] === 'value') {
					$args[$slot] = $this->error_slot($type);
					$this->function->define(scalar_opcode::error_assign, [$args[$slot], $src]);
				} else $args[$slot] = $src;
				continue;
			}
			if (self::carrier_layout_name($signature->parameter_types[$slot] ?? '') && $signature->inputs[$slot] === 'value') {
				$args[$slot] = $this->carrier_value($signature->parameter_types[$slot], $operand, $conversion);
				continue;
			}
			if ($conversion !== value_conversion::identity) {
				// Concrete base subobjects start at offset zero. The snapshot keeps the original allocation alive.
				$source = Lowered_Declarations::owner($operand->type_def());
				if (!in_array($conversion, [value_conversion::owner_view, value_conversion::require_owner_view, value_conversion::require_owner, value_conversion::intersection_base, value_conversion::intersection_capability], true) || !$source instanceof shared_record_type_definition
					|| ($signature->parameter_types[$slot] ?? null) !== 'shared' || $signature->inputs[$slot] !== 'value'
					|| !isset($this->declarations->required_layouts['r_' . Lowered_Declarations::symbol($signature->owner_payloads[$slot])])) Scalar_Lowering::unsupported($operand);
			}
			if (($site->unpacked ?? false) && $i === count($site->arguments) - 1) {
				$args[$tail] = $this->pack_snapshot($operand);
			} elseif ($tail !== null && $slot >= $tail) {
				$elements[] = $this->value($operand);
			} elseif (isset($signature->callbacks[$slot])) {
				if ($operand instanceof ast_callable_reference) {
					$target = $this->signatures[spl_object_id($operand->implementation())] ?? Scalar_Lowering::unsupported($operand);
					$this->function->signatures[$target->name] = $target;
					$args[$slot] = new scalar_place($target->name, 'function');
				} elseif ($operand instanceof ast_lambda_expression || $operand->type_def() instanceof lambda_type_definition && $operand instanceof ast_name_expression) {
					$closure = $operand instanceof ast_lambda_expression ? $this->closure($operand) : $this->locals[spl_object_id($operand->local_binding())];
					if (!$closure instanceof lowered_closure || $closure->captures) Scalar_Lowering::unsupported($operand);
					$args[$slot] = new scalar_place($closure->entry->name, 'function');
				} elseif ($operand instanceof ast_name_expression && $operand->type_def() instanceof callback_type_definition) {
					$args[$slot] = $this->reference($operand);
				} else Scalar_Lowering::unsupported($operand);
			} elseif (isset($signature->owner_payloads[$slot])) {
				$args[$slot] = $signature->inputs[$slot] === 'value'
					? $this->owner_snapshot(builtin_drop::from($signature->parameter_types[$slot]), $operand)
					: $this->reference($operand);
				if ($conversion === value_conversion::require_owner_view || $conversion === value_conversion::require_owner) {
					$this->function->instructions[] = new lowered_owner_require($args[$slot]);
				}
			} elseif (($signature->parameter_types[$slot] ?? null) === 'string') {
				if ($signature->inputs[$slot] === 'value') {
					$place = $this->function->place('string');
					$this->initialize_string($place, $operand);
					$args[$slot] = $place;
				} else $args[$slot] = $signature->inputs[$slot] === 'view' ? $this->string_operand($operand) : $this->reference($operand);
			} else {
				$args[$slot] = $signature->inputs[$slot] === 'value' ? $this->value($operand) : $this->reference($operand);
			}
		}
		if ($tail !== null && !isset($args[$tail])) $args[$tail] = $this->function->define(scalar_opcode::pack, $elements);
		$ordered = [];
		$count = count($signature->inputs) - (int)$has_receiver;
		for ($i = 0; $i < $count; ++$i) {
			if (isset($args[$i])) $ordered[] = $args[$i];
			elseif (isset($signature->defaults[$i])) $ordered[] = $signature->defaults[$i];
			else Scalar_Lowering::unsupported($site);
		}
		return $ordered;
	}
}
