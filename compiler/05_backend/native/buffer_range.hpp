#ifndef SCPP_BUFFER_RANGE_HPP
#define SCPP_BUFFER_RANGE_HPP
namespace scpp_ir {
// Keep exception handling outside the common, trivially copyable path.
inline void buffer_stage_range(const sequence_layout& l, unsigned char* out, const unsigned char* in,
                               uint64_t count, uint64_t replaced) {
    // Copy rolls back its own partial prefix. No destination changes until commit.
    auto* tmp = buffer_allocate(l, count);
    try {
        l.copy(tmp, in, count);
    } catch (...) {
        buffer_free(l, tmp);
        throw;
    }
    if (l.destroy) l.destroy(out, replaced);
    if (l.move) {
        l.move(out, tmp, count);
        if (l.destroy) l.destroy(tmp, count);
    } else std::memcpy(out, tmp, count * l.width);
    buffer_free(l, tmp);
}

// The compiler establishes exact element identity. All counts are in elements.
// Validate before converting to byte offsets, including on an empty allocation.
inline void buffer_range(const sequence_layout& l, unsigned char* dst, uint32_t& live, uint32_t capacity,
                         uint64_t at, const unsigned char* src, uint32_t available, uint64_t start, uint64_t count) {
    if (at > live || start > available || count > available - start) buffer_failure(1);
    if (count > capacity - at) buffer_failure(0);
    if (!count) return;
    auto* out = dst + at * l.width;
    const auto* in = src + start * l.width;
    if (!l.copy) {
        std::memmove(out, in, count * l.width);
    } else if (at == live) {
        // Fresh destination and live source cannot overlap, even in the same owner.
        l.copy(out, in, count);
    } else {
        buffer_stage_range(l, out, in, count, count < live - at ? count : live - at);
    }
    if (at + count > live) live = static_cast<uint32_t>(at + count);
}

inline void buffer_copy_from(const sequence_layout& l, buffer_header& dst, uint64_t at,
                             const buffer_header& src, uint64_t start, uint64_t count) {
    buffer_range(l, dst.data, dst.live, dst.limit, at, src.data, src.live, start, count);
}
}

namespace scpp::detail {
// Only the compiler can publish a managed live count after a range commit.
struct buffer_range_access {
    static void copy_from(vector_storage& dst, uint64_t at, const vector_storage& src, uint64_t start, uint64_t count) {
        scpp_ir::buffer_range(*dst.layout_, dst.data_, dst.size_, dst.capacity_, at, src.data_, src.size_, start, count);
    }
};
}
#endif
