#ifndef SCPP_COMPACT_BUFFER_HPP
#define SCPP_COMPACT_BUFFER_HPP
#include <new>
#include <type_traits>
#include <cstddef>
#include <cstring>

namespace scpp_ir {
// Only the compiler provides the matching layout. No allocation prefix or retained evidence.
template<class Count>
struct basic_buffer_header {
    unsigned char* data = nullptr;
    Count live = 0;
    Count limit = 0;
};
using buffer_header = basic_buffer_header<uint32_t>;
using wide_buffer_header = basic_buffer_header<uint64_t>;
static_assert(sizeof(wide_buffer_header) == 24 && alignof(wide_buffer_header) == 8);
static_assert(offsetof(wide_buffer_header, live) == 8 && offsetof(wide_buffer_header, limit) == 16);
static_assert(sizeof(buffer_header) == 16 && alignof(buffer_header) == 8);
static_assert(offsetof(buffer_header, data) == 0 && offsetof(buffer_header, live) == 8 && offsetof(buffer_header, limit) == 12);

template<class Count = uint32_t>
inline unsigned char* buffer_allocate(const sequence_layout& l, uint64_t n) {
    if (n > static_cast<Count>(-1) || n > PTRDIFF_MAX / l.width) buffer_failure(3);
    if (!n) return nullptr;
    const auto bytes = n * l.width;
    return static_cast<unsigned char*>(l.alignment > __STDCPP_DEFAULT_NEW_ALIGNMENT__
        ? ::operator new(bytes, std::align_val_t(l.alignment)) : ::operator new(bytes));
}
inline void buffer_free(const sequence_layout& l, unsigned char* p) noexcept {
    if (l.alignment > __STDCPP_DEFAULT_NEW_ALIGNMENT__) ::operator delete(p, std::align_val_t(l.alignment));
    else ::operator delete(p);
}
template<class Count>
inline void buffer_shrink(const sequence_layout& l, basic_buffer_header<Count>& b, uint64_t n) noexcept {
    if (l.destroy && n < b.live) l.destroy(&l, b.data + n * l.width, b.live - n);
    b.live = n;
}
template<class Count>
inline void buffer_truncate(const sequence_layout& l, basic_buffer_header<Count>& b, uint64_t n) {
    if (n > b.live) buffer_failure(2);
    buffer_shrink(l, b, static_cast<Count>(n));
}
template<class Count>
inline void buffer_erase(const sequence_layout& l, basic_buffer_header<Count>& b, uint64_t i) {
    if (i >= b.live) buffer_failure(1);
    auto* first = b.data + i * l.width;
    const auto suffix = b.live - i - 1;
    if (suffix) {
        if (l.shift_left) l.shift_left(&l, first, suffix);
        else std::memmove(first, first + l.width, suffix * l.width);
    }
    if (suffix) {
        --b.live;
        l.discard(b.data + b.live * l.width, 1);
    } else buffer_shrink(l, b, b.live - 1);
}
template<class Count>
inline void buffer_drop(const sequence_layout& l, basic_buffer_header<Count>& b, bool retire = true) noexcept {
    if (retire) buffer_shrink(l, b, 0);
    else if (b.live) l.discard(b.data, b.live);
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
    if (l.move) l.move(&l, dst, src, n);
    else buffer_bytes(dst, src, n * l.width);
}
template<class Count, bool Embedded = false>
inline void buffer_rehome(const sequence_layout& l, basic_buffer_header<Count>& b, unsigned char* p, uint64_t n) noexcept {
    // The range provider leaves moved-from elements live. Consume them here, exactly once.
    if (b.live) {
        buffer_relocate(l, p, b.data, b.live);
        l.discard(b.data, b.live);
    }
    if constexpr (!Embedded) buffer_free(l, b.data);
    b.data = p;
    b.limit = static_cast<Count>(n);
}
template<class Count, bool Embedded = false>
inline void buffer_grow(const sequence_layout& l, basic_buffer_header<Count>& b, uint64_t n) {
    if (n > b.limit) buffer_rehome<Count, Embedded>(l, b, buffer_allocate<Count>(l, n), n);
}
template<class Count>
inline void buffer_compact(const sequence_layout& l, basic_buffer_header<Count>& b, uint64_t floor) {
    const auto target = floor < b.live ? b.live : floor;
    if (target != b.limit) buffer_rehome(l, b, buffer_allocate<Count>(l, target), target);
}
template<class Count>
inline void buffer_append(const sequence_layout& l, basic_buffer_header<Count>& b, const void* input,
                          const sequence_layout* delivery = nullptr) {
    if (b.live >= b.limit) buffer_failure(0);
    auto* p = b.data + b.live * l.width;
    // Only a private snapshot with its matching provider may be moved.
    // The caller still owns and destroys the live moved-from argument.
    if (delivery == &l && l.move) l.move(&l, p, static_cast<unsigned char*>(const_cast<void*>(input)), 1);
    else if (l.copy) l.copy(&l, p, static_cast<const unsigned char*>(input), 1);
    else std::memcpy(p, input, l.width);
    ++b.live;
}
// Only initialized prefix slots are observable until the whole suffix succeeds.
template<class Count>
inline void buffer_construct_repeated(const sequence_layout& l, basic_buffer_header<Count>& b, uint64_t n, const void* input) {
    if (n > uint64_t(b.limit - b.live)) buffer_failure(0);
    const auto end = b.live + n;
    if (end > PTRDIFF_MAX / l.width) buffer_failure(3);
    if (!n) return;
    auto* start = b.data + b.live * l.width;
    if (!l.copy) {
        // The initialized prefix never moves. Double the completed pattern in disjoint chunks.
        if (l.width == 1) std::memset(start, *static_cast<const unsigned char*>(input), n);
        else {
            std::memcpy(start, input, l.width);
            for (size_t done = 1; done < n;) {
                const auto chunk = done < n - done ? done : n - done;
                std::memcpy(start + done * l.width, start, chunk * l.width);
                done += chunk;
            }
        }
    } else {
        size_t done = 0;
        try {
            for (; done < n; ++done)
                l.copy(&l, start + done * l.width, static_cast<const unsigned char*>(input), 1);
        } catch (...) {
            l.discard(start, done);
            throw;
        }
    }
    b.live = static_cast<Count>(end);
}
// Only the overwritten prefix needs scratch. The tail is inactive and
// cannot overlap any live input. Each throwing copy unwinds its own prefix.
inline void buffer_stage_range(const sequence_layout& l, unsigned char* out, const unsigned char* in,
                               size_t count, size_t replaced) {
    alignas(std::max_align_t) unsigned char local[64];
    auto* tmp = replaced <= sizeof(local) / l.width && l.alignment <= alignof(std::max_align_t)
        ? local : buffer_allocate<uint64_t>(l, replaced);
    bool staged = false;
    try {
        l.copy(&l, tmp, in, replaced);
        staged = true;
        if (count > replaced) {
            auto bytes = replaced * l.width;
            l.copy(&l, out + bytes, in + bytes, count - replaced);
        }
    } catch (...) {
        if (staged) l.discard(tmp, replaced);
        if (tmp != local) buffer_free(l, tmp);
        throw;
    }
    l.discard(out, replaced, true);
    buffer_relocate(l, out, tmp, replaced);
    if (l.move) l.discard(tmp, replaced);
    if (tmp != local) buffer_free(l, tmp);
}
// Acquire before destroying the live destination. The source may alias it.
// Range moves leave an object to destroy, unlike consuming descriptor relocation.
inline void replace_live(const sequence_layout& l, unsigned char* dst, const void* input,
                         const sequence_layout* delivery = nullptr) {
    if (dst == input) return;
    if (delivery == &l && l.move) {
        l.discard(dst, 1, true);
        l.move(&l, dst, static_cast<unsigned char*>(const_cast<void*>(input)), 1);
        return;
    }
    if (!l.copy) {
        std::memmove(dst, input, l.width);
        return;
    }
    buffer_stage_range(l, dst, static_cast<const unsigned char*>(input), 1, 1);
}
template<class Count>
inline void buffer_write(const sequence_layout& l, basic_buffer_header<Count>& b, uint64_t index, const void* input,
                         const sequence_layout* delivery = nullptr) {
    if (index >= b.live) buffer_failure(1);
    replace_live(l, b.data + index * l.width, input, delivery);
}
template<class Count>
inline basic_buffer_header<Count> buffer_copy(const sequence_layout& l, const basic_buffer_header<Count>& src) {
    if (!src.live) return {};
    auto* p = buffer_allocate<Count>(l, src.live);
    try {
        if (l.copy) l.copy(&l, p, src.data, src.live);
        else buffer_bytes(p, src.data, l.width * src.live);
    } catch (...) {
        buffer_free(l, p);
        throw;
    }
    return {p, src.live, src.live};
}
template<class Count>
inline void buffer_replace(const sequence_layout& l, basic_buffer_header<Count>& dst, basic_buffer_header<Count>& src) noexcept {
    if (&dst == &src) return;
    buffer_drop(l, dst);
    dst = src;
    src = {};
}
template<class Count>
inline void buffer_assign(const sequence_layout& l, basic_buffer_header<Count>& dst, const basic_buffer_header<Count>& src) {
    if (&dst == &src) return;
    auto next = buffer_copy(l, src);
    buffer_replace(l, dst, next);
}

// Project the range callback only. Each entry keeps the original descriptor
// and its reverse member order. Physical staging release stays unchanged.
template<class T>
inline constexpr auto forward_range = [] {
    auto range = T::scpp_range;
    range.range.destroy = decltype(range)::destroy_forward;
    return range;
}();

// Static C++ scope binding. The same layout-free header crosses generic boundaries.
template<class Count, class T, const sequence_layout& Layout = scpp::detail::vector_element_layout<T>, bool Forward = false>
struct basic_buffer_owner final : basic_buffer_header<Count> {
    static constexpr const sequence_layout& layout = []() -> const sequence_layout& {
        if constexpr (requires { T::scpp_range; }) {
            if constexpr (Forward) return forward_range<T>.range;
            else return T::scpp_range.range;
        }
        else return Layout;
    }();
    basic_buffer_owner() noexcept = default;
    basic_buffer_owner(const basic_buffer_owner& b) : basic_buffer_header<Count>(buffer_copy(layout, b)) {}
    basic_buffer_owner(basic_buffer_owner&& b) noexcept : basic_buffer_header<Count>(b) { static_cast<basic_buffer_header<Count>&>(b) = {}; }
    basic_buffer_owner& operator=(const basic_buffer_owner& b) { buffer_assign(layout, *this, b); return *this; }
    basic_buffer_owner& operator=(basic_buffer_owner&& b) noexcept { buffer_replace(layout, *this, b); return *this; }
    Count size() const noexcept { return this->live; }
    // Structural codecs borrow only a verified live slot during a synchronous visit.
    const T& at(uint64_t index) const {
        if (index >= this->live) buffer_failure(1);
        return *reinterpret_cast<const T*>(this->data + index * layout.width);
    }
    // Snapshot before growing, including when the argument aliases this owner.
    void append(T value) {
        if (this->live == this->limit) {
            constexpr auto maximum = static_cast<Count>(-1);
            if (this->live == maximum) buffer_failure(3);
            buffer_grow(layout, *this, this->live >= maximum / 2 ? maximum : this->live * 2 + 1);
        }
        // A pointer copy is a borrow. Its provider has to retain the new reference.
        buffer_append(layout, *this, &value, std::is_pointer_v<T> ? nullptr : &layout);
    }
    ~basic_buffer_owner() noexcept { buffer_drop(layout, *this); }
};
template<class T, const sequence_layout& Layout = scpp::detail::vector_element_layout<T>>
using buffer_owner = basic_buffer_owner<uint32_t, T, Layout>;
template<class T>
using forward_buffer_owner = basic_buffer_owner<uint32_t, T, scpp::detail::vector_element_layout<T>, true>;
template<class T, const sequence_layout& Layout = scpp::detail::vector_element_layout<T>>
using wide_buffer_owner = basic_buffer_owner<uint64_t, T, Layout>;
static_assert(sizeof(buffer_owner<uint8_t>) == sizeof(buffer_header));
static_assert(sizeof(wide_buffer_owner<uint8_t>) == sizeof(wide_buffer_header));
}
#endif
