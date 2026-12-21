// Isolate provider operations from frontend and caller overhead. Build twice,
// with the B4 and current native headers, using the same runtime profile.
#include "sequence.hpp"
#include "compact_buffer.hpp"
#include "buffer_range.hpp"
#include <algorithm>
#include <array>
#include <cassert>
#include <chrono>
#include <cstdio>
#include <string>
using namespace scpp_ir;
using namespace std::chrono;

static size_t allocations, requested, copies, moves, drops;
extern "C" void* __real__Znwm(size_t);
extern "C" void* __wrap__Znwm(size_t n) {
    ++allocations;
    requested += n;
    return __real__Znwm(n);
}
struct Tracked {
    int64_t value;
    explicit Tracked(int64_t v) : value(v) {}
    Tracked(const Tracked& other) : value(other.value) { ++copies; }
    Tracked(Tracked&& other) noexcept : value(other.value) { ++moves; }
    Tracked& operator=(Tracked&&) noexcept = default;
    ~Tracked() { ++drops; }
};

template<class T>
void check(const T& sample, const char* name, unsigned at, bool grow, bool atomic) {
    constexpr unsigned n = 1024;
    using Owner = buffer_owner<T>;
    auto& l = Owner::layout;
    Owner src;
    buffer_grow(l, src, n);
    for (unsigned i=0; i<n; ++i) buffer_append(l, src, &sample);
    auto run = [&](Owner& dst) {
        const auto cap = 2*n;
#ifdef ATOMIC
        if (atomic) buffer_copy_from(l, dst, at, src, 0, n, cap, true);
        else
#endif
        {
            buffer_grow(l, dst, cap);
            buffer_copy_from(l, dst, at, src, 0, n);
        }
        assert(dst.live == at+n && dst.limit == cap);
        asm volatile("" : : "r"(dst.data) : "memory");
    };
    auto prepare = [&](Owner& dst) {
        buffer_grow(l, dst, grow ? n : 2*n);
        buffer_copy_from(l, dst, 0, src, 0, n);
    };
    std::printf("%s,%u,%d,%d,",name, n-at, grow, atomic);
    if constexpr (std::is_same_v<T,Tracked>) {
        Owner dst;
        prepare(dst);
        allocations=requested=copies=moves=drops=0;
        run(dst);
        std::printf("%zu,%zu,%zu,%zu,%zu,\n",allocations,requested,copies,moves,drops);
    } else {
        std::array<double,21> times;
        for (auto& sample_ns : times) {
            std::array<Owner,16> batch;
            for (auto& dst : batch) prepare(dst);
            auto t = steady_clock::now();
            for (auto& dst : batch) run(dst);
            sample_ns = duration<double,std::nano>(steady_clock::now()-t).count()/batch.size();
        }
        std::sort(times.begin(),times.end());
        std::printf(",,,,,%.2f\n",times[10]);
    }
}
int main() {
    puts("provider,replaced,grow,atomic,allocations,bytes,copies,moves,drops,ns");
    for (auto at : {0,512,1023,1024}) for (bool grow : {false,true}) for (bool atomic : {false,true}) {
#ifndef ATOMIC
        if (atomic) continue;
#endif
        check(Tracked(7),"tracked",at,grow,atomic);
        check(std::string("short"),"short_string",at,grow,atomic);
        check(std::string(48,'s'),"heap_string",at,grow,atomic);
    }
}
