#include <scpp/async/frame.hpp>
#include <scpp/core/scalars.hpp>
#include <exception>

namespace scpp_ir {
struct task_i64 {
    struct promise_type;
    using handle = std::coroutine_handle<promise_type>;
    handle frame;
    explicit task_i64(handle h) noexcept : frame(h) {}
    task_i64(task_i64&& other) noexcept : frame(other.frame) { other.frame = {}; }
    ~task_i64() { if (frame) frame.destroy(); }

    struct promise_type {
        std::coroutine_handle<> parent{};
        scpp::int64 result{};
        std::exception_ptr failure;
        task_i64 get_return_object() noexcept { return task_i64(handle::from_promise(*this)); }
        std::suspend_always initial_suspend() noexcept { return {}; }
        struct completion : std::suspend_always {
            void await_suspend(handle h) noexcept {
                if (auto parent = h.promise().parent) scpp::async::detail::schedule_continuation(parent);
            }
        };
        completion final_suspend() noexcept { return {}; }
        void return_value(scpp::int64 value) noexcept { result = value; }
        void unhandled_exception() noexcept { failure = std::current_exception(); }
    };

    bool await_ready() const noexcept { return frame.done(); }
    void await_suspend(std::coroutine_handle<> parent) {
        scpp::async::detail::schedule_child(frame);
        frame.promise().parent = parent;
    }
    scpp::int64 await_resume() const {
        if (!frame.done()) scpp::async::detail::incomplete_result();
        if (frame.promise().failure) std::rethrow_exception(frame.promise().failure);
        return frame.promise().result;
    }
};
inline scpp::int64 wait_task(task_i64 task) {
    scpp::async::detail::run_until_complete(task.frame);
    return task.await_resume();
}
}
