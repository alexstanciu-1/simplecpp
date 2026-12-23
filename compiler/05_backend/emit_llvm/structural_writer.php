<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Emit synchronous visitors for the prepared output schema. The SDK owns the sink and cycle detection. */
trait Llvm_Structural_Writer
{
	/** @param lowered_cleanup_local[] $actions */
	private function structural_write(lowered_structural_export $step, Llvm_Control $flow, array $actions): string
	{
		$sink = match ($step->encoder) {
			'::scpp::json::encode_fields' => 'json',
			'scpp::mixed::from_record' => 'mixed',
			'scpp::dynamic::from_record' => 'dynamic',
		};
		$visit = $this->writer_root($step->shape, $step->records, $step->source->buffer);
		$symbol = "scpp_structural_$sink";
		$this->scalar_helpers[$symbol] = "declare void @$symbol(ptr, ptr, ptr)\n";
		$out = self::operand($step->destination);
		$source = self::operand($step->source);
		return $flow->call("void @$symbol(ptr $out, ptr $source, ptr @$visit)", '', $actions);
	}

	/** @param lowered_cleanup_local[] $actions */
	private function structural_dump(lowered_dump $step, Llvm_Control $flow, array $actions): string
	{
		$borrow = $step->value instanceof scalar_place;
		$visit = $this->writer_root($step->shape, $step->records, $borrow ? $step->value->buffer : null);
		$symbol = $borrow ? 'scpp_structural_dump' : 'scpp_structural_dump_word';
		$type = $borrow ? 'ptr' : 'i64';
		$this->scalar_helpers[$symbol] = "declare void @$symbol($type, ptr)\n";
		$value = self::operand($step->value);
		return $flow->call("void @$symbol($type $value, ptr @$visit)", '', $actions);
	}

	/** Share one visitor per reachable record even when owners form cycles.
	 * @param array<string,lowered_structural_record> $records
	 */
	private function writer_root(lowered_structural_shape $shape, array $records, ?string $buffer): string
	{
		$prefix = 'visit.' . hash('sha256', serialize($records)) . '.';
		foreach ($records as $name => $record) {
			$symbol = $prefix . $name;
			if (isset($this->scalar_helpers[$symbol])) continue;
			$body = $this->writer_event('record', 'ptr ' . $this->literal($record->name), 'i64 ' . count($record->fields));
			foreach ($record->fields as $field => $member) {
				$layout = $this->layouts[$name];
				$path = '';
				foreach ($record->bases[$field] ?? [] as $base) {
					$path .= ', i32 ' . $layout->indices[lowered_layout::BASE];
					$layout = $this->layouts[$base];
				}
				$index = $layout->indices[$field];
				$id = 'field.' . $this->next_access++;
				$body .= $this->writer_event('field', 'ptr ' . $this->literal($field))
					. "  %$id = getelementptr %$name, ptr %input, i32 0$path, i32 $index\n"
					. $this->writer_value($member, "%$id", $prefix, $layout->fields[$field], $layout->buffer_slot($field));
			}
			$this->writer_callback($symbol, $body . $this->writer_event('end_object'));
		}
		if ($shape->shape === encoding_shape::record) return $prefix . $shape->record;
		$root = $prefix . 'root.' . hash('sha256', serialize([$shape, $buffer]));
		if (!isset($this->scalar_helpers[$root])) {
			$this->writer_callback($root, $this->writer_value($shape, '%input', $prefix, $shape->storage, $buffer));
		}
		return $root;
	}

	private function writer_callback(string $symbol, string $body): void
	{
		$this->scalar_helpers[$symbol] = "define internal void @$symbol(ptr %input, ptr %out) {\n$body  ret void\n}\n";
	}

	/** All events borrow their parameters for the duration of a single virtual call. */
	private function writer_event(string $op, string ...$arguments): string
	{
		$symbol = "scpp_structural_$op";
		$types = $args = '';
		foreach ($arguments as $argument) {
			$types .= ', ' . explode(' ', $argument, 2)[0];
			$args .= ", $argument";
		}
		$this->scalar_helpers[$symbol] = "declare void @$symbol(ptr$types)\n";
		return "  call void @$symbol(ptr %out$args)\n";
	}

	/** Use the actual field or slot width for loads, including narrow integers and byte booleans. */
	private function writer_value(lowered_structural_shape $shape, string $ptr, string $prefix, string $storage, ?string $buffer = null): string
	{
		$id = 'write.' . $this->next_access++;
		switch ($shape->shape) {
			case encoding_shape::record:
				return "  call void @$prefix$shape->record(ptr $ptr, ptr %out)\n";
			case encoding_shape::owner:
				return $this->writer_event('owner', "ptr $ptr", "ptr @$prefix$shape->record");
			case encoding_shape::optional:
			case encoding_shape::result:
				return $this->writer_carrier($shape, $ptr, $prefix, $id);
			case encoding_shape::sequence:
			case encoding_shape::mapping:
				return $this->writer_collection($shape, $ptr, $prefix, $id, $buffer);
			case encoding_shape::null_value:
				return $this->writer_event('null');
			case encoding_shape::leaf:
				if ($shape->storage === 'f64') {
					return "  %$id = load double, ptr $ptr\n" . $this->writer_event('f64', "double %$id");
				}
				if ($shape->storage !== 'bool') {
					$op = $shape->storage === 'string' ? 'string' : 'write_' . $shape->storage;
					return $this->writer_event($op, "ptr $ptr");
				}
				break;
			case encoding_shape::signed_integer:
			case encoding_shape::unsigned_integer:
				break;
		}
		$unsigned = $shape->shape === encoding_shape::unsigned_integer;
		$op = $shape->storage === 'bool' ? 'bool' : ($unsigned ? 'u64' : 'i64');
		if (!in_array($storage, lowered_layout::NARROW_WORDS, true)) {
			return "  %$id = load i64, ptr $ptr\n" . $this->writer_event($op, "i64 %$id");
		}
		$type = 'i' . substr($storage, 1);
		$extend = $unsigned || $op === 'bool' ? 'zext' : 'sext';
		return "  %$id.raw = load $type, ptr $ptr\n  %$id = $extend $type %$id.raw to i64\n"
			. $this->writer_event($op, "i64 %$id");
	}

	/** A split carrier only exposes the payload on its present edge. */
	private function writer_carrier(lowered_structural_shape $shape, string $ptr, string $prefix, string $id): string
	{
		$type = $shape->storage;
		$layout = $this->layouts[$type] ?? null;
		if ($layout === null) return $this->writer_event($type, "ptr $ptr");
		$result = $shape->shape === encoding_shape::result;
		$flag = self::layout_member_type($layout, $layout->fields['present']);
		$present = $layout->indices['present'];
		$payload = $layout->indices['payload'];
		$body = $result ? $this->writer_event('record', 'ptr ' . $this->literal('result'), 'i64 1') : '';
		$body .= "  %$id.flag = getelementptr %$type, ptr $ptr, i32 0, i32 $present\n"
			. "  %$id.raw = load $flag, ptr %$id.flag\n  %$id.has = icmp ne $flag %$id.raw, 0\n"
			. "  br i1 %$id.has, label %$id.yes, label %$id.no\n$id.yes:\n";
		if ($result) $body .= $this->writer_event('field', 'ptr ' . $this->literal('success'));
		$body .= "  %$id.payload = getelementptr %$type, ptr $ptr, i32 0, i32 $payload\n"
			. $this->writer_value($shape->element, "%$id.payload", $prefix, $layout->fields['payload'])
			. "  br label %$id.done\n$id.no:\n";
		if ($result) {
			$error = $layout->indices['error'];
			$body .= $this->writer_event('field', 'ptr ' . $this->literal('failure'))
				. "  %$id.error = getelementptr %$type, ptr $ptr, i32 0, i32 $error\n"
				. $this->writer_event('error', "ptr %$id.error");
		} else $body .= $this->writer_event('null');
		return $body . "  br label %$id.done\n$id.done:\n" . ($result ? $this->writer_event('end_object') : '');
	}

	/** Project the occupied elements using the same physical header and stride as ordinary indexing. */
	private function writer_view(string $ptr, ?string $owner, string $id): string
	{
		if ($owner === null) {
			$offset = sequence_header::retained->data();
			return self::vector_header($ptr, "$id.live", false) . self::vector_width($ptr, "$id.stride")
				. "  %$id.base = getelementptr i8, ptr $ptr, i64 $offset\n  %$id.data = load ptr, ptr %$id.base\n";
		}
		$n = compact_buffer::extent($owner);
		$wide = compact_buffer::wide($owner);
		$layout = 'ptr @g_buffer_' . compact_buffer::provider($owner);
		return "  %$id.stride = load i64, $layout\n" . ($n
			? self::inline_view($ptr, $layout, $n, $wide, $id, $owner)
			: self::vector_header($ptr, "$id.live", false, true, $wide) . "  %$id.data = load ptr, ptr $ptr\n");
	}

	private static function writer_slot(string $id, string $index): string
	{
		return "  %$id.offset = mul i64 %$id.stride, $index\n  %$id.item = getelementptr i8, ptr %$id.data, i64 %$id.offset\n";
	}

	/** Legacy tables supply a copied, trivial entry through their ordinary iteration provider.
	 * The SDK owns the key temporary and destroys it if a visit unwinds.
	 */
	private function writer_table(lowered_structural_shape $shape, string $ptr, string $prefix, string $id): string
	{
		$name = 'scpp_' . $shape->storage;
		$next = $name . '_iteration_next';
		$limit = $name . '_iteration_limit';
		$size = $name . '_size';
		$this->scalar_helpers[$size] = "declare i64 @$size(ptr)\n";
		$this->scalar_helpers[$limit] = "declare i64 @$limit(ptr)\n";
		$this->scalar_helpers[$next] = "declare i64 @$next(ptr, ptr, i64, ptr, ptr)\n";
		$advance = "visit.$next";
		$this->scalar_helpers[$advance] = "define internal i64 @$advance(ptr %table, ptr %position, i64 %limit, ptr %key, ptr %value) {\n"
			. "  %ok = call i64 @$next(ptr %table, ptr %position, i64 %limit, ptr %key, ptr %value)\n  ret i64 %ok\n}\n";
		$slot = $shape->storage === 'hash_byte' ? 'u8' : $shape->element->storage;
		$type = self::sequence_ir_type($slot);
		$visit = "$prefix$id.entry";
		$this->writer_callback($visit, $this->writer_value($shape->element, '%input', $prefix, $slot));
		$text = $shape->text_key ? 1 : 0;
		return "  %$id.entry = alloca $type\n  %$id.size = call i64 @$size(ptr $ptr)\n  %$id.limit = call i64 @$limit(ptr $ptr)\n"
			. $this->writer_event('mapping', "i64 %$id.size")
			. $this->writer_event('table', "ptr $ptr", "i64 %$id.limit", "i64 $text", "ptr @$advance", "ptr %$id.entry", "ptr @$visit")
			. $this->writer_event('end_object');
	}

	/** Project only published values and keys. Hidden capacity and indexing fields stay private. */
	private function writer_collection(lowered_structural_shape $shape, string $ptr, string $prefix, string $id, ?string $buffer): string
	{
		$body = '';
		$mapping = $shape->shape === encoding_shape::mapping;
		if ($mapping && $shape->keys === null) return $this->writer_table($shape, $ptr, $prefix, $id);
		if ($shape->projection !== null) {
			$layout = $this->layouts[$shape->storage];
			if ($mapping) {
				$key = $layout->indices[$shape->keys];
				$body .= "  %$id.keys = getelementptr %$layout->name, ptr $ptr, i32 0, i32 $key\n"
					. $this->writer_view("%$id.keys", $layout->buffer_slot($shape->keys), "$id.key");
			}
			$value = $layout->indices[$shape->projection];
			$body .= "  %$id.values = getelementptr %$layout->name, ptr $ptr, i32 0, i32 $value\n";
			$ptr = "%$id.values";
			$buffer = $layout->buffer_slot($shape->projection);
		}
		$body .= $this->writer_view($ptr, $buffer, $id)
			. $this->writer_event($mapping ? 'mapping' : 'sequence', "i64 %$id.live")
			. "  br label %$id.start\n$id.start:\n  br label %$id.test\n$id.test:\n"
			. "  %$id.i = phi i64 [ 0, %$id.start ], [ %$id.next, %$id.advance ]\n"
			. "  %$id.more = icmp ult i64 %$id.i, %$id.live\n  br i1 %$id.more, label %$id.read, label %$id.end\n$id.read:\n";
		if ($mapping) {
			$body .= self::writer_slot("$id.key", "%$id.i");
			if ($shape->text_key) $body .= $this->writer_event('text_key', "ptr %$id.key.item");
			else $body .= "  %$id.number = load i64, ptr %$id.key.item\n" . $this->writer_event('integer_key', "i64 %$id.number");
		}
		$storage = $buffer !== null ? compact_buffer::child($buffer)
			: ($shape->storage === 'vector_bool_t' ? 'u8' : $shape->element->storage);
		return $body . self::writer_slot($id, "%$id.i")
			. $this->writer_value($shape->element, "%$id.item", $prefix, $storage)
			. "  br label %$id.advance\n$id.advance:\n  %$id.next = add nuw i64 %$id.i, 1\n  br label %$id.test\n$id.end:\n"
			. $this->writer_event($mapping ? 'end_object' : 'end_array');
	}
}
