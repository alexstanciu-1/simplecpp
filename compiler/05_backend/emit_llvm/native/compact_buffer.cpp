#include <scpp/carriers.hpp>
#include "../../native/sequence.hpp"
#include "../../native/compact_buffer.hpp"
using scpp_ir::sequence_layout;
using scpp_ir::buffer_header;
// Only the native provider boundary names the nontrivial range policies.
extern "C" const sequence_layout g_buffer_shared = scpp_ir::shared_elements;
extern "C" const sequence_layout g_buffer_weak = scpp_ir::weak_elements;
extern "C" const sequence_layout g_buffer_string = scpp::detail::vector_element_layout<scpp::string>;
extern "C" const sequence_layout g_buffer_nullable_string = scpp::detail::vector_element_layout<scpp::nullable_string>;
#include "buffer_operations.inc"

extern "C" void scpp_sequence_copy_from(scpp::detail::vector_storage* dst, uint64_t at,
                                         const scpp::detail::vector_storage* src, uint64_t start, uint64_t count) {
    scpp::detail::buffer_range_access::copy_from(*dst, at, *src, start, count);
}

extern "C" void scpp_sequence_grow_and_copy_from(scpp::detail::vector_storage* dst, uint64_t at,
                                                 const scpp::detail::vector_storage* src,
                                                 uint64_t start, uint64_t count, uint64_t minimum) {
    scpp::detail::buffer_range_access::copy_from(*dst, at, *src, start, count, minimum, true);
}
