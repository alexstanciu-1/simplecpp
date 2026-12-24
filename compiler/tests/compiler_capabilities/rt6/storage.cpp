// Exercise the actual private storage provider, including rollback between regions.
#include "storage.hpp"
#include "sparse_buffer.hpp"
#include <cassert>

namespace {
int fail_at, requests, arrays, ordinary, aligned;
void request() {
    if (++requests == fail_at) throw std::bad_alloc();
}
struct alignas(64) Wide { unsigned char bytes[64]; };
}

extern "C" {
void* __real__Znwm(size_t);
void* __real__Znam(size_t);
void* __real__ZnwmSt11align_val_t(size_t, std::align_val_t);
void __real__ZdlPv(void*);
void __real__ZdaPv(void*);
void __real__ZdlPvSt11align_val_t(void*, std::align_val_t);
void* __wrap__Znwm(size_t n) { request(); ++ordinary; return __real__Znwm(n); }
void* __wrap__Znam(size_t n) { request(); ++arrays; return __real__Znam(n); }
void* __wrap__ZnwmSt11align_val_t(size_t n, std::align_val_t a) {
    request();
    assert(size_t(a) == 64);
    ++aligned;
    return __real__ZnwmSt11align_val_t(n, a);
}
void __wrap__ZdlPv(void* p) { if (p) assert(--ordinary == 0); __real__ZdlPv(p); }
void __wrap__ZdaPv(void* p) { if (p) assert(--arrays == 0); __real__ZdaPv(p); }
void __wrap__ZdlPvSt11align_val_t(void* p, std::align_val_t a) {
    if (p) assert(--aligned == 0 && size_t(a) == 64);
    __real__ZdlPvSt11align_val_t(p, a);
}
}

int main() {
    using namespace scpp_ir;
    constexpr auto small = scpp::detail::vector_element_layout<int>;
    constexpr auto wide = scpp::detail::vector_element_layout<Wide>;
    assert(!buffer_allocate(small, 0) && !requests);
    for (size_t a : {0, 3}) {
        try { scpp::physical::acquire(1, a); assert(false); }
        catch (const std::bad_alloc&) {}
    }
    try { scpp::physical::checked_size(PTRDIFF_MAX, 1); assert(false); }
    catch (const std::bad_alloc&) {}
    try { buffer_allocate<uint64_t>(wide, PTRDIFF_MAX / 64 + 1); assert(false); }
    catch (const scpp_boot::failure& e) { assert(e.code == scpp_boot::reason::capacity); }
    assert(!requests);
    sparse::Header slots;
    for (int failure : {1, 2, 0}) {
        requests = 0;
        fail_at = failure;
        try {
            sparse::allocate(slots, wide, 15);
            assert(!failure && requests == 2 && arrays == 1 && aligned == 1);
            assert(reinterpret_cast<uintptr_t>(slots.data) % 64 == 0);
            sparse::reset(slots, wide);
        } catch (const std::bad_alloc&) { assert(failure && requests == failure); }
        assert(!arrays && !aligned && !slots.data && !slots.ctrl && !slots.limit && !slots.live);
    }
    buffer_header b;
    buffer_grow(small, b, 4);
    int input = 42;
    buffer_append(small, b, &input, nullptr);
    auto previous = b.data;
    fail_at = requests + 1;
    try { buffer_grow(small, b, 9); assert(false); }
    catch (const std::bad_alloc&) {}
    assert(b.data == previous && b.limit == 4 && b.live == 1 && ordinary == 1);
    assert(*reinterpret_cast<int*>(b.data) == 42);
    buffer_drop(small, b);
    assert(!ordinary);
}
