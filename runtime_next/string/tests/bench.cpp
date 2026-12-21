#include <chrono>
#include <cstdio>
#include <string>
#include <cstdlib>
#include <new>
#include <string_view>
#ifdef AUTHORED
#include "string.hpp"
using text = sdk::string;
#else
using text = std::string;
#endif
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
inline void observe(const auto& v) { asm volatile("" : : "r"(&v) : "memory"); }
template<int mode>
void measure(size_t n) {
    const std::string source(n,'a');
    const text seed{std::string_view(source)};
    constexpr int loops=100000;
    uint64_t sum=0;
#ifdef COUNT
    allocs=0;
#endif
    const auto start=std::chrono::steady_clock::now();
    for (int i=0;i<loops;++i) {
        text s(seed);
        if constexpr (mode==1) s.append(s,0,n);
        if constexpr (mode==2) {
            s.reserve(n+32);
            for (int j=0;j<32;++j) {
#ifdef AUTHORED
                s.push(static_cast<uint8_t>(i+j));
#else
                s.push_back(static_cast<char>(i+j));
#endif
            }
        }
        observe(s);
#ifdef AUTHORED
        sum+=s.size()+s.read(i%n);
#else
        sum+=s.size()+static_cast<unsigned char>(s.at(i%n));
#endif
    }
    const auto end=std::chrono::steady_clock::now();
    if (sum!=loops*(n+(mode==1?n:mode==2?32:0)+97)) std::abort();
#ifdef COUNT
    double result=double(allocs)/loops;
#else
    double result=std::chrono::duration<double,std::nano>(end-start).count()/loops;
#endif
    std::printf("%d %zu %.3f\n",mode,n,result);
}
int main() {
    for (auto n:{8,22,23,128,4000,4096,4200}) {measure<0>(n); measure<1>(n); measure<2>(n);}
}
