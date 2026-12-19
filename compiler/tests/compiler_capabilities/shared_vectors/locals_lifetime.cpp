#include "generic_storage.hpp"
#include "generic_replacement.hpp"
#include <scpp/detail/shared_vector_storage.hpp>
#include <cassert>
#include <cstdint>
#include <cstring>
#include <stdexcept>

using namespace scpp_generic;
extern "C" void scpp_g_pair(const descriptor*, const void*, const void*, void*);
extern "C" void scpp_g_exchange(const descriptor*, const replacement*, const void*, const void*, const void*, void*);
extern "C" void scpp_g_guarded(const descriptor*, const void*, const void*, void*);
extern "C" void scpp_g_changed(const descriptor*, const replacement*, const void*, const void*, void*);

static int count, fail, drops, active_items;
struct item { int value, id; };
static void acquire(const descriptor*, void* dst, const void* src) {
    assert(dst != src && reinterpret_cast<uintptr_t>(dst) % alignof(item) == 0);
    if (++count == fail) throw 17;
    ::new (dst) item{static_cast<const item*>(src)->value, count};
    ++active_items;
}
static void release(const descriptor*, void* p) noexcept {
    auto x = static_cast<item*>(p);
    drops = 10 * drops + x->id;
    x->~item();
    --active_items;
}
static void reset(int at) {
    assert(!active_items);
    count = drops = 0;
    fail = at;
}
int main(int argc, char**) {
    using namespace scpp::detail;
    constexpr static descriptor d{sizeof(item), alignof(item), acquire, release, nullptr};
    constexpr static replacement reject{[](void*, const void*) { throw 19; }};
    constexpr static element_layout layout{sizeof(item), alignof(item), nullptr, nullptr, nullptr, nullptr};
    const item x{7,0}, y{42,0};
    alignas(item) unsigned char out[sizeof(item)];
    vector_storage v(layout);
    v.append_copy(&x);
    v.append_copy(&y);
    int64_t i=0, j=1, invalid=2;
    if (argc > 1) {
        try { scpp_g_exchange(&d, &reject, &v, &i, &invalid, nullptr); assert(false); }
        catch (const std::out_of_range&) { assert(!active_items && drops == 1); }
        return 0;
    }
    for (int n=1; n<=4; ++n) {
        reset(n);
        try {
            scpp_g_pair(&d, &x, &y, out);
            assert(n == 4 && active_items == 1 && drops == 21 && reinterpret_cast<item*>(out)->value == 7);
            d.drop(&d, out);
        } catch (int e) {
            assert(e == 17 && drops == (n == 1 ? 0 : n == 2 ? 1 : 21));
        }
    }
    reset(0);
    try { scpp_g_changed(&d, &reject, &x, &y, out); assert(false); }
    catch (int e) { assert(e == 19 && drops == 1); }
    reset(0);
    try { scpp_g_exchange(&d, &reject, &v, &i, &j, nullptr); assert(false); }
    catch (int e) { assert(e == 19 && drops == 1 && !std::memcmp(v.data(), &x, sizeof(x))); }
    reset(0);
    scpp_g_guarded(&d, &v, &i, nullptr);
    assert(drops == 1 && active_items == 0 && v.size() == 2);
}
