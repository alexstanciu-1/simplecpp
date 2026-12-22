#include "sequence.hpp"
#include <scpp/carriers.hpp>
#include "../../compiler/05_backend/emit_llvm/native/carrier_checked.inc"

extern "C" const scpp_ir::sequence_layout g_buffer_nullable_string = scpp::detail::vector_element_layout<scpp::nullable_string>;

// Keep the application control block and element operations identical to
// ordinary clients. Only the terminal error representation belongs to boot.
extern "C" const scpp_ir::sequence_layout g_buffer_shared = scpp_ir::shared_elements;
extern "C" const scpp_ir::sequence_layout g_buffer_weak = scpp_ir::weak_elements;

namespace scpp {
void throw_empty_owner() {
    constexpr static char message[] = "ownership_empty_access";
    scpp_boot::raise(message, sizeof(message) - 1, 0, nullptr);
}
void throw_invalid_object_cast() {
    constexpr static char message[] = "invalid_object_cast";
    scpp_boot::raise(message, sizeof(message) - 1, 0, nullptr);
}
}
