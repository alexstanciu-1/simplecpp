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
#if defined(__x86_64__) && defined(__linux__)
// Preserve the block loop. After inlining into a fresh allocation Clang
// recognizes a disjoint copy and folds it back to a single large memcpy.
[[gnu::noinline]] inline void buffer_blocks(unsigned char* dst, const unsigned char* src, size_t bytes) noexcept {
    while (bytes >= 64) {
        std::memcpy(dst, src, 64);
        dst += 64;
        src += 64;
        bytes -= 64;
    }
    std::memcpy(dst, src, bytes);
}
#endif
// Only for disjoint storage. Same-owner ranges retain memmove.
inline void buffer_bytes(unsigned char* dst, const unsigned char* src, size_t bytes) noexcept {
#if defined(__x86_64__) && defined(__linux__)
    // Small positive page offsets can serialize large forward copies on x86.
    const auto distance = reinterpret_cast<uintptr_t>(dst) - reinterpret_cast<uintptr_t>(src);
    if (bytes > 2048 && bytes <= 65536 && (distance - 1) % 4096 < 31)
        return buffer_blocks(dst, src, bytes);
#endif
    std::memcpy(dst, src, bytes);
}
inline void buffer_relocate(const sequence_layout& l, unsigned char* dst, unsigned char* src, size_t n) noexcept {
    if (l.move) l.move(dst, src, n);
    else buffer_bytes(dst, src, n * l.width);
}
inline void buffer_grow(const sequence_layout& l, buffer_header& b, uint64_t n) {
    if (n <= b.limit) return;
    auto* p = buffer_allocate(l, n);
    // The range provider leaves moved-from elements live. Consume them here, exactly once.
    if (b.live) {
        buffer_relocate(l, p, b.data, b.live);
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
// Only the overwritten prefix needs scratch. The tail is inactive and
// cannot overlap any live input. Each throwing copy unwinds its own prefix.
inline void buffer_stage_range(const sequence_layout& l, unsigned char* out, const unsigned char* in,
                               size_t count, size_t replaced) {
    alignas(std::max_align_t) unsigned char local[64];
    auto* tmp = replaced <= sizeof(local) / l.width && l.alignment <= alignof(std::max_align_t)
        ? local : buffer_allocate(l, replaced);
    bool staged = false;
    try {
        l.copy(tmp, in, replaced);
        staged = true;
        if (count > replaced) {
            auto bytes = replaced * l.width;
            l.copy(out + bytes, in + bytes, count - replaced);
        }
    } catch (...) {
        if (staged && l.destroy) l.destroy(tmp, replaced);
        if (tmp != local) buffer_free(l, tmp);
        throw;
    }
    if (l.destroy) l.destroy(out, replaced);
    buffer_relocate(l, out, tmp, replaced);
    if (l.move && l.destroy) l.destroy(tmp, replaced);
    if (tmp != local) buffer_free(l, tmp);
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
    buffer_stage_range(l, dst, static_cast<const unsigned char*>(input), 1, 1);
}
inline buffer_header buffer_copy(const sequence_layout& l, const buffer_header& src) {
    if (!src.live) return {};
    auto* p = buffer_allocate(l, src.live);
    try {
        if (l.copy) l.copy(p, src.data, src.live);
        else buffer_bytes(p, src.data, l.width * src.live);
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
