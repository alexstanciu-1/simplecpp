#include "generic_storage.hpp"
#include <cassert>
#include <cstdint>

using namespace scpp_generic;
extern "C" void scpp_g_rotate(const descriptor*, const void*, const void*, const void*, void*);
extern "C" void scpp_g_twice(const descriptor*, const void*, void*);
static int attempts, fail_at, live_count;
static void acquire(const descriptor*, void* dst, const void* src) {
    if (++attempts == fail_at) throw 1;
    ::new (dst) int64_t(*static_cast<const int64_t*>(src));
    ++live_count;
}
static void release(const descriptor*, void*) noexcept {
    assert(live_count > 0);
    --live_count;
}

int main() {
    const element_descriptor type{{8, 8, acquire, release, nullptr}, INT64_MIN, INT64_MAX, relocate_bytes, [](auto* d, void* dst, const void* src) {
        int64_t tmp; acquire(d, &tmp, src); release(d, dst); relocate_bytes(d, dst, &tmp);
    }};
    int64_t n = 1, a = 1, b = 2;
    for (fail_at = 1; fail_at <= 5; ++fail_at) {
        int64_t out = 0;
        attempts = 0;
        try {
            scpp_g_rotate(&type, &n, &a, &b, &out);
            assert(fail_at == 5 && live_count == 1 && out == b);
            release(&type, &out);
        } catch (int) {
            assert(attempts == fail_at && out == 0);
        }
        assert(!live_count && n == 1 && a == 1 && b == 2);
    }
    const element_descriptor narrow{{1, 1, copy<int8_t>, drop<int8_t>, nullptr}, -128, 127,
        relocate_bytes, replace_bytes};
    int8_t input = 110, output[3] = {1, 2, 3};
    try {
        scpp_g_twice(&narrow, &input, output + 1);
        assert(false);
    } catch (const std::out_of_range&) {
        assert(output[0] == 1 && output[1] == 2 && output[2] == 3);
    }
    input = -100;
    scpp_g_twice(&narrow, &input, output + 1);
    assert(output[0] == 1 && output[1] == -80 && output[2] == 3);
}
