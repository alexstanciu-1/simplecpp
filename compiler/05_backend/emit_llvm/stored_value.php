<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/native_record_layout.php';

/** Bridge the lowered record layout to the shared native lifetime policy. */
final class Llvm_Stored_Value
{
	/** @param array<string,lowered_layout> $layouts */
	public function __construct(public private(set) lowered_layout $layout, private array $layouts, private ?lowered_destructor $optional_drop = null)
	{
	}

	/** Retain each native definition once even when several adapters embed the same child.
	 * @param array<string,string> $headers
	 */
	public function declarations(array &$headers): void
	{
		foreach (Llvm_Native_Record_Layout::rows([$this->layout->name], $this->layouts) as $name => $row)
			$headers["stored:$name"] ??= "namespace scpp_stored_types {\n$row}\n";
	}

	/** Emit the C ABI for initialization, copying and destruction of this native layout. */
	public function adapter(bool $range): string
	{
		$type = $this->layout->name;
		$prefix = 'scpp_stored_' . $type;
		if ($range) {
			$element = $this->layout->native_sequence_element() ?? throw new \LogicException("Missing element provider for $type");
			return "namespace scpp_stored_types {\nextern \"C\" const scpp_ir::sequence_layout g_buffer_$type = scpp::detail::vector_element_layout<$element>;\n}\n";
		}
		$text = "namespace {$prefix}_abi {\nusing namespace scpp_stored_types;\n";
		if ($this->layout->optional_payload !== null) {
			$drop = 'nullptr';
			if ($this->optional_drop !== null) {
				$drop = $prefix . '_drop';
				$text .= "extern \"C\" void $drop(const void*) noexcept;\n";
			}
			return $text . <<<CPP
using element = scpp_ir::stored_optional<$type, $drop>;
extern "C" void {$prefix}_init(void* p) noexcept { new(p) scpp_ir::sequence(scpp::detail::vector_element_layout<element>); }
extern "C" void {$prefix}_append(scpp_ir::sequence* p, $type* v) { scpp_ir::append_sequence(*p, element::take(*v)); }
extern "C" void {$prefix}_set(scpp_ir::sequence* p, int64_t i, $type* v) { scpp_ir::set_sequence(*p, i, element::take(*v)); }
extern "C" void* {$prefix}_slot(scpp_ir::sequence* p, int64_t i) { return &scpp_ir::sequence_slot<element>(*p, i).value; }
}

CPP;
		}
		if ($this->layout->stored_value === null && ($element = $this->layout->native_sequence_element()) !== null) {
			return $text . <<<CPP
using element = $element;
extern "C" void {$prefix}_resize(scpp_ir::sequence* p, int64_t n, const $type* v) { element fill(*v); p->checked_resize(n, &fill); }
extern "C" void {$prefix}_assign(element* slot, const $type* src) { *slot = element(*src); }
static_assert(sizeof(element) == sizeof($type) && alignof(element) == alignof($type));
extern "C" void {$prefix}_init(void* p) noexcept { new(p) scpp_ir::sequence(scpp::detail::vector_element_layout<element>); }
extern "C" void {$prefix}_append(scpp_ir::sequence* p, const $type* v) { scpp_ir::append_sequence(*p, element(*v)); }
extern "C" void {$prefix}_set(scpp_ir::sequence* p, int64_t i, const $type* v) { scpp_ir::set_sequence(*p, i, element(*v)); }
}

CPP;
		}
		return $text . <<<CPP
extern "C" void {$prefix}_drop(const void*) noexcept;
using policy = scpp_ir::stored_value<$type, {$prefix}_drop>;
extern "C" void {$prefix}_init(void* p) noexcept { new(p) scpp_ir::sequence(policy::layout); }
extern "C" void {$prefix}_append(scpp_ir::sequence* p, const $type* v) { policy::append(*p, *v); }
extern "C" void {$prefix}_set(scpp_ir::sequence* p, int64_t i, const $type* v) { policy::set(*p, i, *v); }
}

CPP;
	}
}
