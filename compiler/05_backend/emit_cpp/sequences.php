<?php

declare(strict_types=1);
namespace scpp\compiler;

/** Select the native vector storage descriptor once per concrete element type. */
trait Cpp_Sequences
{
	/** Emit the selected operation using the sequence element's storage contract. */
	private function sequence_instruction(lowered_sequence_op|lowered_sequence_assignment $s): string
	{
		$this->uses_sequences = true;
		if (in_array($s->element, ['hash_vector', 'hash_callable'], true)) $this->uses_application_hashes = true;
		if ($s instanceof lowered_sequence_assignment) {
			$source = $s->source->name;
			$value = match ($s->mode) {
				sequence_assignment::copy => "scpp_ir::sequence($source)",
				sequence_assignment::move => "static_cast<scpp_ir::sequence&&>($source)",
			};
			return "    {$s->destination->name} = $value;\n";
		}
		if ($s->action === sequence_action::reserve) return "    scpp_ir::reserve_records({$s->container->name}, {$this->value($s->index)}, sizeof(" . self::result_type($s->element) . "));\n";
		if ($s->action === sequence_action::clear) return "    {$s->container->name}.clear();\n";
		if ($s->action === sequence_action::compact || $s->action === sequence_action::resize) {
			$fill = $s->action === sequence_action::resize ? '&' . $s->item->name . ', ' : '';
			return "    scpp_ir::{$s->action->value}_sequence({$s->container->name}, {$this->value($s->index)}, $fill" . 'sizeof(' . self::result_type($s->element) . "));\n";
		}
		if ($s->element === 'shared') {
			$slot = $s->container->name;
			$item = $s->item?->name;
			$index = $this->value($s->index);
			return match ($s->action) {
				sequence_action::initialize => "    scpp_ir::sequence $slot(scpp_ir::shared_elements);\n",
				sequence_action::copy => "    scpp_ir::sequence $slot($item);\n",
				sequence_action::append => "    $slot.append_copy(&$item);\n",
				sequence_action::select => "    auto& $item = scpp_ir::sequence_slot<scpp_ir::sequence_owner>($slot, $index);\n",
				sequence_action::set => "    scpp_ir::set_owner($slot, $index, $item);\n",
			};
		}
		$type = match ($s->element) {
			'hash_vector' => 'scpp_ir::vector_hash', 'hash_string' => 'scpp::hash_int64_string', 'sequence' => 'scpp_ir::sequence', 'vector' => 'scpp::vector_int64', default => self::result_type($s->element),
		};
		$typed_value = $type !== $s->element || $s->managed_element;
		$slot = $s->container->name;
		$item = $s->item?->name;
		$index = $this->value($s->index);
		$drop = $s->drop === null ? 'nullptr' : "cleanup_$type::drop";
		$element = $type;
		$projection = '';
		$argument = $item;
		$fields = $this->layouts[$type]->fields ?? [];
		if ($s->managed_element && in_array('shared', $fields, true)) {
			$members = array_map(static fn(string $field) => "&$type::" . self::field_name($field), array_keys($fields));
			$element = "scpp_ir::owned_record_element<$type, " . implode(', ', $members) . '>';
			$projection = '.value';
			$argument = "$element($item)";
		}
		$layout = "scpp::detail::vector_element_layout<$element>";
		if ($s->action === sequence_action::initialize && $s->drop !== null) {
			$layout = 'elements_' . $type;
			$this->sequence_layouts[$type] = "inline constexpr scpp_ir::sequence_layout $layout{sizeof($type), alignof($type), nullptr, nullptr, "
				. "+[](unsigned char* data, size_t count) noexcept { while (count) $drop(data + --count * sizeof($type)); }, nullptr};\n";
		}
		return match ($s->action) {
			sequence_action::initialize => "    scpp_ir::sequence $slot($layout);\n",
			sequence_action::copy => "    scpp_ir::sequence $slot($item);\n",
			sequence_action::select => $item === null ? "    (void)scpp_ir::sequence_slot<$element>($slot, $index);\n"
				: "    auto& $item = scpp_ir::sequence_slot<$element>($slot, $index)$projection;\n",
			sequence_action::append => $typed_value ? "    scpp_ir::append_sequence($slot, $argument);\n" : "    scpp_ir::append_record($slot, &$item, $drop);\n",
			sequence_action::set => $typed_value ? "    scpp_ir::set_sequence($slot, $index, $argument);\n" : "    scpp_ir::set_record($slot, $index, &$item, sizeof($type), $drop);\n",
		};
	}
}
