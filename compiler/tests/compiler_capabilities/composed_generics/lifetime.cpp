#include "generic_storage.hpp"
#include <cassert>
#include <cstdint>

using namespace scpp_generic;
extern "C" void scpp_g_staged(const descriptor*, const void*, const void*, void*);

struct alignas(128) tracked {
    static inline int copies, fail_at, live, trace, moves;
    int value;
    int serial = 0;
    explicit tracked(int v) : value(v) { ++live; }
    tracked(const tracked& x) : value(x.value), serial(++copies) {
        assert(reinterpret_cast<std::uintptr_t>(this) % alignof(tracked) == 0);
        if (serial == fail_at) throw serial;
        ++live;
    }
    tracked(tracked&& x) noexcept : value(x.value) { ++live; ++moves; }
    ~tracked() noexcept { --live; trace = 10 * trace + serial; }
};

int main() {
    using T = tracked;
    static constexpr descriptor leaf{sizeof(T), alignof(T), copy<T>, drop<T>, nullptr};
    static constexpr const descriptor* args[]{&leaf};
    static constexpr relocatable parent{{sizeof(T), alignof(T),
        [](const descriptor* d, void* dst, const void* src) {
            auto* child = d->arguments[0];
            child->copy(child, dst, src);
        },
        [](const descriptor* d, void* src) noexcept {
            auto* child = d->arguments[0];
            child->drop(child, src);
        }, args}, relocate<T>};
    alignas(T) unsigned char storage[sizeof(T)];
    {
        T a(17), b(9);
        for (int fail = 1; fail <= 4; ++fail) {
            T::fail_at = fail;
            T::trace = T::copies = 0;
            try {
                scpp_g_staged(&parent, &a, &b, storage);
                assert(fail == 4 && T::live == 3 && T::trace == 21);
                assert(reinterpret_cast<T*>(storage)->value == 17);
                parent.drop(&parent, storage);
            } catch (int serial) {
                assert(serial == fail && T::trace == (fail == 1 ? 0 : fail == 2 ? 1 : 21));
            }
            assert(T::live == 2 && a.value == 17 && b.value == 9);
        }
        T::fail_at = T::copies + 1;
        try {
            parent.replace(&b, &a, storage);
            assert(false);
        } catch (int) {
            assert(b.value == 9 && T::live == 2 && T::moves == 0);
        }
        parent.replace(&b, &a, storage);
        parent.replace(&b, &b, storage);
        assert(b.value == 17 && T::live == 2 && T::moves == 2);
    }
    assert(T::live == 0);
}
