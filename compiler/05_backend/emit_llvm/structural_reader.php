<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Publish private JSON input plans and synchronous callbacks over the prepared layouts. */
trait Llvm_Structural_Reader
{
	/** @var string[] Unit-local callbacks keyed by root layout and the selected factory symbols. */
	private array $input_readers /** array<string,string> */ = [];

	/** @param lowered_cleanup_local[] $actions */
	private function structural_read(lowered_json_record_decode $step, Llvm_Control $flow,
		array $actions /** list<lowered_cleanup_local> */): string
	{
		$document = $step->schemas[$step->record]->borrows_input() ? 'scpp_input_leaf_document' : 'scpp_input_document';
		if ($step->cursor) $document = 'scpp_input_cursor';
		foreach ([$document, 'scpp_input_indexed_object'] as $symbol) {
			if (!isset($this->fixed[$symbol])) {
				throw new \RuntimeException("Missing independent JSON service $symbol. Republish the SDK.");
			}
		}
		$this->scalar_helpers[$document] = "declare void @$document(ptr, ptr, ptr, ptr, ptr)\n";
		$key = $step->record . ':' . implode(',', array_column($step->factories, 'name'));
		$reader = $this->input_readers[$key] ??= $this->input_reader($step);
		$args = array_map(static fn(scalar_place $place): string => 'ptr ' . self::operand($place),
			[$step->input, $step->payload, $step->present, $step->error]);
		return $flow->call("void @$document(" . implode(', ', $args) . ", ptr @$reader)", '', $actions);
	}

	/** Read privately until the root closes and every required input and default succeeds. */
	private function input_reader(lowered_json_record_decode $step): string
	{
		$this->scalar_helpers['input'] = "%input.field = type { ptr, i64, ptr, ptr, ptr, ptr }\n"
			. "declare void @scpp_input_indexed_object(ptr, ptr, ptr, i64, ptr, ptr, ptr)\n"
			. "declare void @scpp_input_read_integer(ptr, ptr)\n"
			. "declare void @scpp_input_read_boolean(ptr, ptr)\n"
			. "declare void @scpp_input_read_string(ptr, ptr)\n"
			. "declare void @scpp_input_drop_string(ptr) nounwind\n"
			. "declare void @scpp_input_owner(ptr, ptr, ptr, ptr, ptr, ptr, i64)\n"
			. "declare void @scpp_input_array(ptr, ptr, ptr, ptr, ptr, ptr, ptr)\n";
		$this->uses_string_storage = true;
		$prefix = 'input.' . count($this->input_readers) . '.';
		foreach ($step->schemas as $schema) $this->layouts += $schema->layouts;
		foreach ($step->schemas as $schema) $this->input_schema($step, $schema, $prefix);
		$name = $step->record;
		$this->definitions .= "define internal void @{$prefix}publish(ptr %cursor, ptr %out) {\n"
			. "  %stage = alloca %$name\n  call void @$prefix$name(ptr %cursor, ptr %stage)\n"
			. "  call void @$prefix$name.move(ptr %out, ptr %stage)\n  ret void\n}\n";
		return $prefix . 'publish';
	}

	/** Each field constructs fresh storage. Only successfully constructed fields participate in rollback. */
	private function input_schema(lowered_json_record_decode $step, lowered_record_decoder $schema, string $prefix): void
	{
		$layout = $schema->layout;
		$name = $layout->name;
		$id = $prefix . $name;
		$rows = $drops = [];
		$move = $destroy = '';
		if ($drop = $step->drops[$name] ?? null) {
			$this->destructor($drop);
			$destroy = "  call void @drop_$drop->record(" . ($drop->needs_receiver() ? 'ptr %src' : '') . ")\n";
		}
		foreach ($schema->fields as $i => $field) {
			$index = $layout->indices[$field->name];
			$offset = "ptrtoint (ptr getelementptr (%$name, ptr null, i32 0, i32 $index) to i64)";
			$key = $this->literal($field->name);
			$missing = $field->required ? $this->literal('missing required field: ' . $field->name) : 'null';
			[$read, $release, $type] = $this->input_value($step, $field, $prefix, "$id.$i");
			$init = 'null';
			$source = "  %s$i = getelementptr %$name, ptr %src, i32 0, i32 $index\n";
			$move .= $source . "  %d$i = getelementptr %$name, ptr %dst, i32 0, i32 $index\n";
			if ($field->sequence) {
				[$read, $release, $init, $transfer] = $this->input_list($field, "$id.$i", $read, $release, $type);
				$move .= "  call void @$transfer(ptr %d$i, ptr %s$i)\n";
			} elseif ($field->owner_record !== null) {
				$move .= "  %v$i = load ptr, ptr %s$i\n  call void @{$this->owner('replace_shared')}(ptr %d$i, ptr %v$i)\n";
			} elseif ($field->reader === null) {
				$init = $read;
				$move .= "  call void @$prefix$field->storage.move(ptr %d$i, ptr %s$i)\n";
			} elseif ($field->storage === 'string') {
				$init = $read;
				$move .= "  call void @scpp_string_move(ptr %d$i, ptr %s$i)\n  call void @$release(ptr %s$i)\n";
			} else {
				$move .= "  %v$i = load $type, ptr %s$i\n  store $type %v$i, ptr %d$i\n";
			}
			if ($field->default !== null) {
				$init = "$id.$i.default";
				$value = $field->default;
				$body = is_string($value)
					? '  call void @scpp_string_bytes(ptr %out, ptr ' . $this->literal($value) . ', i64 ' . strlen($value) . ")\n"
					: "  store $type " . (int)$value . ", ptr %out\n";
				$this->definitions .= "define internal void @$init(ptr %unused, ptr %out) {\n$body  ret void\n}\n";
			}
			$release_ptr = $release ? "@$release" : 'null';
			$init_ptr = $init === 'null' ? 'null' : "@$init";
			$rows[] = "%input.field { ptr $key, i64 $offset, ptr $missing, ptr @$read, ptr $init_ptr, ptr $release_ptr }";
			if ($release) $drops[] = $source . "  call void @$release(ptr %s$i)\n";
		}
		// Sort only the lookup index. Construction, required diagnostics and rollback keep declaration order.
		$n = count($rows);
		$words = intdiv($n + 63, 64);
		$names = array_column($schema->fields, 'name');
		asort($names, SORT_STRING);
		$order = implode(', ', array_map(static fn(int $i): string => "i32 $i", array_keys($names)));
		$destroy .= implode('', array_reverse($drops));
		$this->definitions .= "@$id.fields = private constant [$n x %input.field] [" . implode(",\n", $rows) . "]\n"
			. "@$id.order = private constant [$n x i32] [$order]\n"
			. "define internal void @$id(ptr %cursor, ptr %out) {\n  store %$name zeroinitializer, ptr %out\n"
			. "  %live = alloca [$n x i8]\n  store [$n x i8] zeroinitializer, ptr %live\n"
			. "  %seen = alloca [$words x i64]\n  store [$words x i64] zeroinitializer, ptr %seen\n"
			. "  call void @scpp_input_indexed_object(ptr %cursor, ptr %out, ptr @$id.fields, i64 $n, ptr %live, "
			. "ptr @$id.order, ptr %seen)\n  ret void\n}\n"
			. "define internal void @$id.drop(ptr %src) nounwind {\n$destroy  ret void\n}\n"
			. "define internal void @$id.move(ptr %dst, ptr %src) nounwind {\n$move  ret void\n}\n";
	}

	/** @return string[] Reader, rollback and scratch type for one field or list element. */
	private function input_value(lowered_json_record_decode $step, lowered_decode_field $field, string $prefix,
		string $id): array /** array{string,string,string} */
	{
		if ($child = $field->owner_record) {
			$factory = $step->factories[$child];
			$nullable = (int)($field->nullable_owner && !$field->sequence);
			$this->definitions .= "define internal void @$id.owner(ptr %cursor, ptr %out) {\n  %inputs = alloca %$child\n"
				. "  call void @scpp_input_owner(ptr %cursor, ptr %out, ptr %inputs, ptr @$prefix$child, "
				. "ptr @$prefix$child.drop, ptr @fn_$factory->name, i64 $nullable)\n  ret void\n}\n";
			$drop = $this->owner('drop_shared');
			$this->scalar_helpers['input_release'] = "define internal void @input.release(ptr %slot) nounwind {\n"
				. "  call void @$drop(ptr %slot)\n  ret void\n}\n";
			return ["$id.owner", 'input.release', 'ptr'];
		}
		if ($field->reader === null) {
			$child = $field->record_element ?? $field->storage;
			return [$prefix . $child, "$prefix$child.drop", "%$child"];
		}
		$read = 'scpp_input_' . $field->reader;
		return $field->reader === 'read_string' ? [$read, 'scpp_input_drop_string', self::TEXT_STORAGE] : [$read, '', 'i64'];
	}

	/** @return string[] Reader, rollback, default initialization and move for the published list projection. */
	private function input_list(lowered_decode_field $field, string $id, string $read, string $release,
		string $type): array /** array{string,string,string,string} */
	{
		if ($field->buffer === null) {
			throw new \RuntimeException("No independent JSON construction and rollback provider for $field->name ($field->storage)");
		}
		$owner = $field->buffer->owner;
		$this->buffer_provider($owner);
		$index = $field->buffer->index;
		$slot = "  %items = getelementptr %$field->storage, ptr %out, i32 0, i32 $index\n";
		$init = $slot . $this->empty_owner($owner, '%items');
		$grow = $this->owner_operation($owner, 'grow', 'ptr %items, i64 %capacity');
		$slot_for_byte = '';
		$argument = '%item';
		if (compact_buffer::child($owner) === 'u8') {
			// The scalar reader returns a normalized word. Append the actual byte, independent of byte order.
			$slot_for_byte = "  %word = load i64, ptr %item\n  %flag = trunc i64 %word to i8\n"
				. "  %byte = alloca i8\n  store i8 %flag, ptr %byte\n";
			$argument = '%byte';
		}
		$append = $this->owner_operation($owner, 'append', "ptr %items, ptr $argument");
		$drop = $this->owner_operation($owner, 'drop', 'ptr %items');
		$move = $this->owner_operation($owner, 'replace', 'ptr %items, ptr %source');
		$release_ptr = $release ? "@$release" : 'null';
		$this->definitions .= "define internal void @$id.empty(ptr %unused, ptr %out) nounwind {\n$init  ret void\n}\n"
			. "define internal void @$id.append(ptr %out, ptr %item, i64 %capacity) {\n$slot$slot_for_byte  call $grow\n  call $append\n  ret void\n}\n"
			. "define internal void @$id.release(ptr %out) nounwind {\n$slot  call $drop\n  ret void\n}\n"
			. "define internal void @$id.transfer(ptr %out, ptr %src) nounwind {\n$slot"
			. "  %source = getelementptr %$field->storage, ptr %src, i32 0, i32 $index\n  call $move\n  ret void\n}\n"
			. "define internal void @$id.list(ptr %cursor, ptr %out) {\n$init  %item = alloca $type\n"
			. "  call void @scpp_input_array(ptr %cursor, ptr %out, ptr %item, ptr @$read, ptr $release_ptr, "
			. "ptr @$id.append, ptr @$id.release)\n  ret void\n}\n";
		return ["$id.list", "$id.release", "$id.empty", "$id.transfer"];
	}
}
