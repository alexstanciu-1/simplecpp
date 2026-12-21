#ifndef SCPP_COMPACT_BUFFER_HPP
#define SCPP_COMPACT_BUFFER_HPP
#include <new>
#include <cstddef>
#include <cstring>

namespace scpp_ir {
// Only the compiler provides the matching layout. No allocation prefix or retained evidence.
struct buffer_header {
    unsigned char* data = nullptr;
    uint32_t live = 0;
    uint32_t limit = 0;
};
static_assert(sizeof(buffer_header) == 16 && alignof(buffer_header) == 8);
static_assert(offsetof(buffer_header, data) == 0 && offsetof(buffer_header, live) == 8 && offsetof(buffer_header, limit) == 12);

inline unsigned char* buffer_allocate(const sequence_layout& l, uint64_t n) {
    if (n > UINT32_MAX || n > PTRDIFF_MAX / l.width) buffer_failure(3);
    if (!n) return nullptr;
    const auto bytes = n * l.width;
    return static_cast<unsigned char*>(l.alignment > __STDCPP_DEFAULT_NEW_ALIGNMENT__
        ? ::operator new(bytes, std::align_val_t(l.alignment)) : ::operator new(bytes));
}
inline void buffer_free(const sequence_layout& l, unsigned char* p) noexcept {
    if (l.alignment > __STDCPP_DEFAULT_NEW_ALIGNMENT__) ::operator delete(p, std::align_val_t(l.alignment));
    else ::operator delete(p);
}
inline void buffer_shrink(const sequence_layout& l, buffer_header& b, uint32_t n) noexcept {
    if (l.destroy && n < b.live) l.destroy(b.data + n * l.width, b.live - n);
    b.live = n;
}
inline void buffer_truncate(const sequence_layout& l, buffer_header& b, uint64_t n) {
    if (n > b.live) buffer_failure(2);
    buffer_shrink(l, b, static_cast<uint32_t>(n));
}
inline void buffer_drop(const sequence_layout& l, buffer_header& b) noexcept {
    buffer_shrink(l, b, 0);
    buffer_free(l, b.data);
    b = {};
}
inline void buffer_grow(const sequence_layout& l, buffer_header& b, uint64_t n) {
    if (n <= b.limit) return;
    auto* p = buffer_allocate(l, n);
    // The range provider leaves moved-from elements live. Consume them here, exactly once.
    if (b.live) {
        if (l.move) l.move(p, b.data, b.live);
        else std::memcpy(p, b.data, l.width * b.live);
        if (l.destroy) l.destroy(b.data, b.live);
    }
    buffer_free(l, b.data);
    b.data = p;
    b.limit = static_cast<uint32_t>(n);
}
inline void buffer_append(const sequence_layout& l, buffer_header& b, const void* input) {
    if (b.live >= b.limit) buffer_failure(0);
    auto* p = b.data + b.live * l.width;
    if (l.copy) l.copy(p, static_cast<const unsigned char*>(input), 1);
    else std::memcpy(p, input, l.width);
    ++b.live;
}
// Acquire before destroying the live destination. The source may alias it.
// Range moves leave an object to destroy, unlike consuming descriptor relocation.
inline void buffer_write(const sequence_layout& l, buffer_header& b, uint64_t index, const void* input) {
    if (index >= b.live) buffer_failure(1);
    auto* dst = b.data + index * l.width;
    if (dst == input) return;
    if (!l.copy) {
        std::memmove(dst, input, l.width);
        return;
    }
    alignas(std::max_align_t) unsigned char local[64];
    auto* tmp = l.width <= sizeof(local) && l.alignment <= alignof(std::max_align_t) ? local : buffer_allocate(l, 1);
    try {
        l.copy(tmp, static_cast<const unsigned char*>(input), 1);
    } catch (...) {
        if (tmp != local) buffer_free(l, tmp);
        throw;
    }
    if (l.destroy) l.destroy(dst, 1);
    if (l.move) {
        l.move(dst, tmp, 1);
        if (l.destroy) l.destroy(tmp, 1);
    } else std::memcpy(dst, tmp, l.width);
    if (tmp != local) buffer_free(l, tmp);
}
inline buffer_header buffer_copy(const sequence_layout& l, const buffer_header& src) {
    if (!src.live) return {};
    auto* p = buffer_allocate(l, src.live);
    try {
        if (l.copy) l.copy(p, src.data, src.live);
        else std::memcpy(p, src.data, l.width * src.live);
    } catch (...) {
        buffer_free(l, p);
        throw;
    }
    return {p, src.live, src.live};
}
inline void buffer_replace(const sequence_layout& l, buffer_header& dst, buffer_header& src) noexcept {
    if (&dst == &src) return;
    buffer_drop(l, dst);
    dst = src;
    src = {};
}
inline void buffer_assign(const sequence_layout& l, buffer_header& dst, const buffer_header& src) {
    if (&dst == &src) return;
    auto next = buffer_copy(l, src);
    buffer_replace(l, dst, next);
}

// Static C++ scope binding. The same layout-free header crosses generic boundaries.
template<class T, const sequence_layout& Layout = scpp::detail::vector_element_layout<T>>
struct buffer_owner final : buffer_header {
    static constexpr auto& layout = Layout;
    buffer_owner() noexcept = default;
    buffer_owner(const buffer_owner& b) : buffer_header(buffer_copy(layout, b)) {}
    buffer_owner(buffer_owner&& b) noexcept : buffer_header(b) { static_cast<buffer_header&>(b) = {}; }
    buffer_owner& operator=(const buffer_owner& b) { buffer_assign(layout, *this, b); return *this; }
    buffer_owner& operator=(buffer_owner&& b) noexcept { buffer_replace(layout, *this, b); return *this; }
    ~buffer_owner() noexcept { buffer_drop(layout, *this); }
};
static_assert(sizeof(buffer_owner<scpp::string>) == sizeof(buffer_header));
}
#endif
