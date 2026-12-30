#pragma once
#include <scpp/owner_support.hpp>
#include <scpp/ownership.hpp>
#include <new>

// Typed application-side callbacks and guards. Only the provider accesses the prefix.
namespace scpp_ir::exact {
namespace {
template<class T> constexpr size_type offset = alignof(T) > 8 ? alignof(T) : 8;

[[maybe_unused]] inline header* take(header*& slot) noexcept { return scpp_owner_exact_take(&slot); }
[[maybe_unused]] inline void* take(void*& slot) noexcept { return scpp_owner_direct_take(&slot); }
[[maybe_unused]] inline void* require(header* value, size_type prefix) { return scpp_owner_exact_require(&value, prefix); }
[[maybe_unused]] inline void* require(void* value) { return scpp_owner_direct_require(&value); }
[[maybe_unused]] inline header* retain_shared(header* value) noexcept { return scpp_owner_exact_retain_shared(value); }
[[maybe_unused]] inline header* retain_weak(header* value) noexcept { return scpp_owner_exact_retain_weak(value); }
[[maybe_unused]] inline header* lock(header* value) noexcept { return scpp_owner_exact_lock(value); }
[[maybe_unused]] inline void drop_weak(header* value) noexcept { scpp_owner_exact_drop_weak(&value); }

template<class T, class Prefix = header>
Prefix* own(const T& value) {
    static_assert(__is_trivially_copyable(T));
    if constexpr (__is_same(Prefix, void)) return scpp_owner_direct_value(&value, sizeof(T), alignof(T));
    else return scpp_owner_exact_value(&value, sizeof(T), offset<T>);
}
template<class T, class Prefix = header>
Prefix* fresh() {
    auto init = +[](void* dst, const void*) { ::new (dst) T{}; };
    if constexpr (__is_same(Prefix, void)) return scpp_owner_direct_construct_record(nullptr, sizeof(T), alignof(T), init);
    else return scpp_owner_exact_construct_record(nullptr, sizeof(T), offset<T>, init);
}
template<class T, destroy Before = nullptr, bool Ordered = false, class Prefix = header>
void release(Prefix* value) noexcept {
    auto finish = +[](void* p) noexcept {
        if constexpr (Before != nullptr) Before(p);
        if constexpr (!Ordered) static_cast<T*>(p)->~T();
    };
    if constexpr (__is_same(Prefix, void)) scpp_owner_exact_drop_unique(&value, alignof(T), finish);
    else scpp_owner_exact_drop_shared(&value, offset<T>, finish);
}
template<class Prefix, class Next, class Release>
void replace(Prefix*& slot, Next next, Release release) noexcept {
    auto old = slot;
    slot = next;
    release(old);
}
template<class Prefix, class Release> struct guard {
    Prefix*& slot;
    Release release;
    ~guard() { release(take(slot)); }
};
}
}
