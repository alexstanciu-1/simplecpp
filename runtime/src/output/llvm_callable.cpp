#include "string_frame.hpp"
#include "llvm_regex_callback.hpp"
#include "llvm_collection_field.hpp"
#include "llvm_value_hash_abi.hpp"
#include "llvm_shared_key.hpp"
#include "llvm_value_vector_abi.hpp"
#include <cstdint>
#include <functional>
#include <memory>
#include <vector>

namespace {
struct callable;
using implementation = void* (*)(llvm_string_frame*, llvm_string_frame*, const callable*, void**);
using snapshot = void* (*)(llvm_string_frame*, const void*);
using transfer = void (*)(llvm_string_frame*, void*);
struct capture {
    void* address;
    snapshot copy;
    transfer move;
};
struct environment {
    llvm_string_frame values;
    std::vector<capture> captures;

    void add(void* address, snapshot copy, transfer move = nullptr) {
        captures.push_back({copy ? copy(&values, address) : address, copy, move});
    }
};
struct callable {
    implementation body = nullptr;
    std::unique_ptr<environment> env;

    explicit callable(implementation fn = nullptr) : body(fn) {}
    callable(callable&& source) noexcept : body(std::exchange(source.body, nullptr)), env(std::move(source.env)) {}
    callable(const callable& source) : body(source.body) {
        if (source.env) {
            env = std::make_unique<environment>();
            for (auto item : source.env->captures) env->add(item.address, item.copy, item.move);
        }
    }
    callable& operator=(callable other) noexcept {
        std::swap(body, other.body);
        env.swap(other.env);
        return *this;
    }
};
}

extern "C" void* scpp_llvm_callable_new(llvm_string_frame* frame, implementation body) {
    return frame->own(callable(body));
}
extern "C" void scpp_llvm_callable_capture(callable* target, void* value, snapshot copy) {
    if (!target->env) target->env = std::make_unique<environment>();
    target->env->add(value, copy);
}
extern "C" void scpp_llvm_callable_capture_movable(callable* target, void* value, snapshot copy, transfer move) {
    if (!target->env) target->env = std::make_unique<environment>();
    target->env->add(value, copy, move);
}
// Keep moved-from concrete captures alive until their source closure's full expression ends.
extern "C" void scpp_llvm_move_captured_lambda(llvm_string_frame* frame, callable* selected) {
    if (!selected->env) return;
    llvm_string_frame* previous = nullptr;
    for (auto item : selected->env->captures) {
        if (!item.move) continue;
        if (!previous) previous = static_cast<llvm_string_frame*>(frame->construct([] { return llvm_string_frame{}; }));
        item.move(previous, item.address);
    }
}
extern "C" void* scpp_llvm_erase_callable(llvm_string_frame* frame, callable* source) {
    callable result(std::move(*source));
    source->env = std::make_unique<environment>();
    for (auto item : result.env->captures) {
        if (item.move) item.move(&source->env->values, item.address);
    }
    return frame->own(std::move(result));
}
extern "C" void* scpp_llvm_callable_slot(const callable* target, uint32_t index) {
    return target->env->captures.at(index).address;
}
extern "C" void* scpp_llvm_invoke(llvm_string_frame* caller, const callable* target, void** args) {
    if (!target->body) throw std::bad_function_call();
    llvm_string_frame locals;
    return target->body(&locals, caller, target, args);
}
// The owned callable's by-value parameter ends at the invocation boundary.
extern "C" void* scpp_llvm_invoke_owned_input(llvm_string_frame* caller, const callable* target, void* input,
                                              void* (*take)(llvm_string_frame*, void*)) {
    llvm_string_frame locals;
    void* slot = take(&locals, input);
    if (!target->body) throw std::bad_function_call();
    return target->body(&locals, caller, target, &slot);
}
extern "C" void scpp_llvm_regex_apply(const void* target, void* row, scpp::string* output) {
    llvm_string_frame frame;
    auto* value = static_cast<scpp::string*>(scpp_llvm_invoke(&frame, static_cast<const callable*>(target), &row));
    *output = std::move(*value);
}
extern "C" void* scpp_llvm_copy_callable(llvm_string_frame* frame, const callable* source) { return frame->own(*source); }
extern "C" void* scpp_llvm_take_callable(llvm_string_frame* frame, callable* source) { return frame->own(std::move(*source)); }
extern "C" void scpp_llvm_store_callable(callable* dst, const callable* source) { *dst = *source; }
extern "C" void scpp_llvm_assign_move_callable(callable* dst, callable* source) { *dst = std::move(*source); }
extern "C" void scpp_llvm_assign_lambda(callable* dst, callable* source) {
    llvm_string_frame temporary;
    scpp_llvm_move_captured_lambda(&temporary, source);
    *dst = std::move(*source);
}
extern "C" void scpp_llvm_reset_callable(callable* dst) { *dst = callable{}; }
extern "C" void* scpp_llvm_empty_callable(llvm_string_frame* frame) { return frame->own(callable{}); }
extern "C" int32_t scpp_llvm_truth_callable(const callable* value) { return value->body != nullptr; }
extern "C" void* scpp_llvm_present_callable(llvm_string_frame* frame, const callable* source) { return frame->own(source->body != nullptr); }
extern "C" void* scpp_llvm_not_callable(llvm_string_frame* frame, const callable* source) { return frame->own(source->body == nullptr); }
extern "C" void* scpp_llvm_call_result_callable(llvm_string_frame* caller, callable* (*body)(llvm_string_frame*, void*), void* args) {
    llvm_string_frame callee;
    return caller->own(*body(&callee, args));
}

extern "C" void* scpp_llvm_call_result_take_callable(llvm_string_frame* caller, callable* (*body)(llvm_string_frame*, void*), void* args) {
    llvm_string_frame callee;
    return caller->own(std::move(*body(&callee, args)));
}

extern "C" void scpp_llvm_record_add_callable(void* owner) {
    llvm_record_add_collection(owner, llvm_collection_field(std::in_place_type<callable>));
}

namespace {
bool llvm_hash_value_present(const callable& value) { return value.body != nullptr; }
using callable_table = scpp::detail::hash_table<scpp::string, callable, string_policy>;
}

SCPP_LLVM_VALUE_HASH(hash_callable_string, callable_table)

namespace {
using unsigned_callable_table = scpp::detail::hash_table<uint32_t, callable, integer_policy>;
using integer_callable_table = scpp::detail::hash_table<int64_t, callable, integer_policy>;
}

SCPP_LLVM_VALUE_HASH(hash_callable_int64, integer_callable_table)

SCPP_LLVM_VALUE_HASH(hash_callable_uint32, unsigned_callable_table)
SCPP_LLVM_VALUE_HASH(hash_callable_shared_key, shared_key_table<callable>)

SCPP_LLVM_APPEND_INT_HASH(hash_callable_int64, integer_callable_table)

using callable_vector = std::vector<callable>;
SCPP_LLVM_VALUE_VECTOR(vector_callable, callable)
SCPP_LLVM_VALUE_VECTOR(vector_vector_callable, callable_vector)
SCPP_LLVM_VALUE_VECTOR(vector_hash_callable_string, callable_table)
SCPP_LLVM_VALUE_VECTOR(vector_hash_callable_int64, integer_callable_table)
SCPP_LLVM_VALUE_VECTOR(vector_hash_callable_uint32, unsigned_callable_table)
SCPP_LLVM_VALUE_VECTOR(vector_hash_callable_shared_key, shared_key_table<callable>)
#undef SCPP_LLVM_VALUE_VECTOR

extern "C" void* scpp_llvm_isset_vector_callable(llvm_string_frame* frame, const callable_vector* source, const int64_t* index) {
    return frame->own(*index >= 0 && static_cast<uint64_t>(*index) < source->size() && (*source)[*index].body != nullptr);
}
