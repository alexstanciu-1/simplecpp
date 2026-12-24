// Client callbacks enter through explicit arguments. No concrete type enters the core.
#include "owner_support.hpp"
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
void scpp_owner_drop_shared(control**) noexcept;
void scpp_inline64_range(const sequence_layout*, size_t, void*, uint64_t, const void*,
                         uint64_t, uint64_t, uint64_t, bool);
void scpp_inline64_drop(const sequence_layout*, size_t, void*) noexcept;
[[noreturn]] void scpp_generic_integer_error(int);
[[noreturn]] void scpp_cleanup_throw(const char*, int64_t, int64_t, const char*);
}

static bool reject_allocations;
void* operator new(size_t size) {
    if (!reject_allocations) {
        if (auto* p = std::malloc(size ? size : 1)) return p;
    }
    throw std::bad_alloc();
}
void operator delete(void* p) noexcept { std::free(p); }

static int drops;
static void construct(void* out, const void* source) {
    if (!source) throw 17;
    ::new (out) int(*static_cast<const int*>(source));
}
static void destroy(void* value) noexcept {
    assert(*static_cast<int*>(value) == 42);
    ++drops;
}

int main() {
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
