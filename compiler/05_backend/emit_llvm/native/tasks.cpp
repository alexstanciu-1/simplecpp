#include "../../native/task_i64.hpp"
#include <scpp/async_timer.hpp>
#include <new>
#include <cxxabi.h>

using task = scpp_ir::task_i64;
using promise = task::promise_type;
// The private LLVM frame reserves three machine words for the native promise.
static_assert(sizeof(promise) <= 24 && alignof(promise) <= 8 && sizeof(void*) == 8);
extern "C" void* scpp_task_allocate(__SIZE_TYPE__ bytes) { return ::operator new(bytes); }
extern "C" void scpp_task_free(void* memory) noexcept { ::operator delete(memory); }
extern "C" void scpp_task_init(void* storage) noexcept { ::new (storage) promise; }
extern "C" void scpp_task_drop(promise* p) noexcept { p->~promise(); }
extern "C" void scpp_task_return(promise* p, scpp::int64 value) noexcept { p->return_value(value); }
extern "C" void scpp_task_failure(promise* p, void* exception) noexcept {
    __cxxabiv1::__cxa_begin_catch(exception);
    p->unhandled_exception();
    __cxxabiv1::__cxa_end_catch();
}
extern "C" void scpp_task_complete(promise* p) noexcept {
    if (p->parent) scpp::async::detail::schedule_continuation(p->parent);
}
extern "C" void scpp_task_timer(void* frame, scpp::int64 ms) {
    scpp::async::delay_ms(ms).await_suspend(std::coroutine_handle<>::from_address(frame));
}
extern "C" void scpp_task_child(void* child, void* parent) {
    // Ownership passes back to the suspended caller once scheduling succeeds.
    task pending(task::handle::from_address(child));
    pending.await_suspend(std::coroutine_handle<>::from_address(parent));
    pending.frame = {};
}
extern "C" scpp::int64 scpp_task_result(void* child) {
    return task(task::handle::from_address(child)).await_resume();
}
extern "C" scpp::int64 scpp_task_wait(void* root) {
    return scpp_ir::wait_task(task(task::handle::from_address(root)));
}
