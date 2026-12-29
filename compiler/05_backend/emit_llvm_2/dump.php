<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Use the lowered structural plan to visit borrowed storage with the common stdout policy. */
trait Llvm2_Dump
{
	/** Dispatch the prepared root while its borrowed storage is live. */
	private function structural_dump(lowered_dump $dump): string
	{
		if ($dump->shape->shape === encoding_shape::result) return $this->result_dump($dump, '%dump.' . $this->next++);
		$shape = $dump->shape;
		$root = $shape->shape === encoding_shape::optional ? $shape->element : $shape;
		$record = in_array($root->shape, [encoding_shape::record, encoding_shape::owner], true);
		if ($root->projection === null) {
			$this->requirements->need($record ? Runtime_Requirements::RECORD_DIAGNOSTICS : Runtime_Requirements::SCALAR_DIAGNOSTICS);
		}
		if ($shape->shape === encoding_shape::null_value) return $this->dump_bytes("NULL\n");
		$source = self::operand($dump->value);
		return $dump->value instanceof scalar_place
			? $this->dump_shape($dump, $shape, $source, $dump->value->type, 0, [])
			: $this->dump_word($shape, $source, '');
	}

	/** Select the success payload or stored error using the existing Result representation. */
	private function result_dump(lowered_dump $dump, string $id): string
	{
		$this->requirements->need(Runtime_Requirements::RESULT_DIAGNOSTICS);
		if ($dump->shape->shape !== encoding_shape::result || !$dump->value instanceof scalar_place) {
			throw new \LogicException('Expected a prepared checked Result diagnostic');
		}
		$source = self::operand($dump->value);
		$kind = $dump->value->type;
		$closed = substr($id, 1);
		$aggregate = $this->records[$kind] ?? null;
		if ($aggregate?->checked_result_service !== null) {
			$type = $this->record_type($aggregate);
			$payload = "$id.payload";
			$storage = $this->member_type($aggregate, 'payload');
			$start = "  $id.present.addr = getelementptr $type, ptr $source, i32 0, i32 0\n"
				. "  $id.present = load i64, ptr $id.present.addr\n  $id.live = icmp ne i64 $id.present, 0\n";
			$success = "  $payload = getelementptr $type, ptr $source, i32 0, i32 1\n";
			$failure = "  $id.error.addr = getelementptr $type, ptr $source, i32 0, i32 2\n"
				. "  $id.error = load ptr, ptr $id.error.addr\n";
		} elseif (($word = lowered_word_result::tryFrom($kind)) !== null) {
			$this->requirements->need($word->service());
			$payload = $source;
			$storage = 'i64';
			$start = $this->word_result_state($source, "$id.state") . "  $id.live = icmp eq i64 $id.state, 0\n";
			$success = '';
			$failure = self::word_result_owner("$id.state", "$id.error");
		} elseif (in_array($kind, ['result_string', 'result_mixed', 'result_dynamic'], true)) {
			$type = $this->indirect_result_type($kind);
			$payload = "$id.payload";
			$storage = $kind === 'result_string' ? 'string' : '%boxed.value';
			$start = "  $id.state = load i64, ptr $source\n  $id.live = icmp eq i64 $id.state, 0\n";
			$success = "  $payload = getelementptr $type, ptr $source, i32 0, i32 1\n";
			$failure = self::indirect_result_error("$id.state", "$id.error");
		} else {
			throw new \RuntimeException("Unavailable in runtime_2: diagnostic result storage $kind");
		}
		return $start . "  br i1 $id.live, label %$closed.success, label %$closed.failure\n$closed.success:\n"
			. $success . $this->dump_bytes("object(result)(1) {\n  [\"success\"]=>\n")
			. $this->dump_shape($dump, $dump->shape->element, $payload, $storage, 1, [])
			. "  br label %$closed.done\n$closed.failure:\n" . $failure
			. $this->dump_stored_error("$id.error", "$id.failure")
			. "  br label %$closed.done\n$closed.done:\n" . $this->dump_bytes("}\n");
	}

	private function dump_bytes(string $bytes): string
	{
		return $this->output_bytes($this->literal($bytes), (string)strlen($bytes), '%dump.bytes.' . $this->next++);
	}

	/** Resolve the source label before writing the stored error and its root fields. */
	private function dump_stored_error(string $owner, string $id): string
	{
		$this->result_error_label();
		$text = "  $id.label = call {ptr, i64} @root.error.source_label(ptr $owner)\n"
			. "  $id.label.data = extractvalue {ptr, i64} $id.label, 0\n"
			. "  $id.label.length = extractvalue {ptr, i64} $id.label, 1\n"
			. "  $id.named = icmp ne ptr $id.label.data, null\n"
			. $this->guard("$id.named", Runtime_Requirements::MISSING_RESULT_ERROR_LABEL,
				Runtime_Requirements::MISSING_RESULT_ERROR_LABEL_CODE);
		$type = $this->root_error_type();
		$text .= $this->dump_bytes("object(result)(1) {\n  [\"failure\"]=>\n  object(")
			. $this->output_bytes("$id.label.data", "$id.label.length", "$id.label.bytes")
			. $this->dump_bytes(")(3) {\n")
			. "  $id.root = getelementptr %control, ptr $owner, i32 1\n";
		foreach (['message', 'file'] as $index => $field) {
			$position = $index + 1;
			$text .= "  $id.$field = getelementptr $type, ptr $id.root, i32 0, i32 $position\n"
				. $this->dump_bytes("    [\"$field\"]=>\n")
				. $this->dump_text("$id.$field", '    ');
		}
		return $text . "  $id.line.addr = getelementptr $type, ptr $id.root, i32 0, i32 3\n"
			. "  $id.line = load i64, ptr $id.line.addr\n" . $this->dump_bytes("    [\"line\"]=>\n    int(")
			. $this->print_word("$id.line") . $this->dump_bytes(")\n  }\n");
	}

	/** Provide label lookup for the exact root and for derived membership tables with a label trailer. */
	private function result_error_label(): void
	{
		if (isset($this->globals['root.error.source_label'])) return;
		$this->language_error_membership();
		$marker = $this->owner_key('exception', 'source-label');
		$root = $this->literal('Exception');
		$this->globals['root.error.source_label'] = <<<IR
define internal {ptr,i64} @root.error.source_label(ptr %owner) {
entry:
  %language = call i1 @root.error.is_language(ptr %owner)
  br i1 %language, label %inspect, label %missing
inspect:
  %finish = call ptr @owner.finish(ptr %owner)
  %exact = icmp eq ptr %finish, @root.error.finish
  br i1 %exact, label %root, label %descriptor
root:
  ret {ptr,i64} {ptr $root, i64 9}
descriptor:
  %addr = getelementptr %control, ptr %owner, i32 0, i32 3
  %owner.descriptor = load ptr, ptr %addr
  %field = getelementptr %owner_descriptor, ptr %owner.descriptor, i32 0, i32 1
  %members = load ptr, ptr %field
  %empty = icmp eq ptr %members, null
  br i1 %empty, label %missing, label %search
search:
  %row = phi ptr [%members, %descriptor], [%next, %advance]
  %key = load ptr, ptr %row
  %end = icmp eq ptr %key, null
  br i1 %end, label %missing, label %compare
compare:
  %marked = icmp eq ptr %key, $marker
  br i1 %marked, label %terminator, label %advance
advance:
  %next = getelementptr ptr, ptr %row, i64 1
  br label %search
terminator:
  %stop = getelementptr ptr, ptr %row, i64 1
  %zero = load ptr, ptr %stop
  %valid = icmp eq ptr %zero, null
  br i1 %valid, label %label, label %missing
label:
  %ext = getelementptr ptr, ptr %stop, i64 1
  %result = load {ptr,i64}, ptr %ext
  %data = extractvalue {ptr,i64} %result, 0
  %length = extractvalue {ptr,i64} %result, 1
  %present = icmp ne ptr %data, null
  %nonempty = icmp sgt i64 %length, 0
  %named = and i1 %present, %nonempty
  br i1 %named, label %available, label %missing
available:
  ret {ptr,i64} %result
missing:
  ret {ptr,i64} zeroinitializer
}

IR;
	}

	/** Write a counted text value or key without truncating embedded NUL bytes. */
	private function dump_text(string $source, string $indent, bool $key = false): string
	{
		$id = '%dump.text.' . $this->next++;
		$size = substr($id, 1) . '.length';
		$prefix = $key ? $this->dump_bytes($indent . '["') : $this->dump_bytes($indent . 'string(')
			. $this->print_word("%$size") . $this->dump_bytes(') "');
		return $this->text_call('size_of', [$source], $size)
			. $this->view(new scalar_place(substr($source, 1), 'string'), $id) . $prefix
			. $this->output_bytes("$id.data", "%$size", $id)
			. $this->dump_bytes($key ? "\"]=>\n" : "\"\n");
	}

	/** Render the physical shape selected in lowering.
	 * @param array<string,true> $ancestors */
	private function dump_shape(lowered_dump $dump, lowered_structural_shape $shape, string $source, string $storage,
		int $depth, array $ancestors): string
	{
		$indent = str_repeat('  ', $depth);
		if ($shape->shape === encoding_shape::null_value) return $this->dump_bytes($indent . "NULL\n");
		if ($shape->storage === 'string') return $this->dump_text($source, $indent);
		$id = '%dump.value.' . $this->next++;
		if ($shape->projection !== null) return $this->dump_collection($dump, $shape, $source, $depth, $ancestors, $id);
		if ($shape->shape === encoding_shape::record || $shape->shape === encoding_shape::owner) {
			return $this->dump_record($dump, $shape, $source, $depth, $ancestors, $id);
		}
		if ($shape->shape === encoding_shape::optional) {
			return $this->dump_nullable($dump, $shape, $source, $depth, $ancestors, $id);
		}
		if (in_array($shape->storage, ['mixed', 'dynamic'], true)) {
			return $this->dump_box($shape->storage, $source, $depth, $id);
		}
		if ($shape->shape === encoding_shape::signed_integer || $shape->shape === encoding_shape::unsigned_integer
			|| in_array($shape->storage, ['bool', 'f64'], true)) {
			$unsigned = $shape->shape === encoding_shape::unsigned_integer;
			$word = "$id.word";
			$text = "  $word = load $storage, ptr $source\n";
			if ($storage !== 'i64') {
				$extend = $unsigned ? 'zext' : 'sext';
				$text .= "  $id.ext = $extend $storage $word to i64\n";
				$word = "$id.ext";
			}
			return $text . $this->dump_word($shape, $word, $indent);
		}
		throw new \RuntimeException("Unavailable in runtime_2: diagnostic payload {$shape->shape->name} ($shape->storage)");
	}

	/** Scalar expressions and stored members both arrive as normalized words. */
	private function dump_word(lowered_structural_shape $shape, string $word, string $indent): string
	{
		if ($shape->storage === 'bool') return $this->dump_boolean($word, $indent);
		if ($shape->storage === 'f64') {
			if ($this->archive) throw new \RuntimeException('Unavailable in runtime_2: floating diagnostics require an application unit');
			$this->dump_float_helpers();
			return $this->dump_bytes($indent) . $this->dump_call_status("@dump.float(i64 $word)", '%dump.float.' . $this->next++);
		}
		if (!in_array($shape->shape, [encoding_shape::signed_integer, encoding_shape::unsigned_integer], true)) {
			throw new \LogicException('Expected a prepared scalar diagnostic word');
		}
		return $this->dump_bytes($indent . 'int(')
			. $this->print_word($word, $shape->shape === encoding_shape::unsigned_integer) . $this->dump_bytes(")\n");
	}

	/** Read fields in prepared schema order, following the owner's physical base paths.
	 * @param array<string,true> $ancestors */
	private function dump_record(lowered_dump $dump, lowered_structural_shape $shape, string $source, int $depth,
		array $ancestors, string $id): string
	{
		$name = $shape->record;
		if (isset($ancestors[$name])) throw new \RuntimeException('Unavailable in runtime_2: recursive diagnostic schema');
		$ancestors[$name] = true;
		$record = $dump->records[$name];
		$layout = $this->records[$name];
		$indent = str_repeat('  ', $depth);
		$label = substr($id, 1);
		$shared = $shape->shape === encoding_shape::owner;
		$text = '';
		if ($shared) {
			$this->ownership();
			$text = "  $id.owner = load ptr, ptr $source\n  $id.present = icmp ne ptr $id.owner, null\n"
				. "  br i1 $id.present, label %$label.record, label %$label.absent\n$label.record:\n"
				. "  $id.record.base = getelementptr %control, ptr $id.owner, i32 1\n";
			$source = "$id.record.base";
		}
		$text .= $this->dump_bytes($indent . "object($record->name)(" . count($record->fields) . ") {\n");
		foreach ($record->fields as $field => $member) {
			$base = $layout;
			$container = $source;
			$cursor = '%dump.field.' . $this->next++;
			foreach ($record->bases[$field] ?? [] as $index => $next) {
				$offset = $base->indices[lowered_layout::BASE];
				$type = $this->record_type($base);
				$address = "$cursor.base$index";
				$text .= "  $address = getelementptr $type, ptr $container, i32 0, i32 $offset\n";
				$container = $address;
				$base = $this->records[$next];
			}
			$type = $this->record_type($base);
			$index = $base->indices[$field];
			$text .= $this->dump_bytes($indent . "  [\"$field\"]=>\n")
				. "  $cursor = getelementptr $type, ptr $container, i32 0, i32 $index\n"
				. $this->dump_shape($dump, $member, $cursor, $this->member_type($base, $field), $depth + 1, $ancestors);
		}
		$text .= $this->dump_bytes($indent . "}\n");
		if (!$shared) return $text;
		return $text . "  br label %$label.done\n$label.absent:\n" . $this->dump_bytes($indent . "NULL\n")
			. "  br label %$label.done\n$label.done:\n";
	}

	/** Read the payload only on the present branch of its lowered nullable layout.
	 * @param array<string,true> $ancestors */
	private function dump_nullable(lowered_dump $dump, lowered_structural_shape $shape, string $source, int $depth,
		array $ancestors, string $id): string
	{
		$kind = $shape->storage;
		$label = substr($id, 1);
		if ($kind === 'nullable_string') {
			$ops = $this->nullable_ops($kind);
			$start = "  $id.present = call i1 $ops.present(ptr $source)\n";
			$address = '';
			$payload = $source;
			$storage = 'string';
		} elseif (($layout = $this->records[$kind] ?? null)?->reserved_owner !== null
			&& $shape->element->projection !== null && $layout->fields['payload'] === $shape->element->storage) {
			$ops = $this->nullable_ops($kind);
			$start = "  $id.present = call i1 $ops.present(ptr $source)\n";
			$address = '';
			$payload = $source;
			$storage = $layout->fields['payload'];
		} elseif ($layout !== null && array_keys($layout->fields) === ['present', 'payload']) {
			$type = $this->record_type($layout);
			$present = $this->member_type($layout, 'present');
			$start = "  $id.flag = getelementptr $type, ptr $source, i32 0, i32 0\n"
				. "  $id.state = load $present, ptr $id.flag\n  $id.present = icmp ne $present $id.state, 0\n";
			$address = "  $id.payload = getelementptr $type, ptr $source, i32 0, i32 1\n";
			$payload = "$id.payload";
			$storage = $this->member_type($layout, 'payload');
		} else {
			throw new \RuntimeException("Unavailable in runtime_2: diagnostic nullable storage $kind");
		}
		return $start . "  br i1 $id.present, label %$label.live, label %$label.absent\n$label.live:\n"
			. $address . $this->dump_shape($dump, $shape->element, $payload, $storage, $depth, $ancestors)
			. "  br label %$label.done\n$label.absent:\n" . $this->dump_bytes(str_repeat('  ', $depth) . "NULL\n")
			. "  br label %$label.done\n$label.done:\n";
	}

	/** Visit the provider's occupied dense columns. The borrowed slots never cross a user call. */
	private function dump_collection(lowered_dump $dump, lowered_structural_shape $shape, string $source, int $depth,
		array $ancestors, string $id): string
	{
		$this->requirements->need(Runtime_Requirements::COLLECTION_DIAGNOSTICS);
		$layout = $this->records[$shape->storage];
		[$values, $stride, $member] = $this->dump_collection_column($layout, $shape->projection, $source, "$id.values");
		$element = $shape->element;
		$record = $element->shape === encoding_shape::record;
		$matches = match (true) {
			$record => $element->record === $member && isset($this->records[$member]),
			$element->shape === encoding_shape::owner => $member === 'shared' && isset($this->records[$element->record]),
			$element->storage === 'string' => $member === 'string',
			default => in_array($member, ['i64', 'u64', 'f64', ...lowered_layout::NARROW_WORDS], true),
		};
		if ($member !== $shape->slot || !$matches) {
			throw new \RuntimeException('Unavailable in runtime_2: diagnostic collection element storage');
		}
		$label = substr($id, 1);
		$indent = str_repeat('  ', $depth);
		$text = $values;
		$key = "$id.position";
		$key_read = '';
		if ($shape->keys !== null) {
			[$keys, $key_stride, $key_member] = $this->dump_collection_column($layout, $shape->keys, $source, "$id.keys");
			if ($key_member !== ($shape->text_key ? 'string' : 'i64')) {
				throw new \LogicException('Unqualified diagnostic key storage');
			}
			$text .= $keys;
			$key_read = "  $id.key = getelementptr [$key_stride x i8], ptr $id.keys.data, i64 $id.position\n";
			if ($shape->text_key) {
				$key_read .= $this->dump_text("$id.key", $indent . '  ', key: true);
			} else {
				$key = "$id.number";
				$key_read .= "  $key = load i64, ptr $id.key\n";
			}
		}
		if (!$shape->text_key) {
			$key_read .= $this->dump_bytes($indent . '  [') . $this->print_word($key) . $this->dump_bytes("]=>\n");
		}
		$storage = $record ? $this->record_type($this->records[$member]) : (self::narrow($member) ?? 'i64');
		return $text . $this->dump_bytes($indent . 'array(') . $this->print_word("$id.values.size") . $this->dump_bytes(") {\n")
			. "  br label %$label.start\n$label.start:\n  br label %$label.test\n$label.test:\n"
			. "  $id.position = phi i64 [0, %$label.start], [$id.next, %$label.advance]\n"
			. "  $id.more = icmp ult i64 $id.position, $id.values.size\n"
			. "  br i1 $id.more, label %$label.item, label %$label.done\n$label.item:\n"
			. $key_read . "  $id.value = getelementptr [$stride x i8], ptr $id.values.data, i64 $id.position\n"
			. $this->dump_shape($dump, $shape->element, "$id.value", $storage, $depth + 1, $ancestors)
			. "  br label %$label.advance\n$label.advance:\n  $id.next = add nuw i64 $id.position, 1\n"
			. "  br label %$label.test\n$label.done:\n" . $this->dump_bytes($indent . "}\n");
	}

	/** @return array{string,int,string} Borrowed column view, element stride and physical element slot. */
	private function dump_collection_column(lowered_layout $layout, string $field, string $source, string $id): array
	{
		$buffer = $layout->buffer_slot($field) ?? throw new \LogicException('Missing diagnostic column layout');
		$member = compact_buffer::child($buffer);
		$type = $this->record_type($layout);
		$index = $layout->indices[$field];
		$address = new scalar_place(substr($id, 1) . '.owner', 'sequence');
		$address->bind_buffer($buffer);
		$text = "  %$address->name = getelementptr $type, ptr $source, i32 0, i32 $index\n"
			. $this->view($address, $id);
		return [$text, $this->geometry($member)->stride, $member];
	}

	/** Select the literal diagnostic spelling for a Boolean word. */
	private function dump_boolean(string $word, string $indent): string
	{
		$id = '%dump.bool.' . $this->next++;
		$yes = $this->literal("bool(true)\n");
		$no = $this->literal("bool(false)\n");
		return $this->dump_bytes($indent)
			. "  $id.truth = icmp ne i64 $word, 0\n  $id.data = select i1 $id.truth, ptr $yes, ptr $no\n"
			. "  $id.length = select i1 $id.truth, i64 11, i64 12\n"
			. $this->output_bytes("$id.data", "$id.length", $id);
	}
}
