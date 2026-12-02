#include <chrono>
#include <cstdio>
#include <cstdlib>
#include <memory>
#include <vector>

#ifdef HEAP_PROBE
#include <malloc.h>
static std::size_t requested_bytes, allocated, freed;
void* operator new(std::size_t n) {
    if (void* p = std::malloc(n)) { requested_bytes += n; ++allocated; return p; }
    throw std::bad_alloc();
}
void operator delete(void* p) noexcept { ++freed; std::free(p); }
void operator delete(void* p, std::size_t) noexcept { ::operator delete(p); }
static std::size_t heap() {
    auto m = mallinfo2();
    return m.uordblks + m.hblkhd;
}
#endif

int main() {
    constexpr std::size_t count = 131072;
    std::vector<Owner> owners(count);
    std::vector<Weak> observers(count);
#ifdef HEAP_PROBE
    auto base = heap(), bytes = requested_bytes, calls = allocated;
#else
    using clock = std::chrono::steady_clock;
    auto create = clock::now();
#endif
    for (auto& owner : owners) owner = make();
#ifdef HEAP_PROBE
    auto live = heap(), requested = requested_bytes - bytes;
    if (allocated - calls != count) return 1;
#else
    auto created = clock::now();
#endif
    for (std::size_t i = 0; i < count; ++i) observers[i] = Weak(owners[i]);
#ifdef HEAP_PROBE
    auto deaths = freed;
#else
    auto strong = clock::now();
#endif
    for (auto& owner : owners) owner = {};
#ifdef HEAP_PROBE
    auto expired = heap();
    if (freed != deaths) return 2;
#else
    auto released = clock::now();
#endif
    if (observers.back().lock()) return 3;
#ifndef HEAP_PROBE
    auto weak = clock::now();
#endif
    for (auto& observer : observers) observer = {};
#ifdef HEAP_PROBE
    if (freed - deaths != count) return 4;
    std::printf("%zu %zu %zu %zu\n", requested, live-base, expired-base, heap()-base);
#else
    auto end = clock::now();
    for (auto& owner : owners) owner = make();
    auto solo = clock::now();
    for (auto& owner : owners) owner = {};
    auto finished = clock::now();
    for (auto interval : {created-create, released-strong, end-weak, finished-solo})
        std::printf("%.4f ", std::chrono::duration<double,std::nano>(interval).count()/count);
    for (unsigned op=0; op<4; ++op)
        std::printf("%.4f ", time_loop<Owner,Weak>(op,3000000)/3000000.);
#endif
}
