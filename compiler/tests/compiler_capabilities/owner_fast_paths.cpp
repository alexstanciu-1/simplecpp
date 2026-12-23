// Exercise optimized owner operations on a control supplied by another allocation type.
#include <scpp/owner_access.hpp>
#include <cassert>
#include <csignal>
#include <cstdlib>

using control = scpp::application_control;
extern "C" {
control* probe_lock(control*);
control* probe_retain_weak(control*);
control* probe_take(control**);
void probe_drop_weak(control**);
void probe_replace_weak(control**, control*);
void probe_replace_shared(control**, control*);
}

static control* slot;
static control* expected;
static unsigned destroyed, disposed;
static constexpr control::lifecycle lifecycle{
    [](control* c) noexcept {
        assert(slot == expected && !c->count && c->weak_count);
        assert(!probe_lock(c));
        ++destroyed;
    },
    [](control* c) noexcept {
        assert(!c->count && !c->weak_count);
        ++disposed;
    }
};

int main(int argc, char**) {
    control first(lifecycle), second(lifecycle);
    if (argc > 1) {
        // Both saturated acquisitions must trap. Avoid producing core dumps on Linux.
        std::signal(SIGILL, [](int) { std::_Exit(86); });
        if (argc == 2) {
            first.weak_count = __UINT32_MAX__;
            probe_retain_weak(&first);
        } else {
            first.count = __UINT32_MAX__;
            probe_lock(&first);
        }
        return 1;
    }
    assert(!probe_lock(nullptr) && !probe_retain_weak(nullptr));
    probe_drop_weak(&slot);
    first.count = 0;
    control* observer = probe_retain_weak(&first);
    assert(observer == &first && first.weak_count == 2 && !probe_lock(observer));
    first.count = 1;
    slot = probe_lock(observer);
    assert(slot == &first && first.count == 2);
    probe_replace_weak(&observer, probe_retain_weak(observer));
    assert(first.weak_count == 2);
    expected = &first;
    probe_replace_shared(&slot, &first);
    assert(first.count == 1 && !destroyed);
    expected = &second;
    probe_replace_shared(&slot, &second);
    assert(destroyed == 1 && !disposed && !probe_lock(observer));
    probe_replace_weak(&observer, nullptr);
    assert(!observer && disposed == 1);
    control* taken = probe_take(&slot);
    assert(!slot && taken == &second && second.count == 1);
    expected = nullptr;
    probe_replace_shared(&taken, nullptr);
    assert(destroyed == 2 && disposed == 2);
}
