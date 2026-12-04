// Fixture comparison for five transaction callbacks sharing the same signature.
#pragma once
#include <functional>
#include <utility>

namespace writer_experiment {
struct FinishOps {
    void (*invoke)(const void*, bool);
    void* (*copy)(const void*);
    void (*destroy)(void*);
};

struct Finish {
    void* state;
    const FinishOps* ops;

    Finish(void* data, const FinishOps* functions) : state(data), ops(functions) {}
    Finish(const Finish& other) : state(other.ops->copy(other.state)), ops(other.ops) {}
    Finish(Finish&& other) noexcept : state(std::exchange(other.state, nullptr)), ops(other.ops) {}
    ~Finish() { if (state) ops->destroy(state); }
    void operator()(bool committed) const { ops->invoke(state, committed); }
};

template<class F>
std::function<void(bool)> finish(F capture) {
    static const FinishOps ops{
        [](const void* data, bool committed) { (*static_cast<const F*>(data))(committed); },
        [](const void* data) -> void* { return new F(*static_cast<const F*>(data)); },
        [](void* data) { delete static_cast<F*>(data); }
    };
    return Finish(new F(std::move(capture)), &ops);
}
}
