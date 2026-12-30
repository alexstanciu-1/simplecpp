#include "../../native/owner_support.hpp"
#include "../../native/callable_support.hpp"

#include "general_owners.inc"
extern "C" const void* scpp_owner_borrow_model(control* c, const char* id) { return scpp_ir::borrow_model(c, id); }
extern "C" const scpp_ir::erased_method* scpp_owner_method(control** c, const char* id) { return scpp_ir::lookup(*c, id); }
extern "C" __INT64_TYPE__ scpp_owner_is_type(control** c, const char* id) noexcept { return scpp_ir::is_type(*c, id); }
extern "C" void scpp_owner_check_type(control** c, const char* id) { scpp_ir::check_type(*c, id); }
// Keep the exception and its C++ library dependencies in the native archive.
extern "C" [[noreturn, gnu::noinline]] void scpp_owner_throw_empty_callable() { throw std::bad_function_call(); }
extern "C" void* scpp_owner_require_callable(control** slot) {
    return scpp_ir::require_callable(*slot, scpp_owner_throw_empty_callable);
}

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

#include "exact_owners.inc"
