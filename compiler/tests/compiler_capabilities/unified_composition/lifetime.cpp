#include "generic_storage.hpp"
#include <cassert>
#include <cstdint>
#include <limits>
#include <stdexcept>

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

extern "C" void scpp_g_publish_pair(const descriptor*, const descriptor*, const descriptor*,
    const void*, const void*, const void*, void*);
extern "C" void scpp_g_reversed(const descriptor*, const descriptor*, const descriptor*,
    const void*, const void*, const void*, const void*, void*);
extern "C" void scpp_g_advance_one(const descriptor*, const descriptor*, const void*, void*);

static void assign_live(const descriptor*, void* dst, const void* src) {
    assert(active == 1 && dst != acquired[0]);
    step();
    *static_cast<int64_t*>(dst) = *static_cast<const int64_t*>(src);
}

// A failure at a later operation keeps earlier committed writes observable.
static void check_publishing() {
    const element_descriptor type{{8, 8, acquire, release, nullptr}, 0, 0, relocate_bytes, assign_live};
    for (failure = 1; failure <= 5; ++failure) {
        int64_t x = 11, y = 27, z = 84;
        alignas(8) unsigned char storage[8];
        result = storage;
        attempts = 0;
        try {
            scpp_g_publish_pair(&type, &type, &type, &x, &y, &z, storage);
            assert(failure == 5 && attempts == 4 && published);
            assert(*static_cast<int64_t*>(result) == 11);
            type.drop(&type, result);
        } catch (int at) {
            assert(at == failure && attempts == failure && failure < 5);
        }
        assert(!active && !published && z == 84);
        assert(x == (failure > 2 ? 84 : 11) && y == (failure > 3 ? 11 : 27));
    }
}

// Read every byte, including the high bytes of the wide caller slot and both neighbors.
template<class T> static void check_destination(T a, T b) {
    using limits = std::numeric_limits<T>;
    const element_descriptor narrow{{sizeof(T), alignof(T), copy<T>, drop<T>, nullptr},
        limits::min(), limits::max(), relocate_bytes, replace_bytes};
    const element_descriptor wide{{8, 8, copy<int64_t>, drop<int64_t>, nullptr},
        INT64_MIN, INT64_MAX, relocate_bytes, replace_bytes};
    T compact[] = {b, a, b};
    int64_t full[] = {4, 0x1122334455667788LL, 9};
    scpp_g_reversed(&narrow, &narrow, &wide, &compact[1], &full[1], &a, &b, nullptr);
    assert(compact[0] == b && compact[1] == b && compact[2] == b);
    assert(full[0] == 4 && full[1] == a && full[2] == 9);
    scpp_g_reversed(&narrow, &wide, &narrow, &full[1], &compact[1], &a, &b, nullptr);
    assert(compact[0] == b && compact[1] == a && compact[2] == b);
    assert(full[0] == 4 && full[1] == b && full[2] == 9);
    scpp_g_advance_one(&narrow, &wide, &full[1], nullptr);
    assert(full[1] == int64_t(b) + 1);
    full[1] = limits::max();
    try {
        scpp_g_advance_one(&narrow, &wide, &full[1], nullptr);
        assert(false);
    } catch (const std::out_of_range&) {
        assert(full[0] == 4 && full[1] == limits::max() && full[2] == 9);
    }
}

int main() {
    check_publishing();
    check_destination<int8_t>(17, -100);
    check_destination<uint8_t>(11, 253);
    check_destination<int16_t>(31000, -19999);
    check_destination<uint16_t>(115, 64000);
    check_destination<int32_t>(99999, -2000000000);
    check_destination<uint32_t>(11, 4100000000u);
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
