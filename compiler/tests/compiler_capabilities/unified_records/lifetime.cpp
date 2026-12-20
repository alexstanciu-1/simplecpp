#include "generic_storage.hpp"
#include <cassert>
#include <cstdint>

using namespace scpp_generic;
extern "C" void scpp_g_pair_of(const descriptor*, const descriptor*, const void*, const void*, void*, void*, void*);
static int attempts, failure, live_count;
static void* stack[8];
static void acquire(const descriptor*, void* dst, const void* src) {
    if (++attempts == failure) throw failure;
    ::new (dst) int64_t(*static_cast<const int64_t*>(src));
    stack[live_count++] = dst;
}
static void release(const descriptor*, void* p) noexcept {
    assert(live_count && stack[--live_count] == p);
}

int main() {
    const element_descriptor type{{8, 8, acquire, release, nullptr}, INT64_MIN, INT64_MAX, relocate_bytes, replace_bytes};
    for (failure = 1; failure <= 6; ++failure) {
        int64_t a = 1, b = 2, left = 10, right = 20;
        alignas(8) unsigned char first[8], second[8];
        attempts = 0;
        try {
            scpp_g_pair_of(&type, &type, &a, &b, first, second, nullptr);
            type.commit(&type, &left, first);
            type.commit(&type, &right, second);
            assert(false);
        } catch (int at) {
            assert(at == failure && !live_count && left == 10 && right == 20);
        }
    }
}
