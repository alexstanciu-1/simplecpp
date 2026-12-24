<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Select the native vector storage descriptor once per concrete element type. */
trait Cpp_Sequences
{
	/** Shared arguments arrive erased. Only the prepared writable receiver permits mutation. */
	private function buffer_range(lowered_buffer_range $step): string
	{
		$layout = $step->layout;
		$type = $layout === null ? 'scpp::detail::vector_storage' : ($step->destination->wide_header ? 'scpp_ir::wide_buffer_header' : 'scpp_ir::buffer_header');
		$dst = $step->destination;
		$src = $step->source;
		$access = $step->comparison === null ? "*static_cast<$type*>(const_cast<void*>($dst->name))"
			: "*static_cast<const $type*>($dst->name)";
		$to = $dst->type === 'sequence' ? $dst->name : $access;
		$from = $src->type === 'sequence' ? $src->name : "*static_cast<const $type*>($src->name)";
		if ($n = $dst->inline_slots) {
			$count = $dst->wide_header ? 'uint64_t' : 'uint32_t';
			$l = str_starts_with($layout, 'buffer_') ? self::buffer_layout(substr($layout, 7)) : "*$layout";
			$d = $dst->type === 'sequence' ? "&$dst->name" : $dst->name;
			$s = $src->type === 'sequence' ? "&$src->name" : $src->name;
			$ref = "scpp_ir::inline_access<$count>($l,$d,$n)";
			$at = $this->value($step->at);
			$tail = $this->value($step->start) . ', ' . $this->value($step->count);
			if ($step->comparison !== null) {
				$peer = "scpp_ir::inline_access<$count>($l,$s,$n)";
				return "    [[maybe_unused]] const int64_t $step->comparison = scpp_ir::buffer_compare_range($ref.view(),$at,$peer.view(),$tail);\n";
			}
			if ($step->minimum !== null) $tail .= ', ' . $this->value($step->minimum) . ', true';
			return "    $ref.transfer($at,$s,$tail);\n";
		}
		$args = "$to, " . $this->value($step->at) . ", $from, " . $this->value($step->start) . ', ' . $this->value($step->count);
		if ($step->comparison !== null) {
			return "    [[maybe_unused]] const int64_t $step->comparison = scpp_ir::buffer_compare_range($args);\n";
		}
		if ($step->minimum !== null) $args .= ', ' . $this->value($step->minimum) . ', true';
		if ($layout === null) return "    scpp::detail::buffer_range_access::copy_from($args);\n";
		$l = str_starts_with($layout, 'buffer_') ? self::buffer_layout(substr($layout, 7)) : "*$layout";
		return "    scpp_ir::buffer_copy_from($l, $args);\n";
	}

	/** A raw handle needs retain/release even when the pointer itself is trivially copyable. */
	public static function buffer_type(string $slot): string
	{
		if (str_starts_with($slot, 'compact_')) return self::owner_type(substr($slot, 8));
		return lowered_element_layout::owner_slot($slot)
			? "scpp_ir::sequence_owner, scpp_ir::{$slot}_elements" : Scalar_Cpp::result_type($slot);
	}

	/** Select the static range policy without changing the owner header. */
	public static function owner_type(string $slot): string
	{
		if (str_starts_with($slot, 'sparse_')) return 'sparse::Bound<' . self::buffer_type(compact_buffer::child($slot)) . '>';
		if (str_starts_with($slot, 'forward_')) return 'scpp_ir::forward_buffer_owner<' . self::buffer_type(compact_buffer::child($slot)) . '>';
		if ($n = compact_buffer::extent($slot)) {
			$count = compact_buffer::wide($slot) ? 'uint64_t' : 'uint32_t';
			$size = compact_buffer::bytes($slot);
			return "scpp_ir::inline_owner<$count,$n,$size," . self::buffer_type(compact_buffer::child($slot)) . '>';
		}
		return (compact_buffer::wide($slot) ? 'scpp_ir::wide_buffer_owner<' : 'scpp_ir::buffer_owner<') . self::buffer_type(compact_buffer::child($slot)) . '>';
	}

	public static function buffer_layout(string $slot): string
	{
		return self::owner_type($slot) . '::layout';
	}

	/** Use the same concrete element type for embedded fields, locals and checked selections. */
	private function sequence_record_type(string $type): string
	{
		return ($this->layouts[$type] ?? null)?->owner_element_type() ?? $type;
	}

	/** Emit the selected operation using the sequence element's storage contract. */
	private function sequence_instruction(lowered_sequence_op|lowered_sequence_assignment $s): string
	{
		$this->uses_sequences = true;
		$native = vector_storage_kind::tryFrom($s->element)?->slot_header() ?? lowered_layout::NATIVE_POINTER_FIELDS[$s->element] ?? null;
		if ($native !== null) $this->module_headers[$native] = "#include <$native>\n";
		if (in_array($s->element, lowered_layout::APPLICATION_HASH_MEMBERS, true)) $this->uses_application_hashes = true;
		if ($s instanceof lowered_sequence_assignment && $s->destination->buffer !== null) {
			$src = $s->source->name;
			if ($s->mode === sequence_assignment::move) {
				// Value parameters can themselves be C++ references. Strip that reference before moving.
				$this->module_headers['utility'] = "#include <utility>\n";
				$src = "std::move($src)";
			}
			return "    {$s->destination->name} = $src;\n";
		}
		if ($s instanceof lowered_sequence_op && $s->container->buffer !== null) {
			$slot = $s->container->name;
			$kind = $s->container->buffer;
			$type = self::owner_type($kind);
			$kind = compact_buffer::child($kind);
			$value = lowered_element_layout::owner_slot($kind) ? 'scpp_ir::sequence_owner' : self::buffer_type($kind);
			$item = $s->item?->name;
			$index = $this->value($s->index);
			$data = $s->container->inline_slots ? "$slot.ref().view().data" : "$slot.data";
			$op = match ($s->action) {
				sequence_action::initialize => "$type $slot",
				sequence_action::copy => "$type $slot($item)",
				sequence_action::select => "[[maybe_unused]] auto& $item = reinterpret_cast<$value*>($data)[$index]",
				sequence_action::clear => $s->container->inline_slots ? "$slot.ref().truncate(0)" : "scpp_ir::buffer_shrink($slot.layout, $slot, 0)",
			};
			return "    $op;\n";
		}
		if ($s instanceof lowered_sequence_assignment) {
			$source = $s->source->name;
			$value = match ($s->mode) {
				sequence_assignment::copy => "scpp_ir::sequence($source)",
				sequence_assignment::move => "static_cast<scpp_ir::sequence&&>($source)",
			};
			return "    {$s->destination->name} = $value;\n";
		}
		if ($s->action === sequence_action::select && vector_storage_kind::tryFrom($s->container->type)?->native_slot()) {
			$binding = $s->item === null ? '(void)' : "[[maybe_unused]] auto& {$s->item->name} = ";
			return "    $binding{$s->container->name}.checked_slot({$this->value($s->index)});\n";
		}
		if ($s->action === sequence_action::reserve) return "    {$s->container->name}.checked_reserve({$this->value($s->index)});\n";
		if ($s->action === sequence_action::clear) return "    {$s->container->name}.clear();\n";
		if (($this->layouts[$s->element] ?? null)?->stored_value !== null
			&& in_array($s->action, [sequence_action::initialize, sequence_action::append, sequence_action::set], true)) {
			$type = $s->element;
			$policy = "scpp_ir::stored_value<$type, destroy_stored_$type>";
			$slot = $s->container->name;
			if ($s->action === sequence_action::initialize) return "    scpp_ir::sequence $slot($policy::layout);\n";
			$item = $s->item->name;
			$index = $this->value($s->index);
			return $s->action === sequence_action::append ? "    $policy::append($slot, $item);\n"
				: "    $policy::set($slot, $index, $item);\n";
		}
		if ($s->action === sequence_action::resize && ($owner = ($this->layouts[$s->element] ?? null)?->owner_element_type()) !== null)
			return "    { $owner fill({$s->item->name}); {$s->container->name}.checked_resize({$this->value($s->index)}, &fill); }\n";
		if ($s->action === sequence_action::resize)
			return "    {$s->container->name}.checked_resize({$this->value($s->index)}, &{$s->item->name});\n";
		if ($s->action === sequence_action::compact)
			return "    scpp_ir::compact_sequence({$s->container->name}, {$this->value($s->index)}, sizeof(" . self::result_type($s->element) . "));\n";
		if ($s->element === 'shared' || $s->element === 'weak') {
			$set = $s->element === 'weak' ? 'set_owner<true>' : 'set_owner';
			$slot = $s->container->name;
			$item = $s->item?->name;
			$index = $this->value($s->index);
			return match ($s->action) {
				sequence_action::initialize => "    scpp_ir::sequence $slot(scpp_ir::{$s->element}_elements);\n",
				sequence_action::copy => "    scpp_ir::sequence $slot($item);\n",
				sequence_action::append => "    $slot.append_copy(&$item);\n",
				sequence_action::select => "    auto& $item = scpp_ir::sequence_slot<scpp_ir::sequence_owner>($slot, $index);\n",
				sequence_action::set => "    scpp_ir::$set($slot, $index, $item);\n",
			};
		}
		$type = match ($s->element) {
			'hash_vector' => 'scpp_ir::vector_hash', 'hash_string' => 'scpp::hash_int64_string', 'sequence' => 'scpp_ir::sequence', 'vector' => 'scpp::vector_int64', default => self::result_type($s->element),
		};
		$optional = ($this->layouts[$s->element] ?? null)?->optional_payload !== null;
		if ($optional) $this->uses_stored_optional = true;
		$typed_value = $type !== $s->element || $s->managed_element || $s->element === 'nullable_string' || $native !== null;
		$slot = $s->container->name;
		$item = $s->item?->name;
		$index = $this->value($s->index);
		$drop = $s->drop === null ? 'nullptr' : "cleanup_$type::drop";
		$element = $optional ? 'stored_' . $type : ($s->managed_element ? $this->sequence_record_type($type) : $type);
		$projection = $element === $type ? '' : '.value';
		$argument = $optional ? "$element::take($item)" : ($element === $type ? $item : "$element($item)");
		$layout = "scpp::detail::vector_element_layout<$element>";
		if ($s->action === sequence_action::initialize && $s->drop !== null) {
			$layout = 'elements_' . $type;
			$this->sequence_layouts[$type] = "inline constexpr scpp_ir::sequence_layout $layout{sizeof($type), alignof($type), nullptr, nullptr, "
				. "+[](const scpp_ir::sequence_layout*, unsigned char* data, size_t count) noexcept { while (count) $drop(data + --count * sizeof($type)); }, nullptr};\n";
		}
		return match ($s->action) {
			sequence_action::initialize => "    scpp_ir::sequence $slot($layout);\n",
			sequence_action::copy => "    scpp_ir::sequence $slot($item);\n",
			sequence_action::select => $item === null ? "    (void)scpp_ir::sequence_slot<$element>($slot, $index);\n"
				: "    [[maybe_unused]] auto& $item = scpp_ir::sequence_slot<$element>($slot, $index)$projection;\n",
			sequence_action::append => $typed_value ? "    scpp_ir::append_sequence($slot, $argument);\n" : "    scpp_ir::append_record($slot, &$item, $drop);\n",
			sequence_action::set => $typed_value ? "    scpp_ir::set_sequence($slot, $index, $argument);\n" : "    scpp_ir::set_record($slot, $index, &$item, sizeof($type), $drop);\n",
		};
	}
}
