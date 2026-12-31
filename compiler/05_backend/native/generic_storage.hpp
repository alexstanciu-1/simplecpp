#ifndef SCPP_PRIVATE_GENERIC_STORAGE_HPP
#define SCPP_PRIVATE_GENERIC_STORAGE_HPP
#include <bit>
#include <cstddef>
#include <cstdint>
#include <new>
#include <stdexcept>
#include <type_traits>

// Private projection for algorithms needing copy construction and destruction.
namespace scpp_generic {
// A substituted field either has its standalone layout or occupies a normalized word.
struct member {
    std::uint64_t offset;
    bool normalized;
};
// Only the synchronous call borrows the typed function pointer object.
struct callback {
    const void* target;
    void (*invoke)(const void*, const void*, void*);
};
template<class Input, class Output, class Arg>
inline callback bind(std::int64_t (*& target)(Arg)) {
    return {&target, [](const void* context, const void* input, void* output) {
        using function = std::int64_t (*)(Arg);
        auto fn = *static_cast<const function*>(context);
        if constexpr (std::is_void_v<Input>) {
            // Mutable ABI references point only at independent argument snapshots.
            using value = std::remove_reference_t<Arg>;
            ::new (output) Output(fn(*static_cast<value*>(const_cast<void*>(input))));
        } else {
            Input word;
            __builtin_memcpy(&word, input, sizeof(word));
            ::new (output) Output(fn(word));
        }
    }};
}
using init_fn = void (*)(void*, void*) noexcept;
template<class T> inline void construct(void* out, void* source) noexcept {
    static_assert(__is_nothrow_constructible(T) && __is_nothrow_constructible(T, T&&));
    if (source) ::new (out) T(static_cast<T&&>(*static_cast<T*>(source)));
    else ::new (out) T();
}
// The compact record's range move leaves an initialized empty source for ordinary cleanup.
template<class T> inline void construct_owner(void* dst, void* src) noexcept {
    if (!src) {
        ::new (dst) T{};
        return;
    }
    const auto& layout = T::scpp_range.range;
    layout.move(&layout, static_cast<unsigned char*>(dst), static_cast<unsigned char*>(src), 1);
}
using observe_fn = std::int64_t (*)(const void*);
using hash_fn = observe_fn;
using equal_fn = std::int64_t (*)(const void*, const void*);
using table_fn = void* (*)(std::int64_t, const void*, std::int64_t, const void*, const void*, void*);
struct descriptor {
    std::uint64_t stride, alignment;
    void (*copy)(const descriptor*, void*, const void*);
    void (*drop)(const descriptor*, void*) noexcept;
    const descriptor* const* arguments;
};

// Only materialize these callbacks at native lifetime boundaries.
template<class T> inline void copy(const descriptor*, void* dst, const void* src) {
    ::new (dst) T(*static_cast<const T*>(src));
}
template<class T> inline void drop(const descriptor*, void* value) noexcept {
    static_cast<T*>(value)->~T();
}

// Only algorithms observing an integer domain receive this larger constant.
struct integer_descriptor : descriptor {
    std::int64_t low, high;
    std::int64_t restore(std::uint64_t value) const noexcept {
        const auto base = static_cast<std::uint64_t>(low);
        return static_cast<std::int64_t>(((value - base) & (high - base)) + base);
    }
};

// The installed descriptor ABI and LLVM's %g.desc use this LP64 prefix.
static_assert(sizeof(descriptor) == 40 && alignof(descriptor) == 8);
static_assert(offsetof(descriptor, stride) == 0 && offsetof(descriptor, alignment) == 8);
static_assert(offsetof(descriptor, copy) == 16 && offsetof(descriptor, drop) == 24);
static_assert(offsetof(descriptor, arguments) == 32 && sizeof(integer_descriptor) == 56);

// Checked integer words expose only the native bytes of the destination slot.
inline const unsigned char* slot_bytes(const std::int64_t& word, std::uint64_t stride) noexcept {
    static_assert(std::endian::native == std::endian::little || std::endian::native == std::endian::big);
    return reinterpret_cast<const unsigned char*>(&word) + (std::endian::native == std::endian::big ? 8 - stride : 0);
}

struct live {
    const descriptor* type;
    void* value;
    ~live() noexcept { if (value) type->drop(type, value); }
};

// Relocation consumes its source. Use this projection only when relocation is needed.
struct relocatable : descriptor {
    void (*relocate)(const descriptor*, void*, void*) noexcept;
    void replace(void* target, const void* source, void* inactive) const {
        copy(this, inactive, source);
        drop(this, target);
        relocate(this, target, inactive);
    }
};
template<class T> inline void relocate(const descriptor*, void* dst, void* src) noexcept {
    static_assert(__is_nothrow_constructible(T, T&&) && __is_nothrow_destructible(T));
    ::new (dst) T(static_cast<T&&>(*static_cast<T*>(src)));
    static_cast<T*>(src)->~T();
}

// Stable private prefix shared by Element and Integer. The caller owns all slots.
struct element_descriptor : descriptor {
    std::int64_t low, high;
    void (*commit)(const descriptor*, void*, void*) noexcept;
    void (*assign)(const descriptor*, void*, const void*);

    template<class U> std::int64_t read(const void* src) const noexcept {
        U v;
        __builtin_memcpy(&v, src, sizeof v);
        return v;
    }
    std::int64_t widen(const void* src) const noexcept {
        switch (stride) {
        case 8: return read<std::int64_t>(src);
        case 4: return low < 0 ? read<std::int32_t>(src) : read<std::uint32_t>(src);
        case 2: return low < 0 ? read<std::int16_t>(src) : read<std::uint16_t>(src);
        default: return low < 0 ? read<std::int8_t>(src) : read<std::uint8_t>(src);
        }
    }
    void checked(void* output, const std::int64_t& word) const {
        checked(output, word, *this);
    }
    void checked(void* output, const std::int64_t& word, const descriptor& storage) const {
        if (word < low || word > high) throw std::out_of_range("integer_cast_out_of_range");
        const auto* src = slot_bytes(word, storage.stride);
        switch (storage.stride) {
        case 8: __builtin_memcpy(output, src, 8); break;
        case 4: __builtin_memcpy(output, src, 4); break;
        case 2: __builtin_memcpy(output, src, 2); break;
        default: __builtin_memcpy(output, src, 1);
        }
    }
};

inline void relocate_bytes(const descriptor* d, void* dst, void* src) noexcept {
    __builtin_memcpy(dst, src, d->stride);
}
template<class T> inline void commit(const descriptor*, void* dst, void* src) noexcept {
    static_assert(__is_nothrow_assignable(T&, T&&) && __is_nothrow_destructible(T));
    *static_cast<T*>(dst) = static_cast<T&&>(*static_cast<T*>(src));
    static_cast<T*>(src)->~T();
}
template<class T> inline void replace(const descriptor*, void* dst, const void* src) {
    *static_cast<T*>(dst) = *static_cast<const T*>(src);
}
inline void replace_bytes(const descriptor* d, void* dst, const void* src) {
    __builtin_memmove(dst, src, d->stride);
}

inline void* aligned(void* base, std::uint64_t alignment) noexcept {
    auto mask = alignment - 1;
    return reinterpret_cast<void*>((reinterpret_cast<std::uintptr_t>(base) + mask) & ~mask);
}

// All composed records share the ordinary Element prefix and one range provider.
template<class Layout> struct range_scratch {
    const Layout* layout;
    unsigned char* value;
    ~range_scratch() noexcept { if (value) layout->discard(value, 1); }
};
template<class Layout> struct range_value : element_descriptor {
    const Layout* layout;
    static void acquire(const descriptor* d, void* dst, const void* src) {
        auto l = static_cast<const range_value*>(d)->layout;
        l->copy(l, static_cast<unsigned char*>(dst), static_cast<const unsigned char*>(src), 1);
    }
    static void release(const descriptor* d, void* dst) noexcept {
        auto l = static_cast<const range_value*>(d)->layout;
        l->destroy(l, static_cast<unsigned char*>(dst), 1);
    }
    // Range move leaves a live source. A field commit consumes it.
    static void publish(const descriptor* d, void* dst, void* src) noexcept {
        auto l = static_cast<const range_value*>(d)->layout;
        // The binding reserves aligned scratch for the displaced row. Only discard
        // emptied shells before publication. Retiring members can write dst again.
        auto* old = static_cast<unsigned char*>(aligned(__builtin_alloca(d->stride + d->alignment - 1), d->alignment));
        auto* target = static_cast<unsigned char*>(dst);
        auto* staged = static_cast<unsigned char*>(src);
        l->move(l, old, target, 1);
        l->discard(target, 1);
        l->move(l, target, staged, 1);
        l->discard(staged, 1);
        l->discard(old, 1, true);
    }
    static void replace(const descriptor* d, void* dst, const void* src) {
        auto tmp = aligned(__builtin_alloca(d->stride + d->alignment - 1), d->alignment);
        acquire(d, tmp, src);
        publish(d, dst, tmp);
    }
    constexpr explicit range_value(const Layout& l)
        : element_descriptor{{l.width, l.alignment, acquire, release, nullptr}, 0, 0, publish, replace}, layout(&l) {}
};
}
#endif
