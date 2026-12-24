// Cross the header/archive boundary in both directions. Target Linux LP64.
#include "owner_support.hpp"
#include "exact_owner.hpp"
#include <cassert>
#include <initializer_list>
#include <cstdint>

using namespace scpp_ir;
using exact::header;
extern "C" header* scpp_owner_exact_value(const void*, size_t, size_t);
extern "C" header* scpp_owner_exact_construct_record(const void*, size_t, size_t, exact::construct);
extern "C" void scpp_owner_exact_drop_shared(header**, size_t, exact::destroy) noexcept;
extern "C" void scpp_owner_exact_drop_weak(header**) noexcept;
extern "C" control* scpp_owner_construct_record(const void*, size_t, allocation::payload_constructor, allocation::payload_destructor);

extern "C" void* scpp_owner_direct_construct_record(const void*, size_t, size_t, exact::construct);
extern "C" void scpp_owner_exact_drop_unique(void**, size_t, exact::destroy) noexcept;
extern "C" void scpp_owner_direct_replace_unique(void**, void*, size_t, exact::destroy) noexcept;

static int drops;
static void retire(void* p) noexcept {
    assert(*static_cast<uint64_t*>(p) == 42);
    ++drops;
}
static void fail(void*, const void*) { throw 17; }

int main() {
    uint64_t v = 42;
    for (auto acquire : {exact::allocate, scpp_owner_exact_construct_record}) {
        for (auto offset : {size_t(0), size_t(9), size_t(32)}) {
            try { acquire(&v, sizeof(v), offset, nullptr); assert(false); }
            catch (const std::bad_alloc&) {}
        }
        try { acquire(&v, __PTRDIFF_MAX__, 8, nullptr); assert(false); }
        catch (const std::bad_alloc&) {}
        try { acquire(&v, sizeof(v), 8, fail); assert(false); }
        catch (int n) { assert(n == 17); }
    }
    auto* a = scpp_owner_exact_value(&v, sizeof(v), 8);
    auto* w = exact::retain_weak(a);
    exact::drop_shared(a, 8, retire);
    assert(!exact::lock(w) && drops == 1);
    scpp_owner_exact_drop_weak(&w);
    a = exact::allocate(&v, sizeof(v), 16, nullptr);
    assert(reinterpret_cast<uintptr_t>(exact::payload(a, 16)) % 16 == 0);
    scpp_owner_exact_drop_shared(&a, 16, retire);
    assert(drops == 2);
    try { scpp_owner_construct_record(&v, sizeof(v), fail, retire); assert(false); }
    catch (int n) { assert(n == 17); }
    auto* u = scpp_owner_construct_record(&v, sizeof(v), [](void* p, const void* src) {
        __builtin_memcpy(p, src, sizeof(v));
    }, retire);
    drop_unique(u);
    assert(drops == 3);

    // Direct storage must keep the original disposal alignment through rollback and replacement.
    auto* slot = scpp_owner_direct_construct_record(&v, sizeof(v), 64, nullptr);
    assert(reinterpret_cast<uintptr_t>(slot) % 64 == 0);
    auto* previous = slot;
    try {
        scpp_owner_direct_replace_unique(&slot, scpp_owner_direct_construct_record(&v, sizeof(v), 64, fail), 64, retire);
        assert(false);
    } catch (int n) { assert(n == 17 && slot == previous && drops == 3); }
    auto* next = exact::allocate_storage<void>(&v, sizeof(v), 0, nullptr, 64);
    scpp_owner_direct_replace_unique(&slot, next, 64, retire);
    assert(slot == next && drops == 4);
    scpp_owner_exact_drop_unique(&slot, 64, retire);
    assert(!slot && drops == 5);
    scpp_owner_exact_drop_unique(&slot, 64, retire);
    assert(drops == 5);
}
