#ifndef SCPP_INLINE_BUFFER_HPP
#define SCPP_INLINE_BUFFER_HPP
#include "buffer_range.hpp"
#include <bit>

namespace scpp_ir {
static_assert(std::endian::native == std::endian::little);
// The byte array provides storage for live T objects or the heap header.
// Access the header by representation copy only while the heap alternative is active.
template<class Count>
struct inline_access {
    using header = basic_buffer_header<Count>;
    const sequence_layout& l;
    unsigned char* raw;
    size_t slots;
    static constexpr size_t bytes(size_t width, size_t alignment, size_t n) noexcept {
        const auto floor = sizeof(header) + (sizeof(Count) == 4);
        const auto used = width * n + 1 + (n > 127 ? sizeof(Count) : 0);
        const auto a = alignment < alignof(header) ? alignof(header) : alignment;
        return ((used < floor ? floor : used) + a - 1) & ~(a - 1);
    }
    inline_access(const sequence_layout& layout, const void* p, size_t n) noexcept
        : l(layout), raw(static_cast<unsigned char*>(const_cast<void*>(p))), slots(n) {}
    [[gnu::always_inline]] unsigned char* tag() const noexcept { return raw + bytes(l.width,l.alignment,slots) - 1; }
    [[gnu::always_inline]] void count(Count n) const noexcept {
        auto* p = tag();
        if (slots > 127) std::memcpy(p - sizeof(n), &n, sizeof(n));
        *p = 128 | (slots <= 127 ? n : 0);
    }
    [[gnu::always_inline]] header view() const noexcept {
        auto* p = tag();
        header h;
        if (*p & 128) {
            h.data = raw;
            h.limit = static_cast<Count>(slots);
            if (slots > 127) std::memcpy(&h.live, p - sizeof(Count), sizeof(Count));
            else h.live = *p & 127;
        } else std::memcpy(&h, raw, sizeof(h));
        return h;
    }
    [[gnu::always_inline]] void publish(const header& h) const noexcept {
        if (h.data == raw) return count(h.live);
        std::memcpy(raw, &h, sizeof(h));
        if (bytes(l.width,l.alignment,slots) > sizeof(h)) *tag() = 0;
    }
    [[gnu::always_inline]] void drop(bool retire = true) const noexcept {
        auto h = view();
        if (retire) buffer_shrink(l,h,0);
        else if (h.live) l.discard(h.data,h.live);
        if (h.data != raw) buffer_free(l,h.data);
        count(0);
    }
    [[gnu::always_inline]] void grow(uint64_t n) const {
        auto h = view();
        if (n <= h.limit) return;
        if (h.data == raw) buffer_grow<Count, true>(l, h, n);
        else buffer_grow(l, h, n);
        publish(h);
    }
    void compact(uint64_t floor) const {
        auto h = view();
        if (h.data == raw) {
            if (floor <= slots) return;
            buffer_grow<Count, true>(l, h, floor);
        } else if (floor <= slots && h.live <= slots) {
            // h snapshots the heap header before the inline elements take its place.
            buffer_rehome(l, h, raw, slots);
        } else buffer_compact(l, h, floor);
        publish(h);
    }
    [[gnu::always_inline]] void append(const void* src) const {
        auto h = view();
        buffer_append(l,h,src);
        publish(h);
    }
    [[gnu::always_inline]] void write(uint64_t i, const void* src) const {
        auto h = view();
        buffer_write(l,h,i,src);
    }
    void erase(uint64_t n) const {
        auto h = view();
        buffer_erase(l,h,n);
        publish(h);
    }
    void truncate(uint64_t n) const {
        auto h = view();
        buffer_truncate(l,h,n);
        publish(h);
    }
    [[gnu::always_inline]] void transfer(uint64_t at, const void* src, uint64_t start, uint64_t n,
                  uint64_t minimum = 0, bool reserve = false) const {
        auto h = view();
        const auto from = inline_access(l,src,slots).view();
        buffer_range(l,h.data,h.live,h.limit,at,from.data,from.live,start,n,minimum,reserve,raw);
        publish(h);
    }
    void copy(const void* src) const {
        // Fresh, disjoint storage. Only publish a prefix after construction succeeds.
        const auto from = inline_access(l,src,slots).view();
        if (from.live > slots) {
            publish(buffer_copy(l,from));
            return;
        }
        if (from.live) {
            if (l.copy) l.copy(&l, raw,from.data,from.live);
            else buffer_bytes(raw,from.data,from.live * l.width);
        }
        count(from.live);
    }
    // A range move leaves live source objects. A heap move transfers the allocation.
    void take(void* src) const noexcept {
        inline_access other(l,src,slots);
        auto h = other.view();
        if (h.data == src) {
            if (h.live) {
                buffer_relocate(l,raw,h.data,h.live);
                l.discard(h.data,h.live);
            }
            count(h.live);
        } else publish(h);
        other.count(0);
    }
    // Inline owner size is bounded at binding. Each temporary uses the same
    // alignment as the live elements, including over-aligned record layouts.
    size_t scratch_bytes() const noexcept {
        return bytes(l.width, l.alignment, slots) + l.alignment - 1;
    }
    inline_access scratch(void* p) const noexcept {
        const auto mask = l.alignment - 1;
        return {l, reinterpret_cast<void*>((reinterpret_cast<uintptr_t>(p) + mask) & ~mask), slots};
    }
    void replace(void* src) const noexcept {
        if (raw == src) return;
        if (l.destroy) {
            auto old = scratch(__builtin_alloca(scratch_bytes()));
            old.take(raw);
            take(src);
            old.drop();
            return;
        }
        drop();
        take(src);
    }
    void assign(const void* src) const {
        if (src == raw) return;
        if (l.destroy) {
            auto next = scratch(__builtin_alloca(scratch_bytes()));
            next.copy(src);
            replace(next.raw);
            return;
        }
        const auto h = inline_access(l,src,slots).view();
        if (h.live > slots) {
            auto next = buffer_copy(l,h);
            drop();
            publish(next);
        } else {
            transfer(0,src,0,h.live);
            truncate(h.live);
        }
    }
};

template<class Count, size_t N, size_t Size, class T, const sequence_layout& Layout = scpp::detail::vector_element_layout<T>>
struct alignas(T) alignas(8) inline_owner {
    static constexpr auto& layout = basic_buffer_owner<Count, T, Layout>::layout;
    using access = inline_access<Count>;
    static_assert(Size == access::bytes(sizeof(T),alignof(T),N));
    unsigned char storage[Size];
    access ref() const noexcept { return {layout, storage, N}; }
    inline_owner() noexcept { ref().count(0); }
    inline_owner(const inline_owner& src) { ref().copy(&src); }
    inline_owner(inline_owner&& src) noexcept { ref().take(&src); }
    inline_owner& operator=(const inline_owner& src) { ref().assign(&src); return *this; }
    inline_owner& operator=(inline_owner&& src) noexcept { ref().replace(&src); return *this; }
    ~inline_owner() noexcept { ref().drop(); }
};
}
#endif
