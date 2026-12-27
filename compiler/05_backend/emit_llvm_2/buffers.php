<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Dense owner operations. Only these projections know the active owner representation. */
trait Llvm2_Buffers
{
	private static function buffer_type(?string $key): string
	{
		if (!$key || !in_array('buffer-element:' . compact_buffer::child($key), Llvm2_Target::facts()['services'], true)) throw new \RuntimeException("runtime_2 unsupported buffer element $key");
		$words = intdiv(compact_buffer::bytes($key), 8);
		return "[$words x i64]";
	}

	/** One private projection and growth implementation per policy in this source. */
	private function buffer_ops(string $key): string
	{
		$name = "@bytes.$key";
		if (isset($this->globals[$name])) return $name;
		$type = self::buffer_type($key);
		$header = sequence_header::owner($key);
		$n = compact_buffer::extent($key);
		$element = new lowered_element_layout(compact_buffer::child($key));
		$stride = $element->stride;
		$layout = $header->layout($stride, $element->alignment, $n);
		if ($layout['size'] !== compact_buffer::bytes($key)) throw new \LogicException('Buffer layout mismatch');
		$lifetime = $this->element_ops(compact_buffer::child($key));
		$retire = !$lifetime ? '' : "  %live = extractvalue {ptr,i64,i64} %v, 1\n  call void $lifetime.retire(ptr %data, i64 %live)\n";
		$tag = $layout['tag'];
		$count = $header->counter(false);
		$capacity = $header->counter(true);
		$wide = $header === sequence_header::wide;
		$word = $wide ? 'i64' : 'i32';
		$allocate = $this->external('allocate');
		$free = $this->external('release');
		$this->globals['memcpy'] = "declare void @llvm.memcpy.p0.p0.i64(ptr, ptr, i64, i1 immarg)\n";
		$init = $test = $inline = $publish = $reset = '';
		if ($n) {
			$addr = "  %tag = getelementptr i8, ptr %p, i64 $tag\n";
			$init = $addr . "  store i8 -128, ptr %tag\n";
			$test = $addr . "  %flag = load i8, ptr %tag\n  %local = icmp slt i8 %flag, 0\n"
				. "  br i1 %local, label %inline, label %heap\ninline:\n";
			if ($n <= 127) {
				$inline = "  %masked = and i8 %flag, 127\n  %used = zext i8 %masked to i64\n";
				$publish = "  %byte = trunc i64 %len to i8\n  %marked = or i8 %byte, -128\n  store i8 %marked, ptr %tag\n";
			} else {
				$offset = $tag - ($wide ? 8 : 4);
				$spare = "  %spare = getelementptr i8, ptr %p, i64 $offset\n";
				$inline = $spare . "  %stored = load $word, ptr %spare, align 1\n  %used = zext i32 %stored to i64\n";
				if ($wide) $inline = $spare . "  %used = load i64, ptr %spare, align 1\n";
				$publish = $spare . "  store $word %value, ptr %spare, align 1\n";
			}
			$inline = $test . $inline . "  %a = insertvalue {ptr,i64,i64} zeroinitializer, ptr %p, 0\n"
				. "  %b = insertvalue {ptr,i64,i64} %a, i64 %used, 1\n  %c = insertvalue {ptr,i64,i64} %b, i64 $n, 2\n"
				. "  ret {ptr,i64,i64} %c\nheap:\n";
			$publish = $test . $publish . "  ret void\nheap:\n";
			$reset = $addr . "  store i8 0, ptr %tag\n";
		}
		$extend = $wide ? '' : "  %size = zext i32 %raw.size to i64\n  %cap = zext i32 %raw.cap to i64\n";
		$prefix = $wide ? '%' : '%raw.';
		$narrow = $wide ? 'add i64 %len, 0' : 'trunc i64 %len to i32';
		$limit = $wide ? 'add i64 %want, 0' : 'trunc i64 %want to i32';
		$this->globals[$name] = <<<IR
define internal void $name.init(ptr %p) {
  store $type zeroinitializer, ptr %p
{$init}  ret void
}
define internal {ptr,i64,i64} $name.view(ptr %p) {
{$inline}  %data = load ptr, ptr %p
  %s = getelementptr i8, ptr %p, i64 $count
  %k = getelementptr i8, ptr %p, i64 $capacity
  {$prefix}size = load $word, ptr %s
  {$prefix}cap = load $word, ptr %k
{$extend}  %one = insertvalue {ptr,i64,i64} poison, ptr %data, 0
  %two = insertvalue {ptr,i64,i64} %one, i64 %size, 1
  %three = insertvalue {ptr,i64,i64} %two, i64 %cap, 2
  ret {ptr,i64,i64} %three
}
define internal void $name.publish(ptr %p, i64 %len) {
  %value = $narrow
{$publish}  %s = getelementptr i8, ptr %p, i64 $count
  store $word %value, ptr %s
  ret void
}
define internal void $name.drop(ptr %p) {
  %v = call {ptr,i64,i64} $name.view(ptr %p)
  %data = extractvalue {ptr,i64,i64} %v, 0
{$retire}  %local = icmp eq ptr %data, %p
  %heap = select i1 %local, ptr null, ptr %data
  call $free(ptr %heap)
  call void $name.init(ptr %p)
  ret void
}
define internal i1 $name.grow(ptr %p, i64 %want) {
  %v = call {ptr,i64,i64} $name.view(ptr %p)
  %cap = extractvalue {ptr,i64,i64} %v, 2
  %fits = icmp ule i64 %want, %cap
  br i1 %fits, label %done, label %spill
spill:
  %bytes = mul nuw i64 %want, $stride
  %block = call $allocate(i64 %bytes)
  %failed = icmp eq ptr %block, null
  br i1 %failed, label %fail, label %transfer
fail:
  ret i1 false
transfer:
  %data = extractvalue {ptr,i64,i64} %v, 0
  %size = extractvalue {ptr,i64,i64} %v, 1
  %live.bytes = mul nuw i64 %size, $stride
  call void @llvm.memcpy.p0.p0.i64(ptr %block, ptr %data, i64 %live.bytes, i1 false)
  call void $name.install(ptr %p, ptr %data, ptr %block, i64 %want, i64 %size)
  br label %done
done:
  ret i1 true
}
define internal void $name.install(ptr %p, ptr %data, ptr %block, i64 %want, i64 %size) {
  %local = icmp eq ptr %data, %p
  %heap = select i1 %local, ptr null, ptr %data
  call $free(ptr %heap)
{$reset}  store ptr %block, ptr %p
  %k = getelementptr i8, ptr %p, i64 $capacity
  %limit = $limit
  store $word %limit, ptr %k
  call void $name.publish(ptr %p, i64 %size)
  ret void
}

IR;
		return $name;
	}

	private function view(scalar_place $place, string $id): string
	{
		$ops = $this->buffer_ops($place->buffer ?? $this->text_key());
		return "  $id.v = call {ptr,i64,i64} $ops.view(ptr %$place->name)\n"
			. "  $id.data = extractvalue {ptr,i64,i64} $id.v, 0\n  $id.size = extractvalue {ptr,i64,i64} $id.v, 1\n"
			. "  $id.cap = extractvalue {ptr,i64,i64} $id.v, 2\n";
	}

	/** Construction and selected addresses follow the checked access emitted by lowering. */
	private function sequence(lowered_sequence_op $step, string $id): string
	{
		$p = $step->container;
		$ops = $this->buffer_ops($p->buffer);
		$index = self::operand($step->index);
		$stride = (new lowered_element_layout(compact_buffer::child($p->buffer)))->stride;
		return match ($step->action) {
			sequence_action::initialize => "  call void $ops.init(ptr %$p->name)\n",
			sequence_action::copy => "  call void $ops.init(ptr %$p->name)\n"
				. $this->transfer($step->item, "%$p->name", false, $id),
			sequence_action::select => $this->view($p, $id) . "  %{$step->item->name} = getelementptr [$stride x i8], ptr $id.data, i64 $index\n",
			default => throw new \RuntimeException("runtime_2 unsupported sequence {$step->action->name}"),
		};
	}

	/** A fallible copy grows before touching live bytes. A move transfers the entire owner. */
	private function transfer(scalar_place $source, string $dst, bool $move, string $id): string
	{
		$key = $source->buffer ?? $this->text_key();
		$ops = $this->buffer_ops($key);
		$src = '%' . $source->name;
		$label = substr($id, 1);
		$text = "  $id.same = icmp eq ptr $src, $dst\n  br i1 $id.same, label %$label.done, label %$label.transfer\n$label.transfer:\n";
		if ($move) {
			$bytes = compact_buffer::bytes($key);
			$text .= "  call void $ops.drop(ptr $dst)\n  call void @llvm.memcpy.p0.p0.i64(ptr $dst, ptr $src, i64 $bytes, i1 false)\n"
				. "  call void $ops.init(ptr $src)\n";
		} else {
			$copy = $this->owner_copy($key, $ops);
			$text .= "  $id.ok = call i1 $copy(ptr $dst, ptr $src)\n" . $this->guard("$id.ok", 'allocation_failed');
		}
		return $text . "  br label %$label.done\n$label.done:\n";
	}

	/** Validate positions and lengths before computing any element address. */
	private function dense_range(lowered_buffer_range $step, string $id): string
	{
		$dst = $step->destination;
		$src = $step->source;
		$ops = $this->buffer_ops($dst->buffer);
		if ($src->buffer !== $dst->buffer) throw new \LogicException('Inconsistent range policies');
		$at = self::operand($step->at);
		$start = self::operand($step->start);
		$n = self::operand($step->count);
		$compare = $step->comparison !== null;
		$text = $this->view($dst, "$id.dst") . $this->view($src, "$id.src")
			. "  $id.a = icmp ule i64 $at, $id.dst.size\n  $id.b = icmp ule i64 $start, $id.src.size\n"
			. "  $id.positions = and i1 $id.a, $id.b\n  $id.left = sub i64 $id.src.size, $start\n"
			. "  $id.fits = icmp ule i64 $n, $id.left\n  $id.valid = and i1 $id.positions, $id.fits\n";
		$valid = "$id.valid";
		if ($compare) {
			$text .= "  $id.remaining = sub i64 $id.dst.size, $at\n  $id.live = icmp ule i64 $n, $id.remaining\n"
				. "  $id.both = and i1 $id.live, $id.valid\n";
			$valid = "$id.both";
		}
		$text .= $this->checked($valid, 'buffer_index_out_of_range');
		$data = $id;
		$slot = compact_buffer::child($dst->buffer);
		$element = new lowered_element_layout($slot);
		$lifetime = $this->element_ops($slot);
		if ($step->minimum !== null) {
			$max = sequence_header::owner($dst->buffer)->layout($element->stride, $element->alignment)['maximum'];
			$min = self::operand($step->minimum);
			$text .= "  $id.end = add nuw i64 $at, $n\n  $id.larger = icmp ugt i64 $min, $id.end\n"
				. "  $id.want = select i1 $id.larger, i64 $min, i64 $id.end\n  $id.limit = icmp ule i64 $id.want, $max\n"
				. $this->checked("$id.limit", 'buffer_capacity_out_of_range');
		} elseif (!$compare) {
			$text .= "  $id.end = add nuw i64 $at, $n\n  $id.room = icmp ule i64 $id.end, $id.dst.cap\n"
				. $this->checked("$id.room", 'buffer_full');
		}
		if ($lifetime) {
			if ($compare) throw new \LogicException('Managed byte comparison');
			$width = $element->stride;
			$range = $this->managed_range($ops, $lifetime, $width);
			$want = $step->minimum === null ? "$id.end" : "$id.want";
			return $text . "  $id.from = getelementptr [$width x i8], ptr $id.src.data, i64 $start\n"
				. "  $id.ok = call i1 $range(ptr %$dst->name, i64 $at, ptr $id.from, i64 $n, i64 $want)\n"
				. $this->guard("$id.ok", 'allocation_failed');
		}
		if ($step->minimum !== null) {
			$text .= "  $id.grown = call i1 $ops.grow(ptr %$dst->name, i64 $id.want)\n" . $this->guard("$id.grown", 'allocation_failed');
			// A borrowed peer may be the same owner. Reobserve both after promotion.
			$data = "$id.new";
			$text .= $this->view($dst, "$data.dst") . $this->view($src, "$data.src");
		}
		$label = substr($id, 1);
		$text .= "  $id.empty = icmp eq i64 $n, 0\n  br i1 $id.empty, label %$label.zero, label %$label.work\n"
			. "$label.zero:\n  br label %$label.done\n$label.work:\n"
			. "  $id.to = getelementptr i8, ptr $data.dst.data, i64 $at\n  $id.from = getelementptr i8, ptr $data.src.data, i64 $start\n";
		if ($compare) {
			$cmp = $this->external('compare');
			return $text . "  $id.raw = call $cmp(ptr $id.to, ptr $id.from, i64 $n)\n  $id.cmp = sext i32 $id.raw to i64\n"
				. "  br label %$label.done\n$label.done:\n  %$step->comparison = phi i64 [0, %$label.zero], [$id.cmp, %$label.work]\n";
		}
		$this->globals['memmove'] = "declare void @llvm.memmove.p0.p0.i64(ptr, ptr, i64, i1 immarg)\n";
		return $text . "  call void @llvm.memmove.p0.p0.i64(ptr $id.to, ptr $id.from, i64 $n, i1 false)\n"
			. "  $id.extend = icmp ugt i64 $id.end, $id.dst.size\n"
			. "  $id.next = select i1 $id.extend, i64 $id.end, i64 $id.dst.size\n"
			. "  call void $ops.publish(ptr %$dst->name, i64 $id.next)\n  br label %$label.done\n$label.done:\n";
	}

	/** Lowering proved that every iteration constructs one byte without invalidating the owner. */
	private function append_window(append_window $step): string
	{
		$id = '%window.' . $step->index->name;
		if (!$step->publish) return $this->view($step->owner, $id);
		$ops = $this->buffer_ops($step->owner->buffer);
		return "  $id.total = load i64, ptr %{$step->index->name}\n"
			. "  call void $ops.publish(ptr %{$step->owner->name}, i64 $id.total)\n";
	}

	/** Consume the ordered capacity and live-slot checks chosen by ordinary lowering. */
	private function leaf(collection_leaf $step, string $id): string
	{
		if ($step->window) {
			$data = '%window.' . $step->window->name . '.data';
			return "  $id.index = load i64, ptr %{$step->window->name}\n"
				. "  $id.addr = getelementptr i8, ptr $data, i64 $id.index\n"
				. "  $id.byte = load i8, ptr %{$step->input->name}\n  store i8 $id.byte, ptr $id.addr\n";
		}
		$p = $step->receiver;
		$ops = $this->buffer_ops($p->buffer);
		$v = $this->view($p, $id);
		$i = self::operand($step->index);
		$element = new lowered_element_layout(compact_buffer::child($p->buffer));
		$lifetime = $this->element_ops(compact_buffer::child($p->buffer));
		$stride = $element->stride;
		$max = sequence_header::owner($p->buffer)->layout($element->stride, $element->alignment)['maximum'];
		switch ($step->op) {
			case 'buffer_capacity':
				return "  $id.ok = icmp ule i64 $i, $max\n" . $this->checked($id . '.ok', 'buffer_capacity_out_of_range');
			case 'reserve':
				return "  $id.ok = call i1 $ops.grow(ptr %$p->name, i64 $i)\n" . $this->guard("$id.ok", 'allocation_failed');
			case 'count':
			case 'capacity':
				$value = $step->op === 'count' ? "$id.size" : "$id.cap";
				return $v . "  store i64 $value, ptr %{$step->output->name}\n";
			case 'buffer_spare':
				return $v . "  $id.ok = icmp ult i64 $id.size, $id.cap\n" . $this->checked("$id.ok", 'buffer_full');
			case 'buffer_index':
				return $v . "  $id.ok = icmp ult i64 $i, $id.size\n" . $this->checked("$id.ok", 'buffer_index_out_of_range');
			case 'append':
			case 'replace':
				$after = '';
				if ($step->op === 'append') {
					$i = "$id.size";
					if ($p->inline_slots) $v .= "  $id.ok = icmp ult i64 $i, $id.cap\n" . $this->checked("$id.ok", 'buffer_full');
					$after = "  $id.next = add nuw i64 $i, 1\n  call void $ops.publish(ptr %$p->name, i64 $id.next)\n";
				}
				if ($lifetime) {
					$call = $step->op === 'append' ? "$lifetime.acquire" : "$lifetime.replace";
					$count = $step->op === 'append' ? ', i64 1' : '';
					return $v . "  $id.addr = getelementptr [$stride x i8], ptr $id.data, i64 $i\n"
						. "  $id.copied = call i1 $call(ptr $id.addr, ptr %{$step->input->name}$count)\n"
						. $this->guard("$id.copied", 'allocation_failed') . $after;
				}
				return $v . "  $id.addr = getelementptr i8, ptr $id.data, i64 $i\n"
					. "  $id.byte = load i8, ptr %{$step->input->name}\n  store i8 $id.byte, ptr $id.addr\n" . $after;
			case 'truncate':
				return $v . "  $id.ok = icmp ule i64 $i, $id.size\n" . $this->checked("$id.ok", 'buffer_truncate_out_of_range')
					. (!$lifetime ? '' : "  $id.tail = getelementptr [$stride x i8], ptr $id.data, i64 $i\n"
						. "  $id.removed = sub nuw i64 $id.size, $i\n  call void $lifetime.retire(ptr $id.tail, i64 $id.removed)\n")
					. "  call void $ops.publish(ptr %$p->name, i64 $i)\n";
			case 'clear':
				return (!$lifetime ? '' : $v . "  call void $lifetime.retire(ptr $id.data, i64 $id.size)\n")
					. "  call void $ops.publish(ptr %$p->name, i64 0)\n";
			case 'reset':
				return "  call void $ops.drop(ptr %$p->name)\n";
		}
		throw new \RuntimeException("runtime_2 unsupported dense operation $step->op");
	}
}
