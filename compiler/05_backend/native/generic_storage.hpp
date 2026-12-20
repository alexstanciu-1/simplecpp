#ifndef SCPP_PRIVATE_GENERIC_STORAGE_HPP
#define SCPP_PRIVATE_GENERIC_STORAGE_HPP
#include <bit>
#include <cstdint>
#include <new>
#include <stdexcept>

// Private projection for algorithms needing copy construction and destruction.
namespace scpp_generic {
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
        if (word < low || word > high) throw std::out_of_range("integer_cast_out_of_range");
        const auto* src = slot_bytes(word, stride);
        switch (stride) {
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
}
#endif
