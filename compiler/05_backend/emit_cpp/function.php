<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/native_abi.php';
require_once __DIR__ . '/../native/runtime_expression.php';

require_once __DIR__ . '/boxed.php';
require_once __DIR__ . '/parallel.php';
require_once __DIR__ . '/errors.php';
require_once __DIR__ . '/folding.php';
require_once __DIR__ . '/conditions.php';

/** Render individual function definitions and their operands. */
trait Scalar_Cpp_Function
{
	use Cpp_Native_Abi;
	use Cpp_Parallel, Cpp_Conditions, Cpp_Boxes, Cpp_Errors;

	private Cpp_Scalar_Uses $uses;
	private ?scalar_signature $task_output = null;
	private bool $exported_string_result = false;
	private bool $exported_assignment = false;
	/** @var array<string,string> Single-use scalar expressions keyed by their local IR value. */
	private array $expressions = [];
	/** @var array<string,true> Output places declared outside the operand evaluation scope. */
	private array $string_results = [];

	private function value(int|string|scalar_place $v): string
	{
		return is_string($v) ? ($this->expressions[$v] ?? $v) : self::operand($v);
	}

	/** A lowered temporary needs field storage. Its authored constructor is a separate IR call. */
	private function model_slot(scalar_place $place): string
	{
		$this->uses_owners = true;
		return "    auto $place->name = scpp_ir::model_storage::fields<$place->type>();\n";
	}

	/** Both the initial and completed lifetime refer to the same concrete identity. */
	private function owner_tables(string $id): string
	{
		return "members_$id, " . (isset($this->implementations[$id]) ? "methods_$id" : 'nullptr');
	}

	/** Select physical rollback or completed destruction at the release site. */
	private static function exact_release(scalar_place $slot): string
	{
		if ($slot->type === 'weak') return 'scpp_ir::exact::drop_weak';
		$plan = $slot->exact_owner;
		$type = $plan->layout->name;
		$drop = $plan->drop ?? 'nullptr';
		$ordered = $plan->layout->ordered_owned_fields() ? 'true' : 'false';
		if ($drop === "destroy_fields_$type") $drop = "+[](void* p) noexcept { $drop(p, $ordered); }";
		if ($plan->drop === "destroy_completed_$type") $ordered = 'true';
		$prefix = $plan->direct ? ', void' : '';
		return "scpp_ir::exact::release<$type, $drop, $ordered$prefix>";
	}

	/** Use the closed-slot allocation only with an exact proof from shared lowering. */
	private function allocate_owner(lowered_owner_write $op): string
	{
		if ($plan = $op->slot->exact_owner) {
			if ($plan->direct) {
				$type = $plan->layout->name;
				return $op->default_layout ? "scpp_ir::exact::fresh<$type, void>()"
					: "scpp_ir::exact::own<$type, void>({$op->initial_value->name})";
			}
			return $op->default_layout ? "scpp_ir::exact::fresh<{$op->default_layout->name}>()"
				: "scpp_ir::exact::own({$op->initial_value->name})";
		}
		$typed = $op->dynamic_record();
		$tables = $typed ? ', ' . $this->owner_tables($op->allocated_type) : '';
		if (($layout = $op->default_layout) !== null) {
			$ordered = $layout->ordered_owned_fields() ? 'true' : 'false';
			return "scpp_ir::default_record<$layout->name, destroy_fields_$layout->name, $ordered$tables>()";
		}
		if (($src = $op->initial_value) === null) return "new scpp_ir::allocation(cleanup_{$op->drop->record}::drop)";
		$drop = isset($this->owned_layouts[$src->type]) ? "destroy_$src->type" : 'nullptr';
		return "scpp_ir::own_record<$src->type, $drop$tables>($src->name)";
	}

	/** A private line slot changes independently from the authored body. */
	private function exception_line(int $line /** uint32 */): string
	{
		return $this->partitionable ? "\0L" . $line . "\0" : (string) $line;
	}

	/** Bind the selected child layout before choosing direct transfer or staged acquisition. */
	private function sparse_mutation(sparse_mutation $step): string
	{
		$layout = $step->layout;
		$out = $step->out->name;
		$types = ['const void*'];
		$text = "    {\n";
		if ($step->member !== null)
		{
			$fields = sparse_header::FIELDS;
			$child = sparse_header::FIELD_BYTES * $step->member + sparse_header::CHILD;
			$text .= "        const unsigned char* fields; const scpp_ir::sequence_layout* child;\n"
				. "        __builtin_memcpy(&fields, reinterpret_cast<const unsigned char*>($layout) + $fields, 8);\n"
				. "        __builtin_memcpy(&child, fields + $child, 8);\n";
			$layout = 'child';
		}
		$args = [$layout];
		foreach ($step->args as $arg) {
			$types[] = $arg instanceof scalar_place ? 'const void*' : 'int64_t';
			$args[] = self::sparse_operand($arg);
		}
		if ($step->fields)
		{
			$types[] = 'const void* const*';
			$types[] = 'int64_t';
			$pack = implode(', ', array_map(self::sparse_operand(...), $step->fields));
			$text .= "        const void* values[] = { $pack };\n";
			$args[] = 'values';
			$args[] = count($step->fields);
		}
		$this->module_headers[$step->name] = "extern \"C\" int64_t scpp_{$step->name}(" . implode(', ', $types) . ");\n";
		if ($step->direct) {
			[, $dst, $src] = $args;
			$text .= "        if (!{$layout}->copy) {\n"
				. "            __builtin_memmove(const_cast<void*>(static_cast<const void*>($dst)), $src, {$layout}->width);\n"
				. "            $out = 1;\n        } else ";
		}
		return $text . "        $out = scpp_{$step->name}(" . implode(', ', $args) . ");\n    }\n";
	}

	/** Fixed word parameters are local values. Abstract parameters are already addresses. */
	private static function sparse_operand(int|string|scalar_place $arg): string
	{
		if (!$arg instanceof scalar_place) return self::operand($arg);
		return $arg->type === 'i64' ? "&$arg->name" : $arg->name;
	}

	/** Emit the prepared operations and terminator for one function. */
	private function definition(scalar_function $fn, ?string $header = null): string
	{
		$signature = $header === null ? self::signature($fn->signature, definition: true) : null;

		$this->string_results = [];
		$this->exported_string_result = $fn->signature->exported_string_result();
		$this->exported_assignment = $fn->signature->exported_assignment();
		$this->task_output = $fn->signature->async ? $fn->signature : null;
		$text = $header ?? "$signature {\n";
		foreach ($fn->shared_calls as $call) {
			if (!$call->fresh_result) continue;
			$name = $call->fresh_result->name;
			$type = $call->managed_output ? $call->output : (lowered_element_layout::native_profile($call->output)
				? self::result_type($call->output) : ($call->fresh_result->buffer ? self::owner_type($call->fresh_result->buffer)
				: generic_collection_layout::from($call->output)->cpp()));
			$text .= "    alignas($type) unsigned char storage_$name" . "[sizeof($type)];\n";
		}
		foreach ($fn->places as $place) {
			if ($d = $fn->forwarded_storage[$place->name] ?? null) {
				$text .= "    void* $place->name = scpp_generic::aligned(__builtin_alloca({$d}->stride + {$d}->alignment - 1), {$d}->alignment);\n";
				continue;
			}
			if ($type = $fn->projected_storage[$place->name] ?? null) {
				$text .= "    alignas($type) unsigned char $place->name" . "[sizeof($type)];\n";
				continue;
			}
			if ($place->type === 'element') {
				$size = $place->buffer ? compact_buffer::bytes($place->buffer) : shared_generic_plan::SLOT_BYTES;
				$text .= "    alignas(8) unsigned char $place->name" . "[" . $size . "];\n";
				continue;
			}
			if (isset($fn->record_tables[$place->type]) || ($fn->layouts[$place->type] ?? null)?->managed_value) continue;
			if (str_starts_with($place->type, 'callback_frame_')) continue;
			if (lowered_weak_hash::tryFrom($place->type) !== null) continue;
			if (str_starts_with($place->type, 'bytes_')) {
				$text .= "    [[maybe_unused]] unsigned char $place->name" . '[' . substr($place->type, 6) . "];\n";
				continue;
			}
			if (isset($this->native_models->authored[$place->type])) {
				$text .= $this->model_slot($place);
				continue;
			}
			if (!in_array($place->type, ['function_fragment', 'fragment_session', 'process_channel', 'nullable_process_channel', 'process_handle', 'process_output', 'result_process_handle', 'result_process_output', 'mysqli_transaction_state', 'mysqli_result', 'result_or_bool_mysqli_result', 'result_or_false_mysqli_result', 'mysqli_stmt', 'result_or_false_mysqli_stmt', 'mysqli_cursor', 'result_or_false_mysqli_cursor', 'vector_bool_t', 'vector_float64', 'mysqli_batch', 'mysqli_layout', 'mysqli', 'result_mysqli', 'ui_app', 'ui_window', 'ui_event', 'webview', 'result_ui_app', 'result_ui_window', 'result_webview', 'nullable_ui_window', 'nullable_ui_event', 'nullable_webview', 'fcgi_listener', 'fcgi_request', 'fcgi_exchange', 'nullable_fcgi_exchange', 'curl_handle', 'curl_response', 'result_curl_handle', 'result_or_false_curl_handle', 'result_curl_response', 'file_stream', 'result_or_false_file_stream', 'text_builder', 'string_parts_builder', 'unix_listener', 'unix_connection', 'file_stamp', 'result_file_stamp', 'file_pin_handle', 'file_lock_handle', 'result_file_pin_handle', 'result_file_lock_handle', 'json_parse_error', 'json_document', 'json_node', 'result_json_document', 'result_json_node', 'nullable_json_parse_error', 'json_pull_reader', 'result_bool_t', 'result_float64', 'result_or_false_float64', 'nullable_string', 'exception', 'pending', 'vector_string', 'result_dynamic', 'result_mixed', 'regex_nullable_offset_capture', 'vector_vector_nullable_string', 'vector_hash_nullable_string_string', 'vector_vector_regex_offset_capture', 'vector_hash_regex_offset_capture_string', 'vector_vector_regex_nullable_offset_capture', 'vector_hash_regex_nullable_offset_capture_string', 'hash_vector_nullable_string_string', 'hash_vector_regex_offset_capture_string', 'hash_vector_regex_nullable_offset_capture_string', 'vector_nullable_string', 'vector_regex_nullable_offset_capture', 'hash_nullable_string_string', 'hash_regex_nullable_offset_capture_string', 'hash_regex_offset_capture_string', 'hash_mysqli_stmt_string', 'regex_offset_capture', 'vector_regex_offset_capture', 'result_or_false_vector_regex_offset_capture', 'result_or_false_mixed', 'result_or_false_vector_string', 'hash_string_int64', 'hash_string_string', 'result_or_false_hash_string_int64', 'result_or_false_hash_string_string', 'vector_vector_string', 'vector_hash_string_string', 'hash_vector_string_string', 'result_or_false_vector_vector_string', 'result_or_false_vector_hash_string_string', 'result_vector_string', 'result_or_bool_string', 'nullable_hash_bool_t_string', 'nullable_hash_uint16_string', 'nullable_hash_int64_string', 'nullable_hash_string_string', 'nullable_vector_int64', 'nullable_vector_string', 'result_or_false_string', 'result_or_bool_vector_string', 'result_string', 'result_int64', 'mixed', 'dynamic', 'hash_integer_sequence', 'hash_string_sequence', 'hash_nested_string', 'hash_nested_integer', 'hash_string_vector', 'hash_string_vector_string', 'hash_string_integer_table_map', 'hash_string_text_table', 'hash_optional_text', 'hash_integer_optional_text', 'hash_integer_optional_vector', 'hash_string_optional_vector', 'hash_optional_word', 'hash_string_optional_word', 'hash_optional_text_table', 'hash_string_observer_table', 'hash_string_integer_owner_table', 'hash_integer_observer_table', 'hash_integer_grouped_owner_table', 'hash_integer_name_owner_table', 'hash_integer_flag_table', 'optional_sequence', 'optional_owner_hash', 'hash_identity_cursor', 'weak_identity_flags', 'weak_identity_owners', 'hash_string_owner_table', 'hash_string_vector_table', 'hash_nested', 'hash_owner', 'hash_identity_owner', 'hash_integer_owner', 'hash_callable', 'hash_record', 'hash_record_string', 'hash_vector', 'hash_string', 'hash_byte', 'hash_int64', 'sequence', 'vector', 'string', 'shared', 'weak', 'unique'], true)) $text .= '    [[maybe_unused]] ' . self::result_type($place->type) . " $place->name;\n";
		}
		$this->uses = new Cpp_Scalar_Uses($fn);
		$this->expressions = [];
		$steps = $fn->instructions;
		$steps[] = new lowered_exit($fn->return_kind, $fn->return_value ?? 0);
		return $text . $this->steps($steps) . "}\n";
	}

	/** @param object[] $steps Render structured loops and ordinary scalar operations in order. */
	private function steps(array $steps, bool $enclosing_braces = false): string
	{
		$text = '';
		foreach ($steps as $position => $step) {
			if ($enclosing_braces && ($position === 0 || $position === array_key_last($steps))) continue;
			// Native lexical lifetimes implement the lowered exit actions.
			if ($step instanceof lowered_cleanup_edge) {
				foreach ($step->transferred() as $guard) {
					$member = $guard->destructor instanceof lowered_descriptor_drop ? 'value' : 'receiver';
					$text .= "    guard_$guard->name.$member = nullptr;\n";
				}
				$step = $step->step;
			}
			if ($step instanceof integer_quotient) {
				$this->module_headers['stdexcept'] = "#include <stdexcept>\n";
				$a = $this->value($step->left);
				$b = $this->value($step->right);
				$error = $step->remainder ? 'modulo_by_zero' : 'division_by_zero';
				$op = $step->remainder ? '%' : '/';
				$text .= "    { const int64_t dividend = $a; const int64_t divisor = $b;\n"
					. "      if (!divisor) throw std::domain_error(\"$error\");\n"
					. "      {$step->out->name} = static_cast<int64_t>(static_cast<__int128>(dividend) $op divisor); }\n";
				continue;
			}
			if ($step instanceof sparse_mutation) {
				$text .= $this->sparse_mutation($step);
				continue;
			}
			if ($step instanceof runtime_word_operation) {
				$a = array_map($this->value(...), $step->args);
				[$x, $y, $z] = $a + [1=>0, 2=>0];
				$expr = match ($step->op) {
					'__runtime_first64' => "std::countr_zero(uint64_t($x))",
					'__runtime_rest64' => "([](uint64_t m){return __builtin_bit_cast(int64_t,m & (m-1));})($x)",
					'__runtime_first32' => "std::countr_zero(uint32_t($x))",
					'__runtime_rest32' => "([](uint32_t m){return m & (m-1u);})($x)",
					'__runtime_bits' => "((uint64_t($x) >> (uint64_t($y)&63)) & uint64_t($z))",
					'__runtime_set_byte' => "([](uint64_t v,uint64_t i,uint64_t c){unsigned b=8*(i&7);return (v&~(255ULL<<b))|((c&255)<<b);})($x,$y,$z)",
				};
				$text .= "    {$step->out->name} = $expr;\n";
				continue;
			}
			if ($step instanceof element_key_hash) {
				$text .= "    {$step->out->name} = {$step->provider}({$step->input->name});\n";
				continue;
			}
			if ($step instanceof element_comparison) {
				$text .= "    {$step->out->name} = {$step->provider}({$step->left->name}, {$step->right->name});\n";
				continue;
			}
			if ($step instanceof collection_word_result && $step->present !== null) {
				$text .= "    { int64_t parts[2] = {" . (int)$step->present . ", " . $this->value($step->word) . "}; __builtin_memcpy(out, parts, sizeof(parts)); }\n";
				continue;
			}
			if ($step instanceof collection_word_result) {
				$text .= "    ::new (out) int64_t(" . $this->value($step->word) . ");\n";
				continue;
			}
			if ($step instanceof lowered_slot_input) {
				$source = $step->source->name;
				$word = $step->word->name;
				$d = "static_cast<const scpp_generic::element_descriptor*>($step->value)";
				$text .= "    auto* {$step->address->name} = {$step->slot}->stride == {$step->value}->stride ? $source"
					. " : ($word = {$d}->widen($source), static_cast<void*>(&$word));\n";
				continue;
			}
			if ($step instanceof lowered_buffer_range) {
				if ($step->destination->inline_slots) $this->uses_inline_buffers = true;
				$this->uses_sequences = $this->uses_buffer_range = true;
				$text .= $this->buffer_range($step);
				continue;
			}
			if ($step instanceof append_window) {
				$b = $step->owner->name;
				$i = $step->index->name;
				$text .= $step->publish
					? "    tail_$i.live = $i;\n    $b.ref().publish(tail_$i);\n    }\n"
					: "    {\n    auto tail_$i = $b.ref().view();\n";
				continue;
			}
			if ($step instanceof collection_leaf && $step->window) {
				$i = $step->window->name;
				$v = $step->input->name;
				$text .= "    std::memcpy(tail_$i.data + $i * sizeof($v), &$v, sizeof($v));\n";
				continue;
			}
			if ($step instanceof collection_leaf) {
				require_once __DIR__ . '/generics.php';
				if ($step->receiver->inline_slots) $this->uses_inline_buffers = true;
				if ($step->uses_buffer() || str_starts_with($step->op, 'sparse_') || str_starts_with($step->op, 'buffer_') || $step->op === 'truncate') $this->uses_sequences = true;
				// A single body can use both table and vector operations, in either parameter order.
				if ($step->policy === null && !$step->uses_buffer()) $this->module_headers['dense_vector'] = $this->header('scpp/detail/shared_vector_storage.hpp');
				$text .= Cpp_Generics::leaf($step, $this->value($step->index));
				continue;
			}
			if ($step instanceof lowered_owner_member) {
				$text .= "    [[maybe_unused]] auto* {$step->address->name} = static_cast<unsigned char*>(static_cast<void*>({$step->owner->name})) + $step->offset;\n";
				continue;
			}
			if ($step instanceof lowered_field_commit) {
				$text .= "    g_{$step->provider}.commit(&g_{$step->provider}, &{$step->target->name}, {$step->source->name});\n";
				continue;
			}
			if ($step instanceof lowered_callback_invoke) {
				$text .= "    { auto& cb = *static_cast<const scpp_generic::callback*>({$step->callback->name});"
					. " cb.invoke(cb.target, {$step->input->name}, {$step->output->name}); }\n";
				continue;
			}
			if ($step instanceof lowered_owner_construct) {
				$source = $step->source?->name ?? 'nullptr';
				$text .= "    init({$step->to->name}, $source);\n";
				continue;
			}
			if ($step instanceof lowered_element) {
				$to = $step->to->name;
				$from = $step->from->name;
				if ($step->address_of_source) $from = "&$from";
				$d = "static_cast<const scpp_generic::element_descriptor*>($step->descriptor)";
				if ($step->destination_parameter) $to = "const_cast<void*>(static_cast<const void*>($to))";
				$text .= match ($step->action) {
					element_action::bytes => "    __builtin_memcpy($to, $from, {$step->descriptor}->stride);\n",
					element_action::copy => "    {$step->descriptor}->copy($step->descriptor, $to, $from);\n",
					element_action::replace => "    {$d}->assign($step->descriptor, $to, $from);\n",
					element_action::commit => "    {$d}->commit($step->descriptor, $to, $from);\n",
					element_action::flag => "    $to = *static_cast<const unsigned char*>(static_cast<const void*>($from));\n",
					element_action::word => "    __builtin_memcpy(&$to, $from, sizeof($to));\n",
					element_action::widen => "    $to = {$d}->widen($from);\n",
					element_action::truncate => "    __builtin_memcpy($to, scpp_generic::slot_bytes($from, {$step->descriptor}->stride), {$step->descriptor}->stride);\n",
					element_action::checked => "    {$d}->checked($to, $from, *" . ($step->storage ?? $step->descriptor) . ");\n",
				};
				continue;
			}
			if ($step instanceof lowered_protection) {
				$this->module_headers['pending'] = "#include <exception>\n";
				$text .= $step->enter ? "    try {\n" : "    } catch (...) { {$step->pending->name} = std::current_exception(); goto {$step->handler->name}; }\n";
				continue;
			}
			if ($step instanceof lowered_segment_value_slot) {
				$this->uses_parallel = true;
				$helper = $step->readonly ? 'scpp_segment_const_value_slot' : 'scpp_segment_value_slot';
				$type = ($step->readonly ? 'const ' : '') . self::result_type($step->slot->type);
				$text .= "    auto& {$step->slot->name} = *static_cast<$type*>($helper({$step->segment->name}, " . $this->value($step->position) . "));\n";
				continue;
			}
			if ($step instanceof lowered_segment_slot) {
				$this->uses_parallel = true;
				$mode = $step->readonly ? 'read' : 'write';
				$type = ($step->readonly ? 'const ' : '') . self::result_type($step->slot->type);
				$text .= "    auto& {$step->slot->name} = *static_cast<$type*>(scpp_segment_record_$mode({$step->segment->name}, " . $this->value($step->index) . "));\n";
				continue;
			}
			if ($step instanceof lowered_batch_create || $step instanceof lowered_batch_entry || $step instanceof lowered_batch_finish) {
				$this->uses_parallel = true;
				$b = $step->batch->name;
				$text .= match(true) {
					$step instanceof lowered_batch_entry => "    scpp_job_batch_entry($b, " . $this->value($step->count) . ', ' . $this->value($step->workers) . ");\n",
					$step instanceof lowered_batch_finish => "    scpp_job_batch_join($b, &{$step->output->name}, " . $this->value($step->workers) . ", " . (int)$step->capped . ");\n",
					default => "    auto* $b = scpp_job_batch_create();\n",
				};
				continue;
			}
			if ($step instanceof lowered_parallel_join) {
				$text .= $this->parallel_join($step);
				continue;
			}
			if ($step instanceof lowered_vector_binding) {
				$source = $this->value($step->source);
				// A loop may transfer control without using its checked element binding.
				$text .= "    [[maybe_unused]] auto& {$step->slot->name} = $source.iteration_reference($step->index);\n";
				continue;
			}
			if ($step instanceof lowered_hash_slot) {
				// A prefix probe only needs the slot check before evaluating the next key.
				$text .= "    [[maybe_unused]] auto& {$step->slot->name} = {$step->table->name}.checked_slot({$this->value($step->key)});\n";
				continue;
			}
			if ($step instanceof lowered_hash_binding) {
				$operation = $step->native_cursor ? 'iteration_reference' : 'current';
				$current = $step->table->name . '.' . $operation . '(' . $step->position->name . ')';
				if (in_array($step->table->type, ['hash_callable', 'hash_integer_owner', 'hash_identity_owner'], true)
					|| lowered_weak_hash::tryFrom($step->table->type)?->iteration_slot() === builtin_drop::weak) $current .= '.control';
				if (in_array($step->table->type, ['hash_record', 'hash_record_string'], true)) $current = "*reinterpret_cast<{$step->slot->type}*>($current.data)";
				$text .= "    [[maybe_unused]] auto& {$step->slot->name} = $current;\n";
				continue;
			}
			if ($step instanceof lowered_destination_append) {
				$this->uses_destination_append = $this->uses_sequences = true;
				$fields = implode(', ', array_map($this->value(...), $step->fields));
				$text .= "    scpp_ir::append_fields<$step->element>({$step->container->name}, $fields);\n";
				continue;
			}
			if ($step instanceof lowered_sequence_op || $step instanceof lowered_sequence_assignment) {
				$text .= $this->sequence_instruction($step);
				continue;
			}
			if ($step instanceof lowered_cursor_move) {
				$text .= "    {$step->destination->name}.take({$step->source->name});\n";
				continue;
			}
			if ($step instanceof lowered_cursor_open) {
				$this->cursor_contract($step->contract);
				if ($step->arguments) {
					$parameters = 'parameters_' . $step->frame->name;
					$text .= "    static_assert(sizeof(scpp_ir::control*) == sizeof(int64_t) && alignof(scpp_ir::control*) <= alignof(int64_t));\n";
					if (in_array('string', $step->contract->capture_types, true)) {
						$this->module_headers['type_traits'] = "#include <type_traits>\n";
						$text_type = lowered_slot_layout::TEXT_TYPE;
						$text .= "    static_assert(sizeof($text_type) == " . lowered_slot_layout::TEXT_STRIDE . " && alignof($text_type) == " . lowered_slot_layout::TEXT_ALIGNMENT . ");\n"
							. "    static_assert(std::is_nothrow_move_constructible_v<$text_type>);\n";
					}
					$text .= "    auto* $parameters = new unsigned char[{$step->contract->capture_words} * sizeof(int64_t)];\n";
					foreach ($step->arguments as $i => $argument) {
						$offset = $step->contract->capture_offsets[$i];
						$slot = "$parameters + $offset * sizeof(int64_t)";
						$construction = match ($step->contract->capture_types[$i]) {
							'i64', 'i8', 'u8', 'i16', 'u16', 'i32', 'u32' => self::result_type($step->contract->capture_types[$i]) . '(' . $this->value($argument) . ')',
							'f64' => 'double(__builtin_bit_cast(double, static_cast<int64_t>(' . $this->value($argument) . ')))',
							'string' => "scpp::string(static_cast<scpp::string&&>($argument->name))",
							default => "scpp_ir::control*(scpp_ir::take($argument->name))",
						};
						$text .= "    new ($slot) $construction;\n";
					}
					$text .= "    {$step->frame->name}.open(cursor_close_{$step->contract->name}, $parameters);\n";
					continue;
				}
				if ($step->contract->capture_type === 'i64') {
					$text .= "    {$step->frame->name}.open(cursor_close_{$step->contract->name}, nullptr, " . $this->value($step->capture) . ");\n";
					continue;
				}
				$acquire = $step->capture === null ? 'nullptr' : ($step->contract->capture_type === 'vector' ? "new scpp_ir::generator_vector({$step->capture->name})" : "scpp_ir::take({$step->capture->name})");
				if ($step->contract->record_collection !== null) {
					$type = self::cursor_collection_storage($step->contract->record_collection);
					$acquire = "new $type(static_cast<$type&&>({$step->capture->name}))";
				}
				if (in_array($step->contract->capture_type, ['hash', 'mixed', 'dynamic'], true)) $acquire = "new scpp_ir::generator_{$step->contract->capture_type}({$step->capture->name})";
				if ($step->contract->capture_type === 'string') $acquire = "new scpp::string({$step->capture->name})";
				$open = $step->contract->owner_capture() === null ? 'open' : 'open_owner';
				$text .= "    {$step->frame->name}.$open(cursor_close_{$step->contract->name}, $acquire);\n";
				continue;
			}
			if ($step instanceof lowered_callback_view) {
				$name = $step->frame->name;
				$arg_names = array_map(fn($v) => $this->value($v), $step->closure->captures);
				$text .= "    auto call_$name = [&]() { fn_{$step->closure->entry->name}(" . implode(', ', $arg_names) . "); };\n"
					. "    callback_view $name {&call_$name, [](const void* env) { (*static_cast<const decltype(call_$name)*>(env))(); }};\n";
				continue;
			}
			if ($step instanceof lowered_view_invoke) {
				$name = $step->view->name;
				$text .= "    $name.invoke($name.context);\n";
				continue;
			}
			if ($step instanceof lowered_interface_lookup) {
				$sig = $step->contract;
				$type = $sig->static_method ? str_replace(' fn_' . $sig->name . '(', ' (*)(', self::signature($sig))
					: self::signature_result($sig) . '(*)(' . self::method_parameters($sig, false) . 'void*)';
				$text .= "    auto {$step->result->name} = reinterpret_cast<$type>(*scpp_ir::lookup({$step->owner->name}, &slot_$sig->name));\n";
				continue;
			}
			if ($step instanceof lowered_object_access) {
				$this->uses_owners = true;
				$target = $step->target === null ? 'nullptr' : '&type_' . $step->target;
				$args = "{$step->owner->name}, $target";
				$text .= $step->test_result === null ? "    scpp_ir::check_type($args);\n" : "    {$step->test_result->name} = scpp_ir::is_type($args);\n";
				continue;
			}
			if ($step instanceof lowered_method_binding) {
				$signature = $step->target;
				$text .= "    {$step->slot->name} = " . self::method_thunk($signature) . ";\n";
				continue;
			}
			if ($step instanceof lowered_empty_field) {
				$text .= "    {$step->field->name} = nullptr;\n";
				continue;
			}
			if ($step instanceof lowered_field_exception) {
				$this->uses_errors = true;
				$type = $step->layout->name;
				$drop = '';
				if (in_array('shared', $step->layout->fields, true)) {
					$this->uses_owners = true;
					$drop = ", destroy_$type";
				}
				$text .= "    {$step->out->name} = scpp_ir::make_record_error<$type$drop>({$step->message->name}, {$step->file->name}, {$this->exception_line($step->line)}, {$step->ancestry->name}, \"$type\");\n";
				continue;
			}
			if ($step instanceof lowered_exception_fields) {
				$this->uses_errors = true;
				$text .= "    [[maybe_unused]] auto& {$step->result->name} = *static_cast<{$step->result->type}*>(scpp_ir::exception_fields({$step->exception->name}, \"{$step->result->type}\"));\n";
				continue;
			}
			if ($step instanceof lowered_owner_constructed) {
				if ($step->owner->exact_owner) continue;
				$type = $step->drop->record;
				if ($step->owner->type === 'shared') {
					$tables = $this->owner_tables($step->allocated_type);
					$text .= "    {$step->owner->name}->ops = &scpp_ir::record_ops<$tables, destroy_completed_$type>.life;\n";
				} else $text .= "    static_cast<scpp_ir::allocation*>({$step->owner->name})->destroy_fields = destroy_completed_$type;\n";
				continue;
			}
			if ($step instanceof lowered_owner_require) {
				if ($plan = $step->owner->exact_owner) {
					$read = $plan->direct ? "scpp_ir::exact::require({$step->owner->name})"
						: "scpp_ir::exact::require({$step->owner->name}, scpp_ir::exact::offset<{$plan->layout->name}>)";
					$text .= $step->result === null ? "    (void)$read;\n"
						: "    [[maybe_unused]] auto& {$step->result->name} = *static_cast<{$step->result->type}*>($read);\n";
					continue;
				}
				$this->requirements->need('general-ownership', 'C++ owner access');
				if ($step->callable) $this->uses_callable_check = true;
				$this->uses_owners = true;
				$text .= $step->result === null ? "    (void)scpp_ir::require({$step->owner->name});\n" : "    [[maybe_unused]] auto& {$step->result->name} = *static_cast<{$step->result->type}*>(scpp_ir::" . ($step->callable ? 'require_callable' : 'require') . "({$step->owner->name}));\n";
				continue;
			}
			if ($step instanceof lowered_owner_write) {
				$this->uses_owners = true;
				$exact = $step->slot->exact_owner !== null;
				if ($exact) $this->uses_exact_owners = true;
				else $this->requirements->need('general-ownership', 'C++ owner write');
				$ns = $exact ? 'scpp_ir::exact' : 'scpp_ir';
				$rhs = match ($step->op) {
					owner_opcode::empty => 'nullptr',
					owner_opcode::allocate => $this->allocate_owner($step),
					owner_opcode::take => "{$ns}::take({$step->source->name})",
					owner_opcode::retain => "{$ns}::retain_{$step->slot->type}({$step->source->name})",
					owner_opcode::observe => "{$ns}::retain_weak({$step->source->name})",
					owner_opcode::lock => "{$ns}::lock({$step->source->name})",
				};
				if (!$exact && $step->allocated_type !== null && !$step->dynamic_record())
					$rhs = "scpp_ir::identify($rhs, " . $this->owner_tables($step->allocated_type) . ')';
				$header = $exact ? ($step->slot->exact_owner->direct ? 'void' : 'scpp_ir::exact::header') : 'scpp_ir::control';
				$release = $exact ? self::exact_release($step->slot) : "scpp_ir::drop_{$step->slot->type}";
				$text .= $step->initialize ? "    $header* {$step->slot->name} = $rhs;\n"
					: "    {$ns}::replace({$step->slot->name}, $rhs, $release);\n";
				continue;
			}
			if ($step instanceof lowered_nullable_string_write) {
				$dst = $step->destination->name;
				$src = $step->source;
				$text .= match ($step->op) {
					nullable_string_write::clear => "    $dst.reset();\n",
					nullable_string_write::wrap => "    $dst = scpp::nullable_string($src->name);\n",
					nullable_string_write::assign => "    $dst = $src->name;\n",
				};
				continue;
			}
			if ($step instanceof lowered_layout_query) {
				$layout = $step->layout->name;
				$field = $step->field === null ? null : $this->projected_field($layout, $step->field);
				if ($step->query === layout_query::offset) $this->module_headers['cstddef'] = "#include <cstddef>\n";
				$expression = match ($step->query) {
					layout_query::size => "sizeof($layout)",
					layout_query::alignment => "alignof($layout)",
					layout_query::offset => "offsetof($layout, $field)",
					layout_query::field_size => "sizeof($layout::$field)",
				};
				$text .= "    {$step->result->name} = static_cast<int64_t>($expression);\n";
				continue;
			}
			if ($step instanceof lowered_json_record_decode) {
				$this->json_record_bridge($step);
				$args = array_map(fn(scalar_place $place): string => '&' . $this->value($place),
					[$step->input, $step->payload, $step->present, $step->error]);
				foreach ($step->factories as $layout => $factory) {
					$args[] = "+[](void* input) { return fn_{$factory->name}(*static_cast<$layout*>(input)); }";
				}
				$text .= '    ' . $step->symbol() . '(' . implode(', ', $args) . ");\n";
				continue;
			}
			if ($step instanceof lowered_runtime_call) {
				$this->requirements->need("native:$step->operation", 'runtime call');
				if ($step->access === native_access::output_slot && $step->adapter === null) {
					$text .= $this->output_slot_call($step);
					continue;
				}
				if ($step->abi !== null) {
					$text .= $this->native_abi($step);
					continue;
				}
				foreach ($step->adapter?->headers ?? [] as $header) $this->module_headers[$header] = $this->header($header);
				$this->module_headers[$step->header] = $this->header($step->header);
				$declaration = $step->access === native_access::construct || ($step->result?->type === 'string' && !isset($this->string_results[$step->result->name]))
					? 'scpp::' . $step->result->type . ' ' : '';
				$arguments = [];
				foreach ($step->arguments as $arg) {
					$value = $this->value($arg->value);
					if (str_ends_with($arg->kind, '_word_callback') || (in_array($arg->kind, ['word_string_callback', 'word_callback'], true) && $arg->captures)) {
						$input = str_ends_with($arg->kind, '_word_callback') ? 'scpp::' . substr($arg->kind, 0, -14) : 'int64_t';
						$actuals = ['item', ...array_map($this->value(...), $arg->captures)];
						$arguments[] = "[&]($input item) { return ($value)(" . implode(', ', $actuals) . "); }";
						continue;
					}
					if ($arg->kind === 'byte_predicate') {
						$this->module_headers['byte_predicate'] = file_get_contents(__DIR__ . '/../native/byte_predicate.hpp');
						$arguments[] = "scpp_ir::byte_predicate($value).get()";
						continue;
					}
					if (str_starts_with($arg->kind, 'table_')) {
						$this->uses_callback_tables = true;
						$row = 'scpp::' . substr($arg->kind, 6);
						$table = $arg->captures[0]->name;
						$arguments[] = "scpp_ir::callback_table<$row>($table, $value)";
						continue;
					}
					if (str_starts_with($arg->kind, 'callback_')) {
						$actuals = ['row', ...array_map($this->value(...), $arg->captures)];
						$row = str_starts_with($arg->kind, 'callback_box_') ? substr($arg->kind, 13) : substr($arg->kind, 9);
						$arguments[] = '[&](scpp::' . $row . " row) { return ($value)(" . implode(', ', $actuals) . "); }";
						continue;
					}
					$arguments[] = match ($arg->kind) {
						'sequence' => "static_cast<const scpp_ir::buffer_header*>(&($value))",
						'bool' => "static_cast<bool>($value)",
						'nullable_int64' => "($value.f_present ? scpp::nullable_int64({$value}.f_payload) : scpp::nullable_int64{})",
						'nullable_bool_t' => "($value.f_present ? scpp::nullable_bool_t(bool({$value}.f_payload)) : scpp::nullable_bool_t{})",
						'nullable_float64' => "($value.f_present ? scpp::nullable_float64(__builtin_bit_cast(double, {$value}.f_payload)) : scpp::nullable_float64{})",
						'float64_bits' => "__builtin_bit_cast(double, static_cast<int64_t>($value))",
						'null' => 'nullptr',
						'exact_int' => "static_cast<int64_t>($value)",
						default => $value,
					};
				}
				$shared_adapter = $step->adapter?->shared_symbol;
				if ($shared_adapter !== null) $this->shared_adapters[$shared_adapter] ??= "static constexpr auto $shared_adapter = {$step->adapter->lambda};\n";
				$call = Native_Expression::render($step, $arguments, $shared_adapter);
				if ($step->in_slot) {
					$text .= "    ::new (static_cast<void*>({$step->result->name})) scpp::{$step->result->type}($call);\n";
					continue;
				}
				if ($step->access === native_access::borrow) {
					$text .= "    [[maybe_unused]] auto& {$step->result->name} = *$call;\n";
					continue;
				}
				if (in_array($step->result?->type, ['ir_false_int64', 'ir_nullable_int64', 'ir_nullable_bool_t'], true)) {
					$text .= "    { const auto selected = $call; {$step->result->name} = {selected.has_value(), selected.has_value() ? selected.value() : 0}; }\n";
				} elseif ($step->result?->type === 'ir_segment_range') {
					$text .= "    { const auto range = $call; {$step->result->name} = {range.offset, range.length}; }\n";
				} else $text .= '    ' . ($step->result === null ? '' : $declaration . $step->result->name . ' = ') . "$call;\n";
				continue;
			}
			if ($step instanceof lowered_literal_comparison) {
				$text .= $this->literal_comparison($step);
				continue;
			}
			if ($step instanceof lowered_string_init) {
				$this->uses_string_storage = true;
				$rhs = 'scpp::string{' . self::literal($step->bytes) . ', ' . strlen($step->bytes) . '}';
				$text .= "    scpp::string {$step->place->name} = $rhs;\n";
				continue;
			}
			if ($step instanceof lowered_source_path) {
				$this->requirements->need('source-path', 'C++ executable-relative path');
				$this->requirements->need('header:scpp/string/type.hpp', 'C++ executable-relative path');
				$this->module_headers['source_path'] = Cpp_String_Literals::SOURCE_PATH_HEADER;
				$suffix = self::literal($step->path);
				$text .= "    scpp::string {$step->place->name} = scpp::php::source_path(SCPP_SOURCE_ROOT_FROM_EXE \"/\" $suffix);\n";
				continue;
			}
			if ($step instanceof lowered_string_format) {
				$this->requirements->need('string-format', 'C++ string formatting');
				$this->uses_string_library = true;
				$text .= "    scpp::string {$step->place->name} = scpp::str::format_{$step->formatter}(" . $this->value($step->value) . ");\n";
				continue;
			}
			if ($step instanceof lowered_string_result) {
				$this->string_results[$step->place->name] = true;
				$this->uses_string_storage = true;
				$text .= "    scpp::string {$step->place->name};\n";
				continue;
			}
			if ($step instanceof lowered_string_bytes) {
				$this->uses_string_storage = true;
				$dest = $step->destination->name;
				[$data, $length] = $this->byte_span($step->right);
				if ($step->left === null) $text .= "    scpp::detail::append_literal($dest, $data, $length);\n";
				else {
					[$prefix, $size] = $this->byte_span($step->left);
					$text .= "    scpp::string $dest = scpp::detail::join_bytes($prefix, $size, $data, $length);\n";
				}
				continue;
			}
			if ($step instanceof lowered_string_transfer) {
				$this->uses_string_storage = true;
				$dest = $step->destination->name;
				$src = $step->source->name;
				if ($step->op === string_transfer::replace && $dest === $src) continue;
				$text .= match ($step->op) {
					string_transfer::copy => "    scpp::string $dest = $src;\n",
					string_transfer::move => "    $dest = static_cast<scpp::string&&>($src);\n",
					string_transfer::replace => "    $dest = $src;\n",
					string_transfer::append => "    $dest.append($src);\n",
				};
				continue;
			}
			if ($step instanceof lowered_string_echo) {
				$text .= $this->output('text-output', "    scpp::echo_string({$step->place->name});\n");
				continue;
			}
			if ($step instanceof lowered_cleanup_local) {
				if ($step->destructor instanceof lowered_descriptor_drop && $step->activate_result) {
					$type = $step->receiver->type;
					$text .= "    auto& $step->name = *reinterpret_cast<$type*>(storage_$step->name);\n";
					$text .= $step->destructor->private_range
						? "    scpp_generic::range_scratch guard_$step->name{&{$type}::scpp_range.range, reinterpret_cast<unsigned char*>(storage_$step->name)};\n"
						: "    scpp_generic::live guard_$step->name{&g_element_$type, storage_$step->name};\n";
					continue;
				}
				if ($step->destructor instanceof lowered_descriptor_drop) {
					$address = $step->receiver->aggregate ? "const_cast<void*>(static_cast<const void*>($step->name))" : $step->name;
					$text .= ($range = $step->destructor->private_range)
						? "    scpp_generic::range_scratch guard_$step->name{{$range}, reinterpret_cast<unsigned char*>($address)};\n"
						: "    scpp_generic::live guard_$step->name{{$step->destructor->descriptor}, $address};\n";
					continue;
				}
				if ($step->activate_result) {
					$kind = $step->receiver->type;
					$type = lowered_element_layout::native_profile($kind) ? self::result_type($kind) : generic_collection_layout::from($kind)->cpp();
					if ($slot = $step->receiver->buffer) {
						$kind = 'compact_' . $slot;
						$type = self::owner_type($slot, $step->receiver->sparse);
					}
					$text .= "    [[maybe_unused]] auto& $step->name = *reinterpret_cast<$type*>(storage_$step->name);\n"
						. "    scpp_generic::live result_$step->name{&g_$kind, storage_$step->name};\n";
					continue;
				}
				if ($step->destructor instanceof native_destructor) continue;
				if ($step->destructor instanceof inline_member_reset) {
					$name = $step->name;
					if ($step->destructor === inline_member_reset::slot) $name .= '_slot';
					$release = self::reset_member($step->destructor, '*receiver');
					$text .= "    struct reset_$name { decltype(&$name) receiver; ~reset_$name() noexcept { if (receiver) $release; } } guard_{$step->name}{&$name};\n";
					continue;
				}
				if ($step->present !== null) {
					$text .= $this->optional_record_guard($step);
					continue;
				}
				if ($step->destructor === builtin_drop::file_invocation || $step->destructor === builtin_drop::file_attempt) {
					$text .= "    scpp_ir::file_guard guard_$step->name{{$step->name}, scpp_ir::{$step->destructor->value}};\n";
					continue;
				}
				if ($step->destructor === builtin_drop::construction) {
					$text .= "    scpp_ir::begin_construction($step->name);\n    scpp_ir::scope_drop construction_$step->name{{$step->name}, scpp_ir::end_construction};\n";
					continue;
				}
				if ($step->destructor === builtin_drop::job_batch) {
					$text .= "    struct guard_$step->name { scpp_job_batch* p; ~guard_$step->name() { scpp_job_batch_drop(p); } } drop_$step->name{{$step->name}};\n";
					continue;
				}
				if ($step->destructor instanceof lowered_cursor_contract) {
					$text .= "    struct guard_$step->name { cursor_frame& frame; ~guard_$step->name() { frame.reset(); } } close_$step->name{{$step->name}};\n";
					continue;
				}
				if ($step->destructor instanceof builtin_drop) {
					// Ordinary native values have automatic storage duration. Only raw owners need a guard.
					if (!$step->destructor->is_owner()) continue;
					if ($step->receiver->exact_owner) {
						$release = self::exact_release($step->receiver);
						$text .= "    scpp_ir::exact::guard guard_$step->name{{$step->name}, $release};\n";
						continue;
					}
					$text .= "    scpp_ir::scope_drop guard_$step->name{{$step->name}, scpp_ir::drop_{$step->destructor->value}};\n";
					continue;
				}
				$guard = ($step->finish_members ? 'finish_' : 'cleanup_') . $step->destructor->record;
				$text .= $step->destructor->needs_receiver() ? "    $guard guard_$step->name{&$step->name};\n" : "    $guard guard_$step->name{};\n";
				continue;
			}
			if ($step instanceof lowered_record_reset) {
				$cleanup = $step->cleanup;
				$drop = $cleanup->destructor instanceof inline_member_reset
					? self::reset_member($cleanup->destructor, $cleanup->name) . ';'
					: self::optional_record_drop($cleanup->destructor, $cleanup->present->name, '&' . $cleanup->name, $cleanup->clear_presence);
				$text .= "    $drop\n";
				continue;
			}
			if ($step instanceof lowered_output) {
				$text .= $this->output('text-output', '    scpp::echo_bytes(' . self::literal($step->bytes) . ', ' . strlen($step->bytes) . ");\n");
				continue;
			}
			if ($step instanceof lowered_throw) {
				if ($this->literal_failure !== null) {
					$text .= "    {$this->literal_failure}(" . self::literal($step->message) . ', ' . strlen($step->message)
						. ", {$this->exception_line($step->line)}, " . self::literal($step->file) . ");\n";
					continue;
				}
				$this->throws = true;
				$text .= '    scpp::throw_exception(scpp::make_exception(scpp::string{' . self::literal($step->message) . ', ' . strlen($step->message)
					. "}, {$this->exception_line($step->line)}, " . self::literal($step->file) . "));\n";
				continue;
			}
			if ($step instanceof structured_region) {
				$text .= $this->steps($step->steps);
				continue;
			}
			if ($step instanceof structured_logical) {
				$text .= $this->steps($step->left) . $this->steps([$step->rhs]) . $this->steps($step->right);
				continue;
			}
			if ($step instanceof structured_if) {
				$b = $step->test;
				if ($this->task_output !== null && $b instanceof structured_logical) {
					// Awaited operands must suspend the enclosing coroutine.
					$text .= $this->steps([$b, $b->yes]) . $this->steps($step->body) . $this->steps([$b->no]);
					continue;
				}
				$text .= '    if (' . ($b instanceof structured_logical ? $this->logical($b) : $this->comparison($b)) . ") {\n";
				$text .= preg_replace('/^(.+)/m', '    $1', $this->steps($step->body, true)) . "    }\n";
				continue;
			}
			if ($step instanceof structured_for) {
				$i = $step->index->name;
				$text .= "    for ($i = " . self::operand($step->initial) . "; $i < " . self::operand($step->limit) . "; ++$i) {\n";
				$indent = $step->needs_update_label ? '        ' : '    ';
				if ($step->needs_update_label) $text .= "        {\n";
				$text .= preg_replace('/^(.+)/m', $indent . '$1', $this->steps($step->body, true));
				if ($step->needs_update_label) $text .= "        }\n    {$step->update->name}: ;\n";
				$text .= "    }\n";
				continue;
			}
			if ($step instanceof structured_continue) {
				$text .= $step->nearest ? "    continue;\n" : "    goto {$step->update->name};\n";
				continue;
			}
			if ($step instanceof lowered_scope || $step instanceof lowered_region) {
				$text .= $step instanceof lowered_region ? "    {\n" : "    }\n";
				continue;
			}
			if ($step instanceof lowered_label) {
				$text .= "[[maybe_unused]] $step->name: ;\n";
				continue;
			}
			if ($step instanceof lowered_jump) {
				$text .= "    goto {$step->target->name};\n";
				continue;
			}
			if ($step instanceof lowered_branch) {
				$text .= '    if (' . $this->comparison($step)
					. ") goto {$step->yes->name}; else goto {$step->no->name};\n";
				continue;
			}
			if ($step instanceof lowered_exit) {
				$text .= $this->exit_code($step->kind, $step->value);
				continue;
			}
			if ($step instanceof lowered_record_begin) {
				$text .= isset($this->native_models->authored[$step->slot->type]) ? $this->model_slot($step->slot)
					: "    {$step->slot->type} {$step->slot->name}{};\n";
				continue;
			}
			if ($step instanceof lowered_union_init) {
				$this->module_headers['new'] = "#include <new>\n";
				$payload = $step->slot->name . ".scpp_union_payload";
				$text .= "    ::new (static_cast<void*>(&$payload)) decltype($payload){};\n"
					. "    {$step->slot->name}.scpp_union_active = 0;\n";
				continue;
			}
			if ($step instanceof lowered_field_lifetime) {
				if ($step->standalone) {
					$type = $step->slot->type;
					$header = lowered_layout::NATIVE_FIELDS[$type];
					$this->module_headers[$header] = $this->header($header);
					$source = $step->source === null ? '' : $this->value($step->source);
					if ($step->operation === field_lifetime::move_new) $source = "static_cast<scpp::$type&&>($source)";
					$text .= "    scpp::$type {$step->slot->name} = scpp::$type($source);\n";
				} elseif ($step->operation !== field_lifetime::reserve) {
					$source = $step->source === null ? '' : $this->value($step->source);
					$text .= "    {$step->slot->name}_slot.{$step->operation->name}($source);\n";
				}
				continue;
			}
			if ($step instanceof lowered_member_init) continue;
			if ($step instanceof lowered_projection) {
				// Cleanup and record construction can use the enclosing object directly.
				if ($step->activate) {
					$this->module_headers['new'] = "#include <new>\n";
					$member = $step->base->name . "." . $this->projected_field($step->layout->name, $step->field);
					$text .= "    ::new (static_cast<void*>(&$member)) decltype($member){};\n";
				}
				if (field_lifetime::guarded($step->result->type)) {
					$field = $this->projected_field($step->layout->name, $step->field);
					$text .= "    auto& {$step->result->name}_slot = {$step->base->name}.$field;\n"
						. "    [[maybe_unused]] auto& {$step->result->name} = {$step->result->name}_slot.value;\n";
					continue;
				}
				$text .= "    [[maybe_unused]] auto& {$step->result->name} = {$step->base->name}." . $this->projected_field($step->layout->name, $step->field) . ";\n";
				continue;
			}
			if ($step instanceof lowered_structural_export) {
				if ($step->uses_owners()) $this->uses_owners = true;
				$symbol = $step->symbol();
				$this->uses_sequences = $this->uses_pack = $this->uses_string_storage = true;
				$this->module_headers[$step->header] = $this->header($step->header);
				$this->module_headers['scpp/encoder.hpp'] = $this->header('scpp/encoder.hpp');
				$this->dump_visitors[$symbol] ??= "namespace {$symbol}_abi {\n"
					. Native_Structural_Export::visitors($step, $this->projected_field(...)) . "}\n";
				$source = $this->value($step->source);
				$text .= "    {$step->destination->name} = {$step->encoder}(&$source, {$symbol}_abi::visit_root);\n";
				continue;
			}
			if ($step instanceof lowered_dump) {
				$text .= $this->structural_dump($step);
				continue;
			}
			if ($step instanceof lowered_position_index) {
				$this->module_headers['scpp/position_index.hpp'] = $this->header('scpp/position_index.hpp');
				if ($step->ids->buffer === null && $step->key === 'int64') $this->uses_pack = true;
				$init = Native_Expression::position_index($step, $step->ids->name, $this->value($step->strategy),
					$step->budget === null ? 'INT64_C(67108864)' : $this->value($step->budget));
				$text .= "    auto {$step->result->name} = $init;\n";
				continue;
			}
			if ($step instanceof lowered_position_lookup) {
				$key = $this->value($step->key);
				$key_type = $step->key_type . '_t';
				$text .= "    { const auto selected = {$step->index->name}.find(static_cast<$key_type>($key)); "
					. "{$step->result->name} = {selected.has_value(), selected.has_value() ? selected.value() : 0}; }\n";
				continue;
			}
			if ($step instanceof scalar_store) {
				$value = $this->value($step->value);
				if (str_starts_with($step->place->type, 'ref_')) $value = '&' . $value;
				if ($step->place->type === 'f64') $value = "__builtin_bit_cast(double, static_cast<int64_t>($value))";
				if ($value === $step->place->name) continue;
				$text .= "    {$step->place->name} = $value;\n";
				continue;
			}
			if ($step instanceof scalar_load) {
				if (str_starts_with($step->place->type, 'ref_')) {
					$text .= "    [[maybe_unused]] auto& $step->result = *{$step->place->name};\n";
					continue;
				}
				if ($step->place->type === 'f64') {
					$text .= "    [[maybe_unused]] const int64_t $step->result = __builtin_bit_cast(int64_t, {$step->place->name});\n";
					continue;
				}
				if ($step->place->type === 'i64' && $this->uses->fold($step->result, $steps[$position + 1] ?? null)) {
					$this->expressions[$step->result] = $step->place->name;
					continue;
				}
				$read_type = in_array($step->place->type, lowered_layout::NARROW_WORDS, true) ? 'int64_t' : self::result_type($step->place->type);
				$text .= "    [[maybe_unused]] const $read_type $step->result = {$step->place->name};\n";
				continue;
			}
			$args = array_map($this->value(...), $step->arguments);
			if ($step->callee?->shared !== null) {
				$text .= Cpp_Generics::call($step, $args);
				continue;
			}
			if (in_array($step->op, [scalar_opcode::file_enter, scalar_opcode::file_try, scalar_opcode::file_finish], true)) {
				$this->module_headers['file_once'] = file_get_contents(__DIR__ . '/../native/file_once.hpp');
				$assign = $step->result === '' ? '' : "const int64_t $step->result = ";
				$text .= "    {$assign}scpp_ir::{$step->op->name}(" . implode(', ', $args) . ");\n";
				continue;
			}
			foreach ($step->callee?->parameter_types ?? [] as $i => $type) {
				if ($step->callee->inputs[$i] === 'snapshot' && self::collection_value_parameter($type, $step->callee->async))
					$args[$i] = 'static_cast<' . self::result_type($type) . "&&>($args[$i])";
			}
			if ($step->callee?->task_slot) array_unshift($args, $step->result);
			if (in_array($step->op, [scalar_opcode::segment_string_key, scalar_opcode::segment_next, scalar_opcode::segment_key, scalar_opcode::segment_value, scalar_opcode::worker_limit, scalar_opcode::segment_size, scalar_opcode::segment_read, scalar_opcode::segment_write], true)) $this->uses_parallel = true;
			if ($step->op->is_error_operation()) {
				$text .= $this->error_instruction($step, $args);
				continue;
			}
			if ($step->op->is_boxed()) {
				$text .= $this->box_instruction($step, $args);
				continue;
			}
			if ($step->op === scalar_opcode::union_require) {
				$this->module_headers['stdexcept'] = "#include <stdexcept>\n";
				$text .= "    if ($args[0] != $args[1]) throw std::domain_error(\"inactive_union_member\");\n";
				continue;
			}
			if ($step->op === scalar_opcode::coalesce_checked) {
				$this->module_headers['stdexcept'] = "#include <stdexcept>\n";
				$text .= "    if (!$args[0]) throw std::domain_error(\"coalesce_selected_branch_has_no_usable_value_domain\");\n    [[maybe_unused]] const int64_t $step->result = $args[1];\n";
				continue;
			}
			if ($step->op === scalar_opcode::carrier_checked) {
				$this->uses_carriers = true;
				$text .= "    [[maybe_unused]] const int64_t $step->result = $args[0] ? $args[1] : scpp::nullable_int64{}.value();\n";
				continue;
			}
			if ($step->op === scalar_opcode::collection_assign) {
				$kind = $step->arguments[0]->type;
				$rhs = (type_registry::NATIVE_STORAGE[$kind]['fallible_copy'] ?? false) ? "scpp::$kind($args[1])" : $args[1];
				if ($args[0] !== $args[1]) $text .= "    $args[0] = $rhs;\n";
				continue;
			}
			if ($step->op === scalar_opcode::collection_move_replace) {
				$kind = $step->arguments[0]->type;
				if (isset($this->record_tables[$kind]) || in_array($kind, [...lowered_layout::APPLICATION_HASH_MEMBERS, 'hash_record', 'hash_record_string'], true)) {
					$text .= "    $args[0].move_replace($args[1]);\n";
				} else {
					$type = self::result_type($kind);
					$text .= "    $args[0] = static_cast<$type&&>($args[1]);\n";
				}
				continue;
			}
			if ($step->op === scalar_opcode::view_find || $step->op === scalar_opcode::view_matches) {
				$method = $step->op === scalar_opcode::view_find ? 'find' : 'matches';
				$text .= "    const int64_t $step->result = $args[0].$method($args[1], $args[2]);\n";
				continue;
			}
			if ($step->op === scalar_opcode::view_slice) {
				$text .= "    const auto $step->result = $args[0].slice($args[1], $args[2]);\n";
				continue;
			}
			if ($step->op === scalar_opcode::byte_push || $step->op === scalar_opcode::byte_append) {
				$method = $step->op === scalar_opcode::byte_push ? 'push' : 'append';
				$text .= "    $args[0].$method(" . implode(', ', array_slice($args, 1)) . ");\n";
				continue;
			}
			if ($step->op === scalar_opcode::append_bytes) {
				$text .= $this->append_bytes($step->arguments[0], $args[1]);
				continue;
			}
			if ($step->op === scalar_opcode::view_string) {
				$this->uses_string_storage = true;
				$text .= "    $args[1] = scpp::string($args[0].data(), $args[0].size());\n";
				continue;
			}
			if ($step->op === scalar_opcode::byte_view || $step->op === scalar_opcode::buffer_view) {
				$this->module_headers['scpp/str/checked_byte_view.hpp'] = $this->header('scpp/str/checked_byte_view.hpp');
				if ($step->op === scalar_opcode::buffer_view) {
					$text .= "    const auto $step->result = [&]() {\n" . $this->byte_header($step->arguments[0], true)
						. "        return scpp::detail::checked_byte_view::initialized(bytes.data, bytes.live);\n    }();\n";
				} else $text .= "    const auto $step->result = $args[0].checked_bytes();\n";
				continue;
			}
			if (in_array($step->op, [scalar_opcode::sequence_size, scalar_opcode::sequence_capacity], true)) {
				if ($step->arguments[0]->type === 'sequence') $this->uses_sequences = true;
				$method = $step->op === scalar_opcode::sequence_size ? 'size' : 'capacity';
				$text .= "    [[maybe_unused]] const int64_t $step->result = $args[0].$method();\n";
				continue;
			}
			if ($step->op === scalar_opcode::sequence_has) {
				$text .= "    [[maybe_unused]] const int64_t $step->result = static_cast<uint64_t>($args[1]) < static_cast<uint64_t>($args[0].size());\n";
				continue;
			}
			if ($step->op === scalar_opcode::sequence_remove) {
				$this->uses_sequences = true;
				$text .= "    [[maybe_unused]] const int64_t $step->result = $args[1] >= 0 && $args[0].remove(static_cast<uint64_t>($args[1]));\n";
				continue;
			}
			if ($step->op->is_hash()) {
				$text .= $this->hash_instruction($step, $args);
				continue;
			}
			if ($step->op === scalar_opcode::bytes_index) {
				$this->uses_fixed = true;
				$text .= "    [[maybe_unused]] auto* $step->result = $args[0] + scpp::fixed_array_index($args[1], $args[2]) * $args[3];\n";
				continue;
			}
			if (in_array($step->op, [scalar_opcode::vector_read_string, scalar_opcode::vector_init, scalar_opcode::vector_copy, scalar_opcode::vector_pack, scalar_opcode::vector_append, scalar_opcode::vector_size, scalar_opcode::vector_at, scalar_opcode::vector_set, scalar_opcode::vector_next, scalar_opcode::pack, scalar_opcode::pack_copy, scalar_opcode::pack_at, scalar_opcode::pack_set, scalar_opcode::pack_size], true)) {
				$this->uses_pack = true;
				$text .= self::pack_instruction($step, $args);
				continue;
			}
			if ($step->callee?->exported_string_result()) {
				array_unshift($args, "storage_$step->result");
				$text .= $this->string_slot_call($step->result, 'fn_' . $step->callee->name, $args, false);
				continue;
			}
			if ($step->callee?->exported_assignment() || ($step->callee?->record_result && !$step->callee->async)) {
				array_unshift($args, $step->result);
				if ($step->indirect?->type === 'method' && !$step->callee->static_method) $args[array_key_last($args)] = '&' . end($args);
				$target = $step->indirect?->name ?? 'fn_' . $step->callee->name;
				$text .= "    $target(" . implode(', ', $args) . ");\n";
				continue;
			}
			if ($step->indirect?->type === 'method' && !$step->callee->static_method) $args[array_key_last($args)] = '&' . end($args);
			if ($step->op === scalar_opcode::string_compare) $this->uses_string_library = true;
			$rhs = match ($step->op) {
				scalar_opcode::exit_check => $this->checked_exit($args[0]),
				scalar_opcode::bytes_contains => "(__builtin_memchr($args[0], static_cast<int>($args[1]), $args[2]) != nullptr)",
				scalar_opcode::byte_load => "*$args[0]",
				scalar_opcode::byte_store => "*$args[0] = static_cast<unsigned char>($args[1])",
				scalar_opcode::bytes_copy => "__builtin_memmove($args[0], $args[1], $args[2])",
				scalar_opcode::bytes_zero => "__builtin_memset($args[0], 0, $args[1])",
				scalar_opcode::each_bound => "scpp_each_bound($args[0])",
				scalar_opcode::worker_limit => "scpp_worker_limit($args[0])",
				scalar_opcode::segment_string_key => "scpp_segment_string_key(&$args[0], $args[1], $args[2])",
				scalar_opcode::segment_next => "scpp_segment_next($args[0], &$args[1])",
				scalar_opcode::segment_key, scalar_opcode::segment_value => "scpp_{$step->op->name}($args[0], $args[1])",
				scalar_opcode::segment_size => "scpp_segment_count($args[0])",
				scalar_opcode::segment_read => "scpp_segment_read($args[0], $args[1])",
				scalar_opcode::segment_write => "scpp_segment_write($args[0], $args[1], $args[2])",
				scalar_opcode::view_at => "$args[0].read($args[1])",
				scalar_opcode::string_at => "$args[0].byte_at($args[1])",
				scalar_opcode::string_set => "$args[0].set_byte($args[1], $args[2])",
				scalar_opcode::float_to_integer, scalar_opcode::truncate_integer, scalar_opcode::shift_left, scalar_opcode::shift_right
					=> $this->width_operation($step, $args[0], $args[3] ?? null),
				scalar_opcode::checked_integer => $this->checked_word($args[0], $step->arguments[1], (bool)$step->arguments[2]),
				scalar_opcode::echo_int => $this->output('integer-output', "scpp::echo_int($args[0])"),
				scalar_opcode::echo_php_bool => $this->output('php-bool-output', "scpp::echo_php_bool($args[0])"),
				scalar_opcode::owner_same => "($args[0] == $args[1])",
				scalar_opcode::owner_present => "($args[0] != nullptr)",
				scalar_opcode::view_size, scalar_opcode::string_size => "$args[0].size()",
				scalar_opcode::string_compare => "scpp::str::compare_bytes($args[0], $args[1], false)",
				scalar_opcode::integer_to_float => "__builtin_bit_cast(int64_t, static_cast<double>($args[0]))",
				scalar_opcode::is_zero => "($args[0] == 0)",
				scalar_opcode::sign => "(($args[0] > $args[1]) - ($args[0] < $args[1]))",
				scalar_opcode::wrapping_add => "static_cast<int64_t>(uint64_t($args[0]) + uint64_t($args[1]))",
				scalar_opcode::add => implode(' + ', $args),
				scalar_opcode::wrapping_subtract => "static_cast<int64_t>(uint64_t($args[0]) - uint64_t($args[1]))",
				scalar_opcode::subtract => implode(' - ', $args),
				scalar_opcode::bit_xor => '(' . implode(' ^ ', $args) . ')',
				scalar_opcode::bit_and => '(' . implode(' & ', $args) . ')',
				scalar_opcode::bit_or => '(' . implode(' | ', $args) . ')',
				scalar_opcode::wrapping_multiply => "static_cast<int64_t>(uint64_t($args[0]) * uint64_t($args[1]))",
				scalar_opcode::multiply => implode(' * ', $args),
				scalar_opcode::call => ($step->indirect?->name ?? 'fn_' . $step->callee->name) . '(' . implode(', ', $args) . ')',
				scalar_opcode::timer => "co_await scpp::async::delay_ms($args[0])",
				scalar_opcode::await_child => 'co_await fn_' . $step->callee->name . '(' . implode(', ', $args) . ')',
				scalar_opcode::wait_child => ($step->callee->owned_task_result() ? 'scpp_ir::sync_wait(fn_' : 'scpp_ir::wait_task(fn_') . $step->callee->name . '(' . implode(', ', $args) . '))',
				scalar_opcode::argument_count => 'scpp::cli::argument_count()',
			};
			if (in_array($step->op, [scalar_opcode::add, scalar_opcode::subtract, scalar_opcode::multiply], true)
				&& $this->uses->fold($step->result, $steps[$position + 1] ?? null)) {
				$this->expressions[$step->result] = "($rhs)";
				continue;
			}
			if ($step->op === scalar_opcode::timer) $this->module_headers['scpp/async_timer.hpp'] = $this->header('scpp/async_timer.hpp');
			if ($step->op === scalar_opcode::wait_child) {
				if ($this->cross_unit && $step->callee->output === 'i64' && !$step->callee->owned_task_result()) {
					$rhs = 'wait_' . $step->callee->name . '(' . implode(', ', $args) . ')';
					$this->declarations['wait:' . $step->callee->name] = self::signature($step->callee, blocking: true) . ";\n";
				} else $this->uses_tasks = true;
			}
			if ($step->op === scalar_opcode::argument_count) $this->uses_arguments = true;
			if ($step->callee?->task_slot) {
				$text .= "    $rhs;\n";
				continue;
			}
			if ($step->callee?->constructs_native_result()) {
				$text .= "    auto $step->result = $rhs;\n";
				continue;
			}
			if ($step->callee?->indirect_result() || $step->callee?->owner_result()) {
				$text .= "    $step->result = $rhs;\n";
				continue;
			}
			$result = $step->callee?->output ?? 'i64';
			$type = self::result_type($result);
			$type = $step->callee?->return_origin !== null ? $type . '&' : 'const ' . $type;
			$text .= $step->result === '' ? "    $rhs;\n" : "    {$this->uses->result_attribute($step->result)}$type $step->result = $rhs;\n";
		}
		return $text;
	}

	/** Use the same nonthrowing drop for an explicit reset and for lexical unwinding. */
	private function optional_record_guard(lowered_cleanup_local $step): string
	{
		$guard = 'optional_guard_' . $step->name;
		return "    struct $guard {\n"
			. "        int64_t& present;\n        const void* payload;\n"
			. "        ~$guard() noexcept { " . self::optional_record_drop($step->destructor, 'present', 'payload', $step->clear_presence) . " }\n"
			. "    } guard_$step->name{{$step->present->name}, &$step->name};\n";
	}

	private static function reset_member(inline_member_reset $reset, string $member): string
	{
		return match ($reset) {
			inline_member_reset::slot => "($member).reset()",
			inline_member_reset::shared, inline_member_reset::weak => "scpp_ir::drop_{$reset->value}(scpp_ir::take($member))",
			default => "$member = {}",
		};
	}

	private static function optional_record_drop(lowered_destructor $drop, string $present, string $payload, bool $clear = true): string
	{
		$reset = $clear ? "$present = 0; " : '';
		$receiver = $drop->needs_receiver() ? $payload : '';
		return "if ($present) { {$reset}cleanup_{$drop->record}::drop($receiver); }";
	}

	/** @param array<string,string> $local Expressions scoped to this comparison. */
	private function comparison(lowered_branch $step, array $local = []): string
	{
		$op = match ($step->predicate) {
			'eq', 'oeq' => '==', 'ne', 'une' => '!=', 'slt', 'olt' => '<',
			'sle', 'ole' => '<=', 'sgt', 'ogt' => '>', 'sge', 'oge' => '>=',
		};
		$left = is_string($step->left) && isset($local[$step->left]) ? $local[$step->left] : $this->value($step->left);
		$right = is_string($step->right) && isset($local[$step->right]) ? $local[$step->right] : $this->value($step->right);
		if ($step->floating()) {
			$left = "__builtin_bit_cast(double, static_cast<int64_t>($left))";
			$right = "__builtin_bit_cast(double, static_cast<int64_t>($right))";
		}
		return "$left $op $right";
	}

	/** Acquire an owned result before lexical cleanup runs on return. */
	private function exit_code(scalar_return $kind, int|string|scalar_place $value): string
	{
		if ($kind === scalar_return::record_transfer_out) return "    return;\n";
		if ($kind === scalar_return::record_transfer) return "    guard_$value->name.receiver = nullptr;\n    return $value->name;\n";
		if ($kind === scalar_return::unreachable) return "    __builtin_unreachable();\n";
		if ($kind === scalar_return::absent) return $this->task_output !== null ? "    co_return 0;\n" : "    return;\n";
		$result = $this->value($value);
		if ($this->exported_assignment) return "    result = $result;\n    return;\n";
		if ($this->exported_string_result) {
			$this->module_headers['new'] = "#include <new>\n";
			if ($kind === scalar_return::string_transfer) $result = "static_cast<scpp::string&&>($result)";
			return "    ::new (result) scpp::string($result);\n    return;\n";
		}
		if ($kind === scalar_return::owner && $value->type === 'unique') $result = "scpp_ir::take($result)";
		elseif ($kind === scalar_return::owner) $result = "scpp_ir::retain_{$value->type}($result)";
		if ($kind === scalar_return::checked) $result = $this->checked_exit($result);
		if ($this->task_output?->task_slot) return "    result = $result;\n    co_return 0;\n";
		if ($this->task_output !== null) return "    co_return $result;\n";
		return "    return $result;\n";
	}

	/** Spell the lowered result identically at its definition and each call. */
	public static function result_type(string $output): string
	{
		if (str_starts_with($output, 'ref_')) return self::result_type(substr($output, 4)) . '*';
		if (isset(type_registry::MODULE_VALUE_HEADERS[$output]) || isset(type_registry::MODULE_CARRIER_HEADERS[$output])
			|| isset(lowered_layout::NATIVE_POINTER_FIELDS[$output]) || $output === 'result_vector_string') return 'scpp::' . $output;
		if (($native = lowered_optional_word_table::tryFrom($output)?->native_type() ?? lowered_hash_storage::tryFrom($output)?->native_optional_table()) !== null) return $native;
		if (lowered_weak_hash::tryFrom($output) !== null) return 'scpp_ir::' . $output;
		return match ($output) {
			'vector_vector_string', 'vector_hash_string_string', 'hash_vector_string_string', 'hash_string_int64', 'hash_string_string', 'mixed', 'dynamic', 'nullable_string', 'vector_string', 'vector_bool_t', 'vector_float64', 'result_int64', 'result_string', 'result_or_false_string', 'result_or_bool_string', 'nullable_hash_bool_t_string', 'nullable_hash_uint16_string', 'nullable_hash_int64_string', 'nullable_hash_string_string', 'nullable_vector_int64', 'nullable_vector_string', 'result_or_bool_vector_string', 'result_mixed', 'result_dynamic', 'result_or_false_mixed', 'exception', 'text_builder', 'string_parts_builder' => 'scpp::' . $output,
			'hash_string_vector_string' => 'scpp_ir::string_text_vector_hash', 'hash_vector' => 'scpp_ir::vector_hash', 'hash_nested_string' => 'scpp_ir::string_keyed_hash_table', 'hash_nested_integer' => 'scpp_ir::integer_keyed_hash_table', 'hash_string_integer_table_map' => 'scpp_ir::string_integer_table_map', 'hash_string_text_table' => 'scpp_ir::string_text_table', 'hash_integer_optional_text' => 'scpp_ir::integer_optional_text_hash', 'hash_optional_text' => 'scpp_ir::optional_text_hash', 'hash_optional_text_table' => 'scpp_ir::optional_text_table', 'hash_string_observer_table' => 'scpp_ir::string_observer_table', 'hash_string_integer_owner_table' => 'scpp_ir::string_integer_owner_table', 'hash_integer_observer_table' => 'scpp_ir::integer_observer_table', 'hash_integer_grouped_owner_table' => 'scpp_ir::integer_grouped_owner_table', 'hash_integer_name_owner_table' => 'scpp_ir::integer_name_owner_table', 'hash_integer_flag_table' => 'scpp_ir::integer_flag_table', 'weak_identity_flags' => 'scpp_ir::weak_identity_flags', 'weak_identity_owners' => 'scpp_ir::weak_identity_owners', 'hash_string_owner_table' => 'scpp_ir::string_owner_table', 'hash_string_vector_table' => 'scpp_ir::string_vector_table', 'hash_integer_sequence' => 'scpp_ir::integer_sequence_hash', 'hash_string_sequence' => 'scpp_ir::string_sequence_hash', 'hash_string_vector' => 'scpp_ir::string_vector_hash', 'hash_owner' => 'scpp_ir::owner_hash', 'hash_identity_owner' => 'scpp_ir::identity_owner_hash', 'hash_integer_owner' => 'scpp_ir::integer_owner_hash', 'hash_callable' => 'scpp_ir::callable_hash', 'optional_sequence', 'optional_owner_hash' => 'scpp_ir::' . $output, 'sequence' => 'scpp_ir::sequence', 'hash_record' => 'scpp_ir::record_hash', 'hash_record_string' => 'scpp_ir::string_record_hash',
			'hash_int64' => 'scpp::hash_int64_int64', 'hash_string' => 'scpp::hash_int64_string', 'hash_byte' => 'scpp::hash_uint8_int64',
			'vector' => 'scpp::vector_int64',
			'file_link' => 'unsigned char*',
			'i64' => 'int64_t',
			'u64' => 'uint64_t',
			'i8' => 'int8_t', 'u8' => 'uint8_t', 'i16' => 'int16_t', 'u16' => 'uint16_t',
			'i32' => 'int32_t', 'u32' => 'uint32_t',
			'f64' => 'double',
			'string' => 'scpp::string',
			'shared', 'weak', 'unique' => 'scpp_ir::control*',
			default => $output,
		};
	}

	/** Erased receiver thunks preserve the argument modes of the original contract. */
	private static function method_parameters(scalar_signature $signature, bool $named): string
	{
		$text = $signature->record_result ? self::result_type($signature->output) . '&' . ($named ? ' result' : '') . ', ' : '';
		foreach (array_slice($signature->inputs, 0, -1) as $i => $mode) {
			$text .= isset($signature->parameter_types[$i]) ? rtrim(self::record_parameter($mode, $signature->parameter_types[$i])) : match ($mode) {
				'value' => 'int64_t',
				'place' => 'int64_t&',
				'view' => 'const int64_t&',
			};
			$text .= ($named ? " p$i" : '') . ', ';
		}
		return $text;
	}

	/** Use the published native spelling for provider results in declarations, definitions and dispatch slots. */
	private static function signature_result(scalar_signature $signature): string
	{
		if ($signature->void || $signature->record_result || $signature->exported_string_result() || $signature->exported_assignment()) return 'void';
		$result = $signature->native_result_storage !== null ? ltrim($signature->native_result_storage->cpp_type(), ':')
			: self::result_type($signature->output);
		return $result . ($signature->return_origin !== null ? '&' : '');
	}

	/** Adapt the opaque receiver to the implementation signature. */
	private static function method_thunk(scalar_signature $signature): string
	{
		if ($signature->static_method) return '&fn_' . $signature->name;
		$args = $signature->record_result ? ['result'] : [];
		$last = count($signature->inputs) - 1;
		for ($i = 0; $i < $last; ++$i) {
			$args[] = "p$i";
		}
		$args[] = "*static_cast<" . self::result_type($signature->parameter_types[$last]) . "*>(self)";
		return "+[](" . self::method_parameters($signature, true) . "void* self)" . ($signature->return_origin !== null ? " -> decltype(auto)" : "") . " { return fn_$signature->name(" . implode(', ', $args) . "); }";
	}

	/** Spell the C++ result and parameters from the published calling convention. */
	public static function signature(scalar_signature $signature, bool $definition = false, bool $blocking = false): string
	{
		$name = $signature->name === '@entry' ? 'int entry'
			: ($signature->async ? ($signature->owned_task_result() ? 'scpp_ir::task_' . $signature->output : 'scpp_ir::task_i64') : self::signature_result($signature)) . ' fn_' . $signature->name;
		if (isset($signature->buffers['result'])) $name = self::owner_type($signature->buffers['result']) . ' fn_' . $signature->name;
		if ($signature->c_linkage) $name = 'extern "C" ' . $name;
		if ($blocking) $name = 'int64_t wait_' . $signature->name;
		$params = $signature->parameters('int64_t ', 'int64_t& ', 'const int64_t& ', 'scpp::vector_int64& ',
			static fn(string $kind, string $type): string => self::record_parameter($kind, $type, $signature->async), self::callback_parameter(...));
		foreach ($signature->buffers as $i => $slot) {
			if ($i === 'result') continue;
			$params[$i] = ($signature->inputs[$i] === 'view' ? 'const ' : '') . self::owner_type($slot) . "& p$i";
		}
		if ($signature->exported_string_result()) array_unshift($params, 'void* result');
		elseif ($signature->record_result || $signature->task_slot || $signature->exported_assignment()) array_unshift($params, self::result_type($signature->output) . '& result');
		if ($definition) foreach ($params as $i => $parameter) $params[$i] = '[[maybe_unused]] ' . $parameter;
		return ($signature->noreturn ? '[[noreturn]] ' : '') . $name . '(' . implode(', ', $params) . ')';
	}

	/** Render the named function pointer from the same argument modes used for invocation. */
	private static function callback_parameter(scalar_signature $contract, string $name): string
	{
		$params = $contract->parameters('int64_t ', 'int64_t& ', 'const int64_t& ', 'scpp::vector_int64& ', self::record_parameter(...));
		if ($contract->record_result) array_unshift($params, self::result_type($contract->output) . '& result');
		return self::signature_result($contract) . " (*$name)(" . implode(', ', $params) . ')';
	}

	private static function collection_value_parameter(string $type, bool $async): bool
	{
		// A synchronous sequence call borrows its private argument snapshot through the caller's full expression.
		return ($type === 'sequence' && $async) || in_array($type, lowered_layout::APPLICATION_HASH_MEMBERS, true)
			|| str_starts_with($type, 'hash_record_') && $type !== 'hash_record_string';
	}

	/** Choose the native spelling for a concrete parameter and its passing mode. */
	private static function record_parameter(string $kind, string $type, bool $async = false): string
	{
		if ($kind === 'snapshot' && self::collection_value_parameter($type, $async)) return self::result_type($type) . ' ';
		if ($type === 'sequence' && $kind === 'snapshot') return 'scpp_ir::sequence& ';
		if (isset(lowered_layout::OPTIONAL_COLLECTION_WORDS[$type])) return ($kind === 'view' ? 'const ' : '') . self::result_type($type) . '& ';
		if ($type === 'callback_view') return 'const callback_view& ';
		if (str_starts_with($type, 'bytes_')) return $kind === 'view' ? 'const unsigned char* ' : 'unsigned char* ';
		if (in_array($type, ['hash_string_int64', 'hash_string_string', 'hash_int64', 'hash_string', 'hash_byte', 'hash_record', 'hash_record_string', 'mixed', 'dynamic', 'vector', 'vector_string'], true)) return ($kind === 'view' ? 'const ' : '') . self::result_type($type) . '& ';
		if ($kind === 'snapshot') return str_starts_with($type, 'r_') || str_starts_with($type, Lowered_Declarations::OPTIONAL_RECORD_PREFIX)
			|| str_starts_with($type, Lowered_Declarations::RESULT_RECORD_PREFIX) ? "$type& " : "scpp::$type& ";
		if (in_array($type, ['shared', 'weak', 'unique'], true)) return $kind === 'view' ? 'scpp_ir::control* const& ' : 'scpp_ir::control*& ';
		if (Lowered_Callables::capture_row($type) || in_array($type, ['text_builder', 'string_parts_builder', 'exception', 'result_int64'], true)) return ($kind === 'view' ? 'const ' : '') . "scpp::$type& ";
		if ($type === 'segment') return 'const void* ';
		if ($type === 'string') return ($kind === 'view' ? 'const ' : '') . 'scpp::string& ';
		$type = self::result_type($type);
		return match ($kind) {
			'value' => "$type ",
			'view' => "const $type& ",
			'place' => "$type& ",
		};
	}

	/** Use the native width and signedness selected by lowering for a normalized scalar word. */
	private function width_operation(scalar_instruction $step, string $value, ?string $count): string
	{
		[, $bits, $signed] = $step->arguments;
		$target = ($signed ? 'int' : 'uint') . $bits;
		if ($step->op === scalar_opcode::truncate_integer) return "static_cast<{$target}_t>($value)";
		if ($step->op === scalar_opcode::float_to_integer) {
			$this->uses_integer_conversion = true;
			$this->requirements->need("checked-f64-to-$target", 'C++ floating conversion');
			return "scpp::checked_float64_to_$target(__builtin_bit_cast(double, int64_t($value)))";
		}
		$this->module_headers['scpp/arithmetic.hpp'] = $this->header('scpp/arithmetic.hpp');
		$op = $step->op->name;
		return "scpp::{$target}_$op(static_cast<{$target}_t>($value), $count)";
	}

	/** Evaluate once and retain the published conversion on the failing edge. */
	private function checked_word(string $value, int $bits, bool $signed): string
	{
		$this->uses_integer_conversion = true;
		$kind = ($signed ? 'i' : 'u') . $bits;
		$this->requirements->need($kind === 'u8' ? 'checked-byte' : "checked-$kind", 'C++ checked integer conversion');
		[$low, $high] = Lowered_Declarations::integer_bounds($kind);
		$target = ($signed ? 'int' : 'uint') . $bits;
		return "[](int64_t word) -> int64_t { return word < $low || word > $high"
			. " ? scpp::checked_int64_to_$target(word) : word; }($value)";
	}

	private static function operand(int|string|scalar_place $value): string
	{
		if ($value instanceof scalar_place) return $value->type === 'function' ? '&fn_' . $value->name : $value->name;
		if (is_string($value)) return $value;
		return $value === PHP_INT_MIN ? 'INT64_MIN' : "INT64_C($value)";
	}
}
