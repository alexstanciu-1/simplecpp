<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Select the native vector storage descriptor once per concrete element type. */
trait Cpp_Sequences
{
	private function sequence_instruction(lowered_sequence_op $s): string
	{
		$this->uses_sequences = true;
		if ($s->action === sequence_action::replace) {
			return "    {$s->container->name} = static_cast<scpp_ir::sequence&&>({$s->item->name});\n";
		}
		if ($s->element === 'shared') {
			$slot = $s->container->name;
			$item = $s->item?->name;
			$index = $this->value($s->index);
			return match ($s->action) {
				sequence_action::initialize => "    scpp_ir::sequence $slot(scpp_ir::shared_elements);\n",
				sequence_action::copy => "    scpp_ir::sequence $slot($item);\n",
				sequence_action::append => "    $slot.append_copy(&$item);\n",
				sequence_action::select => "    auto& $item = scpp_ir::owner_slot($slot, $index);\n",
				sequence_action::set => "    scpp_ir::set_owner($slot, $index, $item);\n",
			};
		}
		$type = match ($s->element) {
			'sequence' => 'scpp_ir::sequence', 'vector' => 'scpp::vector_int64', default => $s->element,
		};
		$nested = $type !== $s->element;
		$slot = $s->container->name;
		$item = $s->item?->name;
		$index = $this->value($s->index);
		$drop = $s->drop === null ? 'nullptr' : "cleanup_$type::drop";
		$layout = "scpp::detail::vector_element_layout<$type>";
		if ($s->action === sequence_action::initialize && $s->drop !== null) {
			$layout = 'elements_' . $type;
			$this->sequence_layouts[$type] = "inline constexpr scpp_ir::sequence_layout $layout{sizeof($type), alignof($type), nullptr, nullptr, "
				. "+[](unsigned char* data, size_t count) noexcept { while (count) $drop(data + --count * sizeof($type)); }, nullptr};\n";
		}
		return match ($s->action) {
			sequence_action::initialize => "    scpp_ir::sequence $slot($layout);\n",
			sequence_action::copy => "    scpp_ir::sequence $slot($item);\n",
			sequence_action::select => "    auto& $item = *reinterpret_cast<$type*>($slot.slot($index, sizeof($type)));\n",
			sequence_action::append => $nested ? "    scpp_ir::append_sequence($slot, $item);\n" : "    scpp_ir::append_record($slot, &$item, $drop);\n",
			sequence_action::set => $nested ? "    scpp_ir::set_sequence($slot, $index, $item);\n" : "    scpp_ir::set_record($slot, $index, &$item, sizeof($type), $drop);\n",
		};
	}
}
