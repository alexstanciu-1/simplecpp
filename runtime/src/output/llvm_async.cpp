#include "string_frame.hpp"
#include <scpp/async/frame.hpp>
#include <scpp/async_timer.hpp>
#include <scpp/exception.hpp>
#include <coroutine>
#include <exception>
#include <memory>
#include <utility>

namespace {
struct task {
    llvm_string_frame locals;
    std::coroutine_handle<> handle{};
    task* parent = nullptr;
    task* child = nullptr;
    scpp::int64 delay = 0;
    void* result = nullptr;
    std::exception_ptr failure;
    int exit = 0;
    bool complete = false;

    ~task() { if (handle) handle.destroy(); }
};
using owner = std::unique_ptr<task>;

// One native driver per blocking wait. The runtime timer schedules this frame,
// while a direct async call selects the next source frame without native recursion.
struct driver {
    struct promise_type {
        driver get_return_object() { return {std::coroutine_handle<promise_type>::from_promise(*this)}; }
        std::suspend_always initial_suspend() noexcept { return {}; }
        std::suspend_always final_suspend() noexcept { return {}; }
        void return_void() noexcept {}
        void unhandled_exception() noexcept { failure = std::current_exception(); }
        std::exception_ptr failure;
    };
    std::coroutine_handle<promise_type> handle;
    ~driver() { handle.destroy(); }
};

driver run(task* current) {
    while (current) {
        try {
            current->handle.resume();
        } catch (...) {
            current->failure = std::current_exception();
            current->complete = true;
        }
        if (current->complete) {
            // The result is already in its consumer's frame. Release locals
            // before the parent sees success or catches the source exception.
            while (!current->locals.values.empty()) current->locals.values.pop_back();
            current = current->parent;
        } else if (current->child) {
            current = std::exchange(current->child, nullptr);
        } else {
            co_await scpp::async::delay_ms(std::exchange(current->delay, 0));
        }
    }
}
}
extern "C" void* scpp_llvm_task_new(llvm_string_frame* frame) {
    return frame->own(std::make_unique<task>());
}
extern "C" void* scpp_llvm_task_state(owner* slot) { return slot->get(); }
extern "C" void* scpp_llvm_task_frame(task* state) { return &state->locals; }
extern "C" void scpp_llvm_task_bind(task* state, void* frame) {
    state->handle = std::coroutine_handle<>::from_address(frame);
}
extern "C" void scpp_llvm_task_delay(task* state, scpp::int64 milliseconds) { state->delay = milliseconds; }
extern "C" void scpp_llvm_task_await(task* parent, owner* child) {
    (*child)->parent = parent;
    parent->child = child->get();
}
extern "C" void scpp_llvm_task_wait(owner* slot) {
    auto root = run(slot->get());
    scpp::async::detail::run_until_complete(root.handle);
    if (root.handle.promise().failure) std::rethrow_exception(root.handle.promise().failure);
}
extern "C" void scpp_llvm_task_complete(task* state, void* result) {
    state->result = result;
    state->complete = true;
}
extern "C" void* scpp_llvm_task_result(owner* slot) {
    if ((*slot)->failure) std::rethrow_exception((*slot)->failure);
    return (*slot)->result;
}

using region_start = void* (*)(task*, llvm_string_frame*, void*, llvm_string_frame*, void*, scpp::exception*);
extern "C" void* scpp_llvm_task_region(task* parent, llvm_string_frame* frame, void* env, void* result,
                                        region_start start, scpp::exception* caught) {
    auto* slot = static_cast<owner*>(scpp_llvm_task_new(frame));
    auto& child = **slot;
    scpp_llvm_task_bind(&child, start(&child, &child.locals, env, frame, result, caught));
    scpp_llvm_task_await(parent, slot);
    return slot;
}
extern "C" void scpp_llvm_task_exit(task* state, int code) {
    state->exit = code;
    state->complete = true;
}
extern "C" int scpp_llvm_task_status(owner* slot) {
    if ((*slot)->failure) std::rethrow_exception((*slot)->failure);
    return (*slot)->exit;
}
extern "C" scpp::exception* scpp_llvm_task_exception(owner* slot) {
    if (!(*slot)->failure) return nullptr;
    try {
        std::rethrow_exception((*slot)->failure);
    } catch (scpp::exception& caught) {
        return &caught;
    } catch (...) {
        return nullptr;
    }
}
extern "C" void scpp_llvm_task_forget_exception(owner* slot) { (*slot)->failure = nullptr; }
