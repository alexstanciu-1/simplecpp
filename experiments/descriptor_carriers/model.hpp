#pragma once
#include <cstddef>
#include <cstdint>
#include <cstring>

using I = std::int64_t;
using Tag = unsigned char;
enum : Tag { empty, payload, negative, positive, failure };
struct Descriptor {
    std::size_t size, alignment;
    void (*copy)(void*, const void*);
    void (*move)(void*, void*) noexcept;
    void (*drop)(void*) noexcept;
};
static_assert(sizeof(Descriptor)==40 && offsetof(Descriptor,drop)==32);
extern "C" {
// The caller provides disjoint aligned storage. Only publish after construction.
// Move constructs the destination and ends the source lifetime.
void put(const Descriptor*, void*, Tag*, Tag, const void*);
void transfer(const Descriptor*, void*, Tag*, void*, Tag*) noexcept;
void clear(const Descriptor*, void*, Tag*) noexcept;
}
