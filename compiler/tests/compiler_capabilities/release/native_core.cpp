// Client callbacks enter through explicit arguments. No concrete type enters the core.
#include "owner_support.hpp"
#include "exact_owner.hpp"
#include "storage.hpp"
#include "compact_buffer.hpp"
#include "inline_buffer.hpp"
#include <cassert>
#include <cstdlib>
#include <stdexcept>

using scpp_ir::control;
using scpp_ir::sequence_layout;
extern "C" {
control* scpp_owner_construct_record(const void*, size_t, scpp_ir::allocation::payload_constructor,
                                     scpp_ir::allocation::payload_destructor);
control* scpp_owner_dynamic_record(const scpp_ir::dynamic_descriptor*, const void*, size_t,
                                   scpp_ir::allocation::payload_constructor);
void scpp_owner_dynamic_complete(control**, const scpp_ir::dynamic_descriptor*) noexcept;
const void* scpp_owner_borrow_model(control*, const char*);
const scpp_ir::erased_method* scpp_owner_method(control**, const char*);
void scpp_owner_drop_shared(control**) noexcept;
void scpp_inline64_range(const sequence_layout*, size_t, void*, uint64_t, const void*,
                         uint64_t, uint64_t, uint64_t, bool);
void scpp_inline64_drop(const sequence_layout*, size_t, void*) noexcept;
[[noreturn]] void scpp_generic_integer_error(int);
[[noreturn]] void scpp_cleanup_throw(const char*, int64_t, int64_t, const char*);
}

static bool reject_allocations;
static size_t allocations, requested, frees;
void* operator new(size_t size) {
    if (!reject_allocations) {
        if (auto* p = std::malloc(size ? size : 1)) {
            ++allocations;
            requested = size;
            return p;
        }
    }
    throw std::bad_alloc();
}
void operator delete(void* p) noexcept { ++frees; std::free(p); }

static int drops;
static void construct(void* out, const void* source) {
    if (!source) throw 17;
    ::new (out) int(*static_cast<const int*>(source));
}
static void destroy(void* value) noexcept {
    assert(*static_cast<int*>(value) == 42);
    ++drops;
}

// The caller publishes the descriptor, the separately compiled core consumes it.
static constexpr char model = 0, base = 0, method = 0;
static constexpr const char* types[]{&model, &base, nullptr};
static int complete;
static void check_completed(void* value) noexcept {
    assert(*static_cast<int*>(value) == 42);
    ++complete;
}
static void method_body() {}
static constexpr scpp_ir::method_entry methods[]{{&method, method_body}, {nullptr, nullptr}};
static void dynamic_owners() {
    using namespace scpp_ir;
    static_assert(sizeof(control) == 16);
    constexpr auto& initial = record_ops<types, methods, destroy>;
    constexpr auto& ready = record_ops<types, methods, check_completed>;
    const int value = 42;
    const auto acquired = allocations;
    try {
        scpp_owner_dynamic_record(&initial, &value, SIZE_MAX, construct);
        assert(false);
    } catch (const std::bad_alloc&) { assert(allocations == acquired); }
    const auto released = frees;
    try {
        scpp_owner_dynamic_record(&initial, nullptr, sizeof(value), construct);
        assert(false);
    } catch (int code) { assert(code == 17 && !drops && frees == released + 1); }
    auto* owner = scpp_owner_dynamic_record(&initial, &value, sizeof(value), construct);
    assert(allocations == acquired + 2 && requested == sizeof(control) + sizeof(value));
    auto* weak = retain_weak(owner);
    begin_construction(owner);
    assert(!lock(weak));
    end_construction(owner);
    scpp_owner_dynamic_complete(&owner, &ready);
    assert(scpp_owner_borrow_model(owner, &base) == owner + 1);
    assert(*scpp_owner_method(&owner, &method) == method_body);
    auto* view = lock(weak);
    scpp_owner_drop_shared(&owner);
    assert(!complete && *static_cast<const int*>(scpp_owner_borrow_model(view, &model)) == value);
    scpp_owner_drop_shared(&view);
    assert(complete == 1 && !lock(weak) && frees == released + 1);
    drop_weak(weak);
    assert(frees == released + 2 && !drops);

    // Control-vs-payload confusion must fail before reading any extra bytes.
    constexpr control::lifecycle custom{[](control*) noexcept {}, [](control*) noexcept {}};
    control foreign(custom);
    try {
        scpp_owner_borrow_model(&foreign, &model);
        assert(false);
    } catch (const std::runtime_error& e) { assert(!std::strcmp(e.what(), "invalid_object_cast")); }
}

static void exact_owners() {
    namespace ex = scpp_ir::exact;
    struct alignas(16) Wide { int value; };
    static_assert(ex::offset<Wide> == 16 && ex::offset<int> == 8);
    auto before = allocations;
    auto released = frees;
    try {
        ex::allocate(nullptr, SIZE_MAX, 8, construct);
        assert(false);
    } catch (const std::bad_alloc&) { assert(allocations == before); }
    try {
        ex::allocate(nullptr, sizeof(int), 8, construct);
        assert(false);
    } catch (int code) { assert(code == 17 && frees == released + 1); }
    auto* c = ex::own(Wide{42});
    assert(requested == sizeof(Wide) + 16 && allocations == before + 2);
    auto* p = static_cast<Wide*>(ex::require(c, ex::offset<Wide>));
    assert(reinterpret_cast<uintptr_t>(p) % alignof(Wide) == 0 && p->value == 42);
    auto* observer = ex::retain_weak(c);
    auto* second = ex::lock(observer);
    ex::release<Wide>(c);
    assert(second && second->count == 1);
    ex::release<Wide>(second);
    assert(!ex::lock(observer) && frees == released + 1);
    ex::drop_weak(observer);
    assert(frees == released + 2);
}

int main() {
    exact_owners();
    dynamic_owners();
    int value = 42;
    try {
        scpp_owner_construct_record(nullptr, sizeof(value), construct, destroy);
        assert(false);
    } catch (int code) { assert(code == 17 && !drops); }
    auto* owner = scpp_owner_construct_record(&value, sizeof(value), construct, destroy);
    scpp_owner_drop_shared(&owner);
    assert(drops == 1);

    using access = scpp_ir::inline_access<uint64_t>;
    sequence_layout layout{sizeof(int), alignof(int), nullptr, nullptr, nullptr, nullptr};
    layout.copy = [](const sequence_layout*, unsigned char* dst, const unsigned char* src, size_t count) {
        assert(count == 1);
        construct(dst, src);
    };
    layout.destroy = [](const sequence_layout*, unsigned char* dst, size_t count) noexcept {
        assert(count == 1);
        destroy(dst);
    };
    alignas(8) unsigned char src[access::bytes(sizeof(int), alignof(int), 1)]{}, dst[sizeof(src)]{};
    construct(src, &value);
    access(layout, src, 1).count(1);
    access target(layout, dst, 1);
    target.count(0);
    scpp_inline64_range(&layout, 1, dst, 0, src, 0, 1, 0, false);
    assert(target.view().live == 1);
    scpp_inline64_drop(&layout, 1, dst);
    scpp_inline64_drop(&layout, 1, src);
    assert(drops == 3 && !target.view().live);

    try { scpp_generic_integer_error(1); }
    catch (const std::domain_error& e) { assert(!std::strcmp(e.what(), "division_by_zero")); }

    reject_allocations = true;
    try {
        scpp_owner_construct_record(&value, sizeof(value), construct, destroy);
        assert(false);
    } catch (const std::bad_alloc&) { assert(drops == 3); }
    try { scpp_cleanup_throw("boot", 4, 17, "core"); }
    catch (const scpp_boot::failure& e) {
        assert(e.code == scpp_boot::reason::literal && e.line == 17 && e.length == 4);
        assert(!std::memcmp(e.message, "boot", 4) && !std::strcmp(e.file, "core"));
    }
}
