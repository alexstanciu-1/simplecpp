<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Combine prepared cursor, equality and result-builder recipes for each native collection visit. */
trait Lowered_Collection_Algorithms
{
	/** Keep a returned table alive through lookup or use an existing borrowed place. */
	private function hash_lookup_receiver(ast_expression $source): scalar_place
	{
		$table = $source instanceof ast_call_expression && $source->reference_origin() === null
			? $this->call($source) : $this->collection_place($source);
		if (!$table instanceof scalar_place) Scalar_Lowering::unsupported($source);
		return $table;
	}

	/** A comparison chain already owns its middle operand. Otherwise evaluate the key before the container. */
	private function typed_membership(ast_binary_expression $test, lowered_label $yes, lowered_label $no,
		scalar_place|int|string|null $needle = null): void
	{
		if ($test->operator === binary_operator::key_not_in) [$yes, $no] = [$no, $yes];
		if ($test->membership instanceof vector_membership) {
			$this->vector_membership($test, $yes, $no, $needle);
			return;
		}
		$key = $needle ?? $this->hash_key($test->left);
		if ($probe = $test->membership) {
			$table = $this->record_source($test->right);
			$found = $this->emit_bound_call($probe, $this->published_direct_signature($probe), null, $table, null, null, [$key]);
		} else {
			$table = $this->hash_lookup_receiver($test->right);
			$found = $this->function->define(scalar_opcode::hash_has, [$table, $key]);
		}
		$this->function->instructions[] = new lowered_branch('ne', $found, 0, $yes, $no);
	}

	/** Evaluate the needle first. No user operation runs while a live slot is selected. */
	private function vector_membership(ast_binary_expression $test, lowered_label $yes, lowered_label $no,
		scalar_place|int|string|null $needle): void
	{
		$source = $test->right;
		$input = $test->left;
		$type = $input->type_def();
		$list = $test->execution_type();
		$element = $list->element_type;
		$needle ??= match (true) {
			$type === type_string::instance() => $this->materialize_string($input, value_conversion::identity),
			$type instanceof shared_record_type_definition => $this->owner_snapshot(builtin_drop::shared, $input),
			$type === type_null::instance() => $this->value($input),
			default => $this->comparison_word($input, $type),
		};
		$receiver = $source->type_def();
		if ($receiver instanceof record_type_definition) {
			$owner = $this->record_source($source);
			$field = $source->root()->type_availability->collection_projections[$receiver->application->origin->standard_family]['values'];
			$table = $this->function->field($owner, $field);
			$storage = $receiver->declaration->fields[$field]->type_def();
			$count = $this->function->place();
			$this->function->instructions[] = new collection_leaf('count', $table, output: $count, buffer: $this->buffer_layout($element));
			$limit = $this->function->load($count);
		} else {
			$storage = $list;
			$table = $this->vector_address($source, vector_storage_kind::of($storage));
			$limit = $this->function->define(scalar_opcode::sequence_size, [$table]);
		}
		$mode = $test->membership;
		if ($mode === vector_membership::incompatible) {
			$this->jump($no);
			return;
		}
		$position = $this->function->place();
		$this->function->store($position, 0);
		$next = $this->label('lookup');
		$visit = $this->label('candidate');
		$this->function->instructions[] = $next;
		$index = $this->function->load($position);
		$this->function->instructions[] = new lowered_branch('slt', $index, $limit, $visit, $no);
		$this->function->instructions[] = $visit;
		$this->function->store($position, $this->function->define(scalar_opcode::add, [$index, 1]));
		$this->scoped(function () use ($storage, $list, $type, $table, $index, $needle, $mode, $yes, $next) {
			$kind = vector_storage_kind::of($storage);
			if ($kind?->scalar_wrapper()) {
				$slot = $this->function->place();
				$this->publish_sequence_element($storage, $table, $index, $slot);
			} elseif ($kind === vector_storage_kind::integers || $kind === vector_storage_kind::strings) {
				$slot = $this->function->temporary_place($kind === vector_storage_kind::strings ? 'string' : 'i64');
				$this->function->instructions[] = new lowered_vector_binding($table, $index, $slot);
			} else {
				$slot = $this->function->temporary_place($this->sequence_type($storage));
				$this->sequence_op(sequence_action::select, $storage, $table, $slot, $index);
			}
			$branch = match ($mode) {
				vector_membership::text => new lowered_branch('eq', $this->function->define(scalar_opcode::string_compare, [$needle, $slot]), 0, $yes, $next),
				vector_membership::identity => new lowered_branch('ne', $this->function->define(scalar_opcode::owner_same, [$needle, $slot]), 0, $yes, $next),
				vector_membership::absent => new lowered_branch('eq', $this->function->define(scalar_opcode::owner_present, [$slot]), 0, $yes, $next),
				vector_membership::word => new lowered_branch('eq', $needle, $this->function->load($slot), $yes, $next),
				vector_membership::floating => new lowered_branch('oeq', $needle, $this->function->load($slot), $yes, $next),
				vector_membership::mixed_numeric => new lowered_branch('ne', $this->mixed_membership_test($list, $type, $needle, $slot), 0, $yes, $next),
			};
			$this->function->instructions[] = $branch;
		});
	}

	/** Keep the source integer precise even when the peer is a floating value. */
	private function mixed_membership_test(vector_type_definition $list, type_definition $type, int|string $needle, scalar_place $slot): string
	{
		$element = $list->element_type;
		$equal = $list->numeric_membership_test($type, 'needle', 'item');
		$recipe = new cpp_inline_adapter('python_numeric_equal', [
			new cpp_adapter_parameter($type, 'needle', cpp_adapter_mode::value),
			new cpp_adapter_parameter($element, 'item', cpp_adapter_mode::value),
		], type_bool::instance(), "return $equal;", false);
		$out = $this->function->place();
		$this->numeric_recipe($recipe, [$this->numeric_argument($type, $type, value_conversion::identity, $needle)[1],
			$this->numeric_argument($element, $element, value_conversion::identity, $this->function->load($slot))[1]], $out);
		return $this->function->load($out);
	}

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
				$first = $scan->source !== $site->arguments[0];
				$operand = $site->arguments[$first ? 0 : 1];
				$capture = fn() => $this->bind_transform_callback($scan->callback, $operand);
				if ($first) $capture();
				else $after = $capture;
			}
		}
		$cursor = null;
		$element = $scan->read?->type_def();
		if ($scan->predicate && !$scan->needle && $element instanceof record_type_definition
			&& Lowered_Declarations::collection_record($scan->source->member_type())
			&& ($element->storage_facts() & (Value_Storage::AUTHORED_DROP | Value_Storage::NESTED_DROP))) {
			$cursor = $this->record_slot($element);
			$this->defer_record($element, $cursor);
		}
		$this->bounded_collection_loop($scan->source, $scan->limit, $site, function (string $index, scalar_place $owner, lowered_label $end) use ($scan, $out, $cursor) {
			if ($scan->read_key) {
				$this->locals[spl_object_id($scan->read_key->arguments[0])] = $index;
				$this->iteration_result($scan->key, $scan->read_key);
			} elseif ($scan->key) $this->initialize($scan->key, $index);
			if ($scan->read) {
				$this->locals[spl_object_id($scan->read->arguments[0])] = $index;
				$element = $scan->read->type_def();
				if ($element instanceof record_type_definition && Lowered_Declarations::collection_record($scan->source->member_type())) {
					// Keep the snapshot independent of callback mutations without publishing a source local.
					$slot = $this->projected_slot($owner, $scan->source, $index, 'buffer_list');
					if ($cursor) $this->publish_iteration_record($cursor, $slot);
					$this->locals[spl_object_id($scan->item)] = $cursor ?? $this->stage_record($slot);
				} else $this->iteration_result($scan->item, $scan->read);
			} else {
				$slot = $this->fixed_element($owner, $scan->source->type_def(), $index);
				$this->initialize($scan->item, $this->function->define(scalar_opcode::byte_load, [$slot]));
			}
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

	/** Select the callable once at its source evaluation position. */
	private function bind_transform_callback(ast_produced_binding $binding, ast_expression $operand): void
	{
		$this->locals[spl_object_id($binding)] = match (true) {
			$operand instanceof ast_callable_reference => $this->named_closure($operand),
			$operand instanceof ast_lambda_expression => $this->closure($operand),
			$operand->type_def() instanceof lambda_type_definition => $this->locals[spl_object_id($operand->local_binding())],
			$operand->type_def() instanceof owned_callable_type => $this->owner_snapshot(builtin_drop::shared, $operand),
			default => $this->callback_operand($operand),
		};
	}

	/** A nested application table publishes each managed value into an owned iteration slot. */
	private static function cursor_row(type_definition $source): ?builtin_drop
	{
		if (!$source instanceof application_collection_type || !$source instanceof hash_type_definition) return null;
		$storage = lowered_hash_storage::tryFrom(self::application_hash_field($source) ?? '');
		if ($storage === null) return null;
		$kind = $storage->entry_lifetime();
		$row = $source->value_type;
		$input = Lowered_Declarations::native_vector_storage($row) ?? self::native_integer_hash($row)?->value;
		return $input === $kind?->value ? $kind : null;
	}

	/** Select the IR cursor for mapped results without a native adapter ABI. */
	private static function uses_lowered_hash_cursor(collection_transform_function $fn): bool
	{
		$source = $fn->parameters[$fn->name() === 'array_map' ? 1 : 0];
		$output = $fn->return_type_def();
		if (!$output instanceof hash_type_definition || (!$source instanceof hash_type_definition && !($fn->filter && $source instanceof vector_type_definition))
			|| ($source instanceof hash_type_definition ? $source->key_type : type_int64::instance()) !== $output->key_type) return false;
		if (self::cursor_row($source) !== null && count($fn->parameters) === 2) {
			return $fn->filter ? $source === $output : $output->value_type === type_int64::instance() || self::string_hash($output);
		}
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

	/** @param list<int|string|scalar_place> $arguments */
	private function mapped_text(scalar_signature $signature, array $arguments): scalar_place
	{
		$text = $this->function->place('string');
		$this->function->instructions[] = new lowered_string_result($text);
		$this->function->define(scalar_opcode::call, $arguments, $signature, $text);
		return $this->guard_native_slot($text);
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
		$row = self::cursor_row($input_type);
		$snapshot = null;
		if ($row !== null) {
			$item = $this->function->place($row->value);
			if ($fn->filter) $snapshot = $this->function->place($row->value);
			foreach ($snapshot ? [$item, $snapshot] : [$item] as $slot) {
				$this->function->define($element instanceof vector_type_definition ? scalar_opcode::vector_init : scalar_opcode::hash_init, [$slot]);
				$this->guard_native_slot($slot);
			}
		} else $item = $element instanceof record_type_definition ? $this->record_slot($element) : $this->function->place();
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
		$this->scoped(function () use ($fn, $signature, $captures, $item, $key, $out, $test, $row, $snapshot) {
			$value = $row ? $item : $this->function->load($item);
			// A filter stores the visited value even if its predicate changes the private parameter.
			if ($snapshot) $this->function->define(scalar_opcode::collection_assign, [$snapshot, $item]);
			if (self::string_hash($fn->return_type_def())) {
				$text = $this->mapped_text($signature, [$value, ...$captures]);
				$this->set_text_entry($fn->return_type_def(), $out, $key->type === 'string' ? $key : $this->function->load($key), $text);
				return;
			}
			$answer = $this->function->define(scalar_opcode::call, [$snapshot ?? $value, ...$captures], $signature);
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
