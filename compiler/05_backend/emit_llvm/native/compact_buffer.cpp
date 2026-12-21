#include "../../native/sequence.hpp"
#include "../../native/compact_buffer.hpp"
using scpp_ir::sequence_layout;
using scpp_ir::buffer_header;
extern "C" {
extern const sequence_layout g_buffer_i64 = scpp::detail::vector_element_layout<int64_t>;
extern const sequence_layout g_buffer_u8 = scpp::detail::vector_element_layout<uint8_t>;
extern const sequence_layout g_buffer_string = scpp::detail::vector_element_layout<scpp::string>;
void scpp_buffer_grow(const sequence_layout* l, buffer_header* b, uint64_t n) { buffer_grow(*l, *b, n); }
void scpp_buffer_truncate(const sequence_layout* l, buffer_header* b, uint64_t n) { buffer_truncate(*l, *b, n); }
void scpp_buffer_append(const sequence_layout* l, buffer_header* b, const void* p) { buffer_append(*l, *b, p); }
void scpp_buffer_drop(const sequence_layout* l, buffer_header* b) noexcept { buffer_drop(*l, *b); }
void scpp_buffer_copy(const sequence_layout* l, void* dst, const buffer_header* src) { new (dst) buffer_header(buffer_copy(*l, *src)); }
void scpp_buffer_assign(const sequence_layout* l, buffer_header* dst, const buffer_header* src) { buffer_assign(*l, *dst, *src); }
void scpp_buffer_replace(const sequence_layout* l, buffer_header* dst, buffer_header* src) noexcept { buffer_replace(*l, *dst, *src); }
}
extern "C" void scpp_buffer_set_string(scpp::string* dst, const scpp::string* src) { *dst = *src; }
