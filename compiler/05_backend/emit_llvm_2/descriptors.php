<?php

declare(strict_types=1);
namespace scpp\compiler;

/**
 * Private physical projections for the ordinary structured renderer.
 * Stage 3 M03 render bound operations through the same ABI as ordinary providers.
 */
#[Stage(Stage::LLVM_2)]
#[Subject(Subject::OPERATIONS)]
#[Responsibilities(Responsibility::LLVM_TYPES, Responsibility::LLVM_INSTRUCTIONS, Responsibility::ABI)]
#[MigrationPending('M03')]
trait Llvm2_Descriptors
{
	/** @var list<int> Physical strides of the admitted Integer domains. */
	private const array INTEGER_STRIDES = [1, 2, 4, 8];

	/** @var array<string,true> Capture-free entries referenced by a shared callback frame. */
	private array $shared_callback_targets = [];
	private string $callback_places = '';

	private function identity(scalar_signature $s): string
	{
		return $s->shared ? $s->shared->tagged_link_name() : $s->name;
	}

	/**
	 * @param list<int|string|scalar_place>|null $arguments
	 * Stage 3 M04 converge shared and ordinary parameter emission on the physical signature.
	 */
	#[Action('shared_signature')]
	#[Consumes(Contract::PHYSICAL_SIGNATURE)]
	#[Produces(Contract::LLVM_IR)]
	#[MigrationPending('M04')]
	private function shared_signature(scalar_signature $s, ?array $arguments, string $out): string
	{
		$plan = $s->shared;
		$args = [];
		$projections = $plan->projections();
		$providers = array_keys($projections);
		if ($arguments === null) {
			foreach ($providers as $id) $args[] = "ptr %$id";
			foreach ($plan->inputs as $i => $_) $args[] = "ptr %p$i";
		} else {
			if (count($providers) !== count($s->bindings) || count($arguments) !== count($plan->inputs)) {
				throw new \LogicException("Inconsistent shared signature $s->name");
			}
			foreach ($s->bindings as $i => $binding) {
				[$slot, $kind] = $projections[$providers[$i]]->tuple();
				if ($binding === null) {
					$args[] = 'ptr null';
					continue;
				}
				if ($kind === generic_projection::delivery) {
					$args[] = 'ptr ' . $this->bound_delivery($binding, $s->projected_binding($slot));
					continue;
				}
				if ($binding->role === descriptor_role::parameter) {
					$args[] = "ptr %$binding->name";
					continue;
				}
				if ($kind === generic_projection::transfer) {
					$args[] = 'ptr ' . $this->buffer_delivery($binding);
					continue;
				}
				$limit = $plan->record?->limits[$slot] ?? null;
				if ($limit && $kind === generic_projection::element
					&& !$this->geometry($binding->slot)->geometry->fits_shared_storage($limit)) {
					throw new \RuntimeException("runtime_2 unsupported scratch $binding->name");
				}
				$args[] = 'ptr ' . $this->physical_descriptor($binding, $plan->descriptor_limit());
			}
			foreach ($arguments as $place) $args[] = 'ptr ' . $this->argument_operand($place);
		}
		if ($plan->ordinary_result !== null) {
			$layout = $this->result_layout($s);
			if ($layout->indirect) {
				if ($s->record_result && $arguments === null) $out = 'result';
				if ($out === '') throw new \LogicException('Missing indirect shared result');
				array_unshift($args, "ptr %$out");
			}
			return $layout->type() . ' @fn_' . $this->identity($s) . '(' . implode(', ', $args) . ')';
		}
		$args[] = $out === '' ? 'ptr null' : "ptr %$out";
		return 'i64 @fn_' . $this->identity($s) . '(' . implode(', ', $args) . ')';
	}

	/** Borrow a synchronous target through the established pair of code and adapter pointers.
	 * @param list<int|string|scalar_place> $arguments
	 */
	private function bind_shared_callbacks(scalar_signature $call, array &$arguments, string $label): string
	{
		$text = '';
		foreach ($call->adapters as $index => $kind) {
			$argument = $arguments[$index];
			if (!$argument instanceof scalar_place || !in_array($argument->type, ['function', 'callback'], true)) {
				throw new \LogicException('Unqualified shared callback target');
			}
			$target = self::operand($argument);
			if ($argument->type === 'function') {
				$entry = $this->function->signatures[$argument->name];
				$this->imports[$this->identity($entry)] = $entry;
				$this->shared_callback_targets[$entry->name] = true;
				$target = $this->function_address($entry);
			}
			$frame = "$label.callback.$index";
			$this->callback_places .= "  %$frame = alloca {ptr,ptr}, align 8\n";
			$adapter = $this->shared_callback_adapter($kind);
			$text .= "  store ptr $target, ptr %$frame\n  %$frame.slot = getelementptr {ptr,ptr}, ptr %$frame, i32 0, i32 1\n"
				. "  store ptr $adapter, ptr %$frame.slot\n";
			$arguments[$index] = $frame;
		}
		return $text;
	}

	/** Adapt the prepared input width and commit the ordinary result only after its tag succeeds. */
	private function shared_callback_adapter(string $kind): string
	{
		$name = "@physical.callback.$kind";
		if (isset($this->globals[$name])) return $name;
		$load = match ($kind) {
			'address', 'address_flag' => '',
			'u8', 'u8_flag' => "  %byte = load i8, ptr %input\n  %word = zext i8 %byte to i64\n",
			'i64', 'i64_flag' => "  %word = load i64, ptr %input\n",
			default => throw new \LogicException("Unqualified shared callback adapter $kind"),
		};
		$operand = $load === '' ? 'ptr %input' : 'i64 %word';
		$layout = Llvm2_Return::direct(false);
		$store = str_ends_with($kind, '_flag') ? "  %flag = trunc i64 %value to i8\n  store i8 %flag, ptr %out\n"
			: "  store i64 %value, ptr %out\n";
		$this->globals[$name] = "define internal i64 $name(ptr %target, ptr %input, ptr %out) {\nentry:\n"
			. $load . "  %result = call {$layout->type()} %target($operand)\n" . $layout->check('%result')
			. "  br i1 %result.failed, label %failed, label %success\nfailed:\n  ret i64 %result.state\nsuccess:\n"
			. $layout->read('%result', 'value') . $store . "  ret i64 0\n}\n";
		return $name;
	}

	/** Route a failed callback through the current shared body's precomputed cleanup edge. */
	private function invoke_shared_callback(lowered_callback_invoke $step, string $id): string
	{
		$frame = $step->callback->name;
		$input = $step->input->name;
		$output = $step->output->name;
		$label = substr($id, 1);
		return "  $id.target = load ptr, ptr %$frame\n  $id.slot = getelementptr {ptr,ptr}, ptr %$frame, i32 0, i32 1\n"
			. "  $id.adapter = load ptr, ptr $id.slot\n"
			. "  $id = call i64 $id.adapter(ptr $id.target, ptr %$input, ptr %$output)\n"
			. "  $id.failed = icmp ne i64 $id, 0\n  br i1 $id.failed, label %$label.fail, label %$label.ok\n$label.fail:\n"
			. $this->propagate($id) . "$label.ok:\n";
	}

	/** Private delivery entries pair a checked callback with the ordinary descriptor argument. */
	private function bound_delivery(lowered_descriptor $input, lowered_descriptor $descriptor): string
	{
		if ($input->role === descriptor_role::parameter) {
			$providers = $this->function->signature->shared?->record?->providers;
			$projection = $providers[$input->name] ?? null;
			if ($projection?->kind === generic_projection::delivery
				&& ($providers[$descriptor->name] ?? null)?->matches($projection->slot, generic_projection::element)) return "%$input->name";
			if ($projection?->kind !== generic_projection::element || $input->name !== $descriptor->name) throw new \LogicException('Inconsistent forwarded delivery');
			return $this->delivery_adapter(false);
		}
		$required = $input->role === descriptor_role::required;
		if ($descriptor->role !== descriptor_role::element || $input->slot !== $descriptor->slot
			|| (!$required && $input->role !== descriptor_role::element)) {
			throw new \LogicException('Inconsistent projected delivery');
		}
		return $this->delivery_adapter($required);
	}

	/** Translate checked field delivery to the existing tagged exit without changing range callbacks. */
	private function delivery_adapter(bool $required): string
	{
		$this->descriptor_types();
		$copy = '@delivery.copy';
		$failure = self::diagnostic('allocation_failed');
		$this->globals[$copy] ??= <<<IR
define internal i64 $copy(ptr %descriptor, ptr %out, ptr %source) {
  %entry = getelementptr %physical, ptr %descriptor, i32 0, i32 2
  %acquire = load ptr, ptr %entry
  %ok = call i1 %acquire(ptr %descriptor, ptr %out, ptr %source, i64 1)
  %state = select i1 %ok, i64 0, i64 $failure
  ret i64 %state
}

IR;
		if (!$required) return $copy;
		$check = '@delivery.required';
		$failure = self::diagnostic('ownership_empty_access');
		$this->globals[$check] ??= <<<IR
define internal i64 $check(ptr %descriptor, ptr %out, ptr %source) {
  %owner = load ptr, ptr %source
  %live = icmp ne ptr %owner, null
  br i1 %live, label %copy, label %absent
copy:
  %state = call i64 $copy(ptr %descriptor, ptr %out, ptr %source)
  ret i64 %state
absent:
  ret i64 $failure
}

IR;
		return $check;
	}

	/** A map destroys published values in insertion order, with the ordinary per-slot lifetime. */
	private function forward_descriptor(physical_element_binding $element, lowered_slot_layout $layout): string
	{
		$slot = $element->slot;
		$name = "@physical.forward_$slot";
		if (isset($this->globals[$name])) return $name;
		$record = $element->record;
		$stem = "@element.forward_$slot";
		$this->descriptor_types();
		if ($element->kind === physical_element_kind::nullable && $element->private_discard) {
			$this->requirements->need(Runtime_Requirements::NULLABLE_HASH_RANGE_DISCARD);
			$life = $this->element_ops($element);
			$retire = $this->bound_call($life, physical_operation::retire);
			$discard = "call void $life.discard(ptr null, ptr %base, i64 %count)";
		} elseif ($record?->range_source !== null && isset($this->function->destructors[$slot])
			&& $this->supports_authored_forward_fields($record)) {
			$this->requirements->need(Runtime_Requirements::AUTHORED_HASH_RANGE);
			$ordinary = $this->physical_descriptor(new lowered_descriptor(descriptor_role::element, $slot));
			$retire = $this->bound_call($ordinary, physical_operation::retire);
			$discard = "call void @compound.discard(ptr $ordinary, ptr %base, i64 %count)";
			$life = $stem;
			$this->authored_forward_operations($stem, $ordinary);
		} else {
			throw new \RuntimeException("runtime_2 unsupported forward range $slot");
		}
		$this->globals[$stem] = <<<IR
define internal void $stem.retire(ptr %ctx, ptr %base, i64 %count) {
entry:
  br label %test
test:
  %i = phi i64 [0, %entry], [%next, %drop]
  %end = icmp eq i64 %i, %count
  br i1 %end, label %done, label %drop
drop:
  %row = getelementptr [$layout->stride x i8], ptr %base, i64 %i
  call void {$retire}ptr %row, i64 1)
  %next = add nuw i64 %i, 1
  br label %test
done:
  ret void
}
define internal void $stem.discard(ptr %ctx, ptr %base, i64 %count) {
  $discard
  ret void
}
define internal void $stem.discard_one(ptr %row) {
  call void $stem.discard(ptr null, ptr %row, i64 1)
  ret void
}

IR;
		// The zero-member descriptor carries the existing private discard companion.
		$this->globals["$name.companion"] = "$name.companion = private constant {ptr} {ptr $stem.discard_one}\n";
		$this->globals[$name] = "$name = private constant %physical {i64 $layout->stride, i64 $layout->alignment, ptr $life.acquire, ptr $stem.retire, ptr $life.replace, i1 false, ptr $name.companion, i64 0}\n";
		return $name;
	}

	/** Check each product once, including back edges through erased owners. @param array<string,true> $seen */
	private function supports_authored_forward_fields(lowered_layout $record, array &$seen = []): bool
	{
		if (isset($seen[$record->name])) return true;
		$seen[$record->name] = true;
		foreach ($record->physical_fields() as $field => [$child, $mode, $guard]) {
			if ($mode !== lowered_layout::DIRECT_FIELD) {
				// Only erased dense owners can use the compound rollback loop.
				$owner = $record->buffer_slot($field);
				if ($mode === lowered_layout::SPARSE_FIELD || !$owner || !compact_buffer::erased_owner($owner)
					|| lowered_descriptor::forward_slot($child) !== null) return false;
			}
			$binding = $this->element_binding($child);
			if (!$this->supports_slot($child)) return false;
			if ($binding->trivial || $binding->kind === physical_element_kind::text
				|| $binding->kind === physical_element_kind::strong || $binding->kind === physical_element_kind::weak
				|| ($binding->kind === physical_element_kind::nullable && !$binding->record)) continue;
			$member = $binding->record;
			if ($binding->kind !== physical_element_kind::compound || !$member?->composed_range || $guard
				|| ($member->range_source !== null && !isset($this->function->destructors[$child]))
				|| !$this->supports_authored_forward_fields($member, $seen)) return false;
		}
		return true;
	}

	/** Failed acquisition owns only fields. Replacement keeps the destination live until commit. */
	private function authored_forward_operations(string $stem, string $ordinary): void
	{
		$this->globals["$stem.acquire"] = <<<IR
define internal i1 $stem.acquire(ptr %ctx, ptr %dst, ptr %src, i64 %count) {
  %ok = call i1 @compound.acquire(ptr $ordinary, ptr %dst, ptr %src, i64 %count)
  ret i1 %ok
}
define internal i1 $stem.replace(ptr %ctx, ptr %dst, ptr %src) {
  %ok = call i1 @compound.replace(ptr $ordinary, ptr %dst, ptr %src)
  ret i1 %ok
}

IR;
	}

	/**
	 * The descriptor and its child operations are independent of the enclosing buffer policy.
	 * Stage 3 M03 share concrete and forwarded operation layouts.
	 */
	#[Action('physical_descriptor')]
	#[Consumes(Contract::PHYSICAL_OPERATION)]
	#[Produces(Contract::LLVM_IR)]
	private function physical_descriptor(lowered_descriptor $binding, ?int $scratch = null): string
	{
		$id = $binding->name;
		$role = $binding->role;
		$slot = $binding->slot;
		if ($member = $binding->member) {
			$name = "@physical.$id";
			$this->globals[$name] = "$name = private constant {i64, i1} {i64 $member->offset, i1 " . (int)$member->normalized . "}\n";
			return $name;
		}
		if ($role === descriptor_role::inline_codec && $slot === 'text') return $this->compact_text_codec();
		if ($this->trusted_sparse && $role === descriptor_role::key_equal && $slot === 'word') {
			return $this->key_operation(new lowered_descriptor(descriptor_role::equality, $slot));
		}
		if ($role === descriptor_role::presence) {
			$name = "@physical.$id";
			$body = match ($slot) {
				'always' => 'ret i64 1',
				'word' => "%tag = load i64, ptr %p, align 1\n  ret i64 %tag",
				'text' => "%live = call i1 " . $this->nullable_ops('nullable_string') . ".present(ptr %p)\n  %word = zext i1 %live to i64\n  ret i64 %word",
			};
			$this->globals[$name] = "define internal i64 $name(ptr %p) nounwind {\n  $body\n}\n";
			return $name;
		}
		if ($role === descriptor_role::key_hash) return $this->key_operation($binding);
		if ($role === descriptor_role::equality) return $this->value_equality($binding);
		if ($role === descriptor_role::initialize && isset($this->records[$slot])) {
			foreach ($this->records[$slot]->physical_fields() as [, $mode, $extent]) {
				if ($mode !== 32 || $extent) throw new \RuntimeException("Unsupported compact owner $slot");
			}
			// Prepared owner offsets account for the entire compact record in the local frame.
			$scratch = null;
		} elseif (!in_array($role, [descriptor_role::element, descriptor_role::buffer, descriptor_role::forward_buffer], true)) {
			throw new \RuntimeException("runtime_2 unsupported physical projection $id");
		}
		if (!$this->supports_slot($slot)) throw new \RuntimeException("runtime_2 unsupported physical projection $id");
		$layout = $this->geometry($slot);
		if ($scratch !== null && $layout->stride > $scratch) throw new \RuntimeException("runtime_2 unsupported scratch $id");
		$element = $this->element_binding($slot);
		if ($role === descriptor_role::forward_buffer) return $this->forward_descriptor($element, $layout);
		if ($element->kind === physical_element_kind::tagged) return $this->tagged_composite($element->record, $layout);
		if ($element->composed()) return $this->composite($element, $layout);
		$this->requirements->need($element->service);
		$width = $layout->stride;
		$limit = $element->owner === null ? Generic_Capabilities::SLOT_BYTES : Generic_Capabilities::FRAME_BYTES;
		// A record descriptor carries its full stride. Each caller already checks its private scratch budget.
		if (!$layout->geometry->fits_shared_storage($element->record ? null : $limit)) throw new \RuntimeException("runtime_2 unsupported scratch $id");
		$life = $this->element_ops($element);
		$integer = $element->integer;
		if ($integer && (!$layout instanceof lowered_element_layout || !in_array($width, self::INTEGER_STRIDES, true))) {
			throw new \LogicException("Invalid Runtime 2 integer descriptor $id");
		}
		// Bounds distinguish exact integer domains. Trivial callbacks still share code by width.
		$name = $integer ? "@physical.integer.$width.$layout->alignment.$layout->low.$layout->high"
			: ($life ? "@physical.$slot" : "@physical.trivial.$width.$layout->alignment");
		if (isset($this->globals[$name])) return $name;
		if (!$life) {
			$life = "@trivial.$width";
			$this->globals['memmove'] = "declare void @llvm.memmove.p0.p0.i64(ptr, ptr, i64, i1 immarg)\n";
			$this->globals[$life] ??= <<<IR
define internal void $life.retire(ptr %context, ptr %base, i64 %count) {
  ret void
}
define internal i1 $life.acquire(ptr %context, ptr %dst, ptr %src, i64 %count) {
  %bytes = mul nuw i64 %count, $width
  call void @llvm.memmove.p0.p0.i64(ptr %dst, ptr %src, i64 %bytes, i1 false)
  ret i1 true
}
define internal i1 $life.replace(ptr %context, ptr %dst, ptr %src) {
  %ok = call i1 $life.acquire(ptr %context, ptr %dst, ptr %src, i64 1)
  ret i1 %ok
}

IR;
		}
		$trivial = $element->trivial ? 'true' : 'false';
		// Leaf callbacks distinguish private rollback from ordinary retirement without changing the descriptor prefix.
		$companion = 'null';
		if ($element->private_discard) {
			$companion = "$name.companion";
			$callback = "$life.discard_one";
			$this->globals[$callback] = <<<IR
define internal void $callback(ptr %row) {
  call void $life.discard(ptr null, ptr %row, i64 1)
  ret void
}

IR;
			$this->globals[$companion] = "$companion = private constant {ptr} {ptr $callback}\n";
		}
		$prefix = "%physical {i64 $width, i64 $layout->alignment, ptr $life.acquire, ptr $life.retire, ptr $life.replace, i1 $trivial, ptr $companion, i64 0}";
		$value = $integer ? "{%physical, i64, i64} { $prefix, i64 $layout->low, i64 $layout->high }" : $prefix;
		$this->globals[$name] = "$name = private constant $value\n";
		return $name;
	}

	/** Use only the admitted widths for a load or store. The descriptor was checked at binding. */
	private static function integer_width_switch(string $descriptor, string $id, string $label): string
	{
		$text = "  $id.width = load i64, ptr $descriptor\n  switch i64 $id.width, label %$label.invalid [";
		foreach (self::INTEGER_STRIDES as $bytes) $text .= " i64 $bytes, label %$label.i" . ($bytes * 8);
		return $text . " ]\n$label.invalid:\n  unreachable\n";
	}

	/** Equal-width slots borrow the source. A wider retained slot receives the extended value. */
	private function slot_input(lowered_slot_input $step, string $id): string
	{
		$this->globals['generic.slot.widen'] ??= "define internal void @generic.slot.widen(ptr %word, ptr %source, ptr %value) alwaysinline nounwind {\n"
			. self::widen_element('%word', '%source', '%value', '%slot')
			. "  ret void\n}\n";
		$source = '%' . $step->source->name;
		$word = '%' . $step->word->name;
		$label = substr($id, 1);
		return "  $id.to = load i64, ptr %$step->slot\n  $id.from = load i64, ptr %$step->value\n"
			. "  $id.same = icmp eq i64 $id.to, $id.from\n  br i1 $id.same, label %$label.ready, label %$label.convert\n"
			. "$label.convert:\n  call void @generic.slot.widen(ptr $word, ptr $source, ptr %$step->value)\n"
			. "  br label %$label.ready\n$label.ready:\n  %{$step->address->name} = select i1 $id.same, ptr $source, ptr $word\n";
	}

	/** Read exactly the prepared physical width before extending the logical Integer value. */
	private static function widen_element(string $to, string $from, string $descriptor, string $id): string
	{
		$label = substr($id, 1);
		$text = "  $id.low.ptr = getelementptr {%physical, i64, i64}, ptr $descriptor, i32 0, i32 1\n"
			. "  $id.low = load i64, ptr $id.low.ptr\n  $id.signed = icmp slt i64 $id.low, 0\n"
			. self::integer_width_switch($descriptor, $id, $label);
		foreach (self::INTEGER_STRIDES as $bytes) {
			$type = 'i' . ($bytes * 8);
			$part = "$id.$type";
			$value = "$part.raw";
			$text .= "$label.$type:\n  $value = load $type, ptr $from, align 1\n";
			if ($bytes !== 8) {
				$text .= "  $part.sign = sext $type $value to i64\n  $part.zero = zext $type $value to i64\n"
					. "  $part.word = select i1 $id.signed, i64 $part.sign, i64 $part.zero\n";
				$value = "$part.word";
			}
			$text .= "  store i64 $value, ptr $to\n  br label %$label.done\n";
		}
		return $text . "$label.done:\n";
	}

	/** Validate the logical bounds before writing the caller's physical destination. */
	private function checked_element(lowered_element $step, string $id): string
	{
		$descriptor = "%$step->descriptor";
		$storage = '%' . ($step->storage ?? $step->descriptor);
		$word = "$id.word";
		$this->requirements->need('checked-word');
		$text = "  $word = load i64, ptr %{$step->from->name}\n"
			. "  $id.low.ptr = getelementptr {%physical, i64, i64}, ptr $descriptor, i32 0, i32 1\n"
			. "  $id.high.ptr = getelementptr {%physical, i64, i64}, ptr $descriptor, i32 0, i32 2\n"
			. "  $id.low = load i64, ptr $id.low.ptr\n  $id.high = load i64, ptr $id.high.ptr\n"
			. "  $id.above = icmp sge i64 $word, $id.low\n  $id.below = icmp sle i64 $word, $id.high\n"
			. "  $id.valid = and i1 $id.above, $id.below\n"
			. $this->guard("$id.valid", 'integer_cast_out_of_range');
		return $text . self::store_element_word("%{$step->to->name}", $word, $storage, $id);
	}

	/** Store an accepted word in the exact physical width selected by its descriptor. */
	private static function store_element_word(string $to, string $word, string $descriptor, string $id): string
	{
		$label = substr($id, 1);
		$text = self::integer_width_switch($descriptor, $id, $label);
		foreach (self::INTEGER_STRIDES as $bytes) {
			$type = 'i' . ($bytes * 8);
			$text .= "$label.$type:\n";
			$value = $word;
			if ($bytes !== 8) {
				$value = "$id.$type.value";
				$text .= "  $value = trunc i64 $word to $type\n";
			}
			$text .= "  store $type $value, ptr $to, align 1\n  br label %$label.done\n";
		}
		return $text . "$label.done:\n";
	}

	/** Load only the operation requested at this use. */
	private static function callback(string $descriptor, string $id, physical_operation $op): string
	{
		$index = match ($op) {
			physical_operation::acquire => 2,
			physical_operation::retire => 3,
			physical_operation::replace => 4,
		};
		return "  $id.field = getelementptr %physical, ptr %$descriptor, i32 0, i32 $index\n  $id.fn = load ptr, ptr $id.field\n";
	}

	/** Concrete retirement uses the bound lifetime. A projection loads its callback from the caller. */
	private function retire(lowered_descriptor $binding, string $name, string $id): string
	{
		if ($binding->role === descriptor_role::element) {
			$life = $this->element_ops($this->element_binding($binding->slot));
			return $life ? "  call void {$this->bound_call($life, physical_operation::retire)}ptr %$name, i64 1)\n" : '';
		}
		$descriptor = $binding->name;
		return self::callback($descriptor, $id, physical_operation::retire) . "  call void $id.fn(ptr %$descriptor, ptr %$name, i64 1)\n";
	}

	/** A forwarded acquisition owns physical resources without publishing another source value. */
	private function release_element_scratch(lowered_cleanup_local $action, lowered_descriptor $binding, string $id): string
	{
		$range = $action->destructor->private_range;
		$ordinary = $this->retire($binding, $action->name, $id);
		if ($range === null) return $ordinary;
		if ($action->activate_result) {
			$companion = lowered_descriptor::range($range);
			if ($companion->role === descriptor_role::forward_buffer) {
				$this->physical_descriptor($companion);
				return "  call void @element.$range.discard_one(ptr %$action->name)\n";
			}
			$element = $this->element_binding($companion->slot);
			return $element->private_discard
				? "  call void {$this->element_ops($element)}.discard(ptr null, ptr %$action->name, i64 1)\n" : $ordinary;
		}
		$label = substr($id, 1);
		return <<<IR
  $id.count.ptr = getelementptr %physical, ptr %$range, i32 0, i32 7
  $id.count = load i64, ptr $id.count.ptr
  $id.empty = icmp eq i64 $id.count, 0
  br i1 $id.empty, label %$label.private, label %$label.retire
$label.private:
  $id.table = getelementptr %physical, ptr %$range, i32 0, i32 6
  $id.companion = load ptr, ptr $id.table
  $id.has = icmp ne ptr $id.companion, null
  br i1 $id.has, label %$label.discard, label %$label.retire
$label.discard:
  $id.discard.fn = load ptr, ptr $id.companion
  call void $id.discard.fn(ptr %$action->name)
  br label %$label.done
$label.retire:
{$ordinary}  br label %$label.done
$label.done:

IR;
	}

	/** A disjoint, fully acquired temporary changes owners once without another fallible copy. */
	private function commit_element(scalar_place $target, scalar_place $source, lowered_descriptor $binding, string $id): string
	{
		$to = self::operand($target);
		$from = self::operand($source);
		$provider = "%$binding->name";
		if ($binding->role === descriptor_role::element) {
			$provider = $this->physical_descriptor($binding);
			$slot = $binding->slot;
			// A projected flag occupies one byte in scratch and a normalized word in a record.
			if ($target->type === 'i64' && ($width = self::narrow($slot)) !== null) {
				$extend = $slot[0] === 'i' ? 'sext' : 'zext';
				return "  $id.raw = load $width, ptr $from\n  $id.value = $extend $width $id.raw to i64\n"
					. "  store i64 $id.value, ptr $to\n";
			}
		}
		$exchange = $this->exchange_element();
		return "  $id.width = load i64, ptr $provider\n"
			. "  call void $exchange(ptr $to, ptr $from, i64 $id.width)\n"
			. $this->retire($binding, $source->name, $id);
	}

	/** Fresh acquisition and assignment have different rollback obligations. */
	private function element(lowered_element $step, string $id): string
	{
		$to = '%' . $step->to->name;
		$from = '%' . $step->from->name;
		$d = $step->descriptor;
		// Prepared trivial snapshots have no lifetime callbacks.
		if ($step->action === element_action::bytes) {
			$this->globals['memmove'] = "declare void @llvm.memmove.p0.p0.i64(ptr, ptr, i64, i1 immarg)\n";
			return "  $id.width = load i64, ptr %$d\n"
				. "  call void @llvm.memmove.p0.p0.i64(ptr $to, ptr $from, i64 $id.width, i1 false)\n";
		}
		if ($step->action === element_action::word) {
			return "  $id.word = load i64, ptr $from, align 1\n  store i64 $id.word, ptr $to\n";
		}
		if ($step->action === element_action::flag) {
			return "  $id.byte = load i8, ptr $from\n  $id.flag = zext i8 $id.byte to i64\n  store i64 $id.flag, ptr $to\n";
		}
		if ($step->action === element_action::widen) return self::widen_element($to, $from, "%$d", $id);
		if ($step->action === element_action::truncate) {
			$word = "$id.word";
			return "  $word = load i64, ptr $from\n" . self::store_element_word($to, $word, "%$d", $id);
		}
		if ($step->action === element_action::checked) return $this->checked_element($step, $id);
		$binding = $step->provider;
		$op = $step->binding->operation;
		if ($op === physical_operation::commit) return $this->commit_element($step->to, $step->from, $binding, $id);
		$providers = $this->function->signature->shared?->record?->providers;
		if (($providers[$d]->kind ?? null) === generic_projection::delivery) {
			$element = physical_projection::name_in($providers, $providers[$d]->slot, generic_projection::element);
			if ($op !== physical_operation::acquire || isset($this->function->staged_storage[$step->to->name])
				|| $element === null) throw new \LogicException('Unqualified projected delivery');
			return $this->sparse_status($id, "call i64 %$d(ptr %$element, ptr $to, ptr $from)");
		}
		$count = $op === physical_operation::acquire ? ', i64 1' : '';
		if ($binding->role === descriptor_role::element) {
			$descriptor = $this->physical_descriptor($binding);
			$call = $this->bound_call($descriptor, $op);
			return "  $id.ok = call i1 {$call}ptr $to, ptr $from$count)\n" . $this->guard("$id.ok", 'allocation_failed');
		}
		$before = $after = '';
		if ($op === physical_operation::acquire && isset($this->function->staged_storage[$step->to->name])) {
			$stage = $this->scratch_storage();
			$before = $this->acquire_scratch($to, $stage);
			$after = "  $id.failed = select i1 $id.ok, ptr null, ptr $to\n"
				. "  call void $stage.release(ptr $id.failed, i1 $to.stack)\n";
		}
		$call = $before . self::callback($d, $id, $op) . "  $id.ok = call i1 $id.fn(ptr %$d, ptr $to, ptr $from$count)\n"
			. $after . $this->guard("$id.ok", 'allocation_failed');
		if ($step->member === null) return $call;
		$label = substr($id, 1);
		return "  $id.mode = getelementptr {i64, i1}, ptr %$step->member, i32 0, i32 1\n"
			. "  $id.normalized = load i1, ptr $id.mode\n"
			. "  br i1 $id.normalized, label %$label.word, label %$label.assign\n$label.word:\n"
			. self::widen_element($to, $from, "%$d", "$id.extend")
			. "  br label %$label.done\n$label.assign:\n" . $call . "  br label %$label.done\n$label.done:\n";
	}
}
