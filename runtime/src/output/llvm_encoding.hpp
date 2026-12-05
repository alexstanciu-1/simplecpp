#pragma once
#include "string_frame.hpp"
#include <scpp/encoder.hpp>

// Each owner traversal borrows the slot synchronously and unwinds its temporaries on error.
struct llvm_encoding_visit {
    using walk = void (*)(llvm_string_frame*, const void*, scpp::Encoder&);
    const void* input;
    walk callback;
    static void visit(const void* raw, scpp::Encoder& out) {
        const auto& context = *static_cast<const llvm_encoding_visit*>(raw);
        llvm_string_frame frame;
        context.callback(&frame, context.input, out);
    }
};
