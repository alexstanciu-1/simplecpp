#pragma once
#include "string_frame.hpp"
#include <optional>

// Fresh take outputs keep a fixed address for subsequent guarded references.
// An empty slot does not construct its payload or run its destructor.
struct llvm_take_output {
    void* selected = nullptr;
};
template<class T>
struct llvm_take_slot : llvm_take_output {
    std::optional<T> value;
    template<class Input>
    void emplace(Input&& input) {
        selected = nullptr;
        selected = &value.emplace(std::forward<Input>(input));
    }
    static void* create(llvm_string_frame* frame) {
        auto slot = static_cast<llvm_take_slot*>(frame->own(llvm_take_slot{}));
        return static_cast<llvm_take_output*>(slot);
    }
};
