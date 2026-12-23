#include "generic_storage.hpp"
#include <cassert>
#include <scpp/vectors.hpp>
#include <cstdint>

using namespace scpp_generic;
extern "C" void scpp_g_exchange(const descriptor*, const descriptor*, const void*, const void*, const void*, void*);
extern "C" void scpp_g_read_item(const descriptor*, const descriptor*, const void*, const void*, void*);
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
    scpp::vector_int64 a;
    int64_t first = 0, second = 1, missing = 2;
    a.append(int64_t{11});
    a.append(int64_t{22});
    for (fail_at = 1; fail_at <= 2; ++fail_at) {
        attempts = 0;
        int64_t output = 99;
        try {
            scpp_g_read_item(&type, &type, &a, &first, &output);
            assert(false);
        } catch (int) {
            assert(attempts == fail_at && live_count == 0 && output == 99);
        }
        attempts = 0;
        try {
            scpp_g_exchange(&type, &type, &a, &first, &second, nullptr);
            assert(false);
        } catch (int) {
            assert(attempts == fail_at && live_count == 0);
        }
    }
    attempts = fail_at = 0;
    try {
        scpp_g_exchange(&type, &type, &a, &first, &missing, nullptr);
        assert(false);
    } catch (...) {
        assert(attempts == 1 && live_count == 0);
    }
    assert(a.at(first) == 11 && a.at(second) == 22);
}
