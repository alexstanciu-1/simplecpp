#include <cassert>
#include <chrono>
#include <cstdint>
#include <cstdio>
#include <cstdlib>
#include <new>
#if defined(CPP) || defined(LLVM)
#include "sequence.hpp"
#include "compact_buffer.hpp"
// Match the emitted record definition. The source object lives across timed calls.
namespace scpp_scalar {
struct r_ByteText { scpp_ir::buffer_owner<uint8_t> f_bytes{}; };
}
using Text = scpp_scalar::r_ByteText;
static_assert(sizeof(Text) == 16);
#else
#include "byte_text_control.hpp"
#endif
#ifdef CPP
namespace scpp_scalar {
#else
extern "C" {
#endif
int64_t fn_exercise(int64_t,int64_t,int64_t);
int64_t fn_repeat_work(Text&,int64_t,int64_t,int64_t);
}
#ifdef CPP
using namespace scpp_scalar;
#endif
#ifdef COUNTS
// Interpose ordinary new in the executable and dynamically linked libc++.
// Count in a separate executable so timing never pays for instrumentation.
static int64_t calls, bytes, drops;
static bool active;
void* operator new(size_t n) {
    void* p = std::malloc(n ? n : 1);
    if (!p) throw std::bad_alloc();
    if (active) { ++calls; bytes += n; }
    return p;
}
void operator delete(void* p) noexcept {
    if (active && p) ++drops;
    std::free(p);
}
void operator delete(void* p, size_t) noexcept { ::operator delete(p); }
#endif
int main() {
    constexpr int lengths[] = {0,1,15,16,21,22,23,64,4095,4096,4097,16384};
    for (int n : lengths) for (int mode=0; mode<6; ++mode) {
        int passes = mode < 2 ? 1 : 64;
        int64_t expected = passes * (n + (mode == 4 ? n : 0) + (n ? 97 : 0) + (mode == 5 ? n*97 : 0));
        Text source;
        if (mode >= 2) {
#ifdef PUBLISHED
            scpp::string ch("a");
            for (int i=0; i<n; ++i) source.value.append(ch);
#else
#if defined(CPP) || defined(LLVM)
            auto& b = source.f_bytes;
#else
            auto& b = source.b;
#endif
            if (n) {
                scpp_ir::buffer_grow(b.layout,b,n+1);
                for (int i=0; i<=n; ++i) {
                    uint8_t c = i == n ? 0 : 97;
                    scpp_ir::buffer_append(b.layout,b,&c);
                }
            }
#endif
        }
        auto run = [&] {
            return mode < 2 ? fn_exercise(n,mode,passes) : fn_repeat_work(source,n,mode,passes);
        };
        assert(run() == expected);
#ifdef COUNTS
        calls = bytes = drops = 0;
        active = true;
        auto value = run();
        active = false;
        assert(value == expected && calls == drops);
        std::printf("%d %d %d %ld %ld %ld\n", n, mode, passes, calls, drops, bytes);
#else
        int rounds = 1 + 65536/((n+8)*passes);
        int64_t sum = 0;
        auto start = std::chrono::steady_clock::now();
        for (int i=0; i<rounds; ++i) sum += run();
        auto elapsed = std::chrono::steady_clock::now()-start;
        assert(sum == expected*rounds);
        std::printf("%.4f\n",std::chrono::duration<double,std::nano>(elapsed).count()/(passes*rounds));
#endif
    }
}
