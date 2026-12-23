#include "../../native/buffer_range.hpp"
// Instantiate the same C boundary for both physical policies.
#define Header scpp_ir::buffer_header
#define BUFFER_NAME(op) scpp_buffer_##op
#include "buffer_policy.inc"
#undef BUFFER_NAME
#undef Header
#define Header scpp_ir::wide_buffer_header
#define BUFFER_NAME(op) scpp_buffer64_##op
#include "buffer_policy.inc"
#undef BUFFER_NAME
#undef Header

#include "../../native/inline_buffer.hpp"
#include "../../native/buffer_record.hpp"
extern "C" void scpp_record_copy(const sequence_layout* l, unsigned char* dst, const unsigned char* src, size_t n) {
    scpp_ir::buffer_record_layout::copy(l, dst, src, n);
}
extern "C" void scpp_record_move(const sequence_layout* l, unsigned char* dst, unsigned char* src, size_t n) noexcept {
    scpp_ir::buffer_record_layout::move(l, dst, src, n);
}
extern "C" void scpp_record_destroy(const sequence_layout* l, unsigned char* data, size_t n) noexcept {
    scpp_ir::buffer_record_layout::destroy(l, data, n);
}
extern "C" void scpp_buffer_discard_one(const sequence_layout* l, unsigned char* data) noexcept {
    l->discard(data, 1);
}
extern "C" void scpp_record_release(const sequence_layout* l, unsigned char* data, size_t n, bool assigning) noexcept {
    scpp_ir::buffer_record_layout::release(l, data, n, assigning);
}
extern "C" void scpp_record_shift(const sequence_layout* l, unsigned char* data, size_t n) noexcept {
    scpp_ir::buffer_record_layout::shift(l, data, n);
}
