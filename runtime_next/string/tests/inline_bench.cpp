#include "string.hpp"
#include <chrono>
#include <cstdio>
#include <cstdlib>
#include <string>
#ifdef COUNT
static size_t allocations;
void* operator new(size_t n) {
    ++allocations;
    if (auto* p=std::malloc(n ? n : 1)) return p;
    throw std::bad_alloc{};
}
void operator delete(void* p) noexcept { std::free(p); }
void operator delete(void* p,size_t) noexcept { std::free(p); }
#endif

template<class F> void measure(const char* operation,size_t n,size_t expected,F run) {
    const size_t loops=n>=4096 ? 5000 : 50000;
    size_t sum=0;
#ifdef COUNT
    allocations=0;
#endif
    const auto start=std::chrono::steady_clock::now();
    for (size_t i=0;i<loops;++i) sum+=run();
    const auto end=std::chrono::steady_clock::now();
    if (sum!=loops*expected) std::abort();
#ifdef COUNT
    double result=double(allocations)/loops;
#else
    double result=std::chrono::duration<double,std::nano>(end-start).count()/loops;
#endif
    std::printf("%s,%zu,%.3f\n",operation,n,result);
}
static size_t observe(const sdk::string& value) {
    asm volatile("" : : "r"(&value) : "memory");
    return value.size();
}
int main() {
    for (size_t n:{0,1,21,22,23,24,128,4096}) {
        const std::string input(n,'x');
        const std::string_view bytes(input);
        const sdk::string seed(bytes);
        auto left=bytes.substr(0,n/2),right=bytes.substr(n/2);
        measure("construct",n,n,[&]{return observe(sdk::string(bytes));});
        measure("join",n,n,[&]{return observe(sdk::string(left,right));});
        measure("copy",n,n,[&]{return observe(sdk::string(seed));});
        measure("append",n,n+1,[&]{sdk::string s(bytes); s.append_literal("!",1); return observe(s);});
        measure("self",n,n*2,[&]{sdk::string s(bytes); s.append(s); return observe(s);});
        measure("scan",n,n*'x',[&]{
            size_t sum=0;
            for (auto c:seed.view()) sum+=c;
            return sum;
        });
    }
}
