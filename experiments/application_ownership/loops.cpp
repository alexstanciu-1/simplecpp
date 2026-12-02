#include <chrono>
#include <cstdint>
#include <cstdio>

template<class T> inline void observe(T& handle) {
    // Force the handle to materialize and its state to be reloaded on the next iteration.
    asm volatile("" : "+m"(handle) : : "memory");
}

template<class Owner, class Weak> __attribute__((noinline))
std::uint64_t time_loop(unsigned operation, int iterations) {
    static_assert(sizeof(Owner) == 16 && sizeof(Weak) == 16);
    Owner owner = Owner::make();
    owner->id = 7;
    Weak observer(owner);
    if (operation == 2) owner = {};
    std::uint64_t sum = 0;
    auto start = std::chrono::steady_clock::now();
    switch (operation) {
    case 0:
        for (int i = 0; i < iterations; ++i) { Owner copy(owner); observe(copy); sum += bool(copy); }
        break;
    case 1:
    case 2:
        for (int i = 0; i < iterations; ++i) { auto locked = observer.lock(); observe(locked); sum += bool(locked); }
        break;
    default:
        for (int i = 0; i < iterations; ++i) { observe(owner); sum += owner->id; }
    }
    auto elapsed = std::chrono::steady_clock::now() - start;
    if (sum != std::uint64_t(iterations) * (operation == 2 ? 0 : operation == 3 ? 7 : 1)) __builtin_trap();
    return std::chrono::duration_cast<std::chrono::nanoseconds>(elapsed).count();
}
