#include "string_frame.hpp"
#include <coroutine>
#include <cstddef>
#include <memory>

namespace {
struct generator_state {
    llvm_string_frame locals;
    std::coroutine_handle<> handle{};
    llvm_string_frame* destination = nullptr;
    void* item = nullptr;
    void* key = nullptr;

    ~generator_state() {
        if (handle) handle.destroy();
    }
};
using cursor = std::unique_ptr<generator_state>;
}

extern "C" void* scpp_llvm_generator_new(llvm_string_frame* frame) {
    return frame->own(std::make_unique<generator_state>());
}
extern "C" void* scpp_llvm_take_generator(llvm_string_frame* frame, cursor* source) {
    return frame->own(std::move(*source));
}
extern "C" void* scpp_llvm_generator_state(cursor* value) { return value->get(); }
extern "C" void* scpp_llvm_generator_frame(generator_state* state) { return &state->locals; }
extern "C" void scpp_llvm_generator_bind(generator_state* state, void* frame) {
    state->handle = std::coroutine_handle<>::from_address(frame);
}
extern "C" void* scpp_llvm_generator_alloc(std::size_t size) { return ::operator new(size); }
extern "C" void scpp_llvm_generator_free(void* memory) { ::operator delete(memory); }

extern "C" void scpp_llvm_generator_publish(generator_state* state, void* item, void* key) {
    state->item = item;
    state->key = key;
}
extern "C" int scpp_llvm_generator_next(cursor* value, llvm_string_frame* destination) {
    if (!*value) return 0;
    auto& state = **value;
    state.item = nullptr;
    state.destination = destination;
    try {
        state.handle.resume();
    } catch (...) {
        value->reset();
        throw;
    }
    state.destination = nullptr;
    if (state.item) return 1;
    value->reset();
    return 0;
}
extern "C" void* scpp_llvm_generator_item(cursor* value) { return (*value)->item; }
extern "C" void* scpp_llvm_generator_key(cursor* value) { return (*value)->key; }
extern "C" void* scpp_llvm_generator_destination(generator_state* state) { return state->destination; }
