#include <cxxabi.h>
#include <exception>
#include <new>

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


extern "C" scpp::string* scpp_cursor_copy_string(const scpp::string* value) {
    return new scpp::string(*value);
}

extern "C" void scpp_cursor_drop_string(scpp::string* value) noexcept {
    delete value;
}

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
