#include <chrono>
#include <cstdio>
#include <cstdlib>
#include <cstdint>
#include <string>
#include <new>
// Only the allocation-count build overrides new.
#ifdef COUNT
static size_t allocs;
void* operator new(size_t n) {
    ++allocs;
    if (auto* p = std::malloc(n ? n : 1)) return p;
    throw std::bad_alloc{};
}
void operator delete(void* p) noexcept { std::free(p); }
void operator delete(void* p, size_t) noexcept { std::free(p); }
#endif
#ifdef AUTHORED
extern "C" int64_t fn_Q_export_636f6e73756d6572_6578657263697365(int64_t);
#define exercise fn_Q_export_636f6e73756d6572_6578657263697365
#else
[[gnu::noinline]] int64_t exercise(int64_t op) {
    using namespace std::string_literals;
    if (op==4) {
        auto pair="ab\0c"s + "de\0f"s;
        return pair.size()+static_cast<unsigned char>(pair.at(7));
    }
    std::string s("ab\0c",4);
    if (op<2) {
        if (op==0) s.append(s);
        s.append("de\0f",4);
        return s.size()+static_cast<unsigned char>(s.at(op==0 ? 11 : 7));
    }
    auto joined=op==2 ? s+"de\0f"s : "de\0f"s+s;
    return joined.size()+static_cast<unsigned char>(joined.at(7));
}
#endif
int main() {
    constexpr int loops=300000;
    for (int op=0;op<5;++op) {
        uint64_t sum=0;
#ifdef COUNT
        allocs=0;
#endif
        const auto start=std::chrono::steady_clock::now();
        for (int i=0;i<loops;++i) {
            asm volatile("" : "+r"(op) :: "memory");
            sum+=exercise(op);
        }
        const auto end=std::chrono::steady_clock::now();
        if (sum!=uint64_t(loops)*(op==0 ? 114 : op==3 ? 107 : 110)) std::abort();
#ifdef COUNT
        std::printf("%.3f\n",double(allocs)/loops);
#else
        std::printf("%.3f\n",std::chrono::duration<double,std::nano>(end-start).count()/loops);
#endif
    }
}
