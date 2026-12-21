// One definition of the compact buffer calls for both language and bootstrap links.
extern "C" {
void scpp_buffer_write(const sequence_layout* l, buffer_header* b, uint64_t i, const void* src) { buffer_write(*l, *b, i, src); }
void scpp_buffer_grow(const sequence_layout* l, buffer_header* b, uint64_t n) { buffer_grow(*l, *b, n); }
void scpp_buffer_truncate(const sequence_layout* l, buffer_header* b, uint64_t n) { buffer_truncate(*l, *b, n); }
void scpp_buffer_append(const sequence_layout* l, buffer_header* b, const void* p) { buffer_append(*l, *b, p); }
void scpp_buffer_drop(const sequence_layout* l, buffer_header* b) noexcept { buffer_drop(*l, *b); }
void scpp_buffer_copy(const sequence_layout* l, void* dst, const buffer_header* src) { new (dst) buffer_header(buffer_copy(*l, *src)); }
void scpp_buffer_assign(const sequence_layout* l, buffer_header* dst, const buffer_header* src) { buffer_assign(*l, *dst, *src); }
void scpp_buffer_replace(const sequence_layout* l, buffer_header* dst, buffer_header* src) noexcept { buffer_replace(*l, *dst, *src); }
}

#include "../../native/buffer_range.hpp"

extern "C" void scpp_buffer_copy_from(const sequence_layout* l, buffer_header* dst, uint64_t at,
                                       const buffer_header* src, uint64_t start, uint64_t count) {
    scpp_ir::buffer_copy_from(*l, *dst, at, *src, start, count);
}
extern "C" void scpp_buffer_grow_and_copy_from(const sequence_layout* l, buffer_header* dst, uint64_t at,
                                               const buffer_header* src, uint64_t start, uint64_t count, uint64_t minimum) {
    scpp_ir::buffer_copy_from(*l, *dst, at, *src, start, count, minimum, true);
}
extern "C" void scpp_buffer_bytes(unsigned char* dst, const unsigned char* src, size_t bytes) noexcept {
    scpp_ir::buffer_bytes(dst, src, bytes);
}
