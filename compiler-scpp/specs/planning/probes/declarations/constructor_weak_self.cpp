// Probe-only opt-in lowering. The included Plain factory and handle templates are compiler output.
#include "units/app/main.cpp"
#include <cassert>
#include <cstdlib>
#include <memory>
#include <new>

static unsigned allocations, frees;
void* operator new(std::size_t size) {
    if (void* p = std::malloc(size)) { ++allocations; return p; }
    throw std::bad_alloc();
}
void operator delete(void* p) noexcept { ++frees; std::free(p); }
static void ordinary() {
    auto before = allocations, released = frees;
    {
        auto plain = App::ordinary_(17);
        assert(plain.view->n == 17 && plain.ptr->count == 1);
        assert(allocations == before + 1);
    }
    assert(frees == released + 1);
}
#ifndef ORDINARY_ONLY
struct Base;
using BaseOwner = scpp::application_handle<Base, false>;
using BaseObserver = scpp::application_weak<BaseOwner, Base>;
static unsigned base_drops, derived_drops, disposals;
struct Base {
    Base(scpp::application_control& control, BaseObserver& external) {
        // Hidden construction context for weak($this). No temporary strong owner.
        external.ptr = &control;
        external.view = this;
        control.retain_weak(); // External slot starts empty in this fixture.
        assert(external.lock().ptr == nullptr);
    }
    ~Base() { ++base_drops; }
};
struct Failure {};
struct Derived : Base {
    Derived(scpp::application_control& control, BaseObserver& external, bool fail)
        : Base(control, external) {
        assert(external.ptr == &control && !external.lock().ptr);
        if (fail) throw Failure{};
    }
    ~Derived() { ++derived_drops; }
};
using DerivedOwner = scpp::application_handle<Derived, false>;

struct Storage : scpp::application_control {
    union { Derived payload; };
    Storage() : application_control(table) { count = 0; }
    ~Storage() {}
    static void destroy(application_control* c) noexcept {
        std::destroy_at(&static_cast<Storage*>(c)->payload);
    }
    static void dispose(application_control* c) noexcept {
        ++disposals;
        delete static_cast<Storage*>(c);
    }
    static inline constexpr lifecycle table{destroy, dispose};
};
static DerivedOwner make(BaseObserver& external, bool fail) {
    auto* storage = new Storage;
    try {
        std::construct_at(&storage->payload, *storage, external, fail);
    } catch (...) {
        storage->release_weak(); // Drop the construction hold. No complete payload to destroy.
        throw;
    }
    storage->count = 1; // Commit after the most-derived constructor returns.
    DerivedOwner result;
    result.ptr = storage;
    result.view = &storage->payload;
    return result;
}
static void check(bool fail) {
    BaseObserver external;
    auto b = base_drops, d = derived_drops, disposed = disposals, before = allocations;
    try {
        auto owner = make(external, fail);
        assert(!fail && allocations == before + 1);
        auto locked = external.lock();
        assert(locked.ptr == owner.ptr && locked.view == static_cast<Base*>(owner.view));
        assert(owner.ptr->count == 2);
    } catch (const Failure&) { assert(fail); }
    assert(!external.lock().ptr && base_drops == b + 1);
    assert(derived_drops == d + (fail ? 0 : 1));
    assert(disposals == disposed && external.ptr->weak_count == 1);
    BaseObserver copy = external;
    external = {};
    assert(!copy.lock().ptr && disposals == disposed);
    copy = {};
    assert(disposals == disposed + 1);
}
#endif
int main() {
    ordinary();
#ifndef ORDINARY_ONLY
    for (int i = 0; i < 128; ++i) { check(false); check(true); }
#endif
}
