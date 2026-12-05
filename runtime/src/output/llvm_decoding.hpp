#pragma once
#include "string_frame.hpp"
#include <scpp/decoder.hpp>

using llvm_decode_value = void* (*)(llvm_string_frame*, scpp::Decoder&);
struct llvm_decode_field {
    const char* name;
    std::size_t length;
    llvm_decode_value read;
    void* (*fallback)(llvm_string_frame*);
};
struct llvm_decode_context {
    llvm_string_frame* frame;
    llvm_decode_value read;
    void* result = nullptr;
    static void consume(void* raw, scpp::Decoder& decoder) {
        auto& context = *static_cast<llvm_decode_context*>(raw);
        context.result = context.read(context.frame, decoder);
    }
};
