#include <cxxabi.h>
#include <exception>
#include <new>
#include <stdexcept>
#include <scpp/conversions.hpp>
#include <scpp/exception.hpp>
#include <scpp/output.hpp>
#include <scpp/string.hpp>

// Only the failure edge crosses the native exception boundary.
extern "C" [[noreturn]] void scpp_generic_integer_error(int code) {
    if (code == 0) throw std::out_of_range("integer_cast_out_of_range");
    throw std::domain_error(code == 1 ? "division_by_zero" : "modulo_by_zero");
}

// A throwing finalizer has already popped itself. Resume at its parent,
// retaining only the most recent failure until the frame is released.
extern "C" void scpp_cursor_finish(void* frame, void (*drain)(void*), void* exception) {
    std::exception_ptr pending;
    if (exception) {
        __cxxabiv1::__cxa_begin_catch(exception);
        pending = std::current_exception();
        __cxxabiv1::__cxa_end_catch();
    }
    for (;;) {
        try {
            drain(frame);
            break;
        } catch (...) {
            pending = std::current_exception();
        }
    }
    if (pending) std::rethrow_exception(pending);
}

// An escaping source exception terminates at the destructor boundary.
extern "C" void scpp_destructor_call(void (*body)(void*), void* receiver) noexcept {
    body(receiver);
}

extern "C" void scpp_cleanup_echo(const char* bytes, size_t size) noexcept {
    scpp::echo_bytes(bytes, size);
}

extern "C" [[noreturn]] void scpp_cleanup_throw(const char* message, int64_t size, int64_t line, const char* file) {
    scpp::throw_exception(scpp::make_exception(scpp::string{message, size}, line, file));
}

extern "C" void scpp_output_bytes(const char* bytes, size_t size) {
    scpp::echo_bytes(bytes, size);
}

extern "C" void scpp_output_int(int64_t value) {
    scpp::echo_int(value);
}

extern "C" void scpp_output_php_bool(int64_t value) {
    scpp::echo_php_bool(value != 0);
}

extern "C" void scpp_output_repeat(const char* bytes, int64_t size, int64_t count) {
    scpp::echo_string(scpp::str::repeat(scpp::string{bytes, size}, count));
}

static_assert(sizeof(scpp::string) == 24 && alignof(scpp::string) == 8);

extern "C" void scpp_string_bytes(void* slot, const char* bytes, int64_t size) {
    new (slot) scpp::string{bytes, size};
}

extern "C" void scpp_string_repeat(void* slot, const char* bytes, int64_t size, int64_t count) {
    new (slot) scpp::string(scpp::str::repeat(scpp::string{bytes, size}, count));
}

extern "C" void scpp_string_echo(const scpp::string* value) {
    scpp::echo_string(*value);
}

extern "C" void scpp_string_drop(scpp::string* value) noexcept {
    value->~string();
}

extern "C" void scpp_string_copy(void* slot, const scpp::string* value) {
    new (slot) scpp::string(*value);
}

extern "C" void scpp_string_move_construct(void* slot, scpp::string* temporary) noexcept {
    new (slot) scpp::string(static_cast<scpp::string&&>(*temporary));
}

extern "C" void scpp_string_assign_bytes(scpp::string* target, const char* bytes, int64_t size) {
    *target = scpp::string(bytes, size);
}
extern "C" scpp::string* scpp_cursor_copy_string(const scpp::string* value) {
    return new scpp::string(*value);
}

extern "C" void scpp_cursor_drop_string(scpp::string* value) noexcept {
    delete value;
}

extern "C" void scpp_string_replace(scpp::string* target, const scpp::string* value) {
    *target = *value;
}

extern "C" void scpp_string_append(scpp::string* target, const scpp::string* value) {
    target->append(*value);
}

extern "C" void scpp_string_format_int64(void* slot, int64_t value) {
    new (slot) scpp::string(scpp::str::format_int64(value));
}

extern "C" void scpp_string_format_uint8(void* slot, int64_t value) {
    new (slot) scpp::string(scpp::str::format_uint8(static_cast<uint8_t>(value)));
}

extern "C" void scpp_string_format_bool(void* slot, int64_t value) {
    new (slot) scpp::string(scpp::str::format_bool(value != 0));
}

extern "C" const char* scpp_string_data(const scpp::string* value) noexcept {
    return value->data();
}

extern "C" [[noreturn]] void scpp_byte_bounds_failure() {
    throw std::out_of_range("sequence_index_out_of_range");
}

// The generated string header supplies each checked byte binding independently.
#ifdef SCPP_STRING_INDEX_READ_MEMBER
extern "C" int64_t scpp_string_at(const scpp::string* value, int64_t index) {
    return value->SCPP_STRING_INDEX_READ_MEMBER(index);
}
#endif

#ifdef SCPP_STRING_INDEX_WRITE_MEMBER
extern "C" void scpp_string_set(scpp::string* value, int64_t index, int64_t byte) {
    value->SCPP_STRING_INDEX_WRITE_MEMBER(index, static_cast<uint8_t>(byte));
}
#endif

extern "C" int64_t scpp_checked_byte(int64_t value) {
    return scpp::checked_int64_to_uint8(value);
}

extern "C" int64_t scpp_string_size(const scpp::string* value) noexcept {
    return value->size();
}

extern "C" int64_t scpp_string_compare(const scpp::string* left, const scpp::string* right) noexcept {
    return scpp::str::compare_bytes(*left, *right, false);
}

extern "C" void scpp_string_move(scpp::string* target, scpp::string* temporary) noexcept {
    *target = static_cast<scpp::string&&>(*temporary);
}

extern "C" void scpp_string_default_field(void* slot) noexcept { new (slot) scpp::string(); }
extern "C" void scpp_string_destroy_field(scpp::string* slot) noexcept { slot->~string(); }

// LLVM cursor parameters use this stride for both words and owner pointers.
static_assert(sizeof(void*) == sizeof(int64_t) && alignof(void*) <= alignof(int64_t));

extern "C" void* scpp_cursor_words(void** slot, int64_t count) {
    if (!*slot) {
        if (count < 0 || static_cast<uint64_t>(count) > SIZE_MAX / sizeof(int64_t)) throw std::bad_array_new_length();
        *slot = ::operator new(static_cast<size_t>(count) * sizeof(int64_t));
    }
    return *slot;
}

extern "C" void scpp_cursor_drop_words(void** slot) noexcept {
    ::operator delete(*slot);
    *slot = nullptr;
}

extern "C" void scpp_cursor_init_text(scpp::string** slot, int64_t count) {
    if (!*slot) *slot = new scpp::string[count];
}

extern "C" scpp::string* scpp_cursor_text_at(scpp::string** slot, int64_t index) noexcept {
    return *slot + index;
}

extern "C" void scpp_cursor_clear_text(scpp::string** slot, int64_t index) noexcept {
    (*slot)[index] = scpp::string{};
}

extern "C" void scpp_cursor_drop_text(scpp::string** slot) noexcept {
    delete[] *slot;
    *slot = nullptr;
}

extern "C" void scpp_member_reset_string(scpp::string* slot) noexcept { *slot = scpp::string{}; }
