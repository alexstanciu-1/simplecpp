#include "string_frame.hpp"
#include <scpp/entry.hpp>
#include <scpp/string/type.hpp>
#include <cstdint>

extern "C" int scpp_llvm_string_scope(int (*body)(llvm_string_frame*)) {
    llvm_string_frame frame;
    return body(&frame);
}

// The private body borrows this frame. Copy the selected value to the caller
// while the callee's locals and return-expression temporaries are still live.
extern "C" void* scpp_llvm_call_string(llvm_string_frame* caller,
    const scpp::string* (*body)(llvm_string_frame*)) {
    llvm_string_frame callee;
    return caller->own(*body(&callee));
}

// A mutable reference borrows the caller's slot. The result is a separate owned value.
extern "C" void* scpp_llvm_call_string_with_reference(llvm_string_frame* caller,
    const scpp::string* (*body)(llvm_string_frame*, scpp::string*), scpp::string* argument) {
    llvm_string_frame callee;
    return caller->own(*body(&callee, argument));
}

// The private body receives a mutable value copy. Its return may alias that
// parameter, so publish the result while the parameter and frame are both live.
extern "C" void* scpp_llvm_call_string_with_value(llvm_string_frame* caller,
    const scpp::string* (*body)(llvm_string_frame*, scpp::string*), const scpp::string* argument) {
    scpp::string parameter(*argument);
    return scpp_llvm_call_string_with_reference(caller, body, &parameter);
}

// Callee temporaries belong to this frame. The mutable argument stays in its caller's slot.
extern "C" void scpp_llvm_call_string_ref(void (*body)(llvm_string_frame*, scpp::string*), scpp::string* argument) {
    llvm_string_frame callee;
    body(&callee, argument);
}

extern "C" uint64_t scpp_llvm_mark(llvm_string_frame* frame) {
    return frame->values.size();
}

// A declaration can retain its final, freshly copied result as a local.
extern "C" void scpp_llvm_release(llvm_string_frame* frame, uint64_t mark, uint32_t keep_last) {
    if (keep_last) {
        auto local = std::move(frame->values.back());
        while (frame->values.size() > mark) frame->values.pop_back();
        frame->values.emplace_back(std::move(local));
    } else {
        while (frame->values.size() > mark) frame->values.pop_back();
    }
}

extern "C" void* scpp_llvm_literal_string(llvm_string_frame* f, const char* data, int64_t n) {
    return f->own(scpp::string(data, n));
}
extern "C" void* scpp_llvm_literal_int(llvm_string_frame* f, int64_t v) { return f->own(v); }
extern "C" void* scpp_llvm_literal_float(llvm_string_frame* f, double v) { return f->own(v); }
extern "C" void* scpp_llvm_literal_bool(llvm_string_frame* f, uint32_t v) { return f->own(v != 0); }
extern "C" void* scpp_llvm_literal_null(llvm_string_frame* f) { return f->own(nullptr); }
extern "C" int scpp_llvm_exit_int(const int64_t* value) { return scpp::entry_exit_checked(*value); }
extern "C" void* scpp_llvm_string_byte(llvm_string_frame* f, const scpp::string* s, const int64_t* i) {
    return f->own(s->byte_at(*i));
}
extern "C" void scpp_llvm_set_string_byte(scpp::string* s, const int64_t* i, const uint8_t* v) {
    s->set_byte(*i, *v);
}

extern "C" void scpp_llvm_call_void(void (*body)(llvm_string_frame*, void*), void* args) {
    llvm_string_frame callee;
    body(&callee, args);
}

extern "C" int64_t scpp_llvm_call_int(int64_t (*body)(llvm_string_frame*, void*), void* args) {
    llvm_string_frame frame;
    return body(&frame, args);
}
