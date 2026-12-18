#include "../../../05_backend/native/inactive_field.hpp"
#include <cassert>
#include <cstdint>

struct alignas(64) resource {
    static inline int live = 0;
    int n;
    resource() = delete;
    explicit resource(int value) : n(value) { ++live; }
    resource(const resource& other) : n(other.n) {
        if (n < 0) throw n;
        ++live;
    }
    resource(resource&& other) noexcept : n(other.n) { other.n = 0; ++live; }
    resource& operator=(const resource&) = delete;
    resource& operator=(resource&& other) noexcept {
        n = other.n;
        other.n = 0;
        return *this;
    }
    ~resource() noexcept { --live; }
};

int main() {
    using slot = scpp_ir::inactive_field<resource>;
    static_assert(alignof(slot) == alignof(resource));
    {
        slot target;
        assert(!target.live && !resource::live);
        resource bad(-1), source(4);
        try { target.copy(bad); assert(false); }
        catch (int) { assert(!target.live && resource::live == 2); }
        target.copy(source);
        assert(reinterpret_cast<uintptr_t>(&target.value) % alignof(resource) == 0);
        try { target.copy(bad); assert(false); }
        catch (int) { assert(target.value.n == 4 && resource::live == 3); }
        target.reset();
        target.reset();
        assert(resource::live == 2);
        target.move(source);
        assert(source.n == 0 && target.value.n == 4 && resource::live == 3);
    }
    assert(resource::live == 0);
}
