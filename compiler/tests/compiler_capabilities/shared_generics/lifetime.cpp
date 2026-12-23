#include "generic_storage.hpp"
#include <cassert>
#include <cstdlib>

using scpp_generic::descriptor;
extern "C" void scpp_g_twice(const descriptor*, const void*, void*);

// Exercise both emitted algorithms with a descriptor whose child owns the payload.
struct alignas(128) item {
    int value;
    int serial;
    ~item() noexcept { value = -1; }
};
static int copies, fail_at, live, trace;

static void acquire(const descriptor*, void* dst, const void* src) {
    assert(reinterpret_cast<std::uintptr_t>(dst) % alignof(item) == 0);
    if (++copies == fail_at) throw copies;
    ::new (dst) item{static_cast<const item*>(src)->value, copies};
    ++live;
}
static void release(const descriptor*, void* p) noexcept {
    auto* value = static_cast<item*>(p);
    trace = 10 * trace + value->serial;
    value->~item();
    --live;
}
static void wrap(const descriptor* self, void* dst, const void* src) {
    const auto* child = self->arguments[0];
    child->copy(child, dst, src);
}
static void unwrap(const descriptor* self, void* p) noexcept {
    const auto* child = self->arguments[0];
    child->drop(child, p);
}
int main() {
    constexpr static descriptor leaf{sizeof(item), alignof(item), acquire, release, nullptr};
    constexpr static const descriptor* args[]{&leaf};
    constexpr static descriptor parent{sizeof(item), alignof(item), wrap, unwrap, args};
    item x{42, 0};
    alignas(item) unsigned char out[sizeof(item)];
    for (fail_at = 1; fail_at <= 4; ++fail_at) {
        copies = trace = 0;
        try {
            scpp_g_twice(&parent, &x, out);
            assert(fail_at == 4 && live == 1 && trace == 21);
            assert(reinterpret_cast<item*>(out)->value == 42);
            parent.drop(&parent, out);
        } catch (int n) {
            assert(n == fail_at && trace == (n == 1 ? 0 : n == 2 ? 1 : 21));
        }
        assert(live == 0 && x.value == 42);
    }
}
