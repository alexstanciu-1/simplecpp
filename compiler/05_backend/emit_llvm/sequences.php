<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Bind a published native element to the existing sequence storage policy. */
final class Llvm_Native_Sequence_Element
{
	public function __construct(public private(set) string $type, public private(set) string $header)
	{
	}

	public function adapter(): string
	{
		$type = $this->type;
		$width = vector_storage_kind::tryFrom($type)?->native_slot() ? '24' : 'sizeof(void*)';
		return <<<CPP
static_assert(sizeof(scpp::$type) == $width && alignof(scpp::$type) <= alignof(void*));
extern "C" const scpp_ir::sequence_layout* scpp_seq_{$type}_layout() noexcept {
    return &scpp::detail::vector_element_layout<scpp::$type>;
}
extern "C" void* scpp_seq_at_$type(scpp_ir::sequence* values, int64_t index) {
    return &scpp_ir::sequence_slot<scpp::$type>(*values, index);
}
extern "C" void scpp_seq_append_$type(scpp_ir::sequence* values, const scpp::$type* item) {
    values->append_copy(item);
}
extern "C" void scpp_seq_set_$type(scpp_ir::sequence* values, int64_t index, const scpp::$type* item) {
    scpp_ir::set_sequence(*values, index, *item);
}

CPP;
	}
}

/** Emit record descriptors and call the native buffer operations with resolved element lifetimes. */
trait Llvm_Sequences
{
	private const string RANGE_VALUE_DESCRIPTOR = "%g.buffer = type { %g.desc, i64, i64, ptr, ptr, ptr }\n";

	/** A fitting trivial owner has neither live destructors nor a heap allocation. */
	public function inline_drop(string $owner, string $slot): string
	{
		$call = $this->owner_operation($owner, 'drop', "ptr $slot");
		if (!compact_buffer::trivial(compact_buffer::child($owner))) return $call;
		$binding = "drop.inline.$owner";
		$last = compact_buffer::bytes($owner) - 1;
		$drop = $this->owner_operation($owner, 'drop', 'ptr %base');
		$this->scalar_helpers[$binding] ??= "define internal void @$binding(ptr %base) nounwind {\n"
			. "  %p = getelementptr i8, ptr %base, i64 $last\n  %tag = load i8, ptr %p\n  %short = icmp slt i8 %tag, 0\n"
			. "  br i1 %short, label %done, label %heap\nheap:\n  call $drop\n  br label %done\ndone:\n  ret void\n}\n";
		return "void @$binding(ptr $slot)";
	}

	private static function owner_storage(string $owner): string
	{
		return '[' . intdiv(compact_buffer::bytes($owner), 8) . ' x i64]';
	}

	/** Initialize an empty buffer using the active header or inline tag and count representation. */
	private function empty_owner(string $owner, string $ptr, bool $sparse = false): string
	{
		if ($sparse) {
			return "  store [3 x i64] zeroinitializer, ptr $ptr, align 8\n";
		}
		$n = compact_buffer::extent($owner);
		if (!$n) return self::empty_header(sequence_header::owner($owner), $ptr);
		$id = 'init.tag.' . $this->next_access++;
		$last = compact_buffer::bytes($owner) - 1;
		$text = "  %$id = getelementptr i8, ptr $ptr, i64 $last\n  store i8 -128, ptr %$id\n";
		if ($n <= 127) return $text;
		$width = compact_buffer::wide($owner) ? 8 : 4;
		$bits = $width * 8;
		return $text . "  %$id.count = getelementptr i8, ptr %$id, i64 -$width\n  store i$bits 0, ptr %$id.count, align 1\n";
	}

	/** Register inline buffer declarations once per counter width and return their symbol prefix. */
	private function inline_binding(bool $wide): string
	{
		$prefix = 'inline' . ($wide ? 64 : 32);
		if (!isset($this->scalar_helpers[$prefix])) {
			$decl = "declare void @scpp_{$prefix}_write(ptr, i64, ptr, i64, ptr)\n"
				. "declare void @scpp_{$prefix}_range(ptr, i64, ptr, i64, ptr, i64, i64, i64, i1 zeroext)\n";
			foreach (['copy', 'assign', 'replace', 'append', 'grow', 'compact', 'erase', 'truncate', 'drop'] as $op) {
				$tail = match ($op) {
					'drop' => '',
					'grow', 'compact', 'erase', 'truncate' => ', i64',
					default => ', ptr'
				};
				$decl .= "declare void @scpp_{$prefix}_$op(ptr, i64, ptr$tail)\n";
			}
			$this->scalar_helpers[$prefix] = $decl;
		}
		return $prefix;
	}

	/** Bind the element provider and optional inline extent to a buffer operation. */
	public function owner_operation(string $owner, string $op, string $args, bool $sparse = false): string
	{
		if ($sparse) {
			$params = $op === 'drop' ? 'ptr, ptr' : 'ptr, ptr, ptr';
			$this->scalar_helpers["sparse_owner_$op"] = "declare void @scpp_sparse_owner_$op($params)\n";
			return "void @scpp_sparse_owner_$op(ptr @g_buffer_$owner, $args)";
		}
		$wide = compact_buffer::wide($owner);
		$n = compact_buffer::extent($owner);
		$kind = compact_buffer::provider($owner);
		$binding = $n ? $this->inline_binding($wide) : 'buffer' . ($wide ? '64' : '');
		$extra = $n ? ", i64 $n" : '';
		$this->binding("scpp_{$binding}_$op", 'compact-buffers');
		return "void @scpp_{$binding}_$op(ptr @g_buffer_$kind$extra, $args)";
	}

	/** Project the active storage once. Only qualified word-aligned providers reach this path. */
	private static function inline_view(string $base, string $layout, int $n, bool $wide, string $id, ?string $owner): string
	{
		$extra = 8 + ($n > 127 ? ($wide ? 8 : 4) : 0);
		if ($owner !== null) {
			$offset = compact_buffer::bytes($owner) - 1;
			$text = "  %$id.tag = getelementptr i8, ptr $base, i64 $offset\n";
		} else $text = "  %$id.stride = load i64, $layout\n  %$id.extent = mul nuw i64 %$id.stride, $n\n"
			. "  %$id.pad = add nuw i64 %$id.extent, $extra\n  %$id.round = and i64 %$id.pad, -8\n"
			. "  %$id.tiny = icmp ult i64 %$id.round, 24\n  %$id.size = select i1 %$id.tiny, i64 24, i64 %$id.round\n"
			. "  %$id.last = sub i64 %$id.size, 1\n  %$id.tag = getelementptr i8, ptr $base, i64 %$id.last\n";
		$text .= "  %$id.mode = load i8, ptr %$id.tag\n  %$id.inline = icmp slt i8 %$id.mode, 0\n"
			. "  br i1 %$id.inline, label %$id.short, label %$id.heap\n$id.short:\n";
		if ($n <= 127) $text .= "  %$id.small = and i8 %$id.mode, 127\n  %$id.used = zext i8 %$id.small to i64\n";
		else {
			$width = $wide ? 8 : 4;
			$text .= "  %$id.count = getelementptr i8, ptr %$id.tag, i64 -$width\n" . ($wide
				? "  %$id.used = load i64, ptr %$id.count, align 1\n"
				: "  %$id.small = load i32, ptr %$id.count, align 1\n  %$id.used = zext i32 %$id.small to i64\n");
		}
		return $text . "  br label %$id.join\n$id.heap:\n  %$id.external = load ptr, ptr $base\n"
			. self::vector_header($base, "$id.length", false, true, $wide) . self::vector_header($base, "$id.limit", true, true, $wide)
			. "  br label %$id.join\n$id.join:\n  %$id.data = phi ptr [ $base, %$id.short ], [ %$id.external, %$id.heap ]\n"
			. "  %$id.live = phi i64 [ %$id.used, %$id.short ], [ %$id.length, %$id.heap ]\n"
			. "  %$id.cap = phi i64 [ $n, %$id.short ], [ %$id.limit, %$id.heap ]\n";
	}

	/** Publish the inline count in the tag or separate counter selected by the buffer layout. */
	private static function inline_publish(string $base, int $n, bool $wide, string $id, string $value): string
	{
		$width = $wide ? 8 : 4;
		$bits = $width * 8;
		$word = $wide ? $value : "%$id.narrow";
		return ($wide ? '' : "  %$id.narrow = trunc i64 $value to i32\n")
			. "  br i1 %$id.inline, label %$id.local, label %$id.external.count\n$id.local:\n"
			. ($n <= 127 ? "  %$id.byte = trunc i64 $value to i8\n  %$id.mark = or i8 %$id.byte, -128\n  store i8 %$id.mark, ptr %$id.tag\n"
				: "  %$id.local.ptr = getelementptr i8, ptr %$id.tag, i64 -$width\n  store i$bits $word, ptr %$id.local.ptr, align 1\n")
			. "  br label %$id.saved\n$id.external.count:\n  %$id.heap.ptr = getelementptr i8, ptr $base, i64 8\n"
			. "  store i$bits $word, ptr %$id.heap.ptr\n  br label %$id.saved\n$id.saved:\n";
	}

	private static function header_storage(sequence_header $header): string
	{
		return '[' . intdiv($header->size(), 8) . ' x i64]';
	}

	private static function empty_header(sequence_header $header, string $slot): string
	{
		return '  store ' . self::header_storage($header) . " zeroinitializer, ptr $slot, align 8\n";
	}


	/** @param lowered_cleanup_local[] $actions */
	private function buffer_range(lowered_buffer_range $s, Llvm_Control $flow, array $actions): string
	{
		$dst = self::operand($s->destination);
		$src = self::operand($s->source);
		$at = self::operand($s->at);
		$start = self::operand($s->start);
		$n = self::operand($s->count);
		$args = "ptr $dst, i64 $at, ptr $src, i64 $start, i64 $n";
		$layout = $s->layout;
		$kind = $layout !== null && str_starts_with($layout, 'buffer_') ? substr($layout, 7) : null;
		$compare = $s->comparison !== null;
		$wide = $s->destination->wide_header;
		$direct = $compare || ($kind !== null && compact_buffer::trivial($kind));
		$minimum = $s->minimum === null ? null : self::operand($s->minimum);
		$id = $flow->name('transfer');
		$slots = $s->destination->inline_slots;
		if ($slots) $l = $kind === null ? "ptr %$layout" : "ptr @g_$layout";
		if ($slots && (!$direct || $minimum !== null)) {
			$name = 'scpp_' . $this->inline_binding($wide) . '_range';
			$extra = $minimum === null ? 'i64 0, i1 zeroext false' : "i64 $minimum, i1 zeroext true";
			$this->binding($name);
			$native = $flow->call("void @$name($l, i64 $slots, $args, $extra)", '', $actions);
			if (!$direct) return $native;
		} elseif (!$direct || $minimum !== null) {
			$name = ($layout === null ? 'scpp_sequence_' : ($wide ? 'scpp_buffer64_' : 'scpp_buffer_')) . ($minimum === null ? 'copy_from' : 'grow_and_copy_from');
			$prefix = $layout === null ? '' : 'ptr, ';
			$extra = $minimum === null ? '' : ', i64';
			$this->scalar_helpers[$name] = "declare void @$name({$prefix}ptr, i64, ptr, i64, i64$extra)\n";
			if ($layout !== null) $args = ($kind === null ? "ptr %$layout, " : "ptr @g_$layout, ") . $args;
			if ($minimum !== null) $args .= ", i64 $minimum";
			$this->binding($name);
			$native = $flow->call("void @$name($args)", '', $actions);
			if (!$direct) return $native;
		}
		$header = $layout === null ? sequence_header::retained : ($wide ? sequence_header::wide : sequence_header::compact);
		$compact = $header !== sequence_header::retained;
		$offset = $header->data();
		$limit = $compare ? 'live' : 'cap';
		$checks = ($slots ? self::inline_view($dst, $l, $slots, $wide, $id, $s->destination->buffer) . self::inline_view($src, $l, $slots, $wide, "$id.peer", $s->destination->buffer)
			. "  %$id.src = add i64 %$id.peer.live, 0\n" : self::vector_header($dst, "$id.live", false, $compact, $wide) . self::vector_header($src, "$id.src", false, $compact, $wide)
			. ($compare ? '' : self::vector_header($dst, "$id.cap", true, $compact, $wide)))
			. $this->buffer_guard($flow, $actions, "$id.pos", "ule i64 $at, %$id.live", 1)
			. $this->buffer_guard($flow, $actions, "$id.start", "ule i64 $start, %$id.src", 1)
			. "  %$id.left = sub nuw i64 %$id.src, $start\n  %$id.room = sub nuw i64 %$id.$limit, $at\n"
			. $this->buffer_guard($flow, $actions, "$id.length", "ule i64 $n, %$id.left", 1);
		$ir = $compare ? 'i8' : self::sequence_ir_type($kind);
		$addresses = ($slots ? "  %$id.d = getelementptr i8, ptr %$id.data, i64 0\n  %$id.s = getelementptr i8, ptr %$id.peer.data, i64 0\n"
			: "  %$id.dp = getelementptr i8, ptr $dst, i64 $offset\n  %$id.sp = getelementptr i8, ptr $src, i64 $offset\n"
			. "  %$id.d = load ptr, ptr %$id.dp\n  %$id.s = load ptr, ptr %$id.sp\n")
			. "  %$id.to = getelementptr $ir, ptr %$id.d, i64 $at\n  %$id.from = getelementptr $ir, ptr %$id.s, i64 $start\n";
		if ($compare) {
			$this->scalar_helpers['memcmp'] = "declare i32 @memcmp(ptr, ptr, i64) nounwind\n";
			return $checks . $this->buffer_guard($flow, $actions, "$id.range", "ule i64 $n, %$id.room", 1)
				. "  %$id.empty = icmp eq i64 $n, 0\n  br i1 %$id.empty, label %$id.done, label %$id.read\n$id.read:\n"
				. $addresses . "  %$id.cmp = call i32 @memcmp(ptr %$id.to, ptr %$id.from, i64 $n)\n"
				. "  br label %$id.done\n$id.done:\n  %$id.order = phi i32 [ 0, %$id.range.ready ], [ %$id.cmp, %$id.read ]\n"
				. "  %$s->comparison = sext i32 %$id.order to i64\n";
		}
		$space = $minimum === null ? $this->buffer_guard($flow, $actions, "$id.space", "ule i64 $n, %$id.room", 0)
			: "  %$id.insufficient = icmp ugt i64 $n, %$id.room\n  %$id.reserve = icmp ugt i64 $minimum, %$id.cap\n"
				. "  %$id.grow = or i1 %$id.insufficient, %$id.reserve\n  br i1 %$id.grow, label %$id.slow, label %$id.fits\n"
				. "$id.slow:\n$native  br label %$id.done\n$id.fits:\n";
		$this->binding('scpp_buffer_bytes');
		$this->scalar_helpers['scpp_buffer_bytes'] = "declare void @scpp_buffer_bytes(ptr, ptr, i64) nounwind\n";
		$this->scalar_helpers['bytes_copy'] = "declare void @llvm.memmove.p0.p0.i64(ptr, ptr, i64, i1 immarg)\n";
		return $checks
			. $space
			. "  %$id.empty = icmp eq i64 $n, 0\n  br i1 %$id.empty, label %$id.done, label %$id.copy\n$id.copy:\n"
			. $addresses
			. "  %$id.bytes = mul nuw i64 $n, ptrtoint (ptr getelementptr ($ir, ptr null, i32 1) to i64)\n"
			. "  %$id.large = icmp ugt i64 %$id.bytes, 2048\n  %$id.distinct = icmp ne ptr %$id.d, %$id.s\n"
			. "  %$id.bulk = and i1 %$id.large, %$id.distinct\n  br i1 %$id.bulk, label %$id.blocks, label %$id.move\n"
			. "$id.blocks:\n  call void @scpp_buffer_bytes(ptr %$id.to, ptr %$id.from, i64 %$id.bytes)\n  br label %$id.publish\n"
			. "$id.move:\n  call void @llvm.memmove.p0.p0.i64(ptr %$id.to, ptr %$id.from, i64 %$id.bytes, i1 false)\n"
			. "  br label %$id.publish\n$id.publish:\n"
			. "  %$id.end = add nuw i64 $at, $n\n  %$id.more = icmp ugt i64 %$id.end, %$id.live\n"
			. "  %$id.next = select i1 %$id.more, i64 %$id.end, i64 %$id.live\n"
			. ($slots ? self::inline_publish($dst, $slots, $wide, $id, "%$id.next") : ($wide ? "  store i64 %$id.next, ptr %$id.live.ptr\n" : "  %$id.raw = trunc i64 %$id.next to i32\n  store i32 %$id.raw, ptr %$id.live.ptr\n"))
			. "  br label %$id.done\n$id.done:\n";
	}

	/** Only expose the call scratch to native code. Growth leaves the owner unchanged on failure.
	 * The scratch has no independent cleanup. Its successful state replaces the owner's bytes. */
	public function private_buffer_binding(string $op, sequence_header $header): string
	{
		$suffix = $header === sequence_header::wide ? '64' : '';
		$name = "buffer{$suffix}.local.$op";
		if (isset($this->scalar_helpers[$name])) return $name;
		$arg = match ($op) {
			'grow' => ', i64 %count',
			'drop' => '',
		};
		$type = self::header_storage($header);
		if ($op === 'drop') {
			$publish = self::empty_header($header, '%owner');
		} elseif ($header === sequence_header::compact) {
			$publish = "  %next = load $type, ptr %scratch, align 8\n  store $type %next, ptr %owner, align 8\n";
		} else {
			// Private heap reserve preserves live and reserves exactly max(old capacity, request).
			// Publish only after success. No view or callback can observe this scratch header.
			$offset = $header->counter(true);
			$publish = "  %data = load ptr, ptr %scratch, align 8\n"
				. "  %limit = getelementptr i8, ptr %owner, i64 $offset\n  %capacity = load i64, ptr %limit\n"
				. "  %grow = icmp ugt i64 %count, %capacity\n"
				. "  %next = select i1 %grow, i64 %count, i64 %capacity\n"
				. "  store ptr %data, ptr %owner, align 8\n  store i64 %next, ptr %limit\n";
		}
		$this->scalar_helpers[$name] = "define internal void @$name(ptr %scratch, ptr %layout, ptr %owner$arg) alwaysinline {\n"
			. "  %old = load $type, ptr %owner, align 8\n"
			. "  store $type %old, ptr %scratch, align 8\n  call void @scpp_buffer{$suffix}_$op(ptr %layout, ptr %scratch$arg)\n"
			. $publish . "  ret void\n}\n";
		return $name;
	}

	/** A checked slot has either a static stride or the forwarded range layout. */
	private static function slot_address(string $layout, string $base, string $address, string $index, string $id, ?string $kind, ?string $view = null): string
	{
		$load = $view ?? "  %$id.data = load ptr, ptr $base\n";
		if ($kind !== null && compact_buffer::trivial($kind)) {
			$ir = self::sequence_ir_type($kind);
			return $load . "  $address = getelementptr $ir, ptr %$id.data, i64 $index\n";
		}
		return "  %$id.width = load i64, $layout\n  %$id.offset = mul i64 %$id.width, $index\n"
			. $load . "  $address = getelementptr i8, ptr %$id.data, i64 %$id.offset\n";
	}

	/** Project existing native assignment functions onto live element addresses. */
	private function replacement_symbol(string $type): string
	{
		if ($type === 'string') {
			$this->uses_string_storage = true;
			return 'scpp_string_replace';
		}
		if ($type === 'shared' || $type === 'weak') {
			$retain = $this->owner('retain_' . $type);
			$replace = $this->owner('replace_' . $type);
			$this->definitions .= "define internal void @g.assign.$type(ptr %slot, ptr %src) nounwind {\n"
				. "  %value = load ptr, ptr %src\n  %held = call ptr @$retain(ptr %value)\n"
				. "  call void @$replace(ptr %slot, ptr %held)\n  ret void\n}\n";
			return "g.assign.$type";
		}
		if (str_starts_with($type, 'r_')) {
			$name = $this->stored_value_functions($type) . '_assign';
		} else $name = 'scpp_' . ($type === 'sequence' ? 'seq' : $type) . '_assign';
		$this->scalar_helpers[$name] = "declare void @$name(ptr, ptr)\n";
		return $name;
	}

	/** Read a checked native header field. Both ordinary and shared operations use this ABI. */
	public static function vector_header(string $slot, string $word, bool $capacity, bool $compact = false, bool $wide = false): string
	{
		if ($wide) {
			$offset = sequence_header::wide->counter($capacity);
			return "  %$word.ptr = getelementptr i8, ptr $slot, i64 $offset\n  %$word = load i64, ptr %$word.ptr\n";
		}
		$offset = ($compact ? sequence_header::compact : sequence_header::retained)->counter($capacity);
		return "  %$word.ptr = getelementptr i8, ptr $slot, i64 $offset\n  %$word.raw = load i32, ptr %$word.ptr\n"
			. "  %$word = zext i32 %$word.raw to i64\n";
	}

	/** The legacy native call takes the byte width. Obtain it from the receiver even for nested opaque slots. */
	public static function vector_width(string $slot, string $word): string
	{
		return "  %$word.layout = load ptr, ptr $slot\n  %$word = load i64, ptr %$word.layout\n";
	}

	/** @var array<string,bool> Plain descriptors also referenced by native adapters. */
	private array $external_elements = [];

	private function uses_native_sequence_policy(string $type): bool
	{
		return ($this->layouts[$type] ?? null)?->uses_native_sequence_policy() ?? false;
	}

	/** Request one adapter per layout and publish the authored cleanup entry it calls. */
	private function stored_value_functions(string $type): string
	{
		$prefix = 'scpp_stored_' . $type;
		$layout = $this->layouts[$type];
		$drop = $layout->optional_payload === null ? null : ($this->defined_drops[$layout->fields['payload']] ?? null);
		$this->runtime_calls[$prefix] ??= new Llvm_Stored_Value($layout, $this->layouts, $drop);
		if ($this->layouts[$type]->stored_value !== null) $this->scalar_helpers[$prefix] = "define weak_odr void @${prefix}_drop(ptr %value) nounwind {\n  call void @drop_$type(ptr %value)\n  ret void\n}\n";
		if ($drop !== null) {
			$argument = $drop->needs_receiver() ? 'ptr %value' : '';
			$this->scalar_helpers[$prefix] = "define weak_odr void @{$prefix}_drop(ptr %value) nounwind {\n  call void @drop_$drop->record($argument)\n  ret void\n}\n";
		}
		return $prefix;
	}

	private function initialize_stored_sequence(string $type, string $address): string
	{
		$prefix = $this->stored_value_functions($type);
		$this->scalar_helpers[$prefix . '_init'] = "declare void @${prefix}_init(ptr) nounwind\n";
		$this->scalar_helpers['seq_drop'] = "declare void @scpp_seq_drop(ptr) nounwind\n";
		return "  call void @${prefix}_init(ptr $address)\n";
	}

	/** Erased sequence slots store integer bits directly and records by their named layout. */
	private static function sequence_ir_type(string $type): string
	{
		if (str_starts_with($type, 'compact_')) return self::owner_storage(substr($type, 8));
		if ($type === 'f64') return 'double';
		return in_array($type, lowered_layout::DIRECT_WORDS, true) ? 'i' . substr($type, 1) : "%$type";
	}

	/** Use the same retained layout for authored construction and generated field initialization. */
	private function initialize_sequence_field(string $type, string $slot, string $temporary): string
	{
		if ($this->uses_native_sequence_policy($type)) return $this->initialize_stored_sequence($type, $slot);
		$kind = self::sequence_runtime_kind($type);
		$prefix = '';
		$descriptor = $kind === 'record' ? $this->record_elements($type, 'null')
			: $this->retained_descriptor($type, $kind, $temporary, $prefix);
		$this->scalar_helpers['void @scpp_seq_init'] = "declare void @scpp_seq_init(ptr, ptr)\n";
		$this->scalar_helpers['seq_drop'] = "declare void @scpp_seq_drop(ptr) nounwind\n";
		return $prefix . "  call void @scpp_seq_init(ptr $slot, ptr $descriptor)\n";
	}

	/** Reuse published range constants directly when available. */
	private function retained_descriptor(string $type, string $kind, string $temporary, string &$prefix): string
	{
		if (isset(type_registry::BOXED_STORAGE[$type])) {
			$this->buffer_provider($type);
			return "@g_buffer_$type";
		}
		$this->scalar_helpers["layout_$kind"] = "declare ptr @scpp_seq_{$kind}_layout() nounwind\n";
		$prefix = "  $temporary = call ptr @scpp_seq_{$kind}_layout()\n";
		return $temporary;
	}

	/** Select the same element lifetime for a local vector and an embedded vector. */
	private static function sequence_runtime_kind(string $type): string
	{
		if (isset(type_registry::BOXED_STORAGE[$type])) return $type;
		return match ($type) {
			'string', 'nullable_string' => $type,
			'vector_string', 'hash_string_string', 'hash_string_int64', 'hash_string', 'hash_vector', 'hash_callable', 'hash_nested_string', 'hash_nested_integer' => $type, 'shared' => 'owner', 'weak' => 'weak', 'sequence' => 'nested', 'vector' => 'vector', default => 'record'
		};
	}

	/** One shared set of lifetime callbacks. The final field carries the static range provider. */
	private function buffer_descriptor(string $kind): void
	{
		$slot = substr($kind, 8);
		$this->buffer_provider($slot);
		$width = compact_buffer::bytes($slot);
		$suffix = compact_buffer::wide($slot) ? '64' : '';
		$n = compact_buffer::extent($slot);
		$prefix = $n ? $this->inline_binding((bool)$suffix) : "buffer$suffix";
		$extra = $n ? ", i64 $n" : '';
		if ($n) $suffix = $prefix . "_$n";
		$slot = compact_buffer::child($slot);
		$this->definitions .= "@g_$kind = private constant %g.buffer { %g.desc { i64 $width, i64 8, ptr @g.buffer{$suffix}.copy, ptr @g.buffer{$suffix}.drop, ptr null },"
			. " i64 0, i64 0, ptr @g.buffer{$suffix}.replace, ptr @g.buffer{$suffix}.assign, ptr @g_buffer_$slot }\n";
		if (isset($this->scalar_helpers["buffer_ops$suffix"])) return;
		$this->scalar_helpers["buffer_ops$suffix"] = '';
		$this->scalar_helpers['buffer_descriptor'] = self::RANGE_VALUE_DESCRIPTOR;
		foreach (['copy', 'drop', 'replace', 'assign'] as $op) {
			$this->binding("scpp_{$prefix}_$op", 'compact-buffers');
			$source = $op === 'drop' ? '' : ', ptr %src';
			$effect = in_array($op, ['drop', 'replace'], true) ? ' nounwind' : '';
			$this->definitions .= "define internal void @g.buffer{$suffix}.$op(ptr %d, ptr %dst$source)$effect {\n"
				. "  %p = getelementptr %g.buffer, ptr %d, i32 0, i32 5\n  %layout = load ptr, ptr %p\n"
				. "  call void @scpp_{$prefix}_$op(ptr %layout$extra, ptr %dst$source)\n  ret void\n}\n";
		}
	}

	/** Range-backed records use the full Element prefix, including projected result commits. */
	private function buffer_record_value(string $kind, string $type, string $size, string $alignment): void
	{
		$this->buffer_provider($type);
		$this->scalar_helpers['buffer_descriptor'] = self::RANGE_VALUE_DESCRIPTOR;
		$this->definitions .= "@g_$kind = private constant %g.buffer { %g.desc { i64 $size, i64 $alignment,"
			. " ptr @g.record.copy, ptr @g.record.drop, ptr null }, i64 0, i64 0, ptr @g.record.commit, ptr @g.record.assign, ptr @g_buffer_$type }\n";
		$this->scalar_helpers['record.value'] ??= <<<'IR'
define internal void @g.record.copy(ptr %d, ptr %dst, ptr %src) {
  %p = getelementptr %g.buffer, ptr %d, i32 0, i32 5
  %layout = load ptr, ptr %p
  call void @scpp_record_copy(ptr %layout, ptr %dst, ptr %src, i64 1)
  ret void
}
define internal void @g.record.drop(ptr %d, ptr %dst) nounwind {
  %p = getelementptr %g.buffer, ptr %d, i32 0, i32 5
  %layout = load ptr, ptr %p
  call void @scpp_record_destroy(ptr %layout, ptr %dst, i64 1)
  ret void
}
define internal void @g.record.commit(ptr %d, ptr %dst, ptr %src) nounwind {
  %p = getelementptr %g.buffer, ptr %d, i32 0, i32 5
  %layout = load ptr, ptr %p

IR
			. self::descriptor_storage('old', 'd') . <<<'IR'
  call void @scpp_record_move(ptr %layout, ptr %old, ptr %dst, i64 1)
  call void @scpp_record_release(ptr %layout, ptr %dst, i64 1, i1 zeroext false)
  call void @scpp_record_move(ptr %layout, ptr %dst, ptr %src, i64 1)
  call void @scpp_record_release(ptr %layout, ptr %src, i64 1, i1 zeroext false)
  call void @scpp_record_release(ptr %layout, ptr %old, i64 1, i1 zeroext true)
  ret void
}
define internal void @g.record.assign(ptr %d, ptr %dst, ptr %src) {

IR
			. self::descriptor_storage('tmp', 'd') . <<<'IR'
  call void @g.record.copy(ptr %d, ptr %tmp, ptr %src)
  call void @g.record.commit(ptr %d, ptr %dst, ptr %tmp)
  ret void
}

IR;
	}

	/** LLVM uses the target layout for offsets and raw storage for fresh records. */
	private function buffer_record_range(string $name, lowered_layout $record): void
	{
		$type = "%$record->name";
		$entry = '{ i64, ptr, i64, i64 }';
		$fields = [];
		foreach ($record->range_entries() as $field => [$child, $bits, $extent]) {
			$this->buffer_provider($child);
			$offset = "ptrtoint (ptr getelementptr ($type, ptr null, i32 0, i32 {$record->indices[$field]}) to i64)";
			$fields[] = "$entry { i64 $offset, ptr @g_buffer_$child, i64 $bits, i64 $extent }";
		}
		$body = 'null';
		if ($drop = $this->defined_drops[$record->name] ?? null) {
			$body = "$name.retire";
			$arg = $drop->needs_receiver() ? 'ptr %row' : '';
			$this->scalar_helpers[$body] = "define internal void $body(ptr %row) nounwind {\n  call void @drop_$record->name($arg)\n  ret void\n}\n";
		}
		$begin = 'null';
		if ($record->inert_words()) {
			// Trivial aggregates also cross the ordinary by-value ABI with inert words.
			$begin = "$name.begin";
			$this->scalar_helpers[$begin] = "define internal void $begin(ptr %row) nounwind {\n  store $type zeroinitializer, ptr %row\n  ret void\n}\n";
		}
		$this->emit_range($name, $type, $fields, $body, $record->optional_payload !== null, begin: $begin);
	}

	/** @param string[] $fields */
	private function emit_range(string $name, string $type, array $fields, string $body = 'null', bool $optional = false, ?string $base = null, string $begin = 'null'): void
	{
		$entry = '{ i64, ptr, i64, i64 }';
		foreach (['copy', 'move', 'destroy', 'release', 'shift'] as $operation) {
			$this->binding("scpp_record_$operation", 'compact-buffers');
		}
		$this->scalar_helpers['record.range'] ??= "declare void @scpp_record_copy(ptr, ptr, ptr, i64)\n"
			. "declare void @scpp_record_move(ptr, ptr, ptr, i64) nounwind\n"
			. "declare void @scpp_record_destroy(ptr, ptr, i64) nounwind\n"
			. "declare void @scpp_record_release(ptr, ptr, i64, i1 zeroext) nounwind\n"
			. "declare void @scpp_record_shift(ptr, ptr, i64) nounwind\n";
		$count = count($fields);
		$width = "ptrtoint (ptr getelementptr ($type, ptr null, i32 1) to i64)";
		$align = "ptrtoint (ptr getelementptr ({ i8, $type }, ptr null, i32 0, i32 1) to i64)";
		$destroy = 'scpp_record_destroy';
		if ($base !== null) {
			$destroy = 'g.record.forward.destroy';
			$this->scalar_helpers[$destroy] ??= <<<'IR'
define internal void @g.record.forward.destroy(ptr %layout, ptr %data, i64 %count) nounwind {
entry:
  %width = load i64, ptr %layout
  br label %test
test:
  %p = phi ptr [ %data, %entry ], [ %next, %body ]
  %remaining = phi i64 [ %count, %entry ], [ %rest, %body ]
  %empty = icmp eq i64 %remaining, 0
  br i1 %empty, label %done, label %body
body:
  call void @scpp_record_destroy(ptr %layout, ptr %p, i64 1)
  %next = getelementptr i8, ptr %p, i64 %width
  %rest = sub i64 %remaining, 1
  br label %test
done:
  ret void
}

IR;
		}
		$rows = $base ?? $name;
		$this->scalar_helpers[$name] = ($base ? '' : "$name.fields = private constant [$count x $entry] [" . implode(', ', $fields) . "]\n")
			. "$name = private constant { i64, i64, ptr, ptr, ptr, ptr, ptr, ptr, ptr, i64, ptr, i8 } { i64 $width, i64 $align, "
			. "ptr @scpp_record_copy, ptr @scpp_record_move, ptr @$destroy, ptr @scpp_record_shift, ptr @scpp_record_release, ptr $rows.fields, ptr $begin, i64 $count, ptr $body, i8 " . (int)$optional . " }\n";
	}

	/** Intern physical range operations only for slots actually referenced in this unit. */
	private function buffer_provider(string $type): void
	{
		$type = compact_buffer::provider($type);
		$name = "@g_buffer_$type";
		if (isset($this->scalar_helpers[$name])) return;
		if (str_starts_with($type, 'forward_')) {
			$child = compact_buffer::child($type);
			$this->buffer_provider($child);
			$record = $this->layouts[$child];
			$body = isset($this->defined_drops[$child]) ? "@g_buffer_$child.retire" : 'null';
			$this->emit_range($name, "%$child", $record->fields, $body, $record->optional_payload !== null, "@g_buffer_$child");
			return;
		}
		if (str_starts_with($type, 'compact_')) {
			$owner = substr($type, 8);
			$child = compact_buffer::child($owner);
			$this->buffer_provider($child);
			$bits = compact_buffer::wide($owner) ? 64 : 32;
			$n = compact_buffer::extent($owner);
			$this->emit_range($name, self::owner_storage($owner), [
				"{ i64, ptr, i64, i64 } { i64 0, ptr @g_buffer_$child, i64 $bits, i64 $n }",
			]);
			return;
		}
		$record = $this->layouts[$type] ?? null;
		if ($record?->composed_range) {
			$this->buffer_record_range($name, $record);
			return;
		}
		if (isset(type_registry::NATIVE_STORAGE[$type])) {
			if (!isset($this->fixed["g_buffer_$type"])) $this->runtime_calls["g_buffer_$type"] ??= new Llvm_Field_Adapter($type, 'range');
		} elseif ($record?->managed_value) $this->runtime_calls["g_buffer_$type"] ??= new Llvm_Stored_Value($record, $this->layouts);
		elseif (self::sequence_runtime_kind($type) === 'record') {
			$this->record_elements($type, 'null', $name);
			return;
		}
		$this->binding("g_buffer_$type", 'compact-buffers');
		$this->scalar_helpers[$name] = "$name = external constant [7 x i64]\n";
	}

	/** Describe trivially copied vector elements using their target size and alignment. */
	private function record_elements(string $type, string $destroy, ?string $layout = null): string
	{
		if (($this->layouts[$type] ?? null)?->managed_value) throw new \LogicException("LLVM vector element lifetime is unavailable for $type");
		$layout ??= "@elements_$type";
		$ir_type = self::sequence_ir_type($type);
		$width = "ptrtoint (ptr getelementptr ($ir_type, ptr null, i32 1) to i64)";
		$alignment = "ptrtoint (ptr getelementptr ({ i8, $ir_type }, ptr null, i32 0, i32 1) to i64)";
		$linkage = isset($this->external_elements[$layout]) ? 'weak_odr' : 'linkonce_odr';
		$this->scalar_helpers[$layout] = "$layout = $linkage constant { i64, i64, ptr, ptr, ptr, ptr, ptr } { i64 $width, i64 $alignment, ptr null, ptr null, ptr $destroy, ptr null, ptr null }\n";
		return $layout;
	}

	/** Check the live count once before the capacity-dependent acquisition. */
	private function append_capacity(string $container, string $slot): string
	{
		$this->scalar_helpers['seq_append_snapshot'] = "declare void @scpp_seq_append_snapshot(ptr, ptr)\n";
		$this->scalar_helpers['seq_header'] = "%scpp.sequence.header = type { ptr, ptr, i32, i32 }\n";
		return "  %$slot.count.addr = getelementptr %scpp.sequence.header, ptr $container, i32 0, i32 2\n"
			. "  %$slot.capacity.addr = getelementptr %scpp.sequence.header, ptr $container, i32 0, i32 3\n"
			. "  %$slot.count = load i32, ptr %$slot.count.addr\n  %$slot.capacity = load i32, ptr %$slot.capacity.addr\n"
			. "  %$slot.spare = icmp ult i32 %$slot.count, %$slot.capacity\n"
			. "  br i1 %$slot.spare, label %$slot.write, label %$slot.grow\n$slot.grow:\n";
	}

	/** Read the data pointer after any growth. Only the successful write advances the live count. */
	private static function append_write(string $container, string $slot, string $type, string $store): string
	{
		return "  %$slot.data.addr = getelementptr %scpp.sequence.header, ptr $container, i32 0, i32 1\n"
			. "  %$slot.data = load ptr, ptr %$slot.data.addr\n  %$slot.index = zext i32 %$slot.count to i64\n"
			. "  %$slot = getelementptr $type, ptr %$slot.data, i64 %$slot.index\n"
			. $store
			. "  %$slot.next = add nuw i32 %$slot.count, 1\n  store i32 %$slot.next, ptr %$slot.count.addr\n"
			. "  br label %$slot.done\n$slot.done:\n";
	}

	/** Write already-evaluated scalar fields into spare capacity or a growth snapshot.
	 * @param lowered_cleanup_local[] $actions
	 */
	private function destination_append(lowered_destination_append $append, Llvm_Control $flow, array $actions, string &$scratch): string
	{
		$container = '%' . $append->container->name;
		$type = '%' . $append->element;
		$slot = $flow->name('append.slot');
		$scratch .= "  %$slot.snapshot = alloca $type\n";
		return $this->append_capacity($container, $slot)
			. $this->append_fields($append, "$slot.snapshot", $flow)
			. $flow->call("void @scpp_seq_append_snapshot(ptr $container, ptr %$slot.snapshot)", '', $actions)
			. "  br label %$slot.done\n$slot.write:\n"
			. self::append_write($container, $slot, $type, $this->append_fields($append, $slot, $flow));
	}

	/** Only a selected private word may be stored directly. @param lowered_cleanup_local[] $actions */
	private function append_staged_word(string $base, string $input, string $word, string $id, Llvm_Control $flow, array $actions): string
	{
		$this->scalar_helpers['seq_fresh_slot'] = "declare ptr @scpp_seq_fresh_slot(ptr, i64)\n";
		$store = "  %$id.payload = load i64, ptr $word\n  store i64 %$id.payload, ptr %$id\n";
		return "  %$id.staged = icmp eq ptr $input, $word\n"
			. "  br i1 %$id.staged, label %$id.check, label %$id.copy\n$id.check:\n"
			. $this->append_capacity($base, $id)
			. $flow->call("ptr @scpp_seq_fresh_slot(ptr $base, i64 8)", '', $actions)
			. "  br label %$id.write\n$id.copy:\n"
			. $flow->call("void @scpp_seq_append_snapshot(ptr $base, ptr $input)", '', $actions)
			. "  br label %$id.done\n$id.write:\n"
			. self::append_write($base, $id, 'i64', $store);
	}

	/** Store the evaluated fields into either the growth snapshot or the reserved element slot. */
	private function append_fields(lowered_destination_append $append, string $slot, Llvm_Control $flow): string
	{
		$text = '';
		foreach ($append->fields as $index => $value) {
			$field = $flow->name('append.field');
			$text .= "  %$field = getelementptr %$append->element, ptr %$slot, i32 0, i32 $index\n";
			$text .= '  store i64 ' . self::operand($value) . ", ptr %$field\n";
		}
		return $text;
	}

	/**
	 * Emit the selected operation using the sequence element's storage contract.
	 * @param lowered_cleanup_local[] $actions
	 */
	private function sequence_instruction(lowered_sequence_op|lowered_sequence_assignment $s, Llvm_Control $flow, array $actions): string
	{
		if ($s instanceof lowered_sequence_assignment) {
			$args = "ptr %{$s->destination->name}, ptr %{$s->source->name}";
			if ($kind = $s->destination->buffer) {
				if ($s->mode === sequence_assignment::move) return '  call ' . $this->owner_operation($kind, 'replace', $args, $s->destination->sparse) . "\n";
				return $flow->call($this->owner_operation($kind, 'assign', $args, $s->destination->sparse), '', $actions);
			}
			switch ($s->mode) {
				case sequence_assignment::copy:
					$this->scalar_helpers['scpp_seq_assign'] = "declare void @scpp_seq_assign(ptr, ptr)\n";
					return $flow->call("void @scpp_seq_assign($args)", '', $actions);
				case sequence_assignment::move:
					$this->scalar_helpers['seq_replace'] = "declare void @scpp_seq_replace(ptr, ptr) nounwind\n";
					return "  call void @scpp_seq_replace($args)\n";
			}
		}
		$type = $s->element;
		$slot = '%' . $s->container->name;
		$item = '%' . ($s->item?->name ?? '');
		$index = self::operand($s->index);
		$compact = $s->container->buffer !== null;
		if ($compact) {
			$type = compact_buffer::child($s->container->buffer);
			if ($s->action === sequence_action::initialize) return $this->empty_owner($s->container->buffer, $slot);
			if ($s->action === sequence_action::copy) return $flow->call($this->owner_operation($s->container->buffer, 'copy', "ptr $slot, ptr $item"), '', $actions);
			if ($s->action === sequence_action::select) {
				$id = $flow->name('buffer.slot');
				$n = $s->container->inline_slots;
				$view = $n ? self::inline_view($slot, "ptr @g_buffer_$type", $n, $s->container->wide_header, $id, $s->container->buffer) : null;
				return self::slot_address("ptr @g_buffer_$type", $slot, $item, $index, $id, $type, $view);
			}
			throw new \LogicException("Unplanned compact sequence operation {$s->action->name}");
		}
		// The preceding guard dominates this access. No user operation runs between them.
		if ($s->checked_slot && compact_buffer::trivial($type)
			&& in_array($s->action, [sequence_action::select, sequence_action::set, sequence_action::append], true)) {
			$id = $flow->name('checked.slot');
			$ir = self::sequence_ir_type($type);
			$append = $s->action === sequence_action::append;
			$data_offset = sequence_header::retained->data();
			$text = $append ? self::vector_header($slot, $id, false, $compact) : '';
			$at = $append ? "%$id" : $index;
			$address = $s->action === sequence_action::select ? $item : "%$id.slot";
			$text .= "  %$id.base = getelementptr i8, ptr $slot, i64 $data_offset\n  %$id.data = load ptr, ptr %$id.base\n"
				. "  $address = getelementptr $ir, ptr %$id.data, i64 $at\n";
			if ($s->action === sequence_action::select) return $text;
			$text .= "  %$id.value = load $ir, ptr $item\n  store $ir %$id.value, ptr $address\n";
			return $text . ($append ? "  %$id.next = add nuw i32 %$id.raw, 1\n  store i32 %$id.next, ptr %$id.ptr\n" : '');
		}
		if ($s->action === sequence_action::clear) {
			$this->scalar_helpers['seq_clear'] = "declare void @scpp_seq_clear(ptr) nounwind\n";
			return "  call void @scpp_seq_clear(ptr $slot)\n";
		}
		if ($s->action === sequence_action::resize && ($this->layouts[$type] ?? null)?->owner_element_type() !== null) {
			$symbol = $this->stored_value_functions($type) . '_resize';
			$this->scalar_helpers[$symbol] = "declare void @$symbol(ptr, i64, ptr)\n";
			return $flow->call("void @$symbol(ptr $slot, i64 $index, ptr $item)", '', $actions);
		}
		if (in_array($s->action, [sequence_action::reserve, sequence_action::resize, sequence_action::compact], true)) {
			$width = $flow->name('stride');
			$symbol = "void @scpp_seq_{$s->action->value}";
			$fill = $s->action === sequence_action::resize ? "ptr $item, " : '';
			$args = $fill === '' ? 'ptr, i64, i64' : 'ptr, i64, ptr, i64';
			$this->scalar_helpers[$symbol] = "declare $symbol($args)\n";
			return self::vector_width($slot, $width) . $flow->call("$symbol(ptr $slot, i64 $index, {$fill}i64 %$width)", '', $actions);
		}
		if ($this->uses_native_sequence_policy($type)) {
			if ($s->action === sequence_action::initialize) return $this->initialize_stored_sequence($type, $slot);
			if ($s->action === sequence_action::select && $this->layouts[$type]->optional_payload !== null) {
				$symbol = $this->stored_value_functions($type) . '_slot';
				$this->scalar_helpers[$symbol] = "declare ptr @$symbol(ptr, i64)\n";
				return $flow->call("ptr @$symbol(ptr $slot, i64 $index)", $s->item?->name ?? '', $actions);
			}
			if (in_array($s->action, [sequence_action::append, sequence_action::set], true)) {
				$symbol = $this->stored_value_functions($type) . '_' . $s->action->value;
				$indexed = $s->action === sequence_action::set;
				$this->scalar_helpers[$symbol] = "declare void @$symbol(" . ($indexed ? 'ptr, i64, ptr' : 'ptr, ptr') . ")\n";
				$args = "ptr $slot, " . ($indexed ? "i64 $index, " : '') . "ptr $item";
				return $flow->call("void @$symbol($args)", '', $actions);
			}
		} elseif ($s->managed_element) throw new \LogicException("LLVM vector element lifetime is unavailable for $type");
		// Retained owners use the same range descriptor and checked slot helpers as snapshots.
		if (isset(type_registry::BOXED_STORAGE[$type])) {
			if ($s->action === sequence_action::append) {
				$this->scalar_helpers['seq_append_snapshot'] = "declare void @scpp_seq_append_snapshot(ptr, ptr)\n";
				return $flow->call("void @scpp_seq_append_snapshot(ptr $slot, ptr $item)", '', $actions);
			}
			if ($s->action === sequence_action::select || $s->action === sequence_action::set) {
				$width = type_registry::BOXED_STORAGE[$type]['size'];
				$this->scalar_helpers['ptr @scpp_seq_at'] = "declare ptr @scpp_seq_at(ptr, i64, i64)\n";
				$at = "ptr @scpp_seq_at(ptr $slot, i64 $index, i64 $width)";
				if ($s->action === sequence_action::select) return $flow->call($at, $s->item->name, $actions);
				$target = $flow->name('live.slot');
				$assign = "scpp_{$type}_box_assign";
				$this->scalar_helpers[$assign] = "declare void @$assign(ptr, ptr)\n";
				return $flow->call($at, $target, $actions) . $flow->call("void @$assign(ptr %$target, ptr $item)", '', $actions);
			}
		}
		$vector = vector_storage_kind::tryFrom($type);
		$native = $vector?->slot_header() ?? lowered_layout::NATIVE_POINTER_FIELDS[$type] ?? null;
		if ($native !== null) $this->runtime_calls['sequence_' . $type] ??= new Llvm_Native_Sequence_Element($type, $native);
		$kind = $native === null ? self::sequence_runtime_kind($type) : $type;
		$ir_type = $vector?->native_slot() ? '[3 x i64]' : ($native !== null || $type === 'nullable_string' ? 'ptr' : self::sequence_ir_type($type));
		$width = "ptrtoint (ptr getelementptr ($ir_type, ptr null, i32 1) to i64)";
		$drop = $s->drop === null ? 'null' : '@drop_' . $type;
		$prefix = '';
		switch ($s->action) {
			case sequence_action::initialize:
				$layout = "@elements_$type";
				if ($kind !== 'record') {
					$layout = $this->retained_descriptor($type, $kind, '%' . $flow->name('layout'), $prefix);
				} else {
					$destroy = 'null';
					if ($s->drop !== null) {
						$destroy = "@drop_elements_$type";
						$this->scalar_helpers[$destroy] = "define linkonce_odr void $destroy(ptr %layout, ptr %data, i64 %count) nounwind {\nentry:\n  br label %test\ntest:\n  %n = phi i64 [%count, %entry], [%next, %body]\n  %empty = icmp eq i64 %n, 0\n  br i1 %empty, label %done, label %body\nbody:\n  %next = sub i64 %n, 1\n  %element = getelementptr %$type, ptr %data, i64 %next\n  call void $drop(ptr %element)\n  br label %test\ndone:\n  ret void\n}\n";
					}
					$layout = $this->record_elements($type, $destroy);
				}
				$this->scalar_helpers['seq_drop'] = "declare void @scpp_seq_drop(ptr) nounwind\n";
				$name = 'init'; $args = ["ptr $slot", "ptr $layout"]; break;
			case sequence_action::copy:
				$this->scalar_helpers['seq_drop'] = "declare void @scpp_seq_drop(ptr) nounwind\n";
				$name = 'copy'; $args = ["ptr $slot", "ptr $item"]; break;
			case sequence_action::select:
				$name = $kind === 'record' ? 'at' : 'at_' . $kind;
				$args = ["ptr $slot", "i64 $index"];
				if ($kind === 'record') $args[] = "i64 $width";
				break;
			case sequence_action::append:
			case sequence_action::set:
				$name = $s->action->value . '_' . $kind;
				$args = ["ptr $slot"];
				if ($s->action === sequence_action::set) $args[] = "i64 $index";
				$args[] = "ptr $item";
				if ($kind === 'record') {
					if ($s->action === sequence_action::set) $args[] = "i64 $width";
					$args[] = "ptr $drop";
				}
				break;
		}
		$result = $s->action === sequence_action::select ? 'ptr' : 'void';
		$symbol = "$result @scpp_seq_$name";
		$this->scalar_helpers[$symbol] = "declare $symbol(" . implode(', ', array_map(static fn($v) => explode(' ', $v, 2)[0], $args)) . ")\n";
		return $prefix . $flow->call("$symbol(" . implode(', ', $args) . ')', $s->action === sequence_action::select ? ($s->item?->name ?? '') : '', $actions);
	}
}
