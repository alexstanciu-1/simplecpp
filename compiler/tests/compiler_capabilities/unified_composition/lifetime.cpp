#include "generic_storage.hpp"
#include <cassert>
#include <cstdint>

using namespace scpp_generic;
extern "C" void scpp_g_Q_5_Probe_member_7_rewrite(const descriptor*, const void*, const void*, void*);
static int attempts, failure, active;
static void* acquired[2];
static void* result;
static bool published;

static void step() {
    if (++attempts == failure) throw failure;
}
static void acquire(const descriptor*, void* dst, const void* src) {
    step();
    ::new (dst) int64_t(*static_cast<const int64_t*>(src));
    if (dst == result) published = true;
    else { assert(active < 2); acquired[active++] = dst; }
}
static void release(const descriptor*, void* place) noexcept {
    if (place == result) { assert(published); published = false; }
    else { assert(active && acquired[--active] == place); }
}
static void assign(const descriptor*, void* dst, const void* src) {
    assert(active == 2 && (dst == acquired[0] || dst == acquired[1]));
    step();
    *static_cast<int64_t*>(dst) = *static_cast<const int64_t*>(src);
}

int main() {
    const element_descriptor type{{8, 8, acquire, release, nullptr}, 0, 0, relocate_bytes, assign};
    // Two input copies, two assignments and one result copy. The sixth run succeeds.
    for (failure = 1; failure <= 6; ++failure) {
        int64_t x = 11, y = 27;
        alignas(8) unsigned char storage[8];
        result = storage;
        attempts = 0;
        try {
            scpp_g_Q_5_Probe_member_7_rewrite(&type, &x, &y, result);
            assert(failure == 6 && attempts == 5 && published);
            assert(*static_cast<int64_t*>(result) == 27);
            type.drop(&type, result);
        } catch (int at) {
            assert(at == failure && attempts == failure && failure < 6);
        }
        assert(!active && !published && x == 11 && y == 27);
    }
}
