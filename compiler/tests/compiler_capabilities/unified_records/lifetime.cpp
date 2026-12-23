#include "generic_storage.hpp"
#include <cassert>
#include <cstdint>

using namespace scpp_generic;
extern "C" void scpp_g_pair_of(const descriptor*, const descriptor*, const void*, const void*, const void*, const void*, void*);
extern "C" void scpp_g_Q_4_Slot_member_4_read(const descriptor*, const descriptor*, const void*, void*);
static int attempts, failure, live_count;
static const descriptor* acquired_with;
static void* stack[8];
static void acquire(const descriptor* provider, void* dst, const void* src) {
    acquired_with = provider;
    if (++attempts == failure) throw failure;
    ::new (dst) int64_t(*static_cast<const int64_t*>(src));
    stack[live_count++] = dst;
}
static void release(const descriptor*, void* p) noexcept {
    assert(live_count && stack[--live_count] == p);
}

int main() {
    const element_descriptor type{{8, 8, acquire, release, nullptr}, INT64_MIN, INT64_MAX, relocate_bytes, replace_bytes};
    // A private final-use local can initialize the result without a second acquisition.
    int64_t value = 42;
    alignas(8) unsigned char out[8];
    failure = 2;
    // Keep distinct descriptor addresses so a raw field copy cannot pass as checked delivery.
    const element_descriptor read = type;
    scpp_g_Q_4_Slot_member_4_read(&type, &read, &value, out);
    assert(acquired_with == &read);
    assert(attempts == 1 && live_count == 1 && *reinterpret_cast<int64_t*>(out) == 42);
    type.drop(&type, out);
    assert(!live_count);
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
