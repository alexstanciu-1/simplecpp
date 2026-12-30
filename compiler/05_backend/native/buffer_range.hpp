#ifndef SCPP_BUFFER_RANGE_HPP
#define SCPP_BUFFER_RANGE_HPP
#include <cstring>
namespace scpp_ir {
// Both readonly representations expose the same live bytes. Empty storage may be null.
struct buffer_read_range {
    const unsigned char* data;
    uint64_t live;
    template<class Count> buffer_read_range(const basic_buffer_header<Count>& h) noexcept : data(h.data), live(h.live) {}
#ifndef SCPP_BUFFER_OWNER_ONLY
    buffer_read_range(const scpp::detail::vector_storage& h) noexcept : data(h.data()), live(h.size()) {}
#endif
};

inline int buffer_compare_range(buffer_read_range a, uint64_t at, buffer_read_range b, uint64_t start, uint64_t count) {
    if (at > a.live || start > b.live || count > a.live - at || count > b.live - start) buffer_failure(1);
    return count ? std::memcmp(a.data + at, b.data + start, count) : 0;
}

// All input indices have been checked. Acquire before relocating any
// survivor, including when src is the old destination allocation.
template<class Count>
inline void buffer_grow_range(const sequence_layout& l, unsigned char*& dst, Count& live, Count& capacity,
                              uint64_t at, const unsigned char* src, uint64_t start, uint64_t count, uint64_t required, const void* embedded) {
    auto* next = buffer_allocate<Count>(l, required);
    if (count) {
        auto* out = next + at * l.width;
        const auto* in = src + start * l.width;
        try {
            if (l.copy) l.copy(&l, out, in, count);
            else buffer_bytes(out, in, count * l.width);
        } catch (...) {
            buffer_free(l, next);
            throw;
        }
    }
    const auto end = at + count;
    if (at) buffer_relocate(l, next, dst, at);
    if (end < live) buffer_relocate(l, next + end * l.width, dst + end * l.width, live - end);
    if (live) {
        const auto stop = end < live ? end : live;
        if (at) l.discard(dst, at);
        if (stop > at) l.discard(dst + at * l.width, stop - at, true);
        if (stop < live) l.discard(dst + stop * l.width, live - stop);
    }
    if (dst != embedded) buffer_free(l, dst);
    dst = next;
    capacity = static_cast<Count>(required);
    if (end > live) live = static_cast<Count>(end);
}

// The compiler establishes exact element identity. All counts are in elements.
// Validate before converting to byte offsets, including on an empty allocation.
template<class Count>
[[gnu::always_inline]] inline void buffer_range(const sequence_layout& l, unsigned char*& dst, Count& live, Count& capacity,
                         uint64_t at, const unsigned char* src, uint64_t available, uint64_t start, uint64_t count,
                         uint64_t minimum = 0, bool grow = false, const void* embedded = nullptr) {
    if (at > live || start > available || count > available - start) buffer_failure(1);
    if (grow && (minimum > capacity || count > capacity - at)) {
        buffer_grow_range(l, dst, live, capacity, at, src, start, count, minimum > at + count ? minimum : at + count, embedded);
        return;
    }
    if (count > capacity - at) buffer_failure(0);
    if (!count) return;
    auto* out = dst + at * l.width;
    const auto* in = src + start * l.width;
    if (!l.copy) {
        if (dst == src) std::memmove(out, in, count * l.width);
        else buffer_bytes(out, in, count * l.width);
    } else if (at == live) {
        // Fresh destination and live source cannot overlap, even in the same owner.
        l.copy(&l, out, in, count);
    } else {
        buffer_stage_range(l, out, in, count, count < live - at ? count : live - at);
    }
    if (at + count > live) live = static_cast<Count>(at + count);
}

template<class Count>
inline void buffer_copy_from(const sequence_layout& l, basic_buffer_header<Count>& dst, uint64_t at,
                             const basic_buffer_header<Count>& src, uint64_t start, uint64_t count,
                             uint64_t minimum = 0, bool grow = false) {
    buffer_range(l, dst.data, dst.live, dst.limit, at, src.data, src.live, start, count, minimum, grow);
}
}

#ifndef SCPP_BUFFER_OWNER_ONLY
namespace scpp::detail {
// Only the compiler can publish a managed live count after a range commit.
struct buffer_range_access {
    static void copy_from(vector_storage& dst, uint64_t at, const vector_storage& src, uint64_t start, uint64_t count,
                          uint64_t minimum = 0, bool grow = false) {
        scpp_ir::buffer_range(*dst.layout_, dst.data_, dst.size_, dst.capacity_, at, src.data_, src.size_, start, count, minimum, grow);
    }
};
}
#endif
#endif
