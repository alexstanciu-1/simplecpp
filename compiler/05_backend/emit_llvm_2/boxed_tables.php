<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Private boxed tables use the target's shared control and one ordered row buffer.
 * Stage 3 M12 keep ordered row storage behind common table operations.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::LLVM_INSTRUCTIONS, Responsibility::LLVM_CONTROL)]
#[MigrationPending('M12')]
trait Llvm2_Private_Boxed_Tables
{
	/** The table ABI uses one bit for both copy-on-write and bootstrapping a null root. */
	private static function private_boxed_cow(string $family): int /** uint8 */
	{
		$policy = type_registry::INLINE_BOXED_SCALARS['families'][$family] ?? null;
		return match ([$policy['copy'] ?? null, $policy['null_write'] ?? null]) {
			['cow', 'bootstrap'] => 1,
			['shared_container_identity', 'reject'] => 0,
			default => throw new \LogicException("Unqualified Runtime 2 boxed table policy for $family"),
		};
	}

	/** Adapt the same retained slot operations to the existing range descriptor. */
	private function boxed_element_ops(): string
	{
		$name = '@element.boxed';
		if (isset($this->globals[$name])) return $name;
		$this->private_boxed_tables();
		$this->globals[$name] = <<<IR
define internal i1 $name.acquire(ptr %context, ptr %dst, ptr %src, i64 %count) {
entry:
  br label %test
test:
  %i = phi i64 [0, %entry], [%next, %copy]
  %end = icmp eq i64 %i, %count
  br i1 %end, label %done, label %copy
copy:
  %to = getelementptr %boxed.value, ptr %dst, i64 %i
  %from = getelementptr %boxed.value, ptr %src, i64 %i
  call void @boxed.copy(ptr %to, ptr %from)
  %next = add nuw i64 %i, 1
  br label %test
done:
  ret i1 true
}
define internal void $name.retire(ptr %context, ptr %base, i64 %count) {
entry:
  br label %test
test:
  %left = phi i64 [%count, %entry], [%i, %drop]
  %empty = icmp eq i64 %left, 0
  br i1 %empty, label %done, label %drop
drop:
  %i = sub nuw i64 %left, 1
  %slot = getelementptr %boxed.value, ptr %base, i64 %i
  call void @boxed.reset(ptr %slot)
  br label %test
done:
  ret void
}
define internal i1 $name.replace(ptr %context, ptr %dst, ptr %src) {
  call void @boxed.assign(ptr %dst, ptr %src)
  ret i1 true
}

IR;
		return $name;
	}

	/** Render the bounded table operations and their existing unwind edges.
	 * @param array<string,int> $tags
	 */
	private function private_boxed_instruction(scalar_instruction $step, string $slot, array $tags): ?string
	{
		$id = '%boxed.' . $this->next++;
		switch ($step->op) {
			case scalar_opcode::box_copy:
			case scalar_opcode::box_assign:
				$this->private_boxed_tables();
				$operation = $step->op === scalar_opcode::box_copy ? 'copy' : 'assign';
				$from = self::operand($step->arguments[1]);
				return "  call void @boxed.$operation(ptr $slot, ptr $from)\n";
			case scalar_opcode::box_string:
				if (!isset($tags['string'])) return null;
				$this->private_boxed_tables();
				$source = self::operand($step->arguments[1]);
				return "  $id = call ptr @boxed.text.make(ptr $source)\n  $id.ok = icmp ne ptr $id, null\n"
					. $this->guard("$id.ok", 'allocation_failed')
					. "  $id.word = ptrtoint ptr $id to i64\n"
					. "  $id.value = insertvalue %boxed.value {i64 {$tags['string']}, i64 0, i64 0}, i64 $id.word, 1\n"
					. "  store %boxed.value $id.value, ptr $slot\n";
			case scalar_opcode::box_container:
				return $this->private_boxed_container($slot, $step->arguments[1] ?? 0, $id);
			case scalar_opcode::box_set:
			case scalar_opcode::box_set_index:
				if ($step->op === scalar_opcode::box_set && !inline_box_type_definition::has_private_string_keys()) return null;
				$this->private_boxed_tables();
				[$key_source, $key_args] = $this->private_boxed_key($step->arguments[1], $id);
				$value = $step->arguments[2];
				$cow = self::private_boxed_cow($step->arguments[0]->type);
				$text_key = (int)($step->arguments[1] instanceof scalar_place);
				$fresh_append = $step->arguments[3] ?? 0;
				$operand = self::operand($value);
				$input = $value instanceof scalar_place ? "  $id.value = load %boxed.value, ptr $operand\n"
					: "  $id.value = insertvalue %boxed.value {i64 {$tags['int64']}, i64 0, i64 0}, i64 $operand, 1\n";
				return $key_source . $input . "  $id.state = call i64 @boxed.set(ptr $slot, i1 $cow, i1 $text_key, i1 false, i1 $fresh_append, $key_args, %boxed.value $id.value)\n"
					. $this->private_boxed_check("$id.state", $id);
			case scalar_opcode::box_size:
				$this->private_boxed_tables();
				$out = '%' . $step->result;
				return "  $out = call i64 @boxed.limit(ptr $slot)\n"
					. "  $id.valid = icmp sge i64 $out, 0\n"
					. $this->guard("$id.valid", 'boxed_expected_container');
			case scalar_opcode::box_read:
			case scalar_opcode::box_lookup:
				if (!inline_box_type_definition::has_private_string_keys()) return null;
				// Both key forms use the same checked receiver and result lifetime.
			case scalar_opcode::box_read_index:
			case scalar_opcode::box_lookup_index:
				$this->private_boxed_tables();
				[$key_source, $key_args] = $this->private_boxed_key($step->arguments[1], $id);
				$text = $key_source . "  $id = call {i64, %boxed.value} @boxed.get(ptr $slot, $key_args)\n"
					. "  $id.state = extractvalue {i64, %boxed.value} $id, 0\n"
					. $this->private_boxed_check("$id.state", $id)
					. "  $id.value = extractvalue {i64, %boxed.value} $id, 1\n";
				if ($step->op === scalar_opcode::box_read_index || $step->op === scalar_opcode::box_read) {
					return $text . $this->inline_box_to_int('%boxed.value', "$id.value", '%' . $step->result, $tags, false);
				}
				$out = self::operand($step->arguments[2]);
				return $text . "  $id.owner = call ptr @boxed.owner(%boxed.value $id.value)\n"
					. "  call void @retain(ptr $id.owner)\n  store %boxed.value $id.value, ptr $out\n";
			default:
				return null;
		}
	}

	/** Allocate an ordinary empty table into a fresh cleanup-armed slot. */
	private function private_boxed_container(string $slot, int|string $capacity, string $id): string
	{
		$this->private_boxed_tables();
		return "  $id = call ptr @boxed.new(i64 " . self::operand($capacity) . ")\n  $id.ok = icmp ne ptr $id, null\n"
			. $this->guard("$id.ok", 'allocation_failed')
			. "  call void @boxed.publish(ptr $slot, ptr $id, i64 0)\n";
	}

	/** Validate all saved keys before checking for duplicate entries. */
	private function private_boxed_initializer(lowered_inline_keyed_box $step, string $id): string
	{
		$this->private_boxed_tables();
		$text = $inserts = '';
		$slot = self::operand($step->out);
		$cow = self::private_boxed_cow($step->out->type);
		foreach ($step->entries as $i => [$key, $value]) {
			$row = "$id.$i";
			[$normalize, $key_args] = $this->private_boxed_key($key, $row, true);
			$text .= $normalize;
			$text_key = (int)($key instanceof scalar_place);
			$operand = self::operand($value);
			$inserts .= "  $row.value = load %boxed.value, ptr $operand\n"
				. "  $row.state = call i64 @boxed.set(ptr $slot, i1 $cow, i1 $text_key, i1 true, i1 false, $key_args, %boxed.value $row.value)\n"
				. $this->private_boxed_check("$row.state", $row);
		}
		return $text . $this->private_boxed_container($slot, count($step->entries), "$id.table") . $inserts;
	}

	/** Select the same prepared path for snapshot and write-back.
	 * @return array{string,string,?string,bool,list<string>}
	 */
	private function private_boxed_path_address(lowered_inline_box_path $path, string $id, bool $publish, bool $append = false): array
	{
		$this->private_boxed_tables();
		$parent = self::operand($path->root);
		$cow = self::private_boxed_cow($path->root->type);
		$text = '';
		$updates = [];
		$keys = $path->keys;
		$leaf = $append ? null : array_pop($keys);
		foreach ($keys as $i => $key) {
			$row = "$id.parent.$i";
			$child = self::operand($path->children[$i]);
			[$normalize, $key_args] = $this->private_boxed_key($key, $row);
			$text .= $normalize . $this->private_boxed_path_child($parent, $key_args, $child, $row, $i === 0);
			if ($publish && $cow) {
				$updates[] = $this->private_boxed_path_publish($parent, $key_args, $key instanceof scalar_place,
					$child, $cow, "$id.write.$i");
			}
			$parent = $child;
		}
		if ($append) return [$text, $parent, null, false, $updates];
		[$normalize, $key_args] = $this->private_boxed_key($leaf, "$id.leaf");
		return [$text . $normalize, $parent, $key_args, $leaf instanceof scalar_place, $updates];
	}

	/** Copy the present leaf. Its owner survives replacement of the root during the RHS. */
	private function private_boxed_path_read(lowered_inline_box_path_read $step, string $id): string
	{
		[$text, $parent, $key] = $this->private_boxed_path_address($step->path, $id, false);
		$slot = self::operand($step->result);
		if ($step->presence_only) return $text . $this->private_boxed_path_presence($step->path, $parent, $key, $slot, $id);
		$leaf = "$id.saved";
		return $text . $this->private_boxed_require($parent, $key, $leaf)
			. "  $id.owner = call ptr @boxed.owner(%boxed.value $leaf.child)\n"
			. "  call void @retain(ptr $id.owner)\n  store %boxed.value $leaf.child, ptr $slot\n";
	}

	/** Only the copy-on-write table protocol bootstraps a null binding. Every other receiver needs a table before fallback. */
	private function private_boxed_path_presence(lowered_inline_box_path $path, string $parent, string $key,
		string $slot, string $id): string
	{
		$label = substr($id, 1);
		$bootstrap = !$path->children && self::private_boxed_cow($path->root->type);
		$text = '';
		if ($bootstrap) {
			$text = "  $id.root = load %boxed.value, ptr $parent\n"
				. "  $id.root.tag = extractvalue %boxed.value $id.root, 0\n  $id.root.null = icmp eq i64 $id.root.tag, 0\n"
				. "  br i1 $id.root.null, label %$label.absent, label %$label.check.root\n$label.absent:\n"
				. "  store i64 0, ptr $slot\n  br label %$label.done\n$label.check.root:\n";
		}
		if (!$path->children) {
			$text .= "  $id.limit = call i64 @boxed.limit(ptr $parent)\n"
				. "  $id.container = icmp sge i64 $id.limit, 0\n"
				. $this->guard("$id.container", 'boxed_expected_container');
		}
		$text .= "  $id.probe = call {i64,%boxed.value} @boxed.get(ptr $parent, $key)\n"
			. "  $id.state = extractvalue {i64,%boxed.value} $id.probe, 0\n"
			. $this->private_boxed_check("$id.state", $id)
			. "  $id.value = extractvalue {i64,%boxed.value} $id.probe, 1\n"
			. "  $id.tag = extractvalue %boxed.value $id.value, 0\n  $id.live = icmp ne i64 $id.tag, 0\n"
			. "  $id.word = zext i1 $id.live to i64\n  store i64 $id.word, ptr $slot\n";
		return $bootstrap ? $text . "  br label %$label.done\n$label.done:\n" : $text;
	}

	/** Descend again after RHS completion. Publish detached copies back from the leaf. */
	private function private_boxed_path_store(lowered_inline_box_path_store $step, string $id): string
	{
		[$text, $parent, $key, $text_key, $updates] = $this->private_boxed_path_address($step->path, $id, true, $step->append);
		$cow = self::private_boxed_cow($step->path->root->type);
		$value = self::operand($step->value);
		if ($step->append) $text .= $this->private_boxed_path_append($parent, $value, $cow, "$id.leaf");
		else {
			if ($step->require_leaf) $text .= $this->private_boxed_require($parent, $key, "$id.recheck");
			$text .= $this->private_boxed_path_publish($parent, $key, $text_key, $value, $cow, "$id.leaf");
		}
		return $text . implode('', array_reverse($updates));
	}

	/** Derive the new key from the reached post-RHS table, then reuse checked insertion. */
	private function private_boxed_path_append(string $parent, string $value, int $cow /** uint8 */, string $id): string
	{
		$this->private_boxed_append_helper();
		return "  $id.value = load %boxed.value, ptr $value\n"
			. "  $id.state = call i64 @boxed.append(ptr $parent, i1 $cow, %boxed.value $id.value)\n"
			. $this->private_boxed_check("$id.state", $id);
	}

	/** Packed tables use their dense length. Materialized tables inspect live integer rows only. */
	private function private_boxed_append_helper(): void
	{
		if (isset($this->globals['boxed.append'])) return;
		$marker = $this->owner_key('boxed_table', 'materialized');
		$limit = self::diagnostic('packed_append_key_limit');
		$this->globals['boxed.append'] = <<<IR
define internal i64 @boxed.append(ptr %slot, i1 %mixed, %boxed.value %value) {
entry:
  %current = load %boxed.value, ptr %slot
  %owner = call ptr @boxed.table.owner(%boxed.value %current)
  %empty = icmp eq ptr %owner, null
  br i1 %empty, label %prepare, label %select
select:
  %table = getelementptr %control, ptr %owner, i32 1
  %size.slot = getelementptr %boxed.table, ptr %table, i32 0, i32 1
  %size = load i64, ptr %size.slot
  %shape = extractvalue %boxed.value %current, 2
  %array = icmp eq i64 %shape, 1
  %ordinary = icmp eq i64 %shape, 0
  %marked = call i1 @owner.includes(ptr %owner, ptr $marker)
  %packed = xor i1 %marked, true
  %dense.ordinary = and i1 %ordinary, %packed
  %dense = or i1 %array, %dense.ordinary
  br i1 %dense, label %prepare, label %open
open:
  %rows = load ptr, ptr %table
  br label %test
test:
  %i = phi i64 [0, %open], [%advance, %visit]
  %next.key = phi i64 [0, %open], [%next, %visit]
  %end = icmp eq i64 %i, %size
  br i1 %end, label %prepare, label %visit
visit:
  %row = getelementptr %boxed.row, ptr %rows, i64 %i
  %encoded = load i64, ptr %row
  %text = trunc i64 %encoded to i1
  %integer = xor i1 %text, true
  %index = lshr i64 %encoded, 1
  %candidate = add nuw i64 %index, 1
  %greater = icmp ugt i64 %candidate, %next.key
  %replace = and i1 %greater, %integer
  %next = select i1 %replace, i64 %candidate, i64 %next.key
  %advance = add nuw i64 %i, 1
  br label %test
prepare:
  %key = phi i64 [0, %entry], [%size, %select], [%next.key, %test]
  %allowed = icmp ule i64 %key, 2147483647
  br i1 %allowed, label %append, label %exhausted
append:
  %state = call i64 @boxed.set(ptr %slot, i1 %mixed, i1 false, i1 false, i1 true, i64 %key, ptr null, %boxed.value %value)
  ret i64 %state
exhausted:
  ret i64 $limit
}

IR;
	}

	/** Each reached intermediate must be a container, including the root of a nested path. */
	private function private_boxed_path_child(string $parent, string $key_args, string $child, string $id, bool $first): string
	{
		$text = '';
		if ($first) {
			$text = "  $id.limit = call i64 @boxed.limit(ptr $parent)\n"
				. "  $id.container = icmp sge i64 $id.limit, 0\n"
				. $this->guard("$id.container", 'boxed_expected_container');
		}
		return $text . $this->private_boxed_require($parent, $key_args, $id)
			. "  $id.owner = call ptr @boxed.table.owner(%boxed.value $id.child)\n"
			. "  $id.live = icmp ne ptr $id.owner, null\n"
			. $this->guard("$id.live", 'boxed_expected_container')
			. "  call void @retain(ptr $id.owner)\n  store %boxed.value $id.child, ptr $child\n";
	}

	/** Require the key while preserving a present null as a valid result. */
	private function private_boxed_require(string $parent, string $key_args, string $id): string
	{
		$label = substr($id, 1);
		return "  $id.result = call {i64,%boxed.value} @boxed.get(ptr $parent, $key_args)\n"
			. "  $id.state = extractvalue {i64,%boxed.value} $id.result, 0\n"
			. $this->private_boxed_check("$id.state", $id)
			. "  $id.child = extractvalue {i64,%boxed.value} $id.result, 1\n"
			. "  $id.tag = extractvalue %boxed.value $id.child, 0\n"
			. "  $id.null = icmp eq i64 $id.tag, 0\n"
			. "  br i1 $id.null, label %$label.presence, label %$label.present\n$label.presence:\n"
			. "  $id.has = call {i64,i64} @boxed.has(ptr $parent, $key_args)\n"
			. "  $id.found = extractvalue {i64,i64} $id.has, 1\n"
			. "  $id.absent = icmp eq i64 $id.found, 0\n"
			. "  br i1 $id.absent, label %$label.missing, label %$label.present\n$label.missing:\n"
			. $this->propagate(self::diagnostic('boxed_missing_key')) . "$label.present:\n";
	}

	/** The selected key already owns any bytes needed by this checked insertion. */
	private function private_boxed_path_publish(string $parent, string $key_args, bool $text, string $value,
		int $cow /** uint8 */, string $id): string
	{
		$text_key = (int)$text;
		return "  $id.value = load %boxed.value, ptr $value\n"
			. "  $id.state = call i64 @boxed.set(ptr $parent, i1 $cow, i1 $text_key, i1 false, i1 false, $key_args, %boxed.value $id.value)\n"
			. $this->private_boxed_check("$id.state", $id);
	}

	/** The prepared key is a word or one borrowed canonical text slot. @return array{string,string} */
	private function private_boxed_key(int|string|scalar_place $source, string $id, bool $check_range = false): array
	{
		$key = self::operand($source);
		$text = '';
		$word = $key;
		$bytes = 'null';
		if ($source instanceof scalar_place) {
			if ($source->type !== 'string') throw new \LogicException('Unqualified boxed table key');
			$word = "$id.index";
			$bytes = "$id.text";
			$text = "  $word = call i64 @boxed.key.index(ptr $key)\n"
				. "  $id.bytes = icmp eq i64 $word, -1\n"
				. "  $bytes = select i1 $id.bytes, ptr $key, ptr null\n";
		}
		if ($check_range) {
			$text .= "  $id.bounded = icmp ule i64 $word, 2147483647\n"
				. "  $id.valid.key = or i1 $id.bounded, " . ($source instanceof scalar_place ? "$id.bytes" : 'false') . "\n"
				. $this->guard("$id.valid.key", 'packed_integer_key_limit');
		}
		return [$text, "i64 $word, ptr $bytes"];
	}

	/** Publish a shared immutable canonical string only after checked copy succeeds. */
	private function private_boxed_text_operations(string $allocate, string $free): string
	{
		$key = $this->text_key();
		$type = $this->buffer_type($key);
		$ops = $this->buffer_ops($key);
		$copy = $this->owner_copy($key, $ops);
		return <<<IR
@boxed.text.descriptor = private constant %owner_descriptor {ptr @boxed.text.finish, ptr null, ptr null}

define internal void @boxed.text.finish(ptr %text, i1 %complete) {
  call void $ops.drop(ptr %text)
  ret void
}

define internal ptr @boxed.text.make(ptr %source) {
  %owner = call $allocate(i64 ptrtoint (ptr getelementptr ({%control, $type}, ptr null, i32 1) to i64))
  %denied = icmp eq ptr %owner, null
  br i1 %denied, label %failed, label %alignment
alignment:
  %word = ptrtoint ptr %owner to i64
  %low = and i64 %word, 7
  %aligned = icmp eq i64 %low, 0
  br i1 %aligned, label %copy, label %free
copy:
  %text = getelementptr %control, ptr %owner, i32 1
  call void $ops.init(ptr %text)
  %ready = call i1 $copy(ptr %text, ptr %source)
  br i1 %ready, label %publish, label %drop
drop:
  call void $ops.drop(ptr %text)
  br label %free
free:
  call $free(ptr %owner)
  br label %failed
publish:
  store %control {i32 1, i32 1, i32 1, ptr @boxed.text.descriptor}, ptr %owner
  ret ptr %owner
failed:
  ret ptr null
}

IR;
	}

	/** The first generation keeps its raw integer row words. The second tags aligned key owners. */
	private function private_boxed_key_operations(string $allocate, string $free): string
	{
		if (!inline_box_type_definition::has_private_string_keys()) return <<<'IR'
define internal ptr @boxed.key.owner(i64 %word) {
  ret ptr null
}
define internal i64 @boxed.key.make(i64 %key, ptr %text) {
  ret i64 %key
}
define internal i1 @boxed.key.equal(i64 %row, i64 %key, ptr %text) {
  %same = icmp eq i64 %row, %key
  ret i1 %same
}
IR;
		$view = $this->key_view('text');
		$owned = inline_box_type_definition::has_private_owned_text();
		$storage = $owned ? $this->private_boxed_text_operations($allocate, $free) : <<<'IR'
%boxed.key.bytes = type {i64, [0 x i8]}
@boxed.key.descriptor = private constant %owner_descriptor {ptr @boxed.key.finish, ptr null, ptr null}

define internal void @boxed.key.finish(ptr %payload, i1 %complete) {
  ret void
}

IR;
		if ($owned) {
			$equal = $this->key_operation(new lowered_descriptor(descriptor_role::equality, 'text'));
			$comparison = <<<IR
length:
  %payload = getelementptr %control, ptr %owner, i32 1
  %matches = call i64 $equal(ptr %payload, ptr %text)
  %same.bytes = icmp ne i64 %matches, 0
  ret i1 %same.bytes
no:
  ret i1 false

IR;
			$make = <<<'IR'
copy:
  %owner = call ptr @boxed.text.make(ptr %text)
  %has.owner = icmp ne ptr %owner, null
  %word = ptrtoint ptr %owner to i64
  %tagged = or i64 %word, 1
  %result = select i1 %has.owner, i64 %tagged, i64 0
  ret i64 %result

IR;
		} else {
			$compare = $this->external('compare');
			$comparison = <<<IR
length:
$view
  %payload = getelementptr %control, ptr %owner, i32 1
  %size = load i64, ptr %payload
  %matches.length = icmp eq i64 %size, %text.n
  br i1 %matches.length, label %matched, label %no
matched:
  br i1 %text.empty, label %yes, label %compare
compare:
  %bytes = getelementptr %boxed.key.bytes, ptr %payload, i32 0, i32 1
  %difference = call $compare(ptr %bytes, ptr %text.data, i64 %size)
  %same.bytes = icmp eq i32 %difference, 0
  ret i1 %same.bytes
no:
  ret i1 false
yes:
  ret i1 true

IR;
			$make = <<<IR
copy:
$view
  %header = ptrtoint ptr getelementptr ({%control, %boxed.key.bytes}, ptr null, i32 1) to i64
  %total = add nuw i64 %header, %text.n
  %owner = call $allocate(i64 %total)
  %denied = icmp eq ptr %owner, null
  br i1 %denied, label %failed, label %alignment
alignment:
  %word = ptrtoint ptr %owner to i64
  %low = and i64 %word, 7
  %aligned = icmp eq i64 %low, 0
  br i1 %aligned, label %publish, label %invalid
invalid:
  call $free(ptr %owner)
  br label %failed
publish:
  store %control {i32 1, i32 1, i32 1, ptr @boxed.key.descriptor}, ptr %owner
  %payload = getelementptr %control, ptr %owner, i32 1
  store i64 %text.n, ptr %payload
  br i1 %text.empty, label %done, label %copy.bytes
copy.bytes:
  %bytes = getelementptr %boxed.key.bytes, ptr %payload, i32 0, i32 1
  call void @llvm.memcpy.p0.p0.i64(ptr %bytes, ptr %text.data, i64 %text.n, i1 false)
  br label %done
done:
  %tagged = or i64 %word, 1
  ret i64 %tagged
failed:
  ret i64 0

IR;
		}
		return <<<IR
$storage
define internal ptr @boxed.key.owner(i64 %word) {
  %bit = and i64 %word, 1
  %tagged = icmp ne i64 %bit, 0
  %address = and i64 %word, -2
  %owner = inttoptr i64 %address to ptr
  %selected = select i1 %tagged, ptr %owner, ptr null
  ret ptr %selected
}

; Match the published unsigned decimal classification before checking the packed range.
define internal i64 @boxed.key.index(ptr %text) {
entry:
$view
  %long = icmp ugt i64 %text.n, 10
  %skip = or i1 %text.empty, %long
  br i1 %skip, label %bytes, label %leading
leading:
  %first = load i8, ptr %text.data
  %zero = icmp eq i8 %first, 48
  %multiple = icmp ugt i64 %text.n, 1
  %noncanonical = and i1 %zero, %multiple
  br i1 %noncanonical, label %bytes, label %read
read:
  %i = phi i64 [0, %leading], [%next, %accumulate]
  %number = phi i64 [0, %leading], [%value, %accumulate]
  %byte = getelementptr i8, ptr %text.data, i64 %i
  %char = load i8, ptr %byte
  %digit = sub i8 %char, 48
  %decimal = icmp ule i8 %digit, 9
  br i1 %decimal, label %accumulate, label %bytes
accumulate:
  %delta = zext i8 %digit to i64
  %prefix = mul nuw i64 %number, 10
  %value = add nuw i64 %prefix, %delta
  %next = add nuw i64 %i, 1
  %finished = icmp eq i64 %next, %text.n
  br i1 %finished, label %classify, label %read
classify:
  %bounded = icmp ule i64 %value, 4294967295
  %result = select i1 %bounded, i64 %value, i64 -1
  ret i64 %result
bytes:
  ret i64 -1
}

define internal i1 @boxed.key.equal(i64 %row, i64 %key, ptr %text) {
  %is.text = icmp ne ptr %text, null
  br i1 %is.text, label %select, label %number
number:
  %encoded = shl i64 %key, 1
  %same.number = icmp eq i64 %row, %encoded
  ret i1 %same.number
select:
  %owner = call ptr @boxed.key.owner(i64 %row)
  %matches.kind = icmp ne ptr %owner, null
  br i1 %matches.kind, label %length, label %no
$comparison
}

; Nothing borrows the caller's slot after commit.
define internal i64 @boxed.key.make(i64 %key, ptr %text) {
  %is.text = icmp ne ptr %text, null
  br i1 %is.text, label %copy, label %number
number:
  %encoded = shl i64 %key, 1
  ret i64 %encoded
$make
}

IR;
	}

	/** The isolated authoring proof receives only existing typed slot operations. */
	private function private_boxed_json_call(lowered_runtime_call $step, string $id): string
	{
		if (!inline_box_type_definition::has_private_json_probe()) throw new \LogicException('Expected the boxed JSON proof profile');
		$this->private_boxed_tables();
		$a = self::operand($step->arguments[0]->value);
		$b = isset($step->arguments[1]) ? self::operand($step->arguments[1]->value) : '';
		$out = $step->result === null ? '' : self::operand($step->result);
		return match ($step->operation) {
			'boxed.json.mark' => "  $id.size = call i64 @boxed.limit(ptr $a)\n"
				. "  $id.empty = icmp eq i64 $id.size, 0\n" . $this->guard("$id.empty", 'boxed_expected_container')
				. "  $id.object = icmp ne i64 $b, 0\n  $id.shape = select i1 $id.object, i64 2, i64 1\n"
				. "  $id.slot = getelementptr %boxed.value, ptr $a, i32 0, i32 2\n  store i64 $id.shape, ptr $id.slot\n",
			'boxed.json.inspect' => "  $id.bits = icmp ne i64 $b, 0\n"
				. "  $id.word = call i64 @boxed.json.inspect(ptr $a, i1 $id.bits)\n  store i64 $id.word, ptr $out\n",
			'boxed.json.remove' => $this->private_boxed_keyed_boolean($step, $id),
			'boxed.json.key' => "  $id.word = call i64 @boxed.key.index(ptr $a)\n  store i64 $id.word, ptr $out\n",
			'boxed.json.identity' => "  $id.value = load %boxed.value, ptr $a\n"
				. "  $id.owner = call ptr @boxed.table.owner(%boxed.value $id.value)\n"
				. "  $id.identity = ptrtoint ptr $id.owner to i64\n  store i64 $id.identity, ptr $out\n",
			'boxed.json.float' => "  $id.value = load %boxed.value, ptr $a\n"
				. "  $id.tag = extractvalue %boxed.value $id.value, 0\n"
				. "  $id.number = icmp eq i64 $id.tag, 3\n"
				. $this->guard("$id.number", 'boxed_scalar_kind')
				. "  $id.bits = extractvalue %boxed.value $id.value, 1\n  store i64 $id.bits, ptr $out\n",
			'boxed.json.number' => $this->private_boxed_json_number($a, $b, $id, $out),
			default => throw new \LogicException('Unqualified boxed JSON proof operation'),
		};
	}

	/** The probe fixes libc's private locale ABI without changing the project's locale. */
	private function private_boxed_json_number(string $source, string $value, string $id, string $out): string
	{
		$view = $this->key_view('text');
		$c = $this->literal('C');
		$float_tag = type_registry::INLINE_BOXED_SCALARS['tags']['float64'];
		$locale = Llvm2_Target::json_locale();
		$mask = $locale['numeric_mask'];
		$bindings = $locale['external'];
		$create = $this->external('json_locale_create', $bindings);
		$base = count($bindings['json_locale_create'][2]) === 3 ? ', ptr null' : '';
		$free = $this->external('json_locale_free', $bindings);
		$parse = $this->external('json_strtod_l', $bindings);
		$this->globals['boxed.json.number'] ??= <<<IR
define internal i64 @boxed.json.number(ptr %text, ptr %out) {
entry:
$view
  br i1 %text.empty, label %absent, label %acquire
acquire:
  %locale = call $create(i32 $mask, ptr $c$base)
  %failed = icmp eq ptr %locale, null
  br i1 %failed, label %allocation, label %convert
allocation:
  ret i64 -1
convert:
  %end = alloca ptr, align 8
  %value = call $parse(ptr %text.data, ptr %end, ptr %locale)
  call $free(ptr %locale)
  %stop = load ptr, ptr %end
  %expected = getelementptr i8, ptr %text.data, i64 %text.n
  %complete = icmp eq ptr %stop, %expected
  %bits = bitcast double %value to i64
  %exponent = and i64 %bits, 9218868437227405312
  %finite = icmp ne i64 %exponent, 9218868437227405312
  %valid = and i1 %complete, %finite
  br i1 %valid, label %present, label %absent
present:
  %old = load %boxed.value, ptr %out
  %owner = call ptr @boxed.owner(%boxed.value %old)
  %ready = insertvalue %boxed.value {i64 $float_tag, i64 0, i64 0}, i64 %bits, 1
  store %boxed.value %ready, ptr %out
  call void @release(ptr %owner)
  ret i64 1
absent:
  ret i64 0
}

IR;
		return "  $id.word = call i64 @boxed.json.number(ptr $source, ptr $value)\n"
			. "  $id.available = icmp sge i64 $id.word, 0\n"
			. $this->guard("$id.available", 'allocation_failed')
			. "  store i64 $id.word, ptr $out\n";
	}

	/** Dispatch only the private table equivalents of prepared boxed calls. */
	private function private_boxed_call(lowered_runtime_call $step, string $id): ?string
	{
		$source = $step->arguments[0]->value ?? null;
		if (!$source instanceof scalar_place || !isset(type_registry::BOXED_STORAGE[$source->type])) return null;
		$slot = self::operand($source);
		if ($step->operation === 'boxed.extract' || $step->operation === 'boxed.require-integer') {
			return $this->private_boxed_extract($step, $id, $source);
		}
		if ($step->operation === 'boxed.cross_family') return $this->private_boxed_cross_family($step, $id, $source);
		if ($step->operation === 'box_kind' && ($kind = $step->box_plan?->kind) !== null) {
			if ($kind === value_kind::container && inline_box_type_definition::has_private_materialized()) {
				$this->private_boxed_tables();
				$out = self::operand($step->result);
				return "  $id.value = load %boxed.value, ptr $slot\n"
					. "  $id.owner = call ptr @boxed.table.owner(%boxed.value $id.value)\n"
					. "  $id.matches = icmp ne ptr $id.owner, null\n  $id.word = zext i1 $id.matches to i64\n"
					. "  store i64 $id.word, ptr $out\n";
			}
			$identity = match ($kind) {
				value_kind::null => 'null_t',
				value_kind::boolean => 'bool_t',
				value_kind::integer => 'int64',
				value_kind::floating => 'float64',
				value_kind::string => 'string',
				default => null,
			};
			$tag = type_registry::INLINE_BOXED_SCALARS['tags'][$identity] ?? null;
			if ($tag === null) return null;
			$this->private_boxed_tables();
			$out = self::operand($step->result);
			return "  $id.value = load %boxed.value, ptr $slot\n  $id.tag = extractvalue %boxed.value $id.value, 0\n"
				. "  $id.matches = icmp eq i64 $id.tag, $tag\n  $id.word = zext i1 $id.matches to i64\n"
				. "  store i64 $id.word, ptr $out\n";
		}

		switch ($step->operation) {
			case 'boxed.is_packed':
				if (!inline_box_type_definition::has_private_packed_history() || count($step->arguments) !== 1
					|| $step->result?->type !== 'i64') throw new \LogicException('Unqualified Runtime 2 packed history observation');
				$this->private_boxed_tables();
				$marker = $this->owner_key('boxed_table', 'materialized');
				$out = self::operand($step->result);
				return "  $id.value = load %boxed.value, ptr $slot\n"
					. "  $id.owner = call ptr @boxed.table.owner(%boxed.value $id.value)\n"
					. "  $id.present = icmp ne ptr $id.owner, null\n"
					. "  $id.materialized = call i1 @owner.includes(ptr $id.owner, ptr $marker)\n"
					. "  $id.unmarked = xor i1 $id.materialized, true\n"
					. "  $id.packed = and i1 $id.present, $id.unmarked\n"
					. "  $id.word = zext i1 $id.packed to i64\n  store i64 $id.word, ptr $out\n";
			case 'boxed.has':
			case 'boxed.remove':
				return $this->private_boxed_keyed_boolean($step, $id);
			case 'boxed.empty':
				$this->private_boxed_tables();
				return $this->private_boxed_boolean_result($step, $id, "call {i64,i64} @boxed.empty(ptr $slot)");
			case 'clear':
				$this->private_boxed_tables();
				$cow = self::private_boxed_cow($source->type);
				return "  $id.state = call i64 @boxed.clear(ptr $slot, i1 $cow)\n"
					. $this->private_boxed_check("$id.state", $id);
			case 'boxed.insert_cursor_entry':
				$this->private_boxed_tables();
				$key = self::operand($step->arguments[1]->value);
				$value = self::operand($step->arguments[2]->value);
				$cow = self::private_boxed_cow($source->type);
				$text_tag = type_registry::INLINE_BOXED_SCALARS['tags']['string'];
				return "  $id.key = load %boxed.value, ptr $key\n"
					. "  $id.tag = extractvalue %boxed.value $id.key, 0\n"
					. "  $id.word = extractvalue %boxed.value $id.key, 1\n"
					. "  $id.text = icmp eq i64 $id.tag, $text_tag\n"
					. "  $id.owner = inttoptr i64 $id.word to ptr\n"
					. "  $id.bytes = getelementptr %control, ptr $id.owner, i32 1\n"
					. "  $id.text.pointer = select i1 $id.text, ptr $id.bytes, ptr null\n"
					. "  $id.value = load %boxed.value, ptr $value\n"
					. "  $id.state = call i64 @boxed.set(ptr $slot, i1 $cow, i1 $id.text, i1 false, i1 false, i64 $id.word, ptr $id.text.pointer, %boxed.value $id.value)\n"
					. $this->private_boxed_check("$id.state", $id);
			case 'iteration_limit':
				$this->private_boxed_tables();
				$out = self::operand($step->result);
				return "  $id.limit = call i64 @boxed.limit(ptr $slot)\n"
					. "  $id.valid = icmp sge i64 $id.limit, 0\n"
					. $this->guard("$id.valid", 'boxed_expected_container')
					. "  store i64 $id.limit, ptr $out\n";
			case 'iteration_next':
				$this->private_boxed_tables();
				$out = self::operand($step->result);
				$position = self::operand($step->arguments[1]->value);
				$limit = self::operand($step->arguments[2]->value);
				$value = self::operand($step->arguments[3]->value);
				$key = isset($step->arguments[4]) ? self::operand($step->arguments[4]->value) : 'null';
				return "  $id.ready = call i64 @boxed.next(ptr $slot, ptr $position, i64 $limit, ptr $value, ptr $key)\n"
					. "  $id.valid = icmp sge i64 $id.ready, 0\n"
					. $this->guard("$id.valid", 'boxed_expected_container')
					. "  store i64 $id.ready, ptr $out\n";
			default:
				return null;
		}
	}

	private function private_boxed_check(string $state, string $id): string
	{
		$label = substr($id, 1);
		return "  $id.valid = icmp eq i64 $state, 0\n  br i1 $id.valid, label %$label.ok, label %$label.fail\n$label.fail:\n"
			. $this->propagate($state) . "$label.ok:\n";
	}

	/** Normalize the key before reporting membership or removing an entry from the materialized table. */
	private function private_boxed_keyed_boolean(lowered_runtime_call $step, string $id): string
	{
		if (!inline_box_type_definition::has_private_materialized()) throw new \LogicException('Expected the materialized-table proof profile');
		$this->private_boxed_tables();
		$source = $step->arguments[0]->value;
		$box = self::operand($source);
		$key = $step->arguments[1]->value;
		[$normalize, $key_args] = $this->private_boxed_key($key, $id);
		$text_key = (int)($key instanceof scalar_place);
		$cow = self::private_boxed_cow($source->type);
		$call = $step->operation === 'boxed.has'
			? "call {i64,i64} @boxed.has(ptr $box, $key_args)"
			: "call {i64,i64} @boxed.remove(ptr $box, i1 $cow, i1 $text_key, $key_args)";
		return $normalize . $this->private_boxed_boolean_result($step, $id, $call);
	}

	private function private_boxed_boolean_result(lowered_runtime_call $step, string $id, string $call): string
	{
		$checked = "  $id.answer = $call\n  $id.state = extractvalue {i64,i64} $id.answer, 0\n"
			. $this->private_boxed_check("$id.state", $id);
		if ($step->result === null) return $checked;
		$out = self::operand($step->result);
		return $checked . "  $id.value = extractvalue {i64,i64} $id.answer, 1\n  store i64 $id.value, ptr $out\n";
	}

	/** Publish the private table helpers with the selected key, ownership and failure operations. */
	private function private_boxed_tables(): void
	{
		if (isset($this->globals['boxed.tables'])) return;
		$this->ownership();
		$allocate = $this->external('allocate');
		$free = $this->external('release');
		$key_error = self::diagnostic('packed_integer_key_limit');
		$duplicate_error = self::diagnostic('duplicate_initializer_key');
		$kind_error = self::diagnostic('boxed_expected_container');
		$allocation_error = self::diagnostic('allocation_failed');
		$dynamic_error = self::diagnostic('dynamic_requires_container');
		$key_operations = $this->private_boxed_key_operations($allocate, $free);
		$tag = type_registry::INLINE_BOXED_SCALARS['tags']['string'] ?? null;
		$managed = $tag === null ? '%table' : '%managed';
		$managed_test = $tag === null ? '' : "  %text = icmp eq i64 %tag, $tag\n  %managed = or i1 %table, %text";
		$key_delivery = $tag === null ? <<<'IR'
  %key.value = insertvalue %boxed.value {i64 2, i64 0, i64 0}, i64 %key, 1
  store %boxed.value %key.value, ptr %key.out
  br label %ready
IR
			: <<<IR
  %key.owner = call ptr @boxed.key.owner(i64 %key)
  %text = icmp ne ptr %key.owner, null
  br i1 %text, label %text.key, label %number.key
text.key:
  call void @retain(ptr %key.owner)
  %word = ptrtoint ptr %key.owner to i64
  %text.value = insertvalue %boxed.value {i64 $tag, i64 0, i64 0}, i64 %word, 1
  store %boxed.value %text.value, ptr %key.out
  br label %ready
number.key:
  %number = lshr i64 %key, 1
  %number.value = insertvalue %boxed.value {i64 2, i64 0, i64 0}, i64 %number, 1
  store %boxed.value %number.value, ptr %key.out
  br label %ready
IR;

		$json = inline_box_type_definition::has_private_json_probe();
		$flavor_checks = $flavor_failures = $flavor_inspector = '';
		$key_valid = $json ? 'array.format' : 'select';
		if ($json) {
			$bad_string = self::diagnostic('json_array_string_key');
			$bad_index = self::diagnostic('json_array_sparse_key');
			$flavor_checks = <<<'IR'
array.format:
  %array = icmp eq i64 %shape, 1
  %string.invalid = and i1 %array, %text.key
  br i1 %string.invalid, label %bad.array.string, label %array.index
array.index:
  br i1 %array, label %array.bounds, label %select
array.bounds:
  %size = call i64 @boxed.limit(ptr %slot)
  %dense = icmp ule i64 %key, %size
  br i1 %dense, label %select, label %bad.array.index
IR;
			$flavor_failures = <<<IR
bad.array.string:
  ret i64 $bad_string
bad.array.index:
  ret i64 $bad_index
IR;
			$flavor_inspector = <<<'IR'
define internal i64 @boxed.json.inspect(ptr %slot, i1 %bits) {
  %value = load %boxed.value, ptr %slot
  %tag = extractvalue %boxed.value %value, 0
  %shape = extractvalue %boxed.value %value, 2
  %kind = shl i64 %shape, 8
  %state = or i64 %kind, %tag
  %word = extractvalue %boxed.value %value, 1
  %numeric = icmp ule i64 %tag, 3
  %payload = select i1 %numeric, i64 %word, i64 0
  %result = select i1 %bits, i64 %payload, i64 %state
  ret i64 %result
}

IR;
		}

		$materialized_globals = $materialized_commit = $materialized_clear = '';
		if (inline_box_type_definition::has_private_materialized()) {
			$this->owner_membership();
			$marker = $this->owner_key('boxed_table', 'materialized');
			[$materialized_globals, $materialized_commit, $materialized_clear] =
				$this->private_materialized_tables($marker, $kind_error, $allocation_error, $key_error);
			$flavor_inspector = str_replace(
				'  %kind = shl i64 %shape, 8',
				<<<IR
  %owner = call ptr @boxed.table.owner(%boxed.value %value)
  %marked = call i1 @owner.includes(ptr %owner, ptr $marker)
  %ordinary = icmp eq i64 %shape, 0
  %keyed = and i1 %ordinary, %marked
  %selected = select i1 %keyed, i64 2, i64 %shape
  %kind = shl i64 %selected, 8
IR,
				$flavor_inspector);
		}

		$this->globals['boxed.tables'] = <<<IR
%boxed.value = type {i64, i64, i64}
%boxed.row = type {i64, %boxed.value}
%boxed.table = type {ptr, i64, i64}
@boxed.descriptor = private constant %owner_descriptor {ptr @boxed.finish, ptr null, ptr null}

$key_operations
$flavor_inspector
$materialized_globals
define internal ptr @boxed.owner(%boxed.value %value) {
  %tag = extractvalue %boxed.value %value, 0
  %table = icmp eq i64 %tag, 4
$managed_test
  %payload = extractvalue %boxed.value %value, 1
  %owner = inttoptr i64 %payload to ptr
  %selected = select i1 $managed, ptr %owner, ptr null
  ret ptr %selected
}

define internal ptr @boxed.table.owner(%boxed.value %value) {
  %tag = extractvalue %boxed.value %value, 0
  %table = icmp eq i64 %tag, 4
  %payload = extractvalue %boxed.value %value, 1
  %owner = inttoptr i64 %payload to ptr
  %selected = select i1 %table, ptr %owner, ptr null
  ret ptr %selected
}

define internal void @boxed.copy(ptr %to, ptr %from) {
  %value = load %boxed.value, ptr %from
  %owner = call ptr @boxed.owner(%boxed.value %value)
  call void @retain(ptr %owner)
  store %boxed.value %value, ptr %to
  ret void
}

define internal void @boxed.assign(ptr %to, ptr %from) {
  %previous = load %boxed.value, ptr %to
  call void @boxed.copy(ptr %to, ptr %from)
  %owner = call ptr @boxed.owner(%boxed.value %previous)
  call void @release(ptr %owner)
  ret void
}

define internal void @boxed.reset(ptr %slot) {
  %previous = load %boxed.value, ptr %slot
  store %boxed.value zeroinitializer, ptr %slot
  %owner = call ptr @boxed.owner(%boxed.value %previous)
  call void @release(ptr %owner)
  ret void
}

define internal void @boxed.retire(ptr %table) {
  %rows = load ptr, ptr %table
  %size.slot = getelementptr %boxed.table, ptr %table, i32 0, i32 1
  %size = load i64, ptr %size.slot
  store %boxed.table zeroinitializer, ptr %table
  br label %test
test:
  %i = phi i64 [0, %0], [%next, %drop]
  %end = icmp eq i64 %i, %size
  br i1 %end, label %done, label %drop
drop:
  %row = getelementptr %boxed.row, ptr %rows, i64 %i
  %key = load i64, ptr %row
  %key.owner = call ptr @boxed.key.owner(i64 %key)
  call void @release(ptr %key.owner)
  %value = getelementptr %boxed.row, ptr %row, i32 0, i32 1
  call void @boxed.reset(ptr %value)
  %next = add i64 %i, 1
  br label %test
done:
  call $free(ptr %rows)
  ret void
}

define internal void @boxed.finish(ptr %table, i1 %complete) {
  call void @boxed.retire(ptr %table)
  ret void
}

define internal ptr @boxed.rows(i64 %capacity) {
  ; Keep the row byte count within signed pointer distance on this target.
  %stride = ptrtoint ptr getelementptr (%boxed.row, ptr null, i32 1) to i64
  %maximum = udiv i64 9223372036854775807, %stride
  %fits = icmp ule i64 %capacity, %maximum
  br i1 %fits, label %allocate, label %failed
allocate:
  %end = getelementptr %boxed.row, ptr null, i64 %capacity
  %bytes = ptrtoint ptr %end to i64
  %rows = call $allocate(i64 %bytes)
  ret ptr %rows
failed:
  ret ptr null
}

define internal ptr @boxed.new(i64 %capacity) {
  %owner = call $allocate(i64 ptrtoint (ptr getelementptr ({%control, %boxed.table}, ptr null, i32 1) to i64))
  %failed = icmp eq ptr %owner, null
  br i1 %failed, label %none, label %reserve
reserve:
  %empty = icmp eq i64 %capacity, 0
  br i1 %empty, label %publish, label %rows
rows:
  %buffer = call ptr @boxed.rows(i64 %capacity)
  %denied = icmp eq ptr %buffer, null
  br i1 %denied, label %abort, label %publish
abort:
  call $free(ptr %owner)
  br label %none
publish:
  %data = phi ptr [null, %reserve], [%buffer, %rows]
  store %control {i32 1, i32 1, i32 1, ptr @boxed.descriptor}, ptr %owner
  %table = getelementptr %control, ptr %owner, i32 1
  %cap = getelementptr %boxed.table, ptr %table, i32 0, i32 2
  store %boxed.table zeroinitializer, ptr %table
  store ptr %data, ptr %table
  store i64 %capacity, ptr %cap
  ret ptr %owner
none:
  ret ptr null
}

define internal void @boxed.publish(ptr %slot, ptr %owner, i64 %shape) {
  %payload = ptrtoint ptr %owner to i64
  %base = insertvalue %boxed.value {i64 4, i64 0, i64 0}, i64 %payload, 1
  %value = insertvalue %boxed.value %base, i64 %shape, 2
  store %boxed.value %value, ptr %slot
  ret void
}

define internal i64 @boxed.find(ptr %rows, i64 %size, i64 %key, ptr %text) {
  br label %test
test:
  %i = phi i64 [0, %0], [%next, %advance]
  %end = icmp eq i64 %i, %size
  br i1 %end, label %done, label %visit
visit:
  %row = getelementptr %boxed.row, ptr %rows, i64 %i
  %actual = load i64, ptr %row
  %same = call i1 @boxed.key.equal(i64 %actual, i64 %key, ptr %text)
  br i1 %same, label %done, label %advance
advance:
  %next = add i64 %i, 1
  br label %test
done:
  ret i64 %i
}

; Until both acquisitions succeed the old table and all its values are untouched.
; Detaching copies values. Growing a unique mixed or shared dynamic transfers them.
define internal void @boxed.relocate(ptr %to, ptr %from, i64 %size, i1 %retain) {
  br label %test
test:
  %i = phi i64 [0, %0], [%next, %advance]
  %end = icmp eq i64 %i, %size
  br i1 %end, label %done, label %visit
visit:
  %source = getelementptr %boxed.row, ptr %from, i64 %i
  %target = getelementptr %boxed.row, ptr %to, i64 %i
  %row = load %boxed.row, ptr %source
  store %boxed.row %row, ptr %target
  br i1 %retain, label %hold, label %advance
hold:
  %key = extractvalue %boxed.row %row, 0
  %key.owner = call ptr @boxed.key.owner(i64 %key)
  call void @retain(ptr %key.owner)
  %value = extractvalue %boxed.row %row, 1
  %owner = call ptr @boxed.owner(%boxed.value %value)
  call void @retain(ptr %owner)
  br label %advance
advance:
  %next = add i64 %i, 1
  br label %test
done:
  ret void
}

; Return an existing Runtime 2 failure word or commit with no fallible operation left.
define internal i64 @boxed.set(ptr %slot, i1 %mixed, i1 %text.key, i1 %initial, i1 %fresh.append, i64 %key, ptr %text, %boxed.value %value) {
  %old = load %boxed.value, ptr %slot
  %shape = extractvalue %boxed.value %old, 2
  %indexed = icmp ule i64 %key, 2147483647
  %bytes = icmp ne ptr %text, null
  %valid = or i1 %indexed, %bytes
  br i1 %valid, label %$key_valid, label %bad.key
$flavor_checks
select:
  %owner = call ptr @boxed.table.owner(%boxed.value %old)
  %empty = icmp eq ptr %owner, null
  br i1 %empty, label %bootstrap, label %lookup
bootstrap:
  %tag = extractvalue %boxed.value %old, 0
  %null = icmp eq i64 %tag, 0
  br i1 %null, label %null.binding, label %bad.kind
null.binding:
  br i1 %mixed, label %prepare, label %bad.dynamic
lookup:
  %old.table = getelementptr %control, ptr %owner, i32 1
  %old.size.slot = getelementptr %boxed.table, ptr %old.table, i32 0, i32 1
  %old.cap.slot = getelementptr %boxed.table, ptr %old.table, i32 0, i32 2
  %old.rows = load ptr, ptr %old.table
  %old.size = load i64, ptr %old.size.slot
  %old.cap = load i64, ptr %old.cap.slot
  br i1 %fresh.append, label %selected.key, label %find.key
find.key:
  %located = call i64 @boxed.find(ptr %old.rows, i64 %old.size, i64 %key, ptr %text)
  br label %selected.key
selected.key:
  %found = phi i64 [%old.size, %lookup], [%located, %find.key]
  %missing = icmp eq i64 %found, %old.size
  %duplicate = xor i1 %missing, true
  %invalid = and i1 %initial, %duplicate
  br i1 %invalid, label %bad.duplicate, label %reserve.check
reserve.check:
  %count = load i32, ptr %owner
  %shared = icmp ugt i32 %count, 1
  %detach = and i1 %mixed, %shared
  %full = icmp eq i64 %old.size, %old.cap
  %grow = and i1 %missing, %full
  %double = shl nuw i64 %old.cap, 1
  %zero = icmp eq i64 %old.cap, 0
  %next = select i1 %zero, i64 1, i64 %double
  %capacity = select i1 %grow, i64 %next, i64 %old.cap
  br label %prepare
prepare:
  %existing = phi ptr [null, %null.binding], [%old.table, %reserve.check]
  %existing.capacity = phi ptr [null, %null.binding], [%old.cap.slot, %reserve.check]
  %needed = phi i64 [1, %null.binding], [%capacity, %reserve.check]
  %from = phi ptr [null, %null.binding], [%old.rows, %reserve.check]
  %length = phi i64 [0, %null.binding], [%old.size, %reserve.check]
  %index = phi i64 [0, %null.binding], [%found, %reserve.check]
  %insert = phi i1 [true, %null.binding], [%missing, %reserve.check]
  %new.table.needed = phi i1 [true, %null.binding], [%detach, %reserve.check]
  %expand = phi i1 [false, %null.binding], [%grow, %reserve.check]
  br i1 %insert, label %prepare.key, label %prepared
prepare.key:
  %key.word = call i64 @boxed.key.make(i64 %key, ptr %text)
  br label %prepared
prepared:
  %saved.key = phi i64 [0, %prepare], [%key.word, %prepare.key]
  %created = icmp ne i64 %saved.key, 0
  %needs.key = and i1 %insert, %bytes
  %denied.key = xor i1 %created, true
  %failed.key = and i1 %needs.key, %denied.key
  br i1 %failed.key, label %bad.alloc, label %reserve.table
reserve.table:
  br i1 %new.table.needed, label %new, label %reuse
new:
  %new.owner = call ptr @boxed.new(i64 %needed)
  %new.denied = icmp eq ptr %new.owner, null
  br i1 %new.denied, label %abort.key, label %clone
clone:
  %new.table = getelementptr %control, ptr %new.owner, i32 1
  %new.rows = load ptr, ptr %new.table
  call void @boxed.relocate(ptr %new.rows, ptr %from, i64 %length, i1 true)
  br label %commit
reuse:
  br i1 %expand, label %reserve, label %commit
reserve:
  %grown = call ptr @boxed.rows(i64 %needed)
  %grow.denied = icmp eq ptr %grown, null
  br i1 %grow.denied, label %abort.key, label %move
move:
  call void @boxed.relocate(ptr %grown, ptr %from, i64 %length, i1 false)
  store ptr %grown, ptr %existing
  store i64 %needed, ptr %existing.capacity
  call $free(ptr %from)
  br label %commit
commit:
  %table = phi ptr [%new.table, %clone], [%existing, %reuse], [%existing, %move]
  %rows = phi ptr [%new.rows, %clone], [%from, %reuse], [%grown, %move]
  %replacement = phi ptr [%new.owner, %clone], [null, %reuse], [null, %move]
$materialized_commit
  %row = getelementptr %boxed.row, ptr %rows, i64 %index
  %entry = getelementptr %boxed.row, ptr %row, i32 0, i32 1
  %new.value.owner = call ptr @boxed.owner(%boxed.value %value)
  call void @retain(ptr %new.value.owner)
  br i1 %insert, label %append, label %replace
append:
  store i64 %saved.key, ptr %row
  %count.after = add i64 %length, 1
  br label %put
replace:
  call void @boxed.reset(ptr %entry)
  br label %put
put:
  %final.size = phi i64 [%count.after, %append], [%length, %replace]
  store %boxed.value %value, ptr %entry
  %size.slot = getelementptr %boxed.table, ptr %table, i32 0, i32 1
  store i64 %final.size, ptr %size.slot
  %replaced = icmp ne ptr %replacement, null
  br i1 %replaced, label %publish, label %done
publish:
  call void @boxed.publish(ptr %slot, ptr %replacement, i64 %shape)
  call void @release(ptr %owner)
  br label %done
done:
  ret i64 0
abort.key:
  %saved.owner = call ptr @boxed.key.owner(i64 %saved.key)
  call void @release(ptr %saved.owner)
  br label %bad.alloc
bad.alloc:
  ret i64 $allocation_error
bad.duplicate:
  ret i64 $duplicate_error
bad.key:
  ret i64 $key_error
bad.kind:
  ret i64 $kind_error
bad.dynamic:
  ret i64 $dynamic_error
$flavor_failures
}

define internal {i64, %boxed.value} @boxed.get(ptr %slot, i64 %key, ptr %text) {
  %indexed = icmp ule i64 %key, 2147483647
  %bytes = icmp ne ptr %text, null
  %valid = or i1 %indexed, %bytes
  br i1 %valid, label %select, label %bad.key
select:
  %value = load %boxed.value, ptr %slot
  %owner = call ptr @boxed.table.owner(%boxed.value %value)
  %empty = icmp eq ptr %owner, null
  br i1 %empty, label %check.null, label %lookup
check.null:
  %tag = extractvalue %boxed.value %value, 0
  %null = icmp eq i64 %tag, 0
  br i1 %null, label %absent, label %bad.kind
lookup:
  %table = getelementptr %control, ptr %owner, i32 1
  %size.slot = getelementptr %boxed.table, ptr %table, i32 0, i32 1
  %rows = load ptr, ptr %table
  %size = load i64, ptr %size.slot
  %i = call i64 @boxed.find(ptr %rows, i64 %size, i64 %key, ptr %text)
  %missing = icmp eq i64 %i, %size
  br i1 %missing, label %absent, label %read
read:
  %entry = getelementptr %boxed.row, ptr %rows, i64 %i, i32 1
  %item = load %boxed.value, ptr %entry
  %result = insertvalue {i64, %boxed.value} zeroinitializer, %boxed.value %item, 1
  ret {i64, %boxed.value} %result
absent:
  ret {i64, %boxed.value} zeroinitializer
bad.key:
  ret {i64, %boxed.value} {i64 $key_error, %boxed.value zeroinitializer}
bad.kind:
  ret {i64, %boxed.value} {i64 $kind_error, %boxed.value zeroinitializer}
}

define internal i64 @boxed.limit(ptr %slot) {
  %value = load %boxed.value, ptr %slot
  %owner = call ptr @boxed.table.owner(%boxed.value %value)
  %empty = icmp eq ptr %owner, null
  br i1 %empty, label %invalid, label %read
read:
  %table = getelementptr %control, ptr %owner, i32 1
  %size.slot = getelementptr %boxed.table, ptr %table, i32 0, i32 1
  %size = load i64, ptr %size.slot
  ret i64 %size
invalid:
  ret i64 -1
}

define internal i64 @boxed.next(ptr %slot, ptr %position, i64 %limit, ptr %value.out, ptr %key.out) {
  %value = load %boxed.value, ptr %slot
  %owner = call ptr @boxed.table.owner(%boxed.value %value)
  %empty = icmp eq ptr %owner, null
  br i1 %empty, label %invalid, label %test
test:
  %table = getelementptr %control, ptr %owner, i32 1
  %size.slot = getelementptr %boxed.table, ptr %table, i32 0, i32 1
  %size = load i64, ptr %size.slot
  %i = load i64, ptr %position
  %under.bound = icmp ult i64 %i, %limit
  %under.size = icmp ult i64 %i, %size
  %reached = and i1 %under.bound, %under.size
  br i1 %reached, label %read, label %done
read:
  %rows = load ptr, ptr %table
  %row = getelementptr %boxed.row, ptr %rows, i64 %i
  %key = load i64, ptr %row
  %entry = getelementptr %boxed.row, ptr %row, i32 0, i32 1
  %next = add i64 %i, 1
  store i64 %next, ptr %position
  call void @boxed.assign(ptr %value.out, ptr %entry)
  %keyed = icmp ne ptr %key.out, null
  br i1 %keyed, label %deliver.key, label %ready
deliver.key:
  call void @boxed.reset(ptr %key.out)
$key_delivery
ready:
  ret i64 1
done:
  ret i64 0
invalid:
  ret i64 -1
}

define internal i64 @boxed.clear(ptr %slot, i1 %mixed) {
  %value = load %boxed.value, ptr %slot
  %owner = call ptr @boxed.table.owner(%boxed.value %value)
  %empty = icmp eq ptr %owner, null
  br i1 %empty, label %invalid, label %select
select:
  %count = load i32, ptr %owner
  %shared = icmp ugt i32 %count, 1
  %detach = and i1 %mixed, %shared
  br i1 %detach, label %prepare, label %in.place
prepare:
  %new = call ptr @boxed.new(i64 0)
  %denied = icmp eq ptr %new, null
  br i1 %denied, label %failed, label %publish
publish:
  %shape = extractvalue %boxed.value %value, 2
  call void @boxed.publish(ptr %slot, ptr %new, i64 %shape)
  call void @release(ptr %owner)
  ret i64 0
in.place:
  %table = getelementptr %control, ptr %owner, i32 1
$materialized_clear
  call void @boxed.retire(ptr %table)
  ret i64 0
invalid:
  ret i64 $kind_error
failed:
  ret i64 $allocation_error
}

IR;
	}

	/** @return array{string,string,string} */
	private function private_materialized_tables(string $marker, string $kind_error, string $allocation_error, string $key_error): array
	{
		$array_string_error = self::diagnostic('json_array_string_key');
		$empty_error = self::diagnostic('invalid_empty_operand');
		$view = $this->key_view('canonical');
		$memmove = '@llvm.memmove.p0.p0.i64';
		$this->globals['memmove'] ??= "declare void $memmove(ptr, ptr, i64, i1 immarg)\n";
		// A decoded object keeps its JSON tag while its owner records intrinsic packed history.
		$materializable = inline_box_type_definition::has_private_packed_history() ? 'icmp ne i64 %shape, 1' : 'icmp eq i64 %shape, 0';
		$helpers = <<<IR
@boxed.materialized.members = private constant [2 x ptr] [ptr $marker, ptr null]
@boxed.materialized = private constant %owner_descriptor {ptr @boxed.finish, ptr @boxed.materialized.members, ptr null}

define internal void @boxed.mark.materialized(ptr %owner, i1 %materialized) {
  %field = getelementptr %control, ptr %owner, i32 0, i32 3
  %descriptor = select i1 %materialized, ptr @boxed.materialized, ptr @boxed.descriptor
  store ptr %descriptor, ptr %field
  ret void
}

define internal {i64,i64} @boxed.empty(ptr %slot) {
  %value = load %boxed.value, ptr %slot
  %tag = extractvalue %boxed.value %value, 0
  switch i64 %tag, label %invalid [i64 4, label %table i64 5, label %text]
table:
  %size = call i64 @boxed.limit(ptr %slot)
  %no.rows = icmp eq i64 %size, 0
  br label %result
text:
  %owner = call ptr @boxed.owner(%boxed.value %value)
  %canonical = getelementptr %control, ptr %owner, i32 1
$view
  br label %result
result:
  %empty = phi i1 [%no.rows, %table], [%canonical.empty, %text]
  %word = zext i1 %empty to i64
  %answer = insertvalue {i64,i64} zeroinitializer, i64 %word, 1
  ret {i64,i64} %answer
invalid:
  ret {i64,i64} {i64 $empty_error, i64 0}
}

define internal {i64,i64} @boxed.has(ptr %slot, i64 %key, ptr %text) {
  %bounded = icmp ule i64 %key, 2147483647
  %bytes = icmp ne ptr %text, null
  %valid = or i1 %bounded, %bytes
  br i1 %valid, label %select, label %invalid.key
select:
  %value = load %boxed.value, ptr %slot
  %owner = call ptr @boxed.table.owner(%boxed.value %value)
  %empty = icmp eq ptr %owner, null
  br i1 %empty, label %check.null, label %lookup
check.null:
  %tag = extractvalue %boxed.value %value, 0
  %null = icmp eq i64 %tag, 0
  br i1 %null, label %missing, label %invalid.kind
lookup:
  %table = getelementptr %control, ptr %owner, i32 1
  %size.slot = getelementptr %boxed.table, ptr %table, i32 0, i32 1
  %size = load i64, ptr %size.slot
  %rows = load ptr, ptr %table
  %index = call i64 @boxed.find(ptr %rows, i64 %size, i64 %key, ptr %text)
  %found = icmp ult i64 %index, %size
  %word = zext i1 %found to i64
  %answer = insertvalue {i64,i64} zeroinitializer, i64 %word, 1
  ret {i64,i64} %answer
missing:
  ret {i64,i64} zeroinitializer
invalid.kind:
  ret {i64,i64} {i64 $kind_error, i64 0}
invalid.key:
  ret {i64,i64} {i64 $key_error, i64 0}
}

define internal {i64,i64} @boxed.remove(ptr %slot, i1 %mixed, i1 %text.key, i64 %key, ptr %text) {
  %old = load %boxed.value, ptr %slot
  %shape = extractvalue %boxed.value %old, 2
  %array = icmp eq i64 %shape, 1
  %array.text = and i1 %array, %text.key
  br i1 %array.text, label %invalid.array.text, label %validate
validate:
  %bounded = icmp ule i64 %key, 2147483647
  %has.text = icmp ne ptr %text, null
  %valid = or i1 %bounded, %has.text
  br i1 %valid, label %select, label %invalid.key
select:
  %owner = call ptr @boxed.table.owner(%boxed.value %old)
  %empty = icmp eq ptr %owner, null
  br i1 %empty, label %check.null, label %lookup
check.null:
  %tag = extractvalue %boxed.value %old, 0
  %null = icmp eq i64 %tag, 0
  br i1 %null, label %miss, label %unsupported
lookup:
  %old.table = getelementptr %control, ptr %owner, i32 1
  %old.size.slot = getelementptr %boxed.table, ptr %old.table, i32 0, i32 1
  %size = load i64, ptr %old.size.slot
  %old.rows = load ptr, ptr %old.table
  br i1 %array, label %dense.find, label %keyed.find
dense.find:
  %outside = icmp uge i64 %key, %size
  br i1 %outside, label %miss, label %prepare
keyed.find:
  %found = call i64 @boxed.find(ptr %old.rows, i64 %size, i64 %key, ptr %text)
  %missing = icmp eq i64 %found, %size
  br i1 %missing, label %miss, label %prepare
prepare:
  %index = phi i64 [%key, %dense.find], [%found, %keyed.find]
  %count = load i32, ptr %owner
  %shared = icmp ugt i32 %count, 1
  %detach = and i1 %mixed, %shared
  br i1 %detach, label %reserve, label %drop
reserve:
  %old.cap.slot = getelementptr %boxed.table, ptr %old.table, i32 0, i32 2
  %cap = load i64, ptr %old.cap.slot
  %new = call ptr @boxed.new(i64 %cap)
  %denied = icmp eq ptr %new, null
  br i1 %denied, label %failed, label %clone
clone:
  %new.table = getelementptr %control, ptr %new, i32 1
  %new.rows = load ptr, ptr %new.table
  call void @boxed.relocate(ptr %new.rows, ptr %old.rows, i64 %size, i1 true)
  br label %drop
drop:
  %table = phi ptr [%old.table, %prepare], [%new.table, %clone]
  %rows = phi ptr [%old.rows, %prepare], [%new.rows, %clone]
  %retained = phi ptr [%owner, %prepare], [%new, %clone]
  %entry = getelementptr %boxed.row, ptr %rows, i64 %index
  %key.encoded = load i64, ptr %entry
  %key.owner = call ptr @boxed.key.owner(i64 %key.encoded)
  call void @release(ptr %key.owner)
  %value = getelementptr %boxed.row, ptr %entry, i32 0, i32 1
  call void @boxed.reset(ptr %value)
  %new.size = sub i64 %size, 1
  br i1 %array, label %dense.test, label %move.keyed
dense.test:
  %position = phi i64 [%index, %drop], [%next, %move.dense]
  %complete = icmp eq i64 %position, %new.size
  br i1 %complete, label %commit, label %move.dense
move.dense:
  ; Transfer the surviving owned value and write its new canonical integer key.
  %next = add i64 %position, 1
  %from = getelementptr %boxed.row, ptr %rows, i64 %next, i32 1
  %element = load %boxed.value, ptr %from
  %encoded = shl i64 %position, 1
  %keyed = insertvalue %boxed.row zeroinitializer, i64 %encoded, 0
  %moved = insertvalue %boxed.row %keyed, %boxed.value %element, 1
  %into = getelementptr %boxed.row, ptr %rows, i64 %position
  store %boxed.row %moved, ptr %into
  br label %dense.test
move.keyed:
  %suffix = getelementptr %boxed.row, ptr %entry, i64 1
  %tail = sub i64 %new.size, %index
  %offset = getelementptr %boxed.row, ptr null, i64 %tail
  %bytes = ptrtoint ptr %offset to i64
  call void $memmove(ptr %entry, ptr %suffix, i64 %bytes, i1 false)
  br label %commit
commit:
  %size.slot = getelementptr %boxed.table, ptr %table, i32 0, i32 1
  store i64 %new.size, ptr %size.slot
  %materializable = $materializable
  call void @boxed.mark.materialized(ptr %retained, i1 %materializable)
  br i1 %detach, label %publish, label %done
publish:
  call void @boxed.publish(ptr %slot, ptr %retained, i64 %shape)
  call void @release(ptr %owner)
  br label %done
done:
  ret {i64,i64} {i64 0, i64 1}
miss:
  ret {i64,i64} zeroinitializer
failed:
  ret {i64,i64} {i64 $allocation_error, i64 0}
unsupported:
  ret {i64,i64} {i64 $kind_error, i64 0}
invalid.key:
  ret {i64,i64} {i64 $key_error, i64 0}
invalid.array.text:
  ret {i64,i64} {i64 $array_string_error, i64 0}
}
IR;
		$commit = <<<IR
  %known = call i1 @owner.includes(ptr %owner, ptr $marker)
  %same.index = icmp eq i64 %key, %length
  %int.key = xor i1 %bytes, true
  %dense.key = and i1 %same.index, %int.key
  %keyed = xor i1 %dense.key, true
  %new.keyed = and i1 %insert, %keyed
  %materializable = $materializable
  %new.materialized = and i1 %materializable, %new.keyed
  %is.materialized = or i1 %known, %new.materialized
  %has.replacement = icmp ne ptr %replacement, null
  %committed.owner = select i1 %has.replacement, ptr %replacement, ptr %owner
  call void @boxed.mark.materialized(ptr %committed.owner, i1 %is.materialized)
IR;
		return [$helpers, $commit, '  call void @boxed.mark.materialized(ptr %owner, i1 false)'];
	}
}
