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
// Match the externally callable PHS function. Keep calls across an optimization boundary.
[[gnu::noinline]] int64_t exercise(int64_t i) {
    std::string s("ab\0c",4);
    auto other=s;
    s.append(s);
    s.at(0)='A';
    if (other!=std::string("ab\0c",4) || s==other) return 1;
    return s.size()+static_cast<unsigned char>(s.at(i));
}
#endif
int main() {
    constexpr int loops=1000000;
    uint64_t sum=0;
    #ifdef COUNT
    allocs=0;
    #endif
    const auto start=std::chrono::steady_clock::now();
    for (int i=0;i<loops;++i) sum+=exercise(i&7);
    const auto end=std::chrono::steady_clock::now();
    if (sum!=uint64_t(loops/8)*(65+98+0+99+97+98+0+99+8*8)) std::abort();
    #ifdef COUNT
    std::printf("%.3f\n",double(allocs)/loops);
    #else
    std::printf("%.3f\n",std::chrono::duration<double,std::nano>(end-start).count()/loops);
    #endif
}
