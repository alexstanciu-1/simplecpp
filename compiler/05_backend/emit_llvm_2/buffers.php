<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Dense owner operations. Only these projections know the active owner representation.
 * Stage 3 M12 use the same leaf and transfer actions for direct and descriptor-backed buffers.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::COLLECTIONS)]
#[Responsibilities(Responsibility::LLVM_INSTRUCTIONS, Responsibility::LLVM_TYPES)]
#[MigrationPending('M12')]
trait Llvm2_Buffers
{
	/** @var physical_buffer_reset[] Qualified empty representations by element slot. */
	private array $resets /** array<string,physical_buffer_reset> */;

	private function buffer_type(?string $key): string
	{
		if (!$key || !$this->supports_slot(compact_buffer::child($key))) throw new \RuntimeException("runtime_2 unsupported buffer element $key");
		$words = intdiv(compact_buffer::bytes($key), 8);
		return "[$words x i64]";
	}

	/** Destroy private copied storage without retiring its unpublished elements. */
	private function discard_buffer(string $key, string $ops): string
	{
		$slot = compact_buffer::child($key);
		// These cases own only text, so discarding an internal copy has the same drop.
		if ($this->element_binding($slot)->kind === physical_element_kind::tagged_text) return "$ops.drop";
		$name = "$ops.discard";
		if (isset($this->globals[$name]) || lowered_descriptor::range(compact_buffer::provider($key))->role === descriptor_role::forward_buffer) return $name;
		$descriptor = $this->physical_descriptor(new lowered_descriptor(descriptor_role::element, $slot));
		$this->compound_ops();
		$this->globals[$name] = <<<IR
define internal void $name(ptr %buffer) {
  %view = call {ptr,i64,i64} $ops.view(ptr %buffer)
  %data = extractvalue {ptr,i64,i64} %view, 0
  %count = extractvalue {ptr,i64,i64} %view, 1
  call void @compound.discard(ptr $descriptor, ptr %data, i64 %count)
  call void $ops.publish(ptr %buffer, i64 0)
  call void $ops.drop(ptr %buffer)
  ret void
}

IR;
		return $name;
	}

	/** One private projection and growth implementation per policy in this source. */
	private function buffer_ops(?string $key, ?scalar_place $projection = null): string
	{
		$header = $key !== null ? sequence_header::owner($key) : ($projection?->wide_header ? sequence_header::wide : sequence_header::compact);
		$n = $key !== null ? compact_buffer::extent($key) : ($projection?->inline_slots ?? 0);
		$name = $key === null ? "@dense.$header->name.$n" : "@bytes.$key";
		if (isset($this->globals[$name])) return $name;
		$ctx = $geometry = $load = '';
		$dispose = "$name.drop";
		$callback = $disposals = '';
		if ($key === null) {
			$ctx = 'ptr %desc, ';
			$load = "  %stride = load i64, ptr %desc\n";
			$stride = '%stride';
			$type = '[' . $header->size() . ' x i8]';
			[$floor, $extra] = $header->inline_geometry($n);
			$minimum = ($floor + 7) & -8;
			$rounded = $extra + 7;
			$geometry = $load . "  %payload = mul nuw i64 %stride, $n\n  %end = add nuw i64 %payload, $rounded\n"
				. "  %rounded = and i64 %end, -8\n  %small = icmp ult i64 %rounded, $floor\n"
				. "  %bytes.owner = select i1 %small, i64 $minimum, i64 %rounded\n  %last = sub i64 %bytes.owner, 1\n";
			$tag = '%last';
			$retire = self::callback('desc', '%release', physical_operation::retire)
				. "  %live = extractvalue {ptr,i64,i64} %v, 1\n  call void %release.fn(ptr %desc, ptr %data, i64 %live)\n";
		} else {
			$type = $this->buffer_type($key);
			$element = $this->geometry(compact_buffer::child($key));
			$stride = $element->stride;
			$layout = $header->layout($stride, $element->alignment, $n);
			if ($layout['size'] !== compact_buffer::bytes($key)) throw new \LogicException('Buffer layout mismatch');
			$provider = compact_buffer::provider($key);
			$range = lowered_descriptor::range($provider);
			$lifetime = $this->element_ops($this->element_binding($range->slot));
			if ($range->role === descriptor_role::forward_buffer) {
				$this->physical_descriptor($range);
				$dispose = "$name.dispose";
				$callback = ', ptr %release';
				$disposals = <<<IR
define internal void $name.drop(ptr %p) {
  call void $dispose(ptr %p, ptr @element.$provider.retire)
  ret void
}
define internal void $name.discard(ptr %p) {
  call void $dispose(ptr %p, ptr @element.$provider.discard)
  ret void
}

IR;
				$release = '%release(ptr null, ';
			} else {
				$release = $lifetime ? $this->bound_call($lifetime, physical_operation::retire) : '';
			}
			$retire = $release === '' ? '' : "  %live = extractvalue {ptr,i64,i64} %v, 1\n  call void {$release}ptr %data, i64 %live)\n";
			$tag = $layout['tag'];
		}
		$count = $header->counter(false);
		$capacity = $header->counter(true);
		$wide = $header === sequence_header::wide;
		$word = $wide ? 'i64' : 'i32';
		$allocate = $this->external('allocate');
		$free = $this->external('release');
		$this->globals['memcpy'] = "declare void @llvm.memcpy.p0.p0.i64(ptr, ptr, i64, i1 immarg)\n";
		$init = $test = $inline = $publish = $reset = '';
		if ($n) {
			$addr = $geometry . "  %tag = getelementptr i8, ptr %p, i64 $tag\n";
			$init = $addr . "  store i8 -128, ptr %tag\n";
			$test = $addr . "  %flag = load i8, ptr %tag\n  %local = icmp slt i8 %flag, 0\n"
				. "  br i1 %local, label %inline, label %heap\ninline:\n";
			if ($n <= 127) {
				$inline = "  %masked = and i8 %flag, 127\n  %used = zext i8 %masked to i64\n";
				$publish = "  %byte = trunc i64 %len to i8\n  %marked = or i8 %byte, -128\n  store i8 %marked, ptr %tag\n";
			} else {
				$offset = $wide ? -8 : -4;
				$spare = "  %spare = getelementptr i8, ptr %tag, i64 $offset\n";
				$init .= $spare . "  store $word 0, ptr %spare, align 1\n";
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
define internal void $name.init({$ctx}ptr %p) {
  store $type zeroinitializer, ptr %p
{$init}  ret void
}
define internal {ptr,i64,i64} $name.view({$ctx}ptr %p) {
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
define internal void $name.publish({$ctx}ptr %p, i64 %len) {
  %value = $narrow
{$publish}  %s = getelementptr i8, ptr %p, i64 $count
  store $word %value, ptr %s
  ret void
}
{$disposals}define internal void $dispose({$ctx}ptr %p$callback) {
  %v = call {ptr,i64,i64} $name.view({$ctx}ptr %p)
  %data = extractvalue {ptr,i64,i64} %v, 0
{$retire}  %local = icmp eq ptr %data, %p
  %heap = select i1 %local, ptr null, ptr %data
  call $free(ptr %heap)
  call void $name.init({$ctx}ptr %p)
  ret void
}
define internal i1 $name.grow({$ctx}ptr %p, i64 %want) {
  %v = call {ptr,i64,i64} $name.view({$ctx}ptr %p)
  %cap = extractvalue {ptr,i64,i64} %v, 2
  %fits = icmp ule i64 %want, %cap
  br i1 %fits, label %done, label %spill
spill:
  %ok = call i1 $name.resize({$ctx}ptr %p, {ptr,i64,i64} %v, i64 %want)
  ret i1 %ok
done:
  ret i1 true
}
define internal i1 $name.resize({$ctx}ptr %p, {ptr,i64,i64} %v, i64 %want) {
{$load}  %bytes = mul nuw i64 %want, $stride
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
  call void $name.install({$ctx}ptr %p, ptr %data, ptr %block, i64 %want, i64 %size)
  ret i1 true
}
define internal void $name.install({$ctx}ptr %p, ptr %data, ptr %block, i64 %want, i64 %size) {
  %local = icmp eq ptr %data, %p
  %heap = select i1 %local, ptr null, ptr %data
  call $free(ptr %heap)
{$reset}  store ptr %block, ptr %p
  %k = getelementptr i8, ptr %p, i64 $capacity
  %limit = $limit
  store $word %limit, ptr %k
  call void $name.publish({$ctx}ptr %p, i64 %size)
  ret void
}

IR;
		return $name;
	}

	private function view(scalar_place $place, string $id, ?string $descriptor = null): string
	{
		$ops = $descriptor ? $this->buffer_ops(null, $place) : $this->buffer_ops($place->buffer ?? $this->text_key());
		$ctx = $descriptor ? "ptr $descriptor, " : '';
		return "  $id.v = call {ptr,i64,i64} $ops.view({$ctx}ptr %$place->name)\n"
			. "  $id.data = extractvalue {ptr,i64,i64} $id.v, 0\n  $id.size = extractvalue {ptr,i64,i64} $id.v, 1\n"
			. "  $id.cap = extractvalue {ptr,i64,i64} $id.v, 2\n";
	}

	/** The scratch place belongs to the function entry, including calls inside loops. */
	private function native_record_output(lowered_runtime_call $step, string $id): string
	{
		$plan = $step->abi;
		[$out, $stage] = $step->arguments;
		if ($out->kind !== 'record_out' || $stage->kind !== 'record_stage' || $out->value->type !== $stage->value->type
			|| $plan['output'] !== ['parameter'=>0, 'success'=>'zero'] || $plan['result'] !== 'i32'
			|| $step->operation !== $plan['symbol'] || ($step->result && $step->result->type !== 'i64')) {
			throw new \LogicException('Unsupported native record projection');
		}
		$host = $this->external('call', ['call'=>[$step->operation, 'i32', ['i32', 'ptr']]]);
		$selector = $plan['args'][0][1]['constant'];
		$type = '%' . $stage->value->type;
		$slot = self::operand($stage->value);
		$label = substr($id, 1);
		$failure = "$label.end";
		$capture = '';
		$value = "sext i32 $id.status to i64";
		if ($plan['service'] === 'datetime-clock' && $step->result) {
			$failure = "$label.failure";
			$capture = "$failure:\n" . $this->datetime_native_error('read', "$id.status", "$id.native")
				. "  $id.known = icmp sgt i64 $id.native, 0\n"
				. "  $id.reason = select i1 $id.known, i64 $id.native, i64 -1\n  br label %$label.end\n";
			$value = "phi i64 [0, %$label.commit], [$id.reason, %$failure]";
		}
		return "  store $type zeroinitializer, ptr $slot\n  $id.status = call $host(i32 $selector, ptr $slot)\n"
			. "  $id.ok = icmp eq i32 $id.status, 0\n  br i1 $id.ok, label %$label.commit, label %$failure\n"
			. "$label.commit:\n  $id.value = load $type, ptr $slot\n  store $type $id.value, ptr " . self::operand($out->value)
			. "\n  br label %$label.end\n$capture$label.end:\n"
			. ($step->result ? "  $id = $value\n  store i64 $id, ptr " . self::operand($step->result) . "\n" : '');
	}

	/** A synchronous writer can publish only the initialized prefix of the exclusive spare range. */
	private function native_byte_output(lowered_runtime_call $step, string $id): string
	{
		$plan = $step->abi;
		$argument = $step->arguments[0] ?? null;
		$owner = $argument?->value;
		if (count($step->arguments) !== 1 || $argument?->kind !== 'writable_bytes' || !$owner instanceof scalar_place
			|| !$owner->buffer || compact_buffer::child($owner->buffer) !== 'u8' || $owner->sparse
			|| $plan['output'] !== ['parameter'=>0, 'limit'=>'available'] || $plan['inputs'] !== ['WritableBytes']
			|| $plan['args'] !== [['ptr', 'output_data:0'], ['i64', 'output_limit:0']]
			|| ($step->result && $step->result->type !== 'i64') || $plan['result'] !== 'i64' || $step->operation !== $plan['symbol']
			|| $plan['release'] || $plan['read'] || $plan['record'] || $plan['write']) {
			throw new \LogicException('Unsupported native byte output projection');
		}
		$host = $this->external('call', ['call'=>[$step->operation, 'i64', ['ptr', 'i64']]]);
		$ops = $this->buffer_ops($owner->buffer);
		$label = substr($id, 1);
		return $this->view($owner, $id)
			. "  $id.room = sub nuw i64 $id.cap, $id.size\n  $id.tail = getelementptr i8, ptr $id.data, i64 $id.size\n"
			. "  $id.count = call $host(ptr $id.tail, i64 $id.room)\n  $id.ok = icmp sge i64 $id.count, 0\n"
			. "  br i1 $id.ok, label %$label.commit, label %$label.end\n$label.commit:\n"
			. "  $id.fits = icmp ule i64 $id.count, $id.room\n" . $this->checked("$id.fits", 'buffer_index_out_of_range')
			. "  $id.next = add nuw i64 $id.size, $id.count\n  call void $ops.publish(ptr %$owner->name, i64 $id.next)\n"
			. "  br label %$label.end\n$label.end:\n"
			. ($step->result ? "  store i64 $id.count, ptr " . self::operand($step->result) . "\n" : '');
	}

	/** Construction and selected addresses follow the checked access emitted by lowering. */
	private function sequence(lowered_sequence_op $step, string $id): string
	{
		$p = $step->container;
		if ($p->sparse && $step->action === sequence_action::initialize) {
			return "  store " . self::SPARSE . " zeroinitializer, ptr %$p->name\n";
		}
		$ops = $this->buffer_ops($p->buffer);
		$index = self::operand($step->index);
		$stride = ($this->geometry(compact_buffer::child($p->buffer)))->stride;
		return match ($step->action) {
			sequence_action::initialize => "  call void $ops.init(ptr %$p->name)\n",
			sequence_action::copy => "  call void $ops.init(ptr %$p->name)\n"
				. $this->transfer($step->item, "%$p->name", false, $id),
			sequence_action::select => $this->view($p, $id) . "  %{$step->item->name} = getelementptr [$stride x i8], ptr $id.data, i64 $index\n",
			default => throw new \RuntimeException("runtime_2 unsupported sequence {$step->action->name}"),
		};
	}

	/** Resolve target-specific text keys for ordinary sources and synthetic cursor or capture places. */
	private function transfer(scalar_place $source, string $dst, bool $move, string $id): string
	{
		$layout = $source->transfer_layout;
		$key = match ($layout) {
			physical_transfer_layout::text => $this->text_key(),
			physical_transfer_layout::builder => $this->builder_key(),
			physical_transfer_layout::parts => $this->parts_builder_key(),
			physical_transfer_layout::buffer, physical_transfer_layout::sparse => $source->buffer,
		};
		if ($key === null) throw new \RuntimeException("runtime_2 missing transfer layout for $source->type");
		$element = $layout->needs_element($move) ? $this->element_binding(compact_buffer::child($key)) : null;
		return $this->encode_transfer($source->transfer($key, $move, $element), '%' . $source->name, $dst, $id);
	}

	/** Preserve the bound publication order, including self-transfer and failed acquisition. */
	#[Migrated('M12')]
	#[Action('replace')]
	#[Consumes(Contract::PHYSICAL_DESTINATION)]
	#[Produces(Contract::LLVM_IR)]
	private function encode_transfer(physical_buffer_transfer $plan, string $src, string $dst, string $id): string
	{
		$key = $plan->key;
		$action = $plan->action;
		if ($action === physical_transfer_action::sparse_move || $action === physical_transfer_action::sparse_copy) {
			$this->sparse_storage();
			$ctx = $this->sparse_context($key);
			if ($action === physical_transfer_action::sparse_move) return "  call void @sparse.move({$ctx}ptr $dst, ptr $src)\n";
			return $this->sparse_status($id, "call i64 @sparse.copy({$ctx}ptr $dst, ptr $src)");
		}
		$ops = $this->buffer_ops($key);
		$label = substr($id, 1);
		$text = "  $id.same = icmp eq ptr $src, $dst\n  br i1 $id.same, label %$label.done, label %$label.transfer\n$label.transfer:\n";
		if ($action === physical_transfer_action::commit) {
			$commit = $this->owner_commit($key, $ops);
			$text .= "  call void $commit(ptr $dst, ptr $src)\n";
		} elseif ($action === physical_transfer_action::move) {
			$bytes = $plan->bytes;
			$text .= "  call void $ops.drop(ptr $dst)\n  call void @llvm.memcpy.p0.p0.i64(ptr $dst, ptr $src, i64 $bytes, i1 false)\n";
			$text .= $plan->parts ? $this->empty_parts_builder($src) : "  call void $ops.init(ptr $src)\n";
		} else {
			$copy = $this->owner_copy($key, $ops);
			$text .= "  $id.ok = call i1 $copy(ptr $dst, ptr $src)\n" . $this->guard("$id.ok", 'allocation_failed');
			if ($plan->parts) {
				$type = $this->parts_builder_type();
				$text .= "  $id.src.length = getelementptr $type, ptr $src, i32 0, i32 1\n"
					. "  $id.length = load i64, ptr $id.src.length\n"
					. "  $id.dst.length = getelementptr $type, ptr $dst, i32 0, i32 1\n"
					. "  store i64 $id.length, ptr $id.dst.length\n";
			}
		}
		return $text . "  br label %$label.done\n$label.done:\n";
	}

	/** Validate positions and lengths before computing any element address. */
	private function dense_range(lowered_buffer_range $step, string $id): string
	{
		$dst = $step->destination;
		$src = $step->source;
		if ($src->sparse || $dst->sparse || $src->buffer !== $dst->buffer
			|| $src->wide_header !== $dst->wide_header || $src->inline_slots !== $dst->inline_slots) {
			throw new \LogicException('Inconsistent range policies');
		}
		$d = $this->projection($dst, $step->layout);
		$ctx = $d ? "ptr $d, " : '';
		$ops = $this->buffer_ops($dst->buffer, $d ? $dst : null);
		$at = self::operand($step->at);
		$start = self::operand($step->start);
		$n = self::operand($step->count);
		$compare = $step->comparison !== null;
		$text = $this->view($dst, "$id.dst", $d) . $this->view($src, "$id.src", $d)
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
		$slot = $d ? null : compact_buffer::child($dst->buffer);
		$element = $slot ? $this->geometry($slot) : null;
		$binding = $slot ? $this->element_binding($slot) : null;
		$lifetime = $binding ? $this->element_ops($binding) : '@projected';
		if ($step->minimum !== null) {
			[$check, $max] = $this->maximum($dst, $id, $d);
			$text .= $check;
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
			$width = $element?->stride;
			$range = $this->managed_range($ops, $lifetime, $binding, $width);
			$want = $step->minimum === null ? "$id.end" : "$id.want";
			return $text . self::address("$id.from", "$id.src.data", $start, $d, $width ?? 0)
				. "  $id.ok = call i1 $range({$ctx}ptr %$dst->name, i64 $at, ptr $id.from, i64 $n, i64 $want)\n"
				. $this->guard("$id.ok", 'allocation_failed');
		}
		if ($step->minimum !== null) {
			$text .= "  $id.grown = call i1 $ops.grow(ptr %$dst->name, i64 $id.want)\n" . $this->guard("$id.grown", 'allocation_failed');
			// A borrowed peer may be the same owner. Reobserve both after promotion.
			$data = "$id.new";
			$text .= $this->view($dst, "$data.dst") . $this->view($src, "$data.src");
		}
		$width = $element->stride;
		$label = substr($id, 1);
		$text .= "  $id.empty = icmp eq i64 $n, 0\n  br i1 $id.empty, label %$label.zero, label %$label.work\n"
			. "$label.zero:\n  br label %$label.done\n$label.work:\n"
			. "  $id.to = getelementptr [$width x i8], ptr $data.dst.data, i64 $at\n  $id.from = getelementptr [$width x i8], ptr $data.src.data, i64 $start\n";
		if ($compare) {
			$cmp = $this->external('compare');
			return $text . "  $id.raw = call $cmp(ptr $id.to, ptr $id.from, i64 $n)\n  $id.cmp = sext i32 $id.raw to i64\n"
				. "  br label %$label.done\n$label.done:\n  %$step->comparison = phi i64 [0, %$label.zero], [$id.cmp, %$label.work]\n";
		}
		$this->globals['memmove'] = "declare void @llvm.memmove.p0.p0.i64(ptr, ptr, i64, i1 immarg)\n";
		return $text . "  $id.bytes = mul nuw i64 $n, $width\n  call void @llvm.memmove.p0.p0.i64(ptr $id.to, ptr $id.from, i64 $id.bytes, i1 false)\n"
			. "  $id.extend = icmp ugt i64 $id.end, $id.dst.size\n"
			. "  $id.next = select i1 $id.extend, i64 $id.end, i64 $id.dst.size\n"
			. "  call void $ops.publish(ptr %$dst->name, i64 $id.next)\n  br label %$label.done\n$label.done:\n";
	}

	/** Lowering proved that every iteration constructs one trivial element without invalidating the owner. */
	private function append_window(append_window $step): string
	{
		$id = '%window.' . $step->index->name;
		if (!$step->publish) return $this->view($step->owner, $id);
		$ops = $this->buffer_ops($step->owner->buffer);
		return "  $id.total = load i64, ptr %{$step->index->name}\n"
			. "  call void $ops.publish(ptr %{$step->owner->name}, i64 $id.total)\n";
	}

	private static function local_storage(scalar_place $place): string
	{
		$header = $place->wide_header ? sequence_header::wide : sequence_header::compact;
		return '[' . $header->shared_bound($place->inline_slots) . ' x i8]';
	}

	private function local_buffer(scalar_place $place, string $action): string
	{
		$d = $this->projection($place, $this->function->forwarded_storage[$place->name]);
		$ops = $this->buffer_ops(null, $place);
		return "  call void $ops.$action(ptr $d, ptr %$place->name)\n";
	}

	/** A header-only operation on a non-inline owner has no physical argument. */
	private function projection(scalar_place $place, ?string $name, bool $header_only = false): ?string
	{
		if ($place->buffer !== null) return null;
		if ($header_only && !$place->inline_slots) return 'null';
		if (!$name || !($projection = $this->function->signature->projections[$name]
			?? $this->function->lexical_projections[$name] ?? null)) {
			throw new \RuntimeException("runtime_2 missing physical buffer projection $name");
		}
		if ($projection->kind !== generic_projection::buffer && $projection->kind !== generic_projection::inline_buffer) {
			throw new \LogicException("Expected a physical buffer projection for $name");
		}
		return "%$name";
	}

	/** @return array{string,int|string} */
	private function maximum(scalar_place $p, string $id, ?string $projection): array
	{
		if (!$projection) {
			$element = $this->geometry(compact_buffer::child($p->buffer));
			return ['', sequence_header::owner($p->buffer)->layout($element->stride, $element->alignment)['maximum']];
		}
		if (!$p->wide_header) return ['', sequence_header::compact->layout(1, 1)['maximum']];
		return ["  $id.width = load i64, ptr $projection\n  $id.max = udiv i64 " . PHP_INT_MAX . ", $id.width\n", "$id.max"];
	}

	/** Compute addresses only after the ordered live or spare check. */
	private static function address(string $result, string $data, string $index, ?string $descriptor, int $stride /** uint32 */): string
	{
		if (!$descriptor) return "  $result = getelementptr [$stride x i8], ptr $data, i64 $index\n";
		return "  $result.width = load i64, ptr $descriptor\n  $result.offset = mul nuw i64 $index, $result.width\n"
			. "  $result = getelementptr i8, ptr $data, i64 $result.offset\n";
	}

	/**
	 * Consume the ordered capacity and live-slot checks chosen by ordinary lowering.
	 * Stage 3 M12 use identical ordered checks for ordinary and generic element access.
	 */
	#[Migrated('M12')]
	#[Action('collection_access')]
	#[Consumes(Contract::PHYSICAL_COLLECTION)]
	#[Produces(Contract::LLVM_IR)]
	private function leaf(collection_leaf $step, string $id): string
	{
		$layout = $step->buffer;
		$providers = $layout !== null ? $this->function->signature->projections : null;
		$reference = $providers[$layout] ?? null;
		if ($step->delivery !== null) {
			$range = $reference ?? ($layout !== null ? $this->function->lexical_projections[$layout] ?? null : null);
			$delivery = $providers[$step->delivery] ?? $this->function->lexical_projections[$step->delivery] ?? null;
			if (!$range || !$delivery?->matches($range->slot, generic_projection::transfer)
				|| ($step->op !== 'append' && $step->op !== 'replace')) {
				throw new \LogicException('Inconsistent buffer delivery projection');
			}
		}
		if ($reference && $reference->kind === generic_projection::inline_buffer) {
			$codec = $this->function->signature->companions[$layout]
				?? throw new \LogicException("Missing inline buffer codec for $layout");
			if ($step->op === 'read_inline_buffer') return $this->read_projected_inline_buffer($step, $id, $layout, $codec);
			if ($step->op === 'append' || $step->op === 'replace') {
				$label = substr($id, 1);
				$projection = "%$layout";
				$compact = "$id.compact";
				$ops = $this->buffer_ops(null, $step->receiver);
				return "  $id.compact.text = icmp ne ptr %$codec, null\n"
					. "  br i1 $id.compact.text, label %$label.encode, label %$label.direct\n$label.encode:\n"
					. $this->compact_text_buffer_access($step, $compact, $this->view($step->receiver, $compact, $projection),
						$ops, $projection, 0, self::operand($step->index), "%$codec")
					. "  br label %$label.end\n$label.direct:\n"
					. $this->ordinary_buffer_leaf($step, "$id.direct")
					. "  br label %$label.end\n$label.end:\n";
			}
		}
		return $this->ordinary_buffer_leaf($step, $id);
	}

	/** Move the prepared private parameter while leaving its moved-from shell live. */
	private function buffer_delivery(lowered_descriptor $projection): string
	{
		if ($projection->role !== descriptor_role::buffer) throw new \LogicException('Unqualified transfer descriptor');
		$slot = $projection->slot;
		$name = "@buffer.delivery.$slot";
		if (isset($this->globals[$name])) return $name;
		$reset = $this->buffer_delivery_reset($slot, '%src');
		if ($reset === null || $reset === '') throw new \LogicException("Missing transfer reset $slot");
		$layout = $this->physical_descriptor($projection);
		$width = $this->geometry($slot)->stride;
		$this->compound_ops();
		$move = "@buffer.deliver.$slot";
		// Older LLVM 2 callers passed the ordinary, positive-stride descriptor.
		// A zero stride marks a private delivery entry without repurposing that descriptor.
		$this->globals[$name] = <<<IR
$name = private constant {i64,ptr} {i64 0, ptr $move}
define internal void $move(ptr %dst, ptr %src, i1 %replace) {
entry:
  %same = icmp eq ptr %dst, %src
  br i1 %same, label %done, label %select
select:
  br i1 %replace, label %release, label %move
release:
  call void @compound.release_members(ptr $layout, ptr %dst, i1 false)
  br label %move
move:
  call void @llvm.memcpy.p0.p0.i64(ptr %dst, ptr %src, i64 $width, i1 false)
{$reset}  br label %done
done:
  ret void
}

IR;
		return $name;
	}

	/** Keep scalar fields and reset only transferred owners with known empty representations. */
	private function buffer_delivery_reset(string $slot, string $source): ?string
	{
		$reset = $this->resets[$slot] ?? throw new \LogicException("Unplanned buffer reset $slot");
		if ($reset === physical_buffer_reset::unavailable) return null;
		if ($reset === physical_buffer_reset::unchanged) return '';
		if ($reset === physical_buffer_reset::text) return '  call void ' . $this->text_ops() . ".init(ptr $source)\n";
		if ($reset === physical_buffer_reset::handle) return "  store ptr null, ptr $source\n";
		$record = $this->element_binding($slot)->record ?? throw new \LogicException('Expected a product reset');
		$type = $this->record_type($record);
		$text = '';
		foreach ($record->physical_fields() as $field => [$kind, , $guard]) {
			if ($guard || $record->sparse_field($field)) throw new \LogicException('Inconsistent buffer member reset');
			$index = $record->indices[$field];
			$member = "$source.$index";
			$key = $record->buffer_slot($field);
			$reset = $key === null ? $this->buffer_delivery_reset($kind, $member)
				: '  call void ' . $this->buffer_ops($key) . ".init(ptr $member)\n";
			if ($reset === null) return null;
			if ($reset !== '') $text .= "  $member = getelementptr $type, ptr $source, i32 0, i32 $index\n" . $reset;
		}
		return $text;
	}

	/** Emit operations against the buffer owner’s ordinary element layout. */
	private function ordinary_buffer_leaf(collection_leaf $step, string $id): string
	{
		$p = $step->receiver;
		$d = $this->projection($p, $step->buffer, $step->omit_descriptor);
		$ctx = $d ? "ptr $d, " : '';
		$stride = $d ? 0 : ($this->geometry(compact_buffer::child($p->buffer)))->stride;
		$bits = $stride * 8;
		if ($step->window) {
			$data = '%window.' . $step->window->name . '.data';
			return "  $id.index = load i64, ptr %{$step->window->name}\n"
				. "  $id.addr = getelementptr [$stride x i8], ptr $data, i64 $id.index\n"
				. "  $id.item = load i$bits, ptr %{$step->input->name}\n  store i$bits $id.item, ptr $id.addr\n";
		}
		$ops = $this->buffer_ops($p->buffer, $d ? $p : null);
		$v = $this->view($p, $id, $d);
		$i = self::operand($step->index);
		$binding = $d ? null : $this->element_binding(compact_buffer::child($p->buffer));
		$lifetime = $binding ? $this->element_ops($binding) : null;
		switch ($step->op) {
			case 'group_masks':
				return $v . $this->group_masks($step, substr($id, 1), $i);
			case 'weak_alive':
				$this->weak_ownership();
				return $v . "  $id.valid = icmp ult i64 $i, $id.size\n"
					. $this->checked("$id.valid", 'buffer_index_out_of_range')
					. self::address("$id.slot", "$id.data", $i, $d, $stride)
					. "  $id.owner = load ptr, ptr $id.slot\n  $id.live = call i1 @observe.weak(ptr $id.owner)\n"
					. "  $id.word = zext i1 $id.live to i64\n  store i64 $id.word, ptr %{$step->output->name}\n";
			case 'slot':
				return $v . self::address('%' . $step->slot->name, "$id.data", $i, $d, $stride);
			case 'buffer_capacity':
				[$check, $max] = $this->maximum($p, $id, $d);
				return $check . "  $id.ok = icmp ule i64 $i, $max\n" . $this->checked($id . '.ok', 'buffer_capacity_out_of_range');
			case 'compact':
				$compact = $this->compact_owner($ops, $p->inline_slots, $ctx !== '', $stride);
				return "  $id.ok = call i1 $compact({$ctx}ptr %$p->name, i64 $i)\n" . $this->guard("$id.ok", 'allocation_failed');
			case 'erase':
				$v .= "  $id.valid = icmp ult i64 $i, $id.size\n" . $this->checked("$id.valid", 'buffer_index_out_of_range')
					. self::address("$id.to", "$id.data", $i, $d, $stride);
				if ($d) $v .= $this->retire(new lowered_descriptor(descriptor_role::parameter, $step->buffer), substr($id, 1) . '.to', $id);
				elseif ($lifetime) $v .= "  call void {$this->bound_call($lifetime, physical_operation::retire)}ptr $id.to, i64 1)\n";
				$width = $d ? "$id.to.width" : $stride;
				$this->globals['memmove'] = "declare void @llvm.memmove.p0.p0.i64(ptr, ptr, i64, i1 immarg)\n";
				return $v . "  $id.next = sub nuw i64 $id.size, 1\n  $id.tail = sub nuw i64 $id.next, $i\n"
					. "  $id.bytes = mul nuw i64 $id.tail, $width\n  $id.from = getelementptr i8, ptr $id.to, i64 $width\n"
					. "  call void @llvm.memmove.p0.p0.i64(ptr $id.to, ptr $id.from, i64 $id.bytes, i1 false)\n"
					. "  call void $ops.publish({$ctx}ptr %$p->name, i64 $id.next)\n";
			case 'append_compact_text':
			case 'replace_compact_text':
			case 'read_compact_text':
				return $this->compact_text_buffer_access($step, $id, $v, $ops, $d, $stride, $i);
			case 'construct_repeated':
				$repeat = $this->repeat_suffix($ops, $binding, $lifetime, $stride);
				return $v . "  $id.room = sub nuw i64 $id.cap, $id.size\n  $id.valid = icmp ule i64 $i, $id.room\n"
					. $this->checked("$id.valid", 'buffer_full') . self::address("$id.start", "$id.data", "$id.size", $d, $stride)
					. "  $id.ok = call i1 $repeat({$ctx}ptr $id.start, i64 $i, ptr %{$step->input->name})\n"
					. $this->guard("$id.ok", 'allocation_failed') . "  $id.end = add nuw i64 $id.size, $i\n"
					. "  call void $ops.publish({$ctx}ptr %$p->name, i64 $id.end)\n";
			case 'reserve':
				return "  $id.ok = call i1 $ops.grow({$ctx}ptr %$p->name, i64 $i)\n" . $this->guard("$id.ok", 'allocation_failed');
			case 'count':
			case 'capacity':
				$value = $step->op === 'count' ? "$id.size" : "$id.cap";
				return $v . "  store i64 $value, ptr %{$step->output->name}\n";
			case 'buffer_spare':
				return $v . "  $id.ok = icmp ult i64 $id.size, $id.cap\n" . $this->checked("$id.ok", 'buffer_full');
			case 'buffer_map':
			case 'buffer_list':
			case 'buffer_index':
				$failure = match ($step->op) {
					'buffer_map' => 'hash_missing_key',
					'buffer_list' => 'sequence_index_out_of_range',
					default => 'buffer_index_out_of_range',
				};
				return $v . "  $id.ok = icmp ult i64 $i, $id.size\n" . $this->checked("$id.ok", $failure);
			case 'append':
			case 'replace':
				$after = '';
				if ($step->op === 'append') {
					$i = "$id.size";
					if ($p->inline_slots) $v .= "  $id.ok = icmp ult i64 $i, $id.cap\n" . $this->checked("$id.ok", 'buffer_full');
					$after = "  $id.next = add nuw i64 $i, 1\n  call void $ops.publish({$ctx}ptr %$p->name, i64 $id.next)\n";
				}
				$v .= self::address("$id.addr", "$id.data", $i, $d, $stride);
				if ($lifetime || $d) {
					$op = $step->op === 'append' ? physical_operation::acquire : physical_operation::replace;
					if ($d) $v .= self::callback($step->buffer, $id, $op);
					$call = $d ? "$id.fn(ptr $d, " : $this->bound_call($lifetime, $op);
					$count = $step->op === 'append' ? ', i64 1' : '';
					$copy = "  $id.copied = call i1 {$call}ptr $id.addr, ptr %{$step->input->name}$count)\n"
						. $this->guard("$id.copied", 'allocation_failed');
					if ($step->delivery === null) return $v . $copy . $after;
					$label = substr($id, 1);
					$replace = $step->op === 'replace' ? 'true' : 'false';
					$deliver = '%' . $step->delivery;
					return $v . "  $id.has.delivery = icmp ne ptr $deliver, null\n"
						. "  br i1 $id.has.delivery, label %$label.check, label %$label.copy\n$label.check:\n"
						. "  $id.delivery.stride = load i64, ptr $deliver\n  $id.move = icmp eq i64 $id.delivery.stride, 0\n"
						. "  br i1 $id.move, label %$label.deliver, label %$label.copy\n$label.deliver:\n"
						. "  $id.delivery.slot = getelementptr {i64,ptr}, ptr $deliver, i32 0, i32 1\n"
						. "  $id.delivery.fn = load ptr, ptr $id.delivery.slot\n"
						. "  call void $id.delivery.fn(ptr $id.addr, ptr %{$step->input->name}, i1 $replace)\n"
						. "  br label %$label.publish\n$label.copy:\n" . $copy
						. "  br label %$label.publish\n$label.publish:\n" . $after;
				}
				return $v . "  $id.item = load i$bits, ptr %{$step->input->name}\n  store i$bits $id.item, ptr $id.addr\n" . $after;
			case 'truncate':
			case 'clear':
				if ($step->op === 'clear') $i = '0';
				else $v .= "  $id.ok = icmp ule i64 $i, $id.size\n" . $this->checked("$id.ok", 'buffer_truncate_out_of_range');
				if ($lifetime || $d) {
					if ($d) $v .= self::callback($step->buffer, $id, physical_operation::retire);
					$drop = $d ? "$id.fn(ptr $d, " : $this->bound_call($lifetime, physical_operation::retire);
					$v .= self::address("$id.tail", "$id.data", $i, $d, $stride)
						. "  $id.removed = sub nuw i64 $id.size, $i\n  call void {$drop}ptr $id.tail, i64 $id.removed)\n";
				}
				return $v . "  call void $ops.publish({$ctx}ptr %$p->name, i64 $i)\n";
			case 'reset':
				return "  call void $ops.drop({$ctx}ptr %$p->name)\n";
		}
		throw new \RuntimeException("runtime_2 unsupported dense operation $step->op");
	}

	/** A concrete compact buffer projection binds verified value conversions. */
	private function compact_text_codec(): string
	{
		$name = '@inline.buffer.text.codec';
		if (isset($this->globals[$name])) return $name;
		$service = Runtime_Requirements::COMPACT_INLINE_TEXT;
		if (!$this->requirements->provides($service)) throw new \RuntimeException("Unavailable runtime service: $service");
		$this->requirements->need($service);
		$this->globals[$name] = "$name = private constant {ptr,ptr} {ptr $name.pack, ptr $name.unpack}\n";
		$nullable = $this->nullable_ops('nullable_string');
		$payload = $this->buffer_ops($this->text_key());
		$this->ownership();
		$fail = static fn(string $status): string => "  ret i64 $status\n";
		$pack = $this->text_call('compact_buffer_text_pack', ['%staged', '%value'], fail: $fail);
		$unpack = $this->text_call('compact_buffer_text_unpack', ['%out', '%slot'], fail: $fail);
		$this->globals["$name.methods"] = <<<IR
define internal i64 $name.pack(ptr %slot, ptr %value, i1 %replace) {
entry:
  %staged = alloca ptr, align 8
  store ptr null, ptr %staged
  %present = call i1 $nullable.present(ptr %value)
  br i1 %present, label %encode, label %commit
encode:
$pack  br label %commit
commit:
  %incoming = load ptr, ptr %staged
  br i1 %replace, label %update, label %fresh
update:
  %prior = load ptr, ptr %slot
  store ptr %incoming, ptr %slot
  call void @release(ptr %prior)
  ret i64 0
fresh:
  store ptr %incoming, ptr %slot
  ret i64 0
}
define internal i64 $name.unpack(ptr %out, ptr %slot) {
entry:
  %cell = load ptr, ptr %slot
  %present = icmp ne ptr %cell, null
  br i1 %present, label %decode, label %absent
decode:
  call void $payload.init(ptr %out)
$unpack  ret i64 0
absent:
  call void $nullable.init(ptr %out)
  ret i64 0
}

IR;
		return $name;
	}

	/** Translate at the value boundary. Range operations already own shared slots. */
	private function compact_text_buffer_access(collection_leaf $step, string $id, string $view, string $ops,
		?string $descriptor, int $stride, string $index, ?string $codec = null): string
	{
		$context = $descriptor ? "ptr $descriptor, " : '';
		if ($step->op === 'read_compact_text') {
			$temporary = self::operand($step->slot);
			$output = self::operand($step->output);
			$nullable = $this->nullable_ops('nullable_string');
			$unpack = $this->compact_text_codec() . '.unpack';
			return $view . self::address("$id.slot", "$id.data", $index, $descriptor, $stride)
				. $this->sparse_status("$id.state", "call i64 $unpack(ptr $temporary, ptr $id.slot)")
				. "  call void $nullable.move(ptr $output, ptr $temporary)\n";
		}
		$append = $step->op === 'append_compact_text' || $step->op === 'append';
		$position = $append ? "$id.size" : $index;
		$length = $append ? "$id.cap" : "$id.size";
		$input = self::operand($step->input);
		$replace = $append ? 'false' : 'true';
		$load = $codec === null ? '' : "  $id.pack = load ptr, ptr $codec\n";
		$pack = $codec === null ? $this->compact_text_codec() . '.pack' : "$id.pack";
		return $view . "  $id.valid = icmp ult i64 $position, $length\n"
			. $this->checked("$id.valid", $append ? 'buffer_full' : 'buffer_index_out_of_range')
			. self::address("$id.slot", "$id.data", $position, $descriptor, $stride) . $load
			. $this->sparse_status("$id.state", "call i64 $pack(ptr $id.slot, ptr $input, i1 $replace)")
			. ($append ? "  $id.next = add nuw i64 $id.size, 1\n  call void $ops.publish({$context}ptr %{$step->receiver->name}, i64 $id.next)\n" : '');
	}

	/** A shared caller can bind either a direct element or a compact text slot. */
	private function read_projected_inline_buffer(collection_leaf $step, string $id, string $layout, string $codec): string
	{
		$label = substr($id, 1);
		$index = self::operand($step->index);
		$output = self::operand($step->output);
		$staged = $this->function->scratch_frame?->staged($step->output->name) ?? false;
		$scratch = $staged ? $this->scratch_storage() : null;
		$failure = self::diagnostic('allocation_failed');
		$text = $this->view($step->receiver, $id, "%$layout")
			. "  $id.valid = icmp ult i64 $index, $id.size\n"
			. $this->checked("$id.valid", 'buffer_index_out_of_range')
			. self::address("$id.slot", "$id.data", $index, "%$layout", 0);
		if ($scratch !== null) $text .= $this->acquire_scratch($output, $scratch);
		return $text . "  $id.compact.text = icmp ne ptr %$codec, null\n"
			. "  br i1 $id.compact.text, label %$label.decode, label %$label.direct\n$label.decode:\n"
			. "  $id.decode.field = getelementptr {ptr,ptr}, ptr %$codec, i32 0, i32 1\n"
			. "  $id.unpack = load ptr, ptr $id.decode.field\n"
			. "  $id.decoded = call i64 $id.unpack(ptr $output, ptr $id.slot)\n"
			. "  br label %$label.checked\n$label.direct:\n"
			. self::callback($step->stride, "$id.direct", physical_operation::acquire)
			. "  $id.copied = call i1 $id.direct.fn(ptr %{$step->stride}, ptr $output, ptr $id.slot, i64 1)\n"
			. "  $id.copy.state = select i1 $id.copied, i64 0, i64 $failure\n"
			. "  br label %$label.checked\n$label.checked:\n"
			. "  $id.state = phi i64 [$id.decoded, %$label.decode], [$id.copy.state, %$label.direct]\n"
			. "  $id.ok = icmp eq i64 $id.state, 0\n  br i1 $id.ok, label %$label.done, label %$label.fail\n$label.fail:\n"
			. ($scratch !== null ? "  call void $scratch.release(ptr $output, i1 $output.stack)\n" : '')
			. $this->propagate("$id.state") . "$label.done:\n";
	}
}
