<?php

declare(strict_types=1);
namespace scpp\compiler;

require_once __DIR__ . '/native_record_layout.php';

/** Bridge the lowered record layout to the shared native lifetime policy. */
final readonly class Llvm_Stored_Value
{
	/** @param array<string,lowered_layout> $layouts */
	public function __construct(public lowered_layout $layout, private array $layouts)
	{
	}

	/** Emit the C ABI for initialization, copying and destruction of this native layout. */
	public function adapter(): string
	{
		$type = $this->layout->name;
		$prefix = 'scpp_stored_' . $type;
		$text = "namespace {$prefix}_abi {\n" . Llvm_Native_Record_Layout::declarations([$type], $this->layouts);
		if ($this->layout->stored_value === null && ($element = $this->layout->owner_element_type()) !== null) {
			return $text . <<<CPP
using element = $element;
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
