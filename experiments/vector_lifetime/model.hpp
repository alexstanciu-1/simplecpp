#pragma once
#include "generic_storage.hpp"
#include "vector_buffer.hpp"
#include <scpp/owner_access.hpp>
#include <algorithm>
#include <cassert>
#include <utility>
#include <cstring>
#include <cstddef>

using D = scpp_generic::relocatable;
using Base = scpp_generic::descriptor;
using Byte = unsigned char;
using Word = std::int64_t;
struct V {
#if STORED
    const D* layout;
    explicit V(const D* d) : layout(d) {}
#else
    explicit V(const D*) {}
#endif
    Byte* data{};
    std::uint32_t size{}, capacity{};
    V(const V&) = delete;
    V& operator=(const V&) = delete;
};
static_assert(sizeof(V) == (STORED ? 24 : 16) && alignof(V) == 8);
static_assert(offsetof(V, data) == (STORED ? 8 : 0));
static_assert(offsetof(V, size) == (STORED ? 16 : 8));
static_assert(offsetof(V, capacity) == (STORED ? 20 : 12));
static_assert(sizeof(Base) == 40 && offsetof(Base, copy) == 16 && offsetof(Base, drop) == 24);
inline const D* binding(const D* d, const V& v) {
#if STORED == 1
    return v.layout;
#else
    return d;
#endif
}
inline constexpr D word{{8,8,nullptr,nullptr,nullptr},nullptr};
extern "C" {
void append(const D*, V*, const void*);
const void* at(const D*, const V*, Word);
void release(const D*, V*) noexcept;
void grow_append(const D*, V*, const void*);
[[noreturn]] void bad_index();
void deallocate(Byte*, size_t) noexcept;
}
void reserve(const D*, V&, size_t);
void resize(const D*, V&, size_t, const void*);
void clear(const D*, V&) noexcept;
bool erase(const D*, V&, Word) noexcept;
void clone(const D*, V&, const V&);
void replace(const D*, V&, const V&);
D vector_type(const Base* const*);
struct Local {
    const D* d;
    V v;
    explicit Local(const D* type) : d(type), v(type) {}
    Local(const Local&) = delete;
    ~Local() { release(d, &v); }
};
// Erased payload lifetime context belongs to a reusable closed-type table.
struct Ops : scpp::application_control::lifecycle { const D* element; };
struct Box : scpp::application_control {
    V rows;
    explicit Box(const Ops& ops) : application_control(ops), rows(ops.element) {}
};
extern int destroyed, disposed;
void destroy_box(scpp::application_control*) noexcept;
void dispose_box(scpp::application_control*) noexcept;
Box* escape(const Ops&, const V&);
