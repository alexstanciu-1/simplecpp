#ifndef SCPP_PRIVATE_GENERIC_STORAGE_HPP
#define SCPP_PRIVATE_GENERIC_STORAGE_HPP
#include <cstdint>
#include <new>
#include <stdexcept>

// Private projection for algorithms needing copy construction and destruction.
namespace scpp_generic {
struct descriptor {
    std::uint64_t stride, alignment;
    void (*copy)(const descriptor*, void*, const void*);
    void (*drop)(const descriptor*, void*) noexcept;
    const descriptor* const* arguments;
};

// Only algorithms observing an integer domain receive this larger constant.
struct integer_descriptor : descriptor {
    std::int64_t low, high;
    std::int64_t restore(std::uint64_t value) const noexcept {
        const auto base = static_cast<std::uint64_t>(low);
        return static_cast<std::int64_t>(((value - base) & (high - base)) + base);
    }
};

struct live {
    const descriptor* type;
    void* value;
    ~live() noexcept { type->drop(type, value); }
};

inline void* aligned(void* base, std::uint64_t alignment) noexcept {
    auto mask = alignment - 1;
    return reinterpret_cast<void*>((reinterpret_cast<std::uintptr_t>(base) + mask) & ~mask);
}
}
#endif
