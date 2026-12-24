#include "../../native/owner_support.hpp"
#include "../../native/callable_support.hpp"

using scpp_ir::control;
extern "C" void scpp_begin_construction(control** slot) noexcept { scpp_ir::begin_construction(*slot); }
extern "C" void scpp_end_construction(control** slot) noexcept { scpp_ir::end_construction(*slot); }
extern "C" control* scpp_owner_allocate(scpp_ir::allocation::destructor drop) {
    return new scpp_ir::allocation(drop);
}
extern "C" control* scpp_owner_retain_shared(control* c) noexcept { return scpp_ir::retain_shared(c); }
extern "C" control* scpp_owner_retain_weak(control* c) noexcept { return scpp_ir::retain_weak(c); }
extern "C" control* scpp_owner_lock(control* c) noexcept { return scpp_ir::lock(c); }
extern "C" void scpp_owner_drop_shared(control** slot) noexcept { scpp_ir::drop_shared(*slot); }
extern "C" void scpp_owner_drop_weak(control** slot) noexcept { scpp_ir::drop_weak(*slot); }
extern "C" void scpp_owner_replace_shared(control** slot, control* acquired) noexcept {
    scpp_ir::replace(*slot, acquired, scpp_ir::drop_shared);
}
extern "C" void scpp_owner_replace_weak(control** slot, control* acquired) noexcept {
    scpp_ir::replace(*slot, acquired, scpp_ir::drop_weak);
}
extern "C" control* scpp_owner_take(control** slot) noexcept { return scpp_ir::take(*slot); }
extern "C" void scpp_owner_drop_unique(control** slot) noexcept { scpp_ir::drop_unique(*slot); }
extern "C" void scpp_owner_replace_unique(control** slot, control* acquired) noexcept {
    scpp_ir::replace(*slot, acquired, scpp_ir::drop_unique);
}
extern "C" control* scpp_owner_value(const void* value, __SIZE_TYPE__ bytes) {
    return new scpp_ir::allocation(value, bytes);
}
extern "C" control* scpp_owner_record(const void* value, __SIZE_TYPE__ bytes, scpp_ir::allocation::payload_destructor drop) {
    return new scpp_ir::allocation(value, bytes, drop);
}
extern "C" control* scpp_owner_construct_record(const void* value, __SIZE_TYPE__ bytes,
        scpp_ir::allocation::payload_constructor construct, scpp_ir::allocation::payload_destructor drop) {
    return new scpp_ir::allocation(value, bytes, construct, drop);
}
extern "C" control* scpp_owner_dynamic_record(const scpp_ir::dynamic_descriptor* ops, const void* value,
        __SIZE_TYPE__ bytes, scpp_ir::allocation::payload_constructor construct) {
    return scpp_ir::make_dynamic(*ops, value, bytes, construct);
}
extern "C" void scpp_owner_dynamic_complete(control** slot, const scpp_ir::dynamic_descriptor* ops) noexcept {
    (*slot)->ops = &ops->life;
}
extern "C" void scpp_owner_constructed(control** slot, scpp_ir::allocation::payload_destructor drop) noexcept {
    static_cast<scpp_ir::allocation*>(*slot)->destroy_fields = drop;
}
extern "C" const void* scpp_owner_borrow_model(control* c, const char* id) { return scpp_ir::borrow_model(c, id); }
extern "C" void* scpp_owner_require(control** slot) { return scpp_ir::require(*slot); }
extern "C" void scpp_owner_identify(control* c, const char* const* ids, const scpp_ir::method_entry* methods) noexcept { scpp_ir::identify(c, ids, methods); }
extern "C" const scpp_ir::erased_method* scpp_owner_method(control** c, const char* id) { return scpp_ir::lookup(*c, id); }
extern "C" __INT64_TYPE__ scpp_owner_is_type(control** c, const char* id) noexcept { return scpp_ir::is_type(*c, id); }
extern "C" void scpp_owner_check_type(control** c, const char* id) { scpp_ir::check_type(*c, id); }
// Keep the exception and its C++ library dependencies in the native archive.
extern "C" [[noreturn, gnu::noinline]] void scpp_owner_throw_empty_callable() { throw std::bad_function_call(); }
extern "C" void* scpp_owner_require_callable(control** slot) {
    return scpp_ir::require_callable(*slot, scpp_owner_throw_empty_callable);
}

// A distributed optimization fragment embeds these offsets. Guard archive builds
// even on machines without the LLVM development tools needed for regeneration.
static_assert(__builtin_offsetof(control, count) == 0 && sizeof(control::count) == 4);
static_assert(__builtin_offsetof(control, weak_count) == 4 && sizeof(control::weak_count) == 4);
static_assert(__builtin_offsetof(control::lifecycle, dispose) == sizeof(void*));
static_assert(sizeof(control::lifecycle) == 2 * sizeof(void*));
#pragma GCC diagnostic push
#pragma GCC diagnostic ignored "-Winvalid-offsetof"
static_assert(__builtin_offsetof(scpp_ir::allocation, payload) == sizeof(control) + 2 * sizeof(void*));
static_assert(__builtin_offsetof(scpp_ir::allocation, methods) == sizeof(control) + 4 * sizeof(void*));
#pragma GCC diagnostic pop
static_assert(__builtin_offsetof(control, ops) == 8 && sizeof(control) == 8 + sizeof(void*));
static_assert(__builtin_offsetof(scpp_ir::method_entry, id) == 0);
static_assert(__builtin_offsetof(scpp_ir::method_entry, method) == sizeof(void*));
static_assert(sizeof(scpp_ir::method_entry) == 2 * sizeof(void*));

// Retained for previously emitted callers.
extern "C" void scpp_owner_destroy_last(control* c) noexcept {
    c->ops->destroy(c);
    c->release_weak();
}
extern "C" [[noreturn]] void scpp_owner_throw_empty() { scpp::throw_empty_owner(); }
extern "C" [[noreturn]] void scpp_owner_throw_invalid_cast() { scpp::throw_invalid_object_cast(); }

extern "C" void scpp_cursor_init_owners(control*** slots, __SIZE_TYPE__ count) {
    if (!*slots) *slots = new control*[count]{};
}
extern "C" control** scpp_cursor_owner_at(control*** slots, __SIZE_TYPE__ index) noexcept {
    return *slots + index;
}
extern "C" void scpp_cursor_clear_owner(control*** slots, __SIZE_TYPE__ index,
        void (*replace)(control**, control*) noexcept) noexcept {
    replace(*slots + index, nullptr);
}
extern "C" void scpp_cursor_drop_owners(control*** slots) noexcept {
    delete[] *slots;
    *slots = nullptr;
}

extern "C" void scpp_member_reset_shared(control** slot) noexcept { scpp_ir::drop_shared(scpp_ir::take(*slot)); }
extern "C" void scpp_member_reset_weak(control** slot) noexcept { scpp_ir::drop_weak(scpp_ir::take(*slot)); }
#include "exact_owners.inc"
