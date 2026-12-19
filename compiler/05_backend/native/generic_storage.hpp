#ifndef SCPP_PRIVATE_GENERIC_STORAGE_HPP
#define SCPP_PRIVATE_GENERIC_STORAGE_HPP
#include <cstdint>
#include <new>

// Private projection for algorithms needing copy construction and destruction.
namespace scpp_generic {
struct descriptor {
    std::uint64_t stride, alignment;
    void (*copy)(const descriptor*, void*, const void*);
    void (*drop)(const descriptor*, void*) noexcept;
    const descriptor* const* arguments;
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
