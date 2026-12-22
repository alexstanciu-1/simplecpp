<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Combine prepared cursor, equality and result-builder recipes for each native collection visit. */
trait Lowered_Collection_Algorithms
{
	/** Evaluate the source and callback once. Each visit uses ordinary argument and result lifetimes. */
	private function standard_scan(ast_call_expression $site, prepared_collection_scan $scan, ?scalar_place $destination): string|scalar_place
	{
		$this->begin_flow();
		$after = null;
		if ($scan->needle) {
			$out = $this->function->place();
			$this->function->store($out, 0);
			$needle = $site->arguments[0];
			if ($scan->needle->type_def() === type_string::instance()) {
				$this->locals[spl_object_id($scan->needle)] = $this->materialize_string($needle, value_conversion::identity);
			} else $this->initialize($scan->needle, $this->comparison_word($needle, $needle->type_def()));
			if (isset($site->arguments[2])) $after = fn() => $this->value($site->arguments[2]);
		} else {
			$out = $destination ?? $this->record_slot($site->type_def());
			if ($scan->callback) {
				$first = $scan->limit->receiver !== $site->arguments[0];
				$operand = $site->arguments[$first ? 0 : 1];
				$capture = function () use ($scan, $operand) {
					if ($operand instanceof ast_callable_reference) {
						[$entry] = $this->record_callback($operand);
						$this->locals[spl_object_id($scan->callback)] = new lowered_closure($entry, $entry, []);
						return;
					}
					$this->locals[spl_object_id($scan->callback)] = match (true) {
						$operand instanceof ast_lambda_expression => $this->closure($operand),
						$operand->type_def() instanceof lambda_type_definition => $this->locals[spl_object_id($operand->local_binding())],
						$operand->type_def() instanceof owned_callable_type => $this->owner_snapshot(builtin_drop::shared, $operand),
						default => $this->callback_operand($operand),
					};
				};
				if ($first) $capture();
				else $after = $capture;
			}
		}
		$this->bounded_collection_loop($scan->limit, null, function (string $index, scalar_place $owner, lowered_label $end) use ($scan, $out) {
			$this->locals[spl_object_id($scan->read->arguments[0])] = $index;
			if ($scan->read_key) {
				$this->locals[spl_object_id($scan->read_key->arguments[0])] = $index;
				$this->iteration_result($scan->key, $scan->read_key);
			} elseif ($scan->key) $this->initialize($scan->key, $index);
			$this->iteration_result($scan->item, $scan->read);
			if ($scan->predicate) {
				$keep = $this->label('matched');
				$next = $this->label('rejected');
				$this->condition($scan->predicate, $keep, $next);
				$this->function->instructions[] = $keep;
			}
			if ($scan->needle) {
				$this->function->store($out, 1);
				$this->jump($end);
			} else $this->populate_record($out, $scan->output->record_call);
			if ($scan->predicate) $this->function->instructions[] = $next;
		}, $after);
		return $scan->needle ? $this->function->load($out) : $out;
	}

	/** Select the IR cursor for mapped results without a native adapter ABI. */
	private static function uses_lowered_hash_cursor(collection_transform_function $fn): bool
	{
		$source = $fn->parameters[$fn->name() === 'array_map' ? 1 : 0];
		$output = $fn->return_type_def();
		if (!$output instanceof hash_type_definition || (!$source instanceof hash_type_definition && !($fn->filter && $source instanceof vector_type_definition))
			|| ($source instanceof hash_type_definition ? $source->key_type : type_int64::instance()) !== $output->key_type) return false;
		// Application word tables use the same cursor as inline record maps. The generated
		// adapter only has a native return ABI for published specializations.
		if (!$fn->filter && count($fn->parameters) === 2 && $source instanceof hash_type_definition
			&& self::word_hash_storage($source) === builtin_drop::hash_string
			&& self::word_hash_storage($output) === builtin_drop::hash_string && self::native_integer_hash($output) === null
			&& $source->value_type === type_int64::instance()) return true;
		$has_record = false;
		foreach ([$source->write_type(), $output->value_type] as $entry) {
			if ($entry === type_int64::instance()) continue;
			if (!$entry instanceof record_type_definition || $entry->declaration->kind !== record_kind::structure
				|| Lowered_Declarations::managed_record($entry) || $entry->declaration->method('__destruct') !== null) return false;
			$has_record = true;
		}
		return $has_record && count($fn->parameters) === 2;
	}

	/** Snapshot one entry and preserve its key while executing the callback. */
	private function transform_hash_entries(ast_call_expression $site, collection_transform_function $fn, scalar_place $out): void
	{
		$source_index = $fn->name() === 'array_map' ? 1 : 0;
		foreach ($site->arguments as $i => $argument) {
			if (($site->named->slots[$i] ?? $i) === $source_index) {
				$table = $argument instanceof ast_call_expression && $argument->reference_origin() === null
					? $this->call($argument) : $this->collection_place($argument);
				if (!$table instanceof scalar_place) Scalar_Lowering::unsupported($argument);
			} else [$signature, $captures] = $this->record_callback($argument);
		}
		$input_type = $fn->parameters[$source_index];
		$vector = $input_type instanceof vector_type_definition;
		$element = $input_type->write_type();
		$item = $element instanceof record_type_definition ? $this->record_slot($element) : $this->function->place();
		$key = !$vector && $input_type->key_type === type_string::instance() ? $this->string_literal_slot('') : $this->function->place();
		$position = $this->function->place();
		$this->function->store($position, 0);
		$limit = $this->function->define($vector ? scalar_opcode::sequence_size : scalar_opcode::hash_limit, [$table]);
		$test = $this->label('transform_next');
		$body = $this->label('transform_item');
		$done = $this->label('transform_done');
		$this->function->instructions[] = $test;
		if ($vector) {
			$this->scoped(function () use ($position, $limit, $table, $input_type, $key, $item, $body, $done) {
				$index = $this->function->load($position);
				$check = $this->label('check_size');
				$select = $this->label('select');
				$this->function->instructions[] = new lowered_branch('slt', $index, $limit, $check, $done);
				$this->function->instructions[] = $check;
				$this->scoped(fn() => $this->function->instructions[] = new lowered_branch('slt', $index, $this->function->define(scalar_opcode::sequence_size, [$table]), $select, $done));
				$this->function->instructions[] = $select;
				$this->publish_sequence_element($input_type, $table, $index, $item);
				$this->function->store($key, $index);
				$this->function->store($position, $this->function->define(scalar_opcode::add, [$index, 1]));
				$this->jump($body);
			});
		} else {
			$ready = $this->function->define(scalar_opcode::hash_next, [$table, $position, $limit, $key, $item]);
			$this->function->instructions[] = new lowered_branch('ne', $ready, 0, $body, $done);
		}
		$this->function->instructions[] = $body;
		$this->scoped(function () use ($fn, $signature, $captures, $item, $key, $out, $test) {
			$value = $this->function->load($item);
			$answer = $this->function->define(scalar_opcode::call, [$value, ...$captures], $signature);
			if ($fn->filter) {
				$keep = $this->label('keep');
				$this->function->instructions[] = new lowered_branch('ne', $answer, 0, $keep, $test);
				$this->function->instructions[] = $keep;
			}
			$output = $fn->return_type_def()->value_type;
			if ($output instanceof record_type_definition) {
				$selected = $item;
				if (!$fn->filter) {
					$selected = $this->record_slot($output);
					$this->function->store($selected, $answer);
				}
			} else $selected = $fn->filter ? $value : $answer;
			$this->function->define(scalar_opcode::hash_set, [$out, $key->type === 'string' ? $key : $this->function->load($key), $selected]);
		});
		$this->jump($test);
		$this->function->instructions[] = $done;
	}

	/** @param lowered_runtime_argument[] $args */
	private function collection_transform_call(collection_transform_function $fn, array $args, ?scalar_place $destination): lowered_runtime_call
	{
		$first = $fn->name() === 'array_map';
		$type = $fn->parameters[$first ? 1 : 0];
		$callback = $fn->parameters[$first ? 0 : 1] ?? null;
		$output = $fn->return_type_def();
		$element = $type->iteration_value_type();
		$slot = $type->iteration_output_type();
		$item = $slot === null ? 'item' : 'item.value';
		$operation = $fn->filter ? 'filter' : 'map';
		$select = $callback === null ? $element->lower_cpp_condition($item) : "callback($item)";
		$value = $fn->filter ? 'static_cast<' . $element->cpp_type() . '&&>(' . $item . ')' : 'static_cast<decltype(mapped)&&>(mapped)';
		$insert = $output->lower_cpp_insert_entry('result', 'key', $value);
		$parameter = $fn->filter ? 'auto& item' : 'auto&& mapped';
		$body = 'auto result = ' . $output->lower_cpp_empty() . "; ::scpp::detail::{$operation}_entries<" . $type->cpp_entry_key_type()
			. ', ' . ($slot ?? $element->cpp_type()) . '>(' . $type->lower_cpp_entry_cursor('source')
			. ", [&](auto& item) { return $select; }, [&]([[maybe_unused]] auto& key, $parameter) { $insert; }); return result;";
		$params = [new cpp_adapter_parameter($type, 'source', cpp_adapter_mode::const_reference)];
		if ($callback !== null) {
			$params[] = new cpp_adapter_parameter($callback, 'callback', cpp_adapter_mode::value);
			if ($first) $params = array_reverse($params);
		}
		$recipe = new cpp_inline_adapter($fn->name(), $params, $output, $body, false,
			headers: ["scpp/collection_$operation.hpp", ...($callback === null ? $element->condition_headers() : []), ...$output->cpp_headers()]);
		return new lowered_runtime_call($fn->name(), $fn->header, $args, $destination, adapter: new lowered_native_adapter($recipe, callable: $callback));
	}

	/** @param lowered_runtime_argument[] $args */
	private function collection_membership_call(collection_membership_function $fn, array $args, ?scalar_place $destination): lowered_runtime_call
	{
		[$element, $source] = $fn->parameters;
		$item = $source->iteration_output_type();
		$cursor = $source->lower_cpp_value_cursor('source');
		$equal = $element->lower_cpp_binary(binary_operator::equal, 'needle', $item === null ? 'item' : 'item.value', $element);
		$output = $item ?? $element->cpp_type();
		$recipe = new cpp_inline_adapter($fn->name(), [
			new cpp_adapter_parameter($element, 'needle', cpp_adapter_mode::const_reference),
			new cpp_adapter_parameter($source, 'source', cpp_adapter_mode::const_reference),
		], type_bool::instance(), "return {$fn->symbol}<$output>($cursor, [&](const auto& item) { return $equal; });",
			false, headers: [$fn->header, ...$element->binary_headers(binary_operator::equal)]);
		// Preparation requires exact element types. The optional flag has been evaluated above.
		return new lowered_runtime_call($fn->name(), $fn->header, array_slice($args, 0, 2), $destination, adapter: new lowered_native_adapter($recipe));
	}
}
